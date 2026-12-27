<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    protected $fillable = ['code', 'name', 'precision', 'is_active'];

    protected function casts(): array
    {
        return [
            'precision' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** As on the page of an order. */
    public function short(): string
    {
        return ['M2' => 'm²', 'M3' => 'm³', 'CTN' => 'box'][$this->code] ?? mb_strtolower($this->code);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
