<?php

namespace App\Services\Deals;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Deal;
use App\Services\Currency\LastRate;
use App\Services\Customers\CustomerAccount;
use App\Services\Documents\DocumentNumberGenerator;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Money in from customers, and matching it to what they owe.
 *
 * Money belongs to the *customer*, not to an invoice. It is recorded the moment
 * it arrives and matched afterwards — so an advance taken before the order
 * exists has somewhere to sit, and nothing is ever stuck waiting on bookkeeping.
 *
 * An invoice is settled in its own currency. A million dinars pays a million
 * dinars, whatever the dollar does that week; what the difference was worth is
 * profit or loss, never a debt of the customer. So a match keeps two numbers:
 * `amount`, what it settles in the invoice's currency, and `base_amount`, what
 * the money for it was worth in dollars on the day it came in.
 */
class PaymentWriter
{
    public const METHODS = ['cash' => 'Cash', 'exchange' => 'Exchange office', 'bank' => 'Bank transfer', 'other' => 'Other'];

    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly CustomerAccount $accounts,
        private readonly LastRate $lastRate,
    ) {}

    /**
     * Record money arriving.
     *
     * With `settle` it goes to the invoices at once: those of `dealId` first,
     * then the oldest. `paysAll` lets it close an invoice that is a few cents
     * more or less, because people pay round numbers.
     */
    public function receive(
        Customer $customer,
        float|string $amount,
        string $currency,
        ?float $exchangeRate = null,
        ?string $paidAt = null,
        string $method = 'cash',
        ?string $reference = null,
        ?string $notes = null,
        string $direction = 'in',
        ?int $dealId = null,
        bool $settle = false,
        bool $paysAll = false,
    ): CustomerPayment {
        return DB::transaction(function () use ($customer, $amount, $currency, $exchangeRate, $paidAt, $method, $reference, $notes, $direction, $dealId, $settle, $paysAll) {
            $money = Money::of($amount, $currency);
            $rate = $this->rateFor($currency, $exchangeRate);

            $payment = CustomerPayment::create([
                'customer_id' => $customer->id,
                'number' => $this->numbers->next('customer_payment'),
                'amount' => $money->amount,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'base_amount' => $this->toBase($money, $rate)->amount,
                'direction' => $direction,
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt ?? today(),
                'notes' => $notes,
                'recorded_by' => auth()->id(),
                'deal_id' => $dealId,
            ])->refresh();

            return match (true) {
                $paysAll => $this->paysAll($payment),
                $settle => $this->settle($payment),
                default => $payment,
            };
        });
    }

    /**
     * Money going back out to a customer.
     *
     * Stored in the same table with a negative base amount, so one running
     * balance covers both directions. Two ledgers that must agree with each
     * other is two chances to disagree.
     */
    public function refund(
        Customer $customer,
        float|string $amount,
        string $currency,
        ?float $exchangeRate = null,
        ?string $paidAt = null,
        ?string $notes = null,
        string $method = 'cash',
        ?string $reference = null,
        ?int $dealId = null,
    ): CustomerPayment {
        return $this->receive(
            $customer, Money::of($amount, $currency)->negated()->amount, $currency, $exchangeRate, $paidAt,
            method: $method, reference: $reference, notes: $notes, direction: 'refund', dealId: $dealId,
        );
    }

    /**
     * Correct a payment that has already been recorded.
     *
     * The base amount is worked out again, because it comes from the amount, the
     * currency and the rate. The amount is taken as a magnitude and the direction
     * decides its sign. When the money itself changed it is matched again, first
     * to the invoices it paid before; meant for another order, it starts afresh.
     *
     * @param  array<string, mixed>  $data
     */
    public function amend(CustomerPayment $payment, array $data): CustomerPayment
    {
        return DB::transaction(function () use ($payment, $data) {
            $currency = $data['currency'] ?? $payment->currency;
            $rate = $this->rateFor($currency, $this->rate(
                $data['exchange_rate'] ?? ($currency === $payment->currency ? $payment->exchange_rate : null),
            ));
            $money = Money::of(abs((float) ($data['amount'] ?? $payment->amount)), $currency);

            if (($data['direction'] ?? $payment->direction) === 'refund') {
                $money = $money->negated();
            }

            $payment->update([
                ...$data,
                'currency' => $currency,
                'exchange_rate' => $rate,
                'amount' => $money->amount,
                'base_amount' => $this->toBase($money, $rate)->amount,
            ]);

            if ($payment->wasChanged('deal_id')) {
                $payment->allocations()->get()->each(fn (CustomerPaymentAllocation $allocation) => $this->unallocate($allocation));
                $this->settle($payment->fresh());
            } elseif ($payment->wasChanged(['customer_id', 'amount', 'currency', 'exchange_rate', 'direction'])) {
                $this->matchAgain($payment->refresh());
            }

            return $payment->refresh();
        });
    }

    /** Back from the deleted ones, on the invoices it paid. What another payment paid there since goes back to credit. */
    public function restore(CustomerPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $payment->restore();
            $payment->allocations()->with('invoice')->get()->each(fn (CustomerPaymentAllocation $part) => $this->rematch($part->invoice));
        });
    }

    /** One of METHODS; one old page called a bank transfer "transfer". */
    public static function method(?string $saved): string
    {
        return $saved === 'transfer' ? 'bank' : (isset(self::METHODS[$saved]) ? $saved : 'cash');
    }

    /**
     * A rate of zero, or an empty box where the form hid the field because the
     * payment was in dollars, means "no rate" rather than a rate of nothing.
     */
    public function rate(mixed $value): ?float
    {
        return ((float) $value) ?: null;
    }

    // -------------------------------------------------------------- matching

    /** Put what is left of a payment on the invoices: its own order first, then the oldest. The rest is credit. */
    public function settle(CustomerPayment $payment): CustomerPayment
    {
        return DB::transaction(function () use ($payment) {
            foreach ($this->plan($payment)['matches'] as $match) {
                $this->match($payment, $match['invoice'], $match['amount'], $match['worth'], suggested: true);
            }

            return $payment->fresh()->load('allocations');
        });
    }

    /**
     * What is missing (minus) or too much (plus), in dollars, when it is so
     * little that "This pays all of it" makes sense. Works before the payment is
     * saved too, so the pop-up can ask.
     */
    public function gap(CustomerPayment $payment): ?Money
    {
        ['matches' => $matches, 'over' => $over] = $this->plan($payment);
        $last = end($matches) ?: null;
        $invoice = $last['invoice'] ?? $payment->allocations->sortBy('id')->last()?->invoice()->with('allocations')->first();

        if ($invoice === null || $payment->isRefund()) {
            return null;
        }

        $rates = $this->ratesBetween($payment, $invoice);
        $missing = $last === null ? $invoice->left() : $invoice->left()->minus($last['amount']);
        $gap = $over->through('USD', $rates)->minus($missing->through('USD', $rates));
        $size = $gap->absolute()->toFloat();
        $whole = max((float) $payment->base_amount, Money::of($invoice->total, $invoice->currency)->through('USD', $rates)->toFloat());

        return $size > 0 && $size < 5 && $size < $whole / 100 ? $gap : null;
    }

    /** The last invoice it reaches is done, and all of the money is used. The little difference is profit or loss. */
    public function paysAll(CustomerPayment $payment): CustomerPayment
    {
        return DB::transaction(function () use ($payment) {
            $payment = $this->settle($payment);

            if ($this->gap($payment) !== null) {
                $last = $payment->allocations->sortBy('id')->last();
                $invoice = $last->invoice()->with('allocations')->firstOrFail();

                $last->update([
                    'amount' => Money::of($last->amount, $invoice->currency)->plus($invoice->left())->amount,
                    'base_amount' => Money::of($last->base_amount, 'USD')->plus($payment->unallocatedBase())->amount,
                ]);
                $this->refreshInvoice($invoice->fresh());
            }

            return $payment->fresh()->load('allocations');
        });
    }

    /**
     * Which invoices this payment probably covers, and with how much of it.
     *
     * @return array<int, Money> invoice id => what the money for it is worth in USD
     */
    public function suggestAllocation(CustomerPayment $payment): array
    {
        return collect($this->plan($payment)['matches'])->mapWithKeys(fn (array $match) => [$match['invoice']->id => $match['worth']])->all();
    }

    /**
     * Match money to invoices by hand.
     *
     * Refuses to allocate more than the payment holds or more than an invoice
     * is owed. Over-allocation is not a rounding nuisance — it makes a customer
     * look paid up on money that was never received, which is the one error in
     * this system that costs you real cash.
     *
     * @param  array<int, float|string>  $allocations  invoice id => what the money is worth in USD
     */
    public function allocate(CustomerPayment $payment, array $allocations, bool $wasSuggested = false): CustomerPayment
    {
        return DB::transaction(function () use ($payment, $allocations, $wasSuggested) {
            foreach ($allocations as $invoiceId => $typed) {
                $worth = Money::of($typed, 'USD');

                if (! $worth->isPositive()) {
                    continue;
                }

                $invoice = CustomerInvoice::query()->with('allocations')->findOrFail($invoiceId);

                if ($invoice->customer_id !== $payment->customer_id) {
                    throw new RuntimeException("Invoice {$invoice->number} belongs to another customer.");
                }

                if ($invoice->status === 'cancelled') {
                    throw new RuntimeException("Invoice {$invoice->number} has been cancelled.");
                }

                $left = $invoice->left();
                $amount = $worth->through($invoice->currency, $this->ratesBetween($payment, $invoice));

                if (Pricing::isCrumb($left->minus($amount))) {
                    $amount = $left;
                }

                if ($amount->isGreaterThan($left)) {
                    throw new RuntimeException(sprintf('Invoice %s only has %s outstanding.', $invoice->number, $left->display()));
                }

                $available = $payment->fresh()->load('allocations')->unallocatedBase();

                if ($worth->minus($available)->toFloat() >= 0.01) {
                    throw new RuntimeException(sprintf('This payment only has %s left to match.', $available->display()));
                }

                $this->match($payment, $invoice, $amount, $worth->isGreaterThan($available) ? $available : $worth, $wasSuggested);
            }

            return $payment->fresh()->load('allocations');
        });
    }

    /** Accept the suggestion wholesale — the one-click path. */
    public function autoAllocate(CustomerPayment $payment): CustomerPayment
    {
        return $this->settle($payment);
    }

    /**
     * Spend a customer's spare credit on an invoice.
     *
     * The four dollars left over after a payment cleared three invoices is not
     * worth a decision, and asking for one every time is how it ends up
     * forgotten on an account for a year. So it carries forward on its own: money
     * given for this order first, then the oldest. A deposit for another order
     * that has no invoice yet is left alone.
     *
     * Nothing here is irreversible: every allocation it makes can be undone
     * from the payment it came from.
     */
    public function applyCreditTo(CustomerInvoice $invoice): Money
    {
        $customer = $invoice->loadMissing('customer')->customer;
        $applied = Money::zero('USD');

        if ($customer === null || $invoice->status === 'cancelled') {
            return $applied;
        }

        $credit = $this->accounts->free($customer)
            ->reject(fn (array $row) => $row['payment']->deal_id !== $invoice->deal_id && $this->waitsForItsOrder($row['payment']))
            ->sortBy(fn (array $row) => $row['payment']->deal_id === $invoice->deal_id && $invoice->deal_id !== null ? 0 : 1);

        foreach ($credit as ['payment' => $payment, 'left' => $left]) {
            $match = $this->settleOne($payment, $invoice->fresh()->load('allocations'), $left);

            if ($match === null) {
                break;
            }

            $this->match($payment, $match['invoice'], $match['amount'], $match['worth'], suggested: true);
            $applied = $applied->plus($match['worth']);
        }

        return $applied;
    }

    /** The total of an invoice changed: too much money on it goes back to credit, too little takes from the credit. */
    public function rematch(CustomerInvoice $invoice): void
    {
        $invoice = $invoice->fresh()->load('allocations');
        $over = $invoice->left()->negated();

        foreach ($invoice->allocations->sortByDesc('id') as $allocation) {
            if (! $over->isPositive()) {
                break;
            }

            $amount = Money::of($allocation->amount, $invoice->currency);
            $off = $amount->isGreaterThan($over) ? $over : $amount;
            $over = $over->minus($off);

            if ($off->equals($amount)) {
                $allocation->delete();
            } else {
                $allocation->update([
                    'amount' => $amount->minus($off)->amount,
                    'base_amount' => Money::of(bcdiv(bcmul($allocation->base_amount, $amount->minus($off)->amount, 8), $amount->amount, 8), 'USD')->amount,
                ]);
            }
        }

        $this->refreshInvoice($invoice->fresh());
        $this->applyCreditTo($invoice->fresh());
    }

    /**
     * Detach money from an invoice, returning it to the customer's credit.
     *
     * Nothing is lost when this happens — the payment is still recorded, it
     * simply stops being pointed at that invoice.
     */
    public function unallocate(CustomerPaymentAllocation $allocation): void
    {
        $invoice = $allocation->loadMissing('invoice')->invoice;

        $allocation->delete();

        if ($invoice) {
            $this->refreshInvoice($invoice->fresh());
        }
    }

    /**
     * Take all money off an invoice.
     *
     * @return Collection<int, CustomerPayment> the payments it came from
     */
    public function freeAll(CustomerInvoice $invoice): Collection
    {
        // also of payments in the trash: they must not come back on an invoice that is gone
        $matches = $invoice->allocations()->withoutGlobalScopes()->get();
        CustomerPaymentAllocation::query()->withoutGlobalScopes()->whereKey($matches->modelKeys())->delete();
        $this->refreshInvoice($invoice->fresh());

        return CustomerPayment::query()->with('allocations')->findMany($matches->pluck('customer_payment_id'));
    }

    // --------------------------------------------------------------- helpers

    /**
     * What a payment would settle, and what would be left of it.
     *
     * @return array{matches: list<array{invoice: CustomerInvoice, amount: Money, worth: Money}>, over: Money}
     */
    private function plan(CustomerPayment $payment): array
    {
        $left = $payment->isRefund() ? Money::zero($payment->currency) : $this->accounts->freeOf($payment);
        $matches = [];

        if ($left->isPositive()) {
            [$unused, $worth] = [$payment->left(), $payment->unallocatedBase()];

            foreach ($this->invoicesFor($payment) as $invoice) {
                $match = $this->settleOne($payment, $invoice, $left, $unused, $worth);

                if ($match === null) {
                    continue;
                }

                $matches[] = $match;
                $left = $left->minus($match['used']);
                $left = Pricing::isCrumb($left) ? Money::zero($left->currency) : $left;
                [$unused, $worth] = [$unused->minus($match['used']), $worth->minus($match['worth'])];
            }
        }

        return ['matches' => $matches, 'over' => $left];
    }

    /**
     * @param  Money  $left  what may be used of the payment
     * @param  ?Money  $unused  all that is unused of it, and what that is worth in dollars
     * @return ?array{invoice: CustomerInvoice, amount: Money, used: Money, worth: Money} null when there is nothing to settle or to settle it with
     */
    private function settleOne(CustomerPayment $payment, CustomerInvoice $invoice, Money $left, ?Money $unused = null, ?Money $worth = null): ?array
    {
        $needed = $invoice->left();

        if (! $needed->isPositive() || ! $left->isPositive()) {
            return null;
        }

        $rates = $this->ratesBetween($payment, $invoice);
        $can = $left->through($invoice->currency, $rates);
        $covers = ! $needed->minus($can)->isPositive() || Pricing::isCrumb($needed->minus($can));
        $used = $covers ? $needed->through($left->currency, $rates) : $left;

        if ($used->isGreaterThan($left) || Pricing::isCrumb($left->minus($used))) {
            $used = $left;
        }

        return [
            'invoice' => $invoice,
            'amount' => $covers ? $needed : $can,
            'used' => $used,
            // the last of it takes along what rounding left behind
            'worth' => $used->equals($unused ?? $payment->left()) ? $worth ?? $payment->unallocatedBase() : $used->through('USD', $rates),
        ];
    }

    private function match(CustomerPayment $payment, CustomerInvoice $invoice, Money $amount, Money $worth, bool $suggested): void
    {
        // one row for a payment and an invoice: the second time is a top-up
        $row = CustomerPaymentAllocation::query()->firstOrNew(
            ['customer_payment_id' => $payment->id, 'customer_invoice_id' => $invoice->id],
            ['amount' => 0, 'base_amount' => 0, 'was_suggested' => $suggested],
        );
        $row->fill([
            'amount' => $amount->plus(Money::of($row->amount, $amount->currency))->amount,
            'base_amount' => $worth->plus(Money::of($row->base_amount, 'USD'))->amount,
        ])->save();

        $this->refreshInvoice($invoice->fresh());
    }

    /** After a correction: back to the invoices it paid, then to the others. */
    public function matchAgain(CustomerPayment $payment): void
    {
        $before = CustomerPaymentAllocation::query()->where('customer_payment_id', $payment->id)->orderBy('id')->get();
        $before->each(fn (CustomerPaymentAllocation $allocation) => $this->unallocate($allocation));

        foreach ($before as $allocation) {
            $payment = $payment->fresh()->load('allocations');
            $invoice = CustomerInvoice::query()->with('allocations')->find($allocation->customer_invoice_id);

            if ($invoice !== null && $invoice->customer_id === $payment->customer_id && ! $payment->isRefund()) {
                $match = $this->settleOne($payment, $invoice, $this->accounts->freeOf($payment));
                $match === null || $this->match($payment, $invoice, $match['amount'], $match['worth'], (bool) $allocation->was_suggested);
            }
        }

        if ($before->isNotEmpty()) {
            $this->settle($payment->fresh());
        }
    }

    /**
     * The open invoices, in the order money is meant for them.
     *
     * @return Collection<int, CustomerInvoice>
     */
    private function invoicesFor(CustomerPayment $payment): Collection
    {
        if ($this->waitsForItsOrder($payment)) {
            return collect();
        }

        return CustomerInvoice::query()
            ->where('customer_id', $payment->customer_id)
            ->whereNot('status', 'cancelled')
            ->with('allocations')
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->get()
            ->sortBy(fn (CustomerInvoice $invoice) => $payment->deal_id !== null && $invoice->deal_id === $payment->deal_id ? 0 : 1)
            ->values();
    }

    /** A deposit for an order without an invoice stays where it is until there is one. */
    private function waitsForItsOrder(CustomerPayment $payment): bool
    {
        return $payment->deal_id !== null && Deal::query()
            ->whereKey($payment->deal_id)
            ->whereNotIn('status', ['cancelled', 'closed'])
            ->whereDoesntHave('invoices', fn ($invoices) => $invoices->whereNot('status', 'cancelled'))
            ->exists();
    }

    private function refreshInvoice(CustomerInvoice $invoice): void
    {
        $invoice->load('allocations');

        $invoice->update(['amount_paid' => $invoice->allocations->sum('amount')] + ($invoice->status === 'cancelled' ? [] : [
            'status' => $invoice->isPaid() ? 'paid' : 'issued',
        ]));
    }

    /** Dinars always keep a rate: the invoice may not need it, the profit does. */
    private function rateFor(string $currency, ?float $typed): string|float|null
    {
        return $typed ?: ($currency === 'USD' ? null : $this->lastRate->of($currency));
    }

    /**
     * Units for one dollar, for the two currencies of a match.
     *
     * Dollars for a dinar invoice go by the rate typed with the payment, else by
     * the rate of the invoice.
     *
     * @return array<string, string>
     */
    private function ratesBetween(CustomerPayment $payment, CustomerInvoice $invoice): array
    {
        $rate = fn (mixed ...$candidates) => (string) (collect($candidates)->first(fn ($rate) => (float) $rate > 0) ?? 1);

        return [
            $invoice->currency => $rate($payment->exchange_rate, $invoice->exchange_rate),
            $payment->currency => $rate($payment->exchange_rate),
        ];
    }

    private function toBase(Money $money, string|float|null $rate): Money
    {
        return $money->through('USD', [$money->currency => $rate ?: 1]);
    }
}
