<?php

namespace App\Filament\Resources\Projects\Pages;

use App\Filament\Resources\Projects\ProjectResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProject extends CreateRecord
{
    use \App\Filament\Concerns\DrawsOpenSections;
    use \App\Filament\Concerns\WritesLanguages;

    protected static string $resource = ProjectResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ProjectResource::mergeImages($data);
    }
}
