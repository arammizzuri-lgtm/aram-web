<?php

namespace App\Filament\Resources\Categories\Schemas;

use App\Filament\Forms\Parts;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('The category')->columnSpanFull()->schema([
                Parts::languages('name', 'Name', max: 80, each: function ($field, string $lang) {
                    if ($lang !== 'en') {
                        return;
                    }
                    // On create, suggest a key from the name; leave existing keys alone.
                    $field->required()->live(onBlur: true)
                        ->afterStateUpdated(function (string $operation, $state, callable $get, callable $set) {
                            if ($operation === 'create' && blank($get('key'))) {
                                $set('key', Str::slug((string) $state));
                            }
                        });
                }),
                TextInput::make('key')
                    ->label('Key')
                    ->required()->maxLength(60)
                    ->rule('regex:/^[a-z0-9-]+$/')
                    ->unique(ignoreRecord: true)
                    // The key is what every project stores; changing it would
                    // orphan existing projects, so it is locked once created.
                    ->disabledOn('edit')->dehydrated()
                    ->helperText('Small letters, digits and hyphens. Every project of this category keeps it, so it is set once.'),
            ]),
        ]);
    }
}
