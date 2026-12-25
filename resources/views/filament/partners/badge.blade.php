{{-- The partner's "Official partner" badge for their own website: both
     styles, previewed, with the code to copy. The badge links to /p/{id},
     which counts the visit and opens this partner on /partners. --}}
@php
    /** @var \App\Models\Partner $bRecord */
    $bRecord = $getRecord();
    $bStyles = ['dark' => 'For a dark website', 'light' => 'For a light website'];
@endphp
<div class="am-badges">
    @foreach ($bStyles as $style => $label)
        <div x-data="{ copied: false }">
            <p class="am-badges__name">{{ $label }}</p>
            {{-- on the ground it is made for, whatever the admin's theme --}}
            <div class="am-badges__on" style="background:{{ $style === 'dark' ? '#1D1A17' : '#ffffff' }}">
                <img src="{{ asset('badges/partner-'.$style.'.svg') }}?v={{ filemtime(public_path('badges/partner-'.$style.'.svg')) }}" width="232" height="64" alt="">
            </div>
            <textarea class="am-field am-badges__code" readonly rows="4" x-ref="code" aria-label="Badge code" onclick="this.select()">{{ $bRecord->badgeCode($style) }}</textarea>
            <button type="button" class="am-btn"
                    x-on:click="navigator.clipboard.writeText($refs.code.value).then(() => { copied = true; setTimeout(() => copied = false, 1800) })">
                <span x-show="!copied">Copy the code</span><span x-show="copied" x-cloak>Copied</span>
            </button>
        </div>
    @endforeach
</div>
<p class="aram-card__note" style="margin-top:1rem">
    The partner pastes it on any page of their website; the footer works well. It leads to their page here,
    <a class="aram-card__link" href="{{ $bRecord->badgeUrl() }}" target="_blank">{{ $bRecord->badgeUrl() }}</a>. It only works while the partner is live.
</p>
