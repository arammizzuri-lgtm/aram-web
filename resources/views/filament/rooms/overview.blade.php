{{-- The overview of a client room (EditClientRoom): add anything, answer what
     waits for the studio, see what waits for the client, and the money, the
     dates and the people beside it. --}}
@php
    use App\Filament\Resources\ClientRooms\Pages\EditClientRoom;
    use Filament\Support\Icons\Heroicon;
    use function Filament\Support\generate_icon_html;

    $room = $this->getRecord();
    $name = $room->client_name;
    $you = $room->forStudio();
    $them = $room->forClient();
    $dates = $room->toWatch();
    $money = $room->paymentTotals();
    $next = $room->payments->first(fn ($p) => ! $p->isPaid());
    $remind = $them->isNotEmpty() ? $room->whatsappUrl($room->reminder()) : null;
    $icons = [
        'update' => Heroicon::OutlinedCamera, 'comment' => Heroicon::OutlinedChatBubbleLeftRight, 'drawing' => Heroicon::OutlinedRectangleGroup,
        'change' => Heroicon::OutlinedPencil, 'choice' => Heroicon::OutlinedSquares2x2, 'meeting' => Heroicon::OutlinedClipboardDocumentList, 'document' => Heroicon::OutlinedDocumentText,
    ];
    $do = ['reply' => 'Answer', 'newVersion' => 'Send a new version', 'price' => 'Give a price', 'correct' => 'Correct the notes'];
    $for = ['drawing' => 'A drawing to approve', 'choice' => 'A finish to choose', 'change' => 'A price to answer', 'meeting' => 'Meeting notes to confirm', 'document' => 'A document to read'];
    $tab = fn (string $key) => "\$set('activeRelationManager', '{$key}')";
@endphp
<div class="rw-over">
    <div class="rw-add" role="group" aria-label="Add to the room">
        <h2 class="rw-h">Add</h2>
        @foreach ($this->adds() as $a)
            <button type="button" wire:click="mountAction('{{ $a->getName() }}')">{{ generate_icon_html($a->getIcon()) }}{{ $a->getLabel() }}</button>
        @endforeach
    </div>

    <div class="rw-cols">
        <div class="rw-stack">
            @if (! $room->last_seen_at)
                {{-- until they open it for the first time --}}
                <section class="am-pane rw-pane">
                    <h2 class="rw-h">Get the room ready</h2>
                    <div class="rw-steps">
                        @php($filled = $room->project->updates()->exists() || $room->drawings->isNotEmpty() || $room->documents->isNotEmpty() || $room->payments->isNotEmpty())
                        <div @class(['rw-row', 'is-done' => $room->stages->isNotEmpty()])>
                            <div class="rw-row__text"><b>Set the timeline</b><small>The stages, with their dates. {{ $name }} sees them first.</small></div>
                            <div class="rw-row__do"><x-filament::button size="sm" color="gray" wire:click="{{ $tab('progress') }}">Timeline</x-filament::button></div>
                        </div>
                        <div @class(['rw-row', 'is-done' => $filled])>
                            <div class="rw-row__text"><b>Put something in it</b><small>A photo from the site, a drawing, the contract: the buttons above.</small></div>
                        </div>
                        <div class="rw-row">
                            <div class="rw-row__text"><b>Look at it as {{ $name }} will</b></div>
                            <div class="rw-row__do"><x-filament::button size="sm" color="gray" tag="a" :href="$room->url()" target="_blank">See their room</x-filament::button></div>
                        </div>
                        <div class="rw-row">
                            <div class="rw-row__text"><b>Send the link, then the PIN</b><small>In two messages, so a forwarded link opens nothing.</small></div>
                            <div class="rw-row__do">
                                @if ($room->whatsappUrl())
                                    <x-filament::button size="sm" color="success" tag="a" :href="$room->whatsappUrl($room->message('room_invite_text'))" target="_blank">Send the link</x-filament::button>
                                    <x-filament::button size="sm" color="success" tag="a" :href="$room->whatsappUrl($room->message('room_pin_msg'))" target="_blank">Send the PIN</x-filament::button>
                                @else
                                    <x-filament::button size="sm" color="gray" wire:click="{{ $tab('settings') }}">Add their phone number</x-filament::button>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            <section class="am-pane rw-pane">
                <div class="rw-pane__top">
                    <h2 class="rw-h">For you @if ($you->isNotEmpty())<b>{{ $you->count() }}</b>@endif</h2>
                    @if ($you->whereNull('do')->count() > 1)<button class="rw-more" type="button" wire:click="seen">Mark the news as read</button>@endif
                </div>
                @if ($you->isEmpty())
                    <p class="rw-calm">Nothing waits for you in this room.</p>
                @endif
                @foreach ($you as $i)
                    <div class="rw-row" wire:key="you-{{ $i['type'] }}-{{ $i['record']->id }}">
                        {{ generate_icon_html($icons[$i['type']]) }}
                        <div class="rw-row__text">
                            <b>{{ $i['text'] }}</b>
                            @if (filled($i['words']))<q dir="auto">{{ \Illuminate\Support\Str::limit($i['words'], 400) }}</q>@endif
                            @if ($i['type'] === 'update' && $shots = array_slice($i['record']->imageUrls('sm'), 0, 4))
                                <div class="rw-row__shots">@foreach ($shots as $src)<img src="{{ $src }}" alt="" loading="lazy">@endforeach</div>
                            @endif
                            <small>{{ $i['at']?->diffForHumans() }}</small>
                        </div>
                        <div class="rw-row__do">
                            @if ($i['do'] === 'ok')
                                <x-filament::button size="sm" wire:click="ok({{ $i['record']->id }})">OK, show it</x-filament::button>
                            @elseif ($i['do'])
                                <x-filament::button size="sm" wire:click="mountAction('{{ $i['do'] }}', { id: {{ $i['record']->id }} })">{{ $do[$i['do']] }}</x-filament::button>
                            @endif
                            @if (in_array($i['do'], [null, 'reply', 'newVersion'], true))
                                <x-filament::button size="sm" color="gray" wire:click="seen('{{ $i['type'] }}', {{ $i['record']->id }})">Got it</x-filament::button>
                            @endif
                            <x-filament::button size="sm" color="gray" wire:click="{{ $tab(EditClientRoom::TABS[$i['type']]) }}">Open</x-filament::button>
                        </div>
                    </div>
                @endforeach
            </section>

            <section class="am-pane rw-pane">
                <div class="rw-pane__top">
                    <h2 class="rw-h">Waiting for {{ $name }} @if ($them->isNotEmpty())<b>{{ $them->count() }}</b>@endif</h2>
                    @if ($remind)<x-filament::button size="sm" color="success" tag="a" :href="$remind" target="_blank" :icon="Heroicon::OutlinedChatBubbleBottomCenterText">Remind them on WhatsApp</x-filament::button>@endif
                </div>
                @if ($them->isEmpty())
                    <p class="rw-calm">Nothing waits for them.</p>
                @endif
                @foreach ($them as $w)
                    <div class="rw-row" wire:key="them-{{ $w['type'] }}-{{ $w['id'] }}">
                        {{ generate_icon_html($icons[$w['type']]) }}
                        <div class="rw-row__text">
                            <b dir="auto">{{ $w['title'] ?: 'Meeting' }}</b>
                            <small>{{ $for[$w['type']] }}, {{ $w['since']->diffForHumans() }}</small>
                        </div>
                        <div class="rw-row__do"><x-filament::button size="sm" color="gray" wire:click="{{ $tab($w['section']) }}">Open</x-filament::button></div>
                    </div>
                @endforeach
            </section>
        </div>

        <div class="rw-stack">
            @if ($dates->isNotEmpty())
                <section class="am-pane rw-pane">
                    <h2 class="rw-h">Dates to watch</h2>
                    @foreach ($dates as $d)
                        <div class="rw-row">
                            <div class="rw-row__text"><b><bdi>{{ $d['name'] }}</bdi> {{ $d['text'] }} {{ $d['on']->format('j M Y') }}</b></div>
                            <button class="rw-more" type="button" wire:click="{{ $tab($d['section']) }}">Open</button>
                        </div>
                    @endforeach
                </section>
            @endif

            @if ($money['total'] > 0)
                <section class="am-pane rw-pane">
                    <div class="rw-pane__top">
                        <h2 class="rw-h">Payments</h2>
                        <button class="rw-more" type="button" wire:click="{{ $tab('payments') }}">All of them</button>
                    </div>
                    <span class="rw-bar"><i style="width: {{ $money['percent'] }}%"></i></span>
                    <p class="rw-sub">{{ $room->money($money['paid'], 'en') }} paid of {{ $room->money($money['total'], 'en') }}</p>
                    @if ($next)<p class="rw-sub">Next: <bdi>{{ $next->label }}</bdi>, {{ $room->money($next->amount, 'en') }}{{ $next->due_on ? ', due '.$next->due_on->format('j M') : '' }}</p>@endif
                </section>
            @endif

            <section class="am-pane rw-pane">
                <div class="rw-pane__top">
                    <h2 class="rw-h">People</h2>
                    <button class="rw-more" type="button" wire:click="{{ $tab('people') }}">{{ $room->members->isEmpty() ? 'Who can join' : 'All of them' }}</button>
                </div>
                <div class="rw-row">
                    <div class="rw-row__text"><b dir="auto">{{ $name }}</b><small>The client, {{ $room->last_seen_at ? 'last opened '.$room->last_seen_at->diffForHumans() : 'has not opened it yet' }}</small></div>
                </div>
                @foreach ($room->members as $m)
                    <div class="rw-row">
                        <div class="rw-row__text"><b dir="auto">{{ $m->name }}</b><small>{{ $m->roleName('en') }}, {{ ! $m->is_active ? 'not let in now' : ($m->last_seen_at ? 'last opened '.$m->last_seen_at->diffForHumans() : 'has not opened it yet') }}</small></div>
                    </div>
                @endforeach
            </section>
        </div>
    </div>
</div>
