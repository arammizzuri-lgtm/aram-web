<?php

namespace App\Filament\Resources\Projects\RelationManagers;

use App\Filament\Forms\Parts;
use App\Models\ProjectUpdate;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Construction progress, under the project it belongs to: a dated note and
 * a few site photographs per visit. Shown newest first on the project page —
 * or, marked private, only in the project's client rooms.
 */
class UpdatesRelationManager extends RelationManager
{
    protected static string $relationship = 'updates';

    protected static ?string $title = 'Construction progress';

    protected static ?string $modelLabel = 'progress update';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedCamera;

    /** A client room adds its daily progress private; the project, for the public page. */
    protected bool $privateByDefault = false;

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            DatePicker::make('date')->required()->default(now()),
            Parts::languages('title_en', 'Headline', max: 160, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Structure complete to roof level' : null)),
            Parts::languages('note_en', 'Note', 3),
            FileUpload::make('images')->label('Site photographs')
                ->multiple()->image()->reorderable()->appendFiles()
                ->directory('projects/updates')->disk('public')->visibility('public')
                ->panelLayout('grid')->imagePreviewHeight('110')->openable()
                ->maxFiles(12),
            Toggle::make('is_private')->label('Private: only in this project’s client rooms')
                ->default($this->privateByDefault)
                ->helperText('Off, it is on the project’s public page too, while the project is live.')
                ->live(),
            // the build journal (/journal): this update as a post of its own
            Toggle::make('in_journal')->label('Publish in the Journal')
                ->helperText('A post of its own in the journal (/journal). Ask the owner first. Not possible for a private update.')
                ->disabled(fn (callable $get) => (bool) $get('is_private'))
                ->dehydrateStateUsing(fn ($state, callable $get) => (bool) $state && ! $get('is_private')),
        ]);
    }

    /** Who sees an update, in the same words on the project and in its client room. */
    protected static function seenBy(): TextColumn
    {
        return TextColumn::make('seen_by')->label('Who sees it')->badge()
            ->state(fn (ProjectUpdate $r) => match (true) {
                $r->is_waiting => 'Waits for your OK',
                $r->is_private => 'Client room only',
                $r->in_journal => 'Everyone, in the journal too',
                default => 'Everyone',
            })
            ->color(fn (ProjectUpdate $r) => $r->is_waiting ? 'warning' : ($r->is_private ? 'gray' : 'success'));
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title_en')
            ->stackedOnMobile()
            ->defaultSort('date', 'desc')
            ->columns([
                ImageColumn::make('preview')->label('')
                    ->state(fn (ProjectUpdate $r) => $r->imageUrls('sm')[0] ?? null)
                    ->height(44)->extraImgAttributes(['style' => 'width:66px;object-fit:cover'])->extraCellAttributes(['class' => 'am-pic']),
                TextColumn::make('date')->date('j M Y')->sortable(),
                TextColumn::make('title_en')->label('Headline')->placeholder('—')->wrap()
                    ->description(fn (ProjectUpdate $r) => $r->note_en ? \Illuminate\Support\Str::limit($r->note_en, 80) : null),
                TextColumn::make('photos')->label('Photos')
                    ->state(fn (ProjectUpdate $r) => count((array) $r->images)),
                self::seenBy(),
            ])
            ->headerActions([
                CreateAction::make()->label('Post an update')->modalSubmitActionLabel('Post')->createAnother(false)->successNotificationTitle('Posted'),
            ])
            ->recordActions([
                ActionGroup::make([EditAction::make(), DeleteAction::make()]),
            ])
            ->emptyStateHeading('No progress updates yet')
            ->emptyStateDescription('For a project being built: add a dated note and a few site photos after each visit. They appear on the project page, newest first — or, marked private, only in its client rooms.');
    }
}
