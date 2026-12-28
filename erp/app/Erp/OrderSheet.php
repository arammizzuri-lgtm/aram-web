<?php

namespace App\Erp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Delivery as DeliveryPage;
use App\Erp\Pages\Paper;
use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\Expense;
use App\Models\PurchaseCost;
use App\Models\Quotation;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\PaperSheet;
use App\Services\Deals\Profit;
use App\Support\ItemPhoto;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Illuminate\Support\Collection;

/**
 * Everything the order page shows, already written out ("$1,300"): the page never
 * adds up money, it only puts these words in their places. "boxes" are what stands
 * in the boxes that can be typed in, by the names OrderWriter saves them under.
 */
final class OrderSheet
{
    private const WITH = [
        ...Profit::WITH, 'customer', 'lines.supplier', 'charges.consignment.lines', 'quotations', 'invoices.lines',
        'invoices.allocations.payment', 'payments.allocations',
    ];

    /** @var array<int, int> how many parts each item was split into, by the item they came from */
    private readonly array $parts;

    /** @var array<int, Money> */
    private readonly array $profits;

    private function __construct(private readonly Deal $deal, private readonly Profit $profit)
    {
        $this->parts = $deal->lines->countBy(fn (DealLine $line) => $line->root())->all();
        $this->profits = $profit->byItem();
    }

    /** @return array<string, mixed> */
    public static function of(Deal $deal): array
    {
        $deal = Deal::query()->with(self::WITH)->findOrFail($deal->id);
        $deal->invoices->each->setRelation('deal', $deal);

        return (new self($deal, Profit::of($deal)))->write();
    }

    /** @return array<string, mixed> */
    private function write(): array
    {
        $deal = $this->deal;
        $live = $deal->invoices->where('status', '!=', 'cancelled');
        ['paid' => $paid, 'left' => $left] = CustomerAccount::ofOrder($deal);

        return [
            'id' => $deal->id,
            'number' => $deal->number,
            'client' => $deal->customer?->name ?? 'Client deleted',
            'clientUrl' => $deal->customer ? Client::getUrl(['customer' => $deal->customer_id], panel: 'new') : null,
            'date' => $deal->deal_date?->format('j M Y'),
            'currency' => $deal->sell_currency === 'IQD' ? 'IQD' : '$',
            'rates' => [
                ['box' => 'rmb_usd_rate', 'name' => 'yuan', 'text' => (float) $deal->rmb_usd_rate ? '¥'.Typed::shown($deal->rmb_usd_rate) : null],
                ['box' => 'iqd_usd_rate', 'name' => 'dinar', 'text' => (float) $deal->iqd_usd_rate ? Typed::shown($deal->iqd_usd_rate).' IQD' : null],
            ],
            'state' => match (true) {
                $deal->status === 'cancelled' => 'cancelled',
                $deal->closed_at !== null => 'finished',
                default => null,
            },
            'done' => $deal->status !== 'cancelled' && $deal->closed_at === null && Finished::open($deal) === [],
            'boxes' => [
                'commission' => $deal->commission_percent !== null ? Typed::shown($deal->commission_percent).'%' : self::filled($deal->deal_commission),
                'commission_hidden' => (bool) $deal->commission_hidden,
                'discount' => $deal->client_discount_percent !== null ? Typed::shown($deal->client_discount_percent).'%' : self::filled($deal->profit_discount_amount),
                'internal_notes' => (string) $deal->internal_notes,
                'customer_notes' => (string) $deal->customer_notes,
            ],
            ...$this->totals(),
            'items' => $deal->lines->map($this->item(...))->values()->all(),
            'deliveries' => $deal->consignments->sortBy('id')->map($this->delivery(...))->values()->all(),
            'loose' => $deal->lines->whereNull('handed_over_at')->filter(fn (DealLine $line) => $line->consignment === null)->count(),
            'papers' => [...$deal->quotations->where('status', '!=', 'superseded')->map($this->paper(...))->values(), ...$deal->invoices->sortBy('id')->map($this->paper(...))->values()],
            'unbilled' => InvoiceWriter::unbilled($deal)->map(fn (DealCharge $charge) => ['id' => $charge->id, 'name' => $charge->name(), 'amount' => self::cash($charge->money($deal->sell_currency))])->all(),
            'changed' => $live->filter(app(InvoiceWriter::class)->differs(...))->map(self::changed(...))->values()->all(),
            'payments' => $this->payments($live),
            'paid' => CustomerAccount::words($paid),
            'left' => CustomerAccount::words($left),
            'suppliers' => $deal->purchases->sortBy('id')->map($this->supplier(...))->values()->all(),
            'noSupplier' => $deal->lines->whereNull('supplier_id')->count(),
            'costsList' => $deal->expenses->sortBy('id')->map(fn (Expense $cost) => [
                'id' => $cost->id, 'name' => $cost->description, 'date' => $cost->expense_date?->format('j M Y'), 'amount' => self::cash(Money::of($cost->amount, $cost->currency)),
            ])->values()->all(),
            'problems' => $deal->adjustments->map(fn (DealAdjustment $problem) => [
                'id' => $problem->id, 'amount' => self::cash($problem->money()), 'reason' => $problem->reason,
                'to' => $problem->side === 'client' ? 'back to the client' : 'back from '.($deal->purchases->find($problem->deal_purchase_id)?->supplier?->name ?? 'the supplier'),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> the three figures at the top, and what each is made of (in dollars) */
    private function totals(): array
    {
        $profit = $this->profit;
        ['pays' => $pays, 'costs' => $costs] = self::parts($profit);
        $rows = fn (array $rows) => collect($rows)->reject(fn (Money $money) => Pricing::isCrumb($money))
            ->map(fn (Money $money, string $name) => [$name === 'Commission' && $this->deal->commission_hidden ? 'Commission, inside the prices' : $name, self::cash($money)])->values()->all();

        return [
            'pays' => self::cash($profit->clientPays),
            'paysDollars' => $profit->clientPays->currency === 'USD' ? null : self::cash($profit->income),
            'costs' => self::cash($profit->cost),
            'profit' => self::cash($profit->profit),
            'percent' => $profit->percent === null ? null : round($profit->percent).'%',
            'loss' => $profit->profit->isNegative(),
            'final' => $profit->isFinal(),
            'open' => $profit->open,
            'payLines' => $rows($pays),
            'costLines' => $rows($costs),
        ];
    }

    /**
     * What an order is made of, in dollars, under the words that stand for it everywhere.
     *
     * @return array{pays: array<string, Money>, costs: array<string, Money>}
     */
    public static function parts(Profit $profit): array
    {
        $deal = $profit->deal;
        $charged = fn (Collection $charges) => Money::sum(Money::zero('USD'), ...$charges->map(fn (DealCharge $charge) => $deal->toBase($charge->money($deal->sell_currency)))->values());
        // nobody pays for a cancelled order
        $kinds = $deal->charges->take($deal->status === 'cancelled' ? 0 : null)->groupBy(fn (DealCharge $charge) => in_array($charge->kind, ['delivery', 'handling', 'service'], true) ? $charge->kind : 'other');

        return [
            'pays' => [
                'Items' => $profit->items,
                'Commission' => $profit->commission,
                'Delivery' => $charged($kinds->get('delivery', collect())),
                'Handling' => $charged($kinds->get('handling', collect())),
                'Services' => $charged($kinds->get('service', collect())),
                'Other' => $charged($kinds->get('other', collect())),
                'Discount' => $profit->discount->negated(),
                'Back to the client' => $profit->backToClient->negated(),
                'The dinar rate changed' => $profit->rateDifference,
            ],
            'costs' => [
                'Goods' => $profit->goods,
                'Sending the money' => $profit->sending,
                'Delivery inside China' => $profit->insideChina,
                'Delivery' => $profit->delivery,
                'Other costs' => $profit->other,
                "Suppliers' discount" => $profit->supplierDiscount->negated(),
                'Back from suppliers' => $profit->backFromSupplier->negated(),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function item(DealLine $line): array
    {
        $percent = $this->percent($line);
        // a price that was typed, or stays because it is on an invoice, no longer follows the % that is kept with it
        $follows = $line->pricing_method === 'markup' && $line->markup_percent !== null
            && (float) Pricing::calculated($line->priceFromMarkup($this->deal))->amount === (float) $line->unit_price;

        return [
            'id' => $line->id,
            'label' => $line->label(),
            'says' => Typed::shown($line->quantity).' '.$line->unit.match (true) {
                $line->resent_for_id !== null => ', sent again',
                ! (float) $line->unit_price => ', no price yet',
                default => ' at '.Money::of($line->unit_price, $this->deal->sell_currency ?: 'USD')->short(),
            },
            'under' => implode(', ', array_filter([
                $line->supplier?->name,
                $line->ready_days ? $line->ready_days.($line->ready_days === 1 ? ' day' : ' days') : null,
                $line->source_url ? 'link' : null,
                $line->specification,
                $line->resent_for_id ? 'sent again' : null,
            ])) ?: 'Supplier, days, link…',
            'photo' => ItemPhoto::url($line->photo_path),
            'full' => ItemPhoto::url($line->photo_path, 'full'),
            'boxes' => [
                'description' => $line->description,
                'description_ku' => (string) $line->description_ku,
                'specification' => (string) $line->specification,
                'quantity' => Typed::shown($line->quantity),
                'unit' => $line->unit,
                'unit_cost' => $line->costs_nothing ? '0' : self::filled($line->unit_cost),
                'cost_currency' => $line->cost_currency,
                'markup_percent' => $follows ? Typed::shown($line->markup_percent) : '',
                'unit_price' => self::filled($line->unit_price),
                'supplier' => (string) $line->supplier?->name,
                'ready_days' => (string) $line->ready_days,
                'source_url' => (string) $line->source_url,
                'contains_battery' => (bool) $line->contains_battery,
            ],
            'percent' => $percent,
            'total' => self::cash($line->priceIn($this->deal->sell_currency)),
            'costTotal' => self::cash($line->costTotal()),
            'profit' => self::cash($profit = $this->profits[$line->id]),
            'loss' => $profit->isNegative(),
            'step' => ItemSteps::of($line),
            'stepName' => ItemSteps::name($line),
            'next' => ItemSteps::next($line),
            'steps' => ($steps = ItemSteps::for($line)) === ItemSteps::NAMES ? null : $steps,   // the page knows the usual ones
            'delivery' => $line->consignment?->name(),
            'deliveryId' => $line->consignment?->id,
            // leaving China asks for the batch number while there is none
            'unnamed' => $line->consignment !== null && $line->consignment->arranged_by !== 'client' && $line->consignment->typedNumber() === null,
            'part' => $this->parts[$line->root()] > 1,
        ];
    }

    /** The profit on the cost of one piece in %, or null while the cost, the price or a rate is missing. */
    private function percent(DealLine $line): ?string
    {
        $deal = $this->deal;
        $missing = collect([$line->cost_currency, $deal->sell_currency])->contains(fn (string $currency) => match ($currency) {
            'CNY' => ! (float) $deal->rmb_usd_rate,
            'IQD' => ! (float) $deal->iqd_usd_rate,
            default => false,
        });
        $cost = $deal->toBase(Money::of($line->unit_cost, $line->cost_currency))->toFloat();

        return $missing || ! $cost || ! (float) $line->unit_price ? null
            : (string) round(($deal->toBase(Money::of($line->unit_price, $deal->sell_currency ?: 'USD'))->toFloat() / $cost - 1) * 100, 1);
    }

    /** @return array<string, mixed> */
    private function delivery(Consignment $delivery): array
    {
        $names = $this->deal->lines->where('consignment_id', $delivery->id)->map->label()->values();
        $charge = $this->deal->charges->firstWhere('consignment_id', $delivery->id);
        $typed = (float) $delivery->pivot->freight_share || $delivery->pivot->share_is_manual;

        return [
            'id' => $delivery->id,
            'url' => DeliveryPage::getUrl(['delivery' => $delivery->id], panel: 'new'),
            'name' => $delivery->name(),
            'items' => $names->count() > 3 ? $names->count().' items' : $names->implode(', '),
            'own' => $delivery->arranged_by === 'client',
            'status' => $delivery->status,
            'state' => $delivery->stateWords(),
            'cost' => $typed ? self::cash(Money::of($delivery->pivot->freight_share, $delivery->freight_currency ?: 'USD')) : null,
            'costIs' => match (true) {
                $delivery->arranged_by === 'client' => 'their own cargo',
                ! $typed => 'no cost yet',
                default => $delivery->is_real_cost ? 'real cost' : 'a guess',
            },
            'pays' => $charge === null ? null : self::cash($charge->money($this->deal->sell_currency)),
        ];
    }

    /** @return array<string, mixed> an invoice the order no longer agrees with */
    public static function changed(CustomerInvoice $invoice): array
    {
        $writer = app(InvoiceWriter::class);

        return [
            'id' => $invoice->id, 'number' => $invoice->number, 'was' => self::cash(Money::of($invoice->total, $invoice->currency)),
            'now' => self::cash($writer->totalNow($invoice)), 'keep' => $writer->movedCharges($invoice) !== [],
        ];
    }

    /** @return array<string, mixed> */
    private function paper(CustomerInvoice|Quotation $paper): array
    {
        $kind = $paper instanceof Quotation ? 'offer' : ['goods' => 'goods', 'shipping' => 'delivery'][$paper->type] ?? 'other';

        return [
            'id' => $paper->id, 'number' => $paper->number, 'amount' => self::cash(Money::of($paper->total, $paper->currency)),
            'kind' => $kind, 'name' => ['offer' => 'Price offer', 'goods' => 'Invoice, goods', 'delivery' => 'Invoice, delivery', 'other' => 'Invoice'][$kind],
            'state' => PaperSheet::state($paper), 'url' => Paper::at($paper),
        ];
    }

    /**
     * The payments typed for this order, and those of other orders that paid something of it.
     *
     * @param  Collection<int, CustomerInvoice>  $live
     * @return list<array<string, mixed>>
     */
    private function payments(Collection $live): array
    {
        return $this->deal->payments->concat($live->flatMap->allocations->pluck('payment'))->unique('id')->sortBy([['paid_at', 'asc'], ['id', 'asc']])
            ->map(fn (CustomerPayment $payment) => [
                'id' => $payment->id, 'date' => $payment->paid_at?->format('j M Y'),
                'amount' => self::cash(Money::of($payment->amount, $payment->currency)->absolute()), 'back' => $payment->isRefund(),
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function supplier(DealPurchase $purchase): array
    {
        $sending = Profit::sendingOf($this->deal, $purchase);

        return [
            'id' => $purchase->id,
            'name' => $purchase->supplier?->name ?? 'Supplier deleted',
            'total' => self::cash($purchase->goodsTotal()),
            'discount' => $purchase->hasDiscount() ? self::cash($purchase->discountTotal()) : null,
            'state' => $purchase->stateWords(),
            'owes' => $purchase->leftToPay()->isPositive(),
            'sending' => Pricing::isCrumb($sending) ? null : self::cash($sending),
            'inside' => $purchase->costs->map(fn (PurchaseCost $cost) => ['id' => $cost->id, 'name' => $cost->description, 'amount' => self::cash(Money::of($cost->amount, $cost->currency))])->values()->all(),
        ];
    }

    private static function cash(Money $amount): string
    {
        return Pricing::cash($amount)->short();
    }

    /** What stands in a box: empty while it is 0. */
    private static function filled(string|int|float|null $number): string
    {
        return (float) $number ? Typed::shown($number) : '';
    }
}
