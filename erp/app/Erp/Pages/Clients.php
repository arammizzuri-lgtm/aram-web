<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Customer;
use App\Models\Deal;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use Filament\Actions\Action;
use Livewire\Attributes\Url;

class Clients extends Page
{
    protected static ?string $title = 'Clients';

    protected string $view = 'erp.pages.people';

    #[Url(except: '')]
    public string $q = '';

    protected function getHeaderActions(): array
    {
        return [Action::make('client')->label('New client')->color('gray')->alpineClickHandler(Quick::opens('client'))];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $owes = app(CustomerAccount::class)->everyone()->keyBy(fn (array $row) => $row['customer']->id);
        $open = Deal::query()->whereNot('status', 'cancelled')->whereKeyNot(Finished::ids())->get(['id', 'customer_id'])->countBy('customer_id');

        return [
            'kind' => 'client',
            // shortcut: all of them at once, "Show more" as on Orders when there are hundreds
            'rows' => Customer::foundBy($this->q)->orderByRaw('lower(name)')->get()->map(fn (Customer $client) => [
                'key' => $client->id,
                'name' => $client->name,
                'url' => Client::getUrl(['customer' => $client->id]),
                'says' => implode(', ', array_filter([$client->phone, match ($many = $open[$client->id] ?? 0) {
                    0 => null, 1 => '1 open order', default => "{$many} open orders",
                }])),
                'amount' => $left = isset($owes[$client->id]) ? CustomerAccount::words($owes[$client->id]['owes']) : '',
                'state' => $left === '' || str_ends_with($left, 'credit') ? null : 'left to pay',
            ])->all(),
            'nothing' => 'No clients yet. A name is enough to add one, also while you make an order.',
        ];
    }
}
