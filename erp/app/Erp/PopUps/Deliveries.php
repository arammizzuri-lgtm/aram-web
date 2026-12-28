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
use Closure;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Which item goes with which delivery, what that costs, and what the client pays for it. */
trait Deliveries
{
    private const NEW_ONES = ['new:sea' => 'New, by sea', 'new:air_no_battery' => 'New, by air', 'new:air_battery' => 'New, by air with battery'];

    protected function putOnAction(): Action
    {
        $deal = fn (array $about) => Deal::with('lines.consignment')->findOrFail($about['deal']);

        return $this->popUp('putOn', function (array $data, Deal $deal): string {
            $writer = app(ConsignmentWriter::class);
            $number = $data['tracking_number'] ?? null;
            if (is_numeric($data['delivery'])) {
                $delivery = Consignment::findOrFail($data['delivery']);
                $delivery = blank($number) ? $delivery : $writer->named($delivery, $number);
            } else {
                $delivery = Consignment::ofNumber($number)
                    ?? $writer->open(['mode' => Str::after($data['delivery'], 'new:'), 'expected_days' => $data['days'] ?? null, 'tracking_number' => $number]);
            }
            if ($delivery->status === 'delivered') {
                throw new InvalidArgumentException("{$delivery->name()} is handed over already");
            }
            $where = $data['where'] ?? 'same';
            $delivery = $writer->put($delivery, $deal->lines()->findMany($data['items']), inChina: $where !== 'same');
            $where === 'left' && $delivery->status === 'awaiting' && $writer->move($delivery, 'in_transfer');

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
                self::batch()->visible(fn (Get $get) => ! is_numeric($get('delivery')) || $this->openDeliveries()->find($get('delivery'))?->typedNumber() === null),
                self::joins('The goods join it', fn (Get $get) => is_numeric($get('delivery')) ? (int) $get('delivery') : null),
                Box::number('days')->label('Days it takes')->helperText('Only for you: Home tells you when they have passed')
                    ->visible(fn (Get $get) => ! is_numeric($get('delivery')) && Consignment::ofNumber($get('tracking_number')) === null),
                ToggleButtons::make('where')->label('Where the goods are')->inline()->required()->markAsRequired(false)
                    ->options(['same' => 'Still coming from the supplier', 'in_china' => 'At the cargo company in China', 'left' => 'On the way already'])
                    ->visible(fn (Get $get) => (is_numeric($get('delivery')) ? $this->openDeliveries()->find($get('delivery')) : Consignment::ofNumber($get('tracking_number')))?->status !== 'in_transfer'),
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
                            ->afterStateUpdated(function (Set $set, string $state) use ($order, $delivery): void {
                                $state === 'exact' && $set('price', null);
                                $size = in_array($state, ['per_kg', 'per_cbm'], true) ? $order->consignments->find($delivery->id)?->pivot->{Str::after($state, 'per_')} : null;
                                $size === null || $set('quantity', Typed::shown($size));
                            })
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
            foreach (['mode' => 'mode', 'tracking_number' => 'tracking_number', 'days' => 'expected_days', 'due' => 'due_at', 'left' => 'shipped_at', 'arrived' => 'arrived_at', 'cargo_name' => 'cargo_name', 'notes' => 'notes'] as $box => $fact) {
                array_key_exists($box, $data) && $facts[$fact] = $data[$box];
            }
            if ($delivery !== null) {
                $writer = app(ConsignmentWriter::class);
                $writer->save($delivery, Arr::except($facts, 'tracking_number'));
                $now = array_key_exists('tracking_number', $facts) ? $writer->named($delivery, $facts['tracking_number']) : $delivery;
                if ($now->is($delivery)) {
                    return 'Saved';
                }
                $this->redirect(DeliveryPage::getUrl(['delivery' => $now->id], panel: 'new'), navigate: true);

                return "Its goods are on {$now->name()} now";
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
                    'mode' => $delivery->mode, 'days' => $delivery->expected_days, 'due' => $delivery->due_at?->toDateString(), 'tracking_number' => $delivery->typedNumber(), 'cargo_name' => $delivery->cargo_name,
                    'left' => $delivery->shipped_at?->toDateString(), 'arrived' => $delivery->arrived_at?->toDateString(), 'notes' => $delivery->notes,
                ];
            })
            ->schema(fn (array $arguments) => $own($arguments) ? [
                TextInput::make('cargo_name')->label('Their cargo company')->maxLength(255)->autocomplete(false),
                Box::note(),
            ] : [
                ToggleButtons::make('mode')->label('How it goes')->inline()->required()->markAsRequired(false)->live()
                    ->options(Consignment::WAYS)
                    ->afterStateUpdated(fn (Set $set, string $state) => isset($arguments['delivery']) || $set('days', self::usualDays("new:{$state}"))),
                self::batch(),
                isset($arguments['delivery']) ? self::joins('Saving puts the goods of this one on it', fn () => $arguments['delivery'])
                    : self::joins('Open it instead of starting a new one', fn () => null),
                Box::number('days')->label('Days it takes')->helperText('Only for you: Home tells you when they have passed'),
                self::due()->visible(! in_array($known($arguments)?->status, ['arrived', 'delivered'], true)),
                DatePicker::make('left')->label('Left China')->required()->markAsRequired(false)
                    ->visible(in_array($known($arguments)?->status, ['in_transfer', 'arrived', 'delivered'], true)),
                DatePicker::make('arrived')->label('Arrived')->required()->markAsRequired(false)
                    ->visible(in_array($known($arguments)?->status, ['arrived', 'delivered'], true)),
                Box::note()->visible(isset($arguments['delivery'])),
            ]);
    }

    /** {delivery, to?, here?}: what its card in the app of the cargo company says. "to" is the step that was pressed, "here" the page of this delivery. */
    protected function cargoAction(): Action
    {
        $delivery = fn (array $about): Consignment => Consignment::findOrFail($about['delivery']);

        return $this->popUp('cargo', function (array $data, ?Deal $deal, array $arguments) use ($delivery): string|Notification {
            $writer = app(ConsignmentWriter::class);
            $was = $delivery($arguments);
            $before = ItemSteps::remember($was->allLines()->get(), collect([$was]));
            $moves = $data['where'] !== $was->step();
            $moves && $writer->move($was, $data['where']);
            array_key_exists('due', $data) && $writer->save($was, ['due_at' => $data['due']]);
            $now = $writer->named($was, $data['tracking_number']);

            if (! $now->is($was)) {
                ($arguments['here'] ?? false) && $this->redirect(DeliveryPage::getUrl(['delivery' => $now->id], panel: 'new'), navigate: true);

                return "Its goods are on {$now->name()} now";
            }

            return $moves ? Notification::make()->success()->title(self::saysWhere($now))
                ->actions([self::undo('step', ['was' => $before, 'delivery' => $now->id, 'to' => $data['where']])]) : 'Saved';
        })
            ->modalHeading(fn (array $arguments) => $delivery($arguments)->name())
            ->modalDescription('What does the cargo app say about it?')
            ->fillForm(fn (array $arguments): array => [
                'tracking_number' => $delivery($arguments)->typedNumber(),
                'where' => $arguments['to'] ?? $delivery($arguments)->step(),
                'due' => $delivery($arguments)->due_at?->toDateString(),
            ])
            ->schema(fn (array $arguments) => [
                self::batch(),
                self::joins('Saving puts the goods of this one on it', fn () => $arguments['delivery']),
                ToggleButtons::make('where')->label('Where it is')->inline()->required()->markAsRequired(false)->live()
                    ->options(Arr::except(Consignment::STEPS, array_filter(['delivered', $delivery($arguments)->status === 'awaiting' && ! isset($arguments['to']) ? null : 'awaiting']))),
                self::due()->visible(fn (Get $get) => $get('where') !== 'arrived'),
            ]);
    }

    /** What a button "It left China" and the like does: one press, or the pop-up when the batch number is still to be typed. */
    public static function moves(Consignment $delivery, string $to, bool $here = false): string
    {
        $about = ['delivery' => $delivery->id, 'to' => $to];

        return in_array($to, ['in_transfer', 'customs'], true) && $delivery->status === 'awaiting' && $delivery->typedNumber() === null
            ? self::opens('cargo', $about + ($here ? ['here' => true] : [])) : self::opens('step', $about);
    }

    private static function batch(): TextInput
    {
        return TextInput::make('tracking_number')->label('Batch number')->placeholder('Like 1894, from the cargo app')
            ->helperText('You can leave it empty and type it later')->maxLength(100)->autocomplete(false)->live(onBlur: true);
    }

    private static function due(): DatePicker
    {
        return DatePicker::make('due')->label('It arrives on')->helperText('The date in the cargo app. Change it here when it moves');
    }

    /** The number belongs to a batch that is there already: what happens then. @param Closure(Get): ?int $but the delivery itself */
    private static function joins(string $then, Closure $but): Text
    {
        return Box::says(function (Get $get) use ($then, $but): ?string {
            $batch = Consignment::ofNumber($get('tracking_number'));

            return $batch === null || $batch->id === $but($get) ? null : "{$batch->name()} is there already, ".lcfirst($batch->stateWords()).". {$then}.";
        });
    }

    private static function saysWhere(Consignment $delivery): string
    {
        return match ($delivery->step()) {
            'awaiting' => "{$delivery->name()} is collecting in China",
            'in_transfer' => "{$delivery->name()} is on the way",
            'customs' => "{$delivery->name()} is at customs",
            'arrived' => "{$delivery->name()} arrived",
            'delivered' => $delivery->arranged_by === 'client' ? 'Given to '.($delivery->cargo_name ?: 'their cargo') : "{$delivery->name()} is handed over",
        };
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

    /** {delivery, to} or {lines, to}: one press to the next step. Asks nothing, and Undo ({…, was}) takes back only what the press did. */
    protected function stepAction(): Action
    {
        return $this->popUp('step', function (array $data, ?Deal $deal, array $arguments): Notification {
            $delivery = isset($arguments['delivery']) ? Consignment::findOrFail($arguments['delivery']) : null;
            $lines = ($delivery?->allLines() ?? DealLine::query()->whereKey($arguments['lines']))->with('consignment')->get();
            $was = ItemSteps::remember($lines, $delivery ? collect([$delivery]) : $lines->pluck('consignment')->filter()->unique('id'));

            match (true) {
                isset($arguments['was']) => ItemSteps::putBack($arguments['was']),
                $delivery !== null => app(ConsignmentWriter::class)->move($delivery, $arguments['to']),
                default => ItemSteps::move($lines, $arguments['to']),
            };

            if ($delivery !== null) {
                $says = self::saysWhere($delivery->refresh());
            } else {
                $steps = $lines->fresh('consignment')->toBase()->map(fn (DealLine $line) => lcfirst(ItemSteps::name($line)))->unique();
                $says = ($lines->count() === 1 ? $lines->first()->label() : "{$lines->count()} items").': '.(isset($arguments['was']) && $steps->count() > 1 ? 'as before' : $steps->first());
            }

            return Notification::make()->success()->title($says)->actions([self::undo('step', ['was' => $was] + $arguments)]);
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
