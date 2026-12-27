<?php

namespace App\Services\Deals;

use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\PurchaseCost;
use App\Models\SupplierPayment;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Support\Collection;

/**
 * What an order earns. The one place where it is worked out.
 *
 * Everything in dollars at the rates of the order, as they are now. The parts
 * add up to the total, so any screen can show how the profit is made.
 */
final readonly class Profit
{
    /** Load these first when working out many orders. */
    public const WITH = [
        'lines.consignment', 'charges', 'adjustments', 'expenses', 'consignments', 'payments', 'invoices.allocations',
        'purchases.supplier', 'purchases.costs', 'purchases.payments',
    ];

    public Money $income;

    public Money $cost;

    public Money $profit;

    /** Of what the client pays. Null when they pay nothing. */
    public ?float $percent;

    /** @param list<string> $open what can still change it; empty means final */
    private function __construct(
        public Deal $deal,
        public Money $clientPays,
        public Money $items,
        public Money $commission,
        public Money $charges,
        public Money $discount,
        public Money $backToClient,
        public Money $rateDifference,
        public Money $goods,
        public Money $sending,
        public Money $delivery,
        public Money $insideChina,
        public Money $other,
        public Money $supplierDiscount,
        public Money $backFromSupplier,
        public bool $counts,
        public array $open,
    ) {
        $this->income = $items->plus($commission)->plus($charges)->minus($discount)->minus($backToClient)->plus($rateDifference);
        $this->cost = $goods->plus($sending)->plus($delivery)->plus($insideChina)->plus($other)->minus($supplierDiscount)->minus($backFromSupplier);
        $this->profit = $this->income->minus($this->cost);
        $this->percent = $this->income->isPositive() ? round($this->profit->toFloat() / $this->income->toFloat() * 100, 2) : null;
    }

    public static function of(Deal $deal): self
    {
        self::load($deal);

        return $deal->status === 'cancelled' ? self::cancelled($deal) : self::live($deal);
    }

    /** What the numbers of an order need. Its parts know each other then, and none of them asks the database again. */
    public static function load(Deal $deal): void
    {
        $deal->loadMissing(self::WITH);

        foreach ($deal->purchases as $purchase) {
            $purchase->setRelation('deal', $deal);
            $purchase->setRelation('lines', $deal->lines->where('deal_purchase_id', $purchase->id)->values());
            $purchase->setRelation('adjustments', $deal->adjustments->where('deal_purchase_id', $purchase->id)->values());
        }
    }

    public function isFinal(): bool
    {
        return $this->open === [];
    }

    /** @return array<int, Money> the profit of each item, for looking only: with its part of sending the money and of its delivery */
    public function byItem(): array
    {
        return array_map(fn (array $item) => $item['pays']->minus($item['costs']), $this->shares());
    }

    /**
     * What each item brings and what it costs, with its part of sending the money and of its delivery.
     * What is of the whole order (commission, discounts, other costs) is in none of them.
     *
     * @return array<int, array{pays: Money, costs: Money}> by the id of the item
     */
    public function shares(): array
    {
        $deal = $this->deal;
        $goods = $deal->lines->mapWithKeys(fn (DealLine $line) => [$line->id => $deal->toBase($line->costTotal())])->all();
        $items = $deal->lines->mapWithKeys(fn (DealLine $line) => [$line->id => ['pays' => $deal->toBase($line->priceIn($deal->sell_currency)), 'costs' => $goods[$line->id]]])->all();
        $divide = function (string $side, Money $amount, Collection $lines) use ($goods, &$items): void {
            if ($lines->isEmpty() || $amount->isZero()) {
                return;
            }

            foreach ($amount->allocate($lines->mapWithKeys(fn (DealLine $line) => [$line->id => $goods[$line->id]->amount])->all()) as $id => $part) {
                $items[$id][$side] = $items[$id][$side]->plus($part);
            }
        };

        foreach ($deal->purchases as $purchase) {
            $divide('costs', self::sendingOf($deal, $purchase), $purchase->lines);
        }

        foreach ($deal->consignments as $delivery) {
            $on = $deal->lines->where('consignment_id', $delivery->id);
            $divide('costs', self::deliveryCost($delivery), $on);
            $divide('pays', $this->charged($delivery), $on);
        }

        return $items;
    }

    /** What the client pays for a delivery. */
    public function charged(Consignment $delivery): Money
    {
        return self::sum($this->deal->charges->where('consignment_id', $delivery->id), fn (DealCharge $charge) => $this->deal->toBase($charge->money($this->deal->sell_currency)));
    }

    /** What a supplier costs besides the items: delivery inside China, less the discount and what came back. */
    public function besideItems(DealPurchase $purchase): Money
    {
        return self::insideChina($this->deal, $purchase)
            ->minus($this->deal->toBase($purchase->discountTotal()))
            ->minus(self::sum($purchase->adjustments->where('side', 'supplier'), fn (DealAdjustment $a) => $this->deal->toBase($a->money())));
    }

    private static function live(Deal $deal): self
    {
        $currency = $deal->sell_currency ?: 'USD';
        $items = PaperLines::items($deal);
        $commission = PaperLines::commission($deal, $items);
        $charges = self::sum($deal->charges, fn (DealCharge $charge) => $charge->money($currency), $currency);
        $discounts = $deal->computeDiscounts($items);
        $discount = $discounts->customer();
        $back = self::sum($deal->adjustments->where('side', 'client'), fn (DealAdjustment $a) => Pricing::cash($deal->toSellCurrency($a->money())), $currency);

        return new self(
            deal: $deal,
            clientPays: $items->plus($commission)->plus($charges)->minus($discount)->minus($back),
            items: $deal->toBase($items),
            commission: $deal->toBase($commission),
            charges: $deal->toBase($charges),
            discount: $deal->toBase($discount),
            backToClient: $deal->toBase($back),
            rateDifference: self::rateDifference($deal),
            goods: self::sum($deal->lines, fn (DealLine $line) => $deal->toBase($line->costTotal())),
            sending: self::sum($deal->purchases, fn (DealPurchase $p) => self::sendingOf($deal, $p)),
            delivery: self::sum($deal->consignments, self::deliveryCost(...)),
            insideChina: self::sum($deal->purchases, fn (DealPurchase $p) => self::insideChina($deal, $p)),
            other: self::otherCosts($deal),
            supplierDiscount: $discounts->supplier,
            backFromSupplier: self::sum($deal->adjustments->where('side', 'supplier'), fn (DealAdjustment $a) => $deal->toBase($a->money())),
            counts: self::hasStarted($deal),
            open: self::stillOpen($deal),
        );
    }

    /** Nobody pays for a cancelled order. What was sent and did not come back is lost. */
    private static function cancelled(Deal $deal): self
    {
        $nothing = Money::zero('USD');
        $paid = self::sum($deal->purchases->flatMap->payments, fn (SupplierPayment $p) => $deal->toBase(Money::of($p->amount, $p->currency)));
        $sending = self::sum($deal->purchases, fn (DealPurchase $p) => self::sendingOf($deal, $p));
        $delivery = self::sum($deal->consignments, self::deliveryCost(...));
        $other = self::otherCosts($deal);

        return new self(
            deal: $deal, clientPays: Money::zero($deal->sell_currency ?: 'USD'), items: $nothing, commission: $nothing, charges: $nothing,
            discount: $nothing, backToClient: $nothing, rateDifference: $nothing, goods: $paid, sending: $sending, delivery: $delivery,
            insideChina: $nothing, other: $other, supplierDiscount: $nothing, backFromSupplier: $nothing,
            counts: ! $paid->plus($sending)->plus($delivery)->plus($other)->isZero(), open: [],
        );
    }

    /** Dinars are worth a little more or less on the day they come in. */
    private static function rateDifference(Deal $deal): Money
    {
        return self::sum(
            $deal->invoices->where('status', '!=', 'cancelled')->flatMap(fn ($invoice) => $invoice->allocations
                ->map(fn ($match) => Money::of($match->base_amount, 'USD')->minus($deal->toBase(Money::of($match->amount, $invoice->currency))))),
            fn (Money $difference) => $difference,
        );
    }

    /** What the money really cost, less what arrived. Not typed yet means no difference. */
    public static function sendingOf(Deal $deal, DealPurchase $purchase): Money
    {
        return self::sum($purchase->payments->whereNotNull('actual_cost_base'), fn (SupplierPayment $p) => self::sendingCost($deal, $p));
    }

    /** The same for one payment. Null while its real cost is not typed. */
    public static function sendingCost(Deal $deal, SupplierPayment $payment): ?Money
    {
        return $payment->actual_cost_base === null ? null
            : Money::of($payment->actual_cost_base, 'USD')->minus($deal->toBase(Money::of($payment->amount, $payment->currency)));
    }

    private static function insideChina(Deal $deal, DealPurchase $purchase): Money
    {
        return self::sum($purchase->costs, fn (PurchaseCost $cost) => $deal->toBase(Money::of($cost->amount, $cost->currency)));
    }

    public static function deliveryCost(Consignment $delivery): Money
    {
        return Money::of($delivery->pivot->freight_share_base ?? 0, 'USD');
    }

    private static function otherCosts(Deal $deal): Money
    {
        return self::sum($deal->expenses, fn ($expense) => Money::of($expense->base_amount, 'USD'));
    }

    /** An offer nobody answered is not profit. */
    private static function hasStarted(Deal $deal): bool
    {
        return $deal->approved_at !== null
            || $deal->invoices->contains(fn ($invoice) => $invoice->status !== 'cancelled')
            || $deal->payments->isNotEmpty()
            || $deal->purchases->contains(fn (DealPurchase $p) => $p->payments->isNotEmpty())
            || $deal->lines->contains(fn (DealLine $line) => ItemSteps::of($line) !== 'to_buy');
    }

    /** @return list<string> what can still change the profit of an order, without working out the profit */
    public static function whatIsOpen(Deal $deal): array
    {
        if ($deal->status === 'cancelled') {
            return [];
        }

        self::load($deal);

        return self::stillOpen($deal);
    }

    /** @return list<string> */
    private static function stillOpen(Deal $deal): array
    {
        $items = fn (string $what, callable $is) => match (count($found = $deal->lines->filter($is)->values())) {
            0 => null,
            1 => "{$found[0]->label()}: {$what}",
            default => count($found)." items: {$what}",
        };
        $currencies = $deal->lines->pluck('cost_currency')->push($deal->sell_currency);

        return collect([
            $deal->lines->isEmpty() && $deal->charges->isEmpty() ? 'No items yet' : null,
            $currencies->contains('CNY') && ! (float) $deal->rmb_usd_rate ? 'The yuan rate is missing' : null,
            $currencies->contains('IQD') && ! (float) $deal->iqd_usd_rate ? 'The dinar rate is missing' : null,
            $items('no cost yet', fn (DealLine $line) => ! (float) $line->unit_cost && ! $line->costs_nothing),
            $items('not bought yet', fn (DealLine $line) => ItemSteps::of($line) === 'to_buy'),
            ...$deal->purchases
                ->filter(fn (DealPurchase $p) => $p->owed()->isPositive())
                ->map(fn (DealPurchase $p) => "{$p->supplier?->name}: {$p->owed()->display()} not paid yet"),
            ...$deal->consignments->where('arranged_by', 'me')->map(fn (Consignment $delivery) => match (true) {
                ! (float) $delivery->pivot->freight_share && ! $delivery->pivot->share_is_manual => "{$delivery->name()}: no cost yet",
                ! $delivery->is_real_cost => "{$delivery->name()}: the cost is a guess",
                default => null,
            }),
            $items('no delivery yet', fn (DealLine $line) => $line->handed_over_at === null && $line->consignment === null),
        ])->filter()->values()->all();
    }

    /** @param iterable<mixed> $parts */
    private static function sum(iterable $parts, callable $amount, string $currency = 'USD'): Money
    {
        return Collection::make($parts)->reduce(fn (Money $sum, $part) => $sum->plus($amount($part)), Money::zero($currency));
    }
}
