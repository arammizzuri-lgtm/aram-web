<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The insulation essay's charts, drawn like an architect's sheet (block "chart", public/journal-charts.js): the winter
 * gap after "A gap that keeps coming back", the tariff staircase after "One winter bill", one house three ways in place
 * of the list of the same house's months, U-values after "What a wall lets through", and the scale bar in place of
 * the band of megawatts. Runs once: an essay that already has a chart is left alone.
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
        if (collect($sections)->contains('type', 'chart')) {
            return;
        }
        $chart = fn (string $v) => ['type' => 'chart', 'data' => ['v' => $v]];
        $after = ['A gap that keeps coming back' => 'gap', 'One winter bill' => 'stairs', 'What a wall lets through' => 'wall'];
        $out = [];
        foreach ($sections as $s) {
            $layout = $s['type'] === 'stats' ? ($s['data']['layout'] ?? '') : null;
            if ($layout === 'list') { $out[] = $chart('house'); continue; }
            if ($layout === 'band') { $out[] = $chart('peak'); continue; }
            $out[] = $s;
            if ($s['type'] === 'chapter' && isset($after[$s['data']['heading_en'] ?? ''])) {
                $out[] = $chart($after[$s['data']['heading_en']]);
            }
        }
        DB::table('essays')->where('id', $row->id)->update(['sections' => json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    public function down(): void
    {
        // the figures it replaced are in database/data/journal-insulation-clearer.json
    }
};
