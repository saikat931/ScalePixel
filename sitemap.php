<?php
/**
 * TeenyPix - Dynamic XML Sitemap Fallback
 * Served directly or via .htaccess RewriteRule when /sitemap.xml is requested.
 */

require_once __DIR__ . '/includes/seo.php';

header('Content-Type: application/xml; charset=UTF-8');
header('X-Robots-Tag: noindex, follow');

$base = sp_seo_base_url();
$lastmod = '2026-12-26';

$urls = [
    [
        'loc' => $base . '/',
        'changefreq' => 'weekly',
        'priority' => '1.0',
        'image' => [
            'loc' => $base . '/assets/img/og-teenypix.png',
            'title' => 'TeenyPix Free Online Image Compressor and WebP AVIF Converter',
            'caption' => 'Compress and convert JPG, PNG, WebP, and AVIF images online without losing quality',
        ],
    ],
    ['loc' => $base . '/docs.php', 'changefreq' => 'weekly', 'priority' => '0.9'],
    ['loc' => $base . '/about.php', 'changefreq' => 'monthly', 'priority' => '0.7'],
    ['loc' => $base . '/contact.php', 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $base . '/privacy.php', 'changefreq' => 'yearly', 'priority' => '0.4'],
    ['loc' => $base . '/terms.php', 'changefreq' => 'yearly', 'priority' => '0.4'],
    ['loc' => $base . '/disclaimer.php', 'changefreq' => 'yearly', 'priority' => '0.3'],
];

$esc = static fn(string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"' . "\n";
echo '        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
foreach ($urls as $u) {
    echo "  <url>\n";
    echo '    <loc>' . $esc($u['loc']) . "</loc>\n";
    echo '    <lastmod>' . $lastmod . "</lastmod>\n";
    echo '    <changefreq>' . $esc($u['changefreq']) . "</changefreq>\n";
    echo '    <priority>' . $esc($u['priority']) . "</priority>\n";
    if (!empty($u['image'])) {
        echo "    <image:image>\n";
        echo '      <image:loc>' . $esc($u['image']['loc']) . "</image:loc>\n";
        echo '      <image:title>' . $esc($u['image']['title']) . "</image:title>\n";
        echo '      <image:caption>' . $esc($u['image']['caption']) . "</image:caption>\n";
        echo "    </image:image>\n";
    }
    echo "  </url>\n";
}
echo "</urlset>\n";
