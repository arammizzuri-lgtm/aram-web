<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The clock on the owner's wall (UTC+3).
 *
 * The app itself stays on the time zone it was set up with: switching an app
 * that has data would shift every time already stored.
 */
final class Kurdistan
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Baghdad');
    }

    /** A day in a list: "5 Oct", with the year when it is another one. */
    public static function day(?CarbonInterface $day): ?string
    {
        return $day?->format($day->year === self::today()->year ? 'j M' : 'j M Y');
    }

    /** The day it is there, as the dates in the database are read: midnight, in the app's own zone. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(self::now()->toDateString());
    }
}
