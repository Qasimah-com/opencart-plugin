<?php
namespace Opencart\Admin\Model\Extension\Qasimha\Payment;

class Qasimha extends \Opencart\System\Engine\Model {
	private const EVENTS = [
		[
			'code'        => 'qasimha_widget_product',
			'description' => 'Qasimha instalment widget on the product page',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/qasimha/payment/qasimha.productAfter'
		],
		[
			'code'        => 'qasimha_widget_cart',
			'description' => 'Qasimha instalment widget on the cart page',
			'trigger'     => 'catalog/view/checkout/cart/after',
			'action'      => 'extension/qasimha/payment/qasimha.cartAfter'
		]
	];

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "qasimha_order` (
			`order_id` INT(11) NOT NULL,
			`qasimha_order_id` VARCHAR(64) NOT NULL,
			`reference` VARCHAR(64) NOT NULL,
			`token` VARCHAR(64) NOT NULL,
			`status` VARCHAR(32) NOT NULL DEFAULT '',
			`fulfilled` TINYINT(1) NOT NULL DEFAULT '0',
			`created` DATETIME NOT NULL,
			PRIMARY KEY (`order_id`),
			UNIQUE KEY `reference` (`reference`),
			KEY `qasimha_order_id` (`qasimha_order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "qasimha_webhook_event` (
			`event_id` VARCHAR(128) NOT NULL,
			`received` DATETIME NOT NULL,
			PRIMARY KEY (`event_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->deleteEvents();

		foreach (self::EVENTS as $event) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "event` SET `code` = '" . $this->db->escape($event['code']) . "', `description` = '" . $this->db->escape($event['description']) . "', `trigger` = '" . $this->db->escape($event['trigger']) . "', `action` = '" . $this->db->escape($event['action']) . "', `status` = '1', `sort_order` = '0'");
		}

		$this->cache->delete('event');
	}

	public function uninstall(): void {
		$this->deleteEvents();

		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "qasimha_webhook_event`");
	}

	public function getOrder(int $order_id): array {
		$query = $this->db->query("SELECT qo.*, o.`order_status_id`, o.`total`, o.`currency_code`, o.`currency_value` FROM `" . DB_PREFIX . "qasimha_order` qo LEFT JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = qo.`order_id`) WHERE qo.`order_id` = '" . (int)$order_id . "'");

		if (!$query->num_rows) {
			return [];
		}

		$row = $query->row;

		$row['expected_total'] = round((float)$row['total'] * (float)($row['currency_value'] ?: 1), 2);

		return $row;
	}

	public function setStatus(int $order_id, string $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "qasimha_order` SET `status` = '" . $this->db->escape(substr($status, 0, 32)) . "' WHERE `order_id` = '" . (int)$order_id . "'");
	}

	public function setFulfilled(int $order_id, string $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "qasimha_order` SET `fulfilled` = '1', `status` = '" . $this->db->escape(substr($status, 0, 32)) . "' WHERE `order_id` = '" . (int)$order_id . "'");
	}

	public function addHistory(int $order_id, int $order_status_id, string $comment): void {
		try {
			$this->load->model('setting/store');

			if (isset($this->model_setting_store->createStoreInstance)) {
				$store = $this->model_setting_store->createStoreInstance(0, (string)$this->config->get('config_language'));

				$store->load->model('checkout/order');

				$store->model_checkout_order->addHistory($order_id, $order_status_id, $comment, false);

				return;
			}
		} catch (\Throwable $e) {
			$this->log->write('[qasimha] store instance history failed, writing directly: ' . get_class($e));
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "order` SET `order_status_id` = '" . (int)$order_status_id . "', `date_modified` = NOW() WHERE `order_id` = '" . (int)$order_id . "'");

		$this->db->query("INSERT INTO `" . DB_PREFIX . "order_history` SET `order_id` = '" . (int)$order_id . "', `order_status_id` = '" . (int)$order_status_id . "', `notify` = '0', `comment` = '" . $this->db->escape($comment) . "', `date_added` = NOW()");
	}

	private function deleteEvents(): void {
		foreach (self::EVENTS as $event) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "event` WHERE `code` = '" . $this->db->escape($event['code']) . "'");
		}
	}
}
