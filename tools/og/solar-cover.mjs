// node tools/og/solar-cover.mjs -> public/images/journal/solar-on-our-roofs-cover.jpg (1600 x 900)
// The solar essay's cover: a roof of panels in gold line on the journal's paper, as its other cards draw, the sun over it, and the 25-year money line rising
// from below zero (the large family: −$5,000, paid back in about 2.7 years, about +$37,900 after 25). No words: the
// journal card and the link preview (cards.mjs essays) add the title.
import { chromium } from 'playwright';
import { fileURLToPath } from 'node:url';

const OUT = fileURLToPath(new URL('../../public/images/journal/solar-on-our-roofs-cover.jpg', import.meta.url));
const cum = [-5000, -3151, -1304, 534, 2363, 4225, 6050, 7867, 9676, 11477, 13401, 15054, 15012, 16771, 18522, 20264,
  21998, 23724, 25441, 27150, 28851, 30543, 32228, 33904, 35572, 37921];
const x = y => 120 + y * 54, v = c => 640 - c / 72;
const line = cum.map((c, y) => `${x(y)},${v(c)}`).join(' ');
const panels = [];
for (let r = 0; r < 2; r++) for (let c = 0; c < 5; c++) {
  const px = 860 + c * 128 - r * 40, py = 560 + r * 92;
  panels.push(`<path d="M${px} ${py}h112l-30 80h-112z"/><path d="M${px + 56} ${py}l-30 80M${px - 15} ${py + 40}h112" stroke-opacity=".45"/>`);
}
const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1600 900" width="1600" height="900">
<rect width="1600" height="900" fill="#E6E0D4"/>
<g stroke="#8A6212" fill="none" stroke-opacity=".09">${Array.from({ length: 54 }, (_, i) => `<path d="M${i * 30} 0V900"/>`).join('')}${Array.from({ length: 31 }, (_, i) => `<path d="M0 ${i * 30}H1600"/>`).join('')}</g>
<circle cx="430" cy="210" r="86" fill="rgba(232,184,52,.35)" stroke="#A47A1E" stroke-width="4"/>
<g stroke="#A47A1E" stroke-width="4" stroke-linecap="round">${Array.from({ length: 12 }, (_, i) => { const a = i * Math.PI / 6;
  return `<path d="M${430 + Math.cos(a) * 118} ${210 + Math.sin(a) * 118}L${430 + Math.cos(a) * 158} ${210 + Math.sin(a) * 158}"/>`; }).join('')}</g>
<g stroke="#A47A1E" stroke-width="3" fill="rgba(242,238,230,.85)" stroke-linejoin="round">${panels.join('')}</g>
<path d="M760 760H1560" stroke="#A47A1E" stroke-width="3" stroke-opacity=".8"/>
<path d="M60 ${v(0)}H1500" stroke="#6E675E" stroke-width="2" stroke-dasharray="6 8"/>
<polygon points="${x(0)},${v(0)} ${line} ${x(25)},${v(0)}" fill="rgba(232,184,52,.22)"/>
<polyline points="${line}" fill="none" stroke="#A47A1E" stroke-width="7" stroke-linejoin="round" stroke-linecap="round"/>
<circle cx="${x(2.7)}" cy="${v(0)}" r="14" fill="#E6E0D4" stroke="#A47A1E" stroke-width="6"/>
</svg>`;

const b = await chromium.launch({ channel: 'chrome' });
const p = await b.newPage({ viewport: { width: 1600, height: 900 } });
await p.setContent(`<body style="margin:0">${svg}</body>`);
await p.screenshot({ path: OUT, type: 'jpeg', quality: 86 });
await b.close();
console.log('ok', OUT);
