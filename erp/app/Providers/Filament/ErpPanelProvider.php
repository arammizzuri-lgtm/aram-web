<?php

namespace App\Providers\Filament;

use App\Erp\Account;
use App\Erp\Charts;
use App\Erp\Initials;
use App\Erp\Menu;
use App\Erp\Quick;
use App\Erp\Search;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaperController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\PriceListFileController;
use App\Support\ItemPhoto;
use Filament\Actions\Action;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
use Filament\Forms\Components\DateTimePicker;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Livewire\Notifications;
use Filament\Navigation\NavigationBuilder;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The new ERP, in the look of the website's admin (its /admin.css, from the same
 * domain; public/erp/erp.css adds the ERP's own pages). config('erp.new') says
 * which of the two ERPs stands at /erp.
 */
class ErpPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('new')
            ->default((bool) config('erp.new'))
            ->path(config('erp.mount').(config('erp.new') ? '' : '/new'))
            ->login()
            ->profile(Account::class, isSimple: false)
            ->brandName('Aram Mizuri Sourcing')
            ->brandLogo('/images/brand/lockup-en-ink.webp')
            ->darkModeBrandLogo('/images/brand/lockup-en-plaster.webp')
            ->brandLogoHeight('1.6rem')
            ->favicon('/herosun.png')
            ->defaultAvatarProvider(Initials::class)
            ->font('Montserrat', url: '/fonts/brand-fonts.css', provider: LocalFontProvider::class)
            ->defaultThemeMode(ThemeMode::Light)
            ->colors([
                // the website's: brand gold, and plaster to ink
                'primary' => [50 => '#FDF8E9', 100 => '#FAEFCB', 200 => '#F5E09B', 300 => '#EFCD68', 400 => '#E8B834', 500 => '#D4A220', 600 => '#8A6212', 700 => '#7A5610', 800 => '#5F430C', 900 => '#493409', 950 => '#2B1E05'],
                'gray' => [50 => '#FAF8F5', 100 => '#F3F0EA', 200 => '#E7E2D9', 300 => '#D5CEC2', 400 => '#A0988B', 500 => '#6E675E', 600 => '#565048', 700 => '#3D3832', 800 => '#2E2A25', 900 => '#211E1A', 950 => '#161311'],
                'danger' => Color::hex('#CE1126'),
                'success' => Color::hex('#2F7D4A'),
                'warning' => Color::hex('#C77A12'),
                'info' => Color::hex('#2F6690'),
            ])
            ->maxContentWidth(Width::ScreenTwoExtraLarge)
            ->sidebarWidth('15rem')
            ->collapsedSidebarWidth('4.25rem')
            ->sidebarCollapsibleOnDesktop()
            ->spa() // pages change without a full reload
            ->navigation(fn (NavigationBuilder $builder) => $builder->groups(Menu::navigation()))
            ->globalSearch(Search::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix('Ctrl K')
            ->discoverPages(in: app_path('Erp/Pages'), for: 'App\Erp\Pages')
            ->livewireComponents([Quick::class, Charts::class])
            // an app on the phone's home screen: the phone fetches this without signing in
            ->routes(fn () => Route::get('app.webmanifest', function () {
                $home = '/'.trim(filament()->getPanel('new')->getPath(), '/');

                return response()->json([
                    'name' => 'Aram Mizuri ERP',
                    'short_name' => 'ERP',
                    'id' => $home,
                    'start_url' => $home,
                    'scope' => $home,
                    'display' => 'standalone',
                    'background_color' => '#F4F1EB',
                    'theme_color' => '#F4F1EB',
                    'icons' => [
                        ['src' => asset('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                        ['src' => asset('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
                    ],
                ], 200, ['Content-Type' => 'application/manifest+json']);
            })->name('app-manifest'))
            ->authenticatedRoutes(fn () => Route::group([], function (): void {
                Route::get('photos/{size}/{name}', PhotoController::class)->whereIn('size', array_keys(ItemPhoto::SIZES))->where('name', '[\w.-]+')->name('photo');
                Route::post('goods/{product}/photo', [PhotoController::class, 'good']);
                Route::post('price-lists/{supplier}/file', PriceListFileController::class);
                Route::get('statements/{customer}', [PaperController::class, 'statement'])->whereNumber('customer')->name('statement');
                Route::get('papers/{kind}/{paper}', [PaperController::class, 'paper'])->whereIn('kind', ['invoice', 'offer'])->whereNumber('paper')->name('paper');
                // only GET and POST: some web hosts turn PATCH and DELETE away
                Route::controller(OrderController::class)->group(function (): void {
                    Route::get('orders/{deal}/sheet', 'sheet');
                    Route::get('orders/{deal}/find', 'find');
                    Route::post('orders/{deal}', 'update');
                    Route::post('orders/{deal}/items', 'add');
                    Route::post('items/{line}', 'updateItem');
                    Route::post('items/{line}/remove', 'remove');
                    Route::post('items/{line}/photo', 'photo');
                    Route::post('items/{line}/step', 'step');
                    Route::post('items/{line}/back', 'back')->withTrashed();
                });
            }))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('erp.shell.head'))
            // Filament draws the search only for a panel with resources
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_BEFORE, fn () => Blade::render('@livewire(\Filament\Livewire\GlobalSearch::class)'))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn () => view('erp.shell.new'))
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn () => view('erp.shell.phone-bar'))
            // on every page: the pop-ups, and the listener behind every Undo
            ->renderHook(PanelsRenderHook::BODY_END, fn (): string => filament()->auth()->check()
                ? Blade::render('@livewire(\App\Erp\Quick::class) @livewire(\'undo-delete\')') : '')
            ->bootUsing(fn () => $this->habits())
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
            ->authMiddleware([Authenticate::class]);
    }

    /** What every pop-up, date and list has in common. Set when this panel opens, so the old ERP keeps its own. */
    private function habits(): void
    {
        // "Saved" and "Undo" come up in the middle at the bottom, clear of the buttons
        Notifications::verticalAlignment(VerticalAlignment::End);
        Notifications::alignment(Alignment::Center);

        // a press beside a pop-up does not throw away what was typed in it
        Action::configureUsing(fn (Action $action) => $action->closeModalByClickingAway(false));

        // "26 Dec 2026", the week from Sunday, "Clear" and "Today" under the days (erp.js)
        DateTimePicker::configureUsing(fn (DateTimePicker $field) => $field
            ->native(false)->defaultDateDisplayFormat('j M Y')->weekStartsOnSunday()->closeOnDateSelection()
            ->placeholder('Choose a date')
            ->extraAlpineAttributes(fn (DateTimePicker $component) => [
                'x-init' => '$nextTick(() => amDate($data, $refs.panel, '.($component->isRequired() ? 'false' : 'true').'))',
            ]));

        Table::configureUsing(fn (Table $table) => $table
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->deferFilters(false)->deferColumnManager(false));
    }
}
