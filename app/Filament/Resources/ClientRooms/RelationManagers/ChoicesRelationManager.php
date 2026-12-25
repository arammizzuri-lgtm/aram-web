<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomChoice;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Finish choices: the options for one decision — a worktop, tiles, a
 * colour — each with a picture, what it adds to the price and its supplier.
 * The client picks one in their room, final and dated; reopening it here
 * lets them pick again. An extra cost becomes a payment stage.
 */
class ChoicesRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'choices';

    protected static ?string $title = 'Choices';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedSquares2x2;

    protected static ?string $modelLabel = 'choice';

    public static function fields(ClientRoom $room): array
    {
        return [
            TextInput::make('title')->label('What to choose')->required()->maxLength(160)
                ->placeholder('Kitchen worktop')
                ->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
            Textarea::make('note')->label('A note for the client (optional)')->rows(2)
                ->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
            Repeater::make('options')->relationship()->label('Options')
                ->orderColumn('sort_order')->minItems(2)->defaultItems(2)
                ->columns(['default' => 1, 'sm' => 2])
                ->schema([
                    TextInput::make('name')->required()->maxLength(160)->placeholder('Calacatta marble')
                        ->extraInputAttributes(['dir' => 'auto']),
                    self::amount('extra_cost', $room)->label('Adds to the price')->default(0)
                        ->helperText('0 if it is included. Chosen, an extra cost becomes a payment stage.'),
                    self::picture('choices', 'Picture')->columnSpanFull(),
                    Textarea::make('details')->label('Details (optional)')->rows(2)
                        ->extraInputAttributes(['dir' => 'auto']),
                    Select::make('partner_id')->label('Supplier (optional)')
                        ->relationship('partner', 'name', fn ($query) => $query->where('is_application', false)->orderBy('name'))
                        ->searchable()->preload()
                        ->helperText('From Partners: the client sees its name and phone.'),
                ])
                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                ->addActionLabel('Add an option')
                ->collapsible()
                ->columnSpanFull(),
        ];
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Give a choice')->icon(Heroicon::OutlinedSquares2x2)
            ->modalHeading('Something for the client to choose')->modalSubmitActionLabel('Send')->createAnother(false)
            ->model(RoomChoice::class)->relationship(fn () => $room->choices())
            ->schema(fn () => self::fields($room))
            ->mutateDataUsing(fn (array $data) => ['seen_at' => now()] + $data)
            ->successNotification(fn (Notification $notification, RoomChoice $record) => self::sent($notification, $room, 'The choice is in the room', $record->title));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields($this->room()));
    }

    public function table(Table $table): Table
    {
        $room = $this->room();

        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('id', 'desc')
            // reorder: the relation is oldest first, as the client reads it
            ->modifyQueryUsing(fn ($query) => $query->reorder()->with('chosen.partner')->withCount('options'))
            ->columns([
                TextColumn::make('title')->label('Choice')->wrap()
                    ->description(fn (RoomChoice $r) => $r->options_count.' options')
                    ->extraAttributes(['dir' => 'auto']),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => $state === RoomChoice::CHOSEN ? 'Chosen' : 'Waiting for the client')
                    ->color(fn (string $state) => $state === RoomChoice::CHOSEN ? 'success' : 'warning')
                    ->description(fn (RoomChoice $r) => $r->decided_at?->timezone('Asia/Baghdad')->format('j M Y, H:i')),
                TextColumn::make('chosen.name')->label('Their pick')->placeholder('—')->wrap()
                    ->description(fn (RoomChoice $r) => $r->chosen ? collect([
                        $r->chosen->extra_cost > 0 ? '+'.$room->money($r->chosen->extra_cost, 'en') : 'Included',
                        $r->chosen->partner?->name,
                        $r->client_note ? '“'.$r->client_note.'”' : null,
                    ])->filter()->join(', ') : null)
                    ->extraAttributes(['dir' => 'auto']),
            ])
            ->headerActions([self::add($room)])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->visible(fn (RoomChoice $record) => $record->isPending()),
                    Action::make('reopen')->label('Let them choose again')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->visible(fn (RoomChoice $record) => ! $record->isPending())
                        ->requiresConfirmation()
                        ->modalDescription('The client picks again. The payment stage for its extra cost is removed, unless it has been paid.')
                        ->action(function (RoomChoice $record) {
                            $keptPaid = $record->reopen();
                            Notification::make()->success()->title('Reopened: the client can choose again')
                                ->body($keptPaid ? 'Its payment stage had been paid, so it stays: settle it with the client.' : null)
                                ->send();
                        }),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('Nothing to choose yet')
            ->emptyStateDescription('Set out the options for a finish (a worktop, tiles, a colour) with pictures, prices and suppliers. The client picks one in the room; you get an e-mail, and an extra cost becomes a payment stage. Once chosen, it can go straight into Materials.');
    }
}
