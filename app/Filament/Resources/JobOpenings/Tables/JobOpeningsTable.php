<?php

namespace App\Filament\Resources\JobOpenings\Tables;

use App\Models\JobOpening;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class JobOpeningsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            // drag to set the order the careers page lists them in
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->modifyQueryUsing(fn ($query) => $query->withCount('applications'))
            ->columns([
                TextColumn::make('title_en')->label('Position')->searchable()->wrap()->weight(FontWeight::SemiBold)
                    ->description(fn (JobOpening $r) => $r->title_ku),
                TextColumn::make('type')->visibleFrom('md')
                    ->formatStateUsing(fn (JobOpening $r) => $r->typeLabel()),
                TextColumn::make('closes_at')->label('Closes')->date('j M Y')->placeholder('—')->visibleFrom('md')
                    ->color(fn (JobOpening $r) => $r->closes_at?->isPast() ? 'danger' : null),
                TextColumn::make('applications_count')->label('Applications')->alignEnd()->visibleFrom('md'),
                ToggleColumn::make('is_open')->label('Live'),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No positions yet')
            ->emptyStateDescription('Add one and it appears on the careers page. With none listed, the page still invites open applications.');
    }
}
