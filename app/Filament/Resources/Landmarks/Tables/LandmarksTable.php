<?php

namespace App\Filament\Resources\Landmarks\Tables;

use App\Filament\Resources\Landmarks\LandmarkResource;
use App\Models\Landmark;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class LandmarksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('sort_order')->label('No.')->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md'),
                ImageColumn::make('image')->label('')->disk('public')->height(38)
                    ->extraImgAttributes(['style' => 'width:52px;object-fit:cover', 'loading' => 'lazy']),
                TextColumn::make('name_en')->label('Landmark')->description(fn (Landmark $r) => $r->period_en)->searchable()->wrap()->weight(FontWeight::SemiBold),
                TextColumn::make('region')->label('Part')->visibleFrom('md')->formatStateUsing(fn ($state) => Landmark::REGIONS[$state][0] ?? $state),
                TextColumn::make('era')->label('Age')->formatStateUsing(fn ($state) => Landmark::ERAS[$state][0] ?? $state)->toggleable()->visibleFrom('xl'),
                TextColumn::make('sections')->label('Sections')->state(fn (Landmark $r) => count($r->sections()))->alignEnd()->toggleable(isToggledHiddenByDefault: true)->visibleFrom('lg'),
                TextColumn::make('photos')->label('Photos')->state(fn (Landmark $r) => count($r->images()))->alignEnd()->toggleable()->visibleFrom('xl'),
                IconColumn::make('unesco')->label('UNESCO')->boolean()->toggleable(isToggledHiddenByDefault: true)->visibleFrom('lg'),
                IconColumn::make('pin')->label('On the map')->boolean()->state(fn (Landmark $r) => $r->lat !== null)->toggleable(isToggledHiddenByDefault: true)->visibleFrom('lg'),
                TextColumn::make('is_published')->label('Website')->badge()
                    ->state(fn (Landmark $r) => $r->is_published ? 'Live' : 'Hidden')
                    ->color(fn (string $state) => $state === 'Live' ? 'success' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('region')->label('Part of Kurdistan')->options(Landmark::options(Landmark::REGIONS)),
                SelectFilter::make('era')->label('Age')->options(Landmark::options(Landmark::ERAS)),
                TrashedFilter::make(),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    // a copy to start a new landmark from: unpublished, at the end of the list, its own address
                    ReplicateAction::make()->modalDescription('It starts hidden, at the end of the list.')->excludeAttributes(['slug'])
                        ->beforeReplicaSaved(function (Landmark $replica) {
                            $replica->name_en = $replica->name_en.' (copy)';
                            $replica->is_published = false;
                            $replica->sort_order = (int) Landmark::max('sort_order') + 1;
                        })
                        ->successRedirectUrl(fn (Landmark $replica) => LandmarkResource::getUrl('edit', ['record' => $replica])),
                    DeleteAction::make(),
                    RestoreAction::make(),
                    ForceDeleteAction::make(),
                ]),
            ])
            ->emptyStateHeading('No landmarks yet');
    }
}
