<?php

namespace App\Erp;

use App\Erp\Pages\Clients;
use App\Erp\Pages\Deleted;
use App\Erp\Pages\Deliveries;
use App\Erp\Pages\Expenses;
use App\Erp\Pages\Home;
use App\Erp\Pages\Orders;
use App\Erp\Pages\Payments;
use App\Erp\Pages\PriceLists;
use App\Erp\Pages\Reports;
use App\Erp\Pages\Settings;
use App\Erp\Pages\Suppliers;
use App\Erp\Pages\WhatChanged;
use App\Erp\Pages\WhatIOwe;
use App\Erp\Pages\WhoOwesMe;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;

use function Filament\Support\original_request;

/**
 * The one map of the new ERP: the sidebar, the tabs under a page's name, the
 * phone's bar, the search and "+ New" are all read from here.
 */
final class Menu
{
    /**
     * place => [icon, page => its tab]. A place opens on its first page.
     *
     * @return array<string, array{0: Heroicon, 1: array<class-string, string>}>
     */
    public static function places(): array
    {
        return [
            'Home' => [Heroicon::OutlinedHome, [Home::class => 'Home']],
            'Orders' => [Heroicon::OutlinedShoppingBag, [Orders::class => 'Orders']],
            'Deliveries' => [Heroicon::OutlinedTruck, [Deliveries::class => 'Deliveries']],
            'Money' => [Heroicon::OutlinedBanknotes, [
                WhoOwesMe::class => 'Who owes me',
                WhatIOwe::class => 'What I owe',
                Payments::class => 'Payments',
                Expenses::class => 'Expenses',
                Reports::class => 'Reports',
            ]],
            'Lists' => [Heroicon::OutlinedUsers, [
                Clients::class => 'Clients',
                Suppliers::class => 'Suppliers',
                PriceLists::class => 'Price lists',
            ]],
        ];
    }

    /** Behind the gear, apart from the places of every day. @return array<string, array{0: Heroicon, 1: array<class-string, string>}> */
    private static function gear(): array
    {
        return ['Settings' => [Heroicon::OutlinedCog6Tooth, [Settings::class => 'Settings', Deleted::class => 'Deleted']]];
    }

    /**
     * "+ New": the pop-up of Quick it opens => [its words, its icon].
     *
     * @return array<string, array{0: string, 1: Heroicon}>
     */
    public static function create(): array
    {
        return [
            'order' => ['Order', Heroicon::OutlinedShoppingBag],
            'received' => ['Client paid me', Heroicon::OutlinedArrowDownTray],
            'paid' => ['I paid a supplier', Heroicon::OutlinedArrowUpTray],
            'delivery' => ['Delivery', Heroicon::OutlinedTruck],
            'cost' => ['Expense', Heroicon::OutlinedReceiptPercent],
        ];
    }

    /** What people type when they look for a page, beside its own name. */
    private const WORDS = [
        Home::class => 'to do now profit month reminders',
        Orders::class => 'deals items invoices',
        Deliveries::class => 'cargo shipping sea air consignments',
        WhoOwesMe::class => 'clients debts balance left to pay',
        WhatIOwe::class => 'suppliers debts balance',
        Payments::class => 'received paid money',
        Expenses::class => 'costs rent travel phone',
        Reports::class => 'profit month year clients suppliers items excel export',
        Clients::class => 'customers people',
        Suppliers::class => 'china factories shops',
        PriceLists::class => 'products goods crystals catalogue costs excel import file',
        Settings::class => 'company name address phone papers rates dollar dinar yuan kinds expenses users password email sign-in',
        Deleted::class => 'undo restore bring back trash bin',
        WhatChanged::class => 'old numbers orders before repair',
    ];

    /** @param  class-string  $page */
    public static function url(string $page): string
    {
        return $page::getUrl(panel: 'new');
    }

    /** Whether this page, or a page opened from it (an order from Orders), is the one on screen. */
    private static function isOn(string $page): bool
    {
        $path = trim(parse_url(self::url($page), PHP_URL_PATH), '/');

        return original_request()->is($path, ...($page === Home::class ? [] : ["{$path}/*"]));
    }

    /** @return array<NavigationGroup> */
    public static function navigation(): array
    {
        $item = fn (string $label, Heroicon $icon, array $pages) => NavigationItem::make($label)->icon($icon)
            ->url(self::url(array_key_first($pages)))
            ->isActiveWhen(fn (): bool => array_any(array_keys($pages), self::isOn(...)));

        return array_map(fn (array $places) => NavigationGroup::make()
            ->items(collect($places)->map(fn (array $place, string $label) => $item($label, ...$place))->values()->all()), [self::places(), self::gear()]);
    }

    /**
     * What stands at the head of a page of the menu: its place's name, and the place's
     * other pages as tabs. A page of one thing (an order, a client) has its own name.
     *
     * @return array{place: ?string, tabs: list<array{label: string, url: string, on: bool}>}
     */
    public static function head(Page $page): array
    {
        foreach (self::places() + self::gear() as $label => [, $pages]) {
            if (isset($pages[$page::class])) {
                return ['place' => $label, 'tabs' => count($pages) < 2 ? [] : collect($pages)->map(fn (string $tab, string $class) => [
                    'label' => $tab, 'url' => self::url($class), 'on' => $class === $page::class,
                ])->values()->all()];
            }
        }

        return ['place' => null, 'tabs' => []];
    }

    /**
     * The four places at the thumb on a phone; "+" stands in the middle of them.
     *
     * @return list<array{label: string, icon: Heroicon, url: string, on: bool}>
     */
    public static function phoneBar(): array
    {
        return collect(self::places())->except('Lists')->map(fn (array $place, string $label) => [
            'label' => $label, 'icon' => $place[0], 'url' => self::url(array_key_first($place[1])),
            'on' => array_any(array_keys($place[1]), self::isOn(...)),
        ])->values()->all();
    }

    /**
     * The pages whose name, place or words begin a word with each thing typed.
     *
     * @return list<array{label: string, place: string, url: string}>
     */
    public static function find(string $typed): array
    {
        $words = preg_split('/\s+/', mb_strtolower(trim($typed)), flags: PREG_SPLIT_NO_EMPTY);
        $found = [];

        foreach (self::places() + self::gear() + ['What changed' => [null, [WhatChanged::class => 'What changed']]] as $place => [, $pages]) {
            foreach ($pages as $class => $label) {
                $text = ' '.mb_strtolower("{$label} {$place} ".(self::WORDS[$class] ?? ''));
                if ($words && array_all($words, fn (string $word) => str_contains($text, " {$word}"))) {
                    $found[] = ['label' => $label, 'place' => $place, 'url' => self::url($class)];
                }
            }
        }

        return $found;
    }
}
