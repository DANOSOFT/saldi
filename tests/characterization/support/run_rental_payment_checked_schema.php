<?php
// tests/characterization/support/run_rental_payment_checked_schema.php
// Child-process runner for rental_payment_checked_schema() (includes/structure/rentalPaymentCheckedSchema.php), the
// betweenUpdates.php step that adds rentalperiod.payment_checked, on a tenant's connection.
// argv: 1 = tenant database. Prints one JSON line on stdout: {"result": what the function returned}
// History:
// 20261218 CL/SS Created for ExpiredHoldCleanupTest (SST-946).

if ($argc < 2) {
    fwrite(STDERR, "usage: php run_rental_payment_checked_schema.php <tenant db>\n");
    exit(2);
}
error_reporting(E_ERROR | E_PARSE);
$_SERVER['REQUEST_URI'] = '/saldi/index/login.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
chdir(dirname(__DIR__, 3) . '/includes');
ob_start();
include __DIR__ . '/../../../includes/connect.php';
include_once __DIR__ . '/../../../includes/std_func.php';
require_once __DIR__ . '/../../../includes/structure/rentalPaymentCheckedSchema.php';
$db = $argv[1];
$connection = db_connect($sqhost, $squser, $sqpass, $db);
$result = rental_payment_checked_schema();
ob_end_clean();
echo "\n" . json_encode(array('result' => $result)) . "\n";
