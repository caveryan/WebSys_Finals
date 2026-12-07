<?php

require_once __DIR__ . '/ProviderStateStore.php';

class ProviderResponseCache
{
    private $store;
    private $ttl;

    public function __construct(ProviderStateStore $store = null, $ttl = null)
    {
        $this->store = $store ? $store : new ProviderStateStore();
        if ($ttl === null) {
            $envTtl = getenv('PRODUCT_PROVIDER_CACHE_TTL');
            $this->ttl = $envTtl !== false && is_numeric($envTtl) ? max(1, (int)$envTtl) : 300;
        } else $this->ttl = max(1, (int)$ttl);
    }

    public static function key($provider, $query, $page = 1, array $filters = array(), array $parameters = array(), $operation = 'search')
    {
        $normalizedQuery = strtolower(preg_replace('/\s+/', ' ', trim((string)$query)));
        ksort($filters);
        ksort($parameters);
        $payload = array(
            'provider' => strtolower((string)$provider),
            'operation' => $operation,
            'query' => $normalizedQuery,
            'page' => max(1, (int)$page),
            'filters' => self::normalizeForKey($filters),
            'parameters' => self::normalizeForKey($parameters)
        );
        $json = json_encode($payload);
        return hash('sha256', $json === false ? serialize($payload) : $json);
    }

    public function get($provider, $cacheKey)
    {
        $name = $this->cacheName($provider, $cacheKey);
        $entry = $this->store->read($name);
        if (!$entry) return array('hit' => false, 'data' => null, 'cached' => true);

        if (!isset($entry['expires_at']) || !isset($entry['data'])) return array('hit' => false, 'data' => null, 'cached' => true);
        if ((int)$entry['expires_at'] <= time()) return array('hit' => false, 'data' => null, 'cached' => true, 'expired' => true);
        if (!is_array($entry['data'])) return array('hit' => false, 'data' => null, 'cached' => true, 'corrupted' => true);

        // Only cache successful, non-error product responses.
        if (empty($entry['success'])) return array('hit' => false, 'data' => null, 'cached' => true);
        return array('hit' => true, 'data' => $entry['data'], 'cached' => true, 'live' => false, 'provider' => strtolower((string)$provider));
    }

    public function set($provider, $cacheKey, $data, $ttl = null)
    {
        if (!is_array($data)) return false;
        if (!empty($data['success']) && (isset($data['products']) && is_array($data['products']))) {
            // fine
        } elseif (!empty($data['success'])) {
            // Cache any successful non-error payload, but never auth/quota errors.
        } else {
            return false;
        }

        $ttl = $ttl === null ? $this->ttl : max(1, (int)$ttl);
        $name = $this->cacheName($provider, $cacheKey);
        $path = $this->store->path($name);
        $entry = array(
            'success' => true,
            'data' => $data,
            'cached_at' => time(),
            'expires_at' => time() + $ttl,
            'provider' => strtolower((string)$provider),
            'cached' => true,
            'live' => false
        );
        $json = json_encode($entry);
        if ($json === false) return false;
        if (!is_dir($this->store->getStorageDir())) @mkdir($this->store->getStorageDir(), 0755, true);
        return @file_put_contents($path, $json, LOCK_EX) !== false;
    }

    public function clear($provider, $cacheKey = null)
    {
        $provider = strtolower((string)$provider);
        if ($cacheKey !== null) {
            $path = $this->store->path($this->cacheName($provider, $cacheKey));
            return !is_file($path) || @unlink($path);
        }
        $dir = $this->store->getStorageDir();
        if (!is_dir($dir)) return true;
        $files = glob($dir . DIRECTORY_SEPARATOR . 'cache_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $provider) . '_*.json');
        if (!is_array($files)) return true;
        foreach ($files as $file) @unlink($file);
        return true;
    }

    private function cacheName($provider, $cacheKey)
    {
        return 'cache_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', strtolower((string)$provider)) . '_' . preg_replace('/[^a-zA-Z0-9]/', '', $cacheKey);
    }

    private static function normalizeForKey($value)
    {
        if (is_array($value)) {
            $out = array();
            foreach ($value as $key => $item) $out[$key] = self::normalizeForKey($item);
            ksort($out);
            return $out;
        }
        return $value;
    }
}
