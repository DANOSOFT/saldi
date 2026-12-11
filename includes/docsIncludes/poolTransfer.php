<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/docsIncludes/poolTransfer.php --- ver 5.1.1 --- 2026-11-30 ---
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
// 20261130 CL/LH Created: what a pool document may hand to a kassekladde line, decided in one place for the list, "Overfør data" and "Indsæt".
//                Only values read on the document (or typed by a user) are transferred: Beskrivelse only from the extracted description (never the subject or the file name), Dato only from a document date (never the time the file arrived in the pool).
//                pool_files.file_date holds both: a document date as Y-m-d, the arrival time as Y-m-d H:i:s.
//                Every writer of a document date normalises it to Y-m-d (poolMetadataSave(), the upload, the folder sync's .info date); the arrival time keeps its time of day, so the list can still sort by it.

require_once __DIR__ . '/poolMetadata.php';

if (!function_exists('poolDocumentDate')) {
	/**
	 * The document date a pool_files.file_date value holds, or '' when it holds the arrival time.
	 *
	 * @param mixed $fileDate pool_files.file_date.
	 * @return string Y-m-d, or '' when the value is an arrival time (it has a time of day), empty or not a real day.
	 */
	function poolDocumentDate($fileDate) {
		if (!is_scalar($fileDate)) return '';
		$fileDate = trim((string)$fileDate);
		if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $fileDate, $parts)) return '';
		return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) ? $fileDate : '';
	}
}

if (!function_exists('poolArrivalTime')) {
	/**
	 * The arrival time as file_date stores it for a document nothing has been read from yet.
	 * It keeps its time of day, so poolDocumentDate() never takes it for the document's date.
	 *
	 * @param int $timestamp Unix time, normally the file's mtime.
	 * @return string Y-m-d H:i:s
	 */
	function poolArrivalTime($timestamp) {
		return date('Y-m-d H:i:s', (int)$timestamp);
	}
}

if (!function_exists('poolRowUnread')) {
	/**
	 * Whether nothing has been read from the document yet: no extraction snapshot (captured), no amount and not
	 * corrected by hand. A failed or empty extraction leaves a row unread, so the list says "Ikke aflæst".
	 *
	 * @param array $row A pool_files row.
	 * @return bool
	 */
	function poolRowUnread(array $row) {
		return empty($row['captured']) && trim((string)($row['amount'] ?? '')) === '' && !poolMetadataIsManual($row);
	}
}

if (!function_exists('poolTransferDate')) {
	/**
	 * The document date a pool row may hand to Dato, or ''.
	 *
	 * Rows written before 20261130 stored the arrival day as a plain date when the extraction failed or found no
	 * date, so a plain date alone does not prove it was read. Two kinds of those are left out:
	 * - an unread row (poolRowUnread()): nothing was read, so its date can only be the arrival day;
	 * - a row whose extraction snapshot (SD-722) read no date, when file_date is the day it was captured: the upload
	 *   stored the file's own day next to that snapshot.
	 * A date a user saved by hand is always the document's date.
	 *
	 * @param array $row A pool_files row; captured and capture_values are used when the list selected them.
	 * @return string Y-m-d or ''.
	 */
	function poolTransferDate(array $row) {
		if (poolRowUnread($row)) return '';
		$date = poolDocumentDate($row['file_date'] ?? '');
		if ($date === '' || poolMetadataIsManual($row)) return $date;
		$snapshot = json_decode((string)($row['capture_values'] ?? ''), true);
		$readDate = is_array($snapshot) && isset($snapshot['fields']['date']) && is_array($snapshot['fields']['date'])
			? trim((string)($snapshot['fields']['date']['norm'] ?? '')) : null;
		if ($readDate === '' && substr((string)($row['captured'] ?? ''), 0, 10) === $date) return '';
		return $date;
	}
}

if (!function_exists('poolTransferValues')) {
	/**
	 * What a pool row hands to a kassekladde line ("Overfør data", "Indsæt"), raw as stored: '' for a field that was not read.
	 * Beskrivelse comes only from the description read on the document: the subject is the vendor or the file name.
	 *
	 * @param array $row A pool_files row.
	 * @return array{date: string, amount: string, invoiceNumber: string, description: string}
	 *   date Y-m-d (poolTransferDate()).
	 */
	function poolTransferValues(array $row) {
		$text = function ($key) use ($row) {
			$value = $row[$key] ?? '';
			return is_scalar($value) ? trim((string)$value) : '';
		};
		return array(
			'date' => poolTransferDate($row),
			'amount' => $text('amount'),
			'invoiceNumber' => $text('invoice_number'),
			'description' => $text('description'),
		);
	}
}

if (!function_exists('poolInfoFileValues')) {
	/**
	 * The values a <name>.info file next to a pool document gives its new row (folder sync), with file_date set.
	 * Lines: subject, account, amount, date, invoice number, description. A missing line is empty.
	 * The .info date is the document's date (Y-m-d); without one, or when it is not a real day, file_date is the
	 * arrival time. Before 20261130 the arrival time overwrote the .info date.
	 *
	 * @param string $infoFile Path of the .info file; it need not exist.
	 * @param string $baseName The document's name without extension, the subject when the .info file has none.
	 * @param int $arrival Unix time the document arrived (its mtime).
	 * @return array{subject: string, account: string, amount: string, file_date: string, invoice_number: string, description: string}
	 */
	function poolInfoFileValues($infoFile, $baseName, $arrival) {
		$lines = is_file($infoFile) ? file($infoFile, FILE_IGNORE_NEW_LINES) : false;
		$line = function ($index) use ($lines) {
			return is_array($lines) && isset($lines[$index]) ? trim((string)$lines[$index]) : '';
		};
		$infoDate = $line(3) === '' ? '' : poolDocumentDate(normalizeDateFormat($line(3)));
		return array(
			'subject' => $line(0) !== '' ? $line(0) : (string)$baseName,
			'account' => $line(1),
			'amount' => $line(2),
			'file_date' => $infoDate !== '' ? $infoDate : poolArrivalTime($arrival),
			'invoice_number' => $line(4),
			'description' => $line(5),
		);
	}
}
