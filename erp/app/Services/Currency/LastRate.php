<?php

namespace App\Services\Currency;

use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Support\Kurdistan;

/** How many dinars or yuan one dollar was, the last time it was typed. A suggestion, never forced on anybody. */
class LastRate
{
    public function __construct(private readonly CurrencyConverter $settings) {}

    public function of(string $currency): ?string
    {
        $column = $currency === 'CNY' ? 'rmb_usd_rate' : 'iqd_usd_rate';

        $typed = collect([
            CustomerPayment::query()->where('currency', $currency)->where('exchange_rate', '>', 0)->latest('id')->toBase()->first(['exchange_rate as rate', 'created_at']),
            Deal::query()->where($column, '>', 0)->latest('id')->toBase()->first(["{$column} as rate", 'created_at']),
        ])->filter()->sortByDesc('created_at')->first();

        return match (true) {
            $typed !== null => (string) $typed->rate,
            $this->settings->hasRate('USD', $currency, Kurdistan::today()) => $this->settings->rate('USD', $currency, Kurdistan::today()),
            default => null,
        };
    }
}
