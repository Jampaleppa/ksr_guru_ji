<?php
/**
 * Shared Google Search Console, Analytics & SEO Metadata Helpers for KSR GURU JI.
 */

if (!function_exists('ksr_site_base_url')) {
    function ksr_site_base_url(): string
    {
        $trustedProxyHosts = [
            'ksrguruji.vercel.app',
            'ksrguruji-3rpi.vercel.app',
            'ksr-guru-ji.netlify.app',
            'ksr-guru-ji.pages.dev',
        ];
        $originHost = strtolower(trim((string) ($_SERVER['HTTP_X_KSR_ORIGIN_HOST'] ?? '')));
        $forwardedHost = trim((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? ''));
        if ($forwardedHost !== '') {
            $forwardedHost = strtolower(trim(explode(',', $forwardedHost)[0]));
        }
        $host = '';
        if ($originHost !== '' && in_array($originHost, $trustedProxyHosts, true)) {
            $host = $originHost;
        } elseif ($forwardedHost !== '' && preg_match('/^[a-z0-9.\-:]+$/i', $forwardedHost)) {
            $host = $forwardedHost;
        } elseif (!empty($_SERVER['HTTP_HOST']) && preg_match('/^[a-z0-9.\-:]+$/i', (string) $_SERVER['HTTP_HOST'])) {
            $host = (string) $_SERVER['HTTP_HOST'];
        }
        if ($host === '') {
            return 'https://ksrguruji.vercel.app';
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_KSR_ORIGIN_PROTO'] ?? '') === 'https')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (!str_contains($host, 'localhost') && !str_contains($host, '127.0.0.1'));
        return ($isHttps ? 'https' : 'http') . '://' . $host;
    }
}

if (!function_exists('ksr_extract_google_verification_token')) {
    function ksr_extract_google_verification_token(string $raw): string
    {
        $val = trim($raw);
        if ($val === '') {
            return '';
        }
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $val, $m)) {
            $val = trim($m[1]);
        }
        return preg_match('/^[A-Za-z0-9_\-]{10,128}$/', $val) ? $val : '';
    }
}

if (!function_exists('ksr_extract_google_verification_filename')) {
    function ksr_extract_google_verification_filename(string $raw): string
    {
        $val = trim(basename($raw));
        if ($val === '') {
            return '';
        }
        if (!str_ends_with(strtolower($val), '.html') && preg_match('/^google[a-z0-9]{8,48}$/i', $val)) {
            $val .= '.html';
        }
        return preg_match('/^google[a-z0-9]{8,48}\.html$/i', $val) ? $val : '';
    }
}

if (!function_exists('ksr_extract_ga_measurement_id')) {
    function ksr_extract_ga_measurement_id(string $raw): string
    {
        $val = strtoupper(trim($raw));
        return preg_match('/^(G|AW|GT)-[A-Z0-9]{5,24}$/', $val) ? $val : '';
    }
}

if (!function_exists('ksr_google_console_settings')) {
    function ksr_google_console_settings(?PDO $pdo = null): array
    {
        $cfg = [
            'google_site_verification' => ksr_extract_google_verification_token((string) (getenv('GOOGLE_SITE_VERIFICATION') ?: '')),
            'google_verification_file' => ksr_extract_google_verification_filename((string) (getenv('GOOGLE_SITE_VERIFICATION_FILE') ?: '')),
            'google_analytics_id'      => ksr_extract_ga_measurement_id((string) (getenv('GA_MEASUREMENT_ID') ?: getenv('GOOGLE_ANALYTICS_ID') ?: '')),
        ];

        if ($cfg['google_verification_file'] === '') {
            $rootGvFiles = glob(dirname(__DIR__) . '/google*.html') ?: [];
            foreach ($rootGvFiles as $gf) {
                $cand = ksr_extract_google_verification_filename(basename($gf));
                if ($cand !== '') {
                    $cfg['google_verification_file'] = $cand;
                    break;
                }
            }
        }

        try {
            if (!$pdo instanceof PDO && function_exists('getDBConnection')) {
                $pdo = getDBConnection();
            }
            if ($pdo instanceof PDO) {
                $stmt = $pdo->query(
                    "SELECT setting_key, setting_value FROM settings
                     WHERE setting_key IN ('google_site_verification', 'google_verification_file', 'google_analytics_id')"
                );
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                        $k = (string) ($row['setting_key'] ?? '');
                        $v = trim((string) ($row['setting_value'] ?? ''));
                        if ($v === '') {
                            continue;
                        }
                        if ($k === 'google_site_verification') {
                            $parsed = ksr_extract_google_verification_token($v);
                            if ($parsed !== '') {
                                $cfg[$k] = $parsed;
                            }
                        } elseif ($k === 'google_verification_file') {
                            $parsed = ksr_extract_google_verification_filename($v);
                            if ($parsed !== '') {
                                $cfg[$k] = $parsed;
                            }
                        } elseif ($k === 'google_analytics_id') {
                            $parsed = ksr_extract_ga_measurement_id($v);
                            if ($parsed !== '') {
                                $cfg[$k] = $parsed;
                            }
                        }
                    }
                }
            }
        } catch (Throwable $ignore) {
        }

        return $cfg;
    }
}

if (!function_exists('ksr_render_google_console_head')) {
    function ksr_render_google_console_head(?PDO $pdo = null, array $opts = []): void
    {
        $baseUrl = ksr_site_base_url();
        $canonicalPath = $opts['canonical_path'] ?? '/';
        $canonicalUrl = rtrim($baseUrl, '/') . '/' . ltrim($canonicalPath, '/');
        if ($canonicalPath === '/' || $canonicalPath === '/index.php') {
            $canonicalUrl = rtrim($baseUrl, '/') . '/';
        }
        $gsc = ksr_google_console_settings($pdo);

        echo "    <link rel=\"canonical\" href=\"" . htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8') . "\" />\n";
        echo "    <meta name=\"robots\" content=\"index, follow\" />\n";

        if ($gsc['google_site_verification'] !== '') {
            echo "    <meta name=\"google-site-verification\" content=\"" . htmlspecialchars($gsc['google_site_verification'], ENT_QUOTES, 'UTF-8') . "\" />\n";
        }

        if (!empty($opts['structured_data'])) {
            $schema = [
                '@context' => 'https://schema.org',
                '@graph' => [
                    [
                        '@type' => 'GroceryStore',
                        'name' => 'KSR GURU JI',
                        'url' => rtrim($baseUrl, '/') . '/',
                        'image' => rtrim($baseUrl, '/') . '/icon-512.jpg',
                        'telephone' => '+91-8088584421',
                        'email' => 'kasrguruji26@gmail.com',
                        'address' => [
                            '@type' => 'PostalAddress',
                            'streetAddress' => 'Kustgi Road, Laxmi Nagar',
                            'addressLocality' => 'Gajendragad',
                            'addressRegion' => 'Karnataka',
                            'postalCode' => '582114',
                            'addressCountry' => 'IN',
                        ],
                    ],
                    [
                        '@type' => 'WebSite',
                        'name' => 'KSR GURU JI',
                        'url' => rtrim($baseUrl, '/') . '/',
                        'potentialAction' => [
                            '@type' => 'SearchAction',
                            'target' => rtrim($baseUrl, '/') . '/search.php?q={search_term_string}',
                            'query-input' => 'required name=search_term_string',
                        ],
                    ],
                ],
            ];
            echo "    <script type=\"application/ld+json\">" . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "</script>\n";
        }

        if ($gsc['google_analytics_id'] !== '') {
            $gaId = htmlspecialchars($gsc['google_analytics_id'], ENT_QUOTES, 'UTF-8');
            $gaIdJs = json_encode($gsc['google_analytics_id']);
            echo "    <script async src=\"https://www.googletagmanager.com/gtag/js?id={$gaId}\"></script>\n";
            echo "    <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config',{$gaIdJs});</script>\n";
        }
    }
}
