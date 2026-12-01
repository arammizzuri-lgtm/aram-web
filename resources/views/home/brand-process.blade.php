{{-- How we work (brand guideline 2026, pick 07J): the four steps hung on a
     dimension line, as a drawing would measure them, and the cost estimate
     in a Limestone band underneath. The full story of each step stays on
     /process (home.process). --}}
<section class="bw b-sec" id="process">
    <div class="b-wrap">
        <div class="b-split">
            <div><p class="b-label" {!! bitext('process_label') !!}>{{ bival('process_label') }}</p></div>
            <h2 class="b-h2" {!! bitext('process_title') !!}>{{ bival('process_title') }}</h2>
        </div>

        <ol class="bw__steps">
            @foreach ([1, 2, 3, 4] as $n)
                <li class="bw__step">
                    <span class="bw__n" dir="ltr">{{ \App\Models\Landmark::digits('0'.$n) }}</span>
                    <h3 class="b-h3" {!! bitext('process_step'.$n.'_title') !!}>{{ bival('process_step'.$n.'_title') }}</h3>
                    <p {!! bitext('process_step'.$n.'_desc') !!}>{{ bival('process_step'.$n.'_desc') }}</p>
                </li>
            @endforeach
        </ol>
        <a class="b-tlink bw__more" href="{{ site_url('/process') }}"><span {!! bitext('process_title') !!}>{{ bival('process_title') }}</span> <span aria-hidden="true">→</span></a>

        @if (\App\Support\CostEstimate::enabled())
            <div class="bw__est" id="estimate">
                <div>
                    <h3 class="b-h3" {!! bitext('est_band_title') !!}>{{ bival('est_band_title') }}</h3>
                    <p {!! bitext('est_band_text') !!}>{{ bival('est_band_text') }}</p>
                </div>
                <a class="b-btn b-btn--line" href="{{ site_url('/estimate') }}" {!! bitext('est_band_btn') !!}>{{ bival('est_band_btn') }}</a>
                <a class="b-btn b-btn--gold" href="#contact" {!! bitext('nav_start') !!}>{{ bival('nav_start') }}</a>
            </div>
        @endif
    </div>
</section>
