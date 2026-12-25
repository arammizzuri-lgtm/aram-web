<?php

namespace App\Filament\Widgets;

use App\Models\PageView;
use App\Support\DashboardRange;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;
use Illuminate\Support\Carbon;

/** Visitors over the period: a line by day, by month over more than 92 days; the same numbers as a table. */
class VisitsChart extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.visits-chart';

    protected ?string $placeholderHeight = '20.25rem';

    protected function getViewData(): array
    {
        [$start, $end] = DashboardRange::resolve($this->pageFilters);
        // neither the days still to come nor those before visits were counted are days without visitors
        $end = $end->min(now()->endOfDay());
        $start = $start->max(Carbon::parse(PageView::query()->min('created_at') ?? $start)->startOfDay());
        $monthly = $start->diffInDays($end) > 92;

        $points = collect($start->lte($end) ? PageView::seriesBetween($start, $end) : [])
            ->map(fn (int $visitors, string $day) => [
                'day' => Carbon::parse($monthly ? "{$day}-01" : $day)->format($monthly ? 'M Y' : 'j M'),
                'visitors' => $visitors,
            ])->values();
        $step = self::step($points->max('visitors') ?? 0);
        $top = $step * max(1, (int) ceil(($points->max('visitors') ?? 0) / $step));

        return [
            'points' => $points,
            'top' => $top,
            'ticks' => range(0, $top, $step),
            'by' => $monthly ? 'Month' : 'Day',
            // the names under the line: the first, the last, and a few between
            'named' => $points->keys()->filter(fn (int $i) => $i % max(1, (int) ceil($points->count() / 6)) === 0),
        ];
    }

    /** A round step (1, 2 or 5 and noughts) that gives the scale four lines at most. */
    public static function step(int $max): int
    {
        for ($unit = 1; ; $unit *= 10) {
            foreach ([1, 2, 5] as $n) {
                if ($n * $unit * 4 >= $max) {
                    return $n * $unit;
                }
            }
        }
    }
}
