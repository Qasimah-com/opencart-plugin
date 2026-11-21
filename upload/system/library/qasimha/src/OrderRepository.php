<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

interface OrderRepository
{
    /** Records the event id; false when it was already recorded, so a redelivery is not processed twice. */
    public function rememberEvent(string $eventId): bool;

    public function forgetEvent(string $eventId): void;

    public function findByReference(string $reference): ?StoreOrder;
}
