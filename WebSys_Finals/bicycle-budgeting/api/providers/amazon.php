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
    return array(
        'success' => false,
        'message' => 'Amazon integration is disabled.',
        'error_type' => 'disabled',
        'products' => array()
    );
}
