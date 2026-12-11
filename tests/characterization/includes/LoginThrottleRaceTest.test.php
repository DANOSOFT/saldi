<?php
// tests/characterization/includes/LoginThrottleRaceTest.test.php
//
// Failed logins that arrive at the same moment are each counted (review #1199, ZaynSaul). login_throttle_fail()
// (includes/loginThrottle.php) read a user's count, added one and wrote it back: two requests that both read before
// either wrote counted two failures as one, so a burst of guesses got well over five tries per pause, and two first
// failures each inserted a row for the user. It now counts under the named lock 'login_throttle' (db_lock() in
// includes/database/compatibility.php): pg_advisory_lock() on PostgreSQL, GET_LOCK() on MySQL/MariaDB.
//
// PostgreSQL: two real requests (support/login_throttle_runner.php) on their own connections to a private schema of the
// SQL fixture TestDatabase owns. The test holds the user's counter row (select ... for update) until both requests wait
// for a lock, then lets go. Without the named lock both have read the count by then and both write count + 1; with it the
// second reads only after the first has written. CI has no MySQL, so there the statements are scripted.
//
// History:
// 20261207 CL/LH Created.

use PHPUnit\Framework\TestCase;

final class LoginThrottleRaceTest extends TestCase
{
    private const RUNNER = __DIR__ . '/support/login_throttle_runner.php';

    /** @var \PgSql\Connection|null */
    private $observer = null;
    private string $schema = '';
    /** @var list<array{0: resource, 1: array<int, resource>}> */
    private array $children = [];

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../includes/loginThrottle.php';
    }

    protected function tearDown(): void
    {
        foreach ($this->children as [$process]) {
            proc_terminate($process);
        }
        if ($this->observer !== null) {
            pg_query($this->observer, 'ROLLBACK');
            if ($this->schema !== '') {
                pg_query($this->observer, 'DROP SCHEMA ' . $this->schema . ' CASCADE');
            }
            pg_close($this->observer);
        }
    }

    /** @return array{0: resource, 1: array<int, resource>} */
    private function start(array $args): array
    {
        $process = proc_open(array_merge([PHP_BINARY, self::RUNNER], $args), [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        return [$process, $pipes];
    }

    /** @return array<string, mixed> the runner's last line */
    private static function finish(array $child): array
    {
        [$process, $pipes] = $child;
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $err . $out);
        $lines = preg_split('/\n/', trim($out));
        $run = json_decode((string) end($lines), true);
        self::assertIsArray($run, $err . $out);
        return $run;
    }

    public function testTwoFailuresAtTheSameMomentAreBothCounted(): void
    {
        require_once __DIR__ . '/../support/database/TestDatabase.php';
        $reason = TestDatabase::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        $database = TestDatabase::sqlFixture(static::class)->name();
        $this->observer = TestDatabase::connect($database);
        $this->schema = 'throttle_' . bin2hex(random_bytes(8));
        pg_query($this->observer, 'CREATE SCHEMA ' . $this->schema);
        pg_query($this->observer, 'SET search_path TO ' . $this->schema);
        // The master database's settings table, as far as the counter uses it.
        pg_query($this->observer, 'CREATE TABLE settings (id serial PRIMARY KEY, var_name text, var_grp text, var_value text, var_description text)');
        // One failure counted a minute ago.
        $key = login_throttle_user_key('demo', 'ole');
        pg_query_params($this->observer, "INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ($1, 'login_throttle', '1|0|0', $2)", [$key, (string) (time() - 60)]);

        pg_query($this->observer, 'BEGIN');
        pg_query_params($this->observer, 'SELECT id FROM settings WHERE var_name = $1 FOR UPDATE', [$key]);
        $this->children[] = $this->start(['postgresql', $database, $this->schema]);
        $this->children[] = $this->start(['postgresql', $database, $this->schema]);
        // Both requests wait for a lock: the row (to write) or the named lock (to read).
        $waiting = 0;
        for ($i = 0; $i < 200 && $waiting < 2; $i++) {
            usleep(50000);
            // pg_stat_activity is read once per transaction unless the snapshot is cleared; the observer is in one.
            pg_query($this->observer, 'SELECT pg_stat_clear_snapshot()');
            $r = pg_fetch_assoc(pg_query($this->observer, "SELECT count(*) AS n FROM pg_stat_activity WHERE application_name = 'login_throttle_runner' AND wait_event_type = 'Lock'"));
            $waiting = (int) $r['n'];
        }
        self::assertSame(2, $waiting, 'the two requests did not both wait for a lock');
        pg_query($this->observer, 'COMMIT');

        $results = [self::finish($this->children[0]), self::finish($this->children[1])];
        $this->children = [];

        $rows = pg_fetch_all(pg_query_params($this->observer, "SELECT var_value FROM settings WHERE var_grp = 'login_throttle' AND var_name = $1", [$key])) ?: [];
        self::assertCount(1, $rows, 'the user has more than one counter row');
        self::assertStringStartsWith('3|', $rows[0]['var_value'], 'a failure at the same moment was not counted');
        $left = array_map(static fn($run) => $run['result']['remaining'], $results);
        sort($left);
        self::assertSame([LOGIN_THROTTLE_TRIES - 3, LOGIN_THROTTLE_TRIES - 2], $left, 'both requests answered the same number of tries left');
    }

    public function testOnMysqlTheCountIsReadAndWrittenUnderAGetLockOnTheMasterDatabase(): void
    {
        $run = self::finish($this->start(['mysqli']));

        $sql = $run['sql'];
        $lock = "master: SELECT GET_LOCK('" . 'saldi:' . md5('saldi:login_throttle') . "', 30) AS ok";
        $unlock = "master: SELECT RELEASE_LOCK('" . 'saldi:' . md5('saldi:login_throttle') . "')";
        $at = array_search($lock, $sql, true);
        self::assertNotFalse($at, 'no GET_LOCK before the count: ' . json_encode($sql));
        self::assertStringStartsWith("master: select id, var_value, var_description from settings where var_grp = 'login_throttle'", $sql[$at + 1]);
        self::assertStringStartsWith('master: insert into settings ', $sql[$at + 2]);
        self::assertSame($unlock, $sql[$at + 3]);
        self::assertCount($at + 4, $sql, 'statements after the lock was released');
        self::assertSame(LOGIN_THROTTLE_TRIES - 1, $run['result']['remaining']);
    }
}
