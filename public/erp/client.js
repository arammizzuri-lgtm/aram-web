/* A client's page and their papers work without this: it only switches light and dark, and makes the PDF. */
(() => {
    const root = document.documentElement;

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        const show = () => button.setAttribute('aria-pressed', String(root.dataset.theme === 'dark'));
        button.hidden = false;
        show();
        button.addEventListener('click', () => {
            const dark = root.dataset.theme !== 'dark';
            if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
            try { localStorage.am_theme = dark ? 'dark' : 'light'; } catch {}
            show();
        });
    });

    // paper.js makes the file where the paper is shown
    document.querySelectorAll('[data-save]').forEach((button) => button.addEventListener('click', async () => {
        button.disabled = true;
        try {
            const [file] = await window.paper.files('pdf');
            const link = Object.assign(document.createElement('a'), { href: URL.createObjectURL(file), download: file.name });
            link.click();
            setTimeout(() => URL.revokeObjectURL(link.href), 60000);
        } catch { print(); } finally { button.disabled = false; }
    }));
})();
