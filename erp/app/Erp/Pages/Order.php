<?php

namespace App\Erp\Pages;

use App\Erp\OrderSheet;
use App\Erp\Page;
use App\Models\Deal;
use App\Models\Supplier;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;

/**
 * One order, all of it on one page. The page itself is erp.js ("erpOrder") on top
 * of OrderSheet: every box saves alone through OrderController, and what asks a
 * question is a pop-up of Quick.
 */
class Order extends Page
{
    protected string $view = 'erp.pages.order';

    #[Locked]
    public int $dealId;

    public static function getRoutePath(Panel $panel): string
    {
        return '/orders/{deal}';
    }

    public function mount(Deal $deal): void
    {
        $this->dealId = $deal->id;

        if ($deal->is_service) {
            $invoice = $deal->invoices()->latest('id')->first();
            $this->redirect($invoice ? Paper::at($invoice) : Client::getUrl(['customer' => $deal->customer_id], panel: 'new'));
        }
    }

    public function getTitle(): string
    {
        $deal = Deal::query()->with('customer')->findOrFail($this->dealId);

        return trim("{$deal->customer?->name} {$deal->number}");
    }

    /** The head is part of the sheet, so a new name or date shows at once. */
    public function getHeader(): ?View
    {
        return view('erp.shell.nothing');
    }

    /** erp.js fetches the sheet again by itself after a pop-up, so this page is not drawn anew. */
    public function changed(): void {}

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'sheet' => OrderSheet::of(Deal::findOrFail($this->dealId)),
            'base' => parse_url(Home::getUrl(panel: 'new'), PHP_URL_PATH),
            'suppliers' => Supplier::query()->orderBy('name')->pluck('name'),
            'back' => Orders::getUrl(panel: 'new'),
            'signIn' => Filament::getPanel('new')->getLoginUrl(),
        ];
    }
}
