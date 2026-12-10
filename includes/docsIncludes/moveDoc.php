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

	if (file_exists($new)) {
		// File already exists in pulje
		echo '<script type="text/javascript">';
		echo "alert('Filen findes allerede i pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}

	// Insert into pool_files database table, before the file moves: if the INSERT fails, db_modify() stops here with
	// the file and the journal row untouched; if the move fails, the row this request added is removed again.
	$movePoolRowAdded = false;
	$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'pool_files'";
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$baseName = pathinfo($fileName, PATHINFO_FILENAME);
		$fileDate = date("Y-m-d H:i:s");
		
		// Check if entry already exists
		$qtxt = "SELECT id FROM pool_files WHERE filename = '". db_escape_string($fileName) ."'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			// MB-42: the hash is stored here too, so no writer leaves content_sha256 NULL and the
			// pool can recognise this bilag if the same file arrives again under another name.
			// SST-1097: hashed at its current place, as the row is written before the move (same content).
			$moveHashSource = file_exists($moveDoc) ? $moveDoc : $new;
			$moveContentHash = poolContentHashColumnExists() ? poolContentHashForFile($moveHashSource) : '';
			$moveContentHashColumn = ($moveContentHash) ? ', content_sha256' : '';
			$moveContentHashSql = ($moveContentHash) ? ", '" . db_escape_string($moveContentHash) . "'" : '';
			// SST-1097: a row another writer outside the lock (e.g. poolCapture.php) added meanwhile is kept, as in
			// poolUploadRegisterFile(). PostgreSQL only names (filename) when a key can serve it (the rules of
			// ensurePoolFilesSchema()'s check: valid, whole, one-column unique index on filename, and no deferrable
			// constraint on filename, which ON CONFLICT would pick and refuse); a session that logged in before the
			// login repair added the key inserts as before, still under the lock. MySQL's clause needs no key.
			if (in_array($db_type, array('mysql', 'mysqli'), true)) {
				$moveConflict = ' ON DUPLICATE KEY UPDATE id = id';
			} else {
				$moveFilenameAttnum = "(SELECT attnum FROM pg_attribute WHERE attrelid = t.oid AND attname = 'filename' AND NOT attisdropped)";
				$qtxt = "SELECT 1 AS usable FROM pg_class t JOIN pg_namespace n ON n.oid = t.relnamespace
					WHERE t.relname = 'pool_files' AND n.nspname = current_schema()
					AND EXISTS (SELECT 1 FROM pg_index i WHERE i.indrelid = t.oid AND i.indisunique AND i.indisvalid AND i.indnkeyatts = 1
						AND i.indpred IS NULL AND i.indexprs IS NULL AND i.indkey[0] = $moveFilenameAttnum
						AND NOT EXISTS (SELECT 1 FROM pg_constraint c WHERE c.conindid = i.indexrelid AND c.condeferrable))
					AND NOT EXISTS (SELECT 1 FROM pg_constraint c WHERE c.conrelid = t.oid AND c.contype IN ('u', 'x') AND c.condeferrable
						AND array_length(c.conkey, 1) = 1 AND c.conkey[1] = $moveFilenameAttnum)";
				$moveConflict = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)) ? ' ON CONFLICT (filename) DO NOTHING' : '';
			}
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
	}

	// Move the actual file to pulje
	if (file_exists($moveDoc)) {
		$moveResult = rename($moveDoc, $new);
		if (!$moveResult) {
			if ($movePoolRowAdded) {
				db_modify("DELETE FROM pool_files WHERE filename = '" . db_escape_string($fileName) . "'", __FILE__ . " linje " . __LINE__);
			}
			echo '<script type="text/javascript">';
			echo "alert('Kunne ikke flytte filen til pulje.');";
			echo "window.history.back();";
			echo '</script>';
			exit;
		}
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
