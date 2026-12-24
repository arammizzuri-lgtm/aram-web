{{-- An update's date, and who posted it when it was not the studio. --}}
<p class="rm-meta rm-byline">
    <time datetime="{{ $u->date->toDateString() }}">{{ site_date($u->date, $lang) }}</time>
    @if ($u->author_name)
        <span>{{ strtr(bival('room_update_by'), ['{name}' => $u->author_name]) }}@if ($u->member){{ site_rtl($lang) ? '، ' : ', ' }}{{ $u->member->roleName() }}@endif</span>
    @endif
    @if ($u->is_waiting)
        <span class="rm-tag rm-tag--now">{{ bival('room_post_waiting') }}</span>
    @elseif ($u->is_private && ! $v->member && $at === 'progress')
        <span class="rm-tag">{{ bival('room_private') }}</span>
    @endif
</p>
