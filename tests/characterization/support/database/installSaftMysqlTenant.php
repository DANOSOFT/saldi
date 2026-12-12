<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Run the production installer on the SAF-T test's UUID-owned MySQL database.
// 20261212 CDX/AST Exercise the installer on a separate MariaDB tenant.

require_once __DIR__ . '/../../../TestCredentials.php';
$db = $argv[1] ?? '';
$owner = $argv[2] ?? '';
if (!preg_match('/^t[a-f0-9]{22}_1$/D', $db) || !preg_match('/^[a-f0-9]{32}$/D', $owner)) {
    throw new RuntimeException('An owned test database is required');
}
$connection = new mysqli(getenv('SALDI_TEST_MYSQL_HOST'), getenv('SALDI_TEST_MYSQL_USER') ?: 'root', getenv('SALDI_TEST_MYSQL_PASS'), $db);
$connection->set_charset('utf8mb4');
$identity = $connection->query('SELECT owner FROM saft_test_owner')->fetch_assoc();
if (($identity['owner'] ?? '') !== $owner) {
    throw new RuntimeException('Test database ownership mismatch');
}
$db_type = 'mysqli';
$db_encode = 'UTF8';
$sqdb = '';
$db_id = $bruger_id = 0;
$fra_formular = null;
$regnskab = 'SAF-T test';
$s_id = '';
require __DIR__ . '/../../../../includes/version.php';

/** @return void The test owns CREATE/DROP and has already verified the UUID marker. */
function db_create($name)
{
    if ($name !== $GLOBALS['db']) {
        throw new RuntimeException('Installer attempted to switch databases');
    }
}
/** @return string Execute real installer SQL and propagate errors. */
function db_modify($sql, $source = '')
{
    $GLOBALS['connection']->query($sql);
    return "0\t";
}
/** @return mysqli_result|bool */
function db_select($sql, $source = '')
{
    return $GLOBALS['connection']->query($sql);
}
/** @return array<string,mixed>|null */
function db_fetch_array($result)
{
    return $result->fetch_assoc();
}
/** @return string */
function db_escape_string($value)
{
    return $GLOBALS['connection']->real_escape_string((string) $value);
}
/** @return void */
function transaktion($operation)
{
    $GLOBALS['connection']->query($operation);
}
require_once __DIR__ . '/../../../../includes/std_func.php';
require_once __DIR__ . '/../../../../includes/opretfunc.php';
opret_build_tenant('', '', '', $db, 'safttest', TestCredentials::password('saft_mysql'), true);
$connection->close();
