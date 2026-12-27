<?php

namespace Tests\Feature\NewErp;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\SupplierPayment;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\Profit;
use App\Support\Kurdistan;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

class QuickMoneyTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function billed(string $total, array $order = []): CustomerInvoice
    {
        $deal = $this->order($order);
        $this->item($deal, ['unit_price' => $total]);

        return app(InvoiceWriter::class)->make($deal->fresh());
    }

    private function left(CustomerInvoice $invoice): string
    {
        return $invoice->fresh('allocations')->left()->short();
    }

    /** A box that waits before it hands over what is typed loses it when Enter comes quickly. */
    #[Test]
    public function what_is_typed_is_known_at_once(): void
    {
        $deal = $this->order();
        $line = $this->item($deal, ['supplier_id' => $this->supplier()->id]);
        $this->sync($deal);

        foreach ([
            'data.amount' => $this->open('received'),
            'data.cost' => $this->open('bought', ['deal' => $deal->id, 'line' => $line->id]),
            'data.client_amount' => $this->open('problem', ['deal' => $deal->id])->fillForm(['client' => true]),
        ] as $box => $popUp) {
            $popUp->assertMountedActionModalSeeHtml("wire:model.live=\"mountedActions.0.{$box}\"");
        }
    }

    // ------------------------------------------------------ the client paid

    #[Test]
    public function what_the_client_owes_is_said_before_anything_is_typed(): void
    {
        $invoice = $this->billed('1300');

        $this->open('received', ['client' => $invoice->customer_id])->assertMountedActionModalSee('Client A owes you $1,300');
        $this->open('received', ['deal' => $invoice->deal_id])->assertMountedActionModalSee('Client A owes you $1,300');
        $this->open('received')->assertMountedActionModalDontSee('owes you')
            ->fillForm(['client' => $invoice->customer_id])->assertMountedActionModalSee('Client A owes you $1,300')
            ->fillForm(['amount' => '1000'])->assertMountedActionModalSee('Client A owes you $300');
    }

    #[Test]
    public function money_typed_at_an_order_pays_that_order(): void
    {
        $this->billed('90');
        $invoice = $this->billed('1300');

        $this->open('received', ['deal' => $invoice->deal_id])->assertFormFieldDoesNotExist('client')
            ->assertSchemaStateSet(['currency' => 'USD', 'method' => 'cash']);
        $this->press('received', ['deal' => $invoice->deal_id], ['amount' => '١٠٠٠', 'method' => 'exchange', 'notes' => 'By Azad']);

        $payment = CustomerPayment::query()->sole();
        $this->assertSame(['1000.0000', 'USD', $invoice->deal_id, 'exchange', 'By Azad', Kurdistan::today()->toDateString()],
            [$payment->amount, $payment->currency, $payment->deal_id, $payment->method, $payment->notes, $payment->paid_at->toDateString()]);
        $this->assertSame('$300', $this->left($invoice));

        $this->open('received', ['deal' => $invoice->deal_id])->assertSchemaStateSet(['method' => 'exchange'])
            ->callMountedAction()->assertHasFormErrors(['amount' => 'required']);
    }

    #[Test]
    public function before_saving_it_says_what_is_left_after(): void
    {
        $invoice = $this->billed('1300');
        $says = fn (string $amount, string $words) => $this->open('received', ['deal' => $invoice->deal_id])
            ->fillForm(['amount' => $amount])->assertMountedActionModalSee($words);

        $says('1000', 'After this, Client A owes you $300');
        $says('1,300', 'After this, Client A owes you nothing');
        $says('1400', 'After this, Client A has $100 credit');
        $this->assertSame([0, '$1,300'], [CustomerPayment::query()->count(), $this->left($invoice)]);

        $this->open('received', ['deal' => $invoice->deal_id])->fillForm(['amount' => 'a lot'])->assertMountedActionModalDontSee('After this');
    }

    #[Test]
    public function dinars_for_a_dollar_invoice_and_this_pays_all_of_it(): void
    {
        $invoice = $this->billed('1300');
        $page = $this->open('received', ['deal' => $invoice->deal_id])->assertFormFieldIsHidden('rate')
            ->fillForm(['currency' => 'IQD'])->assertFormFieldIsVisible('rate')->assertSchemaStateSet(['rate' => '1,480'])
            ->fillForm(['amount' => '1,924,000'])->assertFormFieldIsHidden('all')
            ->fillForm(['amount' => '1,920,000'])->assertFormFieldIsVisible('all')->assertMountedActionModalSee('owes you $2.70');

        $page->fillForm(['all' => true])->assertMountedActionModalSee('owes you nothing')->callMountedAction();
        $this->assertSame(['$0', 'paid', -2.7], [$this->left($invoice), $invoice->fresh()->status, round(Profit::of($invoice->deal->fresh())->rateDifference->toFloat(), 2)]);
    }

    #[Test]
    public function dollars_for_a_dinar_invoice_take_the_rate_of_the_day(): void
    {
        $invoice = $this->billed('1500000', ['sell_currency' => 'IQD']);

        $this->open('received', ['deal' => $invoice->deal_id])->assertSchemaStateSet(['currency' => 'IQD', 'rate' => '1,480']);
        $this->press('received', ['deal' => $invoice->deal_id], ['currency' => 'USD', 'amount' => '1000', 'rate' => '1500']);
        $this->assertSame('0 IQD', $this->left($invoice));
    }

    #[Test]
    public function from_anywhere_else_the_client_is_asked_and_the_oldest_invoice_is_paid_first(): void
    {
        [$old, $new] = [$this->billed('100'), $this->billed('100')];
        $dinar = $this->client('Client B', ['default_currency' => 'IQD']);

        $this->open('received')->callMountedAction()->assertHasFormErrors(['client' => 'required', 'amount' => 'required']);
        $this->open('received')->fillForm(['client' => $dinar->id])->assertSchemaStateSet(['currency' => 'IQD']);
        $this->press('received', [], ['client' => $old->customer_id, 'amount' => '130']);
        $this->assertSame(['$0', '$70'], [$this->left($old), $this->left($new)]);

        $this->press('received', [], ['client' => 'new:Shilan', 'amount' => '50']);
        $this->assertSame('Shilan', CustomerPayment::query()->latest('id')->first()->customer->name);
        $this->assertSame(3, Customer::query()->count());
    }

    #[Test]
    public function the_money_can_be_meant_for_another_order(): void
    {
        [$old, $new] = [$this->billed('100'), $this->billed('100')];

        $this->open('received')->assertFormFieldIsHidden('order')
            ->fillForm(['client' => $old->customer_id])->assertFormFieldIsVisible('order')->assertSchemaStateSet(['order' => null]);
        $this->press('received', [], ['client' => $old->customer_id, 'amount' => '60', 'order' => $new->deal_id]);
        $this->assertSame(['$100', '$40'], [$this->left($old), $this->left($new)]);

        $about = ['payment' => CustomerPayment::query()->sole()->id];
        $this->open('received', $about)->assertSchemaStateSet(['order' => $new->deal_id])
            ->fillForm(['order' => $old->deal_id])->assertMountedActionModalSee('After this, Client A owes you $140');
        $this->press('received', $about, ['order' => $old->deal_id]);
        $this->assertSame(['$40', '$100'], [$this->left($old), $this->left($new)]);

        // at an order: that one, and what is left of it apart from the rest
        $this->open('received', ['deal' => $new->deal_id])->assertSchemaStateSet(['order' => $new->deal_id])
            ->fillForm(['amount' => '30'])->assertMountedActionModalSee('After this, Client A owes you $110. For this order: $70');

        $only = $this->billed('50', ['customer_id' => $this->client('Client B')->id]);
        $this->open('received', ['deal' => $only->deal_id])->assertFormFieldIsHidden('order');
    }

    #[Test]
    public function a_payment_is_corrected_or_deleted_in_the_same_pop_up(): void
    {
        $invoice = $this->billed('1300');
        $this->press('received', ['deal' => $invoice->deal_id], ['amount' => '1000']);
        $payment = CustomerPayment::query()->sole();
        $about = ['deal' => $invoice->deal_id, 'payment' => $payment->id];

        $this->open('received', $about)->assertSchemaStateSet(['amount' => '1,000', 'currency' => 'USD', 'date' => $payment->paid_at->toDateString()])
            ->fillForm(['amount' => '1,300'])->assertMountedActionModalSee('owes you nothing');
        $this->press('received', $about, ['amount' => '900', 'date' => '2026-10-05']);
        $this->assertSame(['$400', '900.0000', '2026-10-05', 1], [$this->left($invoice), $payment->fresh()->amount, $payment->fresh()->paid_at->toDateString(), CustomerPayment::query()->count()]);

        $this->open('received', $about)->callMountedAction(['delete' => true])->assertDispatched('erp-changed')->assertNotified('Payment deleted');
        $this->assertSoftDeleted($payment);
        $this->assertSame('$1,300', $this->left($invoice));
    }

    // ------------------------------------------------------ buying

    #[Test]
    public function bought_brings_the_payment_filled_in(): void
    {
        $deal = $this->order();
        $crystals = $this->item($deal, ['description' => 'Crystals', 'quantity' => 100, 'unit_cost' => 35.25, 'supplier_id' => $this->supplier()->id]);
        $beads = $this->item($deal, ['description' => 'Beads', 'quantity' => 10, 'unit_cost' => 10, 'supplier_id' => $this->supplier()->id]);
        $other = $this->item($deal, ['description' => 'Fabric', 'unit_cost' => 10, 'supplier_id' => $this->supplier('Supplier B')->id]);
        $purchase = $this->sync($deal)->purchases()->firstWhere('supplier_id', $this->supplier()->id);

        $page = $this->open('bought', ['deal' => $deal->id, 'line' => $crystals->id])
            ->assertMountedActionModalSee(['Supplier A', 'Beads'])->assertMountedActionModalDontSee('Fabric')
            ->assertSchemaStateSet(["amounts.{$purchase->id}" => '3,625', 'currency' => 'CNY'])
            ->fillForm(['cost' => '0'])->assertMountedActionModalSee('Sending the money cost nothing')
            ->fillForm(['cost' => '-3'])->assertMountedActionModalDontSee('Sending the money cost')
            ->fillForm(['cost' => '524.18'])->assertMountedActionModalSee('Sending the money cost $10');
        $this->assertSame(0, SupplierPayment::query()->count());
        $page->callMountedAction()->assertDispatched('erp-changed');

        $payment = SupplierPayment::query()->sole();
        $this->assertSame(['3625.0000', 'CNY', '524.1800', Kurdistan::today()->toDateString()], [$payment->amount, $payment->currency, $payment->actual_cost_base, $payment->paid_at->toDateString()]);
        $this->assertSame([true, true, false], array_map(fn ($line) => $line->fresh()->bought_at !== null, [$crystals, $beads, $other]));
    }

    #[Test]
    public function pay_later_only_marks_as_bought_what_was_pressed(): void
    {
        $deal = $this->order();
        $crystals = $this->item($deal, ['description' => 'Crystals', 'quantity' => 100, 'unit_cost' => 35.25, 'supplier_id' => $this->supplier()->id]);
        $beads = $this->item($deal, ['description' => 'Beads', 'unit_cost' => 10, 'supplier_id' => $this->supplier()->id]);
        $rings = $this->item($deal, ['description' => 'Rings', 'unit_cost' => 10, 'supplier_id' => $this->supplier()->id]);
        $this->sync($deal);
        $bought = fn () => array_map(fn ($line) => $line->fresh()->bought_at !== null, [$crystals, $beads, $rings]);

        $this->open('bought', ['deal' => $deal->id, 'line' => $crystals->id])->assertMountedActionModalSee('Crystals is marked as bought. If you pay now, Beads and Rings too.')
            ->callMountedAction(['later' => true])->assertDispatched('erp-changed');
        $this->assertSame([[true, false, false], 0], [$bought(), SupplierPayment::query()->count()]);

        // Home names several of them
        $this->open('bought', ['deal' => $deal->id, 'line' => [$beads->id, $rings->id]])->assertMountedActionModalSee('Beads and Rings are marked as bought.')
            ->assertMountedActionModalDontSee('If you pay now')->callMountedAction(['later' => true]);
        $this->assertSame([true, true, true], $bought());

        // nobody to pay: nothing to ask
        $plain = $this->item($deal, ['unit_cost' => 10]);
        $this->assertAsksNothing($this->press('bought', ['deal' => $deal->id, 'line' => $plain->id]));
        $this->assertNotNull($plain->fresh()->bought_at);
    }

    #[Test]
    public function one_payment_for_a_suppliers_orders(): void
    {
        foreach ([1, 2] as $n) {
            $deal = $this->order(['customer_id' => $this->client("Client {$n}")->id]);
            $this->item($deal, ['quantity' => $n * 100, 'unit_cost' => 7.05, 'supplier_id' => $this->supplier()->id]);
            $this->sync($deal);
        }
        $this->sync($paid = $this->order());
        [$one, $two] = $this->supplier()->purchases()->orderBy('id')->get();
        $this->supplier('Nothing bought here');

        $page = $this->open('paid')->assertFormFieldExists('supplier', checkFieldUsing: fn (Select $box) => $box->getOptions() === [$this->supplier()->id => 'Supplier A, ¥2,115 to pay'])
            ->fillForm(['supplier' => $this->supplier()->id])
            ->assertSchemaStateSet(["amounts.{$one->id}" => '705', "amounts.{$two->id}" => '1,410'])
            ->fillForm(["amounts.{$two->id}" => '705', 'cost' => '296,000', 'cost_in' => 'IQD'])->callMountedAction();
        $page->assertDispatched('erp-changed');

        $payments = SupplierPayment::query()->orderBy('id')->get();
        $this->assertSame([[$one->id, '705.0000', '100.0000'], [$two->id, '705.0000', '100.0000']],
            $payments->map(fn (SupplierPayment $payment) => [$payment->deal_purchase_id, $payment->amount, $payment->actual_cost_base])->all());
        $this->assertSame(1, $payments->pluck('reference')->unique()->count());

        // from the order: only that one, and the rate can be typed instead
        $this->press('paid', ['deal' => $two->deal_id, 'purchase' => $two->id], ['cost' => '7', 'cost_in' => 'rate']);
        $this->assertSame(['705.0000', '100.7143'], [($last = SupplierPayment::query()->latest('id')->first())->amount, $last->actual_cost_base]);

        $this->assertRefused($this->open('paid', ['deal' => $one->deal_id, 'purchase' => $one->id])->assertSchemaStateSet(["amounts.{$one->id}" => null]), 'Type the amount');
    }

    #[Test]
    public function a_payment_to_a_supplier_is_corrected_or_deleted(): void
    {
        $deal = $this->exampleOrder();
        $payment = SupplierPayment::query()->orderBy('id')->first();
        $about = ['deal' => $deal->id, 'payment' => $payment->id];

        $this->open('paid', $about)->assertSchemaStateSet(["amounts.{$payment->deal_purchase_id}" => '3,525', 'cost' => '510', 'cost_in' => 'USD', 'method' => 'exchange']);
        $this->press('paid', $about, ['cost' => '505', 'method' => 'alipay']);
        $this->assertSame(['505.0000', 'alipay', 539.0], [$payment->fresh()->actual_cost_base, $payment->fresh()->method, Profit::of($deal->fresh())->profit->toFloat()]);

        $this->open('paid', $about)->callMountedAction(['delete' => true])->assertNotified('Payment deleted');
        $this->assertSoftDeleted($payment);
    }

    #[Test]
    public function delivery_inside_china_and_a_suppliers_discount(): void
    {
        $deal = $this->exampleOrder();
        $purchase = $deal->purchases()->orderBy('id')->first();
        $about = ['deal' => $deal->id, 'purchase' => $purchase->id];
        $costs = fn () => Profit::of($deal->fresh());

        $this->press('insideChina', $about, ['amount' => '70.5']);
        $this->assertSame([10.0, 1], [$costs()->insideChina->toFloat(), $purchase->costs()->count()]);
        $this->open('insideChina', $about)->assertSchemaStateSet(['amount' => '70.5', 'currency' => 'CNY']);
        $this->press('insideChina', $about, ['amount' => '141']);
        $this->assertSame([20.0, 1], [$costs()->insideChina->toFloat(), $purchase->costs()->count()]);
        $this->press('insideChina', $about, ['amount' => '']);
        $this->assertSame(0, $purchase->costs()->count());

        $this->press('supplierDiscount', $about, ['discount' => '10%']);
        $this->assertSame(50.0, $costs()->supplierDiscount->toFloat());
        $this->open('supplierDiscount', $about)->assertSchemaStateSet(['discount' => '10%']);
        $this->press('supplierDiscount', $about, ['discount' => '141']);
        $this->assertSame([20.0, 0.0], [$costs()->supplierDiscount->toFloat(), (float) $purchase->fresh()->discount_percent]);
        $this->press('supplierDiscount', $about, ['discount' => '']);
        $this->assertSame(0.0, $costs()->supplierDiscount->toFloat());
    }

    // ------------------------------------------------------ other costs

    #[Test]
    public function a_cost_of_an_order_comes_off_its_profit(): void
    {
        $deal = $this->exampleOrder();

        $this->open('cost', ['deal' => $deal->id])->assertMountedActionModalSee('Delivery in Kurdistan')->assertMountedActionModalDontSee('Salaries')
            ->callMountedAction()->assertHasFormErrors(['kind' => 'required', 'amount' => 'required']);
        $this->press('cost', ['deal' => $deal->id], ['kind' => 'CUSTOMS', 'amount' => '14,800', 'currency' => 'IQD']);

        $cost = Expense::query()->sole();
        $this->assertSame([$deal->id, 'Customs', '14800.0000', '10.0000', 'paid'], [$cost->deal_id, $cost->description, $cost->amount, $cost->base_amount, $cost->status]);
        $this->assertSame(524.0, Profit::of($deal->fresh())->profit->toFloat());

        $about = ['deal' => $deal->id, 'cost' => $cost->id];
        $this->open('cost', $about)->assertSchemaStateSet(['kind' => 'CUSTOMS', 'amount' => '14,800', 'currency' => 'IQD', 'rate' => '1,480', 'description' => null]);
        $this->press('cost', $about, ['kind' => 'OTHER', 'description' => 'Boxes', 'amount' => '20', 'currency' => 'USD']);
        $this->assertSame(['Boxes', '20.0000', 1], [$cost->fresh()->description, $cost->fresh()->base_amount, Expense::query()->count()]);

        $this->open('cost', $about)->callMountedAction(['delete' => true])->assertNotified('Cost deleted');
        $this->assertSame(534.0, Profit::of($deal->fresh())->profit->toFloat());
    }

    #[Test]
    public function an_expense_of_the_business_belongs_to_no_order_unless_one_is_picked(): void
    {
        $deal = $this->order();

        $this->press('cost', [], ['kind' => 'OFFICE', 'amount' => '300']);
        $this->press('cost', [], ['kind' => 'CUSTOMS', 'amount' => '50', 'order' => $deal->id]);
        $this->assertSame([[null, 'Office & Rent'], [$deal->id, 'Customs']], Expense::query()->orderBy('id')->get()->map(fn (Expense $cost) => [$cost->deal_id, $cost->description])->all());
        $this->assertSame(1, Deal::query()->count());
    }
}
