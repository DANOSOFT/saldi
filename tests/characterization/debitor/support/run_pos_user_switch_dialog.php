<?php
// tests/characterization/debitor/support/run_pos_user_switch_dialog.php
//
// Child-process runner for PosUserSwitchDialogTest (MB-162).
// It loads the real skift_bruger() from debitor/pos_ordre.php (the page itself cannot be included in a test)
// with the database, text and style lookups stood in for, and shows the user-switch dialog once.
//
// argv: 1 = JSON case {"users": [...], "active": "...", "preselect": "..."}.
// Prints one JSON line: the dialog's options in order, each with its name and whether it is selected.
//
// History:
// 20261130 CL/MMR MB-162: created.

$case = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$brugernavn = $case['active'];
$s_id = 'mb162test';
$db = 'mb162test';
$ifs = '12px';
$sprog_id = 1;
$rows = array_map(fn($name) => ['brugernavn' => $name], $case['users']);

/** @return string */
function db_select($qtxt, $spor) { return 'users'; }
/** @return array<string, string>|false */
function db_fetch_array($query) { global $rows; return $rows ? array_shift($rows) : false; }
/** @return string */
function findtekst($id, $sprog_id) { return (string)$id; }
/** @return string */
function find_stil($a, $b, $c) { return ''; }
/** @return string */
function nav_popup_query($get, $post) { return ''; }

$source = (string)file_get_contents(__DIR__ . '/../../../../debitor/pos_ordre.php');
$start = strpos($source, 'function skift_bruger(');
$end = strpos($source, "\nfunction ", $start + 1);
if ($start === false || $end === false) {
	fwrite(STDERR, "skift_bruger() not found in debitor/pos_ordre.php\n");
	exit(1);
}
eval(substr($source, $start, $end - $start));

ob_start();
skift_bruger(null, null, 1, $case['preselect']);
$html = (string)ob_get_clean();
preg_match_all('/<option( selected)?>([^<]*)<\/option>/', $html, $matches, PREG_SET_ORDER);
$options = array_map(fn($m) => ['name' => $m[2], 'selected' => $m[1] !== ''], $matches);
echo json_encode(['options' => $options]) . "\n";
