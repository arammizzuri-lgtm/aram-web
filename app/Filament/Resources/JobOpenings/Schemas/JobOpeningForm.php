<?php

namespace App\Filament\Resources\JobOpenings\Schemas;

use App\Filament\Forms\Parts;
use App\Models\JobOpening;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class JobOpeningForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Parts::sides([
                Section::make('The position')->schema([
                    Parts::languages('title_en', 'Title', max: 160, each: fn ($field, string $lang) => $field->required($lang === 'en')->placeholder($lang === 'en' ? 'Junior Architect' : null)),
                    Parts::languages('location_en', 'Location', max: 160, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Erbil studio' : null)),
                    Parts::languages('summary_en', 'Summary', 3, 'One or two sentences, shown on its card before it is opened.'),
                    Parts::languages('description_en', 'Full description', 12, 'An empty line between paragraphs; lines starting with "-" become a list.', each: fn ($field, string $lang) => $field->placeholder($lang === 'en'
                        ? "What you will do\n\n- Develop concept designs with the team\n- Prepare drawings and models\n\nWhat we look for\n\n- A degree in architecture\n- Revit and Rhino" : null)),
                ]),
            ], [
                Section::make('On the website')->schema([
                    Parts::live('Live on the careers page', 'is_open'),
                    DatePicker::make('closes_at')->label('Applications close')
                        ->helperText('After this day it leaves the careers page by itself. Empty: it stays.'),
                    Select::make('type')->options(array_map(fn ($t) => $t['en'], JobOpening::types()))
                        ->default('full-time')->required()->native(false)->selectablePlaceholder(false),
                ]),
            ]),
        ]);
    }
}
