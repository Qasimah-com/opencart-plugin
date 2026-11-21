<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\OpenCart\OrderOutcomeRule;
use Qasimha\OpenCart\Outcome;

final class OrderOutcomeRuleTest extends TestCase
{
    private OrderOutcomeRule $rule;

    protected function setUp(): void
    {
        $this->rule = new OrderOutcomeRule();
    }

    public function testConfirmedWithMatchingReferenceAndTotalIsPaid(): void
    {
        $outcome = $this->rule->evaluate('Confirmed', '1001', 1200.0, '1001', 1200.0);
        self::assertTrue($outcome->paid);
        self::assertNull($outcome->reason);
    }

    public function testStatusIsComparedCaseInsensitively(): void
    {
        self::assertTrue($this->rule->evaluate('confirmed', '1001', 1200, '1001', '1200.00')->paid);
    }

    /** @return iterable<string, array{0: ?string}> */
    public static function notPaidStatuses(): iterable
    {
        foreach (['New', 'Approved', 'AwaitingCheckout', 'Declined', 'Expired', 'Cancelled', 'Voided', 'FullyFulfilled', 'FullyReversed', '', null] as $status) {
            yield var_export($status, true) => [$status];
        }
    }

    /** @dataProvider notPaidStatuses */
    public function testAnyOtherStatusIsNotPaid(?string $status): void
    {
        $outcome = $this->rule->evaluate($status, '1001', 1200.0, '1001', 1200.0);
        self::assertFalse($outcome->paid);
        self::assertSame(Outcome::REASON_STATUS, $outcome->reason);
    }

    public function testReferenceMustMatchExactly(): void
    {
        $outcome = $this->rule->evaluate('Confirmed', '1001-2', 1200.0, '1001', 1200.0);
        self::assertFalse($outcome->paid);
        self::assertSame(Outcome::REASON_REFERENCE, $outcome->reason);
        self::assertSame(Outcome::REASON_REFERENCE, $this->rule->evaluate('Confirmed', null, 1200.0, '1001', 1200.0)->reason);
    }

    public function testTotalMustMatchToTheHalala(): void
    {
        self::assertSame(Outcome::REASON_TOTAL, $this->rule->evaluate('Confirmed', '1001', 1199.99, '1001', 1200.0)->reason);
        self::assertSame(Outcome::REASON_TOTAL, $this->rule->evaluate('Confirmed', '1001', null, '1001', 1200.0)->reason);
        self::assertTrue($this->rule->evaluate('Confirmed', '1001', 1200.004, '1001', 1200.0)->paid, 'float noise below a halala is not a mismatch');
    }

    public function testStatusIsCheckedBeforeReferenceAndTotal(): void
    {
        self::assertSame(Outcome::REASON_STATUS, $this->rule->evaluate('Declined', 'x', 1.0, '1001', 1200.0)->reason);
    }
}
