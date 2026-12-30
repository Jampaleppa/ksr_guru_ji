<?php
// Forwarding wrapper for support_feedback.php -> omnichannel_support.php
$_GET['tab'] = $_GET['tab'] ?? 'feedback';
require_once __DIR__ . '/omnichannel_support.php';
