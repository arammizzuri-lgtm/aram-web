{{-- One client room in the admin's list: the whole card opens it. --}}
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
        <b class="rw-card__name" dir="auto">{{ $r->client_name }}</b>
        <span dir="auto">{{ $r->project->name }}</span>
        @if ($now)
            <span class="rw-bar"><i style="width: {{ $now->percent }}%"></i></span>
            <span><bdi>{{ $now->name }}</bdi>, {{ $now->percent }}%</span>
        @endif
        <span>{{ $r->last_seen_at ? 'Last opened '.$r->last_seen_at->diffForHumans() : 'Not opened yet' }}</span>
        @if ($you || $them || ! $r->is_open)
            <span class="rw-card__tags">
                @if ($you)<span class="fi-badge fi-color-primary">{{ $you }} for you</span>@endif
                @if ($them)<span class="fi-badge">{{ $them }} waiting for them</span>@endif
                @unless ($r->is_open)<span class="fi-badge">Closed</span>@endunless
            </span>
        @endif
    </div>
</div>
