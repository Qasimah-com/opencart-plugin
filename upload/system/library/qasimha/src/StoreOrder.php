<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

/** The store's record of a checkout attempt, as the webhook and return routes see it. */
final class StoreOrder
{
    public function __construct(
        public readonly int $orderId,
        public readonly string $qasimhaOrderId,
        public readonly string $reference,
        public readonly string $token,
        public readonly float $expectedTotal,
        public readonly string $status = '',
        public readonly bool $fulfilled = false,
        public readonly int $storeStatusId = 0,
    ) {
    }

    /** @param array<string, mixed> $row */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) ($row['order_id'] ?? 0),
            (string) ($row['qasimha_order_id'] ?? ''),
            (string) ($row['reference'] ?? ''),
            (string) ($row['token'] ?? ''),
            (float) ($row['expected_total'] ?? 0),
            (string) ($row['status'] ?? ''),
            (bool) ($row['fulfilled'] ?? false),
            (int) ($row['order_status_id'] ?? 0),
        );
    }
}
