<?php
// --- includes/docsIncludes/showDoc.php --- ver 5.1.1 --- 2026-12-07 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
//
// Copyright (c) 2023-2026 Danosoft ApS
// ----------------------------------------------------------------------
// PLBM 2024.01.31
//20240305 PHR Varioous corrections
// 20261003 CL/SZ SD-723 The document is shown through docFile.php (login and tenant checked) instead of its direct path.
// 20261005 CL/SZ SD-723 A document whose file is not on the server shows "Bilaget findes ikke på serveren" instead of an empty or "Not found" frame.
// 20261005 CL/SZ SD-701 The XML notices (no EasyUBL key, conversion failed) keep their own height, so in the voucher tab the raw XML shows below them instead of below the fold.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261110 CDX/ASR Validate the original document and its owner before XML conversion or preview registration.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261207 CL/LH The EasyUBL key is read from the master database (db_select()'s $global), where includes/opdat_5.0.php stores it, so an XML invoice is shown readable again.
//                The integration had removed the include of connect.php that switched to the master database for this query, so it read the tenant's settings and found no key.

/**
 * @var string $db Authenticated tenant from documents.php's online.php include.
 * @var string $docFolder Configured document root from documents.php.
 * @var string $source Document source from documents.php.
 * @var int $sourceId Source record ID from documents.php.
 */
require_once __DIR__ . '/documentAccess.php';
if (empty($db) || empty($docFolder) || !function_exists('perm_enforce_request')) {
	docAccessDeny();
}
$showDoc = is_string($showDoc ?? null) ? $showDoc : '';
$documentTenantRoot = docFileTenantRoot($docFolder, $db);
$documentTarget = docFileReadTarget($documentTenantRoot, $showDoc);
if ($documentTarget !== null) {
	$documentRow = docAccessFindDocument($documentTenantRoot, $showDoc, (string)($source ?? ''), (int)($sourceId ?? 0));
	if ($documentRow === null) {
		docAccessDeny();
	}
	perm_enforce_request($documentTarget['key'], 'read', true, null);
	$showDoc = $documentTarget['path'];
} elseif ($showDoc !== '' && is_file($showDoc)) {
	docAccessDeny();
}

// Check if we're in flexbox layout (docPool-style) or table layout
$inFlexboxLayout = (isset($_GET['showDoc']) && isset($_GET['source']) && $_GET['source'] == 'kassekladde');

if ($inFlexboxLayout) {
	// Flexbox layout - use divs
	print "<div style='width: 100%; height: 100%; display: flex; align-items: center; justify-content: center;'>";
} else {
	// Table layout - use table cells
	print "<tr><td width='100%' height='100%' align='center' valign='middle'>";
}

$fileInfo = pathinfo($showDoc);
$showDocPath = $documentTarget === null ? '' : "$docFolder/$db/" . $documentTarget['relative'];
$showDocUrl = htmlspecialchars(docFileUrl($showDocPath, $docFolder, $db), ENT_QUOTES);
if ($documentTarget === null) {
	print docFileMissingBox(basename($showDoc), $sprog_id);
} else if (strtolower(substr($showDoc,-3,3))=='pdf') {
	print "<iframe frameborder='no' width='100%' height='100%' scrolling='auto' src='$showDocUrl'></iframe>";
} else if (strtolower($fileInfo["extension"] ?? '') == "xml") {
	// Get the API key from settings
	$apiKeyQuery = db_select("SELECT var_value FROM settings WHERE var_name = 'apiKey' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__, true);
	$apiKeyRow = db_fetch_array($apiKeyQuery);
	$easyUblApiKey = $apiKeyRow ? $apiKeyRow['var_value'] : '';
	
	if ($easyUblApiKey) {
		// Create a safe temp filename based on the source file path
		$tempFileName = "xml_view_" . md5($showDoc) . ".html";
		$tempFilePath = dirname(__DIR__, 2) . "/temp/$db/" . $tempFileName;
		if (is_link($tempFilePath)) {
			docAccessDeny();
		}
		
		// Create temp dir if it doesn't exist
		if (!is_dir(dirname($tempFilePath))) {
			mkdir(dirname($tempFilePath), 0770, true);
		}
		
		// Check if we already have a cached converted version
		if (!file_exists($tempFilePath) || (filemtime($showDoc) > filemtime($tempFilePath))) {
			$fileContent = file_get_contents($showDoc);
			if ($fileContent !== false) {
				$data = [
					"language" => "",
					"base64EncodedDocumentXml" => base64_encode($fileContent)
				];
				
				$ch = curl_init();
				curl_setopt($ch, CURLOPT_URL, 'https://easyubl.net/api/HumanReadable/HTMLDocument');
				curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
				curl_setopt($ch, CURLOPT_POST, 1);
				curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
				curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", "Authorization: " . $easyUblApiKey));
				curl_setopt($ch, CURLOPT_TIMEOUT, 30);
				
				$res = curl_exec($ch);
				$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
				$curlError = curl_error($ch);
				curl_close($ch);
				
				if ($res && $httpCode == 200 && !$curlError) {
					file_put_contents($tempFilePath, $res);
				} else {
					// Failed to convert
					$tempFilePath = "";
					echo "<div style='height:auto; color:red; padding:10px;'>Kunne ikke konvertere XML til visning. Fejl: " . ($curlError ? $curlError : "HTTP $httpCode") . "</div>";
				}
			}
		}
		
		if ($tempFilePath && docFileRegisterPreview($db, $documentTenantRoot, $showDoc, $tempFilePath)) {
			print "<iframe frameborder='no' width='100%' height='100%' scrolling='auto' src='" . htmlspecialchars(docFileUrl("../temp/$db/$tempFileName", $docFolder, $db), ENT_QUOTES) . "'></iframe>";
		} else {
			// Fallback: show raw XML if conversion failed
			echo "<pre style='width:90%; margin:1rem auto; overflow:auto; max-height:100%;'>" . htmlspecialchars(file_get_contents($showDoc)) . "</pre>";
		}
	} else {
		// No API key -> Show raw XML
		echo "<div style='height:auto; padding:10px; color:#856404; background-color:#fff3cd; border:1px solid #ffeeba;'>EasyUBL API-nøgle mangler. Viser rå XML.</div>";
		echo "<pre style='width:90%; margin:1rem auto; overflow:auto; max-height:100%;'>" . htmlspecialchars(file_get_contents($showDoc)) . "</pre>";
	}
 } else print "<img src='$showDocUrl' style='max-width:100%;height:auto;'>";

if ($inFlexboxLayout) {
	print "</div>";
} else {
	print "</td></tr>";
}

?>
