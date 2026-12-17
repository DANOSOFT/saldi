<?php
// tests/characterization/support/run_batch_stock_repair.php
//
// Child-process runner for the SST-1029 lagerstatus repair (includes/opdat_func/repairBatchStockStatus.php).
// Each run is one login: its own database session, with the real db_select()/db_modify()/transaktion()
// from includes/db_query.php through bootstrap_ordrefunc.php.
//
// argv 1: the file error_log() writes to; argv 2 (last): the tenant db.
// Prints a single JSON object on the last line of stdout: {"result": "done|busy|failed"}.
//
// History:
// 20261217 CL/MMR SST-1029 Created.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_batch_stock_repair.php <error log> <tenant_db>\n");
    exit(2);
}
$errorLog = $argv[1];
$tenantDb = $argv[2];

require __DIR__ . '/bootstrap_ordrefunc.php';
require_once __DIR__ . '/../../../includes/opdat_func/repairBatchStockStatus.php';

ini_set('error_log', $errorLog);
$result = repairBatchStockStatus($db_type);
ob_end_clean();
echo json_encode(['result' => $result]) . "\n";
