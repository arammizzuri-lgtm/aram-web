{{-- Tasks (App\Filament\Pages\Tasks): Today, the board, the timeline and a month.
     Cards are dragged with Sortable, which the admin already ships; each also has
     its next step as a button, which is all a phone needs. A card or a bar opens
     the task. Styled in admin.css, Tasks. --}}
@use('App\Models\Task')
@use('App\Filament\Pages\Tasks')
<x-filament-panels::page>
    {{-- the last task due today, done: confetti (none for those who ask for less motion) --}}
    <div hidden x-data x-on:tasks-cleared.window="
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const box = document.createElement('div');
        box.className = 'tk-confetti';
        for (let i = 0; i < 80; i++) {
            const bit = document.createElement('i');
            bit.style.cssText = `left:${Math.random() * 100}%;background:${['#E8B834', '#CE1126', '#007A3D', '#ffffff'][i % 4]};animation-delay:${Math.random() * .5}s;--x:${(Math.random() - .5) * 220}px;--r:${Math.random() * 900 - 450}deg`;
            box.append(bit);
        }
        document.body.append(box);
        setTimeout(() => box.remove(), 3500);
    "></div>

    <div class="am-tabs tk-views" role="group" aria-label="View">
        @foreach (['today' => 'Today', 'board' => 'Board', 'timeline' => 'Timeline', 'calendar' => 'Calendar'] as $view => $name)
            <button type="button" wire:click="$set('show', '{{ $view }}')" @class(['is-on' => $show === $view]) aria-pressed="{{ $show === $view ? 'true' : 'false' }}">{{ $name }}</button>
        @endforeach
    </div>

    {{-- how to write it shows once you are in the field, and not again after each task --}}
    <form class="tk-quick" wire:submit="quickAdd($el.querySelector('input').value)"
          x-data="{ told: false }" x-on:submit="told = true" x-on:focusout="told = false" :class="told && 'is-told'">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
        <input class="am-field" type="text" wire:model.live.debounce.400ms="quick" maxlength="300" autocomplete="off" enterkeyhint="done"
               aria-label="Add a task in one line" aria-describedby="tk-quick-help"
               placeholder="Add a task in one line: Call Dara tomorrow 4pm #client">
        @if ($preview)
            <p class="tk-quick__say" aria-live="polite">
                <b dir="auto">{{ $preview['title'] ?: 'What to do?' }}</b>
                <span class="am-left">Due {{ $preview['due_at']->format('D j M, H:i') }}</span>
                @foreach ($preview['labels'] as $key)
                    <span class="tk-chip" style="--c: {{ Tasks::LABEL_COLOURS[$labels[$key]['colour'] ?? ''] ?? '#9a9a9a' }}">{{ $labels[$key]['name'] ?? $key }}</span>
                @endforeach
                @if ($preview['priority'] !== 'normal')
                    <span>{{ Task::PRIORITIES[$preview['priority']] }} priority</span>
                @endif
                @if ($preview['place'])
                    <span dir="auto">{{ $preview['place'] }}</span>
                @endif
                <small>Enter to add</small>
            </p>
        @else
            <p class="tk-quick__say tk-quick__help" id="tk-quick-help">Say when: tonight, tomorrow, fri, in 2 weeks, 5/12, 4pm. Then, if you like, #label, !high or !low, and @ with a client or a project.</p>
        @endif
    </form>

    {{-- Today is calm: no counts, no labels — only today's cards --}}
    @unless ($show === 'today')
        <div class="tk-line">
            <p class="tk-counts">
                @if ($counts['late'])<span class="is-late"><b>{{ $counts['late'] }}</b>late</span>@endif
                <span><b>{{ $counts['today'] }}</b>due today</span>
                <span><b>{{ $counts['week'] }}</b>in the next 7 days</span>
                <span><b>{{ $counts['open'] }}</b>open</span>
                @if ($streak > 1)<span>🔥 <b>{{ $streak }}</b>days in a row with nothing late</span>@endif
            </p>
            @if ($labels->isNotEmpty())
                <div class="tk-filter" role="group" aria-label="Show only one label">
                    @foreach ($labels as $key => $l)
                        <button type="button" wire:click="$set('label', @js($label === $key ? '' : (string) $key))" aria-pressed="{{ $label === $key ? 'true' : 'false' }}"
                                @class(['tk-chip', 'is-on' => $label === $key]) style="--c: {{ Tasks::LABEL_COLOURS[$l['colour']] ?? '#9a9a9a' }}">
                            {{ $l['name'] }}<span>{{ $labelCounts[$key] ?? 0 }}</span>
                        </button>
                    @endforeach
                    @if ($label !== '')<button type="button" class="aram-card__link" wire:click="$set('label', '')">Show all</button>@endif
                </div>
            @endif
        </div>
        @if ($timing || $busyWeek)
            <div class="tk-notes">
                @if ($timing)
                    <p class="tk-note tk-note--on"><i aria-hidden="true"></i><span>Timing <b dir="auto">{{ Str::limit($timing->title, 40) }}</b></span>
                        <button type="button" class="aram-card__link" wire:click="toggleTimer({{ $timing->id }})">Stop</button></p>
                @endif
                @if ($busyWeek)
                    <p class="tk-note"><span><b>Busy week</b> {{ $busyWeek['from']->format('j M') }} – {{ $busyWeek['to']->format('j M') }}: {{ Task::hm($busyWeek['minutes']) }} of work, more than a {{ Task::hm(Tasks::WEEK_MINUTES) }} week</span>
                        @if ($show !== 'calendar')<a class="aram-card__link" {{ \Filament\Support\generate_href_html(Tasks::getUrl(['show' => 'calendar', 'month' => $busyWeek['from']->format('Y-m')])) }}>See the days</a>@endif</p>
                @endif
            </div>
        @endif
    @endunless

    @if ($show === 'timeline')
        {{-- drag a bar to move the task, its start with it, or its end to change only when it is due; in whole days --}}
        <div class="tl" x-data="{
            moved: false,
            grab(e, endOnly) {
                if (e.button !== 0) return;
                const bar = e.target.closest('.tl-bar'), w = bar.parentElement.getBoundingClientRect().width, x0 = e.clientX;
                const left = parseFloat(bar.style.left), width = parseFloat(bar.style.width), days = {{ $timeline['days'] ?? 1 }};
                const said = bar.parentElement.querySelector('.tl-left'), was = said.textContent;
                let n = 0;
                this.moved = false;
                bar.setPointerCapture(e.pointerId);
                const move = (ev) => {
                    this.moved ||= Math.abs(ev.clientX - x0) > 4;
                    if (! this.moved) return;
                    n = Math.round((ev.clientX - x0) / w * days);
                    const d = n / days * 100;
                    endOnly ? bar.style.width = Math.max(1.2, width + d) + '%' : bar.style.left = (left + d) + '%';
                    const due = new Date(bar.dataset.due + 'T12:00');
                    due.setDate(due.getDate() + n);
                    said.textContent = (endOnly ? 'Due ' : 'To ') + due.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' });
                };
                const up = () => {
                    bar.removeEventListener('pointermove', move);
                    bar.removeEventListener('pointerup', up);
                    bar.removeEventListener('pointercancel', up);
                    if (n) { this.$wire.shiftOnTimeline(+bar.dataset.id, n, endOnly) } else { bar.style.left = left + '%'; bar.style.width = width + '%'; said.textContent = was }
                };
                bar.addEventListener('pointermove', move);
                bar.addEventListener('pointerup', up);
                bar.addEventListener('pointercancel', up);
            },
        }">
            @if ($timeline['groups']->isEmpty())
                <p class="tk-empty">Nothing on the timeline yet. Add a task, or start from a template.</p>
            @else
                <div class="tl-row tl-head">
                    <div class="tl-name"></div>
                    <div class="tl-track">
                        @foreach ($timeline['ticks'] as $tick)
                            <span class="tl-tick" style="left: {{ $tick['left'] }}%">{{ $tick['label'] }}</span>
                        @endforeach
                        @foreach ($timeline['heat'] as $h)
                            <span class="tl-heat busy-{{ $h['level'] }}" style="left: {{ $h['left'] }}%; width: {{ $h['width'] }}%" title="{{ $h['title'] }}"></span>
                        @endforeach
                        <span class="tl-now" style="left: {{ $timeline['today'] }}%"></span>
                    </div>
                </div>
                @foreach ($timeline['groups'] as $group => $rows)
                    <p class="tl-group">{{ $group }}</p>
                    @foreach ($rows as $row)
                        @php
                            $t = $row['task'];
                            [$ticked, $all] = $t->steps();
                            $end = $row['left'] + $row['width'];
                            $open = "mountAction('openTask', { task: {$t->id} })";
                        @endphp
                        <div class="tl-row" wire:key="tl-{{ $t->id }}">
                            <button type="button" class="tl-name" wire:click="{{ $open }}" title="{{ $t->title }}" dir="auto">{{ $t->title }}</button>
                            <div class="tl-track">
                                <span class="tl-now" style="left: {{ $timeline['today'] }}%"></span>
                                @if ($t->status === 'done')
                                    <button type="button" class="tl-bar tl-bar--done" style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"
                                            wire:click="{{ $open }}" aria-label="{{ $t->title }}"
                                            title="{{ $t->startsAt()->timezone(Task::TZ)->format('j M') }} → {{ $t->due_at->copy()->timezone(Task::TZ)->format('D j M, H:i') }}">
                                        @if ($all)<span class="tl-fill" style="width: {{ round($ticked / $all * 100) }}%"></span>@endif
                                    </button>
                                @else
                                    <button type="button" class="tl-bar tl-bar--{{ $t->urgency() }} is-draggable" style="left: {{ $row['left'] }}%; width: {{ $row['width'] }}%"
                                            data-id="{{ $t->id }}" data-due="{{ $t->due_at->copy()->timezone(Task::TZ)->toDateString() }}"
                                            x-on:pointerdown="grab($event, false)" x-on:click="moved ? moved = false : $wire.{{ $open }}" aria-label="{{ $t->title }}"
                                            title="{{ $t->startsAt()->timezone(Task::TZ)->format('j M') }} → {{ $t->due_at->copy()->timezone(Task::TZ)->format('D j M, H:i') }} · drag it to move it, or its end to change when it is due">
                                        @if ($all)<span class="tl-fill" style="width: {{ round($ticked / $all * 100) }}%"></span>@endif
                                        <span class="tl-end" x-on:pointerdown.stop="grab($event, true)" aria-hidden="true"></span>
                                    </button>
                                @endif
                                <span @class(['tl-left', 'tl-left--danger' => $t->isLate()])
                                      style="{{ $end <= 72 ? 'left: calc('.$end.'% + 6px)' : ($row['left'] < 14 ? 'left: calc('.$row['left'].'% + 6px)' : 'right: calc('.(100 - $row['left']).'% + 6px)') }}">{{ $t->timeLeft() }}</span>
                            </div>
                        </div>
                    @endforeach
                @endforeach
            @endif
        </div>
    @elseif ($show === 'calendar')
        {{-- a month: drag a task to another day to move it there, at the same time --}}
        <div class="cal">
            <div class="cal-head">
                <h2>{{ $calendar['month']->format('F Y') }}</h2>
                <button type="button" class="am-btn am-btn--small" wire:click="$set('month', '')">This month</button>
                <button type="button" class="am-btn am-btn--small" wire:click="$set('month', @js($calendar['prev']))" aria-label="Previous month">‹</button>
                <button type="button" class="am-btn am-btn--small" wire:click="$set('month', @js($calendar['next']))" aria-label="Next month">›</button>
            </div>
            <div class="cal-grid">
                @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $wd)
                    <div class="cal-wd">{{ $wd }}</div>
                @endforeach
                @foreach ($calendar['days'] as $day)
                    <div @class(['cal-day', 'is-out' => ! $day['in'], 'is-today' => $day['today'], 'is-empty' => $day['tasks']->isEmpty()]) wire:key="day-{{ $day['key'] }}">
                        @php $dayLevel = $day['busy'] ? 'busy-'.Tasks::busyLevel($day['busy'], Tasks::DAY_MINUTES) : '' @endphp
                        <p class="cal-day__n"><span class="cal-day__wd">{{ $day['date']->format('D') }}</span> {{ $day['date']->format('j') }}<span class="cal-day__m"> {{ $day['date']->format('M') }}</span>@if ($day['today'])<em>Today</em>@endif
                            @if ($day['busy'])<b class="cal-day__h {{ $dayLevel }}" title="{{ Task::hm($day['busy']) }} of work; a full day is {{ Task::hm(Tasks::DAY_MINUTES) }}">{{ Task::hm($day['busy']) }}</b>@endif</p>
                        @if ($day['busy'])
                            <span class="cal-busy {{ $dayLevel }}" aria-hidden="true"><i style="width: {{ min(100, round($day['busy'] / Tasks::DAY_MINUTES * 100)) }}%"></i></span>
                        @endif
                        <div class="cal-list" data-day="{{ $day['key'] }}"
                             x-data x-init="Sortable.create($el, {
                                 group: 'cal', sort: false, animation: 150, delay: 220, delayOnTouchOnly: true, draggable: '.cal-task',
                                 onAdd: (e) => { e.item.remove(); $wire.moveToDay(+e.item.dataset.id, e.to.dataset.day) },
                             })">
                            @foreach ($day['tasks'] as $t)
                                <a href="{{ Tasks::openUrl($t) }}" data-id="{{ $t->id }}" wire:key="cal-{{ $t->id }}"
                                        @class(['cal-task', 'cal-task--'.$t->urgency(), 'is-done' => $t->status === 'done'])
                                        wire:click.prevent="mountAction('openTask', { task: {{ $t->id }} })"
                                        title="{{ $t->title }}: {{ $t->timeLeft() }}{{ ($place = $t->place()) ? ' · '.$place : '' }}">
                                    <b>{{ $t->due_at->copy()->timezone(Task::TZ)->format('H:i') }}</b> {{ $t->title }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                    @if ($loop->iteration % 7 === 0 && ($weekBusy = $calendar['weeks'][intdiv($loop->index, 7)]))
                        @php $weekLevel = Tasks::busyLevel($weekBusy, Tasks::WEEK_MINUTES) @endphp
                        <div class="cal-week busy-{{ $weekLevel }}">
                            <span class="cal-week__bar" aria-hidden="true"><i style="width: {{ min(100, round($weekBusy / Tasks::WEEK_MINUTES * 100)) }}%"></i></span>
                            Week of {{ $calendar['days'][$loop->index - 6]['date']->format('j M') }}: {{ Task::hm($weekBusy) }} of work{{ $weekLevel === 3 ? ', more than a '.Task::hm(Tasks::WEEK_MINUTES).' week' : ' of '.Task::hm(Tasks::WEEK_MINUTES) }}
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    @elseif ($show === 'today')
        <section class="tk-focus">
            <header class="tk-focus__head">
                <h2>{{ now(Task::TZ)->format('l j F') }}</h2>
                <p>{{ $focus['tasks']->count() ?: 'Nothing' }} left for today{{ $focus['done'] ? ' · '.$focus['done'].' done' : '' }}{{ $streak > 1 ? ' · 🔥 '.$streak.' days in a row with nothing late' : '' }}</p>
            </header>
            @forelse ($focus['tasks'] as $t)
                @include('filament.pages.task-card', ['focus' => true])
            @empty
                <p class="tk-empty">All clear. Enjoy the rest of the day.</p>
            @endforelse
        </section>
    @else
        <div class="tk-board" x-data="{ col: 'todo' }">
            <div class="am-seg tk-cols" role="group" aria-label="Column">
                @foreach ($columns as $status => $tasks)
                    <button type="button" x-on:click="col = '{{ $status }}'" :aria-pressed="col === '{{ $status }}'">{{ Task::STATUSES[$status] }} <b>{{ $tasks->count() }}</b></button>
                @endforeach
            </div>
            @foreach ($columns as $status => $tasks)
                <section class="tk-col" :class="{ 'is-open': col === '{{ $status }}' }">
                    <header class="tk-col__head">
                        <h2>{{ Task::STATUSES[$status] }}</h2>
                        <b>{{ $tasks->count() }}</b>
                    </header>
                    <div class="tk-list" data-status="{{ $status }}" wire:key="list-{{ $status }}"
                         x-data x-init="Sortable.create($el, {
                             group: 'tasks', sort: false, animation: 150, delay: 220, delayOnTouchOnly: true,
                             draggable: '.tk-card', filter: 'button, input, label, summary', preventOnFilter: false,
                             onAdd: (e) => { e.item.remove(); $wire.move(+e.item.dataset.id, e.to.dataset.status) },
                         })">
                        @forelse ($tasks as $t)
                            @include('filament.pages.task-card')
                        @empty
                            <p class="tk-empty">{{ $status === 'done' ? 'Done tasks stay here for two weeks.' : 'Nothing here.' }}</p>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
