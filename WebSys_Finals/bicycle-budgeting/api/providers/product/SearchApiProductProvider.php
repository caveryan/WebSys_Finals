<?php

require_once __DIR__ . '/AbstractProductProvider.php';
require_once __DIR__ . '/ProductResult.php';

/**
 * SearchApi primary adapter using Google Shopping.
 */
class SearchApiProductProvider extends AbstractProductProvider
{
    protected $name = 'SearchApi';

    public function isAvailable()
    {
        return $this->enabled() && $this->apiKey() !== '';
    }

    public function getAvailability()
    {
        return array(
            'available' => $this->isAvailable(),
            'provider' => $this->name,
            'credentials_configured' => $this->apiKey() !== '',
            'message' => $this->isAvailable() ? 'SearchApi key configured; live PH coverage not verified.' : 'SearchApi is not configured.'
        );
    }

    public function getFreeLimits()
    {
        return array(
            'documented' => '100 free requests; no credit card; limited, not unlimited.',
            'credit_card_required' => false,
            'paid_overage_enabled' => false,
            'note' => 'Then paid plans; do not exceed free quota.'
        );
    }

    public function search(array $criteria)
    {
        if (!$this->isAvailable()) {
            return array('success' => false, 'message' => 'SearchApi is not configured.', 'error_type' => 'configuration', 'products' => array());
        }

        $query = trim(isset($criteria['query']) ? (string)$criteria['query'] : (isset($criteria['q']) ? (string)$criteria['q'] : ''));
        if ($query === '') return array('success' => false, 'message' => 'Enter a search keyword.', 'error_type' => 'invalid_request', 'products' => array());

        $baseUrl = rtrim(trim((string)$this->setting('base_url', 'https://www.searchapi.io')), '/');
        $params = array(
            'engine' => 'google_shopping',
            'q' => $query,
            'api_key' => $this->apiKey(),
            'page' => max(1, isset($criteria['page']) ? (int)$criteria['page'] : 1),
            'gl' => 'ph',
            'hl' => 'en'
        );

        $result = $this->httpRequest($baseUrl . '/api/v1/search?' . http_build_query($params), 'GET', array('Accept: application/json'));
        if (empty($result['success'])) {
            return array('success' => false, 'message' => $result['message'], 'error_type' => isset($result['error_type']) ? $result['error_type'] : 'request_failed', 'products' => array());
        }

        $data = $result['data'];
        $items = array();
        $rawResultCount = 0;
        if (isset($data['shopping_results']) && is_array($data['shopping_results'])) {
            $items = $data['shopping_results'];
            $rawResultCount = count($items);
        } elseif (isset($data['organic_results']) && is_array($data['organic_results'])) {
            $items = $data['organic_results'];
            $rawResultCount = count($items);
        } elseif (isset($data['results']) && is_array($data['results'])) {
            $items = $data['results'];
            $rawResultCount = count($items);
        }

        $products = array();
        $recognizedResultCount = 0;
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $recognizedResultCount++;
            $products[] = ProductResult::normalize($item, $this->name, $this->name);
        }

        return array('success' => true, 'products' => $products, 'page' => $params['page'], 'provider' => $this->name, 'engine' => 'google_shopping', 'gl' => 'ph', 'hl' => 'en', 'raw_result_count' => $rawResultCount, 'recognized_result_count' => $recognizedResultCount, 'normalized_result_count' => count($products));
    }
}
