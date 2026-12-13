<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Insulation essay: Aram Mizuri's closing words become the one about the bill (chosen by the client), EN/KU/AR. */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('essays')->where('slug', 'insulation-and-the-grid')->first();
        if (! $row) {
            return;
        }
        $sections = json_decode($row->sections, true) ?: [];
        $text = [
            'text_en' => 'As architect Aram Mizuri, every day I see families spend a large part of their income on the electricity bill, only to keep their homes warm or cool. That money leaves through the walls and the roof, not through the appliances. I hope the government and the Engineers Union will make insulation a requirement, so that this money returns to people\'s pockets.',
            'text_ku' => 'من وەک تەڵارساز ئارام مزووری، هەموو ڕۆژێک خێزانێک دەبینم کە بەشێکی گەورەی داهاتەکەی بۆ پسوولەی کارەبا دەڕوات، تەنها بۆ ئەوەی ماڵەکەی گەرم یان فێنک بێت. ئەم پارەیە لە دیوار و سەربانەوە دەڕوات، نەک لە ئامێرەکانەوە. هیوادارم حکومەت و سەندیکای ئەندازیاران عەزل بکەنە مەرج، تا ئەو پارەیە بگەڕێتەوە بۆ گیرفانی خەڵک.',
            'text_ar' => 'بصفتي المعماري آرام مزوري، أرى كل يوم عائلات يذهب جزء كبير من دخلها إلى فاتورة الكهرباء، فقط لتبقى بيوتها دافئة أو باردة. هذا المال يخرج عبر الجدران والسطح، لا عبر الأجهزة. آمل أن تجعل الحكومة ونقابة المهندسين العزل شرطاً، حتى يعود هذا المال إلى جيوب الناس.',
        ];
        foreach ($sections as &$s) {
            foreach ($s['data']['parts'] ?? [] as $k => $p) {
                if ($p['type'] === 'quote') {
                    $s['data']['parts'][$k]['data'] = array_merge($p['data'], $text);
                }
            }
        }
        unset($s);
        DB::table('essays')->where('id', $row->id)->update(['sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
    }

    public function down(): void {}
};
