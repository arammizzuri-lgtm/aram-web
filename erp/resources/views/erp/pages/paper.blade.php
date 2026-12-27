{{-- The paper is a page of its own (PaperController) in a frame: what is sent, saved and printed is made from exactly what stands there. --}}
@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<x-filament-panels::page>
    @if ($replaced)
        <p class="erp-note"><span>This one was replaced {{ $replaced['on'] === 'today' ? 'today' : "on {$replaced['on']}" }}. It is what the client had before.</span>
            <a class="aram-card__link" {{ generate_href_html($replaced['by']) }}>Open the new one</a></p>
    @endif
    @if ($changed)
        <p class="erp-note erp-note--amber"><span>The order changed after this invoice. @if ($changed['was'] === $changed['now']) The amount is the same. @else It says <b>{{ $changed['was'] }}</b>, now it would say <b>{{ $changed['now'] }}</b>. @endif</span>
            <button type="button" class="am-btn am-btn--small" x-data x-on:click="{{ Quick::opens('updateInvoice', ['deal' => $deal, 'invoice' => $changed['id']]) }}">Update the invoice</button></p>
    @endif

    <div class="erp-paper" x-data="erpPaper" data-chat="{{ $chat }}" data-client="{{ $client }}" @if ($link) data-link="{{ $link }}" @endif x-on:erp-paper.window="act(...$event.detail)">
        <div class="erp-tools">
            @if (! $replaced)
                <div class="am-seg" role="group" aria-label="Language of the paper">
                    @foreach (['en' => 'English', 'ckb' => 'Kurdish'] as $code => $called)
                        <button type="button" wire:click="language('{{ $code }}')" aria-pressed="{{ $language === $code ? 'true' : 'false' }}">{{ $called }}</button>
                    @endforeach
                </div>
                @if ($photos !== null)
                    <div class="am-seg" role="group" aria-label="Photos on the paper">
                        <button type="button" wire:click="photos(true)" aria-pressed="{{ $photos ? 'true' : 'false' }}">With photos</button>
                        <button type="button" wire:click="photos(false)" aria-pressed="{{ $photos ? 'false' : 'true' }}">Without photos</button>
                    </div>
                @endif
            @endif
            <p class="erp-saying" role="status" x-text="says"></p>
        </div>
        <div class="erp-paper__sheet" wire:key="paper-{{ $key }}" wire:ignore>
            <iframe src="{{ $address }}" title="{{ $name }}, as the client gets it" x-init="show()" x-on:load="show()"></iframe>
        </div>
        @if ($older)
            <section class="aram-card" aria-labelledby="erp-older">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-older">Older</h2></header>
                <x-erp.lines :rows="$older" />
            </section>
        @endif
    </div>
</x-filament-panels::page>
