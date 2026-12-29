<?php
/**
 * Lets people install Gitaloy as an app. Its address is manifest.json (see .htaccess):
 * tunnels such as ngrok let that name through but answer other names with a warning page.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
$base = appBaseUrl();
$icon = fn(int $size, string $purpose): array => ['src' => "$base/assets/img/icon-$size.png", 'sizes' => "{$size}x$size", 'type' => 'image/png', 'purpose' => $purpose];
header('Content-Type: application/manifest+json; charset=UTF-8');
echo json_encode([
    'id' => $base . '/',
    'name' => appName(),
    'short_name' => mb_substr(appName(), 0, 12),
    'lang' => lang(),
    'start_url' => $base . '/modules/dashboard/index.php',
    'scope' => $base . '/',
    'display' => 'standalone',
    'background_color' => '#ffffff',
    'theme_color' => '#064e3b',
    'icons' => [$icon(192, 'any'), $icon(192, 'maskable'), $icon(512, 'any'), $icon(512, 'maskable')],
    'shortcuts' => [
        ['name' => t('Attendance'), 'url' => $base . '/modules/attendance/index.php'],
        ['name' => t('Students'), 'url' => $base . '/modules/students/index.php'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
