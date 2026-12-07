<?php
// 20261207 CDX/ASR Exercise master-owned billing settings across two private UUID databases, never an existing account.

require_once __DIR__ . '/../../characterization/support/database/TestDatabase.php';
require_once __DIR__ . '/../../../includes/std_func.php';
require_once __DIR__ . '/../../../includes/db_query.php';
require_once __DIR__ . '/../../../includes/billingNotice.php';
$_SERVER['REQUEST_URI'] = '/tests/includes/support/run_billing_notice_master.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

$master = TestDatabase::create('Billing notice private master', false);
$tenant = TestDatabase::create('Billing notice private tenant', false);
try {
    $connection = TestDatabase::connect($master->name());
    $tenantConnection = TestDatabase::connect($tenant->name());
    $GLOBALS['connection'] = $connection;
    $GLOBALS['global_connection'] = $connection;
    $GLOBALS['non_global_connection'] = $tenantConnection;
    $GLOBALS['db_type'] = 'postgresql';
    $GLOBALS['db'] = $tenant->name();
    $GLOBALS['sqdb'] = $master->name();
    $GLOBALS['db_encode'] = 'UTF8';
    $GLOBALS['webservice'] = true;
    $GLOBALS['db_transaktion_depth'] = 0;
    $GLOBALS['db_modify_fejl'] = false;
    $GLOBALS['bruger_id'] = 0;
    $GLOBALS['s_id'] = $tenant->sessionId();
    $GLOBALS['db_skriv_id'] = 0;
    foreach ([$connection, $tenantConnection] as $c) {
        TestDatabase::query($c, 'CREATE TABLE settings (id serial primary key, var_grp text, var_name text, var_value text, user_id integer)');
    }
    TestDatabase::query($connection, 'CREATE TABLE regnskab (id integer primary key, lukkes date, lukket text)');
    TestDatabase::query($connection, "INSERT INTO regnskab VALUES (21, '2026-12-20', ''), (22, NULL, '')");
    TestDatabase::query($tenantConnection, 'INSERT INTO settings (var_grp,var_name,var_value,user_id) VALUES ($1,$2,$3,0)',
        ['billing_notice', 'ledger_21', json_encode(['enabled' => true, 'customer' => '9999'])]);
    $apiPassword = bin2hex(random_bytes(24));
    foreach (['user' => 'master_api', 'pass' => $apiPassword, 'account' => 'master_billing', 'base' => 'https://billing.example.invalid/restapi/endpoints/v1'] as $name => $value) {
        TestDatabase::query($connection, 'INSERT INTO settings (var_grp,var_name,var_value,user_id) VALUES ($1,$2,$3,0)', ['internal_api', 'saldi_api_' . $name, $value]);
        TestDatabase::query($tenantConnection, 'INSERT INTO settings (var_grp,var_name,var_value,user_id) VALUES ($1,$2,$3,0)', ['internal_api', 'saldi_api_' . $name, 'tenant_override']);
    }
    $api = billing_notice_api_config();
    $masterApi = $api['user'] === 'master_api' && $api['pass'] === $apiPassword && $api['account'] === 'master_billing'
        && $api['base'] === 'https://billing.example.invalid/restapi/endpoints/v1';
    billing_notice_save(21, '1299', true);
    $enabled = billing_notice_config(21);
    $other = billing_notice_config(22);
    billing_notice_save(21, '1299', false);
    $disabled = billing_notice_config(21);
    $invalidRefused = false;
    try { billing_notice_save(21, '1299 OR 1=1', true); } catch (InvalidArgumentException $e) { $invalidRefused = true; }
    $missingRefused = false;
    try { billing_notice_save(99, '1300', true); } catch (InvalidArgumentException $e) { $missingRefused = true; }
    $count = pg_fetch_result(TestDatabase::query($connection, "SELECT count(*) FROM settings WHERE var_grp='billing_notice'"), 0, 0);
    $closing = pg_fetch_assoc(TestDatabase::query($connection, 'SELECT lukkes,lukket FROM regnskab WHERE id=21'));
    echo json_encode(compact('enabled', 'disabled', 'other', 'invalidRefused', 'missingRefused', 'count', 'closing', 'masterApi'));
} finally {
    if (isset($connection)) pg_close($connection);
    if (isset($tenantConnection)) pg_close($tenantConnection);
    $tenant->release();
    $master->release();
}
