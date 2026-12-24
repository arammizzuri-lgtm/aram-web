<?php

use App\Http\Controllers\ArchitectController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CareersController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\SubscribeController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\HeritageController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\PartnersController;
use App\Http\Controllers\PhotosController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ProjectPageController;
use App\Http\Controllers\ProjectsController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\SavedController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SketchController;
use App\Http\Controllers\VisitController;
use App\Http\Middleware\PrivatePage;
use App\Http\Middleware\SiteLanguage;
use App\Http\Middleware\TrackPageView;
use App\Support\RoomVisitor;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public routes
|--------------------------------------------------------------------------
| The admin panel lives at its own secret path and is registered separately
| by the Filament panel provider.
|
| Every public page exists twice: in English at its plain address and in
| Kurdish under /ku, so each language can be linked to and found on its own.
*/

$pages = function (string $lang) {
    Route::middleware([SiteLanguage::class.':'.$lang, TrackPageView::class])->group(function () {
        Route::get('/', [PortfolioController::class, 'index'])->name('home');
        // every project on one page, from the homepage's "Projects" heading
        Route::get('/projects', [ProjectsController::class, 'index'])->name('projects');
        Route::get('/projects/{slug}', [ProjectPageController::class, 'show'])
            ->where('slug', '[a-z0-9-]+')
            ->name('project');
        // the architect himself, as a person (App\Support\Architect)
        Route::get('/aram-mizuri', [ArchitectController::class, 'show'])->name('architect');
        // the homepage's map, services, process and contact, each a page of its own (views/sheet)
        foreach (['map', 'services', 'process', 'contact'] as $sheet) {
            Route::get('/'.$sheet, [PortfolioController::class, 'sheet'])->defaults('sheet', $sheet)->name($sheet);
        }
        Route::get('/careers', [CareersController::class, 'index'])->name('careers');
        // the build journal: construction updates published as posts
        Route::get('/journal', [JournalController::class, 'index'])->name('journal');
        Route::get('/journal/feed', [JournalController::class, 'feed'])->name('journal.feed');
        Route::view('/journal/glossary', 'journal.glossary')->name('journal.glossary');
        // Kurdistan's architectural heritage: the map of Greater Kurdistan, and a
        // page per landmark. The Erbil walk it replaced points here.
        Route::get('/kurdistan-heritage', [HeritageController::class, 'index'])->name('heritage');
        Route::get('/kurdistan-heritage/poster', [HeritageController::class, 'poster'])->name('heritage.poster');
        Route::get('/kurdistan-heritage/{slug}', [HeritageController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('landmark');
        Route::get('/erbil-walk', fn () => redirect(site_url('/kurdistan-heritage'), 301));
        // the suppliers and brands the studio builds with
        Route::get('/partners', [PartnersController::class, 'index'])->name('partners');
        // a client's private review page, from a review link (never indexed)
        Route::get('/review/{token}', [ReviewController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('review');
        Route::get('/journal/{slug}', [JournalController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('journal.post');
        // every room from every project, side by side
        Route::get('/photos', [PhotosController::class, 'index'])->name('photos');
        // a visitor's hearted projects, or a list someone shared with them
        Route::get('/saved', [SavedController::class, 'index'])->name('saved');
        // "What will your house cost?"
        Route::get('/estimate', [EstimateController::class, 'index'])->name('estimate');
        // a holiday card with the visitor's name, between the occasion's dates
        Route::get('/card', [CardController::class, 'show'])->name('card');
        // ask for a studio visit, a site visit or a phone call (Clients → Visits)
        Route::get('/visit', [VisitController::class, 'show'])->name('visit');
    });

    // The estimator's live result, as each answer changes — not a page view.
    Route::middleware(SiteLanguage::class.':'.$lang)->group(function () {
        Route::get('/estimate/calc', [EstimateController::class, 'calc'])
            ->middleware('throttle:120,1')->name('estimate.calc');
        // the estimate as one printable sheet, to save as a PDF
        Route::get('/estimate/sheet', [EstimateController::class, 'sheet'])
            ->middleware('throttle:60,1')->name('estimate.sheet');
        Route::post('/visit', [VisitController::class, 'store'])->middleware('throttle:contact')->name('visit.store');
    });
};

$pages('en');
Route::prefix('ku')->name('ku.')->group(fn () => $pages('ku'));
Route::prefix('ar')->name('ar.')->group(fn () => $pages('ar'));

/*
| A client's private room: a secret link and a PIN (RoomController), a page
| for each of its sections. In every language like the rest of the site, but
| never counted in the visitor numbers (its address is the secret) and sent
| as a PrivatePage.
*/
$rooms = function (string $lang) {
    Route::middleware([SiteLanguage::class.':'.$lang, PrivatePage::class])
        ->prefix('room/{token}')->where(['token' => '[A-Za-z0-9]{40}'])
        ->group(function () {
            Route::get('/', [RoomController::class, 'show'])->name('room');
            Route::get('/{section}', [RoomController::class, 'section'])->whereIn('section', array_keys(RoomVisitor::SECTIONS))->name('room.section');
            Route::post('/pin', [RoomController::class, 'unlock'])->middleware('throttle:30,1')->name('room.unlock');
            Route::post('/updates', [RoomController::class, 'postUpdate'])->middleware('throttle:20,1')->name('room.update');
            Route::post('/updates/{update}/remove', [RoomController::class, 'removeUpdate'])->whereNumber('update')
                ->middleware('throttle:20,1')->name('room.update.remove');
            Route::post('/drawings/{drawing}', [RoomController::class, 'decide'])->whereNumber('drawing')
                ->middleware('throttle:30,1')->name('room.decide');
            Route::post('/drawings/{drawing}/pins', [RoomController::class, 'pin'])->whereNumber('drawing')
                ->middleware('throttle:30,1')->name('room.pin');
            Route::post('/updates/{update}/comments', [RoomController::class, 'comment'])->whereNumber('update')
                ->middleware('throttle:30,1')->name('room.comment');
            Route::get('/drawings/{drawing}', [RoomController::class, 'drawing'])->whereNumber('drawing')->name('room.drawing');
            Route::get('/receipts/{payment}', [RoomController::class, 'receipt'])->whereNumber('payment')->name('room.receipt');
            Route::post('/changes', [RoomController::class, 'askChange'])->middleware('throttle:30,1')->name('room.change.ask');
            Route::post('/changes/{change}', [RoomController::class, 'decideChange'])->whereNumber('change')
                ->middleware('throttle:30,1')->name('room.change.decide');
            Route::get('/changes/{change}', [RoomController::class, 'changeFile'])->whereNumber('change')->name('room.change.file');
            Route::post('/choices/{choice}', [RoomController::class, 'choose'])->whereNumber('choice')
                ->middleware('throttle:30,1')->name('room.choose');
            Route::get('/choices/options/{option}', [RoomController::class, 'optionImage'])->whereNumber('option')->name('room.option');
            Route::post('/meetings/{meeting}', [RoomController::class, 'answerMeeting'])->whereNumber('meeting')
                ->middleware('throttle:30,1')->name('room.meeting.answer');
            Route::get('/meetings/{meeting}', [RoomController::class, 'meetingFile'])->whereNumber('meeting')->name('room.meeting.file');
            Route::post('/documents', [RoomController::class, 'uploadDocument'])->middleware('throttle:10,1')->name('room.document.upload');
            Route::post('/documents/{document}/read', [RoomController::class, 'readDocument'])->whereNumber('document')
                ->middleware('throttle:30,1')->name('room.document.read');
            Route::get('/documents/{document}', [RoomController::class, 'documentFile'])->whereNumber('document')->name('room.document.file');
            Route::get('/materials/{material}/image', [RoomController::class, 'materialImage'])->whereNumber('material')->name('room.material.image');
            Route::get('/materials/{material}/file', [RoomController::class, 'materialFile'])->whereNumber('material')->name('room.material.file');
        });
};

$rooms('en');
Route::prefix('ku')->name('ku.')->group(fn () => $rooms('ku'));
Route::prefix('ar')->name('ar.')->group(fn () => $rooms('ar'));

// What a site board's QR code says (BoardController): short, so the code
// reads from across a street; on to the project's page, counted as a board.
Route::get('/b/{id}', [BoardController::class, 'scan'])->whereNumber('id')->name('board');
Route::get('/d/{id}', [BoardController::class, 'scan'])->whereNumber('id')->name('deck');   // …and a presentation's

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');
Route::get('/llms.txt', [SeoController::class, 'llms'])->name('llms');
Route::get('/indexnow-key.txt', fn () => response(\App\Support\IndexNow::key(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']));

// the admin's tasks for a phone's calendar, which cannot log in: the secret in the address is the key (App\Support\TaskCalendar)
Route::get('/calendar/{token}.ics', function (string $token) {
    abort_unless(\App\Support\TaskCalendar::allows($token), 404);

    return response(\App\Support\TaskCalendar::ics(), 200, [
        'Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex',
    ]);
})->middleware('throttle:30,1')->name('tasks.calendar');

Route::post('/contact', [ContactController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');

// the footer's journal sign-up
Route::post('/subscribe', [SubscribeController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('subscribe.store');
// a reader leaving the journal's e-mails (the link in each one; mail apps POST to it for one-click)
Route::get('/unsubscribe/{token}', [SubscribeController::class, 'leave'])->name('journal.unsubscribe');
Route::post('/unsubscribe/{token}', [SubscribeController::class, 'destroy'])->middleware('throttle:contact');

// A sketch drawn for the studio (sketch.js), and the address it is seen at
Route::post('/sketches', [SketchController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('sketch.store');
Route::get('/sketches/{token}', [SketchController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->name('sketch.show');

// what a client sends from their review page (any language)
Route::post('/review/{token}', [ReviewController::class, 'store'])
    ->where('token', '[A-Za-z0-9]{40}')
    ->middleware('throttle:applications')
    ->name('review.store');

// "Become a partner" applications, from /partners (any language)
Route::post('/partners/apply', [PartnersController::class, 'apply'])
    ->middleware('throttle:applications')
    ->name('partners.apply');

// a partner's badge on its own website links here: counted, then on to its panel
Route::get('/p/{partner}', [PartnersController::class, 'badge'])->whereNumber('partner')->name('partners.badge');

// what visitors do with a partner (open, call, WhatsApp…), as for /t below
Route::post('/tp', [PartnersController::class, 'track'])
    ->middleware('throttle:events')
    ->name('partners.track');

Route::post('/careers/apply', [CareersController::class, 'apply'])
    ->middleware('throttle:applications')
    ->name('careers.apply');

// Anonymous pings for the dashboard (navigator.sendBeacon cannot send a CSRF
// header, and a stale cached page must not turn a tap into a 419): exempt
// from CSRF in bootstrap/app.php, rate-limited here.
Route::post('/t', [EventController::class, 'store'])
    ->middleware('throttle:events')
    ->name('event');
