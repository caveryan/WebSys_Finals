<?php

function amazon_product_field($product, $keys, $default = null)
{
    foreach ($keys as $key) {
        if (isset($product[$key])) {
            return $product[$key];
        }
    }

    return $default;
}

function amazon_product_text($value, $default = '')
{
    if (is_string($value) || is_numeric($value)) {
        $text = trim((string)$value);
        return $text !== '' ? $text : $default;
    }

    if (is_array($value)) {
        foreach (array('name', 'title', 'value', 'label') as $key) {
            if (isset($value[$key]) && (is_string($value[$key]) || is_numeric($value[$key]))) {
                return trim((string)$value[$key]);
            }
        }
    }

    return $default;
}

function amazon_search_products($settings, $keyword, $page = 1)
{
    if (empty($settings['enabled'])) {
        return array(
            'success' => false,
            'message' => 'Amazon integration is disabled.'
        );
    }

    $baseUrl = rtrim(trim(isset($settings['base_url']) ? $settings['base_url'] : ''), '/');
    $apiKey = trim(isset($settings['api_key']) ? $settings['api_key'] : '');

    if ($baseUrl === '' || $apiKey === '') {
        return array(
            'success' => false,
            'message' => 'Scrappa is not configured. Set SCRAPPA_API_KEY in the PHP environment or config/marketplace.local.php.'
        );
    }

    $keyword = trim($keyword);

    if ($keyword === '') {
        return array(
            'success' => false,
            'message' => 'Enter a search keyword.'
        );
    }

    if (!function_exists('curl_init')) {
        return array(
            'success' => false,
            'message' => 'PHP cURL is not enabled in XAMPP.'
        );
    }

    if (preg_match('#/api$#i', $baseUrl)) {
        $endpoint = $baseUrl . '/amazon/search';
    } else {
        $endpoint = $baseUrl . '/api/amazon/search';
    }

    $url = $endpoint . '?' . http_build_query(array(
        'query' => $keyword,
        'domain' => 'amazon.com',
        'page' => max(1, (int)$page)
    ));

    $ch = curl_init($url);

    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array(
            'X-API-KEY: ' . $apiKey,
            'Accept: application/json'
        ),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true
    ));

    $response = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false) {
        return array(
            'success' => false,
            'message' => 'Amazon connection failed: ' . $error
        );
    }

    $data = json_decode($response, true);

    if (!is_array($data)) {
        return array(
            'success' => false,
            'message' => 'Scrappa returned an invalid Amazon response.'
        );
    }

    if ($status < 200 || $status >= 300 || empty($data['success'])) {
        return array(
            'success' => false,
            'message' => isset($data['message'])
                ? $data['message']
                : 'Scrappa Amazon request failed. HTTP ' . $status
        );
    }

    $responseData = isset($data['data']) && is_array($data['data'])
        ? $data['data']
        : array();
    $meta = isset($data['meta']) && is_array($data['meta'])
        ? $data['meta']
        : array();

    if (!isset($responseData['results']) || !is_array($responseData['results'])) {
        return array(
            'success' => false,
            'message' => 'Scrappa returned an unexpected Amazon results format.'
        );
    }

    $defaultCurrency = isset($meta['currency'])
        ? $meta['currency']
        : (isset($responseData['currency']) ? $responseData['currency'] : 'USD');
    if (trim((string)$defaultCurrency) === '') {
        $defaultCurrency = 'USD';
    }
    $products = array();

    foreach ($responseData['results'] as $product) {
        if (!is_array($product)) {
            continue;
        }

        $rawPrice = amazon_product_field(
            $product,
            array('price', 'extracted_price', 'current_price'),
            0
        );

        if (is_array($rawPrice)) {
            $rawPrice = amazon_product_field(
                $rawPrice,
                array('amount', 'value', 'price'),
                0
            );
        }

        $image = amazon_product_text(
            amazon_product_field($product, array('image', 'image_url', 'thumbnail'), ''),
            ''
        );
        $images = amazon_product_field($product, array('images'), array());

        if (!is_array($images)) {
            $images = $image !== '' ? array($image) : array();
        }

        $seller = amazon_product_field($product, array('seller_name', 'seller', 'merchant'), '');

        $products[] = array(
            'item_id' => amazon_product_text(
                amazon_product_field($product, array('asin', 'item_id', 'product_id', 'id'), '')
            ),
            'sku_id' => amazon_product_text(
                amazon_product_field($product, array('sku_id', 'asin'), '')
            ),
            'title' => amazon_product_text(
                amazon_product_field($product, array('title', 'name', 'product_name'), ''),
                'Unnamed product'
            ),
            'brand' => amazon_product_text(
                amazon_product_field($product, array('brand', 'manufacturer'), ''),
                'No Brand'
            ),
            'image' => $image,
            'images' => $images,
            'price' => $rawPrice,
            'original_price' => amazon_product_field(
                $product,
                array('original_price', 'list_price', 'was_price'),
                null
            ),
            'currency' => amazon_product_text(
                amazon_product_field($product, array('currency', 'price_currency'), $defaultCurrency),
                $defaultCurrency
            ),
            'rating' => amazon_product_field($product, array('rating', 'stars'), null),
            'review_count' => amazon_product_field($product, array('review_count', 'reviews'), 0),
            'sold_count' => amazon_product_field($product, array('sold_count'), 0),
            'seller' => $seller,
            'seller_id' => amazon_product_text(
                amazon_product_field($product, array('seller_id'), '')
            ),
            'shop_id' => '',
            'location' => amazon_product_text(
                amazon_product_field($product, array('location', 'country'), 'Amazon.com')
            ),
            'in_stock' => amazon_product_field($product, array('in_stock', 'available'), true),
            'url' => amazon_product_text(
                amazon_product_field($product, array('url', 'product_url', 'link'), '')
            ),
            'badges' => array(),
            'is_sponsored' => !empty($product['is_sponsored']),
            'compatibility' => isset($product['compatibility']) ? $product['compatibility'] : array(),
            'source' => 'Amazon'
        );
    }

    return array(
        'success' => true,
        'query' => isset($responseData['query']) ? $responseData['query'] : $keyword,
        'currency' => $defaultCurrency,
        'products' => $products,
        'total_results' => count($products),
        'page' => max(1, (int)$page)
    );
}
