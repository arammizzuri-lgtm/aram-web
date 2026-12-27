<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Supplier as SupplierRecord;
use App\Services\Suppliers\PriceList;
use App\Support\Money;
use Filament\Actions\Action;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** Every supplier with a list of goods, and one search through all of them. */
class PriceLists extends Page
{
    private const MANY = 50;

    protected static ?string $title = 'Price lists';

    protected string $view = 'erp.pages.price-lists';

    #[Url(except: '')]
    public string $q = '';

    public int $many = self::MANY;

    public function more(): void
    {
        $this->many += self::MANY;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('goods')->label('Add goods')->color('gray')->alpineClickHandler(Quick::opens('goods')),
            Action::make('excel')->label('From Excel')->color('gray')->alpineClickHandler(Quick::opens('excel')),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $names = SupplierRecord::query()->orderByRaw('lower(name)')->pluck('name', 'id');
        $goods = PriceList::goods()->whereIn('supplier', $names->keys());

        if (trim($this->q) === '') {
            $goods = $goods->groupBy('supplier');

            return ['more' => false, 'rows' => $names->intersectByKeys($goods)->map(fn (string $name, int $id) => [
                'key' => $id, 'name' => $name, 'says' => self::says($goods[$id]), 'amount' => '', 'url' => Goods::getUrl(['supplier' => $id]),
            ])->values()->all()];
        }

        $found = PriceList::find($goods->map(fn (array $good) => ['words' => $good['words'].' '.mb_strtolower($names[$good['supplier']])] + $good), $this->q);

        return ['more' => $found->count() > $this->many, 'rows' => $found->take($this->many)->map(fn (array $good) => [
            'key' => $good['key'],
            'name' => $good['name'],
            'says' => implode(', ', array_filter([$names[$good['supplier']], $good['in']])),
            'amount' => self::costs($good['prices']) ?? 'no price yet',
            'url' => Goods::getUrl(['supplier' => $good['supplier']]).'?q='.rawurlencode($good['name']),
        ])->all()];
    }

    /** @param  Collection<int, array<string, mixed>>  $goods */
    private static function says(Collection $goods): string
    {
        $many = $goods->count() === 1 ? '1 good' : "{$goods->count()} goods";

        return match ($need = $goods->filter(PriceList::needsPrice(...))->count()) {
            0 => $many,
            1 => "{$many}, 1 needs a price",
            default => "{$many}, {$need} need a price",
        };
    }

    /** @param  list<array{cost: ?string, currency: ?string}>  $prices */
    private static function costs(array $prices): ?string
    {
        return collect($prices)->whereNotNull('cost')->groupBy('currency')->map(fn (Collection $same) => $same->sortBy(fn (array $price) => (float) $price['cost'])
            ->map(fn (array $price) => Money::of($price['cost'], $price['currency'])->short())->unique()->values())
            ->map(fn (Collection $costs) => $costs->count() > 1 ? "{$costs->first()} to {$costs->last()}" : $costs->first())->implode(', ') ?: null;
    }
}
