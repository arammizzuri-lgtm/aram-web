<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Expense;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/** What the business costs, month by month, and beside it what single orders cost. A press opens the pop-up that wrote it. */
class Expenses extends Page
{
    public const TABS = ['all' => 'All', 'business' => 'Of the business', 'orders' => 'Of orders'];

    /** How many months show at first, and more with each press. */
    private const MONTHS = 6;

    protected static ?string $title = 'Expenses';

    protected string $view = 'erp.pages.expenses';

    #[Url(except: 'all')]
    public string $show = 'all';

    #[Url(except: '')]
    public string $q = '';

    public int $many = self::MONTHS;

    public function more(): void
    {
        $this->many += self::MONTHS;
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('cost')->label('New expense')->color('gray')->alpineClickHandler(Quick::opens('cost'))];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // shortcut: reads all of them, a few a month; the months from the database when there are thousands
        $months = Expense::query()->with(['category', 'deal.customer'])
            ->when($this->show === 'business', fn (Builder $costs) => $costs->whereNull('deal_id'))
            ->when($this->show === 'orders', fn (Builder $costs) => $costs->whereNotNull('deal_id'))
            ->when(trim($this->q) !== '', fn (Builder $costs) => $costs->where(fn (Builder $any) => $any
                ->whereAny(['description', 'vendor_name', 'notes'], 'like', '%'.trim($this->q).'%')
                ->orWhereHas('category', fn (Builder $kind) => $kind->where('name', 'like', '%'.trim($this->q).'%'))
                ->orWhereHas('deal', fn (Builder $deal) => $deal->foundBy($this->q))))
            ->latest('expense_date')->latest('id')->get()
            ->groupBy(fn (Expense $cost) => $cost->expense_date->format('F Y'));

        return [
            'months' => $months->take($this->many)->map(fn (Collection $costs, string $month) => [
                'name' => $month,
                'general' => self::sum($costs->filter(fn (Expense $cost) => $cost->deal_id === null && $cost->counts())),
                'orders' => self::sum($costs->whereNotNull('deal_id')),
                'rows' => $costs->map(self::row(...))->all(),
            ])->values()->all(),
            'more' => $months->count() > $this->many,
        ];
    }

    /** @param  Collection<int, Expense>  $costs */
    private static function sum(Collection $costs): ?string
    {
        return $costs->isEmpty() ? null
            : Pricing::cash(Money::sum(...$costs->map(fn (Expense $cost) => Money::of($cost->base_amount, 'USD'))->values()))->short();
    }

    /** @return array<string, mixed> */
    private static function row(Expense $cost): array
    {
        $kind = $cost->category?->called();

        return [
            'key' => $cost->id,
            'date' => Kurdistan::day($cost->expense_date),
            'name' => $cost->description,
            'says' => implode(', ', array_filter([
                in_array($cost->description, [$kind, $cost->category?->name], true) ? null : $kind,
                ...match (true) {
                    $cost->deal_id === null => [],
                    $cost->deal === null => ['order deleted'],
                    default => [$cost->deal->number, $cost->deal->customer->name ?? 'Client deleted'],
                },
                $cost->vendor_name,
                $cost->notes,
                $cost->counts() ? null : 'draft, not counted',
            ])),
            'amount' => Pricing::cash(Money::of($cost->amount, $cost->currency))->short(),
            'state' => $cost->currency === 'USD' ? null : Pricing::cash(Money::of($cost->base_amount, 'USD'))->short(),
            'opens' => ['cost', ['cost' => $cost->id]],
        ];
    }
}
