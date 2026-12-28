/* What every page of the ERP shares. In the <head>, before Livewire and Alpine, and kept when a page changes without a reload. */
(() => {
    // the bar of the phone's browser follows light and dark
    const paint = () => document.querySelector('meta[name=theme-color]')?.setAttribute('content', document.documentElement.classList.contains('dark') ? '#161311' : '#F4F1EB');
    new MutationObserver(paint).observe(document.documentElement, { attributeFilter: ['class'] });
    paint();

    // by keyboard a row of a list is one stop, not one in each cell
    const rows = (el = document) => el.querySelectorAll('.fi-ta-row').forEach((row) => {
        const cells = [...row.querySelectorAll('.fi-ta-col:is(a, button)')], first = cells.find((cell) => cell.textContent.trim()) ?? cells[0];
        cells.filter((cell) => cell !== first && cell.href === first.href).forEach((cell) => {
            cell.tabIndex = -1;
            if (! cell.textContent.trim()) cell.ariaHidden = true;
        });
    });
    document.addEventListener('livewire:navigated', () => rows());
    document.addEventListener('livewire:init', () => Livewire.hook('morphed', ({ el }) => rows(el)));

    // An answer of the server brings a pop-up back whole as soon as one of its boxes changed: what was typed since it was asked stays.
    const boxes = (of, at, into = {}) => {
        for (const [name, value] of Object.entries(of ?? {})) value && typeof value === 'object' ? boxes(value, `${at}.${name}`, into) : into[`${at}.${name}`] = value;
        return into;
    };
    document.addEventListener('livewire:init', () => Livewire.hook('commit', ({ component, respond, succeed }) => {
        const popUps = () => boxes(component.ephemeral.mountedActions, 'mountedActions'), asked = popUps();
        let typed = [];
        respond(() => { typed = Object.entries(popUps()).filter(([box, value]) => value !== asked[box]); });
        succeed(() => { const now = popUps(); typed.forEach(([box, value]) => box in now && component.$wire.$set(box, value, false)); });
    }));

    // a page that was left, by "Back" or for another app, asks for what changed since
    let back = false;
    const again = () => window.Livewire?.dispatch('erp-changed');
    document.addEventListener('livewire:navigate', ({ detail }) => { back = detail.cached; });
    document.addEventListener('livewire:navigated', () => { if (back) again(); back = false; });
    document.addEventListener('visibilitychange', () => document.hidden || again());
    addEventListener('pageshow', (event) => event.persisted && again());

    // the calendar of a date field: the month before and after beside its name, "Clear" and "Today" under the days
    window.amDate = (field, panel, empties) => {
        panel.querySelectorAll('button').forEach((b) => b.remove());   // a page come back to with "Back" still has the last ones, dead
        const button = (words, act, sign) => {
            const b = Object.assign(document.createElement('button'), { type: 'button', textContent: sign ?? words });
            b.setAttribute('aria-label', words); b.addEventListener('click', act);
            return b;
        };
        const month = (by) => () => field.focusedDate = field.focusedDate.add(by, 'month');
        panel.querySelector('.fi-fo-date-time-picker-panel-header').append(button('The month before', month(-1), '‹'), button('The month after', month(1), '›'));
        const foot = panel.querySelector('.am-date') ?? Object.assign(document.createElement('div'), { className: 'am-date' });
        if (empties) foot.append(button('Clear', () => { field.clearState(); field.togglePanelVisibility(); }));
        foot.append(button('Today', () => { field.focusedDate = dayjs(); field.selectDate(); }));
        panel.append(foot);
    };
})();

/* ───────── The order page ─────────
   The page is drawn from one sheet that the server writes out whole ("$1,300"), and every box saves alone.
   The saves of an order stand in one line, outside the page: typing never waits for an answer, an answer never
   replaces what is being typed, the line goes on when the page changes, and a page come back to still has
   what is not saved. A box is named "12.quantity": item 12, or 0 for the order itself. */
document.addEventListener('alpine:init', () => {
    const lines = {};
    const lineOf = (id) => lines[id] ??= Alpine.reactive({ id, base: '', sheet: null, drafts: {}, jobs: [], adding: [], stuck: '', saved: false, on: null, running: null });
    const isOpen = (line) => line.jobs.length > 0 || Object.values(line.drafts).some((draft) => draft.state !== 'saved');
    addEventListener('beforeunload', (event) => Object.values(lines).some(isOpen) && event.preventDefault());

    const notice = (words, undo) => {
        const it = new FilamentNotification().title(words);
        (undo ? it.seconds(15).actions([new FilamentNotificationAction('undo').label('Undo').button().color('gray').dispatch(...undo).close()]) : it.seconds(10).danger()).send();
    };

    /** A link for the client. Where a browser keeps its clipboard closed, it stands in a box to be copied by hand. */
    const copy = async (link) => {
        try { await navigator.clipboard.writeText(link); } catch { return void prompt('Copy this link', link); }
        new FilamentNotification().title('Link copied').success().send();
    };
    Alpine.magic('copy', () => copy);

    // two cookies have this name, the ERP's and the website's: the one of the longer path, ours, comes first
    const key = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');
    const ask = (line, method, url, body) => {
        const form = body instanceof FormData;
        return fetch(`${line.base}/${url}`, {
            method, body: form ? body : body && JSON.stringify(body), signal: AbortSignal.timeout(form ? 90000 : 20000),
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': key(), ...(! form && { 'Content-Type': 'application/json' }) },
        });
    };
    const aMoment = () => new Promise((go) => { setTimeout(go, 5000); addEventListener('online', go, { once: true }); });

    // The new sheet is written into the one on the page, and only what is different: then only that is drawn again,
    // and never from an old item (Alpine draws a box once per round, so nothing may be swapped under it).
    const merge = (old, now) => {
        for (const name in now) {
            if (name === 'boxes') merge(old.boxes, now.boxes);
            else if (name === 'items') {
                const had = new Map(old.items.map((item) => [item.id, item]));
                const items = now.items.map((item) => had.has(item.id) ? merge(had.get(item.id), item) : item);
                if (items.length !== old.items.length || items.some((item, i) => item !== old.items[i])) old.items = items;
            } else if (JSON.stringify(old[name]) !== JSON.stringify(now[name])) old[name] = now[name];
        }
        return old;
    };
    const show = (line, sheet) => {
        line.sheet ? merge(line.sheet, sheet) : line.sheet = sheet;
        const there = new Set(['0', ...sheet.items.map((item) => String(item.id))]);
        Object.keys(line.drafts).filter((box) => ! there.has(box.split('.')[0])).forEach((box) => delete line.drafts[box]);
    };

    const push = (line, job) => {
        line.jobs.push(job);
        return line.running ??= go(line).finally(() => { line.running = null; });
    };
    const save = (line, box) => {
        clearTimeout(line.drafts[box].timer);
        line.drafts[box].state = 'waiting';
        if (! line.jobs.some((job) => job.box === box && ! job.sent)) push(line, { box });
    };

    async function go(line) {
        while (line.jobs.length) {
            const job = line.jobs[0], [id, name] = (job.box ?? '').split('.'), sent = line.drafts[job.box]?.text;
            if (job.box && ! line.drafts[job.box]) { line.jobs.shift(); continue; }   // its item is gone
            job.sent = true;
            let status = 0, said = {};
            try {
                const answer = job.box ? await ask(line, 'POST', +id ? `items/${id}` : `orders/${line.id}`, { [name]: sent })
                    : await ask(line, job.method, job.url, typeof job.body === 'function' ? await job.body() : job.body);
                status = answer.status;
                said = await answer.json();
            } catch (error) {
                if (error.refused) [status, said] = [422, { message: error.message }];
                else if (status < 400) status = 0;   // no connection, or it broke off in the middle of the answer
            }

            if (status === 500) job.tries = (job.tries ?? 0) + 1;
            const refused = (status > 400 && status < 500 && ! [401, 408, 419, 429].includes(status)) || job.tries === 3;
            if (! refused && status !== 200) {
                line.stuck = status === 401 ? 'out' : 'waiting';
                job.sent = false;
                await aMoment();
                // signed in again, or the page stood open for hours: any answer brings the new key along
                if ([401, 419].includes(status)) await ask(line, 'GET', `orders/${line.id}/sheet`).catch(() => {});
                continue;
            }

            line.stuck = '';
            line.jobs.shift();
            const draft = line.drafts[job.box], ghost = line.adding.find((row) => row.token === job.token);
            if (refused) {
                const message = { 413: 'This photo is too big.', 422: said?.message, 500: 'The ERP could not save this. Type it once more.' }[status] ?? 'This is no longer there.';
                if (status === 404 && job.method !== 'GET') { notice(message); line.jobs.push({ method: 'GET', url: `orders/${line.id}/sheet` }); }
                else if (draft) { if (draft.text === sent) Object.assign(draft, { state: 'refused', message }); }
                else if (job.token && ghost) ghost.message = message;
                else notice(message);
                continue;
            }
            // the box being typed in keeps its text; it is tidied up when it is left
            if (draft && draft.text === sent) line.on === job.box ? draft.state = 'saved' : delete line.drafts[job.box];
            if (job.token) line.adding = line.adding.filter((row) => row.token !== job.token);
            show(line, said);
            line.saved ||= job.method !== 'GET';
            job.done?.(said);
        }
    }

    /** A photo at most 1,600 px long, as the server keeps it: a few hundred KB in place of 5 MB. */
    async function smaller(file) {
        const picture = await createImageBitmap(file).catch(() => null);
        if (! picture) {
            if (/jpe?g|png|webp/.test(file.type)) return file;
            throw Object.assign(new Error('This is not a photo. Use JPG, PNG or WebP.'), { refused: true });
        }
        const by = Math.min(1, 1600 / Math.max(picture.width, picture.height));
        const paper = Object.assign(document.createElement('canvas'), { width: Math.round(picture.width * by), height: Math.round(picture.height * by) });
        const pen = paper.getContext('2d');
        pen.fillStyle = '#fff'; pen.fillRect(0, 0, paper.width, paper.height);
        pen.imageSmoothingQuality = 'high'; pen.drawImage(picture, 0, 0, paper.width, paper.height);
        picture.close();
        return new Promise((done) => paper.toBlob((small) => done(small ?? file), 'image/jpeg', .85));
    }
    const formOf = (fields) => Object.entries(fields).reduce((form, [name, value]) => { form.append(name, value); return form; }, new FormData());

    /** The cursor goes to this box, and what stands in it is marked as after Tab: typing replaces it. */
    const goInto = (box) => { box.focus(); box.select?.(); };

    // a number that counts up to itself: "$1,300", "−$80", "148,000 IQD", "42%". What stands there is right from the start.
    const atPart = (text, part) => text.replace(/\d[\d,]*(\.\d+)?/, (number, rest = '') => (Number(number.replaceAll(',', '')) * part)
        .toLocaleString('en-US', { minimumFractionDigits: Math.max(0, rest.length - 1), maximumFractionDigits: Math.max(0, rest.length - 1) }));
    Alpine.data('erpCount', () => ({
        atPart,
        init() {
            const el = this.$el, text = el.textContent, takes = 900;
            if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            let from, wrote = text;
            const next = (now) => {
                if (! el.isConnected || el.textContent !== wrote) return;   // a newer number stands there
                const part = Math.min(1, (now - (from ??= now)) / takes);
                el.textContent = wrote = part < 1 ? atPart(text, 1 - (1 - part) ** 3) : text;
                if (part < 1) requestAnimationFrame(next);
            };
            requestAnimationFrame(next);
        },
    }));

    // a line over time: which of its points is looked at
    Alpine.data('erpCurve', (points) => ({
        points, at: null,
        look(event) {
            const box = event.currentTarget.getBoundingClientRect(), x = (event.clientX - box.left) / box.width * 100;
            this.at = points.reduce((best, point, i) => Math.abs(point.x - x) < Math.abs(points[best].x - x) ? i : best, 0);
        },
        step(by) { this.at = Math.min(points.length - 1, Math.max(0, (this.at ?? (by > 0 ? -1 : points.length)) + by)); },
    }));

    /** A price list: Enter goes down to the same size of the next good, and a photo is chosen, made small and sent. */
    Alpine.data('erpGoods', (base) => ({
        of: null, busy: null,
        next(box) {
            const all = [...this.$root.querySelectorAll('.erp-cost input')], after = all.slice(all.indexOf(box) + 1);
            const row = box.closest('.erp-cost'), below = after.filter((other) => other.closest('.erp-cost') !== row);
            // one cost for all goods is written into the boxes below: from there it goes on to the next size only
            const to = row.matches('.erp-cost--all') ? after.find((other) => ! below.includes(other))
                : below.find((other) => other.dataset.size === box.dataset.size) ?? below[0];
            to ? goInto(to) : box.blur();
        },
        choose(id) { this.of = id; this.$refs.photo.click(); },
        async set(file) {
            if (! file) return;
            this.busy = this.of;
            let words = 'The photo could not be saved. Try once more.';
            try {
                const answer = await ask({ base }, 'POST', `goods/${this.of}/photo`, formOf({ photo: await smaller(file) }));
                words = answer.ok ? '' : { 401: 'You are signed out. Load the page again.', 419: 'This page was open too long. Load it again.', 413: 'This photo is too big.', 422: (await answer.json()).message }[answer.status] ?? words;
            } catch (error) { if (error.refused) words = error.message; }
            this.busy = null;
            words ? notice(words) : this.$wire.$refresh();
        },
    }));

    /** The Excel file of a supplier: sent as it is, then the page shows what is in it. */
    Alpine.data('erpExcel', (base, supplier, limit) => ({
        busy: false, over: false,
        async send(file) {
            if (! file || this.busy) return;
            if (file.size > limit) return notice('This file is too big. Take out sheets or photos, or save it as .csv.');
            this.busy = true;
            let words = 'The file could not be read. Try once more.';
            try {
                const answer = await ask({ base }, 'POST', `price-lists/${supplier}/file`, formOf({ file }));
                const said = [200, 422].includes(answer.status) ? await answer.json() : {};
                words = answer.ok ? '' : { 401: 'You are signed out. Load the page again.', 419: 'This page was open too long. Load it again.', 413: 'This file is too big.', 422: said.message }[answer.status] ?? words;
                if (answer.ok) await this.$wire.read(said.file);
            } catch { /* no connection, or it took too long: the words above */ }
            this.busy = false;
            if (words) notice(words);
        },
    }));

    const blank = (currency = 'CNY') => ({ description: '', quantity: '', unit_cost: '', cost_currency: currency, markup_percent: '', unit_price: '' });

    Alpine.data('erpOrder', (sheet, base, steps) => ({
        line: lineOf(sheet.id), steps, wide: true, open: null, menu: null, sums: false, parts: {}, fresh: blank(), typing: false, found: [], at: -1, drop: false, photo: null,

        get sheet() { return this.line.sheet; },

        init() {
            this.line.base = base;
            show(this.line, sheet);
            // the table needs the room; without it every item is a card that opens
            const around = this.$root.parentElement, measure = () => { this.wide = around.clientWidth >= 920; };
            this.sizes = new ResizeObserver(measure); this.sizes.observe(around); measure();
            if (! sheet.items.length && ! onPhone()) this.$nextTick(() => this.newName()?.focus());
        },
        destroy() { this.sizes.disconnect(); },
        refresh() { if (! this.line.jobs.length) push(this.line, { method: 'GET', url: `orders/${sheet.id}/sheet` }); },

        // ── The boxes ──
        /** What stands in a box of an item, or of the order itself (then `of` is the sheet). */
        text(of, name) { return this.line.drafts[`${of.items ? 0 : of.id}.${name}`]?.text ?? of.boxes[name]; },
        isWrong(id, name) { return this.line.drafts[`${id}.${name}`]?.message !== undefined; },
        wrong(id) { return Object.entries(this.line.drafts).find(([box, draft]) => draft.message && box.startsWith(`${id}.`))?.[1].message; },
        on({ target }) { this.line.on = target.dataset.box ?? null; },
        typed({ target }) {
            const { box } = target.dataset;
            if (! box) return;
            clearTimeout(this.line.drafts[box]?.timer);
            const tick = ['checkbox', 'radio'].includes(target.type), pick = tick || target.tagName === 'SELECT';
            this.line.drafts[box] = {
                text: target.type === 'checkbox' ? target.checked : target.value, state: 'typed',
                timer: setTimeout(() => save(this.line, box), pick ? 0 : 600),
            };
        },
        left({ target }) {
            const { box } = target.dataset, draft = this.line.drafts[box];
            this.line.on = null;
            if (draft?.state === 'typed') save(this.line, box);
            if (draft?.state === 'saved') delete this.line.drafts[box];
        },
        /** Enter goes down, as in a spreadsheet: the same box of the next item, then the name of a new one. */
        down(event) {
            const { box } = event.target.dataset;
            if (! box || event.isComposing || event.target.tagName === 'TEXTAREA') return;
            event.preventDefault();
            const all = +box.split('.')[0] ? [...this.$root.querySelectorAll(`[data-box$=".${box.split('.')[1]}"]`)] : [];
            const next = all[all.indexOf(event.target) + 1] ?? (this.wide && all.length ? this.newName() : null);
            next ? goInto(next) : event.target.blur();
        },
        status() {
            if (this.line.stuck) return this.line.stuck === 'out' ? 'You are signed out.' : 'Not saved yet. It tries again by itself.';
            if (this.line.jobs.some((job) => job.method !== 'GET') || Object.values(this.line.drafts).some((draft) => ['typed', 'waiting'].includes(draft.state))) return 'Saving…';
            return this.line.saved ? 'Saved' : '';
        },

        // ── New items ──
        add(shown, body, done) {
            const token = `${Date.now()}-${Math.random()}`;
            this.line.adding.push({ token, message: '', ...shown });
            push(this.line, { method: 'POST', url: `orders/${sheet.id}/items`, token, done, body: typeof body === 'function' ? () => body(token) : { ...body, token } });
        },
        addTyped(row) {
            const typed = { ...this.fresh, ...(row && { description: '', again: row.again, key: row.key }) };
            if (row || typed.description.trim()) {
                this.fresh = blank(typed.cost_currency);
                this.found = [];
                this.add({ name: row?.name ?? typed.description, photo: row?.photo, typed: row ? null : typed }, typed, row && ((said) => this.goTo(said.added)));
            }
            this.newName()?.focus();
        },
        newName() { return this.$root.querySelector('.erp-find input'); },
        /** After one was picked from the list, only the quantity is left to type. Not from $root: the row that was pressed has left the page. */
        goTo(id, box = 'quantity') {
            if (! this.wide) this.open = id;
            this.$nextTick(() => { const to = document.querySelector(`[data-box="${id}.${box}"]`); if (to) goInto(to); });
        },
        /** From "Show them" in a pop-up, once that is closed: the first item without a price. */
        show(ids) { setTimeout(() => this.goTo(ids[0], 'unit_price'), 400); },
        addPhotos(files) {
            for (const file of files) {
                this.add({ name: file.name, photo: URL.createObjectURL(file) }, async (token) => formOf({ photo: await smaller(file), token }));
            }
        },
        change(row) { this.fresh = { ...row.typed }; this.forget(row); this.type(); },
        /** Opens the boxes of a new item. Shown and focused within the press itself: an iPhone opens its keyboard only then. */
        type() { this.typing = true; const name = this.newName(); name.closest('.erp-add').style.display = ''; name.focus(); },
        forget(row) { this.line.adding = this.line.adding.filter((other) => other.token !== row.token); },

        look() {
            clearTimeout(this.looking);
            const words = this.fresh.description.trim();
            if (words.length < 2) { this.found = []; return; }
            this.looking = setTimeout(async () => {
                const found = await ask(this.line, 'GET', `orders/${sheet.id}/find?q=${encodeURIComponent(words)}`).then((answer) => answer.ok ? answer.json() : []).catch(() => []);
                if (words === this.fresh.description.trim()) [this.found, this.at] = [found, -1];
            }, 250);
        },

        // ── Items ──
        photoOf(item) { return this.line.drafts[`${item.id}.photo`]?.text ?? item.photo; },
        lookAt(item) { this.photo = item.id; this.$nextTick(() => this.$refs.photo.showModal()); },
        /** The photo of this item, or with null new items from photos. */
        choose(id) { this.photo = id; this.$nextTick(() => this.$refs.file.click()); },
        takePhoto(item) { push(this.line, { method: 'POST', url: `items/${item.id}`, body: { photo_path: '' } }); },
        setPhoto(id, file) {
            if (! file) return;
            const box = `${id}.photo`;
            this.line.drafts[box] = { text: URL.createObjectURL(file), state: 'waiting' };
            push(this.line, { method: 'POST', url: `items/${id}/photo`, body: async () => formOf({ photo: await smaller(file) }), done: () => delete this.line.drafts[box] })
                .then(() => delete this.line.drafts[box]);
        },
        remove(item) {
            this.open = null;
            push(this.line, { method: 'POST', url: `items/${item.id}/remove`, done: () => notice(`${item.label} removed`, ['erp-item-back', { id: item.id }]) });
        },
        back(id) { push(this.line, { method: 'POST', url: `items/${id}/back` }); },
        step(item, to) {
            this.menu = null;
            if (item.step === 'to_buy' && to === 'bought') return this.pop('bought', { line: item.id });
            if (item.step === 'in_china' && to === 'on_the_way' && ! item.delivery) return this.pop('putOn', { line: item.id, left: true });
            if (item.step === 'in_china' && to === 'on_the_way' && item.unnamed) return this.pop('cargo', { delivery: item.deliveryId, to: 'in_transfer' });
            push(this.line, { method: 'POST', url: `items/${item.id}/step`, body: { to } });
        },

        /** Opens a pop-up, but only once everything typed is saved: it reads the order from the server. */
        async pop(name, more = {}) {
            this.menu = null;
            await this.line.running;
            this.$dispatch('quick', { name, arguments: { deal: sheet.id, ...more } });
        },

        // ── Photos dropped or pasted anywhere on the page ──
        dragged(event) { if (event.dataTransfer.types.includes('Files')) { event.preventDefault(); this.drop = true; } },
        dropped(event) {
            if (! this.drop) return;
            event.preventDefault();
            this.drop = false;
            const { files } = event.dataTransfer, square = event.target.closest('[data-photo]');
            square && files.length === 1 ? this.setPhoto(+square.dataset.photo, files[0]) : this.addPhotos(files);
        },
        pasted(event) {
            const photos = [...event.clipboardData.files].filter((file) => file.type.startsWith('image/'));
            // cells copied from a spreadsheet are text and a picture of them: into a box goes the text
            const words = event.target.matches?.('input, textarea') && event.clipboardData.getData('text/plain');
            if (! photos.length || words || event.target.closest?.('.fi-modal')) return;
            event.preventDefault();
            this.addPhotos(photos);
        },
    }));

    /* ───────── The page of a paper ─────────
       The paper stands in a frame and makes its own files (paper.js). From here they go out: on a phone through its
       list for sharing, on a laptop as a saved file with the client's chat beside it. */
    const onPhone = () => matchMedia('(pointer: coarse)').matches;
    const keep = (file) => {
        const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(file), download: file.name });
        link.click();
        setTimeout(() => URL.revokeObjectURL(link.href), 60000);
    };

    Alpine.data('erpPaper', () => ({
        says: '',

        init() { this.sizes = new ResizeObserver(() => this.fit()); this.sizes.observe(this.$root); },
        destroy() { this.sizes.disconnect(); },
        frame() { return this.$root.querySelector('iframe'); },

        /** The paper is 813 wide whatever the room is, and the frame is made smaller as a whole. */
        fit() {
            const frame = this.frame(), around = frame.parentElement, by = Math.min(1, around.clientWidth / 813);
            const high = Math.max(1142, frame.contentDocument?.documentElement?.offsetHeight ?? 0);
            Object.assign(frame.style, { height: `${high}px`, transform: `scale(${by})` });
            around.style.height = `${high * by}px`;
        },
        /** A new frame, or its paper is there. A phone shares only within the press itself, so it makes the files ahead. */
        async show() {
            const { paper } = this.frame().contentWindow;
            this.fit();
            if (! paper) return;
            await paper.ready;
            this.fit();
            if (onPhone()) for (const kind of ['pdf', 'picture']) await paper.files(kind).catch(() => {});
        },

        async act(what, kind) {
            const { src, contentWindow } = this.frame(), { paper } = contentWindow, { chat, client, link } = this.$root.dataset;
            if (this.says) return;
            if (what === 'link') { await copy(link); return this.$wire.sent(); }
            if (! paper) return notice('The paper is not open. Load the page again.');

            if (what === 'print') {
                // a phone prints a page only as a whole
                if (onPhone()) window.open(`${src}${src.includes('?') ? '&' : '?'}print`);
                else { await paper.ready; contentWindow.focus(); contentWindow.print(); }
                return this.$wire.sent();
            }

            let files;
            this.says = `Making the ${kind === 'pdf' ? 'PDF' : 'picture'}…`;
            try { files = await paper.files(kind); } catch { return notice('The file could not be made. Press once more, or print it.'); } finally { this.says = ''; }

            // only the file: with words beside it some apps leave the file out
            if (what === 'send' && onPhone() && navigator.canShare?.({ files })) {
                try { await navigator.share({ files }); } catch (error) {
                    if (error.name === 'NotAllowedError') notice('It is ready now. Press once more.');
                    return;   // or closed without choosing anybody
                }
                return this.$wire.sent();
            }
            files.forEach(keep);
            if (what === 'send') {
                window.open(chat);
                new FilamentNotification().title('Saved in your downloads').body(`Attach it in the chat with ${client}.`).success().seconds(12)
                    .actions([new FilamentNotificationAction('chat').label('Open the chat').button().color('gray').url(chat).openUrlInNewTab()]).send();
            }
            this.$wire.sent();
        },
    }));
});
