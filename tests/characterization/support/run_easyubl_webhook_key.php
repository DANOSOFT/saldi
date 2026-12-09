<?php
// tests/characterization/support/run_easyubl_webhook_key.php
//
// 20261209 CL/SZ SST-987 Created. Runs includes/stdFunc/easyUblWebhookKey.php against a tenant database.
//                Usage: php run_easyubl_webhook_key.php <tenant db> store <key> | key.
//                The action store saves a key with easyubl_webhook_store_new_key(), and key returns easyubl_webhook_key().
//                It prints {"result": …, "keys": [webhookKey values in the settings table, by id]}.

if ($argc < 3) {
	fwrite(STDERR, "usage: php run_easyubl_webhook_key.php <tenant db> store <key> | key\n");
	exit(2);
}
$tenantDb = $argv[1];
$action = $argv[2];

error_reporting(E_ERROR | E_PARSE);
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
chdir(dirname(__DIR__, 3) . '/debitor'); // ../includes/... must resolve
$header = 'nix';
$bg = 'nix';
ob_start();
include(__DIR__ . '/../../../includes/connect.php');
include(__DIR__ . '/../../../includes/std_func.php');
$db = $tenantDb;
$connection = db_connect($sqhost, $squser, $sqpass, $db);
include(__DIR__ . '/../../../includes/stdFunc/easyUblWebhookKey.php');

if ($action === 'store') {
	easyubl_webhook_store_new_key((string)($argv[3] ?? ''));
	$result = null;
} elseif ($action === 'key') {
	$result = easyubl_webhook_key();
} else {
	fwrite(STDERR, "unknown action $action\n");
	exit(2);
}
$keys = array();
$q = db_select("SELECT var_value FROM settings WHERE var_name = 'webhookKey' AND var_grp = 'easyUBL' ORDER BY id", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$keys[] = $r['var_value'];
}
ob_end_clean();
echo json_encode(array('result' => $result, 'keys' => $keys)) . "\n";
