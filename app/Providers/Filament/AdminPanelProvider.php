<?php

namespace App\Providers\Filament;

use App\Filament\AdminMenu;
use App\Filament\AdminSearch;
use App\Filament\Auth\Account;
use App\Filament\Initials;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Http\Controllers\ApplicationCvController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\DrawingScanController;
use App\Http\Controllers\PresentationController;
use App\Http\Controllers\RoomFileController;
use App\Http\Controllers\TestimonialPhotoController;
use App\Http\Middleware\RemindOfTasks;
use App\Models\Category;
use App\Models\Project;
use App\Models\Status;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Enums\ThemeMode;
use Filament\FontProviders\LocalFontProvider;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationBuilder;
use Filament\Notifications\Livewire\Notifications;
use Filament\Pages\BasePage;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The Aram Mizuri studio admin panel.
 *
 * Mounted at a secret path, in the 2026 brand as the website is: plaster and
 * ink, brand gold for the one main thing on a page, Bebas headlines, light or
 * dark (public/admin.css). Public registration is intentionally NOT enabled —
 * the only accounts are the admin users created from the CLI.
 */
class AdminPanelProvider extends PanelProvider
{
    /** What every form and list has in common; a list's own settings come after, so they win. */
    public function boot(): void
    {
        // Save stands at the end of its line, in a bar that stays in view (admin.css, "Saving")
        BasePage::formActionsAlignment(Alignment::End);

        // "Saved" and "Undo" come up in the middle at the bottom: clear of the head's buttons, and of Save at the end of its bar
        Notifications::verticalAlignment(VerticalAlignment::End);
        Notifications::alignment(Alignment::Center);

        // "Name (Kurdish)": the field knows its language (components/admin-field)
        Field::configureUsing(fn (Field $field) => $field->fieldWrapperView('admin-field'));

        FileUpload::configureUsing(fn (FileUpload $upload) => $upload->placeholder('Drop files here, or <span class="filepond--label-action">browse</span>'));

        // one kind of date field: "26 Dec 2026" (the browser's own writes 12/26/2026 or 26/12/2026, as its computer does),
        // the week from Sunday as on the tasks calendar, "Clear" and "Today" under the days (shell/head)
        DateTimePicker::configureUsing(fn (DateTimePicker $field) => $field
            ->native(fn (DateTimePicker $component) => ! $component->hasDate())
            ->defaultDateDisplayFormat('j M Y')->defaultDateTimeDisplayFormat('D j M Y, H:i')
            ->weekStartsOnSunday()->closeOnDateSelection(fn (DateTimePicker $component) => ! $component->hasTime())
            ->placeholder(fn (DateTimePicker $component) => $component->hasDate() ? 'Choose a date' : null)
            ->extraAlpineAttributes(fn (DateTimePicker $component) => $component->hasDate()
                ? ['x-init' => '$nextTick(() => amDate($data, $refs.panel, '.($component->isRequired() ? 'false' : 'true').'))']
                : []));

        // a long list of sections draws only the open ones (App\Filament\Concerns\DrawsOpenSections)
        $list = fn (Builder|Repeater $list) => $list->view('filament.forms.sections')
            ->addBetweenActionLabel('Add here')
            ->cloneAction(fn (Action $action) => $action->icon(Heroicon::OutlinedSquare2Stack))
            ->deleteAction(fn (Action $action) => $action->icon(Heroicon::OutlinedTrash));
        Builder::configureUsing($list);
        Repeater::configureUsing($list);

        Table::configureUsing(fn (Table $table) => $table
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->deferFilters(false)->deferColumnManager(false)   // a choice shows at once
            ->emptyStateIcon(fn () => AdminMenu::icon($table->getLivewire()) ?? Heroicon::OutlinedRectangleStack)
            // words from a tablet up, the icon alone on a phone
            ->filtersTriggerAction(fn (Action $action) => $action->button()->labeledFrom('md')->label('Filter')->size(Size::Medium))
            ->reorderRecordsTriggerAction(fn (Action $action, bool $isReordering) => $isReordering
                ? $action->button()->label('Done')->size(Size::Medium)
                : $action->button()->labeledFrom('md')->label('Change the order')->size(Size::Medium))
            ->columnManagerTriggerAction(fn (Action $action) => $action->label('Choose the columns')));
        TernaryFilter::configureUsing(fn (TernaryFilter $filter) => $filter->placeholder('All'));

        // a dialog is called what the button that opened it says
        CreateAction::configureUsing(fn (CreateAction $action) => $action->modalHeading(fn () => $action->getLabel()));
        DeleteAction::configureUsing(fn (DeleteAction $action) => self::wordDelete($action, function () use ($action) {
            [$kind, $name] = [$action->getModelLabel(), $action->getRecordTitle()];

            return $name === $kind ? "this {$kind}" : "the {$kind} “{$name}”";
        }));
        DeleteBulkAction::configureUsing(fn (DeleteBulkAction $action) => self::wordDelete($action, fn () => 'the ones you ticked'));
        ForceDeleteAction::configureUsing(fn (ForceDeleteAction $action) => $action->modalDescription('It cannot be brought back.'));
        ForceDeleteBulkAction::configureUsing(fn (ForceDeleteBulkAction $action) => $action->modalDescription('They cannot be brought back.'));
        RestoreAction::configureUsing(fn (RestoreAction $action) => $action->modalDescription('It leaves the trash, live or hidden as it was before.'));
        RestoreBulkAction::configureUsing(fn (RestoreBulkAction $action) => $action->modalDescription('They leave the trash, live or hidden as they were before.'));
    }

    /** What is deleted says whether it can come back: projects, landmarks and quotes go to the trash first. */
    private static function wordDelete(DeleteAction|DeleteBulkAction $action, Closure $what): void
    {
        $trash = fn (): bool => in_array(SoftDeletes::class, class_uses_recursive((string) $action->getModel()), true);

        $action->label(fn () => $trash() ? 'Move to trash' : 'Delete')
            ->modalHeading(fn () => $trash() ? 'Move '.$what().' to the trash?' : 'Delete '.$what().'?')
            ->modalDescription(function () use ($action, $trash) {
                $record = $action instanceof DeleteAction ? $action->getRecord() : null;
                $used = match (true) {
                    $record instanceof Category => Project::whereJsonContains('categories', $record->key)->count(),
                    $record instanceof Status => Project::where('status', $record->name)->count(),
                    default => 0,
                };

                return match (true) {
                    $used > 0 => ($used === 1 ? 'One project uses it: give it' : "{$used} projects use it: give them").' another one first.',
                    $trash() => 'It leaves the website. To bring it back: Filter, then Trash.',
                    default => 'It is gone for good.',
                };
            })
            ->modalSubmitActionLabel(fn () => $trash() ? 'Move to trash' : 'Delete')
            ->successNotificationTitle(fn () => $trash() ? 'Moved to the trash' : 'Deleted');
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('studio-aks-panel')
            ->path('studio-aks-panel')          // secret route
            ->login()
            ->profile(Account::class, isSimple: false)
            ->brandName('Aram Mizuri Studio')
            ->brandLogo(fn () => asset('images/brand/lockup-en-ink.webp'))
            ->darkModeBrandLogo(fn () => asset('images/brand/lockup-en-plaster.webp'))
            ->brandLogoHeight('1.6rem')
            ->defaultAvatarProvider(Initials::class)
            ->favicon(asset('herosun.png'))
            ->font('Montserrat', url: asset('fonts/brand-fonts.css'), provider: LocalFontProvider::class)
            // light as the website is, with the dark choice in the account menu; the rest of the look is public/admin.css
            ->defaultThemeMode(ThemeMode::Light)
            ->colors([
                // the brand's gold; its dark shades are the gold text (v1.5), which reads on white
                'primary' => [50 => '#FDF8E9', 100 => '#FAEFCB', 200 => '#F5E09B', 300 => '#EFCD68', 400 => '#E8B834', 500 => '#D4A220', 600 => '#8A6212', 700 => '#7A5610', 800 => '#5F430C', 900 => '#493409', 950 => '#2B1E05'],
                // plaster to ink
                'gray' => [50 => '#FAF8F5', 100 => '#F3F0EA', 200 => '#E7E2D9', 300 => '#D5CEC2', 400 => '#A0988B', 500 => '#6E675E', 600 => '#565048', 700 => '#3D3832', 800 => '#2E2A25', 900 => '#211E1A', 950 => '#161311'],
                'danger' => Color::hex('#CE1126'), // Kurdistan red
                'success' => Color::hex('#2F7D4A'),
                'warning' => Color::hex('#C77A12'),
                'info' => Color::hex('#2F6690'),
            ])
            ->maxContentWidth(Width::ScreenTwoExtraLarge)
            ->sidebarWidth('15rem')
            ->collapsedSidebarWidth('4.25rem')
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
            // the sidebar, the tabs in each section and the search's pages: App\Filament\AdminMenu
            ->navigation(fn (NavigationBuilder $builder) => $builder->groups(AdminMenu::navigation()))
            ->globalSearch(AdminSearch::class)
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->globalSearchFieldSuffix('Ctrl K')
            ->userMenuItems([
                // on a phone the top bar has no room for it
                Action::make('website')->label('Open the website')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn () => url('/'))->openUrlInNewTab()->extraAttributes(['class' => 'am-phone-only']),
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
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.shell.head'))
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn () => view('filament.shell.tools'))
            ->renderHook(PanelsRenderHook::LAYOUT_END, fn () => view('filament.shell.phone-bar'))
            // the phone fetches it without logging in; its addresses are relative, so a www/no-www host still matches
            ->routes(fn () => Route::get('app.webmanifest', fn () => response()->json([
                'name' => 'Aram Mizuri Studio',
                'short_name' => 'Studio Tasks',
                'start_url' => 'tasks?show=today',
                'scope' => './',
                'display' => 'standalone',
                'background_color' => '#F4F1EB',
                'theme_color' => '#F4F1EB',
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
            // Settings → Backups.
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
