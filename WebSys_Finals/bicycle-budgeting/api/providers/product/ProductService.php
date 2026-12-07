<?php

require_once __DIR__ . '/ProductProvider.php';
require_once __DIR__ . '/ProductProviderRegistry.php';
require_once __DIR__ . '/ProviderException.php';
require_once __DIR__ . '/ProviderStateStore.php';
require_once __DIR__ . '/ProviderQuotaManager.php';
require_once __DIR__ . '/ProviderRateLimiter.php';
require_once __DIR__ . '/ProviderResponseCache.php';
require_once __DIR__ . '/ProviderValidation.php';

class ProductService
{
    private $registry;

    public function __construct(ProductProviderRegistry $registry = null)
    {
        $this->registry = $registry ? $registry : ProductProviderRegistry::fromEnvironment();
    }

    public function getRegistry()
    {
        return $this->registry;
    }

    public function search($providerName, array $criteria)
    {
        $providerName = ProviderValidation::normalize($providerName);
        try {
            if (ProviderValidation::isBlocked($providerName)) return self::error('provider_disabled', 'Provider is permanently disabled.', $providerName);
            if (!ProviderValidation::isValidName($providerName)) return self::error('invalid_provider', 'Invalid provider.', $providerName);
            $provider = $this->registry->getProvider($providerName);
            if (!$provider) return self::error('unknown_provider', 'Unknown provider.', $providerName);
            if (!$this->registry->isEnabled($providerName)) return self::error('disabled', $provider->getName() . ' is disabled. No paid fallback.', $providerName);
            if (!$provider->isAvailable()) return self::error('missing_credentials', $provider->getName() . ' is unavailable; configure credentials. No paid fallback.', $providerName);

            $availability = $provider->getAvailability();
            $mode = !empty($availability['anonymous_read_allowed']) && empty($availability['credentials_configured']) ? 'anonymous' : '';
            $operation = 'search';
            $cache = new ProviderResponseCache();
            $cacheKey = ProviderResponseCache::key(
                $providerName,
                isset($criteria['query']) ? $criteria['query'] : (isset($criteria['q']) ? $criteria['q'] : ''),
                isset($criteria['page']) ? $criteria['page'] : 1,
                array(),
                $criteria,
                $operation
            );

            $cached = $cache->get($providerName, $cacheKey);
            if (!empty($cached['hit'])) {
                $result = $cached['data'];
                $result['cached'] = true;
                $result['live'] = false;
                return $result;
            }

            $rate = new ProviderRateLimiter();
            $rateCheck = $rate->checkAndRecord($providerName, $operation, $mode);
            if (empty($rateCheck['allowed'])) return self::error(isset($rateCheck['error_type']) ? $rateCheck['error_type'] : 'rate_limited', isset($rateCheck['message']) ? $rateCheck['message'] : 'Provider rate limit reached.', $providerName);

            $quota = new ProviderQuotaManager();
            $quotaCheck = $quota->reserve($providerName, $operation, 1, $mode);
            if (empty($quotaCheck['allowed'])) return self::error(isset($quotaCheck['error_type']) ? $quotaCheck['error_type'] : 'quota_exhausted', isset($quotaCheck['message']) ? $quotaCheck['message'] : 'Provider quota exhausted.', $providerName);

            // No automatic fallback and no duplicate fan-out.
            $result = $provider->search($criteria);
            if (!is_array($result)) $result = self::error('unexpected_response', 'Provider returned an unexpected result.', $providerName);
            $success = !empty($result['success']);
            $quota->recordResult($providerName, $success, $operation, 1, $mode);

            if (isset($result['products']) && is_array($result['products'])) {
                $normalizedProducts = $result['products'];
                $normalizedCount = count($normalizedProducts);
                $result['normalized_result_count'] = $normalizedCount;
                $result['normalized_before_filtering_count'] = $normalizedCount;
                $result['products'] = self::filterProducts($normalizedProducts, $criteria);
                $result['product_service_returned_count'] = count($result['products']);
                $result['filtered_out_count'] = max(0, $normalizedCount - count($result['products']));
                $result['normalized_result_count'] = count($result['products']);
                $result['provider_warnings'] = isset($result['warnings']) && is_array($result['warnings']) ? $result['warnings'] : array();
            }
            $result['provider'] = isset($result['provider']) ? $result['provider'] : $provider->getName();
            $result['cached'] = false;
            $result['live'] = $success;
            if (isset($result['status'])) $result['status'] = (int)$result['status'];

            if ($success) $cache->set($providerName, $cacheKey, $result);
            return $result;
        } catch (ProviderException $error) {
            error_log($providerName . ' provider error type=' . $error->errorType);
            return self::error($error->errorType, $error->getMessage(), $providerName);
        } catch (Exception $error) {
            error_log($providerName . ' provider exception: ' . $this->safeMessage($error->getMessage()));
            return self::error('provider_exception', 'Provider request failed safely.', $providerName);
        }
    }

    private static function error($type, $message, $provider)
    {
        return array('success' => false, 'error_type' => $type, 'message' => $message, 'provider' => $provider, 'products' => array(), 'cached' => false, 'live' => false);
    }

    private function safeMessage($message)
    {
        $message = preg_replace('/(Authorization|Bearer|X-API-KEY|X-Access-Key|X-Secret-Key|api[_-]?key|token|secret|password)\s*[:=]\s*\S+/i', '$1: [redacted]', (string)$message);
        return substr($message, 0, 300);
    }

    public static function filterProducts(array $products, array $criteria = array())
    {
        $query = self::criterion($criteria, array('query', 'q', 'keyword'));
        $brand = self::criterion($criteria, array('brand', 'brandFilter'));
        $category = self::criterion($criteria, array('category', 'component_category', 'component'));
        $source = self::criterion($criteria, array('source', 'marketplace_source', 'provider'));

        $minPrice = self::numericCriterion($criteria, array('min_price', 'min', 'price_min', 'appliedPriceMin'));
        $maxPrice = self::numericCriterion($criteria, array('max_price', 'max', 'price_max', 'max_budget', 'maxBudget'));

        $filtered = array();
        foreach ($products as $product) {
            if (!is_array($product)) continue;

            if ($query !== '') {
                $haystack = strtolower(implode(' ', array(
                    self::field($product, 'product_name'), self::field($product, 'title'), self::field($product, 'name'),
                    self::field($product, 'brand'), self::field($product, 'component_category'), self::field($product, 'merchant'), self::field($product, 'marketplace_source')
                )));
                if (!self::queryMatches($haystack, $query)) continue;
            }

            if ($brand !== '') {
                $brandText = strtolower(self::field($product, 'brand') . ' ' . self::field($product, 'title') . ' ' . self::field($product, 'name'));
                if (strpos($brandText, strtolower($brand)) === false) continue;
            }

            if ($category !== '' && stripos(self::field($product, 'component_category'), $category) === false) continue;
            if ($source !== '' && stripos(self::field($product, 'marketplace_source') . ' ' . self::field($product, 'provider'), $source) === false) continue;

            $price = self::price($product);
            if ($minPrice !== null) {
                if ($price === null || $price < $minPrice) continue;
            }
            if ($maxPrice !== null) {
                if ($price === null || $price > $maxPrice) continue;
            }

            $filtered[] = $product;
        }

        return self::dedupe($filtered);
    }

    public static function sortProducts(array $products, $sort = 'relevance')
    {
        if ($sort === 'price_asc') {
            usort($products, array('ProductService', 'comparePriceAsc'));
        } elseif ($sort === 'price_desc') {
            usort($products, array('ProductService', 'comparePriceDesc'));
        } elseif ($sort === 'name') {
            usort($products, array('ProductService', 'compareName'));
        }
        return $products;
    }

    public static function comparePriceAsc(array $a, array $b)
    {
        $pa = self::price($a); $pb = self::price($b);
        if ($pa === null && $pb === null) return 0;
        if ($pa === null) return 1;
        if ($pb === null) return -1;
        if ($pa == $pb) return 0;
        return $pa < $pb ? -1 : 1;
    }

    public static function comparePriceDesc(array $a, array $b)
    {
        $pa = self::price($a); $pb = self::price($b);
        if ($pa === null && $pb === null) return 0;
        if ($pa === null) return 1; // nulls last, matching asc
        if ($pb === null) return -1;
        if ($pa == $pb) return 0;
        return $pa > $pb ? -1 : 1;
    }

    public static function compareName(array $a, array $b)
    {
        return strcmp(self::field($a, 'product_name'), self::field($b, 'product_name'));
    }

    public static function price(array $product)
    {
        foreach (array('price', 'extracted_price', 'listPrice') as $key) {
            if (!isset($product[$key])) continue;
            if (is_numeric($product[$key])) return (float)$product[$key];
            if (is_string($product[$key])) {
                $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $product[$key]));
                if ($clean !== '' && is_numeric($clean)) return (float)$clean;
            }
        }
        return null;
    }

    public static function dedupe(array $products)
    {
        $seen = array();
        $out = array();
        foreach ($products as $product) {
            if (!is_array($product)) continue;
            $key = '';
            $provider = self::field($product, 'provider');
            $id = self::field($product, 'product_identifier');
            if ($id === '') $id = self::field($product, 'id');
            $url = self::field($product, 'product_url');
            if ($url === '') $url = self::field($product, 'url');

            if ($id !== '') $key = 'id:' . $provider . ':' . $id;
            elseif ($url !== '') $key = 'url:' . $url;
            else $key = 'name:' . strtolower(self::field($product, 'product_name') . '|' . self::field($product, 'brand') . '|' . self::field($product, 'merchant'));

            if ($key !== '' && isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[] = $product;
        }
        return $out;
    }

    private static function field(array $product, $key)
    {
        return isset($product[$key]) && (is_string($product[$key]) || is_numeric($product[$key])) ? (string)$product[$key] : '';
    }

    private static function queryMatches($haystack, $query)
    {
        $haystack = strtolower($haystack);
        $query = strtolower(trim((string)$query));
        if ($query === '') return true;
        if (strpos($haystack, $query) !== false) return true;
        $terms = preg_split('/[^a-z0-9]+/i', $query, -1, PREG_SPLIT_NO_EMPTY);
        $meaningfulTerms = array();
        foreach ($terms as $term) {
            if (!in_array($term, array('bicycle', 'bicycles', 'bike', 'bikes', 'part', 'parts'), true)) $meaningfulTerms[] = $term;
        }
        if (!$meaningfulTerms) return false;
        foreach ($meaningfulTerms as $term) {
            if (strpos($haystack, $term) !== false) return true;
        }
        return false;
    }

    private static function criterion(array $criteria, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($criteria[$key]) && trim((string)$criteria[$key]) !== '') return trim((string)$criteria[$key]);
        }
        return '';
    }

    private static function numericCriterion(array $criteria, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($criteria[$key]) && $criteria[$key] !== '' && is_numeric($criteria[$key])) return (float)$criteria[$key];
        }
        return null;
    }
}
