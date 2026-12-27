<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Supplier as SupplierRecord;
use App\Services\Customers\CustomerAccount;
use App\Services\Suppliers\SupplierAccount;
use Filament\Actions\Action;
use Livewire\Attributes\Url;

class Suppliers extends Page
{
    protected static ?string $title = 'Suppliers';

    protected string $view = 'erp.pages.people';

    #[Url(except: '')]
    public string $q = '';

    protected function getHeaderActions(): array
    {
        return [Action::make('supplier')->label('New supplier')->color('gray')->alpineClickHandler(Quick::opens('supplier'))];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $owed = app(SupplierAccount::class)->everyone()->keyBy(fn (array $row) => $row['supplier']->id);

        return [
            'kind' => 'supplier',
            // shortcut: all of them at once, "Show more" as on Orders when there are hundreds
            'rows' => SupplierRecord::foundBy($this->q)->withCount('purchases')->orderByRaw('lower(name)')->get()->map(fn (SupplierRecord $supplier) => [
                'key' => $supplier->id,
                'name' => $supplier->name,
                'url' => Supplier::getUrl(['supplier' => $supplier->id]),
                'says' => implode(', ', array_filter([$supplier->wechat_id ?: $supplier->phone, match ($many = $supplier->purchases_count) {
                    0 => null, 1 => '1 order', default => "{$many} orders",
                }])),
                'amount' => $left = isset($owed[$supplier->id]) ? CustomerAccount::words($owed[$supplier->id]['owed']) : '',
                'state' => $left === '' || str_ends_with($left, 'credit') ? null : 'to pay',
            ])->all(),
            'nothing' => 'No suppliers yet. A name is enough, and you can type it beside an item of an order.',
        ];
    }
}
