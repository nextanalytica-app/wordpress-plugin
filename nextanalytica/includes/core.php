<?php
/**
 * The plugin's pure parts: the keys' shapes, the tag's attributes, the small scripts it prints, the server event, the
 * Connect address and the site's host. No WordPress functions here, so `php tests/core-test.php` (beside the plugin's
 * folder) checks them alone.
 */

if (!defined('ABSPATH')) {
	exit;
}

define('NEXTANALYTICA_TAG_SRC', 'https://t.nextanalytica.app/t.js');
define('NEXTANALYTICA_SERVER_URL', 'https://t.nextanalytica.app/s');
if (!defined('NEXTANALYTICA_CONNECT_URL')) {
	/** Where Connect goes; a local copy of nextanalytica can be named in wp-config.php for development. */
	define('NEXTANALYTICA_CONNECT_URL', 'https://nextanalytica.app/connect');
}
/** The longest settings address Connect takes back (the web app refuses longer ones). */
define('NEXTANALYTICA_RETURN_MAX', 300);

/** A project key from nextanalytica (Tracking): na_ and 8 to 64 letters, digits, _ or -. */
function nextanalytica_valid_key($key) {
	return is_string($key) && preg_match('/^na_[A-Za-z0-9_-]{8,64}$/', $key) === 1;
}

/** A server key (Tracking, Keys): nask_ and 20 to 64 letters, digits, _ or -, as the edge checks it. */
function nextanalytica_valid_server_key($key) {
	return is_string($key) && preg_match('/^nask_[A-Za-z0-9_-]{20,64}$/', $key) === 1;
}

/** The attributes `t.js` reads from its own line, exactly as `get_tag` writes them. */
function nextanalytica_tag_attributes($key, $wait_for_consent) {
	$a = array('data-project' => $key);
	if ($wait_for_consent) {
		$a['data-cookieless'] = 'off';
	}
	return $a;
}

/**
 * WordPress's script tag for t.js, with our attributes added to that tag only: WordPress hands over the inline scripts
 * printed before it in the same string.
 */
function nextanalytica_with_attributes($script_html, $attrs) {
	$add = '';
	foreach ($attrs as $name => $value) {
		$add .= ' ' . preg_replace('/[^a-z0-9-]/', '', strtolower($name)) . '="' . htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') . '"';
	}
	$ours = '/<script\b(?=[^>]*\bsrc=["\']' . preg_quote(NEXTANALYTICA_TAG_SRC, '/') . '["\'])/';
	return preg_replace($ours, '<script' . $add, $script_html, 1);
}

/** Until t.js has loaded, a stand-in keeps the page's calls in `__q`, in order; t.js takes them over (as the npm package's). */
function nextanalytica_stub_js() {
	return '(function(w){if(w.nextanalytica)return;var q=[],n={__q:q};'
		. '["consent","track","order","identify","group","setPersonProperties","reset"].forEach(function(m){n[m]=function(){q.push([m,[].slice.call(arguments)])}});'
		. 'w.nextanalytica=n;})(window);';
}

/**
 * The visitor's statistics answer from the WP Consent API, to the tag. A yes when a banner manages consent
 * (`wp_consent_type` is set) and `wp_has_consent` says so; a no only when the visitor said no (the category's cookie is
 * `deny`), since a no in "wait for consent" mode drops what the tag holds for a later yes; nothing while unanswered.
 * Read when the page is ready (the API's script may come after this one), when the banner sets its type, and on every
 * change.
 */
function nextanalytica_consent_js() {
	return '(function(w,d){function na(){return w.nextanalytica}'
		. 'function read(){if(typeof w.wp_has_consent!=="function"||!(w.wp_consent_type||w.wp_fallback_consent_type))return;'
		. 'var p=(w.consent_api&&w.consent_api.cookie_prefix)||"wp_consent",m=d.cookie.match(new RegExp("(?:^|; )"+p+"_statistics=([^;]*)"));'
		. 'if((m?m[1]:"")==="deny")na().consent(false);else if(w.wp_has_consent("statistics"))na().consent(true);}'
		. 'd.addEventListener("wp_listen_for_consent_change",function(e){var v=e.detail&&e.detail.statistics;'
		. 'if(v==="allow")na().consent(true);else if(v==="deny")na().consent(false);});'
		. 'd.addEventListener("wp_consent_type_defined",read);'
		. 'if(d.readyState==="loading")d.addEventListener("DOMContentLoaded",read);else read();'
		. '})(window,document);';
}

/** JSON that can't end a script or open markup, whatever the order holds. */
function nextanalytica_json($v) {
	return json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}

/**
 * A finished order as the tag's `order` call: its number, its total and its currency. With `$beacon` (a server key is
 * set), the page checks whether t.js arrived: 5 s on when its load failed, 15 s on otherwise. If the stand-in is still
 * there (an ad blocker stopped t.js), it tells the site, whose server then sends the order. `$beacon`: array('url' => …, 'order' => id, 'key' => order key).
 */
function nextanalytica_order_js($ref, $value, $currency, $beacon) {
	$o = array('ref' => substr((string) $ref, 0, 100), 'value' => round((float) $value, 2), 'currency' => strtoupper(substr((string) $currency, 0, 3)));
	$js = '(function(w){var n=w.nextanalytica=w.nextanalytica||{__q:[]};'
		. 'if(n.__q&&!n.order){n.order=function(){n.__q.push(["order",[].slice.call(arguments)])}}'
		. 'n.order(' . nextanalytica_json($o) . ');';
	if ($beacon) {
		// t.js failed to load (an ad blocker): tell the site after 5 s. Still loading on a slow network: wait until 15 s,
		// since a t.js that arrives after the site was told would send the order a second time.
		$js .= 'var failed=false;w.addEventListener("error",function(e){var s=e.target;if(s&&s.src&&s.src.indexOf(' . nextanalytica_json(NEXTANALYTICA_TAG_SRC) . ')===0)failed=true},true);'
			. 'function held(){return w.nextanalytica&&w.nextanalytica.__q}'
			. 'function tell(){if(!held()||!w.fetch)return;w.fetch(' . nextanalytica_json($beacon['url']) . ',{method:"POST",credentials:"omit",keepalive:true,'
			. 'headers:{"Content-Type":"application/json"},body:JSON.stringify(' . nextanalytica_json(array('order' => (int) $beacon['order'], 'key' => (string) $beacon['key'])) . ')})'
			. '.catch(function(){})}'
			. 'setTimeout(function(){if(failed)tell();else setTimeout(tell,10000)},5000);';
	}
	return $js . '})(window);';
}

/** One order as `POST /s` takes it: the site's own id for the buyer, the order number, its total and currency, when it was paid (ms). */
function nextanalytica_server_event($user_id, $ref, $value, $currency, $paid_at) {
	return array(
		'type' => 'order',
		'user_id' => substr((string) $user_id, 0, 200),
		'value' => round((float) $value, 2),
		'currency' => strtoupper(substr((string) $currency, 0, 3)),
		'ref' => substr((string) $ref, 0, 100),
		'ts' => (int) $paid_at * 1000,
	);
}

/** Where Connect sends the admin; '' when the settings address is too long for it (then the key is pasted instead). */
function nextanalytica_connect_url($site, $return, $state) {
	if (strlen($return) > NEXTANALYTICA_RETURN_MAX) {
		return '';
	}
	return NEXTANALYTICA_CONNECT_URL . '?' . http_build_query(array('site' => $site, 'return' => $return, 'state' => $state), '', '&', PHP_QUERY_RFC3986);
}

/** A one-time value that ties Connect's way back to the admin who started it: 32 random bytes, base64url. */
function nextanalytica_new_state() {
	return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/** A site address's host: lower case, no port, no leading www. */
function nextanalytica_host($url) {
	$h = strtolower((string) (function_exists('wp_parse_url')
		? wp_parse_url((string) $url, PHP_URL_HOST)
		: parse_url((string) $url, PHP_URL_HOST))); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- outside WordPress, in the plain-PHP checks, only.
	return preg_replace('/^www\./', '', $h);
}

/**
 * Where this copy of the site runs, against the host it was connected on: 'same', 'subdomain' (a staging copy such as
 * staging.shop.example, whose visits the edge would count) or 'other'. Not connected yet counts as the same.
 */
function nextanalytica_host_state($connected, $current) {
	$connected = preg_replace('/^www\./', '', strtolower((string) $connected));
	$current = preg_replace('/^www\./', '', strtolower((string) $current));
	if ($connected === '' || $connected === $current) {
		return 'same';
	}
	$suffix = '.' . $connected;
	return substr($current, -strlen($suffix)) === $suffix ? 'subdomain' : 'other';
}
