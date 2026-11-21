<?php
// Heading
$_['heading_title']                  = 'Qasimha';

// Text
$_['text_extension']                 = 'Extensions';
$_['text_edit']                      = 'Edit Qasimha';
$_['text_success']                   = 'Success: You have modified the Qasimha settings!';
$_['text_sandbox']                   = 'Sandbox';
$_['text_production']                = 'Production';
$_['text_test_success']              = 'Connected to the %s environment. Orders on this account: %d.';
$_['text_keep']                      = 'Stored: %s. Leave empty to keep it.';
$_['text_https_warning']             = 'The store URL is not HTTPS. Qasimha only returns shoppers to HTTPS store URLs (plain HTTP is accepted for localhost).';
$_['text_status_result']             = 'Qasimha status: %s. Captured %s, refunded %s, refundable %s.';
$_['text_fulfilled_success']         = 'The order was fulfilled in Qasimha.';
$_['text_refund_success']            = 'Refund of %s sent to Qasimha.';
$_['text_history_fulfilled']         = 'Fulfilled in Qasimha (order %s).';
$_['text_history_refunded']          = 'Refunded %s via Qasimha (order %s; refunded so far %s).';
$_['text_order_id']                  = 'Qasimha order';
$_['text_reference']                 = 'Reference sent';
$_['text_qasimha_status']            = 'Last known status';
$_['text_fulfilled']                 = 'Fulfilled';
$_['text_yes']                       = 'Yes';
$_['text_no']                        = 'No';
$_['text_environment']               = 'Environment';
$_['text_refund']                    = 'Refund';

// Tab
$_['tab_general']                    = 'General';
$_['tab_keys']                       = 'API keys';
$_['tab_statuses']                   = 'Order statuses';
$_['tab_widget']                     = 'Widget';

// Entry
$_['entry_status']                   = 'Status';
$_['entry_environment']              = 'Environment';
$_['entry_sandbox_secret_key']       = 'Sandbox secret key';
$_['entry_production_secret_key']    = 'Production secret key';
$_['entry_publishable_key']          = 'Publishable key';
$_['entry_webhook_secret']           = 'Webhook secret';
$_['entry_webhook_url']              = 'Webhook URL';
$_['entry_order_status_pending']     = 'Awaiting checkout';
$_['entry_order_status_confirmed']   = 'Payment confirmed';
$_['entry_order_status_fulfilled']   = 'Fulfilled';
$_['entry_order_status_refunded']    = 'Fully refunded';
$_['entry_order_status_voided']      = 'Voided';
$_['entry_order_status_declined']    = 'Declined';
$_['entry_min_total']                = 'Minimum total';
$_['entry_max_total']                = 'Maximum total';
$_['entry_widget_product']           = 'Show on product pages';
$_['entry_widget_cart']              = 'Show on the cart page';
$_['entry_widget_product_selector']  = 'Product page placement';
$_['entry_widget_cart_selector']     = 'Cart page placement';
$_['entry_debug']                    = 'Debug log';
$_['entry_sort_order']               = 'Sort order';
$_['entry_refund_amount']            = 'Amount';
$_['entry_refund_reason']            = 'Reason';

// Help
$_['help_environment']               = 'Sandbox uses the sk_test_ key and never moves money; production uses the sk_live_ key.';
$_['help_secret_key']                = 'From the Merchant Portal, Settings → API keys. Stored in the store settings and never shown again in full.';
$_['help_publishable_key']           = 'pk_test_ or pk_live_. The only key that reaches the shopper\'s browser; it powers the instalment widget.';
$_['help_webhook_secret']            = 'Set the webhook URL below in the Merchant Portal and paste the secret it shows here. Deliveries without a valid signature are rejected.';
$_['help_webhook_url']               = 'Register this URL in the Merchant Portal so refunds and voids made outside the store reach it.';
$_['help_statuses']                  = 'Orders move to these statuses as Qasimha reports them. An order is only marked paid after the extension has re-read it from Qasimha and found it confirmed with the same reference and total.';
$_['help_total']                     = 'Qasimha is offered only when the cart total in riyals is within this range. Leave 0 for no limit; the platform\'s own limits still apply.';
$_['help_widget']                    = 'Places the instalment summary after the first element matching one of these CSS selectors, tried left to right (separate alternatives with ||). The widget renders the riyal symbol and the plans Qasimha returns; it never computes an instalment itself.';
$_['help_debug']                     = 'Writes each step to storage/logs/qasimha.log. Keys and customer data are never written.';
$_['help_refund']                    = 'Refunds are sent to Qasimha first; the order history is updated only when Qasimha accepts the refund.';

// Button
$_['button_test']                    = 'Test connection';
$_['button_fulfill']                 = 'Fulfil in Qasimha';
$_['button_refund']                  = 'Refund via Qasimha';
$_['button_check']                   = 'Check status';

// Error
$_['error_permission']               = 'Warning: You do not have permission to modify Qasimha!';
$_['error_warning']                  = 'Warning: Please check the form carefully for errors!';
$_['error_environment']              = 'Choose sandbox or production.';
$_['error_secret_key_format']        = 'A secret key looks like sk_test_… or sk_live_… with letters and digits only.';
$_['error_secret_key_env']           = 'This key belongs to the other environment.';
$_['error_secret_key_required']      = 'A secret key for the selected environment is required while the extension is enabled.';
$_['error_publishable_key']          = 'A publishable key looks like pk_test_… or pk_live_….';
$_['error_publishable_key_env']      = 'The publishable key belongs to the other environment.';
$_['error_amount']                   = 'Enter a positive number or 0.';
$_['error_min_max']                  = 'The maximum must not be lower than the minimum.';
$_['error_selector']                 = 'The placement selector is too long.';
$_['error_test_auth']                = 'Qasimha rejected the key. Check the key and the environment.';
$_['error_test_config']              = 'Configuration: %s';
$_['error_test_failed']              = 'Could not reach Qasimha (%s).';
$_['error_order_missing']            = 'This order has no Qasimha payment.';
$_['error_already_fulfilled']        = 'This order was already fulfilled in Qasimha.';
$_['error_refund_amount']            = 'Enter a refund amount with at most two decimals.';
$_['error_api']                      = 'Qasimha did not accept the request (%s).';
$_['error_api_message']              = 'Qasimha did not accept the request: %s — %s';
