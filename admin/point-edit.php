<?php
// admin/point-edit.php - Routepunt toevoegen of bewerken
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

requireAuth();
$db = getDB();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$isEdit = ($id > 0);
$error = '';

// Default values
$point = [
    'code' => '',
    'sort_order' => 10,
    'video_start_sec' => 0,
    'video_end_sec' => 15,
    'latitude' => 52.0912,
    'longitude' => 5.1200,
    'is_bridge' => 0,
    'is_active' => 1,
    'title_nl' => '',
    'desc_nl' => '',
    'title_en' => '',
    'desc_en' => ''
];
$mediaItems = [];

if ($isEdit) {
    $stmt = $db->prepare("SELECT * FROM route_points WHERE id = :id");
    $stmt->execute(['id' => $id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        header('Location: index.php');
        exit;
    }
    $point = array_merge($point, $existing);

    // Fetch translations
    $stmt = $db->prepare("SELECT lang_code, title, description FROM route_translations WHERE route_point_id = :id");
    $stmt->execute(['id' => $id]);
    while ($row = $stmt->fetch()) {
        if ($row['lang_code'] === 'nl') {
            $point['title_nl'] = $row['title'];
            $point['desc_nl'] = $row['description'];
        } elseif ($row['lang_code'] === 'en') {
            $point['title_en'] = $row['title'];
            $point['desc_en'] = $row['description'];
        }
    }

    // Fetch media items
    $stmt = $db->prepare("SELECT * FROM media_items WHERE route_point_id = :id ORDER BY sort_order ASC, id ASC");
    $stmt->execute(['id' => $id]);
    $mediaItems = $stmt->fetchAll();
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Ongeldige sessie of CSRF-token.';
    } else {
        $upload = $_FILES['add_photo_upload'] ?? null;
        $uploadError = is_array($upload) ? (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
        $hasUpload = $uploadError !== UPLOAD_ERR_NO_FILE;
        $selectedImage = is_string($_POST['add_photo_file'] ?? null) ? trim($_POST['add_photo_file']) : '';
        $uploadedImageName = null;
        $uploadedImageTarget = null;
        $uploadedImageMoved = false;

        if ($hasUpload && $selectedImage !== '') {
            $error = 'Kies een archieffoto uit de lijst of upload een foto vanaf je computer, niet allebei.';
        } elseif ($hasUpload && $uploadError !== UPLOAD_ERR_OK) {
            $error = in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'De foto is te groot om te uploaden.'
                : 'Het uploaden van de foto is mislukt. Probeer het opnieuw.';
        } elseif ($hasUpload) {
            $temporaryPath = is_string($upload['tmp_name'] ?? null) ? $upload['tmp_name'] : '';
            $imageInfo = $temporaryPath !== '' && is_uploaded_file($temporaryPath)
                ? @getimagesize($temporaryPath)
                : false;
            $extensionByMime = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/gif' => 'gif',
                'image/webp' => 'webp',
                'image/bmp' => 'bmp',
                'image/x-ms-bmp' => 'bmp',
                'image/avif' => 'avif'
            ];
            $mimeType = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';

            if (!isset($extensionByMime[$mimeType])) {
                $error = 'Kies een geldige foto in JPEG-, PNG-, GIF-, WebP-, BMP- of AVIF-formaat.';
            } else {
                $uploadDirectory = __DIR__ . '/../assets/images';
                if (!is_dir($uploadDirectory) || !is_writable($uploadDirectory)) {
                    $error = 'De map voor foto’s is niet beschikbaar om bestanden op te slaan.';
                } else {
                    try {
                        $uploadedImageName = bin2hex(random_bytes(16)) . '.' . $extensionByMime[$mimeType];
                        $uploadedImageTarget = $uploadDirectory . '/' . $uploadedImageName;
                    } catch (Throwable $exception) {
                        error_log('Kon geen bestandsnaam voor foto-upload maken: ' . $exception->getMessage());
                        $error = 'De foto kon niet worden voorbereid voor upload.';
                    }
                }
            }
        }

        $code = trim($_POST['code'] ?? '');
        $sortOrder = (int)($_POST['sort_order'] ?? 0);
        $startSec = (int)($_POST['video_start_sec'] ?? 0);
        $endSec = (int)($_POST['video_end_sec'] ?? 0);
        $lat = (float)($_POST['latitude'] ?? 52.0912);
        $lng = (float)($_POST['longitude'] ?? 5.1200);
        $isBridge = !empty($_POST['is_bridge']) ? 1 : 0;
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        $titleNl = trim($_POST['title_nl'] ?? '');
        $descNl = trim($_POST['desc_nl'] ?? '');
        $titleEn = trim($_POST['title_en'] ?? '') ?: $titleNl;
        $descEn = trim($_POST['desc_en'] ?? '') ?: $descNl;

        if ($error === '' && (empty($code) || empty($titleNl))) {
            $error = 'Vul minimaal een routecode (bijv. 1 of 1a) en een Nederlandse titel in.';
        }

        if ($error === '') {
            try {
                $db->beginTransaction();

                if ($isEdit) {
                    $stmt = $db->prepare("
                        UPDATE route_points
                        SET code = :code, sort_order = :sort_order, video_start_sec = :start,
                            video_end_sec = :end, latitude = :lat, longitude = :lng,
                            is_bridge = :is_bridge, is_active = :is_active
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        'code' => $code,
                        'sort_order' => $sortOrder,
                        'start' => $startSec,
                        'end' => $endSec,
                        'lat' => $lat,
                        'lng' => $lng,
                        'is_bridge' => $isBridge,
                        'is_active' => $isActive,
                        'id' => $id
                    ]);

                    // Update translations
                    $stmt = $db->prepare("DELETE FROM route_translations WHERE route_point_id = :id");
                    $stmt->execute(['id' => $id]);

                    $stmt = $db->prepare("INSERT INTO route_translations (route_point_id, lang_code, title, description) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$id, 'nl', $titleNl, $descNl]);
                    $stmt->execute([$id, 'en', $titleEn, $descEn]);
                    $pointId = $id;
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO route_points (code, sort_order, video_start_sec, video_end_sec, latitude, longitude, is_bridge, is_active)
                        VALUES (:code, :sort_order, :start, :end, :lat, :lng, :is_bridge, :is_active)
                    ");
                    $stmt->execute([
                        'code' => $code,
                        'sort_order' => $sortOrder,
                        'start' => $startSec,
                        'end' => $endSec,
                        'lat' => $lat,
                        'lng' => $lng,
                        'is_bridge' => $isBridge,
                        'is_active' => $isActive
                    ]);
                    $pointId = $db->lastInsertId();

                    $stmt = $db->prepare("INSERT INTO route_translations (route_point_id, lang_code, title, description) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$pointId, 'nl', $titleNl, $descNl]);
                    $stmt->execute([$pointId, 'en', $titleEn, $descEn]);
                }

                $captionNl = trim($_POST['add_photo_caption'] ?? '');
                if ($selectedImage !== '') {
                    $chosenFile = basename($selectedImage);
                    $photoPath = 'assets/images/' . $chosenFile;
                    if (!is_file(__DIR__ . '/../' . $photoPath)) {
                        throw new RuntimeException('De geselecteerde archieffoto bestaat niet meer.');
                    }

                    $stmt = $db->prepare("
                        INSERT INTO media_items (route_point_id, image_path, archive_url, caption_nl, caption_en, alt_text_nl, alt_text_en, sort_order)
                        VALUES (?, ?, '', ?, ?, ?, ?, 99)
                    ");
                    $stmt->execute([$pointId, $photoPath, $captionNl, $captionNl, $captionNl, $captionNl]);
                }

                if ($hasUpload) {
                    $temporaryPath = $upload['tmp_name'];
                    if (!move_uploaded_file($temporaryPath, $uploadedImageTarget)) {
                        throw new RuntimeException('Het uploadbestand kon niet worden opgeslagen.');
                    }
                    $uploadedImageMoved = true;

                    $photoPath = 'assets/images/' . $uploadedImageName;
                    $uploadCaption = pathinfo(basename((string)($upload['name'] ?? '')), PATHINFO_FILENAME);
                    $captionNl = $captionNl !== '' ? $captionNl : $uploadCaption;
                    $stmt = $db->prepare("
                        INSERT INTO media_items (route_point_id, image_path, archive_url, caption_nl, caption_en, alt_text_nl, alt_text_en, sort_order)
                        VALUES (?, ?, '', ?, ?, ?, ?, 99)
                    ");
                    $stmt->execute([$pointId, $photoPath, $captionNl, $captionNl, $captionNl, $captionNl]);
                }

                // Handle Photo Deletion if requested
                if (!empty($_POST['delete_media_id'])) {
                    $delMediaId = (int)$_POST['delete_media_id'];
                    $stmt = $db->prepare("DELETE FROM media_items WHERE id = ? AND route_point_id = ?");
                    $stmt->execute([$delMediaId, $pointId]);
                }

                if (!$db->commit()) {
                    throw new RuntimeException('De wijzigingen konden niet definitief worden opgeslagen.');
                }
                header("Location: point-edit.php?id=$pointId&msg=saved");
                exit;
            } catch (Throwable $exception) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                if ($uploadedImageMoved && is_file($uploadedImageTarget) && !unlink($uploadedImageTarget)) {
                    error_log('Kon de mislukte foto-upload niet opruimen: ' . $uploadedImageTarget);
                }
                error_log('Opslaan van routepunt of foto mislukt: ' . $exception->getMessage());
                $error = 'Het routepunt of de foto kon niet worden opgeslagen. Controleer de invoer en probeer het opnieuw.';
            }
        }
    }
}

// Available images in assets/images/
$allImages = glob(__DIR__ . '/../assets/images/*.jpg');
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isEdit ? 'Routepunt Bewerken' : 'Nieuw Routepunt' ?> – CMS Het Utrechts Archief</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <style>
        .edit-map-wrap {
            width: 100%;
            height: 340px;
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid var(--hua-border, #ddd);
            margin-top: 8px;
        }
        #edit-point-map {
            width: 100%;
            height: 100%;
        }
        .edit-marker-pin {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            font-weight: 700;
            font-size: 13px;
            background: #EE2D27;
            color: #ffffff;
            border: 3px solid #ffffff;
            box-shadow: 0 2px 10px rgba(0,0,0,0.4);
            cursor: grab;
        }
        .ref-marker-pin {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            border-radius: 50%;
            font-weight: 700;
            font-size: 11px;
            background: rgba(1, 0, 68, 0.55);
            color: #ffffff;
            border: 2px solid #ffffff;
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
            <a href="index.php" class="btn-admin btn-admin-header">
                Overzicht Routepunten
            </a>
            <a href="../index.php" target="_blank" class="btn-admin btn-admin-header">
                Bekijk Website
            </a>
            <button type="button" class="btn-admin btn-admin-header header-collapse-toggle" aria-label="Header verbergen">
                <svg class="header-chevron header-chevron-down" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5l7 7-7 7" /></svg>
            </button>
            <a href="logout.php" class="btn-delete-text">
                Uitloggen
            </a>
        </div>
    </header>
    <button type="button" class="header-show-toggle" aria-label="Header tonen" hidden>
        <svg class="header-chevron header-chevron-up" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 5l7 7-7 7" /></svg>
    </button>

    <main class="admin-container">
        
        <div class="admin-card">
            <div class="admin-card-header">
                <h2><?= $isEdit ? 'Routepunt Bewerken: ' . e($point['title_nl']) : 'Nieuw Routepunt Toevoegen' ?></h2>
                <a href="index.php" class="btn-admin btn-admin-secondary">
                    Terug naar lijst
                </a>
            </div>

            <?php if (isset($_GET['msg']) && $_GET['msg'] === 'saved'): ?>
                <div class="alert alert-success">
                    De wijzigingen zijn succesvol opgeslagen!
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" action="point-edit.php<?= $isEdit ? '?id=' . $id : '' ?>">
                <input type="hidden" name="csrf_token" value="<?= e(getCsrfToken()) ?>">

                <div class="form-grid">
                    
                    <!-- Basis Gegevens -->
                    <div class="form-group">
                        <label for="code">Locatiecode (bijv. 1, 1a, 2, 3)</label>
                        <input type="text" id="code" name="code" class="form-control" value="<?= e($point['code']) ?>" required placeholder="Bijv. 1 of 1a">
                    </div>

                    <div class="form-group">
                        <label for="sort_order">Volgorde (oplopend getal)</label>
                        <input type="number" id="sort_order" name="sort_order" class="form-control" value="<?= (int)$point['sort_order'] ?>">
                    </div>

                    <!-- Titels -->
                    <div class="form-group">
                        <label for="title_nl">Titel Nederlands (verplicht)</label>
                        <input type="text" id="title_nl" name="title_nl" class="form-control" value="<?= e($point['title_nl']) ?>" required placeholder="Bijv. 2. Maartensbrug">
                    </div>

                    <div class="form-group">
                        <label for="title_en">Titel Engels (optioneel)</label>
                        <input type="text" id="title_en" name="title_en" class="form-control" value="<?= e($point['title_en']) ?>" placeholder="Bijv. 2. Maartensbrug">
                    </div>

                    <!-- Beschrijvingen -->
                    <div class="form-group form-full">
                        <label for="desc_nl">Historische Toelichting (Nederlands)</label>
                        <textarea id="desc_nl" name="desc_nl" class="form-control" rows="4"><?= e($point['desc_nl']) ?></textarea>
                    </div>

                    <div class="form-group form-full">
                        <label for="desc_en">Historische Toelichting (Engels)</label>
                        <textarea id="desc_en" name="desc_en" class="form-control" rows="3"><?= e($point['desc_en']) ?></textarea>
                    </div>

                    <!-- Videotijd -->
                    <div class="form-group">
                        <label for="video_start_sec">Video Starttijd (seconden)</label>
                        <input type="number" id="video_start_sec" name="video_start_sec" class="form-control" value="<?= (int)$point['video_start_sec'] ?>">
                        <small style="color: #666;">Sec: <?= (int)$point['video_start_sec'] ?> (<?= sprintf('%02d:%02d', floor($point['video_start_sec']/60), $point['video_start_sec']%60) ?>)</small>
                    </div>

                    <div class="form-group">
                        <label for="video_end_sec">Video Eindtijd (seconden)</label>
                        <input type="number" id="video_end_sec" name="video_end_sec" class="form-control" value="<?= (int)$point['video_end_sec'] ?>">
                        <small style="color: #666;">Sec: <?= (int)$point['video_end_sec'] ?> (<?= sprintf('%02d:%02d', floor($point['video_end_sec']/60), $point['video_end_sec']%60) ?>)</small>
                    </div>

                    <!-- Coördinaten -->
                    <div class="form-group">
                        <label for="latitude">Breedtegraad (Latitude)</label>
                        <input type="text" id="latitude" name="latitude" class="form-control" value="<?= (float)$point['latitude'] ?>">
                    </div>

                    <div class="form-group">
                        <label for="longitude">Lengtegraad (Longitude)</label>
                        <input type="text" id="longitude" name="longitude" class="form-control" value="<?= (float)$point['longitude'] ?>">
                    </div>

                    <div class="form-group form-full">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px;">
                            <label style="margin-bottom: 0;">Locatie op de kaart (sleep de rode markering naar de juiste plek)</label>
                            <div style="display: flex; gap: 6px;">
                                <button type="button" class="btn-admin btn-admin-primary edit-layer-btn" data-layer="street" style="padding: 4px 10px; font-size: 0.8rem;">Kaart</button>
                                <button type="button" class="btn-admin btn-admin-secondary edit-layer-btn" data-layer="satellite" style="padding: 4px 10px; font-size: 0.8rem;">Luchtfoto</button>
                            </div>
                        </div>
                        <div class="edit-map-wrap">
                            <div id="edit-point-map"></div>
                        </div>
                    </div>

                    <!-- Checkboxes -->
                    <div class="form-group" style="flex-direction: row; align-items: center; gap: 10px; margin-top: 10px;">
                        <input type="checkbox" id="is_bridge" name="is_bridge" value="1" <?= $point['is_bridge'] ? 'checked' : '' ?> style="width: 20px; height: 20px;">
                        <label for="is_bridge" style="cursor: pointer;">Dit punt is een historische brug (krijgt gouden marker en brugbadge)</label>
                    </div>

                    <div class="form-group" style="flex-direction: row; align-items: center; gap: 10px; margin-top: 10px;">
                        <input type="checkbox" id="is_active" name="is_active" value="1" <?= $point['is_active'] ? 'checked' : '' ?> style="width: 20px; height: 20px;">
                        <label for="is_active" style="cursor: pointer;">Zichtbaar in bezoekersapplicatie (Actief)</label>
                    </div>

                </div>

                <!-- Gekoppelde Archief Foto's -->
                <div style="margin-top: 32px; border-top: 2px solid var(--hua-border); padding-top: 24px;">
                    <?php if ($isEdit): ?>
                        <h3 style="color: var(--hua-purple); margin-bottom: 14px;">Gekoppelde Archiefbeelden (<?= count($mediaItems) ?>)</h3>

                        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; margin-bottom: 24px;">
                            <?php foreach ($mediaItems as $item): ?>
                                <div style="border: 1px solid var(--hua-border); border-radius: var(--hua-radius); overflow: hidden; background: #fafafa; display: flex; flex-direction: column;">
                                    <div style="height: 150px; background: #000; overflow: hidden;">
                                        <img src="../<?= e($item['image_path']) ?>" alt="<?= e($item['alt_text_nl']) ?>" style="width: 100%; height: 100%; object-fit: cover;">
                                    </div>
                                    <div style="padding: 12px; font-size: 0.85rem; flex: 1;">
                                        <strong><?= e($item['caption_nl'] ?: basename($item['image_path'])) ?></strong><br>
                                        <span style="color: #666; font-size: 0.8rem;">Alt: <?= e($item['alt_text_nl']) ?></span><br>
                                        <?php if ($item['archive_url']): ?>
                                            <a href="<?= e($item['archive_url']) ?>" target="_blank" rel="noopener" style="color: var(--hua-purple); font-size: 0.78rem;">Bekijk in HUA Beeldbank</a>
                                        <?php endif; ?>
                                    </div>
                                    <div style="padding: 8px 12px; background: #f9fafb; border-top: 1px solid #e5e7eb; text-align: right;">
                                        <button type="submit" name="delete_media_id" value="<?= (int)$item['id'] ?>" class="btn-delete-text" onclick="return confirm('Afbeelding ontkoppelen van dit routepunt?');">
                                            Verwijder foto
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Foto Toevoegen -->
                    <div style="background: #f7f6f2; border: 1px dashed var(--hua-gold); border-radius: var(--hua-radius); padding: 18px;">
                        <h4 style="color: var(--hua-purple); margin-bottom: 10px;">Extra Archieffoto Koppelen</h4>
                        <p style="margin-bottom: 12px;">Kies een bestaande HUA-foto of selecteer een eigen foto vanaf je computer.</p>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="add_photo_file">Kies een bestaande HUA-archieffoto</label>
                                <select id="add_photo_file" name="add_photo_file" class="form-control">
                                    <option value="">-- Selecteer afbeelding --</option>
                                    <?php foreach ($allImages as $imgPath): ?>
                                        <?php $fn = basename($imgPath); ?>
                                        <option value="<?= e($fn) ?>"><?= e($fn) ?> (<?= round(filesize($imgPath)/1024) ?> KB)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="add_photo_upload">Kies een foto vanaf je computer</label>
                                <input type="file" id="add_photo_upload" name="add_photo_upload" class="form-control" accept="image/*">
                                <small>Ondersteunde formaten: JPEG, PNG, GIF, WebP, BMP en AVIF.</small>
                            </div>
                            <div class="form-group">
                                <label>Onderschrift (Nederlands)</label>
                                <input type="text" name="add_photo_caption" class="form-control" placeholder="Bijv. Gezicht op de Maartensbrug met Dom">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-actions">
                    <a href="index.php" class="btn-admin btn-admin-secondary">Annuleren</a>
                    <button type="submit" class="btn-admin btn-admin-primary">
                        Wijzigingen Opslaan
                    </button>
                    </button>
                </div>
            </form>
        </div>

    </main>

    <?php
    $otherStmt = $db->prepare("SELECT id, code, latitude, longitude FROM route_points WHERE id != :id ORDER BY sort_order ASC");
    $otherStmt->execute(['id' => $id]);
    $otherPoints = $otherStmt->fetchAll();
    ?>
    <script src="../assets/js/menu.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const latInput = document.getElementById('latitude');
        const lngInput = document.getElementById('longitude');
        const startLat = parseFloat(latInput.value) || 52.0912;
        const startLng = parseFloat(lngInput.value) || 5.1200;

        const map = L.map('edit-point-map', {
            center: [startLat, startLng],
            zoom: 17,
            minZoom: 14,
            maxZoom: 19
        });

        const streetLayer = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19
        }).addTo(map);

        const satelliteLayer = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
            attribution: 'Tiles &copy; Esri',
            maxZoom: 19
        });

        document.querySelectorAll('.edit-layer-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.edit-layer-btn').forEach(b => {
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

        const otherPoints = <?= json_encode($otherPoints) ?>;
        otherPoints.forEach(p => {
            L.marker([parseFloat(p.latitude), parseFloat(p.longitude)], {
                icon: L.divIcon({
                    className: '',
                    html: `<div class="ref-marker-pin">${p.code}</div>`,
                    iconSize: [24, 24],
                    iconAnchor: [12, 12]
                }),
                interactive: false
            }).addTo(map);
        });

        const codeLabel = <?= json_encode($point['code'] ?: '+') ?>;
        const marker = L.marker([startLat, startLng], {
            draggable: true,
            zIndexOffset: 500,
            icon: L.divIcon({
                className: '',
                html: `<div class="edit-marker-pin">${codeLabel}</div>`,
                iconSize: [34, 34],
                iconAnchor: [17, 17]
            })
        }).addTo(map);

        marker.on('drag', (e) => {
            const pos = e.target.getLatLng();
            latInput.value = pos.lat.toFixed(6);
            lngInput.value = pos.lng.toFixed(6);
        });

        const syncMarkerFromInputs = () => {
            const lat = parseFloat(latInput.value);
            const lng = parseFloat(lngInput.value);
            if (!isNaN(lat) && !isNaN(lng)) {
                marker.setLatLng([lat, lng]);
                map.panTo([lat, lng]);
            }
        };
        latInput.addEventListener('change', syncMarkerFromInputs);
        lngInput.addEventListener('change', syncMarkerFromInputs);
    });
    </script>

</body>
</html>
