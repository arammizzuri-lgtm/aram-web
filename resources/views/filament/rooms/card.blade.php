{{-- One client room in the admin's list: the whole card opens it. --}}
@include('filament.rooms.css')
@php
    $r = $getRecord();
    $photo = $r->project->orderedVariantUrls('thumb')[0] ?? null;
    $now = $r->stages->first(fn ($s) => ! $s->isDone());
    $you = $r->forStudio()->count();
    $them = $r->forClient()->count();
@endphp
<div class="rw-card">
    @if ($photo)<img class="rw-card__photo" src="{{ $photo }}" alt="" loading="lazy" style="object-position: {{ $r->project->coverPosition() }}">@else<span class="rw-card__photo"></span>@endif
    <div class="rw-card__body">
        <span class="rw-card__name" dir="auto">{{ $r->client_name }}</span>
        <span class="rw-sub" dir="auto">{{ $r->project->name }}</span>
        @if ($now)
            <span class="rw-card__bar"><i style="width: {{ $now->percent }}%"></i></span>
            <span class="rw-sub"><bdi>{{ $now->name }}</bdi>, {{ $now->percent }}%</span>
        @endif
        <span class="rw-sub">{{ $r->last_seen_at ? 'Last opened '.$r->last_seen_at->diffForHumans() : 'Not opened yet' }}</span>
        @if ($you || $them || ! $r->is_open)
            <span class="rw-card__pills">
                @if ($you)<span class="rw-pill is-you">{{ $you }} for you</span>@endif
                @if ($them)<span class="rw-pill">{{ $them }} waiting for them</span>@endif
                @unless ($r->is_open)<span class="rw-pill is-off">Closed</span>@endunless
            </span>
        @endif
    </div>
</div>
