{{-- The head of a client room in the admin, over every tab: whose room it is,
     its project, and the timeline as a dimension line. A stage on it opens to
     say how far along it is. --}}
@include('filament.rooms.css')
@php
    $project = $room->project;
    $photo = $project->orderedVariantUrls('thumb')[0] ?? null;
    $stages = $room->timeline();
    $length = $room->stageLengths();
    $now = $stages->first(fn ($s) => ! $s->isDone());
@endphp
<header @class(['am-pane rw-head', 'is-in' => filled($this->activeRelationManager)])>
    {{-- whenever another section opens: the page back at its start, and on a phone the menu and the timeline scrolled to where they are --}}
    <span hidden wire:key="at-{{ $this->activeRelationManager }}" x-data x-init="$nextTick(() => {
        const menu = document.querySelector('.fi-sc-tabs.fi-vertical > .fi-tabs'), side = (el) => el && (el.parentElement.closest('.fi-tabs, .rw-dim').scrollLeft += el.getBoundingClientRect().left - 40);
        side(menu?.querySelector('.fi-active')); side(document.querySelector('.rw-dim .is-now'));
        const top = menu?.parentElement.getBoundingClientRect().top; if (top < 0) window.scrollBy(0, top - 84);
    })"></span>
    <div class="rw-head__top">
        @if ($photo)<img class="rw-head__photo" src="{{ $photo }}" alt="" style="object-position: {{ $project->coverPosition() }}">@endif
        <div class="rw-head__who">
            <x-filament::breadcrumbs :breadcrumbs="$this->getBreadcrumbs()" />
            <h1 class="fi-header-heading" dir="auto">{{ $room->client_name }}</h1>
            <p class="rw-sub">
                <a href="{{ \App\Filament\Resources\Projects\ProjectResource::getUrl('edit', ['record' => $project]) }}" wire:navigate dir="auto">{{ $project->name }}</a>
                <span>{{ $room->last_seen_at ? 'Last opened '.$room->last_seen_at->diffForHumans() : 'Not opened yet' }}</span>
                @unless ($room->is_open)<span class="rw-pill is-off">Closed</span>@endunless
            </p>
        </div>
        <x-filament::actions :actions="$this->getCachedHeaderActions()" />
    </div>

    @if ($stages->isNotEmpty())
        <div class="rw-dim">
            @foreach ($stages as $s)
                <button type="button" wire:click="mountAction('stage', { id: {{ $s->id }} })" style="--w:{{ $length[$s->id] }};--p:{{ $s->percent }}%"
                    @class(['is-done' => $s->isDone(), 'is-now' => $s->is($now), 'is-late' => ! $s->isDone() && $s->isLate()])>
                    @unless ($s->isDone())<i></i>@endunless<u></u>@if ($loop->last)<u class="is-end"></u>@endif
                    <b dir="auto">{{ $s->name }}</b>
                    <small>{{ match (true) {
                        $s->isDone() => 'Finished '.$s->finished_on->format('j M Y'),
                        $s->plannedEnd() !== null => $s->percent.'%, planned to '.$s->plannedEnd()->format('j M'),
                        default => $s->percent.'%',
                    } }}</small>
                </button>
            @endforeach
        </div>
    @endif
</header>
