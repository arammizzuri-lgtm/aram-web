<?php

namespace Tests\Feature;

use App\Models\Essay;
use App\Models\Project;
use App\Models\User;
use App\Support\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TranslatorTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Translator::$using = null;
        parent::tearDown();
    }

    public function test_saving_fills_only_the_empty_languages_from_the_english(): void
    {
        $asked = [];
        Translator::$using = function (array $items) use (&$asked) {
            $asked = $items;

            return collect($items)->map(fn ($i, $col) => "[$col]")->all();
        };

        $essay = Essay::create(['title_en' => 'Roofs', 'title_ar' => 'أسطح', 'summary_en' => 'Hot in summer', 'date' => '2026-12-01']);

        $this->assertSame(['title_ku', 'summary_ku', 'summary_ar'], array_keys($asked));
        $this->assertSame('Roofs', $asked['title_ku']['text']);
        $this->assertSame('[title_ku]', $essay->title_ku);
        $this->assertSame('أسطح', $essay->title_ar);   // written by hand: kept
        $this->assertSame('[summary_ar]', $essay->summary_ar);
    }

    public function test_kurdish_alone_is_translated_into_english_and_arabic(): void
    {
        Translator::$using = fn (array $items) => collect($items)->map(fn ($i) => $i['from'][0].'>'.$i['to'][0].':'.$i['text'])->all();

        $project = new Project(['name' => 'Bahoz Center', 'desc_ku' => 'ناوەندێک']);
        Translator::fill($project, Project::TRANSLATE);

        $this->assertSame('C>E:ناوەندێک', $project->desc);
        $this->assertSame('C>A:ناوەندێک', $project->desc_ar);
        $this->assertSame('E>C:Bahoz Center', $project->name_ku);
        $this->assertNull($project->narrative_ku);   // nothing written: nothing asked
    }

    public function test_a_failed_translation_still_saves(): void
    {
        Translator::$using = fn () => throw new \RuntimeException('offline');

        $essay = Essay::create(['title_en' => 'Roofs', 'date' => '2026-12-01']);

        $this->assertTrue($essay->exists);
        $this->assertNull($essay->title_ku);
    }

    public function test_without_a_key_nothing_is_asked(): void
    {
        $essay = Essay::create(['title_en' => 'Roofs', 'date' => '2026-12-01']);

        $this->assertNull($essay->title_ku);
    }

    public function test_the_settings_page_stores_the_key_encrypted(): void
    {
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'secret-password']));
        $this->get('/studio-aks-panel/translation')->assertOk()->assertSee('Claude API key');

        \Livewire\Livewire::test(\App\Filament\Pages\TranslationSettings::class)
            ->set('data.api_key', 'sk-ant-test')->call('save')->assertHasNoErrors();

        $this->assertTrue(Translator::hasKey());
        $this->assertStringNotContainsString('sk-ant-test', setting(Translator::API_KEY));
    }
}
