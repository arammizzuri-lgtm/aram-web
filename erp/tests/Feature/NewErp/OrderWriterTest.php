<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\ExchangeRate;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\Profit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class OrderWriterTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    private function orders(): OrderWriter
    {
        return app(OrderWriter::class);
    }

    public function test_a_client_is_enough_for_an_order(): void
    {
        $this->travelTo('2026-12-26 22:30:00');
        $this->order(['rmb_usd_rate' => 7.11, 'iqd_usd_rate' => 1455]);
        $deal = $this->orders()->create($this->client('Client B', ['default_currency' => 'IQD']));

        $this->assertSame(['2026-12-27', 'IQD', '7.110000', '1455.000000', 'draft'], [
            $deal->deal_date->toDateString(), $deal->sell_currency, $deal->rmb_usd_rate, $deal->iqd_usd_rate, $deal->status,
        ]);
        $this->assertNotEmpty($deal->number);
    }

    public function test_the_first_order_ever_takes_the_rates_of_the_settings(): void
    {
        Currency::query()->firstOrCreate(['code' => 'CNY'], ['name' => 'Yuan', 'symbol' => '¥']);
        ExchangeRate::query()->create(['from_currency' => 'USD', 'to_currency' => 'CNY', 'rate' => 7.2, 'effective_date' => '2026-01-01']);
        $this->assertSame('7.200000', $this->orders()->create($this->client())->rmb_usd_rate);
    }

    public function test_an_item_needs_nothing_and_takes_the_percent_of_the_one_before(): void
    {
        $deal = $this->order();
        $first = $this->orders()->add($deal, ['description' => 'Lamp', 'unit_cost' => '70.5', 'markup_percent' => '25']);
        $this->assertSame(['1.0000', 'pcs', 'CNY', '12.5000', 'markup'], [$first->quantity, $first->unit, $first->cost_currency, $first->unit_price, $first->pricing_method]);

        $second = $this->orders()->add($deal, ['photo_path' => 'deal-photos/a.jpg']);
        $this->assertSame(['', 'Item 2', '25.0000', '0.0000', null], [$second->description, $second->label(), $second->markup_percent, $second->unit_price, $second->supplier_id]);

        $second = $this->orders()->saveItem($second, ['unit_cost' => '141']);
        $this->assertSame('25.0000', $second->unit_price);
    }

    public function test_one_typed_box_changes_only_itself(): void
    {
        $deal = $this->order();
        $line = $this->orders()->add($deal, ['description' => 'Lamp', 'quantity' => '١٢', 'unit_cost' => '¥35.25', 'unit_price' => '8']);
        $old = $line->fresh();

        // another device changed the quantity meanwhile
        DealLine::query()->update(['quantity' => 20]);
        $line = $this->orders()->saveItem($old, ['unit_price' => '9,5']);
        $this->assertSame(['20.0000', '35.2500', '9.5000', 'manual', '190.0000'], [$line->quantity, $line->unit_cost, $line->unit_price, $line->pricing_method, $line->sell_total_base]);
    }

    /** @param array<string, mixed> $expected */
    #[DataProvider('boxes')]
    public function test_what_an_empty_or_a_zero_box_means(string $box, ?string $typed, array $expected): void
    {
        $line = $this->orders()->add($this->order(), ['description' => 'Lamp', 'quantity' => '5', 'unit_cost' => '10', 'unit_price' => '3', 'ready_days' => '15']);
        $line = $this->orders()->saveItem($line, [$box => $typed]);

        $this->assertEquals($expected, array_intersect_key($line->attributesToArray(), $expected));
    }

    public static function boxes(): array
    {
        return [
            ['quantity', '', ['quantity' => '1.0000']],
            ['quantity', '0', ['quantity' => '0.0000']],
            ['unit_cost', '', ['unit_cost' => '0.0000', 'costs_nothing' => false]],
            ['unit_cost', '0', ['unit_cost' => '0.0000', 'costs_nothing' => true]],
            ['unit_price', '', ['unit_price' => '0.0000', 'pricing_method' => 'manual']],
            ['markup_percent', '', ['markup_percent' => null, 'unit_price' => '3.0000', 'pricing_method' => 'manual']],
            ['ready_days', '', ['ready_days' => null]],
            ['source_url', ' 1688.com/offer/1 ', ['source_url' => 'https://1688.com/offer/1']],
            ['source_url', 'javascript:alert(1)', ['source_url' => null]],
        ];
    }

    public function test_a_number_that_is_none_is_refused_and_nothing_changes(): void
    {
        $line = $this->orders()->add($this->order(), ['description' => 'Lamp', 'quantity' => '5']);

        foreach (['quantity' => ['abc', '-3'], 'unit_cost' => ['-1'], 'unit_price' => ['12 x 3']] as $box => $wrongs) {
            foreach ($wrongs as $wrong) {
                try {
                    $this->orders()->saveItem($line, [$box => $wrong]);
                    $this->fail("{$box} took {$wrong}");
                } catch (InvalidArgumentException $e) {
                    $this->assertNotEmpty($e->getMessage());
                }
            }
        }
        $this->assertSame('5.0000', $line->fresh()->quantity);
    }

    public function test_a_supplier_can_be_typed_and_is_made_when_new(): void
    {
        $line = $this->orders()->add($this->order());
        $line = $this->orders()->saveItem($line, ['supplier' => ' Yiwu Lamps ']);
        $this->assertSame('Yiwu Lamps', Supplier::sole()->name);

        $this->orders()->saveItem($line, ['supplier' => 'yiwu lamps']);
        $this->assertSame(1, Supplier::count());
        $this->assertSame(1, $line->deal->purchases()->count());

        $this->orders()->saveItem($line, ['supplier' => '']);
        $this->assertNull($line->fresh()->supplier_id);
        $this->assertSame(0, $line->deal->purchases()->count());
    }

    public function test_a_price_with_a_percent_follows_cost_and_rate_until_the_client_has_a_paper(): void
    {
        $deal = $this->order();
        $line = $this->orders()->add($deal, ['description' => 'Lamp', 'unit_cost' => '70.5', 'markup_percent' => '25']);
        $this->orders()->save($deal, ['rmb_usd_rate' => '7.5']);
        $this->assertSame('11.7500', $line->fresh()->unit_price);

        app(InvoiceWriter::class)->make($deal->fresh());
        $this->orders()->saveItem($line->fresh(), ['unit_cost' => '75']);
        $this->orders()->save($deal->fresh(), ['rmb_usd_rate' => '7.05']);
        $this->assertSame('11.7500', $line->fresh()->unit_price);

        // typing a new percent is meant, so it counts
        $this->orders()->saveItem($line->fresh(), ['markup_percent' => '20']);
        $this->assertSame('12.7700', $line->fresh()->unit_price);
    }

    public function test_commission_and_discount_are_an_amount_or_a_percent(): void
    {
        $deal = $this->exampleOrder(['pass_supplier_discount_on' => true, 'profit_discount_percent' => 5]);
        $get = fn () => [($d = $deal->fresh())->commission_percent, $d->deal_commission, $d->client_discount_percent, $d->customer_discount];

        $this->orders()->save($deal, ['commission' => '7.5%', 'discount' => '١٠٪']);
        $this->assertSame(['7.5000', '97.5000', '10.0000', '130.0000'], $get());

        $this->orders()->save($deal->fresh(), ['commission' => '65', 'discount' => '100']);
        $this->assertSame([null, '65.0000', null, '100.0000'], $get());

        $this->orders()->save($deal->fresh(), ['commission' => '', 'discount' => '']);
        $this->assertSame([null, '0.0000', null, '0.0000'], $get());
    }

    public function test_another_currency_converts_what_was_typed(): void
    {
        $deal = $this->exampleOrder(['deal_commission' => 65, 'profit_discount_amount' => 10]);
        $deal = $this->orders()->save($deal, ['sell_currency' => 'IQD']);

        $this->assertSame(['12000.0000', '7500.0000'], $deal->lines()->pluck('unit_price')->all());
        $this->assertSame(['96250.0000', '15000.0000', 'IQD'], [$deal->deal_commission, $deal->customer_discount, $deal->sell_currency]);
        $this->assertSame(['118500.0000', '177750.0000'], $deal->charges()->pluck('amount')->all());
    }

    public function test_the_order_can_move_to_the_right_client_with_its_invoice_and_its_payment(): void
    {
        $deal = $this->exampleOrder();
        $invoice = app(InvoiceWriter::class)->make($deal);
        $payment = app(PaymentWriter::class)->receive($deal->customer, 1300, 'USD', dealId: $deal->id, settle: true);
        $right = $this->client('Client B');

        $this->orders()->save($deal->fresh(), ['customer_id' => $right->id]);
        $this->assertSame([$right->id, $right->id, $right->id], [$deal->fresh()->customer_id, $invoice->fresh()->customer_id, $payment->fresh()->customer_id]);
        $this->assertTrue($invoice->fresh('allocations')->left()->isZero());
    }

    public function test_split_an_item_and_put_it_back(): void
    {
        $deal = $this->exampleOrder();
        $line = $deal->lines()->first();
        $part = $this->orders()->split($line, '40');

        $this->assertSame(['60.0000', '40.0000'], [$line->fresh()->quantity, $part->quantity]);
        $this->assertSame([$line->id, $line->photo_path, $line->supplier_id, $line->consignment_id], [$part->root(), $part->photo_path, $part->supplier_id, $part->consignment_id]);
        $this->assertSame('1500.0000', Profit::of($deal->fresh())->income->amount);
        $this->assertSame([$line->id, $part->id], $deal->lines()->pluck('id')->take(2)->all());

        $this->orders()->join($part);
        $this->assertSame('100.0000', $line->fresh()->quantity);
        $this->assertSame(2, $deal->lines()->count());

        $this->expectExceptionMessage('Type less than 100');
        $this->orders()->split($line->fresh(), '100');
    }

    public function test_a_part_is_joined_with_the_one_it_is_most_like(): void
    {
        $first = $this->exampleOrder()->lines()->first();
        $second = $this->orders()->saveItem($this->orders()->split($first, '40'), ['supplier' => 'Another one', 'unit_cost' => '99']);
        $third = $this->orders()->split($second, '10');

        $this->assertSame($second->id, $this->orders()->join($third)->id, 'the pieces of one supplier never go to another');
        $this->assertSame(['60.0000', '40.0000'], [$first->fresh()->quantity, $second->fresh()->quantity]);

        $third = $this->orders()->split($first->fresh(), '10');
        DealLine::whereKey([$second->id, $third->id])->update(['supplier_id' => $first->supplier_id, 'unit_cost' => $first->unit_cost, 'consignment_id' => null]);
        $this->assertSame($second->id, $this->orders()->join($third)->id, 'nor to another delivery');
        $this->assertSame($first->id, $this->orders()->join($second)->id);
        $this->assertSame('100.0000', $first->fresh()->quantity);
    }

    public function test_an_item_is_taken_out_and_brought_back_with_its_delivery(): void
    {
        $deal = $this->exampleOrder();
        $deal->charges()->delete();
        \DB::table('consignment_deal')->update(['share_is_manual' => false]);
        $line = $deal->lines()->first();

        $this->orders()->remove($line);
        $this->assertSame([1, 1], [$deal->lines()->count(), $deal->consignments()->count()]);

        $this->orders()->restore($line);
        $this->assertSame([2, 2], [$deal->lines()->count(), $deal->consignments()->count()]);
        $this->assertSame('150.0000', Profit::of($deal->fresh())->delivery->amount);
    }

    public function test_a_supplier_who_left_the_order_comes_back_with_what_was_typed_for_them(): void
    {
        $deal = $this->order();
        [$a, $b] = [$this->supplier('Supplier A')->id, $this->supplier('Supplier B')->id];
        $line = $this->orders()->add($deal, $lamp = ['description' => 'Lamp', 'unit_cost' => '70.5', 'unit_price' => '20', 'supplier_id' => $a]);
        $this->orders()->savePurchase($deal->purchases()->sole(), ['discount' => '10%', 'inside_china' => '14.10', 'currency' => 'CNY']);

        $now = fn (): array => [$deal->purchases()->pluck('supplier_id')->all(), Profit::of($deal->fresh())->cost->amount];
        $this->assertSame([[$a], '11.0000'], $now());

        // another supplier by mistake
        $this->orders()->saveItem($line, ['supplier_id' => $b]);
        $this->assertSame([[$b], '10.0000'], $now());
        $this->orders()->saveItem($line, ['supplier_id' => $a]);
        $this->assertSame([[$a], '11.0000'], $now());

        // taken away, then Undo
        $this->orders()->remove($line);
        $this->assertSame([[], '0.0000'], $now());
        $this->orders()->restore($line);
        $this->assertSame([[$a], '11.0000'], $now());

        // taken away, then another item of theirs
        $this->orders()->remove($line);
        $this->orders()->add($deal, $lamp);
        $this->assertSame([[$a], '11.0000'], $now());
        $this->assertSame(1, DealPurchase::withTrashed()->where('supplier_id', $a)->count());
    }

    public function test_an_order_without_items_can_be_cancelled_and_opened_again(): void
    {
        $this->assertSame('draft', $this->orders()->reopen($this->orders()->cancel($this->order()))->status);
    }

    public function test_cancel_gives_the_money_back_as_credit_and_reopen_undoes_it(): void
    {
        $deal = $this->exampleOrder();
        $invoice = app(InvoiceWriter::class)->make($deal);
        $payment = app(PaymentWriter::class)->receive($deal->customer, 1000, 'USD', dealId: $deal->id, settle: true);
        $purchase = $deal->purchases()->first();

        $this->orders()->cancel($deal->fresh(), [$purchase->id => ['amount' => '3525', 'worth' => '495']]);
        $deal = $deal->fresh();
        $this->assertSame(['cancelled', 'cancelled'], [$deal->status, $invoice->fresh()->status]);
        $this->assertSame('1000.0000', $payment->fresh('allocations')->left()->amount);
        $this->assertSame(['-3525.0000', '-495.0000'], [($back = SupplierPayment::query()->latest('id')->first())->amount, $back->actual_cost_base]);
        $this->assertSame('471.0000', Profit::of($deal)->cost->amount);

        $back->delete();
        $this->orders()->reopen($deal);
        $this->assertSame('issued', $invoice->fresh()->status);
        $this->assertSame('300.0000', $invoice->fresh('allocations')->left()->amount);
        $this->assertSame('534.0000', Profit::of($deal->fresh())->profit->amount);
        $this->assertNotContains($deal->fresh()->status, ['cancelled', 'closed']);
    }

    public function test_an_order_opened_again_keeps_the_invoice_that_took_the_place_of_the_old_one(): void
    {
        $deal = $this->exampleOrder();
        [$charge] = $deal->charges()->pluck('id')->all();
        $writer = app(InvoiceWriter::class);
        [$goods, $delivery] = [$writer->make($deal), $writer->makeForCharges($deal->fresh(), [$charge])];

        $this->orders()->cancel($deal->fresh());
        $new = $writer->make($deal->fresh());
        $this->orders()->reopen($deal->fresh());

        $this->assertSame(['cancelled', 'issued', 'issued'], [$goods->fresh()->status, $delivery->fresh()->status, $new->fresh()->status]);
    }

    public function test_finish_and_open_again(): void
    {
        $deal = $this->exampleOrder();
        $this->orders()->finish($deal);
        $this->assertNotNull($deal->fresh()->closed_at);
        $this->assertSame('closed', $deal->fresh()->status);

        $this->orders()->reopen($deal->fresh());
        $this->assertSame([null, 'arrived'], [$deal->fresh()->closed_at, $deal->fresh()->status]);
        $this->assertSame(2, Consignment::count());
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, Deal::count());
    }
}
