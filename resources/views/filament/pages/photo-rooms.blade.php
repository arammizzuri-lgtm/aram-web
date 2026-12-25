{{-- Photos by room (App\Filament\Pages\PhotoRooms): one tap says what a photograph shows. --}}
<x-filament-panels::page>
    <div class="pr-bar">
        <div class="am-seg" role="group" aria-label="Which photographs">
            <button type="button" wire:click="$set('show', 'untagged')" aria-pressed="{{ $show === 'untagged' ? 'true' : 'false' }}">Without a room</button>
            <button type="button" wire:click="$set('show', 'all')" aria-pressed="{{ $show === 'all' ? 'true' : 'false' }}">All photographs</button>
        </div>
        <div class="pr-progress">
            <span><b>{{ $tagged }}</b> of <b>{{ $total }}</b> photographs have their room.
                @if ($tagged)<a class="aram-card__link" href="{{ $publicUrl }}" target="_blank" rel="noopener">See them on the website</a>@endif</span>
            <span class="pr-meter" aria-hidden="true"><i style="width: {{ $total ? round($tagged / $total * 100) : 0 }}%"></i></span>
        </div>
    </div>

    @if (! $photos)
        <p class="aram-card aram-msg__empty">Every photograph has its room. New ones will wait here as they are added.</p>
    @else
        <div class="pr-grid">
            @foreach (array_slice($photos, 0, $limit) as $photo)
                <article class="aram-card pr-card" wire:key="pr-{{ $photo['project'] }}-{{ md5($photo['img']) }}">
                    <img src="{{ $photo['thumb'] }}" alt="" loading="lazy">
                    <p class="pr-name"><span dir="auto">{{ $photo['name'] }}</span>@unless ($photo['published'])<span class="fi-badge">Hidden</span>@endunless</p>
                    <div class="pr-rooms">
                        @foreach ($rooms as $key => $label)
                            <button type="button" wire:click="setRoom({{ $photo['project'] }}, @js($photo['img']), '{{ $key }}')" x-data x-on:click="$el.classList.toggle('is-on')"
                                    @class(['is-on' => $photo['room'] === $key]) aria-pressed="{{ $photo['room'] === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </article>
            @endforeach
        </div>
        @if (count($photos) > $limit)
            <button type="button" class="am-btn pr-more" wire:click="$set('limit', {{ $limit + 24 }})">Show more ({{ count($photos) - $limit }} left)</button>
        @endif
    @endif
</x-filament-panels::page>
