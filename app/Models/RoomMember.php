<?php

namespace App\Models;

use App\Support\RoomVisitor;
use App\Support\SiteText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone let into a client room besides its client: a site supervisor, an
 * engineer, a relative. They have a link and a PIN of their own, see only the
 * sections the studio gave them, and may post progress updates with photos —
 * shown to the client at once, or after the studio's OK (needs_ok). They
 * never decide for the client (App\Support\RoomVisitor).
 */
class RoomMember extends Model
{
    use Concerns\OpensWithPin;

    /** role => its site text, for the client; its English is the admin's label. */
    public const ROLES = [
        'supervisor' => 'room_role_supervisor',
        'engineer' => 'room_role_engineer',
        'contractor' => 'room_role_contractor',
        'family' => 'room_role_family',
        'other' => 'room_role_other',
    ];

    /** What a new person sees, until the studio says otherwise: never the payments. */
    public const SEES = ['progress', 'drawings', 'materials'];

    protected $fillable = [
        'client_room_id', 'name', 'role', 'phone', 'token', 'pin', 'lang', 'sees', 'can_post', 'needs_ok', 'is_active', 'last_seen_at',
    ];

    protected $attributes = [
        'role' => 'supervisor',
        'lang' => 'ku',
        'can_post' => true,
        'needs_ok' => false,
        'is_active' => true,
    ];

    protected $hidden = ['token', 'pin'];

    protected $casts = [
        'pin' => 'encrypted',
        'sees' => 'array',
        'can_post' => 'boolean',
        'needs_ok' => 'boolean',
        'is_active' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(ClientRoom::class, 'client_room_id');
    }

    /** The progress updates they posted. */
    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class);
    }

    /** Posted updates the studio has not dealt with: new to it, or waiting for its OK. */
    public function scopeWithNews(Builder $query): Builder
    {
        return $query->whereHas('updates', fn ($u) => $u->toHandle());
    }

    public function roleName(?string $lang = null): string
    {
        return SiteText::in(self::ROLES[$this->role] ?? self::ROLES['other'], $lang ?? site_lang());
    }

    public function visitor(): RoomVisitor
    {
        return new RoomVisitor($this->room, $this);
    }
}
