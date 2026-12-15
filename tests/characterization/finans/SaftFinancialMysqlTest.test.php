<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Verify production-schema MySQL/MariaDB export and snapshot cleanup.
// 20261214 CL/ASR Review of #1288 (CodeRabbit): a database whose owner row could not be written is removed with the original error kept, instead of failing again in the owner check.

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/support/SaftFinancialFixture.php';
require_once __DIR__ . '/../../../includes/saft/financial/Export.php';

final class SaftFinancialMysqlTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testInstalledMysqlSchemaAndReadOnlySnapshot(): void
    {
        if (!extension_loaded('mysqli') || !getenv('SALDI_TEST_MYSQL_HOST') || !getenv('SALDI_TEST_MYSQL_PASS')) {
            self::markTestSkipped('Requires the isolated SALDI_TEST_MYSQL_HOST/USER/PASS test server');
        }
        $connection = $this->connect();
        $owner = bin2hex(random_bytes(16));
        $name = 't' . substr($owner, 0, 22) . '_1';
        $connection->query('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4');
        try {
            $connection->select_db($name);
            $connection->query('CREATE TABLE saft_test_owner (owner CHAR(32) NOT NULL)');
            $this->insert($connection, 'saft_test_owner', ['owner' => $owner]);
        } catch (Throwable $error) {
            // Created by the statement above with a random name, before its owner row existed.
            try {
                $connection->query('DROP DATABASE `' . $name . '`');
            } catch (Throwable $cleanup) {
                // The bootstrap error is the one to report.
            }
            $connection->close();
            throw $error;
        }
        try {
            $process = proc_open([PHP_BINARY, __DIR__ . '/../support/database/installSaftMysqlTenant.php', $name, $owner], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => STDERR], $pipes);
            self::assertIsResource($process);
            self::assertSame(0, proc_close($process), 'Production MySQL tenant installer');
            $rows = SaftFinancialFixture::invoiceRows();
            foreach (['grupper', 'kontoplan', 'adresser', 'kladdeliste', 'transaktioner', 'openpost', 'ordrer', 'ordrelinjer', 'varer', 'enheder', 'batch_kob', 'batch_salg'] as $table) {
                $connection->query('DELETE FROM `' . $table . '`');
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
            $this->insert($connection, 'ordrer', $rows['invoices'][0]);
            $this->insert($connection, 'ordrelinjer', $rows['invoiceLines'][0]);
            $this->insert($connection, 'pos_betalinger', ['id' => 50, 'ordre_id' => 20, 'betalingstype' => 'Kontant', 'amount' => 150, 'valuta' => 'DKK', 'valutakurs' => 100]);
            foreach ($rows['entries'] as $row) {
                unset($row['order_account']);
                $this->insert($connection, 'transaktioner', $row);
            }
            $GLOBALS['connection'] = $connection;
            $GLOBALS['db'] = $name;
            $GLOBALS['db_type'] = 'mysqli';
            require_once __DIR__ . '/../../../includes/db_query.php';
            $selection = ['year' => 7, 'start' => '2026-01-01', 'end' => '2026-12-31', 'standardVersion' => '20230131'];
            foreach (['mysqli', 'mysql'] as $driver) {
                $document = SaftFinancialExport::generate($selection, $driver, '5.1.1', 'tester', 'UTF8');
                $xpath = new DOMXPath($document);
                $xpath->registerNamespace('s', SaftFinancialXml::NS);
                self::assertSame('125.00', $xpath->evaluate('string(//s:TotalDebit)'));
                self::assertSame('Test & Søn <ApS>', $xpath->evaluate('string(//s:Company/s:Name)'));
                self::assertSame('F1', $xpath->evaluate('string(//s:SalesInvoices/s:Invoice/s:InvoiceNo)'));
                self::assertSame('150.00', $xpath->evaluate('string(//s:Payments/s:TotalDebit)'));
                self::assertSame('25.00', $xpath->evaluate('string(//s:Payments/s:TotalCredit)'));
                // Both engines reject changing the next transaction while one is active.
                self::assertTrue($connection->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'));
            }
            try {
                SaftFinancialExport::generate(array_replace($selection, ['start' => '2025-01-01']), 'mysqli', '5.1.1', 'tester', 'UTF8');
                self::fail('Out-of-year selection must fail');
            } catch (RuntimeException $error) {
                self::assertStringContainsString('inden for det valgte regnskabsår', $error->getMessage());
            }
            self::assertTrue($connection->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED'));
            $connection->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $connection->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
            $competitor = $this->connect();
            $competitor->select_db($name);
            try {
                $competitor->query('UPDATE transaktioner SET kredit = 200 WHERE id = 10');
                $snapshot = SaftFinancialRepository::read(static fn($sql) => $connection->query($sql)->fetch_all(MYSQLI_ASSOC), $selection);
                self::assertSame('100.000', $snapshot['entries'][0]['kredit']);
            } finally {
                $connection->rollback();
                $competitor->close();
            }
        } finally {
            // Created successfully by this test; never drop based on the prefix alone.
            $identity = $connection->query('SELECT owner FROM saft_test_owner')->fetch_assoc();
            if (($identity['owner'] ?? '') !== $owner) {
                throw new RuntimeException('Refusing to remove a test database with a different owner');
            }
            $connection->query('DROP DATABASE `' . $name . '`');
            $connection->close();
        }
    }

    /** @return mysqli Exception-reporting connection to the explicitly configured test server. */
    private function connect(): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $connection = new mysqli(getenv('SALDI_TEST_MYSQL_HOST'), getenv('SALDI_TEST_MYSQL_USER') ?: 'root', getenv('SALDI_TEST_MYSQL_PASS'));
        $connection->set_charset('utf8mb4');
        return $connection;
    }

    /** @param array<string,scalar|null> $row @return void */
    private function insert(mysqli $connection, string $table, array $row): void
    {
        $columns = array_map(static fn($column) => '`' . $column . '`', array_keys($row));
        $statement = $connection->prepare('INSERT INTO `' . $table . '` (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')');
        $statement->execute(array_values($row));
        $statement->close();
    }
}
