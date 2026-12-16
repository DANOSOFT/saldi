<?php
// tests/characterization/support/run_web_return.php
//
// Child-process runner for includes/orderFuncIncludes/webReturn.php (SD-882).
//
// Scenarios (argv 1):
//   allowed <regnaar>              - web_return_allowed()
//   find <search>                  - web_return_find()
//   order <order_id>               - web_return_order()
//   lines <order_id>               - web_return_lines()
//   picks <order_id> <json picks>  - web_return_check_picks()
//   refund <order_id> <json picks> - web_return_refund_amount()
//   methods <regnaar>              - web_return_refund_methods()
//   create <order_id> <json picks> <method> <kasse> - web_return_create() as the till's user
//
// The LAST argument is the tenant db. Prints a single JSON object on the LAST line of stdout.
//
// History:
// 20261215 CL/SS SD-882 Created.

if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc < 3) {
    fwrite(STDERR, "usage: php run_web_return.php <scenario> <args...> <tenant_db>\n");
    exit(2);
}
$argv_all = $argv;
$scenario = $argv_all[1];
$tenantDb = array_pop($argv_all);
$args = array_slice($argv_all, 2);

require __DIR__ . '/bootstrap_ordrefunc.php';
require_once __DIR__ . '/../../../includes/orderFuncIncludes/webReturn.php';

$out = ['scenario' => $scenario];
if ($scenario === 'allowed') {
    $out['allowed'] = web_return_allowed((int)$args[0]);
} elseif ($scenario === 'find') {
    $out['hits'] = web_return_find((string)$args[0]);
} elseif ($scenario === 'order') {
    $out['order'] = web_return_order((int)$args[0]);
} elseif ($scenario === 'lines') {
    $out['lines'] = web_return_lines((int)$args[0]);
} elseif ($scenario === 'picks') {
    $out['result'] = web_return_check_picks((int)$args[0], json_decode((string)$args[1], true));
} elseif ($scenario === 'refund') {
    $out['amount'] = web_return_refund_amount((int)$args[0], json_decode((string)$args[1], true));
} elseif ($scenario === 'create') {
    $out['result'] = web_return_create((int)$args[0], json_decode((string)$args[1], true), (string)$args[2], (int)$args[3], (int)$regnaar, 'chartest');
} elseif ($scenario === 'methods') {
    $out['methods'] = web_return_refund_methods((int)$args[0]);
} else {
    ob_end_clean();
    fwrite(STDERR, "unknown scenario $scenario\n");
    exit(2);
}

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
