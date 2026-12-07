<?php

require_once __DIR__ . '/AbstractProductProvider.php';
require_once __DIR__ . '/ProductResult.php';
require_once __DIR__ . '/ProductService.php';

/**
 * Zikkio adapter. Authorized connected stores only; NOT public Shopee/Lazada discovery.
 */
class ZikkioProductProvider extends AbstractProductProvider
{
    protected $name = 'Zikkio';

    public function isAvailable()
    {
        return $this->enabled() && $this->apiKey() !== '' && trim((string)$this->setting('connection_id', '')) !== '';
    }

    public function getAvailability()
    {
        return array(
            'available' => $this->isAvailable(),
            'provider' => $this->name,
            'credentials_configured' => $this->apiKey() !== '',
            'connection_configured' => trim((string)$this->setting('connection_id', '')) !== '',
            'purpose' => 'authorized_connected_store_catalog_only',
            'message' => $this->isAvailable() ? 'Zikkio key + connection configured.' : 'Set Zikkio API key and authorized connection id.'
        );
    }

    public function getFreeLimits()
    {
        return array(
            'documented' => 'Free Developer plan: 5,000 calls/month, unlimited stores; 120 calls/minute/account.',
            'credit_card_required' => false,
            'paid_overage_enabled' => false,
            'note' => 'Requires authorized store connection; not public marketplace search.'
        );
    }

    /**
     * Connected-store catalog read. No public keyword search on Shopee/Lazada.
     */
    public function search(array $criteria)
    {
        if (!$this->isAvailable()) {
            return array('success' => false, 'message' => 'Zikkio connected store is not configured.', 'error_type' => 'configuration', 'products' => array());
        }

        $baseUrl = rtrim(trim((string)$this->setting('base_url', 'https://app.zikkio.com/api/v1')), '/');
        $connectionId = rawurlencode(trim((string)$this->setting('connection_id', '')));
        $limit = max(1, min(100, isset($criteria['limit']) ? (int)$criteria['limit'] : 50));
        $params = array('limit' => $limit);
        if (isset($criteria['cursor']) && trim((string)$criteria['cursor']) !== '') $params['cursor'] = trim((string)$criteria['cursor']);

        $headers = array(
            'Authorization: Bearer ' . $this->apiKey(),
            'Accept: application/json'
        );

        $result = $this->httpRequest($baseUrl . '/connections/' . $connectionId . '/products?' . http_build_query($params), 'GET', $headers);
        if (empty($result['success'])) {
            return array('success' => false, 'message' => $result['message'], 'error_type' => isset($result['error_type']) ? $result['error_type'] : 'request_failed', 'products' => array());
        }

        $data = $result['data'];
        $items = array();
        if (isset($data['data']) && is_array($data['data'])) $items = $data['data'];

        $products = array();
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $products[] = ProductResult::normalize($item, $this->name, 'Connected store');
        }

        // Optional keyword/category filtering happens locally via ProductService; no invented server keyword API.
        $query = trim(isset($criteria['query']) ? (string)$criteria['query'] : (isset($criteria['q']) ? (string)$criteria['q'] : ''));
        if ($query !== '') {
            $products = ProductService::filterProducts($products, array('query' => $query));
        }

        return array(
            'success' => true,
            'products' => $products,
            'next_cursor' => isset($data['next_cursor']) ? $data['next_cursor'] : null,
            'provider' => $this->name
        );
    }
}
