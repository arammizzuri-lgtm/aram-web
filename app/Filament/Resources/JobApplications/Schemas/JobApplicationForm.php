<?php

namespace App\Filament\Resources\JobApplications\Schemas;

use App\Enums\ApplicationStatus;
use App\Filament\Forms\Parts;
use App\Models\JobApplication;
use App\Support\TrafficSource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/** One application: what the applicant sent (read-only), and the studio's follow-up. */
class JobApplicationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Parts::sides([
                Section::make('What they wrote')->schema([
                    TextEntry::make('message')->hiddenLabel()->placeholder('No message')
                        ->formatStateUsing(fn (?string $state): string => nl2br(e((string) $state)))->html()
                        ->extraAttributes(['dir' => 'auto', 'class' => 'am-words']),
                ]),
                Section::make('What they sent')->columns(2)->schema([
                    TextEntry::make('position')->label('Position')
                        ->state(fn (JobApplication $r) => $r->positionLabel()),
                    TextEntry::make('cv_name')->label('CV')
                        ->formatStateUsing(fn (JobApplication $r) => $r->cv_name.' ('.$r->cvSizeLabel().')')
                        ->url(fn (JobApplication $r) => $r->cvExists() ? route('filament.studio-aks-panel.application-cv', $r) : null, true),
                    TextEntry::make('portfolio_url')->label('Portfolio')
                        ->visible(fn (JobApplication $r) => filled($r->portfolio_url))
                        ->url(fn (JobApplication $r) => $r->portfolio_url, true)->limit(60)->columnSpanFull(),
                ]),
            ], [
                Section::make('Who applied')->schema([
                    TextEntry::make('email')->copyable()->url(fn (JobApplication $r) => 'mailto:'.$r->email),
                    TextEntry::make('phone')->copyable()->visible(fn (JobApplication $r) => filled($r->phone)),
                    TextEntry::make('created_at')->label('Received')
                        ->dateTime('j M Y, H:i', 'Asia/Baghdad')->suffix(' (Erbil)'),
                    TextEntry::make('source')->label('Came to the site from')->visible(fn (JobApplication $r) => filled($r->source))
                        ->formatStateUsing(fn (string $state) => TrafficSource::label($state)),
                ]),
                Section::make('Follow-up')
                    ->description('Only the studio sees this.')
                    ->schema([
                        Select::make('status')->options(ApplicationStatus::class)->native(false)->required()
                            ->selectablePlaceholder(false),
                        Textarea::make('notes')->rows(6)->autosize()->placeholder('Interview notes, impressions, next step…'),
                        Toggle::make('is_read')->label('Opened')->helperText('Off, it is new again.'),
                    ]),
            ]),
        ]);
    }
}
