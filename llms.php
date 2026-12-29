<?php
/** Served as /llms.txt: a plain summary for AI search. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/site_content.php';
header_remove('Set-Cookie');
header('Content-Type: text/plain; charset=UTF-8');
$line = fn(string $text): string => preg_replace('/\s+/u', ' ', trim($text));

echo '# ', appName(), " (Gitaloy)\n\n";
echo '> ', $line(siteText('hero_subtitle')), "\n\n";
echo $line(siteText('about_body')), "\n\n";
echo "## Pages\n\n";
echo '- [Home](', siteUrl('/'), "): what Gitaloy is, how a class works, map by division\n";
echo '- [Home in English](', siteUrl('/?lang=en'), ")\n";
echo '- [Add your school](', siteUrl('/modules/auth/register.php'), "): request form for teachers and organizations\n";
echo '- [Privacy](', siteUrl('/privacy.php'), ")\n";
echo '- [Terms](', siteUrl('/terms.php'), ")\n\n";
echo "## Questions\n\n";
foreach (getContentBlocks('faq', true) ?: defaultFaqs() as $faq) {
    echo '### ', $line($faq['title']), "\n\n", $line((string) $faq['body']), "\n\n";
}
