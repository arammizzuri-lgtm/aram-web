<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Insulation essay: the two plates (house section, wall section) leave the page, since the charts explain the same;
 * the /journal card still draws them from the Drawings (cover_plan, cover_section), its note no longer counting plates.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('essays')->where('slug', 'insulation-and-the-grid')->first();
        if (! $row) {
            return;
        }
        $sections = array_values(array_filter(json_decode($row->sections, true) ?: [], fn ($s) => $s['type'] !== 'plates'));
        $extras = json_decode($row->extras, true) ?: [];
        $extras = array_merge($extras, ['note_en' => '17 SOURCES', 'note_ku' => '17 سەرچاوە', 'note_ar' => '17 مصدراً']);
        DB::table('essays')->where('id', $row->id)->update([
            'sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'extras' => json_encode($extras, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function down(): void
    {
        // the plates are in database/data/journal-insulation-clearer.json
    }
};
