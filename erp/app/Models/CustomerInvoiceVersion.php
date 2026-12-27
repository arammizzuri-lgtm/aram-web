<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An invoice as the client got it, kept when it is updated. */
class CustomerInvoiceVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['customer_invoice_id', 'version', 'snapshot', 'total'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'total' => 'decimal:4'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CustomerInvoice::class, 'customer_invoice_id');
    }
}
