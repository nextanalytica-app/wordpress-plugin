<?php
/**
 * WooCommerce orders as purchases, from the browser: on the order-received page, a paid order's number, total and
 * currency go to the tag once, so the purchase keeps the visit's channel. Not on `woocommerce_thankyou`, which a
 * block-based confirmation page runs only with its Additional Information block, and sometimes twice: the page is
 * recognized itself, and the order key in its address proves it is the buyer's. With a server key, the same script
 * tells the site when an ad blocker stopped the tag, and the server sends the order instead (orders-server.php).
 */

if (!defined('ABSPATH')) {
	exit;
}

function nextanalytica_declare_compatibility() {
	if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', NEXTANALYTICA_FILE, true);
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', NEXTANALYTICA_FILE, true);
	}
}
add_action('before_woocommerce_init', 'nextanalytica_declare_compatibility');

/** The order on this order-received page, when its key matches; else null. */
function nextanalytica_received_order() {
	if (!function_exists('is_order_received_page') || !is_order_received_page()) {
		return null;
	}
	$order = wc_get_order(absint(get_query_var('order-received')));
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the order key is the proof, as WooCommerce's own page uses it.
	$key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
	if (!$order || $key === '' || !hash_equals($order->get_order_key(), $key)) {
		return null;
	}
	return $order;
}

function nextanalytica_order_received() {
	if (nextanalytica_key() === '') {
		return;
	}
	$order = nextanalytica_received_order();
	if (!$order || $order->get_meta('_nextanalytica_sent') || $order->get_meta('_nextanalytica_skip')) {
		return;
	}
	// waiting for consent, and the buyer said no or hasn't answered: neither the page nor the server sends it, also
	// when it's paid later (a bank transfer is unpaid here) or the tag isn't on this page
	if (nextanalytica_wait_for_consent() && function_exists('wp_has_consent') && !wp_has_consent('statistics')) {
		$order->update_meta_data('_nextanalytica_skip', time());
		$order->save();
		return;
	}
	if (!$order->is_paid() || !wp_script_is('nextanalytica', 'enqueued')) {
		return;
	}
	$beacon = nextanalytica_server_key() !== '' && !nextanalytica_server_paused()
		? array('url' => rest_url('nextanalytica/v1/undelivered'), 'order' => $order->get_id(), 'key' => $order->get_order_key())
		: null;
	wp_add_inline_script('nextanalytica', nextanalytica_order_js($order->get_order_number(), $order->get_total(), $order->get_currency(), $beacon), 'before');
	$order->update_meta_data('_nextanalytica_sent', time());
	$order->save();
}
add_action('wp_enqueue_scripts', 'nextanalytica_order_received', 7);
