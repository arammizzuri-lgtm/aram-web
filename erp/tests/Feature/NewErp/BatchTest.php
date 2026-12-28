<?php

namespace Tests\Feature\NewErp;

use App\Erp\OrderSheet;
use App\Erp\Pages\Deliveries;
use App\Erp\Pages\Delivery;
use App\Erp\Pages\Home;
use App\Erp\Pages\Orders;
use App\Erp\Reminders;
use App\Models\Consignment;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealLine;
use App\Services\Customers\ClientPage;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** What the app of the cargo company says about a batch: its number, its date, customs, and how big each client's part is. */
class BatchTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-04 09:00:00');
    }

    private function writer(): ConsignmentWriter
    {
        return app(ConsignmentWriter::class);
    }

    private function delivery(array $facts = [], ?string $status = null, string $on = '2026-11-03'): Consignment
    {
        $delivery = $this->writer()->open($facts + ['mode' => 'sea']);

        return $status === null ? $delivery : $this->writer()->move($delivery, $status, CarbonImmutable::parse($on));
    }

    private function goods(string $client, string $what, ?Consignment $on = null): DealLine
    {
        $line = $this->itemOf($this->order(['customer_id' => (Customer::query()->firstWhere('name', $client) ?? $this->client($client))->id]), $what);
        $on === null || $this->writer()->put($on, collect([$line]));

        return $line->fresh();
    }

    private function itemOf(Deal $deal, string $what): DealLine
    {
        return $this->item($deal, ['description' => $what, 'unit_price' => 100, 'costs_nothing' => true, 'bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10']);
    }

    private function page(Consignment $delivery): Testable
    {
        return Livewire::test(Delivery::class, ['delivery' => $delivery]);
    }

    /** @return list<string> */
    private function reminders(): array
    {
        return Reminders::all()->filter(fn (array $line) => str_starts_with($line['key'], 'cargo:') || str_starts_with($line['key'], 'delivery-late:'))
            ->map(fn (array $line) => "{$line['what']} {$line['says']}")->values()->all();
    }

    // ───────── the number ─────────

    #[Test]
    public function the_batch_is_typed_when_items_go_on_a_delivery(): void
    {
        $lamp = $this->goods('Client A', 'Lamp');
        $this->press('putOn', ['deal' => $lamp->deal_id], ['tracking_number' => ' ١٨٩٤ ']);
        $this->assertSame('Sea 1894', $lamp->fresh()->consignment->name());

        // the next client's goods: the same number finds the same batch
        $chair = $this->goods('Client B', 'Chair');
        $page = $this->open('putOn', ['deal' => $chair->deal_id])->assertFormFieldIsHidden('tracking_number')
            ->fillForm(['delivery' => 'new:air_no_battery', 'tracking_number' => '1894'])
            ->assertMountedActionModalSee('Sea 1894 is there already, collecting in China. The goods join it.');
        $page->callMountedAction()->assertDispatched('erp-changed');
        $this->assertSame([$lamp->fresh()->consignment_id, 1], [$chair->fresh()->consignment_id, Consignment::query()->count()]);
    }

    #[Test]
    public function a_delivery_without_a_number_gets_it_there_too(): void
    {
        $sea = $this->delivery();
        $lamp = $this->goods('Client A', 'Lamp');
        $this->press('putOn', ['deal' => $lamp->deal_id], ['delivery' => (string) $sea->id, 'tracking_number' => '1894']);
        $this->assertSame(['Sea 1894', $sea->id], [$sea->fresh()->name(), $lamp->fresh()->consignment_id]);
    }

    #[Test]
    public function goods_that_join_a_batch_do_not_move_it_back(): void
    {
        $here = $this->delivery(['tracking_number' => '1894'], 'arrived');
        $lamp = $this->goods('Client A', 'Lamp');
        $this->press('putOn', ['deal' => $lamp->deal_id, 'left' => true], ['delivery' => 'new:sea', 'tracking_number' => '1894', 'where' => 'left']);
        $this->assertSame(['arrived', 'arrived'], [$here->fresh()->status, ItemSteps::of($lamp->fresh('consignment'))]);

        $this->delivery(['tracking_number' => '1887'], 'delivered');
        $chair = $this->goods('Client B', 'Chair');
        $this->assertRefused($this->open('putOn', ['deal' => $chair->deal_id])->fillForm(['delivery' => 'new:sea', 'tracking_number' => '1887']), 'Sea 1887 is handed over already');
    }

    #[Test]
    public function the_name_does_not_say_the_way_twice(): void
    {
        $names = fn (string $mode, string $number): string => $this->delivery(['mode' => $mode, 'tracking_number' => $number])->name();
        $this->assertSame(['Sea 1894', '177-Air', 'Air HK-77', 'Air 1'], [$names('sea', '1894'), $names('air_no_battery', '177-Air'), $names('air_battery', 'HK-77'), $names('air_battery', '')]);
    }

    #[Test]
    public function it_asks_for_the_number_when_the_goods_leave_and_can_be_left_empty(): void
    {
        $this->goods('Client A', 'Lamp', $sea = $this->delivery());
        $this->goods('Client B', 'Chair', $named = $this->delivery(['tracking_number' => '1899']));

        $cards = collect(Livewire::test(Deliveries::class)->viewData('columns')[0]['cards'])->pluck('press', 'id');
        $this->assertStringContainsString('cargo', $cards[$sea->id]);
        $this->assertStringNotContainsString('cargo', $cards[$named->id], 'one press when the number is known');

        $this->open('cargo', ['delivery' => $sea->id, 'to' => 'in_transfer'])->assertSchemaStateSet(['where' => 'in_transfer', 'tracking_number' => null]);
        $this->press('cargo', ['delivery' => $sea->id, 'to' => 'in_transfer']);
        $this->assertSame(['Sea 1', 'in_transfer', '2026-12-04'], [$sea->fresh()->name(), $sea->fresh()->status, $sea->fresh()->shipped_at->toDateString()]);
        $this->pressUndo('Sea 1 is on the way');
        $this->assertSame(['awaiting', null], [$sea->fresh()->status, $sea->fresh()->shipped_at]);
    }

    // ───────── two deliveries that turn out to be one batch ─────────

    #[Test]
    public function two_deliveries_with_the_same_number_become_one(): void
    {
        $lamp = $this->goods('Client A', 'Lamp', $first = $this->delivery());
        $chair = $this->goods('Client B', 'Chair', $second = $this->delivery());
        $this->writer()->bill($first, '90');
        $this->writer()->bill($second->fresh(), '60');
        $this->writer()->charge($chair->deal()->first(), $second->fresh(), 'delivery', 'typed', '80');
        $this->writer()->size($second->fresh(), $chair->deal()->first(), 'cbm', '0.85');
        $this->writer()->move($second->fresh(), 'in_transfer', CarbonImmutable::parse('2026-12-01'));

        $this->press('cargo', ['delivery' => $first->id], ['tracking_number' => '1894']);
        $this->open('cargo', ['delivery' => $second->id])->fillForm(['tracking_number' => '1894'])->assertMountedActionModalSee('Sea 1894 is there already');
        $this->press('cargo', ['delivery' => $second->id], ['tracking_number' => '1894']);

        $batch = Consignment::query()->sole();
        $this->assertSame(['Sea 1894', 'in_transfer', '2026-12-01', '150.0000', 2, 2], [$batch->name(), $batch->status, $batch->shipped_at->toDateString(), $batch->freight_amount, $batch->lines()->count(), $batch->deals()->count()]);
        $this->assertSame([90.0, 60.0], array_map(fn (DealLine $line) => Profit::of($line->deal()->first())->delivery->toFloat(), [$lamp, $chair]));
        $this->assertSame([180.0, '0.8500'], [Profit::of($chair->deal()->first())->income->toFloat(), $batch->deals()->find($chair->deal_id)->pivot->cbm]);
        $this->assertTrue($this->writer()->leftToDivide($batch)->isZero());
    }

    #[Test]
    public function a_whole_bill_of_one_is_divided_when_the_other_joins(): void
    {
        $this->goods('Client A', 'Lamp', $batch = $this->delivery(['tracking_number' => '1894']));
        $this->writer()->bill($batch, '500', 'USD', true);
        $this->goods('Client B', 'Chair', $other = $this->delivery());

        $this->writer()->named($other, '1894');
        $this->assertSame([500.0, true], [$this->writer()->leftToDivide($batch->fresh())->toFloat(), $batch->fresh()->is_real_cost]);
    }

    #[Test]
    public function one_order_on_both_keeps_one_part(): void
    {
        $deal = $this->order();
        [$lamp, $chair] = [$this->itemOf($deal, 'Lamp'), $this->itemOf($deal, 'Chair')];
        $this->writer()->put($batch = $this->delivery(['tracking_number' => '1894']), collect([$lamp]));
        $this->writer()->put($other = $this->delivery(), collect([$chair]));
        $this->writer()->bill($batch->fresh(), '90');
        $this->writer()->bill($other->fresh(), '60');
        $this->writer()->charge($deal->fresh(), $batch->fresh(), 'delivery', 'typed', '100');
        $this->writer()->charge($deal->fresh(), $other->fresh(), 'delivery', 'typed', '80');

        try {
            $this->writer()->named($other->fresh(), '1894');
            $this->fail('two prices of one order can not be guessed into one');
        } catch (InvalidArgumentException $refused) {
            $this->assertSame("{$deal->number} has a delivery price on both. Empty one of them first", $refused->getMessage());
        }
        $this->assertSame(2, Consignment::query()->count());

        $this->writer()->charge($deal->fresh(), $other->fresh(), 'delivery', 'typed', null);
        $this->writer()->named($other->fresh(), '1894');
        $this->assertSame([1, 150.0], [$batch->deals()->count(), Profit::of($deal->fresh())->delivery->toFloat()]);
    }

    #[Test]
    public function bills_in_two_currencies_do_not_become_one(): void
    {
        $this->goods('Client A', 'Lamp', $batch = $this->delivery(['tracking_number' => '1894']));
        $this->goods('Client B', 'Chair', $other = $this->delivery());
        $this->writer()->bill($batch, '90');
        $this->writer()->bill($other, '600', 'CNY');
        $this->assertRefused($this->open('cargo', ['delivery' => $other->id])->fillForm(['tracking_number' => '1894']), 'Their bills are in different currencies. Change one of them first');
    }

    // ───────── seen and found ─────────

    #[Test]
    public function every_item_says_its_batch_and_the_number_finds_it(): void
    {
        $lamp = $this->goods('Client A', 'Lamp', $batch = $this->delivery(['tracking_number' => '1894']));
        $this->goods('Client B', 'Chair', $this->delivery());

        $item = OrderSheet::of($lamp->deal()->first())['items'][0];
        $this->assertSame(['Sea 1894', $batch->id, false], [$item['delivery'], $item['deliveryId'], $item['unnamed']]);
        $this->assertSame(['Sea 1894'], Orders::row($lamp->deal()->first(), false)['batches']);

        Livewire::test(GlobalSearch::class)->set('search', '1894')->assertSee("/erp/deliveries/{$batch->id}", false)->assertSee("/erp/orders/{$lamp->deal_id}", false);
        $this->assertSame([$lamp->deal_id], Deal::foundBy('1894')->pluck('id')->all());
        $this->assertCount(0, Deal::foundBy('Sea-')->get(), 'the names the ERP gives are not a word of an order');
    }

    // ───────── its date and customs ─────────

    #[Test]
    public function the_date_of_the_app_decides_what_is_late(): void
    {
        $this->goods('Client A', 'Lamp', $sea = $this->delivery(['tracking_number' => '1894', 'expected_days' => 20], 'in_transfer'));
        $this->assertSame(['Sea 1894 11 days late'], $this->reminders());

        $this->press('cargo', ['delivery' => $sea->id], ['due' => '2026-12-16']);
        $this->assertSame(['arrives 16 Dec', false, []], [$sea->fresh()->days(), $sea->fresh()->isLate(), $this->reminders()]);
        $this->page($sea)->assertSee('arrives 16 Dec');

        $this->travelTo('2026-12-18 09:00:00');
        $this->assertSame([['Sea 1894 2 days late'], 'was due 16 Dec'], [$this->reminders(), $sea->fresh()->days()]);
        $this->assertRefused($this->open('cargo', ['delivery' => $sea->id])->fillForm(['due' => '2026-11-01']), "It can't arrive before it leaves");

        // the date moved in the app
        $this->press('cargo', ['delivery' => $sea->id], ['due' => '2026-12-28']);
        $this->assertSame([], $this->reminders());
        $this->press('cargo', ['delivery' => $sea->id], ['where' => 'arrived']);
        $this->assertSame(['arrived', '2026-12-18'], [$sea->fresh()->status, $sea->fresh()->arrived_at->toDateString()]);
    }

    #[Test]
    public function what_is_due_first_stands_first_by_either_date(): void
    {
        $this->delivery(['tracking_number' => 'A', 'expected_days' => 45], 'in_transfer');
        $this->writer()->save($this->delivery(['tracking_number' => 'B', 'expected_days' => 10], 'in_transfer'), ['due_at' => '2026-12-30']);
        $this->writer()->save($this->delivery(['tracking_number' => 'C', 'expected_days' => null], 'in_transfer'), ['due_at' => '2026-12-10']);
        $this->delivery(['tracking_number' => 'D', 'expected_days' => null], 'in_transfer');

        $this->assertSame(['Sea C', 'Sea A', 'Sea B', 'Sea D'], array_column(Livewire::test(Deliveries::class)->viewData('columns')[1]['cards'], 'name'));
        $this->assertSame(['Sea C', 'Sea A', 'Sea B', 'Sea D'], array_column(Livewire::test(Home::class)->viewData('way'), 'name'));
    }

    #[Test]
    public function customs_is_a_step_between_on_the_way_and_arrived(): void
    {
        $lamp = $this->goods('Client A', 'Lamp', $sea = $this->delivery(['tracking_number' => '1894', 'expected_days' => 45], 'in_transfer'));
        $this->press('step', ['delivery' => $sea->id, 'to' => 'customs']);
        $this->assertSame(['in_transfer', '2026-12-04', 'customs'], [$sea->fresh()->status, $sea->fresh()->customs_at->toDateString(), $sea->fresh()->step()]);
        $this->assertSame(['on_the_way', 'Customs checking'], [ItemSteps::of($lamp->fresh('consignment')), ItemSteps::name($lamp->fresh('consignment'))]);
        $this->assertSame('Customs checking, day 31 of 45', $sea->fresh()->stateWords());
        $this->page($sea)->assertSet('deliveryId', $sea->id)->assertViewHas('status', 'customs');

        $this->pressUndo('Sea 1894 is at customs');
        $this->assertSame('in_transfer', $sea->fresh()->step());

        // straight from China to customs, on to arrived, and back
        $this->press('step', ['delivery' => $sea->id, 'to' => 'awaiting']);
        $this->press('step', ['delivery' => $sea->id, 'to' => 'customs']);
        $this->press('step', ['delivery' => $sea->id, 'to' => 'arrived']);
        $this->assertSame(['arrived', 'arrived'], [$sea->fresh()->step(), ItemSteps::of($lamp->fresh('consignment'))]);
        $this->press('step', ['delivery' => $sea->id, 'to' => 'in_transfer']);
        $this->assertSame(['in_transfer', null], [$sea->fresh()->step(), $sea->fresh()->customs_at]);
    }

    // ───────── cartons, kg and CBM ─────────

    #[Test]
    public function the_size_of_each_part_divides_the_bill(): void
    {
        [$a, $b] = [$this->goods('Client A', 'Bags', $sea = $this->delivery()), $this->goods('Client B', 'Boxes', $sea)];
        $page = $this->page($sea)->call('save', 'divide', 'cbm')->assertSee('Type the bill first');
        $page->call('save', 'bill', '600')->call('save', 'cartons', '17', $a->deal_id)->call('save', 'kg', '737', $a->deal_id)->call('save', 'cbm', '4', $a->deal_id)
            ->call('save', 'divide', 'cbm')->assertSee('Type the CBM of Client B first');
        $page->call('save', 'cartons', '35', $b->deal_id)->call('save', 'kg', '1,130.5', $b->deal_id)->call('save', 'cbm', '2', $b->deal_id);
        $this->assertSame('52 cartons, 1,867.5 kg, 6 CBM', $page->viewData('size'));

        $page->call('save', 'divide', 'cbm')->assertSet('wrong', []);
        $this->assertSame(['400', '200'], array_column($page->viewData('orders'), 'cost'));
        $this->assertSame([400.0, 200.0], array_map(fn (DealLine $line) => Profit::of($line->deal()->first())->delivery->toFloat(), [$a, $b]));

        $page->call('save', 'divide', 'kg');
        $this->assertSame(['236.79', '363.21'], array_column($page->viewData('orders'), 'cost'), 'whole cents, and together the bill');
        $page->call('save', 'cartons', '3.5', $a->deal_id)->assertSee('Type whole cartons, like 17');
        $page->call('save', 'cbm', '', $a->deal_id);
        $this->assertSame('', $page->viewData('orders')[0]['cbm']);
    }

    #[Test]
    public function the_price_for_a_cbm_follows_the_size(): void
    {
        $lamp = $this->goods('Client A', 'Lamp', $sea = $this->delivery());
        $page = $this->page($sea)->call('save', 'cbm', '1.5', $lamp->deal_id);

        $this->open('deliveryMoney', $about = ['deal' => $lamp->deal_id, 'delivery' => $sea->id])->fillForm(['method' => 'per_cbm'])->assertSchemaStateSet(['quantity' => '1.5']);
        $this->press('deliveryMoney', $about, ['method' => 'per_cbm', 'price' => '180']);
        $this->assertSame('270', $page->call('$refresh')->viewData('orders')[0]['price']);

        $page->call('save', 'cbm', '2', $lamp->deal_id);
        $this->assertSame(['360', '2 CBM at $180'], [$page->viewData('orders')[0]['price'], $page->viewData('orders')[0]['how']]);

        // another size was agreed with the client: that one stays
        $this->press('deliveryMoney', $about, ['quantity' => '3']);
        $page->call('save', 'cbm', '2.5', $lamp->deal_id);
        $this->assertSame('540', $page->viewData('orders')[0]['price']);
    }

    // ───────── Home ─────────

    #[Test]
    public function home_asks_for_the_number_of_what_is_on_the_way(): void
    {
        $this->goods('Client A', 'Lamp', $sea = $this->delivery(['expected_days' => 45], 'in_transfer'));
        $this->goods('Client B', 'Chair', $this->delivery());
        $this->goods('Client C', 'Old', $this->delivery(['expected_days' => null], 'in_transfer', '2026-06-01'));
        $this->assertSame(['Sea 1 has no batch number yet'], $this->reminders());

        $line = Reminders::all()->firstWhere('kind', 'cargo');
        $this->press(...$line['opens'], typed: ['tracking_number' => '1894', 'due' => null]);
        $this->assertSame(['Sea 1894', []], [$sea->fresh()->name(), $this->reminders()]);

        $sea->fresh()->update(['expected_days' => null]);
        $this->assertSame(['Sea 1894 has no arrival date yet'], $this->reminders());
    }

    /** They look at the page with their own sign-in link: what the cargo company says is only for the owner. */
    #[Test]
    public function the_client_never_sees_the_batch(): void
    {
        $lamp = $this->goods('Client A', 'Lamp', $this->delivery(['tracking_number' => '1894'], 'in_transfer'));
        app(InvoiceWriter::class)->make($deal = $lamp->deal()->first());
        $this->assertStringNotContainsString('1894', json_encode(app(ClientPage::class)->of($deal->customer, 'en')));
    }
}
