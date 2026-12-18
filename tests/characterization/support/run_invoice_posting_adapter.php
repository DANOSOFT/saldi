<?php
// 20261113 CDX/NTR Execute the invoice posting interface independently of the order library (SD-599).
// 20261218 CL/MMR SST-1037 Optional argv 4: the installation's charset, e.g. "LATIN9", to post as on such an installation (support/ConnectEncodingStream.php; Saul's review).

if ($argc !== 4 && $argc !== 5) {
    fwrite(STDERR, "usage: run_invoice_posting_adapter.php <order_id> <tenant_db> <fiscal_year> [charset]\n");
    exit(2);
}
$id = (int)$argv[1];
$tenantDb = $argv[2];
$regnaar = (int)$argv[3];
$chartestEncode = $argv[4] ?? '';
if ($chartestEncode !== '') {
    require_once __DIR__ . '/ConnectEncodingStream.php';
    ConnectEncodingStream::register(dirname(__DIR__, 3) . '/includes/connect.php', $chartestEncode);
}
$sprog_id = 1;
$difkto = 0;
$reportNumber = 0;
$valuta = 'DKK';
$valutakurs = 100;
$title = '';
require __DIR__ . '/bootstrap_invoice_posting.php';
transaktion('begin');
$row = db_fetch_array(db_select("select art from ordrer where id='$id'", __FILE__ . ' linje ' . __LINE__));
$out = ['result' => invoice_posting_for_type($row['art'])->post($id, 'webservice')];
$out['loadedOrderLibrary'] = function_exists('bogfor_nu');
$out['transaction'] = pg_transaction_status($connection);
transaktion('commit');
ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
