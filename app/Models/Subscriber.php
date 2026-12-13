<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A reader who asked for the journal by e-mail (the footer's sign-up;
 * Clients → Journal readers in the admin).
 */
class Subscriber extends Model
{
    protected $fillable = ['email', 'lang', 'token'];

    protected static function booted(): void
    {
        static::creating(fn (Subscriber $s) => $s->token ??= Str::random(40));
    }

    /** The reader's own page for leaving the list (in every e-mail they get). */
    public function unsubscribeUrl(): string
    {
        return route('journal.unsubscribe', $this->token);
    }
}
