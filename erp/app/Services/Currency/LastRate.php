<?php

namespace App\Services\Currency;

use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\ExchangeRate;
use App\Support\Kurdistan;

/** How many dinars or yuan one dollar was, the last time it was typed. A suggestion, never forced on anybody. */
class LastRate
{
    /** Where a rate comes from that was typed in the settings of the new ERP. The others are from the first day, or for the old one. */
    public const SETTINGS = 'settings';

    public function __construct(private readonly CurrencyConverter $settings) {}

    public function of(string $currency): ?string
    {
        $typed = $this->typed($currency);

        return match (true) {
            $typed !== null => (string) $typed->rate,
            $this->settings->hasRate('USD', $currency, Kurdistan::today()) => $this->settings->rate('USD', $currency, Kurdistan::today()),
            default => null,
        };
    }

    /** @return ?object{rate: string, created_at: string} the newest, and when: in the settings, at a payment or on an order */
    public function typed(string $currency): ?object
    {
        $column = $currency === 'CNY' ? 'rmb_usd_rate' : 'iqd_usd_rate';

        return collect([
            ExchangeRate::query()->where(['from_currency' => 'USD', 'to_currency' => $currency, 'source' => self::SETTINGS])->latest('updated_at')->toBase()->first(['rate', 'updated_at as created_at']),
            CustomerPayment::query()->where('currency', $currency)->where('exchange_rate', '>', 0)->latest('id')->toBase()->first(['exchange_rate as rate', 'created_at']),
            Deal::query()->where($column, '>', 0)->latest('id')->toBase()->first(["{$column} as rate", 'created_at']),
        ])->filter()->sortByDesc('created_at')->first();
    }
}
