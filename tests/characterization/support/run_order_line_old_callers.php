<?php
// tests/characterization/support/run_order_line_old_callers.php
//
// Child-process runner for SST-1096: opret_ordrelinje() called with the 16 arguments the older
// entry points still pass. The argument lists are copied from the call sites, so a test sees what
// those pages and services get back; the item's momsfri is read with ifset(), as api/pbs_tilmelding.php
// now does (varer has no momsfri column).
//
// Scenarios (argv 1):
//   kortbetaling <ordre_id> <vare_id> <amount>
//                       - api/kortbetaling.php, rotary/pbs_tilmelding2.php and (after SST-1096)
//                         api/pbs_tilmelding.php: one line of the chosen item at the paid amount
//   hent_ordrer  <ordre_id> <vare_id> <antal> <pris> <posnr>
//                       - api/hent_ordrer.php, a shop order line that is not a set
//   addorderline <ordre_id> <varenr> <antal> <beskrivelse> <salgspris> <posnr>
//                       - soapserver/addorderline.php, an order line sent by item number ($webservice set)
//
// argv 2..n are scenario arguments; the LAST argument is the tenant db.
// Prints a single JSON object on the LAST line of stdout: what opret_ordrelinje() answered, or the
// class and message of the error it stopped with.
//
// History:
// 20261216 CL/MMR SST-1096 Created.
// 20261216 CL/MMR SST-1096 momsfri read with ifset(), no warning from the runner (Codex).

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_order_line_old_callers.php <scenario> <args...> <tenant_db>\n");
    exit(2);
}
$argv_all = $argv;
$scenario = $argv_all[1];
$tenantDb = array_pop($argv_all);   // last arg is always the tenant db
$args = array_slice($argv_all, 2);

require __DIR__ . '/bootstrap_ordrefunc.php';

$out = ['scenario' => $scenario];

try {
    if ($scenario === 'kortbetaling') {
        $ordre_id = (int)$args[0];
        $vare_id = (int)$args[1];
        $amount = (float)$args[2];
        $r = db_fetch_array(db_select("select * from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
        transaktion('begin');
        $out['answer'] = opret_ordrelinje($ordre_id,$vare_id,$r['varenr'],1,$r['beskrivelse'],$amount,'0',100,'DO',ifset($r,'momsfri',''),'2','0','0','','','');
        transaktion('commit');
    } elseif ($scenario === 'hent_ordrer') {
        $ordre_id = (int)$args[0];
        $x = 1;
        $vare_id = [$x => (int)$args[1]];
        $antal = [$x => (float)$args[2]];
        $pris = [$x => (float)$args[3]];
        $posnr = (int)$args[4];
        $r = db_fetch_array(db_select("select varenr, beskrivelse from varer where id = '$vare_id[$x]'", __FILE__ . " linje " . __LINE__));
        $varenr = [$x => $r['varenr']];
        $beskrivelse = [$x => $r['beskrivelse']];
        transaktion('begin');
        $out['answer'] = opret_ordrelinje($ordre_id,$vare_id[$x],$varenr[$x],$antal[$x],$beskrivelse[$x],$pris[$x],0,100,'DO','',$posnr,'0','','','','0');
        transaktion('commit');
    } elseif ($scenario === 'addorderline') {
        [$ordre_id, $varenr, $antal, $beskrivelse, $salgspris, $posnr] = $args;
        $webservice = '1'; # soapserver/addorderline.php runs with it set
        transaktion('begin');
        $out['answer'] = opret_ordrelinje($ordre_id,"",$varenr,$antal,$beskrivelse,$salgspris,"0","100","DO","0",$posnr,0,"on","","","");
        transaktion('commit');
    } else {
        ob_end_clean();
        fwrite(STDERR, "unknown scenario $scenario\n");
        exit(2);
    }
} catch (Throwable $e) {
    $out['error'] = get_class($e) . ': ' . $e->getMessage();
}

ob_end_clean();
fwrite(STDOUT, json_encode($out) . "\n");
