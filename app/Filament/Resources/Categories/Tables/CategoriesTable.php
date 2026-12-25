<?php

namespace App\Filament\Resources\Categories\Tables;

use App\Models\Category;
use App\Models\Project;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'am-no-ticks'])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('English')->searchable()->sortable()->weight(FontWeight::SemiBold),
                TextColumn::make('name_ku')->label('Kurdish')->toggleable(),
                TextColumn::make('name_ar')->label('Arabic')->toggleable()->visibleFrom('md'),
                TextColumn::make('key')->color('gray')->toggleable(isToggledHiddenByDefault: true),
                // Counts every project carrying the category, not just the ones
                // where it happens to be the primary pick.
                TextColumn::make('projects_count')->label('Projects')
                    ->state(fn (Category $record) => Project::whereJsonContains('categories', $record->key)->count())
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
