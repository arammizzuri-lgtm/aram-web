<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Models\Category;
use App\Models\Project;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Project Grid — the homepage's Selected Work as visitors see it, arranged by
 * hand.
 *
 * Since the 2026 redesign the homepage lays every project on three rows that
 * drift sideways (home/brand-projects + public/brand.js). A tile's footprint
 * is no longer the project's own: it comes from its place in the row, by the
 * rhythm below, so moving a project is what makes it big or small there.
 * Above the rows sit the category words, the first five categories in use.
 * Dragging a tile rewrites `sort_order`; nothing else is touched. The tile
 * size chosen on a project still shapes its tile on the /projects wall.
 */
class ProjectGrid extends Page
{
    /** Small, Large (2×2) or Wide (2×1) by place in the row — the SIZES list in public/brand.js. */
    public const RHYTHM = ['S', 'S', 'S', 'L', 'S', 'W', 'S', 'S', 'L', 'S', 'S', 'W'];

    protected string $view = 'filament.pages.project-grid';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Portfolio';

    protected static ?int $navigationSort = 2;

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
                'meta' => collect([$project->cityLabel('en'), $project->endYear()])->filter()->implode(' · '),
                'cover' => $project->coverThumbUrl(),
                'position' => $project->coverPosition(),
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
     * Persist a rearranged row.
     *
     * @param  array<int, int|string|array{id: int|string}>  $order  project ids, first tile first
     */
    public function saveLayout(array $order): void
    {
        $ids = collect($order)->map(fn ($t) => (int) (is_array($t) ? ($t['id'] ?? 0) : $t))
            ->filter()->unique()->values()->all();

        if ($ids === []) {
            return;
        }

        // through the base query, so a rearrange never re-runs every project's save hooks
        Project::applyOrder($ids);

        $this->loadGrid();

        Notification::make()->success()
            ->title('Order saved')
            ->body('The homepage rows now run in this order.')
            ->send();
    }
}
