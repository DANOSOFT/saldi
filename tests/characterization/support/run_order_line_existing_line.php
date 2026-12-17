<?php
// tests/characterization/support/run_order_line_existing_line.php
//
// Child-process runner for SST-1131: opret_ordrelinje() with all PHP warnings visible, to see
// whether it reads a variable that was never set while it looks for the line a new line is
// added to (the edited line on a debtor order, an identical line on a POS order).
//
// Scenario (argv 1):
//   add <ordre_id> <vare_id> <antal> <pris> <art> <momsfri> <linje_id> [tilfravalg]
//       - opret_ordrelinje() with the 21 arguments debitor/ordre.php passes; <momsfri> is '' or 'on',
//         <linje_id> 0 for a new line; [tilfravalg] is the POS add-on selection ($tilfravalgNy) with
//         '|' between item ids, sent on with tabs as debitor/pos_ordre.php does
//
// argv 2..n are scenario arguments; the LAST argument is the tenant db.
// Prints a single JSON object on the LAST line of stdout: what opret_ordrelinje() answered and the
// warnings and notices it raised in includes/ordrefunc.php.
//
// History:
// 20261216 CL/MMR SST-1131 Created.
// 20261217 CL/MMR SST-1131 Optional add-on selection (tilfravalg) argument (Codex).

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_order_line_existing_line.php <scenario> <args...> <tenant_db>\n");
    exit(2);
}
$argv_all = $argv;
$scenario = $argv_all[1];
$tenantDb = array_pop($argv_all);   // last arg is always the tenant db
$args = array_slice($argv_all, 2);

require __DIR__ . '/bootstrap_ordrefunc.php';

$out = ['scenario' => $scenario, 'warnings' => []];

if ($scenario !== 'add') {
    ob_end_clean();
    fwrite(STDERR, "unknown scenario $scenario\n");
    exit(2);
}

[$ordreId, $vareId, $antal, $pris, $art, $momsfri, $linjeId] = $args;
$tilfravalgNy = str_replace('|', chr(9), (string)($args[7] ?? '')); # global, read by opret_ordrelinje()
$ordreId = (int)$ordreId;
$vareId = (int)$vareId;
$r = db_fetch_array(db_select("select varenr, beskrivelse from varer where id = '$vareId'", __FILE__ . " linje " . __LINE__));
$posnr = 1;
if ($p = db_fetch_array(db_select("select coalesce(max(posnr),0)+1 as posnr from ordrelinjer where ordre_id = '$ordreId'", __FILE__ . " linje " . __LINE__))) {
    $posnr = (int)$p['posnr'];
}

error_reporting(E_ALL);
set_error_handler(static function (int $errno, string $message, string $file, int $line) use (&$out): bool {
    if (str_ends_with($file, 'includes/ordrefunc.php')) {
        $out['warnings'][] = "$message (line $line)";
    }
    return true;
});
transaktion('begin');
$out['answer'] = opret_ordrelinje(
    $ordreId, $vareId, $r['varenr'], (float)$antal, $r['beskrivelse'], (float)$pris, 0,
    100, $art, $momsfri, $posnr, (int)$linjeId, '', '', '', '', 0, 0, '', 0, __LINE__
);
transaktion('commit');
restore_error_handler();
error_reporting(E_ERROR | E_PARSE);

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
