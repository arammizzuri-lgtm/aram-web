<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use App\Support\JournalReaders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The footer's journal sign-up, and the page a reader leaves the list from.
 * Signing up twice is not an error: the reader is simply on the list, and is
 * told so either way (the welcome goes out only the first time).
 */
class SubscribeController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        // the field no person sees (as on the contact form): bots fill it in
        if (filled($request->input('website'))) {
            return back()->with('subscribed', true)->withFragment('journal-signup');
        }

        $data = $request->validateWithBag('subscribe', [
            'email' => ['required', 'email', 'max:190'],
            'lang' => ['nullable', Rule::in(['en', 'ku', 'ar'])],
        ]);

        $reader = Subscriber::firstOrCreate(
            ['email' => mb_strtolower(trim($data['email']))],
            ['lang' => $data['lang'] ?? 'en'],
        );
        if ($reader->wasRecentlyCreated) {
            JournalReaders::send($reader);
        }

        return back()->with('subscribed', true)->withFragment('journal-signup');
    }

    /**
     * The link in every e-mail. Opening it only asks: mail scanners open links
     * on their own, and must not take a reader off the list.
     */
    public function leave(string $token): View
    {
        $reader = Subscriber::where('token', $token)->first();

        return view('journal-unsubscribe', ['reader' => $reader, 'lang' => $reader?->lang ?? 'en', 'done' => false]);
    }

    /** The button on that page, and mail apps' own one-click "Unsubscribe". */
    public function destroy(string $token): View
    {
        $reader = Subscriber::where('token', $token)->first();
        $lang = $reader?->lang ?? 'en';
        $reader?->delete();

        return view('journal-unsubscribe', ['reader' => null, 'lang' => $lang, 'done' => true]);
    }
}
