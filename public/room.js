/* =========================================================
   ARAM MIZURI ARCHITECTURE — room.js
   A client's room: the phone's menu, "are you sure" before an answer,
   photos posted from the site, and finding a material.
   ========================================================= */
(() => {
    const $ = (s, el = document) => el.querySelector(s);
    const $$ = (s, el = document) => [...el.querySelectorAll(s)];
    let photos = [];

    /* ---- The phone's "More", and closing a dialog by a tap beside it ---- */
    const more = $('#rmMore'), ask = $('#rmAsk');
    $('[data-more]')?.addEventListener('click', () => more.showModal());
    [more, ask].forEach((d) => d?.addEventListener('click', (e) => {
        const r = d.getBoundingClientRect();
        const beside = e.target === d && (e.clientY < r.top || e.clientY > r.bottom || e.clientX < r.left || e.clientX > r.right);
        if (beside || e.target.closest('[data-close]')) d.close();
    }));

    /* ---- Sending: what a yes means is asked first, and nothing goes twice ---- */
    let asked = null;
    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented) return;
        const form = e.target, sure = form.dataset.sure;
        if (sure && !ask?.showModal) {
            if (!confirm(sure)) e.preventDefault();
            return;
        }
        if (sure) {
            e.preventDefault();
            asked = form;
            $('.rm-ask__text', ask).textContent = sure;
            $('[data-yes]', ask).textContent = $('[type=submit]', form).textContent.trim();
            ask.showModal();
            return;
        }
        setTimeout(() => $$('[type=submit]', form).forEach((b) => { b.disabled = true; }));
    });
    $('[data-yes]')?.addEventListener('click', (e) => {
        e.target.disabled = true;
        asked.submit();
    });

    // a file too big is said before it is sent, not after
    $$('input[type=file][data-mb]').forEach((i) => i.addEventListener('change', () => {
        i.setCustomValidity(i.files[0]?.size > i.dataset.mb * 1048576 ? i.dataset.big : '');
    }));

    /* ---- A room left open on the phone is fresh when they come back to it, unless they were writing ---- */
    const opened = Date.now();
    const writing = () => photos.length > 0 || $$('textarea, input[name]:not([type=hidden], [type=file], [type=radio])').some((f) => f.value !== f.defaultValue);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && Date.now() - opened > 36e5 && !writing()) location.reload();
    });
    window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

    /* ---- An update from the site: photos made lighter here, then sent with the words ---- */
    const post = $('[data-post]');
    if (post) {
        const box = $('.rm-post__photos', post), send = $('[type=submit]', post), err = $('.rm-error', post), label = send.textContent;

        // a phone's photo is 4 to 12 MB, and a site has little signal: 2000 px is plenty
        const lighter = async (file) => {
            try {
                const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
                const k = Math.min(1, 2000 / Math.max(bmp.width, bmp.height)), c = document.createElement('canvas');
                c.width = Math.round(bmp.width * k);
                c.height = Math.round(bmp.height * k);
                c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
                bmp.close();
                const blob = await new Promise((done) => { c.toBlob(done, 'image/jpeg', 0.85); });
                return blob && blob.size < file.size ? blob : file;
            } catch {
                return file;   // the server says if it cannot take it
            }
        };

        const draw = () => box.replaceChildren(...photos.map((p) => {
            const b = document.createElement('button'), img = new Image();
            b.type = 'button';
            b.setAttribute('aria-label', post.dataset.out);
            img.src = p.url;
            img.alt = '';
            b.append(img);
            b.addEventListener('click', () => {
                URL.revokeObjectURL(p.url);
                photos = photos.filter((x) => x !== p);
                draw();
            });
            return b;
        }));

        $$('input[type=file]', post).forEach((i) => i.addEventListener('change', async () => {
            const files = [...i.files].slice(0, post.dataset.max - photos.length);
            i.value = '';
            send.disabled = true;
            for (const f of files) {   // one at a time: a phone has little memory
                const blob = await lighter(f);
                photos.push({ blob, url: URL.createObjectURL(blob) });
                draw();
            }
            send.disabled = false;
        }));

        post.addEventListener('submit', (e) => {
            e.preventDefault();
            const note = post.elements.note, x = new XMLHttpRequest(), data = new FormData(post);
            if (!photos.length && !note.value.trim()) return note.focus();
            data.delete('photos[]');
            photos.forEach((p, n) => data.append('photos[]', p.blob, `photo-${n + 1}.jpg`));
            // nothing they wrote or picked is lost when the signal goes: it stays here to send again
            const failed = () => {
                send.disabled = false;
                send.textContent = label;
                err.hidden = false;
            };
            send.disabled = true;
            err.hidden = true;
            send.textContent = send.dataset.sending;
            x.open('POST', post.action);
            x.setRequestHeader('Accept', 'application/json');
            x.upload.onprogress = (p) => { send.textContent = `${send.dataset.sending} ${Math.round((p.loaded / p.total) * 100)}%`; };
            x.onerror = failed;
            x.onload = () => {
                if (x.status !== 200) return failed();
                const to = new URL(JSON.parse(x.responseText).to), here = to.pathname === location.pathname;
                location.assign(to);
                if (here) location.reload();
            };
            x.send(data);
        });
    }

    /* ---- Materials: found by a word, a category or a room; the code copied; the list printed ---- */
    const find = $('[data-find]');
    if (find) {
        // ٤ and ۴ are 4, ك is ک, ي is ی: whatever the keyboard, the same word
        const plain = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[٠-٩]/g, (d) => d.charCodeAt(0) - 0x660).replace(/[۰-۹]/g, (d) => d.charCodeAt(0) - 0x6f0)
            .replace(/ك/g, 'ک').replace(/[يى]/g, 'ی');
        const cards = $$('.rm-mat').map((el) => ({ el, cat: el.dataset.cat, rooms: JSON.parse(el.dataset.rooms), words: plain(el.dataset.words) }));
        const word = $('[data-word]', find), room = $('[data-room]', find), chips = $$('[data-cat]', find), none = $('[data-none]');
        const run = () => {
            const words = plain(word.value).split(/\s+/).filter(Boolean), cat = chips.find((c) => c.getAttribute('aria-pressed') === 'true')?.dataset.cat;
            let n = 0;
            cards.forEach((c) => {
                // one with no room is used everywhere
                const on = (!cat || c.cat === cat) && (!room?.value || !c.rooms.length || c.rooms.includes(room.value)) && words.every((w) => c.words.includes(w));
                c.el.hidden = !on;
                n += on;
            });
            none.hidden = n > 0;
        };
        word.addEventListener('input', run);
        room?.addEventListener('change', run);
        chips.forEach((b) => b.addEventListener('click', () => {
            chips.forEach((c) => c.setAttribute('aria-pressed', c === b));
            run();
        }));

        $('.rm-mats').addEventListener('click', async (e) => {
            const b = e.target.closest('[data-copy]');
            if (!b) return;
            try { await navigator.clipboard.writeText(b.dataset.copy); } catch { return; }
            const said = $('span', b);
            b.dataset.was ||= said.textContent;
            said.textContent = b.dataset.done;
            setTimeout(() => { said.textContent = b.dataset.was; }, 1600);
        });

        $('[data-print]')?.addEventListener('click', async () => {
            await Promise.allSettled($$('.rm-mat img').map((i) => { i.loading = 'eager'; return i.decode(); }));
            window.print();
        });
        // on paper every sample has its details open
        window.addEventListener('beforeprint', () => $$('.rm-mat details:not([open])').forEach((d) => { d.open = true; d.dataset.shut = ''; }));
        window.addEventListener('afterprint', () => $$('.rm-mat [data-shut]').forEach((d) => { d.open = false; delete d.dataset.shut; }));
    }
})();
