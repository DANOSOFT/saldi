<?php
// tests/shopify/support/sandbox/K06.php
//
// Sandbox acceptance of K06 (SD-769): each shop that went live has its go-live checklist (golive:<shop_key>,
// written by `php tools/shopify_worker.php golive`) with the time the old integration closed and the stock
// baseline, and the old and the new intake never run at the same time: a shop that takes Shopify orders has
// its legacy slot's intake and outbound closed. Run on the server that hosts the tenant:
//
//   php tests/shopify/support/sandbox/K06.php <tenant_db>
//
// Reads only. Prints one PASS/FAIL/SKIP line per shop.
//
// History:
// 20261206 CL/LH SD-769: created.
// 20261206 CL/LH SD-769 review: SKIP without a shop.

if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc < 2) {
    echo "K06 SKIP: usage php tests/shopify/support/sandbox/K06.php <tenant_db>\n";
    exit(0);
}
$tenant = (string)$argv[1];
if (!preg_match('/^saldi_shopify_test_[a-z0-9_]+$/', $tenant)) {
    echo "K06 SKIP: $tenant is not a saldi_shopify_test_* tenant\n";
    exit(0);
}
$root = dirname(__DIR__, 4);
if (!is_readable("$root/includes/connect.php")) {
    echo "K06 SKIP: includes/connect.php is not installed here\n";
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
    echo 'K06 SKIP: ' . get_class($e) . ': ' . $e->getMessage() . "\n";
    exit(0);
}
if (shopify_shops() === []) {
    echo "K06 SKIP: no shop\n";
    exit(0);
}
$failed = false;
foreach (shopify_shops() as $shop) {
    $key = (string)$shop['shop_key'];
    $steps = shopify_queue_state_get(shopify_golive_state_key($key))['steps'] ?? [];
    $slot = $shop['legacy_slot'] === null ? null : (int)$shop['legacy_slot'];
    $legacyOpen = $slot !== null && (shopify_legacy_enabled([], $slot, 'intake') || shopify_legacy_enabled([], $slot, 'outbound'));
    if ($shop['orders_enabled'] === 't' && $legacyOpen) {
        $failed = true;
        echo "K06 FAIL: $key: takes Shopify orders while legacy slot $slot is still open\n";
    } elseif ($shop['go_live_at'] === null) {
        echo "K06 SKIP: $key: not live yet; checklist done up to " . (array_key_last($steps) ?? 'nothing') . "\n";
    } elseif (!isset($steps['legacy_close'], $steps['baseline'], $steps['flows'])) {
        $failed = true;
        echo "K06 FAIL: $key: live since {$shop['go_live_at']} without a go-live checklist (steps: " . implode(', ', array_keys($steps)) . ")\n";
    } else {
        echo "K06 PASS: $key: old integration closed " . ($steps['legacy_close']['closed_at'] ?? '(no legacy slot)') . ", baseline {$steps['baseline']['stock_baseline_at']}, live {$steps['flows']['go_live_at']}\n";
    }
}
exit($failed ? 1 : 0);
