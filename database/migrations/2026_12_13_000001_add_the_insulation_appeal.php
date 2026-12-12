<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The insulation essay's closing appeal to the government and the Kurdistan Engineers Union, set before its sources.
 * Taken from database/data/journal-insulation-and-the-grid.json; skipped where the essay is missing or already has it.
 */
return new class extends Migration
{
    private const SLUG = 'insulation-and-the-grid';

    private const HEADING = 'A call to act: insulation as the rule, not the exception';

    public function up(): void
    {
        $row = DB::table('essays')->where('slug', self::SLUG)->first();
        $sections = json_decode($row->sections ?? '[]', true) ?: [];
        if (! $row || collect($sections)->contains(fn ($s) => ($s['data']['heading_en'] ?? null) === self::HEADING)) {
            return;
        }
        $e = json_decode(file_get_contents(database_path('data/journal-'.self::SLUG.'.json')), true);
        $appeal = collect($e['sections'])->first(fn ($s) => ($s['data']['heading_en'] ?? null) === self::HEADING);
        $at = collect($sections)->search(fn ($s) => ($s['data']['style'] ?? null) === 'sources');
        array_splice($sections, $at === false ? count($sections) : $at, 0, [$appeal]);
        DB::table('essays')->where('slug', self::SLUG)->update([
            'sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'updated_at' => now()]);
    }

    public function down(): void
    {
        $row = DB::table('essays')->where('slug', self::SLUG)->first();
        if (! $row) {
            return;
        }
        $sections = array_values(array_filter(json_decode($row->sections, true) ?: [], fn ($s) => ($s['data']['heading_en'] ?? null) !== self::HEADING));
        DB::table('essays')->where('slug', self::SLUG)->update(['sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }
};
