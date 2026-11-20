<?php
/**
 * Plugin Name:       nextanalytica
 * Plugin URI:        https://nextanalytica.app/docs/tracking/wordpress
 * Description:       Connect your site to nextanalytica in a few clicks: the tag on every public page, consent from your cookie banner, and WooCommerce orders as purchases. Your agent reads the numbers.
 * Version:           1.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            nextanalytica
 * Author URI:        https://nextanalytica.app
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nextanalytica
 */

if (!defined('ABSPATH')) {
	exit;
}

define('NEXTANALYTICA_VERSION', '1.1.0');
define('NEXTANALYTICA_FILE', __FILE__);

require_once __DIR__ . '/includes/core.php';
require_once __DIR__ . '/includes/options.php';
require_once __DIR__ . '/includes/tag.php';
require_once __DIR__ . '/includes/consent.php';
require_once __DIR__ . '/includes/woocommerce.php';
require_once __DIR__ . '/includes/orders-server.php';
if (is_admin()) {
	require_once __DIR__ . '/includes/connect.php';
	require_once __DIR__ . '/includes/admin.php';
}
if (defined('WP_CLI') && WP_CLI) {
	require_once __DIR__ . '/includes/cli.php';
}
