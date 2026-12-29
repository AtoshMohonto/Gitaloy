<?php
/** Served as /sitemap.xml */
require_once __DIR__ . '/includes/auth.php';
header_remove('Set-Cookie');
header('Content-Type: application/xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
<?php foreach (['/', '/privacy.php', '/terms.php'] as $path): $url = htmlspecialchars(siteUrl($path)); ?>
  <url>
    <loc><?= $url ?></loc>
    <xhtml:link rel="alternate" hreflang="bn" href="<?= $url ?>"/>
    <xhtml:link rel="alternate" hreflang="en" href="<?= $url ?>?lang=en"/>
  </url>
<?php endforeach; ?>
</urlset>
