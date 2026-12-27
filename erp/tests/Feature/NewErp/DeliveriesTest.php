<?php

namespace Tests\Feature\NewErp;

use App\Models\DealCharge;
use App\Models\DealLine;
use App\Services\Deals\DealWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class DeliveriesTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function writer(): ConsignmentWriter
    {
        return app(ConsignmentWriter::class);
    }

    private function boughtItem(string $client, string $what, array $order = []): DealLine
    {
        return $this->item($this->order($order + ['customer_id' => $this->client($client)->id]), [
            'description' => $what, 'unit_price' => 100, 'costs_nothing' => true, 'bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10',
        ]);
    }

    private function profit(DealLine $line): Profit
    {
        return Profit::of($line->deal()->first());
    }

    public function test_a_new_delivery_gets_a_number_and_the_days_of_the_last_one(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $first = $this->writer()->open(['mode' => 'sea']);
        $this->assertSame(['Sea 1', 'awaiting', 'me', null], [$first->name(), $first->status, $first->arranged_by, $first->expected_days]);

        $first->update(['status' => 'arrived', 'shipped_at' => '2026-10-01', 'arrived_at' => '2026-11-14']);
        $this->assertSame(44, $this->writer()->open(['mode' => 'sea'])->expected_days);
        $this->assertSame(['Air 1', null], [($air = $this->writer()->open(['mode' => 'air_battery']))->name(), $air->expected_days]);
        $this->assertSame(['Sea MSKU-9', 30], [($typed = $this->writer()->open(['mode' => 'sea', 'tracking_number' => ' MSKU-9 ', 'expected_days' => 30]))->name(), $typed->expected_days]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('There is a delivery with this number already');
        $this->writer()->open(['mode' => 'sea', 'tracking_number' => 'MSKU-9']);
    }

    public function test_the_parts_of_three_clients_are_typed_and_what_is_left_is_shown(): void
    {
        [$a, $b, $c] = [$this->boughtItem('Client A', 'Fabric'), $this->boughtItem('Client B', 'Chairs'), $this->boughtItem('Client C', 'Tiles')];
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a, $b, $c]));
        $this->writer()->bill($sea, '260', 'USD');
        $this->writer()->part($sea, $a->deal()->first(), '90');
        $this->writer()->part($sea, $b->deal()->first(), '130');

        $this->assertSame('40.0000', $this->writer()->leftToDivide($sea->fresh())->amount);
        $this->assertSame(['90.0000', '130.0000', '0.0000'], [$this->profit($a)->delivery->amount, $this->profit($b)->delivery->amount, $this->profit($c)->delivery->amount]);
        $this->assertSame(['Sea 1: the cost is a guess'], $this->profit($a)->open);
        $this->assertSame(['Sea 1: no cost yet'], $this->profit($c)->open);

        $this->writer()->part($sea, $c->deal()->first(), '0');
        $this->writer()->bill($sea->fresh(), '260', 'USD', real: true);
        $this->assertSame([], $this->profit($c)->open);
        $this->assertSame('90.0000', $this->profit($a)->delivery->amount);
    }

    public function test_one_order_alone_gets_the_whole_bill_until_another_joins(): void
    {
        $a = $this->boughtItem('Client A', 'Fabric');
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a]));
        $this->writer()->bill($sea, '90', 'USD');
        $this->assertSame('90.0000', $this->profit($a)->delivery->amount);

        // typed on the order page, it is the bill
        $this->writer()->part($sea->fresh(), $a->deal()->first(), '95');
        $this->assertSame('95.0000', $sea->fresh()->freight_amount);

        $this->writer()->bill($sea->fresh(), '100', 'USD');
        $this->writer()->put($sea->fresh(), collect([$this->boughtItem('Client B', 'Chairs')]));
        $this->assertSame('100.0000', $this->writer()->leftToDivide($sea->fresh())->amount);
        $this->assertSame(['Sea 1: no cost yet'], $this->profit($a)->open);
    }

    public function test_a_part_typed_on_an_order_stays_when_another_order_joins(): void
    {
        [$a, $again, $b] = [$this->boughtItem('Client A', 'Fabric'), null, $this->boughtItem('Client B', 'Chairs')];
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a]));
        $this->writer()->part($sea, $a->deal()->first(), '90');

        // one more item of the same order, then another client
        $again = $this->item($a->deal()->first(), ['description' => 'Thread', 'bought_at' => '2026-10-02']);
        $this->writer()->put($sea->fresh(), collect([$again]));
        $this->writer()->put($sea->fresh(), collect([$b]));
        $this->assertSame('90.0000', $sea->deals()->find($a->deal_id)->pivot->freight_share_base);

        // a guess of the whole bill is never less than its parts
        $this->writer()->part($sea->fresh(), $b->deal()->first(), '130');
        $this->assertSame('220.0000', $sea->fresh()->freight_amount);
        $this->assertTrue($this->writer()->leftToDivide($sea->fresh())->isZero());

        // the real bill is what the cargo company wrote
        $this->writer()->bill($sea->fresh(), '200', 'USD', true);
        $this->writer()->part($sea->fresh(), $b->deal()->first(), '140');
        $this->assertSame('200.0000', $sea->fresh()->freight_amount);
        $this->assertSame('-30.0000', $this->writer()->leftToDivide($sea->fresh())->amount);
    }

    public function test_a_bill_in_dinars_follows_the_rate_of_the_order(): void
    {
        $a = $this->boughtItem('Client A', 'Fabric');
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a]));
        $this->writer()->bill($sea, '148000', 'IQD');
        $this->assertSame('100.0000', $this->profit($a)->delivery->amount);

        $deal = $a->deal()->first();
        $deal->update(['iqd_usd_rate' => 1600]);
        app(DealWriter::class)->sync($deal);
        $this->assertSame('92.5000', $this->profit($a)->delivery->amount);
    }

    #[DataProvider('prices')]
    public function test_what_the_client_pays_for_a_delivery(string $currency, string $cost, string $method, ?string $value, ?string $quantity, string $expected): void
    {
        $line = $this->boughtItem('Client A', 'Fabric', ['sell_currency' => $currency]);
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$line]));
        $this->writer()->bill($sea, $cost, 'USD');
        $charge = $this->writer()->charge($line->deal()->first(), $sea, 'delivery', $method, $value, $quantity);

        $this->assertSame($expected, $charge->amount);
        $this->assertSame('Delivery by sea: Fabric', $charge->name());
    }

    public static function prices(): array
    {
        return [
            'an amount' => ['USD', '80', 'typed', '120', null, '120.0000'],
            'cost and a percent' => ['USD', '80', 'cost_plus_percent', '25', null, '100.0000'],
            'cost and an amount' => ['USD', '80', 'cost_plus_amount', '30', null, '110.0000'],
            'per kilo' => ['USD', '80', 'per_kg', '2.5', '40', '100.0000'],
            'per cubic metre' => ['USD', '80', 'per_cbm', '180', '1.25', '225.0000'],
            'exactly the cost' => ['USD', '80.55', 'exact', null, null, '80.5500'],
            'dinars go up to the next 250' => ['IQD', '81', 'cost_plus_percent', '25', null, '150000.0000'],
            'exactly the cost in dinars' => ['IQD', '81', 'exact', null, null, '119880.0000'],
        ];
    }

    public function test_a_price_that_follows_the_cost_changes_with_it_until_it_is_left_as_it_is(): void
    {
        $line = $this->boughtItem('Client A', 'Fabric');
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$line]));
        $this->writer()->bill($sea, '80', 'USD');
        $this->writer()->charge($line->deal()->first(), $sea, 'delivery', 'cost_plus_percent', '25');

        $this->writer()->bill($sea->fresh(), '90', 'USD', real: true);
        $this->assertSame(['112.5000', '112.5000'], [DealCharge::first()->amount, DealCharge::first()->amount_base]);

        DealCharge::first()->keepAs('100');
        $this->writer()->bill($sea->fresh(), '95', 'USD', real: true);
        $this->assertSame(['typed', '100.0000'], [DealCharge::first()->method, DealCharge::first()->amount]);
    }

    public function test_a_price_that_follows_the_cost_is_right_after_other_goods_joined_and_left(): void
    {
        [$a, $b] = [$this->boughtItem('Client A', 'Fabric'), $this->boughtItem('Client B', 'Chairs')];
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a]));
        $this->writer()->bill($sea, '80', 'USD');
        $this->writer()->charge($a->deal()->first(), $sea, 'delivery', 'cost_plus_percent', '25');

        // now the bill has to be divided, nobody knows A's part yet
        $this->writer()->put($sea->fresh(), collect([$b]));
        $this->assertSame(['0.0000', '0.0000'], [$this->profit($a)->delivery->amount, DealCharge::sole()->amount]);

        $this->writer()->takeOff(collect([$b]));
        $this->assertSame(['80.0000', '100.0000'], [$this->profit($a)->delivery->amount, DealCharge::sole()->amount]);
    }

    public function test_a_deleted_order_leaves_the_bill_to_the_one_that_stays_and_takes_its_part_back_with_undo(): void
    {
        [$a, $b] = [$this->boughtItem('Client A', 'Fabric'), $this->boughtItem('Client B', 'Chairs')];
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a, $b]));
        $this->writer()->bill($sea, '220', 'USD', real: true);
        $this->writer()->charge($a->deal()->first(), $sea, 'delivery', 'cost_plus_percent', '20');
        $ofA = fn (): array => [$this->profit($a)->delivery->amount, DealCharge::sole()->amount, $this->writer()->leftToDivide($sea->fresh())->amount];

        // no part is typed yet
        ($second = $b->deal()->first())->delete();
        $this->assertSame(['220.0000', '264.0000', '0.0000'], $ofA());
        $second->restore();
        $this->assertSame(['0.0000', '0.0000', '220.0000'], $ofA());

        $this->writer()->part($sea->fresh(), $a->deal()->first(), '90');
        $this->writer()->part($sea->fresh(), $b->deal()->first(), '130');
        ($second = $b->deal()->first())->delete();
        $this->assertSame(['220.0000', '264.0000', '0.0000'], $ofA());
        $second->restore();
        $this->assertSame(['90.0000', '108.0000', '0.0000'], $ofA());
        $this->assertSame('130.0000', $this->profit($b)->delivery->amount);
    }

    public function test_a_delivery_is_done_without_the_goods_of_a_deleted_order(): void
    {
        [$a, $b] = [$this->boughtItem('Client A', 'Fabric'), $this->boughtItem('Client B', 'Chairs')];
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a, $b]));
        $this->writer()->move($sea, 'arrived');
        ($second = $b->deal()->first())->delete();

        ItemSteps::move(collect([$a]), 'handed_over');
        $this->assertSame('delivered', $sea->fresh()->status);

        // its goods went along, so it is right when the order comes back
        $second->restore();
        $this->assertSame('handed_over', ItemSteps::of($b->fresh('consignment')));
    }

    public function test_there_is_one_price_for_each_delivery_and_emptying_it_takes_it_away(): void
    {
        $line = $this->boughtItem('Client A', 'Fabric');
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$line]));
        $deal = $line->deal()->first();

        $this->writer()->charge($deal, $sea, 'delivery', 'typed', '100');
        $this->writer()->charge($deal, $sea, 'delivery', 'typed', '120', label: 'Fast delivery');
        $this->assertSame(['120.0000', 'Fast delivery'], [DealCharge::sole()->amount, DealCharge::sole()->name()]);

        $this->assertNull($this->writer()->charge($deal, $sea, 'delivery', 'typed', null));
        $this->assertSame(0, DealCharge::count());
        $this->assertSame('100.0000', $this->profit($line)->income->amount);
    }

    public function test_the_clients_own_cargo_costs_nothing_and_ends_at_its_warehouse(): void
    {
        $line = $this->boughtItem('Client A', 'Fabric');
        $cargo = $this->writer()->put($this->writer()->open(['arranged_by' => 'client', 'cargo_name' => 'Zagros Cargo']), collect([$line]));
        $this->writer()->charge($line->deal()->first(), $cargo, 'handling', 'typed', '25');

        $this->assertSame('Zagros Cargo', $cargo->name());
        $this->assertSame('Handling', DealCharge::sole()->name());
        $this->assertSame([], $this->profit($line)->open);
        $this->assertSame('125.0000', $this->profit($line)->profit->amount);

        $this->writer()->move($cargo->fresh(), 'delivered');
        $this->assertSame('Given to their cargo', ItemSteps::name($line->fresh('consignment')));
        $this->assertSame("The client's own cargo", $this->writer()->open(['arranged_by' => 'client'])->name());
    }

    public function test_a_delivery_goes_on_and_back_with_its_dates(): void
    {
        $this->travelTo('2026-11-20 09:00:00');
        $line = $this->item($this->order());
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$line]));
        $dates = fn () => array_map(fn ($d) => $d?->toDateString(), [$sea->refresh()->shipped_at, $sea->arrived_at, $sea->delivered_at, $line->refresh()->handed_over_at]);

        $this->writer()->move($sea, 'in_transfer');
        $this->travelTo('2026-12-20 09:00:00');
        $this->writer()->move($sea, 'delivered');
        $this->assertSame(['2026-11-20', '2026-12-20', '2026-12-20', '2026-12-20'], $dates());

        $this->writer()->move($sea, 'arrived');
        $this->assertSame(['2026-11-20', '2026-12-20', null, null], $dates());

        $this->writer()->move($sea, 'awaiting');
        $this->assertSame([null, null, null, null], $dates());
    }

    public function test_an_order_leaves_a_delivery_with_its_last_item_unless_money_was_typed(): void
    {
        [$a, $b] = [$this->boughtItem('Client A', 'Fabric'), $this->boughtItem('Client B', 'Chairs')];
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$a, $b]));
        $this->writer()->part($sea, $b->deal()->first(), '130');

        $this->writer()->takeOff(collect([$a, $b]));
        $this->assertSame([$b->deal_id], $sea->deals()->pluck('deals.id')->all());
        $this->assertSame([null, null], DealLine::query()->pluck('consignment_id')->all());
    }

    public function test_batteries_in_ordinary_air_cargo_are_a_warning_not_a_wall(): void
    {
        $line = $this->boughtItem('Client A', 'Speaker');
        $line->update(['contains_battery' => true]);
        $air = $this->writer()->put($this->writer()->open(['mode' => 'air_no_battery']), collect([$line]));

        $this->assertSame($air->id, $line->fresh()->consignment_id);
        $this->assertCount(1, $this->writer()->warnings($air->fresh()));

        // only the items on this delivery, not everything in the order
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$line->fresh()]));
        $this->writer()->put($air->fresh(), collect([$this->item($line->deal()->first(), ['description' => 'Chair'])]));
        $this->assertCount(0, $this->writer()->warnings($air->fresh()));
        $this->assertCount(0, $this->writer()->warnings($sea->fresh()));
    }

    public function test_a_delivery_in_the_trash_takes_its_cost_and_its_price_with_it(): void
    {
        $line = $this->boughtItem('Client A', 'Fabric');
        $sea = $this->writer()->put($this->writer()->open(['mode' => 'sea']), collect([$line]));
        $this->writer()->bill($sea, '80', 'USD');
        $this->writer()->charge($line->deal()->first(), $sea, 'delivery', 'typed', '120');
        $this->assertSame('140.0000', $this->profit($line)->profit->amount);

        $sea->delete();
        $this->assertSame('100.0000', $this->profit($line)->profit->amount);
        $this->assertSame(['Fabric: no delivery yet'], $this->profit($line)->open);

        $sea->restore();
        $this->assertSame('140.0000', $this->profit($line)->profit->amount);
    }
}
