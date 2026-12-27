<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Report;
use App\Models\Deal;
use App\Models\Expense;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** What the orders of a time earned, and the same by month, client, supplier, item and so on, one table at a time. */
class Reports extends Page
{
    public const PERIODS = ['month' => 'This month', 'last-month' => 'Last month', 'year' => 'This year', 'last-year' => 'Last year', 'all' => 'All the time', 'days' => 'Other dates'];

    public const SORTS = ['profit' => 'Most profit first', 'percent' => 'Lowest % first'];

    /** How many rows of a long table show at first. */
    private const ROWS = 50;

    protected static ?string $title = 'Reports';

    protected string $view = 'erp.pages.reports';

    #[Url(except: 'year')]
    public string $period = 'year';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: 'months')]
    public string $table = 'months';

    #[Url(except: 'profit')]
    public string $sort = 'profit';

    public bool $whole = false;

    /** Other dates start from the ones on the screen. */
    public function updatingPeriod(string $period): void
    {
        if ($period === 'days') {
            [$this->from, $this->to] = array_map(fn (Carbon $day) => $day->toDateString(), $this->days());
        }
    }

    public function updatedTable(): void
    {
        $this->whole = false;
    }

    public function showAll(): void
    {
        $this->whole = true;
    }

    public function save(): StreamedResponse
    {
        [$from, $to] = $this->days();

        return response()->streamDownload(fn () => Report::of($from, $to)->save('php://output'), "reports-{$from->toDateString()}-to-{$to->toDateString()}.xlsx");
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('save')->label('Save for Excel')->color('gray')->action('save')];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        [$from, $to] = $this->days();
        $report = Report::of($from, $to);
        $sum = $report->sum();
        $on = isset(Report::TABLES[$this->table]) ? $this->table : 'months';
        ['columns' => $columns, 'rows' => $rows, 'total' => $total] = $report->table($on, $this->sort);
        $main = ['months' => 'left', 'sending' => 'costs', 'expenses' => 'both'][$on] ?? 'profit';
        $length = fn (array $row) => abs($row['cells'][$main]?->toFloat() ?? 0);
        $longest = max([0.01, ...array_map($length, $rows)]);

        return [
            'days' => $from->format($from->year === $to->year ? 'j M' : 'j M Y').' to '.$to->format('j M Y'),
            'sum' => self::written(Arr::except($sum, 'parts')) + ['loss' => $sum['profit']->isNegative(), 'behind' => $sum['left']->isNegative()],
            'share' => 100 - min(100, max(0, $sum['percent'] ?? 0)),
            'parts' => array_map(fn (array $parts) => self::written(array_filter($parts, fn (Money $money) => ! Pricing::isCrumb($money))), $sum['parts']),
            'on' => $on,
            'columns' => $columns,
            'main' => $main,
            'rows' => array_map(fn (array $row) => [
                ...$row,
                'facts' => array_map(fn (mixed $fact) => $fact instanceof CarbonInterface ? Kurdistan::day($fact) : $fact, $row['facts']),
                'cells' => $cells = self::written(array_intersect_key($row['cells'], $columns)),
                'phone' => self::phone($cells, $columns, $main),
                'loss' => $row['cells'][$main]?->isNegative(),
                'bar' => round($length($row) / $longest * 100, 1),
            ], $this->whole ? $rows : array_slice($rows, 0, self::ROWS)),
            'total' => ['cells' => $cells = self::written(array_intersect_key($total['cells'], $columns)), 'phone' => self::phone($cells, $columns, $main)],
            'more' => ! $this->whole && count($rows) > self::ROWS ? count($rows) : null,
        ];
    }

    /** @return array{Carbon, Carbon} the first and the last day, by the calendar in Kurdistan */
    private function days(): array
    {
        $today = Carbon::instance(Kurdistan::today());
        $typed = fn (string $day) => Carbon::hasFormat($day, 'Y-m-d') ? Carbon::parse($day) : null;

        [$from, $to] = match ($this->period) {
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'last-month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'last-year' => [$today->copy()->subYear()->startOfYear(), $today->copy()->subYear()->endOfYear()],
            'all' => [
                Carbon::parse(min(array_filter([Deal::min('deal_date'), Expense::min('expense_date'), $today]))),
                Carbon::parse(max(Deal::max('deal_date'), Expense::max('expense_date'), $today)),
            ],
            'days' => [$typed($this->from) ?? $today->copy()->startOfYear(), $typed($this->to) ?? $today->copy()->endOfYear()],
            default => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
        };

        return $from->gt($to) ? [$to->startOfDay(), $from->endOfDay()] : [$from->startOfDay(), $to->endOfDay()];
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array<string, string>
     */
    private static function written(array $cells): array
    {
        return Arr::map($cells, fn (mixed $cell, string $column) => match (true) {
            $cell === null => '',
            $cell instanceof Money => Pricing::cash($cell)->short(),
            $column === 'percent' => round($cell).'%',
            $column === 'share' => "{$cell}%",
            default => (string) $cell,
        });
    }

    /**
     * What a phone has no column for: under the name "It costs me $966", and under the amount its %.
     *
     * @return array{name: list<string>, amount: string}
     */
    private static function phone(array $cells, array $columns, string $main): array
    {
        $percent = $cells['percent'] ?? $cells['share'] ?? '';
        $lines = Arr::map(array_filter(Arr::except($cells, [$main, 'percent', 'share']), filled(...)), fn (string $cell, string $column) => "{$columns[$column]} {$cell}".($column === 'profit' && $percent !== '' ? ", {$percent}" : ''));

        return ['name' => array_values($lines), 'amount' => isset($lines['profit']) ? '' : $percent];
    }
}
