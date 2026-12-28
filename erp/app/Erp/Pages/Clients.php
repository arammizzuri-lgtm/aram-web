<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Erp\Report;
use App\Models\Customer;
use App\Models\Deal;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use App\Support\Pricing;
use Filament\Actions\Action;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

class Clients extends Page
{
    private const TOP = 5;

    protected static ?string $title = 'Clients';

    protected string $view = 'erp.pages.people';

    #[Url(except: '')]
    public string $q = '';

    protected function getHeaderActions(): array
    {
        return [Action::make('client')->label('New client')->color('gray')->alpineClickHandler(Quick::opens('client'))];
    }

    /**
     * Who ordered most, and who earned the owner most, since the first day.
     * shortcut: works out every order there is, about 3 ms for one; keep the profit of the finished ones when there are a thousand.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private static function top(): array
    {
        $clients = collect(Report::of(...Report::always())->table('clients')['rows']);
        $bars = function (Collection $rows, callable $number, callable $words): array {
            $longest = max(1, $rows->max($number));

            return $rows->map(fn (array $row) => ['key' => $row['key'], 'name' => $row['name'], 'url' => $row['url'], 'amount' => $words($row), 'width' => round($number($row) / $longest * 100, 1)])->values()->all();
        };
        $orders = fn (array $row): int => $row['cells']['orders'];
        $profit = fn (array $row): float => $row['cells']['profit']->toFloat();

        return array_filter([
            'Most orders' => $bars($clients->filter($orders)->sortByDesc($orders)->take(self::TOP), $orders, fn (array $row) => $orders($row).($orders($row) === 1 ? ' order' : ' orders')),
            'Most profit' => $bars($clients->filter(fn (array $row) => $profit($row) > 0)->take(self::TOP), $profit, fn (array $row) => Pricing::cash($row['cells']['profit'])->short()),
        ]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $owes = app(CustomerAccount::class)->everyone()->keyBy(fn (array $row) => $row['customer']->id);
        $open = Deal::query()->orders()->whereNot('status', 'cancelled')->whereKeyNot(Finished::ids())->get(['id', 'customer_id'])->countBy('customer_id');

        return [
            'kind' => 'client',
            'top' => trim($this->q) === '' ? self::top() : [],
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
