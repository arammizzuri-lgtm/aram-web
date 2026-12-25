<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomChange;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * Changes with a price: offered to the client here, or asked for by them in
 * their room and given a price here. They accept — and the price becomes a
 * payment stage of its own — or decline, saying why. A decided change stays
 * as it was.
 */
class ChangesRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'changes';

    protected static ?string $title = 'Changes';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedPencil;

    protected static ?string $modelLabel = 'change';

    public static function fields(ClientRoom $room): array
    {
        return [
            TextInput::make('title')->label('The change')->required()->maxLength(160)
                ->placeholder('A wider kitchen window')
                ->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
            Textarea::make('details')->rows(3)->columnSpanFull()
                ->label(fn (?RoomChange $record) => $record?->asked_by_client ? 'What they asked' : 'What it involves (optional)')
                ->disabled(fn (?RoomChange $record) => (bool) $record?->asked_by_client)
                ->extraInputAttributes(['dir' => 'auto']),
            Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                self::amount('price', $room)
                    ->helperText('0 if it costs nothing extra. Accepted, it becomes a payment stage of its own.'),
                TextInput::make('extra_days')->label('Days it adds')->integer()->minValue(0)->maxValue(3650)->placeholder('0')
                    ->helperText('Accepted, the timeline moves by as many.'),
            ]),
            Textarea::make('note')->label('A note for the client (optional)')->rows(2)
                ->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
            self::file('changes', 'A picture or drawing of it (optional)'),
        ];
    }

    /** Whatever the studio saves is priced, and read: it waits for the client. */
    private static function priced(array $data): array
    {
        return ['status' => RoomChange::PRICED, 'seen_at' => now()] + $data;
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Offer a change')->icon(Heroicon::OutlinedPencil)
            ->modalHeading('Offer a change')->modalSubmitActionLabel('Send')->createAnother(false)
            ->model(RoomChange::class)->relationship(fn () => $room->changes())
            ->schema(fn () => self::fields($room))
            ->mutateDataUsing(self::priced(...))
            ->successNotification(fn (Notification $notification, RoomChange $record) => self::sent($notification, $room, 'The change is in the room, for them to answer', $record->title));
    }

    /** To edit it, or to answer one the client asked for with its price. */
    public static function edit(ClientRoom $room): EditAction
    {
        return EditAction::make()
            ->label(fn (RoomChange $record) => $record->status === RoomChange::ASKED ? 'Give a price' : 'Edit')
            ->icon(fn (RoomChange $record) => $record->status === RoomChange::ASKED ? Heroicon::OutlinedBanknotes : Heroicon::OutlinedPencilSquare)
            ->modalHeading(fn (RoomChange $record) => $record->title)
            ->modalSubmitActionLabel('Send')
            ->visible(fn (RoomChange $record) => in_array($record->status, [RoomChange::ASKED, RoomChange::PRICED], true))
            ->schema(fn () => self::fields($room))
            ->mutateDataUsing(self::priced(...))
            ->successNotification(fn (Notification $notification, RoomChange $record) => self::sent($notification, $room, 'Sent: it waits for their answer', $record->title));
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
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Change')->wrap()
                    ->description(fn (RoomChange $r) => collect([
                        $r->asked_by_client ? 'Asked by '.$room->client_name.'.' : null,
                        $r->details ? Str::limit($r->details, 160) : null,
                    ])->filter()->join(' ') ?: null)
                    ->extraAttributes(['dir' => 'auto']),
                TextColumn::make('price')->placeholder('—')
                    ->formatStateUsing(fn ($state) => $room->money($state, 'en'))
                    ->description(fn (RoomChange $r) => $r->extra_days ? '+'.$r->extra_days.' '.Str::plural('day', $r->extra_days) : null),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => RoomChange::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => [RoomChange::ASKED => 'danger', RoomChange::ACCEPTED => 'success', RoomChange::DECLINED => 'gray'][$state] ?? 'warning')
                    ->description(fn (RoomChange $r) => $r->decided_at?->timezone('Asia/Baghdad')->format('j M Y, H:i')),
                TextColumn::make('decline_note')->label('Why they declined')->wrap()->placeholder('—')
                    ->extraAttributes(['dir' => 'auto']),
            ])
            ->headerActions([self::add($room)])
            ->recordActions([
                self::edit($room)->name('price')->visible(fn (RoomChange $record) => $record->status === RoomChange::ASKED),
                Action::make('openFile')->label('Open')
                    ->icon(Heroicon::OutlinedEye)->color('gray')
                    ->visible(fn (RoomChange $record) => filled($record->file_path))
                    ->url(fn (RoomChange $record) => route('filament.studio-aks-panel.room-change', $record), shouldOpenInNewTab: true),
                ActionGroup::make([self::edit($room), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No changes yet')
            ->emptyStateDescription('Offer one with its price and the days it adds, or price one the client asks for in the room. They accept it (it becomes a payment stage of its own) or decline it, saying why. You get an e-mail either way.');
    }
}
