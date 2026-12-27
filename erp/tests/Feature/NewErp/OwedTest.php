<?php

namespace Tests\Feature\NewErp;

use App\Models\CustomerInvoice;
use App\Models\SupplierPayment;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Suppliers\SupplierAccount;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class OwedTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function invoice(string $total, string $currency = 'USD', array $order = []): CustomerInvoice
    {
        $deal = $this->order($order + ['sell_currency' => $currency]);
        $this->item($deal, ['unit_price' => $total]);
        $invoice = app(InvoiceWriter::class)->make($this->sync($deal));
        $invoice->update(['invoice_date' => $deal->deal_date]);

        return $invoice->fresh();
    }

    private function words(): string
    {
        return CustomerAccount::words(app(CustomerAccount::class)->owes($this->client()->fresh()));
    }

    public function test_what_a_client_owes_is_counted_in_the_currency_of_the_invoice(): void
    {
        $this->assertSame('Nothing', $this->words());

        $this->invoice('380');
        $this->invoice('120000', 'IQD');
        $this->assertSame('$380 + 120,000 IQD', $this->words());
        $this->assertSame('461.0811', app(CustomerAccount::class)->inDollars($this->client())->amount);

        $this->client()->update(['opening_balance' => 20.5]);
        $this->assertSame('$400.50 + 120,000 IQD', $this->words());
    }

    public function test_a_dinar_client_who_paid_has_no_false_debt(): void
    {
        $this->invoice('1470000', 'IQD', ['iqd_usd_rate' => 1470]);
        app(PaymentWriter::class)->receive($this->client(), '1470000', 'IQD', 1480, settle: true);
        $this->assertSame('Nothing', $this->words());
    }

    /** Old invoices have totals like 3207.8679: more than a cent cannot be paid. */
    public function test_nobody_owes_parts_of_a_cent(): void
    {
        $this->assertSame('$3,207.87 + 3,580,785 IQD', CustomerAccount::words([Money::of('3207.8679', 'USD'), Money::of('3580785.4975', 'IQD')]));
    }

    public function test_credit_is_said_as_credit(): void
    {
        app(PaymentWriter::class)->receive($this->client(), '200', 'USD', settle: true);
        $this->assertSame('$200 credit', $this->words());

        $deal = $this->order(['sell_currency' => 'IQD']);
        app(PaymentWriter::class)->refund($this->client(), '250', 'USD');
        $this->assertSame('$50', $this->words());
        $this->assertSame($this->client()->id, $deal->customer_id);
    }

    public function test_a_withdrawn_invoice_is_owed_by_nobody(): void
    {
        $invoice = $this->invoice('380');
        app(InvoiceWriter::class)->withdraw($invoice);
        $this->assertSame('Nothing', $this->words());
    }

    public function test_who_owes_me_the_most_first_with_the_days_of_the_oldest(): void
    {
        $this->travelTo('2026-12-26 10:00:00');
        $this->invoice('380', order: ['deal_date' => '2026-12-14']);
        $c = $this->client('Client C');
        $old = $this->invoice('500', order: ['customer_id' => $c->id, 'deal_date' => '2026-10-07']);
        $this->invoice('860', order: ['customer_id' => $c->id, 'deal_date' => '2026-11-16']);
        app(PaymentWriter::class)->receive($c, '500', 'USD', settle: true);
        $this->client('Client D');
        app(PaymentWriter::class)->receive($this->client('Client E'), '90', 'USD', settle: true);
        $this->assertSame('paid', $old->fresh()->status);

        $everyone = app(CustomerAccount::class)->everyone();
        $this->assertSame([['Client C', '$860', 40], ['Client A', '$380', 12], ['Client E', '$90 credit', null]],
            $everyone->map(fn (array $row) => [$row['customer']->name, CustomerAccount::words($row['owes']), $row['days']])->all());
    }

    public function test_a_supplier_is_owed_in_its_own_currency(): void
    {
        $deal = $this->exampleOrder();
        $accounts = app(SupplierAccount::class);
        $this->assertSame([], $accounts->owed($this->supplier('Supplier A')));

        $this->supplier('Supplier A')->purchases()->sole()->costs()->create(['type' => 'inland_freight', 'description' => 'Truck', 'amount' => 70, 'currency' => 'CNY', 'base_amount' => 9.93]);
        $this->assertSame('¥70', CustomerAccount::words($accounts->owed($this->supplier('Supplier A'))));

        // the rate of the order moves, what is owed does not
        app(OrderWriter::class)->save($deal->fresh(), ['rmb_usd_rate' => '7.3']);
        $this->assertSame('¥70', CustomerAccount::words($accounts->owed($this->supplier('Supplier A')->fresh())));

        SupplierPayment::query()->where('supplier_id', $this->supplier('Supplier B')->id)->sole()->delete();
        $this->assertSame([['Supplier B', '¥2,115'], ['Supplier A', '¥70']],
            $accounts->everyone()->map(fn (array $row) => [$row['supplier']->name, CustomerAccount::words($row['owed'])])->all());

        app(OrderWriter::class)->cancel($deal->fresh());
        $this->assertCount(0, $accounts->everyone());
    }

    public function test_an_earlier_balance_and_money_on_account_at_a_supplier(): void
    {
        $this->supplier()->update(['opening_balance' => 100]);
        SupplierPayment::create(['supplier_id' => $this->supplier()->id, 'number' => 'SP-9', 'amount' => 500, 'currency' => 'CNY', 'exchange_rate' => 7, 'base_amount' => 71.43, 'paid_at' => '2026-10-01']);
        $this->assertEquals(['USD' => Money::of(100, 'USD'), 'CNY' => Money::of(-500, 'CNY')], app(SupplierAccount::class)->owed($this->supplier()->fresh()));
    }
}
