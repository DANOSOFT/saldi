<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/kassekladde_includes/journalCsv.php --- ver 5.1.1 --- 2026-12-03 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261203 CL/MMR SD-706 Created: a cash journal as a CSV file, every saved line of an open or posted journal.
//                 The file is built here (columns, number and date format, name) and downloaded through journalCsvExport.php.
//                 journalCsvExportCell() is the CSV link in the journal's header row.

require_once __DIR__ . '/sorting.php';

/**
 * The export's header row, in the order of journalCsvLine().
 *
 * @param int|string $sprogId Language of the column names.
 * @return string[] Column names in the database encoding, as findtekst() returns them.
 */
function journalCsvHeader($sprogId) {
	return array(
		findtekst('5053|Bilag', $sprogId),
		findtekst('635|Dato', $sprogId),
		findtekst('914|Beskrivelse', $sprogId),
		findtekst('journal.export.column.debit_type|Debet-type', $sprogId),
		findtekst('1000|Debet', $sprogId),
		findtekst('journal.export.column.credit_type|Kredit-type', $sprogId),
		findtekst('1001|Kredit', $sprogId),
		findtekst('828|Fakturanr.', $sprogId),
		findtekst('934|Beløb', $sprogId),
		findtekst('1069|Valuta', $sprogId),
		findtekst('journal.export.column.debit_vat|Momskode debet', $sprogId),
		findtekst('journal.export.column.credit_vat|Momskode kredit', $sprogId),
		findtekst('658|Afdeling', $sprogId),
		findtekst('553|Projekt', $sprogId),
		findtekst('1164|Forfaldsdato', $sprogId),
	);
}

/**
 * The VAT code one side of a journal line has, as the open journal and the posted list show it.
 *
 * A code saved on the line wins. Without one, a finance account (type F or none) has its own code from the chart
 * of accounts, unless the line is marked u/m or the other side has a saved code.
 *
 * @param array<string, mixed>  $line       A kassekladde row.
 * @param string                $side       'debet' or 'kredit'.
 * @param array<string, string> $accountVat kontoplan kontonr => moms for the active fiscal year.
 * @return string The VAT code, or '' when the side has none.
 */
function journalCsvVatCode(array $line, $side, array $accountVat) {
	$isDebit = ($side == 'debet');
	$saved = trim((string)($line[$isDebit ? 'debetvat' : 'kreditvat'] ?? ''));
	if ($saved !== '') {
		return $saved;
	}
	$type = trim((string)($line[$isDebit ? 'd_type' : 'k_type'] ?? ''));
	$account = journalCsvAccount($line[$side] ?? null);
	if ($account === '' || ($type !== '' && $type !== 'F')) {
		return '';
	}
	// The same truth test as both views (!$row['momsfri'], !$other_vat): '' and '0' count as not set
	$momsfri = trim((string)($line['momsfri'] ?? ''));
	$otherSaved = trim((string)($line[$isDebit ? 'kreditvat' : 'debetvat'] ?? ''));
	if (($momsfri !== '' && $momsfri !== '0') || ($otherSaved !== '' && $otherSaved !== '0')) {
		return '';
	}
	return trim((string)($accountVat[$account] ?? ''));
}

/**
 * An account number as the file shows it: 0, the journal's "no account", is left empty.
 *
 * @param mixed $value kassekladde.debet or kassekladde.kredit.
 * @return string The account number, or ''.
 */
function journalCsvAccount($value) {
	$value = trim((string)$value);
	return ($value === '' || (is_numeric($value) && (float)$value == 0)) ? '' : $value;
}

/**
 * A date as dd-mm-yyyy, the form the journal itself shows and the import reads.
 *
 * @param string|null $date An ISO date (yyyy-mm-dd) from the database.
 * @return string The date, or '' when the line has none.
 */
function journalCsvDate($date) {
	$date = trim((string)$date);
	return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $part) ? "$part[3]-$part[2]-$part[1]" : '';
}

/**
 * An amount with a decimal comma, two decimals and no thousands separator, which Excel reads as a number with
 * Danish settings.
 *
 * @param mixed $amount kassekladde.amount.
 * @return string The amount, or '' when the line has none.
 */
function journalCsvAmount($amount) {
	return is_numeric($amount) ? number_format((float)$amount, 2, ',', '') : '';
}

/**
 * Text from the database as UTF-8, guarded so a spreadsheet does not run it as a formula.
 *
 * @param mixed  $value    Text in the database encoding.
 * @param string $dbEncode $db_encode: 'UTF8', or a legacy LATIN9 regnskab.
 * @param bool   $isText   Text a user typed (a formula is possible); false for numbers, dates and codes the code made.
 * @return string The cell's text.
 */
function journalCsvCell($value, $dbEncode, $isText = true) {
	$value = (string)$value;
	if ($dbEncode != 'UTF8') {
		$value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-15');
	}
	// A cell starting with = + - @ or a control character is a formula to Excel; the apostrophe keeps it text
	if ($isText && $value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
		$value = "'" . $value;
	}
	return $value;
}

/**
 * One journal line as the export's cells, in the order of journalCsvHeader().
 *
 * @param array<string, mixed>  $line         A kassekladde row.
 * @param array<string, string> $currency     grupper VK kodenr => currency code.
 * @param array<string, string> $accountVat   kontoplan kontonr => moms for the active fiscal year.
 * @param string                $baseCurrency The currency of a line without one (valuta 0).
 * @param string                $dbEncode     $db_encode of the regnskab.
 * @return string[] The line's cells as UTF-8.
 */
function journalCsvLine(array $line, array $currency, array $accountVat, $baseCurrency, $dbEncode) {
	$debit = journalCsvAccount($line['debet'] ?? null);
	$credit = journalCsvAccount($line['kredit'] ?? null);
	$code = trim((string)($line['valuta'] ?? ''));
	if ($code === '' || $code === '0') {
		$valuta = $baseCurrency;
	} else {
		$valuta = $currency[$code] ?? $code;
	}
	$afd = trim((string)($line['afd'] ?? ''));
	return array(
		journalCsvCell(trim((string)($line['bilag'] ?? '')), $dbEncode, false),
		journalCsvDate($line['transdate'] ?? null),
		journalCsvCell($line['beskrivelse'] ?? '', $dbEncode),
		$debit === '' ? '' : journalCsvCell(trim((string)($line['d_type'] ?? '')), $dbEncode),
		$debit,
		$credit === '' ? '' : journalCsvCell(trim((string)($line['k_type'] ?? '')), $dbEncode),
		$credit,
		journalCsvCell($line['faktura'] ?? '', $dbEncode),
		journalCsvAmount($line['amount'] ?? null),
		journalCsvCell($valuta, $dbEncode),
		journalCsvCell(journalCsvVatCode($line, 'debet', $accountVat), $dbEncode),
		journalCsvCell(journalCsvVatCode($line, 'kredit', $accountVat), $dbEncode),
		($afd === '' || $afd === '0') ? '' : journalCsvCell($afd, $dbEncode, false),
		journalCsvCell(trim((string)($line['projekt'] ?? '')), $dbEncode),
		journalCsvDate($line['forfaldsdate'] ?? null),
	);
}

/**
 * The file name: kassekladde_<id>_<note>.csv, with the note in letters, digits and underscores only.
 *
 * @param int    $kladdeId The journal.
 * @param string $note     kladdeliste.kladdenote in the database encoding.
 * @param string $dbEncode $db_encode of the regnskab.
 * @return string For example kassekladde_400_Rettelser_2_kvt_2026.csv.
 */
function journalCsvFilename($kladdeId, $note, $dbEncode) {
	$note = (string)$note;
	if ($dbEncode != 'UTF8') {
		$note = mb_convert_encoding($note, 'UTF-8', 'ISO-8859-15');
	}
	$note = strtr($note, array('æ' => 'ae', 'Æ' => 'Ae', 'ø' => 'oe', 'Ø' => 'Oe', 'å' => 'aa', 'Å' => 'Aa'));
	$note = trim(preg_replace('/[^A-Za-z0-9]+/', '_', $note), '_');
	$note = rtrim(substr($note, 0, 60), '_');
	return 'kassekladde_' . (int)$kladdeId . ($note !== '' ? '_' . $note : '') . '.csv';
}

/**
 * The ORDER BY the open journal uses for the user's saved sorting, without the pins of a save.
 *
 * @param string|null $sort Saved sort key (grupper KASKL kode 1 box1); see kk_sort_key() in sorting.php.
 * @param string|null $dir  Saved direction (box4).
 * @return string The ORDER BY expression; id last, so lines that tie keep one order.
 */
function journalCsvOrderBy($sort, $dir) {
	$columns = array(
		'pos' => array('pos', 'bilag', 'transdate', 'id'),
		'bilag,transdate' => array('bilag', 'transdate', 'id'),
		'transdate,bilag' => array('transdate', 'bilag', 'id'),
		'amount' => array('amount', 'bilag', 'transdate', 'id'),
	);
	$dir = kk_sort_direction($dir);
	$order = array();
	foreach ($columns[kk_sort_key($sort)] as $column) {
		$order[] = "$column $dir";
	}
	return implode(', ', $order);
}

/**
 * Every saved line of a cash journal as CSV for a spreadsheet: semicolons, UTF-8 with BOM, dates as dd-mm-yyyy and
 * amounts with a decimal comma. Open and posted journals alike, in the order the user sorted the journal.
 * Only saved lines (kassekladde): values typed but not saved, and lines a refused save left staged in tmpkassekl,
 * are not in the file.
 *
 * @param int        $kladdeId     The journal.
 * @param int        $brugerId     The user, whose saved sorting orders the lines.
 * @param int        $regnaar      The active fiscal year, for an account's own VAT code.
 * @param int|string $sprogId      Language of the header row.
 * @param string     $baseCurrency The currency of a line without one.
 * @param string     $dbEncode     $db_encode of the regnskab.
 * @return array{
 *   filename: string,  Name for the download, see journalCsvFilename().
 *   content: string,   The whole file, BOM and header row first.
 *   lines: int,        Number of journal lines in it.
 * }|null Null when the journal does not exist.
 */
function journalCsvExport($kladdeId, $brugerId, $regnaar, $sprogId, $baseCurrency, $dbEncode) {
	$kladdeId = (int)$kladdeId;
	$journal = $kladdeId > 0 ? db_fetch_array(db_select("select id, kladdenote from kladdeliste where id = '$kladdeId'", __FILE__ . " linje " . __LINE__)) : false;
	if (!$journal) {
		return null;
	}

	$sort = db_fetch_array(db_select("select box1, box4 from grupper where art = 'KASKL' and kode = '1' and kodenr = '" . (int)$brugerId . "'", __FILE__ . " linje " . __LINE__));
	$orderBy = journalCsvOrderBy($sort ? $sort['box1'] : null, $sort ? $sort['box4'] : null);

	$currency = array();
	$q = db_select("select kodenr, box1 from grupper where art = 'VK'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$currency[trim((string)$r['kodenr'])] = trim((string)$r['box1']);
	}
	$accountVat = array();
	$q = db_select("select kontonr, moms from kontoplan where regnskabsaar = '" . (int)$regnaar . "'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$accountVat[journalCsvAccount($r['kontonr'])] = trim((string)$r['moms']);
	}

	$out = fopen('php://temp', 'w+');
	fwrite($out, "\xEF\xBB\xBF");
	$header = array();
	foreach (journalCsvHeader($sprogId) as $name) {
		$header[] = journalCsvCell($name, $dbEncode, false);
	}
	fputcsv($out, $header, ';', '"', '', "\r\n");
	$lines = 0;
	$q = db_select("select * from kassekladde where kladde_id = '$kladdeId' order by $orderBy", __FILE__ . " linje " . __LINE__);
	while ($line = db_fetch_array($q)) {
		fputcsv($out, journalCsvLine($line, $currency, $accountVat, $baseCurrency, $dbEncode), ';', '"', '', "\r\n");
		$lines++;
	}
	rewind($out);
	$content = stream_get_contents($out);
	fclose($out);

	return array(
		'filename' => journalCsvFilename($kladdeId, $journal['kladdenote'], $dbEncode),
		'content' => $content,
		'lines' => $lines,
	);
}

/**
 * The CSV link in the journal's header row, next to the printer. It downloads every saved line through
 * journalCsvExport.php in a hidden frame, so the journal page stays open and keeps its lock (a plain link would
 * fire beforeunload, whose beacon releases the lock). With unsaved changes the user is asked first, since the
 * file only has the saved lines.
 *
 * @param int        $kladdeId The journal; 0 while it has not been saved yet.
 * @param int|string $sprogId  Language of the texts.
 * @param string     $charset  The page's charset, for escaping the texts.
 * @return string The <td>, or '' for a journal that is not saved yet.
 */
function journalCsvExportCell($kladdeId, $sprogId, $charset) {
	$kladdeId = (int)$kladdeId;
	if ($kladdeId <= 0) {
		return '';
	}
	$title = htmlspecialchars(findtekst('journal.export.title|Eksportér alle kladdens gemte linjer til en CSV-fil (regneark)', $sprogId), ENT_QUOTES, $charset);
	$unsaved = htmlspecialchars(findtekst('journal.export.unsaved|Kladden har ændringer, som ikke er gemt. Filen får kun de gemte linjer med. Vil du eksportere alligevel?', $sprogId), ENT_QUOTES, $charset);
	$icon = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" style="vertical-align: middle;" aria-hidden="true"><path d="M480-320 280-520l56-58 104 104v-326h80v326l104-104 56 58-200 200ZM240-160q-33 0-56.5-23.5T160-240v-120h80v120h480v-120h80v120q0 33-23.5 56.5T720-160H240Z"/></svg>';
	return "<td class='kk-csv-export' align='center' style='padding-left: 20px; vertical-align: middle; white-space: nowrap;'>"
		. "<a href='kassekladde_includes/journalCsvExport.php?kladde_id=$kladdeId' title='$title' aria-label='$title' data-unsaved='$unsaved'"
		. " onclick='return kkCsvExport(this);' style='text-decoration: none; color: inherit;'>$icon CSV</a>"
		. "<script>
		function kkCsvExport(link) {
			if (typeof docChange !== 'undefined' && docChange && !window.confirm(link.getAttribute('data-unsaved'))) return false;
			var frame = document.getElementById('kkCsvExportFrame');
			if (!frame) {
				frame = document.createElement('iframe');
				frame.id = 'kkCsvExportFrame';
				frame.style.display = 'none';
				document.body.appendChild(frame);
			}
			frame.src = link.href + '&t=' + new Date().getTime();
			return false;
		}
		</script>"
		. "<style>@media print { .kk-csv-export { display: none; } }</style></td>";
}
