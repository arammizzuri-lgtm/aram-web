<?php

namespace App\Filament\Resources\ClientRooms\Pages;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
use Filament\Resources\Pages\CreateRecord;

class CreateClientRoom extends CreateRecord
{
    protected static string $resource = ClientRoomResource::class;

    protected static bool $canCreateAnother = false;

    protected function afterCreate(): void
    {
        if ($this->data['standard_stages'] ?? false) {
            $this->getRecord()->addStandardStages();
        }
    }

    /** Straight on to the room, to fill it and send its link and PIN. */
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
