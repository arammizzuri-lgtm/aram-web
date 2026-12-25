<?php

namespace App\Filament\Resources\Essays\Schemas;

use App\Filament\Forms\Parts;
use App\Filament\Resources\Landmarks\Schemas\LandmarkForm;
use App\Models\Drawing;
use App\Models\Essay;
use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;

/**
 * The admin's form for a journal essay: its title, line and cover for the
 * card, then the page as sections — the same kinds a heritage landmark's page
 * is made of, less the map, the UNESCO panel and related landmarks, and for an
 * essay on buildings the journal's own: figures at the top, chapters, plates
 * (blocks()). Every text three times: English, Kurdish, Arabic (the English
 * stands in where a translation is left empty).
 */
class EssayForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Essay')->vertical()->contained(false)->persistTabInQueryString()->columnSpanFull()->tabs([
                Tab::make('Essay')->icon(Heroicon::OutlinedDocumentText)->schema([
                    Section::make('Title and line')->description('The top of the page, and its card in the journal.')->schema([
                        Parts::languages('title_en', 'Title', max: 200, each: fn ($field, string $lang) => $field->required($lang === 'en')),
                        Parts::languages('summary_en', 'One line under it', 3),
                    ]),
                    Section::make('Cover')->columns(2)->schema([
                        FileUpload::make('image')->label('Photograph')->image()
                            ->disk('public')->directory('journal')->visibility('public')->imagePreviewHeight('160')->maxSize(20480)
                            ->helperText('Landscape, your own or one you may use. It is on the card, at the top of the page and in shared links.')
                            ->columnSpanFull(),
                        TextInput::make('image_credit')->label('Whose photograph')->maxLength(200),
                        TextInput::make('image_source')->label('Link to its source')->url()->maxLength(300),
                    ]),
                ]),
                Tab::make('The page')->icon(Heroicon::OutlinedNewspaper)->schema([
                    Section::make('The page')->contained(false)
                        ->description('Its sections, in the order they are read. In a text: an empty line between paragraphs, "- " for a list, "> " for a quotation, "## " for a small heading, **bold**, *italic*, [a link](https://…).')
                        ->schema([
                            Builder::make('sections')->hiddenLabel()
                                ->blocks([...LandmarkForm::blocks(Essay::BLOCKS), ...self::blocks()])
                                ->collapsible()->collapsed(fn (?array $state) => filled($state))
                                ->cloneable()->reorderableWithButtons()->blockNumbers(false)
                                ->blockPickerColumns(2)->blockPickerWidth('2xl')
                                ->addActionLabel('Add a section'),
                        ]),
                ]),
                Tab::make('Card and ending')->icon(Heroicon::OutlinedRectangleStack)->schema([
                    Section::make('A drawing on the card')
                        ->description('For an essay with plates and no cover photograph: its card shows a plan and a section of its own, with a title block.')
                        ->schema([
                            Grid::make(2)->schema([
                                Select::make('extras.cover_plan')->label('Plan')->options(fn () => Drawing::options())->searchable(),
                                Select::make('extras.cover_section')->label('Section')->options(fn () => Drawing::options())->searchable(),
                            ]),
                            LandmarkForm::tri('extras.kicker', 'Small line', help: 'In capitals, e.g. ERBIL CITADEL'),
                            LandmarkForm::tri('extras.line1', 'Title, first line'),
                            LandmarkForm::tri('extras.line2', 'Title, second line'),
                            LandmarkForm::tri('extras.note', 'Count', help: 'e.g. 12 PLANS · 5 SECTIONS'),
                            TextInput::make('extras.code')->label('Sheet code')->maxLength(40)->placeholder('CH-01 — CH-08'),
                        ]),
                    Section::make('At the end of the page')->schema([
                        LandmarkForm::tri('extras.byline', 'Byline, beside the date', help: 'e.g. ARAM MIZURI RESEARCH'),
                        LandmarkForm::tri('extras.credit', 'Credit, under the summary', true, 2, '**bold**, [a link](https://…).'),
                        LandmarkForm::tri('extras.link', 'A button at the end'),
                        Grid::make(2)->schema([
                            TextInput::make('extras.link_url')->label('Where the button leads')->maxLength(300)
                                ->helperText('A page of this site from its first slash (/kurdistan-heritage), kept in the reader’s language, or a full https:// link.'),
                            TextInput::make('extras.about')->label('The building or place it is about')->maxLength(200)->placeholder('Erbil Citadel')
                                ->helperText('For search engines.'),
                        ]),
                    ]),
                ]),
                Tab::make('Publishing')->icon(Heroicon::OutlinedGlobeAlt)->schema([
                    Section::make('On the website')->columns(2)->schema([
                        Parts::live()->default(false)->inline(false)->helperText('Off, it is a draft: only Preview shows it.'),
                        DatePicker::make('date')->label('Date')->required()->default(now()),
                        TextInput::make('slug')->label('Page address')->prefix('/journal/')->maxLength(120)
                            ->rules(['nullable', 'regex:/^[a-z0-9-]+$/'])
                            ->rule(fn (?Essay $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                                if (filled($value) && ! Essay::slugIsFree($value, $record?->id)) {
                                    $fail('Another page of the journal has this address.');
                                }
                            })
                            ->placeholder('made from the English title')
                            ->helperText('Small letters, digits and hyphens.')->columnSpanFull(),
                    ]),
                ]),
            ]),
        ]);
    }

    /**
     * The journal's own sections, for an essay on buildings (heritage/blocks: count, chapter, plates):
     * figures at the top, chapters made of parts, and plates with their drawings, legend and facts.
     */
    public static function blocks(): array
    {
        $tri = [LandmarkForm::class, 'tri'];
        $list = fn (string $name, string $label, array $schema, string $add, string $title = 'title') => Repeater::make($name)->label($label)->schema($schema)
            ->itemLabel(fn (array $state) => LandmarkForm::words($state[$title.'_en'] ?? '', 6) ?: null)
            ->reorderable()->collapsible()->collapsed()->cloneable()->defaultItems(0)->addActionLabel($add);
        $drawings = fn (string $name, string $label, bool $plans) => $list($name, $label, [
            Select::make('drawing')->label('Drawing')->options(fn () => Drawing::options())->searchable()->required()
                ->helperText('The essays\' own drawings, or a plan traced in Journal → Drawings.'),
            $tri('caption', 'Caption under it', help: $plans ? 'e.g. "Ground floor"' : 'e.g. "Long section"'),
            ...($plans ? [Toggle::make('wide')->label('Wide: the whole width of the plate')] : []),
        ], 'Add a drawing', 'caption');

        return [
            Block::make('count')->label('Figures at the top')->icon(Heroicon::OutlinedHashtag)->schema([
                $list('items', 'Figures', [$tri('label', 'Word'), TextInput::make('value')->label('Figure')->required()->maxLength(40)->placeholder('12')], 'Add a figure', 'label'),
            ]),

            Block::make('chapter')->label(Parts::kind('Chapter', fn (array $s) => $s['heading_en'] ?? null))
                ->icon(Heroicon::OutlinedBookOpen)->schema([
                    Select::make('style')->label('Kind')->default('text')->native(false)
                        ->options(['text' => 'Text', 'sources' => 'Sources: the reading list, left to right']),
                    $tri('heading', 'Heading'),
                    Builder::make('parts')->label('Parts, in the order they are read')->blocks([
                        Block::make('paragraphs')->label(Parts::kind('Paragraphs', fn (array $s) => LandmarkForm::words($s['text_en'] ?? '')))
                            ->schema([$tri('text', 'Paragraphs', true, 8, 'A blank line between paragraphs; **bold**, *italic*, [a link](https://…).')]),
                        Block::make('note')->label(Parts::kind('Note', fn (array $s) => LandmarkForm::words($s['text_en'] ?? '')))
                            ->schema([$tri('text', 'Note, on a gold rule', true, 4)]),
                        Block::make('quote')->label('Quotation')->schema([$tri('text', 'Quotation', true, 3), $tri('cite', 'Whose words')]),
                        Block::make('list')->label(Parts::kind('List', fn (array $s) => count($s['items'] ?? [])))->schema([
                            Select::make('style')->label('Kind')->default('terms')->native(false)
                                ->options(['terms' => 'Terms: a word and what it means', 'build' => 'How it is built: a part and how it is made']),
                            $list('items', 'Items', [
                                $tri('term', 'Word'),
                                $tri('text', 'What it means', true, 3),
                                TextInput::make('anchor')->label('Its entry in the glossary')->prefix('/journal/glossary#')->maxLength(60)
                                    ->rules(['nullable', 'regex:/^[a-z0-9-]+$/'])->helperText('Optional: the word links there, e.g. iwan'),
                            ], 'Add an item', 'term'),
                        ]),
                        Block::make('periods')->label('Periods, with their dates')->schema([
                            $list('items', 'Periods', [
                                TextInput::make('when')->label('Dates')->maxLength(60)->placeholder('c. 1880 – 1918'),
                                $tri('title', 'Name'),
                                $tri('text', 'What marks it', true, 3),
                            ], 'Add a period'),
                        ]),
                        Block::make('diagrams')->label('The courtyard house diagrams')->schema([
                            // the shapes are drawn in code (journal/type); their words are here
                            $list('items', 'Diagrams', [Hidden::make('tp'), $tri('title', 'Name'), $tri('text', 'Line under it')], 'Add')
                                ->addable(false)->cloneable(false),
                        ]),
                        Block::make('caption')->label('Small caption')->schema([$tri('text', 'Caption')]),
                        Block::make('glossary')->label('Link to the glossary')->schema([
                            $tri('text', 'Link text'),
                            TextInput::make('anchor')->label('Entry')->prefix('/journal/glossary#')->required()->maxLength(60)->rules(['regex:/^[a-z0-9-]+$/']),
                        ]),
                        Block::make('refs')->label(Parts::kind('Sources', fn (array $s) => count($s['items'] ?? [])))->schema([
                            Repeater::make('items')->label('Sources')->schema([
                                Textarea::make('text')->label('Source')->rows(2)->required()
                                    ->helperText('Authors (year), ‘Title’, *Journal or book* volume, pages. [doi.org/…](https://doi.org/…)'),
                            ])->reorderable()->defaultItems(0)->addActionLabel('Add a source'),
                        ]),
                    ])->collapsible()->collapsed(fn (?array $state) => filled($state))->reorderableWithButtons()->cloneable()->blockNumbers(false)
                        ->blockPickerColumns(2)->addActionLabel('Add a part'),
                ]),

            Block::make('explainer')->label(Parts::kind('In one minute', fn (array $s) => ($s['scenes'] ?? []) ? Str::plural('scene', count($s['scenes']), true) : null))
                ->icon(Heroicon::OutlinedPlayCircle)->schema([
                    $tri('heading', 'Heading'),
                    $list('scenes', 'Scenes, played one after another', [
                        TextInput::make('value')->label('Big figure')->maxLength(40)->placeholder('7,500'),
                        $tri('unit', 'Its unit', help: 'e.g. MW'),
                        $tri('text', 'In plain words', true, 2),
                        Select::make('icon')->label('Small drawing (optional)')->options([
                            'plant' => 'Power station', 'growth' => 'Power station, growing', 'house' => 'House', 'gas' => 'House heated by gas',
                            'wall' => 'Wall letting heat through', 'insulation' => 'Wall with insulation', 'bill' => 'Bill going down',
                            'grid' => 'Power line', 'check' => 'House done',
                        ]),
                        $tri('note', 'A short note under it (optional)', help: 'e.g. what a U-value means'),
                        $list('bars', 'Bars to compare (optional)', [
                            $tri('label', 'What it is'),
                            TextInput::make('v')->label('Number, for the length')->numeric()->required(),
                            TextInput::make('show')->label('As written')->maxLength(30)->placeholder('7,500 MW'),
                        ], 'Add a bar', 'label'),
                    ], 'Add a scene', 'text'),
                ]),

            // its figures, calculator and texts are code (public/journal-solar.js); the block only says where they go
            Block::make('solar')->label('Solar: figures and calculator')->icon(Heroicon::OutlinedSun)->schema([
                Hidden::make('v')->default(1),
            ]),

            // a chart drawn like an architect's sheet; its drawing and texts are code (public/journal-charts.js)
            Block::make('chart')->label(Parts::kind('Chart', fn (array $s) => $s['v'] ?? null))->icon(Heroicon::OutlinedChartBar)->schema([
                Select::make('v')->label('Chart')->required()->options([
                    'gap' => 'The winter gap, as storeys of 500 MW',
                    'stairs' => 'The Runaki tariff, as a staircase',
                    'house' => 'One house, three ways, in section',
                    'wall' => 'U-values, as heat arrows through walls',
                    'peak' => 'Off the peak, on a scale bar',
                ]),
            ]),

            Block::make('plates')->label(Parts::kind('Plates', fn (array $s) => [count($s['plates'] ?? []), $s['heading_en'] ?? null]))
                ->icon(Heroicon::OutlinedRectangleGroup)->schema([
                    $tri('heading', 'Heading'),
                    $tri('key', 'A word on the plates', true, 3),
                    TextInput::make('code')->label('Plate code')->default('PL')->required()->maxLength(6)->rules(['regex:/^[A-Z0-9]+$/'])
                        ->helperText('Capitals: CH numbers the plates CH-01, CH-02 …'),
                    $list('plates', 'Plates', [
                        $tri('name', 'Name'),
                        $tri('type', 'Type, the small line beside it'),
                        $drawings('plans', 'Plans, side by side at one scale', true),
                        $drawings('secs', 'Sections and elevations, below them', false),
                        $tri('text', 'Text', true, 6, 'A blank line between paragraphs.'),
                        $list('legend', 'Legend: the numbers on the drawings', [
                            TextInput::make('n')->label('Number')->required()->maxLength(8)->placeholder('1–3'),
                            $tri('label', 'What it is'),
                        ], 'Add a number', 'label'),
                        $list('facts', 'Facts', [
                            $tri('label', 'Fact'),
                            $tri('value', 'Value', help: 'A number or a code (19/2) only in English is enough: the English stands in.'),
                            Toggle::make('ltr')->label('A number or a code: set left to right'),
                        ], 'Add a fact', 'label'),
                    ], 'Add a plate', 'name'),
                ]),
        ];
    }
}
