<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Model\Enum\OrderStatus;

/**
 * The one rule both the return route and the webhook apply: a store order is paid only when the
 * platform's order is Confirmed, carries the reference the store sent, and its total equals the
 * store total to the halala. Nothing on a URL or in a webhook body is trusted on its own.
 */
final class OrderOutcomeRule
{
    public const PAID_STATUS = OrderStatus::CONFIRMED;

    public function evaluate(
        ?string $status,
        ?string $reference,
        float|int|string|null $total,
        string $expectedReference,
        float|int|string $expectedTotal
    ): Outcome {
        if ($status === null || strcasecmp(trim($status), self::PAID_STATUS) !== 0) {
            return new Outcome(false, Outcome::REASON_STATUS);
        }
        if ($reference === null || $reference !== $expectedReference) {
            return new Outcome(false, Outcome::REASON_REFERENCE);
        }
        if ($total === null || self::halalas($total) !== self::halalas($expectedTotal)) {
            return new Outcome(false, Outcome::REASON_TOTAL);
        }

        return new Outcome(true);
    }

    public static function halalas(float|int|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
