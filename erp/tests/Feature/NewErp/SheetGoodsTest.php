<?php

namespace Tests\Feature\NewErp;

use App\Models\Supplier;
use App\Services\Suppliers\SheetGoods;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesPriceLists;
use Tests\TestCase;

/** What the rows of a supplier's sheet say, and how that differs from the list that is there. */
class SheetGoodsTest extends TestCase
{
    use MakesPriceLists, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceDataSeeder::class);
        $this->supplier = Supplier::named('Supplier A');
    }

    /** @param  array<int, string>  $money  column => the money its cells are shown in */
    private function guess(array $rows, array $money = [], array $last = []): array
    {
        return SheetGoods::guess(['rows' => $rows, 'money' => $money], $last);
    }

    /** As the page does it: guessed, with what was changed by hand. */
    private function read(array $rows, array $changed = []): array
    {
        return SheetGoods::read($rows, $changed + array_filter($this->guess($rows), fn ($guessed) => $guessed !== null) + ['currency' => 'CNY']);
    }

    /** "Lamps: Table lamp [30 cm ¥3, 40 cm]" for each good. @return list<string> */
    private function short(array $goods): array
    {
        return array_map(function (array $good): string {
            $sizes = array_map(fn (array $size) => trim($size['label'].' '.($size['cost'] === null ? '' : ($size['currency'] === 'USD' ? '$' : '¥').$size['cost'])), $good['sizes']);

            return ($good['path'] ? implode(' / ', $good['path']).': ' : '').$good['name'].($sizes ? ' ['.implode(', ', $sizes).']' : '');
        }, $goods);
    }

    /** "cost: Table lamp ¥3 (¥2.5)" @return list<string> */
    private function compared(array $rows, array $changed = []): array
    {
        return array_map(function (array $good): string {
            $sizes = array_map(fn (array $size) => trim("{$size['label']} {$size['cost']}".($size['was'] === null ? '' : " ({$size['was']})")), array_filter($good['sizes'], fn (array $size) => $size['changes']));

            return "{$good['state']}: {$good['name']}".($sizes ? ' '.implode(', ', $sizes) : '').($good['why'] ? " | {$good['why']}" : '');
        }, SheetGoods::compare($this->supplier->id, $this->read($rows, $changed)));
    }

    // ------------------------------------------------------------------------------------------------ which column is what

    #[Test]
    public function an_english_list_with_a_letterhead(): void
    {
        $guess = $this->guess([
            ['Guangzhou Lamps Co., Ltd'],
            ['Price list 2026', '', 'Tel: +86 138 0000 0000'],
            [],
            ['No.', 'Photo', 'Item No.', 'Description', 'Size', 'Unit Price (USD)', 'MOQ', 'CTN size', 'Remark'],
            ['1', '', 'T-205', 'Table lamp, brass', '30 cm', '12.5', '100', '40x40x50'],
            ['2', '', 'T-206', 'Table lamp, black', '30 cm', '11', '100', '40x40x50', 'new'],
        ]);

        $this->assertSame(3, $guess['head']);
        $this->assertSame([2 => 'number', 3 => 'name', 4 => 'size', 5 => 'cost'], array_filter($guess['columns']));
        $this->assertSame('USD', $guess['currency']);
    }

    #[Test]
    public function a_chinese_list(): void
    {
        $guess = $this->guess([
            ['序号', '图片', '型号', '品名', '规格', '单位', '数量', '单价（元）', '金额', '备注'],
            ['1', '', 'P56', '水晶灯', '10mm', '个', '100', '3.5', '350'],
            ['2', '', 'P57', '水晶灯', '12mm', '个', '100', '4', '400'],
        ]);

        $this->assertSame([0, 'CNY'], [$guess['head'], $guess['currency']]);
        $this->assertSame([2 => 'number', 3 => 'name', 4 => 'size', 5 => 'unit', 7 => 'cost'], array_filter($guess['columns']));
    }

    #[Test]
    public function titles_in_two_languages_and_names_of_their_own(): void
    {
        $guess = $this->guess([
            ['Series 系列', 'Model 型号', 'Product Name 产品名称', 'Description', '中文名称', 'Kurdish name', 'Unit 单位', 'FOB Price 单价'],
            ['Modern', 'A1', 'Ceiling light', 'A long text about it', '吸顶灯', 'گڵۆپی بنمیچ', 'pcs', '80'],
        ], [7 => 'USD']);

        $this->assertSame(['group', 'number', 'name', '', 'name_zh', 'name_ku', 'unit', 'cost'], $guess['columns']);
        $this->assertSame('USD', $guess['currency'], 'the sign the numbers are shown with');
    }

    #[Test]
    public function sizes_as_titles_under_one_title_for_all_of_them(): void
    {
        $guessed = ['number', 'name', 'cost', 'cost', 'cost'];
        // merged cells are filled already
        $merged = $this->guess([['Item No.', 'Name', 'Price (RMB)'], ['Item No.', 'Name', '10mm', '12mm', '16mm'], ['P1', 'Clear', '3', '4', '5']]);
        $this->assertSame([1, $guessed, 'CNY'], [$merged['head'], $merged['columns'], $merged['currency']]);

        // not merged: the titles of the first columns stand one line higher
        $loose = $this->guess([['Item No.', 'Name', 'Price (RMB)'], ['', '', '10mm', '12mm', '16mm'], ['P1', 'Clear', '3', '4', '5']]);
        $this->assertSame([1, $guessed, 'CNY'], [$loose['head'], $loose['columns'], $loose['currency']]);
    }

    #[Test]
    public function of_prices_by_quantity_the_first_counts_and_of_two_moneys_the_yuan(): void
    {
        $this->assertSame(['name', 'cost', '', ''], $this->guess([['Name', 'Price (1-99 pcs)', 'Price (100-499 pcs)', 'Price (500+ pcs)'], ['Lamp', '5', '4', '3']])['columns']);
        $this->assertSame(['name', 'cost', '', ''], $this->guess([['Name', '1-99 pcs', '100-499 pcs', '≥500 pcs'], ['Lamp', '5', '4', '3']])['columns']);
        $this->assertSame(['name', '', 'cost'], $this->guess([['Name', 'FOB USD', 'EXW RMB'], ['Lamp', '5', '35']])['columns']);
        $this->assertSame(['name', 'cost', '', ''], $this->guess([['Name', 'Unit price', 'Total price', 'Retail price'], ['Lamp', '5', '500', '9']])['columns']);
    }

    #[Test]
    public function without_titles_the_cells_say_it(): void
    {
        $guess = $this->guess([['T-205', 'Table lamp, brass', '¥35'], ['T-206', 'Table lamp, black', '¥32.5'], ['F-10', 'Floor lamp', '¥120']]);

        $this->assertNull($guess['head']);
        $this->assertSame(['number', 'name', 'cost'], $guess['columns']);
        $this->assertSame('CNY', $guess['currency']);

        $this->assertSame(['name', '', ''], $this->guess([['Table lamp', '30', '45'], ['Floor lamp', '40', '90']])['columns'], 'two that could be the cost: not guessed');
    }

    #[Test]
    public function the_money_stands_in_many_places(): void
    {
        $rows = fn (string $top, string $title, string $cost) => [[$top], ['Name', $title], ['Lamp', $cost]];

        $this->assertSame('USD', $this->guess($rows('', 'Price/USD', '5'), [1 => 'CNY'])['currency'], 'the title goes before the sign of the cells');
        $this->assertSame('USD', $this->guess($rows('', 'Price', '$5'))['currency']);
        $this->assertSame('CNY', $this->guess($rows('All prices in RMB, without tax', 'Price', '5'))['currency']);
        $this->assertNull($this->guess($rows('Lamps', 'Price', '5'))['currency'], 'then it is the money of the last costs of this supplier');
    }

    #[Test]
    public function the_next_file_with_the_same_titles_is_read_like_the_last_one(): void
    {
        $last = ['name' => 'group', 'colour' => 'size', 'art' => 'name', 'price a' => '', 'price b' => 'cost'];

        $guess = $this->guess([['News'], ['Price A', 'Price B', 'Art', 'Colour', 'Name', 'Kurdish name'], ['5', '6', 'Lamp', 'Gold', 'Indoor', 'گڵۆپ']], [], $last);

        $this->assertSame(1, $guess['head']);
        $this->assertSame(['', 'cost', 'name', 'size', 'group', 'name_ku'], $guess['columns'], 'a column that is new is guessed');
    }

    #[Test]
    public function titles_in_two_rows_one_language_each(): void
    {
        $rows = [['Item No.', 'Picture', 'Description', 'Unit price (USD)', 'MOQ'], ['货号', '图片', '描述', '单价', ''], ['A1', '', 'Table lamp', '5', '100']];

        $guess = $this->guess($rows);
        $this->assertSame([1, 'USD'], [$guess['head'], $guess['currency']]);
        $this->assertSame([0 => 'number', 2 => 'name', 3 => 'cost'], array_filter($guess['columns']));
        $this->assertSame(['A1 Table lamp [$5]'], $this->short($this->read($rows)));
    }

    #[Test]
    public function what_the_unit_of_a_title_is_may_stand_below_it(): void
    {
        $this->assertSame(['Lamp [30 ¥5]'], $this->short($this->read([['Name', 'Size', 'Price'], ['', '(cm)', '(RMB)'], ['Lamp', '30', '5']])));
    }

    #[Test]
    public function a_list_always_has_names_whatever_stands_over_them(): void
    {
        $this->assertSame(['name', 'cost', 'cost', 'cost'], $this->guess([['Size', 'SS6', 'SS10', 'SS16'], ['Crystal', '0.5', '0.6', '0.8'], ['Crystal AB', '0.7', '0.8', '1']])['columns']);
        $this->assertSame(['', 'name', 'cost'], $this->guess([['No.', 'Colour', 'Price'], ['1', 'Gold', '5'], ['2', 'Silver', '4']])['columns']);
    }

    #[Test]
    public function of_an_english_and_a_chinese_name_the_english_one_is_the_name(): void
    {
        $this->assertSame(['name', 'name_zh', 'cost'], $this->guess([['Name', '品名', 'Price'], ['Table lamp', '台灯', '5'], ['Floor lamp', 'LED落地灯', '9']])['columns']);
        $this->assertSame(['name_zh', 'name', 'cost'], $this->guess([['品名', '英文名称', '单价'], ['台灯', 'Table lamp', '5'], ['落地灯', 'Floor lamp', '9']])['columns']);
    }

    #[Test]
    public function a_long_description_is_no_size(): void
    {
        $long = 'Steel frame with a cotton shade, 220 V, 40 W, a switch in the cable';

        $this->assertSame(['name', '', 'cost'], $this->guess([['Name', '规格', 'Price'], ['Lamp', $long, '5'], ['Mirror', $long, '9']])['columns']);
    }

    // ------------------------------------------------------------------------------------------------ what the rows say

    #[Test]
    public function item_number_and_name_are_the_name_together(): void
    {
        $this->assertSame(['P56 Crystal AB [¥3]', 'P57 [¥4]', 'Clear glass [¥5]', 'P58 Opal [¥6]'], $this->short($this->read([
            ['Item No.', 'Name', 'Price'],
            ['P56', 'Crystal AB', '3'],
            ['P57', '', '4'],
            ['', 'Clear glass', '5'],
            ['P58', 'P58 Opal', '6'],
        ])));
    }

    #[Test]
    public function more_than_one_cost_column_are_sizes(): void
    {
        $this->assertSame(['P1 [10mm ¥3, 12mm ¥4, 16mm ¥5]', 'P2 [10mm ¥3.5]', 'P3'], $this->short($this->read([
            ['Item No.', '10mm', 'Price 12mm (RMB)', '16mm'],
            ['P1', '3', '4', '5'],
            ['P2', '3.5', '-', ''],
            ['P3', '', '', '', 'ask for it'],
        ])), 'a size without a cost is not sold');
    }

    #[Test]
    public function rows_of_one_name_are_its_sizes(): void
    {
        $this->assertSame(['Table lamp [30 cm ¥3, 40 cm ¥4, 50 cm]', 'Floor lamp [150 cm ¥9]'], $this->short($this->read([
            ['Name', 'Size', 'Price'],
            ['Table lamp', '30 cm', '3'],
            ['', '40 cm', '4'],
            ['Floor lamp', '150 cm', '9'],
            ['table  LAMP', '50 cm', ''],
        ])), 'also when the name stands there only once, or again further down');
    }

    #[Test]
    public function a_size_column_and_several_costs_make_sizes_of_both(): void
    {
        $this->assertSame(['Vase [10 cm Gold ¥3, 10 cm Silver ¥2, 20 cm Gold ¥5, 20 cm Silver ¥4]'], $this->short($this->read(
            [['Name', 'Size', 'Gold', 'Silver'], ['Vase', '10 cm', '3', '2'], ['', '20 cm', '5', '4']],
            ['columns' => ['name', 'size', 'cost', 'cost']],
        )));
    }

    #[Test]
    public function a_row_with_nothing_but_a_name_is_the_group_of_what_is_below(): void
    {
        $rows = [
            ['Item No.', 'Name', 'Price'],
            ['Crystals'],
            ['P1', 'Clear', '3'],
            ['P2', 'Opal', '4'],
            ['', 'Pearls'],
            ['B1', 'White', '5'],
            ['Prices without tax. Thank you!'],
        ];

        $this->assertSame(['Crystals: P1 Clear [¥3]', 'Crystals: P2 Opal [¥4]', 'Pearls: B1 White [¥5]'], $this->short($this->read($rows)));
        $this->assertSame(['Crystals', 'P1 Clear [¥3]', 'P2 Opal [¥4]', 'Pearls', 'B1 White [¥5]', 'Prices without tax. Thank you!'], $this->short($this->read($rows, ['alone' => 'good'])));
        $this->assertSame(['P1 Clear [¥3]', 'P2 Opal [¥4]', 'B1 White [¥5]'], $this->short($this->read($rows, ['alone' => ''])));
    }

    #[Test]
    public function headings_that_are_counted_and_the_sum_below_the_goods(): void
    {
        $this->assertSame(['水晶灯: A1 [¥3]', '水晶灯: A2 [¥4]', 'Mirrors: B1 [¥5]', 'Mirrors: B2'], $this->short($this->read([
            ['序号', '型号', '数量', '单价', '金额'],
            ['一', '水晶灯'],
            ['1', 'A1', '10', '3', '30'],
            ['2', 'A2', '10', '4', '40'],
            ['合计', '', '20', '', '70'],
            ['B.', 'Mirrors'],
            ['1', 'B1', '10', '5', '50'],
            ['2', 'B2', '10'],
            ['Grand total', '', '40', '120', '120'],
        ])));
    }

    #[Test]
    public function an_item_number_alone_is_an_item_and_a_size_alone_a_heading(): void
    {
        $this->assertSame(['A1 [¥3]', 'A2', 'A3 [¥5]', '20 mm: A1 [¥6]', 'SS16: A1 [¥7]'], $this->short($this->read([
            ['Model', 'Photo', 'Price'], ['A1', '', '3'], ['A2'], ['A3', '', '5'], ['20 mm'], ['A1', '', '6'], ['SS16'], ['A1', '', '7'],
        ])));
    }

    #[Test]
    public function with_a_size_here_and_without_one_there_is_not_guessed(): void
    {
        [$good] = $this->read([['Name', 'Size', 'Price'], ['Lamp', '', '3'], ['Lamp', '40 cm', '4']]);

        $this->assertSame('In one row it has a size, in another one it has none', $good['why']);
    }

    #[Test]
    public function a_list_of_names_is_goods_not_groups(): void
    {
        $this->assertSame(['Table lamp', 'Floor lamp', 'Mirror'], $this->short($this->read([['Name'], ['Table lamp'], ['Floor lamp'], ['Mirror']], ['head' => 0, 'columns' => ['name']])));
        $this->assertSame('good', $this->guess([['Item No.', 'Name', 'Price'], ['Lamp'], ['Mirror'], ['Vase'], ['B1', 'White', '5']])['alone']);
    }

    #[Test]
    public function a_group_column_and_the_groups_inside_it(): void
    {
        $rows = [['Category', 'Type', 'Name', 'Price'], ['Lamps', 'Table', 'Brass', '3'], ['Lamps', '', 'Paper', '2'], ['', '', 'Vase', '5']];

        $this->assertSame(['Lamps / Table: Brass [¥3]', 'Lamps: Paper [¥2]', 'New: Vase [¥5]'], $this->short($this->read($rows, ['columns' => ['group', 'group', 'name', 'cost'], 'group' => 'New'])));
    }

    /** @return array<string, array{0: string, 1: ?string, 2?: string}> */
    public static function costs(): array
    {
        return [
            'a number' => ['3.5', '¥3.5'],
            'with its unit' => ['3.5元/pc', '¥3.5'],
            'by the metre' => ['¥ 12/m2', '¥12'],
            'thousands' => ['1,300.00', '¥1300'],
            'a comma as the point' => ['3,5', '¥3.5'],
            'Arabic digits' => ['٣٫٥', '¥3.5'],
            'glued to the money' => ['RMB3.5', '¥3.5'],
            'another money than the others' => ['$12.5', '$12.5'],
            'US$' => ['US$ 12.5/set', '$12.5'],
            'many digits after the point' => ['3.333333', '¥3.3333'],
            'nothing' => ['', null],
            'a line' => ['-', null],
            'zero' => ['0.00', null],
            'words' => ['面议', null],
            'a range' => ['1.2-1.5', null, 'Its cost is not clear: 1.2-1.5'],
            'per ten' => ['¥3.50/10pcs', null, 'Its cost is not clear: ¥3.50/10pcs'],
            'a code' => ['P56', null, 'Its cost is not clear: P56'],
            'a date' => ['2026-12-27', null, 'Its cost is not clear: 2026-12-27'],
        ];
    }

    #[Test]
    #[DataProvider('costs')]
    public function one_number_is_the_cost_and_two_are_not_guessed(string $cell, ?string $cost, ?string $why = null): void
    {
        [$good] = $this->read([['Name', 'Size', 'Price', 'Note'], ['Lamp', '30 cm', $cell, 'x']]);

        $this->assertSame([$cost === null ? 'Lamp [30 cm]' : "Lamp [30 cm {$cost}]"], $this->short([$good]));
        $this->assertSame($why, $good['why']);
    }

    #[Test]
    public function the_same_good_twice_is_once_and_with_another_cost_not_guessed(): void
    {
        $goods = $this->read([['Name', 'Price'], ['Lamp', '3'], ['Mirror', '5'], ['Lamp', '3'], ['mirror', '6'], ['Mirror', '7']]);

        $this->assertSame(['Lamp [¥3]', 'Mirror [¥5]'], $this->short($goods));
        $this->assertSame([null, 'Twice in the file, with ¥5 and ¥6'], array_column($goods, 'why'));
        $this->assertSame([[2, 4], [3, 5, 6]], array_column($goods, 'rows'), 'as Excel counts them');
    }

    #[Test]
    public function titles_that_come_again_on_the_next_page_are_no_goods(): void
    {
        $this->assertSame(['Lamp [¥3]', 'Mirror [¥5]'], $this->short($this->read([['Name', 'Price', ''], ['Lamp', '3'], [], ['Name', 'Price'], ['Mirror', '5']])));
    }

    #[Test]
    public function a_cost_without_a_name_is_shown_and_not_brought_in(): void
    {
        [$first] = $this->read([['Name', 'Price'], ['', '3'], ['Lamp', '4']]);

        $this->assertSame(['Row 2', 'It has no name'], [$first['name'], $first['why']]);
    }

    #[Test]
    public function what_it_is_sold_by(): void
    {
        $units = fn (array $rows) => array_column($this->read($rows), 'unit');

        $this->assertSame(['PCS', 'SET', 'M', 'KG', 'ROLL', 'CTN', 'M2', null], $units([['Name', 'Unit', 'Price'],
            ['A', 'pcs', '1'], ['B', '套', '1'], ['C', 'Meter', '1'], ['D', 'KG', '1'], ['E', '卷', '1'], ['F', 'Carton', '1'], ['G', '㎡', '1'], ['H', 'dozen', '1']]));
        $this->assertSame(['M'], $units([['Name', 'Price (RMB/m)'], ['Velvet', '25']]), 'or it stands in the title of the cost');
        $this->assertSame(['M2', 'PCS'], $units([['Name', 'Price'], ['Carpet', '¥ 12/m2'], ['Cushion', '3.5元/个']]), 'or beside it');
    }

    // ------------------------------------------------------------------------------------------------ beside the list that is there

    #[Test]
    public function new_ones_other_costs_and_the_same(): void
    {
        $this->good('Table lamp', sizes: ['' => 35]);
        $this->good('Floor  Lamp', sizes: ['' => 120]);
        $this->good('Mirror');
        $this->good('Vase', sizes: ['' => 9]);

        $this->assertSame([
            'cost: table LAMP 36.5 (35.0000)',
            'same: Floor lamp',
            'cost: Mirror 80',
            'same: Vase',
            'new: Chair 200',
        ], $this->compared([['Name', 'Price'], ['table LAMP', '36.5'], ['Floor lamp', '120'], ['Mirror', '80'], ['Vase', '-'], ['Chair', '200']]), 'an empty cell never takes a cost away');
    }

    #[Test]
    public function the_same_number_in_another_money_is_another_cost(): void
    {
        $this->good('Lamp', sizes: ['' => 35]);

        $this->assertSame(['cost: Lamp 35 (35.0000)'], $this->compared([['Name', 'Price USD'], ['Lamp', '35']], ['currency' => 'USD']));
    }

    #[Test]
    public function a_good_is_found_by_its_item_number_too(): void
    {
        $this->good('P56', sizes: ['' => 3]);
        $this->good('P57 Opal', sizes: ['' => 4]);
        $this->good('T 205 lamp', sizes: ['' => 9]);
        $this->good('B1 white', sizes: ['' => 5]);
        $this->good('B1 black', sizes: ['' => 5]);

        $this->assertSame([
            'cost: P56 Crystal AB 3.2 (3.0000)',
            'same: P57 Opal, light',
            'cost: T 205 Lamp, brass 10 (9.0000)',
            'look: B1 Pearl | Two goods in your list begin with B1',
            'new: P5 Clear 2',
        ], $this->compared([['Item No.', 'Name', 'Price'], ['P56', 'Crystal AB', '3.2'], ['P57', 'Opal, light', '4'], ['T 205', 'Lamp, brass', '10'], ['B1', 'Pearl', '6'], ['P5', 'Clear', '2']]));
    }

    #[Test]
    public function two_rows_that_fit_one_good_are_not_guessed(): void
    {
        $this->good('P56', sizes: ['' => 3]);
        $this->good('P57', sizes: ['' => 3]);
        $this->good('Vase');
        $this->good('Vase');

        $this->assertSame([
            'look: P56 Gold | Two rows of the file fit P56 in your list',
            'look: P56 Silver | Two rows of the file fit P56 in your list',
            'cost: P57 4 (3.0000)',
            'look: P57 Gold | Two rows of the file fit P57 in your list',
            'look: Vase | Two goods in your list have this name',
        ], $this->compared([['Item No.', 'Name', 'Price'], ['P56', 'Gold', '4'], ['P56', 'Silver', '5'], ['P57', '', '4'], ['P57', 'Gold', '5'], ['', 'Vase', '5']]), 'the one with the whole name is it');
    }

    #[Test]
    public function with_a_group_in_the_file_only_that_group_is_looked_in(): void
    {
        $crystals = $this->good('Crystals');
        $flat = $this->good('Flat', $crystals);
        $this->good('P1', $flat, ['' => 3]);
        $pearls = $this->good('Pearls');
        $this->good('P1', $pearls, ['' => 9]);

        $rows = fn (string $group) => [['Group', 'Name', 'Price'], [$group, 'P1', '4']];
        $this->assertSame(['cost: P1 4 (3.0000)'], $this->compared($rows('FLAT')), 'found by its last name');
        $this->assertSame(['cost: P1 4 (9.0000)'], $this->compared($rows('Pearls')));
        $this->assertSame(['new: P1 4'], $this->compared($rows('Beads')));
        $this->assertSame(['look: P1 | Two goods in your list have this name'], $this->compared([['Name', 'Price'], ['P1', '4']]));
    }

    #[Test]
    public function a_group_name_that_is_there_twice_is_not_guessed(): void
    {
        foreach (['Indoor', 'Outdoor'] as $place) {
            $this->good('A1', $this->good('Lamps', $this->good($place)), ['' => 3]);
        }
        $rows = fn (string ...$path) => [[...array_fill(0, count($path), 'Category'), 'Name', 'Price'], [...$path, 'A1', '4']];

        $this->assertSame(['look: A1 | Two groups in your list are called Lamps'], $this->compared($rows('Lamps')));
        $this->assertSame(['cost: A1 4 (3.0000)'], $this->compared($rows('outdoor', 'lamps'), ['columns' => ['group', 'group', 'name', 'cost']]));
    }

    #[Test]
    public function a_good_that_stands_in_no_group_of_the_list_is_found_too(): void
    {
        $this->good('Table lamp', sizes: ['' => 3]);
        $this->good('Mirror', $this->good('Bathroom'), ['' => 9]);

        $this->assertSame(['cost: Table lamp 4 (3.0000)', 'new: Mirror 8'], $this->compared([['Name', 'Price'], ['Lamps'], ['Table lamp', '4'], ['Mirrors'], ['Mirror', '8']]));
    }

    #[Test]
    public function sizes_beside_sizes(): void
    {
        $this->good('P1', sizes: ['10 mm' => 3, '12 mm' => 4]);
        $this->good('Lamp', sizes: ['' => 35]);
        $this->good('Mirror', sizes: ['80 cm' => 60]);
        $this->good('Vase', sizes: ['' => 9]);
        $this->good('Chair');
        $this->good('Table', sizes: ['80 cm' => 200, '120 cm' => 300]);

        $this->assertSame([
            'cost: P1 12MM 4.5 (4.0000), 16 mm 5',
            'cost: Lamp 30 cm 36 (35.0000)',
            'cost: Mirror 65 (60.0000)',
            'look: Vase | One cost in your list, sizes in the file',
            'cost: Chair S 90, L 95',
            'look: Table | Sizes in your list, one cost in the file',
        ], $this->compared([['Name', 'Size', 'Price'],
            ['P1', '10mm', '3'], ['P1', '12MM', '4.5'], ['P1', '16 mm', '5'],
            ['Lamp', '30 cm', '36'],
            ['Mirror', '', '65'],
            ['Vase', '10 cm', '9'], ['Vase', '20 cm', '12'],
            ['Chair', 'S', '90'], ['Chair', 'L', '95'],
            ['Table', '', '250']]), 'one size only says how big it is');
    }

    #[Test]
    public function the_older_kinds_of_lists_get_their_costs_too(): void
    {
        $this->crystal()->prices()->create(['supplier_id' => $this->supplier->id, 'crystal_size_id' => 1, 'price' => 3, 'currency' => 'CNY']);
        $this->byQuantity('F1', 'Velvet', [1 => 5]);

        $this->assertSame([
            'cost: P56 Crystal AB 10 mm 3.5 (3.0000), 20 mm 6',
            'cost: F1 Velvet 6 (5.0000)',
        ], $this->compared([['Item No.', 'Name', 'Size', 'Price'], ['P56', 'Crystal AB', '10 mm', '3.5'], ['', '', '20 mm', '6'], ['F1', 'Velvet', '', '6']]));
        $this->assertSame(['look: P56 | It is in an older list, where no size can be added'], $this->compared([['Name', 'Size', 'Price'], ['P56', '10 mm', '3'], ['P56', '30 mm', '9']]));
    }
}
