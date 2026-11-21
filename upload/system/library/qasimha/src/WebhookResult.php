<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Model\Order;
use Qasimha\Model\WebhookEvent;

final class WebhookResult
{
    public const DUPLICATE = 'duplicate';
    public const UNKNOWN_ORDER = 'unknown_order';
    public const CONFIRMED = 'confirmed';
    public const DECLINED = 'declined';
    public const REVERSED = 'reversed';
    public const VOIDED = 'voided';
    public const NO_CHANGE = 'no_change';

    public function __construct(
        public readonly string $action,
        public readonly string $eventId,
        public readonly WebhookEvent $event,
        public readonly ?StoreOrder $storeOrder = null,
        public readonly ?Order $order = null,
        public readonly ?string $reason = null,
        public readonly ?float $amount = null,
        public readonly bool $fullyRefunded = false,
    ) {
    }
}
