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
//   4 = temp/<db>/ before posting: "present" (empty folder), "readonly" (hmlog.log and bfweb.log exist,
//       read-only), "hmlog-readonly" or "bfweb-readonly" (only that log read-only, the other writable),
//       "dir-readonly" (both logs exist and are writable, the folder itself is read-only).
//       Every log the runner puts there starts with the line "seed".
//
// The runner owns temp/<db>/: it refuses to run (exit 3, nothing changed) when the folder already exists,
// creates it, and removes it with everything in it afterwards, also when the posting stops on a fatal error.
//
// Prints a single JSON object on the LAST line of stdout: the three answers, the order status, the number
// of ledger rows, per log whether the posting appended to it and whether the seed line is still first,
// and whether a temp/ folder appeared beside the working directory.
//
// History:
// 20261217 CL/MMR SST-1091 Created.
// 20261218 CL/MMR SST-1091 Owns temp/<db>/ (refuses an existing one); one log read-only, and a read-only folder.

if ($argc < 5) {
    fwrite(STDERR, "usage: php run_external_paid_posting.php <ordre_id> <tenant_db> <rest|remoteBooking> <present|readonly|hmlog-readonly|bfweb-readonly|dir-readonly>\n");
    exit(2);
}
$ordreId = (int)$argv[1];
$tenantDb = $argv[2];
$cwdMode = $argv[3];
$tempMode = $argv[4];

$root = dirname(__DIR__, 3);
$tempDir = "$root/temp/$tenantDb";
if (file_exists($tempDir)) {
    fwrite(STDERR, "run_external_paid_posting.php: $tempDir already exists; the runner only uses a folder it creates\n");
    exit(3);
}

require __DIR__ . '/bootstrap_ordrefunc.php';
error_reporting(E_ALL);

$seed = "seed\n";
$logModes = [
    'present' => [],
    'readonly' => ['hmlog.log' => 0400, 'bfweb.log' => 0400],
    'hmlog-readonly' => ['hmlog.log' => 0400, 'bfweb.log' => 0600],
    'bfweb-readonly' => ['hmlog.log' => 0600, 'bfweb.log' => 0400],
    'dir-readonly' => ['hmlog.log' => 0600, 'bfweb.log' => 0600],
];
if (!isset($logModes[$tempMode])) {
    fwrite(STDERR, "run_external_paid_posting.php: unknown temp mode $tempMode\n");
    exit(2);
}
// The bootstrap may already have written its own logs there; the folder is still the runner's own.
if (!is_dir($tempDir)) {
    mkdir($tempDir, 0700, true);
}
$removeTempDir = static function () use ($tempDir): void {
    if (!is_dir($tempDir)) {
        return;
    }
    chmod($tempDir, 0700);
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($tempDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($entries as $entry) {
        if ($entry->isDir()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($tempDir);
};
// Also after a fatal error in the posting, so the next run starts without the folder.
register_shutdown_function($removeTempDir);
foreach ($logModes[$tempMode] as $logName => $mode) {
    file_put_contents("$tempDir/$logName", $seed);
    chmod("$tempDir/$logName", $mode);
}
if ($tempMode === 'dir-readonly') {
    chmod($tempDir, 0555);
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
foreach (['hmlog' => 'hmlog.log', 'bfweb' => 'bfweb.log'] as $key => $logName) {
    $content = is_file("$tempDir/$logName") ? (string)file_get_contents("$tempDir/$logName") : '';
    $seeded = isset($logModes[$tempMode][$logName]);
    $out[$key] = strlen($content) > ($seeded ? strlen($seed) : 0);
    $out[$key . 'SeedKept'] = !$seeded || str_starts_with($content, $seed);
}
$out['strayTemp'] = !$hadStrayTemp && is_dir($strayTemp);
$removeTempDir();

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
