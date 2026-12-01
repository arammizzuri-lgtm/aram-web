<?php

namespace App\Support;

use App\Models\Essay;
use App\Models\JobOpening;
use App\Models\Landmark;
use App\Models\Partner;
use App\Models\Project;

/**
 * The site's menu: an index of sheets, as in a set of drawings
 * (partials/site-index). Every page's bar carries only the studio's name,
 * the Index button, the languages and Contact; the Index opens the whole
 * site — A-00 Home to A-10 Contact — and, as a sheet of its own, H-01
 * Kurdistan's architectural heritage with a landmark that changes daily.
 */
class SiteMenu
{
    /**
     * The sheets, numbered in order (A-00, A-01, …): a sheet that is switched
     * off (the estimator, partners not shown yet) takes no number.
     *
     * @param  bool  $markHere  whether to mark the page the visitor is on (not on a page that was not found)
     * @return array<int, array{code: string, key: string, label: string, href: string, here: bool}>
     */
    public static function items(bool $markHere = true): array
    {
        $route = $markHere ? preg_replace('/^(ku|ar)\./', '', request()->route()?->getName() ?? '') : '';
        $here = fn (string ...$names) => in_array($route, $names, true);

        $sheets = array_values(array_filter([
            ['home', bival('careers_home'), site_url('/'), $here('home')],
            ['projects', bival('nav_projects'), site_url('/projects'), $here('projects', 'project')],
            ['map', bival('nav_map'), site_url('/map'), $here('map')],
            // About is the architect's own page, not the homepage's section
            ['about', bival('nav_about'), site_url(Architect::PATH), $here('architect')],
            ['services', bival('nav_services'), site_url('/services'), $here('services')],
            ['process', bival('nav_process'), site_url('/process'), $here('process')],
            CostEstimate::enabled() ? ['estimate', bival('est_nav'), site_url('/estimate'), $here('estimate')] : null,
            ['journal', bival('journal_nav'), site_url('/journal'), $here('journal', 'journal.post')],
            Partner::anyPublished() ? ['partners', bival('partners_nav'), site_url('/partners'), $here('partners')] : null,
            ['careers', bival('careers_link'), site_url('/careers'), $here('careers')],
            ['contact', bival('nav_contact'), site_url('/contact'), $here('contact')],
        ]));

        return array_map(fn ($s, $i) => [
            'code' => 'A-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'key' => $s[0], 'label' => $s[1], 'href' => $s[2], 'here' => $s[3],
        ], $sheets, array_keys($sheets));
    }

    /**
     * The pictures on the Index's two large tiles: the first published
     * project's cover for Projects, the architect's portrait for About.
     * Empty when the database cannot be read (the menu never fails a page).
     *
     * @return array<string, array{src: string, srcset?: string}>
     */
    public static function pictures(): array
    {
        return rescue(function () {
            $project = Project::publishedOrdered()->limit(6)->get()->first(fn ($p) => $p->coverImage());

            return array_filter([
                'projects' => $project ? ['src' => $project->coverThumbUrl()] : null,
                'about' => Architect::portrait() ? ['src' => Architect::portrait(), 'srcset' => Architect::portraitSrcset()] : null,
            ]);
        }, [], false);
    }

    /**
     * What the Index's tiles show of their pages: a few project covers, the
     * pinned projects on a map of Erbil, the open positions and the latest
     * essay; and for the rest the studio's figures, its services and steps,
     * a rough rate for the estimator, the hours and the ways to get in touch.
     * Each part empty when there is none (or the database cannot be read:
     * the menu never fails a page).
     *
     * @return array<string, mixed>
     */
    public static function tiles(): array
    {
        $lang = site_lang();
        $projects = rescue(fn () => Project::publishedOrdered()->get(), collect(), false);

        $jobs = rescue(fn () => JobOpening::listed()->limit(3)->get()
            ->map(fn ($j) => ['title' => (string) $j->field('title', $lang), 'place' => $j->field('location', $lang)])->all(), [], false);

        $essay = rescue(fn () => Essay::published()->orderByDesc('date')->orderByDesc('id')->first(), null, false);

        // years of practice: from the earliest year any project names
        $first = $projects->map(fn ($p) => preg_match('/\b(19|20)\d\d\b/', (string) $p->year, $m) ? (int) $m[0] : null)->filter()->min();
        $phone = setting('contact_phone', '+964 (0) 782 445 4414');
        $rate = rescue(fn () => CostEstimate::enabled() ? CostEstimate::levels()['premium'] : null, null, false);

        return [
            'covers' => $projects->map(fn ($p) => $p->coverThumbUrl())->filter()->take(5)->values()->all(),
            'map' => self::map($projects->filter(fn ($p) => $p->lat !== null && $p->lng !== null)->map(fn ($p) => [$p->lat, $p->lng])->all()),
            'jobs' => $jobs,
            'essay' => $essay ? [
                'title' => (string) $essay->tr('title'),
                'summary' => $essay->tr('summary'),
                'img' => $essay->imageUrl('md'),
                'href' => $essay->url(),
            ] : null,
            'figures' => array_filter([
                'years' => $first ? max(1, (int) date('Y') - $first) : null,
                'projects' => $projects->count() ?: null,
                'built' => $projects->filter(fn ($p) => str_starts_with(strtolower((string) $p->status), 'complet'))->count() ?: null,
            ]),
            'services' => array_map(fn ($s) => $s[$lang] ?? $s['en'], Services::all()),
            'steps' => array_map(fn ($n) => bival('process_step'.$n.'_title'), [1, 2, 3, 4]),
            // the middle finish's rate per m² built: a rough range, the estimator gives the real one
            'rate' => $rate ? ['low' => $rate['low'], 'high' => $rate['high']] : null,
            'hours' => self::HOURS,
            'contact' => [
                'wa' => whatsapp_url(bival('wa_text')),
                'tel' => 'tel:'.preg_replace('/[^\d+]/', '', str_replace('(0)', '', $phone)),
                'mail' => 'mailto:'.setting('contact_email_new', 'Info@arammizuri.com'),
                'visit' => site_url('/visit'),
            ],
        ];
    }

    /**
     * The studio's working hours in Erbil, for the Home tile's "open" or
     * "closed": from, to (24-hour), and the days closed (0 = Sunday … 5 = Friday).
     * shortcut: fixed here, not in the admin; move to a setting if the hours change often.
     */
    public const HOURS = ['from' => 9, 'to' => 18, 'closed' => [5]];

    /**
     * A map of Erbil for the Map tile, made of map tiles laid out round the
     * city at zoom 12, with a pin for each project in view. Positions are in
     * pixels from the centre of the laid-out tiles.
     *
     * @param  array<int, array{0: float, 1: float}>  $points  lat, lng
     * @return array{tiles: array<int, array{src: string, x: int, y: int}>, pins: array<int, array{x: int, y: int}>}|null
     */
    public static function map(array $points, float $lat = 36.19, float $lng = 44.01, int $z = 12): ?array
    {
        $key = config('services.carto.basemaps_key');
        if (blank($key)) {
            return null;   // CARTO's tiles need the site's key: without it, no map
        }
        $px = function (float $lat, float $lng) use ($z) {
            $n = 256 * 2 ** $z;
            $s = sin(deg2rad($lat));

            return [($lng + 180) / 360 * $n, (0.5 - log((1 + $s) / (1 - $s)) / (4 * M_PI)) * $n];
        };
        [$cx, $cy] = $px($lat, $lng);
        $tx = (int) floor($cx / 256);
        $ty = (int) floor($cy / 256);

        // 5 × 3 tiles: wide enough for the largest Map tile, at any shape
        $tiles = [];
        foreach (range(-1, 1) as $dy) {
            foreach (range(-2, 2) as $dx) {
                $tiles[] = [
                    'src' => 'https://a.basemaps.cartocdn.com/rastertiles/light_all/'.$z.'/'.($tx + $dx).'/'.($ty + $dy).'@2x.png?key='.urlencode($key),
                    'x' => (int) round(($tx + $dx) * 256 - $cx), 'y' => (int) round(($ty + $dy) * 256 - $cy),
                ];
            }
        }

        $pins = [];
        foreach ($points as [$pLat, $pLng]) {
            [$x, $y] = $px((float) $pLat, (float) $pLng);
            if (abs($x - $cx) < 600 && abs($y - $cy) < 360) {
                $pins[] = ['x' => (int) round($x - $cx), 'y' => (int) round($y - $cy)];
            }
        }

        return ['tiles' => $tiles, 'pins' => $pins];
    }

    /**
     * Sheet H-01, Kurdistan's architectural heritage: its figures and the
     * landmark of the day — one of those with a photograph, a different one
     * each day of the year. Null when no landmark is published (or the
     * database cannot be read: the menu never fails a page).
     *
     * @return array{href: string, here: bool, count: int, unesco: int, years: ?string,
     *               today: ?array{name: string, place: ?string, href: string, img: ?string}}|null
     */
    public static function heritage(bool $markHere = true): ?array
    {
        $landmarks = rescue(fn () => Landmark::publishedOrdered()
            ->get(['id', 'slug', 'sort_order', 'name_en', 'name_ku', 'name_ar', 'place_en', 'place_ku', 'place_ar', 'image', 'unesco', 'year_from']),
            collect(), false);
        if ($landmarks->isEmpty()) {
            return null;
        }
        $route = $markHere ? preg_replace('/^(ku|ar)\./', '', request()->route()?->getName() ?? '') : '';

        // years of building, as the collection page counts them: from the
        // oldest landmark built, not a cave lived in before anyone built
        $oldestBuilt = $landmarks->whereNotNull('year_from')->where('year_from', '>=', -12000)->min('year_from');
        $years = $oldestBuilt !== null ? Landmark::digits(number_format(floor(((int) date('Y') - $oldestBuilt) / 1000) * 1000)).'+' : null;

        $pictured = $landmarks->filter(fn ($l) => filled($l->image))->values();
        $day = (int) date('z');
        $today = $pictured->isNotEmpty() ? $pictured[$day % $pictured->count()] : null;
        // three more for H-01's tile, laid out like prints: the ones after today's, so they change daily too
        $fan = $pictured->count() > 3 ? collect(range(1, 3))->map(fn ($i) => $pictured[($day + $i) % $pictured->count()]->imageUrl('md'))->filter()->all() : [];

        return [
            'href' => site_url(Landmark::PATH),
            'here' => in_array($route, ['heritage', 'landmark'], true),
            'count' => $landmarks->count(),
            'unesco' => $landmarks->where('unesco', true)->count(),
            'years' => $years,
            'fan' => $fan,
            'today' => $today ? [
                'name' => (string) $today->tr('name'),
                'place' => $today->tr('place'),
                'href' => $today->url(),
                'img' => $today->imageUrl('md'),
            ] : null,
        ];
    }
}
