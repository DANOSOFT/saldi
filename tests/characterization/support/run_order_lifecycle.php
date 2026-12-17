<?php
// tests/characterization/support/run_order_lifecycle.php
//
// Child-process runner for the parts of the order lifecycle that happen
// BEFORE (and after) invoicing: delivery, line creation, crediting.
//
// run_order_invoice.php drives the one sequence remoteBooking runs in
// production (deliver everything, then invoice). This runner exposes the
// individual steps so tests can stop halfway - a partial delivery, a line
// added to a booked order, a credit note against a delivered order.
//
// Scenarios (argv 1):
//   deliver  <ordre_id> <qty>   - set leveres=<qty> on every stock line, then
//                                 levering($id, NULL, NULL): a delivery note,
//                                 no invoice
//   addline  <ordre_id> <vare_id> <antal> <pris> <rabat> [varenr]
//                               - opret_ordrelinje() the way debitor/ordre.php
//                                 does when a line is typed in; varenr, when
//                                 given, is what was typed (e.g. a variant's
//                                 barcode) instead of the item's own number
//   addtext  <ordre_id> <beskrivelse> <posnr>
//                               - opret_ordrelinje() for a pure text line (no
//                                 item id, no item number) the way
//                                 soapserver/addorderline.php calls it ($webservice set);
//                                 the order id and position are passed on as the
//                                 strings given, the description unescaped (as
//                                 the SOAP call sends it); the PHP warnings the
//                                 call raised come back in 'warnings'
// A return is a `deliver` with a negative quantity - that is how the order
// page books goods back in on a DO order (ordrefunc.php:340), and it keeps
// this runner to the two entry points a human actually reaches.
//
// argv 2..n are scenario arguments; the LAST argument is the tenant db.
// Prints a single JSON object on the LAST line of stdout.
//
// History:
// 20260725 CL/LH Created for the end-to-end coverage push.
// 20261110 CL/MJ SST-959 addline takes what was typed as an optional last scenario argument, and an empty price as ''.
// 20261204 CL/MMR SST-1093 addtext scenario: a pure text line through opret_ordrelinje().
//                 It passes the order id and position on as the strings given.
// 20261217 CL/MMR SST-1094 addtext passes the description unescaped, as soapserver/addorderline.php does,
//                 and returns the warnings opret_ordrelinje() raised.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_order_lifecycle.php <scenario> <args...> <tenant_db>\n");
    exit(2);
}
$argv_all = $argv;
$scenario = $argv_all[1];
$tenantDb = array_pop($argv_all);   // last arg is always the tenant db
$args = array_slice($argv_all, 2);

require __DIR__ . '/bootstrap_ordrefunc.php';

$out = ['scenario' => $scenario];

/** Re-read the order header and its lines for the JSON result. */
$snapshot = function (int $ordreId) {
    $r = db_fetch_array(db_select("select status, fakturanr, sum, moms from ordrer where id = '$ordreId'", __FILE__ . " linje " . __LINE__));
    $lines = [];
    $q = db_select("select id, vare_id, antal, leveres, leveret, pris, rabat from ordrelinjer where ordre_id = '$ordreId' and vare_id > 0 order by posnr", __FILE__ . " linje " . __LINE__);
    while ($l = db_fetch_array($q)) {
        $lines[] = [
            'id' => (int)$l['id'],
            'vare_id' => (int)$l['vare_id'],
            'antal' => (float)$l['antal'],
            'leveres' => (float)$l['leveres'],
            'leveret' => (float)$l['leveret'],
            'pris' => (float)$l['pris'],
            'rabat' => (float)$l['rabat'],
        ];
    }
    return [
        'status' => $r['status'],
        'fakturanr' => $r['fakturanr'],
        'sum' => $r['sum'],
        'moms' => $r['moms'],
        'lines' => $lines,
    ];
};

if ($scenario === 'deliver') {
    $ordreId = (int)$args[0];
    $qty = (float)$args[1];
    transaktion('begin');
    db_modify("update ordrelinjer set leveres = '$qty' where ordre_id = '$ordreId' and vare_id > 0", __FILE__ . " linje " . __LINE__);
    $out['levering'] = levering($ordreId, NULL, NULL);
    transaktion('commit');
    $out += $snapshot($ordreId);
} elseif ($scenario === 'addline') {
    $ordreId = (int)$args[0];
    $vareId = (int)$args[1];
    $antal = (float)$args[2];
    $pris = $args[3] === '' ? '' : (float)$args[3]; # '' is an empty Pris field, as the order page sends it
    $rabat = (float)($args[4] ?? 0);
    $typed = isset($args[5]) ? (string)$args[5] : null;

    $r = db_fetch_array(db_select("select varenr, beskrivelse from varer where id = '$vareId'", __FILE__ . " linje " . __LINE__));
    $posnr = 0;
    if ($p = db_fetch_array(db_select("select coalesce(max(posnr),0)+1 as posnr from ordrelinjer where ordre_id = '$ordreId'", __FILE__ . " linje " . __LINE__))) {
        $posnr = (int)$p['posnr'];
    }
    transaktion('begin');
    $out['opret_ordrelinje'] = opret_ordrelinje(
        $ordreId, $vareId, $typed ?? $r['varenr'], $antal, $r['beskrivelse'], $pris, $rabat,
        100, 'DO', '', $posnr, 0, '', '', '', '', 0, 0, '', 0, 0
    );
    transaktion('commit');
    $out += $snapshot($ordreId);
} elseif ($scenario === 'addtext') {
    $ordreId = (string)$args[0]; # as a caller sends it; opret_ordrelinje() casts it
    $beskrivelse = (string)$args[1]; # unescaped, as soapserver/addorderline.php sends it
    $posnr = (string)$args[2];
    $webservice = '1'; # as soapserver/addorderline.php sets it; without it the function opens the product lookup
    $warnings = [];
    # error_reporting() hides warnings here (bootstrap); a handler still sees them
    set_error_handler(function ($errno, $errstr) use (&$warnings) {
        if ($errno & (E_WARNING | E_NOTICE)) {
            $warnings[] = $errstr;
        }
        return true;
    });
    transaktion('begin');
    $out['opret_ordrelinje'] = opret_ordrelinje(
        $ordreId, '', '', 0, $beskrivelse, '', 0,
        100, 'DO', '', $posnr, 0, '', '', '', '', 0, 0, '', 0, __LINE__
    );
    transaktion('commit');
    restore_error_handler();
    $out['warnings'] = $warnings;
    $out += $snapshot((int)$ordreId);
} else {
    ob_end_clean();
    fwrite(STDERR, "unknown scenario $scenario\n");
    exit(2);
}

$v = db_fetch_array(db_select("select sum(beholdning) as beholdning from varer where varenr like 'chartest%'", __FILE__ . " linje " . __LINE__));
$out['chartest_stock_total'] = $v['beholdning'];

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
