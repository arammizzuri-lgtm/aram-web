<?php

namespace App\Services\Deals;

use App\Models\Consignment;
use App\Models\DealLine;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\Kurdistan;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Where an item is. Worked out from facts with dates, never typed. */
final class ItemSteps
{
    public const NAMES = [
        'to_buy' => 'To buy',
        'bought' => 'Bought',
        'in_china' => 'Collecting in China',
        'on_the_way' => 'On the way',
        'arrived' => 'Arrived',
        'handed_over' => 'Handed over',
    ];

    public static function of(DealLine $line): string
    {
        $delivery = self::isClientsCargo($line) ? null : $line->consignment?->status;

        return match (true) {
            $line->handed_over_at !== null => 'handed_over',
            in_array($delivery, ['arrived', 'delivered'], true) => 'arrived',
            $delivery === 'in_transfer' => 'on_the_way',
            $line->in_china_at !== null => 'in_china',
            $line->bought_at !== null => 'bought',
            default => 'to_buy',
        };
    }

    private static function isClientsCargo(DealLine $line): bool
    {
        return $line->consignment?->arranged_by === 'client';
    }

    /** @return array<string, string> the steps it can take: with their own cargo the work ends at its warehouse in China */
    public static function for(DealLine $line): array
    {
        return self::isClientsCargo($line)
            ? [...array_diff_key(self::NAMES, ['on_the_way' => 1, 'arrived' => 1]), 'handed_over' => 'Given to their cargo']
            : self::NAMES;
    }

    public static function name(DealLine $line): string
    {
        $step = self::of($line);

        return $step === 'on_the_way' && $line->consignment?->step() === 'customs' ? Consignment::STEPS['customs'] : self::for($line)[$step];
    }

    public static function next(DealLine $line): ?string
    {
        $steps = array_keys(self::for($line));

        return $steps[array_search(self::of($line), $steps, true) + 1] ?? null;
    }

    /**
     * Move items on, over several steps at once, or back.
     *
     * A date that is known is kept, one that was jumped over becomes today, and
     * going back clears the later ones.
     *
     * @param  Collection<int, DealLine>  $lines
     * @param  ?string  $mode  by sea or by air, for items that have no delivery yet
     */
    public static function move(Collection $lines, string $to, ?string $mode = null, ?CarbonInterface $on = null): void
    {
        $on ??= Kurdistan::today();

        DB::transaction(fn () => in_array($to, ['on_the_way', 'arrived'], true)
            ? self::moveWithTheirDeliveries($lines, $to === 'arrived' ? 'arrived' : 'in_transfer', $mode, $on)
            : self::moveAlone($lines, $to, $on));
    }

    /**
     * Where items and deliveries stand, with their dates: what Undo needs to put them back.
     *
     * @param  Collection<int, DealLine>  $lines
     * @param  Collection<int, Consignment>  $deliveries
     * @return array{lines: array<int, array<string, ?string>>, deliveries: array<int, array<string, ?string>>}
     */
    public static function remember(Collection $lines, Collection $deliveries): array
    {
        $dates = fn (Collection $of, array $columns): array => $of->mapWithKeys(fn (Model $one) => [$one->getKey() => Arr::only($one->getAttributes(), $columns)])->all();

        return ['lines' => $dates($lines, ['bought_at', 'in_china_at', 'handed_over_at']), 'deliveries' => $dates($deliveries, ['status', 'shipped_at', 'customs_at', 'arrived_at', 'delivered_at'])];
    }

    /** Going back a step would lose the dates, and move what stood somewhere else before. */
    public static function putBack(array $was): void
    {
        DB::transaction(function () use ($was): void {
            foreach ([[DealLine::class, $was['lines']], [Consignment::class, $was['deliveries']]] as [$model, $before]) {
                $model::query()->findMany(array_keys($before))->each(fn (Model $one) => $one->update($before[$one->getKey()]));
            }
        });
    }

    private static function moveWithTheirDeliveries(Collection $lines, string $status, ?string $mode, CarbonInterface $on): void
    {
        $writer = app(ConsignmentWriter::class);
        $lines = DealLine::query()->with('consignment')->findMany($lines->pluck('id'));
        $loose = $lines->whereNull('consignment');

        if ($loose->isNotEmpty()) {
            $writer->put($writer->open(['mode' => $mode ?? 'sea']), $loose);
        }

        DealLine::query()->whereKey($lines->modelKeys())->update(['handed_over_at' => null]);

        foreach ($lines->fresh('consignment')->pluck('consignment')->unique('id') as $delivery) {
            $status === 'arrived' && $delivery->status === 'delivered'
                ? $writer->settleHandedOver($delivery)
                : $writer->move($delivery, $status, $on);
        }
    }

    private static function moveAlone(Collection $lines, string $to, CarbonInterface $on): void
    {
        $writer = app(ConsignmentWriter::class);
        $lines = DealLine::query()->with('consignment')->findMany($lines->pluck('id'));
        $step = array_search($to, array_keys(self::NAMES), true);

        foreach ($lines as $line) {
            $line->update([
                'bought_at' => $step >= 1 ? $line->bought_at ?? $on : null,
                'in_china_at' => $step >= 2 ? $line->in_china_at ?? $on : null,
                'handed_over_at' => $to === 'handed_over' ? $line->handed_over_at ?? $on : null,
            ]);
        }

        [$clients, $mine] = $lines->whereNotNull('consignment')->partition(fn (DealLine $line) => self::isClientsCargo($line));

        if ($to !== 'handed_over') {
            // it is not on the ship, so it is not on that delivery
            $writer->takeOff($mine->filter(fn (DealLine $line) => $line->consignment->status !== 'awaiting'));
            $mine = $mine->take(0);
        }

        foreach ($clients->concat($mine)->pluck('consignment')->unique('id') as $delivery) {
            $writer->settleHandedOver($delivery, $on);
        }
    }
}
