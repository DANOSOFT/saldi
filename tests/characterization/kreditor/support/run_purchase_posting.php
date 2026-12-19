<?php
// 20261113 CDX/NTR Execute supplier posting against the caller-owned characterization tenant (SD-599).
// 20261113 CDX/NTR Call the extracted supplier posting function directly.
// 20261113 CDX/NTR Exercise the posting interface without loading the debtor order library.
// 20261218 CL/MMR SST-1170 Optional argv 4: the installation's charset, e.g. "LATIN9", to post as on such an installation (support/ConnectEncodingStream.php; Saul's review on #1447).

if ($argc !== 4 && $argc !== 5) {
    fwrite(STDERR, "usage: run_purchase_posting.php <order_id> <tenant_db> <fiscal_year> [charset]\n");
    exit(2);
}
$id = (int)$argv[1];
$tenantDb = $argv[2];
$regnaar = (int)$argv[3];
$chartestEncode = $argv[4] ?? '';
if ($chartestEncode !== '') {
    require_once __DIR__ . '/../../support/ConnectEncodingStream.php';
    ConnectEncodingStream::register(dirname(__DIR__, 4) . '/includes/connect.php', $chartestEncode);
}
$sprog_id = 1;
$difkto = 0;
require __DIR__ . '/../../support/bootstrap_invoice_posting.php';
error_reporting(E_ALL);
transaktion('begin');
$row = db_fetch_array(db_select("select art from ordrer where id='$id'", __FILE__ . ' linje ' . __LINE__));
invoice_posting_for_type($row['art'])->post($id, 'characterization');
$out = ['transaction' => pg_transaction_status($connection)];
transaktion('commit');
ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
