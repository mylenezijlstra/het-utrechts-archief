<?php
require_once __DIR__ . '/../includes/db.php';

$db = getDB();
$times = [
    '1'  => [0, 24],
    '1a' => [24, 46],
    '1b' => [46, 68],
    '1c' => [68, 92],
    '2'  => [92, 120],
    '2a' => [120, 142],
    '3'  => [142, 162],
    '5'  => [162, 182]
];

foreach ($times as $code => $t) {
    $stmt = $db->prepare('UPDATE route_points SET video_start_sec = ?, video_end_sec = ? WHERE code = ?');
    $stmt->execute([$t[0], $t[1], $code]);
}
echo "Updated timestamps in database successfully.\n";
