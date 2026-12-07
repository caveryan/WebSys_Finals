<?php

function scrappa_request($endpoint, $params, $apiKey, $marketplace)
{
    $query = http_build_query($params);
    $url = $endpoint . ($query !== '' ? '?' . $query : '');

    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => array(
            'X-API-KEY: ' . $apiKey,
            'Accept: application/json'
        ),
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 3,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'BicycleBudgeting/1.0',
        CURLOPT_ENCODING => ''
    ));

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $curlErrno = (int)curl_errno($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        error_log('Scrappa ' . $marketplace . ' network error: errno=' . $curlErrno . ' message=' . scrappa_safe_log($curlError));
        return array(
            'success' => false,
            'error_type' => 'network',
            'message' => 'Marketplace connection failed. Check network access and try again.',
            'status' => $status
        );
    }

    $data = json_decode($response, true);
    $responseMessage = scrappa_response_message($data, $response);
    $errorType = scrappa_error_type($status, $data, $responseMessage);

    if (($status < 200 || $status >= 300 || (is_array($data) && isset($data['success']) && !$data['success'])) ) {
        $safeMessage = scrappa_public_message($responseMessage);
        error_log(
            'Scrappa ' . $marketplace . ' request failed: http=' . $status .
            ' type=' . $errorType .
            ($safeMessage !== '' ? ' message=' . scrappa_safe_log($safeMessage) : '')
        );

        return array(
            'success' => false,
            'error_type' => $errorType,
            'message' => scrappa_user_message($marketplace, $status, $errorType, $safeMessage),
            'status' => $status
        );
    }

    return array(
        'success' => true,
        'status' => $status,
        'data' => $data,
        'raw' => $response
    );
}

function scrappa_response_message($data, $raw)
{
    if (is_array($data)) {
        foreach (array('message', 'error', 'detail', 'title') as $key) {
            if (isset($data[$key]) && (is_string($data[$key]) || is_numeric($data[$key]))) {
                return trim((string)$data[$key]);
            }
        }
        if (isset($data['errors']) && is_array($data['errors'])) {
            $parts = array();
            foreach ($data['errors'] as $error) {
                if (is_string($error) || is_numeric($error)) {
                    $parts[] = trim((string)$error);
                } elseif (is_array($error)) {
                    foreach (array('message', 'detail', 'title') as $key) {
                        if (isset($error[$key]) && (is_string($error[$key]) || is_numeric($error[$key]))) {
                            $parts[] = trim((string)$error[$key]);
                        }
                    }
                }
            }
            if ($parts) return implode('; ', $parts);
        }
    }

    if (is_string($raw)) {
        $trimmed = trim($raw);
        if ($trimmed !== '' && $trimmed[0] !== '<') {
            return substr($trimmed, 0, 500);
        }
    }

    return '';
}

function scrappa_public_message($message)
{
    $message = trim((string)$message);
    $message = preg_replace('/\s+/', ' ', $message);
    // Never relay credentials or sensitive headers in API-provided text.
    $message = preg_replace('/(X-API-KEY|Authorization|Bearer|api[_-]?key|token|secret|password)\s*[:=]\s*\S+/i', '$1: [redacted]', $message);
    return substr($message, 0, 300);
}

function scrappa_safe_log($message)
{
    return scrappa_public_message($message);
}

function scrappa_error_type($status, $data, $responseMessage)
{
    $haystack = strtolower($responseMessage);
    if (is_array($data)) {
        $haystack .= ' ' . strtolower(json_encode($data));
    }

    if ($status === 401) return 'authentication';
    if ($status === 429) return 'rate_limit';
    if ($status === 400 || $status === 422) return 'invalid_request';
    if ($status >= 500) return 'server';
    if ($status === 403) {
        if (strpos($haystack, 'unsupported') !== false || strpos($haystack, 'marketplace') !== false || strpos($haystack, 'not enabled') !== false || strpos($haystack, 'not allowed') !== false) {
            return 'unsupported_marketplace';
        }
        return 'permission_subscription';
    }
    return 'request_failed';
}

function scrappa_user_message($marketplace, $status, $errorType, $safeMessage)
{
    switch ($errorType) {
        case 'authentication':
            $base = 'Scrappa authentication failed. Verify SCRAPPA_API_KEY is loaded and the key is valid in the Scrappa dashboard.';
            break;
        case 'permission_subscription':
            $base = 'Scrappa forbids this request. Check account permissions, subscription, credits, and access for this marketplace.';
            break;
        case 'unsupported_marketplace':
            $base = 'Scrappa forbids this marketplace. Check that ' . $marketplace . ' access is enabled for the account.';
            break;
        case 'rate_limit':
            $base = 'Scrappa rate limit reached. Wait and retry, or check account usage limits.';
            break;
        case 'invalid_request':
            $base = 'Scrappa rejected the request parameters. Check query, country/domain, and pagination.';
            break;
        case 'server':
            $base = 'Scrappa server error. Try again later.';
            break;
        default:
            $base = 'Scrappa request failed. HTTP ' . (int)$status . '.';
            break;
    }

    if ($safeMessage !== '') {
        return $base . ' ' . $safeMessage;
    }
    return $base;
}
