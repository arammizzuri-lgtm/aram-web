<?php

namespace App\Filament\Resources\Essays\Tables;

use App\Models\Essay;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class EssaysTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('date', 'desc')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->height(44)->visibleFrom('md')
                    ->extraImgAttributes(['style' => 'width:64px;object-fit:cover', 'loading' => 'lazy']),
                TextColumn::make('title_en')->label('Essay')->searchable()->wrap()->weight(FontWeight::SemiBold)
                    ->description(fn (Essay $r) => $r->title_ku),
                TextColumn::make('date')->label('Date')->date('j M Y')->sortable()->visibleFrom('md'),
                TextColumn::make('sections')->label('Sections')->state(fn (Essay $r) => count($r->sections()))->alignEnd()->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md'),
                TextColumn::make('is_published')->label('Website')->badge()
                    ->state(fn (Essay $r) => $r->is_published ? 'Live' : 'Hidden')
                    ->color(fn (string $state) => $state === 'Live' ? 'success' : 'gray'),
            ])
            ->recordActions([ActionGroup::make([EditAction::make(), DeleteAction::make()])])
            ->emptyStateHeading('No essays yet')
            ->emptyStateDescription('Essays with drawings of their own, like the Citadel houses, are written in code and are not listed here.');
    }
}
