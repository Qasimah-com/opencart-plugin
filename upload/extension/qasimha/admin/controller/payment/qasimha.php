<?php
namespace Opencart\Admin\Controller\Extension\Qasimha\Payment;

use Qasimha\Exception\AuthenticationException;
use Qasimha\Exception\ConfigurationException;
use Qasimha\Exception\QasimhaException;
use Qasimha\Exception\ValidationException;
use Qasimha\OpenCart\ClientFactory;
use Qasimha\OpenCart\Logger;
use Qasimha\OpenCart\ReturnUrlBuilder;
use Qasimha\OpenCart\Settings;

class Qasimha extends \Opencart\System\Engine\Controller {
	private const ROUTE = 'extension/qasimha/payment/qasimha';

	public function index(): void {
		$this->load->language(self::ROUTE);

		$this->document->setTitle($this->language->get('heading_title'));

		$this->bootstrap();

		$user_token = $this->session->data['user_token'];

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $user_token)
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $user_token . '&type=payment')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link(self::ROUTE, 'user_token=' . $user_token)
		];

		$data['save'] = $this->url->link(self::ROUTE . '.save', 'user_token=' . $user_token);
		$data['test'] = $this->url->link(self::ROUTE . '.test', 'user_token=' . $user_token, true);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $user_token . '&type=payment');

		foreach (Settings::KEYS as $field) {
			$data[Settings::PREFIX . $field] = $this->config->get(Settings::PREFIX . $field);
		}

		foreach (Settings::STATUS_DEFAULTS as $outcome => $order_status_id) {
			if ($data['payment_qasimha_order_status_id_' . $outcome] === null) {
				$data['payment_qasimha_order_status_id_' . $outcome] = $order_status_id;
			}
		}

		if (!$data['payment_qasimha_environment']) {
			$data['payment_qasimha_environment'] = Settings::SANDBOX;
		}

		if (!$data['payment_qasimha_widget_product_selector']) {
			$data['payment_qasimha_widget_product_selector'] = Settings::DEFAULT_PRODUCT_SELECTOR;
		}

		if (!$data['payment_qasimha_widget_cart_selector']) {
			$data['payment_qasimha_widget_cart_selector'] = Settings::DEFAULT_CART_SELECTOR;
		}

		foreach (['sandbox_secret_key', 'production_secret_key'] as $field) {
			$stored = (string)$this->config->get(Settings::PREFIX . $field);

			$data[Settings::PREFIX . $field] = '';
			$data[Settings::PREFIX . $field . '_masked'] = $stored !== '' ? ClientFactory::maskKey($stored) : '';
		}

		$stored = (string)$this->config->get('payment_qasimha_webhook_secret');

		$data['payment_qasimha_webhook_secret'] = '';
		$data['payment_qasimha_webhook_secret_masked'] = $stored !== '' ? Logger::mask($stored) : '';

		$data['webhook_url'] = HTTP_CATALOG . 'index.php?route=' . ReturnUrlBuilder::ROUTE_WEBHOOK;
		$data['https_warning'] = !str_starts_with(HTTP_CATALOG, 'https://') && !preg_match('#^http://(localhost|127\.0\.0\.1)[:/]#', HTTP_CATALOG);

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view(self::ROUTE, $data));
	}

	public function save(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->allowed()) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->bootstrap();

			$values = $this->mergedSettings($this->request->post);

			$errors = $this->validateSettings($values);

			if ($errors) {
				$json['error'] = $errors;

				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('payment_qasimha', $values);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function test(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->allowed()) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->bootstrap();

			$settings = Settings::fromArray($this->mergedSettings($this->request->post));

			try {
				$client = ClientFactory::create($settings, $this->logger($settings), $this->platformVersion(), 'en');

				$counts = $client->orders()->counts();

				$json['success'] = sprintf($this->language->get('text_test_success'), $this->language->get('text_' . $settings->environment()), $counts->all);
			} catch (AuthenticationException $e) {
				$json['error'] = $this->language->get('error_test_auth');
			} catch (ConfigurationException $e) {
				$json['error'] = sprintf($this->language->get('error_test_config'), $e->getMessage());
			} catch (QasimhaException $e) {
				$json['error'] = sprintf($this->language->get('error_test_failed'), $e->errorCode ?: (string)$e->httpStatus ?: 'connection');
			} catch (\Throwable $e) {
				$this->logger($settings)->error('test connection failed', ['exception' => get_class($e)]);

				$json['error'] = sprintf($this->language->get('error_test_failed'), get_class($e));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function order(): string {
		if (!isset($this->request->get['order_id'])) {
			return '';
		}

		$order_id = (int)$this->request->get['order_id'];

		$this->load->model(self::ROUTE);

		$qasimha_order = $this->model_extension_qasimha_payment_qasimha->getOrder($order_id);

		if (!$qasimha_order) {
			return '';
		}

		$this->load->language(self::ROUTE);

		$user_token = $this->session->data['user_token'];

		$data['order_id'] = $order_id;
		$data['qasimha_order_id'] = $qasimha_order['qasimha_order_id'];
		$data['reference'] = $qasimha_order['reference'];
		$data['status'] = $qasimha_order['status'];
		$data['fulfilled'] = (bool)$qasimha_order['fulfilled'];
		$data['created'] = $qasimha_order['created'];
		$data['environment'] = $this->language->get('text_' . ($this->config->get('payment_qasimha_environment') === Settings::PRODUCTION ? Settings::PRODUCTION : Settings::SANDBOX));

		$data['fulfill'] = $this->url->link(self::ROUTE . '.fulfill', 'user_token=' . $user_token . '&order_id=' . $order_id, true);
		$data['refund'] = $this->url->link(self::ROUTE . '.refund', 'user_token=' . $user_token . '&order_id=' . $order_id, true);
		$data['check'] = $this->url->link(self::ROUTE . '.status', 'user_token=' . $user_token . '&order_id=' . $order_id, true);

		return $this->load->view(self::ROUTE . '_order', $data);
	}

	public function status(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->allowed()) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;

		$this->load->model(self::ROUTE);

		$qasimha_order = $this->model_extension_qasimha_payment_qasimha->getOrder($order_id);

		if (!$json && !$qasimha_order) {
			$json['error'] = $this->language->get('error_order_missing');
		}

		if (!$json) {
			$this->bootstrap();

			$settings = $this->settings();

			try {
				$client = ClientFactory::create($settings, $this->logger($settings), $this->platformVersion(), 'en');

				$order = $client->orders()->get($qasimha_order['qasimha_order_id']);

				$this->model_extension_qasimha_payment_qasimha->setStatus($order_id, (string)$order->status);

				$json['status'] = (string)$order->status;
				$json['success'] = sprintf(
					$this->language->get('text_status_result'),
					(string)$order->status,
					$this->currency->format((float)$order->capturedAmount, 'SAR'),
					$this->currency->format((float)$order->refundedAmount, 'SAR'),
					$this->currency->format((float)$order->refundableAmount, 'SAR')
				);
			} catch (QasimhaException $e) {
				$json['error'] = sprintf($this->language->get('error_api'), $e->errorCode ?: (string)$e->httpStatus ?: 'connection');
			} catch (\Throwable $e) {
				$this->logger($settings)->error('status check failed', ['orderId' => $order_id, 'exception' => get_class($e)]);

				$json['error'] = sprintf($this->language->get('error_api'), get_class($e));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function fulfill(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->allowed()) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;

		$this->load->model(self::ROUTE);

		$qasimha_order = $this->model_extension_qasimha_payment_qasimha->getOrder($order_id);

		if (!$json && !$qasimha_order) {
			$json['error'] = $this->language->get('error_order_missing');
		}

		if (!$json && $qasimha_order['fulfilled']) {
			$json['error'] = $this->language->get('error_already_fulfilled');
		}

		if (!$json) {
			$this->bootstrap();

			$settings = $this->settings();
			$logger = $this->logger($settings);

			try {
				$client = ClientFactory::create($settings, $logger, $this->platformVersion(), 'en');

				$result = $client->orders()->fulfill($qasimha_order['qasimha_order_id']);

				$this->model_extension_qasimha_payment_qasimha->setFulfilled($order_id, (string)$result->status);

				$comment = sprintf($this->language->get('text_history_fulfilled'), $qasimha_order['qasimha_order_id']);

				$this->model_extension_qasimha_payment_qasimha->addHistory($order_id, $settings->statusId('fulfilled') ?: (int)$qasimha_order['order_status_id'], $comment);

				$logger->info('order fulfilled', ['orderId' => $order_id, 'qasimhaOrderId' => $qasimha_order['qasimha_order_id'], 'status' => $result->status, 'actor' => $this->user->getId()]);

				$json['success'] = $this->language->get('text_fulfilled_success');
				$json['status'] = (string)$result->status;
			} catch (QasimhaException $e) {
				$logger->warn('fulfil refused', ['orderId' => $order_id, 'code' => $e->errorCode, 'httpStatus' => $e->httpStatus]);

				$json['error'] = $this->apiError($e);
			} catch (\Throwable $e) {
				$logger->error('fulfil failed', ['orderId' => $order_id, 'exception' => get_class($e)]);

				$json['error'] = sprintf($this->language->get('error_api'), get_class($e));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function refund(): void {
		$this->load->language(self::ROUTE);

		$json = [];

		if (!$this->allowed()) {
			$json['error'] = $this->language->get('error_permission');
		}

		$order_id = isset($this->request->get['order_id']) ? (int)$this->request->get['order_id'] : 0;

		$this->load->model(self::ROUTE);

		$qasimha_order = $this->model_extension_qasimha_payment_qasimha->getOrder($order_id);

		if (!$json && !$qasimha_order) {
			$json['error'] = $this->language->get('error_order_missing');
		}

		$amount = isset($this->request->post['amount']) ? (float)str_replace(',', '', (string)$this->request->post['amount']) : 0.0;

		if (!$json && ($amount <= 0 || round($amount, 2) != $amount)) {
			$json['error'] = $this->language->get('error_refund_amount');
		}

		if (!$json) {
			$this->bootstrap();

			$settings = $this->settings();
			$logger = $this->logger($settings);

			$reason = isset($this->request->post['reason']) ? trim(html_entity_decode((string)$this->request->post['reason'], ENT_QUOTES, 'UTF-8')) : '';

			try {
				$client = ClientFactory::create($settings, $logger, $this->platformVersion(), 'en');

				$request = ['amount' => $amount];

				if ($reason !== '') {
					$request['reason'] = mb_substr($reason, 0, 500);
				}

				$result = $client->orders()->refund($qasimha_order['qasimha_order_id'], $request);

				$this->model_extension_qasimha_payment_qasimha->setStatus($order_id, (string)$result->status);

				$comment = sprintf($this->language->get('text_history_refunded'), $this->currency->format($amount, 'SAR'), $qasimha_order['qasimha_order_id'], $this->currency->format((float)$result->refundedAmount, 'SAR'));

				$fully = $result->refundedAmount !== null && round($result->refundedAmount * 100) >= round((float)$qasimha_order['expected_total'] * 100);

				$this->model_extension_qasimha_payment_qasimha->addHistory($order_id, ($fully && $settings->statusId('refunded')) ? $settings->statusId('refunded') : (int)$qasimha_order['order_status_id'], $comment);

				$logger->info('order refunded', ['orderId' => $order_id, 'qasimhaOrderId' => $qasimha_order['qasimha_order_id'], 'amount' => $amount, 'refundedAmount' => $result->refundedAmount, 'status' => $result->status, 'actor' => $this->user->getId()]);

				$json['success'] = sprintf($this->language->get('text_refund_success'), $this->currency->format($amount, 'SAR'));
				$json['status'] = (string)$result->status;
			} catch (QasimhaException $e) {
				$logger->warn('refund refused', ['orderId' => $order_id, 'code' => $e->errorCode, 'httpStatus' => $e->httpStatus]);

				$json['error'] = $this->apiError($e);
			} catch (\Throwable $e) {
				$logger->error('refund failed', ['orderId' => $order_id, 'exception' => get_class($e)]);

				$json['error'] = sprintf($this->language->get('error_api'), get_class($e));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/payment')) {
			$this->load->model(self::ROUTE);

			$this->model_extension_qasimha_payment_qasimha->install();
		}
	}

	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/payment')) {
			$this->load->model(self::ROUTE);

			$this->model_extension_qasimha_payment_qasimha->uninstall();
		}
	}

	private function allowed(): bool {
		if (!isset($this->request->get['user_token']) || !isset($this->session->data['user_token'])) {
			return false;
		}

		if (!hash_equals((string)$this->session->data['user_token'], (string)$this->request->get['user_token'])) {
			return false;
		}

		return $this->user->hasPermission('modify', self::ROUTE);
	}

	private function mergedSettings(array $post): array {
		$values = [];

		foreach (Settings::KEYS as $field) {
			$key = Settings::PREFIX . $field;

			$values[$key] = isset($post[$key]) ? (is_string($post[$key]) ? trim($post[$key]) : $post[$key]) : '';
		}

		foreach (Settings::SECRET_KEYS as $field) {
			$key = Settings::PREFIX . $field;

			if ($values[$key] === '') {
				$values[$key] = (string)$this->config->get($key);
			}
		}

		return $values;
	}

	private function validateSettings(array $values): array {
		$errors = [];

		$environment = $values['payment_qasimha_environment'];

		if (!in_array($environment, [Settings::SANDBOX, Settings::PRODUCTION], true)) {
			$errors['environment'] = $this->language->get('error_environment');
		}

		foreach (['sandbox_secret_key' => Settings::SANDBOX, 'production_secret_key' => Settings::PRODUCTION] as $field => $key_environment) {
			$key = (string)$values[Settings::PREFIX . $field];

			if ($key !== '' && !ClientFactory::validSecretKey($key)) {
				$errors[$field] = $this->language->get('error_secret_key_format');
			} elseif ($key !== '' && !ClientFactory::keyMatchesEnvironment($key, $key_environment)) {
				$errors[$field] = $this->language->get('error_secret_key_env');
			} elseif ($key === '' && $values['payment_qasimha_status'] && $environment === $key_environment) {
				$errors[$field] = $this->language->get('error_secret_key_required');
			}
		}

		$publishable = (string)$values['payment_qasimha_publishable_key'];

		if ($publishable !== '' && !ClientFactory::validPublishableKey($publishable)) {
			$errors['publishable_key'] = $this->language->get('error_publishable_key');
		} elseif ($publishable !== '' && in_array($environment, [Settings::SANDBOX, Settings::PRODUCTION], true) && !ClientFactory::keyMatchesEnvironment($publishable, $environment)) {
			$errors['publishable_key'] = $this->language->get('error_publishable_key_env');
		}

		foreach (['min_total', 'max_total'] as $field) {
			$value = (string)$values[Settings::PREFIX . $field];

			if ($value !== '' && (!is_numeric($value) || (float)$value < 0)) {
				$errors[$field] = $this->language->get('error_amount');
			}
		}

		$min = (float)$values['payment_qasimha_min_total'];
		$max = (float)$values['payment_qasimha_max_total'];

		if (!isset($errors['min_total']) && !isset($errors['max_total']) && $min > 0 && $max > 0 && $max < $min) {
			$errors['max_total'] = $this->language->get('error_min_max');
		}

		foreach (['widget_product_selector', 'widget_cart_selector'] as $field) {
			if (mb_strlen((string)$values[Settings::PREFIX . $field]) > 500) {
				$errors[$field] = $this->language->get('error_selector');
			}
		}

		return $errors;
	}

	private function apiError(QasimhaException $e): string {
		if ($e instanceof ValidationException || in_array($e->errorCode, ['AMOUNT_EXCEEDED', 'INVALID_STATUS', 'INVALID_AMOUNT'], true)) {
			return sprintf($this->language->get('error_api_message'), $e->errorCode ?: 'VALIDATION_ERROR', Logger::scrub($e->getMessage()));
		}

		return sprintf($this->language->get('error_api'), $e->errorCode ?: (string)$e->httpStatus ?: 'connection');
	}

	private function settings(): Settings {
		return Settings::fromConfig(fn (string $key) => $this->config->get($key));
	}

	private function logger(Settings $settings): Logger {
		$log = new \Opencart\System\Library\Log('qasimha.log');

		return new Logger([$log, 'write'], $settings->debug());
	}

	private function platformVersion(): string {
		return defined('VERSION') ? (string)VERSION : '';
	}

	private function bootstrap(): void {
		require_once DIR_SYSTEM . 'library/qasimha/bootstrap.php';
	}
}
