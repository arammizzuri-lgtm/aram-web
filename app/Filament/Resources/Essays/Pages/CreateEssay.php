<?php

namespace App\Filament\Resources\Essays\Pages;

use App\Filament\Resources\Essays\EssayResource;
use Filament\Resources\Pages\CreateRecord;

class CreateEssay extends CreateRecord
{
    use \App\Filament\Concerns\DrawsOpenSections;
    use \App\Filament\Concerns\WritesLanguages;

    protected static string $resource = EssayResource::class;
}
