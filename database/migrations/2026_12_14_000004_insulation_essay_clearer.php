<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The insulation essay, clearer: its lead opens on the bare concrete roof and asks its question (a blank line in the
 * summary makes that second paragraph), its long chapters are rewritten in short plain paragraphs, and its money reads
 * as dinars with dollars in brackets. The words are in database/data/journal-insulation-clearer.json. Leaves the essay
 * alone if its lead has already been changed in the admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        $e = json_decode(file_get_contents(database_path('data/journal-insulation-clearer.json')), true);
        DB::table('essays')->where('slug', 'insulation-and-the-grid')->where('summary_en', $e['old_summary_en'])->update([
            'summary_en' => $e['summary_en'], 'summary_ku' => $e['summary_ku'], 'summary_ar' => $e['summary_ar'],
            'sections' => json_encode($e['sections'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function down(): void
    {
        // the earlier words stay in database/data/journal-insulation-and-the-grid.json
    }
};
