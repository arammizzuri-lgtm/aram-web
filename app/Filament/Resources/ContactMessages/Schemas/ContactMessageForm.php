<?php

namespace App\Filament\Resources\ContactMessages\Schemas;

use App\Enums\LeadStatus;
use App\Filament\Forms\Parts;
use App\Models\ContactMessage;
use App\Support\TrafficSource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * One enquiry: what the visitor wrote (read-only — it is their record, not
 * ours to edit) and, beside it, the studio's follow-up.
 */
class ContactMessageForm
{
    /** What they wrote first, then what they told about the project; beside it who they are and where it stands. */
    public static function configure(Schema $schema): Schema
    {
        // only what they gave is shown
        $entry = fn (string $column) => TextEntry::make($column)->visible(fn (ContactMessage $r) => filled($r->{$column}));

        return $schema->components([
            Parts::sides([
                Section::make('What they wrote')->schema([
                    // line breaks kept, everything else escaped
                    TextEntry::make('message')->hiddenLabel()->placeholder('No message')
                        ->formatStateUsing(fn (?string $state): string => nl2br(e((string) $state)))->html()
                        ->extraAttributes(['dir' => 'auto', 'class' => 'am-words']),
                    // the sketch they drew, on its paper; it opens full size
                    TextEntry::make('sketch')->label('Their sketch')
                        ->visible(fn (ContactMessage $r) => $r->sketch !== null)
                        ->state(fn (ContactMessage $r) => $r->sketch
                            ? '<a href="'.e($r->sketch->url()).'" target="_blank" rel="noopener"><img class="am-sketch" src="'.e($r->sketch->url()).'" alt="Their sketch"></a>'
                            : null)
                        ->html(),
                ]),
                Section::make('Their project')->columns(['default' => 2, 'md' => 3])
                    ->visible(fn (ContactMessage $r) => collect($r->only(['project_type', 'city', 'plot_area', 'budget', 'timeline', 'project_id', 'estimate', 'saved_projects']))->filter()->isNotEmpty())
                    ->schema([
                        $entry('project_type')->label('Type')
                            ->formatStateUsing(fn (ContactMessage $r) => $r->typeLabel()),
                        $entry('city'),
                        $entry('plot_area')->label('Plot area')
                            ->formatStateUsing(fn (ContactMessage $r) => $r->plotLabel()),
                        $entry('budget')
                            ->formatStateUsing(fn (ContactMessage $r) => $r->budgetLabel()),
                        $entry('timeline')->label('When')
                            ->formatStateUsing(fn (ContactMessage $r) => $r->timelineLabel()),
                        TextEntry::make('project.name')->label('Was looking at')
                            ->visible(fn (ContactMessage $r) => $r->project !== null)
                            ->url(fn (ContactMessage $r) => $r->project?->hasPage() ? $r->project->pageUrl($r->lang ?? 'en') : null, true),
                        TextEntry::make('estimate')->label('Their estimate')
                            ->visible(fn (ContactMessage $r) => filled($r->estimateLabel()))
                            ->state(fn (ContactMessage $r) => $r->estimateLabel()
                                ? '<b>'.e($r->estimateLabel()).'</b><br>'.e(\App\Support\CostEstimate::summary($r->estimate))
                                : null)
                            ->html()->columnSpanFull(),
                        TextEntry::make('saved_projects')->label('Had saved')
                            ->visible(fn (ContactMessage $r) => $r->savedProjects()->isNotEmpty())
                            ->state(fn (ContactMessage $r) => $r->savedProjects()
                                ->map(fn ($p) => $p->hasPage()
                                    ? '<a href="'.e($p->pageUrl($r->lang ?? 'en')).'" target="_blank" rel="noopener">'.e($p->name).'</a>'
                                    : e($p->name))
                                ->implode(', ') ?: null)
                            ->html()->columnSpanFull(),
                    ]),
            ], [
                Section::make('Who wrote')->schema([
                    $entry('phone')->copyable()->url(fn (ContactMessage $r) => $r->telUrl()),
                    $entry('email')->copyable()->url(fn (ContactMessage $r) => 'mailto:'.$r->email),
                    TextEntry::make('created_at')->label('Received')
                        ->dateTime('j M Y, H:i', 'Asia/Baghdad')->suffix(' (Erbil)'),
                    $entry('lang')->label('Wrote in')
                        ->formatStateUsing(fn (string $state) => ['en' => 'English', 'ku' => 'Kurdish', 'ar' => 'Arabic'][$state] ?? $state),
                    $entry('source')->label('Came to the site from')
                        ->formatStateUsing(fn (string $state) => TrafficSource::label($state)),
                ]),
                Section::make('Follow-up')
                    ->description('Only the studio sees this.')
                    ->schema([
                        Select::make('status')->options(LeadStatus::class)->native(false)->required()
                            ->selectablePlaceholder(false),
                        Textarea::make('notes')->rows(6)->autosize()
                            ->placeholder('Calls, meetings, what was agreed, when to follow up…'),
                        Toggle::make('is_read')->label('Opened')->helperText('Off, it is new again.'),
                    ]),
            ]),
        ]);
    }
}
