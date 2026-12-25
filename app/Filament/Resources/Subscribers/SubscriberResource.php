<?php

namespace App\Filament\Resources\Subscribers;

use App\Filament\Resources\Subscribers\Pages\ListSubscribers;
use App\Models\Subscriber;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The journal's e-mail readers, from the footer's sign-up. */
class SubscriberResource extends Resource
{
    protected static ?string $model = Subscriber::class;

    protected static ?string $modelLabel = 'reader';

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('email')->label('E-mail')->searchable()->copyable()->weight(FontWeight::SemiBold),
                TextColumn::make('lang')->label('Language')->visibleFrom('md')
                    ->formatStateUsing(fn (string $state) => ['en' => 'English', 'ku' => 'Kurdish', 'ar' => 'Arabic'][$state] ?? $state),
                TextColumn::make('created_at')->label('Signed up')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([ActionGroup::make([DeleteAction::make()])])
            ->toolbarActions([DeleteBulkAction::make()])
            ->emptyStateHeading('No readers yet')
            ->emptyStateDescription('People who sign up on the journal appear here. A new essay can be e-mailed to them from its own page.');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscribers::route('/')];
    }
}
