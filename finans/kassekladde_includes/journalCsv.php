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
//                 The column names are read without writing (journalCsvText()): a download adds no texts to the regnskab.
//                 The link fetches the file and says so when none comes, and carries the regnskab (thisDb) the page shows.
//                 The file is built in memory record by record (journalCsvRecord()), so it is whole or not sent at all.

require_once __DIR__ . '/sorting.php';

/**
 * The export's header row, in the order of journalCsvLine(). The names are read with journalCsvText(), which never
 * writes, so a download does not add texts to the regnskab as a page's findtekst() would.
 *
 * @param int|string $sprogId  Language of the column names.
 * @param string     $dbEncode $db_encode of the regnskab.
 * @param string     $dbType   $db_type of the installation.
 * @return string[] Column names as UTF-8.
 */
function journalCsvHeader($sprogId, $dbEncode, $dbType) {
	$columns = array(
		'voucher' => 'Bilag',
		'date' => 'Dato',
		'description' => 'Beskrivelse',
		'debit_type' => 'Debet-type',
		'debit' => 'Debet',
		'credit_type' => 'Kredit-type',
		'credit' => 'Kredit',
		'invoice' => 'Fakturanr.',
		'amount' => 'Beløb',
		'currency' => 'Valuta',
		'debit_vat' => 'Momskode debet',
		'credit_vat' => 'Momskode kredit',
		'department' => 'Afdeling',
		'project' => 'Projekt',
		'due_date' => 'Forfaldsdato',
	);
	$header = array();
	foreach ($columns as $key => $danish) {
		// A regnskab may word a column itself, so its name is guarded like any typed text
		$header[] = journalCsvGuard(journalCsvText("journal.export.column.$key", $danish, $sprogId, $dbEncode, $dbType));
	}
	return $header;
}

/**
 * A text read without writing: the regnskab's own translation of the key (tekster.tekst_key), else the
 * installation's or the standard keyed seed (importfiler/egne_tekster_keyed.tsv, tekster_keyed.tsv), else $fallback.
 * findtekst() resolves the same way but adds a missing key to tekster, or fills a placeholder row, which a download
 * must not do.
 *
 * @param string     $key      tekst_key in importfiler/tekster_keyed.tsv.
 * @param string     $fallback The Danish text, used when neither the regnskab nor the seed has one.
 * @param int|string $sprogId  1 Danish, 2 English, 3 Norwegian; anything else counts as Danish, as in findtekst().
 * @param string     $dbEncode $db_encode of the regnskab.
 * @param string     $dbType   $db_type of the installation, for the column check.
 * @return string The text as UTF-8.
 */
function journalCsvText($key, $fallback, $sprogId, $dbEncode, $dbType) {
	static $hasKeyColumn = null;
	$lang = ((int)$sprogId >= 1 && (int)$sprogId <= 3) ? (int)$sprogId : 1;
	if ($hasKeyColumn === null) {
		$qtxt = "select column_name from information_schema.columns where table_name = 'tekster' and column_name = 'tekst_key'";
		$qtxt .= in_array($dbType, array('mysql', 'mysqli'), true) ? " and table_schema = database()" : " and table_schema = current_schema()";
		$hasKeyColumn = (bool)db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	}
	if ($hasKeyColumn) {
		$qtxt = "select tekst from tekster where tekst_key = '" . db_escape_string($key) . "' and sprog_id = '$lang' order by id limit 1";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$text = $r ? (string)$r['tekst'] : '';
		// A row whose text is its key, or '-', is a placeholder waiting for a translation (as in findtekst())
		if ($text !== '' && $text !== $key && $text !== '-') {
			return ($dbEncode != 'UTF8') ? mb_convert_encoding($text, 'UTF-8', 'ISO-8859-15') : $text;
		}
	}
	if (!function_exists('findtekst_keyed_seed')) {
		include_once(__DIR__ . '/../../includes/stdFunc/findTxt.php');
	}
	$seed = findtekst_keyed_seed($key, $lang);
	return ($seed !== null && $seed !== '' && $seed !== '-') ? $seed : $fallback;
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
	return $isText ? journalCsvGuard($value) : $value;
}

/**
 * Text a spreadsheet must not run as a formula: a cell starting with = + - @, a tab or a carriage return is a
 * formula to Excel, and a leading apostrophe keeps it text.
 *
 * @param string $value UTF-8 text.
 * @return string The text, with the apostrophe when it starts like a formula.
 */
function journalCsvGuard($value) {
	$value = (string)$value;
	return ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) ? "'" . $value : $value;
}

/**
 * One CSV record as text, by fputcsv()'s rules with ';', '"' and no escape character: a field with a semicolon, a
 * quote, a space, a tab or a line break is quoted and its quotes doubled; the record ends with CRLF.
 * The file is built from these in memory, so there is no stream that could take only part of a record.
 *
 * @param string[] $cells UTF-8 cells.
 * @return string The record.
 */
function journalCsvRecord(array $cells) {
	$fields = array();
	foreach ($cells as $cell) {
		$cell = (string)$cell;
		if (strpbrk($cell, ";\" \t\r\n") !== false) {
			$cell = '"' . str_replace('"', '""', $cell) . '"';
		}
		$fields[] = $cell;
	}
	return implode(';', $fields) . "\r\n";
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
 * @param string     $dbType       $db_type of the installation.
 * @return array{
 *   filename: string,  Name for the download, see journalCsvFilename().
 *   content: string,   The whole file, BOM and header row first, built in memory (journalCsvRecord()).
 *   lines: int,        Number of journal lines in it.
 * }|null Null when the journal does not exist.
 */
function journalCsvExport($kladdeId, $brugerId, $regnaar, $sprogId, $baseCurrency, $dbEncode, $dbType) {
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

	$content = "\xEF\xBB\xBF" . journalCsvRecord(journalCsvHeader($sprogId, $dbEncode, $dbType));
	$lines = 0;
	$q = db_select("select * from kassekladde where kladde_id = '$kladdeId' order by $orderBy", __FILE__ . " linje " . __LINE__);
	while ($line = db_fetch_array($q)) {
		$content .= journalCsvRecord(journalCsvLine($line, $currency, $accountVat, $baseCurrency, $dbEncode));
		$lines++;
	}

	return array(
		'filename' => journalCsvFilename($kladdeId, $journal['kladdenote'], $dbEncode),
		'content' => $content,
		'lines' => $lines,
	);
}

/**
 * The CSV link in the journal's header row, next to the printer. A click fetches every saved line through
 * journalCsvExport.php and saves the answer as a file, so the journal page stays open and keeps its lock (navigating
 * to the file would fire beforeunload, whose beacon releases the lock). With unsaved changes the user is asked first,
 * since the file only has the saved lines. When no file comes (the session ran out, the regnskab was switched in
 * another tab, no access) the user is told, instead of nothing happening.
 *
 * @param int        $kladdeId The journal; 0 while it has not been saved yet.
 * @param int|string $sprogId  Language of the texts.
 * @param string     $charset  The page's charset, for escaping the texts.
 * @param string     $db       The regnskab the page shows; the export refuses a request made for another one.
 * @return string The <td>, or '' for a journal that is not saved yet.
 */
function journalCsvExportCell($kladdeId, $sprogId, $charset, $db) {
	$kladdeId = (int)$kladdeId;
	if ($kladdeId <= 0) {
		return '';
	}
	$title = htmlspecialchars(findtekst('journal.export.title|Eksportér alle kladdens gemte linjer til en CSV-fil (regneark)', $sprogId), ENT_QUOTES, $charset);
	$unsaved = htmlspecialchars(findtekst('journal.export.unsaved|Kladden har ændringer, som ikke er gemt. Filen får kun de gemte linjer med. Vil du eksportere alligevel?', $sprogId), ENT_QUOTES, $charset);
	$failed = htmlspecialchars(findtekst('journal.export.failed|Filen kunne ikke hentes. Åbn kladden igen, og prøv igen.', $sprogId), ENT_QUOTES, $charset);
	$href = "kassekladde_includes/journalCsvExport.php?kladde_id=$kladdeId&amp;thisDb=" . rawurlencode((string)$db);
	$icon = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" style="vertical-align: middle;" aria-hidden="true"><path d="M480-320 280-520l56-58 104 104v-326h80v326l104-104 56 58-200 200ZM240-160q-33 0-56.5-23.5T160-240v-120h80v120h480v-120h80v120q0 33-23.5 56.5T720-160H240Z"/></svg>';
	return "<td class='kk-csv-export' align='center' style='padding-left: 20px; vertical-align: middle; white-space: nowrap;'>"
		. "<a href='$href' title='$title' aria-label='$title' data-unsaved='$unsaved' data-failed='$failed'"
		. " onclick='return kkCsvExport(this);' style='text-decoration: none; color: inherit;'>$icon CSV</a>"
		. "<script>
		function kkCsvExport(link) {
			if (typeof docChange !== 'undefined' && docChange && !window.confirm(link.getAttribute('data-unsaved'))) return false;
			fetch(link.href, {credentials: 'same-origin', headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(function (response) {
				// Anything but the file (the login after an expired session, a refusal, another regnskab) is no download
				if (!response.ok || (response.headers.get('Content-Type') || '').indexOf('text/csv') !== 0) throw new Error(response.status);
				var name = /filename=\"([^\"]+)\"/.exec(response.headers.get('Content-Disposition') || '');
				return response.blob().then(function (blob) {
					var save = document.createElement('a');
					save.href = URL.createObjectURL(blob);
					save.download = name ? name[1] : 'kassekladde.csv';
					document.body.appendChild(save);
					save.click();
					setTimeout(function () { URL.revokeObjectURL(save.href); save.remove(); }, 1000);
				});
			}).catch(function () { window.alert(link.getAttribute('data-failed')); });
			return false;
		}
		</script>"
		. "<style>@media print { .kk-csv-export { display: none; } }</style></td>";
}
