<?php
// tests/characterization/includes/CommissionItemSeriesMysqlTest.test.php
//
// SD-831: includes/commissionItemSeries.php on MySQL/MariaDB (mysqli, InnoDB). A caller's open transaction must keep
// its own work: nothing of it may be committed by the series, whether it was begun with transaktion() or with a plain
// START TRANSACTION. MariaDB can tell and the series waits for the next run; MySQL cannot, so the series joins the
// caller's transaction and keeps its lock until the connection closes. Either way every item number exists once.
// CI has no MySQL/MariaDB server: the tests run where SALDI_TEST_MYSQL_SOCKET points at one (optionally
// SALDI_TEST_MYSQL_USER and SALDI_TEST_MYSQL_PASS) and are on the skip allowlist in tools/ci/check-skips.php.
//
// History:
// 20261130 CL/MMR SD-831 Created. Review rounds 8 and 9 on PR #1139.
// 20261130 CL/MMR SD-831 Review round 10: every case also with $db_type 'mysql' (db_query.php serves it with mysqli), and a refused insert (CHECK constraint) creates nothing.
// 20261130 CL/MMR SD-831 Review round 11: a shop code with a hyphen, above lower plain-letter rows, gets its block with both $db_type values.
// 20261130 CL/MMR SD-831 Review round 12: a last item with a line feed after its number, and a shop code with a multibyte letter, get exactly the next block.
// 20261130 CL/MMR SD-831 Review round 13: with the tenant's SQL write log on, the logged inserts are whole statements that make the same rows again.
// 20261130 CL/MMR SD-831 Review round 14: the logged statements are plain ASCII and make the same items from a session with another character set (latin1).
// 20261130 CL/MMR SD-831 Review round 15: a last item renamed after it was read makes the copy do nothing and fail, and the next run makes the right block.
// 20261130 CL/MMR SD-831 Review round 16: numbers another writer saves in the range after the read are skipped and kept as that writer saved them.
// 20261214 CL/MMR SD-831 Review round 33: the refused-insert test is skipped with a clear message on a server that does not enforce CHECK constraints (MySQL before 8.0.16, MariaDB before 10.2.1).
// 20261214 CL/MMR SD-831 Review round 34: the PHPDoc of enforcesCheckConstraints() states its return value (@return bool).
// 20261214 CL/MMR SD-831 Review round 35: the write log test reads applicationLogDirectory() where it exists (live), with a read offset per run, and removes only the log files and empty folders it made.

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

    private string $socket = '';

    protected function setUp(): void
    {
        $socket = getenv('SALDI_TEST_MYSQL_SOCKET');
        if (!extension_loaded('mysqli') || $socket === false || $socket === '') {
            self::markTestSkipped('needs the mysqli extension and SALDI_TEST_MYSQL_SOCKET (a MySQL/MariaDB test server)');
        }
        $this->socket = $socket;
        $this->schema = 'saldi_sd831_test_' . getmypid();
        $admin = $this->connect('');
        $admin->query("CREATE DATABASE {$this->schema} CHARACTER SET utf8mb4");
        $admin->close();
        $this->caller = $this->connect($this->schema);
        $this->observer = $this->connect($this->schema);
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
        // db_modify() and the series log a refused statement with error_log(); keep it out of the test's output
        ini_set('error_log', sys_get_temp_dir() . '/saldi_sd831_test_' . getmypid() . '.log');
        // A second connection waits 2 seconds for the lock, not 30
        define('COMMISSION_ITEM_SERIES_LOCK_WAIT', 2);
        require_once __DIR__ . '/../../../includes/db_query.php';
        require_once __DIR__ . '/../../../includes/commissionItemSeries.php';
        $this->createTables();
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
        $log = sys_get_temp_dir() . '/saldi_sd831_test_' . getmypid() . '.log';
        if (is_file($log)) {
            unlink($log);
        }
    }

    private function connect(string $schema): mysqli
    {
        $user = getenv('SALDI_TEST_MYSQL_USER') ?: 'root';
        $password = getenv('SALDI_TEST_MYSQL_PASS') ?: '';
        $connection = new mysqli('localhost', $user, $password, $schema, 0, $this->socket);
        // As db_connect() does (SET NAMES), whatever the server's default character set is
        $connection->set_charset('utf8mb4');
        return $connection;
    }

    private function isMariaDb(): bool
    {
        return stripos($this->observer->server_info, 'MariaDB') !== false;
    }

    /**
     * Whether the server enforces CHECK constraints: MySQL from 8.0.16, MariaDB from 10.2.1 (older ones accept and ignore them).
     *
     * @return bool True when a CHECK constraint refuses a row that breaks it.
     */
    private function enforcesCheckConstraints(): bool
    {
        $info = (string)$this->observer->server_info;
        if ($this->isMariaDb()) {
            // MariaDB may report "5.5.5-10.6.11-MariaDB": the version is the one in front of -MariaDB
            preg_match('/(\d+)\.(\d+)\.(\d+)-MariaDB/i', $info, $m);
            $minimum = array(10, 2, 1);
        } else {
            preg_match('/^(\d+)\.(\d+)\.(\d+)/', $info, $m);
            $minimum = array(8, 0, 16);
        }
        if (!$m) {
            return false;
        }
        return version_compare("$m[1].$m[2].$m[3]", implode('.', $minimum), '>=');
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

    /** Runs the card's call on $connection with db_modify()'s printed error text captured. */
    private function runOn(mysqli $connection): int
    {
        $GLOBALS['connection'] = $connection;
        ob_start();
        try {
            return commissionItemSeriesEnsureForDebitors();
        } finally {
            ob_end_clean();
        }
    }

    public function testACallersTransactionKeepsItsOwnWork(): void
    {
        foreach (array('mysqli', 'mysql') as $dbType) {
            foreach (array('raw', 'transaktion') as $begin) {
                foreach (array('rollback', 'commit') as $end) {
                    $case = "$dbType, $begin + $end";
                    $GLOBALS['db_type'] = $dbType;
                    // A fresh caller connection each time, so a lock kept by the previous case is gone (MySQL)
                    $this->caller->close();
                    $this->caller = $this->connect($this->schema);
                    $this->createTables();
                    $GLOBALS['connection'] = $this->caller;
                    if ($begin === 'transaktion') {
                        transaktion('begin');
                    } else {
                        $this->caller->query('START TRANSACTION');
                    }
                    $this->caller->query("INSERT INTO edits VALUES ('caller')");

                    $inside = $this->runOn($this->caller);
                    self::assertFalse($GLOBALS['commissionItemSeriesFailed'], $case);
                    // MariaDB (and transaktion()) wait for the next run; MySQL joins the caller's transaction
                    self::assertSame(($begin === 'raw' && !$this->isMariaDb()) ? 10000 : 0, $inside, $case);
                    // Nothing of the caller's transaction is visible before it ends
                    self::assertSame(array(0, 2, 0), $this->observed(), $case);

                    if ($begin === 'transaktion') {
                        transaktion($end);
                    } else {
                        $this->caller->query(strtoupper($end));
                    }
                    $kept = ($end === 'commit') ? $inside : 0;
                    self::assertSame(array($end === 'commit' ? 1 : 0, 2 + $kept, 0), $this->observed(), $case);

                    // The next run outside the transaction finishes the block, once
                    self::assertSame(10000 - $kept, $this->runOn($this->caller), $case);
                    self::assertSame(array($end === 'commit' ? 1 : 0, 10002, 0), $this->observed(), $case);
                    self::assertSame(0, $this->runOn($this->caller), $case);
                }
            }
        }
    }

    /** A second request while the caller's transaction is open: every number is created once, whoever creates it. */
    public function testASecondConnectionCannotCreateTheSameNumbers(): void
    {
        $other = $this->connect($this->schema);
        try {
            $this->caller->query('START TRANSACTION');
            $this->caller->query("INSERT INTO edits VALUES ('caller')");
            $byCaller = $this->runOn($this->caller);
            // On MySQL the caller holds the lock until its connection closes, so the other request gives up after 2 s
            $byOther = $this->runOn($other);
            self::assertSame(10000, $byCaller + $byOther);
            $this->caller->query('COMMIT');
            $this->caller->close();
            $this->caller = null;
            self::assertSame(array(1, 10002, 0), $this->observed());
            self::assertSame(0, $this->runOn($other));
            self::assertSame(array(1, 10002, 0), $this->observed());
        } finally {
            $other->close();
            if ($this->caller === null) {
                $this->caller = $this->connect($this->schema);
            }
        }
    }

    /** Codex round 11: any three-character shop code the series accepts, e.g. «ab-», above lower plain-letter rows. */
    public function testAShopCodeWithAHyphenGetsItsBlock(): void
    {
        foreach (array('mysqli', 'mysql') as $dbType) {
            $GLOBALS['db_type'] = $dbType;
            $this->observer->query('DELETE FROM varer');
            $this->observer->query("INSERT INTO varer (varenr, beholdning, beskrivelse, trademark) VALUES
                ('kbsil1200', 1, 'Lower series', ''), ('knsil1200', 1, 'Lower series', ''),
                ('kbab-4999', 1, 'Brugt æøå', 'Stand 9'), ('KNab-4999', 0, 'Ny', '')");
            self::assertSame(10000, $this->runOn($this->caller), $dbType);
            self::assertFalse($GLOBALS['commissionItemSeriesFailed'], $dbType);
            $row = $this->observer->query("SELECT COUNT(*), MIN(varenr), MAX(varenr), COUNT(DISTINCT varenr) FROM varer
                WHERE varenr LIKE BINARY 'kbab-%' AND varenr <> 'kbab-4999'")->fetch_row();
            self::assertSame(array('5000', 'kbab-5000', 'kbab-9999', '5000'), array_map('strval', $row), $dbType);
            $row = $this->observer->query("SELECT COUNT(*) FROM varer WHERE varenr LIKE BINARY 'knab-%'")->fetch_row();
            self::assertSame('5000', (string)$row[0], $dbType);
            self::assertSame(0, $this->runOn($this->caller), $dbType);
        }
    }

    /**
     * Codex round 12: the series parser also accepts a line feed after the number ($ in PHP) and reads the shop code
     * byte by byte, so «æb» is a code. Exactly kb/kn + that code + 5000..9999 must be made, nothing else.
     */
    public function testTheNewNumbersUseTheShopCodeAsTheSeriesReadsIt(): void
    {
        foreach (array('mysqli', 'mysql') as $dbType) {
            $GLOBALS['db_type'] = $dbType;
            foreach (array("ab-|4999\n" => 'ab-', 'æb|4999' => 'æb') as $seed => $code) {
                [$seedCode, $seedTail] = explode('|', $seed);
                $case = "$dbType $code";
                $kb = 'kb' . $seedCode . $seedTail;
                $kn = 'KN' . $seedCode . $seedTail;
                $this->observer->query('DELETE FROM varer');
                $insert = $this->observer->prepare("INSERT INTO varer (varenr, beholdning, beskrivelse, trademark) VALUES
                    ('kbsil1200', 1, 'Lower series', ''), (?, 1, 'Brugt', 'Stand 9'), (?, 0, 'Ny', '')");
                $insert->bind_param('ss', $kb, $kn);
                $insert->execute();
                self::assertSame(10000, $this->runOn($this->caller), $case);
                foreach (array('kb', 'kn') as $prefix) {
                    $find = $this->observer->prepare("SELECT COUNT(*), COUNT(DISTINCT varenr), MIN(CAST(SUBSTRING(varenr, CHAR_LENGTH(?) + 1) AS UNSIGNED)),
                        MAX(CAST(SUBSTRING(varenr, CHAR_LENGTH(?) + 1) AS UNSIGNED)) FROM varer
                        WHERE LEFT(varenr, CHAR_LENGTH(?)) = BINARY ? AND SUBSTRING(varenr, CHAR_LENGTH(?) + 1) REGEXP '^[0-9]+$' AND varenr NOT IN (?, ?)");
                    $full = $prefix . $code;
                    $find->bind_param('sssssss', $full, $full, $full, $full, $full, $kb, $kn);
                    $find->execute();
                    self::assertSame(array('5000', '5000', '5000', '9999'), array_map('strval', $find->get_result()->fetch_row()), "$case $prefix");
                }
                // Nothing else was made (e.g. 45000-49999 from a code read with the line feed), and the seeds are as they were
                self::assertSame('10003', (string)$this->observer->query('SELECT COUNT(*) FROM varer')->fetch_row()[0], $case);
                $seeds = $this->observer->prepare('SELECT COUNT(*) FROM varer WHERE varenr = BINARY ? OR varenr = BINARY ?');
                $seeds->bind_param('ss', $kb, $kn);
                $seeds->execute();
                self::assertSame('2', (string)$seeds->get_result()->fetch_row()[0], $case);
                self::assertSame(0, $this->runOn($this->caller), $case);
            }
        }
    }

    /**
     * Codex round 13: db_modify() logs each write's text to temp/<db>/.ht_modify.log when the tenant is logged
     * ($db_skriv_id > 1). The two inserts must be whole statements (no placeholders) that make the same rows again.
     */
    public function testTheWriteLogHoldsWholeStatementsThatMakeTheSameItems(): void
    {
        // Versions with includes/applicationLog.php write the log in this installation's temp/<db>, whatever the
        // working directory; older versions write temp/<db> relative to it, so the test then works in its own folder
        $applicationLog = function_exists('applicationLogDirectory');
        $createdFolders = array();
        $cwd = getcwd();
        if ($applicationLog) {
            $log = applicationLogDirectory($this->schema) . '/.ht_modify.log';
            $folders = array(dirname($log, 2), dirname($log));
        } else {
            $dir = sys_get_temp_dir() . '/saldi_sd831_mylog_' . getmypid();
            $log = $dir . '/temp/' . $this->schema . '/.ht_modify.log';
            $folders = array($dir, $dir . '/temp', dirname($log));
        }
        // A folder counts as the test's own only when this test made it
        foreach ($folders as $folder) {
            if (!is_dir($folder) && mkdir($folder, 0770)) {
                $createdFolders[] = $folder;
            }
        }
        // The logs db_select() and db_modify() write in the tenant folder; only those that were not there before are removed
        $logFiles = array();
        foreach (array('.ht_modify.log', '.ht_select.log', 'lasterror.txt', 'modifyfejl.txt', 'opdatfejl.txt', 'selectfejl.txt') as $name) {
            if (!file_exists(dirname($log) . '/' . $name)) {
                $logFiles[] = dirname($log) . '/' . $name;
            }
        }
        try {
            foreach (array('mysqli', 'mysql') as $dbType) {
                $GLOBALS['db_type'] = $dbType;
                if (!$applicationLog) {
                    chdir($dir);
                }
                // Only what this run writes is read, also when the log was there before
                clearstatcache(true, $log);
                $logStart = is_file($log) ? (int)filesize($log) : 0;
                $GLOBALS['db_skriv_id'] = 2;
                $this->observer->query('DELETE FROM varer');
                $this->observer->query("INSERT INTO varer (varenr, beholdning, beskrivelse, trademark) VALUES
                    ('kbsil1200', 1, 'Lower series', ''), ('kbæb4999\n', 1, 'Brugt', 'Stand 9'), ('KNæb4999\n', 0, 'Ny', '')");
                self::assertSame(10000, $this->runOn($this->caller), $dbType);
                $GLOBALS['db_skriv_id'] = 0;
                chdir($cwd);
                $written = $this->itemNumbers();

                clearstatcache(true, $log);
                self::assertTrue(is_file($log) && is_readable($log), "$dbType: the write log $log is readable");
                $inserts = array();
                foreach (preg_split('/;\n/', (string)file_get_contents($log, false, null, $logStart)) as $chunk) {
                    $statement = trim(preg_replace('/^--[^\n]*\n/m', '', $chunk));
                    if (stripos($statement, 'insert into varer') === 0) {
                        $inserts[] = $statement;
                    }
                }
                self::assertCount(2, $inserts, $dbType);
                self::assertStringContainsString("concat('kb', substring(t.varenr, 3,", $inserts[0], $dbType);
                self::assertStringContainsString("concat('kn', substring(t.varenr, 3,", $inserts[1], $dbType);
                foreach ($inserts as $statement) {
                    // Whole statements: no placeholders, and only ASCII, so no character set can change them
                    self::assertDoesNotMatchRegularExpression('/\$[0-9]|\?|[^\x00-\x7f]/', $statement, $dbType);
                }
                self::assertContains('kbæb5000', $written, $dbType);
                self::assertContains('knæb9999', $written, $dbType);

                // Back to the seeds, and the logged statements alone, run from a latin1 session, make the same items
                $this->observer->query("DELETE FROM varer WHERE varenr NOT IN ('kbsil1200', 'kbæb4999\n', 'KNæb4999\n')");
                $this->observer->set_charset('latin1');
                foreach ($inserts as $statement) {
                    self::assertTrue($this->observer->query($statement), $dbType);
                }
                $this->observer->set_charset('utf8mb4');
                self::assertSame($written, $this->itemNumbers(), $dbType);
            }
        } finally {
            $GLOBALS['db_skriv_id'] = 0;
            chdir($cwd);
            foreach ($logFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            // Folders the test made are removed only when empty, so anything someone else wrote there stays
            foreach (array_reverse($createdFolders) as $folder) {
                if (count(scandir($folder) ?: array('x')) === 2) {
                    rmdir($folder);
                }
            }
        }
    }

    /** @return string[] Every item number in varer, in binary order. */
    private function itemNumbers(): array
    {
        $numbers = array();
        $result = $this->observer->query('SELECT varenr FROM varer ORDER BY BINARY varenr');
        while ($row = $result->fetch_row()) {
            $numbers[] = $row[0];
        }
        self::assertCount(10003, $numbers);
        return $numbers;
    }

    /**
     * Codex round 15: another writer renames the last item between the read and the insert (here: a line feed added).
     * The copy must make nothing and report it, never a block under the wrong numbers.
     */
    public function testALastItemRenamedAfterTheReadMakesNothing(): void
    {
        foreach (array('mysqli', 'mysql') as $dbType) {
            $GLOBALS['db_type'] = $dbType;
            $GLOBALS['connection'] = $this->caller;
            $this->observer->query('DELETE FROM varer');
            $this->observer->query("INSERT INTO varer (varenr, beholdning, beskrivelse, trademark) VALUES ('kbab-4999', 1, 'Brugt', 'Stand 9')");
            $read = $this->observer->query('SELECT id, varenr, MD5(varenr) FROM varer')->fetch_row();
            $this->observer->query("UPDATE varer SET varenr = CONCAT(varenr, '\n') WHERE id = " . (int)$read[0]);

            $GLOBALS['commissionItemSeriesFailed'] = false;
            ob_start();
            $created = commissionItemSeriesCopy('kb', (int)$read[0], 4999, $read[1], $read[2], 9999);
            ob_end_clean();
            self::assertSame(0, $created, $dbType);
            self::assertTrue($GLOBALS['commissionItemSeriesFailed'], $dbType);
            self::assertSame('1', (string)$this->observer->query('SELECT COUNT(*) FROM varer')->fetch_row()[0], $dbType);

            // The next run reads the item as it is now and makes kbab-5000..9999
            self::assertSame(5000, $this->runOn($this->caller), $dbType);
            // Not the renamed last item itself: REGEXP's $ also matches before its line feed
            $row = $this->observer->query("SELECT MIN(varenr), MAX(varenr), COUNT(*) FROM varer WHERE varenr REGEXP '^kbab-[0-9]{4}$' AND id <> " . (int)$read[0])->fetch_row();
            self::assertSame(array('kbab-5000', 'kbab-9999', '5000'), array_map('strval', $row), $dbType);
        }
    }

    /**
     * Codex round 16: after the series is read, another connection (the item card) saves kbab-5250 and, in other letter
     * case, KBAB-5251, and commits. The copy must skip both and leave them as they are: one item per number.
     */
    public function testNumbersSavedByAnotherWriterAfterTheReadAreSkipped(): void
    {
        foreach (array('mysqli', 'mysql') as $dbType) {
            $GLOBALS['db_type'] = $dbType;
            $GLOBALS['connection'] = $this->caller;
            $this->observer->query('DELETE FROM varer');
            $this->observer->query("INSERT INTO varer (varenr, beholdning, beskrivelse, trademark) VALUES ('kbab-4999', 1, 'Brugt', 'Stand 9')");
            $read = $this->observer->query('SELECT id, varenr, MD5(varenr) FROM varer')->fetch_row();
            $this->observer->query("INSERT INTO varer (varenr, beholdning, beskrivelse) VALUES
                ('kbab-5250', 3, 'Saved on the item card'), ('KBAB-5251', 4, 'Saved in capitals')");

            $GLOBALS['commissionItemSeriesFailed'] = false;
            ob_start();
            $created = commissionItemSeriesCopy('kb', (int)$read[0], 4999, $read[1], $read[2], 9999);
            ob_end_clean();
            self::assertSame(4998, $created, $dbType);
            self::assertFalse($GLOBALS['commissionItemSeriesFailed'], $dbType);
            $row = $this->observer->query('SELECT COUNT(*), COUNT(DISTINCT LOWER(varenr)) FROM varer')->fetch_row();
            self::assertSame(array('5001', '5001'), array_map('strval', $row), $dbType);
            $kept = $this->observer->query("SELECT varenr, beholdning, beskrivelse FROM varer WHERE LOWER(varenr) IN ('kbab-5250', 'kbab-5251') ORDER BY BINARY varenr")->fetch_all();
            self::assertSame(array(array('KBAB-5251', '4.000', 'Saved in capitals'), array('kbab-5250', '3.000', 'Saved on the item card')), $kept, $dbType);
            self::assertSame(0, $this->runOn($this->caller), $dbType);
        }
    }

    public function testTheTransactionStateComesFromTheServer(): void
    {
        $expected = $this->isMariaDb() ? array('idle', 'open') : array('unknown', 'unknown');
        foreach (array('mysqli', 'mysql') as $dbType) {
            self::assertSame($expected[0], commissionItemSeriesTransactionState($this->caller, $dbType, 0), $dbType);
            $this->caller->query('START TRANSACTION');
            $this->caller->query("INSERT INTO edits VALUES ('caller')");
            self::assertSame($expected[1], commissionItemSeriesTransactionState($this->caller, $dbType, 0), $dbType);
            $this->caller->query('ROLLBACK');
            self::assertSame($expected[0], commissionItemSeriesTransactionState($this->caller, $dbType, 0), $dbType);
            self::assertSame('open', commissionItemSeriesTransactionState($this->caller, $dbType, 1), $dbType);
        }
    }

    /**
     * A refused insert (here a CHECK constraint, enforced by MySQL 8.0.16+ and MariaDB; a trigger would need SUPER under
     * binary logging; mysqli in strict mode throws it as an exception) is a failure: nothing is
     * created, and once the cause is gone the next run creates the whole block, once.
     */
    public function testARefusedInsertCreatesNothingAndTheRetryFinishesTheBlock(): void
    {
        if (!$this->enforcesCheckConstraints()) {
            self::markTestSkipped('the server does not enforce CHECK constraints (needs MySQL 8.0.16+ or MariaDB 10.2.1+): ' . $this->observer->server_info);
        }
        self::assertTrue($this->observer->query("ALTER TABLE varer ADD CONSTRAINT sd831_refuse CHECK (varenr <> 'kbsil5250')"));
        foreach (array(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT, MYSQLI_REPORT_OFF) as $report) {
            mysqli_report($report);
            self::assertSame(0, $this->runOn($this->caller), "report $report");
            self::assertTrue($GLOBALS['commissionItemSeriesFailed'], "report $report");
            self::assertSame(array(0, 2, 0), $this->observed(), "report $report");
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        self::assertTrue($this->observer->query('ALTER TABLE varer DROP CONSTRAINT sd831_refuse'));
        self::assertSame(10000, $this->runOn($this->caller));
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array(0, 10002, 0), $this->observed());
        self::assertSame(0, $this->runOn($this->caller));
    }
}
