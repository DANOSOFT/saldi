<?php
// tests/characterization/support/run_batch_kob.php
//
// Child runner: calls batch_kob(<order id>, <art>) the way bogfor() does when an order is invoiced
// (includes/ordrefunc.php), and reports the PHP warnings and notices batch_kob() raised in ordrefunc.php; others are
// left to PHP.
// A fatal error ends the child without JSON, which the calling test reports.
//
// Usage: run_batch_kob.php <order_id> <tenant_db> <art> [charset]
//   charset: optional, the installation's charset (e.g. LATIN9), served through support/ConnectEncodingStream.php
//
// History:
// 20261217 CL/MMR SST-1171 Created.
// 20261217 CL/MMR SST-1171 Diagnostics from other files go to PHP's own handler instead of being dropped (Codex).
// 20261218 CL/MMR SST-1171 Optional argv 4: the installation's charset (Saul's review on #1447).

if ($argc !== 4 && $argc !== 5) {
    fwrite(STDERR, "usage: run_batch_kob.php <order_id> <tenant_db> <art> [charset]\n");
    exit(2);
}
$ordreId = (int)$argv[1];
$tenantDb = $argv[2];
$art = $argv[3];
$chartestEncode = $argv[4] ?? '';
if ($chartestEncode !== '') {
    require_once __DIR__ . '/ConnectEncodingStream.php';
    ConnectEncodingStream::register(dirname(__DIR__, 3) . '/includes/connect.php', $chartestEncode);
}

require __DIR__ . '/bootstrap_ordrefunc.php';

$order = db_fetch_array(db_select("select fakturadate, valutakurs from ordrer where id = '$ordreId'", __FILE__ . ' linje ' . __LINE__));
$fakturadate = $order['fakturadate'] ?: date('Y-m-d');
$valutakurs = $order['valutakurs'];

$diagnostics = [];
error_reporting(E_ALL);
set_error_handler(static function (int $no, string $msg, string $file, int $line) use (&$diagnostics): bool {
    if (basename($file) !== 'ordrefunc.php') {
        return false; // PHP reports diagnostics from other files as usual
    }
    $diagnostics[] = "$msg (ordrefunc.php:$line)";
    return true;
});
batch_kob($ordreId, $art);
restore_error_handler();

ob_end_clean();
fwrite(STDOUT, json_encode(['done' => true, 'diagnostics' => $diagnostics]) . "\n");
