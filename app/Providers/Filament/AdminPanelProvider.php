<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Http\Controllers\ApplicationCvController;
use App\Http\Controllers\DrawingScanController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\RoomFileController;
use App\Http\Controllers\TestimonialPhotoController;
use App\Http\Controllers\PresentationController;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Http\Middleware\RemindOfTasks;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The Aram Mizuri studio admin panel.
 *
 * Mounted at a secret path, dark, and in the 2026 brand: panes of glass over a
 * Night ground, brand gold, Bebas headlines (filament/brand-css), with the
 * flag red and green kept for danger and success. Public registration is intentionally NOT enabled —
 * the only accounts are the admin users created from the CLI.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('studio-aks-panel')
            ->path('studio-aks-panel')          // secret route
            ->login(Login::class)
            ->profile(isSimple: false)
            ->brandName('Aram Mizuri Studio')
            ->favicon(asset('herosun.png'))
            ->font('Montserrat')
            ->defaultThemeMode(ThemeMode::Dark)
            ->darkMode(isForced: true)
            ->colors([
                'primary' => Color::hex('#E8B834'), // brand gold (v1.5)
                'gray' => Color::Stone,             // warm greys, as Walnut and Night
                'danger' => Color::hex('#CE1126'), // Kurdistan red
                'success' => Color::hex('#007A3D'), // Kurdistan green
                'warning' => Color::hex('#C9A000'), // gold (dim)
            ])
            ->sidebarCollapsibleOnDesktop()
            // leaving a form with changes not saved asks first
            ->unsavedChangesAlerts()
            // pages switch without a full reload; a file to download still needs one
            ->spa()
            ->spaUrlExceptions(fn (): array => [
                url('studio-aks-panel/backups/*'),
                url('studio-aks-panel/cv/*'),
                url('studio-aks-panel/presentations/*'),   // the editor is a page of its own
            ])
            // The sidebar in the order the studio's work runs: the portfolio, the
            // people it is for, hiring, how the website reads, and the plumbing.
            ->navigationGroups([
                NavigationGroup::make('Portfolio'),
                NavigationGroup::make('Clients'),
                NavigationGroup::make('Careers'),
                NavigationGroup::make('Website settings'),
                NavigationGroup::make('System')->collapsed(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([])
            // Rows on the Projects list drag directly — see the partial for
            // why Filament's own reorder mode is not used.
            ->renderHook(
                PanelsRenderHook::PAGE_END,
                fn () => view('filament.tables.projects-drag'),
                scopes: ListProjects::class,
            )
            // added to a phone's home screen, the admin opens like an app — on Today, full screen, dark
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => new HtmlString(
                '<link rel="manifest" href="'.route('filament.studio-aks-panel.app-manifest').'">'
                .'<meta name="theme-color" content="#12100E">'
                .'<meta name="apple-mobile-web-app-capable" content="yes">'
                .'<meta name="apple-mobile-web-app-status-bar-style" content="black">'
                .'<meta name="apple-mobile-web-app-title" content="Studio Tasks">'
                .'<link rel="apple-touch-icon" href="'.asset('studio-icon-180.png').'">'
            ))
            // the phone fetches it without logging in; its addresses are relative, so a www/no-www host still matches
            ->routes(fn () => Route::get('app.webmanifest', fn () => response()->json([
                'name' => 'Aram Mizuri Studio',
                'short_name' => 'Studio Tasks',
                'start_url' => 'tasks?show=today',
                'scope' => './',
                'display' => 'standalone',
                'background_color' => '#12100E',
                'theme_color' => '#12100E',
                'icons' => [
                    ['src' => asset('studio-icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png'],
                    ['src' => asset('studio-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ],
            ], 200, ['Content-Type' => 'application/manifest+json']))->name('app-manifest'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            // the bell: a task an hour before it is due, and again when it turns late
            ->databaseNotifications()
            ->authMiddleware([RemindOfTasks::class], isPersistent: true)
            // Private files, behind the panel login: an applicant's CV, a client
            // room's drawings, receipts, change pictures, meeting files, documents and materials, and the database copies on
            // System → Backups.
            ->authenticatedRoutes(function () {
                Route::get('cv/{application}', ApplicationCvController::class)->name('application-cv');
                Route::get('backups/now', [BackupController::class, 'fresh'])->name('backup-fresh');
                Route::get('backups/everything', [BackupController::class, 'everything'])->name('backup-everything');
                Route::get('backups/{name}', [BackupController::class, 'download'])->name('backup-download');
                Route::get('rooms/drawings/{drawing}', [RoomFileController::class, 'drawing'])->name('room-drawing');
                Route::get('rooms/receipts/{payment}', [RoomFileController::class, 'receipt'])->name('room-receipt');
                Route::get('rooms/changes/{change}', [RoomFileController::class, 'change'])->name('room-change');
                Route::get('rooms/meetings/{meeting}', [RoomFileController::class, 'meeting'])->name('room-meeting');
                Route::get('rooms/documents/{document}', [RoomFileController::class, 'document'])->name('room-document');
                Route::get('rooms/materials/{material}/{file}', [RoomFileController::class, 'material'])->whereIn('file', ['image', 'file'])->name('room-material');
                Route::get('testimonials/{testimonial}/photo', TestimonialPhotoController::class)->name('testimonial-photo');
                Route::get('drawings/{drawing}/scan', DrawingScanController::class)->name('drawing-scan');
                Route::get('projects/{project}/board', [BoardController::class, 'poster'])->name('project-board');

                // Project presentations: the editor, its saves and uploads, and the private files.
                Route::controller(PresentationController::class)->prefix('presentations')->name('presentation-')->group(function () {
                    Route::get('brand', 'brand')->name('brand');
                    Route::put('brand', 'saveBrand')->name('brand-save');
                    Route::post('presets', 'storePreset')->name('presets');
                    Route::delete('presets/{preset}', 'destroyPreset')->name('preset');
                    Route::post('assets/chunk', 'chunk')->name('chunk');
                    Route::post('assets/{asset}/previews', 'previews')->name('previews');
                    Route::delete('assets/{asset}', 'destroyAsset')->name('asset');
                    Route::get('files/{hash}/{variant}', 'file')->name('file');
                    Route::get('revisions/{revision}', 'revision')->name('revision');
                    Route::delete('revisions/{revision}', 'destroyRevision')->name('revision-delete');
                    Route::post('revisions/{revision}/copy', 'copyRevision')->name('revision-copy');
                    Route::post('{presentation}/revisions', 'storeRevision')->name('revisions');
                    Route::post('{presentation}/to-room', 'toRoom')->name('to-room');
                    Route::get('qr', 'qr')->name('qr');
                    Route::get('{presentation}/editor', 'editor')->name('editor');
                    Route::put('{presentation}', 'save')->name('save');
                });
            });
    }
}
