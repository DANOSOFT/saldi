<?php
// tests/characterization/debitor/support/einvoice_rejection_view.php
// 20261210 CL/MJ SST-882 Runs einvoiceRejectionView() for an invoice with a stored rejection, with stub db and text functions.
//                It runs once without a database encoding ($db_encode not set), once with LATIN9 and once with UTF8.
//                The stored message comes back in the connection's encoding: LATIN9 bytes unless the install is UTF8.
//                It prints {"<case>": {"html": <base64>, "error": ...}} as JSON; the HTML is base64, as LATIN9 bytes aren't valid JSON.

$GLOBALS['db'] = 'saldi_test';

function db_escape_string($s) {
	return str_replace("'", "''", (string) $s);
}
function db_select($sql, $where = '') {
	if (strpos($sql, 'information_schema.tables') !== false) {
		return array('table_name' => 'einvoice_events');
	}
	if (strpos($sql, 'FROM einvoice_events') !== false) {
		return array('status' => 'Error', 'message' => $GLOBALS['stubUtf8'] ? 'Beløb mangler' : "Bel\xf8b mangler", 'class' => 'unknown', 'created' => '2026-12-10 09:15:00');
	}
	return false;
}
function db_fetch_array($r) {
	return $r;
}
function db_modify($sql, $where = '') {
	return true;
}
function findtekst($key, $sprogId) {
	$parts = explode('|', (string) $key, 2);
	return $parts[1] ?? $parts[0];
}

require dirname(__DIR__, 4) . '/debitor/orderIncludes/einvoiceRejection.php';

$out = array();
foreach (array('no_encoding' => null, 'latin9' => 'LATIN9', 'utf8' => 'UTF8') as $case => $dbEncode) {
	$GLOBALS['stubUtf8'] = ($dbEncode === 'UTF8');
	ob_start();
	$error = null;
	try {
		einvoiceRejectionView(42, 'DO', 3, 1, $dbEncode);
	} catch (Throwable $e) {
		$error = get_class($e) . ': ' . $e->getMessage();
	}
	$out[$case] = array('html' => base64_encode(ob_get_clean()), 'error' => $error);
}

echo json_encode($out);
