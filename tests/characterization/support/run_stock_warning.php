<?php
// 20261113 CDX/NTR SD-599 Run the real stock-warning functions against an isolated test tenant.
// 20261214 CDX/NTR Exercise the enablement fallback without loading std_func.php.
// 20261214 CDX/NTR Exercise schema setup separately from ordinary stock-warning requests.

$tenantDb = $argv[1];
$itemId = (int)$argv[2];
$action = $argv[3];
$quantity = (float)$argv[4];
$entry = $argv[5];

if ($entry === 'module' || $entry === 'fallback') {
    ob_start();
    chdir(dirname(__DIR__, 3) . '/remoteBooking');
    require dirname(__DIR__, 3) . '/includes/connect.php';
    if ($entry === 'fallback') {
        // db_select() otherwise loads std_func.php to make alert() available.
        function alert($message) {
            throw new RuntimeException($message);
        }
        $GLOBALS['db_throw_errors'] = true;
    } else {
        require dirname(__DIR__, 3) . '/includes/std_func.php';
    }
    $db = $tenantDb;
    $connection = db_connect($sqhost, $squser, $sqpass, $db);
    $brugernavn = 'chartest';
    require_once dirname(__DIR__, 3) . '/includes/orderFuncIncludes/stockWarning.php';
} else {
    require __DIR__ . '/bootstrap_ordrefunc.php';
}
if ($action === 'migrate') {
    require_once dirname(__DIR__, 3) . '/includes/structure/stockWarningSchema.php';
    stock_warning_log_schema();
    $result = ['schema_applied' => true];
} elseif ($action === 'enabled') {
    $result = ['enabled' => is_stock_warning_enabled()];
} elseif ($action === 'log') {
    $result = [
        'accepted' => log_stock_warning(599, $itemId, "  Kunden siger 'ja' til æøå  "),
        'blank' => log_stock_warning(599, $itemId, '   '),
    ];
} else {
    $result = check_stock_warning($itemId, $quantity);
}
if ($entry === 'module') {
    $result['core_loaded'] = function_exists('bogfor');
}
ob_end_clean();
echo json_encode($result);
