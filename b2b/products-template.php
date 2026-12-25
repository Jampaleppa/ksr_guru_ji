<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/b2b_marketplace.php';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="b2b-products-template.csv"');
header('X-Content-Type-Options: nosniff');
echo "\xEF\xBB\xBF" . ksrB2bGenerateCsvTemplate();
