<?php

require_once __DIR__ . '/AbstractProductProvider.php';
require_once __DIR__ . '/ProductResult.php';

/**
 * Ecomsource adapter. Product identifier enrichment ONLY; not keyword search.
 */
class EcomsourceProductProvider extends AbstractProductProvider
{
    protected $name = 'Ecomsource';

    public function isAvailable()
    {
        return $this->enabled() && $this->accessKey() !== '' && $this->secretKey() !== '';
    }

    protected function accessKey()
    {
        $configured = trim((string)$this->setting('access_key', ''));
        return $configured !== '' ? $configured : '';
    }

    protected function secretKey()
    {
        $configured = trim((string)$this->setting('secret_key', ''));
        return $configured !== '' ? $configured : '';
    }

    public function getAvailability()
    {
        return array(
            'available' => $this->isAvailable(),
            'provider' => $this->name,
            'credentials_configured' => $this->accessKey() !== '' && $this->secretKey() !== '',
            'purpose' => 'identifier_lookup_enrichment_only',
            'message' => $this->isAvailable() ? 'Ecomsource keys configured.' : 'Set Ecomsource X-Access-Key and X-Secret-Key.'
        );
    }

    public function getFreeLimits()
    {
        return array(
            'documented' => 'Free sandbox: 10 lookup credits/day; refresh=true costs 2; wait ~1 second per credit.',
            'credit_card_required' => false,
            'paid_overage_enabled' => false,
            'note' => 'Not unlimited; no paid plan use.'
        );
    }

    /**
     * Keyword search is intentionally unsupported.
     */
    public function search(array $criteria)
    {
        return array(
            'success' => false,
            'message' => 'Ecomsource does not support general keyword search in this adapter; use enrichByIdentifier.',
            'error_type' => 'unsupported_operation',
            'products' => array()
        );
    }

    public function enrichByIdentifier($identifier, $identifierType, $region = 'US')
    {
        if (!$this->isAvailable()) {
            return array('success' => false, 'message' => 'Ecomsource is not configured.', 'error_type' => 'configuration');
        }

        $identifier = trim((string)$identifier);
        $identifierType = strtolower(trim((string)$identifierType));
        if ($identifier === '' || !in_array($identifierType, array('asin', 'upc', 'ean', 'gtin', 'isbn'), true)) {
            return array('success' => false, 'message' => 'Valid identifier and identifierType required.', 'error_type' => 'invalid_request');
        }

        $region = strtoupper(trim((string)$region));
        if (!in_array($region, array('US', 'EU'), true)) $region = 'US'; // documented; PH not supported

        $body = json_encode(array(
            'identifier' => $identifier,
            'identifierType' => $identifierType,
            'region' => $region,
            'refresh' => false // never consume 2-credit refresh
        ));
        if ($body === false) return array('success' => false, 'message' => 'Could not encode request.', 'error_type' => 'invalid_request');

        $baseUrl = rtrim(trim((string)$this->setting('base_url', 'https://api.ecomsource.ai/api/v1')), '/');
        $headers = array(
            'X-Access-Key: ' . $this->accessKey(),
            'X-Secret-Key: ' . $this->secretKey(),
            'Content-Type: application/json',
            'Accept: application/json'
        );

        $result = $this->httpRequest($baseUrl . '/search/product', 'POST', $headers, $body);
        if (empty($result['success'])) return array('success' => false, 'message' => $result['message'], 'error_type' => isset($result['error_type']) ? $result['error_type'] : 'request_failed');

        $data = $result['data'];
        if (empty($data['success']) || (isset($data['status']) && $data['status'] === 'not_found')) {
            return array('success' => false, 'message' => 'Product not found.', 'error_type' => 'not_found', 'data' => $data);
        }

        $items = isset($data['data']) && is_array($data['data']) ? $data['data'] : array();
        $products = array();
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $flat = $item;
            if (isset($item['summary']) && is_array($item['summary'])) $flat = array_merge($item, $item['summary']);
            if (isset($item['asin'])) $flat['id'] = $item['asin'];
            if (isset($item['images']) && is_array($item['images'])) $flat['images'] = $item['images'];
            if (isset($item['summary']['listPriceCurrency']) && !isset($flat['listPriceCurrency'])) $flat['listPriceCurrency'] = $item['summary']['listPriceCurrency'];
            $products[] = ProductResult::normalize($flat, $this->name, 'Amazon');
        }

        return array('success' => true, 'products' => $products, 'raw' => $data, 'provider' => $this->name);
    }
}
