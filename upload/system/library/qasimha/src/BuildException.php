<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use RuntimeException;

final class BuildException extends RuntimeException
{
    public const NO_ITEMS = 'no_items';
    public const NO_ADDRESS = 'no_address';
    public const CURRENCY = 'currency';
    public const RESIDUE = 'residue';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
