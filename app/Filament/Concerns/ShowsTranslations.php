<?php

namespace App\Filament\Concerns;

/** After a save, show what was saved: the languages App\Support\Translator filled in. */
trait ShowsTranslations
{
    protected function afterSave(): void
    {
        $this->fillForm();
    }
}
