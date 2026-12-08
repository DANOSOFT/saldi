<?php
// --- sager/sagerIncludes/bilagRequest.php --- ver 5.1.1 --- 2026-12-08 ---
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg.
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
//
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med DANOSOFT ApS eller anden rettighedshaver til programmet.
//
// Programmet er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261208 CL/MMR SST-1076 Created: request ids and texts for the Sager voucher pages, with their type checked before use.
//                 bilagRequestFields() reads a saved form's fields once each; list defaults use if_array().

/**
 * A request id as a whole number above 0.
 *
 * A value that is not a scalar (name[]=... arrives as an array) is no id, so it is never read as 1. Needs
 * includes/std_func.php (ifset()).
 *
 * @param mixed $source The values to read from ($_GET, $_POST, $_SESSION or a posted list).
 * @param int|string $key The field.
 * @return int The number as (int) reads a text, or 0 when the field is missing, not a scalar or not above 0.
 */
function bilagRequestId($source, $key) {
	$value = ifset($source, $key);
	if (!is_scalar($value)) return 0;
	$id = (int) $value;
	return ($id > 0) ? $id : 0;
}

/**
 * A request text.
 *
 * A value that is not a scalar (name[]=... arrives as an array) is no text, so it never becomes "Array". Needs
 * includes/std_func.php (ifset()).
 *
 * @param mixed $source The values to read from ($_GET, $_POST or a posted list).
 * @param int|string $key The field.
 * @return string The text, or '' when the field is missing or not a scalar.
 */
function bilagRequestText($source, $key) {
	$value = ifset($source, $key);
	return is_scalar($value) ? (string) $value : '';
}

/**
 * The fields of a form that is saved, each read once: its text, and whether every field was a text.
 *
 * A field sent as a list gives '' and makes allText false, so the caller saves nothing instead of storing an empty
 * value in its place. A missing field is ''. Needs includes/std_func.php (ifset()).
 *
 * @param mixed $source The posted values ($_POST).
 * @param list<string> $keys The fields.
 * @return array{values: array<string, string>, allText: bool} The texts by field, and false when any field was a list.
 */
function bilagRequestFields($source, array $keys) {
	$values = array();
	$allText = true;
	foreach ($keys as $key) {
		$value = ifset($source, $key, '');
		if (is_scalar($value)) {
			$values[$key] = (string) $value;
		} else {
			$values[$key] = '';
			$allText = false;
		}
	}
	return array('values' => $values, 'allText' => $allText);
}

/**
 * The forms (tjekskema) listed in the voucher form "Ret fase & kategori i bilag", each with its tick.
 *
 * The form sends tjekskema[N] (the form's id) and skemavalg[N] ('on' when ticked, else the hidden 'off') with the
 * same N. Ids that are not a number above 0 are left out. Needs includes/std_func.php (ifset()).
 *
 * @param mixed $source The posted values ($_POST).
 * @return list<array{id: int, valg: string}> One entry per listed form: its id and 'on'/'off' ('' when missing).
 */
function bilagRequestSkemaer($source) {
	$skemaer = array();
	$ids = if_array($source, 'tjekskema');
	$valg = if_array($source, 'skemavalg');
	if (!is_array($ids) || !is_array($valg)) return $skemaer;
	foreach (array_keys($ids) as $x) {
		$id = bilagRequestId($ids, $x);
		if ($id) {
			$skemaer[] = array('id' => $id, 'valg' => bilagRequestText($valg, $x));
		}
	}
	return $skemaer;
}
