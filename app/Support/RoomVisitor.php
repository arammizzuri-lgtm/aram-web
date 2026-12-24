<?php

namespace App\Support;

use App\Models\ClientRoom;
use App\Models\ProjectUpdate;
use App\Models\RoomMember;

/**
 * Whoever is looking at a client room, and what they may do in it: its
 * client; someone the studio let in (RoomMember), who sees the sections they
 * were given and never decides for the client; or the studio itself, looking
 * at either's room before sending the link (read-only).
 */
final class RoomVisitor
{
    /** The room's sections, in the order of its menu => their site text. */
    public const SECTIONS = [
        'progress' => 'room_nav_progress',
        'drawings' => 'room_nav_drawings',
        'choices' => 'room_nav_choices',
        'changes' => 'room_nav_changes',
        'meetings' => 'room_nav_meetings',
        'materials' => 'room_nav_materials',
        'documents' => 'room_nav_docs',
        'payments' => 'room_nav_payments',
    ];

    public function __construct(
        public readonly ClientRoom $room,
        public readonly ?RoomMember $member = null,
        public readonly bool $studio = false,
    ) {}

    /** @return array<string, string> section => its name in the menu */
    public static function sectionNames(string $lang = 'en'): array
    {
        return array_map(fn ($text) => SiteText::in($text, $lang), self::SECTIONS);
    }

    /** May open this section: the studio keeps it in the room, and gave it to this person. */
    public function sees(string $section): bool
    {
        return $this->room->shows($section)
            && (! $this->member || in_array($section, (array) $this->member->sees, true)
                || ($section === 'progress' && $this->member->can_post));
    }

    /** Approve, choose, accept, agree, confirm, ask for a change, add a document: the client's alone. */
    public function decides(): bool
    {
        return ! $this->member && ! $this->studio;
    }

    /** Write under an update, or pin a comment on a drawing. */
    public function comments(): bool
    {
        return ! $this->studio;
    }

    /** Post a progress update with photos. */
    public function posts(): bool
    {
        return ! $this->studio && $this->member?->can_post && $this->room->shows('progress');
    }

    /** An update waiting for the studio's OK is seen by whoever posted it, and nobody else. */
    public function seesUpdate(ProjectUpdate $update): bool
    {
        return ! $update->is_waiting || ($this->member && $update->room_member_id === $this->member->id);
    }

    /** Take back an update of their own: posted by mistake, within the day. */
    public function removes(ProjectUpdate $update): bool
    {
        return $this->posts() && $update->room_member_id === $this->member->id && $update->created_at->gt(now()->subDay());
    }

    /** The prices in changes and choices: for the client, and whoever may see the payments. */
    public function prices(): bool
    {
        return ! $this->member || $this->sees('payments');
    }

    public function name(): string
    {
        return ($this->member ?? $this->room)->name;
    }

    /** An address inside the room, by this person's own link, in the page's language. */
    public function path(string $path = ''): string
    {
        return ($this->member ?? $this->room)->url(site_lang(), $path);
    }

    /**
     * The sections in this person's menu => how many things wait for them
     * there. One with nothing in it yet stays out — except where the client
     * can start something: ask for a change, add a document.
     *
     * @return array<string, int>
     */
    public function menu(): array
    {
        $r = $this->room;
        $filled = [
            'progress' => fn () => $r->stages->isNotEmpty() || $this->posts() || $r->project->updates()->where('is_waiting', false)->exists(),
            'drawings' => fn () => $r->drawings->isNotEmpty(),
            'choices' => fn () => $r->choices->isNotEmpty(),
            // not $r->changes: Eloquent keeps its own changed attributes there
            'changes' => fn () => ! $this->member || $r->getRelationValue('changes')->isNotEmpty(),
            'meetings' => fn () => $r->meetings->isNotEmpty(),
            'materials' => fn () => $r->project->materialsUsed->isNotEmpty(),
            'documents' => fn () => ! $this->member || $r->documents->isNotEmpty(),
            'payments' => fn () => $r->payments->isNotEmpty(),
        ];
        $waiting = $this->member ? collect() : $r->forClient()->countBy('section');

        return collect(array_keys(self::SECTIONS))
            ->filter(fn ($s) => $this->sees($s) && $filled[$s]())
            ->mapWithKeys(fn ($s) => [$s => (int) $waiting->get($s, 0)])->all();
    }
}
