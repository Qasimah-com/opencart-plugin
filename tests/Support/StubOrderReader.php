<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests\Support;

use Qasimha\Model\Order;
use Qasimha\OpenCart\OrderReader;
use RuntimeException;

final class StubOrderReader implements OrderReader
{
    /** @var array<string, Order> */
    public array $orders = [];

    /** @var list<string> */
    public array $requested = [];

    public ?RuntimeException $failure = null;

    public function get(string $qasimhaOrderId): Order
    {
        $this->requested[] = $qasimhaOrderId;
        if ($this->failure !== null) {
            throw $this->failure;
        }
        if (!isset($this->orders[$qasimhaOrderId])) {
            throw new RuntimeException('No stub order ' . $qasimhaOrderId);
        }

        return $this->orders[$qasimhaOrderId];
    }
}
