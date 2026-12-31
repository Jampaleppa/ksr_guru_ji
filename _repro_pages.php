<?php
// Reproduce each section-4 page directly to find any hang.
$pages = [
    'payment/index.php' => ['oid' => 888],
    'payment/checkout.php' => ['oid' => 889],
];
foreach ($pages as $page => $get) {
    $php = '/c/wamp64/bin/php/php8.1.31/php';
    $code = "<?php\n"
        . "ini_set('session.use_cookies','0'); session_save_path(sys_get_temp_dir());\n"
        . "if (session_status()===PHP_SESSION_NONE){session_start();}\n"
        . "\$_SESSION=['user_id'=>888];\n"
        . "\$_GET=" . var_export($get, true) . ";\n"
        . "\$_SERVER['REQUEST_METHOD']='GET';\n"
        . "\$_SERVER['REQUEST_URI']='/$page';\n"
        . "require '$page';\n"
        . "echo \"=== $page DONE exit=\" . (ob_get_length() ?: 0) . \"\\n\";\n";
    $tf = tempnam(sys_get_temp_dir(), 'ksr_') . '.php';
    file_put_contents($tf, $code);
    $cmd = escapeshellarg($php) . " -d xdebug.mode=off " . escapeshellarg($tf);
    $start = microtime(true);
    $out = shell_exec($cmd . " 2>&1");
    $elapsed = microtime(true) - $start;
    echo "=== $page : elapsed=" . round($elapsed,2) . "s ===\n";
    echo $out ?: "(no output)\n";
    @unlink($tf);
}
