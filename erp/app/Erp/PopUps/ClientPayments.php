<?php

namespace App\Erp\PopUps;

use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Services\Currency\LastRate;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\PaymentWriter;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use InvalidArgumentException;

/** A client paid. */
trait ClientPayments
{
    protected function receivedAction(): Action
    {
        $gap = fn (array $about): ?Money => $this->afterPayment($about)['gap'] ?? null;

        return $this->popUp('received', function (array $data, ?Deal $deal, array $arguments): string|Notification {
            if ($arguments['delete'] ?? false) {
                return $this->remove(CustomerPayment::findOrFail($arguments['payment']), 'Payment');
            }
            $this->takeIn($data, $arguments);

            return 'Payment saved';
        })
            ->modalHeading(function (array $arguments): string {
                $payment = CustomerPayment::with('customer')->find($arguments['payment'] ?? null);
                $client = $payment?->customer ?? Deal::with('customer')->find($arguments['deal'] ?? null)?->customer ?? Customer::find($arguments['client'] ?? null);

                return match (true) {
                    $payment?->isRefund() => "Money back to {$client?->name}",
                    $client !== null => "{$client->name} paid me",
                    default => 'A client paid me',
                };
            })
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['payment'])))
            ->fillForm(fn (array $arguments) => self::paymentBoxes($arguments))
            ->schema(fn (array $arguments) => [
                ...array_intersect_key($arguments, ['deal' => 1, 'payment' => 1, 'client' => 1]) !== [] ? [] : [
                    Box::client()->required()->live()->afterStateUpdated(function (Set $set, mixed $state): void {
                        $set('currency', is_numeric($state) && Customer::find($state)?->default_currency === 'IQD' ? 'IQD' : 'USD');
                        $set('order', null);
                    }),
                ],
                Box::money('amount', ['USD' => '$', 'IQD' => 'IQD'], live: true),
                Box::number('rate')->label('Dinars for $1')->helperText('The rate of that day')->live()
                    ->visible(fn (Get $get) => $get('currency') === 'IQD' || self::paysDinars($arguments['client'] ?? $get('client'), $arguments)),
                Box::says(fn (Get $get) => $this->afterPayment($arguments)['words'] ?? self::owesNow($arguments, $get('client'))),
                Checkbox::make('all')->label('This pays all of it')->live()
                    ->helperText(fn () => ($gap = $gap($arguments)) ? Pricing::cash($gap->absolute())->short().($gap->isNegative() ? ' comes off your profit' : ' more profit for you') : null)
                    ->visible(fn () => $gap($arguments) !== null),
                Select::make('order')->label('For which order')->placeholder('The oldest unpaid first')->native(false)->live()
                    ->options(fn (Get $get) => self::ordersOf($arguments['client'] ?? $get('client'), $arguments))
                    ->visible(fn (Get $get) => count(self::ordersOf($arguments['client'] ?? $get('client'), $arguments)) > 1),
                Box::day(),
                Box::how(PaymentWriter::METHODS),
                Box::note(),
            ]);
    }

    private static function paymentBoxes(array $about): array
    {
        $last = CustomerPayment::query()->where('direction', 'in')->latest('id')->value('method');
        $payment = CustomerPayment::find($about['payment'] ?? null);
        $deal = Deal::find($about['deal'] ?? null);
        $rate = $payment?->exchange_rate ?? app(LastRate::class)->of('IQD');

        return [
            'client' => null,
            'amount' => $payment ? Typed::shown(ltrim($payment->amount, '-')) : null,
            'currency' => $payment?->currency ?? (($deal->sell_currency ?? Customer::find($about['client'] ?? null)?->default_currency) === 'IQD' ? 'IQD' : 'USD'),
            'rate' => $rate === null ? null : Typed::shown($rate),
            'all' => false,
            'order' => $payment ? $payment->deal_id : $deal?->id,
            'date' => ($payment?->paid_at ?? Kurdistan::today())->toDateString(),
            'method' => PaymentWriter::method($payment?->method ?? $last),
            'notes' => $payment?->notes,
        ];
    }

    /** Dollars that pay a dinar invoice need the rate of the day too. */
    private static function paysDinars(mixed $client, array $about): bool
    {
        $about = Deal::find($about['deal'] ?? null) ?? CustomerPayment::find($about['payment'] ?? null);

        return $about instanceof Deal && $about->sell_currency === 'IQD'
            || CustomerInvoice::query()->notPaid()->where('currency', 'IQD')->where('customer_id', $about->customer_id ?? (is_numeric($client) ? $client : null))->exists();
    }

    /** @return array<int, string> the orders of this client that are still open */
    private static function ordersOf(mixed $client, array $about): array
    {
        $payment = CustomerPayment::find($about['payment'] ?? null);
        $client = (Deal::find($about['deal'] ?? null) ?? $payment)->customer_id ?? (is_numeric($client) ? $client : null);

        return $client === null ? [] : once(fn () => Deal::query()->orders()->where('customer_id', $client)
            ->where(fn ($open) => $open->where(fn ($open) => $open->whereNull('closed_at')->whereNot('status', 'cancelled'))
                ->orWhereIn('id', [$payment?->deal_id, $about['deal'] ?? null]))
            ->with(['invoices.allocations', 'payments.allocations'])->latest('deal_date')->latest('id')->limit(50)->get()
            ->mapWithKeys(fn (Deal $deal) => [$deal->id => Box::orderName($deal).', '.lcfirst(CustomerAccount::words(CustomerAccount::ofOrder($deal)['left'])).' left'])
            ->all());
    }

    /** Writes the payment, or corrects it. Also tried out before saving, to say what is left after it. */
    private function takeIn(array $typed, array $about): CustomerPayment
    {
        $writer = app(PaymentWriter::class);
        $payment = CustomerPayment::find($about['payment'] ?? null);
        $deal = Deal::find($about['deal'] ?? null);
        $amount = Typed::number($typed['amount'] ?? null);
        (float) $amount > 0 || throw new InvalidArgumentException('Type the amount');
        $currency = $typed['currency'];
        $rate = $writer->rate(Typed::number($typed['rate'] ?? null));
        $order = array_key_exists('order', $typed) ? ($typed['order'] ?: null) : ($payment ? $payment->deal_id : $deal?->id);
        $day = $typed['date'] ?? Kurdistan::today()->toDateString();

        $payment = $payment
            ? $writer->amend($payment, ['amount' => $amount, 'currency' => $currency, 'exchange_rate' => $rate, 'deal_id' => $order,
                'paid_at' => $day, 'method' => $typed['method'], 'notes' => $typed['notes'] ?? null])
            : $writer->receive($deal->customer ?? Box::pickedClient($typed['client'] ?? $about['client'] ?? null), $amount, $currency, $rate, $day,
                method: $typed['method'], notes: $typed['notes'] ?? null, dealId: $order);

        return $typed['all'] ?? false ? $writer->paysAll($payment) : $writer->settle($payment);
    }

    /** What stands there while no amount is typed. */
    private static function owesNow(array $about, mixed $picked): ?string
    {
        $client = Deal::with('customer')->find($about['deal'] ?? null)?->customer ?? Customer::find($about['client'] ?? (is_numeric($picked) ? $picked : null));
        $owes = $client === null || isset($about['payment']) ? [] : app(CustomerAccount::class)->owes($client);

        return $owes === [] ? null : CustomerAccount::sentence($client->name, $owes);
    }

    /** @return array{gap: ?Money, words: string}|null null while no amount is typed */
    private function afterPayment(array $about): ?array
    {
        $typed = $this->typed();

        return once(fn () => $this->tryOut(function () use ($typed, $about): array {
            $writer = app(PaymentWriter::class);
            $payment = $this->takeIn(['all' => false] + $typed, $about);
            if (($gap = $writer->gap($payment)) !== null && ($typed['all'] ?? false)) {
                $payment = $writer->paysAll($payment);
            }
            $client = $payment->customer()->firstOrFail();
            $owes = app(CustomerAccount::class)->owes($client);
            $deal = Deal::with(['invoices.allocations', 'payments.allocations'])->find($about['deal'] ?? null);
            $ofOrder = $deal ? CustomerAccount::ofOrder($deal)['left'] : $owes;

            return ['gap' => $gap, 'words' => 'After this, '.CustomerAccount::sentence($client->name, $owes)
                .(CustomerAccount::words($ofOrder) === CustomerAccount::words($owes) ? '' : '. For this order: '.lcfirst(CustomerAccount::words($ofOrder)))];
        }));
    }
}
