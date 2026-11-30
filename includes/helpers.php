<?php
// includes/helpers.php - Helper functions for security, JSON, and templating

function e($string) {
    return htmlspecialchars((string)$string, ENT_QUOTES, 'UTF-8');
}

function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function getCsrfToken() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken($token) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

function renderHuaLogoSvg($variant = 'square') {
    // Renders the HUA square red logo matching https://hetutrechtsarchief.nl/
    $isOutline = ($variant === 'white' || $variant === 'diapositief');
    $bg = $isOutline ? '#D92B1E' : '#D92B1E';

    return <<<SVG
<svg class="hua-brand-logo hua-logo-{$variant}" viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Logo Het Utrechts Archief">
    <rect width="120" height="120" fill="{$bg}"/>
    <g fill="#ffffff" font-family="Arial, 'Helvetica Neue', Helvetica, sans-serif" font-weight="700" font-style="italic">
        <text x="10" y="27" font-size="16" letter-spacing="1">HET</text>
        <text x="48" y="27" font-size="15" font-weight="400" letter-spacing="1.2">/////////</text>
        <text x="10" y="48" font-size="16" letter-spacing="1">UTRECHTS</text>
        <text x="10" y="69" font-size="16" letter-spacing="1">ARCHIEF</text>
        <text x="92" y="69" font-size="15" font-weight="400" letter-spacing="1">//</text>
        <text x="10" y="90" font-size="15" font-weight="400" letter-spacing="1.4">/////////////</text>
        <text x="10" y="108" font-size="15" font-weight="400" letter-spacing="1.4">/////////////</text>
    </g>
</svg>
SVG;
}

function renderDiagonalDivider() {
    return '<div class="hua-diagonal-strip" aria-hidden="true"></div>';
}
