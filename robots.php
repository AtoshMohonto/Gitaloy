<?php
/** Served as /robots.txt so that the sitemap address follows the real domain. */
require_once __DIR__ . '/includes/auth.php';
header_remove('Set-Cookie');
header('Content-Type: text/plain; charset=UTF-8');
$base = appBaseUrl();
?>
User-agent: *
Allow: <?= $base ?>/

Disallow: <?= $base ?>/admin/
Disallow: <?= $base ?>/modules/

Sitemap: <?= siteUrl('/sitemap.xml') . "\n" ?>
