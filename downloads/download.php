<?php
// ============================================================
// downloads/download.php — Secure File Download Handler
// ============================================================

require_once __DIR__ . '/package_helper.php';

$file = trim((string) ($_GET['file'] ?? ''));
$packages = ksr_get_download_package_info(__DIR__);
$packages['ios'] = $packages['mobileconfig'];

if (!isset($packages[$file])) {
    http_response_code(404);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Package Not Found</title></head>';
    echo '<body style="font-family:sans-serif;padding:32px;text-align:center;"><h2>Download Not Found</h2><p>Please visit <a href="/download-app.php">the App Download page</a>.</p></body></html>';
    exit;
}

$target = $packages[$file];
$isJsonRequest = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string) $_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && strpos((string) $_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

if (!$target['available']) {
    http_response_code(404);
    if ($isJsonRequest) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error'   => 'Signed mobile package is not currently available.',
            'reason'  => $target['reason'],
            'pwa_url' => '/download-app.php#android-steps',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>Install KSR Guru Ji App via Browser (PWA)</title></head>';
    echo '<body style="font-family:Poppins,system-ui,sans-serif;background:#f8fafc;color:#0f172a;padding:32px 16px;text-align:center;">';
    echo '<div style="max-width:520px;margin:40px auto;background:#fff;border-radius:18px;padding:28px;box-shadow:0 8px 30px rgba(0,0,0,0.08);">';
    echo '<h2 style="color:#0f7b3a;margin-top:0;">Direct Package Temporarily Unavailable</h2>';
    echo '<p style="color:#475569;line-height:1.6;">The direct ' . htmlspecialchars(strtoupper($file), ENT_QUOTES, 'UTF-8') . ' installer is pending a verified release build so your device never receives a broken package.</p>';
    echo '<p style="color:#475569;line-height:1.6;">You can install KSR Guru Ji instantly with Chrome or Safari using our PWA installer:</p>';
    echo '<p style="margin-top:20px;"><a href="/download-app.php#android-steps" style="display:inline-block;background:#0f7b3a;color:#fff;padding:12px 24px;border-radius:999px;text-decoration:none;font-weight:700;">Open Instant App Install Guide</a></p>';
    echo '</div></body></html>';
    exit;
}

if (!$target['valid'] && $target['external_url'] !== '') {
    header('Location: ' . $target['external_url'], true, 302);
    exit;
}

$filepath = $target['path'];

// Clear any output buffering and disable zlib compression for binary streaming
@ini_set('zlib.output_compression', 'Off');
while (ob_get_level()) {
    ob_end_clean();
}

$filesize = filesize($filepath);

header('Content-Description: File Transfer');
header('Content-Type: ' . $target['mime']);
header('Content-Disposition: attachment; filename="' . $target['name'] . '"');
header('Content-Transfer-Encoding: binary');
header('X-Content-Type-Options: nosniff');
header('Expires: 0');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: public');
header('Content-Length: ' . $filesize);

readfile($filepath);
exit;
