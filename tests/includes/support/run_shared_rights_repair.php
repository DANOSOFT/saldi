<?php
// tests/includes/support/run_shared_rights_repair.php
//
// Child process for roleSharedRightsConcurrency.test.php: runs perm_store_shared_rights() (the repair of stored rights
// strings at login, includes/betweenUpdates.php) on a connection of its own, in the test's disposable schema, with
// $sharedWithLive = true. The connection is named by application_name, so the test can see when it waits for a lock.
// Prints the number of users the repair rendered again as JSON.
//
// argv: 1 = the schema, 2 = the application_name of this connection, 3 = parent-owned database
// env: SALDI_CHAR_PGHOST, SALDI_CHAR_PGUSER, SALDI_CHAR_PGPASS (as the test)
//
// History:
// 20261127 ASR Created.
// 20261206 CDX/ASR Use UUID-owned test databases with the shared CI PostgreSQL settings.
// 20261206 CDX/ASR Preserve a zero-valued PostgreSQL password in the child repair process.

declare(strict_types=1);

if ($argc < 4 || !preg_match('/^t[a-f0-9]{24}$/', $argv[3]) || !preg_match('/^[a-z0-9_]+$/', $argv[1]) || !preg_match('/^[a-z0-9_]+$/', $argv[2])) {
	fwrite(STDERR, "usage: php run_shared_rights_repair.php <schema> <application_name> <database>\n");
	exit(2);
}
$db = new PDO(
	'pgsql:host=' . (getenv('SALDI_CHAR_PGHOST') ?: 'postgres') . ';dbname=' . $argv[3],
	getenv('SALDI_CHAR_PGUSER') ?: 'user',
	(string) getenv('SALDI_CHAR_PGPASS'),
	array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION)
);
$db->exec('set search_path to ' . $argv[1]);
$db->exec("set application_name = '" . $argv[2] . "'");
$db->exec("set lock_timeout = '20s'");

$GLOBALS['role_test_db'] = $db;
$GLOBALS['sharedWithLive'] = true;
$GLOBALS['bruger_id'] = 0;
$GLOBALS['brugernavn'] = 'login';
$GLOBALS['rettigheder'] = '';
$GLOBALS['revisor'] = false;
$GLOBALS['db_modify_fejl'] = false;
require __DIR__ . '/RoleDatabase.php';
require __DIR__ . '/../../../includes/permissions.php';

echo json_encode(array('rendered' => perm_store_shared_rights())), "\n";
exit(0);
