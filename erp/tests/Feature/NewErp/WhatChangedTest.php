<?php

namespace Tests\Feature\NewErp;

use App\Erp\Menu;
use App\Erp\Pages\Home;
use App\Erp\Pages\WhatChanged;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\FillsTheOldWay;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** The page that shows, once, every old number that is different now, and asks what only the owner knows. */
class WhatChangedTest extends TestCase
{
    use FillsTheOldWay, MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 10:00:00');
    }

    private function bringOldOrders(): void
    {
        $this->fillTheOldWay();
        $this->bringAlong();
    }

    private function page(): Testable
    {
        return Livewire::test(WhatChanged::class);
    }

    private function number(string $order): string
    {
        return Deal::withTrashed()->findOrFail($this->id[$order])->number;
    }

    /** As the old page left it: no order, and typed on that day. */
    private function cost(string $what, string $typed, array $more = []): int
    {
        return $this->old('expenses', $more + ['number' => 'EXP-'.str($what)->slug(), 'expense_category_id' => ExpenseCategory::where('code', 'CUSTOMS')->value('id'), 'description' => $what,
            'expense_date' => '2026-12-01', 'amount' => 40, 'currency' => 'USD', 'exchange_rate' => 1, 'base_amount' => 40, 'status' => 'paid', 'created_at' => $typed]);
    }

    // -------------------------------------------------- the numbers

    #[Test]
    public function every_changed_order_stands_there_with_both_numbers_and_the_reason(): void
    {
        $this->bringOldOrders();

        $this->page()->assertSeeTextInOrder([
            'My profit on old orders', '$1,782.24', 'It was $2,205.',
            'Kawa', $this->number('offer'), '1 Sep', 'an offer nobody accepted −$500', '$0', 'was $500',
            'Kawa', $this->number('example'), '1 Jun', 'delivery invoices +$200,', 'sending money to China −$16', '$534', 'was $350',
            'Kawa', $this->number('cancelled'), '2 Sep', 'money lost on a cancelled order −$100', '−$100', 'was $0',
            'Dara', $this->number('dinars'), '1 Aug', 'dinar rate on the day they paid −$6.76', '$493.24', 'was $500',
        ])->assertDontSeeText($this->number('newer'));
    }

    #[Test]
    public function every_changed_client_stands_there_too(): void
    {
        $this->bringOldOrders();

        $this->page()->assertSeeTextInOrder([
            'What clients owe me',
            'Soran', 'a dinar payment had no rate +$147,900', '$50', 'was −$147,850',
            'Dara', 'dinars paid at another rate −$6.76', '$0', 'was $6.76',
        ])->assertDontSeeText('Hiwa');
    }

    #[Test]
    public function a_line_leads_to_its_order_or_client(): void
    {
        $this->bringOldOrders();

        DB::table('customers')->where('id', $this->id['Dara'])->update(['name' => 'Dara <b>& sons</b>']);

        $this->page()->assertSee("/orders/{$this->id['example']}\"", false)->assertSee("/clients/{$this->id['Dara']}\"", false)
            ->assertSee('<span class="is-whole">−$6.76</span>', false)->assertSee('Dara <b>& sons</b>');
    }

    #[Test]
    public function less_than_a_dollar_is_only_counted(): void
    {
        $this->bringOldOrders();
        $this->page()->assertDontSeeText('less than $1');

        DB::table('old_numbers')->where(['kind' => 'order', 'record_id' => $this->id['newer']])->update(['now' => DB::raw('was + 0.4')]);
        $this->page()->assertSeeText('1 more moved by less than $1: rounding.')->assertDontSeeText($this->number('newer'));

        DB::table('old_numbers')->where(['kind' => 'order', 'record_id' => $this->id['older']])->update(['now' => DB::raw('was - 0.99')]);
        $this->page()->assertSeeText('2 more moved by less than $1: rounding.');
    }

    #[Test]
    public function an_order_that_was_deleted_since_is_left_out(): void
    {
        $this->bringOldOrders();
        Deal::findOrFail($this->id['offer'])->delete();

        $this->page()->assertDontSeeText($this->number('offer'))->assertSeeText('It was $1,705.');
    }

    // -------------------------------------------------- what only the owner knows

    #[Test]
    public function it_asks_which_items_went_on_which_delivery_until_each_has_some(): void
    {
        $this->bringOldOrders();
        $order = ['deal' => $this->id['two ways']];
        $asks = 'Which items went on which delivery?';

        $this->page()->assertSeeTextInOrder([$asks, 'Sea Sea-2', 'Kawa', $this->number('two ways'), 'Tick its items', 'Air Air-3', 'Kawa', $this->number('two ways'), 'Tick its items', 'My profit on old orders'])
            ->assertSee("/deliveries/{$this->id['Sea-2']}\"", false);

        $this->open('itsItems', $order + ['delivery' => $this->id['Sea-2']])->assertMountedActionModalSee(['What went on Sea Sea-2?', 'Lamps', 'Mirrors'])->assertSchemaStateSet(['items' => []]);
        $this->press('itsItems', $order + ['delivery' => $this->id['Sea-2']], ['items' => [$this->id['Lamps']]]);
        $this->page()->assertSeeText($asks)->assertDontSeeText('Sea Sea-2')->assertSeeText('Air Air-3');

        // for the last delivery the rest is ticked already
        $this->open('itsItems', $order + ['delivery' => $this->id['Air-3']])->assertMountedActionModalDontSee('Lamps')->assertSchemaStateSet(['items' => [$this->id['Mirrors']]]);
        $this->press('itsItems', $order + ['delivery' => $this->id['Air-3']]);
        $this->page()->assertDontSeeText($asks);
        $this->assertSame([$this->id['Sea-2'], $this->id['Air-3']], [DealLine::find($this->id['Lamps'])->consignment_id, DealLine::find($this->id['Mirrors'])->consignment_id]);
    }

    /** What each delivery cost, and the delivery invoice, were typed long ago: they stay as they are. */
    #[Test]
    public function ticking_the_items_leaves_the_money_alone(): void
    {
        $this->bringOldOrders();
        $deal = $this->id['two ways'];
        DB::table('consignment_deal')->where(['deal_id' => $deal, 'consignment_id' => $this->id['Sea-2']])->update(['freight_share' => 70, 'freight_share_base' => 70]);
        $before = Profit::of(Deal::with(Profit::WITH)->findOrFail($deal))->profit->display();

        $this->press('itsItems', ['deal' => $deal, 'delivery' => $this->id['Sea-2']], ['items' => [$this->id['Lamps']]]);
        $this->assertSame($before, Profit::of(Deal::with(Profit::WITH)->findOrFail($deal))->profit->display());
        $this->assertSame(0, Deal::findOrFail($deal)->charges()->count());
    }

    #[Test]
    public function it_does_not_ask_about_an_order_of_the_new_erp(): void
    {
        $this->bringOldOrders();
        $new = $this->order(['customer_id' => $this->client('New client')->id]);
        $this->item($new);
        $this->sync($new);
        foreach (['sea', 'air_no_battery'] as $mode) {
            app(ConsignmentWriter::class)->open(['mode' => $mode])->deals()->attach($new);
        }

        $this->page()->assertDontSeeText('New client');
    }

    #[Test]
    public function it_does_not_ask_about_a_cancelled_order(): void
    {
        $this->bringOldOrders();
        Deal::findOrFail($this->id['two ways'])->update(['status' => 'cancelled']);

        $this->page()->assertDontSeeText('Which items went on which delivery?');
    }

    #[Test]
    public function it_asks_for_the_order_of_a_cost_the_old_erp_forgot(): void
    {
        $this->bringOldOrders();
        $taxi = $this->cost('Taxi to customs', '2026-12-20 08:00:00');
        $this->cost('Of an order', '2026-12-20 08:00:00', ['deal_id' => $this->id['example']]);
        $this->cost('Typed after the repair', '2026-12-26 21:00:00');
        $this->cost('Thrown away', '2026-12-20 08:00:00', ['deleted_at' => '2026-12-21 08:00:00']);

        $asks = 'Did a cost belong to an order?';
        $this->page()->assertSeeTextInOrder([$asks, 'Taxi to customs', 'Customs', '1 Dec', '$40', 'My profit on old orders'])
            ->assertDontSeeText('Of an order')->assertDontSeeText('Typed after the repair')->assertDontSeeText('Thrown away');

        $this->press('cost', ['cost' => $taxi], ['order' => $this->id['example']]);
        $this->assertSame($this->id['example'], Expense::findOrFail($taxi)->deal_id);
        $this->page()->assertDontSeeText($asks);
    }

    #[Test]
    public function it_lists_a_cost_nobody_could_put_a_rate_to(): void
    {
        $this->bringOldOrders();
        $rent = $this->cost('Storage room', '2026-12-20 08:00:00', ['amount' => 148000, 'currency' => 'IQD', 'base_amount' => 0]);

        $this->page()->assertSeeTextInOrder(['Costs without a rate', 'Storage room', '148,000 IQD'])->assertDontSeeText('Did a cost belong');

        $this->press('cost', ['cost' => $rent], ['rate' => '1480']);
        $this->assertSame('100.0000', Expense::findOrFail($rent)->base_amount);
        $this->page()->assertDontSeeText('Costs without a rate')->assertSeeText('Did a cost belong');
    }

    // -------------------------------------------------- once

    #[Test]
    public function home_leads_there_until_it_is_checked(): void
    {
        $this->bringOldOrders();
        $home = fn () => Livewire::test(Home::class);
        $home()->assertSeeText('See what changed');

        $this->page()->callAction('checked')->assertRedirect(Home::getUrl(panel: 'new'));
        $home()->assertDontSeeText('See what changed');
        $home()->call('showHidden')->call('later', 'late:1')->assertDontSeeText('See what changed');
    }

    /** Pressed by accident, or to read again a month later. */
    #[Test]
    public function it_stays_to_be_read_again(): void
    {
        $this->bringOldOrders();
        $this->page()->assertActionVisible('checked')->callAction('checked');

        $this->page()->assertActionHidden('checked')->assertSeeText('My profit on old orders');
        $this->assertSame([['label' => 'What changed', 'place' => 'What changed', 'url' => WhatChanged::getUrl(panel: 'new')]], Menu::find('old numbers'));
    }

    #[Test]
    public function without_old_orders_there_is_nothing_to_check(): void
    {
        $this->bringAlong();
        $this->exampleOrder();

        Livewire::test(Home::class)->assertDontSeeText('See what changed');
        $this->page()->assertSeeText('Nothing changed.')->assertActionHidden('checked');
    }
}
