<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/mobilepayWebhookSync.php --- ver 5.1.1 --- 2026-12-18 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// Reconciles the MobilePay/Vipps webhook registration for one account with the callback
// url this installation expects: fetches an access token, lists the registered webhooks,
// deletes the ones pointing at an old url for this db and registers the right one.
//
// This lives in its own file rather than inline in includes/betweenUpdates.php so the
// api base url can be pointed at Vipps' test environment - or at a local stub - and the
// outcome asserted. It touches no database: the caller reads the credentials and writes
// the webhook secret and the reconciliation marker, and decides what to log.
//
// 20260812 Sawaneh Extracted from includes/betweenUpdates.php so the reconciliation can be
//                  tested: happy path, 4xx/5xx from each of the four calls, a 2xx list with
//                  an unexpected payload, and a stale webhook that cannot be deleted.
// 20260921 Sawaneh Those tests now exist: tests/characterization/includes/MobilepayWebhookSyncTest.test.php
//                  against a local stub. They showed the body-less token POST stalling 1 s in libcurl;
//                  it is sent with an empty body now.
// 20261216 CL/MMR SST-1060 mobilepay_webhook_expected_url(), mobilepay_webhook_is_own() and mobilepay_webhook_delete_own() for delete_mobilepay_webhook.php.
//                 Only the account's own webhook is deleted: scheme, host, port and path of the url built from the configured webhook_base_url, as the login reconciliation builds it, and exactly this db.
//                 Without a valid https webhook_base_url nothing is sent to Vipps.
//                 Codex review 2: a base url with a query, fragment or credentials is not valid either.
// 20261217 CL/MMR SST-1060 Reject embedded whitespace and control characters in webhook_base_url before contacting Vipps.
// 20261218 CDX/NTR SST-1060 Support the installation URL in manual webhook setup and deletion while preserving legacy callback addresses.
// 20261218 CDX/NTR SST-1060 Reject backslashes in configured webhook URLs before contacting Vipps.

if (!function_exists('mobilepay_webhook_call')) {
	/**
	 * Performs one request against the Vipps API.
	 *
	 * @param string      $method   'GET', 'POST' or 'DELETE'.
	 * @param string      $url      Absolute url.
	 * @param array       $headers  Request headers.
	 * @param string|null $body     Request body, or null for none.
	 * @param array       $options  'connectTimeout' and 'timeout' in seconds.
	 * @return array{
	 *   ok: bool,        True only on a 2xx response.
	 *   httpCode: int,   Status code, 0 when no response was received.
	 *   body: string,    Response body, '' when the transport failed.
	 *   error: string,   Curl error, or '' when the transport succeeded.
	 * }
	 */
	function mobilepay_webhook_call($method, $url, array $headers, $body = null, array $options = array())
	{
		$options += array('connectTimeout' => 5, 'timeout' => 10);
		$ch = curl_init($url);
		if ($ch === false) {
			return array('ok' => false, 'httpCode' => 0, 'body' => '', 'error' => 'curl_init failed');
		}
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, (int)$options['connectTimeout']);
		curl_setopt($ch, CURLOPT_TIMEOUT, (int)$options['timeout']);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		if ($method === 'POST') {
			curl_setopt($ch, CURLOPT_POST, true);
			// Always set, also when empty: a POST without POSTFIELDS makes libcurl announce a
			// body and wait a full second for "100 Continue" before it sends the request.
			curl_setopt($ch, CURLOPT_POSTFIELDS, $body === null ? '' : $body);
		} elseif ($method !== 'GET') {
			curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
		}
		$raw  = curl_exec($ch);
		$err  = curl_error($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		return array(
			'ok'       => ($raw !== false && $code >= 200 && $code < 300),
			'httpCode' => $code,
			'body'     => ($raw === false ? '' : (string)$raw),
			'error'    => $err,
		);
	}
}

if (!function_exists('mobilepay_webhook_configured_urls')) {
	/** @return array{baseUrl: string, installationUrl: string} The account's legacy base and installation URL settings. */
	function mobilepay_webhook_configured_urls()
	{
		$q = db_select("select var_name, var_value from settings where var_grp = 'mobilepay' and var_name in ('webhook_base_url', 'webhook_installation_url') order by id", __FILE__ . " linje " . __LINE__);
		$values = array();
		while ($row = db_fetch_array($q)) {
			$values[$row['var_name']] ??= (string)$row['var_value'];
		}
		return array(
			'baseUrl' => $values['webhook_base_url'] ?? '',
			'installationUrl' => $values['webhook_installation_url'] ?? '',
		);
	}
}

if (!function_exists('mobilepay_webhook_expected_url')) {
	/**
	 * Build the account's callback from its configured installation URL or legacy base URL.
	 *
	 * @param string $baseUrl         The legacy mobilepay/webhook_base_url above the /pos directory.
	 * @param string $db              The account's database name.
	 * @param string $installationUrl The mobilepay/webhook_installation_url, including the installation path.
	 * @return string|null The url, or null when the selected url is not a plain https url with a host (no query, fragment,
	 *                     credentials, backslashes, whitespace or control characters) or db is empty.
	 */
	function mobilepay_webhook_expected_url($baseUrl, $db, $installationUrl = '')
	{
		$installationUrl = trim((string)$installationUrl);
		$legacy = $installationUrl === '';
		$url = $legacy ? trim((string)$baseUrl) : $installationUrl;
		$parts = $url !== '' ? parse_url($url) : false;
		if (!is_array($parts) || empty($parts['host']) || strtolower($parts['scheme'] ?? '') !== 'https' || (string)$db === '') {
			return null;
		}
		// The callback path and db are appended to the base, so a query, fragment or credentials in it would put them
		// after a '?' or '#' and make another page on the host (e.g. other.php?db=...) look like this account's callback.
		// parse_url() also accepts backslashes, embedded spaces and control characters.
		if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])
			|| strpbrk($url, '?#@\\') !== false || preg_match('/[\x00-\x20\x7F]/', $url)) {
			return null;
		}
		$installationPath = $legacy ? '/pos' : '';
		return rtrim($url, '/') . $installationPath . '/debitor/payments/mobilepay/webhook_recive.php?db=' . rawurlencode((string)$db);
	}
}

if (!function_exists('mobilepay_webhook_is_own')) {
	/**
	 * Tells whether one entry of the webhook list is this installation's callback for one account.
	 *
	 * Several accounts and servers can share a MobilePay agreement, so the list can hold other accounts' webhooks.
	 * An entry is ours only when its url has the scheme, host (case-insensitive), port and path of $expectedUrl and
	 * its db argument is exactly $db: 'acme' must not match 'acme2', and a webhook for an account with the same name
	 * on another host is not ours either.
	 *
	 * @param mixed  $webhook     One entry of the list body (untrusted input).
	 * @param string $expectedUrl mobilepay_webhook_expected_url() for this account.
	 * @param string $db          The account's database name.
	 * @return bool True when the entry is this installation's callback for $db.
	 */
	function mobilepay_webhook_is_own($webhook, $expectedUrl, $db)
	{
		$db       = (string)$db;
		$expected = parse_url((string)$expectedUrl);
		if ($db === '' || !is_array($expected) || !isset($expected['host'], $expected['path'])
			|| !is_array($webhook) || !isset($webhook['url']) || !is_string($webhook['url'])) {
			return false;
		}
		$parts = parse_url($webhook['url']);
		if (!is_array($parts) || !isset($parts['scheme'], $parts['host'], $parts['path'], $parts['query'])) {
			return false;
		}
		$args = array();
		parse_str($parts['query'], $args);
		return strtolower($parts['scheme']) === strtolower((string)($expected['scheme'] ?? ''))
			&& strtolower($parts['host']) === strtolower($expected['host'])
			&& ($parts['port'] ?? null) === ($expected['port'] ?? null)
			&& $parts['path'] === $expected['path']
			&& isset($args['db']) && $args['db'] === $db;
	}
}

if (!function_exists('mobilepay_webhook_delete_own')) {
	/**
	 * Deletes this account's own webhook(s) at Vipps and reports what happened; prints nothing.
	 *
	 * Nothing is sent to Vipps unless the configured base url gives an expected callback url. No DELETE is sent
	 * when the list is empty, cannot be read or holds no webhook of this account.
	 *
	 * @param array $config Keys:
	 *                      'apiBase'        Base url of the Vipps API, default 'https://api.vipps.no'.
	 *                      'baseUrl'         The account's legacy mobilepay/webhook_base_url setting.
	 *                      'installationUrl' The mobilepay/webhook_installation_url setting, default empty.
	 *                      'db'             The account's database name.
	 *                      'clientId', 'clientSecret', 'subscriptionKey', 'msn'  Credentials.
	 *                      'systemHeaders'  Extra Vipps-System-* headers sent with every call.
	 * @return array{
	 *   status: string,     'not_configured', 'not_reached', 'none' or 'done'.
	 *   host: string,       Host of the expected callback url, '' when not configured.
	 *   httpCode: int,      Status of the failed token or list call ('not_reached'), else 0.
	 *   deleted: array,     One {url: string, ok: bool, httpCode: int} per DELETE sent ('done').
	 * }
	 */
	function mobilepay_webhook_delete_own(array $config)
	{
		$config += array('apiBase' => 'https://api.vipps.no', 'systemHeaders' => array());
		$result = array('status' => 'not_configured', 'host' => '', 'httpCode' => 0, 'deleted' => array());
		$db = (string)$config['db'];
		$expectedUrl = mobilepay_webhook_expected_url($config['baseUrl'], $db, $config['installationUrl'] ?? '');
		if ($expectedUrl === null) {
			return $result;
		}
		$result['host'] = (string)parse_url($expectedUrl, PHP_URL_HOST);
		$result['status'] = 'not_reached';
		$base = rtrim((string)$config['apiBase'], '/');
		$credentials = array(
			'Client_id: ' . $config['clientId'],
			'Client_secret: ' . $config['clientSecret'],
			'Ocp-Apim-Subscription-Key: ' . $config['subscriptionKey'],
			'Merchant-Serial-Number: ' . $config['msn'],
		);

		$token = mobilepay_webhook_call('POST', $base . '/accesstoken/get',
			array_merge(array('Content-Type: application/json'), $credentials, $config['systemHeaders'], array('Content-Length: 0')));
		$tokenBody = $token['ok'] ? json_decode($token['body'], true) : null;
		if (!is_array($tokenBody) || !isset($tokenBody['access_token']) || !is_string($tokenBody['access_token']) || $tokenBody['access_token'] === '') {
			$result['httpCode'] = $token['httpCode'];
			return $result;
		}
		$headers = array_merge(array('Content-Type: application/json', 'Authorization: Bearer ' . $tokenBody['access_token']), $credentials, $config['systemHeaders']);

		$list = mobilepay_webhook_call('GET', $base . '/webhooks/v1/webhooks', $headers);
		$listBody = $list['ok'] ? json_decode($list['body'], true) : null;
		if (!is_array($listBody) || !isset($listBody['webhooks']) || !is_array($listBody['webhooks'])) {
			$result['httpCode'] = $list['httpCode'];
			return $result;
		}
		$own = array();
		foreach ($listBody['webhooks'] as $webhook) {
			if (mobilepay_webhook_is_own($webhook, $expectedUrl, $db) && isset($webhook['id']) && is_scalar($webhook['id']) && (string)$webhook['id'] !== '') {
				$own[] = $webhook;
			}
		}
		if (!$own) {
			$result['status'] = 'none';
			return $result;
		}
		$result['status'] = 'done';
		foreach ($own as $webhook) {
			$delete = mobilepay_webhook_call('DELETE', $base . '/webhooks/v1/webhooks/' . rawurlencode((string)$webhook['id']), $headers);
			$result['deleted'][] = array('url' => $webhook['url'], 'ok' => $delete['ok'], 'httpCode' => $delete['httpCode']);
		}
		return $result;
	}
}

if (!function_exists('mobilepay_webhook_events')) {
	/**
	 * The events the POS webhook subscribes to.
	 *
	 * @return array  Vipps event names.
	 */
	function mobilepay_webhook_events()
	{
		return array(
			'epayments.payment.authorized.v1',
			'user.checked-in.v1',
			'epayments.payment.cancelled.v1',
			'epayments.payment.aborted.v1',
			'epayments.payment.expired.v1',
			'epayments.payment.terminated.v1',
		);
	}
}

if (!function_exists('mobilepay_webhook_sync')) {
	/**
	 * Reconciles the registered webhooks for one account with $config['expectedUrl'].
	 *
	 * Reconciled is deliberately strict: it is true only when the expected webhook is
	 * registered AND every stale webhook for this db was actually deleted. The caller uses
	 * it as the one-shot marker, so anything less has to be retried on the next login
	 * rather than remembered as done.
	 *
	 * @param array $config  Keys:
	 *                       'apiBase'         Base url, e.g. 'https://api.vipps.no'.
	 *                       'expectedUrl'     The callback url this installation wants.
	 *                       'db'              Account database name, used to spot stale rows.
	 *                       'clientId', 'clientSecret', 'subscriptionKey', 'msn'  Credentials.
	 *                       'connectTimeout', 'timeout'  Optional, seconds.
	 * @return array{
	 *   reconciled: bool,          True when the expected webhook is registered and no stale one remains.
	 *   secret: string|null,       Secret of a newly registered webhook, or null when none was registered.
	 *   registered: bool,          True when this call registered the webhook.
	 *   staleDeleted: int,         Number of stale webhooks deleted.
	 *   staleDeleteFailed: bool,   True when a stale webhook could not be deleted.
	 *   errors: array,             Human-readable failures, in the order they happened.
	 * }
	 */
	function mobilepay_webhook_sync(array $config)
	{
		$config += array('apiBase' => 'https://api.vipps.no', 'connectTimeout' => 5, 'timeout' => 10);
		$result = array(
			'reconciled'        => false,
			'secret'            => null,
			'registered'        => false,
			'staleDeleted'      => 0,
			'staleDeleteFailed' => false,
			'errors'            => array(),
		);

		$base        = rtrim((string)$config['apiBase'], '/');
		$expectedUrl = (string)$config['expectedUrl'];
		$db          = (string)$config['db'];
		if ($expectedUrl === '' || $db === '') {
			$result['errors'][] = 'expectedUrl and db are both required';
			return $result;
		}
		$timeouts = array('connectTimeout' => $config['connectTimeout'], 'timeout' => $config['timeout']);

		$token = mobilepay_webhook_call('POST', $base . '/accesstoken/get', array(
			'Content-Type: application/json',
			'Client_id: ' . $config['clientId'],
			'Client_secret: ' . $config['clientSecret'],
			'Ocp-Apim-Subscription-Key: ' . $config['subscriptionKey'],
			'Merchant-Serial-Number: ' . $config['msn'],
			'Content-Length: 0',
		), null, $timeouts);
		if (!$token['ok']) {
			$result['errors'][] = 'accesstoken request failed (curl: ' . $token['error'] . ', http: ' . $token['httpCode'] . ')';
			return $result;
		}
		$tokenBody   = json_decode($token['body'], true);
		$accessToken = is_array($tokenBody) && isset($tokenBody['access_token']) ? $tokenBody['access_token'] : null;
		if (!$accessToken) {
			$result['errors'][] = 'accesstoken response held no access_token';
			return $result;
		}

		$headers = array(
			'Authorization: Bearer ' . $accessToken,
			'Ocp-Apim-Subscription-Key: ' . $config['subscriptionKey'],
			'Merchant-Serial-Number: ' . $config['msn'],
			'Content-Type: application/json',
		);

		$list = mobilepay_webhook_call('GET', $base . '/webhooks/v1/webhooks', $headers, null, $timeouts);
		if (!$list['ok']) {
			// A non-2xx list must not be read as "no webhooks registered": that would
			// register a duplicate and report success.
			$result['errors'][] = 'webhook list request failed (curl: ' . $list['error'] . ', http: ' . $list['httpCode'] . ')';
			return $result;
		}
		$listBody = json_decode($list['body'], true);
		if (!is_array($listBody) || !isset($listBody['webhooks']) || !is_array($listBody['webhooks'])) {
			// A 2xx body still has to have the expected shape.
			$result['errors'][] = 'webhook list returned http ' . $list['httpCode'] . ' with no webhooks array';
			return $result;
		}

		$expectedExists = false;
		foreach ($listBody['webhooks'] as $webhook) {
			// Entries from a 2xx body are still untrusted input.
			if (!is_array($webhook) || !isset($webhook['url'])) {
				continue;
			}
			if ($webhook['url'] === $expectedUrl) {
				$expectedExists = true;
				continue;
			}
			// The db has to match exactly. A substring test would treat every account whose
			// name merely starts with this one's as ours - with databases 'acme' and 'acme2'
			// a run for 'acme' would delete acme2's webhook and stop Vipps delivering that
			// tenant's payment callbacks.
			$webhookPath  = (string)parse_url($webhook['url'], PHP_URL_PATH);
			$webhookQuery = (string)parse_url($webhook['url'], PHP_URL_QUERY);
			$webhookArgs  = array();
			parse_str($webhookQuery, $webhookArgs);
			if (basename($webhookPath) !== 'webhook_recive.php'
				|| !isset($webhookArgs['db']) || $webhookArgs['db'] !== $db) {
				continue; // another account's webhook, or not a POS callback at all
			}
			// The id comes from the same untrusted body: an array or object here would make
			// rawurlencode() raise a TypeError and take down the login request that runs
			// this reconciliation.
			if (!isset($webhook['id']) || !is_scalar($webhook['id']) || (string)$webhook['id'] === '') {
				$result['errors'][] = 'stale webhook ' . $webhook['url'] . ' has no usable id and cannot be deleted';
				$result['staleDeleteFailed'] = true;
				continue;
			}
			$delete = mobilepay_webhook_call('DELETE', $base . '/webhooks/v1/webhooks/' . rawurlencode($webhook['id']), $headers, null, $timeouts);
			// Transport success is not deletion: on a 4xx/5xx the stale webhook stays
			// active and Vipps keeps delivering payment callbacks to the old url.
			if (!$delete['ok']) {
				$result['errors'][] = 'delete failed for ' . $webhook['url'] . ' (curl: ' . $delete['error'] . ', http: ' . $delete['httpCode'] . ')';
				$result['staleDeleteFailed'] = true;
				continue;
			}
			$result['staleDeleted']++;
		}

		if (!$expectedExists) {
			$register = mobilepay_webhook_call('POST', $base . '/webhooks/v1/webhooks', $headers, json_encode(array(
				'url'    => $expectedUrl,
				'events' => mobilepay_webhook_events(),
			)), $timeouts);
			if (!$register['ok']) {
				$result['errors'][] = 'webhook register request failed (curl: ' . $register['error'] . ', http: ' . $register['httpCode'] . ')';
				return $result;
			}
			$registerBody = json_decode($register['body'], true);
			if (!is_array($registerBody) || empty($registerBody['secret'])) {
				$result['errors'][] = 'webhook register response held no secret';
				return $result;
			}
			$result['secret']     = $registerBody['secret'];
			$result['registered'] = true;
		}

		// Strict on purpose: a stale webhook that is still registered means this db is not
		// reconciled, however well the registration itself went.
		$result['reconciled'] = !$result['staleDeleteFailed'];
		return $result;
	}
}
?>
