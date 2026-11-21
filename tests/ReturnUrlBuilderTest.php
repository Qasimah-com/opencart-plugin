<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\OpenCart\ReturnUrlBuilder;
use Qasimha\Request\CreateSessionRequest;

final class ReturnUrlBuilderTest extends TestCase
{
    private ReturnUrlBuilder $builder;

    protected function setUp(): void
    {
        $this->builder = new ReturnUrlBuilder(
            static fn (string $route, string $query): string => 'https://shop.example/index.php?route=' . $route . '&' . $query
        );
    }

    public function testSuccessAndFailurePointAtTheCallbackWithOrderAndToken(): void
    {
        $urls = $this->builder->build(1001, 'aabbccddeeff00112233445566778899', 'ar');

        self::assertSame('https://shop.example/index.php?route=extension/qasimha/payment/qasimha.callback&order_id=1001&token=aabbccddeeff00112233445566778899&language=ar', $urls['success']);
        self::assertSame($urls['success'], $urls['failure']);
        self::assertSame('https://shop.example/index.php?route=extension/qasimha/payment/qasimha.cancel&order_id=1001&token=aabbccddeeff00112233445566778899&language=ar', $urls['cancel']);
    }

    public function testLanguageIsOptional(): void
    {
        $urls = $this->builder->build(7, 'aabbccddeeff00112233445566778899');
        self::assertStringEndsWith('&order_id=7&token=aabbccddeeff00112233445566778899', $urls['cancel']);
    }

    public function testUrlsPassTheSdkMerchantUrlValidation(): void
    {
        $urls = $this->builder->build(1001, ReturnUrlBuilder::token());
        $request = CreateSessionRequest::fromArray([
            'orderReferenceId' => '1001',
            'totalAmount' => 10.0,
            'items' => [['referenceId' => '1', 'name' => 'A', 'type' => 'physical', 'quantity' => 1, 'unitPrice' => 10.0, 'totalAmount' => 10.0]],
            'consumer' => ['firstName' => 'A', 'lastName' => 'B', 'phoneNumber' => '+966500000000'],
            'shippingAddress' => ['firstName' => 'A', 'lastName' => 'B', 'line1' => 'x', 'city' => 'y', 'countryCode' => 'SA'],
            'merchantUrl' => $urls,
        ])->toArray();

        self::assertSame($urls, $request['merchantUrl']);
    }

    public function testTokensAreThirtyTwoHexCharactersAndUnique(): void
    {
        $a = ReturnUrlBuilder::token();
        $b = ReturnUrlBuilder::token();
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $a);
        self::assertNotSame($a, $b);
        self::assertTrue(ReturnUrlBuilder::validToken($a));
        self::assertFalse(ReturnUrlBuilder::validToken('short'));
        self::assertFalse(ReturnUrlBuilder::validToken(null));
    }

    public function testParseReadsOurParametersAndTheAppendedOnes(): void
    {
        $parsed = ReturnUrlBuilder::parse([
            'route' => 'extension/qasimha/payment/qasimha.callback',
            'order_id' => '1001',
            'token' => 'aabbccddeeff00112233445566778899',
            'orderId' => '9a2e6c4b-1111-4c2d-8a1f-000000000001',
            'orderReferenceId' => '1001',
            'status' => 'confirmed',
        ]);

        self::assertSame(1001, $parsed['orderId']);
        self::assertSame('aabbccddeeff00112233445566778899', $parsed['token']);
        self::assertSame('9a2e6c4b-1111-4c2d-8a1f-000000000001', $parsed['qasimhaOrderId']);
        self::assertSame('1001', $parsed['reference']);
        self::assertSame('confirmed', $parsed['status']);
    }

    public function testParseIsStrictAboutTheOrderId(): void
    {
        self::assertSame(0, ReturnUrlBuilder::parse(['order_id' => '1001abc'])['orderId']);
        self::assertSame(0, ReturnUrlBuilder::parse([])['orderId']);
        self::assertNull(ReturnUrlBuilder::parse(['token' => ' '])['token']);
    }
}
