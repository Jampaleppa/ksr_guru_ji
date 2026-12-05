<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/seo_helper.php';

header('Content-Type: text/plain; charset=utf-8');
header('Vary: Host, X-Ksr-Origin-Host');
header('Cache-Control: public, max-age=300, must-revalidate');

$baseUrl = rtrim(ksr_site_base_url(), '/');

echo "User-agent: *\n";
echo "Allow: /\n";
echo "Allow: /index.php\n";
echo "Allow: /categories/\n";
echo "Allow: /search.php\n";
echo "Allow: /about.php\n";
echo "Allow: /contact.php\n";
echo "Allow: /privacy.php\n";
echo "Allow: /terms.php\n";
echo "Allow: /refund-policy.php\n";
echo "Allow: /download-app.php\n";
echo "Allow: /suggestion-box.php\n";
echo "Allow: /WhatsApp/telehealth/pharmacy.php\n";
echo "Allow: /WhatsApp/telehealth/find-doctor.php\n\n";
echo "Disallow: /admin/\n";
echo "Disallow: /api/\n";
echo "Disallow: /delivery/\n";
echo "Disallow: /payment/\n";
echo "Disallow: /payment-methods/\n";
echo "Disallow: /payment-core/\n";
echo "Disallow: /includes/\n";
echo "Disallow: /invoices/\n";
echo "Disallow: /invoice.php\n";
echo "Disallow: /logs/\n";
echo "Disallow: /storage/\n";
echo "Disallow: /tests/\n";
echo "Disallow: /*.sql$\n";
echo "Disallow: /*.log$\n";
echo "Disallow: /*.sqlite$\n\n";
echo "Sitemap: {$baseUrl}/sitemap.xml\n";
