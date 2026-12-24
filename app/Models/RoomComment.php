<?php

namespace App\Models;

use App\Support\RoomVisitor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line in a conversation in one client room, from the client, someone let
 * in besides them (room_member_id) or the studio: under a progress update, or
 * pinned to a spot on a drawing (its page, and x/y as fractions of the page
 * from the top left).
 */
class RoomComment extends Model
{
    protected $fillable = ['client_room_id', 'project_update_id', 'room_drawing_id', 'page', 'x', 'y', 'from_studio', 'room_member_id', 'author_name', 'body', 'seen_at'];

    protected $casts = [
        'from_studio' => 'boolean',
        'seen_at' => 'datetime',
        'page' => 'integer',
        'x' => 'decimal:5',
        'y' => 'decimal:5',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(ClientRoom::class, 'client_room_id');
    }

    /** Who wrote it, when it was neither the client nor the studio. */
    public function member(): BelongsTo
    {
        return $this->belongsTo(RoomMember::class, 'room_member_id');
    }

    /** The progress update it is under (not "update": Eloquent has one). */
    public function projectUpdate(): BelongsTo
    {
        return $this->belongsTo(ProjectUpdate::class, 'project_update_id');
    }

    /** The drawing it is pinned to. */
    public function drawing(): BelongsTo
    {
        return $this->belongsTo(RoomDrawing::class, 'room_drawing_id');
    }

    /** Where on the drawing: every comment at the same spot is one thread. */
    public function spot(): string
    {
        return $this->page.':'.$this->x.':'.$this->y;
    }

    /** Its answers go to the same place: the same update, or the same spot. */
    public function place(): array
    {
        return $this->room_drawing_id
            ? $this->only(['room_drawing_id', 'page', 'x', 'y'])
            : ['project_update_id' => $this->project_update_id];
    }

    /** Whose words they are, for the studio. */
    public function author(ClientRoom $room): string
    {
        return $this->from_studio ? 'Studio' : ($this->author_name ?: $room->client_name);
    }

    /** What they are about, for the studio: the drawing's title, or the update's. */
    public function about(): string
    {
        $title = $this->drawing?->title ?? $this->projectUpdate?->anyTitle('en');

        return filled($title) ? '“'.$title.'”' : 'the update of '.$this->projectUpdate?->date->format('j M Y');
    }

    /** Written by whoever is looking. */
    public function isBy(RoomVisitor $v): bool
    {
        return ! $this->from_studio && $this->room_member_id === $v->member?->id;
    }

    /** Whose words they are, for whoever is looking: "You", "Studio" or a name. */
    public function who(RoomVisitor $v): string
    {
        return match (true) {
            $this->from_studio => bival('room_studio'),
            $this->isBy($v) && ! $v->studio => bival('room_you'),
            default => $this->author($v->room),
        };
    }
}
