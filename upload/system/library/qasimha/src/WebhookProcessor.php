<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Model\Enum\OrderStatus;
use Qasimha\Model\Order;
use Qasimha\Model\WebhookEvent;
use Qasimha\Resource\Webhooks;
use Throwable;

/**
 * Verifies a delivery, de-duplicates it, then re-reads the order from the API and decides what
 * the store should do. The event body only says which order to look at; the API answer decides.
 */
final class WebhookProcessor
{
    private const REVERSED_TYPES = ['order.reversed', 'order.refunded', 'order.partially_refunded'];
    private const VOIDED_TYPES = ['order.voided', 'order.cancelled'];
    private const DECLINED_TYPES = ['order.declined'];

    public function __construct(
        private readonly Webhooks $webhooks,
        private readonly OrderReader $orders,
        private readonly OrderRepository $repository,
        private readonly OrderOutcomeRule $rule = new OrderOutcomeRule(),
    ) {
    }

    /**
     * @param array<string, string|list<string>|null> $headers
     * @param array{tolerance?: int, now?: int} $options
     */
    public function process(string $rawBody, array $headers, ?string $secret = null, array $options = []): WebhookResult
    {
        $event = $this->webhooks->constructEvent($rawBody, $headers, $secret, $options);
        $eventId = $event->id ?? 'sha256:' . hash('sha256', $rawBody);

        if (!$this->repository->rememberEvent($eventId)) {
            return new WebhookResult(WebhookResult::DUPLICATE, $eventId, $event);
        }

        try {
            return $this->decide($event, $eventId);
        } catch (Throwable $exception) {
            $this->repository->forgetEvent($eventId);
            throw $exception;
        }
    }

    private function decide(WebhookEvent $event, string $eventId): WebhookResult
    {
        $reference = $event->orderReferenceId;
        if ($reference === null || trim($reference) === '') {
            return new WebhookResult(WebhookResult::UNKNOWN_ORDER, $eventId, $event, null, null, 'no_reference');
        }
        $storeOrder = $this->repository->findByReference($reference);
        if ($storeOrder === null) {
            return new WebhookResult(WebhookResult::UNKNOWN_ORDER, $eventId, $event, null, null, 'no_store_order');
        }
        if ($event->orderId !== null && $event->orderId !== $storeOrder->qasimhaOrderId) {
            return new WebhookResult(
                WebhookResult::UNKNOWN_ORDER,
                $eventId,
                $event,
                $storeOrder,
                null,
                'order_id_mismatch'
            );
        }

        $order = $this->orders->get($storeOrder->qasimhaOrderId);
        $type = strtolower(trim((string) $event->type));

        if (in_array($type, self::REVERSED_TYPES, true)) {
            return $this->reversed($event, $eventId, $storeOrder, $order);
        }
        if (in_array($type, self::VOIDED_TYPES, true)) {
            $voided = self::statusIs($order, [OrderStatus::VOIDED, OrderStatus::CANCELLED]);

            return new WebhookResult(
                $voided ? WebhookResult::VOIDED : WebhookResult::NO_CHANGE,
                $eventId,
                $event,
                $storeOrder,
                $order,
                $voided ? null : 'not_voided'
            );
        }
        if (in_array($type, self::DECLINED_TYPES, true)) {
            $declined = self::statusIs($order, [OrderStatus::DECLINED]);

            return new WebhookResult(
                $declined ? WebhookResult::DECLINED : WebhookResult::NO_CHANGE,
                $eventId,
                $event,
                $storeOrder,
                $order,
                $declined ? null : 'not_declined'
            );
        }

        $outcome = $this->rule->evaluate(
            $order->status,
            $order->orderReferenceId,
            $order->totalAmount,
            $storeOrder->reference,
            $storeOrder->expectedTotal
        );

        return new WebhookResult(
            $outcome->paid ? WebhookResult::CONFIRMED : WebhookResult::NO_CHANGE,
            $eventId,
            $event,
            $storeOrder,
            $order,
            $outcome->reason
        );
    }

    private function reversed(WebhookEvent $event, string $eventId, StoreOrder $storeOrder, Order $order): WebhookResult
    {
        $refunded = $order->refundedAmount ?? 0.0;
        $reversedStatus = self::statusIs($order, [OrderStatus::FULLY_REVERSED, OrderStatus::PARTIALLY_REVERSED]);
        if ($refunded <= 0 && !$reversedStatus) {
            return new WebhookResult(
                WebhookResult::NO_CHANGE,
                $eventId,
                $event,
                $storeOrder,
                $order,
                'not_reversed'
            );
        }
        $total = $order->totalAmount ?? $storeOrder->expectedTotal;
        $fully = self::statusIs($order, [OrderStatus::FULLY_REVERSED])
            || OrderOutcomeRule::halalas($refunded) >= OrderOutcomeRule::halalas($total);

        return new WebhookResult(
            WebhookResult::REVERSED,
            $eventId,
            $event,
            $storeOrder,
            $order,
            null,
            $event->amount ?? $refunded,
            $fully
        );
    }

    /** @param list<string> $statuses */
    private static function statusIs(Order $order, array $statuses): bool
    {
        foreach ($statuses as $status) {
            if ($order->status !== null && strcasecmp($order->status, $status) === 0) {
                return true;
            }
        }

        return false;
    }
}
