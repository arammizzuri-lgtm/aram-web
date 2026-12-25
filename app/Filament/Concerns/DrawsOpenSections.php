<?php

namespace App\Filament\Concerns;

/**
 * For a page whose form is a long list of closed sections (an essay, a landmark, a
 * project): a section's fields are drawn when it is opened, not all of them each time.
 * What is written in a closed one stays in the form, is checked and is saved as ever.
 * The drawing itself: resources/views/filament/forms/sections.blade.php.
 */
trait DrawsOpenSections
{
    /** @var array<string, bool> a section's place in the form => whether it is still closed */
    public array $closedSections = [];

    public function openSection(string $section, string $list): void
    {
        $this->closedSections[$section] = false;
        $this->partiallyRenderSchemaComponent($list);
    }
}
