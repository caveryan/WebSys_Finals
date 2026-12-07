<?php

require_once __DIR__ . '/AbstractProductProvider.php';
require_once __DIR__ . '/ProductResult.php';

/**
 * BuyWhere adapter. Documented read endpoint only; not active until configured/tested.
 */
class BuyWhereProductProvider extends AbstractProductProvider
{
    protected $name = 'BuyWhere';

    public function isAvailable()
    {
        if (!$this->enabled()) return false;
        $key = $this->apiKey();
        $allowAnonymous = !empty($this->settings['allow_anonymous']);
        return $key !== '' || $allowAnonymous;
    }

    public function getAvailability()
    {
        return array(
            'available' => $this->isAvailable(),
            'provider' => $this->name,
            'credentials_configured' => $this->apiKey() !== '',
            'anonymous_read_allowed' => !empty($this->settings['allow_anonymous']),
            'message' => $this->isAvailable() ? 'BuyWhere ready; live coverage must be verified.' : 'Configure BuyWhere API key (or explicit anonymous read).'
        );
    }

    public function getFreeLimits()
    {
        return array(
            'documented' => 'Free key: 10 requests/minute, 10,000 requests/day; anonymous reads: 60 requests/minute, 1,000 requests/day.',
            'credit_card_required' => false,
            'paid_overage_enabled' => false,
            'note' => 'Actual account status must be checked in BuyWhere dashboard.'
        );
    }

    public function search(array $criteria)
    {
        if (!$this->isAvailable()) {
            return array('success' => false, 'message' => 'BuyWhere is not configured.', 'error_type' => 'configuration', 'products' => array());
        }

        $query = trim(isset($criteria['query']) ? (string)$criteria['query'] : (isset($criteria['q']) ? (string)$criteria['q'] : ''));
        if ($query === '') return array('success' => false, 'message' => 'Enter a search keyword.', 'error_type' => 'invalid_request', 'products' => array());

        $baseUrl = rtrim(trim((string)$this->setting('base_url', 'https://api.buywhere.ai')), '/');
        $limit = max(1, min(50, isset($criteria['limit']) ? (int)$criteria['limit'] : 10));
        $page = max(1, isset($criteria['page']) ? (int)$criteria['page'] : 1);
        $params = array(
            'q' => $query,
            'limit' => $limit,
            'offset' => ($page - 1) * $limit,
            'deliver_to' => isset($criteria['country_code']) && trim((string)$criteria['country_code']) !== '' ? strtoupper(trim((string)$criteria['country_code'])) : 'PH'
        );

        $headers = array('Accept: application/json');
        if ($this->apiKey() !== '') $headers[] = 'Authorization: Bearer ' . $this->apiKey();

        $result = $this->httpRequest($baseUrl . '/v1/products/search?' . http_build_query($params), 'GET', $headers);
        if (empty($result['success'])) {
            return array('success' => false, 'message' => $result['message'], 'error_type' => isset($result['error_type']) ? $result['error_type'] : 'request_failed', 'status' => isset($result['status']) ? (int)$result['status'] : 0, 'raw_result_count' => 0, 'normalized_result_count' => 0, 'products' => array());
        }

        $data = $result['data'];
        $items = array();
        if (isset($data['data']) && is_array($data['data'])) $items = $data['data'];
        elseif (isset($data['products']) && is_array($data['products'])) $items = $data['products'];
        elseif (isset($data['results']) && is_array($data['results'])) $items = $data['results'];

        $products = array();
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $products[] = ProductResult::normalize($item, $this->name, $this->name);
        }

        return array(
            'success' => true,
            'products' => $products,
            'page' => $page,
            'provider' => $this->name,
            'status' => isset($result['status']) ? (int)$result['status'] : 200,
            'raw_result_count' => count($items),
            'normalized_result_count' => count($products)
        );
    }
}
