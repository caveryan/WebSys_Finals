<?php

class ProductResult
{
    public static function normalize(array $item, $providerName = '', $source = '')
    {
        $identifier = '';
        foreach (array('id', 'item_id', 'product_id', 'asin', 'sku', 'sku_id') as $key) {
            if (isset($item[$key]) && (is_string($item[$key]) || is_numeric($item[$key])) && trim((string)$item[$key]) !== '') {
                $identifier = trim((string)$item[$key]);
                break;
            }
        }

        $name = '';
        foreach (array('name', 'title', 'product_name', 'itemName') as $key) {
            if (isset($item[$key]) && (is_string($item[$key]) || is_numeric($item[$key])) && trim((string)$item[$key]) !== '') {
                $name = trim((string)$item[$key]);
                break;
            }
        }

        $brand = ProductResult::textValue(isset($item['brand']) ? $item['brand'] : null, array('name', 'brand', 'title'));
        if ($brand === '' && isset($item['brand_name']) && is_string($item['brand_name'])) $brand = trim($item['brand_name']);
        if ($brand === '' && isset($item['manufacturer']) && (is_string($item['manufacturer']) || is_numeric($item['manufacturer']))) $brand = trim((string)$item['manufacturer']);

        $category = ProductResult::textValue(isset($item['category']) ? $item['category'] : null, array('name', 'title', 'label'));
        if ($category === '' && isset($item['component_key']) && is_string($item['component_key']) && trim($item['component_key']) !== '') $category = trim($item['component_key']);
        if ($category === '' && isset($item['category_path']) && is_array($item['category_path']) && count($item['category_path'])) {
            $last = $item['category_path'][count($item['category_path']) - 1];
            $category = ProductResult::textValue($last, array('name', 'title'));
        }
        if ($category === '' && isset($item['product_type']) && is_string($item['product_type'])) $category = trim($item['product_type']);

        $price = ProductResult::extractPrice($item);
        $currency = ProductResult::extractCurrency($item);
        $image = ProductResult::extractImage($item);
        $merchant = ProductResult::extractMerchant($item);
        $marketplace = '';
        foreach (array('marketplace_source', 'source', 'marketplace', 'merchant', 'merchant_name', 'merchant_slug', 'shop') as $key) {
            if (isset($item[$key]) && (is_string($item[$key]) || is_numeric($item[$key])) && trim((string)$item[$key]) !== '') {
                $marketplace = trim((string)$item[$key]);
                break;
            }
        }

        $url = '';
        foreach (array('url', 'link', 'product_url', 'affiliateLink') as $key) {
            if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') {
                $candidate = trim($item[$key]);
                if (self::safeHttpUrl($candidate)) { $url = $candidate; break; }
                if ($key === 'affiliateLink' && strpos($candidate, '/') === 0 && self::safeHttpUrl('https://www.amazon.com' . $candidate)) { $url = 'https://www.amazon.com' . $candidate; break; }
            }
        }

        return array(
            'product_name' => $name,
            'brand' => $brand,
            'component_category' => $category,
            'price' => $price,
            'currency' => $currency,
            'image' => $image,
            'merchant' => $merchant,
            'marketplace_source' => $marketplace !== '' ? $marketplace : ($source !== '' ? $source : $providerName),
            'product_url' => $url,
            'provider' => $providerName,
            'product_identifier' => $identifier,
            // Backwards-compatible aliases used by existing marketplace product cards
            'name' => $name,
            'title' => $name,
            'image_url' => $image,
            'url' => $url,
            'source' => $marketplace !== '' ? $marketplace : ($source !== '' ? $source : $providerName),
            'id' => $identifier,
            'item_id' => $identifier,
            'sku_id' => $identifier
        );
    }

    public static function textValue($value, array $keys = array('name', 'title', 'value', 'label'))
    {
        if (is_string($value) || is_numeric($value)) {
            $text = trim((string)$value);
            return $text !== '' ? $text : '';
        }
        if (is_array($value)) {
            foreach ($keys as $key) {
                if (isset($value[$key]) && (is_string($value[$key]) || is_numeric($value[$key]))) {
                    $text = trim((string)$value[$key]);
                    if ($text !== '') return $text;
                }
            }
        }
        return '';
    }

    public static function extractPrice(array $item)
    {
        // Sale price wins when present and valid (e.g. Zikkio); missing/invalid is not zero.
        if (array_key_exists('sale_price', $item)) {
            $sale = ProductResult::priceValue($item['sale_price']);
            if ($sale !== null && $sale >= 0) return $sale;
        }

        foreach (array('price', 'extracted_price', 'current_price', 'list_price', 'listPrice', 'regular_price') as $key) {
            if (!array_key_exists($key, $item)) continue;
            $parsed = ProductResult::priceValue($item[$key]);
            if ($parsed !== null && $parsed >= 0) return $parsed;
        }
        return null;
    }

    public static function priceValue($value)
    {
        if (is_array($value)) {
            foreach (array('amount', 'value', 'price', 'extracted_price') as $nestedKey) {
                if (isset($value[$nestedKey]) && (is_numeric($value[$nestedKey]) || is_string($value[$nestedKey]))) {
                    $parsed = ProductResult::numericPrice($value[$nestedKey]);
                    if ($parsed !== null) return $parsed;
                }
            }
            return null;
        }
        return ProductResult::numericPrice($value);
    }

    public static function numericPrice($value)
    {
        if (is_numeric($value)) {
            $number = (float)$value;
            return is_finite($number) ? $number : null;
        }
        if (!is_string($value)) return null;

        $value = trim($value);
        if ($value === '') return null;

        // Numeric string directly.
        if (is_numeric($value)) {
            $number = (float)$value;
            return is_finite($number) ? $number : null;
        }

        // Currency-wrapped value like PHP 1,234.50 / RM507.00 / $1,234.50.
        // Do not guess locale-specific decimal separators.
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', $value));
        if ($clean === '' || !is_numeric($clean)) return null;
        $number = (float)$clean;
        return is_finite($number) ? $number : null;
    }

    public static function extractCurrency(array $item)
    {
        foreach (array('currency', 'currency_code', 'listPriceCurrency', 'price_currency') as $key) {
            if (isset($item[$key]) && is_string($item[$key]) && trim($item[$key]) !== '') return strtoupper(trim($item[$key]));
        }
        foreach (array('price', 'listPrice', 'regular_price', 'sale_price') as $key) {
            if (isset($item[$key]) && is_array($item[$key])) {
                foreach (array('currency', 'price_currency', 'currency_code') as $nestedKey) {
                    if (isset($item[$key][$nestedKey]) && is_string($item[$key][$nestedKey]) && trim($item[$key][$nestedKey]) !== '') return strtoupper(trim($item[$key][$nestedKey]));
                }
            }
        }
        return '';
    }

    public static function extractImage(array $item)
    {
        foreach (array('image', 'image_url', 'thumbnail', 'imageUrl') as $key) {
            if (isset($item[$key]) && is_string($item[$key]) && self::safeHttpUrl(trim($item[$key]))) return trim($item[$key]);
        }
        foreach (array('images', 'image_urls') as $key) {
            if (isset($item[$key]) && is_array($item[$key])) {
                foreach ($item[$key] as $image) {
                    if (is_string($image) && self::safeHttpUrl(trim($image))) return trim($image);
                    if (is_array($image)) {
                        foreach (array('url', 'link', 'src', 'image_url') as $nestedKey) {
                            if (isset($image[$nestedKey]) && is_string($image[$nestedKey]) && self::safeHttpUrl(trim($image[$nestedKey]))) return trim($image[$nestedKey]);
                        }
                    }
                }
            }
        }
        return '';
    }

    public static function safeHttpUrl($url)
    {
        if (!is_string($url) || trim($url) === '') return false;
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['scheme']) || !isset($parts['host'])) return false;
        return in_array(strtolower($parts['scheme']), array('http', 'https'), true);
    }

    public static function extractMerchant(array $item)
    {
        foreach (array('merchant_name', 'merchant', 'seller_name', 'seller', 'shop_name', 'shop') as $key) {
            if (isset($item[$key])) {
                $text = ProductResult::textValue($item[$key], array('name', 'title', 'id', 'shop_name'));
                if ($text !== '') return $text;
            }
        }
        return '';
    }
}
