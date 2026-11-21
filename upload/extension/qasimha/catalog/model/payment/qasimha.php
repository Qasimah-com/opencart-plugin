<?php
namespace Opencart\Catalog\Model\Extension\Qasimha\Payment;

class Qasimha extends \Opencart\System\Engine\Model {
	public function getMethods(array $address = []): array {
		$this->load->language('extension/qasimha/payment/qasimha');

		$status = (bool)$this->config->get('payment_qasimha_status');

		if ($status && $this->cart->hasSubscription()) {
			$status = false;
		}

		if ($status && !$this->currency->has('SAR')) {
			$status = false;
		}

		if ($status && ($this->session->data['currency'] ?? $this->config->get('config_currency')) !== 'SAR') {
			$status = false;
		}

		if ($status) {
			$total = (float)$this->currency->format($this->cart->getTotal(), 'SAR', 0, false);

			$min = (float)$this->config->get('payment_qasimha_min_total');
			$max = (float)$this->config->get('payment_qasimha_max_total');

			if (($min > 0 && $total < $min) || ($max > 0 && $total > $max)) {
				$status = false;
			}
		}

		$method_data = [];

		if ($status) {
			$option_data['qasimha'] = [
				'code' => 'qasimha.qasimha',
				'name' => $this->language->get('heading_title')
			];

			$method_data = [
				'code'       => 'qasimha',
				'name'       => $this->language->get('heading_title'),
				'option'     => $option_data,
				'sort_order' => $this->config->get('payment_qasimha_sort_order')
			];
		}

		return $method_data;
	}

	public function getOrder(int $order_id): array {
		$query = $this->db->query("SELECT qo.*, o.`order_status_id`, o.`total`, o.`currency_code`, o.`currency_value` FROM `" . DB_PREFIX . "qasimha_order` qo LEFT JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = qo.`order_id`) WHERE qo.`order_id` = '" . (int)$order_id . "'");

		return $query->num_rows ? $this->withExpectedTotal($query->row) : [];
	}

	public function getOrderByReference(string $reference): array {
		$query = $this->db->query("SELECT qo.*, o.`order_status_id`, o.`total`, o.`currency_code`, o.`currency_value` FROM `" . DB_PREFIX . "qasimha_order` qo LEFT JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = qo.`order_id`) WHERE qo.`reference` = '" . $this->db->escape($reference) . "'");

		return $query->num_rows ? $this->withExpectedTotal($query->row) : [];
	}

	public function saveOrder(int $order_id, string $qasimha_order_id, string $reference, string $token, string $status): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "qasimha_order` WHERE `order_id` = '" . (int)$order_id . "'");

		$this->db->query("INSERT INTO `" . DB_PREFIX . "qasimha_order` SET `order_id` = '" . (int)$order_id . "', `qasimha_order_id` = '" . $this->db->escape(substr($qasimha_order_id, 0, 64)) . "', `reference` = '" . $this->db->escape(substr($reference, 0, 64)) . "', `token` = '" . $this->db->escape(substr($token, 0, 64)) . "', `status` = '" . $this->db->escape(substr($status, 0, 32)) . "', `fulfilled` = '0', `created` = NOW()");
	}

	public function setStatus(int $order_id, string $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "qasimha_order` SET `status` = '" . $this->db->escape(substr($status, 0, 32)) . "' WHERE `order_id` = '" . (int)$order_id . "'");
	}

	public function rememberEvent(string $event_id): bool {
		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "qasimha_webhook_event` SET `event_id` = '" . $this->db->escape(substr($event_id, 0, 128)) . "', `received` = NOW()");

		return $this->db->countAffected() > 0;
	}

	public function forgetEvent(string $event_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "qasimha_webhook_event` WHERE `event_id` = '" . $this->db->escape(substr($event_id, 0, 128)) . "'");
	}

	private function withExpectedTotal(array $row): array {
		$row['expected_total'] = round((float)$row['total'] * ((float)$row['currency_value'] ?: 1.0), 2);

		return $row;
	}
}
