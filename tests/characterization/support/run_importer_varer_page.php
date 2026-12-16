<?php
// tests/characterization/support/run_importer_varer_page.php
//
// Child-process runner for the item import (systemdata/importer_varer.php): it posts the form the preview's
// Importer button sends, so the page reads the file and writes varer the way it does for a user.
//
// Like the other legacy pages, importer_varer.php starts a session and includes connect/online/std_func at top
// level, and the import ends in exit, so it runs as a child process with the session CharacterizationEnv seeded.
//
// argv: 1 = CSV file path
//       2 = session id (must match the seeded online row)
//       3 = column mapping, comma-separated field names ('-' for an unused column)
//       4 = filterOption (all_products, only_existing_product, only_unknown_products)
//       5 = tegnset (UTF-8 or ISO-8859-1)
//       6 = Varegruppe chosen in the preview (optional, '' = keep each item's group)
//       7 = optional: 'preview' posts the preview's Vis button instead of Importer
//       8 = optional: the installation's charset, e.g. "LATIN9", to run the page as on such an installation
//           (support/ConnectEncodingStream.php); without it the stack's own includes/connect.php decides.
//           The page then prints ISO-8859-1, as it declares (includes/online.php).
//
// Prints the page's HTML, then CHARTEST_PAGE_DONE; PHP warnings go to stderr. The test asserts on the database and on the page's text.
//
// History:
// 20261117 CL/LH Created for the campaign price import (Havemøbelland) and the Codex review of it.
//                Codex review 3: the Varegruppe of the preview as an optional sixth argument.
// 20261216 CL/MMR SST-1059 The preview (Vis) as an optional seventh argument and the installation's charset as an eighth.
if ($argc < 6) {
	fwrite(STDERR, "usage: php run_importer_varer_page.php <csv> <session_id> <mapping> <filterOption> <tegnset>\n");
	exit(2);
}
$mapping = explode(',', $argv[3]);
error_reporting(E_ALL); // to stderr, where the test checks that none comes from includes/itemImport.php
ini_set('display_errors', 'stderr');
ini_set('log_errors', '0');
$_SERVER['REQUEST_URI'] = '/saldi/systemdata/importer_varer.php';
$_SERVER['PHP_SELF'] = '/saldi/systemdata/importer_varer.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_SERVER['REQUEST_METHOD'] = 'POST';
$chartestPreview = ($argv[7] ?? '') === 'preview';
$chartestEncode = $argv[8] ?? '';
$_POST = array(
	'import' => 'Importer',
	'filnavn' => $argv[1],
	'splitter' => 'Semikolon',
	'feltnavn' => $mapping,
	'feltantal' => (string)(count($mapping) - 1),
	'tegnset' => $argv[5],
	'itemGroup' => $argv[6] ?? '',
	'filterOption' => $argv[4],
	'csvFile' => '',
);
if ($chartestPreview) {
	unset($_POST['import']);
	$_POST['submit'] = 'Vis'; // findtekst(1133), the preview's button
}
ini_set('session.save_path', sys_get_temp_dir());
session_id($argv[2]);
register_shutdown_function(function () {
	while (ob_get_level()) ob_end_flush();
	fwrite(STDOUT, "\nCHARTEST_PAGE_DONE\n");
});
chdir(dirname(__DIR__, 3) . '/systemdata'); // the page uses ../includes/... relative includes
if ($chartestEncode !== '') {
	require_once __DIR__ . '/ConnectEncodingStream.php';
	ConnectEncodingStream::register(dirname(__DIR__, 3) . '/includes/connect.php', $chartestEncode);
}
include 'importer_varer.php';
