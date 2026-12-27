<?php

namespace App\Erp;

use Filament\Pages\Page as FilamentPage;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;

/** What every page of the new ERP has in common: its head, and that it follows what a pop-up saved. */
abstract class Page extends FilamentPage
{
    /**
     * The way back, on a page of one thing: the list it is in.
     *
     * @return ?array{label: string, url: string}
     */
    public function back(): ?array
    {
        return null;
    }

    /**
     * What is known of the one thing a page is about, in a line under its name. A press opens the pop-up that changes it.
     *
     * @return ?array{says: array<string>, opens: string, with: array<string, mixed>, title: string}
     */
    protected function facts(): ?array
    {
        return null;
    }

    public function getHeader(): ?View
    {
        ['place' => $place, 'tabs' => $tabs] = Menu::head($this);

        return view('erp.shell.page-head', [
            'title' => $place ?? $this->getHeading(),
            'place' => $place,
            'tabs' => $tabs,
            'back' => $this->back(),
            'facts' => $this->facts(),
            'subheading' => $this->getSubheading(),
            'actions' => $this->getCachedHeaderActions(),
        ]);
    }

    /** A pop-up of Quick saved something: draw the page again with it. */
    #[On('erp-changed')]
    public function changed(): void {}
}
