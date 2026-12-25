{{-- Tasks → Set up → Phone calendar: the address to subscribe to, and how (App\Support\TaskCalendar). --}}
@php $webcal = preg_replace('#^https?://#', 'webcal://', $url); @endphp
<div class="am-stack" x-data="{ copied: false }">
    <div class="am-line">
        <a class="am-btn am-btn--gold" href="{{ $webcal }}">Add on this iPhone</a>
        <a class="am-btn" href="{{ 'https://calendar.google.com/calendar/r?cid='.rawurlencode($webcal) }}" target="_blank" rel="noopener">Add to Google Calendar</a>
    </div>
    <div class="am-line">
        <input class="am-field" type="text" readonly value="{{ $url }}" x-ref="url" onclick="this.select()" aria-label="Calendar address">
        <button type="button" class="am-btn" x-on:click="navigator.clipboard.writeText($refs.url.value).then(() => { copied = true; setTimeout(() => copied = false, 1800) })"
                x-text="copied ? 'Copied' : 'Copy the address'">Copy the address</button>
    </div>
    <details class="aram-card__note">
        <summary>Adding it by hand</summary>
        <p><b>iPhone:</b> Settings → Calendar → Accounts → Add Account → Other → Add Subscribed Calendar, then paste the address. It looks for changes as often as Fetch New Data says there.</p>
        <p><b>Google Calendar:</b> on a computer, Other calendars → + → From URL, then paste. It shows on an Android phone with the same account, and takes some hours to pick up a change.</p>
    </details>
    <p class="aram-card__note">Keep the address to yourself: anyone who has it can read your tasks. If it gets out, make a new one.</p>
</div>
