<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Customers\ClientDoor;
use App\Services\Customers\ClientPage;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\ProblemWriter;
use App\Services\Deals\QuotationWriter;
use App\Services\Deals\ServiceWriter;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\ItemPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** What a client sees on their private page: what went out to them, where the goods are, what is left. */
class ClientPageTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    /** @return array<string, mixed> */
    private function page(?Customer $client = null, string $language = 'en'): array
    {
        return ClientPage::of(ClientDoor::open(($client ?? $this->client())->fresh()), $language);
    }

    private function bill(Deal $deal, array $charges = []): CustomerInvoice
    {
        return app(InvoiceWriter::class)->make($deal->fresh(), $charges);
    }

    private function send(CustomerInvoice $invoice): CustomerInvoice
    {
        return app(InvoiceWriter::class)->sent($invoice);
    }

    /** The example of the design, billed and sent. */
    private function sentOrder(array $more = []): Deal
    {
        $this->send($this->bill($deal = $this->exampleOrder($more)));

        return $deal->fresh();
    }

    /** One lamp. */
    private function lamp(array $order = [], array $item = []): Deal
    {
        $this->item($deal = $this->order($order), $item + ['unit_price' => 10]);

        return $this->sync($deal);
    }

    private function offer(Deal $deal): Quotation
    {
        return app(QuotationWriter::class)->build($deal->fresh());
    }

    private function pays(string $amount, string $currency = 'USD', ?float $rate = null, string $on = '2026-11-10'): void
    {
        app(PaymentWriter::class)->receive($this->client(), $amount, $currency, $rate, $on, settle: true);
    }

    /** @return list<list<mixed>> */
    private function items(array $page, int $order = 0): array
    {
        return array_map(fn (array $item) => [$item['name'], $item['step'], $item['at'], $item['of']], $page['orders'][$order]['items']);
    }

    // ------------------------------------------------- which orders and papers

    #[Test]
    public function an_order_stands_there_once_a_paper_went_out(): void
    {
        $invoice = $this->bill($deal = $this->exampleOrder());
        $this->assertSame([[], [], [], []], [$this->page()['orders'], $this->page()['offers'], $this->page()['earlier'], $this->page()['payments']]);

        $this->send($invoice);

        $page = $this->page();
        $this->assertSame([$deal->number], array_column($page['orders'], 'number'));
        $this->assertSame([['Crystals', 'Arrived', 4, 5], ['Fabric', 'On the way', 3, 5]], $this->items($page));
        $this->assertSame(['100 pcs', '100 m'], array_column($page['orders'][0]['items'], 'quantity'));
        $this->assertSame([["Invoice {$invoice->number}", '$1,300', 'Left to pay $1,300']], array_map(fn (array $paper) => [$paper['name'], $paper['total'], $paper['says']], $page['orders'][0]['papers']));
    }

    #[Test]
    public function drafts_and_what_is_refused_replaced_or_withdrawn_do_not_stand_there(): void
    {
        $deal = $this->exampleOrder();
        $first = $this->offer($deal);
        $this->assertSame([], $this->page()['offers'], 'a draft');

        app(QuotationWriter::class)->sent($first);
        $this->assertSame([$first->id], array_column($this->page()['offers'], 'id'));

        $second = $this->offer($deal);
        $this->assertSame([], $this->page()['offers'], 'replaced, and the new one is not sent yet');
        app(QuotationWriter::class)->sent($second);
        $this->assertSame([$second->id], array_column($this->page()['offers'], 'id'));

        app(QuotationWriter::class)->reject($second->fresh());
        $this->assertSame([], $this->page()['offers'], 'refused');

        $invoice = $this->send($this->bill($deal));
        $this->assertCount(1, $this->page()['orders']);
        app(InvoiceWriter::class)->withdraw($invoice);
        $this->assertSame([[], []], [$this->page()['orders'], $this->page()['left']], 'withdrawn');
    }

    /** What is charged is in their balance at once, so the page says what for, never what it cost. */
    #[Test]
    public function a_service_stands_there_as_soon_as_it_is_charged(): void
    {
        $this->signIn();
        $this->pays('250');
        app(ServiceWriter::class)->save($this->client(), ['service' => 'design', 'amount' => '100', 'currency' => 'USD', 'cost' => '33', 'cost_currency' => 'USD', 'date' => '2026-11-12']);

        $page = $this->page();
        $this->assertSame([[], ['$150'], []], [$page['left'], $page['credit'], $page['orders']]);
        $this->assertSame([['Design work', '$100', '12 Nov 2026', 'Paid']], array_map(fn (array $row) => [$row['name'], $row['total'], $row['date'], $row['says']], $page['services']));
        $this->assertSame('کاری دیزاین', $this->page(language: 'ckb')['services'][0]['name']);
        $this->assertStringNotContainsString('33', json_encode(array_diff_key($page['services'][0], ['url' => 1])));
        $this->assertCount(0, ClientPage::unsent($this->client()));
    }

    /** It loses its "sent" until it goes out again, but they had it, and they should not see it disappear. */
    #[Test]
    public function an_invoice_changed_after_sending_stays_and_is_as_it_is_now(): void
    {
        $deal = $this->sentOrder();
        app(OrderWriter::class)->saveItem($deal->lines()->first(), ['unit_price' => '9']);
        $invoice = app(InvoiceWriter::class)->update($deal->invoices()->first());

        $this->assertNull($invoice->sent_at);
        $page = $this->page();
        $this->assertSame(['$1,400', ['$1,400']], [$page['orders'][0]['papers'][0]['total'], $page['left']]);
    }

    #[Test]
    public function an_open_offer_shows_no_items_before_the_yes(): void
    {
        $offer = app(QuotationWriter::class)->sent($this->offer($deal = $this->exampleOrder()));

        $page = $this->page();
        $this->assertSame([], $page['orders']);
        $this->assertSame([], $page['left']);
        $this->assertSame([[$offer->id, "Price offer {$offer->number}", $deal->number, '$1,300']], array_map(fn (array $open) => [$open['id'], $open['name'], $open['order'], $open['total']], $page['offers']));

        app(QuotationWriter::class)->approve($offer->fresh(), 'Client A');

        $page = $this->page();
        $this->assertSame([], $page['offers']);
        $this->assertSame(['Crystals', 'Fabric'], array_column($page['orders'][0]['items'], 'name'));
        $this->assertSame([["Price offer {$offer->number}", 'Accepted']], array_map(fn (array $paper) => [$paper['name'], $paper['says']], $page['orders'][0]['papers']));
    }

    #[Test]
    public function the_invoice_for_the_goods_is_the_answer_to_an_offer_before_it(): void
    {
        $offer = app(QuotationWriter::class)->sent($this->offer($deal = $this->exampleOrder()));
        $invoice = $this->bill($deal);
        $this->assertCount(1, $this->page()['offers'], 'they have not got the invoice yet');

        $this->send($invoice);
        $this->assertSame([], $this->page()['offers']);
        $this->assertSame(["Invoice {$invoice->number}"], array_column($this->page()['orders'][0]['papers'], 'name'));

        // one that comes later, for more goods, waits for its own answer
        $this->travel(1)->hours();
        app(QuotationWriter::class)->sent($this->offer($deal));
        $this->assertCount(1, $this->page()['offers']);
        $this->assertNotNull($offer);
    }

    #[Test]
    public function a_cancelled_order_is_gone_except_for_what_still_counts(): void
    {
        $deal = $this->sentOrder();
        app(OrderWriter::class)->cancel($deal);
        $this->assertSame([[], [], []], [$this->page()['orders'], $this->page()['earlier'], $this->page()['left']]);

        app(InvoiceWriter::class)->putBack($deal->invoices()->first());
        app(InvoiceWriter::class)->sent($deal->invoices()->first());
        $page = $this->page();
        $this->assertSame([true, [], 1], [$page['orders'][0]['cancelled'], $page['orders'][0]['items'], count($page['orders'][0]['papers'])]);
        $this->assertSame(['$1,300'], $page['left']);
    }

    #[Test]
    public function what_is_done_stands_under_earlier(): void
    {
        $deal = $this->doneOrder();
        $client = $deal->customer;
        $this->send($deal->invoices()->first());
        $this->assertSame([[], [$deal->number]], [$this->page($client)['orders'], array_column($this->page($client)['earlier'], 'number')]);
        $this->assertSame('Paid', $this->page($client)['earlier'][0]['papers'][0]['says']);

        // a new offer brings it back in sight, and so does something left to pay
        $this->travel(1)->hours();
        $offer = app(QuotationWriter::class)->sent($this->offer($deal->fresh()));
        $this->assertCount(1, $this->page($client)['orders']);
        app(QuotationWriter::class)->reject($offer);
        $this->assertCount(1, $this->page($client)['earlier']);

        $client->payments()->first()->delete();
        $this->assertSame([[$deal->number], []], [array_column($this->page($client)['orders'], 'number'), $this->page($client)['earlier']]);
    }

    #[Test]
    public function the_newest_order_comes_first(): void
    {
        [$new, $old] = [$this->lamp(['deal_date' => '2026-11-01']), $this->lamp(['deal_date' => '2026-09-01'])];
        $this->send($this->bill($new));
        $this->send($this->bill($old));

        $this->assertSame([$new->number, $old->number], array_column($this->page()['orders'], 'number'));
    }

    #[Test]
    public function an_order_of_somebody_else_never(): void
    {
        $this->sentOrder(['customer_id' => $this->client('Client B')->id]);
        app(QuotationWriter::class)->sent($this->offer($this->lamp(['customer_id' => $this->client('Client B')->id])));

        $page = $this->page();
        $this->assertSame([[], [], [], [], []], [$page['orders'], $page['offers'], $page['earlier'], $page['left'], $page['payments']]);
    }

    // ------------------------------------------------- where the goods are

    #[Test]
    public function every_item_says_where_it_is(): void
    {
        $this->send($this->bill($deal = $this->lamp()));
        $line = $deal->lines()->first();

        foreach (['to_buy' => ['Will be ordered', 0], 'bought' => ['Ordered', 1], 'in_china' => ['In China', 2], 'on_the_way' => ['On the way', 3], 'arrived' => ['Arrived', 4], 'handed_over' => ['Handed over', 5]] as $step => $shown) {
            ItemSteps::move(collect([$line]), $step);
            $page = $this->page();
            // handed over and not paid: it stays in sight
            $this->assertSame([['Lamp', ...$shown, 5]], $this->items($page), $step);
        }
    }

    #[Test]
    public function their_own_cargo_has_three_steps(): void
    {
        $this->send($this->bill($deal = $this->lamp()));
        $line = $deal->lines()->first();
        $cargo = app(ConsignmentWriter::class)->open(['arranged_by' => 'client', 'cargo_name' => 'SECRET Cargo']);
        app(ConsignmentWriter::class)->put($cargo, collect([$line]), inChina: true);

        $this->assertSame([['Lamp', 'In China', 2, 3]], $this->items($this->page()));
        ItemSteps::move(collect([$line]), 'handed_over');
        $this->assertSame([['Lamp', 'Given to your cargo', 3, 3]], $this->items($this->page()));
    }

    #[Test]
    public function the_parts_of_a_split_item_stand_apart(): void
    {
        $this->send($this->bill($deal = $this->lamp(item: ['quantity' => 10])));
        $line = $deal->lines()->first();
        $part = app(OrderWriter::class)->split($line, '4');
        ItemSteps::move(collect([$part]), 'in_china');

        $this->assertSame([['Lamp', 'Will be ordered', 0, 5], ['Lamp', 'In China', 2, 5]], $this->items($this->page()));
        $this->assertSame(['6 pcs', '4 pcs'], array_column($this->page()['orders'][0]['items'], 'quantity'));

        // whichever part is named on the paper
        $line->delete();
        $this->assertSame([['Lamp', 'In China', 2, 5]], $this->items($this->page()));
    }

    #[Test]
    public function an_item_sent_again_is_there_and_says_so(): void
    {
        $deal = $this->sentOrder();
        $again = app(ProblemWriter::class)->sendAgain($deal->lines()->first(), '3', '0');
        $twice = app(ProblemWriter::class)->sendAgain($again, '1', '0');

        $items = collect($this->page()['orders'][0]['items']);
        $this->assertSame([['Crystals', '100 pcs', false], ['Fabric', '100 m', false], ['Crystals', '3 pcs', true], ['Crystals', '1 pcs', true]],
            $items->map(fn (array $item) => [$item['name'], $item['quantity'], $item['again']])->all());
        $this->assertNotNull($twice);
    }

    #[Test]
    public function an_item_added_later_waits_for_its_paper(): void
    {
        $deal = $this->sentOrder();
        $this->item($deal, ['description' => 'Not agreed yet', 'unit_price' => 7]);

        $this->assertSame(['Crystals', 'Fabric'], array_column($this->page()['orders'][0]['items'], 'name'));
        app(InvoiceWriter::class)->update($deal->invoices()->first());
        $this->assertSame(['Crystals', 'Fabric', 'Not agreed yet'], array_column($this->page()['orders'][0]['items'], 'name'));
    }

    #[Test]
    public function an_item_with_only_a_photo_is_called_by_its_place(): void
    {
        $this->send($this->bill($this->lamp(item: ['description' => '', 'photo_path' => 'deal-photos/abc.jpg'])));

        $item = $this->page()['orders'][0]['items'][0];
        $this->assertSame('Item 1', $item['name']);
        $this->assertSame("/erp/c/{$this->client()->page_token}/photo/small/abc.jpg", $item['photo']);
        $this->assertSame('کاڵا 1', $this->page(language: 'ckb')['orders'][0]['items'][0]['name']);
    }

    // ------------------------------------------------- the money

    #[Test]
    public function what_is_left_is_counted_from_what_they_can_see(): void
    {
        $this->send($this->bill($this->lamp(item: ['unit_price' => 100])));
        $hidden = $this->bill($this->lamp(item: ['unit_price' => 80]));
        $this->pays('150');

        // $50 of it lies on an invoice they have not got: for them it is still their money
        $page = $this->page();
        $this->assertSame([[], ['$50']], [$page['left'], $page['credit']]);
        $this->send($hidden);
        $page = $this->page();
        $this->assertSame([['$30'], []], [$page['left'], $page['credit']]);
    }

    #[Test]
    public function payments_stand_there_with_what_they_counted_for(): void
    {
        $this->send($this->bill($this->lamp(item: ['unit_price' => 500])));
        $this->pays('100');
        $this->pays('148000', 'IQD', 1480, '2026-11-12');
        app(PaymentWriter::class)->refund($this->client(), '30', 'USD', paidAt: '2026-11-14');

        $this->assertSame([
            ['14 Nov 2026', '$30', null, true],
            ['12 Nov 2026', '148,000 IQD', '$100', false],
            ['10 Nov 2026', '$100', null, false],
        ], array_map(fn (array $payment) => [$payment['date'], $payment['amount'], $payment['counted'], $payment['back']], $this->page()['payments']));
    }

    #[Test]
    public function what_they_owed_before_the_first_order_is_said(): void
    {
        $this->assertNull($this->page()['before']);
        $this->client()->update(['opening_balance' => 25.5]);
        $this->assertSame(['$25.50', ['$25.50']], [$this->page()['before'], $this->page()['left']]);

        // an invoice is no debt from before
        $this->client()->update(['opening_balance' => 0]);
        $this->sentOrder();
        $this->assertSame([null, ['$1,300']], [$this->page()['before'], $this->page()['left']]);
    }

    // ------------------------------------------------- language, and what never shows

    #[Test]
    public function in_kurdish_with_the_kurdish_names(): void
    {
        $client = $this->client('Client A', ['name_ku' => 'کاروان']);
        $deal = $this->exampleOrder(['sell_currency' => 'USD']);
        $deal->lines()->where('description', 'Fabric')->update(['description_ku' => 'قوماش']);
        $invoice = $this->send($this->bill($deal));

        $page = $this->page($client, 'ckb');
        $this->assertSame('کاروان', $page['name']);
        $this->assertSame([['Crystals', 'گەیشتووە', 4, 5], ['قوماش', 'لە ڕێگایە', 3, 5]], $this->items($page));
        $this->assertSame(['100 دانە', '100 مەتر'], array_column($page['orders'][0]['items'], 'quantity'));
        $this->assertSame(["پسوڵە {$invoice->number}", "\u{2066}\$1,300\u{2069}"], [$page['orders'][0]['papers'][0]['name'], $page['orders'][0]['papers'][0]['total']]);
    }

    #[Test]
    public function it_holds_words_and_never_a_model(): void
    {
        $this->sentOrder();
        app(QuotationWriter::class)->sent($this->offer($this->lamp()));
        $this->pays('100');

        $page = $this->page();
        $this->assertEqualsCanonicalizing(['name', 'left', 'credit', 'before', 'offers', 'orders', 'services', 'earlier', 'payments'], array_keys($page));
        array_walk_recursive($page, fn (mixed $word, string|int $key) => $this->assertTrue($word === null || is_scalar($word), (string) $key));
        // whoever adds something to an item asks first whether a client may see it
        $this->assertEqualsCanonicalizing(['name', 'quantity', 'photo', 'again', 'step', 'at', 'of'], array_keys($page['orders'][0]['items'][0]));
        $this->assertEqualsCanonicalizing(['number', 'cancelled', 'items', 'papers'], array_keys($page['orders'][0]));
        $this->assertEqualsCanonicalizing(['name', 'date', 'total', 'says', 'url'], array_keys($page['orders'][0]['papers'][0]));
        $this->assertEqualsCanonicalizing(['id', 'name', 'order', 'date', 'total', 'url'], array_keys($page['offers'][0]));
        $this->assertEqualsCanonicalizing(['date', 'amount', 'counted', 'back'], array_keys($page['payments'][0]));
    }

    /** Everything that is only the owner's, typed into every box there is, and none of it comes out. */
    #[Test]
    public function nothing_on_it_is_only_for_me(): void
    {
        $this->company();
        $deal = $this->exampleOrder(['internal_notes' => 'SECRET-NOTE', 'commission_percent' => 10, 'commission_hidden' => true]);
        $deal->lines()->update(['source_url' => 'https://detail.1688.com/secret', 'ready_days' => 77, 'description_zh' => '水晶', 'markup_percent' => 61]);
        Consignment::query()->update(['notes' => 'SECRET-CARGO', 'expected_days' => 73, 'cargo_name' => 'SECRET-LINE', 'shipped_at' => '2026-10-13', 'arrived_at' => '2026-10-29']);
        $this->client()->update(['notes' => 'SECRET-CLIENT', 'credit_limit' => 7117]);
        $this->send($this->bill($deal, $deal->charges()->pluck('id')->all()));
        app(QuotationWriter::class)->sent($this->offer($this->lamp(['internal_notes' => 'SECRET-NOTE'], ['source_url' => 'https://detail.1688.com/secret'])));
        app(PaymentWriter::class)->receive($this->client(), '100', 'USD', paidAt: '2026-11-10', method: 'exchange', reference: 'SECRET-REF', notes: 'SECRET-PAID', settle: true);

        $paper = $this->client()->invoices()->value('id');
        foreach ([
            json_encode($this->page(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), json_encode($this->page(language: 'ckb'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $this->visit(more: '?l=en')->getContent(), $this->visit(more: '?l=ckb')->getContent(), $this->visit(more: "/invoice/{$paper}")->getContent(),
        ] as $said) {
            $said = preg_replace('/\?v=\d+/', '', str_replace($this->client()->page_token, '', $said));
            foreach (['SECRET', '1688', 'Supplier', '35.25', '21.15', '水晶', 'Air-', 'Sea-', '0012', '0007', '77', '73', '61', '510', '306', '966', '7117', 'ommission', 'rofit', 'markup', 'cost', 'exchange',
                '2 Oct', '10 Oct', '13 Oct', '29 Oct', '02/10', '10/10', '13/10', '29/10', '2026-10'] as $secret) {
                $this->assertStringNotContainsString($secret, $said, "It shows {$secret}: ".Str::excerpt($said, $secret, ['radius' => 80]));
            }
        }
    }

    // ------------------------------------------------- the page itself

    private function company(): void
    {
        $this->signIn();
        auth()->forgetUser();
    }

    /** On a phone that typed the PIN. */
    private function visit(?Customer $client = null, string $more = ''): TestResponse
    {
        Livewire::flushState();   // else a page of an earlier test makes Livewire put its script, with a random code, into this one
        $client = ClientDoor::open(($client ?? $this->client())->fresh());

        return $this->withCookie(ClientDoor::cookie($client), ClientDoor::key($client))->get(ClientDoor::address($client).$more);
    }

    #[Test]
    public function the_page_shows_the_orders_papers_payments_and_what_is_left(): void
    {
        $this->company();
        $deal = $this->sentOrder();
        $this->pays('1000');
        $offer = app(QuotationWriter::class)->sent($this->offer($this->lamp()));

        $this->visit()->assertOk()->assertSeeTextInOrder([
            'Client A', 'Left to pay', '$300',
            'Waiting for you', "Price offer {$offer->number}", '$10', 'See it', 'I accept',
            "Order {$deal->number}", 'Crystals', '100 pcs', 'Arrived', 'Fabric', '100 m', 'On the way', "Invoice {$deal->invoices()->value('number')}", '$1,300', 'Left to pay $300',
            'Payments', '10 Nov 2026', '$1,000',
            'Aram Mizuri Sourcing',
        ])->assertDontSeeText('Earlier orders')->assertDontSeeText('Nothing left to pay');
    }

    #[Test]
    public function a_page_with_nothing_on_it_yet_says_so(): void
    {
        $this->company();
        $this->visit()->assertOk()->assertSeeText('Your orders will be here')->assertDontSeeText('Left to pay')->assertDontSeeText('Nothing left')->assertDontSeeText('Payments');
    }

    #[Test]
    public function with_everything_paid_it_says_that(): void
    {
        $client = $this->doneOrder()->customer;
        $this->send($client->invoices()->first());

        $this->visit($client)->assertSeeTextInOrder(['Nothing left to pay', 'Earlier orders', 'Lamp', 'Handed over', 'Paid', 'Payments', '31 Oct 2026']);
    }

    #[Test]
    public function long_lists_fold(): void
    {
        $deal = $this->order();
        foreach (range(1, 9) as $i) {
            $this->item($deal, ['description' => "Lamp {$i}", 'unit_price' => 10, 'in_china_at' => $i > 6 ? '2026-10-10' : null]);
        }
        $this->send($this->bill($this->sync($deal)));
        foreach (range(1, 7) as $i) {
            $this->pays((string) $i, on: "2026-11-0{$i}");
        }

        $page = $this->visit()->assertSeeTextInOrder(['Will be ordered 6, In China 3', 'Lamp 8', '1 more', 'Lamp 9', '7 Nov 2026', '3 Nov 2026', '2 more', '2 Nov 2026', '1 Nov 2026']);
        $this->assertSame(2, substr_count($page->getContent(), 'class="fold"'));
    }

    // ------------------------------------------------- their papers and photos

    #[Test]
    public function they_open_the_papers_that_went_out_to_them_and_no_others(): void
    {
        $this->company();
        $deal = $this->sentOrder();
        $invoice = $deal->invoices()->first();
        $offer = app(QuotationWriter::class)->sent($this->offer($this->lamp()));
        $unsent = $this->bill($this->lamp());
        $theirs = $this->send($this->bill($this->lamp(['customer_id' => $this->client('Client B')->id])));
        $page = ClientDoor::address(ClientDoor::open($this->client()));

        $this->visit(more: "/invoice/{$invoice->id}")->assertOk()->assertSeeTextInOrder(['Back', 'Save the PDF', 'Invoice', $invoice->number, 'Crystals', '$1,300.00'])
            ->assertDontSeeText('I accept')->assertDontSee('/erp/papers', false)->assertSee(parse_url($page, PHP_URL_PATH).'"', false);
        $this->visit(more: "/offer/{$offer->id}")->assertOk()->assertSeeTextInOrder(['Back', 'Save the PDF', 'I accept', 'Price offer', $offer->number])
            ->assertSee("?yes={$offer->id}#offer", false);

        foreach (["/invoice/{$unsent->id}", "/invoice/{$theirs->id}", '/invoice/999', '/offer/999'] as $none) {
            $this->visit(more: $none)->assertRedirect($page);
        }
        $this->visit()->assertSeeText('not valid any more');
        $this->visit()->assertDontSeeText('not valid any more');
        $this->visit(more: '/statement/1')->assertNotFound();

        // the owner's own papers have no such bar
        $this->actingAs($this->owner())->get(route('filament.new.paper', ['invoice', $invoice->id]))->assertDontSeeText('Save the PDF');
    }

    private function owner(): User
    {
        return User::query()->where('email', 'owner@test.local')->firstOrFail();
    }

    #[Test]
    public function without_the_pin_there_is_only_the_door(): void
    {
        $this->company();
        $invoice = $this->sentOrder()->invoices()->first();
        $page = ClientDoor::address(ClientDoor::open($this->client()));

        $this->get("{$page}/invoice/{$invoice->id}")->assertRedirect($page);
        $this->get($page)->assertSeeText('Enter your PIN')->assertDontSeeText($invoice->number)->assertDontSeeText('not valid any more');

        $phone = $this->visit(more: "/invoice/{$invoice->id}");
        $phone->assertOk();
        $client = $this->client();
        $old = [ClientDoor::cookie($client), ClientDoor::key($client)];
        ClientDoor::newPin($client);
        $this->withCookie(...$old)->get("{$page}/invoice/{$invoice->id}")->assertRedirect($page);
    }

    #[Test]
    public function photos_come_only_with_the_pin_and_only_their_own(): void
    {
        $this->company();
        Storage::fake(config('filament.default_filesystem_disk'));
        [$mine, $other] = [ItemPhoto::store(UploadedFile::fake()->image('a.jpg', 600, 400)), ItemPhoto::store(UploadedFile::fake()->image('b.jpg', 600, 400))];
        $this->send($this->bill($this->lamp(item: ['photo_path' => $mine])));
        $this->send($this->bill($this->lamp(['customer_id' => $this->client('Client B')->id], ['photo_path' => $other])));
        $page = $this->visit();
        $photo = '/photo/small/'.basename($mine);

        $page->assertSee($photo, false);
        $this->visit(more: $photo)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->visit(more: '/photo/small/'.basename($other))->assertNotFound();
        $this->visit(more: '/photo/small/none.jpg')->assertNotFound();
        $this->visit(more: '/photo/huge/'.basename($mine))->assertNotFound();

        // on their paper too, by the same way
        $this->visit(more: '/invoice/'.$this->client()->invoices()->value('id'))->assertSee($this->client()->page_token.$photo, false)->assertDontSee('/erp/photos', false);

        ClientDoor::newPin($client = $this->client());
        $this->get(ClientDoor::address($client).$photo)->assertNotFound();
    }
}
