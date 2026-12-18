<?php
// tests/characterization/support/run_order_invoice.php
//
// Child-process runner for the order->invoice conversion (SD-601).
//
// includes/ordrefunc.php is a function library with some top-level code; the
// production precedent for bootstrapping it WITHOUT a browser session is
// remoteBooking/api.php:29-60 (connect to master, set $db, include
// ordrefunc, reconnect to the tenant, derive $regnaar from grupper art='RA').
// This runner copies that bootstrap, then executes the same invoice sequence
// remoteBooking runs in production (api.php:296-337):
//
//   transaktion('begin')
//   update ordrer set fakturadate=ordredate
//   update ordrelinjer set leveres=antal
//   levering($id,'on',NULL,'on')
//   bogfor($id,'on')          <- ordrefunc's bogfor, NOT finans/bogfor.php
//   transaktion('commit')
//
// Scenarios (argv 1):
//   invoice <ordre_id>  - run the sequence above on an existing order
//   invoice_dated <ordre_id> - the same sequence on an order whose fakturadate
//                         the test has set (it is not reset to ordredate), as
//                         the order page invoices an order from an earlier day
//   reinvoice <ordre_id>- call bogfor() again on an already-invoiced order
//   invoice-webservice <ordre_id> - "invoice" with the global $webservice set, as the API callers have it:
//                         a failed write or a stopped posting comes back as bogfor()'s answer instead of
//                         ending the page. Like remoteBooking/api.php, the runner then rolls back its own
//                         transaction itself, and reports transactionDepth and connectionIdle.
//
// argv 4 (optional): the installation's charset, e.g. "LATIN9", to run as on such an installation
// (support/ConnectEncodingStream.php); without it the stack's own includes/connect.php decides.
//
// Prints a single JSON object on the LAST line of stdout.
//
// History:
// 20260723 CL/LH SD-601: created.
// 20260725 CL/LH Bootstrap extracted to bootstrap_ordrefunc.php, shared with run_order_lifecycle.php.
// 20260916 CDX/LH Isolate disposable test tenants and retain child-process failure diagnostics.
// 20261028 CL/LH Removed the inline bootstrap that the #815 merge brought back next to the
//                bootstrap_ordrefunc.php require; it included ordrefunc.php a second time.
// 20261111 CDX/NTR Require the caller-owned database instead of a fixed fallback.
// 20261117 CL/ASR Scenario invoice_dated keeps the order's own fakturadate, for the exchange rate of the invoice date.
// 20261118 CL/MMR SST-1008 Scenario invoice-webservice.
// 20261201 CL/MMR SST-1008 invoice-webservice closes its own transaction on an error answer, as remoteBooking does (CodeRabbit).
//                 It reports the transaction depth and whether the connection is idle.
// 20261218 CL/MMR SST-1037 Optional argv 4: the installation's charset (LATIN9 project numbers, Saul's review).

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_order_invoice.php <invoice|invoice_dated|invoice-webservice|reinvoice> <ordre_id> <tenant_db> [charset]\n");
    exit(2);
}
$scenario = $argv[1];
$ordreId = (int)$argv[2];
$tenantDb = $argv[3];
$chartestEncode = $argv[4] ?? '';
if ($chartestEncode !== '') {
    require_once __DIR__ . '/ConnectEncodingStream.php';
    ConnectEncodingStream::register(dirname(__DIR__, 3) . '/includes/connect.php', $chartestEncode);
}

require __DIR__ . '/bootstrap_ordrefunc.php';
error_reporting(E_ALL);

$out = ['scenario' => $scenario, 'ordre_id' => $ordreId];

$webserviceScenario = ($scenario === 'invoice-webservice');
if ($webserviceScenario) {
    $webservice = 'on';
    $scenario = 'invoice';
}
if ($scenario === 'invoice' || $scenario === 'invoice_dated') {
    transaktion('begin');
    if ($scenario === 'invoice') {
        db_modify("update ordrer set fakturadate=ordredate where id='$ordreId'", __FILE__ . " linje " . __LINE__);
    }
    db_modify("update ordrelinjer set leveres = antal where ordre_id='$ordreId'", __FILE__ . " linje " . __LINE__);
    $out['levering'] = levering($ordreId, 'on', NULL, 'on');
    $out['bogfor'] = bogfor($ordreId, 'on');
    if ($out['bogfor'] === 'OK') {
        transaktion('commit');
    } elseif ($webserviceScenario) {
        // remoteBooking/api.php rolls back its own scope when bogfor() answers with an error.
        transaktion('rollback');
    }
    if ($webserviceScenario) {
        $out['transactionDepth'] = (int)$db_transaktion_depth;
        $out['connectionIdle'] = pg_transaction_status($connection) === PGSQL_TRANSACTION_IDLE;
    }
} elseif ($scenario === 'reinvoice') {
    $out['bogfor'] = bogfor($ordreId, 'on');
} else {
    ob_end_clean();
    fwrite(STDERR, "unknown scenario $scenario\n");
    exit(2);
}

$r = db_fetch_array(db_select("select status, fakturanr, sum, moms from ordrer where id = '$ordreId'", __FILE__ . " linje " . __LINE__));
$out['status'] = $r['status'];
$out['fakturanr'] = $r['fakturanr'];
$out['sum'] = $r['sum'];
$out['moms'] = $r['moms'];

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
