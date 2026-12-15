<?php
// tests/characterization/includes/support/login_throttle_runner.php
//
// Child-process runner for LoginThrottleRaceTest: one failed login, login_throttle_fail('demo', 'ole', ''), as one request.
//
// argv: 1 = 'postgresql': on its own connection to the test database (argv 2) in the schema argv 3, through the real
//           includes/db_query.php, with application_name 'login_throttle_runner' so the test can see it wait.
//           'mysqli': against a stand-in for the database that records the statements and answers GET_LOCK() with 1.
// Prints one JSON object on the last line: the result, and for 'mysqli' the statements sent.
//
// History:
// 20261207 CL/LH Created (review #1199, ZaynSaul).

$root = dirname(__DIR__, 4);
$engine = $argv[1] ?? '';

if ($engine === 'mysqli') {
    $GLOBALS['db_type'] = 'mysqli';
    $GLOBALS['sqdb'] = 'saldi';
    $GLOBALS['throttleSql'] = [];
    function db_select($sql, $spor = '', $global = false) {
        $GLOBALS['throttleSql'][] = ($global ? 'master: ' : '') . $sql;
        return new ArrayIterator(stripos($sql, 'get_lock(') !== false ? [['ok' => '1']] : []);
    }
    function db_modify($sql, $spor = '', $global = false) {
        $GLOBALS['throttleSql'][] = ($global ? 'master: ' : '') . $sql;
        return "0\tquery accepted";
    }
    function db_fetch_array($result) {
        if (!$result instanceof ArrayIterator || !$result->valid()) {
            return false;
        }
        $row = $result->current();
        $result->next();
        return $row;
    }
    function db_escape_string($text) {
        return str_replace("'", "''", (string) $text);
    }
    require $root . '/includes/loginThrottle.php';
    $result = login_throttle_fail('demo', 'ole', '');
    echo json_encode(['result' => $result, 'sql' => $GLOBALS['throttleSql']]) . "\n";
    exit(0);
}

if ($engine !== 'postgresql' || $argc < 4) {
    fwrite(STDERR, "usage: php login_throttle_runner.php <postgresql <database> <schema> | mysqli>\n");
    exit(2);
}

require_once $root . '/tests/characterization/support/database/TestDatabase.php';
// db_query.php logs under temp/<db> of the working directory: a folder of this run's own.
$runtime = sys_get_temp_dir() . '/login_throttle_' . getmypid();
mkdir($runtime . '/temp', 0700, true);
chdir($runtime);
putenv('SALDI_SHARED_FILE_GROUP=' . posix_getgrgid(posix_getegid())['name']);

$connection = TestDatabase::connect($argv[2]);
pg_query($connection, "SET application_name = 'login_throttle_runner'");
pg_query($connection, 'SET search_path TO ' . pg_escape_identifier($connection, $argv[3]));
pg_query($connection, "SET statement_timeout = '20s'");
// The request runs connected to the master database, as index/login.php does before it opens the ledger.
$GLOBALS['connection'] = $connection;
$GLOBALS['db_type'] = 'postgresql';
$GLOBALS['db_encode'] = 'UTF8';
$GLOBALS['db'] = $GLOBALS['sqdb'] = $argv[2];
$GLOBALS['db_skriv_id'] = 1;
$GLOBALS['brugernavn'] = '';
$GLOBALS['s_id'] = '';
$GLOBALS['db_transaktion_depth'] = 0;
$_SERVER['REQUEST_URI'] = '/tests';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require_once $root . '/includes/db_query.php';
require_once $root . '/includes/loginThrottle.php';

$result = login_throttle_fail('demo', 'ole', '');
pg_close($connection);
shell_exec('rm -rf ' . escapeshellarg($runtime));
echo json_encode(['result' => $result]) . "\n";
