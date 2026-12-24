<?php

use App\Http\Middleware\RecordMissingPage;
use App\Http\Middleware\SecurityHeaders;
use App\Support\SiteAlerts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        // Pages asked for that do not exist, for the admin's Broken links —
        // global, so an address no route answers is counted too.
        $middleware->append(RecordMissingPage::class);

        // The dashboard pings (routes/web.php, /t) carry no CSRF token.
        // Nor does a client's room need one: its address is a secret no other
        // site knows, its cookie is never sent with another site's form
        // (SameSite, RoomController::unlock) — and a page opened in the morning
        // must still take the PIN in the afternoon, when the token has run out.
        $middleware->validateCsrfTokens(except: ['t', 'tp', 'unsubscribe/*', 'room/*', 'ku/room/*', 'ar/room/*']);  // unsubscribe: mail apps' one-click POST has no token

        // The site sits behind Cloudflare, so every request reaches the origin
        // from a Cloudflare IP. Trust those proxies (and only those) so
        // $request->ip() / scheme / host resolve to the real visitor — keeping
        // the contact rate-limit, page-view analytics and HTTPS URL generation
        // correct. Only Cloudflare ranges are trusted, so a direct hit to the
        // origin can't spoof its IP. Refresh from https://www.cloudflare.com/ips/
        $middleware->trustProxies(at: [
            // IPv4
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
            '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
            '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
            '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            // IPv6
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
            '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
        ], headers: Request::HEADER_X_FORWARDED_FOR
            | Request::HEADER_X_FORWARDED_HOST
            | Request::HEADER_X_FORWARDED_PORT
            | Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Whenever the caller asks for JSON, too — the enquiry form does. Without
        // that, a rejected enquiry was answered with a redirect, which fetch
        // followed to the homepage and took for a success: the visitor was
        // told "received" for a message that was never saved.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A server error mails the studio (App\Support\SiteAlerts: the same
        // error at most once in half an hour); it is still logged as before.
        // A page not found, a failed form check and the like are not errors.
        $exceptions->report(fn (Throwable $e) => SiteAlerts::error($e));
    })->create();
