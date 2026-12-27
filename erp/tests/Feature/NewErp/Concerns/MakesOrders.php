<?php

namespace Tests\Feature\NewErp\Concerns;

use App\Models\Consignment;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Deals\DealWriter;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\SupplierPaymentWriter;
use Database\Seeders\FoundationSeeder;
use Database\Seeders\ReferenceDataSeeder;
use Database\Seeders\RolePermissionSeeder;

/** The orders the new ERP is tried on, first of all the example of the design: $1,500 − $966 = $534. */
trait MakesOrders
{
    protected function signIn(): User
    {
        $this->seed([FoundationSeeder::class, ReferenceDataSeeder::class, RolePermissionSeeder::class]);

        $owner = User::create(['name' => 'Owner', 'email' => 'owner@test.local', 'password' => 'password', 'is_active' => true]);
        $owner->assignRole('owner');
        $this->actingAs($owner);

        return $owner;
    }

    protected function client(string $name = 'Client A', array $more = []): Customer
    {
        return Customer::firstOrCreate(['name' => $name], $more + ['code' => 'C-'.(Customer::withTrashed()->count() + 1), 'default_currency' => 'USD']);
    }

    protected function supplier(string $name = 'Supplier A', array $more = []): Supplier
    {
        return Supplier::firstOrCreate(['name' => $name], $more + ['code' => 'S-'.(Supplier::withTrashed()->count() + 1), 'default_currency' => 'CNY']);
    }

    protected function order(array $more = []): Deal
    {
        return Deal::create($more + [
            'number' => 'T-'.str_pad((string) (Deal::withTrashed()->count() + 1), 4, '0', STR_PAD_LEFT),
            'customer_id' => $more['customer_id'] ?? $this->client()->id,
            'deal_date' => '2026-10-01', 'sell_currency' => 'USD', 'rmb_usd_rate' => 7.05, 'iqd_usd_rate' => 1480,
        ])->fresh();
    }

    protected function item(Deal $deal, array $more = []): DealLine
    {
        return DealLine::create($more + [
            'deal_id' => $deal->id, 'description' => 'Lamp', 'quantity' => 1, 'unit_cost' => 0, 'cost_currency' => 'CNY',
            'unit_price' => 0, 'pricing_method' => 'manual', 'display_order' => $deal->lines()->count(),
        ])->fresh();
    }

    protected function sync(Deal $deal): Deal
    {
        return app(DealWriter::class)->sync($deal->fresh());
    }

    /** Written straight into the tables, so it does not lean on the writers it is used to test. */
    protected function exampleOrder(array $more = []): Deal
    {
        $deal = $this->order($more);
        $facts = ['bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10'];

        $air = Consignment::create(['tracking_number' => 'Air-2026-0012', 'mode' => 'air_no_battery', 'status' => 'arrived',
            'freight_amount' => 60, 'freight_currency' => 'USD', 'freight_base' => 60, 'is_real_cost' => true]);
        $sea = Consignment::create(['tracking_number' => 'Sea-2026-0007', 'mode' => 'sea', 'status' => 'in_transfer',
            'freight_amount' => 90, 'freight_currency' => 'USD', 'freight_base' => 90, 'is_real_cost' => false]);

        $this->item($deal, $facts + ['description' => 'Crystals', 'supplier_id' => $this->supplier('Supplier A')->id,
            'quantity' => 100, 'unit_cost' => 35.25, 'unit_price' => 8, 'consignment_id' => $air->id]);
        $this->item($deal, $facts + ['description' => 'Fabric', 'supplier_id' => $this->supplier('Supplier B')->id,
            'quantity' => 100, 'unit' => 'm', 'unit_cost' => 21.15, 'unit_price' => 5, 'consignment_id' => $sea->id]);
        $deal = $this->sync($deal);

        foreach ([[$air, 60, 80, 'Crystals'], [$sea, 90, 120, 'Fabric']] as [$delivery, $cost, $price, $what]) {
            $delivery->deals()->attach($deal->id, ['freight_share' => $cost, 'freight_share_base' => $cost, 'share_is_manual' => true]);
            $deal->charges()->create(['kind' => 'delivery', 'label' => "Delivery: {$what}", 'consignment_id' => $delivery->id,
                'method' => 'typed', 'amount' => $price, 'amount_base' => $price]);
        }

        foreach ($deal->purchases()->with('lines')->get() as $purchase) {
            $amount = $purchase->goodsTotal();
            SupplierPayment::create(['supplier_id' => $purchase->supplier_id, 'deal_purchase_id' => $purchase->id, 'number' => 'SP-'.$purchase->id,
                'amount' => $amount->amount, 'currency' => 'CNY', 'exchange_rate' => 7.05, 'base_amount' => $deal->toBase($amount)->amount,
                'actual_cost_base' => $purchase->lines->first()->description === 'Crystals' ? 510 : 306, 'method' => 'exchange', 'paid_at' => '2026-10-02']);
        }

        return $deal->fresh();
    }

    /** One lamp for $20 that cost ¥70.50, ¥10 of it came back, with a delivery that cost $5: all handed over and paid. */
    protected function doneOrder(): Deal
    {
        $number = Consignment::count() + 1;
        $deal = $this->order(['customer_id' => $this->client("Client {$number}")->id]);
        $delivery = Consignment::create(['tracking_number' => "Sea {$number}", 'mode' => 'sea', 'status' => 'delivered', 'freight_amount' => 5, 'freight_currency' => 'USD', 'freight_base' => 5, 'is_real_cost' => true]);
        $this->item($deal, ['unit_cost' => 70.5, 'unit_price' => 20, 'supplier_id' => $this->supplier()->id, 'consignment_id' => $delivery->id,
            'bought_at' => '2026-10-02', 'in_china_at' => '2026-10-10', 'handed_over_at' => '2026-10-30']);
        $purchase = $this->sync($deal)->purchases()->value('id');
        $deal->consignments()->attach($delivery->id, ['freight_share' => 5, 'freight_share_base' => 5]);
        $deal->adjustments()->create(['side' => 'supplier', 'deal_purchase_id' => $purchase, 'amount' => 10, 'currency' => 'CNY', 'happened_on' => '2026-10-20']);
        app(SupplierPaymentWriter::class)->pay($this->supplier(), [$purchase => '60.5'], 'CNY', paidAt: '2026-10-02');
        app(InvoiceWriter::class)->make($deal->fresh());
        app(PaymentWriter::class)->receive($deal->customer, '20', 'USD', paidAt: '2026-10-31', dealId: $deal->id, settle: true);

        return $deal->fresh();
    }
}
