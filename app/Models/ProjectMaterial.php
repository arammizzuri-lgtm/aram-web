<?php

namespace App\Models;

use App\Support\Rooms;
use App\Support\SiteText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * One material a project was built or finished with: the paint and its
 * colour code, the wood, the brand of the sockets, the concrete's class…
 * with where it is, who supplied it and its papers. The client looks it up
 * in their room (Materials and codes) when they need the same one again.
 * Its name and details are shown as the studio typed them; the categories
 * and the rooms follow the reader's language.
 */
class ProjectMaterial extends Model
{
    public const DISK = 'local';

    /** key => its site text, in the order the page shows them. Each has a drawing of its own (m-{key} in room/icons). */
    public const CATEGORIES = [
        'paint' => 'room_mat_paint',
        'wood' => 'room_mat_wood',
        'tiles' => 'room_mat_tiles',
        'electrical' => 'room_mat_electrical',
        'lighting' => 'room_mat_lighting',
        'plumbing' => 'room_mat_plumbing',
        'doors' => 'room_mat_doors',
        'kitchen' => 'room_mat_kitchen',
        'hvac' => 'room_mat_hvac',
        'facade' => 'room_mat_facade',
        'structure' => 'room_mat_structure',
        'other' => 'room_mat_other',
    ];

    protected $fillable = [
        'project_id', 'category', 'name', 'brand', 'code', 'color', 'places', 'details', 'supplier', 'supplier_phone', 'partner_id',
        'image_path', 'file_path', 'file_name', 'warranty_until', 'room_choice_option_id', 'sort_order',
    ];

    protected $attributes = ['category' => 'other'];

    protected $casts = [
        'places' => 'array',
        'warranty_until' => 'date',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(fn (ProjectMaterial $m) => $m->sort_order = $m->sort_order ?: (int) self::where('project_id', $m->project_id)->max('sort_order') + 1);
        // a picture or a paper replaced, or the material deleted: its file goes
        static::updated(function (ProjectMaterial $m) {
            foreach (['image_path', 'file_path'] as $file) {
                if ($m->wasChanged($file) && $m->getOriginal($file)) {
                    Storage::disk(self::DISK)->delete($m->getOriginal($file));
                }
            }
        });
        static::deleted(fn (ProjectMaterial $m) => Storage::disk(self::DISK)->delete(array_filter([$m->image_path, $m->file_path])));
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** Its supplier, when they are one of the studio's Partners. */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /** The finish a client chose, as a material of its project: with a picture of its own, so the choice can go. */
    public static function fromChoice(RoomChoiceOption $option, int $projectId, string $category, array $places = []): self
    {
        return self::create([
            'project_id' => $projectId, 'category' => $category, 'name' => $option->name, 'details' => $option->details, 'places' => $places,
            'partner_id' => $option->partner_id, 'room_choice_option_id' => $option->id, 'image_path' => self::copyFile($option->image_path),
        ]);
    }

    /** The same one in another project, with files of its own. Its warranty was for the first. */
    public function copyTo(int $projectId): self
    {
        $copy = $this->replicate(['warranty_until', 'room_choice_option_id', 'sort_order']);
        $copy->fill(['project_id' => $projectId, 'image_path' => self::copyFile($this->image_path), 'file_path' => self::copyFile($this->file_path)])->save();

        return $copy;
    }

    private static function copyFile(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }
        $new = 'rooms/materials/'.Str::random(40).'.'.pathinfo($path, PATHINFO_EXTENSION);

        return Storage::disk(self::DISK)->exists($path) && Storage::disk(self::DISK)->copy($path, $new) ? $new : null;
    }

    /** The kinds in the order the client sees them. */
    public function scopeByKind(Builder $query, string $direction = 'asc'): void
    {
        $query->orderByRaw("instr(?, ',' || category || ',') ".($direction === 'desc' ? 'desc' : 'asc'), [','.implode(',', array_keys(self::CATEGORIES)).',']);
    }

    /** @return array<string, string> key => name, for the admin */
    public static function categories(string $lang = 'en'): array
    {
        return array_map(fn ($text) => SiteText::in($text, $lang), self::CATEGORIES);
    }

    /** "Jotun Fenomastic, rich matt": the brand in front, unless the name already has it. */
    public function fullName(): string
    {
        return blank($this->brand) || mb_stripos($this->name, $this->brand) !== false ? $this->name : $this->brand.' '.$this->name;
    }

    /**
     * Where it is used: one of the rooms the site knows (App\Support\Rooms)
     * by its name in any language, shown in the reader's; anything else as
     * typed. None: everywhere.
     *
     * @return list<string>
     */
    public function placeNames(?string $lang = null): array
    {
        static $known = null;
        $known ??= collect(array_keys(site_langs()))
            ->flatMap(fn ($l) => collect(Rooms::options($l))->mapWithKeys(fn ($name, $key) => [mb_strtolower($name) => $key]))->all();

        return collect($this->places)->map(fn ($p) => trim((string) $p))->filter()
            ->map(fn ($p) => isset($known[mb_strtolower($p)]) ? Rooms::label($known[mb_strtolower($p)], $lang) : $p)
            ->unique()->values()->all();
    }

    /** Everything on its card, for the page's search box: in every language, so either finds it. */
    public function searchText(): string
    {
        return mb_strtolower(collect([
            $this->name, $this->brand, $this->code, $this->details, $this->supplierName(),
            ...array_map(fn ($l) => SiteText::in(self::CATEGORIES[$this->category] ?? self::CATEGORIES['other'], $l), array_keys(site_langs())),
            ...collect(array_keys(site_langs()))->flatMap(fn ($l) => $this->placeNames($l)),
        ])->filter()->unique()->join(' '));
    }

    public function supplierName(): ?string
    {
        return $this->partner?->name ?: ($this->supplier ?: null);
    }

    public function supplierPhone(): ?string
    {
        return $this->partner?->phone ?: ($this->supplier_phone ?: null);
    }

    public function imageExists(): bool
    {
        return filled($this->image_path) && Storage::disk(self::DISK)->exists($this->image_path);
    }

    public function fileExists(): bool
    {
        return filled($this->file_path) && Storage::disk(self::DISK)->exists($this->file_path);
    }

    /** Its paint colour, only ever as a #hex: it is written into the page's styles. */
    public function hex(): ?string
    {
        return preg_match('/^#[0-9a-f]{3,8}$/i', (string) $this->color) ? $this->color : null;
    }
}
