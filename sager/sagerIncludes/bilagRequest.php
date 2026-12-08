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
