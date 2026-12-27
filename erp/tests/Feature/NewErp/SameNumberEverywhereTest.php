<?php

namespace Tests\Feature\NewErp;

use App\Erp\Report;
use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\SupplierPayment;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use App\Services\Reporting\BusinessMetrics;
use App\Services\Reporting\ReportBuilder;
use App\Support\Kurdistan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** The old pages stay for a while. They must not tell other numbers than the new ones. */
class SameNumberEverywhereTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function metrics(): BusinessMetrics
    {
        return app(BusinessMetrics::class);
    }

    /** @return array{Carbon, Carbon} */
    private function month(string $month): array
    {
        return [Carbon::parse($month)->startOfMonth(), Carbon::parse($month)->endOfMonth()];
    }

    public function test_the_order_earns_534_wherever_one_looks_and_in_its_own_month(): void
    {
        $deal = $this->exampleOrder();
        $this->travelTo('2026-10-05 12:00:00');
        app(InvoiceWriter::class)->make($deal);
        $this->travelTo('2026-11-10 12:00:00');
        app(InvoiceWriter::class)->makeForCharges($deal, $deal->charges()->pluck('id')->all());

        [$from, $to] = $this->month('2026-10-01');
        $this->assertSame(['1500.0000', '966.0000', '534.0000', '534.0000', 35.6], [
            $this->metrics()->revenue($from, $to)->amount, $this->metrics()->cost($from, $to)->amount, $this->metrics()->profit($from, $to)->amount,
            $this->metrics()->operatingProfit($from, $to)->amount, $this->metrics()->marginPercent($from, $to),
        ]);

        $this->assertSame('534.0000', Profit::of($deal->fresh())->profit->amount);
        $this->assertSame('534.0000', $deal->fresh()->profitBase()->amount);
        $this->assertSame([534.0], $this->metrics()->profitByDeal($from, $to)->pluck('profit')->all());
        $this->assertSame([534.0], $this->metrics()->profitByCustomer($from, $to)->pluck('profit')->all());
        $this->assertSame([534.0], $this->metrics()->thinnestDeals($from, $to)->pluck('profit')->all());
        $this->assertSame([1500.0, 966.0, 534.0], array_slice(app(ReportBuilder::class)->rows('profit_by_deal', $from, $to)->first(), 3, 3));

        $report = Report::of($from, $to);
        $this->assertSame(['1500.0000', '966.0000', '534.0000'], [$report->sum()['pays']->amount, $report->sum()['costs']->amount, $report->sum()['profit']->amount]);
        foreach (['months', 'orders', 'clients', 'suppliers', 'items'] as $table) {
            ['rows' => $rows, 'total' => $total] = $report->table($table);
            $this->assertSame([$table, '534.0000', 534.0], [$table, $total['cells']['profit']->amount, collect($rows)->sum(fn (array $row) => $row['cells']['profit']->toFloat())]);
        }

        [$november, $end] = $this->month('2026-11-01');
        $this->assertSame([534.0, 0.0], $this->metrics()->profitByMonth($from, $end)->pluck('profit')->all());
        $this->assertSame('0.0000', $this->metrics()->profit($november, $end)->amount);
        $this->assertSame('0.0000', Report::of($november, $end)->sum()['profit']->amount);
    }

    public function test_an_offer_nobody_answered_is_no_profit_and_a_cancelled_order_is_a_loss(): void
    {
        $offer = $this->order();
        $this->item($offer, ['unit_cost' => 70.5, 'unit_price' => 100]);
        $this->sync($offer);

        $range = $this->month('2026-10-01');
        $this->assertSame('0.0000', $this->metrics()->profit(...$range)->amount);
        $this->assertCount(0, $this->metrics()->profitByDeal(...$range));

        app(OrderWriter::class)->cancel($this->exampleOrder());
        $this->assertSame('-966.0000', $this->metrics()->profit(...$range)->amount);
        $this->assertSame([-966.0], $this->metrics()->profitByDeal(...$range)->pluck('profit')->all());
        $this->assertSame('-966.0000', Report::of(...$range)->sum()['profit']->amount);
    }

    public function test_who_owes_what_is_the_same_on_every_page(): void
    {
        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal);
        app(PaymentWriter::class)->receive($deal->customer, 1000, 'USD', settle: true);
        app(PaymentWriter::class)->receive($this->client('Client B'), 90, 'USD', settle: true);
        $client = $deal->customer->fresh();
        $accounts = app(CustomerAccount::class);

        $this->assertSame([300.0, 0.0, '-300.0000', '300.0000', '-300.0000'], [
            $client->outstandingBalance(), $client->unallocatedCredit(), $accounts->balance($client)->amount,
            $accounts->owed($client)->amount, $accounts->statement($client)->last()['balance']->amount,
        ]);
        $this->assertSame(['300.0000', '90.0000'], [$this->metrics()->receivables()->amount, $this->metrics()->customerCredit()->amount]);
        $this->assertSame(300.0, collect($this->metrics()->receivablesAgeing())->sum(fn ($money) => $money->toFloat()));
        $this->assertSame(300.0, app(ReportBuilder::class)->rows('receivables', now(), now())->sum(5));
        $this->assertSame([-90.0, 90.0], [$this->client('Client B')->outstandingBalance(), $this->client('Client B')->unallocatedCredit()]);
    }

    public function test_a_dinar_client_who_paid_owes_nothing_on_any_page(): void
    {
        $deal = $this->order(['sell_currency' => 'IQD', 'iqd_usd_rate' => 1470]);
        $this->item($deal, ['unit_price' => 1470000]);
        $invoice = app(InvoiceWriter::class)->make($this->sync($deal));
        app(PaymentWriter::class)->receive($deal->customer, 1470000, 'IQD', 1480, Kurdistan::today()->toDateString(), settle: true);
        $client = $deal->customer->fresh();
        $accounts = app(CustomerAccount::class);

        $this->assertSame([0.0, 0.0, true, '0.0000'], [
            $client->outstandingBalance(), $client->unallocatedCredit(), $invoice->fresh('allocations')->isPaid(), $invoice->fresh('allocations')->outstandingBase()->amount,
        ]);
        $this->assertSame(['0.0000', '0.0000'], [$this->metrics()->receivables()->amount, $this->metrics()->customerCredit()->amount]);

        $statement = $accounts->statement($client);
        $this->assertSame(['spending', 'deposit', 'rate'], $statement->pluck('kind')->all());
        $this->assertSame(['6.7568', '0.0000'], [$statement->last()['change']->amount, $statement->last()['balance']->amount]);
    }

    public function test_what_suppliers_are_owed_is_the_same_on_every_page(): void
    {
        $deal = $this->exampleOrder();
        $a = $this->supplier('Supplier A');
        $b = $this->supplier('Supplier B');
        $range = $this->month('2026-10-01');
        $everywhere = fn () => [
            $this->metrics()->payables()->amount,
            (float) collect($this->metrics()->payablesAgeing())->sum(fn ($money) => $money->toFloat()),
            (float) app(ReportBuilder::class)->rows('payables', ...$range)->sum(5),
            $a->fresh()->outstandingBalance() + $b->fresh()->outstandingBalance(),
        ];
        $this->assertSame(['0.0000', 0.0, 0.0, 0.0], $everywhere());
        $this->assertSame('16.0000', $this->metrics()->transferLosses(...$range)->amount);

        // a corrected rate makes no debt out of what is paid
        $deal = app(OrderWriter::class)->save($deal, ['rmb_usd_rate' => '7']);
        $this->assertSame(['0.0000', 0.0, 0.0, 0.0], $everywhere());
        $this->assertSame(Profit::of($deal)->sending->amount, $this->metrics()->transferLosses(...$range)->amount);
        $this->assertTrue($b->purchases()->sole()->isFullyPaid());

        SupplierPayment::query()->where('supplier_id', $b->id)->sole()->delete();
        $this->assertSame(['302.1429', 302.1429, 302.1429, 302.14], $everywhere());
    }

    public function test_what_is_not_bought_is_not_owed_but_can_be_paid(): void
    {
        $deal = $this->order();
        $this->item($deal, ['supplier_id' => $this->supplier()->id, 'unit_cost' => 705]);
        $this->sync($deal);
        $purchase = $deal->purchases()->sole();

        $this->assertSame(['0.0000', 0.0], [$this->metrics()->payables()->amount, $this->supplier()->outstandingBalance()]);
        $this->assertSame(['100.0000', false], [$purchase->outstandingBase()->amount, $purchase->isFullyPaid()]);
    }

    public function test_cargo_is_what_the_orders_carry(): void
    {
        $this->exampleOrder();
        Consignment::query()->update(['shipped_at' => '2026-10-20', 'freight_base' => null]);
        $range = $this->month('2026-10-01');

        $this->assertSame('150.0000', $this->metrics()->freightSpend(...$range)->amount);
        $this->assertSame(150.0, $this->metrics()->shippingEconomics(...$range)->sum('freight'));
        $this->assertSame(150.0, app(ReportBuilder::class)->rows('shipping', ...$range)->sum(5));
    }

    public function test_a_delivery_on_the_goods_invoice_is_billed(): void
    {
        $deal = $this->exampleOrder();
        $titles = fn () => $this->metrics()->needsAttention()->pluck('title')->implode(' · ');
        app(InvoiceWriter::class)->make($deal);
        $this->assertStringContainsString('1 deal with shipping not billed', $titles());

        app(InvoiceWriter::class)->make($deal, $deal->charges()->pluck('id')->all());
        $this->assertStringNotContainsString('shipping not billed', $titles());
        $this->assertSame(1, CustomerInvoice::count());
        $this->assertSame(1, Deal::count());
    }
}
