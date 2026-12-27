<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class InvoiceUpdateTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function writer(): InvoiceWriter
    {
        return app(InvoiceWriter::class);
    }

    private function differs(CustomerInvoice $invoice): bool
    {
        return $this->writer()->differs($invoice->fresh());
    }

    public function test_one_press_makes_one_invoice_also_when_pressed_twice(): void
    {
        $this->travelTo('2026-12-26 22:30:00');
        $deal = $this->exampleOrder();
        $first = $this->writer()->make($deal);
        $second = $this->writer()->make($deal->fresh());

        $this->assertSame([$first->id, 1], [$second->id, CustomerInvoice::count()]);
        $this->assertSame(['1300.0000', '1300.0000', 'goods', 'issued', 1, null, '2026-12-27'], [
            $second->total, $second->total_base, $second->type, $second->status, $second->version, $second->sent_at, $second->invoice_date->toDateString(),
        ]);
        $this->assertSame([['Crystals', '100.0000', '8.0000', '800.0000'], ['Fabric', '100.0000', '5.0000', '500.0000']],
            $second->lines->map(fn ($l) => [$l->description, $l->quantity, $l->unit_price, $l->line_total])->all());
        $this->assertFalse($this->differs($second));
    }

    public function test_the_order_grows_and_the_same_invoice_grows_with_it(): void
    {
        $this->travelTo('2026-11-01 09:00:00');
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);
        $this->writer()->sent($invoice);

        $this->travelTo('2026-11-20 09:00:00');
        app(OrderWriter::class)->add($deal->fresh(), ['description' => 'Glue', 'quantity' => '3', 'unit_price' => '20']);
        $this->assertTrue($this->differs($invoice));

        $updated = $this->writer()->update($invoice->fresh());
        $this->assertSame([$invoice->number, '2026-11-01', '2026-11-20', 2, '1360.0000'], [
            $updated->number, $updated->invoice_date->toDateString(), $updated->updated_on->toDateString(), $updated->version, $updated->total,
        ]);
        $this->assertFalse($this->differs($updated));

        $old = $updated->versions()->sole();
        $this->assertSame([1, '1300.0000', ['Crystals', 'Fabric']], [$old->version, $old->total, array_column($old->snapshot['lines'], 'description')]);

        // nothing new: no third version
        $this->assertSame(2, $this->writer()->update($updated)->version);
    }

    public function test_an_invoice_nobody_got_yet_just_changes(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);
        app(OrderWriter::class)->add($deal->fresh(), ['description' => 'Glue', 'unit_price' => '20']);
        $updated = $this->writer()->make($deal->fresh());

        $this->assertSame([$invoice->id, 1, null, '1320.0000', 0], [$updated->id, $updated->version, $updated->updated_on, $updated->total, $updated->versions()->count()]);
    }

    public function test_a_photo_a_note_a_kurdish_name_and_an_unbilled_delivery_are_no_change(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);
        $deal->lines()->first()->update(['photo_path' => 'deal-photos/new.jpg', 'description_ku' => 'کریستاڵ']);
        app(OrderWriter::class)->save($deal->fresh(), ['internal_notes' => 'call them']);
        $this->assertFalse($this->differs($invoice));

        app(OrderWriter::class)->split($deal->lines()->first(), '40');
        $this->assertFalse($this->differs($invoice));

        $deal->lines()->first()->update(['description' => 'Crystal beads']);
        $this->assertTrue($this->differs($invoice));
    }

    public function test_money_too_much_after_an_update_is_the_clients_credit(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);
        $payment = app(PaymentWriter::class)->receive($deal->customer, 1300, 'USD', settle: true);
        $this->assertSame('paid', $invoice->fresh()->status);

        app(OrderWriter::class)->save($deal->fresh(), ['discount' => '100']);
        $this->writer()->update($invoice->fresh());
        $this->assertSame(['100.0000', '0.0000'], [$payment->fresh('allocations')->left()->amount, $invoice->fresh('allocations')->left()->amount]);

        // it grows again: the credit goes back into it
        app(OrderWriter::class)->save($deal->fresh(), ['discount' => '']);
        $this->writer()->update($invoice->fresh());
        $this->assertSame(['0.0000', '0.0000'], [$payment->fresh('allocations')->left()->amount, $invoice->fresh('allocations')->left()->amount]);
    }

    public function test_a_delivery_on_the_goods_invoice_or_on_one_of_its_own(): void
    {
        $deal = $this->exampleOrder();
        [$air, $sea] = $deal->charges()->pluck('id')->all();
        $goods = $this->writer()->make($deal, [$air]);
        $this->assertSame(['1380.0000', 'goods', ['Crystals', 'Fabric', 'Delivery: Crystals']], [$goods->total, $goods->type, $goods->lines->pluck('description')->all()]);

        $delivery = $this->writer()->makeForCharges($deal->fresh(), [$air, $sea]);
        $this->assertSame(['120.0000', 'shipping', 1], [$delivery->total, $delivery->type, $delivery->lines->count()]);
        $this->assertSame($delivery->id, $this->writer()->makeForCharges($deal->fresh(), [$sea])->id);

        // updating the goods later keeps the delivery that is on it
        app(OrderWriter::class)->add($deal->fresh(), ['description' => 'Glue', 'unit_price' => '20']);
        $this->assertSame('1400.0000', $this->writer()->make($deal->fresh())->total);
        $this->assertSame('1520.0000', Profit::of($deal->fresh())->clientPays->amount);
        $this->assertSame(2, CustomerInvoice::count());
    }

    public function test_two_deliveries_on_one_new_invoice(): void
    {
        $deal = $this->exampleOrder();
        $this->writer()->make($deal);
        $both = $this->writer()->makeForCharges($deal->fresh(), $deal->charges()->pluck('id')->all());
        $this->assertSame(['200.0000', 2], [$both->total, $both->lines->count()]);
    }

    public function test_a_billed_delivery_whose_cost_changed_can_be_updated_or_left(): void
    {
        $deal = $this->exampleOrder();
        $charge = $deal->charges()->first();
        $charge->update(['method' => 'cost_plus_percent', 'method_value' => 25]);
        $this->sync($deal);
        $invoice = $this->writer()->makeForCharges($deal->fresh(), [$charge->id]);
        $this->assertSame('75.0000', $invoice->total);

        app(ConsignmentWriter::class)->bill(Consignment::first(), '80', 'USD', real: true);
        $this->assertTrue($this->differs($invoice));

        $charge->refresh()->keepAs($invoice->lines()->first()->line_total);
        $this->assertFalse($this->differs($invoice));
        $this->assertSame('75.0000', $charge->fresh()->amount);
    }

    public function test_commission_on_a_line_or_inside_the_prices_and_the_paper_adds_up(): void
    {
        $deal = $this->exampleOrder(['commission_percent' => 5]);
        $invoice = $this->writer()->make($this->sync($deal));
        $this->assertSame(['1365.0000', 'Service & handling', '65.0000'], [$invoice->total, $invoice->lines->last()->description, $invoice->lines->last()->line_total]);

        app(OrderWriter::class)->save($deal->fresh(), ['commission_hidden' => true]);
        $invoice = $this->writer()->make($deal->fresh());
        $this->assertSame([2, '8.4000', '5.2500', '1365.0000'], [$invoice->lines->count(), $invoice->lines[0]->unit_price, $invoice->lines[1]->unit_price, $invoice->total]);
        $this->assertSame('1565.0000', Profit::of($deal->fresh())->clientPays->amount);
    }

    public function test_money_back_is_a_minus_line_on_the_paper(): void
    {
        $deal = $this->exampleOrder();
        $deal->adjustments()->create(['side' => 'client', 'deal_line_id' => $deal->lines()->first()->id, 'amount' => 20, 'currency' => 'USD', 'happened_on' => '2026-11-20', 'reason' => 'Two broken']);
        $invoice = $this->writer()->make($deal->fresh());
        $this->assertSame(['1280.0000', 'Money back: Two broken', '-20.0000'], [$invoice->total, $invoice->lines->last()->description, $invoice->lines->last()->line_total]);
    }

    public function test_an_order_with_the_old_kind_of_invoice_is_not_called_changed_by_a_rounding(): void
    {
        $deal = $this->order();
        $line = $this->item($deal, ['quantity' => 3, 'unit_price' => 1.1155]);
        $invoice = $deal->invoices()->create(['customer_id' => $deal->customer_id, 'number' => 'CI-1', 'type' => 'goods', 'status' => 'issued', 'currency' => 'USD',
            'subtotal' => 3.3465, 'total' => 3.3465, 'total_base' => 3.3465, 'invoice_date' => '2026-10-02']);
        $invoice->lines()->create(['deal_line_id' => $line->id, 'description' => 'Lamp', 'quantity' => 3, 'unit' => 'pcs', 'unit_price' => 1.1155, 'line_total' => 3.3465]);
        $this->assertFalse($this->differs($invoice));
    }

    public function test_an_invoice_paid_in_two_goes_can_be_withdrawn(): void
    {
        $deal = $this->order();
        $this->item($deal, ['unit_price' => 100]);
        $invoice = $this->writer()->make($this->sync($deal));
        foreach ([30, 20] as $amount) {
            app(PaymentWriter::class)->receive($this->client(), $amount, 'USD', settle: true);
        }
        $this->assertSame('$50.00', $invoice->fresh()->left()->display());

        $this->writer()->withdraw($invoice->fresh());

        $this->assertSame('$50 credit', CustomerAccount::words(app(CustomerAccount::class)->owes($this->client())));
    }

    public function test_an_invoice_can_be_withdrawn_with_money_on_it(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal, $deal->charges()->pluck('id')->all());
        $payment = app(PaymentWriter::class)->receive($deal->customer, 500, 'USD', settle: true);

        $this->writer()->withdraw($invoice->fresh(), 'Wrong client');
        $this->assertSame(['cancelled', '500.0000'], [$invoice->fresh()->status, $payment->fresh('allocations')->left()->amount]);
        $this->assertSame('1500.0000', Profit::of(Deal::first())->clientPays->amount);

        // the deliveries can be billed again
        $this->assertSame('200.0000', $this->writer()->makeForCharges($deal->fresh(), $deal->charges()->pluck('id')->all())->total);
    }
}
