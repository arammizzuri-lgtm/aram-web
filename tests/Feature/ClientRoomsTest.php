<?php

namespace Tests\Feature;

use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Filament\Resources\ClientRooms\RelationManagers\ChangesRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\ChoicesRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\CommentsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\DrawingsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\MaterialsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\MeetingsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\MembersRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\ProgressRelationManager;
use App\Filament\Resources\ClientRooms\RelationManagers\StagesRelationManager;
use App\Filament\Resources\ClientRooms\Pages\EditClientRoom;
use App\Mail\RoomActivity;
use Filament\Forms\Components\Repeater;
use App\Models\ClientRoom;
use App\Models\Partner;
use App\Models\Project;
use App\Models\ProjectMaterial;
use App\Models\ProjectUpdate;
use App\Models\RoomChange;
use App\Models\RoomChoice;
use App\Models\RoomComment;
use App\Models\RoomDocument;
use App\Models\RoomDrawing;
use App\Models\RoomMeeting;
use App\Models\RoomMember;
use App\Models\RoomStage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Support\DocumentReminders;
use App\Support\RoomVisitor;
use App\Support\StudioMail;
use Illuminate\Http\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A client's private room: the link and the PIN, a page for each section, the
 * client answering what waits for them, the people let in beside them, the
 * materials and codes, and the studio's side of it.
 */
class ClientRoomsTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
        SiteSetting::put(StudioMail::TO, 'studio@example.com', 'alerts');

        $this->project = Project::create([
            'name' => 'Ankawa House', 'name_ku' => 'خانووی عەنکاوە', 'category' => 'residential', 'status' => 'Under Construction',
            'size' => 'default', 'imgs' => ['https://example.com/cover.jpg'], 'is_published' => true,
        ]);
        ProjectUpdate::create(['project_id' => $this->project->id, 'date' => '2026-09-01', 'title_en' => 'Foundations poured', 'is_private' => false]);
        ProjectUpdate::create(['project_id' => $this->project->id, 'date' => '2026-10-01', 'title_en' => 'Kitchen layout agreed', 'is_private' => true]);
    }

    private function room(array $attrs = []): ClientRoom
    {
        return ClientRoom::create($attrs + ['project_id' => $this->project->id, 'client_name' => 'Shilan', 'client_phone' => '0750 123 4567', 'lang' => 'en']);
    }

    private function drawing(ClientRoom $room, string $title = 'Ground floor plan'): RoomDrawing
    {
        Storage::disk('local')->put('rooms/drawings/'.md5($title).'.pdf', "%PDF-1.4\n%%EOF");

        return $room->drawings()->create(['title' => $title, 'file_path' => 'rooms/drawings/'.md5($title).'.pdf', 'file_name' => 'plan.pdf']);
    }

    /** Someone let into the room besides its client. */
    private function member(ClientRoom $room, array $attrs = []): RoomMember
    {
        return $room->members()->create($attrs + ['name' => 'Karwan', 'phone' => '0750 765 4321', 'lang' => 'en', 'sees' => RoomMember::SEES]);
    }

    /** Enter the PIN, and carry the cookie it sets from then on. */
    private function enter(ClientRoom|RoomMember $who): void
    {
        $response = $this->post('/room/'.$who->token.'/pin', ['pin' => $who->pin])->assertRedirect('/room/'.$who->token);
        $this->withCookie($who->accessCookie(), $response->getCookie($who->accessCookie())->getValue());
    }

    private function admin(): User
    {
        return User::firstOrCreate(['email' => 'admin@example.test'], ['name' => 'Admin', 'password' => 'secret-password']);
    }

    /** One of the lists in the studio's side of a room. */
    private function tab(string $list, ClientRoom $room)
    {
        return Livewire::test($list, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class]);
    }

    /** What waits for the studio in a room, read afresh. */
    private function forStudio(ClientRoom $room): \Illuminate\Support\Collection
    {
        return $room->fresh()->forStudio();
    }

    public function test_a_room_comes_with_a_secret_link_and_a_pin_and_shows_nothing_without_the_pin(): void
    {
        $room = $this->room();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $room->token);
        $this->assertMatchesRegularExpression('/^\d{4}$/', $room->pin);
        $this->assertNotSame($room->pin, $room->getRawOriginal('pin'));        // kept encrypted

        $page = $this->get('/room/'.$room->token)->assertOk();
        $page->assertSee('Enter your PIN')->assertSee('Ankawa House')
            ->assertDontSee('Foundations poured')->assertDontSee('Kitchen layout agreed');
        $page->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $page->headers->get('Cache-Control'));

        $this->get('/room/'.str_repeat('a', 40))->assertNotFound();
        $this->get('/room/short')->assertNotFound();

        // a link to one section asks for the PIN too, then goes on to that section, and only ever to one
        $this->get('/room/'.$room->token.'/materials')->assertOk()->assertSee('Enter your PIN')->assertSee('name="to" value="materials"', false);
        $this->post('/room/'.$room->token.'/pin', ['pin' => $room->pin, 'to' => 'materials'])->assertRedirect('/room/'.$room->token.'/materials');
        $this->post('/room/'.$room->token.'/pin', ['pin' => $room->pin, 'to' => '/evil.example'])->assertRedirect('/room/'.$room->token);
    }

    public function test_the_right_pin_opens_the_room_with_every_update_drawing_and_payment(): void
    {
        $this->travelTo('2026-11-20 06:00');                                    // nine in the morning in Erbil
        $room = $this->room(['note' => 'Welcome to your room.']);
        $this->drawing($room);
        $room->payments()->create(['label' => 'Concept design', 'amount' => 4000, 'paid_on' => '2026-08-01']);
        $room->payments()->create(['label' => 'Permit drawings', 'amount' => 6000, 'due_on' => now()->subDays(3)->toDateString()]);

        $this->enter($room);
        // home: a welcome, what waits for them, the latest from the site
        $this->get('/room/'.$room->token)->assertOk()->assertSee('Welcome, Shilan')->assertSee('Welcome to your room.')
            ->assertSeeInOrder(['Waiting for you', 'Ground floor plan', 'A drawing to approve', 'From the site', 'Kitchen layout agreed'])
            ->assertDontSee('Foundations poured');
        $this->assertNotNull($room->fresh()->last_seen_at);
        $this->get('/room/'.$room->token)->assertSee('Good morning, Shilan')->assertDontSee('Welcome, Shilan');

        // newest first, the private one marked (on its date line, above its title)
        $this->get('/room/'.$room->token.'/progress')->assertOk()
            ->assertSeeInOrder(['Only in your room', 'Kitchen layout agreed', 'Foundations poured'])->assertSee('<textarea name="body"', false);
        $this->get('/room/'.$room->token.'/drawings')->assertOk()
            ->assertSee('Ground floor plan')->assertSee('Waiting for your decision')->assertSee('Approve');
        $this->get('/room/'.$room->token.'/payments')->assertOk()
            ->assertSee('Paid<b><bdi>$4,000</bdi></b>', false)->assertSee('Still to pay<b><bdi>$6,000</bdi></b>', false)->assertSee('Overdue since');

        // a phone-number-style PIN typed on a Kurdish keyboard works too
        $digits = strtr($room->pin, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
        $this->post('/room/'.$room->token.'/pin', ['pin' => $digits])->assertCookie($room->accessCookie());

        // a new PIN locks every phone out again
        $room->update(['pin' => $room->pin === '1111' ? '2222' : '1111']);
        $this->get('/room/'.$room->token)->assertSee('Enter your PIN');
    }

    public function test_a_page_left_open_for_hours_still_takes_the_pin(): void
    {
        $room = $this->room();
        $this->app['env'] = 'local';   // under "testing" Laravel asks no form for its token
        $this->post('/contact')->assertStatus(419);

        foreach (['', '/ku', '/ar'] as $lang) {
            $in = $this->post($lang.'/room/'.$room->token.'/pin', ['pin' => $room->pin])->assertRedirect();
            $this->assertSame('lax', $in->getCookie($room->accessCookie())->getSameSite());   // never sent with another site's form
        }
    }

    public function test_wrong_pins_are_limited_per_room(): void
    {
        $room = $this->room(['pin' => '4821']);
        $this->post('/room/'.$room->token.'/pin', ['pin' => '0000'])->assertSessionHas('pin_error', 'room_pin_wrong');
        $this->get('/room/'.$room->token)->assertSee('That PIN is not right');

        foreach (range(1, 4) as $_) {
            $this->post('/room/'.$room->token.'/pin', ['pin' => '0000']);
        }
        // even the right one now waits
        $this->post('/room/'.$room->token.'/pin', ['pin' => '4821'])
            ->assertSessionHas('pin_error', 'room_pin_locked')->assertCookieMissing($room->accessCookie());
    }

    public function test_private_updates_never_reach_the_public_site(): void
    {
        $this->get('/projects/ankawa-house')->assertOk()
            ->assertSee('Foundations poured')->assertDontSee('Kitchen layout agreed');

        ProjectUpdate::where('is_private', false)->delete();
        $this->get('/projects/ankawa-house')->assertDontSee('Kitchen layout agreed')->assertDontSee('id="progress"', false);
        $this->get('/')->assertSee('"progress":false', false);
    }

    public function test_the_client_approves_or_sends_back_a_drawing_and_the_studio_is_told(): void
    {
        $room = $this->room();
        $plan = $this->drawing($room, 'Ground floor plan');
        $facade = $this->drawing($room, 'Street facade');
        $this->enter($room);

        $this->post('/room/'.$room->token.'/drawings/'.$plan->id, ['decision' => 'approved'])
            ->assertRedirect('/room/'.$room->token.'/drawings#drawing-'.$plan->id);
        $plan->refresh();
        $this->assertSame('approved', $plan->status);
        $this->assertNotNull($plan->decided_at);
        $this->assertSame('127.0.0.1', $plan->decided_ip);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->hasTo('studio@example.com')
            && $m->headline === 'Shilan approved “Ground floor plan”');

        // a decision stands as given
        $this->post('/room/'.$room->token.'/drawings/'.$plan->id, ['decision' => 'changes', 'note' => 'Actually…']);
        $this->assertSame('approved', $plan->fresh()->status);

        // changes need saying what
        $this->post('/room/'.$room->token.'/drawings/'.$facade->id, ['decision' => 'changes'])->assertSessionHasErrors('note');
        $this->post('/room/'.$room->token.'/drawings/'.$facade->id, ['decision' => 'changes', 'note' => 'Lighter stone, please.']);
        $this->assertSame(['changes', 'Lighter stone, please.'], [$facade->fresh()->status, $facade->fresh()->decision_note]);

        $this->get('/room/'.$room->token.'/drawings')->assertSee('Approved on')->assertSee('Changes asked on')->assertSee('Lighter stone, please.');
        // the studio has one to correct, and one only to know about
        $this->assertSame([['newVersion', $facade->id], [null, $plan->id]], $this->forStudio($room)->map(fn ($i) => [$i['do'], $i['record']->id])->all());
    }

    public function test_a_corrected_drawing_takes_the_place_of_the_old_one(): void
    {
        $room = $this->room();
        $old = $this->drawing($room, 'Street facade');
        $old->update(['status' => RoomDrawing::CHANGES, 'decision_note' => 'Lighter stone, please.', 'decided_at' => now()]);
        $this->actingAs($this->admin());

        $this->tab(DrawingsRelationManager::class, $room)
            ->callTableAction('newVersion', $old, ['title' => 'Street facade', 'file_path' => UploadedFile::fake()->create('facade-b.pdf', 40, 'application/pdf')])
            ->assertHasNoTableActionErrors()->assertNotified('The new version is in the room');
        $new = $room->drawings()->where('replaces_id', $old->id)->sole();
        $this->assertCount(0, $this->forStudio($room));                          // sending it was the answer
        $this->assertSame([$new->id], $room->fresh()->forClient()->pluck('id')->all());
        $this->tab(DrawingsRelationManager::class, $room)->assertSee('Replaced')
            ->assertTableActionHidden('newVersion', $old)->assertTableActionHidden('replace', $old);    // the next one comes after the latest
        auth()->logout();

        // the client decides about the new one; the old one is folded under it, with what they said
        $this->enter($room);
        $this->get('/room/'.$room->token.'/drawings')->assertSeeInOrder(['New version', 'Waiting for your decision', 'Earlier versions', 'Lighter stone, please.']);
        $this->assertSame(1, substr_count($this->get('/room/'.$room->token.'/drawings')->getContent(), 'class="rm-item '));
        $this->post('/room/'.$room->token.'/drawings/'.$new->id, ['decision' => 'approved']);
        $this->assertSame('approved', $new->fresh()->status);

        // one that was still waiting when its new version came waits for nothing
        $late = $this->drawing($room, 'Section');
        $room->drawings()->create(['title' => 'Section', 'file_path' => 'x.pdf', 'replaces_id' => $late->id]);
        $this->post('/room/'.$room->token.'/drawings/'.$late->id, ['decision' => 'approved']);
        $this->assertTrue($late->fresh()->isPending());
        $this->assertCount(1, $room->fresh()->forClient());
    }

    public function test_the_studio_sends_a_set_of_drawings_at_once(): void
    {
        $room = $this->room();
        $this->actingAs($this->admin());
        $this->tab(DrawingsRelationManager::class, $room)
            ->callTableAction('create', null, ['note' => 'For the municipality.', 'file_path' => [
                UploadedFile::fake()->create('ground-floor_plan.pdf', 40, 'application/pdf'), UploadedFile::fake()->create('garden facade.pdf', 40, 'application/pdf'),
            ]])->assertHasNoTableActionErrors()->assertNotified('2 drawings are in the room');
        $this->assertEqualsCanonicalizing(['Ground floor plan', 'Garden facade'], $room->drawings()->pluck('title')->all());
        $this->assertSame(['For the municipality.'], $room->drawings()->reorder()->distinct()->pluck('note')->all());
    }

    public function test_the_client_comments_under_an_update_of_their_own_project_only(): void
    {
        $room = $this->room();
        $update = ProjectUpdate::where('title_en', 'Kitchen layout agreed')->sole();
        $this->enter($room);

        $this->post('/room/'.$room->token.'/updates/'.$update->id.'/comments', ['body' => 'Can the island be longer?'])
            ->assertRedirect('/room/'.$room->token.'/progress#update-'.$update->id);
        $this->assertSame('Can the island be longer?', RoomComment::sole()->body);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan commented on “Kitchen layout agreed”');

        $other = Project::create(['name' => 'Other', 'category' => 'residential', 'status' => 'Completed', 'size' => 'default', 'is_published' => true]);
        $foreign = ProjectUpdate::create(['project_id' => $other->id, 'date' => '2026-10-02', 'title_en' => 'Not yours']);
        $this->post('/room/'.$room->token.'/updates/'.$foreign->id.'/comments', ['body' => 'Hi'])->assertNotFound();

        $this->get('/room/'.$room->token.'/progress')->assertSee('Can the island be longer?');
    }

    public function test_the_client_pins_comments_on_a_drawing_and_the_studio_answers_at_the_same_spot(): void
    {
        $room = $this->room();
        $plan = $this->drawing($room);
        $url = '/room/'.$room->token.'/drawings/'.$plan->id.'/pins';

        // only the client, in their room (the viewer's fetch carries the room's cookie, as the browser does)
        $this->withCredentials();
        $this->postJson($url, ['page' => 1, 'x' => 0.5, 'y' => 0.5, 'body' => 'Hi'])->assertForbidden();
        $this->enter($room);

        $this->postJson($url, ['page' => 2, 'x' => 0.25, 'y' => 0.75, 'body' => 'Can this window be wider?'])->assertOk()
            ->assertJson(['n' => 1, 'pins' => [['n' => 1, 'page' => 2, 'x' => 0.25, 'y' => 0.75, 'msgs' => [['mine' => true, 'body' => 'Can this window be wider?']]]]]);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan pinned a comment on “Ground floor plan”'
            && $m->words === 'Can this window be wider?');

        // another spot is another pin; the same spot, the same thread
        $this->postJson($url, ['page' => 1, 'x' => 0.1, 'y' => 0.2, 'body' => 'A door here?'])->assertJson(['n' => 2]);
        $this->postJson($url, ['page' => 2, 'x' => '0.25000', 'y' => '0.75000', 'body' => 'Or a door?'])
            ->assertJson(['n' => 1])->assertJsonCount(2, 'pins.0.msgs');

        // off the page, wordless, or another room's drawing: refused
        $this->postJson($url, ['page' => 1, 'x' => 1.2, 'y' => 0.2, 'body' => 'x'])->assertUnprocessable();
        $this->postJson($url, ['page' => 0, 'x' => 0.2, 'y' => 0.2, 'body' => 'x'])->assertUnprocessable();
        $this->postJson($url, ['page' => 1, 'x' => 0.2, 'y' => 0.2, 'body' => ' '])->assertUnprocessable();
        $theirs = $this->drawing($this->room(['client_name' => 'Someone else']), 'Their plan');
        $this->postJson('/room/'.$room->token.'/drawings/'.$theirs->id.'/pins', ['page' => 1, 'x' => 0.2, 'y' => 0.2, 'body' => 'x'])->assertNotFound();

        // the room lists them under the drawing (room-pins.js draws them from its data)
        $this->get('/room/'.$room->token.'/drawings')->assertOk()
            ->assertSee('Comment on the drawing')->assertSee('Can this window be wider?')->assertSee('room-pins.js');
        $this->assertCount(3, $this->forStudio($room));

        // the studio: each listed with its number, answered at the same spot, and seen on the drawing in the preview
        $this->actingAs($this->admin());
        $first = RoomComment::where('body', 'Can this window be wider?')->sole();
        Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class])
            ->assertSee('Pin 1 on “Ground floor plan”, page 2')->assertSee('Pin 2 on “Ground floor plan”')
            ->assertSee($room->url(path: '/drawings#pins-'.$plan->id.'-1'), false)
            ->callTableAction('reply', $first, ['body' => 'Yes — 20 cm wider.']);
        $answer = RoomComment::where('body', 'Yes — 20 cm wider.')->sole();
        $this->assertTrue($answer->from_studio);
        $this->assertSame([$plan->id, 2, '0.25000', '0.75000'], [$answer->room_drawing_id, $answer->page, $answer->x, $answer->y]);
        $this->assertSame(['Can this window be wider?', 'Or a door?', 'Yes — 20 cm wider.'], $plan->fresh()->pins()[1]->pluck('body')->all());
        $this->assertSame(['A door here?', 'Or a door?'], $this->forStudio($room)->pluck('words')->all());   // only what came before the one answered is read with it

        Livewire::test(DrawingsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class])
            ->assertSee('3 pins')->assertSee($room->url(path: '/drawings#pins-'.$plan->id), false);

        // deleting the drawing takes its pins with it
        $plan->delete();
        $this->assertSame(0, RoomComment::count());
    }

    public function test_a_change_is_asked_for_priced_and_accepted_as_a_payment_stage_or_declined_with_a_reason(): void
    {
        $room = $this->room();
        $room->payments()->create(['label' => 'Concept design', 'amount' => 3000, 'sort_order' => 1]);
        $admin = $this->admin();
        $manager = fn () => Livewire::test(ChangesRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class]);
        $decide = fn (RoomChange $c, array $with) => $this->post('/room/'.$room->token.'/changes/'.$c->id, $with + ['v' => $c->fresh()->updated_at->timestamp]);
        $this->enter($room);

        // the client asks; the studio is told, and it waits for a price
        $response = $this->post('/room/'.$room->token.'/changes', ['title' => 'A wider kitchen window', 'details' => 'About 40 cm wider.']);
        $asked = RoomChange::sole();
        $response->assertRedirect('/room/'.$room->token.'/changes#change-'.$asked->id)->assertSessionHas('room_flash', 'room_change_sent');
        $this->assertSame(RoomChange::ASKED, $asked->status);
        $this->assertTrue($asked->asked_by_client);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => str_starts_with($m->headline, 'Shilan asked for a change: “A wider kitchen window”')
            && $m->words === 'About 40 cm wider.');
        $this->assertSame(['price'], $this->forStudio($room)->pluck('do')->all());
        $decide($asked, ['decision' => 'accepted']);
        $this->assertSame(RoomChange::ASKED, $asked->fresh()->status);           // nothing to accept before a price
        $this->get('/room/'.$room->token.'/changes')->assertSee('Waiting for the studio’s price')->assertDontSee('name="v"', false);

        // the studio gives it a price
        $this->actingAs($admin);
        $manager()->assertSee('Asked — needs a price')
            ->callTableAction('edit', $asked, ['price' => 500, 'extra_days' => 7, 'note' => 'The column moves too.'])
            ->assertHasNoTableActionErrors();
        auth()->logout();
        $asked->refresh();
        $this->assertSame(RoomChange::PRICED, $asked->status);
        $this->assertSame('500.00', $asked->price);
        $this->assertSame('About 40 cm wider.', $asked->details);              // their words stay theirs
        $this->assertCount(0, $this->forStudio($room));

        // the client accepts the price they were shown, once, and it is a payment stage of its own
        $this->get('/room/'.$room->token)->assertSee('A change to answer: <bdi>$500</bdi>', false);
        $this->get('/room/'.$room->token.'/changes')->assertSee('$500')->assertSee('+7</bdi> days', false)->assertSee('The column moves too.');
        $this->post('/room/'.$room->token.'/changes/'.$asked->id, ['decision' => 'accepted', 'v' => $asked->updated_at->timestamp - 60])
            ->assertSessionHas('room_flash', 'room_change_moved');
        $this->assertSame(RoomChange::PRICED, $asked->fresh()->status);
        $decide($asked, ['decision' => 'accepted'])->assertRedirect('/room/'.$room->token.'/changes#change-'.$asked->id)->assertSessionHas('room_flash', 'room_decided');
        $this->post('/room/'.$room->token.'/changes/'.$asked->id, ['decision' => 'accepted', 'v' => $asked->updated_at->timestamp]);
        $asked->refresh();
        $this->assertSame(RoomChange::ACCEPTED, $asked->status);
        $this->assertSame(2, $room->payments()->count());
        $stage = $room->payments()->get()->last();
        $this->assertSame(['Change: A wider kitchen window', '500.00', 2, $stage->id], [$stage->label, $stage->amount, $stage->sort_order, $asked->room_payment_id]);
        $this->assertCount(1, Mail::sent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan accepted the change “A wider kitchen window” — $500 (+7 days)'));
        $this->get('/room/'.$room->token.'/changes')->assertSee('Added to your payments')->assertSee('/payments#payment-'.$stage->id, false);
        $this->get('/room/'.$room->token.'/payments')->assertSee('Change: A wider kitchen window')->assertSee('Still to pay<b><bdi>$3,500</bdi></b>', false);

        // the studio offers one, with a picture; the client declines it, saying why
        $this->actingAs($admin);
        $manager()->callTableAction('create', null, ['title' => 'Marble floor in the hall', 'price' => 2400, 'extra_days' => 10])
            ->assertHasNoTableActionErrors();
        auth()->logout();
        $offer = RoomChange::where('title', 'Marble floor in the hall')->sole();
        Storage::disk('local')->put('rooms/changes/marble.jpg', 'jpeg');
        $offer->update(['file_path' => 'rooms/changes/marble.jpg', 'file_name' => 'marble.jpg']);
        $this->assertFalse($offer->asked_by_client);
        $this->get('/room/'.$room->token.'/changes/'.$offer->id)->assertOk();
        $decide($offer, ['decision' => 'declined'])->assertSessionHasErrors('note');
        $decide($offer, ['decision' => 'declined', 'note' => 'Too dear for now.']);
        $offer->refresh();
        $this->assertSame([RoomChange::DECLINED, 'Too dear for now.', null], [$offer->status, $offer->decline_note, $offer->room_payment_id]);
        $this->assertSame(2, $room->payments()->count());
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan declined the change “Marble floor in the hall”'
            && $m->words === 'Too dear for now.' && $m->tone === 'warn');
        $this->assertCount(2, $this->forStudio($room));
        $this->assertSame('1', ClientRoomResource::getNavigationBadge());

        // the studio's side: the file, and both taken off its list as read
        $this->actingAs($admin);
        $this->get(route('filament.studio-aks-panel.room-change', $offer))->assertOk();
        Livewire::test(EditClientRoom::class, ['record' => $room->getRouteKey()])
            ->assertSee('Shilan accepted “A wider kitchen window” for $500')->assertSee('Too dear for now.')
            ->call('seen', 'change', $offer->id)->assertDontSee('Too dear for now.')
            ->call('seen');
        $this->assertCount(0, $this->forStudio($room));
        $this->assertNull(ClientRoomResource::getNavigationBadge());

        // deleting the room takes the change pictures with it
        $room->fresh()->delete();
        Storage::disk('local')->assertMissing('rooms/changes/marble.jpg');
    }

    public function test_the_client_picks_a_finish_once_and_its_extra_cost_becomes_a_payment_stage(): void
    {
        $room = $this->room();
        $admin = $this->admin();
        $partner = Partner::create(['name' => 'Erbil Stone Co.', 'category' => 'stone', 'phone' => '0750 222 3344', 'is_published' => true]);

        // the studio sets it out in the admin
        $this->actingAs($admin);
        $undoFake = Repeater::fake();
        Livewire::test(ChoicesRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class])
            ->callTableAction('create', null, ['title' => 'Kitchen worktop', 'note' => 'Both come 3 cm thick.', 'options' => [
                ['name' => 'Porcelain slab', 'extra_cost' => 0],
                ['name' => 'Calacatta marble', 'extra_cost' => 800, 'partner_id' => $partner->id],
            ]])->assertHasNoTableActionErrors();
        $undoFake();
        auth()->logout();
        $choice = RoomChoice::where('title', 'Kitchen worktop')->sole();
        [$porcelain, $marble] = $choice->options->all();
        $this->assertSame(['Porcelain slab', 'Calacatta marble', $partner->id], [$porcelain->name, $marble->name, $marble->partner_id]);
        $this->assertNotNull($choice->seen_at);
        Storage::disk('local')->put('rooms/choices/marble.jpg', 'jpeg');
        $marble->update(['image_path' => 'rooms/choices/marble.jpg']);
        $other = $this->room(['client_name' => 'Someone else']);
        $theirs = $other->choices()->create(['title' => 'Tiles'])->options()->create(['name' => 'Grey', 'image_path' => 'rooms/choices/marble.jpg']);
        $v = $choice->load('options')->version();
        $pick = fn (array $with) => $this->post('/room/'.$room->token.'/choices/'.$choice->id, $with + ['v' => $v]);
        $this->enter($room);

        $this->get('/room/'.$room->token.'/choices')->assertOk()
            ->assertSee('Kitchen worktop')->assertSee('Both come 3 cm thick.')->assertSee('+$800')->assertSee('Included')
            ->assertSee('Erbil Stone Co.')->assertSee('tel:07502223344', false)->assertSee('name="option"', false);
        $this->get('/room/'.$room->token.'/choices/options/'.$marble->id)->assertOk();
        $this->get('/room/'.$room->token.'/choices/options/'.$theirs->id)->assertNotFound();   // another room's

        // only the options and prices they were shown, and only this choice's
        $pick(['option' => $marble->id, 'v' => 'stale'])->assertSessionHas('room_flash', 'room_choice_moved');
        $pick(['option' => $theirs->id])->assertStatus(422);
        $this->assertTrue($choice->fresh()->isPending());

        // the pick: final, dated, with their note, and the extra cost a payment stage of its own
        $pick(['option' => $marble->id, 'note' => 'Veins running lengthwise, please.'])
            ->assertRedirect('/room/'.$room->token.'/choices#choice-'.$choice->id)->assertSessionHas('room_flash', 'room_decided');
        $pick(['option' => $porcelain->id]);                                    // a second pick changes nothing
        $choice->refresh();
        $this->assertSame([RoomChoice::CHOSEN, $marble->id, 'Veins running lengthwise, please.'], [$choice->status, $choice->chosen_option_id, $choice->client_note]);
        $stage = $room->payments()->sole();
        $this->assertSame(['Kitchen worktop: Calacatta marble', '800.00', $stage->id], [$stage->label, $stage->amount, $choice->room_payment_id]);
        $this->assertCount(1, Mail::sent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan chose “Calacatta marble” for “Kitchen worktop” (+$800, now a payment stage)'
            && $m->words === 'Veins running lengthwise, please.'));
        $this->assertCount(1, $this->forStudio($room));
        $this->get('/room/'.$room->token.'/choices')->assertSee('Chosen on')->assertSee('Added to your payments')
            ->assertDontSee('name="option"', false);

        // the studio reopens it: the unpaid stage goes; they pick again, an included one: no stage
        $this->actingAs($admin);
        Livewire::test(ChoicesRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class])
            ->assertSee('Calacatta marble')->assertSee('Veins running lengthwise')
            ->callTableAction('reopen', $choice);
        auth()->logout();
        $this->assertTrue($choice->fresh()->isPending());
        $this->assertSame(0, $room->payments()->count());
        $pick(['option' => $porcelain->id]);
        $this->assertSame([$porcelain->id, null], [$choice->fresh()->chosen_option_id, $choice->fresh()->room_payment_id]);
        $this->assertSame(0, $room->payments()->count());

        // a paid stage is kept when it is reopened
        $choice->fresh()->reopen();
        $pick(['option' => $marble->id]);
        $room->payments()->sole()->update(['paid_on' => today()]);
        $this->assertTrue($choice->fresh()->reopen());
        $this->assertSame(1, $room->payments()->count());

        // deleting the choice takes its pictures with it
        $choice->fresh()->delete();
        Storage::disk('local')->assertMissing('rooms/choices/marble.jpg');
        $this->assertSame(0, RoomChoice::query()->whereKey($choice->id)->count());
    }

    public function test_meeting_notes_are_agreed_to_or_sent_back_corrected_and_asked_again(): void
    {
        $room = $this->room();
        $admin = $this->admin();
        $manager = fn () => Livewire::test(MeetingsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class]);
        $answer = fn (RoomMeeting $m, array $with) => $this->post('/room/'.$room->token.'/meetings/'.$m->id, $with + ['v' => $m->fresh()->updated_at->timestamp]);

        // the studio writes the notes in the admin
        $this->actingAs($admin);
        $manager()->callTableAction('create', null, ['met_on' => '2026-11-10', 'title' => 'Site visit', 'attendees' => 'Shilan, Aram',
            'decisions' => "Kitchen window 40 cm wider\n\nThe column moves left\nGrey tiles in the bathrooms"])->assertHasNoTableActionErrors();
        auth()->logout();
        $meeting = RoomMeeting::sole();
        $this->assertSame([RoomMeeting::PENDING, 3], [$meeting->status, count($meeting->decisionList())]);
        $this->assertCount(0, $this->forStudio($room));
        Storage::disk('local')->put('rooms/meetings/notes.jpg', 'jpeg');
        $meeting->update(['file_path' => 'rooms/meetings/notes.jpg', 'file_name' => 'notes.jpg']);
        $this->enter($room);

        $this->get('/room/'.$room->token.'/meetings')->assertOk()->assertSee('Please confirm these notes')->assertSee('Present: Shilan, Aram')
            ->assertSee('<li><bdi>The column moves left</bdi></li>', false)->assertSee('name="answer"', false);
        $this->get('/room/'.$room->token.'/meetings/'.$meeting->id)->assertOk();

        // only the notes they were shown; something not right needs saying what
        $this->post('/room/'.$room->token.'/meetings/'.$meeting->id, ['answer' => 'agreed', 'v' => $meeting->updated_at->timestamp - 60])
            ->assertSessionHas('room_flash', 'room_meeting_moved');
        $answer($meeting, ['answer' => 'objected'])->assertSessionHasErrors('note');
        $answer($meeting, ['answer' => 'objected', 'note' => 'It was 50 cm, not 40.'])
            ->assertRedirect('/room/'.$room->token.'/meetings#meeting-'.$meeting->id)->assertSessionHas('room_flash', 'room_decided');
        $answer($meeting, ['answer' => 'agreed']);                              // a second answer changes nothing
        $this->assertSame([RoomMeeting::OBJECTED, 'It was 50 cm, not 40.'], [$meeting->fresh()->status, $meeting->fresh()->client_note]);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan says something is not right in the notes of the meeting on 10 Nov 2026 (“Site visit”)'
            && $m->words === 'It was 50 cm, not 40.' && $m->tone === 'warn');
        $this->assertSame(['correct'], $this->forStudio($room)->pluck('do')->all());
        $this->get('/room/'.$room->token.'/meetings')->assertSee('Something was not right (')->assertDontSee('name="answer"', false);

        // the studio corrects them, and they are asked again
        $this->actingAs($admin);
        $this->get(route('filament.studio-aks-panel.room-meeting', $meeting))->assertOk();
        $manager()->assertSee('It was 50 cm, not 40.')
            ->callTableAction('edit', $meeting, ['decisions' => "Kitchen window 50 cm wider\nThe column moves left"])->assertHasNoTableActionErrors();
        auth()->logout();
        $meeting->refresh();
        $this->assertSame([RoomMeeting::PENDING, null, 0], [$meeting->status, $meeting->client_note, $this->forStudio($room)->count()]);

        $answer($meeting, ['answer' => 'agreed']);
        $this->assertSame(RoomMeeting::AGREED, $meeting->fresh()->status);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan agreed to the notes of the meeting on 10 Nov 2026 (“Site visit”)' && $m->tone === 'good');
        $this->get('/room/'.$room->token.'/meetings')->assertSee('Agreed on')->assertSee('Kitchen window 50 cm wider');
        $this->actingAs($admin);
        $manager()->assertTableActionHidden('edit', $meeting);                 // agreed notes stay as they were
        auth()->logout();

        // deleting the room takes the file with it
        $room->fresh()->delete();
        Storage::disk('local')->assertMissing('rooms/meetings/notes.jpg');
    }

    public function test_the_timeline_starts_from_the_standard_stages_and_accepted_changes_push_its_dates(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $room = $this->room();
        $admin = $this->admin();
        $manager = fn (ClientRoom $r) => Livewire::test(StagesRelationManager::class, ['ownerRecord' => $r, 'pageClass' => EditClientRoom::class]);

        // the studio starts from the standard list, in the room's language, then edits it
        $this->actingAs($admin);
        $manager($room)->callTableAction('standard')->assertTableActionHidden('standard');
        $this->assertSame(RoomStage::STANDARD['en'], $room->stages()->pluck('name')->all());
        $manager($ku = $this->room(['lang' => 'ku']))->callTableAction('standard');
        $this->assertSame('بیرۆکەی دیزاین', $ku->stages()->value('name'));
        [$concept, $permit] = $room->stages()->get()->all();
        $manager($room)
            ->callTableAction('edit', $concept, ['planned_start' => '2026-10-01', 'planned_end' => '2026-10-31', 'started_on' => '2026-10-01', 'finished_on' => '2026-11-05', 'percent' => 60])
            ->callTableAction('edit', $permit, ['planned_start' => '2026-11-06', 'planned_end' => '2026-11-30', 'started_on' => '2026-11-06', 'percent' => 40])
            ->callTableAction('create', null, ['name' => 'Landscaping', 'percent' => 0])
            ->assertHasNoTableActionErrors();
        $this->assertSame(100, $concept->fresh()->percent);                    // finished is 100%
        $this->assertSame(['Landscaping', 6], [$room->stages()->get()->last()->name, $room->stages()->get()->last()->sort_order]);

        // a change accepted on the 15th pushes what was still ahead of it; a declined one does not
        $room->changes()->create(['title' => 'Wider window', 'price' => 500, 'extra_days' => 7, 'status' => RoomChange::ACCEPTED, 'decided_at' => '2026-11-15 09:00']);
        $room->changes()->create(['title' => 'Marble', 'price' => 900, 'extra_days' => 30, 'status' => RoomChange::DECLINED, 'decided_at' => '2026-11-15 09:00']);
        $manager($room->fresh())->assertSee('+7 days from accepted changes')->assertDontSee('Late');
        auth()->logout();

        $this->enter($room);
        $this->get('/room/'.$room->token)->assertOk()->assertSee('<b dir="ltr">40%</b>', false)
            ->assertSee('<b>Permit</b>, planned to finish on 7 December 2026', false);
        $page = $this->get('/room/'.$room->token.'/progress')->assertOk()
            ->assertSee('Planned: 6 November 2026 – 7 December 2026')->assertSee('<bdi dir="ltr">+7</bdi> days from changes', false)
            ->assertSee('Planned: 1 October 2026 – 31 October 2026')->assertSee('Finished 5 November 2026')
            ->assertSee('Landscaping');
        $this->assertStringNotContainsString('rm-st--warn', $page->getContent());   // finished late is finished
        $this->assertCount(0, $room->fresh()->toWatch());

        // past its day, pushed as it was: late, for them and on the studio's list
        $this->travelTo('2026-12-09 10:00');
        $this->get('/room/'.$room->token.'/progress')->assertSee('<p class="rm-st rm-st--warn">Late</p>', false);
        $this->assertSame([['Permit', '7 Dec']], $room->fresh()->toWatch()->map(fn ($i) => [$i['name'], $i['on']->format('j M')])->all());
        $this->actingAs($admin);
        $manager($room->fresh())->assertSee('Late');
        auth()->logout();

        // every stage done: what they keep comes first
        $room->stages()->update(['percent' => 100, 'finished_on' => '2026-12-08']);
        $this->get('/room/'.$room->token)->assertSee('Your project is finished')->assertDontSee('class="rm-dim"', false);
    }

    public function test_the_documents_shelf_read_confirmations_client_uploads_and_expiry_reminders(): void
    {
        $this->travelTo('2026-11-20 10:00');
        $room = $this->room();
        $admin = $this->admin();
        $manager = fn () => Livewire::test(DocumentsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class]);

        // the studio adds them in the admin
        $this->actingAs($admin);
        $manager()->callTableAction('create', null, ['group' => 'contract', 'title' => 'Design contract', 'needs_reading' => true,
            'file_path' => UploadedFile::fake()->create('contract.pdf', 50, 'application/pdf')])->assertHasNoTableActionErrors();
        $contract = RoomDocument::sole();
        $this->assertSame(['contract.pdf', 'contract'], [$contract->file_name, $contract->group]);
        Storage::disk('local')->assertExists($contract->file_path);
        $permit = $room->documents()->create(['group' => 'permits', 'title' => 'Building permit', 'file_path' => 'rooms/documents/permit.pdf', 'expires_on' => '2026-12-10', 'seen_at' => now()]);
        $room->documents()->create(['group' => 'permits', 'title' => 'Old permit', 'file_path' => 'rooms/documents/old.pdf', 'expires_on' => '2027-06-01', 'seen_at' => now()]);
        Storage::disk('local')->put('rooms/documents/permit.pdf', "%PDF-1.4\n%%EOF");
        $this->get('/room/'.$room->token.'/documents/'.$permit->id)->assertOk();   // the studio's preview
        $this->assertNull($permit->fresh()->first_opened_at);
        auth()->logout();
        $this->assertCount(0, $this->forStudio($room));

        // the client: the shelf in its groups, the contract to confirm, the permit's expiry
        $this->enter($room);
        $this->get('/room/'.$room->token.'/documents')->assertOk()
            ->assertSeeInOrder(['Contract', 'Design contract', 'Please read it and confirm', 'Permits', 'Building permit', 'Expires 10 December 2026'], false)
            ->assertSee('action="'.url('/room/'.$room->token.'/documents/'.$contract->id.'/read').'"', false);
        $this->get('/room/'.$room->token.'/documents/'.$contract->id)->assertOk()->assertHeader('Content-Disposition', 'inline; filename=contract.pdf');
        $this->assertNotNull($contract->fresh()->first_opened_at);

        // "I have read it": once, dated, and the studio is told
        $this->post('/room/'.$room->token.'/documents/'.$contract->id.'/read')
            ->assertRedirect('/room/'.$room->token.'/documents#document-'.$contract->id)->assertSessionHas('room_flash', 'room_decided');
        $this->post('/room/'.$room->token.'/documents/'.$contract->id.'/read');
        $this->post('/room/'.$room->token.'/documents/'.$permit->id.'/read');      // not asked: nothing
        $this->assertNotNull($contract->fresh()->read_at);
        $this->assertNull($permit->fresh()->read_at);
        $this->assertCount(1, Mail::sent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan has read “Design contract”'));
        $this->get('/room/'.$room->token.'/documents')->assertSee('Read on 20 November 2026');

        // the client adds one: only a PDF or a photo
        $this->post('/room/'.$room->token.'/documents', ['doc_title' => 'Notes', 'file' => UploadedFile::fake()->create('notes.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors('file');
        $this->post('/room/'.$room->token.'/documents', ['doc_title' => 'Title deed', 'file' => UploadedFile::fake()->create('tapu.pdf', 300, 'application/pdf')])
            ->assertSessionHas('room_flash', 'room_doc_sent');
        $deed = RoomDocument::where('title', 'Title deed')->sole();
        $this->assertSame([true, 'other', 'tapu.pdf'], [$deed->from_client, $deed->group, $deed->file_name]);
        Storage::disk('local')->assertExists($deed->file_path);
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Shilan added a document: “Title deed”');
        $this->assertCount(2, $this->forStudio($room));
        $this->get('/room/'.$room->token.'/documents')->assertSeeInOrder(['Other', 'Title deed', 'From you']);

        // 30 days before it expires the studio is e-mailed, once; a new date is reminded of again
        $this->assertTrue(DocumentReminders::isDue());
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36'])
            ->get('/')->assertOk();                                              // the first visit of the day checks
        $this->assertFalse(DocumentReminders::isDue());
        $this->assertNotNull($permit->fresh()->reminded_at);
        DocumentReminders::sendIfDue();                                          // again the same day: nothing
        $this->assertCount(1, Mail::sent(RoomActivity::class, fn (RoomActivity $m) => str_starts_with($m->headline, '“Building permit” in Shilan’s room expires on 10 Dec 2026')));
        $this->assertCount(0, Mail::sent(RoomActivity::class, fn (RoomActivity $m) => str_contains($m->headline, 'Old permit')));
        $permit->refresh()->update(['expires_on' => '2026-12-15']);
        $this->assertNull($permit->reminded_at);

        // the studio's side: who opened, read and added what
        $this->actingAs($admin);
        $manager()->assertSee('Read it')->assertSee('Added it')->assertSee('Not opened yet')
            ->callTableAction('edit', $deed, ['group' => 'permits'])->assertHasNoTableActionErrors();
        $this->assertSame('permits', $deed->fresh()->group);
        $this->get(route('filament.studio-aks-panel.room-document', $deed))->assertOk();
        $this->assertSame([['Building permit', 'expires']], $room->fresh()->toWatch()->map(fn ($i) => [$i['name'], $i['text']])->all());   // within 30 days

        // deleting the room takes the files with it
        $room->fresh()->delete();
        Storage::disk('local')->assertMissing($deed->file_path);
        Storage::disk('local')->assertMissing($contract->file_path);
    }

    public function test_without_the_pin_nothing_can_be_done_or_downloaded(): void
    {
        $room = $this->room();
        $plan = $this->drawing($room);
        $update = ProjectUpdate::first();

        $this->post('/room/'.$room->token.'/drawings/'.$plan->id, ['decision' => 'approved'])->assertForbidden();
        $this->post('/room/'.$room->token.'/updates/'.$update->id.'/comments', ['body' => 'x'])->assertForbidden();
        $this->get('/room/'.$room->token.'/drawings/'.$plan->id)->assertForbidden();

        $this->enter($room);
        $this->get('/room/'.$room->token.'/drawings/'.$plan->id)->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=plan.pdf');
        $this->get('/room/'.$room->token.'/drawings/'.$plan->id.'?download=1')
            ->assertHeader('Content-Disposition', 'attachment; filename=plan.pdf');

        // closed: the link says so, and nothing more
        $room->update(['is_open' => false]);
        $this->get('/room/'.$room->token)->assertSee('This room is closed')->assertDontSee('Foundations poured');
        $this->post('/room/'.$room->token.'/drawings/'.$plan->id, ['decision' => 'approved'])->assertForbidden();
    }

    public function test_the_room_speaks_kurdish(): void
    {
        $room = $this->room(['lang' => 'ku']);
        $this->assertSame(url('/ku/room/'.$room->token), $room->url());
        $this->get('/ku/room/'.$room->token)->assertOk()
            ->assertSee('<html lang="ku" dir="rtl">', false)->assertSee('ژمارە نهێنییەکەت بنووسە')->assertSee('خانووی عەنکاوە');

        $room->update(['currency' => 'IQD']);
        $this->assertSame('12,500,000 دینار', $room->money(12500000, 'ku'));
        $this->assertSame('12,500,000 IQD', $room->money(12500000, 'en'));
    }

    public function test_the_studio_previews_without_the_pin_but_cannot_act_for_the_client(): void
    {
        $room = $this->room();
        $plan = $this->drawing($room);
        $room->changes()->create(['title' => 'A wider kitchen window', 'price' => 500]);
        $room->choices()->create(['title' => 'Kitchen worktop'])->options()->create(['name' => 'Calacatta marble']);
        $room->meetings()->create(['met_on' => '2026-11-10', 'decisions' => 'Grey tiles in the bathrooms']);
        $admin = $this->admin();
        $this->actingAs($admin);

        $at = fn (string $section) => $this->get('/room/'.$room->token.$section)->assertOk()->assertSee('Studio preview');
        $at('')->assertSee('Kitchen layout agreed')->assertSee('A wider kitchen window')->assertDontSee('class="rm-dim"', false);   // no stages, no line
        $at('/progress')->assertDontSee('<textarea name="body"', false)->assertDontSee('id="stages"', false);
        $at('/drawings')->assertDontSee('name="decision"', false);
        $at('/changes')->assertDontSee('name="decision"', false)->assertDontSee('name="details"', false);
        $at('/choices')->assertSee('Calacatta marble')->assertDontSee('name="option"', false);
        $at('/meetings')->assertSee('Grey tiles in the bathrooms')->assertDontSee('name="answer"', false);
        $at('/documents')->assertDontSee('name="doc_title"', false);
        $this->get('/room/'.$room->token.'/drawings/'.$plan->id)->assertOk();
        $this->post('/room/'.$room->token.'/drawings/'.$plan->id, ['decision' => 'approved'])->assertForbidden();
        $this->post('/room/'.$room->token.'/changes', ['title' => 'x'])->assertForbidden();
        $this->assertNull($room->fresh()->last_seen_at);

        // a browser signed in to the admin that has entered the PIN too is let in as the client
        $this->enter($room);
        $this->get('/room/'.$room->token.'/drawings')->assertDontSee('Studio preview')->assertSee('name="decision"', false);
    }

    public function test_daily_progress_is_added_in_the_room_and_stays_private(): void
    {
        $this->actingAs($this->admin());
        $room = $this->room();

        // the room lists its project's updates, and a new one is private unless switched on for the site
        $this->tab(ProgressRelationManager::class, $room)
            ->assertSee(['Foundations poured', 'Kitchen layout agreed'])
            ->callTableAction('create', null, ['date' => '2026-11-10'])->assertHasTableActionErrors(['note'])   // photos or words
            ->callMountedTableAction();
        $this->tab(ProgressRelationManager::class, $room)
            ->callTableAction('create', null, ['date' => '2026-11-10', 'title' => 'Tiles in the kitchen', 'note' => 'زەوییەکە تەواو بوو.'])
            ->assertHasNoTableActionErrors()->assertNotified('Posted in the room');

        // each text in the column of the language it is written in
        $update = ProjectUpdate::where('title_en', 'Tiles in the kitchen')->sole();
        $this->assertSame([$this->project->id, 'زەوییەکە تەواو بوو.', null], [$update->project_id, $update->note_ku, $update->note_en]);
        $this->assertTrue($update->is_private);
        $this->tab(ProgressRelationManager::class, $room)
            ->callTableAction('create', null, ['date' => '2026-11-11', 'note' => 'The scaffolding is down.', 'is_public' => true])->assertHasNoTableActionErrors();
        $this->assertFalse(ProjectUpdate::where('note_en', 'The scaffolding is down.')->sole()->is_private);

        // the client sees it and can comment under it; the public page never shows it
        auth()->logout();
        $this->enter($room);
        $this->get('/room/'.$room->token.'/progress')->assertSee('Tiles in the kitchen')->assertSee('زەوییەکە تەواو بوو.')->assertSee('/updates/'.$update->id.'/comments', false);
        $this->get('/projects/ankawa-house')->assertDontSee('Tiles in the kitchen')->assertSee('The scaffolding is down.');
    }

    public function test_the_admin_makes_a_room_sends_it_on_whatsapp_and_answers_the_client(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->get(ClientRoomResource::getUrl())->assertOk()->assertSee('No client rooms here');
        $this->get(ClientRoomResource::getUrl('create'))->assertOk();

        $room = $this->room(['lang' => 'ku']);
        $plan = $this->drawing($room);
        $update = ProjectUpdate::first();
        $room->comments()->create(['project_update_id' => $update->id, 'body' => 'When is the next visit?']);
        $plan->update(['status' => 'approved', 'decided_at' => now()]);
        $this->assertSame('1', ClientRoomResource::getNavigationBadge());

        $this->get(ClientRoomResource::getUrl('edit', ['record' => $room]))->assertOk()
            ->assertSee($room->pin)->assertSee($room->url())
            ->assertSee('https://wa.me/9647501234567?text='.rawurlencode('سڵاو Shilan، ئەمە ژووری تایبەتی تۆیە بۆ خانووی عەنکاوە'), false)
            ->assertSee(rawurlencode('ژمارە نهێنیی ژوورەکەت: '.$room->pin), false)
            ->assertSee('Shilan wrote about “Foundations poured”')->assertSee('Shilan approved “Ground floor plan”');
        // opening the page answers nothing: what waits stays on its list
        $this->assertSame('1', ClientRoomResource::getNavigationBadge());

        $comment = RoomComment::sole();
        Livewire::test(CommentsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class])
            ->assertSee('When is the next visit?')
            ->callTableAction('reply', $comment, ['body' => 'Next Tuesday at ten.']);
        $this->assertTrue(RoomComment::where('body', 'Next Tuesday at ten.')->sole()->from_studio);
        $this->assertSame(['drawing'], $this->forStudio($room)->pluck('type')->all());

        Livewire::test(DrawingsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditClientRoom::class])
            ->assertSee('Ground floor plan')->assertSee('Approved');
        $this->get(route('filament.studio-aks-panel.room-drawing', $plan))->assertOk();

        // a new PIN, a new link
        $oldToken = $room->token;
        Livewire::test(EditClientRoom::class, ['record' => $room->getRouteKey()])->callAction('newLink');
        $this->assertNotSame($oldToken, $room->fresh()->token);
        auth()->logout();
        $this->get('/room/'.$oldToken)->assertNotFound();

        // deleting the room takes its files with it, not the project
        $room->fresh()->delete();
        Storage::disk('local')->assertMissing($plan->file_path);
        $this->assertSame(2, $this->project->updates()->count());
    }

    public function test_the_studio_reads_the_newest_first(): void
    {
        $room = $this->room();
        $this->actingAs($this->admin());
        $update = $room->project->updates()->create(['date' => '2026-08-01', 'title_en' => 'Walls', 'images' => []]);
        $lists = [
            CommentsRelationManager::class => fn (string $t) => $room->comments()->create(['project_update_id' => $update->id, 'body' => $t]),
            ChoicesRelationManager::class => fn (string $t) => $room->choices()->create(['title' => $t]),
            ChangesRelationManager::class => fn (string $t) => $room->changes()->create(['title' => $t]),
            DrawingsRelationManager::class => fn (string $t) => $this->drawing($room, $t),
        ];
        foreach ($lists as $list => $make) {
            $old = $make('One');
            $this->travel(1)->minutes();
            $new = $make('Two');
            $this->tab($list, $room)->assertCanSeeTableRecords([$new, $old], inOrder: true);
        }
    }

    public function test_a_section_kept_out_of_the_room_is_closed_to_everyone(): void
    {
        $room = $this->room(['hidden_sections' => ['payments', 'documents']]);
        Storage::disk('local')->put('rooms/receipts/r.pdf', "%PDF-1.4\n%%EOF");
        $paid = $room->payments()->create(['label' => 'Concept design', 'amount' => 4000, 'paid_on' => '2026-08-01', 'receipt_path' => 'rooms/receipts/r.pdf']);
        $room->documents()->create(['group' => 'contract', 'title' => 'Design contract', 'file_path' => 'rooms/documents/c.pdf', 'needs_reading' => true]);
        $this->enter($room);

        // what is empty stays out of the menu too, except where they can start something
        $this->assertSame(['progress' => 0, 'changes' => 0], $room->fresh()->visitor()->menu());
        $this->get('/room/'.$room->token)->assertOk()->assertDontSee('Design contract')->assertSee('Nothing is waiting for you');
        $this->get('/room/'.$room->token.'/payments')->assertRedirect('/room/'.$room->token);
        $this->get('/room/'.$room->token.'/documents')->assertRedirect('/room/'.$room->token);
        $this->get('/room/'.$room->token.'/receipts/'.$paid->id)->assertForbidden();
        $this->post('/room/'.$room->token.'/documents', ['doc_title' => 'Deed', 'file' => UploadedFile::fake()->create('deed.pdf', 5, 'application/pdf')])->assertForbidden();
        $this->assertSame(1, $room->documents()->count());

        // back in the room, with everything that was in it
        $room->update(['hidden_sections' => []]);
        $this->assertSame(['progress' => 0, 'changes' => 0, 'documents' => 1, 'payments' => 0], $room->fresh()->visitor()->menu());
        $this->get('/room/'.$room->token.'/receipts/'.$paid->id)->assertOk();
    }

    public function test_a_supervisor_let_in_sees_their_sections_and_never_decides_for_the_client(): void
    {
        $room = $this->room(['pin' => '1111']);
        $karwan = $this->member($room, ['pin' => '2222']);
        $plan = $this->drawing($room);
        $change = $room->changes()->create(['title' => 'Wider window', 'price' => 500, 'status' => RoomChange::PRICED]);
        $at = '/room/'.$karwan->token;

        // a link and a PIN of their own, neither good for the client's room, nor the client's for theirs
        $this->get($at)->assertOk()->assertSee('Enter your PIN');
        $this->post($at.'/pin', ['pin' => '1111'])->assertSessionHas('pin_error', 'room_pin_wrong');
        $this->enter($karwan);
        $this->get('/room/'.$room->token)->assertSee('Enter your PIN');

        // the sections they were given, and what waits is the client's to answer
        $this->assertSame(['progress' => 0, 'drawings' => 0], $karwan->fresh()->visitor()->menu());
        $this->get($at)->assertOk()->assertSee('Welcome, Karwan')->assertSee('Post an update')
            ->assertDontSee('Waiting for you')->assertDontSee('Wider window')->assertDontSee('Nothing is waiting for you');
        $this->get($at.'/drawings')->assertSee('Waiting for Shilan')->assertDontSee('name="decision"', false);
        $this->get($at.'/drawings/'.$plan->id)->assertOk();
        foreach (['changes', 'choices', 'meetings', 'documents', 'payments'] as $section) {
            $this->get($at.'/'.$section)->assertRedirect($at);
        }
        $this->post($at.'/drawings/'.$plan->id, ['decision' => 'approved'])->assertForbidden();
        $this->post($at.'/changes', ['title' => 'A pool'])->assertForbidden();
        $this->post($at.'/changes/'.$change->id, ['decision' => 'accepted', 'v' => $change->updated_at->timestamp])->assertForbidden();
        $this->assertTrue($plan->fresh()->isPending() && $change->fresh()->isOpen());

        // the prices only with the payments
        $karwan->update(['sees' => ['changes']]);
        $this->get($at.'/changes')->assertSee('Wider window')->assertDontSee('$500');
        $karwan->update(['sees' => ['changes', 'payments']]);
        $this->get($at.'/changes')->assertSee('$500')->assertDontSee('name="decision"', false);

        // the client sees who else is in the room; let go, their link opens nothing, on their phone neither
        $this->enter($room);
        $this->get('/room/'.$room->token)->assertSee('Karwan (Site supervisor)');
        $karwan->update(['is_active' => false]);
        $this->get('/room/'.$room->token)->assertDontSee('Karwan');
        $this->get($at)->assertSee('This room is closed')->assertDontSee('Enter your PIN');
        $this->get($at.'/drawings/'.$plan->id)->assertForbidden();
        $this->post($at.'/pin', ['pin' => '2222'])->assertRedirect($at)->assertCookieMissing($karwan->accessCookie());
    }

    public function test_a_supervisor_posts_photos_from_the_site(): void
    {
        $room = $this->room();
        $karwan = $this->member($room);
        $at = '/room/'.$karwan->token;
        $theirs = '/room/'.$room->token;
        $this->enter($room);
        $this->enter($karwan);
        $photo = fn (string $name) => UploadedFile::fake()->image($name, 900, 600);

        // photos, a few words, or both; photos only
        $this->post($at.'/updates')->assertSessionHasErrors('note')->assertRedirect($at.'/progress#post');
        $this->post($at.'/updates', ['photos' => [UploadedFile::fake()->create('plan.pdf', 5, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->post($theirs.'/updates', ['note' => 'Not mine to post'])->assertForbidden();
        $this->post($at.'/updates', ['note' => ' The roof is closed. ', 'photos' => [null, $photo('a.jpg'), $photo('b.jpg')]])
            ->assertSessionHas('room_flash', 'room_post_sent')->assertRedirect($at.'/progress#update-'.ProjectUpdate::max('id'));
        $update = ProjectUpdate::where('note_en', 'The roof is closed.')->sole();
        $this->assertSame([true, false, 'Karwan', $karwan->id, 2], [$update->is_private, $update->is_waiting, $update->author_name, $update->room_member_id, count($update->images)]);
        foreach ($update->images as $img) {
            Storage::disk('public')->assertExists([$img, Project::variantRel($img, 'thumb')]);       // the light copies are made after the reply
        }
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Karwan posted an update' && $m->words === 'The roof is closed.' && count($m->photos) === 2);
        $this->assertSame([['update', null]], $this->forStudio($room)->map(fn ($i) => [$i['type'], $i['do']])->all());

        // the client sees whose it is, the public site nothing; each writes under it by name
        $this->get($theirs.'/progress')->assertSee('from Karwan, Site supervisor')->assertSee('The roof is closed.');
        $this->get('/projects/ankawa-house')->assertDontSee('The roof is closed.');
        $this->post($theirs.'/updates/'.$update->id.'/comments', ['body' => 'It looks good.']);
        $this->post($at.'/updates/'.$update->id.'/comments', ['body' => 'Tiles come on Sunday.']);
        $this->get($theirs.'/progress')->assertSeeInOrder(['You, ', 'It looks good.', 'Karwan, ', 'Tiles come on Sunday.']);
        $this->get($at.'/progress')->assertSeeInOrder(['Shilan, ', 'It looks good.', 'You, ', 'Tiles come on Sunday.']);

        // taken back by whoever posted it, within the day, with its photos
        $this->post($theirs.'/updates/'.$update->id.'/remove')->assertForbidden();
        $this->post($at.'/updates/'.ProjectUpdate::min('id').'/remove')->assertForbidden();
        $this->travel(25)->hours();
        $this->get($at.'/progress')->assertDontSee('/remove"', false);
        $this->post($at.'/updates/'.$update->id.'/remove')->assertForbidden();
        $this->travelBack();
        $this->get($at.'/progress')->assertSee('/updates/'.$update->id.'/remove"', false);
        $this->post($at.'/updates/'.$update->id.'/remove')->assertSessionHas('room_flash', 'room_post_removed');
        $this->assertNull($update->fresh());
        Storage::disk('public')->assertMissing([$update->images[0], Project::variantRel($update->images[0], 'thumb')]);

        // someone let in only to look posts nothing
        $karwan->update(['can_post' => false]);
        $this->get($at)->assertDontSee('Post an update');
        $this->post($at.'/updates', ['note' => 'One more'])->assertForbidden();
    }

    public function test_an_update_can_wait_for_the_studios_ok(): void
    {
        $room = $this->room();
        $karwan = $this->member($room, ['needs_ok' => true]);
        $at = '/room/'.$karwan->token;
        $theirs = '/room/'.$room->token;
        $this->enter($room);
        $this->enter($karwan);
        $this->post($at.'/updates', ['note' => 'The columns are poured.'])->assertSessionHas('room_flash', 'room_post_waits');
        $update = ProjectUpdate::where('note_en', 'The columns are poured.')->sole();
        Mail::assertSent(RoomActivity::class, fn (RoomActivity $m) => $m->headline === 'Karwan posted an update: it waits for your OK');

        // only whoever posted it sees it, and nobody can write under it
        $this->get($at.'/progress')->assertSee('The columns are poured.')->assertSee('Waiting for the studio');
        $this->get($theirs.'/progress')->assertDontSee('The columns are poured.');
        $this->get($theirs)->assertDontSee('The columns are poured.');
        $this->post($theirs.'/updates/'.$update->id.'/comments', ['body' => 'x'])->assertNotFound();

        // read is not OK: it waits until the studio gives it, from the room's first page
        $this->actingAs($this->admin());
        Livewire::test(EditClientRoom::class, ['record' => $room->getRouteKey()])
            ->assertSee('Karwan posted an update: it waits for your OK')->call('seen')->assertSee('it waits for your OK')
            ->call('ok', $update->id)->assertNotified('Shilan sees it now')->assertSee('Nothing waits for you in this room.');
        auth()->logout();
        $this->get($theirs.'/progress')->assertSee('The columns are poured.')->assertDontSee('Waiting for the studio');

        // the person removed, what they posted stays, with their name
        $karwan->delete();
        $this->get($at)->assertNotFound();
        $this->get($theirs.'/progress')->assertSee('from Karwan')->assertSee('The columns are poured.');
    }

    public function test_the_materials_and_codes_of_a_project(): void
    {
        $room = $this->room();
        $admin = $this->admin();
        $this->actingAs($admin);
        $shop = Partner::create(['name' => 'Erbil Stone Co.', 'category' => 'stone', 'phone' => '0750 222 3344', 'is_published' => true]);
        $list = fn (?ClientRoom $r = null) => $this->tab(MaterialsRelationManager::class, $r ?? $room);

        // typed in: a paint with its code and its shop
        $list()->callTableAction('create', null, [
            'category' => 'paint', 'brand' => 'Jotun', 'name' => 'Fenomastic, rich matt', 'code' => '1024 Timeless', 'color' => '#e8e0d0',
            'places' => ['Living room', 'Second floor'], 'supplier' => 'Zagros Paints', 'supplier_phone' => '0750 111 2233', 'details' => 'Two coats.',
        ])->assertHasNoTableActionErrors()->assertNotified('Added to the materials');
        $paint = ProjectMaterial::sole();
        $this->assertSame($this->project->id, $paint->project_id);

        // brought in: what the client chose, once, with a picture of its own
        Storage::disk('local')->put('rooms/choices/marble.jpg', 'jpeg');
        $choice = $room->choices()->create(['title' => 'Kitchen worktop']);
        $marble = $choice->options()->create(['name' => 'Calacatta marble', 'image_path' => 'rooms/choices/marble.jpg', 'partner_id' => $shop->id]);
        $choice->update(['status' => RoomChoice::CHOSEN, 'chosen_option_id' => $marble->id]);
        $list()->callTableAction('bringChoices', null, ['category' => [$marble->id => 'kitchen'], 'places' => [$marble->id => ['Kitchen']]])
            ->assertNotified('1 material added')->assertTableActionHidden('bringChoices');
        $worktop = ProjectMaterial::where('category', 'kitchen')->sole();
        $choice->delete();
        Storage::disk('local')->assertMissing('rooms/choices/marble.jpg');
        Storage::disk('local')->assertExists($worktop->image_path);
        $this->get(route('filament.studio-aks-panel.room-material', [$worktop, 'image']))->assertOk();
        $this->get(route('filament.studio-aks-panel.room-material', [$worktop, 'file']))->assertNotFound();

        // carried to the next project, with files of its own; its warranty was for the first
        $worktop->update(['warranty_until' => '2031-01-01']);
        $next = Project::create(['name' => 'Second House', 'category' => 'residential']);
        $other = ClientRoom::create(['project_id' => $next->id, 'client_name' => 'Dilan', 'lang' => 'en']);
        $list($other)->callTableAction('copyFrom', null, ['from' => $this->project->id, 'materials' => [$paint->id, $worktop->id]])->assertNotified('2 materials added');
        [$paint2, $worktop2] = $next->materialsUsed()->get()->all();
        $this->assertSame(['1024 Timeless', ['Living room', 'Second floor']], [$paint2->code, $paint2->places]);
        $this->assertNull($worktop2->warranty_until);
        $worktop2->delete();
        Storage::disk('local')->assertMissing($worktop2->image_path);
        Storage::disk('local')->assertExists($worktop->image_path);
        auth()->logout();

        // the client finds it: the colour, the code to copy, where it is, who sells it
        $page = fn (string $lang = '') => $this->get($lang.'/room/'.$room->token.'/materials')->assertOk();
        $this->enter($room);
        $page()->assertSee('Jotun Fenomastic, rich matt')->assertSee('data-copy="1024 Timeless"', false)->assertSee('--c:#e8e0d0', false)
            ->assertSee('Living room, Second floor')->assertSee('Zagros Paints')->assertSee('tel:+9647501112233', false)
            ->assertSee('Calacatta marble')->assertSee('Erbil Stone Co.')->assertSee('Warranty until')->assertSee('Print the list');
        $this->get('/room/'.$room->token.'/materials/'.$worktop->id.'/image')->assertOk();
        $this->get('/room/'.$room->token.'/materials/'.$paint2->id.'/image')->assertNotFound();      // another project's
        $this->get('/room/'.$other->token.'/materials/'.$worktop->id.'/image')->assertForbidden();   // nor without its PIN

        // the kinds and the rooms in the reader's language, and found by a word in any
        $kitchen = \App\Support\Rooms::label('kitchen', 'ku');
        $page('/ku')->assertSee(ProjectMaterial::categories('ku')['paint'])->assertSee($kitchen);
        foreach (['calacatta', 'erbil stone', 'kitchen', $kitchen] as $word) {
            $this->assertStringContainsString($word, $worktop->fresh()->searchText());
        }

        // a colour goes into the page's styles only as a colour
        $paint->update(['color' => 'red;x:y']);
        $page()->assertDontSee('red;x:y', false);
    }

    public function test_the_counts_in_the_list_say_the_same_as_the_room_itself(): void
    {
        $update = ProjectUpdate::first();
        $doc = ['group' => 'contract', 'title' => 'Contract', 'file_path' => 'x.pdf'];
        $post = fn ($r, $with) => ProjectUpdate::create($with + ['project_id' => $r->project_id, 'date' => today(), 'note_en' => 'x', 'is_private' => true, 'room_member_id' => $this->member($r)->id, 'author_name' => 'Karwan']);
        $drawing = fn ($r, $with = []) => $r->drawings()->create($with + ['title' => 'Plan', 'file_path' => 'x.pdf']);
        $change = fn ($r, $with) => $r->changes()->create($with + ['title' => 'Window', 'price' => 5, 'decided_at' => now()]);
        $meeting = fn ($r, $with = []) => $r->meetings()->create($with + ['met_on' => today(), 'decisions' => 'x', 'decided_at' => now()]);

        // what is in a room => [things for the studio, things for the client]
        foreach ([
            'nothing' => [0, 0, fn () => null],
            'a comment' => [1, 0, fn ($r) => $r->comments()->create(['project_update_id' => $update->id, 'body' => 'x'])],
            'a comment read' => [0, 0, fn ($r) => $r->comments()->create(['project_update_id' => $update->id, 'body' => 'x', 'seen_at' => now()])],
            'the studio’s own comment' => [0, 0, fn ($r) => $r->comments()->create(['project_update_id' => $update->id, 'body' => 'x', 'from_studio' => true])],
            'a drawing to approve' => [0, 1, fn ($r) => $drawing($r)],
            'a drawing approved' => [1, 0, fn ($r) => $drawing($r, ['status' => RoomDrawing::APPROVED])],
            'a drawing sent back' => [1, 0, fn ($r) => $drawing($r, ['status' => RoomDrawing::CHANGES])],
            'its new version' => [0, 1, fn ($r) => $drawing($r, ['replaces_id' => $drawing($r, ['status' => RoomDrawing::CHANGES, 'seen_at' => now()])->id])],
            'one replaced while it waited' => [0, 1, fn ($r) => $drawing($r, ['replaces_id' => $drawing($r)->id])],
            'and its new version approved' => [1, 0, fn ($r) => $drawing($r, ['replaces_id' => $drawing($r)->id, 'status' => RoomDrawing::APPROVED])],
            'a change asked for, read' => [1, 0, fn ($r) => $change($r, ['status' => RoomChange::ASKED, 'seen_at' => now()])],
            'a change priced' => [0, 1, fn ($r) => $change($r, ['status' => RoomChange::PRICED])],
            'a change accepted' => [1, 0, fn ($r) => $change($r, ['status' => RoomChange::ACCEPTED])],
            'a change declined, read' => [0, 0, fn ($r) => $change($r, ['status' => RoomChange::DECLINED, 'seen_at' => now()])],
            'a choice' => [0, 1, fn ($r) => $r->choices()->create(['title' => 'Tiles'])],
            'a choice made' => [1, 0, fn ($r) => $r->choices()->create(['title' => 'Tiles', 'status' => RoomChoice::CHOSEN, 'decided_at' => now()])],
            'meeting notes' => [0, 1, fn ($r) => $meeting($r)],
            'notes not right, read' => [1, 0, fn ($r) => $meeting($r, ['status' => RoomMeeting::OBJECTED, 'seen_at' => now()])],
            'notes agreed to' => [1, 0, fn ($r) => $meeting($r, ['status' => RoomMeeting::AGREED])],
            'a document' => [0, 0, fn ($r) => $r->documents()->create($doc)],
            'a document to read' => [0, 1, fn ($r) => $r->documents()->create($doc + ['needs_reading' => true])],
            'a document read' => [1, 0, fn ($r) => $r->documents()->create($doc + ['needs_reading' => true, 'read_at' => now()])],
            'a document of theirs' => [1, 0, fn ($r) => $r->documents()->create($doc + ['from_client' => true])],
            'an update posted' => [1, 0, fn ($r) => $post($r, [])],
            'an update read' => [0, 0, fn ($r) => $post($r, ['seen_at' => now()])],
            'an update waiting for the OK, read' => [1, 0, fn ($r) => $post($r, ['is_waiting' => true, 'seen_at' => now()])],
        ] as $what => [$studio, $client, $make]) {
            $room = $this->room();
            $make($room);
            $counts = fn () => [$room->fresh()->forStudio()->count(), $room->fresh()->forClient()->count(),
                ClientRoom::withUnseen()->whereKey($room->id)->exists(), ClientRoom::withWaiting()->whereKey($room->id)->exists()];
            $this->assertSame([$studio, $client, $studio > 0, $client > 0], $counts(), $what);

            // in a section kept out of the room, nothing waits for the client
            $room->update(['hidden_sections' => array_keys(RoomVisitor::SECTIONS)]);
            $this->assertSame([$studio, 0, $studio > 0, false], $counts(), $what.', kept out');
        }
    }

    public function test_the_studio_answers_and_adds_everything_from_the_rooms_first_page(): void
    {
        $room = $this->room(['last_seen_at' => now()]);
        $plan = $this->drawing($room);
        $plan->update(['status' => RoomDrawing::CHANGES, 'decision_note' => 'A bigger kitchen.', 'decided_at' => now()]);
        $asked = $room->changes()->create(['title' => 'A pool', 'status' => RoomChange::ASKED, 'asked_by_client' => true]);
        $notes = $room->meetings()->create(['met_on' => '2026-11-10', 'decisions' => 'Grey tiles', 'status' => RoomMeeting::OBJECTED, 'client_note' => 'White tiles.', 'decided_at' => now()]);
        $comment = $room->comments()->create(['project_update_id' => ProjectUpdate::first()->id, 'body' => 'When is the next visit?']);
        $room->documents()->create(['group' => 'other', 'title' => 'Title deed', 'file_path' => 'x.pdf', 'from_client' => true]);
        $someone = $this->room(['client_name' => 'Someone else']);
        $theirs = $someone->comments()->create(['project_update_id' => ProjectUpdate::first()->id, 'body' => 'Not from this room']);
        $pdf = fn (string $name) => UploadedFile::fake()->create($name, 20, 'application/pdf');
        $this->actingAs($this->admin());
        $page = Livewire::test(EditClientRoom::class, ['record' => $room->getRouteKey()])->assertOk();

        // each answered where it is listed; nothing of another room can be
        $page->assertSee(['A bigger kitchen.', 'Shilan asked for a change: “A pool”', 'White tiles.', 'When is the next visit?', 'Shilan added “Title deed”'])
            ->callAction('newVersion', ['title' => 'Ground floor plan', 'file_path' => $pdf('plan-b.pdf')], ['id' => $plan->id])
            ->callAction('price', ['price' => 9000, 'extra_days' => 30], ['id' => $asked->id])
            ->callAction('correct', ['decisions' => 'White tiles'], ['id' => $notes->id])
            ->callAction('reply', ['body' => 'On Tuesday.'], ['id' => $comment->id])
            ->assertHasNoActionErrors()
            ->call('seen')->assertSee('Nothing waits for you in this room.');
        $this->assertSame(['drawing', 'change', 'meeting'], $room->fresh()->forClient()->pluck('type')->all());
        $this->assertSame([true, 'On Tuesday.'], array_values($room->comments()->get()->last()->only(['from_studio', 'body'])));
        try {
            $page->callAction('reply', ['body' => 'x'], ['id' => $theirs->id]);
            $this->fail('Another room’s comment could be answered from here.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertSame(1, $someone->comments()->count());
        }

        // and anything new is added from the same page
        $page = Livewire::test(EditClientRoom::class, ['record' => $room->getRouteKey()]);
        $undoFake = Repeater::fake();
        foreach ([
            'addUpdate' => [['note' => 'The walls are up.'], 'progress'],
            'addDrawings' => [['file_path' => [$pdf('section a.pdf')]], 'drawings'],
            'addChoice' => [['title' => 'Tiles', 'options' => [['name' => 'White', 'extra_cost' => 0], ['name' => 'Grey', 'extra_cost' => 0]]], 'choices'],
            'addChange' => [['title' => 'A wider window', 'price' => 500], 'changes'],
            'addMeeting' => [['met_on' => '2026-11-20', 'decisions' => "One\nTwo"], 'meetings'],
            'addMaterial' => [['category' => 'wood', 'name' => 'Oak'], 'materials'],
            'addDocument' => [['group' => 'contract', 'file_path' => $pdf('design_contract.pdf')], 'documents'],
            'addPayment' => [['label' => 'Concept design', 'amount' => 4000], 'payments'],
            'addPerson' => [['name' => 'Karwan', 'phone' => '0750 765 4321'], 'members'],
        ] as $add => [$data, $of]) {
            $before = $room->{$of}()->count();
            $page->callAction($add, $data)->assertHasNoActionErrors();
            $this->assertSame($before + 1, $room->{$of}()->count(), $add);
        }
        $undoFake();
        $this->assertSame('Design contract', $room->documents()->where('group', 'contract')->sole()->title);      // from the file's name
        $karwan = $room->members()->sole();
        $this->assertSame(['supervisor', true, false, RoomMember::SEES], [$karwan->role, $karwan->can_post, $karwan->needs_ok, $karwan->sees]);

        // every section opens, with all of that in it
        foreach (['', ...array_keys(ClientRoomResource::getRelations()), 'settings'] as $tab) {
            $this->get(ClientRoomResource::getUrl('edit', ['record' => $room, 'relation' => $tab]))->assertOk();
        }
        $this->tab(MembersRelationManager::class, $room)->assertSee('Karwan')->assertSee($karwan->pin);

        // paid, with a receipt that was already there
        $stage = $room->payments()->sole();
        $stage->update(['receipt_path' => 'rooms/receipts/a.pdf']);
        $this->tab(PaymentsRelationManager::class, $room)->callTableAction('paid', $stage, ['paid_on' => '2026-11-21'])->assertHasNoTableActionErrors();
        $this->assertSame(['2026-11-21', 'rooms/receipts/a.pdf'], [$stage->refresh()->paid_on->toDateString(), $stage->receipt_path]);
        $page->callAction('delete')->assertRedirect(ClientRoomResource::getUrl());
        $this->assertNull($room->fresh());
        $this->assertNotNull($this->project->fresh());
    }

    public function test_every_page_opens_in_the_three_languages_and_keeps_its_thank_you(): void
    {
        $room = $this->room();
        $plan = $this->drawing($room);
        $room->addStandardStages();
        $room->choices()->create(['title' => 'Tiles'])->options()->createMany([['name' => 'White'], ['name' => 'Grey', 'extra_cost' => 200]]);
        $room->changes()->create(['title' => 'Window', 'price' => 500, 'extra_days' => 3, 'status' => RoomChange::PRICED]);
        $room->meetings()->create(['met_on' => '2026-11-10', 'decisions' => "One\nTwo", 'attendees' => 'Shilan, Aram']);
        $room->documents()->create(['group' => 'contract', 'title' => 'Contract', 'file_path' => 'x.pdf', 'needs_reading' => true, 'expires_on' => '2027-01-01']);
        $room->payments()->create(['label' => 'Concept design', 'amount' => 4000]);
        ProjectMaterial::create(['project_id' => $this->project->id, 'category' => 'wood', 'name' => 'Oak', 'code' => 'H1334']);
        $this->enter($room);

        foreach (['en' => '', 'ku' => '/ku', 'ar' => '/ar'] as $lang => $prefix) {
            foreach (['', ...array_map(fn ($s) => '/'.$s, array_keys(RoomVisitor::SECTIONS))] as $path) {
                $this->get($prefix.'/room/'.$room->token.$path)->assertOk()
                    ->assertSee('<html lang="'.$lang.'" dir="'.($lang === 'en' ? 'ltr' : 'rtl').'">', false)
                    ->assertSee($prefix.'/room/'.$room->token.'/materials', false);       // the menu stays in the language
            }
        }

        // a long PDF still loading between an answer and the page after it does not use up its "Thank you"
        $this->post('/room/'.$room->token.'/drawings/'.$plan->id, ['decision' => 'approved']);
        $this->get('/room/'.$room->token.'/drawings/'.$plan->id)->assertOk();
        $this->get('/room/'.$room->token.'/drawings')->assertSee('Thank you — the studio has been told.');
        $this->get('/room/'.$room->token.'/drawings')->assertDontSee('Thank you — the studio has been told.');
    }
}
