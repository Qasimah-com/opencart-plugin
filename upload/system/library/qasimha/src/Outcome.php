<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

final class Outcome
{
    public const REASON_STATUS = 'status';
    public const REASON_REFERENCE = 'reference_mismatch';
    public const REASON_TOTAL = 'total_mismatch';

    public function __construct(public readonly bool $paid, public readonly ?string $reason = null)
    {
    }
}
