<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Expenses;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Reporting\BusinessMetrics;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Money, Expenses: what the business costs month by month, and beside it what single orders cost. */
class ExpensesPageTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 09:00:00');
    }

    private function spent(string $kind, string $amount, string $day, array $more = []): Expense
    {
        $kind = ExpenseCategory::query()->where('code', $kind)->sole();

        return Expense::create($more + ['expense_category_id' => $kind->id, 'description' => $kind->name, 'amount' => $amount, 'currency' => 'USD', 'exchange_rate' => 1, 'expense_date' => $day, 'status' => 'paid']);
    }

    /** @return array<string, array{0: ?string, 1: ?string, 2: list<string>}> month => general, of orders, the names of its lines */
    private static function months(iterable $months): array
    {
        return collect($months)->mapWithKeys(fn (array $month) => [$month['name'] => [$month['general'], $month['orders'], array_column($month['rows'], 'name')]])->all();
    }

    #[Test]
    public function they_stand_by_month_and_each_month_says_what_comes_off_the_profit(): void
    {
        $deal = $this->order();
        $this->spent('OFFICE', '300', '2026-12-01');
        $this->spent('PHONE', '50', '2026-12-12', ['description' => 'New SIM card']);
        $this->spent('CUSTOMS', '14800', '2026-12-10', ['deal_id' => $deal->id, 'currency' => 'IQD', 'exchange_rate' => 1480, 'description' => 'Customs']);
        $this->spent('TRAVEL', '80', '2026-11-30');

        $page = Livewire::test(Expenses::class);
        $this->assertSame([
            'December 2026' => ['$350', '$10', ['New SIM card', 'Customs', 'Office & Rent']],
            'November 2026' => ['$80', null, ['Travel']],
        ], self::months($page->viewData('months')));
        $this->assertSame([
            ['12 Dec', 'Phone & Internet', '$50', null], ['10 Dec', "{$deal->number}, Client A", '14,800 IQD', '$10'], ['1 Dec', '', '$300', null],
        ], array_map(fn (array $row) => [$row['date'], $row['says'], $row['amount'], $row['state']], $page->viewData('months')[0]['rows']));

        // the same number Home and the reports take off the month
        foreach (['2026-12-01' => 350.0, '2026-11-01' => 80.0] as $month => $general) {
            $this->assertSame($general, app(BusinessMetrics::class)->overheads(Carbon::parse($month)->startOfMonth(), Carbon::parse($month)->endOfMonth())->toFloat());
        }
        $this->get('/erp/new/expenses')->assertOk()->assertSeeText(['December 2026', 'General expenses', '$350', 'Costs of orders', '14,800 IQD']);
    }

    #[Test]
    public function one_can_look_at_those_of_the_business_or_of_orders_only(): void
    {
        $this->spent('OFFICE', '300', '2026-12-01');
        $this->spent('CUSTOMS', '25', '2026-12-10', ['deal_id' => $this->order()->id]);

        $page = Livewire::test(Expenses::class);
        $this->assertSame(['December 2026' => ['$300', null, ['Office & Rent']]], self::months($page->set('show', 'business')->viewData('months')));
        $this->assertSame(['December 2026' => [null, '$25', ['Customs & Clearance']]], self::months($page->set('show', 'orders')->viewData('months')));
        $this->assertCount(2, $page->set('show', 'nonsense')->viewData('months')[0]['rows']);
    }

    #[Test]
    public function the_search_finds_a_note_a_kind_an_order_a_client_and_who_was_paid(): void
    {
        $deal = $this->order(['customer_id' => $this->client('Karwan')->id]);
        $this->spent('PHONE', '50', '2026-12-12', ['description' => 'New SIM card', 'vendor_name' => 'Korek']);
        $this->spent('CUSTOMS', '25', '2026-12-10', ['deal_id' => $deal->id, 'description' => 'Paper at the border', 'notes' => 'Ibrahim Khalil']);

        foreach (['sim' => 'New SIM card', 'internet' => 'New SIM card', 'korek' => 'New SIM card', 'karwan' => 'Paper at the border', $deal->number => 'Paper at the border', 'khalil' => 'Paper at the border', 'border' => 'Paper at the border'] as $typed => $found) {
            $page = Livewire::test(Expenses::class)->set('q', $typed);
            $this->assertSame([[$found]], array_map(fn (array $month) => array_column($month['rows'], 'name'), $page->viewData('months')), $typed);
        }
        Livewire::test(Expenses::class)->set('q', 'zebra')->assertSee('Nothing found for “zebra”.');
    }

    #[Test]
    public function a_line_opens_the_cost_to_change_it_and_a_new_one_counts_at_once(): void
    {
        $rent = $this->spent('OFFICE', '300', '2026-12-01');
        $page = Livewire::test(Expenses::class);
        $this->assertSame(['cost', ['cost' => $rent->id]], $page->viewData('months')[0]['rows'][0]['opens']);

        $this->press('cost', ['cost' => $rent->id], ['amount' => '320']);
        $this->press('cost', [], ['kind' => 'TRAVEL', 'amount' => '80']);
        $this->assertSame(['December 2026' => ['$400', null, ['Travel', 'Office & Rent']]], self::months($page->dispatch('erp-changed')->viewData('months')));
    }

    /** Only the old form could make one. It never counted, and nothing said so. */
    #[Test]
    public function what_is_missing_or_too_long_is_said_in_plain_words(): void
    {
        $page = $this->open('cost')->fillForm(['description' => str_repeat('x', 256)])->callMountedAction();

        $this->assertSame(['This is missing', 'This is missing', 'This is too long, 255 letters at most'], $page->errors()->all());
    }

    #[Test]
    public function a_draft_of_the_old_erp_says_that_it_does_not_count_until_it_is_saved(): void
    {
        $draft = $this->spent('OFFICE', '300', '2026-12-01', ['status' => 'draft']);
        $page = Livewire::test(Expenses::class);
        $this->assertSame([null, 'draft, not counted'], [$page->viewData('months')[0]['general'], $page->viewData('months')[0]['rows'][0]['says']]);

        $this->open('cost', ['cost' => $draft->id])->assertMountedActionModalSee('This was a draft and did not count. Save it, and it counts.');
        $this->press('cost', ['cost' => $draft->id]);
        $this->assertSame('$300', $page->dispatch('erp-changed')->viewData('months')[0]['general']);
        $this->open('cost', ['cost' => $draft->id])->assertMountedActionModalDontSee('draft');
    }

    #[Test]
    public function a_kind_that_is_switched_off_stays_on_the_old_cost_and_is_offered_to_no_other(): void
    {
        $old = $this->spent('MARKETING', '40', '2026-12-01');
        ExpenseCategory::query()->where('code', 'MARKETING')->update(['is_active' => false]);

        $this->open('cost')->assertMountedActionModalDontSee('Marketing');
        $this->open('cost', ['cost' => $old->id])->assertSchemaStateSet(['kind' => 'MARKETING'])->assertMountedActionModalSee('Marketing');
        $this->press('cost', ['cost' => $old->id], ['amount' => '45']);
        $this->assertSame(['45.0000', 'MARKETING'], [$old->fresh()->amount, $old->fresh()->category->code]);
    }

    #[Test]
    public function old_ones_without_their_order_client_or_kind_do_not_stop_the_page(): void
    {
        $deal = $this->order();
        $this->spent('CUSTOMS', '25', '2026-12-10', ['deal_id' => $deal->id, 'description' => 'One']);
        $deal->customer->delete();
        $gone = $this->order(['customer_id' => $this->client('Client B')->id]);
        $this->spent('CUSTOMS', '30', '2026-12-09', ['deal_id' => $gone->id, 'description' => 'Two']);
        $gone->delete();

        $rows = Livewire::test(Expenses::class)->viewData('months')[0]['rows'];
        $this->assertSame([['One', "Customs, {$deal->number}, Client deleted"], ['Two', 'Customs, order deleted']], array_map(fn (array $row) => [$row['name'], $row['says']], $rows));
        $this->get('/erp/new/expenses')->assertOk();
    }

    #[Test]
    public function older_months_come_on_a_press(): void
    {
        foreach (range(1, 8) as $month) {
            $this->spent('OFFICE', '300', "2026-0{$month}-05");
        }

        $page = Livewire::test(Expenses::class);
        $this->assertSame(['August 2026', 'March 2026', true], [$page->viewData('months')[0]['name'], last($page->viewData('months'))['name'], $page->viewData('more')]);
        $page->call('more');
        $this->assertSame([8, false], [count($page->viewData('months')), $page->viewData('more')]);
    }

    #[Test]
    public function without_any_it_says_what_belongs_here(): void
    {
        Livewire::test(Expenses::class)->assertSee('No expenses yet')->assertSee('New expense');
    }
}
