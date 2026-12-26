<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The expenses form never asked for a rate, so every expense was saved as $0.
 *
 * What was typed is still there. Dollars count as typed; dinars and yuan are
 * worked out at the rate of the nearest deal on or before that day, else the
 * first deal after it, else the rate in Settings. An expense nobody can put a
 * rate to is left alone. The deal an expense was charged to was never stored,
 * so that cannot be brought back here.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('expenses')->where('currency', 'USD')->update([
            'exchange_rate' => 1,
            'base_amount' => DB::raw('amount'),
        ]);

        // A rate of 1 is the column's default: nobody typed it.
        $untouched = DB::table('expenses')
            ->whereIn('currency', ['IQD', 'CNY'])
            ->where('exchange_rate', '<=', 1)
            ->get(['id', 'amount', 'currency', 'expense_date']);

        foreach ($untouched as $expense) {
            $rate = $this->rateOn($expense->currency, substr($expense->expense_date, 0, 10));

            if ($rate !== null) {
                DB::table('expenses')->where('id', $expense->id)->update([
                    'exchange_rate' => $rate,
                    'base_amount' => round($expense->amount / $rate, 4),
                ]);
            }
        }
    }

    public function down(): void
    {
        // The old figures were zeros; there is nothing to put back.
    }

    private function rateOn(string $currency, string $day): ?float
    {
        $column = $currency === 'IQD' ? 'iqd_usd_rate' : 'rmb_usd_rate';
        $deals = DB::table('deals')->where($column, '>', 1);

        $rate = (clone $deals)->whereDate('deal_date', '<=', $day)->orderByDesc('deal_date')->orderByDesc('id')->value($column)
            ?? (clone $deals)->orderBy('deal_date')->orderBy('id')->value($column)
            ?? DB::table('exchange_rates')
                ->where(['from_currency' => 'USD', 'to_currency' => $currency])
                ->orderByDesc('effective_date')
                ->value('rate');

        return $rate === null ? null : (float) $rate;
    }
};
