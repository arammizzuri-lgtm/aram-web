/* =========================================================
   ARAM MIZURI ARCHITECTURE — brand.js
   The 2026 homepage's own behaviour, after script.js: the bar, the
   Light/Dark switch, the hero slideshow, nine cards on the grid, the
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

    /* the grid: the first nine projects that pass the filter, the first one large */
    const grid = document.getElementById('pgGrid');
    if (grid && grid.closest('.bp')) {
        const cards = Array.from(grid.querySelectorAll('.pgc'));
        const limit = () => {
            let shown = 0;
            cards.forEach(c => {
                const visible = !c.classList.contains('pg-hidden');
                c.classList.toggle('pgc--lead', visible && shown === 0);
                c.classList.toggle('b-over', visible && shown >= 9);
                if (visible) shown++;
            });
        };
        limit();
        // script.js filters on the same click; this runs after it
        document.querySelectorAll('.pgf-btn').forEach(b => b.addEventListener('click', () => setTimeout(limit)));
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
