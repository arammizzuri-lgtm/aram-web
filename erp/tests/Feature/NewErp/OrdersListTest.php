<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Orders;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Services\Deals\Finished;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\SupplierPaymentWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** The list of orders: four buttons, a search, and when an order counts as finished. */
class OrdersListTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
    }

    /** One lamp for $20 that cost ¥70.50: handed over and on an invoice, nobody has paid yet. */
    private function handedOver(string $client, string $item = 'Lamp'): Deal
    {
        $deal = $this->order(['customer_id' => $this->client($client)->id]);
        $this->item($deal, ['description' => $item, 'unit_cost' => 70.5, 'unit_price' => 20, 'supplier_id' => $this->supplier()->id,
            'bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10', 'handed_over_at' => '2026-10-30']);
        app(InvoiceWriter::class)->make($this->sync($deal));

        return $deal->fresh();
    }

    private function paySupplier(Deal $deal): void
    {
        app(SupplierPaymentWriter::class)->pay($this->supplier(), [$deal->purchases()->value('id') => '70.5'], 'CNY', paidAt: '2026-10-02');
    }

    private function clientPays(Deal $deal, string $amount = '20'): void
    {
        app(PaymentWriter::class)->receive($deal->customer, $amount, 'USD', null, '2026-10-31', dealId: $deal->id, settle: true);
    }

    private function isFinished(Deal $deal): bool
    {
        return Finished::ids()->contains($deal->id);
    }

    /** @return list<string> the clients in the list, as they stand there */
    private function clients(Testable $page): array
    {
        return array_column($page->viewData('rows'), 'client');
    }

    #[Test]
    public function an_order_finishes_by_itself_when_nothing_is_open(): void
    {
        $deal = $this->handedOver('Client A');
        $this->assertFalse($this->isFinished($deal));

        $this->clientPays($deal);
        $this->assertFalse($this->isFinished($deal), 'the supplier is not paid yet');

        $this->paySupplier($deal);
        $this->assertTrue($this->isFinished($deal));

        // the price is changed: the invoice says something else now
        $deal->lines()->first()->update(['unit_price' => 25]);
        $this->assertFalse($this->isFinished($deal));
        $deal->lines()->first()->update(['unit_price' => 20]);

        // something is still to be billed
        $charge = $deal->charges()->create(['kind' => 'handling', 'label' => 'Handling', 'method' => 'typed', 'amount' => 5, 'amount_base' => 5]);
        $this->assertFalse($this->isFinished($deal));
        $charge->delete();

        // one more item
        app(OrderWriter::class)->add($deal->fresh(), ['description' => 'Chair']);
        $this->assertFalse($this->isFinished($deal));
    }

    #[Test]
    public function finish_can_be_pressed_earlier_and_a_cancelled_order_is_not_finished(): void
    {
        [$early, $gone] = [$this->handedOver('Client A'), $this->handedOver('Client B')];
        app(OrderWriter::class)->finish($early);
        app(OrderWriter::class)->finish($gone);
        app(OrderWriter::class)->cancel($gone->fresh());

        $this->assertSame([$early->id], Finished::ids()->all());
    }

    #[Test]
    public function four_buttons(): void
    {
        $this->item($this->order(['customer_id' => $this->client('Just started')->id]));
        $this->handedOver('Not paid');
        $done = $this->handedOver('Done');
        $this->clientPays($done);
        $this->paySupplier($done);
        app(OrderWriter::class)->finish($this->handedOver('Closed, still owes'));
        app(OrderWriter::class)->cancel($this->handedOver('Cancelled'));

        $page = Livewire::test(Orders::class);
        $this->assertSame(['Not paid', 'Just started'], $this->clients($page));
        $this->assertSame(['Closed, still owes', 'Not paid'], $this->clients($page->set('show', 'owed')));
        $this->assertSame(['Closed, still owes', 'Done'], $this->clients($page->set('show', 'finished')));
        $this->assertSame(['Cancelled', 'Closed, still owes', 'Done', 'Not paid', 'Just started'], $this->clients($page->set('show', 'all')));
        $this->assertSame(['open' => 2, 'owed' => 2, 'finished' => 2, 'all' => 5], $page->viewData('counts'));
        $this->assertSame(['Cancelled', 'Finished', 'Finished', null, null], array_column($page->viewData('rows'), 'state'));
        $this->assertSame(['', '$20', 'Paid', '$20', 'No invoice yet'], array_column($page->viewData('rows'), 'left'));

        $this->assertSame(['Not paid', 'Just started'], $this->clients($page->set('show', 'something else')));

        $done->payments()->get()->each->delete();
        $this->assertContains('Done', $this->clients($page->set('show', 'owed')));
    }

    #[Test]
    public function a_row_says_what_the_order_page_says(): void
    {
        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal);
        app(PaymentWriter::class)->receive($deal->customer, '1000', 'USD', null, '2026-10-05', dealId: $deal->id);
        $sheet = $this->getJson("/erp/new/orders/{$deal->id}/sheet")->json();

        [$row] = Livewire::test(Orders::class)->viewData('rows');

        $this->assertSame([$sheet['client'], $sheet['number'], $sheet['left'], $sheet['profit'], $sheet['final']],
            [$row['client'], $row['number'], $row['left'], $row['profit'], $row['final']]);
        $this->assertSame(['$300', '$534', true], [$row['left'], $row['profit'], $row['owes']]);
        $this->assertSame([['on_the_way', '1 on the way'], ['arrived', '1 arrived']], $row['goods']);
        $this->assertStringEndsWith("/erp/new/orders/{$deal->id}", $row['url']);

        $this->travelTo('2026-12-26 12:00');
        $this->assertSame('1 Oct', Livewire::test(Orders::class)->viewData('rows')[0]['date']);
        $this->travelTo('2026-12-31 22:00');   // already the new year in Kurdistan
        $this->assertSame('1 Oct 2026', Livewire::test(Orders::class)->viewData('rows')[0]['date']);
    }

    #[Test]
    public function what_is_left_to_pay_in_words(): void
    {
        $this->order(['customer_id' => $this->client('No invoice')->id]);
        $early = $this->order(['customer_id' => $this->client('Paid before the invoice')->id]);
        $this->clientPays($early, '100');
        $this->clientPays($this->handedOver('Paid'));

        $left = array_column(Livewire::test(Orders::class)->viewData('rows'), 'left', 'client');

        $this->assertSame(['Paid' => 'Paid', 'Paid before the invoice' => '$100 paid before the invoice', 'No invoice' => 'No invoice yet'], $left);
    }

    #[Test]
    public function the_search_finds_a_client_a_number_or_an_item_in_all_orders(): void
    {
        $done = $this->handedOver('Azad', 'Wall lamp');
        app(OrderWriter::class)->finish($done);
        $chair = $this->order(['customer_id' => $this->client('Client B')->id]);
        $this->item($chair, ['description' => 'Office chair', 'description_ku' => 'کورسی']);

        $page = Livewire::test(Orders::class);
        foreach (['aza' => 'Azad', 'wall' => 'Azad', 'lamp azad' => 'Azad', $done->number => 'Azad', CustomerInvoice::first()->number => 'Azad',
            'CHAIR' => 'Client B', 'کورسی' => 'Client B'] as $typed => $client) {
            $this->assertSame([$client], $this->clients($page->set('q', $typed)), $typed);
        }

        $this->assertSame('all', $page->get('show'));
        $this->assertSame([], $this->clients($page->set('show', 'open')->set('q', 'wall')));
        $this->assertSame(['Client B'], $this->clients($page->set('q', '')));
        $this->assertSame('open', $page->get('show'));
        $page->set('q', 'nothing like it')->assertSee('Nothing found');
    }

    #[Test]
    public function a_long_list_comes_in_parts_and_asks_the_database_no_more_for_it(): void
    {
        $this->handedOver('Client 0');
        $few = $this->questions(fn () => Livewire::test(Orders::class));

        foreach (range(1, 29) as $n) {
            $this->handedOver("Client {$n}");
        }
        $many = $this->questions(function () use (&$page): void {
            $page = Livewire::test(Orders::class);
        });

        $this->assertSame($few, $many);
        $this->assertCount(25, $page->viewData('rows'));
        $page->assertSee('Show more');
        $this->assertCount(30, $page->call('more')->viewData('rows'));
        $page->assertDontSee('Show more');
    }

    private function questions(callable $do): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $do();

        return count(DB::getQueryLog());
    }

    #[Test]
    public function the_page_opens_also_with_nothing_in_it(): void
    {
        $this->get('/erp/new/orders')->assertOk()->assertSee('No orders yet');
        $this->handedOver('Client A');
        $this->get('/erp/new/orders')->assertOk()->assertSee('Client A')->assertSee('1 handed over');
        $this->get('/erp/new/orders?show=finished')->assertOk()->assertDontSee('Client A');
    }
}
