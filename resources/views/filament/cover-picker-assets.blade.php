{{-- The project cover and its focal point (forms/components/cover-picker); its look is in admin.css. --}}
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('coverPicker', (config) => ({
            images: config.images || [],
            cover: null,
            x: 50,
            y: 50,

            init() {
                this.cover = this.$wire.get(config.coverPath);
                this.x = this._num(this.$wire.get(config.xPath), 50);
                this.y = this._num(this.$wire.get(config.yPath), 50);
                if (! this.cover && this.images.length) {
                    this.cover = this.images[0].value;   // display default; stays null until picked
                }
            },

            coverUrl() {
                const im = this.images.find(i => i.value === this.cover) || this.images[0];
                return im ? im.url : '';
            },

            pick(value) {
                this.cover = value;
                this.$wire.set(config.coverPath, value, false);
            },

            setFocus(e) {
                const r = this.$refs.stage.getBoundingClientRect();
                this.x = Math.round(Math.min(100, Math.max(0, ((e.clientX - r.left) / r.width) * 100)));
                this.y = Math.round(Math.min(100, Math.max(0, ((e.clientY - r.top) / r.height) * 100)));
                this.$wire.set(config.xPath, this.x, false);
                this.$wire.set(config.yPath, this.y, false);
            },

            reset() {
                this.x = 50; this.y = 50;
                this.$wire.set(config.xPath, 50, false);
                this.$wire.set(config.yPath, 50, false);
            },

            _num(v, d) { const n = parseInt(v, 10); return Number.isFinite(n) ? n : d; },
        }));
    });
</script>
