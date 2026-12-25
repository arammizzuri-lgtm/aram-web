{{-- Filament's page header, in the studio's own order: the way back (on a
     record), the name of the place and whether it is on the website, what can be
     done, and the place's other pages as tabs. Deleting waits behind "More"; on a phone so does everything
     past the first two buttons. The places come from App\Filament\AdminMenu. --}}
@props([
    'actions' => [],
    'actionsAlignment' => null,
    'breadcrumbs' => [],
    'heading' => null,
    'subheading' => null,
    'photo' => null,
])

@php
    use App\Filament\AdminMenu;
    use App\Models\ClientRoom;
    use App\Models\JobOpening;
    use Filament\Actions\Action;
    use Filament\Actions\ActionGroup;
    use Filament\Actions\DeleteAction;
    use Filament\Actions\ForceDeleteAction;
    use Filament\Support\Facades\FilamentView;
    use Filament\Support\Icons\Heroicon;
    use Filament\View\PanelsRenderHook;

    $scopes = $this->getRenderHookScopes();
    ['place' => $place, 'tabs' => $tabs, 'back' => $back] = AdminMenu::head($this);

    // whether what is open is on the website, said beside its name
    $record = method_exists($this, 'getRecord') ? $this->getRecord() : null;
    $live = match (true) {
        ! $record?->exists => null,
        method_exists($record, 'trashed') && $record->trashed() => ['gray', 'In the trash'],
        $record instanceof JobOpening => JobOpening::listed()->whereKey($record->getKey())->exists() ? ['success', 'Live'] : ['gray', 'Hidden'],
        $record instanceof ClientRoom => $record->is_open ? null : ['gray', 'Closed'],
        isset($record->getAttributes()['is_published']) => $record->is_published ? ['success', 'Live'] : ['gray', 'Hidden'],
        default => null,
    };

    $visible = collect($actions)->filter(fn ($action) => $action->isVisible());
    [$quiet, $shown] = $visible->partition(fn ($action) => $action instanceof DeleteAction || $action instanceof ForceDeleteAction);
    // on a phone: two buttons, the coloured ones first; the rest, and what a menu holds, under "More"
    $first = $shown->filter(fn ($action) => $action instanceof Action || $action->isButton())->sortBy(fn ($action) => $action->getColor() === 'gray' ? 1 : 0)->take(2);
    $rest = $shown->reject(fn ($action, $key) => $first->has($key));
    $more = fn ($items, string $where) => ActionGroup::make($items->flatMap(fn ($action) => $action instanceof ActionGroup ? $action->getActions() : [$action])
        ->map(fn ($action) => $action->getClone())->values()->all())
        ->livewire($this)->label('More')->icon(Heroicon::EllipsisHorizontal)->color('gray')->iconButton()
        ->extraAttributes(['class' => "am-more {$where}"]);
    $buttons = $shown->map(fn ($action, $key) => $rest->has($key)
        ? $action->getClone()->extraAttributes(['class' => 'am-wide'], merge: true) : $action)->values();
    if ($rest->isNotEmpty()) {
        $buttons->push($more($rest->concat($quiet), 'am-phone'));
    }
    if ($quiet->isNotEmpty()) {
        $buttons->push($more($quiet, $rest->isNotEmpty() ? 'am-wide' : ''));
    }

    $before = FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $scopes);
    $after = FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $scopes);
@endphp

<header {{ $attributes->class(['fi-header', 'am-head']) }}>
    @if ($back)
        <a class="am-back" {{ \Filament\Support\generate_href_html($back['url']) }}>
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M12 4 6 10l6 6"/></svg>{{ $back['label'] }}
        </a>
    @endif
    <div class="am-head__row">
        {{ $photo }}
        <div class="am-head__text">
            {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE, scopes: $scopes) }}
            @if (filled($place ?? $heading))
                <h1 class="fi-header-heading" dir="auto">{{ $place ?? $heading }}</h1>
            @endif
            @if ($live)
                <x-filament::badge :color="$live[0]">{{ $live[1] }}</x-filament::badge>
            @endif
            {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, scopes: $scopes) }}
            {{ $slot }}
        </div>

        @if (filled($before) || $buttons->isNotEmpty() || filled($after))
            <div class="fi-header-actions-ctn">
                {{ $before }}
                <x-filament::actions :actions="$buttons->all()" :alignment="$actionsAlignment" />
                {{ $after }}
            </div>
        @endif
    </div>

    @if ($tabs)
        <nav class="am-tabs" aria-label="{{ $place }}" x-data x-init="$el.querySelector('.is-on')?.scrollIntoView({ block: 'nearest', inline: 'center' })">
            @foreach ($tabs as $tab)
                <a {{ \Filament\Support\generate_href_html($tab['url']) }} @class(['is-on' => $tab['on']]) @if ($tab['on']) aria-current="page" @endif>
                    {{ $tab['label'] }}@if ($tab['badge'])<b>{{ $tab['badge'] }}</b>@endif
                </a>
            @endforeach
        </nav>
    @endif
    @if (filled($subheading))
        <p class="fi-header-subheading">{{ $subheading }}</p>
    @endif
</header>
