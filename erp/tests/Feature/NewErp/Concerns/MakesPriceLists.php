<?php

namespace Tests\Feature\NewErp\Concerns;

use App\Models\CatalogueItem;
use App\Models\CrystalProduct;
use App\Models\CrystalSize;
use App\Models\PriceListSection;
use App\Models\Product;
use App\Models\Supplier;

/** The three kinds of price list there are, all of one supplier. */
trait MakesPriceLists
{
    protected Supplier $supplier;

    /** @param  array<string, float|int|null>  $sizes  label => cost */
    protected function good(string $name, ?Product $in = null, array $sizes = [], array $more = []): Product
    {
        $good = Product::create($more + ['name' => $name, 'parent_id' => $in?->id, 'supplier_id' => $this->supplier->id, 'is_active' => true]);
        foreach (array_keys($sizes) as $at => $label) {
            $good->sizes()->create(['label' => $label, 'cost_price' => $sizes[$label], 'currency' => 'CNY', 'display_order' => $at]);
        }

        return $good;
    }

    protected function crystal(string $code = 'P56', string $name = 'Crystal AB', string $finish = 'ab'): CrystalProduct
    {
        foreach ([10, 20] as $at => $mm) {
            CrystalSize::firstOrCreate(['size_mm' => $mm], ['display_order' => $at, 'is_active' => true]);
        }

        return CrystalProduct::create(['supplier_id' => $this->supplier->id, 'crystal_code' => $code, 'crystal_name' => $name, 'finish' => $finish, 'is_active' => true]);
    }

    /** @param  array<int, float>  $prices  from how many => cost */
    protected function byQuantity(string $code, string $name, array $prices): CatalogueItem
    {
        $section = PriceListSection::firstOrCreate(['code' => 'textile'], ['name' => 'Textile']);
        $item = CatalogueItem::create(['price_list_section_id' => $section->id, 'supplier_id' => $this->supplier->id, 'code' => $code, 'name' => $name, 'is_active' => true]);
        foreach ($prices as $from => $price) {
            $item->prices()->create(['min_quantity' => $from, 'price' => $price, 'currency' => 'USD']);
        }

        return $item;
    }
}
