<?php
// tests/characterization/includes/CommissionItemSeriesRetryTest.test.php
//
// SD-831: includes/commissionItemSeries.php creates the next block of kommission items (kb/kn + shop code + customer
// number) when the highest saved customer reaches the series' last item. Runs the real functions against temporary
// varer/adresser/settings tables in a test database.
//
// History:
// 20261130 CL/MMR SD-831 Created. Review round 5 on PR #1139: a failed batch rolls the whole series back, so the next run still finishes the block.
//                 Before, the inserted batches moved the series' last item past the customer, and the retry reported success with the block part-filled.
//                 Also covered: a failure inside a caller's transaction (savepoint), and a phone number used as account number creates nothing.
// 20261130 CL/MMR SD-831 Review round 6: a commit the database refuses (deferred constraint) is a failure, with no items counted or kept, and the retry finishes the block.
// 20261130 CL/MMR SD-831 Review round 7: inside a caller's open transaction nothing is created, and a second connection's run then creates each number once.
// 20261130 CL/MMR SD-831 Review round 11: a shop code with a hyphen, above lower plain-letter rows, still gets its block; the new numbers keep kb/kn in lower case.
// 20261130 CL/MMR SD-831 Review round 12: a last item with a line feed after its number, and a shop code with a multibyte letter, get exactly the next block.
// 20261130 CL/MMR SD-831 Review round 13: with the tenant's SQL write log on, the logged inserts are whole statements that make the same rows again.
// 20261130 CL/MMR SD-831 Review round 14: the logged statements are plain ASCII and make the same items from a session with another client encoding (LATIN9).
// 20261130 CL/MMR SD-831 Review round 15: a last item renamed after it was read makes the copy do nothing and fail, and the next run makes the right block.
// 20261130 CL/MMR SD-831 Review round 16: numbers another writer saves in the range after the read are skipped and kept as that writer saved them.
// 20261130 CL/MMR SD-831 Review round 18: outside webservice mode (the booking signup) a refused write is a failure that returns; the caller's flags are put back.
// 20261201 CL/MMR SD-831 Review round 20: several account numbers in one run give the same items whatever their order, at most one customer number's worth.
// 20261210 CL/MMR SD-831 Review round 27: the item numbers are sorted with COLLATE "C" (byte order), so the expected order holds whatever the test database's default collation is (CI's put kbab-5250 before KBAB-5251).
// 20261214 CL/MMR SD-831 Review round 29: with includes/applicationLog.php (live) the write log is read from this installation's temp/<db> (applicationLogDirectory()), older versions keep the working-directory folder, and only folders the test made are removed.
// 20261214 CL/MMR SD-831 Review round 30: the cleanup removes only the log files the run made in the tenant folder, and a folder only when the test made it and it is empty.
// 20261214 CL/MMR SD-831 Review round 33: an ordinary item that only looks like the series' next number (kb1235000) does not stop the fill.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

// Separate processes: other suites may already have stubbed db_select()/db_fetch_array() in this process.
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CommissionItemSeriesRetryTest extends TestCase
{
    /** @var PgSql\Connection|null */
    private $connection = null;

    protected function setUp(): void
    {
        $helper = __DIR__ . '/../support/database/TestDatabase.php';
        if (!is_file($helper)) {
            self::markTestSkipped('tests/characterization/support/database/TestDatabase.php is not available on this branch');
        }
        require_once $helper;
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $database = TestDatabase::sqlFixture(static::class)->name();
        $this->connection = TestDatabase::connect($database);
        $GLOBALS['connection'] = $this->connection;
        $GLOBALS['db_type'] = 'postgresql';
        $GLOBALS['db_encode'] = 'UTF8';
        $GLOBALS['db'] = $database;
        // 'develop' makes db_modify() print a failed statement instead of mailing it to the error address
        $GLOBALS['sqdb'] = 'develop';
        $GLOBALS['db_skriv_id'] = 0;
        $GLOBALS['brugernavn'] = '';
        $GLOBALS['s_id'] = '';
        $GLOBALS['db_transaktion_depth'] = 0;
        // As debitor/commissionItemSeries.php: a failed statement returns its error text instead of ending the request
        $GLOBALS['webservice'] = true;
        // db_query.php logs the request's address and path, which a CLI run does not have
        $_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/debitor/commissionItemSeries.php';
        $_SERVER['REMOTE_ADDR'] = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        require_once __DIR__ . '/../../../includes/db_query.php';
        require_once __DIR__ . '/../../../includes/commissionItemSeries.php';

        foreach (array('varer', 'adresser', 'settings') as $table) {
            pg_query($this->connection, "DROP TABLE IF EXISTS pg_temp.$table");
        }
        self::createTables($this->connection, 'TEMP TABLE');
    }

    /**
     * The tables the series reads, with both series ending at 4999 as a shop's series made in advance.
     *
     * @param PgSql\Connection $connection
     * @param string           $kind 'TEMP TABLE' (this connection only) or 'TABLE' (in the connection's search_path).
     */
    private static function createTables($connection, string $kind): void
    {
        // No unique index on varenr, as in a regnskab: only the code keeps the numbers unique
        pg_query($connection, "CREATE $kind settings (id SERIAL PRIMARY KEY, var_name TEXT, var_grp TEXT, var_value TEXT)");
        pg_query($connection, "INSERT INTO settings (var_name, var_grp, var_value) VALUES ('useCommission', 'items', 'on')");
        pg_query($connection, "CREATE $kind adresser (id SERIAL PRIMARY KEY, kontonr VARCHAR(15), art VARCHAR(2), firmanavn TEXT)");
        pg_query($connection, "CREATE $kind varer (id SERIAL PRIMARY KEY, varenr VARCHAR(25), beholdning NUMERIC(15,3),
            beskrivelse TEXT, salgspris NUMERIC(15,3), trademark TEXT, modtime TIMESTAMP DEFAULT now())");
        pg_query($connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris, trademark) VALUES
            ('kbsil4998', 1, 'Brugt kommission æøå', 0, 'Stand 7'),
            ('kbsil4999', 1, 'Brugt kommission æøå', 0, 'Stand 9'),
            ('knsil4999', 0, 'Ny kommission', 0, '')");
        pg_query($connection, "INSERT INTO adresser (kontonr, art, firmanavn) VALUES ('4999', 'D', 'Test A'), ('abc', 'D', 'Test B'), ('5000', 'K', 'Supplier')");
    }

    protected function tearDown(): void
    {
        if ($this->connection !== null) {
            pg_query($this->connection, 'ROLLBACK');
            foreach (array('varer', 'adresser', 'settings') as $table) {
                pg_query($this->connection, "DROP TABLE IF EXISTS pg_temp.$table");
            }
            pg_close($this->connection);
        }
    }

    /** @return array{count:int, max:int, dupes:int} The items of one series above 4999. */
    private function series(string $prefix): array
    {
        $q = pg_query($this->connection, "SELECT count(*) AS n, coalesce(max(substring(varenr from 6)::int), 4999) AS top
            FROM varer WHERE varenr ~ '^{$prefix}sil[0-9]+$' AND substring(varenr from 6)::int > 4999");
        $r = pg_fetch_assoc($q);
        $d = pg_fetch_assoc(pg_query($this->connection, "SELECT count(*) AS n FROM (SELECT lower(varenr) FROM varer
            WHERE varenr ~* '^k[bn]sil' GROUP BY 1 HAVING count(*) > 1) x"));
        return array('count' => (int)$r['n'], 'max' => (int)$r['top'], 'dupes' => (int)$d['n']);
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

    public function testTheLastItemGivesTheNextBlockForBothSeries(): void
    {
        self::assertSame(10000, $this->runForDebitors());
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kb'));
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
        // Copies of the last item, without its stand number and with no stock
        $r = pg_fetch_assoc(pg_query($this->connection, "SELECT beskrivelse, beholdning, trademark FROM varer WHERE varenr = 'kbsil5000'"));
        self::assertSame(array('beskrivelse' => 'Brugt kommission æøå', 'beholdning' => '0.000', 'trademark' => null), $r);
        self::assertSame(0, $this->runForDebitors());
    }

    /** Codex round 5: a batch fails after an earlier batch already holds the customer's number and the next one. */
    public function testAFailedBatchLeavesTheSeriesAsItWasAndTheRetryFinishesTheBlock(): void
    {
        pg_query($this->connection, "INSERT INTO adresser (kontonr, art, firmanavn) VALUES ('5000', 'D', 'Test C')");
        pg_query($this->connection, "ALTER TABLE varer ADD CONSTRAINT sd831_fail CHECK (varenr <> 'kbsil5250')");

        self::assertSame(0, $this->runForDebitors());
        self::assertTrue($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kb'));
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kn'));
        self::assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($this->connection));
        self::assertSame(0, (int)$GLOBALS['db_transaktion_depth']);

        pg_query($this->connection, 'ALTER TABLE varer DROP CONSTRAINT sd831_fail');
        self::assertSame(10000, $this->runForDebitors());
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kb'));
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
    }

    /** Codex round 6: every insert works, but the database refuses the commit (a deferred constraint trigger). */
    public function testACommitTheDatabaseRefusesIsAFailureAndTheRetryFinishesTheBlock(): void
    {
        pg_query($this->connection, "INSERT INTO adresser (kontonr, art, firmanavn) VALUES ('5000', 'D', 'Test C')");
        pg_query($this->connection, "CREATE FUNCTION pg_temp.sd831_refuse() RETURNS trigger LANGUAGE plpgsql AS
            \$\$ BEGIN IF NEW.varenr = 'kbsil5250' THEN RAISE EXCEPTION 'sd831 refused at commit'; END IF; RETURN NULL; END \$\$");
        pg_query($this->connection, 'CREATE CONSTRAINT TRIGGER sd831_refuse AFTER INSERT ON varer
            DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION pg_temp.sd831_refuse()');

        self::assertSame(0, $this->runForDebitors());
        self::assertTrue($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kb'));
        // The run stops at the refused series, so kn is not touched either
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kn'));
        self::assertSame(PGSQL_TRANSACTION_IDLE, pg_transaction_status($this->connection));

        pg_query($this->connection, 'DROP TRIGGER sd831_refuse ON varer');
        self::assertSame(10000, $this->runForDebitors());
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kb'));
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
    }

    /**
     * Codex round 7: inside a caller's open transaction the lock would end before the caller's commit, so nothing is
     * created there (transaktion() or a plain begin); the caller's transaction is left as it was and a later run
     * creates the block, after a commit and after a rollback alike.
     */
    public function testInsideACallersTransactionNothingIsCreated(): void
    {
        transaktion('begin');
        db_modify("insert into adresser (kontonr, art, firmanavn) values ('5000', 'D', 'Test C')", __FILE__ . ' linje ' . __LINE__);
        self::assertSame(0, commissionItemSeriesEnsure('5000'));
        self::assertSame(0, $this->runForDebitors());
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(PGSQL_TRANSACTION_INTRANS, pg_transaction_status($this->connection));
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kb'));
        transaktion('rollback');

        // A transaction begun without transaktion() counts too
        pg_query($this->connection, 'BEGIN');
        self::assertSame(0, $this->runForDebitors());
        pg_query($this->connection, 'COMMIT');
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kb'));

        self::assertSame(10000, $this->runForDebitors());
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kb'));
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
    }

    /**
     * Codex round 7, two connections on shared tables without a unique varenr: A runs inside its own open transaction
     * and waits; B runs meanwhile. Every number exists once after A commits, and once after A rolls back.
     */
    public function testARunInsideAnOpenTransactionCannotRaceASecondConnection(): void
    {
        $schema = 'sd831_' . bin2hex(random_bytes(6));
        $a = $this->connection;
        $b = TestDatabase::connect($GLOBALS['db']);
        try {
            foreach (array('varer', 'adresser', 'settings') as $table) {
                pg_query($a, "DROP TABLE IF EXISTS pg_temp.$table");
            }
            pg_query($a, "CREATE SCHEMA $schema");
            foreach (array($a, $b) as $connection) {
                pg_query($connection, "SET search_path TO $schema");
            }
            self::createTables($a, 'TABLE');

            foreach (array('COMMIT', 'ROLLBACK') as $end) {
                pg_query($a, "DELETE FROM varer WHERE substring(varenr from 6)::int > 4999");
                transaktion('begin');
                self::assertSame(0, $this->runForDebitors());
                // B is another request: its own connection, and transaktion()'s depth counter is per request
                $GLOBALS['connection'] = $b;
                $GLOBALS['db_transaktion_depth'] = 0;
                self::assertSame(10000, $this->runForDebitors(), "B while A is open ($end)");
                $GLOBALS['connection'] = $a;
                $GLOBALS['db_transaktion_depth'] = 1;
                transaktion(strtolower($end));
                self::assertSame(0, $this->runForDebitors(), "A again after $end");
                self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kb'));
                self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
            }
        } finally {
            $GLOBALS['connection'] = $a;
            $GLOBALS['db_transaktion_depth'] = 0;
            pg_query($a, 'ROLLBACK');
            pg_query($a, "DROP SCHEMA IF EXISTS $schema CASCADE");
            pg_close($b);
        }
    }

    /** Codex round 11: any three-character shop code the series accepts, e.g. «ab-», above lower plain-letter rows. */
    public function testAShopCodeWithAHyphenGetsItsBlock(): void
    {
        pg_query($this->connection, 'DELETE FROM varer');
        pg_query($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris, trademark) VALUES
            ('kbsil1200', 1, 'Lower series', 0, ''), ('knsil1200', 1, 'Lower series', 0, ''),
            ('kbab-4999', 1, 'Brugt æøå', 0, 'Stand 9'), ('KNab-4999', 0, 'Ny', 0, '')");
        self::assertSame(10000, $this->runForDebitors());
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        $q = pg_query($this->connection, "SELECT count(*) AS n, min(varenr) AS first, max(varenr) AS last, count(DISTINCT varenr) AS d
            FROM varer WHERE varenr LIKE 'kbab-%' AND varenr <> 'kbab-4999'");
        self::assertSame(array('n' => '5000', 'first' => 'kbab-5000', 'last' => 'kbab-9999', 'd' => '5000'), pg_fetch_assoc($q));
        $q = pg_query($this->connection, "SELECT count(*) AS n FROM varer WHERE varenr ~ '^knab-[0-9]+$'");
        self::assertSame('5000', pg_fetch_assoc($q)['n']);
        self::assertSame(0, $this->runForDebitors());
    }

    /**
     * Codex round 12: the series parser also accepts a line feed after the number ($ in PHP) and reads the shop code
     * byte by byte, so «æb» is a code. Exactly kb/kn + that code + 5000..9999 must be made, nothing else.
     */
    public function testTheNewNumbersUseTheShopCodeAsTheSeriesReadsIt(): void
    {
        foreach (array("ab-|4999\n" => 'ab-', 'æb|4999' => 'æb') as $seed => $code) {
            [$seedCode, $seedTail] = explode('|', $seed);
            pg_query($this->connection, 'DELETE FROM varer');
            $kb = 'kb' . $seedCode . $seedTail;
            $kn = 'KN' . $seedCode . $seedTail;
            pg_query_params($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris, trademark) VALUES
                ('kbsil1200', 1, 'Lower series', 0, ''), ($1, 1, 'Brugt', 0, 'Stand 9'), ($2, 0, 'Ny', 0, '')", array($kb, $kn));
            self::assertSame(10000, $this->runForDebitors(), $code);
            foreach (array('kb', 'kn') as $prefix) {
                $r = pg_fetch_assoc(pg_query_params($this->connection, "SELECT count(*) AS n, count(DISTINCT varenr) AS d,
                    min(substring(varenr from char_length($1) + 1)::int) AS first, max(substring(varenr from char_length($1) + 1)::int) AS last
                    FROM varer WHERE varenr LIKE $1 || '%' AND substring(varenr from char_length($1) + 1) ~ '^[0-9]+$'
                    AND varenr NOT IN ($2, $3)", array($prefix . $code, $kb, $kn)));
                self::assertSame(array('n' => '5000', 'd' => '5000', 'first' => '5000', 'last' => '9999'), $r, "$code $prefix");
            }
            // Nothing else was made (e.g. 45000-49999 from a code read with the line feed), and the seeds are as they were
            self::assertSame('10003', pg_fetch_assoc(pg_query($this->connection, 'SELECT count(*) AS n FROM varer'))['n'], $code);
            self::assertSame('2', pg_fetch_assoc(pg_query_params($this->connection, 'SELECT count(*) AS n FROM varer WHERE varenr IN ($1, $2)', array($kb, $kn)))['n'], $code);
            self::assertSame(0, $this->runForDebitors(), $code);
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
            $log = applicationLogDirectory((string)$GLOBALS['db']) . '/.ht_modify.log';
            $folders = array(dirname($log, 2), dirname($log));
        } else {
            $dir = sys_get_temp_dir() . '/saldi_sd831_log_' . getmypid();
            $log = $dir . '/temp/' . $GLOBALS['db'] . '/.ht_modify.log';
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
        if (!$applicationLog) {
            chdir($dir);
        }
        // Only what this test writes is read, also when the log was there before
        clearstatcache(true, $log);
        $logStart = is_file($log) ? (int)filesize($log) : 0;
        try {
            $GLOBALS['db_skriv_id'] = 2;
            $seeds = array('kbsil1200', "kbæb4999\n", "KNæb4999\n");
            pg_query($this->connection, 'DELETE FROM varer');
            pg_query_params($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris, trademark) VALUES
                ($1, 1, 'Lower series', 0, ''), ($2, 1, 'Brugt', 0, 'Stand 9'), ($3, 0, 'Ny', 0, '')", $seeds);
            self::assertSame(10000, $this->runForDebitors());
            $written = $this->itemNumbers();

            clearstatcache(true, $log);
            self::assertTrue(is_file($log) && is_readable($log), "the write log $log is readable");
            $inserts = array();
            foreach (preg_split('/;\n/', (string)file_get_contents($log, false, null, $logStart)) as $chunk) {
                $statement = trim(preg_replace('/^--[^\n]*\n/m', '', $chunk));
                if (stripos($statement, 'insert into varer') === 0) {
                    $inserts[] = $statement;
                }
            }
            self::assertCount(2, $inserts);
            self::assertStringContainsString("concat('kb', substring(t.varenr, 3,", $inserts[0]);
            self::assertStringContainsString("concat('kn', substring(t.varenr, 3,", $inserts[1]);
            foreach ($inserts as $statement) {
                // Whole statements: no placeholders, and only ASCII, so no client encoding can change them
                self::assertDoesNotMatchRegularExpression('/\$[0-9]|\?|[^\x00-\x7f]/', $statement);
            }
            self::assertContains("kbæb5000", $written);
            self::assertContains("knæb9999", $written);

            // Back to the seeds, and the logged statements alone, run from a LATIN9 session, make the same items
            pg_query_params($this->connection, 'DELETE FROM varer WHERE varenr NOT IN ($1, $2, $3)', $seeds);
            pg_query($this->connection, "SET client_encoding TO 'LATIN9'");
            foreach ($inserts as $statement) {
                self::assertNotFalse(pg_query($this->connection, $statement));
            }
            pg_query($this->connection, "SET client_encoding TO 'UTF8'");
            self::assertSame($written, $this->itemNumbers());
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

    /** @return string[] Every item number in varer, sorted. */
    private function itemNumbers(): array
    {
        $numbers = pg_fetch_all_columns(pg_query($this->connection, 'SELECT varenr FROM varer ORDER BY varenr COLLATE "C"'));
        self::assertCount(10003, $numbers);
        return $numbers;
    }

    /**
     * Codex round 15: another writer renames the last item between the read and the insert (here: a line feed added,
     * or the hyphen removed). The copy must make nothing and report it, never a block under the wrong numbers.
     */
    public function testALastItemRenamedAfterTheReadMakesNothing(): void
    {
        foreach (array("kbab-4999\n" => 'kbab-5000', 'kbab4999' => null) as $renamed => $firstAfter) {
            pg_query($this->connection, 'DELETE FROM varer');
            pg_query($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris, trademark) VALUES
                ('kbab-4999', 1, 'Brugt', 0, 'Stand 9')");
            $read = pg_fetch_assoc(pg_query($this->connection, "SELECT id, varenr, md5(varenr) AS fingerprint FROM varer"));
            pg_query_params($this->connection, 'UPDATE varer SET varenr = $1 WHERE id = $2', array($renamed, $read['id']));

            $GLOBALS['commissionItemSeriesFailed'] = false;
            ob_start();
            $created = commissionItemSeriesCopy('kb', (int)$read['id'], 4999, $read['varenr'], $read['fingerprint'], 9999);
            ob_end_clean();
            self::assertSame(0, $created, $renamed);
            self::assertTrue($GLOBALS['commissionItemSeriesFailed'], $renamed);
            self::assertSame('1', pg_fetch_assoc(pg_query($this->connection, 'SELECT count(*) AS n FROM varer'))['n'], $renamed);

            // The next run reads the item as it is now
            $created = $this->runForDebitors();
            if ($firstAfter === null) {
                // «ab4» has a digit, so kbab4999 is not a series item any more: nothing is made
                self::assertSame(0, $created, $renamed);
            } else {
                self::assertSame(5000, $created, $renamed);
                $r = pg_fetch_assoc(pg_query($this->connection, "SELECT min(varenr) AS first, max(varenr) AS last, count(*) AS n FROM varer WHERE varenr ~ '^kbab-[0-9]{4}$'"));
                self::assertSame(array('first' => $firstAfter, 'last' => 'kbab-9999', 'n' => '5000'), $r, $renamed);
            }
        }
    }

    /**
     * Codex round 16: after the series is read, another writer (the item card) saves kbab-5250 and, in other letter
     * case, KBAB-5251. The copy must skip both and leave them as they are: one item per number, case-insensitively.
     */
    public function testNumbersSavedByAnotherWriterAfterTheReadAreSkipped(): void
    {
        pg_query($this->connection, 'DELETE FROM varer');
        pg_query($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris, trademark) VALUES
            ('kbab-4999', 1, 'Brugt', 0, 'Stand 9')");
        $read = pg_fetch_assoc(pg_query($this->connection, "SELECT id, varenr, md5(varenr) AS fingerprint FROM varer"));
        // The other writer's items, committed before the copy runs (the temporary tables belong to this connection, so
        // they are written here; the copy's read of the series is the one above)
        pg_query($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris) VALUES
            ('kbab-5250', 3, 'Saved on the item card', 10), ('KBAB-5251', 4, 'Saved in capitals', 11)");

        $GLOBALS['commissionItemSeriesFailed'] = false;
        ob_start();
        $created = commissionItemSeriesCopy('kb', (int)$read['id'], 4999, $read['varenr'], $read['fingerprint'], 9999);
        ob_end_clean();
        self::assertSame(4998, $created);
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        $r = pg_fetch_assoc(pg_query($this->connection, "SELECT count(*) AS n, count(DISTINCT lower(varenr)) AS d FROM varer"));
        self::assertSame(array('n' => '5001', 'd' => '5001'), $r);
        $kept = pg_fetch_all(pg_query($this->connection, "SELECT varenr, beholdning, beskrivelse FROM varer WHERE lower(varenr) IN ('kbab-5250', 'kbab-5251') ORDER BY varenr COLLATE \"C\""));
        self::assertSame(array(
            array('varenr' => 'KBAB-5251', 'beholdning' => '4.000', 'beskrivelse' => 'Saved in capitals'),
            array('varenr' => 'kbab-5250', 'beholdning' => '3.000', 'beskrivelse' => 'Saved on the item card'),
        ), $kept);
        $r = pg_fetch_assoc(pg_query($this->connection, "SELECT min(varenr COLLATE \"C\") AS first, max(varenr COLLATE \"C\") AS last FROM varer WHERE varenr ~ '^kbab-[0-9]{4}$' AND varenr <> 'kbab-4999'"));
        self::assertSame(array('first' => 'kbab-5000', 'last' => 'kbab-9999'), $r);
        self::assertSame(0, $this->runForDebitors());
    }

    /**
     * Codex round 18: the booking signup runs without $webservice, where a refused db_modify() shows the error box and
     * ends the request. The series must turn that into a failure that returns, and put the caller's flags back.
     */
    public function testARefusedWriteOutsideWebserviceModeReturnsAFailure(): void
    {
        pg_query($this->connection, "ALTER TABLE varer ADD CONSTRAINT sd831_fail CHECK (varenr <> 'kbsil5250') NOT VALID");
        $GLOBALS['webservice'] = false;
        $GLOBALS['db_modify_fejl'] = null;
        ob_start();
        $created = commissionItemSeriesEnsure('4999');
        ob_end_clean();
        self::assertSame(0, $created);
        self::assertTrue($GLOBALS['commissionItemSeriesFailed']);
        self::assertFalse($GLOBALS['webservice']);
        self::assertNull($GLOBALS['db_modify_fejl']);
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kb'));

        // Once the cause is gone, the next run (e.g. the same signup again) makes the block
        pg_query($this->connection, 'ALTER TABLE varer DROP CONSTRAINT sd831_fail');
        ob_start();
        $created = commissionItemSeriesEnsure('4999');
        ob_end_clean();
        self::assertSame(10000, $created);
        self::assertFalse($GLOBALS['webservice']);
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
    }

    /**
     * Codex round 20: the booking signup passes every saved debitor with the email (here 4999, 16999 and 26999). One run
     * uses, per series, the highest number within reach of the series as it was: 4999 -> 5000-9999, in any order.
     */
    public function testSeveralAccountsInOneRunGiveTheSameItemsInAnyOrder(): void
    {
        $results = array();
        foreach (array(array(4999, 16999, 26999), array(26999, 16999, 4999), array('26999', '4999', '16999')) as $accountNos) {
            pg_query($this->connection, "DELETE FROM varer WHERE varenr <> 'kbsil4998' AND varenr <> 'kbsil4999' AND varenr <> 'knsil4999'");
            ob_start();
            $created = commissionItemSeriesEnsureForAccounts($accountNos);
            ob_end_clean();
            $results[] = array($created, $this->series('kb'), $this->series('kn'));
        }
        $expected = array(10000, array('count' => 5000, 'max' => 9999, 'dupes' => 0), array('count' => 5000, 'max' => 9999, 'dupes' => 0));
        self::assertSame(array($expected, $expected, $expected), $results);

        // Numbers that are all out of reach (or not numbers) make nothing
        pg_query($this->connection, "DELETE FROM varer WHERE varenr <> 'kbsil4998' AND varenr <> 'kbsil4999' AND varenr <> 'knsil4999'");
        ob_start();
        $created = commissionItemSeriesEnsureForAccounts(array(16999, 26999, 'abc', '', null));
        ob_end_clean();
        self::assertSame(0, $created);
        self::assertSame(array('count' => 0, 'max' => 4999, 'dupes' => 0), $this->series('kb'));
    }

    /** Review round 33: an ordinary item that matches kb___5000 (kb + 123 + 5000) is not the series' next item. */
    public function testAnOrdinaryItemLikeTheNextNumberDoesNotStopTheFill(): void
    {
        pg_query($this->connection, "INSERT INTO varer (varenr, beholdning, beskrivelse, salgspris) VALUES
            ('kb1235000', 3, 'Ordinary item', 10), ('KN1235000', 3, 'Ordinary item', 10)");
        self::assertSame(10000, $this->runForDebitors());
        self::assertFalse($GLOBALS['commissionItemSeriesFailed']);
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kb'));
        self::assertSame(array('count' => 5000, 'max' => 9999, 'dupes' => 0), $this->series('kn'));
        // The ordinary items are left as they were; a genuine next item stops the next run
        $r = pg_fetch_assoc(pg_query($this->connection, "SELECT count(*) AS n FROM varer WHERE varenr IN ('kb1235000', 'KN1235000') AND beholdning = 3"));
        self::assertSame('2', $r['n']);
        self::assertSame(0, $this->runForDebitors());
    }

    /** A phone or CVR number saved as account number neither floods varer nor blocks the real customers' block. */
    public function testANumberFarPastTheSeriesIsPassedOver(): void
    {
        pg_query($this->connection, "INSERT INTO adresser (kontonr, art, firmanavn) VALUES ('12345678', 'D', 'Test D')");
        self::assertSame(10000, $this->runForDebitors());
        self::assertSame(9999, $this->series('kb')['max']);
        self::assertSame(0, $this->runForDebitors());

        ob_start();
        $created = commissionItemSeriesEnsure('12345678');
        ob_end_clean();
        self::assertSame(0, $created);
        self::assertSame(9999, $this->series('kn')['max']);
    }
}
