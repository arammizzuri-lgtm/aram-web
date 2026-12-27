<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Reports;
use App\Erp\Report;
use App\Models\Consignment;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\SupplierPayment;
use App\Services\Deals\OrderWriter;
use App\Services\Reporting\BusinessMetrics;
use App\Support\Money;
use DateTimeInterface;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** Money, Reports: the orders of a time from eight sides. Whatever the side, it adds up to the sum on top. */
class ReportsPageTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 09:00:00');
    }

    /** @param  array<string, string>  $address */
    private function page(array $address = []): Testable
    {
        return Livewire::withQueryParams($address)->test(Reports::class);
    }

    /** @return array<string, string> the rows of a table as they read, and under "all" its last line */
    private function rows(string $table, array $address = []): array
    {
        $page = $this->page($address + ['table' => $table]);
        $read = fn (array $row) => implode(' | ', $row['cells']);

        return collect($page->viewData('rows'))->mapWithKeys(fn (array $row) => [$row['name'] => $read($row)])->all() + ($page->viewData('rows') ? ['all' => $read($page->viewData('total'))] : []);
    }

    private function spent(string $kind, string $amount, string $day, array $more = []): Expense
    {
        return Expense::create($more + ['expense_category_id' => ExpenseCategory::query()->where('code', $kind)->value('id'), 'description' => $kind,
            'amount' => $amount, 'currency' => 'USD', 'exchange_rate' => 1, 'expense_date' => $day, 'status' => 'paid']);
    }

    /** One item that is bought: what it brings and what it costs, in dollars. */
    private function sold(string $day, string $client, int $price, int $cost, array $more = []): Deal
    {
        $deal = $this->order(['deal_date' => $day, 'customer_id' => $this->client($client)->id]);
        $this->item($deal, $more + ['unit_price' => $price, 'unit_cost' => $cost, 'cost_currency' => 'USD', 'supplier_id' => $this->supplier()->id, 'bought_at' => $day]);

        return $this->sync($deal);
    }

    #[Test]
    public function the_example_order_earns_534_from_every_side(): void
    {
        $deal = $this->exampleOrder();

        $this->page()->assertSeeTextInOrder(['Clients pay', '$1,500', 'It costs me', '$966', 'My profit', '$534', '36%', 'Left for me', '$534'])
            ->assertSeeTextInOrder(['Items', '$1,300', 'Delivery', '$200', 'Goods', '$800', 'Sending the money', '$16', 'Delivery', '$150']);

        $whole = '$1,500 | $966 | $534 | 36%';
        $this->assertSame(['October 2026' => "1 | {$whole} | $0 | $534", 'all' => "1 | {$whole} | $0 | $534"], $this->rows('months'));
        $this->assertSame(['Client A' => $whole, 'all' => $whole], $this->rows('orders'));
        $this->assertSame(['Client A' => "1 | {$whole}", 'all' => "1 | {$whole}"], $this->rows('clients'));
        $this->assertSame(['Supplier A' => '1 | $880 | $570 | $310 | 35%', 'Supplier B' => '1 | $620 | $396 | $224 | 36%', 'all' => "1 | {$whole}"], $this->rows('suppliers'));
        $this->assertSame(['Crystals' => '1 | $880 | $570 | $310 | 35%', 'Fabric' => '1 | $620 | $396 | $224 | 36%', 'all' => "1 | {$whole}"], $this->rows('items'));

        $order = $this->page(['table' => 'orders'])->viewData('rows')[0];
        $this->assertSame([$deal->number, '1 Oct', 'expected'], array_values($order['facts']));
        $this->assertStringEndsWith("/orders/{$deal->id}", $order['url']);
        $this->assertSame(['100 pcs', '100 m'], array_map(fn (array $row) => $row['facts']['Quantity'], $this->page(['table' => 'items'])->viewData('rows')));
    }

    #[Test]
    public function what_belongs_to_no_single_item_stands_in_a_row_of_its_own(): void
    {
        $deal = $this->exampleOrder(['commission_percent' => 10, 'client_discount_percent' => 5]);
        $this->spent('CUSTOMS', '50', '2026-10-20', ['deal_id' => $deal->id]);
        [$a, $b] = $deal->purchases()->orderBy('id')->get()->all();
        $a->costs()->create(['description' => 'Delivery inside China', 'amount' => 70.5, 'currency' => 'CNY', 'base_amount' => 10]);
        $deal->adjustments()->create(['side' => 'supplier', 'deal_purchase_id' => $a->id, 'amount' => 141, 'currency' => 'CNY', 'happened_on' => '2026-11-20']);
        $b->update(['discount_percent' => 5]);

        $lost = $this->sold('2026-11-02', 'Client B', 300, 100);
        SupplierPayment::create(['supplier_id' => $this->supplier()->id, 'deal_purchase_id' => $lost->purchases()->value('id'), 'number' => 'SP-9', 'amount' => 100, 'currency' => 'USD',
            'exchange_rate' => 1, 'base_amount' => 100, 'method' => 'alipay', 'paid_at' => '2026-11-02']);
        app(OrderWriter::class)->cancel($lost);

        // commission 130, less 5% of 1,300; the customs, and the 100 that never came back
        $this->assertSame([
            'Crystals' => '1 | $880 | $570 | $310 | 35%',
            'Fabric' => '1 | $620 | $396 | $224 | 36%',
            'Not of one item' => ' | $65 | $125 | −$60 | ',
            'all' => '2 | $1,565 | $1,091 | $474 | 30%',
        ], $this->rows('items'));

        // the truck in China, the discount and the money back are the supplier's
        $this->assertSame([
            'Supplier A' => '1 | $880 | $560 | $320 | 36%',
            'Supplier B' => '1 | $620 | $381 | $239 | 39%',
            'Not of one supplier' => ' | $65 | $150 | −$85 | ',
            'all' => '2 | $1,565 | $1,091 | $474 | 30%',
        ], $this->rows('suppliers'));

        $this->assertSame(['Client A' => '$1,565 | $991 | $574 | 37%', 'Client B' => '$0 | $100 | −$100 | ', 'all' => '$1,565 | $1,091 | $474 | 30%'], $this->rows('orders'));
        $this->assertContains('cancelled', $this->page(['table' => 'orders'])->viewData('rows')[1]['facts']);
    }

    #[Test]
    public function an_offer_nobody_answered_is_nowhere_and_a_month_with_only_rent_is_there(): void
    {
        $offer = $this->order();
        $this->item($offer, ['unit_cost' => 70.5, 'unit_price' => 100, 'supplier_id' => $this->supplier()->id]);
        $this->sync($offer);
        $this->spent('OFFICE', '100', '2026-11-05');
        $this->spent('OFFICE', '70', '2026-11-06', ['status' => 'draft']);

        foreach (['orders', 'clients', 'suppliers', 'items', 'deliveries', 'sending'] as $table) {
            $this->assertSame([], $this->rows($table), $table);
        }
        $this->assertSame(['November 2026' => '0 | $0 | $0 | $0 |  | $100 | −$100', 'all' => '0 | $0 | $0 | $0 |  | $100 | −$100'], $this->rows('months'));
        $this->page()->assertSeeTextInOrder(['My profit', '$0', 'General expenses', '$100', 'Left for me', '−$100']);
    }

    #[Test]
    public function deliveries_by_way_with_their_days(): void
    {
        $this->exampleOrder();
        Consignment::query()->where('mode', 'air_no_battery')->update(['shipped_at' => '2026-10-12', 'arrived_at' => '2026-10-22']);
        $second = $this->sold('2026-11-01', 'Client B', 100, 40);
        $air = Consignment::create(['tracking_number' => 'Air-2026-0013', 'mode' => 'air_no_battery', 'status' => 'delivered', 'shipped_at' => '2026-11-02', 'arrived_at' => '2026-11-07', 'is_real_cost' => true]);
        $own = Consignment::create(['tracking_number' => 'Cargo-2026-0001', 'mode' => 'sea', 'arranged_by' => 'client', 'status' => 'delivered', 'shipped_at' => '2026-11-03', 'arrived_at' => '2026-11-03']);
        $air->deals()->attach($second->id, ['freight_share' => 30, 'freight_share_base' => 30, 'share_is_manual' => true]);
        $own->deals()->attach($second->id);
        $second->charges()->create(['kind' => 'delivery', 'consignment_id' => $air->id, 'method' => 'typed', 'amount' => 25, 'amount_base' => 25]);
        $second->charges()->create(['kind' => 'handling', 'consignment_id' => $own->id, 'method' => 'typed', 'amount' => 15, 'amount_base' => 15]);
        $second->charges()->create(['kind' => 'delivery', 'label' => 'Delivery', 'method' => 'typed', 'amount' => 40, 'amount_base' => 40]);

        $this->assertSame([
            'By sea' => '1 |  | $120 | $90 | $30',
            'By air' => '2 | 8 | $105 | $90 | $15',
            "The client's own cargo" => '1 |  | $15 | $0 | $15',
            'Without a delivery' => ' |  | $40 | $0 | $40',
            'all' => '4 | 8 | $280 | $180 | $100',
        ], $this->rows('deliveries'));
    }

    #[Test]
    public function sending_money_by_way_and_what_it_costs_in_a_hundred(): void
    {
        $this->exampleOrder();
        $second = $this->sold('2026-11-01', 'Client B', 500, 200);
        $pay = fn (string $method, int $amount, ?string $real) => SupplierPayment::create(['supplier_id' => $this->supplier()->id, 'deal_purchase_id' => $second->purchases()->value('id'), 'number' => "SP-{$method}-{$amount}",
            'amount' => $amount, 'currency' => 'USD', 'exchange_rate' => 1, 'base_amount' => $amount, 'actual_cost_base' => $real, 'method' => $method, 'paid_at' => '2026-11-02']);
        $pay('alipay', 100, '101.50');
        $pay('alipay', 60, null);
        $pay('wechat', 40, null);

        $this->assertSame([
            'Exchange office' => '2 | $800 | $16 | 2%',
            'Alipay' => '2 | $160 | $1.50 | 1.5%',
            'WeChat Pay' => '1 | $40 |  | ',
            'all' => '5 | $1,000 | $17.50 | 1.9%',
        ], $this->rows('sending'));
        $this->page(['table' => 'sending'])->assertSeeText('1 without its real cost');
    }

    #[Test]
    public function expenses_by_kind_of_orders_and_of_the_business(): void
    {
        $deal = $this->exampleOrder();
        $this->spent('CUSTOMS', '50', '2026-12-10', ['deal_id' => $deal->id]);
        $this->spent('TRANSPORT', '20', '2026-12-10', ['deal_id' => $deal->id]);
        $this->spent('TRANSPORT', '10', '2026-12-11');
        $this->spent('OFFICE', '300', '2026-12-01');

        $this->assertSame([
            'Office & Rent' => ' | $300 | $300',
            'Customs' => '$50 |  | $50',
            'Delivery in Kurdistan' => '$20 | $10 | $30',
            'all' => '$70 | $310 | $380',
        ], $this->rows('expenses'));
    }

    #[Test]
    public function the_time_follows_the_days_in_kurdistan_and_is_kept_in_the_address(): void
    {
        $this->sold('2026-12-31', 'Last year', 100, 60);
        $this->sold('2027-01-01', 'New year', 200, 60);
        $this->travelTo('2026-12-31 22:30:00');   // half past one in the night there

        foreach ([
            [['period' => 'month'], ['New year']], [['period' => 'last-month'], ['Last year']], [[], ['New year']], [['period' => 'last-year'], ['Last year']],
            [['period' => 'all'], ['New year', 'Last year']],
            [['period' => 'days', 'from' => '2026-12-31', 'to' => '2026-12-31'], ['Last year']],
            [['period' => 'days', 'from' => '2027-01-01', 'to' => '2026-12-31'], ['New year', 'Last year']],
            [['period' => 'days', 'from' => 'nonsense', 'to' => ''], ['New year']],
            [['period' => 'nonsense', 'sort' => 'nonsense'], ['New year']],
        ] as [$address, $clients]) {
            $this->assertSame([...$clients, 'all'], array_keys($this->rows('orders', $address)), json_encode($address));
        }
        $this->get('/erp/new/reports?table=nonsense')->assertOk()->assertSeeText('January 2027');

        // choosing other dates starts from the ones on the screen
        $this->page()->set('period', 'last-month')->set('period', 'days')->assertSet('from', '2026-12-01')->assertSet('to', '2026-12-31')
            ->set('from', '2027-01-01')->set('to', '2027-01-31')->assertSeeText('$200');
    }

    #[Test]
    public function a_month_leads_to_its_orders_and_the_thinnest_can_stand_first(): void
    {
        $this->sold('2026-11-30', 'Thin', 1000, 960);
        $this->sold('2026-12-01', 'Good', 100, 50);
        $this->sold('2026-12-02', 'Given away', 0, 10);
        $months = $this->page()->viewData('rows');

        $this->assertSame(['December 2026', 'November 2026'], array_column($months, 'name'));
        parse_str(parse_url($months[1]['url'], PHP_URL_QUERY), $address);
        $this->assertSame(['Thin', 'all'], array_keys($this->rows('orders', $address)));

        $this->assertSame(['Good', 'Thin', 'Given away', 'all'], array_keys($this->rows('orders')));
        $this->assertSame(['Given away', 'Thin', 'Good', 'all'], array_keys($this->rows('orders', ['sort' => 'percent'])));
        $this->page()->assertDontSeeText('Lowest % first')->set('table', 'orders')->assertSeeText('Lowest % first');
    }

    #[Test]
    public function the_same_item_is_one_row_and_a_long_table_comes_in_parts(): void
    {
        $this->sold('2026-11-30', 'Client A', 30, 10, ['description' => 'Lamp ', 'quantity' => 2]);
        $this->sold('2026-12-01', 'Client B', 50, 10, ['description' => 'lamp', 'quantity' => 3, 'unit' => 'box']);
        $deal = $this->sold('2026-12-02', 'Client C', 1, 1, ['description' => '']);
        foreach (range(1, 60) as $i) {
            $this->item($deal, ['description' => "Thing {$i}", 'unit_price' => $i, 'cost_currency' => 'USD', 'bought_at' => '2026-12-02']);
        }
        $this->sync($deal);

        $page = $this->page(['table' => 'items']);
        $this->assertCount(50, $page->viewData('rows'));
        $this->assertSame(['lamp', '2 pcs, 3 box', '2 | $210 | $50 | $160 | 76%'], [
            ($lamp = $page->viewData('rows')[0])['name'], $lamp['facts']['Quantity'], implode(' | ', $lamp['cells']),
        ]);
        $page->assertSeeText('Show all 62')->call('showAll')->assertDontSeeText('Show all 62')->assertSeeText('Without a name');
        $this->assertCount(62, $page->viewData('rows'));
    }

    #[Test]
    public function a_time_without_anything_says_so(): void
    {
        foreach (array_keys(Report::TABLES) as $table) {
            $this->page(['period' => 'last-year', 'table' => $table])->assertOk()->assertSeeText(['$0', 'Nothing in this time']);
        }
    }

    #[Test]
    public function all_tables_go_into_one_excel_file_with_numbers_that_count(): void
    {
        $deal = $this->exampleOrder(['customer_id' => $this->client('=HYPERLINK("x")')->id]);
        $deal->lines()->where('description', 'Fabric')->update(['description' => 'پەردە']);
        $this->spent('OFFICE', '100.25', '2026-11-05');

        $sheets = [];
        $file = $this->page()->call('save')->assertFileDownloaded('reports-2026-01-01-to-2026-12-31.xlsx')->effects['download']['content'];
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'xls'), base64_decode($file));
        $reader = new Reader;
        $reader->open($path);
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = array_map(fn (mixed $cell) => $cell instanceof DateTimeInterface ? 'the day '.$cell->format('Y-m-d') : $cell, $row->toArray());
            }
        }
        $reader->close();
        $this->assertStringContainsString('formatCode="$#,##0.00"', file_get_contents("zip://{$path}#xl/styles.xml"));
        unlink($path);

        $this->assertSame(['Months', 'Orders', 'Clients', 'Suppliers', 'Items', 'Deliveries', 'Sending money', 'Expenses'], array_keys($sheets));
        $this->assertSame(['Month', 'Orders', 'Clients pay', 'It costs me', 'My profit', '%', 'General expenses', 'Left for me'], $sheets['Months'][0]);
        $this->assertSame(['November 2026', 0, 0, 0, 0, '', 100.25, -100.25], $sheets['Months'][1]);
        $this->assertSame(['October 2026', 1, 1500, 966, 534, 35.6, 0, 534], $sheets['Months'][2]);
        $this->assertSame(['Together', 1, 1500, 966, 534, 35.6, 100.25, 433.75], $sheets['Months'][3]);
        $this->assertSame([['Client', 'Order', 'Date', 'State', 'Clients pay', 'It costs me', 'My profit', '%'], ['=HYPERLINK("x")', $deal->number, 'the day 2026-10-01', 'expected', 1500, 966, 534, 35.6]], array_slice($sheets['Orders'], 0, 2));
        $this->assertSame(['پەردە', '100 m', 1, 620, 396, 224, 36.1], $sheets['Items'][2]);
    }

    /** One set of numbers: what the page says is what Home, the old reports and the order itself say. */
    #[Test]
    public function every_table_adds_up_to_the_sum_on_top(): void
    {
        $this->exampleOrder(['commission_percent' => 7.5, 'commission_hidden' => true, 'client_discount_percent' => 3.3]);
        foreach (range(1, 7) as $i) {
            $this->sold("2026-1{$this->monthOf($i)}-0{$i}", "Client {$i}", 33 * $i, 17 * $i + 1, ['quantity' => 3 + $i / 7, 'description' => "Thing {$i}"]);
        }
        $this->spent('OFFICE', '33.33', '2026-11-05');
        $metrics = app(BusinessMetrics::class);
        $year = [Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31')->endOfDay()];
        $report = Report::of(...$year);

        foreach (['months', 'orders', 'clients', 'suppliers', 'items'] as $table) {
            ['rows' => $rows, 'total' => $total] = $report->table($table);
            foreach (['pays' => $metrics->revenue(...$year), 'costs' => $metrics->cost(...$year), 'profit' => $metrics->profit(...$year)] as $column => $sum) {
                $this->assertSame($sum->amount, $total['cells'][$column]->amount, "{$table}, {$column}");
                $this->assertSame($sum->amount, Money::sum(...array_map(fn (array $row) => $row['cells'][$column], $rows))->amount, "the rows of {$table}, {$column}");
            }
        }
        $this->assertSame($metrics->operatingProfit(...$year)->amount, $report->table('months')['total']['cells']['left']->amount);
    }

    private function monthOf(int $i): int
    {
        return $i % 2;
    }
}
