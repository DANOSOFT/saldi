<?php
// --- includes/docsIncludes/extractInvoiceHandler.php ---
// AJAX handler for invoice extraction from pool files
// ----------------------------------------------------------------------
// 20260910 CL/SZ SST-777: validate the suggested account against kontoplan before saving,
//                 and skip an automatic re-extraction save that would overwrite a field
//                 the user already corrected by hand (manually_edited).
// 20260910 SZ SST-777 (CodeRabbit): manually_edited came back from Postgres as "f", which
//                 !empty() treated as true - every row read as manually edited. Check
//                 explicit truthy values instead. Also closed the race where a manual save
//                 landing between the read and an automatic save's write got overwritten:
//                 the automatic UPDATE's WHERE clause now itself requires
//                 manually_edited = false, and skipped:true is reported if it loses that race.
// 20260909 CDX/MJ SST-775 Moved normalizeDateFormat() to poolDateNormalizer.php so the date
//             handling is testable - this file connects to a database and exits when included.
//             Behaviour is unchanged here; the fixes live in that file.
// 20260922 CL/LAH Leverandørforslag fra AI-scan: 'extract' now also returns the seller's
//             CVR/IBAN/bank details and a server-side kreditor match (vendorMatch); 'save'
//             re-runs the match from the posted identity fields (vendorScan=1) and stores
//             the pool_files.vendor_* columns. Match logic lives in poolVendorMatcher.php.
// 20260922 CL/LAH A fatal is reported as a JSON error instead of an empty body; the vendor
//             match is wrapped so it can never fail the scan; JSON_INVALID_UTF8_SUBSTITUTE
//             on the responses because legacy adresser rows can hold non-UTF-8 bytes.
// 20260923 CL/LAH Output stays buffered until shutdown, so a warning, a late fatal or
//             db_query.php's alert() can no longer corrupt the JSON (Astra review). The buffer
//             is never closed early, so this also covers the session/db checks at startup.
// 20260923 CL/NTR The non-JSON fallback no longer echoes the raw error/alert text to the
//             client (CodeRabbit); it now sends a short random ref id and logs the full
//             reason against that same id, so the incident can still be found in the log.
//
// 20260914 CDX/LH Share atomic metadata saves and reject stale confirmations.
// 20260930 CL/SZ SST-777 (CodeRabbit): an automatic save right after upload always 409'd
//             because the pool_files row didn't exist yet (syncPuljeFilesToDatabase() only
//             runs on the next page load) - insert the same minimal row the sync would, but
//             only for an automatic save and only when the file is actually on disk. Also
//             guarded the vendor UPDATE that runs after poolMetadataSave() commits with an
//             atomic manually_edited check, so a manual correction landing in between can't
//             be overwritten by the still-in-flight automatic request's vendor match.
// 20261003 CL/SZ SD-717: actions 'archive' and 'restore' ("Arkivér" / "Gendan") through poolArchiveSet(), written to audit_log.
//             The user is taken from the session's online row, as the company is.
// 20261003 CL/SZ SD-722 'extract' stores the document's snapshot (the service's answer and the normalised values) on its pool row, once (poolCapture.php).
// 20261004 LOE Register automatic-save fallback rows with a stored-file hash.
// 20261006 CL/SZ SD-717 (CodeRabbit) $brugernavn was escaped here and again by audit_log_write(), which double-escaped a name
//             with an apostrophe (audit_log.brugernavn stored '' where the name had a single '). Kept raw; only escaped at the query below.
// 20261130 CL/MMR SST-930 (CodeRabbit) With activeOnly=1 (the automatic readings) 'extract' does not read an archived document and answers archived: true.
//                 'save' skips an archived document under the row lock (poolMetadataSave()).
//                 The snapshot of an automatic reading is not stored once the document is archived (poolCaptureStore()).
//                 The 'extract' and 'save' branches are the named handlers extractInvoiceActionExtract() and extractInvoiceActionSave().
//
// Set JSON response header FIRST
header('Content-Type: application/json');

// Start output buffering to capture any unwanted output
ob_start();

// Every response of this handler must be one JSON document. A fatal error, a warning printed
// with display_errors on, or db_query.php's alert() on a failed query would otherwise reach
// the browser as an empty or non-JSON body ("Unexpected end of JSON input", seen on ssl3
// 2026-09-22). All output stays buffered until shutdown; if the buffer is not valid JSON by
// then, it is replaced by a JSON error naming the cause, which is also written to the log.
register_shutdown_function(function () {
	$error = error_get_last();
	$fatal = $error !== null && in_array($error['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR), true);
	$out = '';
	while (ob_get_level() > 0) $out = ob_get_clean() . $out;
	$trimmed = trim($out);
	if (!$fatal && $trimmed !== '') {
		json_decode($trimmed);
		if (json_last_error() === JSON_ERROR_NONE) {
			echo $trimmed;
			return;
		}
		// Valid JSON with stray output in front of it (a warning, a debug echo): send the JSON.
		$jsonStart = strrpos($trimmed, '{"success"');
		if ($jsonStart !== false) {
			$tail = substr($trimmed, $jsonStart);
			json_decode($tail);
			if (json_last_error() === JSON_ERROR_NONE) {
				error_log("extractInvoiceHandler: stray output before JSON: " . substr(strip_tags(substr($trimmed, 0, $jsonStart)), 0, 500));
				echo $tail;
				return;
			}
		}
	}
	if ($fatal) {
		$reason = basename($error['file']) . ':' . $error['line'] . ' ' . $error['message'];
	} elseif ($trimmed === '') {
		$reason = 'tomt svar';
	} elseif (preg_match('#alert\((["\'])(.*?)\1\)#s', $trimmed, $alertMatch)) {
		// db_query.php's alert() after a failed query: its text is the user-facing message.
		$reason = $alertMatch[2];
		error_log("extractInvoiceHandler: output before alert: " . substr(strip_tags($trimmed), 0, 500));
	} else {
		$reason = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($trimmed), ENT_QUOTES, 'UTF-8')));
	}
	$errorId = substr(bin2hex(random_bytes(4)), 0, 8);
	error_log("extractInvoiceHandler: non-JSON response replaced [$errorId]: " . substr($reason, 0, 500));
	echo json_encode(array('success' => false, 'error' => "Serverfejl (ref: $errorId) - kontakt support"), JSON_INVALID_UTF8_SUBSTITUTE);
});

// Start session so the tenant db can be resolved from it below - a POSTed
// db name must never be trusted directly (it would let a tampered request
// read/write/delete another tenant's pool documents; see SST-776).
@session_start();
$s_id = session_id();

// Include database connection
include_once(__DIR__ . "/../connect.php");
include_once(__DIR__ . "/poolAmountNormalizer.php");
require_once __DIR__ . "/poolUpload.php";
require_once __DIR__ . "/poolPaths.php";
include_once(__DIR__ . "/poolDateNormalizer.php");
require_once __DIR__ . "/poolMetadata.php";
require_once __DIR__ . "/../std_func.php";
include_once(__DIR__ . "/poolVendorMatcher.php");

// Resolve the tenant db from the session's online-table entry, same pattern
// as includes/_docPoolData.php and includes/online.php - never from $_POST['db'].
$qtxt = "select db, regnskabsaar, language_id, brugernavn, revisor from online where session_id = '" . db_escape_string($s_id) . "' order by logtime desc limit 1";
$onlineRow = db_fetch_array(db_select($qtxt, __FILE__ . " line " . __LINE__));
$db = trim($onlineRow['db'] ?? '');
$regnaar = (int)($onlineRow['regnskabsaar'] ?? 0);
$sprog_id = (int)($onlineRow['language_id'] ?? 1);

if (empty($db)) {
	ob_clean();
	echo json_encode(['success' => false, 'error' => 'Session udløbet - log ind igen']);
	exit;
}

// Validate db name (only allow alphanumeric and underscore)
if (!preg_match('/^[a-zA-Z0-9_]+$/', $db)) {
	ob_clean();
	echo json_encode(['success' => false, 'error' => 'Ugyldig database navn']);
	exit;
}

// Connect to the session's own database
global $sqhost, $squser, $sqpass;
$connection = db_connect($sqhost, $squser, $sqpass, $db, __FILE__ . " line " . __LINE__);

if (!$connection) {
	ob_clean();
	echo json_encode(['success' => false, 'error' => 'Kunne ikke forbinde til database: ' . $db]);
	exit;
}

// Include the extraction API
include_once(__DIR__ . "/invoiceExtractionApi.php");
include_once(__DIR__ . "/poolCapture.php");

// Discard any buffered output from includes but keep buffering until shutdown (see the
// shutdown handler at the top) so nothing can reach the browser outside the JSON response.
ob_clean();

/**
 * Match the vendor identity of a scanned invoice against the tenant's kreditorer.
 * Two database reads (adresser art='K' and the tenant's own CVR from art='S'), no API calls.
 *
 * @param array{name?:string|null,cvr?:string|null,iban?:string|null,bank_reg?:string|null,bank_konto?:string|null,customerCvr?:string|null} $identity
 * @return array See poolVendorMatch().
 */
function extractInvoiceMatchVendor(array $identity) {
	try {
		return extractInvoiceMatchVendorUnsafe($identity);
	} catch (Throwable $e) {
		// The match is a bonus on top of the scan; never let it take the scan down.
		error_log("extractInvoiceHandler vendor match failed: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine());
		return null;
	}
}

function extractInvoiceMatchVendorUnsafe(array $identity) {
	$ownCvr = poolVendorLoadOwnCvr();
	// The buyer's CVR on the invoice is a second way to know which number is not the seller's.
	$customerCvr = normalizePoolVendorCvr($identity['customerCvr'] ?? null);
	if ($customerCvr !== null && $ownCvr === null) $ownCvr = $customerCvr;
	$vendorCvr = normalizePoolVendorCvr($identity['cvr'] ?? null);
	if ($vendorCvr !== null && $customerCvr !== null && $vendorCvr === $customerCvr) $identity['cvr'] = null;
	return poolVendorMatch($identity, poolVendorLoadIndex(), array('ownCvr' => $ownCvr, 'nameScan' => 'full'));
}


/**
 * Whether an automatic reading must leave this document alone because it is archived (SST-930).
 * "Opdatér alle" and the reading of documents that came by mail send activeOnly=1; the row's own scan icon does not.
 *
 * @param array<string, mixed>|false|null $metadata The document's pool_files row, if it has one.
 * @param bool $activeOnly Whether the request asked for active documents only.
 * @return bool True when the row is archived and only active documents were asked for.
 */
function extractInvoiceSkipArchived($metadata, bool $activeOnly): bool {
	return $activeOnly && is_array($metadata) && trim((string)($metadata['archived'] ?? '')) !== '';
}

// Get action and poolFile from POST
$action = isset($_POST['action']) ? $_POST['action'] : '';
// SST-930: the automatic readings ("Opdatér alle", the reading of documents that came by mail) only read and save a document
// that is not archived. The row's own scan icon does not send it.
$activeOnly = ($_POST['activeOnly'] ?? '') === '1';
$poolFile = isset($_POST['poolFile']) ? $_POST['poolFile'] : '';

if (!is_string($poolFile) || $poolFile === '') {
	echo json_encode(['success' => false, 'error' => 'Ingen fil angivet']);
	exit;
}

// poolFile must be a bare filename - reject any path component so a
// tampered value can't escape the tenant's own pulje directory (SST-776).
if ($poolFile !== basename($poolFile) || $poolFile === '.' || $poolFile === '..') {
	echo json_encode(['success' => false, 'error' => 'Ugyldigt filnavn']);
	exit;
}

// Get docFolder from POST, but only accept the same fixed values
// documents.php itself ever assigns to $docFolder - a POSTed path is not
// trusted for directory traversal (SST-776). Without a usable value the
// installation's own folder is detected (owncloud, bilag or documents), not
// bilag blindly - the other two layouts would look in a folder that is empty.
$detectedDocFolder = '../' . poolDocFolderName();
$requestedDocFolder = isset($_POST['docFolder']) ? $_POST['docFolder'] : $detectedDocFolder;
$allowedDocFolders = ['../owncloud', '../bilag', '../documents'];
$docFolder = in_array($requestedDocFolder, $allowedDocFolders, true) ? $requestedDocFolder : $detectedDocFolder;

// Build full path to the pool file using the same path structure as docPool.php
// docFolder is relative to the includes/ directory (e.g., "../bilag")
// Since this handler is in includes/docsIncludes/, we need to go up one level first
$puljePath = "../" . $docFolder . "/$db/pulje";

// Normalize the path to handle potential double-slashes
$puljePath = preg_replace('#/+#', '/', $puljePath);

$filePath = "$puljePath/$poolFile";

// If file not found, try alternate path constructions
if (!file_exists($filePath)) {
	error_log("extractInvoiceHandler: File not found at primary path: $filePath. Trying alternates...");
	
	$altPaths = [
		$docFolder . "/$db/pulje/$poolFile",           // Without the extra ../
		'../../' . poolDocFolderName() . "/$db/pulje/$poolFile",  // This installation's own folder
	];
	
	foreach ($altPaths as $alt) {
		$alt = preg_replace('#/+#', '/', $alt); // Normalize
		if (file_exists($alt)) {
			$filePath = $alt;
			$puljePath = dirname($alt);
			error_log("extractInvoiceHandler: Found file at alternate path: $alt");
			break;
		}
	}
}

// Action: extract - Call the invoice extraction API
/**
 * Action 'extract': reads the document with the extraction API, stores its snapshot (SD-722) and answers what was read.
 * Named handler (SST-930); the body is the former inline branch.
 *
 * @param string $poolFile   The document's file name in the pool folder.
 * @param string $filePath   Its path on disk.
 * @param bool   $activeOnly An automatic reading: an archived document is not read, and no snapshot is stored once it is archived.
 * @return never Answers the JSON and ends the request.
 */
function extractInvoiceActionExtract(string $poolFile, string $filePath, bool $activeOnly) {
	$metadata = db_fetch_array(db_select("SELECT * FROM pool_files WHERE filename = '" . db_escape_string($poolFile) . "'", __FILE__ . ' line ' . __LINE__));
	$metadataVersion = $metadata ? poolMetadataVersion($metadata) : null;
	if (extractInvoiceSkipArchived($metadata, $activeOnly)) {
		echo json_encode(['success' => false, 'archived' => true, 'error' => 'Arkiveret: ' . $poolFile], JSON_INVALID_UTF8_SUBSTITUTE);
		exit;
	}
	// Check if file exists
	if (!file_exists($filePath)) {
		echo json_encode(['success' => false, 'error' => 'Fil ikke fundet: ' . $poolFile]);
		exit;
	}
	
	// Generate invoice ID from filename
	$baseName = pathinfo($poolFile, PATHINFO_FILENAME);
	$invoiceId = 'pool-' . $baseName . '-' . time();
	
	// Call the extraction API
	$result = extractInvoiceData($filePath, $invoiceId);
	
	if ($result !== null) {
		// Normalize date format (handles Danish months like "17.oktober.2025")
		$normalizedDate = isset($result['date']) ? normalizeDateFormat($result['date']) : null;
		
		$vendorMatch = extractInvoiceMatchVendor(array(
			'name' => $result['vendor'] ?? null,
			'cvr' => $result['vendorCvr'] ?? null,
			'iban' => $result['vendorIban'] ?? null,
			'bank_reg' => $result['vendorBankReg'] ?? null,
			'bank_konto' => $result['vendorBankKonto'] ?? null,
			'customerCvr' => $result['customerCvr'] ?? null,
		));

		// SD-722: what was read, kept before anything is saved or corrected. Never fails the extraction.
		try {
			poolCaptureStore($poolFile, $filePath, poolCaptureSnapshot($result, $GLOBALS['invoiceExtractionLastRaw'] ?? null, $vendorMatch), $GLOBALS['invoiceExtractionLastRaw'] ?? null, $activeOnly);
		} catch (Throwable $e) {
			error_log("extractInvoiceHandler capture snapshot for $poolFile failed: " . $e->getMessage());
		}

		echo json_encode([
			'success' => true,
			'version' => $metadataVersion,
			'data' => [
				'amount' => $result['amount'] ?? null,
				'date' => $normalizedDate,
				'vendor' => $result['vendor'] ?? null,
				'invoiceNumber' => $result['invoiceNumber'] ?? null,
				'description' => $result['description'] ?? null,
				'currency' => $result['currency'] ?? null,
				'vendorCvr' => $result['vendorCvr'] ?? null,
				'vendorIban' => $result['vendorIban'] ?? null,
				'vendorBankReg' => $result['vendorBankReg'] ?? null,
				'vendorBankKonto' => $result['vendorBankKonto'] ?? null,
				'customerCvr' => $result['customerCvr'] ?? null,
				'vendorMatch' => $vendorMatch
			]
		], JSON_INVALID_UTF8_SUBSTITUTE);
	} else {
		echo json_encode(['success' => false, 'error' => 'Kunne ikke udtrække data fra fakturaen']);
	}
	exit;
}
if ($action === 'extract') {
	extractInvoiceActionExtract($poolFile, $filePath, $activeOnly);
}

// Action: save - Save extracted data to the database
/**
 * Action 'save': saves the read or corrected fields through poolMetadataSave() and, for a scan, the kreditor match.
 * Named handler (SST-930); the body is the former inline branch.
 *
 * @param string $poolFile   The document's file name in the pool folder.
 * @param string $filePath   Its path on disk.
 * @param bool   $activeOnly An automatic save that leaves an archived document alone.
 * @return never Answers the JSON and ends the request.
 */
function extractInvoiceActionSave(string $poolFile, string $filePath, bool $activeOnly) {
	global $db, $regnaar, $sprog_id;
	$input = [];
	foreach (['newSubject' => 'subject', 'newAccount' => 'account', 'newAmount' => 'amount',
		'newDate' => 'file_date', 'newInvoiceNumber' => 'invoice_number',
		'newDescription' => 'description', 'newCurrency' => 'currency'] as $requestKey => $field) {
		if (array_key_exists($requestKey, $_POST)) {
			$input[$field] = $_POST[$requestKey];
		}
	}
	try {
		$version = $_POST['poolVersion'] ?? null;
		if ($version !== null && !is_string($version)) {
			throw new InvalidArgumentException('Invalid version', 422);
		}
		$manual = ($_POST['manual'] ?? '') === '1';
		// 20260930 SZ (CodeRabbit): the automatic save right after an upload runs before
		// syncPuljeFilesToDatabase() ever sees the new file (that only runs once per page
		// load, on the next visit) - so poolMetadataSave() always found no row and 409'd,
		// silently skipping metadata/vendor match for every freshly uploaded file. Insert the
		// same minimal row the sync would, only when the file genuinely exists on disk and
		// only for an automatic save - a manual save still 409s on a missing row exactly as
		// before, so a stale tab still cannot recreate a deleted/moved document.
		if (!$manual && file_exists($filePath)) {
			poolUploadEnsureSchema();
			if (!db_fetch_array(db_select("SELECT id FROM pool_files WHERE filename = '" . db_escape_string($poolFile) . "'", __FILE__ . ' line ' . __LINE__))) {
				poolUploadRegisterFile($filePath);
			}
		}

		$result = poolMetadataSave($poolFile, $input, $manual, $version, $regnaar, $activeOnly);

		// Vendor identity is only (re)matched when the caller is one of the scanning paths
		// (vendorScan=1); a plain metadata save/correction leaves the vendor_* columns
		// untouched. Best-effort, like the rest of this handler - a failed or skipped match
		// never fails the save itself, it just reports vendor: null.
		// 20260924 SZ SST-777 (CodeRabbit): skip the rematch when poolMetadataSave() itself
		// skipped (the row is manually_edited and this was an automatic re-extraction) - it
		// would otherwise match on the stale OCR $_POST['newSubject'] and overwrite vendor_*
		// with a vendor that disagrees with the user's kept correction.
		$vendorMatch = null;
		if (($_POST['vendorScan'] ?? '') === '1' && empty($result['skipped'])) {
			if (!poolVendorColumnsExist()) {
				// Migration not applied on this tenant yet: the ordinary fields are already
				// saved above; the file is matched on the next scan or when the pool opens
				// after the columns exist.
				error_log("extractInvoiceHandler: pool_files.vendor_* columns missing on $db - vendor match skipped for $poolFile");
			} else {
				$vendorMatch = extractInvoiceMatchVendor(array(
					'name' => $_POST['newSubject'] ?? '',
					'cvr' => $_POST['newVendorCvr'] ?? '',
					'iban' => $_POST['newVendorIban'] ?? '',
					'bank_reg' => $_POST['newVendorBankReg'] ?? '',
					'bank_konto' => $_POST['newVendorBankKonto'] ?? '',
					'customerCvr' => $_POST['newCustomerCvr'] ?? '',
				));
				if ($vendorMatch !== null) {
					// 20260930 SZ (CodeRabbit): this UPDATE runs after poolMetadataSave()'s own
					// transaction has already committed, so the manually_edited check it did
					// there can be stale by the time this runs - a manual save can land in
					// between and flip the flag to true. For a non-manual request, require the
					// row to still be unedited atomically in the WHERE clause itself; a manual
					// request (which owns the correction being scanned) is unrestricted.
					$vendorGuard = $manual ? '' : ' AND (manually_edited IS NULL OR manually_edited = false)';
					db_modify(
						"UPDATE pool_files SET " . poolVendorUpdateSql($vendorMatch) . " WHERE filename = '" . db_escape_string($poolFile) . "'" . $vendorGuard,
						__FILE__ . " linje " . __LINE__
					);
				}
			}
		}

		$result['vendor'] = $vendorMatch;
		echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
	} catch (RuntimeException | InvalidArgumentException $error) {
		$status = $error->getCode() === 409 ? 409 : 422;
		http_response_code($status);
		$message = $status === 409
			? findtekst('5253|Dokumentet er ændret. Genindlæs det før du gemmer.', $sprog_id)
			: findtekst('5254|Kontrollér konto, beløb og dato. Ingen ændringer er gemt.', $sprog_id);
		echo json_encode(['success' => false, 'error' => $message]);
	}
	exit;
}
if ($action === 'save') {
	extractInvoiceActionSave($poolFile, $filePath, $activeOnly);
}

// Action: archive / restore - "Arkivér" / "Gendan". The file stays in the pool folder; only pool_files.archived changes.
if ($action === 'archive' || $action === 'restore') {
	require_once __DIR__ . '/poolArchive.php';
	// audit_log_write() reads the user from these, as online.php sets them on a normal page
	$brugernavn = (string)($onlineRow['brugernavn'] ?? '');
	$bruger_id = null;
	if (!empty($onlineRow['revisor'])) {
		$bruger_id = -1;
	} elseif ($brugernavn !== '') {
		$userRow = db_fetch_array(db_select("select id from brugere where brugernavn = '" . db_escape_string($brugernavn) . "'", __FILE__ . " linje " . __LINE__));
		$bruger_id = $userRow ? (int)$userRow['id'] : null;
	}
	if (!poolArchiveReady()) {
		echo json_encode(['success' => false, 'error' => findtekst('5340|Arkivet er ikke klar. Log ud og ind igen.', $sprog_id)]);
		exit;
	}
	$result = poolArchiveSet([$poolFile], $action === 'archive', $bruger_id);
	echo json_encode(['success' => true, 'changed' => count($result['changed']), 'skipped' => count($result['skipped'])]);
	exit;
}

// Action: delete - Delete a pool file and its .info file
if ($action === 'delete') {
	$baseName = pathinfo($poolFile, PATHINFO_FILENAME);
	$ext = pathinfo($poolFile, PATHINFO_EXTENSION);
	
	$pdfPath = "$puljePath/$poolFile";
	$infoPath = "$puljePath/$baseName.info";
	
	$deletedPdf = false;
	$deletedInfo = false;
	
	// Delete the PDF file
	if (file_exists($pdfPath)) {
		if (unlink($pdfPath)) {
			$deletedPdf = true;
		} else {
			echo json_encode(['success' => false, 'error' => 'Kunne ikke slette fil: ' . $poolFile]);
			exit;
		}
	} else {
		// File doesn't exist, consider it deleted
		$deletedPdf = true;
	}
	
	// Delete the .info file if it exists
	if (file_exists($infoPath)) {
		if (unlink($infoPath)) {
			$deletedInfo = true;
		}
		// Don't fail if .info can't be deleted, it's not critical
	}
	
	// Remove from database if pool_files table exists
	$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'pool_files'";
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$qtxt = "DELETE FROM pool_files WHERE filename = '". db_escape_string($poolFile) ."'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
	
	echo json_encode(['success' => true, 'deletedPdf' => $deletedPdf, 'deletedInfo' => $deletedInfo]);
	exit;
}

// Unknown action
echo json_encode(['success' => false, 'error' => 'Ukendt handling: ' . $action]);
