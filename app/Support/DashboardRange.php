<?php

namespace App\Support;

use App\Models\PageView;
use Illuminate\Support\Carbon;

/** Resolves the dashboard's time-range filter into a concrete start/end window. */
final class DashboardRange
{
    public const CUSTOM = 'custom';

    public static function defaultValue(): string
    {
        return '30';
    }

    /** The choices: the last days, each year with visits, or dates of one's own. */
    public static function options(): array
    {
        $years = PageView::availableYears();

        return ['7' => '7 days', '30' => '30 days', '90' => '90 days']
            + array_combine(array_map(fn (int $year) => "year_{$year}", $years), $years)
            + [self::CUSTOM => 'Dates'];
    }

    /**
     * The same number of days just before, to compare with; null for a
     * calendar year, which may still be running.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public static function before(?array $filters): ?array
    {
        if (str_starts_with((string) ($filters['range'] ?? self::defaultValue()), 'year_')) {
            return null;
        }
        [$start, $end] = self::resolve($filters);

        return [$start->copy()->subDays(self::days($start, $end)), $start->copy()->subSecond()];
    }

    /** How many days a window has, both ends counted. */
    public static function days(Carbon $start, Carbon $end): int
    {
        return (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public static function resolve(?array $filters): array
    {
        $value = $filters['range'] ?? self::defaultValue();

        if ($value === self::CUSTOM) {
            $start = $filters['startDate'] ?? null;
            $end = $filters['endDate'] ?? null;

            if ($start && $end) {
                [$start, $end] = [min($start, $end), max($start, $end)];   // either way round

                return [Carbon::parse($start)->startOfDay(), Carbon::parse($end)->endOfDay()];
            }

            $value = self::defaultValue();
        }

        if (str_starts_with($value, 'year_')) {
            $year = (int) substr($value, 5);

            return [Carbon::create($year, 1, 1)->startOfDay(), Carbon::create($year, 12, 31)->endOfDay()];
        }

        $days = (int) $value;

        return [now()->subDays($days - 1)->startOfDay(), now()->endOfDay()];
    }
}
