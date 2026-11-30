<?php
// video.php - High-performance HTML5 Video Streaming with HTTP 206 Partial Content (Range Requests)
// Enables instant scrubbing and seeking in HTML5 video across all browsers and web servers.

$videoPath = __DIR__ . '/assets/videos/videowebsite.mp4';

if (!file_exists($videoPath)) {
    http_response_code(404);
    echo "Video file not found.";
    exit;
}

$fileSize = filesize($videoPath);
$fileHandle = fopen($videoPath, 'rb');

$start = 0;
$end = $fileSize - 1;

header("Content-Type: video/mp4");
header("Accept-Ranges: bytes");

if (isset($_SERVER['HTTP_RANGE'])) {
    $range = $_SERVER['HTTP_RANGE'];
    // Range format: "bytes=START-END"
    if (preg_match('/bytes=\s*(\d+)-(\d*)/i', $range, $matches)) {
        $start = (int)$matches[1];
        if (!empty($matches[2])) {
            $end = (int)$matches[2];
        }
    }

    if ($start > $end || $start >= $fileSize || $end >= $fileSize) {
        http_response_code(416); // Requested Range Not Satisfiable
        header("Content-Range: bytes */$fileSize");
        exit;
    }

    http_response_code(206); // Partial Content
    header("Content-Range: bytes $start-$end/$fileSize");
    $length = $end - $start + 1;
    header("Content-Length: " . $length);
} else {
    header("Content-Length: " . $fileSize);
}

fseek($fileHandle, $start);

$buffer = 1024 * 64; // 64KB buffer chunks
while (!feof($fileHandle) && ($pos = ftell($fileHandle)) <= $end) {
    if ($pos + $buffer > $end) {
        $buffer = $end - $pos + 1;
    }
    echo fread($fileHandle, $buffer);
    flush();
}

fclose($fileHandle);
exit;
