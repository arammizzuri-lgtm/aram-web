<?php

namespace App\Services\Suppliers;

use App\Models\CatalogueItem;
use App\Models\CatalogueItemPrice;
use App\Models\CrystalPrice;
use App\Models\CrystalProduct;
use App\Models\CrystalSize;
use App\Models\DealLine;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Supplier;
use App\Models\Unit;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What suppliers sell and what it costs there.
 *
 * The lists have grown in three kinds: goods with sizes, crystals by colour and size, goods with a price by quantity.
 * An order finds all three, so here they are one: goods in groups, each with a box for every cost it can have.
 */
final class PriceList
{
    private const FINISHES = ['plain' => 'Plain colours', 'ab' => 'AB colours', 'special' => 'Opals, neons and effects'];

    /**
     * In the order people count: P2 before P10.
     *
     * @return Collection<int, array{supplier: int, group: string, path: list<string>, in: string, key: string, name: string, says: string, photo: ?string, words: string, prices: list<array{key: string, label: string, cost: ?string, currency: ?string}>}>
     */
    public static function goods(?int $supplier = null): Collection
    {
        $in = fn (Builder $goods) => $goods->when($supplier, fn (Builder $goods) => $goods->where('supplier_id', $supplier));
        $by = fn (string $what) => fn (array $a, array $b) => strnatcasecmp($a[$what], $b[$what]);

        return collect([self::withSizes($in), self::crystals($in), self::byQuantity($in)])
            ->flatMap(fn (Collection $goods) => $goods->sortBy([$by('in'), $by('name')]))
            ->map(fn (array $good) => $good + ['words' => mb_strtolower(implode(' ', [$good['in'], $good['name'], $good['says'], ...array_column($good['prices'], 'label')]))])
            ->values();
    }

    /**
     * Every word that was typed is in its name, its group or its sizes.
     *
     * @param  Collection<int, array<string, mixed>>  $goods
     */
    public static function find(Collection $goods, string $typed): Collection
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim($typed)), flags: PREG_SPLIT_NO_EMPTY);

        return $goods->filter(fn (array $good) => array_all($words, fn (string $word) => str_contains($good['words'], $word)))->values();
    }

    /**
     * What an order finds: every size is an item of its own, under the name it gets there.
     * shortcut: reads every list at each search, half a second for 2,000 goods; when there are more, let the database search.
     *
     * @return Collection<int, array{key: string, name: string, supplier: string, photo: ?string, cost: ?string, currency: ?string}>
     */
    public static function items(string $typed): Collection
    {
        $suppliers = Supplier::query()->pluck('name', 'id');

        return self::find(self::goods()->filter(fn (array $good) => $good['supplier'] === null || $suppliers->has($good['supplier']))
            ->flatMap(fn (array $good) => array_map(function (array $price) use ($good, $suppliers): array {
                $older = ! str_starts_with($good['key'], 'good-');
                $many = str_starts_with($good['key'], 'item-') ? $price['label'] : ''; // no size: from how many it costs this
                $supplier = $suppliers->get($good['supplier']);

                return [
                    'key' => strtr($price['key'], ['good' => 'product', '-' => ':']), // as CatalogueLookup::resolve() takes it
                    'name' => self::called($older ? [] : $good['path'], $good['name'], $many === '' ? $price['label'] : ''),
                    'supplier' => implode(', ', array_filter([$supplier, 'price list', $many])),
                    'photo' => $good['photo'],
                    'words' => mb_strtolower(implode(' ', [$supplier, $good['in'], $good['name'], $good['says'], $price['label']])),
                ] + $price;
            }, $good['prices'])), $typed);
    }

    /**
     * What a good is called in an order. A code like P13 says nothing without its group; a real name stands alone.
     *
     * @param  list<string>  $path
     */
    public static function called(array $path, string $name, string $size = ''): string
    {
        return implode(' ', [...preg_match('/^\S*\d\S*$/u', $name) ? $path : [], $name]).($size === '' ? '' : " · {$size}");
    }

    /** One of its boxes is empty. @param  array{prices: list<array{cost: ?string}>}  $good */
    public static function needsPrice(array $good): bool
    {
        return in_array(null, array_column($good['prices'], 'cost'), true);
    }

    /** The money of a cost that is typed for the first time: that of the other goods there, else of the last order. */
    public static function currency(int $supplier): string
    {
        $own = Supplier::withTrashed()->whereKey($supplier)->value('default_currency');

        return ProductSize::query()->priced()->whereRelation('product', 'supplier_id', $supplier)->latest('updated_at')->latest('id')->value('currency')
            ?? CrystalPrice::query()->where('supplier_id', $supplier)->latest('id')->value('currency')
            ?? CatalogueItemPrice::query()->where('supplier_id', $supplier)->latest('id')->value('currency')
            ?? DealLine::query()->where('supplier_id', $supplier)->where('unit_cost', '>', 0)->latest('id')->value('cost_currency')
            // dollars stand on every supplier nobody chose a money for
            ?? (in_array($own, [null, '', 'USD'], true) ? 'CNY' : $own);
    }

    /** @return array<int, string> the groups a new good can go in: id => its whole name */
    public static function groups(int $supplier): array
    {
        $all = Product::query()->where('supplier_id', $supplier)->get(['id', 'parent_id', 'name'])->keyBy('id');

        return $all->only($all->pluck('parent_id')->filter()->all())
            ->map(fn (Product $group) => implode(', ', self::path($all, $group->id)))->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }

    private static function withSizes(callable $in): Collection
    {
        $all = $in(Product::query())->with(['unit', 'sizes' => fn ($sizes) => $sizes->active()->ordered()])->get()->keyBy('id');
        $groups = $all->pluck('parent_id')->filter()->flip();

        return $all->filter(fn (Product $good) => $good->is_active && ($good->sizes->isNotEmpty() || ! $groups->has($good->id)))
            ->map(fn (Product $good) => [
                'supplier' => $good->supplier_id,
                'group' => 'shelf-'.($all->has($good->parent_id) ? $good->parent_id : 0),
                'path' => $path = self::path($all, $good->parent_id),
                'in' => implode(', ', $path),
                'key' => "good-{$good->id}",
                'name' => $good->name,
                'says' => implode(', ', array_filter([$good->name_ku, $good->name_zh, self::per($good->unit)])),
                'photo' => $good->photo_path,
                'prices' => $good->sizes->map(fn (ProductSize $size) => self::price("size-{$size->id}", $size->label, $size->cost_price, $size->currency))->values()->all()
                    ?: [self::price("good-{$good->id}")],
            ]);
    }

    private static function crystals(callable $in): Collection
    {
        $sizes = CrystalSize::query()->active()->ordered()->get();

        return $in(CrystalProduct::query())->active()->with('prices')->get()->toBase()->map(fn (CrystalProduct $crystal) => [
            'supplier' => $crystal->supplier_id,
            'group' => "finish-{$crystal->finish}",
            'path' => [$finish = self::FINISHES[$crystal->finish] ?? ucfirst($crystal->finish)],
            'in' => $finish,
            'key' => "crystal-{$crystal->id}",
            'name' => trim("{$crystal->crystal_code} {$crystal->crystal_name}"),
            'says' => '',
            'photo' => null,
            'prices' => $sizes->map(fn (CrystalSize $size) => self::price("crystal-{$crystal->id}-{$size->id}", $size->label,
                ($price = $crystal->prices->firstWhere('crystal_size_id', $size->id))?->price, $price?->currency))->all(),
        ]);
    }

    private static function byQuantity(callable $in): Collection
    {
        return $in(CatalogueItem::query())->active()->with(['section', 'unit', 'prices'])->get()->toBase()->map(fn (CatalogueItem $item) => [
            'supplier' => $item->supplier_id,
            'group' => "section-{$item->price_list_section_id}",
            'path' => [$section = $item->section->name ?? 'Other goods'],
            'in' => $section,
            'key' => "item-{$item->id}",
            'name' => trim("{$item->code} {$item->name}"),
            'says' => implode(', ', array_filter([$item->name_zh, self::per($item->unit)])),
            'photo' => null,
            'prices' => $item->prices->sortBy(fn (CatalogueItemPrice $price) => (float) $price->min_quantity)->values()
                ->map(fn (CatalogueItemPrice $price) => self::price("item-{$item->id}-".(float) $price->min_quantity,
                    $item->prices->count() === 1 && (float) $price->min_quantity <= 1 ? '' : 'from '.Typed::shown($price->min_quantity), $price->price, $price->currency))->all()
                ?: [self::price("item-{$item->id}-1")],
        ]);
    }

    /** Pieces are what one expects. */
    private static function per(?Unit $unit): ?string
    {
        return $unit === null || $unit->code === 'PCS' ? null : "per {$unit->short()}";
    }

    /** @return array{key: string, label: string, cost: ?string, currency: ?string} */
    private static function price(string $key, string $label = '', ?string $cost = null, ?string $currency = null): array
    {
        return ['key' => $key, 'label' => $label, 'cost' => $cost, 'currency' => $cost === null ? null : $currency];
    }

    /**
     * The names from the top down to this group; none when the group is gone.
     *
     * @param  Collection<int, Product>  $all
     * @return list<string>
     */
    public static function path(Collection $all, ?int $group): array
    {
        $names = [];
        // twenty deep is no real list, it is a circle
        for ($at = $all->get($group); $at !== null && count($names) < 20; $at = $all->get($at->parent_id)) {
            array_unshift($names, $at->name);
        }

        return $names;
    }
}
