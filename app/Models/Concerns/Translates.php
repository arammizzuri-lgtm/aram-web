<?php

namespace App\Models\Concerns;

use App\Support\Translator;

/** A record whose TRANSLATE fields (their English columns) get their empty languages filled on save in the admin. */
trait Translates
{
    protected static function bootTranslates(): void
    {
        static::saving(fn ($record) => Translator::fill($record, static::TRANSLATE));
    }
}
