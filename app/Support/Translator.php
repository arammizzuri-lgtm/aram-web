<?php

namespace App\Support;

use Anthropic\Client;
use App\Models\SiteSetting;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fills the empty languages of a record when it is saved in the admin: written
 * in English (or only in Kurdish), the other two are translated by Claude and
 * put in their fields, ready to be read over. A filled field is never touched,
 * so a translation corrected by hand stays as it is. Set up under
 * Settings → Translation (App\Filament\Pages\TranslationSettings).
 */
class Translator
{
    public const ENABLED = 'translate_enabled';

    public const API_KEY = 'translate_api_key';   // stored encrypted

    public const MODEL = 'claude-opus-5-5';

    private const LANGS = ['en' => 'English', 'ku' => 'Central Kurdish (Sorani, in Arabic script)', 'ar' => 'Arabic'];

    /** Stands in for the API in tests: fn (array $items): array of id => text. */
    public static ?\Closure $using = null;

    public static function enabled(): bool
    {
        return setting(self::ENABLED, '1') !== '0';
    }

    public static function storeKey(string $key): void
    {
        SiteSetting::put(self::API_KEY, Crypt::encryptString(trim($key)), 'translate');
    }

    public static function hasKey(): bool
    {
        return filled(self::apiKey());
    }

    private static function apiKey(): ?string
    {
        $stored = (string) setting(self::API_KEY);
        try {
            return $stored === '' ? null : Crypt::decryptString($stored);
        } catch (Throwable) {
            return null;   // encrypted under another app key: as good as none
        }
    }

    /** A text's three columns, from its English one: name, name_ku, name_ar; title_en, title_ku, title_ar. */
    public static function columns(string $en): array
    {
        $base = str_ends_with($en, '_en') ? substr($en, 0, -3) : $en;

        return ['en' => $en, 'ku' => $base.'_ku', 'ar' => $base.'_ar'];
    }

    /**
     * Before a record is saved from the admin: for each field (its English
     * column; Kurdish and Arabic sit beside it as _ku/_ar), translate from the
     * English, or from the Kurdish when there is no English, into whichever of
     * the three are empty.
     */
    public static function fill(Model $record, array $fields): void
    {
        if (! self::enabled() || ! (self::$using || (self::hasKey() && Filament::isServing()))) {
            return;
        }

        $items = [];
        foreach ($fields as $en) {
            $cols = self::columns($en);
            $text = array_map(fn ($col) => trim((string) $record->getAttribute($col)), $cols);
            $from = $text['en'] !== '' ? 'en' : ($text['ku'] !== '' ? 'ku' : null);
            foreach ($from ? array_keys(array_filter($text, fn ($t) => $t === '')) : [] as $to) {
                $items[$cols[$to]] = ['from' => self::LANGS[$from], 'to' => self::LANGS[$to], 'text' => $text[$from]];
            }
        }
        if (! $items) {
            return;
        }

        try {
            $done = array_filter(array_intersect_key((self::$using ?? self::ask(...))($items), $items), 'is_string');
            foreach ($done as $col => $translation) {
                $record->setAttribute($col, trim($translation));
            }
            $done && self::notify(Notification::make()->success()->title('Translated '.count($done).' '.str('field')->plural(count($done)))
                ->body('Filled in the empty languages. Read them over: they are machine translations.'));
        } catch (Throwable $e) {
            Log::warning('Translation failed: '.$e->getMessage());
            self::notify(Notification::make()->warning()->title('Saved, but not translated')
                ->body('The empty languages were left empty: '.str($e->getMessage())->limit(160)));
        }
    }

    /** One request for every field of the record; the answer is checked against a schema of the same fields. */
    private static function ask(array $items): array
    {
        $client = new Client(apiKey: self::apiKey());
        $message = $client->messages->create(
            model: self::MODEL,
            maxTokens: 16000,
            system: 'You translate texts for the website of Aram Mizuri Architecture, an architecture studio in Erbil, Kurdistan Region of Iraq. '
                .'Translate each item faithfully into the language asked, in a clear, natural, professional tone, using the usual architectural terms of that language. '
                .'Kurdish means Central Kurdish (Sorani) written in Arabic script. Keep names of people, projects and places as they are usually written in that language. '
                .'Keep HTML tags, Markdown, line breaks, numbers and units exactly as they are. Add nothing and leave nothing out.',
            messages: [['role' => 'user', 'content' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
            outputConfig: [
                'effort' => 'medium',
                'format' => ['type' => 'json_schema', 'schema' => [
                    'type' => 'object',
                    'properties' => array_map(fn () => ['type' => 'string'], $items),
                    'required' => array_keys($items),
                    'additionalProperties' => false,
                ]],
            ],
        );
        if ($message->stopReason === 'refusal') {
            throw new \RuntimeException('the translator declined this text');
        }
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                return (array) json_decode($block->text, true, flags: JSON_THROW_ON_ERROR);
            }
        }

        return [];
    }

    private static function notify(Notification $notification): void
    {
        if (Filament::isServing()) {
            $notification->send();
        }
    }
}
