<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(dirname(dirname(__DIR__)));
require_once $root . '/api/providers/product/ProductProvider.php';
require_once $root . '/api/providers/product/AbstractProductProvider.php';
require_once $root . '/api/providers/product/ProductProviderRegistry.php';
require_once $root . '/api/providers/product/ProductService.php';
require_once $root . '/api/providers/product/ProviderValidation.php';

$failures = array();
$count = 0;
function scrappa_check($condition, $message) {
    global $count, $failures;
    $count++;
    if (!$condition) $failures[] = $message;
}

class ScrappaBlockMockProvider extends AbstractProductProvider
{
    public $searches = 0;
    protected $name = 'scrappa';

    public function isAvailable()
    {
        return true;
    }

    public function getFreeLimits()
    {
        return array();
    }

    public function search(array $criteria)
    {
        $this->searches++;
        return array('success' => true, 'products' => array());
    }
}

class CountingProvider extends AbstractProductProvider
{
    public $searches = 0;
    protected $name = 'buywhere';

    public function isAvailable()
    {
        return true;
    }

    public function getFreeLimits()
    {
        return array();
    }

    public function search(array $criteria)
    {
        $this->searches++;
        return array('success' => true, 'products' => array());
    }
}

scrappa_check(ProviderValidation::isBlocked('scrappa'), 'scrappa is blocked');
scrappa_check(ProviderValidation::isBlocked(' ScRaPpA '), 'scrappa normalization');
scrappa_check(!ProviderValidation::isAllowed('scrappa', ProviderValidation::$marketplaceProviders), 'scrappa is not allowed');
scrappa_check(!ProviderValidation::isAllowed('unknown', ProviderValidation::$marketplaceProviders), 'unknown provider rejected');
scrappa_check(!ProviderValidation::isValidName('scrappa!'), 'invalid provider syntax rejected');
scrappa_check(ProviderValidation::requestedName(null, false) === 'searchapi', 'missing provider defaults to SearchApi');
scrappa_check(ProviderValidation::requestedName('', true) === 'searchapi', 'empty provider defaults to SearchApi');

$registry = new ProductProviderRegistry();
$scrappa = new ScrappaBlockMockProvider();
scrappa_check($registry->register($scrappa) === false, 'scrappa cannot be registered');
scrappa_check($registry->register(new CountingProvider(), 'scrappa') === false, 'scrappa alias cannot be registered');
scrappa_check($registry->getProvider('scrappa') === null, 'scrappa cannot be retrieved');
scrappa_check($registry->setEnabled('scrappa', true) === false, 'scrappa cannot be enabled');
scrappa_check(!$registry->isEnabled('scrappa'), 'scrappa is never enabled');
scrappa_check(!isset($registry->all()['scrappa']), 'scrappa is absent from registry');

$counting = new CountingProvider();
$serviceRegistry = new ProductProviderRegistry();
$serviceRegistry->register($counting, 'buywhere');
$service = new ProductService($serviceRegistry);
$result = $service->search('scrappa', array('query' => 'bike'));
scrappa_check(empty($result['success']) && $result['error_type'] === 'provider_disabled', 'ProductService rejects scrappa');
scrappa_check($counting->searches === 0, 'no fallback or retry reaches another provider');
$invalid = $service->search('not-a-provider!', array('query' => 'bike'));
scrappa_check(empty($invalid['success']) && $invalid['error_type'] === 'invalid_provider', 'ProductService rejects invalid provider');
scrappa_check($counting->searches === 0, 'invalid provider does not initialize or call a provider');

$environment = ProductProviderRegistry::fromEnvironment(array(
    'buywhere' => array('api_key' => 'local-test-key', 'enabled' => true, 'private_config' => $root . '/no-such-private-config.php'),
    'searchapi' => array('api_key' => 'local-test-key'),
    'ecomsource' => array('access_key' => 'local-test-key', 'secret_key' => 'local-test-secret')
));
scrappa_check($environment->getProvider('buywhere') !== null && $environment->isEnabled('buywhere') && $environment->getProvider('buywhere')->isAvailable(), 'BuyWhere remains available locally');
scrappa_check($environment->isEnabled('searchapi'), 'SearchApi is active');
scrappa_check(!$environment->isEnabled('ecomsource'), 'Ecomsource remains inactive by default');
scrappa_check($environment->getProvider('zikkio') === null && !$environment->isEnabled('zikkio'), 'Zikkio is not registered');
scrappa_check($environment->getProvider('scrappa') === null, 'Scrappa is not registered');
scrappa_check(!isset($environment->all()['scrappa']), 'Scrappa is not in environment registry');

$harness = tempnam(sys_get_temp_dir(), 'scrappa-endpoint-');
$snapshot = tempnam(sys_get_temp_dir(), 'scrappa-included-');
$harnessSource = '<?php
$_GET = array("provider" => "ScRaPpA", "q" => "bike");
$root = ' . var_export($root, true) . ';
$snapshot = ' . var_export($snapshot, true) . ';
register_shutdown_function(function () use ($snapshot) {
    file_put_contents($snapshot, json_encode(array(
        "included" => get_included_files(),
        "product_service_loaded" => class_exists("ProductService", false),
        "registry_loaded" => class_exists("ProductProviderRegistry", false),
        "scrappa_function_loaded" => function_exists("scrappa_request"),
        "status" => http_response_code()
    )));
});
require $root . "/api/marketplace_search.php";
';
file_put_contents($harness, $harnessSource);
$command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($harness);
$output = array();
$exitCode = 0;
exec($command . ' 2>&1', $output, $exitCode);
$json = implode("\n", $output);
$response = json_decode($json, true);
$state = json_decode((string)@file_get_contents($snapshot), true);
scrappa_check($exitCode === 0, 'rejected endpoint request exits cleanly');
scrappa_check(is_array($response) && empty($response['success']) && $response['error_type'] === 'provider_disabled', 'provider=scrappa returns structured disabled response');
scrappa_check(isset($response['products']) && is_array($response['products']) && count($response['products']) === 0, 'rejected request returns no products');
scrappa_check(is_array($state) && empty($state['product_service_loaded']), 'ProductService is not initialized for rejected request');
scrappa_check(is_array($state) && empty($state['registry_loaded']), 'provider registry is not initialized for rejected request');
scrappa_check(is_array($state) && empty($state['scrappa_function_loaded']), 'Scrappa function is not loaded');
$included = isset($state['included']) && is_array($state['included']) ? $state['included'] : array();
$forbidden = array('scrappa.php', 'lazada.php', 'amazon.php', 'ProductService.php', 'ProductProviderRegistry.php', 'BuyWhereProductProvider.php', 'SearchApiProductProvider.php', 'EcomsourceProductProvider.php');
foreach ($forbidden as $suffix) {
    $matches = array();
    foreach ($included as $path) {
        if (substr($path, -strlen($suffix)) === $suffix) $matches[] = $path;
    }
    scrappa_check(count($matches) === 0, $suffix . ' is not included in rejected request');
}
@unlink($harness);
@unlink($snapshot);

$marketplaceSearch = (string)file_get_contents($root . '/api/marketplace_search.php');
$lazadaSource = (string)file_get_contents($root . '/api/providers/lazada.php');
$amazonSource = (string)file_get_contents($root . '/api/providers/amazon.php');
$registrySource = (string)file_get_contents($root . '/api/providers/product/ProductProviderRegistry.php');
$serviceSource = (string)file_get_contents($root . '/api/providers/product/ProductService.php');
scrappa_check(strpos($marketplaceSearch, 'providers/scrappa.php') === false, 'marketplace_search has no Scrappa include');
scrappa_check(strpos($marketplaceSearch, 'providers/lazada.php') === false, 'marketplace_search has no Lazada include');
scrappa_check(strpos($marketplaceSearch, 'providers/amazon.php') === false, 'marketplace_search has no Amazon include');
scrappa_check(strpos($lazadaSource, 'scrappa.php') === false && strpos($lazadaSource, 'scrappa_request') === false, 'Lazada has no Scrappa dependency');
scrappa_check(strpos($amazonSource, 'scrappa.php') === false && strpos($amazonSource, 'scrappa_request') === false, 'Amazon has no Scrappa dependency');
scrappa_check(strpos($registrySource, 'scrappa.php') === false, 'registry does not include Scrappa');
scrappa_check(strpos($serviceSource, 'scrappa.php') === false, 'ProductService does not include Scrappa');

echo 'SCRAPPA BLOCK TESTS (local mocks only): ' . ($count - count($failures)) . '/' . $count . " passed\n";
if ($failures) {
    echo "FAILED:\n- " . implode("\n- ", $failures) . "\n";
    exit(1);
}
echo "PASSED (no live API tests)\n";
