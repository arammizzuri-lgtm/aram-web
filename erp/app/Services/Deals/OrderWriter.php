<?php

namespace App\Services\Deals;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\PurchaseCost;
use App\Models\Supplier;
use App\Services\Currency\LastRate;
use App\Services\Documents\DocumentNumberGenerator;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Everything the order page can change on an order.
 *
 * The page saves box by box. So every method changes only the boxes it is given,
 * on the order as it is at that moment, and brings the figures back in step.
 * Numbers come as they were typed.
 */
class OrderWriter
{
    /** How reopen knows an invoice that went with the order from one that was cancelled before. */
    private const CANCELLED = 'Order cancelled';

    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly LastRate $lastRate,
        private readonly DealWriter $deals,
        private readonly ConsignmentWriter $deliveries,
        private readonly InvoiceWriter $invoices,
        private readonly PaymentWriter $payments,
        private readonly SupplierPaymentWriter $supplierPayments,
    ) {}

    // -------------------------------------------------------------- the order

    /** A client is enough. */
    public function create(Customer $customer, array $data = []): Deal
    {
        return DB::transaction(fn () => $this->save(Deal::create([
            'number' => $this->numbers->next('deal'),
            'customer_id' => $customer->id,
            'status' => 'draft',
            'deal_date' => Kurdistan::today(),
            'sell_currency' => $customer->default_currency === 'IQD' ? 'IQD' : 'USD',
            'rmb_usd_rate' => $this->lastRate->of('CNY'),
            'iqd_usd_rate' => $this->lastRate->of('IQD'),
            'created_by' => auth()->id(),
        ]), $data));
    }

    /**
     * Boxes: customer_id, deal_date, rmb_usd_rate, iqd_usd_rate, sell_currency,
     * commission ("7.5%" or "65"), commission_hidden, discount ("10%" or "100"),
     * internal_notes, customer_notes.
     *
     * @param  array<string, mixed>  $fields
     */
    public function save(Deal $deal, array $fields): Deal
    {
        return DB::transaction(function () use ($deal, $fields) {
            $deal = Deal::locked($deal->id, ['lines', 'charges', 'invoices.lines', 'quotations.lines']);

            foreach (['rmb_usd_rate', 'iqd_usd_rate'] as $rate) {
                if (array_key_exists($rate, $fields)) {
                    $deal->$rate = (float) ($typed = Typed::amount($fields[$rate])) ? $typed : null;
                }
            }

            if (isset($fields['sell_currency'])) {
                $this->changeCurrency($deal, $fields['sell_currency']);
            }

            if ($deal->isDirty()) {
                $this->followThePercent($deal);
            }

            foreach ($fields as $box => $typed) {
                $deal->fill(match ($box) {
                    'deal_date' => ['deal_date' => filled($typed) ? CarbonImmutable::parse($typed) : Kurdistan::today()],
                    'commission' => self::commission($typed, $deal->sell_currency),
                    'commission_hidden' => ['commission_hidden' => (bool) $typed],
                    'discount' => self::discount($typed),
                    'internal_notes', 'customer_notes' => [$box => trim((string) $typed) ?: null],
                    default => [],
                });
            }

            $deal->save();

            if (isset($fields['customer_id']) && (int) $fields['customer_id'] !== $deal->customer_id) {
                $this->moveToClient($deal, (int) $fields['customer_id']);
            }

            return $this->deals->sync($deal);
        });
    }

    /**
     * What is typed at one supplier of the order: `discount` ("10%" or "100"), and `inside_china`, what
     * their delivery inside China costs, in `currency` (sync() works out its dollars). An emptied box takes it away.
     *
     * @param  array<string, mixed>  $fields
     */
    public function savePurchase(DealPurchase $purchase, array $fields): void
    {
        DB::transaction(function () use ($purchase, $fields) {
            $deal = Deal::locked($purchase->deal_id);

            if (array_key_exists('discount', $fields)) {
                [$number, $percent] = [Typed::amount($fields['discount']), self::isPercent($fields['discount'])];
                $purchase->update(['discount_percent' => $percent ? $number : 0, 'discount_amount' => $percent ? 0 : $number ?? 0]);
            }
            if (array_key_exists('inside_china', $fields)) {
                $cost = $purchase->costs()->firstOrNew(['description' => PurchaseCost::INSIDE_CHINA]);
                (float) ($amount = Typed::amount($fields['inside_china']))
                    ? $cost->fill(['amount' => $amount, 'currency' => $fields['currency'], 'base_amount' => 0])->save()
                    : $cost->delete();
            }

            $this->deals->sync($deal);
        });
    }

    /** Done with. It leaves the open orders, and its profit is final. */
    public function finish(Deal $deal): Deal
    {
        $deal->update(['closed_at' => now(), 'status' => 'closed']);

        return $deal;
    }

    /**
     * It does not happen. What the client paid is their credit, and what was
     * spent stays counted, less what the suppliers gave back.
     *
     * @param  array<int, array{amount: string, worth?: ?string}>  $moneyBack  purchase id => what came back, and in dollars
     */
    public function cancel(Deal $deal, array $moneyBack = []): Deal
    {
        return DB::transaction(function () use ($deal, $moneyBack) {
            $deal = Deal::locked($deal->id, ['invoices', 'purchases']);
            $deal->update(['status' => 'cancelled']);

            $deal->invoices->where('status', '!=', 'cancelled')
                ->each(fn (CustomerInvoice $invoice) => $this->invoices->withdraw($invoice, self::CANCELLED));

            foreach ($moneyBack as $purchaseId => $back) {
                if ((float) ($amount = Typed::amount($back['amount']))) {
                    $worth = Typed::amount($back['worth'] ?? null);
                    $this->supplierPayments->record($deal->purchases->findOrFail($purchaseId), "-{$amount}",
                        actualCostBase: $worth === null ? null : "-{$worth}", paidAt: Kurdistan::today()->toDateString());
                }
            }

            return $deal->refresh();
        });
    }

    /** After finish or cancel: open again, with the invoices it had. */
    public function reopen(Deal $deal): Deal
    {
        return DB::transaction(function () use ($deal) {
            $deal = Deal::locked($deal->id, ['invoices', 'lines.consignment', 'purchases', 'quotations']);
            $deal->update(['closed_at' => null, 'status' => self::statusOf($deal)]);

            $deal->invoices->where('status', 'cancelled')->where('cancellation_reason', self::CANCELLED)
                ->reject(fn (CustomerInvoice $invoice) => $this->invoices->tookItsPlace($invoice) !== null)
                ->each(fn (CustomerInvoice $invoice) => $this->invoices->putBack($invoice));

            return $deal->refresh();
        });
    }

    // -------------------------------------------------------------- the items

    /** An empty item, or one with what is known. It takes the % of the one before. */
    public function add(Deal $deal, array $fields = []): DealLine
    {
        return DB::transaction(function () use ($deal, $fields) {
            $deal = Deal::locked($deal->id, ['lines']);
            $percent = $deal->lines->last()?->markup_percent;

            return $this->fill($deal, new DealLine([
                'deal_id' => $deal->id, 'description' => '', 'quantity' => 1, 'unit' => 'pcs',
                'unit_cost' => 0, 'cost_currency' => 'CNY', 'unit_price' => 0,
                'markup_percent' => $percent, 'pricing_method' => $percent === null ? 'manual' : 'markup',
                'display_order' => ($deal->lines->max('display_order') ?? -1) + 1,
            ]), $fields);
        });
    }

    /**
     * Boxes: the fields of the item, `supplier` for a typed name, and photo_path.
     *
     * @param  array<string, mixed>  $fields
     */
    public function saveItem(DealLine $line, array $fields): DealLine
    {
        return DB::transaction(function () use ($line, $fields) {
            $deal = Deal::locked($line->deal_id, ['lines', 'invoices.lines', 'quotations.lines']);

            return $this->fill($deal, $deal->lines->findOrFail($line->id), $fields);
        });
    }

    /** Some of it goes another way. On the client's paper it stays one line. */
    public function split(DealLine $line, string $quantity): DealLine
    {
        return DB::transaction(function () use ($line, $quantity) {
            $deal = Deal::locked($line->deal_id, ['lines']);
            $line = $deal->lines->findOrFail($line->id);
            $part = (string) Typed::amount($quantity);

            if (! (float) $part || bccomp($part, $line->quantity, 4) >= 0) {
                throw new InvalidArgumentException('Type less than '.Typed::shown($line->quantity));
            }

            $line->update(['quantity' => bcsub($line->quantity, $part, 4)]);
            $new = $line->replicate()->fill(['quantity' => $part, 'split_from_id' => $line->root()]);
            $new->save();
            $this->deals->sync($deal);

            return $new->fresh();
        });
    }

    /** Back to the part it is most like: the same supplier, the same cost, the same delivery. When several are, the first of them. */
    public function join(DealLine $part): DealLine
    {
        return DB::transaction(function () use ($part) {
            $deal = Deal::locked($part->deal_id, ['lines']);
            $part = $deal->lines->findOrFail($part->id);
            $whole = $deal->lines->filter(fn (DealLine $line) => $line->root() === $part->root() && ! $line->is($part))
                ->sortByDesc(fn (DealLine $line) => [$line->supplier_id === $part->supplier_id,
                    [$line->unit_cost, $line->cost_currency] === [$part->unit_cost, $part->cost_currency], $line->consignment_id === $part->consignment_id])->first()
                ?? throw new InvalidArgumentException('There is nothing to join it with');

            $whole->update(['quantity' => bcadd($whole->quantity, $part->quantity, 4)]);
            DealAdjustment::query()->where('deal_line_id', $part->id)->update(['deal_line_id' => $whole->id]);
            DealLine::withTrashed()->where('resent_for_id', $part->id)->update(['resent_for_id' => $whole->id]);
            $part->forceDelete();
            $this->deliveries->settleOrders(collect([$part->consignment_id]), collect([$deal->id]));

            return $whole->fresh();
        });
    }

    public function remove(DealLine $line): void
    {
        DB::transaction(function () use ($line) {
            Deal::locked($line->deal_id);
            $line->delete();
            $this->deliveries->settleOrders(collect([$line->consignment_id]), collect([$line->deal_id]));
        });
    }

    public function restore(DealLine $line): void
    {
        DB::transaction(function () use ($line) {
            Deal::locked($line->deal_id);
            $line->restore();
            $this->deliveries->settleOrders(collect([$line->consignment_id]), collect([$line->deal_id]));
        });
    }

    // ---------------------------------------------------------------- helpers

    /** @param array<string, mixed> $fields */
    private function fill(Deal $deal, DealLine $line, array $fields): DealLine
    {
        foreach ($fields as $box => $typed) {
            $line->fill(match ($box) {
                'description' => ['description' => trim((string) $typed)],
                'description_ku', 'description_zh', 'specification', 'photo_path' => [$box => trim((string) $typed) ?: null],
                'unit' => ['unit' => trim((string) $typed) ?: 'pcs'],
                'quantity' => ['quantity' => Typed::amount($typed) ?? 1],
                'unit_cost' => ['unit_cost' => Typed::amount($typed) ?? 0, 'costs_nothing' => Typed::amount($typed) !== null && ! (float) Typed::amount($typed)],
                'cost_currency' => ['cost_currency' => in_array($typed, ['CNY', 'USD', 'IQD'], true) ? $typed : throw new InvalidArgumentException('Choose ¥, $ or IQD')],
                'unit_price' => ['unit_price' => Typed::amount($typed) ?? 0, 'pricing_method' => 'manual', 'markup_percent' => null],
                'markup_percent' => ['markup_percent' => $percent = Typed::amount($typed), 'pricing_method' => $percent === null ? 'manual' : 'markup'],
                'ready_days' => ['ready_days' => ($days = Typed::amount($typed)) === null ? null : (int) $days],
                'source_url' => ['source_url' => self::link($typed)],
                'supplier' => ['supplier_id' => filled($typed) ? Supplier::named($typed)->id : null],
                'supplier_id', 'product_id', 'product_size_id', 'catalogue_item_id', 'crystal_product_id', 'crystal_size_id', 'resent_for_id' => [$box => $typed ?: null],
                'contains_battery' => ['contains_battery' => (bool) $typed],
                default => [],
            });
        }

        if ($line->isDirty('supplier_id')) {
            $line->deal_purchase_id = null;
        }

        // A price that was promised stays. Unless a new % was typed: that is meant.
        if ($line->pricing_method === 'markup' && (isset($fields['markup_percent'])
            || $line->isDirty(['unit_cost', 'cost_currency']) && ! in_array($line->id, self::promised($deal), true))) {
            $line->unit_price = Pricing::calculated($line->priceFromMarkup($deal))->amount;
        }

        $line->save();
        $this->deals->sync($deal);

        return $line->fresh();
    }

    /** Another rate: prices with a % move with it, as long as the client has not seen them. */
    private function followThePercent(Deal $deal): void
    {
        foreach ($deal->lines->where('pricing_method', 'markup')->whereNotNull('markup_percent')->whereNotIn('id', self::promised($deal)) as $line) {
            $line->update(['unit_price' => Pricing::calculated($line->priceFromMarkup($deal))->amount]);
        }
    }

    /** @return list<int> the items the client has a price for: on an invoice, or on an offer that was sent */
    private static function promised(Deal $deal): array
    {
        $on = $deal->loadMissing(['invoices.lines', 'quotations.lines'])->invoices->where('status', '!=', 'cancelled')
            ->concat($deal->quotations->whereIn('status', ['sent', 'approved']))
            ->flatMap->lines->pluck('deal_line_id')->filter();
        $roots = $deal->lines->whereIn('id', $on)->map->root();

        return $deal->lines->filter(fn (DealLine $line) => $roots->contains($line->root()))->pluck('id')->all();
    }

    /** Typed amounts are converted and rounded like a price. What was sent stays as it is, until the invoice is updated. */
    private function changeCurrency(Deal $deal, string $to): void
    {
        $from = $deal->sell_currency;

        if ($from === $to) {
            return;
        }

        if (! in_array($to, ['USD', 'IQD'], true)) {
            throw new InvalidArgumentException('Choose $ or IQD');
        }

        if ((float) $deal->iqd_usd_rate <= 1) {
            throw new InvalidArgumentException('Type the dinar rate first');
        }

        $rates = ['IQD' => $deal->rateFor('IQD'), 'CNY' => $deal->rateFor('CNY')];
        $convert = fn (?string $amount) => $amount === null ? null : Pricing::calculated(Money::of($amount, $from)->through($to, $rates))->amount;

        $deal->fill(['sell_currency' => $to, 'profit_discount_amount' => $convert($deal->profit_discount_amount)]);

        if (($deal->deal_commission_currency ?? $from) === $from) {
            $deal->fill(['deal_commission' => $convert($deal->deal_commission), 'deal_commission_currency' => $to]);
        }

        $deal->lines->each(fn (DealLine $line) => $line->update(['unit_price' => $convert($line->unit_price)]));

        foreach ($deal->charges as $charge) {
            $charge->update([
                'amount' => $convert($charge->amount),
                'method_value' => $charge->method === 'cost_plus_percent' ? $charge->method_value : $convert($charge->method_value),
            ]);
        }
    }

    /** The order was made for the wrong client. What was paid for it goes along, other money goes back. */
    private function moveToClient(Deal $deal, int $customerId): void
    {
        $customer = Customer::query()->findOrFail($customerId);
        $freed = $deal->invoices->flatMap(fn (CustomerInvoice $invoice) => $this->payments->freeAll($invoice));

        CustomerPaymentAllocation::query()->whereIn('customer_payment_id', $deal->payments()->select('id'))->get()
            ->each(fn (CustomerPaymentAllocation $allocation) => $this->payments->unallocate($allocation));

        $deal->payments()->update(['customer_id' => $customer->id]);
        $deal->invoices()->update(['customer_id' => $customer->id]);
        $deal->update(['customer_id' => $customer->id]);

        $freed->concat($deal->payments()->get())->unique('id')
            ->each(fn (CustomerPayment $payment) => $this->payments->settle($payment->fresh()));
        $deal->invoices()->get()->each(fn (CustomerInvoice $invoice) => $this->payments->applyCreditTo($invoice));
    }

    /** How far it is, read from the facts. */
    private static function statusOf(Deal $deal): string
    {
        // toBase(): without items it would stay a list of records, and those can't be compared with words
        $steps = $deal->lines->toBase()->map(fn (DealLine $line) => ItemSteps::of($line))->unique()->values();

        return match (true) {
            $steps->all() === ['handed_over'] => 'delivered',
            $steps->intersect(['arrived', 'handed_over'])->isNotEmpty() => 'arrived',
            $steps->contains('on_the_way') => 'shipping',
            $deal->purchases->isNotEmpty() => 'purchasing',
            $deal->isApproved() => 'approved',
            $deal->quotations->where('status', '!=', 'draft')->isNotEmpty() => 'quoted',
            default => 'draft',
        };
    }

    /** @return array<string, mixed> */
    private static function commission(mixed $typed, string $currency): array
    {
        $number = Typed::amount($typed);
        $percent = self::isPercent($typed) ? $number : null;

        return ['commission_percent' => $percent, 'deal_commission' => $percent === null ? $number ?? 0 : 0, 'deal_commission_currency' => $currency];
    }

    /** Typed here it is the whole answer, so the older ways to give one are emptied. @return array<string, mixed> */
    private static function discount(mixed $typed): array
    {
        $number = Typed::amount($typed);
        $percent = self::isPercent($typed) ? $number : null;

        return ['client_discount_percent' => $percent, 'profit_discount_amount' => $percent === null ? $number ?? 0 : 0,
            'pass_supplier_discount_on' => false, 'profit_discount_percent' => null];
    }

    private static function isPercent(mixed $typed): bool
    {
        return (bool) preg_match('/[%٪]/u', (string) $typed);
    }

    /** What is copied from an app is often a whole message with the address in it. */
    private static function link(mixed $typed): ?string
    {
        $text = trim((string) $typed);

        return match (true) {
            (bool) preg_match('~https?://[^\s<>"\'，。！]+~iu', $text, $found) => $found[0],
            (bool) preg_match('~^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}(/\S*)?$~i', $text) => "https://{$text}",
            default => null,
        };
    }
}
