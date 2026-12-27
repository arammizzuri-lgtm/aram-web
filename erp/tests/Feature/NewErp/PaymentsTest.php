<?php

namespace Tests\Feature\NewErp;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\SupplierPayment;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use App\Services\Deals\SupplierPaymentWriter;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function payments(): PaymentWriter
    {
        return app(PaymentWriter::class);
    }

    private function invoice(string $total, string $currency = 'USD', array $order = []): CustomerInvoice
    {
        $deal = $this->order($order + ['sell_currency' => $currency]);
        $this->item($deal, ['unit_price' => $total]);
        $invoice = app(InvoiceWriter::class)->make($this->sync($deal));
        $invoice->update(['invoice_date' => $deal->deal_date]);

        return $invoice->fresh();
    }

    private function pay(string $amount, string $currency = 'USD', ?float $rate = null, ?int $dealId = null, bool $paysAll = false): CustomerPayment
    {
        return $this->payments()->receive($this->client(), $amount, $currency, $rate, '2026-11-20', dealId: $dealId, settle: true, paysAll: $paysAll);
    }

    /** @return array{string, string} */
    private function left(CustomerInvoice $invoice, CustomerPayment $payment): array
    {
        return [$invoice->fresh('allocations')->left()->display(), $payment->fresh('allocations')->left()->display()];
    }

    #[DataProvider('pairs')]
    public function test_the_four_pairs_of_currencies(string $total, string $in, string $paid, string $with, ?float $rate, array $left): void
    {
        $invoice = $this->invoice($total, $in);
        $payment = $this->pay($paid, $with, $rate);
        $this->assertSame($left, $this->left($invoice, $payment));
        $this->assertSame($left[0] === '$0.00' || $left[0] === '0 IQD' ? 'paid' : 'issued', $invoice->fresh()->status);
    }

    public static function pairs(): array
    {
        return [
            'dinars, a worse day' => ['1470000', 'IQD', '1470000', 'IQD', 1490, ['0 IQD', '0 IQD']],
            'dinars, a better day' => ['1470000', 'IQD', '1470000', 'IQD', 1455, ['0 IQD', '0 IQD']],
            'dinars, a third of them' => ['1470000', 'IQD', '500000', 'IQD', 1490, ['970,000 IQD', '0 IQD']],
            'dinars, too much' => ['1470000', 'IQD', '1500000', 'IQD', 1455, ['0 IQD', '30,000 IQD']],
            'dollars paid in dinars' => ['100', 'USD', '148000', 'IQD', 1480, ['$0.00', '0 IQD']],
            'dollars paid in dinars, half' => ['100', 'USD', '72500', 'IQD', 1450, ['$50.00', '0 IQD']],
            'dinars paid in dollars, the rate of the day' => ['1480000', 'IQD', '1000', 'USD', 1480, ['0 IQD', '$0.00']],
            'dinars paid in dollars, no rate typed: the one of the invoice' => ['1480000', 'IQD', '500', 'USD', null, ['740,000 IQD', '$0.00']],
            'dollars' => ['100', 'USD', '100', 'USD', null, ['$0.00', '$0.00']],
            'dollars, too much' => ['100', 'USD', '120', 'USD', null, ['$0.00', '$20.00']],
        ];
    }

    public function test_dinars_without_a_rate_take_the_last_one_used(): void
    {
        $this->invoice('100', 'USD', ['iqd_usd_rate' => 1455]);
        $payment = $this->pay('145500', 'IQD');
        $this->assertSame(['1455.000000', '100.0000'], [$payment->exchange_rate, $payment->base_amount]);

        $this->pay('10000', 'IQD', 1461);
        $this->assertSame('1461.000000', $this->pay('10000', 'IQD')->exchange_rate);
        $this->assertSame('1461.000000', $this->payments()->refund($this->client(), '10000', 'IQD')->exchange_rate);
    }

    public function test_the_order_first_then_the_oldest(): void
    {
        $old = $this->invoice('100', order: ['deal_date' => '2026-09-01']);
        $new = $this->invoice('100', order: ['deal_date' => '2026-10-01']);

        $payment = $this->pay('150', dealId: $new->deal_id);
        $this->assertSame(['$0.00', '$50.00'], [$new->fresh('allocations')->left()->display(), $old->fresh('allocations')->left()->display()]);
        $this->assertSame([$new->id, $old->id], $payment->allocations()->orderBy('id')->pluck('customer_invoice_id')->all());

        $this->pay('30');
        $this->assertSame('$20.00', $old->fresh('allocations')->left()->display());
    }

    public function test_this_pays_all_of_it_a_little_under(): void
    {
        $invoice = $this->invoice('100.27');
        $payment = $this->pay('148000', 'IQD', 1480);
        $this->assertSame(['$0.27', '0 IQD'], $this->left($invoice, $payment));

        $this->assertSame('-0.2700', $this->payments()->gap($payment->fresh())?->amount);
        $this->payments()->paysAll($payment->fresh());
        $this->assertSame(['$0.00', '0 IQD'], $this->left($invoice, $payment));
        $this->assertSame(['paid', '-0.2700'], [$invoice->fresh()->status, Profit::of($invoice->deal->fresh())->rateDifference->amount]);
        $this->assertNull($this->payments()->gap($payment->fresh()));
    }

    public function test_this_pays_all_of_it_a_little_over(): void
    {
        $invoice = $this->invoice('100');
        $payment = $this->pay('149000', 'IQD', 1480, paysAll: true);
        $this->assertSame(['$0.00', '0 IQD'], $this->left($invoice, $payment));
        $this->assertSame('0.6757', Profit::of($invoice->deal->fresh())->rateDifference->amount);
    }

    public function test_this_pays_all_of_it_in_dinars_and_over_two_invoices(): void
    {
        $goods = $this->invoice('1470250', 'IQD');
        $payment = $this->pay('1470000', 'IQD', 1470, paysAll: true);
        $this->assertSame(['0 IQD', '0 IQD'], $this->left($goods, $payment));
        $this->assertSame('-0.1690', Profit::of($goods->deal->fresh())->rateDifference->minus(Money::of('6.7568', 'USD'))->amount);

        $a = $this->invoice('300', order: ['deal_date' => '2026-10-03']);
        $b = $this->invoice('200.27', order: ['deal_date' => '2026-10-04']);
        $this->pay('500', paysAll: true);
        $this->assertSame(['paid', 'paid'], [$a->fresh()->status, $b->fresh()->status]);
    }

    #[DataProvider('gaps')]
    public function test_it_is_only_offered_for_a_little(string $total, string $paid, ?string $gap): void
    {
        $this->invoice($total);
        $typed = new CustomerPayment(['customer_id' => $this->client()->id, 'amount' => $paid, 'currency' => 'USD', 'base_amount' => $paid]);
        $this->assertSame($gap, $this->payments()->gap($typed)?->amount);
        $this->assertSame(0, CustomerPayment::count());
    }

    public static function gaps(): array
    {
        return [
            'nothing is missing' => ['100', '100', null],
            '27 cents' => ['100.27', '100', '-0.2700'],
            'more than a percent' => ['102', '100', null],
            'under a percent but over five dollars' => ['1006', '1000', null],
            'a few dollars of many' => ['1004', '1000', '-4.0000'],
            'a little too much' => ['1000', '1004', '4.0000'],
            'much too much' => ['1000', '1500', null],
        ];
    }

    public function test_too_much_is_credit_and_the_next_invoice_uses_it(): void
    {
        $this->invoice('300');
        $payment = $this->pay('500');
        $this->assertSame('$200.00', $payment->fresh('allocations')->left()->display());

        $next = $this->invoice('250');
        $this->assertSame(['$50.00', '$0.00'], $this->left($next, $payment));
    }

    public function test_a_deposit_waits_for_the_invoice_of_its_own_order(): void
    {
        $coming = $this->order();
        $this->item($coming, ['unit_price' => 300]);
        $deposit = $this->pay('200', dealId: $coming->id);

        $other = $this->invoice('150');
        $this->assertSame(['$150.00', '$200.00'], $this->left($other, $deposit));

        $its = app(InvoiceWriter::class)->make($this->sync($coming));
        $this->assertSame(['$100.00', '$0.00'], $this->left($its, $deposit));
    }

    public function test_money_given_back_is_no_credit_any_more(): void
    {
        $this->pay('100');
        $this->payments()->refund($this->client(), '30', 'USD', paidAt: '2026-11-21');
        $invoice = $this->invoice('200');
        $this->assertSame('$130.00', $invoice->fresh('allocations')->left()->display());

        // given back in dinars, from a credit in dollars
        $this->pay('200');
        $this->payments()->refund($this->client(), '103600', 'IQD', 1480, '2026-11-22');
        $this->assertSame('$100.00', $this->invoice('100')->fresh('allocations')->left()->display());
    }

    public function test_correcting_a_payment_matches_it_again(): void
    {
        $invoice = $this->invoice('100');
        $payment = $this->pay('100');

        $this->payments()->amend($payment, ['amount' => '60']);
        $this->assertSame(['$40.00', '$0.00'], $this->left($invoice, $payment));
        $this->payments()->amend($payment->fresh(), ['amount' => '148000', 'currency' => 'IQD', 'exchange_rate' => 1480]);
        $this->assertSame(['$0.00', '0 IQD'], $this->left($invoice, $payment));

        $this->payments()->paysAll($payment->fresh());
        $this->payments()->amend($payment->fresh(), ['notes' => 'by his brother']);
        $this->assertSame(['$0.00', '0 IQD'], $this->left($invoice, $payment));

        $payment->fresh()->delete();
        $this->assertSame('$100.00', $invoice->fresh('allocations')->left()->display());
    }

    public function test_paying_two_orders_at_one_supplier_in_one_go(): void
    {
        $a = $this->order();
        $this->item($a, ['supplier_id' => $this->supplier()->id, 'quantity' => 100, 'unit_cost' => 35.25]);
        $b = $this->order();
        $this->item($b, ['supplier_id' => $this->supplier()->id, 'quantity' => 100, 'unit_cost' => 21.15]);
        [$a, $b] = [$this->sync($a), $this->sync($b)];
        $purchases = [$a->purchases()->sole()->id => '3525', $b->purchases()->sole()->id => '2115'];

        $rows = app(SupplierPaymentWriter::class)->pay($this->supplier(), $purchases, 'CNY', Money::of(816, 'USD'), paidAt: '2026-10-05', method: 'alipay');

        $this->assertSame([['3525.0000', '510.0000', 'alipay'], ['2115.0000', '306.0000', 'alipay']], $rows->map(fn (SupplierPayment $p) => [$p->amount, $p->actual_cost_base, $p->method])->all());
        $this->assertCount(1, $rows->pluck('reference')->unique());
        $this->assertNotEmpty($rows[0]->reference);
        $this->assertSame(['2026-10-05', '2026-10-05'], [$a->lines()->first()->bought_at->toDateString(), $b->lines()->first()->bought_at->toDateString()]);
        $this->assertSame('10.0000', Profit::of($a->fresh())->sending->amount);
    }

    public function test_what_a_payment_cost_me_in_dinars_or_by_the_rate_i_got(): void
    {
        $deal = $this->order();
        $this->item($deal, ['supplier_id' => $this->supplier()->id, 'quantity' => 100, 'unit_cost' => 35.25]);
        $purchase = $this->sync($deal)->purchases()->sole()->id;
        $pay = fn (?Money $cost, ?string $rate) => app(SupplierPaymentWriter::class)->pay($this->supplier(), [$purchase => '3525'], 'CNY', $cost, $rate)->sole()->actual_cost_base;

        $this->assertSame('510.0000', $pay(Money::of(754800, 'IQD'), null));
        $this->assertSame('510.1302', $pay(null, '6.91'));
        $this->assertNull($pay(null, null));
        $this->assertSame('0.0000', $pay(Money::of(0, 'USD'), null));
    }

    public function test_one_who_pays_in_dinars_over_the_years_owes_nothing(): void
    {
        $deal = $this->exampleOrder(['sell_currency' => 'USD']);
        app(OrderWriter::class)->save($deal, ['sell_currency' => 'IQD']);
        $invoice = app(InvoiceWriter::class)->make($deal->fresh(), $deal->charges()->pluck('id')->all());

        foreach ([1480 => '500000', 1465 => '700000', 1502 => '900000', 1510 => '146250'] as $rate => $amount) {
            $this->pay($amount, 'IQD', $rate);
        }
        $this->assertSame('2246250.0000', $invoice->fresh()->total);
        $this->assertSame(['0 IQD', 'paid'], [$invoice->fresh('allocations')->left()->display(), $invoice->fresh()->status]);
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, Deal::count());
    }
}
