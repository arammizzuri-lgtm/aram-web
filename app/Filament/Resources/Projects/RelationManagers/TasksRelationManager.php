<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Filament\Pages\Tasks;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** The studio's tasks for one project — or one client room (both have tasks()); the same tasks as on the Tasks board. */
class TasksRelationManager extends RelationManager
{
    protected static string $relationship = 'tasks';

    protected static ?string $title = 'Tasks';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedClipboardDocumentCheck;

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->tasks()->open()->count() ?: null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(Tasks::fields(links: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->defaultSort('due_at')
            ->columns([
                TextColumn::make('title')->wrap(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => Task::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['doing' => 'warning', 'done' => 'success'][$state] ?? 'gray'),
                TextColumn::make('due_at')->label('Due')->dateTime('D j M, H:i', Task::TZ)->sortable()
                    ->description(fn (Task $r) => $r->timeLeft())->color(fn (Task $r) => $r->urgency()),
                // what the work took, against what was thought: for pricing the next one
                TextColumn::make('estimate_minutes')->label('Estimate')->placeholder('—')
                    ->formatStateUsing(fn (int $state) => Task::hm($state))
                    ->summarize(Sum::make()->label('Estimated')->formatStateUsing(fn ($state) => Task::hm((int) $state))),
                TextColumn::make('spent_minutes')->label('Time spent')->placeholder('—')
                    ->state(fn (Task $record) => $record->spent() ? Task::hm($record->spent()) : null)
                    ->color(fn (Task $record) => $record->isOverEstimate() ? 'danger' : null)
                    ->summarize(Sum::make()->label('Spent')->formatStateUsing(fn ($state) => Task::hm((int) $state))),
            ])
            ->headerActions([
                CreateAction::make()->label('Add a task')->modalSubmitActionLabel('Add')
                    ->createAnotherAction(fn (Action $action) => $action->label('Add, then another'))
                    // the next one starts at the same time: refilled by Filament, its default would be moved by the time zone twice
                    ->preserveFormDataWhenCreatingAnother(fn (array $data) => ['due_at' => Carbon::parse($data['due_at'], Task::TZ)]),
                Action::make('board')->label('Open the board')->color('gray')->url(Tasks::getUrl()),
            ])
            ->recordActions([ActionGroup::make([EditAction::make(), DeleteAction::make()])]);
    }
}
