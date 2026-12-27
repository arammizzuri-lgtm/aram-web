<?php

namespace App\Erp\PopUps;

use App\Models\Deal;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\PurchaseCost;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Currency\LastRate;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\SupplierPaymentWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/** What is bought in China, and the money that goes there. */
trait Buying
{
    private const SIGNS = ['CNY' => '¥', 'USD' => '$'];

    /** {line}: an item is bought, or several of one supplier. The payment comes filled in, and can wait. */
    protected function boughtAction(): Action
    {
        $lines = fn (array $about): Collection => DealLine::with(['purchase.supplier', 'purchase.lines'])->findOrFail(array_values((array) $about['line']));
        $line = fn (array $about): DealLine => $lines($about)->first();
        // nobody to pay, or everything is paid already
        $asksNothing = function (array $arguments) use ($line): bool {
            $line = $line($arguments);

            return $line->purchase === null || (float) $line->unit_cost > 0 && ! $line->purchase->leftToPay()->isPositive();
        };

        return $this->popUp('bought', function (array $data, Deal $deal, array $arguments) use ($lines, $asksNothing): string {
            if (($arguments['later'] ?? false) || $asksNothing($arguments)) {
                ItemSteps::move($lines($arguments), 'bought');

                return 'Bought';
            }
            $this->payOut($data);

            return 'Bought and paid';
        })
            ->modalHidden($asksNothing)
            ->modalHeading(fn (array $arguments) => "Bought from {$line($arguments)->purchase?->supplier?->name}")
            ->modalDescription(function (array $arguments) use ($lines): string {
                $these = $lines($arguments);
                $rest = $these->first()->purchase->lines->whereNull('bought_at')->whereNotIn('id', $these->modelKeys());
                $names = fn (Collection $lines) => $lines->map->label()->join(', ', ' and ');

                return $names($these).($these->count() > 1 ? ' are' : ' is').' marked as bought.'.($rest->isEmpty() ? '' : " If you pay now, {$names($rest)} too.");
            })
            ->extraModalFooterActions(fn (Action $action) => [$action->makeModalSubmitAction('later', ['later' => true])->label('Pay later')])
            ->fillForm(fn (array $arguments) => $asksNothing($arguments) ? [] : self::payingBoxes(collect([$line($arguments)->purchase])))
            ->schema(fn (array $arguments) => $asksNothing($arguments) ? [] : $this->payingSchema([$line($arguments)->purchase]));
    }

    /** From an order: that supplier in it. From the supplier: all their orders with something to pay. From "+ New": pick one first. */
    protected function paidAction(): Action
    {
        $purchases = fn (array $about): Collection => match (true) {
            isset($about['payment']) => DealPurchase::with('supplier')->findMany([SupplierPayment::findOrFail($about['payment'])->deal_purchase_id]),
            isset($about['supplier']) => self::ordersToPay($about['supplier']),
            default => DealPurchase::with('supplier')->findMany(array_filter([$about['purchase'] ?? null])),
        };

        return $this->popUp('paid', function (array $data, ?Deal $deal, array $arguments): string|Notification {
            if ($arguments['delete'] ?? false) {
                return $this->remove(SupplierPayment::findOrFail($arguments['payment']), 'Payment');
            }
            $this->payOut($data, $arguments);

            return 'Payment saved';
        })
            ->modalHeading(function (array $arguments) use ($purchases): string {
                $supplier = $purchases($arguments)->first()?->supplier?->name;
                $back = (float) SupplierPayment::find($arguments['payment'] ?? null)?->amount < 0;

                return match (true) {
                    $back => "Money back from {$supplier}",
                    $supplier !== null => "I paid {$supplier}",
                    default => 'I paid a supplier',
                };
            })
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['payment'])))
            ->fillForm(fn (array $arguments) => self::payingBoxes($purchases($arguments), SupplierPayment::find($arguments['payment'] ?? null), isset($arguments['supplier'])))
            ->schema(fn (array $arguments) => $purchases($arguments)->isNotEmpty() ? $this->payingSchema($purchases($arguments)->all(), $arguments) : [
                Select::make('supplier')->label('Supplier')->placeholder('Who did you pay?')->searchable()->native(false)->required()->live()
                    ->options(fn () => self::suppliersToPay()->map(fn (Collection $purchases) => $purchases->first()->supplier->name.', '
                        .collect(Pricing::byCurrency($purchases->map->leftToPay()))->map->short()->implode(' + ').' to pay')->all())
                    ->afterStateUpdated(fn (Set $set, mixed $state) => collect(self::payingBoxes(self::suppliersToPay()->get($state) ?? collect()))
                        ->only(['amounts', 'currency'])->each(fn (mixed $value, string $box) => $set($box, $value))),
                Group::make()->schema(fn (Get $get) => ($open = self::suppliersToPay()->get($get('supplier'))) ? $this->payingSchema($open->all()) : []),
            ]);
    }

    /** @return Collection<int, Collection<int, DealPurchase>> by supplier: the orders with something left to pay */
    private static function suppliersToPay(): Collection
    {
        return once(fn () => DealPurchase::query()->whereHas('supplier')->whereRelation('deal', 'status', '!=', 'cancelled')
            ->with(['supplier', 'deal.customer', ...DealPurchase::OWED_WITH])->orderBy('id')->get()
            ->filter(fn (DealPurchase $purchase) => $purchase->leftToPay()->isPositive())
            ->groupBy('supplier_id'));
    }

    /**
     * What a supplier still gets for what is bought; with all of that paid, for what is still to buy.
     *
     * @return Collection<int, DealPurchase>
     */
    private static function ordersToPay(int $supplier): Collection
    {
        $orders = self::suppliersToPay()->get($supplier) ?? collect();
        $bought = $orders->filter(fn (DealPurchase $purchase) => $purchase->owed()->isPositive())->values();

        return $bought->isEmpty() ? $orders : $bought;
    }

    /** @param  Collection<int, DealPurchase>  $purchases */
    private static function payingBoxes(Collection $purchases, ?SupplierPayment $payment = null, bool $bought = false): array
    {
        $currency = $payment?->currency ?? ($purchases->first()?->currency === 'USD' ? 'USD' : 'CNY');
        $shown = fn (?string $amount) => $amount === null ? null : Typed::shown(ltrim($amount, '-'));

        return [
            'supplier' => null,
            'amounts' => $payment ? [$payment->deal_purchase_id => $shown($payment->amount)] : $purchases->mapWithKeys(fn (DealPurchase $purchase) => [$purchase->id => self::leftIn($purchase, $currency, $bought)])->all(),
            'currency' => $currency,
            'cost' => $shown($payment?->actual_cost_base),
            'cost_in' => 'USD',
            'rate' => ($rate = app(LastRate::class)->of('IQD')) === null ? null : Typed::shown($rate),
            'date' => ($payment?->paid_at ?? Kurdistan::today())->toDateString(),
            'method' => $payment?->method ?? SupplierPayment::query()->latest('id')->value('method') ?? 'exchange',
            'notes' => $payment?->notes,
        ];
    }

    /** What is left to pay: for all of it, or only for what is bought. */
    private static function leftIn(DealPurchase $purchase, string $currency, bool $bought = false): ?string
    {
        $left = $bought && $purchase->owed()->isPositive() ? $purchase->owed() : $purchase->leftToPay();

        return $left->isPositive() ? Typed::shown(Pricing::cash($left->currency === $currency ? $left
            : Money::of($purchase->deal->toBase($left)->times($purchase->deal->rateFor($currency))->amount, $currency))->amount) : null;
    }

    /**
     * @param  array<DealPurchase>  $purchases
     * @return array<Component>
     */
    private function payingSchema(array $purchases, array $about = []): array
    {
        // what was filled in follows the currency; what was typed stays
        $follow = function (?string $state, ?string $old, Get $get, Set $set) use ($purchases, $about): void {
            foreach ($purchases as $purchase) {
                if ($get("amounts.{$purchase->id}") === self::leftIn($purchase, (string) $old, isset($about['supplier']))) {
                    $set("amounts.{$purchase->id}", self::leftIn($purchase, (string) $state, isset($about['supplier'])));
                }
            }
        };
        $sign = fn (Get $get) => self::SIGNS[$get('currency')] ?? null;

        return [
            ...count($purchases) === 1 ? [Box::money('amounts.'.reset($purchases)->id, self::SIGNS, required: false, live: true, switched: $follow)] : [
                ...array_map(fn (DealPurchase $purchase) => Box::number("amounts.{$purchase->id}")->live()->prefix($sign)
                    ->label(Box::orderName($purchase->deal, client: true)), $purchases),
                ToggleButtons::make('currency')->label('Paid in')->options(['CNY' => 'Yuan', 'USD' => 'Dollars'])->grouped()->live()->afterStateUpdated($follow),
            ],
            Box::money('cost', fn (Get $get) => ['USD' => '$', 'IQD' => 'IQD'] + ($get('currency') === 'CNY' ? ['rate' => '¥ for $1'] : []), 'cost_in', required: false, live: true)
                ->label(fn (Get $get) => $get('cost_in') === 'rate' ? 'The rate I got' : 'What it cost me')
                ->helperText(fn () => $this->whatSendingCost($purchases, $about)),
            Box::number('rate')->label('Dinars for $1')->live()->visible(fn (Get $get) => $get('cost_in') === 'IQD'),
            Box::day(),
            Box::how(SupplierPaymentWriter::METHODS),
            Box::note(),
        ];
    }

    /**
     * Writes the payment, one row for each order, or corrects one.
     *
     * @return Collection<int, SupplierPayment>
     */
    private function payOut(array $typed, array $about = []): Collection
    {
        $amounts = array_filter(array_map(Typed::number(...), $typed['amounts'] ?? []), fn (?string $amount) => (float) $amount > 0)
            ?: throw new InvalidArgumentException('Type the amount');
        $cost = (float) ($number = Typed::amount($typed['cost'] ?? null)) > 0 ? $number : null;
        $unit = $typed['cost_in'];
        $what = [
            'currency' => $typed['currency'],
            'cost' => $cost !== null && $unit !== 'rate' ? Money::of($cost, $unit) : null,
            'rate' => match (true) {
                $cost === null, $unit === 'USD' => null,
                $unit === 'rate' => $cost,
                default => (float) ($rate = Typed::number($typed['rate'] ?? null)) ? $rate : null,
            },
            'paidAt' => $typed['date'] ?? Kurdistan::today()->toDateString(),
            'method' => $typed['method'],
            'notes' => $typed['notes'] ?? null,
        ];
        $writer = app(SupplierPaymentWriter::class);

        return isset($about['payment'])
            ? collect([$writer->amend(SupplierPayment::findOrFail($about['payment']), reset($amounts), ...$what)])
            : $writer->pay(DealPurchase::with('supplier')->findOrFail(array_key_first($amounts))->supplier, $amounts, ...$what);
    }

    /** @param  array<DealPurchase>  $purchases */
    private function whatSendingCost(array $purchases, array $about): ?string
    {
        $typed = $this->typed();
        $currency = $typed['currency'] ?? 'CNY';
        $rates = array_unique(array_map(fn (DealPurchase $purchase) => (float) $purchase->deal->rateFor($currency), $purchases));
        $usual = $currency === 'USD' ? 'the same amount' : (count($rates) === 1 ? '¥'.Typed::shown($rates[0]).' for $1' : 'the rate of each order');
        if (blank($typed['cost'] ?? null)) {
            return "Leave it empty to count {$usual}";
        }

        return once(fn () => $this->tryOut(function () use ($typed, $about, $usual): string {
            $rows = $this->payOut($typed, $about);
            $sum = fn (string $column) => $rows->reduce(fn (Money $sum, SupplierPayment $row) => $sum->plus(Money::of($row->$column ?? $row->base_amount, 'USD')), Money::zero('USD'));
            $more = Pricing::cash($sum('actual_cost_base')->minus($sum('base_amount')));

            return match (true) {
                $more->isZero() => 'Sending the money cost nothing',
                $more->isNegative() => "{$more->absolute()->short()} less than {$usual}: more profit for you",
                default => "Sending the money cost {$more->short()}",
            };
        }));
    }

    protected function insideChinaAction(): Action
    {
        $cost = fn (array $about) => PurchaseCost::query()->where('deal_purchase_id', $about['purchase'])->where('description', PurchaseCost::INSIDE_CHINA)->first();

        return $this->popUp('insideChina', function (array $data, Deal $deal, array $arguments): string {
            app(OrderWriter::class)->savePurchase($deal->purchases()->findOrFail($arguments['purchase']), ['inside_china' => $data['amount'], 'currency' => $data['currency']]);

            return 'Saved';
        })
            ->modalHeading(PurchaseCost::INSIDE_CHINA)
            ->modalDescription(fn (array $arguments) => 'What '.DealPurchase::with('supplier')->findOrFail($arguments['purchase'])->supplier?->name
                .' adds for bringing the goods to the collecting point. Leave it empty if there is none.')
            ->fillForm(fn (array $arguments) => ['amount' => ($cost = $cost($arguments)) ? Typed::shown($cost->amount) : null, 'currency' => $cost?->currency ?? 'CNY'])
            ->schema([Box::money('amount', self::SIGNS, required: false)]);
    }

    protected function supplierDiscountAction(): Action
    {
        return $this->popUp('supplierDiscount', function (array $data, Deal $deal, array $arguments): string {
            app(OrderWriter::class)->savePurchase($deal->purchases()->findOrFail($arguments['purchase']), ['discount' => $data['discount']]);

            return 'Saved';
        })
            ->modalHeading(fn (array $arguments) => 'Discount from '.DealPurchase::with('supplier')->findOrFail($arguments['purchase'])->supplier?->name)
            ->fillForm(function (array $arguments): array {
                $purchase = DealPurchase::findOrFail($arguments['purchase']);

                return ['discount' => match (true) {
                    (float) $purchase->discount_percent > 0 => Typed::shown($purchase->discount_percent).'%',
                    (float) $purchase->discount_amount > 0 => Typed::shown($purchase->discount_amount),
                    default => null,
                }];
            })
            ->schema(fn (array $arguments) => [
                TextInput::make('discount')->label('Percent or amount')->placeholder('10% or 100')->autocomplete(false)
                    ->suffix(self::SIGNS[DealPurchase::findOrFail($arguments['purchase'])->currency] ?? null),
            ]);
    }
}
