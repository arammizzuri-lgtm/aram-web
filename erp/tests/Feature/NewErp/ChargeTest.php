<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Deleted;
use App\Erp\Pages\Order;
use App\Erp\Pages\Orders;
use App\Erp\Pages\Paper;
use App\Erp\Reminders;
use App\Erp\Report;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\Expense;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaperSheet;
use App\Services\Deals\PaymentWriter;
use App\Services\Reporting\BusinessMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** A service the owner charges for: it comes off the balance at once, with an invoice that can be sent or left. */
class ChargeTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 12:00');
        $this->signIn();
    }

    private function charge(array $typed = []): DealCharge
    {
        $this->press('charge', ['client' => $this->client()->id], $typed + ['service' => 'design', 'amount' => '100', 'currency' => 'USD']);

        return DealCharge::latest('id')->firstOrFail();
    }

    private function owes(): string
    {
        return CustomerAccount::words(app(CustomerAccount::class)->owes($this->client()));
    }

    private function profit(): float
    {
        return app(BusinessMetrics::class)->profit(Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'))->toFloat();
    }

    #[Test]
    public function it_comes_off_the_balance_at_once_with_an_invoice(): void
    {
        app(PaymentWriter::class)->receive($this->client(), '250', 'USD', paidAt: '2026-11-01');

        $charge = $this->charge();

        $this->assertSame('$150 credit', $this->owes());
        $invoice = CustomerInvoice::sole();
        $this->assertSame(['service', 100.0, 'Design work', null], [$invoice->type, (float) $invoice->total, $invoice->lines->sole()->description, $invoice->sent_at]);
        $this->assertTrue($invoice->isPaid(), 'their credit pays it');
        $this->assertSame(100.0, $this->profit());
        $this->assertTrue($charge->deal->is_service);
        $this->assertNull(PaperSheet::of($invoice->fresh())['order'], 'no number of an order nobody made');
    }

    #[Test]
    public function what_it_costs_comes_off_the_profit(): void
    {
        $this->charge(['service' => 'own', 'own' => 'Interior photos', 'amount' => '148,000', 'currency' => 'IQD', 'rate' => '1480', 'cost' => '30', 'cost_currency' => 'USD', 'date' => '2026-10-20']);

        $this->assertSame('148,000 IQD', $this->owes());
        $this->assertSame(70.0, $this->profit());
        $this->assertSame('Interior photos', CustomerInvoice::sole()->lines->sole()->description);
        $this->assertSame('2026-10-20', CustomerInvoice::sole()->invoice_date->toDateString());
        $this->assertSame('2026-10-20', Deal::sole()->deal_date->toDateString(), 'the profit counts in the month of the charge');
    }

    #[Test]
    public function on_an_order_it_is_in_the_profit_of_that_order(): void
    {
        $deal = $this->exampleOrder();

        $this->charge(['order' => $deal->id, 'amount' => '50', 'cost' => '20', 'cost_currency' => 'USD']);

        $this->assertSame(1, Deal::count());
        $this->assertSame(534.0 + 30, round($this->profit(), 2));
        $this->assertSame('$50', $this->owes());
        $invoice = app(InvoiceWriter::class)->make($deal->fresh());
        $this->assertSame(['goods', 1300.0], [$invoice->type, (float) $invoice->total], 'the goods still get their own invoice');
    }

    #[Test]
    public function an_order_in_the_other_currency_is_said_before_saving(): void
    {
        $deal = $this->order(['sell_currency' => 'IQD']);
        $page = $this->open('charge', ['client' => $this->client()->id])
            ->fillForm(['service' => 'design', 'order' => $deal->id])->assertSchemaStateSet(['currency' => 'IQD']);
        $page->fillForm(['amount' => '50', 'currency' => 'USD']);

        $this->assertRefused($page, 'This order is in dinars. Type the amount in dinars too');
        $this->assertSame(0, DealCharge::count());
    }

    #[Test]
    public function nothing_and_an_order_of_another_client_are_refused(): void
    {
        $this->assertRefused($this->open('charge', ['client' => $this->client()->id])->fillForm(['service' => 'design', 'amount' => '0', 'currency' => 'USD']), 'Type the amount');
        $other = $this->order(['customer_id' => $this->client('Client B')->id]);
        $this->open('charge', ['client' => $this->client()->id])->fillForm(['service' => 'design', 'amount' => '5', 'currency' => 'USD', 'order' => $other->id])
            ->callMountedAction()->assertHasFormErrors(['order']);
        $this->assertSame(0, CustomerInvoice::count());
    }

    #[Test]
    public function it_is_changed_under_the_same_invoice(): void
    {
        $charge = $this->charge(['cost' => '10', 'cost_currency' => 'USD']);
        $number = CustomerInvoice::sole()->number;

        $this->open('charge', ['charge' => $charge->id])->assertSchemaStateSet(['service' => 'design', 'amount' => '100', 'cost' => '10']);
        $this->press('charge', ['charge' => $charge->id], ['service' => 'travel', 'amount' => '120', 'cost' => '']);

        $invoice = CustomerInvoice::sole();
        $this->assertSame([$number, 120.0, 'Travel and guiding'], [$invoice->number, (float) $invoice->total, $invoice->lines->sole()->description]);
        $this->assertSame([120.0, 0], [$this->profit(), Expense::count()]);
        $this->assertSame('$120', $this->owes());
    }

    #[Test]
    public function deleting_it_takes_everything_back_and_undo_brings_it_all_again(): void
    {
        $charge = $this->charge(['cost' => '10', 'cost_currency' => 'USD']);

        $this->press('charge', ['charge' => $charge->id, 'delete' => true]);
        $this->assertSame(['Nothing', 0.0, 0], [$this->owes(), $this->profit(), Expense::count()]);

        $this->pressUndo('Design work deleted');
        $this->assertSame(['$100', 90.0, 1], [$this->owes(), $this->profit(), Expense::count()]);
        $this->assertSame('issued', CustomerInvoice::sole()->status);
    }

    #[Test]
    public function the_deleted_page_shows_it_once_and_brings_it_back(): void
    {
        $charge = $this->charge(['cost' => '10', 'cost_currency' => 'USD']);
        $this->press('charge', ['charge' => $charge->id, 'delete' => true]);

        $rows = Livewire::test(Deleted::class)->viewData('rows');
        $this->assertSame([['Design work', 'Service, Client A', '$100']], array_map(fn (array $row) => [$row['name'], $row['says'], $row['amount']], $rows));

        $this->press(...$rows[0]['opens']);
        $this->assertSame(['$100', 90.0], [$this->owes(), $this->profit()]);
    }

    #[Test]
    public function without_an_order_it_is_in_no_list_of_orders(): void
    {
        $charge = $this->charge();
        $deal = $charge->deal;

        $this->assertSame([], Livewire::test(Orders::class)->set('show', 'all')->viewData('rows'));
        $this->assertSame([], Livewire::test(Orders::class)->set('q', 'Client A')->viewData('rows'));
        $this->assertCount(0, Reminders::all(), 'it can be sent or left');
        $this->assertCount(0, Finished::ids());
        $report = Report::of(Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->assertSame([0, 100.0], [$report->sum()['orders'], $report->sum()['profit']->toFloat()]);
        $client = $report->table('clients')['rows'][0]['cells'];
        $this->assertSame([0, 100.0], [$client['orders'], $client['profit']->toFloat()]);
        $this->assertSame(['Services' => 100.0], array_filter(array_map(fn ($money) => $money->toFloat(), $report->sum()['parts']['pays'])));
        $this->get(Order::getUrl(['deal' => $deal->id], panel: 'new'))->assertRedirect(Paper::at(CustomerInvoice::sole()));
        $this->get(Paper::at(CustomerInvoice::sole()))->assertOk()->assertSee('Change the charge');
    }

    #[Test]
    public function before_saving_it_says_what_it_earns_and_leaves(): void
    {
        app(PaymentWriter::class)->receive($this->client(), '250', 'USD', paidAt: '2026-11-01');

        $this->open('charge', ['client' => $this->client()->id])->fillForm(['service' => 'design', 'amount' => '100', 'cost' => '30'])
            ->assertMountedActionModalSee('You earn $70 on it. Then: Client A has $150 credit');
        $this->assertSame([0, 0], [DealCharge::count(), Deal::count()], 'only tried out');
    }

    #[Test]
    public function an_unsent_one_on_an_order_does_not_remind(): void
    {
        $this->charge(['order' => $this->order()->id]);

        $this->assertNotContains('not sent yet', Reminders::all()->pluck('says'));
    }
}
