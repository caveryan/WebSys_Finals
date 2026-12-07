<?php

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(dirname(dirname(__DIR__)));
require_once $root . '/api/providers/product/ProductProvider.php';
require_once $root . '/api/providers/product/AbstractProductProvider.php';
require_once $root . '/api/providers/product/ProductResult.php';
require_once $root . '/api/providers/product/ProviderValidation.php';
require_once $root . '/api/providers/product/ProductProviderRegistry.php';
require_once $root . '/api/providers/product/SearchApiProductProvider.php';
require_once $root . '/api/providers/product/ProductService.php';
require_once $root . '/api/providers/product/ProviderQuotaManager.php';

$failures = array();
$count = 0;
function searchapi_check($condition, $message) {
    global $count, $failures;
    $count++;
    if (!$condition) $failures[] = $message;
}

class SearchApiPrimaryMockProvider extends SearchApiProductProvider
{
    public $networkCalls = 0;
    public $requestedUrl = '';
    public $requestedMethod = '';
    public $requestedHeaders = array();
    public $resultKey = 'organic_results';

    protected function httpRequest($url, $method = 'GET', array $headers = array(), $body = null, $timeout = 15)
    {
        $this->networkCalls++;
        $this->requestedUrl = $url;
        $this->requestedMethod = $method;
        $this->requestedHeaders = $headers;
        return array(
            'success' => true,
            'status' => 200,
            'data' => array(
                $this->resultKey => array(
                    array(
                        'title' => 'Local Fixture',
                        'price' => 100,
                        'currency' => 'PHP',
                        'link' => 'https://example.invalid/local-product',
                        'source' => 'Local Fixture Store',
                        'thumbnail' => 'https://example.invalid/local-image.jpg'
                    )
                )
            ),
            'raw' => '{}'
        );
    }
}

searchapi_check(ProviderValidation::$defaultMarketplaceProvider === 'searchapi', 'provider constant defaults to SearchApi');
searchapi_check(ProviderValidation::requestedName(null, false) === 'searchapi', 'missing provider defaults to SearchApi');
searchapi_check(ProviderValidation::requestedName('', true) === 'searchapi', 'empty provider defaults to SearchApi');
searchapi_check(ProviderValidation::isAllowed('searchapi', ProviderValidation::$marketplaceProviders), 'SearchApi passes provider validation');
searchapi_check(ProviderValidation::isAllowed('searchapi', array('searchapi')) && !ProviderValidation::isBlocked('searchapi'), 'SearchApi is not blocked');
searchapi_check(!ProviderValidation::isAllowed('scrappa', ProviderValidation::$marketplaceProviders), 'Scrappa is not allowed');
searchapi_check(!ProviderValidation::isAllowed('zikkio', ProviderValidation::$marketplaceProviders), 'Zikkio is not allowed');
searchapi_check(!ProviderValidation::isAllowed('ecomsource', array('searchapi')), 'Ecomsource is not a SearchApi alias');

$provider = new SearchApiPrimaryMockProvider(array(
    'enabled' => true,
    'api_key' => 'local-test-key',
    'base_url' => 'https://example.invalid',
    'engine' => 'amazon',
    'gl' => 'us',
    'hl' => 'fr'
));
$result = $provider->search(array(
    'query' => 'bicycle chain',
    'q' => 'bicycle chain',
    'page' => 2,
    'engine' => 'lazada_search',
    'lazada_domain' => 'www.lazada.com.ph',
    'gl' => 'us',
    'hl' => 'fr',
    'brand' => 'Shimano',
    'max_budget' => 500,
    'country_code' => 'PH'
));
$parts = parse_url($provider->requestedUrl);
$query = array();
parse_str(isset($parts['query']) ? $parts['query'] : '', $query);
searchapi_check($provider->networkCalls === 1, 'local mock receives one request');
searchapi_check($provider->requestedMethod === 'GET', 'Google Shopping uses GET');
searchapi_check($query['engine'] === 'google_shopping', 'engine is google_shopping');
searchapi_check($query['gl'] === 'ph', 'gl=ph');
searchapi_check($query['hl'] === 'en', 'hl=en');
searchapi_check($query['q'] === 'bicycle chain', 'query preserved');
searchapi_check((int)$query['page'] === 2, 'pagination preserved');
searchapi_check($query['api_key'] === 'local-test-key', 'private key is used in request');
searchapi_check(!isset($query['lazada_domain']), 'no Lazada domain is added');
searchapi_check($query['engine'] !== 'lazada_search' && $query['engine'] !== 'amazon', 'no alternate SearchApi engine');
searchapi_check(strpos(json_encode($result), 'local-test-key') === false, 'key is not exposed in result');
searchapi_check($result['engine'] === 'google_shopping' && $result['gl'] === 'ph' && $result['hl'] === 'en', 'response reports fixed Google Shopping locale');
searchapi_check($provider->getName() === 'SearchApi', 'provider name is SearchApi');
$availability = json_encode($provider->getAvailability());
searchapi_check(strpos($availability, 'local-test-key') === false, 'key is not exposed in availability');
searchapi_check($result['raw_result_count'] === 1 && $result['recognized_result_count'] === 1 && $result['normalized_result_count'] === 1, 'organic results are recognized and normalized');
$shoppingProvider = new SearchApiPrimaryMockProvider(array('enabled' => true, 'api_key' => 'local-test-key', 'base_url' => 'https://example.invalid'));
$shoppingProvider->resultKey = 'shopping_results';
$shoppingResult = $shoppingProvider->search(array('query' => 'bicycle', 'page' => 1));
searchapi_check($shoppingResult['raw_result_count'] === 1 && $shoppingResult['recognized_result_count'] === 1 && $shoppingResult['normalized_result_count'] === 1, 'Google Shopping shopping_results are recognized');
searchapi_check($shoppingResult['products'][0]['title'] === 'Local Fixture', 'shopping result title is normalized');
searchapi_check($shoppingResult['products'][0]['url'] === 'https://example.invalid/local-product', 'shopping result link is normalized');
searchapi_check($shoppingResult['products'][0]['image'] === 'https://example.invalid/local-image.jpg', 'shopping result thumbnail is normalized');
searchapi_check($shoppingResult['products'][0]['marketplace_source'] === 'Local Fixture Store', 'shopping result source is normalized');
searchapi_check($shoppingResult['products'][0]['price'] === 100.0, 'shopping result price is normalized');
$freeLimits = $provider->getFreeLimits();
searchapi_check(isset($freeLimits['credit_card_required']) && $freeLimits['credit_card_required'] === false, 'no credit card required');
searchapi_check(isset($freeLimits['paid_overage_enabled']) && $freeLimits['paid_overage_enabled'] === false, 'paid overage disabled');
$quotaManager = new ProviderQuotaManager();
$quotaRules = $quotaManager->rules('searchapi');
searchapi_check($quotaRules['local_limit'] === 100, 'SearchApi free local allowance is 100');
searchapi_check($quotaRules['quota_consumed_per_attempt'] === 1, 'one local unit per attempt');
searchapi_check($quotaRules['failed_requests_not_charged'] === true, 'failed SearchApi request does not consume local allowance');

$filteredProducts = array(
    array('product_name' => 'Carbon Bicycle Frame', 'brand' => 'LocalBrand', 'component_category' => 'frame', 'price' => 100, 'merchant' => 'Local Store', 'marketplace_source' => 'Local Store', 'provider' => 'searchapi'),
    array('product_name' => 'Rear Derailleur', 'brand' => 'LocalBrand', 'component_category' => 'drivetrain', 'price' => 200, 'merchant' => 'Local Store', 'marketplace_source' => 'Local Store', 'provider' => 'searchapi')
);
searchapi_check(count(ProductService::filterProducts($filteredProducts, array('query' => 'bicycle Mountain Bike Frame'))) === 1, 'composite query no longer requires full contiguous phrase');
searchapi_check(count(ProductService::filterProducts($filteredProducts, array('query' => 'bicycle Rear Derailleur'))) === 1, 'individual relevant search terms are honored');
searchapi_check(count(ProductService::filterProducts($filteredProducts, array('brand' => 'LocalBrand'))) === 2, 'brand filtering still works');
searchapi_check(count(ProductService::filterProducts($filteredProducts, array('query' => 'bicycle Frame', 'max_budget' => 150))) === 1, 'budget filtering still works');
searchapi_check(count(ProductService::filterProducts($filteredProducts, array('query' => 'bicycle Frame', 'category' => 'drivetrain'))) === 0, 'category filtering still works');
searchapi_check(count(ProductService::filterProducts($filteredProducts, array('query' => 'bicycle Frame', 'source' => 'Local Store'))) === 1, 'source filtering still works');
searchapi_check(count(ProductService::filterProducts(array(), array('query' => 'bicycle Frame'))) === 0, 'empty provider results stay empty');
searchapi_check(count(ProductService::filterProducts(array(array('product_name' => 'Local Fixture', 'price' => 100, 'provider' => 'searchapi')), array('query' => 'bicycle Frame'))) === 0, 'unrelated results are not fabricated');
searchapi_check(count(ProductService::filterProducts(array(array('product_name' => 'Carbon Frame', 'price' => 100, 'provider' => 'searchapi')), array('query' => 'bicycle Mountain Bike Frame'))) === 1, 'valid result is not rejected for missing optional fields');

$missing = new SearchApiPrimaryMockProvider(array('enabled' => true, 'api_key' => '', 'base_url' => 'https://example.invalid'));
$missingResult = $missing->search(array('query' => 'bicycle'));
searchapi_check($missing->networkCalls === 0, 'missing credentials sends no request');
searchapi_check(empty($missingResult['success']) && $missingResult['error_type'] === 'configuration', 'missing credentials handled safely');
searchapi_check(strpos(json_encode($missingResult), 'api_key') === false, 'missing credential response does not expose key field');

$temp = sys_get_temp_dir() . '/searchapi-primary-tests-' . getmypid();
if (!is_dir($temp)) @mkdir($temp, 0755, true);
$privatePath = $temp . '/searchapi.php';
$privateKey = 'private-fixture-key';
file_put_contents($privatePath, '<?php return array("api_key" => ' . var_export($privateKey, true) . ', "base_url" => "https://example.invalid");');
$oldEnvironmentKey = getenv('SEARCHAPI_API_KEY');
putenv('SEARCHAPI_API_KEY=');
$environment = ProductProviderRegistry::fromEnvironment(array(
    'buywhere' => array('enabled' => true, 'api_key' => '', 'private_config' => $temp . '/no-buywhere.php'),
    'searchapi' => array('private_config' => $privatePath),
    'ecomsource' => array('enabled' => false)
));
$searchApi = $environment->getProvider('searchapi');
searchapi_check($searchApi !== null && $searchApi->isAvailable(), 'private key activates SearchApi');
searchapi_check($environment->isEnabled('searchapi'), 'SearchApi is enabled');
$settingsProperty = new ReflectionProperty('AbstractProductProvider', 'settings');
$settingsProperty->setAccessible(true);
$settings = $settingsProperty->getValue($searchApi);
searchapi_check(isset($settings['api_key']) && $settings['api_key'] === $privateKey, 'private key loaded');
searchapi_check($settings['engine'] === 'google_shopping', 'private engine forced to Google Shopping');
searchapi_check($settings['gl'] === 'ph' && $settings['hl'] === 'en', 'private locale forced to ph/en');
searchapi_check(strpos(json_encode($searchApi->getAvailability()), $privateKey) === false, 'private key not exposed');
putenv('SEARCHAPI_API_KEY=environment-fixture-key');
$environmentWithEnv = ProductProviderRegistry::fromEnvironment(array(
    'buywhere' => array('enabled' => true, 'api_key' => '', 'private_config' => $temp . '/no-buywhere.php'),
    'searchapi' => array('private_config' => $privatePath),
    'ecomsource' => array('enabled' => false)
));
$envSearchApi = $environmentWithEnv->getProvider('searchapi');
$envSettings = $settingsProperty->getValue($envSearchApi);
searchapi_check(isset($envSettings['api_key']) && $envSettings['api_key'] === 'environment-fixture-key', 'environment key has first priority');
searchapi_check(file_get_contents($privatePath) === '<?php return array("api_key" => ' . var_export($privateKey, true) . ', "base_url" => "https://example.invalid");', 'existing private key file is not overwritten');
if ($oldEnvironmentKey === false) putenv('SEARCHAPI_API_KEY'); else putenv('SEARCHAPI_API_KEY=' . $oldEnvironmentKey);
@unlink($privatePath);
@rmdir($temp);

$searchApiEnvironment = ProductProviderRegistry::fromEnvironment(array(
    'buywhere' => array('enabled' => true, 'api_key' => 'local-buywhere-key', 'private_config' => $temp . '/no-buywhere.php'),
    'searchapi' => array('api_key' => 'local-searchapi-key', 'private_config' => $temp . '/no-searchapi.php'),
    'ecomsource' => array('enabled' => false, 'access_key' => 'local', 'secret_key' => 'local')
));
searchapi_check($searchApiEnvironment->getProvider('buywhere') !== null, 'BuyWhere remains registered for manual use');
searchapi_check(!$searchApiEnvironment->isEnabled('ecomsource'), 'Ecomsource remains inactive');
searchapi_check($searchApiEnvironment->getProvider('zikkio') === null, 'Zikkio remains unregistered');
searchapi_check($searchApiEnvironment->getProvider('scrappa') === null, 'Scrappa remains unregistered');
searchapi_check(!$searchApiEnvironment->isEnabled('scrappa'), 'Scrappa remains disabled');
searchapi_check($searchApiEnvironment->getProvider('searchapi') !== null, 'SearchApi remains registered');

$marketplaceSearch = (string)file_get_contents($root . '/api/marketplace_search.php');
$builder = (string)file_get_contents($root . '/assets/js/builder.js');
$providerValidation = (string)file_get_contents($root . '/api/providers/product/ProviderValidation.php');
searchapi_check(strpos($marketplaceSearch, 'ProviderValidation::$defaultMarketplaceProvider') !== false, 'marketplace uses central default');
searchapi_check(strpos($builder, "searchParams.set('provider', 'searchapi')") !== false, 'frontend uses SearchApi');
searchapi_check(strpos($builder, "searchParams.set('provider', 'buywhere')") === false, 'frontend does not select BuyWhere');
searchapi_check(strpos($providerValidation, "'scrappa'") !== false && strpos($providerValidation, "'zikkio'") === false, 'Scrappa blocked and Zikkio not allowed');

echo 'SEARCHAPI PRIMARY TESTS (local mocks only): ' . ($count - count($failures)) . '/' . $count . " passed\n";
if ($failures) {
    echo "FAILED:\n- " . implode("\n- ", $failures) . "\n";
    exit(1);
}
echo "PASSED (no live API tests)\n";
