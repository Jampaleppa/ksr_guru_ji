<?php
// Forwarding wrapper for support_messages.php -> omnichannel_support.php
$_GET['tab'] = $_GET['tab'] ?? 'threads';
require_once __DIR__ . '/omnichannel_support.php';
