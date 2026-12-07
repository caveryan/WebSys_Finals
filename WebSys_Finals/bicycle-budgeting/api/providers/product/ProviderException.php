<?php

class ProviderException extends Exception
{
    public $errorType;
    public $status;
    public $provider;

    public function __construct($message, $errorType = 'provider_error', $status = 0, $provider = '', $previous = null)
    {
        $this->errorType = $errorType;
        $this->status = (int)$status;
        $this->provider = $provider;
        parent::__construct($message, (int)$status, $previous);
    }

    public static function safe($message, $errorType = 'provider_error', $status = 0, $provider = '', $previous = null)
    {
        $safe = trim((string)$message);
        $safe = preg_replace('/Authorization\s*:\s*Bearer\s+\S+/i', 'Authorization: [redacted]', $safe);
        $safe = preg_replace('/Authorization\s*:\s*\S+/i', 'Authorization: [redacted]', $safe);
        $safe = preg_replace('/Bearer\s+\S+/i', 'Bearer [redacted]', $safe);
        $safe = preg_replace('/(X-API-KEY|X-Access-Key|X-Secret-Key|api[_-]?key|access[_-]?key|secret[_-]?key|token|secret|password)\s*[:=]\s*\S+/i', '$1: [redacted]', $safe);
        return new ProviderException(substr($safe, 0, 300), $errorType, $status, $provider, $previous);
    }
}
