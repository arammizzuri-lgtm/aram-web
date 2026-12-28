/* An invoice or a price offer: cut into A4 pages, and made into a PDF or pictures by the browser that shows it.
   The server has nothing to make files with, so every line of text and every photo is drawn here once more, on a
   canvas, just where the browser put it. What can't be drawn that way is not used in paper.css. */
(() => {
    const HIGH = 1122, SHARP = 2.5;   // A4 at 96 dots an inch, a hair less so that a printer adds no empty page

    /** Which rows stand on which page. The sums never stand alone: the last row goes with them. */
    const split = (rows, first, next, end) => {
        const pages = [[]];
        let room = first;
        rows.forEach((high, row) => {
            if (high > room && pages.at(-1).length) { pages.push([]); room = next; }
            pages.at(-1).push(row);
            room -= high;
        });
        if (end > room) pages.push(pages.at(-1).length > 1 ? [pages.at(-1).pop()] : []);
        return pages;
    };

    const lay = () => {
        const first = document.querySelector('.sheet'), next = first.cloneNode(true);
        first.querySelectorAll('[data-next]').forEach((it) => it.remove());
        next.querySelectorAll('[data-first], tbody tr:not(:first-child), .end').forEach((it) => it.remove());
        first.after(next);

        const rows = [...first.querySelectorAll('tbody tr')], end = first.querySelector('.end'), edge = parseFloat(getComputedStyle(first).paddingBottom);
        const place = (it) => it.getBoundingClientRect(), room = (sheet) => place(sheet).top + HIGH - edge - place(sheet.querySelector('tbody tr')).top;
        const pages = split(rows.map((row) => place(row).height), room(first), room(next), place(end).bottom - place(first.querySelector('table')).bottom);

        next.querySelector('tbody').replaceChildren();
        next.remove();
        const sheets = pages.map((_, page) => page ? next.cloneNode(true) : first);
        first.after(...sheets.slice(1));
        sheets.forEach((sheet, page) => {
            const table = sheet.querySelector('table'), foot = sheet.querySelector('.foot'), number = foot.querySelector('[data-page]');
            table.tBodies[0].append(...pages[page].map((row) => rows[row]));
            if (page === sheets.length - 1) table.after(end);
            if (! pages[page].length) table.remove();
            number.textContent = number.dataset.page.replace('{page}', page + 1).replace('{pages}', sheets.length);
            if (sheets.length === 1) foot.remove();
        });
    };

    // ───────── drawn as a picture ─────────

    /** The text of one node, line by line. The marks around a number in Kurdish keep it from left to right: it is a piece by itself. */
    const write = (pen, node) => {
        const style = getComputedStyle(node.parentElement), around = document.createRange(), rtl = style.direction === 'rtl';
        const right = style.textAlign === 'right' || (style.textAlign === 'end') !== rtl;
        let piece = null, apart = false;
        const done = () => {
            if (! piece) return;
            pen.font = `${style.fontStyle} ${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
            [pen.fillStyle, pen.direction, pen.textAlign] = [style.color, piece.apart || ! rtl ? 'ltr' : 'rtl', right ? 'right' : 'left'];
            pen.fillText(piece.text, right ? piece.right : piece.left, piece.top + Math.round(pen.measureText('x').fontBoundingBoxAscent));
            piece = null;
        };
        [...node.data].reduce((at, letter) => {
            const to = at + letter.length;
            if (letter === '\u2066' || letter === '\u2069') { done(); apart = letter === '\u2066'; return to; }
            around.setStart(node, at); around.setEnd(node, to);
            const { left, right: end, top, width } = around.getBoundingClientRect();
            if (! width) { if (piece && letter.trim()) piece.text += letter; return to; }   // a space at the end of a line, or a sign without a width
            if (piece && Math.abs(top - piece.top) > 2) done();
            piece ??= { text: '', left, right: end, top, apart };
            piece.text += letter.trim() ? letter : ' ';
            [piece.left, piece.right] = [Math.min(piece.left, left), Math.max(piece.right, end)];
            return to;
        }, 0);
        done();
    };

    /** A photo as large as its square, or the line under a row. */
    const paint = (pen, it) => {
        const { left, top, bottom, width, height } = it.getBoundingClientRect();
        if (it.tagName === 'IMG') {
            const by = Math.max(width / it.naturalWidth, height / it.naturalHeight), [across, down] = [width / by, height / by];
            pen.drawImage(it, (it.naturalWidth - across) / 2, (it.naturalHeight - down) / 2, across, down, left, top, width, height);
        }
        const style = getComputedStyle(it), line = parseFloat(style.borderBottomWidth);
        if (line) { pen.fillStyle = style.borderBottomColor; pen.fillRect(left, bottom - line, width, line); }
    };

    const draw = (sheet) => {
        const { left, top, width, height } = sheet.getBoundingClientRect();
        const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(width * SHARP), height: Math.round(height * SHARP) });
        const pen = canvas.getContext('2d'), all = document.createTreeWalker(sheet, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
        pen.scale(SHARP, SHARP); pen.translate(-left, -top);
        pen.fillStyle = '#fff'; pen.fillRect(left, top, width, height);
        [pen.textRendering, pen.imageSmoothingQuality] = ['geometricPrecision', 'high'];
        while (all.nextNode()) all.currentNode.nodeType === 3 ? write(pen, all.currentNode) : paint(pen, all.currentNode);
        return canvas;
    };

    // ───────── the files ─────────

    /** One PDF of whole pages: [[the JPEG's bytes, its width, its height], …]. */
    const pdf = (pages) => {
        const parts = [], starts = [], letters = new TextEncoder();
        let long = 0;
        const put = (it) => { const bytes = typeof it === 'string' ? letters.encode(it) : it; parts.push(bytes); long += bytes.length; };
        const object = (...of) => { starts.push(long); [`${starts.length} 0 obj\n`, ...of, '\nendobj\n'].forEach(put); };

        put('%PDF-1.4\n%\u00b5\u00b5\n');
        object('<</Type/Catalog/Pages 2 0 R>>');
        object(`<</Type/Pages/Count ${pages.length}/Kids[${pages.map((_, i) => `${3 + 3 * i} 0 R`).join(' ')}]>>`);
        pages.forEach(([jpeg, width, height], i) => {
            // A4 to the point, or as long as a very long note made it
            const high = height / width < 1.416 ? 841.89 : (595.28 * height / width).toFixed(2), shown = `595.28 0 0 ${high} 0 0 cm /P Do`;
            object(`<</Type/Page/Parent 2 0 R/MediaBox[0 0 595.28 ${high}]/Resources<</XObject<</P ${4 + 3 * i} 0 R>>>>/Contents ${5 + 3 * i} 0 R>>`);
            object(`<</Type/XObject/Subtype/Image/Width ${width}/Height ${height}/ColorSpace/DeviceRGB/BitsPerComponent 8/Filter/DCTDecode/Length ${jpeg.length}>>stream\n`, jpeg, '\nendstream');
            object(`<</Length ${shown.length}>>stream\n${shown}\nendstream`);
        });
        const list = long, size = starts.length + 1;
        put(`xref\n0 ${size}\n0000000000 65535 f \n${starts.map((start) => `${String(start).padStart(10, '0')} 00000 n \n`).join('')}`);
        put(`trailer\n<</Size ${size}/Root 1 0 R>>\nstartxref\n${list}\n%%EOF`);
        return new Blob(parts, { type: 'application/pdf' });
    };

    const make = async (kind) => {
        await ready;
        const pages = [];
        for (const sheet of document.querySelectorAll('.sheet')) {
            const canvas = draw(sheet), { width, height } = canvas;
            const picture = await new Promise((done, failed) => canvas.toBlob((it) => it ? done(it) : failed(new Error('No picture')), kind === 'pdf' ? 'image/jpeg' : 'image/png', .92));
            pages.push(kind === 'pdf' ? [new Uint8Array(await picture.arrayBuffer()), width, height] : picture);
            canvas.width = 0;   // a phone has little room for these
        }
        return kind === 'pdf' ? [new File([pdf(pages)], `${document.title}.pdf`, { type: 'application/pdf' })]
            : pages.map((picture, i) => new File([picture], `${document.title}${pages.length > 1 ? `, page ${i + 1}` : ''}.png`, { type: 'image/png' }));
    };
    const made = {};
    /** The PDF, or a picture of every page ("picture"). Made once; tried again when it failed. */
    const files = (kind) => made[kind] ??= make(kind).catch((error) => { delete made[kind]; throw error; });

    // the photos have their squares already, so the pages are cut before they are there
    const laid = new Promise((go) => document.addEventListener('DOMContentLoaded', go, { once: true })).then(() => document.body.offsetHeight && document.fonts.ready).then(lay);
    const ready = Promise.all([laid, new Promise((go) => addEventListener('load', go, { once: true }))])
        .then(() => Promise.all([...document.images].map((photo) => photo.decode().catch(() => photo.remove()))));
    if (/[?&]print\b/.test(location.search)) ready.then(() => print());
    // the PDF itself in this tab. A phone shows one only by itself, not in a frame; when it can't be made, the paper stays
    if (/[?&]pdf\b/.test(location.search)) files('pdf').then(([file]) => {
        const src = URL.createObjectURL(file);
        if (matchMedia('(pointer: coarse)').matches || ! navigator.pdfViewerEnabled) return location.replace(src);
        document.documentElement.style.overflow = 'hidden';
        document.body.replaceChildren(Object.assign(document.createElement('iframe'), { src, title: document.title, style: 'position: fixed; inset: 0; width: 100%; height: 100%; border: 0' }));
    });

    window.paper = { split, pdf, ready, files };
})();
