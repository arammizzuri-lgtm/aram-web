<?php

namespace App\Filament\Resources\Testimonials\Schemas;

use App\Filament\Forms\Parts;
use App\Models\Client;
use App\Models\Project;
use App\Models\Testimonial;
use App\Support\ReadAloud;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ViewField;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class TestimonialForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Quote')->vertical()->contained(false)->persistTabInQueryString()->columnSpanFull()->tabs([
                Tab::make('Quote')->icon(Heroicon::OutlinedChatBubbleLeftRight)->schema([
                    Section::make('What they said')
                        ->description('In the client’s own words: no translation is made of them.')
                        ->schema([
                            Parts::languages('quote_en', 'Quote', 5, each: fn ($field, string $lang) => $lang === 'en'
                                ? $field->requiredWithout('quote_ku')->validationAttribute('quote') : $field),
                            TextEntry::make('reading_status')->label('Read aloud')
                                ->visibleOn('edit')
                                ->state(fn (Testimonial $record) => self::readingStatus($record))
                                ->hintAction(
                                    Action::make('readNow')->label('Read the Kurdish now')->icon(Heroicon::OutlinedArrowPath)
                                        ->visible(fn (Testimonial $record) => ReadAloud::kurdishReady() && filled($record->quote_ku) && $record->voiceUrl() === null)
                                        ->action(function (Testimonial $record) {
                                            $error = $record->refreshReading();
                                            $error === null
                                                ? Notification::make()->success()->title('The Kurdish words are read')->send()
                                                : Notification::make()->danger()->title('They could not be read')->body($error)->persistent()->send();
                                        }),
                                ),
                        ]),
                    Section::make('Who said it')
                        ->columns(2)
                        ->schema([
                            Parts::languages('person_name', 'Name', max: 120, each: fn ($field, string $lang) => $field->required($lang === 'en')),
                            Parts::languages('person_role_en', 'Role', max: 120, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Owner, Managing Director, Homeowner' : null)),
                            Select::make('client_id')->label('Their company')
                                ->options(fn () => Client::query()->orderBy('sort_order')->pluck('name', 'id'))
                                ->searchable()->native(false)
                                ->helperText('One of your client logos, named after the role: “Owner, Empire World”.'),
                            Select::make('project_id')->label('About the project')
                                ->options(fn () => Project::query()->orderBy('sort_order')->pluck('name', 'id'))
                                ->searchable()->native(false)
                                ->helperText('The quote is also on that project’s page.'),
                        ]),
                ]),
                Tab::make('Voice & portrait')->icon(Heroicon::OutlinedMicrophone)->schema([
                    Section::make('Their voice and portrait')
                        ->description('Their voice note plays beside the quote, and their photo becomes a pencil drawing that draws itself while they speak. The photo itself is never on the website.')
                        ->columns(2)
                        ->schema([
                            Toggle::make('media_consent')->label('They agreed to publish their voice and portrait')
                                ->helperText('Neither is on the website until this is on. Keep their “yes” in WhatsApp.')
                                ->columnSpanFull(),
                            FileUpload::make('voice')->label('Voice note')
                                ->disk('public')->directory('testimonials/voices')
                                ->acceptedFileTypes([
                                    'audio/ogg', 'audio/opus', 'application/ogg', 'audio/mpeg', 'audio/mp3',
                                    'audio/mp4', 'audio/x-m4a', 'audio/m4a', 'audio/aac', 'audio/x-aac',
                                    'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/webm',
                                    // an .m4a is often taken for a video by its first bytes
                                    'video/mp4',
                                ])
                                ->mimeTypeMap(['opus' => 'audio/ogg', 'm4a' => 'audio/mp4'])
                                ->maxSize(10240)
                                ->helperText('The best 15–30 seconds. An .m4a or .mp3 plays everywhere; the .opus file WhatsApp saves does not on iPhones older than iOS 18.4.'),
                            FileUpload::make('portrait')->label('Their photo')
                                ->disk(Testimonial::PHOTO_DISK)->directory('testimonials/photos')->visibility('private')
                                ->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                                ->imageEditor()->imageEditorAspectRatios(['1:1'])->imageCropAspectRatio('1:1')
                                // shrunk in the browser before it is sent: quicker on a phone, and a
                                // full-size phone photo is more than the drawing can open on the host
                                ->imageResizeMode('contain')->imageResizeTargetWidth('1200')->imageResizeTargetHeight('1200')
                                ->imageResizeUpscale(false)
                                ->maxSize(12288)
                                ->helperText('Well lit, facing the camera, cropped close round the face (the pencil). Save, and it is drawn here.'),
                            // drawn in this browser from the saved photo, beside it (portrait-drawer.js)
                            ViewField::make('drawing')->label('The drawing')
                                ->view('filament.portrait-drawer')
                                ->visible(fn (?Testimonial $record) => filled($record?->portrait))
                                ->dehydrated(false)->columnSpanFull(),
                        ]),
                ]),
                Tab::make('Publishing')->icon(Heroicon::OutlinedGlobeAlt)->schema([
                    Section::make('On the website')->schema([
                        Parts::live(),
                        CheckboxList::make('show_on')->label('In which languages of the site')
                            ->options(Testimonial::LANGS)->columns(3)->required()
                            ->helperText('Where it has no words of that language, the client’s own words show as they gave them.')
                            // never chosen (a review just sent in): the languages it is written in
                            ->afterStateHydrated(fn (CheckboxList $component, ?Testimonial $record) => $record?->show_on === null
                                ? $component->state($record ? $record->shownLanguages() : array_keys(Testimonial::LANGS)) : null),
                    ]),
                ]),
            ]),
        ]);
    }

    /** How this quote is read aloud on the website, if it is: a line of text, or the Kurdish recording to hear. */
    private static function readingStatus(Testimonial $record): HtmlString|string
    {
        if ($record->voiceUrl() !== null) {
            return 'Not needed — their own voice note plays instead.';
        }
        if (! ReadAloud::enabled()) {
            return 'Switched off in Settings → Read aloud.';
        }
        $english = filled($record->quote_en) ? 'English: read by the visitor’s phone or computer.' : '';
        if (blank($record->quote_ku)) {
            return $english;
        }
        if ($url = $record->readingUrl()) {
            return new HtmlString(e($english).'<div style="margin-top:6px">Kurdish:</div>'
                .'<audio controls preload="none" style="width:100%;max-width:420px;margin-top:4px" src="'.e($url).'"></audio>');
        }

        return trim($english.' Kurdish: '.(ReadAloud::kurdishReady()
            ? 'not read yet — “Read the Kurdish now” shows why, if it cannot be.'
            : 'not read — add a kurdishtts.com key in Settings → Read aloud.'));
    }
}
