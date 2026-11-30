<?php
// admin/update-coords.php - AJAX endpoint to save dragged marker coordinates from CMS map
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

if (!isLoggedIn()) {
    jsonResponse(['status' => 'error', 'message' => 'Niet ingelogd.'], 401);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['status' => 'error', 'message' => 'Ongeldige methode.'], 405);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    jsonResponse(['status' => 'error', 'message' => 'Ongeldige JSON data.'], 400);
}

if (!verifyCsrfToken($input['csrf_token'] ?? '')) {
    jsonResponse(['status' => 'error', 'message' => 'Ongeldige CSRF-token.'], 403);
}

$id = isset($input['id']) ? (int)$input['id'] : 0;
$lat = isset($input['latitude']) ? (float)$input['latitude'] : null;
$lng = isset($input['longitude']) ? (float)$input['longitude'] : null;

if ($id <= 0 || $lat === null || $lng === null || !is_finite($lat) || !is_finite($lng)) {
    jsonResponse(['status' => 'error', 'message' => 'Ongeldige coördinaten of punt-ID.'], 400);
}

try {
    $db = getDB();
    $stmt = $db->prepare("UPDATE route_points SET latitude = :lat, longitude = :lng WHERE id = :id");
    $stmt->execute([
        'lat' => $lat,
        'lng' => $lng,
        'id' => $id
    ]);

    jsonResponse([
        'status' => 'success',
        'id' => $id,
        'latitude' => $lat,
        'longitude' => $lng
    ]);
} catch (Exception $e) {
    jsonResponse(['status' => 'error', 'message' => $e->getMessage()], 500);
}
