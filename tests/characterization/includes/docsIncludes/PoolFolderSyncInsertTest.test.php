<?php
// 20261209 CL/MMR SST-930 (review) poolFolderSyncInsert() on PostgreSQL: added, conflict and a failed insert, also the same failure again within the minute.
//                 db_select() stops the request on that repeat; inside db_with_exceptions() it returns null, so poolFolderSync.php still answers with JSON.
// 20261211 CL/MMR SST-930 (review) poolFolderSyncAdded() on a UTF8 and a LATIN9 connection: a name outside US-ASCII inserted the way the sync inserts it (db_escape_string(), Windows-1252 on LATIN9, MB-135) is answered with the folder's UTF-8 name.

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PoolFolderSyncInsertTest extends TestCase
{
    private const POOL = __DIR__ . '/../../../../includes/docsIncludes/docPool.php';
    private const STD_FUNC = __DIR__ . '/../../../../includes/std_func.php';
    private const METADATA = __DIR__ . '/../../../../includes/docsIncludes/poolMetadata.php';

    private ?\PgSql\Connection $connection = null;
    private ?string $schema = null;
    private string $runtimeDir;
    private string $originalDirectory;
    private string|false $originalGroup;

    /** Private runtime storage for the query and modify logs, as DatabaseCompatibilityTest does. */
    protected function setUp(): void
    {
        $this->originalDirectory = getcwd();
        $this->originalGroup = getenv('SALDI_SHARED_FILE_GROUP');
        putenv('SALDI_SHARED_FILE_GROUP=' . posix_getgrgid(posix_getegid())['name']);
        $this->runtimeDir = sys_get_temp_dir() . '/saldi_poolsync_' . bin2hex(random_bytes(8));
        mkdir($this->runtimeDir, 0700);
        mkdir($this->runtimeDir . '/temp', 0700);
        chdir($this->runtimeDir);
    }

    protected function tearDown(): void
    {
        if ($this->connection !== null) {
            if ($this->schema !== null) {
                pg_query($this->connection, "DROP SCHEMA {$this->schema} CASCADE");
            }
            pg_close($this->connection);
        }
        chdir($this->originalDirectory);
        putenv($this->originalGroup === false ? 'SALDI_SHARED_FILE_GROUP' : 'SALDI_SHARED_FILE_GROUP=' . $this->originalGroup);
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->runtimeDir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($entries as $entry) {
            if ($entry->isDir()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }
        rmdir($this->runtimeDir);
    }

    /** Open a private schema with a pool_files table in the owned SQL fixture, and load the production query helpers. */
    private function postgres(string $clientEncoding = 'UTF8'): void
    {
        require_once __DIR__ . '/../../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $database = TestDatabase::sqlFixture(static::class)->name();
        $this->connection = TestDatabase::connect($database);
        // A LATIN9 company: the connection's client encoding, as db_connect() sets it from $db_encode
        pg_set_client_encoding($this->connection, $clientEncoding);
        $GLOBALS['connection'] = $this->connection;
        $GLOBALS['db_type'] = 'postgresql';
        $GLOBALS['db_encode'] = $clientEncoding;
        $GLOBALS['db'] = $database;
        $GLOBALS['sqdb'] = $database;
        $GLOBALS['db_skriv_id'] = 1;
        $GLOBALS['brugernavn'] = '';
        $GLOBALS['s_id'] = '';
        $GLOBALS['db_transaktion_depth'] = 0;
        $_SERVER['REQUEST_URI'] = '/tests';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        require_once __DIR__ . '/../../../../includes/db_query.php';
        require_once __DIR__ . '/../../../../includes/database/compatibility.php';
        mkdir($this->runtimeDir . '/temp/' . $database, 0700);
        $this->schema = 'poolsync_' . bin2hex(random_bytes(8));
        $this->sql("CREATE SCHEMA {$this->schema}");
        $this->sql("SET search_path TO {$this->schema}");
        $this->sql('CREATE TABLE pool_files (id serial PRIMARY KEY, filename varchar(255) NOT NULL UNIQUE, file_date varchar(30), amount varchar(30), manually_edited boolean NOT NULL DEFAULT false, captured timestamp NULL)');
        $this->liftFunctions(array('poolFolderSyncInsert', 'poolFolderSyncIsMysql'));
    }

    /** The lookup's own helpers: the noted names, ifset() from std_func.php and poolMetadataIsManual(); capture columns are there, the pool log is not needed. */
    private function liftLookup(): void
    {
        $this->liftFunctions(array('poolFolderSyncAdded', 'poolFolderSyncAddedNames', 'poolFolderSyncNoteAdded'));
        $this->liftFunctions(array('ifset'), self::STD_FUNC);
        $this->liftFunctions(array('poolMetadataIsManual'), self::METADATA);
        eval('function poolCaptureReady() { return true; } function docPoolLog($message) {}');
    }

    /** @return \PgSql\Result Result of fixture SQL, with errors left visible. */
    private function sql(string $query): \PgSql\Result
    {
        $result = pg_query($this->connection, $query);
        self::assertNotFalse($result);
        return $result;
    }

    /**
     * docPool.php runs code and includes half the page on load, so the named functions are lifted out of it by their braces.
     * @param string[] $names Function names in docPool.php.
     */
    private function liftFunctions(array $names, string $file = self::POOL): void
    {
        $tokens = token_get_all((string)file_get_contents($file));
        foreach ($names as $name) {
            $code = '';
            $depth = 0;
            $started = false;
            $count = count($tokens);
            for ($i = 0; $i < $count; $i++) {
                if (!$started) {
                    if (is_array($tokens[$i]) && $tokens[$i][0] === T_FUNCTION) {
                        $j = $i + 1;
                        while (is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                            $j++;
                        }
                        if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === $name) {
                            $started = true;
                        }
                    }
                    if (!$started) {
                        continue;
                    }
                }
                $text = is_array($tokens[$i]) ? $tokens[$i][1] : $tokens[$i];
                $code .= $text;
                if ($text === '{' || (is_array($tokens[$i]) && in_array($tokens[$i][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
                    $depth++;
                } elseif ($text === '}') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
            }
            self::assertTrue($started, "$name() is gone from " . basename($file));
            eval($code);
        }
    }

    public function testAddedConflictAndARepeatedFailureWithinTheMinuteReturnWithoutStopping(): void
    {
        $this->postgres();
        $tenant = $GLOBALS['db'];
        $insert = static function (string $filename): string {
            return "INSERT INTO pool_files (filename, file_date) VALUES ('" . db_escape_string($filename) . "', '2026-12-09 10:00:00') ON CONFLICT (filename) DO NOTHING";
        };
        // A trigger refuses one name, as a persistent insert error would
        $this->sql("CREATE FUNCTION sst930_refuse() RETURNS trigger AS \$\$ BEGIN IF NEW.filename = 'refused.pdf' THEN RAISE EXCEPTION 'sst930 test refuses %', NEW.filename; END IF; RETURN NEW; END \$\$ LANGUAGE plpgsql");
        $this->sql('CREATE TRIGGER sst930_refuse BEFORE INSERT ON pool_files FOR EACH ROW EXECUTE FUNCTION sst930_refuse()');
        $warnings = array();
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            if ($level === E_WARNING && str_contains($message, 'pg_query(): Query failed:')) {
                $warnings[] = $message;
                return true;
            }
            return false;
        });
        $previousLog = ini_set('error_log', $this->runtimeDir . '/php-error.log');
        ob_start();
        try {
            $added = poolFolderSyncInsert($insert('first.pdf'), $tenant);
            $conflict = poolFolderSyncInsert($insert('first.pdf'), $tenant);
            $failed = poolFolderSyncInsert($insert('refused.pdf'), $tenant);
            // db_select() stops the request when the first line of lasterror.txt is this error and this minute.
            // Its own writes put more text on that line, so the file is written here as the repeat would find it.
            while ((int)date('s') >= 58) {
                usleep(250000);
            }
            file_put_contents(
                $this->runtimeDir . "/temp/$tenant/lasterror.txt",
                strtok((string)pg_last_error($this->connection), "\n") . '_' . date('h:i') . "\n"
            );
            $failedAgain = poolFolderSyncInsert($insert('refused.pdf'), $tenant);
            $afterFailure = poolFolderSyncInsert($insert('second.pdf'), $tenant);
        } finally {
            $output = ob_get_clean();
            restore_error_handler();
            ini_set('error_log', (string)$previousLog);
        }
        self::assertTrue($added);
        self::assertFalse($conflict);
        self::assertNull($failed);
        self::assertNull($failedAgain);
        self::assertTrue($afterFailure);
        // No error box or alert in the JSON answer, and the flag is back as it was
        self::assertSame('', $output);
        self::assertFalse($GLOBALS['db_throw_errors']);
        self::assertCount(2, $warnings);
        $modifyLog = (string)@file_get_contents($this->runtimeDir . "/temp/$tenant/.ht_modify.log");
        self::assertSame(2, substr_count($modifyLog, 'sst930 test refuses refused.pdf'));
        self::assertSame(
            array('first.pdf', 'second.pdf'),
            pg_fetch_all_columns($this->sql('SELECT filename FROM pool_files ORDER BY filename'))
        );
    }

    /** @return array<string, array{string}> The company's connection encoding. */
    public static function clientEncodings(): array
    {
        return array('UTF8' => array('UTF8'), 'LATIN9' => array('LATIN9'));
    }

    #[DataProvider('clientEncodings')]
    public function testANameOutsideAsciiIsAnsweredWithTheFoldersNameOnEveryConnection(string $clientEncoding): void
    {
        $this->postgres($clientEncoding);
        $this->liftLookup();
        $tenant = $GLOBALS['db'];
        $nonAscii = "faktura_\u{00F8}.pdf";
        $insert = static function (string $filename): string {
            return "INSERT INTO pool_files (filename, file_date) VALUES ('" . db_escape_string($filename) . "', '2026-12-11 10:00:00') ON CONFLICT (filename) DO NOTHING";
        };
        // As the sync: insert through poolFolderSyncInsert() with the folder's UTF-8 name, and note it when the row was added
        foreach (array($nonAscii, 'plain.pdf', "l\u{00E6}st.pdf") as $name) {
            self::assertTrue(poolFolderSyncInsert($insert($name), $tenant));
            poolFolderSyncNoteAdded($name);
        }
        // One of them is read already (an amount), so it is not answered
        $this->sql("UPDATE pool_files SET amount = '10.00' WHERE filename LIKE 'l%st.pdf'");
        // On LATIN9 the row holds the Windows-1252 bytes db_escape_string() sent (MB-135); on UTF8 the UTF-8 bytes
        $stored = pg_fetch_result($this->sql("SELECT filename FROM pool_files WHERE filename LIKE 'faktura%'"), 0, 0);
        self::assertSame($clientEncoding === 'LATIN9' ? "faktura_\xF8.pdf" : $nonAscii, $stored);

        ob_start();
        $added = poolFolderSyncAdded();
        $output = ob_get_clean();

        self::assertSame(array($nonAscii, 'plain.pdf'), $added);
        self::assertSame('', $output);
    }
}
