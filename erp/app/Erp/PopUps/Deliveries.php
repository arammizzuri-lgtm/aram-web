<?php

namespace App\Erp\PopUps;

use App\Erp\Pages\Deliveries as DeliveriesPage;
use App\Erp\Pages\Delivery as DeliveryPage;
use App\Models\Consignment;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Services\Deals\ItemSteps;
use App\Services\Shipping\ConsignmentWriter;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Which item goes with which delivery, what that costs, and what the client pays for it. */
trait Deliveries
{
    private const NEW_ONES = ['new:sea' => 'New, by sea', 'new:air_no_battery' => 'New, by air', 'new:air_battery' => 'New, by air with battery'];

    protected function putOnAction(): Action
    {
        $deal = fn (array $about) => Deal::with('lines.consignment')->findOrFail($about['deal']);

        return $this->popUp('putOn', function (array $data, Deal $deal): string {
            $writer = app(ConsignmentWriter::class);
            $delivery = is_numeric($data['delivery']) ? Consignment::findOrFail($data['delivery'])
                : $writer->open(['mode' => Str::after($data['delivery'], 'new:'), 'expected_days' => $data['days'] ?? null]);
            $where = $data['where'] ?? 'same';
            $delivery = $writer->put($delivery, $deal->lines()->findMany($data['items']), inChina: $where !== 'same');
            $where === 'left' && $writer->move($delivery, 'in_transfer');

            return "On {$delivery->name()}";
        })
            ->modalHeading('Put on a delivery')
            ->fillForm(function (array $arguments) use ($deal): array {
                $loose = self::itemsFor($deal($arguments));
                $items = isset($arguments['line']) ? $loose->whereIn('id', (array) $arguments['line']) : $loose;
                $delivery = (string) ($this->openDeliveries()->firstWhere('status', 'awaiting')->id ?? 'new:sea');

                return [
                    'items' => $items->pluck('id')->all(),
                    'delivery' => $delivery,
                    'where' => match (true) {
                        (bool) ($arguments['left'] ?? false) => 'left',
                        $items->isNotEmpty() && $items->every(fn (DealLine $line) => $line->in_china_at !== null) => 'in_china',
                        default => 'same',
                    },
                    'days' => self::usualDays($delivery),
                ];
            })
            ->schema(fn (array $arguments) => [
                self::items(self::itemsFor($deal($arguments)))->required()->live(),
                ToggleButtons::make('delivery')->label('Which delivery')->inline()->required()->markAsRequired(false)->live()
                    ->options(fn () => $this->openDeliveries()->mapWithKeys(fn (Consignment $delivery) => [$delivery->id => $delivery->name().', '.lcfirst($delivery->stateWords())])->all() + self::NEW_ONES)
                    ->afterStateUpdated(fn (Set $set, mixed $state) => $set('days', self::usualDays((string) $state))),
                Box::says(function (Get $get) use ($arguments, $deal): ?string {
                    $delivery = $get('delivery');

                    return Consignment::batteries(is_numeric($delivery) ? (string) $this->openDeliveries()->find($delivery)?->mode : Str::after((string) $delivery, 'new:'),
                        $deal($arguments)->lines->whereIn('id', $get('items')));
                })->color('warning'),
                Box::number('days')->label('Days it takes')->helperText('Only for you: Home tells you when they have passed')
                    ->visible(fn (Get $get) => ! is_numeric($get('delivery'))),
                ToggleButtons::make('where')->label('Where the goods are')->inline()->required()->markAsRequired(false)
                    ->options(['same' => 'Still coming from the supplier', 'in_china' => 'At the cargo company in China', 'left' => 'On the way already'])
                    ->visible(fn (Get $get) => ! is_numeric($get('delivery')) || $this->openDeliveries()->find($get('delivery'))?->status === 'awaiting'),
            ]);
    }

    protected function ownCargoAction(): Action
    {
        $deal = fn (array $about) => Deal::with('lines.consignment')->findOrFail($about['deal']);
        // opened from the button: the one this order has already, if its goods are still being collected
        $delivery = fn (array $about): ?Consignment => isset($about['delivery']) ? Consignment::findOrFail($about['delivery'])
            : $deal($about)->consignments()->where('arranged_by', 'client')->where('status', 'awaiting')->first();

        return $this->popUp('ownCargo', function (array $data, Deal $deal, array $arguments) use ($delivery): string {
            $writer = app(ConsignmentWriter::class);
            $cargo = $delivery($arguments) ?? $writer->open(['arranged_by' => 'client']);
            $cargo->update(['cargo_name' => trim((string) $data['cargo_name']) ?: null]);
            if (isset($arguments['delivery']) && $this->takeOffTheRest($deal, $cargo, $data['items'])) {
                return 'Saved';
            }
            $writer->put($cargo, $deal->lines()->findMany($data['items']));
            $writer->charge($deal, $cargo, 'handling', 'typed', $data['fee']);

            return 'Saved';
        })
            ->modalHeading("The client's own cargo")
            ->modalDescription("The goods go to their cargo's warehouse in China, and your work is done.")
            ->fillForm(function (array $arguments) use ($deal, $delivery): array {
                $cargo = $delivery($arguments);
                $fee = $cargo?->charges()->where('deal_id', $arguments['deal'])->first();

                return [
                    'items' => self::itemsFor($deal($arguments), $arguments['delivery'] ?? null)
                        ->filter(fn (DealLine $line) => $line->consignment?->id === ($arguments['delivery'] ?? null))->pluck('id')->all(),
                    'cargo_name' => $cargo->cargo_name ?? Consignment::query()->whereNotNull('cargo_name')
                        ->whereRelation('deals', 'customer_id', $deal($arguments)->customer_id)->latest('id')->value('cargo_name'),
                    'fee' => $fee ? Typed::shown($fee->amount) : null,
                ];
            })
            ->schema(fn (array $arguments) => [
                TextInput::make('cargo_name')->label('Their cargo company')->maxLength(255)->autocomplete(false)
                    ->datalist(fn () => Consignment::query()->whereNotNull('cargo_name')->distinct()->pluck('cargo_name')->all()),
                self::items(self::itemsFor($deal($arguments), $arguments['delivery'] ?? null))->required(! isset($arguments['delivery'])),
                Box::number('fee')->label('Your fee for handling')->placeholder('None')->suffix($deal($arguments)->sell_currency === 'IQD' ? 'IQD' : '$'),
            ]);
    }

    /** One order's part of a delivery: its items, what it costs me and what the client pays. */
    protected function deliveryMoneyAction(): Action
    {
        $deal = fn (array $about) => Deal::with(['lines.consignment', 'consignments', 'charges'])->findOrFail($about['deal']);

        return $this->popUp('deliveryMoney', function (array $data, Deal $deal, array $arguments): string {
            $this->saveDelivery($data, $deal, $arguments);

            return 'Saved';
        })
            ->modalHeading(fn (array $arguments) => Consignment::findOrFail($arguments['delivery'])->name().', '.(Deal::findOrFail($arguments['deal'])->customer->name ?? 'Client deleted'))
            ->fillForm(function (array $arguments) use ($deal): array {
                $deal = $deal($arguments);
                $delivery = $deal->consignments->find($arguments['delivery']) ?? Consignment::findOrFail($arguments['delivery']);
                $charge = $deal->charges->firstWhere('consignment_id', $delivery->id);
                $known = $delivery->pivot?->share_is_manual || (float) $delivery->pivot?->freight_share > 0;

                return [
                    'items' => $deal->lines->where('consignment_id', $delivery->id)->whereNull('handed_over_at')->pluck('id')->all(),
                    'cost' => $known ? Typed::shown($delivery->pivot->freight_share) : null,
                    'currency' => $delivery->freight_currency ?: 'USD',
                    'real' => $delivery->is_real_cost || ($arguments['real'] ?? false) ? 'real' : 'guess',
                    'price' => $charge && $charge->method !== 'exact' ? Typed::shown($charge->method === 'typed' ? $charge->amount : $charge->method_value) : null,
                    'method' => $charge->method ?? 'typed',
                    'quantity' => $charge?->method_quantity ? Typed::shown($charge->method_quantity) : null,
                ];
            })
            ->schema(function (array $arguments) use ($deal): array {
                $order = $deal($arguments);
                $delivery = Consignment::withCount('deals')->findOrFail($arguments['delivery']);
                $signs = ['USD' => '$', 'IQD' => 'IQD', 'CNY' => '¥'];
                $sign = $order->sell_currency === 'IQD' ? 'IQD' : '$';

                return [
                    // the currency is the one of the bill: with other orders on it, it is not this order's to change
                    Box::money('cost', $delivery->deals_count > 1 ? array_intersect_key($signs, [$delivery->freight_currency ?: 'USD' => true]) : $signs, required: false, live: true)->label('It costs me'),
                    ToggleButtons::make('real')->label('My cost is')->hiddenLabel()->options(['guess' => 'A guess', 'real' => 'The real cost'])->grouped()->required(),
                    FusedGroup::make([
                        Box::number('price')->label('Amount')->hiddenLabel()->live()
                            ->disabled(fn (Get $get) => $get('method') === 'exact')->placeholder(fn (Get $get) => $get('method') === 'exact' ? 'The same as' : null),
                        Select::make('method')->label('How it is counted')->hiddenLabel()->selectablePlaceholder(false)->required()->markAsRequired(false)->live()
                            ->afterStateUpdated(fn (Set $set, string $state) => $state === 'exact' && $set('price', null))
                            ->options(['typed' => "{$sign} in all", 'cost_plus_percent' => '% on my cost', 'cost_plus_amount' => "{$sign} on my cost",
                                'per_kg' => "{$sign} for 1 kg", 'per_cbm' => "{$sign} for 1 CBM", 'exact' => 'My cost']),
                    ])->label('The client pays')->columns(['default' => 2]),
                    Box::number('quantity')->label(fn (Get $get) => $get('method') === 'per_kg' ? 'How many kg' : 'How many CBM')->live()
                        ->visible(fn (Get $get) => in_array($get('method'), ['per_kg', 'per_cbm'], true)),
                    Box::says(fn () => $this->afterDelivery($arguments)),
                    self::items(self::itemsFor($order, $delivery->id))->label('Its items')->live(),
                ];
            });
    }

    /** {deal, delivery}: only which items, for an order of the old ERP. For its last delivery the rest is ticked already. */
    protected function itsItemsAction(): Action
    {
        $deal = fn (array $about) => Deal::with(['lines.consignment', 'consignments'])->findOrFail($about['deal']);

        return $this->popUp('itsItems', function (array $data, Deal $deal, array $arguments): string {
            app(ConsignmentWriter::class)->put(Consignment::findOrFail($arguments['delivery']), $deal->lines()->findMany($data['items']));

            return 'Saved';
        })
            ->modalHeading(fn (array $arguments) => 'What went on '.Consignment::findOrFail($arguments['delivery'])->name().'?')
            ->fillForm(fn (array $arguments) => ['items' => $deal($arguments)->emptyDeliveries()->count() === 1 ? self::itemsFor($deal($arguments))->pluck('id')->all() : []])
            ->schema(fn (array $arguments) => [self::items(self::itemsFor($deal($arguments)))->required()->markAsRequired(false)]);
    }

    /** {delivery?}: a new one, or the facts of one that is there. */
    protected function deliveryAction(): Action
    {
        $known = fn (array $about): ?Consignment => isset($about['delivery']) ? Consignment::findOrFail($about['delivery']) : null;
        $own = fn (array $arguments): bool => $known($arguments)?->arranged_by === 'client';

        return $this->popUp('delivery', function (array $data, ?Deal $deal, array $arguments) use ($known): string|Notification {
            $delivery = $known($arguments);
            if ($arguments['delete'] ?? false) {
                $this->redirect(DeliveriesPage::getUrl(panel: 'new'), navigate: true);

                return $this->remove($delivery, $delivery->name());
            }

            $facts = [];
            foreach (['mode' => 'mode', 'tracking_number' => 'tracking_number', 'days' => 'expected_days', 'left' => 'shipped_at', 'arrived' => 'arrived_at', 'cargo_name' => 'cargo_name', 'notes' => 'notes'] as $box => $fact) {
                array_key_exists($box, $data) && $facts[$fact] = $data[$box];
            }
            if ($delivery !== null) {
                app(ConsignmentWriter::class)->save($delivery, $facts);

                return 'Saved';
            }
            $delivery = app(ConsignmentWriter::class)->open($facts);
            $this->redirect(DeliveryPage::getUrl(['delivery' => $delivery->id], panel: 'new'), navigate: true);

            return "{$delivery->name()} started";
        })
            ->modalHeading(fn (array $arguments) => $known($arguments)?->name() ?? 'New delivery')
            ->modalSubmitActionLabel(fn (array $arguments) => $known($arguments) ? 'Save' : 'Start the delivery')
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['delivery'])))
            ->fillForm(function (array $arguments) use ($known): array {
                $delivery = $known($arguments);

                return $delivery === null ? ['mode' => 'sea', 'tracking_number' => null, 'days' => self::usualDays('new:sea')] : [
                    'mode' => $delivery->mode, 'days' => $delivery->expected_days, 'tracking_number' => $delivery->typedNumber(), 'cargo_name' => $delivery->cargo_name,
                    'left' => $delivery->shipped_at?->toDateString(), 'arrived' => $delivery->arrived_at?->toDateString(), 'notes' => $delivery->notes,
                ];
            })
            ->schema(fn (array $arguments) => $own($arguments) ? [
                TextInput::make('cargo_name')->label('Their cargo company')->maxLength(255)->autocomplete(false),
                Box::note(),
            ] : [
                ToggleButtons::make('mode')->label('How it goes')->inline()->required()->markAsRequired(false)->live()
                    ->options(['sea' => 'By sea', 'air_no_battery' => 'By air', 'air_battery' => 'By air with battery'])
                    ->afterStateUpdated(fn (Set $set, string $state) => isset($arguments['delivery']) || $set('days', self::usualDays("new:{$state}"))),
                Box::number('days')->label('Days it takes')->helperText('Only for you: Home tells you when they have passed'),
                DatePicker::make('left')->label('Left China')->required()->markAsRequired(false)
                    ->visible(in_array($known($arguments)?->status, ['in_transfer', 'arrived', 'delivered'], true)),
                DatePicker::make('arrived')->label('Arrived')->required()->markAsRequired(false)
                    ->visible(in_array($known($arguments)?->status, ['arrived', 'delivered'], true)),
                TextInput::make('tracking_number')->label('Number from the cargo company')->maxLength(100)->placeholder('Leave it empty and the ERP gives it a name')->autocomplete(false),
                Box::note()->visible(isset($arguments['delivery'])),
            ]);
    }

    /** {delivery}: the goods of every open order that are on no delivery yet, to tick in one list; what waits in China first. */
    protected function addGoodsAction(): Action
    {
        $loose = fn (): Collection => once(fn () => DealLine::query()->loose()->whereRelation('deal', 'status', '!=', 'cancelled')
            ->with(['deal.customer', 'consignment'])->latest('deal_id')->orderBy('display_order')->get()
            ->sortBy(fn (DealLine $line) => $line->in_china_at ? 0 : ($line->bought_at ? 1 : 2)));

        return $this->popUp('addGoods', function (array $data, ?Deal $deal, array $arguments): string|Notification {
            [$writer, $delivery] = [app(ConsignmentWriter::class), Consignment::findOrFail($arguments['delivery'])];
            if ($was = $arguments['was'] ?? null) {
                $writer->takeOff($delivery->lines()->findMany(array_keys($was)));
                DealLine::query()->with('consignment')->loose()->findMany(array_keys($was))
                    ->groupBy(fn (DealLine $line) => $was[$line->id])->each(fn (Collection $lines, string $step) => ItemSteps::move($lines, $step));

                return "Taken off {$delivery->name()}";
            }
            $goods = DealLine::query()->with('consignment')->loose()->findMany($data['items']);
            $was = $goods->mapWithKeys(fn (DealLine $line) => [$line->id => ItemSteps::of($line)])->all();
            $writer->put($delivery, $goods);

            return Notification::make()->success()->title(($goods->count() === 1 ? $goods->first()->label() : "{$goods->count()} items")." on {$delivery->name()}")
                ->actions([self::undo('addGoods', ['delivery' => $delivery->id, 'was' => $was])]);
        })
            ->modalHidden(fn (array $arguments) => isset($arguments['was']))
            ->modalHeading(fn (array $arguments) => 'Add goods to '.Consignment::findOrFail($arguments['delivery'])->name())
            ->modalSubmitAction(fn (Action $action) => $loose()->isEmpty() ? false : $action->label('Add them'))
            ->schema(fn (array $arguments) => isset($arguments['was']) ? [] : ($loose()->isEmpty() ? [Text::make('No goods are waiting: every item is on a delivery or handed over.')] : [
                self::items($loose())->required()->markAsRequired(false)->searchable($loose()->count() > 6)->searchPrompt('Client, order or item')
                    ->descriptions($loose()->mapWithKeys(fn (DealLine $line) => [$line->id => implode(', ', [
                        $line->deal->customer->name ?? 'Client deleted', $line->deal->number, lcfirst(ItemSteps::name($line)),
                    ])])->all()),
            ]));
    }

    /** {delivery, to} or {lines, to}: one press to the next step. Asks nothing, and Undo takes back only what the press did. */
    protected function stepAction(): Action
    {
        return $this->popUp('step', function (array $data, ?Deal $deal, array $arguments): Notification {
            $to = $arguments['to'];
            if (isset($arguments['delivery'])) {
                $delivery = Consignment::findOrFail($arguments['delivery']);
                [$from, $theirs] = [$delivery->status, $delivery->arranged_by === 'client'];
                $waiting = $delivery->lines()->whereNull('handed_over_at')->pluck('id')->all();
                app(ConsignmentWriter::class)->move($delivery, $to);
                // what was collected before this press stays collected
                $back = $to === 'delivered' && $waiting !== [] && ($from === 'arrived' || $theirs)
                    ? ['lines' => $waiting, 'to' => 'arrived'] : ['delivery' => $delivery->id, 'to' => $from];
                $says = match ($to) {
                    'awaiting' => "{$delivery->name()} is collecting in China",
                    'in_transfer' => "{$delivery->name()} is on the way",
                    'arrived' => "{$delivery->name()} arrived",
                    'delivered' => $theirs ? 'Given to '.($delivery->cargo_name ?: 'their cargo') : "{$delivery->name()} is handed over",
                };
            } else {
                $lines = DealLine::query()->with('consignment')->findMany($arguments['lines']);
                $back = ['lines' => $lines->modelKeys(), 'to' => ItemSteps::of($lines->firstOrFail())];
                ItemSteps::move($lines, $to);
                $says = ($lines->count() === 1 ? $lines->first()->label() : "{$lines->count()} items").': '.lcfirst(ItemSteps::name($lines->first()->fresh('consignment')));
            }

            return Notification::make()->success()->title($says)->actions([self::undo('step', $back)]);
        })->modalHidden();
    }

    /** @return Collection<int, DealLine> not handed over yet, and on no delivery or on this one */
    private static function itemsFor(Deal $deal, ?int $delivery = null): Collection
    {
        return $deal->lines->whereNull('handed_over_at')->filter(fn (DealLine $line) => in_array($line->consignment?->id, [null, $delivery], true));
    }

    /** @param  Collection<int, DealLine>  $lines */
    private static function items(Collection $lines): CheckboxList
    {
        return CheckboxList::make('items')->label('Items')->bulkToggleable($lines->count() > 3)
            ->options($lines->mapWithKeys(fn (DealLine $line) => [$line->id => $line->label()])->all())
            ->dehydrateStateUsing(fn (?array $state) => array_map(intval(...), $state ?? []));
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Consignment> */
    private function openDeliveries(): Collection
    {
        return once(fn () => Consignment::query()->inTransit()->where('arranged_by', '!=', 'client')->orderBy('id')->get());
    }

    /** What the last one took. */
    private static function usualDays(string $delivery): ?int
    {
        return is_numeric($delivery) ? null : ConsignmentWriter::suggestedDays(Str::after($delivery, 'new:'));
    }

    /** Unticked: this order's other items come off. True when that was its last one: then its cost and its price are gone too. */
    private function takeOffTheRest(Deal $deal, Consignment $delivery, array $kept): bool
    {
        $writer = app(ConsignmentWriter::class);
        $on = $deal->lines()->where('consignment_id', $delivery->id)->get();
        $off = $on->whereNull('handed_over_at')->whereNotIn('id', $kept);
        $last = $kept === [] && $off->isNotEmpty() && $off->count() === $on->count();
        if ($last) {
            $deal->charges()->where('consignment_id', $delivery->id)->get()->each->delete();
            $writer->part($delivery, $deal, null);
        }
        $writer->takeOff($off);

        return $last;
    }

    /** Writes what the pop-up of one delivery holds. Also tried out before saving, to say what is earned on it. */
    private function saveDelivery(array $typed, Deal $deal, array $about): void
    {
        $writer = app(ConsignmentWriter::class);
        $delivery = Consignment::findOrFail($about['delivery']);
        $items = array_map(intval(...), $typed['items'] ?? []);
        if ($this->takeOffTheRest($deal, $delivery, $items)) {
            return;
        }
        $writer->put($delivery, $deal->lines()->loose()->findMany($items));

        [$cost, $real] = [Typed::number($typed['cost'] ?? null), $typed['real'] === 'real'];
        if ($delivery->deals()->count() === 1) {
            $writer->bill($delivery, $cost, $typed['currency'], $real);
        } else {
            $writer->part($delivery, $deal, $cost);
            $delivery->refresh()->is_real_cost === $real || $writer->bill($delivery, $delivery->freight_amount, $delivery->freight_currency ?: 'USD', $real);
        }
        $writer->charge($deal, $delivery->refresh(), 'delivery', $typed['method'], Typed::number($typed['price'] ?? null), Typed::number($typed['quantity'] ?? null));
    }

    private function afterDelivery(array $about): ?string
    {
        $typed = $this->typed();

        return $typed === [] ? null : once(fn () => $this->tryOut(function () use ($typed, $about): ?string {
            $this->saveDelivery($typed, Deal::findOrFail($about['deal']), $about);
            $deal = Deal::with(['charges', 'consignments'])->findOrFail($about['deal']);
            $charge = $deal->charges->first(fn (DealCharge $charge) => $charge->consignment_id === (int) $about['delivery'] && (float) $charge->amount > 0);
            if ($charge === null) {
                return null;
            }
            $cost = $deal->consignments->find($about['delivery'])?->pivot->freight_share_base ?? 0;
            $earned = Pricing::cash(Money::of($charge->amount_base, 'USD')->minus(Money::of($cost, 'USD')));

            return 'The client pays '.Pricing::cash($charge->money($deal->sell_currency))->short().'. '.match (true) {
                ! (float) $cost => 'Your cost is not typed yet',
                $earned->isNegative() => "You lose {$earned->absolute()->short()} on it",
                default => "You earn {$earned->short()} on it",
            };
        }));
    }
}
