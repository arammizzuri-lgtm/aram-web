<?php

namespace App\Filament\Resources\ClientRooms\Pages;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Models\ClientRoom;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListClientRooms extends ListRecords
{
    protected static string $resource = ClientRoomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('New client room'),
        ];
    }

    public function getTabs(): array
    {
        $count = fn (string $scope) => ClientRoom::query()->{$scope}()->count() ?: null;

        return [
            'all' => Tab::make('All'),
            'you' => Tab::make('Something for you')->badge($count('withUnseen'))->badgeColor('danger')
                ->modifyQueryUsing(fn ($query) => $query->withUnseen()),
            'client' => Tab::make('Waiting for the client')->badge($count('withWaiting'))->badgeColor('gray')
                ->modifyQueryUsing(fn ($query) => $query->withWaiting()),
            'closed' => Tab::make('Closed')->modifyQueryUsing(fn ($query) => $query->where('is_open', false)),
        ];
    }
}
