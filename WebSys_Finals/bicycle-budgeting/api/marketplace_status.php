<?php

header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/../config/marketplace.php';
$settings = is_array($config) && isset($config['lazada']) && is_array($config['lazada'])
    ? $config['lazada']
    : array();
$enabled = !empty($settings['enabled']);
$configured = $enabled
    && !empty($settings['base_url'])
    && !empty($settings['api_key']);

if (!$enabled) {
    $message = 'Marketplace integration is disabled.';
} elseif (!$configured) {
    $message = 'Scrappa is not configured. Check config/marketplace.php.';
} else {
    $message = 'Marketplace is ready to search.';
}

echo json_encode(array(
    'success' => true,
    'configured' => $configured,
    'message' => $message
));
