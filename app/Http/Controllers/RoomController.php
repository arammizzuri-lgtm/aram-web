<?php

namespace App\Http\Controllers;

use App\Mail\RoomActivity;
use App\Models\ClientRoom;
use App\Models\Project;
use App\Models\ProjectMaterial;
use App\Models\RoomChange;
use App\Models\RoomChoice;
use App\Models\RoomChoiceOption;
use App\Models\RoomDocument;
use App\Models\RoomDrawing;
use App\Models\RoomMeeting;
use App\Models\RoomMember;
use App\Support\AutoTasks;
use App\Support\RoomVisitor;
use App\Support\StudioMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

use function Illuminate\Support\defer;

/**
 * A client's private room — /room/{token}, with a page for each section at
 * /room/{token}/{section}, in the three languages.
 *
 * Two locks: the link, whose 40-character token cannot be guessed, and a
 * 4-digit PIN the studio gives separately, so a forwarded link alone shows
 * nothing. A phone that has entered the PIN is remembered for 90 days by an
 * encrypted cookie tied to the link and the PIN (a new one of either locks
 * every phone out). Wrong PINs are limited per link, not per address.
 *
 * The people the studio lets in besides the client (RoomMember) have a link
 * and PIN of their own to the same room: what each visitor sees and may do
 * there is App\Support\RoomVisitor's to say. A signed-in studio account sees
 * any link as its person does without the PIN — to check it before sending
 * it — but read-only.
 *
 * Every response is private: never cached, never indexed, and sent with no
 * referrer, so the link cannot leak into another site's logs (PrivatePage).
 */
class RoomController extends Controller
{
    /** A document the client adds: a PDF or a photo. */
    public const MAX_DOCUMENT_KB = 20480;

    /** Photos to one progress update. */
    public const MAX_PHOTOS = 12;

    /** The room's home page: what waits for them, where the project is, the latest from the site. */
    public function show(Request $request, string $token): Response
    {
        $v = $this->visitor($request, $token);
        if (! $v) {
            return $this->door($token);
        }

        $who = $v->member ?? $v->room;
        $first = $who->last_seen_at === null;
        $this->seen($v);

        return $this->page('home', $v, ['first' => $first]);
    }

    public function section(Request $request, string $token, string $section): Response
    {
        $v = $this->visitor($request, $token);
        if (! $v) {
            return $this->door($token, $section);
        }
        // kept out of the room, or not for this person: home, not an error
        if (! $v->sees($section)) {
            return redirect()->to($v->path());
        }
        $this->seen($v);

        return $this->page($section, $v);
    }

    public function unlock(Request $request, string $token): RedirectResponse
    {
        [$room, $member] = $this->find($token);
        $who = $member ?? $room;
        // back to the page they were opening
        $to = in_array($request->input('to'), array_keys(RoomVisitor::SECTIONS), true) ? '/'.$request->input('to') : '';
        $back = redirect()->to($who->url(site_lang(), $to));
        if (! $this->open($room, $member)) {
            return $back;
        }

        $limit = 'room-pin:'.$who->accessCookie();
        if (RateLimiter::tooManyAttempts($limit, ClientRoom::PIN_TRIES)) {
            return $back->with('pin_error', 'room_pin_locked');
        }
        if (! $who->pinMatches((string) $request->input('pin'))) {
            RateLimiter::hit($limit, 15 * 60);

            return $back->with('pin_error', 'room_pin_wrong');
        }

        RateLimiter::clear($limit);

        // SameSite: never sent with a form on another site, so the room's own forms need no token (bootstrap/app.php)
        return $back->withCookie(cookie($who->accessCookie(), $who->accessKey(), ClientRoom::REMEMBER_DAYS * 24 * 60, sameSite: 'lax'));
    }

    /** Someone the studio let in posts what was done on site: photos, a few words, or both. */
    public function postUpdate(Request $request, string $token): RedirectResponse|JsonResponse
    {
        $v = $this->visitor($request, $token);
        abort_unless($v?->posts(), 403);
        // two boxes for the photos (the camera, the gallery): the one left empty comes as null
        $photos = array_filter((array) $request->file('photos'));
        $data = $this->check($request, $v, 'progress', 'post', [
            'note' => [$photos ? 'nullable' : 'required', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['nullable', 'file', 'max:'.self::MAX_DOCUMENT_KB, 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp'],
        ]);

        // always private: the public site shows only what the studio publishes itself
        $update = $v->room->project->updates()->createQuietly([
            'date' => now('Asia/Baghdad')->toDateString(),
            'note_'.site_lang() => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'images' => array_map(fn ($photo) => $photo->store('projects/updates', 'public'), array_values($photos)),
            'is_private' => true,
            'room_member_id' => $v->member->id,
            'author_name' => $v->member->name,
            'is_waiting' => $v->member->needs_ok,
        ]);
        // the light copies after the reply: a dozen photos take longer than a phone on site should wait
        defer(function () use ($update) {
            set_time_limit(0);   // MAX_PHOTOS bounds it
            Project::buildVariants($update->images);
        });
        $this->tellStudio(RoomActivity::posted($v->room, $update));

        $back = $this->back($v, 'progress', 'update-'.$update->id, $update->is_waiting ? 'room_post_waits' : 'room_post_sent');

        // room.js sends it with a progress count, then goes there itself
        return $request->expectsJson() ? response()->json(['to' => $back->getTargetUrl()]) : $back;
    }

    /** Taken back by whoever posted it, within a day. */
    public function removeUpdate(Request $request, string $token, int $update): RedirectResponse
    {
        $v = $this->visitor($request, $token);
        $u = $v?->room->project->updates()->whereKey($update)->first();
        abort_unless($u && $v->removes($u), 403);
        Project::deleteImages((array) $u->images);
        $u->delete();

        return $this->back($v, 'progress', '', 'room_post_removed');
    }

    /** The client approves a drawing, or sends it back with what to change. */
    public function decide(Request $request, string $token, int $drawing): RedirectResponse
    {
        $v = $this->client($request, $token, 'drawings');
        $d = $v->room->drawings()->whereKey($drawing)->firstOrFail();

        $data = $this->check($request, $v, 'drawings', 'drawing-'.$d->id, [
            'decision' => ['required', Rule::in([RoomDrawing::APPROVED, RoomDrawing::CHANGES])],
            'note' => ['nullable', 'required_if:decision,'.RoomDrawing::CHANGES, 'string', 'max:2000'],
        ]);

        // a decision stands as given: a revision goes out as a new drawing, and this one then waits for nothing
        if ($d->isPending() && $d->isLatest()) {
            $d->update([
                'status' => $data['decision'],
                'decision_note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
                'decided_at' => now(),
                'decided_ip' => $request->ip(),
                'seen_at' => null,
            ]);
            $this->tellStudio(RoomActivity::decided($v->room, $d));
        }

        return $this->back($v, 'drawings', 'drawing-'.$d->id, 'room_decided');
    }

    /** A comment or question under one of the project's progress updates. */
    public function comment(Request $request, string $token, int $update): RedirectResponse
    {
        $v = $this->visitor($request, $token);
        abort_unless($v?->comments() && $v->sees('progress'), 403);
        $u = $v->room->project->updates()->whereKey($update)->firstOrFail();
        abort_unless($v->seesUpdate($u), 404);
        $data = $this->check($request, $v, 'progress', 'update-'.$u->id, ['body' => ['required', 'string', 'max:2000']]);

        $comment = $v->room->comments()->create(['project_update_id' => $u->id, 'body' => trim($data['body'])] + $this->by($v));
        $this->tellStudio(RoomActivity::commented($v->room, $comment->setRelation('projectUpdate', $u)));

        return $this->back($v, 'progress', 'update-'.$u->id, 'room_comment_sent');
    }

    /**
     * A comment pinned to a spot on a drawing — or added to a spot's thread —
     * from the room's drawing viewer, which gets back every pin on it.
     */
    public function pin(Request $request, string $token, int $drawing): JsonResponse
    {
        $v = $this->visitor($request, $token);
        abort_unless($v?->comments() && $v->sees('drawings'), 403);
        $d = $v->room->drawings()->whereKey($drawing)->firstOrFail();
        $data = $request->validate([
            'page' => ['required', 'integer', 'between:1,9999'],
            'x' => ['required', 'numeric', 'between:0,1'],
            'y' => ['required', 'numeric', 'between:0,1'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $comment = $v->room->comments()->create([
            'room_drawing_id' => $d->id, 'page' => (int) $data['page'],
            'x' => round((float) $data['x'], 5), 'y' => round((float) $data['y'], 5), 'body' => trim($data['body']),
        ] + $this->by($v));
        $this->tellStudio(RoomActivity::commented($v->room, $comment->setRelation('drawing', $d)));

        $pins = $d->load('comments')->pins();

        return response()->json([
            'pins' => $d->pinData($v),
            'n' => $pins->search(fn ($thread) => $thread->contains('id', $comment->id)),
        ]);
    }

    /** The client asks for a change; the studio answers with its price and the days it adds. */
    public function askChange(Request $request, string $token): RedirectResponse
    {
        $v = $this->client($request, $token, 'changes');
        $data = $this->check($request, $v, 'changes', 'ask', [
            'title' => ['required', 'string', 'max:160'],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);

        $change = $v->room->changes()->create([
            'title' => trim($data['title']),
            'details' => filled($data['details'] ?? null) ? trim($data['details']) : null,
            'asked_by_client' => true,
            'status' => RoomChange::ASKED,
        ]);
        $this->tellStudio(RoomActivity::changed($v->room, $change));

        return $this->back($v, 'changes', 'change-'.$change->id, 'room_change_sent');
    }

    /**
     * The client accepts a priced change — its price becomes a payment stage
     * of its own — or declines it, saying why. Only the price they were shown
     * (v: when the change was last edited) can be accepted, and only once.
     */
    public function decideChange(Request $request, string $token, int $change): RedirectResponse
    {
        $v = $this->client($request, $token, 'changes');
        $room = $v->room;
        $c = $room->changes()->whereKey($change)->firstOrFail();
        $data = $this->check($request, $v, 'changes', 'change-'.$c->id, [
            'decision' => ['required', Rule::in([RoomChange::ACCEPTED, RoomChange::DECLINED])],
            'note' => ['nullable', 'required_if:decision,'.RoomChange::DECLINED, 'string', 'max:2000'],
            'v' => ['required', 'integer'],
        ]);

        if ($c->isOpen() && (int) $data['v'] !== $c->updated_at->timestamp) {
            return $this->back($v, 'changes', 'change-'.$c->id, 'room_change_moved');
        }

        $accepted = $data['decision'] === RoomChange::ACCEPTED;
        $done = DB::transaction(function () use ($room, $c, $data, $accepted, $request) {
            $done = RoomChange::query()->whereKey($c->id)->where('status', RoomChange::PRICED)->update([
                'status' => $data['decision'],
                'decline_note' => $accepted ? null : trim($data['note']),
                'decided_at' => now(),
                'decided_ip' => $request->ip(),
                'seen_at' => null,
                'updated_at' => now(),
            ]);
            if ($done && $accepted && $c->price > 0) {
                $payment = $room->payments()->create([
                    'label' => mb_substr(str_replace('{title}', $c->title, bival('room_change_pay_label')), 0, 160),
                    'amount' => $c->price,
                    'sort_order' => (int) $room->payments()->max('sort_order') + 1,
                ]);
                RoomChange::query()->whereKey($c->id)->update(['room_payment_id' => $payment->id]);
            }

            return $done > 0;
        });

        if ($done) {
            $this->tellStudio(RoomActivity::changed($room, $c->refresh()));
        }

        return $this->back($v, 'changes', 'change-'.$c->id, 'room_decided');
    }

    /**
     * The client picks one option of a finish, with a note if they like. The
     * pick is final (the studio can reopen it), and taken only for the
     * options and prices they were shown; an extra cost becomes a payment
     * stage of its own.
     */
    public function choose(Request $request, string $token, int $choice): RedirectResponse
    {
        $v = $this->client($request, $token, 'choices');
        $room = $v->room;
        $c = $room->choices()->whereKey($choice)->with('options')->firstOrFail();
        $data = $this->check($request, $v, 'choices', 'choice-'.$c->id, [
            'option' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:2000'],
            'v' => ['required', 'string'],
        ]);
        $option = $c->options->firstWhere('id', (int) $data['option']);
        abort_unless($option, 422);

        if ($c->isPending() && $data['v'] !== $c->version()) {
            return $this->back($v, 'choices', 'choice-'.$c->id, 'room_choice_moved');
        }

        $done = DB::transaction(function () use ($room, $c, $option, $data, $request) {
            $done = RoomChoice::query()->whereKey($c->id)->where('status', RoomChoice::PENDING)->update([
                'status' => RoomChoice::CHOSEN,
                'chosen_option_id' => $option->id,
                'client_note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
                'decided_at' => now(),
                'decided_ip' => $request->ip(),
                'seen_at' => null,
                'updated_at' => now(),
            ]);
            if ($done && $option->extra_cost > 0) {
                $payment = $room->payments()->create([
                    'label' => mb_substr($c->title.': '.$option->name, 0, 160),
                    'amount' => $option->extra_cost,
                    'sort_order' => (int) $room->payments()->max('sort_order') + 1,
                ]);
                RoomChoice::query()->whereKey($c->id)->update(['room_payment_id' => $payment->id]);
            }

            return $done > 0;
        });

        if ($done) {
            $this->tellStudio(RoomActivity::chose($room, $c->refresh()->load('chosen')));
        }

        return $this->back($v, 'choices', 'choice-'.$c->id, 'room_decided');
    }

    public function optionImage(Request $request, string $token, int $option): Response
    {
        $room = $this->viewer($request, $token, 'choices')->room;
        $o = RoomChoiceOption::query()->whereKey($option)
            ->whereHas('choice', fn ($q) => $q->where('client_room_id', $room->id))->firstOrFail();
        abort_unless($o->imageExists(), 404);

        return $this->file($o->image_path, basename($o->image_path), false);
    }

    /**
     * The client answers a meeting's notes: they agree, or something is not
     * right (and what). Only the notes they were shown (v: when last edited).
     */
    public function answerMeeting(Request $request, string $token, int $meeting): RedirectResponse
    {
        $v = $this->client($request, $token, 'meetings');
        $m = $v->room->meetings()->whereKey($meeting)->firstOrFail();
        $data = $this->check($request, $v, 'meetings', 'meeting-'.$m->id, [
            'answer' => ['required', Rule::in([RoomMeeting::AGREED, RoomMeeting::OBJECTED])],
            'note' => ['nullable', 'required_if:answer,'.RoomMeeting::OBJECTED, 'string', 'max:2000'],
            'v' => ['required', 'integer'],
        ]);

        if ($m->isPending() && (int) $data['v'] !== $m->updated_at->timestamp) {
            return $this->back($v, 'meetings', 'meeting-'.$m->id, 'room_meeting_moved');
        }

        $done = RoomMeeting::query()->whereKey($m->id)->where('status', RoomMeeting::PENDING)->update([
            'status' => $data['answer'],
            'client_note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            'decided_at' => now(),
            'decided_ip' => $request->ip(),
            'seen_at' => null,
            'updated_at' => now(),
        ]);
        if ($done) {
            $this->tellStudio(RoomActivity::answered($v->room, $m->refresh()));
            if ($m->status === RoomMeeting::OBJECTED) {
                AutoTasks::meetingObjected($m);
            }
        }

        return $this->back($v, 'meetings', 'meeting-'.$m->id, 'room_decided');
    }

    public function meetingFile(Request $request, string $token, int $meeting): Response
    {
        $m = $this->viewer($request, $token, 'meetings')->room->meetings()->whereKey($meeting)->firstOrFail();
        abort_unless($m->fileExists(), 404);

        return $this->file($m->file_path, $m->file_name ?: 'meeting.'.pathinfo($m->file_path, PATHINFO_EXTENSION), $request->has('download'));
    }

    /** The client adds a document to their shelf (a title deed, an ID); the studio is told. */
    public function uploadDocument(Request $request, string $token): RedirectResponse
    {
        $v = $this->client($request, $token, 'documents');
        $data = $this->check($request, $v, 'documents', 'add', [
            'doc_title' => ['required', 'string', 'max:160'],   // not "title": the change form has that
            'file' => ['required', 'file', 'max:'.self::MAX_DOCUMENT_KB, 'mimes:pdf,jpg,jpeg,png,webp',
                'mimetypes:application/pdf,image/jpeg,image/png,image/webp'],
        ]);

        $doc = $v->room->documents()->create([
            'group' => 'other',
            'title' => trim($data['doc_title']),
            'file_path' => $data['file']->store('rooms/documents', RoomDocument::DISK),
            'file_name' => mb_substr($data['file']->getClientOriginalName(), -200),
            'from_client' => true,
        ]);
        $this->tellStudio(RoomActivity::uploaded($v->room, $doc));

        return $this->back($v, 'documents', 'document-'.$doc->id, 'room_doc_sent');
    }

    /** "I have read it", on a document the studio asked them to read: once, dated. */
    public function readDocument(Request $request, string $token, int $document): RedirectResponse
    {
        $v = $this->client($request, $token, 'documents');
        $doc = $v->room->documents()->whereKey($document)->firstOrFail();

        $done = RoomDocument::query()->whereKey($doc->id)->where('needs_reading', true)->whereNull('read_at')->update([
            'read_at' => now(),
            'read_ip' => $request->ip(),
            'seen_at' => null,
            'updated_at' => now(),
        ]);
        if ($done) {
            $this->tellStudio(RoomActivity::read($v->room, $doc));
        }

        return $this->back($v, 'documents', 'document-'.$doc->id, 'room_decided');
    }

    /** A document; the client's own first opening is noted. */
    public function documentFile(Request $request, string $token, int $document): Response
    {
        $v = $this->viewer($request, $token, 'documents');
        $doc = $v->room->documents()->whereKey($document)->firstOrFail();
        abort_unless($doc->fileExists(), 404);
        if ($v->decides() && ! auth()->check() && ! $doc->from_client && ! $doc->first_opened_at) {
            RoomDocument::query()->whereKey($doc->id)->whereNull('first_opened_at')->update(['first_opened_at' => now()]);
        }

        return $this->file($doc->file_path, $doc->file_name ?: 'document.'.pathinfo($doc->file_path, PATHINFO_EXTENSION), $request->has('download'));
    }

    public function changeFile(Request $request, string $token, int $change): Response
    {
        $c = $this->viewer($request, $token, 'changes')->room->changes()->whereKey($change)->firstOrFail();
        abort_unless($c->fileExists(), 404);

        return $this->file($c->file_path, $c->file_name ?: 'change.'.pathinfo($c->file_path, PATHINFO_EXTENSION), $request->has('download'));
    }

    public function drawing(Request $request, string $token, int $drawing): Response
    {
        $d = $this->viewer($request, $token, 'drawings')->room->drawings()->whereKey($drawing)->firstOrFail();
        abort_unless($d->fileExists(), 404);

        return $this->file($d->file_path, $d->downloadName(), $request->has('download'));
    }

    public function receipt(Request $request, string $token, int $payment): Response
    {
        $p = $this->viewer($request, $token, 'payments')->room->payments()->whereKey($payment)->firstOrFail();
        abort_unless($p->receiptExists(), 404);

        return $this->file($p->receipt_path, $p->receipt_name ?: 'receipt.'.pathinfo($p->receipt_path, PATHINFO_EXTENSION), $request->has('download'));
    }

    public function materialImage(Request $request, string $token, int $material): Response
    {
        $m = $this->material($request, $token, $material);
        abort_unless($m->imageExists(), 404);

        return $this->file($m->image_path, basename($m->image_path), false);
    }

    /** Its datasheet or warranty paper. */
    public function materialFile(Request $request, string $token, int $material): Response
    {
        $m = $this->material($request, $token, $material);
        abort_unless($m->fileExists(), 404);

        return $this->file($m->file_path, $m->file_name ?: 'material.'.pathinfo($m->file_path, PATHINFO_EXTENSION), $request->has('download'));
    }

    private function material(Request $request, string $token, int $material): ProjectMaterial
    {
        return $this->viewer($request, $token, 'materials')->room->project->materialsUsed()->whereKey($material)->firstOrFail();
    }

    /**
     * The room behind a link, and the person whose link it is (none: its client).
     *
     * @return array{0: ClientRoom, 1: ?RoomMember}
     */
    private function find(string $token): array
    {
        $member = null;
        $room = ClientRoom::query()->where('token', $token)->with('project')->first()
            ?? ($member = RoomMember::query()->where('token', $token)->with('room.project')->first())?->room;
        abort_if(! $room || ! $room->project, 404);

        return [$room, $member];
    }

    /** Whether the link still opens: the room does, and its person has not been let go. */
    private function open(ClientRoom $room, ?RoomMember $member): bool
    {
        return $room->is_open && (! $member || $member->is_active);
    }

    /** Whoever is looking: let in by the PIN on this phone, or the studio in preview. Null: the PIN first. */
    private function visitor(Request $request, string $token): ?RoomVisitor
    {
        [$room, $member] = $this->find($token);
        $who = $member ?? $room;
        $key = (string) $request->cookie($who->accessCookie());
        if ($this->open($room, $member) && $key !== '' && hash_equals($who->accessKey(), $key)) {
            return new RoomVisitor($room, $member);
        }

        return auth()->check() ? new RoomVisitor($room, $member, studio: true) : null;
    }

    /** The client, in their own room, acting in one of its sections. */
    private function client(Request $request, string $token, string $section): RoomVisitor
    {
        $v = $this->visitor($request, $token);
        abort_unless($v?->decides() && $v->sees($section), 403);

        return $v;
    }

    /** Anyone who may open this section, and so its files. */
    private function viewer(Request $request, string $token, string $section): RoomVisitor
    {
        $v = $this->visitor($request, $token);
        abort_unless($v?->sees($section), 403);

        return $v;
    }

    /** The PIN page; $to: the section they were opening. */
    private function door(string $token, string $to = ''): Response
    {
        [$room, $member] = $this->find($token);

        return response()->view('room.door', [
            'room' => $room, 'who' => $member ?? $room, 'open' => $this->open($room, $member), 'to' => $to, 'error' => session('pin_error'),
        ]);
    }

    private function page(string $at, RoomVisitor $v, array $with = []): Response
    {
        $v->room->load(['payments', 'drawings.comments', 'comments', 'changes', 'choices.options.partner', 'choices.chosen.partner', 'meetings', 'stages', 'documents', 'members', 'project.materialsUsed.partner']);

        $lang = site_lang();
        $project = $v->room->project;
        $name = bi_record($lang, $project->name, $project->name_ku, $project->name_ar);

        return response()->view('room.'.$at, $with + [
            'v' => $v, 'at' => $at, 'room' => $v->room, 'project' => $project, 'lang' => $lang, 'name' => $name,
            'wa' => whatsapp_url(strtr(bival('room_wa_text'), ['{name}' => $v->name(), '{project}' => $name])),
            'menu' => $v->menu(),
            'label' => fn (string $s) => bival($s === 'home' ? 'room_nav_home' : RoomVisitor::SECTIONS[$s]),
        ]);
    }

    /** When they were last here, for the studio (its own previews do not count). */
    private function seen(RoomVisitor $v): void
    {
        if (! $v->studio) {
            ($v->member ?? $v->room)->newQuery()->whereKey(($v->member ?? $v->room)->id)->toBase()->update(['last_seen_at' => now()]);
        }
    }

    /** Back to a section, at the thing just answered, with a word about it. */
    private function back(RoomVisitor $v, string $section, string $anchor, string $flash): RedirectResponse
    {
        return redirect()->to($v->path('/'.$section).($anchor !== '' ? '#'.$anchor : ''))->with('room_flash', $flash);
    }

    /** Validated, or back to the form it came from: with no referrer sent, "the page before" could be one of the room's own pictures. */
    private function check(Request $request, RoomVisitor $v, string $section, string $anchor, array $rules): array
    {
        try {
            return $request->validate($rules);
        } catch (ValidationException $e) {
            throw $e->redirectTo($v->path('/'.$section).'#'.$anchor);
        }
    }

    /** Whose comment it is, when it is not the client's. */
    private function by(RoomVisitor $v): array
    {
        return $v->member ? ['room_member_id' => $v->member->id, 'author_name' => $v->member->name] : [];
    }

    /** Sent as a file, not a stream, so a phone can ask for a part of it: the first sheet of a long PDF. */
    private function file(string $path, string $name, bool $download): Response
    {
        // asked for between an answer and the page after it (a long PDF still loading), it would use up the "Thank you" there
        session()->reflash();

        return response()->file(Storage::disk(RoomDrawing::DISK)->path($path), ['X-Content-Type-Options' => 'nosniff'])
            ->setContentDisposition($download ? 'attachment' : 'inline', $name);
    }

    /** After the response: the client is not kept waiting on the mail server. */
    private function tellStudio(RoomActivity $mail): void
    {
        if (StudioMail::enabled()) {
            defer(fn () => StudioMail::send($mail));
        }
    }
}
