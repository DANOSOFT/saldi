<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Exercise SAF-T reads and transaction cleanup on an owned production-schema tenant.
// 20261212 CDX/AST Verify snapshot isolation and cleanup on PostgreSQL.

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/database/TestDatabase.php';
require_once __DIR__ . '/../../includes/support/SaftFinancialFixture.php';
require_once __DIR__ . '/../../../includes/saft/financial/Export.php';

final class SaftFinancialDatabaseTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testExportUsesInstalledSchemaAndReleasesReadSnapshotOnSuccessAndFailure(): void
    {
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $database = TestDatabase::create(static::class, false);
        $connection = null;
        try {
            $process = proc_open([PHP_BINARY, __DIR__ . '/../support/database/installTenant.php', $database->name()], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => STDERR], $pipes);
            self::assertIsResource($process);
            self::assertSame(0, proc_close($process), 'Production tenant installer');
            $connection = TestDatabase::connect($database->name());
            $GLOBALS['connection'] = $connection;
            $GLOBALS['db'] = $database->name();
            $GLOBALS['sqdb'] = TestDatabase::masterDb();
            require_once __DIR__ . '/../../../includes/db_query.php';
            $rows = SaftFinancialFixture::rows();
            foreach (['grupper', 'kontoplan', 'adresser', 'kladdeliste', 'transaktioner', 'openpost', 'ordrer', 'varer', 'enheder', 'batch_kob', 'batch_salg'] as $table) {
                TestDatabase::query($connection, 'TRUNCATE ' . pg_escape_identifier($connection, $table) . ' CASCADE');
            }
            $this->insert($connection, 'grupper', ['art' => 'RA', 'kodenr' => 7] + $rows['fiscal'][0]);
            foreach ($rows['groups'] as $row) {
                $this->insert($connection, 'grupper', $row + ['fiscal_year' => 7]);
            }
            foreach ($rows['accounts'] as $row) {
                $this->insert($connection, 'kontoplan', $row + ['regnskabsaar' => 7]);
            }
            foreach (['addresses' => 'adresser', 'journals' => 'kladdeliste', 'openposts' => 'openpost'] as $key => $table) {
                foreach ($rows[$key] as $row) {
                    $this->insert($connection, $table, $row);
                }
            }
            $this->insert($connection, 'ordrer', ['id' => 20, 'konto_id' => 2, 'valuta' => 'EUR', 'valutakurs' => 750]);
            foreach ($rows['entries'] as $row) {
                unset($row['order_account']);
                $row['valuta'] = null;
                $this->insert($connection, 'transaktioner', $row);
            }
            $selection = ['year' => 7, 'start' => '2026-01-01', 'end' => '2026-12-31', 'standardVersion' => '20230131'];
            $document = SaftFinancialExport::generate($selection, 'postgresql', '5.1.1', 'tester', 'UTF8');
            self::assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($connection));
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('s', SaftFinancialXml::NS);
            self::assertSame('125.00', $xpath->evaluate('string(//s:TotalDebit)'));
            self::assertSame('EUR', $xpath->evaluate('string(//s:DebitAmount/s:CurrencyCode)'));
            self::assertSame('7.50000000', $xpath->evaluate('string(//s:DebitAmount/s:ExchangeRate)'));
            self::assertSame('3', pg_fetch_result(TestDatabase::query($connection, 'SELECT count(*) FROM transaktioner'), 0, 0));
            try {
                SaftFinancialExport::generate(array_replace($selection, ['start' => '2025-01-01']), 'postgresql', '5.1.1', 'tester', 'UTF8');
                self::fail('An out-of-year selection must fail');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('inden for det valgte regnskabsår', $error->getMessage());
            }
            self::assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($connection));

            // A concurrent posting after the snapshot starts must not change its ledger totals.
            TestDatabase::query($connection, 'BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
            $competitor = TestDatabase::connect($database->name());
            $firstQuery = true;
            try {
                $snapshot = SaftFinancialRepository::read(function (string $sql) use ($connection, $competitor, &$firstQuery): array {
                    $result = TestDatabase::query($connection, $sql);
                    if ($firstQuery) {
                        $firstQuery = false;
                        TestDatabase::query($competitor, "UPDATE transaktioner SET kredit = 200 WHERE id = 10");
                    }
                    return pg_fetch_all($result) ?: [];
                }, $selection);
                self::assertSame('100.000', $snapshot['entries'][0]['kredit']);
            } finally {
                pg_close($competitor);
                TestDatabase::query($connection, 'ROLLBACK');
            }
        } finally {
            if ($connection !== null) {
                pg_close($connection);
            }
            $database->release();
        }
    }

    /** @param array<string,scalar|null> $row @return void Insert only synthetic records into the owned fixture. */
    private function insert(PgSql\Connection $connection, string $table, array $row): void
    {
        $columns = array_map(static fn($column) => pg_escape_identifier($connection, $column), array_keys($row));
        $placeholders = array_map(static fn($index) => '$' . $index, range(1, count($row)));
        TestDatabase::query($connection, 'INSERT INTO ' . pg_escape_identifier($connection, $table) . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', $placeholders) . ')', array_values($row));
    }
}
