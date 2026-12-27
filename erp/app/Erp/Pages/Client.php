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
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\PaperWords;
use App\Support\Pricing;
use Filament\Actions\Action;
use Filament\Panel;
use Livewire\Attributes\Locked;

/** One client: what is left to pay, their orders and their payments. */
class Client extends Page
{
    private const MANY = 10;

    protected string $view = 'erp.pages.client';

    #[Locked]
    public int $clientId;

    public static function getRoutePath(Panel $panel): string
    {
        return '/clients/{customer}';
    }

    public function mount(Customer $customer): void
    {
        $this->clientId = $customer->id;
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

        return [
            'page' => ClientDoor::isOpen($client) ? self::theirPage($client) : null,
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
            'orders' => $client->deals()->with(Orders::WITH)->latest('deal_date')->latest('id')->limit(self::MANY)->get()
                ->map(fn (Deal $deal) => Orders::row($deal, $finished->contains($deal->id)))->all(),
            'allOrders' => $client->deals()->count() > self::MANY ? Orders::getUrl(['q' => $client->name, 'show' => 'all']) : null,
            'payments' => PaymentRow::newest($client->payments()->with(PaymentRow::FROM_CLIENT)->get(), self::MANY),
            'allPayments' => $client->payments->count() > self::MANY ? Payments::getUrl(['q' => $client->name]) : null,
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
