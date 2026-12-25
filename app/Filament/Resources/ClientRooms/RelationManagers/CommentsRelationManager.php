<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\ProjectUpdate;
use App\Models\RoomComment;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * The conversation in this room, under the project's progress updates and
 * pinned to spots on its drawings: what the client and the people in the
 * room wrote, and the studio's answers, which appear in the room.
 */
class CommentsRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'comments';

    protected static ?string $title = 'Conversation';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $modelLabel = 'message';

    private static function message(string $label): Textarea
    {
        return Textarea::make('body')->label($label)->required()->rows(4)->maxLength(2000)->extraInputAttributes(['dir' => 'auto']);
    }

    /** The studio's answer, in the same place: under the same update, or at the same spot on the drawing. */
    public static function answer(ClientRoom $room): Action
    {
        return Action::make('reply')->label('Answer')->icon(Heroicon::OutlinedChatBubbleLeftRight)
            ->modalHeading(fn (RoomComment $record) => 'Answer '.$record->author($room))
            ->modalDescription(fn (RoomComment $record) => 'About '.$record->about().': “'.Str::limit($record->body, 300).'”')
            ->modalSubmitActionLabel('Send')
            ->schema(fn () => [self::message('Your answer')])
            ->action(function (array $data, RoomComment $record) use ($room) {
                $room->reply($record, $data['body']);
                // whoever wrote is told: the client, or the person in the room
                self::sent(Notification::make()->success(), $record->member ?? $room, 'Your answer is in the room')->send();
            });
    }

    public function table(Table $table): Table
    {
        $room = $this->room();

        return $table
            ->defaultSort('created_at', 'desc')
            // reorder: the relation is oldest first, as the client reads it
            ->modifyQueryUsing(fn ($query) => $query->reorder()->with(['projectUpdate', 'drawing.comments', 'member']))
            ->columns([
                TextColumn::make('body')->label('Message')->wrap()->extraAttributes(['dir' => 'auto']),
                TextColumn::make('from')->badge()
                    ->state(fn (RoomComment $r) => $r->author($room))
                    ->color(fn (RoomComment $r) => $r->from_studio ? 'gray' : 'primary')
                    ->description(fn (RoomComment $r) => ! $r->from_studio && ! $r->seen_at ? 'New' : null),
                // opens the room's preview there: at the pin on the drawing, or at the update
                TextColumn::make('about')->wrap()->extraAttributes(['dir' => 'auto'])
                    ->state(fn (RoomComment $r) => $r->drawing
                        ? 'Pin '.self::pinNumber($r).' on “'.$r->drawing->title.'”'.($r->page > 1 ? ', page '.$r->page : '')
                        : $r->about())
                    ->url(fn (RoomComment $r) => $room->url(path: $r->drawing
                        ? '/drawings#pins-'.$r->room_drawing_id.'-'.self::pinNumber($r)
                        : '/progress#update-'.$r->project_update_id), shouldOpenInNewTab: true),
                TextColumn::make('created_at')->label('When')->since()
                    ->tooltip(fn (RoomComment $r) => $r->created_at->timezone('Asia/Baghdad')->format('j M Y, H:i').' (Erbil)'),
            ])
            ->headerActions([
                Action::make('write')->label('Write under an update')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalSubmitActionLabel('Send')
                    ->schema([
                        Select::make('project_update_id')->label('Under')->required()->native(false)
                            ->options(fn () => $room->updates()->mapWithKeys(fn (ProjectUpdate $u) => [
                                $u->id => $u->date->format('j M Y').(($t = $u->anyTitle('en') ?: Str::limit((string) $u->anyNote('en'), 50)) ? ', '.$t : ''),
                            ])->all()),
                        self::message('Message'),
                    ])
                    ->action(function (array $data) use ($room) {
                        $update = $room->project->updates()->whereKey($data['project_update_id'])->firstOrFail();
                        $room->comments()->create(['project_update_id' => $update->id, 'from_studio' => true, 'body' => trim($data['body']), 'seen_at' => now()]);
                        self::sent(Notification::make()->success(), $room, 'Your message is in the room')->send();
                    }),
            ])
            ->recordActions([
                self::answer($room)->visible(fn (RoomComment $record) => ! $record->from_studio),
                ActionGroup::make([DeleteAction::make()]),
            ])
            ->emptyStateHeading('No conversation yet')
            ->emptyStateDescription('The client and the people in the room can comment under any progress update, or pin a comment to a spot on a drawing. You answer here, and they see it there.');
    }

    /** Its number on the drawing, as the room shows it. */
    private static function pinNumber(RoomComment $r): int
    {
        return (int) $r->drawing->pins()->search(fn ($thread) => $thread->contains('id', $r->id));
    }
}
