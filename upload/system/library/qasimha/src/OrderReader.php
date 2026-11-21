<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Model\Order;

interface OrderReader
{
    public function get(string $qasimhaOrderId): Order;
}
