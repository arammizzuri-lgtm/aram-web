<?php

namespace App\Services\Deals;

use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\CustomerInvoiceLine;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Services\Documents\DocumentNumberGenerator;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The documents the customer actually receives.
 *
 * Two rules run through all of this:
 *
 * 1. An invoice is a copy of the order, made when it is pressed. Editing the
 *    order afterwards does not touch it: the order page says that it changed,
 *    and "Update invoice" makes the copy again under the same number and date.
 *    What the client was holding is kept as an older version.
 *
 * 2. Cost never appears, in print or in the rows behind it.
 *
 * An order has one invoice for its goods. Deliveries go on it, or on invoices of
 * their own once their price is known.
 */
class InvoiceWriter
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly PaymentWriter $payments,
    ) {}

    /**
     * All goods and the commission on one invoice, with the deliveries asked for.
     *
     * There is only one: pressed again, it is brought up to date.
     *
     * @param  list<int>  $chargeIds
     */
    public function make(Deal $deal, array $chargeIds = []): CustomerInvoice
    {
        return DB::transaction(function () use ($deal, $chargeIds) {
            $deal = Deal::locked($deal->id, self::DEAL);
            $new = self::unbilled($deal)->whereIn('id', $chargeIds);
            $invoice = $deal->invoices->where('type', 'goods')->where('status', '!=', 'cancelled')->first();

            if ($invoice === null) {
                return $this->open($deal, 'goods', PaperLines::rows($deal, true, $new));
            }

            return $new->isEmpty() && ! $this->differs($invoice) ? $invoice : $this->rewrite($invoice, $deal, $new);
        });
    }

    /**
     * Deliveries and other amounts that aren't billed yet, on an invoice of their own.
     *
     * @param  list<int>  $chargeIds
     */
    public function makeForCharges(Deal $deal, array $chargeIds): CustomerInvoice
    {
        return DB::transaction(function () use ($deal, $chargeIds) {
            $deal = Deal::locked($deal->id, self::DEAL);
            $charges = self::unbilled($deal)->whereIn('id', $chargeIds);

            // pressed twice: it is there already
            return $charges->isEmpty()
                ? $deal->invoices->where('status', '!=', 'cancelled')->first(fn (CustomerInvoice $invoice) => $invoice->lines->whereIn('deal_charge_id', $chargeIds)->isNotEmpty())
                    ?? throw new RuntimeException('There is nothing to put on an invoice')
                : $this->open($deal, match (true) {
                    $charges->contains('kind', 'delivery') => 'shipping',
                    $charges->every('kind', 'service') => 'service',
                    default => 'other',
                }, PaperLines::rows($deal, false, $charges));
        });
    }

    /** The order as it is now, on the same number. What the client was holding is kept. */
    public function update(CustomerInvoice $invoice): CustomerInvoice
    {
        return DB::transaction(function () use ($invoice) {
            $deal = Deal::locked($invoice->deal_id, self::DEAL);
            $invoice = $deal->invoices->find($invoice->id);

            return $this->differs($invoice) ? $this->rewrite($invoice, $deal, collect()) : $invoice;
        });
    }

    /**
     * Would a paper made now have other lines, quantities or amounts?
     *
     * A new photo or note doesn't count, and neither does a delivery that isn't
     * billed yet. Nor do a few tenths of a cent on invoices of the old kind.
     */
    public function differs(CustomerInvoice $invoice): bool
    {
        if ($invoice->status === 'cancelled') {
            return false;
        }

        $deal = $this->dealOf($invoice);
        $sorted = fn (iterable $lines) => collect($lines)
            ->map(fn ($line) => [trim((string) $line['description']), (float) $line['quantity'], (float) $line['line_total']])
            ->sort()->values();
        [$now, $then] = [$sorted($this->rowsFor($invoice, $deal)), $sorted($invoice->lines)];
        $same = fn (string|float $a, string|float $b) => Pricing::isCrumb(Money::of($a, $invoice->currency)->minus(Money::of($b, $invoice->currency)));

        return $invoice->currency !== $deal->sell_currency
            || $now->count() !== $then->count()
            || ! $same($this->discountFor($invoice->type, $deal)->amount, $invoice->discount)
            || $now->zip($then)->contains(fn ($pair) => $pair[0][0] !== $pair[1][0] || $pair[0][1] !== $pair[1][1] || ! $same($pair[0][2], $pair[1][2]));
    }

    /**
     * The billed deliveries whose price followed a cost that changed since.
     *
     * @return array<int, string> what was billed, by charge
     */
    public function movedCharges(CustomerInvoice $invoice): array
    {
        $deal = $this->dealOf($invoice);

        return $invoice->currency !== $deal->sell_currency ? [] : $invoice->lines->whereNotNull('deal_charge_id')
            ->filter(fn (CustomerInvoiceLine $line) => ($charge = $deal->charges->find($line->deal_charge_id)) !== null && $charge->method !== 'typed'
                && ! Pricing::isCrumb($charge->money($deal->sell_currency)->minus(Money::of($line->line_total, $deal->sell_currency))))
            ->pluck('line_total', 'deal_charge_id')->all();
    }

    /** The client has this version now: shared, printed or saved. */
    public function sent(CustomerInvoice $invoice): CustomerInvoice
    {
        $invoice->sent_at ?? $invoice->update(['sent_at' => now()]);

        return $invoice;
    }

    /** Not valid any more. The money that was on it is the client's again. */
    public function withdraw(CustomerInvoice $invoice, ?string $reason = null): CustomerInvoice
    {
        return DB::transaction(function () use ($invoice, $reason) {
            $invoice->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancellation_reason' => $reason]);
            $this->payments->freeAll($invoice)->each(fn ($payment) => $this->payments->settle($payment));

            return $invoice->refresh();
        });
    }

    /** Valid again, with the money the client has. */
    public function putBack(CustomerInvoice $invoice): CustomerInvoice
    {
        return DB::transaction(function () use ($invoice) {
            $this->mayComeBack($invoice);
            $invoice->update(['status' => 'issued', 'cancelled_at' => null, 'cancellation_reason' => null]);
            $this->payments->applyCreditTo($invoice);

            return $invoice->refresh();
        });
    }

    /** One that was deleted in the old ERP. The money that was on it may have paid another one since. */
    public function restore(CustomerInvoice $invoice): void
    {
        DB::transaction(function () use ($invoice) {
            $invoice->status === 'cancelled' || $this->mayComeBack($invoice);
            $invoice->restore();

            if ($invoice->allocations()->with('payment.allocations')->get()->contains(fn ($part) => $part->payment->unallocatedBase()->isNegative())) {
                $this->payments->freeAll($invoice);
                $this->payments->applyCreditTo($invoice->fresh());
            }
        });
    }

    private function mayComeBack(CustomerInvoice $invoice): void
    {
        if (($other = $this->tookItsPlace($invoice)) !== null) {
            throw new RuntimeException("Invoice {$other->number} has this now. Withdraw that one first");
        }
    }

    /** Another invoice of the order that has the goods, or a delivery, of this withdrawn one by now. */
    public function tookItsPlace(CustomerInvoice $invoice): ?CustomerInvoice
    {
        $charges = $invoice->lines()->whereNotNull('deal_charge_id')->pluck('deal_charge_id');

        return CustomerInvoice::query()->where('deal_id', $invoice->deal_id)->whereKeyNot($invoice->id)->whereNot('status', 'cancelled')
            ->where(fn (Builder $other) => $other->whereHas('lines', fn (Builder $line) => $line->whereIn('deal_charge_id', $charges))
                ->when($invoice->type === 'goods', fn (Builder $other) => $other->orWhere('type', 'goods')))
            ->first();
    }

    /** What this invoice would come to if it were written again now. */
    public function totalNow(CustomerInvoice $invoice): Money
    {
        $deal = $this->dealOf($invoice);
        $rows = $this->rowsFor($invoice, $deal);

        return Money::sum(Money::zero($deal->sell_currency), ...array_map(fn (array $row) => Money::of($row['line_total'], $deal->sell_currency), $rows))
            ->minus($this->discountFor($invoice->type, $deal));
    }

    /** @return Collection<int, DealCharge> what the client pays beside the items and has no invoice for yet */
    public static function unbilled(Deal $deal): Collection
    {
        $deal->loadMissing(['charges.consignment', 'invoices.lines']);
        $billed = $deal->invoices->where('status', '!=', 'cancelled')->flatMap->lines->pluck('deal_charge_id')->filter();

        return $deal->charges->whereNotIn('id', $billed)->filter(fn (DealCharge $charge) => (float) $charge->amount !== 0.0)->values();
    }

    // ------------------------------------------------- for the pages of the old look

    /**
     * Bill the goods.
     *
     * Refuses a second goods invoice for the same deal: there, that is almost
     * always a mistake, and the customer would end up owing twice for one order.
     */
    public function issueGoods(Deal $deal, ?string $dueDate = null): CustomerInvoice
    {
        if ($deal->invoices()->where('type', 'goods')->whereNot('status', 'cancelled')->exists()) {
            throw new RuntimeException('This deal already has a goods invoice. Cancel it first if it needs replacing.');
        }

        $invoice = $this->make($deal);
        $dueDate === null || $invoice->update(['due_date' => $dueDate]);

        return $invoice;
    }

    /** Bill the shipping: what it cost you, or your own figure. */
    public function issueShipping(Deal $deal, float|string|null $amount = null, ?string $dueDate = null): CustomerInvoice
    {
        return DB::transaction(function () use ($deal, $amount, $dueDate) {
            $deal = Deal::locked($deal->id, [...self::DEAL, 'consignments']);
            $amount = $amount === null
                ? $deal->toSellCurrency(Money::of($deal->consignments->sum(fn (Consignment $c) => (float) $c->pivot->freight_share_base), 'USD'))
                : Money::of($amount, $deal->sell_currency);

            if ($amount->isZero()) {
                throw new RuntimeException('No freight has been recorded against this deal yet.');
            }

            $delivery = $deal->consignments->count() === 1 ? $deal->consignments->first()->id : null;
            $charge = $delivery === null ? null : self::unbilled($deal)->firstWhere('consignment_id', $delivery);
            $charge ??= new DealCharge(['deal_id' => $deal->id, 'kind' => 'delivery', 'consignment_id' => $delivery, 'label' => 'Shipping & delivery', 'label_ku' => 'گەیاندن']);
            $charge->fill(['method' => 'typed', 'method_value' => null, 'amount' => $amount->amount, 'amount_base' => $deal->toBase($amount)->amount])->save();

            $invoice = $this->makeForCharges($deal, [$charge->id]);
            $dueDate === null || $invoice->update(['due_date' => $dueDate]);
            $invoice->lines()->update(['specification' => $deal->consignments->pluck('tracking_number')->filter()->map(fn (string $n) => "Tracking {$n}")->implode(', ') ?: null]);

            return $invoice->refresh();
        });
    }

    /**
     * Withdraw an invoice nobody paid on.
     *
     * The document stays, marked cancelled and with a reason. Deleting it would
     * leave a gap in the numbering and no account of why — and the customer
     * still has their copy either way.
     */
    public function cancel(CustomerInvoice $invoice, ?string $reason = null): CustomerInvoice
    {
        if ($invoice->allocations()->exists()) {
            throw new RuntimeException('Money has been matched to this invoice. Unmatch the payment first.');
        }

        return $this->withdraw($invoice, $reason);
    }

    // --------------------------------------------------------------- helpers

    /** What a paper is made from. */
    private const DEAL = ['lines', 'charges.consignment.lines', 'adjustments', 'purchases.lines', 'customer', 'invoices.lines'];

    /** The order of this invoice with all of that, however much of it was read before. */
    private function dealOf(CustomerInvoice $invoice): Deal
    {
        return $invoice->loadMissing(['deal', 'lines'])->deal->loadMissing(self::DEAL);
    }

    /** @param list<array<string, mixed>> $rows */
    private function open(Deal $deal, string $type, array $rows): CustomerInvoice
    {
        if ($rows === []) {
            throw new RuntimeException('There is nothing to put on an invoice');
        }

        $invoice = CustomerInvoice::create([
            'deal_id' => $deal->id,
            'customer_id' => $deal->customer_id,
            'number' => $this->numbers->next('customer_invoice'),
            'type' => $type,
            'status' => 'issued',
            'currency' => $deal->sell_currency,
            'invoice_date' => Kurdistan::today(),
            // Taken from the customer, so printing never asks a question.
            'language' => $deal->customer?->document_language ?? 'en',
            'issued_at' => now(),
            'created_by' => auth()->id(),
        ]);

        return $this->fill($invoice, $deal, $rows);
    }

    /** @param Collection<int, DealCharge> $new deliveries that go on it from now on */
    private function rewrite(CustomerInvoice $invoice, Deal $deal, Collection $new): CustomerInvoice
    {
        $rows = $this->rowsFor($invoice, $deal, $new);

        if ($rows === []) {
            return $this->withdraw($invoice, 'Nothing left on it');
        }

        if ($invoice->sent_at !== null || $invoice->version > 1) {
            $invoice->versions()->create([
                'version' => $invoice->version,
                'total' => $invoice->total,
                'snapshot' => ['invoice' => $invoice->withoutRelations()->attributesToArray(), 'lines' => $invoice->lines->map->attributesToArray()->all()],
            ]);
            $invoice->update(['version' => $invoice->version + 1, 'updated_on' => Kurdistan::today(), 'sent_at' => null]);
        }

        if ($invoice->currency !== $deal->sell_currency) {
            $this->payments->freeAll($invoice);
        }

        $invoice->lines()->delete();

        return $this->fill($invoice, $deal, $rows);
    }

    /** @param list<array<string, mixed>> $rows */
    private function fill(CustomerInvoice $invoice, Deal $deal, array $rows): CustomerInvoice
    {
        $currency = $deal->sell_currency;
        $subtotal = Money::of(array_reduce($rows, fn (string $sum, array $row) => bcadd($sum, $row['line_total'], Money::SCALE), '0'), $currency);
        $discount = $this->discountFor($invoice->type, $deal);
        $total = $subtotal->minus($discount);

        $invoice->lines()->createMany(array_map(fn (array $row, int $i) => $row + ['display_order' => $i], $rows, array_keys($rows)));
        $invoice->update([
            'customer_id' => $deal->customer_id,
            'currency' => $currency,
            'exchange_rate' => $deal->rateFor($currency),
            'subtotal' => $subtotal->amount,
            'discount' => $discount->amount,
            'total' => $total->amount,
            'total_base' => $deal->toBase($total)->amount,
        ]);

        /*
         * Credit the customer is already holding goes against this the moment it
         * exists: leaving it aside while sending them a bill for the full amount
         * is a conversation nobody wants to have.
         */
        $this->payments->rematch($invoice);

        return $invoice->refresh()->load('lines');
    }

    /** Off the goods only: taking it off the delivery as well would give it away twice. */
    private function discountFor(string $type, Deal $deal): Money
    {
        return $type === 'goods' ? $deal->computeDiscounts()->customer() : Money::zero($deal->sell_currency);
    }

    /**
     * @param  ?Collection<int, DealCharge>  $new
     * @return list<array<string, mixed>> the lines this invoice would have if it were made now
     */
    private function rowsFor(CustomerInvoice $invoice, Deal $deal, ?Collection $new = null): array
    {
        $on = $invoice->lines->pluck('deal_charge_id')->filter()->concat($new?->pluck('id') ?? []);

        return PaperLines::rows($deal, $invoice->type === 'goods', $deal->charges->whereIn('id', $on));
    }
}
