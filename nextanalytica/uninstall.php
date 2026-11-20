<?php
/** Removing the plugin forgets its settings, the server key and the 1.0 key. Orders keep their small "sent" marks. */
if (!defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}
foreach (array('nextanalytica_project_key', 'nextanalytica_wait_for_consent', 'nextanalytica_server_key', 'nextanalytica_server_key_at', 'nextanalytica_connected_host', 'nextanalytica_failed_orders', 'nextanalytica_token') as $nextanalytica_option) {
	delete_option($nextanalytica_option);
}
