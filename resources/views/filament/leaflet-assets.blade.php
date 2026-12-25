{{-- The map with a pin, in the project, landmark and partner forms (forms/components/map-picker); its look
     is in admin.css. Leaflet itself is fetched when the first map is opened, not on every page. --}}
<script>
    window.loadLeaflet = () => window.leafletLoading ??= new Promise((ready, failed) => {
        const at = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet';
        document.head.append(Object.assign(document.createElement('link'), { rel: 'stylesheet', href: at + '.css' }),
            Object.assign(document.createElement('script'), { src: at + '.js', onload: ready, onerror: failed }));
    });
    document.addEventListener('alpine:init', () => {
        Alpine.data('mapPicker', (config) => ({
            map: null,
            marker: null,
            lat: null,
            lng: null,
            searching: false,
            offline: false,

            init() {
                this.lat = this._num(this.$wire.get(config.latPath));
                this.lng = this._num(this.$wire.get(config.lngPath));
                window.loadLeaflet().then(() => this.build(), () => { this.offline = true; });
            },

            build() {
                const has = this.lat !== null && this.lng !== null;
                const map = L.map(this.$refs.map, {
                    zoomControl: true,
                    scrollWheelZoom: true,
                }).setView(has ? [this.lat, this.lng] : config.center, has ? 15 : config.zoom);
                map.attributionControl.setPrefix('');

                // the plot from above, and the streets where the map service has its key
                const above = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: 'Esri, Maxar, Earthstar Geographics' });
                const streets = config.tiles && L.tileLayer(document.documentElement.classList.contains('dark') ? config.tiles.dark : config.tiles.light, {
                    subdomains: 'abcd', maxZoom: 19, detectRetina: true, attribution: '© OpenStreetMap, © CARTO',
                });
                (streets || above).addTo(map);
                if (streets) L.control.layers({ Streets: streets, 'From above': above }).addTo(map);

                this.map = map;
                if (has) this._drawMarker(this.lat, this.lng);

                map.on('click', (e) => this.place(e.latlng.lat, e.latlng.lng, false));

                // Leaflet measures the container at init; sections/tabs may be
                // hidden or resize, so re-measure once it is actually laid out.
                setTimeout(() => map.invalidateSize(), 250);
                if (window.ResizeObserver) {
                    new ResizeObserver(() => map.invalidateSize()).observe(this.$refs.map);
                }
            },

            place(lat, lng, fly) {
                lat = this._round(lat);
                lng = this._round(lng);
                this._drawMarker(lat, lng);
                if (fly) this.map.setView([lat, lng], Math.max(this.map.getZoom(), 15));
                else this.map.panTo([lat, lng]);
                this._commit(lat, lng);
            },

            _drawMarker(lat, lng) {
                if (!this.marker) {
                    this.marker = L.marker([lat, lng], {
                        draggable: true,
                        icon: L.divIcon({
                            className: 'amp-pin',
                            html: '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M12 23s7-7.6 7-13A7 7 0 1 0 5 10c0 5.4 7 13 7 13z" fill="#E8B834" stroke="#111" stroke-width="1.2"/><circle cx="12" cy="10" r="2.7" fill="#111"/></svg>',
                            iconSize: [30, 30], iconAnchor: [15, 29],
                        }),
                    }).addTo(this.map);
                    this.marker.on('dragend', () => {
                        const p = this.marker.getLatLng();
                        this._commit(this._round(p.lat), this._round(p.lng));
                    });
                } else {
                    this.marker.setLatLng([lat, lng]);
                }
            },

            _commit(lat, lng) {
                this.lat = lat;
                this.lng = lng;
                this.$wire.set(config.latPath, lat, false);
                this.$wire.set(config.lngPath, lng, false);
            },

            clear() {
                this.lat = this.lng = null;
                if (this.marker) { this.map.removeLayer(this.marker); this.marker = null; }
                this.$wire.set(config.latPath, null, false);
                this.$wire.set(config.lngPath, null, false);
            },

            async search(q) {
                q = (q || '').trim();
                if (!q || this.searching) return;
                this.searching = true;
                try {
                    const url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q='
                        + encodeURIComponent(q);
                    const res = await fetch(url, { headers: { 'Accept-Language': 'en' } });
                    const hits = await res.json();
                    if (hits && hits[0]) {
                        this.place(parseFloat(hits[0].lat), parseFloat(hits[0].lon), true);
                    }
                } catch (e) { /* offline / rate-limited — silently ignore */ }
                this.searching = false;
            },

            _round(v) { return Math.round(parseFloat(v) * 1e6) / 1e6; },
            _num(v) {
                if (v === null || v === undefined || v === '') return null;
                const n = parseFloat(v);
                return Number.isFinite(n) ? n : null;
            },
        }));
    });
</script>
