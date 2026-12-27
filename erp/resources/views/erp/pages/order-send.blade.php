{{-- What can be sent to the client: the papers there are, and those that can still be made. --}}
@php
    use Filament\Support\Icons\Heroicon;
@endphp
<template x-for="paper in sheet.papers.filter((paper) => ! ['withdrawn', 'they said no'].includes(paper.state))" :key="paper.kind + paper.id">
    <x-filament::dropdown.list.item tag="a" ::href="paper.url" x-navigate :icon="Heroicon::OutlinedPaperAirplane"><span x-text="`${paper.name} ${paper.number}`"></span></x-filament::dropdown.list.item>
</template>
<x-filament::dropdown.list.item x-show="! sheet.papers.some((paper) => paper.kind === 'goods' && paper.state !== 'withdrawn')" :icon="Heroicon::OutlinedDocumentText" @click="pop('invoice'); close()">Make the invoice</x-filament::dropdown.list.item>
<x-filament::dropdown.list.item x-show="sheet.unbilled.length" :icon="Heroicon::OutlinedTruck" @click="pop('invoice', { charge: 'all' }); close()">Make a delivery invoice</x-filament::dropdown.list.item>
<x-filament::dropdown.list.item :icon="Heroicon::OutlinedTag" @click="pop('offer'); close()">Make a price offer</x-filament::dropdown.list.item>
