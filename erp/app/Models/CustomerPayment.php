<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money in from a customer.
 *
 * Belongs to the customer, not to an invoice. That is the whole design: an
 * advance paid before the deal exists has somewhere to sit, and money is safe
 * the moment it is recorded rather than waiting on bookkeeping.
 *
 * Whatever is not matched to an invoice is the customer's credit balance.
 */
class CustomerPayment extends Model
{
    use RemembersValues, SoftDeletes;

    protected $fillable = [
        'customer_id', 'number', 'amount', 'currency', 'exchange_rate',
        'base_amount', 'direction', 'method', 'reference', 'paid_at',
        'notes', 'recorded_by', 'deal_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'base_amount' => 'decimal:4',
            'paid_at' => 'date',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** The order the client paid for, when they said so. */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerPaymentAllocation::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isRefund(): bool
    {
        return $this->direction === 'refund';
    }

    /** Still sitting as credit, matched to nothing. In the currency it came in. */
    public function left(): Money
    {
        if ($this->allocations->isEmpty()) {
            return Money::of($this->amount, $this->currency);
        }

        $left = Money::of($this->base_amount, 'USD')
            ->minus(Money::of($this->allocations->sum('base_amount'), 'USD'))
            ->through($this->currency, [$this->currency => (float) $this->exchange_rate ? $this->exchange_rate : 1]);

        return Pricing::isCrumb($left) ? Money::zero($this->currency) : Pricing::cash($left);
    }

    /** The same in dollars, at the rate of the day it came in. */
    public function unallocatedBase(): Money
    {
        return $this->left()->isZero() ? Money::zero('USD') : Money::of($this->base_amount, 'USD')
            ->minus(Money::of($this->allocations->sum('base_amount'), 'USD'));
    }

    public function isFullyAllocated(): bool
    {
        return ! $this->unallocatedBase()->isPositive();
    }
}
