<?php

require_once __DIR__ . '/ProviderStateStore.php';

class ProviderQuotaManager
{
    private $store;

    public function __construct(ProviderStateStore $store = null)
    {
        $this->store = $store ? $store : new ProviderStateStore();
    }

    public function rules($provider, $mode = '')
    {
        $provider = strtolower((string)$provider);
        switch ($provider) {
            case 'buywhere':
                $anonymous = $mode === 'anonymous';
                return array(
                    'period' => 'daily',
                    'limit' => $anonymous ? 1000 : 10000,
                    'local_limit' => $anonymous ? 1000 : 10000,
                    'quota_consumed_per_attempt' => 1,
                    'failed_requests_not_charged' => true,
                    'provider_limits_verified' => false,
                    'provider_reset_verified' => true,
                    'note' => $anonymous ? 'Documented anonymous 1,000/day; account status unverified.' : 'Documented free-token 10,000/day; account status unverified.'
                );
            case 'searchapi':
                return array(
                    'period' => 'lifetime',
                    'limit' => 100,
                    'local_limit' => 100,
                    'quota_consumed_per_attempt' => 1,
                    'failed_requests_not_charged' => true,
                    'provider_limits_verified' => false,
                    'provider_reset_verified' => false,
                    'note' => '100 free requests; reset not documented; only successful searches are billable per provider.'
                );
            case 'ecomsource':
                return array(
                    'period' => 'daily',
                    'limit' => 10,
                    'local_limit' => 10,
                    'quota_consumed_per_attempt' => 1,
                    'failed_requests_not_charged' => false,
                    'provider_limits_verified' => false,
                    'provider_reset_verified' => false,
                    'note' => 'Free sandbox 10 credits/day; refresh=true costs 2; reset not documented.'
                );
            case 'zikkio':
                return array(
                    'period' => 'monthly',
                    'limit' => 5000,
                    'local_limit' => 5000,
                    'quota_consumed_per_attempt' => 1,
                    'failed_requests_not_charged' => false,
                    'provider_limits_verified' => false,
                    'provider_reset_verified' => false,
                    'note' => 'Free 5,000/month; reset not documented; every request counts.'
                );
            default:
                return array('period' => 'lifetime', 'limit' => 0, 'local_limit' => 0, 'quota_consumed_per_attempt' => 1, 'failed_requests_not_charged' => false, 'provider_limits_verified' => false, 'provider_reset_verified' => false, 'note' => 'No documented local limit.');
        }
    }

    public function reserve($provider, $operation = 'search', $quotaConsumed = 1, $mode = '')
    {
        $rules = $this->rules($provider, $mode);
        $period = $rules['period'];
        $periodKey = self::periodKey($period);
        $quotaConsumed = max(0, (int)$quotaConsumed);
        $limit = isset($rules['local_limit']) ? (int)$rules['local_limit'] : 0;

        $name = $this->stateName($provider, $period, $periodKey);
        $update = $this->store->update($name, function ($state) use ($operation, $quotaConsumed, $limit) {
            if (!isset($state['requests'])) $state['requests'] = 0;
            if (!isset($state['successful_requests'])) $state['successful_requests'] = 0;
            if (!isset($state['failed_requests'])) $state['failed_requests'] = 0;
            if (!isset($state['quota_consumed'])) $state['quota_consumed'] = 0;

            $current = (int)$state['quota_consumed'];
            if ($limit > 0 && $current + $quotaConsumed > $limit) {
                return array('state' => $state, 'result' => array('allowed' => false, 'error_type' => 'quota_exhausted', 'message' => 'Local provider quota exhausted.', 'known_remaining' => max(0, $limit - $current)));
            }

            $state['requests'] = (int)$state['requests'] + 1;
            $state['quota_consumed'] = $current + $quotaConsumed;
            $state['updated_at'] = gmdate('c');
            $state['operation'] = $operation;
            return array('state' => $state, 'result' => array('allowed' => true, 'known_remaining' => null));
        });

        if (empty($update['success'])) return array('allowed' => false, 'error_type' => 'storage_error', 'message' => 'Quota tracking storage failed.');
        $result = isset($update['result']) && is_array($update['result']) ? $update['result'] : array('allowed' => false);
        $result['period'] = $period;
        $result['period_key'] = $periodKey;
        $result['provider_remaining_known'] = false;
        $result['provider_limits_verified'] = !empty($rules['provider_limits_verified']);
        return $result;
    }

    public function recordResult($provider, $success, $operation = 'search', $quotaConsumed = 1, $mode = '', $releaseIfFailed = null)
    {
        $rules = $this->rules($provider, $mode);
        $period = $rules['period'];
        $periodKey = self::periodKey($period);
        $name = $this->stateName($provider, $period, $periodKey);
        $success = (bool)$success;
        $quotaConsumed = max(0, (int)$quotaConsumed);
        if ($releaseIfFailed === null) $releaseIfFailed = !empty($rules['failed_requests_not_charged']);

        $update = $this->store->update($name, function ($state) use ($success, $operation, $quotaConsumed, $releaseIfFailed) {
            if (!isset($state['successful_requests'])) $state['successful_requests'] = 0;
            if (!isset($state['failed_requests'])) $state['failed_requests'] = 0;
            if (!isset($state['quota_consumed'])) $state['quota_consumed'] = 0;
            if ($success) $state['successful_requests'] = (int)$state['successful_requests'] + 1;
            else {
                $state['failed_requests'] = (int)$state['failed_requests'] + 1;
                if ($releaseIfFailed) $state['quota_consumed'] = max(0, (int)$state['quota_consumed'] - $quotaConsumed);
            }
            $state['last_result'] = $success ? 'success' : 'failed';
            $state['last_operation'] = $operation;
            $state['updated_at'] = gmdate('c');
            return array('state' => $state, 'result' => true);
        });

        return !empty($update['success']);
    }

    public function usage($provider, $mode = '')
    {
        $rules = $this->rules($provider, $mode);
        $period = $rules['period'];
        $periodKey = self::periodKey($period);
        $data = $this->store->read($this->stateName($provider, $period, $periodKey));
        return array(
            'provider' => strtolower((string)$provider),
            'period' => $period,
            'period_key' => $periodKey,
            'requests' => isset($data['requests']) ? (int)$data['requests'] : 0,
            'successful_requests' => isset($data['successful_requests']) ? (int)$data['successful_requests'] : 0,
            'failed_requests' => isset($data['failed_requests']) ? (int)$data['failed_requests'] : 0,
            'quota_consumed' => isset($data['quota_consumed']) ? (int)$data['quota_consumed'] : 0,
            'local_limit' => isset($rules['local_limit']) ? (int)$rules['local_limit'] : 0,
            'known_remaining' => null,
            'provider_remaining_known' => false,
            'provider_limits_verified' => !empty($rules['provider_limits_verified']),
            'provider_reset_verified' => !empty($rules['provider_reset_verified'])
        );
    }

    public static function periodKey($period)
    {
        if ($period === 'daily') return gmdate('Y-m-d');
        if ($period === 'monthly') return gmdate('Y-m');
        if ($period === 'minute') return gmdate('Y-m-d-H-i');
        if ($period === 'hour') return gmdate('Y-m-d-H');
        return 'lifetime';
    }

    private function stateName($provider, $period, $periodKey)
    {
        return 'quota_' . strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string)$provider)) . '_' . $period . '_' . $periodKey;
    }
}
