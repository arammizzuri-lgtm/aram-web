<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Category;
use App\Models\Project;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Project Grid — the homepage's Selected Work as visitors see it, arranged by
 * hand.
 *
 * Since the 2026 redesign the homepage lays every project on three rows that
 * drift sideways (home/brand-projects + public/brand.js). A tile's footprint
 * is the size chosen on the project (Small, Wide, Large), or on Auto, the one
 * its place in the row gives by the rhythm below. Above the rows sit the
 * category words, the first five categories in use. Dragging a tile rewrites
 * `sort_order`, the size buttons `size` (which also shapes the /projects wall);
 * nothing else is touched.
 */
class ProjectGrid extends Page
{
    /** An Auto tile's size by its place in the row: Small, Large (2×2), Wide (2×1) — SIZES in public/brand.js. */
    public const RHYTHM = ['S', 'S', 'S', 'L', 'S', 'W', 'S', 'S', 'L', 'S', 'S', 'W'];

    protected string $view = 'filament.pages.project-grid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Portfolio';

    protected static ?int $navigationSort = 2;

    // the rows want the whole width of the screen
    protected Width|string|null $maxContentWidth = Width::Full;

    protected static ?string $navigationLabel = 'Project grid';

    protected static ?string $title = 'Project Grid';

    protected ?string $subheading = 'The homepage’s Selected Work: three drifting rows, in the order set here.';

    /** @var array<int, array<string, mixed>> tiles the homepage rows show, in order */
    public array $tiles = [];

    /** @var array<int, array<string, mixed>> projects the rows leave out, and why */
    public array $excluded = [];

    /** @var array<int, array<string, mixed>> the category words above the rows */
    public array $words = [];

    public string $categoriesUrl = '';

    public function mount(): void
    {
        $this->categoriesUrl = CategoryResource::getUrl();
        $this->loadGrid();
    }

    /**
     * Split every project into the tiles the homepage draws and the ones it
     * skips — the same rules as home/brand-projects, so what shows here ships.
     */
    private function loadGrid(): void
    {
        $tiles = [];
        $excluded = [];
        $shown = collect();

        $projects = Project::query()->orderBy('sort_order')->orderBy('id')->get();

        foreach ($projects as $project) {
            $reason = match (true) {
                ! $project->is_published => 'Not published',
                (bool) $project->map_only => 'Map-only pin',
                $project->coverThumbUrl() === null => 'No image yet',
                default => null,
            };

            $row = [
                'id' => $project->id,
                'name' => $project->name,
                'num' => $project->num,
                'size' => in_array($project->size, Project::SIZES, true) ? $project->size : 'default',
                'meta' => collect([$project->cityLabel('en'), $project->endYear()])->filter()->implode(' · '),
                'cover' => $project->coverThumbUrl(),
                'position' => $project->coverPosition(),
                'x' => (int) ($project->cover_x ?? 50),
                'y' => (int) ($project->cover_y ?? 50),
                'badge' => $project->statusBadge(),
                'tone' => $project->statusClass(),
                'editUrl' => ProjectResource::getUrl('edit', ['record' => $project]),
            ];

            if ($reason === null) {
                $tiles[] = $row;
                $shown->push($project);
            } else {
                $excluded[] = $row + ['reason' => $reason];
            }
        }

        // The words: "All", then the first five categories that have a tile, each
        // with its newest project underneath (as the homepage bar).
        $newest = fn ($list) => $list->sortByDesc(fn (Project $p) => (int) $p->endYear())->first();
        $used = $shown->flatMap(fn (Project $p) => $p->categoryKeys())->unique();
        $this->words = collect([['All', $shown]])
            ->merge(Category::ordered()->get()->filter(fn ($c) => $used->contains($c->key))->take(5)
                ->map(fn ($c) => [$c->name, $shown->filter(fn (Project $p) => in_array($c->key, $p->categoryKeys(), true))]))
            ->map(fn ($w) => ['label' => $w[0], 'count' => $w[1]->count(),
                'year' => ($p = $newest($w[1])) ? $p->endYear() : null, 'latest' => $p?->name])
            ->values()->all();

        $this->tiles = $tiles;
        $this->excluded = $excluded;
    }

    /**
     * Persist a rearranged row, its tile sizes and how each cover is framed.
     *
     * @param  array<int, array{id: int|string, size?: string, x?: int, y?: int}>  $layout  first tile first
     */
    public function saveLayout(array $layout): void
    {
        $sizes = [];
        foreach ($layout as $tile) {
            $id = (int) ($tile['id'] ?? 0);
            if ($id > 0) {
                // never trust a size posted from the browser
                $sizes[$id] = [
                    'size' => in_array($tile['size'] ?? null, Project::SIZES, true) ? $tile['size'] : 'default',
                    // the cover's focal point, in % (the same one the project form's cover picker sets)
                    'cover_x' => max(0, min(100, (int) ($tile['x'] ?? 50))),
                    'cover_y' => max(0, min(100, (int) ($tile['y'] ?? 50))),
                ];
            }
        }

        if ($sizes === []) {
            return;
        }

        // through the base query, so a rearrange never re-runs every project's save hooks
        Project::applyOrder(array_keys($sizes));
        foreach ($sizes as $id => $values) {
            Project::query()->whereKey($id)->toBase()->update($values);
        }

        $this->loadGrid();

        Notification::make()->success()
            ->title('Grid saved')
            ->body('The homepage rows now run in this order, at these sizes and framings.')
            ->send();
    }
}
