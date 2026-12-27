<?php

namespace App\Providers\Filament;

use App\Erp\Pages\Home;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Consignments\Pages\ManageConsignments;
use App\Filament\Resources\CustomerInvoices\Pages\ManageCustomerInvoices;
use App\Filament\Resources\CustomerPayments\Pages\ManageCustomerPayments;
use App\Filament\Resources\Customers\Pages\CustomerAccount;
use App\Filament\Resources\Deals\Pages\CreateDeal;
use App\Filament\Resources\Deals\Pages\EditDeal;
use App\Filament\Resources\Deals\Pages\ListDeals;
use App\Filament\Resources\Deals\RelationManagers\ConsignmentsRelationManager;
use App\Filament\Resources\Deals\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Deals\RelationManagers\PurchasesRelationManager;
use App\Filament\Resources\Deals\RelationManagers\QuotationsRelationManager;
use App\Filament\Resources\Purchases\Pages\ManagePurchases;
use App\Http\Controllers\CustomerInvoicePrintController;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default(! config('erp.new'))
            ->id('admin')
            /*
             * The mount, not 'admin'. This application answers on /erp of the
             * public site and the panel is the whole of it, so the panel sits at
             * the root of the mount: /erp is the login, and everything else
             * hangs off it. Nothing else here serves a page for it to shadow.
             */
            ->path(config('erp.mount').(config('erp.new') ? '/old' : ''))
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->brandName('Aram Mizuri Sourcing')
            ->colors([
                // Cyan, the one accent of the dark-glass design: primary action,
                // active navigation and focus. Kept clear of the categorical chart
                // hues so the accent never reads as a data series.
                'primary' => Color::Cyan,
                'gray' => Color::Slate,
                // Status ramps carry the reserved meanings of the design system:
                // green gain, amber watch, red loss, blue information.
                'success' => Color::hex('#34d399'),
                'warning' => Color::hex('#fbbf24'),
                'danger' => Color::hex('#f87171'),
                'info' => Color::hex('#38bdf8'),
            ])
            // Dark-only: the glass aesthetic is a dark one, so the panel commits
            // to it rather than keeping a light half that would never match.
            ->defaultThemeMode(ThemeMode::Dark)
            ->themeSwitcher(false)
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            // The bell reads what `erp:alerts` writes each morning.
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->navigationItems([
                NavigationItem::make('New ERP')->icon('heroicon-o-arrow-uturn-left')->sort(-100)
                    ->url(fn (): string => Home::getUrl(panel: 'new'))
                    ->visible(fn (): bool => (bool) auth()->user()?->canAccessPanel(Filament::getPanel('new'))),
            ])
            ->bootUsing(fn () => config('erp.new') ? $this->lookOnly() : null)
            ->navigationGroups($this->navigationGroups())
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            /*
             * The customer's copy of an invoice, opened on its own so a browser
             * can print it or save it as a PDF.
             *
             * A page rather than a panel screen, but declared on the panel all
             * the same: that is what gives it the panel's session, its guard and
             * its login screen. Registered in routes/web.php it would fall to
             * Laravel's stock auth middleware, which redirects to a route named
             * `login` — and a Filament application has no such route, so an
             * expired session would meet a 500 instead of a sign-in form.
             */
            ->routes(fn () => Route::get('invoices/{invoice}/print', CustomerInvoicePrintController::class)
                ->middleware(Authenticate::class)
                ->name('invoices.print'))
            // The glass blur makes every box a layer of its own, so a list opened near
            // the foot of one box was hidden by the next. Here and not in theme.css,
            // which would have to be rebuilt for it.
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => '<style>.fi-section:focus-within { position: relative; z-index: 1; }</style>',
            )
            // The new ERP and the website's admin keep their light or dark in the same place
            // of the browser, and Filament's own forced dark would write over their choice.
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): string => "<script>document.documentElement.classList.add('dark'); document.addEventListener('alpine:init', () => Alpine.effect(() => Alpine.store('theme') === 'dark' || Alpine.store('theme', 'dark')));</script>",
            )
            /*
             * The listener behind every Undo button.
             *
             * Mounted on every page because a notification can be raised on any
             * of them, and a notification cannot carry a closure — it is
             * serialised and rebuilt, so what it dispatches has to be caught by
             * a component that is already there. See App\Livewire\UndoDelete.
             */
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => Blade::render('@livewire(\'undo-delete\')'),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                ValidateCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * The new ERP is in use, and two that both write an order would fight over it: the
     * old pages of an order, its papers, money and goods keep only what looks at them.
     */
    private function lookOnly(): void
    {
        $pages = [
            Dashboard::class, ListDeals::class, CreateDeal::class, EditDeal::class, ManagePurchases::class, ManageConsignments::class,
            ManageCustomerInvoices::class, ManageCustomerPayments::class, CustomerAccount::class,
            ConsignmentsRelationManager::class, InvoicesRelationManager::class, PurchasesRelationManager::class, QuotationsRelationManager::class,
        ];
        $kept = ['print', 'back', 'openFilters', 'resetFilters', 'removeAllFilters', 'applyFilters', 'openColumnManager', 'resetColumnManager', 'applyTableColumnManager'];

        $closed = fn ($livewire, Action $action): bool => $livewire && in_array($livewire::class, $pages, true) && ! in_array($action->getName(), $kept, true);

        Action::configureUsing(fn (Action $action) => $action->hidden($closed));
        // Filament's delete button brings a hidden() of its own
        DeleteAction::configureUsing(fn (DeleteAction $action) => $action->visible(fn ($livewire) => ! $closed($livewire, $action)));
    }

    /**
     * Navigation follows the shape of the business.
     *
     * It had drifted out of step with it. **Trading** — Deals, Consignments,
     * Purchases, which is nearly everything anybody does here — was never
     * declared, so it took no icon and sorted outside the intended order: the
     * central group of the system, placed by accident. Meanwhile Logistics and
     * Inventory were declared and empty, left behind by the redesign that
     * removed the warehouse. Two ghosts above the real thing.
     *
     * The order is the working day. The deal first, because everything is one;
     * then the money it brings in, then the money it costs; then the catalogues
     * behind the prices; then the books, the reports, and the settings nobody
     * opens twice a year.
     *
     * @return array<NavigationGroup>
     */
    protected function navigationGroups(): array
    {
        return [
            NavigationGroup::make('Overview')->icon('heroicon-o-squares-2x2'),
            // The centre of the system: one customer request, followed through.
            NavigationGroup::make('Trading')->icon('heroicon-o-briefcase'),
            NavigationGroup::make('Sales')->icon('heroicon-o-banknotes'),
            NavigationGroup::make('Purchasing')->icon('heroicon-o-shopping-cart'),
            // Supplier catalogues you quote from, upstream of the prices.
            NavigationGroup::make('Price Lists')->icon('heroicon-o-tag'),
            NavigationGroup::make('Catalog')->icon('heroicon-o-cube'),
            NavigationGroup::make('Finance')->icon('heroicon-o-calculator'),
            NavigationGroup::make('Reports')->icon('heroicon-o-chart-bar'),
            NavigationGroup::make('Settings')->icon('heroicon-o-cog-6-tooth')->collapsed(),
        ];
    }
}
