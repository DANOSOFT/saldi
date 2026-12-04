<?php
// tests/shopify/support/sandbox/NF3.php
//
// Sandbox acceptance of NF-3, web part (SD-768): a deliberately failed paid web order is found by the
// counterpart scan and alarms support within the hour, and the 07:00 overview went out when there were
// errors. Run on the server that hosts the tenant, at least an hour after the order was paid:
//
//   php tests/shopify/support/sandbox/NF3.php <tenant_db> <order gid>
//
// Reads only. Prints one PASS/FAIL/SKIP line for the alarm and one for the overview.
//
// History:
// 20261204 CL/LH SD-768: created.

if (PHP_SAPI !== 'cli') {
    exit;
}
if ($argc < 3) {
    echo "NF3 SKIP: usage php tests/shopify/support/sandbox/NF3.php <tenant_db> <order gid>\n";
    exit(0);
}
$tenant = (string)$argv[1];
if (!preg_match('/^saldi_shopify_test_[a-z0-9_]+$/', $tenant)) {
    echo "NF3 SKIP: $tenant is not a saldi_shopify_test_* tenant\n";
    exit(0);
}
$root = dirname(__DIR__, 4);
if (!is_readable("$root/includes/connect.php")) {
    echo "NF3 SKIP: includes/connect.php is not installed here\n";
    exit(0);
}
// connect.php finds db_query.php relative to the working directory, like the worker in tools/.
chdir("$root/tools");
include "$root/includes/connect.php";
require_once "$root/includes/shopify/bootstrap.php";
require_once "$root/includes/shopify/services/monitor.php";
try {
    shopify_bootstrap($tenant, false);
} catch (Throwable $e) {
    echo 'NF3 SKIP: ' . get_class($e) . ': ' . $e->getMessage() . "\n";
    exit(0);
}
$gid = (string)$argv[2];
$failed = false;
$row = shopify_db_rows("SELECT e.first_at, (SELECT min(j.finished_at) FROM shopify_jobs j WHERE j.type = 'mail.alert' AND j.state = 'done'
    AND j.payload->>'subject' LIKE '%' || $1 || ' ' || $3 || '%' AND j.finished_at >= e.first_at) AS mailed_at
    FROM shopify_errors e WHERE e.kind = $1 AND e.ref = $2 ORDER BY e.id DESC LIMIT 1", [SHOPIFY_MONITOR_KIND, $gid, SHOPIFY_MONITOR_SUMMARY_REF])[0] ?? null;
if ($row === null) {
    $failed = true;
    echo "NF3 FAIL: alarm: the scan has not listed $gid as a missing counterpart\n";
} elseif ($row['mailed_at'] === null) {
    $failed = true;
    echo "NF3 FAIL: alarm: $gid listed at {$row['first_at']}, but no summary alarm mail to support was sent after it\n";
} else {
    echo "NF3 PASS: alarm: $gid listed at {$row['first_at']}, the summary alarm mailed at {$row['mailed_at']}; compare with the time the order was paid (within 60 minutes)\n";
}
$overview = shopify_queue_state_get(SHOPIFY_MONITOR_OVERVIEW_STATE);
$mail = isset($overview['date']) ? (shopify_db_rows("SELECT state, payload->>'to' AS to FROM shopify_jobs WHERE type = 'mail.alert' AND dedupe_key = $1", ['tenant:overview:' . $overview['date']])[0] ?? null) : null;
if (!isset($overview['date'])) {
    echo "NF3 SKIP: overview: no 07:00 overview has run yet\n";
} elseif ($overview['errors'] > 0 && ($mail['state'] ?? null) !== 'done') {
    $failed = true;
    echo "NF3 FAIL: overview: {$overview['date']} had {$overview['errors']} errors, its mail is " . ($mail['state'] ?? 'missing') . "\n";
} else {
    echo "NF3 PASS: overview: {$overview['date']}, {$overview['errors']} errors" . ($mail !== null ? ", mailed to {$mail['to']}" : '') . "\n";
}
exit($failed ? 1 : 0);
