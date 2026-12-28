<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\Quick;
use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\DealLine;
use App\Services\Customers\CustomerAccount;
use App\Services\Deals\Finished;
use App\Services\Deals\ItemSteps;
use App\Services\Deals\Profit;
use App\Support\ItemPhoto;
use App\Support\Kurdistan;
use App\Support\Money;
use App\Support\Pricing;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class Orders extends Page
{
    public const WITH = [...Profit::WITH, 'customer', 'payments.allocations'];

    public const TABS = ['open' => 'Open', 'owed' => 'Waiting for payment', 'finished' => 'Finished', 'all' => 'All'];

    protected static ?string $title = 'Orders';

    protected string $view = 'erp.pages.orders';

    #[Url(except: 'open')]
    public string $show = 'open';

    #[Url(except: '')]
    public string $q = '';

    public int $many = 25;

    /** A search looks in all orders; press a button to look only there. */
    public function updatingQ(string $typed): void
    {
        $this->show = match (true) {
            trim($typed) === '' => 'open',
            trim($this->q) === '' => 'all',
            default => $this->show,
        };
    }

    public function more(): void
    {
        $this->many += 25;
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('order')->label('New order')->color('gray')->alpineClickHandler(Quick::opens('order'))];
    }

    protected function getViewData(): array
    {
        $show = isset(self::TABS[$this->show]) ? $this->show : 'open';
        $finished = Finished::ids();
        $in = fn (string $tab): Builder => match ($tab) {
            'open' => Deal::foundBy($this->q)->whereNot('status', 'cancelled')->whereKeyNot($finished),
            'owed' => Deal::foundBy($this->q)->whereHas('invoices', fn ($invoice) => $invoice->notPaid()),
            'finished' => Deal::foundBy($this->q)->whereKey($finished),
            'all' => Deal::foundBy($this->q),
        };
        $orders = $in($show)->with(self::WITH)
            ->orderByDesc('deal_date')->orderByDesc('id')->limit($this->many + 1)->get();

        return [
            'show' => $show,
            'counts' => array_map(fn (string $tab) => $in($tab)->count(), array_combine($tabs = array_keys(self::TABS), $tabs)),
            'rows' => $orders->take($this->many)->map(fn (Deal $deal) => self::row($deal, $finished->contains($deal->id)))->all(),
            'more' => $orders->count() > $this->many,
        ];
    }

    /** @return array<string, mixed> an order as order-row.blade.php shows it, loaded WITH */
    public static function row(Deal $deal, bool $finished): array
    {
        $profit = Profit::of($deal);
        $steps = $deal->lines->countBy(fn (DealLine $line) => ItemSteps::of($line));
        $left = CustomerAccount::ofOrder($deal)['left'];
        $owes = array_any($left, fn (Money $money) => $money->isPositive());
        $billed = $deal->invoices->contains('status', '!=', 'cancelled');

        return [
            'id' => $deal->id,
            'url' => Order::getUrl(['deal' => $deal->id]),
            'client' => $deal->customer?->name ?? 'Client deleted',
            'number' => $deal->number,
            'date' => Kurdistan::day($deal->deal_date),
            'photos' => $deal->lines->pluck('photo_path')->filter()->take(3)->map(fn (string $path) => ItemPhoto::url($path))->values()->all(),
            'state' => match (true) {
                $deal->status === 'cancelled' => 'Cancelled',
                $finished => 'Finished',
                default => null,
            },
            'goods' => collect(ItemSteps::NAMES)->intersectByKeys($steps)->map(fn (string $name, string $step) => [$step, "{$steps[$step]} ".lcfirst($name)])->values()->all(),
            'batches' => $finished ? [] : $deal->lines->pluck('consignment')->filter()->unique('id')->map(fn (Consignment $delivery) => $delivery->name())->values()->all(),
            'left' => match (true) {
                $left === [] && $billed => 'Paid',
                $left === [] => $deal->status === 'cancelled' ? '' : 'No invoice yet',
                ! $owes && ! $billed => CustomerAccount::words(array_map(fn (Money $money) => $money->negated(), $left)).' paid before the invoice',
                default => CustomerAccount::words($left),
            },
            'owes' => $owes,
            'profit' => Pricing::cash($profit->profit)->short(),
            'loss' => $profit->profit->isNegative(),
            'final' => $profit->isFinal(),
            'pdfs' => $deal->invoices->where('status', '!=', 'cancelled')->sortBy('id')->map(fn (CustomerInvoice $invoice) => [
                'name' => $invoice->type === 'shipping' ? 'Delivery PDF' : 'Invoice PDF',
                'number' => $invoice->number,
                'url' => route('filament.new.paper', ['invoice', $invoice->id, 'pdf' => 1], false),
            ])->values()->all(),
        ];
    }
}
