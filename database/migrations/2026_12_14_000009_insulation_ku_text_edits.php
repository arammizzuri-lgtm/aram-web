<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Insulation essay, Kurdish: the client's own edits from the texts editor, spelling checked
 * (database/data/journal-insulation-edits-ku-1.json). Each text changes only if it still reads as it did before.
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('essays')->where('slug', 'insulation-and-the-grid')->first();
        if (! $row) {
            return;
        }
        $sections = json_decode($row->sections, true) ?: [];
        $edits = json_decode(file_get_contents(database_path('data/journal-insulation-edits-ku-1.json')), true);
        foreach ($edits as $e) {
            $path = preg_replace('/^sections\./', '', $e['path']);
            if (data_get($sections, $path) === $e['before']) {
                data_set($sections, $path, $e['after']);
            }
        }
        DB::table('essays')->where('id', $row->id)->update(['sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    public function down(): void
    {
        // the texts before are in the data file
    }
};
