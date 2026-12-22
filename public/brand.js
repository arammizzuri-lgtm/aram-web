/* =========================================================
   ARAM MIZURI ARCHITECTURE — brand.js
   The 2026 homepage's own behaviour, after script.js: the bar, the
   Light/Dark switch, the hero slideshow, the projects' words and drifting rows, the
   service tabs and the clients pause button.
   ========================================================= */
(function () {
    const root = document.documentElement;
    const still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* the bar: clear over the hero, Plaster once the page moves */
    const nav = document.getElementById('nav');
    if (nav) {
        const solid = () => nav.classList.toggle('is-solid', window.scrollY > 40 || nav.hasAttribute('data-solid'));
        solid();
        window.addEventListener('scroll', solid, { passive: true });
    }

    /* Light / Dark: Plaster unless the visitor picks Dark (the head script reads it first) */
    document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
        btn.setAttribute('aria-pressed', String(root.dataset.theme === 'dark'));
        btn.addEventListener('click', () => {
            const dark = root.dataset.theme !== 'dark';
            if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
            try { localStorage.setItem('am_theme', dark ? 'dark' : 'light'); } catch (e) {}
            document.querySelectorAll('[data-theme-toggle]').forEach(b => b.setAttribute('aria-pressed', String(dark)));
            (window.__cartoLayers || []).forEach(l => {
                l.setUrl(dark ? l._url.replace('/light_', '/dark_') : l._url.replace('/dark_', '/light_'));
            });
        });
    });

    /* the hero: three renders, six seconds each */
    const slides = Array.from(document.querySelectorAll('.bh__slide'));
    const dots = Array.from(document.querySelectorAll('.bh__dot'));
    const names = Array.from(document.querySelectorAll('.bh__name'));
    if (slides.length > 1) {
        let at = 0, timer = null;
        const show = i => {
            at = (i + slides.length) % slides.length;
            [slides, dots, names].forEach(list => list.forEach((el, n) => el.classList.toggle('is-on', n === at)));
            dots.forEach((d, n) => n === at ? d.setAttribute('aria-current', 'true') : d.removeAttribute('aria-current'));
            names.forEach((a, n) => n === at ? a.removeAttribute('tabindex') : a.setAttribute('tabindex', '-1'));
        };
        const run = () => { if (!still) { clearInterval(timer); timer = setInterval(() => show(at + 1), 6000); } };
        dots.forEach((d, n) => d.addEventListener('click', () => { show(n); run(); }));
        document.addEventListener('visibilitychange', () => document.hidden ? clearInterval(timer) : run());
        run();
    }

    /* the projects: the words choose a category, the search narrows it, and
       every project drifts past on three rows (home/brand-projects) */
    const bp = document.querySelector('.bp');
    const belt = bp && bp.querySelector('.bp__belt');
    if (belt) {
        const pool = Array.from(belt.querySelectorAll('.pgc'));
        const hold = document.createElement('div');
        hold.className = 'bp__pool';
        bp.querySelector('.bp__slider').appendChild(hold);
        const mq = bp.querySelector('.bp__mq');
        const sheet = bp.querySelector('.bp__sheet');
        const empty = bp.querySelector('.pg__empty');
        const foot = bp.querySelector('.bp__foot');
        const bar = bp.querySelector('.bp__prog i');
        const pauseBtn = bp.querySelector('.bp__pause');
        const navs = bp.querySelectorAll('.bp__nav');
        const box = bp.querySelector('.bp__search');
        const q = box.querySelector('input');
        const phone = () => window.matchMedia('(max-width: 759px)').matches;
        // an Auto tile's footprint by its place on the rows; the admin's Project grid copies it (ProjectGrid::RHYTHM)
        const SIZES = ['S', 'S', 'S', 'L', 'S', 'W', 'S', 'S', 'L', 'S', 'S', 'W'];
        // the ٠–٩ a Kurdish or Arabic phone types read as 0–9, like the search on /projects
        const norm = s => s.trim().toLowerCase().replace(/[٠-٩]/g, d => d.charCodeAt(0) - 1632).replace(/[۰-۹]/g, d => d.charCodeAt(0) - 1776);
        let cat = 'all', x = 0, k = 1, period = 0, push = 0, hover = false, drag = null, dragged = false, open = null, paused = still, seen = false;

        const tile = (c, n, copy) => {
            const t = copy ? c.cloneNode(true) : c;
            t.classList.remove('is-open', 'is-flip', 'bp--S', 'bp--L', 'bp--W');
            // a size chosen on the project (admin → Project grid) wins; Auto follows the rhythm
            t.classList.add('bp--' + ({ small: 'S', wide: 'W', large: 'L' }[c.dataset.size] || SIZES[n % SIZES.length]));
            if (copy) {
                t.setAttribute('aria-hidden', 'true');
                t.querySelectorAll('a, button').forEach(a => { a.tabIndex = -1; });
                t.querySelectorAll('[data-save-bound]').forEach(b => { delete b.dataset.saveBound; });
            }
            return t;
        };
        const group = list => { const g = document.createElement('div'); g.className = 'bp__g'; list.forEach(t => g.appendChild(t)); return g; };
        const measure = () => { const [a, b] = belt.children; period = b ? b.offsetLeft - a.offsetLeft : 0; };

        const close = () => {
            if (open) open.classList.remove('is-open');
            open = null;
            belt.classList.remove('has-open');
            sheet.classList.remove('is-on');
        };
        // the small map: a 3×3 patch of satellite tiles with the project at the middle, made when first opened
        const fillMap = root => root.querySelectorAll('.bp__map:not(.is-on)').forEach(m => {
            m.classList.add('is-on');
            const la = +m.dataset.lat, lo = +m.dataset.lng, z = 16, n = 2 ** z, r = la * Math.PI / 180;
            const fx = (lo + 180) / 360 * n, fy = (1 - Math.log(Math.tan(r) + 1 / Math.cos(r)) / Math.PI) / 2 * n;
            const tx = Math.floor(fx), ty = Math.floor(fy), px = Math.round((fx - tx) * 256), py = Math.round((fy - ty) * 256);
            const t = document.createElement('i');
            t.style.cssText = `left:calc(50% - ${256 + px}px);top:calc(50% - ${256 + py}px)`;
            // Esri's World Imagery, as the presentations' satellite map (its tiles go z/y/x)
            const src = (a, b) => `https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/${z}/${b}/${a}`;
            t.innerHTML = [-1, 0, 1].flatMap(dy => [-1, 0, 1].map(dx => `<img src="${src(tx + dx, ty + dy)}" alt="" draggable="false">`)).join('');
            m.prepend(t);
        });
        const view = t => {
            const i = parseInt(t.dataset.index, 10);
            if (window.openProjectOverlay && !isNaN(i)) window.openProjectOverlay(i);
            else window.location.href = t.querySelector('.pgc__link').href;
        };

        const apply = () => {
            const s = norm(q.value);
            const list = pool.filter(c => (cat === 'all' || (c.dataset.categories || c.dataset.category || '').split(/\s+/).includes(cat))
                && (!s || (c.dataset.search || c.dataset.name || '').toLowerCase().includes(s)));
            close();
            box.classList.toggle('has', !!s);
            empty.hidden = list.length > 0;
            foot.hidden = !list.length;
            navs.forEach(b => { b.hidden = !list.length; });
            pool.forEach(c => hold.appendChild(c));
            belt.textContent = '';
            if (list.length) {
                // the originals first, then copies until the loop is long enough to drift
                const first = [];
                while (first.length < 12) first.push(...list);
                belt.appendChild(group(first.map((c, n) => tile(c, n, n >= list.length))));
                belt.appendChild(group(first.map((c, n) => tile(c, n, true))));
            }
            x = 0;
            measure();
            if (window.siteSaved) window.siteSaved.refresh();
        };

        // the words
        bp.querySelectorAll('.bp__cat').forEach(b => b.addEventListener('click', () => {
            bp.querySelectorAll('.bp__cat').forEach(o => { o.classList.toggle('is-on', o === b); o.setAttribute('aria-pressed', String(o === b)); });
            b.classList.remove('is-go'); void b.offsetWidth; b.classList.add('is-go');
            cat = b.dataset.filter;
            apply();
        }));
        q.addEventListener('input', apply);
        q.addEventListener('keydown', e => { if (e.key === 'Escape') { q.value = ''; apply(); } });

        // the hint: one search that finds something after another, wiped by a gold slash
        const eg = bp.querySelector('.bp__eg');
        if (eg && !still) {
            const words = JSON.parse(eg.dataset.eg || '[]'), w = eg.querySelector('.bp__hw');
            let i = 0;
            if (words.length > 1) setInterval(() => {
                if (box.classList.contains('has') || document.hidden) return;
                w.classList.remove('is-go'); void w.offsetWidth; w.classList.add('is-go');
                setTimeout(() => { w.textContent = words[i = (i + 1) % words.length]; }, 400);
            }, 2800);
        }

        // a computer: the tile under the pointer opens, to the side that has room
        belt.addEventListener('pointerenter', e => { if (e.pointerType === 'mouse') hover = true; });
        belt.addEventListener('pointerleave', () => { hover = false; if (!phone()) close(); });
        belt.addEventListener('pointerover', e => {
            if (phone() || e.pointerType !== 'mouse' || (drag && drag.moved)) return;
            const t = e.target.closest('.pgc');
            if (!t || t === open) return;
            close();
            const pw = parseFloat(getComputedStyle(bp).getPropertyValue('--pw')) || 420;
            t.classList.toggle('is-flip', t.getBoundingClientRect().right + pw > mq.getBoundingClientRect().right - 8);
            t.classList.add('is-open');
            belt.classList.add('has-open');
            open = t;
            fillMap(t);
        });
        // drag to move the rows; the click after a real drag opens nothing
        belt.addEventListener('pointerdown', e => { if (!e.button && e.pointerType !== 'touch') drag = { sx: e.clientX, x0: x, moved: false }; });
        window.addEventListener('pointermove', e => {
            if (!drag) return;
            const dx = e.clientX - drag.sx;
            if (Math.abs(dx) > 5 && !drag.moved) { drag.moved = true; belt.classList.add('is-drag'); close(); }
            if (drag.moved) x = drag.x0 + dx;
        });
        window.addEventListener('pointerup', () => { if (!drag) return; dragged = drag.moved; drag = null; belt.classList.remove('is-drag'); });
        // touch: a swipe moves the rows too
        let touch = null;
        belt.addEventListener('touchstart', e => { touch = { sx: e.touches[0].clientX, sy: e.touches[0].clientY, x0: x, side: null }; }, { passive: true });
        belt.addEventListener('touchmove', e => {
            if (!touch) return;
            const dx = e.touches[0].clientX - touch.sx, dy = e.touches[0].clientY - touch.sy;
            if (touch.side === null && Math.abs(dx) + Math.abs(dy) > 8) touch.side = Math.abs(dx) > Math.abs(dy);
            if (touch.side) { x = touch.x0 + dx; dragged = true; }
        }, { passive: true });
        belt.addEventListener('touchend', () => { touch = null; setTimeout(() => { dragged = false; }, 50); });

        // a click: the viewer on a computer, the sheet on a phone; hearts and
        // modified clicks (a new tab) do their own thing
        belt.addEventListener('click', e => {
            const t = e.target.closest('.pgc');
            if (!t || e.target.closest('[data-save]')) return;
            e.stopPropagation();
            if (dragged) { e.preventDefault(); dragged = false; return; }
            if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            e.preventDefault();
            if (!phone()) { view(t); return; }
            close();
            t.classList.add('is-open');
            belt.classList.add('has-open');
            open = t;
            const body = sheet.querySelector('.bp__sheet-body');
            body.innerHTML = '';
            const ph = document.createElement('div');
            ph.className = 'bp__sheet-ph';
            ph.appendChild(t.querySelector('.bp__ph img').cloneNode());
            body.append(ph, t.querySelector('.bp__info').cloneNode(true));
            body.querySelectorAll('.bp__map').forEach(m => { m.classList.remove('is-on'); m.querySelector('i')?.remove(); });
            fillMap(body);
            const go = sheet.querySelector('.bp__go');
            go.href = t.querySelector('.pgc__link').href;
            go.onclick = ev => { if (ev.ctrlKey || ev.metaKey) return; ev.preventDefault(); close(); view(t); };
            sheet.hidden = false;
            requestAnimationFrame(() => sheet.classList.add('is-on'));
        }, true);
        sheet.querySelector('.bp__x').addEventListener('click', close);

        navs.forEach(n => n.addEventListener('click', () => { push += n.dataset.d * 600; }));
        const setPaused = v => {
            paused = v;
            pauseBtn.textContent = v ? pauseBtn.dataset.play : pauseBtn.dataset.pause;
            pauseBtn.setAttribute('aria-pressed', String(v));
        };
        pauseBtn.addEventListener('click', () => setPaused(!paused));
        setPaused(paused);

        new ResizeObserver(measure).observe(belt);
        new IntersectionObserver(([e]) => { seen = e.isIntersecting; }).observe(bp);
        apply();

        let last = performance.now();
        const frame = now => {
            const dt = Math.min(50, now - last) / 16.67;
            last = now;
            if (seen && period) {
                k += ((paused || hover || sheet.classList.contains('is-on') ? 0 : 1) - k) * .05;
                if (!drag && !(touch && touch.side)) { const step = push * .08 * dt; push -= step; x -= .3 * k * dt + step; }
                while (x <= -period) { x += period; if (drag) drag.x0 += period; if (touch) touch.x0 += period; }
                while (x > 0) { x -= period; if (drag) drag.x0 -= period; if (touch) touch.x0 -= period; }
                belt.style.transform = `translate3d(${x}px,0,0)`;
                bar.style.left = (-x / period * 82) + '%';
            }
            requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
    }

    /* the services: real tabs, arrow keys between them */
    const tabs = Array.from(document.querySelectorAll('.bs__tab'));
    if (tabs.length) {
        document.querySelector('.bs').classList.add('js-bs');
        const pick = (t, focus) => {
            tabs.forEach(x => {
                const on = x === t;
                x.setAttribute('aria-selected', String(on));
                x.tabIndex = on ? 0 : -1;
                const panel = document.getElementById(x.getAttribute('aria-controls'));
                if (panel) panel.toggleAttribute('data-hidden', !on);
            });
            if (focus) t.focus();
        };
        tabs.forEach((t, i) => {
            t.addEventListener('click', () => pick(t));
            t.addEventListener('keydown', e => {
                const rtl = getComputedStyle(t).direction === 'rtl';
                const step = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1, Home: -i, End: tabs.length - 1 - i }[e.key];
                if (step === undefined) return;
                e.preventDefault();
                pick(tabs[(i + step + tabs.length) % tabs.length], true);
            });
        });
    }

    /* the services' pictures: the next one every 3 seconds, on the open tab (still for reduced motion) */
    if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
        setInterval(() => document.querySelectorAll('.bs__panel:not([data-hidden]) .bs__img[data-rotate]').forEach(box => {
            const imgs = box.querySelectorAll('img'), i = [...imgs].findIndex(im => im.classList.contains('is-on'));
            imgs[i].classList.remove('is-on');
            imgs[(i + 1) % imgs.length].classList.add('is-on');
        }), 3000);
    }

    /* the clients strip: a visitor can stop it */
    const pause = document.querySelector('.clients__pause');
    if (pause) {
        const strip = pause.closest('.clients');
        pause.addEventListener('click', () => {
            const paused = strip.classList.toggle('is-paused');
            pause.setAttribute('aria-pressed', String(paused));
            pause.textContent = paused ? pause.dataset.play : pause.dataset.pause;
        });
    }
})();
