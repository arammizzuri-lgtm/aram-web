<?php

namespace Tests\Feature\NewErp;

use App\Models\Deal;
use App\Services\Deals\Finished;
use App\Services\Deals\InvoiceWriter;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** That an order is finished is remembered, and forgotten as soon as anything of it changes. */
class FinishedTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 09:00:00');
        $this->signIn();
    }

    #[Test]
    public function it_is_worked_out_once(): void
    {
        [$first, $second] = [$this->doneOrder(), $this->order()];
        $this->item($second);
        $before = $first->updated_at;

        $this->travel(1)->minutes();
        $this->assertSame([$first->id], Finished::ids()->all());
        $this->travel(1)->minutes();
        DB::enableQueryLog();
        $this->assertSame([$first->id], Finished::ids()->all());

        $this->assertCount(3, DB::getQueryLog(), 'the items, payments and invoices were read again');
        $this->assertEquals($before, $first->fresh()->updated_at, 'looking at an order is no change of it');
    }

    /** @param Closure(Deal): mixed $change */
    #[Test, DataProvider('changes')]
    public function a_change_opens_it_again(Closure $change): void
    {
        $deal = $this->doneOrder();
        $this->assertSame([$deal->id], Finished::ids()->all());
        $this->assertSame([$deal->id], Finished::ids()->all());
        $change($deal);   // in the same second
        $this->assertSame([], Finished::ids()->all());

        $deal->delete();
        $deal = $this->doneOrder();
        $this->travel(1)->minutes();
        $this->assertSame([$deal->id], Finished::ids()->all());
        $this->travel(1)->days();
        $change($deal);
        $this->assertSame([], Finished::ids()->all());
    }

    /** @return array<string, array{Closure(Deal): mixed}> */
    public static function changes(): array
    {
        return [
            'another price' => [fn (Deal $deal) => $deal->lines()->first()->update(['unit_price' => 25])],
            'another cost' => [fn (Deal $deal) => $deal->lines()->first()->update(['unit_cost' => 90])],
            'not handed over after all' => [fn (Deal $deal) => $deal->lines()->first()->update(['handed_over_at' => null])],
            'one more item' => [fn (Deal $deal) => $deal->lines()->create(['description' => 'Chair', 'quantity' => 1, 'unit_cost' => 1, 'cost_currency' => 'CNY', 'unit_price' => 1, 'handed_over_at' => '2026-10-30'])],
            'an item is gone' => [fn (Deal $deal) => $deal->lines()->first()->delete()],
            'a commission' => [fn (Deal $deal) => $deal->update(['commission_percent' => 10])],
            'a delivery to bill' => [fn (Deal $deal) => $deal->charges()->create(['kind' => 'delivery', 'method' => 'typed', 'amount' => 8, 'amount_base' => 8])],
            'the supplier gave nothing back' => [fn (Deal $deal) => $deal->adjustments()->first()->delete()],
            'delivery inside China' => [fn (Deal $deal) => $deal->purchases()->first()->costs()->create(['description' => 'Delivery inside China', 'amount' => 15, 'currency' => 'CNY', 'base_amount' => 2.13])],
            'the supplier was paid less' => [fn (Deal $deal) => $deal->purchases()->first()->payments()->first()->update(['amount' => 50])],
            'the supplier was not paid' => [fn (Deal $deal) => $deal->purchases()->first()->payments()->first()->delete()],
            'a discount of the supplier is taken back' => [fn (Deal $deal) => $deal->purchases()->first()->update(['discount_amount' => -5])],
            'the client did not pay' => [fn (Deal $deal) => $deal->payments()->first()->allocations()->first()->delete()],
            'the invoice is withdrawn' => [fn (Deal $deal) => app(InvoiceWriter::class)->withdraw($deal->invoices()->first())],
            'another discount on the invoice' => [fn (Deal $deal) => $deal->invoices()->first()->update(['discount' => 1])],
            'the invoice says something else' => [fn (Deal $deal) => $deal->invoices()->first()->lines()->first()->update(['line_total' => 19])],
            'the delivery was a guess' => [fn (Deal $deal) => $deal->consignments()->first()->update(['is_real_cost' => false])],
            'its part of the delivery is empty' => [fn (Deal $deal) => $deal->consignments()->first()->pivot->update(['freight_share' => 0])],
        ];
    }

    #[Test]
    public function a_new_version_of_the_program_looks_at_every_order_again(): void
    {
        $deal = $this->doneOrder();
        Finished::ids();
        $this->assertNotNull($deal->fresh()->finished_at);

        $this->artisan('erp:provision');
        $this->assertNull($deal->fresh()->finished_at);
    }
}
