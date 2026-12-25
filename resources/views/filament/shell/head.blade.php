{{-- In every admin page's <head>: the stylesheet, and what makes the admin an app
     on a phone's home screen. The bar around it follows the light or dark choice. --}}
<link rel="stylesheet" href="{{ asset('admin.css') }}?v={{ filemtime(public_path('admin.css')) }}">
<link rel="manifest" href="{{ route('filament.studio-aks-panel.app-manifest') }}">
<meta name="theme-color" content="#F4F1EB">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="Studio Tasks">
<link rel="apple-touch-icon" href="{{ asset('studio-icon-180.png') }}">
<script>
    (() => {
        const paint = () => document.querySelector('meta[name=theme-color]')?.setAttribute('content', document.documentElement.classList.contains('dark') ? '#161311' : '#F4F1EB');
        new MutationObserver(paint).observe(document.documentElement, { attributeFilter: ['class'] });
        paint();
        // once per browser: forget the menu groups closed and the dark the admin used to force
        if (localStorage.adminMenu !== '2') {
            ['collapsedGroups', 'theme'].forEach((key) => localStorage.removeItem(key));
            document.documentElement.classList.remove('dark'); window.theme = 'light'; localStorage.adminMenu = '2';
        }
        // a row of tabs wider than the screen stands where the open one is
        window.amTabs = () => document.querySelectorAll('.fi-tabs .fi-active, .rw-dim .is-now').forEach((tab) => {
            const row = tab.closest('.fi-tabs, .rw-dim'), [t, r] = [tab, row].map((e) => e.getBoundingClientRect());
            if (t.left < r.left || t.right > r.right) row.scrollLeft += t.left - r.left - 40;
        });
        document.addEventListener('livewire:navigated', () => setTimeout(amTabs));
        document.addEventListener('click', (e) => e.target.closest('.fi-tabs-item') && setTimeout(amTabs, 60));
        // a menu closes when what was chosen in it is done: at once for a link, else when the server has answered
        let menu = null;
        document.addEventListener('click', (e) => {
            const item = e.target.closest('.fi-dropdown-list-item'), panel = item?.closest('.fi-dropdown-panel');
            if (! panel?.close || item.closest('.fi-dropdown-trigger')) return;
            item.hasAttribute('wire:click') ? menu = panel : panel.close();
        });
        document.addEventListener('livewire:init', () => {
            Livewire.hook('commit', ({ succeed, fail }) => {
                const panel = menu, close = () => panel?.close();
                menu = null; succeed(close); fail(close);
            });
            // "Saved", "Confirmed", "Done": the numbers in the menu follow, and with them those in the phone's bar
            Livewire.on('notificationsSent', () => Livewire.dispatch('refresh-sidebar'));
            Livewire.hook('morphed', ({ el }) => el.querySelector('.fi-sidebar-nav') && document.querySelectorAll('.am-bar a').forEach((a) => {
                a.querySelector('b').textContent = el.querySelector(`.fi-sidebar-item-btn[href="${a.href}"] .fi-badge`)?.textContent.trim() ?? '';
            }));
            Livewire.hook('morphed', ({ el }) => rows(el));
        });
        // by keyboard a row of a list is one stop, not one in each cell; its switch is another, called by its row and column
        const rows = (el = document) => el.querySelectorAll('.fi-ta-row').forEach((row) => {
            const cells = [...row.querySelectorAll('.fi-ta-col:is(a, button)')], first = cells.find((cell) => cell.textContent.trim()) ?? cells[0];
            cells.filter((cell) => cell !== first && cell.href === first.href).forEach((cell) => {
                cell.tabIndex = -1;
                if (! cell.textContent.trim()) cell.ariaHidden = true;
            });
            row.querySelectorAll('[role=switch]').forEach((s) => {
                const at = s.closest('.fi-ta-cell'), head = at.closest('table')?.tHead?.rows[0].cells[at.cellIndex];
                s.setAttribute('aria-label', [(first ?? row).querySelector('.fi-ta-text')?.textContent, head?.textContent].join(' ').trim().replace(/\s+/g, ' '));
                s.tabIndex = 0;
                s.onkeydown = (e) => { if ([' ', 'Enter'].includes(e.key)) { e.preventDefault(); s.click(); } };
            });
        });
        document.addEventListener('livewire:navigated', () => rows());
        // the calendar of a date field: the month before and after beside its name, "Clear" and "Today" under the days
        window.amDate = (field, panel, empties) => {
            panel.querySelectorAll('button').forEach((b) => b.remove());   // a page come back to with "Back" still has the last ones, dead
            const button = (words, act, sign) => {
                const b = Object.assign(document.createElement('button'), { type: 'button', textContent: sign ?? words });
                b.setAttribute('aria-label', words); b.addEventListener('click', act);
                return b;
            };
            const month = (by) => () => field.focusedDate = field.focusedDate.add(by, 'month'), close = () => field.togglePanelVisibility();
            panel.querySelector('.fi-fo-date-time-picker-panel-header').append(button('The month before', month(-1), '‹'), button('The month after', month(1), '›'));
            const foot = panel.querySelector('.am-date') ?? Object.assign(document.createElement('div'), { className: 'am-date' });
            if (empties) foot.append(button('Clear', () => { field.clearState(); close(); }));
            foot.append(button('Today', () => { field.focusedDate = dayjs(); field.selectDate(); }));
            if (panel.querySelector('.fi-fo-date-time-picker-time-inputs')) foot.append(button('Done', close));
            panel.append(foot);
        };
        // which language the forms show: en, ku, ar or all three, chosen in the save bar (shell/languages)
        const chosen = () => localStorage.adminWrite || (innerWidth < 1024 ? 'en' : 'all'), write = () => document.documentElement.dataset.write = chosen();
        write();
        document.addEventListener('livewire:navigated', write);
        window.amLanguages = (counts = true) => ({
            write: chosen(),   // the page's own mark comes later when it was opened from another
            missing: {},
            init() {
                this.$watch('write', (to) => { localStorage.adminWrite = to; write(); });
                this.count();
            },
            // the texts Kurdish or Arabic still lack, those in closed sections too; not the ones meant for one language alone
            count() {
                if (! counts) return;
                const missing = { ku: 0, ar: 0 };
                const look = (part) => Object.entries(part ?? {}).forEach(([key, value]) => {
                    if (value && typeof value === 'object') return look(value);
                    const [, of, lang] = key.match(/^(.+)_(ku|ar)$/) ?? [];
                    if (lang && !value && !['quote', 'voice', 'narrative', 'value'].includes(of) && String(part[of + '_en'] ?? part[of] ?? '').trim()) missing[lang]++;
                });
                look(this.$wire.data);
                this.missing = missing;
            },
        });
    })();
</script>
