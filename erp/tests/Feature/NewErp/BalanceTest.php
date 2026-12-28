<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Clients;
use App\Models\DealCharge;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** What the page of a client says about their money: the balance, and what was earned with them. And who stands on top. */
class BalanceTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 12:00');
        $this->signIn();
    }

    private function page(string $client = 'Client A'): Testable
    {
        return Livewire::test(Client::class, ['customer' => $this->client($client)->fresh()]);
    }

    /** @return list<list<mixed>> */
    private function balance(): array
    {
        return array_map(fn (array $one) => [$one['sum'], $one['is'], array_column($one['bars'], 'amount', 'name')], $this->page()->viewData('balance'));
    }

    #[Test]
    public function paid_less_invoiced_is_the_balance(): void
    {
        $this->assertSame([['$0', 'even', []]], $this->balance(), 'nothing happened yet');

        app(PaymentWriter::class)->receive($this->client(), '500', 'USD', paidAt: '2026-11-01');
        $this->assertSame([['$500', 'credit', ['They paid' => '$500', 'You invoiced' => '$0']]], $this->balance());

        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal);
        $this->assertSame([['−$800', 'owed', ['They paid' => '$500', 'You invoiced' => '$1,300']]], $this->balance());
        $this->page()->assertSee('They owe you');
    }

    #[Test]
    public function dollars_and_dinars_stand_by_themselves(): void
    {
        app(PaymentWriter::class)->receive($this->client(), '500', 'USD', paidAt: '2026-11-01');
        $this->press('charge', ['client' => $this->client()->id], ['service' => 'design', 'amount' => '150000', 'currency' => 'IQD', 'rate' => '1500']);

        // the credit pays the dinars at the rate of the day
        $this->assertSame([['$400', 'credit', ['They paid' => '$400', 'You invoiced' => '$0']], ['0 IQD', 'even', ['They paid' => '150,000 IQD', 'You invoiced' => '150,000 IQD']]], $this->balance());
    }

    #[Test]
    public function what_they_owed_before_the_erp_is_in_it(): void
    {
        $this->client()->update(['opening_balance' => 40]);

        $this->assertSame([['−$40', 'owed', ['They paid' => '$0', 'You invoiced' => '$0', 'From before' => '$40']]], $this->balance());
    }

    #[Test]
    public function what_is_ordered_and_not_invoiced_stands_below(): void
    {
        $deal = $this->exampleOrder();
        $this->assertSame('$1,500', $this->page()->viewData('ordered'));

        app(InvoiceWriter::class)->make($deal);
        $this->assertSame('$200', $this->page()->viewData('ordered'), 'the deliveries');

        $offer = $this->order();
        $this->item($offer, ['unit_price' => 70]);
        $this->sync($offer);
        $this->assertSame('$200', $this->page()->viewData('ordered'), 'an offer nobody answered is no order yet');
    }

    #[Test]
    public function the_profit_with_them_lists_orders_and_services(): void
    {
        $this->assertNull($this->page()->viewData('profit'));
        $deal = $this->exampleOrder();
        $this->press('charge', ['client' => $this->client()->id], ['service' => 'design', 'amount' => '100', 'currency' => 'USD', 'cost' => '134']);

        $profit = $this->page()->viewData('profit');
        $this->assertSame(['$500', '31%'], [$profit['sum'], $profit['percent']]);
        $this->assertSame([['Design work', '−$34', true, 6.4], [$deal->number, '$534', false, 100.0]], array_map(fn (array $row) => [$row['name'], $row['amount'], $row['loss'], $row['width']], $profit['rows']));
        $this->assertSame(['charge', ['charge' => DealCharge::latest('id')->value('id')]], $profit['rows'][0]['opens']);
        $this->page()->assertSee('My profit with them');
    }

    #[Test]
    public function a_long_list_shows_the_newest_and_all_on_a_press(): void
    {
        foreach (range(1, 10) as $i) {
            $this->press('charge', ['client' => $this->client()->id], ['service' => 'design', 'amount' => (string) $i, 'currency' => 'USD']);
        }

        $page = $this->page()->assertSee('Show all 10');
        $this->assertCount(8, $page->viewData('profit')['rows']);
        $this->assertCount(10, $page->call('showProfit')->viewData('profit')['rows']);
    }

    #[Test]
    public function an_order_opens_its_invoices_as_a_pdf(): void
    {
        $deal = $this->exampleOrder();
        $this->assertSame([], $this->page()->assertDontSee('PDF')->viewData('orders')[0]['pdfs'], 'no invoice yet');

        $gone = app(InvoiceWriter::class)->make($deal);
        app(InvoiceWriter::class)->withdraw($gone, 'Wrong');
        $invoice = app(InvoiceWriter::class)->make($deal->fresh());

        $address = "/erp/papers/invoice/{$invoice->id}?pdf=1";
        $this->assertSame([['name' => 'Invoice PDF', 'number' => $invoice->number, 'url' => $address]], $this->page()->viewData('orders')[0]['pdfs'], 'not the withdrawn one');
        $this->page()->assertSeeHtml('href="'.$address.'" target="_blank"');
        $this->get($address)->assertOk();
    }

    #[Test]
    public function the_list_of_clients_starts_with_who_orders_and_who_earns_most(): void
    {
        $this->exampleOrder(['customer_id' => $this->client('Big')->id]);
        foreach ([1, 2] as $_) {
            $deal = $this->order(['customer_id' => $this->client('Often')->id]);
            $this->item($deal, ['unit_price' => 10, 'bought_at' => '2026-10-02']);
            $this->sync($deal);
        }
        $this->client('Nothing yet');

        $page = Livewire::test(Clients::class);
        $top = $page->viewData('top');
        $this->assertSame([['Often', '2 orders'], ['Big', '1 order']], array_map(fn (array $row) => [$row['name'], $row['amount']], $top['Most orders']));
        $this->assertSame([['Big', '$534'], ['Often', '$20']], array_map(fn (array $row) => [$row['name'], $row['amount']], $top['Most profit']));
        $this->assertSame([], $page->set('q', 'Big')->viewData('top'), 'not while looking for somebody');
    }
}
