<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Clients;
use App\Erp\Pages\Payments;
use App\Erp\Pages\Supplier;
use App\Erp\Pages\Suppliers;
use App\Erp\Pages\WhatIOwe;
use App\Erp\Pages\WhoOwesMe;
use App\Livewire\UndoDelete;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Deal;
use App\Models\Supplier as SupplierRecord;
use App\Models\SupplierPayment;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\SupplierPaymentWriter;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Money (who owes me, what I owe, payments) and Lists (clients, suppliers). */
class MoneyPagesTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 09:00:00');
    }

    /** An order of this client with one item, and its invoice, made on that day. */
    private function billed(string $client, string $total, string $on = '2026-12-01', array $order = []): CustomerInvoice
    {
        $this->travelTo("{$on} 09:00:00");
        $deal = $this->order($order + ['customer_id' => $this->client($client)->id, 'deal_date' => $on]);
        $this->item($deal, ['unit_price' => $total, 'costs_nothing' => true]);
        $invoice = app(InvoiceWriter::class)->make($deal->fresh());
        $this->travelTo('2026-12-27 09:00:00');

        return $invoice;
    }

    private function received(string $client, string $amount, string $on = '2026-12-05', ?int $deal = null): CustomerPayment
    {
        return app(PaymentWriter::class)->receive($this->client($client), $amount, 'USD', paidAt: $on, dealId: $deal, settle: true);
    }

    /** An order with things bought, and not paid yet, from these suppliers: [supplier, what, how many, bought?]. */
    private function buying(array ...$items): Deal
    {
        $deal = $this->order();
        foreach ($items as [$supplier, $what, $quantity, $bought]) {
            $this->item($deal, ['description' => $what, 'quantity' => $quantity, 'unit_cost' => 70.5, 'unit_price' => 20,
                'supplier_id' => $this->supplier($supplier)->id, 'bought_at' => $bought ? '2026-12-01' : null]);
        }

        return $this->sync($deal);
    }

    /** @return list<list<mixed>> these fields of each row */
    private static function of(array $rows, array $fields): array
    {
        return array_map(fn (array $row) => array_map(fn (string $field) => $row[$field], $fields), array_values($rows));
    }

    // ------------------------------------------------------ who owes me

    #[Test]
    public function who_owes_me_is_counted_in_each_currency_with_the_days_of_the_oldest_invoice(): void
    {
        $this->billed('Client A', '380', '2026-10-28');
        $this->billed('Client A', '100', '2026-12-20');
        $this->billed('Client B', '120000', '2026-12-26', ['sell_currency' => 'IQD']);
        $this->billed('Client C', '50');
        $this->received('Client C', '50');
        $this->client('Client D', ['opening_balance' => 250]);

        $page = Livewire::test(WhoOwesMe::class);
        $this->assertSame('$730 + 120,000 IQD', $page->viewData('total'));
        $this->assertSame([
            ['Client A', '2 unpaid invoices, the oldest 60 days', '$480'],
            ['Client D', 'Earlier balance', '$250'],
            ['Client B', '1 unpaid invoice, 1 day', '120,000 IQD'],
        ], self::of($page->viewData('rows'), ['name', 'says', 'amount']));
        $page->assertSee("/erp/new/clients/{$this->client('Client A')->id}", false);
    }

    #[Test]
    public function money_that_waits_for_an_invoice_stands_apart(): void
    {
        Livewire::test(WhoOwesMe::class)->assertSee('Nobody owes you anything');
        $this->received('Client E', '200');

        $page = Livewire::test(WhoOwesMe::class)->assertSee('Nobody owes you anything');
        $this->assertSame([['Client E', '$200']], self::of($page->viewData('credits'), ['name', 'amount']));
        $this->assertSame([], $page->viewData('rows'));
    }

    #[Test]
    public function a_payment_can_be_typed_from_the_row_of_a_client(): void
    {
        $this->billed('Client B', '300', order: ['sell_currency' => 'USD']);
        $client = $this->client('Client A');
        $this->billed('Client A', '148000', order: ['sell_currency' => 'IQD']);

        $page = $this->open('received', ['client' => $client->id])->assertMountedActionModalSee('Client A paid me')
            ->assertFormFieldDoesNotExist('client')->assertFormFieldIsVisible('rate');
        $page->fillForm(['amount' => '148000', 'currency' => 'IQD'])->callMountedAction()->assertHasNoFormErrors()->assertNotified('Payment saved');

        $this->assertSame([$client->id], CustomerPayment::query()->pluck('customer_id')->all());
        $this->assertSame(['Client B'], array_column(Livewire::test(WhoOwesMe::class)->viewData('rows'), 'name'));
    }

    // ------------------------------------------------------ what I owe

    #[Test]
    public function what_i_owe_counts_only_what_is_bought(): void
    {
        $deal = $this->buying(['Supplier A', 'Lamp', 10, true], ['Supplier A', 'Desk', 5, false], ['Supplier B', 'Chair', 2, false]);
        $this->supplier('Supplier C', ['opening_balance' => 40]);

        $page = Livewire::test(WhatIOwe::class);
        $this->assertSame('$40 + ¥705', $page->viewData('total'));
        $this->assertSame([['Supplier A', "Client A {$deal->number}", '¥705', ['paid', ['supplier' => $this->supplier()->id]]], ['Supplier C', 'Earlier balance', '$40', null]],
            self::of($page->viewData('rows'), ['name', 'says', 'amount', 'opens']));
        $page->assertSee("/erp/new/suppliers/{$this->supplier()->id}", false);
    }

    #[Test]
    public function a_supplier_is_paid_from_their_row(): void
    {
        $deal = $this->buying(['Supplier B', 'Chair', 2, true], ['Supplier A', 'Lamp', 10, true]);
        $supplier = $this->supplier('Supplier A');
        $purchase = $deal->purchases()->where('supplier_id', $supplier->id)->value('id');

        $this->open('paid', ['supplier' => $supplier->id])->assertMountedActionModalSee('I paid Supplier A')
            ->assertFormFieldDoesNotExist('supplier')->assertSchemaStateSet(["amounts.{$purchase}" => '705'])
            ->callMountedAction()->assertNotified('Payment saved');
        $this->assertSame(['Supplier B'], array_column(Livewire::test(WhatIOwe::class)->viewData('rows'), 'name'));
    }

    /** The row says what is owed for what is bought, so that is what the pop-up fills in. */
    #[Test]
    public function the_pay_button_fills_in_what_the_row_says(): void
    {
        $bought = $this->buying(['Supplier A', 'Lamp', 10, true], ['Supplier A', 'Desk', 5, false]);
        $later = $this->buying(['Supplier A', 'Sofa', 1, false]);
        $id = fn (Deal $deal) => $deal->purchases()->value('id');

        $this->open('paid', ['supplier' => $this->supplier()->id])->assertSchemaStateSet(["amounts.{$id($bought)}" => '705'])
            ->assertFormFieldDoesNotExist("amounts.{$id($later)}")->callMountedAction()->assertNotified('Payment saved');
        // the desk was not paid with it, so it still has to be bought
        $this->assertSame(['Lamp'], $bought->lines()->whereNotNull('bought_at')->pluck('description')->all());
    }

    #[Test]
    public function with_nothing_owed_the_pop_up_pays_for_what_is_still_to_buy(): void
    {
        $page = fn () => Livewire::test(Supplier::class, ['supplier' => $this->supplier()]);
        $page()->assertActionHidden('payment');

        $id = $this->buying(['Supplier A', 'Sofa', 1, false])->purchases()->value('id');
        $page()->assertActionVisible('payment');
        $this->open('paid', ['supplier' => $this->supplier()->id])->assertSchemaStateSet(["amounts.{$id}" => '70.5'])->callMountedAction()->assertNotified('Payment saved');
        $page()->assertActionHidden('payment');
    }

    #[Test]
    public function money_a_supplier_holds_stands_apart(): void
    {
        $deal = $this->buying(['Supplier A', 'Lamp', 10, true], ['Supplier B', 'Chair', 2, true]);
        app(SupplierPaymentWriter::class)->record($deal->purchases()->where('supplier_id', $this->supplier()->id)->sole(), '905', 'CNY');

        $page = Livewire::test(WhatIOwe::class);
        $this->assertSame('¥141', $page->viewData('total'));
        $this->assertSame([['Supplier A', '¥200']], self::of($page->viewData('credits'), ['name', 'amount']));
    }

    // ------------------------------------------------------ payments

    #[Test]
    public function payments_both_ways_stand_in_one_list_the_newest_first(): void
    {
        $deal = $this->exampleOrder();
        $this->received('Client A', '1000', '2026-10-05', $deal->id);
        app(PaymentWriter::class)->refund($this->client(), '20', 'USD', paidAt: '2026-12-01', notes: 'One lamp broken');

        $rows = Livewire::test(Payments::class)->viewData('rows');
        $this->assertSame([
            ['Money back to Client A', '1 Dec', '−$20'],
            ['Client A paid me', '5 Oct', '+$1,000'],
            ['I paid Supplier B', '2 Oct', '−¥2,115'],
            ['I paid Supplier A', '2 Oct', '−¥3,525'],
        ], self::of($rows, ['name', 'date', 'amount']));
        $this->assertStringContainsString('One lamp broken', $rows[0]['says']);
        $this->assertStringContainsString($deal->number, $rows[1]['says']);
        $this->assertStringContainsString('cost me $306', $rows[2]['says']);

        $names = fn (array $set) => array_column(Livewire::test(Payments::class)->set($set)->viewData('rows'), 'name');
        $this->assertSame(['Money back to Client A', 'Client A paid me'], $names(['show' => 'in']));
        $this->assertSame(['I paid Supplier B', 'I paid Supplier A'], $names(['show' => 'out']));
        $this->assertSame(['I paid Supplier B'], $names(['q' => 'supplier b']));
        $this->assertSame([], $names(['q' => 'nobody']));
    }

    #[Test]
    public function a_long_list_of_payments_shows_the_rest_on_a_press(): void
    {
        foreach (range(1, 32) as $n) {
            $this->received('Client A', (string) $n, CarbonImmutable::parse('2026-10-01')->addDays($n)->toDateString());
        }

        $page = Livewire::test(Payments::class)->assertSee('Show more');
        $this->assertCount(30, $page->viewData('rows'));
        $page->call('more')->assertDontSee('Show more');
        $this->assertCount(32, $page->viewData('rows'));
    }

    #[Test]
    public function a_payment_deleted_by_mistake_comes_back(): void
    {
        $this->billed('Client A', '380');
        $payment = $this->received('Client A', '380');
        $this->assertSame([], Livewire::test(WhoOwesMe::class)->viewData('rows'));

        Livewire::test(Payments::class)->assertSee('received')->assertSee('Client A paid me');
        $this->open('received', ['payment' => $payment->id])->callMountedAction(['delete' => true])->assertNotified('Payment deleted');
        $this->assertSame('$380', Livewire::test(WhoOwesMe::class)->viewData('total'));
        $this->assertSame([], Livewire::test(Payments::class)->viewData('rows'));

        Livewire::test(UndoDelete::class)->dispatch('undo-delete', ['model' => CustomerPayment::class, 'key' => $payment->id]);
        $this->assertSame([], Livewire::test(WhoOwesMe::class)->viewData('rows'));
        $this->assertCount(1, Livewire::test(Payments::class)->viewData('rows'));
    }

    /** The old ERP could save money for a supplier without an order: it is shown, there is nothing to change on it. */
    #[Test]
    public function an_old_payment_without_an_order_is_only_shown(): void
    {
        SupplierPayment::create(['supplier_id' => $this->supplier()->id, 'number' => 'SP-OLD', 'amount' => 100, 'currency' => 'CNY', 'exchange_rate' => 7.05,
            'base_amount' => 14.18, 'method' => 'bank', 'paid_at' => '2026-10-01']);

        $this->assertSame([['I paid Supplier A', null]], self::of(Livewire::test(Payments::class)->viewData('rows'), ['name', 'opens']));
    }

    // ------------------------------------------------------ clients

    #[Test]
    public function a_client_needs_only_a_name(): void
    {
        $this->open('client')->callMountedAction()->assertHasFormErrors(['name' => 'required']);
        $this->press('client', typed: ['name' => '  Karwan   Ali '])->assertRedirect(Client::getUrl(['customer' => Customer::query()->sole()->id]));

        $client = Customer::query()->sole();
        $this->assertSame(['Karwan Ali', 'en', 'USD'], [$client->name, $client->document_language, $client->default_currency]);
        $this->assertRefused($this->open('client')->fillForm(['name' => 'karwan ali']), 'There is a client with this name already');
        $this->assertSame(1, Customer::query()->count());
    }

    #[Test]
    public function the_rest_about_a_client_can_come_later(): void
    {
        $client = $this->client('Karwan');
        $this->client('Shilan');

        $this->open('client', ['client' => $client->id])->assertFormFieldIsHidden('opening_balance');
        $this->press('client', ['client' => $client->id], ['name' => 'karwan', 'phone' => '0750 123 4567', 'document_language' => 'ckb', 'name_ku' => 'کاروان', 'default_currency' => 'IQD', 'notes' => 'Pays late']);
        $this->assertSame(['karwan', '0750 123 4567', 'ckb', 'کاروان', 'IQD', 'Pays late'], array_values($client->fresh()->only(['name', 'phone', 'document_language', 'name_ku', 'default_currency', 'notes'])));
        $this->assertRefused($this->open('client', ['client' => $client->id])->fillForm(['name' => 'Shilan']), 'There is a client with this name already');

        // what they owed before the ERP: only there when there is any
        $client->update(['opening_balance' => 250]);
        $this->press('client', ['client' => $client->id], ['opening_balance' => '100.5']);
        $this->assertSame('100.50', $client->fresh()->opening_balance);
        $this->press('client', ['client' => $client->id], ['opening_balance' => null]);
        $this->assertSame('0.00', $client->fresh()->opening_balance);
    }

    #[Test]
    public function a_client_with_orders_or_money_is_not_deleted(): void
    {
        $this->billed('Client A', '380');
        $this->received('Client B', '50');
        $typo = $this->client('Cleint A');

        $delete = fn (string $name) => $this->open('client', ['client' => $this->client($name)->id])->callMountedAction(['delete' => true]);
        $delete('Client A')->assertNotified('Client A has 1 order. Give it to another client or delete it first');
        $delete('Client B')->assertNotified('Client B has 1 payment. Delete it first');
        $delete('Cleint A')->assertNotified('Cleint A deleted')->assertRedirect(Clients::getUrl())->assertNotDispatched('erp-changed');
        $this->assertSame(['Client A', 'Client B'], Customer::query()->orderBy('name')->pluck('name')->all());

        Livewire::test(UndoDelete::class)->dispatch('undo-delete', ['model' => Customer::class, 'key' => $typo->id]);
        $this->assertSame(3, Customer::query()->count());
    }

    #[Test]
    public function the_clients_stand_by_name_with_what_is_left(): void
    {
        $this->billed('Zana', '380');
        $this->received('Aso', '20');
        $this->client('Karwan', ['phone' => '0750 123 4567', 'name_ku' => 'کاروان']);
        $this->order(['customer_id' => $this->client('Zana')->id]);

        $page = Livewire::test(Clients::class);
        $this->assertSame([['Aso', '', '$20 credit'], ['Karwan', '0750 123 4567', ''], ['Zana', '2 open orders', '$380']], self::of($page->viewData('rows'), ['name', 'says', 'amount']));

        foreach (['kar', '123 4567', '1234567', 'کاروان'] as $typed) {
            $this->assertSame(['Karwan'], array_column(Livewire::test(Clients::class)->set('q', $typed)->viewData('rows'), 'name'), $typed);
        }
        Livewire::test(Clients::class)->set('q', 'nobody')->assertSee('Nobody found');
    }

    #[Test]
    public function the_page_of_a_client_has_what_is_left_the_orders_and_the_payments(): void
    {
        $old = $this->billed('Client A', '380', '2026-10-28');
        $new = $this->billed('Client A', '90', '2026-12-27');
        $this->billed('Client B', '7000');
        $this->received('Client A', '100', deal: $old->deal_id);
        $client = $this->client();
        $client->update(['opening_balance' => 25, 'phone' => '0750 123 4567']);

        $page = Livewire::test(Client::class, ['customer' => $client]);
        $this->assertSame('$395', $page->viewData('left'));
        $this->assertSame([[$old->number, '60 days', '$280'], [$new->number, 'made today', '$90']], self::of($page->viewData('unpaid'), ['name', 'says', 'amount']));
        $this->assertSame('$25', $page->viewData('earlier'));
        $this->assertSame([$new->deal->number, $old->deal->number], array_column($page->viewData('orders'), 'number'));
        $this->assertSame([['Client A paid me', '+$100']], self::of($page->viewData('payments'), ['name', 'amount']));

        $this->get("/erp/new/clients/{$client->id}")->assertOk()->assertSee(['Client A', '0750 123 4567', 'Earlier balance', 'papers in English'])->assertDontSee('7,000');
        $this->get('/erp/new/clients/999')->assertNotFound();
    }

    #[Test]
    public function money_a_client_has_with_me_is_said_on_their_page(): void
    {
        $this->received('Client A', '200');

        $page = Livewire::test(Client::class, ['customer' => $this->client()])->assertSee('$200 waits for the next invoice');
        $this->assertSame([], $page->viewData('unpaid'));
    }

    // ------------------------------------------------------ suppliers

    #[Test]
    public function a_supplier_needs_only_a_name_too(): void
    {
        $this->press('supplier', typed: ['name' => 'Foshan Lights'])->assertRedirect(Supplier::getUrl(['supplier' => SupplierRecord::query()->sole()->id]));
        $supplier = SupplierRecord::query()->sole();
        $this->press('supplier', ['supplier' => $supplier->id], ['name' => 'Foshan Lights', 'phone' => '+86 757', 'wechat_id' => 'foshan88', 'notes' => 'Miss Chen']);
        $this->assertSame(['+86 757', 'foshan88', 'Miss Chen'], array_values($supplier->fresh()->only(['phone', 'wechat_id', 'notes'])));
        $this->assertRefused($this->open('supplier')->fillForm(['name' => 'foshan lights']), 'There is a supplier with this name already');
    }

    #[Test]
    public function a_supplier_with_items_is_not_deleted(): void
    {
        $this->buying(['Supplier A', 'Lamp', 10, true]);
        $this->supplier('Suplier A');

        $delete = fn (string $name) => $this->open('supplier', ['supplier' => $this->supplier($name)->id])->callMountedAction(['delete' => true]);
        $delete('Supplier A')->assertNotified('Supplier A is in 1 order. Give its items another supplier first');
        $delete('Suplier A')->assertNotified('Suplier A deleted');
        $this->assertSame(['Supplier A'], SupplierRecord::query()->pluck('name')->all());
    }

    #[Test]
    public function the_suppliers_and_the_page_of_one(): void
    {
        $deal = $this->buying(['Supplier A', 'Lamp', 10, true], ['Supplier A', 'Desk', 5, true], ['Supplier B', 'Chair', 2, false]);
        $example = $this->exampleOrder();

        $page = Livewire::test(Suppliers::class);
        $this->assertSame([['Supplier A', '2 orders', '¥1,057.50'], ['Supplier B', '2 orders', '']], self::of($page->viewData('rows'), ['name', 'says', 'amount']));

        $page = Livewire::test(Supplier::class, ['supplier' => $this->supplier()]);
        $this->assertSame('¥1,057.50', $page->viewData('left'));
        $this->assertSame([["Client A, {$example->number}", 'Crystals', '¥3,525', 'paid'], ["Client A, {$deal->number}", 'Lamp, Desk', '¥1,057.50', '¥1,057.50 left']],
            self::of($page->viewData('orders'), ['name', 'says', 'amount', 'state']));
        $this->assertSame([['I paid Supplier A', '−¥3,525']], self::of($page->viewData('payments'), ['name', 'amount']));
        $this->get("/erp/new/suppliers/{$this->supplier()->id}")->assertOk()->assertSee("/erp/new/orders/{$deal->id}", false)->assertSeeText('Lamp, Desk');
    }

    #[Test]
    public function the_search_finds_clients_and_suppliers(): void
    {
        $client = $this->client('Karwan Ali', ['phone' => '0750 123 4567']);
        $supplier = $this->supplier('Foshan Lights');

        foreach (['karwan', '1234567'] as $typed) {
            Livewire::test(GlobalSearch::class)->set('search', $typed)->assertSee("/erp/new/clients/{$client->id}", false)->assertDontSee("/erp/new/suppliers/{$supplier->id}", false);
        }
        Livewire::test(GlobalSearch::class)->set('search', 'foshan')->assertSee("/erp/new/suppliers/{$supplier->id}", false);
    }
}
