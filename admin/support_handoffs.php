<?php
// Forwarding wrapper for support_handoffs.php -> omnichannel_support.php
$_GET['tab'] = $_GET['tab'] ?? 'handoffs';
require_once __DIR__ . '/omnichannel_support.php';
