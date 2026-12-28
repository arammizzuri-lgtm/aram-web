<?php

namespace App\Services\Shipping;

use App\Models\Consignment;
use App\Models\ConsignmentDeal;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Services\Deals\DealProgress;
use App\Services\Deals\DealWriter;
use App\Services\Documents\DocumentNumberGenerator;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Typed;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Attaching deals to a tracking number, and dividing the freight bill.
 *
 * The forwarder sends one bill per consignment. When that consignment carries
 * one customer's goods there is nothing to divide and no interface appears at
 * all. When it carries several, the split has to happen — otherwise neither
 * deal's profit is true, and the error is invisible because both still look
 * plausible.
 */
class ConsignmentWriter
{
    public function __construct(
        private readonly DealProgress $progress,
        private readonly DocumentNumberGenerator $numbers,
        private readonly DealWriter $deals,
    ) {}

    // ------------------------------------------------- a delivery, item by item

    /** @param array{mode?: string, arranged_by?: string, cargo_name?: ?string, tracking_number?: ?string, expected_days?: ?int, due_at?: ?string} $data */
    public function open(array $data = []): Consignment
    {
        $mode = $data['mode'] ?? 'sea';
        $mine = ($data['arranged_by'] ?? 'me') === 'me';
        $delivery = new Consignment([
            'mode' => $mode,
            'status' => 'awaiting',
            'arranged_by' => $mine ? 'me' : 'client',
            'cargo_name' => trim((string) ($data['cargo_name'] ?? '')) ?: null,
            'freight_currency' => 'USD',
            'expected_days' => array_key_exists('expected_days', $data) ? $data['expected_days'] : ($mine ? self::suggestedDays($mode) : null),
        ]);
        $delivery->fill(['tracking_number' => $this->number((string) ($data['tracking_number'] ?? ''), $delivery), 'due_at' => $data['due_at'] ?? null])->save();

        return $delivery->fresh();
    }

    /**
     * Corrects the facts of a delivery; what is not named stays.
     *
     * @param  array{mode?: string, tracking_number?: ?string, expected_days?: ?int, due_at?: ?string, shipped_at?: ?string, arrived_at?: ?string, cargo_name?: ?string, notes?: ?string}  $facts
     */
    public function save(Consignment $delivery, array $facts): Consignment
    {
        $delivery->fill(Arr::except($facts, 'tracking_number'));
        if (array_key_exists('tracking_number', $facts)) {
            $delivery->tracking_number = $this->number((string) $facts['tracking_number'], $delivery);
        }
        [$left, $arrived] = [$delivery->shipped_at, $delivery->arrived_at];
        if ($left !== null && ($arrived?->lessThan($left) || $delivery->isDirty('due_at') && $delivery->due_at?->lessThan($left))) {
            throw new InvalidArgumentException("It can't arrive before it leaves");
        }
        if (($arrived ?? $left)?->greaterThan(Kurdistan::today())) {
            throw new InvalidArgumentException('That day is still to come');
        }
        $delivery->save();

        return $delivery;
    }

    /** What was typed, when no other delivery has it; else its own name, or the next free one of its kind. */
    private function number(string $typed, Consignment $for): string
    {
        $number = Typed::digits(trim($typed));
        $taken = fn (string $number): bool => Consignment::query()->when($for->exists, fn ($query) => $query->whereKeyNot($for->id))->where('tracking_number', $number)->exists();
        if ($number !== '' && $taken($number)) {
            throw new InvalidArgumentException('There is a delivery with this number already');
        }

        $kind = match (true) {
            $for->arranged_by === 'client' => 'Cargo',
            $for->isAir() => 'Air',
            default => 'Sea',
        };
        if ($number === '' && $for->typedNumber() === null && stripos((string) $for->tracking_number, "{$kind}-") === 0) {
            return $for->tracking_number;
        }
        while ($number === '' || $taken($number)) {
            $number = $this->numbers->next('delivery_'.strtolower($kind), prefix: $kind);
        }

        return $number;
    }

    /**
     * Its batch number is known now. Another delivery that has it already is the same batch, so this one goes into it.
     *
     * @return Consignment where the goods are now
     */
    public function named(Consignment $delivery, ?string $number): Consignment
    {
        $batch = Consignment::ofNumber($number);

        return $batch === null || $batch->is($delivery) ? $this->save($delivery, ['tracking_number' => $number]) : $this->join($delivery, $batch);
    }

    /** Everything of the one goes into the other: goods, each order's part and size, prices and bill. */
    private function join(Consignment $from, Consignment $into): Consignment
    {
        foreach ([$into, $from] as $one) {
            $one->status === 'delivered' && throw new InvalidArgumentException("{$one->name()} is handed over already");
        }
        $bothBills = $from->freight_amount !== null && $into->freight_amount !== null;
        if ($bothBills && ($from->freight_currency ?: 'USD') !== ($into->freight_currency ?: 'USD')) {
            throw new InvalidArgumentException('Their bills are in different currencies. Change one of them first');
        }
        $priced = fn (Consignment $of) => DealCharge::query()->where('consignment_id', $of->id)->pluck('deal_id');
        if ($twice = $priced($from)->intersect($priced($into))->first()) {
            throw new InvalidArgumentException(Deal::findOrFail($twice)->number.' has a delivery price on both. Empty one of them first');
        }

        return DB::transaction(function () use ($from, $into, $bothBills) {
            $parts = ConsignmentDeal::query()->where('consignment_id', $into->id)->get()->keyBy('deal_id');

            if ($from->freight_amount === null && $into->freight_amount !== null && $parts->count() === 1) {
                // the whole bill was one order's, now somebody has to divide it
                $parts->where('share_is_manual', false)->each->update(['freight_share' => 0, 'freight_share_base' => 0]);
            }
            foreach (ConsignmentDeal::query()->where('consignment_id', $from->id)->get() as $part) {
                if (! $there = $parts->get($part->deal_id)) {
                    $part->update(['consignment_id' => $into->id]);

                    continue;
                }
                $sum = fn (string $what) => $there->$what === null && $part->$what === null ? null : bcadd((string) $there->$what, (string) $part->$what, 4);
                $there->update(['share_is_manual' => $there->share_is_manual || $part->share_is_manual]
                    + collect(['freight_share', 'freight_share_base', 'cartons', 'kg', 'cbm'])->mapWithKeys(fn (string $what) => [$what => $sum($what)])->all());
                $part->delete();
            }

            $into->update([
                'freight_currency' => $into->freight_amount === null ? $from->freight_currency : $into->freight_currency,
                'freight_amount' => $bothBills ? bcadd($into->freight_amount, $from->freight_amount, 4) : $into->freight_amount ?? $from->freight_amount,
                // one bill for a part of the goods is not the real bill of all of them
                'is_real_cost' => match (true) {
                    $bothBills => $into->is_real_cost && $from->is_real_cost,
                    $into->freight_amount !== null => $into->is_real_cost,
                    default => $from->is_real_cost && $parts->isEmpty(),
                },
                'due_at' => $into->due_at ?? $from->due_at,
                'notes' => implode('. ', array_filter([$into->notes, $from->notes])) ?: null,
            ]);

            $steps = array_flip(array_keys(Consignment::STEPS));
            if ($steps[$from->step()] > $steps[$into->step()]) {
                $this->move($into, $from->step(), $from->shipped_at);
                $into->update(['customs_at' => $from->customs_at, 'arrived_at' => $from->arrived_at]);
            }

            DealCharge::query()->withoutGlobalScopes()->where('consignment_id', $from->id)->update(['consignment_id' => $into->id]);
            $lines = $from->allLines()->withTrashed()->get();
            DealLine::query()->withTrashed()->whereKey($lines->modelKeys())->update(['consignment_id' => $into->id]);
            $this->put($into, $lines->reject->trashed());
            $from->delete();
            $into->refresh()->deals->each(fn (Deal $deal) => $this->deals->sync($deal));

            return $into->refresh();
        });
    }

    /** As long as the last one of this way took. */
    public static function suggestedDays(string $mode): ?int
    {
        $last = Consignment::query()
            ->where('arranged_by', 'me')
            ->where('mode', 'like', $mode === 'sea' ? 'sea' : 'air%')
            ->whereColumn('arrived_at', '>', 'shipped_at')
            ->orderByDesc('arrived_at')
            ->first();

        return $last === null ? null : (int) $last->shipped_at->diffInDays($last->arrived_at);
    }

    /**
     * Put items on a delivery. One that already left takes them along.
     *
     * @param  Collection<int, DealLine>  $lines
     */
    public function put(Consignment $delivery, Collection $lines, bool $inChina = false, ?CarbonInterface $on = null): Consignment
    {
        $on ??= Kurdistan::today();

        return DB::transaction(function () use ($delivery, $lines, $inChina, $on) {
            $lines = DealLine::query()->findMany($lines->pluck('id'));
            $before = $lines->where('consignment_id', '!=', $delivery->id);

            foreach ($lines as $line) {
                $line->update(['consignment_id' => $delivery->id] + ($inChina || $delivery->status !== 'awaiting' ? [
                    'bought_at' => $line->bought_at ?? $on,
                    'in_china_at' => $line->in_china_at ?? $on,
                ] : []));
            }

            $this->settleOrders($before->map->getPrevious()->pluck('consignment_id')->push($delivery->id), $lines->pluck('deal_id'));

            return $delivery->refresh();
        });
    }

    /** @param Collection<int, DealLine> $lines */
    public function takeOff(Collection $lines): void
    {
        DB::transaction(function () use ($lines) {
            $lines = DealLine::query()->findMany($lines->pluck('id'))->whereNotNull('consignment_id');
            DealLine::query()->whereKey($lines->modelKeys())->update(['consignment_id' => null]);
            $this->settleOrders($lines->pluck('consignment_id'), $lines->pluck('deal_id'));
        });
    }

    /**
     * An order is on a delivery while one of its items is, or money was typed for it.
     *
     * @param  Collection<int, ?int>  $deliveryIds
     * @param  Collection<int, int>  $dealIds
     */
    public function settleOrders(Collection $deliveryIds, Collection $dealIds): void
    {
        $toCount = $dealIds;

        // a deleted one too: what leaves it now must not count there again when it comes back
        foreach (Consignment::query()->withTrashed()->with('deals')->findMany($deliveryIds->filter()->unique()) as $delivery) {
            $alone = $delivery->deals->count() === 1;
            $with = DealLine::query()->where('consignment_id', $delivery->id)->whereIn('deal_id', $dealIds)->distinct()->pluck('deal_id');
            $joined = $with->diff($delivery->deals->modelKeys());
            $empty = $delivery->deals->whereIn('id', $dealIds)->whereNotIn('id', $with)->filter(fn (Deal $deal) => ! $deal->pivot->share_is_manual
                && DealCharge::query()->withoutGlobalScope('deliveryStillThere')->where(['deal_id' => $deal->id, 'consignment_id' => $delivery->id])->doesntExist());

            $delivery->deals()->attach($joined);
            $delivery->deals()->detach($empty);

            if ($alone && $joined->isNotEmpty()) {
                // the whole bill was one order's, now somebody has to divide it
                $delivery->deals()->wherePivot('share_is_manual', false)->each(
                    fn (Deal $deal) => $delivery->deals()->updateExistingPivot($deal->id, ['freight_share' => 0, 'freight_share_base' => 0]),
                );
            }

            $this->applyWholeBillToSoleDeal($delivery->refresh());
            // the part of the others may be another one now, and their price follows it
            $toCount = $toCount->concat($delivery->deals->modelKeys());
        }

        Deal::query()->findMany($toCount->unique())->each(fn (Deal $deal) => $this->deals->sync($deal));
    }

    public function restore(Consignment $delivery): void
    {
        // refuses when another one has the number by now
        filled($delivery->tracking_number) && $this->number($delivery->tracking_number, $delivery);
        $delivery->restore();
    }

    /** An order was deleted: one that is alone on a delivery now has the whole bill. */
    public function orderGone(Deal $deal): void
    {
        DB::transaction(fn () => $this->settleOrders($deal->consignments()->pluck('consignments.id'), collect()));
    }

    /** It is back, and so is its part of the bill: the one that had the whole bill meanwhile keeps the rest. */
    public function orderBack(Deal $deal): void
    {
        DB::transaction(function () use ($deal) {
            $deliveries = $deal->consignments()->with('deals')->get();

            foreach ($deliveries->whereNotNull('freight_amount') as $delivery) {
                $others = $delivery->deals->except($deal->id);
                if ($others->count() !== 1 || $others->first()->pivot->share_is_manual) {
                    continue;
                }

                $typed = (bool) $delivery->deals->find($deal->id)->pivot->share_is_manual;
                $rest = Money::of($others->first()->pivot->freight_share, $delivery->freight_currency ?: 'USD')->plus($this->leftToDivide($delivery));
                $this->applySplit($delivery, [$others->first()->id => $typed && $rest->isPositive() ? $rest->amount : 0], $typed);
            }

            $this->settleOrders($deliveries->pluck('id'), collect([$deal->id]));
        });
    }

    /** What the cargo company asks for all of it. Empty means not known yet. */
    public function bill(Consignment $delivery, ?string $amount, string $currency = 'USD', bool $real = false): Consignment
    {
        $amount = $amount === '' ? null : $amount;

        return DB::transaction(function () use ($delivery, $amount, $currency, $real) {
            $was = $delivery->freight_currency;
            $delivery->update(['freight_amount' => $amount, 'freight_currency' => $currency, 'is_real_cost' => $real && $amount !== null]);
            $delivery->load('deals');

            if ($delivery->deals->count() === 1) {
                // a bill of 0 is a typed cost too, unlike an empty one
                $this->applySplit($delivery, [$delivery->deals->first()->id => $amount ?? 0], manual: $amount !== null && (float) $amount === 0.0);
            } elseif ($was !== $currency) {
                // the parts are in the currency of the bill, so their worth changes with it
                $delivery->deals->each(fn (Deal $deal) => $this->applySplit($delivery, [$deal->id => $deal->pivot->freight_share], (bool) $deal->pivot->share_is_manual));
            }

            $delivery->deals->each(fn (Deal $deal) => $this->deals->sync($deal));

            return $delivery->refresh();
        });
    }

    /** One order's part of the bill. For an order alone on a delivery that is the bill, until others join. */
    public function part(Consignment $delivery, Deal $deal, ?string $amount): void
    {
        DB::transaction(function () use ($delivery, $deal, $amount) {
            $typed = $amount !== null && $amount !== '';

            if ($delivery->deals()->count() === 1) {
                $this->bill($delivery, $amount, $delivery->freight_currency ?: 'USD', (bool) $delivery->is_real_cost);
            }

            $this->applySplit($delivery, [$deal->id => $typed ? $amount : 0], $typed);

            // a guess of the whole bill is never less than its parts
            if (! $delivery->is_real_cost && $delivery->freight_amount !== null && $this->leftToDivide($delivery)->isNegative()) {
                $delivery->update(['freight_amount' => (string) $delivery->deals()->sum('consignment_deal.freight_share')]);
            }

            $this->deals->sync($deal);
        });
    }

    /** How big one order's part is. A price for a kg or a CBM follows it, unless another size was agreed for that. */
    public function size(Consignment $delivery, Deal $deal, string $what, ?string $size): void
    {
        $size = $size === '' ? null : $size;
        if ($what === 'cartons' && $size !== null && (float) $size !== floor((float) $size)) {
            throw new InvalidArgumentException('Type whole cartons, like 17');
        }
        if (strlen(explode('.', (string) $size)[0]) > 9) {
            throw new InvalidArgumentException('That is too much, look at it again');
        }

        DB::transaction(function () use ($delivery, $deal, $what, $size) {
            $was = $delivery->deals()->findOrFail($deal->id)->pivot->$what;
            $delivery->deals()->updateExistingPivot($deal->id, [$what => $size]);

            $charge = $what === 'cartons' || $size === null ? null
                : DealCharge::query()->where(['deal_id' => $deal->id, 'consignment_id' => $delivery->id, 'method' => "per_{$what}"])->first();
            if ($charge !== null && ($charge->method_quantity === null || (float) $charge->method_quantity === (float) $was)) {
                $charge->update(['method_quantity' => $size]);
                $this->deals->sync($deal);
            }
        });
    }

    /** The bill, divided by the size of each part. @param 'kg'|'cbm' $by */
    public function divide(Consignment $delivery, string $by): void
    {
        if ($delivery->freight_amount === null) {
            throw new InvalidArgumentException('Type the bill first');
        }
        $deals = $delivery->deals()->with('customer')->orderBy('deals.id')->get();
        if ($without = $deals->first(fn (Deal $deal) => ! (float) $deal->pivot->$by)) {
            throw new InvalidArgumentException('Type the '.($by === 'kg' ? 'kg' : 'CBM').' of '.($without->customer->name ?? $without->number).' first');
        }

        DB::transaction(function () use ($delivery, $deals, $by) {
            $parts = Money::of($delivery->freight_amount, $delivery->freight_currency ?: 'USD')
                ->allocate($deals->mapWithKeys(fn (Deal $deal) => [$deal->id => $deal->pivot->$by])->all());
            // in whole cents, and the biggest part takes what rounding leaves
            $shares = array_map(fn (Money $part) => number_format($part->toFloat(), 2, '.', ''), $parts);
            $biggest = array_search(max($shares), $shares, true);
            $shares[$biggest] = bcadd($shares[$biggest], bcsub((string) $delivery->freight_amount, (string) array_reduce($shares, fn (string $sum, string $share) => bcadd($sum, $share, 4), '0'), 4), 4);
            $this->applySplit($delivery, $shares);
            $deals->each(fn (Deal $deal) => $this->deals->sync($deal));
        });
    }

    public function leftToDivide(Consignment $delivery): Money
    {
        $currency = $delivery->freight_currency ?: 'USD';

        return $delivery->freight_amount === null
            ? Money::zero($currency)
            : Money::of($delivery->freight_amount, $currency)->minus(Money::of($delivery->deals()->sum('consignment_deal.freight_share'), $currency));
    }

    /**
     * What the client pays for a delivery, for handling or for something else.
     *
     * One price of a kind for each delivery: typing again changes it, emptying
     * it takes it away.
     */
    public function charge(Deal $deal, ?Consignment $delivery, string $kind, string $method, ?string $value = null, ?string $quantity = null, ?string $label = null): ?DealCharge
    {
        return DB::transaction(function () use ($deal, $delivery, $kind, $method, $value, $quantity, $label) {
            $charge = $delivery === null ? null : DealCharge::query()
                ->where(['deal_id' => $deal->id, 'consignment_id' => $delivery->id, 'kind' => $kind])
                ->first();

            if ($method !== 'exact' && ($value === null || $value === '')) {
                $charge?->delete();
                $this->deals->sync($deal);

                return null;
            }

            $charge ??= new DealCharge(['deal_id' => $deal->id, 'consignment_id' => $delivery?->id, 'kind' => $kind]);
            $charge->fill([
                'method' => $method,
                'method_value' => $method === 'typed' ? null : $value,
                'method_quantity' => $quantity ?: null,
                'amount' => $method === 'typed' ? $value : 0,
            ] + ($label === null ? [] : ['label' => $label ?: null]))->save();
            $this->deals->sync($deal);

            return $charge->fresh();
        });
    }

    /** On the way, at customs, arrived, handed over, or back. All its items go with it. */
    public function move(Consignment $delivery, string $status, ?CarbonInterface $on = null): Consignment
    {
        $on ??= Kurdistan::today();
        $customs = $status === 'customs';
        $status = $customs ? 'in_transfer' : $status;
        $steps = array_flip(array_keys(Consignment::STATUSES));
        [$from, $to] = [$steps[$delivery->status], $steps[$status]];

        return DB::transaction(function () use ($delivery, $status, $on, $from, $to, $customs) {
            $delivery->update([
                'status' => $status,
                'shipped_at' => $to >= 1 ? $delivery->shipped_at ?? $on : null,
                'customs_at' => match (true) {
                    $customs => $delivery->customs_at ?? $on,
                    $to >= 2 => $delivery->customs_at,
                    default => null,
                },
                'arrived_at' => $to >= 2 ? $delivery->arrived_at ?? $on : null,
                'delivered_at' => $to >= 3 ? $delivery->delivered_at ?? $on : null,
            ]);

            foreach ($delivery->allLines()->get() as $line) {
                $line->update([
                    'bought_at' => $line->bought_at ?? ($to >= 1 ? $on : null),
                    'in_china_at' => $line->in_china_at ?? ($to >= 1 ? $on : null),
                    'handed_over_at' => match (true) {
                        $to === 3 => $line->handed_over_at ?? $on,
                        $to < $from => null,
                        default => $line->handed_over_at,
                    },
                ]);
            }

            $this->syncDealStatuses($delivery->refresh());

            return $delivery;
        });
    }

    /** Clients collect on different days: the delivery is done when the last item is handed over. */
    public function settleHandedOver(Consignment $delivery, ?CarbonInterface $on = null): void
    {
        $waiting = $delivery->lines()->whereNull('handed_over_at')->exists();

        if (! $waiting && $delivery->status !== 'delivered') {
            $this->move($delivery, 'delivered', $on);
        } elseif ($waiting && $delivery->status === 'delivered') {
            $delivery->update(['delivered_at' => null, 'status' => $delivery->arranged_by === 'client' ? 'awaiting' : 'arrived']);
        }
    }

    // --------------------------------------------------- a delivery, order by order

    /**
     * Carry the consignment's own status through to the deals riding on it.
     *
     * The forwarder's status is the only news anyone gets about where goods
     * are, so it is what the deal's stage should follow. Doing it by hand would
     * mean updating the tracking number and then remembering to update every
     * deal attached to it — and the deals you forgot would be the ones that
     * looked settled while the customer was still waiting.
     *
     * Forward-only, through DealProgress: a consignment logged late cannot pull
     * a delivered deal back into transit.
     */
    public function syncDealStatuses(Consignment $consignment): void
    {
        $status = $this->progress->statusForConsignment((string) $consignment->status);

        if ($status === null) {
            return;
        }

        $consignment->loadMissing('deals');

        foreach ($consignment->deals as $deal) {
            $this->progress->advanceTo($deal, $status);
        }
    }

    /**
     * Suggest how the freight should divide, before the operator adjusts it.
     *
     * Split by what the mode is actually charged for: sea freight buys space,
     * so CBM; air freight buys weight, so kilograms. Splitting by goods value
     * instead — the obvious lazy choice — would systematically over-charge
     * small expensive crystals and under-charge bulky cheap fabric, which for
     * this product mix is precisely backwards.
     *
     * @return array<int, Money> deal id => suggested share
     */
    public function suggest(Consignment $consignment): array
    {
        $consignment->loadMissing('deals.lines.product');

        $basis = $consignment->splitBasis();

        $weights = $consignment->deals
            ->mapWithKeys(fn (Deal $deal) => [
                $deal->id => $basis === 'weight' ? $deal->estimatedWeightKg() : $deal->estimatedCbm(),
            ])
            ->all();

        return $consignment->suggestedSplit($weights);
    }

    /**
     * Write the shares onto the deals.
     *
     * `share_is_manual` records whether the suggestion was accepted or the
     * numbers were judged, so a later question about why a deal carries the
     * freight it does has an answer.
     *
     * @param  array<int, float|string>  $shares  deal id => amount
     */
    public function applySplit(Consignment $consignment, array $shares, bool $manual = true): Consignment
    {
        return DB::transaction(function () use ($consignment, $shares, $manual) {
            foreach ($shares as $dealId => $amount) {
                $share = Money::of($amount, $consignment->freight_currency ?: 'USD');

                $consignment->deals()->updateExistingPivot($dealId, [
                    'freight_share' => $share->amount,
                    'freight_share_base' => $this->toBase($consignment, $dealId, $share)->amount,
                    'share_is_manual' => $manual,
                ]);
            }

            return $consignment->refresh();
        });
    }

    /**
     * Give a single-deal consignment the whole bill, with no interface at all.
     *
     * The common case should cost nothing to get right: one customer, one
     * tracking number, one freight amount that is entirely theirs.
     */
    public function applyWholeBillToSoleDeal(Consignment $consignment): Consignment
    {
        $consignment->loadMissing('deals');

        $sole = $consignment->deals->count() === 1 ? $consignment->deals->first() : null;

        // a part that is the bill already stays marked as typed
        if ($sole === null || $consignment->freight_amount === null || (float) $sole->pivot->freight_share === (float) $consignment->freight_amount) {
            return $consignment;
        }

        return $this->applySplit(
            $consignment,
            [$sole->id => $consignment->freight_amount],
            manual: false,
        );
    }

    /**
     * Convert a share into USD using the deal's own frozen rate.
     *
     * The deal's rate, not today's: a freight bill belongs to the deal it was
     * incurred for, and valuing it at a rate the deal never used would make its
     * profit disagree with every other figure on it.
     */
    private function toBase(Consignment $consignment, int $dealId, Money $share): Money
    {
        if ($share->currency === 'USD') {
            return $share;
        }

        $deal = $consignment->deals->firstWhere('id', $dealId) ?? Deal::find($dealId);

        return $deal?->toBase($share) ?? Money::of($share->amount, 'USD');
    }

    /**
     * Reasons this consignment's mode may not carry what is attached to it.
     *
     * Raised before booking rather than after the forwarder rejects it, because
     * by then a delivery date has usually been promised.
     *
     * @return array<int, string>
     */
    public function warnings(Consignment $consignment): array
    {
        $consignment->loadMissing('deals.lines');

        $warnings = [];
        $onIt = fn (Deal $deal) => $deal->lines->where('consignment_id', $consignment->id)->whenEmpty(fn () => $deal->lines);

        if ($consignment->mode === 'air_no_battery') {
            $withBatteries = $consignment->deals
                ->filter(fn (Deal $deal) => $onIt($deal)->contains('contains_battery', true))
                ->map(fn (Deal $deal) => $deal->number)
                ->values();

            if ($withBatteries->isNotEmpty()) {
                $warnings[] = sprintf(
                    '%s %s battery goods, which cannot travel as ordinary air cargo. Use "Air (with battery)" or sea.',
                    $withBatteries->implode(', '),
                    $withBatteries->count() === 1 ? 'contains' : 'contain',
                );
            }
        }

        if ($consignment->isShared() && $consignment->freight_amount !== null) {
            $allocated = Money::of(
                $consignment->deals->sum(fn ($d) => (float) $d->pivot->freight_share),
                $consignment->freight_currency ?: 'USD',
            );

            $bill = Money::of($consignment->freight_amount, $consignment->freight_currency ?: 'USD');

            if (! $allocated->equals($bill)) {
                $warnings[] = sprintf(
                    'The split comes to %s but the bill is %s — %s is unaccounted for.',
                    $allocated->display(),
                    $bill->display(),
                    $bill->minus($allocated)->absolute()->display(),
                );
            }
        }

        return $warnings;
    }
}
