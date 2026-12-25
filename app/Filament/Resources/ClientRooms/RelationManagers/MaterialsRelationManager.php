<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\Project;
use App\Models\ProjectMaterial;
use App\Models\RoomChoice;
use App\Models\RoomChoiceOption;
use App\Support\Rooms;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * Materials and codes: every paint, wood, socket, tile and building code the
 * project was made with, kept for the day the client needs the same one
 * again. They belong to the project, so each of its rooms shows them. Typed
 * in one after the other, or brought in: what the client chose in the room,
 * or what another project was finished with.
 */
class MaterialsRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'materials';

    protected static ?string $title = 'Materials';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedSwatch;

    protected static ?string $modelLabel = 'material';

    private static function places(string $name = 'places'): TagsInput
    {
        return TagsInput::make($name)->label('Where it is')->placeholder('Living room, second floor…')
            ->suggestions(array_values(Rooms::options('en')))
            ->helperText('Pick or type, then Enter. Empty means every room.');
    }

    /** What was typed before in this field, offered again. */
    private static function known(string $field): \Closure
    {
        return fn () => ProjectMaterial::query()->whereNotNull($field)->distinct()->orderBy($field)->pluck($field)->all();
    }

    public static function fields(): array
    {
        return [
            ToggleButtons::make('category')->label('Kind')->options(ProjectMaterial::categories())->inline()->required()->default('paint')->columnSpanFull(),
            Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                TextInput::make('brand')->label('Brand')->maxLength(120)->placeholder('Jotun')
                    ->datalist(self::known('brand'))->autocomplete(false),
                TextInput::make('name')->label('What it is')->required()->maxLength(160)->placeholder('Fenomastic, rich matt')
                    ->extraInputAttributes(['dir' => 'auto']),
                TextInput::make('code')->label('Colour code or reference')->maxLength(80)->placeholder('1024 Timeless')
                    ->helperText('What the client gives the shop to get the same one.'),
                ColorPicker::make('color')->label('Its colour')->helperText('Shown when there is no picture.'),
                self::places()->columnSpanFull(),
                self::picture('materials', 'Picture (optional)')->columnSpanFull(),
            ]),
            Section::make('Supplier, details, warranty')->collapsed()->columnSpanFull()->columns(['default' => 1, 'sm' => 2])->schema([
                Select::make('partner_id')->label('Supplier, from Partners')->relationship('partner', 'name', fn ($query) => $query->where('is_application', false)->orderBy('name'))
                    ->searchable()->preload()->live()->columnSpanFull(),
                TextInput::make('supplier')->label('Or another supplier')->maxLength(160)->hidden(fn (Get $get) => filled($get('partner_id')))
                    ->datalist(self::known('supplier'))->autocomplete(false)->live(onBlur: true)
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) {
                        // one typed before: their phone comes with them
                        if (filled($state) && blank($get('supplier_phone'))) {
                            $set('supplier_phone', ProjectMaterial::query()->where('supplier', $state)->whereNotNull('supplier_phone')->latest('id')->value('supplier_phone'));
                        }
                    }),
                TextInput::make('supplier_phone')->label('Their phone')->tel()->maxLength(40)->hidden(fn (Get $get) => filled($get('partner_id'))),
                Textarea::make('details')->rows(3)->placeholder('Two coats over primer. Mixed at the shop, base A.')
                    ->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
                DatePicker::make('warranty_until')->label('Warranty until'),
                self::file('materials', 'Its paper: datasheet, warranty, invoice'),
            ]),
        ];
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Add a material')->icon(Heroicon::OutlinedSwatch)
            ->modalHeading('Add a material')->modalSubmitActionLabel('Add')
            ->model(ProjectMaterial::class)->relationship(fn () => $room->materials())
            ->schema(fn () => self::fields())
            // the next one is often of the same kind, from the same shop
            ->preserveFormDataWhenCreatingAnother(['category', 'brand', 'places', 'partner_id', 'supplier', 'supplier_phone'])
            ->createAnotherAction(fn (Action $action) => $action->label('Add, then another'))
            ->successNotificationTitle('Added to the materials');
    }

    /** What the client chose in this room and is not among the materials yet. */
    private static function chosen(ClientRoom $room): Collection
    {
        return RoomChoiceOption::query()->with('choice')
            ->whereIn('id', $room->choices()->reorder()->where('status', RoomChoice::CHOSEN)->select('chosen_option_id'))
            ->whereNotIn('id', $room->materials()->reorder()->whereNotNull('room_choice_option_id')->select('room_choice_option_id'))
            ->get();
    }

    private static function bringChoices(ClientRoom $room): Action
    {
        return Action::make('bringChoices')->label('What they chose')->icon(Heroicon::OutlinedSquares2x2)
            ->modalHeading('What they chose in the room')
            ->visible(fn () => self::chosen($room)->isNotEmpty())
            ->modalDescription('Their name, picture, details and supplier come along. Say what kind each is, or leave it empty to skip it.')
            ->modalSubmitActionLabel('Add to the materials')
            ->schema(fn () => self::chosen($room)->map(fn (RoomChoiceOption $o) => Section::make($o->choice->title.': '.$o->name)->compact()
                ->columns(['default' => 1, 'sm' => 2])->schema([
                    Select::make('category.'.$o->id)->label('Kind')->options(ProjectMaterial::categories())->placeholder('Skip it'),
                    self::places('places.'.$o->id),
                ]))->all())
            ->action(function (array $data) use ($room) {
                $added = self::chosen($room)->filter(fn ($o) => filled($data['category'][$o->id] ?? null))
                    ->each(fn ($o) => ProjectMaterial::fromChoice($o, $room->project_id, $data['category'][$o->id], $data['places'][$o->id] ?? []))->count();
                self::added($added);
            });
    }

    private static function copyFrom(ClientRoom $room): Action
    {
        $others = fn () => Project::query()->whereKeyNot($room->project_id)->whereHas('materialsUsed')->orderBy('name')->pluck('name', 'id');

        return Action::make('copyFrom')->label('From another project')->icon(Heroicon::OutlinedDocumentDuplicate)
            ->modalHeading('The materials of another project')
            ->visible(fn () => $others()->isNotEmpty())
            ->modalDescription('Pick the ones used here too. Each is copied with where it was used: check that afterwards.')
            ->modalSubmitActionLabel('Copy them here')
            ->schema([
                Select::make('from')->label('Project')->options($others)->required()->searchable()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('materials', [])),
                CheckboxList::make('materials')->label('Materials')->required()->bulkToggleable()->searchable()
                    ->visible(fn (Get $get) => filled($get('from')))
                    ->options(fn (Get $get) => ProjectMaterial::where('project_id', $get('from'))->byKind()->orderBy('sort_order')->get()
                        ->mapWithKeys(fn (ProjectMaterial $m) => [$m->id => trim($m->fullName().' '.$m->code)])->all()),
            ])
            ->action(function (array $data) use ($room) {
                self::added(ProjectMaterial::where('project_id', $data['from'])->whereKey($data['materials'])->orderBy('sort_order')->get()
                    ->each->copyTo($room->project_id)->count());
            });
    }

    private static function added(int $n): void
    {
        Notification::make()->success()->title($n === 1 ? '1 material added' : $n.' materials added')->send();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public function table(Table $table): Table
    {
        $room = $this->room();
        $names = ProjectMaterial::categories();

        return $table
            ->recordTitle(fn (ProjectMaterial $record) => $record->fullName())
            ->heading('Materials and codes')
            ->description('The client finds them by a word, a room or a kind, copies the code and prints the list.')
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->paginated([50, 100, 'all'])->defaultPaginationPageOption(50)
            ->modifyQueryUsing(fn ($query) => $query->with('partner'))
            ->groups([
                Group::make('category')->label('Kind')->titlePrefixedWithLabel(false)->collapsible()
                    ->getTitleFromRecordUsing(fn (ProjectMaterial $record) => $names[$record->category] ?? $names['other'])
                    ->orderQueryUsing(fn ($query, string $direction) => $query->byKind($direction)),
            ])
            ->defaultGroup('category')->groupingSettingsHidden()
            ->columns([
                ViewColumn::make('face')->label('')->view('filament.rooms.material-face')->width('56px')->extraCellAttributes(['class' => 'am-pic']),
                TextColumn::make('name')->label('Material')->searchable(['name', 'brand', 'code', 'details', 'supplier'])->wrap()
                    ->state(fn (ProjectMaterial $r) => $r->fullName())->extraAttributes(['dir' => 'auto']),
                TextColumn::make('code')->label('Code')->placeholder('—')->copyable()->copyMessage('Code copied'),
                TextColumn::make('where')->label('Where')->wrap()
                    ->state(fn (ProjectMaterial $r) => implode(', ', $r->placeNames('en')) ?: 'Every room'),
                TextColumn::make('from')->label('Supplier')->placeholder('—')
                    ->state(fn (ProjectMaterial $r) => $r->supplierName())
                    ->description(fn (ProjectMaterial $r) => $r->supplierPhone()),
            ])
            ->headerActions([
                self::add($room),
                ActionGroup::make([self::bringChoices($room), self::copyFrom($room)])
                    ->label('Bring in')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')->button(),
            ])
            ->recordActions([
                Action::make('paper')->label('Paper')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->visible(fn (ProjectMaterial $record) => filled($record->file_path))
                    ->url(fn (ProjectMaterial $record) => route('filament.studio-aks-panel.room-material', [$record, 'file']), shouldOpenInNewTab: true),
                ActionGroup::make([EditAction::make(), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No materials yet')
            ->emptyStateDescription('Write down each paint with its code, the wood, the sockets, the tiles, the class of the concrete, and where it is. When the client needs the same one in five years, they open their room and find it.');
    }
}
