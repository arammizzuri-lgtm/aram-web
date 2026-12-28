<?php

namespace App\Erp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Reports;
use App\Models\Company;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\DealLine;
use App\Models\SupplierPayment;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use App\Services\Deals\ItemSteps;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The charts at the end of Home. They come by themselves once they are scrolled to, so Home never waits for them.
 *
 * shortcut: works out every order of the time, about 3 ms for one; keep the profit of the finished ones when there are a thousand.
 */
#[Lazy]
class Charts extends Component
{
    public const TIMES = ['month' => 'This month', 'year' => 'This year', 'twelve' => '12 months', 'all' => 'All time'];

    private const ROWS = 6;

    public string $time = 'year';

    #[On('erp-changed')]
    public function changed(): void {}

    public function placeholder(): string
    {
        return '<div class="erp-charts erp-charts--soon" aria-hidden="true"></div>';
    }

    public function render(): View
    {
        $today = Carbon::instance(Kurdistan::today());
        [$from, $to] = $this->days($today);
        $year = [$today->copy()->startOfYear(), $today->copy()->endOfYear()->endOfDay()];
        $before = [$year[0]->copy()->subYear(), $year[0]->copy()->subYear()->endOfYear()];

        // read once, for the widest of them
        $all = Report::of($from->copy()->min($before[0]), $to->copy()->max($year[1]));
        $report = $all->within($from, $to);
        [$now, $then] = [$all->within(...$year), $all->within(...$before)];

        return view('erp.charts', [
            'when' => self::TIMES[$this->time] ?? self::TIMES['year'],
            'clients' => self::earned($report->table('clients')),
            'suppliers' => self::earned($report->table('suppliers')),
            'percents' => self::percents($report->table('clients')),
            'climbing' => self::climbing($report, $from, $to->copy()->min($today)),
            'reports' => Reports::getUrl(match ($this->time) {
                'month', 'all' => ['period' => $this->time],
                'twelve' => ['period' => 'days', 'from' => $from->toDateString(), 'to' => $to->toDateString()],
                default => [],
            }, panel: 'new'),
            'rates' => self::rates($from, $to),
            'years' => self::years($now, $then, $today->year),
            'goal' => self::goal($now->sum()['left']),
            'thisYear' => $today->year,
            'balances' => self::balances(),
            'steps' => self::steps(),
        ]);
    }

    /** @return array{Carbon, Carbon} */
    private function days(Carbon $today): array
    {
        return match ($this->time) {
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'twelve' => [$today->copy()->startOfMonth()->subMonths(11), $today->copy()->endOfMonth()],
            'all' => Report::always(),
            default => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
        };
    }

    /** @return array{rows: list<array<string, mixed>>, more: int, rest: ?string} the most profit first */
    private static function earned(array $table): array
    {
        [$rest, $rows] = collect($table['rows'])->partition(fn (array $row) => $row['key'] === 'rest');
        $rest = $rest->first()['cells']['profit'] ?? null;

        return [
            'rows' => self::bars($rows->take(self::ROWS), fn (array $row) => $row['cells']['profit']->toFloat(), fn (array $row) => self::cash($row['cells']['profit'])),
            'more' => max(0, $rows->count() - self::ROWS),
            'rest' => $rest === null || Pricing::isCrumb($rest) ? null : self::cash($rest),
        ];
    }

    /** Of the clients who pay most: what stays of every $100 they pay. @return list<array<string, mixed>> */
    private static function percents(array $table): array
    {
        $rows = collect($table['rows'])->whereNotNull('cells.percent')->sortByDesc(fn (array $row) => $row['cells']['pays']->toFloat())->take(self::ROWS)->sortByDesc('cells.percent');

        return self::bars($rows, fn (array $row) => $row['cells']['percent'], fn (array $row) => round($row['cells']['percent']).'%', 100);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  callable(array): float  $number
     * @param  callable(array): string  $words
     * @return list<array<string, mixed>>
     */
    private static function bars(Collection $rows, callable $number, callable $words, float $full = 0.01): array
    {
        $full = max($full, $rows->max(fn (array $row) => abs($number($row))) ?? 0);

        return $rows->map(fn (array $row) => [
            'key' => $row['key'], 'name' => $row['name'], 'url' => $row['url'] ?? null, 'amount' => $words($row),
            'width' => round(abs($number($row)) / $full * 100, 1), 'loss' => $number($row) < 0, 'other' => $row['other'] ?? false,
        ])->values()->all();
    }

    /** What is left for the owner, added up day by day. @return ?array<string, mixed> */
    private static function climbing(Report $report, Carbon $from, Carbon $to): ?array
    {
        $days = $report->byDay();
        if ($days === []) {
            return null;
        }
        $points = [[$from->toDateString(), $sum = 0.0]];
        foreach ($days as $day => $left) {
            $points[] = [$day, $sum += $left];
        }
        $points[] = [max($to->toDateString(), $day), $sum];

        return self::line($points, fn (float $value) => self::cash(Money::of(number_format($value, 2, '.', ''), 'USD')), zero: true);
    }

    /** What a dollar was in the owner's own payments. @return list<array<string, mixed>> */
    private static function rates(Carbon $from, Carbon $to): array
    {
        $line = function (string $of, string $currency, string $name) use ($from, $to): ?array {
            $days = $of::query()->where('currency', $currency)->where('exchange_rate', '>', 1)->whereBetween('paid_at', [$from, $to])->orderBy('paid_at')->get()
                ->groupBy(fn (Model $payment) => $payment->paid_at->toDateString())
                ->map(fn (Collection $day, string $on) => [$on, (float) $day->avg(fn (Model $payment) => (float) $payment->exchange_rate)])->values()->all();

            return $days === [] ? null : ['name' => $name] + self::line($days, fn (float $value) => Typed::shown(round($value, $currency === 'IQD' ? 0 : 2)));
        };

        return array_values(array_filter([$line(CustomerPayment::class, 'IQD', 'Dinars for $1'), $line(SupplierPayment::class, 'CNY', 'Yuan for $1')]));
    }

    /**
     * Points in % of the drawing, from the left and from the bottom.
     *
     * @param  list<array{string, float}>  $points  by day
     * @param  callable(float): string  $words
     * @return array{points: list<array{x: float, y: float, day: string, says: string}>, last: string, top: string, bottom: string, zero: ?float}
     */
    private static function line(array $points, callable $words, bool $zero = false): array
    {
        [$days, $values] = [array_column($points, 0), array_column($points, 1)];
        [$low, $high] = $zero ? [min(0, ...$values), max(0, ...$values)] : [min($values), max($values)];
        $first = Carbon::parse($days[0]);
        $long = $first->diffInDays(Carbon::parse(end($days))) ?: 1;
        $up = fn (float $value): float => $high > $low ? round(($value - $low) / ($high - $low) * 100, 2) : 50.0;

        return [
            'points' => array_map(fn (array $point) => [
                'x' => round($first->diffInDays(Carbon::parse($point[0])) / $long * 100, 2), 'y' => $up($point[1]),
                'day' => Carbon::parse($point[0])->format('j M Y'), 'says' => $words($point[1]),
            ], $points),
            'last' => $words(end($values)),
            'top' => $words($high),
            'bottom' => $words($low),
            'zero' => $zero ? $up(0) : null,
        ];
    }

    /** @return array<string, mixed> month by month, what is left for the owner */
    private static function years(Report $now, Report $then, int $year): array
    {
        $left = fn (Report $report): array => collect($report->table('months')['rows'])->mapWithKeys(fn (array $row) => [(int) substr($row['key'], 5) => $row['cells']['left']])->all();
        [$new, $old] = [$left($now), $left($then)];
        $all = array_map(fn (Money $money) => $money->toFloat(), [...$new, ...$old]);
        [$high, $low] = [max([0, ...$all]), min([0, ...$all])];
        $bar = fn (?Money $money): array => ['amount' => self::cash($money ?? Money::zero('USD')), 'height' => round(abs($money?->toFloat() ?? 0) / (($high - $low) ?: 1) * 100, 1), 'loss' => (bool) $money?->isNegative()];

        return [
            'now' => $year, 'then' => $year - 1, 'zero' => round(-$low / (($high - $low) ?: 1) * 100, 1), 'any' => $all !== [], 'any_then' => $old !== [],
            'months' => array_map(fn (int $month) => [
                'name' => ($first = Carbon::create($year, $month))->format('F'), 'short' => $first->format('M'), 'now' => $bar($new[$month] ?? null), 'then' => $bar($old[$month] ?? null),
            ], range(1, 12)),
        ];
    }

    /** @return ?array{percent: int, made: string, of: string, left: ?string} */
    private static function goal(Money $made): ?array
    {
        $goal = Money::of(Company::current()->profit_goal ?? 0, 'USD');
        if (! $goal->isPositive()) {
            return null;
        }
        $left = $goal->minus($made);

        return [
            'percent' => max(0, (int) floor($made->toFloat() / $goal->toFloat() * 100)),
            'made' => self::cash($made), 'of' => self::cash($goal), 'left' => $left->isPositive() ? self::cash($left) : null,
        ];
    }

    /** @return list<array<string, mixed>> the biggest sums, whoever owes them: the clients or the owner */
    private static function balances(): array
    {
        $rows = app(CustomerAccount::class)->everyone()->sortByDesc(fn (array $row) => abs($row['dollars']->toFloat()))->take(self::ROWS)->sortByDesc(fn (array $row) => $row['dollars']->toFloat())
            ->map(fn (array $row) => [
                'key' => $row['customer']->id, 'name' => $row['customer']->name, 'url' => Client::getUrl(['customer' => $row['customer']->id], panel: 'new'),
                'other' => $row['dollars']->isNegative(), 'dollars' => abs($row['dollars']->toFloat()), 'words' => CustomerAccount::words($row['owes']),
            ]);

        return self::bars($rows, fn (array $row) => $row['dollars'], fn (array $row) => $row['words']);
    }

    /** Where the slowest item of every open order is. @return list<array<string, mixed>> */
    private static function steps(): array
    {
        $names = ['none' => 'Without items', ...ItemSteps::NAMES, 'handed_over' => 'Handed over, still open'];
        $steps = array_keys($names);
        $orders = Deal::query()->orders()->whereNot('status', 'cancelled')->whereKeyNot(Finished::ids())->with('lines.consignment')->get()
            ->countBy(fn (Deal $deal) => $deal->lines->map(fn (DealLine $line) => ItemSteps::of($line))->sortBy(fn (string $step) => array_search($step, $steps, true))->first() ?? 'none');

        return $orders->isEmpty() ? [] : self::bars(collect($names)->map(fn (string $name, string $step) => ['key' => $step, 'name' => $name, 'many' => $orders[$step] ?? 0]),
            fn (array $row) => $row['many'], fn (array $row) => (string) $row['many']);
    }

    private static function cash(Money $amount): string
    {
        return Pricing::cash($amount)->short();
    }
}
