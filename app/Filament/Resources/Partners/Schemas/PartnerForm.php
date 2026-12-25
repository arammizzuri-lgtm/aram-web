<?php

namespace App\Filament\Resources\Partners\Schemas;

use App\Filament\Forms\Components\MapPicker;
use App\Filament\Forms\Parts;
use App\Models\Partner;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PartnerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Partner')->vertical()->contained(false)->persistTabInQueryString()->columnSpanFull()->tabs([
                Tab::make('Partner')->icon(Heroicon::OutlinedBuildingOffice2)->schema([
                    // an application from the website: who sent it and what they wrote (never shown publicly)
                    Section::make('Application from the website')->columns(3)
                        ->description('Sent with the “Become a partner” form; only you see it. Check their details, then put them live under Publishing.')
                        ->visible(fn ($record) => $record && ($record->is_application || filled($record->contact_person) || filled($record->email)))
                        ->schema([
                            TextInput::make('contact_person')->label('Contact person')->maxLength(120),
                            TextInput::make('email')->label('Email')->email()->maxLength(190),
                            TextInput::make('applied_at')->label('Applied')->disabled()->dehydrated(false)
                                ->formatStateUsing(fn ($state) => $state ? \Illuminate\Support\Carbon::parse($state)->timezone('Asia/Baghdad')->format('j M Y, H:i') : '—'),
                            Textarea::make('message')->label('Their message')->rows(4)->columnSpanFull(),
                        ]),
                    Section::make('The partner')->columns(2)->schema([
                        TextInput::make('name')->label('Name')->required()->maxLength(120),
                        Select::make('category')->label('Trade')->options(Partner::categoryOptions())
                            ->default('other')->required()->native(false),
                        Parts::languages('description_en', 'What they bring, in one line', max: 200, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Natural stone for façades and floors' : null)),
                        FileUpload::make('logo')->label('Logo')->image()
                            ->directory('partners')->disk('public')->visibility('public')->imagePreviewHeight('80')
                            ->helperText('Any logo file. The logo wall shows a white version the site makes; the original shows when the partner is opened.')
                            ->columnSpanFull(),
                        Select::make('projects')->label('Projects together')->relationship('projects', 'name')
                            ->multiple()->preload()->searchable()
                            ->helperText('Shown with photographs when a visitor opens the partner.')->columnSpanFull(),
                    ]),
                ]),
                Tab::make('Their words')->icon(Heroicon::OutlinedChatBubbleLeftRight)->schema([
                    Section::make('Their words')
                        ->description('A sentence from the partner about working with the studio. Empty, nothing is shown.')
                        ->schema([
                            Parts::languages('quote_en', 'Quote', 4),
                            TextInput::make('quote_by')->label('Who said it')->maxLength(120)->placeholder('Karwan Ali'),
                            Parts::languages('quote_role_en', 'Their role', max: 160, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Sales Director' : null)),
                        ]),
                ]),
                Tab::make('Contact')->icon(Heroicon::OutlinedPhone)->schema([
                    Section::make('How clients reach them')->columns(2)
                        ->description('Shown when a visitor opens the partner. What is empty is left out.')
                        ->schema([
                            TextInput::make('phone')->label('Phone')->tel()->maxLength(40)->placeholder('+964 750 000 0000'),
                            Toggle::make('whatsapp')->label('This number is on WhatsApp')->inline(false),
                            TextInput::make('website')->label('Website')->maxLength(255)->placeholder('www.example.com')->columnSpanFull(),
                            Parts::languages('address_en', 'Address', max: 255, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? '100m Street, Erbil' : null)),
                        ]),
                    Section::make('Showroom')->schema([
                        Hidden::make('lat'),
                        Hidden::make('lng'),
                        MapPicker::make('map_picker')->label('Its pin')
                            ->helperText('Their showroom or office. Leave it if they have none.'),
                    ]),
                ]),
                Tab::make('Badge & visits')->icon(Heroicon::OutlinedCheckBadge)->visible(fn ($record) => (bool) $record?->exists)->schema([
                    Section::make('What visitors did')->schema([View::make('filament.partners.stats')]),
                    Section::make('Website badge')
                        ->description('An “Official partner” badge for their own website. It leads to their page here, and every visit through it is counted.')
                        ->schema([View::make('filament.partners.badge')]),
                ]),
                Tab::make('Publishing')->icon(Heroicon::OutlinedGlobeAlt)->schema([
                    Section::make('On the website')->columns(2)->schema([
                        Parts::live()->inline(false),
                        TextInput::make('sort_order')->label('Order in the list')->numeric()->default(fn () => (int) Partner::max('sort_order') + 1),
                    ]),
                ]),
            ]),
        ]);
    }
}
