<?php
// 20261206 CDX/ASR Exercise the production creation controller and checked schema installer with failed DDL, without a real database.
// 20261206 CDX/ASR Isolate schema-failure fixtures from installation-specific ledger allowlists.

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
$mode=$argv[1];
$calls=[];
$connection=$sqdb='creation_fixture';
$db_type='postgresql';
$sqhost=$squser=$sqpass='';
$webservice=true;

/** @return mixed Record writes and reproduce the migration error branch's checked failure. */
function db_modify($sql, $source='') {
    $GLOBALS['calls'][]=[$GLOBALS['connection'],$sql];
    if ($GLOBALS['mode']==='failure' && str_starts_with($sql,'CREATE TABLE IF NOT EXISTS reinvoicing_config')) {
        db_checked_fail();
        return 'Fixture DDL failure';
    }
    return '0';
}
/** @return ArrayIterator Rows consumed by the master controller and an already-installed PBS schema. */
function db_select($sql, $source='') {
    if (str_contains($sql,'and dbhost=')) {
        return new ArrayIterator([['id'=>41]]);
    }
    if (str_contains($sql,'information_schema.columns')) {
        return new ArrayIterator(array_map(static fn($column)=>['column_name'=>$column],
            ['oprettet','bruger_id','brugernavn','gensendt_fra','resultat','resultat_ref','resultat_dato','resultat_bruger_id']));
    }
    return new ArrayIterator([]);
}
/** @return mixed Next fixture row. */
function db_fetch_array($result) {
    $row=$result->current();
    $result->next();
    return $row;
}
/** @return void Record connection ownership for each transaction boundary. */
function transaktion($operation) {
    $GLOBALS['calls'][]=[$GLOBALS['connection'],$operation];
}
/** @return void No resources in this double. */
function db_close($connection) {}
/** @return string The controller must return to the requested master. */
function db_connect($host,$user,$password,$database,$source='') { return $database; }
/** @return void No database switching beyond db_connect in this double. */
function db_select_database($connection,$database) {}
/** @return void The DDL is real; only the earlier large schema build is replaced. */
function opret_build_tenant($host,$user,$password,$database,$username,$adminPassword,$standard) {
    $GLOBALS['connection']=$database;
    transaktion('begin');
    reinvoicing_schema_install();
    transaktion('commit');
}
require_once __DIR__ . '/../../../includes/db_query.php';
require_once __DIR__ . '/../../../includes/opdat_func/reinvoicing.php';
require_once __DIR__ . '/../../../includes/opretfunc.php';
require_once __DIR__ . '/../../TestCredentials.php';
$GLOBALS['allowedLedgers']=false;
$result=create_regnskab('Fixture','admin',TestCredentials::password('tenant_failure'),'fixture@example.invalid',1000,1,true);
print json_encode(['result'=>$result,'connection'=>$connection,'calls'=>$calls],JSON_THROW_ON_ERROR);
