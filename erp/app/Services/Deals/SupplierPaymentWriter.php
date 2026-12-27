<?php

namespace App\Services\Deals;

use App\Models\DealPurchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Currency\LastRate;
use App\Services\Documents\DocumentNumberGenerator;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Paying China, in instalments or in one go.
 *
 * The reason this is a service rather than a form save is the second amount.
 * A payment records both what the supplier received and what leaving your hands
 * actually cost — and those are rarely the same number.
 */
class SupplierPaymentWriter
{
    public const METHODS = [
        'exchange' => 'Exchange office',
        'alipay' => 'Alipay',
        'wechat' => 'WeChat Pay',
        'agent' => 'Someone in China',
        'cash' => 'Cash',
        'bank' => 'Bank transfer',
    ];

    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly LastRate $lastRate,
    ) {}

    /**
     * One payment to a supplier, for one order or for several.
     *
     * It becomes one row for each order, all with the same reference, and what
     * it cost is shared by amount.
     *
     * @param  array<int, string>  $perPurchase  purchase id => amount
     * @param  ?Money  $cost  what the whole of it took out of the owner's pocket, in dollars or dinars
     * @param  string|float|null  $rate  units for one dollar: of the dinars it cost, or, with no cost typed, of the money they got
     * @return Collection<int, SupplierPayment>
     */
    public function pay(
        Supplier $supplier,
        array $perPurchase,
        string $currency,
        ?Money $cost = null,
        string|float|null $rate = null,
        ?string $paidAt = null,
        string $method = 'exchange',
        ?string $reference = null,
        ?string $notes = null,
    ): Collection {
        return DB::transaction(function () use ($supplier, $perPurchase, $currency, $cost, $rate, $paidAt, $method, $reference, $notes) {
            $together = Money::of(array_reduce($perPurchase, fn (string $sum, string $amount) => bcadd($sum, $amount, 4), '0'), $currency);
            $shares = $this->dollars($together, $cost, $rate)?->allocate($perPurchase);

            $rows = $supplier->purchases()->with('deal')->findMany(array_keys($perPurchase))->map(fn (DealPurchase $purchase) => $this->record(
                $purchase, $perPurchase[$purchase->id], $currency, $shares[$purchase->id]->amount ?? null, $paidAt, $method, $reference, $notes,
            ));

            if (blank($reference) && $rows->count() > 1) {
                $rows->each->update(['reference' => $rows->first()->number]);
            }

            return $rows->values();
        });
    }

    /** Corrects one payment, typed like in pay(). Money the supplier gave back stays money given back. */
    public function amend(
        SupplierPayment $payment,
        string $amount,
        string $currency,
        ?Money $cost = null,
        string|float|null $rate = null,
        ?string $paidAt = null,
        string $method = 'exchange',
        ?string $notes = null,
    ): SupplierPayment {
        return DB::transaction(function () use ($payment, $amount, $currency, $cost, $rate, $paidAt, $method, $notes) {
            $purchase = $payment->purchase()->with('deal')->firstOrFail();
            $sign = (float) $payment->amount < 0 ? -1 : 1;
            $paid = Money::of($amount, $currency);

            $payment->update([
                'amount' => $paid->times($sign)->amount,
                'currency' => $currency,
                'exchange_rate' => $purchase->deal->rateFor($currency),
                'base_amount' => $purchase->deal->toBase($paid)->times($sign)->amount,
                'actual_cost_base' => $this->dollars($paid, $cost, $rate)?->times($sign)->amount,
                'paid_at' => $paidAt ?? $payment->paid_at,
                'method' => $method,
                'notes' => $notes,
            ]);
            $this->refreshStatus($purchase->fresh());

            return $payment;
        });
    }

    /** What a payment really cost: typed in dollars or dinars, or worked out from the rate that was got. */
    private function dollars(Money $paid, ?Money $cost, string|float|null $rate): ?Money
    {
        $cost ??= (float) $rate ? $paid : null;

        return $cost?->through('USD', [$cost->currency => $rate ?? $this->lastRate->of($cost->currency) ?? 1]);
    }

    /**
     * Record a payment against a purchase.
     *
     * `actualCostBase` is what you really handed over, in dollars, including the
     * exchange house's cut. Left null it is simply unknown and the converted
     * amount stands — but recorded, it is the difference between reports that
     * match your pocket and reports that quietly flatter every deal.
     *
     * What is paid is bought, but a payment for no more than what is bought already buys nothing new.
     * A minus amount is money the supplier gave back.
     */
    public function record(
        DealPurchase $purchase,
        float|string $amount,
        ?string $currency = null,
        float|string|null $actualCostBase = null,
        ?string $paidAt = null,
        string $method = 'exchange',
        ?string $reference = null,
        ?string $notes = null,
    ): SupplierPayment {
        $purchase = $purchase->fresh(DealPurchase::OWED_WITH);

        $currency ??= $purchase->currency;
        $paid = Money::of($amount, $currency);
        $rate = $purchase->deal->rateFor($currency);

        $more = Pricing::cash($purchase->deal->toBase($paid))->isGreaterThan(Pricing::cash($purchase->owedBase()));

        return DB::transaction(function () use (
            $purchase, $paid, $more, $currency, $rate, $actualCostBase, $paidAt, $method, $reference, $notes
        ) {
            $payment = SupplierPayment::create([
                'supplier_id' => $purchase->supplier_id,
                'deal_purchase_id' => $purchase->id,
                'number' => $this->numbers->next('supplier_payment'),
                'amount' => $paid->amount,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'base_amount' => $purchase->deal->toBase($paid)->amount,
                'actual_cost_base' => $actualCostBase,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt ?? today(),
                'notes' => $notes,
                'recorded_by' => auth()->id(),
            ]);

            if ($paid->isPositive() && $more) {
                $purchase->lines()->whereNull('bought_at')->update(['bought_at' => $payment->paid_at]);
            }

            $this->refreshStatus($purchase->fresh());

            return $payment;
        });
    }

    /**
     * Move the purchase's status to match what has actually been paid.
     *
     * Derived rather than chosen, because a status someone has to remember to
     * change is a status that is wrong most of the time. Cancelled and received
     * are left alone — those are statements about goods, not money, and paying
     * a bill does not un-receive a shipment.
     */
    public function refreshStatus(DealPurchase $purchase): DealPurchase
    {
        $purchase->loadMissing(DealPurchase::OWED_WITH);

        if (in_array($purchase->status, ['cancelled', 'received'], true)) {
            return $purchase;
        }

        $paid = $purchase->paidBase();

        $status = match (true) {
            $paid->isZero() => $purchase->status === 'draft' ? 'draft' : 'ordered',
            $purchase->isFullyPaid() => 'paid',
            default => 'paid_partial',
        };

        $purchase->update(['status' => $status]);

        return $purchase->refresh();
    }

    /**
     * A deposit of the usual size, as a starting figure.
     *
     * China suppliers commonly want 30% up front and the balance before
     * shipping. The supplier's own recorded deposit percent wins where it is
     * known, because "usual" varies by who you are buying from.
     */
    public function suggestedDeposit(DealPurchase $purchase): Money
    {
        $percent = (float) ($purchase->supplier->deposit_percent ?? 0) ?: 30.0;

        return $purchase->goodsTotal()->times($percent / 100)->roundTo(Money::SCALE);
    }
}
