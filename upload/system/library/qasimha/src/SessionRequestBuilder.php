<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

use Qasimha\Money;

/**
 * Maps a store order (order row, order products, order totals) to the body of
 * `checkout()->createSession()`. All arithmetic is done in halalas so the two basket identities
 * the API enforces hold exactly; a rounding residue left by currency conversion is absorbed in
 * the order-level tax or discount and never invented on a line.
 */
final class SessionRequestBuilder
{
    public const CURRENCY = 'SAR';
    public const COUNTRY = 'SA';

    private const TAX_CODES = ['tax'];
    private const SHIPPING_CODES = ['shipping'];
    private const IGNORED_CODES = ['sub_total', 'total'];

    private const MAX_NAME = 500;
    private const MAX_PHONE = 20;

    /**
     * @param array<string, mixed> $order the store order row
     * @param list<array<string, mixed>> $products order products; `sku`, `shipping` (bool) and
     *        `image_url` may be added by the caller
     * @param list<array<string, mixed>> $totals order total rows (`code`, `title`, `value`)
     * @param array{success: string, failure: string, cancel: string} $urls
     * @param float $rate multiplier from the store's stored amounts to riyals
     * @return array<string, mixed>
     */
    public function build(
        array $order,
        array $products,
        array $totals,
        array $urls,
        string $reference,
        float $rate = 1.0
    ): array {
        if ($rate <= 0) {
            throw new BuildException(BuildException::CURRENCY, 'The conversion rate to riyals must be positive');
        }
        $currency = strtoupper((string) ($order['currency_code'] ?? self::CURRENCY));
        if ($currency !== self::CURRENCY) {
            throw new BuildException(BuildException::CURRENCY, sprintf('Orders must be in %s', self::CURRENCY));
        }

        $items = [];
        $itemsSum = 0;
        $physical = false;
        foreach ($products as $index => $product) {
            $quantity = max(1, (int) ($product['quantity'] ?? 1));
            $unit = self::halalas($product['price'] ?? 0, $rate);
            $lineTotal = $quantity * $unit;
            $isPhysical = (bool) ($product['shipping'] ?? true);
            $physical = $physical || $isPhysical;
            $item = [
                'referenceId' => (string) ($product['order_product_id'] ?? $product['product_id'] ?? ($index + 1)),
                'name' => self::text($product['name'] ?? '', self::MAX_NAME) ?? 'Item',
                'type' => $isPhysical ? 'physical' : 'digital',
                'sku' => self::text($product['sku'] ?? '', 255) ?? self::text($product['model'] ?? '', 255),
                'quantity' => $quantity,
                'unitPrice' => Money::toAmount($unit),
                'totalAmount' => Money::toAmount($lineTotal),
                'taxAmount' => Money::toAmount($quantity * self::halalas($product['tax'] ?? 0, $rate)),
                'discountAmount' => 0.0,
            ];
            $image = self::text($product['image_url'] ?? '', 2048);
            if ($image !== null && str_starts_with($image, 'https://')) {
                $item['imageUrl'] = $image;
            }
            $items[] = $item;
            $itemsSum += $lineTotal;
        }
        if ($items === []) {
            throw new BuildException(BuildException::NO_ITEMS, 'The order has no products');
        }

        $tax = 0;
        $shipping = 0;
        $discount = 0;
        foreach ($totals as $row) {
            $code = strtolower((string) ($row['code'] ?? ''));
            $value = self::halalas($row['value'] ?? 0, $rate);
            if (in_array($code, self::IGNORED_CODES, true) || $value === 0) {
                continue;
            }
            if (in_array($code, self::TAX_CODES, true)) {
                $tax += $value;
            } elseif (in_array($code, self::SHIPPING_CODES, true)) {
                $shipping += $value;
            } elseif ($value < 0) {
                $discount += -$value;
            } else {
                $items[] = [
                    'referenceId' => $code,
                    'name' => self::text($row['title'] ?? $code, self::MAX_NAME) ?? $code,
                    'type' => 'digital',
                    'sku' => null,
                    'quantity' => 1,
                    'unitPrice' => Money::toAmount($value),
                    'totalAmount' => Money::toAmount($value),
                    'taxAmount' => 0.0,
                    'discountAmount' => 0.0,
                ];
                $itemsSum += $value;
            }
        }

        $total = self::halalas($order['total'] ?? 0, $rate);
        $residue = $total - ($itemsSum + $tax + $shipping - $discount);
        $allowed = count($items) + count($totals) + 1;
        if (abs($residue) > $allowed) {
            throw new BuildException(BuildException::RESIDUE, sprintf(
                'The order total does not match its lines (difference %s)',
                Money::format($residue)
            ));
        }
        if ($residue > 0) {
            $tax += $residue;
        } elseif ($residue < 0) {
            if ($tax >= -$residue) {
                $tax += $residue;
            } else {
                $discount += -$residue;
            }
        }

        $address = self::address($order, 'shipping_') ?? self::address($order, 'payment_');
        if ($address === null) {
            throw new BuildException(BuildException::NO_ADDRESS, 'The order carries no shipping or payment address');
        }
        $address['phoneNumber'] = self::phone($order['telephone'] ?? '');

        $consumer = [
            'firstName' => self::text($order['firstname'] ?? '', 100) ?? $address['firstName'],
            'lastName' => self::text($order['lastname'] ?? '', 100) ?? $address['lastName'],
            'phoneNumber' => self::phone($order['telephone'] ?? ''),
        ];
        $email = self::text($order['email'] ?? '', 255);
        if ($email !== null) {
            $consumer['email'] = $email;
        }

        $orderId = (int) ($order['order_id'] ?? 0);

        return [
            'orderReferenceId' => $reference,
            'totalAmount' => Money::toAmount($total),
            'taxAmount' => Money::toAmount($tax),
            'shippingAmount' => Money::toAmount($shipping),
            'discountAmount' => Money::toAmount($discount),
            'currencyCode' => self::CURRENCY,
            'countryCode' => self::COUNTRY,
            'description' => sprintf('Order %d', $orderId),
            'paymentType' => 'pay_by_instalments',
            'items' => $items,
            'consumer' => $consumer,
            'shippingAddress' => $address,
            'riskAssessment' => ['orderIsDigital' => !$physical],
            'merchantUrl' => [
                'success' => $urls['success'],
                'failure' => $urls['failure'],
                'cancel' => $urls['cancel'],
            ],
        ];
    }

    /** The reference sent for a store order: its id, suffixed with the attempt number after the first. */
    public static function nextReference(int $orderId, ?string $previous): string
    {
        if ($previous === null || $previous === '') {
            return (string) $orderId;
        }
        $attempt = 1;
        if (preg_match('/^' . $orderId . '(?:-(\d+))?$/', $previous, $match) === 1) {
            $attempt = isset($match[1]) ? (int) $match[1] : 1;
        }

        return $orderId . '-' . ($attempt + 1);
    }

    public static function halalas(mixed $amount, float $rate = 1.0): int
    {
        if (!is_int($amount) && !is_float($amount) && !(is_string($amount) && is_numeric($amount))) {
            return 0;
        }

        return (int) round(((float) $amount) * $rate * 100);
    }

    /** @param array<string, mixed> $order */
    private static function address(array $order, string $prefix): ?array
    {
        $line1 = self::text($order[$prefix . 'address_1'] ?? '', 255);
        $city = self::text($order[$prefix . 'city'] ?? '', 100);
        if ($line1 === null && $city === null) {
            return null;
        }
        $firstName = self::text($order[$prefix . 'firstname'] ?? '', 100) ?? self::text($order['firstname'] ?? '', 100);
        $lastName = self::text($order[$prefix . 'lastname'] ?? '', 100) ?? self::text($order['lastname'] ?? '', 100);
        $address = [
            'firstName' => $firstName ?? '-',
            'lastName' => $lastName ?? '-',
            'line1' => $line1 ?? $city,
            'city' => $city ?? $line1,
            'countryCode' => strtoupper(self::text($order[$prefix . 'iso_code_2'] ?? '', 2) ?? self::COUNTRY),
        ];
        $line2 = self::text($order[$prefix . 'address_2'] ?? '', 255);
        if ($line2 !== null) {
            $address['line2'] = $line2;
        }
        $region = self::text($order[$prefix . 'zone'] ?? '', 100);
        if ($region !== null) {
            $address['region'] = $region;
        }
        $postcode = self::text($order[$prefix . 'postcode'] ?? '', 20);
        if ($postcode !== null) {
            $address['postalCode'] = $postcode;
        }

        return $address;
    }

    private static function phone(mixed $value): string
    {
        $digits = (string) preg_replace('/[^\d+]/', '', (string) $value);
        if ($digits !== '' && $digits[0] !== '+') {
            $digits = str_starts_with($digits, '00') ? '+' . substr($digits, 2) : $digits;
        }

        return mb_substr($digits, 0, self::MAX_PHONE);
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
