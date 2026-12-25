<?php

namespace App\Filament\Pages;

use App\Models\SiteSetting;
use App\Support\SiteText;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

/**
 * Site content: the words on the website, one section of it at a time (?section=…, the list at the
 * side). Every text is registered in App\Support\SiteText, and its English, Kurdish and Arabic
 * fields come from there, so nothing is wired by hand. They are plain fields of the page's own view:
 * as Filament fields the longest section came to 600 of them and a page of 2 MB. What is not a text
 * (addresses, numbers, pictures, links) stands above them, in Filament's form.
 *
 * Saving stores the section on screen, so the others are never touched.
 */
class ManageSiteContent extends Page
{
    use HasUnsavedDataChangesAlert;   // leaving with changes not saved asks first

    protected string $view = 'filament.pages.manage-site-content';

    protected static ?string $title = 'Site content';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** The section being edited — its slug, kept in the address (?section=). */
    #[Url]
    public string $section = '';

    /** What the search box is looking for, in any section and any language (?find=). */
    #[Url]
    public string $find = '';

    /** Listing the texts still waiting for their Kurdish or Arabic (?missing=1). */
    #[Url]
    public bool $missing = false;

    public const GOOGLE = 'Google';

    /** How many texts a search lists: enough to see that it wants narrowing. */
    public const MOST = 60;

    /**
     * The sections by the part of the site they belong to. A section added
     * later and not placed here shows under "Other" until it is.
     */
    private const GROUPS = [
        'Everywhere' => ['Navigation & UI', 'Footer', 'Search & sharing', self::GOOGLE, 'Saved & sharing', 'Page not found', 'Loading & waiting'],
        'Home page' => ['Hero', 'Map', 'Clients', 'Client quotes', 'Projects gallery', 'Services', 'Process', 'Heritage', 'About', 'Contact'],
        'Projects' => ['Projects page', 'Project page', 'Project overlay', 'Rooms'],
        'For clients' => ['Client rooms', 'Book a visit', 'Client review page', 'Cost estimate', 'Sketch', 'Site boards', 'Holiday cards'],
        'Other pages' => ['Architect page', 'Journal', 'Kurdistan heritage', 'Partners', 'Careers'],
    ];

    /** slug => section name, in the order they appear on the site */
    public static function sections(): array
    {
        return collect([...array_keys(SiteText::tabs()), self::GOOGLE])
            ->mapWithKeys(fn ($name) => [Str::slug($name) => $name])->all();
    }

    /** @return array<string, array<string, string>> group => [slug => section name] */
    public static function groups(): array
    {
        $sections = self::sections();
        $groups = [];
        foreach (self::GROUPS as $group => $names) {
            foreach ($names as $name) {
                $slug = Str::slug($name);
                isset($sections[$slug]) && $groups[$group][$slug] = $name;
            }
        }
        $groups['Other'] = array_diff($sections, ...array_values($groups));

        return array_filter($groups);
    }

    /** The texts with these words, in their name or in any of the three languages: their keys. */
    public static function matches(string $find): array
    {
        $find = trim($find);
        if (mb_strlen($find) < 2) {
            return [];
        }

        return array_keys(array_filter(SiteText::map(), fn (array $def, string $key) => collect([$def['label'], $key, SiteText::en($key), SiteText::ku($key), SiteText::ar($key)])
            ->contains(fn (string $text) => mb_stripos($text, $find) !== false), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * The texts the search box matches, or those missing a translation, each
     * linking straight to its field. Null when neither is asked for.
     *
     * @return list<array{section: string, label: string, url: string, values: array<string, string>, missing: list<string>}>|null
     */
    public function results(): ?array
    {
        if (! $this->missing && mb_strlen(trim($this->find)) < 2) {
            return null;
        }

        $untranslated = SiteText::untranslated();
        $keys = $this->missing ? array_keys($untranslated) : self::matches($this->find);

        return array_map(fn (string $key) => [
            'section' => SiteText::map()[$key]['tab'],
            'label' => SiteText::map()[$key]['label'],
            'url' => static::getUrl(['section' => Str::slug(SiteText::map()[$key]['tab'])]).'#t-'.$key,
            'values' => ['en' => SiteText::en($key), 'ku' => SiteText::ku($key), 'ar' => SiteText::ar($key)],
            'missing' => $untranslated[$key] ?? [],
        ], array_slice($keys, 0, self::MOST));
    }

    /** The name of the section on screen. */
    public function currentSection(): string
    {
        return self::sections()[$this->section] ?? array_values(self::sections())[0];
    }

    /**
     * The section's texts in cards, by the first words of their names: "Form — send
     * button" is in Form, as Send button. Those with no such words, or alone with
     * theirs, come first, under General.
     *
     * @return array<string, array<string, array{name: string, long: bool}>> card => [key => text]; long: it may have lines of its own
     */
    public function cards(): array
    {
        $cards = ['General' => []];
        foreach (SiteText::tabs()[$this->currentSection()] ?? [] as $key => $def) {
            [$card, $name] = str_contains($def[0], ' — ') ? explode(' — ', $def[0], 2) : ['General', $def[0]];
            $cards[$card][$key] = ['name' => Str::ucfirst($name), 'long' => ($def[3] ?? 'text') === 'area'];
        }
        foreach ($cards as $card => $texts) {
            if ($card !== 'General' && count($texts) === 1) {
                $key = array_key_first($texts);
                $cards['General'][$key] = ['name' => SiteText::map()[$key]['label']] + $texts[$key];
                unset($cards[$card]);
            }
        }

        return array_filter($cards);
    }

    public function mount(): void
    {
        if (! isset(self::sections()[$this->section])) {
            $this->section = array_key_first(self::sections());
        }

        $settings = SiteSetting::allKeyed();
        $this->form->fill([
            ...Arr::only($settings, array_keys($this->form->getFlatFields(withHidden: true))),
            ...$this->currentSection() === 'Services'   // picture lists are kept as JSON
                ? array_map(fn ($list) => json_decode((string) $list, true) ?: [], Arr::only($settings, ['services_imgs_1', 'services_imgs_2', 'services_imgs_3'])) : [],
            ...$this->currentSection() === 'Footer' ? ['footer_socials' => socials()] : [],
        ]);

        // an Arabic still missing shows as empty, not as the English that stands in for it
        $untranslated = SiteText::untranslated();
        foreach (SiteText::tabs()[$this->currentSection()] ?? [] as $key => $def) {
            $this->data["{$key}_en"] = SiteText::en($key);
            $this->data["{$key}_ku"] = SiteText::ku($key);
            $this->data["{$key}_ar"] = in_array('ar', $untranslated[$key] ?? [], true) ? '' : SiteText::ar($key);
        }
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema->statePath('data');
    }

    /** What the section has besides its texts. */
    public function form(Schema $schema): Schema
    {
        return $schema->components(match ($this->currentSection()) {
            // the homepage services tabs' pictures, shown in turn (home/brand-services)
            'Services' => [Section::make('Pictures')
                ->description('For each tab on the homepage. They change every 3 seconds, in this order; landscape, about 4 by 3. With none, the cover of the first project that fits is shown.')
                ->schema(array_map(fn (int $n) => FileUpload::make("services_imgs_{$n}")
                    ->label(SiteText::en('services_tab_'.$n))
                    ->image()->multiple()->reorderable()->appendFiles()->panelLayout('grid')
                    ->disk('public')->directory('services')->visibility('public')->maxSize(20480), [1, 2, 3]))],

            'About' => [Section::make('Portrait')->schema([
                TextInput::make('about_portrait_img')->label('Address of the photograph')->maxLength(2000),
            ])],

            // Proof of ownership for Google Search Console and Bing Webmaster
            // Tools: the code each gives for its "HTML tag" method, put on the
            // homepage as a <meta> (partials/site-verification).
            'Search & sharing' => [Section::make('Proof that the website is yours')
                ->description('Asked for by the pages where Google and Bing report how the site is found. Choose their “HTML tag” method and paste the whole tag here, or only its code.')
                ->columns(2)->schema([
                    TextInput::make('google_site_verification')->label('Google Search Console')->maxLength(2000)
                        ->placeholder('<meta name="google-site-verification" …>')
                        ->dehydrateStateUsing(fn ($state) => self::verificationCode($state)),
                    TextInput::make('bing_site_verification')->label('Bing Webmaster Tools')->maxLength(2000)
                        ->placeholder('<meta name="msvalidate.01" …>')
                        ->dehydrateStateUsing(fn ($state) => self::verificationCode($state)),
                ])],

            // The studio's Google Business Profile: its link (the contact
            // map opens it, and search engines are told it is the studio's),
            // the link that opens "write a review" (clients are offered it
            // once they have sent their words), and the rating and number of
            // reviews shown on the homepage. The badge shows once the link
            // and the rating are set.
            self::GOOGLE => [Section::make('Google Business Profile')
                ->description('With the link and the rating here, the rating shows beside the client quotes and the contact map opens your profile. Clients who have sent their words are asked to write them on Google too.')
                ->columns(2)->schema([
                    TextInput::make('google_profile_url')->label('Link to the profile')->url()->maxLength(2000)
                        ->placeholder('https://maps.app.goo.gl/…')->helperText('Google Maps → your studio → Share → Copy link'),
                    TextInput::make('google_review_url')->label('Link for writing a review')->url()->maxLength(2000)
                        ->placeholder('https://g.page/r/…/review')->helperText('Business Profile → Ask for reviews → copy the link'),
                    // numbers, so no length limit: on a number Filament makes it a digits rule, which refuses 4.9
                    TextInput::make('google_rating')->label('Rating')->numeric()->minValue(1)->maxValue(5)
                        ->placeholder('4.9')->helperText('As the profile shows it. Bring it up to date now and then.'),
                    TextInput::make('google_review_count')->label('Number of reviews')->numeric()->minValue(0)->placeholder('23'),
                ])],

            'Contact' => [Section::make('Addresses and numbers')->columns(2)->schema([
                TextInput::make('contact_email_new')->label('E-mail')->maxLength(2000),
                TextInput::make('contact_whatsapp')->label('WhatsApp')->maxLength(2000)->placeholder('+964 750 000 0000')
                    ->helperText('While it is empty, no WhatsApp button shows on the website.'),
                TextInput::make('contact_phone')->label('Phone 1')->maxLength(2000),
                TextInput::make('contact_phone2')->label('Phone 2')->maxLength(2000),
            ])],

            'Footer' => [Section::make('At the bottom of every page')->schema([
                Repeater::make('footer_socials')->label('Social profiles')
                    ->table([TableColumn::make('Name'), TableColumn::make('Address')])
                    ->schema([
                        TextInput::make('label')->label('Name')->required()->placeholder('Facebook')->maxLength(60),
                        TextInput::make('url')->label('Address')->placeholder('https://facebook.com/yourstudio')->maxLength(2000),
                    ])
                    ->reorderable()->addActionLabel('Add a profile')->default([]),
                TextInput::make('footer_kurdish')->label('Kurdish signature')->maxLength(2000)->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ckb'])
                    ->helperText('Shown on the English pages.'),
                Textarea::make('footer_copy')->label('Copyright')->rows(3)->helperText('One line for each row.'),
            ])],

            default => [],
        });
    }

    /**
     * The verification code from whatever was pasted: the whole tag Google or
     * Bing shows (<meta name="…" content="CODE" />) or just the code. Only
     * the characters such codes are made of are kept.
     */
    public static function verificationCode(mixed $state): string
    {
        $state = trim((string) $state);
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $state, $m)) {
            $state = $m[1];
        }

        return preg_replace('/[^A-Za-z0-9_\-]/', '', $state);
    }

    public function save(): void
    {
        $values = $this->form->getState();
        foreach (array_keys(SiteText::tabs()[$this->currentSection()] ?? []) as $key) {
            foreach (['en', 'ku', 'ar'] as $lang) {
                $values["{$key}_{$lang}"] = $this->data["{$key}_{$lang}"] ?? '';
            }
        }

        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                if ($key === 'footer_socials') {
                    SiteSetting::updateOrCreate(
                        ['key' => 'footer_socials'],
                        ['value' => $this->encodeSocials($value), 'group' => 'footer'],
                    );

                    continue;
                }

                SiteSetting::updateOrCreate(['key' => $key], ['value' => is_array($value)
                    ? json_encode(array_values($value), JSON_UNESCAPED_SLASHES)   // picture lists
                    : (string) ($value ?? '')]);
            }
        });

        SiteSetting::flushCache();

        $this->rememberData();   // saved: nothing left to warn about
        Notification::make()->success()->title('Saved')->send();
    }

    /** Normalise repeater rows to a compact JSON array, dropping blank labels. */
    private function encodeSocials(mixed $value): string
    {
        $rows = collect(is_array($value) ? $value : [])
            ->map(fn ($r) => [
                'label' => trim((string) ($r['label'] ?? '')),
                'url' => trim((string) ($r['url'] ?? '')),
            ])
            ->filter(fn ($r) => $r['label'] !== '')
            ->values()
            ->all();

        return json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
