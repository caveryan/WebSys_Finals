<?php

require_once __DIR__ . '/../includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
require_login(true);

$configured = false;
$provider = 'searchapi';

require_once __DIR__ . '/providers/product/ProductProviderRegistry.php';
require_once __DIR__ . '/providers/product/ProviderQuotaManager.php';
$registry = ProductProviderRegistry::fromEnvironment();
$searchApi = $registry->getProvider('searchapi');
$enabled = $searchApi && $registry->isEnabled('searchapi');
$configured = $enabled && $searchApi->isAvailable();

$quotaManager = new ProviderQuotaManager();
$quota = $quotaManager->usage('searchapi');
$localLimit = isset($quota['local_limit']) ? (int)$quota['local_limit'] : 0;
$quotaConsumed = isset($quota['quota_consumed']) ? (int)$quota['quota_consumed'] : 0;
$quotaExhausted = $localLimit > 0 && $quotaConsumed >= $localLimit;

if (!$searchApi) {
    $state = 'unknown_provider';
} elseif (!$enabled) {
    $state = 'provider_disabled';
} elseif (!$configured) {
    $state = 'not_configured';
} elseif ($quotaExhausted) {
    $state = 'local_quota_exhausted';
} else {
    $state = 'configured';
}

$message = 'SearchApi is not configured. No provider fallback.';
if ($state === 'provider_disabled') $message = 'SearchApi is disabled. No provider fallback.';
if ($state === 'unknown_provider') $message = 'SearchApi is unavailable. No provider fallback.';
if ($state === 'local_quota_exhausted') $message = 'SearchApi local quota is exhausted. No provider fallback.';
if ($state === 'configured') $message = 'SearchApi is primary. Live connectivity is not implied.';

echo json_encode(array(
    'success' => true,
    'configured' => $configured,
    'enabled' => $enabled,
    'provider' => $provider,
    'state' => $state,
    'status' => $state,
    'error_type' => $state === 'configured' ? null : $state,
    'local_quota_exhausted' => $quotaExhausted,
    'local_quota' => array(
        'limit' => $localLimit,
        'consumed' => $quotaConsumed,
        'known_remaining' => max(0, $localLimit - $quotaConsumed)
    ),
    'message' => $message
));
