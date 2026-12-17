<?php
// tests/characterization/debitor/support/run_pos_user_switch_dialog.php
//
// Child-process runner for PosUserSwitchDialogTest (SST-1128, live).
// It loads the real skift_bruger() from debitor/pos_ordre.php (the page itself cannot be included in a test)
// with the database, text and style lookups stood in for.
// With "get" in the case it runs the page's real skift_bruger GET block with that query string (the dialog);
// with "post" it runs the page's real POST block for the dialog, with the password check answered by "passwordOk".
// The includes of connect.php and online.php in the switch are only recorded.
//
// argv: 1 = JSON case {"users": [...], "active": "...", "get": {...}} or {"active": "...", "post": {...}, "passwordOk": true|false}.
// Prints one JSON line: the dialog's options in order, its hidden fields, the target of the page's refresh,
// whether an alert was shown, the active user afterwards and the list of writes.
//
// History:
// 20261217 CL/MMR SST-1128: created (live twin of the master runner).

$case = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$brugernavn = $case['active'];
$s_id = 'mb162test';
$db = 'mb162test';
$ifs = '12px';
$sprog_id = 1;
// the real lookup helpers from includes/std_func.php, loaded once before the case is read
$stdFunc = __DIR__ . '/../../../../includes/std_func.php';
foreach (['function ifset(', 'function ifset_resolve_default(', 'function if_array('] as $helper) {
	eval(extractBlock($stdFunc, $helper));
}
$rows = array_map(fn($name) => ['brugernavn' => $name], if_array($case, 'users'));
$passwordOk = (bool)ifset($case, 'passwordOk', false);
$posNavigationQuery = '';
$writes = [];
$included = [];

/** @return string */
function db_select($qtxt, $spor) { return $qtxt; }
/**
 * The user list comes from the case, the user's id is always found, and the password check answers passwordOk.
 *
 * @return array<string, string>|false
 */
function db_fetch_array($query)
{
	global $rows, $passwordOk;
	if (strpos($query, 'select brugernavn from brugere') === 0) {
		return $rows ? array_shift($rows) : false;
	}
	if (strpos($query, ' and (kode = ') !== false) {
		return $passwordOk ? ['id' => '7'] : false;
	}
	return ['id' => '7'];
}
/** @return string */
function saldikrypt($id, $kode) { return 'krypt'; }
/** @return string */
function db_escape_string($text) { return str_replace("'", "''", $text); }
/** @return bool */
function db_modify($qtxt, $spor) { global $writes; $writes[] = $qtxt; return true; }
/** @return string */
function findtekst($id, $sprog_id) { return (string)$id; }
/** @return string */
function find_stil($a, $b, $c) { return ''; }
/** @return string */
function nav_popup_query($get, $post) { return ''; }

/**
 * Returns the source of the brace-delimited block that starts at $marker, braces counted on PHP tokens.
 *
 * @return string
 */
function extractBlock(string $file, string $marker): string
{
	$source = (string)file_get_contents($file);
	$start = strpos($source, $marker);
	if ($start === false) {
		fwrite(STDERR, "$marker not found in $file\n");
		exit(1);
	}
	$code = '';
	$depth = 0;
	$opened = false;
	foreach (array_slice(token_get_all('<?php ' . substr($source, $start)), 1) as $token) {
		$text = is_array($token) ? $token[1] : $token;
		$code .= $text;
		if ($text === '{' || (is_array($token) && in_array($token[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
			$depth++;
			$opened = true;
		} elseif ($text === '}') {
			$depth--;
			if ($opened && $depth === 0) {
				return $code;
			}
		}
	}
	fwrite(STDERR, "end of $marker not found in $file\n");
	exit(1);
}

/**
 * Prints the dialog's options (and the writes) as one JSON line.
 *
 * @return void
 */
function report(string $html): void
{
	global $writes, $brugernavn, $included;
	preg_match_all('/<option( selected)?>([^<]*)<\/option>/', $html, $matches, PREG_SET_ORDER);
	$options = array_map(fn($m) => ['name' => $m[2], 'selected' => $m[1] !== ''], $matches);
	preg_match_all('/<input type="hidden" name="([^"]*)" value="([^"]*)">/', $html, $matches, PREG_SET_ORDER);
	$hidden = [];
	foreach ($matches as $m) {
		$hidden[$m[1]] = $m[2];
	}
	$refresh = preg_match('/URL=([^"]*)"/', $html, $m) ? $m[1] : null;
	$alert = strpos($html, 'alert(') !== false;
	echo json_encode(['options' => $options, 'hidden' => $hidden, 'refresh' => $refresh, 'alert' => $alert,
		'user' => $brugernavn, 'included' => $included, 'writes' => $writes]) . "\n";
}

$page = __DIR__ . '/../../../../debitor/pos_ordre.php';
// the switch re-reads connect.php and online.php; here they are only recorded
eval(str_replace(
	["include(__DIR__ . '/../includes/connect.php');", "include(__DIR__ . '/../includes/online.php');"],
	["\$GLOBALS['included'][] = 'connect.php';", "\$GLOBALS['included'][] = 'online.php';"],
	extractBlock($page, 'function skift_bruger(')));
if (isset($case['get']) || isset($case['post'])) {
	eval(extractBlock($page, 'function posUserSwitchReturn('));
}

if (isset($case['post'])) {
	$_GET = [];
	$_POST = $case['post'];
	ob_start();
	// the POST block ends with exit, as the page does; the result is printed on shutdown
	register_shutdown_function(function () {
		report((string)ob_get_clean());
	});
	eval(extractBlock($page, "if (isset(\$_POST['ny_bruger'])) {"));
	exit;
}

if (isset($case['get'])) {
	$_GET = $case['get'];
	$_POST = [];
	ob_start();
	// the GET block ends with exit, as the page does; the result is printed on shutdown
	register_shutdown_function(function () { report((string)ob_get_clean()); });
	eval(extractBlock($page, "if (isset(\$_GET['skift_bruger'])) {"));
	exit;
}
fwrite(STDERR, "case needs get or post\n");
exit(1);
