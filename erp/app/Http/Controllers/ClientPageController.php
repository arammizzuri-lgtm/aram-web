<?php

namespace App\Http\Controllers;

use App\Erp\Pages\Client as ClientOfMine;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Quotation;
use App\Services\Customers\ClientDoor;
use App\Services\Customers\ClientPage;
use App\Services\Deals\PaperSheet;
use App\Services\Deals\QuotationWriter;
use App\Support\ItemPhoto;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The private page of a client, /erp/c/{token}.
 *
 * It opens with the link and the PIN (ClientDoor), and the phone is remembered. The owner, signed in,
 * sees it as the client does but only looks. The views get words and never a model, so nothing can
 * show there that was not meant to.
 */
class ClientPageController extends Controller
{
    /** Wrong PINs in a row, how long they hold up, and how long a phone is remembered. */
    private const TRIES = 5;

    private const MINUTES = 15;

    private const DAYS = 90;

    public function page(Request $request, string $token): View
    {
        $client = self::client($token);
        $who = self::who($request, $client);

        if ($who === null) {
            return self::door($request, $client);
        }
        if ($who === 'client') {
            // past the model: looking at it is no change of the client
            Customer::query()->whereKey($client->id)->toBase()->update(['page_seen_at' => now()]);
        }

        return self::show('client.page', $request, $client, [
            ...ClientPage::of($client, self::language($request, $client)),
            'looking' => $who === 'owner' ? ['name' => $client->name, 'url' => ClientOfMine::getUrl(['customer' => $client->id], panel: 'new')] : null,
            'said' => $request->session()->get('said'),
            // the offer they come back from to accept it
            'asked' => $request->integer('yes'),
        ]);
    }

    public function paper(Request $request, string $token, string $kind, int $paper): View|RedirectResponse
    {
        $client = self::client($token);
        $back = redirect()->route('client.page', $token);

        if (self::who($request, $client) === null) {
            return $back;
        }
        $papers = ClientPage::papers($client);

        if (! $papers["{$kind}s"]->contains('id', $paper)) {
            // replaced or withdrawn since, or never theirs: the answer is the same
            return $back->with('said', 'not_valid');
        }
        $open = $kind === 'offer' && ! $papers['offers']->find($paper)->isApproved();

        return view('erp.paper', PaperSheet::of(PaperSheet::find($kind, $paper), photo: fn (?string $path) => ClientPage::photo($client, $path)) + ['bar' => [
            'back' => route('client.page', $token, false),
            'accept' => $open ? route('client.page', [$token, 'yes' => $paper], false).'#offer' : null,
        ]]);
    }

    public function accept(Request $request, string $token, int $offer): RedirectResponse
    {
        $client = self::client($token);
        $back = redirect()->route('client.page', $token);

        if (self::who($request, $client) !== 'client') {
            return $back;
        }

        return $back->with('said', DB::transaction(function () use ($client, $offer): string {
            // one after the other: a second press, or a new offer that is being made just now
            Deal::query()->whereKey(Quotation::query()->whereKey($offer)->value('deal_id'))->update(['updated_at' => now()]);
            $offer = ClientPage::papers($client)['offers']->find($offer);

            if ($offer !== null && ! $offer->isApproved()) {
                app(QuotationWriter::class)->approve($offer, $client->name, 'page');
            }

            return $offer === null ? 'not_valid' : 'accept_done';
        }));
    }

    public function photo(Request $request, string $token, string $size, string $name): StreamedResponse
    {
        $client = self::client($token);
        abort_unless(self::who($request, $client) !== null && ItemPhoto::isOf($client, $name), 404);

        return app(PhotoController::class)($size, $name);
    }

    public function pin(Request $request, string $token): RedirectResponse
    {
        $client = self::client($token);
        $back = redirect()->route('client.page', $token);
        $tries = "client-pin:{$client->id}";

        if (! ClientDoor::isOpen($client)) {
            return $back;
        }
        if (RateLimiter::tooManyAttempts($tries, self::TRIES)) {
            return $back->with('pin', 'pin_many');
        }
        if (! ClientDoor::opensWith($client, $request->string('pin')->toString())) {
            RateLimiter::hit($tries, self::MINUTES * 60);

            return $back->with('pin', 'pin_wrong');
        }
        RateLimiter::clear($tries);

        // SameSite: no form on another site brings it along, so the forms here need no token (bootstrap/app.php)
        return $back->withCookie(cookie(ClientDoor::cookie($client), ClientDoor::key($client), self::DAYS * 24 * 60, sameSite: 'lax'));
    }

    private static function client(string $token): Customer
    {
        return Customer::query()->where('page_token', $token)->firstOrFail();
    }

    /** "owner" only looks, "client" typed the PIN, null stands at the door. */
    private static function who(Request $request, Customer $client): ?string
    {
        return match (true) {
            ! ClientDoor::isOpen($client) => null,
            (bool) $request->user()?->canAccessPanel(Filament::getPanel('new')) => 'owner',
            hash_equals(ClientDoor::key($client), (string) $request->cookie(ClientDoor::cookie($client))) => 'client',
            default => null,
        };
    }

    /** It says nothing about the client: WhatsApp and others look at a link before anybody presses it. */
    private static function door(Request $request, Customer $client): View
    {
        return self::show('client.door', $request, $client, [
            'closed' => ! ClientDoor::isOpen($client),
            'says' => $request->session()->get('pin'),
        ]);
    }

    /** @param  array<string, mixed>  $words */
    private static function show(string $view, Request $request, Customer $client, array $words): View
    {
        $company = Company::current();

        return view($view, $words + [
            'language' => self::language($request, $client),
            'token' => $client->page_token,
            'from' => ['name' => $company->name ?? config('app.name'), 'phone' => $company?->phone],
        ]);
    }

    /** The one they chose on the page, else the one of their papers. */
    private static function language(Request $request, Customer $client): string
    {
        $known = fn (mixed $language): bool => in_array($language, ['en', 'ckb'], true);

        if ($known($chosen = $request->query('l'))) {
            Cookie::queue('client_language', $chosen, 365 * 24 * 60);

            return $chosen;
        }

        return $known($before = $request->cookie('client_language')) ? $before : ($client->document_language === 'ckb' ? 'ckb' : 'en');
    }
}
