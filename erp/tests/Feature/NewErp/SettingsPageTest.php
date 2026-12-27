<?php

namespace Tests\Feature\NewErp;

use App\Erp\Account;
use App\Erp\Menu;
use App\Erp\Pages\Settings;
use App\Models\Company;
use App\Models\Deal;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\Currency\LastRate;
use App\Services\Customers\ClientDoor;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\OrderWriter;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\Feature\NewErp\Concerns\PressesPopUps;
use Tests\TestCase;

/** Behind the gear: what stands on the papers, the rates, the kinds of expenses and the sign-in. */
class SettingsPageTest extends TestCase
{
    use MakesOrders, PressesPopUps, RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->signIn();
        Filament::setCurrentPanel('new');
        $this->travelTo('2026-12-27 09:00:00');
    }

    // ------------------------------------------------------------------ the gear

    #[Test]
    public function the_gear_opens_the_settings_with_what_was_deleted_beside_them(): void
    {
        $this->get('/erp/new')->assertSee('href="'.Menu::url(Settings::class).'"', false);
        $this->get('/erp/new/settings')->assertOk()
            ->assertSeeInOrder(['Settings', 'Deleted', 'On your papers', 'Aram Mizuri Sourcing', 'Rates', 'Your sign-in', 'owner@test.local', 'Kinds of expenses']);

        $found = fn (string $typed) => array_column(Menu::find($typed), 'label');
        $this->assertSame(['Settings'], $found('password'));
        $this->assertSame(['Settings'], $found('address'));
        $this->assertSame(['Deleted'], $found('restore'));
    }

    #[Test]
    public function nothing_in_the_new_erp_leads_to_the_old_one_any_more(): void
    {
        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal->fresh());
        $panel = Filament::getPanel('new');
        $pages = collect($panel->getPages())->map(fn (string $page) => $page::getRoutePath($panel))->reject(fn (string $path) => str_contains($path, '{'))
            ->push("/orders/{$deal->id}", "/clients/{$deal->customer_id}", "/suppliers/{$this->supplier()->id}", "/price-lists/{$this->supplier()->id}", '/profile');
        $this->assertGreaterThan(18, $pages->count());

        foreach ($pages as $path) {
            preg_match_all('~<a\b[^>]*\bhref="(?:https?://[^/"]+)?(/erp(?:/[^"]*)?)"~', $this->get("/erp/new{$path}")->assertOk()->getContent(), $links);
            $this->assertNotEmpty($links[1], $path);
            $this->assertSame([], array_values(array_filter($links[1], fn (string $link) => ! preg_match('~^/erp/(new(/|$|\?)|c/)~', $link))), $path);
        }
    }

    // ------------------------------------------------------------------ on the papers

    #[Test]
    public function name_phone_and_address_stand_on_every_paper_each_line_of_the_address_on_its_own(): void
    {
        $this->press('company', typed: ['name' => 'Aram Sourcing', 'phone' => '0750 000 1111', 'address' => "Gulan Street 12\n\n Erbil  Kurdistan "]);
        $this->assertSame(1, Company::query()->count());
        $this->get('/erp/new/settings')->assertSeeInOrder(['Aram Sourcing', 'Gulan Street 12', 'Erbil Kurdistan', '0750 000 1111']);

        $invoice = app(InvoiceWriter::class)->make($deal = $this->exampleOrder());
        $lines = '<p class="from__name"><bdi>Aram Sourcing</bdi></p>'."\n".implode("\n", array_map(fn (string $line) => "<p><bdi>{$line}</bdi></p>", ['Gulan Street 12', 'Erbil Kurdistan', '0750 000 1111']));
        foreach (["papers/invoice/{$invoice->id}", "statements/{$deal->customer_id}"] as $paper) {
            $this->assertStringContainsString(preg_replace('/\s+/', '', $lines), preg_replace('/\s+/', '', $this->get("/erp/new/{$paper}")->assertOk()->getContent()), $paper);
        }
        $this->get(ClientDoor::address(ClientDoor::open($deal->customer)))->assertSee('Aram Sourcing')->assertSee('0750 000 1111')->assertDontSee('Gulan Street');
    }

    #[Test]
    public function a_name_has_to_be_there_and_the_rest_can_be_empty(): void
    {
        $this->open('company')->fillForm(['name' => ' '])->callMountedAction()->assertHasFormErrors(['name']);

        Company::current()->update(['phone' => '0750 000 1111', 'address' => 'Erbil', 'legal_name' => 'Kept Ltd']);
        $this->open('company')->assertSchemaStateSet(['name' => 'Aram Mizuri Sourcing', 'phone' => '0750 000 1111', 'address' => 'Erbil']);
        $this->press('company', typed: ['name' => 'Aram Mizuri Sourcing', 'phone' => '', 'address' => '']);
        $this->assertSame([null, null, 'Kept Ltd'], array_values(Company::current()->only(['phone', 'address', 'legal_name'])));
        $this->assertSame(['name' => 'Aram Mizuri Sourcing', 'lines' => [], 'phone' => null], Company::sender());
    }

    #[Test]
    public function without_any_company_the_papers_still_open(): void
    {
        Company::query()->delete();
        Company::forgetCurrent();
        $this->assertSame(['name' => config('app.name'), 'lines' => [], 'phone' => null], Company::sender());

        $this->press('company', typed: ['name' => 'Aram Mizuri Sourcing']);
        $this->assertSame('Aram Mizuri Sourcing', Company::sender()['name']);
    }

    // ------------------------------------------------------------------ rates

    private function lastRate(string $currency): ?string
    {
        return ($rate = app(LastRate::class)->of($currency)) === null ? null : (string) (float) $rate;
    }

    #[Test]
    public function a_rate_typed_here_is_what_the_next_order_starts_with(): void
    {
        $this->order(['iqd_usd_rate' => 1480, 'rmb_usd_rate' => 7.05]);
        $this->travel(1)->minutes();
        $this->open('rate', ['currency' => 'IQD'])->assertSchemaStateSet(['rate' => '1,480']);

        $this->press('rate', ['currency' => 'IQD'], ['rate' => '١٤٩٥']);
        $this->press('rate', ['currency' => 'CNY'], ['rate' => '7,12']);
        $this->assertSame(['1495', '7.12'], [$this->lastRate('IQD'), $this->lastRate('CNY')]);
        $this->get('/erp/new/settings')->assertSeeInOrder(['1 $ in dinars', 'Last typed today', '1,495 IQD', '1 $ in yuan', '¥7.12']);

        $new = app(OrderWriter::class)->create($this->client());
        $this->assertSame(['1495', '7.12'], [(string) (float) $new->iqd_usd_rate, (string) (float) $new->rmb_usd_rate]);
        $this->assertEquals([1480, 7.05], array_map(floatval(...), array_values(Deal::query()->oldest('id')->first()->only(['iqd_usd_rate', 'rmb_usd_rate']))), 'an order that is there keeps its own');
    }

    #[Test]
    public function what_was_typed_last_wins_here_or_on_an_order(): void
    {
        $this->press('rate', ['currency' => 'IQD'], ['rate' => '1480']);
        $this->travel(1)->minutes();
        $this->order(['iqd_usd_rate' => 1470]);
        $this->assertSame('1470', $this->lastRate('IQD'), 'the order came after it');

        $this->travel(1)->minutes();
        $this->press('rate', ['currency' => 'IQD'], ['rate' => '1480']);
        $this->assertSame('1480', $this->lastRate('IQD'), 'the same number once more is typed now');

        $this->travel(1)->days();
        $this->press('rate', ['currency' => 'IQD'], ['rate' => '1500']);
        $this->assertSame('1500', $this->lastRate('IQD'));
        $this->assertSame(['2026-01-01', '2026-12-27', '2026-12-28'], ExchangeRate::query()->where('to_currency', 'IQD')->orderBy('effective_date')->get()->map(fn (ExchangeRate $rate) => $rate->effective_date->toDateString())->all(), 'one for each day');
    }

    #[Test]
    public function a_rate_of_today_that_was_deleted_in_the_old_erp_is_no_obstacle(): void
    {
        $this->press('rate', ['currency' => 'IQD'], ['rate' => '1480']);
        ExchangeRate::query()->where('rate', 1480)->sole()->delete();

        $this->press('rate', ['currency' => 'IQD'], ['rate' => '1490']);
        $this->assertSame('1490', $this->lastRate('IQD'));
    }

    #[Test]
    public function a_rate_is_a_number_above_zero(): void
    {
        $this->open('rate', ['currency' => 'IQD'])->fillForm(['rate' => 'about 1480'])->callMountedAction()->assertHasFormErrors(['rate']);
        $this->open('rate', ['currency' => 'IQD'])->fillForm(['rate' => ''])->callMountedAction()->assertHasFormErrors(['rate']);
        $this->assertRefused($this->open('rate', ['currency' => 'IQD'])->fillForm(['rate' => '0']), 'Type the rate');
    }

    // ------------------------------------------------------------------ kinds of expenses

    /** @return list<string> */
    private function kinds(): array
    {
        return array_column(Livewire::test(Settings::class)->viewData('kinds'), 'name');
    }

    #[Test]
    public function a_new_kind_of_expense_can_be_picked_at_once(): void
    {
        $this->press('kind', typed: ['name' => ' Car  and fuel ']);
        $this->assertContains('Car and fuel', $this->kinds());
        $code = ExpenseCategory::query()->where('name', 'Car and fuel')->sole()->code;

        $this->open('cost')->assertSeeInOrder(['Travel', 'Car and fuel', 'Something else']);
        $this->press('cost', typed: ['kind' => $code, 'amount' => '35']);
        $this->assertSame('Car and fuel', Expense::query()->sole()->description);
    }

    #[Test]
    public function a_kind_gets_another_name_and_the_four_of_an_order_keep_theirs(): void
    {
        $travel = ExpenseCategory::query()->where('code', 'TRAVEL')->sole();
        $this->press('kind', ['kind' => $travel->id], ['name' => 'Flights']);
        $this->assertSame('Flights', $travel->fresh()->name);

        $this->assertSame([], array_intersect(['Customs', 'Delivery in Kurdistan', 'Sending money', 'Something else', 'Customs & Clearance', 'Other'], $this->kinds()));
        $this->assertRefused($this->open('kind', ['kind' => $travel->id])->fillForm(['name' => 'marketing']), 'There is a “Marketing” already');
        $this->assertRefused($this->open('kind')->fillForm(['name' => 'customs']), 'There is a “Customs” already');
        $this->press('kind', ['kind' => $travel->id], ['name' => 'flights']);
        $this->assertSame('flights', $travel->fresh()->name, 'its own name in other letters');
    }

    #[Test]
    public function a_kind_that_is_taken_away_stays_on_what_was_spent(): void
    {
        $travel = ExpenseCategory::query()->where('code', 'TRAVEL')->sole();
        $this->press('cost', typed: ['kind' => 'TRAVEL', 'amount' => '80']);

        $page = $this->open('kind', ['kind' => $travel->id]);
        $page->callMountedAction(['delete' => true]);
        $this->assertNotContains('Travel', $this->kinds());
        $this->open('cost')->assertMountedActionModalDontSee('Travel');
        $this->assertSame('Travel', Expense::query()->sole()->category->called());

        $this->pressUndo('Travel taken away');
        $this->assertContains('Travel', $this->kinds());
    }

    #[Test]
    public function a_kind_that_was_taken_away_comes_back_when_its_name_is_typed_again(): void
    {
        ExpenseCategory::query()->where('code', 'TRAVEL')->update(['is_active' => false]);
        $many = ExpenseCategory::query()->count();

        $this->press('kind', typed: ['name' => 'travel']);
        $this->assertSame($many, ExpenseCategory::query()->count());
        $this->assertTrue(ExpenseCategory::query()->where('code', 'TRAVEL')->sole()->is_active);
    }

    // ------------------------------------------------------------------ the sign-in

    #[Test]
    public function a_new_password_or_address_needs_the_present_password(): void
    {
        $this->get('/erp/new/profile')->assertOk()->assertSee('Your sign-in')->assertSee('href="'.Settings::getUrl(panel: 'new').'"', false);

        $change = fn (string $present) => Livewire::test(Account::class)->fillForm(['email' => 'aram@test.local', 'password' => 'a-new-password', 'passwordConfirmation' => 'a-new-password', 'currentPassword' => $present])->call('save');
        $change('wrong')->assertHasFormErrors(['currentPassword']);
        $this->assertTrue(Hash::check('password', $this->owner->fresh()->password));

        $change('password')->assertHasNoFormErrors();
        $this->assertSame('aram@test.local', $this->owner->fresh()->email);
        $this->assertTrue(Hash::check('a-new-password', $this->owner->fresh()->password));
    }

    /** The server runs this at every update. Its .env says how the first account is made, not what the password is for ever. */
    #[Test]
    public function an_update_of_the_server_leaves_a_changed_sign_in_alone(): void
    {
        config(['erp.admin' => ['name' => 'Aram', 'email' => 'owner@test.local', 'password' => 'from-the-env-file']]);
        $this->artisan('erp:provision')->assertSuccessful();
        $this->assertTrue(Hash::check('from-the-env-file', $this->owner->fresh()->password), 'the first time .env counts');

        $this->owner->fresh()->update(['email' => 'aram@test.local', 'password' => 'typed-in-settings']);
        $this->artisan('erp:provision')->assertSuccessful();
        $this->assertTrue(Hash::check('typed-in-settings', $this->owner->fresh()->password));
        $this->assertSame(['aram@test.local'], User::withTrashed()->pluck('email')->all(), 'and the old address is no way in');
    }

    #[Test]
    public function a_forgotten_password_is_set_by_changing_the_env_file(): void
    {
        config(['erp.admin' => ['name' => 'Aram', 'email' => 'owner@test.local', 'password' => 'from-the-env-file']]);
        $this->artisan('erp:provision')->assertSuccessful();
        $this->owner->fresh()->update(['password' => 'forgotten']);

        config(['erp.admin.password' => 'written-anew-in-env']);
        $this->artisan('erp:provision')->assertSuccessful();
        $this->assertTrue(Hash::check('written-anew-in-env', $this->owner->fresh()->password));
        $this->assertStringNotContainsString('written-anew-in-env', json_encode(\DB::table('settings')->get()), 'the password itself is written down nowhere');
    }
}
