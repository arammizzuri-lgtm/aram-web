<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Order;
use App\Erp\Pages\Orders;
use App\Livewire\UndoDelete;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\SupplierPayment;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use App\Support\Kurdistan;
use Filament\Forms\Components\Select;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

class QuickOrderTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    #[Test]
    public function a_new_order_needs_only_a_client_and_opens(): void
    {
        $this->order();
        $karwan = $this->client('Karwan', ['default_currency' => 'IQD']);

        $page = $this->press('order', [], ['client' => $karwan->id]);

        $order = Deal::query()->latest('id')->first();
        $this->assertSame([$karwan->id, 'IQD', 7.05, 1480.0, Kurdistan::today()->toDateString()],
            [$order->customer_id, $order->sell_currency, (float) $order->rmb_usd_rate, (float) $order->iqd_usd_rate, $order->deal_date->toDateString()]);
        $page->assertRedirect(Order::getUrl(['deal' => $order->id], panel: 'new'));

        $this->open('order')->callMountedAction()->assertHasFormErrors(['client' => 'required']);
    }

    #[Test]
    public function a_name_the_erp_does_not_know_becomes_a_client(): void
    {
        $this->client('Shilan');
        $finds = fn (string $typed, array $shows) => $this->open('order')->assertFormFieldExists('client',
            checkFieldUsing: fn (Select $box) => $this->assertSame($shows, array_values($box->getSearchResults($typed))) === null);
        $finds('shi', ['Shilan', 'Add “shi” as a new client']);
        $finds(' SHILAN ', ['Shilan']);

        $this->press('order', [], ['client' => 'new:Karwan  Ahmed']);
        $this->press('order', [], ['client' => 'new:karwan ahmed']);
        $this->assertSame(['Shilan', 'Karwan Ahmed'], Customer::query()->orderBy('id')->pluck('name')->all());
        $this->assertSame(2, Deal::query()->count());
    }

    #[Test]
    public function client_date_currency_and_rates_of_an_order(): void
    {
        $deal = $this->order();
        $this->item($deal, ['unit_price' => 8]);
        $other = $this->client('Client B');

        $this->open('details', ['deal' => $deal->id])->assertSchemaStateSet([
            'client' => $deal->customer_id, 'date' => '2026-10-01', 'currency' => 'USD', 'rmb_usd_rate' => '7.05', 'iqd_usd_rate' => '1,480',
        ]);
        $this->press('details', ['deal' => $deal->id], [
            'client' => $other->id, 'date' => '2026-09-30', 'currency' => 'IQD', 'rmb_usd_rate' => '٧٫١', 'iqd_usd_rate' => '1,500',
        ]);

        $deal = $deal->fresh('lines');
        $this->assertSame([$other->id, '2026-09-30', 'IQD', 7.1, 1500.0, 12000.0],
            [$deal->customer_id, $deal->deal_date->toDateString(), $deal->sell_currency, (float) $deal->rmb_usd_rate, (float) $deal->iqd_usd_rate, (float) $deal->lines[0]->unit_price]);

        $this->open('details', ['deal' => $deal->id])->fillForm(['rmb_usd_rate' => 'seven'])->callMountedAction()
            ->assertHasFormErrors(['rmb_usd_rate' => 'Type a number, like 35.25']);
    }

    #[Test]
    public function an_item_is_split_and_joined_again(): void
    {
        $deal = $this->order();
        $crystals = $this->item($deal, ['description' => 'Crystals', 'quantity' => 100]);
        $about = ['deal' => $deal->id, 'line' => $crystals->id];

        $this->assertRefused($this->open('split', $about)->fillForm(['quantity' => '100']), 'Type less than 100');
        $this->press('split', $about, ['quantity' => '٣٠']);
        $this->assertSame([70.0, 30.0], $deal->lines()->pluck('quantity')->map(fn ($quantity) => (float) $quantity)->all());

        $this->assertAsksNothing($this->press('join', $about));
        $this->assertSame([100.0], $deal->lines()->pluck('quantity')->map(fn ($quantity) => (float) $quantity)->all());
    }

    #[Test]
    public function finishing_an_order_first_says_what_is_still_open(): void
    {
        $deal = $this->exampleOrder();

        $page = $this->open('finish', ['deal' => $deal->id])->assertMountedActionModalSee(['Finish this order?', 'Sea 7: the cost is a guess', 'The goods have no invoice']);
        $this->assertNull($deal->fresh()->closed_at);
        $page->callMountedAction()->assertDispatched('erp-changed');
        $this->assertNotNull($deal->fresh()->closed_at);

        $this->assertAsksNothing($this->press('reopen', ['deal' => $deal->id]));
        $this->assertNull($deal->fresh()->closed_at);
    }

    #[Test]
    public function cancelling_asks_only_about_money_that_went_to_china(): void
    {
        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal);
        app(PaymentWriter::class)->receive($deal->customer, 500, 'USD', dealId: $deal->id, settle: true);
        [$a, $b] = $deal->purchases()->orderBy('id')->get();

        $this->open('cancel', ['deal' => $deal->id])->assertMountedActionModalSee(['Its invoices are withdrawn.', 'What Client A paid stays', 'Supplier A gave back', 'You paid ¥3,525.']);
        $this->press('cancel', ['deal' => $deal->id], ["back.{$a->id}" => '3,525']);

        $deal = $deal->fresh(['invoices', 'purchases.payments']);
        $this->assertSame(['cancelled', 'cancelled'], [$deal->status, $deal->invoices[0]->status]);
        $this->assertSame([0.0, 2115.0], $deal->purchases->sortBy('id')->map(fn ($purchase) => (float) $purchase->payments->sum('amount'))->values()->all());

        $simple = $this->order();
        $this->open('cancel', ['deal' => $simple->id])->assertMountedActionModalSee('Cancel this order?')->assertMountedActionModalDontSee('gave back')->callMountedAction();
        $this->assertSame('cancelled', $simple->fresh()->status);
    }

    #[Test]
    public function an_order_is_deleted_only_while_no_money_or_paper_hangs_on_it_and_comes_back_with_undo(): void
    {
        $deal = $this->order();
        $this->item($deal, ['unit_price' => 8]);

        $this->press('deleteOrder', ['deal' => $deal->id])->assertRedirect(Orders::getUrl(panel: 'new'));
        $this->assertSoftDeleted($deal);
        Livewire::test(UndoDelete::class)->dispatch('undo-delete', ['model' => Deal::class, 'key' => $deal->id]);
        $this->assertNotSoftDeleted($deal);

        app(InvoiceWriter::class)->make($deal->fresh());
        $this->assertRefused($this->open('deleteOrder', ['deal' => $deal->id]), 'There is an invoice or a payment on it. Cancel the order instead');
        $this->assertNotSoftDeleted($deal);
        $this->assertSame(0, SupplierPayment::query()->count());
    }
}
