{{-- Filament's own Builder or Repeater. On a page that uses DrawsOpenSections, an item still
     closed gets a waiting line in place of its fields, and asks for them when it is opened. --}}
@php
    $page = $getLivewire();
    if (property_exists($page, 'closedSections')) {
        $wrong = $page->getErrorBag()->keys();
        $isShut = $isCollapsed;
        $items = [];
        foreach ($getItems() as $itemKey => $item) {
            $path = $item->getStatePath();
            // the first time it is seen, as the form asks (one just added comes open)
            $page->closedSections[$path] ??= $isShut($item);
            // something in it is wrong: Filament opens it, so its fields must be there
            if ($page->closedSections[$path] && collect($wrong)->contains(fn ($name) => str_starts_with($name, $path.'.'))) {
                $page->closedSections[$path] = false;
            }
            $items[$itemKey] = $page->closedSections[$path]
                ? new \App\Filament\Forms\ClosedItem($item, '<p class="am-opening" x-intersect.once.margin.300px="$wire.openSection('.e(\Illuminate\Support\Js::from($path)).', '.e(\Illuminate\Support\Js::from($getKey())).')">Opening…</p>')
                : $item;
        }
        $getItems = fn () => $items;
        $isCollapsed = fn ($item) => $isShut($item instanceof \App\Filament\Forms\ClosedItem ? $item->item : $item);
    }
@endphp
@include($getDefaultView() ?? 'filament-forms::components.builder')
