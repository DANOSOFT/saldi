<?php
// 20261218 CL/MMR SST-1143 Run debitor/payments/print_receipt.php on one made-up Flatpay response, without a database.

declare(strict_types=1);

/**
 * Arguments: the Flatpay response as JSON and an empty work folder.
 * print_receipt.php writes the card part of the receipt to ../../temp/<db>/bon.txt (relative to the working folder),
 * so the work folder gets work/temp/testdb and the script runs from work/debitor/payments.
 * Prints one JSON line: the card receipt (bon.txt, UTF-8) and every PHP warning or notice the run raised.
 */
if ($argc !== 3) {
    throw new InvalidArgumentException('Expected the Flatpay response JSON and a work folder');
}
[, $responseJson, $work] = $argv;

// The company header is read with one query; a made-up company answers it
function db_select($qtxt, $spor = '')
{
    return 1;
}
function db_fetch_array($query)
{
    return ['firmanavn' => 'Testfirma ApS', 'addr1' => 'Testvej 1', 'postnr' => '1234', 'bynavn' => 'Testby', 'cvrnr' => '12345678'];
}
require_once __DIR__ . '/../../../includes/std_func.php';

$db = 'testdb';
$directory = "$work/temp/$db";
mkdir($directory, 0777, true);
mkdir("$work/debitor/payments", 0777, true);
chdir("$work/debitor/payments");

$filename = "$directory/receipt_42.txt";
file_put_contents($filename, $responseJson);
$type = 'flatpay';
$id = 42;
$kasse = 1;
$printserver = 'localhost';
$regnaar = 1;
$_SERVER['SCRIPT_FILENAME'] = __FILE__;

$warnings = [];
set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline) use (&$warnings): bool {
    $warnings[] = basename($errfile) . ":$errline $errstr";
    return true;
});
include __DIR__ . '/../../../debitor/payments/print_receipt.php';
restore_error_handler();

echo json_encode(['bon' => (string) file_get_contents("$directory/bon.txt"), 'warnings' => $warnings], JSON_THROW_ON_ERROR), "\n";
