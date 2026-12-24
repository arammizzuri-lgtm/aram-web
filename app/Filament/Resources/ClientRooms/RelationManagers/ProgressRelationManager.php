<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Filament\Resources\Projects\RelationManagers\UpdatesRelationManager;
use App\Models\ClientRoom;
use App\Models\ProjectUpdate;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * The room's progress updates: its project's own, the public ones too.
 * Posting one here takes photos and a line in any language, and stays in the
 * room unless said otherwise; editing one opens all of it (every language,
 * the public page, the journal). Those the people in the room post
 * (RoomMember) come here as well, some waiting for the studio's OK.
 */
class ProgressRelationManager extends UpdatesRelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'progress';

    protected static ?string $title = 'Updates from the site';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedCamera;

    protected bool $privateByDefault = true;

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Post an update')->icon(Heroicon::OutlinedCamera)
            ->modalHeading('Post an update')->modalSubmitActionLabel('Post')->createAnother(false)
            ->model(ProjectUpdate::class)->relationship(fn () => $room->progress())
            ->schema(fn () => [
                FileUpload::make('images')->label('Photos from the site')
                    ->multiple()->image()->reorderable()->appendFiles()->maxFiles(12)
                    ->directory('projects/updates')->disk('public')->visibility('public')
                    ->panelLayout('grid')->imagePreviewHeight('110')->columnSpanFull(),
                Textarea::make('note')->label('What was done')->rows(4)->requiredWithout('images')
                    ->helperText('In Kurdish, English or Arabic.')->extraInputAttributes(['dir' => 'auto'])->columnSpanFull(),
                Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                    TextInput::make('title')->label('Headline (optional)')->maxLength(160)->extraInputAttributes(['dir' => 'auto']),
                    DatePicker::make('date')->required()->default(fn () => now('Asia/Baghdad')->toDateString()),
                ]),
                Toggle::make('is_public')->label('Show it on the project\'s public page too')
                    ->helperText('Off: only people in this room see it.')->columnSpanFull(),
            ])
            ->mutateDataUsing(function (array $data) use ($room) {
                // each text into its own language's column, by the letters it is written in
                foreach (['title', 'note'] as $field) {
                    if (filled($text = trim((string) ($data[$field] ?? '')))) {
                        $data[$field.'_'.(preg_match('/\p{Arabic}/u', $text) ? ($room->lang === 'ar' ? 'ar' : 'ku') : 'en')] = $text;
                    }
                }

                return ['is_private' => empty($data['is_public'])] + array_diff_key($data, array_flip(['title', 'note', 'is_public']));
            })
            ->successNotification(fn (Notification $notification, ProjectUpdate $record) => self::sent($notification, $room, 'Posted in the room', self::name($record, $room->lang)));
    }

    /** The studio's OK on an update someone in the room posted: the client sees it from now on. */
    public static function approve(ClientRoom $room, ProjectUpdate $update): void
    {
        $update->approve();
        self::sent(Notification::make()->success(), $room, $room->client_name.' sees it now', self::name($update, $room->lang))->send();
    }

    /** What it is called in a line, if it has any words. */
    private static function name(ProjectUpdate $u, string $lang = 'en'): ?string
    {
        return $u->anyTitle($lang) ?: ($u->anyNote($lang) ? Str::limit($u->anyNote($lang), 60) : null);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (ProjectUpdate $record) => self::name($record) ?: 'the update of '.$record->date->format('j M Y'))
            ->defaultSort('date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('member'))
            ->columns([
                ImageColumn::make('preview')->label('')
                    ->state(fn (ProjectUpdate $r) => $r->imageUrls('sm')[0] ?? null)
                    ->height(48)->extraImgAttributes(['style' => 'width:72px;object-fit:cover;border-radius:6px;']),
                TextColumn::make('words')->label('Update')->wrap()->extraAttributes(['dir' => 'auto'])
                    ->state(fn (ProjectUpdate $r) => $r->anyTitle('en') ?: Str::limit((string) $r->anyNote('en'), 140) ?: count((array) $r->images).' photos')
                    ->description(fn (ProjectUpdate $r) => $r->anyTitle('en') && $r->anyNote('en') ? Str::limit($r->anyNote('en'), 140) : null),
                TextColumn::make('date')->date('j M Y')
                    ->description(fn (ProjectUpdate $r) => $r->author_name ? 'by '.$r->author_name : null),
                TextColumn::make('state')->label('Who sees it')->badge()
                    ->state(fn (ProjectUpdate $r) => match (true) {
                        $r->is_waiting => 'Waits for your OK',
                        $r->in_journal && ! $r->is_private => 'The room, the site, the journal',
                        ! $r->is_private => 'The room and the site',
                        default => 'The room',
                    })
                    ->color(fn (ProjectUpdate $r) => $r->is_waiting ? 'warning' : ($r->is_private ? 'gray' : 'success')),
            ])
            ->headerActions([self::add($this->room())])
            ->recordActions([
                Action::make('ok')->label('OK, show it')->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (ProjectUpdate $record) => $record->is_waiting)
                    ->action(fn (ProjectUpdate $record) => self::approve($this->room(), $record)),
                EditAction::make(),
                DeleteAction::make()->iconButton(),
            ])
            ->emptyStateHeading('No updates yet')
            ->emptyStateDescription('A few photos and a line after each visit is all it takes. The client sees them in the room and can comment under each one. Someone on the site can post them for you: add them under People.');
    }
}
