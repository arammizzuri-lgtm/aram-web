<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers\Concerns;

use App\Filament\Resources\ClientRooms\Pages\EditClientRoom;
use App\Models\ClientRoom;
use App\Models\RoomMember;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What the lists of a client room share. Their forms are static (fields, add,
 * edit…), so the room's overview opens the same ones (EditClientRoom).
 */
trait InRoom
{
    /** A tab opens with its list in it, not a blank pane first. */
    public static function isLazy(): bool
    {
        return false;
    }

    private function room(): ClientRoom
    {
        /** @var ClientRoom */
        return $this->getOwnerRecord();
    }

    /** On a phone each row is a card; an empty list shows the mark of what belongs in it, not the ✕ of something gone wrong. */
    protected function makeTable(): Table
    {
        return parent::makeTable()->stackedOnMobile()->emptyStateIcon(static::$icon);
    }

    /** What is done in a list shows at once in the counts beside it. */
    public function callMountedAction(array $arguments = []): mixed
    {
        return tap(parent::callMountedAction($arguments), fn () => $this->dispatch('room-changed')->to(EditClientRoom::class));
    }

    /**
     * The notice after something goes into the room, with a message to $to (the
     * client, or a person in the room) one tap away: that $what is there now,
     * or only that there is something new.
     */
    public static function sent(Notification $notice, ClientRoom|RoomMember $to, string $title, ?string $what = null): Notification
    {
        $url = $to->whatsappUrl($what ? $to->message('room_added_text', ['{what}' => $what]) : $to->message('room_news_text'));

        return $notice->title($title)->duration(10000)->actions($url ? [
            Action::make('tell')->label('Tell '.$to->name.' on WhatsApp')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                ->button()->color('success')->url($url, shouldOpenInNewTab: true),
        ] : []);
    }

    /**
     * How the client, or a person in the room, gets in: the link, then the PIN
     * in a message of its own, on WhatsApp in their language; or new ones,
     * which lock every phone out again.
     *
     * @return list<Action>
     */
    public static function access(string $invite): array
    {
        return [
            Action::make('sendLink')->label('1. Send the link')->icon(Heroicon::OutlinedLink)
                ->visible(fn (Model $record) => filled($record->whatsappUrl()))
                ->url(fn (Model $record) => $record->whatsappUrl($record->message($invite)), shouldOpenInNewTab: true),
            Action::make('sendPin')->label('2. Send the PIN')->icon(Heroicon::OutlinedKey)
                ->visible(fn (Model $record) => filled($record->whatsappUrl()))
                ->url(fn (Model $record) => $record->whatsappUrl($record->message('room_pin_msg')), shouldOpenInNewTab: true),
            Action::make('newPin')->label('New PIN')->icon(Heroicon::OutlinedArrowPath)
                ->requiresConfirmation()
                ->modalDescription('Phones that entered the old PIN will ask for the new one. Send it to them afterwards.')
                ->action(function (Model $record) {
                    $record->update(['pin' => $record::newPin()]);
                    Notification::make()->success()->title('New PIN for '.$record->name.': '.$record->pin)->persistent()->send();
                }),
            Action::make('newLink')->label('New link')->icon(Heroicon::OutlinedLinkSlash)->color('danger')
                ->requiresConfirmation()
                ->modalDescription('The old link stops working at once, for anyone it was forwarded to as well. Send them the new one.')
                ->action(function (Model $record) {
                    $record->update(['token' => $record::newToken()]);
                    Notification::make()->success()->title($record->name.' has a new link')->send();
                }),
        ];
    }

    /** A PDF or picture on the private disk, up to 30 MB, with the name it came with. */
    private static function file(string $folder, string $label): FileUpload
    {
        return FileUpload::make('file_path')->label($label)->helperText('PDF or picture, up to 30 MB.')
            ->disk('local')->directory('rooms/'.$folder)->visibility('private')
            ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(30720)->storeFileNamesIn('file_name')->columnSpanFull();
    }

    /** A picture on the private disk, no larger than a screen shows: rooms are opened on phones. */
    private static function picture(string $folder, string $label): FileUpload
    {
        return FileUpload::make('image_path')->label($label)->image()
            ->disk('local')->directory('rooms/'.$folder)->visibility('private')->maxSize(10240)
            ->automaticallyResizeImagesMode('contain')->automaticallyResizeImagesToWidth('1600')->automaticallyResizeImagesToHeight('1600')->imageResizeUpscale(false);
    }

    /** An amount in the currency of the room. */
    private static function amount(string $name, ClientRoom $room): TextInput
    {
        $usd = $room->currency !== 'IQD';

        return TextInput::make($name)->numeric()->minValue(0)->required()->prefix($usd ? '$' : null)->suffix($usd ? null : 'IQD');
    }

    /** A title from the file's own name: "ground-floor_plan.pdf" is "Ground floor plan". */
    private static function titleFrom(?string $file): string
    {
        return Str::limit(Str::ucfirst(trim(preg_replace(['/\.[^.]+$/u', '/[\s_-]+/u'], ['', ' '], (string) $file))), 160, '') ?: 'Untitled';
    }
}
