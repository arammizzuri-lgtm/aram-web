<?php

namespace App\Filament\Resources\Clients\Tables;

use App\Models\Client;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ClientsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'am-no-ticks'])
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('mono_preview')
                    ->label('Logo')
                    ->state(fn (Client $record) => $record->monoUrl() ?? ($record->mark ? 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 36 36" fill="none" color="#F2EFE8">'.$record->mark.'</svg>') : null))
                    ->height(40)
                    ->extraImgAttributes(['style' => 'width:64px;object-fit:contain;background:#221E1A;padding:6px'])
                    ->default(null),
                TextColumn::make('name')
                    ->searchable()->sortable()->weight(FontWeight::SemiBold)
                    ->description(fn (Client $record) => $record->sub_en),
                ImageColumn::make('logo')
                    ->label('As uploaded')
                    ->state(fn (Client $record) => $record->logo ? Client::resolveImage($record->logo) : null)
                    ->height(40)
                    ->extraImgAttributes(['style' => 'width:56px;object-fit:contain'])
                    ->default(null)->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md'),
                TextColumn::make('logo_mono')
                    ->label('Where the logo is from')
                    ->state(fn (Client $record) => $record->logo_mono ? 'Uploaded, in one colour' : ($record->mark ? 'Built-in mark' : 'None'))
                    ->color(fn (Client $record) => $record->logo_mono || $record->mark ? null : 'warning')->visibleFrom('md'),
                ToggleColumn::make('is_published')->label('Live'),
            ])
            ->filters([
                TernaryFilter::make('is_published')->label('On the website')->trueLabel('Live')->falseLabel('Hidden'),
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
