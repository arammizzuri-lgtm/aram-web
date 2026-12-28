// The order page's saving (public/erp/erp.js), without a browser. Run with:  node --test erp/tests/js/
// (How it looks is checked in a real browser.)
import test, { mock, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const code = readFileSync(new URL('../../../public/erp/erp.js', import.meta.url), 'utf8');
mock.timers.enable({ apis: ['setTimeout'] });

const item = (id, boxes) => ({ id, label: boxes.description ?? `Item ${id}`, photo: null, step: 'to_buy', next: 'bought', delivery: null, boxes: { quantity: '1', unit_price: '', ...boxes } });
const sheet = (...items) => ({ id: 7, boxes: { commission: '', discount: '' }, items });
const OK = (body) => ({ status: 200, body });
const plain = (it) => JSON.parse(JSON.stringify(it));

/** The page with these items; `server` answers each request, or throws when there is no line. */
function open(items, server, phone = false) {
    const heard = {}, hooks = {}, asked = [], notices = [], told = [], focused = [];
    const makes = {};
    const listen = (name, act) => (heard[name] ??= []).push(act);
    const window = {
        document: {
            documentElement: { classList: { contains: () => false } }, cookie: 'other=1; XSRF-TOKEN=mine%3D; XSRF-TOKEN=the-website',
            querySelector: (what) => what.startsWith('[data-box') ? { focus() { focused.push(what); }, select() { focused.push('marked'); } } : null, querySelectorAll: () => [], addEventListener: listen,
        },
        Alpine: { data: (name, factory) => { makes[name] = factory; }, magic: () => {}, reactive: (it) => it, raw: (it) => it },
        Livewire: { dispatch: (name) => told.push(name), hook: (name, act) => { hooks[name] = act; } },
        FilamentNotification: class {
            constructor() { notices.push(this); }
            title(words) { this.words = words; return this; }
            danger() { return this; } actions(list) { this.list = list; return this; } seconds(stays) { this.stays = stays; return this; } send() {}
        },
        FilamentNotificationAction: class { label() { return this; } button() { return this; } color() { return this; } dispatch(event, detail) { this.act = [event, detail]; return this; } close() { this.closes = true; return this; } },
        MutationObserver: class { observe() {} }, ResizeObserver: class { observe() {} disconnect() {} },
        URL: { createObjectURL: (file) => `blob:${file.name}`, revokeObjectURL() {} },
        createImageBitmap: async (file) => { throw new Error(`cannot draw ${file.name}`); },
        matchMedia: (what) => ({ matches: phone && what === '(pointer: coarse)' }),
        addEventListener: listen, FormData, AbortSignal, setTimeout, clearTimeout, console,
        fetch: async (url, { method, body, headers }) => {
            const said = typeof body === 'string' ? JSON.parse(body) : body instanceof FormData ? Object.fromEntries(body) : undefined;
            asked.push([method, url.replace('/erp/new/', ''), said, headers['X-XSRF-TOKEN']]);
            const { status, body: answer } = await server(method, url.replace('/erp/new/', ''), said);
            return { ok: status < 400, status, json: async () => answer };
        },
    };
    window.window = window;
    vm.runInNewContext(code, window);
    heard['alpine:init'].forEach((act) => act());
    const page = makes.erpOrder(sheet(...items), '/erp/new');
    const events = [];
    Object.assign(page, { $nextTick: (act) => act(), $refs: {}, $root: { parentElement: { clientWidth: 1200 }, querySelector: (what) => ({ focus() { focused.push(what); }, closest: () => ({ style: {} }) }), querySelectorAll: () => [] }, $dispatch: (name, detail) => events.push([name, detail]) });
    page.init();

    const box = (at, value, more) => ({ target: { dataset: { box: at }, tagName: 'INPUT', type: 'text', value, ...more } });
    return {
        page, asked, notices, events, heard, hooks, told, focused, makes,
        text: (id, name) => page.text(page.sheet.items.find((row) => row.id === id), name),
        type: (at, value, more) => { page.on(box(at)); page.typed(box(at, value, more)); },
        leave: (at) => page.left(box(at)),
        calls: () => asked.map(([method, url, body]) => [method, url, ...(body === undefined ? [] : [body])]),
    };
}

/** Lets this much time go by, and whatever was waiting for it happen. */
async function pass(ms = 0) {
    for (let gone = 0; gone <= ms; gone += 100) {
        mock.timers.tick(gone ? 100 : 0);
        for (let i = 0; i < 4; i++) await new Promise(setImmediate);
    }
}
beforeEach(() => mock.timers.reset() ?? mock.timers.enable({ apis: ['setTimeout'] }));

test('a box saves alone, a moment after the typing stops', async () => {
    const at = open([item(1, { unit_price: '3' })], (method, url, body) => OK(sheet(item(1, { ...body }))));
    at.type('1.unit_price', '4'); await pass(300);
    at.type('1.unit_price', '4.5'); await pass(400);
    assert.deepEqual(at.calls(), []);
    await pass(300);
    assert.deepEqual(at.calls(), [['POST', 'items/1', { unit_price: '4.5' }]]);
    assert.equal(at.asked[0][3], 'mine=');
    assert.equal(at.page.status(), 'Saved');
});

test('leaving a box saves it at once, a box of the order goes to the order', async () => {
    const at = open([item(1, {})], () => OK(sheet(item(1, {}))));
    at.type('0.commission', '7.5%'); at.leave('0.commission'); await pass();
    at.type('1.battery', '', { type: 'checkbox', checked: true }); await pass();
    assert.deepEqual(at.calls(), [['POST', 'orders/7', { commission: '7.5%' }], ['POST', 'items/1', { battery: true }]]);
});

test('an answer never replaces what is being typed', async () => {
    const waiting = [];
    const at = open([item(1, { quantity: '1' }), item(2, { quantity: '1' })], (method, url, body) => new Promise((go) => waiting.push(() => go(OK(sheet(item(1, { quantity: body.quantity }), item(2, { quantity: '9' })))))));
    at.type('1.quantity', '1'); await pass(700);
    at.type('1.quantity', '12'); waiting.shift()(); await pass();
    assert.equal(at.text(1, 'quantity'), '12');                         // still what was typed
    assert.equal(at.text(2, 'quantity'), '9');                          // the others follow the answer
    await pass(700); waiting.shift()(); await pass();
    assert.deepEqual(at.calls().map((call) => call[2]), [{ quantity: '1' }, { quantity: '12' }]);
});

// Alpine draws a box once per round. If the item under it were swapped in the same round, the box would keep its old number.
test('an answer changes the items in place', async () => {
    const at = open([item(1, { quantity: '1' }), item(2, {})], () => OK(sheet(item(1, { quantity: '3' }), item(3, {}))));
    const [before] = at.page.sheet.items, { boxes } = before;
    at.type('1.quantity', '٣'); at.leave('1.quantity'); await pass();
    assert.equal(at.page.sheet.items[0], before);
    assert.equal(before.boxes, boxes);
    assert.equal(boxes.quantity, '3');
    assert.deepEqual(plain(at.page.sheet.items).map((row) => row.id), [1, 3]);
});

test('a number is tidied up only once the box is left', async () => {
    const at = open([item(1, {})], () => OK(sheet(item(1, { quantity: '1,200' }))));
    at.type('1.quantity', '1200'); await pass(700);
    assert.equal(at.text(1, 'quantity'), '1200');
    at.leave('1.quantity');
    assert.equal(at.text(1, 'quantity'), '1,200');
});

test('without a connection it stays, says so, and saves by itself later', async () => {
    let line = false;
    const at = open([item(1, {})], (method, url, body) => { if (! line) throw new TypeError('Failed to fetch'); return OK(sheet(item(1, body))); });
    at.type('1.quantity', '5'); at.leave('1.quantity'); await pass();
    at.type('1.unit_price', '8'); at.leave('1.unit_price'); await pass(5000);
    assert.equal(at.page.status(), 'Not saved yet. It tries again by itself.');
    assert.equal(at.text(1, 'quantity'), '5');
    let kept = false; at.heard.beforeunload[0]({ preventDefault: () => { kept = true; } });
    assert.ok(kept);
    line = true; await pass(5100);
    assert.deepEqual(at.calls().slice(-2).map((call) => call[2]), [{ quantity: '5' }, { unit_price: '8' }]);
    assert.equal(at.page.status(), 'Saved');
    kept = false; at.heard.beforeunload[0]({ preventDefault: () => { kept = true; } });
    assert.ok(! kept);
});

test('what is refused says why at its box, and the text stays to be corrected', async () => {
    const at = open([item(1, { quantity: '7' })], () => ({ status: 422, body: { field: 'quantity', message: 'Type a number, like 35.25' } }));
    at.type('1.quantity', 'a lot'); at.leave('1.quantity'); await pass();
    assert.equal(at.text(1, 'quantity'), 'a lot');
    assert.equal(at.page.wrong(1), 'Type a number, like 35.25');
    assert.equal(at.page.wrong(2), undefined);
    assert.equal(at.page.isWrong(1, 'quantity'), true);
    at.type('1.quantity', '8');
    assert.equal(at.page.wrong(1), undefined);
});

test('an item deleted on the other device: plain words, and it goes away here too', async () => {
    const at = open([item(1, {}), item(2, {})], (method) => method === 'POST' ? { status: 404, body: { message: 'No query results for model [DealLine] 1' } } : OK(sheet(item(2, {}))));
    at.type('1.quantity', '5'); at.leave('1.quantity'); await pass();
    assert.deepEqual(at.calls().map((call) => call[1]), ['items/1', 'orders/7/sheet']);
    assert.deepEqual([at.page.sheet.items.length, Object.keys(at.page.line.drafts).length, at.notices[0].words], [1, 0, 'This is no longer there.']);
    assert.equal(at.notices[0].stays, 10);
});

test('a photo too big for the server', async () => {
    const at = open([item(1, {})], () => ({ status: 413, body: { message: 'The POST data is too large.' } }));
    at.page.addPhotos([new File(['x'], 'a.jpg', { type: 'image/jpeg' })]);
    at.page.setPhoto(1, new File(['x'], 'b.jpg', { type: 'image/jpeg' })); await pass();
    assert.equal(at.page.line.adding[0].message, 'This photo is too big.');
    assert.equal(at.notices[0].words, 'This photo is too big.');
    assert.deepEqual(Object.keys(at.page.line.drafts), []);
});

test('signed out: it asks to sign in, then renews the key and saves', async () => {
    let signedIn = false;
    const at = open([item(1, {})], (method, url, body) => signedIn ? OK(sheet(item(1, body ?? {}))) : { status: 401, body: {} });
    at.type('1.quantity', '5'); at.leave('1.quantity'); await pass();
    assert.equal(at.page.line.stuck, 'out');
    signedIn = true; await pass(5100);
    assert.deepEqual(at.calls(), [['POST', 'items/1', { quantity: '5' }], ['GET', 'orders/7/sheet'], ['POST', 'items/1', { quantity: '5' }]]);
    assert.equal(at.page.line.stuck, '');
});

test('a mistake of the ERP itself is told after three tries, and the rest goes on', async () => {
    const at = open([item(1, {}), item(2, {})], (method, url, body) => url === 'items/1' ? { status: 500, body: null } : OK(sheet(item(1, {}), item(2, body))));
    at.type('1.quantity', '5'); at.leave('1.quantity');
    at.type('2.quantity', '6'); at.leave('2.quantity'); await pass(10300);
    assert.deepEqual(at.calls().map((call) => call[1]), ['items/1', 'items/1', 'items/1', 'items/2']);
    assert.equal(at.page.wrong(1), 'The ERP could not save this. Type it once more.');
    assert.equal(at.text(2, 'quantity'), '6');
});

test('typed items show at once and are added in their order', async () => {
    const waiting = [];
    const at = open([], () => new Promise((go) => waiting.push(go)));
    Object.assign(at.page.fresh, { description: 'Lamps', quantity: '12' }); at.page.addTyped();
    assert.deepEqual([at.page.fresh.description, at.page.fresh.quantity], ['', '']);
    Object.assign(at.page.fresh, { description: 'Chairs' }); at.page.addTyped(); await pass();
    assert.deepEqual(plain(at.page.line.adding).map((row) => row.name), ['Lamps', 'Chairs']);
    assert.equal(at.asked.length, 1);
    waiting.shift()(OK({ ...sheet(item(5, { description: 'Lamps' })), added: 5 })); await pass();
    assert.deepEqual(plain(at.page.line.adding).map((row) => row.name), ['Chairs']);
    assert.deepEqual(at.asked.map((call) => [call[1], call[2].description]), [['orders/7/items', 'Lamps'], ['orders/7/items', 'Chairs']]);
    assert.notEqual(at.asked[0][2].token, at.asked[1][2].token);
});

test('after one is picked by mouse or finger the cursor goes to its quantity, though the pressed row has left the page', async () => {
    const at = open([], () => OK({ ...sheet(item(5, { description: 'Lamps' })), added: 5 }));
    let there = true;
    const pressed = Object.create(at.page, { $root: { get: () => there ? at.page.$root : undefined } }); // Alpine looks for the page from the row
    pressed.addTyped({ name: 'Lamps', key: 'size:1' });
    there = false;
    await pass();
    assert.deepEqual(at.focused.slice(-2), ['[data-box="5.quantity"]', 'marked']); // else a 4 typed there makes 14
});

test('Enter goes down to the same box of the next item and marks what stands in it', () => {
    const at = open([item(1, {}), item(2, {})]), did = [];
    const boxes = [1, 2].map((id) => ({ dataset: { box: `${id}.quantity` }, focus: () => did.push(id), select: () => did.push('marked') }));
    at.page.$root.querySelectorAll = () => boxes;
    at.page.down({ target: boxes[0], preventDefault() {} });
    assert.deepEqual(did, [2, 'marked']);
});

test('a price list: Enter goes down in the same size, in the row for all goods it goes on to the next size', () => {
    const list = open([]).makes.erpGoods('/erp/new'), did = [];
    const good = (name, ...sizes) => {
        const row = { matches: () => name === 'all' };
        return sizes.map((size) => ({ dataset: { size }, closest: () => row, focus: () => did.push(`${name} ${size}`), select: () => did.push('marked'), blur: () => did.push('left') }));
    };
    const boxes = [...good('all', '10', '12'), ...good('A', '10', '12'), ...good('B', '12'), ...good('C', '')];
    list.$root = { querySelectorAll: () => boxes };
    const enter = (at) => { did.length = 0; list.next(boxes[at]); return did.join(', '); };

    assert.equal(enter(0), 'all 12, marked');
    assert.equal(enter(1), 'left'); // the answer writes into the boxes below: nobody should be typing there
    assert.equal(enter(3), 'B 12, marked');
    assert.equal(enter(2), 'B 12, marked');
    assert.equal(enter(5), 'left');
});

test('an item that is refused goes back into the boxes', async () => {
    const at = open([], () => ({ status: 422, body: { field: 'description', message: 'Type a number, like 35.25' } }));
    Object.assign(at.page.fresh, { description: 'Lamps', unit_cost: 'cheap' }); at.page.addTyped(); await pass();
    const [row] = at.page.line.adding;
    assert.equal(row.message, 'Type a number, like 35.25');
    at.page.change(row);
    assert.deepEqual([at.page.fresh.description, at.page.fresh.unit_cost, at.page.line.adding.length], ['Lamps', 'cheap', 0]);
});

test('several photos: one after the other, and only the wrong one says so', async () => {
    const at = open([], (method, url, body) => OK({ ...sheet(item(5, {})), added: 5 }));
    const file = (name, type) => new File(['x'], name, { type });
    at.page.addPhotos([file('a.jpg', 'image/jpeg'), file('list.heic', 'image/heic'), file('b.png', 'image/png')]);
    assert.deepEqual(plain(at.page.line.adding).map((row) => row.photo), ['blob:a.jpg', 'blob:list.heic', 'blob:b.png']);
    await pass();
    assert.deepEqual(at.asked.map((call) => call[2].photo.name), ['a.jpg', 'b.png']);
    assert.deepEqual(plain(at.page.line.adding).map((row) => [row.name, row.message]), [['list.heic', 'This is not a photo. Use JPG, PNG or WebP.']]);
});

test('the answer to a photo got lost: it is sent again under the same name, so it stays one item', async () => {
    let lost = true;
    const at = open([], () => { if (lost) { lost = false; throw new TypeError('Failed to fetch'); } return OK({ ...sheet(item(5, {})), added: 5 }); });
    at.page.addPhotos([new File(['x'], 'a.jpg', { type: 'image/jpeg' })]); await pass(5100);
    assert.equal(at.asked.length, 2);
    assert.equal(at.asked[0][2].token, at.asked[1][2].token);
    assert.equal(at.page.line.adding.length, 0);
});

test('an item taken away takes its unsaved boxes along, and can come back', async () => {
    const at = open([item(1, { description: 'Lamps' })], (method, url) => OK(url === 'items/1/remove' ? sheet() : sheet(item(1, { description: 'Lamps' }))));
    at.type('1.quantity', '5'); at.page.remove(at.page.sheet.items[0]); await pass();
    assert.deepEqual(Object.keys(at.page.line.drafts), []);
    assert.deepEqual([at.notices[0].words, at.notices[0].stays], ['Lamps removed', 15]);
    const { act: [event, detail], closes } = at.notices[0].list[0];
    assert.deepEqual([event, closes], ['erp-item-back', true]);
    at.page.back(detail.id); await pass();
    assert.deepEqual(at.calls().at(-1).slice(0, 2), ['POST', 'items/1/back']);
    assert.equal(at.page.sheet.items.length, 1);
});

test('a pop-up opens only after what was typed is saved', async () => {
    const waiting = [];
    const at = open([item(1, {})], (method, url, body) => new Promise((go) => waiting.push(() => go(OK(sheet(item(1, body)))))));
    at.type('1.quantity', '5'); at.leave('1.quantity'); at.page.pop('invoice', { a: 1 }); await pass();
    assert.deepEqual(at.events, []);
    waiting.shift()(); await pass();
    assert.deepEqual(plain(at.events), [['quick', { name: 'invoice', arguments: { deal: 7, a: 1 } }]]);
});

test('one press moves an item on; buying and putting on a delivery ask first', async () => {
    const at = open([], () => OK(sheet()));
    at.page.step({ ...item(1, {}), step: 'to_buy' }, 'bought'); await pass();
    at.page.step({ ...item(2, {}), step: 'in_china' }, 'on_the_way'); await pass();
    assert.deepEqual(at.events.map((event) => event[1].name), ['bought', 'putOn']);
    at.page.step({ ...item(3, {}), step: 'in_china', delivery: 'Sea 7' }, 'on_the_way');
    at.page.step({ ...item(4, {}), step: 'in_china' }, 'bought'); await pass();
    at.page.step({ ...item(5, {}), step: 'in_china', delivery: 'Sea 8', deliveryId: 8, unnamed: true }, 'on_the_way'); await pass();
    assert.deepEqual(plain(at.events.at(-1)), ['quick', { name: 'cargo', arguments: { deal: 7, delivery: 8, to: 'in_transfer' } }]);
    assert.deepEqual(at.calls(), [['POST', 'items/3/step', { to: 'on_the_way' }], ['POST', 'items/4/step', { to: 'bought' }]]);
});

test('a page come back to asks for what changed since, a page opened anew does not', async () => {
    const at = open([item(1, {})], () => OK(sheet(item(1, { quantity: '3' }))));
    const go = (cached) => { at.heard['livewire:navigate'].forEach((act) => act({ detail: { cached } })); at.heard['livewire:navigated'].forEach((act) => act()); };
    go(false); assert.deepEqual(at.told, []);
    go(true); assert.deepEqual(at.told, ['erp-changed']);
    go(false); assert.deepEqual(at.told, ['erp-changed']);
    at.heard.visibilitychange.forEach((act) => act()); assert.equal(at.told.length, 2);

    at.page.refresh(); await pass();
    assert.deepEqual(at.calls(), [['GET', 'orders/7/sheet']]);
    assert.equal(at.text(1, 'quantity'), '3');
});

test('an order without items waits for the first one to be typed, but opens no keyboard on a phone', () => {
    assert.deepEqual(open([]).focused, ['.erp-find input']);
    assert.deepEqual(open([], null, true).focused, []);
    assert.deepEqual(open([item(1, {})]).focused, []);
});

test('what is typed in a pop-up while an answer is on its way stays, the other boxes follow the answer', () => {
    const { heard, hooks } = open([]), popUp = (data) => ({ mountedActions: [{ name: 'received', data }] }), then = {};
    const $set = (box, value, ask) => {
        const path = box.split('.'), last = path.pop();
        assert.equal(ask, false);
        path.reduce((at, name) => at[name], component.ephemeral)[last] = value;
    };
    const component = { ephemeral: popUp({ client: 1, amount: null, currency: 'USD', rate: null }), $wire: { $set } };
    const ask = () => hooks.commit({ component, respond: (act) => { then.respond = act; }, succeed: (act) => { then.succeed = act; } });
    const answer = (now) => { then.respond(); component.ephemeral = now; then.succeed(); };
    heard['livewire:init'].forEach((act) => act());

    ask();
    component.ephemeral.mountedActions[0].data.amount = '500';
    answer(popUp({ client: 1, amount: null, currency: 'IQD', rate: '1480' }));
    assert.deepEqual(component.ephemeral, popUp({ client: 1, amount: '500', currency: 'IQD', rate: '1480' }));

    ask();                                                                          // Save, and one more key
    component.ephemeral.mountedActions[0].data.amount = '5000';
    answer({ mountedActions: [] });
    assert.deepEqual(component.ephemeral, { mountedActions: [] });
});

test('dropped photos become items; only one photo on the photo square of an item is the photo of that item', async () => {
    const at = open([item(1, {})], () => OK(sheet(item(1, {}))));
    const photos = (...names) => names.map((name) => new File(['x'], name, { type: 'image/jpeg' }));
    const drop = (files, square) => {
        const event = { dataTransfer: { types: ['Files'], files }, target: { closest: () => square && { dataset: { photo: square } } }, preventDefault() {} };
        at.page.dragged(event); at.page.dropped(event);
    };
    drop(photos('a.jpg')); await pass();
    drop(photos('b.jpg', 'c.jpg'), '1'); await pass();
    drop(photos('d.jpg'), '1'); await pass();
    assert.deepEqual(at.calls().map((call) => [call[1], call[2].photo.name]), [['orders/7/items', 'a.jpg'], ['orders/7/items', 'b.jpg'], ['orders/7/items', 'c.jpg'], ['items/1/photo', 'd.jpg']]);
});

test('a number counts up in its own way of writing', () => {
    const { makes } = open([], () => OK({}));
    const { atPart } = makes.erpCount();
    assert.deepEqual([atPart('$1,300', .5), atPart('−$80', .25), atPart('148,000 IQD', .01), atPart('42%', 0), atPart('$10.50', .5), atPart('$1,300', 1)], ['$650', '−$20', '1,480 IQD', '0%', '$5.25', '$1,300']);
});

test('the arrow keys walk along the points of a line', () => {
    const { makes } = open([], () => OK({}));
    const line = makes.erpCurve([{ x: 0 }, { x: 40 }, { x: 100 }]);
    line.step(-1); assert.equal(line.at, 2);
    line.step(1); assert.equal(line.at, 2);
    line.step(-1); assert.equal(line.at, 1);
    line.look({ clientX: 30, currentTarget: { getBoundingClientRect: () => ({ left: 0, width: 200 }) } }); assert.equal(line.at, 0);
});
