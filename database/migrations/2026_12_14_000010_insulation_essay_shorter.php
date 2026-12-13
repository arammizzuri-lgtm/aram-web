<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Insulation essay, shorter (database/data/journal-insulation-short.json): 7 chapters with plain headings instead of 10;
 * the figures strip, the German chapter (its lesson kept as a note), the materials, the simulation studies, our projects
 * and the long call cut; paragraphs kept as they were, in EN/KU/AR. Runs once, while the essay still opens with its figures.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('essays')->where('slug', 'insulation-and-the-grid')->first();
        if (! $row || (json_decode($row->sections, true)[0]['type'] ?? null) !== 'count') {
            return;
        }
        DB::table('essays')->where('id', $row->id)->update(['sections' => file_get_contents(database_path('data/journal-insulation-short.json'))]);
    }

    public function down(): void
    {
        $row = DB::table('essays')->where('slug', 'insulation-and-the-grid')->first();
        if ($row) {
            DB::table('essays')->where('id', $row->id)->update(['sections' => file_get_contents(database_path('data/journal-insulation-before-short.json'))]);
        }
    }
};
