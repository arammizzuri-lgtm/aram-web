<?php

namespace App\Erp\PopUps;

use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealLine;
use App\Services\Deals\ProblemWriter;
use App\Services\Deals\Profit;
use App\Support\Money;
use App\Support\Pricing;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/** "Something is wrong": three answers, and more than one can be true. */
trait Problems
{
    protected function problemAction(): Action
    {
        $saved = fn (array $about): ?DealAdjustment => DealAdjustment::with('purchase.supplier')->find($about['problem'] ?? null);

        return $this->popUp('problem', function (array $data, Deal $deal, array $arguments) use ($saved): string|Notification {
            $writer = app(ProblemWriter::class);
            if ($arguments['back'] ?? false) {
                $writer->restore(DealAdjustment::onlyTrashed()->findOrFail($arguments['problem']));

                return 'It is back';
            }
            if ($arguments['delete'] ?? false) {
                $writer->remove($saved($arguments));

                return Notification::make()->success()->title('Deleted')->actions([self::undo('problem', Arr::only($arguments, ['deal', 'problem']))]);
            }

            isset($arguments['problem']) ? $writer->correct($saved($arguments), $data['amount'], $data['reason']) : $this->solve($data, $deal, $arguments);

            return 'Saved';
        })
            ->modalHidden(fn (array $arguments) => $arguments['back'] ?? false)
            ->modalHeading(function (array $arguments) use ($saved): string {
                $problem = $saved($arguments);
                $line = DealLine::find($arguments['line'] ?? null);

                return match (true) {
                    $problem?->side === 'client' => 'Money back to the client',
                    $problem !== null => "Money from {$problem->purchase?->supplier?->name}",
                    $line !== null => "Something is wrong with {$line->label()}",
                    default => 'Something is wrong',
                };
            })
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['problem'])))
            ->fillForm(fn (array $arguments) => ($problem = $saved($arguments)) ? ['amount' => Typed::shown($problem->amount), 'reason' => $problem->reason] : [
                'line' => $arguments['line'] ?? null, 'reason' => null,
                'client' => false, 'client_amount' => null, 'client_how' => 'off',
                'supplier' => false, 'supplier_amount' => null, 'supplier_how' => 'off',
                'supplier_currency' => DealLine::with('purchase')->find($arguments['line'] ?? null)?->purchase?->currency === 'USD' ? 'USD' : 'CNY',
                'again' => false, 'quantity' => null, 'cost' => null,
            ])
            ->schema(function (array $arguments) use ($saved): array {
                $reason = TextInput::make('reason')->label('What is wrong')->maxLength(200)->placeholder('Like: 2 are broken')->autocomplete(false);
                if ($problem = $saved($arguments)) {
                    return [
                        Box::number('amount')->label('Amount')->required()->suffix(self::sign($problem->currency)),
                        $reason->helperText($problem->side === 'client' ? 'The client reads it on the invoice' : null),
                    ];
                }

                $deal = Deal::with('lines.purchase.supplier')->findOrFail($arguments['deal']);
                $line = fn (Get $get): ?DealLine => $deal->lines->find($get('line'));

                return [
                    ...isset($arguments['line']) ? [] : [
                        Select::make('line')->label('With which item')->placeholder('The whole order')->native(false)->live()
                            ->options($deal->lines->mapWithKeys(fn (DealLine $line) => [$line->id => $line->label()])->all()),
                    ],
                    $reason->helperText(fn (Get $get) => $get('client') ? 'The client reads it on the invoice' : null),

                    Checkbox::make('client')->label('I give the client money back')->live(),
                    Group::make([
                        Box::number('client_amount')->label('How much')->required()->live()->suffix(self::sign($deal->sell_currency)),
                        self::which('client_how', 'Off what they owe', 'I paid it back'),
                    ])->visible(fn (Get $get) => (bool) $get('client'))->extraAttributes(['class' => 'erp-under-tick']),

                    Checkbox::make('supplier')->label(fn (Get $get) => ($line($get)?->purchase?->supplier->name ?? 'The supplier').' gives me money')->live()
                        ->visible(fn (Get $get) => $line($get)?->purchase !== null),
                    Group::make([
                        Box::money('supplier_amount', ['CNY' => '¥', 'USD' => '$'], 'supplier_currency', live: true)->label('How much'),
                        self::which('supplier_how', 'Off what I owe', 'They paid me back'),
                    ])->visible(fn (Get $get) => $get('supplier') && $line($get)?->purchase !== null)->extraAttributes(['class' => 'erp-under-tick']),

                    Checkbox::make('again')->label('It gets sent again')->live()->visible(fn (Get $get) => $line($get) !== null),
                    Group::make([
                        Box::number('quantity')->label('How many')->required()->live()
                            ->placeholder(fn (Get $get) => 'Of '.Typed::shown($line($get)->quantity))->suffix(fn (Get $get) => $line($get)->unit),
                        Box::number('cost')->label('What one costs me now')->placeholder('Nothing')->live()->suffix(fn (Get $get) => self::sign($line($get)->cost_currency)),
                    ])->visible(fn (Get $get) => $get('again') && $line($get) !== null)->extraAttributes(['class' => 'erp-under-tick']),

                    Box::says(fn () => $this->profitAfter($arguments)),
                ];
            });
    }

    private static function which(string $name, string $off, string $paid): ToggleButtons
    {
        return ToggleButtons::make($name)->label('How')->hiddenLabel()->options(['off' => $off, 'paid' => $paid])->grouped()->required();
    }

    private static function sign(string $currency): string
    {
        return ['USD' => '$', 'CNY' => '¥'][$currency] ?? $currency;
    }

    private function solve(array $typed, Deal $deal, array $about): void
    {
        $writer = app(ProblemWriter::class);
        $line = ($id = $about['line'] ?? $typed['line'] ?? null) ? $deal->lines()->with('purchase')->findOrFail($id) : null;
        $reason = trim((string) ($typed['reason'] ?? '')) ?: null;
        $amount = fn (string $box): string => (float) ($number = Typed::number($typed[$box] ?? null)) > 0 ? $number : throw new InvalidArgumentException('Type how much');
        [$client, $supplier, $again] = [$typed['client'] ?? false, ($typed['supplier'] ?? false) && $line?->purchase, ($typed['again'] ?? false) && $line];
        $client || $supplier || $again || throw new InvalidArgumentException('Tick what happens now');

        $client && $writer->clientGetsBack($deal, $line, $amount('client_amount'), $typed['client_how'] === 'paid', $reason);
        $supplier && $writer->supplierGives($line->purchase, $line, $amount('supplier_amount'), $typed['supplier_currency'], $typed['supplier_how'] === 'paid', $reason);
        $again && $writer->sendAgain($line, $amount('quantity'), Typed::number($typed['cost'] ?? null) ?? '0');
    }

    private function profitAfter(array $about): ?string
    {
        $typed = $this->typed();
        $profit = fn (): Money => Pricing::cash(Profit::of(Deal::with(Profit::WITH)->findOrFail($about['deal']))->profit);

        return once(fn () => $this->tryOut(function () use ($typed, $about, $profit): string {
            $now = $profit();
            $this->solve($typed, Deal::findOrFail($about['deal']), $about);

            return "Your profit on this order: {$now->short()} now, {$profit()->short()} after this";
        }));
    }
}
