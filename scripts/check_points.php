<?php
chdir(dirname(__DIR__));
require_once 'includes/db.php';
$db = getDB();
$rows = $db->query('SELECT id, code, video_start_sec, video_end_sec FROM route_points ORDER BY sort_order')->fetchAll(PDO::FETCH_ASSOC);
foreach($rows as $r) {
    echo $r['id'].'|'.$r['code'].'|start='.$r['video_start_sec'].' end='.$r['video_end_sec'].PHP_EOL;
}
