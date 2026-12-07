<?php

require_once __DIR__ . '/ProductProvider.php';

abstract class AbstractProductProvider implements ProductProvider
{
    protected $name = '';
    protected $settings = array();

    public function __construct(array $settings = array())
    {
        $this->settings = $settings;
    }

    public function getName()
    {
        return $this->name;
    }

    protected function setting($key, $default = '')
    {
        return array_key_exists($key, $this->settings) ? $this->settings[$key] : $default;
    }

    protected function env($key, $default = '')
    {
        $value = getenv($key);
        if ($value === false || trim((string)$value) === '') return $default;
        return trim((string)$value);
    }

    protected function apiKey()
    {
        $configured = trim((string)$this->setting('api_key', ''));
        if ($configured !== '') return $configured;
        return '';
    }

    protected function enabled()
    {
        if (array_key_exists('enabled', $this->settings)) return !empty($this->settings['enabled']);
        return true;
    }

    protected function httpRequest($url, $method = 'GET', array $headers = array(), $body = null, $timeout = 15)
    {
        if (!function_exists('curl_init')) {
            return array('success' => false, 'message' => 'PHP cURL is not enabled.', 'error_type' => 'configuration');
        }

        $ch = curl_init($url);
        $options = array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => (int)$timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT => 'BicycleBudgeting/1.0',
            CURLOPT_ENCODING => ''
        );
        if (strtoupper($method) === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body === null ? '' : $body;
        } else {
            $options[CURLOPT_HTTPGET] = true;
        }

        curl_setopt_array($ch, $options);
        try {
            $response = curl_exec($ch);
            $curlError = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        } catch (Exception $error) {
            $response = false;
            $curlError = $this->safeLog($error->getMessage());
            $status = 0;
        }
        curl_close($ch);

        if ($response === false) {
            error_log($this->name . ' network error: ' . $this->safeLog($curlError));
            return array('success' => false, 'message' => 'Provider connection failed.', 'error_type' => 'network', 'status' => $status);
        }

        $data = json_decode($response, true);
        if (!is_array($data)) {
            error_log($this->name . ' invalid JSON response; http=' . $status);
            return array('success' => false, 'message' => 'Provider returned invalid JSON.', 'error_type' => 'invalid_response', 'status' => $status, 'raw' => $response);
        }

        if ($status < 200 || $status >= 300) {
            $message = '';
            foreach (array('message', 'error', 'detail', 'title') as $key) {
                if (isset($data[$key]) && (is_string($data[$key]) || is_numeric($data[$key]))) { $message = trim((string)$data[$key]); break; }
            }
            $safeMessage = $this->safeLog($message);
            error_log($this->name . ' HTTP error=' . $status . ($safeMessage !== '' ? ' message=' . $safeMessage : ''));
            return array(
                'success' => false,
                'message' => $this->httpErrorMessage($status),
                'provider_message' => $safeMessage,
                'error_type' => $this->errorType($status),
                'status' => $status,
                'data' => $data
            );
        }

        return array('success' => true, 'status' => $status, 'data' => $data, 'raw' => $response);
    }

    protected function httpErrorMessage($status)
    {
        if ($status === 401) return 'Provider authentication failed.';
        if ($status === 403) return 'Provider access or permission restriction.';
        if ($status === 429) return 'Provider free quota or rate limit reached.';
        if ($status >= 500) return 'Provider server error.';
        return 'Provider request failed.';
    }

    protected function errorType($status)
    {
        if ($status === 401) return 'authentication';
        if ($status === 403) return 'permission';
        if ($status === 429) return 'quota_exhausted';
        if ($status >= 500) return 'server';
        return 'request_failed';
    }

    protected function safeLog($message)
    {
        $message = preg_replace('/\s+/', ' ', trim((string)$message));
        $message = preg_replace('/Authorization\s*:\s*Bearer\s+\S+/i', 'Authorization: [redacted]', $message);
        $message = preg_replace('/Authorization\s*:\s*\S+/i', 'Authorization: [redacted]', $message);
        $message = preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $message);
        $message = preg_replace('/(X-API-KEY|X-Access-Key|X-Secret-Key|api[_-]?key|access[_-]?key|secret[_-]?key|token|secret|password)\s*[:=]\s*\S+/i', '$1: [redacted]', $message);
        return substr($message, 0, 300);
    }

    public function isAvailable()
    {
        return false;
    }

    public function getAvailability()
    {
        return array('available' => $this->isAvailable(), 'provider' => $this->name);
    }

    public function search(array $criteria)
    {
        return array('success' => false, 'message' => $this->name . ' is not available.', 'products' => array());
    }
}
