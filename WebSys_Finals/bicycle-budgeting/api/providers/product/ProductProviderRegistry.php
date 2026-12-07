<?php

require_once __DIR__ . '/ProductProvider.php';
require_once __DIR__ . '/ProviderValidation.php';

class ProductProviderRegistry
{
    private $providers = array();
    private $disabled = array();

    public function register(ProductProvider $provider, $name = null)
    {
        if (ProviderValidation::isBlocked($name)) return false;
        if (strpos(strtolower(get_class($provider)), 'scrappa') !== false) return false;
        if ($name !== null) {
            $key = ProviderValidation::normalize($name);
        } else {
            $key = ProviderValidation::normalize($provider->getName());
        }
        if (!ProviderValidation::isValidName($key) || ProviderValidation::isBlocked($key)) return false;
        $this->providers[$key] = $provider;
        return true;
    }

    public function setEnabled($name, $enabled)
    {
        $key = ProviderValidation::normalize($name);
        if (ProviderValidation::isBlocked($key) || !ProviderValidation::isValidName($key)) return false;
        if (!isset($this->providers[$key])) return false;
        if ($enabled) unset($this->disabled[$key]);
        else $this->disabled[$key] = true;
        return true;
    }

    public function isEnabled($name)
    {
        $key = ProviderValidation::normalize($name);
        return ProviderValidation::isValidName($key) && !ProviderValidation::isBlocked($key) && isset($this->providers[$key]) && empty($this->disabled[$key]);
    }

    public function getProvider($name)
    {
        $key = ProviderValidation::normalize($name);
        if (!ProviderValidation::isValidName($key) || ProviderValidation::isBlocked($key)) return null;
        return isset($this->providers[$key]) ? $this->providers[$key] : null;
    }

    public function all()
    {
        return $this->providers;
    }

    public function availableProviders()
    {
        $available = array();
        foreach ($this->providers as $name => $provider) {
            if (empty($this->disabled[$name]) && $provider->isAvailable()) $available[$name] = $provider;
        }
        return $available;
    }

    public function availabilityReport()
    {
        $report = array();
        foreach ($this->providers as $name => $provider) {
            $report[$name] = $provider->getAvailability();
            $report[$name]['free_limits'] = $provider->getFreeLimits();
        }
        return $report;
    }

    public static function fromEnvironment(array $overrides = array())
    {
        require_once __DIR__ . '/BuyWhereProductProvider.php';
        require_once __DIR__ . '/SearchApiProductProvider.php';
        require_once __DIR__ . '/EcomsourceProductProvider.php';

        $registry = new ProductProviderRegistry();

        $buyWherePrivate = ProductProviderRegistry::loadPrivateConfig(
            isset($overrides['buywhere']['private_config']) ? $overrides['buywhere']['private_config'] : (ProductProviderRegistry::env('BUYWHERE_PRIVATE_CONFIG') !== '' ? ProductProviderRegistry::env('BUYWHERE_PRIVATE_CONFIG') : 'C:/xampp/private/buywhere.php')
        );
        $buyWhereKey = '';
        if (isset($overrides['buywhere']['api_key']) && is_string($overrides['buywhere']['api_key'])) $buyWhereKey = trim($overrides['buywhere']['api_key']);
        if ($buyWhereKey === '') $buyWhereKey = ProductProviderRegistry::env('BUYWHERE_API_KEY');
        if ($buyWhereKey === '' && isset($buyWherePrivate['api_key']) && is_string($buyWherePrivate['api_key'])) $buyWhereKey = trim($buyWherePrivate['api_key']);

        $buyWhereBase = '';
        if (isset($overrides['buywhere']['base_url']) && is_string($overrides['buywhere']['base_url'])) $buyWhereBase = trim($overrides['buywhere']['base_url']);
        if ($buyWhereBase === '') $buyWhereBase = ProductProviderRegistry::env('BUYWHERE_BASE_URL');
        if ($buyWhereBase === '' && isset($buyWherePrivate['base_url']) && is_string($buyWherePrivate['base_url'])) $buyWhereBase = trim($buyWherePrivate['base_url']);
        if ($buyWhereBase === '') $buyWhereBase = 'https://api.buywhere.ai';

        $registry->register(new BuyWhereProductProvider(array(
            'enabled' => isset($overrides['buywhere']['enabled']) ? $overrides['buywhere']['enabled'] : true,
            'api_key' => $buyWhereKey,
            'base_url' => $buyWhereBase,
            'allow_anonymous' => !empty($overrides['buywhere']['allow_anonymous']) || ProductProviderRegistry::envBool('BUYWHERE_ALLOW_ANONYMOUS', false)
        )), 'buywhere');

        $searchApiPrivatePath = isset($overrides['searchapi']['private_config']) && is_string($overrides['searchapi']['private_config']) && trim($overrides['searchapi']['private_config']) !== ''
            ? $overrides['searchapi']['private_config']
            : 'C:/xampp/private/searchapi.php';
        $searchApiPrivate = ProductProviderRegistry::loadPrivateConfig($searchApiPrivatePath);
        $searchApiKey = ProductProviderRegistry::env('SEARCHAPI_API_KEY');
        if ($searchApiKey === '') $searchApiKey = ProductProviderRegistry::searchApiKeyFromPrivateConfig($searchApiPrivate);
        if ($searchApiKey === '' && isset($overrides['searchapi']['api_key']) && is_string($overrides['searchapi']['api_key'])) $searchApiKey = trim($overrides['searchapi']['api_key']);
        $searchApiBase = ProductProviderRegistry::env('SEARCHAPI_BASE_URL');
        if ($searchApiBase === '' && isset($searchApiPrivate['base_url']) && is_string($searchApiPrivate['base_url'])) $searchApiBase = trim($searchApiPrivate['base_url']);
        if ($searchApiBase === '' && isset($overrides['searchapi']['base_url']) && is_string($overrides['searchapi']['base_url'])) $searchApiBase = trim($overrides['searchapi']['base_url']);
        if ($searchApiBase === '') $searchApiBase = 'https://www.searchapi.io';
        $registry->register(new SearchApiProductProvider(array(
            'enabled' => true,
            'api_key' => $searchApiKey,
            'base_url' => $searchApiBase,
            'engine' => 'google_shopping',
            'gl' => 'ph',
            'hl' => 'en'
        )), 'searchapi');
        $registry->setEnabled('searchapi', true);

        $ecomsourceEnabled = isset($overrides['ecomsource']['enabled']) ? $overrides['ecomsource']['enabled'] : ProductProviderRegistry::envBool('ECOMSOURCE_ENABLED', false);
        $registry->register(new EcomsourceProductProvider(array(
            'enabled' => $ecomsourceEnabled,
            'access_key' => isset($overrides['ecomsource']['access_key']) ? $overrides['ecomsource']['access_key'] : ProductProviderRegistry::env('ECOMSOURCE_ACCESS_KEY'),
            'secret_key' => isset($overrides['ecomsource']['secret_key']) ? $overrides['ecomsource']['secret_key'] : ProductProviderRegistry::env('ECOMSOURCE_SECRET_KEY'),
            'base_url' => isset($overrides['ecomsource']['base_url']) ? $overrides['ecomsource']['base_url'] : (ProductProviderRegistry::env('ECOMSOURCE_BASE_URL') !== '' ? ProductProviderRegistry::env('ECOMSOURCE_BASE_URL') : 'https://api.ecomsource.ai/api/v1')
        )), 'ecomsource');
        $registry->setEnabled('ecomsource', !empty($ecomsourceEnabled));

        // Zikkio is intentionally not registered in this Marketplace integration.

        return $registry;
    }

    public static function loadPrivateConfig($path)
    {
        if (!is_string($path) || trim($path) === '' || !is_file($path) || !is_readable($path)) return array();
        try {
            $settings = require $path;
            if (is_array($settings)) return $settings;
            if (is_string($settings) && trim($settings) !== '') return array('api_key' => trim($settings));
            return array();
        } catch (Exception $error) {
            error_log('Private provider config could not be loaded.');
            return array();
        }
    }

    public static function searchApiKeyFromPrivateConfig(array $settings)
    {
        foreach (array('api_key', 'apiKey', 'key', 'searchapi_api_key', 'SEARCHAPI_API_KEY') as $key) {
            if (isset($settings[$key]) && is_string($settings[$key]) && trim($settings[$key]) !== '') return trim($settings[$key]);
        }
        if (isset($settings['searchapi']) && is_array($settings['searchapi'])) return ProductProviderRegistry::searchApiKeyFromPrivateConfig($settings['searchapi']);
        return '';
    }

    public static function env($key)
    {
        $value = getenv($key);
        return $value === false ? '' : trim((string)$value);
    }

    public static function envBool($key, $default)
    {
        $value = getenv($key);
        if ($value === false || trim((string)$value) === '') return $default;
        return in_array(strtolower(trim((string)$value)), array('1', 'true', 'yes', 'on'), true);
    }
}
