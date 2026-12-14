<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/bankImportFiscalYear.php --- ver 5.1.1 --- 2026-11-30 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261130 CL/LH Created. finans/bankimport.php refuses a file with lines outside the active fiscal year, like manual entry in the journal: the active year and the message.

include_once(__DIR__ . '/checkOpenFiscalYear.php');

if (!function_exists('bank_import_fiscal_year')) {
	/**
	 * The active fiscal year as the import checks it: its first and last day and whether it is open for posting.
	 *
	 * @param int|string $regnaar grupper.kodenr of the RA row (the session's active year).
	 * @return array{found: bool, open: bool, start: string, end: string, label: string}
	 *         start/end as dd-mm-yyyy; label e.g. "2026 (01-01-2026 - 31-12-2026)".
	 */
	function bank_import_fiscal_year($regnaar) {
		$year = array('found' => false, 'open' => false, 'start' => '', 'end' => '', 'label' => (string)(int)$regnaar);
		$qtxt = "select beskrivelse, box1, box2, box3, box4, box5 from grupper where art = 'RA' and kodenr = '" . (int)$regnaar . "'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (!$r) {
			return $year;
		}
		$startMonth = (int)$r['box1'];
		$startYear = (int)$r['box2'];
		$endMonth = (int)$r['box3'];
		$endYear = (int)$r['box4'];
		if ($startMonth < 1 || $startMonth > 12 || $endMonth < 1 || $endMonth > 12 || !$startYear || !$endYear) {
			return $year;
		}
		$lastDay = (int)date('t', mktime(0, 0, 0, $endMonth, 1, $endYear));
		$year['found'] = true;
		$year['open'] = trim((string)$r['box5']) === 'on';
		$year['start'] = sprintf('01-%02d-%04d', $startMonth, $startYear);
		$year['end'] = sprintf('%02d-%02d-%04d', $lastDay, $endMonth, $endYear);
		$name = trim((string)$r['beskrivelse']);
		$year['label'] = ($name !== '' ? $name : (string)(int)$regnaar) . ' (' . $year['start'] . ' - ' . $year['end'] . ')';
		return $year;
	}
}

if (!function_exists('bank_import_line_text')) {
	/**
	 * A line's field as flyt_data() read it, for naming the line in a message (the last column chosen for $name).
	 *
	 * @param array $felt The line's fields.
	 * @param array $feltnavn Column index => chosen name.
	 * @param string $name 'beskrivelse' or 'belob'.
	 * @return string
	 */
	function bank_import_line_text($felt, $feltnavn, $name) {
		$text = '';
		foreach ($feltnavn as $y => $chosen) {
			if ($chosen === $name && isset($felt[$y])) $text = trim((string)$felt[$y]);
		}
		return $text;
	}
}

if (!function_exists('bank_import_outside_year_message')) {
	/**
	 * The text that says which lines are outside the active fiscal year, in the page's language.
	 *
	 * @param array<int, array{line: int, date: string, text?: string, amount?: string}> $lines Each line's preview line
	 *        number, date (dd-mm-yyyy), text and amount. A line is named by date, text and amount.
	 * @param int|string $regnaar The active year (grupper RA kodenr).
	 * @param int|string $sprog_id Language id for findtekst().
	 * @param bool $refused true after «Importér» was refused: starts with "Intet er importeret."
	 * @param int $limit Lines named before "og N linjer mere"; 0 names them all.
	 * @return string Plain text; print it with htmlspecialchars() or jsString().
	 */
	function bank_import_outside_year_message($lines, $regnaar, $sprog_id, $refused = false, $limit = 0) {
		$year = bank_import_fiscal_year($regnaar);
		$text = $refused ? findtekst('bank.import.nothing_imported|Intet er importeret.', $sprog_id) . ' ' : '';
		$shown = array();
		foreach (($limit ? array_slice($lines, 0, $limit) : $lines) as $line) {
			$shown[] = trim($line['date'] . ' ' . ($line['text'] ?? '') . ' ' . ($line['amount'] ?? ''));
		}
		$list = implode('; ', $shown);
		if ($limit && count($lines) > $limit) {
			$list .= ' ' . sprintf(findtekst('bank.import.more_lines|og %s linjer mere (se listen under forhåndsvisningen)', $sprog_id), count($lines) - $limit);
		}
		if ($year['found'] && !$year['open']) {
			return $text . sprintf(findtekst('bank.import.fiscal_year_closed|Det aktive regnskabsår %s er lukket for bogføring, så ingen af filens linjer kan importeres: %s.', $sprog_id), $year['label'], $list);
		}
		return $text . sprintf(findtekst('bank.import.outside_fiscal_year|Disse linjer ligger uden for det aktive regnskabsår %s: %s. Ret datoerne i filen, eller skift til det rigtige regnskabsår, og importér igen.', $sprog_id), $year['label'], $list);
	}
}
