<?php

namespace App\Filament\Resources\ClientRooms;

use App\Filament\Resources\ClientRooms\Pages\CreateClientRoom;
use App\Filament\Resources\ClientRooms\Pages\EditClientRoom;
use App\Filament\Resources\ClientRooms\Pages\ListClientRooms;
use App\Filament\Resources\ClientRooms\RelationManagers\ChangesRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\ChoicesRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\CommentsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\DrawingsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\MaterialsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\MeetingsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\MembersRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\ProgressRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\StagesRelationManager;
use App\Filament\Resources\ClientRooms\Schemas\ClientRoomForm;
use App\Filament\Resources\ClientRooms\Tables\ClientRoomsTable;
use App\Filament\Resources\Projects\RelationManagers\TasksRelationManager;
use App\Models\ClientRoom;
use BackedEnum;
use Filament\Resources\RelationManagers\RelationGroup;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Client rooms: each client's private pages for their project — progress,
 * drawings to approve, finishes to choose, materials and codes, payments and
 * a conversation — behind a secret link and a PIN (see
 * App\Http\Controllers\RoomController).
 */
class ClientRoomResource extends Resource
{
    protected static ?string $model = ClientRoom::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $recordTitleAttribute = 'client_name';

    protected static string|UnitEnum|null $navigationGroup = 'Clients';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Client rooms';

    protected static ?string $modelLabel = 'client room';

    public static function form(Schema $schema): Schema
    {
        return ClientRoomForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClientRoomsTable::configure($table);
    }

    /** The room's side menu: its sections in the client's own order, by the names in their addresses, then what is only the studio's. */
    public static function getRelations(): array
    {
        return [
            'progress' => RelationGroup::make('Progress', [StagesRelationManager::class, ProgressRelationManager::class])->icon(Heroicon::OutlinedCamera),
            'drawings' => DrawingsRelationManager::class,
            'choices' => ChoicesRelationManager::class,
            'changes' => ChangesRelationManager::class,
            'meetings' => MeetingsRelationManager::class,
            'materials' => MaterialsRelationManager::class,
            'documents' => DocumentsRelationManager::class,
            'payments' => PaymentsRelationManager::class,
            'comments' => CommentsRelationManager::class,
            'people' => MembersRelationManager::class,
            'tasks' => TasksRelationManager::class,
        ];
    }

    /** Rooms with something for the studio (ClientRoom::forStudio). */
    public static function getNavigationBadge(): ?string
    {
        $count = ClientRoom::query()->withUnseen()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientRooms::route('/'),
            'create' => CreateClientRoom::route('/create'),
            'edit' => EditClientRoom::route('/{record}/edit'),
        ];
    }
}
