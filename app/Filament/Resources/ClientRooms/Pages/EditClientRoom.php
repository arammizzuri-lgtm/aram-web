<?php

namespace App\Filament\Resources\ClientRooms\Pages;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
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
use App\Models\ClientRoom;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View as ViewContract;
use Livewire\Attributes\On;

/**
 * The studio's side of one client room. The overview says what waits for the
 * studio, each thing answered right there, and what waits for the client;
 * anything new is added from it. Down the side are the room's sections, the
 * same ones and in the same order as the client's own menu, then the
 * conversation, the people, the studio's tasks and the settings.
 */
class EditClientRoom extends EditRecord
{
    protected static string $resource = ClientRoomResource::class;

    /** What the overview adds: its action => the list whose form it opens, and its button. */
    private const ADDS = [
        'addUpdate' => [ProgressRelationManager::class, 'Update'],
        'addDrawings' => [DrawingsRelationManager::class, 'Drawings'],
        'addChoice' => [ChoicesRelationManager::class, 'Choice'],
        'addChange' => [ChangesRelationManager::class, 'Change'],
        'addMeeting' => [MeetingsRelationManager::class, 'Meeting'],
        'addMaterial' => [MaterialsRelationManager::class, 'Material'],
        'addDocument' => [DocumentsRelationManager::class, 'Document'],
        'addPayment' => [PaymentsRelationManager::class, 'Payment'],
        'addPerson' => [MembersRelationManager::class, 'Person'],
    ];

    /** The tab each kind of thing in ClientRoom::forStudio() is in. */
    public const TABS = [
        'update' => 'progress', 'comment' => 'comments', 'drawing' => 'drawings', 'change' => 'changes',
        'choice' => 'choices', 'meeting' => 'meetings', 'document' => 'documents',
    ];

    private function room(): ClientRoom
    {
        /** @var ClientRoom */
        return $this->getRecord();
    }

    /** The lists' own forms, opened from the overview: to add something, or to answer one thing by its id. */
    public function booted(): void
    {
        $room = $this->room();

        foreach (self::ADDS as $name => [$list, $label]) {
            $this->cacheAction($list::add($room)->name($name)->label($label));
        }
        foreach ([
            'reply' => [CommentsRelationManager::answer($room), 'comments'],
            'newVersion' => [DrawingsRelationManager::newVersion($room), 'drawings'],
            'price' => [ChangesRelationManager::edit($room), 'changes'],
            'correct' => [MeetingsRelationManager::edit($room), 'meetings'],
            'stage' => [StagesRelationManager::edit()->modalHeading('The stage'), 'stages'],
        ] as $name => [$action, $of]) {
            $this->cacheAction($action->name($name)->record(fn (array $arguments) => $room->{$of}()->findOrFail($arguments['id'] ?? 0)));
        }
    }

    /** @return list<Action> */
    public function adds(): array
    {
        return array_map(fn (string $name) => $this->getAction($name, isMounting: false), array_keys(self::ADDS));
    }

    /** Whatever an action changed is read again for the page around it. */
    public function callMountedAction(array $arguments = []): mixed
    {
        // not after deleting the room itself
        return tap(parent::callMountedAction($arguments), fn () => $this->record?->exists && $this->refreshRoom());
    }

    #[On('room-changed')]
    public function refreshRoom(): void
    {
        $this->room()->unsetRelations();
        $this->dispatch('refresh-sidebar');
    }

    /** Takes one piece of news off the studio's list, or all of it. */
    public function seen(?string $type = null, ?int $id = null): void
    {
        $this->room()->markSeen($type, $id);
        $this->refreshRoom();
    }

    /** The studio's OK on an update someone in the room posted. */
    public function ok(int $id): void
    {
        ProgressRelationManager::approve($this->room(), $this->room()->memberUpdates()->reorder()->findOrFail($id));
        $this->refreshRoom();
    }

    protected function getHeaderActions(): array
    {
        [$sendLink, $sendPin, $newPin, $newLink] = MembersRelationManager::access('room_invite_text');

        return [
            Action::make('open')->label('See their room')
                ->icon(Heroicon::OutlinedEye)->color('gray')
                ->url(fn (ClientRoom $record) => $record->url(), shouldOpenInNewTab: true),
            ActionGroup::make([
                $sendLink,
                $sendPin,
                Action::make('sendNews')->label('There is something new')
                    ->icon(Heroicon::OutlinedBellAlert)
                    ->url(fn (ClientRoom $record) => $record->whatsappUrl($record->message('room_news_text')), shouldOpenInNewTab: true),
            ])->label('WhatsApp')->icon(Heroicon::OutlinedChatBubbleBottomCenterText)->color('success')->button()
                ->visible(fn () => filled($this->room()->whatsappUrl())),
            ActionGroup::make([
                $newPin,
                $newLink,
                DeleteAction::make()
                    ->modalDescription('The room, its drawings, receipts and conversation are deleted, and nobody can open it any more. The project, its progress updates and its materials stay.'),
            ])->icon(Heroicon::OutlinedEllipsisVertical)->color('gray'),
        ];
    }

    public function getHeader(): ?ViewContract
    {
        return view('filament.rooms.header', ['room' => $this->room()]);
    }

    public function getTitle(): string
    {
        return $this->room()->client_name;
    }

    public function getBreadcrumbs(): array
    {
        return [ClientRoomResource::getUrl() => 'Client rooms', $this->room()->client_name];
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabComponent(): Tab
    {
        return Tab::make('Overview')->icon(Heroicon::OutlinedHome)->schema([View::make('filament.rooms.overview')]);
    }

    /** The side menu: each section with how much in it waits for the studio, and the settings last. */
    public function getRelationManagersContentComponent(): Component
    {
        $count = $this->room()->forStudio()->countBy(fn (array $i) => self::TABS[$i['type']]);
        $menu = parent::getRelationManagersContentComponent();
        $tabs = $menu->getDefaultChildComponents();

        foreach ($tabs as $key => $tab) {
            if ($count->has($key)) {
                $tab->badge($count[$key])->badgeColor('danger');
            }
        }
        $tabs['settings'] = Tab::make('Settings')->icon(Heroicon::OutlinedCog6Tooth)->schema([$this->getFormContentComponent()]);

        return $menu->vertical()->tabs($tabs);
    }

    protected function getFormActions(): array
    {
        return [$this->getSaveFormAction()];
    }
}
