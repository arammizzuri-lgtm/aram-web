// The solar essay's model, figures and calculator (heritage/blocks/solar), in the page's language.
(() => {
/* ---------- the model (same as scratchpad/payback.py) ---------- */
const FX = 1520, YIELD = 1566 * 0.92, SELF = 0.8, DEG = 0.005, AMP = 17500, REPL_YEAR = 12;
const SEASON = [3.02,3.02,6.57,6.57,6.57,8.61,8.61,8.61,5.00,5.00,5.00,3.02], DAYS = [31,28,31,30,31,30,31,31,30,31,30,31];
const SHAPE = (() => { const r = SEASON.map((s, i) => s * DAYS[i]), t = r.reduce((a, b) => a + b); return r.map(x => x / t); })();
const USE = [1100,950,700,600,900,1400,1700,1700,1300,750,800,1050];   // large Erbil family, kWh a month
const TIERS = [[400,72],[400,108],[400,175],[400,265],[1e9,350]];
// large = the GIZ 2025 quote (Offer 3) with panels at today's usual 650 W / $100; small and medium scaled from the same unit prices (inverter prices estimated)
const PANEL = 100, BATT = 1300, BATT_KWH = 5.1, REPL_FACTOR = 0.78;   // battery and inverter replaced in year 12 at 78% of today's price
// inverter and installation follow the panel count: 5 → 5 kW $500, 8 → 8 kW $650, 10 → 10 kW $800, then +1 kW / +$60 a panel
// inverter: the smallest common size that takes the panels (650 W each); installation grows with the panel count
const INVERTERS = [[5, 500], [6, 550], [8, 650], [10, 800], [12, 950], [15, 1200], [20, 1500]];
function system(panels, batts) {
  const need = panels * 0.65, [inv, invPrice] = INVERTERS.find(([kw]) => kw >= need) || [Math.ceil(need), Math.ceil(need) * 75];
  return { panels, batts, inv, invPrice, kw: need, parts: [panels * PANEL, invPrice, batts * BATT, 400 + 25 * panels] };
}
// the usual Erbil family of each size: its panels and batteries, its monthly Runaki bill (IQD) and generator amperes
const HOMES = { small:  { bill: 50000,  amps: 4,  ...system(8, 1) },
                medium: { bill: 100000, amps: 8,  ...system(14, 1) },
                large:  { bill: 200000, amps: 12, ...system(20, 2) } };
function bill(k) { let t = 0; for (const [size, p] of TIERS) { const x = Math.min(k, size); t += x * p; k -= x; if (k <= 0) break; } return t; }
function prod(kw) { return SHAPE.map(s => kw * YIELD * s); }
const NOBATT_SELF = 0.5;   // without a battery about half the output is used in the home by day
// c: { gridUse: kWh a month ×12 or null, genMonth: generator IQD a month, sys: system(), priceMul }
function runCfg(c) {
  const h = c.sys, batt = h.batts > 0, use = c.gridUse || USE.map(() => 0), pr = prod(h.kw), mul = c.priceMul || 1,
        cost = h.parts.reduce((a, b) => a + b) * mul, repl = (h.invPrice + h.parts[2]) * REPL_FACTOR * mul, self = batt ? SELF : NOBATT_SELF;
  const genYear = c.genMonth * 12 / FX;
  // shortcut: any battery cancels the generator; long cuts in a big house may need more batteries
  const saving = y => { const f = (1 - DEG) ** y, grid = use.reduce((a, u, m) => a + bill(u) - bill(Math.max(0, u - pr[m] * f * self)), 0) / FX;
    return grid + (batt ? (c.gridUse ? genYear : genYear * f) : 0); };
  let v = -cost, cum = [v], pay = null;
  for (let y = 1; y <= 25; y++) { const prev = v; v += saving(y - 1) - (y === REPL_YEAR ? repl : 0); cum.push(v);
    if (pay === null && v >= 0) pay = y - 1 + (-prev) / (v - prev); }
  const genM = c.genMonth / FX, after = use.map((u, m) => bill(Math.max(0, u - pr[m] * self)) / FX + (batt ? 0 : genM));
  return { cost, cum, pay, save1: saving(0), use, pr, before: use.map(u => bill(u) / FX + genM), after,
           gridBill: use.reduce((a, u) => a + bill(u), 0) / FX, genBill: genYear, kwh: pr.reduce((a, b) => a + b) };
}
function run(home, src, priceMul = 1, batt = true) {
  const h = HOMES[home];
  return runCfg({ gridUse: src === 'gen' ? null : useFromBill(h.bill), genMonth: src === 'grid' ? 0 : h.amps * AMP,
                  sys: batt ? h : { ...h, batts: 0, parts: [...h.parts.slice(0, 2), 0, h.parts[3]] }, priceMul });
}
// a monthly Runaki bill (IQD) → the family's monthly use, shaped like the Erbil year
function useFromBill(iqd) {
  if (!(iqd > 0)) return null;
  let lo = 0, hi = 20; for (let i = 0; i < 50; i++) { const m = (lo + hi) / 2; USE.reduce((a, u) => a + bill(u * m), 0) / 12 < iqd ? lo = m : hi = m; }
  return USE.map(u => u * lo);
}
console.assert(Math.round(run('large', 'gen').save1) === Math.round(12 * 17500 * 12 / 1520), 'generator case drifted');
console.assert(Math.round(run('medium', 'grid').gridBill * FX / 12 / 1000) === 100 && system(20, 2).parts.join() === '2000,1200,2600,900', 'homes drifted');
console.assert(Math.round(useFromBill(USE.reduce((a, u) => a + bill(u), 0) / 12)[6]) === 1700, 'bill → use inversion drifted');

/* ---------- text ---------- */
const T = {
en: { dir: 'ltr', loc: 'en-US',
  kicker: 'Aram Mizuri Research · Energy · Part two',
  title: 'The sun on our roofs: what solar really costs a family in Kurdistan, and how fast it pays back',
  stand: 'Insulation cuts how much power a home needs. Solar makes part of that power on the roof. We priced a typical family system in Erbil against what families really pay today — the Runaki bill and the neighbourhood generator together — year by year, for twenty-five years.',
  by: 'Aram Mizuri · Architect', date: 'December 2026', read: '8 min read',
  intro: ["This essay asks: is using that energy cheaper than paying Runaki and the generator? And if it is, how many years does it take for the money to come back?"],
  minK: 'In one minute',
  tiles: [['1,440', 'kWh', 'what one kilowatt of panels makes in a year in Erbil, after dust'],
          ['$5,000', '', 'a typical large-family system: {kw} kW of panels and {battKwh} kWh of lithium batteries'],
          ['{pay}', 'yrs', 'to earn its price back for a large family paying Runaki and a generator, as most homes do — about {payGrid} years on Runaki alone'],
          ['{y25}', '', 'left in the family’s pocket after 25 years, even after replacing the battery and inverter once']],
  s0h: 'What you buy, and where the money goes',
  s0p: "A solar system has four main parts: panels, an inverter, batteries and installation. Its size follows the family: a small family usually fits 8 panels and one battery, a medium family 14 panels and one battery, and a large family 20 panels and two batteries.", s0p2: "Choose a family size below to see where every dollar goes. Prices come from solar companies in Kurdistan in 2025 and change from month to month and brand to brand, so read them as a guide, not a quote.",
  c0k: 'The bill of materials', c0h: 'A family system, item by item (USD)', bYes: 'With battery', bNo: 'Without battery', total: 'Total',
  items: [['Solar panels', '10 × 650 W (6.5 kW), $100 each', 800, 'Turn sunlight into electricity on the roof. They last 25 years or more.'],
          ['Hybrid inverter', '10 kW, one unit', 800, 'The brain of the system: turns the panels’ power into household current and decides what goes to the house, the battery or the grid.'],
          ['Lithium batteries', 'Two batteries, 10.2 kWh in all, $1,300 each', 2600, 'Store the daytime sun for the evening and for grid cuts. This is what lets the family cancel the generator.'],
          ['Installation', 'Frames, cables, protection and labour', 600, 'Mounting frames, cabling, breakers and earthing, fitted by the installer.']],
  capNote: 'Breakdown: unit prices from a 2025 Kurdistan quote in the GIZ study (Offer 3), with the panels updated to today’s usual 650 W at about $100 each; inverter prices for each size estimated. Prices have fallen since, and customs duty on solar equipment has been zero since October 2026.',
  nbh: 'Without a battery',
  nbp: 'A family can leave the batteries out and pay about {nbCost} instead of {cost}. The panels then power the house only while the sun is up: the fridge, the air conditioners and the water pump run on the roof by day, and at night the house goes back to Runaki — and to the generator during cuts. Without a battery more of the midday sun goes unused and the generator cannot be cancelled, so the money comes back more slowly: in about {payNB} years for our family. Once net metering is in force the grid itself works as the battery — what the roof sends out by day is taken off what the house uses at night.',
  qBatt: 'Battery', panelsSpec: '{n} × 650 W ({kw} kW), $100 each', invSpec: '{kw} kW hybrid, one unit', battSpec1: 'One battery, 5.1 kWh, $1,300', battSpecN: '{n} batteries, {kwh} kWh in all, $1,300 each',
  s1h: 'Three ways to pay for a kilowatt-hour',
  s1p: 'Most homes in the Region now pay for electricity twice. The Runaki grid bill comes in steps: 72 dinars a kilowatt-hour for the first 400 kWh each month, rising to 350 dinars above 1,600 kWh. And to cover cuts in the grid, most families also keep their neighbourhood generator, paying by the ampere — around 17,500 dinars an ampere a month, whether the power is used or not. Rooftop solar has no monthly bill: you pay once, up front, and the panels work for twenty-five years. Spread over its life, a home system costs about 130 dinars a kilowatt-hour — less than the grid’s upper steps, and a fraction of what a generator costs for each unit actually used.',
  c1k: 'Compare', c1h: 'What one kilowatt-hour costs (dinars)',
  costLabels: ['Grid, first 400 kWh', 'Grid, 401–800', 'Grid, 801–1,200', 'Grid, 1,201–1,600', 'Grid, above 1,600', 'Neighbourhood generator', 'Your own roof (over 25 years)'],
  c1cap: 'Grid: Runaki residential tariff, May 2025. Generator: Enlil Center’s estimate per kWh actually used, scaled to 17,500 dinars an ampere. Solar: Enlil Center, over the system’s life (Oct 2026).',
  s2h: 'What the sun gives, month by month',
  s2p: 'Erbil has some of the strongest sun in the region. A {kw} kW system makes about {kwhYr} kWh a year: up to {kwhSum} a month in summer, when air conditioners push bills into the expensive steps, and around {kwhWin} in mid-winter. That match is why solar pays back faster here than in Europe — the sun is strongest exactly when electricity costs the most.',
  c2k: 'A {kw} kW roof in Erbil', c2h: 'Sun on the roof against a large family’s use (kWh a month)', lgSun: 'Made by the panels', lgUse: 'Used by the family',
  months: ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
  c2cap: 'Output: PVGIS yield for Erbil (1,566.5 kWh per kW a year) less 8% for dust, spread by NASA POWER seasonal sun. Use: an illustrative Erbil family with air conditioning in summer and electric heating in winter.',
  s3h: 'When does the money come back?',
  s3p1: "Before solar: a large family in Erbil, like most homes, pays both Runaki and the generator. That is about {gridBill} a year for Runaki and {genBill} for {amps} generator amperes. Together: {both} a year.", s3p1b: "After solar: with a {kw} kW system and {battKwh} kWh of batteries, the batteries keep the house running when the grid cuts out, so the family no longer needs the generator. The Runaki bill falls to about {after} a year.", s3p1c: "The result: the system pays for itself in about {pay} years. After ten years the family is about {y10} ahead, with the system’s price already paid back; after twenty-five years about {y25}, even after replacing the battery and inverter in year twelve.",
  s3p2: "If the family paid only Runaki, the money would come back in about {payGrid} years; if it paid only the generator, in about {payGen} years. The money comes back this fast because most homes pay both.",
  c3k: 'Twenty-five years', c3h: 'Money spent and returned, year by year (USD)', srcBoth: 'Runaki + generator', srcGrid: 'Runaki only', srcGen: 'Generator only',
  yrs: 'yrs', year: 'Year', afterY: 'After {n} years',
  c3cap: 'Below the line the system is still paying itself off; above it, every dollar is the family’s. The dip at year 12 is the battery and inverter replacement.',
  s4h: 'Your home, your numbers', s4p: 'Type what you pay today, pick a package — or set your own number of panels and batteries — and every figure below turns into your own.',
  c4k: 'Calculator', c4h: 'When does solar pay back for you?', qHome: 'Your home', hSmall: 'Small', hMed: 'Medium', hLarge: 'Large',
  homeHint: { small: 'About 430 kWh a month · 5 panels (3.3 kW), 1 battery · 4 amperes', medium: 'About 680 kWh a month · 8 panels (5.2 kW), 1 battery · 6 amperes', large: 'About 1,080 kWh a month · 10 panels (6.5 kW), 2 batteries · 8 amperes' },
  qSrc: 'Your power today', qPrice: 'System price',
  qRunaki: 'Your Runaki bill, on average', qGen: 'Your generator, a month', iqdMonth: 'IQD / month', genHint: 'Amperes × price per ampere. Write 0 if you have no generator.', qPkg: 'Solar package', qPanels: 'Panels (650 W)', qBatts: 'Lithium batteries', sysHint: '{n} panels, {kw} kW · makes about {kwh} kWh a month', battN: '{n} × 5.1 kWh battery', battNone: 'no battery: solar by day, the grid at night', myBills: 'You pay about {before} IQD a month today; with this system, about {after} IQD.', myGenStays: 'Without a battery the generator stays.', myEmpty: 'Write your bills above to see your own numbers.',
  priceHint: 'Slide left for 2026 prices (equipment down about 40%, zero customs duty since October 2026).',
  oPay: 'years to pay back', oSave: 'saved in the first year', o25: 'ahead after 25 years',
  c4cap: 'Estimates, not a quote. Ask a registered installer for a written price and a shade check of your roof.',
  honest: 'An honest note: solar pays back fastest in homes that use a lot of power or pay a generator. A small home on Runaki alone that stays inside the first and cheapest step (72 dinars) saves little, and its money can take fifteen years or more to come back. For those homes insulation comes first; a small system makes sense once net metering is in force.',
  s5h: 'Your bill, before and after', s5p: 'Without solar the family pays the generator every month of the year, on top of the grid. With panels and a battery the generator goes, and on the stepped tariff solar removes the most expensive kilowatt-hours first — so the saving is largest in summer.',
  c5k: 'Large family on Runaki and a generator', c5h: 'Monthly spending on electricity (USD)', lgBefore: 'Runaki + generator, without solar', lgAfter: 'With {kw} kW and a battery (generator cancelled)',
  c5cap: 'Same family and system as above, first year. Power sent to the grid earns nothing until net metering is in force.',
  s6h: 'Four things that make it pay faster',
  four: [['Lower prices.', 'Equipment has fallen by about 40%. A standard 10-ampere home system cost $1,500–3,000 in early 2026, and in October 2026 Iraq’s cabinet approved zero customs duty on imported solar systems.'],
         ['Net metering.', 'The Ministry of Electricity has sent grid-connection rules for smart meters to the State Council. Once in force, what your roof sends to the grid by day will be taken off your bill — no sunshine wasted, and a shorter payback.'],
         ['Interest-free loans.', 'The Central Bank of Iraq’s green lending programme gives interest-free loans for renewable energy through registered banks, with a one-time fee of 6%.'],
         ['Insulation first.', 'Every kilowatt-hour an insulated house does not need is one the panels do not have to make: a smaller system, a lower price, and a bill that stays in the cheaper steps.']],
  s7h: 'Before you buy: an architect’s checklist',
  check: [['Face south, tilt about 30°.', 'In Erbil, panels facing south at around 31° give the most over a year.'],
          ['No shadows.', 'A water tank, a stair room or the neighbour’s new floor can cut output sharply. Check shade in winter, when the sun is low.'],
          ['Make sure the roof can carry it.', 'Panels and frames add roughly 15–20 kg per square metre. Anchor them against wind and keep a walkway for cleaning and roof repairs.'],
          ['Clean every two to three weeks in summer.', 'Dust is our biggest loss — about 8% a year even with regular cleaning.'],
          ['Buy quality, with paper.', 'Tier 1 panels, lithium iron phosphate (LiFePO4) batteries, a hybrid inverter, written warranties and a registered installer.'],
          ['Design new buildings solar-ready.', 'A clear south-facing roof, a cable route from roof to meter, and space for the inverter and battery.']],
  apK: 'An appeal', apH: 'Let every roof work',
  apP: 'Kurdistan has the sun, the roofs and, now, a grid that can take power back. What it needs is rules. As Architect Aram Mizuri, I urge the Kurdistan Regional Government and the Ministry of Electricity to bring net metering into force without delay, to make interest-free loans for home solar easy to reach in every bank, to set standards and a register for installers, and to require new buildings to be solar-ready. Every roof that makes its own power is one less load on the grid in August, one less generator in the street, and money that stays with families.',
  quote: '“Every roof in Kurdistan is a small power station waiting to be switched on. Let us not leave our sunshine unused.”', cite: 'Aram Mizuri · Architect',
  asH: 'How we counted', srH: 'Sources',
  assume: ['System: {cost} for {panels} panels of 650 W ({kw} kW), a {inv} kW hybrid inverter, {battKwh} kWh of lithium batteries and installation — unit prices from a 2025 Kurdistan quote in the GIZ study, with the panels updated to today’s usual 650 W at about $100 each.',
           'Output: 1,566.5 kWh per kW a year for Erbil (PVGIS), less 8% for dust; panels lose 0.5% a year.',
           '80% of the output is used in the home; nothing is paid for power exported to the grid.',
           'Battery and inverter replaced once, in year 12, at 78% of today’s price.',
           'Runaki tariffs of May 2025, held flat. If they rise as subsidies end, the savings grow.',
           'Generator: {amps} amperes at 17,500 dinars an ampere a month. With {battKwh} kWh of batteries the family cancels the generator subscription; the battery covers grid cuts.',
           '1 USD = 1,520 IQD. Figures are rounded.',
           'Without a battery: {nbCost}, half the output used in the home by day, the generator kept; the inverter is replaced in year 12.'] },

ku: { dir: 'rtl', loc: 'ar-IQ',
  kicker: 'لێکۆڵینەوەی ئارام مزووری · وزە · بەشی دووەم',
  title: 'خۆر لەسەر بانەکانمان: وزەی خۆر بە ڕاستی چەندی تێدەچێت بۆ خێزانێک لە کوردستان، و چەند زوو پارەکەی دەگەڕێتەوە',
  stand: 'عەزل ئەو کارەبایە کەم دەکاتەوە کە ماڵێک پێویستیەتی. وزەی خۆر بەشێک لەو کارەبایە لەسەر بانەکە بەرهەم دەهێنێت. نرخی سیستەمێکی ئاسایی خێزانێکمان لە هەولێر بەراورد کرد لەگەڵ ئەوەی خێزانەکان ئەمڕۆ بە ڕاستی دەیدەن — پسوولەی ڕووناکی و مۆلیدەی گەڕەک پێکەوە — ساڵ بە ساڵ، بۆ ماوەی بیست و پێنج ساڵ.',
  by: 'ئارام مزووری · ئەندازیاری تەلارساز', date: 'کانوونی یەکەمی ٢٠٢٦', read: '٨ خولەک خوێندنەوە',
  intro: ["ئەم وتارە دەپرسێت: ئایا بەکارهێنانی ئەو وزەیە لە ڕووی داراییەوە باشترە لە پارەدان بە ڕووناکی و مۆلیدە؟ و ئەگەر وایە، پارەکە لە چەند ساڵدا دەگەڕێتەوە؟"],
  minK: 'لە یەک خولەکدا',
  tiles: [['1440', 'kWh', 'ئەوەی یەک کیلۆوات پانێڵ لە ساڵێکدا لە هەولێر بەرهەمی دەهێنێت، دوای تۆز'],
          ['$5000', '', 'سیستەمێکی ئاسایی خێزانێکی گەورە: {kw} کیلۆوات پانێڵ و {battKwh} کیلۆوات‌کاتژمێر پاتری لیسیۆم'],
          ['{pay}', 'ساڵ', 'تا نرخەکەی دەگەڕێتەوە بۆ خێزانێکی گەورە کە پارەی ڕووناکی و مۆلیدە دەدات، وەک زۆربەی ماڵەکان — نزیکەی {payGrid} ساڵ تەنها لەسەر ڕووناکی'],
          ['{y25}', '', 'ئەوەی دوای ٢٥ ساڵ لە گیرفانی خێزانەکەدا دەمێنێتەوە، تەنانەت دوای یەکجار گۆڕینی پاتری و ئینڤێرتەر']],
  s0h: 'چی دەکڕیت، و پارەکە بۆ کوێ دەچێت',
  s0p: "سیستەمێکی وزەی خۆر چوار بەشی سەرەکیی هەیە: پانێڵ، ئینڤێرتەر، پاتری و دامەزراندن. قەبارەی سیستەمەکە بەپێی قەبارەی خێزانەکە دەگۆڕێت: خێزانی بچووک زۆرجار ٨ پانێڵ و یەک پاتری دادەنێت، خێزانی مامناوەند ١٤ پانێڵ و یەک پاتری، و خێزانی گەورە ٢٠ پانێڵ و دوو پاتری.", s0p2: "لە خوارەوە قەبارەی خێزانەکەت هەڵبژێرە بۆ ئەوەی ببینیت هەر دۆلارێک بۆ چی دەچێت. نرخەکان لە نرخی کۆمپانیاکانی وزەی خۆر لە کوردستان لە ٢٠٢٥ وەرگیراون و لە مانگێکەوە بۆ مانگێک و لە براندێکەوە بۆ براندێکی تر دەگۆڕێن؛ بۆیە وەک ڕێنمایی بیانخوێنەوە، نەک نرخی فەرمی.",
  c0k: 'لیستی کەلوپەل', c0h: 'سیستەمێکی خێزان، دانە بە دانە (دۆلار)', bYes: 'لەگەڵ پاتری', bNo: 'بەبێ پاتری', total: 'کۆی گشتی',
  items: [['پانێڵی خۆر', '١٠ × ٦٥٠ وات (٦٫٥ کیلۆوات)، هەریەکە ١٠٠ دۆلار', 800, 'تیشکی خۆر لەسەر بان دەکەن بە کارەبا. ٢٥ ساڵ یان زیاتر دەمێننەوە.'],
          ['ئینڤێرتەری هایبرید', '١٠ کیلۆوات، یەک دانە', 800, 'مێشکی سیستەمەکە: کارەبای پانێڵەکان دەکات بە کارەبای ماڵ و بڕیار دەدات چی بچێت بۆ ماڵ، پاتری یان تۆڕ.'],
          ['پاتری لیسیۆم', 'دوو پاتری، کۆی ١٠٫٢ کیلۆوات‌کاتژمێر، هەریەکە ١٬٣٠٠ دۆلار', 2600, 'خۆری ڕۆژ بۆ ئێوارە و بۆ کاتی بڕانی تۆڕ هەڵدەگرن. ئەمەیە کە ڕێگە بە خێزانەکە دەدات مۆلیدە هەڵبوەشێنێتەوە.'],
          ['دامەزراندن', 'چوارچێوە، کێبڵ، پاراستن و کرێی کار', 600, 'چوارچێوەی هەڵواسین، کێبڵکێشان، بڕەر و ئێرسکردن، لەلایەن دامەزرێنەرەوە.']],
  capNote: 'دابەشکردن: نرخی یەکەکان لە نرخێکی ٢٠٢٥ی کوردستانە لە لێکۆڵینەوەی GIZ (پێشنیاری ٣)، بە نوێکردنەوەی پانێڵەکان بۆ ٦٥٠ واتی ئاسایی ئەمڕۆ بە نزیکەی ١٠٠ دۆلار؛ نرخی ئینڤێرتەری هەر قەبارەیەک خەمڵێنراوە. لەو کاتەوە نرخەکان دابەزیون، و لە تشرینی یەکەمی ٢٠٢٦ەوە باجی گومرگی کەلوپەلی وزەی خۆر سفرە.',
  nbh: 'بەبێ پاتری',
  nbp: 'خێزانێک دەتوانێت پاترییەکان نەکڕێت و لە جیاتی {cost} نزیکەی {nbCost} بدات. ئەو کاتە پانێڵەکان تەنها تا خۆر هەبێت کارەبای ماڵ دەدەن: سەلاجە، فێنککەرەوەکان و پەمپی ئاو بە ڕۆژ لەسەر بانەکە کار دەکەن، و بە شەو ماڵەکە دەگەڕێتەوە سەر ڕووناکی — و لە کاتی بڕانیشدا سەر مۆلیدە. بەبێ پاتری بەشێکی زیاتری خۆری نیوەڕۆ بە فیڕۆ دەچێت و مۆلیدەکە هەڵناوەشێنرێتەوە، بۆیە پارەکە هێواشتر دەگەڕێتەوە: لە نزیکەی {payNB} ساڵدا بۆ خێزانەکەمان. کاتێک نێت میتەرینگ جێبەجێ بکرێت، تۆڕەکە خۆی وەک پاتری کار دەکات — ئەوەی بانەکە بە ڕۆژ دەینێرێت لەوەی ماڵەکە بە شەو بەکاری دەهێنێت دەبڕدرێت.',
  qBatt: 'پاتری', panelsSpec: '{n} × ٦٥٠ وات ({kw} کیلۆوات)، هەریەکە ١٠٠ دۆلار', invSpec: 'هایبریدی {kw} کیلۆوات، یەک دانە', battSpec1: 'یەک پاتری، ٥٫١ کیلۆوات‌کاتژمێر، ١٬٣٠٠ دۆلار', battSpecN: '{n} پاتری، کۆی {kwh} کیلۆوات‌کاتژمێر، هەریەکە ١٬٣٠٠ دۆلار',
  s1h: 'سێ ڕێگە بۆ پارەدان بۆ کیلۆوات‌کاتژمێرێک',
  s1p: 'زۆربەی ماڵەکانی هەرێم ئێستا دوو جار پارەی کارەبا دەدەن. پسوولەی تۆڕی ڕووناکی بە پلەیە: ٧٢ دینار بۆ هەر کیلۆوات‌کاتژمێرێک بۆ یەکەم ٤٠٠ کیلۆوات‌کاتژمێر لە مانگێکدا، و تا ٣٥٠ دینار بەرز دەبێتەوە بۆ سەرووی ١٬٦٠٠ کیلۆوات‌کاتژمێر. و بۆ پڕکردنەوەی بڕانی تۆڕ، زۆربەی خێزانەکان مۆلیدەی گەڕەکیشیان هێشتووەتەوە و بە ئەمپێر پارە دەدەن — نزیکەی ١٧٬٥٠٠ دینار بۆ هەر ئەمپێرێک لە مانگێکدا، کارەباکە بەکاربهێنن یان نا. وزەی خۆر پسوولەی مانگانەی نییە: یەکجار پارە دەدەیت و پانێڵەکان بیست و پێنج ساڵ کار دەکەن. ئەگەر تێچووەکەی بەسەر تەمەنیدا دابەش بکەین، سیستەمێکی ماڵ نزیکەی ١٣٠ دینار بۆ هەر کیلۆوات‌کاتژمێرێک تێدەچێت — کەمتر لە پلە بەرزەکانی تۆڕ، و بەشێکی بچووک لەوەی مۆلیدە بۆ هەر یەکەیەکی بەکارهاتوو وەری دەگرێت.',
  c1k: 'بەراورد', c1h: 'یەک کیلۆوات‌کاتژمێر چەندی تێدەچێت (دینار)',
  costLabels: ['تۆڕ، یەکەم ٤٠٠ کیلۆوات‌کاتژمێر', 'تۆڕ، ٤٠١ تا ٨٠٠', 'تۆڕ، ٨٠١ تا ١٬٢٠٠', 'تۆڕ، ١٬٢٠١ تا ١٬٦٠٠', 'تۆڕ، سەرووی ١٬٦٠٠', 'مۆلیدەی گەڕەک', 'بانی خۆت (لە ٢٥ ساڵدا)'],
  c1cap: 'تۆڕ: نرخی نیشتەجێبوونی ڕووناکی، ئایاری ٢٠٢٥. مۆلیدە: خەمڵاندنی سەنتەری ئینلیل بۆ هەر کیلۆوات‌کاتژمێرێکی بەکارهاتوو، گونجێنراو بۆ ١٧٬٥٠٠ دینار بۆ ئەمپێرێک. وزەی خۆر: سەنتەری ئینلیل، بەدرێژایی تەمەنی سیستەمەکە (تشرینی یەکەمی ٢٠٢٦).',
  s2h: 'خۆر مانگ بە مانگ چی دەدات',
  s2p: 'هەولێر یەکێکە لە خۆرەتاوترین شوێنەکانی ناوچەکە. سیستەمێکی {kw} کیلۆوات نزیکەی {kwhYr} کیلۆوات‌کاتژمێر لە ساڵێکدا بەرهەم دەهێنێت: تا {kwhSum} لە مانگێکدا لە هاویندا، کاتێک فێنککەرەوەکان پسوولە دەبەنە پلە گرانەکان، و نزیکەی {kwhWin} لە ناوەڕاستی زستاندا. ئەم گونجانە هۆکاری ئەوەیە کە لێرە وزەی خۆر خێراتر لە ئەوروپا پارەکەی دەگەڕێتەوە — خۆر ڕێک لەو کاتەدا بەهێزترە کە کارەبا گرانترە.',
  c2k: 'بانێکی {kw} کیلۆوات لە هەولێر', c2h: 'خۆری سەر بان بەرامبەر بەکارهێنانی خێزانێکی گەورە (کیلۆوات‌کاتژمێر لە مانگێکدا)', lgSun: 'بەرهەمی پانێڵەکان', lgUse: 'بەکارهێنانی خێزانەکە',
  months: ['کانوونی دووەم','شوبات','ئازار','نیسان','ئایار','حوزەیران','تەممووز','ئاب','ئەیلوول','تشرینی یەکەم','تشرینی دووەم','کانوونی یەکەم'],
  mshort: ['ک٢','شوبات','ئازار','نیسان','ئایار','حوزەیران','تەممووز','ئاب','ئەیلوول','ت١','ت٢','ک١'],
  c2cap: 'بەرهەم: بەرهەمی PVGIS بۆ هەولێر (١٬٥٦٦٫٥ کیلۆوات‌کاتژمێر بۆ هەر کیلۆواتێک لە ساڵێکدا) کەمتر ٪٨ بۆ تۆز، بەپێی خۆری وەرزیی NASA POWER دابەشکراوە. بەکارهێنان: نموونەی خێزانێکی هەولێر بە فێنککەرەوە لە هاوین و گەرمکەرەوەی کارەبایی لە زستاندا.',
  s3h: 'پارەکە کەی دەگەڕێتەوە؟',
  s3p1: "بەر لە وزەی خۆر: خێزانێکی گەورە لە هەولێر، وەک زۆربەی ماڵەکان، هەم پارەی ڕووناکی دەدات و هەم پارەی مۆلیدە. لە ساڵێکدا نزیکەی {gridBill} بۆ ڕووناکی دەدات، و {genBill} بۆ {amps} ئەمپێر مۆلیدە. کۆی گشتی: {both} لە ساڵێکدا.", s3p1b: "دوای وزەی خۆر: بە سیستەمێکی {kw} کیلۆوات و {battKwh} کیلۆوات‌کاتژمێر پاتری، پاترییەکان لە کاتی بڕانی کارەبادا ماڵەکە بەڕێوە دەبەن، بۆیە خێزانەکە پێویستی بە مۆلیدە نامێنێت. پسوولەی ڕووناکیش دادەبەزێت بۆ نزیکەی {after} لە ساڵێکدا.", s3p1c: "ئەنجام: سیستەمەکە لە نزیکەی {pay} ساڵدا پارەکەی دەگەڕێتەوە. دوای دە ساڵ، و دوای گەڕانەوەی نرخی سیستەمەکە، خێزانەکە نزیکەی {y10} لە قازانجدایە؛ دوای بیست و پێنج ساڵ نزیکەی {y25}، تەنانەت دوای گۆڕینی پاتری و ئینڤێرتەر لە ساڵی دوازدەدا.",
  s3p2: "ئەگەر خێزانەکە تەنها پارەی ڕووناکی بدات، پارەکە لە نزیکەی {payGrid} ساڵدا دەگەڕێتەوە؛ ئەگەر تەنها پارەی مۆلیدە بدات، لە نزیکەی {payGen} ساڵدا. هۆی ئەوەی پارەکە ئەوەندە خێرا دەگەڕێتەوە ئەوەیە کە زۆربەی ماڵەکان پارەی هەردووکیان دەدەن.",
  c3k: 'بیست و پێنج ساڵ', c3h: 'پارەی خەرجکراو و گەڕاوە، ساڵ بە ساڵ (دۆلار)', srcBoth: 'ڕووناکی + مۆلیدە', srcGrid: 'تەنها ڕووناکی', srcGen: 'تەنها مۆلیدە',
  yrs: 'ساڵ', year: 'ساڵ', afterY: 'دوای {n} ساڵ',
  c3cap: 'لە خوار هێڵەکەوە سیستەمەکە هێشتا خەریکی دانەوەی نرخی خۆیەتی؛ لە سەرەوەی، هەموو دۆلارێک هی خێزانەکەیە. دابەزینەکەی ساڵی ١٢ گۆڕینی پاتری و ئینڤێرتەرە.',
  s4h: 'ماڵەکەی تۆ، ژمارەکانی تۆ', s4p: 'ئەوەی ئەمڕۆ دەیدەیت بنووسە، پاکێجێک هەڵبژێرە — یان ژمارەی پانێڵ و پاتری خۆت دابنێ — و هەموو ژمارەکانی خوارەوە دەبنە هی خۆت.',
  c4k: 'ژمێرەر', c4h: 'وزەی خۆر کەی پارەکەت بۆ دەگەڕێنێتەوە؟', qHome: 'ماڵەکەت', hSmall: 'بچووک', hMed: 'مامناوەند', hLarge: 'گەورە',
  homeHint: { small: 'نزیکەی ٤٣٠ کیلۆوات‌کاتژمێر لە مانگێکدا · ٥ پانێڵ (٣٫٣ کیلۆوات)، ١ پاتری · ٤ ئەمپێر', medium: 'نزیکەی ٦٨٠ کیلۆوات‌کاتژمێر لە مانگێکدا · ٨ پانێڵ (٥٫٢ کیلۆوات)، ١ پاتری · ٦ ئەمپێر', large: 'نزیکەی ١٬٠٨٠ کیلۆوات‌کاتژمێر لە مانگێکدا · ١٠ پانێڵ (٦٫٥ کیلۆوات)، ٢ پاتری · ٨ ئەمپێر' },
  qSrc: 'کارەبای ئەمڕۆت', qPrice: 'نرخی سیستەم',
  qRunaki: 'پسوولەی ڕووناکیت، بە تێکڕا', qGen: 'مۆلیدەکەت، لە مانگێکدا', iqdMonth: 'دینار / مانگ', genHint: 'ئەمپێر × نرخی هەر ئەمپێرێک. ئەگەر مۆلیدەت نییە ٠ بنووسە.', qPkg: 'پاکێجی خۆر', qPanels: 'پانێڵ (٦٥٠ وات)', qBatts: 'پاتری لیسیۆم', sysHint: '{n} پانێڵ، {kw} کیلۆوات · نزیکەی {kwh} کیلۆوات‌کاتژمێر لە مانگێکدا بەرهەم دەهێنێت', battN: '{n} × پاتری ٥٫١ کیلۆوات‌کاتژمێر', battNone: 'بەبێ پاتری: بە ڕۆژ خۆر، بە شەو تۆڕ', myBills: 'ئەمڕۆ نزیکەی {before} دینار لە مانگێکدا دەدەیت؛ بەم سیستەمە نزیکەی {after} دینار.', myGenStays: 'بەبێ پاتری مۆلیدەکە دەمێنێتەوە.', myEmpty: 'پسوولەکانت لە سەرەوە بنووسە بۆ بینینی ژمارەکانی خۆت.',
  priceHint: 'بۆ نرخەکانی ٢٠٢٦ بەرەو ڕاست ڕایبکێشە (کەلوپەل نزیکەی ٪٤٠ هەرزانتر بووە، و لە تشرینی یەکەمی ٢٠٢٦ەوە باجی گومرگی سفرە).',
  oPay: 'ساڵ تا پارەکە دەگەڕێتەوە', oSave: 'پاشەکەوت لە ساڵی یەکەمدا', o25: 'قازانج دوای ٢٥ ساڵ',
  c4cap: 'خەمڵاندنە، نەک نرخی فەرمی. داوای نرخێکی نووسراو و پشکنینی سێبەری بانەکەت لە دامەزرێنەرێکی تۆمارکراو بکە.',
  honest: 'تێبینییەکی ڕاستگۆیانە: وزەی خۆر بە خێراترین شێوە پارە دەگەڕێنێتەوە بۆ ئەو ماڵانەی کارەبای زۆر بەکاردەهێنن یان پارەی مۆلیدە دەدەن. ماڵێکی بچووک کە تەنها لەسەر ڕووناکییە و لە یەکەم و هەرزانترین پلەدا (٧٢ دینار) دەمێنێتەوە کەم پاشەکەوت دەکات، و لەوانەیە پازدە ساڵ یان زیاتری پێ بچێت تا پارەکەی بگەڕێتەوە. بۆ ئەو ماڵانە عەزل یەکەمە؛ سیستەمێکی بچووک کاتێک مانای هەیە کە نێت میتەرینگ جێبەجێ بکرێت.',
  s5h: 'پسوولەکەت، پێش و دوای', s5p: 'بەبێ وزەی خۆر خێزانەکە هەموو مانگێکی ساڵ پارەی مۆلیدە دەدات، جگە لە تۆڕ. بە پانێڵ و پاتری مۆلیدەکە نامێنێت، و لەسەر نرخی پلەیی وزەی خۆر یەکەم جار گرانترین کیلۆوات‌کاتژمێرەکان لادەبات — بۆیە پاشەکەوتەکە لە هاویندا لە هەمووان زیاترە.',
  c5k: 'خێزانێکی گەورە لەسەر ڕووناکی و مۆلیدە', c5h: 'خەرجی مانگانەی کارەبا (دۆلار)', lgBefore: 'ڕووناکی + مۆلیدە، بەبێ وزەی خۆر', lgAfter: 'بە {kw} کیلۆوات و پاتری (مۆلیدە هەڵوەشێنرایەوە)',
  c5cap: 'هەمان خێزان و سیستەمی سەرەوە، ساڵی یەکەم. کارەبای نێردراو بۆ تۆڕ هیچ پارەیەک ناهێنێت تا نێت میتەرینگ جێبەجێ دەکرێت.',
  s6h: 'چوار شت کە پارەکە خێراتر دەگەڕێننەوە',
  four: [['نرخی کەمتر.', 'نرخی کەلوپەلەکان نزیکەی ٪٤٠ دابەزیوە. سیستەمێکی ئاسایی ١٠ ئەمپێری ماڵ لە سەرەتای ٢٠٢٦دا ١٬٥٠٠ تا ٣٬٠٠٠ دۆلار بوو، و لە تشرینی یەکەمی ٢٠٢٦دا ئەنجومەنی وەزیرانی عێراق باجی گومرگی سەر سیستەمە هاوردەکراوەکانی وزەی خۆری سفر کرد.'],
         ['نێت میتەرینگ.', 'وەزارەتی کارەبا ڕێساکانی بەستنەوە بە تۆڕ لە ڕێگەی میتەری زیرەکەوە ناردووە بۆ ئەنجومەنی شوورا. کاتێک جێبەجێ بکرێت، ئەوەی بانەکەت بە ڕۆژ دەینێرێت بۆ تۆڕ لە پسوولەکەت دەبڕدرێت — هیچ تیشکێکی خۆر بە فیڕۆ ناچێت، و ماوەی گەڕانەوەی پارە کورتتر دەبێتەوە.'],
         ['قەرزی بێ سوود.', 'بەرنامەی قەرزی سەوزی بانکی ناوەندیی عێراق قەرزی بێ سوود بۆ وزەی نوێبووەوە دەدات لە ڕێگەی بانکە تۆمارکراوەکانەوە، بە کرێیەکی یەکجاریی ٪٦.'],
         ['یەکەم عەزل.', 'هەر کیلۆوات‌کاتژمێرێک کە خانوویەکی عەزلکراو پێویستی پێی نییە، یەکێکە کە پانێڵەکان ناچار نین بەرهەمی بهێنن: سیستەمێکی بچووکتر، نرخێکی کەمتر، و پسوولەیەک کە لە پلە هەرزانەکاندا دەمێنێتەوە.']],
  s7h: 'پێش کڕین: لیستی پشکنینی ئەندازیارێکی تەلارساز',
  check: [['ڕووی لە باشوور بێت، بە لاری نزیکەی ٣٠ پلە.', 'لە هەولێر پانێڵی ڕووەو باشوور بە نزیکەی ٣١ پلە زۆرترین بەرهەم لە ساڵێکدا دەدات.'],
          ['سێبەر نەبێت.', 'تانکی ئاو، ژووری پلیکانە یان نهۆمی نوێی دراوسێ دەتوانێت بەرهەم بە توندی کەم بکاتەوە. سێبەر لە زستاندا بپشکنە، کاتێک خۆر نزمە.'],
          ['دڵنیابە بانەکە دەتوانێت هەڵیبگرێت.', 'پانێڵ و چوارچێوەکان نزیکەی ١٥ تا ٢٠ کیلۆگرام بۆ هەر مەترێکی چوارگۆشە زیاد دەکەن. دژی با بیانبەستە و ڕێڕەوێک بۆ پاککردنەوە و چاککردنەوەی بان بهێڵەرەوە.'],
          ['لە هاویندا هەر دوو بۆ سێ هەفتە جارێک پاکی بکەرەوە.', 'تۆز گەورەترین زیانمانە — نزیکەی ٪٨ لە ساڵێکدا تەنانەت بە پاککردنەوەی بەردەوامیش.'],
          ['کوالیتی بکڕە، بە بەڵگەنامەوە.', 'پانێڵی Tier 1، پاتری لیسیۆم ئایرن فۆسفێت (LiFePO4)، ئینڤێرتەری هایبرید، گەرەنتیی نووسراو و دامەزرێنەرێکی تۆمارکراو.'],
          ['بینای نوێ ئامادەی وزەی خۆر دیزاین بکە.', 'بانێکی ڕووەو باشووری چۆڵ، ڕێڕەوی کێبڵ لە بانەوە بۆ میتەر، و شوێن بۆ ئینڤێرتەر و پاتری.']],
  apK: 'داوایەک', apH: 'با هەموو بانێک کار بکات',
  apP: 'کوردستان خۆری هەیە، بانی هەیە، و ئێستا تۆڕێکی هەیە کە دەتوانێت کارەبا وەربگرێتەوە. ئەوەی پێویستیەتی یاسا و ڕێسایە. وەک ئەندازیاری تەلارساز ئارام مزووری، داوا لە حکومەتی هەرێمی کوردستان و وەزارەتی کارەبا دەکەم کە بەبێ دواکەوتن نێت میتەرینگ جێبەجێ بکەن، قەرزی بێ سوود بۆ وزەی خۆری ماڵان لە هەموو بانکێکدا ئاسان بکەن، ستاندارد و تۆمارێک بۆ دامەزرێنەران دابنێن، و بینا نوێیەکان ناچار بکەن ئامادەی وزەی خۆر بن. هەر بانێک کە کارەبای خۆی بەرهەم بهێنێت، بارێکی کەمترە لەسەر تۆڕ لە مانگی ئابدا، مۆلیدەیەکی کەمترە لە شەقامدا، و پارەیەکە کە لای خێزانەکان دەمێنێتەوە.',
  quote: '«هەر بانێک لە کوردستان وێستگەیەکی بچووکی کارەبایە کە چاوەڕێی هەڵکردنە. با تیشکی خۆرمان بە فیڕۆ نەدەین.»', cite: 'ئارام مزووری · ئەندازیاری تەلارساز',
  asH: 'چۆن ژماردمان', srH: 'سەرچاوەکان',
  assume: ['سیستەم: {cost} بۆ {panels} پانێڵی ٦٥٠ وات ({kw} کیلۆوات)، ئینڤێرتەرێکی هایبریدی {inv} کیلۆوات، {battKwh} کیلۆوات‌کاتژمێر پاتری لیسیۆم و دامەزراندن — نرخی یەکەکان لە نرخێکی ٢٠٢٥ی کوردستان لە لێکۆڵینەوەی GIZ، بە نوێکردنەوەی پانێڵەکان بۆ ٦٥٠ واتی ئاسایی ئەمڕۆ بە نزیکەی ١٠٠ دۆلار.',
           'بەرهەم: ١٬٥٦٦٫٥ کیلۆوات‌کاتژمێر بۆ هەر کیلۆواتێک لە ساڵێکدا بۆ هەولێر (PVGIS)، کەمتر ٪٨ بۆ تۆز؛ پانێڵەکان ساڵانە ٪٠٫٥ لاواز دەبن.',
           '٪٨٠ی بەرهەم لە ماڵەکەدا بەکاردێت؛ هیچ پارەیەک بۆ کارەبای نێردراو بۆ تۆڕ نادرێت.',
           'پاتری و ئینڤێرتەر یەکجار دەگۆڕدرێن، لە ساڵی ١٢دا، بە ٪٧٨ی نرخی ئەمڕۆ.',
           'نرخەکانی ڕووناکی ئایاری ٢٠٢٥، بە جێگیری. ئەگەر بە کۆتاییهاتنی پاڵپشتی بەرز ببنەوە، پاشەکەوتەکە زیاتر دەبێت.',
           'مۆلیدە: {amps} ئەمپێر بە ١٧٬٥٠٠ دینار بۆ هەر ئەمپێرێک لە مانگێکدا. بە {battKwh} کیلۆوات‌کاتژمێر پاتری خێزانەکە بەشداریی مۆلیدە هەڵدەوەشێنێتەوە؛ پاترییەکە بڕانی تۆڕ پڕ دەکاتەوە.',
           '١ دۆلار = ١٬٥٢٠ دینار. ژمارەکان خڕکراونەتەوە.',
           'بەبێ پاتری: {nbCost}، نیوەی بەرهەم بە ڕۆژ لە ماڵدا بەکاردێت، مۆلیدە دەمێنێتەوە؛ ئینڤێرتەر لە ساڵی ١٢دا دەگۆڕدرێت.'] },

ar: { dir: 'rtl', loc: 'ar-IQ',
  kicker: 'أبحاث آرام مزوري · الطاقة · الجزء الثاني',
  title: 'الشمس على أسطحنا: كم تكلّف الطاقة الشمسية فعلاً عائلةً في كوردستان، ومتى تستردّ ثمنها',
  stand: 'العزل الحراري يقلّل الكهرباء التي يحتاجها البيت، والطاقة الشمسية تنتج جزءاً منها على السطح. قارنّا كلفة منظومة عائلية نموذجية في أربيل بما تدفعه العائلات فعلاً اليوم — فاتورة «روناكي» ومولّدة الحيّ معاً — سنةً بعد سنة، على مدى خمس وعشرين سنة.',
  by: 'آرام مزوري · مهندس معماري', date: 'كانون الأول ٢٠٢٦', read: '٨ دقائق قراءة',
  intro: ["يسأل هذا المقال: هل استخدام تلك الطاقة أوفر مالياً من الدفع لروناكي والمولّدة؟ وإن كان كذلك، ففي كم سنة يعود المال؟"],
  minK: 'في دقيقة واحدة',
  tiles: [['1440', 'kWh', 'ما ينتجه كيلوواط واحد من الألواح في السنة في أربيل، بعد الغبار'],
          ['$5000', '', 'منظومة نموذجية لعائلة كبيرة: {kw} كيلوواط من الألواح و{battKwh} كيلوواط ساعة من بطاريات الليثيوم'],
          ['{pay}', 'سنوات', 'لاسترداد الثمن لعائلة كبيرة تدفع لروناكي وللمولّدة، كمعظم البيوت — ونحو {payGrid} سنوات على روناكي وحدها'],
          ['{y25}', '', 'ما يبقى في جيب العائلة بعد ٢٥ سنة، حتى بعد استبدال البطارية والعاكس مرة واحدة']],
  s0h: 'ماذا تشتري، وأين يذهب المال',
  s0p: "للمنظومة الشمسية أربعة أجزاء رئيسية: الألواح، والعاكس، والبطاريات، والتركيب. ويتبع حجمها حجم العائلة: فالعائلة الصغيرة تركّب عادةً ٨ ألواح وبطارية واحدة، والمتوسطة ١٤ لوحاً وبطارية واحدة، والكبيرة ٢٠ لوحاً وبطاريتين.", s0p2: "اختر حجم العائلة أدناه لترى أين يذهب كل دولار. الأسعار مأخوذة من أسعار شركات الطاقة الشمسية في كوردستان لعام ٢٠٢٥، وتتغيّر من شهر إلى شهر ومن علامة تجارية إلى أخرى، فاقرأها دليلاً لا عرض سعر.",
  c0k: 'قائمة المواد', c0h: 'منظومة عائلية، بنداً بنداً (دولار)', bYes: 'مع بطارية', bNo: 'من دون بطارية', total: 'المجموع',
  items: [['الألواح الشمسية', '١٠ × ٦٥٠ واط (٦٫٥ كيلوواط)، ١٠٠ دولار للوح', 800, 'تحوّل ضوء الشمس إلى كهرباء على السطح، وتدوم ٢٥ سنة أو أكثر.'],
          ['العاكس الهجين', '١٠ كيلوواط، وحدة واحدة', 800, 'عقل المنظومة: يحوّل كهرباء الألواح إلى تيار منزلي ويقرّر ما يذهب إلى البيت أو البطارية أو الشبكة.'],
          ['بطاريات الليثيوم', 'بطاريتان، ١٠٫٢ كيلوواط ساعة إجمالاً، ١٬٣٠٠ دولار للواحدة', 2600, 'تخزّن شمس النهار للمساء ولانقطاعات الشبكة، وهي ما يتيح للعائلة إلغاء المولّدة.'],
          ['التركيب', 'الهياكل والكابلات والحماية والأجور', 600, 'هياكل التثبيت، ومدّ الكابلات، والقواطع، والتأريض، على يد المركّب.']],
  capNote: 'التفصيل: أسعار الوحدات من عرض سعر من كوردستان لعام ٢٠٢٥ في دراسة GIZ (العرض ٣)، مع تحديث الألواح إلى ٦٥٠ واط المعتادة اليوم بنحو ١٠٠ دولار للوح؛ مع تقدير سعر العاكس لكل حجم. انخفضت الأسعار منذ ذلك الحين، والرسوم الجمركية على معدات الطاقة الشمسية صفر منذ تشرين الأول ٢٠٢٦.',
  nbh: 'من دون بطارية',
  nbp: 'يمكن للعائلة الاستغناء عن البطاريات ودفع نحو {nbCost} بدلاً من {cost}. عندها تغذّي الألواح البيت ما دامت الشمس مشرقة فقط: الثلاجة والمكيّفات ومضخة الماء تعمل من السطح نهاراً، وفي الليل يعود البيت إلى روناكي — وإلى المولّدة أثناء الانقطاع. ومن دون بطارية يضيع جزء أكبر من شمس الظهيرة ولا يمكن إلغاء المولّدة، فيعود المال أبطأ: في نحو {payNB} سنوات لعائلتنا. وحين يدخل صافي القياس حيّز التنفيذ تعمل الشبكة نفسها كبطارية — فما يرسله السطح نهاراً يُخصم مما يستهلكه البيت ليلاً.',
  qBatt: 'البطارية', panelsSpec: '{n} × ٦٥٠ واط ({kw} كيلوواط)، ١٠٠ دولار للوح', invSpec: 'هجين {kw} كيلوواط، وحدة واحدة', battSpec1: 'بطارية واحدة، ٥٫١ كيلوواط ساعة، ١٬٣٠٠ دولار', battSpecN: 'بطاريتان، {kwh} كيلوواط ساعة إجمالاً، ١٬٣٠٠ دولار للواحدة',
  s1h: 'ثلاث طرق لدفع ثمن الكيلوواط ساعة',
  s1p: 'معظم بيوت الإقليم تدفع اليوم ثمن الكهرباء مرتين. فاتورة شبكة روناكي تُحتسب بشرائح: ٧٢ ديناراً للكيلوواط ساعة لأول ٤٠٠ كيلوواط ساعة في الشهر، وترتفع حتى ٣٥٠ ديناراً لما فوق ١٬٦٠٠ كيلوواط ساعة. ولتغطية انقطاعات الشبكة تُبقي معظم العائلات على مولّدة الحيّ أيضاً وتدفع بالأمبير — نحو ١٧٬٥٠٠ دينار للأمبير شهرياً، استُهلكت الكهرباء أم لم تُستهلك. الطاقة الشمسية بلا فاتورة شهرية: تدفع مرة واحدة مقدّماً وتعمل الألواح خمساً وعشرين سنة. وإذا وزّعنا كلفتها على عمرها، تكلّف المنظومة المنزلية نحو ١٣٠ ديناراً للكيلوواط ساعة — أقل من الشرائح العليا للشبكة، وجزءاً صغيراً مما تكلّفه المولّدة لكل وحدة مستهلكة فعلاً.',
  c1k: 'مقارنة', c1h: 'كم يكلّف الكيلوواط ساعة الواحد (دينار)',
  costLabels: ['الشبكة، أول ٤٠٠ كيلوواط ساعة', 'الشبكة، ٤٠١ إلى ٨٠٠', 'الشبكة، ٨٠١ إلى ١٬٢٠٠', 'الشبكة، ١٬٢٠١ إلى ١٬٦٠٠', 'الشبكة، فوق ١٬٦٠٠', 'مولّدة الحيّ', 'سطحك أنت (على ٢٥ سنة)'],
  c1cap: 'الشبكة: تعرفة روناكي السكنية، أيار ٢٠٢٥. المولّدة: تقدير مركز إنليل لكل كيلوواط ساعة مستهلك فعلاً، معدّلاً إلى ١٧٬٥٠٠ دينار للأمبير. الطاقة الشمسية: مركز إنليل، على عمر المنظومة (تشرين الأول ٢٠٢٦).',
  s2h: 'ما تعطيه الشمس، شهراً بعد شهر',
  s2p: 'تحظى أربيل بواحدة من أقوى أشعة الشمس في المنطقة. منظومة بقدرة {kw} كيلوواط تنتج نحو {kwhYr} كيلوواط ساعة سنوياً: حتى {kwhSum} شهرياً في الصيف، حين تدفع المكيّفات الفواتير إلى الشرائح الغالية، ونحو {kwhWin} في منتصف الشتاء. وهذا التوافق هو سبب استرداد الطاقة الشمسية ثمنها هنا أسرع منه في أوروبا — فالشمس أقوى ما تكون حين تكون الكهرباء أغلى ما تكون.',
  c2k: 'سطح بقدرة {kw} كيلوواط في أربيل', c2h: 'شمس السطح مقابل استهلاك عائلة كبيرة (كيلوواط ساعة شهرياً)', lgSun: 'إنتاج الألواح', lgUse: 'استهلاك العائلة',
  months: ['كانون الثاني','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','تشرين الأول','تشرين الثاني','كانون الأول'],
  mshort: ['ك٢','شباط','آذار','نيسان','أيار','حزيران','تموز','آب','أيلول','ت١','ت٢','ك١'],
  c2cap: 'الإنتاج: إنتاجية PVGIS لأربيل (١٬٥٦٦٫٥ كيلوواط ساعة لكل كيلوواط سنوياً) مطروحاً منها ٨٪ للغبار، موزّعة حسب الشمس الموسمية من NASA POWER. الاستهلاك: مثال توضيحي لعائلة في أربيل تستخدم المكيّفات صيفاً والتدفئة الكهربائية شتاءً.',
  s3h: 'متى يعود المال؟',
  s3p1: "قبل الطاقة الشمسية: عائلة كبيرة في أربيل، كمعظم البيوت، تدفع لروناكي وللمولّدة معاً: نحو {gridBill} في السنة لروناكي، و{genBill} مقابل {amps} أمبير في المولّدة. المجموع: {both} في السنة.", s3p1b: "بعد الطاقة الشمسية: مع منظومة {kw} كيلوواط و{battKwh} كيلوواط ساعة من البطاريات، تُبقي البطاريات البيت يعمل عند انقطاع الشبكة، فلا تحتاج العائلة إلى المولّدة بعد ذلك. وتنخفض فاتورة روناكي إلى نحو {after} في السنة.", s3p1c: "النتيجة: تستردّ المنظومة ثمنها في نحو {pay} سنوات. بعد عشر سنوات، وبعد استرداد ثمن المنظومة، تكون العائلة رابحة بنحو {y10}، وبعد خمس وعشرين سنة بنحو {y25}، حتى بعد استبدال البطارية والعاكس في السنة الثانية عشرة.",
  s3p2: "لو دفعت العائلة لروناكي وحدها لعاد المال في نحو {payGrid} سنوات، ولو دفعت للمولّدة وحدها ففي نحو {payGen} سنوات. يعود المال بهذه السرعة لأن معظم البيوت تدفع للاثنين.",
  c3k: 'خمس وعشرون سنة', c3h: 'المال المدفوع والمستردّ، سنة بعد سنة (دولار)', srcBoth: 'روناكي + مولّدة', srcGrid: 'روناكي فقط', srcGen: 'مولّدة فقط',
  yrs: 'سنوات', year: 'السنة', afterY: 'بعد {n} سنوات',
  c3cap: 'تحت الخط ما زالت المنظومة تسدّد ثمنها؛ وفوقه كل دولار للعائلة. الانخفاض في السنة ١٢ هو استبدال البطارية والعاكس.',
  s4h: 'بيتك، أرقامك', s4p: 'اكتب ما تدفعه اليوم، واختر باقة — أو حدّد عدد ألواحك وبطارياتك بنفسك — فتصير كل الأرقام أدناه أرقامك أنت.',
  c4k: 'حاسبة', c4h: 'متى تستردّ الطاقة الشمسية ثمنها لك؟', qHome: 'بيتك', hSmall: 'صغير', hMed: 'متوسط', hLarge: 'كبير',
  homeHint: { small: 'نحو ٤٣٠ كيلوواط ساعة شهرياً · ٥ ألواح (٣٫٣ كيلوواط)، بطارية واحدة · ٤ أمبير', medium: 'نحو ٦٨٠ كيلوواط ساعة شهرياً · ٨ ألواح (٥٫٢ كيلوواط)، بطارية واحدة · ٦ أمبير', large: 'نحو ١٬٠٨٠ كيلوواط ساعة شهرياً · ١٠ ألواح (٦٫٥ كيلوواط)، بطاريتان · ٨ أمبير' },
  qSrc: 'كهرباؤك اليوم', qPrice: 'سعر المنظومة',
  qRunaki: 'فاتورة روناكي، بالمتوسط', qGen: 'مولّدتك، شهرياً', iqdMonth: 'دينار / شهر', genHint: 'الأمبيرات × سعر الأمبير. اكتب ٠ إن لم تكن لديك مولّدة.', qPkg: 'الباقة الشمسية', qPanels: 'الألواح (٦٥٠ واط)', qBatts: 'بطاريات الليثيوم', sysHint: '{n} ألواح، {kw} كيلوواط · تنتج نحو {kwh} كيلوواط ساعة شهرياً', battN: '{n} × بطارية ٥٫١ كيلوواط ساعة', battNone: 'من دون بطارية: الشمس نهاراً والشبكة ليلاً', myBills: 'تدفع اليوم نحو {before} دينار شهرياً؛ ومع هذه المنظومة نحو {after} دينار.', myGenStays: 'من دون بطارية تبقى المولّدة.', myEmpty: 'اكتب فواتيرك أعلاه لترى أرقامك.',
  priceHint: 'اسحب نحو اليمين لأسعار ٢٠٢٦ (المعدات أرخص بنحو ٤٠٪، والرسوم الجمركية صفر منذ تشرين الأول ٢٠٢٦).',
  oPay: 'سنوات حتى الاسترداد', oSave: 'توفير السنة الأولى', o25: 'الربح بعد ٢٥ سنة',
  c4cap: 'تقديرات وليست عرض سعر. اطلب من مركّب مسجّل سعراً مكتوباً وفحصاً للظل على سطحك.',
  honest: 'ملاحظة صريحة: تستردّ الطاقة الشمسية ثمنها أسرع ما يكون في البيوت التي تستهلك كهرباء كثيرة أو تدفع للمولّدة. أما البيت الصغير الذي يعتمد على روناكي وحدها ويبقى ضمن الشريحة الأولى الأرخص (٧٢ ديناراً) فيوفّر قليلاً، وقد يحتاج خمس عشرة سنة أو أكثر لاسترداد ماله. لهذه البيوت يأتي العزل أولاً، وتصبح المنظومة الصغيرة مجدية حين يدخل صافي القياس حيّز التنفيذ.',
  s5h: 'فاتورتك، قبل وبعد', s5p: 'من دون طاقة شمسية تدفع العائلة للمولّدة كل شهر من السنة، فوق فاتورة الشبكة. ومع الألواح والبطارية تُلغى المولّدة، وفي التعرفة بالشرائح تزيل الطاقة الشمسية أغلى الكيلوواط ساعات أولاً — لذلك يكون التوفير في الصيف هو الأكبر.',
  c5k: 'عائلة كبيرة على روناكي والمولّدة', c5h: 'الإنفاق الشهري على الكهرباء (دولار)', lgBefore: 'روناكي + مولّدة، من دون طاقة شمسية', lgAfter: 'مع {kw} كيلوواط وبطارية (أُلغيت المولّدة)',
  c5cap: 'العائلة والمنظومة نفسهما، السنة الأولى. الكهرباء المرسلة إلى الشبكة لا تُحتسب حتى يدخل صافي القياس حيّز التنفيذ.',
  s6h: 'أربعة أمور تُسرّع الاسترداد',
  four: [['أسعار أقل.', 'انخفضت أسعار المعدات بنحو ٤٠٪. وكانت منظومة منزلية نموذجية بقدرة ١٠ أمبير تكلّف بين ١٬٥٠٠ و٣٬٠٠٠ دولار مطلع ٢٠٢٦، وفي تشرين الأول ٢٠٢٦ أقرّ مجلس الوزراء العراقي تصفير الرسوم الجمركية على منظومات الطاقة الشمسية المستوردة.'],
         ['صافي القياس.', 'أرسلت وزارة الكهرباء تعليمات الربط بالشبكة عبر العدادات الذكية إلى مجلس الدولة. وحين تدخل حيّز التنفيذ، يُخصم ما يرسله سطحك إلى الشبكة نهاراً من فاتورتك — فلا يضيع شيء من الشمس، وتقصر مدة الاسترداد.'],
         ['قروض بلا فوائد.', 'يقدّم برنامج الإقراض الأخضر للبنك المركزي العراقي قروضاً بلا فوائد للطاقة المتجددة عبر المصارف المسجّلة، مقابل رسم لمرة واحدة قدره ٦٪.'],
         ['العزل أولاً.', 'كل كيلوواط ساعة لا يحتاجه بيت معزول هو كيلوواط ساعة لا تحتاج الألواح إلى إنتاجه: منظومة أصغر، وسعر أقل، وفاتورة تبقى في الشرائح الأرخص.']],
  s7h: 'قبل الشراء: قائمة تدقيق من مهندس معماري',
  check: [['اتجاه الجنوب وميل نحو ٣٠ درجة.', 'في أربيل تعطي الألواح المتجهة جنوباً بميل نحو ٣١ درجة أعلى إنتاج على مدار السنة.'],
          ['بلا ظلال.', 'خزّان الماء أو غرفة الدرج أو طابق الجار الجديد قد يخفّض الإنتاج بشدة. افحص الظل في الشتاء حين تكون الشمس منخفضة.'],
          ['تأكّد أن السطح يتحمّل الحمل.', 'تضيف الألواح وهياكلها نحو ١٥ إلى ٢٠ كيلوغراماً لكل متر مربع. ثبّتها ضد الرياح واترك ممراً للتنظيف وصيانة السطح.'],
          ['نظّفها كل أسبوعين إلى ثلاثة في الصيف.', 'الغبار أكبر خسائرنا — نحو ٨٪ سنوياً حتى مع التنظيف المنتظم.'],
          ['اشترِ الجودة، بالأوراق.', 'ألواح من الفئة الأولى (Tier 1)، وبطاريات ليثيوم فوسفات الحديد (LiFePO4)، وعاكس هجين، وضمانات مكتوبة، ومركّب مسجّل.'],
          ['صمّم المباني الجديدة جاهزة للطاقة الشمسية.', 'سطح جنوبي خالٍ، ومسار كابلات من السطح إلى العداد، ومكان للعاكس والبطارية.']],
  apK: 'نداء', apH: 'لنجعل كل سطح يعمل',
  apP: 'لدى كوردستان الشمس، والأسطح، والآن شبكة قادرة على استقبال الكهرباء. ما ينقصها هو القواعد. وبصفتي المهندس المعماري آرام مزوري، أدعو حكومة إقليم كوردستان ووزارة الكهرباء إلى تفعيل صافي القياس دون تأخير، وتيسير القروض بلا فوائد للطاقة الشمسية المنزلية في كل مصرف، ووضع معايير وسجلّ للمركّبين، وإلزام المباني الجديدة بأن تكون جاهزة للطاقة الشمسية. فكل سطح ينتج كهرباءه حِملٌ أقل على الشبكة في آب، ومولّدة أقل في الشارع، ومالٌ يبقى مع العائلات.',
  quote: '«كل سطح في كوردستان محطة كهرباء صغيرة تنتظر التشغيل. فلا نترك شمسنا تذهب سدى.»', cite: 'آرام مزوري · مهندس معماري',
  asH: 'كيف حسبنا', srH: 'المصادر',
  assume: ['المنظومة: {cost} لـ{panels} لوحاً بقدرة ٦٥٠ واط ({kw} كيلوواط)، وعاكس هجين {inv} كيلوواط، و{battKwh} كيلوواط ساعة من بطاريات الليثيوم مع التركيب — أسعار الوحدات من عرض سعر من كوردستان لعام ٢٠٢٥ في دراسة GIZ، مع تحديث الألواح إلى ٦٥٠ واط المعتادة اليوم بنحو ١٠٠ دولار للوح.',
           'الإنتاج: ١٬٥٦٦٫٥ كيلوواط ساعة لكل كيلوواط سنوياً لأربيل (PVGIS)، مطروحاً منها ٨٪ للغبار؛ وتفقد الألواح ٠٫٥٪ سنوياً.',
           'يُستهلك ٨٠٪ من الإنتاج داخل البيت؛ ولا يُدفع شيء مقابل الكهرباء المصدّرة إلى الشبكة.',
           'تُستبدل البطارية والعاكس مرة واحدة في السنة ١٢ بنسبة ٧٨٪ من سعر اليوم.',
           'تعرفة روناكي لأيار ٢٠٢٥ ثابتة. وإذا ارتفعت مع انتهاء الدعم يزداد التوفير.',
           'المولّدة: {amps} أمبير بسعر ١٧٬٥٠٠ دينار للأمبير شهرياً. ومع {battKwh} كيلوواط ساعة من البطاريات تلغي العائلة اشتراك المولّدة؛ فالبطارية تغطي انقطاعات الشبكة.',
           '١ دولار = ١٬٥٢٠ ديناراً. الأرقام مقرّبة.',
           'من دون بطارية: {nbCost}، ويُستهلك نصف الإنتاج في البيت نهاراً، وتبقى المولّدة؛ ويُستبدل العاكس في السنة ١٢.'] }
};

/* ---------- helpers ---------- */
let L = ({ ckb: 'ku', ku: 'ku', ar: 'ar' })[document.documentElement.lang] || 'en', src = 'both', buyBatt = true, buyHome = 'large', pkg = 'large', pkgBatt = true;
const $ = s => document.querySelector('.sol ' + s) || document.querySelector(s);
const nf = (n, d = 0) => Number(n).toLocaleString('en-US', { maximumFractionDigits: d, minimumFractionDigits: d });
const nt = (n, d = 0) => Number(n).toLocaleString(T[L].loc, { maximumFractionDigits: d, minimumFractionDigits: d });
// money in the texts: dinars first (to 3 figures), dollars after them, e.g. 2,400,000 IQD ($1,580)
const ut = n => { const a = Math.abs(n), d = Math.round(a / 10) * 10, iqd = +(d * FX).toPrecision(3), m = n < 0 ? '−' : '';
  return L === 'en' ? `${m}${nt(iqd)} IQD ($${nt(d)})` : `${m}${nt(iqd)} ${L === 'ar' ? 'دينار' : 'دینار'} (${nt(d)} ${L === 'ar' ? 'دولار' : 'دۆلار'})`; };
const usd = n => (n < 0 ? '−' : '') + '$' + nf(Math.abs(Math.round(n / 10) * 10));
// {placeholders} in the texts, worked out from the large family, so the words follow the model
const fill = s => { const h = HOMES.large, nb = run('large', 'both', 1, false), b = run('large', 'both'), g = run('large', 'grid'), n = run('large', 'gen');
  const sum = a => a.reduce((x, y) => x + y, 0), r10 = v => Math.round(v / 10) * 10, r100 = v => Math.round(v / 100) * 100;
  const v = { payNB: nt(nb.pay, 1), payGrid: nt(g.pay, 1), payGen: nt(n.pay, 1), pay: nt(b.pay, 1), y10: ut(b.cum[10]), y25: ut(b.cum[25]),
    gridBill: ut(b.gridBill), genBill: ut(b.genBill), both: ut(b.gridBill + b.genBill), after: ut(sum(b.after)),
    cost: ut(sum(h.parts)), nbCost: ut(sum(h.parts) - h.parts[2]), panels: nt(h.panels), kw: nt(h.kw, h.kw % 1 ? 1 : 0), inv: nt(h.inv), battKwh: nt(h.batts * BATT_KWH, 1),
    amps: nt(h.amps), runaki: nt(h.bill), kwhYr: nt(r100(b.kwh)), kwhSum: nt(r100(Math.max(...b.pr))), kwhWin: nt(r10(Math.min(...b.pr))),
    useYr: nt(r100(sum(g.use))), usePeak: nt(r100(Math.max(...g.use))) };
  return s.replace(/\{(\w+)\}/g, (m, k) => k in v ? v[k] : m); };
const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
function countUp(el, to, fmt, ms = 1400) {
  if (reduce) { el.textContent = fmt(to); return; }
  const t0 = performance.now(); const step = t => { const k = Math.min(1, (t - t0) / ms), e = 1 - Math.pow(1 - k, 3);
    el.textContent = fmt(to * e); if (k < 1) requestAnimationFrame(step); }; requestAnimationFrame(step);
}
function onSeen(el, fn) { if (!('IntersectionObserver' in window)) return fn();
  const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { io.disconnect(); fn(); } }), { threshold: .3 }); io.observe(el); }

/* ---------- charts (SVG, drawn per language) ---------- */
const W = 680, H = 300, PAD = { l: 52, r: 16, t: 14, b: 40 };
function svg(w, h, inner) { return `<svg viewBox="0 0 ${w} ${h}" width="100%" role="img" style="display:block;overflow:visible">${inner}</svg>`; }
function monthChart() {
  const g = run('large', 'grid'), max = Math.ceil(Math.max(...g.pr, ...g.use) / 600) * 600, rtl = T[L].dir === 'rtl', cw = (W - PAD.l - PAD.r) / 12, bw = cw * .34;
  let s = '';
  for (let v = 0; v <= max; v += 600) { const y = PAD.t + (H - PAD.t - PAD.b) * (1 - v / max);
    s += `<line x1="${PAD.l}" x2="${W - PAD.r}" y1="${y}" y2="${y}" stroke="#2C2B28"/><text x="${PAD.l - 8}" y="${y + 4}" fill="#8C877F" font-size="11" text-anchor="end">${nf(v)}</text>`; }
  for (let i = 0; i < 12; i++) { const m = rtl ? 11 - i : i, x = PAD.l + cw * i + cw / 2, base = H - PAD.b, sc = (H - PAD.t - PAD.b) / max;
    const hp = g.pr[m] * sc, hu = g.use[m] * sc;
    s += `<rect class="grow" x="${x - bw - 1}" y="${base - hp}" width="${bw}" height="${hp}" rx="3" fill="#E8B834" style="transform-origin:0 ${base}px"/>`;
    s += `<rect class="grow" x="${x + 1}" y="${base - hu}" width="${bw}" height="${hu}" rx="3" fill="#5A5650" style="transform-origin:0 ${base}px"/>`;
    s += `<text class="t" x="${x}" y="${H - PAD.b + 18}" fill="#8C877F" font-size="11" text-anchor="middle">${(T[L].mshort || T[L].months)[m]}</text>`; }
  return svg(W, H, s);
}
function cumChart(res, id) {
  const lo = Math.min(0, ...res.cum), hi = Math.max(0, ...res.cum), step = (hi - lo) > 36000 ? 10000 : 4000, min = Math.floor(lo / step) * step - step / 2, max = Math.ceil(hi / step) * step, x = y => PAD.l + (W - PAD.l - PAD.r) * (y / 25), yy = v => PAD.t + (H - PAD.t - PAD.b) * (1 - (v - min) / (max - min));
  const rtl = T[L].dir === 'rtl', X = y => rtl ? W - PAD.r - (x(y) - PAD.l) : x(y);
  let s = '';
  for (let v = Math.ceil(min / step) * step; v <= max; v += step) s += `<line x1="${PAD.l}" x2="${W - PAD.r}" y1="${yy(v)}" y2="${yy(v)}" stroke="${v === 0 ? '#8C877F' : '#2C2B28'}" ${v === 0 ? 'stroke-width="1.5"' : ''}/><text x="${rtl ? W - PAD.r + 6 : PAD.l - 8}" y="${yy(v) + 4}" fill="#8C877F" font-size="11" text-anchor="${rtl ? 'start' : 'end'}">${v === 0 ? '0' : (v < 0 ? '−' : '') + nf(Math.abs(v / 1000)) + 'k'}</text>`;
  for (const y of [0, 5, 10, 15, 20, 25]) s += `<text x="${X(y)}" y="${H - PAD.b + 20}" fill="#8C877F" font-size="11" text-anchor="middle">${nf(y)}</text>`;
  const pts = res.cum.map((v, y) => `${X(y).toFixed(1)},${yy(v).toFixed(1)}`).join(' ');
  const area = `${X(0)},${yy(0)} ${pts} ${X(25)},${yy(0)}`;
  s += `<clipPath id="pos${id}"><rect x="0" y="0" width="${W}" height="${yy(0)}"/></clipPath><clipPath id="neg${id}"><rect x="0" y="${yy(0)}" width="${W}" height="${H}"/></clipPath>`;
  s += `<polygon points="${area}" fill="rgba(232,184,52,.18)" clip-path="url(#pos${id})"/><polygon points="${area}" fill="rgba(181,83,60,.22)" clip-path="url(#neg${id})"/>`;
  s += `<polyline class="draw" points="${pts}" fill="none" stroke="#E8B834" stroke-width="3.5" stroke-linejoin="round" stroke-linecap="round"/>`;
  if (res.pay) { const px = X(res.pay); s += `<circle cx="${px}" cy="${yy(0)}" r="7" fill="#0B0B0C" stroke="#E8B834" stroke-width="3"/><text x="${px}" y="${yy(0) - 16}" fill="#E8B834" font-size="13" font-weight="600" text-anchor="middle">${nf(res.pay, 1)} ${T[L].yrs}</text>`; }
  return svg(W, H, s);
}
function billChart() {
  const g = run('large', 'both'), max = Math.ceil(Math.max(...g.before) / 50) * 50 + 20, rtl = T[L].dir === 'rtl', cw = (W - PAD.l - PAD.r) / 12, bw = cw * .34;
  let s = '';
  for (let v = 0; v <= max - 20; v += 50) { const y = PAD.t + (H - PAD.t - PAD.b) * (1 - v / max);
    s += `<line x1="${PAD.l}" x2="${W - PAD.r}" y1="${y}" y2="${y}" stroke="#2C2B28"/><text x="${PAD.l - 8}" y="${y + 4}" fill="#8C877F" font-size="11" text-anchor="end">$${nf(v)}</text>`; }
  for (let i = 0; i < 12; i++) { const m = rtl ? 11 - i : i, x = PAD.l + cw * i + cw / 2, base = H - PAD.b, sc = (H - PAD.t - PAD.b) / max;
    const hb = g.before[m] * sc, ha = g.after[m] * sc;
    s += `<rect class="grow" x="${x - bw - 1}" y="${base - hb}" width="${bw}" height="${hb}" rx="3" fill="#5A5650" style="transform-origin:0 ${base}px"/>`;
    s += `<rect class="grow" x="${x + 1}" y="${base - ha}" width="${bw}" height="${Math.max(ha, 1)}" rx="3" fill="#E8B834" style="transform-origin:0 ${base}px"/>`;
    s += `<text class="t" x="${x}" y="${H - PAD.b + 18}" fill="#8C877F" font-size="11" text-anchor="middle">${(T[L].mshort || T[L].months)[m]}</text>`; }
  return svg(W, H, s);
}
function miles(res, el) {
  el.innerHTML = [2, 5, 10, 15, 20, 25].map(n => { const v = res.cum[n];
    return `<div><small>${T[L].afterY.replace('{n}', nf(n))}</small><b class="${v >= 0 ? 'pos' : 'neg'}">${usd(v)}</b></div>`; }).join('');
}
function animate(root) {
  if (reduce) return;
  root.querySelectorAll('.grow').forEach((r, i) => { r.style.transform = 'scaleY(0)'; r.style.transition = `transform .9s cubic-bezier(.2,.7,.2,1) ${i * 25}ms`; });
  root.querySelectorAll('.draw').forEach(p => { const len = p.getTotalLength(); p.style.strokeDasharray = len; p.style.strokeDashoffset = len; p.style.transition = 'stroke-dashoffset 1.8s ease'; });
  onSeen(root, () => requestAnimationFrame(() => { root.querySelectorAll('.grow').forEach(r => r.style.transform = 'scaleY(1)'); root.querySelectorAll('.draw').forEach(p => p.style.strokeDashoffset = 0); }));
}

/* ---------- render ---------- */
function render() {
  const t = T[L];
  document.querySelectorAll('.sol [data-t]').forEach(el => { const v = t[el.dataset.t]; if (typeof v === 'string') el.textContent = fill(v); });
  const g = run('large', 'both');
  // tiles
  $('#tiles').innerHTML = t.tiles.map(([big, unit, txt], i) => `<div class="tile"><div class="big" data-i="${i}"></div><p>${fill(txt)}</p></div>`).join('');
  const vals = [[1440, v => nf(v) + ' ', 'kWh'], [HOMES.large.parts.reduce((a, b) => a + b), v => '$' + nf(v), ''], [g.pay, v => nf(v, 1), t.tiles[2][1]], [g.cum[25], v => '$' + nf(Math.round(v / 10) * 10), '']];
  $('#tiles').querySelectorAll('.big').forEach((el, i) => { const [to, f, u] = vals[i]; const span = document.createElement('span'); el.append(span);
    if (u) { const sm = document.createElement('small'); sm.textContent = u; el.append(sm); }
    span.textContent = f(0); onSeen(el, () => countUp(span, to, f)); });
  // cost bars
  const costs = [[72,''],[108,''],[175,''],[265,''],[350,''],[600,'red'],[130,'gold']];   // generator: Enlil's 400 at ~11,500/A, scaled to 17,500
  $('#costBars').innerHTML = costs.map(([v, c], i) => `<div class="hrow ${c}"><span class="lab">${t.costLabels[i]}</span><span class="track"><span class="fill" data-w="${v / 600 * 100}"></span></span><span class="v">${nf(v)}</span></div>`).join('');
  onSeen($('#costBars'), () => $('#costBars').querySelectorAll('.fill').forEach((f, i) => setTimeout(() => f.style.width = f.dataset.w + '%', i * 90)));
  // month + bill
  $('#monthChart').innerHTML = monthChart(); animate($('#monthChart'));
  $('#billChart').innerHTML = billChart(); animate($('#billChart'));
  // four / check / assume
  $('#intro').innerHTML = t.intro.map(p => `<p class="q">${p}</p>`).join('');
  $('#four').innerHTML = t.four.map(([b, p]) => `<li><div><b>${b}</b> ${fill(p)}</div></li>`).join('');
  $('#check').innerHTML = t.check.map(([b, p]) => `<li><b>${b}</b> ${p}</li>`).join('');
  $('#assume').innerHTML = t.assume.map(a => `<li>${fill(a)}</li>`).join('');
  drawCum(); drawCalc(); drawBuy();
  document.querySelectorAll('.reveal').forEach(r => onSeen(r, () => r.classList.add('in')));
}
function drawCum() { const r = run('large', src); $('#cumChart').innerHTML = cumChart(r, 'a'); animate($('#cumChart')); miles(r, $('#miles')); }
const num = id => +($('#' + id).value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/[۰-۹]/g, d => '۰۱۲۳۴۵۶۷۸۹'.indexOf(d)).replace(/[^\d.]/g, '')) || 0;
const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, Math.round(v)));
function setPkg() { const h = HOMES[pkg]; $('#fPanels').value = h.panels; $('#fBatts').value = pkgBatt ? h.batts : 0; }
function drawCalc() {
  const t = T[L], panels = clamp(num('fPanels'), 1, 40), batts = clamp(num('fBatts'), 0, 8), runaki = num('fRunaki'), gen = num('fGen');
  const sys = system(panels, batts), mul = 1 + (+$('#price').value) / 100, r = runCfg({ gridUse: useFromBill(runaki), genMonth: gen, sys, priceMul: mul });
  $('#priceOut').textContent = '$' + nf(Math.round(r.cost / 10) * 10);
  $('#sysHint').textContent = t.sysHint.replace('{n}', nt(panels)).replace('{kw}', nt(sys.kw, 1)).replace('{kwh}', nt(Math.round(r.kwh / 12 / 10) * 10))
    + ' · ' + (batts ? t.battN.replace('{n}', nt(batts)).replace('{kwh}', nt(batts * BATT_KWH, 1)) : t.battNone);
  const before = r.before.reduce((a, b) => a + b, 0) / 12 * FX, after = r.after.reduce((a, b) => a + b, 0) / 12 * FX;
  $('#myBills').innerHTML = !(runaki || gen) ? t.myEmpty : t.myBills.replace('{before}', `<b>${nt(Math.round(before / 1000) * 1000)}</b>`).replace('{after}', `<b>${nt(Math.round(after / 1000) * 1000)}</b>`)
    + (gen && !batts ? ' ' + t.myGenStays : '');
  $('#oPay').textContent = r.pay ? nf(r.pay, 1) : '—';
  $('#oSave').textContent = '$' + nf(Math.round(r.save1 / 10) * 10);
  $('#o25').textContent = usd(r.cum[25]);
  $('#calcChart').innerHTML = cumChart(r, 'b'); miles(r, $('#calcMiles'));
}
function seg(id, key, set) { document.querySelectorAll(id + ' button').forEach(b => b.addEventListener('click', () => {
  document.querySelectorAll(id + ' button').forEach(x => x.setAttribute('aria-pressed', x === b)); set(b.dataset[key]); })); }
seg('#srcSeg', 's', v => { src = v; drawCum(); });
seg('#pkgSeg', 'h', v => { pkg = v; setPkg(); drawCalc(); });
seg('#pkgBatt', 'b', v => { pkgBatt = v === '1'; setPkg(); drawCalc(); });
document.querySelectorAll('.step button').forEach(b => b.addEventListener('click', () => { const i = $('#' + b.dataset.f);
  i.value = clamp(num(b.dataset.f) + +b.dataset.d, b.dataset.f === 'fPanels' ? 1 : 0, b.dataset.f === 'fPanels' ? 40 : 8); drawCalc(); }));
['fRunaki', 'fGen', 'fPanels', 'fBatts'].forEach(id => $('#' + id).addEventListener('input', drawCalc));
// start from our large family: its Runaki bill and its amperes × 17,500
$('#fRunaki').value = HOMES.large.bill; $('#fGen').value = HOMES.large.amps * AMP; setPkg();
seg('#buySeg', 'b', v => { buyBatt = v === '1'; drawBuy(); });
seg('#buyHome', 'h', v => { buyHome = v; drawBuy(); });
function drawBuy() {
  const h = HOMES[buyHome], t = T[L], kwh = h.batts * BATT_KWH;
  const spec = [t.panelsSpec.replace('{n}', nt(h.panels)).replace('{kw}', nt(h.kw, 1)), t.invSpec.replace('{kw}', nt(h.inv)),
                h.batts === 1 ? t.battSpec1 : t.battSpecN.replace('{n}', nt(h.batts)).replace('{kwh}', nt(kwh, 1)), t.items[3][1]];
  const items = t.items.map((it, i) => [it[0], spec[i], h.parts[i], it[3]]).filter((it, i) => buyBatt || i !== 2), total = items.reduce((a, it) => a + it[2], 0);
  $('#buyList').innerHTML = items.map(([n, spec, v, what]) => `<div class="brow"><span class="name">${n}<span class="spec">${spec}</span></span><span class="v">$${nf(v)}</span><span class="track"><span class="fill" data-w="${v / 2600 * 100}"></span></span><span class="what">${what}</span></div>`).join('')
    + `<div class="btotal"><span>${T[L].total}</span><b>$${nf(total)}</b></div>`;
  onSeen($('#buyList'), () => $('#buyList').querySelectorAll('.fill').forEach((f, i) => setTimeout(() => f.style.width = f.dataset.w + '%', i * 120)));
}
$('#price').addEventListener('input', drawCalc);
render();
})();
