<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Services\Deals\DealWriter;
use App\Support\Money;
use App\Support\PaperWords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** What the client pays beside the items: a delivery, handling, anything else. In the order's currency. */
class DealCharge extends Model
{
    use RemembersValues, SoftDeletes;

    /** How the amount was reached. All but "typed" follow the cost when it changes. */
    public const METHODS = [
        'typed' => 'An amount I type',
        'cost_plus_percent' => 'Cost + %',
        'cost_plus_amount' => 'Cost + an amount',
        'per_kg' => 'Price per kg',
        'per_cbm' => 'Price per CBM',
        'exact' => 'Exactly the cost',
    ];

    /** The price of a delivery goes to the trash with it, and comes back with it. */
    protected static function booted(): void
    {
        static::addGlobalScope('deliveryStillThere', fn (Builder $query) => $query->where(
            fn (Builder $query) => $query->whereNull('consignment_id')->orWhereHas('consignment'),
        ));
    }

    protected $fillable = [
        'deal_id', 'consignment_id', 'kind', 'label', 'label_ku', 'method', 'method_value', 'method_quantity', 'amount', 'amount_base', 'expense_id',
    ];

    protected function casts(): array
    {
        return ['method_value' => 'decimal:4', 'method_quantity' => 'decimal:4', 'amount' => 'decimal:4', 'amount_base' => 'decimal:4'];
    }

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function consignment(): BelongsTo
    {
        return $this->belongsTo(Consignment::class);
    }

    /** What a service costs the owner. */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    public function invoiceLines(): HasMany
    {
        return $this->hasMany(CustomerInvoiceLine::class);
    }

    public function money(?string $currency): Money
    {
        return Money::of($this->amount ?? 0, $currency ?: 'USD');
    }

    /** Typed, or worked out: "Delivery by sea: Fabric". */
    public function name(?string $language = 'en'): string
    {
        $typed = $language === 'ckb' ? ($this->label_ku ?: $this->label) : $this->label;

        if (filled($typed) || $this->kind !== 'delivery') {
            return $typed ?: PaperWords::get('handling', $language);
        }

        $this->loadMissing('consignment.lines');
        $what = $this->consignment?->lines
            ->where('deal_id', $this->deal_id)
            ->map(fn (DealLine $line) => ($language === 'ckb' ? $line->description_ku : null) ?: $line->description)
            ->unique();
        $way = PaperWords::get(match (true) {
            $this->consignment === null => 'delivery',
            $this->consignment->isAir() => 'delivery_air',
            default => 'delivery_sea',
        }, $language);

        return match (true) {
            blank($what) || $what->isEmpty() => $way,
            $what->count() > 3 => "{$way}: {$what->count()} ".PaperWords::get('items', $language),
            default => "{$way}: ".$what->implode($language === 'ckb' ? '، ' : ', '),
        };
    }

    /** Stop following the cost: this is what the client was told. */
    public function keepAs(string $amount): void
    {
        $this->update(['method' => 'typed', 'method_value' => null, 'method_quantity' => null, 'amount' => $amount]);
        app(DealWriter::class)->sync($this->deal()->firstOrFail());
    }
}
