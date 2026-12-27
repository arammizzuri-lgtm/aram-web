<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Services\Deals\DealWriter;
use App\Services\Deals\ItemSteps;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * One supplier's side of one deal — the internal purchase invoice.
 *
 * Private. Never shown to a customer and never printed on anything they see.
 *
 * You do not create these directly: naming a supplier on a deal line creates or
 * attaches one. It exists as its own record so that payments, the supplier's
 * own invoice reference, and extra purchasing costs have somewhere to live that
 * a line cannot provide.
 */
class DealPurchase extends Model
{
    use RemembersValues, SoftDeletes;

    /**
     * A purchase counts only while the deal it was bought for does.
     *
     * The deal's own delete dialog promises "its figures leave the reports",
     * and for the selling side that was true. The buying side stayed: costs
     * kept counting as money owed to suppliers with no deal on any screen to
     * trace them back to, and the only way to be rid of them was to go and
     * delete every purchase by hand — which is exactly what happened.
     *
     * Not deleted along with the deal, for the same reason as everywhere else
     * here: restore the deal and its purchases, and the money already sent
     * against them, come back untouched.
     */
    protected static function booted(): void
    {
        static::addGlobalScope('dealStillThere', function (Builder $query): void {
            $query->whereHas('deal');
        });

        /*
         * A concession typed here has to reach the deal it was given on.
         *
         * This document is edited on its own screen, which never touches the
         * deal form — so without this the deal would go on reporting the profit
         * it had before the supplier knocked anything off, until somebody
         * happened to open it and press save.
         *
         * DealWriter writes back with `saveQuietly()`, so this cannot loop.
         */
        static::saved(function (self $purchase): void {
            if (! $purchase->wasChanged(['discount_percent', 'discount_amount', 'currency'])) {
                return;
            }

            $purchase->loadMissing('deal');

            if ($purchase->deal !== null) {
                app(DealWriter::class)->syncDiscounts($purchase->deal);
            }
        });
    }

    /** What owed() reads. */
    public const OWED_WITH = ['deal', 'lines.consignment', 'costs', 'payments', 'adjustments'];

    public const STATUSES = [
        'draft' => 'Draft',
        'ordered' => 'Ordered',
        'paid_partial' => 'Part paid',
        'paid' => 'Paid',
        'received' => 'Received',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'deal_id', 'supplier_id', 'number', 'supplier_reference', 'currency',
        'discount_percent', 'discount_amount', 'discount_base',
        'status', 'bought_at_risk', 'ordered_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'ordered_at' => 'date',
            'bought_at_risk' => 'boolean',
            'discount_percent' => 'decimal:4',
            'discount_amount' => 'decimal:4',
            'discount_base' => 'decimal:4',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DealLine::class);
    }

    public function costs(): HasMany
    {
        return $this->hasMany(PurchaseCost::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(DealAdjustment::class);
    }

    // ---------------------------------------------------------------- money

    /** The goods, in the supplier's own currency. */
    public function goodsTotal(): Money
    {
        return $this->goodsOf($this->lines);
    }

    /** @param Collection<int, DealLine> $lines */
    private function goodsOf(Collection $lines): Money
    {
        return $lines->reduce(
            fn (Money $sum, DealLine $line) => $sum->plus($this->inOwnCurrency($line->costTotal())),
            Money::zero($this->currency),
        );
    }

    private function inOwnCurrency(Money $amount): Money
    {
        if ($amount->currency === $this->currency) {
            return $amount;
        }

        $this->loadMissing('deal');

        return Money::of($this->deal->toBase($amount)->times($this->deal->rateFor($this->currency))->amount, $this->currency);
    }

    /**
     * What this supplier still gets, in their own currency. Below zero: they owe you.
     *
     * Only what is bought. Counted in their currency and not in dollars, because
     * a rate that is corrected later must not turn a paid order into a debt.
     * Load OWED_WITH first when there are many.
     */
    public function owed(): Money
    {
        $this->loadMissing(self::OWED_WITH);

        return $this->unpaid($this->lines->filter(fn (DealLine $line) => ItemSteps::of($line) !== 'to_buy'));
    }

    public function owedBase(): Money
    {
        return $this->loadMissing('deal')->deal->toBase($this->owed());
    }

    /** What it takes to pay for all of it, also what is not bought yet. */
    public function leftToPay(): Money
    {
        $this->loadMissing(self::OWED_WITH);

        return $this->unpaid($this->lines);
    }

    /** Where it stands with paying them: "¥705 left", "paid", "not bought yet". */
    public function stateWords(): string
    {
        $left = $this->leftToPay();
        $cash = Pricing::cash($left->absolute())->short();

        return match (true) {
            $left->isNegative() => "{$cash} too much",
            $left->isZero() => 'paid',
            $this->payments->isEmpty() && $this->lines->every(fn (DealLine $line) => ItemSteps::of($line) === 'to_buy') => 'not bought yet',
            default => "{$cash} left",
        };
    }

    /** @param Collection<int, DealLine> $lines */
    private function unpaid(Collection $lines): Money
    {
        $goods = $this->goodsOf($lines);
        $sum = fn (iterable $rows) => collect($rows)->reduce(
            fn (Money $sum, $row) => $sum->plus($this->inOwnCurrency(Money::of($row->amount, $row->currency))),
            Money::zero($this->currency),
        );

        $owed = $goods
            ->minus($goods->isPositive() ? $this->discountOn($goods) : Money::zero($this->currency))
            ->plus($sum($this->costs))
            ->minus($sum($this->adjustments))
            ->minus($sum($this->payments));

        return Pricing::isCrumb($owed) ? Money::zero($this->currency) : $owed;
    }

    public function goodsTotalBase(): Money
    {
        $total = Money::zero('USD');

        foreach ($this->lines as $line) {
            $total = $total->plus($line->costTotalBase());
        }

        return $total;
    }

    /**
     * This supplier's concession on their own order, in their own currency.
     *
     * A percentage of the goods, a typed sum, or both — a supplier saying "5%
     * off, and another ¥200 off the carriage" is making one concession in two
     * parts. Derived rather than stored so that editing a line re-answers it;
     * the frozen dollar value beside it is what reporting reads.
     */
    public function discountTotal(): Money
    {
        return $this->discountOn($this->goodsTotal());
    }

    private function discountOn(Money $goods): Money
    {
        $percentage = ((float) $this->discount_percent) > 0
            ? $goods->times((float) $this->discount_percent / 100, Money::CALC_SCALE)
            : Money::zero($this->currency);

        return Money::of($percentage->amount, $this->currency)
            ->plus(Money::of($this->discount_amount ?: 0, $this->currency));
    }

    /** What you actually owe for the goods, after their discount. */
    public function netGoodsTotal(): Money
    {
        return $this->goodsTotal()->minus($this->discountTotal());
    }

    /** The discount as it was valued on the day, in USD. */
    public function discountBase(): Money
    {
        return Money::of($this->discount_base, 'USD');
    }

    public function netGoodsTotalBase(): Money
    {
        return $this->goodsTotalBase()->minus($this->discountBase());
    }

    public function hasDiscount(): bool
    {
        return ((float) $this->discount_percent) > 0 || ((float) $this->discount_amount) > 0;
    }

    /** Inspection, packing, the supplier's delivery to the collection point. */
    public function extraCostsBase(): Money
    {
        return Money::of($this->costs->sum('base_amount'), 'USD');
    }

    /**
     * What this purchase comes to, and therefore what is still owed.
     *
     * Net of the discount: the whole point of the supplier knocking money off
     * is that you send them less, so a total that ignored it would keep the
     * supplier's balance permanently overstated and "still owed" would never
     * reach zero however much you paid.
     */
    public function totalBase(): Money
    {
        return $this->netGoodsTotalBase()->plus($this->extraCostsBase());
    }

    /**
     * What the supplier has received, in USD.
     *
     * Deliberately `base_amount`, not `actual_cost_base`: what you still owe is
     * settled by what reached them. The exchange house's cut is a cost you bear,
     * not credit against the debt.
     */
    public function paidBase(): Money
    {
        return Money::of($this->payments->sum('base_amount'), 'USD');
    }

    public function outstandingBase(): Money
    {
        return $this->loadMissing('deal')->deal->toBase($this->leftToPay());
    }

    /**
     * What sending the money really cost, above what the supplier received.
     *
     * Recorded because the quoted rate is not the rate you trade at. Left out,
     * every deal reports slightly more profit than you actually made — by an
     * amount too small to look like an error and too consistent to be noise.
     */
    public function transferLossBase(): Money
    {
        $loss = Money::zero('USD');

        foreach ($this->payments as $payment) {
            $loss = $loss->plus($payment->transferLossBase());
        }

        return $loss;
    }

    public function isFullyPaid(): bool
    {
        return ! $this->leftToPay()->isPositive();
    }

    /**
     * Goods on order that nobody has committed to buying — right now.
     *
     * `bought_at_risk` records that the purchase was *made* before approval and
     * never changes afterwards, which is a true fact and the wrong question.
     * The question is whether the risk is still open, and it stops being open
     * the moment the customer says yes.
     *
     * The two had drifted: the dashboard already asked whether the deal was
     * approved, while the purchases screen showed only the frozen flag. So the
     * headline could read "everything is approved" while every row underneath
     * carried a warning. Both read this now.
     */
    public function isAtRisk(): bool
    {
        return (bool) $this->bought_at_risk
            && $this->status !== 'cancelled'
            && $this->deal !== null
            && $this->deal->approved_at === null
            && $this->deal->status !== 'cancelled';
    }

    /** The same rule as a query, for the list filter and the dashboard total. */
    public function scopeAtRisk(Builder $query): Builder
    {
        return $query
            ->where('bought_at_risk', true)
            ->whereNot('status', 'cancelled')
            ->whereHas('deal', fn (Builder $deal) => $deal
                ->whereNull('approved_at')
                ->whereNot('status', 'cancelled'));
    }
}
