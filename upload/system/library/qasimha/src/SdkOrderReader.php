<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Client;
use Qasimha\Model\Order;

final class SdkOrderReader implements OrderReader
{
    public function __construct(private readonly Client $client)
    {
    }

    public function get(string $qasimhaOrderId): Order
    {
        return $this->client->orders()->get($qasimhaOrderId);
    }
}
