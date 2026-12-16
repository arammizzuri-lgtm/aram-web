<?php

namespace Tests\Feature;

use App\Models\Essay;
use App\Support\IndexNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndexNowTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_key_file_holds_the_key(): void
    {
        $this->get('/indexnow-key.txt')->assertOk()->assertSee(IndexNow::key());
    }

    public function test_publishing_an_essay_pings_its_three_languages_on_the_live_site_only(): void
    {
        Http::fake();
        $essay = Essay::create(['title_en' => 'Roofs', 'date' => '2026-12-01', 'is_published' => true]);
        Http::assertNothingSent();   // not live: no ping from local copies or tests

        $this->app['env'] = 'production';
        $this->withoutDefer();      // run deferred work at once
        $essay->update(['title_en' => 'Roofs again']);

        Http::assertSent(fn ($r) => $r->url() === 'https://api.indexnow.org/indexnow'
            && $r['key'] === IndexNow::key()
            && count($r['urlList']) === 3
            && str_contains($r['urlList'][0], '/journal/roofs'));
    }
}
