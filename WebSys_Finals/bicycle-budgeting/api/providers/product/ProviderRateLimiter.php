<?php

require_once __DIR__ . '/ProviderStateStore.php';

class ProviderRateLimiter
{
    private $store;

    public function __construct(ProviderStateStore $store = null)
    {
        $this->store = $store ? $store : new ProviderStateStore();
    }

    public function limits($provider, $mode = '')
    {
        switch (strtolower((string)$provider)) {
            case 'buywhere':
                $perMinute = $mode === 'anonymous' ? 60 : 10;
                return array('per_minute' => $perMinute, 'minimum_interval_seconds' => 0, 'provider_documented' => true, 'note' => 'BuyWhere per-minute + daily; account tier unverified.');
            case 'searchapi':
                return array('per_minute' => 0, 'minimum_interval_seconds' => 0, 'provider_documented' => false, 'note' => '100 free; provider hourly percentage exists; not invented locally.');
            case 'ecomsource':
                return array('per_minute' => 0, 'minimum_interval_seconds' => 1, 'provider_documented' => true, 'note' => 'Wait ~1 second per credit; no invented per-minute limit.');
            case 'zikkio':
                return array('per_minute' => 120, 'minimum_interval_seconds' => 0, 'provider_documented' => true, 'note' => '120 calls/minute/account.');
            default:
                return array('per_minute' => 0, 'minimum_interval_seconds' => 0, 'provider_documented' => false, 'note' => 'No documented limit.');
        }
    }

    public function checkAndRecord($provider, $operation = 'search', $mode = '')
    {
        $provider = strtolower((string)$provider);
        $limits = $this->limits($provider, $mode);
        $perMinute = (int)$limits['per_minute'];
        $minInterval = (float)$limits['minimum_interval_seconds'];
        $now = microtime(true);
        $windowStart = $now - 60;
        $name = 'rate_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $provider);

        $update = $this->store->update($name, function ($state) use ($provider, $operation, $perMinute, $minInterval, $now, $windowStart) {
            $events = isset($state['events']) && is_array($state['events']) ? $state['events'] : array();
            $clean = array();
            foreach ($events as $event) {
                if (is_array($event) && isset($event['at']) && (float)$event['at'] >= $windowStart) $clean[] = $event;
            }

            $retryAfter = 0;
            if ($minInterval > 0 && count($clean)) {
                $last = $clean[count($clean) - 1];
                $elapsed = $now - (float)$last['at'];
                if ($elapsed < $minInterval) $retryAfter = $minInterval - $elapsed;
            }

            if ($perMinute > 0 && count($clean) >= $perMinute) {
                $retryAfter = max($retryAfter, 60 - ($now - (float)$clean[0]['at']));
                $state['events'] = $clean;
                return array('state' => $state, 'result' => array('allowed' => false, 'error_type' => 'rate_limited', 'message' => 'Local provider rate limit reached.', 'retry_after' => max(0, $retryAfter)));
            }

            if ($retryAfter > 0) {
                $state['events'] = $clean;
                return array('state' => $state, 'result' => array('allowed' => false, 'error_type' => 'rate_limited', 'message' => 'Minimum request interval not met.', 'retry_after' => $retryAfter));
            }

            $clean[] = array('at' => $now, 'provider' => $provider, 'operation' => $operation);
            $state['events'] = $clean;
            return array('state' => $state, 'result' => array('allowed' => true));
        });

        if (empty($update['success'])) return array('allowed' => false, 'error_type' => 'storage_error', 'message' => 'Rate limiter storage failed.');
        return isset($update['result']) && is_array($update['result']) ? $update['result'] : array('allowed' => false);
    }
}
