<?php
// tests/shopify/support/sandbox/K60.php
//
// Sandbox acceptance of K60 (SD-769): after the last old shop has closed and drained, the virtual lager has
// the role ingen, no location in any shop, and every stock row at zero (shopify_virtual_lager_status()).
// Run on the server that hosts the tenant:
//
//   php tests/shopify/support/sandbox/K60.php <tenant_db>
//
// Reads only. Prints one PASS/FAIL/SKIP line, and the first rows that are not zero.
//
// History:
// 20261206 CL/LH SD-769: created.

if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc < 2) {
    echo "K60 SKIP: usage php tests/shopify/support/sandbox/K60.php <tenant_db>\n";
    exit(0);
}
$tenant = (string)$argv[1];
if (!preg_match('/^saldi_shopify_test_[a-z0-9_]+$/', $tenant)) {
    echo "K60 SKIP: $tenant is not a saldi_shopify_test_* tenant\n";
    exit(0);
}
$root = dirname(__DIR__, 4);
if (!is_readable("$root/includes/connect.php")) {
    echo "K60 SKIP: includes/connect.php is not installed here\n";
    exit(0);
}
// connect.php finds db_query.php relative to the working directory, like the worker in tools/.
chdir("$root/tools");
include "$root/includes/connect.php";
require_once "$root/includes/shopify/bootstrap.php";
require_once "$root/includes/shopify/services/goLive.php";
try {
    shopify_bootstrap($tenant, false);
} catch (Throwable $e) {
    echo 'K60 SKIP: ' . get_class($e) . ': ' . $e->getMessage() . "\n";
    exit(0);
}
$status = shopify_virtual_lager_status([]);
if ($status['passed']) {
    echo "K60 PASS: virtual lager {$status['lager']} has the role ingen, no location and no stock\n";
    exit(0);
}
echo 'K60 FAIL: ' . implode('; ', $status['problems']) . "\n";
foreach (array_slice($status['rows'], 0, 20) as $row) {
    echo "  item {$row['vare_id']} ({$row['varenr']}) variant {$row['variant_id']}: {$row['beholdning']}\n";
}
exit(1);
