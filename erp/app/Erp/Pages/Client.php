<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\PaymentRow;
use App\Erp\Quick;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\Customers\ClientDoor;
use App\Services\Customers\ClientPage;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use App\Services\Deals\Profit;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Pricing;
use Filament\Actions\Action;
use Filament\Panel;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

/** One client: what is left to pay, their orders and their payments. */
class Client extends Page
{
    private const MANY = 10;

    /** How many orders and services show with their profit at first. */
    private const PROFITS = 8;

    protected string $view = 'erp.pages.client';

    #[Locked]
    public int $clientId;

    public bool $wholeProfit = false;

    public static function getRoutePath(Panel $panel): string
    {
        return '/clients/{customer}';
    }

    public function mount(Customer $customer): void
    {
        $this->clientId = $customer->id;
    }

    public function showProfit(): void
    {
        $this->wholeProfit = true;
    }

    public function back(): array
    {
        return ['label' => 'Clients', 'url' => Clients::getUrl(panel: 'new')];
    }

    public function getTitle(): string
    {
        return $this->client()->name;
    }

    protected function facts(): array
    {
        $client = $this->client();

        return ['opens' => 'client', 'with' => ['client' => $client->id], 'title' => 'Change the name, the phone or the language of the papers', 'says' => array_filter([
            $client->phone,
            $client->document_language === 'ckb' ? 'papers in Kurdish' : 'papers in English',
            $client->default_currency === 'IQD' ? 'pays in dinars' : 'pays in dollars',
            $client->notes,
        ])];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('payment')->label('+ Payment')->color('gray')->alpineClickHandler(Quick::opens('received', ['client' => $this->clientId])),
            Action::make('charge')->label('Charge')->color('gray')->alpineClickHandler(Quick::opens('charge', ['client' => $this->clientId])),
            Action::make('order')->label('New order')->color('gray')->alpineClickHandler(Quick::opens('order', ['client' => $this->clientId])),
            Action::make('statement')->label('Statement')->color('gray')->url(Statement::getUrl(['customer' => $this->clientId], panel: 'new')),
        ];
    }

    private function client(): Customer
    {
        return Customer::query()->findOrFail($this->clientId);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $client = $this->client();
        $account = app(CustomerAccount::class);
        $owes = $account->owes($client);
        $unpaid = $client->invoices->filter(fn (CustomerInvoice $invoice) => $invoice->left()->isPositive())->sortBy([['invoice_date', 'asc'], ['id', 'asc']]);
        $free = Pricing::byCurrency($account->free($client)->pluck('left'));
        $finished = Finished::ids();
        // shortcut: works out every order of the client, about 3 ms for one
        $worked = $client->deals()->with(Profit::WITH)->latest('deal_date')->latest('id')->get()->toBase()->map(Profit::of(...))->filter(fn (Profit $order) => $order->counts)->values();

        return [
            'page' => ClientDoor::isOpen($client) ? self::theirPage($client) : null,
            'balance' => self::balance($account->sides($client)),
            'ordered' => ($ordered = Pricing::byCurrency($worked->map(self::notInvoiced(...)))) === [] ? null : CustomerAccount::words($ordered),
            'profit' => $this->profit($worked),
            'left' => CustomerAccount::words($owes),
            'unpaid' => $unpaid->map(fn (CustomerInvoice $invoice) => [
                'key' => $invoice->id,
                'name' => $invoice->number,
                'says' => $invoice->age(),
                'amount' => Pricing::cash($invoice->left())->short(),
                'url' => Paper::at($invoice),
            ])->values()->all(),
            'earlier' => (float) $client->opening_balance === 0.0 ? null : Money::of($client->opening_balance, 'USD')->short(),
            'free' => $free === [] ? null : CustomerAccount::words($free),
            'orders' => $client->deals()->orders()->with(Orders::WITH)->latest('deal_date')->latest('id')->limit(self::MANY)->get()
                ->map(fn (Deal $deal) => Orders::row($deal, $finished->contains($deal->id)))->all(),
            'allOrders' => $client->deals()->orders()->count() > self::MANY ? Orders::getUrl(['q' => $client->name, 'show' => 'all']) : null,
            'payments' => PaymentRow::newest($client->payments()->with(PaymentRow::FROM_CLIENT)->get(), self::MANY),
            'allPayments' => $client->payments->count() > self::MANY ? Payments::getUrl(['q' => $client->name]) : null,
        ];
    }

    /**
     * Dollars and dinars each by themselves.
     *
     * @param  array<string, array<string, Money>>  $sides
     * @return list<array<string, mixed>>
     */
    private static function balance(array $sides): array
    {
        return array_values(array_map(function (array $side): array {
            $balance = Pricing::cash($side['balance']);
            $bars = ['They paid' => $side['paid'], 'You invoiced' => $side['invoiced']] + ($side['earlier']->isZero() ? [] : ['From before' => $side['earlier']]);
            $length = fn (Money $money) => abs($money->toFloat());
            $longest = max(0.01, ...array_values(array_map($length, $bars)));

            return [
                'sum' => $balance->short(),
                'is' => match (true) {
                    $balance->isPositive() => 'credit', $balance->isNegative() => 'owed', default => 'even'
                },
                'bars' => array_map(fn (string $name) => ['name' => $name, 'amount' => Pricing::cash($bars[$name])->short(), 'width' => round($length($bars[$name]) / $longest * 100, 1)], array_keys($bars)),
            ];
        }, $sides)) ?: [['sum' => '$0', 'is' => 'even', 'bars' => []]];
    }

    /** What an order comes to and no invoice says yet. */
    private static function notInvoiced(Profit $order): Money
    {
        $rest = $order->deal->invoices->where('status', '!=', 'cancelled')->where('currency', $order->clientPays->currency)
            ->reduce(fn (Money $rest, CustomerInvoice $invoice) => $rest->minus(Money::of($invoice->total, $invoice->currency)), $order->clientPays);

        return $rest->isPositive() ? $rest : Money::zero($rest->currency);
    }

    /**
     * What was earned with them, order by order, and their services.
     *
     * @param  Collection<int, Profit>  $orders
     * @return ?array<string, mixed>
     */
    private function profit(Collection $orders): ?array
    {
        if ($orders->isEmpty()) {
            return null;
        }
        $sum = fn (string $what) => Money::sum(Money::zero('USD'), ...$orders->map(fn (Profit $order) => $order->{$what})->all());
        [$profit, $pays] = [$sum('profit'), $sum('income')];
        $longest = max(0.01, $orders->max(fn (Profit $order) => abs($order->profit->toFloat())));

        return [
            'sum' => Pricing::cash($profit)->short(),
            'loss' => $profit->isNegative(),
            'percent' => $pays->isPositive() ? round($profit->toFloat() / $pays->toFloat() * 100).'%' : null,
            'rows' => $orders->take($this->wholeProfit ? null : self::PROFITS)->map(fn (Profit $order) => [
                'key' => $order->deal->id,
                'name' => $order->deal->is_service ? $order->deal->charges->first()?->name() ?? 'Service' : $order->deal->number,
                'says' => implode(', ', array_filter([Kurdistan::day($order->deal->deal_date), match (true) {
                    (bool) $order->deal->is_service => 'service', $order->isFinal() => null, default => 'expected',
                }])),
                'amount' => Pricing::cash($order->profit)->short(),
                'loss' => $order->profit->isNegative(),
                'width' => round(abs($order->profit->toFloat()) / $longest * 100, 1),
            ] + ($order->deal->is_service ? ['opens' => ['charge', ['charge' => $order->deal->charges->first()?->id]]] : ['url' => Order::getUrl(['deal' => $order->deal->id])]))->all(),
            'more' => ! $this->wholeProfit && $orders->count() > self::PROFITS ? $orders->count() : null,
        ];
    }

    /**
     * The card of their private page. The link and the PIN go out in two messages: a link that is sent on shows nothing.
     *
     * @return array<string, mixed>
     */
    private static function theirPage(Customer $client): array
    {
        $word = fn (string $word) => PaperWords::get($word, $client->document_language);
        $seen = $client->page_seen_at === null ? null : Kurdistan::dayOf($client->page_seen_at);

        return [
            'link' => $link = ClientDoor::address($client),
            'pin' => $client->page_pin,
            'sendLink' => $client->chat("{$word('hello')}\n{$word('page_link')}\n{$link}"),
            'sendPin' => $client->chat("{$word('page_pin')}: {$client->page_pin}"),
            'seen' => match ($seen) {
                null => 'They have not opened it yet', 'today' => 'They opened it today', default => "They opened it on {$seen}",
            },
            'unsent' => ClientPage::unsent($client)->map(fn (CustomerInvoice|Quotation $paper) => [
                'name' => ($paper instanceof Quotation ? 'Price offer' : 'Invoice')." {$paper->number}", 'url' => Paper::at($paper),
            ])->all(),
        ];
    }
}
