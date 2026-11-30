<?php
// --- includes/docsIncludes/invoiceExtractionApi.php -----
// Helper functions for invoice extraction API integration
//
// 20260910 CDX/PHR Enable local UBL XML invoice upload and extraction.
// 20260922 CL/LAH Leverandørforslag fra AI-scan: return the seller's CVR/VAT number, IBAN and
//                  reg.nr./kontonr. plus the buyer's CVR (vendorCvr, vendorIban, vendorBankReg,
//                  vendorBankKonto, customerCvr) from both the extract-invoice API and UBL XML,
//                  so extractInvoiceHandler.php can match the vendor against kreditorer.
// 20260922 CL/LAH The extraction service moved from ai.saldi.dk to https://wuweiworkai.com
//                  (same container, same key). The URL is now read from settings
//                  (var_grp 'app_api', var_name 'extract_url', global db) with that host as the
//                  default, so the next move is a settings row instead of a code change.
// 20260922 CL/LAH UBL line names that are only punctuation (".") no longer end up in description.
// 20260922 NTR - disallow http urls in invoiceExtractionApiResolveUrl() to avoid sending invoice data over unencrypted HTTP.
//                This shouldn't be a problem, since we only have https calls and it's a setting that's not accessable to the user.
// 20261003 CL/SZ SD-722 extractInvoiceData() keeps what the extraction itself returned in $GLOBALS['invoiceExtractionLastRaw']: the service's decoded answer, or for UBL XML array('source' => 'ubl', 'values' => ...).
//                The pool stores it as the document's snapshot (poolCapture.php); the return value is unchanged.
// 20261124 CL/LH The service's invoice_date goes through poolExtractedDate(): "21 11 26" is read day-first, and a date read year-first (2021-11-26 for a receipt uploaded 2026-11-24) gets its day-first reading.
// 20261128 LH Stop passing file mtime to poolExtractedDate(): valid year-first ISO dates are kept as read instead of swapped against the upload date.
// 20261130 CL/LH An extraction that reads nothing writes one line to the PHP error log with the tenant, the HTTP code and the reason (invoiceExtractionApiLogFailure(): "Invoice extraction failed: tenant=... http=... reason=..."), so failures can be counted per tenant.
//                A 200 answer with nothing in it (or only empty strings) was not logged at all.
//                The line holds no file name and no response body, which can hold the document's own data, only an error answer's JSON reason.
//                invoice_number and invoice_description are taken only as text: "null", "n/a" or a list is not a fakturanr.

require_once __DIR__ . '/poolDateNormalizer.php';

function invoiceExtractionApiResolveApiKey() {
	if (!function_exists('db_select') || !function_exists('db_fetch_array')) {
		error_log("Invoice extraction API key lookup is unavailable");
		return null;
	}

	$qtxt = "SELECT var_value FROM settings WHERE var_name = 'apikey' AND var_grp = 'app_api'";
	$query = db_select($qtxt, __FILE__ . " linje " . __LINE__, true);
	if (!$query || !($row = db_fetch_array($query))) return null;

	$apiKey = trim($row['var_value'] ?? '');
	return $apiKey !== '' ? $apiKey : null;
}

/**
 * Endpoint of the extract-invoice service. Overridable per install through the global
 * settings row var_grp='app_api', var_name='extract_url' (next to the 'apikey' row);
 * only https values are honoured.
 * note: setting is not a user-facing setting, so it can't be changed by the user.
 *
 * @return string
 */
function invoiceExtractionApiResolveUrl() {
	$default = 'https://wuweiworkai.com/extract-invoice';
	if (!function_exists('db_select') || !function_exists('db_fetch_array')) return $default;

	$qtxt = "SELECT var_value FROM settings WHERE var_name = 'extract_url' AND var_grp = 'app_api'";
	$query = db_select($qtxt, __FILE__ . " linje " . __LINE__, true);
	if (!$query || !($row = db_fetch_array($query))) return $default;

	$url = trim($row['var_value'] ?? '');
	// https only: the transport sends the API key and the invoice with every request.
	return preg_match('#^https://#i', $url) ? $url : $default;
}

function invoiceExtractionApiCurlTransport($apiUrl, $headers, $body, $options) {
	if (!function_exists('curl_init')) {
		return array('response' => false, 'http_code' => 0, 'error' => 'cURL is not available', 'errno' => 0);
	}

	$ch = curl_init($apiUrl);
	if (!$ch) {
		return array('response' => false, 'http_code' => 0, 'error' => 'Failed to initialize cURL', 'errno' => 0);
	}

	curl_setopt_array($ch, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $body,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_CONNECTTIMEOUT => $options['connect_timeout'],
		CURLOPT_TIMEOUT => $options['timeout']
	));

	$response = curl_exec($ch);
	$result = array(
		'response' => $response,
		'http_code' => curl_getinfo($ch, CURLINFO_HTTP_CODE),
		'error' => curl_error($ch),
		'errno' => curl_errno($ch)
	);
	curl_close($ch);

	return $result;
}

/**
 * Logs an extraction that returned nothing, as one line that can be counted per tenant and reason:
 * "Invoice extraction failed: tenant=<db> http=<code> reason=<reason> detail=<text>".
 * No file name and no response body: both can hold the document's own data.
 *
 * @param string $reason Short code: no_api_key, transport, timeout, curl_error, http_error, invalid_json, status, empty_result.
 * @param int $httpCode The service's HTTP code, 0 when no answer came.
 * @param string $detail A short reason from the transport or the service (an error code or status), cut to 120 characters on one line.
 * @return string The line written.
 */
function invoiceExtractionApiLogFailure($reason, $httpCode, $detail = '') {
	$tenant = isset($GLOBALS['db']) && is_scalar($GLOBALS['db']) && trim((string) $GLOBALS['db']) !== '' ? trim((string) $GLOBALS['db']) : '-';
	// One line of printable text: control characters (a newline, a terminal escape) become spaces
	$oneLine = function ($value, $length) {
		return substr(trim(preg_replace('/[\x00-\x20\x7f]+/', ' ', (string) $value)), 0, $length);
	};
	$line = 'Invoice extraction failed: tenant=' . $oneLine($tenant, 64) . ' http=' . (int) $httpCode . ' reason=' . $oneLine($reason, 40);
	if (trim((string) $detail) !== '') $line .= ' detail=' . $oneLine($detail, 120);
	error_log($line);
	return $line;
}

/**
 * The reason an error answer gives in its JSON (error, message or detail), without the rest of the body.
 *
 * @param mixed $response The raw response body.
 * @return string The reason, or ''.
 */
function invoiceExtractionApiErrorReason($response) {
	$decoded = is_string($response) ? json_decode($response, true) : null;
	if (!is_array($decoded)) return '';
	foreach (array('error', 'message', 'detail') as $key) {
		if (isset($decoded[$key]) && is_scalar($decoded[$key])) return (string) $decoded[$key];
	}
	return '';
}

/**
 * A text field the service returned, or null for nothing: a list, an empty string or a "null"/"n/a" placeholder.
 *
 * @param array $extractedData The service's extracted_data.
 * @param string $key Field name.
 * @return string|null
 */
function invoiceExtractionApiText(array $extractedData, $key) {
	if (!isset($extractedData[$key]) || !is_scalar($extractedData[$key]) || is_bool($extractedData[$key])) return null;
	$value = trim((string) $extractedData[$key]);
	return ($value === '' || in_array(strtolower($value), array('null', 'none', 'n/a', 'unknown'), true)) ? null : $value;
}

function invoiceExtractionApiDependencies() {
	global $invoiceExtractionApiDependencies;
	return is_array($invoiceExtractionApiDependencies ?? null) ? $invoiceExtractionApiDependencies : array();
}

/**
 * Extract standard invoice fields from an OIOUBL or Peppol UBL XML document.
 *
 * @param string $filePath Full path to the XML document.
 * @return array{
 *   amount: string|null,
 *   date: string|null,
 *   vendor: string|null,
 *   invoiceNumber: string|null,
 *   description: string|null,
 *   currency: string|null,
 *   vendorCvr: string|null,        Seller's CompanyID (PartyTaxScheme, else PartyLegalEntity), as written.
 *   vendorIban: string|null,       PayeeFinancialAccount/ID when it is an IBAN.
 *   vendorBankReg: string|null,    FinancialInstitutionBranch/ID for a Danish reg.nr./kontonr. account.
 *   vendorBankKonto: string|null,  PayeeFinancialAccount/ID when it is not an IBAN.
 *   customerCvr: string|null       Buyer's CompanyID, so the caller can tell the two apart.
 * }|null SALDI invoice fields, or null when the XML is not a supported UBL invoice.
 */
function extractUblInvoiceData($filePath) {
	$xmlContent = file_get_contents($filePath);
	if ($xmlContent === false || trim($xmlContent) === '') {
		error_log("UBL invoice XML is empty or unreadable: $filePath");
		return null;
	}
	if (stripos($xmlContent, '<!DOCTYPE') !== false || stripos($xmlContent, '<!ENTITY') !== false) {
		error_log("UBL invoice XML contains a prohibited document type or entity declaration: $filePath");
		return null;
	}

	$previousUseInternalErrors = libxml_use_internal_errors(true);
	$document = new DOMDocument();
	$loaded = $document->loadXML($xmlContent, LIBXML_NONET | LIBXML_NOBLANKS | LIBXML_COMPACT);
	libxml_clear_errors();
	libxml_use_internal_errors($previousUseInternalErrors);
	if (!$loaded || !$document->documentElement) {
		error_log("Failed to parse UBL invoice XML: $filePath");
		return null;
	}

	$documentType = $document->documentElement->localName;
	if (!in_array($documentType, array('Invoice', 'CreditNote'), true)) {
		error_log("Unsupported UBL XML document type: $documentType (file: $filePath)");
		return null;
	}

	$xpath = new DOMXPath($document);
	$getValue = function ($expression) use ($xpath) {
		$nodes = $xpath->query($expression);
		if (!$nodes || $nodes->length === 0) return null;
		$value = trim($nodes->item(0)->textContent);
		return $value !== '' ? $value : null;
	};

	$invoiceNumber = $getValue('/*[local-name()="Invoice" or local-name()="CreditNote"]/*[local-name()="ID"][1]');
	$date = $getValue('/*[local-name()="Invoice" or local-name()="CreditNote"]/*[local-name()="IssueDate"][1]');
	$vendor = $getValue('/*/*[local-name()="AccountingSupplierParty"]//*[local-name()="PartyName"]/*[local-name()="Name"][1]');
	if ($vendor === null) {
		$vendor = $getValue('/*/*[local-name()="AccountingSupplierParty"]//*[local-name()="PartyLegalEntity"]/*[local-name()="RegistrationName"][1]');
	}

	$amountNodes = $xpath->query('/*/*[local-name()="LegalMonetaryTotal"]/*[local-name()="PayableAmount"][1]');
	$amount = null;
	$currency = null;
	if ($amountNodes && $amountNodes->length > 0) {
		$amountNode = $amountNodes->item(0);
		$amount = trim($amountNode->textContent);
		if ($amount === '') $amount = null;
		$currency = trim($amountNode->getAttribute('currencyID'));
		if ($currency === '') $currency = null;
	}
	if ($currency === null) {
		$currency = $getValue('/*/*[local-name()="DocumentCurrencyCode"][1]');
	}

	$descriptionValues = array();
	$descriptionNodes = $xpath->query('/*/*[local-name()="InvoiceLine" or local-name()="CreditNoteLine"]/*[local-name()="Item"]/*[local-name()="Name" or local-name()="Description"]');
	if ($descriptionNodes) {
		foreach ($descriptionNodes as $descriptionNode) {
			$value = trim($descriptionNode->textContent);
			// Placeholder lines ("." / "-") carry no text worth showing; some ERPs emit one per
			// empty invoice line (seen in an OIOUBL invoice from Gregershus ApS, 2026-09-22).
			if ($value === '' || !preg_match('/[\p{L}\p{N}]/u', $value)) continue;
			if (!in_array($value, $descriptionValues, true)) $descriptionValues[] = $value;
		}
	}
	if (empty($descriptionValues)) {
		$note = $getValue('/*/*[local-name()="Note"][1]');
		if ($note !== null) $descriptionValues[] = $note;
	}
	$description = !empty($descriptionValues) ? implode('; ', $descriptionValues) : null;

	// Party identity: CVR/VAT numbers sit in PartyTaxScheme/CompanyID (with the DK prefix)
	// or PartyLegalEntity/CompanyID; the seller's account in PaymentMeans.
	$partyCompanyId = function ($party) use ($getValue) {
		$value = $getValue('/*/*[local-name()="' . $party . '"]//*[local-name()="PartyTaxScheme"]/*[local-name()="CompanyID"][1]');
		if ($value === null) {
			$value = $getValue('/*/*[local-name()="' . $party . '"]//*[local-name()="PartyLegalEntity"]/*[local-name()="CompanyID"][1]');
		}
		return $value;
	};
	$vendorCvr = $partyCompanyId('AccountingSupplierParty');
	$customerCvr = $partyCompanyId('AccountingCustomerParty');
	$vendorIban = null;
	$vendorBankReg = null;
	$vendorBankKonto = null;
	$accountNodes = $xpath->query('/*/*[local-name()="PaymentMeans"]/*[local-name()="PayeeFinancialAccount"]/*[local-name()="ID"][1]');
	if ($accountNodes && $accountNodes->length > 0) {
		$accountNode = $accountNodes->item(0);
		$accountId = preg_replace('/\s+/', '', trim($accountNode->textContent));
		$scheme = strtoupper(trim($accountNode->getAttribute('schemeID')));
		if ($accountId !== '') {
			if ($scheme === 'IBAN' || preg_match('/^[A-Za-z]{2}\d{2}[A-Za-z0-9]{11,30}$/', $accountId)) {
				$vendorIban = strtoupper($accountId);
			} else {
				$vendorBankKonto = $accountId;
				$vendorBankReg = $getValue('/*/*[local-name()="PaymentMeans"]/*[local-name()="PayeeFinancialAccount"]/*[local-name()="FinancialInstitutionBranch"]/*[local-name()="ID"][1]');
			}
		}
	}

	if ($amount === null && $date === null && $vendor === null && $invoiceNumber === null && $description === null && $currency === null) {
		return null;
	}

	return array(
		'amount' => $amount,
		'date' => $date,
		'vendor' => $vendor,
		'invoiceNumber' => $invoiceNumber,
		'description' => $description,
		'currency' => $currency,
		'vendorCvr' => $vendorCvr,
		'vendorIban' => $vendorIban,
		'vendorBankReg' => $vendorBankReg,
		'vendorBankKonto' => $vendorBankKonto,
		'customerCvr' => $customerCvr
	);
}

/**
 * Extract invoice data locally from UBL XML or through the external API for PDF/images.
 *
 * @param string $filePath Full path to an XML, PDF, or image file (jpg, jpeg, png).
 * @param string $invoiceId Unique ID for the invoice (e.g., "invoice-001")
 * @return array{
 *   amount: string|null,
 *   date: string|null,
 *   vendor: string|null,           Seller's name as printed on the invoice.
 *   invoiceNumber: string|null,
 *   description: string|null,
 *   currency: string|null,
 *   vendorCvr: string|null,        Seller's CVR/VAT number as printed (not normalized).
 *   vendorIban: string|null,       Seller's IBAN as printed.
 *   vendorBankReg: string|null,    Seller's Danish reg.nr., if printed.
 *   vendorBankKonto: string|null,  Seller's Danish kontonr., if printed.
 *   customerCvr: string|null       Buyer's CVR/VAT number as printed, or null.
 * }|null SALDI invoice fields on success, null on failure.
 */
function extractInvoiceData($filePath, $invoiceId = null) {
	$GLOBALS['invoiceExtractionLastRaw'] = null;
	$fileExt = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
	if ($fileExt === 'xml') {
		$ublResult = extractUblInvoiceData($filePath);
		if ($ublResult !== null) $GLOBALS['invoiceExtractionLastRaw'] = array('source' => 'ubl', 'values' => $ublResult);
		return $ublResult;
	}

	$dependencies = invoiceExtractionApiDependencies();
	$keyResolver = isset($dependencies['key_resolver']) && is_callable($dependencies['key_resolver'])
		? $dependencies['key_resolver']
		: 'invoiceExtractionApiResolveApiKey';
	$transport = isset($dependencies['transport']) && is_callable($dependencies['transport'])
		? $dependencies['transport']
		: 'invoiceExtractionApiCurlTransport';
	$urlResolver = isset($dependencies['url_resolver']) && is_callable($dependencies['url_resolver'])
		? $dependencies['url_resolver']
		: 'invoiceExtractionApiResolveUrl';

	if (!file_exists($filePath)) {
		error_log("File not found: $filePath");
		return null;
	}

	$allowedTypes = array('pdf', 'jpg', 'jpeg', 'png');
	if (!in_array($fileExt, $allowedTypes)) {
		error_log("Unsupported file type for invoice extraction: $fileExt (file: $filePath)");
		return null;
	}

	$fileContent = file_get_contents($filePath);
	if ($fileContent === false) {
		error_log("Failed to read file: $filePath");
		return null;
	}
	if (strlen($fileContent) === 0) {
		error_log("File is empty: $filePath");
		return null;
	}

	// PDFs are sent unchanged so the extraction service can inspect every page.
	if ($fileExt !== 'pdf' && @getimagesize($filePath) === false) {
		error_log("File is not a valid image: $filePath");
		return null;
	}

	$apiKey = call_user_func($keyResolver);
	if (empty($apiKey)) {
		invoiceExtractionApiLogFailure('no_api_key', 0, 'Invoice extraction API key is not configured');
		return null;
	}

	if (empty($invoiceId)) $invoiceId = 'invoice-' . time() . '-' . rand(1000, 9999);

	$requestData = array(
		'id' => $invoiceId,
		'image' => base64_encode($fileContent),
		'skip_classification' => true
	);
	$requestBody = json_encode($requestData);
	if ($requestBody === false) {
		error_log("Failed to encode invoice extraction API request");
		return null;
	}

	$headers = array(
		'Content-Type: application/json',
		'Accept: application/json',
		'Authorization: Bearer ' . $apiKey
	);
	$options = array('connect_timeout' => 10, 'timeout' => 120);
	$transportResult = call_user_func($transport, call_user_func($urlResolver), $headers, $requestBody, $options);

	if (!is_array($transportResult)) {
		invoiceExtractionApiLogFailure('transport', 0, 'The transport returned an invalid result');
		return null;
	}

	$response = $transportResult['response'] ?? false;
	$httpCode = (int) ($transportResult['http_code'] ?? 0);
	$curlError = $transportResult['error'] ?? '';
	$curlErrorNo = (int) ($transportResult['errno'] ?? 0);
	if ($curlError !== '') {
		invoiceExtractionApiLogFailure($curlErrorNo === 28 ? 'timeout' : 'curl_error', $httpCode, 'curl ' . $curlErrorNo . ': ' . $curlError);
		return null;
	}

	if ($httpCode < 200 || $httpCode >= 300) {
		invoiceExtractionApiLogFailure('http_error', $httpCode, invoiceExtractionApiErrorReason($response));
		return null;
	}

	$responseData = json_decode((string) $response, true);
	if (json_last_error() !== JSON_ERROR_NONE || !is_array($responseData)) {
		invoiceExtractionApiLogFailure('invalid_json', $httpCode, json_last_error_msg());
		return null;
	}

	if (isset($responseData['status']) && !in_array($responseData['status'], array('success', 'partial_success'), true)) {
		invoiceExtractionApiLogFailure('status', $httpCode, is_scalar($responseData['status']) ? (string) $responseData['status'] : 'status');
		return null;
	}
	$GLOBALS['invoiceExtractionLastRaw'] = is_array($responseData) ? $responseData : null;

	$amount = null;
	$date = null;
	$vendor = null;
	$invoiceNumber = null;
	$description = null;
	$currency = null;
	$vendorCvr = null;
	$vendorIban = null;
	$vendorBankReg = null;
	$vendorBankKonto = null;
	$customerCvr = null;
	if (isset($responseData['extracted_data']) && is_array($responseData['extracted_data'])) {
		$extractedData = $responseData['extracted_data'];
		if (isset($extractedData['total_amount'])) $amount = $extractedData['total_amount'];
		$invoiceNumber = invoiceExtractionApiText($extractedData, 'invoice_number');
		$description = invoiceExtractionApiText($extractedData, 'invoice_description');

		if (isset($extractedData['invoice_date']) && is_scalar($extractedData['invoice_date'])) {
			$rawDate = (string) $extractedData['invoice_date'];
			$date = poolExtractedDate($rawDate);
			// An impossible date stays what was read, so the upload stores no date (normalizeDateFormat() says '')
			// instead of taking the empty answer as "nothing read" and using the file's own date.
			if ($date === '') {
				$date = $rawDate;
			}
		}

		if (isset($extractedData['vendor'])) $vendor = $extractedData['vendor'];
		if (isset($extractedData['currency'])) $currency = $extractedData['currency'];

		// Party identity fields (added to the extract-invoice service 2026-09-22); older
		// service versions simply don't return them and every value stays null.
		$identityField = function ($key) use ($extractedData) {
			if (!isset($extractedData[$key]) || is_array($extractedData[$key])) return null;
			$value = trim((string) $extractedData[$key]);
			return ($value === '' || in_array(strtolower($value), array('null', 'none', 'n/a', 'unknown'), true)) ? null : $value;
		};
		$vendorCvr = $identityField('vendor_vat_number');
		$vendorIban = $identityField('vendor_iban');
		$vendorBankReg = $identityField('vendor_bank_reg');
		$vendorBankKonto = $identityField('vendor_bank_account');
		$customerCvr = $identityField('customer_vat_number');
	}

	// An empty string is nothing read either, so an answer of empty fields is counted as empty_result below
	$read = function ($value) {
		return $value !== null && !(is_string($value) && trim($value) === '');
	};
	if ($read($amount) || $read($date) || $read($vendor) || $invoiceNumber !== null || $description !== null || $read($currency)) {
		return array(
			'amount' => $amount,
			'date' => $date,
			'vendor' => $vendor,
			'invoiceNumber' => $invoiceNumber,
			'description' => $description,
			'currency' => $currency,
			'vendorCvr' => $vendorCvr,
			'vendorIban' => $vendorIban,
			'vendorBankReg' => $vendorBankReg,
			'vendorBankKonto' => $vendorBankKonto,
			'customerCvr' => $customerCvr
		);
	}

	// A 200 answer that read nothing: the pool shows the document as not read, and the log says so
	invoiceExtractionApiLogFailure('empty_result', $httpCode, isset($responseData['status']) && is_scalar($responseData['status']) ? 'status ' . $responseData['status'] : '');
	return null;
}
?>
