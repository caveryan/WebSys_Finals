<?php

class ProviderValidation
{
    public static $defaultMarketplaceProvider = 'searchapi';
    public static $marketplaceProviders = array('searchapi', 'buywhere', 'ecomsource');
    public static $blockedProviders = array('scrappa');

    public static function normalize($name)
    {
        if ($name === null || is_array($name) || is_object($name) || is_resource($name) || is_bool($name)) return '';
        if (!is_scalar($name)) return '';
        return strtolower(trim((string)$name));
    }

    public static function isValidName($name)
    {
        $name = self::normalize($name);
        return $name !== '' && preg_match('/^[a-z][a-z0-9_-]{0,63}$/', $name) === 1;
    }

    public static function isBlocked($name)
    {
        return self::normalize($name) === 'scrappa';
    }

    public static function isAllowed($name, array $allowed)
    {
        $name = self::normalize($name);
        return self::isValidName($name) && !self::isBlocked($name) && in_array($name, $allowed, true);
    }

    public static function requestedName($value, $isSet, $default = 'searchapi')
    {
        $default = self::normalize($default);
        if (!$isSet) return $default;
        if (is_string($value) && trim($value) === '') return $default;
        return self::normalize($value);
    }
}
