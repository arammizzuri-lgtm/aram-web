<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\DealLine;
use App\Services\Deals\ItemSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class StepsTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function step(DealLine $line): string
    {
        return ItemSteps::of($line->fresh('consignment'));
    }

    public function test_the_first_fact_that_fits_is_the_step(): void
    {
        $line = $this->item($this->order());
        $this->assertSame('to_buy', $this->step($line));

        $sea = Consignment::create(['tracking_number' => 'Sea-2026-0001', 'mode' => 'sea', 'status' => 'awaiting']);
        $line->update(['consignment_id' => $sea->id]);
        $this->assertSame('to_buy', $this->step($line));

        $line->update(['bought_at' => '2026-10-02']);
        $this->assertSame('bought', $this->step($line));

        $line->update(['in_china_at' => '2026-10-10']);
        $this->assertSame('in_china', $this->step($line));

        $sea->update(['status' => 'in_transfer']);
        $this->assertSame('on_the_way', $this->step($line));

        $sea->update(['status' => 'arrived']);
        $this->assertSame('arrived', $this->step($line));

        $sea->delete();
        $this->assertSame('in_china', $this->step($line));

        $line->update(['handed_over_at' => '2026-11-20']);
        $this->assertSame('handed_over', $this->step($line));
    }

    /** @return list<?string> bought, in China, handed over, on the delivery */
    private function dates(DealLine $line): array
    {
        $line = $line->fresh('consignment');

        return [$line->bought_at?->toDateString(), $line->in_china_at?->toDateString(), $line->handed_over_at?->toDateString(), $line->consignment?->name()];
    }

    private function move(string $to, DealLine ...$lines): void
    {
        ItemSteps::move(collect($lines), $to);
    }

    public function test_jumping_over_steps_fills_in_the_ones_before(): void
    {
        $this->travelTo('2026-11-20 09:00:00');
        $line = $this->item($this->order());

        ItemSteps::move(collect([$line]), 'arrived', 'air_no_battery');
        $this->assertSame('arrived', $this->step($line));
        $this->assertSame(['2026-11-20', '2026-11-20', null, 'Air 1'], $this->dates($line));

        $delivery = Consignment::first();
        $this->assertSame(['2026-11-20', '2026-11-20', null], [$delivery->shipped_at->toDateString(), $delivery->arrived_at->toDateString(), $delivery->delivered_at]);
        $this->assertSame([$line->deal_id], $delivery->deals()->pluck('deals.id')->all());
    }

    public function test_a_date_that_is_known_is_never_overwritten(): void
    {
        $this->travelTo('2026-11-20 09:00:00');
        $line = $this->item($this->order(), ['bought_at' => '2026-10-02']);
        $this->move('in_china', $line);
        $this->assertSame(['2026-10-02', '2026-11-20', null, null], $this->dates($line));
    }

    public function test_going_back_clears_the_later_steps_and_leaves_a_delivery_that_is_gone(): void
    {
        $line = $this->exampleOrder()->lines()->where('description', 'Fabric')->first();
        $this->move('bought', $line);
        $this->assertSame(['2026-10-02', null, null, null], $this->dates($line));

        $this->move('to_buy', $line);
        $this->assertSame([null, null, null, null], $this->dates($line));
    }

    public function test_going_back_while_the_delivery_is_still_collecting_stays_on_it(): void
    {
        $line = $this->exampleOrder()->lines()->where('description', 'Fabric')->first();
        Consignment::query()->update(['status' => 'awaiting']);
        $this->move('bought', $line);
        $this->assertSame(['2026-10-02', null, null, 'Sea 7'], $this->dates($line));
    }

    public function test_a_delivery_moves_with_all_its_items(): void
    {
        $this->travelTo('2026-11-20 09:00:00');
        $deal = $this->order();
        $sea = Consignment::create(['tracking_number' => 'Sea-2026-0003', 'mode' => 'sea', 'status' => 'awaiting']);
        [$a, $b] = [$this->item($deal, ['consignment_id' => $sea->id]), $this->item($deal, ['consignment_id' => $sea->id])];

        $this->move('on_the_way', $a);
        $this->assertSame(['on_the_way', 'on_the_way'], [$this->step($a), $this->step($b)]);
        $this->assertSame(['2026-11-20', '2026-11-20', null, 'Sea 3'], $this->dates($b));

        $this->move('in_china', $a);
        $this->assertSame(['in_china', 'on_the_way'], [$this->step($a), $this->step($b)]);
        $this->assertNull($a->fresh()->consignment_id);
    }

    public function test_clients_collect_on_different_days_and_the_last_one_finishes_the_delivery(): void
    {
        $deal = $this->order();
        $sea = Consignment::create(['tracking_number' => 'Sea-2026-0003', 'mode' => 'sea', 'status' => 'arrived']);
        [$a, $b] = [$this->item($deal, ['consignment_id' => $sea->id]), $this->item($deal, ['consignment_id' => $sea->id])];

        $this->move('handed_over', $a);
        $this->assertSame(['handed_over', 'arrived', 'arrived'], [$this->step($a), $this->step($b), $sea->fresh()->status]);

        $this->move('handed_over', $b);
        $this->assertSame('delivered', $sea->fresh()->status);

        $this->move('arrived', $b);
        $this->assertSame(['handed_over', 'arrived', 'arrived'], [$this->step($a), $this->step($b), $sea->fresh()->status]);
        $this->assertNull($sea->fresh()->delivered_at);
    }

    public function test_an_item_can_be_handed_over_without_any_delivery(): void
    {
        $line = $this->item($this->order());
        $this->move('handed_over', $line);
        $this->assertSame('handed_over', $this->step($line));
        $this->assertSame(0, Consignment::count());
    }

    public function test_the_next_step_and_its_name(): void
    {
        $deal = $this->order();
        $line = $this->item($deal);
        $next = fn (DealLine $line) => ItemSteps::next($line->fresh('consignment'));

        $steps = [];
        while (($step = $next($line)) !== null) {
            $steps[] = $step;
            $this->move($step, $line);
        }
        $this->assertSame(['bought', 'in_china', 'on_the_way', 'arrived', 'handed_over'], $steps);

        // the client's own cargo: the work is done at its warehouse
        $cargo = Consignment::create(['tracking_number' => 'Cargo-1', 'mode' => 'sea', 'status' => 'awaiting', 'arranged_by' => 'client', 'cargo_name' => 'Zagros Cargo']);
        $line = $this->item($deal, ['consignment_id' => $cargo->id, 'in_china_at' => '2026-10-10']);
        $this->assertSame(['handed_over', 'Collecting in China'], [$next($line), ItemSteps::name($line->fresh('consignment'))]);
        $this->assertSame(['to_buy' => 'To buy', 'bought' => 'Bought', 'in_china' => 'Collecting in China', 'handed_over' => 'Given to their cargo'], ItemSteps::for($line->fresh('consignment')));
        $this->move('handed_over', $line);
        $this->assertSame([null, 'Given to their cargo', 'delivered'], [$next($line), ItemSteps::name($line->fresh('consignment')), $cargo->fresh()->status]);
    }
}
