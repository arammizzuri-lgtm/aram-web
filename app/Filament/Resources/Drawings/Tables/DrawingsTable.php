<?php

namespace App\Filament\Resources\Drawings\Tables;

use App\Models\Drawing;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DrawingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title_en')->label('Drawing')->searchable()->wrap()->weight(FontWeight::SemiBold),
                TextColumn::make('base')->label('Corrects')->placeholder('A new drawing')->visibleFrom('md'),
                TextColumn::make('walls')->label('Outlines')->state(fn (Drawing $r) => count($r->data['walls'] ?? []))->alignEnd()->visibleFrom('md'),
                TextColumn::make('is_live')->label('Website')->badge()->placeholder('—')
                    ->state(fn (Drawing $r) => $r->base ? ($r->is_live ? 'Live' : 'Hidden') : null)
                    ->color(fn (string $state) => $state === 'Live' ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Saved')->since()->sortable()->visibleFrom('md'),
            ])
            ->recordActions([ActionGroup::make([EditAction::make(), DeleteAction::make()])])
            ->emptyStateHeading('No drawings yet')
            ->emptyStateDescription('Trace a new plan over a survey, or correct the walls of one of the essays’ drawings.');
    }
}
