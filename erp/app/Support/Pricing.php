<?php

namespace App\Support;

/** How prices are rounded. Nobody pays a tenth of a cent or half a dinar. */
final class Pricing
{
    /** To what can be paid: whole cents, whole dinars. */
    public static function cash(Money $amount): Money
    {
        return self::round($amount, $amount->currency === 'IQD' ? 0 : 2);
    }

    /** Left over from rounding, not owed by anybody. */
    public static function isCrumb(Money $amount): bool
    {
        return $amount->absolute()->isLessThan(Money::of($amount->currency === 'IQD' ? 1 : '0.01', $amount->currency));
    }

    /**
     * Added up for each currency, without what is only rounding.
     *
     * @param  iterable<Money>  $amounts
     * @return array<string, Money> dollars first
     */
    public static function byCurrency(iterable $amounts): array
    {
        return array_filter(self::sums($amounts), fn (Money $sum) => ! self::isCrumb($sum));
    }

    /**
     * The same to the last digit, for what is added up again.
     *
     * @param  iterable<Money>  $amounts
     * @return array<string, Money>
     */
    public static function sums(iterable $amounts): array
    {
        $sums = ['USD' => Money::zero('USD')];

        foreach ($amounts as $amount) {
            $sums[$amount->currency] = ($sums[$amount->currency] ?? Money::zero($amount->currency))->plus($amount);
        }

        return array_filter($sums, fn (Money $sum) => ! $sum->isZero());
    }

    /** A price the ERP worked out. Dinars go up to the next 250, small ones to the next whole dinar. */
    public static function calculated(Money $price): Money
    {
        if ($price->currency === 'IQD') {
            $step = $price->toFloat() > 5000 ? 250 : 1;

            return Money::of(ceil($price->toFloat() / $step) * $step, 'IQD');
        }

        return self::fewestDecimals($price, $price->toFloat() * 0.005);
    }

    /** A sum the ERP worked out, like a delivery at cost + 25%. */
    public static function sum(Money $amount): Money
    {
        return $amount->currency === 'IQD' ? self::calculated($amount) : self::cash($amount);
    }

    /** A price with the hidden commission in it, as it is printed: the line stays within five cents. */
    public static function printed(Money $price, string $quantity): Money
    {
        return $price->currency === 'IQD'
            ? self::round($price, 0)
            : self::fewestDecimals($price, 0.05 / max((float) $quantity, 0.0001));
    }

    private static function fewestDecimals(Money $price, float $mayBeOff): Money
    {
        foreach ([2, 3] as $decimals) {
            $rounded = self::round($price, $decimals);

            if ($rounded->minus($price)->absolute()->toFloat() <= $mayBeOff) {
                return $rounded;
            }
        }

        return $price;
    }

    private static function round(Money $amount, int $decimals): Money
    {
        return Money::of($amount->roundTo($decimals)->amount, $amount->currency);
    }
}
