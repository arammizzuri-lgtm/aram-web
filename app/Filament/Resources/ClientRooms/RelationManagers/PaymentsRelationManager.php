<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomPayment;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The payment stages the client is shown: what each comes to, when it is
 * due, when it was paid and its receipt. A change they accept and a finish
 * with an extra cost add a stage of their own. Nothing is paid through the
 * site: this is the studio's record.
 */
class PaymentsRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payments';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'payment stage';

    private static function receipt(): FileUpload
    {
        return FileUpload::make('receipt_path')->label('Receipt (optional)')->helperText('PDF or photo, up to 10 MB.')
            ->disk(RoomPayment::DISK)->directory('rooms/receipts')->visibility('private')
            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(10240)->storeFileNamesIn('receipt_name')->columnSpanFull();
    }

    public static function fields(ClientRoom $room): array
    {
        return [
            Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                TextInput::make('label')->label('Stage')->required()->maxLength(160)->placeholder('Concept design')
                    ->extraInputAttributes(['dir' => 'auto']),
                self::amount('amount', $room),
                DatePicker::make('due_on')->label('Due (optional)'),
                DatePicker::make('paid_on')->label('Paid on')->helperText('Empty until it is paid.'),
            ]),
            self::receipt(),
        ];
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Add a payment stage')->icon(Heroicon::OutlinedBanknotes)
            ->modalHeading('Add a payment stage')->modalSubmitActionLabel('Add')
            ->createAnotherAction(fn (Action $action) => $action->label('Add, then another'))
            ->model(RoomPayment::class)->relationship(fn () => $room->payments())
            ->schema(fn () => self::fields($room))
            ->mutateDataUsing(fn (array $data) => ['sort_order' => (int) $room->payments()->max('sort_order') + 1] + $data)
            ->successNotification(fn (Notification $notification, RoomPayment $record) => self::sent($notification, $room, 'The payment stage is in the room', $record->label));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields($this->room()));
    }

    public function table(Table $table): Table
    {
        $room = $this->room();

        return $table
            ->recordTitleAttribute('label')
            ->heading(fn () => ($totals = $room->paymentTotals())['total'] > 0
                ? $room->money($totals['paid'], 'en').' paid of '.$room->money($totals['total'], 'en') : 'Payments')
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('label')->label('Stage')->wrap()->extraAttributes(['dir' => 'auto']),
                TextColumn::make('amount')->formatStateUsing(fn ($state) => $room->money($state, 'en')),
                TextColumn::make('state')->label('Status')->badge()
                    ->state(fn (RoomPayment $r) => ['paid' => 'Paid', 'overdue' => 'Overdue', 'due' => 'Not paid yet'][$r->state()])
                    ->color(fn (RoomPayment $r) => ['paid' => 'success', 'overdue' => 'danger', 'due' => 'gray'][$r->state()])
                    ->description(fn (RoomPayment $r) => $r->isPaid() ? $r->paid_on->format('j M Y') : ($r->due_on ? 'Due '.$r->due_on->format('j M Y') : null)),
            ])
            ->headerActions([self::add($room)])
            ->recordActions([
                Action::make('paid')->label('Mark as paid')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (RoomPayment $record) => ! $record->isPaid())
                    ->modalHeading(fn (RoomPayment $record) => $record->label.', '.$room->money($record->amount, 'en'))
                    ->modalSubmitActionLabel('Mark as paid')
                    ->schema(fn () => [
                        DatePicker::make('paid_on')->label('Paid on')->required()->default(fn () => now('Asia/Baghdad')->toDateString()),
                        self::receipt(),
                    ])
                    ->action(function (array $data, RoomPayment $record) {
                        $record->update(array_filter($data));   // no new receipt: one already there stays
                        Notification::make()->success()->title('Paid: '.$record->label)->send();
                    }),
                Action::make('receipt')->label('Receipt')->icon(Heroicon::OutlinedEye)->color('gray')
                    ->visible(fn (RoomPayment $record) => filled($record->receipt_path))
                    ->url(fn (RoomPayment $record) => route('filament.studio-aks-panel.room-receipt', $record), shouldOpenInNewTab: true),
                ActionGroup::make([EditAction::make(), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No payment stages yet')
            ->emptyStateDescription('Write down each stage, what it comes to and when it is due. The client sees them with what is paid so far. Changes they accept and finishes with an extra cost are added by themselves.');
    }
}
