{{-- The notes on a project's photographs (App\Filament\Forms\Components\CalloutPicker); its look is in admin.css. --}}
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('calloutPicker', (config) => ({
            state: config.state,
            images: config.images || [],
            current: null,
            selected: null,
            notes: [],
            seq: 0,

            init() {
                const known = new Set(this.images.map(i => i.value));
                this.notes = (Array.isArray(this.state) ? this.state : [])
                    .filter(n => n && known.has(String(n.img)))
                    .map(n => ({ key: ++this.seq, img: String(n.img), x: +n.x || 50, y: +n.y || 50, en: n.en || '', ku: n.ku || '' }));
                this.current = (this.notes[0] || {}).img || (this.images[0] || {}).value || null;
            },

            large() {
                const im = this.images.find(i => i.value === this.current) || this.images[0];
                return im ? (im.large || im.thumb) : '';
            },
            notesOn() { return this.notes.filter(n => n.img === this.current); },
            countOn(img) { return this.notes.filter(n => n.img === img).length; },

            spot(e) {
                const r = this.$refs.stage.getBoundingClientRect();
                return {
                    x: Math.round(Math.min(100, Math.max(0, (e.clientX - r.left) / r.width * 100)) * 10) / 10,
                    y: Math.round(Math.min(100, Math.max(0, (e.clientY - r.top) / r.height * 100)) * 10) / 10,
                };
            },
            add(e) {
                const at = this.spot(e);
                const note = { key: ++this.seq, img: this.current, x: at.x, y: at.y, en: '', ku: '' };
                this.notes.push(note);
                this.selected = note.key;
                this.save();
                this.$nextTick(() => {
                    const inputs = this.$root.querySelectorAll('.clp-note.is-on input');
                    if (inputs[0]) inputs[0].focus();
                });
            },
            grab(e, note) {
                this.selected = note.key;
                const move = ev => { const at = this.spot(ev); note.x = at.x; note.y = at.y; };
                const up = () => {
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', up);
                    this.save();
                };
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', up);
            },
            remove(note) {
                this.notes = this.notes.filter(n => n !== note);
                this.save();
            },
            // the form's state: every note, empty ones too while they are being
            // written (the model keeps only those with words when it is saved)
            save() {
                this.state = this.notes.map(n => ({ img: n.img, x: n.x, y: n.y, en: n.en, ku: n.ku }));
            },
        }));
    });
</script>
