<?php

namespace Tests\Feature;

use App\Filament\AdminMenu;
use App\Filament\AdminSearch;
use App\Filament\Pages\ManageSiteContent;
use App\Filament\Pages\PhotoRooms;
use App\Filament\Pages\Tasks;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\ClientRooms\ClientRoomResource;
use App\Filament\Resources\Essays\Pages\CreateEssay;
use App\Filament\Resources\Essays\Pages\EditEssay;
use App\Filament\Resources\Greetings\Pages\CreateGreeting;
use App\Filament\Resources\Projects\Pages\EditProject;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Widgets\LatestActivity;
use App\Filament\Widgets\StudioStatsOverview;
use App\Filament\Widgets\VisitsChart;
use App\Models\Category;
use App\Models\ClientRoom;
use App\Models\ContactMessage;
use App\Models\Essay;
use App\Models\Project;
use App\Models\Task;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\DashboardRange;
use App\Support\SiteText;
use App\Support\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** What the admin does beyond Filament: its menu and search, the home page's figures, and its long forms. */
class AdminDesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']));
    }

    protected function tearDown(): void
    {
        Translator::$using = null;
        parent::tearDown();
    }

    private function project(array $attrs = []): Project
    {
        return Project::create($attrs + [
            'name' => 'Garden House', 'category' => 'residential', 'status' => 'Completed', 'size' => 'default', 'is_published' => true,
            'imgs' => ['https://example.com/a.jpg'],
        ]);
    }

    /* ---- the menu and the search ---- */

    public function test_a_page_is_found_by_its_name_its_place_or_the_words_people_use(): void
    {
        $labels = fn (string $typed) => array_column(AdminMenu::find($typed), 'label');

        $this->assertSame(['Broken links'], $labels('404'));
        $this->assertSame(['E-mail alerts'], $labels('smtp'));
        $this->assertSame(['Cost estimator'], $labels('PRICE'));          // the beginning of a word, in any case
        $this->assertSame(['Client quotes', 'Review links'], $labels('reviews'));
        $this->assertSame(['Categories'], $labels('projects cat'));       // every word typed has to be there
        $this->assertSame([], $labels('  '));
        $this->assertSame([], $labels('zzqx'));
    }

    public function test_the_search_goes_to_pages_records_and_the_words_on_the_website(): void
    {
        $this->project(['name' => 'Citadel View Hotel']);
        $found = (new AdminSearch)->getResults('citadel')->getCategories();

        $this->assertSame('Go to', $found->keys()->first());
        $this->assertStringContainsString('Citadel View Hotel', (string) $found['Projects']->first()->title);
        $this->assertStringContainsString('find=citadel', $found['Site content'][0]->url);
        $this->assertTrue((new AdminSearch)->getResults('zzqx-nothing')->getCategories()->isEmpty());
    }

    public function test_a_list_shows_the_pages_of_its_place_and_a_record_the_way_back(): void
    {
        $this->get('/studio-aks-panel/categories')->assertOk()->assertSeeInOrder(['All projects', 'Homepage grid', 'Photos by room', 'Categories', 'Statuses']);

        $page = $this->get(ProjectResource::getUrl('edit', ['record' => $this->project()]))->assertOk()
            ->assertSee('class="am-back"', false)->getContent();
        $this->assertStringContainsString('Live', strip_tags($page));
        $this->get(ProjectResource::getUrl('edit', ['record' => $this->project(['name' => 'Draft', 'is_published' => false])]))
            ->assertSeeInOrder(['Draft', 'Hidden']);
    }

    /* ---- the home page ---- */

    public function test_a_period_is_compared_with_the_same_number_of_days_before_it(): void
    {
        $this->travelTo('2026-12-25 12:00');
        [$from, $to] = DashboardRange::before(['range' => '7']);
        $this->assertSame(['2026-12-12', '2026-12-18'], [$from->toDateString(), $to->toDateString()]);
        $this->assertSame(7, DashboardRange::days($from, $to));

        // one's own dates, given either way round; a year may still be running, so it has none
        [$from, $to] = DashboardRange::before(['range' => 'custom', 'startDate' => '2026-12-10', 'endDate' => '2026-12-01']);
        $this->assertSame(['2026-11-21', '2026-11-30'], [$from->toDateString(), $to->toDateString()]);
        $this->assertNull(DashboardRange::before(['range' => 'year_2026']));

        $this->assertSame('+50%', StudioStatsOverview::change(30, 20));
        $this->assertSame('-25%', StudioStatsOverview::change(15, 20));
        $this->assertSame('+3', StudioStatsOverview::change(5, 2));       // of so few, a percentage says too much
        $this->assertNull(StudioStatsOverview::change(5, 0));
        $this->assertNull(StudioStatsOverview::change(5, 5));
        $this->assertNull(StudioStatsOverview::change(5, null));
    }

    public function test_the_chart_has_round_steps_and_four_lines_at_most(): void
    {
        $this->assertSame([1, 1, 2, 5, 10, 50, 1000], array_map(VisitsChart::step(...), [0, 4, 5, 17, 40, 163, 4000]));
    }

    public function test_the_latest_activity_is_newest_first_from_the_site_and_the_rooms(): void
    {
        $this->travelTo('2026-12-20 09:00');
        ContactMessage::create(['name' => 'Shilan', 'email' => 'a@x.test', 'message' => 'Hello']);
        $this->travelTo('2026-12-21 09:00');
        $room = ClientRoom::create(['project_id' => $this->project()->id, 'client_name' => 'Kak Azad']);
        $room->changes()->create(['title' => 'A wider door', 'asked_by_client' => true]);
        $this->travelTo('2026-12-22 09:00');
        Testimonial::create(['person_name' => 'Naz', 'quote_en' => 'Good', 'from_client' => true, 'is_published' => false, 'submitted_at' => now()]);

        $items = Livewire::test(LatestActivity::class)->viewData('items');
        $this->assertSame(['Naz sent a review', 'Kak Azad asked for a change: “A wider door”', 'Shilan sent an enquiry'],
            $items->pluck('text')->map(fn (string $t) => preg_replace('/[\x{2068}\x{2069}]/u', '', $t))->all());
        $this->assertSame('Not live yet', $items[0]['about']);
        $this->assertSame(ClientRoomResource::getUrl('edit', ['record' => $room]), $items[1]['url']);
    }

    public function test_a_task_opens_from_a_link(): void
    {
        $task = Task::create(['title' => 'Call the engineer', 'due_at' => now()]);
        $this->get(Tasks::openUrl($task))->assertOk();
        $this->assertStringContainsString('action=openTask', Tasks::openUrl($task));
        Livewire::test(Tasks::class)->mountAction('openTask', ['task' => $task->id])->assertActionDataSet(['title' => 'Call the engineer']);
    }

    public function test_a_delete_says_whether_it_can_come_back(): void
    {
        $project = $this->project();
        Livewire::test(EditProject::class, ['record' => $project->getKey()])->mountAction('delete')
            ->assertMountedActionModalSee(['Move the project “Garden House” to the trash?', 'To bring it back: Filter, then Trash.', 'Move to trash'])
            ->callMountedAction()->assertNotified('Moved to the trash');
        $this->assertTrue($project->fresh()->trashed());

        // a category that is in use says so; one that is not is gone for good
        $used = Category::create(['key' => 'garden', 'name' => 'Gardens']);
        $this->project(['name' => 'Two', 'categories' => ['garden']]);
        Livewire::test(EditCategory::class, ['record' => $used->getKey()])->mountAction('delete')
            ->assertMountedActionModalSee(['Delete the category “Gardens”?', 'One project uses it: give it another one first.']);
        Livewire::test(EditCategory::class, ['record' => Category::create(['key' => 'empty', 'name' => 'Empty'])->getKey()])->mountAction('delete')
            ->assertMountedActionModalSee('It is gone for good.');
    }

    /* ---- the forms ---- */

    private function essay(): Essay
    {
        return Essay::create(['date' => '2026-11-20', 'title_en' => 'Building with earth', 'is_published' => true, 'sections' => [
            ['type' => 'text', 'data' => ['layout' => 'standard', 'heading_en' => 'The wall', 'body_en' => 'A wall of mud brick.']],
            ['type' => 'quote', 'data' => ['text_en' => 'Earth breathes.', 'source_en' => 'A mason']],
        ]]);
    }

    public function test_the_fields_of_a_closed_section_are_drawn_when_it_is_opened_and_kept_when_it_is_not(): void
    {
        $essay = $this->essay();
        $page = Livewire::test(EditEssay::class, ['record' => $essay->getKey()]);
        [$text, $quote] = array_map(fn (string $key) => "data.sections.{$key}.data", array_keys($page->get('data.sections')));

        $page->assertSee('The wall')->assertSee('Opening…')
            ->assertDontSee("{$quote}.source_en", false)
            ->assertSet('closedSections', [$text => true, $quote => true]);

        $page->call('openSection', $quote, 'form.sections')->assertSet('closedSections', [$text => true, $quote => false]);
        $page->refresh()->assertSee("{$quote}.source_en", false)->assertDontSee("{$text}.heading_ku", false);

        // a word changed in the open one is saved, and the closed one is as it was
        $page->set("{$quote}.source_en", 'A builder')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['The wall', 'A builder'], [$essay->fresh()->sections[0]['data']['heading_en'], $essay->fresh()->sections[1]['data']['source_en']]);
        $this->assertSame('A wall of mud brick.', $essay->fresh()->sections[0]['data']['body_en']);
    }

    public function test_after_a_save_the_form_shows_the_languages_that_were_filled_in(): void
    {
        $essay = $this->essay();
        Translator::$using = fn (array $items) => collect($items)->map(fn ($i, $col) => "[$col]")->all();

        Livewire::test(EditEssay::class, ['record' => $essay->getKey()])
            ->fillForm(['title_en' => 'Building with earth and lime', 'title_ar' => 'بالطين'])
            ->call('save')->assertHasNoFormErrors()
            ->assertSet('data.title_ku', '[title_ku]')->assertSet('data.title_ar', 'بالطين');
        $this->assertSame('[title_ku]', $essay->fresh()->title_ku);
    }

    public function test_a_field_says_which_language_it_is_unless_something_in_it_is_wrong(): void
    {
        $page = Livewire::test(CreateCategory::class)
            ->assertSee('data-l="en"', false)->assertSee('data-l="ku"', false)->assertSee('data-l="ar"', false)
            ->assertSee('class="am-lang"', false);
        // with another language chosen, a field that stops the save still has to be seen
        $page->call('create')->assertHasFormErrors(['name'])->assertDontSee('data-l="en"', false)->assertSee('data-l="ku"', false);
    }

    public function test_every_date_has_the_same_calendar_and_an_optional_one_can_be_emptied(): void
    {
        // the last word of amDate (shell/head) says whether the calendar has "Clear"
        Livewire::test(CreateGreeting::class)->assertSee('amDate($data, $refs.panel, true)', false)->assertDontSee('type="date"', false);
        Livewire::test(CreateEssay::class)->assertSee('amDate($data, $refs.panel, false)', false)->assertSee('Choose a date');
    }

    public function test_a_text_of_the_website_is_found_and_saved_in_its_section(): void
    {
        $key = array_key_first(SiteText::tabs()['Footer']);
        $this->assertContains($key, ManageSiteContent::matches(mb_strtoupper(SiteText::en($key))));
        $this->assertSame([], ManageSiteContent::matches(' '));

        $other = SiteText::ku($key);
        Livewire::withQueryParams(['section' => 'footer'])->test(ManageSiteContent::class)
            ->set("data.{$key}_en", 'Drawn in Erbil')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['Drawn in Erbil', $other], [SiteText::en($key), SiteText::ku($key)]);
    }

    public function test_photos_by_room_shows_a_screenful_at_a_time(): void
    {
        $this->project(['imgs' => array_map(fn (int $n) => "https://example.com/{$n}.jpg", range(1, 30))]);

        $page = Livewire::test(PhotoRooms::class)->assertSee('Show more (6 left)');
        $this->assertSame(24, substr_count($page->html(), 'class="aram-card pr-card"'));
        $page->set('limit', 48)->assertDontSee('Show more');
        $this->assertSame(30, substr_count($page->html(), 'class="aram-card pr-card"'));
        $page->set('show', 'all')->assertSet('limit', 24);   // another list starts at its beginning
    }
}
