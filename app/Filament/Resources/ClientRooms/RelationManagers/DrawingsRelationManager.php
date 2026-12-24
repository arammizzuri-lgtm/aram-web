<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomDrawing;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The drawings sent to this client, and what they decided. A decision is a
 * record and stays as it was given: a corrected drawing goes out as a new
 * version, which takes the old one's place in the room.
 */
class DrawingsRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'drawings';

    protected static ?string $title = 'Drawings';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $modelLabel = 'drawing';

    private static function note(): Textarea
    {
        return Textarea::make('note')->label('A note for the client (optional)')->rows(3)
            ->extraInputAttributes(['dir' => 'auto'])->columnSpanFull();
    }

    private static function title(): TextInput
    {
        return TextInput::make('title')->maxLength(160)->extraInputAttributes(['dir' => 'auto'])->columnSpanFull();
    }

    /** One drawing: to edit it, or for its new version. */
    public static function fields(): array
    {
        return [self::file('drawings', 'The drawing')->required(), self::title()->required(), self::note()];
    }

    /** One drawing or a whole set, each file a drawing of its own to approve. */
    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Send drawings')->icon(Heroicon::OutlinedRectangleGroup)
            ->modalHeading('Send drawings')->modalSubmitActionLabel('Send')->createAnother(false)
            ->model(RoomDrawing::class)
            ->schema(fn () => [
                self::file('drawings', 'The drawings')->required()->multiple()->maxFiles(20)->live()
                    ->helperText('PDF or picture, up to 30 MB each. Several at once is fine: each is approved on its own.'),
                self::title()->label('Title (optional)')->placeholder('Its file name, if left empty')
                    ->hidden(fn (Get $get) => count((array) $get('file_path')) > 1),
                self::note(),
            ])
            ->using(function (array $data) use ($room) {
                foreach ($data['file_path'] as $path) {
                    $name = $data['file_name'][$path] ?? null;
                    $drawing = $room->drawings()->create([
                        'title' => ($data['title'] ?? null) ?: self::titleFrom($name),
                        'note' => $data['note'] ?? null, 'file_path' => $path, 'file_name' => $name,
                    ]);
                }

                return $drawing;
            })
            ->successNotification(function (Notification $notification, RoomDrawing $record, array $data) use ($room) {
                $n = count($data['file_path']);

                return self::sent($notification, $room, $n > 1 ? $n.' drawings are in the room' : 'The drawing is in the room',
                    $n > 1 ? $record->title.' +'.($n - 1) : $record->title);
            });
    }

    public static function newVersion(ClientRoom $room): Action
    {
        return Action::make('newVersion')->label('Send a new version')->icon(Heroicon::OutlinedArrowPath)
            ->modalHeading(fn (RoomDrawing $record) => 'A new version of “'.$record->title.'”')
            ->modalDescription('It takes the old one\'s place in the room, to be approved again. The old one stays under it, with what the client said.')
            ->modalSubmitActionLabel('Send')
            ->fillForm(fn (RoomDrawing $record) => ['title' => $record->title])
            ->schema(fn () => self::fields())
            ->action(function (array $data, RoomDrawing $record) use ($room) {
                $room->drawings()->create($data + ['replaces_id' => $record->id]);
                $room->markSeen('drawing', $record->id);
                self::sent(Notification::make()->success(), $room, 'The new version is in the room', $data['title'])->send();
            });
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public function table(Table $table): Table
    {
        $room = $this->room();

        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('replaces')->withExists('replacement')
                ->withCount(['comments as pins_count' => fn ($c) => $c->where('from_studio', false)]))
            ->columns([
                TextColumn::make('title')->label('Drawing')->wrap()->extraAttributes(['dir' => 'auto'])
                    ->description(fn (RoomDrawing $r) => 'Sent '.$r->created_at->format('j M Y')
                        .($r->replaces ? ', in place of the one of '.$r->replaces->created_at->format('j M') : '')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state, RoomDrawing $r) => $r->replacement_exists ? 'Replaced' : (RoomDrawing::statuses()[$state] ?? $state))
                    ->color(fn (string $state, RoomDrawing $r) => $r->replacement_exists ? 'gray' : ([RoomDrawing::APPROVED => 'success', RoomDrawing::CHANGES => 'danger'][$state] ?? 'warning'))
                    ->description(fn (RoomDrawing $r) => $r->decided_at?->timezone('Asia/Baghdad')->format('j M Y, H:i')),
                TextColumn::make('decision_note')->label('What they said')->wrap()->placeholder('—')
                    ->extraAttributes(['dir' => 'auto']),
            ])
            ->headerActions([self::add($room)])
            ->recordActions([
                self::newVersion($room)->visible(fn (RoomDrawing $record) => $record->status === RoomDrawing::CHANGES && ! $record->replacement_exists),
                // the room's preview, read-only: the drawing with the client's numbered pins
                Action::make('pins')->label(fn (RoomDrawing $record) => $record->pins_count.' '.str('pin')->plural($record->pins_count))
                    ->icon(Heroicon::OutlinedMapPin)->color('gray')->tooltip('What they pinned on it')
                    ->visible(fn (RoomDrawing $record) => $record->pins_count > 0)
                    ->url(fn (RoomDrawing $record) => $room->url(path: '/drawings#pins-'.$record->id), shouldOpenInNewTab: true),
                Action::make('openFile')->label('Open')
                    ->icon(Heroicon::OutlinedEye)->color('gray')
                    ->url(fn (RoomDrawing $record) => route('filament.studio-aks-panel.room-drawing', $record), shouldOpenInNewTab: true),
                ActionGroup::make([
                    EditAction::make()->visible(fn (RoomDrawing $record) => $record->isPending()),
                    self::newVersion($room)->name('replace')->visible(fn (RoomDrawing $record) => $record->status !== RoomDrawing::CHANGES && ! $record->replacement_exists),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No drawings yet')
            ->emptyStateDescription('Send one, or a whole set at once. The client opens each in the room, approves it or asks for changes, and can pin a comment to a spot on it. You get an e-mail either way.');
    }
}
