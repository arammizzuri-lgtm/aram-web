<?php

namespace App\Filament\Resources\Greetings\Schemas;

use App\Filament\Forms\Parts;
use App\Models\Project;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class GreetingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Parts::sides([
                Section::make('The card')
                    ->description('The visitor adds their own name and picks one of the photographs.')
                    ->schema([
                        TextInput::make('name')->label('Occasion')->required()->maxLength(80)->placeholder('Newroz')
                            ->helperText('Only you see this.'),
                        Parts::languages('title_en', 'Greeting', max: 60, each: fn ($field, string $lang) => $field->required($lang === 'en')
                            ->placeholder(['en' => 'Happy Newroz', 'ku' => 'نەورۆزتان پیرۆز بێت'][$lang] ?? null)),
                        Parts::languages('text_en', 'Line under it', 2, max: 160),
                        Select::make('project_id')->label('Photographs from')
                            ->options(fn () => Project::publishedOrdered()->get()->filter(fn (Project $p) => $p->hasPage())->pluck('name', 'id')->all())
                            ->searchable()->native(false)->placeholder('The covers of your first projects'),
                    ]),
            ], [
                Section::make('On the website')
                    ->description('Between these dates the homepage offers the card, and /card makes it.')
                    ->schema([
                        Parts::live(),
                        DatePicker::make('starts_on')->label('From'),
                        // a yearly card may run over New Year's Eve, so "until" can be the earlier date
                        DatePicker::make('ends_on')->label('Until'),
                        Toggle::make('yearly')->label('The same dates every year')->default(false)
                            ->helperText('The Eids move: give them this year’s dates, and leave this off.'),
                    ]),
            ]),
        ]);
    }
}
