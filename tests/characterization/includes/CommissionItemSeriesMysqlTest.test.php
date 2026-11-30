<?php
// tests/characterization/includes/CommissionItemSeriesMysqlTest.test.php
//
// SD-831: includes/commissionItemSeries.php on MySQL/MariaDB (mysqli, InnoDB). Our own begin would commit a caller's
// open transaction there, so the series must not be filled while the caller has one open, whether it was begun with
// transaktion() or with a plain START TRANSACTION. CI has no MySQL/MariaDB server: the test runs where
// SALDI_TEST_MYSQL_SOCKET points at one and is on the skip allowlist in tools/ci/check-skips.php.
//
// History:
// 20261130 CL/MMR SD-831 Created. Review round 8 on PR #1139.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// Separate processes: the PostgreSQL suites load db_query.php with $db_type 'postgresql' in the same run.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CommissionItemSeriesMysqlTest extends TestCase
{
    /** @var mysqli|null The caller's connection, the one db_modify() writes on. */
    private $caller = null;

    /** @var mysqli|null A second connection that sees only committed rows. */
    private $observer = null;

    private string $schema = '';

    protected function setUp(): void
    {
        $socket = getenv('SALDI_TEST_MYSQL_SOCKET');
        if (!extension_loaded('mysqli') || $socket === false || $socket === '') {
            self::markTestSkipped('needs the mysqli extension and SALDI_TEST_MYSQL_SOCKET (a MySQL/MariaDB test server)');
        }
        $user = getenv('SALDI_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('SALDI_TEST_MYSQL_PASS') ?: '';
        $this->schema = 'saldi_sd831_test_' . getmypid();
        $admin = new mysqli('localhost', $user, $password, '', 0, $socket);
        $admin->query("CREATE DATABASE {$this->schema} CHARACTER SET utf8mb4");
        $admin->close();
        $this->caller = new mysqli('localhost', $user, $password, $this->schema, 0, $socket);
        $this->observer = new mysqli('localhost', $user, $password, $this->schema, 0, $socket);
        // A transaction left open by a regression must fail the test, not hang it on a lock
        $this->observer->query('SET SESSION lock_wait_timeout = 5, innodb_lock_wait_timeout = 5');

        $GLOBALS['connection'] = $this->caller;
        $GLOBALS['db_type'] = 'mysqli';
        $GLOBALS['db_encode'] = 'UTF8';
        $GLOBALS['db'] = $this->schema;
        // 'develop' makes db_modify() print a failed statement instead of mailing it to the error address
        $GLOBALS['sqdb'] = 'develop';
        $GLOBALS['db_skriv_id'] = 0;
        $GLOBALS['brugernavn'] = '';
        $GLOBALS['db_transaktion_depth'] = 0;
        $GLOBALS['webservice'] = true;
        $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/debitor/commissionItemSeries.php';
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        require_once __DIR__ . '/../../../includes/db_query.php';
        require_once __DIR__ . '/../../../includes/commissionItemSeries.php';
    }

    protected function tearDown(): void
    {
        // The caller first: an open transaction there would keep the schema locked
        if ($this->caller !== null) {
            $this->caller->close();
        }
        if ($this->observer !== null) {
            $this->observer->query("DROP DATABASE IF EXISTS {$this->schema}");
            $this->observer->close();
        }
    }

    /** Both series end at 4999 and customer 4999 is saved, so a run creates 5000-9999 of each; edits is the caller's own table. */
    private function createTables(): void
    {
        $c = $this->observer;
        foreach (array('varer', 'adresser', 'settings', 'edits') as $table) {
            $c->query("DROP TABLE IF EXISTS $table");
        }
        $c->query('CREATE TABLE settings (id INT AUTO_INCREMENT PRIMARY KEY, var_name VARCHAR(50), var_grp VARCHAR(50), var_value VARCHAR(50)) ENGINE=InnoDB');
        $c->query("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('useCommission', 'items', 'on')");
        $c->query('CREATE TABLE adresser (id INT AUTO_INCREMENT PRIMARY KEY, kontonr VARCHAR(15), art VARCHAR(2), firmanavn VARCHAR(50)) ENGINE=InnoDB');
        $c->query("INSERT INTO adresser (kontonr, art, firmanavn) VALUES ('4999', 'D', 'Test A')");
        // No unique index on varenr, as in a regnskab
        $c->query('CREATE TABLE varer (id INT AUTO_INCREMENT PRIMARY KEY, varenr VARCHAR(25), beholdning DECIMAL(15,3), beskrivelse VARCHAR(100), trademark VARCHAR(50)) ENGINE=InnoDB');
        $c->query("INSERT INTO varer (varenr, beholdning, beskrivelse, trademark) VALUES ('kbsil4999', 1, 'Brugt kommission æøå', 'Stand 9'), ('knsil4999', 0, 'Ny kommission', '')");
        $c->query('CREATE TABLE edits (note VARCHAR(20)) ENGINE=InnoDB');
    }

    /** @return array{0:int,1:int,2:int} What the observer sees: the caller's edits, the items, duplicate item numbers. */
    private function observed(): array
    {
        $row = $this->observer->query('SELECT (SELECT COUNT(*) FROM edits), (SELECT COUNT(*) FROM varer), (SELECT COUNT(*) - COUNT(DISTINCT varenr) FROM varer)')->fetch_row();
        return array_map('intval', $row);
    }

    /** Runs the card's call with db_modify()'s printed error text captured. */
    private function runForDebitors(): int
    {
        ob_start();
        try {
            return commissionItemSeriesEnsureForDebitors();
        } finally {
            ob_end_clean();
        }
    }

    public function testNothingIsCreatedWhileTheCallerHasATransactionOpen(): void
    {
        foreach (array('raw', 'transaktion') as $begin) {
            foreach (array('rollback', 'commit') as $end) {
                $case = "$begin + $end";
                $this->createTables();
                if ($begin === 'transaktion') {
                    transaktion('begin');
                } else {
                    $this->caller->query('START TRANSACTION');
                }
                $this->caller->query("INSERT INTO edits VALUES ('caller')");

                self::assertSame(0, $this->runForDebitors(), $case);
                self::assertFalse($GLOBALS['commissionItemSeriesFailed'], $case);
                // The caller's write is still its own, and no items were made
                self::assertSame(array(0, 2, 0), $this->observed(), $case);

                if ($begin === 'transaktion') {
                    transaktion($end);
                } else {
                    $this->caller->query(strtoupper($end));
                }
                self::assertSame(array($end === 'commit' ? 1 : 0, 2, 0), $this->observed(), $case);

                // The next run outside the transaction creates the block once
                self::assertSame(10000, $this->runForDebitors(), $case);
                self::assertSame(array($end === 'commit' ? 1 : 0, 10002, 0), $this->observed(), $case);
                self::assertSame(0, $this->runForDebitors(), $case);
            }
        }
    }

    public function testTheTransactionCheckAsksTheServer(): void
    {
        $this->createTables();
        self::assertFalse(commissionItemSeriesInTransaction($this->caller, 'mysqli', 0));
        $this->caller->query('START TRANSACTION');
        $this->caller->query("INSERT INTO edits VALUES ('caller')");
        self::assertTrue(commissionItemSeriesInTransaction($this->caller, 'mysqli', 0));
        $this->caller->query('ROLLBACK');
        self::assertFalse(commissionItemSeriesInTransaction($this->caller, 'mysqli', 0));
        self::assertTrue(commissionItemSeriesInTransaction($this->caller, 'mysqli', 1));
    }
}
