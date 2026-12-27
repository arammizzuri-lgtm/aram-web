<?php

namespace Tests\Feature\NewErp;

use App\Erp\Pages\Client;
use App\Erp\Pages\Paper;
use App\Models\CustomerInvoice;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\Customers\ClientDoor;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaperSheet;
use App\Services\Deals\QuotationWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** "Their page" on the page of a client: the owner switches it on and gives the link and the PIN. */
class ClientCardTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    private function card(): Testable
    {
        Filament::setCurrentPanel('new');

        return Livewire::test(Client::class, ['customer' => $this->client()->fresh()]);
    }

    /** Presses a button of the card. */
    private function does(string $what): Testable
    {
        return $this->press('clientPage', ['client' => $this->client()->id, 'do' => $what]);
    }

    /** What stands ready in WhatsApp behind a button: the number and the words. */
    private function message(string $button): array
    {
        preg_match('~href="https://wa\.me/(\d*)\?text=([^"]*)"[^>]*>\s*'.preg_quote($button, '~').'~', $this->card()->html(), $found);
        $this->assertNotSame([], $found, "There is no {$button}");

        return [$found[1], rawurldecode(html_entity_decode($found[2]))];
    }

    private function lampFor(string $client = 'Client A'): Deal
    {
        $deal = $this->order(['customer_id' => $this->client($client)->id]);
        $this->item($deal, ['unit_price' => 10]);

        return $this->sync($deal);
    }

    private function bill(string $client = 'Client A'): CustomerInvoice
    {
        return app(InvoiceWriter::class)->make($this->lampFor($client));
    }

    private function offer(): Quotation
    {
        return app(QuotationWriter::class)->build($this->lampFor());
    }

    #[Test]
    public function switched_off_there_is_one_button(): void
    {
        $this->card()->assertSeeInOrder(['Their page', 'Switch it on'])->assertDontSee(['Send the link', 'Send the PIN', 'Switch it off', 'New PIN', 'See it as they do']);
        $this->assertNull($this->client()->fresh()->page_token);
    }

    #[Test]
    public function switched_on_it_has_the_link_and_the_pin(): void
    {
        $this->assertAsksNothing($this->does('on')->assertNotified('Their page is on'));

        $client = $this->client()->fresh();
        $this->assertTrue(ClientDoor::isOpen($client));
        $this->card()->assertSee(['See it as they do', $client->page_pin, 'They have not opened it yet', 'Send the link', 'Send the PIN', 'Copy the link', 'New PIN', 'Switch it off'])
            ->assertSee('href="'.ClientDoor::address($client).'"', false)->assertDontSee('Switch it on');

        // pressed twice nothing changes
        $this->does('on');
        $this->assertSame([$client->page_token, $client->page_pin], array_values($this->client()->fresh()->only(['page_token', 'page_pin'])));
    }

    /** The link in one message, the PIN in another: a link that is sent on shows nothing. */
    #[Test]
    public function whatsapp_gets_the_link_and_the_pin_in_two_messages(): void
    {
        $this->client('Client A', ['phone' => '0750 123 4567']);
        $client = ClientDoor::open($this->client());

        $this->assertSame(['9647501234567', "Hello,\nThis is your private page for your orders, invoices and payments:\n".ClientDoor::address($client)], $this->message('Send the link'));
        $this->assertSame(['9647501234567', "The PIN of your page: {$client->page_pin}"], $this->message('Send the PIN'));

        // in their language, and without a number WhatsApp asks who it is for
        $client->update(['document_language' => 'ckb', 'phone' => null]);
        [$number, $words] = $this->message('Send the link');
        $this->assertSame('', $number);
        $this->assertStringStartsWith("سڵاو،\n", $words);
        $this->assertStringEndsWith(':'."\n".ClientDoor::address($client), $words);
        $this->assertStringNotContainsString($client->page_pin, str_replace($client->page_token, '', $words));
        $this->assertSame("ژمارە نهێنیی پەڕەکەت: {$client->page_pin}", $this->message('Send the PIN')[1]);
    }

    #[Test]
    public function switched_off_by_mistake_it_comes_back_as_it_was(): void
    {
        $before = ClientDoor::open($this->client());

        $this->assertAsksNothing($this->does('off'));
        $this->assertFalse(ClientDoor::isOpen($this->client()->fresh()));

        $this->pressUndo()->assertNotified('Their page is on');
        $now = $this->client()->fresh();
        $this->assertSame([true, $before->page_token, $before->page_pin], [ClientDoor::isOpen($now), $now->page_token, $now->page_pin]);

        $this->does('off')->assertNotified('Their page is off');
        $this->card()->assertSee('Switch it on');
    }

    #[Test]
    public function a_new_pin_asks_first(): void
    {
        $client = ClientDoor::open($this->client());
        $asks = $this->open('clientPage', ['client' => $client->id, 'do' => 'pin'])->assertMountedActionModalSee('The old PIN stops working');
        $this->assertSame($client->page_pin, $this->client()->fresh()->page_pin);

        $asks->callMountedAction()->assertNotified('New PIN made. Now send it to them');
        $this->assertNotSame($client->page_pin, $this->client()->fresh()->page_pin);
        $this->assertSame($client->page_token, $this->client()->fresh()->page_token);
    }

    #[Test]
    public function it_says_when_they_opened_it(): void
    {
        $this->travelTo('2026-12-28 22:30:00');   // the 29th on the owner's wall
        $client = ClientDoor::open($this->client());
        foreach (['2026-12-28 21:10:00' => 'They opened it today', '2026-12-20 08:00:00' => 'They opened it on 20 Dec 2026'] as $time => $says) {
            $client->forceFill(['page_seen_at' => $time])->save();
            $this->card()->assertSee($says)->assertDontSee('not opened');
        }
    }

    #[Test]
    public function it_names_what_is_not_on_it_because_it_was_not_sent(): void
    {
        $sent = app(InvoiceWriter::class)->sent($this->bill());
        ClientDoor::open($this->client());
        $this->card()->assertDontSee('Not on it');

        [$invoice, $offer] = [$this->bill(), $this->offer()];
        app(InvoiceWriter::class)->withdraw($withdrawn = $this->bill());
        app(OrderWriter::class)->cancel(($cancelled = $this->offer())->deal);
        $billed = $this->offer();
        app(InvoiceWriter::class)->sent(app(InvoiceWriter::class)->make($billed->deal->fresh()));
        $this->bill('Client B');

        $page = $this->card()->assertSeeInOrder(['Not on it until you send', "Invoice {$invoice->number}", "Price offer {$offer->number}"]);
        $this->assertSame([Paper::at($invoice), Paper::at($offer)], array_column($page->viewData('page')['unsent'], 'url'));
    }

    // ------------------------------------------------- beside a paper

    #[Test]
    public function the_link_is_copied_beside_a_paper_too_and_that_counts_as_sent(): void
    {
        $invoice = $this->bill();
        $paper = fn (?int $version = null) => Livewire::withQueryParams(array_filter(['version' => $version]))
            ->test(Paper::class, ['deal' => $invoice->deal, 'kind' => 'invoice', 'paper' => (string) $invoice->id]);

        $paper()->assertDontSee('Copy the link to their page');
        $client = ClientDoor::open($this->client());

        $paper()->assertSee('Copy the link to their page')->assertSee('data-link="'.ClientDoor::address($client).'"', false)->call('sent');
        $this->assertSame('sent', PaperSheet::state($invoice->fresh()));
        $this->card()->assertDontSee('Not on it');

        // an old version is only looked at
        $invoice->deal->lines()->first()->update(['unit_price' => 11]);
        app(InvoiceWriter::class)->update($invoice->fresh());
        $paper(1)->assertDontSee('Copy the link to their page');
    }
}
