<?php

namespace Tests\Feature\NewErp;

use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealLine;
use App\Models\SupplierPayment;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

class QuickProblemTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function profit(Deal $deal): float
    {
        return round(Profit::of($deal->fresh())->profit->toFloat(), 2);
    }

    private function owes(Deal $deal): string
    {
        return CustomerAccount::words(app(CustomerAccount::class)->owes($deal->customer));
    }

    #[Test]
    public function money_back_to_the_client_corrects_the_invoice(): void
    {
        $deal = $this->exampleOrder();
        $fabric = $deal->lines()->where('description', 'Fabric')->sole();
        $invoice = app(InvoiceWriter::class)->sent(app(InvoiceWriter::class)->make($deal));

        $this->open('problem', ['deal' => $deal->id, 'line' => $fabric->id])
            ->assertMountedActionModalSee('Something is wrong with Fabric')->assertFormFieldIsHidden('client_amount')
            ->fillForm(['client' => true, 'client_amount' => '20'])->assertFormFieldIsVisible('client_amount')
            ->assertMountedActionModalSee('Your profit on this order: $534 now, $514 after this');
        $this->press('problem', ['deal' => $deal->id, 'line' => $fabric->id], ['reason' => '4 m have a stain', 'client' => true, 'client_amount' => '20', 'client_how' => 'off']);

        $this->assertSame([1280.0, 2, 1], [(float) $invoice->fresh()->total, $invoice->fresh()->version, $invoice->versions()->count()]);
        $this->assertSame('Money back: 4 m have a stain', $invoice->lines()->get()->last()->description);
        $this->assertSame(['$1,280', 514.0, 0], [$this->owes($deal), $this->profit($deal), CustomerPayment::query()->count()]);
    }

    #[Test]
    public function paid_back_leaves_nothing_owed_either_way(): void
    {
        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal);
        app(PaymentWriter::class)->receive($deal->customer, 1300, 'USD', dealId: $deal->id, settle: true);

        $this->press('problem', ['deal' => $deal->id], ['client' => true, 'client_amount' => '20', 'client_how' => 'paid']);

        $refund = CustomerPayment::query()->where('direction', 'refund')->sole();
        $this->assertSame([-20.0, $deal->id, 'Nothing', 514.0], [(float) $refund->amount, $refund->deal_id, $this->owes($deal), $this->profit($deal)]);
    }

    #[Test]
    public function the_supplier_gives_money(): void
    {
        $deal = $this->exampleOrder();
        $line = $deal->lines()->where('description', 'Fabric')->with('purchase')->sole();
        $owed = fn () => $line->purchase->fresh()->owed()->toFloat();
        $this->assertSame(0.0, $owed());

        $this->press('problem', ['deal' => $deal->id, 'line' => $line->id], ['supplier' => true, 'supplier_amount' => '50', 'supplier_currency' => 'CNY', 'supplier_how' => 'off']);
        $this->assertSame([-50.0, 541.09], [$owed(), $this->profit($deal)]);

        $this->press('problem', ['deal' => $deal->id, 'line' => $line->id], ['supplier' => true, 'supplier_amount' => '50', 'supplier_how' => 'paid']);
        $this->assertSame([-50.0, 548.18, -50.0], [$owed(), $this->profit($deal), (float) SupplierPayment::query()->latest('id')->first()->amount]);
    }

    #[Test]
    public function it_gets_sent_again(): void
    {
        $deal = $this->exampleOrder();
        $invoice = app(InvoiceWriter::class)->make($deal);
        $fabric = $deal->lines()->where('description', 'Fabric')->sole();

        $this->press('problem', ['deal' => $deal->id, 'line' => $fabric->id], ['again' => true, 'quantity' => '4', 'cost' => '21.15']);

        $again = DealLine::query()->where('resent_for_id', $fabric->id)->sole();
        $this->assertSame(['Fabric', 'm', 4.0, 0.0, 21.15, $fabric->supplier_id, null], [$again->description, $again->unit, (float) $again->quantity,
            (float) $again->unit_price, (float) $again->unit_cost, $again->supplier_id, $again->consignment_id]);
        $this->assertFalse(app(InvoiceWriter::class)->differs($invoice->fresh()));
        $this->assertSame(522.0, $this->profit($deal));

        // the supplier pays for it: a cost of 0 is a real cost
        $this->press('problem', ['deal' => $deal->id, 'line' => $fabric->id], ['again' => true, 'quantity' => '1']);
        $this->assertTrue((bool) DealLine::query()->latest('id')->first()->costs_nothing);
    }

    #[Test]
    public function what_it_asks_depends_on_what_is_wrong_with(): void
    {
        $deal = $this->exampleOrder();
        $crystals = $deal->lines()->where('description', 'Crystals')->sole();

        // the whole order: the client can get money back; whose goods, and what to send again, needs an item
        $page = $this->open('problem', ['deal' => $deal->id])->assertFormFieldIsVisible('client')->assertFormFieldIsHidden('supplier')->assertFormFieldIsHidden('again');
        $page->fillForm(['line' => $crystals->id])->assertFormFieldIsVisible('supplier')->assertFormFieldIsVisible('again');

        $this->assertRefused($this->open('problem', ['deal' => $deal->id]), 'Tick what happens now');
        $this->open('problem', ['deal' => $deal->id])->fillForm(['client' => true])->callMountedAction()->assertHasFormErrors(['client_amount' => 'required']);
    }

    #[Test]
    public function a_problem_can_be_corrected_and_taken_away(): void
    {
        $deal = $this->exampleOrder();
        $invoice = app(InvoiceWriter::class)->make($deal);
        $this->press('problem', ['deal' => $deal->id], ['reason' => 'Late', 'client' => true, 'client_amount' => '20']);
        $about = ['deal' => $deal->id, 'problem' => DealAdjustment::query()->sole()->id];

        $this->open('problem', $about)->assertSchemaStateSet(['amount' => '20', 'reason' => 'Late'])->assertFormFieldDoesNotExist('client');
        $this->press('problem', $about, ['amount' => '35', 'reason' => 'Very late']);
        $this->assertSame([1265.0, 499.0, 'Very late'], [(float) $invoice->fresh()->total, $this->profit($deal), DealAdjustment::query()->sole()->reason]);

        $this->open('problem', $about)->callMountedAction(['delete' => true])->assertDispatched('erp-changed');
        $this->assertSame([1300.0, 534.0, 0], [(float) $invoice->fresh()->total, $this->profit($deal), DealAdjustment::query()->count()]);

        $this->assertAsksNothing($this->open('problem', ['back' => true] + $about));
        $this->assertSame([1265.0, 499.0, 1], [(float) $invoice->fresh()->total, $this->profit($deal), DealAdjustment::query()->count()]);
    }
}
