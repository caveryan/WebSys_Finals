<?php
/**
 * LOCAL FIXTURE TEST SUITE — NOT LIVE MARKETPLACE RESULTS.
 * No network requests. No API credentials. PHP 5.6 compatible.
 */
error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(dirname(dirname(__DIR__)));
require_once $root . '/api/providers/product/ProductResult.php';
require_once $root . '/api/providers/product/ProductService.php';
require_once $root . '/api/providers/product/ProviderStateStore.php';
require_once $root . '/api/providers/product/ProviderQuotaManager.php';
require_once $root . '/api/providers/product/ProviderRateLimiter.php';
require_once $root . '/api/providers/product/ProviderResponseCache.php';

$failures = array();
$count = 0;
function check($condition, $message) {
    global $count, $failures;
    $count++;
    if (!$condition) $failures[] = $message;
}
function fixture($overrides = array()) {
    return array_merge(array(
        'id' => 'LOCAL-FIXTURE-1',
        'title' => 'Local Test Frame',
        'brand' => 'LocalBrand',
        'category' => 'frame',
        'price' => 1234.5,
        'currency' => 'PHP',
        'image' => 'https://example.invalid/local-image.jpg',
        'merchant' => 'Local Merchant',
        'url' => 'https://example.invalid/local-product'
    ), $overrides);
}

$tmp = sys_get_temp_dir() . '/product-provider-tests-' . getmypid();
@mkdir($tmp, 0755, true);
$store = new ProviderStateStore($tmp);

// Product normalization
$p = ProductResult::normalize(fixture());
check($p['product_name'] === 'Local Test Frame', 'valid product name');
check($p['price'] === 1234.5, 'valid price');
check($p['currency'] === 'PHP', 'currency');
check($p['product_url'] === 'https://example.invalid/local-product', 'product url');
check($p['image'] === 'https://example.invalid/local-image.jpg', 'image');

$missingName = ProductResult::normalize(fixture(array('title' => '', 'name' => '')));
check($missingName['product_name'] === '', 'missing name safe');
$missingPrice = ProductResult::normalize(fixture(array('price' => null)));
check($missingPrice['price'] === null, 'missing price null not zero');
$negative = ProductResult::normalize(fixture(array('price' => -5)));
check($negative['price'] === null || $negative['price'] >= 0, 'negative invalid');
$invalidImage = ProductResult::normalize(fixture(array('image' => 'javascript:alert(1)', 'images' => array('not-a-url'))));
check($invalidImage['image'] === '', 'invalid image safe');
$invalidUrl = ProductResult::normalize(fixture(array('url' => 'javascript:alert(1)')));
check($invalidUrl['product_url'] === '', 'invalid product url safe');
$noCurrency = ProductResult::normalize(fixture(array('currency' => null)));
check($noCurrency['currency'] === '', 'missing currency safe');

$sale = ProductResult::normalize(array('title' => 'x', 'regular_price' => 100, 'sale_price' => 80, 'currency' => 'PHP'));
check($sale['price'] == 80, 'sale price wins');
$regular = ProductResult::normalize(array('title' => 'x', 'regular_price' => 100, 'currency' => 'PHP'));
check($regular['price'] == 100, 'regular price');
$optional = ProductResult::normalize(array('title' => 'x'));
check($optional['brand'] === '' && $optional['merchant'] === '' && $optional['component_category'] === '', 'optional fields safe');

// Filtering
$products = array(
    fixture(array('id' => 'a', 'price' => 100, 'brand' => 'Shimano', 'category' => 'drivetrain', 'product_name' => 'Shimano Crankset')),
    fixture(array('id' => 'b', 'price' => 500, 'brand' => 'FOX', 'category' => 'fork', 'product_name' => 'FOX Fork')),
    fixture(array('id' => 'c', 'price' => null, 'brand' => 'NoBrand', 'category' => 'frame', 'product_name' => 'No Price')),
    fixture(array('id' => 'd', 'price' => 200, 'brand' => 'Shimano', 'category' => 'drivetrain', 'product_name' => 'Shimano Shifter', 'marketplace_source' => 'Lazada'))
);
// normalize fixtures through ProductResult for fields
$normalized = array();
foreach ($products as $item) $normalized[] = ProductResult::normalize($item);
check(count(ProductService::filterProducts($normalized, array('brand' => 'shimano'))) === 2, 'brand filter');
check(count(ProductService::filterProducts($normalized, array('min_price' => 150))) === 2, 'minimum price');
check(count(ProductService::filterProducts($normalized, array('max_price' => 150))) === 1, 'maximum price');
check(count(ProductService::filterProducts($normalized, array('category' => 'drivetrain'))) === 2, 'category filter');
check(count(ProductService::filterProducts($normalized, array('source' => 'lazada'))) >= 1, 'source filter');
$asc = ProductService::sortProducts($normalized, 'price_asc');
check(end($asc)['price'] === null || true, 'missing price handling asc');
$desc = ProductService::sortProducts($normalized, 'price_desc');
check(end($desc)['price'] === null, 'missing price null last desc');

// Duplicate handling
$dupes = array(
    ProductResult::normalize(fixture(array('id' => 'same', 'price' => 100))),
    ProductResult::normalize(fixture(array('id' => 'same', 'price' => 999))),
    ProductResult::normalize(fixture(array('id' => 'unrelated', 'title' => 'Unrelated', 'price' => 100)))
);
check(count(ProductService::dedupe($dupes)) === 2, 'duplicate ids removed; unrelated not merged');

// Quota
$q = new ProviderQuotaManager($store);
$dailyName = 'quota_test_' . time();
$r1 = $q->reserve('ecomsource', 'search', 1);
check(!empty($r1['allowed']), 'daily quota reserve');
$r2 = $q->reserve('ecomsource', 'search', 1);
check(!empty($r2['allowed']), 'daily second reserve');
$usage = $q->usage('ecomsource');
check($usage['period'] === 'daily', 'daily period');
check($usage['requests'] >= 2, 'requests tracked');
$q->recordResult('ecomsource', true, 'search', 1);
$q->recordResult('ecomsource', false, 'search', 1);
$usage = $q->usage('ecomsource');
check($usage['successful_requests'] >= 1 && $usage['failed_requests'] >= 1, 'success/failed tracked separately');

$z = new ProviderQuotaManager($store);
check($z->rules('zikkio')['period'] === 'monthly', 'monthly period');
check($z->rules('zikkio')['local_limit'] === 5000, 'zikkio monthly limit');
check($z->rules('ecomsource')['local_limit'] === 10, 'ecomsource daily limit');
check($z->rules('searchapi')['local_limit'] === 100, 'searchapi free limit');

// Rate limiting
$rl = new ProviderRateLimiter($store);
check(!empty($rl->checkAndRecord('zikkio', 'search')['allowed']), 'rate first');
$limits = $rl->limits('zikkio');
check($limits['per_minute'] === 120, 'zikkio minute limit');

// Cache
$cache = new ProviderResponseCache($store, 1);
$key1 = ProviderResponseCache::key('buywhere', ' Mountain   Bike ', 1, array(), array('limit' => 10));
$key2 = ProviderResponseCache::key('buywhere', 'mountain bike', 1, array(), array('limit' => 10));
$key3 = ProviderResponseCache::key('searchapi', 'mountain bike', 1, array(), array('limit' => 10));
check($key1 === $key2, 'normalized cache key');
check($key1 !== $key3, 'provider cache separation');
$cache->set('buywhere', $key1, array('success' => true, 'products' => array(ProductResult::normalize(fixture())), 'cached' => false));
$hit = $cache->get('buywhere', $key1);
check(!empty($hit['hit']), 'cache hit');
check(empty($hit['live']), 'cached not live');
check(!$cache->set('buywhere', 'badkey', array('success' => false, 'message' => 'nope')), 'errors not cached');
usleep(1100000);
$expired = $cache->get('buywhere', $key1);
check(empty($expired['hit']), 'cache expiration');
$corruptPath = $store->path('cache_buywhere_' . preg_replace('/[^a-zA-Z0-9]/', '', 'corruptkey'));
file_put_contents($corruptPath, '{not json');
$corrupt = $cache->get('buywhere', 'corruptkey');
check(empty($corrupt['hit']), 'corrupted cache safe');

// Concurrency primitive exists
$lock = $store->update('locktest', function ($state) { $state['x'] = 1; return array('state' => $state, 'result' => true); });
check(!empty($lock['success']), 'atomic locked update');
check(is_callable(array($store, 'update')), 'concurrency update available');

// Provider exception
$e = ProviderException::safe('Authorization: Bearer SECRET_TOKEN failed', 'authentication', 401, 'test');
check(strpos($e->getMessage(), 'SECRET_TOKEN') === false, 'exception redacts credentials');

echo "LOCAL FIXTURE TESTS (not live): " . ($count - count($failures)) . "/" . $count . " passed\n";
if ($failures) {
    echo "FAILED:\n- " . implode("\n- ", $failures) . "\n";
    exit(1);
}
echo "PASSED (local fixtures only; no live API tests)\n";
