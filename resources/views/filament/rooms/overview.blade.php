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
    $people = $room->members->map(fn ($m) => [$m->name, $m->roleName('en'), ! $m->is_active ? 'not let in now' : ($m->last_seen_at ? 'last opened '.$m->last_seen_at->diffForHumans() : 'has not opened it yet')])
        ->prepend([$name, 'The client', $room->last_seen_at ? 'last opened '.$room->last_seen_at->diffForHumans() : 'has not opened it yet']);
@endphp
<div class="rw-over">
    <section class="aram-card rw-add" aria-labelledby="rw-add">
        <h2 class="aram-card__title" id="rw-add">Add</h2>
        @foreach ($this->adds() as $a)
            <button type="button" wire:click="mountAction('{{ $a->getName() }}')">{{ generate_icon_html($a->getIcon()) }}{{ $a->getLabel() }}</button>
        @endforeach
    </section>

    <div class="rw-cols">
        <div>
            @if (! $room->last_seen_at)
                {{-- until they open it for the first time --}}
                @php($filled = $room->project->updates()->exists() || $room->drawings->isNotEmpty() || $room->documents->isNotEmpty() || $room->payments->isNotEmpty())
                <section class="aram-card rw-steps">
                    <div class="aram-card__head"><h2 class="aram-card__title">Get the room ready</h2></div>
                    <div @class(['rw-row', 'is-done' => $room->stages->isNotEmpty()])>
                        <span class="am-row__icon"></span>
                        <div class="rw-row__text"><b>Set the timeline</b><small>The stages, with their dates. <bdi>{{ $name }}</bdi> sees them first.</small></div>
                        <div class="rw-row__do"><x-filament::button size="sm" color="gray" wire:click="{{ $tab('progress') }}">Timeline</x-filament::button></div>
                    </div>
                    <div @class(['rw-row', 'is-done' => $filled])>
                        <span class="am-row__icon"></span>
                        <div class="rw-row__text"><b>Put something in it</b><small>A photo from the site, a drawing, the contract: the buttons above.</small></div>
                    </div>
                    <div class="rw-row">
                        <span class="am-row__icon"></span>
                        <div class="rw-row__text"><b>Look at it as <bdi>{{ $name }}</bdi> will</b></div>
                        <div class="rw-row__do"><x-filament::button size="sm" color="gray" tag="a" :href="$room->url()" target="_blank">See their room</x-filament::button></div>
                    </div>
                    <div class="rw-row">
                        <span class="am-row__icon"></span>
                        <div class="rw-row__text"><b>Send the link, then the PIN</b><small>In two messages, so a forwarded link opens nothing.</small></div>
                        <div class="rw-row__do">
                            @if ($room->whatsappUrl())
                                <x-filament::button size="sm" color="gray" tag="a" :href="$room->whatsappUrl($room->message('room_invite_text'))" target="_blank">Send the link</x-filament::button>
                                <x-filament::button size="sm" color="gray" tag="a" :href="$room->whatsappUrl($room->message('room_pin_msg'))" target="_blank">Send the PIN</x-filament::button>
                            @else
                                <x-filament::button size="sm" color="gray" wire:click="{{ $tab('settings') }}">Add their phone number</x-filament::button>
                            @endif
                        </div>
                    </div>
                </section>
            @endif

            <section class="aram-card">
                <div class="aram-card__head">
                    <h2 class="aram-card__title">Waiting for you @if ($you->isNotEmpty())<span class="am-row__count">{{ $you->count() }}</span>@endif</h2>
                    @if ($you->whereNull('do')->count() > 1)<button class="aram-card__link" type="button" wire:click="seen">Mark the news as read</button>@endif
                </div>
                @if ($you->isEmpty())
                    <p class="aram-msg__empty">Nothing waits for you in this room.</p>
                @endif
                @foreach ($you as $i)
                    <div class="rw-row" wire:key="you-{{ $i['type'] }}-{{ $i['record']->id }}">
                        <span class="am-row__icon">{{ generate_icon_html($icons[$i['type']]) }}</span>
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
                                <x-filament::button size="sm" color="gray" wire:click="ok({{ $i['record']->id }})">OK, show it</x-filament::button>
                            @elseif ($i['do'])
                                <x-filament::button size="sm" color="gray" wire:click="mountAction('{{ $i['do'] }}', { id: {{ $i['record']->id }} })">{{ $do[$i['do']] }}</x-filament::button>
                            @endif
                            @if (in_array($i['do'], [null, 'reply', 'newVersion'], true))
                                <x-filament::button size="sm" color="gray" wire:click="seen('{{ $i['type'] }}', {{ $i['record']->id }})">Got it</x-filament::button>
                            @endif
                            <button class="aram-card__link" type="button" wire:click="{{ $tab(EditClientRoom::TABS[$i['type']]) }}">Open</button>
                        </div>
                    </div>
                @endforeach
            </section>

            <section class="aram-card">
                <div class="aram-card__head">
                    <h2 class="aram-card__title">Waiting for <bdi>{{ $name }}</bdi></h2>
                    @if ($remind)<a class="aram-card__link" href="{{ $remind }}" target="_blank" rel="noopener" title="Opens WhatsApp with everything that waits for them, in their language">Remind them</a>@endif
                </div>
                @if ($them->isEmpty())
                    <p class="aram-msg__empty">Nothing waits for them.</p>
                @endif
                @foreach ($them as $w)
                    <button type="button" class="am-row" wire:key="them-{{ $w['type'] }}-{{ $w['id'] }}" wire:click="{{ $tab($w['section']) }}">
                        <span class="am-row__icon am-row__icon--quiet">{{ generate_icon_html($icons[$w['type']]) }}</span>
                        <span class="am-row__text"><b dir="auto">{{ $w['title'] ?: 'Meeting' }}</b><span>{{ $for[$w['type']] }}</span></span>
                        <span class="am-row__when">{{ $w['since']->diffForHumans() }}</span>
                    </button>
                @endforeach
            </section>
        </div>

        <div>
            @if ($dates->isNotEmpty())
                <section class="aram-card">
                    <div class="aram-card__head"><h2 class="aram-card__title">Dates to watch</h2></div>
                    @foreach ($dates as $d)
                        <button type="button" class="am-row am-row--slim" wire:click="{{ $tab($d['section']) }}">
                            <span class="am-row__text"><b dir="auto">{{ $d['name'] }}</b><span @class(['is-late' => $d['on']->isPast()])>{{ ucfirst($d['text']) }} {{ $d['on']->format('j M Y') }}</span></span>
                        </button>
                    @endforeach
                </section>
            @endif

            @if ($money['total'] > 0)
                <section class="aram-card">
                    <div class="aram-card__head">
                        <h2 class="aram-card__title">Payments</h2>
                        <button class="aram-card__link" type="button" wire:click="{{ $tab('payments') }}">All of them</button>
                    </div>
                    <div class="rw-money">
                        <p><b>{{ $room->money($money['paid'], 'en') }}</b> paid of {{ $room->money($money['total'], 'en') }}</p>
                        <span class="rw-bar"><i style="width: {{ $money['percent'] }}%"></i></span>
                        @if ($next)<p>Next: <bdi>{{ $next->label }}</bdi>, {{ $room->money($next->amount, 'en') }}{{ $next->due_on ? ', due '.$next->due_on->format('j M') : '' }}</p>@endif
                    </div>
                </section>
            @endif

            <section class="aram-card">
                <div class="aram-card__head">
                    <h2 class="aram-card__title">People</h2>
                    <button class="aram-card__link" type="button" wire:click="{{ $tab('people') }}">{{ $room->members->isEmpty() ? 'Who can join' : 'All of them' }}</button>
                </div>
                @foreach ($people as [$who, $role, $seen])
                    <div class="am-row am-row--slim"><span class="am-row__text"><b dir="auto">{{ $who }}</b><span>{{ $role }}, {{ $seen }}</span></span></div>
                @endforeach
            </section>
        </div>
    </div>
</div>
