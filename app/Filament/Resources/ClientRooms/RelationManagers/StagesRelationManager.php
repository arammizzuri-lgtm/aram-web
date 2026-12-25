<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\RoomChange;
use App\Models\RoomStage;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The room's timeline: its stages, from the standard list or the studio's
 * own, each with dates planned and dates it really started and finished,
 * and how far along it is. Changes the client accepts push the planned dates
 * by their extra days. The client sees it on their first page.
 */
class StagesRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'stages';

    protected static ?string $title = 'Timeline';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedCalendarDays;

    protected static ?string $modelLabel = 'stage';

    public static function fields(): array
    {
        return [Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
            TextInput::make('name')->label('Stage')->required()->maxLength(120)
                ->extraInputAttributes(['dir' => 'auto']),
            TextInput::make('percent')->label('How much is done')->integer()->minValue(0)->maxValue(100)->suffix('%')
                ->default(0)->required(),
            DatePicker::make('planned_start')->label('Planned start'),
            DatePicker::make('planned_end')->label('Planned finish')
                ->helperText('Changes the client accepts push both by their extra days.'),
            DatePicker::make('started_on')->label('Actual start'),
            DatePicker::make('finished_on')->label('Actual finish')->helperText('A finished stage counts as 100%.'),
        ])];
    }

    public static function edit(): EditAction
    {
        return EditAction::make()->schema(fn () => self::fields())->mutateDataUsing(self::finished(...));
    }

    private static function finished(array $data): array
    {
        return filled($data['finished_on'] ?? null) ? ['percent' => 100] + $data : $data;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public function table(Table $table): Table
    {
        $room = $this->room();
        $accepted = $room->changes()->where('status', RoomChange::ACCEPTED)->where('extra_days', '>', 0)->get();
        $day = fn ($d) => $d?->format('j M Y');
        $span = fn ($a, $b) => collect([$day($a), $day($b)])->filter()->join(' – ') ?: null;

        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Stage')->extraAttributes(['dir' => 'auto']),
                TextColumn::make('percent')->label('Done')->suffix('%')->badge()
                    ->color(fn (RoomStage $r) => match (true) {
                        $r->isDone() => 'success',
                        $r->pushBy($accepted)->isLate() => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (RoomStage $r) => ! $r->isDone() && $r->pushBy($accepted)->isLate() ? 'Late' : null),
                TextColumn::make('planned')->label('Planned')->placeholder('—')
                    ->state(fn (RoomStage $r) => $span($r->pushBy($accepted)->plannedStart(), $r->plannedEnd()))
                    ->description(fn (RoomStage $r) => $r->pushBy($accepted)->pushEnd ? '+'.$r->pushEnd.' '.str('day')->plural($r->pushEnd).' from accepted changes' : null),
                TextColumn::make('actual')->label('Actual')->placeholder('—')
                    ->extraHeaderAttributes(['class' => 'am-spare'])->extraCellAttributes(['class' => 'am-spare'])
                    ->state(fn (RoomStage $r) => $span($r->started_on, $r->finished_on)),
            ])
            ->headerActions([
                Action::make('standard')->label('Add the standard stages')
                    ->icon(Heroicon::OutlinedQueueList)
                    ->visible(fn () => $room->stages()->doesntExist())
                    ->action(fn () => $room->addStandardStages()),
                CreateAction::make()->label('Add a stage')->color('gray')->modalSubmitActionLabel('Add')
                    ->createAnotherAction(fn (Action $action) => $action->label('Add, then another'))
                    ->mutateDataUsing(fn (array $data) => ['sort_order' => (int) $room->stages()->max('sort_order') + 1] + self::finished($data)),
            ])
            ->recordActions([
                ActionGroup::make([self::edit(), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No timeline yet')
            ->emptyStateDescription('Start from the standard stages: Concept, Permit, Construction drawings, Construction, Handover, in the client\'s language. Rename, add or remove any of them. The client sees how far along each one is.');
    }
}
