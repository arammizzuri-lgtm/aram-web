<?php

namespace App\Filament\Resources\Greetings\Pages;

use App\Filament\Resources\Greetings\GreetingResource;
use Filament\Resources\Pages\CreateRecord;

class CreateGreeting extends CreateRecord
{
    use \App\Filament\Concerns\WritesLanguages;

    protected static string $resource = GreetingResource::class;
}
