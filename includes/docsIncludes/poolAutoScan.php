<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/docsIncludes/poolAutoScan.php --- ver 5.1.1 --- 2026-12-02 ---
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
// 20261130 CL/LH New. A document that lands in the pool is read by AI scan on the server, however it arrived (mail, folder, "Flyt til pulje", the app), so Bilagsmatch has its amount and date without "Opdatér alle".
//                A row is queued by the database itself (pool_files.scan_queued defaults to 1, includes/structure/poolScanSchema.php).
//                The reading is the one "Opdatér alle" makes: extractInvoiceData(), the snapshot, the fields an automatic save stores (normalised as poolMetadataSave() does) and the kreditor match.
//                A document is leased while it is read (scan_lease), so two requests never read it at the same time.
//                One that could not be read is tried again after 15 minutes and 2 hours, three tries in all (scan_attempts, scan_after).
//                includes/poolFolderSync.php runs it after its answer, and before its answer when Bilagsmatch asks it to wait.
//                tools/poolAutoScan.php runs it from cron for every company, so the queue does not depend on anyone opening a page.
//                The lease and every write after the reading go by the row's id: a document deleted while it was read, and another uploaded under its name, is not given the first one's data.
//                A document is done (scan_queued = 0) only when what was read is saved; a reading whose save failed is tried again.
//                One reading may take no longer than the time its caller has left, and only one background run reads a company's documents at a time.
//                The fields are cut to their column widths, so a long fakturanr. cannot fail the save.
//                The snapshot and the fields are written by the row's id and name in one UPDATE each, never over a row corrected by hand; the account on the row is left as it is.
//                A reading cut short by Bilagsmatch's 20 seconds does not count as a try, and "Aflæs nu" takes the documents tried fewest times first.
//                A reading whose amount can't be saved stores no snapshot, so the document stays unread (a document from before the update stays in "Aflæs nu").
//                The date read is taken through poolParseDate(), the same allow-list as the folder sync and the row editor.
// 20261202 CL/LH poolAutoScanReady() requires norm_amount and manually_edited as well as scan_queued: the scan writes both.

require_once __DIR__ . '/poolAmountNormalizer.php';
require_once __DIR__ . '/poolDateNormalizer.php';
require_once __DIR__ . '/poolMetadata.php';
require_once __DIR__ . '/poolArchive.php';
include_once __DIR__ . '/poolVendorMatcher.php';
include_once __DIR__ . '/poolCapture.php';
include_once __DIR__ . '/invoiceExtractionApi.php';

if (!defined('POOL_AUTO_SCAN_MAX_ATTEMPTS')) {
	define('POOL_AUTO_SCAN_MAX_ATTEMPTS', 3);
	define('POOL_AUTO_SCAN_LEASE_SECONDS', 300); # longer than one extraction may take (connect 10 s + 120 s)
}

if (!function_exists('poolAutoScanReady')) {
	/**
	 * Whether the account has the scan columns (includes/betweenUpdates.php adds them at login).
	 *
	 * @return bool
	 */
	function poolAutoScanReady() {
		global $db_type;
		static $ready = null;
		if ($ready !== null) {
			return $ready;
		}
		$schema = ($db_type == 'mysql' || $db_type == 'mysqli') ? " AND table_schema = DATABASE()" : " AND table_schema = current_schema()";
		$q = db_select("SELECT COUNT(*) AS n FROM information_schema.columns WHERE table_name = 'pool_files' AND column_name IN ('scan_queued', 'norm_amount', 'manually_edited')$schema", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		$ready = (int)(array_change_key_case($r ?: array(), CASE_LOWER)['n'] ?? 0) === 3;
		return $ready;
	}
}

if (!function_exists('poolAutoScanAllowed')) {
	/**
	 * Whether this browser lets documents be read automatically: the pool's "AI scan" switch, a cookie, off only when '0'.
	 * The switch belongs to the browser: a request from it starts no automatic reading, and Bilagsmatch there offers "Aflæs nu" instead.
	 * A request without the cookie (another browser, cron) counts as on, as the pool page does.
	 *
	 * @return bool
	 */
	function poolAutoScanAllowed() {
		return !isset($_COOKIE['autoExtract']) || $_COOKIE['autoExtract'] !== '0';
	}
}

if (!function_exists('poolAutoScanTimeSql')) {
	/**
	 * The current time plus a number of seconds, as SQL.
	 *
	 * @param int $seconds
	 * @return string
	 */
	function poolAutoScanTimeSql($seconds) {
		global $db_type;
		$seconds = (int)$seconds;
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			return "DATE_ADD(CURRENT_TIMESTAMP, INTERVAL $seconds SECOND)";
		}
		return "CURRENT_TIMESTAMP + INTERVAL '$seconds seconds'";
	}
}

if (!function_exists('poolAutoScanRetrySeconds')) {
	/**
	 * How long after a failed try the next automatic try may start: 15 minutes after the first, 2 hours after the second.
	 *
	 * @param int $attempts Tries made so far, the failed one included.
	 * @return int Seconds.
	 */
	function poolAutoScanRetrySeconds($attempts) {
		return ((int)$attempts <= 1) ? 900 : 7200;
	}
}

if (!function_exists('poolAutoScanUnreadSql')) {
	/**
	 * SQL condition for a document not read yet: not archived, no amount, not corrected by hand, and either never read
	 * (no snapshot, as "Opdatér alle" counts it in poolListData() unscanned=1) or still queued because its reading was not saved.
	 * A document only the folder knows (.pdf, .xml or a picture) is a candidate.
	 *
	 * @return string
	 */
	function poolAutoScanUnreadSql() {
		$notRead = '';
		if (poolCaptureReady()) {
			$notRead = poolAutoScanReady() ? " AND (captured IS NULL OR scan_queued = 1)" : " AND captured IS NULL";
		}
		return poolArchiveActiveSql() . " AND TRIM(COALESCE(amount, '')) = ''" . $notRead
			. " AND (manually_edited IS NULL OR manually_edited = false)"
			. " AND (LOWER(filename) LIKE '%.pdf' OR LOWER(filename) LIKE '%.xml' OR LOWER(filename) LIKE '%.jpg' OR LOWER(filename) LIKE '%.jpeg' OR LOWER(filename) LIKE '%.png')";
	}
}

if (!function_exists('poolAutoScanDueSql')) {
	/**
	 * SQL condition for a document that may be read now. Automatically: one that arrived after the update and is not done
	 * (scan_queued = 1), fewer than three tries and its wait over. Asked for by the user (Bilagsmatch's "Aflæs nu"): every unread
	 * document, as "Opdatér alle". Never one another request is reading (an unexpired lease).
	 *
	 * @param bool $manual Asked for by the user.
	 * @return string
	 */
	function poolAutoScanDueSql($manual) {
		$sql = poolAutoScanUnreadSql() . " AND (scan_lease IS NULL OR scan_lease < CURRENT_TIMESTAMP)";
		if (!$manual) {
			$sql .= " AND scan_queued = 1 AND scan_attempts < " . POOL_AUTO_SCAN_MAX_ATTEMPTS
				. " AND (scan_after IS NULL OR scan_after <= CURRENT_TIMESTAMP)";
		}
		return $sql;
	}
}

if (!function_exists('poolAutoScanLease')) {
	/**
	 * Takes one row's document for reading: counts the try and holds it for POOL_AUTO_SCAN_LEASE_SECONDS.
	 * The UPDATE's own condition decides, so of two requests at the same moment only one gets it.
	 *
	 * @param int  $id     pool_files.id.
	 * @param bool $manual Asked for by the user (see poolAutoScanDueSql()).
	 * @return bool Whether this request got the document.
	 */
	function poolAutoScanLease($id, $manual) {
		$affected = db_modify(
			"UPDATE pool_files SET scan_attempts = scan_attempts + 1, scan_lease = " . poolAutoScanTimeSql(POOL_AUTO_SCAN_LEASE_SECONDS)
				. " WHERE id = " . (int)$id . " AND " . poolAutoScanDueSql($manual),
			__FILE__ . " linje " . __LINE__,
			false,
			null,
			true
		);
		return (int)$affected === 1;
	}
}

if (!function_exists('poolAutoScanRelease')) {
	/**
	 * Ends the lease. A reading that was saved marks the document done; after a failed try it waits poolAutoScanRetrySeconds().
	 *
	 * @param int  $id     pool_files.id.
	 * @param bool $failed Whether the try failed.
	 * @return void
	 */
	function poolAutoScanRelease($id, $failed) {
		$id = (int)$id;
		if ($failed) {
			$row = db_fetch_array(db_select("SELECT scan_attempts FROM pool_files WHERE id = $id", __FILE__ . " linje " . __LINE__));
			$set = "scan_after = " . poolAutoScanTimeSql(poolAutoScanRetrySeconds($row ? (int)$row['scan_attempts'] : 1));
		} else {
			$set = "scan_after = NULL, scan_queued = 0";
		}
		db_modify("UPDATE pool_files SET scan_lease = NULL, $set WHERE id = $id", __FILE__ . " linje " . __LINE__);
	}
}

if (!function_exists('poolAutoScanFileLease')) {
	/**
	 * The lease for a document named by the browser (extractInvoiceHandler.php): the row's id when this request got it, or null.
	 *
	 * @param string $filename Pool file name.
	 * @return int|null
	 */
	function poolAutoScanFileLease($filename) {
		if (!poolAutoScanReady()) {
			return null;
		}
		$row = db_fetch_array(db_select("SELECT id FROM pool_files WHERE filename = '" . db_escape_string($filename) . "'", __FILE__ . " linje " . __LINE__));
		return ($row && poolAutoScanLease((int)$row['id'], true)) ? (int)$row['id'] : null;
	}
}

if (!function_exists('poolAutoScanIsLeased')) {
	/**
	 * Whether another request is reading the document now.
	 *
	 * @param string $filename Pool file name.
	 * @return bool
	 */
	function poolAutoScanIsLeased($filename) {
		return poolAutoScanReady() && (bool)db_fetch_array(db_select("SELECT id FROM pool_files WHERE filename = '" . db_escape_string($filename) . "' AND scan_lease >= CURRENT_TIMESTAMP", __FILE__ . " linje " . __LINE__));
	}
}

if (!function_exists('poolAutoScanCanExtract')) {
	/**
	 * Whether the extraction service can be called: its API key is set. Without it only UBL XML (read locally) can be read,
	 * and a PDF is left untouched instead of having its tries used up.
	 *
	 * @return bool
	 */
	function poolAutoScanCanExtract() {
		static $can = null;
		if ($can === null) {
			$dependencies = invoiceExtractionApiDependencies();
			$resolver = (isset($dependencies['key_resolver']) && is_callable($dependencies['key_resolver'])) ? $dependencies['key_resolver'] : 'invoiceExtractionApiResolveApiKey';
			$key = call_user_func($resolver);
			$can = !empty($key);
		}
		return $can;
	}
}

if (!function_exists('poolAutoScanExtract')) {
	/**
	 * extractInvoiceData() with the service's wait cut to the time the caller has left, so a request that must answer
	 * soon (Bilagsmatch) is not held two minutes by one slow document.
	 *
	 * @param string $filePath Full path of the file.
	 * @param string $invoiceId The request's id.
	 * @param float  $deadline  microtime(true) by which the reading must end.
	 * @return array|null extractInvoiceData()'s result.
	 */
	function poolAutoScanExtract($filePath, $invoiceId, $deadline) {
		global $invoiceExtractionApiDependencies;
		$saved = $invoiceExtractionApiDependencies ?? null;
		$dependencies = is_array($saved) ? $saved : array();
		$transport = (isset($dependencies['transport']) && is_callable($dependencies['transport'])) ? $dependencies['transport'] : 'invoiceExtractionApiCurlTransport';
		$GLOBALS['poolAutoScanCutShort'] = false;
		$dependencies['transport'] = function ($url, $headers, $body, $options) use ($transport, $deadline) {
			$left = max(1, (int)floor($deadline - microtime(true)));
			$cut = $left < (int)$options['timeout'];
			$options['timeout'] = min((int)$options['timeout'], $left);
			$options['connect_timeout'] = min((int)$options['connect_timeout'], $left);
			$answer = call_user_func($transport, $url, $headers, $body, $options);
			// A reading stopped by the caller's time limit, not by the service: it does not count as a try (poolAutoScanRun())
			if ($cut && is_array($answer) && (int)($answer['errno'] ?? 0) === 28) {
				$GLOBALS['poolAutoScanCutShort'] = true;
			}
			return $answer;
		};
		$invoiceExtractionApiDependencies = $dependencies;
		try {
			return extractInvoiceData($filePath, $invoiceId);
		} finally {
			$invoiceExtractionApiDependencies = $saved;
		}
	}
}

if (!function_exists('poolAutoScanRowIs')) {
	/**
	 * Whether the row still holds the document it was leased for (not deleted, not renamed, not replaced by another under the name).
	 *
	 * @param int    $id
	 * @param string $filename
	 * @return bool
	 */
	function poolAutoScanRowIs($id, $filename) {
		return (bool)db_fetch_array(db_select("SELECT id FROM pool_files WHERE id = " . (int)$id . " AND filename = '" . db_escape_string($filename) . "'", __FILE__ . " linje " . __LINE__));
	}
}

if (!function_exists('poolAutoScanFieldsSql')) {
	/**
	 * The SET list for what a reading found, normalised as poolMetadataSave() does for an automatic save: the amount with its
	 * norm_amount, a real date only, the currency code; texts cut to their column widths. The account is not touched: a reading
	 * never suggests one, so the one already on the row is neither changed nor checked again.
	 *
	 * @param array $result extractInvoiceData()'s result.
	 * @return string|null The SET list, '' when nothing was read, null when the amount read is not a number.
	 */
	function poolAutoScanFieldsSql(array $result) {
		$set = array();
		$amount = isset($result['amount']) ? trim((string)$result['amount']) : '';
		if ($amount !== '') {
			// norm_amount is NUMERIC(15,3): a number that does not fit is a misreading, and the database would refuse it
			$norm = poolNormAmountSql(normalizePoolAmount($amount));
			if ($norm === null) {
				return null;
			}
			$set[] = "amount = '" . db_escape_string(mb_substr($amount, 0, 50)) . "', norm_amount = " . $norm;
		}
		$date = poolParseDate($result['date'] ?? '');
		if ($date !== null) {
			$set[] = "file_date = '" . db_escape_string($date) . "'";
		}
		foreach (array('vendor' => array('subject', 0), 'invoiceNumber' => array('invoice_number', 100), 'description' => array('description', 0)) as $key => $column) {
			$value = trim((string)($result[$key] ?? ''));
			if ($value !== '') {
				$set[] = $column[0] . " = '" . db_escape_string($column[1] ? mb_substr($value, 0, $column[1]) : $value) . "'";
			}
		}
		$currency = normalizePoolCurrency($result['currency'] ?? '');
		if ($currency !== null && $currency !== '') {
			$set[] = "currency = '" . db_escape_string(mb_substr($currency, 0, 10)) . "'";
		}
		return implode(', ', $set);
	}
}

if (!function_exists('poolAutoScanFile')) {
	/**
	 * Reads one leased document and saves what was read, as "Opdatér alle" does through extractInvoiceHandler.php (extract, then save with vendorScan=1).
	 * The save is automatic: a row the user corrected by hand keeps its values (SST-777).
	 *
	 * @param int    $id       pool_files.id of the leased row.
	 * @param string $filename Pool file name.
	 * @param string $filePath Full path of the file.
	 * @param int    $year     The active fiscal year (unused: a reading saves no account).
	 * @param float  $deadline microtime(true) by which the reading must end.
	 * @return bool Whether the document was read and what was read is saved.
	 */
	function poolAutoScanFile($id, $filename, $filePath, $year, $deadline) {
		$result = poolAutoScanExtract($filePath, 'pool-' . pathinfo($filename, PATHINFO_FILENAME) . '-' . time(), $deadline);
		// The row may have been deleted while the service read the file, and a new document uploaded under the same name
		if (!is_array($result) || !poolAutoScanRowIs($id, $filename)) {
			return false;
		}
		$vendorMatch = poolVendorMatchScanned(array(
			'name' => $result['vendor'] ?? null,
			'cvr' => $result['vendorCvr'] ?? null,
			'iban' => $result['vendorIban'] ?? null,
			'bank_reg' => $result['vendorBankReg'] ?? null,
			'bank_konto' => $result['vendorBankKonto'] ?? null,
			'customerCvr' => $result['customerCvr'] ?? null,
		));
		// A reading whose amount can't be saved stores no snapshot either: the document stays unread, also for "Aflæs nu"
		$set = poolAutoScanFieldsSql($result);
		if ($set === null) {
			poolCaptureLogLine("poolAutoScan: the amount read on $filename is not a number that fits; it is tried again later");
			return false;
		}
		// The snapshot and the fields go to this row only (id and name), and never over a field the user corrected by hand
		$rowSql = "id = " . (int)$id . " AND filename = '" . db_escape_string($filename) . "'";
		if (poolCaptureReady()) {
			try {
				$raw = $GLOBALS['invoiceExtractionLastRaw'] ?? null;
				$rawJson = json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
				if ($rawJson === false || strlen($rawJson) > 65535) $rawJson = null;
				$valuesJson = json_encode(poolCaptureSnapshot($result, $raw, $vendorMatch), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
				db_modify("UPDATE pool_files SET capture_raw = " . poolCaptureSql($rawJson) . ", capture_values = " . poolCaptureSql($valuesJson)
					. ", captured = '" . date('Y-m-d H:i:s') . "' WHERE $rowSql AND capture_values IS NULL AND (manually_edited IS NULL OR manually_edited = false)", __FILE__ . " linje " . __LINE__);
			} catch (Throwable $e) {
				error_log("poolAutoScan capture snapshot for $filename failed: " . $e->getMessage());
			}
		}
		if ($set === '') {
			return true;
		}
		$saved = db_modify("UPDATE pool_files SET $set, manually_edited = false, updated = CURRENT_TIMESTAMP WHERE $rowSql AND (manually_edited IS NULL OR manually_edited = false)", __FILE__ . " linje " . __LINE__, false, null, true);
		if ((int)$saved !== 1) {
			// Corrected by hand meanwhile: the user's values stay and the document counts as read. Replaced: not read.
			return poolAutoScanRowIs($id, $filename);
		}
		if ($vendorMatch !== null && poolVendorColumnsExist()) {
			db_modify("UPDATE pool_files SET " . poolVendorUpdateSql($vendorMatch) . " WHERE $rowSql AND (manually_edited IS NULL OR manually_edited = false)", __FILE__ . " linje " . __LINE__);
		}
		return true;
	}
}

if (!function_exists('poolAutoScanUnreadCount')) {
	/**
	 * How many documents in the pool are not read yet.
	 *
	 * @return int
	 */
	function poolAutoScanUnreadCount() {
		$row = db_fetch_array(db_select("SELECT COUNT(*) AS n FROM pool_files WHERE " . poolAutoScanUnreadSql(), __FILE__ . " linje " . __LINE__));
		return $row ? (int)$row['n'] : 0;
	}
}

if (!function_exists('poolAutoScanLock')) {
	/**
	 * One background run per company at a time: a lock file in the company's temp folder, taken without waiting.
	 *
	 * @param string $db The company's database name.
	 * @return resource|null The held lock (fclose() releases it), or null when another run holds it.
	 */
	function poolAutoScanLock($db) {
		$dir = __DIR__ . '/../../temp/' . preg_replace('/[^A-Za-z0-9_]/', '', (string)$db);
		if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
			return null;
		}
		$lock = @fopen("$dir/.poolAutoScan.lock", 'c');
		if ($lock === false) {
			return null;
		}
		if (!flock($lock, LOCK_EX | LOCK_NB)) {
			fclose($lock);
			return null;
		}
		return $lock;
	}
}

if (!function_exists('poolAutoScanRun')) {
	/**
	 * Reads the documents that are due, oldest first, until $limit are tried or $seconds have passed.
	 * No reading runs past the deadline: each one gets only the time that is left.
	 *
	 * @param string $puljePath The account's pool folder.
	 * @param array{limit?: int, seconds?: int, manual?: bool, skip?: string[], year?: int} $options
	 *   limit: documents to try (default 20); seconds: time for the whole run (default 240);
	 *   manual: asked for by the user (see poolAutoScanDueSql()); skip: names another reader has (the pool page reads its new arrivals itself);
	 *   year: the active fiscal year.
	 * @return array{read: int, failed: int} Documents read and documents that could not be read.
	 */
	function poolAutoScanRun($puljePath, array $options = array()) {
		$counts = array('read' => 0, 'failed' => 0);
		if (!poolAutoScanReady()) {
			return $counts;
		}
		$limit = max(1, (int)($options['limit'] ?? 20));
		$deadline = microtime(true) + max(1, (int)($options['seconds'] ?? 240));
		$manual = !empty($options['manual']);
		$skip = array_flip(array_map('strval', $options['skip'] ?? array()));
		$xmlOnly = poolAutoScanCanExtract() ? '' : " AND LOWER(filename) LIKE '%.xml'";
		$rows = array();
		$q = db_select("SELECT id, filename FROM pool_files WHERE " . poolAutoScanDueSql($manual) . "$xmlOnly ORDER BY " . ($manual ? "scan_attempts, id" : "id") . " LIMIT " . ($limit + count($skip)), __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if (!isset($skip[$r['filename']])) {
				$rows[] = $r;
			}
		}
		foreach (array_slice($rows, 0, $limit) as $r) {
			// A reading needs a few seconds; none is started that would have to stop at once
			if ($deadline - microtime(true) < 3) {
				break;
			}
			$filename = $r['filename'];
			$filePath = rtrim($puljePath, '/') . '/' . $filename;
			// A row whose file is gone is the folder sync's to remove, not a failed reading
			if (basename($filename) !== $filename || !is_file($filePath) || !poolAutoScanLease((int)$r['id'], $manual)) {
				continue;
			}
			$read = false;
			try {
				$read = poolAutoScanFile((int)$r['id'], $filename, $filePath, (int)($options['year'] ?? 0), $deadline);
			} catch (Throwable $e) {
				poolCaptureLogLine("poolAutoScan: reading $filename failed: " . $e->getMessage());
			}
			if (!$read && !empty($GLOBALS['poolAutoScanCutShort'])) {
				// Out of the caller's time (Bilagsmatch waits 20 s): handed to the background run with the service's full time, the try not counted.
				// A document from before the update that the user asked for is queued for it too.
				db_modify("UPDATE pool_files SET scan_lease = NULL, scan_queued = 1, scan_after = NULL, scan_attempts = GREATEST(scan_attempts - 1, 0) WHERE id = " . (int)$r['id'], __FILE__ . " linje " . __LINE__);
				break;
			}
			poolAutoScanRelease((int)$r['id'], !$read);
			$counts[$read ? 'read' : 'failed']++;
		}
		return $counts;
	}
}
