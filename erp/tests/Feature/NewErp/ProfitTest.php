<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Deals\PaperLines;
use App\Services\Deals\Profit;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class ProfitTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function profit(Deal $deal): Profit
    {
        return Profit::of($deal->fresh());
    }

    private function dollars(string $expected, Money $actual): void
    {
        $this->assertSame($expected, $actual->currency.' '.str_replace('−', '-', $actual->format()));
    }

    public function test_the_example_of_the_design(): void
    {
        $deal = $this->exampleOrder();
        $profit = $this->profit($deal);

        foreach (['items' => '1,300.00', 'commission' => '0.00', 'charges' => '200.00', 'discount' => '0.00', 'backToClient' => '0.00', 'rateDifference' => '0.00',
            'income' => '1,500.00', 'goods' => '800.00', 'sending' => '16.00', 'delivery' => '150.00', 'insideChina' => '0.00', 'other' => '0.00',
            'supplierDiscount' => '0.00', 'backFromSupplier' => '0.00', 'cost' => '966.00', 'profit' => '534.00', 'clientPays' => '1,500.00'] as $part => $amount) {
            $this->dollars("USD {$amount}", $profit->{$part});
        }

        $this->assertSame(35.6, $profit->percent);
        $this->assertTrue($profit->counts);
        $this->assertSame(['Sea 7: the cost is a guess'], $profit->open);
        $this->assertFalse($profit->isFinal());

        [$crystals, $fabric] = $deal->lines()->get()->all();
        $this->dollars('USD 310.00', $profit->byItem()[$crystals->id]);
        $this->dollars('USD 224.00', $profit->byItem()[$fabric->id]);
    }

    public function test_the_order_itself_says_the_same_numbers(): void
    {
        $deal = $this->exampleOrder()->load(Profit::WITH);

        $this->dollars('USD 1,500.00', $deal->revenueBase());
        $this->dollars('USD 966.00', $deal->costBase());
        $this->dollars('USD 534.00', $deal->profitBase());
        $this->assertSame(35.6, $deal->marginPercent());
    }

    public function test_it_is_final_when_nothing_is_open(): void
    {
        $deal = $this->exampleOrder();
        Consignment::query()->update(['is_real_cost' => true]);

        $this->assertSame([], $this->profit($deal)->open);
        $this->assertTrue($this->profit($deal)->isFinal());
    }

    public function test_it_says_what_is_still_open(): void
    {
        $deal = $this->order();
        $this->item($deal, ['description' => 'Lamp', 'unit_price' => 20]);
        $this->assertSame([
            'Lamp: no cost yet', 'Lamp: not bought yet', 'Lamp: no delivery yet',
        ], $this->profit($deal)->open);

        $this->item($deal, ['description' => 'Chair', 'unit_cost' => 70.5, 'unit_price' => 20, 'supplier_id' => $this->supplier()->id, 'bought_at' => '2026-10-02']);
        $this->item($deal, ['description' => 'Table', 'costs_nothing' => true, 'bought_at' => '2026-10-02', 'handed_over_at' => '2026-11-02']);
        $this->sync($deal);
        $this->assertSame([
            'Lamp: no cost yet', 'Lamp: not bought yet', 'Supplier A: ¥70.50 not paid yet', '2 items: no delivery yet',
        ], $this->profit($deal)->open);
    }

    public function test_an_item_with_only_a_photo_has_a_name_in_the_reasons(): void
    {
        $this->item($deal = $this->order(), ['description' => '', 'costs_nothing' => true, 'bought_at' => '2026-10-02', 'handed_over_at' => '2026-10-20']);
        $this->assertSame([], Profit::of($deal->fresh())->open);

        $this->item($deal, ['description' => '', 'costs_nothing' => true]);
        $this->assertSame(['Item 2: not bought yet', 'Item 2: no delivery yet'], Profit::of($deal->fresh())->open);
    }

    public function test_a_delivery_part_without_a_cost_is_open_and_a_typed_zero_is_not(): void
    {
        $deal = $this->exampleOrder();
        Consignment::query()->update(['is_real_cost' => true]);
        DB::table('consignment_deal')->update(['freight_share' => 0, 'freight_share_base' => 0, 'share_is_manual' => false]);
        $this->assertSame(['Air 12: no cost yet', 'Sea 7: no cost yet'], $this->profit($deal)->open);

        DB::table('consignment_deal')->update(['share_is_manual' => true]);
        $this->assertSame([], $this->profit($deal)->open);
    }

    public function test_dinars_worth_less_on_the_day_change_the_profit_not_the_debt(): void
    {
        $deal = $this->order(['sell_currency' => 'IQD', 'iqd_usd_rate' => 1470]);
        $this->item($deal, ['unit_price' => 1_470_000, 'bought_at' => '2026-10-02', 'costs_nothing' => true]);
        $deal = $this->sync($deal);
        $before = $this->profit($deal);
        $this->dollars('USD 1,000.00', $before->income);

        $invoice = $deal->invoices()->create(['customer_id' => $deal->customer_id, 'number' => 'CI-1', 'type' => 'goods', 'status' => 'paid', 'currency' => 'IQD',
            'exchange_rate' => 1470, 'total' => 1_470_000, 'total_base' => 1000, 'invoice_date' => '2026-10-02']);
        $payment = $deal->customer->payments()->create(['number' => 'CP-1', 'amount' => 1_470_000, 'currency' => 'IQD', 'exchange_rate' => 1480,
            'base_amount' => 993.2432, 'direction' => 'in', 'method' => 'cash', 'paid_at' => '2026-10-20']);
        $payment->allocations()->create(['customer_invoice_id' => $invoice->id, 'amount' => 1_470_000, 'base_amount' => 993.2432]);

        $after = $this->profit($deal);
        $this->dollars('USD -6.76', $after->rateDifference);
        $this->dollars('USD -6.76', $after->profit->minus($before->profit));
        $this->assertSame('IQD 1,470,000', $after->clientPays->currency.' '.$after->clientPays->format(0));
    }

    public function test_costs_tied_to_the_order_come_off_its_profit(): void
    {
        $deal = $this->exampleOrder();
        $category = ExpenseCategory::query()->firstOrCreate(['code' => 'customs'], ['name' => 'Customs'])->id;
        foreach ([[50, 'USD', 1], [148_000, 'IQD', 1480]] as $i => [$amount, $currency, $rate]) {
            Expense::create(['number' => "EXP-{$i}", 'expense_category_id' => $category, 'deal_id' => $deal->id, 'expense_date' => '2026-10-20', 'description' => 'Customs',
                'amount' => $amount, 'currency' => $currency, 'exchange_rate' => $rate, 'status' => 'approved']);
        }

        $this->dollars('USD 150.00', $this->profit($deal)->other);
        $this->dollars('USD 384.00', $this->profit($deal)->profit);
    }

    public function test_a_changed_rate_does_not_bend_the_profit_of_what_is_already_paid(): void
    {
        $deal = $this->exampleOrder();

        foreach ([7.05, 7.20, 6.90] as $rate) {
            $deal->update(['rmb_usd_rate' => $rate]);
            $profit = $this->profit($this->sync($deal));
            $this->dollars('USD 816.00', $profit->goods->plus($profit->sending));
            $this->dollars('USD 534.00', $profit->profit);
        }
    }

    public function test_discounts_and_money_back_on_both_sides(): void
    {
        $deal = $this->exampleOrder(['client_discount_percent' => 10]);
        $this->dollars('USD 130.00', $this->profit($deal)->discount);

        $deal->update(['client_discount_percent' => null, 'profit_discount_amount' => 100]);
        $purchase = $deal->purchases()->first();
        $purchase->update(['discount_amount' => 70.5]);
        $deal->adjustments()->create(['side' => 'client', 'amount' => 20, 'currency' => 'USD', 'happened_on' => '2026-11-20']);
        $deal->adjustments()->create(['side' => 'supplier', 'deal_purchase_id' => $purchase->id, 'amount' => 50, 'currency' => 'CNY', 'happened_on' => '2026-11-20']);
        $purchase->costs()->create(['description' => 'Delivery inside China', 'amount' => 35.25, 'currency' => 'CNY', 'base_amount' => 5]);

        $profit = $this->profit($this->sync($deal));
        $this->dollars('USD 100.00', $profit->discount);
        $this->dollars('USD 20.00', $profit->backToClient);
        $this->dollars('USD 1,380.00', $profit->clientPays);
        $this->dollars('USD 10.00', $profit->supplierDiscount);
        $this->dollars('USD 7.09', $profit->backFromSupplier);
        $this->dollars('USD 5.00', $profit->insideChina);
        $this->dollars('USD 953.91', $profit->cost);
        $this->dollars('USD 426.09', $profit->profit);
    }

    public function test_commission_as_an_amount_as_a_percent_and_in_another_currency(): void
    {
        $deal = $this->exampleOrder(['deal_commission' => 65]);
        $this->dollars('USD 65.00', $this->profit($deal)->commission);

        $deal->update(['commission_percent' => 7.5]);
        $this->dollars('USD 97.50', $this->profit($this->sync($deal))->commission);
        $this->assertSame('97.5000', $deal->fresh()->deal_commission);

        $dinars = $this->order(['sell_currency' => 'IQD', 'deal_commission' => 10, 'deal_commission_currency' => 'USD']);
        $this->item($dinars, ['unit_price' => 148_000]);
        $this->dollars('USD 10.00', $this->profit($dinars)->commission);
        $this->assertSame('162800.0000', $this->profit($dinars)->clientPays->amount);
    }

    public function test_an_offer_without_an_answer_does_not_count_and_one_bought_item_does(): void
    {
        $deal = $this->order();
        $line = $this->item($deal, ['unit_price' => 20]);
        $this->assertFalse($this->profit($deal)->counts);

        $line->update(['bought_at' => '2026-10-02']);
        $this->assertTrue($this->profit($deal)->counts);

        $line->update(['bought_at' => null]);
        $deal->update(['approved_at' => now()]);
        $this->assertTrue($this->profit($deal)->counts);

        $deal->update(['approved_at' => null]);
        $invoice = $deal->invoices()->create(['customer_id' => $deal->customer_id, 'number' => 'CI-1', 'type' => 'goods', 'status' => 'issued', 'currency' => 'USD', 'total' => 20, 'total_base' => 20,
            'invoice_date' => '2026-10-02']);
        $this->assertTrue($this->profit($deal)->counts);

        $invoice->update(['status' => 'cancelled']);
        $this->assertFalse($this->profit($deal)->counts);

        $deal->customer->payments()->create(['number' => 'CP-1', 'deal_id' => $deal->id, 'amount' => 5, 'currency' => 'USD', 'base_amount' => 5, 'paid_at' => '2026-10-03']);
        $this->assertTrue($this->profit($deal)->counts);
    }

    public function test_a_cancelled_order_is_only_what_was_really_lost_on_it(): void
    {
        $deal = $this->exampleOrder(['status' => 'cancelled']);
        $profit = $this->profit($deal);

        $this->dollars('USD 0.00', $profit->income);
        $this->dollars('USD 966.00', $profit->cost);
        $this->dollars('USD -966.00', $profit->profit);
        $this->assertNull($profit->percent);
        $this->assertSame([], $profit->open);

        // the supplier gives the money for the crystals back
        $paid = $deal->purchases()->first()->payments()->first();
        $deal->purchases()->first()->payments()->create(['supplier_id' => $paid->supplier_id, 'number' => 'SP-back', 'amount' => -3525, 'currency' => 'CNY',
            'base_amount' => -500, 'actual_cost_base' => -500, 'paid_at' => '2026-11-01']);
        $this->dollars('USD 466.00', $this->profit($deal)->cost);
    }

    public function test_empty_and_zero_orders_have_a_profit_too(): void
    {
        $deal = $this->order();
        $this->assertNull($this->profit($deal)->percent);
        $this->dollars('USD 0.00', $this->profit($deal)->profit);
        $this->assertSame(['No items yet'], $this->profit($deal)->open);

        $line = $this->item($deal, ['quantity' => 0, 'unit_cost' => 10, 'unit_price' => 5, 'supplier_id' => $this->supplier()->id]);
        $deal->update(['deal_commission' => 30, 'commission_hidden' => true]);
        $profit = $this->profit($this->sync($deal));
        $this->dollars('USD 30.00', $profit->income);
        $this->dollars('USD 0.00', $profit->byItem()[$line->id]);
    }

    public function test_an_order_without_its_yuan_rate_says_so(): void
    {
        $deal = $this->order(['rmb_usd_rate' => null]);
        $this->item($deal, ['unit_cost' => 100, 'unit_price' => 20, 'bought_at' => '2026-10-02', 'handed_over_at' => '2026-10-30']);

        $this->assertSame(['The yuan rate is missing'], $this->profit($deal)->open);
    }

    public function test_what_a_supplier_is_owed_is_counted_in_yuan(): void
    {
        $deal = $this->exampleOrder();
        $purchase = fn () => $deal->purchases()->with(['lines.consignment', 'costs', 'payments', 'adjustments', 'deal'])->first();
        $this->assertSame('CNY 0.0000', $purchase()->owed()->currency.' '.$purchase()->owed()->amount);

        // ¥70 for the way inside China, paid with the rest: the old ERP said the supplier owes $10
        $purchase()->costs()->create(['description' => 'Delivery inside China', 'amount' => 70, 'currency' => 'CNY', 'base_amount' => 9.93]);
        $this->assertSame('70.0000', $purchase()->owed()->amount);
        $purchase()->payments()->first()->update(['amount' => 3595]);
        $this->assertSame('0.0000', $purchase()->owed()->amount);

        $purchase()->adjustments()->create(['deal_id' => $deal->id, 'side' => 'supplier', 'amount' => 50, 'currency' => 'CNY', 'happened_on' => '2026-11-20']);
        $this->assertSame('-50.0000', $purchase()->owed()->amount);

        // an item priced in dollars at a yuan supplier
        $this->item($deal, ['supplier_id' => $purchase()->supplier_id, 'unit_cost' => 10, 'cost_currency' => 'USD', 'bought_at' => '2026-10-02']);
        $this->sync($deal);
        $this->assertSame('20.5000', $purchase()->owed()->amount);

        // what is not bought is not owed
        DealLine::query()->update(['bought_at' => null, 'in_china_at' => null]);
        Consignment::query()->update(['status' => 'awaiting']);
        $this->assertSame('-3575.0000', $purchase()->owed()->amount);
    }

    #[DataProvider('calculated')]
    public function test_worked_out_prices_are_rounded_like_a_person_would(string $price, string $currency, string $expected): void
    {
        $this->assertSame($expected, Pricing::calculated(Money::of($price, $currency))->amount);
    }

    public static function calculated(): array
    {
        return [
            ['0.0546', 'USD', '0.0546'], ['0.5512', 'USD', '0.5500'], ['12.347', 'USD', '12.3500'], ['8.0000', 'USD', '8.0000'], ['0', 'USD', '0.0000'],
            ['21437', 'IQD', '21500.0000'], ['21500', 'IQD', '21500.0000'], ['42', 'IQD', '42.0000'], ['41.2', 'IQD', '42.0000'], ['4999.5', 'IQD', '5000.0000'], ['5000.1', 'IQD', '5250.0000'],
        ];
    }

    public function test_split_parts_are_one_line_on_paper_and_what_is_sent_again_is_none(): void
    {
        $deal = $this->order();
        $first = $this->item($deal, ['description' => 'Lamp', 'quantity' => 3, 'unit_price' => 1.115]);
        $this->item($deal, ['description' => 'Lamp', 'quantity' => 2, 'unit_price' => 1.115, 'split_from_id' => $first->id]);
        $this->item($deal, ['description' => 'Lamp', 'quantity' => 1, 'unit_price' => 1.115]);
        $this->item($deal, ['description' => 'Lamp', 'quantity' => 1, 'resent_for_id' => $first->id, 'unit_cost' => 7.05]);

        $lines = PaperLines::of($deal->fresh('lines'));
        $this->assertSame([[$first->id, 'Lamp', '5.0000', '1.1150', '5.5800'], [$first->id + 2, 'Lamp', '1.0000', '1.1150', '1.1200']],
            array_map(fn ($l) => [$l->lineId, $l->name, $l->quantity, $l->price->amount, $l->total->amount], $lines));
        $this->dollars('USD 6.70', $this->profit($deal)->items);
        $this->dollars('USD 1.00', $this->profit($deal)->goods);
    }

    /** @param list<array{0: int, 1: float}> $items quantity and price */
    #[DataProvider('hidden')]
    public function test_a_hidden_commission_is_what_the_paper_really_adds_up_to(string $currency, array $items, float $mayBeOff): void
    {
        $deal = $this->order(['sell_currency' => $currency, 'commission_percent' => 5, 'commission_hidden' => true]);
        foreach ($items as $i => [$quantity, $price]) {
            $this->item($deal, ['description' => "Item {$i}", 'quantity' => $quantity, 'unit_price' => $price]);
        }
        $deal = $this->sync($deal)->load('lines');

        $printed = '0';
        foreach (PaperLines::of($deal) as $line) {
            $this->assertSame($line->total->amount, Pricing::cash($line->price->times($line->quantity))->amount);
            $printed = bcadd($printed, $line->total->amount, 4);
        }

        $profit = $this->profit($deal);
        $this->assertSame($printed, $profit->clientPays->amount);
        $typed = array_sum(array_map(fn ($i) => $i[0] * $i[1], $items)) * .05;
        $this->assertEqualsWithDelta($typed, PaperLines::commission($deal)->toFloat(), $mayBeOff);
    }

    public static function hidden(): array
    {
        mt_srand(7);
        $many = array_map(fn () => [mt_rand(1, 3000), mt_rand(5, 30_000) / 100], range(1, 100));

        return [
            'one item' => ['USD', [[3, 19.99]], 0.05],
            'three' => ['USD', [[10, 8], [100, 0.35], [1, 250]], 0.15],
            'five thousand small pieces' => ['USD', [[5000, 0.05]], 0.05],
            'a hundred items' => ['USD', $many, 1],
            'dinars' => ['IQD', [[12, 21_500], [500, 42]], 260],
        ];
    }
}
