<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\Environment;
use Qasimha\Exception\ConfigurationException;
use Qasimha\OpenCart\ClientFactory;
use Qasimha\OpenCart\Logger;
use Qasimha\OpenCart\Settings;

final class SettingsAndClientFactoryTest extends TestCase
{
    /** @param array<string, mixed> $overrides */
    private static function settings(array $overrides = []): Settings
    {
        return Settings::fromArray($overrides + [
            'payment_qasimha_status' => '1',
            'payment_qasimha_environment' => 'sandbox',
            'payment_qasimha_sandbox_secret_key' => 'sk_test_sandboxKEY1234',
            'payment_qasimha_production_secret_key' => 'sk_live_productionKEY5678',
            'payment_qasimha_publishable_key' => 'pk_test_pub',
            'payment_qasimha_webhook_secret' => 'whsec_test_0123456789abcdef',
            'payment_qasimha_order_status_id_pending' => '1',
            'payment_qasimha_order_status_id_confirmed' => '2',
            'payment_qasimha_min_total' => '100',
            'payment_qasimha_max_total' => '20000',
            'payment_qasimha_widget_product' => '1',
            'payment_qasimha_debug' => '0',
        ]);
    }

    public function testTheActiveKeyFollowsTheEnvironment(): void
    {
        self::assertSame('sk_test_sandboxKEY1234', self::settings()->secretKey());
        self::assertSame('sk_live_productionKEY5678', self::settings(['payment_qasimha_environment' => 'production'])->secretKey());
        self::assertNull(self::settings(['payment_qasimha_sandbox_secret_key' => ' '])->secretKey());
        self::assertSame(Settings::SANDBOX, self::settings(['payment_qasimha_environment' => 'nonsense'])->environment());
    }

    public function testTypedAccessors(): void
    {
        $settings = self::settings();
        self::assertTrue($settings->enabled());
        self::assertSame(2, $settings->statusId('confirmed'));
        self::assertSame(16, $settings->statusId('voided'), 'unset statuses fall back to the stock OpenCart ids');
        self::assertSame(0, $settings->statusId('unknown'));
        self::assertTrue($settings->allowsTotal(100.0));
        self::assertFalse($settings->allowsTotal(99.99));
        self::assertFalse($settings->allowsTotal(20000.01));
        self::assertTrue(self::settings(['payment_qasimha_min_total' => '', 'payment_qasimha_max_total' => '0'])->allowsTotal(1.0));
        self::assertTrue($settings->widgetOnProduct());
        self::assertFalse($settings->widgetOnCart());
        self::assertSame(Settings::DEFAULT_PRODUCT_SELECTOR, $settings->productSelector());
        self::assertFalse($settings->debug());
    }

    public function testFromConfigReadsEveryKeyThroughTheReader(): void
    {
        $asked = [];
        $settings = Settings::fromConfig(static function (string $key) use (&$asked): mixed {
            $asked[] = $key;

            return $key === 'payment_qasimha_environment' ? 'production' : null;
        });

        self::assertSame(Settings::PRODUCTION, $settings->environment());
        self::assertCount(count(Settings::KEYS), $asked);
        self::assertContains('payment_qasimha_webhook_secret', $asked);
    }

    public function testStoreLanguageMapsToArabicOrEnglish(): void
    {
        self::assertSame('ar', Settings::language('ar'));
        self::assertSame('ar', Settings::language('ar-sa'));
        self::assertSame('en', Settings::language('en-gb'));
        self::assertSame('en', Settings::language(null));
    }

    public function testClientIsBuiltForTheSandboxWithTheWebhookSecretAndLogger(): void
    {
        $lines = [];
        $logger = new Logger(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        }, true);

        $client = ClientFactory::create(self::settings(), $logger, '4.0.2.3', 'ar');

        self::assertSame(Environment::Sandbox, $client->config()->environment);
        self::assertSame('https://api-uat.qasimha.com', $client->config()->baseUrl);
        self::assertSame('whsec_test_0123456789abcdef', $client->config()->webhookSecret());
        self::assertSame('ar', $client->config()->language);
        self::assertSame(ClientFactory::TIMEOUT_MS, $client->config()->timeoutMs);
        self::assertSame(ClientFactory::MAX_RETRIES, $client->config()->maxRetries);
        self::assertStringEndsWith('opencart/4.0.2.3 qasimha-opencart/1.0.0', $client->config()->userAgent());
        self::assertSame('sk_test_…1234', $client->maskedKey());

        $client->config()->log('info', 'hello', ['path' => '/x']);
        self::assertSame(['[qasimha] INFO sdk: hello {"path":"/x"}'], $lines);
    }

    public function testProductionUsesTheLiveKey(): void
    {
        $client = ClientFactory::create(self::settings(['payment_qasimha_environment' => 'production']));
        self::assertSame('https://api.qasimha.com', $client->config()->baseUrl);
        self::assertSame('sk_live_…5678', $client->maskedKey());
    }

    public function testAKeyFromTheOtherEnvironmentIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('belongs to sandbox, not production');
        ClientFactory::create(self::settings(['payment_qasimha_environment' => 'production', 'payment_qasimha_production_secret_key' => 'sk_test_wrong']));
    }

    public function testAMissingKeyIsRefused(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('No sandbox secret key');
        ClientFactory::create(self::settings(['payment_qasimha_sandbox_secret_key' => '']));
    }

    public function testKeyShapes(): void
    {
        self::assertTrue(ClientFactory::validSecretKey('sk_live_Abc123'));
        self::assertFalse(ClientFactory::validSecretKey('sk_live_Abc-123'));
        self::assertFalse(ClientFactory::validSecretKey('pk_live_Abc123'));
        self::assertTrue(ClientFactory::validPublishableKey('pk_test_Abc123'));
        self::assertFalse(ClientFactory::validPublishableKey('sk_test_Abc123'));
        self::assertTrue(ClientFactory::keyMatchesEnvironment('pk_live_x', Settings::PRODUCTION));
        self::assertFalse(ClientFactory::keyMatchesEnvironment('pk_live_x', Settings::SANDBOX));
        self::assertSame('sk_live_…3456', ClientFactory::maskKey('sk_live_ABCDEF123456'));
    }
}
