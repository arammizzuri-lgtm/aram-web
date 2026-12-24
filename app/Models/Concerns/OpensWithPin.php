<?php

namespace App\Models\Concerns;

use App\Models\ClientRoom;
use App\Support\SiteText;
use Illuminate\Support\Str;

/**
 * A secret link and a 4-digit PIN, in the person's own language: a client
 * room's, and that of each person added to it (RoomMember). The PIN is kept
 * encrypted, not hashed: the studio has to be able to read it out. Both have
 * a name and a phone (a room's are its client's).
 */
trait OpensWithPin
{
    protected static function bootOpensWithPin(): void
    {
        static::creating(function ($record) {
            $record->token = $record->token ?: static::newToken();
            $record->pin = $record->pin ?: static::newPin();
        });
    }

    public static function newToken(): string
    {
        return Str::random(40);
    }

    public static function newPin(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** Its address, in the person's language unless told otherwise. */
    public function url(?string $lang = null, string $path = ''): string
    {
        return site_url('/room/'.$this->token.$path, $lang ?? $this->lang);
    }

    /**
     * What a phone keeps to say it has been let in: tied to this link and
     * this PIN, so a new link or a new PIN locks every phone out again.
     */
    public function accessKey(): string
    {
        return hash_hmac('sha256', $this->id.'|'.$this->token.'|'.$this->pin, (string) config('app.key'));
    }

    public function accessCookie(): string
    {
        return ($this instanceof ClientRoom ? 'room_' : 'room_m').$this->id;
    }

    /**
     * Whether $pin is the one. A Kurdish phone keyboard types ٤٥٦٧ (or the
     * Persian ۴۵۶۷) for 4567, so those count as the same digits.
     */
    public function pinMatches(string $pin): bool
    {
        $pin = strtr($pin, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);

        return hash_equals((string) $this->pin, (string) preg_replace('/\D/', '', $pin));
    }

    /** A WhatsApp chat with them, opening with $text — or null without a phone. */
    public function whatsappUrl(?string $text = null): ?string
    {
        $digits = phone_digits($this->phone);

        return $digits ? 'https://wa.me/'.$digits.(filled($text) ? '?text='.rawurlencode($text) : '') : null;
    }

    /** A site text (room_invite_text, room_news_text…) in their language, with its {name} {project} {url} {pin} filled in. */
    public function message(string $key, array $with = []): string
    {
        $project = ($this instanceof ClientRoom ? $this : $this->room)->project;

        return strtr(SiteText::in($key, $this->lang), $with + [
            '{name}' => $this->name,
            '{project}' => (string) bi_record($this->lang, $project->name, $project->name_ku ?: $project->name, $project->name_ar),
            '{url}' => $this->url(),
            '{pin}' => $this->pin,
        ]);
    }
}
