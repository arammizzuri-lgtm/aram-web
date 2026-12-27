<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Statement as StatementPage;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Services\Customers\ClientDoor;
use App\Services\Customers\Statement;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** The statement of a client: every invoice, every payment, and what is left, on one paper. */
class StatementTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-27 09:00:00');
        $this->signIn();
    }

    private function invoice(string $total, string $currency = 'USD', string $on = '2026-11-01', string $type = 'goods'): CustomerInvoice
    {
        $deal = $this->order(['sell_currency' => $currency]);
        $this->item($deal, ['quantity' => 1, 'unit_price' => $total]);
        $invoice = app(InvoiceWriter::class)->make($this->sync($deal));
        $invoice->update(['invoice_date' => $on, 'type' => $type]);

        return $invoice;
    }

    private function pays(string $amount, string $currency = 'USD', string $on = '2026-11-10', ?float $rate = null, bool $paysAll = false): void
    {
        app(PaymentWriter::class)->receive($this->client(), $amount, $currency, $rate, $on, settle: true, paysAll: $paysAll);
    }

    /** @return array<string, mixed> */
    private function sheet(string $language = 'en'): array
    {
        return Statement::of($this->client()->fresh(), $language);
    }

    /**
     * Each line as [day, what, more, invoice, paid, left], under the name of its currency when there are two.
     *
     * @return array<string, list<list<?string>>>
     */
    private function lines(string $language = 'en'): array
    {
        return collect($this->sheet($language)['parts'])->mapWithKeys(fn (array $part) => [$part['title'] ?? '' => array_map(array_values(...), $part['rows'])])->all();
    }

    private function paper(string $more = '', ?Customer $client = null): TestResponse
    {
        Livewire::flushState();   // else a page of an earlier test makes Livewire put its script, with a random code, into this one

        return $this->get(route('filament.new.statement', $client ?? $this->client()).$more)->assertOk();
    }

    private function page(): Testable
    {
        Filament::setCurrentPanel('new');
        Filament::bootCurrentPanel();

        return Livewire::test(StatementPage::class, ['customer' => $this->client()->fresh()]);
    }

    // ------------------------------------------------- what it says

    #[Test]
    public function line_by_line_to_what_is_left(): void
    {
        $this->client()->update(['opening_balance' => 25.5]);
        [$goods, $delivery] = [$this->invoice('1300'), $this->invoice('80', on: '2026-11-12', type: 'shipping')];
        $this->pays('1000');
        app(PaymentWriter::class)->refund($this->client(), '20', 'USD', paidAt: '2026-11-20');

        $this->assertSame(['' => [
            [null, 'From before', null, '$25.50', null, '$25.50'],
            ['1 Nov 2026', "Invoice {$goods->number}", null, '$1,300.00', null, '$1,325.50'],
            ['10 Nov 2026', 'Payment', null, null, '$1,000.00', '$325.50'],
            ['12 Nov 2026', "Delivery invoice {$delivery->number}", null, '$80.00', null, '$405.50'],
            ['20 Nov 2026', 'Money back', null, null, '−$20.00', '$425.50'],
        ]], $this->lines());
        $this->assertSame([['Left to pay', '$425.50']], $this->sheet()['dues']);
    }

    #[Test]
    public function dinars_for_a_dollar_invoice_say_both(): void
    {
        $this->invoice('500');
        $this->pays('148000', 'IQD', rate: 1480);

        $this->assertSame(['10 Nov 2026', 'Payment', '148,000 IQD', null, '$100.00', '$400.00'], $this->lines()[''][1]);
    }

    #[Test]
    public function two_currencies_stand_apart(): void
    {
        $this->invoice('100');
        $this->invoice('148000', 'IQD', '2026-11-02');
        $this->pays('150', rate: 1480);

        ['Dollars' => $dollars, 'Dinars' => $dinars] = $this->lines();
        $this->assertSame([['$100.00', null, '$100.00'], [null, '$100.00', '$0.00']], array_map(fn (array $line) => array_slice($line, 3), $dollars));
        // one payment, a part of it here and a part of it there
        $this->assertSame([['$150.00', null, '$100.00', '$0.00'], ['$150.00', null, '74,000 IQD', '74,000 IQD']], [array_slice($dollars[1], 2), array_slice($dinars[1], 2)]);
        // a currency with nothing left is not named at the end
        $this->assertSame([['Left to pay', '74,000 IQD']], $this->sheet()['dues']);
    }

    #[Test]
    public function money_they_have_with_me_is_called_theirs(): void
    {
        $this->invoice('100');
        $this->invoice('148000', 'IQD', '2026-11-02');
        $this->pays('130', rate: 1480);
        $this->pays('200', on: '2026-11-11', rate: 1480);

        $dues = $this->sheet()['dues'];
        $this->assertSame([['Your money with us', '$130.00']], $dues);
        $this->assertSame('−$130.00', collect($this->lines()['Dollars'])->last()[5]);
    }

    #[Test]
    public function a_small_rest_that_was_let_go_is_said(): void
    {
        $this->invoice('1003');
        $this->pays('1000', paysAll: true);

        $this->assertSame(['10 Nov 2026', 'Rounded', null, null, '$3.00', '$0.00'], $this->lines()[''][2]);
        $this->assertSame([['Left to pay', '$0.00']], $this->sheet()['dues']);
    }

    #[Test]
    public function money_from_before_can_be_theirs(): void
    {
        $this->client()->update(['opening_balance' => -25.5]);

        $this->assertSame([[null, 'From before', null, null, '$25.50', '−$25.50']], $this->lines()['']);
        $this->assertSame([['Your money with us', '$25.50']], $this->sheet()['dues']);
    }

    /** Old invoices have totals like 3207.8679: what can not be seen makes no line and no debt. */
    #[Test]
    public function parts_of_a_cent_are_not_shown(): void
    {
        $this->invoice('3207.8679');
        $this->pays('3207.87');

        $this->assertSame('$0.00', $this->lines()[''][1][5]);
        $this->assertCount(2, $this->lines()['']);
        $this->assertSame([['Left to pay', '$0.00']], $this->sheet()['dues']);
    }

    // ------------------------------------------------- the paper

    #[Test]
    public function it_looks_like_an_invoice(): void
    {
        $this->client()->update(['phone' => '0750 123 4567']);
        $invoice = $this->invoice('1300');
        $this->pays('1000');

        $this->paper()->assertSee('<html lang="en" dir="ltr"', false)->assertSee('<title>Statement Client A 2026-12-27</title>', false)
            ->assertSeeTextInOrder(['Aram Mizuri Sourcing', 'Statement', '27 Dec 2026', 'For', 'Client A', '0750 123 4567',
                'Invoice', 'Paid', 'Left to pay', '1 Nov 2026', "Invoice {$invoice->number}", '$1,300.00', '10 Nov 2026', 'Payment', '$1,000.00', '$300.00', 'Left to pay', '$300.00'])
            // nothing of a single order, and no name of a currency while there is one
            ->assertDontSeeText('Order')->assertDontSeeText('Dollars');
    }

    #[Test]
    public function in_kurdish_from_right_to_left(): void
    {
        $this->client()->update(['name_ku' => 'کڕیاری یەکەم']);
        $invoice = $this->invoice('1300');
        $this->pays('148000', 'IQD', rate: 1480);

        $this->paper('?l=ckb')->assertSee('<html lang="ckb" dir="rtl"', false)
            ->assertSeeTextInOrder(['کەشف حساب', '27/12/2026', 'بۆ', 'کڕیاری یەکەم', '01/11/2026', "پسوڵە {$invoice->number}", '$1,300.00', '10/11/2026', 'پارەدان', 'دینار', 'ماوە', '$1,200.00'])
            ->assertDontSee('<bdi>Client A</bdi>', false)->assertDontSeeText('Payment')->assertDontSeeText('IQD');
    }

    #[Test]
    public function with_nothing_on_it_it_says_so(): void
    {
        $this->paper()->assertSeeText('No invoices and no payments yet')->assertSeeTextInOrder(['Left to pay', '$0.00']);
        $this->get(route('filament.new.statement', 999))->assertNotFound();
    }

    /** The same secrets as on the page of the client: an invoice is only its number here. */
    #[Test]
    public function nothing_on_it_is_only_for_me(): void
    {
        $deal = $this->exampleOrder(['internal_notes' => 'SECRET order', 'commission_percent' => 7]);
        $deal->lines()->update(['source_url' => 'https://secret.example']);
        $this->client()->update(['notes' => 'SECRET client']);
        app(InvoiceWriter::class)->make($deal->fresh());
        app(PaymentWriter::class)->receive($this->client(), '100', 'USD', paidAt: '2026-11-10', notes: 'SECRET payment', reference: 'SECRET reference', settle: true);

        $this->paper()->assertDontSee('SECRET')->assertDontSee('secret.example')->assertDontSee('Supplier')->assertDontSee('commission');
        auth()->forgetUser();
        $this->get(route('filament.new.statement', $this->client()))->assertRedirect();
    }

    // ------------------------------------------------- its page in the ERP

    #[Test]
    public function it_is_sent_like_an_invoice(): void
    {
        $this->client()->update(['phone' => '0750 123 4567']);
        $this->invoice('1300');
        $this->pays('1000');
        $chat = e('https://wa.me/9647501234567?text='.rawurlencode("Hello,\nStatement\nLeft to pay: $300.00"));

        $this->page()->assertSeeInOrder(['Client A', 'Statement', 'Send PDF', 'Send picture', 'Print', 'Save the PDF', 'Save the picture', 'Client A owes you $300'])
            ->assertSee($chat, false)->assertSee(route('filament.new.statement', [$this->client(), 'l' => 'en'], false), false)
            ->assertDontSee('With photos')->assertDontSee('Withdraw')->assertDontSee('Copy the link')->call('sent')->assertOk();

        ClientDoor::open($this->client());
        $this->page()->assertSee('Copy the link to their page');
    }

    #[Test]
    public function its_language_starts_as_the_clients_and_is_changed_only_here(): void
    {
        $this->client()->update(['document_language' => 'ckb']);

        $this->page()->assertSee('?l=ckb', false)->assertSee(rawurlencode('کەشف حساب'), false)
            ->call('language', 'en')->assertSee('?l=en', false)->call('language', 'xx')->assertStatus(404);
        $this->assertSame('ckb', $this->client()->fresh()->document_language);
    }

    #[Test]
    public function the_page_of_the_client_leads_to_it(): void
    {
        $this->get(StatementPage::getUrl(['customer' => $this->client()->id], panel: 'new'))->assertOk()->assertSee(Client::getUrl(['customer' => $this->client()->id], panel: 'new'));
        Filament::setCurrentPanel('new');
        Livewire::test(Client::class, ['customer' => $this->client()])->assertSee(StatementPage::getUrl(['customer' => $this->client()->id], panel: 'new'));
        $this->get('/erp/new/clients/999/statement')->assertNotFound();
    }
}
