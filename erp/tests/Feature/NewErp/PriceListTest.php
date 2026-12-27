<?php

namespace Tests\Feature\NewErp;

use App\Models\CrystalPrice;
use App\Models\CrystalPriceHistory;
use App\Models\CrystalSize;
use App\Models\PriceListSection;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\Suppliers\PriceList;
use App\Services\Suppliers\PriceListWriter;
use App\Support\Kurdistan;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\TestCase;

/** The goods of a supplier with what they cost, in whichever of the three kinds of list they are kept. */
class PriceListTest extends TestCase
{
    use MakesOrders, MakesPriceLists, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        $this->supplier = $this->supplier();
    }

    /** @return list<array{0: string, 1: string, 2: array<string, ?float>}> group, good, size => cost */
    private function goods(): array
    {
        return PriceList::goods($this->supplier->id)->map(fn (array $good) => [$good['in'], $good['name'],
            collect($good['prices'])->mapWithKeys(fn (array $price) => [$price['label'] => $price['cost'] === null ? null : (float) $price['cost']])->all()])->values()->all();
    }

    private function assertRefused(Closure $does, string $words): void
    {
        try {
            $does();
        } catch (InvalidArgumentException $refused) {
            $this->assertSame($words, $refused->getMessage());

            return;
        }
        $this->fail("Not refused: {$words}");
    }

    // ---------------------------------------------------------- what is there

    #[Test]
    public function goods_stand_in_their_groups_in_the_order_people_count(): void
    {
        $flat = $this->good('Flat Crystal', $this->good('Crystal'));
        $this->good('P10', $flat, ['10 mm' => 0.9, '12 mm' => 1.1]);
        $this->good('P2', $flat, ['12 mm' => 1.2, '10 mm' => null]);
        $this->good('Table lamp', null, ['' => 36]);
        $this->good('Not priced yet');

        $this->assertSame([
            ['', 'Not priced yet', ['' => null]],
            ['', 'Table lamp', ['' => 36.0]],
            ['Crystal, Flat Crystal', 'P2', ['12 mm' => 1.2, '10 mm' => null]],
            ['Crystal, Flat Crystal', 'P10', ['10 mm' => 0.9, '12 mm' => 1.1]],
        ], $this->goods());
        $this->assertCount(4, PriceList::goods());
        $this->assertCount(0, PriceList::goods($this->supplier('Supplier B')->id));
    }

    #[Test]
    public function what_is_switched_off_or_deleted_is_gone_but_a_good_outlives_its_group(): void
    {
        $group = $this->good('Lamps');
        $this->good('Table lamp', $group, ['' => 36]);
        $this->good('Old lamp', $group, ['' => 30], ['is_active' => false]);
        $this->good('Bad lamp', $group, ['' => 20])->delete();
        $this->assertSame([['Lamps', 'Table lamp', ['' => 36.0]]], $this->goods());

        $group->delete();
        $this->assertSame([['', 'Table lamp', ['' => 36.0]]], $this->goods());
    }

    #[Test]
    public function the_two_older_kinds_of_list_look_the_same(): void
    {
        $crystal = $this->crystal();
        CrystalPrice::create(['supplier_id' => $this->supplier->id, 'crystal_product_id' => $crystal->id, 'crystal_size_id' => CrystalSize::where('size_mm', 20)->value('id'), 'price' => 1.5, 'currency' => 'CNY']);
        $this->crystal('P7', 'Emerald', 'plain');
        $this->crystal('P8', 'Gone', 'plain')->update(['is_active' => false]);
        $this->byQuantity('TX-1', 'Velvet', [1 => 4.9, 500 => 4.45]);
        $this->byQuantity('TX-2', 'Tulle', []);

        $this->assertSame([
            ['AB colours', 'P56 Crystal AB', ['10 mm' => null, '20 mm' => 1.5]],
            ['Plain colours', 'P7 Emerald', ['10 mm' => null, '20 mm' => null]],
            ['Textile', 'TX-1 Velvet', ['from 1' => 4.9, 'from 500' => 4.45]],
            ['Textile', 'TX-2 Tulle', ['' => null]],
        ], $this->goods());
    }

    // --------------------------------------------------------- what it costs

    #[Test]
    public function a_cost_goes_to_the_box_it_was_typed_in(): void
    {
        $size = $this->good('P13', null, ['10 mm' => null, '12 mm' => 1.1])->sizes()->ordered()->first();
        $lamp = $this->good('Table lamp');
        $crystal = $this->crystal();
        $mm = CrystalSize::where('size_mm', 10)->value('id');
        $velvet = $this->byQuantity('TX-1', 'Velvet', [1 => 4.9, 500 => 4.45]);
        $type = fn (string $key, ?string $cost) => PriceListWriter::price($this->supplier->id, $key, $cost);

        $type("size-{$size->id}", '0.95');
        $type("good-{$lamp->id}", '36');
        $type("crystal-{$crystal->id}-{$mm}", '0.8');
        $type("item-{$velvet->id}-500", '4.4');
        $this->assertSame([
            ['', 'P13', ['10 mm' => 0.95, '12 mm' => 1.1]], ['', 'Table lamp', ['' => 36.0]],
            ['AB colours', 'P56 Crystal AB', ['10 mm' => 0.8, '20 mm' => null]], ['Textile', 'TX-1 Velvet', ['from 1' => 4.9, 'from 500' => 4.4]],
        ], $this->goods());
        $this->assertSame([Kurdistan::today()->toDateString(), 'CNY'], [$size->fresh()->effective_date->toDateString(), $size->fresh()->currency]);
        $this->assertSame('USD', $velvet->prices()->where('min_quantity', 500)->value('currency'), 'it was in dollars');

        // the crystals keep what they cost before
        $type("crystal-{$crystal->id}-{$mm}", '0.9');
        $this->assertSame([0.8, 0.9], [(float) CrystalPriceHistory::sole()->previous_price, (float) CrystalPriceHistory::sole()->price]);

        // free is a price, an empty box is none
        $type("size-{$size->id}", '0');
        $type("crystal-{$crystal->id}-{$mm}", null);
        $type("item-{$velvet->id}-500", null);
        $this->assertSame([['10 mm' => 0.0, '12 mm' => 1.1], ['10 mm' => null, '20 mm' => null], ['' => 4.9]], array_column([0 => $this->goods()[0], 1 => $this->goods()[2], 2 => $this->goods()[3]], 2));
    }

    #[Test]
    public function what_is_not_in_the_list_of_this_supplier_is_refused(): void
    {
        $size = $this->good('P13', null, ['10 mm' => 1])->sizes()->sole();
        $crystal = $this->crystal();
        $other = $this->supplier('Supplier B')->id;

        foreach (["size-{$size->id}", "good-{$size->product_id}", "crystal-{$crystal->id}-1", 'item-1-1', 'size-999', 'nonsense', "crystal-{$crystal->id}"] as $key) {
            $this->assertRefused(fn () => PriceListWriter::price($other, $key, '5'), 'This is no longer in the list');
        }
        $this->assertSame(1.0, (float) $size->fresh()->cost_price);
    }

    #[Test]
    public function a_first_cost_is_in_the_currency_of_the_others_of_this_supplier(): void
    {
        $money = fn (Supplier $of) => PriceList::currency($of->id);
        $this->assertSame(['CNY', 'CNY', 'IQD'], [$money($this->supplier), $money($this->supplier('B', ['default_currency' => 'USD'])), $money($this->supplier('C', ['default_currency' => 'IQD']))],
            'dollars stand on every supplier nobody chose a currency for');

        $this->item($this->order(), ['supplier_id' => $this->supplier->id, 'unit_cost' => 5, 'cost_currency' => 'USD']);
        $this->assertSame('USD', $money($this->supplier));

        $this->good('P13', null, ['10 mm' => 1]);
        $this->assertSame('CNY', $money($this->supplier));
    }

    #[Test]
    public function one_cost_can_go_to_a_whole_group_and_back(): void
    {
        $flat = $this->good('Flat Crystal');
        $this->good('P1', $flat, ['10 mm' => 0.9, '12 mm' => 1]);
        $this->good('P2', $flat, ['10 mm' => null, '12 mm' => 1]);
        $this->good('P3', null, ['10 mm' => 7]);

        $was = PriceListWriter::priceAll($this->supplier->id, "shelf-{$flat->id}", '10 mm', '1.2');
        $now = [['', 'P3', ['10 mm' => 7.0]], ['Flat Crystal', 'P1', ['10 mm' => 1.2, '12 mm' => 1.0]], ['Flat Crystal', 'P2', ['10 mm' => 1.2, '12 mm' => 1.0]]];
        $this->assertSame($now, $this->goods());

        foreach ($was as $key => $before) {
            PriceListWriter::price($this->supplier->id, $key, ...$before);
        }
        $this->assertSame([0.9, null], array_map(fn (array $good) => $good[2]['10 mm'], array_slice($this->goods(), 1)));
        $this->assertRefused(fn () => PriceListWriter::priceAll($this->supplier->id, "shelf-{$flat->id}", '99 mm', '1'), 'This is no longer in the list');
    }

    // ------------------------------------------------- new, changed, deleted

    /** @param  array<string, mixed>  $typed */
    private function save(array $typed, ?Product $good = null): Product
    {
        return PriceListWriter::save($this->supplier->id, $typed + ($good === null ? [] : ['name' => $good->name, 'group' => $good->parent_id]), $good);
    }

    #[Test]
    public function a_name_is_enough_and_sizes_are_typed_with_commas(): void
    {
        $lamp = $this->save(['name' => '  Table   lamp ']);
        $this->assertSame([['', 'Table lamp', ['' => null]]], $this->goods());
        $this->assertSame([$this->supplier->id, true], [$lamp->default_supplier_id, $lamp->is_active]);

        $this->save(['name' => 'P13', 'sizes' => '10 mm, 12 mm،16 mm, ', 'cost' => '0.9', 'currency' => 'USD', 'group' => 'new:Flat Crystal',
            'unit' => Unit::where('code', 'pcs')->value('id') ?? Unit::value('id'), 'name_ku' => 'کریستاڵ', 'battery' => true]);
        $this->save(['name' => 'P14', 'sizes' => '10 mm', 'group' => 'new:flat crystal']);

        $this->assertSame([['Flat Crystal', 'P13', ['10 mm' => 0.9, '12 mm' => 0.9, '16 mm' => 0.9]], ['Flat Crystal', 'P14', ['10 mm' => null]]], array_slice($this->goods(), 1));
        $p13 = Product::where('name', 'P13')->sole();
        $this->assertSame(['کریستاڵ', true, ['USD']], [$p13->name_ku, $p13->contains_battery, $p13->sizes->pluck('currency')->unique()->all()]);
        $this->assertSame(1, Product::whereRaw("lower(name) = 'flat crystal'")->count(), 'the group is made once');
    }

    #[Test]
    public function a_good_can_go_into_a_new_group_of_its_own_name(): void
    {
        $curtain = $this->good('Curtain', null, ['' => 5]);
        $this->save(['group' => 'new:Curtain'], $curtain);

        $this->assertNotSame($curtain->id, $curtain->fresh()->parent_id, 'never in itself');
        $this->assertSame([['Curtain', 'Curtain', ['' => 5.0]]], $this->goods());
    }

    #[Test]
    public function a_new_good_stands_in_the_same_old_list_as_its_neighbours(): void
    {
        $section = PriceListSection::firstOrCreate(['code' => 'crystals'], ['name' => 'Crystals']);
        $flat = $this->good('Flat Crystal', null, [], ['price_list_section_id' => $section->id]);

        $this->assertSame([$section->id, $section->id, null], [
            $this->save(['name' => 'P13', 'group' => $flat->id])->price_list_section_id, $this->save(['name' => 'P14'])->price_list_section_id,
            PriceListWriter::save($this->supplier('Supplier B')->id, ['name' => 'Chair'])->price_list_section_id,
        ], 'the old ERP shows a list only by its section');
    }

    #[Test]
    public function what_cannot_be_right_is_refused_in_words(): void
    {
        $flat = $this->good('Flat Crystal');
        $p13 = $this->good('P13', $flat, ['10 mm' => 1]);

        $this->assertRefused(fn () => $this->save(['name' => ' ']), 'Type a name');
        $this->assertRefused(fn () => $this->save(['name' => 'p13', 'group' => $flat->id]), 'There is a “P13” in this group already');
        $this->assertRefused(fn () => $this->save(['name' => 'P15', 'sizes' => '10 mm, 12 mm, 10 MM']), '“10 MM” is there twice');
        $this->assertRefused(fn () => $this->save(['group' => $p13->id], $p13), 'Choose another group');
        $this->assertRefused(fn () => $this->save(['name' => 'P15', 'group' => $this->good('Else', null, [], ['supplier_id' => $this->supplier('Supplier B')->id])->id]), 'Choose another group');
        $this->save(['name' => 'P13']); // the same name in another group is another good
        $this->assertCount(2, $this->goods());
    }

    #[Test]
    public function a_size_that_is_spelled_better_keeps_its_cost_and_another_one_starts_without(): void
    {
        $good = $this->good('P13', null, ['10mm' => 0.9, '12mm' => 1.1, '16mm' => 1.3]);
        $ids = $good->sizes()->ordered()->pluck('id')->all();

        $this->save(['sizes' => '10 mm, 12 MM, 16mm, 20 mm'], $good);
        $this->assertSame(['10 mm' => 0.9, '12 MM' => 1.1, '16mm' => 1.3, '20 mm' => null], $this->goods()[0][2]);
        $this->assertSame($ids, $good->sizes()->ordered()->pluck('id')->take(3)->all());

        $this->save(['sizes' => '16mm, 10 mm'], $good);
        $this->assertSame(['16mm' => 1.3, '10 mm' => 0.9], $this->goods()[0][2], 'what is no longer there is gone, and the order is as typed');

        $this->save(['sizes' => '16mm, 14 mm'], $good);
        $this->assertSame(['16mm' => 1.3, '14 mm' => null], $this->goods()[0][2], 'never the cost of another size');

        $this->save(['sizes' => ''], $good);
        $this->assertSame(['' => null], $this->goods()[0][2]);
        $this->save(['sizes' => 'Small, Large', 'cost' => '5', 'currency' => 'USD'], $good);
        $this->assertSame(['Small' => 5.0, 'Large' => 5.0], $this->goods()[0][2]);
    }

    #[Test]
    public function undo_puts_back_the_money_too(): void
    {
        $this->good('Priced later', null, ['' => 7]);
        $size = $this->good('P13', null, ['10 mm' => 5])->sizes()->sole();
        $size->update(['currency' => 'USD']);
        $velvet = $this->byQuantity('TX-1', 'Velvet', [1 => 4.9]);

        foreach (["size-{$size->id}", "item-{$velvet->id}-1"] as $key) {
            $was = PriceListWriter::price($this->supplier->id, $key, null);
            PriceListWriter::price($this->supplier->id, $key, ...$was);
        }
        $this->assertSame([['5.0000', 'USD'], ['4.9000', 'USD']], [[$size->fresh()->cost_price, $size->fresh()->currency], [$velvet->prices()->sole()->price, $velvet->prices()->sole()->currency]]);
    }

    #[Test]
    public function a_change_touches_the_cost_only_when_one_is_typed(): void
    {
        $good = $this->good('P13', null, ['10 mm' => 0.9, '12 mm' => 1.1]);

        $this->save(['name' => 'P13 clear', 'sizes' => '10 mm, 12 mm', 'currency' => 'USD'], $good);
        $this->assertSame([['', 'P13 clear', ['10 mm' => 0.9, '12 mm' => 1.1]]], $this->goods());
        $this->assertSame(['USD'], $good->sizes()->pluck('currency')->unique()->all());

        $this->save(['sizes' => '10 mm, 12 mm', 'cost' => '2'], $good->fresh());
        $this->assertSame(['10 mm' => 2.0, '12 mm' => 2.0], $this->goods()[0][2]);
        $this->save(['sizes' => '10 mm, 12 mm', 'cost' => null], $good->fresh());
        $this->assertSame(['10 mm' => null, '12 mm' => null], $this->goods()[0][2]);
    }

    #[Test]
    public function what_is_deleted_comes_back_with_undo(): void
    {
        $flat = $this->good('Flat Crystal', $this->good('Crystal'));
        $p1 = $this->good('P1', $flat, ['10 mm' => 0.9]);
        $this->good('P2', $flat, ['10 mm' => 0.9]);
        $this->crystal();
        $this->byQuantity('TX-1', 'Velvet', [1 => 4.9]);
        $all = $this->goods();

        $gone = PriceListWriter::remove($this->supplier->id, ["good-{$p1->id}"]);
        $this->assertSame(['P2', 'P56 Crystal AB', 'TX-1 Velvet'], array_column($this->goods(), 1));
        PriceListWriter::back($this->supplier->id, $gone);
        $this->assertSame($all, $this->goods());

        foreach (["shelf-{$flat->id}", 'finish-ab', 'section-'.PriceListSection::where('code', 'textile')->value('id')] as $at => $group) {
            $gone = PriceListWriter::removeGroup($this->supplier->id, $group);
            $this->assertCount([2, 3, 3][$at], $this->goods());
            PriceListWriter::back($this->supplier->id, $gone);
            $this->assertSame($all, $this->goods());
        }

        PriceListWriter::removeGroup($this->supplier->id, "shelf-{$flat->id}");
        $this->assertTrue($flat->fresh()->trashed(), 'an empty group is no good to anybody');
        $this->assertRefused(fn () => PriceListWriter::remove($this->supplier('Supplier B')->id, ["good-{$p1->id}"]), 'This is no longer in the list');
    }

    #[Test]
    public function a_group_with_groups_in_it_loses_only_its_own_goods(): void
    {
        $crystal = $this->good('Crystal');
        $this->good('Glue', $crystal, ['' => 5]);
        $this->good('P1', $this->good('Flat Crystal', $crystal), ['10 mm' => 0.9]);

        PriceListWriter::removeGroup($this->supplier->id, "shelf-{$crystal->id}");
        $this->assertSame([['Crystal, Flat Crystal', 'P1', ['10 mm' => 0.9]]], $this->goods());
    }

    #[Test]
    public function a_group_gets_another_name(): void
    {
        $flat = $this->good('Flat Crystal');
        $this->good('Lamps');
        $this->good('P1', $flat, ['10 mm' => 0.9]);

        PriceListWriter::rename($this->supplier->id, "shelf-{$flat->id}", ' Flat  back ');
        $this->assertSame('Flat back', $this->goods()[1][0]);
        $this->assertRefused(fn () => PriceListWriter::rename($this->supplier->id, "shelf-{$flat->id}", 'lamps'), 'There is a “Lamps” already');
        $this->assertRefused(fn () => PriceListWriter::rename($this->supplier->id, "shelf-{$flat->id}", ''), 'Type a name');
        $this->assertRefused(fn () => PriceListWriter::rename($this->supplier->id, 'finish-ab', 'Shiny'), 'This is no longer in the list');
    }

    #[Test]
    public function a_list_is_copied_without_its_costs(): void
    {
        $flat = $this->good('Flat Crystal', $this->good('Crystal'));
        $this->good('P1', $flat, ['10 mm' => 0.9, '12 mm' => 1.1], ['photo_path' => 'deal-photos/a.jpg', 'name_ku' => 'کریستاڵ']);
        $this->good('Table lamp', null, ['' => 36], ['price_list_section_id' => PriceListSection::firstOrCreate(['code' => 'crystals'], ['name' => 'Crystals'])->id]);
        $this->good('Old lamp', null, ['' => 36], ['is_active' => false]);
        $from = $this->supplier->id;
        $this->supplier = $this->supplier('Supplier B');

        $new = PriceListWriter::copy($from, $this->supplier->id);
        $this->assertSame([['', 'Table lamp', ['' => null]], ['Crystal, Flat Crystal', 'P1', ['10 mm' => null, '12 mm' => null]]], $this->goods());
        $this->assertSame(['deal-photos/a.jpg', 'کریستاڵ'], [($p1 = Product::where('supplier_id', $this->supplier->id)->where('name', 'P1')->sole())->photo_path, $p1->name_ku]);
        $this->assertCount(2, PriceList::goods($from));

        PriceListWriter::remove($this->supplier->id, $new);
        $this->assertSame([], $this->goods());
        $this->assertSame(0, Product::where('supplier_id', $this->supplier->id)->count(), 'the groups too');
    }
}
