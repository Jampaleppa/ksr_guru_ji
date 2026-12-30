<?php
// Forwarding wrapper for channel_consents.php -> omnichannel_support.php
$_GET['tab'] = $_GET['tab'] ?? 'consents';
require_once __DIR__ . '/omnichannel_support.php';
