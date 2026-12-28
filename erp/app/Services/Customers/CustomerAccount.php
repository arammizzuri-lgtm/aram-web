<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Deal;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A customer's account, read the way a bank statement reads.
 *
 * The system's own arithmetic is a receivable — invoiced less received, so a
 * customer who owes you is a positive number. That is correct accounting and it
 * is not how anybody thinks about a customer in front of them. Here the sign is
 * turned over: money the customer put in counts up, what they bought counts
 * down, and a balance below zero means they owe you.
 *
 *     deposits  +   what they paid you
 *     spending  −   what you invoiced them
 *     withdrawal −  what you refunded
 *     ─────────────────────────────────
 *     balance       below zero: they owe you
 *                   above zero: you are holding their money
 *
 * The two views are the same fact and must never disagree, so the balance here
 * is what `inDollars()` says they owe, negated, and `Customer::outstandingBalance()`
 * reads the same — one arithmetic instead of two that can drift apart.
 *
 * Matching a payment to an invoice moves nothing on this page, and that is
 * worth knowing: the balance is what came in against what went out, whether or
 * not anybody has said which payment settles which invoice. Matching decides
 * *which* invoice is settled — for the customer's own records, and for how
 * overdue the rest is.
 */
class CustomerAccount
{
    /**
     * What is left to pay, by currency. Below zero is their credit.
     *
     * Counted in the currency of each invoice. Dollars and dinars are not added
     * up, because no rate makes that sum true for longer than a day.
     *
     * @param  ?Collection<int, CustomerInvoice>  $invoices  as if there were no others: their money on another one is credit
     * @return array<string, Money>
     */
    public function owes(Customer $customer, ?Collection $invoices = null): array
    {
        return $this->count(self::loaded($customer, $invoices));
    }

    /**
     * What happened, line by line, oldest first: what they already owed, invoices, payments, money given back.
     *
     * What the lines `counts` adds up to owes(), in every currency. An invoice makes it more, a payment less, in the
     * currency of the invoice it paid. "This pays all of it" leaves a little rest, which is a line of its own.
     *
     * @param  ?Collection<int, CustomerInvoice>  $invoices  as in owes()
     * @return Collection<int, array{kind: 'earlier'|'invoice'|'payment'|'back'|'rounded', date: ?CarbonInterface, amount: Money, counts: array<string, Money>, invoice: ?CustomerInvoice}>
     */
    public function movements(Customer $customer, ?Collection $invoices = null): Collection
    {
        $customer = self::loaded($customer, $invoices);
        $live = $customer->invoices->where('status', '!=', 'cancelled')->keyBy('id');
        $line = fn (string $kind, ?CarbonInterface $date, Money $amount, iterable $counts, ?CustomerInvoice $invoice = null) => [
            'kind' => $kind, 'date' => $date, 'amount' => $amount, 'counts' => Pricing::sums($counts), 'invoice' => $invoice,
        ];
        $lines = collect();

        foreach ($live->sortBy('id') as $invoice) {
            $lines->push($line('invoice', $invoice->invoice_date ?? $invoice->created_at, Money::of($invoice->total, $invoice->currency), [
                $invoice->left(), ...$invoice->allocations->map(fn (CustomerPaymentAllocation $part) => Money::of($part->amount, $invoice->currency)),
            ], $invoice));
        }

        $back = self::lessGivenBack($customer->payments)['back']->keyBy('payment.id');

        foreach ($customer->payments->sortBy('id') as $payment) {
            [$date, $amount] = [$payment->paid_at ?? $payment->created_at, Money::of($payment->amount, $payment->currency)];

            if ($payment->isRefund()) {
                $lines->push($line('back', $date, $amount->negated(), [$back[$payment->id]['left'], ...$back[$payment->id]['took']]));

                continue;
            }

            $paid = $payment->allocations->map(fn (CustomerPaymentAllocation $part) => Money::of($part->amount, $live[$part->customer_invoice_id]->currency)->negated());
            $counts = Pricing::sums([...$paid, $payment->left()->negated()]);
            $rounded = array_keys($counts) === [$payment->currency] ? $counts[$payment->currency]->plus($amount) : Money::zero($payment->currency);

            if (Pricing::isCrumb($rounded)) {
                $lines->push($line('payment', $date, $amount, $counts));
            } else {
                $lines->push($line('payment', $date, $amount, [$amount->negated()]), $line('rounded', $date, $rounded->absolute(), [$rounded]));
            }
        }

        $earlier = Money::of($customer->opening_balance ?? 0, 'USD');

        // on the same day the invoice comes first, and what belongs together stays together
        return $lines->sortBy(fn (array $row) => $row['date']->format('Y-m-d'))
            ->when(! $earlier->isZero(), fn (Collection $lines) => $lines->prepend($line('earlier', null, $earlier, [$earlier])))->values();
    }

    /**
     * What came in and what was billed, by currency, as movements() counts it: paid less invoiced less earlier is the balance.
     *
     * @return array<string, array{balance: Money, paid: Money, invoiced: Money, earlier: Money}> below zero they owe
     */
    public function sides(Customer $customer): array
    {
        $sides = [];
        foreach ($this->movements($customer) as ['kind' => $kind, 'counts' => $counts]) {
            $side = ['invoice' => 'invoiced', 'earlier' => 'earlier'][$kind] ?? 'paid';
            foreach ($counts as $currency => $money) {
                $sides[$currency] ??= array_fill_keys(['balance', 'paid', 'invoiced', 'earlier'], Money::zero($currency));
                $sides[$currency]['balance'] = $sides[$currency]['balance']->minus($money);
                $sides[$currency][$side] = $side === 'paid' ? $sides[$currency]['paid']->minus($money) : $sides[$currency][$side]->plus($money);
            }
        }
        krsort($sides); // dollars first

        return $sides;
    }

    /** With what counts, freshly read. With only some of the invoices it is a copy, so nobody else gets half an account. */
    private static function loaded(Customer $customer, ?Collection $invoices = null): Customer
    {
        if ($invoices === null) {
            return $customer->load(['invoices.allocations', 'payments.allocations']);
        }

        $customer = (clone $customer)->load(['invoices.allocations', 'payments.allocations']);
        $customer->setRelation('invoices', $customer->invoices->whereIn('id', $invoices->modelKeys()));
        $customer->payments->each(fn (CustomerPayment $payment) => $payment->setRelation('allocations', $payment->allocations->whereIn('customer_invoice_id', $invoices->modelKeys())));

        return $customer;
    }

    /** @return Collection<int, array{customer: Customer, owes: array<string, Money>, dollars: Money, days: ?int}> the biggest debt first, credit last */
    public function everyone(): Collection
    {
        return Customer::query()->with(['invoices.allocations', 'payments.allocations'])->get()
            ->map(fn (Customer $customer) => [
                'customer' => $customer,
                'owes' => $owes = $this->count($customer),
                'dollars' => $dollars = $this->sumInDollars($customer),
                'days' => $dollars->isPositive() ? $this->oldestDays($customer) : null,
            ])
            ->reject(fn (array $row) => $row['owes'] === [])
            ->sortByDesc(fn (array $row) => $row['dollars']->toFloat())
            ->values();
    }

    /** The same as one number, each amount at its own rate. For sorting and for a look, never for a bill. */
    public function inDollars(Customer $customer): Money
    {
        return $this->sumInDollars(self::loaded($customer));
    }

    private function sumInDollars(Customer $customer): Money
    {
        ['free' => $free, 'back' => $back] = self::lessGivenBack($customer->payments);

        $sum = Money::sum(
            Money::of($customer->opening_balance ?? 0, 'USD'),
            ...$customer->invoices->map(fn (CustomerInvoice $invoice) => $invoice->outstandingBase()),
            ...$free->map(fn (array $row) => self::worth($row)->negated()),
            ...$back->map(self::worth(...)),
        );

        return Pricing::isCrumb($sum) ? Money::zero('USD') : $sum;
    }

    /** @param array{payment: CustomerPayment, left: Money} $row */
    private static function worth(array $row): Money
    {
        return $row['left']->through('USD', [$row['left']->currency => (float) $row['payment']->exchange_rate ?: 1]);
    }

    /** How long the oldest open invoice waits. */
    private function oldestDays(Customer $customer): ?int
    {
        $oldest = $customer->invoices->filter(fn (CustomerInvoice $invoice) => $invoice->left()->isPositive())->min('invoice_date');

        return $oldest === null ? null : (int) $oldest->diffInDays(Kurdistan::today());
    }

    /** @return array<string, Money> */
    private function count(Customer $customer): array
    {
        ['free' => $free, 'back' => $back] = self::lessGivenBack($customer->payments);

        return Pricing::byCurrency([
            Money::of($customer->opening_balance ?? 0, 'USD'),
            ...$customer->invoices->map(fn (CustomerInvoice $invoice) => $invoice->left()),
            ...$free->map(fn (array $row) => $row['left']->negated()),
            ...$back->pluck('left'),
        ]);
    }

    /**
     * Their money that pays for nothing yet, payment by payment, oldest first.
     *
     * @return Collection<int, array{payment: CustomerPayment, left: Money}>
     */
    public function free(Customer $customer): Collection
    {
        return self::lessGivenBack($customer->payments()->with('allocations')->get())['free'];
    }

    /**
     * "Karwan owes you $300", "Karwan has $100 credit".
     *
     * @param  array<string, Money>  $owes
     */
    public static function sentence(string $name, array $owes): string
    {
        $words = self::words($owes);

        return array_any($owes, fn (Money $money) => $money->isPositive()) || $owes === []
            ? "{$name} owes you ".str_replace(', ', ' and has ', lcfirst($words))
            : "{$name} has {$words}";
    }

    /** What is free of one payment, which may not be saved yet. */
    public function freeOf(CustomerPayment $payment): Money
    {
        $payments = CustomerPayment::query()->where('customer_id', $payment->customer_id)->with('allocations')->get();

        return self::lessGivenBack($payment->exists ? $payments : $payments->push($payment))['free']
            ->get((int) $payment->id)['left'] ?? Money::zero($payment->currency);
    }

    /**
     * Money given back is no credit any more, so it comes off: first from a
     * payment for the same order, then from one in the same currency. What was
     * given back without any credit to take it from is owed by them.
     *
     * @param  Collection<int, CustomerPayment>  $payments
     * @return array{free: Collection<int, array{payment: CustomerPayment, left: Money}>, back: Collection<int, array{payment: CustomerPayment, left: Money, took: list<Money>}>}
     */
    private static function lessGivenBack(Collection $payments): array
    {
        [$refunds, $in] = $payments->sortBy([['paid_at', 'asc'], ['id', 'asc']])->partition(fn (CustomerPayment $payment) => $payment->isRefund());
        $free = $in->mapWithKeys(fn (CustomerPayment $payment) => [(int) $payment->id => ['payment' => $payment, 'left' => $payment->left()]])
            ->filter(fn (array $row) => $row['left']->isPositive());
        $back = collect();

        foreach ($refunds as $refund) {
            $owed = Money::of($refund->amount, $refund->currency)->negated();
            $took = [];
            $first = $free->sortBy(fn (array $row) => ($row['payment']->deal_id === $refund->deal_id ? 0 : 2) + ($row['payment']->currency === $refund->currency ? 0 : 1));

            foreach ($first as $id => ['payment' => $payment, 'left' => $left]) {
                $rates = [$refund->currency => (float) $refund->exchange_rate ?: 1, $payment->currency => (float) $payment->exchange_rate ?: 1];
                $has = $left->through($refund->currency, $rates);
                $taken = $has->isGreaterThan($owed) ? $owed : $has;
                $rest = $left->minus($taken->through($payment->currency, $rates));

                $owed = $owed->minus($taken);
                $rest = Pricing::isCrumb($rest) ? Money::zero($left->currency) : $rest;
                $free[$id] = ['payment' => $payment, 'left' => $rest];
                $took[] = $left->minus($rest);
            }

            $back->push(['payment' => $refund, 'left' => $owed, 'took' => $took]);
        }

        return ['free' => $free->filter(fn (array $row) => $row['left']->isPositive()), 'back' => $back];
    }

    /**
     * What a client paid for one order, and still has to pay for it. Money that came in for
     * the order and is on no invoice yet counts; what was given back doesn't.
     *
     * @return array{paid: array<string, Money>, left: array<string, Money>}
     */
    public static function ofOrder(Deal $deal): array
    {
        $live = $deal->invoices->where('status', '!=', 'cancelled');
        $free = $deal->payments->map(fn (CustomerPayment $payment) => $payment->isRefund() ? Money::of($payment->amount, $payment->currency) : $payment->left());

        return [
            'paid' => Pricing::byCurrency([...$live->map(fn (CustomerInvoice $invoice) => Money::of($invoice->allocations->sum('amount'), $invoice->currency)), ...$free]),
            'left' => Pricing::byCurrency([...$live->map->left(), ...$free->map->negated()]),
        ];
    }

    /**
     * "$380 + 120,000 IQD", "$200 credit", or "Nothing".
     *
     * @param  array<string, Money>  $owes
     */
    public static function words(array $owes): string
    {
        [$debts, $credits] = collect($owes)->partition(fn (Money $money) => $money->isPositive());

        return collect([
            $debts->map(fn (Money $money) => Pricing::cash($money)->short())->implode(' + '),
            $credits->map(fn (Money $money) => Pricing::cash($money->absolute())->short())->implode(' + ').($credits->isEmpty() ? '' : ' credit'),
        ])->filter()->implode(', ') ?: 'Nothing';
    }

    /** Below zero, they owe you. Above it, you are holding their money. */
    public function balance(Customer $customer): Money
    {
        return $this->inDollars($customer)->negated();
    }

    /** Money received that has not been pointed at an invoice yet. */
    public function credit(Customer $customer): Money
    {
        return $this->free($customer)->reduce(fn (Money $sum, array $row) => $sum->plus(self::worth($row)), Money::zero('USD'));
    }

    /** What they owe on invoices, ignoring any credit held against it. */
    public function owed(Customer $customer): Money
    {
        $owed = $customer->invoices()
            ->whereNot('status', 'cancelled')
            ->with('allocations')
            ->get()
            ->sum(fn (CustomerInvoice $invoice) => max(0, $invoice->outstandingBase()->toFloat()));

        return Money::of($owed, 'USD');
    }

    /**
     * Every movement, oldest first, with the balance after each one.
     *
     * One list rather than an invoice list beside a payment list: what somebody
     * wants to know is what happened between them and this customer, in the
     * order it happened.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function statement(Customer $customer): Collection
    {
        $movements = collect();

        if (abs((float) $customer->opening_balance) > 0.005) {
            $movements->push([
                'date' => $customer->created_at ?? now(),
                'sort' => 0,
                'kind' => 'opening',
                'title' => 'Opening balance',
                'detail' => 'Carried in when they were added',
                // An opening balance is what they already owed, so it counts
                // against them exactly as an invoice does.
                'change' => Money::of(-(float) $customer->opening_balance, 'USD'),
                'record' => null,
            ]);
        }

        foreach ($customer->invoices()->whereNot('status', 'cancelled')->with('deal')->get() as $invoice) {
            $movements->push([
                'date' => $invoice->invoice_date ?? $invoice->created_at,
                'sort' => $invoice->id,
                'kind' => 'spending',
                'title' => $invoice->number,
                'detail' => trim(($invoice->type === 'shipping' ? 'Shipping' : 'Goods')
                    .($invoice->deal ? ' · '.$invoice->deal->number : '')),
                'change' => Money::of(-(float) $invoice->total_base, 'USD'),
                'record' => $invoice,
            ]);
        }

        foreach ($customer->payments()->get() as $payment) {
            $isRefund = $payment->isRefund();

            $movements->push([
                'date' => $payment->paid_at ?? $payment->created_at,
                'sort' => $payment->id,
                'kind' => $isRefund ? 'withdrawal' : 'deposit',
                'title' => $payment->number,
                'detail' => trim(ucfirst((string) $payment->method)
                    .($payment->reference ? ' · '.$payment->reference : '')),
                // base_amount is already negative on a refund — the sign is the
                // record's, not something worked out again here.
                'change' => Money::of((float) $payment->base_amount, 'USD'),
                'record' => $payment,
            ]);
        }

        $movements = $movements->sortBy([['date', 'asc'], ['sort', 'asc']])->values();
        $difference = $this->balance($customer)->minus(Money::sum(Money::zero('USD'), ...$movements->pluck('change')));

        // A dinar invoice paid in dinars is paid, whatever the dollar was that day.
        if (! Pricing::isCrumb($difference)) {
            $movements->push([
                'date' => $movements->last()['date'] ?? now(),
                'kind' => 'rate',
                'title' => 'Rate difference',
                'detail' => 'Dinars were worth more or less on the day they came in',
                'change' => $difference,
                'record' => null,
            ]);
        }

        $running = 0.0;

        return $movements
            ->map(function (array $movement) use (&$running): array {
                $running += $movement['change']->toFloat();

                $movement['balance'] = Money::of($running, 'USD');

                return $movement;
            });
    }

    /**
     * What is owed, split by how long it has been owed.
     *
     * Measured from the invoice date rather than a due date, because the terms
     * here are a conversation more often than a number on a document. The
     * buckets are the ordinary ones, and their point is that the rightmost
     * column is the one that turns into a bad debt.
     *
     * @return array<string, Money>
     */
    public function ageing(Customer $customer): array
    {
        $buckets = ['current' => 0.0, '30' => 0.0, '60' => 0.0, '90' => 0.0];

        $invoices = $customer->invoices()
            ->whereNot('status', 'cancelled')
            ->with('allocations')
            ->get();

        foreach ($invoices as $invoice) {
            $outstanding = $invoice->outstandingBase()->toFloat();

            if ($outstanding <= 0.005) {
                continue;
            }

            $days = $invoice->invoice_date
                ? (int) $invoice->invoice_date->diffInDays(now())
                : 0;

            $bucket = match (true) {
                $days <= 30 => 'current',
                $days <= 60 => '30',
                $days <= 90 => '60',
                default => '90',
            };

            $buckets[$bucket] += $outstanding;
        }

        return array_map(fn (float $amount) => Money::of($amount, 'USD'), $buckets);
    }

    /**
     * The balance at the end of each of the last months.
     *
     * A running total rather than a per-month figure: the question the chart
     * answers is "is this drifting?", and only a cumulative line can show a
     * customer who settles a little later every month.
     *
     * @return Collection<int, array{month: Carbon, balance: float}>
     */
    public function balanceByMonth(Customer $customer, int $months = 12): Collection
    {
        $statement = $this->statement($customer);

        return collect(range($months - 1, 0))->map(function (int $back) use ($statement): array {
            $end = now()->subMonths($back)->endOfMonth();

            $upToNow = $statement->filter(
                fn (array $movement) => Carbon::parse($movement['date'])->lessThanOrEqualTo($end)
            );

            // Months before the account had any movement at all sit at zero;
            // `last()` returns null there, and reaching into it for a balance is
            // how the whole page fell over.
            $latest = $upToNow->last();

            return [
                'month' => $end->copy()->startOfMonth(),
                'balance' => round($latest === null ? 0.0 : $latest['balance']->toFloat(), 2),
            ];
        });
    }

    /**
     * Payments with money still spare on them, oldest first.
     *
     * The order matters: credit is used up in the order it arrived, so a
     * customer's oldest advance is the first thing spent.
     *
     * @return Collection<int, CustomerPayment>
     */
    public function paymentsWithCredit(Customer $customer): Collection
    {
        return $customer->payments()
            ->where('direction', 'in')
            ->with('allocations')
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get()
            ->filter(fn (CustomerPayment $payment) => $payment->unallocatedBase()->isPositive())
            ->values();
    }
}
