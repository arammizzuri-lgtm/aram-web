<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Erp\PaymentRow;
use App\Models\CustomerPayment;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/** Money both ways in one list, as it came and went. */
class Payments extends Page
{
    public const TABS = ['all' => 'All', 'in' => 'From clients', 'out' => 'To suppliers'];

    protected static ?string $title = 'Payments';

    protected string $view = 'erp.pages.payments';

    #[Url(except: 'all')]
    public string $show = 'all';

    #[Url(except: '')]
    public string $q = '';

    public int $many = 30;

    public function more(): void
    {
        $this->many += 30;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $newest = fn (Builder $payments, string $whose) => $payments
            ->when(trim($this->q) !== '', fn (Builder $payments) => $payments->whereHas($whose, fn (Builder $person) => $person->foundBy($this->q)))
            ->latest('paid_at')->latest('id')->limit($this->many + 1)->get()->toBase();
        $payments = ($this->show === 'out' ? collect() : $newest(CustomerPayment::query()->with(PaymentRow::FROM_CLIENT), 'customer'))
            ->concat($this->show === 'in' ? [] : $newest(SupplierPayment::query()->with(PaymentRow::TO_SUPPLIER), 'supplier'));

        return ['rows' => PaymentRow::newest($payments, $this->many), 'more' => $payments->count() > $this->many];
    }
}
