<?php

namespace Tests\Feature\NewErp;

use App\Erp\OrderSheet;
use App\Erp\Pages\Paper;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

class QuickPaperTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function charge(Deal $deal, string $mode): DealCharge
    {
        return $deal->charges()->whereRelation('consignment', 'mode', $mode)->sole();
    }

    #[Test]
    public function one_press_makes_the_invoice_when_there_is_nothing_to_ask(): void
    {
        $deal = $this->order();
        $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);

        $page = $this->open('invoice', ['deal' => $deal->id]);
        $this->assertAsksNothing($page);
        $invoice = CustomerInvoice::query()->sole();
        $page->assertNotified("Invoice {$invoice->number} made")->assertRedirect(Paper::at($invoice));
        $this->assertSame(['goods', 100.0], [$invoice->type, (float) $invoice->total]);
    }

    #[Test]
    public function it_asks_whether_the_delivery_goes_on_it_too(): void
    {
        $deal = $this->exampleOrder();
        [$air, $sea] = [$this->charge($deal, 'air_no_battery'), $this->charge($deal, 'sea')];

        $this->open('invoice', ['deal' => $deal->id])->assertSchemaStateSet(['charges' => []])
            ->assertFormFieldExists('charges', checkFieldUsing: fn (CheckboxList $field) => $field->getOptions() === [$air->id => 'Delivery: Crystals, $80', $sea->id => 'Delivery: Fabric, $120']);
        $this->press('invoice', ['deal' => $deal->id], ['charges' => [$air->id]]);

        $this->assertSame(1380.0, (float) CustomerInvoice::query()->sole()->total);
        $this->assertSame([$sea->id], InvoiceWriter::unbilled($deal->fresh())->modelKeys());
    }

    #[Test]
    public function it_says_which_items_have_no_price(): void
    {
        $deal = $this->order();
        $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);
        $chair = $this->item($deal, ['description' => 'Chair', 'unit_price' => 0]);
        $this->item($deal, ['description' => 'Lamp again', 'unit_price' => 0, 'resent_for_id' => $chair->id]);

        $this->open('invoice', ['deal' => $deal->id])->assertMountedActionModalSee(['Chair has no price', 'Make it anyway'])->assertMountedActionModalDontSee('Lamp')
            ->callMountedAction(['show' => true])->assertDispatched('erp-show', items: [$chair->id]);
        $this->assertSame(0, CustomerInvoice::query()->count());

        $this->press('invoice', ['deal' => $deal->id]);
        $this->assertSame(1, CustomerInvoice::query()->count());
    }

    #[Test]
    public function a_delivery_gets_its_own_invoice_later(): void
    {
        $deal = $this->exampleOrder();
        $goods = app(InvoiceWriter::class)->make($deal);

        $this->assertAsksNothing($this->open('invoice', ['deal' => $deal->id, 'charge' => $this->charge($deal, 'sea')->id]));
        $this->assertSame(['shipping', 120.0], [($sea = $deal->invoices()->latest('id')->first())->type, (float) $sea->total]);

        $this->press('invoice', ['deal' => $deal->id, 'charge' => 'all']);
        $this->assertSame([1300.0, 120.0, 80.0], $deal->invoices()->orderBy('id')->pluck('total')->map(floatval(...))->all());
        $this->assertSame((float) $goods->total, (float) $goods->fresh()->total);
    }

    #[Test]
    public function the_changed_order_goes_on_the_same_invoice(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);
        $invoice = app(InvoiceWriter::class)->sent(app(InvoiceWriter::class)->make($deal));
        app(OrderWriter::class)->saveItem($lamp, ['unit_price' => '130']);

        $page = $this->open('updateInvoice', ['deal' => $deal->id, 'invoice' => $invoice->id])->assertNotified("Invoice {$invoice->number} updated, the old one is kept")->assertRedirect(Paper::at($invoice));
        $this->assertAsksNothing($page);
        $this->assertSame([130.0, 2, 1], [(float) $invoice->fresh()->total, $invoice->fresh()->version, $invoice->versions()->count()]);

        // with nothing left on it there is no paper to look at
        app(OrderWriter::class)->remove($lamp->fresh());
        $this->open('updateInvoice', ['deal' => $deal->id, 'invoice' => $invoice->id])->assertNotified("Invoice {$invoice->number} withdrawn, nothing is left on it")
            ->assertNoRedirect()->assertDispatched('erp-changed');
    }

    #[Test]
    public function an_invoice_is_withdrawn_and_put_back(): void
    {
        $deal = $this->exampleOrder();
        $invoice = app(InvoiceWriter::class)->make($deal);
        app(PaymentWriter::class)->receive($deal->customer, 500, 'USD', dealId: $deal->id, settle: true);

        $this->assertAsksNothing($this->press('withdraw', ['deal' => $deal->id, 'invoice' => $invoice->id]));
        $this->assertSame(['cancelled', 0.0], [$invoice->fresh()->status, (float) $invoice->fresh()->left()->amount]);

        $this->press('withdraw', ['deal' => $deal->id, 'invoice' => $invoice->id, 'back' => true])->assertNotified("Invoice {$invoice->number} counts again");
        $this->assertSame([false, 800.0], [$invoice->fresh()->status === 'cancelled', (float) $invoice->fresh()->left()->amount]);

        $this->press('withdraw', ['deal' => $deal->id, 'invoice' => $invoice->id]);
        $this->pressUndo();
        $this->assertNotSame('cancelled', $invoice->fresh()->status);
    }

    #[Test]
    public function what_is_on_another_invoice_by_now_is_not_billed_twice(): void
    {
        $deal = $this->exampleOrder();
        [$air, $sea] = [$this->charge($deal, 'air_no_battery'), $this->charge($deal, 'sea')];
        $writer = app(InvoiceWriter::class);
        $writer->withdraw($first = $writer->make($deal, [$air->id]));
        $delivery = $writer->makeForCharges($deal->fresh(), [$air->id]);
        $back = fn (CustomerInvoice $invoice) => $this->open('withdraw', ['deal' => $deal->id, 'invoice' => $invoice->id, 'back' => true]);

        $back($first)->assertNotified("Invoice {$delivery->number} has this now. Withdraw that one first");
        $writer->withdraw($delivery);
        $second = $writer->make($deal->fresh());
        $back($first)->assertNotified("Invoice {$second->number} has this now. Withdraw that one first");
        $this->assertSame('cancelled', $first->fresh()->status);

        // another delivery on it is no reason
        $back($delivery)->assertNotified("Invoice {$delivery->number} counts again");
        $this->assertNotNull($sea);
    }

    #[Test]
    public function a_billed_delivery_whose_cost_changed_may_stay_as_billed(): void
    {
        $deal = $this->exampleOrder();
        $charge = $this->charge($deal, 'sea');
        app(ConsignmentWriter::class)->charge($deal, $charge->consignment, 'delivery', 'cost_plus_percent', '25');
        $invoice = app(InvoiceWriter::class)->makeForCharges($deal->fresh(), [$charge->id]);
        $changed = fn () => array_map(fn (array $paper) => array_intersect_key($paper, ['was' => 1, 'now' => 1, 'keep' => 1]), OrderSheet::of($deal->fresh())['changed']);
        $this->assertSame([], $changed());

        app(ConsignmentWriter::class)->bill($charge->consignment, '100', real: true);
        $this->assertSame([['was' => '$112.50', 'now' => '$125', 'keep' => true]], $changed());

        $this->press('leaveAsBilled', ['deal' => $deal->id, 'invoice' => $invoice->id]);
        $this->assertSame(['typed', 112.5], [$charge->fresh()->method, (float) $charge->fresh()->amount]);
        $this->assertSame([], $changed());

        // a change of the goods is no delivery: there is nothing to leave
        $goods = app(InvoiceWriter::class)->make($deal->fresh());
        app(OrderWriter::class)->saveItem($deal->lines()->first(), ['unit_price' => '9']);
        $this->assertSame([false], array_column($changed(), 'keep'));
        $this->assertNotNull($goods);
    }

    #[Test]
    public function a_price_offer_holds_what_the_client_will_pay(): void
    {
        $deal = $this->exampleOrder(['commission_percent' => 10, 'commission_hidden' => true]);

        $this->open('offer', ['deal' => $deal->id])->assertSchemaStateSet(['charges' => $deal->charges()->orderBy('id')->pluck('id')->all()]);
        $made = $this->press('offer', ['deal' => $deal->id]);
        $made->assertRedirect(Paper::at($offer = $deal->quotations()->sole()));
        $this->assertSame([1630.0, 4, 8.8], [(float) $offer->total, $offer->lines()->count(), (float) $offer->lines()->first()->unit_price]);
        $this->assertSame('not sent yet', OrderSheet::of($deal->fresh())['papers'][0]['state']);

        // a new one takes the place of the old one
        $this->press('offer', ['deal' => $deal->id], ['charges' => []]);
        $this->assertSame([['draft', 1430.0], ['superseded', 1630.0]], $deal->quotations()->get()->map(fn ($offer) => [$offer->status, (float) $offer->total])->all());
    }

    #[Test]
    public function they_said_yes(): void
    {
        $deal = $this->order();
        $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);
        $this->assertAsksNothing($this->open('offer', ['deal' => $deal->id]));
        $offer = $deal->quotations()->sole();
        $this->assertFalse(Profit::of($deal->fresh())->counts);

        $this->press('accepted', ['deal' => $deal->id, 'offer' => $offer->id])->assertNotified('Client A accepted the offer');
        $this->assertSame(['approved', 'Client A', true], [$offer->fresh()->status, $offer->fresh()->approved_by_name, Profit::of($deal->fresh())->counts]);

        // pressed by mistake
        $this->press('accepted', ['deal' => $deal->id, 'offer' => $offer->id, 'back' => true]);
        $this->assertSame(['draft', null, false], [$offer->fresh()->status, $offer->fresh()->approved_by_name, Profit::of($deal->fresh())->counts]);
    }
}
