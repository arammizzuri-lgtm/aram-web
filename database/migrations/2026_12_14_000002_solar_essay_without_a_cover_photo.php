<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The solar essay's page opens on its words, not a picture: its card drawing (images/journal/solar-on-our-roofs-cover.jpg)
 * stays on the /journal card only, found there by its name. Leaves a cover someone set in the admin alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('essays')->where('slug', 'solar-on-our-roofs')->where('image', '/images/journal/solar-on-our-roofs-cover.jpg')->update(['image' => null]);
    }

    public function down(): void
    {
        DB::table('essays')->where('slug', 'solar-on-our-roofs')->whereNull('image')->update(['image' => '/images/journal/solar-on-our-roofs-cover.jpg']);
    }
};
