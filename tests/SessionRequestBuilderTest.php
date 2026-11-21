<?php

declare(strict_types=1);

namespace Qasimha\OpenCart\Tests;

use PHPUnit\Framework\TestCase;
use Qasimha\Exception\ValidationException;
use Qasimha\OpenCart\BuildException;
use Qasimha\OpenCart\SessionRequestBuilder;
use Qasimha\Request\CreateSessionRequest;

final class SessionRequestBuilderTest extends TestCase
{
    private const URLS = [
        'success' => 'https://shop.example/index.php?route=extension/qasimha/payment/qasimha.callback&order_id=1001&token=ab',
        'failure' => 'https://shop.example/index.php?route=extension/qasimha/payment/qasimha.callback&order_id=1001&token=ab',
        'cancel' => 'https://shop.example/index.php?route=extension/qasimha/payment/qasimha.cancel&order_id=1001&token=ab',
    ];

    /** @return array<string, mixed> */
    private static function order(array $overrides = []): array
    {
        return $overrides + [
            'order_id' => 1001,
            'firstname' => 'Sara',
            'lastname' => 'Al Amri',
            'email' => 'sara@example.test',
            'telephone' => '+966 50 123-4567',
            'shipping_firstname' => 'Sara',
            'shipping_lastname' => 'Al Amri',
            'shipping_address_1' => 'King Fahd Road 12',
            'shipping_address_2' => 'Apt 3',
            'shipping_city' => 'Riyadh',
            'shipping_zone' => 'Riyadh',
            'shipping_postcode' => '12211',
            'shipping_iso_code_2' => 'SA',
            'payment_address_1' => '',
            'payment_city' => '',
            'currency_code' => 'SAR',
            'currency_value' => 1.0,
            // 3 lines: 2×100 + 1×250.50 + 3×19.99 = 510.47; shipping 25; coupon −50; tax 15% of 510.47 = 76.57
            'total' => 562.04,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function products(): array
    {
        return [
            ['order_product_id' => 11, 'product_id' => 40, 'name' => 'Headphones', 'model' => 'HP-1', 'sku' => 'SKU-HP', 'quantity' => 2, 'price' => 100.0000, 'total' => 200.0000, 'tax' => 15.0000, 'shipping' => true],
            ['order_product_id' => 12, 'product_id' => 41, 'name' => 'Speaker &amp; stand', 'model' => 'SP-2', 'sku' => '', 'quantity' => 1, 'price' => 250.5000, 'total' => 250.5000, 'tax' => 37.5750, 'shipping' => true],
            ['order_product_id' => 13, 'product_id' => 42, 'name' => 'Warranty', 'model' => 'WR-3', 'sku' => 'SKU-WR', 'quantity' => 3, 'price' => 19.9900, 'total' => 59.9700, 'tax' => 2.9985, 'shipping' => false],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function totals(): array
    {
        return [
            ['code' => 'sub_total', 'title' => 'Sub-Total', 'value' => 510.4700],
            ['code' => 'shipping', 'title' => 'Flat Shipping Rate', 'value' => 25.0000],
            ['code' => 'coupon', 'title' => 'Coupon (WELCOME)', 'value' => -50.0000],
            ['code' => 'tax', 'title' => 'VAT (15%)', 'value' => 76.5700],
            ['code' => 'total', 'title' => 'Total', 'value' => 562.0400],
        ];
    }

    public function testBasketIdentitiesHoldOnAThreeLineOrderWithTaxShippingAndCoupon(): void
    {
        $request = (new SessionRequestBuilder())->build(self::order(), self::products(), self::totals(), self::URLS, '1001');

        self::assertSame('1001', $request['orderReferenceId']);
        self::assertSame(562.04, $request['totalAmount']);
        self::assertSame(76.57, $request['taxAmount']);
        self::assertSame(25.0, $request['shippingAmount']);
        self::assertSame(50.0, $request['discountAmount']);
        self::assertSame('SAR', $request['currencyCode']);
        self::assertCount(3, $request['items']);

        $sum = 0.0;
        foreach ($request['items'] as $item) {
            self::assertSame($item['quantity'] * $item['unitPrice'] - $item['discountAmount'], $item['totalAmount']);
            $sum += $item['totalAmount'];
        }
        self::assertEqualsWithDelta($request['totalAmount'], $sum + $request['taxAmount'] + $request['shippingAmount'] - $request['discountAmount'], 0.001);

        // The SDK's own pre-validation is the authority on the identities.
        $body = CreateSessionRequest::fromArray($request)->toArray();
        self::assertSame(562.04, $body['totalAmount']);
    }

    public function testLinesCarryStoreIdentitiesAndTypes(): void
    {
        $request = (new SessionRequestBuilder())->build(self::order(), self::products(), self::totals(), self::URLS, '1001');
        [$first, $second, $third] = $request['items'];

        self::assertSame('11', $first['referenceId']);
        self::assertSame('SKU-HP', $first['sku']);
        self::assertSame('physical', $first['type']);
        self::assertSame(2, $first['quantity']);
        self::assertSame(100.0, $first['unitPrice']);
        self::assertSame(200.0, $first['totalAmount']);
        self::assertSame(30.0, $first['taxAmount']);

        self::assertSame('Speaker & stand', $second['name']);
        self::assertSame('SP-2', $second['sku'], 'model is the fallback when the product has no SKU');

        self::assertSame('digital', $third['type']);
        self::assertSame(59.97, $third['totalAmount']);
        self::assertFalse($request['riskAssessment']['orderIsDigital']);
    }

    public function testConsumerAddressAndReturnUrlsComeFromTheOrder(): void
    {
        $request = (new SessionRequestBuilder())->build(self::order(), self::products(), self::totals(), self::URLS, '1001');

        self::assertSame(['firstName' => 'Sara', 'lastName' => 'Al Amri', 'phoneNumber' => '+966501234567', 'email' => 'sara@example.test'], $request['consumer']);
        self::assertSame('King Fahd Road 12', $request['shippingAddress']['line1']);
        self::assertSame('Apt 3', $request['shippingAddress']['line2']);
        self::assertSame('Riyadh', $request['shippingAddress']['city']);
        self::assertSame('Riyadh', $request['shippingAddress']['region']);
        self::assertSame('12211', $request['shippingAddress']['postalCode']);
        self::assertSame('SA', $request['shippingAddress']['countryCode']);
        self::assertSame(self::URLS, $request['merchantUrl']);
        self::assertSame('Order 1001', $request['description']);
        self::assertSame('pay_by_instalments', $request['paymentType']);
    }

    public function testPaymentAddressIsUsedWhenNothingShips(): void
    {
        $order = self::order([
            'shipping_address_1' => '', 'shipping_city' => '', 'shipping_firstname' => '', 'shipping_lastname' => '',
            'payment_firstname' => 'Sara', 'payment_lastname' => 'Al Amri', 'payment_address_1' => 'Olaya St 5',
            'payment_city' => 'Riyadh', 'payment_iso_code_2' => 'SA',
        ]);
        $request = (new SessionRequestBuilder())->build($order, self::products(), self::totals(), self::URLS, '1001');

        self::assertSame('Olaya St 5', $request['shippingAddress']['line1']);
        self::assertArrayNotHasKey('line2', $request['shippingAddress']);
    }

    public function testNoAddressAtAllIsRefused(): void
    {
        $order = self::order(['shipping_address_1' => '', 'shipping_city' => '']);
        $this->expectException(BuildException::class);
        $this->expectExceptionMessage('no shipping or payment address');
        (new SessionRequestBuilder())->build($order, self::products(), self::totals(), self::URLS, '1001');
    }

    public function testEmptyBasketIsRefused(): void
    {
        $this->expectException(BuildException::class);
        (new SessionRequestBuilder())->build(self::order(), [], self::totals(), self::URLS, '1001');
    }

    public function testNonRiyalOrderIsRefused(): void
    {
        $this->expectException(BuildException::class);
        $this->expectExceptionMessage('SAR');
        (new SessionRequestBuilder())->build(self::order(['currency_code' => 'USD']), self::products(), self::totals(), self::URLS, '1001');
    }

    public function testRoundingResidueFromRepeatingUnitPricesIsAbsorbedInTax(): void
    {
        // 3 × 33.3333 is stored as a 99.9999 line; the halala arithmetic must still meet the store total.
        $products = [
            ['order_product_id' => 21, 'product_id' => 50, 'name' => 'Thirds', 'model' => 'T', 'quantity' => 3, 'price' => 33.3333, 'total' => 99.9999, 'tax' => 5.0, 'shipping' => true],
        ];
        $totals = [
            ['code' => 'sub_total', 'title' => 'Sub-Total', 'value' => 99.9999],
            ['code' => 'tax', 'title' => 'VAT (15%)', 'value' => 15.0],
            ['code' => 'total', 'title' => 'Total', 'value' => 115.0],
        ];
        $request = (new SessionRequestBuilder())->build(self::order(['total' => 115.0]), $products, $totals, self::URLS, '1001');

        self::assertSame(99.99, $request['items'][0]['totalAmount']);
        self::assertSame(15.01, $request['taxAmount']);
        self::assertSame(115.0, $request['totalAmount']);
        CreateSessionRequest::fromArray($request);
        $this->addToAssertionCount(1);
    }

    public function testCurrencyRateConvertsEveryAmount(): void
    {
        $order = self::order(['total' => 100.0, 'currency_value' => 3.75]);
        $products = [['order_product_id' => 1, 'product_id' => 1, 'name' => 'A', 'model' => 'A', 'quantity' => 1, 'price' => 100.0, 'total' => 100.0, 'tax' => 0, 'shipping' => true]];
        $totals = [['code' => 'sub_total', 'title' => 'Sub-Total', 'value' => 100.0], ['code' => 'total', 'title' => 'Total', 'value' => 100.0]];

        $request = (new SessionRequestBuilder())->build($order, $products, $totals, self::URLS, '1001', 3.75);

        self::assertSame(375.0, $request['totalAmount']);
        self::assertSame(375.0, $request['items'][0]['unitPrice']);
    }

    public function testPositiveExtraTotalsBecomeDigitalLinesSoTheIdentityHolds(): void
    {
        $totals = self::totals();
        $totals[] = ['code' => 'handling', 'title' => 'Handling Fee', 'value' => 10.0];
        $request = (new SessionRequestBuilder())->build(self::order(['total' => 572.04]), self::products(), $totals, self::URLS, '1001');

        self::assertCount(4, $request['items']);
        self::assertSame('handling', $request['items'][3]['referenceId']);
        self::assertSame('digital', $request['items'][3]['type']);
        CreateSessionRequest::fromArray($request);
        $this->addToAssertionCount(1);
    }

    public function testATotalThatCannotBeExplainedIsRefusedRatherThanPatched(): void
    {
        $this->expectException(BuildException::class);
        $this->expectExceptionMessage('does not match');
        (new SessionRequestBuilder())->build(self::order(['total' => 600.0]), self::products(), self::totals(), self::URLS, '1001');
    }

    public function testTheSdkStillRejectsABrokenLine(): void
    {
        $request = (new SessionRequestBuilder())->build(self::order(), self::products(), self::totals(), self::URLS, '1001');
        $request['items'][0]['totalAmount'] = 199.0;
        $this->expectException(ValidationException::class);
        CreateSessionRequest::fromArray($request);
    }

    public function testNextReferenceSuffixesTheAttempt(): void
    {
        self::assertSame('1001', SessionRequestBuilder::nextReference(1001, null));
        self::assertSame('1001-2', SessionRequestBuilder::nextReference(1001, '1001'));
        self::assertSame('1001-3', SessionRequestBuilder::nextReference(1001, '1001-2'));
        self::assertSame('1001-2', SessionRequestBuilder::nextReference(1001, 'something-else'));
    }

    public function testHalalasRoundsHalfUpAfterConversion(): void
    {
        self::assertSame(33333, SessionRequestBuilder::halalas(333.333));
        self::assertSame(37500, SessionRequestBuilder::halalas(100, 3.75));
        self::assertSame(0, SessionRequestBuilder::halalas('abc'));
        self::assertSame(1250, SessionRequestBuilder::halalas('12.50'));
    }
}
