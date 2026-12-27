<?php

namespace App\Erp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Delivery;
use App\Erp\Pages\Order;
use App\Erp\Pages\Supplier as SupplierPage;
use App\Models\Consignment;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Supplier;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\Contracts\GlobalSearchProvider;

/** The search at the top: the ERP's pages, then orders (by number, client or item), clients, suppliers and deliveries. */
class Search implements GlobalSearchProvider
{
    public function getResults(string $query): ?GlobalSearchResults
    {
        $results = GlobalSearchResults::make();

        if ($pages = Menu::find($query)) {
            $results->category('Go to', array_map(fn (array $page) => new GlobalSearchResult(
                $page['label'], $page['url'], $page['place'] === $page['label'] ? [] : ['In' => $page['place']],
            ), $pages));
        }

        $orders = Deal::foundBy($query)->with('customer')->latest('deal_date')->latest('id')->limit(8)->get();

        if ($orders->isNotEmpty()) {
            $results->category('Orders', $orders->map(fn (Deal $deal) => new GlobalSearchResult(
                $deal->customer?->name ?? 'Client deleted', Order::getUrl(['deal' => $deal->id], panel: 'new'), ["{$deal->number}, {$deal->deal_date?->format('j M Y')}"],
            )));
        }

        $people = fn (string $of, string $page, string $as) => $of::foundBy($query)->orderByRaw('lower(name)')->limit(5)->get()->map(fn (Customer|Supplier $person) => new GlobalSearchResult(
            $person->name, $page::getUrl([$as => $person->id], panel: 'new'), array_filter([$person->phone]),
        ));

        foreach (['Clients' => $people(Customer::class, Client::class, 'customer'), 'Suppliers' => $people(Supplier::class, SupplierPage::class, 'supplier')] as $list => $found) {
            $found->isEmpty() || $results->category($list, $found);
        }

        // shortcut: looks through all of them for the name on the screen ("Sea 7"), a column with that name when there are thousands
        $deliveries = Consignment::query()->latest('id')->get()->filter(fn (Consignment $delivery) => mb_stripos($delivery->name(), trim($query)) !== false)->take(5);

        if ($deliveries->isNotEmpty()) {
            $results->category('Deliveries', $deliveries->map(fn (Consignment $delivery) => new GlobalSearchResult(
                $delivery->name(), Delivery::getUrl(['delivery' => $delivery->id], panel: 'new'), [$delivery->stateWords()],
            )));
        }

        return $results;
    }
}
