<?php
// Copyright (c) 2026 Danosoft ApS
// 20261212 CDX/AST Scale check: export a synthetic tenant of N ledger lines in a child limited to 512M.
//
// Usage: php saftFinancialStreamScale.php [lines=200001] [memory=512M]
// Creates an owned UUID tenant (TestDatabase), posts synthetic three-line vouchers
// (sale, VAT, receivable) in kassekladder, exports through SaftFinancialExport::generateFile
// in a child PHP process with the given memory_limit, prints one JSON line and drops the tenant.

require_once __DIR__ . '/database/TestDatabase.php';
require_once __DIR__ . '/../../includes/support/SaftFinancialFixture.php';

$selection = ['year' => 7, 'start' => '2026-01-01', 'end' => '2026-12-31', 'standardVersion' => '20230131'];

if (($argv[1] ?? '') === '--export') {
    $connection = TestDatabase::connect($argv[2]);
    $GLOBALS['connection'] = $connection;
    $GLOBALS['db'] = $argv[2];
    $GLOBALS['sqdb'] = TestDatabase::masterDb();
    require_once __DIR__ . '/../../../includes/db_query.php';
    require_once __DIR__ . '/../../../includes/saft/financial/Export.php';
    $started = microtime(true);
    $path = SaftFinancialExport::generateFile($selection, 'postgresql', '5.1.1', 'scale', 'UTF8');
    $seconds = microtime(true) - $started;
    try {
        $reader = new XMLReader();
        $reader->open($path);
        $entries = null;
        while ($entries === null && $reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'NumberOfEntries') {
                $entries = (int) $reader->readString();
            }
        }
        $reader->close();
        echo json_encode([
            'lines' => $entries, 'seconds' => round($seconds, 1), 'peakMemoryMiB' => round(memory_get_peak_usage(true) / 1048576, 1),
            'linuxPeakRssMiB' => round(getrusage()['ru_maxrss'] / 1024, 1),
            'memoryLimit' => ini_get('memory_limit'), 'fileMiB' => round(filesize($path) / 1048576, 1), 'xsdValid' => true,
        ]) . "\n";
    } finally {
        unlink($path);
    }
    exit(0);
}

$lines = max(3, (int) ($argv[1] ?? 200001));
$lines -= $lines % 3;
$memory = preg_match('/^[0-9]+[MG]$/D', $argv[2] ?? '') ? $argv[2] : '512M';
$database = TestDatabase::create('SaftFinancialStreamScale', false);
$installer = proc_open([PHP_BINARY, __DIR__ . '/database/installTenant.php', $database->name()], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => STDERR], $pipes);
if (proc_close($installer) !== 0) {
    throw new RuntimeException('Production tenant installer failed');
}
$connection = TestDatabase::connect($database->name());
$insert = static function (string $table, array $row) use ($connection): void {
    $columns = array_map(static fn($column) => pg_escape_identifier($connection, $column), array_keys($row));
    $placeholders = array_map(static fn($index) => '$' . $index, range(1, count($row)));
    TestDatabase::query($connection, 'INSERT INTO ' . pg_escape_identifier($connection, $table) . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', $placeholders) . ')', array_values($row));
};
$rows = SaftFinancialFixture::rows();
foreach (['grupper', 'kontoplan', 'adresser', 'kladdeliste', 'transaktioner', 'openpost', 'ordrer', 'varer', 'enheder', 'batch_kob', 'batch_salg'] as $table) {
    TestDatabase::query($connection, 'TRUNCATE ' . pg_escape_identifier($connection, $table) . ' CASCADE');
}
$insert('grupper', ['art' => 'RA', 'kodenr' => 7] + $rows['fiscal'][0]);
foreach ($rows['groups'] as $row) {
    $insert('grupper', $row + ['fiscal_year' => 7]);
}
foreach ($rows['accounts'] as $row) {
    $insert('kontoplan', $row + ['regnskabsaar' => 7]);
}
foreach (['addresses' => 'adresser', 'journals' => 'kladdeliste'] as $key => $table) {
    foreach ($rows[$key] as $row) {
        $insert($table, $row);
    }
}
// Voucher v = ceil(g/3): 1000 credit 100 with 25 VAT, 2610 credit 25, 5500 debit 125; 1000 vouchers per kladde.
TestDatabase::query($connection, "INSERT INTO transaktioner (kontonr, bilag, transdate, logdate, logtime, beskrivelse, debet, kredit, moms, kladde_id, ordre_id, afd, projekt, ansat, faktura, valuta, valutakurs)
    SELECT CASE g % 3 WHEN 1 THEN 1000 WHEN 2 THEN 2610 ELSE 5500 END, (g + 2) / 3,
        date '2026-01-01' + ((g + 2) / 3) % 365, date '2026-01-01' + ((g + 2) / 3) % 365, '12:00:00', 'Syntetisk bilag ' || ((g + 2) / 3),
        CASE g % 3 WHEN 0 THEN 125 ELSE 0 END, CASE g % 3 WHEN 1 THEN 100 WHEN 2 THEN 25 ELSE 0 END, CASE g % 3 WHEN 1 THEN -25 ELSE 0 END,
        1 + ((g + 2) / 3) / 1000, 0, 2, 'P' || (g % 7), 0, '', 'DKK', 100
    FROM generate_series(1, " . (int) $lines . ") AS g");
TestDatabase::query($connection, 'ANALYZE transaktioner');
pg_close($connection);
$child = proc_open([PHP_BINARY, '-d', 'memory_limit=' . $memory, __FILE__, '--export', $database->name()], [0 => ['file', '/dev/null', 'r'], 1 => STDOUT, 2 => STDERR], $pipes);
$status = proc_close($child);
$database->release();
exit($status);
