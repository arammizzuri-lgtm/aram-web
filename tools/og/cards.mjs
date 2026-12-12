// node tools/og/cards.mjs [pages|essays|heritage ...]
// The picture each link previews with (1200 x 630), in English, Kurdish and Arabic: the page's own picture filling
// the card under a dark fade, the studio's lockup top-left, then a gold kicker, the title and the address at the foot.
// A page with no picture of its own gets Night with a faint plan drawing and the gold mark.
//   pages    -> public/images/og/<path>-<lang>.jpg      (share_card() serves them), and public/og-image.jpg
//   essays   -> public/images/journal/<slug>-<lang>.jpg (their drawing sheet, or cover photo)
//   heritage -> public/images/heritage/og/<slug>-<lang>.jpg (cover photo, with its credit)
// Projects are made by the site itself when first shared (App\Support\ProjectImage::socialCard), so new ones need no run.
// Needs the site running locally (php artisan serve --port=8000) and Chrome. Run again after changing a page's title.
import { chromium } from 'playwright';
import { fileURLToPath } from 'node:url';
import { mkdirSync, rmSync, copyFileSync, existsSync } from 'node:fs';

const HERE = fileURLToPath(new URL('.', import.meta.url));
const PUB = HERE + '../../public/';
const SITE = 'http://127.0.0.1:8000';
const HOST = 'arammizuri.com';
const LANGS = ['en', 'ku', 'ar'];
const pre = l => (l === 'en' ? '' : '/' + l);
// the pages with no picture of their own (or one that depends on the database, which differs on the live site)
const PAGES = ['/', '/projects', '/map', '/services', '/process', '/contact', '/journal', '/journal/glossary', '/careers',
  '/estimate', '/aram-mizuri', '/kurdistan-heritage', '/kurdistan-heritage/poster', '/partners', '/photos', '/saved'];
const OWN_PICTURE = ['/aram-mizuri'];
const STUDIO = { en: 'Architecture · Erbil · Kurdistan', ku: 'تەلارسازی · هەولێر · کوردستان', ar: 'عمارة · أربيل · كوردستان' };
const HOME = { en: 'Architecture in Kurdistan', ku: 'تەلارسازی لە کوردستان', ar: 'العمارة في كوردستان' };

const want = process.argv.slice(2);
const b = await chromium.launch({ channel: 'chrome' });
const page = await b.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 });
const card = await b.newPage({ viewport: { width: 1200, height: 630 }, deviceScaleFactor: 1 });
await card.goto(SITE + '/robots.txt');   // the card is drawn on the site's own origin, so its fonts load
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
const plan = `<svg viewBox="0 0 1200 630" style="position:absolute;inset:0;width:100%;height:100%;opacity:.9"><g stroke="#E8B834" fill="none">
  <g stroke-opacity=".12">${Array.from({ length: 41 }, (_, i) => `<path d="M${i * 30} 0V630"/>`).join('')}${Array.from({ length: 22 }, (_, i) => `<path d="M0 ${i * 30}H1200"/>`).join('')}</g>
  <g stroke-width="3" stroke-opacity=".7"><path d="M690 120H1110V510H690Z"/><path d="M690 300H800M860 300H1110M900 120V230M900 290V510M1000 300V400M1000 450V510"/><path d="M770 380h70v70h-70z"/></g>
  <g stroke-width="1.2" stroke-opacity=".55"><path d="M800 300a60 60 0 0 1 60-60M900 230a60 60 0 0 1 60 60"/><path d="M690 560H1110M690 552v16M1110 552v16"/><path d="M1150 120V510M1142 120h16M1142 510h16"/></g></g></svg>`;

// draw one card and save it
async function render({ src, kicker, title, address, credit, lang, out, deep = false }) {
  const rtl = lang !== 'en';
  await card.setContent(`<!doctype html><html dir="${rtl ? 'rtl' : 'ltr'}"><head><link rel="stylesheet" href="${SITE}/fonts/brand-fonts.css"><style>
    * { margin: 0; box-sizing: border-box; }
    body { width: 1200px; height: 630px; overflow: hidden; position: relative; background: #0B0B0C; font-family: Montserrat, sans-serif; }
    .ph { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .fade { position: absolute; inset: 0; background: linear-gradient(to top, rgba(11,11,12,.9), rgba(11,11,12,.25) 55%, rgba(11,11,12,.35)); }
    .logo { position: absolute; top: 52px; inset-inline-start: 56px; width: 330px; }
    .foot { position: absolute; inset-inline: 56px; bottom: 52px; }
    .fade.deep { background: linear-gradient(to top, rgba(11,11,12,.96), rgba(11,11,12,.8) 45%, rgba(11,11,12,.3) 75%, rgba(11,11,12,.4)); }
    .k { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font: 600 18px/1.4 Montserrat; letter-spacing: .22em; text-transform: uppercase; color: #E8B834; }
    h1 { margin-top: 12px; font: 400 96px/.95 'Bebas Neue'; text-transform: uppercase; color: #F2EEE6; max-width: 1000px; text-wrap: balance; }
    [dir=rtl] .k { font: 600 22px/1.5 'Noto Kufi Arabic'; letter-spacing: 0; }
    [dir=rtl] h1 { font: 800 72px/1.3 'Noto Kufi Arabic'; }
    .u { margin-top: 20px; font: 500 17px/1 Montserrat; letter-spacing: .08em; color: rgba(242,238,230,.7); direction: ltr; unicode-bidi: isolate; display: inline-block; }
    .credit { position: absolute; bottom: 16px; inset-inline-end: 22px; max-width: 620px; font: 400 12px/1.3 Montserrat; color: rgba(242,238,230,.6); unicode-bidi: plaintext; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  </style></head><body>
    ${src ? `<img class="ph" src="${esc(src)}">` : rtl ? plan.replace('opacity:.9', 'opacity:.9;transform:scaleX(-1)') : plan}
    <div class="fade${deep ? ' deep' : ''}"></div>
    <img class="logo" src="${SITE}/images/brand/lockup-${rtl ? 'ku' : 'en'}-plaster.webp">
    <div class="foot"><p class="k">${esc(kicker)}</p><h1>${esc(title)}</h1><p class="u">${esc(address)}</p></div>
    ${credit ? `<p class="credit">${esc(credit)}</p>` : ''}
  </body></html>`, { waitUntil: 'networkidle' });
  await card.evaluate(async () => {
    await Promise.all(['400 96px "Bebas Neue"', '600 18px Montserrat', '500 17px Montserrat', '800 72px "Noto Kufi Arabic"', '600 22px "Noto Kufi Arabic"'].map(f => document.fonts.load(f)));
    await document.fonts.ready;
    const h1 = document.querySelector('h1');   // a long title steps down until it fits on two lines
    const lh = () => parseFloat(getComputedStyle(h1).lineHeight);
    for (let s = parseFloat(getComputedStyle(h1).fontSize); h1.offsetHeight > lh() * 2 + 4 && s > 40; s -= 4) h1.style.fontSize = (s - 4) + 'px';
    await Promise.all([...document.images].map(i => i.decode().catch(() => {})));
  });
  mkdirSync(out.replace(/[^/\\]+$/, ''), { recursive: true });
  await card.screenshot({ path: out, type: 'jpeg', quality: 82 });
}

const meta = () => page.evaluate(() => ({
  title: document.querySelector('meta[property="og:title"]')?.content || document.title,
  image: document.querySelector('meta[property="og:image"]')?.content || '',
}));
const strip = t => t.split(/\s+[—|]\s+/)[0].trim();

if (!want.length || want.includes('pages')) {
  for (const path of PAGES) {
    const key = path === '/' ? 'home' : path.slice(1).replace(/\//g, '-');
    for (const lang of LANGS) {
      const out = `${PUB}images/og/${key}-${lang}.jpg`;
      rmSync(out, { force: true });   // so the page shows its own picture again, not this card
      const r = await page.goto(SITE + pre(lang) + (path === '/' ? '' : path), { waitUntil: 'domcontentloaded' });
      if (r.status() !== 200) { console.log('skip', path, lang, r.status()); continue; }
      const m = await meta();
      const src = OWN_PICTURE.includes(path) && !/og-image\.jpg/.test(m.image) ? m.image : null;
      await render({ src, kicker: STUDIO[lang], title: path === '/' ? HOME[lang] : strip(m.title), address: HOST + pre(lang) + (path === '/' ? '' : path), lang, out });
    }
    console.log('ok', path);
  }
  copyFileSync(`${PUB}images/og/home-en.jpg`, `${PUB}og-image.jpg`);   // the card of any page not listed here
}

if (!want.length || want.includes('essays')) {
  for (const lang of LANGS) {
    await page.goto(SITE + pre(lang) + '/journal', { waitUntil: 'networkidle' });
    const essays = await page.evaluate(() => [...document.querySelectorAll('a.jr-card')].filter(a => a.querySelector('.jr-cover, img') && /\/journal\/[^/]+$/.test(a.pathname))
      .map(a => ({ slug: a.pathname.split('/').pop(), path: a.pathname, title: a.querySelector('.jr-card__title').textContent.trim(),
        kicker: [a.querySelector('.jr-card__project')?.textContent, a.querySelector('time')?.textContent].filter(Boolean).map(s => s.trim()).join(' · '),
        photo: a.querySelector('.jr-card__img img')?.src || null, sheet: !!a.querySelector('.jr-cover') })));
    for (const e of essays) {
      let src = e.photo;
      if (!src && e.sheet) {
        // the card's drawing sheet, widened to 1.905 : 1 with its grid carried to the edges (as the /journal card draws it)
        const shot = await page.evaluate((slug) => {
          const svg = document.querySelector(`a.jr-card[href$="/journal/${slug}"] .jr-cover`).cloneNode(true);
          svg.setAttribute('viewBox', '-152.4 0 1904.8 1000');
          const grid = svg.querySelector('rect'); if (grid) { grid.setAttribute('x', -200); grid.setAttribute('width', 2000); }
          svg.id = 'og-sheet';
          svg.style.cssText = 'position:fixed;inset:0;width:1200px;height:630px;transition:none;transform:none;background:#0e0e0e;z-index:99999';
          document.documentElement.dataset.theme = 'dark';
          document.body.append(svg);
          return true;
        }, e.slug);
        if (shot) src = 'data:image/png;base64,' + (await page.locator('#og-sheet').screenshot({ type: 'png' })).toString('base64');
        await page.evaluate(() => document.getElementById('og-sheet')?.remove());
      }
      await render({ src, kicker: e.kicker, title: e.title, address: HOST + e.path, lang, deep: !e.photo, out: `${PUB}images/journal/${e.slug}-${lang}.jpg` });
      console.log('ok essay', e.slug, lang);
    }
  }
}

if (!want.length || want.includes('heritage')) {
  await page.goto(SITE + '/kurdistan-heritage', { waitUntil: 'domcontentloaded' });
  const slugs = await page.evaluate(() => [...new Set([...document.querySelectorAll('a[href*="/kurdistan-heritage/"]')]
    .map(a => new URL(a.href).pathname.split('/').pop()).filter(s => s && s !== 'poster'))]);
  for (const slug of slugs) {
    for (const lang of LANGS) {
      const r = await page.goto(SITE + pre(lang) + '/kurdistan-heritage/' + slug, { waitUntil: 'domcontentloaded' });
      if (r.status() !== 200) { console.log('skip', slug, lang, r.status()); continue; }
      const d = await page.evaluate(() => {
        const q = s => document.querySelector(s);
        const graph = JSON.parse(q('script[type="application/ld+json"]').textContent)['@graph'];
        const place = graph.find(g => g['@type'] === 'LandmarksOrHistoricalBuildings');
        const crumbs = graph.find(g => g['@type'] === 'BreadcrumbList').itemListElement;
        const cover = place.image;
        // the cover's credit, which the licences ask for, after the page's word for "Photo"
        const shot = (graph.find(g => g['@type'] === 'Article').image || []).find(i => i.contentUrl === cover);
        const word = (q('.lm-credit')?.textContent || 'Photo:').split(':')[0].trim();
        const where = [...document.querySelectorAll('.lm-meta li:not(.lm-meta__unesco)'), q('.lm-hero__big')].filter(Boolean).map(e => e.textContent.trim()).join(' · ');
        return { cover, name: place.name, kicker: where.split(' · ')[0] || crumbs[1].name, credit: shot?.creditText ? `${word}: ${shot.creditText}` : '' };
      });
      if (!d.cover) { console.log('no cover', slug, lang); continue; }
      await render({ src: d.cover, kicker: d.kicker, title: d.name, address: HOST + pre(lang) + '/kurdistan-heritage/' + slug, credit: d.credit, lang,
        out: `${PUB}images/heritage/og/${slug}-${lang}.jpg` });
    }
    console.log('ok', slug);
  }
}
await b.close();
