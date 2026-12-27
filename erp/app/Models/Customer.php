<?php

namespace App\Models;

use App\Models\Concerns\FoundByName;
use App\Services\Customers\CustomerAccount;
use App\Support\Typed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use FoundByName, SoftDeletes;

    private const CODE = 'C-';

    private const NAMES = ['name', 'name_ku'];

    protected $fillable = [
        'code', 'name', 'name_ar', 'name_ku', 'contact_person', 'email', 'phone',
        'whatsapp', 'billing_address', 'shipping_address', 'city', 'area',
        'tax_number', 'customer_type_id', 'document_language',
        'credit_limit', 'credit_limit_currency',
        'default_currency', 'payment_terms_days', 'opening_balance',
        'is_blocked', 'blocked_reason', 'sales_rep_id', 'rating', 'is_active', 'notes',
    ];

    /** The way in to their private page (ClientDoor) goes nowhere by accident. */
    protected $hidden = ['page_token', 'page_pin'];

    protected function casts(): array
    {
        return [
            'page_pin' => 'encrypted',
            'page_opened_at' => 'datetime',
            'page_seen_at' => 'datetime',
            'credit_limit' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'opening_balance' => 'decimal:2',
            'is_blocked' => 'boolean',
            'rating' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    /** Wholesale, regular — decides which selling price a product uses. */
    public function customerType(): BelongsTo
    {
        return $this->belongsTo(CustomerType::class);
    }

    /** How much of the credit limit is used, for the usage bar on the profile. */
    public function creditUsedPercent(): float
    {
        $limit = (float) $this->credit_limit;

        return $limit > 0 ? round($this->outstandingBalance() / $limit * 100, 1) : 0.0;
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CustomerInvoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /** WhatsApp with their chat open and the words ready. Without a number it asks who it is for. */
    public function chat(string $words): string
    {
        // the marks that keep a number from left to right are for a page, not for a message
        return 'https://wa.me/'.Typed::international($this->whatsapp ?: $this->phone).'?text='.rawurlencode(preg_replace('/[\x{2066}-\x{2069}]/u', '', $words));
    }

    /** What this customer owes, in USD. An advance reduces it, matched to an invoice or not. */
    public function outstandingBalance(): float
    {
        return round(app(CustomerAccount::class)->inDollars($this)->toFloat(), 2);
    }

    /**
     * Money held that is not yet matched to any invoice.
     *
     * This is how an advance payment and a refund owed back to the customer
     * are the same thing seen from two sides, rather than two features.
     */
    public function unallocatedCredit(): float
    {
        return round(app(CustomerAccount::class)->credit($this)->toFloat(), 2);
    }

    /** How much more this customer may owe before hitting their credit limit. */
    public function availableCredit(): float
    {
        return round((float) $this->credit_limit - $this->outstandingBalance(), 2);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
