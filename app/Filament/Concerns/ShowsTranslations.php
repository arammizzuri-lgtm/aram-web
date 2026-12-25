<?php

namespace App\Filament\Concerns;

use App\Support\Translator;

/** After a save, show what was saved: the languages App\Support\Translator filled in, and a page address made from the name. */
trait ShowsTranslations
{
    use WritesLanguages;

    // only those fields: filling the whole form again would close every section that is open
    protected function afterSave(): void
    {
        $this->refreshFormData([...array_merge(...array_map(fn (string $field) => array_values(Translator::columns($field)), $this->record::TRANSLATE)), 'slug']);
    }
}
