<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST Run SaftFinancialExport::generateFile in a clean child process for reconciliation tests.

if ($argc !== 6) {
    fwrite(STDERR, "usage: saft_reconcile_export.php <tenant_db> <year> <start> <end> <output_xml>\n");
    exit(2);
}

$tenantDb = $argv[1];
$year = (int) $argv[2];
$start = $argv[3];
$end = $argv[4];
$outputXml = $argv[5];

require_once __DIR__ . '/database/TestDatabase.php';
require_once __DIR__ . '/../../../includes/saft/financial/Export.php';

$connection = TestDatabase::connect($tenantDb);
try {
    $GLOBALS['connection'] = $connection;
    $GLOBALS['db'] = $tenantDb;
    $GLOBALS['sqdb'] = TestDatabase::masterDb();
    $GLOBALS['db_type'] = 'postgresql';
    $GLOBALS['db_encode'] = 'UTF8';
    $_SERVER['REQUEST_URI'] = '/saldi/finans/rapport.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    require_once __DIR__ . '/../../../includes/db_query.php';

    $selection = [
        'year' => $year,
        'start' => $start,
        'end' => $end,
        'standardVersion' => '20260101',
    ];
    $generatedPath = SaftFinancialExport::generateFile($selection, 'postgresql', '5.1.1', 'reconcile', 'UTF8');
    $bytes = 0;
    try {
        $copied = copy($generatedPath, $outputXml);
        if (!$copied) {
            throw new RuntimeException('Failed to copy generated SAF-T XML to ' . $outputXml);
        }
        $bytes = (int) filesize($outputXml);
    } finally {
        if (is_file($generatedPath)) {
            unlink($generatedPath);
        }
    }

    $result = [
        'bytes' => $bytes,
        'transaction' => pg_transaction_status($connection),
        'tempCleaned' => !file_exists($generatedPath),
    ];
    fwrite(STDOUT, json_encode($result) . "\n");
} finally {
    pg_close($connection);
}
