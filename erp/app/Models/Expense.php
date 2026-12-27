<?php

namespace App\Models;

use App\Models\Concerns\HasDocumentNumber;
use App\Models\Concerns\RemembersValues;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expense extends Model
{
    use HasDocumentNumber;
    use RemembersValues;
    use SoftDeletes;

    protected $fillable = [
        'number', 'expense_category_id', 'deal_id', 'expense_date', 'description', 'supplier_id',
        'vendor_name', 'amount', 'currency', 'exchange_rate', 'base_amount',
        'payment_method', 'bank_account_id', 'shipment_id', 'is_allocated_to_shipment',
        'status', 'reference', 'notes', 'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'decimal:4',
            'exchange_rate' => 'decimal:8',
            'base_amount' => 'decimal:4',
            'is_allocated_to_shipment' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $expense) {
            if ($expense->currency === 'USD') {
                $expense->exchange_rate = 1;
            }

            // Rates are typed the way they are quoted, per dollar, so reaching
            // dollars means dividing. See Deal::toBase().
            $expense->base_amount = round((float) $expense->amount / (float) $expense->exchange_rate, 4);
        });
    }

    public static function documentPrefix(): string
    {
        return 'EXP';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /** A draft of the business never counted. One of an order always did. */
    public function counts(): bool
    {
        return $this->status !== 'draft' || $this->deal_id !== null;
    }

    /**
     * An expense can be charged to a deal rather than being general overhead.
     *
     * Replaces the old link to a shipment: costs now attach to the customer
     * request they were incurred for, since there is no container of mixed
     * stock to attach them to instead.
     */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    /** Logistics spend that belongs inside a container's cost, not general overhead. */
    public function scopeAllocatableToShipment(Builder $query): Builder
    {
        return $query->whereHas('category', fn (Builder $q) => $q->where('is_shipment_allocatable', true));
    }
}
