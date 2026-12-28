<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Services\Deals\DealDiscounts;
use App\Services\Deals\PaperLines;
use App\Services\Deals\Profit;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * One customer request, from "they asked" to "they paid".
 *
 * This is the centre of the system. It replaces the old sales-order-plus-
 * purchase-order-plus-shipment arrangement, which assumed goods pass through a
 * warehouse and could therefore be tracked independently of any customer. Here
 * nothing is ever bought except against a request that already exists, so the
 * request is the only sensible thing to organise around.
 */
class Deal extends Model
{
    use RemembersValues, SoftDeletes;

    public const STATUSES = [
        'draft' => 'Draft',
        'quoted' => 'Quoted',
        'approved' => 'Approved',
        'purchasing' => 'Purchasing',
        'shipping' => 'Shipping',
        'arrived' => 'Arrived',
        'delivered' => 'Delivered',
        'closed' => 'Closed',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'number', 'customer_id', 'status', 'deal_date', 'expected_delivery',
        'rmb_usd_rate', 'iqd_usd_rate', 'sell_currency',
        'deal_commission', 'deal_commission_currency',
        'supplier_discount_percent', 'supplier_discount_amount', 'supplier_discount_currency',
        'pass_supplier_discount_on', 'profit_discount_percent', 'profit_discount_amount',
        'supplier_discount_base', 'customer_discount', 'customer_discount_base',
        'customer_notes', 'internal_notes', 'created_by', 'approved_at', 'closed_at',
        'commission_percent', 'commission_hidden', 'client_discount_percent', 'is_service',
    ];

    protected function casts(): array
    {
        return [
            'deal_date' => 'date',
            'expected_delivery' => 'date',
            'rmb_usd_rate' => 'decimal:6',
            'iqd_usd_rate' => 'decimal:6',
            'deal_commission' => 'decimal:4',
            'supplier_discount_percent' => 'decimal:4',
            'supplier_discount_amount' => 'decimal:4',
            'pass_supplier_discount_on' => 'boolean',
            'profit_discount_percent' => 'decimal:4',
            'profit_discount_amount' => 'decimal:4',
            'supplier_discount_base' => 'decimal:4',
            'customer_discount' => 'decimal:4',
            'customer_discount_base' => 'decimal:4',
            'approved_at' => 'datetime',
            'closed_at' => 'datetime',
            'commission_percent' => 'decimal:4',
            'commission_hidden' => 'boolean',
            'client_discount_percent' => 'decimal:4',
            'is_service' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // a delivery it shares has one order less, or one more again
        static::deleted(fn (self $deal) => app(ConsignmentWriter::class)->orderGone($deal));
        static::restored(fn (self $deal) => app(ConsignmentWriter::class)->orderBack($deal));
    }

    /**
     * The order as it is this moment, to be changed.
     *
     * Call it first in a transaction: writing before reading makes a second
     * press, or the other device, wait until the first one is done.
     *
     * @param  list<string>  $with
     */
    public static function locked(int $id, array $with = []): self
    {
        static::query()->whereKey($id)->update(['updated_at' => now()]);

        return static::query()->with($with)->findOrFail($id);
    }

    /** Without what only carries a service (ServiceWriter): nobody ordered that. */
    public function scopeOrders(Builder $query): void
    {
        $query->where(fn (Builder $deal) => $deal->whereNull('is_service')->orWhere('is_service', false));
    }

    /** Every word that was typed is in the client's name, a number or an item. */
    public function scopeFoundBy(Builder $query, string $typed): void
    {
        $query->orders();

        foreach (preg_split('/\s+/u', trim($typed), flags: PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn (Builder $deal) => $deal
                ->where('number', 'like', "%{$word}%")
                ->orWhereHas('customer', fn ($client) => $client->where('name', 'like', "%{$word}%"))
                ->orWhereHas('invoices', fn ($invoice) => $invoice->where('number', 'like', "%{$word}%"))
                ->orWhereHas('lines', fn ($line) => $line->whereAny(['description', 'description_ku'], 'like', "%{$word}%"))
                // its batch number, not the names the ERP gives: "sea" would find them all
                ->orWhereHas('consignments', fn ($delivery) => $delivery->where('tracking_number', 'like', "%{$word}%")
                    ->whereNot(fn ($named) => $named->where('tracking_number', 'like', 'Sea-20%')->orWhere('tracking_number', 'like', 'Air-20%')->orWhere('tracking_number', 'like', 'Cargo-20%'))));
        }
    }

    // ------------------------------------------------------------ relations

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(DealLine::class)->orderBy('display_order')->orderBy('id');
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(DealPurchase::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderByDesc('version');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CustomerInvoice::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function consignments(): BelongsToMany
    {
        return $this->belongsToMany(Consignment::class)
            ->using(ConsignmentDeal::class)
            ->withPivot(['freight_share', 'freight_share_base', 'share_is_manual', 'cartons', 'kg', 'cbm'])
            ->withTimestamps();
    }

    /** @return Collection<int, Consignment> the deliveries nobody said an item of */
    public function emptyDeliveries(): Collection
    {
        return $this->consignments->whereNotIn('id', $this->lines->pluck('consignment_id'));
    }

    /** What the client pays beside the items: deliveries, handling, other. */
    public function charges(): HasMany
    {
        return $this->hasMany(DealCharge::class)->orderBy('id');
    }

    /** Money given back, by the owner or by a supplier, because something was wrong. */
    public function adjustments(): HasMany
    {
        return $this->hasMany(DealAdjustment::class)->orderBy('id');
    }

    /** Client's payments made for this order. Money on account belongs to none. */
    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** The quotation the customer actually agreed to, if any. */
    public function approvedQuotation(): ?Quotation
    {
        return $this->quotations()->where('status', 'approved')->first();
    }

    // ---------------------------------------------------------------- money

    /**
     * Convert an amount in one of the deal's currencies into USD.
     *
     * The single place the direction of a rate is decided. Rates are stored the
     * way you type them — units of foreign currency per one dollar, so 7.20 for
     * yuan and 1,470 for dinars — because that is how they are quoted to you.
     * Getting to dollars therefore means dividing, not multiplying.
     *
     * Division rather than multiplying by 1/rate on purpose: 1/1470 rounded to
     * the eight decimal places `convertTo()` allows loses about 0.3 IQD per
     * million, which is small but accumulates silently across a year of deals.
     */
    public function toBase(Money $amount): Money
    {
        $rate = $this->rateFor($amount->currency);

        if ($rate === '1') {
            return Money::of($amount->amount, 'USD');
        }

        return Money::of($amount->dividedBy($rate, Money::CALC_SCALE)->amount, 'USD');
    }

    /**
     * Any of the deal's currencies into what the customer is billed in.
     *
     * Through the dollar, because yuan and dinars have no rate between them
     * here — both are quoted against it, so it is the only road from one to the
     * other. Rates are units per dollar, so the journey is a division followed
     * by a multiplication.
     *
     * Both steps are held at calculation precision and rounded once at the end.
     * Rounding the dollar in the middle, as a Money-typed intermediate does,
     * costs four decimal places — which is nothing in dollars and 0.147 dinars
     * once the dinar rate multiplies it back up, and it showed: ¥12.50 plus 25%
     * came out at 3,190.08 dinars where the arithmetic says 3,190.10.
     */
    public function toSellCurrency(Money $amount): Money
    {
        $converted = $amount
            ->dividedBy($this->rateFor($amount->currency), Money::CALC_SCALE)
            ->times($this->rateFor($this->sell_currency), Money::CALC_SCALE);

        return Money::of($converted->amount, $this->sell_currency);
    }

    /**
     * Sum that tolerates an empty list.
     *
     * Money::sum() throws on no arguments, which is right for it — summing
     * nothing has no currency to report. Here the currency is always USD, and a
     * deal with no lines yet is perfectly ordinary.
     *
     * @param  iterable<Money>  $amounts
     */
    private static function totalBase(iterable $amounts): Money
    {
        $total = Money::zero('USD');

        foreach ($amounts as $amount) {
            $total = $total->plus($amount);
        }

        return $total;
    }

    /** What the customer is charged for goods, before the deal commission. */
    public function goodsRevenueBase(): Money
    {
        return $this->toBase($this->goodsRevenue());
    }

    /** The same figure in the currency the customer is actually billed in. */
    public function goodsRevenue(): Money
    {
        return PaperLines::items($this);
    }

    /** What the items cost you before any supplier knocked anything off. */
    public function grossGoodsCostBase(): Money
    {
        return self::totalBase(
            $this->lines->map(fn (DealLine $line) => $line->costTotalBase())
        );
    }

    public function commissionBase(): Money
    {
        return $this->toBase(PaperLines::commission($this));
    }

    /**
     * Every supplier concession on this deal, in USD.
     *
     * The deal-wide one plus each supplier's own. Read from the frozen figures
     * rather than recomputed, so a rate typed today cannot resize a discount
     * agreed in March — the same rule the line totals follow.
     */
    public function supplierDiscountBase(): Money
    {
        return Money::of($this->supplier_discount_base, 'USD')
            ->plus(Money::of($this->purchases->sum('discount_base'), 'USD'));
    }

    /** What comes off the customer's total, in the currency they are billed in. */
    public function customerDiscount(): Money
    {
        return Money::of($this->customer_discount, $this->sell_currency ?: 'USD');
    }

    public function customerDiscountBase(): Money
    {
        return Money::of($this->customer_discount_base, 'USD');
    }

    public function hasDiscount(): bool
    {
        return ! $this->supplierDiscountBase()->isZero()
            || ! $this->customerDiscountBase()->isZero();
    }

    /**
     * Rework the discounts from the deal as it stands now.
     *
     * The live answer, as against the frozen one above: Profit counts with it,
     * and DealWriter stamps it on save.
     *
     * @param  ?Money  $items  what the items come to, when that is known already
     */
    public function computeDiscounts(?Money $items = null): DealDiscounts
    {
        $perSupplier = Money::zero('USD');

        foreach ($this->purchases as $purchase) {
            $perSupplier = $perSupplier->plus($this->toBase($purchase->discountTotal()));
        }

        return DealDiscounts::of(
            $this,
            $this->grossGoodsCostBase(),
            $items ?? $this->goodsRevenue(),
            $perSupplier,
        );
    }

    // What the order earns is worked out in one place, Profit. These only read it.

    public function revenueBase(): Money
    {
        return Profit::of($this)->income;
    }

    public function costBase(): Money
    {
        return Profit::of($this)->cost;
    }

    public function profitBase(): Money
    {
        return Profit::of($this)->profit;
    }

    public function marginPercent(): float
    {
        return Profit::of($this)->percent ?? 0.0;
    }

    /**
     * Whether per-line profit on this deal is exact or an estimate.
     *
     * A deal commission belongs to the whole request, not to any product in it.
     * Any way of spreading it across lines is a guess, so reports say so rather
     * than presenting a number that looks precise and is not.
     */
    public function perLineProfitIsApproximate(): bool
    {
        return (float) $this->deal_commission > 0 || $this->hasDiscount();
    }

    /**
     * The rate you last used, to pre-fill the box rather than start it blank.
     *
     * You asked to type the rate on every deal rather than keep a standing one,
     * so this is a starting point and nothing more — it is never applied on its
     * own, and the value that ends up on the deal is whatever you leave in the
     * field. Falls back to null so an empty system shows an empty box instead
     * of an invented number.
     */
    public static function lastRate(string $column): ?string
    {
        $rate = static::query()
            ->whereNotNull($column)
            ->orderByDesc('id')
            ->value($column);

        return $rate === null ? null : (string) $rate;
    }

    /**
     * The frozen rate for a currency, or 1 for USD.
     *
     * Rates are stamped on the deal when it is created and never revisited.
     * Without that, changing a rate would rewrite the profit on every deal
     * already closed.
     */
    public function rateFor(string $currency): string
    {
        /*
         * Cast before the fallback, not after.
         *
         * The rates are decimal-cast, so an unset one reads back as the string
         * "0.000000" — which PHP counts as true, since only "0" and "" are
         * false. Written as `$this->rmb_usd_rate ?: 1` the zero was therefore
         * kept and handed to toBase() to divide by.
         */
        return match (strtoupper($currency)) {
            'USD' => '1',
            'CNY', 'RMB' => (string) (((float) $this->rmb_usd_rate) ?: 1),
            'IQD' => (string) (((float) $this->iqd_usd_rate) ?: 1),
            default => '1',
        };
    }

    // --------------------------------------------------------------- status

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /** Purchases made before the customer committed — money at your own risk. */
    public function atRiskPurchases(): Collection
    {
        return $this->purchases->where('bought_at_risk', true);
    }

    public function amountInvoicedBase(): float
    {
        return (float) $this->invoices()->whereNot('status', 'cancelled')->sum('total_base');
    }

    /** Goods on the deal that cannot travel as ordinary air cargo. */
    public function hasBatteryGoods(): bool
    {
        return $this->lines->contains(fn (DealLine $line) => (bool) $line->contains_battery);
    }

    /**
     * Rough weight and volume, from whatever the catalogue knows.
     *
     * Only used to *suggest* a share of a shared freight bill, never to compute
     * one. Custom one-off items have no weight recorded and contribute nothing,
     * which is why the suggestion is a starting number the operator adjusts
     * rather than an answer the system asserts.
     */
    public function estimatedWeightKg(): float
    {
        return $this->lines->sum(
            fn (DealLine $line) => (float) $line->quantity * (float) ($line->product?->weight_kg ?? 0)
        );
    }

    public function estimatedCbm(): float
    {
        return $this->lines->sum(
            fn (DealLine $line) => (float) $line->quantity * (float) ($line->product?->volume_cbm ?? 0)
        );
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', ['closed', 'cancelled']);
    }

    public function scopeForCustomer(Builder $query, int $customerId): Builder
    {
        return $query->where('customer_id', $customerId);
    }
}
