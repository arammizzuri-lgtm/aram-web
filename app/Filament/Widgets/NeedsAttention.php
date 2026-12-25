<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Filament\Resources\ContactMessages\ContactMessageResource;
use App\Filament\Resources\JobApplications\JobApplicationResource;
use App\Filament\Resources\Partners\PartnerResource;
use App\Filament\Resources\Testimonials\TestimonialResource;
use App\Filament\Resources\VisitRequests\VisitRequestResource;
use App\Models\ClientRoom;
use App\Models\ContactMessage;
use App\Models\JobApplication;
use App\Models\Partner;
use App\Models\Testimonial;
use App\Models\VisitRequest;
use Closure;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

/**
 * First on the home page: the people waiting for an answer from the studio,
 * with who they are. The same counts as the badges in the menu. One waiting
 * opens at once; several open the list of them. What the website itself
 * lacks is in ContentHealth.
 */
class NeedsAttention extends Widget
{
    protected string $view = 'filament.widgets.needs-attention';

    protected static bool $isLazy = false;

    protected function getViewData(): array
    {
        return ['items' => collect([
            $this->waiting('New enquiries', Heroicon::OutlinedInbox, ContactMessage::query()->where('is_read', false),
                fn (ContactMessage $m) => $m->name, ContactMessageResource::class),
            $this->waiting('Visits to confirm', Heroicon::OutlinedCalendarDays, VisitRequest::query()->where('status', VisitRequest::WAITING),
                fn (VisitRequest $v) => $v->name.' ('.$v->wanted_on->format('D j M').')', VisitRequestResource::class),
            $this->waiting('Client rooms with something for you', Heroicon::OutlinedKey, ClientRoom::query()->withUnseen()->with('project:id,name'),
                fn (ClientRoom $r) => $r->client_name.($r->project ? " ({$r->project->name})" : ''), ClientRoomResource::class, ['tab' => 'you']),
            $this->waiting('Job applications to read', Heroicon::OutlinedBriefcase, JobApplication::query()->where('is_read', false),
                fn (JobApplication $a) => $a->name, JobApplicationResource::class),
            $this->waiting('Client quotes to approve', Heroicon::OutlinedStar, Testimonial::query()->where('from_client', true)->where('is_published', false),
                fn (Testimonial $t) => $t->personName('en'), TestimonialResource::class),
            $this->waiting('Partner applications', Heroicon::OutlinedUserGroup, Partner::query()->where('is_application', true),
                fn (Partner $p) => $p->name, PartnerResource::class, ['filters' => ['is_application' => ['value' => 1]]]),
        ])->filter()->values()];
    }

    /** @return array{count: int, label: string, icon: Heroicon, who: string, url: string}|null */
    private function waiting(string $label, Heroicon $icon, Builder $query, Closure $who, string $resource, array $list = []): ?array
    {
        $rows = $query->latest()->get();
        $count = $rows->count();

        return $count === 0 ? null : [
            'count' => $count,
            'label' => $label,
            'icon' => $icon,
            'who' => $rows->take(3)->map($who)->map(LatestActivity::name(...))->join(', ').($count > 3 ? ' and '.($count - 3).' more' : ''),
            'url' => $count === 1 && $resource::hasPage('edit') ? $resource::getUrl('edit', ['record' => $rows[0]]) : $resource::getUrl('index', $list),
        ];
    }
}
