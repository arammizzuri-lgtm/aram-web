<?php

namespace App\Erp\Pages;

use App\Erp\Page;
use App\Models\Customer;
use App\Services\Customers\ClientDoor;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;

/** What a client gets, in its frame: a paper or their statement. erp.js ("erpPaper") sends, saves and prints it. */
abstract class Sheet extends Page
{
    protected string $view = 'erp.pages.paper';

    abstract protected function client(): ?Customer;

    /** English or Kurdish was pressed. */
    abstract public function language(string $language): void;

    /** It went out: shared, saved, printed, or on their page with the link copied. */
    abstract public function sent(): void;

    /** @return list<Action> what else can be done with this one */
    protected function more(): array
    {
        return [];
    }

    protected function getHeaderActions(): array
    {
        $out = fn (string $what, ?string $kind = null) => "\$dispatch('erp-paper', ".Js::from([$what, $kind]).')';

        return [
            Action::make('sendPdf')->label('Send PDF')->color('gray')->alpineClickHandler($out('send', 'pdf')),
            Action::make('sendPicture')->label('Send picture')->color('gray')->alpineClickHandler($out('send', 'picture')),
            Action::make('print')->label('Print')->color('gray')->alpineClickHandler($out('print')),
            ActionGroup::make([
                Action::make('savePdf')->label('Save the PDF')->icon(Heroicon::OutlinedArrowDownTray)->alpineClickHandler($out('save', 'pdf').'; close()'),
                Action::make('savePicture')->label('Save the picture')->icon(Heroicon::OutlinedPhoto)->alpineClickHandler($out('save', 'picture').'; close()'),
                Action::make('copyLink')->label('Copy the link to their page')->icon(Heroicon::OutlinedLink)->visible(fn () => $this->link() !== null)->alpineClickHandler($out('link').'; close()'),
                ...$this->more(),
            ])->label('More for this paper')->icon(Heroicon::EllipsisHorizontal)->color('gray')->iconButton()->extraAttributes(['class' => 'am-more']),
        ];
    }

    /** To the client's private page, while it is switched on. */
    protected function link(): ?string
    {
        $client = $this->client();

        return $client !== null && ClientDoor::isOpen($client) ? ClientDoor::address($client) : null;
    }
}
