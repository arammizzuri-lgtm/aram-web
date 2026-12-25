<?php

namespace App\Filament\Resources\Projects\Schemas;

use App\Filament\Forms\Components\CalloutPicker;
use App\Filament\Forms\Components\CoverPicker;
use App\Filament\Forms\Components\MapPicker;
use App\Filament\Forms\Parts;
use App\Filament\Pages\ProjectGrid;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Statuses\StatusResource;
use App\Models\Category;
use App\Models\Project;
use App\Models\Status;
use App\Support\Embed;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;

class ProjectForm
{
    /** Voice notes as phones and WhatsApp save them (as the client quotes take them). */
    private const AUDIO_TYPES = [
        'audio/ogg', 'audio/opus', 'application/ogg', 'audio/mpeg', 'audio/mp3',
        'audio/mp4', 'audio/x-m4a', 'audio/m4a', 'audio/aac', 'audio/x-aac',
        'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/webm',
        // an .m4a is often taken for a video by its first bytes
        'video/mp4',
    ];

    public static function configure(Schema $schema): Schema
    {
        // The parts of a project down the side; the one open stays in the address, so
        // a reload keeps you where you were. A field left wrong in another part opens it.
        return $schema->components([
            Tabs::make('Project')->vertical()->contained(false)->persistTabInQueryString()->columnSpanFull()->tabs([
                Tab::make('Details')->icon(Heroicon::OutlinedInformationCircle)->schema(self::details()),
                Tab::make('Place')->icon(Heroicon::OutlinedMapPin)->schema(self::place()),
                Tab::make('Story')->icon(Heroicon::OutlinedDocumentText)->schema(self::story()),
                Tab::make('Photographs')->icon(Heroicon::OutlinedPhoto)->schema(self::photographs()),
                Tab::make('More on the page')->icon(Heroicon::OutlinedSquaresPlus)->schema(self::more()),
                Tab::make('Publishing')->icon(Heroicon::OutlinedGlobeAlt)->schema(self::publishing()),
            ]),
        ]);
    }

    /** What it is: its name, type, state, year and size. */
    private static function details(): array
    {
        $list = fn (string $words, string $resource) => new HtmlString($words.' <a href="'.e($resource::getUrl()).'" target="_blank">Edit the list</a>');

        return [
            Section::make('The project')->columns(2)->schema([
                Parts::languages('name', 'Name', max: 160, each: fn ($field, string $lang) => $field->required($lang === 'en')),
                Select::make('categories')->label('Categories')
                    ->multiple()->options(fn () => Category::options())->required()->native(false)
                    ->helperText(fn () => $list('Every one that fits. The first is the label on its card.', CategoryResource::class)),
                Select::make('status')->options(fn () => Status::options())->required()->native(false)
                    ->helperText(fn () => $list('How far it is.', StatusResource::class)),
                // Kurdish and Arabic pages: blank shows the English
                Parts::languages('typology', 'Typology', max: 120, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Cultural / Civic' : null)),
                TextInput::make('year')->maxLength(40)->placeholder('2022 – 2024'),
                TextInput::make('area')->label('Plot area')->maxLength(40)->suffix('m²')->placeholder('8,400')
                    // show the bare number while editing; store it with the unit
                    ->formatStateUsing(fn (?string $state): ?string => self::stripAreaUnit($state))
                    ->dehydrateStateUsing(fn (?string $state): ?string => self::formatArea($state)),
            ]),
        ];
    }

    /** Where it is, and its pin. */
    private static function place(): array
    {
        return [
            Section::make('Where it is')->columns(3)->schema([
                TextInput::make('city')->maxLength(120)->placeholder('Erbil')
                    ->helperText('Counted in the “Cities” figure on the site.'),
                TextInput::make('country')->maxLength(120)->placeholder('Kurdistan Region')
                    ->helperText('Counted in the “Countries” figure.'),
                TextInput::make('neighbourhood')->label('Neighbourhood')->maxLength(120)->placeholder('Kawrgusk')
                    ->helperText('Shown on the map when the project is opened.'),
                Grid::make(2)->columnSpanFull()->schema([
                    TextInput::make('location_ku')->label('The whole place in one line (Kurdish)')->maxLength(191)
                        ->helperText('Left empty, the English place is shown.')
                        ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ckb']),
                    TextInput::make('location_ar')->label('The whole place in one line (Arabic)')->maxLength(191)
                        ->placeholder('فيوتشر سيتي، أربيل، كوردستان')
                        ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ar']),
                ]),
            ]),
            Section::make('On the map')->schema([
                // The map picker writes to these; kept as hidden fields so they still
                // persist to the lat/lng columns and drive the public site map.
                Hidden::make('lat'),
                Hidden::make('lng'),
                MapPicker::make('map_picker')->label('Its pin')
                    ->helperText('The pin on the site’s map. Without one, the project is not on it.'),
            ]),
        ];
    }

    /** The words: what it is, the architect's own, and what it is made of. */
    private static function story(): array
    {
        return [
            Section::make('In words')->schema([
                Parts::languages('desc', 'Description', 7),
                Parts::languages('narrative', 'Architect’s narrative', 4, 'Shown as a quotation on the project’s page, in this language only.'),
            ]),
            Section::make('Materials')->schema([
                // Written the same way on every project, a material on a project's
                // page opens the others built with it — so the ones already used
                // are offered as they are typed.
                TagsInput::make('materials')->hiddenLabel()->placeholder('Add a material and press Enter')
                    ->suggestions(fn () => Project::query()->pluck('materials')->flatten()->filter()->unique()->sort()->values()->all())
                    ->helperText('Pick one already used on another project where it is the same: the page then links to every project built with it.'),
            ]),
        ];
    }

    /** The photographs, the cover among them, the notes on them, and render against built. */
    private static function photographs(): array
    {
        return [
            Section::make('Photographs')
                // the cover and the notes are chosen on photographs already saved
                ->description(fn (string $operation): string => 'Drag them into the order of the gallery.'.($operation === 'create'
                    ? ' Once the project is saved, its cover is chosen here and notes are put on them.' : ''))
                ->schema([
                    FileUpload::make('uploads')
                        ->hiddenLabel()
                        ->multiple()->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif'])
                        ->reorderable()->appendFiles()
                        ->directory('projects')->disk('public')->visibility('public')
                        // Small thumbnails in a grid so every image is visible at
                        // a glance and can be drag-reordered to set the gallery order.
                        ->panelLayout('grid')
                        ->imagePreviewHeight('110')
                        ->openable()
                        ->imageEditor(),
                    // The picker below writes to these; kept as hidden so they persist.
                    // The focal point defaults to the centre — on create there are
                    // no images yet, so the picker never runs and would otherwise
                    // leave these null against their NOT NULL columns.
                    Hidden::make('cover'),
                    Hidden::make('cover_x')->default(50),
                    Hidden::make('cover_y')->default(50),
                ]),

            Section::make('Card cover & focal point')
                ->hiddenOn('create')
                ->schema([CoverPicker::make('cover_picker')->hiddenLabel()]),

            Section::make('From another website')
                ->description('Photographs that stay where they are, by their address. They come after the ones above.')
                ->collapsible()->collapsed(fn (?Project $record) => ! collect($record?->imgs)->contains(fn ($img) => str_starts_with((string) $img, 'http')))
                ->schema([
                    Repeater::make('image_links')->hiddenLabel()
                        ->table([TableColumn::make('Address of the photograph')])
                        ->schema([TextInput::make('url')->url()->required()->placeholder('https://…')])
                        ->addActionLabel('Add an address')
                        ->reorderable()->defaultItems(0),
                ]),

            Section::make('Notes on the photographs')
                ->description('What a visitor would ask about: a material, a detail, why a window is where it is. Each is a numbered point on the project’s page.')
                ->collapsible()
                ->hiddenOn('create')
                ->schema([
                    CalloutPicker::make('callouts')->hiddenLabel()->columnSpanFull(),
                ]),

            Section::make('Render and built')
                ->description('A render and a photograph of the finished building from the same angle, with a slider between them. Shown when both are here.')
                ->columns(2)
                ->collapsible()
                ->schema([
                    FileUpload::make('compare_before')->label('Render')
                        ->image()->directory('projects/compare')->disk('public')->visibility('public')
                        ->imagePreviewHeight('160')->openable(),
                    FileUpload::make('compare_after')->label('Built (photograph)')
                        ->image()->directory('projects/compare')->disk('public')->visibility('public')
                        ->imagePreviewHeight('160')->openable(),
                ]),
        ];
    }

    /** Whether, where and how it shows on the site. */
    private static function publishing(): array
    {
        return [
            Section::make('On the website')->columns(2)->schema([
                Parts::live()->helperText('Off, it stays here and nobody sees it.'),
                Toggle::make('map_only')->label('Only a pin on the map')->default(false)
                    ->helperText('For a project without photographs: a pin with its title, type, year, plot area and place, counted in the site’s figures, and no card among the works.'),
                Select::make('size')->label('Size of its tile')
                    ->options([
                        'default' => 'Auto: the homepage rows choose by its place',
                        'small' => 'Small: 1 × 1',
                        'large' => 'Large, featured: 2 × 2',
                        'wide' => 'Wide: 2 × 1',
                    ])->default('default')->required()->native(false)
                    ->helperText(fn () => new HtmlString('On the homepage and the projects page. <a href="'.e(ProjectGrid::getUrl()).'" target="_blank">See the rows</a>')),
                TextInput::make('num')->label('Number')->maxLength(10)
                    // Pre-filled with the next number in upload order, so the
                    // sequence keeps itself. Clearing it hands the job back to
                    // the model; typing your own number overrides both.
                    ->default(fn (): string => Project::nextNum())
                    ->placeholder(fn (): string => Project::nextNum())
                    ->helperText('Given in the order projects are added. Change it only for a number of your own.'),
                TextInput::make('slug')
                    ->label('Page address')
                    ->prefix(fn (): string => url('/projects').'/')
                    ->maxLength(191)
                    ->unique(ignoreRecord: true)
                    ->placeholder('made from the English name')
                    ->helperText('The Kurdish page is the same address under /ku, the Arabic under /ar. Changing it breaks links already shared.')
                    ->columnSpanFull(),
            ]),
        ];
    }

    /** Below the story: sections, the architect's voice, films and tours. */
    private static function more(): array
    {
        return [
            Section::make('Sections')
                ->description('More to tell, below the story, in this order. “Photographs” puts the next ones of the gallery between two sections; those not placed follow the last. In a text: an empty line between paragraphs, "- " for a list, "## " for a small heading, **bold**, *italic*.')
                ->collapsible()
                ->schema([
                    Builder::make('sections')->hiddenLabel()
                        ->blocks(self::blocks())
                        ->collapsible()->collapsed(fn (?array $state) => filled($state))
                        ->cloneable()->reorderableWithButtons()->blockNumbers(false)
                        ->addActionLabel('Add a section')
                        ->columnSpanFull(),
                ]),

            Section::make('The architect’s voice')
                ->description('A minute about this project, recorded on your phone. It plays under the story; a page in the other language plays the one there is and says so.')
                ->columns(2)
                ->collapsible()
                ->schema([
                    FileUpload::make('voice_ku')->label('In Kurdish')
                        ->disk('public')->directory('projects/voices')
                        ->acceptedFileTypes(self::AUDIO_TYPES)->mimeTypeMap(['opus' => 'audio/ogg', 'm4a' => 'audio/mp4'])
                        ->maxSize(15360),
                    FileUpload::make('voice_en')->label('In English')
                        ->disk('public')->directory('projects/voices')
                        ->acceptedFileTypes(self::AUDIO_TYPES)->mimeTypeMap(['opus' => 'audio/ogg', 'm4a' => 'audio/mp4'])
                        ->maxSize(15360)
                        ->helperText('WhatsApp’s own .opus files play on Android, computers and iPhones with iOS 18.4 or newer; an .m4a or .mp3 plays everywhere.'),
                ]),

            Section::make('Film & 360° tours')
                ->description('A link from YouTube, Vimeo, Matterport or Kuula. It plays on the project’s page when a visitor presses play.')
                ->collapsible()
                ->schema([
                    Repeater::make('media')->hiddenLabel()
                        ->schema([
                            TextInput::make('url')->label('Link')->required()->url()
                                ->placeholder('https://www.youtube.com/watch?v=…')
                                ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                                    if (! Embed::parse($value)) {
                                        $fail('This link is not one the site can play. Use a YouTube, Vimeo, Matterport or Kuula address.');
                                    }
                                })
                                ->columnSpanFull(),
                            TextInput::make('caption_en')->label('Caption in English')->maxLength(160),
                            TextInput::make('caption_ku')->label('Caption in Kurdish')->maxLength(160)
                                ->extraInputAttributes(['dir' => 'rtl', 'lang' => 'ckb']),
                        ])
                        ->columns(2)
                        ->addActionLabel('Add a film or tour')
                        ->reorderable()->collapsible()->defaultItems(0)
                        ->itemLabel(fn (array $state): ?string => Embed::parse($state['url'] ?? null)
                            ? ucfirst(Embed::parse($state['url'])['provider']).($state['caption_en'] ? ' — '.$state['caption_en'] : '')
                            : null),
                ]),
        ];
    }

    /** The kinds of section a project's page can be given (Project::BLOCKS). */
    private static function blocks(): array
    {
        return [
            Block::make('text')->label(Parts::kind('Text', fn (array $s) => $s['heading_en'] ?? null))
                ->schema([
                    Parts::languages('heading_en', 'Heading'),
                    Parts::languages('body_en', 'Text', 8),
                ]),
            Block::make('quote')->label('Statement')
                ->schema([
                    Parts::languages('text_en', 'One strong line', 3),
                    Parts::languages('by_en', 'Who said it (optional)'),
                ]),
            Block::make('figures')->label('Figures')
                ->schema([
                    Parts::languages('heading_en', 'Heading (optional)'),
                    Repeater::make('items')->label('Figures')->schema([
                        TextInput::make('value')->label('Figure')->required()->maxLength(40)->placeholder('1,200 m²'),
                        Parts::languages('label_en', 'What it counts'),
                    ])->addActionLabel('Add a figure')->reorderable()->defaultItems(1)->maxItems(6)
                        ->itemLabel(fn (array $state): ?string => $state['value'] ?? null),
                ]),
            Block::make('photos')->label(Parts::kind('Photographs', fn (array $s) => filled($s['count'] ?? null) ? 'the next '.$s['count'] : 'all the rest'))
                ->schema([
                    TextInput::make('count')->label('How many photographs here')->numeric()->minValue(1)->maxValue(40)
                        ->helperText('The next photographs of the gallery, in its order. Left empty: all that remain.'),
                ]),
            Block::make('image')->label(Parts::kind('Drawing or diagram', fn (array $s) => $s['caption_en'] ?? null))
                ->schema([
                    FileUpload::make('image')->label('A plan, section, diagram or sketch')->image()->required()
                        ->directory('projects/sections')->disk('public')->visibility('public')
                        ->imagePreviewHeight('160')->openable()->maxSize(20480),
                    Parts::languages('caption_en', 'Caption'),
                    Toggle::make('sheet')->label('On a drawing sheet')->default(true)
                        ->helperText('Whole, on a pale sheet with a thin frame, for line drawings. Off: edge to edge, as a photograph.'),
                ]),
        ];
    }

    /** Drop a trailing m² / m2 / m^2 unit so the field edits the bare number. */
    private static function stripAreaUnit(?string $state): ?string
    {
        if ($state === null) {
            return null;
        }

        $out = preg_replace('/\s*(m²|m2|m\^2)\s*$/iu', '', $state);

        return trim($out ?? $state);
    }

    /** Store the area with the unit appended, thousands-separating a plain number. */
    private static function formatArea(?string $state): ?string
    {
        $n = self::stripAreaUnit($state);
        if ($n === null || $n === '') {
            return null;
        }

        $bare = str_replace(',', '', $n);
        if (preg_match('/^\d+$/', $bare)) {
            $n = number_format((int) $bare);
        }

        return $n.' m²';
    }
}
