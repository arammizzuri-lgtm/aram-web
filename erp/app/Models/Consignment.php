<?php

namespace App\Models;

use App\Models\Concerns\RemembersValues;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * A tracking number from your forwarder.
 *
 * A deal can arrive under several of these — one per supplier, or shipped in
 * batches as suppliers finish. One of these can carry goods for several deals,
 * consolidated to save cost. Both happen, so the link runs both ways.
 *
 * Weight and CBM are recorded even though the freight amount is typed from the
 * bill rather than calculated. They earn their place by making the split honest
 * when one bill covers more than one customer.
 */
class Consignment extends Model
{
    use RemembersValues, SoftDeletes;

    public const MODES = [
        'sea' => 'Sea',
        'air_no_battery' => 'Air (no battery)',
        'air_battery' => 'Air (with battery)',
    ];

    /** The same in the words of the new ERP. */
    public const WAYS = ['sea' => 'By sea', 'air_no_battery' => 'By air', 'air_battery' => 'By air with battery'];

    /** Where it can be, in the words of the new ERP. */
    public const STEPS = ['awaiting' => 'Collecting in China', 'in_transfer' => 'On the way', 'customs' => 'Customs checking', 'arrived' => 'Arrived', 'delivered' => 'Handed over'];

    public const STATUSES = [
        'awaiting' => 'Awaiting',
        'in_transfer' => 'In transfer',
        'arrived' => 'Arrived',
        'delivered' => 'Delivered',
    ];

    protected $fillable = [
        'tracking_number', 'mode', 'collection_point_id',
        'boxes', 'gross_weight_kg', 'cbm', 'status',
        'freight_amount', 'freight_currency', 'freight_base', 'exchange_rate',
        'shipped_at', 'arrived_at', 'delivered_at', 'notes',
        'arranged_by', 'cargo_name', 'is_real_cost', 'expected_days', 'due_at', 'customs_at',
    ];

    protected function casts(): array
    {
        return [
            'boxes' => 'integer',
            'gross_weight_kg' => 'decimal:3',
            'cbm' => 'decimal:4',
            'freight_amount' => 'decimal:4',
            'freight_base' => 'decimal:4',
            'exchange_rate' => 'decimal:6',
            'shipped_at' => 'date',
            'arrived_at' => 'date',
            'delivered_at' => 'date',
            'is_real_cost' => 'boolean',
            'expected_days' => 'integer',
            'due_at' => 'date',
            'customs_at' => 'date',
        ];
    }

    public function collectionPoint(): BelongsTo
    {
        return $this->belongsTo(CollectionPoint::class);
    }

    public function deals(): BelongsToMany
    {
        return $this->belongsToMany(Deal::class)
            ->using(ConsignmentDeal::class)
            ->withPivot(['freight_share', 'freight_share_base', 'share_is_manual', 'cartons', 'kg', 'cbm'])
            ->withTimestamps();
    }

    public function lines(): HasMany
    {
        return $this->allLines()->whereHas('deal')->orderBy('deal_id')->orderBy('display_order');
    }

    /** Also the goods of deleted orders: they travel along, so their steps are right when the order comes back. */
    public function allLines(): HasMany
    {
        return $this->hasMany(DealLine::class);
    }

    public function charges(): HasMany
    {
        return $this->hasMany(DealCharge::class)->whereHas('deal');
    }

    /** What the orders on it carry of its bill, in dollars. */
    public function costBase(): Money
    {
        return Money::of($this->deals->sum('pivot.freight_share_base'), 'USD');
    }

    /** "Sea 7", from Sea-2026-0007. A batch number typed by hand stays as it was typed: "Sea 1894", and "177-Air", which says its way itself. */
    public function name(): string
    {
        if ($this->arranged_by === 'client') {
            return $this->cargo_name ?: "The client's own cargo";
        }

        $way = $this->isAir() ? 'Air' : 'Sea';
        $number = trim((string) $this->tracking_number);

        return match (true) {
            (bool) preg_match('/^(?:sea|air)-\d{4}-0*(\d+)$/i', $number, $part) => "{$way} {$part[1]}",
            stripos($number, $way) !== false => $number,
            default => trim("{$way} {$number}"),
        };
    }

    /** The batch with this number, whichever way it goes. */
    public static function ofNumber(?string $typed): ?self
    {
        $number = mb_strtolower(Typed::digits(trim((string) $typed)));

        return $number === '' ? null : self::query()->where('arranged_by', '!=', 'client')->whereRaw('lower(tracking_number) = ?', [$number])->first();
    }

    /** Its status, and "customs" while it is checked there: for the rest of the ERP it is still on the way then. */
    public function step(): string
    {
        return $this->status === 'in_transfer' && $this->customs_at !== null ? 'customs' : (string) $this->status;
    }

    /** Where it is, in words: "On the way, day 31 of 45". The days are only for the owner. */
    public function stateWords(): string
    {
        $where = $this->status === 'delivered' && $this->arranged_by === 'client' ? 'Given to their cargo' : self::STEPS[$this->step()] ?? self::STEPS['awaiting'];

        return $where.($this->days() === null ? '' : ", {$this->days()}");
    }

    /** "arrives 28 Dec" when the date is known, else "day 31 of 45". Only while it is on the way. */
    public function days(): ?string
    {
        $gone = $this->daysGone();

        return match (true) {
            $gone === null => null,
            $this->due_at !== null => ($this->isLate() ? 'was due ' : 'arrives ').$this->due_at->format('j M'),
            default => "day {$gone}".($this->expected_days ? " of {$this->expected_days}" : ''),
        };
    }

    /** The day it should arrive: the date in the app of the cargo company, else the days it usually takes. */
    public function dueOn(): ?CarbonInterface
    {
        return $this->due_at ?? ($this->shipped_at && $this->expected_days ? $this->shipped_at->copy()->addDays($this->expected_days) : null);
    }

    /** In what order they arrive: what is due first stands first, what nobody knows last. */
    public function dueOrder(): int
    {
        return $this->dueOn()?->getTimestamp() ?? PHP_INT_MAX;
    }

    /** How much of its way is behind it, in percent. */
    public function wayGone(): ?float
    {
        $due = $this->dueOn();
        if ($due === null || $this->daysGone() === null) {
            return null;
        }
        $all = $this->shipped_at->diffInDays($due);

        return $all <= 0 ? 100 : min(100, round($this->daysGone() / $all * 100));
    }

    public function daysGone(): ?int
    {
        return $this->status === 'in_transfer' && $this->shipped_at !== null ? (int) $this->shipped_at->diffInDays(Kurdistan::today()) : null;
    }

    /** The day it should arrive has passed and it has not. */
    public function isLate(): bool
    {
        return $this->daysLate() > 0;
    }

    public function daysLate(): int
    {
        $due = $this->status === 'in_transfer' ? $this->dueOn() : null;

        return $due === null ? 0 : max(0, (int) $due->diffInDays(Kurdistan::today()));
    }

    /** The number somebody typed; null when it is only the name the ERP gave it. */
    public function typedNumber(): ?string
    {
        return preg_match('/^(?:sea|air|cargo)-\d{4}-\d+$/i', (string) $this->tracking_number) ? null : $this->tracking_number;
    }

    /**
     * Ordinary air cargo may refuse goods with a battery: a warning, never a wall.
     *
     * @param  Collection<int, DealLine>  $lines
     */
    public static function batteries(string $mode, Collection $lines): ?string
    {
        $with = $mode === 'air_no_battery' ? $lines->where('contains_battery', true) : collect();

        return $with->isEmpty() ? null
            : $with->map->label()->join(', ', ' and ').($with->count() > 1 ? ' have' : ' has').' a battery. Ordinary air cargo may refuse it.';
    }

    public function isAir(): bool
    {
        return str_starts_with($this->mode, 'air');
    }

    /** Only battery-capable air can carry lithium goods. */
    public function acceptsBatteries(): bool
    {
        return $this->mode !== 'air_no_battery';
    }

    /** The split interface only appears once more than one deal is attached. */
    public function isShared(): bool
    {
        return $this->deals()->count() > 1;
    }

    /**
     * How the freight bill should be divided, before you adjust it.
     *
     * Split by what the mode is actually charged for: sea freight buys space,
     * so CBM; air freight buys weight, so kilograms. Splitting by goods value
     * instead — the obvious lazy choice — would systematically over-charge
     * small expensive crystals and under-charge bulky cheap fabric, which for
     * this product mix is precisely the wrong answer.
     *
     * Returns deal id => share, summing exactly to the freight total: allocate()
     * hands the rounding residual to the largest share so nothing is lost.
     *
     * Falls back to an even split when the deals carry no weight or volume
     * figures, because a share of nothing cannot be apportioned.
     *
     * @param  array<int, float>  $weights  deal id => kg or cbm for that deal
     * @return array<int, Money>
     */
    public function suggestedSplit(array $weights = []): array
    {
        $freight = Money::of($this->freight_amount ?? 0, $this->freight_currency ?: 'USD');
        $dealIds = $this->deals()->pluck('deals.id')->all();

        if ($dealIds === [] || $freight->isZero()) {
            return [];
        }

        $ratios = [];

        foreach ($dealIds as $id) {
            $ratios[$id] = (float) ($weights[$id] ?? 0);
        }

        // Nothing to go on — divide evenly rather than invent a basis.
        if (array_sum($ratios) <= 0) {
            $ratios = array_fill_keys($dealIds, 1);
        }

        return $freight->allocate($ratios);
    }

    /** What this consignment is charged on: CBM by sea, kilograms by air. */
    public function splitBasis(): string
    {
        return $this->isAir() ? 'weight' : 'cbm';
    }

    public function scopeInTransit(Builder $query): Builder
    {
        return $query->whereIn('status', ['awaiting', 'in_transfer']);
    }
}
