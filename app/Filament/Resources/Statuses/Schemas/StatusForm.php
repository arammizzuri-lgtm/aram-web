<?php

namespace App\Filament\Resources\Statuses\Schemas;

use App\Models\Status;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StatusForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('The status')->columnSpanFull()
                ->columns(3)
                ->schema([
                    TextInput::make('name')
                        ->label('Status')
                        ->required()->maxLength(80)
                        ->unique(ignoreRecord: true)
                        // Projects store this exact text, so it is locked once
                        // created (delete + recreate to change it).
                        ->disabledOn('edit')->dehydrated()
                        ->placeholder('Under Construction')
                        ->helperText('Every project of this status keeps it, so it is set once.'),
                    TextInput::make('badge')
                        ->label('Short, for the card')
                        ->maxLength(40)
                        ->placeholder('Concept')
                        ->helperText('Empty: the status itself.'),
                    Select::make('tone')
                        ->label('Colour')
                        ->options(Status::TONES)
                        ->default('done')->required()->native(false),
                ]),
        ]);
    }
}
