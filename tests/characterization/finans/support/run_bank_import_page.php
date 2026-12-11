<?php
// tests/characterization/finans/support/run_bank_import_page.php
//
// Child-process runner for finans/bankimport.php (a legacy page script that prints, includes connect/online at top level
// and cannot be included in the PHPUnit process). It posts the page the way the preview form does:
// 'show' = «Vis» (vis_data() writes <file>2 and prints the preview), 'import' = «Importér» (flyt_data() reads <file>2).
//
// argv: 1 = session id (seeded online row), 2 = show|import, 3 = kladde_id, 4 = bank file path, 5 = kontonr,
//       6 = 'vend' to tick «Vend» (optional), 7 = the splitter chosen in the form (optional; the preview's stays Semikolon),
//       8 = 'nodate' to choose no date column, or a JSON list of the posted column names (optional)
// stdout: the page output, then CHARTEST_PAGE_DONE.
//
// History:
// 20261130 CL/LH Created for BankImportFiscalYearTest.
// 20261210 CL/LH Includes the page by its __DIR__ path (include-paths guardrail).
// 20261210 CL/LH argv 8 may be a JSON list of column names, to post forged ones.

if ($argc < 6) {
    fwrite(STDERR, "usage: php run_bank_import_page.php <session_id> <show|import> <kladde_id> <file> <kontonr>\n");
    exit(2);
}
[, $sessionId, $mode, $kladdeId, $file, $kontonr] = $argv;
if ($mode !== 'show' && $mode !== 'import') {
    fwrite(STDERR, "mode must be show or import\n");
    exit(2);
}

error_reporting(E_ERROR | E_PARSE); // the legacy page is warning-noisy; keep child output usable

$_SERVER['REQUEST_URI'] = '/saldi/finans/bankimport.php';
$_SERVER['PHP_SELF'] = '/saldi/finans/bankimport.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_SERVER['REQUEST_METHOD'] = 'POST';

$_POST = [
    'kladde_id' => (string)(int)$kladdeId,
    'filnavn' => $file,
    'splitter' => ($argv[7] ?? '') !== '' ? $argv[7] : 'Semikolon',
    'previewSplitter' => 'Semikolon',
    'feltnavn' => ($argv[8] ?? '') === 'nodate' ? ['', 'beskrivelse', 'belob', '']
        : (str_starts_with($argv[8] ?? '', '[') ? json_decode($argv[8], true) : ['dato', 'beskrivelse', 'belob', '']),
    'feltantal' => '2',
    'kontonr' => $kontonr,
    'gebyrkonto' => '0',
    'bilag' => '1',
];
$_POST[$mode] = $mode === 'show' ? 'Vis' : 'Importer';
if (($argv[6] ?? '') === 'vend') {
    $_POST['vend'] = 'on';
}

ini_set('session.save_path', sys_get_temp_dir());
session_id($sessionId);

chdir(dirname(__DIR__, 4) . '/finans'); // the page uses ../includes/... relative includes

ob_start();
include __DIR__ . '/../../../../finans/bankimport.php';
fwrite(STDOUT, (string)ob_get_clean());
fwrite(STDOUT, "\nCHARTEST_PAGE_DONE\n");
