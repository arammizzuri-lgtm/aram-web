<?php

namespace App\Filament\Resources\Landmarks\Pages;

use App\Filament\Resources\Landmarks\LandmarkResource;
use Filament\Resources\Pages\CreateRecord;

class CreateLandmark extends CreateRecord
{
    use \App\Filament\Concerns\DrawsOpenSections;
    use \App\Filament\Concerns\WritesLanguages;

    protected static string $resource = LandmarkResource::class;
}
