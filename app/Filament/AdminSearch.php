<?php

namespace App\Filament;

use App\Filament\Pages\ManageSiteContent;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\GlobalSearch\GlobalSearchResults;
use Filament\GlobalSearch\Providers\DefaultGlobalSearchProvider;
use Filament\Resources\Resource;
use Illuminate\Support\Arr;

/**
 * The search at the top: first the admin's own pages ("backup", "prices"),
 * then the records Filament finds, then the words on the website.
 */
class AdminSearch extends DefaultGlobalSearchProvider
{
    public function getResults(string $query): ?GlobalSearchResults
    {
        $results = GlobalSearchResults::make();

        if ($pages = AdminMenu::find($query)) {
            $results->category('Go to', array_map(fn (array $page) => new GlobalSearchResult(
                $page['label'], $page['url'], $page['place'] === $page['label'] ? [] : ['In' => $page['place']],
            ), $pages));
        }

        $names = [];   // each kind of record under the menu's own name for it
        foreach (Arr::collapse(AdminMenu::groups()) as $place => [, $pages]) {
            foreach ($pages as $class => $label) {
                if (is_subclass_of($class, Resource::class)) {
                    $names[$class::getPluralModelLabel()] = $label === 'All projects' ? $place : $label;
                }
            }
        }
        foreach (parent::getResults($query)->getCategories() as $name => $records) {
            $results->category($names[$name] ?? $name, $records);
        }

        if ($found = count(ManageSiteContent::matches($query))) {
            $results->category('Site content', [new GlobalSearchResult(
                $found === 1 ? 'One text on the website has these words' : "{$found} texts on the website have these words",
                ManageSiteContent::getUrl(['find' => $query]),
            )]);
        }

        return $results;
    }
}
