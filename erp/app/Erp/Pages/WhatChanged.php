<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Models\Consignment;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Expense;
use App\Models\ReminderSnooze;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** To look at once, after the new ERP took over: what only the owner knows, then every old number that is different now. */
class WhatChanged extends Page
{
    /** "I checked it", kept beside the lines Home hides. */
    private const CHECKED = 'what-changed';

    /** When the form began to keep the order a cost was typed for. */
    private const REPAIRED = '2026-12-26 20:10:00';

    /** The reasons written down when the old orders were brought along. */
    private const WHY = [
        'delivery' => 'delivery invoices',
        'sending' => 'sending money to China',
        'rate' => 'dinar rate on the day they paid',
        'nothing_yet' => 'an offer nobody accepted',
        'cancelled' => 'money lost on a cancelled order',
        'no_rate' => 'a dinar payment had no rate',
        'dinars' => 'dinars paid at another rate',
        'rounding' => 'rounding',
    ];

    protected static ?string $title = 'What changed';

    protected string $view = 'erp.pages.what-changed';

    public function back(): array
    {
        return ['label' => 'Home', 'url' => Home::getUrl()];
    }

    /** Whether Home still leads here. */
    public static function waits(): bool
    {
        return ReminderSnooze::query()->where('key', self::CHECKED)->doesntExist() && self::cards() !== [];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('checked')->label('I checked it')->color('gray')->visible(fn () => self::waits())->action(function (): void {
            ReminderSnooze::create(['key' => self::CHECKED, 'until' => '2999-12-31']);
            Notification::make()->success()->title('Checked')->body('The search still finds “What changed”.')->send();
            $this->redirect(Home::getUrl(), navigate: true);
        })];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['cards' => self::cards()];
    }

    /** @return array<string, array{title: string, says: string, rows: list<array<string, mixed>>, total?: string, foot?: ?string}> those with something in them */
    private static function cards(): array
    {
        return array_filter([...self::questions(), ...self::numbers()], fn (array $card) => $card['rows'] !== []);
    }

    /** @return array<string, array<string, mixed>> */
    private static function questions(): array
    {
        $empty = Deal::query()->whereNot('status', 'cancelled')->whereIn('id', DB::table('old_numbers')->where('kind', 'order')->select('record_id'))
            ->has('consignments', '>', 1)->whereHas('lines', fn (Builder $lines) => $lines->loose())
            ->with(['customer', 'consignments', 'lines'])->latest('deal_date')->get()
            ->flatMap(fn (Deal $deal) => $deal->emptyDeliveries()->map(fn (Consignment $delivery) => [
                'key' => "{$deal->id}-{$delivery->id}",
                'name' => $delivery->name(),
                'says' => implode(', ', array_diff_key(self::order($deal), ['url' => 1])),
                'amount' => '',
                'url' => Delivery::getUrl(['delivery' => $delivery->id]),
                'button' => 'Tick its items',
                'opens' => ['itsItems', ['deal' => $deal->id, 'delivery' => $delivery->id]],
            ]));

        $noRate = fn (Builder $costs) => $costs->whereNot('currency', 'USD')->where('exchange_rate', '<=', 1);
        $costs = fn (Builder $costs) => $costs->with('category')->latest('expense_date')->latest('id')->get()->map(fn (Expense $cost) => [
            'key' => $cost->id,
            'name' => $cost->description,
            'says' => implode(', ', array_filter([$cost->category?->called(), Kurdistan::day($cost->expense_date)])),
            'amount' => Pricing::cash(Money::of($cost->amount, $cost->currency))->short(),
            'opens' => ['cost', ['cost' => $cost->id]],
        ])->all();

        return [
            'deliveries' => [
                'title' => 'Which items went on which delivery?',
                'says' => 'These orders have more than one delivery, and the old ERP never asked which item is on which.',
                'rows' => $empty->all(),
            ],
            'costs' => [
                'title' => 'Did a cost belong to an order?',
                'says' => 'The old ERP forgot the order. Press a cost that belonged to one and pick it. Leave the others: they are costs of the business.',
                'rows' => $costs(Expense::query()->whereNull('deal_id')->where('created_at', '<', self::REPAIRED)->whereNot($noRate)),
            ],
            'rates' => [
                'title' => 'Costs without a rate',
                'says' => 'They count as $0 until you type the rate.',
                'rows' => $costs(Expense::query()->where($noRate)),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function numbers(): array
    {
        $orders = self::compared('order', Deal::query()->with('customer'), self::order(...));

        return [
            'orders' => [
                'title' => 'My profit on old orders',
                'says' => "It was {$orders['before']}. The old ERP left out what clients pay for delivery, what it costs to send money to China, and the dinar rate on the day they paid.",
            ] + $orders,
            'clients' => [
                'title' => 'What clients owe me',
                'says' => 'Dinars now pay for dinars. The old ERP counted both in dollars, each at its own rate, so a client who paid everything could still owe a little.',
            ] + array_diff_key(self::compared('client', Customer::query(), fn (Customer $client) => [
                'name' => $client->name, 'says' => '', 'url' => Client::getUrl(['customer' => $client->id]),
            ]), ['total' => 1]),
        ];
    }

    /** @return array{name: string, says: string, url: string} */
    private static function order(Deal $deal): array
    {
        return ['name' => $deal->customer?->name ?? 'Client deleted', 'says' => implode(', ', array_filter([$deal->number, Kurdistan::day($deal->deal_date)])), 'url' => Order::getUrl(['deal' => $deal->id])];
    }

    /**
     * The biggest difference first. Under a dollar it is only counted.
     *
     * @param  Closure(Deal|Customer): array{name: string, says: string, url: string}  $row
     * @return array{total: string, before: string, rows: list<array<string, mixed>>, foot: ?string}
     */
    private static function compared(string $kind, Builder $records, Closure $row): array
    {
        $table = $records->getModel()->getTable();
        $all = $records->join('old_numbers', fn (JoinClause $join) => $join->on('record_id', "{$table}.id")->where('kind', $kind))
            ->select("{$table}.*", 'was', 'now', 'because')->orderByRaw('abs(now - was) desc')->get();
        $by = fn (Deal|Customer $record) => round(abs($record->now - $record->was), 2);
        $small = $all->filter(fn (Deal|Customer $record) => $by($record) > 0 && $by($record) < 1)->count();

        return [
            'total' => self::dollars($all->sum('now')),
            'before' => self::dollars($all->sum('was')),
            'rows' => $all->filter(fn (Deal|Customer $record) => $by($record) >= 1)->map(function (Deal|Customer $record) use ($row): array {
                $row = $row($record);
                $why = array_map(fn (string $reason, float $dollars) => self::WHY[$reason].($dollars > 0 ? ' +' : ' ').self::dollars($dollars), array_keys($because = json_decode($record->because, true)), $because);

                return ['key' => $record->id, 'says' => implode(', ', array_filter([$row['says'], ...$why])), 'amount' => self::dollars($record->now), 'state' => 'was '.self::dollars($record->was)] + $row;
            })->values()->all(),
            'foot' => $small ? "{$small} more moved by less than \$1: rounding." : null,
        ];
    }

    private static function dollars(string|float $amount): string
    {
        return Pricing::cash(Money::of($amount, 'USD'))->short();
    }
}
