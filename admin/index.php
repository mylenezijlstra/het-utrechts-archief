<?php
// Dit bestand verzorgt het CMS-dashboard voor routepunten.

// Laad database, hulpfuncties en authenticatie.
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

requireAuth();
$user = getCurrentUser();
$db = getDB();

// Haal alle routepunten op met de Nederlandse titel en het aantal archieffoto's.
$stmt = $db->query("
    SELECT 
        p.id, p.code, p.sort_order, p.video_start_sec, p.video_end_sec, 
        p.latitude, p.longitude, p.is_bridge, p.is_active,
        t.title AS title_nl,
        COUNT(m.id) AS media_count
    FROM route_points p
    LEFT JOIN route_translations t ON t.route_point_id = p.id AND t.lang_code = 'nl'
    LEFT JOIN media_items m ON m.route_point_id = p.id
    GROUP BY p.id
    ORDER BY p.sort_order ASC, p.video_start_sec ASC
");
$points = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CMS Dashboard – Het Utrechts Archief</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .cms-map-wrap {
            position: relative;
            width: 100%;
            height: 460px;
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid var(--hua-border, #ddd);
            margin-top: 12px;
        }
        #cms-route-map {
            width: 100%;
            height: 100%;
            z-index: 1;
        }
        .cms-map-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 8px;
        }
        .cms-map-status {
            font-size: 0.9rem;
            padding: 8px 12px;
            border-radius: 6px;
            background: #f4f4f8;
            color: #010044;
            border: 1px solid #d9d9e6;
        }
        .cms-map-status.saved {
            background: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        .cms-map-status.error {
            background: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }
        .cms-marker-pin {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            font-weight: 700;
            font-size: 13px;
            border: 3px solid #ffffff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.35);
            cursor: grab;
        }
        .cms-marker-pin:active {
            cursor: grabbing;
        }
        .cms-marker-bridge {
            background: #1f2937;
            color: #ffffff;
        }
        .cms-marker-wharf {
            background: #4b5563;
            color: #ffffff;
        }
    </style>
</head>
<body>

    <header class="admin-header">
        <a href="index.php" class="admin-brand">
            <?= renderHuaLogoSvg('white') ?>
            <span style="font-size: 1.1rem; font-weight: bold; margin-left: 8px;">CMS Beheersysteem</span>
        </a>

        <button type="button" class="admin-menu-toggle menu-toggle" aria-controls="admin-menu" aria-expanded="false" aria-label="Menu openen">
            <span class="admin-menu-icon" aria-hidden="true"></span>
        </button>

        <div class="admin-nav" id="admin-menu">
            <span style="color: #555555; font-size: 0.9rem;">
                Ingelogd als: <strong><?= e($user['username']) ?></strong>
            </span>
            <a href="settings.php" class="btn-admin btn-admin-header">
                Teksten &amp; Colofon
            </a>
            <a href="../index.php" target="_blank" class="btn-admin btn-admin-header">
                Bekijk Website
            </a>
            <button type="button" class="btn-admin btn-admin-header header-collapse-toggle" aria-label="Header verbergen" title="Header verbergen">
                <svg class="header-chevron header-chevron-down" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5l7 7-7 7" /></svg>
                <span>Header verbergen</span>
            </button>
            <a href="logout.php" class="btn-delete-text">
                Uitloggen
            </a>
        </div>
    </header>
    <button type="button" class="header-show-toggle" aria-label="Header tonen" title="Header tonen" hidden>
        <svg class="header-chevron header-chevron-up" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5l7 7-7 7" /></svg>
        <span>Header tonen</span>
    </button>

    <main class="admin-container">
        
        <div class="admin-card">
            <div class="admin-card-header">
                <div>
                    <h2>Routepunten Oudegracht Beheren</h2>
                    <p style="color: #666; font-size: 0.9rem; margin-top: 4px;">
                        Beheer de historische locaties, tijdscodes in de 1929-film, coördinaten en gekoppelde archieffoto's.
                    </p>
                </div>
                <a href="point-edit.php" class="btn-admin btn-admin-primary">
                    Nieuw Routepunt Toevoegen
                </a>
            </div>

            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'saved'): ?>
                <div class="alert alert-success">
                    Routepunt succesvol opgeslagen! De wijzigingen zijn direct zichtbaar in de webapplicatie.
                </div>
            <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
                <div class="alert alert-success">
                    Routepunt succesvol verwijderd.
                </div>
            <?php endif; ?>

            <div class="admin-table-wrap">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th style="width: 60px;">Code</th>
                        <th>Titel (NL)</th>
                        <th>Type</th>
                        <th>Videotijd</th>
                        <th>Coördinaten</th>
                        <th>Foto's</th>
                        <th>Status</th>
                        <th style="width: 180px; text-align: right;">Acties</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($points)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; color: #888; padding: 24px;">
                                Geen routepunten gevonden. Klik op "Nieuw Routepunt Toevoegen" om te beginnen.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($points as $pt): ?>
                            <tr>
                                <td><strong><?= e($pt['code']) ?></strong></td>
                                <td>
                                    <strong><?= e($pt['title_nl'] ?: 'Zonder titel') ?></strong>
                                </td>
                                <td>
                                    <?php if ($pt['is_bridge']): ?>
                                        <span class="badge-tag badge-bridge">Brug</span>
                                    <?php else: ?>
                                        <span class="badge-tag badge-wharf">Werf / Handel</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <code><?= sprintf('%02d:%02d', floor($pt['video_start_sec']/60), $pt['video_start_sec']%60) ?> - <?= sprintf('%02d:%02d', floor($pt['video_end_sec']/60), $pt['video_end_sec']%60) ?></code>
                                </td>
                                <td id="coords-cell-<?= (int)$pt['id'] ?>" style="font-size: 0.85rem; color: #666;">
                                    <?= round($pt['latitude'], 5) ?>, <?= round($pt['longitude'], 5) ?>
                                </td>
                                <td>
                                    <strong><?= (int)$pt['media_count'] ?></strong> archieffoto('s)
                                </td>
                                <td>
                                    <?php if ($pt['is_active']): ?>
                                        <span style="color: #374151; font-weight: 600;">Actief</span>
                                    <?php else: ?>
                                        <span style="color: #9ca3af;">Inactief</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    <a href="point-edit.php?id=<?= (int)$pt['id'] ?>" class="btn-action-text">
                                        Bewerken
                                    </a>
                                    <span style="color: #d1d5db; margin: 0 4px;">|</span>
                                    <a href="point-delete.php?id=<?= (int)$pt['id'] ?>&token=<?= e(getCsrfToken()) ?>" class="btn-delete-text" onclick="return confirm('Weet u zeker dat u dit routepunt wilt verwijderen?');">
                                        Verwijderen
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>

        <div class="admin-card" style="margin-top: 24px;">
            <div class="admin-card-header">
                <div>
                    <h2>Kaartlocaties Aanpassen (Sleep de Punten)</h2>
                    <p style="color: #666; font-size: 0.9rem; margin-top: 4px;">
                        Sleep een markering op de kaart naar de juiste plek langs de Oudegracht. De nieuwe coördinaten worden direct opgeslagen.
                    </p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="btn-admin btn-admin-primary cms-layer-btn" data-layer="street">Kaart</button>
                    <button type="button" class="btn-admin btn-admin-secondary cms-layer-btn" data-layer="satellite">Luchtfoto</button>
                </div>
            </div>

            <div class="cms-map-toolbar">
                <div id="cms-map-status" class="cms-map-status">
                    Sleep een punt op de kaart om de locatie aan te passen.
                </div>
            </div>

            <div class="cms-map-wrap">
                <div id="cms-route-map"></div>
            </div>
        </div>

    </main>

    <script src="../assets/js/menu.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        // Maak een JavaScript-versie van alle routepunten voor de kaart.
        const points = <?= json_encode(array_map(function($pt) {
            return [
                'id' => (int)$pt['id'],
                'code' => $pt['code'],
                'title' => $pt['title_nl'] ?: $pt['code'],
                'latitude' => (float)$pt['latitude'],
                'longitude' => (float)$pt['longitude'],
                'is_bridge' => (bool)$pt['is_bridge'],
            ];
        }, $points), JSON_UNESCAPED_UNICODE) ?>;

        const csrfToken = <?= json_encode(getCsrfToken()) ?>;
        const statusEl = document.getElementById('cms-map-status');

        // Centreer de kaart rond de Oudegracht en beperk het zoombereik.
        const map = L.map('cms-route-map', {
            center: [52.0912, 5.1200],
            zoom: 16.5,
            minZoom: 14,
            maxZoom: 19
        });

        // Voeg de normale kaartlaag toe.
        const streetLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(map);

        // Voeg de satellietkaartlaag toe, maar toon deze pas na selectie.
        const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri',
            maxZoom: 19
        });

        // Wissel tussen de kaart- en luchtfotolaag.
        document.querySelectorAll('.cms-layer-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.cms-layer-btn').forEach(b => {
                    b.classList.remove('btn-admin-primary');
                    b.classList.add('btn-admin-secondary');
                });
                btn.classList.remove('btn-admin-secondary');
                btn.classList.add('btn-admin-primary');

                if (btn.dataset.layer === 'satellite') {
                    map.removeLayer(streetLayer);
                    map.addLayer(satelliteLayer);
                } else {
                    map.removeLayer(satelliteLayer);
                    map.addLayer(streetLayer);
                }
            });
        });

        // Teken een lijn tussen alle routepunten.
        const polyline = L.polyline(
            points.map(p => [p.latitude, p.longitude]),
            { color: '#237870', weight: 5, opacity: 0.8, dashArray: '4, 8' }
        ).addTo(map);

        const markers = [];

        // Voeg voor elk routepunt een versleepbare kaartmarkering toe.
        points.forEach((pt, idx) => {
            const icon = L.divIcon({
                className: '',
                html: `<div class="cms-marker-pin ${pt.is_bridge ? 'cms-marker-bridge' : 'cms-marker-wharf'}">${pt.code}</div>`,
                iconSize: [32, 32],
                iconAnchor: [16, 16]
            });

            const marker = L.marker([pt.latitude, pt.longitude], {
                icon: icon,
                draggable: true
            }).addTo(map);

            marker.bindTooltip(`${pt.code}. ${pt.title}`, { direction: 'top', offset: [0, -14] });

            // Werk tijdens het slepen meteen de positie van de lijn bij.
            marker.on('drag', (e) => {
                const pos = e.target.getLatLng();
                points[idx].latitude = pos.lat;
                points[idx].longitude = pos.lng;
                polyline.setLatLngs(points.map(p => [p.latitude, p.longitude]));
            });

            // Sla de nieuwe coördinaten na het loslaten op.
            marker.on('dragend', async (e) => {
                const pos = e.target.getLatLng();
                const lat = Number(pos.lat.toFixed(6));
                const lng = Number(pos.lng.toFixed(6));

                statusEl.className = 'cms-map-status';
                statusEl.textContent = `Opslaan van punt ${pt.code} (${pt.title})...`;

                try {
                    const resp = await fetch('update-coords.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            id: pt.id,
                            latitude: lat,
                            longitude: lng,
                            csrf_token: csrfToken
                        })
                    });
                    const data = await resp.json();
                    if (data.status === 'success') {
                        statusEl.className = 'cms-map-status saved';
                        statusEl.textContent = `Opgeslagen: punt ${pt.code} (${pt.title}) staat nu op ${lat.toFixed(5)}, ${lng.toFixed(5)}.`;
                        const cell = document.getElementById(`coords-cell-${pt.id}`);
                        if (cell) {
                            cell.textContent = `${lat.toFixed(5)}, ${lng.toFixed(5)}`;
                        }
                    } else {
                        throw new Error(data.message || 'Onbekende fout');
                    }
                } catch (err) {
                    statusEl.className = 'cms-map-status error';
                    statusEl.textContent = `Fout bij opslaan van punt ${pt.code}: ${err.message}`;
                }
            });

            markers.push(marker);
        });

        if (points.length > 0) {
            const group = L.featureGroup(markers);
            map.fitBounds(group.getBounds().pad(0.2));
        }
    });
    </script>

</body>
</html>
