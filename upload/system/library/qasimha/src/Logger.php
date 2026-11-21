<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Closure;

/**
 * Writes one line per event through the store's log writer. Keys, secrets and consumer data never
 * reach the file: callers pass ids, statuses and codes only, and every line is scrubbed for
 * anything that looks like a key as a second guard.
 */
final class Logger
{
    private const LEVELS = ['debug' => 0, 'info' => 1, 'warn' => 2, 'error' => 3];
    private const SECRET_PATTERN = '/\b(sk|pk)_(test|live)_[A-Za-z0-9]+|\bwhsec_[A-Za-z0-9_-]+/';

    private readonly Closure $writer;

    /** @param callable(string): void $writer */
    public function __construct(callable $writer, private readonly bool $debug = false)
    {
        $this->writer = Closure::fromCallable($writer);
    }

    /** @param array<string, mixed> $context */
    public function debug(string $message, array $context = []): void
    {
        $this->log('debug', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function warn(string $message, array $context = []): void
    {
        $this->log('warn', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /** The callback shape the SDK's `logger` option expects. */
    public function sdkLogger(): Closure
    {
        return function (string $level, string $message, array $fields): void {
            $this->log($level, 'sdk: ' . $message, $fields);
        };
    }

    public static function scrub(string $text): string
    {
        return (string) preg_replace_callback(
            self::SECRET_PATTERN,
            static fn (array $match): string => self::mask($match[0]),
            $text
        );
    }

    public static function mask(string $secret): string
    {
        $secret = trim($secret);
        if ($secret === '') {
            return '';
        }
        $underscore = strrpos($secret, '_');
        $prefix = $underscore === false ? '' : substr($secret, 0, $underscore + 1);
        $tail = substr($secret, strlen($prefix));

        return $prefix . '…' . substr($tail, -min(4, strlen($tail)));
    }

    /** @param array<string, mixed> $context */
    private function log(string $level, string $message, array $context): void
    {
        $level = strtolower($level);
        $rank = self::LEVELS[$level] ?? self::LEVELS['info'];
        if (!$this->debug && $rank < self::LEVELS['warn']) {
            return;
        }
        $line = sprintf('[qasimha] %s %s', strtoupper($level), $message);
        if ($context !== []) {
            $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR;
            $encoded = json_encode($context, $flags);
            $line .= ' ' . ($encoded === false ? '{}' : $encoded);
        }
        ($this->writer)(self::scrub($line));
    }
}
