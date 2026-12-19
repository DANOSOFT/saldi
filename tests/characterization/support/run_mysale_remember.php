<?php
// tests/characterization/support/run_mysale_remember.php
// Child-process runner for Mit salg's remembered sign-ins (mysale/mySaleRemember.php) on a tenant's connection, as
// mysale.php calls them once it is connected to the regnskab of the link.
// argv: 1 = tenant database
//       2 = issue | valid | forget | ensure (mysale_remember_schema(), the betweenUpdates.php step) | krypt (saldikrypt(id, password))
//       3 = customer id, 4 = password hash, 5 = cookie value (valid and forget), 6 = the time to use
// Prints one JSON line on stdout: {"result": what the function returned}
// History:
// 20261218 CL/SS Created for MySaleRememberTest (SST-815).
//                Claude review: warnings from mysale/mySaleRemember.php go to stderr instead of being turned off.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_mysale_remember.php <tenant db> <issue|valid|forget|ensure> [customer id] [password hash] [cookie] [now]\n");
    exit(2);
}
$tenantDb = $argv[1];
$chartestAction = $argv[2];

error_reporting(E_ALL); // to stderr, so a warning from mysale/mySaleRemember.php is seen in the test's output
ini_set('display_errors', 'stderr');
ini_set('log_errors', '0');
$_SERVER['REQUEST_URI'] = '/saldi/mysale/mysale.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
chdir(dirname(__DIR__, 3) . '/mysale');
ob_start();
include __DIR__ . '/../../../includes/connect.php';
include_once __DIR__ . '/../../../includes/std_func.php';
require_once __DIR__ . '/../../../mysale/mySaleRemember.php';
$db = $tenantDb;
$connection = db_connect($sqhost, $squser, $sqpass, $db);

$now = (int)($argv[6] ?? time());
switch ($chartestAction) {
    case 'issue':
        $result = mySaleRememberIssue((int)$argv[3], $db, $argv[4], $now);
        break;
    case 'valid':
        $result = mySaleRememberValid($argv[5], (int)$argv[3], $db, $argv[4], $now);
        break;
    case 'forget':
        mySaleRememberForget($argv[5]);
        $result = true;
        break;
    case 'ensure':
        require_once __DIR__ . '/../../../includes/structure/mySaleRememberSchema.php';
        $result = mysale_remember_schema();
        break;
    case 'krypt':
        $result = saldikrypt((int)$argv[3], $argv[4]);
        break;
    default:
        fwrite(STDERR, "unknown action $chartestAction\n");
        exit(2);
}
ob_end_clean();
echo "\n" . json_encode(array('result' => $result)) . "\n";
