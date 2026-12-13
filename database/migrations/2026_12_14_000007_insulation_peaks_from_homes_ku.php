<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Insulation essay, Kurdish: the peaks sentence says plainly that they come from homes (the client's wording). */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('essays')->where('slug', 'insulation-and-the-grid')->first();
        if (! $row) {
            return;
        }
        $old = 'لە ساردترین هەفتەکانی کانوونی دووەم و گەرمترین هەفتەکانی تەممووزدا دێن، کاتێک';
        $new = 'لە ساردترین هەفتەکانی کانوونی دووەم و گەرمترین هەفتەکانی تەممووزدا دێن لەلایەن یەکەکانی نیشتەجێبوونەوە دێن، کاتێک';
        $json = json_encode(json_decode($row->sections, true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (str_contains($json, $old)) {
            DB::table('essays')->where('id', $row->id)->update(['sections' => str_replace($old, $new, $json)]);
        }
    }

    public function down(): void {}
};
