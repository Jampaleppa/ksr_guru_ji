<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/seo_helper.php';

header('Content-Type: application/xml; charset=utf-8');
header('Vary: Host, X-Ksr-Origin-Host');
header('Cache-Control: public, max-age=300, must-revalidate');

$baseUrl = rtrim(ksr_site_base_url(), '/');
$today = date('Y-m-d');

$entries = [
    ['loc' => $baseUrl . '/', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '1.0'],
    ['loc' => $baseUrl . '/search.php', 'lastmod' => $today, 'changefreq' => 'daily', 'priority' => '0.9'],
    ['loc' => $baseUrl . '/download-app.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.8'],
    ['loc' => $baseUrl . '/about.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $baseUrl . '/contact.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $baseUrl . '/suggestion-box.php', 'lastmod' => $today, 'changefreq' => 'monthly', 'priority' => '0.6'],
    ['loc' => $baseUrl . '/track-order.php', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.6'],
    ['loc' => $baseUrl . '/privacy.php', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4'],
    ['loc' => $baseUrl . '/terms.php', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4'],
    ['loc' => $baseUrl . '/refund-policy.php', 'lastmod' => $today, 'changefreq' => 'yearly', 'priority' => '0.4'],
    ['loc' => $baseUrl . '/WhatsApp/telehealth/pharmacy.php', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.7'],
    ['loc' => $baseUrl . '/WhatsApp/telehealth/find-doctor.php', 'lastmod' => $today, 'changefreq' => 'weekly', 'priority' => '0.7'],
];

$catFiles = glob(__DIR__ . '/categories/*.php') ?: [];
sort($catFiles);
foreach ($catFiles as $file) {
    if (!is_file($file) || filesize($file) < 1000) {
        continue;
    }
    $name = basename($file);
    $entries[] = [
        'loc' => $baseUrl . '/categories/' . rawurlencode($name),
        'lastmod' => date('Y-m-d', filemtime($file) ?: time()),
        'changefreq' => 'weekly',
        'priority' => '0.8',
    ];
}

echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
echo "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
foreach ($entries as $u) {
    echo "    <url>\n";
    echo "        <loc>" . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    echo "        <lastmod>" . htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</lastmod>\n";
    echo "        <changefreq>" . htmlspecialchars($u['changefreq'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</changefreq>\n";
    echo "        <priority>" . htmlspecialchars($u['priority'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</priority>\n";
    echo "    </url>\n";
}
echo "</urlset>\n";
