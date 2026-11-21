<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests\Support;

use Qasimha\OpenCart\OrderRepository;
use Qasimha\OpenCart\StoreOrder;

final class InMemoryRepository implements OrderRepository
{
    /** @var array<string, true> */
    public array $events = [];

    /** @var array<string, StoreOrder> */
    public array $orders = [];

    public function rememberEvent(string $eventId): bool
    {
        if (isset($this->events[$eventId])) {
            return false;
        }
        $this->events[$eventId] = true;

        return true;
    }

    public function forgetEvent(string $eventId): void
    {
        unset($this->events[$eventId]);
    }

    public function findByReference(string $reference): ?StoreOrder
    {
        return $this->orders[$reference] ?? null;
    }
}
