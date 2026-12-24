<?php

namespace App\Mail;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Models\ClientRoom;
use App\Models\ProjectUpdate;
use App\Models\RoomChange;
use App\Models\RoomChoice;
use App\Models\RoomComment;
use App\Models\RoomDocument;
use App\Models\RoomDrawing;
use App\Models\RoomMeeting;
use App\Models\RoomMember;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the studio what just happened in a client's room: a drawing approved
 * or sent back, a comment, a change asked for, accepted or declined, a finish
 * chosen, a meeting's notes answered, a document added or read (or expiring),
 * an update posted by someone let in ($member) — with their words and photos,
 * a WhatsApp button to answer them, and the room in the admin.
 */
class RoomActivity extends Mailable
{
    public function __construct(
        public ClientRoom $room,
        public string $headline,
        public ?string $words = null,
        public string $tone = 'neutral',
        public ?RoomMember $member = null,
        /** @var list<string> */
        public array $photos = [],
    ) {}

    public static function decided(ClientRoom $room, RoomDrawing $drawing): self
    {
        return $drawing->status === RoomDrawing::APPROVED
            ? new self($room, $room->client_name.' approved “'.$drawing->title.'”', $drawing->decision_note, 'good')
            : new self($room, $room->client_name.' asked for changes to “'.$drawing->title.'”', $drawing->decision_note, 'warn');
    }

    public static function commented(ClientRoom $room, RoomComment $comment): self
    {
        return new self($room, $comment->author($room).($comment->room_drawing_id ? ' pinned a comment on ' : ' commented on ').$comment->about(),
            $comment->body, member: $comment->member);
    }

    public static function posted(ClientRoom $room, ProjectUpdate $update): self
    {
        return new self($room, $update->author_name.' posted an update'.($update->is_waiting ? ': it waits for your OK' : ''), $update->anyNote(),
            $update->is_waiting ? 'warn' : 'neutral', $update->member, array_slice($update->imageUrls('thumb'), 0, 3));
    }

    public static function changed(ClientRoom $room, RoomChange $change): self
    {
        $days = $change->extra_days ? ' (+'.$change->extra_days.' days)' : '';

        return match ($change->status) {
            RoomChange::ACCEPTED => new self($room, $room->client_name.' accepted the change “'.$change->title.'” — '.$room->money($change->price, 'en').$days,
                $change->room_payment_id ? 'It is now a payment stage of its own in their room.' : null, 'good'),
            RoomChange::DECLINED => new self($room, $room->client_name.' declined the change “'.$change->title.'”', $change->decline_note, 'warn'),
            default => new self($room, $room->client_name.' asked for a change: “'.$change->title.'” — give it a price in the room', $change->details),
        };
    }

    public static function chose(ClientRoom $room, RoomChoice $choice): self
    {
        $option = $choice->chosen;
        $extra = $option && $option->extra_cost > 0 ? ' (+'.$room->money($option->extra_cost, 'en').', now a payment stage)' : '';

        return new self($room, $room->client_name.' chose “'.$option?->name.'” for “'.$choice->title.'”'.$extra, $choice->client_note, 'good');
    }

    public static function answered(ClientRoom $room, RoomMeeting $meeting): self
    {
        $about = 'the notes of the meeting on '.$meeting->met_on->format('j M Y').($meeting->title ? ' (“'.$meeting->title.'”)' : '');

        return $meeting->status === RoomMeeting::AGREED
            ? new self($room, $room->client_name.' agreed to '.$about, $meeting->client_note, 'good')
            : new self($room, $room->client_name.' says something is not right in '.$about, $meeting->client_note, 'warn');
    }

    public static function uploaded(ClientRoom $room, RoomDocument $doc): self
    {
        return new self($room, $room->client_name.' added a document: “'.$doc->title.'”', 'It is on their shelf, under Other — move it to its group in the room if you like.');
    }

    public static function read(ClientRoom $room, RoomDocument $doc): self
    {
        return new self($room, $room->client_name.' has read “'.$doc->title.'”', null, 'good');
    }

    public static function expiring(ClientRoom $room, RoomDocument $doc): self
    {
        $when = $doc->isExpired() ? 'expired on ' : 'expires on ';

        return new self($room, '“'.$doc->title.'” in '.$room->client_name.'’s room '.$when.$doc->expires_on->format('j M Y'),
            'Renew it, then give it its new expiry date in the room.', 'warn');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->headline.' — '.$this->room->project->name);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.room-activity',
            with: [
                'adminUrl' => ClientRoomResource::getUrl('edit', ['record' => $this->room]),
                'whatsapp' => ($this->member ?? $this->room)->whatsappUrl(),
                'who' => ($this->member ?? $this->room)->name,
            ],
        );
    }
}
