<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    /** What an order can cost besides its goods and its delivery, in the words of the new ERP. */
    public const AT_AN_ORDER = ['CUSTOMS' => 'Customs', 'TRANSPORT' => 'Delivery in Kurdistan', 'TRANSFER' => 'Sending money', 'OTHER' => 'Something else'];

    protected $fillable = [
        'name', 'code', 'parent_id', 'type', 'is_shipment_allocatable', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_shipment_allocatable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /** Those the owner can name and take away. */
    public function scopeOfTheBusiness(Builder $kinds): void
    {
        $kinds->whereNotIn('code', array_keys(self::AT_AN_ORDER));
    }

    public function called(): string
    {
        return self::AT_AN_ORDER[$this->code] ?? $this->name;
    }
}
