/* Essay charts drawn like an architect's sheet (heritage/blocks/chart): the insulation essay's winter gap as a
   dimension string, the Runaki tariff as a kWh ruler with the house pinned on it, one house three ways in section,
   U-values as heat arrows out of a house, and what insulation takes off the peak in numbers that count up. Texts in EN/KU/AR; Kurdish and Arabic pages are drawn mirrored. */
(() => {
const L = ['ku', 'ckb'].includes(document.documentElement.lang) ? 'ku' : document.documentElement.lang === 'ar' ? 'ar' : 'en';
const RTL = L !== 'en', W = 720, FX = 1520;
const nf = (n, d = 0) => Number(n).toLocaleString(L === 'en' ? 'en-US' : 'ar-IQ', { minimumFractionDigits: d, maximumFractionDigits: d });
const money = iqd => L === 'en' ? `${nf(iqd)} IQD ($${nf(Math.round(iqd / FX))})` : `${nf(iqd)} ${L === 'ar' ? 'دينار' : 'دینار'} (${nf(Math.round(iqd / FX))} ${L === 'ar' ? 'دولار' : 'دۆلار'})`;

/* --- drawing helpers: x is measured from the reading edge, so Kurdish and Arabic sheets read right to left --- */
const X = x => RTL ? W - x : x;
const A = a => a;   // an RTL page already starts its text at the right, so start/end need no flipping
const esc = s => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;');
const rect = (x, y, w, h, c, extra = '') => `<rect x="${RTL ? W - x - w : x}" y="${y}" width="${w}" height="${h}" class="${c}" ${extra}/>`;
const line = (x1, y1, x2, y2, c) => `<line x1="${X(x1)}" y1="${y1}" x2="${X(x2)}" y2="${y2}" class="${c}"/>`;
const text = (x, y, s, c = '', a = 'start') => `<text x="${X(x)}" y="${y}" class="${c}" text-anchor="${A(a)}">${esc(s)}</text>`;
const tick = (x, y) => `<line x1="${X(x) - 4}" y1="${y + 4}" x2="${X(x) + 4}" y2="${y - 4}" class="l"/>`;
// a dimension string: extension-free line with architect's 45° ticks
const dimH = (x1, x2, y, c = 'l') => line(x1, y, x2, y, c) + tick(x1, y) + tick(x2, y);
const dimV = (x, y1, y2) => line(x, y1, x, y2, 'l') + tick(x, y1) + tick(x, y2);
const arrow = (x1, y1, x2, y2, c = 'arw') => `<line x1="${X(x1)}" y1="${y1}" x2="${X(x2)}" y2="${y2}" class="${c}" marker-end="url(#ich-head${c === 'arw' ? '' : '-i'})"/>`;
const DEFS = `<defs>
  <pattern id="ich-hatch" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><line x1="0" y1="0" x2="0" y2="7" class="pat-g"/></pattern>
  <pattern id="ich-block" width="9" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><path d="M0 0V9M0 0H9" class="pat"/></pattern>
  <pattern id="ich-conc" width="10" height="10" patternUnits="userSpaceOnUse"><circle cx="2" cy="3" r=".9" class="pat-d"/><circle cx="7" cy="7" r=".6" class="pat-d"/><path d="M5 1l1.6 2.4H3.4z" class="pat"/></pattern>
  <pattern id="ich-ins" width="10" height="8" patternUnits="userSpaceOnUse"><path d="M0 4Q2.5 0 5 4T10 4" class="pat-g"/></pattern>
  <pattern id="ich-earth" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><line x1="0" y1="0" x2="0" y2="8" class="pat"/></pattern>
  <marker id="ich-head" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0 0L10 5L0 10z" class="f-gt"/></marker>
  <marker id="ich-head-i" viewBox="0 0 10 10" refX="8" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse"><path d="M0 0L10 5L0 10z" class="f-ink"/></marker>
</defs>`;

const T = {
en: { tb: 'Aram Mizuri Research · Insulation and the grid', mw: 'MW', kwh: 'kWh', fig: 'Fig.',
  gap: { k: 'The winter gap', h: 'Winter need against what the grid makes', produced: 'produced, 2025', missing: 'missing', needed: 'needed in winter, today', ghost: '+400–600 MW a year',
    cap: 'Drawn to one scale. The grid makes about 4,200 MW; winter asks for 7,500, and every year adds 400–600 MW more, shown as the dashed blocks. Sources: Ministry of Electricity, AUIS, Rudaw Research Center.' },
  stairs: { k: 'The tariff', h: 'Runaki’s tariff as a ruler, with the house pinned on it', iqd: 'IQD', axis: 'kWh a month', marks: ['Walls and roof insulated', 'Roof insulated', 'As built'],
    cap: 'The ruler is a month’s use. Each band costs more per kWh, from 72 to 350 dinars. Insulated, the Erbil house stays in the cheapest band; as built it reaches the second, and in a colder month the third.' },
  house: { k: 'One house, three ways', h: 'The same house, the same winter month', names: ['As built', 'Roof insulated', 'Walls and roof insulated'], less: ['', '36% less', '60% less'], unit: 'kWh a month',
    legend: ['heat the family must buy', 'heat escaping', 'insulation'],
    cap: 'Our estimates for the Erbil house in the bill above. The roof comes first because it loses the most; insulating the walls as well halves what the house needs.' },
  wall: { k: 'U-values', h: 'How much heat leaves through the roof and walls', roof: 'roof', wall: 'wall', names: ['As built', 'Insulated'], subs: ['bare concrete roof, block walls', '10 cm on the roof, 8 cm on the walls'],
    note: 'U-value: the watts of heat that leak through 1 m² for each degree colder outside · lower is better · arrow length = U-value',
    cap: 'How to read it: on a winter night 20° colder outside, our bare roof (3.6) loses 72 watts through every square metre and our wall (2.7) 54 watts, as if a lamp were left on in each square metre. Insulated, the roof loses about 6 watts and the wall about 8. A new German house is built to 0.20 and 0.28.' },
  peak: { k: 'Off the peak', h: 'What insulated homes would take off the winter peak', years: 'years',
    main: 'off the winter peak if a quarter to a half of homes are insulated',
    items: ['of everything Runaki has added so far (1,800 MW)', 'of demand growth (400–600 MW a year)', 'of the 3,300 MW winter gap'],
    cap: 'Our estimate, from the shares in the text: homes take about 60% of the peak and 60% of that goes on heating and cooling; insulation cuts a quarter to a half of it. No power station, no fuel.' } },

ku: { tb: 'لێکۆڵینەوەی ئارام مزووری · عەزل و تۆڕی کارەبا', mw: 'مێگاوات', kwh: 'کیلۆوات‌کاتژمێر', fig: 'شێوەی',
  gap: { k: 'بۆشاییی زستان', h: 'پێویستیی زستان بەرامبەر ئەوەی تۆڕەکە بەرهەمی دەهێنێت', produced: 'بەرهەمهاتوو، ٢٠٢٥', missing: 'کەم', needed: 'پێویستیی زستان، ئەمڕۆ', ghost: '+٤٠٠–٦٠٠ مێگاوات لە ساڵێکدا',
    cap: 'بە یەک پێوەر کێشراوە. تۆڕەکە نزیکەی ٤٬٢٠٠ مێگاوات بەرهەم دەهێنێت؛ زستان ٧٬٥٠٠ داوا دەکات، و هەموو ساڵێک ٤٠٠–٦٠٠ مێگاواتی تر زیاد دەبێت، کە بە چوارگۆشە پچڕپچڕەکان نیشان دراوە. سەرچاوە: وەزارەتی کارەبا، AUIS، سەنتەری لێکۆڵینەوەی ڕووداو.' },
  stairs: { k: 'نرخی کارەبا', h: 'نرخی ڕووناکی وەک ڕاستەیەک، و خانووەکە لەسەری دیاری کراوە', iqd: 'دینار', axis: 'کیلۆوات‌کاتژمێر لە مانگێکدا', marks: ['دیوار و سەربان عەزلکراو', 'سەربان عەزلکراو', 'وەک دروستکراوە'],
    cap: 'ڕاستەکە بەکارهێنانی مانگێکە. هەر بەشێک بۆ هەر کیلۆوات‌کاتژمێرێک گرانترە، لە ٧٢ تا ٣٥٠ دینار. خانووەکەی هەولێر بە عەزل لە هەرزانترین بەشدا دەمێنێتەوە؛ وەک دروستکراوە دەگاتە بەشی دووەم، و لە مانگێکی ساردتردا بەشی سێیەم.' },
  house: { k: 'یەک خانوو، سێ جۆر', h: 'هەمان خانوو، هەمان مانگی زستان', names: ['وەک دروستکراوە', 'سەربان عەزلکراو', 'دیوار و سەربان عەزلکراو'], less: ['', '٪٣٦ کەمتر', '٪٦٠ کەمتر'], unit: 'کیلۆوات‌کاتژمێر لە مانگێکدا',
    legend: ['ئەو گەرمییەی خێزانەکە دەیکڕێت', 'گەرمیی ڕۆیشتوو', 'عەزل'],
    cap: 'خەمڵاندنی ئێمە بۆ خانووەکەی هەولێر لە پسوولەکەی سەرەوە. سەربان یەکەمە چونکە زۆرترین گەرمی لەدەست دەدات؛ عەزلکردنی دیوارەکانیش پێویستیی خانووەکە بە نیوە کەم دەکاتەوە.' },
  wall: { k: 'بەهای U', h: 'چەند گەرمی بە سەربان و دیوارەکاندا دەڕوات', roof: 'سەربان', wall: 'دیوار', names: ['وەک دروستکراوە', 'عەزلکراو'], subs: ['سەربانی کۆنکریتی ڕووت، دیواری بلۆک', '١٠ سم لەسەر سەربان، ٨ سم لەسەر دیوار'],
    note: 'بەهای U: چەند وات گەرمی بە ١ مەتر دووجادا دزە دەکات بۆ هەر پلەیەک ساردیی دەرەوە · کەمتر باشترە · درێژیی تیر = بەهای U',
    cap: 'چۆن بیخوێنیتەوە: لە شەوێکی زستاندا کە دەرەوە ٢٠ پلە ساردتر بێت، سەربانی ڕووتی ئێمە (٣٫٦) لە هەر مەتر دووجایەکدا ٧٢ وات گەرمی لەدەست دەدات و دیوارەکەمان (٢٫٧) ٥٤ وات، وەک ئەوەی لە هەر مەتر دووجایەکدا گڵۆپێک داگیرسابێت. بە عەزل، سەربان نزیکەی ٦ وات و دیوار نزیکەی ٨ وات لەدەست دەدەن. خانوویەکی نوێی ئەڵمانی بە ٠٫٢٠ و ٠٫٢٨ دروست دەکرێت.' },
  peak: { k: 'کەمبوونەوە لە لووتکە', h: 'ماڵی عەزلکراو چەند لە لووتکەی زستان کەم دەکاتەوە', years: 'ساڵ',
    main: 'لە لووتکەی زستان کەم دەبێتەوە ئەگەر چارەکێک تا نیوەی ماڵەکان عەزل بکرێن',
    items: ['لە هەموو ئەوەی ڕووناکی تا ئێستا زیادی کردووە (١٬٨٠٠ مێگاوات)', 'لە زیادبوونی داواکاری (٤٠٠–٦٠٠ مێگاوات لە ساڵێکدا)', 'لە بۆشاییی ٣٬٣٠٠ مێگاواتیی زستان'],
    cap: 'خەمڵاندنی ئێمە، لە ڕێژەکانی ناو دەقەکە: ماڵەکان نزیکەی ٪٦٠ی لووتکە دەبەن و ٪٦٠ی ئەوە بۆ گەرمکردنەوە و فێنککردنەوە دەچێت؛ عەزل چارەکێک تا نیوەی ئەوە کەم دەکاتەوە. بەبێ وێستگە، بەبێ سووتەمەنی.' } },

ar: { tb: 'أبحاث آرام مزوري · العزل والشبكة', mw: 'ميغاواط', kwh: 'كيلوواط ساعة', fig: 'الشكل',
  gap: { k: 'فجوة الشتاء', h: 'حاجة الشتاء مقابل ما تنتجه الشبكة', produced: 'المُنتَج، ٢٠٢٥', missing: 'النقص', needed: 'المطلوب شتاءً، اليوم', ghost: '+٤٠٠–٦٠٠ ميغاواط سنوياً',
    cap: 'مرسوم بمقياس واحد. تنتج الشبكة نحو ٤٬٢٠٠ ميغاواط، ويطلب الشتاء ٧٬٥٠٠، وتضيف كل سنة ٤٠٠–٦٠٠ ميغاواط أخرى، كما تُظهر المربعات المتقطعة. المصادر: وزارة الكهرباء، AUIS، مركز رووداو للدراسات.' },
  stairs: { k: 'التعرفة', h: 'تعرفة روناكي كمسطرة، وعليها البيت', iqd: 'دينار', axis: 'كيلوواط ساعة شهرياً', marks: ['الجدران والسقف معزولة', 'السقف معزول', 'كما بُني'],
    cap: 'المسطرة هي استهلاك شهر. كل شريحة أغلى للكيلوواط ساعة، من ٧٢ إلى ٣٥٠ ديناراً. معزولاً يبقى بيت أربيل في أرخص شريحة؛ وكما بُني يصل إلى الثانية، وفي شهر أبرد إلى الثالثة.' },
  house: { k: 'بيت واحد بثلاث طرق', h: 'البيت نفسه، شهر الشتاء نفسه', names: ['كما بُني', 'السقف معزول', 'الجدران والسقف معزولة'], less: ['', 'أقل بـ٣٦٪', 'أقل بـ٦٠٪'], unit: 'كيلوواط ساعة شهرياً',
    legend: ['الحرارة التي تشتريها الأسرة', 'الحرارة المتسرّبة', 'العزل'],
    cap: 'تقديراتنا لبيت أربيل في الفاتورة أعلاه. السقف أولاً لأنه يفقد أكثر الحرارة؛ وعزل الجدران أيضاً يخفض حاجة البيت إلى النصف.' },
  wall: { k: 'قيم U', h: 'كم من الحرارة يخرج عبر السقف والجدران', roof: 'السقف', wall: 'الجدار', names: ['كما بُني', 'معزول'], subs: ['سقف خرساني عارٍ، جدران بلوك', '١٠ سم على السقف، ٨ سم على الجدران'],
    note: 'قيمة U: كم واطاً من الحرارة يتسرّب عبر ١ م² لكل درجة برد في الخارج · الأقل أفضل · طول السهم = قيمة U',
    cap: 'كيف تقرأه: في ليلة شتاء أبرد بعشرين درجة في الخارج، يفقد سقفنا العاري (٣٫٦) ٧٢ واطاً من كل متر مربع، وجدارنا (٢٫٧) ٥٤ واطاً، كأن مصباحاً مضاءً في كل متر مربع. ومعزولين، يفقد السقف نحو ٦ واطات والجدار نحو ٨. ويُبنى البيت الألماني الجديد على ٠٫٢٠ و٠٫٢٨.' },
  peak: { k: 'عن الذروة', h: 'ما تُنزله البيوت المعزولة عن ذروة الشتاء', years: 'سنوات',
    main: 'تنخفض عن ذروة الشتاء إذا عُزل ربع البيوت إلى نصفها',
    items: ['ممّا أضافه روناكي حتى الآن (١٬٨٠٠ ميغاواط)', 'من نموّ الطلب (٤٠٠–٦٠٠ ميغاواط سنوياً)', 'من فجوة الشتاء البالغة ٣٬٣٠٠ ميغاواط'],
    cap: 'تقديرنا، من النسب الواردة في النص: تأخذ البيوت نحو ٦٠٪ من الذروة، ويذهب ٦٠٪ من ذلك إلى التدفئة والتبريد؛ ويخفض العزل ربع ذلك إلى نصفه. بلا محطة، بلا وقود.' } },
}[L];

const dg = n => L === 'en' ? String(n) : String(n).replace(/\d/g, d => '٠١٢٣٤٥٦٧٨٩'[d]);
const u2 = u => nf(u, u < 1 ? 2 : 1);
const dot = (x, y, r, c) => `<circle cx="${X(x)}" cy="${y}" r="${r}" class="${c}"/>`;

/* --- 1. the winter gap, as one dimension string with the years ahead added on --- */
function gap(t) {
  const x0 = 30, k = .062, mx = mw => x0 + mw * k, y = 150;
  let s = `<g class="gx">${rect(mx(0), y, 4200 * k, 50, 'f-gold')}</g>` + rect(mx(4200), y, 3300 * k, 50, 'l', 'style="fill:url(#ich-hatch)"') + rect(mx(0), y, 7500 * k, 50, 'l');
  [2026, 2027, 2028, 2029, 2030].forEach((yr, i) => { const a = 7500 + i * 500;
    s += `<g class="fade">${rect(mx(a), y, 500 * k, 50, 'l l-d', `style="opacity:${1 - i * .15}"`)}${text(mx(a + 250), y + 70, dg(yr), 't-s', 'middle')}</g>`; });
  for (let mw = 0; mw <= 7000; mw += 1000) s += line(mx(mw), y + 50, mx(mw), y + 56, 'l');
  s += dimH(mx(0), mx(4200), y - 26) + text(mx(2100), y - 36, `${nf(4200)} ${T.mw}`, 't-num', 'middle') + text(mx(2100), y - 68, t.produced, 't-s', 'middle');
  s += dimH(mx(4200), mx(7500), y - 26) + text(mx(5850), y - 36, `${nf(3300)} ${T.mw}`, 't-num t-gold', 'middle') + text(mx(5850), y - 68, t.missing, 't-s', 'middle');
  s += dimH(mx(0), mx(7500), y + 96) + text(mx(3750), y + 128, `${nf(7500)} ${T.mw}`, 't-num', 'middle') + text(mx(3750), y + 148, t.needed, 't-s', 'middle');
  s += dimH(mx(7500), mx(10000), y + 96) + text(mx(8750), y + 122, t.ghost, 't-b t-gold', 'middle');
  return [310, s];
}

/* --- 2. the Runaki tariff as a kWh ruler, darker as the price rises, with the house pinned on it --- */
function stairs(t) {
  const x0 = 40, k = .32, mx = kk => x0 + kk * k, y = 190, tone = [25, 45, 65, 85, 100];
  const steps = [[0, 400, 72], [400, 800, 108], [800, 1200, 175], [1200, 1600, 265], [1600, 2000, 350]];
  let s = '';
  steps.forEach(([a, b, p], i) => { s += rect(mx(a), y, (b - a) * k, 40, 'gx', `style="fill:color-mix(in srgb, var(--gold) ${tone[i]}%, transparent)"`) + text((mx(a) + mx(b)) / 2, y + 26, `${nf(p)} ${t.iqd}`, 't-b', 'middle'); });
  s += rect(mx(0), y, 2000 * k, 40, 'l');
  for (let kk = 0; kk <= 2000; kk += 100) s += line(mx(kk), y + 40, mx(kk), y + (kk % 400 ? 46 : 52), 'l');
  [0, 400, 800, 1200, 1600, 2000].forEach(kk => { s += text(mx(kk), y + 68, nf(kk), 't-s', 'middle'); });
  s += text(mx(2000), y + 88, t.axis, 't-s', 'end');
  [[400, 28800], [560, 46080], [800, 72000]].forEach(([kk, iqd], i) => { const py = 40 + i * 44, x = mx(kk);
    s += `<g class="fade">${line(x, py + 8, x, y, 'l')}${dot(x, py, 8, 'f-ink')}${dot(x, py, 3, 'f-gold')}${text(x + 14, py - 2, t.marks[i], 't-b')}${text(x + 14, py + 14, `${nf(kk)} ${T.kwh} · ${money(iqd)}`, 't-s')}</g>`; });
  return [290, s];
}

/* --- 3. one house, three ways, in section --- */
function house(t) {
  const G = 236, data = [[800, 72000, 0, 0], [560, 46080, 1, 0], [400, 28800, 1, 1]];
  let s = '';
  data.forEach(([kwh, iqd, roof, walls], i) => {
    const px = 12 + i * 236, x = px + 40, w = 150, top = 110, wt = 9;
    s += rect(x, top + 12 - (roof ? 0 : 0), w, G - top - 12, 'f-paper');
    s += rect(x + wt, G - (G - top - 22) * kwh / 800, w - 2 * wt, (G - top - 22) * kwh / 800, 'f-heat gy');
    s += rect(x, top + 12, wt, G - top - 12, 'l', 'style="fill:url(#ich-block)"') + rect(x + w - wt, top + 12, wt, G - top - 12, 'l', 'style="fill:url(#ich-block)"');
    s += rect(x - 6, top, w + 12, 12, 'l', 'style="fill:url(#ich-conc)"');
    if (roof) s += rect(x - 6, top - 9, w + 12, 9, 'l', 'style="fill:url(#ich-ins)"');
    if (walls) s += rect(x - 7, top + 12, 7, G - top - 12, 'l', 'style="fill:url(#ich-ins)"') + rect(x + w, top + 12, 7, G - top - 12, 'l', 'style="fill:url(#ich-ins)"');
    // heat leaving: long arrows where nothing holds it back
    const up = roof ? 9 : 30, side = walls ? 8 : 24, ry = top - (roof ? 12 : 4);
    [0.25, 0.5, 0.75].forEach(f => { s += `<g class="fade">${arrow(x + w * f, ry, x + w * f, ry - up)}</g>`; });
    [0.45, 0.75].forEach(f => { const yy = top + 12 + (G - top - 12) * f; s += `<g class="fade">${arrow(x - (walls ? 9 : 2), yy, x - (walls ? 9 : 2) - side, yy)}${arrow(x + w + (walls ? 9 : 2), yy, x + w + (walls ? 9 : 2) + side, yy)}</g>`; });
    s += line(px + 10, G, px + 220, G, 'l-h');
    s += text(px + 115, G + 44, nf(kwh), 't-big', 'middle') + text(px + 115, G + 62, t.unit, 't-s', 'middle');
    s += text(px + 115, G + 86, t.names[i], 't-b', 'middle') + text(px + 115, G + 104, money(iqd), 't-s', 'middle');
    if (t.less[i]) s += text(px + 115, G + 122, t.less[i], 't-b t-gold', 'middle');
  });
  // legend
  const ly = 40;
  s += rect(12, ly - 9, 14, 10, 'f-heat') + text(32, ly, t.legend[0], 't-s');
  s += arrow(250, ly - 4, 272, ly - 4) + text(282, ly, t.legend[1], 't-s');
  s += rect(430, ly - 9, 22, 10, 'l', 'style="fill:url(#ich-ins)"') + text(460, ly, t.legend[2], 't-s');
  return [370, s];
}

/* --- 4. U-values on the house itself: heat arrows out of roof and walls, as long as each U-value --- */
const ins = 'style="fill:url(#ich-ins)"';
function elev(x, G, w, h, insulated) {
  let s = rect(x, G - h, w, h, 'f-paper') + rect(x, G - h, w, h, 'l') + rect(x - 5, G - h - 9, w + 10, 9, 'l', 'style="fill:url(#ich-conc)"');
  if (insulated) s += rect(x - 5, G - h - 17, w + 10, 8, 'l', ins) + rect(x - 6, G - h, 6, h, 'l', ins) + rect(x + w, G - h, 6, h, 'l', ins);
  [[x + w * .14, G - h + h * .2, w * .2, h * .28], [x + w * .66, G - h + h * .2, w * .2, h * .28], [x + w * .42, G - h * .46, w * .16, h * .46]].forEach(([a, b, c, d]) => { s += rect(a, b, c, d, 'f-paper') + rect(a, b, c, d, 'l'); });
  return s;
}
function wall(t) {
  const G = 320, w = 220, h = 140; let s = text(20, 14, t.note, 't-s');
  [[60, 3.6, 2.7, 0], [420, 0.31, 0.38, 1]].forEach(([x, ur, uw, insd], i) => {
    const top = G - h - (insd ? 17 : 9), lr = Math.max(ur * 16, 8), lw = Math.max(uw * 16, 8), c = insd ? 'arw-i' : 'arw', yy = G - h * .6, o2 = insd ? 8 : 2, gold = insd ? '' : ' t-gold';
    s += elev(x, G, w, h, insd) + `<g class="fade">${[.25, .5, .75].map(f => arrow(x + w * f, top - 3, x + w * f, top - 3 - lr, c)).join('')}${arrow(x - o2, yy, x - o2 - lw, yy, c)}${arrow(x + w + o2, yy, x + w + o2 + lw, yy, c)}</g>`;
    s += text(x + w / 2, top - lr - 14, `${t.roof} ${u2(ur)}`, 't-num t-mid' + gold, 'middle') + text(x + w + o2 + lw + 6, yy - 8, t.wall, 't-s') + text(x + w + o2 + lw + 6, yy + 14, u2(uw), 't-num t-mid' + gold);
    s += text(x + w / 2, G + 28, t.names[i], 't-b', 'middle') + text(x + w / 2, G + 46, t.subs[i], 't-s', 'middle'); });
  return [G + 56, s + line(20, G, 700, G, 'l-h')];
}

/* --- 5. off the peak, in numbers only: they count up when the block scrolls into view --- */
const fmt = (a, b, d, u) => { const r = `${nf(a, d)}–${nf(b, d)}`;
  return u !== 'pct' ? r : L === 'ku' ? `٪${r}` : L === 'ar' ? `${r}٪` : `${r}%`; };
function peak(t) {
  const tiles = [[700, 1350, 0, 'mw', t.main, 1], [39, 75, 0, 'pct', t.items[0]], [1.4, 2.7, 1, 'yr', t.items[1]], [21, 41, 0, 'pct', t.items[2]]];
  return { html: '<div class="ich__nums">' + tiles.map(([a, b, d, u, lab, main]) => `<div class="ich__n${main ? ' ich__n--main' : ''}"><p class="ich__v"><span data-a="${a}" data-b="${b}" data-d="${d}" data-u="${u}">${esc(fmt(a, b, d, u))}</span>${u === 'pct' ? '' : ` <small>${esc(u === 'mw' ? T.mw : t.years)}</small>`}</p><p class="ich__l">${esc(lab)}</p></div>`).join('') + '</div>' };
}
function countUp(fig, t) {
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  const vs = [...fig.querySelectorAll('.ich__v span')], t0 = performance.now(), dur = 1600;
  const step = now => { const e = 1 - Math.pow(1 - Math.min(1, (now - t0) / dur), 3);
    vs.forEach(v => { const d = +v.dataset.d; v.textContent = fmt(+v.dataset.a * e, +v.dataset.b * e, d, v.dataset.u); });
    if (e < 1) requestAnimationFrame(step); };
  requestAnimationFrame(step);
}

const DRAW = { gap, stairs, house, wall, peak }, ORDER = ['gap', 'stairs', 'house', 'wall', 'peak'];
document.querySelectorAll('.ich__fig[data-chart]').forEach(fig => {
  const id = fig.dataset.chart, t = T[id];
  if (!DRAW[id]) return;
  const out = DRAW[id](t), n = String(ORDER.indexOf(id) + 1).padStart(2, '0');
  const art = out.html || `<svg viewBox="0 -10 ${W} ${out[0] + 20}" role="img" aria-label="${esc(t.h)}">${DEFS}${out[1]}</svg>`;
  fig.innerHTML = `<p class="ich__k">${T.fig} ${nf(+n).padStart(2, nf(0))} · ${esc(t.k)}</p><h3 class="ich__h">${esc(t.h)}</h3>${art}`
    + `<figcaption class="ich__cap">${esc(t.cap)}</figcaption><p class="ich__tb"><span>${esc(T.tb)}</span><span>EN-${n}</span></p>`;
  const sec = fig.closest('.ich');
  sec.classList.add('is-live');
  new IntersectionObserver((es, o) => es.forEach(e => { if (e.isIntersecting) { sec.classList.add('is-in'); if (out.html) countUp(fig, t); o.disconnect(); } }), { threshold: .25 }).observe(fig);
});
})();
