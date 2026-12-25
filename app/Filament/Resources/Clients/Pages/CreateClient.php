<?php

namespace App\Filament\Resources\Clients\Pages;

use App\Filament\Resources\Clients\ClientResource;
use Filament\Resources\Pages\CreateRecord;

class CreateClient extends CreateRecord
{
    use \App\Filament\Concerns\WritesLanguages;

    protected static string $resource = ClientResource::class;
}
