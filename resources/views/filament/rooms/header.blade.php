{{-- The head of a client room in the admin, over every tab: whose room it is,
     its project, and the timeline as a dimension line. A stage on it opens to
     say how far along it is. --}}
@php
    $project = $room->project;
    $photo = $project->orderedVariantUrls('thumb')[0] ?? null;
    $stages = $room->timeline();
    $length = $room->stageLengths();
    $now = $stages->first(fn ($s) => ! $s->isDone());
@endphp
<div @class(['rw-head', 'is-in' => filled($this->activeRelationManager)])>
    {{-- whenever another section opens: the page back at its start, and on a phone the menu and the timeline scrolled to where they are --}}
    <span hidden wire:key="at-{{ $this->activeRelationManager }}" x-data x-init="$nextTick(() => {
        amTabs();
        const top = document.querySelector('.fi-sc-tabs.fi-vertical')?.getBoundingClientRect().top; if (top < 0) window.scrollBy(0, top - 84);
    })"></span>

    <x-filament-panels::header :heading="$room->client_name" :actions="$this->getCachedHeaderActions()">
        <x-slot:photo>
            @if ($photo)<img class="rw-head__photo" src="{{ $photo }}" alt="" style="object-position: {{ $project->coverPosition() }}">@endif
        </x-slot:photo>
        <p class="rw-head__sub">
            <a {{ \Filament\Support\generate_href_html(\App\Filament\Resources\Projects\ProjectResource::getUrl('edit', ['record' => $project])) }} dir="auto">{{ $project->name }}</a>
            <span>{{ $room->last_seen_at ? 'Last opened '.$room->last_seen_at->diffForHumans() : 'Not opened yet' }}</span>
        </p>
    </x-filament-panels::header>

    @if ($stages->isNotEmpty())
        <section class="aram-card rw-dim" aria-label="The timeline">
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
        </section>
    @endif
</div>
