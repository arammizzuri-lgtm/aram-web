<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomMeeting;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Meeting notes: written here after a meeting, numbered decisions and a
 * photo or PDF if there is one. The client agrees in their room, or says
 * what is not right; corrected here, the notes are asked again. Agreed
 * notes stay as they were.
 */
class MeetingsRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'meetings';

    protected static ?string $title = 'Meetings';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'meeting';

    public static function fields(): array
    {
        return [
            Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                DatePicker::make('met_on')->label('Date of the meeting')->required()->default(fn () => now('Asia/Baghdad')->toDateString()),
                TextInput::make('title')->label('Title (optional)')->maxLength(160)
                    ->placeholder('Site visit, kitchen')->extraInputAttributes(['dir' => 'auto']),
            ]),
            TextInput::make('attendees')->label('Who came (optional)')->maxLength(255)->columnSpanFull()
                ->placeholder('The client, Aram, the contractor')->extraInputAttributes(['dir' => 'auto']),
            Textarea::make('decisions')->label('What was decided')->helperText('One per line: the room numbers them.')
                ->required()->rows(6)->maxLength(10000)->columnSpanFull()
                ->extraInputAttributes(['dir' => 'auto']),
            self::file('meetings', 'A photo or PDF of the notes (optional)'),
        ];
    }

    /** Whatever the studio saves waits for the client again, with their old answer gone (it is in the e-mail). */
    private static function ask(array $data): array
    {
        return ['status' => RoomMeeting::PENDING, 'client_note' => null, 'decided_at' => null, 'decided_ip' => null, 'seen_at' => now()] + $data;
    }

    private static function named(RoomMeeting $m): string
    {
        return $m->title ?: $m->met_on->format('j M Y');
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Write meeting notes')->icon(Heroicon::OutlinedClipboardDocumentList)
            ->modalHeading('Meeting notes')->modalSubmitActionLabel('Send')->createAnother(false)
            ->model(RoomMeeting::class)->relationship(fn () => $room->meetings())
            ->schema(fn () => self::fields())
            ->mutateDataUsing(self::ask(...))
            ->successNotification(fn (Notification $notification, RoomMeeting $record) => self::sent($notification, $room, 'The notes are in the room, for them to confirm', self::named($record)));
    }

    /** To edit them, or to correct what the client says is not right. */
    public static function edit(ClientRoom $room): EditAction
    {
        return EditAction::make()
            ->label(fn (RoomMeeting $record) => $record->status === RoomMeeting::OBJECTED ? 'Correct the notes' : 'Edit')
            ->modalHeading(fn (RoomMeeting $record) => 'Notes of '.$record->met_on->format('j M Y'))
            ->modalDescription(fn (RoomMeeting $record) => $record->client_note ? $room->client_name.': “'.$record->client_note.'”' : null)
            ->modalSubmitActionLabel(fn (RoomMeeting $record) => $record->status === RoomMeeting::OBJECTED ? 'Save and ask again' : 'Save')
            ->visible(fn (RoomMeeting $record) => $record->status !== RoomMeeting::AGREED)
            ->schema(fn () => self::fields())
            ->mutateDataUsing(self::ask(...))
            ->successNotification(fn (Notification $notification, RoomMeeting $record) => self::sent($notification, $room, 'Saved: the client is asked to confirm them', self::named($record)));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public function table(Table $table): Table
    {
        $room = $this->room();

        return $table
            ->defaultSort('met_on', 'desc')
            ->columns([
                TextColumn::make('met_on')->label('Meeting')->date('j M Y')
                    ->description(fn (RoomMeeting $r) => $r->title),
                TextColumn::make('decisions')->label('Decided')->wrap()->listWithLineBreaks()->extraAttributes(['dir' => 'auto'])
                    ->state(fn (RoomMeeting $r) => collect($r->decisionList())->map(fn ($d, $i) => ($i + 1).'. '.$d)->all())
                    ->description(fn (RoomMeeting $r) => $r->attendees ? 'Present: '.$r->attendees : null, position: 'above'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => RoomMeeting::statuses()[$state] ?? $state)
                    ->color(fn (string $state) => [RoomMeeting::AGREED => 'success', RoomMeeting::OBJECTED => 'danger'][$state] ?? 'warning')
                    ->description(fn (RoomMeeting $r) => $r->client_note ? '“'.$r->client_note.'”' : $r->decided_at?->timezone('Asia/Baghdad')->format('j M Y, H:i')),
            ])
            ->headerActions([self::add($room)])
            ->recordActions([
                self::edit($room)->name('correct')->visible(fn (RoomMeeting $record) => $record->status === RoomMeeting::OBJECTED),
                Action::make('openFile')->label('Open')
                    ->icon(Heroicon::OutlinedEye)->color('gray')
                    ->visible(fn (RoomMeeting $record) => filled($record->file_path))
                    ->url(fn (RoomMeeting $record) => route('filament.studio-aks-panel.room-meeting', $record), shouldOpenInNewTab: true),
                ActionGroup::make([self::edit($room), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No meeting notes yet')
            ->emptyStateDescription('After a meeting, write down what was decided, one point per line, and add a photo or PDF of the notes if you have one. The client agrees in the room or says what is not right. You get an e-mail either way.');
    }
}
