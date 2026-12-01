<?php

namespace Tests\Feature;

use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The footer's journal sign-up (brand guideline 2026). */
class JournalSignupTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_reader_signs_up_once_and_is_thanked(): void
    {
        $this->get('/')->assertSee('id="journal-signup"', false)->assertSee('action="'.url('/subscribe').'"', false);

        $this->from('/ku')->post('/subscribe', ['email' => ' Reader@Example.test ', 'lang' => 'ku'])->assertRedirect(url('/ku').'#journal-signup');
        $this->from('/')->post('/subscribe', ['email' => 'reader@example.test'])->assertRedirect();
        $this->assertSame(1, Subscriber::count());
        $this->assertSame(['reader@example.test', 'ku'], [Subscriber::first()->email, Subscriber::first()->lang]);
        $this->assertSame(40, strlen(Subscriber::first()->token));

        $this->withSession(['subscribed' => true])->get('/')->assertSee('Thank you — you are on the list.');
    }

    public function test_bots_and_bad_addresses_are_kept_out(): void
    {
        $this->post('/subscribe', ['email' => 'bot@example.test', 'website' => 'http://spam.test'])->assertRedirect();
        $this->from('/')->post('/subscribe', ['email' => 'not-an-email'])->assertSessionHasErrorsIn('subscribe', 'email');
        $this->assertSame(0, Subscriber::count());
    }
}
