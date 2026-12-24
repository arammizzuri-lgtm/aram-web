<?php

namespace App\Filament\Resources\ClientRooms\Tables;

use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ClientRoomsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            // all that the card counts, read once
            ->modifyQueryUsing(fn ($query) => $query->with(['project', 'drawings', 'choices.chosen', 'changes', 'meetings', 'documents', 'stages']))
            ->contentGrid(['md' => 2, 'xl' => 3])
            ->paginated([12, 24, 48])
            ->columns([
                View::make('filament.rooms.card')->components([
                    TextColumn::make('client_name')->searchable(),
                    TextColumn::make('project.name')->searchable(['name', 'name_ku', 'name_ar']),
                ]),
            ])
            ->emptyStateHeading('No client rooms here')
            ->emptyStateDescription('Make one for a client: they follow their project, approve drawings, choose finishes and find every material used, on a private page of their own.');
    }
}
