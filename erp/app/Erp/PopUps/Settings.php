<?php

namespace App\Erp\PopUps;

use App\Erp\Pages\Deleted;
use App\Livewire\UndoDelete;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\DealCharge;
use App\Models\ExchangeRate;
use App\Models\ExpenseCategory;
use App\Models\Supplier;
use App\Services\Currency\LastRate;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\ServiceWriter;
use App\Services\Suppliers\PriceListWriter;
use App\Support\Kurdistan;
use App\Support\Typed;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** What stands behind the gear. */
trait Settings
{
    protected function companyAction(): Action
    {
        return $this->popUp('company', function (array $data): string {
            (Company::current() ?? new Company)->fill($data)->save();

            return 'Saved';
        })
            ->modalHeading('On your papers')
            ->fillForm(fn (): array => Company::current()?->only(['name', 'phone', 'address']) ?? [])
            ->schema([
                TextInput::make('name')->label('Name')->required()->markAsRequired(false)->maxLength(255)->autocomplete(false),
                TextInput::make('phone')->label('Phone')->maxLength(64)->autocomplete(false),
                Textarea::make('address')->label('Address')->helperText('On the papers just as you write it here, line by line.')->rows(3)->autosize()->maxLength(500),
            ]);
    }

    /** The profit the owner wants in a year. Emptied, there is none. */
    protected function goalAction(): Action
    {
        return $this->popUp('goal', function (array $data): string {
            $goal = (float) $data['amount'] > 0 ? $data['amount'] : null;
            (Company::current() ?? new Company)->fill(['profit_goal' => $goal])->save();

            return $goal === null ? 'No goal any more' : 'Goal saved';
        })
            ->modalHeading('My goal for a year')
            ->fillForm(fn (): array => ['amount' => (float) Company::current()?->profit_goal ? Typed::shown(Company::current()->profit_goal) : null])
            ->schema([Box::number('amount')->label('Profit I want in a year')->prefix('$')->helperText('What is left for you, after general expenses. Empty it to have no goal.')]);
    }

    /** What one dollar is today. {currency: IQD or CNY} */
    protected function rateAction(): Action
    {
        return $this->popUp('rate', function (array $data, ?Deal $deal, array $arguments): string {
            (float) $data['rate'] > 0 || throw new InvalidArgumentException('Type the rate');
            // one for each day; the list also remembers the deleted ones
            $rate = ExchangeRate::withTrashed()->firstOrNew(['from_currency' => 'USD', 'to_currency' => $arguments['currency'] === 'CNY' ? 'CNY' : 'IQD', 'effective_date' => Kurdistan::today()->toDateString()]);
            $rate->fill(['rate' => $data['rate'], 'source' => LastRate::SETTINGS, 'created_by' => auth()->id()])
                // the same number once more is typed now too, and wins over an order in between
                ->forceFill(['deleted_at' => null, 'updated_at' => now()])->save();

            return 'Saved';
        })
            ->modalHeading('What is one dollar today?')
            ->modalDescription('The next order and payment start with it. What is saved already keeps its own rate.')
            ->fillForm(fn (array $arguments): array => ['rate' => ($last = app(LastRate::class)->of($arguments['currency'])) === null ? null : Typed::shown($last)])
            ->schema(fn (array $arguments) => [
                Box::number('rate')->label($arguments['currency'] === 'CNY' ? 'Yuan for $1' : 'Dinars for $1')->required()->markAsRequired(false),
            ]);
    }

    /** A kind of general expense. {kind?: its id}. One that is taken away stays on what was spent before. */
    protected function kindAction(): Action
    {
        $known = fn (array $about): ?ExpenseCategory => isset($about['kind']) ? ExpenseCategory::query()->ofTheBusiness()->findOrFail($about['kind']) : null;

        return $this->popUp('kind', function (array $data, ?Deal $deal, array $arguments) use ($known): string|Notification {
            $kind = $known($arguments);
            if ($arguments['back'] ?? false) {
                $kind->update(['is_active' => true]);

                return "{$kind->name} is back";
            }
            if ($arguments['delete'] ?? false) {
                $kind->update(['is_active' => false]);

                return Notification::make()->success()->title("{$kind->name} taken away")->actions([self::undo('kind', ['kind' => $kind->id])]);
            }

            $name = Str::squish($data['name']);
            $same = ExpenseCategory::query()->whereKeyNot($kind?->id)->get()->first(fn (ExpenseCategory $other) => mb_strtolower($other->called()) === mb_strtolower($name));
            if ($same?->is_active || isset(ExpenseCategory::AT_AN_ORDER[$same?->code])) {
                throw new InvalidArgumentException("There is a “{$same->called()}” already");
            }
            ($kind ?? $same ?? new ExpenseCategory([
                'code' => 'KIND-'.(ExpenseCategory::query()->max('id') + 1),
                // before "Something else", which is always the last one
                'sort_order' => ExpenseCategory::query()->whereNot('code', 'OTHER')->max('sort_order'),
            ]))->fill(['name' => $name, 'is_active' => true])->save();

            return $kind === null ? 'Added' : 'Saved';
        })
            ->modalHidden(fn (array $arguments) => $arguments['back'] ?? false)
            ->modalHeading(fn (array $arguments) => $known($arguments)->name ?? 'A new kind of expense')
            ->modalSubmitActionLabel(fn (array $arguments) => isset($arguments['kind']) ? 'Save' : 'Add')
            ->extraModalFooterActions(fn (Action $action, array $arguments) => array_map(fn (Action $delete) => $delete->label('Take it away'), self::deleteButton($action, isset($arguments['kind']))))
            ->fillForm(fn (array $arguments): array => ['name' => $known($arguments)?->name])
            ->schema([TextInput::make('name')->label('Name')->required()->markAsRequired(false)->maxLength(60)->autocomplete(false)]);
    }

    /** From the page of all that was deleted. {what, id}, or goods of one supplier: {what, supplier, from, until} */
    protected function bringBackAction(): Action
    {
        return $this->popUp('bringBack', function (array $data, ?Deal $deal, array $arguments): string {
            $what = $arguments['what'] ?? null;
            if ($what === 'goods') {
                return self::goodsBack((int) ($arguments['supplier'] ?? 0), (string) ($arguments['from'] ?? ''), (string) ($arguments['until'] ?? ''));
            }
            $record = is_string($what) && isset(Deleted::KINDS[$what]) ? Deleted::gone($what)->find((int) ($arguments['id'] ?? 0)) : null;
            $record ?? throw new InvalidArgumentException('It is back already');
            $name = Deleted::row($what, $record)['name'];

            if (($record instanceof Customer || $record instanceof Supplier) && $record::query()->whereRaw('lower(name) = lower(?)', [$record->name])->exists()) {
                throw new InvalidArgumentException("There is a {$what} with this name already");
            }
            self::ownerBack($record instanceof DealCharge ? $record->deal : $record);
            $record instanceof DealCharge ? app(ServiceWriter::class)->bringBack($record) : UndoDelete::bringBack($record);
            // money that was away while the client got an invoice
            $record instanceof CustomerPayment && app(PaymentWriter::class)->settle($record->fresh());

            return "{$name} is back";
        })->modalHidden();
    }

    private static function goodsBack(int $supplier, string $from, string $until): string
    {
        $gone = Deleted::goods($supplier)->whereBetween('deleted_at', [$from, $until]);
        $of = Supplier::withTrashed()->find($supplier);
        if ($of === null || $gone->isEmpty()) {
            throw new InvalidArgumentException('It is back already');
        }
        $of->trashed() && UndoDelete::bringBack($of);
        $back = $gone->whereIn('key', PriceListWriter::back($supplier, $gone->pluck('key')->all()));

        return $back->isEmpty() ? throw new InvalidArgumentException('This is in the list already') : Deleted::called($back).($back->count() === 1 ? ' is back' : ' are back');
    }

    /** An order, a payment or an invoice without its client says nothing. */
    private static function ownerBack(Model $record): void
    {
        foreach (['customer', 'supplier'] as $whose) {
            $owner = $record->isRelation($whose) ? $record->{$whose}()->withTrashed()->first() : null;
            $owner?->trashed() && UndoDelete::bringBack($owner);
        }
    }
}
