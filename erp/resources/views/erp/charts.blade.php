{{-- The charts at the end of Home. The time on top is of those that say so; the others are of today or of the year. --}}
@use('App\Erp\Charts')
@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<div class="erp-charts" wire:loading.class="is-waiting" wire:target="time">
    <header class="erp-charts__head">
        <h2>How it goes</h2>
        <div class="am-seg" role="group" aria-label="Which time">
            @foreach (Charts::TIMES as $key => $name)<button type="button" wire:click="$set('time', '{{ $key }}')" aria-pressed="{{ $when === $name ? 'true' : 'false' }}">{{ $name }}</button>@endforeach
        </div>
    </header>

    <section class="aram-card" aria-labelledby="erp-goal">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-goal">My goal for {{ $thisYear }}</h3>@if ($goal)<button type="button" class="aram-card__link" x-on:click="{{ Quick::opens('goal') }}">Change it</button>@endif</header>
        @if ($goal)
            <div class="erp-goal" wire:key="goal-{{ $goal['percent'] }}-{{ $goal['of'] }}">
                <div class="erp-goal__ring">
                    <svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52"/>@if ($goal['percent'])<circle class="is-made" cx="60" cy="60" r="52" pathLength="100" style="--made: {{ min(100, $goal['percent']) }}"/>@endif</svg>
                    <b x-data="erpCount">{{ $goal['percent'] }}%</b>
                </div>
                <dl>
                    <div><dt>Left for me so far</dt><dd>{{ $goal['made'] }}</dd></div>
                    <div><dt>My goal</dt><dd>{{ $goal['of'] }}</dd></div>
                    <div><dt>{{ $goal['left'] ? 'Still to earn' : 'You reached it' }}</dt><dd>{{ $goal['left'] }}</dd></div>
                </dl>
            </div>
        @else
            <p class="aram-msg__empty">How much profit do you want this year? A ring here fills up as you earn it.</p>
            <div class="erp-acts"><button type="button" class="am-btn" x-on:click="{{ Quick::opens('goal') }}">Type my goal</button></div>
        @endif
    </section>

    <section class="aram-card erp-wide" aria-labelledby="erp-climbing">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-climbing">Climbing profit</h3><span class="aram-card__note">{{ $when }}, after general expenses</span></header>
        @if ($climbing)
            <x-erp.line :line="$climbing" name="Climbing profit" tall />
        @else
            <p class="aram-msg__empty">Nothing earned in this time yet.</p>
        @endif
    </section>

    @foreach (['clients' => ['Profit by client', $clients], 'suppliers' => ['Profit by supplier', $suppliers]] as $table => [$title, $earned])
        <section class="aram-card" aria-labelledby="erp-by-{{ $table }}">
            <header class="aram-card__head"><h3 class="aram-card__title" id="erp-by-{{ $table }}">{{ $title }}</h3><span class="aram-card__note">{{ $when }}</span></header>
            @if ($earned['rows'])
                <x-erp.bars :rows="$earned['rows']" />
            @else
                <p class="aram-msg__empty">{{ $earned['rest'] ? 'Nothing was bought from a supplier.' : 'Nothing in this time yet.' }}</p>
            @endif
            @if ($earned['rest'] || $earned['more'])
                <p class="aram-card__foot">@if ($earned['rest'])Of no single supplier: {{ $earned['rest'] }} (services, commission, other costs). @endif @if ($earned['more'])<a class="aram-card__link" {{ generate_href_html($reports.(str_contains($reports, '?') ? '&' : '?')."table={$table}") }}>{{ $earned['more'] }} more</a>@endif</p>
            @endif
        </section>
    @endforeach

    <section class="aram-card" aria-labelledby="erp-percents">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-percents">Profit percent by client</h3><span class="aram-card__note">{{ $when }}</span></header>
        @if ($percents)
            <x-erp.bars :rows="$percents" />
        @else
            <p class="aram-msg__empty">Nothing in this time yet.</p>
        @endif
    </section>

    <section class="aram-card erp-wide" aria-labelledby="erp-years" x-data="{ at: {{ now('Asia/Baghdad')->month - 1 }}, over: null }">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-years">This year against last year</h3><span class="aram-card__note">After general expenses</span></header>
        @if ($years['any'])
            <div class="erp-months" aria-live="polite">
                @foreach ($years['months'] as $i => $month)
                    <div class="erp-month erp-month--two" x-bind:class="{ 'is-on': (over ?? at) === {{ $i }} }">
                        <h4>{{ $month['name'] }}</h4>
                        <dl>
                            <div><dt><i class="erp-key"></i>{{ $years['now'] }}</dt><dd @class(['is-loss' => $month['now']['loss']])>{{ $month['now']['amount'] }}</dd></div>
                            <div><dt><i class="erp-key is-other"></i>{{ $years['then'] }}</dt><dd @class(['is-loss' => $month['then']['loss']])>{{ $month['then']['amount'] }}</dd></div>
                        </dl>
                    </div>
                @endforeach
            </div>
            <div class="erp-bars erp-bars--two" role="group" aria-label="The months" style="--zero: {{ $years['zero'] }}%" x-on:mouseleave="over = null">
                @foreach ($years['months'] as $i => $month)
                    <button type="button" aria-label="{{ $month['name'] }}, {{ $years['now'] }}: {{ $month['now']['amount'] }}, {{ $years['then'] }}: {{ $month['then']['amount'] }}" x-bind:aria-pressed="at === {{ $i }}" x-on:click="at = {{ $i }}" x-on:mouseenter="over = {{ $i }}">
                        <span>@foreach (['then', 'now'] as $of)<i @class(['is-below' => $month[$of]['loss'], 'is-other' => $of === 'then']) style="height: {{ $month[$of]['height'] }}%"></i>@endforeach</span>
                        <small>{{ $month['short'] }}</small>
                    </button>
                @endforeach
            </div>
            @unless ($years['any_then'])<p class="aram-card__foot">There is nothing of {{ $years['then'] }} in the ERP, so its bars are empty.</p>@endunless
        @else
            <p class="aram-msg__empty">Nothing earned in {{ $years['now'] }} or {{ $years['then'] }} yet.</p>
        @endif
    </section>

    <section class="aram-card" aria-labelledby="erp-balances">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-balances">Credit and debt</h3><span class="aram-card__note">Today</span></header>
        @if ($balances)
            <p class="erp-keys"><span><i class="erp-key"></i>They owe you</span> <span><i class="erp-key is-other"></i>Their credit with you</span></p>
            <x-erp.bars :rows="$balances" />
        @else
            <p class="aram-msg__empty">Nobody owes anything, and nobody has credit.</p>
        @endif
    </section>

    <section class="aram-card" aria-labelledby="erp-steps">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-steps">Orders by step</h3><span class="aram-card__note">Today, by the slowest item</span></header>
        @if ($steps)
            <x-erp.bars :rows="$steps" />
        @else
            <p class="aram-msg__empty">No order is open.</p>
        @endif
    </section>

    <section class="aram-card erp-wide" aria-labelledby="erp-rates">
        <header class="aram-card__head"><h3 class="aram-card__title" id="erp-rates">The rate over time</h3><span class="aram-card__note">{{ $when }}, from your payments</span></header>
        @if ($rates)
            <div class="erp-rates">
                @foreach ($rates as $rate)
                    <div wire:key="rate-{{ $rate['name'] }}">
                        <p class="erp-rate"><span>{{ $rate['name'] }}</span> <b>{{ $rate['last'] }}</b></p>
                        @if (count($rate['points']) > 1)<x-erp.line :line="$rate" :name="$rate['name']" />@endif
                    </div>
                @endforeach
            </div>
        @else
            <p class="aram-msg__empty">No payment in dinars or yuan in this time.</p>
        @endif
    </section>
</div>
