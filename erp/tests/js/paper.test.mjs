// The paper (public/erp/paper.js) and its ways out (erpPaper in public/erp/erp.js), without a browser. Run with:  node --test erp/tests/js/
// (How it looks on the screen, in a file and in print is checked in a real browser.)
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const read = (name) => readFileSync(new URL(`../../../public/erp/${name}`, import.meta.url), 'utf8');
const plain = (it) => JSON.parse(JSON.stringify(it));
const soon = () => new Promise(setImmediate);

// ───────── cut into pages, and one file of them ─────────

const paper = (() => {
    const window = { addEventListener() {}, document: { fonts: {}, addEventListener() {} }, location: { search: '' }, Blob, TextEncoder, URLSearchParams, console };
    window.window = window;
    vm.runInNewContext(read('paper.js'), window);
    return window.paper;
})();
const split = (...given) => plain(paper.split(...given));

test('what fits stays on one page', () => {
    assert.deepEqual(split([60, 60, 60], 500, 900, 200), [[0, 1, 2]]);
    assert.deepEqual(split([], 500, 900, 200), [[]]);
});

test('the rest goes on the next page, which has more room', () => {
    assert.deepEqual(split(Array(10).fill(100), 450, 900, 200), [[0, 1, 2, 3], [4, 5, 6, 7, 8, 9]]);
});

test('the sums never stand alone: the last row goes with them', () => {
    assert.deepEqual(split([100, 100, 100, 100], 450, 900, 200), [[0, 1, 2], [3]]);
    assert.deepEqual(split([400], 450, 900, 200), [[0], []]);
});

test('no row is cut and none is lost, however high they are', () => {
    let seed = 7;
    const any = (most) => (seed = seed * 16807 % 2147483647) % most;
    for (let round = 0; round < 300; round++) {
        const rows = Array.from({ length: any(120) }, () => 30 + any(200)), [first, next, end] = [300 + any(300), 900, 60 + any(400)];
        const pages = split(rows, first, next, end), high = (page) => page.reduce((sum, row) => sum + rows[row], 0);
        assert.deepEqual(pages.flat(), rows.map((_, i) => i));
        pages.forEach((page, i) => assert.ok(high(page) + (i === pages.length - 1 ? end : 0) <= (i ? next : first), `page ${i + 1} of ${JSON.stringify(rows)}`));
    }
});

test('a row higher than a page gets one for itself', () => {
    assert.deepEqual(split([100, 1200, 100], 500, 900, 200), [[0], [1], [2]]);
});

test('the PDF: every part is where its list says, and the pictures are in it unchanged', async () => {
    const pictures = [new Uint8Array([255, 216, 1, 2, 3, 10, 13, 255, 217]), new Uint8Array([255, 216, 9, 9, 255, 217])];
    const file = Buffer.from(await paper.pdf([[pictures[0], 1983, 2805], [pictures[1], 1983, 4000]]).arrayBuffer());
    const text = file.toString('latin1');

    assert.ok(text.startsWith('%PDF-1.4\n') && text.endsWith('%%EOF'));
    const list = +text.match(/startxref\n(\d+)\n/)[1], count = +text.match(/\/Size (\d+)/)[1];
    assert.equal(text.slice(list, list + 5), 'xref\n');
    const places = text.slice(list).match(/\d{10} 00000 n /g).map((line) => +line.slice(0, 10));
    assert.equal(places.length, count - 1);
    places.forEach((place, i) => assert.equal(text.slice(place, place + `${i + 1} 0 obj`.length), `${i + 1} 0 obj`));

    assert.match(text, /\/Type\/Pages\/Count 2\/Kids\[3 0 R 6 0 R\]/);
    // a whole page is A4 to the point; one that a very long note made longer keeps its shape
    assert.deepEqual([...text.matchAll(/MediaBox\[0 0 ([\d.]+) ([\d.]+)\]/g)].map((box) => [+box[1], +box[2]]), [[595.28, 841.89], [595.28, 1200.77]]);
    pictures.forEach((picture) => {
        const at = file.indexOf(Buffer.from(picture));
        assert.ok(at > 0);
        assert.match(text.slice(at - 260, at), new RegExp(`/Length ${picture.length}>>stream\n$`));
    });
});

// ───────── sent, saved, printed ─────────

/** The page of a paper on this device; `share` is what the phone's list does. */
function page({ phone = false, share, canShare = true, make, clipboard } = {}) {
    const did = [], notices = [], made = [];
    let factory;
    const files = make ?? (async (kind) => (kind === 'pdf' ? ['Invoice 1.pdf'] : ['Invoice 1, page 1.png', 'Invoice 1, page 2.png']).map((name) => ({ name })));
    const button = () => ({ label(words) { this.words = words; return this; }, button() { return this; }, color() { return this; }, url(to) { this.to = to; return this; }, openUrlInNewTab() { return this; } });
    const window = {
        document: {
            documentElement: { classList: { contains: () => false } }, querySelector: () => null, querySelectorAll: () => [],
            addEventListener: (name, act) => name === 'alpine:init' && (window.start = act),
            createElement: () => ({ click() { did.push(['save', this.download]); } }),
        },
        Alpine: { data: (name, act) => { if (name === 'erpPaper') factory = act; }, magic: () => {}, reactive: (it) => it },
        FilamentNotification: class { constructor() { notices.push(this); } title(words) { this.words = words; return this; } body(more) { this.more = more; return this; } danger() { this.bad = true; return this; } success() { return this; } seconds() { return this; } actions(list) { this.list = list; return this; } send() {} },
        FilamentNotificationAction: function () { return button(); },
        MutationObserver: class { observe() {} }, ResizeObserver: class { observe() {} disconnect() {} },
        URL: { createObjectURL: (file) => `blob:${file.name}`, revokeObjectURL() {} },
        matchMedia: (what) => ({ matches: phone && what === '(pointer: coarse)' }),
        navigator: phone ? { canShare: ({ files }) => canShare && files.length > 0, share: async (what) => { did.push(['share', Object.keys(what), what.files.map((file) => file.name)]); await share?.(); } } : { clipboard },
        prompt: (says, text) => did.push(['prompt', text]),
        open: (address) => { did.push(['open', address]); }, addEventListener() {}, setTimeout: () => 0, clearTimeout() {}, console, Math,
    };
    window.window = window;
    vm.runInNewContext(read('erp.js'), window);
    window.start();
    const frame = {
        src: 'http://localhost/erp/new/papers/invoice/1?version=2', style: {}, parentElement: { clientWidth: 400, style: {} }, contentDocument: { documentElement: { offsetHeight: 1142 } },
        contentWindow: { paper: { ready: Promise.resolve(), files: (kind) => { made.push(kind); return files(kind); } }, focus() {}, print: () => did.push(['print']) },
    };
    const at = Object.assign(factory(), {
        $root: { querySelector: () => frame, dataset: { chat: 'https://wa.me/9647501234567?text=Hello', client: 'Client A', link: 'https://example.com/erp/c/abc' } },
        $wire: { sent: () => did.push(['sent']) },
    });
    at.init();
    at.show();
    return { at, did, notices, made, frame };
}

test('on a laptop the file is saved and the chat with the client opens', async () => {
    const { at, did, notices, made } = page();
    await soon();
    assert.deepEqual(made, []);
    await at.act('send', 'pdf');
    assert.deepEqual(did, [['save', 'Invoice 1.pdf'], ['open', 'https://wa.me/9647501234567?text=Hello'], ['sent']]);
    assert.equal(notices[0].more, 'Attach it in the chat with Client A.');
    // when the browser kept the new window closed
    assert.equal(notices[0].list[0].to, 'https://wa.me/9647501234567?text=Hello');
    assert.equal(at.says, '');
});

test('a picture of every page is saved', async () => {
    const { at, did } = page();
    await at.act('save', 'picture');
    assert.deepEqual(did, [['save', 'Invoice 1, page 1.png'], ['save', 'Invoice 1, page 2.png'], ['sent']]);
});

test('a phone makes the files ahead and opens its share list with nothing but the file', async () => {
    const { at, did, made } = page({ phone: true });
    await soon();
    assert.deepEqual(made.toSorted(), ['pdf', 'picture']);
    await at.act('send', 'pdf');
    assert.deepEqual(did, [['share', ['files'], ['Invoice 1.pdf']], ['sent']]);
});

test('closed without choosing anybody: it is not sent', async () => {
    const { at, did, notices } = page({ phone: true, share: () => { throw Object.assign(new Error(), { name: 'AbortError' }); } });
    await at.act('send', 'pdf');
    assert.deepEqual(did.map(([what]) => what), ['share']);
    assert.deepEqual(notices, []);
});

test('pressed before the file was ready: the phone wants a second press', async () => {
    let times = 0;
    const { at, did, notices } = page({ phone: true, share: () => { if (! times++) throw Object.assign(new Error(), { name: 'NotAllowedError' }); } });
    await at.act('send', 'pdf');
    assert.deepEqual([notices[0].words, did.length], ['It is ready now. Press once more.', 1]);
    await at.act('send', 'pdf');
    assert.deepEqual(did.at(-1), ['sent']);
});

test('a phone that shares no files saves it and opens the chat', async () => {
    const { at, did } = page({ phone: true, canShare: false });
    await at.act('send', 'pdf');
    assert.deepEqual(did.map(([what]) => what), ['save', 'open', 'sent']);
});

test('the link to their page is copied, and that counts as sent', async () => {
    const did = [], { at, did: then, notices } = page({ clipboard: { writeText: async (text) => did.push(text) } });
    await at.act('link');
    assert.deepEqual([did, then, notices[0].words], [['https://example.com/erp/c/abc'], [['sent']], 'Link copied']);

    // a browser that keeps its clipboard closed shows the link to be copied by hand
    const closed = page();
    await closed.at.act('link');
    assert.deepEqual([closed.did, closed.notices], [[['prompt', 'https://example.com/erp/c/abc'], ['sent']], []]);
});

test('print: the paper by itself, on a phone in a page of its own', async () => {
    const laptop = page(), phone = page({ phone: true });
    await laptop.at.act('print'); await phone.at.act('print');
    assert.deepEqual(laptop.did, [['print'], ['sent']]);
    assert.deepEqual(phone.did, [['open', 'http://localhost/erp/new/papers/invoice/1?version=2&print'], ['sent']]);
});

test('pressed twice it goes out once', async () => {
    let done;
    const { at, did } = page({ make: () => new Promise((go) => { done = () => go([{ name: 'Invoice 1.pdf' }]); }) });
    const first = at.act('save', 'pdf');
    await soon();
    assert.equal(at.says, 'Making the PDF…');
    await at.act('save', 'pdf');
    done(); await first;
    assert.deepEqual(did, [['save', 'Invoice 1.pdf'], ['sent']]);
});

test('a file that could not be made is not sent, and can be tried again', async () => {
    let times = 0;
    const { at, did, notices } = page({ make: async () => { if (! times++) throw new Error('no memory'); return [{ name: 'Invoice 1.pdf' }]; } });
    await at.act('send', 'pdf');
    assert.deepEqual([did, notices[0].words, at.says], [[], 'The file could not be made. Press once more, or print it.', '']);
    await at.act('save', 'pdf');
    assert.deepEqual(did, [['save', 'Invoice 1.pdf'], ['sent']]);
});

test('the paper is made smaller as a whole when there is less room', async () => {
    const { frame } = page();
    await soon();
    assert.match(frame.style.transform, /^scale\(0\.49/);
    assert.equal(frame.style.height, '1142px');
    assert.equal(parseFloat(frame.parentElement.style.height).toFixed(0), (1142 * 400 / 813).toFixed(0));
});
