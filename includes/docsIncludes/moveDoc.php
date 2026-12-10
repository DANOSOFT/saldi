<?php
// --- includes/docsIncludes/moveDoc.php --- ver 5.1.1 --- 2026-11-30 ---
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
// 20261130 CL/LH A document moved back to the pool is read by AI scan on the server (poolAutoScan.php) like any other arrival.
//                The reading here had been switched off ($extractResult = null), so it stayed unread until "Opdatér alle"; that dead code is removed.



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

	// Move the actual file to pulje
	if (file_exists($moveDoc) && !file_exists($new)) {
		$moveResult = rename($moveDoc, $new);
		if (!$moveResult) {
			echo '<script type="text/javascript">';
			echo "alert('Kunne ikke flytte filen til pulje.');";
			echo "window.history.back();";
			echo '</script>';
			exit;
		}
	} elseif (file_exists($new)) {
		// File already exists in pulje
		echo '<script type="text/javascript">';
		echo "alert('Filen findes allerede i pulje.');";
		echo "window.history.back();";
		echo '</script>';
		exit;
	}
	
	// Insert into pool_files database table
	$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'pool_files'";
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$baseName = pathinfo($fileName, PATHINFO_FILENAME);
		$fileDate = date("Y-m-d H:i:s");
		
		// Check if entry already exists
		$qtxt = "SELECT id FROM pool_files WHERE filename = '". db_escape_string($fileName) ."'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			// MB-42: the hash is stored here too, so no writer leaves content_sha256 NULL and the
			// pool can recognise this bilag if the same file arrives again under another name.
			$moveContentHash = poolContentHashColumnExists() ? poolContentHashForFile($new) : '';
			$moveContentHashColumn = ($moveContentHash) ? ', content_sha256' : '';
			$moveContentHashSql = ($moveContentHash) ? ", '" . db_escape_string($moveContentHash) . "'" : '';
			$qtxt = "INSERT INTO pool_files (filename, subject, account, amount, file_date, invoice_number, description" . $moveContentHashColumn . ") VALUES (
				'". db_escape_string($fileName) ."',
				'". db_escape_string($baseName) ."',
				'',
				'',
				'". db_escape_string($fileDate) ."',
				'',
				''" . $moveContentHashSql . "
			)";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}
	
	// The row is queued for AI scan by the database (pool_files.scan_queued, poolAutoScan.php): the pool page this
	// redirects to, or the next kassekladde, reads it on the server after its answer, so this request doesn't wait for the service.
	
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
