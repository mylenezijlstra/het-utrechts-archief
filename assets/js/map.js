// assets/js/map.js - Leaflet.js Interactive Canal Map for HUA

class HuaCanalMap {
    constructor(containerId, onSelectCallback) {
        this.containerId = containerId;
        this.onSelectCallback = onSelectCallback;
        this.map = null;
        this.markers = {};
        this.pointsData = [];
        this.boatMarker = null;
        this.canalPolyline = null;
        this.routeCoords = [];
        this.baseLayers = {};
    }

    init(points) {
        this.pointsData = points;

        // Center on the Oudegracht between Gaardbrug and Stadhuisbrug
        this.map = L.map(this.containerId, {
            center: [52.0912, 5.1200],
            zoom: 16.5,
            minZoom: 15,
            maxZoom: 19,
            zoomControl: false
        });

        // Add zoom control at bottom-right for clean digibord look
        L.control.zoom({ position: 'bottomright' }).addTo(this.map);

        // Tile layer 1: OpenStreetMap standard tiles (100% gratis, open en GEEN API key nodig)
        const streetLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19
        }).addTo(this.map);

        // Tile layer 2: Hoge-resolutie Luchtfoto / Satelliet (Esri World Imagery, GEEN API key nodig)
        const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri, Maxar, Earthstar Geographics',
            maxZoom: 19
        });

        this.baseLayers = {
            'street': streetLayer,
            'satellite': satelliteLayer
        };

        // Canal route coordinates
        this.routeCoords = this.pointsData.map(p => [p.latitude, p.longitude]);

        // Draw canal route line (HUA teal)
        this.canalPolyline = L.polyline(this.routeCoords, {
            color: '#237870',
            weight: 6,
            opacity: 0.8,
            dashArray: '4, 8',
            lineCap: 'round'
        }).addTo(this.map);

        // Add markers for all route points
        this.pointsData.forEach(p => {
            const isBridge = p.is_bridge;
            const markerHtml = `
                <div class="hua-map-marker ${isBridge ? 'bridge-marker' : ''}" id="map-marker-${p.id}" title="${p.title_nl}">
                    ${p.code}
                </div>
            `;

            const icon = L.divIcon({
                className: 'hua-marker-wrapper',
                html: markerHtml,
                iconSize: [32, 32],
                iconAnchor: [16, 16],
                popupAnchor: [0, -18]
            });

            const marker = L.marker([p.latitude, p.longitude], { icon: icon }).addTo(this.map);

            marker.bindPopup(`
                <div style="font-family: 'Segoe UI', Arial, sans-serif; padding: 4px;">
                    <strong style="color: #237870; font-size: 14px;">${p.title_nl}</strong><br>
                    <span style="font-size: 12px; color: #555;">Tijd in video: ${this.formatTime(p.video_start_sec)}</span>
                </div>
            `);

            marker.on('click', () => {
                if (this.onSelectCallback) {
                    this.onSelectCallback(p);
                }
            });

            this.markers[p.id] = marker;
        });

        // Boot symbool voor actuele vaarpositie op de gracht (geen emoji)
        const boatHtml = `
            <div class="boat-marker" role="img" aria-label="Huidige vaarpositie">
                <svg width="32" height="32" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="16" cy="16" r="14" fill="#237870" stroke="#D92B1E" stroke-width="3" />
                    <path d="M8 20C9 23 23 23 24 20H8Z" fill="#ffffff"/>
                    <path d="M15 8V18M15 9L21 13.5H15" stroke="#FFFFFF" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
        `;
        const boatIcon = L.divIcon({
            className: 'hua-boat-wrapper',
            html: boatHtml,
            iconSize: [32, 32],
            iconAnchor: [16, 16]
        });

        if (this.routeCoords.length > 0) {
            this.boatMarker = L.marker(this.routeCoords[0], { icon: boatIcon, zIndexOffset: 1000 }).addTo(this.map);
        }
    }

    setLayer(layerKey) {
        if (!this.baseLayers[layerKey]) return;
        Object.values(this.baseLayers).forEach(layer => {
            if (this.map.hasLayer(layer)) {
                this.map.removeLayer(layer);
            }
        });
        this.baseLayers[layerKey].addTo(this.map);
    }

    highlightPoint(pointId) {
        document.querySelectorAll('.hua-map-marker').forEach(el => {
            el.classList.remove('active-marker');
        });

        const activeEl = document.getElementById(`map-marker-${pointId}`);
        if (activeEl) {
            activeEl.classList.add('active-marker');
        }

        const point = this.pointsData.find(p => p.id === pointId);
        if (point && this.map) {
            // Smoothly pan without disorienting
            this.map.panTo([point.latitude, point.longitude], { animate: true, duration: 0.8 });
        }
    }

    updateBoatProgress(currentTime, totalDuration) {
        if (!this.boatMarker || this.pointsData.length < 2) return;
        if (!totalDuration || totalDuration <= 0) totalDuration = 105;

        // Find which segment we are currently in
        let curPointIndex = 0;
        for (let i = 0; i < this.pointsData.length; i++) {
            if (currentTime >= this.pointsData[i].video_start_sec) {
                curPointIndex = i;
            }
        }

        const p1 = this.pointsData[curPointIndex];
        const p2 = this.pointsData[Math.min(curPointIndex + 1, this.pointsData.length - 1)];

        if (p1 && p2 && p1 !== p2) {
            const segDuration = Math.max(1, p2.video_start_sec - p1.video_start_sec);
            const segProgress = Math.min(1, Math.max(0, (currentTime - p1.video_start_sec) / segDuration));
            const lat = p1.latitude + (p2.latitude - p1.latitude) * segProgress;
            const lng = p1.longitude + (p2.longitude - p1.longitude) * segProgress;
            this.boatMarker.setLatLng([lat, lng]);
        } else if (p1) {
            this.boatMarker.setLatLng([p1.latitude, p1.longitude]);
        }
    }

    formatTime(sec) {
        const m = Math.floor(sec / 60);
        const s = Math.floor(sec % 60);
        return `${m}:${s < 10 ? '0' : ''}${s}`;
    }
}
