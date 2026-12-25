<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\JobApplications\JobApplicationResource;
use App\Filament\Resources\Partners\PartnerResource;
use App\Filament\Resources\Subscribers\SubscriberResource;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Resources\VisitRequests\VisitRequestResource;
use App\Models\ClientRoom;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\Partner;
use App\Models\ProjectUpdate;
use App\Models\RoomChange;
use App\Models\RoomChoice;
use App\Models\RoomComment;
use App\Models\RoomDocument;
use App\Models\RoomDrawing;
use App\Models\RoomMeeting;
use App\Models\Subscriber;
use App\Models\Testimonial;
use App\Models\VisitRequest;
use Closure;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** What people did lately, read or not: on the website, and in their client rooms. */
class LatestActivity extends Widget
{
    protected string $view = 'filament.widgets.latest-activity';

    protected static bool $isLazy = false;

    private const SHOWN = 6;

    protected function getViewData(): array
    {
        return ['items' => collect([...$this->website(), ...$this->rooms()])->sortByDesc('at')->take(self::SHOWN)->values()];
    }

    private function website(): Collection
    {
        return collect([
            $this->last(ContactMessage::query()->with('project:id,name'), 'created_at', Heroicon::OutlinedInbox, fn (ContactMessage $m) => [
                self::name($m->name).' sent an enquiry',
                collect([$m->project?->name ?? $m->typeLabel(), $m->status?->getLabel()])->filter()->join(', '),
                ContactMessageResource::getUrl('edit', ['record' => $m]),
            ]),
            $this->last(VisitRequest::query(), 'created_at', Heroicon::OutlinedCalendarDays, fn (VisitRequest $v) => [
                self::name($v->name).' asked for a '.lcfirst(VisitRequest::KINDS[$v->kind] ?? 'visit'),
                $v->wanted_on->format('l j M').', '.$v->wanted_time,
                VisitRequestResource::getUrl(),
            ]),
            $this->last(JobApplication::query()->with('opening'), 'created_at', Heroicon::OutlinedBriefcase, fn (JobApplication $a) => [
                self::name($a->name).' applied for a job', $a->positionLabel(), JobApplicationResource::getUrl('edit', ['record' => $a]),
            ]),
            $this->last(Testimonial::query()->where('from_client', true), 'submitted_at', Heroicon::OutlinedStar, fn (Testimonial $t) => [
                self::name($t->personName('en')).' sent a review', $t->is_published ? 'Live' : 'Not live yet', TestimonialResource::getUrl('edit', ['record' => $t]),
            ]),
            $this->last(Partner::query(), 'applied_at', Heroicon::OutlinedUserGroup, fn (Partner $p) => [
                self::name($p->name).' asked to be a partner', Partner::categoryName((string) $p->category, 'en'), PartnerResource::getUrl('edit', ['record' => $p]),
            ]),
            $this->last(Subscriber::query(), 'created_at', Heroicon::OutlinedNewspaper, fn (Subscriber $s) => [
                'A new reader of the journal', $s->email, SubscriberResource::getUrl(),
            ]),
        ])->collapse();
    }

    private function rooms(): Collection
    {
        $did = fn (string $text) => fn (Model $r) => [self::name($r->room?->client_name)." {$text} ".self::name("“{$r->title}”"), $r->room];

        return collect([
            $this->inRooms(RoomComment::query()->where('from_studio', false)->with(['projectUpdate', 'drawing']), 'created_at',
                fn (RoomComment $c) => [self::name($c->author($c->room)).' wrote about '.self::name($c->about()), $c->room]),
            $this->inRooms(RoomDrawing::query()->where('status', RoomDrawing::APPROVED), 'decided_at', $did('approved')),
            $this->inRooms(RoomDrawing::query()->where('status', RoomDrawing::CHANGES), 'decided_at', $did('asked for changes to')),
            $this->inRooms(RoomChoice::query()->where('status', RoomChoice::CHOSEN), 'decided_at', $did('chose the')),
            $this->inRooms(RoomChange::query()->where('asked_by_client', true), 'created_at', $did('asked for a change:')),
            $this->inRooms(RoomChange::query()->where('status', RoomChange::ACCEPTED), 'decided_at', $did('accepted')),
            $this->inRooms(RoomChange::query()->where('status', RoomChange::DECLINED), 'decided_at', $did('declined')),
            $this->inRooms(RoomMeeting::query(), 'decided_at', fn (RoomMeeting $m) => [
                self::name($m->room?->client_name).($m->status === RoomMeeting::AGREED ? ' agreed to' : ' asked to correct').' the notes of '.$m->met_on->format('j M'), $m->room,
            ]),
            $this->inRooms(RoomDocument::query()->where('from_client', true), 'created_at', $did('added')),
            $this->last(ProjectUpdate::query()->whereNotNull('room_member_id')->with('member.room.project:id,name'), 'created_at', Heroicon::OutlinedKey,
                fn (ProjectUpdate $u) => $this->inRoom(self::name($u->author_name).' posted an update', $u->member?->room)),
        ])->collapse();
    }

    /** Something in a room: $row gives the words and the room, which gives the project and the way there. */
    private function inRooms(Builder $query, string $when, Closure $row): Collection
    {
        return $this->last($query->with('room.project:id,name'), $when, Heroicon::OutlinedKey, fn (Model $r) => $this->inRoom(...$row($r)));
    }

    private function inRoom(string $text, ?ClientRoom $room): array
    {
        return [$text, (string) $room?->project?->name, $room ? ClientRoomResource::getUrl('edit', ['record' => $room]) : ClientRoomResource::getUrl()];
    }

    /** A name in whatever script, kept from turning the English round it about (Unicode isolates). */
    public static function name(?string $name): string
    {
        return "\u{2068}{$name}\u{2069}";
    }

    /** The latest of one kind; $row gives the words, what they are about, and the page they open. */
    private function last(Builder $query, string $when, Heroicon $icon, Closure $row): Collection
    {
        return $query->whereNotNull($when)->latest($when)->limit(self::SHOWN)->get()
            ->map(fn (Model $r) => ['at' => $r->$when, 'icon' => $icon] + array_combine(['text', 'about', 'url'], $row($r)));
    }
}
