<?php

namespace App\Filament\Concerns;

use Filament\Actions\Action;

/** For a form with texts in three languages: the switch between them, in the bar with Save. */
trait WritesLanguages
{
    protected function getFormActions(): array
    {
        return [Action::make('languages')->view('filament.shell.languages'), ...parent::getFormActions()];
    }

    /** Says that the page has the switch: only then does its form hide a language. */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'am-writes'];
    }
}
