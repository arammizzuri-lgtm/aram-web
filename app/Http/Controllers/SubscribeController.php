<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The footer's journal sign-up. Signing up twice is not an error: the
 * reader is simply on the list, and is told so either way.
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

        Subscriber::firstOrCreate(
            ['email' => mb_strtolower(trim($data['email']))],
            ['lang' => $data['lang'] ?? 'en'],
        );

        return back()->with('subscribed', true)->withFragment('journal-signup');
    }
}
