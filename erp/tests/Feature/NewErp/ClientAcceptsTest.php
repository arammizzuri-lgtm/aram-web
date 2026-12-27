<?php

namespace Tests\Feature\NewErp;

use App\Erp\Reminders;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Customers\ClientDoor;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use App\Services\Deals\PaperSheet;
use App\Services\Deals\QuotationWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** "I accept" on the client's private page. */
class ClientAcceptsTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
        auth()->forgetUser();
    }

    private function offer(array $order = [], bool $sent = true): Quotation
    {
        $deal = $this->order($order);
        $this->item($deal, ['unit_price' => 640]);
        $offer = app(QuotationWriter::class)->build($this->sync($deal));

        return $sent ? app(QuotationWriter::class)->sent($offer)->fresh() : $offer;
    }

    /** On a phone that typed the PIN. */
    private function accepts(int $offer, ?Customer $client = null): TestResponse
    {
        $client = ClientDoor::open(($client ?? $this->client())->fresh());

        return $this->withCookie(ClientDoor::cookie($client), ClientDoor::key($client))->post(ClientDoor::address($client)."/accept/{$offer}");
    }

    private function page(): TestResponse
    {
        $client = $this->client()->fresh();

        return $this->withCookie(ClientDoor::cookie($client), ClientDoor::key($client))->get(ClientDoor::address($client));
    }

    #[Test]
    public function they_accept_the_offer_they_see(): void
    {
        $this->travelTo('2026-12-28 10:15:00');
        $offer = $this->offer();
        ClientDoor::open($this->client());
        $this->page()->assertSeeTextInOrder(['Waiting for you', "Price offer {$offer->number}", '$640', 'I accept', 'Do you accept this offer for $640?', 'Yes, I accept']);

        $this->accepts($offer->id)->assertRedirect(ClientDoor::address($this->client()));

        $offer->refresh();
        $this->assertSame(['approved', 'Client A', 'page', null, '2026-12-28 10:15'],
            [$offer->status, $offer->approved_by_name, $offer->approval_channel, $offer->recorded_by, $offer->approved_at->format('Y-m-d H:i')]);
        $this->assertNotNull($offer->deal->approved_at);
        $this->page()->assertSeeText('Thank you. You accepted the offer.')->assertDontSeeText('Waiting for you')->assertSeeTextInOrder(['Lamp', 'Will be ordered', 'Accepted']);
        $this->page()->assertDontSeeText('Thank you');

        // and the owner is told, on Home and on the paper
        Filament::setCurrentPanel('new');
        $this->assertSame(['accepted the offer'], Reminders::all()->where('kind', 'accepted')->pluck('says')->all());
        $this->assertSame('accepted on their page', PaperSheet::state($offer));
    }

    #[Test]
    public function pressed_twice_there_is_one_answer(): void
    {
        $offer = $this->offer();
        $this->travelTo('2026-12-28 10:15:00');
        $this->accepts($offer->id);
        $this->travelTo('2026-12-28 10:20:00');

        // not "no longer valid": it is what they wanted
        $this->accepts($offer->id)->assertRedirect();
        $this->page()->assertSeeText('Thank you. You accepted the offer.');
        $this->assertSame('10:15', $offer->fresh()->approved_at->format('H:i'));
    }

    #[Test]
    public function a_yes_the_owner_wrote_down_before_stays_as_it_is(): void
    {
        $offer = $this->offer();
        app(QuotationWriter::class)->approve($offer, 'Karwan', 'phone');

        $this->accepts($offer->id);
        $this->assertSame(['Karwan', 'phone'], [$offer->fresh()->approved_by_name, $offer->fresh()->approval_channel]);
    }

    #[Test]
    public function an_offer_that_was_replaced_is_refused_in_plain_words(): void
    {
        $old = $this->offer();
        $new = app(QuotationWriter::class)->sent(app(QuotationWriter::class)->build($old->deal->fresh()));

        $this->accepts($old->id)->assertRedirect();
        $this->page()->assertSeeText('That is not valid any more')->assertSeeText("Price offer {$new->number}");
        $this->assertSame(['superseded', 'sent', null], [$old->fresh()->status, $new->fresh()->status, $old->deal->fresh()->approved_at]);
    }

    #[Test]
    public function nothing_but_an_open_offer_of_their_own_can_be_accepted(): void
    {
        $draft = $this->offer(sent: false);
        $refused = app(QuotationWriter::class)->reject($this->offer());
        $cancelled = $this->offer();
        app(OrderWriter::class)->cancel($cancelled->deal);
        $billed = $this->offer();
        app(InvoiceWriter::class)->sent(app(InvoiceWriter::class)->make($billed->deal->fresh()));
        $theirs = $this->offer(['customer_id' => $this->client('Client B')->id]);

        foreach (['a draft' => $draft, 'refused' => $refused, 'cancelled' => $cancelled, 'billed' => $billed, 'of somebody else' => $theirs] as $what => $offer) {
            $before = $offer->fresh()->getAttributes();
            $this->accepts($offer->id)->assertRedirect();
            $this->page()->assertSeeText('That is not valid any more');
            $this->assertSame($before, $offer->fresh()->getAttributes(), $what);
        }
        $this->accepts(999)->assertRedirect();
    }

    #[Test]
    public function without_the_pin_nothing_happens(): void
    {
        $offer = $this->offer();
        $client = ClientDoor::open($this->client());

        $this->post(ClientDoor::address($client)."/accept/{$offer->id}")->assertRedirect(ClientDoor::address($client));
        $this->assertSame('sent', $offer->fresh()->status);

        $phone = $this->withCookie(ClientDoor::cookie($client), ClientDoor::key($client));
        ClientDoor::close($client);
        $phone->post(ClientDoor::address($client)."/accept/{$offer->id}");
        $this->assertSame('sent', $offer->fresh()->status);
    }

    #[Test]
    public function the_owner_looking_at_it_can_not_accept(): void
    {
        $offer = $this->offer();
        $client = ClientDoor::open($this->client());
        $this->actingAs(User::first());

        $this->get(ClientDoor::address($client))->assertSeeText('Only your client can press this.')->assertDontSeeText('Yes, I accept');
        // even in a browser that knows the PIN
        $this->accepts($offer->id)->assertRedirect();
        $this->assertSame('sent', $offer->fresh()->status);
    }

    #[Test]
    public function the_button_beside_the_paper_leads_to_the_question(): void
    {
        $offer = $this->offer();
        $client = ClientDoor::open($this->client());
        $phone = $this->withCookie(ClientDoor::cookie($client), ClientDoor::key($client));

        $this->assertStringNotContainsString('<details open>', $phone->get(ClientDoor::address($client))->getContent());
        $phone->get(ClientDoor::address($client)."?yes={$offer->id}")->assertSee('<details open>', false);
    }
}
