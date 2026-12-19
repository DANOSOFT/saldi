<?php
// tests/characterization/support/run_modtagelse_receipt.php
//
// Child-process runner for a goods receipt list (Lager > Varemodtagelse,
// lager/modtagelse.php modtag()).
//
// The page runs its form handling at top level, so only its functions are
// loaded: modtag() and the helpers after it, cut from the source and
// evaluated on top of the session-less bootstrap the order runners share.
//
// argv: 1 = modtageliste id
//       2 = tenant db
//
// Prints a JSON object {"result": bool} on the last line of stdout; the test
// asserts on database state.
//
// History:
// 20261212 CL/SZ SD-908 Created to cover the receipt list's write to ordrelinjer.leveret.

if ($argc < 3) {
    fwrite(STDERR, "usage: php run_modtagelse_receipt.php <liste_id> <tenant_db>\n");
    exit(2);
}
$listeId = (int)$argv[1];
$tenantDb = $argv[2];

require __DIR__ . '/bootstrap_ordrefunc.php';

$source = file_get_contents(dirname(__DIR__, 3) . '/lager/modtagelse.php');
$start = strpos($source, 'function modtag($liste_id)');
$end = strrpos($source, "\n?>");
if ($start === false || $end === false || $end < $start) {
    fwrite(STDERR, "run_modtagelse_receipt.php: modtag() not found in lager/modtagelse.php\n");
    exit(2);
}
eval(substr($source, $start, $end - $start));

$result = modtag($listeId);
ob_end_clean(); // the bootstrap's buffer, and the alert modtag() prints on a refusal

echo json_encode(['result' => (bool)$result]) . "\n";
