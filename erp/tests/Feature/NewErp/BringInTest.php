<?php

namespace Tests\Feature\NewErp;

use App\Models\PriceListImport;
use App\Models\Product;
use App\Models\ProductSize;
use App\Models\Supplier;
use App\Services\Import\Workbook;
use App\Services\Suppliers\PriceList;
use App\Services\Suppliers\PriceListWriter;
use App\Services\Suppliers\SheetGoods;
use App\Support\ItemPhoto;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\Feature\NewErp\Concerns\MakesSheets;
use Tests\TestCase;

/** The goods of a file go into the price list, and can be taken back. */
class BringInTest extends TestCase
{
    use MakesPriceLists, MakesSheets, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceDataSeeder::class);
        Storage::fake(config('filament.default_filesystem_disk', config('filesystems.default')));
        $this->supplier = Supplier::named('Supplier A');
    }

    private function goods(array $rows): array
    {
        $guess = SheetGoods::guess(['rows' => $rows, 'money' => []]);

        return SheetGoods::read($rows, ['currency' => $guess['currency'] ?? 'CNY'] + $guess);
    }

    private function bring(array $goods): ?PriceListImport
    {
        return PriceListWriter::bring($this->supplier->id, $goods, ['original_filename' => 'lamps.xlsx']);
    }

    /** @return list<string> "Lamps: Table lamp 30 cm CNY3" */
    private function there(): array
    {
        return PriceList::goods($this->supplier->id)->flatMap(fn (array $good) => array_map(fn (array $price) => ltrim("{$good['in']}: {$good['name']} {$price['label']} ", ': ')
            .($price['cost'] === null ? '-' : $price['currency'].(float) $price['cost']), $good['prices']))->map(fn (string $line) => preg_replace('/ +/', ' ', $line))->all();
    }

    #[Test]
    public function new_goods_come_in_with_their_groups_sizes_and_costs(): void
    {
        $import = $this->bring($this->goods([
            ['Item No.', 'Name', '品名', 'Size', 'Unit', 'Price'],
            ['Lamps'],
            ['T1', 'Table lamp', '台灯', '30 cm', 'set', '3.5'],
            ['', '', '', '40 cm', '', '4'],
            ['T2', 'Paper lamp', '纸灯', '', 'pcs', '$2'],
            ['Mirrors'],
            ['M1', 'Mirror', '镜子', '', '', '?'],
        ]));

        $this->assertSame(['Lamps: T1 Table lamp 30 cm CNY3.5', 'Lamps: T1 Table lamp 40 cm CNY4', 'Lamps: T2 Paper lamp USD2', 'Mirrors: M1 Mirror -'], $this->there());
        $good = Product::query()->with('unit')->firstWhere('name', 'T1 Table lamp');
        $this->assertSame(['台灯', 'SET'], [$good->name_zh, $good->unit->code]);
        $this->assertSame([3, 0, 0, 0, 'committed', 'lamps.xlsx'], [$import->rows_new, $import->rows_updated, $import->rows_unchanged, $import->rows_error, $import->status, $import->original_filename]);
    }

    #[Test]
    public function known_goods_get_their_costs_and_sizes_and_what_is_not_clear_stays_out(): void
    {
        $this->good('Lamp', $this->good('Indoor'), ['10 mm' => 3, '12 mm' => 4]);
        $this->good('Mirror', sizes: ['' => null]);
        $this->good('Vase', sizes: ['' => 9]);

        $import = $this->bring($this->goods([['Name', 'Size', 'Price'], ['lamp', '10mm', '3.2'], ['', '16 mm', '5'], ['Mirror', 'S', '7'], ['', 'L', '8'], ['Vase', '', '1.2-1.5']]));

        $this->assertSame(['Mirror S CNY7', 'Mirror L CNY8', 'Vase CNY9', 'Indoor: Lamp 10 mm CNY3.2', 'Indoor: Lamp 12 mm CNY4', 'Indoor: Lamp 16 mm CNY5'], $this->there());
        $this->assertSame([0, 2, 0, 1], [$import->rows_new, $import->rows_updated, $import->rows_unchanged, $import->rows_error]);
    }

    #[Test]
    public function the_same_file_twice_comes_in_once(): void
    {
        $goods = $this->goods([['Name', 'Size', 'Price'], ['Lamps'], ['水晶灯', '10 mm', '3'], ['', '12 mm', ''], ['镜子', '', '-']]);
        $this->bring($goods);
        $there = $this->there();

        $this->assertNull($this->bring($goods));
        $this->assertSame($there, $this->there());
        $this->assertCount(3, $there);
    }

    #[Test]
    public function a_group_that_is_there_is_not_made_again(): void
    {
        $this->good('A1', $flat = $this->good('Flat', $this->good('Crystals')), ['' => 3]);

        $this->bring($this->goods([['Name', 'Price'], ['FLAT'], ['A2', '4'], ['Beads'], ['B1', '5'], ['Flat'], ['A3', '6']]));

        $this->assertSame(['Beads: B1 CNY5', 'Crystals, Flat: A1 CNY3', 'Crystals, Flat: A2 CNY4', 'Crystals, Flat: A3 CNY6'], $this->there());
        $this->assertSame(3, $flat->children()->count());
    }

    #[Test]
    public function a_good_can_have_the_name_of_a_group(): void
    {
        $this->good('A1', $this->good('Lamp'), ['' => 3]);

        $this->bring($this->goods([['Name', 'Price'], ['Lamp', '-']]));

        $this->assertSame(['Lamp -', 'Lamp: A1 CNY3'], $this->there());

        $this->good('Vase');
        $this->bring($this->goods([['Name', 'Price'], ['Vase'], ['B1', '5']]));
        $this->assertSame(['Lamp -', 'Vase -', 'Lamp: A1 CNY3', 'Vase: B1 CNY5'], $this->there());
    }

    #[Test]
    public function taken_back_everything_is_as_before(): void
    {
        $this->good('Lamp', sizes: ['10 mm' => 3]);
        $this->good('Mirror');
        $this->good('Chair', sizes: ['' => 90]);
        $this->crystal()->prices()->create(['supplier_id' => $this->supplier->id, 'crystal_size_id' => 1, 'price' => 3, 'currency' => 'CNY']);
        $there = $this->there();

        $import = $this->bring($this->goods([['Name', 'Size', 'Price'], ['Lamp', '10 mm', '4'], ['Lamp', '12 mm', '5'], ['Mirror', '', '7'], ['Chair', '', '$12'],
            ['P56 Crystal AB', '10 mm', '3.5'], ['P56 Crystal AB', '20 mm', '6'], ['News'], ['Vase', '', '8']]));
        $this->assertNotSame($there, $this->there());
        PriceListWriter::takeBack($import);

        $this->assertSame($there, $this->there());
        $this->assertSame('reverted', $import->fresh()->status);
        $this->assertFalse(Product::query()->where('name', 'News')->exists(), 'its group went too');
        $this->expectExceptionObject(new InvalidArgumentException('This was taken back already'));
        PriceListWriter::takeBack($import);
    }

    #[Test]
    public function taking_back_leaves_alone_what_was_changed_by_hand_since(): void
    {
        $this->good('Lamp', sizes: ['' => 3]);
        $this->good('Mirror', sizes: ['S' => 5]);
        $import = $this->bring($this->goods([['Name', 'Size', 'Price'], ['Lamp', '', '4'], ['Mirror', 'S', '6'], ['Mirror', 'L', '9'], ['Vase', '', '8'], ['Chair', '', '9']]));

        ProductSize::query()->whereRelation('product', 'name', 'Lamp')->update(['cost_price' => 4.5]);
        ProductSize::query()->where('label', 'L')->update(['cost_price' => 10]);
        Product::query()->firstWhere('name', 'Vase')->delete();
        PriceListWriter::takeBack($import);

        $this->assertSame(['Lamp CNY4.5', 'Mirror S CNY5', 'Mirror L CNY10'], $this->there());
    }

    #[Test]
    public function photos_go_to_goods_without_one_and_are_taken_back_too(): void
    {
        [$red, $blue] = [$this->png(), $this->png(0, 0, 200)];
        $book = new Workbook($this->xlsx(['A' => ['rows' => [['a'], ['b'], ['c'], ['d']], 'photos' => [['row' => 1, 'png' => $red], ['row' => 2, 'png' => $blue], ['row' => 3, 'png' => 'no picture']]]]));
        $photos = array_values($book->photos('A'));
        $this->good('Lamp', sizes: ['' => 3]);
        $this->good('Mirror', sizes: ['' => 3], more: ['photo_path' => 'deal-photos/own.jpg']);
        $goods = $this->goods([['Name', 'Price'], ['Lamp', '3'], ['Mirror', '3'], ['Vase', '3']]);
        foreach ($goods as $at => $good) {
            $goods[$at]['photo'] = $photos[$at];
        }

        $import = $this->bring($goods);
        $this->assertSame(0, PriceListWriter::photos($import, $book));

        $photo = fn (string $name) => Product::query()->where('name', $name)->value('photo_path');
        $this->assertTrue(ItemPhoto::disk()->exists($photo('Lamp')));
        $this->assertSame('deal-photos/own.jpg', $photo('Mirror'));
        $this->assertNull($photo('Vase'), 'a picture that is none');
        PriceListWriter::takeBack($import->fresh());
        $this->assertNull($photo('Lamp'));
    }

    #[Test]
    public function two_thousand_goods_with_chinese_names_take_seconds(): void
    {
        $rows = [['Name', 'Price'], ...array_map(fn (int $n) => ['水晶灯'.strtr((string) $n, ['0' => '零', '1' => '一', '2' => '二', '3' => '三', '4' => '四', '5' => '五', '6' => '六', '7' => '七', '8' => '八', '9' => '九']), '3'], range(1, 2000))];
        $start = microtime(true);

        $this->bring($this->goods($rows));

        $this->assertCount(2000, $this->there());
        $this->assertLessThan(15, microtime(true) - $start);
    }
}
