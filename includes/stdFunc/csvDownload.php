<?php
// --- includes/stdFunc/csvDownload.php --- ver 5.1.1 --- 2026-12-18 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261218 CL/MMR SST-923 Created: a report page sends its CSV as the response to the CSV link, as a download.

/**
 * Sends the CSV a report page has written to $fp as the whole response, as a file download, and ends the request.
 *
 * The page's HTML printed on the way is discarded, so the page must have started an output buffer before it
 * printed anything (ob_start() when the CSV is asked for). The browser keeps the page the CSV link was clicked on
 * and saves the file, in the shell's frame too; no window is opened, so no pop-up blocker is involved.
 *
 * @param resource $fp       A readable stream with the CSV, e.g. fopen('php://temp', 'w+'); it is closed here.
 * @param string   $fileName The name the browser saves the file as, e.g. lagerstatus_2026-12-18.csv.
 * @param string   $charset  The CSV's encoding, for the Content-Type header: 'UTF-8' or 'ISO-8859-1'.
 */
function send_csv_download($fp, string $fileName, string $charset): void
{
	while (ob_get_level()) {
		ob_end_clean();
	}
	$fileName = preg_replace('/[^A-Za-z0-9._-]/', '_', $fileName);
	header("Content-Type: text/csv; charset=$charset");
	header('Content-Disposition: attachment; filename="' . $fileName . '"');
	header('Cache-Control: no-store');
	rewind($fp);
	fpassthru($fp);
	fclose($fp);
	exit;
}
