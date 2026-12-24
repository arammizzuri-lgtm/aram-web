{{-- The room's menu: only what is in it, with how many things wait there. --}}
<ul class="rm-nav">
    @foreach (['home' => 0] + $menu as $s => $n)
        <li><a href="{{ $v->path($s === 'home' ? '' : '/'.$s) }}" @if ($s === $at) aria-current="page" @endif>
            <x-rm-i :n="$s"/>{{ $label($s) }}@if ($n)<span class="rm-n">{{ $n }}</span>@endif
        </a></li>
    @endforeach
</ul>
