<?php

namespace App\Filament\Resources\ClientRooms\Schemas;

use App\Models\Category;
use App\Models\ClientRoom;
use App\Models\Project;
use App\Support\RoomVisitor;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;

/**
 * A new client room, and the settings of one that exists: whose it is and
 * for which project, what it shows, and how they get in. Everything in the
 * room is added from the room itself (EditClientRoom).
 */
class ClientRoomForm
{
    public static function configure(Schema $schema): Schema
    {
        $all = array_keys(RoomVisitor::SECTIONS);
        $others = fn (?array $state) => array_values(array_diff($all, $state ?? []));

        return $schema->columns(1)->components([
            Section::make('The client')->columns(['default' => 1, 'md' => 2])->schema([
                Select::make('project_id')->label('Project')
                    ->relationship('project', 'name')->searchable()->preload()->required()->columnSpanFull()
                    ->helperText('It can stay unpublished: a private house then never shows on the site, only here.')
                    ->createOptionForm([
                        TextInput::make('name')->label('Name of the project')->required()->maxLength(255),
                        Select::make('category')->options(fn () => Category::options())->required()->native(false),
                    ])
                    ->createOptionModalHeading('A new project, not published on the site')
                    ->createOptionUsing(fn (array $data) => Project::create($data + ['is_published' => false])->getKey()),
                TextInput::make('client_name')->label('Client name')->required()->maxLength(120)->extraInputAttributes(['dir' => 'auto']),
                TextInput::make('client_phone')->label('Phone / WhatsApp')->tel()->maxLength(40)
                    ->helperText('To send them the link, the PIN and the news on WhatsApp.'),
                ToggleButtons::make('lang')->label('Their language')->options(site_langs())->inline()->default('ku')->required()
                    ->helperText('The room opens in it, and your messages are written in it. They can switch.'),
                ToggleButtons::make('currency')->label('Prices in')->options(ClientRoom::CURRENCIES)->inline()->default('USD')->required(),
                Textarea::make('note')->label('Welcome note (optional)')->rows(3)->columnSpanFull()
                    ->placeholder('A few words from you at the top of their room, in their language.')
                    ->extraInputAttributes(['dir' => 'auto']),
                Toggle::make('standard_stages')->label('Start with the standard stages: concept, permit, construction drawings, construction, handover')
                    ->default(true)->dehydrated(false)->visibleOn('create')->columnSpanFull(),
            ]),

            Section::make('What the room shows')->visibleOn('edit')->schema([
                // kept as the ones left out, so a section added to the site later is in every room
                CheckboxList::make('hidden_sections')->hiddenLabel()->options(RoomVisitor::sectionNames())
                    ->formatStateUsing($others)->dehydrateStateUsing($others)
                    ->columns(['default' => 2, 'md' => 4])
                    ->helperText('A section with nothing in it does not show yet, whatever is ticked. The client can always ask for a change and add a document while those two are ticked.'),
                Toggle::make('is_open')->label('The room is open')->helperText('Closed, every link only says to contact the studio. Nothing is deleted.'),
            ]),

            Section::make('How they get in')->visibleOn('edit')->columns(['default' => 1, 'md' => 2])
                ->description('Send the link and the PIN in two separate messages: WhatsApp, at the top, does that.')
                ->schema([
                    TextEntry::make('room_link')->label('Link')->copyable()->icon(Heroicon::OutlinedClipboard)->iconPosition(IconPosition::After)
                        ->state(fn (ClientRoom $record) => $record->url())
                        ->extraAttributes(['style' => 'word-break: break-all']),
                    TextEntry::make('room_pin')->label('PIN')->copyable()->icon(Heroicon::OutlinedClipboard)->iconPosition(IconPosition::After)->size('lg')->weight('bold')
                        ->state(fn (ClientRoom $record) => $record->pin),
                ]),
        ]);
    }
}
