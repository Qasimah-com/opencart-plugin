<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Closure;

/**
 * The three merchant URLs the hosted checkout sends the shopper back to. Every URL carries the
 * store order id and a per-attempt token; the callback trusts neither and re-reads the order from
 * the API before touching the store order.
 */
final class ReturnUrlBuilder
{
    public const ROUTE_CALLBACK = 'extension/qasimha/payment/qasimha.callback';
    public const ROUTE_CANCEL = 'extension/qasimha/payment/qasimha.cancel';
    public const ROUTE_WEBHOOK = 'extension/qasimha/payment/qasimha.webhook';

    public const PARAM_ORDER = 'order_id';
    public const PARAM_TOKEN = 'token';

    private const TOKEN_PATTERN = '/^[a-f0-9]{32}$/';

    private readonly Closure $link;

    /** @param callable(string, string): string $link builds an absolute store URL from a route and a query string */
    public function __construct(callable $link)
    {
        $this->link = Closure::fromCallable($link);
    }

    /** @return array{success: string, failure: string, cancel: string} */
    public function build(int $orderId, string $token, ?string $language = null): array
    {
        $query = self::query($orderId, $token, $language);
        $callback = ($this->link)(self::ROUTE_CALLBACK, $query);

        return [
            'success' => $callback,
            'failure' => $callback,
            'cancel' => ($this->link)(self::ROUTE_CANCEL, $query),
        ];
    }

    public static function query(int $orderId, string $token, ?string $language = null): string
    {
        $params = [self::PARAM_ORDER => $orderId, self::PARAM_TOKEN => $token];
        if ($language !== null && $language !== '') {
            $params['language'] = $language;
        }

        return http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public static function token(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function validToken(?string $token): bool
    {
        return $token !== null && preg_match(self::TOKEN_PATTERN, $token) === 1;
    }

    /**
     * The query string of a return, as the hosted checkout composes it: our own parameters plus
     * the appended orderId / orderReferenceId / status.
     *
     * @param array<string, mixed> $query
     * @return array{orderId: int, token: ?string, qasimhaOrderId: ?string, reference: ?string, status: ?string}
     */
    public static function parse(array $query): array
    {
        $string = static function (mixed $value): ?string {
            if (is_int($value) || is_float($value)) {
                $value = (string) $value;
            }

            return is_string($value) && trim($value) !== '' ? trim($value) : null;
        };
        $orderId = $string($query[self::PARAM_ORDER] ?? null);

        return [
            'orderId' => $orderId !== null && ctype_digit($orderId) ? (int) $orderId : 0,
            'token' => $string($query[self::PARAM_TOKEN] ?? null),
            'qasimhaOrderId' => $string($query['orderId'] ?? null),
            'reference' => $string($query['orderReferenceId'] ?? null),
            'status' => $string($query['status'] ?? null),
        ];
    }
}
