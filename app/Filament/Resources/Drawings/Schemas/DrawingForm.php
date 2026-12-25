<?php

namespace App\Filament\Resources\Drawings\Schemas;

use App\Filament\Forms\Components\DrawingTracer;
use App\Filament\Forms\Parts;
use App\Models\Drawing;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * A drawing: its name, what it corrects (or nothing, for a new one), the survey's scan to trace over
 * (kept private: never on the site, only behind the admin login), and the tracer.
 */
class DrawingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('The drawing')->columns(2)->columnSpanFull()->schema([
                Parts::languages('title_en', 'Name', max: 200, each: fn ($field, string $lang) => $field->required($lang === 'en')),
                Select::make('base')->label('Corrects')->native(false)->searchable()->placeholder('Nothing: a new drawing')
                    ->options(fn () => collect(Drawing::options())->filter(fn ($v, $k) => str_starts_with($k, 'code:'))
                        ->mapWithKeys(fn ($v, $k) => [Str::after($k, 'code:') => $v])->all())
                    ->helperText('One of the essays’ drawings, to trace its walls again. Empty: a new plan.')
                    ->live()->disabledOn('edit')->dehydrated(fn (string $operation) => $operation === 'create'),
                Parts::live('Live on the essay', 'is_live')->default(false)->inline(false)
                    ->helperText('Your walls replace the original’s. Its doors, windows and room names stay.')
                    ->visible(fn (Get $get) => filled($get('base'))),
                FileUpload::make('scan')->label('Survey scan')
                    ->disk(Drawing::DISK)->directory('drawing-scans')->visibility('private')
                    ->image()->maxSize(30 * 1024)->previewable(false)->downloadable(false)->openable(false)
                    ->helperText('A picture of the survey to trace over. It is private, never on the site. Save after changing it.')
                    ->columnSpanFull(),
            ]),
            Section::make('Tracer')->columnSpanFull()
                ->description('Trace over the scan. “Save changes” keeps it.')
                ->hiddenOn('create')
                ->schema([DrawingTracer::make('data')->hiddenLabel()]),
        ]);
    }
}
