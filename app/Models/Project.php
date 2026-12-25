<?php

namespace App\Models;

use App\Support\Embed;
use App\Support\ProjectImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Project
 *
 * One architecture project shown on the public portfolio. List columns
 * (materials / related / imgs) are stored as JSON and cast to arrays so the
 * front-end receives the same shape it had when PROJECT_DATA was hard-coded.
 */
class Project extends Model
{
    use Concerns\Translates;

    /** Texts whose empty Kurdish/Arabic (or English) are translated on save in the admin (App\Support\Translator). */
    public const TRANSLATE = ['name', 'typology', 'location', 'desc', 'narrative'];

    use SoftDeletes;   // deleted goes to the trash first (the "Trashed" filter of Projects)

    /**
     * Tile footprints on the public bento grid, which flows into three rows:
     * default = 1x1, wide = two columns, large = two columns by two rows.
     */
    /** a tile's size; 'default' = Auto (the homepage rows pick by place, 1×1 on /projects) */
    public const SIZES = ['default', 'small', 'wide', 'large'];

    /**
     * What more a project's page can be built from, below its story: chapters
     * of text, a statement, figures, a drawing or diagram — and "photos",
     * which says how many of the project's photographs fall at that point.
     */
    public const BLOCKS = ['text', 'quote', 'figures', 'photos', 'image'];

    protected $fillable = [
        'num', 'name', 'slug', 'name_ku', 'name_ar', 'typology_ku', 'typology_ar', 'location_ku', 'location_ar', 'desc_ar', 'narrative_ar', 'category', 'categories', 'status', 'size', 'area', 'typology',
        'location', 'neighbourhood', 'city', 'country', 'lat', 'lng', 'year',
        'desc', 'desc_ku', 'narrative', 'narrative_ku', 'materials',
        'related', 'imgs', 'cover', 'cover_x', 'cover_y',
        'compare_before', 'compare_after', 'media',
        'sort_order', 'is_published', 'map_only', 'on_home',
        'callouts', 'photo_rooms', 'voice_en', 'voice_ku', 'sections',
    ];

    /** Focal point defaults to the centre of the cover image. */
    protected $attributes = [
        'cover_x' => 50,
        'cover_y' => 50,
    ];

    protected $casts = [
        'categories' => 'array',
        'materials' => 'array',
        'related' => 'array',
        'imgs' => 'array',
        'media' => 'array',
        'callouts' => 'array',
        'photo_rooms' => 'array',
        'sections' => 'array',
        'is_published' => 'boolean',
        'map_only' => 'boolean',
        'on_home' => 'boolean',
        'sort_order' => 'integer',
        'lat' => 'float',
        'lng' => 'float',
        'cover_x' => 'integer',
        'cover_y' => 'integer',
    ];

    protected static function booted(): void
    {
        // A new project takes the next display number in upload order, so the
        // numbering runs 01, 02, 03… without anyone having to keep track. This
        // sits on the model rather than in the admin form so a project created
        // by a seeder or a console command is numbered too. Typing a number in
        // the admin still wins — this only fills a blank.
        static::creating(function (Project $p) {
            if (blank($p->num)) {
                $p->num = static::nextNum();
            }
        });

        // Keep the display `location` string composed from the structured parts.
        static::saving(function (Project $p) {
            // The slug is the project's public address. It is made once, from
            // the name, and then left alone — renaming a project must not break
            // the links already sent around. Typing one in the admin wins.
            $base = Str::slug((string) $p->slug) ?: static::slugCandidate((string) $p->name, (string) $p->num);
            $p->slug = static::uniqueSlug($base, $p->getKey());

            $composed = collect([$p->neighbourhood, $p->city, $p->country])
                ->filter(fn ($v) => filled($v))->implode(', ');
            if ($composed !== '') {
                $p->location = $composed;
            }

            // A form that never opened the cover picker sends these as null,
            // which would override the column default and break the insert.
            $p->cover_x ??= 50;
            $p->cover_y ??= 50;

            // Keep the category list and the primary `category` key in step:
            // the list is authoritative, its first entry is the primary.
            $keys = collect((array) $p->categories)
                ->map(fn ($k) => (string) $k)->filter()->unique()->values();
            if ($keys->isEmpty() && filled($p->category)) {
                $keys = collect([(string) $p->category]);
            }
            $p->categories = $keys->all();
            if ($keys->isNotEmpty()) {
                $p->category = $keys->first();
            }

            // Notes and rooms belong to photographs still on the project: a
            // photo taken off takes its notes and its room with it.
            $imgs = array_map('strval', (array) $p->imgs);
            $p->callouts = collect((array) $p->callouts)
                ->filter(fn ($n) => is_array($n) && in_array((string) ($n['img'] ?? ''), $imgs, true)
                    && (filled($n['en'] ?? null) || filled($n['ku'] ?? null)))
                ->map(fn ($n) => [
                    'img' => (string) $n['img'],
                    'x' => round(max(0, min(100, (float) ($n['x'] ?? 50))), 2),
                    'y' => round(max(0, min(100, (float) ($n['y'] ?? 50))), 2),
                    'en' => trim((string) ($n['en'] ?? '')),
                    'ku' => trim((string) ($n['ku'] ?? '')),
                ])->values()->all() ?: null;
            $p->photo_rooms = collect((array) $p->photo_rooms)
                ->filter(fn ($room, $img) => in_array((string) $img, $imgs, true) && \App\Support\Rooms::valid($room))
                ->all() ?: null;
        });

        // a voice note replaced or taken off: its file goes with it
        static::updated(function (Project $p) {
            foreach (['voice_en', 'voice_ku'] as $field) {
                $old = $p->getOriginal($field);
                if ($p->wasChanged($field) && $old) {
                    Storage::disk('public')->delete($old);
                }
            }
        });
        static::forceDeleted(function (Project $p) {
            Storage::disk('public')->delete(array_filter([$p->voice_en, $p->voice_ku]));
        });

        // Keep a light WebP thumbnail for every uploaded image so the grid
        // never has to download the multi-MB originals.
        static::saved(fn (Project $p) => $p->generateThumbnails());
        static::saved(fn (Project $p) => $p->hasPage()
            ? \App\Support\IndexNow::ping(array_map($p->pageUrl(...), ['en', 'ku', 'ar'])) : null);
    }

    /**
     * The display number a project created right now would take: one past the
     * highest already in use. Compared numerically, so "09" and "9" count as
     * the same, and anything non-numeric is read as 0 rather than blocking the
     * sequence. Done in PHP because `num` is a string column and the cast
     * needed to sort it in SQL differs between SQLite and MySQL.
     */
    public static function nextNum(): string
    {
        $highest = static::withTrashed()->pluck('num')
            ->map(fn ($n) => (int) preg_replace('/\D+/', '', (string) $n))
            ->max() ?? 0;

        return static::formatNum($highest + 1);
    }

    /** Display numbers are two-digit: 1 becomes "01", 100 stays "100". */
    public static function formatNum(int $n): string
    {
        return str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    }

    /**
     * The slug a project's name would take before any clash is resolved:
     * "Mountain Villa — Shaqlawa" -> "mountain-villa-shaqlawa". A name with
     * nothing that transliterates falls back to its display number.
     */
    public static function slugCandidate(string $name, string $num = ''): string
    {
        return Str::slug($name) ?: rtrim('project-'.Str::slug($num), '-');
    }

    /** $base, or $base-2, $base-3… — whichever no other project holds yet. */
    public static function uniqueSlug(string $base, $ignoreId = null): string
    {
        $taken = static::withTrashed()
            ->where(fn ($q) => $q->where('slug', $base)->orWhere('slug', 'like', $base.'-%'))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->pluck('slug')->all();

        $slug = $base;
        for ($n = 2; in_array($slug, $taken, true); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    /**
     * Whether the project has a public page of its own. The same projects the
     * homepage overlay can open: published, not map-only, with a photo to show.
     */
    public function hasPage(): bool
    {
        return $this->is_published && ! $this->trashed() && ! $this->map_only && filled($this->slug) && $this->coverImage() !== null;
    }

    /**
     * One of the project's texts in a language (default: the page's) —
     * name, desc, narrative, typology or location: the Kurdish or Arabic
     * where it was written (the fields that have one), else the English.
     */
    public function tr(string $field, ?string $lang = null): ?string
    {
        $lang ??= site_lang();
        $en = $this->{$field};
        $ku = in_array($field, ['name', 'desc', 'narrative', 'typology', 'location'], true) ? $this->{$field.'_ku'} : null;

        return bi_record($lang, $en, $ku, $this->{$field.'_ar'} ?? null);
    }

    /** Absolute URL of the project's page, in English, Kurdish or Arabic. */
    public function pageUrl(string $lang = 'en'): string
    {
        return site_url('/projects/'.$this->slug, $lang);
    }

    /** The partners & suppliers who worked on it ("Made with" on its page). */
    public function partners(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Partner::class);
    }

    /** Clients' words about this project (shown on its page). */
    public function testimonials(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Testimonial::class);
    }

    /** Construction progress, newest first — the private updates included. */
    /** The studio's tasks for this project, its rooms' included (admin → Tasks). */
    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function updates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProjectUpdate::class)->orderByDesc('date')->orderByDesc('id');
    }

    /** The progress the public site shows: everything not marked private. */
    public function publicUpdates(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->updates()->where('is_private', false);
    }

    /** What it was built and finished with: the paint, the wood, the sockets, their codes (shown in its client rooms; not `materials`, the words on its public page). */
    public function materialsUsed(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProjectMaterial::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Its clients' private rooms. */
    public function rooms(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ClientRoom::class);
    }

    /**
     * The render and the photograph of the same view, at display size — or
     * null unless both are set.
     *
     * @return array{before: string, after: string}|null
     */
    public function compareUrls(): ?array
    {
        if (blank($this->compare_before) || blank($this->compare_after)) {
            return null;
        }

        return [
            'before' => self::variantUrlOf($this->compare_before, 'lg'),
            'after' => self::variantUrlOf($this->compare_after, 'lg'),
        ];
    }

    /**
     * Film and 360° tours, each with its player address and caption — only
     * the links App\Support\Embed recognises; anything else is left out.
     *
     * @return array<int, array{provider: string, kind: string, id: string, embed: string, thumb: ?string, caption_en: ?string, caption_ku: ?string}>
     */
    public function mediaItems(): array
    {
        return collect((array) $this->media)
            ->map(fn ($row) => ($e = Embed::parse($row['url'] ?? null))
                ? $e + ['caption_en' => $row['caption_en'] ?? null, 'caption_ku' => $row['caption_ku'] ?? null]
                : null)
            ->filter()->values()->all();
    }

    /** Only published projects, in display order — used by the public site. */
    public function scopePublishedOrdered($query)
    {
        return $query->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /** What a live project can still lack — the list's "Needs work" filter and the dashboard. */
    public const NEEDS = [
        'translation' => 'Missing Kurdish or Arabic',
        'photos' => 'No photographs (so no page)',
        'pin' => 'Not on the map',
    ];

    /** Live projects that lack one of NEEDS. */
    public function scopeNeeding($query, string $what)
    {
        $blank = fn ($q, string ...$cols) => $q->where(function ($q) use ($cols) {
            foreach ($cols as $col) {
                $q->orWhereNull($col)->orWhere($col, '');
            }
        });
        $query->where('is_published', true);

        return match ($what) {
            // the name, and the description where the English has one
            'translation' => $query->where('map_only', false)->where(fn ($q) => $blank($q, 'name_ku', 'name_ar')
                ->orWhere(fn ($q) => $q->whereNotNull('desc')->where('desc', '!=', '')->where(fn ($q) => $blank($q, 'desc_ku', 'desc_ar')))),
            'photos' => $query->where('map_only', false)->where(fn ($q) => $q->whereNull('imgs')->orWhereJsonLength('imgs', 0)),
            'pin' => $query->where(fn ($q) => $q->whereNull('lat')->orWhereNull('lng')),
            default => $query,
        };
    }

    /** Send this project to the front of the public grid. */
    public function moveToTop(): void
    {
        $this->moveToEdge(toTop: true);
    }

    /** Send this project to the end of the public grid. */
    public function moveToBottom(): void
    {
        $this->moveToEdge(toTop: false);
    }

    /** Pull this project to one end of the display order. */
    private function moveToEdge(bool $toTop): void
    {
        $others = static::orderedIds()
            ->reject(fn ($id) => $id === (int) $this->getKey())
            ->values();

        $ids = $toTop
            ? $others->prepend((int) $this->getKey())
            : $others->push((int) $this->getKey());

        static::applyOrder($ids->all());

        $this->refresh();
    }

    /** Every project id in current display order. */
    private static function orderedIds(): \Illuminate\Support\Collection
    {
        return static::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id);
    }

    /**
     * Persist an explicit display order.
     *
     * The given ids are numbered first, in the order supplied; every project
     * left out keeps its relative order behind them, so rearranging the
     * visible grid never disturbs the projects hidden from it (unpublished,
     * map-only, or still without a photo).
     *
     * `sort_order` is unsigned, so positions are rewritten as a clean 1..N run
     * rather than nudged up and down — that also tidies away any gaps or
     * duplicate positions left behind by earlier edits. The writes go through
     * the base query on purpose: a reorder must not re-run the save hooks
     * (thumbnail generation, location composition) for every project.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public static function applyOrder(array $orderedIds): void
    {
        DB::transaction(function () use ($orderedIds) {
            $ids = collect($orderedIds)->map(fn ($id) => (int) $id)->unique()->values();
            $rest = static::orderedIds()->reject(fn ($id) => $ids->contains($id));

            foreach ($ids->concat($rest)->values() as $position => $id) {
                static::query()->whereKey($id)->toBase()->update(['sort_order' => $position + 1]);
            }
        });
    }

    /** True for a stored upload (a bare disk path, not an external URL). */
    private static function isUpload(?string $img): bool
    {
        return is_string($img) && $img !== ''
            && ! preg_match('#^(https?:)?//#', $img)
            && ! str_starts_with($img, '/');
    }

    /**
     * Relative disk path of one derivative of an upload
     * (projects/<size>/<name>.webp), or null for anything we can't resize —
     * external URLs and absolute paths aren't ours to process.
     */
    public static function variantRel(?string $img, string $size): ?string
    {
        if (! self::isUpload($img) || ! isset(ProjectImage::SIZES[$size])) {
            return null;
        }

        return 'projects/'.$size.'/'.pathinfo($img, PATHINFO_FILENAME).'.webp';
    }

    /** Relative disk path of an upload's grid thumbnail, or null. */
    public static function thumbRel(?string $img): ?string
    {
        return self::variantRel($img, 'thumb');
    }

    /** Build any missing derivatives for this project's uploaded images. */
    public function generateThumbnails(): void
    {
        self::buildVariants([...(array) $this->imgs, $this->compare_before, $this->compare_after, ...array_column(array_column($this->sections(), 'data'), 'image')]);

        // After the variants, so the card can be cut from the fresh large derivative.
        $this->generateSocialImage();
    }

    /**
     * Build any missing derivatives for a list of uploads — a project's
     * photos, its render/built pair, a progress update's site photos.
     * External URLs and files not on disk are skipped.
     *
     * @param  iterable<int, ?string>  $imgs
     */
    public static function buildVariants(iterable $imgs): void
    {
        $disk = Storage::disk('public');
        foreach ($imgs as $img) {
            if (! self::isUpload($img) || ! $disk->exists($img)) {
                continue;
            }
            // Collect every size still missing, then build them all from a
            // single decode of the original — decoding is the slow part.
            $targets = [];
            foreach (ProjectImage::SIZES as $size => [$max, $quality]) {
                $rel = self::variantRel($img, $size);
                if ($rel === null || $disk->exists($rel)) {
                    continue;
                }
                $targets[] = [$disk->path($rel), $max, $quality];
            }

            if ($targets !== []) {
                ProjectImage::derivatives($disk->path($img), $targets);
            }
        }
    }

    /** The uploads themselves and every copy made of them, off the disk. */
    public static function deleteImages(iterable $imgs): void
    {
        foreach ($imgs as $img) {
            if (self::isUpload($img)) {
                Storage::disk('public')->delete(array_filter([$img, ...array_map(fn ($size) => self::variantRel($img, $size), array_keys(ProjectImage::SIZES))]));
            }
        }
    }

    /**
     * Public URL of one derivative, falling back to the original when that
     * derivative hasn't been generated yet — a missing file then degrades to a
     * slow-but-correct image rather than a broken one.
     */
    public function variantUrl(?string $img, string $size): ?string
    {
        return self::variantUrlOf($img, $size);
    }

    /** variantUrl() for an image that is not one of a project's own photos. */
    public static function variantUrlOf(?string $img, string $size): ?string
    {
        $rel = self::variantRel($img, $size);
        if ($rel !== null && Storage::disk('public')->exists($rel)) {
            return self::resolveImage($rel);
        }

        return self::resolveImage($img);
    }

    /**
     * A picture's width over its height, so the page can lay it out uncropped
     * before it has loaded. Read from the file's header; a picture linked
     * from elsewhere, whose size is not known here, is taken as 3:2.
     */
    public static function ratioOf(?string $img): float
    {
        $disk = Storage::disk('public');
        foreach ([self::variantRel($img, 'thumb'), self::isUpload($img) ? $img : null] as $rel) {
            if ($rel && $disk->exists($rel) && ($size = @getimagesize($disk->path($rel))) && $size[1] > 0) {
                return round($size[0] / $size[1], 3);
            }
        }

        return 1.5;
    }

    /**
     * The page's extra sections in order, each ['type' => …, 'data' => […]],
     * only the kinds the page knows (BLOCKS).
     *
     * @return array<int, array{type: string, data: array}>
     */
    public function sections(): array
    {
        $out = [];
        foreach ((array) $this->sections as $block) {
            if (in_array($block['type'] ?? null, self::BLOCKS, true)) {
                $out[] = ['type' => $block['type'], 'data' => (array) ($block['data'] ?? [])];
            }
        }

        return $out;
    }

    /** Grid/preview URL for one image — the small thumbnail when we have one. */
    public function thumbUrl(?string $img): ?string
    {
        return $this->variantUrl($img, 'thumb');
    }

    /**
     * Every category key on the project, primary first. Falls back to the
     * single `category` column for rows saved before the list existed.
     *
     * @return array<int, string>
     */
    public function categoryKeys(): array
    {
        $keys = collect((array) $this->categories)->filter()->values();

        return $keys->isNotEmpty()
            ? $keys->all()
            : array_values(array_filter([$this->category]));
    }

    /** Human label for one category key ("mixed-use" -> "Mixed-Use"). */
    public static function categoryKeyLabel(?string $key): string
    {
        return Category::map()[$key]
            ?? Str::title(str_replace('-', ' ', (string) $key));
    }

    /** Label of the primary category — the one shown where space allows one. */
    public function categoryLabel(): string
    {
        return self::categoryKeyLabel($this->category);
    }

    /**
     * Labels of every category, primary first.
     *
     * @return array<int, string>
     */
    public function categoryLabels(): array
    {
        return array_map(fn ($k) => self::categoryKeyLabel($k), $this->categoryKeys());
    }

    /**
     * City name — the structured field, falling back to the location string —
     * in English, or on an Arabic page by the name Arabic gives it ("Soran,
     * Erbil" → "سوران، أربيل"). A place not in the list keeps its own name.
     */
    public function cityLabel(?string $lang = null): string
    {
        $city = $this->city ?: trim(explode(',', (string) $this->location)[0] ?? '');
        $places = match ($lang ?? site_lang()) { 'ar' => self::ARABIC_PLACES, 'ku' => self::KURDISH_PLACES, default => null };
        if (! $places || $city === '') {
            return $city;
        }

        return collect(explode(',', $city))
            ->map(fn ($part) => $places[mb_strtolower(trim($part))] ?? trim($part))
            ->implode('، ');
    }

    /** Places the studio works in, as Kurdish (Sorani) names them (for cityLabel). */
    private const KURDISH_PLACES = [
        'erbil' => 'هەولێر', 'hawler' => 'هەولێر', 'soran' => 'سۆران', 'mergasur' => 'مێرگەسۆر',
        'massif' => 'مەسیف', 'shaqlawa' => 'شەقڵاوە', 'koya' => 'کۆیە', 'ranya' => 'ڕانیە',
        'dohuk' => 'دهۆک', 'duhok' => 'دهۆک', 'zakho' => 'زاخۆ', 'amadiyah' => 'ئامێدی', 'akre' => 'ئاکرێ',
        'sulaymaniyah' => 'سلێمانی', 'sulaimani' => 'سلێمانی', 'halabja' => 'هەڵەبجە',
        'kirkuk' => 'کەرکووک', 'baghdad' => 'بەغدا', 'mosul' => 'مووسڵ', 'basra' => 'بەسرە',
        'kurdistan' => 'کوردستان', 'kurdistan region' => 'هەرێمی کوردستان', 'iraq' => 'عێراق',
        'madrid' => 'مەدرید', 'spain' => 'ئیسپانیا', 'diyarbakır' => 'ئامەد', 'diyarbakir' => 'ئامەد',
        'erbil old city' => 'هەولێری کۆن', 'erbil city centre' => 'ناوەندی هەولێر', 'sinjar' => 'شەنگال',
        'afrin' => 'عەفرین', 'kobani' => 'کۆبانێ', 'kermanshah' => 'کرماشان', 'qamishli' => 'قامیشلۆ',
    ];

    /** Places the studio works in, as Arabic names them (for cityLabel). */
    private const ARABIC_PLACES = [
        'erbil' => 'أربيل', 'hawler' => 'أربيل', 'soran' => 'سوران', 'mergasur' => 'ميركه سور',
        'massif' => 'مصيف', 'shaqlawa' => 'شقلاوة', 'koya' => 'كويه', 'ranya' => 'رانية',
        'dohuk' => 'دهوك', 'duhok' => 'دهوك', 'zakho' => 'زاخو', 'amadiyah' => 'العمادية', 'akre' => 'عقرة',
        'sulaymaniyah' => 'السليمانية', 'sulaimani' => 'السليمانية', 'halabja' => 'حلبجة',
        'kirkuk' => 'كركوك', 'baghdad' => 'بغداد', 'mosul' => 'الموصل', 'basra' => 'البصرة',
        'kurdistan' => 'كوردستان', 'kurdistan region' => 'إقليم كوردستان', 'iraq' => 'العراق',
        'madrid' => 'مدريد', 'spain' => 'إسبانيا', 'diyarbakır' => 'ديار بكر', 'diyarbakir' => 'ديار بكر',
        'erbil old city' => 'أربيل القديمة', 'erbil city centre' => 'مركز أربيل', 'sinjar' => 'سنجار',
        'afrin' => 'عفرين', 'kobani' => 'كوباني', 'kermanshah' => 'كرمانشاه', 'qamishli' => 'القامشلي',
    ];

    /** End year = last 4-digit number found in the year string. */
    public function endYear(): string
    {
        preg_match_all('/\d{4}/', (string) $this->year, $m);

        return end($m[0]) ?: (string) $this->year;
    }

    /** "Residential · Exterior · Erbil · 2024" — the meta line on each card. */
    public function metaLabel(): string
    {
        return collect([...$this->categoryLabels(), $this->cityLabel('en'), $this->endYear()])
            ->filter()->implode(' · ');
    }

    /** The card's line in Kurdish or Arabic: categories, place, year. */
    public function metaLabelIn(string $lang): string
    {
        if ($lang === 'en') {
            return $this->metaLabel();
        }

        return collect([...$this->categoryLabelsIn($lang), $this->cityLabel($lang), $this->endYear()])
            ->filter()->implode(' · ');
    }

    /**
     * Everything the grid's search box should match on: the name in both
     * languages, every category label (English and Kurdish), the typology,
     * place and neighbourhood, year, status and materials. Lower-cased and
     * space-separated for a substring test.
     */
    public function searchText(): string
    {
        $categories = collect($this->categoryKeys())
            ->flatMap(fn ($k) => [self::categoryKeyLabel($k), Category::kurdishMap()[$k] ?? null, $k]);

        return collect([$this->name, $this->name_ku, $this->typology, $this->location, $this->neighbourhood, $this->year,
            $this->status, $this->statusLabel('ku')])
            ->merge($categories)
            ->merge((array) $this->materials)
            ->filter()
            ->map(fn ($v) => mb_strtolower((string) $v))
            ->unique()
            ->implode(' ');
    }

    /**
     * The words of a search as the box reads them: lower-cased, split on
     * spaces, with the ٠–٩ a Kurdish phone types read as 0–9.
     *
     * @return array<int, string>
     */
    public static function searchWords(?string $query): array
    {
        $plain = strtr(mb_strtolower((string) $query), array_combine(
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9),
        ));

        return array_values(array_filter(preg_split('/\s+/u', trim($plain)) ?: [], 'strlen'));
    }

    /** Whether every word of a search is found in this project (projects.js does the same). */
    public function matchesSearch(?string $query): bool
    {
        $text = $this->searchText();

        return collect(self::searchWords($query))->every(fn ($w) => str_contains($text, $w));
    }

    /** The plot area as a number of square metres ("1,200 m²" → 1200), or null. */
    public function plotArea(): ?int
    {
        $digits = preg_replace('/\D/', '', (string) preg_replace('/\s*(m²|m2|m\^2).*$/iu', '', (string) $this->area));

        return $digits !== '' && (int) $digits > 0 ? (int) $digits : null;
    }

    /** The status as it is written in an address: "Under Construction" → "under-construction". */
    public function statusKey(): string
    {
        return Str::slug((string) $this->status);
    }

    public function statusClass(): string
    {
        return Status::meta()[$this->status]['tone'] ?? 'done';
    }

    /**
     * The status in words, in either language. Statuses carry no Kurdish name
     * of their own, so the three standard ones are translated here — the same
     * table the overlay uses (STATUS_KU in script.js) — and any other shows as
     * named.
     */
    public function statusLabel(string $lang = 'en'): string
    {
        $names = [
            'ku' => [
                'Completed' => 'تەواوبوو',
                'Under Construction' => 'لەژێر بنیاتنان',
                'Concept / Planning' => 'بیرۆکە و پلاندانان',
            ],
            'ar' => [
                'Completed' => 'مُنجز',
                'Under Construction' => 'قيد الإنشاء',
                'Concept / Planning' => 'فكرة / تخطيط',
            ],
        ];

        return $names[$lang][$this->status] ?? (string) $this->status;
    }

    /**
     * Category labels in either language, primary first. A category with no
     * Kurdish name keeps its English one.
     *
     * @return array<int, string>
     */
    public function categoryLabelsIn(string $lang = 'en'): array
    {
        $names = match ($lang) {
            'ku' => Category::kurdishMap(),
            'ar' => Category::arabicMap(),
            default => [],
        };

        return array_map(fn ($k) => $names[$k] ?? self::categoryKeyLabel($k), $this->categoryKeys());
    }

    public function statusBadge(): string
    {
        return Status::meta()[$this->status]['badge'] ?? (string) $this->status;
    }

    /**
     * Resolve a stored image reference to a public URL.
     * Full URLs (Unsplash etc.) and absolute paths pass through untouched;
     * bare paths are treated as files on the public storage disk.
     */
    public static function resolveImage(?string $img): ?string
    {
        if (! $img) {
            return null;
        }
        if (preg_match('#^(https?:)?//#', $img) || str_starts_with($img, '/')) {
            return $img;
        }

        return asset('storage/'.ltrim($img, '/'));
    }

    /** All images as resolved public URLs (for window.__SITE__). */
    public function imageUrls(): array
    {
        return collect($this->imgs ?? [])
            ->map(fn ($img) => self::resolveImage($img))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The stored image references with the chosen cover first — the order the
     * overlay steps through them in.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    private function orderedImageRefs()
    {
        $imgs = collect($this->imgs ?? []);
        $cover = $this->coverImage();
        if ($cover !== null) {
            $imgs = $imgs->reject(fn ($i) => $i === $cover)->prepend($cover);
        }

        return $imgs;
    }

    /** Full-resolution image URLs, cover first — the source for zoom/download. */
    public function orderedImageUrls(): array
    {
        return $this->orderedImageRefs()
            ->map(fn ($img) => self::resolveImage($img))
            ->filter()->values()->all();
    }

    /**
     * One derivative size of every image, cover first and index-aligned with
     * orderedImageUrls() so the front end can pair a light preview with its
     * full-resolution original by position.
     */
    public function orderedVariantUrls(string $size): array
    {
        return $this->orderedImageRefs()
            ->map(fn ($img) => $this->variantUrl($img, $size))
            ->filter()->values()->all();
    }

    /** Every photograph's reference, cover first — the order the page shows them in. */
    public function orderedImages(): array
    {
        return $this->orderedImageRefs()->values()->all();
    }

    /**
     * The notes on each photograph, by its place in orderedImages(): their
     * position (percent across, down) and words, in the page's language —
     * the English where a Kurdish one was not written.
     *
     * @return array<int, array<int, array{x: float, y: float, t: string}>>
     */
    public function notesByImage(string $lang = 'en'): array
    {
        $at = array_flip(array_map('strval', $this->orderedImages()));
        $notes = [];
        foreach ((array) $this->callouts as $n) {
            $words = $lang === 'ku' ? (($n['ku'] ?? '') ?: ($n['en'] ?? '')) : ($n['en'] ?? '');
            $i = $at[(string) ($n['img'] ?? '')] ?? null;
            if ($i === null || $words === '') {
                continue;
            }
            $notes[$i][] = ['x' => (float) $n['x'], 'y' => (float) $n['y'], 't' => $words];
        }
        ksort($notes);

        return $notes;
    }

    /** The room a photograph shows (App\Support\Rooms), if it has been said. */
    public function roomOf(?string $img): ?string
    {
        $room = ((array) $this->photo_rooms)[(string) $img] ?? null;

        return \App\Support\Rooms::valid($room) ? $room : null;
    }

    /**
     * The architect's voice note on the project, in the page's language where
     * there is one, else in the other — with which it is.
     *
     * @return array{url: string, type: string, lang: string}|null
     */
    public function voice(string $lang = 'en'): ?array
    {
        // his own voice, in the page's language where he recorded it; on an
        // Arabic page, the English recording before the Kurdish
        $order = $lang === 'ku' ? ['ku', 'en'] : ['en', 'ku'];
        foreach ($order as $l) {
            $file = $this->{'voice_'.$l};
            if (filled($file)) {
                return ['url' => asset('storage/'.$file), 'type' => Testimonial::audioType($file), 'lang' => $l];
            }
        }

        return null;
    }

    /** The chosen cover image reference, or the first image if none is set / valid. */
    public function coverImage(): ?string
    {
        $imgs = (array) ($this->imgs ?? []);
        if ($this->cover && in_array($this->cover, $imgs, true)) {
            return $this->cover;
        }

        return $imgs[0] ?? null;
    }

    /** Grid card cover, full resolution. */
    public function coverUrl(): ?string
    {
        $cover = $this->coverImage();

        return $cover ? self::resolveImage($cover) : null;
    }

    /** Grid card cover as a light thumbnail. */
    public function coverThumbUrl(): ?string
    {
        $cover = $this->coverImage();

        return $cover ? $this->thumbUrl($cover) : null;
    }

    /** CSS object-position for the cover's focal point, e.g. "50% 30%". */
    public function coverPosition(): string
    {
        return ($this->cover_x ?? 50).'% '.($this->cover_y ?? 50).'%';
    }

    /**
     * Disk path of the link-preview card for the current cover and focal
     * point, or null when the cover is not an upload of ours. Both are in the
     * file name, so moving either makes a new card under a new URL — which is
     * also what makes WhatsApp and Facebook let go of the old preview.
     */
    private function socialImageRel(): ?string
    {
        $cover = $this->coverImage();
        if (! self::isUpload($cover)) {
            return null;
        }

        // the lettering too: a new name or kind makes a new card
        return 'projects/og/'.pathinfo($cover, PATHINFO_FILENAME)
            .'-'.($this->cover_x ?? 50).'-'.($this->cover_y ?? 50).'-'.substr(md5(implode('|', $this->socialCardText())), 0, 8).'.jpg';
    }

    /** @return array{0: string, 1: string, 2: string} the title, kicker and address on this project's link preview */
    private function socialCardText(): array
    {
        $kind = array_filter(['Project', $this->categoryLabelsIn('en')[0] ?? null, $this->tr('location', 'en')]);

        return [(string) $this->tr('name', 'en'), implode(' · ', $kind),
            preg_replace('#^https?://(www\.)?#', '', rtrim(config('app.url'), '/')).'/projects/'.$this->slug];
    }

    /**
     * Make the link-preview card if it is not on disk yet. Cut from the large
     * WebP derivative when there is one — a fraction of the original's decode
     * time, and already turned upright.
     */
    public function generateSocialImage(): void
    {
        $rel = $this->socialImageRel();
        $disk = Storage::disk('public');
        if ($rel === null || $disk->exists($rel)) {
            return;
        }

        $cover = $this->coverImage();
        $lg = self::variantRel($cover, 'lg');
        $source = $lg !== null && $disk->exists($lg) ? $lg : $cover;
        if ($disk->exists($source)) {
            ProjectImage::socialCard($disk->path($source), $disk->path($rel), (int) ($this->cover_x ?? 50), (int) ($this->cover_y ?? 50), ...$this->socialCardText());
        }
    }

    /**
     * Absolute URL of the image a shared link to this project previews with:
     * the 1200x630 card, built on first use, or — for a cover we can't process
     * (an external URL) or a host without GD — the cover itself.
     */
    public function socialImageUrl(): ?string
    {
        $rel = $this->socialImageRel();
        if ($rel !== null) {
            $this->generateSocialImage();
            if (Storage::disk('public')->exists($rel)) {
                return self::resolveImage($rel);
            }
        }

        $cover = $this->coverImage();

        return $cover ? $this->variantUrl($cover, 'lg') : null;
    }
}
