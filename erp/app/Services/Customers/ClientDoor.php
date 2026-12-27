<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Support\Typed;
use Illuminate\Support\Str;

/**
 * Who gets in to a client's private page: a link that can't be guessed, and a PIN that is given
 * separately, so that a link somebody sent on shows nothing.
 *
 * A phone that typed the PIN keeps a key made of both. A new PIN is a new key, and so every phone
 * stands at the door again.
 */
final class ClientDoor
{
    /** Switch it on. The link and the PIN are made once, and stay when it is switched off and on again. */
    public static function open(Customer $client): Customer
    {
        return self::save($client, [
            'page_token' => $client->page_token ?? Str::random(40),
            'page_pin' => $client->page_pin ?? self::pin(),
            'page_opened_at' => $client->page_opened_at ?? now(),
        ]);
    }

    public static function close(Customer $client): Customer
    {
        return self::save($client, ['page_opened_at' => null]);
    }

    public static function newPin(Customer $client): Customer
    {
        do {
            $pin = self::pin();
        } while ($pin === $client->page_pin);

        return self::save($client, ['page_pin' => $pin]);
    }

    /** The whole link, to be sent. */
    public static function address(Customer $client): string
    {
        return route('client.page', $client->page_token);
    }

    public static function isOpen(Customer $client): bool
    {
        return $client->page_opened_at !== null;
    }

    /** With the digits of any keyboard, and spaces between them. */
    public static function opensWith(Customer $client, ?string $typed): bool
    {
        return $client->page_pin !== null && hash_equals($client->page_pin, preg_replace('/\D+/', '', Typed::digits((string) $typed)));
    }

    /** What a phone that typed the PIN keeps. */
    public static function key(Customer $client): string
    {
        return hash_hmac('sha256', "{$client->id}|{$client->page_token}|{$client->page_pin}", (string) config('app.key'));
    }

    public static function cookie(Customer $client): string
    {
        return "client_{$client->id}";
    }

    private static function pin(): string
    {
        return str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }

    /** @param  array<string, mixed>  $fields */
    private static function save(Customer $client, array $fields): Customer
    {
        $client->forceFill($fields)->save();

        return $client;
    }
}
