<?php
// tests/characterization/support/run_delete_mobilepay_webhook_page.php
//
// Child-process runner for systemdata/sys_div_func_includes/delete_mobilepay_webhook.php, the page that deletes this
// account's MobilePay webhook at Vipps.
//
// Nothing leaves the machine: before the page is included, this runner defines mobilepay_webhook_call() (the page's
// only way to reach Vipps, includes/stdFunc/mobilepayWebhookSync.php defines it only when it does not exist). The
// double answers from a scenario file and writes every call the page makes to a log file, so the test sees which
// DELETE the page would send without anything being sent.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = scenario file: JSON {"POST": response, "GET": response, "DELETE": response}, each response
//           {"httpCode": int, "body": string}; a method missing from the file answers as an unreachable server
//       3 = log file: one JSON line per call {"method", "url"}
//       4 = server name ($_SERVER['SERVER_NAME'], the installation's host)
//       5 = 'post' (POST with the session's csrf_token, as the page requires) or 'get'
//
// Prints the page's HTML, then CHARTEST_PAGE_DONE.
//
// History:
// 20261216 CL/MMR SST-1060 Created: the page tried to delete the first webhook in the agreement's list.
if ($argc < 6) {
	fwrite(STDERR, "usage: php run_delete_mobilepay_webhook_page.php <session_id> <scenario> <log> <server name> <post|get>\n");
	exit(2);
}
$chartestScenario = json_decode((string)file_get_contents($argv[2]), true);
$chartestLog = $argv[3];

/**
 * Test double for the Vipps API: answers from the scenario and logs the call; never opens a connection.
 *
 * @param string      $method  'GET', 'POST' or 'DELETE'.
 * @param string      $url     Absolute url the page would call.
 * @param array       $headers Request headers (not logged: they hold the agreement's credentials).
 * @param string|null $body    Request body.
 * @param array       $options Timeouts (ignored).
 * @return array{ok: bool, httpCode: int, body: string, error: string}
 */
function mobilepay_webhook_call($method, $url, array $headers, $body = null, array $options = array())
{
	global $chartestScenario, $chartestLog;
	file_put_contents($chartestLog, json_encode(array('method' => $method, 'url' => $url)) . "\n", FILE_APPEND);
	if (!is_array($chartestScenario) || !isset($chartestScenario[$method])) {
		return array('ok' => false, 'httpCode' => 0, 'body' => '', 'error' => 'no test double answer');
	}
	$code = (int)$chartestScenario[$method]['httpCode'];
	return array('ok' => $code >= 200 && $code < 300, 'httpCode' => $code, 'body' => (string)$chartestScenario[$method]['body'], 'error' => '');
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
ini_set('log_errors', '0');
$_SERVER['REQUEST_URI'] = '/saldi/systemdata/sys_div_func_includes/delete_mobilepay_webhook.php';
$_SERVER['PHP_SELF'] = '/saldi/systemdata/sys_div_func_includes/delete_mobilepay_webhook.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/systemdata/sys_div_func_includes/delete_mobilepay_webhook.php';
$_SERVER['SERVER_NAME'] = $argv[4];
$_SERVER['HTTP_HOST'] = $argv[4];
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_SERVER['REQUEST_METHOD'] = $argv[5] === 'post' ? 'POST' : 'GET';
$_GET = $_POST = array();

ini_set('session.save_path', sys_get_temp_dir());
session_id($argv[1]);
session_start();
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$_POST['csrf_token'] = $_SESSION['csrf_token'];
}
session_write_close(); // the page starts it again

register_shutdown_function(function () {
	while (ob_get_level()) ob_end_flush();
	fwrite(STDOUT, "\nCHARTEST_PAGE_DONE\n");
});
chdir(dirname(__DIR__, 3) . '/systemdata/sys_div_func_includes');
include __DIR__ . '/../../../systemdata/sys_div_func_includes/delete_mobilepay_webhook.php';
