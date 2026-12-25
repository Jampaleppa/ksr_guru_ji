<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$usage = "Usage: php scripts/cron_owner_updates.php [daily|weekly|monthly] [--period=daily|weekly|monthly] [--window=completed|current] [--date=YYYY-MM-DD] [--shop-id=N] [--dry-run] [--force] [--allow-unapproved] [--help]\n";

$period         = 'daily';
$explicitWindow = null;
$options        = [];

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, $usage);
        exit(0);
    } elseif (in_array($arg, ['daily', 'weekly', 'monthly'], true)) {
        $period = $arg;
    } elseif (preg_match('/^--period=([a-zA-Z]+)$/', $arg, $m)) {
        $cand = strtolower($m[1]);
        if (!in_array($cand, ['daily', 'weekly', 'monthly'], true)) {
            fwrite(STDERR, "Invalid --period. Use daily, weekly, or monthly.\n");
            exit(2);
        }
        $period = $cand;
    } elseif (preg_match('/^--window=([a-zA-Z]+)$/', $arg, $m)) {
        $win = strtolower($m[1]);
        if (!in_array($win, ['completed', 'current'], true)) {
            fwrite(STDERR, "Invalid --window. Use completed or current.\n");
            exit(2);
        }
        $explicitWindow = $win;
    } elseif ($arg === '--dry-run') {
        $options['dry_run'] = true;
    } elseif ($arg === '--force') {
        $options['force'] = true;
    } elseif ($arg === '--allow-unapproved') {
        $options['allow_unapproved'] = true;
    } elseif (preg_match('/^--shop-id=([1-9]\d*)$/', $arg, $m)) {
        $options['shop_id'] = (int)$m[1];
    } elseif (preg_match('/^--date=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $m[1]);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0);
        if (!$date || $hasErrors || $date->format('Y-m-d') !== $m[1]) {
            fwrite(STDERR, "Invalid --date. Use YYYY-MM-DD.\n");
            exit(2);
        }
        $options['reference_date'] = $m[1];
    } else {
        fwrite(STDERR, $usage);
        exit(2);
    }
}

// Default scheduled cron runs (without --date) to the last completed period so morning runs
// never lock out the current incomplete day/week/month via uniq_b2b_notif_period.
$options['window'] = $explicitWindow ?? (isset($options['reference_date']) ? 'current' : 'completed');

require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/b2b_notifications.php';

try {
    /** @var \PDO $pdo */
    $pdo = (isset($pdo) && $pdo instanceof PDO) ? $pdo : getDBConnection();
    $report = ksrB2bDispatchScheduledOwnerDigests($pdo, $period, $options);
    fwrite(STDOUT, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(empty($report['ok']) || (int)($report['failed'] ?? 0) > 0 ? 1 : 0);
} catch (Throwable $e) {
    error_log('B2B owner digest cron failed: ' . $e->getMessage());
    fwrite(STDERR, json_encode([
        'ok'    => false,
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL);
    exit(1);
}
