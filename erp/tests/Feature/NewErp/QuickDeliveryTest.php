<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ToggleButtons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

class QuickDeliveryTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function step(object $line): string
    {
        return ItemSteps::of($line->fresh('consignment'));
    }

    /** @return array<int|string, string> */
    private function choices(object $page, string $box): array
    {
        $found = [];
        $page->assertFormFieldExists($box, checkFieldUsing: function (CheckboxList|ToggleButtons $field) use (&$found): bool {
            $found = $field->getOptions();

            return true;
        });

        return $found;
    }

    #[Test]
    public function items_go_on_a_new_delivery(): void
    {
        $deal = $this->order();
        [$lamp, $chair, $table] = [
            $this->item($deal, ['description' => 'Lamp', 'in_china_at' => '2026-10-05']),
            $this->item($deal, ['description' => 'Chair', 'bought_at' => '2026-10-05']),
            $this->item($deal, ['description' => 'Table', 'handed_over_at' => '2026-10-05']),
        ];

        $page = $this->open('putOn', ['deal' => $deal->id])
            ->assertSchemaStateSet(['items' => [$lamp->id, $chair->id], 'delivery' => 'new:sea', 'where' => 'same']);
        $this->assertSame([$lamp->id => 'Lamp', $chair->id => 'Chair'], $this->choices($page, 'items'));
        $page->fillForm(['items' => []])->callMountedAction()->assertHasFormErrors(['items' => 'required']);

        $this->press('putOn', ['deal' => $deal->id], ['delivery' => 'new:air_no_battery', 'days' => '12']);
        $delivery = Consignment::query()->sole();
        $this->assertSame(['air_no_battery', 12, 'awaiting', 2], [$delivery->mode, $delivery->expected_days, $delivery->status, $delivery->lines()->count()]);
        $this->assertSame(['in_china', 'bought', 'handed_over'], [$this->step($lamp), $this->step($chair), $this->step($table)]);
    }

    #[Test]
    public function the_next_step_of_one_item_says_that_it_left(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'in_china_at' => '2026-10-05']);
        $chair = $this->item($deal, ['description' => 'Chair']);

        $this->open('putOn', ['deal' => $deal->id, 'line' => $lamp->id, 'left' => true])->assertSchemaStateSet(['items' => [$lamp->id], 'where' => 'left']);
        $this->press('putOn', ['deal' => $deal->id, 'line' => $lamp->id, 'left' => true]);

        $this->assertSame(['on_the_way', 'to_buy'], [$this->step($lamp), $this->step($chair)]);
        $this->assertNotNull(Consignment::query()->sole()->shipped_at);
    }

    #[Test]
    public function or_on_one_that_is_still_open(): void
    {
        $writer = app(ConsignmentWriter::class);
        $sea = $writer->open(['mode' => 'sea', 'expected_days' => 45]);
        $gone = $writer->move($writer->open(['mode' => 'sea']), 'in_transfer');
        $writer->move($writer->open(['mode' => 'air_battery']), 'arrived');
        $writer->open(['arranged_by' => 'client', 'cargo_name' => 'Zagros Cargo']);
        $deal = $this->order();
        $chair = $this->item($deal, ['description' => 'Chair', 'bought_at' => '2026-10-05']);

        $page = $this->open('putOn', ['deal' => $deal->id])->assertSchemaStateSet(['delivery' => (string) $sea->id]);
        $this->assertSame([(string) $sea->id => 'Sea 1, collecting in China', (string) $gone->id => 'Sea 2, on the way, day 0',
            'new:sea' => 'New, by sea', 'new:air_no_battery' => 'New, by air', 'new:air_battery' => 'New, by air with battery'], $this->choices($page, 'delivery'));

        $page->assertFormFieldIsHidden('days')->assertFormFieldIsVisible('where')
            ->fillForm(['delivery' => (string) $gone->id])->assertFormFieldIsHidden('where')
            ->fillForm(['delivery' => (string) $sea->id, 'where' => 'in_china'])->callMountedAction();
        $this->assertSame([$sea->id, 'in_china', 4], [$chair->fresh()->consignment_id, $this->step($chair), Consignment::query()->count()]);
    }

    #[Test]
    public function a_battery_by_air_is_only_a_warning(): void
    {
        $deal = $this->order();
        $lock = $this->item($deal, ['description' => 'Door lock', 'contains_battery' => true]);

        $page = $this->open('putOn', ['deal' => $deal->id])->assertMountedActionModalDontSee('has a battery')
            ->fillForm(['delivery' => 'new:air_no_battery'])->assertMountedActionModalSee('Door lock has a battery')
            ->fillForm(['delivery' => 'new:air_battery'])->assertMountedActionModalDontSee('has a battery');
        $page->fillForm(['delivery' => 'new:air_no_battery'])->callMountedAction()->assertDispatched('erp-changed');
        $this->assertNotNull($lock->fresh()->consignment_id);
    }

    #[Test]
    public function the_clients_own_cargo(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100, 'bought_at' => '2026-10-05']);
        $chair = $this->item($deal, ['description' => 'Chair', 'unit_price' => 100]);

        $this->press('ownCargo', ['deal' => $deal->id], ['cargo_name' => 'Zagros Cargo', 'items' => [$lamp->id], 'fee' => '25']);
        $delivery = Consignment::query()->sole();
        $this->assertSame(['client', 'Zagros Cargo', 25.0, 225.0], [$delivery->arranged_by, $delivery->name(), (float) $deal->charges()->sole()->amount, Profit::of($deal->fresh())->income->toFloat()]);
        $this->assertSame([], Profit::of($deal->fresh())->delivery->isZero() ? [] : ['a delivery cost']);

        // the rest later, on the same one; the fee stands
        $this->open('ownCargo', ['deal' => $deal->id])->assertSchemaStateSet(['cargo_name' => 'Zagros Cargo', 'items' => [$chair->id], 'fee' => '25']);
        $this->press('ownCargo', ['deal' => $deal->id]);
        $this->assertSame([1, 2, 25.0], [Consignment::query()->count(), $delivery->lines()->count(), (float) $deal->charges()->sole()->amount]);
    }

    #[Test]
    public function what_a_delivery_costs_me_and_what_the_client_pays(): void
    {
        $deal = $this->exampleOrder();
        $sea = $deal->consignments()->where('mode', 'sea')->sole();
        $about = ['deal' => $deal->id, 'delivery' => $sea->id];
        $charge = fn (): DealCharge => $deal->charges()->where('consignment_id', $sea->id)->sole();

        $this->open('deliveryMoney', $about)->assertSchemaStateSet(['cost' => '90', 'currency' => 'USD', 'real' => 'guess', 'price' => '120', 'method' => 'typed'])
            ->assertFormFieldIsHidden('quantity')->assertMountedActionModalSee('The client pays $120. You earn $30 on it');

        $page = $this->open('deliveryMoney', $about)->fillForm(['cost' => '100', 'real' => 'real', 'method' => 'cost_plus_percent', 'price' => '25']);
        $page->assertMountedActionModalSee('The client pays $125. You earn $25 on it');
        $this->assertSame('90.0000', $sea->fresh()->freight_amount);
        $page->callMountedAction()->assertDispatched('erp-changed');
        $this->assertSame([true, 100.0, 125.0, 529.0], [$sea->fresh()->is_real_cost, (float) $sea->fresh()->freight_amount, (float) $charge()->amount, Profit::of($deal->fresh())->profit->toFloat()]);

        $this->press('deliveryMoney', $about, ['method' => 'per_kg', 'price' => '2.5', 'quantity' => '60']);
        $this->assertSame([150.0, '60.0000'], [(float) $charge()->amount, $charge()->method_quantity]);
        $this->open('deliveryMoney', $about)->fillForm(['method' => 'exact'])->assertSchemaStateSet(['price' => null]);   // "The same as", "My cost"
        $this->press('deliveryMoney', $about, ['method' => 'exact']);
        $this->assertSame(100.0, (float) $charge()->amount);

        // nothing typed: no price, and the cost is not known again
        $this->press('deliveryMoney', $about, ['cost' => '', 'method' => 'typed', 'price' => '']);
        $this->assertSame([null, 1], [$sea->fresh()->freight_amount, $deal->charges()->count()]);
    }

    #[Test]
    public function an_item_on_the_wrong_delivery_is_taken_off_there(): void
    {
        $deal = $this->exampleOrder();
        [$crystals, $fabric] = $deal->lines()->with('consignment')->orderBy('id')->get();
        $lamp = $this->item($deal, ['description' => 'Lamp']);
        $sea = $fabric->consignment;

        $page = $this->open('deliveryMoney', ['deal' => $deal->id, 'delivery' => $sea->id])->assertSchemaStateSet(['items' => [$fabric->id]]);
        $this->assertSame([$fabric->id => 'Fabric', $lamp->id => 'Lamp'], $this->choices($page, 'items'));
        $page->fillForm(['items' => [$lamp->id]])->callMountedAction();
        $this->assertSame([null, $sea->id], [$fabric->fresh()->consignment_id, $lamp->fresh()->consignment_id]);

        // nothing of this order on it any more: neither its cost nor its price
        $this->press('deliveryMoney', ['deal' => $deal->id, 'delivery' => $sea->id], ['items' => []]);
        $this->assertSame([[], 0], [$sea->deals()->pluck('deals.id')->all(), $deal->charges()->where('consignment_id', $sea->id)->count()]);
        $this->assertNotNull($crystals->fresh()->consignment_id);
    }

    #[Test]
    public function the_real_cost_can_be_typed_after_everything_is_handed_over(): void
    {
        $deal = $this->exampleOrder();
        $sea = $deal->consignments()->where('mode', 'sea')->sole();
        ItemSteps::move($deal->lines()->get(), 'handed_over');

        $this->press('deliveryMoney', ['deal' => $deal->id, 'delivery' => $sea->id], ['cost' => '100', 'real' => 'real']);
        $this->assertSame([100.0, true, 1, 1], [(float) $sea->fresh()->freight_amount, $sea->fresh()->is_real_cost, $sea->lines()->count(), $deal->charges()->where('consignment_id', $sea->id)->count()]);
    }

    /** An order of the old ERP with two deliveries: nobody ever said which item went on which. */
    #[Test]
    public function an_old_order_whose_items_are_on_no_delivery_keeps_its_cost(): void
    {
        $deal = $this->exampleOrder();
        $sea = $deal->consignments()->where('mode', 'sea')->sole();
        $deal->lines()->update(['consignment_id' => null]);

        $this->press('deliveryMoney', ['deal' => $deal->id, 'delivery' => $sea->id], ['cost' => '100', 'real' => 'real']);
        $this->assertSame([100.0, true, 1], [(float) $sea->fresh()->freight_amount, $sea->fresh()->is_real_cost, $deal->charges()->where('consignment_id', $sea->id)->count()]);
    }

    #[Test]
    public function a_part_of_a_shared_delivery(): void
    {
        $deal = $this->exampleOrder();
        $sea = $deal->consignments()->where('mode', 'sea')->sole();
        $other = $this->order(['customer_id' => $this->client('Client B')->id]);
        app(ConsignmentWriter::class)->put($sea, collect([$this->item($other)]));

        $this->open('deliveryMoney', ['deal' => $other->id, 'delivery' => $sea->id])->assertMountedActionModalSee("{$sea->name()}, Client B");
        $this->press('deliveryMoney', ['deal' => $other->id, 'delivery' => $sea->id], ['cost' => '130', 'price' => '160']);
        $this->assertSame([90.0, 130.0], $sea->deals()->orderBy('deals.id')->get()->map(fn (Deal $deal) => (float) $deal->pivot->freight_share)->all());
        $this->assertSame([220.0, 30.0], [(float) $sea->fresh()->freight_amount, Profit::of($other->fresh())->profit->toFloat()]);
    }

    #[Test]
    public function a_new_delivery_by_itself(): void
    {
        $this->press('delivery', [], ['mode' => 'air_battery', 'tracking_number' => 'AWB 555', 'days' => '9']);
        $delivery = Consignment::query()->sole();
        $this->assertSame(['air_battery', 'Air AWB 555', 9], [$delivery->mode, $delivery->name(), $delivery->expected_days]);

        $this->assertRefused($this->open('delivery')->fillForm(['mode' => 'sea', 'tracking_number' => 'AWB 555']), 'There is a delivery with this number already');
    }
}
