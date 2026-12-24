{{-- The client's answer: yes, or no with the reason.
     $to: where it goes; $field: decision or answer; $yes, $no: [value, button];
     $sure: what the yes means, asked before it is sent (room.js); $why: the box
     for the reason; $item: what to open again after an error ("drawing-3");
     $read: the version they read, so an edit meanwhile is not answered unseen. --}}
<div class="rm-decide">
    <form method="post" action="{{ $to }}" data-sure="{{ $sure }}">
        @csrf
        <input type="hidden" name="{{ $field }}" value="{{ $yes[0] }}">
        @isset($read)<input type="hidden" name="v" value="{{ $read }}">@endisset
        <button class="rm-btn" type="submit"><x-rm-i n="check"/>{{ $yes[1] }}</button>
    </form>
    <details class="rm-fold" @if ($errors->has('note') && old('item') === $item) open @endif>
        <summary class="rm-btn rm-btn--line">{{ $no[1] }}</summary>
        <form class="rm-form" method="post" action="{{ $to }}">
            @csrf
            <input type="hidden" name="{{ $field }}" value="{{ $no[0] }}">
            <input type="hidden" name="item" value="{{ $item }}">
            @isset($read)<input type="hidden" name="v" value="{{ $read }}">@endisset
            <textarea name="note" rows="3" maxlength="2000" required dir="auto" placeholder="{{ $why }}" aria-label="{{ $why }}"></textarea>
            <button class="rm-btn rm-btn--small" type="submit">{{ bival('room_changes_send') }}</button>
        </form>
    </details>
</div>
