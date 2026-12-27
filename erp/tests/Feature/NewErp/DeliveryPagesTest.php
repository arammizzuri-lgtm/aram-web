<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Deliveries;
use App\Erp\Pages\Delivery;
use App\Erp\Pages\Orders;
use App\Livewire\UndoDelete;
use App\Models\Consignment;
use App\Models\DealLine;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Deliveries: the three columns, and the page of one delivery where its bill is divided. */
class DeliveryPagesTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-04 09:00:00');
    }

    private function delivery(array $facts = [], ?string $status = null, string $on = '2026-11-03'): Consignment
    {
        $delivery = app(ConsignmentWriter::class)->open($facts + ['mode' => 'sea']);

        return $status === null ? $delivery : app(ConsignmentWriter::class)->move($delivery, $status, CarbonImmutable::parse($on));
    }

    /** One item of a client's own order, on this delivery. */
    private function on(Consignment $delivery, string $client, string $item, array $more = []): DealLine
    {
        $line = $this->item($this->order(['customer_id' => $this->client($client)->id]), $more + [
            'description' => $item, 'unit_price' => 100, 'costs_nothing' => true, 'bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10',
        ]);
        app(ConsignmentWriter::class)->put($delivery, collect([$line]));

        return $line->fresh();
    }

    private function page(Consignment $delivery): Testable
    {
        return Livewire::test(Delivery::class, ['delivery' => $delivery]);
    }

    private function step(DealLine $line): string
    {
        return ItemSteps::of($line->fresh('consignment'));
    }

    /** @return array<string, list<string>> each column with the names of its deliveries */
    private function columns(): array
    {
        return array_map(fn (array $column) => array_column($column['cards'], 'name'), array_column(Livewire::test(Deliveries::class)->viewData('columns'), null, 'name'));
    }

    #[Test]
    public function an_order_that_was_deleted_no_longer_counts_on_its_delivery(): void
    {
        $air = $this->delivery(['mode' => 'air_no_battery']);
        foreach (['Client A' => ['Fabric', false, '100'], 'Client B' => ['Drill', true, '200']] as $client => [$item, $battery, $price]) {
            $line = $this->on($air, $client, $item, ['contains_battery' => $battery]);
            app(ConsignmentWriter::class)->charge($line->deal()->first(), $air, 'delivery', 'typed', $price);
        }
        $this->assertSame(['Drill has a battery. Ordinary air cargo may refuse it.', '$300'], [$this->page($air)->viewData('battery'), $this->page($air)->viewData('pays')]);

        $this->press('deleteOrder', ['deal' => $line->deal_id]);
        $this->assertSame([null, '$100'], [$this->page($air)->viewData('battery'), $this->page($air)->viewData('pays')]);
        $this->assertSame('1 order, 1 item', Livewire::test(Deliveries::class)->viewData('columns')[0]['cards'][0]['goods']);
    }

    #[Test]
    public function the_button_at_the_top_opens_its_pop_up(): void
    {
        foreach ([[Deliveries::class, [], 'New delivery', 'delivery'], [Orders::class, [], 'New order', 'order'], [Delivery::class, ['delivery' => $this->delivery()], 'Add goods', 'addGoods']] as [$page, $with, $button, $opens]) {
            $html = new \DOMDocument;
            @$html->loadHTML(Livewire::test($page, $with)->html());
            $press = collect($html->getElementsByTagName('button'))->first(fn (\DOMElement $found) => trim($found->textContent) === $button)->getAttribute('x-on:click');

            $this->assertMatchesRegularExpression("/^\\\$dispatch\\('quick', .*{$opens}.*\\)$/", $press, $button);
        }
    }

    // ------------------------------------------------- the three columns

    #[Test]
    public function the_deliveries_stand_where_they_are(): void
    {
        $this->on($air = $this->delivery(['mode' => 'air_battery']), 'Client A', 'Lamp');
        $this->on($air, 'Client B', 'Chair');
        $this->on($sea = $this->delivery(['expected_days' => 45], 'in_transfer'), 'Client C', 'Tiles');
        $this->on($this->delivery(['mode' => 'air_no_battery'], 'arrived'), 'Client D', 'Desk');
        $this->on($this->delivery([], 'delivered'), 'Client E', 'Bed');

        $this->assertSame(['Collecting in China' => ['Air 1'], 'On the way' => ['Sea 1'], 'Arrived' => ['Air 2']], $this->columns());

        $page = Livewire::test(Deliveries::class)->assertSee(['Client A, Client B', '2 orders, 2 items', '1 order, 1 item', 'day 31 of 45', 'Handed over', 'Sea 2', 'Client E'])
            ->assertSee("/erp/new/deliveries/{$sea->id}", false);
        $this->assertSame(['Sea 2'], array_column($page->viewData('done'), 'name'));
    }

    #[Test]
    public function what_is_due_first_stands_first_and_a_late_one_says_so(): void
    {
        $this->delivery(['expected_days' => 45, 'tracking_number' => 'B'], 'in_transfer', '2026-11-20');
        $this->delivery(['expected_days' => null, 'tracking_number' => 'C'], 'in_transfer', '2026-10-01');
        $this->delivery(['expected_days' => 20, 'tracking_number' => 'A'], 'in_transfer');

        $this->assertSame(['Sea A', 'Sea B', 'Sea C'], $this->columns()['On the way']);
        $cards = Livewire::test(Deliveries::class)->viewData('columns')[1]['cards'];
        $this->assertSame([[true, 'day 31 of 20'], [false, 'day 14 of 45'], [false, 'day 64']], array_map(fn (array $card) => [$card['late'], $card['days']], $cards));
    }

    #[Test]
    public function what_is_still_missing_is_on_the_card(): void
    {
        $writer = app(ConsignmentWriter::class);
        $this->on($sea = $this->delivery([], 'in_transfer'), 'Client A', 'Lamp');
        $this->on($sea, 'Client B', 'Chair');
        $writer->bill($sea, '260');
        $writer->part($sea->fresh(), $sea->deals()->first(), '90');
        $this->on($guess = $this->delivery([], 'arrived'), 'Client C', 'Desk');
        $writer->bill($guess, '50');
        $this->on($real = $this->delivery([], 'arrived'), 'Client D', 'Bed');
        $writer->bill($real, '70', real: true);

        $columns = Livewire::test(Deliveries::class)->viewData('columns');
        $this->assertSame(['$170 to divide'], array_column($columns[1]['cards'], 'missing'));
        $this->assertSame(['Real cost missing', null], array_column($columns[2]['cards'], 'missing'));
    }

    #[Test]
    public function one_press_moves_a_delivery_on(): void
    {
        $lamp = $this->on($sea = $this->delivery(), 'Client A', 'Lamp', ['in_china_at' => null]);

        $this->press('step', ['delivery' => $sea->id, 'to' => 'in_transfer'])->assertNotified('Sea 1 is on the way');
        $this->assertSame(['in_transfer', '2026-12-04', 'on_the_way'], [$sea->fresh()->status, $sea->fresh()->shipped_at->toDateString(), $this->step($lamp)]);

        $this->press('step', ['delivery' => $sea->id, 'to' => 'arrived']);
        $this->pressUndo();
        $this->assertSame(['in_transfer', null], [$sea->fresh()->status, $sea->fresh()->arrived_at]);
        $this->press('step', ['delivery' => $sea->id, 'to' => 'arrived'])->assertNotified('Sea 1 arrived');
        $this->press('step', ['delivery' => $sea->id, 'to' => 'delivered'])->assertNotified('Sea 1 is handed over');
        $this->assertSame(['delivered', 'handed_over'], [$sea->fresh()->status, $this->step($lamp)]);
    }

    /** Undo gives back only what the press did: what somebody collected before stays collected. */
    #[Test]
    public function the_wrong_press_is_undone(): void
    {
        $lamp = $this->on($sea = $this->delivery([], 'arrived'), 'Client A', 'Lamp');
        $chair = $this->on($sea, 'Client B', 'Chair');
        $this->press('step', ['lines' => [$lamp->id], 'to' => 'handed_over'])->assertNotified('Lamp: handed over');
        $this->assertSame(['handed_over', 'arrived', 'arrived'], [$this->step($lamp), $this->step($chair), $sea->fresh()->status]);

        $this->press('step', ['delivery' => $sea->id, 'to' => 'delivered']);
        $this->assertSame(['handed_over', 'delivered'], [$this->step($chair), $sea->fresh()->status]);
        $this->pressUndo();
        $this->assertSame(['handed_over', 'arrived', 'arrived'], [$this->step($lamp), $this->step($chair), $sea->fresh()->status]);
    }

    /** Undo after a delivery left by mistake: what was not bought is not bought again, and every date is the one from before. */
    #[Test]
    public function undo_puts_back_the_step_and_the_dates_of_every_item(): void
    {
        $sea = $this->delivery();
        $this->on($sea, 'Client A', 'Lamp', ['bought_at' => null, 'in_china_at' => null]);
        $this->on($sea, 'Client A', 'Chair', ['in_china_at' => null]);
        $this->on($sea, 'Client B', 'Desk');
        $this->on($away = $this->delivery([], 'in_transfer'), 'Client C', 'Bed', ['handed_over_at' => '2026-12-01']);
        $this->on($away, 'Client C', 'Sofa');
        app(ConsignmentWriter::class)->move($there = $this->delivery([], 'in_transfer'), 'arrived', CarbonImmutable::parse('2026-12-02'));
        $dates = fn (): array => [
            DealLine::query()->orderBy('id')->get()->map->only(['description', 'bought_at', 'in_china_at', 'handed_over_at'])->toArray(),
            Consignment::query()->orderBy('id')->get()->map->only(['status', 'shipped_at', 'arrived_at', 'delivered_at'])->toArray(),
        ];
        $before = $dates();

        foreach ([[$sea, 'in_transfer', 'Sea 1 is collecting in China'], [$sea, 'delivered', 'Sea 1 is collecting in China'], [$away, 'arrived', 'Sea 2 is on the way'], [$there, 'awaiting', 'Sea 3 arrived']] as [$delivery, $to, $says]) {
            $this->press('step', ['delivery' => $delivery->id, 'to' => $to]);
            $this->assertNotEquals($before, $dates());
            $this->pressUndo()->assertNotified($says);
            $this->assertEquals($before, $dates(), "{$delivery->name()} {$to}");
        }

        // several items at once, of which one was bought and one not
        $this->press('step', ['lines' => DealLine::query()->whereIn('description', ['Lamp', 'Chair'])->pluck('id')->all(), 'to' => 'in_china']);
        $this->pressUndo('2 items: collecting in China')->assertNotified('2 items: as before');
        $this->assertEquals($before, $dates());

        // the last one of a delivery takes its delivery along, there and back
        $this->press('step', ['lines' => DealLine::query()->where('description', 'Sofa')->pluck('id')->all(), 'to' => 'handed_over']);
        $this->assertSame('delivered', $away->fresh()->status);
        $this->pressUndo('Sofa: handed over')->assertNotified('Sofa: on the way');
        $this->assertEquals($before, $dates());
    }

    // ------------------------------------------------- the page of one delivery

    #[Test]
    public function the_page_of_a_delivery_has_its_orders_and_their_items(): void
    {
        $sea = $this->delivery(['expected_days' => 45, 'tracking_number' => 'MSKU-9']);
        $lamp = $this->on($sea, 'Client A', 'Lamp', ['supplier_id' => $this->supplier('Yiwu Lights')->id, 'quantity' => 12]);
        $this->on($sea, 'Client B', 'Chair', ['in_china_at' => null, 'bought_at' => '2026-12-01', 'ready_days' => 20]);

        $this->get("/erp/new/deliveries/{$sea->id}")->assertOk()
            ->assertSee(['Sea MSKU-9', 'Client A', 'Client B', 'Lamp', '12 pcs', 'Yiwu Lights', 'Chair', 'ready about 21 Dec', $lamp->deal->number, "/erp/new/orders/{$lamp->deal_id}"]);
        $this->get('/erp/new/deliveries/999')->assertNotFound();

        $empty = $this->delivery(['mode' => 'air_battery']);
        $this->get("/erp/new/deliveries/{$empty->id}")->assertOk()->assertSee('Nothing is on it yet');
    }

    #[Test]
    public function the_bill_and_each_clients_part_are_typed_in_place(): void
    {
        [$a, $b, $c] = [$this->on($sea = $this->delivery(), 'Client A', 'Fabric'), $this->on($sea, 'Client B', 'Chairs'), $this->on($sea, 'Client C', 'Tiles')];

        $page = $this->page($sea)->call('save', 'bill', '260')->call('save', 'cost', '90', $a->deal_id)->call('save', 'cost', '130', $b->deal_id);
        $this->assertSame(['260', 'USD', false, '$40', ['90', '130', '']], [$page->viewData('bill')['amount'], $page->viewData('bill')['currency'], $page->viewData('bill')['real'], $page->viewData('left'), array_column($page->viewData('orders'), 'cost')]);
        $page->assertSee('Still to divide')->assertSee('$40');

        $page->call('save', 'cost', '40', $c->deal_id)->assertDontSee('Still to divide')->call('save', 'real', 'real');
        $this->assertSame([true, '260.0000'], [$sea->fresh()->is_real_cost, $sea->fresh()->freight_amount]);
        $this->assertSame([90.0, 130.0, 40.0], array_map(fn (DealLine $line) => Profit::of($line->deal()->first())->delivery->toFloat(), [$a, $b, $c]));

        $page->call('save', 'cost', '60', $c->deal_id)->assertSee('$20 more than the bill');
    }

    /** One order alone: the bill is its cost, so there is one box and not two. */
    #[Test]
    public function an_order_alone_on_a_delivery_has_the_whole_bill(): void
    {
        $lamp = $this->on($sea = $this->delivery(), 'Client A', 'Lamp');
        $page = $this->page($sea)->call('save', 'bill', '1,250.5')->call('save', 'currency', 'CNY')->call('save', 'price', '200', $lamp->deal_id);

        $this->assertSame([false, '1,250.5', 'CNY', '200'], [$page->viewData('shared'), $page->viewData('bill')['amount'], $page->viewData('bill')['currency'], $page->viewData('orders')[0]['price']]);
        $page->assertDontSee('Still to divide');
        $profit = Profit::of($lamp->deal()->first());
        $this->assertSame([177.38, 300.0], [round($profit->delivery->toFloat(), 2), $profit->income->toFloat()]);

        $page->call('save', 'bill', '');
        $this->assertNull($sea->fresh()->freight_amount);
    }

    #[Test]
    public function the_parts_follow_when_the_bill_was_in_another_currency(): void
    {
        [$a, $b] = [$this->on($sea = $this->delivery(), 'Client A', 'Fabric'), $this->on($sea, 'Client B', 'Chairs')];
        $this->page($sea)->call('save', 'bill', '1410')->call('save', 'cost', '705', $a->deal_id)->call('save', 'cost', '705', $b->deal_id)->call('save', 'currency', 'CNY');

        $this->assertSame([100.0, 100.0], array_map(fn (DealLine $line) => Profit::of($line->deal()->first())->delivery->toFloat(), [$a, $b]));
    }

    #[Test]
    public function what_is_no_number_is_refused_beside_its_box(): void
    {
        $lamp = $this->on($sea = $this->delivery(), 'Client A', 'Lamp');
        $page = $this->page($sea)->call('save', 'bill', '260')->call('save', 'bill', '26o')->assertSee('Type a number, like 35.25');
        $this->assertSame(['bill'], array_keys($page->get('wrong')));
        $this->assertSame('260.0000', $sea->fresh()->freight_amount);

        // the wrong text still stands in the first box, so its message stays until that box is right
        $page->call('save', 'price', '-5', $lamp->deal_id)->assertSee('Type it without a minus');
        $this->assertSame(['bill', "price-{$lamp->deal_id}"], array_keys($page->get('wrong')));
        $page->call('save', 'price', '5', $lamp->deal_id)->assertDontSee('Type it without a minus')->assertSee('Type a number, like 35.25');
        $page->call('save', 'bill', '270')->assertDontSee('Type a number, like 35.25')->assertSet('wrong', []);

        $this->on($other = $this->delivery(), 'Client A', 'Chair');
        $this->page($other)->call('save', 'real', 'real')->assertSee('Type the bill first');
        $this->page($sea)->call('save', 'status', 'delivered')->assertStatus(404);
    }

    #[Test]
    public function what_the_client_pays_says_how_it_is_counted_and_whether_it_is_billed(): void
    {
        $lamp = $this->on($sea = $this->delivery(), 'Client A', 'Lamp');
        $deal = $lamp->deal()->first();
        $writer = app(ConsignmentWriter::class);
        $writer->bill($sea, '100');
        $says = function () use ($sea): array {
            $order = $this->page($sea->fresh())->viewData('orders')[0];

            return [$order['price'], $order['how'], $order['billed'], $order['canBill']];
        };
        $this->assertSame(['', null, null, false], $says());

        foreach ([['cost_plus_percent', '20', null, '120', 'my cost + 20%'], ['cost_plus_amount', '30', null, '130', 'my cost + $30'],
            ['per_kg', '2.5', '60', '150', '60 kg at $2.50'], ['per_cbm', '180', '1.5', '270', '1.5 CBM at $180'], ['exact', null, null, '100', 'my cost'], ['typed', '140', null, '140', null]] as [$method, $value, $quantity, $price, $how]) {
            $writer->charge($deal->fresh(), $sea->fresh(), 'delivery', $method, $value, $quantity);
            $this->assertSame([$price, $how, null, false], $says());
        }

        app(InvoiceWriter::class)->make($deal->fresh());
        $this->assertSame(['140', null, null, true], $says());
        $invoice = app(InvoiceWriter::class)->makeForCharges($deal->fresh(), $deal->charges()->pluck('id')->all());
        $this->assertSame(['140', null, $invoice->number, false], $says());
    }

    #[Test]
    public function an_item_is_ticked_when_it_is_in_china(): void
    {
        $lamp = $this->on($sea = $this->delivery(), 'Client A', 'Lamp', ['in_china_at' => null]);
        $page = $this->page($sea)->call('inChina', $lamp->id, true);
        $this->assertSame(['in_china', $sea->id], [$this->step($lamp), $lamp->fresh()->consignment_id]);

        $page->call('inChina', $lamp->id, false);
        $this->assertSame(['bought', $sea->id], [$this->step($lamp), $lamp->fresh()->consignment_id]);

        $stranger = $this->on($this->delivery(), 'Client B', 'Chair', ['in_china_at' => null]);
        $page->call('inChina', $stranger->id, true)->assertStatus(404);
    }

    #[Test]
    public function the_facts_of_a_delivery_can_be_corrected(): void
    {
        $sea = $this->delivery(['expected_days' => 45], 'arrived', '2026-11-03');
        $about = ['delivery' => $sea->id];
        $this->open('delivery', $about)->assertSchemaStateSet(['mode' => 'sea', 'tracking_number' => null, 'days' => 45, 'left' => '2026-11-03', 'arrived' => '2026-11-03']);

        $this->press('delivery', $about, ['mode' => 'air_battery', 'tracking_number' => 'AWB 7', 'days' => '12', 'left' => '2026-11-01', 'arrived' => '2026-11-12', 'notes' => 'Two boxes were open']);
        $now = $sea->fresh();
        $this->assertSame(['Air AWB 7', 12, '2026-11-01', '2026-11-12', 'Two boxes were open'], [$now->name(), $now->expected_days, $now->shipped_at->toDateString(), $now->arrived_at->toDateString(), $now->notes]);

        $this->assertRefused($this->open('delivery', $about)->fillForm(['left' => '2026-11-20']), "It can't arrive before it leaves");
        $this->delivery(['tracking_number' => 'AWB 8']);
        $this->assertRefused($this->open('delivery', $about)->fillForm(['tracking_number' => 'AWB 8']), 'There is a delivery with this number already');

        $this->press('delivery', $about, ['tracking_number' => '']);
        $this->assertSame('Air 1', $sea->fresh()->name());
        $this->open('delivery', ['delivery' => $this->delivery()->id])->assertFormFieldIsHidden('left')->assertFormFieldIsHidden('arrived');
    }

    #[Test]
    public function goods_of_every_open_order_can_be_added_from_here(): void
    {
        $sea = $this->delivery();
        $lamp = $this->item($this->order(['customer_id' => $this->client('Client A')->id]), ['description' => 'Lamp', 'in_china_at' => '2026-12-01']);
        $chair = $this->item($this->order(['customer_id' => $this->client('Client B')->id]), ['description' => 'Chair']);
        $this->on($this->delivery(), 'Client C', 'On another one');
        $this->item($this->order(), ['description' => 'With the client', 'handed_over_at' => '2026-12-01']);
        $this->item($this->order(['status' => 'cancelled']), ['description' => 'Cancelled']);

        $page = $this->open('addGoods', ['delivery' => $sea->id])->assertMountedActionModalSee(['Lamp', 'Client A', 'Chair', 'Client B'])
            ->assertMountedActionModalDontSee('On another one')->assertMountedActionModalDontSee('With the client')->assertMountedActionModalDontSee('Cancelled');
        $page->assertFormFieldExists('items', checkFieldUsing: fn (CheckboxList $field) => array_keys($field->getOptions()) === [$lamp->id, $chair->id]);   // what waits in China first
        $page->callMountedAction()->assertHasFormErrors(['items' => 'required']);

        $this->press('addGoods', ['delivery' => $sea->id], ['items' => [$lamp->id, $chair->id]]);
        $this->assertSame([$lamp->id, $chair->id], $sea->lines()->pluck('id')->all());
        $this->assertSame(2, $sea->deals()->count());
        $this->assertSame(['in_china', 'to_buy'], [$this->step($lamp), $this->step($chair)]);
        $this->pressUndo()->assertNotified('Taken off Sea 1');
        $this->assertSame([0, 0], [$sea->lines()->count(), $sea->deals()->count()]);
        $this->assertSame(['in_china', 'to_buy'], [$this->step($lamp), $this->step($chair)]);

        // on one that has left they are bought and in China at once, and Undo takes that back too
        $away = $this->delivery([], 'in_transfer')->id;
        $this->press('addGoods', ['delivery' => $away], ['items' => [$chair->id]])->assertNotified('Chair on Sea 3');
        $this->press('addGoods', ['delivery' => $away, 'was' => [$chair->id => 'to_buy']]);
        $this->press('addGoods', ['delivery' => $away], ['items' => [$lamp->id, $chair->id]]);
        $this->assertSame(['on_the_way', 'on_the_way'], [$this->step($lamp), $this->step($chair)]);
        $this->pressUndo();
        $this->assertSame(['in_china', 'to_buy'], [$this->step($lamp), $this->step($chair)]);
    }

    #[Test]
    public function a_deleted_delivery_lets_its_items_go_and_comes_back(): void
    {
        $lamp = $this->on($sea = $this->delivery(), 'Client A', 'Lamp');
        $this->open('delivery', ['delivery' => $sea->id])->callMountedAction(['delete' => true])->assertRedirect(Deliveries::getUrl())->assertNotDispatched('erp-changed');
        $this->assertSoftDeleted($sea);

        $this->assertSame(1, $this->getJson("/erp/new/orders/{$lamp->deal_id}/sheet")->json('loose'));
        $this->open('putOn', ['deal' => $lamp->deal_id])->assertSchemaStateSet(['items' => [$lamp->id]]);
        $this->open('addGoods', ['delivery' => $this->delivery()->id])->assertMountedActionModalSee('Lamp');

        Livewire::test(UndoDelete::class)->dispatch('undo-delete', ['model' => Consignment::class, 'key' => $sea->id]);
        $this->assertSame([$sea->id], [$lamp->fresh('consignment')->consignment?->id]);
    }

    #[Test]
    public function the_clients_own_cargo_asks_only_for_a_fee(): void
    {
        $lamp = $this->on($own = $this->delivery(['arranged_by' => 'client', 'cargo_name' => 'Zagros Cargo']), 'Client A', 'Lamp');
        $page = $this->page($own)->assertSee(['Zagros Cargo', 'Your fee for handling'])->assertDontSee('The whole bill')->call('save', 'price', '25', $lamp->deal_id);

        $charge = $lamp->deal()->first()->charges()->sole();
        $this->assertSame(['handling', 25.0], [$charge->kind, (float) $charge->amount]);
        $this->assertSame(['25'], array_column($page->viewData('orders'), 'price'));
        $this->assertSame(['Collecting in China' => ['Zagros Cargo'], 'On the way' => [], 'Arrived' => []], $this->columns());

        $this->press('step', ['delivery' => $own->id, 'to' => 'delivered'])->assertNotified('Given to Zagros Cargo');
        $this->assertSame('Given to their cargo', ItemSteps::name($lamp->fresh('consignment')));
        $this->assertSame([null], array_column(Livewire::test(Deliveries::class)->viewData('done'), 'next'));   // nothing left to press
    }

    #[Test]
    public function a_battery_by_ordinary_air_is_a_warning_on_the_page(): void
    {
        $this->on($air = $this->delivery(['mode' => 'air_no_battery']), 'Client A', 'Door lock', ['contains_battery' => true]);
        $this->page($air)->assertSee('Door lock has a battery. Ordinary air cargo may refuse it.');
    }

    /** An order of the old ERP with two deliveries: nobody ever said which item went on which. */
    #[Test]
    public function an_old_order_without_items_on_the_delivery_is_asked_about(): void
    {
        $deal = $this->exampleOrder();
        $deal->lines()->update(['consignment_id' => null]);
        $sea = $deal->consignments()->where('mode', 'sea')->sole();

        $this->page($sea)->assertSee('Which of its items are on it?')->assertSee($deal->number);
    }

    // ------------------------------------------------- the way to it

    #[Test]
    public function a_new_delivery_opens_its_page(): void
    {
        $page = $this->press('delivery', [], ['mode' => 'air_battery', 'days' => '9']);
        $page->assertRedirect(Delivery::getUrl(['delivery' => Consignment::query()->sole()->id]));
    }

    #[Test]
    public function the_search_finds_a_delivery_by_the_name_on_the_screen(): void
    {
        $sea = $this->delivery();
        $own = $this->delivery(['arranged_by' => 'client', 'cargo_name' => 'Zagros Cargo']);

        Livewire::test(GlobalSearch::class)->set('search', 'sea 1')->assertSee("/erp/new/deliveries/{$sea->id}", false)->assertDontSee("/erp/new/deliveries/{$own->id}", false);
        Livewire::test(GlobalSearch::class)->set('search', 'zagros')->assertSee("/erp/new/deliveries/{$own->id}", false);
    }
}
