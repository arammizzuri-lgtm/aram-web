@use('App\Erp\Quick')
<x-filament-panels::page>
    <div class="am-two">
        <div class="erp-stack">
            <section class="aram-card" aria-labelledby="erp-papers">
                <header class="aram-card__head">
                    <h2 class="aram-card__title" id="erp-papers">On your papers</h2>
                    <button type="button" class="aram-card__link" x-data x-on:click="{{ Quick::opens('company') }}" aria-label="Change what stands on your papers">Change</button>
                </header>
                <div class="erp-letter" dir="auto">
                    <b>{{ $from['name'] }}</b>
                    @forelse ($from['lines'] as $line)<span>{{ $line }}</span>@empty<span>No phone or address yet</span>@endforelse
                </div>
            </section>

            <section class="aram-card" aria-labelledby="erp-rates">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-rates">Rates</h2></header>
                <x-erp.lines :rows="$rates" />
                <p class="erp-hint">The next order and payment start with these. Change one here, on an order or at a payment: the last one typed counts.</p>
            </section>

            <section class="aram-card" aria-labelledby="erp-sign-in">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-sign-in">Your sign-in</h2></header>
                <x-erp.lines :rows="$signIn" />
            </section>
        </div>

        <section class="aram-card" aria-labelledby="erp-kinds">
            <header class="aram-card__head">
                <h2 class="aram-card__title" id="erp-kinds">Kinds of expenses</h2>
                <button type="button" class="aram-card__link" x-data x-on:click="{{ Quick::opens('kind') }}" aria-label="Add a kind of expense">Add one</button>
            </header>
            <x-erp.lines :rows="$kinds" />
            <p class="erp-hint">Press one to give it another name or to take it away. Customs, Delivery in Kurdistan, Sending money and Something else are always there.</p>
        </section>
    </div>
</x-filament-panels::page>
