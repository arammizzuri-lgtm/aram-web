<?php

namespace App\Services\Deals;

use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Pricing;

/**
 * The items of an order as they are printed, and all the rows of its papers.
 *
 * The invoice, the price offer and the profit read this, so what the client is asked for
 * and what the order counts as earned cannot drift apart by rounding.
 */
final class PaperLines
{
    /** @return list<PaperLine> */
    public static function of(Deal $deal): array
    {
        $lines = self::plain($deal);
        $items = self::sum($lines, $deal);
        $commission = self::typedCommission($deal, $items);

        if (! self::hides($deal, $items, $commission)) {
            return $lines;
        }

        return array_map(function (PaperLine $line) use ($items, $commission): PaperLine {
            $price = Pricing::printed(Money::of(
                bcdiv(bcmul($line->price->amount, $items->plus($commission)->amount, 10), $items->amount, 8),
                $line->price->currency,
            ), $line->quantity);

            return new PaperLine($line->lineId, $line->name, $line->nameKu, $line->specification, $line->photo,
                $line->quantity, $line->unit, $price, Pricing::cash($price->times($line->quantity)));
        }, $lines);
    }

    /** What the items come to, before commission and discount. */
    public static function items(Deal $deal): Money
    {
        return self::sum(self::plain($deal), $deal);
    }

    /** The commission that counts. A hidden one is what the printed prices really add up to. */
    public static function commission(Deal $deal, ?Money $items = null): Money
    {
        $items ??= self::items($deal);
        $commission = self::typedCommission($deal, $items);

        return self::hides($deal, $items, $commission)
            ? self::sum(self::of($deal), $deal)->minus($items)
            : $commission;
    }

    /** Is the commission inside the prices? With nothing to hide it in, it is a line of its own. */
    public static function hidesCommission(Deal $deal): bool
    {
        $items = self::items($deal);

        return self::hides($deal, $items, self::typedCommission($deal, $items));
    }

    private static function hides(Deal $deal, Money $items, Money $commission): bool
    {
        return $deal->commission_hidden && $items->isPositive() && $commission->isPositive();
    }

    private static function typedCommission(Deal $deal, Money $items): Money
    {
        if ($deal->commission_percent !== null) {
            return Pricing::cash($items->times(bcdiv($deal->commission_percent, '100', 6)));
        }

        return Pricing::cash($deal->toSellCurrency(
            Money::of($deal->deal_commission ?: 0, $deal->deal_commission_currency ?: self::currency($deal)),
        ));
    }

    /**
     * The parts of a split item are one line again. An item sent again is on no paper.
     *
     * @return list<PaperLine>
     */
    private static function plain(Deal $deal): array
    {
        return $deal->lines
            ->filter(fn (DealLine $line) => $line->resent_for_id === null)
            ->groupBy(fn (DealLine $line) => implode('|', [$line->root(), $line->description, $line->unit, (float) $line->unit_price]))
            ->map(function ($parts) use ($deal): PaperLine {
                $first = $parts->first();
                $quantity = $parts->reduce(fn (string $sum, DealLine $part) => bcadd($sum, (string) $part->quantity, 4), '0');
                $price = Money::of($first->unit_price, self::currency($deal));

                return new PaperLine($first->id, $first->description, $first->description_ku, $first->specification,
                    $first->photo_path, $quantity, $first->unit, $price, Pricing::cash($price->times($quantity)));
            })
            ->values()
            ->all();
    }

    /** @param list<PaperLine> $lines */
    private static function sum(array $lines, Deal $deal): Money
    {
        return array_reduce($lines, fn (Money $sum, PaperLine $line) => $sum->plus($line->total), Money::zero(self::currency($deal)));
    }

    private static function currency(Deal $deal): string
    {
        return $deal->sell_currency ?: 'USD';
    }

    /**
     * Everything that is printed, ready to be written as rows of a paper.
     *
     * @param  iterable<DealCharge>  $charges
     * @return list<array<string, mixed>>
     */
    public static function rows(Deal $deal, bool $goods, iterable $charges): array
    {
        $currency = $deal->sell_currency;
        $one = fn (string $name, ?string $nameKu, Money $amount) => [
            'description' => $name, 'description_ku' => $nameKu, 'quantity' => '1.0000', 'unit' => 'item',
            'unit_price' => $amount->amount, 'line_total' => $amount->amount,
        ];
        $rows = [];

        if ($goods) {
            $rows = array_map(fn (PaperLine $line) => [
                'deal_line_id' => $line->lineId, 'description' => $line->name, 'description_ku' => $line->nameKu,
                'specification' => $line->specification, 'photo_path' => $line->photo, 'quantity' => $line->quantity, 'unit' => $line->unit,
                'unit_price' => $line->price->amount, 'line_total' => $line->total->amount,
            ], self::of($deal));

            if (! self::hidesCommission($deal) && ($commission = self::commission($deal))->isPositive()) {
                $rows[] = $one(PaperWords::get('commission'), PaperWords::get('commission', 'ckb'), $commission);
            }
        }

        foreach ($charges as $charge) {
            $rows[] = $one($charge->name(), $charge->name('ckb'), $charge->money($currency)) + ['deal_charge_id' => $charge->id];
        }

        foreach ($goods ? $deal->adjustments->where('side', 'client') : [] as $back) {
            /** @var DealAdjustment $back */
            $why = fn (string $language) => PaperWords::get('money_back', $language).(filled($back->reason) ? ": {$back->reason}" : '');
            $rows[] = $one($why('en'), $why('ckb'), Pricing::cash($deal->toSellCurrency($back->money()))->negated()) + ['deal_line_id' => $back->deal_line_id];
        }

        return $rows;
    }
}
