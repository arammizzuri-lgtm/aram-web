<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Reminders;
use App\Models\Consignment;
use App\Models\Deal;
use App\Models\ReminderSnooze;
use App\Services\Deals\Profit;
use App\Services\Reporting\BusinessMetrics;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Filament\Panel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** What to do now, and the numbers the owner looks at every day. */
class Home extends Page
{
    /** How many lines and deliveries show, and how many clients. */
    private const LINES = 8;

    private const CLIENTS = 5;

    protected static ?string $title = 'Home';

    protected string $view = 'erp.pages.home';

    public bool $everyLine = false;

    public static function getRoutePath(Panel $panel): string
    {
        return '/';
    }

    public function showAll(): void
    {
        $this->everyLine = true;
    }

    /** Not now: the line comes back in a week, if it is still true then. */
    public function later(string $key): void
    {
        ReminderSnooze::query()->where('until', '<=', now())->delete();
        preg_match('/^[a-z-]+:\d+$/', $key) && ReminderSnooze::updateOrCreate(['key' => $key], ['until' => now()->addWeek()]);
    }

    public function showHidden(): void
    {
        ReminderSnooze::query()->where('key', 'like', '%:%')->delete();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $later = ReminderSnooze::query()->where('until', '>', now())->pluck('key');
        [$hidden, $lines] = Reminders::all()->partition(fn (array $line) => $later->contains($line['key']));
        ['total' => $total, 'rows' => $debts] = WhoOwesMe::account();

        return [
            'lines' => ($this->everyLine ? $lines : $lines->take(self::LINES))->values()->all(),
            'count' => $lines->count(),
            'hidden' => $hidden->count(),
            'noOrders' => Deal::query()->orders()->doesntExist(),
            'charts' => Deal::query()->exists(),
            'changed' => WhatChanged::waits(),
            'months' => self::months(),
            'owed' => $total,
            'debts' => array_map(fn (array $row) => array_diff_key($row, ['button' => 1, 'opens' => 1]), array_slice($debts, 0, self::CLIENTS)),
            'moreDebts' => count($debts) > self::CLIENTS ? count($debts) : null,
            'way' => array_slice($way = self::onTheWay(), 0, self::LINES),
            'moreWay' => count($way) > self::LINES ? count($way) : null,
        ];
    }

    /**
     * The last twelve months, by the day of the order, as their figures and their bar show them.
     *
     * shortcut: works out every order of the year each time, about 3 ms for one; with some hundred orders a year,
     * keep the profit of the finished ones the way Finished keeps that they are finished.
     *
     * @return list<array<string, mixed>>
     */
    private static function months(): array
    {
        $metrics = app(BusinessMetrics::class);
        $first = Carbon::instance(Kurdistan::today())->startOfMonth();
        $orders = $metrics->orders($first->copy()->subMonths(11), $first->copy()->endOfMonth())
            ->groupBy(fn (Profit $order) => $order->deal->deal_date->format('Y-m'));
        $sum = fn (Collection $orders): Money => Money::sum(Money::zero('USD'), ...$orders->map(fn (Profit $order) => $order->profit)->values());

        $months = collect(range(11, 0))->map(function (int $ago) use ($metrics, $first, $orders, $sum): array {
            $month = $first->copy()->subMonths($ago);
            $of = $orders->get($month->format('Y-m')) ?? collect();
            [$earned, $general] = [$sum($of), $metrics->overheads($month, $month->copy()->endOfMonth())];

            return [
                'name' => $month->format('M'),
                'full' => $month->format('F Y'),
                'orders' => self::many($of),
                'earned' => self::cash($earned),
                'general' => $general->isZero() ? null : self::cash($general->negated()),
                'left' => self::cash($left = $earned->minus($general)),
                'expected' => ($open = $of->reject(fn (Profit $order) => $order->isFinal()))->isEmpty() ? null : self::cash($sum($open)),
                'amount' => $left->toFloat(),
            ];
        });
        $height = max(0, $months->max('amount')) - min(0, $months->min('amount')) ?: 1;

        return $months->map(fn (array $month) => $month + [
            'up' => round(max(0, $month['amount']) / $height * 100, 1),
            'down' => round(max(0, -$month['amount']) / $height * 100, 1),
        ])->all();
    }

    /** "2 orders, 1 service" @param  Collection<int, Profit>  $of */
    private static function many(Collection $of): string
    {
        [$services, $orders] = $of->partition(fn (Profit $order) => $order->deal->is_service);
        [$services, $orders] = [$services->count(), $orders->count()];

        return implode(', ', array_filter([
            match (true) {
                $orders > 1 => "{$orders} orders", $orders === 1 => '1 order', default => $services ? null : 'No orders'
            },
            match ($services) {
                0 => null, 1 => '1 service', default => "{$services} services"
            },
        ]));
    }

    /** @return list<array<string, mixed>> what is due first stands first */
    private static function onTheWay(): array
    {
        return Consignment::query()->with('deals.customer')->where('status', 'in_transfer')->get()
            ->sortBy(fn (Consignment $delivery) => $delivery->expected_days ? $delivery->expected_days - $delivery->daysGone() : PHP_INT_MAX)
            ->map(function (Consignment $delivery): array {
                $clients = $delivery->deals->map(fn (Deal $deal) => $deal->customer->name ?? 'Client deleted')->unique();

                return [
                    'key' => $delivery->id,
                    'name' => $delivery->name(),
                    'says' => $clients->count() > 1 ? "{$clients->count()} clients" : (string) $clients->first(),
                    'amount' => $delivery->days() ?? 'On the way',
                    'late' => $delivery->isLate(),
                    'url' => Delivery::getUrl(['delivery' => $delivery->id]),
                ];
            })->values()->all();
    }

    private static function cash(Money $amount): string
    {
        return Pricing::cash($amount)->short();
    }
}
