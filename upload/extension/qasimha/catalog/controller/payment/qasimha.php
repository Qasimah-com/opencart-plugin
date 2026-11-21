<?php
namespace Opencart\Catalog\Controller\Extension\Qasimha\Payment;

use Qasimha\Client;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\DuplicateOrderReferenceException;
use Qasimha\Exception\OrderDeclinedException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\ValidationException;
use Qasimha\Exception\WebhookSignatureException;
use Qasimha\Model\Enum\OrderStatus;
use Qasimha\OpenCart\BuildException;
use Qasimha\OpenCart\ClientFactory;
use Qasimha\OpenCart\Logger;
use Qasimha\OpenCart\OrderOutcomeRule;
use Qasimha\OpenCart\OrderRepository;
use Qasimha\OpenCart\ReturnUrlBuilder;
use Qasimha\OpenCart\SdkOrderReader;
use Qasimha\OpenCart\SessionRequestBuilder;
use Qasimha\OpenCart\Settings;
use Qasimha\OpenCart\StoreOrder;
use Qasimha\OpenCart\Version;
use Qasimha\OpenCart\WebhookProcessor;
use Qasimha\OpenCart\WebhookResult;
use Qasimha\OpenCart\WidgetSnippet;

class Qasimha extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/qasimha/payment/qasimha';
	private const METHOD_CODE = 'qasimha.qasimha';
	private const WIDGET_SCRIPT = 'extension/qasimha/catalog/view/javascript/qasimha-widget.js';

	public function index(): string {
		$this->load->language(self::ROUTE);

		$this->bootstrap();

		$settings = $this->settings();

		$data['language'] = $this->config->get('config_language');
		$data['confirm'] = $this->url->link(self::ROUTE . '.confirm', 'language=' . $this->config->get('config_language'), true);

		$data['widget_html'] = '';

		$publishable = $settings->publishableKey();

		if ($publishable !== null && ClientFactory::validPublishableKey($publishable)) {
			$snippet = $this->snippet($publishable);

			$data['widget_html'] = $snippet->configScript() . $snippet->loaderScript() . WidgetSnippet::element('card-snippet');
		}

		return $this->load->view(self::ROUTE, $data);
	}

	public function confirm(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!isset($this->session->data['order_id'])) {
			$json['error'] = $this->language->get('error_order');
		}

		if (!isset($this->session->data['payment_method']) || $this->session->data['payment_method']['code'] != self::METHOD_CODE) {
			$json['error'] = $this->language->get('error_payment_method');
		}

		if (!$json) {
			$order_id = (int)$this->session->data['order_id'];

			$this->load->model('checkout/order');

			$order_info = $this->model_checkout_order->getOrder($order_id);

			if (!$order_info) {
				$json['error'] = $this->language->get('error_order');
			}
		}

		if (!$json) {
			$this->bootstrap();

			$settings = $this->settings();
			$logger = $this->logger($settings);

			$this->load->model(self::ROUTE);

			$previous = $this->model_extension_qasimha_payment_qasimha->getOrder($order_id);

			$reference = SessionRequestBuilder::nextReference($order_id, $previous['reference'] ?? null);
			$token = ReturnUrlBuilder::token();
			$language = (string)$this->config->get('config_language');

			$urls = (new ReturnUrlBuilder(fn (string $route, string $query): string => $this->url->link($route, $query, true)))->build($order_id, $token, $language);

			try {
				$client = $this->client($settings, $logger);

				$request = (new SessionRequestBuilder())->build(
					$order_info,
					$this->orderProducts($order_id),
					$this->model_checkout_order->getTotals($order_id),
					$urls,
					$reference,
					(float)$order_info['currency_value'] ?: 1.0
				);

				$session = $client->checkout()->createSession($request);

				$this->model_extension_qasimha_payment_qasimha->saveOrder($order_id, $session->orderId, $reference, $token, (string)$session->status);

				if ($previous && $previous['qasimha_order_id'] !== $session->orderId) {
					$this->cancelAbandoned($client, $logger, $previous);
				}

				$this->model_checkout_order->addHistory($order_id, $settings->statusId('pending'), sprintf($this->language->get('text_history_created'), $session->orderId), false);

				$logger->info('checkout session created', ['orderId' => $order_id, 'qasimhaOrderId' => $session->orderId, 'reference' => $reference, 'status' => $session->status]);

				if ($session->paymentUrl) {
					$json['redirect'] = $session->paymentUrl;
				} else {
					$logger->error('session has no payment url', ['orderId' => $order_id, 'qasimhaOrderId' => $session->orderId]);

					$json['error'] = $this->language->get('error_unavailable');
				}
			} catch (DuplicateOrderReferenceException $e) {
				$logger->warn('duplicate reference, sending the shopper to the existing session', ['orderId' => $order_id, 'reference' => $reference, 'existingOrderId' => $e->existingOrderId]);

				$url = $e->existingPaymentUrl;

				if ($url === null && $e->existingOrderId !== null) {
					try {
						$url = $client->orders()->get($e->existingOrderId)->paymentUrl;
					} catch (\Throwable $inner) {
						$logger->error('could not read the existing order', ['orderId' => $order_id, 'existingOrderId' => $e->existingOrderId, 'exception' => get_class($inner)]);
					}
				}

				if ($url) {
					$json['redirect'] = $url;
				} else {
					$json['error'] = $this->language->get('error_unavailable');
				}
			} catch (OrderDeclinedException $e) {
				$logger->info('order declined at session creation', ['orderId' => $order_id, 'qasimhaOrderId' => $e->orderId, 'reference' => $reference]);

				if ($e->orderId !== null) {
					$this->model_extension_qasimha_payment_qasimha->saveOrder($order_id, $e->orderId, $reference, $token, OrderStatus::DECLINED);
				}

				if ($settings->statusId('declined')) {
					$this->model_checkout_order->addHistory($order_id, $settings->statusId('declined'), $this->language->get('text_history_declined'), false);
				}

				$json['error'] = $this->language->get('error_declined');
			} catch (ValidationException $e) {
				$logger->error('session request refused before sending', ['orderId' => $order_id, 'fields' => array_map(fn ($error) => $error->field, $e->errors)]);

				$json['error'] = $this->language->get('error_unavailable');
			} catch (BuildException $e) {
				$logger->error('could not build the session request', ['orderId' => $order_id, 'reason' => $e->reason]);

				$json['error'] = $this->language->get('error_unavailable');
			} catch (QasimhaException $e) {
				$logger->error('session creation failed', ['orderId' => $order_id, 'code' => $e->errorCode, 'httpStatus' => $e->httpStatus, 'requestId' => $e->requestId, 'exception' => get_class($e)]);

				$json['error'] = $this->language->get('error_unavailable');
			} catch (\Throwable $e) {
				$logger->error('session creation failed', ['orderId' => $order_id, 'exception' => get_class($e)]);

				$json['error'] = $this->language->get('error_unavailable');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function callback(): void {
		$this->load->language(self::ROUTE);

		$this->bootstrap();

		$settings = $this->settings();
		$logger = $this->logger($settings);

		$return = ReturnUrlBuilder::parse($this->request->get);

		$order_id = $return['orderId'];

		$this->load->model(self::ROUTE);
		$this->load->model('checkout/order');

		$stored = $order_id ? $this->model_extension_qasimha_payment_qasimha->getOrder($order_id) : [];
		$order_info = $order_id ? $this->model_checkout_order->getOrder($order_id) : [];

		if (!$stored || !$order_info || !ReturnUrlBuilder::validToken($return['token']) || !hash_equals($stored['token'], (string)$return['token'])) {
			$logger->warn('return refused', ['orderId' => $order_id, 'reason' => 'unknown order or bad token']);

			$this->response->redirect($this->failureUrl());

			return;
		}

		$store_order = StoreOrder::fromRow($stored);

		if ($this->isPaid($store_order, $settings)) {
			$this->response->redirect($this->successUrl());

			return;
		}

		try {
			$client = $this->client($settings, $logger);

			$order = $client->orders()->get($store_order->qasimhaOrderId);
		} catch (\Throwable $e) {
			$logger->error('return: could not read the order', ['orderId' => $order_id, 'qasimhaOrderId' => $store_order->qasimhaOrderId, 'exception' => get_class($e)]);

			$this->response->redirect($this->failureUrl());

			return;
		}

		$this->model_extension_qasimha_payment_qasimha->setStatus($order_id, (string)$order->status);

		$outcome = (new OrderOutcomeRule())->evaluate($order->status, $order->orderReferenceId, $order->totalAmount, $store_order->reference, $store_order->expectedTotal);

		if ($outcome->paid) {
			$this->markPaid($store_order, $settings, $logger, 'return');

			$this->response->redirect($this->successUrl());

			return;
		}

		if ($order->status !== null && strcasecmp($order->status, OrderStatus::DECLINED) === 0) {
			$this->markDeclined($store_order, $settings, $logger, 'return');
		} else {
			$logger->info('return without a confirmed order', ['orderId' => $order_id, 'qasimhaOrderId' => $store_order->qasimhaOrderId, 'status' => $order->status, 'reason' => $outcome->reason, 'returnStatus' => $return['status']]);
		}

		$this->response->redirect($this->failureUrl());
	}

	public function cancel(): void {
		$this->load->language(self::ROUTE);

		$this->bootstrap();

		$settings = $this->settings();
		$logger = $this->logger($settings);

		$return = ReturnUrlBuilder::parse($this->request->get);

		$order_id = $return['orderId'];

		$this->load->model(self::ROUTE);

		$stored = $order_id ? $this->model_extension_qasimha_payment_qasimha->getOrder($order_id) : [];

		if ($stored && ReturnUrlBuilder::validToken($return['token']) && hash_equals($stored['token'], (string)$return['token'])) {
			$logger->info('checkout cancelled by the shopper', ['orderId' => $order_id, 'qasimhaOrderId' => $stored['qasimha_order_id']]);

			try {
				$this->cancelAbandoned($this->client($settings, $logger), $logger, $stored);
			} catch (\Throwable $e) {
				$logger->warn('cancel skipped', ['orderId' => $order_id, 'exception' => get_class($e)]);
			}

			$this->session->data['error'] = $this->language->get('text_cancelled');
		}

		$this->response->redirect($this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'), true));
	}

	public function webhook(): void {
		$this->load->language(self::ROUTE);

		$this->bootstrap();

		$settings = $this->settings();
		$logger = $this->logger($settings);

		$raw_body = (string)file_get_contents('php://input');

		$headers = [];

		foreach ($this->request->server as $key => $value) {
			if (str_starts_with((string)$key, 'HTTP_') && is_string($value)) {
				$headers[$key] = $value;
			}
		}

		$secret = $settings->webhookSecret();

		if ($secret === null) {
			$logger->error('webhook received but no webhook secret is configured');

			$this->respond(503, ['error' => 'webhook_not_configured']);

			return;
		}

		$this->load->model(self::ROUTE);

		$repository = $this->repository();

		try {
			$client = $this->client($settings, $logger);

			$processor = new WebhookProcessor($client->webhooks(), new SdkOrderReader($client), $repository, new OrderOutcomeRule());

			$result = $processor->process($raw_body, $headers, $secret);
		} catch (WebhookSignatureException $e) {
			$logger->warn('webhook rejected', ['reason' => $e->reason]);

			$this->respond(400, ['error' => 'invalid_signature', 'reason' => $e->reason]);

			return;
		} catch (ValidationException | ConfigurationException $e) {
			$logger->warn('webhook rejected', ['reason' => $e->errorCode ?? get_class($e)]);

			$this->respond(400, ['error' => 'invalid_request']);

			return;
		} catch (\Throwable $e) {
			$logger->error('webhook processing failed', ['exception' => get_class($e)]);

			$this->respond(500, ['error' => 'processing_failed']);

			return;
		}

		$context = ['eventId' => $result->eventId, 'type' => $result->event->type, 'action' => $result->action, 'reason' => $result->reason, 'orderId' => $result->storeOrder?->orderId, 'qasimhaOrderId' => $result->storeOrder?->qasimhaOrderId, 'status' => $result->order?->status];

		$store_order = $result->storeOrder;

		if ($store_order !== null && $result->order !== null) {
			$this->model_extension_qasimha_payment_qasimha->setStatus($store_order->orderId, (string)$result->order->status);
		}

		switch ($result->action) {
			case WebhookResult::CONFIRMED:
				$this->markPaid($store_order, $settings, $logger, 'webhook ' . $result->eventId);
				break;
			case WebhookResult::DECLINED:
				$this->markDeclined($store_order, $settings, $logger, 'webhook ' . $result->eventId);
				break;
			case WebhookResult::REVERSED:
				$this->markReversed($store_order, $settings, $logger, $result);
				break;
			case WebhookResult::VOIDED:
				$this->markVoided($store_order, $settings, $logger, $result);
				break;
		}

		$logger->info('webhook processed', $context);

		$this->respond(200, ['received' => true, 'action' => $result->action, 'eventId' => $result->eventId]);
	}

	public function productAfter(string &$route, array &$args, mixed &$output): void {
		if (!is_string($output)) {
			return;
		}

		$this->bootstrap();

		$settings = $this->settings();

		if (!$settings->widgetOnProduct()) {
			return;
		}

		$snippet = $this->storefrontSnippet($settings);

		if ($snippet === null) {
			return;
		}

		$product_id = (int)($args['product_id'] ?? $this->request->get['product_id'] ?? 0);

		if (!$product_id) {
			return;
		}

		$this->load->model('catalog/product');

		$product_info = $this->model_catalog_product->getProduct($product_id);

		if (!$product_info) {
			return;
		}

		$price = !empty($product_info['special']) ? (float)$product_info['special'] : (float)$product_info['price'];

		$amount = WidgetSnippet::amount($this->toRiyal($this->tax->calculate($price, $product_info['tax_class_id'], $this->config->get('config_tax'))));

		if ($amount === null) {
			return;
		}

		$output = WidgetSnippet::inject($output, $snippet->summaryHtml($amount, $settings->productSelector()));
	}

	public function cartAfter(string &$route, array &$args, mixed &$output): void {
		if (!is_string($output)) {
			return;
		}

		$this->bootstrap();

		$settings = $this->settings();

		if (!$settings->widgetOnCart() || !$this->cart->hasProducts()) {
			return;
		}

		$snippet = $this->storefrontSnippet($settings);

		if ($snippet === null) {
			return;
		}

		$amount = WidgetSnippet::amount($this->toRiyal($this->cartTotal()));

		if ($amount === null) {
			return;
		}

		$output = WidgetSnippet::inject($output, $snippet->summaryHtml($amount, $settings->cartSelector()));
	}

	private function markPaid(?StoreOrder $store_order, Settings $settings, Logger $logger, string $source): void {
		if ($store_order === null || $this->isPaid($store_order, $settings)) {
			return;
		}

		$this->load->model('checkout/order');
		$this->load->model(self::ROUTE);

		$this->model_checkout_order->addHistory($store_order->orderId, $settings->statusId('confirmed'), sprintf($this->language->get('text_history_confirmed'), $store_order->qasimhaOrderId), true);

		$this->model_extension_qasimha_payment_qasimha->setStatus($store_order->orderId, OrderStatus::CONFIRMED);

		$logger->info('order marked paid', ['orderId' => $store_order->orderId, 'qasimhaOrderId' => $store_order->qasimhaOrderId, 'source' => $source]);
	}

	private function markDeclined(?StoreOrder $store_order, Settings $settings, Logger $logger, string $source): void {
		if ($store_order === null || !$settings->statusId('declined') || $this->isPaid($store_order, $settings)) {
			return;
		}

		$current = $this->currentStatusId($store_order->orderId);

		if ($current !== 0 && $current !== $settings->statusId('pending')) {
			return;
		}

		$this->load->model('checkout/order');

		$this->model_checkout_order->addHistory($store_order->orderId, $settings->statusId('declined'), $this->language->get('text_history_declined'), false);

		$logger->info('order marked declined', ['orderId' => $store_order->orderId, 'qasimhaOrderId' => $store_order->qasimhaOrderId, 'source' => $source]);
	}

	private function markReversed(?StoreOrder $store_order, Settings $settings, Logger $logger, WebhookResult $result): void {
		if ($store_order === null) {
			return;
		}

		$this->load->model('checkout/order');

		$current = $this->currentStatusId($store_order->orderId);

		$status_id = ($result->fullyRefunded && $settings->statusId('refunded')) ? $settings->statusId('refunded') : $current;

		$comment = sprintf($this->language->get('text_history_reversed'), $this->currency->format((float)$result->amount, 'SAR'), $store_order->qasimhaOrderId, $result->eventId);

		$this->model_checkout_order->addHistory($store_order->orderId, $status_id, $comment, false);

		$logger->info('refund recorded', ['orderId' => $store_order->orderId, 'qasimhaOrderId' => $store_order->qasimhaOrderId, 'amount' => $result->amount, 'fullyRefunded' => $result->fullyRefunded, 'eventId' => $result->eventId]);
	}

	private function markVoided(?StoreOrder $store_order, Settings $settings, Logger $logger, WebhookResult $result): void {
		if ($store_order === null || !$settings->statusId('voided')) {
			return;
		}

		if ($this->currentStatusId($store_order->orderId) === $settings->statusId('voided')) {
			return;
		}

		$this->load->model('checkout/order');

		$this->model_checkout_order->addHistory($store_order->orderId, $settings->statusId('voided'), sprintf($this->language->get('text_history_voided'), $store_order->qasimhaOrderId, $result->eventId), false);

		$logger->info('order voided', ['orderId' => $store_order->orderId, 'qasimhaOrderId' => $store_order->qasimhaOrderId, 'eventId' => $result->eventId]);
	}

	private function isPaid(StoreOrder $store_order, Settings $settings): bool {
		$current = $this->currentStatusId($store_order->orderId);

		foreach (['confirmed', 'fulfilled', 'refunded'] as $outcome) {
			if ($settings->statusId($outcome) && $current === $settings->statusId($outcome)) {
				return true;
			}
		}

		return false;
	}

	private function currentStatusId(int $order_id): int {
		$this->load->model('checkout/order');

		$order_info = $this->model_checkout_order->getOrder($order_id);

		return $order_info ? (int)$order_info['order_status_id'] : 0;
	}

	private function cancelAbandoned(Client $client, Logger $logger, array $stored): void {
		if (!in_array($stored['status'], [OrderStatus::AWAITING_CHECKOUT, OrderStatus::NEW, ''], true)) {
			return;
		}

		try {
			$result = $client->orders()->cancel($stored['qasimha_order_id']);

			$logger->info('abandoned session cancelled', ['orderId' => (int)$stored['order_id'], 'qasimhaOrderId' => $stored['qasimha_order_id'], 'status' => $result->status]);
		} catch (QasimhaException $e) {
			$logger->info('abandoned session not cancelled', ['orderId' => (int)$stored['order_id'], 'qasimhaOrderId' => $stored['qasimha_order_id'], 'code' => $e->errorCode, 'httpStatus' => $e->httpStatus]);
		}
	}

	private function orderProducts(int $order_id): array {
		$this->load->model('checkout/order');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$products = [];

		foreach ($this->model_checkout_order->getProducts($order_id) as $product) {
			$product_info = $this->model_catalog_product->getProduct((int)$product['product_id']);

			$product['sku'] = $product_info['sku'] ?? '';
			$product['shipping'] = $product_info ? (bool)$product_info['shipping'] : true;
			$product['image_url'] = '';

			if (!empty($product_info['image'])) {
				$image = $this->model_tool_image->resize($product_info['image'], 200, 200);

				if (is_string($image) && str_starts_with($image, 'https://')) {
					$product['image_url'] = $image;
				}
			}

			$products[] = $product;
		}

		return $products;
	}

	private function cartTotal(): float {
		$this->load->model('setting/extension');

		$totals = [];
		$taxes = $this->cart->getTaxes();
		$total = 0;

		$total_data = [
			'totals' => &$totals,
			'taxes'  => &$taxes,
			'total'  => &$total
		];

		$sort_order = [];

		$results = $this->model_setting_extension->getExtensionsByType('total');

		foreach ($results as $key => $value) {
			$sort_order[$key] = $this->config->get('total_' . $value['code'] . '_sort_order');
		}

		array_multisort($sort_order, SORT_ASC, $results);

		foreach ($results as $result) {
			if ($this->config->get('total_' . $result['code'] . '_status')) {
				$this->load->model('extension/' . $result['extension'] . '/total/' . $result['code']);

				($this->{'model_extension_' . $result['extension'] . '_total_' . $result['code']}->getTotal)($total_data);
			}
		}

		return (float)$total;
	}

	private function toRiyal(float $amount): float {
		if (!$this->currency->has('SAR')) {
			return 0.0;
		}

		return (float)$this->currency->format($amount, 'SAR', 0, false);
	}

	private function storefrontSnippet(Settings $settings): ?WidgetSnippet {
		if (!$settings->enabled()) {
			return null;
		}

		$publishable = $settings->publishableKey();

		if ($publishable === null || !ClientFactory::validPublishableKey($publishable)) {
			return null;
		}

		if (($this->session->data['currency'] ?? $this->config->get('config_currency')) !== 'SAR') {
			return null;
		}

		return $this->snippet($publishable);
	}

	private function snippet(string $publishable): WidgetSnippet {
		return new WidgetSnippet(self::WIDGET_SCRIPT . '?v=' . Version::WIDGET, $publishable, Settings::language((string)$this->config->get('config_language')));
	}

	private function repository(): OrderRepository {
		$model = $this->model_extension_qasimha_payment_qasimha;

		return new class ($model) implements OrderRepository {
			public function __construct(private object $model) {
			}

			public function rememberEvent(string $eventId): bool {
				return $this->model->rememberEvent($eventId);
			}

			public function forgetEvent(string $eventId): void {
				$this->model->forgetEvent($eventId);
			}

			public function findByReference(string $reference): ?StoreOrder {
				$row = $this->model->getOrderByReference($reference);

				return $row ? StoreOrder::fromRow($row) : null;
			}
		};
	}

	private function respond(int $status, array $body): void {
		$this->response->addHeader('HTTP/1.1 ' . $status . ' ' . ($status === 200 ? 'OK' : 'Error'));
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($body));
	}

	private function successUrl(): string {
		return $this->url->link('checkout/success', 'language=' . $this->config->get('config_language'), true);
	}

	private function failureUrl(): string {
		return $this->url->link('checkout/failure', 'language=' . $this->config->get('config_language'), true);
	}

	private function client(Settings $settings, Logger $logger): Client {
		return ClientFactory::create($settings, $logger, defined('VERSION') ? (string)VERSION : '', Settings::language((string)$this->config->get('config_language')));
	}

	private function settings(): Settings {
		return Settings::fromConfig(fn (string $key) => $this->config->get($key));
	}

	private function logger(Settings $settings): Logger {
		$log = new \Opencart\System\Library\Log('qasimha.log');

		return new Logger([$log, 'write'], $settings->debug());
	}

	private function bootstrap(): void {
		require_once DIR_SYSTEM . 'library/qasimha/bootstrap.php';
	}
}
