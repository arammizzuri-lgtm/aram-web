<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Models\DealPurchase;
use App\Services\Customers\CustomerAccount;
use App\Services\Suppliers\SupplierAccount;
use App\Support\Money;
use App\Support\Pricing;

/** Only what is bought is owed. */
class WhatIOwe extends Page
{
    protected static ?string $title = 'What I owe';

    protected string $view = 'erp.pages.owed';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        [$debts, $credits] = app(SupplierAccount::class)->everyone()->partition(fn (array $row) => array_any($row['owed'], fn (Money $money) => $money->isPositive()));
        $row = fn (array $row) => [
            'key' => $row['supplier']->id,
            'name' => $row['supplier']->name,
            'url' => Supplier::getUrl(['supplier' => $row['supplier']->id]),
        ];

        return [
            'title' => 'I owe suppliers',
            'total' => CustomerAccount::words(Pricing::byCurrency($debts->flatMap(fn (array $row) => array_values($row['owed']))->filter->isPositive())),
            'rows' => $debts->map(function (array $debt) use ($row): array {
                $orders = $debt['supplier']->purchases->filter(fn (DealPurchase $purchase) => $purchase->deal->status !== 'cancelled' && $purchase->owed()->isPositive());

                return $row($debt) + [
                    'says' => $orders->map(fn (DealPurchase $purchase) => ($purchase->deal->customer?->name ?? 'Client deleted')." {$purchase->deal->number}")->implode(', ') ?: 'Earlier balance',
                    'amount' => CustomerAccount::words($debt['owed']),
                    'button' => $orders->isEmpty() ? null : 'Pay',
                    'opens' => $orders->isEmpty() ? null : ['paid', ['supplier' => $debt['supplier']->id]],
                ];
            })->values()->all(),
            'nothing' => 'You owe no supplier anything. What you mark as bought stands here until it is paid.',
            'creditTitle' => 'Money suppliers hold for me',
            'creditSays' => 'You paid them more than the items cost.',
            'credits' => $credits->map(fn (array $credit) => $row($credit) + ['says' => '', 'amount' => WhoOwesMe::held($credit['owed'])])->values()->all(),
        ];
    }
}
