<?php

namespace Tests\Feature;

use App\Filament\Pages\ProjectGrid;
use App\Models\GridLayout;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Project Grid's tools: hide from the homepage, a cover picked in place, kept layouts. */
class ProjectGridToolsTest extends TestCase
{
    use RefreshDatabase;

    private function project(string $name, array $imgs = ['https://ex.com/a.jpg', 'https://ex.com/b.jpg']): Project
    {
        return Project::create(['name' => $name, 'imgs' => $imgs, 'categories' => ['residential'], 'status' => 'Completed', 'size' => 'default']);
    }

    public function test_save_hides_from_the_homepage_and_sets_only_an_own_photo_as_cover(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']));
        $a = $this->project('Alpha House');
        $b = $this->project('Beta House');

        Livewire::test(ProjectGrid::class)->call('saveLayout', [
            ['id' => $b->id, 'size' => 'large', 'cover' => 'https://ex.com/b.jpg', 'home' => true],
            ['id' => $a->id, 'size' => 'bogus', 'cover' => 'https://evil.example/x.jpg', 'home' => false],
        ]);

        $a->refresh();
        $b->refresh();
        $this->assertFalse($a->on_home);
        $this->assertSame('default', $a->size);
        $this->assertNotSame('https://evil.example/x.jpg', $a->cover);
        $this->assertSame('https://ex.com/b.jpg', $b->cover);
        $this->assertLessThan($a->sort_order, $b->sort_order);

        // hidden from the rows, still published
        $this->get('/')->assertOk()
            ->assertSee('data-name="Beta House"', false)
            ->assertDontSee('data-name="Alpha House"', false);
    }

    public function test_layouts_are_kept_by_name_and_forgotten(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']));
        $a = $this->project('Alpha House');

        $page = Livewire::test(ProjectGrid::class)
            ->call('keepLayout', 'Summer', [['id' => $a->id, 'size' => 'wide', 'x' => 120, 'home' => false]])
            ->call('keepLayout', 'Summer', [['id' => $a->id, 'size' => 'small']]);

        $this->assertSame(1, GridLayout::count());
        $tiles = GridLayout::first()->tiles;
        $this->assertSame('small', $tiles[0]['size']);

        $page->call('forgetLayout', GridLayout::first()->id);
        $this->assertSame(0, GridLayout::count());
    }
}
