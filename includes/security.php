<?php

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(self), camera=(), microphone=()');
header("Content-Security-Policy: object-src 'none'; base-uri 'self'; frame-ancestors 'none'");

$https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
$isHttps = ($https !== '' && $https !== 'off' && $https !== '0')
    || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

if (isset($_SESSION['user'])) {
    header('Cache-Control: no-store, private');
}
