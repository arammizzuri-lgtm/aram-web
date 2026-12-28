<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Company extends Model
{
    protected $fillable = [
        'name', 'legal_name', 'tax_number', 'registration_number', 'address', 'city',
        'country', 'phone', 'email', 'website', 'logo_path', 'stamp_path',
        'base_currency', 'fiscal_year_start_month', 'settings', 'profit_goal',
    ];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'profit_goal' => 'decimal:4',
            'fiscal_year_start_month' => 'integer',
        ];
    }

    /**
     * Memoised for the request only.
     *
     * Deliberately not a persistent cache: serialising an Eloquent model into
     * the cache store and reading it back yields __PHP_Incomplete_Class as soon
     * as the payload outlives the class definition. A single-row lookup once per
     * request costs nothing by comparison.
     */
    private static ?self $current = null;

    protected static function booted(): void
    {
        static::saved(fn () => static::$current = null);
        static::deleted(fn () => static::$current = null);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** v1 runs a single company; this is the seam multi-company will hang off. */
    public static function current(): ?self
    {
        return static::$current ??= static::query()->first();
    }

    /**
     * Who the papers and the clients' pages are from.
     *
     * @return array{name: string, lines: list<string>, phone: ?string}
     */
    public static function sender(): array
    {
        $company = self::current();
        $phone = Str::squish((string) $company?->phone) ?: null;

        return [
            'name' => $company->name ?? config('app.name'),
            'lines' => array_values(array_filter([...array_map(Str::squish(...), explode("\n", (string) $company?->address)), $phone])),
            'phone' => $phone,
        ];
    }

    /** Drop the memo — needed between requests in long-running workers and tests. */
    public static function forgetCurrent(): void
    {
        static::$current = null;
    }
}
