<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Client;
use Qasimha\Config;
use Qasimha\Environment;
use Qasimha\Exception\ConfigurationException;

final class ClientFactory
{
    public const SECRET_KEY_PATTERN = '/^sk_(test|live)_[A-Za-z0-9]+$/';
    public const PUBLISHABLE_KEY_PATTERN = '/^pk_(test|live)_[A-Za-z0-9]+$/';

    public const TIMEOUT_MS = 15000;
    public const MAX_RETRIES = 1;

    private function __construct()
    {
    }

    public static function create(
        Settings $settings,
        ?Logger $logger = null,
        string $platformVersion = '',
        string $language = 'en'
    ): Client {
        $key = $settings->secretKey();
        if ($key === null) {
            throw new ConfigurationException(sprintf('No %s secret key is configured', $settings->environment()));
        }
        if (!self::keyMatchesEnvironment($key, $settings->environment())) {
            throw new ConfigurationException(sprintf(
                'The configured key belongs to %s, not %s',
                Environment::fromApiKey($key)->value,
                $settings->environment()
            ));
        }

        $options = [
            'environment' => $settings->environment(),
            'timeout' => self::TIMEOUT_MS,
            'maxRetries' => self::MAX_RETRIES,
            'language' => $language === 'ar' ? 'ar' : 'en',
            'userAgentSuffix' => self::userAgentSuffix($platformVersion),
        ];
        $secret = $settings->webhookSecret();
        if ($secret !== null) {
            $options['webhookSecret'] = $secret;
        }
        if ($logger !== null) {
            $options['logger'] = $logger->sdkLogger();
        }

        return Client::create($key, $options);
    }

    public static function userAgentSuffix(string $platformVersion): string
    {
        $platform = trim($platformVersion) === '' ? 'opencart' : 'opencart/' . trim($platformVersion);

        return $platform . ' qasimha-opencart/' . Version::PLUGIN;
    }

    public static function validSecretKey(string $key): bool
    {
        return preg_match(self::SECRET_KEY_PATTERN, $key) === 1;
    }

    public static function validPublishableKey(string $key): bool
    {
        return preg_match(self::PUBLISHABLE_KEY_PATTERN, $key) === 1;
    }

    public static function keyMatchesEnvironment(string $key, string $environment): bool
    {
        $live = str_starts_with($key, 'sk_live_') || str_starts_with($key, 'pk_live_');

        return $live === ($environment === Settings::PRODUCTION);
    }

    public static function maskKey(string $key): string
    {
        return Config::maskKey($key);
    }
}
