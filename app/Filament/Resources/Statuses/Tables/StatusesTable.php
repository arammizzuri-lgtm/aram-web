<?php

namespace App\Filament\Resources\Statuses\Tables;

use App\Models\Project;
use App\Models\Status;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StatusesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'am-no-ticks'])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Status')->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('badge')->label('As it looks')->badge()
                    ->state(fn (Status $record) => $record->badge ?: $record->name)
                    ->color(fn (Status $record) => match ($record->tone) {
                        'done' => 'success',
                        'build' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('tone')->label('Colour')->visibleFrom('md')
                    ->formatStateUsing(fn ($state) => Status::TONES[$state] ?? $state),
                TextColumn::make('projects_count')->label('Projects')->visibleFrom('md')
                    ->state(fn (Status $record) => Project::where('status', $record->name)->count())
                    ->alignEnd(),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
