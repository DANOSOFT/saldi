<?php
// tests/characterization/support/run_kassekladde_save.php
//
// Child-process runner for the journal save (SST-906 review).
//
// finans/kassekladde.php is a legacy PAGE SCRIPT: it starts a session, includes
// connect/online/std_func at top level, prints HTML and saves through kontroller()
// and opdater(). It cannot be included inside the PHPUnit process, so this runner
// is executed as a separate `php` child: it fabricates the session (seeded in the
// online table by CharacterizationEnv), posts the form the browser would post and
// includes the page. The page's own dispatch then runs the save.
//
// argv: 1 = session id (must match the seeded online row)
//       2 = kladde_id (kladdeliste.id, fixture created by the test)
//       3 = JSON object with the POST fields (save, antal_ny, bila1, dato1, ...)
//
// Prints CHARTEST_SAVE_DONE on stdout if the include ran to completion.
// (Some page branches exit() before that - the test asserts on DB state.)

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_kassekladde_save.php <session_id> <kladde_id> <json post>\n");
    exit(2);
}
$sessionId = $argv[1];
$kladdeId = (int)$argv[2];
$post = json_decode((string)$argv[3], true);
if (!is_array($post)) {
    fwrite(STDERR, "post fields must be a JSON object\n");
    exit(2);
}

error_reporting(E_ERROR | E_PARSE); // the legacy page is warning-noisy; keep child output usable

$_SERVER['REQUEST_URI'] = '/saldi/finans/kassekladde.php';
$_SERVER['PHP_SELF'] = '/saldi/finans/kassekladde.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';

$_GET['kladde_id'] = (string)$kladdeId;
$post['kladde_id'] = (string)$kladdeId;
$_POST = $post;

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId); // the page's @session_start() picks this id up -> online row matches

chdir(dirname(__DIR__, 3) . '/finans');
ob_start();
include 'kassekladde.php';
ob_get_clean();
fwrite(STDOUT, "CHARTEST_SAVE_DONE\n");
