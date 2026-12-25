<?php

namespace App\Filament\Resources\Projects\Tables;

use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Category;
use App\Models\Project;
use App\Models\Status;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\ReplicateAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProjectsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->reorderRecordsTriggerAction(fn (Action $action) => $action->extraAttributes(['style' => 'display:none']))   // its rows are dragged by their handle at any time
            ->defaultSort('sort_order')
            // The studio curates the public order by dragging rows, which only
            // works when every project is on one page — so no pagination.
            ->paginated(false)
            ->columns([
                // Drag handle. Server-rendered so it survives Livewire's
                // re-render after a drop; the dragging itself is wired up in
                // resources/views/filament/tables/projects-drag.blade.php.
                ViewColumn::make('reorder')
                    ->label('')
                    ->view('filament.tables.reorder-handle')
                    ->disabledClick()   // the row's link would open the project on every drag that did not move
                    ->extraCellAttributes(['class' => 'am-reorder-cell'])
                    ->extraHeaderAttributes(['class' => 'am-reorder-cell']),
                ImageColumn::make('cover')
                    ->label('')
                    ->state(fn (Project $record) => $record->coverUrl())
                    ->height(38)
                    // a linked cover comes from another website: only those in view are fetched
                    ->extraImgAttributes(['style' => 'width:52px;object-fit:cover', 'loading' => 'lazy']),
                // Position in the public grid. Hidden by default — the row
                // order already shows it — but handy while reorganising.
                TextColumn::make('sort_order')
                    ->label('Order')
                    ->badge()->color('gray')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                // On a phone: the photo, the name and its place, and Live; a tap opens the rest.
                TextColumn::make('num')->label('No.')->sortable()->toggleable(isToggledHiddenByDefault: true)->visibleFrom('md'),
                TextColumn::make('name')
                    ->searchable()->sortable()->wrap()->weight(FontWeight::SemiBold)
                    ->description(fn (Project $record) => $record->location),
                TextColumn::make('categories')
                    ->label('Categories')
                    ->state(fn (Project $record) => implode(', ', $record->categoryLabels()))
                    ->wrap()->visibleFrom('md'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn ($state) => match (Status::meta()[$state]['tone'] ?? null) {
                        'done' => 'success',
                        'build' => 'warning',
                        default => 'gray',
                    })->visibleFrom('md'),
                TextColumn::make('year')->placeholder('—')->alignEnd()->toggleable()->visibleFrom('xl')
                    ->extraCellAttributes(['style' => 'white-space:nowrap']),
                ToggleColumn::make('is_published')->label('Live'),
            ])
            ->filters([
                // Matches a project that carries any of the selected categories.
                SelectFilter::make('categories')
                    ->label('Category')
                    ->multiple()
                    ->options(fn () => Category::options())
                    ->query(function (Builder $query, array $data) {
                        $keys = array_filter((array) ($data['values'] ?? []));
                        if (! $keys) {
                            return $query;
                        }

                        return $query->where(function (Builder $q) use ($keys) {
                            foreach ($keys as $key) {
                                $q->orWhereJsonContains('categories', $key);
                            }
                        });
                    }),
                TernaryFilter::make('is_published')->label('On the website')->trueLabel('Live')->falseLabel('Hidden'),
                // the dashboard's "To finish on the website" opens the list with this set
                SelectFilter::make('needs')->label('Needs work')
                    ->options(Project::NEEDS)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->needing($data['value']) : $query),
                TrashedFilter::make(),
            ])
            // on a phone the handle, the photo and the name need the room more than the tick boxes
            ->extraAttributes(['class' => 'am-no-ticks'])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    // The project's own public page, for checking it or
                    // copying the link to send someone.
                    Action::make('viewPage')
                        ->label('View page on site')
                        ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                        ->url(fn (Project $record): ?string => $record->hasPage() ? $record->pageUrl() : null, shouldOpenInNewTab: true)
                        ->visible(fn (Project $record): bool => $record->hasPage()),
                    // A poster for the building site's fence, with a QR code to the page.
                    Action::make('siteBoard')
                        ->label('Site board (QR poster)')
                        ->icon(Heroicon::OutlinedQrCode)
                        ->url(fn (Project $record): string => route('filament.studio-aks-panel.project-board', $record), shouldOpenInNewTab: true)
                        ->visible(fn (Project $record): bool => $record->hasPage()),
                    // Jump a project straight to either end of the running
                    // order. Dragging handles the nudges; these are for "put
                    // this one first/last" and still work while filtered.
                    Action::make('moveToTop')
                        ->label('Move to start')
                        ->icon(Heroicon::OutlinedChevronDoubleUp)
                        ->action(function (Project $record) {
                            $record->moveToTop();
                            Notification::make()->success()
                                ->title($record->name.' moved to the start')
                                ->send();
                        }),
                    Action::make('moveToBottom')
                        ->label('Move to end')
                        ->icon(Heroicon::OutlinedChevronDoubleDown)
                        ->action(function (Project $record) {
                            $record->moveToBottom();
                            Notification::make()->success()
                                ->title($record->name.' moved to the end')
                                ->send();
                        }),
                    // A copy to start a similar project from: hidden from the site, at
                    // the end, with its own number and address. The photographs are
                    // shared (their files are never deleted); the voice notes are not,
                    // as a voice note's file goes when its project lets it go.
                    ReplicateAction::make()->modalDescription('It starts hidden, at the end of the list, with the same photographs.')
                        ->excludeAttributes(['num', 'slug', 'voice_en', 'voice_ku', 'deleted_at'])
                        ->hidden(fn (Project $record): bool => $record->trashed())
                        ->beforeReplicaSaved(function (Project $replica) {
                            $replica->name = $replica->name.' (copy)';
                            $replica->is_published = false;
                            $replica->sort_order = (int) Project::withTrashed()->max('sort_order') + 1;
                        })
                        ->successRedirectUrl(fn (Project $replica): string => ProjectResource::getUrl('edit', ['record' => $replica])),
                    DeleteAction::make(),
                    RestoreAction::make(),
                    ForceDeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
