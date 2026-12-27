<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Models\CustomerInvoice;
use App\Services\Customers\CustomerAccount;
use App\Support\Money;
use App\Support\Pricing;

class WhoOwesMe extends Page
{
    protected static ?string $title = 'Who owes me';

    protected string $view = 'erp.pages.owed';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return self::account() + [
            'title' => 'Clients owe me',
            'nothing' => 'Nobody owes you anything. An invoice stands here from the day you make it until it is paid.',
            'creditTitle' => 'Money I hold for clients',
            'creditSays' => 'The next invoice takes it by itself.',
        ];
    }

    /** @return array{total: string, rows: list<array<string, mixed>>, credits: list<array<string, mixed>>} also for Home */
    public static function account(): array
    {
        [$debts, $credits] = app(CustomerAccount::class)->everyone()->partition(fn (array $row) => array_any($row['owes'], fn (Money $money) => $money->isPositive()));
        $row = fn (array $row) => [
            'key' => $row['customer']->id,
            'name' => $row['customer']->name,
            'url' => Client::getUrl(['customer' => $row['customer']->id]),
        ];

        return [
            'total' => CustomerAccount::words(Pricing::byCurrency($debts->flatMap(fn (array $row) => array_values($row['owes']))->filter->isPositive())),
            'rows' => $debts->map(fn (array $debt) => $row($debt) + [
                'says' => self::since($debt),
                'amount' => CustomerAccount::words($debt['owes']),
                'button' => 'They paid',
                'opens' => ['received', ['client' => $debt['customer']->id]],
            ])->values()->all(),
            'credits' => $credits->map(fn (array $credit) => $row($credit) + ['says' => '', 'amount' => self::held($credit['owes'])])->values()->all(),
        ];
    }

    /** What is not paid, and how long the oldest of it waits. */
    private static function since(array $debt): string
    {
        $open = $debt['customer']->invoices->filter(fn (CustomerInvoice $invoice) => $invoice->left()->isPositive());
        $age = $open->sortBy('invoice_date')->first()?->age();

        return match ($open->count()) {
            0 => (float) $debt['customer']->opening_balance > 0 ? 'Earlier balance' : 'Money given back',
            1 => "1 unpaid invoice, {$age}",
            default => "{$open->count()} unpaid invoices, the oldest {$age}",
        };
    }

    /** @param  array<string, Money>  $credit */
    public static function held(array $credit): string
    {
        return CustomerAccount::words(array_map(fn (Money $money) => $money->absolute(), $credit));
    }
}
