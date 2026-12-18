<?php
// tests/characterization/support/run_pos_item_scan.php
//
// Child-process runner for the POS screen's entry line: varescan() in
// debitor/func/pos_ordre_itemscan.php, which debitor/pos_ordre.php calls each
// time it draws an open POS order. varescan() looks up what was scanned
// (an item, a variant or a Mit salg label), decides which field gets the focus
// (antal_ny, pris_ny, rabat_ny ...) and draws the entry line with that field.
//
// pos_ordre.php itself needs a till login and draws the whole till, so the
// runner loads what varescan() calls the way pos_ordre.php does
// (includes/ordrefunc.php, pos_ordre_includes/helperMethods/helperFunc.php,
// frontpage/itemTxt.php and showPosLines/showPosLinesFunc.php) and stands in
// only for pos_ordre.php's own find_stil() (a button style), kundedisplay()
// (the customer display) and find_saldo() (a debtor's credit, not used for a
// cash sale). It runs in a scratch directory with ../temp/<db>/ and
// ../importfiler, as run_pos_order_lines.php does.
//
// argv: 1 = tenant database
//       2 = order id
//       3 = JSON: {"fokus": ..., "varenr_ny": ..., "antal_ny": ..., "pris_ny": ...,
//                  "beskrivelse_ny": ..., "rabat_ny": ..., "post": {...}}
//           fokus and the *_ny values are what pos_ordre.php hands varescan()
//           after it has read the form; post is the form ($_POST) itself.
//
// Prints one JSON line on stdout:
//   fokus      - the field the screen puts the focus on
//   fields     - name => value of every input on the entry line, in page order
//                (for a name that occurs twice, the last one: what PHP reads)
//   returned   - what varescan() returned: varenr, price and status
//
// History:
// 20261218 CL/MMR Created for PosZeroPriceLabelDiscountTest (SST-886).

/**
 * Injected by ../../../includes/connect.php, included below:
 * @var string $sqhost
 * @var string $squser
 * @var string $sqpass
 */

if ($argc < 4) {
    fwrite(STDERR, "usage: php run_pos_item_scan.php <tenant_db> <order id> <json>\n");
    exit(2);
}
$tenantDb = $argv[1];
$chartestOrderId = (int) $argv[2];
$chartestInput = json_decode($argv[3], true);
if (!is_array($chartestInput)) {
    fwrite(STDERR, "argument 3 must be a JSON object\n");
    exit(2);
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/saldi/debitor/pos_ordre.php?id=' . $chartestOrderId;
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'chartest';
$_POST = $chartestInput['post'] ?? [];

$chartestScratch = sys_get_temp_dir() . '/chartest_scan_' . getmypid();
mkdir($chartestScratch . '/page', 0700, true);
mkdir($chartestScratch . '/temp/' . $tenantDb, 0700, true);
symlink(dirname(__DIR__, 3) . '/importfiler', $chartestScratch . '/importfiler');
chdir($chartestScratch . '/page');

include_once __DIR__ . '/../../../includes/db_query.php';
include_once __DIR__ . '/../../../includes/connect.php';
include_once __DIR__ . '/../../../includes/std_func.php';
include_once __DIR__ . '/../../../includes/ordrefunc.php';
include_once __DIR__ . '/../../../debitor/pos_ordre_includes/helperMethods/helperFunc.php';
include_once __DIR__ . '/../../../debitor/pos_ordre_includes/frontpage/itemTxt.php';
include_once __DIR__ . '/../../../debitor/pos_ordre_includes/showPosLines/showPosLinesFunc.php';
include_once __DIR__ . '/../../../debitor/func/pos_ordre_itemscan.php';

/** Stands in for pos_ordre.php's find_stil(): the style of a button. */
function find_stil($type, $nr, $fs)
{
    return '';
}

/** Stands in for pos_ordre.php's kundedisplay(): no customer display in the test. */
function kundedisplay($beskrivelse, $pris, $ryd)
{
}

/** Stands in for pos_ordre.php's find_saldo(): only called for a debtor on credit. */
function find_saldo($konto_id, $sum, $moms)
{
    return 'Kontant;0;0';
}

$connection = db_connect($sqhost, $squser, $sqpass, $tenantDb, __FILE__ . " linje " . __LINE__);
if (!$connection || !db_select_database($connection, $tenantDb)) {
    fwrite(STDERR, "could not connect to $tenantDb\n");
    exit(1);
}
$db = $tenantDb;
$r = db_fetch_array(db_select("SELECT max(kodenr) AS regnaar FROM grupper WHERE art = 'RA'", __FILE__ . " linje " . __LINE__));
$regnaar = (int) $r['regnaar'];
// The globals pos_ordre.php has set when it draws the entry line
$bgcolor = '#ffffff';
$bgcolor5 = '#eeeeee';
$baseCurrency = 'DKK';
$brugernavn = 'chartest';
$kasse = 1;
$afd = 0;
$sprog_id = 1;
$ifs = '12px';
$lagerantal = 1;
$lagernr = $lagernavn = [];
$vis_saet = '';
$tracelog = NULL;
$credit_type = '';
$difkto = 0;
$kundedisplay = '';
$afslut = NULL;
$fokus = (string) ($chartestInput['fokus'] ?? 'varenr_ny');
// varescan() declares $varenr_ny global as well, so pos_ordre.php's global is what it reads
$varenr_ny = (string) ($chartestInput['varenr_ny'] ?? '');
$r = db_fetch_array(db_select("SELECT momssats FROM ordrer WHERE id = $chartestOrderId", __FILE__ . " linje " . __LINE__));

ob_start();
$chartestReturned = varescan(
    $chartestOrderId,
    $r['momssats'],
    $varenr_ny,
    $chartestInput['antal_ny'] ?? '',
    $chartestInput['pris_ny'] ?? '',
    $chartestInput['beskrivelse_ny'] ?? '',
    $chartestInput['rabat_ny'] ?? '',
    0
);
$chartestHtml = ob_get_clean();
if (getenv('SALDI_CHAR_DEBUG')) {
    fwrite(STDERR, $chartestHtml . "\n");
}

$chartestFields = [];
if (preg_match_all('/<input\b[^>]*>/i', $chartestHtml, $chartestInputs)) {
    foreach ($chartestInputs[0] as $chartestTag) {
        if (!preg_match('/\bname\s*=\s*(["\'])(.*?)\1/i', $chartestTag, $chartestName)) {
            continue;
        }
        $chartestValue = preg_match('/\bvalue\s*=\s*(["\'])(.*?)\1/i', $chartestTag, $m) ? html_entity_decode($m[2]) : '';
        $chartestPlaceholder = preg_match('/\bplaceholder\s*=\s*(["\'])(.*?)\1/i', $chartestTag, $m) ? $m[2] : null;
        // pos_ordre_itemscan.php writes some types unquoted (type=hidden)
        $chartestType = preg_match('/\btype\s*=\s*["\']?([a-z]+)/i', $chartestTag, $m) ? strtolower($m[1]) : 'text';
        $chartestFields[$chartestName[2]] = ['type' => $chartestType, 'value' => $chartestValue, 'placeholder' => $chartestPlaceholder];
    }
}

array_map('unlink', glob("$chartestScratch/temp/$tenantDb/*") ?: []);
rmdir("$chartestScratch/temp/$tenantDb");
rmdir("$chartestScratch/temp");
unlink("$chartestScratch/importfiler");
rmdir("$chartestScratch/page");
rmdir($chartestScratch);

echo "\n" . json_encode([
    'fokus' => $fokus,
    'fields' => $chartestFields,
    'returned' => explode(chr(9), (string) $chartestReturned),
]) . "\n";
