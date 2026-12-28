<?php

namespace Tests\Feature\NewErp;

use App\Erp\Charts;
use App\Erp\Pages\Home;
use App\Models\Company;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Deals\PaymentWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** The charts on Home: the numbers behind every bar and line. */
class ChartsTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 12:00');
        $this->signIn();
    }

    private function charts(string $time = 'year'): Testable
    {
        return Livewire::withoutLazyLoading()->test(Charts::class)->set('time', $time);
    }

    /** One bought thing that earns this. */
    private function earns(int $amount, string $on, string $client = 'Client A', string $supplier = 'Supplier A'): Deal
    {
        $deal = $this->order(['customer_id' => $this->client($client)->id, 'deal_date' => $on]);
        $this->item($deal, ['unit_price' => $amount, 'supplier_id' => $this->supplier($supplier)->id, 'bought_at' => $on]);

        return $this->sync($deal);
    }

    /** @return array<string, string> */
    private static function bars(array $rows): array
    {
        return array_column($rows, 'amount', 'name');
    }

    #[Test]
    public function profit_by_client_and_supplier_follow_the_time(): void
    {
        $this->earns(100, '2026-11-02', 'Client A', 'Supplier A');
        $this->earns(300, '2026-02-02', 'Client B', 'Supplier B');
        $this->earns(900, '2025-12-20', 'Client C', 'Supplier C');

        $this->assertSame(['Client B' => '$300', 'Client A' => '$100'], self::bars($this->charts()->viewData('clients')['rows']));
        $this->assertSame(['Client A' => '$100'], self::bars($this->charts('month')->viewData('clients')['rows']));
        $this->assertSame(['Client C' => '$900', 'Client B' => '$300', 'Client A' => '$100'], self::bars($this->charts('twelve')->viewData('clients')['rows']));
        $this->assertSame(['Supplier C' => '$900', 'Supplier B' => '$300', 'Supplier A' => '$100'], self::bars($this->charts('all')->viewData('suppliers')['rows']));
    }

    #[Test]
    public function a_service_is_of_its_client_and_of_no_supplier(): void
    {
        $this->press('charge', ['client' => $this->client()->id], ['service' => 'design', 'amount' => '100', 'currency' => 'USD']);

        $page = $this->charts();
        $this->assertSame(['Client A' => '$100'], self::bars($page->viewData('clients')['rows']));
        $this->assertSame([[], '$100'], [$page->viewData('suppliers')['rows'], $page->viewData('suppliers')['rest']]);
        $this->assertSame([], $page->viewData('steps'), 'it is no order');
    }

    #[Test]
    public function this_year_stands_beside_last_year_after_general_expenses(): void
    {
        $this->earns(100, '2026-02-02');
        $this->earns(60, '2025-02-10');
        Expense::create(['expense_category_id' => ExpenseCategory::value('id'), 'description' => 'Rent', 'amount' => 30, 'currency' => 'USD', 'exchange_rate' => 1, 'expense_date' => '2026-02-20', 'status' => 'paid']);

        $years = $this->charts()->viewData('years');
        $this->assertSame([2026, 2025], [$years['now'], $years['then']]);
        $this->assertSame(['February', '$70', '$60'], [$years['months'][1]['name'], $years['months'][1]['now']['amount'], $years['months'][1]['then']['amount']]);
        $this->assertCount(12, $years['months']);
    }

    #[Test]
    public function the_climbing_line_ends_at_what_is_left_of_the_time(): void
    {
        $this->earns(100, '2026-02-02');
        $this->earns(50, '2026-10-02');

        $line = $this->charts()->viewData('climbing');
        $this->assertSame('$150', $line['last']);
        $this->assertSame(['$0', '$100', '$150', '$150'], array_column($line['points'], 'says'));
        $this->assertSame([0.0, 100.0], [$line['points'][0]['x'], end($line['points'])['x']]);
        $this->assertNull($this->charts('month')->viewData('climbing'), 'nothing in November');
    }

    #[Test]
    public function the_goal_is_typed_and_filled_by_the_profit_of_this_year(): void
    {
        $this->earns(250, '2026-02-02');
        $this->earns(999, '2025-02-02');
        $this->assertNull($this->charts()->viewData('goal'));

        $this->press('goal', [], ['amount' => '1,000']);
        $this->assertSame(['percent' => 25, 'made' => '$250', 'of' => '$1,000', 'left' => '$750'], $this->charts('month')->viewData('goal'), 'always the year');

        $this->press('goal', [], ['amount' => '200']);
        $this->assertSame([125, null], [$this->charts()->viewData('goal')['percent'], $this->charts()->viewData('goal')['left']]);

        $this->press('goal', [], ['amount' => '']);
        $this->assertNull(Company::current()->profit_goal);
    }

    #[Test]
    public function the_percent_is_of_what_the_client_pays(): void
    {
        $this->exampleOrder();

        $this->assertSame(['Client A' => '36%'], self::bars($this->charts()->viewData('percents')));
    }

    #[Test]
    public function credit_and_debt_are_those_of_today(): void
    {
        app(PaymentWriter::class)->receive($this->client('Client B'), '50', 'USD', paidAt: '2025-01-01');
        $this->press('charge', ['client' => $this->client()->id], ['service' => 'design', 'amount' => '100', 'currency' => 'USD']);

        $rows = $this->charts('month')->viewData('balances');
        $this->assertSame([['Client A', '$100', false, 100.0], ['Client B', '$50 credit', true, 50.0]], array_map(fn (array $row) => [$row['name'], $row['amount'], $row['other'], $row['width']], $rows));
    }

    #[Test]
    public function an_order_stands_at_the_step_of_its_slowest_item(): void
    {
        $this->exampleOrder(); // arrived and on the way
        $this->earns(5, '2025-01-01');
        $this->doneOrder();
        $this->order();

        $this->assertSame(['Without items' => '1', 'To buy' => '0', 'Bought' => '1', 'Collecting in China' => '0', 'On the way' => '1', 'Arrived' => '0', 'Handed over, still open' => '0'],
            self::bars($this->charts('month')->viewData('steps')));
    }

    #[Test]
    public function the_rates_come_from_the_payments(): void
    {
        foreach (['2026-10-01' => 1480, '2026-11-01' => 1500, '2025-11-01' => 1300] as $on => $rate) {
            app(PaymentWriter::class)->receive($this->client(), '148000', 'IQD', $rate, $on);
        }

        $rates = $this->charts()->viewData('rates');
        $this->assertSame(['Dinars for $1'], array_column($rates, 'name'));
        $this->assertSame(['1,500', ['1,480', '1,500']], [$rates[0]['last'], array_column($rates[0]['points'], 'says')]);
    }

    #[Test]
    public function it_draws_with_nothing_and_with_losses(): void
    {
        $this->charts()->assertOk()->assertSee('My goal for 2026');

        $deal = $this->earns(10, '2026-02-02');
        Expense::create(['deal_id' => $deal->id, 'expense_category_id' => ExpenseCategory::value('id'), 'description' => 'Broken', 'amount' => 90, 'currency' => 'USD', 'exchange_rate' => 1, 'expense_date' => '2026-02-20', 'status' => 'paid']);
        $this->press('goal', [], ['amount' => '1000']);

        $page = $this->charts()->assertOk();
        $this->assertSame([0, '−$80'], [$page->viewData('goal')['percent'], $page->viewData('goal')['made']]);
        $this->assertTrue($page->viewData('clients')['rows'][0]['loss']);
    }

    #[Test]
    public function home_brings_them_once_there_is_something(): void
    {
        $this->get(Home::getUrl(panel: 'new'))->assertOk()->assertDontSee('erp-charts');

        $this->earns(10, '2026-02-02');
        $this->get(Home::getUrl(panel: 'new'))->assertOk()->assertSee('erp-charts');
    }

    #[Test]
    public function an_unknown_time_is_this_year(): void
    {
        $this->earns(100, '2026-02-02');

        $this->assertSame(['Client A' => '$100'], self::bars($this->charts('nonsense')->viewData('clients')['rows']));
    }
}
