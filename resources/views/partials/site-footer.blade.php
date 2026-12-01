{{-- The footer of every page (the homepage and the standalone pages):
     the journal sign-up (brand guideline 2026, pick A), the reversed lockup on Night (brand guideline:
     "footers, dark bands"), the site's links in three columns, and the
     membership and copyright on the last line. Carries its own stylesheet,
     as page-top does. --}}
<link rel="stylesheet" href="{{ asset('footer.css') }}?v={{ filemtime(public_path('footer.css')) }}">
@php
    $footEmail = setting('contact_email_new', 'Info@arammizuri.com');
    $footPhone = setting('contact_phone', '+964 (0) 782 445 4414');
    $footSocials = linked_socials();
    $copy = footer_copy();
    if (site_lang() === 'ar' && preg_match('/©\s*[\d–-]+/u', $copy, $years)) {
        $copy = $years[0]." آرام مزوري للعمارة.\nجميع الحقوق محفوظة.";
    } elseif (site_lang() === 'ku' && preg_match('/©\s*[\d–-]+/u', $copy, $years)) {
        $copy = $years[0]." تەلارسازیی ئارام مزووری.\nهەموو مافەکان پارێزراون.";
    }
@endphp
<footer class="sf">
    <div class="sf__in">
        <div class="sf__sub" id="journal-signup">
            <div>
                <p class="sf__h" {!! bitext('footer_sub_label') !!}>{{ bival('footer_sub_label') }}</p>
                <h2 class="sf__sub-title" {!! bitext('footer_sub_title') !!}>{{ bival('footer_sub_title') }}</h2>
                <p class="sf__sub-text" {!! bitext('footer_sub_text') !!}>{{ bival('footer_sub_text') }}</p>
            </div>
            <div>
                @if (session('subscribed'))
                    <p class="sf__sub-done" role="status">{{ bival('footer_sub_done') }}</p>
                @else
                    <form class="sf__form" method="post" action="{{ route('subscribe.store') }}">
                        @csrf
                        <input type="hidden" name="lang" value="{{ site_lang() }}">
                        {{-- off-screen, for bots only (as on the contact form) --}}
                        <input class="sf__trap" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
                        <input type="email" name="email" required maxlength="190" autocomplete="email" dir="ltr"
                               placeholder="{{ bival('footer_sub_email') }}" aria-label="{{ bival('footer_sub_email') }}" value="{{ old('email') }}">
                        <button type="submit" {!! bitext('footer_sub_btn') !!}>{{ bival('footer_sub_btn') }}</button>
                    </form>
                    @if ($errors->subscribe->has('email'))
                        <p class="sf__sub-err" role="alert">{{ $errors->subscribe->first('email') }}</p>
                    @endif
                    <small class="sf__sub-note" {!! bitext('footer_sub_note') !!}>{{ bival('footer_sub_note') }}</small>
                @endif
            </div>
        </div>

        <div class="sf__grid">
            <div class="sf__brand">
                <a href="{{ site_url('/') }}" class="sf__logo">@include('partials.brand-logo', ['class' => 'sf__lockup'])</a>
                <p class="sf__tagline" {!! bitext('footer_tagline') !!}>{{ bival('footer_tagline') }}</p>
                {{-- the Kurdish signature, on the English pages (the others are already in Kurdish or Arabic) --}}
                @if (site_lang() === 'en' && filled(setting('footer_kurdish')))
                    <p class="sf__kurdish" dir="rtl" lang="ckb">{{ setting('footer_kurdish') }}</p>
                @endif
            </div>

            <nav class="sf__col" aria-label="{{ bival('footer_h_studio') }}">
                <p class="sf__h" {!! bitext('footer_h_studio') !!}>{{ bival('footer_h_studio') }}</p>
                <a href="{{ site_url(\App\Support\Architect::PATH) }}" {!! bitext('arch_name') !!}>{{ bival('arch_name') }}</a>
                <a href="{{ site_url('/projects') }}" {!! bitext('nav_projects') !!}>{{ bival('nav_projects') }}</a>
                <a href="{{ site_url('/journal') }}" {!! bitext('journal_nav') !!}>{{ bival('journal_nav') }}</a>
                <a href="{{ site_url('/kurdistan-heritage') }}" {!! bitext('landmarks_nav') !!}>{{ bival('landmarks_nav') }}</a>
                @if (\App\Models\Partner::anyPublished())
                    <a href="{{ site_url('/partners') }}" {!! bitext('partners_nav') !!}>{{ bival('partners_nav') }}</a>
                @endif
                <a href="{{ site_url('/careers') }}" {!! bitext('careers_link') !!}>{{ bival('careers_link') }}</a>
                @if (\App\Support\CostEstimate::enabled())
                    <a href="{{ site_url('/estimate') }}" {!! bitext('est_nav') !!}>{{ bival('est_nav') }}</a>
                @endif
            </nav>

            <div class="sf__col">
                <p class="sf__h" {!! bitext('nav_contact') !!}>{{ bival('nav_contact') }}</p>
                <a href="mailto:{{ $footEmail }}">{{ $footEmail }}</a>
                <a href="tel:{{ preg_replace('/[^\d+]/', '', str_replace('(0)', '', $footPhone)) }}" dir="ltr">{{ $footPhone }}</a>
                <a href="{{ site_url('/contact') }}" {!! bitext('ui_clock_city') !!}>{{ bival('ui_clock_city') }}</a>
            </div>

            @if ($footSocials)
                <div class="sf__col">
                    <p class="sf__h" {!! bitext('footer_h_follow') !!}>{{ bival('footer_h_follow') }}</p>
                    @foreach ($footSocials as $s)
                        <a href="{{ trim($s['url']) }}" target="_blank" rel="noopener">{{ $s['label'] }}</a>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- pattern R6, the band of summits, tone on tone --}}
        <svg class="sf__band" viewBox="0 0 1320 28" preserveAspectRatio="none" aria-hidden="true"><defs><pattern id="sfR6" width="66" height="28" patternUnits="userSpaceOnUse"><path d="M0 28L24 0h8L8 28zM33 28L57 0h8L41 28z" fill="currentColor"/></pattern></defs><rect width="1320" height="28" fill="url(#sfR6)"/></svg>

        <div class="sf__base">
            @if (filled(bival('arch_membership')))
                <p class="sf__member"><svg class="sf__shield" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.4-7 10-4-1.6-7-5.5-7-10V6z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M8.6 12.2l2.3 2.3 4.6-4.8" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg><span {!! bitext('arch_membership') !!}>{{ bival('arch_membership') }}</span></p>
            @endif
            <p class="sf__copy">{!! nl2br(e($copy)) !!}</p>
        </div>
    </div>
</footer>
