<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Tells Bing (and through it Copilot and ChatGPT's search) and Yandex the moment
 * a page is published or changed, instead of waiting for their crawlers to find
 * it (the IndexNow protocol, indexnow.org). Google does not take part; it reads
 * the sitemap. Only the live site pings, after the response is sent.
 */
class IndexNow
{
    /** The site's own key, served at /indexnow-key.txt so the engines can check the ping is ours. */
    public static function key(): string
    {
        return substr(hash('sha256', config('app.key').'|indexnow'), 0, 32);
    }

    /** Ping these addresses after the response, on the live site only. */
    public static function ping(array $urls): void
    {
        if (app()->isProduction() && $urls) {
            defer(fn () => self::send($urls));
        }
    }

    public static function send(array $urls): void
    {
        try {
            Http::timeout(5)->post('https://api.indexnow.org/indexnow', [
                'host' => parse_url(url('/'), PHP_URL_HOST),
                'key' => self::key(),
                'keyLocation' => url('/indexnow-key.txt'),
                'urlList' => array_values(array_unique($urls)),
            ]);
        } catch (\Throwable $e) {
            Log::warning('IndexNow ping failed: '.$e->getMessage());   // a missed ping only means the crawler finds it later
        }
    }
}
