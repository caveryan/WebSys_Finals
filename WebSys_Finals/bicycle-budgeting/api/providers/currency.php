<?php

function marketplace_currency_code($currency)
{
    $currency = trim((string)$currency);
    $aliases = array(
        '₱' => 'PHP',
        '$' => 'USD',
        'US$' => 'USD',
        'CA$' => 'CAD',
        'AU$' => 'AUD',
        'S$' => 'SGD',
        '€' => 'EUR',
        '£' => 'GBP',
        '¥' => 'JPY',
        'RMB' => 'CNY'
    );

    if (isset($aliases[$currency])) {
        return $aliases[$currency];
    }

    $currency = strtoupper($currency);

    if (preg_match('/\b([A-Z]{3})\b/', $currency, $matches)) {
        return $matches[1];
    }

    return $currency;
}

function marketplace_currency_rate_to_php($currency)
{
    static $rates = array();

    $currency = marketplace_currency_code($currency);

    if ($currency === 'PHP') {
        return 1.0;
    }

    if (!preg_match('/^[A-Z]{3}$/', $currency)) {
        return false;
    }

    if (array_key_exists($currency, $rates)) {
        return $rates[$currency];
    }

    if (!function_exists('curl_init')) {
        $rates[$currency] = false;
        return false;
    }

    $url = 'https://api.frankfurter.dev/v1/latest?' . http_build_query(array(
        'base' => $currency,
        'symbols' => 'PHP'
    ));
    $ch = curl_init($url);

    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => array('Accept: application/json'),
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_FOLLOWLOCATION => true
    ));

    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if ($response === false || $status < 200 || $status >= 300) {
        $rates[$currency] = false;
        return false;
    }

    $data = json_decode($response, true);
    $rate = isset($data['rates']['PHP']) ? (float)$data['rates']['PHP'] : 0;

    if ($rate <= 0) {
        $rates[$currency] = false;
        return false;
    }

    $rates[$currency] = $rate;
    return $rate;
}
