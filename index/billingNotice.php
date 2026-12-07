<?php
// 20261207 CDX/ASR Administrator-only payment notice; master settings own the customer mapping and opt-out.
/**
 * Session and tenant identity injected by connect.php and online.php below.
 * @var int $bruger_id
 * @var int $db_id
 * @var string $db
 * @var string $sqdb
 * @var mixed $revisor
 */

session_start();
$s_id = session_id();
ob_start();
$title = 'billing notice';
$css = '';
$permission_key = 'any';
$skipLogtime = true;
require_once __DIR__ . '/../includes/connect.php';
require_once __DIR__ . '/../includes/online.php';
require_once __DIR__ . '/../includes/std_func.php';
require_once __DIR__ . '/../includes/billingNotice.php';

$notice = null;
if ($db !== $sqdb && billing_notice_is_admin((int)$bruger_id, (bool)($revisor ?? false))) {
	$config = billing_notice_config((int)$db_id);
	$cacheKey = 'billing_notice_' . (int)$db_id;
	$cache = is_array($_SESSION[$cacheKey] ?? null) ? $_SESSION[$cacheKey] : array();
	$result = billing_notice_fetch($config, billing_notice_api_config(), $cache);
	$_SESSION[$cacheKey] = $cache;
	if ($result['status'] === 'overdue') {
		$notice = $result['invoice'];
	}
}
ob_end_clean();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
print json_encode(array('notice' => $notice));
exit;
