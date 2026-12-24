<?php

namespace App\Models;

use App\Support\RoomVisitor;
use App\Support\SiteText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Collection;

/**
 * A client's private room for their project: /room/{token}, opened with a
 * 4-digit PIN that their phone then remembers for 90 days.
 *
 * Inside, a page for each section (App\Support\RoomVisitor::SECTIONS): the
 * progress and its photos, drawings to approve or send back, finishes to
 * choose, changes with a price, meeting notes, the materials and codes used,
 * documents and payments. The studio can keep a section out of the room, and
 * let other people in with a link of their own (RoomMember). A project can
 * have more than one room, one for each owner; each has its own conversation.
 */
class ClientRoom extends Model
{
    use Concerns\OpensWithPin;

    /** How long a phone stays let in after the PIN. */
    public const REMEMBER_DAYS = 90;

    /** Wrong PINs allowed per room before it waits a while. */
    public const PIN_TRIES = 5;

    public const CURRENCIES = ['USD' => 'US dollars ($)', 'IQD' => 'Iraqi dinars (IQD)'];

    protected $fillable = [
        'project_id', 'client_name', 'client_phone', 'token', 'pin', 'lang', 'currency', 'note', 'is_open', 'hidden_sections', 'last_seen_at',
    ];

    protected $attributes = [
        'lang' => 'ku',
        'currency' => 'USD',
        'is_open' => true,
    ];

    protected $hidden = ['token', 'pin'];

    protected $casts = [
        'pin' => 'encrypted',
        'is_open' => 'boolean',
        'hidden_sections' => 'array',
        'last_seen_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // through the models, so their files on the private disk go too
        static::deleting(function (ClientRoom $room) {
            $room->drawings()->get()->each->delete();
            $room->payments()->get()->each->delete();
            $room->changes()->get()->each->delete();
            $room->choices()->get()->each->delete();
            $room->meetings()->get()->each->delete();
            $room->documents()->get()->each->delete();
        });
    }

    /** The client's name and phone, as RoomMember has its person's (OpensWithPin). */
    public function getNameAttribute(): string
    {
        return (string) $this->client_name;
    }

    public function getPhoneAttribute(): ?string
    {
        return $this->client_phone;
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function drawings(): HasMany
    {
        return $this->hasMany(RoomDrawing::class)->latest()->orderByDesc('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RoomPayment::class)->orderBy('sort_order')->orderBy('id');
    }

    /** The people let in besides the client, each with a link and PIN of their own. */
    public function members(): HasMany
    {
        return $this->hasMany(RoomMember::class)->orderBy('id');
    }

    /** The progress updates those people posted. */
    public function memberUpdates(): HasManyThrough
    {
        return $this->hasManyThrough(ProjectUpdate::class, RoomMember::class);
    }

    /** The materials and codes of its project, so the studio can add them from the room. */
    public function materials(): HasMany
    {
        return $this->hasMany(ProjectMaterial::class, 'project_id', 'project_id')->orderBy('sort_order')->orderBy('id');
    }

    /** The studio's tasks for this room (admin → Tasks). */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** The documents shelf, the latest first. */
    public function documents(): HasMany
    {
        return $this->hasMany(RoomDocument::class)->latest('id');
    }

    /** The timeline's stages, in order. */
    public function stages(): HasMany
    {
        return $this->hasMany(RoomStage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * The stages with their planned dates pushed by the changes the client
     * accepted (RoomStage::pushBy).
     *
     * @return Collection<int, RoomStage>
     */
    public function timeline(): Collection
    {
        // not $this->changes: inside the model that is Eloquent's own array of changed attributes
        $accepted = $this->getRelationValue('changes')->where('status', RoomChange::ACCEPTED)->where('extra_days', '>', 0);

        return $this->stages->each->pushBy($accepted);
    }

    /**
     * How long each stage is drawn on the dimension line: the root of its
     * planned days, but never so short that its name has no room.
     *
     * @return array<int, float> stage id => length
     */
    public function stageLengths(): array
    {
        $roots = $this->timeline()->mapWithKeys(fn (RoomStage $s) => [
            $s->id => $s->plannedStart() && $s->plannedEnd() ? sqrt(max(1, $s->plannedStart()->diffInDays($s->plannedEnd()))) : null,
        ]);
        $known = $roots->filter();

        return $roots->map(fn (?float $r) => round(max($r ?? $known->avg() ?? 1, ($known->max() ?? 1) / 4), 2))->all();
    }

    public function changes(): HasMany
    {
        return $this->hasMany(RoomChange::class)->latest()->orderByDesc('id');
    }

    /** Finishes for the client to choose, in the order they were set out. */
    public function choices(): HasMany
    {
        return $this->hasMany(RoomChoice::class)->orderBy('id');
    }

    /** Meeting notes, the latest meeting first. */
    public function meetings(): HasMany
    {
        return $this->hasMany(RoomMeeting::class)->orderByDesc('met_on')->orderByDesc('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(RoomComment::class)->oldest()->orderBy('id');
    }

    /** Its project's progress updates, so the studio can add them from the room. */
    public function progress(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class, 'project_id', 'project_id')->orderByDesc('date')->orderByDesc('id');
    }

    /** Whether the studio keeps this section in the room. */
    public function shows(string $section): bool
    {
        return ! in_array($section, (array) $this->hidden_sections, true);
    }

    /** Each drawing as it now stands: not the versions a corrected one took the place of. */
    public function latestDrawings(): Collection
    {
        return $this->drawings->whereNotIn('id', $this->drawings->pluck('replaces_id')->filter());
    }

    /** Every progress update of its project, public and private, newest first. */
    public function updates(): Collection
    {
        return $this->project ? $this->project->updates()->get() : collect();
    }

    /**
     * What waits for the client: a drawing to approve, a finish to choose, a
     * price to answer, notes to agree to, a document to read. Their home
     * page, the counts in their menu, the studio's "Waiting for the client"
     * and its WhatsApp reminder all come from here.
     *
     * @return Collection<int, array{type: string, section: string, id: int, title: string, amount: ?string, since: \Carbon\CarbonInterface}>
     */
    public function forClient(): Collection
    {
        $item = fn (string $type, string $section, Model $r, string $title, ?string $amount = null) => [
            'type' => $type, 'section' => $section, 'id' => $r->id, 'title' => $title, 'amount' => $amount, 'since' => $r->updated_at,
        ];

        return collect([
            ...$this->latestDrawings()->filter(fn ($d) => $d->isPending())->map(fn ($d) => $item('drawing', 'drawings', $d, $d->title)),
            ...$this->choices->filter(fn ($c) => $c->isPending())->map(fn ($c) => $item('choice', 'choices', $c, $c->title)),
            // not $this->changes: inside the model that is Eloquent's own array of changed attributes
            ...$this->getRelationValue('changes')->filter(fn ($c) => $c->isOpen())->map(fn ($c) => $item('change', 'changes', $c, $c->title, $c->price)),
            ...$this->meetings->filter(fn ($m) => $m->isPending())->map(fn ($m) => $item('meeting', 'meetings', $m, (string) $m->title)),
            ...$this->documents->filter(fn ($d) => $d->needs_reading && ! $d->read_at)->map(fn ($d) => $item('document', 'documents', $d, $d->title)),
        ])->filter(fn (array $i) => $this->shows($i['section']))->values();
    }

    /**
     * What waits for the studio, the oldest first: something to do ('do':
     * answer a comment, send a corrected drawing, give a price, correct the
     * notes, OK an update) or only to know. News goes once it is marked read
     * (seen_at); a price, a correction and an OK stay until they are given.
     *
     * @return Collection<int, array{type: string, do: ?string, record: Model, text: string, words: ?string, at: \Carbon\CarbonInterface}>
     */
    public function forStudio(): Collection
    {
        $item = fn (string $type, ?string $do, Model $r, string $text, ?string $words = null, $at = null) => [
            'type' => $type, 'do' => $do, 'record' => $r, 'text' => $text, 'words' => $words, 'at' => $at ?? $r->updated_at,
        ];
        $new = fn (Model $r) => $r->seen_at === null;
        $name = $this->client_name;

        return collect([
            ...$this->comments()->where('from_studio', false)->whereNull('seen_at')->with(['projectUpdate', 'drawing'])->get()
                ->map(fn ($c) => $item('comment', 'reply', $c, $c->author($this).' wrote about '.$c->about(), $c->body, $c->created_at)),
            ...$this->drawings->filter(fn ($d) => ! $d->isPending() && $new($d))->map(fn ($d) => $d->status === RoomDrawing::CHANGES
                ? $item('drawing', 'newVersion', $d, $name.' asked for changes to “'.$d->title.'”', $d->decision_note, $d->decided_at)
                : $item('drawing', null, $d, $name.' approved “'.$d->title.'”', $d->decision_note, $d->decided_at)),
            ...$this->getRelationValue('changes')->map(fn ($c) => match (true) {
                $c->status === RoomChange::ASKED => $item('change', 'price', $c, $name.' asked for a change: “'.$c->title.'”', $c->details, $c->created_at),
                $new($c) && $c->status === RoomChange::ACCEPTED => $item('change', null, $c, $name.' accepted “'.$c->title.'”'.($c->price > 0 ? ' for '.$this->money($c->price, 'en') : ''), null, $c->decided_at),
                $new($c) && $c->status === RoomChange::DECLINED => $item('change', null, $c, $name.' declined “'.$c->title.'”', $c->decline_note, $c->decided_at),
                default => null,
            }),
            ...$this->choices->filter(fn ($c) => ! $c->isPending() && $new($c))
                ->map(fn ($c) => $item('choice', null, $c, $name.' chose “'.$c->chosen?->name.'” for “'.$c->title.'”', $c->client_note, $c->decided_at)),
            ...$this->meetings->map(fn ($m) => match (true) {
                $m->status === RoomMeeting::OBJECTED => $item('meeting', 'correct', $m, $name.' says something is not right in the notes of '.$m->met_on->format('j M'), $m->client_note, $m->decided_at),
                $new($m) && $m->status === RoomMeeting::AGREED => $item('meeting', null, $m, $name.' agreed to the notes of '.$m->met_on->format('j M'), $m->client_note, $m->decided_at),
                default => null,
            }),
            ...$this->documents->filter(fn ($d) => $new($d) && ($d->from_client || $d->read_at))->map(fn ($d) => $d->from_client
                ? $item('document', null, $d, $name.' added “'.$d->title.'”', null, $d->created_at)
                : $item('document', null, $d, $name.' has read “'.$d->title.'”', null, $d->read_at)),
            ...$this->memberUpdates()->toHandle()->reorder()->get()->map(fn ($u) => $u->is_waiting
                ? $item('update', 'ok', $u, $u->author_name.' posted an update: it waits for your OK', $u->anyNote(), $u->created_at)
                : $item('update', null, $u, $u->author_name.' posted an update', $u->anyNote(), $u->created_at)),
        ])->filter()->sortBy('at')->sortBy(fn (array $i) => $i['do'] === null)->values();   // what waits for an answer before the news
    }

    /**
     * Dates for the studio to keep an eye on, the oldest first: a payment past
     * its day, a stage running late, a paper that expires soon (or has).
     *
     * @return Collection<int, array{section: string, name: string, text: string, on: \Carbon\CarbonInterface}>
     */
    public function toWatch(): Collection
    {
        $item = fn (string $section, string $name, string $text, $on) => ['section' => $section, 'name' => $name, 'text' => $text, 'on' => $on];

        return collect([
            ...$this->payments->filter->isOverdue()->map(fn ($p) => $item('payments', $p->label, '('.$this->money($p->amount, 'en').') was due', $p->due_on)),
            ...$this->timeline()->filter(fn ($s) => ! $s->isDone() && $s->isLate())->map(fn ($s) => $item('progress', $s->name, 'was planned to finish', $s->plannedEnd())),
            ...$this->documents->filter(fn ($d) => $d->isExpired() || $d->expiresSoon())
                ->map(fn ($d) => $item('documents', $d->title, $d->isExpired() ? 'expired' : 'expires', $d->expires_on)),
        ])->sortBy('on')->values();
    }

    /** The studio's answer to a comment, in the same place; the comment, and what came before it there, is then read. */
    public function reply(RoomComment $to, string $body): RoomComment
    {
        $this->comments()->reorder()->where($to->place())->where('from_studio', false)->whereNull('seen_at')
            ->where('id', '<=', $to->id)->update(['seen_at' => now()]);

        return $this->comments()->create($to->place() + ['from_studio' => true, 'body' => trim($body), 'seen_at' => now()]);
    }

    /** A WhatsApp message with everything that waits for the client, in their language. */
    public function reminder(): string
    {
        $list = $this->forClient()->map(function (array $i) {
            $what = strtr(SiteText::in('room_turn_'.$i['type'], $this->lang), [
                '{price}' => (float) $i['amount'] > 0 ? $this->money($i['amount'], $this->lang) : SiteText::in('room_change_free', $this->lang),
            ]);

            return '• '.($i['title'] ? $i['title'].': '.$what : $what);
        });

        return $this->message('room_remind_text', ['{list}' => $list->join("\n")]);
    }

    /** The timeline most projects start from (RoomStage::STANDARD), in the client's language. */
    public function addStandardStages(): void
    {
        foreach (RoomStage::STANDARD[$this->lang] ?? RoomStage::STANDARD['en'] as $i => $name) {
            $this->stages()->create(['name' => $name, 'sort_order' => $i + 1]);
        }
    }

    /** Marks the news as read: everything, or one item of forStudio() by its type and id. What still has to be done stays on the list. */
    public function markSeen(?string $type = null, ?int $id = null): void
    {
        foreach ([
            'comment' => $this->comments()->where('from_studio', false),
            'drawing' => $this->drawings()->where('status', '!=', RoomDrawing::PENDING),
            'change' => $this->changes(), 'choice' => $this->choices(), 'meeting' => $this->meetings(), 'document' => $this->documents(),
            'update' => ProjectUpdate::query()->whereIn('room_member_id', $this->members()->reorder()->select('id')),
        ] as $of => $query) {
            if ($type === null || $type === $of) {
                $query->reorder()->when($id, fn ($q) => $q->whereKey($id))->whereNull('seen_at')->update(['seen_at' => now()]);
            }
        }
    }

    /** Rooms with something for the studio: the same things forStudio() lists. */
    public function scopeWithUnseen(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereHas('comments', fn ($c) => $c->where('from_studio', false)->whereNull('seen_at'))
            ->orWhereHas('drawings', fn ($d) => $d->where('status', '!=', RoomDrawing::PENDING)->whereNull('seen_at'))
            ->orWhereHas('changes', fn ($c) => $c->where('status', RoomChange::ASKED)
                ->orWhere(fn ($x) => $x->whereNull('seen_at')->whereIn('status', [RoomChange::ACCEPTED, RoomChange::DECLINED])))
            ->orWhereHas('choices', fn ($c) => $c->where('status', RoomChoice::CHOSEN)->whereNull('seen_at'))
            ->orWhereHas('meetings', fn ($m) => $m->where('status', RoomMeeting::OBJECTED)
                ->orWhere(fn ($x) => $x->whereNull('seen_at')->where('status', RoomMeeting::AGREED)))
            ->orWhereHas('documents', fn ($d) => $d->whereNull('seen_at')->where(fn ($x) => $x->where('from_client', true)->orWhereNotNull('read_at')))
            ->orWhereHas('members', fn ($m) => $m->withNews()));
    }

    /** Rooms with something for the client: the same things forClient() lists. */
    public function scopeWithWaiting(Builder $query): Builder
    {
        $waits = [
            'drawings' => fn ($d) => $d->where('status', RoomDrawing::PENDING)->whereDoesntHave('replacement'),
            'choices' => fn ($c) => $c->where('status', RoomChoice::PENDING),
            'changes' => fn ($c) => $c->where('status', RoomChange::PRICED),
            'meetings' => fn ($m) => $m->where('status', RoomMeeting::PENDING),
            'documents' => fn ($d) => $d->where('needs_reading', true)->whereNull('read_at'),
        ];

        return $query->where(function ($q) use ($waits) {
            foreach ($waits as $section => $where) {
                $q->orWhere(fn ($r) => $r->whereHas($section, $where)->whereJsonDoesntContain('hidden_sections', $section));
            }
        });
    }

    /** "$12,500" or "12,500,000 IQD" (دینار in Kurdish, دينار in Arabic). */
    public function money(float|int|string|null $amount, ?string $lang = null): string
    {
        $amount = (float) $amount;
        $decimals = $this->currency === 'USD' && floor($amount) != $amount ? 2 : 0;
        $n = number_format($amount, $decimals);

        if ($this->currency === 'IQD') {
            return $n.' '.(['ku' => 'دینار', 'ar' => 'دينار'][$lang ?? site_lang()] ?? 'IQD');
        }

        return '$'.$n;
    }

    /** @return array{total: float, paid: float, percent: int} */
    public function paymentTotals(): array
    {
        $payments = $this->relationLoaded('payments') ? $this->payments : $this->payments()->get();
        $total = (float) $payments->sum('amount');
        $paid = (float) $payments->filter->isPaid()->sum('amount');

        return ['total' => $total, 'paid' => $paid, 'percent' => $total > 0 ? (int) round($paid / $total * 100) : 0];
    }

    /** The client, as the visitor of their own room. */
    public function visitor(bool $studio = false): RoomVisitor
    {
        return new RoomVisitor($this, studio: $studio);
    }
}
