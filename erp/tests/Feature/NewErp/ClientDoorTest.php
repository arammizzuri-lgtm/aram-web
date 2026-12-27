<?php

namespace Tests\Feature\NewErp;

use App\Models\Customer;
use App\Models\User;
use App\Services\Customers\ClientDoor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

/** The client's private page: its link, its PIN, and who gets in. */
class ClientDoorTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    // ------------------------------------------------- link and PIN

    #[Test]
    public function it_is_switched_on_with_a_link_and_a_pin(): void
    {
        $client = $this->client();
        $this->assertFalse(ClientDoor::isOpen($client));

        ClientDoor::open($client);

        $client = $client->fresh();
        $this->assertTrue(ClientDoor::isOpen($client));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $client->page_token);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $client->page_pin);
    }

    #[Test]
    public function switched_off_and_on_again_it_is_the_same_link_and_pin(): void
    {
        $client = ClientDoor::open($this->client());
        [$link, $pin, $key] = [$client->page_token, $client->page_pin, ClientDoor::key($client)];

        $this->assertFalse(ClientDoor::isOpen(ClientDoor::close($client)->fresh()));

        $again = ClientDoor::open($client->fresh())->fresh();
        $this->assertTrue(ClientDoor::isOpen($again));
        $this->assertSame([$link, $pin, $key], [$again->page_token, $again->page_pin, ClientDoor::key($again)]);
    }

    #[Test]
    public function a_new_pin_is_another_one_and_changes_the_key(): void
    {
        $client = ClientDoor::open($this->client());

        // one of ten thousand would be the same by chance: it never is
        for ($i = 0; $i < 40; $i++) {
            [$pin, $key, $link] = [$client->page_pin, ClientDoor::key($client), $client->page_token];
            $client = ClientDoor::newPin($client)->fresh();
            $this->assertNotSame($pin, $client->page_pin);
            $this->assertNotSame($key, ClientDoor::key($client));
            $this->assertSame($link, $client->page_token);
        }
    }

    #[Test]
    public function no_two_clients_share_a_key(): void
    {
        [$a, $b] = [ClientDoor::open($this->client('Client A')), ClientDoor::open($this->client('Client B'))];
        $b->forceFill(['page_pin' => $a->page_pin])->save();

        $this->assertNotSame(ClientDoor::key($a), ClientDoor::key($b));
        $this->assertNotSame(ClientDoor::cookie($a), ClientDoor::cookie($b));
    }

    #[Test]
    public function the_pin_can_not_be_read_in_the_database_and_neither_travels_with_the_client(): void
    {
        $client = ClientDoor::open($this->client());
        $saved = DB::table('customers')->where('id', $client->id)->value('page_pin');

        $this->assertNotEmpty($saved);
        $this->assertStringNotContainsString($client->page_pin, $saved);
        $this->assertSame([], array_intersect(['page_pin', 'page_token'], array_keys($client->fresh()->toArray())));
    }

    #[Test]
    #[DataProvider('typedPins')]
    public function it_opens_however_the_pin_is_typed(?string $typed, bool $opens): void
    {
        $client = ClientDoor::open($this->client());
        $client->forceFill(['page_pin' => '4821'])->save();

        $this->assertSame($opens, ClientDoor::opensWith($client, $typed));
    }

    public static function typedPins(): array
    {
        return [
            ['4821', true], ['٤٨٢١', true], ['۴۸۲۱', true], [' 48 21 ', true], ["\u{200F}٤٨٢١", true],
            ['4822', false], ['482', false], ['48210', false], ['', false], [null, false], ['0', false],
        ];
    }

    #[Test]
    public function without_a_pin_of_its_own_nothing_opens_it(): void
    {
        $this->assertFalse(ClientDoor::opensWith($this->client(), ''));
        $this->assertFalse(ClientDoor::opensWith($this->client(), null));
        $this->assertFalse(ClientDoor::opensWith(new Customer, '0000'));
    }

    #[Test]
    public function the_fields_can_be_added_twice(): void
    {
        $client = ClientDoor::open($this->client());

        (require database_path('migrations/2026_12_28_100000_client_pages.php'))->up();

        $this->assertSame($client->page_token, $client->fresh()->page_token);
    }

    // ------------------------------------------------- the door

    private function openFor(string $name = 'Client A', array $more = []): Customer
    {
        $client = ClientDoor::open($this->client($name, $more));
        $client->forceFill(['page_pin' => '4821'])->save();

        return $client;
    }

    private function types(Customer $client, string $pin): TestResponse
    {
        return $this->post("/erp/c/{$client->page_token}/pin", ['pin' => $pin]);
    }

    /** A phone that typed the PIN. */
    private function phoneOf(Customer $client): static
    {
        return $this->withCookie(ClientDoor::cookie($client), ClientDoor::key($client));
    }

    private const DOOR = 'Enter your PIN';

    #[Test]
    public function a_wrong_link_leads_nowhere(): void
    {
        $client = $this->openFor();

        $this->get('/erp/c/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/erp/c/')->assertNotFound();
        $this->get('/erp/c/'.substr($client->page_token, 0, 39))->assertNotFound();
        $this->get('/erp/c/'.strtolower($client->page_token))->assertNotFound();
        $this->post('/erp/c/'.str_repeat('a', 40).'/pin', ['pin' => '4821'])->assertNotFound();

        $client->delete();
        $this->get(ClientDoor::address($client))->assertNotFound();
    }

    #[Test]
    public function the_door_says_nothing_about_the_client(): void
    {
        $client = $this->openFor('Karwan Rashid', ['name_ku' => 'کاروان', 'phone' => '0750 123 4567', 'notes' => 'PRIVATE']);

        $door = $this->get(ClientDoor::address($client))->assertOk()->assertSee(self::DOOR);
        foreach (['Karwan', 'کاروان', '0750', '4567', 'PRIVATE', '4821'] as $secret) {
            $door->assertDontSee($secret);
        }
        $this->assertNull($client->fresh()->page_seen_at);
    }

    #[Test]
    public function the_pin_opens_it_and_the_phone_is_remembered(): void
    {
        $client = $this->openFor();

        $let = $this->types($client, '٤٨٢١')->assertRedirect(ClientDoor::address($client));
        $cookie = $let->getCookie(ClientDoor::cookie($client));
        $this->assertSame(ClientDoor::key($client), $cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertEqualsWithDelta(now()->addDays(90)->timestamp, $cookie->getExpiresTime(), 60);

        $this->phoneOf($client)->get(ClientDoor::address($client))->assertOk()->assertSee('Client A')->assertDontSee(self::DOOR);
        $this->assertNotNull($client->fresh()->page_seen_at);
    }

    #[Test]
    public function a_wrong_pin_says_so_and_lets_nobody_in(): void
    {
        $client = $this->openFor();

        $door = $this->types($client, '1111')->assertRedirect(ClientDoor::address($client));
        $this->assertNull($door->getCookie(ClientDoor::cookie($client)));
        $this->get(ClientDoor::address($client))->assertSee('That PIN is not right')->assertSee(self::DOOR);
        // said once
        $this->get(ClientDoor::address($client))->assertDontSee('That PIN is not right');
    }

    #[Test]
    public function after_five_wrong_ones_even_the_right_one_waits(): void
    {
        [$client, $other] = [$this->openFor(), $this->openFor('Client B')];

        foreach (range(1, 5) as $try) {
            $this->types($client, '1111');
        }
        $late = $this->types($client, '4821');
        $this->assertNull($late->getCookie(ClientDoor::cookie($client)));
        $this->get(ClientDoor::address($client))->assertSee('wait 15 minutes');

        // somebody else's page is not held up by it
        $this->assertNotNull($this->types($other, '4821')->getCookie(ClientDoor::cookie($other)));

        $this->travel(16)->minutes();
        $this->assertNotNull($this->types($client, '4821')->getCookie(ClientDoor::cookie($client)));
    }

    #[Test]
    public function the_right_one_forgets_the_wrong_ones(): void
    {
        $client = $this->openFor();

        foreach (range(1, 3) as $round) {
            $this->types($client, '1111');
            $this->types($client, '2222');
            $this->types($client, '3333');
            $this->assertNotNull($this->types($client, '4821')->getCookie(ClientDoor::cookie($client)));
        }
    }

    #[Test]
    public function a_new_pin_or_switching_it_off_ends_every_phone(): void
    {
        $client = $this->openFor();
        $phone = $this->phoneOf($client);
        $phone->get(ClientDoor::address($client))->assertDontSee(self::DOOR);

        ClientDoor::newPin($client);
        $phone->get(ClientDoor::address($client))->assertSee(self::DOOR);

        $phone = $this->phoneOf(ClientDoor::close($client));
        $phone->get(ClientDoor::address($client))->assertSee('This page is closed')->assertDontSee(self::DOOR)->assertDontSee('Client A');
        $this->assertNull($this->types($client, $client->page_pin)->getCookie(ClientDoor::cookie($client)));

        ClientDoor::open($client);
        $phone->get(ClientDoor::address($client))->assertDontSee(self::DOOR)->assertSee('Client A');
    }

    #[Test]
    public function the_key_of_another_client_does_not_fit(): void
    {
        [$a, $b] = [$this->openFor(), $this->openFor('Client B')];

        $this->withCookie(ClientDoor::cookie($b), ClientDoor::key($a))->get(ClientDoor::address($b))->assertSee(self::DOOR);
        $this->withCookie(ClientDoor::cookie($a), ClientDoor::key($a))->get(ClientDoor::address($b))->assertSee(self::DOOR);
        $this->withCookie(ClientDoor::cookie($a), '')->get(ClientDoor::address($a))->assertSee(self::DOOR);
    }

    #[Test]
    public function the_owner_sees_it_without_a_pin_and_it_does_not_count(): void
    {
        $this->signIn();
        $client = $this->openFor();

        $this->get(ClientDoor::address($client))->assertOk()->assertSeeText('You see it as Client A does')->assertDontSee(self::DOOR);
        $this->assertNull($client->fresh()->page_seen_at);

        // even with the PIN typed in the same browser
        $this->phoneOf($client)->get(ClientDoor::address($client))->assertSeeText('You see it as Client A does');
        $this->assertNull($client->fresh()->page_seen_at);

        ClientDoor::close($client);
        $this->get(ClientDoor::address($client))->assertSee('This page is closed');
    }

    #[Test]
    public function an_assistant_stands_at_the_door_like_everybody(): void
    {
        $this->signIn();
        $client = $this->openFor();
        $assistant = User::create(['name' => 'Assistant', 'email' => 'assistant@test.local', 'password' => 'password', 'is_active' => true]);
        $assistant->assignRole('assistant');

        $this->actingAs($assistant)->get(ClientDoor::address($client))->assertSee(self::DOOR)->assertDontSee('Client A');
    }

    #[Test]
    public function it_is_kept_out_of_search_and_out_of_every_cache(): void
    {
        $client = $this->openFor();

        foreach ([$this->get(ClientDoor::address($client)), $this->types($client, '1111'), $this->phoneOf($client)->get(ClientDoor::address($client))] as $answer) {
            $this->assertSame('noindex, nofollow', $answer->headers->get('X-Robots-Tag'));
            $this->assertSame('no-referrer', $answer->headers->get('Referrer-Policy'));
            $this->assertStringContainsString('no-store', $answer->headers->get('Cache-Control'));
            $this->assertStringContainsString('private', $answer->headers->get('Cache-Control'));
        }
    }

    #[Test]
    public function a_page_left_open_over_night_still_takes_the_pin(): void
    {
        $client = $this->openFor();
        // outside of tests every other form wants a token
        $this->app['env'] = 'local';

        $this->assertNotNull($this->types($client, '4821')->assertRedirect()->getCookie(ClientDoor::cookie($client)));
        $this->post('/erp/livewire/update')->assertStatus(419);
    }

    #[Test]
    public function it_speaks_the_language_of_the_client_or_the_one_they_choose(): void
    {
        $client = $this->openFor('Client A', ['document_language' => 'ckb', 'name_ku' => 'کاروان']);

        $this->get(ClientDoor::address($client))->assertSee('ژمارە نهێنییەکەت بنووسە')->assertSee('dir="rtl"', false)->assertSee('lang="ckb"', false);
        $this->phoneOf($client)->get(ClientDoor::address($client))->assertSee('کاروان')->assertDontSee('Client A');

        $chosen = $this->get(ClientDoor::address($client).'?l=en')->assertSee('dir="ltr"', false)->assertSee('Client A');
        $this->withCookie('client_language', $chosen->getCookie('client_language')->getValue())
            ->get(ClientDoor::address($client))->assertSee('lang="en"', false);
        // nonsense is no language
        $this->get(ClientDoor::address($client).'?l=xx')->assertSee('lang="en"', false);
        $this->get(ClientDoor::address($client).'?l[]=ckb')->assertSee('lang="en"', false);
    }
}
