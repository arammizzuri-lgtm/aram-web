<?php

namespace App\Erp\PopUps;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Services\Currency\LastRate;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\ServiceWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/** What the owner charges for beside goods: a service. */
trait Services
{
    /** {client} for a new one, {charge} for one that is saved. */
    protected function chargeAction(): Action
    {
        $saved = fn (array $about): ?DealCharge => isset($about['charge'])
            ? DealCharge::withTrashed()->with(['deal.customer', 'expense'])->where('kind', 'service')->findOrFail($about['charge']) : null;
        $client = fn (array $about): Customer => $saved($about)?->deal->customer ?? Customer::query()->findOrFail($about['client'] ?? null);

        return $this->popUp('charge', function (array $data, ?Deal $deal, array $arguments) use ($saved, $client): string|Notification {
            [$writer, $charge] = [app(ServiceWriter::class), $saved($arguments)];

            if ($arguments['back'] ?? false) {
                $charge->trashed() && $writer->bringBack($charge);

                return "{$charge->name()} is back";
            }
            if ($arguments['delete'] ?? false) {
                $charge->trashed() || $writer->remove($charge);

                return Notification::make()->success()->title("{$charge->name()} deleted")->actions([self::undo('charge', ['charge' => $charge->id])]);
            }
            $charge = $writer->save($client($arguments), $data, $charge);

            return $charge->name().(isset($arguments['charge']) ? ' saved' : ', '.Pricing::cash($charge->money($charge->deal->sell_currency))->short().' charged');
        })
            ->modalHidden(fn (array $arguments) => ($arguments['back'] ?? false) || ($arguments['delete'] ?? false))
            ->modalHeading(fn (array $arguments) => isset($arguments['charge']) ? "{$saved($arguments)->name()}, {$client($arguments)->name}" : "Charge {$client($arguments)->name}")
            ->modalDescription(fn (array $arguments) => isset($arguments['charge']) ? null : 'It comes off their balance at once. The invoice is ready too: send it, or leave it.')
            ->modalSubmitActionLabel(fn (array $arguments) => isset($arguments['charge']) ? 'Save' : 'Charge')
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['charge'])))
            ->fillForm(function (array $arguments) use ($saved, $client): array {
                [$charge, $rate] = [$saved($arguments), fn (string $currency) => ($last = app(LastRate::class)->of($currency)) === null ? null : Typed::shown($last)];
                $known = $charge === null ? null : array_search($charge->label, array_column(ServiceWriter::KINDS, 0), true);

                return [
                    'service' => match ($known) {
                        null => null, false => 'own', default => array_keys(ServiceWriter::KINDS)[$known]
                    },
                    'own' => $known === false ? $charge->label : null,
                    'amount' => $charge ? Typed::shown($charge->amount) : null,
                    'currency' => ($charge ? $charge->deal->sell_currency : $client($arguments)->default_currency) === 'IQD' ? 'IQD' : 'USD',
                    'cost' => $charge?->expense ? Typed::shown($charge->expense->amount) : null,
                    'cost_currency' => $charge?->expense->currency ?? 'USD',
                    'rate' => (float) $charge?->deal->iqd_usd_rate ? Typed::shown($charge->deal->iqd_usd_rate) : $rate('IQD'),
                    'yuan' => (float) $charge?->deal->rmb_usd_rate ? Typed::shown($charge->deal->rmb_usd_rate) : $rate('CNY'),
                    'order' => $charge && ! $charge->deal->is_service ? $charge->deal_id : null,
                    'date' => ($charge === null ? Kurdistan::today() : $charge->invoiceLines()->with('invoice')->latest('id')->first()?->invoice->invoice_date ?? $charge->deal->deal_date)->toDateString(),
                ];
            })
            ->schema(function (array $arguments) use ($client): array {
                // an order has its rates already
                $asks = fn (string $currency, string ...$boxes) => fn (Get $get): bool => blank($get('order')) && in_array($currency, array_map(fn (string $box) => $get($box), $boxes), true);

                return [
                    ToggleButtons::make('service')->label('What for')->options(array_map(fn (array $names) => $names[0], ServiceWriter::KINDS) + ['own' => 'Something else'])->inline()->required()->live(),
                    TextInput::make('own')->label('What is it?')->helperText('It stands like this on the invoice.')->maxLength(255)->autocomplete(false)->required()->extraInputAttributes(['dir' => 'auto'])
                        ->visible(fn (Get $get) => $get('service') === 'own'),
                    Box::money('amount', ['USD' => '$', 'IQD' => 'IQD'], live: true)->label('They pay'),
                    Box::money('cost', ['USD' => '$', 'IQD' => 'IQD', 'CNY' => '¥'], 'cost_currency', required: false, live: true)->label('It costs me (only if it does)'),
                    Box::number('rate')->label('Dinars for $1')->required()->live()->visible($asks('IQD', 'currency', 'cost_currency')),
                    Box::number('yuan')->label('Yuan for $1')->required()->live()->visible($asks('CNY', 'cost_currency')),
                    Select::make('order')->label('Belongs to an order')->placeholder('No, by itself')->native(false)->live()->disabled(isset($arguments['charge']))->dehydrated()
                        ->options(fn () => Deal::query()->orders()->where('customer_id', $client($arguments)->id)->whereNot('status', 'cancelled')->latest('deal_date')->latest('id')->limit(50)->get()
                            ->mapWithKeys(fn (Deal $deal) => [$deal->id => Box::orderName($deal)])->all())
                        ->afterStateUpdated(fn (Set $set, mixed $state) => blank($state) || $set('currency', Deal::find($state)?->sell_currency === 'IQD' ? 'IQD' : 'USD')),
                    Box::day(),
                    Box::says(fn (): ?string => $this->afterCharge($arguments)),
                ];
            });
    }

    /** "You earn $70 on it. Their balance then: $150 credit" */
    private function afterCharge(array $about): ?string
    {
        $typed = $this->typed();
        if (($about['back'] ?? false) || ! ($typed['service'] ?? null) || blank($typed['amount'] ?? null)) {
            return null;
        }

        return once(fn () => $this->tryOut(function () use ($typed, $about): string {
            foreach (['amount', 'cost', 'rate', 'yuan'] as $box) {
                $typed[$box] = Typed::number($typed[$box] ?? null);
            }
            $charge = isset($about['charge']) ? DealCharge::with('deal.customer')->findOrFail($about['charge']) : null;
            $client = $charge->deal->customer ?? Customer::query()->findOrFail($about['client']);
            $charge = app(ServiceWriter::class)->save($client, ['own' => ($typed['own'] ?? null) ?: '…'] + $typed, $charge);
            $earned = Pricing::cash(Money::of($charge->amount_base, 'USD')->minus(Money::of($charge->expense->base_amount ?? 0, 'USD')));
            $owes = app(CustomerAccount::class)->owes($client);

            return ($earned->isNegative() ? "You lose {$earned->absolute()->short()} on it. " : "You earn {$earned->short()} on it. ").'Then: '.CustomerAccount::sentence($client->name, $owes);
        }));
    }
}
