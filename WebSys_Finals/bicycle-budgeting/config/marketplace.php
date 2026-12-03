<?php

$localConfigPath = __DIR__ . '/marketplace.local.php';
$localSettings = array();

if (is_file($localConfigPath)) {
    $localSettings = require $localConfigPath;
    if (!is_array($localSettings)) {
        error_log('Marketplace local config must return an array.');
        $localSettings = array();
    }
}

$apiKey = getenv('SCRAPPA_API_KEY');
$baseUrl = getenv('SCRAPPA_BASE_URL');

if ($apiKey === false || trim($apiKey) === '') {
    $apiKey = isset($localSettings['api_key']) && is_string($localSettings['api_key'])
        ? $localSettings['api_key']
        : '';
}

if ($baseUrl === false || trim($baseUrl) === '') {
    $baseUrl = isset($localSettings['base_url']) && is_string($localSettings['base_url'])
        ? $localSettings['base_url']
        : '';
}

if (trim($baseUrl) === '') {
    $baseUrl = 'https://scrappa.co';
}

return [
    'lazada' => [
        'enabled' => true,
        'base_url' => rtrim(trim($baseUrl), '/'),
        'api_key' => trim($apiKey)
    ]
];