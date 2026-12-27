<?php

namespace App\Erp;

use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/** The account's picture: its initials, drawn here. Filament's own asks an outside service for them, with the name in the address. */
class Initials implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $letters = collect(explode(' ', trim(Filament::getNameForDefaultAvatar($record))))->take(2)
            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#3D3832"/>'
            .'<text x="32" y="41" text-anchor="middle" font-family="Montserrat,Arial,sans-serif" font-size="24" font-weight="600" fill="#F2EFE8">'.e($letters).'</text></svg>');
    }
}
