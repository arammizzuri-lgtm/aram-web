<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\ManageSiteContent;
use App\Filament\Pages\PhotoRooms;
use App\Filament\Resources\MissingPages\MissingPageResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\MissingPage;
use App\Models\Project;
use App\Support\SiteText;
use Filament\Widgets\Widget;

/** What the website still lacks, each opening the list of just those. Nobody waits for it, so it stands apart from NeedsAttention. */
class ContentHealth extends Widget
{
    protected string $view = 'filament.widgets.content-health';

    protected static bool $isLazy = false;

    protected function getViewData(): array
    {
        return ['items' => collect([
            ...collect(Project::NEEDS)->map(fn (string $label, string $key) => [
                Project::query()->needing($key)->count(), 'Live projects: '.lcfirst($label),
                ProjectResource::getUrl('index', ['filters' => ['needs' => ['value' => $key]]]),
            ])->values(),
            [PhotoRooms::untaggedCount(), 'Photos without a room', PhotoRooms::getUrl()],
            [MissingPage::query()->fromThisSite()->count(), 'Broken links on your own pages', MissingPageResource::getUrl()],
            [count(SiteText::untranslated()), 'Site texts missing Kurdish or Arabic', ManageSiteContent::getUrl(['missing' => 1])],
        ])->filter(fn (array $i) => $i[0] > 0)->map(fn (array $i) => array_combine(['count', 'label', 'url'], $i))->values()];
    }
}
