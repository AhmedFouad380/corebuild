<div
    x-data="mapPicker({
        lat: $wire.entangle('data.latitude'),
        lng: $wire.entangle('data.longitude'),
        address: $wire.entangle('data.location_address')
    })"
    x-init="initMap()"
    wire:ignore
    class="w-full space-y-3"
    style="direction: rtl; font-family: Cairo, Tajawal, sans-serif;"
>
    <!-- Map Controls & Search Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 p-3 bg-slate-900 border border-slate-800 rounded-xl">
        <div class="flex items-center gap-2 flex-1 min-w-[240px]">
            <input
                type="text"
                x-model="searchQuery"
                @keydown.enter.prevent="searchLocation()"
                placeholder="ابحث عن مدينة، حي، شارع (مثال: التجمع الخامس، زايد، المعادي...)"
                class="w-full px-3 py-2 text-xs bg-slate-800 text-white placeholder-slate-400 border border-slate-700 rounded-lg focus:outline-none focus:border-amber-500 transition"
            />
            <button
                type="button"
                @click="searchLocation()"
                class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-bold rounded-lg shadow transition flex items-center gap-1.5 whitespace-nowrap"
            >
                <span x-show="!searching">🔍 بحث</span>
                <span x-show="searching">جاري البحث...</span>
            </button>
        </div>

        <div class="flex items-center gap-2">
            <button
                type="button"
                @click="getCurrentLocation()"
                class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-emerald-400 border border-slate-700 text-xs font-semibold rounded-lg transition flex items-center gap-1.5"
                title="تحديد موقعي الحالي عبر GPS"
            >
                <span>📍 موقعي الحالي</span>
            </button>

            <a
                x-show="lat && lng"
                :href="'https://www.google.com/maps?q=' + lat + ',' + lng"
                target="_blank"
                class="px-3 py-2 bg-blue-500/10 hover:bg-blue-500/20 text-blue-400 border border-blue-500/30 text-xs font-semibold rounded-lg transition flex items-center gap-1.5"
            >
                <span>🗺️ خرائط Google</span>
                <span>↗</span>
            </a>
        </div>
    </div>

    <!-- Map Canvas Container -->
    <div class="relative w-full rounded-2xl overflow-hidden border border-slate-800 shadow-xl bg-slate-950">
        <div :id="mapId" class="w-full h-[380px] z-10"></div>

        <!-- Coordinates Overlay Badge -->
        <div class="absolute bottom-3 right-3 z-20 bg-slate-900/90 backdrop-blur-md border border-slate-700 px-3 py-1.5 rounded-lg text-[11px] text-slate-300 font-mono shadow-lg flex items-center gap-2">
            <span class="text-amber-400 font-bold">📍 الإحداثيات:</span>
            <span x-text="lat ? Number(lat).toFixed(6) : '30.044420'"></span>,
            <span x-text="lng ? Number(lng).toFixed(6) : '31.235712'"></span>
        </div>
    </div>

    <div class="text-[11px] text-slate-400 flex items-center gap-1">
        <span>💡</span>
        <span>انقر على أي مكان بالخريطة أو اسحب المؤشر لتحديد موقع المشروع، وسيتم تحديث الإحداثيات تلقائياً.</span>
    </div>

    <!-- Leaflet Assets -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>

    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('mapPicker', ({ lat, lng, address }) => ({
                lat: lat,
                lng: lng,
                address: address,
                map: null,
                marker: null,
                mapId: 'map_' + Math.random().toString(36).substring(2, 9),
                searchQuery: '',
                searching: false,

                initMap() {
                    this.$nextTick(() => {
                        const defaultLat = this.lat ? parseFloat(this.lat) : 30.044420; // Default Cairo
                        const defaultLng = this.lng ? parseFloat(this.lng) : 31.235712;
                        const defaultZoom = (this.lat && this.lng) ? 15 : 11;

                        if (typeof L === 'undefined') {
                            setTimeout(() => this.initMap(), 200);
                            return;
                        }

                        const container = document.getElementById(this.mapId);
                        if (!container) return;

                        this.map = L.map(this.mapId, {
                            center: [defaultLat, defaultLng],
                            zoom: defaultZoom,
                            scrollWheelZoom: true
                        });

                        // Standard OpenStreetMap Tiles
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                            maxZoom: 19,
                            attribution: '© OpenStreetMap'
                        }).addTo(this.map);

                        // Custom Marker Icon
                        const customIcon = L.icon({
                            iconUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon.png',
                            iconRetinaUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-icon-2x.png',
                            shadowUrl: 'https://unpkg.com/leaflet@1.9.4/dist/images/marker-shadow.png',
                            iconSize: [25, 41],
                            iconAnchor: [12, 41],
                            popupAnchor: [1, -34],
                            shadowSize: [41, 41]
                        });

                        this.marker = L.marker([defaultLat, defaultLng], {
                            draggable: true,
                            icon: customIcon
                        }).addTo(this.map);

                        this.marker.bindPopup("<b>موقع المشروع</b><br>اسحب لتعديل المكان بدقة").openPopup();

                        // Marker Drag Event
                        this.marker.on('dragend', (event) => {
                            const position = event.target.getLatLng();
                            this.updateCoordinates(position.lat, position.lng);
                        });

                        // Map Click Event
                        this.map.on('click', (event) => {
                            const { lat, lng } = event.latlng;
                            this.marker.setLatLng([lat, lng]);
                            this.updateCoordinates(lat, lng);
                        });

                        setTimeout(() => {
                            this.map.invalidateSize();
                        }, 400);
                    });
                },

                updateCoordinates(newLat, newLng) {
                    this.lat = newLat;
                    this.lng = newLng;
                    this.reverseGeocode(newLat, newLng);
                },

                reverseGeocode(latitude, longitude) {
                    fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${latitude}&lon=${longitude}&accept-language=ar`)
                        .then(res => res.json())
                        .then(data => {
                            if (data && data.display_name) {
                                if (!this.address || this.address.trim() === '') {
                                    this.address = data.display_name;
                                }
                                this.marker.bindPopup(`<b>موقع المشروع</b><br>${data.display_name}`).openPopup();
                            }
                        })
                        .catch(() => {});
                },

                searchLocation() {
                    if (!this.searchQuery || this.searchQuery.trim() === '') return;
                    this.searching = true;

                    fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(this.searchQuery)}&accept-language=ar&limit=1`)
                        .then(res => res.json())
                        .then(data => {
                            this.searching = false;
                            if (data && data.length > 0) {
                                const result = data[0];
                                const newLat = parseFloat(result.lat);
                                const newLng = parseFloat(result.lon);

                                this.map.setView([newLat, newLng], 15);
                                this.marker.setLatLng([newLat, newLng]);
                                this.updateCoordinates(newLat, newLng);
                                this.address = result.display_name;
                            } else {
                                alert('لم يتم العثور على نتائج للعنوان المطلوب، يرجى تجربة اسم منطقة أو مدينة أخرى.');
                            }
                        })
                        .catch(() => {
                            this.searching = false;
                        });
                },

                getCurrentLocation() {
                    if (navigator.geolocation) {
                        navigator.geolocation.getCurrentPosition(
                            (position) => {
                                const userLat = position.coords.latitude;
                                const userLng = position.coords.longitude;
                                this.map.setView([userLat, userLng], 16);
                                this.marker.setLatLng([userLat, userLng]);
                                this.updateCoordinates(userLat, userLng);
                            },
                            () => {
                                alert('تعذر الوصول إلى الموقع الجغرافي الحالي. يرجى التأكد من السماح بصلاحية الموقع في المتصفح.');
                            }
                        );
                    } else {
                        alert('متصفحك لا يدعم تحديد الموقع الجغرافي.');
                    }
                }
            }));
        });
    </script>
</div>
