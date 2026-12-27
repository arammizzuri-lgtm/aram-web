<?php

namespace App\Services\Suppliers;

use App\Models\CatalogueItem;
use App\Models\CrystalPrice;
use App\Models\CrystalProduct;
use App\Models\CrystalSize;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Supplier;
use App\Support\Kurdistan;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Everything that changes a price list. Goods, groups and boxes are named by the keys PriceList gives them, always
 * together with the supplier, and what is not (or no longer) in that list is refused.
 */
final class PriceListWriter
{
    /**
     * What it costs, or no price at all.
     *
     * @return array{0: ?string, 1: ?string} the cost and the currency that stood there; the same call with these is Undo
     */
    public static function price(int $supplier, string $key, ?string $cost, ?string $currency = null): array
    {
        return self::alone($supplier, function () use ($supplier, $key, $cost, $currency): array {
            [$box, $costs] = self::box($supplier, $key);
            $was = [$box->{$costs}, $box->{$costs} === null ? null : $box->currency];

            if ($cost === null) {
                // a size stays without its price; in the two older kinds the row is the price
                $box instanceof ProductSize ? $box->exists && $box->update([$costs => null, 'effective_date' => null]) : $box->delete();
            } elseif ($was[0] === null || (float) $was[0] !== (float) $cost || $currency !== null) {
                $box->currency = $currency ?? $was[1] ?? PriceList::currency($supplier);
                $box instanceof CrystalPrice && $box->exists ? $box->updatePrice((float) $cost)
                    : $box->fill([$costs => $cost, 'effective_date' => Kurdistan::today()->toDateString()])->save();
            }

            return $was;
        });
    }

    /**
     * One cost for this size of every good in a group.
     *
     * @return array<string, array{0: ?string, 1: ?string}> what stood in each box
     */
    public static function priceAll(int $supplier, string $group, string $label, ?string $cost): array
    {
        return self::alone($supplier, function () use ($supplier, $group, $label, $cost): array {
            $keys = PriceList::goods($supplier)->where('group', $group)->pluck('prices')->flatten(1)->where('label', $label)->pluck('key');

            return $keys->isEmpty() ? self::gone() : $keys->mapWithKeys(fn (string $key) => [$key => self::price($supplier, $key, $cost)])->all();
        });
    }

    /**
     * A new good, or changes to one: only what is there is touched. An empty "cost" means no price,
     * "group" is an id or "new:" and a name, "sizes" have commas between them.
     *
     * @param  array{name: string, group?: int|string|null, sizes?: ?string, cost?: ?string, currency?: ?string, unit?: int|string|null, name_ku?: ?string, battery?: bool, photo?: ?string}  $typed
     */
    public static function save(int $supplier, array $typed, ?Product $good = null): Product
    {
        return self::alone($supplier, function () use ($supplier, $typed, $good): Product {
            $name = self::named($typed['name']);
            $sizes = array_key_exists('sizes', $typed) ? self::sizes((string) $typed['sizes']) : null;
            $group = $typed['group'] ?? null;
            $in = match (true) {
                blank($group) => null,
                str_starts_with($group, 'new:') => self::shelf($supplier, [self::named(Str::after($group, 'new:'))], $good),
                default => self::group($supplier, (int) $group, $good),
            };
            if ($same = self::at($supplier, $in, $name, $good)) {
                throw new InvalidArgumentException("There is a “{$same->name}” ".($in === null ? 'already' : 'in this group already'));
            }

            $good ??= new Product(['supplier_id' => $supplier, 'price_list_section_id' => self::section($supplier, $in), 'is_active' => true]);
            $boxes = ['unit' => 'unit_id', 'name_ku' => 'name_ku', 'battery' => 'contains_battery', 'photo' => 'photo_path'];
            $good->fill(['name' => $name, 'parent_id' => $in] + collect($boxes)->filter(fn (string $column, string $box) => array_key_exists($box, $typed))
                ->map(fn (string $column, string $box) => $typed[$box])->mapWithKeys(fn (mixed $value, string $box) => [$boxes[$box] => $value])->all())->save();
            $sizes === null || self::resize($good, $sizes);
            if (array_key_exists('cost', $typed) || isset($typed['currency'])) {
                self::priceSizes($good, $typed);
            }

            return $good;
        });
    }

    /**
     * @param  list<string>  $goods
     * @param  int  $stays  up to this id the groups are older than these goods, and stay without them
     * @return list<string> what went with them too: a group nothing is left in
     */
    public static function remove(int $supplier, array $goods, int $stays = 0): array
    {
        return self::alone($supplier, function () use ($supplier, $goods, $stays): array {
            $gone = [];
            foreach ($goods as $key) {
                $good = self::good($supplier, $key)->first() ?? self::gone();
                $good instanceof Product ? $good->delete() : $good->update(['is_active' => false]);
                $gone[] = $key;

                while ($good instanceof Product && ($good = Product::query()->where('supplier_id', $supplier)->find($good->parent_id)) && $good->id > $stays && ! $good->children()->exists() && ! $good->sizes()->exists()) {
                    $good->delete();
                    $gone[] = "good-{$good->id}";
                }
            }

            return $gone;
        });
    }

    /** @return list<string> */
    public static function removeGroup(int $supplier, string $group): array
    {
        $goods = PriceList::goods($supplier)->where('group', $group)->pluck('key')->all();

        return $goods === [] ? self::gone() : self::remove($supplier, $goods);
    }

    /** @param  list<string>  $gone  as remove() gave it */
    public static function back(int $supplier, array $gone): void
    {
        self::alone($supplier, function () use ($supplier, $gone): void {
            foreach ($gone as $key) {
                $good = self::good($supplier, $key, deleted: true)->first() ?? self::gone();
                $good instanceof Product ? $good->restore() : $good->update(['is_active' => true]);
            }
        });
    }

    public static function rename(int $supplier, string $group, string $name): void
    {
        self::alone($supplier, function () use ($supplier, $group, $name): void {
            $shelf = str_starts_with($group, 'shelf-') ? Product::query()->where('supplier_id', $supplier)->find(Str::after($group, 'shelf-')) : null;
            $shelf ?? self::gone();
            if ($same = self::at($supplier, $shelf->parent_id, $name = self::named($name), $shelf)) {
                throw new InvalidArgumentException("There is a “{$same->name}” already");
            }
            $shelf->update(['name' => $name]);
        });
    }

    /**
     * The same goods in the list of another supplier, who has not said a price yet. What is there already stays as it is.
     *
     * @return list<string> the new ones
     */
    public static function copy(int $from, int $to): array
    {
        return self::alone($to, function () use ($from, $to): array {
            $goods = PriceList::goods($from);
            $all = Product::query()->findMany($goods->pluck('key')->filter(fn (string $key) => str_starts_with($key, 'good-'))->map(fn (string $key) => Str::after($key, 'good-')))->keyBy(fn (Product $good) => "good-{$good->id}");
            $new = [];
            foreach ($goods as ['key' => $key, 'name' => $name, 'path' => $path, 'prices' => $prices]) {
                if (self::at($to, $in = self::shelf($to, $path), $name)) {
                    continue;
                }
                $copy = Product::create(['name' => $name, 'supplier_id' => $to, 'parent_id' => $in, 'price_list_section_id' => self::section($to, $in), 'is_active' => true]
                    + ($all->get($key)?->only(['name_ku', 'name_zh', 'name_ar', 'description', 'unit_id', 'weight_kg', 'volume_cbm', 'contains_battery', 'photo_path']) ?? []));
                // a price by quantity is no size
                self::resize($copy, str_starts_with($key, 'item-') ? [''] : array_column($prices, 'label'));
                $new[] = "good-{$copy->id}";
            }

            return $new;
        });
    }

    // ------------------------------------------------------------------------------------------------ inside

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T
     */
    private static function alone(int $supplier, Closure $does): mixed
    {
        return DB::transaction(function () use ($supplier, $does): mixed {
            // writing before reading: a second press, or the other device, waits until this one is done
            Supplier::query()->whereKey($supplier)->update(['updated_at' => now()]) || self::gone();

            return $does();
        });
    }

    private static function gone(): never
    {
        throw new InvalidArgumentException('This is no longer in the list');
    }

    /** @return array{0: Model, 1: string} the row a cost is kept in, perhaps a new one, and its column */
    private static function box(int $supplier, string $key): array
    {
        [$kind, $id, $size] = explode('-', $key, 3) + ['', '', ''];
        $of = $kind === 'size' ? null : self::good($supplier, "{$kind}-{$id}")->first();

        return match (true) {
            $kind === 'size' => [ProductSize::query()->active()->whereRelation('product', 'supplier_id', $supplier)->find($id) ?? self::gone(), 'cost_price'],
            // it got sizes meanwhile
            $of === null, $of instanceof Product && $of->sizes()->where('label', '!=', '')->exists() => self::gone(),
            $of instanceof Product => [$of->sizes()->firstOrNew(['label' => '']), 'cost_price'],
            $of instanceof CrystalProduct => [CrystalSize::query()->whereKey($size)->exists() ? $of->prices()->firstOrNew(['supplier_id' => $supplier, 'crystal_size_id' => $size]) : self::gone(), 'price'],
            default => [(float) $size > 0 ? $of->prices()->firstOrNew(['min_quantity' => (float) $size], ['supplier_id' => $supplier]) : self::gone(), 'price'],
        };
    }

    /** Where a good is looked for by its key. */
    private static function good(int $supplier, string $key, bool $deleted = false): Collection
    {
        [$kind, $id] = explode('-', $key, 2) + ['', ''];

        return match ($kind) {
            'good' => Product::query()->when($deleted, fn ($goods) => $goods->withTrashed())->where('supplier_id', $supplier)->whereKey($id)->get()->toBase(),
            'crystal' => CrystalProduct::query()->where('supplier_id', $supplier)->whereKey($id)->get()->toBase(),
            'item' => CatalogueItem::query()->where('supplier_id', $supplier)->whereKey($id)->get()->toBase(),
            default => collect(),
        };
    }

    private static function named(string $typed): string
    {
        return Str::squish($typed) ?: throw new InvalidArgumentException('Type a name');
    }

    /** The one with this name at this place, whatever the capitals. */
    private static function at(int $supplier, ?int $in, string $name, ?Product $except = null): ?Product
    {
        return Product::query()->where('supplier_id', $supplier)->where('parent_id', $in)->whereKeyNot($except?->id)->get()
            ->first(fn (Product $good) => mb_strtolower($good->name) === mb_strtolower($name));
    }

    /** @param  list<string>  $path  names from the top down; what is missing of them is made. The good that goes there is not the group, whatever its name */
    private static function shelf(int $supplier, array $path, ?Product $good = null): ?int
    {
        $in = null;
        foreach ($path as $name) {
            $in = (self::at($supplier, $in, $name, $good) ?? Product::create(['name' => $name, 'supplier_id' => $supplier, 'parent_id' => $in, 'price_list_section_id' => self::section($supplier, $in), 'is_active' => true]))->id;
        }

        return $in;
    }

    private static function group(int $supplier, int $group, ?Product $good): int
    {
        $all = Product::query()->where('supplier_id', $supplier)->get(['id', 'parent_id'])->keyBy('id');
        // a good can't stand in itself, nor in what stands in it
        for ($at = $all->get($group), $deep = 0; $at !== null && $deep < 20; $at = $all->get($at->parent_id), $deep++) {
            if ($at->id === $good?->id) {
                $all = collect();
            }
        }

        return $all->has($group) ? $group : throw new InvalidArgumentException('Choose another group');
    }

    /** The old ERP shows a good only in a section, so a new one stands where its neighbours are. */
    private static function section(int $supplier, ?int $in): ?int
    {
        $near = Product::query()->where('supplier_id', $supplier)->whereNotNull('price_list_section_id');

        return (clone $near)->whereKey($in)->value('price_list_section_id') ?? $near->latest('id')->value('price_list_section_id');
    }

    /** @return list<string> "10 mm, 12 mm" as a list; one without a name when there are no sizes */
    private static function sizes(string $typed): array
    {
        $sizes = array_values(array_filter(array_map(Str::squish(...), preg_split('/[,،;؛\n]/u', $typed)), fn (string $size) => $size !== ''));
        foreach ($sizes as $at => $size) {
            in_array(self::bare($size), array_map(self::bare(...), array_slice($sizes, 0, $at)), true) && throw new InvalidArgumentException("“{$size}” is there twice");
        }

        return $sizes ?: [''];
    }

    /** "10mm" and "10 MM" are the same size. */
    private static function bare(string $size): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $size));
    }

    /**
     * A size that is spelled a little differently keeps its cost. Another one starts without: a wrong cost is worse than none.
     *
     * @param  list<string>  $sizes
     */
    private static function resize(Product $good, array $sizes): void
    {
        $old = $good->sizes()->get();
        $rows = array_map(function (string $label) use (&$old): ?ProductSize {
            $row = $old->firstWhere('label', $label) ?? $old->first(fn (ProductSize $size) => self::bare($size->label) === self::bare($label));
            $old = $old->reject(fn (ProductSize $size) => $size->is($row));

            return $row;
        }, $sizes);
        $old->each->delete();

        foreach ($sizes as $at => $label) {
            // a good without sizes needs no row until it has a price
            $label === '' && $rows[$at] === null || ($rows[$at] ?? $good->sizes()->make())->fill(['label' => $label, 'display_order' => $at, 'is_active' => true])->save();
        }
    }

    /** @param  array{cost?: ?string, currency?: ?string}  $typed */
    private static function priceSizes(Product $good, array $typed): void
    {
        foreach ($good->sizes()->get()->whenEmpty(fn (Collection $sizes) => $sizes->push($good->sizes()->make(['label' => '']))) as $size) {
            $cost = array_key_exists('cost', $typed) ? $typed['cost'] : $size->cost_price;
            if ($cost === null && $size->cost_price === null) {
                continue;
            }
            $size->fill(['cost_price' => $cost, 'currency' => $typed['currency'] ?? ($size->cost_price === null ? PriceList::currency($good->supplier_id) : $size->currency)]
                + ((float) $size->cost_price === (float) $cost && $size->cost_price !== null && $cost !== null ? [] : ['effective_date' => $cost === null ? null : Kurdistan::today()->toDateString()]))->save();
        }
    }
}
