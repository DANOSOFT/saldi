<?php
// --- includes/docsIncludes/moveDoc.php -----ver 5.1.1 ----2026-12-10---
//                           LICENSE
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
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2024-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20260925 LOE MB-42 The pool row this writes carries content_sha256, like every other pool writer.
// 20230707 LOE Added kassekladde part
// 20230724 LOE made some modifications to include alert also
// 20240305 PHR Varioous corrections
// 20261110 CDX/ASR Require an exact tenant/source/document match before touching files.
// 20261210 CL/MMR SST-1097 The move back to the pool holds the pool ingestion lock (poolUploadLock()) and writes the pool_files row before the file moves, idempotent on the filename.
//                 A folder sync between the move and the INSERT made the INSERT fail on the unique filename key and left the journal row pointing at a moved file.
// 20261210 CL/MMR SST-1097 Codex round 6: on PostgreSQL the INSERT names ON CONFLICT (filename) only when a key can serve it, so a session that logged in before the login repair moves the document as before.
// 20261210 CL/MMR SST-1097 Codex round 7: on PostgreSQL the check and the INSERT run under LOCK TABLE pool_files IN SHARE ROW EXCLUSIVE MODE instead, so neither another writer nor the login repair's key can come in between.
//                 The pool_files table is looked for in the regnskab's own schema (DATABASE() on MySQL/MariaDB, where 'public' never matched and the move added no pool row).
// 20261210 CL/MMR SST-1097 Codex round 8: BEGIN and COMMIT go through db_modify(), so a refused COMMIT stops before the file moves; the added row is read back before the move.
// 20261210 CL/MMR SST-1097 Codex round 9: the pool row is read back whenever the table exists, also when the INSERT reported no row, and the move stops without it.
// 20261210 CL/MMR SST-1097 Codex round 10: without a pool_files table (or when that lookup fails) the move stops before the file moves.
// 20261210 CL/MMR SST-1097 Codex round 11: on PostgreSQL the read-back runs inside the locked transaction, before the COMMIT, so a lock queued behind it cannot hold the move up; the cleanup after a failed rename has its own lock_timeout.
//                 Every refusal after the pool lock is taken releases it before the message.
// 20261210 CL/MMR SST-1097 Codex round 12: on PostgreSQL the row is read once more after the COMMIT (a deferred trigger can remove it there), in its own transaction with lock_timeout.
// 20261210 CL/MMR SST-1097 Codex round 13: a source that is gone (after the lock, or by the rename) or a failed rename is a failed move; only the row this request added is removed, by its id.



include_once(__DIR__ . "/poolContentHash.php");

if ($moveDoc) {
	require_once __DIR__ . '/documentAccess.php';
	$documentRoot = realpath("$docFolder/$db");
	$actionDocument = docAccessFindDocument("$docFolder/$db", (string)$moveDoc, (string)$source, (int)$sourceId);
	if (!$actionDocument || !$documentRoot) {
		docAccessDeny();
	}
	$moveDoc = $actionDocument['canonicalPath'];
	$documentId = $actionDocument['id'];
	$fileName = $actionDocument['filename'];
	$sourceId = $actionDocument['source_id'];
	$source = $actionDocument['source'];
	$kladde_id = (int)$kladde_id;
	$tmpA = explode('/', $moveDoc);
	$x = count($tmpA) - 1;
	$h = count($tmpA) - 3;

	// Security check: Block if locked and older than 24h
	$locked = 0;
	if ($source == 'creditor') {
		$qtxt = "select status from ordrer where id = '$sourceId'";
		$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)); 
		// Handle potential schema ambiguity (art vs status)
		$statusVal = isset($r['art']) ? $r['art'] : (isset($r['status']) ? $r['status'] : 0);
		($statusVal >= '3')?$locked='1':$locked='0'; 
	} elseif ($source == 'kassekladde') {
		if ($kladde_id) {
			$qtxt = "select bogfort from kladdeliste where id = '$kladde_id'";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			($r['bogfort'] == 'V')?$locked='1':$locked='0';
		}
	}
	
	$qtxt = "select timestamp from documents where id = '$documentId'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$docTimestamp = $r ? $r['timestamp'] : 0;
	
	if ($locked == 1 && (date('U') - $docTimestamp > 86400)) {
		echo '<script type="text/javascript">';
		echo "alert('Handling afvist: Linjen er bogført/låst og bilaget er ældre end 24 timer.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}

	$poolRoot = $documentRoot . '/pulje';
	if (!is_dir($poolRoot) && !mkdir($poolRoot, 0755)) {
		docAccessDeny();
	}
	$poolRoot = realpath($poolRoot);
	if (!$poolRoot || !str_starts_with($poolRoot, $documentRoot . DIRECTORY_SEPARATOR)) {
		docAccessDeny();
	}
	$new = $poolRoot . '/' . basename($fileName);

	// SST-1097: the move and the pool_files row happen under the pool ingestion lock that upload, folder sync and the
	// REST attachment take (poolUploadLock()), so a folder sync can no longer register the moved file between the
	// rename and the INSERT; with the unique filename key that INSERT stopped the page and left the journal row behind.
	// The lock is released when this request ends (every exit below ends it).
	require_once __DIR__ . '/poolUpload.php';
	try {
		$movePoolLock = poolUploadLock($poolRoot);
	} catch (RuntimeException $e) {
		echo '<script type="text/javascript">';
		echo "alert('Kunne ikke flytte filen til pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}

	// SST-1097: a source another request removed meanwhile (e.g. Slet) is not moved; checked again at the rename.
	if (!file_exists($moveDoc)) {
		fclose($movePoolLock);
		echo '<script type="text/javascript">';
		echo "alert('Kunne ikke flytte filen til pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}
	if (file_exists($new)) {
		// File already exists in pulje
		fclose($movePoolLock);
		echo '<script type="text/javascript">';
		echo "alert('Filen findes allerede i pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}

	// Insert into pool_files database table, before the file moves: if the INSERT fails, db_modify() stops here with
	// the file and the journal row untouched; if the move fails, the row this request added is removed again.
	$movePoolRowAdded = false;
	$movePoolRowId = 0;
	// SST-1097: the table is looked for in this regnskab's own schema (MySQL/MariaDB: the database, not 'public'), so a
	// MySQL regnskab gets its pool row too.
	$moveMysql = in_array($db_type, array('mysql', 'mysqli'), true);
	$moveSchema = $moveMysql ? 'DATABASE()' : 'current_schema()';
	$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = $moveSchema AND table_name = 'pool_files'";
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$baseName = pathinfo($fileName, PATHINFO_FILENAME);
		$fileDate = date("Y-m-d H:i:s");
		// MB-42: the hash is stored here too, so no writer leaves content_sha256 NULL and the
		// pool can recognise this bilag if the same file arrives again under another name.
		// SST-1097: hashed at its current place, as the row is written before the move (same content), and before
		// the table lock below, so the lock is held only for the two statements.
		$moveContentHash = poolContentHashColumnExists() ? poolContentHashForFile($moveDoc) : '';
		$moveContentHashColumn = ($moveContentHash) ? ', content_sha256' : '';
		$moveContentHashSql = ($moveContentHash) ? ", '" . db_escape_string($moveContentHash) . "'" : '';
		if ($moveMysql) {
			// A row another writer added meanwhile is kept, as in poolUploadRegisterFile(); the clause needs no key.
			$moveConflict = ' ON DUPLICATE KEY UPDATE id = id';
		} else {
			// SST-1097: PostgreSQL checks and inserts under SHARE ROW EXCLUSIVE: no other session can add a row (also
			// writers outside the pool lock, e.g. poolCapture.php) and the login repair cannot add the unique filename
			// key in between, so the plain INSERT never meets a row or a key it did not see. Works with or without the key
			// (a session that logged in before the repair). None of the pool lock holders waits for this table inside a
			// transaction; lock_timeout bounds the wait for one that is writing, and a timeout stops before anything moved.
			// BEGIN and COMMIT go through db_modify(), which stops on a refused statement (transaktion() does not check
			// the COMMIT), so a COMMIT PostgreSQL refuses (e.g. a deferred constraint) stops before the file moves.
			$moveConflict = '';
			db_modify("BEGIN", __FILE__ . " linje " . __LINE__);
			db_modify("SET LOCAL lock_timeout = '15s'", __FILE__ . " linje " . __LINE__);
			db_modify("LOCK TABLE pool_files IN SHARE ROW EXCLUSIVE MODE", __FILE__ . " linje " . __LINE__);
		}
		
		// Check if entry already exists
		$qtxt = "SELECT id FROM pool_files WHERE filename = '". db_escape_string($fileName) ."'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$qtxt = "INSERT INTO pool_files (filename, subject, account, amount, file_date, invoice_number, description" . $moveContentHashColumn . ") VALUES (
				'". db_escape_string($fileName) ."',
				'". db_escape_string($baseName) ."',
				'',
				'',
				'". db_escape_string($fileDate) ."',
				'',
				''" . $moveContentHashSql . "
			)" . $moveConflict;
			$movePoolRowAdded = ((int)db_modify($qtxt, __FILE__ . " linje " . __LINE__, false, null, true) > 0);
		}
		// SST-1097: a pool row for the file (this request's or another writer's) must be there before the file moves and
		// the journal row goes, also when the INSERT was accepted without writing a row. On PostgreSQL it is read inside
		// the transaction, under the table lock and lock_timeout, so nothing queued behind the lock can hold it up; when it
		// is missing, the exit ends the request and PostgreSQL rolls the INSERT back, so a retry starts clean.
		$movePoolRow = db_fetch_array(db_select("SELECT id FROM pool_files WHERE filename = '" . db_escape_string($fileName) . "'", __FILE__ . " linje " . __LINE__));
		// The id of the row this request added, so a later clean-up removes that row and never another writer's.
		$movePoolRowId = ($movePoolRowAdded && $movePoolRow) ? (int)$movePoolRow['id'] : 0;
		if (!$movePoolRow) {
			fclose($movePoolLock);
			echo '<script type="text/javascript">';
			echo "alert('Kunne ikke flytte filen til pulje.');";
			echo "window.history.back();";
			echo '</script>';
			exit;
		}
		if (!$moveMysql) {
			db_modify("COMMIT", __FILE__ . " linje " . __LINE__);
			// SST-1097: read once more after the COMMIT, as something running at COMMIT (a deferred trigger) can still
			// remove the row; in its own transaction with lock_timeout, so a lock queued behind the move cannot hold it
			// for long. A timeout or a missing row stops before the file moves; a row this attempt committed is found and
			// used by a retry (or removed by the folder sync, as its file never arrived).
			db_modify("BEGIN", __FILE__ . " linje " . __LINE__);
			db_modify("SET LOCAL lock_timeout = '15s'", __FILE__ . " linje " . __LINE__);
			$moveRowCommitted = db_fetch_array(db_select("SELECT id FROM pool_files WHERE filename = '" . db_escape_string($fileName) . "'", __FILE__ . " linje " . __LINE__));
			db_modify("COMMIT", __FILE__ . " linje " . __LINE__);
			if (!$moveRowCommitted) {
				fclose($movePoolLock);
				echo '<script type="text/javascript">';
				echo "alert('Kunne ikke flytte filen til pulje.');";
				echo "window.history.back();";
				echo '</script>';
				exit;
			}
		}
	} else {
		// SST-1097: without a pool_files table (or when the lookup failed) the pool could neither register nor list the
		// file, so the move stops here with the file and the journal row untouched.
		fclose($movePoolLock);
		echo '<script type="text/javascript">';
		echo "alert('Kunne ikke flytte filen til pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}

	// Move the actual file to pulje. SST-1097: a source that is gone by now (removed by another request while this one
	// waited) or a rename that fails is a failed move: only the row this request added is removed again, and the journal
	// row stays.
	if (!file_exists($moveDoc) || !rename($moveDoc, $new)) {
		if ($movePoolRowId) {
			// On PostgreSQL bounded by lock_timeout too; if it runs out, the row stays without a file and the folder sync
			// removes it (docPool.php, rows whose file is gone).
			if (!$moveMysql) {
				db_modify("BEGIN", __FILE__ . " linje " . __LINE__);
				db_modify("SET LOCAL lock_timeout = '15s'", __FILE__ . " linje " . __LINE__);
			}
			db_modify("DELETE FROM pool_files WHERE id = " . (int)$movePoolRowId, __FILE__ . " linje " . __LINE__);
			if (!$moveMysql) {
				db_modify("COMMIT", __FILE__ . " linje " . __LINE__);
			}
		}
		fclose($movePoolLock);
		echo '<script type="text/javascript">';
		echo "alert('Kunne ikke flytte filen til pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}
	fclose($movePoolLock);

	// Call the extraction API to get invoice data
	$extractionSuccess = false;
	$puljePath = dirname($new);
	$extractFilePath = $new;
	
	if (file_exists($extractFilePath) && strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) === 'pdf') {
		// Include the extraction API
		include_once(__DIR__ . '/invoiceExtractionApi.php');
		
		if (function_exists('extractInvoiceData')) {
			$invoiceId = 'move-' . pathinfo($fileName, PATHINFO_FILENAME) . '-' . time();
			// API extraction disabled by user preference
			$extractResult = null;
			
			if ($extractResult !== null) {
				// Update pool_files with extracted data
				$updateFields = [];
				if (!empty($extractResult['amount'])) {
					$updateFields[] = "amount = '". db_escape_string($extractResult['amount']) ."'";
				}
				if (!empty($extractResult['date'])) {
					// Normalize date format (handles Danish months like "17.oktober.2025")
					$dateStr = $extractResult['date'];
					$danishMonths = [
						'januar' => '01', 'jan' => '01',
						'februar' => '02', 'feb' => '02',
						'marts' => '03', 'mar' => '03',
						'april' => '04', 'apr' => '04',
						'maj' => '05',
						'juni' => '06', 'jun' => '06',
						'juli' => '07', 'jul' => '07',
						'august' => '08', 'aug' => '08',
						'september' => '09', 'sep' => '09', 'sept' => '09',
						'oktober' => '10', 'okt' => '10', 'oct' => '10',
						'november' => '11', 'nov' => '11',
						'december' => '12', 'dec' => '12'
					];
					$lowerDate = strtolower($dateStr);
					$foundMonth = false;
					foreach ($danishMonths as $monthName => $monthNum) {
						if (stripos($lowerDate, $monthName) !== false) {
							if (preg_match('/(\d{1,2})[.\s\-]+' . preg_quote($monthName, '/') . '[.\s\-]+(\d{4}|\d{2})/i', $dateStr, $matches)) {
								$day = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
								$year = $matches[2];
								if (strlen($year) == 2) {
									$year = ($year > 50 ? '19' : '20') . $year;
								}
								$dateStr = $year . '-' . $monthNum . '-' . $day;
								$foundMonth = true;
								break;
							}
						}
					}
					if (!$foundMonth) {
						// Try dd.mm.yyyy format
						if (preg_match('/^(\d{1,2})[.\-\/](\d{1,2})[.\-\/](\d{4})$/', $dateStr, $matches)) {
							$dateStr = $matches[3] . '-' . str_pad($matches[2], 2, '0', STR_PAD_LEFT) . '-' . str_pad($matches[1], 2, '0', STR_PAD_LEFT);
						} else {
							$timestamp = strtotime($dateStr);
							if ($timestamp !== false && $timestamp > 0) {
								$dateStr = date('Y-m-d', $timestamp);
							}
						}
					}
					$updateFields[] = "file_date = '". db_escape_string($dateStr) ."'";
				}
				if (!empty($extractResult['vendor'])) {
					$updateFields[] = "subject = '". db_escape_string($extractResult['vendor']) ."'";
				}
				if (!empty($extractResult['invoiceNumber'])) {
					$updateFields[] = "invoice_number = '". db_escape_string($extractResult['invoiceNumber']) ."'";
				}
				if (!empty($extractResult['description'])) {
					$updateFields[] = "description = '". db_escape_string($extractResult['description']) ."'";
				}
				
				if (!empty($updateFields)) {
					$qtxt = "UPDATE pool_files SET ". implode(", ", $updateFields) .", updated = CURRENT_TIMESTAMP WHERE filename = '". db_escape_string($fileName) ."'";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					$extractionSuccess = true;
				}
			}
		}
	}
	
	// Delete from documents database
	$qtxt = "delete from documents where id = '$documentId'";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	
	// Check if there are any remaining documents for this sourceId
	$qtxt = "select id,filename,filepath from documents where source = '$source' and source_id = '$sourceId' order by id limit 1";
	$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
	
	if ($q && ($r = db_fetch_array($q))) {
		// There's another document, redirect to show it
		$nextDoc = "$docFolder/$db/$r[filepath]/$r[filename]";
		$redirectUrl = "documents.php?$params&showDoc=".urlencode($nextDoc);
	} else {
		// No more documents, redirect to docPool to choose a new bilag
		if ($source == 'kassekladde' && isset($kladde_id) && isset($fokus)) {
			// Ensure we redirect to docPool view (openPool=1) with all necessary parameters
			$poolParams = "openPool=1".
				"&kladde_id=".urlencode($kladde_id).
				"&bilag=".urlencode($bilag).
				"&fokus=".urlencode($fokus).
				"&poolFile=".urlencode($poolFile).
				"&docFolder=".urlencode($docFolder).
				"&sourceId=".urlencode($sourceId).
				"&source=".urlencode($source);
			$redirectUrl = "documents.php?$poolParams";
		} else {
			// Fallback: redirect to documents list without showDoc
			$redirectUrl = "documents.php?$params";
		}
	}
	
	echo '<script type="text/javascript">';
	echo "alert('$fileName successfully moved to pool!');";
	echo "window.location.href = '$redirectUrl';";
	echo '</script>';
	exit;
}
?>
