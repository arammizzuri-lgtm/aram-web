<?php

namespace App\Services\Suppliers;

use App\Models\DealPurchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Support\Collection;

/** What the owner still owes in China, in the money of each supplier. */
class SupplierAccount
{
    private const WITH = [
        'purchases.deal.customer', 'purchases.lines.consignment', 'purchases.costs', 'purchases.payments', 'purchases.adjustments', 'payments',
    ];

    /** @return array<string, Money> by currency; below zero, they have money of the owner */
    public function owed(Supplier $supplier): array
    {
        return $this->count($supplier->load(self::WITH))['owed'];
    }

    /** @return Collection<int, array{supplier: Supplier, owed: array<string, Money>, dollars: Money}> the biggest first */
    public function everyone(): Collection
    {
        return Supplier::query()->with(self::WITH)->get()
            ->map(fn (Supplier $supplier) => ['supplier' => $supplier, ...$this->count($supplier)])
            ->reject(fn (array $row) => $row['owed'] === [])
            ->sortByDesc(fn (array $row) => $row['dollars']->toFloat())
            ->values();
    }

    /** The same as one number, each order at its own rate. */
    public function inDollars(Supplier $supplier): Money
    {
        return $this->count($supplier->load(self::WITH))['dollars'];
    }

    /**
     * A cancelled order owes nobody anything: what was paid and did not come back is a loss, not a credit.
     *
     * @return array{owed: array<string, Money>, dollars: Money}
     */
    private function count(Supplier $supplier): array
    {
        $before = Money::of($supplier->opening_balance ?? 0, 'USD');
        // each amount in its own money, and in dollars
        $amounts = $supplier->purchases->where('deal.status', '!=', 'cancelled')
            ->map(fn (DealPurchase $purchase) => [$owed = $purchase->owed(), $purchase->deal->toBase($owed)])
            ->concat($supplier->payments->whereNull('deal_purchase_id')->map(fn (SupplierPayment $payment) => [
                Money::of($payment->amount, $payment->currency)->negated(), Money::of($payment->base_amount, 'USD')->negated(),
            ]))->push([$before, $before]);

        return ['owed' => Pricing::byCurrency($amounts->pluck(0)), 'dollars' => Money::sum(...$amounts->pluck(1))];
    }
}
