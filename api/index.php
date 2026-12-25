<?php
// ============================================================
// api/index.php - Vercel Serverless PHP Router / Front-Controller
// ============================================================

// In production, disable display_errors to prevent leaking server details
$isDev = (getenv('APP_ENV') === 'development' || getenv('KSR_ENV') === 'development');
ini_set('display_errors', $isDev ? '1' : '0');
error_reporting($isDev ? E_ALL : (E_ALL & ~E_NOTICE & ~E_DEPRECATED));

// Catch any fatal shutdown errors
register_shutdown_function(function () use ($isDev) {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        http_response_code(500);
        echo "<!DOCTYPE html><html><body style='font-family:sans-serif;padding:30px;background:#0f172a;color:#f87171;'>";
        echo "<h2>System Error</h2>";
        if ($isDev) {
            echo "<p><strong>Message:</strong> " . htmlspecialchars($err['message']) . "</p>";
            echo "<p><strong>File:</strong> <code>" . htmlspecialchars($err['file']) . "</code> line " . $err['line'] . "</p>";
        } else {
            echo "<p>An unexpected server error occurred. Please contact customer support if this issue persists.</p>";
        }
        echo "</body></html>";
    }
});

// Set temporary session save path for serverless environments
$tmpDir = sys_get_temp_dir();
if (is_writable($tmpDir)) {
    @session_save_path($tmpDir);
}

$rawUri = $_SERVER['REQUEST_URI'] ?? '/';
$uriPath = parse_url($rawUri, PHP_URL_PATH);
$uriPath = urldecode($uriPath);
$cleanPath = ltrim($uriPath, '/');

$rootDir = dirname(__DIR__);

// Handle repetitive relative paths like WhatsApp/telehealth/medicine/WhatsApp/telehealth/index.php
if (preg_match('#(?:.*?/)?(WhatsApp/telehealth/.*)$#i', $cleanPath, $matches)) {
    $alt = $rootDir . '/' . $matches[1];
    if (is_file($alt) || is_file($alt . '.php') || (is_dir($alt) && is_file($alt . '/index.php'))) {
        $cleanPath = $matches[1];
    }
}

// Handle KSR Guru JI subdirectory alias pass-through
if (preg_match('#^KSR(?:\s+|%20|_)Guru(?:\s+|%20|_)JI(?:/(.*))?$#i', $cleanPath, $ksrMatches)) {
    $cleanPath = !empty($ksrMatches[1]) ? $ksrMatches[1] : 'index.php';
}

// Redirect fictitious image subpaths to the flat static /images/<filename> path
if (preg_match('#^images/.+/(.+\.(?:jpg|jpeg|png|gif|webp|svg|ico))$#i', $cleanPath, $imgMatches)) {
    header('Location: /images/' . rawurlencode($imgMatches[1]), true, 301);
    exit;
}

$aliases = [
    'cart/add_cart.php' => 'add_cart.php',
    'cart/add_cart' => 'add_cart.php',
    'add_cart' => 'add_cart.php',
    'cart/add_to_cart.php' => 'add_cart.php',
    'cart/add_to_cart' => 'add_cart.php',
    'add_to_cart.php' => 'add_cart.php',
    'add_to_cart' => 'add_cart.php',
    'cart/update_cart.php' => 'update_cart.php',
    'cart/update_cart' => 'update_cart.php',
    'update_cart' => 'update_cart.php',
    'cart/remove_from_cart.php' => 'cart/remove_from_cart.php',
    'cart/remove_from_cart' => 'cart/remove_from_cart.php',
    'remove_from_cart.php' => 'cart/remove_from_cart.php',
    'remove_from_cart' => 'cart/remove_from_cart.php',
    'cart/clear_cart.php' => 'cart/clear_cart.php',
    'cart/clear_cart' => 'cart/clear_cart.php',
    'clear_cart.php' => 'cart/clear_cart.php',
    'clear_cart' => 'cart/clear_cart.php',
    'cart/get_cart_count.php' => 'cart/get_cart_count.php',
    'cart/get_cart_count' => 'cart/get_cart_count.php',
    'get_cart_count.php' => 'cart/get_cart_count.php',
    'get_cart_count' => 'cart/get_cart_count.php',
    'cart/get_cart.php' => 'cart/get_cart.php',
    'cart/get_cart' => 'cart/get_cart.php',
    'get_cart.php' => 'cart/get_cart.php',
    'get_cart' => 'cart/get_cart.php',
    'cart/cart.php' => 'cart.php',
    'cart' => 'cart.php',
    'cart/' => 'cart.php',
    'checkout/checkout.php' => 'checkout.php',
    'cart/checkout.php' => 'checkout.php',
    'checkout' => 'checkout.php',
    'checkout/' => 'checkout.php',
    'final-suggestion-box.php' => 'suggestion-box-unified.php',
    'final-suggestion-box' => 'suggestion-box-unified.php',
    'suggestion-box.php' => 'suggestion-box-unified.php',
    'suggestion-box' => 'suggestion-box-unified.php',
    // ── Canonical category URL aliases ──────────────────────────────────────
    'categories/air-fresheners' => 'categories/air-fresheners.php',
    'categories/cleaning-products' => 'categories/cleaning-products.php',
    'categories/grains-cereals' => 'categories/grains-cereals.php',
    'categories/kitchen-essentials' => 'categories/kitchen-essentials.php',
    'categories/pickles-sauces' => 'categories/pickles-sauces.php',
    'categories/pooja-items' => 'categories/pooja-items.php',
    'categories/seasonal-items' => 'categories/seasonal-items.php',
    'categories/spices-masalas' => 'categories/spices-masalas.php',
    // ── Main website page aliases ────────────────────────────────────────────
    'about' => 'about.php',
    'about-us' => 'about.php',
    'contact' => 'contact.php',
    'contact-us' => 'contact.php',
    'account' => 'account.php',
    'my-account' => 'account.php',
    'orders' => 'orders.php',
    'my-orders' => 'orders.php',
    'wishlist' => 'wishlist.php',
    'privacy' => 'privacy.php',
    'privacy-policy' => 'privacy.php',
    'terms' => 'terms.php',
    'terms-conditions' => 'terms.php',
    'terms-and-conditions' => 'terms.php',
    'refund-policy' => 'refund-policy.php',
    'return-refund-policy' => 'refund-policy.php',
    'return-policy' => 'refund-policy.php',
    // ── Mobile App & Downloads aliases ───────────────────────────────────────
    'download-app' => 'download-app.php',
    'download' => 'download-app.php',
    'app' => 'download-app.php',
    'downloads' => 'downloads/index.php',
    'downloads/' => 'downloads/index.php',
    'health' => 'api/health.php',
    'health.php' => 'api/health.php',
    'api/health' => 'api/health.php',
    'api/health.php' => 'api/health.php',
    'payment/api/status' => 'api/payment/status.php',
    'payment/api/status.php' => 'api/payment/status.php',
];

if (isset($aliases[$cleanPath])) {
    $cleanPath = $aliases[$cleanPath];
}

// Explicit handler for download-app.php
if ($cleanPath === 'download-app.php') {
    $dlCandidate = is_file($rootDir . '/download-app.php') ? ($rootDir . '/download-app.php') : (file_exists(__DIR__ . '/../download-app.php') ? (__DIR__ . '/../download-app.php') : null);
    if ($dlCandidate && is_file($dlCandidate)) {
        require $dlCandidate;
        exit(0);
    }
}

// Explicit handler for downloads/index.php
if ($cleanPath === 'downloads/index.php') {
    $dlsCandidate = is_file($rootDir . '/downloads/index.php') ? ($rootDir . '/downloads/index.php') : (file_exists(__DIR__ . '/../downloads/index.php') ? (__DIR__ . '/../downloads/index.php') : null);
    if ($dlsCandidate && is_file($dlsCandidate)) {
        require $dlsCandidate;
        exit(0);
    }
}

// Allow public PWA manifest and service worker
if ($cleanPath === 'manifest.json' || $cleanPath === 'manifest.webmanifest') {
    $mfPath = is_file($rootDir . '/manifest.json') ? ($rootDir . '/manifest.json') : (file_exists(__DIR__ . '/../manifest.json') ? (__DIR__ . '/../manifest.json') : null);
    header('Content-Type: application/manifest+json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    if ($mfPath && is_file($mfPath)) {
        readfile($mfPath);
    } else {
        echo json_encode([
            "name" => "KSR GURU JI – ನಮ್ಮ ಅಂಗಡಿ",
            "short_name" => "KSR Guru Ji",
            "start_url" => "/index.php?source=pwa",
            "scope" => "/",
            "display" => "standalone",
            "background_color" => "#ffffff",
            "theme_color" => "#0f7b3a",
            "icons" => [
                ["src" => "/icon-192.png", "sizes" => "192x192", "type" => "image/png", "purpose" => "any maskable"],
                ["src" => "/icon-512.png", "sizes" => "512x512", "type" => "image/png", "purpose" => "any maskable"]
            ]
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    exit(0);
}
if ($cleanPath === 'sw.js') {
    $swPath = is_file($rootDir . '/sw.js') ? ($rootDir . '/sw.js') : (file_exists(__DIR__ . '/../sw.js') ? (__DIR__ . '/../sw.js') : null);
    header('Content-Type: application/javascript; charset=utf-8');
    header('Service-Worker-Allowed: /');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    if ($swPath && is_file($swPath)) {
        readfile($swPath);
    } else {
        echo "// KSR Guru Ji Service Worker fallback\nself.addEventListener('install', () => self.skipWaiting());\nself.addEventListener('activate', () => self.clients.claim());\n";
    }
    exit(0);
}

// Serve dynamic host-aware robots.txt & sitemap.xml for Google Search Console
if ($cleanPath === 'robots.txt' || $cleanPath === 'robots.php') {
    require $rootDir . '/robots.php';
    exit(0);
}
if ($cleanPath === 'sitemap.xml' || $cleanPath === 'sitemap.php') {
    require $rootDir . '/sitemap.php';
    exit(0);
}

// Serve Google Search Console HTML file verification (googleXXXXXXXX.html)
if (preg_match('#^(google[a-z0-9]{8,48}\.html)$#i', $cleanPath, $gvMatch)) {
    $gvFile = $gvMatch[1];
    $staticGv = $rootDir . '/' . $gvFile;
    if (is_file($staticGv)) {
        header('Content-Type: text/html; charset=utf-8');
        readfile($staticGv);
        exit(0);
    }
    $configuredGv = '';
    if (is_file($rootDir . '/config.php') && is_file($rootDir . '/includes/seo_helper.php')) {
        require_once $rootDir . '/config.php';
        require_once $rootDir . '/includes/seo_helper.php';
        $gscCfg = ksr_google_console_settings();
        $configuredGv = (string) ($gscCfg['google_verification_file'] ?? '');
    }
    if ($configuredGv !== '' && strcasecmp($configuredGv, $gvFile) === 0) {
        header('Content-Type: text/html; charset=utf-8');
        echo 'google-site-verification: ' . $configuredGv;
        exit(0);
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Google verification file not configured.';
    exit(0);
}

// Serve binary app downloads (APK, AAB, MobileConfig)
if (preg_match('#^downloads/(.+\.(apk|aab|mobileconfig))$#i', $cleanPath, $dlMatch)) {
    $dlFile = $rootDir . '/' . $cleanPath;
    $ext = strtolower($dlMatch[2]);
    if (is_file($rootDir . '/downloads/package_helper.php')) {
        require_once $rootDir . '/downloads/package_helper.php';
    }
    $check = ['valid' => is_file($dlFile), 'reason' => 'Package validation helper unavailable'];
    if ($ext === 'apk' && function_exists('ksr_validate_android_apk')) {
        $check = ksr_validate_android_apk($dlFile);
    } elseif ($ext === 'aab' && function_exists('ksr_validate_android_aab')) {
        $check = ksr_validate_android_aab($dlFile);
    } elseif ($ext === 'mobileconfig' && function_exists('ksr_validate_ios_mobileconfig')) {
        $check = ksr_validate_ios_mobileconfig($dlFile);
    }

    if (is_file($dlFile) && !empty($check['valid'])) {
        $mimeMap = [
            'apk'          => 'application/vnd.android.package-archive',
            'aab'          => 'application/octet-stream',
            'mobileconfig' => 'application/x-apple-aspen-config',
        ];
        @ini_set('zlib.output_compression', 'Off');
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . basename($dlFile) . '"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . filesize($dlFile));
        header('Cache-Control: no-store');
        readfile($dlFile);
    } else {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error'   => 'Package unavailable: ' . $dlMatch[1],
            'reason'  => $check['reason'] ?? 'Not found or invalid package',
            'pwa_url' => '/download-app.php#android-steps',
        ], JSON_UNESCAPED_UNICODE);
    }
    exit(0);
}

// Block direct access to sensitive extensions and paths
$blockedPattern = '/(\.(sql|env|log|md|json|bat|ps1|sh|yml|yaml|ini|sqlite|lock|git|bak|conf|txt)$|^(\.|\/|\.env|logs\/|scratch\/|\.vercel\/|includes\/|payment-core\/|database\/|admin\/database\/|scripts\/|storage\/|tests\/|WhatsApp\/telehealth\/seed|delivery\/seed|api\/debug))/i';
if (preg_match($blockedPattern, $cleanPath) && $cleanPath !== 'manifest.json' && $cleanPath !== 'manifest.webmanifest') {
    http_response_code(403);
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>403 Forbidden</title></head>";
    echo "<body style='font-family:sans-serif;padding:40px;background:#0f172a;color:#f1f5f9;'>";
    echo "<h2>403 Forbidden</h2><p>Direct access to this resource is protected.</p>";
    echo "<p><a href='/' style='color:#38bdf8;'>&larr; Return to Home</a></p>";
    echo "</body></html>";
    exit(0);
}

// Route resolution
if ($cleanPath === '' || $cleanPath === 'index.php') {
    $targetFile = $rootDir . '/index.php';
} else {
    $candidate = $rootDir . '/' . $cleanPath;
    if (is_file($candidate)) {
        if (substr($candidate, -4) === '.php') {
            $targetFile = $candidate;
        } else {
            http_response_code(403);
            echo "<!DOCTYPE html><html><body style='font-family:sans-serif;padding:40px;background:#0f172a;color:#f1f5f9;'><h2>403 Forbidden</h2></body></html>";
            exit(0);
        }
    } elseif (is_file($candidate . '.php')) {
        // Pretty URL: /cart -> /cart.php
        $targetFile = $candidate . '.php';
    } elseif (is_dir($candidate) && is_file($candidate . '/index.php')) {
        // Directory index: /admin -> /admin/index.php
        $targetFile = $candidate . '/index.php';
    } else {
        // If an AJAX request asks for a non-existent endpoint, return JSON rather than HTML home
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        if ($isAjax) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Endpoint not found: ' . $cleanPath], JSON_UNESCAPED_UNICODE);
            exit(0);
        }
        // Fallback to home
        $targetFile = $rootDir . '/index.php';
    }
}

// Security guard: prevent path traversal outside root directory
$realTarget = realpath($targetFile);
$realRoot = realpath($rootDir);
$normTarget = $realTarget ? str_replace('\\', '/', $realTarget) : '';
$normRoot = $realRoot ? str_replace('\\', '/', $realRoot) : '';

if (!$realTarget || strpos($normTarget, $normRoot) !== 0) {
    http_response_code(404);
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>404 Not Found</title></head>";
    echo "<body style='font-family:sans-serif;padding:40px;background:#0f172a;color:#f1f5f9;'>";
    echo "<h2>404 Not Found</h2><p>Page: <code>" . htmlspecialchars($cleanPath) . "</code></p>";
    echo "<p><a href='/' style='color:#38bdf8;'>&larr; Return to Home</a></p>";
    echo "</body></html>";
    exit(0);
}

// Setup execution context to mimic standard web server
$_SERVER['SCRIPT_FILENAME'] = $realTarget;
$_SERVER['SCRIPT_NAME'] = '/' . ltrim(str_replace($realRoot, '', $realTarget), '/\\');
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'];

// Switch to the target script's directory so relative includes function correctly
chdir(dirname($realTarget));

// Execute target script with top-level error catching
try {
    require $realTarget;
} catch (Throwable $e) {
    http_response_code(500);
    echo "<!DOCTYPE html><html><head><meta charset='utf-8'><title>Application Error</title>";
    echo "<style>";
    echo "body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:#0f172a;color:#e2e8f0;padding:40px;line-height:1.6;}";
    echo ".card{max-width:800px;margin:0 auto;background:#1e293b;border:1px solid #334155;border-radius:12px;padding:32px;box-shadow:0 20px 25px -5px rgba(0,0,0,0.5);}";
    echo "h1{color:#f87171;margin-top:0;font-size:22px;}p{color:#94a3b8;}code{background:#0f172a;color:#38bdf8;padding:2px 8px;border-radius:4px;font-size:14px;}";
    echo "pre{background:#0f172a;color:#cbd5e1;padding:16px;border-radius:8px;overflow:auto;font-size:13px;border:1px solid #334155;}";
    echo ".links{margin-top:24px;border-top:1px solid #334155;padding-top:16px;}";
    echo ".links a{color:#38bdf8;text-decoration:none;font-weight:500;}.links a:hover{text-decoration:underline;}";
    echo "</style></head><body><div class='card'>";
    echo "<h1>⚠️ Application Runtime Error</h1>";
    if ($isDev) {
        echo "<p><strong>Error:</strong> " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<p><strong>Location:</strong> <code>" . htmlspecialchars($e->getFile()) . "</code> on line <strong>" . $e->getLine() . "</strong></p>";
        echo "<details><summary style='cursor:pointer;color:#38bdf8;margin:12px 0;'>View Stack Trace</summary>";
        echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre></details>";
    } else {
        echo "<p>We encountered an unexpected error while processing your request. Please try refreshing or return to the home page.</p>";
    }
    echo "<div class='links'><a href='/'>&larr; Return to Home</a></div>";
    echo "</div></body></html>";
    exit(0);
}
