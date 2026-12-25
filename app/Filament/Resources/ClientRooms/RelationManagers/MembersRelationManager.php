<?php

namespace App\Filament\Resources\ClientRooms\RelationManagers;

use App\Models\ClientRoom;
use App\Models\RoomMember;
use App\Support\RoomVisitor;
use App\Support\SiteText;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/**
 * The people in the room besides its client: a site supervisor who posts
 * the updates, an engineer, a relative. Each gets a link and a PIN of their
 * own and sees only the sections chosen here; none of them decides for the
 * client.
 */
class MembersRelationManager extends RelationManager
{
    use Concerns\InRoom;

    protected static string $relationship = 'members';

    protected static ?string $title = 'People';

    protected static string|\BackedEnum|null $icon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'person';

    public static function fields(): array
    {
        return [
            Grid::make(['default' => 1, 'sm' => 2])->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(120)->extraInputAttributes(['dir' => 'auto']),
                TextInput::make('phone')->label('Phone / WhatsApp')->tel()->maxLength(40)
                    ->helperText('To send them their link and PIN.'),
                Select::make('role')->label('Who they are')->native(false)->selectablePlaceholder(false)->required()->default('supervisor')
                    ->options(array_map(fn ($text) => SiteText::in($text, 'en'), RoomMember::ROLES))
                    ->helperText('The client sees it beside their name.'),
                ToggleButtons::make('lang')->label('Their language')->options(site_langs())->inline()->required()->default('ku'),
            ]),
            Toggle::make('can_post')->label('Can post updates with photos')->default(true)->live()->columnSpanFull(),
            Toggle::make('needs_ok')->label('Their updates wait for your OK before the client sees them')
                ->visible(fn (Get $get) => (bool) $get('can_post'))->columnSpanFull(),
            CheckboxList::make('sees')->label('What they see')->options(RoomVisitor::sectionNames())->default(RoomMember::SEES)
                ->required()->columns(['default' => 2, 'sm' => 4])->columnSpanFull()
                ->helperText('They never approve or choose for the client. Prices show only to those who see Payments. Everyone who sees a section reads the comments in it.'),
        ];
    }

    public static function add(ClientRoom $room): CreateAction
    {
        return CreateAction::make()->label('Add a person')->icon(Heroicon::OutlinedUserPlus)
            ->modalHeading('Add a person to the room')->modalSubmitActionLabel('Add')->createAnother(false)
            ->model(RoomMember::class)->relationship(fn () => $room->members())
            ->schema(fn () => self::fields())
            ->successNotification(fn (Notification $notification, RoomMember $record) => $notification
                ->title($record->name.' is in the room')->persistent()
                ->body($record->whatsappUrl()
                    ? 'Send them the link and the PIN, in two messages.'
                    : 'Copy their link and PIN from the list under People. With a phone number, you can send both on WhatsApp.')
                ->actions($record->whatsappUrl() ? [
                    Action::make('sendLink')->label('1. Send the link')->button()->color('success')
                        ->url($record->whatsappUrl($record->message('room_member_invite')), shouldOpenInNewTab: true),
                    Action::make('sendPin')->label('2. Send the PIN')->button()->color('gray')
                        ->url($record->whatsappUrl($record->message('room_pin_msg')), shouldOpenInNewTab: true),
                ] : []));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(self::fields());
    }

    public function table(Table $table): Table
    {
        $names = RoomVisitor::sectionNames();

        return $table
            ->recordTitleAttribute('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->extraAttributes(['dir' => 'auto'])
                    ->description(fn (RoomMember $r) => $r->roleName('en')),
                TextColumn::make('sees')->label('Sees')->wrap()
                    ->state(fn (RoomMember $r) => implode(', ', array_intersect_key($names, array_flip((array) $r->sees))))
                    ->description(fn (RoomMember $r) => ! $r->can_post ? null : ($r->needs_ok ? 'Posts updates, after your OK' : 'Posts updates')),
                TextColumn::make('pin')->label('PIN')->copyable()->copyMessage('PIN copied'),
                TextColumn::make('link')->state('Copy')->icon(Heroicon::OutlinedLink)->color('primary')
                    ->copyable()->copyableState(fn (RoomMember $record) => $record->url())->copyMessage('Link copied'),
                TextColumn::make('last_seen_at')->label('Last opened')->since()->placeholder('Not yet'),
                ToggleColumn::make('is_active')->label('Let in'),
            ])
            ->headerActions([self::add($this->room())])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make(),
                    Action::make('open')->label('See their room')->icon(Heroicon::OutlinedEye)
                        ->url(fn (RoomMember $record) => $record->url(), shouldOpenInNewTab: true),
                    ...self::access('room_member_invite'),
                    DeleteAction::make()->modalDescription('Their link stops working. What they posted and wrote stays, with their name.'),
                ]),
            ])
            ->emptyStateHeading('Only the client is in this room')
            ->emptyStateDescription('Add the site supervisor to post photos and updates from the site, or an engineer or a relative to follow along. Each has a link and a PIN of their own and sees only what you choose.');
    }
}
