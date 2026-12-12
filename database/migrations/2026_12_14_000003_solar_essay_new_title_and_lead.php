<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The solar essay asks its question in its title, and its lead sets the sun as both cause and source
 * (the question after it is drawn by journal-solar.js). Leaves a title someone already changed in the admin alone.
 */
return new class extends Migration
{
    private const OLD = ['title_en' => 'The sun on our roofs: what solar really costs a family in Kurdistan, and how fast it pays back'];

    private const NEW = [
        'title_en' => 'Which is cheaper: electricity from Runaki and the generator, or making it from the sun?',
        'title_ku' => 'کارەبای پرۆژەی ڕووناکی و مۆلیدە هەرزانترە یان بەرهەمهێنانی کارەبا بە وزەی خۆر؟',
        'title_ar' => 'أيهما أرخص: كهرباء مشروع روناكي والمولّدة، أم إنتاج الكهرباء بالطاقة الشمسية؟',
        'summary_en' => 'In an Erbil summer, the sun is the main reason electricity use climbs: cooling uses the most power in those months. Yet the same sun is the strongest source of energy on every home’s roof: each kilowatt of panels in Erbil makes about 1,440 kWh a year.',
        'summary_ku' => 'لە هاوینی هەولێردا، خۆر هۆکاری سەرەکیی بەرزبوونەوەی بەکارهێنانی کارەبایە؛ ئامێرەکانی فێنککردنەوە زۆرترین کارەبا لەو مانگانەدا دەخۆن. بەڵام هەمان خۆر بەهێزترین سەرچاوەی وزەشە کە لەسەر بانی هەر ماڵێک بەردەستە: هەر کیلۆواتێک پانێڵ لە هەولێر لە ساڵێکدا نزیکەی ١٬٤٤٠ کیلۆوات‌کاتژمێر بەرهەم دەهێنێت.',
        'summary_ar' => 'في صيف أربيل، الشمس هي السبب الرئيسي لارتفاع استهلاك الكهرباء؛ فأجهزة التبريد تستهلك أكثر الكهرباء في تلك الأشهر. لكن الشمس نفسها هي أقوى مصدر للطاقة متاح على سطح كل بيت: فكل كيلوواط من الألواح في أربيل ينتج نحو ١٬٤٤٠ كيلوواط ساعة في السنة.',
    ];

    public function up(): void
    {
        DB::table('essays')->where('slug', 'solar-on-our-roofs')->where(self::OLD)->update(self::NEW);
    }

    public function down(): void
    {
        DB::table('essays')->where('slug', 'solar-on-our-roofs')->where('title_en', self::NEW['title_en'])->update(self::OLD);
    }
};
