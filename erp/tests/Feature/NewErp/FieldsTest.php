<?php

namespace Tests\Feature\NewErp;

use App\Models\Consignment;
use App\Models\DealLine;
use App\Support\Kurdistan;
use App\Support\Typed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class FieldsTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    /** Models remember a decimal they worked out, but never an old one. */
    public function test_a_number_that_changed_is_read_again(): void
    {
        $line = $this->item($this->order(), ['unit_cost' => 35.25]);
        $this->assertSame(['35.2500', '35.2500'], [$line->unit_cost, $line->unit_cost]);

        $line->unit_cost = 36;
        $this->assertSame('36.0000', $line->unit_cost);
        DealLine::query()->update(['unit_cost' => 37.5]);
        $this->assertSame(['36.0000', '37.5000'], [$line->unit_cost, $line->refresh()->unit_cost]);
        $line->ready_days = 3;
        $line->markup_percent = null;
        $this->assertSame([3, null], [$line->ready_days, $line->markup_percent]);
    }

    #[DataProvider('typed')]
    public function test_numbers_are_read_the_way_people_type_them(?string $typed, ?string $meant): void
    {
        $this->assertSame($meant, Typed::number($typed));
    }

    public static function typed(): array
    {
        return [
            ['1300', '1300'], ['1,300', '1300'], ['1,470,000', '1470000'], ['1.470.000', '1470000'], ['1,300.50', '1300.50'], ['1.300,50', '1300.50'],
            ['١٣٠٠', '1300'], ['١٬٣٠٠', '1300'], ['۳۵٫۲۵', '35.25'], ['¥35.25 ', '35.25'], ['$ 8', '8'], ['148 000 IQD', '148000'], ['15%', '15'],
            ['3,5', '3.5'], ['35,25', '35.25'], ['.5', '0.5'], ['5.', '5'], ['0', '0'], ['-4', '-4'], ['−4', '-4'], ['', null], ['  ', null], [null, null],
        ];
    }

    #[DataProvider('notNumbers')]
    public function test_what_is_no_number_is_refused_not_saved_as_nothing(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Type a number, like 35.25');
        Typed::number($typed);
    }

    public static function notNumbers(): array
    {
        return [['abc'], ['12 pcs x 3'], ['1,30,0'], ['1.2.3'], ['-'], ['$']];
    }

    #[DataProvider('phones')]
    public function test_a_phone_number_is_ready_for_whatsapp(?string $typed, string $meant): void
    {
        $this->assertSame($meant, Typed::international($typed));
    }

    public static function phones(): array
    {
        return [
            ['0750 123 4567', '9647501234567'], ['750-123-4567', '9647501234567'], ['+964 750 123 4567', '9647501234567'], ['00964 750 123 4567', '9647501234567'],
            ['+964 (0) 750 123 4567', '9647501234567'], ['+964 0750 123 4567', '9647501234567'], ['٠٧٥٠ ١٢٣ ٤٥٦٧', '9647501234567'],
            ['0750 123 4567 / 0770 000 0000', '9647501234567'], ['0750 123 4567، 0770 000 0000', '9647501234567'],
            ['+86 138 0013 8000', '8613800138000'], ['ask Karwan', ''], ['', ''], [null, ''],
        ];
    }

    public function test_today_is_the_day_in_kurdistan(): void
    {
        $this->travelTo('2026-12-26 23:30:00');
        $this->assertSame('2026-12-27 00:00:00', Kurdistan::today()->toDateTimeString());
        $this->assertSame('02:30', Kurdistan::now()->format('H:i'));
        $this->travelTo('2026-12-26 20:30:00');
        $this->assertSame('2026-12-26', Kurdistan::today()->toDateString());
    }

    public function test_the_new_fields_are_added_without_losing_a_row(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $deal->invoices()->create(['customer_id' => $deal->customer_id, 'number' => 'CI-1', 'type' => 'goods', 'status' => 'issued',
            'currency' => 'USD', 'total' => 1300, 'total_base' => 1300, 'invoice_date' => '2026-10-02']);
        $invoice->lines()->create(['deal_line_id' => $deal->lines->first()->id, 'description' => 'Crystals', 'quantity' => 100, 'unit_price' => 8, 'line_total' => 800]);

        $migration = require database_path('migrations/2026_12_27_100000_new_order_fields.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('deal_lines', 'consignment_id'));
        $this->assertFalse(Schema::hasIndex('customer_invoices', ['deal_id']));
        $before = $this->rows();
        $this->assertSame(2, $before['deal_lines']);
        $this->assertSame(2, $before['consignment_deal']);

        $migration->up();
        $migration->up();
        $this->assertEquals($before, array_intersect_key($this->rows(), $before));
        $this->assertTrue(Schema::hasColumn('deal_lines', 'consignment_id'));
        $this->assertTrue(Schema::hasIndex('customer_invoices', ['deal_id']));
        $this->assertTrue(Schema::hasTable('deal_charges'));
    }

    /** @return array<string, int> */
    private function rows(): array
    {
        return collect(Schema::getTableListing(schemaQualified: false))->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()])->all();
    }

    public function test_a_delivery_has_a_short_name(): void
    {
        $this->assertSame('Sea 7', (new Consignment(['mode' => 'sea', 'tracking_number' => 'Sea-2026-0007']))->name());
        $this->assertSame('Air 12', (new Consignment(['mode' => 'air_battery', 'tracking_number' => 'Air-2026-0012']))->name());
        $this->assertSame('Sea MSKU 123', (new Consignment(['mode' => 'sea', 'tracking_number' => 'MSKU 123']))->name());
    }

    public function test_a_deleted_delivery_counts_as_none_until_it_is_back(): void
    {
        $line = $this->exampleOrder()->lines()->with('consignment')->first();
        $this->assertSame('Air 12', $line->consignment->name());

        $line->consignment->delete();
        $this->assertNull($line->fresh('consignment')->consignment);

        Consignment::withTrashed()->find($line->consignment_id)->restore();
        $this->assertSame('Air 12', $line->fresh('consignment')->consignment->name());
    }

    public function test_a_deleted_item_leaves_the_sums_and_comes_back(): void
    {
        $deal = $this->exampleOrder();
        $line = $deal->lines()->first();
        $line->delete();
        $this->assertSame('500.0000', $this->sync($deal)->load('lines')->goodsRevenue()->amount);

        DealLine::withTrashed()->find($line->id)->restore();
        $this->assertSame('1300.0000', $this->sync($deal)->load('lines')->goodsRevenue()->amount);
    }

    public function test_the_parts_of_a_split_item_share_one_root(): void
    {
        $deal = $this->order();
        $first = $this->item($deal);
        $second = $this->item($deal, ['split_from_id' => $first->id]);
        $this->assertSame([$first->id, $first->id], [$first->root(), $second->root()]);
    }
}
