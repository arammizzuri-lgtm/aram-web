<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\SupplierPayment;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\NewErp\Concerns\FillsTheOldWay;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** A database as the old pages filled it, and what the repair makes of it. */
class OldOrdersTest extends TestCase
{
    use FillsTheOldWay, MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
        $this->travelTo('2026-12-27 10:00:00');
        $this->fillTheOldWay();
    }

    private function line(string $name): DealLine
    {
        return DealLine::with('consignment')->findOrFail($this->id[$name]);
    }

    private function order_(string $name): Deal
    {
        return Deal::with(Profit::WITH)->findOrFail($this->id[$name]);
    }

    private function invoice(string $name): CustomerInvoice
    {
        return CustomerInvoice::with(['lines', 'allocations'])->findOrFail($this->id[$name]);
    }

    // ------------------------------------------------- what becomes of it

    public function test_a_delivery_invoice_becomes_the_price_of_the_only_delivery(): void
    {
        $this->bringAlong();

        $charge = $this->order_('example')->charges->sole();
        $this->assertSame(['200.0000', '200.0000', 'typed', 'delivery', 'Shipping & delivery', 'گەیاندن', $this->id['Sea-1']],
            [$charge->amount, $charge->amount_base, $charge->method, $charge->kind, $charge->label, $charge->label_ku, $charge->consignment_id]);
        $this->assertSame($charge->id, $this->invoice('shipping')->lines->sole()->deal_charge_id);

        $profit = Profit::of($this->order_('example'));
        $this->assertSame(['1500.0000', '966.0000', '534.0000'], [$profit->income->amount, $profit->cost->amount, $profit->profit->amount]);
    }

    public function test_items_know_when_they_were_bought_and_came_in(): void
    {
        $this->bringAlong();

        $this->assertSame(['2026-06-02', '2026-06-09'], [$this->line('Crystals')->bought_at->toDateString(), $this->line('Crystals')->in_china_at->toDateString()]);
        $this->assertSame('2026-06-01', $this->line('Fabric')->bought_at->toDateString(), 'no day was typed: the day the purchase was made');
        $this->assertSame('bought', ItemSteps::of($this->line('Lamps')));
        $this->assertSame('to_buy', ItemSteps::of($this->line('Mirrors')), 'its supplier was cancelled');
        $this->assertSame('to_buy', ItemSteps::of($this->line('Carpets')));
    }

    public function test_items_go_on_the_only_delivery_and_two_are_left_to_the_owner(): void
    {
        $this->bringAlong();

        $vases = $this->line('Vases');
        $this->assertSame([$this->id['Sea-4'], '2026-08-15', 'in_china'], [$vases->consignment_id, $vases->in_china_at->toDateString(), ItemSteps::of($vases)]);
        $this->assertSame($this->id['Sea-1'], $this->line('Fabric')->consignment_id);
        $this->assertNull($this->line('Lamps')->consignment_id);
        $this->assertSame([null, 'to_buy'], [$this->line('Frames')->consignment_id, ItemSteps::of($this->line('Frames'))], 'its supplier was cancelled');

        $this->assertTrue(Consignment::findOrFail($this->id['Sea-1'])->is_real_cost);
        $this->assertFalse(Consignment::findOrFail($this->id['Sea-4'])->is_real_cost);
    }

    public function test_finished_orders_are_handed_over(): void
    {
        $this->bringAlong();

        $this->assertSame('2026-07-15', $this->line('Crystals')->handed_over_at->toDateString());
        $this->assertSame('2026-08-03', $this->line('Tables')->handed_over_at->toDateString(), 'no day on the delivery: the last time the order was saved');
        $this->assertSame('delivered', Consignment::findOrFail($this->id['Sea-5'])->status, 'nobody waits for it any more');
        $this->assertNull($this->line('Lamps')->handed_over_at);
        $this->assertNotNull($this->order_('example')->closed_at);
        $this->assertNull($this->order_('older')->closed_at, 'delivered is not closed: money may still be open');
    }

    public function test_old_invoices_were_sent_and_a_draft_is_made_but_not_sent(): void
    {
        $this->bringAlong();

        $this->assertSame('2026-06-04 09:30:00', $this->invoice('goods')->sent_at->toDateTimeString());
        $this->assertSame(['issued', null], [$this->invoice('draft')->status, $this->invoice('draft')->sent_at]);

        foreach (['goods', 'shipping', 'in dinars', 'older one', 'newer one', 'draft'] as $name) {
            $this->assertFalse(app(InvoiceWriter::class)->differs($this->invoice($name)), "{$name}: nobody changed this order");
        }
    }

    public function test_dinars_settle_dinars_and_the_false_debt_is_gone(): void
    {
        $this->assertSame(['issued', 9932.4960], [$this->invoice('in dinars')->status, $this->invoice('in dinars')->left()->toFloat()]);

        $this->bringAlong();

        $paid = $this->invoice('in dinars');
        $this->assertSame(['paid', '1470000.0000', '993.2432'], [$paid->status, $paid->amount_paid, $paid->allocations->sole()->base_amount]);
        $this->assertSame([], app(CustomerAccount::class)->owes(Customer::findOrFail($this->id['Dara'])));
    }

    public function test_a_match_made_by_hand_stays_and_the_rest_pays_the_oldest(): void
    {
        $this->bringAlong();

        $byHand = $this->invoice('newer one')->allocations->sole();
        $this->assertSame(['740000.0000', '500.0000', false], [$byHand->amount, $byHand->base_amount, $byHand->was_suggested]);
        $this->assertSame(['260000.0000', '260000.0000', 'issued'],
            [$this->invoice('older one')->allocations->sole()->amount, $this->invoice('older one')->amount_paid, $this->invoice('older one')->status]);
    }

    public function test_dinars_without_a_rate_get_the_one_of_the_nearest_order(): void
    {
        $this->bringAlong();

        $this->assertDatabaseHas('customer_payments', ['id' => $this->id['no rate'], 'amount' => 148000, 'exchange_rate' => 1480, 'base_amount' => 100]);
        $this->assertSame('50.0000', app(CustomerAccount::class)->inDollars(Customer::findOrFail($this->id['Soran']))->amount);
    }

    public function test_money_sent_counts_at_the_rate_of_its_order(): void
    {
        $this->bringAlong();

        $payment = SupplierPayment::where('deal_purchase_id', $this->id['purchase of Doors'])->sole();
        $this->assertSame(['705.0000', '7.050000', '100.0000'], [$payment->amount, $payment->exchange_rate, $payment->base_amount]);
    }

    // ---------------------------------------------- what must not change

    public function test_papers_money_and_photos_stay_as_they_were(): void
    {
        $facts = fn () => [
            'invoices' => DB::table('customer_invoices')->orderBy('id')->get(['id', 'number', 'type', 'deal_id', 'customer_id', 'currency', 'exchange_rate', 'subtotal', 'discount', 'total', 'total_base', 'invoice_date', 'version', 'updated_on'])->all(),
            'lines' => DB::table('customer_invoice_lines')->orderBy('id')->get(['id', 'customer_invoice_id', 'deal_line_id', 'description', 'description_ku', 'specification', 'quantity', 'unit', 'unit_price', 'line_total'])->all(),
            'payments' => DB::table('customer_payments')->orderBy('id')->get(['id', 'number', 'customer_id', 'amount', 'currency', 'paid_at', 'direction'])->all(),
            'paid to suppliers' => DB::table('supplier_payments')->orderBy('id')->get(['id', 'number', 'amount', 'currency', 'actual_cost_base', 'paid_at'])->all(),
            'items' => DB::table('deal_lines')->orderBy('id')->get(['id', 'deal_id', 'deal_purchase_id', 'description', 'quantity', 'unit_cost', 'cost_currency', 'unit_price', 'cost_total_base', 'sell_total_base', 'photo_path', 'deleted_at'])->all(),
            'orders' => DB::table('deals')->orderBy('id')->get(['id', 'number', 'status', 'deal_date', 'rmb_usd_rate', 'iqd_usd_rate', 'deal_commission', 'approved_at', 'deleted_at'])->all(),
            'deliveries' => DB::table('consignment_deal')->orderBy('id')->get(['id', 'consignment_id', 'deal_id', 'freight_share', 'freight_share_base'])->all(),
            'how many' => collect(['customers', 'suppliers', 'deals', 'deal_lines', 'deal_purchases', 'customer_invoices', 'customer_invoice_lines', 'customer_payments', 'supplier_payments', 'consignments', 'expenses', 'quotations'])
                ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all(),
        ];
        $before = $facts();

        $this->bringAlong();

        $this->assertEquals($before, $facts());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $everything = fn () => collect(DB::select("select name from sqlite_master where type = 'table'"))
            ->mapWithKeys(fn ($table) => [$table->name => DB::table($table->name)->get()->all()])->all();

        $this->bringAlong();
        $once = $everything();
        $this->travelTo('2027-03-01 10:00:00');
        $this->order(); // made on the new pages since then
        $since = $everything();
        $this->bringAlong();

        $this->assertEquals($since, $everything());
        $this->assertNotEmpty($once['old_numbers']);
    }

    /** The deploy makes copies as well, but keeps only the newest ten. */
    public function test_a_copy_from_before_stays_and_without_one_nothing_is_touched(): void
    {
        $folder = sys_get_temp_dir().'/erp-'.uniqid();
        File::ensureDirectoryExists("{$folder}/app/private");
        File::put("{$folder}/live.sqlite", '');
        $this->app->useStoragePath($folder);
        $at = fn (string $file) => ['database' => "{$folder}/{$file}"] + config('database.connections.sqlite');
        config(['database.connections.live' => $at('live.sqlite'), 'database.connections.copy' => $at('app/private/backups/before-new-erp.sqlite')]);
        DB::setDefaultConnection('live');

        try {
            $this->artisan('migrate')->assertSuccessful();
            File::deleteDirectory("{$folder}/app/private/backups");
            $this->id = [];
            $this->fillTheOldWay();
            $repaired = fn (string $in): array => [DB::connection($in)->table('old_numbers')->exists(), DB::connection($in)->table('deal_lines')->whereNotNull('bought_at')->exists()];

            File::put("{$folder}/app/private/backups", 'in the way');
            $this->assertThrows(fn () => $this->bringAlong());
            $this->assertSame([false, false], $repaired('live'));

            File::delete("{$folder}/app/private/backups");
            $this->bringAlong();
            $this->assertSame([true, true], $repaired('live'));
            $this->assertSame([false, false], $repaired('copy'));
            $this->assertSame(DB::table('deals')->count(), DB::connection('copy')->table('deals')->count());
        } finally {
            DB::purge('live');
            DB::purge('copy');
            DB::setDefaultConnection('sqlite');
            File::deleteDirectory($folder);
        }
    }

    // --------------------------------------------------- "What changed"

    public function test_it_writes_down_what_each_number_was_is_and_why(): void
    {
        $this->bringAlong();

        $row = function (string $kind, string $name): array {
            $row = DB::table('old_numbers')->where(['kind' => $kind, 'record_id' => $this->id[$name]])->first();

            return [round($row->was, 2), round($row->now, 2), array_map(fn (float $amount) => round($amount, 2), json_decode($row->because, true))];
        };

        $this->assertSame([350.0, 534.0, ['delivery' => 200.0, 'sending' => -16.0]], $row('order', 'example'));
        $this->assertSame([500.0, 493.24, ['rate' => -6.76]], $row('order', 'dinars'));
        $this->assertSame([500.0, 0.0, ['nothing_yet' => -500.0]], $row('order', 'offer'), 'an offer nobody answered is no profit');
        $this->assertSame([0.0, -100.0, ['cancelled' => -100.0]], $row('order', 'cancelled'), 'the old reports left it out');
        $this->assertSame([200.0, 200.0, []], $row('order', 'two ways'));

        $this->assertSame([6.76, 0.0, ['dinars' => -6.76]], $row('client', 'Dara'));
        $this->assertSame([-147850.0, 50.0, ['no_rate' => 147900.0]], $row('client', 'Soran'));
        $this->assertSame([100.0, 100.0, []], $row('client', 'Kawa'));
    }

    public function test_the_reasons_add_up_to_the_difference(): void
    {
        $this->bringAlong();

        $rows = DB::table('old_numbers')->get();
        $this->assertCount(DB::table('deals')->count() + DB::table('customers')->count(), $rows);

        foreach ($rows as $row) {
            $this->assertEqualsWithDelta($row->now - $row->was, array_sum(json_decode($row->because, true)), 0.0101, "{$row->kind} {$row->record_id}");
        }
    }
}
