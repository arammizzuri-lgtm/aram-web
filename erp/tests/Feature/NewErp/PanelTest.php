<?php

namespace Tests\Feature\NewErp;

use App\Erp\Menu;
use App\Erp\Pages\Home;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Consignments\Pages\ManageConsignments;
use App\Filament\Resources\CustomerInvoices\Pages\ManageCustomerInvoices;
use App\Filament\Resources\CustomerPayments\Pages\ManageCustomerPayments;
use App\Filament\Resources\Customers\Pages\CustomerAccount;
use App\Filament\Resources\Deals\DealResource;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Deals\RelationManagers\ConsignmentsRelationManager;
use App\Filament\Resources\Deals\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Deals\RelationManagers\PurchasesRelationManager;
use App\Filament\Resources\Purchases\Pages\ManagePurchases;
use App\Models\User;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\ErpPanelProvider;
use App\Services\Deals\InvoiceWriter;
use App\Services\Deals\PaymentWriter;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Filament\Panel;
use Filament\Support\Facades\FilamentAsset;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\NewErp\Concerns\MakesOrders;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use MakesOrders, RefreshDatabase;

    #[Test]
    public function one_sign_in_opens_the_new_erp_and_the_old_one(): void
    {
        $this->signIn();

        $this->get('/erp')->assertOk()->assertSee('erp.css', false)->assertSee('fi-theme-switcher', false)->assertSeeHtml('<link rel="modulepreload" href="'.FilamentAsset::getAlpineComponentSrc('select', 'filament/forms').'">');
        $this->get('/erp/old')->assertOk();
    }

    /** What was saved in the browser, or stands in an older alert, from before the switch. */
    #[Test]
    public function addresses_from_before_the_switch_lead_to_the_new_place(): void
    {
        $this->get('/erp/new')->assertRedirect('/erp');
        $this->get('/erp/new/orders?q=lamp')->assertRedirect('/erp/orders?q=lamp');
        $this->get('/erp/deals')->assertRedirect('/erp/orders');
        $this->get('/erp/deals/5/edit')->assertRedirect('/erp/orders/5');
    }

    /** The phone reads it without signing in, and "/erp" without a slash is inside its scope. */
    #[Test]
    public function a_phone_can_keep_the_erp_as_an_app(): void
    {
        auth()->logout();
        $app = $this->get('/erp/app.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
        $app->assertJson(['id' => '/erp', 'start_url' => '/erp', 'scope' => '/erp', 'display' => 'standalone']);
        foreach ($app->json('icons') as $icon) {
            $this->assertSame($icon['sizes'], implode('x', array_slice(getimagesize(public_path(basename($icon['src']))), 0, 2)));
        }
        $this->get('/erp/login')->assertOk()->assertSee('/erp/app.webmanifest"', false)->assertSee('icon-180.png', false);
    }

    #[Test]
    public function signed_out_every_page_leads_to_the_sign_in(): void
    {
        $this->get('/erp')->assertRedirect('/erp/login');
        $this->get('/erp/orders')->assertRedirect('/erp/login');
        $this->get('/erp/login')->assertOk();
    }

    #[Test]
    public function the_menu_has_five_places_and_the_settings_behind_a_gear(): void
    {
        $this->signIn();

        $this->assertSame(['Home', 'Orders', 'Deliveries', 'Money', 'Lists'], array_keys(Menu::places()));
        $this->get('/erp')->assertSeeInOrder(['Home', 'Orders', 'Deliveries', 'Money', 'Lists', 'Settings']);
    }

    #[Test]
    public function the_five_things_to_start_are_on_every_page(): void
    {
        $this->signIn();

        foreach ($this->pages() as $address) {
            $this->get($address)->assertSeeInOrder(['Order', 'Client paid me', 'I paid a supplier', 'Delivery', 'Expense']);
        }
    }

    #[Test]
    public function every_page_opens_with_and_without_orders(): void
    {
        $this->signIn();
        $this->assertNotEmpty($this->pages());

        foreach ([false, true] as $filled) {
            if ($filled) {
                $this->exampleOrder();
            }
            foreach ($this->pages() as $address) {
                $this->get($address)->assertOk();
            }
        }
    }

    #[Test]
    public function the_search_is_on_every_page_and_knows_the_pages_by_other_words(): void
    {
        $this->signIn();
        $this->get('/erp')->assertSeeLivewire(GlobalSearch::class);

        $found = fn (string $typed) => array_column(Menu::find($typed), 'label');
        $this->assertSame(['Deliveries'], $found('cargo'));
        $this->assertSame(['Who owes me'], $found('client debts'));
        $this->assertSame([], $found('zebra'));

        Filament::setCurrentPanel('new');
        Livewire::test(GlobalSearch::class)->set('search', 'cargo')->assertSee('Go to')->assertSee('Deliveries');
    }

    #[Test]
    public function the_search_finds_an_order_by_its_client_number_or_item(): void
    {
        $this->signIn();
        Filament::setCurrentPanel('new');
        $lamps = $this->order(['customer_id' => $this->client('Karwan')->id]);
        $this->item($lamps, ['description' => 'Crystal chandelier']);
        $chairs = $this->order(['customer_id' => $this->client('Shilan')->id]);
        $this->item($chairs, ['description' => 'Office chair']);

        foreach (['karwan', $lamps->number, 'chandelier', 'karwan crystal'] as $typed) {
            Livewire::test(GlobalSearch::class)->set('search', $typed)
                ->assertSee('Orders')->assertSee("/erp/orders/{$lamps->id}", false)->assertSee('Karwan')->assertSee($lamps->number)
                ->assertDontSee("/erp/orders/{$chairs->id}", false);
        }
    }

    /** Costs and profit are on every page of the new ERP, so an account that may not see them stays outside. */
    #[Test]
    public function an_account_that_may_not_see_costs_does_not_get_in(): void
    {
        $this->signIn();
        $helper = User::create(['name' => 'Helper', 'email' => 'helper@test.local', 'password' => 'password', 'is_active' => true]);
        $helper->assignRole('assistant');

        $this->actingAs($helper)->get('/erp')->assertForbidden();
        $this->get('/erp/old')->assertOk();
    }

    /** The switch in config/erp.php: before the owner's yes the new one is the guest, after it the old one is. */
    #[Test]
    public function the_switch_puts_the_new_erp_in_the_first_place(): void
    {
        $places = function (bool $new): array {
            config(['erp.new' => $new]);

            return array_map(fn (string $provider) => [
                ($panel = (new $provider(app()))->panel(Panel::make()))->getPath(), $panel->isDefault(),
            ], ['new' => ErpPanelProvider::class, 'old' => AdminPanelProvider::class]);
        };

        $this->assertSame(['new' => ['erp/new', false], 'old' => ['erp', true]], $places(false));
        $this->assertSame(['new' => ['erp', true], 'old' => ['erp/old', false]], $places(true));
    }

    /** Two ERPs that both write an order would fight over it, so after the switch the old pages only show it. */
    #[Test]
    public function after_the_switch_the_old_pages_of_an_order_are_only_for_looking(): void
    {
        config(['erp.new' => true]);
        $this->signIn();
        $deal = $this->exampleOrder();
        app(InvoiceWriter::class)->make($deal->fresh());
        app(PaymentWriter::class)->receive($deal->customer, '100', 'USD', null, '2026-10-05', dealId: $deal->id);
        Filament::setCurrentPanel('admin');
        Filament::bootCurrentPanel();

        $lists = [Dashboard::class, ListDeals::class, ManageCustomerInvoices::class, ManageCustomerPayments::class, ManageConsignments::class, ManagePurchases::class];
        foreach ([...array_fill_keys($lists, []),
            EditDeal::class => ['record' => $deal->id], CustomerAccount::class => ['record' => $deal->customer_id],
            ...array_fill_keys([PurchasesRelationManager::class, ConsignmentsRelationManager::class, InvoicesRelationManager::class], ['ownerRecord' => $deal, 'pageClass' => EditDeal::class]),
        ] as $page => $with) {
            $live = Livewire::test($page, $with)->assertOk()->instance();
            $buttons = [...(method_exists($live, 'getCachedHeaderActions') ? $live->getCachedHeaderActions() : []), ...(method_exists($live, 'getFormActions') ? (fn () => $this->getFormActions())->call($live) : [])];
            if ($live instanceof HasTable) {
                $row = $live->getTableRecords()->first();
                $this->assertNotNull($row, $page);
                array_push($buttons, ...$live->getTable()->getHeaderActions(), ...array_map(fn ($action) => $action->record($row), $live->getTable()->getRecordActions()));
            }

            $this->assertSame([], collect($buttons)->flatMap(fn ($button) => $button instanceof ActionGroup ? $button->getFlatActions() : [$button])
                ->reject(fn ($button) => $button->livewire($live)->isHidden() || in_array($button->getName(), ['print', 'back']))->map->getName()->values()->all(), $page);
        }

        Livewire::test(EditDeal::class, ['record' => $deal->id])->fillForm(['internal_notes' => 'from the old page'])->call('save')->assertForbidden();
        $this->assertNull($deal->fresh()->internal_notes);
        $this->assertFalse(DealResource::canCreate());
    }

    /** It is made for dark only, and reads the same choice of light or dark as the new one and the website's admin. */
    #[Test]
    public function the_old_erp_stays_dark_whatever_is_chosen_elsewhere(): void
    {
        $this->signIn();

        $this->get('/erp/old')->assertSee("Alpine.store('theme', 'dark')", false)->assertDontSee('fi-theme-switcher', false);
    }

    #[Test]
    public function the_old_erp_leads_back_to_the_new_one(): void
    {
        $this->signIn();
        $this->get('/erp/old')->assertSee('href="'.Menu::url(Home::class).'"', false);

        $helper = User::create(['name' => 'Helper', 'email' => 'helper@test.local', 'password' => 'password', 'is_active' => true]);
        $helper->assignRole('assistant');
        $this->actingAs($helper)->get('/erp/old')->assertDontSee('href="'.Menu::url(Home::class).'"', false);
    }

    /** @return list<string> the addresses of the pages that need nothing chosen first */
    private function pages(): array
    {
        $panel = Filament::getPanel('new');

        return collect($panel->getPages())->reject(fn (string $page) => str_contains($page::getRoutePath($panel), '{'))
            ->map(fn (string $page) => $page::getUrl(isAbsolute: false, panel: 'new'))->values()->all();
    }
}
