<?php

declare(strict_types=1);

namespace Qasimha\OpenCart;

final class Settings
{
    public const PREFIX = 'payment_qasimha_';

    public const SANDBOX = 'sandbox';
    public const PRODUCTION = 'production';

    public const OUTCOMES = ['pending', 'confirmed', 'fulfilled', 'refunded', 'voided', 'declined'];

    /** OpenCart's stock order statuses: Pending, Processing, Shipped, Refunded, Voided, Denied. */
    public const STATUS_DEFAULTS = [
        'pending' => 1,
        'confirmed' => 2,
        'fulfilled' => 3,
        'refunded' => 11,
        'voided' => 16,
        'declined' => 8,
    ];

    public const KEYS = [
        'status', 'environment', 'sandbox_secret_key', 'production_secret_key', 'publishable_key', 'webhook_secret',
        'order_status_id_pending', 'order_status_id_confirmed', 'order_status_id_fulfilled',
        'order_status_id_refunded', 'order_status_id_voided', 'order_status_id_declined',
        'min_total', 'max_total', 'widget_product', 'widget_cart', 'widget_product_selector',
        'widget_cart_selector', 'debug', 'sort_order',
    ];

    public const DEFAULT_PRODUCT_SELECTOR = '#content h2 || .product-price || .price';
    public const DEFAULT_CART_SELECTOR = '#checkout-total || #content .table:last-of-type';

    public const SECRET_KEYS = ['sandbox_secret_key', 'production_secret_key', 'webhook_secret'];

    /** @param array<string, mixed> $values keyed by the full setting name (payment_qasimha_*) */
    private function __construct(private readonly array $values)
    {
    }

    /** @param array<string, mixed> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /** @param callable(string): mixed $get a reader of the store configuration by full setting name */
    public static function fromConfig(callable $get): self
    {
        $values = [];
        foreach (self::KEYS as $key) {
            $values[self::PREFIX . $key] = $get(self::PREFIX . $key);
        }

        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->values[self::PREFIX . $key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public function enabled(): bool
    {
        return (bool) $this->get('status', false);
    }

    public function environment(): string
    {
        return $this->get('environment') === self::PRODUCTION ? self::PRODUCTION : self::SANDBOX;
    }

    public function isProduction(): bool
    {
        return $this->environment() === self::PRODUCTION;
    }

    public function secretKey(): ?string
    {
        $key = $this->get($this->isProduction() ? 'production_secret_key' : 'sandbox_secret_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public function publishableKey(): ?string
    {
        $key = $this->get('publishable_key');

        return is_string($key) && trim($key) !== '' ? trim($key) : null;
    }

    public function webhookSecret(): ?string
    {
        $secret = $this->get('webhook_secret');

        return is_string($secret) && trim($secret) !== '' ? trim($secret) : null;
    }

    public function statusId(string $outcome): int
    {
        return (int) $this->get('order_status_id_' . $outcome, self::STATUS_DEFAULTS[$outcome] ?? 0);
    }

    public function minTotal(): float
    {
        return max(0.0, (float) $this->get('min_total', 0));
    }

    public function maxTotal(): float
    {
        return max(0.0, (float) $this->get('max_total', 0));
    }

    public function allowsTotal(float $total): bool
    {
        if ($this->minTotal() > 0 && $total < $this->minTotal()) {
            return false;
        }

        return !($this->maxTotal() > 0 && $total > $this->maxTotal());
    }

    public function widgetOnProduct(): bool
    {
        return (bool) $this->get('widget_product', false);
    }

    public function widgetOnCart(): bool
    {
        return (bool) $this->get('widget_cart', false);
    }

    public function productSelector(): string
    {
        return (string) $this->get('widget_product_selector', self::DEFAULT_PRODUCT_SELECTOR);
    }

    public function cartSelector(): string
    {
        return (string) $this->get('widget_cart_selector', self::DEFAULT_CART_SELECTOR);
    }

    public function debug(): bool
    {
        return (bool) $this->get('debug', false);
    }

    public function sortOrder(): int
    {
        return (int) $this->get('sort_order', 0);
    }

    /** Maps a store language code (en-gb, ar, ar-sa, …) to the two languages the platform speaks. */
    public static function language(?string $storeLanguageCode): string
    {
        return str_starts_with(strtolower((string) $storeLanguageCode), 'ar') ? 'ar' : 'en';
    }
}
