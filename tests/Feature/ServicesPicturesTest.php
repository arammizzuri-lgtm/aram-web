<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageSiteContent;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ServicesPicturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_pictures_chosen_in_the_admin_are_saved_in_order_and_shown_in_turn(): void
    {
        Storage::fake('public');
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']));

        Livewire::withQueryParams(['section' => 'services'])->test(ManageSiteContent::class)
            ->set('data.services_imgs_1', [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600)])
            ->call('save')->assertHasNoErrors();

        $saved = json_decode(SiteSetting::get('services_imgs_1'), true);
        $this->assertCount(2, $saved);
        $this->assertStringStartsWith('services/', $saved[0]);

        // reopening the section shows them again
        Livewire::withQueryParams(['section' => 'services'])->test(ManageSiteContent::class)
            ->assertSet('data.services_imgs_1', fn ($v) => count($v) === 2);

        $this->get('/')->assertOk()
            ->assertSee('data-rotate', false)
            ->assertSee('storage/'.$saved[1], false);
    }
}
