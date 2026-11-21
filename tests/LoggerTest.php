<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\OpenCart\Logger;

final class LoggerTest extends TestCase
{
    /** @var list<string> */
    private array $lines = [];

    private function logger(bool $debug): Logger
    {
        return new Logger(function (string $line): void {
            $this->lines[] = $line;
        }, $debug);
    }

    public function testDebugOffKeepsOnlyWarningsAndErrors(): void
    {
        $logger = $this->logger(false);
        $logger->debug('d');
        $logger->info('i');
        $logger->warn('w', ['orderId' => 1001]);
        $logger->error('e');

        self::assertSame(['[qasimha] WARN w {"orderId":1001}', '[qasimha] ERROR e'], $this->lines);
    }

    public function testDebugOnWritesEverything(): void
    {
        $logger = $this->logger(true);
        $logger->debug('d');
        $logger->info('i');
        self::assertSame(['[qasimha] DEBUG d', '[qasimha] INFO i'], $this->lines);
    }

    public function testKeysAndSecretsAreMaskedWhereverTheyAppear(): void
    {
        $logger = $this->logger(true);
        $logger->info('key sk_live_ABCDEFGH1234 and pk_test_zz99 and whsec_test_0123456789abcdef', ['k' => 'sk_test_XYZ98765']);

        self::assertSame(
            '[qasimha] INFO key sk_live_…1234 and pk_test_…zz99 and whsec_test_…cdef {"k":"sk_test_…8765"}',
            $this->lines[0]
        );
    }

    public function testSdkLoggerAdaptsTheCallbackShape(): void
    {
        $sdk = $this->logger(true)->sdkLogger();
        $sdk('warn', 'retrying', ['attempt' => 2, 'status' => 503]);
        self::assertSame(['[qasimha] WARN sdk: retrying {"attempt":2,"status":503}'], $this->lines);
    }

    public function testMask(): void
    {
        self::assertSame('whsec_…cdef', Logger::mask('whsec_0123456789abcdef'));
        self::assertSame('…ab', Logger::mask('ab'));
        self::assertSame('', Logger::mask(''));
    }
}
