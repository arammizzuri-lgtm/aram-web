@extends('client.frame')
@use('App\Support\PaperWords')

@section('body')
    <main class="door">
        @if ($closed)
            <h1>{{ PaperWords::get('closed', $language) }}</h1>
        @else
            <h1>{{ PaperWords::get('pin_title', $language) }}</h1>
            <p>{{ PaperWords::get('pin_text', $language) }}</p>
            <form method="post" action="{{ route('client.pin', $token, false) }}">
                {{-- no pattern: a Kurdish keyboard has other digits --}}
                <input name="pin" type="text" inputmode="numeric" maxlength="8" autocomplete="one-time-code" required autofocus dir="ltr"
                    aria-label="{{ PaperWords::get('pin_title', $language) }}" @if ($says) aria-invalid="true" aria-describedby="says" @endif>
                @if ($says)<p id="says" class="door__wrong" role="alert">{{ PaperWords::get($says, $language) }}</p>@endif
                <button class="btn btn--gold">{{ PaperWords::get('pin_open', $language) }}</button>
            </form>
        @endif
    </main>
@endsection
