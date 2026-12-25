<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomDocument;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The room's documents shelf: contract, permits, invoices and other papers,
 * kept here for the client, and what the client adds themselves. The studio
 * can ask them to confirm they have read one, sees when they first opened
 * each, and is e-mailed 30 days before one expires.
 */
class DocumentsRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'documents';

    protected static ?string $title = 'Documents';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = 'document';

    public static function fields(): array
    {
        return [
            self::file('documents', 'The file')->required(),
            ToggleButtons::make('group')->options(RoomDocument::GROUPS)->inline()->required()->default('contract')->columnSpanFull(),
            TextInput::make('title')->label('Title')->maxLength(160)
                ->placeholder('Its file name, if left empty')->extraInputAttributes(['dir' => 'auto']),
            DatePicker::make('expires_on')->label('Expires on (optional)')
                ->helperText('You get an e-mail '.RoomDocument::REMIND_DAYS.' days before.'),
            Toggle::make('needs_reading')->label('Ask the client to confirm they have read it')->columnSpanFull(),
        ];
    }

    private static function saved(array $data): array
    {
        return ['seen_at' => now(), 'title' => ($data['title'] ?? null) ?: self::titleFrom($data['file_name'] ?? null)] + $data;
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Add a document')->icon(Heroicon::OutlinedDocumentText)
            ->modalHeading('Add a document')->modalSubmitActionLabel('Add')->createAnother(false)
            ->model(RoomDocument::class)->relationship(fn () => $room->documents())
            ->schema(fn () => self::fields())
            ->mutateDataUsing(self::saved(...))
            ->successNotification(fn (Notification $notification, RoomDocument $record) => self::sent($notification, $room, 'The document is in the room', $record->title));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public function table(Table $table): Table
    {
        $day = fn ($d) => $d->timezone('Asia/Baghdad')->format('j M Y');

        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('Document')->wrap()->extraAttributes(['dir' => 'auto'])
                    ->description(fn (RoomDocument $r) => RoomDocument::GROUPS[$r->group] ?? $r->group),
                TextColumn::make('client')->label('The client')->badge()
                    ->state(fn (RoomDocument $r) => match (true) {
                        $r->from_client => 'Added it',
                        $r->needs_reading && $r->read_at !== null => 'Read it',
                        $r->needs_reading => 'Not read yet',
                        $r->first_opened_at !== null => 'Opened it',
                        default => 'Not opened yet',
                    })
                    ->color(fn (string $state) => ['Not read yet' => 'warning', 'Not opened yet' => 'gray'][$state] ?? 'success')
                    ->description(fn (RoomDocument $r) => match (true) {
                        $r->from_client => $day($r->created_at),
                        $r->needs_reading && $r->read_at !== null => $day($r->read_at),
                        $r->first_opened_at === null => null,
                        default => ($r->needs_reading ? 'Opened ' : '').$day($r->first_opened_at),
                    }),
                TextColumn::make('expires_on')->label('Expires')->date('j M Y')->placeholder('—')
                    ->color(fn (RoomDocument $r) => $r->isExpired() ? 'danger' : ($r->expiresSoon() ? 'warning' : null)),
            ])
            ->headerActions([self::add($this->room())])
            ->recordActions([
                Action::make('openFile')->label('Open')
                    ->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (RoomDocument $record) => route('filament.studio-aks-panel.room-document', $record), shouldOpenInNewTab: true),
                ActionGroup::make([EditAction::make()->mutateDataUsing(self::saved(...)), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No documents yet')
            ->emptyStateDescription('Keep the contract, permits and invoices here for the client. Ask them to confirm they have read one, and give a permit its expiry date to get an e-mail '.RoomDocument::REMIND_DAYS.' days before. The client can add their own (a title deed, an ID).');
    }
}
