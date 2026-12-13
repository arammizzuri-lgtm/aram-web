<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The insulation essay for readers who are not engineers: each "In one minute" scene gets a small drawing (block
 * explainer's icon), the two U-value scenes a note on what a U-value is, and every other place the texts name
 * U-values a short gloss after the first mention (EN/KU/AR). The sources list stays technical. Runs once: an essay
 * whose first scene already has an icon is left alone.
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
        $icons = ['plant', 'growth', 'house', 'gas', 'wall', 'insulation', 'bill', 'grid', 'check'];
        $note = [
            'note_en' => 'U-value: how many watts of heat leak through one square metre for each degree colder outside. Lower is better.',
            'note_ku' => 'بەهای U: چەند وات گەرمی بە یەک مەتر دووجادا دزە دەکات بۆ هەر پلەیەک ساردیی دەرەوە. کەمتر باشترە.',
            'note_ar' => 'قيمة U: كم واطاً من الحرارة يتسرّب عبر متر مربع واحد لكل درجة برد في الخارج. الأقل أفضل.',
        ];
        // the first mention in each text gets the gloss; the policy item gets its own wording
        $gloss = [
            'en' => [['U-value limits', 'U-value limits (a cap on how much heat may leak through each square metre)'], ['U-values', 'U-values (how much heat leaks through each square metre; lower is better)']],
            'ku' => [['سنووری بەهای U', 'سنووری بەهای U (سنوورێک بۆ ئەوەی چەند گەرمی بە هەر مەتر دووجایەکدا دزە بکات)'], ['بەهاکانی U', 'بەهاکانی U (چەند گەرمی بە هەر مەتر دووجایەکدا دزە دەکات؛ کەمتر باشترە)']],
            'ar' => [['حدود لقيم U', 'حدود لقيم U (أي حدّ لما يتسرّب من حرارة عبر كل متر مربع)'], ['قيم U', 'قيم U (مقدار الحرارة التي تتسرّب عبر كل متر مربع؛ الأقل أفضل)']],
        ];
        $done = false;
        foreach ($sections as &$s) {
            if ($s['type'] === 'explainer') {
                if (filled($s['data']['scenes'][0]['icon'] ?? null)) {
                    return;
                }
                foreach ($s['data']['scenes'] as $k => &$scene) {
                    $scene['icon'] = $icons[$k] ?? null;
                    if (str_starts_with((string) ($scene['bars'][0]['show'] ?? ''), 'U ')) {
                        $scene += $note;
                    }
                }
                unset($scene);
                $done = true;
                continue;
            }
            if ($s['type'] === 'sources') {
                continue;
            }
            array_walk_recursive($s, function (&$v, $key) use ($gloss) {
                if (! is_string($v) || ! preg_match('/_(en|ku|ar)$/', (string) $key, $m) || str_contains($v, 'Engineers give') || str_contains($v, 'ئەندازیاران بۆ هەر') || str_contains($v, 'يعطي المهندسون')) {
                    return;
                }
                foreach ($gloss[$m[1]] as [$find, $with]) {
                    if (($at = mb_strpos($v, $find)) !== false && ! str_contains($v, $with)) {
                        $v = mb_substr($v, 0, $at).$with.mb_substr($v, $at + mb_strlen($find));
                        break;
                    }
                }
            });
        }
        unset($s);
        if ($done) {
            DB::table('essays')->where('id', $row->id)->update(['sections' => json_encode($sections, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        }
    }

    public function down(): void
    {
        // icons, notes and glosses can be edited in the admin
    }
};
