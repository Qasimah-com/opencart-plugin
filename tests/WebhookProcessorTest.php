<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\WebhookSignatureException;
use Qasimha\Model\Order;
use Qasimha\OpenCart\Outcome;
use Qasimha\OpenCart\StoreOrder;
use Qasimha\OpenCart\Tests\Support\InMemoryRepository;
use Qasimha\OpenCart\Tests\Support\StubOrderReader;
use Qasimha\OpenCart\WebhookProcessor;
use Qasimha\OpenCart\WebhookResult;
use Qasimha\Resource\Webhooks;
use RuntimeException;

final class WebhookProcessorTest extends TestCase
{
    private const ORDER_ID = '9a2e6c4b-1111-4c2d-8a1f-000000000001';

    /** @var array<string, mixed> */
    private static array $vector;

    private InMemoryRepository $repository;
    private StubOrderReader $reader;

    public static function setUpBeforeClass(): void
    {
        $json = (string) file_get_contents(__DIR__ . '/fixtures/webhook-signature.json');
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::$vector = $decoded;
    }

    protected function setUp(): void
    {
        $this->repository = new InMemoryRepository();
        $this->repository->orders['ORDER-1'] = new StoreOrder(1001, self::ORDER_ID, 'ORDER-1', 'tok', 1200.0);
        $this->reader = new StubOrderReader();
        $this->reader->orders[self::ORDER_ID] = self::order();
    }

    /** @param array<string, mixed> $overrides */
    private static function order(array $overrides = []): Order
    {
        return Order::fromArray($overrides + [
            'id' => self::ORDER_ID,
            'orderReferenceId' => 'ORDER-1',
            'status' => 'Confirmed',
            'totalAmount' => 1200.0,
            'currencyCode' => 'SAR',
            'refundedAmount' => 0,
        ]);
    }

    private function processor(): WebhookProcessor
    {
        return new WebhookProcessor(new Webhooks(null), $this->reader, $this->repository);
    }

    /** @return array{0: string, 1: array<string, string>} */
    private static function fixture(string $format): array
    {
        $entry = self::$vector[$format];
        self::assertIsArray($entry);
        $headers = $entry['headers'];
        self::assertIsArray($headers);

        return [(string) $entry['body'], $headers];
    }

    /** @return array{tolerance: int, now: int} */
    private static function options(): array
    {
        return ['tolerance' => (int) self::$vector['tolerance'], 'now' => (int) self::$vector['nowWithinTolerance']];
    }

    private static function secret(): string
    {
        return (string) self::$vector['secret'];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{0: string, 1: array<string, string>}
     */
    private static function signed(array $payload): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) self::$vector['timestamp'];
        $signature = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $body, self::secret());

        return [$body, ['X-Qasimha-Signature' => $signature, 'X-Qasimha-Timestamp' => $timestamp]];
    }

    public function testLegacyVectorConfirmsTheOrderAfterReReadingIt(): void
    {
        [$body, $headers] = self::fixture('v0');

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::CONFIRMED, $result->action);
        self::assertSame('evt_0123456789abcdef0123456789abcdef', $result->eventId);
        self::assertSame([self::ORDER_ID], $this->reader->requested, 'the order is re-read by the stored id, never trusted from the body');
        self::assertSame(1001, $result->storeOrder?->orderId);
    }

    public function testTimestampedVectorConfirmsTheOrder(): void
    {
        [$body, $headers] = self::fixture('v1');

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::CONFIRMED, $result->action);
        self::assertSame('evt_1', $result->eventId);
        self::assertSame(self::ORDER_ID, $result->event->orderId);
    }

    public function testRotatedHeaderWithSeveralSignaturesIsAccepted(): void
    {
        [$body, $headers] = self::fixture('v1');
        $headers['X-Qasimha-Signature'] = (string) self::$vector['v1']['rotated'];

        self::assertSame(WebhookResult::CONFIRMED, $this->processor()->process($body, $headers, self::secret(), self::options())->action);
    }

    public function testSecondDeliveryOfTheSameEventIsADuplicate(): void
    {
        [$body, $headers] = self::fixture('v1');
        $processor = $this->processor();
        $processor->process($body, $headers, self::secret(), self::options());

        $second = $processor->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::DUPLICATE, $second->action);
        self::assertCount(1, $this->reader->requested);
    }

    public function testTamperedBodyIsRejectedBeforeAnythingIsRecorded(): void
    {
        [$body, $headers] = self::fixture('v1');
        try {
            $this->processor()->process(str_replace('1200.00', '1.00', $body), $headers, self::secret(), self::options());
            self::fail('expected a signature failure');
        } catch (WebhookSignatureException $exception) {
            self::assertSame(WebhookSignatureException::SIGNATURE_MISMATCH, $exception->reason);
        }
        self::assertSame([], $this->repository->events);
        self::assertSame([], $this->reader->requested);
    }

    public function testStaleTimestampIsRejected(): void
    {
        [$body, $headers] = self::fixture('v1');
        $this->expectException(WebhookSignatureException::class);
        $this->processor()->process($body, $headers, self::secret(), ['tolerance' => 300, 'now' => (int) self::$vector['nowOutsideTolerance']]);
    }

    public function testMissingSignatureHeaderIsRejected(): void
    {
        [$body] = self::fixture('v0');
        try {
            $this->processor()->process($body, ['Content-Type' => 'application/json'], self::secret(), self::options());
            self::fail('expected a signature failure');
        } catch (WebhookSignatureException $exception) {
            self::assertSame(WebhookSignatureException::MISSING_HEADER, $exception->reason);
        }
    }

    public function testNoSecretConfiguredIsAConfigurationError(): void
    {
        [$body, $headers] = self::fixture('v0');
        $this->expectException(ConfigurationException::class);
        $this->processor()->process($body, $headers, null, self::options());
    }

    public function testUnknownReferenceIsIgnored(): void
    {
        $this->repository->orders = [];
        [$body, $headers] = self::fixture('v0');

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::UNKNOWN_ORDER, $result->action);
        self::assertSame('no_store_order', $result->reason);
        self::assertSame([], $this->reader->requested);
    }

    public function testEventOrderIdMustMatchTheStoredOne(): void
    {
        $this->repository->orders['ORDER-1'] = new StoreOrder(1001, 'another-id', 'ORDER-1', 'tok', 1200.0);
        [$body, $headers] = self::fixture('v1');

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::UNKNOWN_ORDER, $result->action);
        self::assertSame('order_id_mismatch', $result->reason);
    }

    public function testTotalMismatchOnReReadLeavesTheOrderAlone(): void
    {
        $this->reader->orders[self::ORDER_ID] = self::order(['totalAmount' => 1100.0]);
        [$body, $headers] = self::fixture('v1');

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::NO_CHANGE, $result->action);
        self::assertSame(Outcome::REASON_TOTAL, $result->reason);
    }

    public function testConfirmedEventForAnUnconfirmedOrderIsNoChange(): void
    {
        $this->reader->orders[self::ORDER_ID] = self::order(['status' => 12]);
        [$body, $headers] = self::fixture('v1');

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::NO_CHANGE, $result->action);
        self::assertSame(Outcome::REASON_STATUS, $result->reason);
        self::assertSame('AwaitingCheckout', $result->order?->status);
    }

    public function testReversedEventCarriesTheRefundAmount(): void
    {
        $this->reader->orders[self::ORDER_ID] = self::order(['status' => 'PartiallyReversed', 'refundedAmount' => 300.0]);
        [$body, $headers] = self::signed(['id' => 'evt_r1', 'type' => 'order.reversed', 'orderId' => self::ORDER_ID, 'orderReferenceId' => 'ORDER-1', 'status' => 'PartiallyReversed', 'amount' => 300.0, 'currency' => 'SAR']);

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::REVERSED, $result->action);
        self::assertSame(300.0, $result->amount);
        self::assertFalse($result->fullyRefunded);
    }

    public function testFullRefundIsFlagged(): void
    {
        $this->reader->orders[self::ORDER_ID] = self::order(['status' => 'FullyReversed', 'refundedAmount' => 1200.0]);
        [$body, $headers] = self::signed(['eventId' => 'evt_r2', 'eventType' => 'order.reversed', 'orderReferenceId' => 'ORDER-1', 'status' => 'FullyReversed', 'amount' => 900.0, 'currency' => 'SAR']);

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::REVERSED, $result->action);
        self::assertSame(900.0, $result->amount);
        self::assertTrue($result->fullyRefunded);
    }

    public function testReversedEventWithoutAnyRefundOnTheOrderIsNoChange(): void
    {
        [$body, $headers] = self::signed(['id' => 'evt_r3', 'type' => 'order.reversed', 'orderReferenceId' => 'ORDER-1', 'amount' => 300.0]);

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::NO_CHANGE, $result->action);
        self::assertSame('not_reversed', $result->reason);
    }

    public function testVoidedEventIsAppliedOnlyWhenTheOrderIsVoided(): void
    {
        [$body, $headers] = self::signed(['id' => 'evt_v1', 'type' => 'order.voided', 'orderReferenceId' => 'ORDER-1']);
        self::assertSame('not_voided', $this->processor()->process($body, $headers, self::secret(), self::options())->reason);

        $this->reader->orders[self::ORDER_ID] = self::order(['status' => 10]);
        [$body, $headers] = self::signed(['id' => 'evt_v2', 'type' => 'order.voided', 'orderReferenceId' => 'ORDER-1']);
        self::assertSame(WebhookResult::VOIDED, $this->processor()->process($body, $headers, self::secret(), self::options())->action);
    }

    public function testDeclinedEventIsAppliedOnlyWhenTheOrderIsDeclined(): void
    {
        $this->reader->orders[self::ORDER_ID] = self::order(['status' => 'Declined']);
        [$body, $headers] = self::signed(['id' => 'evt_d1', 'type' => 'order.declined', 'orderReferenceId' => 'ORDER-1']);

        self::assertSame(WebhookResult::DECLINED, $this->processor()->process($body, $headers, self::secret(), self::options())->action);
    }

    public function testFulfilledEventNeverConfirmsOrDowngrades(): void
    {
        $this->reader->orders[self::ORDER_ID] = self::order(['status' => 'FullyFulfilled']);
        [$body, $headers] = self::signed(['id' => 'evt_f1', 'type' => 'order.fulfilled', 'orderReferenceId' => 'ORDER-1']);

        $result = $this->processor()->process($body, $headers, self::secret(), self::options());

        self::assertSame(WebhookResult::NO_CHANGE, $result->action);
    }

    public function testAFailedReReadForgetsTheEventSoTheRedeliveryIsProcessed(): void
    {
        $this->reader->failure = new RuntimeException('api down');
        [$body, $headers] = self::fixture('v1');
        try {
            $this->processor()->process($body, $headers, self::secret(), self::options());
            self::fail('expected the failure to propagate');
        } catch (RuntimeException $exception) {
            self::assertSame('api down', $exception->getMessage());
        }
        self::assertSame([], $this->repository->events);

        $this->reader->failure = null;
        self::assertSame(WebhookResult::CONFIRMED, $this->processor()->process($body, $headers, self::secret(), self::options())->action);
    }

    public function testEventWithoutAnIdIsDedupedOnItsBody(): void
    {
        [$body, $headers] = self::signed(['type' => 'order.confirmed', 'orderReferenceId' => 'ORDER-1', 'status' => 'Confirmed']);
        $processor = $this->processor();

        $first = $processor->process($body, $headers, self::secret(), self::options());
        $second = $processor->process($body, $headers, self::secret(), self::options());

        self::assertSame('sha256:' . hash('sha256', $body), $first->eventId);
        self::assertSame(WebhookResult::CONFIRMED, $first->action);
        self::assertSame(WebhookResult::DUPLICATE, $second->action);
    }

    public function testFixtureMatchesTheContractCopyWhenPresent(): void
    {
        $contract = __DIR__ . '/../../../contract/fixtures/webhook-signature.json';
        if (!is_file($contract)) {
            self::markTestSkipped('contract fixtures are not beside this checkout');
        }
        self::assertSame(file_get_contents($contract), file_get_contents(__DIR__ . '/fixtures/webhook-signature.json'));
    }
}
