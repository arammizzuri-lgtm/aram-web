<?php

namespace App\Filament\Pages;

use App\Models\Project;
use App\Support\Rooms;
use Filament\Pages\Page;

/**
 * Photos by room: every project's photographs on one page, each with the
 * rooms to choose from: one tap says "this is a kitchen". Visitors can then
 * see every kitchen, every façade the studio has made, together (/photos).
 *
 * It opens on the photographs not yet said; each one said leaves the list,
 * so the next is always where the last was.
 */
class PhotoRooms extends Page
{
    protected string $view = 'filament.pages.photo-rooms';

    protected static ?string $title = 'Photos by room';

    protected ?string $subheading = 'Tap the room each photograph shows. Visitors can then see every kitchen, or every façade, together.';

    /** untagged | all */
    public string $show = 'untagged';

    /** How many are drawn; the rest wait under "Show more" */
    public int $limit = 24;

    public function updatedShow(): void
    {
        $this->reset('limit');
    }

    public function setRoom(int $project, string $img, string $room): void
    {
        $p = Project::query()->find($project);
        if (! $p || ! in_array($img, array_map('strval', (array) $p->imgs), true)) {
            return;
        }

        $rooms = (array) $p->photo_rooms;
        // the same room again takes it off
        if (Rooms::valid($room) && ($rooms[$img] ?? null) !== $room) {
            $rooms[$img] = $room;
        } else {
            unset($rooms[$img]);
        }

        // nothing else about the project changes, so nothing else needs redoing
        $p->forceFill(['photo_rooms' => $rooms ?: null])->saveQuietly();
    }

    /** Every photograph of a project with a gallery, by project. */
    private static function projects()
    {
        return Project::query()->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn (Project $p) => ! $p->map_only && ! empty($p->imgs));
    }

    /** How many photographs no room has been said for yet (the dashboard asks). */
    public static function untaggedCount(): int
    {
        return static::projects()->sum(fn (Project $p) => collect($p->orderedImages())->reject(fn ($img) => $p->roomOf($img))->count());
    }

    protected function getViewData(): array
    {
        $photos = [];
        $total = 0;
        $tagged = 0;

        foreach (static::projects() as $p) {
            foreach ($p->orderedImages() as $img) {
                $room = $p->roomOf($img);
                $total++;
                if ($room) {
                    $tagged++;
                }
                if ($this->show === 'untagged' && $room) {
                    continue;
                }
                $photos[] = [
                    'project' => $p->id, 'name' => $p->name, 'published' => (bool) $p->is_published,
                    'img' => (string) $img, 'thumb' => $p->variantUrl($img, 'sm'), 'room' => $room,
                ];
            }
        }

        return [
            'photos' => $photos,
            'total' => $total,
            'tagged' => $tagged,
            'rooms' => Rooms::options('en'),
            'publicUrl' => site_url('/photos', 'en'),
        ];
    }
}
