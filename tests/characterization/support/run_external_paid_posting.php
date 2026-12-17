<?php
// tests/characterization/support/run_external_paid_posting.php
//
// Child-process runner for SST-1091: posts an order the way the REST API's paid-invoice import does
// (ExternalPaidInvoiceImportService::deliverAndPost(): levering(), bogfor(), and bogfor_nu() when the
// order is left on status 3), from a chosen working directory.
//
// Arguments:
//   1 = ordre id
//   2 = tenant database (caller-owned)
//   3 = working directory: "rest" (restapi/endpoints/v1/debitor/external-paid-invoices, five levels down,
//       as the REST endpoint runs) or "remoteBooking" (one level down, as the normal pages run)
//   4 = temp/<db>/: "present" creates it before posting, "readonly" also puts a read-only, empty hmlog.log
//       and bfweb.log in it, so neither log can be opened
//
// Prints a single JSON object on the LAST line of stdout: the three answers, the order status, the number
// of ledger rows, which posting logs were written in temp/<db>/, and whether a temp/ folder appeared
// beside the working directory. The runner removes the temp/<db>/ folder it used.
//
// History:
// 20261217 CL/MMR SST-1091 Created.

if ($argc < 5) {
    fwrite(STDERR, "usage: php run_external_paid_posting.php <ordre_id> <tenant_db> <rest|remoteBooking> <present|readonly>\n");
    exit(2);
}
$ordreId = (int)$argv[1];
$tenantDb = $argv[2];
$cwdMode = $argv[3];
$tempMode = $argv[4];

require __DIR__ . '/bootstrap_ordrefunc.php';
error_reporting(E_ALL);

$root = dirname(__DIR__, 3);
$tempDir = "$root/temp/$tenantDb";
$removeTempDir = static function (string $dir): void {
    foreach (glob("$dir/*") ?: [] as $file) {
        unlink($file);
    }
    if (is_dir($dir)) {
        rmdir($dir);
    }
};
$removeTempDir($tempDir);
mkdir($tempDir, 0700, true);
if ($tempMode === 'readonly') {
    foreach (['hmlog.log', 'bfweb.log'] as $logName) {
        touch("$tempDir/$logName");
        chmod("$tempDir/$logName", 0400);
    }
}
$workDir = ($cwdMode === 'rest') ? "$root/restapi/endpoints/v1/debitor/external-paid-invoices" : "$root/remoteBooking";
// "../temp" seen from the working directory; the endpoint folder has none, and none may appear.
$strayTemp = dirname($workDir) . '/temp';
$hadStrayTemp = is_dir($strayTemp);
chdir($workDir);

$out = ['cwd' => $cwdMode, 'temp' => $tempMode];
transaktion('begin');
$out['levering'] = levering($ordreId, 'on', '', true);
$out['bogfor'] = bogfor($ordreId, 'on', false, true);
$row = db_fetch_array(db_select("select status from ordrer where id='$ordreId'", __FILE__ . " linje " . __LINE__));
if ((int)$row['status'] === 3) {
    $out['bogfor_nu'] = bogfor_nu($ordreId, 'webservice');
}
transaktion('commit');

$row = db_fetch_array(db_select("select status from ordrer where id='$ordreId'", __FILE__ . " linje " . __LINE__));
$out['status'] = (int)$row['status'];
$row = db_fetch_array(db_select("select count(*) as n from transaktioner where ordre_id='$ordreId'", __FILE__ . " linje " . __LINE__));
$out['ledgerRows'] = (int)$row['n'];
$out['hmlog'] = is_file("$tempDir/hmlog.log") && filesize("$tempDir/hmlog.log") > 0;
$out['bfweb'] = is_file("$tempDir/bfweb.log") && filesize("$tempDir/bfweb.log") > 0;
$out['strayTemp'] = !$hadStrayTemp && is_dir($strayTemp);
$removeTempDir($tempDir);

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
