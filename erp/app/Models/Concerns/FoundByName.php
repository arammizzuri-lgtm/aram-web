<?php

namespace App\Models\Concerns;

use App\Support\Typed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/** Clients and suppliers can be typed. A name is all a new one needs. */
trait FoundByName
{
    /** By a part of a name, or of the phone, however it is spaced and with or without the 0 or +964 in front. */
    public function scopeFoundBy(Builder $query, string $typed): void
    {
        $typed = Str::squish($typed);
        $phone = preg_match('/^\+?[\d\s()-]+$/', $digits = Typed::digits($typed)) ? preg_replace(['/\D/', '/^(00)?964|^0+/'], '', $digits) : '';

        $query->where(fn (Builder $any) => $any->whereAny(self::NAMES, 'like', "%{$typed}%")
            ->when($phone !== '', fn (Builder $any) => $any->orWhereRaw("replace(replace(phone, ' ', ''), '-', '') like ?", ["%{$phone}%"])));
    }

    public static function named(string $name): static
    {
        $name = Str::squish($name);
        $found = static::query()->whereRaw('lower(name) = lower(?)', [$name])->first();

        if ($found !== null) {
            return $found;
        }

        return static::create(['code' => self::freeCode(), 'name' => $name])->fresh();
    }

    /** Back from the deleted ones. With another code when somebody new has theirs: nobody sees it in the new ERP. */
    public function comeBack(): void
    {
        static::query()->where('code', $this->code)->exists() && $this->code = self::freeCode();
        $this->restore();
    }

    private static function freeCode(): string
    {
        $next = (int) static::withTrashed()->max('id');

        do {
            $code = static::CODE.str_pad((string) ++$next, 4, '0', STR_PAD_LEFT);
        } while (static::withTrashed()->where('code', $code)->exists());

        return $code;
    }
}
