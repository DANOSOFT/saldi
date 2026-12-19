<?php
// --- tests/characterization/finans/support/run_saft_import_service.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Child-process runner to invoke SaftImportPlan, SaftImporter, or postingRules VAT check inside a Saldi session.
// 20261129 CL/LH Add render-bogfor, import-race, and import-db-error test modes for Fix Round 1 regression coverage.
// 20261129 CL/LH Add render-kassekladde and render-kassekladde-ompost modes for B2 HTML-escaping tests.
// 20261129 CL/LH Pass active session $regnaar to SaftImportPlan::build() and SaftImporter::import() for B3.
// 20261129 CL/LH Support optional base64-encoded username override in import mode for non-UTF-8 username regression test.
// 20261212 CDX/AST Include the page scripts by __DIR__ path (include-paths guardrail).

if ($argc < 4) {
    fwrite(STDERR, "Usage: php run_saft_import_service.php <plan|import|import-race|import-db-error|check-vat|render-bogfor> <session_id> <file_or_kladde_id>\n");
    exit(2);
}

$mode = (string) $argv[1];
$sessionId = (string) $argv[2];
$arg = (string) $argv[3];

error_reporting(E_ERROR | E_PARSE);

if ($mode === 'render-bogfor') {
    $kladdeId = (int) $arg;
    $_GET = array('kladde_id' => (string) $kladdeId, 'funktion' => 'bogfor');
    $_POST = array();
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/saldi/finans/bogfor.php?kladde_id=' . $kladdeId . '&funktion=bogfor';
    $_SERVER['PHP_SELF'] = '/saldi/finans/bogfor.php';
    $_SERVER['SCRIPT_NAME'] = '/saldi/finans/bogfor.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'saftbogfortest';

    ini_set('session.save_path', sys_get_temp_dir());
    session_id($sessionId);

    ob_start();
    chdir(dirname(__DIR__, 4) . '/finans');
    include __DIR__ . '/../../../../finans/bogfor.php';
    $html = (string) ob_get_clean();
    echo json_encode(array('html' => $html), JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($mode === 'render-kassekladde' || $mode === 'render-kassekladde-ompost') {
    $kladdeId = (int) $arg;
    $_GET = array('kladde_id' => (string) $kladdeId);
    $qs = 'kladde_id=' . $kladdeId;
    if ($mode === 'render-kassekladde-ompost') {
        $_GET['ompost'] = '1';
        $qs .= '&ompost=1';
    }
    $_POST = array();
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/saldi/finans/kassekladde.php?' . $qs;
    $_SERVER['PHP_SELF'] = '/saldi/finans/kassekladde.php';
    $_SERVER['SCRIPT_NAME'] = '/saldi/finans/kassekladde.php';
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'saftkassekladdetest';

    ini_set('session.save_path', sys_get_temp_dir());
    session_id($sessionId);

    ob_start();
    register_shutdown_function(static function (): void {
        $html = '';
        while (ob_get_level() > 0) {
            $html = (string) ob_get_clean() . $html;
        }
        echo json_encode(array('html' => $html), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    });
    chdir(dirname(__DIR__, 4) . '/finans');
    include __DIR__ . '/../../../../finans/kassekladde.php';
    exit(0);
}

$_SERVER['REQUEST_URI'] = '/saldi/finans/saftImport.php';
$_SERVER['PHP_SELF'] = '/saldi/finans/saftImport.php';
$_SERVER['SCRIPT_NAME'] = '/saldi/finans/saftImport.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'saftimporttest';
$_SERVER['REQUEST_METHOD'] = 'GET';

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);
@session_start();
$s_id = session_id();

$header = 'nix';
$bg = 'nix';
$permission_key = 'finans.kassekladde';

chdir(dirname(__DIR__, 4) . '/finans');
ob_start();
include(__DIR__ . '/../../../../includes/connect.php');
include(__DIR__ . '/../../../../includes/online.php');
include(__DIR__ . '/../../../../includes/std_func.php');
ob_end_clean();

require_once __DIR__ . '/../../../../includes/saftImport/SaftReader.php';
require_once __DIR__ . '/../../../../includes/saftImport/SaftImportPlan.php';
require_once __DIR__ . '/../../../../includes/saftImport/SaftImporter.php';

if ($mode === 'plan') {
    $planner = new SaftImportPlan();
    $plan = $planner->build($arg, null, (string) $db_encode, (string) $db_type, true, (int) ($regnaar ?? 0));
    // Strip large operations array so stdout JSON stays compact.
    $plan['accounts']['operations'] = array();
    $plan['customers']['operations'] = array();
    $plan['suppliers']['operations'] = array();
    echo json_encode($plan, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($mode === 'import') {
    $importer = new SaftImporter();
    $effectiveUser = (string) $brugernavn;
    if ($argc >= 5 && (string) $argv[4] !== '') {
        $decodedUser = base64_decode((string) $argv[4], true);
        if ($decodedUser !== false) {
            $effectiveUser = $decodedUser;
        }
    }
    $res = $importer->import($arg, $effectiveUser, (string) $db_encode, (string) $db_type, null, (int) ($regnaar ?? 0));
    $res['plan']['accounts']['operations'] = array();
    $res['plan']['customers']['operations'] = array();
    $res['plan']['suppliers']['operations'] = array();
    echo json_encode($res, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($mode === 'import-race') {
    $importer = new SaftImporter();
    $host = (string) ($sqhost ?? '127.0.0.1');
    $user = (string) ($squser ?? '');
    $pass = (string) ($sqpass ?? '');
    $dbName = (string) $db;
    $hook = static function () use ($host, $user, $pass, $dbName): void {
        $connStr = 'host=' . $host . ' dbname=' . $dbName . ' user=' . $user . ($pass !== '' ? ' password=' . $pass : '');
        $conn2 = pg_connect($connStr, PGSQL_CONNECT_FORCE_NEW);
        if (!$conn2) {
            throw new RuntimeException('Unable to open second connection for race test.');
        }
        $ok = pg_query(
            $conn2,
            "INSERT INTO transaktioner (kontonr, bilag, transdate, logdate, logtime, beskrivelse, debet, kredit, kladde_id, afd, ansat, projekt, valuta, valutakurs, ordre_id, moms)
             VALUES (1010, 99, '2026-01-05', '2026-01-05', '12:00', 'Concurrent posting', 100, 0, 0, 0, '0', '', 0, 100, 0, 0)"
        );
        pg_close($conn2);
        if (!$ok) {
            throw new RuntimeException('Failed to insert concurrent transaktioner row.');
        }
    };
    $res = $importer->import($arg, (string) $brugernavn, (string) $db_encode, (string) $db_type, $hook, (int) ($regnaar ?? 0));
    $res['plan']['accounts']['operations'] = array();
    $res['plan']['customers']['operations'] = array();
    $res['plan']['suppliers']['operations'] = array();
    echo json_encode($res, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($mode === 'import-db-error') {
    $GLOBALS['webservice'] = false;
    $importer = new SaftImporter();
    $res = $importer->import($arg, (string) $brugernavn, (string) $db_encode, (string) $db_type, null, (int) ($regnaar ?? 0));
    $res['plan']['accounts']['operations'] = array();
    $res['plan']['customers']['operations'] = array();
    $res['plan']['suppliers']['operations'] = array();
    $res['webservice_after'] = $GLOBALS['webservice'];
    echo json_encode($res, JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

if ($mode === 'check-vat') {
    include_once(__DIR__ . '/../../../../finans/bogfor_includes/postingRules.php');
    $kladdeId = (int) $arg;
    $q = db_select("SELECT * FROM kassekladde WHERE kladde_id = {$kladdeId} ORDER BY id", __FILE__ . ' linje ' . __LINE__);
    $lines = array();
    while ($row = db_fetch_array($q)) {
        $calc = postingLineAmounts($row, true);
        $lines[] = array(
            'id' => (int) $row['id'],
            'momsfri' => $calc['momsfri'],
            'd_amount' => (float) $calc['d_amount'],
            'd_moms' => (float) $calc['d_moms'],
            'k_amount' => (float) $calc['k_amount'],
            'k_moms' => (float) $calc['k_moms'],
        );
    }
    echo json_encode(array('lines' => $lines), JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

fwrite(STDERR, "Unknown mode: {$mode}\n");
exit(2);
