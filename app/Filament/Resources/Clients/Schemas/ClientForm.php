<?php

namespace App\Filament\Resources\Clients\Schemas;

use App\Filament\Forms\Parts;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ClientForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Parts::sides([
                Section::make('The client')->schema([
                    TextInput::make('name')->required()->maxLength(120),
                    Parts::languages('sub_en', 'What they do', max: 120, each: fn ($field, string $lang) => $field->placeholder($lang === 'en' ? 'Real Estate' : null)),
                    FileUpload::make('logo')
                        ->label('Logo')
                        ->image()
                        ->acceptedFileTypes(['image/png', 'image/svg+xml', 'image/webp', 'image/jpeg'])
                        ->directory('clients')->disk('public')
                        ->imageEditor()
                        ->helperText('The original, best as a PNG or SVG with a transparent background. The site makes its own one-colour version. Empty: the built-in line drawing.'),
                ]),
            ], [
                Section::make('On the website')->schema([
                    Parts::live()->helperText('Among the clients on the homepage.'),
                ]),
            ]),
        ]);
    }
}
