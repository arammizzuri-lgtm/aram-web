<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Money given back because something was wrong: by the owner to the client, or by a supplier to the owner. */
class DealAdjustment extends Model
{
    use RemembersValues, SoftDeletes;

    protected $fillable = [
        'deal_id', 'deal_line_id', 'deal_purchase_id', 'side', 'amount', 'currency', 'reason', 'happened_on',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'happened_on' => 'date'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(DealLine::class, 'deal_line_id')->withTrashed();
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(DealPurchase::class, 'deal_purchase_id');
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->currency);
    }
}
