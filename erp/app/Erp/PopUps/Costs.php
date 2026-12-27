<?php

namespace App\Erp\PopUps;

use App\Models\Deal;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Services\Currency\LastRate;
use App\Support\Kurdistan;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use InvalidArgumentException;

/** Other costs, of an order or of the business. */
trait Costs
{
    /** What an order can cost besides its goods and its delivery. */
    private const AT_AN_ORDER = ['CUSTOMS' => 'Customs', 'TRANSPORT' => 'Delivery in Kurdistan', 'TRANSFER' => 'Sending money', 'OTHER' => 'Something else'];

    protected function costAction(): Action
    {
        $saved = fn (array $about) => Expense::with('category')->find($about['cost'] ?? null);

        return $this->popUp('cost', function (array $data, ?Deal $deal, array $arguments) use ($saved): string|Notification {
            $cost = $saved($arguments);
            if ($arguments['delete'] ?? false) {
                return $this->remove($cost, 'Cost');
            }
            (float) $data['amount'] > 0 || throw new InvalidArgumentException('Type the amount');
            ($cost ?? new Expense(['status' => 'paid', 'created_by' => auth()->id()]))->fill([
                'expense_category_id' => ExpenseCategory::query()->where('code', $data['kind'])->valueOrFail('id'),
                'deal_id' => array_key_exists('order', $data) ? $data['order'] : ($cost ? $cost->deal_id : $deal?->id),
                'description' => trim((string) $data['description']) ?: self::kinds()[$data['kind']],
                'amount' => $data['amount'], 'currency' => $data['currency'], 'expense_date' => $data['date'],
                'exchange_rate' => $data['currency'] === 'USD' ? 1 : ((float) ($data['rate'] ?? 0) ?: throw new InvalidArgumentException('Type the rate')),
            ])->save();

            return 'Cost saved';
        })
            ->modalHeading(fn (array $arguments) => isset($arguments['deal']) ? 'Another cost of this order' : 'A cost')
            ->extraModalFooterActions(fn (Action $action, array $arguments) => self::deleteButton($action, isset($arguments['cost'])))
            ->fillForm(function (array $arguments) use ($saved): array {
                $cost = $saved($arguments);
                $rate = $cost && $cost->currency !== 'USD' ? $cost->exchange_rate : app(LastRate::class)->of('IQD');

                return [
                    'kind' => $kind = $cost?->category?->code,
                    'amount' => $cost ? Typed::shown($cost->amount) : null,
                    'currency' => $cost?->currency ?? 'USD',
                    'rate' => $rate === null ? null : Typed::shown($rate),
                    'order' => $cost ? $cost->deal_id : $arguments['deal'] ?? null,
                    'date' => ($cost?->expense_date ?? Kurdistan::today())->toDateString(),
                    'description' => $cost && $cost->description !== (self::kinds()[$kind] ?? null) ? $cost->description : null,
                ];
            })
            ->schema(fn (array $arguments) => [
                ToggleButtons::make('kind')->label('What for')->inline()->required()
                    ->options(isset($arguments['deal']) ? self::AT_AN_ORDER + array_intersect_key(self::kinds(), [$saved($arguments)?->category?->code => true]) : self::kinds()),
                Box::money('amount', ['USD' => '$', 'IQD' => 'IQD', 'CNY' => '¥'], live: true, switched: fn (Set $set, string $state) => $state === 'USD'
                    || $set('rate', ($rate = app(LastRate::class)->of($state)) === null ? null : Typed::shown($rate))),
                Box::number('rate')->label(fn (Get $get) => $get('currency') === 'CNY' ? 'Yuan for $1' : 'Dinars for $1')
                    ->required()->visible(fn (Get $get) => $get('currency') !== 'USD'),
                ...isset($arguments['deal']) ? [] : [Box::order()->label('Belongs to an order')->placeholder('No, to the business')],
                Box::day(),
                TextInput::make('description')->label('Note')->maxLength(255)->placeholder('Only you see it'),
            ]);
    }

    /** @return array<string, string> */
    private static function kinds(): array
    {
        return once(fn () => array_replace(ExpenseCategory::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'code')->all(), self::AT_AN_ORDER));
    }
}
