<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Home;
use App\Erp\Pages\Paper;
use App\Erp\Pages\Reports;
use App\Erp\Reminders;
use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\QuotationWriter;
use App\Services\Shipping\ConsignmentWriter;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Home: what to do now, each line with the button that solves it, and the numbers under it. */
class HomeTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-04 09:00:00');
    }

    /** An order of one item for $640, from Supplier A. */
    private function lampOrder(array $item = [], string $client = 'Client A'): Deal
    {
        $deal = $this->order(['customer_id' => $this->client($client)->id]);
        $this->item($deal, $item + ['supplier_id' => $this->supplier()->id, 'quantity' => 10, 'unit_cost' => 141, 'unit_price' => 64]);

        return $this->sync($deal);
    }

    /** One that lacks nothing: bought, paid for, handed over, billed, sent and paid. */
    private function doneOrder(): Deal
    {
        $deal = $this->lampOrder(['bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10', 'handed_over_at' => '2026-11-20']);
        $this->press('paid', ['deal' => $deal->id, 'purchase' => $deal->purchases()->value('id')], ['cost' => '200']);
        app(InvoiceWriter::class)->sent(app(InvoiceWriter::class)->make($deal->fresh()));
        app(PaymentWriter::class)->receive($deal->customer, '640', 'USD', dealId: $deal->id, paysAll: true);

        return $deal->fresh();
    }

    private function delivery(string $status, string $on = '2026-11-01', array $facts = [], Deal ...$with): Consignment
    {
        $writer = app(ConsignmentWriter::class);
        $delivery = $writer->open($facts + ['mode' => 'sea', 'expected_days' => 40]);
        array_walk($with, fn (Deal $deal) => $writer->put($delivery, $deal->lines, inChina: true, on: CarbonImmutable::parse($on)));

        return $status === 'awaiting' ? $delivery->fresh() : $writer->move($delivery->fresh(), $status, CarbonImmutable::parse($on));
    }

    /** @return ?array<string, mixed> the line of this kind on Home */
    private function line(string $kind): ?array
    {
        return Reminders::all()->first(fn (array $line) => str_starts_with($line['key'], "{$kind}:"));
    }

    private function assertLine(string $kind, string $what, string $says, string $about, string $button): array
    {
        $line = $this->line($kind);
        $this->assertNotNull($line, "No line of the kind {$kind}, only ".Reminders::all()->pluck('key')->implode(', '));
        $this->assertSame([$what, $says, $about, $button], [$line['what'], $line['says'], $line['about'], $line['button']]);

        return $line;
    }

    /** Its own button makes it go away. */
    private function solve(string $kind, array $typed = []): void
    {
        $this->press(...$this->line($kind)['opens'], typed: $typed);
        $this->assertNull($this->line($kind), "Still there: {$kind}");
    }

    private function home(): Testable
    {
        return Livewire::test(Home::class);
    }

    // ───────── the twelve lines ─────────

    #[Test]
    public function a_client_accepted_the_offer(): void
    {
        $offer = app(QuotationWriter::class)->build($deal = $this->lampOrder());
        app(QuotationWriter::class)->markSent($offer);
        $this->assertNull($this->line('accepted'));

        app(QuotationWriter::class)->approve($offer, 'Client A', 'whatsapp');
        $this->assertLine('accepted', 'Client A', 'accepted the offer', "{$deal->number}, \$640", 'Make invoice');
        $this->solve('accepted');
    }

    #[Test]
    public function late_from_the_supplier(): void
    {
        $deal = $this->lampOrder(['bought_at' => '2026-11-20', 'ready_days' => 11]);
        $this->assertLine('late', 'Lamp', '3 days late', "Supplier A, Client A, {$deal->number}", "It's in China");

        // one line for the order: the item that is late longest counts, one that is on time does not
        $this->item($deal, ['description' => 'Chair', 'supplier_id' => $this->supplier('Supplier B')->id, 'bought_at' => '2026-11-20', 'ready_days' => 13]);
        $this->item($deal, ['description' => 'Table', 'supplier_id' => $this->supplier('Supplier B')->id, 'bought_at' => '2026-11-20', 'ready_days' => 14]);
        $this->sync($deal);
        $this->assertLine('late', 'Lamp and Chair', 'up to 3 days late', "Supplier A, Supplier B, Client A, {$deal->number}", "They're in China");

        $this->solve('late');
        $this->assertSame(['Lamp', 'Chair'], DealLine::query()->whereNotNull('in_china_at')->pluck('description')->all());
    }

    #[Test]
    public function a_delivery_that_is_late(): void
    {
        $delivery = $this->delivery('in_transfer', '2026-10-24', [], $this->lampOrder(), $this->lampOrder(client: 'Client B'));
        $line = $this->assertLine('delivery-late', $delivery->name(), '1 day late', 'Client A, Client B, look in the cargo app', 'Update');
        $this->assertStringEndsWith("/deliveries/{$delivery->id}", $line['url']);
        $this->solve('delivery-late', ['where' => 'arrived']);

        $this->delivery('in_transfer', '2026-10-25', [], $this->lampOrder());
        $this->assertNull($this->line('delivery-late'));
    }

    #[Test]
    public function the_order_changed_after_the_invoice(): void
    {
        $invoice = app(InvoiceWriter::class)->make($deal = $this->lampOrder());
        $this->assertNull($this->line('changed'));

        app(OrderWriter::class)->saveItem($deal->lines->first(), ['unit_price' => '70']);
        $this->assertLine('changed', "Invoice {$invoice->number}", 'says $640, now it is $700', "Client A, {$deal->number}", 'Update invoice');
        $this->solve('changed');
    }

    #[Test]
    public function the_real_cost_of_a_delivery_is_missing(): void
    {
        $delivery = $this->delivery('arrived', '2026-11-20', [], $deal = $this->lampOrder());
        $this->assertLine('cost', $delivery->name(), 'arrived, its cost is not typed yet', 'Client A', 'Type real cost');

        app(ConsignmentWriter::class)->bill($delivery, '60');
        $this->assertLine('cost', $delivery->name(), 'arrived, its cost is still a guess', 'Client A', 'Type real cost');

        // what is typed from here is the real cost, without saying so again
        $this->solve('cost', ['cost' => '75']);
        $this->assertSame([75.0, true], [(float) $delivery->fresh()->freight_amount, $delivery->fresh()->is_real_cost]);
        $this->assertSame(75.0, (float) $delivery->fresh()->deals->sole()->pivot->freight_share);

        // with two orders on it the bill is divided on its own page
        $shared = $this->delivery('arrived', '2026-11-20', [], $deal, $this->lampOrder(client: 'Client B'));
        $line = $this->assertLine('cost', $shared->name(), 'arrived, its cost is not typed yet', 'Client A, Client B', 'Type real cost');
        $this->assertSame([null, $line['url']], [$line['opens'], $line['leads']]);
    }

    #[Test]
    public function a_bill_that_is_not_divided(): void
    {
        $delivery = $this->delivery('in_transfer', '2026-11-20', [], $deal = $this->lampOrder(), $other = $this->lampOrder(client: 'Client B'));
        app(ConsignmentWriter::class)->bill($delivery, '100', real: true);
        app(ConsignmentWriter::class)->part($delivery->fresh(), $deal, '60');

        $line = $this->assertLine('divide', $delivery->name(), '$40 of the bill is not divided', 'Client A, Client B', 'Divide');
        $this->assertStringEndsWith("/deliveries/{$delivery->id}", $line['leads']);

        app(ConsignmentWriter::class)->part($delivery->fresh(), $other, '55');
        $this->assertLine('divide', $delivery->name(), 'the parts are $15 more than the bill', 'Client A, Client B', 'Divide');
        app(ConsignmentWriter::class)->part($delivery->fresh(), $other, '40');
        $this->assertNull($this->line('divide'));
    }

    #[Test]
    public function a_delivery_that_is_not_billed(): void
    {
        $delivery = $this->delivery('in_transfer', '2026-11-20', [], $deal = $this->lampOrder());
        app(ConsignmentWriter::class)->charge($deal, $delivery, 'delivery', 'typed', '120');
        $this->assertLine('unbilled', 'Delivery by sea: Lamp', 'not billed yet, $120', "Client A, {$deal->number}", 'Make invoice');

        app(ConsignmentWriter::class)->charge($deal, null, 'other', 'typed', '30', label: 'Samples');
        $this->assertLine('unbilled', '2 things', 'not billed yet, $150', "Client A, {$deal->number}", 'Make invoice');
        $this->solve('unbilled');
    }

    #[Test]
    public function goods_in_china_without_a_delivery(): void
    {
        $deal = $this->lampOrder(['bought_at' => '2026-11-20', 'in_china_at' => '2026-11-30']);
        $this->item($deal, ['description' => 'Chair', 'bought_at' => '2026-11-20']);
        $this->assertLine('loose', 'Lamp', 'in China without a delivery', "Client A, {$deal->number}", 'Put on delivery');

        // only what waits in China is ticked
        $this->solve('loose');
        $this->assertSame(['Lamp'], Consignment::query()->sole()->lines->pluck('description')->all());
    }

    #[Test]
    public function an_agreed_order_has_things_to_buy(): void
    {
        $deal = $this->lampOrder();
        $this->item($deal, ['description' => 'Chair', 'supplier_id' => $this->supplier('Supplier B')->id, 'unit_cost' => 10]);
        $this->item($deal, ['description' => 'Bag']);
        $this->sync($deal);
        $this->assertNull($this->line('to-buy'), 'Nobody agreed to anything yet');

        app(PaymentWriter::class)->receive($deal->customer, '100', 'USD', dealId: $deal->id);
        $this->assertLine('to-buy', 'Lamp', 'to buy', "Supplier A, Client A, {$deal->number}, 2 more items to buy", 'Mark as bought');

        // one supplier after the other, then what has no supplier; that asks nothing
        $this->item($deal, ['description' => 'Lamp foot', 'supplier_id' => $this->supplier()->id, 'unit_cost' => 5]);
        $this->sync($deal);
        $this->assertSame('Lamp and Lamp foot', $this->line('to-buy')['what']);
        $this->open(...$this->line('to-buy')['opens'])->callMountedAction(['later' => true]);
        $this->assertLine('to-buy', 'Chair', 'to buy', "Supplier B, Client A, {$deal->number}, 1 more item to buy", 'Mark as bought');
        $this->press(...$this->line('to-buy')['opens']);
        $this->assertLine('to-buy', 'Bag', 'to buy', "Client A, {$deal->number}", 'Mark as bought');
        $this->assertAsksNothing($this->open(...$this->line('to-buy')['opens']));
        $this->assertNull($this->line('to-buy'));
    }

    #[Test]
    public function an_invoice_that_was_never_sent(): void
    {
        $invoice = app(InvoiceWriter::class)->make($deal = $this->lampOrder());
        $line = $this->assertLine('unsent', "Invoice {$invoice->number}", 'not sent yet', "Client A, {$deal->number}, \$640", 'Send');
        $this->assertSame([null, Paper::at($invoice)], [$line['opens'], $line['leads']]);

        app(InvoiceWriter::class)->sent($invoice);
        $this->assertNull($this->line('unsent'));
    }

    #[Test]
    public function goods_that_can_be_handed_over(): void
    {
        $delivery = $this->delivery('arrived', '2026-11-20', [], $deal = $this->lampOrder());
        $this->assertLine('collect', 'Lamp', 'arrived', "Client A, {$deal->number}, {$delivery->name()}", 'Handed over');
        $this->solve('collect');

        // with their own cargo the work ends in China
        $own = $this->lampOrder(['bought_at' => '2026-11-20', 'in_china_at' => '2026-11-30'], 'Client B');
        app(ConsignmentWriter::class)->put(app(ConsignmentWriter::class)->open(['arranged_by' => 'client', 'cargo_name' => 'Bahez Cargo']), $own->lines);
        $this->assertLine('collect', 'Lamp', 'in China for their cargo', "Client B, {$own->number}, Bahez Cargo", 'Given to cargo');
        $this->solve('collect');
    }

    #[Test]
    public function a_supplier_who_is_not_fully_paid(): void
    {
        $deal = $this->lampOrder(['bought_at' => '2026-11-20']);
        $this->item($deal, ['description' => 'Chair', 'supplier_id' => $this->supplier('Supplier B')->id, 'unit_cost' => 50, 'bought_at' => '2026-11-20']);
        $this->sync($deal);

        $this->assertLine('owed', 'Supplier A', 'still gets ¥1,410', "Client A, {$deal->number}, 1 more supplier", 'Pay');
        $this->press(...$this->line('owed')['opens']);
        $this->assertLine('owed', 'Supplier B', 'still gets ¥50', "Client A, {$deal->number}", 'Pay');
        $this->solve('owed');
    }

    // ───────── when they stand there ─────────

    #[Test]
    public function what_is_late_stands_first_then_money_then_the_rest(): void
    {
        $this->lampOrder(['bought_at' => '2026-11-20', 'in_china_at' => '2026-11-30']);                                       // owed, loose
        $this->lampOrder(['bought_at' => '2026-11-28', 'ready_days' => 1], 'Client B');                                          // 5 days late, owed
        $this->delivery('in_transfer', '2026-10-15', [], $this->lampOrder(client: 'Client C'));                                  // 10 days late, owed

        $this->assertSame(['delivery-late', 'late', 'owed', 'owed', 'owed', 'loose'], Reminders::all()->map(fn (array $line) => strstr($line['key'], ':', true))->all());
        $this->assertStringStartsWith('Client A', $this->line('owed')['about']);
    }

    #[Test]
    public function finished_and_cancelled_orders_say_nothing(): void
    {
        $this->doneOrder();
        $this->assertSame([], Reminders::all()->all());

        $this->lampOrder(['bought_at' => '2026-11-20', 'ready_days' => 2]);
        $this->assertCount(2, Reminders::all());
        app(OrderWriter::class)->finish(Deal::query()->latest('id')->first());
        $this->assertSame([], Reminders::all()->all());

        $deal = $this->lampOrder(['bought_at' => '2026-11-20', 'ready_days' => 2]);
        $delivery = $this->delivery('in_transfer', '2026-10-01', [], $deal);
        $this->assertNotSame([], Reminders::all()->all());
        app(OrderWriter::class)->cancel($deal);
        $this->assertSame([], Reminders::all()->all(), "{$delivery->name()} carries nothing any more");
    }

    #[Test]
    public function more_orders_are_not_more_questions_to_the_database(): void
    {
        $asked = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->home();

            return tap(count(DB::getQueryLog()), fn () => DB::disableQueryLog());
        };
        $late = ['bought_at' => '2026-10-01', 'ready_days' => 5];
        $this->doneOrder();
        $this->lampOrder($late);
        $few = $asked();
        $this->doneOrder();
        $this->doneOrder();
        $this->lampOrder($late, 'Client B');

        $this->assertSame($few, $asked());
    }

    #[Test]
    public function later_hides_a_line_for_a_week(): void
    {
        $this->lampOrder(['bought_at' => '2026-11-20', 'ready_days' => 11]);
        $key = $this->line('late')['key'];

        $page = $this->home()->assertSee('3 days late')->assertSee('still gets')->assertDontSeeText('hidden')
            ->call('later', $key)->assertDontSee('3 days late')->assertSee('still gets')->assertSee('1 line is hidden for a week');

        $this->travel(6)->days();
        $this->home()->assertDontSee('days late');
        $this->travel(2)->days();
        $this->home()->assertSee('11 days late')->assertDontSeeText('hidden');

        // or it is wanted back before that
        $this->home()->call('later', $key)->assertDontSee('days late')->call('showHidden')->assertSee('days late')->assertDontSeeText('hidden');
        $page->call('later', 'something else')->assertDontSeeText('hidden');
    }

    #[Test]
    public function the_first_eight_lines_show_and_the_rest_on_a_press(): void
    {
        foreach (range(1, 9) as $i) {
            $this->lampOrder(['bought_at' => '2026-11-20', 'in_china_at' => '2026-11-20', 'handed_over_at' => '2026-11-20'], "Client {$i}");
        }
        $this->home()->assertSeeText('Client 8, T-0008')->assertDontSeeText('Client 9, T-0009')->assertSeeText('Show all 9')
            ->call('showAll')->assertSeeText('Client 9, T-0009')->assertDontSeeText('Show all');
    }

    #[Test]
    public function with_nothing_to_do_it_says_so(): void
    {
        $this->home()->assertSeeText('No orders yet');
        $this->doneOrder();
        $this->home()->assertSeeText('Nothing waits for you')->assertDontSeeText('No orders yet');
    }

    // ───────── the numbers ─────────

    #[Test]
    public function the_profit_of_this_month_and_of_the_last_twelve(): void
    {
        // each earns $534, not final yet: one cost is a guess
        foreach (['2026-12-01', '2026-02-28', '2025-12-31'] as $i => $day) {
            $this->exampleOrder(['deal_date' => $day]);
            Consignment::query()->where('tracking_number', 'not like', '%-%-%-%')->each(fn (Consignment $delivery) => $delivery->update(['tracking_number' => "{$delivery->tracking_number}-{$i}"]));
        }
        $this->doneOrder()->update(['deal_date' => '2026-12-03']);                 // earns $640 − $200, final
        $rent = ExpenseCategory::query()->value('id');
        foreach ([['2026-12-02', 100, null], ['2026-02-01', 600, null], ['2026-12-02', 10, Deal::query()->first()->id]] as [$day, $amount, $deal]) {
            Expense::create(['expense_category_id' => $rent, 'expense_date' => $day, 'description' => 'Rent', 'amount' => $amount, 'currency' => 'USD', 'exchange_rate' => 1, 'deal_id' => $deal, 'status' => 'paid']);
        }

        $months = $this->home()->assertSeeHtml('href="'.Reports::getUrl().'"')->viewData('months');

        $this->assertCount(12, $months);
        $this->assertSame(['January 2026', 'December 2026'], [$months[0]['full'], $months[11]['full']]);
        $this->assertSame(['orders' => '2 orders', 'earned' => '$964', 'general' => "\u{2212}\$100", 'left' => '$864', 'expected' => '$524'],
            array_intersect_key($months[11], array_flip(['orders', 'earned', 'general', 'left', 'expected'])));
        $this->assertSame(['1 order', '$534', "\u{2212}\$600", "\u{2212}\$66", '$534'], [$months[1]['orders'], $months[1]['earned'], $months[1]['general'], $months[1]['left'], $months[1]['expected']]);
        $this->assertSame(['No orders', '$0', null, '$0', null], [$months[4]['orders'], $months[4]['earned'], $months[4]['general'], $months[4]['left'], $months[4]['expected']]);

        // the bars stand on one line: February hangs below it
        $this->assertSame([0.0, 0.0], [$months[4]['up'], $months[4]['down']]);
        $this->assertSame([92.9, 7.1], [$months[11]['up'], $months[1]['down']]);
    }

    #[Test]
    public function the_day_in_kurdistan_decides_the_month(): void
    {
        $this->travelTo('2026-12-31 22:30:00');   // half past one in the night of New Year there
        $this->assertSame('January 2027', $this->home()->viewData('months')[11]['full']);
    }

    #[Test]
    public function who_owes_me_and_what_is_on_the_way(): void
    {
        $deal = $this->lampOrder();
        app(InvoiceWriter::class)->make($deal)->update(['invoice_date' => '2026-10-25']);
        $this->delivery('in_transfer', '2026-11-03', ['expected_days' => 45], $deal, $this->lampOrder(client: 'Client B'));
        $this->delivery('awaiting', '2026-11-03', [], $this->lampOrder(client: 'Client C'));

        $page = $this->home();
        $page->assertSeeTextInOrder(['Who owes me', '$640', 'Client A', '40 days', 'Goods on the way', 'Sea 1', '2 clients', 'day 31 of 45']);
        $this->assertCount(1, $page->viewData('way'));
    }

    /** Old orders can bring many deliveries nobody ever marked as arrived. */
    #[Test]
    public function of_many_deliveries_the_ones_that_arrive_first_show(): void
    {
        foreach (range(1, 8) as $days) {
            $this->delivery('in_transfer', '2026-12-01', ['expected_days' => 50 - $days]);
        }
        $this->home()->assertSeeTextInOrder(['Goods on the way', 'All deliveries', 'Sea 8', 'Sea 1']);

        $this->delivery('in_transfer', '2026-12-01', ['expected_days' => 60]);
        $this->home()->assertSeeTextInOrder(['Goods on the way', '9', 'All deliveries', 'Sea 8', 'Sea 1'])->assertDontSeeText('Sea 9');
    }
}
