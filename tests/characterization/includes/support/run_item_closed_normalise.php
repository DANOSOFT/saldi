<?php
// tests/characterization/includes/support/run_item_closed_normalise.php
//
// Child-process runner for the MB-222 step normaliseItemClosed() (ItemClosedNormaliseTest). Each run is one
// login: its own PostgreSQL session. db_select()/db_modify()/db_fetch_array() are thin pg_* wrappers, as in
// run_leveret_backfill.php. db_modify() fails like includes/db_query.php does in the update chain: it throws only
// inside db_with_exceptions(), and otherwise reports the query as accepted. The step is run the way
// includes/betweenUpdates.php runs it: the require and call are read from that file.
//
// argv: 1 = tenant database
//
// Prints one JSON object on the last line of stdout: ran (bool) or error.
//
// History:
// 20261214 CL/SS MB-222 Created.
// 20261215 CL/SS MB-222 db_modify() swallows a failure outside db_with_exceptions(), as in the update chain.

if ($argc < 2) {
    fwrite(STDERR, "usage: php run_item_closed_normalise.php <db>\n");
    exit(2);
}
error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$conn = pg_connect(sprintf(
    "host='%s' dbname='%s' user='%s' password='%s' connect_timeout=3",
    addslashes(getenv('SALDI_CHAR_PGHOST') ?: 'postgres'),
    addslashes($argv[1]),
    addslashes(getenv('SALDI_CHAR_PGUSER') ?: 'user'),
    addslashes(getenv('SALDI_CHAR_PGPASS') ?: '')
), PGSQL_CONNECT_FORCE_NEW);
if ($conn === false) {
    echo json_encode(['error' => "could not connect to $argv[1]"]) . "\n";
    exit(1);
}

function db_select($qtext, $spor) {
    $result = pg_query($GLOBALS['conn'], $qtext);
    if ($result === false) {
        throw new RuntimeException(pg_last_error($GLOBALS['conn']) . " -- $qtext");
    }
    return $result;
}

function db_fetch_array($result) {
    return pg_fetch_array($result);
}

function db_modify($qtext, $spor) {
    if (@pg_query($GLOBALS['conn'], $qtext) === false && !empty($GLOBALS['db_throw_errors'])) {
        throw new RuntimeException('Database write failed.');
    }
    return '0' . chr(9) . 'query accepted';
}

$repo = dirname(__DIR__, 4);
$out = [];
try {
    require_once "$repo/includes/opdat_func/databaseDialect.php";
    $source = (string)file_get_contents("$repo/includes/betweenUpdates.php");
    if (!preg_match('~require_once __DIR__ \. \'/opdat_func/normaliseItemClosed\.php\';\s*normaliseItemClosed\(\$db_type\);~', $source, $match)) {
        throw new RuntimeException('the MB-222 step is not in includes/betweenUpdates.php');
    }
    $db_type = 'postgresql';
    require_once "$repo/includes/opdat_func/normaliseItemClosed.php";
    $out['ran'] = normaliseItemClosed($db_type);
} catch (Throwable $e) {
    $out['error'] = get_class($e) . ': ' . $e->getMessage();
}
echo json_encode($out) . "\n";
