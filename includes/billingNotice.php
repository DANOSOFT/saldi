<?php
// 20261207 CDX/ASR Master-owned customer mapping and automatic payment notices for ledger administrators.

/** @return array{enabled: bool, customer: string} Master configuration; an unmapped ledger never receives a notice. */
function billing_notice_config(int $ledgerId): array
{
	$row = db_fetch_array(db_select("select var_value from settings where var_grp = 'billing_notice' and var_name = 'ledger_" . (int)$ledgerId . "' and coalesce(user_id, 0) = 0 order by id desc limit 1", __FILE__ . ' linje ' . __LINE__, true));
	$data = $row ? json_decode((string)$row['var_value'], true) : null;
	return array('enabled' => !is_array($data) || ($data['enabled'] ?? true) === true,
		'customer' => is_array($data) && is_string($data['customer'] ?? null) ? $data['customer'] : '');
}

/** Validate a customer number without interpreting scientific notation or mixing row ids with account numbers. */
function billing_notice_customer_valid(string $customer): bool
{
	return preg_match('/^[0-9]{1,20}$/D', $customer) === 1 && (float)$customer > 0;
}

/** Save only from the master admin controller, after its session and CSRF checks. */
function billing_notice_save(int $ledgerId, string $customer, bool $enabled): void
{
	if ($ledgerId < 1 || ($customer !== '' && !billing_notice_customer_valid($customer))) {
		throw new InvalidArgumentException('Indtast et gyldigt kundenummer.');
	}
	$value = db_escape_string(json_encode(array('enabled' => $enabled, 'customer' => $customer)));
	db_checked(static function () use ($ledgerId, $value): void {
		db_modify('begin', __FILE__ . ' linje ' . __LINE__, true);
		try {
			$row = db_fetch_array(db_select('select id from regnskab where id = ' . (int)$ledgerId . ' for update', __FILE__ . ' linje ' . __LINE__, true));
			if (!$row) {
				throw new InvalidArgumentException('Regnskabet findes ikke.');
			}
			$key = 'ledger_' . (int)$ledgerId;
			db_modify("delete from settings where var_grp = 'billing_notice' and var_name = '$key' and coalesce(user_id, 0) = 0", __FILE__ . ' linje ' . __LINE__, true);
			db_modify("insert into settings (var_grp, var_name, var_value, user_id) values ('billing_notice', '$key', '$value', 0)", __FILE__ . ' linje ' . __LINE__, true);
			db_modify('commit', __FILE__ . ' linje ' . __LINE__, true);
		} catch (Throwable $e) {
			db_modify('rollback', __FILE__ . ' linje ' . __LINE__, true);
			throw $e;
		}
	});
}

/** Customer billing details belong only to active Administrator-role users, never staff/auditor impersonation. */
function billing_notice_is_admin(int $userId, bool $auditor): bool
{
	if ($userId <= 0 || $auditor) {
		return false;
	}
	$user = db_fetch_array(db_select('select * from brugere where id = ' . (int)$userId, __FILE__ . ' linje ' . __LINE__));
	if (!$user || in_array($user['status'] ?? true, array(false, 'f', '0', 0), true)) {
		return false;
	}
	if ((int)($user['role_id'] ?? 0) > 0) {
		$role = db_fetch_array(db_select('select role_key from roles where id = ' . (int)$user['role_id'], __FILE__ . ' linje ' . __LINE__));
		return $role && $role['role_key'] === 'administrator';
	}
	return ($user['rettigheder'] ?? '') === '1111111111111111';
}

/** @return array{base: string, user: string, pass: string, account: string} Credentials stay in the master database. */
function billing_notice_api_config(): array
{
	$config = array('base' => 'https://ssl3.saldi.dk/finans/restapi/endpoints/v1', 'user' => '', 'pass' => '', 'account' => '');
	$q = db_select("select var_name, var_value from settings where var_grp = 'internal_api' and coalesce(user_id, 0) = 0 order by id", __FILE__ . ' linje ' . __LINE__, true);
	while ($row = db_fetch_array($q)) {
		$key = substr((string)$row['var_name'], strlen('saldi_api_'));
		if (strpos((string)$row['var_name'], 'saldi_api_') === 0 && array_key_exists($key, $config)) {
			$config[$key] = (string)$row['var_value'];
		}
	}
	$config['base'] = rtrim($config['base'], '/');
	return $config;
}

/** @return array<string, mixed>|null Decoded API response. Never follow redirects with billing credentials. */
function billing_notice_http(string $url, ?array $payload, string $token = ''): ?array
{
	$parts = parse_url($url);
	if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
		return null;
	}
	$headers = array('Content-Type: application/json');
	if ($token !== '') {
		$headers[] = 'Authorization: Bearer ' . $token;
	}
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $headers,
		CURLOPT_CONNECTTIMEOUT => 2, CURLOPT_TIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2));
	if ($payload !== null) {
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
	}
	$raw = curl_exec($ch);
	$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	$data = is_string($raw) ? json_decode($raw, true) : null;
	return $status === 200 && is_array($data) ? $data : null;
}

/** Only the billing installation's signed invoice page may receive a customer from the banner. */
function billing_notice_url_valid(string $url, string $apiBase): bool
{
	$link = parse_url($url);
	$base = parse_url($apiBase);
	return $link && $base && ($link['scheme'] ?? '') === 'https' && !isset($link['user']) && !isset($link['pass'])
		&& ($link['host'] ?? '') === ($base['host'] ?? '') && ($link['port'] ?? 443) === ($base['port'] ?? 443)
		&& str_ends_with($link['path'] ?? '', '/api/stripe/faktura.php');
}

/** @return array{status: string, customer?: array, invoice?: array, count?: int} Reject malformed or mismatched billing responses. */
function billing_notice_response(?array $data, string $customer, string $apiBase): array
{
	$unavailable = array('status' => 'unavailable');
	$result = ($data['success'] ?? false) === true && is_array($data['data'] ?? null) ? $data['data'] : $unavailable;
	if (($result['status'] ?? '') === 'not_found') {
		return array('status' => 'not_found');
	}
	if (!in_array($result['status'] ?? '', array('clear', 'overdue'), true)
		|| ($result['customer']['number'] ?? '') !== $customer || !is_string($result['customer']['name'] ?? null)) {
		return $unavailable;
	}
	if ($result['status'] === 'clear') {
		return array('status' => 'clear', 'customer' => $result['customer'], 'count' => 0);
	}
	$invoice = $result['invoice'] ?? null;
	if (!is_array($invoice) || !is_string($invoice['number'] ?? null) || !is_int($invoice['amount_ore'] ?? null) || $invoice['amount_ore'] <= 0
		|| !is_string($invoice['currency'] ?? null) || preg_match('/^[A-Z]{3}$/D', $invoice['currency']) !== 1
		|| !is_string($invoice['due'] ?? null) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $invoice['due'], $date) !== 1
		|| !checkdate((int)$date[2], (int)$date[3], (int)$date[1])
		|| $invoice['due'] >= (new DateTimeImmutable('now', new DateTimeZone('Europe/Copenhagen')))->format('Y-m-d')
		|| !is_string($invoice['url'] ?? null) || !billing_notice_url_valid($invoice['url'], $apiBase)
		|| !is_bool($invoice['enrol'] ?? null) || !is_int($result['count'] ?? null) || $result['count'] < 1) {
		return $unavailable;
	}
	return $result;
}

/**
 * Read the billing ledger through the same configured account as the admin panel. An outage never becomes arrears.
 * The caller owns the session cache, isolated by both ledger configuration and billing credentials.
 *
 * @param array{enabled: bool, customer: string} $config
 * @param array{base: string, user: string, pass: string, account: string} $api
 * @param array<string, mixed> $cache
 * @param callable|null $transport HTTP boundary used by isolated tests; production uses verified TLS.
 * @return array{status: string, customer?: array, invoice?: array, count?: int}
 */
function billing_notice_fetch(array $config, array $api, array &$cache, ?callable $transport = null): array
{
	if (!$config['enabled']) {
		return array('status' => 'disabled');
	}
	if (!billing_notice_customer_valid($config['customer'])) {
		return array('status' => 'unmapped');
	}
	if ($api['user'] === '' || $api['pass'] === '' || $api['account'] === '' || strpos($api['base'], 'https://') !== 0) {
		return array('status' => 'unavailable');
	}
	$key = hash('sha256', json_encode(array($config, $api)));
	if (($cache['key'] ?? '') === $key && (int)($cache['until'] ?? 0) > time()) {
		return $cache['result'];
	}
	$request = $transport ?? 'billing_notice_http';
	$authKey = hash('sha256', json_encode($api));
	$token = ($cache['auth_key'] ?? '') === $authKey && (int)($cache['token_until'] ?? 0) > time() ? (string)($cache['token'] ?? '') : '';
	if ($token === '') {
		$login = $request($api['base'] . '/auth/login.php', array('username' => $api['user'], 'password' => $api['pass'], 'account_name' => $api['account']), '');
		$token = ($login['success'] ?? false) === true ? (string)($login['data']['access_token'] ?? '') : '';
		$cache = array('auth_key' => $authKey, 'token' => $token, 'token_until' => time() + 3000);
	}
	$data = $token === '' ? null : $request($api['base'] . '/debitor/payment-notice/index.php?customer=' . rawurlencode($config['customer']), null, $token);
	$result = billing_notice_response($data, $config['customer'], $api['base']);
	if ($result['status'] === 'unavailable') {
		unset($cache['token'], $cache['token_until']);
	}
	$cache['key'] = $key;
	$cache['until'] = time() + 60;
	$cache['result'] = $result;
	return $result;
}
