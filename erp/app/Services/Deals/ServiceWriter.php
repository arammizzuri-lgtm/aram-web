<?php

namespace App\Services\Deals;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Currency\LastRate;
use App\Services\Documents\DocumentNumberGenerator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Work of the owner that a client pays for. It has an invoice from the first moment, so the balance knows it at once.
 *
 * Without an order it stands on one of its own (`is_service`), which no list of orders shows: an invoice and a
 * profit always belong to an order, and so both work for it as they do for goods.
 */
final class ServiceWriter
{
    /** in English and in Kurdish, as on the invoice */
    public const KINDS = [
        'sourcing' => ['Sourcing', 'دۆزینەوەی کاڵا'],
        'design' => ['Design work', 'کاری دیزاین'],
        'sending' => ['Sending money', 'ناردنی پارە'],
        'travel' => ['Travel and guiding', 'گەشت و ڕێنیشاندان'],
    ];

    /** How bringBack knows the invoice that went with it. */
    private const DELETED = 'Charge deleted';

    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly LastRate $lastRate,
        private readonly DealWriter $deals,
        private readonly InvoiceWriter $invoices,
    ) {}

    /**
     * @param  array{service: string, own?: ?string, amount: ?string, currency: string, rate?: ?string, yuan?: ?string, cost?: ?string, cost_currency?: ?string, date: string, order?: mixed}  $typed
     */
    public function save(Customer $client, array $typed, ?DealCharge $charge = null): DealCharge
    {
        return DB::transaction(function () use ($client, $typed, $charge) {
            (float) $typed['amount'] > 0 || throw new InvalidArgumentException('Type the amount');
            [$name, $nameKu] = self::KINDS[$typed['service']] ?? [trim((string) ($typed['own'] ?? '')), null];
            $name !== '' || throw new InvalidArgumentException('Type what it is for');
            $date = CarbonImmutable::parse($typed['date']);

            $deal = match (true) {
                $charge !== null => Deal::locked($charge->deal_id),
                filled($typed['order'] ?? null) => Deal::locked((int) $typed['order']),
                default => new Deal(['number' => $this->numbers->next('service', prefix: 'S'), 'customer_id' => $client->id, 'status' => 'draft', 'is_service' => true, 'created_by' => auth()->id()]),
            };
            $deal->customer_id === $client->id || throw new InvalidArgumentException('This order is of another client');

            if ($deal->is_service) {
                $deal->fill([
                    'deal_date' => $date, 'sell_currency' => $typed['currency'],
                    'iqd_usd_rate' => (float) ($typed['rate'] ?? 0) ? $typed['rate'] : $deal->iqd_usd_rate ?? $this->lastRate->of('IQD'),
                    'rmb_usd_rate' => (float) ($typed['yuan'] ?? 0) ? $typed['yuan'] : $deal->rmb_usd_rate ?? $this->lastRate->of('CNY'),
                ])->save();
            } elseif (($sells = $deal->sell_currency ?: 'USD') !== $typed['currency']) {
                $in = $sells === 'IQD' ? 'dinars' : 'dollars';
                throw new InvalidArgumentException("This order is in {$in}. Type the amount in {$in} too");
            }

            $charge ??= new DealCharge(['deal_id' => $deal->id, 'kind' => 'service']);
            $charge->fill([
                'label' => $name, 'label_ku' => $nameKu, 'method' => 'typed', 'amount' => $typed['amount'],
                'amount_base' => $deal->toBase(self::known($deal, $typed['amount'], $typed['currency']))->amount,
                'expense_id' => $this->cost($deal, $charge, $name, $date, $typed)?->id,
            ])->save();
            $this->deals->sync($deal->fresh());

            $on = $this->invoicesOf($charge);
            $on->isEmpty() ? $this->invoices->makeForCharges($deal, [$charge->id]) : $on->each($this->invoices->update(...));
            $this->invoicesOf($charge)->where('type', 'service')->each->update(['invoice_date' => $date]);

            return $charge->refresh();
        });
    }

    /** All of it: the invoice does not count any more, and what it cost was not spent. */
    public function remove(DealCharge $charge): void
    {
        DB::transaction(function () use ($charge) {
            Deal::locked($charge->deal_id);
            $on = $this->invoicesOf($charge);
            $charge->expense?->delete();
            $charge->delete();
            // on the invoice of the goods it is only a line
            $on->each(fn (CustomerInvoice $invoice) => $invoice->type === 'service'
                ? $this->invoices->withdraw($invoice, self::DELETED) : $this->invoices->update($invoice->fresh()));
        });
    }

    public function bringBack(DealCharge $charge): void
    {
        DB::transaction(function () use ($charge) {
            Deal::locked($charge->deal_id);
            $charge->restore();
            Expense::onlyTrashed()->find($charge->expense_id)?->restore();
            CustomerInvoice::query()->where(['type' => 'service', 'status' => 'cancelled', 'cancellation_reason' => self::DELETED])
                ->whereHas('lines', fn ($line) => $line->where('deal_charge_id', $charge->id))->latest('id')->limit(1)->get()
                ->each($this->invoices->putBack(...));
        });
    }

    /** @return Collection<int, CustomerInvoice> */
    private function invoicesOf(DealCharge $charge): Collection
    {
        return CustomerInvoice::query()->whereNot('status', 'cancelled')->whereHas('lines', fn ($line) => $line->where('deal_charge_id', $charge->id))->get();
    }

    /** What it costs the owner, as a cost of that order. An emptied box takes it away. */
    private function cost(Deal $deal, DealCharge $charge, string $name, CarbonImmutable $date, array $typed): ?Expense
    {
        $cost = $charge->expense;

        if (! (float) ($typed['cost'] ?? 0)) {
            $cost?->delete();

            return null;
        }
        self::known($deal, $typed['cost'], $currency = $typed['cost_currency'] ?? 'USD');
        $cost ??= new Expense(['deal_id' => $deal->id, 'status' => 'paid', 'created_by' => auth()->id(),
            'expense_category_id' => ExpenseCategory::query()->where('code', 'OTHER')->valueOrFail('id')]);
        $cost->fill(['description' => $name, 'amount' => $typed['cost'], 'currency' => $currency, 'exchange_rate' => $deal->rateFor($currency), 'expense_date' => $date])->save();

        return $cost;
    }

    /** Without its rate, dinars would count as dollars. */
    private static function known(Deal $deal, string $amount, string $currency): Money
    {
        return match (true) {
            $currency === 'IQD' && ! (float) $deal->iqd_usd_rate => throw new InvalidArgumentException('Type how many dinars one dollar is'),
            $currency === 'CNY' && ! (float) $deal->rmb_usd_rate => throw new InvalidArgumentException('Type how many yuan one dollar is'),
            default => Money::of($amount, $currency),
        };
    }
}
