<?php

namespace Tests\Feature\NewErp;

use App\Erp\OrderSheet;
use App\Erp\Pages\Paper;
use App\Models\Company;
use App\Models\Consignment;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaymentWriter;
use App\Services\Deals\QuotationWriter;
use App\Support\Kurdistan;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** What a client gets: the invoice and the price offer. (How it is cut into pages and made a file: tests/js/paper.test.mjs.) */
class PaperTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 09:00');
        $this->signIn();
    }

    private function writer(): InvoiceWriter
    {
        return app(InvoiceWriter::class);
    }

    private function paper(CustomerInvoice|Quotation $paper, array $more = []): TestResponse
    {
        Livewire::flushState();   // else a page of an earlier test makes Livewire put its script, with a random code, into this one

        return $this->get(route('filament.new.paper', [$paper instanceof Quotation ? 'offer' : 'invoice', $paper->id] + $more))->assertOk();
    }

    private function page(CustomerInvoice|Quotation $paper, array $more = []): Testable
    {
        Filament::setCurrentPanel('new');
        Filament::bootCurrentPanel();

        return Livewire::withQueryParams($more)->test(Paper::class, ['deal' => $paper->deal_id, 'kind' => $paper instanceof Quotation ? 'offer' : 'invoice', 'paper' => $paper->id]);
    }

    private function pays(Deal $deal, float $amount): void
    {
        app(PaymentWriter::class)->receive($deal->customer, $amount, 'USD', paidAt: Kurdistan::today()->toDateString(), dealId: $deal->id, settle: true);
    }

    #[Test]
    public function an_invoice_in_english(): void
    {
        Company::current()->update(['address' => 'Gulan Street, Erbil', 'phone' => '0750 000 1111']);
        $client = $this->client('Client A', ['phone' => '0750 123 4567', 'billing_address' => 'Bakhtiari 12']);
        $deal = $this->exampleOrder(['customer_id' => $client->id, 'customer_notes' => 'Thank you for your order.']);
        $deal->lines()->first()->update(['specification' => '3 cm, clear']);

        $this->paper($invoice = $this->writer()->make($deal))
            ->assertSee('<html lang="en" dir="ltr"', false)
            ->assertSee("<title>Invoice {$invoice->number}</title>", false)
            ->assertSeeTextInOrder(['Aram Mizuri Sourcing', 'Gulan Street, Erbil', '0750 000 1111', 'Invoice', $invoice->number, '26 Dec 2026',
                'For', 'Client A', '0750 123 4567', 'Bakhtiari 12', 'Order', $deal->number,
                'Crystals', '3 cm, clear', '100 pcs', '$8.00', '$800.00', 'Fabric', '100 m', '$5.00', '$500.00',
                'Total', '$1,300.00', 'Thank you for your order.'])
            ->assertDontSeeText('Subtotal')->assertDontSeeText('Discount')->assertDontSeeText('Paid')->assertDontSeeText('Left to pay')->assertDontSeeText('Updated');
    }

    #[Test]
    public function an_invoice_in_kurdish(): void
    {
        $client = $this->client('Client A', ['name_ku' => 'کڕیاری یەکەم', 'phone' => '0750 123 4567', 'document_language' => 'ckb']);
        $deal = $this->exampleOrder(['customer_id' => $client->id, 'commission_percent' => 10]);
        $deal->lines()->first()->update(['description_ku' => 'کریستاڵ']);

        // what has no Kurdish name keeps the one it has
        $this->paper($this->writer()->make($deal))
            ->assertSee('<html lang="ckb" dir="rtl"', false)
            ->assertSeeTextInOrder(['پسوڵە', '26/12/2026', 'بۆ', 'کڕیاری یەکەم', '0750 123 4567', 'داواکاری', 'کاڵا', 'کریستاڵ', '100 دانە', '$8.00', 'Fabric', '100 مەتر', 'کرێی خزمەتگوزاری', '$130.00', 'کۆی کۆتایی', '$1,430.00'])
            ->assertDontSeeText('Client A')->assertDontSeeText('Crystals')->assertDontSeeText('Total');
    }

    #[Test]
    public function an_invoice_in_dinars(): void
    {
        $deal = $this->order(['sell_currency' => 'IQD']);
        $this->item($deal, ['description' => 'Lamp', 'quantity' => 3, 'unit_price' => 12500]);
        $invoice = $this->writer()->make($deal);

        $this->paper($invoice)->assertSeeTextInOrder(['Lamp', '12,500 IQD', '37,500 IQD', 'Total', '37,500 IQD']);
        $invoice->update(['language' => 'ckb']);
        // the number stays together and in its order when the line runs from right to left
        $this->paper($invoice)->assertSee("\u{2066}37,500\u{2069} دینار", false)->assertDontSee('IQD');
    }

    #[Test]
    public function a_small_price_keeps_its_decimals(): void
    {
        $deal = $this->order();
        $this->item($deal, ['description' => 'Screws', 'quantity' => 5000, 'unit_price' => 0.0525]);
        $this->item($deal, ['description' => 'Rope', 'quantity' => 2.5, 'unit' => 'm2', 'unit_price' => 1.5]);

        $this->paper($this->writer()->make($deal))->assertSeeTextInOrder(['5,000 pcs', '$0.0525', '$262.50', '2.5 m²', '$1.50', '$3.75', '$266.25']);
    }

    #[Test]
    public function what_is_paid_and_what_is_left(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);

        $this->pays($deal, 1000);
        $this->paper($invoice)->assertSeeTextInOrder(['Total', '$1,300.00', 'Paid', '$1,000.00', 'Left to pay', '$300.00']);

        $this->pays($deal, 300);
        $this->paper($invoice)->assertSeeTextInOrder(['Total', '$1,300.00', 'Paid', '$1,300.00'])->assertDontSeeText('Left to pay');
    }

    #[Test]
    public function a_discount_and_what_has_no_quantity(): void
    {
        $deal = $this->exampleOrder(['commission_percent' => 10, 'client_discount_percent' => 5]);
        $goods = $this->writer()->make($deal);

        $this->paper($goods)->assertSeeTextInOrder(['Service & handling', '$130.00', 'Subtotal', '$1,430.00', 'Discount', "\u{2212}$", 'Total'])
            ->assertDontSeeText('1 item');

        $this->paper($this->writer()->makeForCharges($deal->fresh(), $deal->charges()->pluck('id')->all()))
            ->assertSeeTextInOrder(['Delivery invoice', 'Delivery: Crystals', '$80.00', 'Delivery: Fabric', '$120.00', 'Total', '$200.00'])
            ->assertDontSeeText('1 item')->assertDontSeeText('Quantity');
    }

    #[Test]
    public function an_updated_invoice_and_the_one_before(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'quantity' => 2, 'unit_price' => 100]);
        $invoice = $this->writer()->sent($this->writer()->make($deal));

        Carbon::setTestNow('2027-01-03 09:00');
        app(OrderWriter::class)->saveItem($lamp, ['unit_price' => '130']);
        $this->writer()->update($invoice);

        $this->paper($invoice)->assertSeeTextInOrder([$invoice->number, '26 Dec 2026', 'Updated 3 Jan 2027', '$130.00', '$260.00'])->assertDontSeeText('Old version');
        $this->paper($invoice, ['version' => 1])->assertSeeTextInOrder([$invoice->number, 'Old version', '$100.00', '$200.00'])
            ->assertDontSeeText('Updated')->assertDontSeeText('$260.00');
        $this->get(route('filament.new.paper', ['invoice', $invoice->id, 'version' => 7]))->assertNotFound();
    }

    #[Test]
    public function what_an_old_one_had_paid_is_not_known(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);
        $invoice = $this->writer()->sent($this->writer()->make($deal));
        app(OrderWriter::class)->saveItem($lamp, ['unit_price' => '130']);
        $this->writer()->update($invoice);
        $this->pays($deal, 50);

        $this->paper($invoice)->assertSeeText('Left to pay');
        $this->paper($invoice, ['version' => 1])->assertDontSeeText('Paid')->assertDontSeeText('Left to pay');
    }

    #[Test]
    public function a_withdrawn_invoice_says_so(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);
        $this->paper($invoice)->assertDontSeeText('Cancelled');

        $this->writer()->withdraw($invoice);
        $this->paper($invoice)->assertSeeTextInOrder([$invoice->number, 'Cancelled', '$1,300.00']);
    }

    #[Test]
    public function a_price_offer(): void
    {
        $deal = $this->exampleOrder(['customer_id' => $this->client('Client A', ['phone' => '0750 123 4567'])->id]);
        $offer = app(QuotationWriter::class)->build($deal, $deal->charges()->pluck('id')->all());

        $this->paper($offer)->assertSee("<title>Price offer {$offer->number}</title>", false)
            ->assertSeeTextInOrder(['Price offer', $offer->number, 'Client A', '0750 123 4567', 'Crystals', '$800.00', 'Delivery: Fabric', '$120.00', 'Total', '$1,500.00'])
            ->assertDontSeeText('Paid');

        // a newer one took its place
        app(QuotationWriter::class)->build($deal->fresh());
        $this->paper($offer)->assertSeeText('Old version');
        $offer->update(['language' => 'ckb']);
        $this->paper($offer)->assertSee('dir="rtl"', false)->assertSeeText('پێشنیاری نرخ');
    }

    #[Test]
    public function photos_are_on_it_until_they_are_switched_off(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100, 'photo_path' => 'deal-photos/lamp.jpg']);
        $chair = $this->item($deal, ['description' => 'Chair', 'unit_price' => 50]);
        $invoice = $this->writer()->make($deal);
        $this->paper($invoice)->assertSee('photos/small/lamp.jpg');

        // a photo and a Kurdish name that came later are added, what it says stays
        $lamp->update(['photo_path' => 'deal-photos/other.jpg']);
        $chair->update(['photo_path' => 'deal-photos/chair.jpg', 'description_ku' => 'کورسی', 'description' => 'Stool']);
        $invoice->update(['language' => 'ckb']);
        $this->paper($invoice)->assertSee('photos/small/lamp.jpg')->assertSee('photos/small/chair.jpg')->assertDontSee('other.jpg')->assertSee('کورسی')->assertDontSee('Stool');

        $invoice->update(['show_photos' => false]);
        $this->paper($invoice)->assertDontSee('lamp.jpg');
    }

    #[Test]
    public function nothing_on_it_is_only_for_me(): void
    {
        $deal = $this->exampleOrder(['internal_notes' => 'SECRET-NOTE', 'commission_percent' => 10, 'commission_hidden' => true]);
        $deal->lines()->update(['source_url' => 'https://detail.1688.com/secret', 'ready_days' => 77, 'description_zh' => '水晶', 'markup_percent' => 61]);
        Consignment::query()->update(['notes' => 'SECRET-CARGO', 'expected_days' => 73]);
        $invoice = $this->writer()->sent($this->writer()->make($deal, $deal->charges()->pluck('id')->all()));
        $offer = app(QuotationWriter::class)->build($deal->fresh(), $deal->charges()->pluck('id')->all());
        app(OrderWriter::class)->saveItem($deal->lines()->first(), ['unit_price' => '9']);
        $this->writer()->update($invoice);

        foreach ([$this->paper($invoice), $this->paper($invoice, ['version' => 1]), $this->paper($offer)] as $paper) {
            $html = preg_replace('/\?v=\d+/', '', $paper->getContent());
            foreach (['SECRET', '1688', 'Supplier A', 'Supplier B', '35.25', '21.15', '水晶', 'Air-2026-0012', 'Sea-2026-0007', '77', '73', '61', '510', '306', '966', 'ommission', 'rofit', 'markup', 'cost'] as $secret) {
                $this->assertStringNotContainsString($secret, $html, "It shows {$secret}: ".Str::excerpt($html, $secret, ['radius' => 80]));
            }
        }
    }

    #[Test]
    public function only_i_can_open_it(): void
    {
        $invoice = $this->writer()->make($this->exampleOrder());
        auth()->forgetUser();

        $this->get(route('filament.new.paper', ['invoice', $invoice->id]))->assertRedirect();
        $this->get(route('filament.new.paper', ['offer', 99]))->assertRedirect();
    }

    // ------------------------------------------------- the page around it

    #[Test]
    public function the_page_shows_it_and_leads_back_to_the_order(): void
    {
        $invoice = $this->writer()->make($this->exampleOrder());

        $this->get(Paper::at($invoice))->assertOk()->assertSeeTextInOrder(['Client A', $invoice->number, '$1,300', 'not sent yet'])
            ->assertSee(route('filament.new.paper', ['invoice', $invoice->id], false))
            ->assertSee("/orders/{$invoice->deal_id}\"", false);
        $this->get(str_replace("orders/{$invoice->deal_id}", 'orders/99', Paper::at($invoice)))->assertNotFound();
        $this->get(str_replace('/invoice/', '/statement/', Paper::at($invoice)))->assertNotFound();
    }

    #[Test]
    public function its_language_and_its_photos_are_changed_there(): void
    {
        $deal = $this->exampleOrder();
        $deal->lines()->first()->update(['photo_path' => 'deal-photos/crystals.jpg']);

        foreach ([$this->writer()->make($deal->fresh()), app(QuotationWriter::class)->build($deal->fresh())] as $paper) {
            $this->page($paper)->assertSee('With photos')->call('language', 'ckb')->call('photos', false);
            $this->assertSame(['ckb', false], [$paper->fresh()->language, $paper->fresh()->show_photos]);
            $this->page($paper)->call('language', 'xx')->assertStatus(404);
        }
        $this->page($this->writer()->makeForCharges($deal->fresh(), $deal->charges()->pluck('id')->all()))->assertDontSee('With photos');
    }

    #[Test]
    public function it_says_when_the_order_changed_after_it(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);
        $invoice = $this->writer()->sent($this->writer()->make($deal));
        $this->page($invoice)->assertDontSee('The order changed');

        app(OrderWriter::class)->saveItem($lamp, ['unit_price' => '130']);
        $this->page($invoice)->assertSeeInOrder(['The order changed', '$100', '$130', 'Update the invoice']);
        app(OrderWriter::class)->saveItem($lamp, ['unit_price' => '100', 'description' => 'Another lamp']);
        $this->page($invoice)->assertSeeInOrder(['The order changed', 'The amount is the same', 'Update the invoice'])->assertDontSee('it would say');

        $this->writer()->update($invoice);
        $this->page($invoice)->assertDontSee('The order changed');
        $this->page($invoice, ['version' => 1])->assertDontSee('The order changed');
    }

    #[Test]
    public function the_first_time_it_goes_out_it_is_sent(): void
    {
        $invoice = $this->writer()->make($this->exampleOrder());
        $page = $this->page($invoice)->call('sent')->assertSee('sent today');
        $this->assertSame('2026-12-26 09:00:00', $invoice->fresh()->sent_at->toDateTimeString());

        Carbon::setTestNow('2026-12-28 09:00');
        $page->call('sent')->assertSee('sent 26 Dec 2026');
        $this->assertSame('2026-12-26 09:00:00', $invoice->fresh()->sent_at->toDateTimeString());
    }

    #[Test]
    public function looking_at_an_old_one_sends_nothing(): void
    {
        $deal = $this->order();
        $lamp = $this->item($deal, ['description' => 'Lamp', 'unit_price' => 100]);
        $invoice = $this->writer()->sent($this->writer()->make($deal));
        app(OrderWriter::class)->saveItem($lamp, ['unit_price' => '130']);
        $this->writer()->update($invoice);

        $this->page($invoice)->assertSeeInOrder(['Older', '26 Dec 2026', '$100'])->assertSee(Paper::at($invoice, 1));
        $this->page($invoice, ['version' => 1])->assertSee('replaced')->assertSee(Paper::at($invoice))->assertDontSee('With photos')
            ->call('sent')->call('language', 'ckb')->assertStatus(404);
        $this->assertSame([null, 'en'], [$invoice->fresh()->sent_at, $invoice->fresh()->language]);
    }

    #[Test]
    public function an_offer_that_goes_out_never_moves_the_order_back(): void
    {
        $deal = $this->exampleOrder();
        $deal->update(['status' => 'purchasing']);
        $offer = app(QuotationWriter::class)->build($deal);

        $this->page($offer)->assertSee('not sent yet')->call('sent')->assertSee('sent today');
        $this->assertSame(['sent', 'purchasing'], [$offer->fresh()->status, $deal->fresh()->status]);

        // the client said yes before it was ever pressed here
        $second = app(QuotationWriter::class)->approve(app(QuotationWriter::class)->build($deal->fresh()), 'Client A');
        $this->page($second)->call('sent')->assertSee('accepted');
        $this->assertSame('approved', $second->fresh()->status);
        $this->assertNotNull($second->fresh()->sent_at);
    }

    #[Test]
    public function whatsapp_opens_with_the_client_and_the_words(): void
    {
        $deal = $this->exampleOrder(['customer_id' => $this->client('Client A', ['phone' => '0750 123 4567'])->id]);
        $invoice = $this->writer()->make($deal);
        $chat = fn (string $text, string $number = '9647501234567') => e("https://wa.me/{$number}?text=".rawurlencode($text));

        $this->page($invoice)->assertSee($chat("Hello,\nInvoice {$invoice->number}\nTotal: $1,300.00"), false);
        $this->pays($deal, 1000);
        $this->page($invoice)->call('language', 'ckb')->assertSee($chat("سڵاو،\nپسوڵە {$invoice->number}\nماوە: $300.00"), false);

        // with no number WhatsApp asks who it is for
        $deal->customer->update(['phone' => null]);
        $this->page($invoice->fresh())->assertSee('https://wa.me/?text=', false);
        $deal->customer->update(['phone' => '0770 000 0000', 'whatsapp' => '+964 (0) 750 999 8877 / 0751 111 2222']);
        $this->page($invoice->fresh())->assertSee('https://wa.me/9647509998877?text=', false);
    }

    #[Test]
    public function the_order_and_the_client_lead_to_it(): void
    {
        $deal = $this->exampleOrder();
        $invoice = $this->writer()->make($deal);
        $offer = app(QuotationWriter::class)->build($deal->fresh());

        $this->assertSame([Paper::at($offer), Paper::at($invoice)], array_column(OrderSheet::of($deal->fresh())['papers'], 'url'));
        $this->get("/erp/new/clients/{$deal->customer_id}")->assertSee(Paper::at($invoice));
    }
}
