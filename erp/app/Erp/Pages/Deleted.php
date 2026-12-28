<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\PaymentRow;
use App\Models\Consignment;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\DealAdjustment;
use App\Models\DealCharge;
use App\Models\DealLine;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Deals\Profit;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** All that was deleted, in either ERP, the newest first. A press brings it back as Undo does. */
class Deleted extends Page
{
    /** What a line can be => its model, and what its words need. */
    public const KINDS = [
        'order' => [Deal::class, [...Profit::WITH, 'customer']],
        'item' => [DealLine::class, ['deal.customer']],
        'client' => [Customer::class, []],
        'supplier' => [Supplier::class, []],
        'delivery' => [Consignment::class, ['deals']],
        'invoice' => [CustomerInvoice::class, ['customer', 'deal']],
        'received' => [CustomerPayment::class, PaymentRow::FROM_CLIENT],
        'paid' => [SupplierPayment::class, PaymentRow::TO_SUPPLIER],
        'cost' => [Expense::class, ['category', 'deal.customer']],
        'service' => [DealCharge::class, ['deal.customer']],
        'moneyBack' => [DealAdjustment::class, ['deal.customer', 'purchase.supplier']],
    ];

    private const MANY = 50;

    protected static ?string $title = 'Deleted';

    protected string $view = 'erp.pages.deleted';

    public int $many = self::MANY;

    public function more(): void
    {
        $this->many += self::MANY;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rows = collect(self::KINDS)->keys()
            ->flatMap(fn (string $what) => self::gone($what)->latest('deleted_at')->latest('id')->limit($this->many + 1)->get()->toBase()
                ->map(fn (Model $record) => ['at' => $record->deleted_at->toDateTimeString(), 'opens' => ['bringBack', ['what' => $what, 'id' => $record->getKey()]]] + self::row($what, $record)))
            ->concat(self::goodsRows())
            ->sortByDesc('at')->values();

        return [
            'rows' => $rows->take($this->many)->map(fn (array $row) => [
                'key' => implode('-', array_filter($row['opens'][1])), 'button' => 'Bring back',
                'date' => Kurdistan::day(Carbon::parse($row['at'])->timezone('Asia/Baghdad')),
            ] + $row)->all(),
            'more' => $rows->count() > $this->many,
        ];
    }

    /** The deleted ones of a kind. What belongs to an order that is deleted itself waits until that one is back. */
    public static function gone(string $what): Builder
    {
        [$model, $with] = self::KINDS[$what];

        return $model::onlyTrashed()->with($with)
            ->when(in_array($what, ['item', 'invoice', 'service', 'moneyBack'], true), fn (Builder $gone) => $gone->whereHas('deal'))
            ->when($what === 'service', fn (Builder $gone) => $gone->where('kind', 'service'))
            // what a deleted service cost comes back with it
            ->when($what === 'cost', fn (Builder $gone) => $gone->whereNotIn('id', DealCharge::onlyTrashed()->whereNotNull('expense_id')->select('expense_id')))
            // a line that was added by mistake and taken off again was nothing
            ->when($what === 'item', fn (Builder $gone) => $gone->where(fn (Builder $any) => $any
                ->whereNot('description', '')->orWhereNotNull('photo_path')->orWhere('unit_cost', '>', 0)->orWhere('unit_price', '>', 0)));
    }

    /** @return array{name: string, says: string, amount: string} loaded as KINDS says */
    public static function row(string $what, Model $record): array
    {
        $line = fn (string $name, array $says, ?Money $amount = null): array => [
            'name' => $name, 'says' => implode(', ', array_filter($says)),
            'amount' => $amount === null || $amount->isZero() ? '' : Pricing::cash($amount)->short(),
        ];
        $client = fn (Deal $deal): string => $deal->customer->name ?? 'Client deleted';

        return match ($what) {
            'order' => $line("Order {$record->number}", [$client($record), match ($many = $record->lines->count()) {
                0 => 'no items', 1 => '1 item', default => "{$many} items"
            }], Profit::of($record)->clientPays),
            'item' => $line($record->label(), ["Item of {$record->deal->number}", $client($record->deal)], $record->priceIn($record->deal->sell_currency)),
            'client' => $line($record->name, ['Client']),
            'supplier' => $line($record->name, ['Supplier']),
            'delivery' => $line($record->name(), ['Delivery', ...$record->deals->pluck('number')]),
            'invoice' => $line("Invoice {$record->number}", [$record->customer->name ?? 'Client deleted', $record->deal->number], Money::of($record->total, $record->currency)),
            'received', 'paid' => self::part(PaymentRow::newest(collect([$record]), 1)[0], 'Payment'),
            'cost' => self::part(Expenses::row($record), 'Expense'),
            'service' => $line($record->name(), ['Service', $client($record->deal), $record->deal->is_service ? null : $record->deal->number], $record->money($record->deal->sell_currency)),
            'moneyBack' => $line($record->side === 'client' ? 'Money back to '.$client($record->deal) : 'Money back from '.($record->purchase->supplier->name ?? 'a supplier'),
                [$record->reason, $record->deal->number], $record->money()),
        };
    }

    /** A line of another page, which there needs no word for what it is. */
    private static function part(array $row, string $is): array
    {
        return ['says' => implode(', ', array_filter([$is, $row['says']]))] + array_intersect_key($row, ['name' => 1, 'amount' => 1, 'in' => 1]);
    }

    /**
     * Goods that went together, by one press or by taking an import back, are one line.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private static function goodsRows(): Collection
    {
        $suppliers = Supplier::withTrashed()->pluck('name', 'id');

        return self::goods()->groupBy('supplier_id')->flatMap(fn (Collection $of) => $of
            ->chunkWhile(fn (object $good, int $at, Collection $before) => strtotime($before->last()->deleted_at) - strtotime($good->deleted_at) <= 5)
            ->map(function (Collection $gone, int $at) use ($suppliers): array {
                $gone = $gone->values();
                $goods = $gone->where('group', false)->pluck('name');
                $list = "price list of {$suppliers[$gone[0]->supplier_id]}";

                return [
                    'at' => $gone[0]->deleted_at, 'name' => self::called($gone), 'amount' => '',
                    'says' => match (true) {
                        $goods->isEmpty() => "Group in the {$list}",
                        $goods->count() === 1 => ucfirst($list),
                        $goods->count() <= 3 => ucfirst($list).', '.$goods->implode(', '),
                        default => ucfirst($list).', '.$goods->take(3)->implode(', ').' and '.number_format($goods->count() - 3).' more',
                    },
                    'opens' => ['bringBack', ['what' => 'goods', 'supplier' => $gone[0]->supplier_id, 'from' => $gone->last()->deleted_at, 'until' => $gone[0]->deleted_at]],
                ];
            }));
    }

    /**
     * Deleted goods and groups, the newest first.
     * shortcut: reads all of them, a few milliseconds for a thousand; page them in the database when it is slow.
     *
     * @return Collection<int, object{key: string, supplier_id: int, name: string, deleted_at: string, group: bool}>
     */
    public static function goods(?int $supplier = null): Collection
    {
        $groups = Product::withTrashed()->whereNotNull('parent_id')->distinct()->pluck('parent_id')->flip();

        return Product::onlyTrashed()->whereNotNull('supplier_id')->when($supplier, fn (Builder $goods) => $goods->where('supplier_id', $supplier))
            ->latest('deleted_at')->latest('id')->withExists('sizes')->toBase()->get()
            ->map(fn (object $good) => (object) [
                'key' => "good-{$good->id}", 'supplier_id' => $good->supplier_id, 'name' => $good->name, 'deleted_at' => $good->deleted_at,
                'group' => $groups->has($good->id) && ! $good->sizes_exists,
            ]);
    }

    /** "P56 Crystal AB", "30 goods", or the name of a group that went alone. @param  Collection<int, object>  $gone */
    public static function called(Collection $gone): string
    {
        $goods = $gone->where('group', false);

        return match ($goods->count()) {
            0 => $gone->pluck('name')->implode(', '),
            1 => $goods->first()->name,
            default => number_format($goods->count()).' goods',
        };
    }
}
