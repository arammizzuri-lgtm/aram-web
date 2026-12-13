<?php

namespace Tests\Feature;

use App\Mail\JournalMail;
use App\Models\Essay;
use App\Models\Subscriber;
use App\Support\JournalReaders;
use Illuminate\Support\Facades\Mail;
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

    public function test_a_new_reader_is_welcomed_once_in_their_language(): void
    {
        Mail::fake();
        $this->from('/ku')->post('/subscribe', ['email' => 'reader@example.test', 'lang' => 'ku']);
        $this->from('/ku')->post('/subscribe', ['email' => 'reader@example.test', 'lang' => 'ku']);

        Mail::assertSent(JournalMail::class, 1);
        Mail::assertSent(JournalMail::class, function (JournalMail $m) {
            $html = $m->render();

            return $m->essay === null && $m->hasTo('reader@example.test')
                && str_contains($html, 'سوپاس بۆ بەشداربوونت') && str_contains($html, 'dir="rtl"')
                && str_contains($html, Subscriber::first()->unsubscribeUrl());
        });
    }

    public function test_an_essay_goes_to_every_reader_and_is_remembered(): void
    {
        Mail::fake();
        $a = Subscriber::create(['email' => 'a@example.test', 'lang' => 'en']);
        Subscriber::create(['email' => 'b@example.test', 'lang' => 'ar']);
        $essay = Essay::create(['date' => '2026-12-01', 'title_en' => 'Solar on our roofs', 'title_ar' => 'الشمس على أسطحنا', 'summary_en' => 'Which is cheaper?', 'is_published' => true]);

        $this->assertSame(['sent' => 2, 'failed' => 0], JournalReaders::sendEssay($essay));
        Mail::assertSent(JournalMail::class, 2);
        Mail::assertSent(JournalMail::class, fn (JournalMail $m) => $m->hasTo('b@example.test') && $m->envelope()->subject === 'الشمس على أسطحنا');
        Mail::assertSent(JournalMail::class, fn (JournalMail $m) => $m->hasTo('a@example.test')
            && str_contains($m->render(), $essay->url('en')) && str_contains($m->render(), 'Which is cheaper?')
            && $m->headers()->text['List-Unsubscribe'] === '<'.$a->unsubscribeUrl().'>');
        $this->assertSame(2, $essay->fresh()->extras['mailed_to']);
    }

    public function test_a_reader_leaves_only_by_pressing_the_button(): void
    {
        $r = Subscriber::create(['email' => 'reader@example.test', 'lang' => 'en']);

        // opening the link (or a mail scanner opening it) only asks
        $this->get($r->unsubscribeUrl())->assertOk()->assertSee('Leave the journal?')->assertSee('reader@example.test');
        $this->assertSame(1, Subscriber::count());

        // the button, or a mail app's one-click POST without a form token
        $this->post($r->unsubscribeUrl(), ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('You have left the list');
        $this->assertSame(0, Subscriber::count());
        $this->get($r->unsubscribeUrl())->assertOk()->assertSee('nothing to leave');
    }
}
