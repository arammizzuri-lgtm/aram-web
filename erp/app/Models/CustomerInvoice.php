<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * What the customer receives. Never carries a cost, in print or in the row.
 *
 * A snapshot, not a live view of the deal: lines are copied at issue. Editing
 * the deal afterwards cannot change an invoice already sent, because a customer
 * holding a printed copy and you looking at a screen must never see different
 * numbers. Corrections are made by cancelling and re-issuing, which leaves a
 * visible trail instead of a silent edit.
 *
 * One deal produces more than one of these: the goods now, the shipping once
 * the freight bill arrives.
 */
class CustomerInvoice extends Model
{
    use RemembersValues, SoftDeletes;

    public const TYPES = [
        'goods' => 'Goods',
        'shipping' => 'Shipping',
        'other' => 'Other',
        'service' => 'Service',
    ];

    protected $fillable = [
        'deal_id', 'customer_id', 'number', 'type', 'status',
        'currency', 'exchange_rate', 'subtotal', 'discount', 'total', 'total_base',
        'amount_paid', 'invoice_date', 'due_date', 'language', 'notes',
        'issued_at', 'cancelled_at', 'cancellation_reason', 'created_by',
        'version', 'sent_at', 'updated_on', 'show_photos',
    ];

    protected function casts(): array
    {
        return [
            'exchange_rate' => 'decimal:6',
            'subtotal' => 'decimal:4',
            'discount' => 'decimal:4',
            'total' => 'decimal:4',
            'total_base' => 'decimal:4',
            'amount_paid' => 'decimal:4',
            'invoice_date' => 'date',
            'due_date' => 'date',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
            'sent_at' => 'datetime',
            'updated_on' => 'date',
            'show_photos' => 'boolean',
        ];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(CustomerInvoiceLine::class)->orderBy('display_order');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerPaymentAllocation::class);
    }

    /** What the client was holding before it was updated, newest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(CustomerInvoiceVersion::class)->orderByDesc('version');
    }

    /** Sorani reads right to left, so the document is mirrored, not translated. */
    public function isRightToLeft(): bool
    {
        return $this->language === 'ckb';
    }

    public function isIssued(): bool
    {
        return $this->issued_at !== null && $this->status !== 'cancelled';
    }

    public function paidBase(): Money
    {
        return Money::of($this->allocations->sum('base_amount'), 'USD');
    }

    /** What the client still has to pay, in the invoice's own currency: dinars pay dinars, whatever the dollar did. */
    public function left(): Money
    {
        $left = Money::of($this->total, $this->currency)->minus(Money::of($this->allocations->sum('amount'), $this->currency));

        return $this->status === 'cancelled' || Pricing::isCrumb($left) ? Money::zero($this->currency) : $left;
    }

    public function outstandingBase(): Money
    {
        return $this->left()->through('USD', [$this->currency => (float) $this->exchange_rate ? $this->exchange_rate : 1]);
    }

    /** How long it waits: "60 days", "1 day", "made today". */
    public function age(): string
    {
        $days = (int) $this->invoice_date->diffInDays(Kurdistan::today());

        return match (true) {
            $days < 1 => 'made today',
            $days === 1 => '1 day',
            default => "{$days} days",
        };
    }

    public function isPaid(): bool
    {
        return ! $this->left()->isPositive();
    }

    /** The same question as isPaid(), asked of the database. */
    public function scopeNotPaid(Builder $query): Builder
    {
        return $query->whereNot('status', 'cancelled')->whereRaw(
            'total - (select coalesce(sum(matched.amount), 0) from customer_payment_allocations as matched'
            .' join customer_payments as paid on paid.id = matched.customer_payment_id and paid.deleted_at is null'
            .' where matched.customer_invoice_id = customer_invoices.id)'
            ." > case currency when 'IQD' then 0.99 else 0.0099 end",
        );
    }

    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->whereNot('status', 'cancelled')->whereNot('status', 'draft');
    }
}
