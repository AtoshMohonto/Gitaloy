<?php
/** Lets a teacher add Gitaloy to the phone's home screen. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
header('Content-Type: application/manifest+json; charset=UTF-8');
echo json_encode([
    'name' => appName(),
    'short_name' => mb_substr(appName(), 0, 12),
    'lang' => lang(),
    'start_url' => appBaseUrl() . '/modules/dashboard/index.php',
    'scope' => appBaseUrl() . '/',
    'display' => 'standalone',
    'background_color' => '#ffffff',
    'theme_color' => '#064e3b',
    'icons' => [
        ['src' => appBaseUrl() . '/assets/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => appBaseUrl() . '/assets/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
