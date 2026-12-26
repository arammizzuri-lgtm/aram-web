<?php

namespace Tests\Feature;

use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\Reporting\BusinessMetrics;
use Database\Seeders\FoundationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What an expense is worth in dollars, and whose profit it comes off.
 *
 * Driven through the screen, because that is where it went wrong: the form
 * never asked for a rate, so every expense was saved as $0, and the order
 * picked on it was dropped on the way to the table.
 */
class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([FoundationSeeder::class, ReferenceDataSeeder::class, RolePermissionSeeder::class]);

        $owner = User::create([
            'name' => 'Owner', 'email' => 'owner@test.local',
            'password' => 'password', 'is_active' => true,
        ]);
        $owner->assignRole('owner');
        $this->actingAs($owner);
    }

    /** @param array<string, mixed> $attributes */
    private function deal(array $attributes = []): Deal
    {
        $customer = Customer::firstOrCreate(
            ['code' => 'C-001'],
            ['name' => 'Azheen Kareem', 'default_currency' => 'USD', 'is_active' => true],
        );

        return Deal::create($attributes + [
            'number' => 'D-'.(Deal::count() + 1),
            'customer_id' => $customer->id,
            'deal_date' => '2026-10-01',
            'sell_currency' => 'USD',
            'rmb_usd_rate' => 7.05,
            'iqd_usd_rate' => 1470,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function typed(array $overrides = []): array
    {
        return $overrides + [
            'expense_category_id' => ExpenseCategory::query()->firstOrFail()->id,
            'expense_date' => '2026-10-05',
            'description' => 'Customs',
            'amount' => 50,
            'currency' => 'USD',
            'payment_method' => 'cash',
            'status' => 'paid',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function record(array $overrides = []): Expense
    {
        Livewire::test(ManageExpenses::class)
            ->callAction('create', $this->typed($overrides))
            ->assertHasNoActionErrors();

        return Expense::query()->latest('id')->firstOrFail();
    }

    private function overheads(): float
    {
        return (float) app(BusinessMetrics::class)
            ->overheads(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'))
            ->amount;
    }

    /** @return array<string, array{string, float, ?float, float}> */
    public static function moneySpent(): array
    {
        return [
            'dollars' => ['USD', 50, null, 50],
            'dinars' => ['IQD', 147000, 1470, 100],
            'yuan' => ['CNY', 705, 7.05, 100],
        ];
    }

    #[Test]
    #[DataProvider('moneySpent')]
    public function an_expense_counts_what_it_was_worth_in_dollars(string $currency, float $amount, ?float $rate, float $dollars): void
    {
        $expense = $this->record(['currency' => $currency, 'amount' => $amount, 'exchange_rate' => $rate]);

        $this->assertSame($dollars, (float) $expense->base_amount);
        $this->assertSame($dollars, $this->overheads(), 'and comes off the month');
    }

    #[Test]
    public function an_expense_charged_to_an_order_comes_off_that_order_and_not_off_the_month(): void
    {
        $deal = $this->deal();

        $expense = $this->record(['deal_id' => $deal->id]);

        $this->assertSame($deal->id, $expense->deal_id);
        $this->assertSame(50.0, (float) $deal->fresh(['lines', 'purchases.costs', 'expenses', 'consignments'])->costBase()->amount);
        $this->assertSame(0.0, $this->overheads());
    }

    #[Test]
    public function choosing_dinars_brings_the_last_rate_used_on_an_order(): void
    {
        $this->deal(['iqd_usd_rate' => 1480]);

        $form = Livewire::test(ManageExpenses::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.currency', 'IQD');

        $this->assertSame(1480.0, (float) $form->get('mountedActions.0.data.exchange_rate'));
    }

    #[Test]
    public function dinars_without_a_real_rate_are_not_saved(): void
    {
        foreach ([null, 1] as $rate) {
            Livewire::test(ManageExpenses::class)
                ->callAction('create', $this->typed(['currency' => 'IQD', 'amount' => 147000, 'exchange_rate' => $rate]))
                ->assertHasActionErrors(['exchange_rate']);
        }

        $this->assertSame(0, Expense::count());
    }

    #[Test]
    public function an_expense_can_still_be_corrected_after_its_order_is_closed(): void
    {
        $deal = $this->deal();
        $expense = $this->record(['deal_id' => $deal->id]);
        $deal->update(['status' => 'closed']);

        Livewire::test(ManageExpenses::class)
            ->callTableAction('edit', $expense, ['amount' => 60])
            ->assertHasNoTableActionErrors();

        $expense->refresh();
        $this->assertSame(60.0, (float) $expense->base_amount);
        $this->assertSame($deal->id, $expense->deal_id);
    }

    // ------------------------------------------- the ones already saved as $0

    /** A row the way the old form left it: a rate nobody typed, and no worth. */
    private function oldRow(string $currency, float $amount, string $date, float $worth = 0): int
    {
        return DB::table('expenses')->insertGetId([
            'number' => 'EXP-'.uniqid(),
            'expense_category_id' => ExpenseCategory::query()->firstOrFail()->id,
            'expense_date' => $date,
            'description' => 'Customs',
            'amount' => $amount,
            'currency' => $currency,
            'exchange_rate' => 1,
            'base_amount' => $worth,
            'status' => 'paid',
        ]);
    }

    private function repair(): void
    {
        (require database_path('migrations/2026_12_26_090000_give_expenses_their_worth_in_dollars.php'))->up();
    }

    #[Test]
    public function old_expenses_get_their_worth_from_the_order_nearest_in_time(): void
    {
        $this->deal(['deal_date' => '2026-09-01', 'iqd_usd_rate' => 1400, 'rmb_usd_rate' => 7]);
        $this->deal(['deal_date' => '2026-10-01', 'iqd_usd_rate' => 1500, 'rmb_usd_rate' => 8]);

        $rows = [
            'dollars' => $this->oldRow('USD', 100, '2026-10-05'),
            'dinars after the second order' => $this->oldRow('IQD', 150000, '2026-10-05'),
            'dinars on the day of the second order' => $this->oldRow('IQD', 150000, '2026-10-01'),
            'dinars between the two' => $this->oldRow('IQD', 140000, '2026-09-20'),
            'dinars before any order' => $this->oldRow('IQD', 140000, '2026-08-01'),
            'yuan' => $this->oldRow('CNY', 700, '2026-09-20'),
            'dinars once corrected on the old screen' => $this->oldRow('IQD', 150000, '2026-10-05', worth: 150000),
        ];

        $this->repair();
        $this->repair();

        foreach ($rows as $label => $id) {
            $this->assertSame(100.0, (float) Expense::findOrFail($id)->base_amount, $label);
        }
    }

    #[Test]
    public function with_no_order_to_go_by_the_repair_takes_the_rate_in_settings(): void
    {
        $id = $this->oldRow('IQD', 131000, '2026-10-05');

        $this->repair();

        $this->assertSame(100.0, (float) Expense::findOrFail($id)->base_amount);
    }
}
