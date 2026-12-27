<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\PaymentRow;
use App\Erp\Quick;
use App\Models\DealLine;
use App\Models\DealPurchase;
use App\Models\Supplier as SupplierRecord;
use App\Services\Customers\CustomerAccount;
use App\Services\Suppliers\SupplierAccount;
use App\Support\Money;
use App\Support\Pricing;
use Filament\Actions\Action;
use Filament\Panel;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** One supplier: what I owe them, the orders with their items, and what I paid. */
class Supplier extends Page
{
    private const MANY = 10;

    protected string $view = 'erp.pages.supplier';

    #[Locked]
    public int $supplierId;

    public static function getRoutePath(Panel $panel): string
    {
        return '/suppliers/{supplier}';
    }

    public function mount(SupplierRecord $supplier): void
    {
        $this->supplierId = $supplier->id;
    }

    public function back(): array
    {
        return ['label' => 'Suppliers', 'url' => Suppliers::getUrl(panel: 'new')];
    }

    public function getTitle(): string
    {
        return $this->supplier()->name;
    }

    protected function facts(): array
    {
        $supplier = $this->supplier();

        return ['opens' => 'supplier', 'with' => ['supplier' => $supplier->id], 'title' => 'Change the name, the WeChat, the phone or the note', 'says' => array_filter([
            filled($supplier->wechat_id) ? "WeChat {$supplier->wechat_id}" : null, $supplier->phone, $supplier->notes,
        ]) ?: ['No WeChat or phone yet']];
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('list')->label('Price list')->color('gray')->url(Goods::getUrl(['supplier' => $this->supplierId], panel: 'new')),
            Action::make('payment')->label('+ Payment')->color('gray')->alpineClickHandler(Quick::opens('paid', ['supplier' => $this->supplierId]))
                ->visible(fn () => $this->purchases()->contains(fn (DealPurchase $purchase) => $purchase->deal->status !== 'cancelled' && $purchase->leftToPay()->isPositive()))];
    }

    /** @return Collection<int, DealPurchase> the newest order first */
    private function purchases(): Collection
    {
        return once(fn () => $this->supplier()->purchases()->with([...DealPurchase::OWED_WITH, 'deal.customer'])->get()
            ->sortBy([['deal.deal_date', 'desc'], ['deal.id', 'desc']])->values());
    }

    private function supplier(): SupplierRecord
    {
        return SupplierRecord::query()->findOrFail($this->supplierId);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $supplier = $this->supplier();
        $owed = app(SupplierAccount::class)->owed($supplier);

        return [
            'holds' => $owed !== [] && ! array_any($owed, fn (Money $money) => $money->isPositive()) ? WhoOwesMe::held($owed) : null,
            'left' => CustomerAccount::words($owed),
            'earlier' => (float) $supplier->opening_balance === 0.0 ? null : Money::of($supplier->opening_balance, 'USD')->short(),
            // shortcut: every order with them, "Show more" as on Orders when one supplier has hundreds
            'orders' => $this->purchases()->map(fn (DealPurchase $purchase) => [
                'key' => $purchase->id,
                'name' => ($purchase->deal->customer?->name ?? 'Client deleted').", {$purchase->deal->number}",
                'says' => $purchase->lines->map(fn (DealLine $line) => $line->label())->implode(', '),
                'amount' => Pricing::cash($purchase->goodsTotal())->short(),
                'state' => $purchase->deal->status === 'cancelled' ? 'order cancelled' : $purchase->stateWords(),
                'url' => Order::getUrl(['deal' => $purchase->deal_id]),
            ])->all(),
            'payments' => PaymentRow::newest($supplier->payments()->with(PaymentRow::TO_SUPPLIER)->get(), self::MANY),
            'allPayments' => $supplier->payments->count() > self::MANY ? Payments::getUrl(['q' => $supplier->name, 'show' => 'out']) : null,
        ];
    }
}
