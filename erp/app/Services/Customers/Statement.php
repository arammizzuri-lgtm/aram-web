<?php

namespace App\Services\Customers;

use App\Models\Company;
use App\Models\Customer;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Pricing;
use Illuminate\Support\Collection;

/**
 * Everything between the owner and one client on a paper: the invoices, the payments and what is left.
 *
 * A fixed list of words like PaperSheet, and with the same names, so it stands in the same view.
 */
final class Statement
{
    /** @return array<string, mixed> */
    public static function of(Customer $client, string $language): array
    {
        $account = app(CustomerAccount::class);
        $word = fn (string $word) => PaperWords::get($word, $language);
        $money = fn (Money $money) => PaperWords::money(Pricing::cash($money), $language);
        $company = Company::current();

        $lines = $account->movements($client);
        $owes = $account->owes($client);
        $currencies = $lines->flatMap(fn (array $line) => array_keys($line['counts']))->unique()->values();

        return [
            'language' => $language,
            // of the window and of the file, so it stays in English, and without what a file can't be called
            'name' => 'Statement '.preg_replace('~[\\\\/:*?"<>|]+~', ' ', $client->name).' '.Kurdistan::today()->toDateString(),
            'title' => $word('statement'),
            'number' => null,
            'date' => PaperWords::day(Kurdistan::today(), $language),
            'updated' => null,
            'stamp' => null,
            'from' => ['name' => $company->name ?? config('app.name'), 'lines' => array_filter([$company?->address, $company?->phone])],
            'for' => ['name' => ($language === 'ckb' ? $client->name_ku : null) ?: $client->name, 'lines' => array_filter([$client->phone, $client->billing_address])],
            'order' => null,
            'parts' => $currencies->map(fn (string $currency) => [
                'title' => $currencies->count() > 1 ? $word("in_{$currency}") : null,
                'rows' => self::rows($lines, $currency, $language, $word, $money),
            ])->all(),
            'sums' => [],
            'dues' => collect($owes ?: [Money::zero($currencies->first() ?? 'USD')])
                ->map(fn (Money $left) => $left->isNegative() ? [$word('credit'), $money($left->absolute())] : [$word('left'), $money($left)])->values()->all(),
            'notes' => null,
        ];
    }

    /**
     * What happened in one currency, and what was left after it. A payment stands in both when a part of it counted in each.
     *
     * @param  Collection<int, array<string, mixed>>  $lines
     * @return list<array<string, ?string>>
     */
    private static function rows(Collection $lines, string $currency, string $language, callable $word, callable $money): array
    {
        $left = Money::zero($currency);
        $rows = [];

        foreach ($lines as ['kind' => $kind, 'date' => $date, 'amount' => $amount, 'counts' => $counts, 'invoice' => $invoice]) {
            $counts = $counts[$currency] ?? Money::zero($currency);
            $left = $left->plus($counts);

            if (Pricing::isCrumb($counts)) {
                continue;
            }
            $bill = $kind === 'invoice' || $kind === 'earlier' && $counts->isPositive();
            $handed = in_array($kind, ['payment', 'back'], true) ? $money($amount) : null;

            $rows[] = [
                'day' => PaperWords::day($date, $language),
                'what' => $kind === 'invoice' ? $word($invoice->type === 'shipping' ? 'delivery_invoice' : 'invoice')." {$invoice->number}"
                    : $word(['earlier' => 'before', 'back' => 'money_back'][$kind] ?? $kind),
                // what was handed over, when it is not simply what counts here
                'more' => $handed === $money($counts->absolute()) ? null : $handed,
                'invoice' => $bill ? $money($counts) : null,
                'paid' => $bill ? null : $money($counts->negated()),
                'left' => $money($left),
            ];
        }

        return $rows;
    }
}
