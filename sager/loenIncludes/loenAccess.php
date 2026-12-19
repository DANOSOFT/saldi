<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- sager/loenIncludes/loenAccess.php --- ver 5.1.1 --- 2026-12-11 ---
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
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261110 CDX/NTR SST-980 Validate wage-slip identifiers and authorize stored ownership and state.
// 20261125 CDX/NTR Copy piecework lines only when rejecting a stored piecework slip.
// 20261210 CDX/NTR Trim the typed case number before validating it as an identifier.
// 20261210 CDX/NTR Clear approval when reopening unpaid slips linked to a rejected settlement.
// 20261210 CDX/NTR Allow 15-digit case numbers and report the case rows locked for a save.
// 20261211 CDX/NTR Keep wage slips readable after their case is deleted.
// 20261211 CDX/NTR Accept signed case numbers and full-width slip numbers, and copy rejected lines to the inserted row.

require_once __DIR__ . '/../../includes/database/compatibility.php';

/**
 * Read an identifier without accepting SQL, signs, fractions, arrays or an overflowing integer.
 *
 * @param mixed $value A request identifier; an empty value represents a new row.
 * @param string $maximum Largest allowed value as decimal digits.
 * @return int A nonnegative database identifier.
 * @throws InvalidArgumentException When the identifier is malformed.
 */
function loenRequestId($value, string $maximum = '2147483647'): int {
	if ($value === null || $value === '') {
		return 0;
	}
	if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[0-9]+\z/', (string)$value)) {
		throw new InvalidArgumentException('Invalid wage-slip identifier');
	}
	$digits = ltrim((string)$value, '0');
	if (strlen($digits) > strlen($maximum) || (strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0)) {
		throw new InvalidArgumentException('Invalid wage-slip identifier');
	}
	return (int)$digits;
}

/**
 * Resolve the submitted action and validate every row identifier before any database operation.
 *
 * @param array<string, mixed> $get Query parameters.
 * @param array<string, mixed> $post Form fields; identifiers are normalized in place.
 * @return array{id: int, action: string} The authoritative form target and action.
 * @throws InvalidArgumentException When fields or action combinations are invalid.
 */
function loenRequest(array $get, array &$post): array {
	$getId = loenRequestId($get['id'] ?? null);
	$actions = array();
	foreach (array('gem', 'afslut', 'afvis', 'godkend', 'slet') as $action) {
		if (!empty($post[$action])) {
			if (!is_string($post[$action])) {
				throw new InvalidArgumentException('Invalid wage-slip action');
			}
			$actions[] = $action;
		}
	}
	if (count($actions) > 1) {
		throw new InvalidArgumentException('Ambiguous wage-slip action');
	}
	$action = $actions[0] ?? 'view';
	if (array_key_exists('sag_nr', $post)) {
		$caseNumber = $post['sag_nr'];
		if (is_int($caseNumber) || is_string($caseNumber)) {
			$caseNumber = trim((string)$caseNumber);
		}
		if ($caseNumber === '' || $caseNumber === null) {
			$post['sag_nr'] = null;
		} elseif (is_string($caseNumber) && preg_match('/\A-[0-9]+\z/', $caseNumber)) {
			$post['sag_nr'] = -loenRequestId(substr($caseNumber, 1), '99999999999999');
		} else {
			$post['sag_nr'] = loenRequestId($caseNumber, '999999999999999');
		}
	}
	if (array_key_exists('loen_nr', $post)) {
		$post['loen_nr'] = loenRequestId($post['loen_nr'], '999999999999999');
	}
	foreach (array('id', 'sag_id', 'opg_id', 'gl_opg_id', 'opg_nr', 'listevalg', 'listevalg_ny', 'tr_id', 'telt_id') as $key) {
		if (array_key_exists($key, $post)) {
			$post[$key] = loenRequestId($post[$key]);
		}
	}
	foreach (array('enhed_id', 'a_id', 'ansat_id', 'vare_id') as $key) {
		if (!array_key_exists($key, $post)) {
			continue;
		}
		if (!is_array($post[$key])) {
			throw new InvalidArgumentException('Invalid wage-slip rows');
		}
		foreach ($post[$key] as &$value) {
			$value = loenRequestId($value);
		}
		unset($value);
	}
	$id = $action === 'view' ? $getId : ($post['id'] ?? 0);
	if (!$id && in_array($action, array('afvis', 'godkend', 'slet'), true)) {
		throw new InvalidArgumentException('Missing wage-slip identifier');
	}
	return array('id' => $id, 'action' => $action);
}

/**
 * Authorize an action from the stored slip, never from posted ownership or status fields.
 *
 * @param array<string, mixed>|false $slip Stored loen row; false for a new or missing slip.
 * @param bool $owner Whether the authenticated user created this slip.
 * @param bool $approver Whether the authenticated user has wage approval permission (bit 6).
 * @param string $action The validated action from loenRequest().
 * @return bool Whether this action is permitted.
 */
function loenMayChange($slip, bool $owner, bool $approver, string $action): bool {
	if (!$slip || trim((string)($slip['afregnet'] ?? '')) || trim((string)($slip['afvist'] ?? ''))) {
		return false;
	}
	$transferred = trim((string)($slip['afsluttet'] ?? '')) !== '';
	$approved = trim((string)($slip['godkendt'] ?? '')) !== '';
	if ($action === 'godkend') {
		return $approver && $transferred && !$approved;
	}
	if ($action === 'afvis') {
		return $approver && ($transferred || $approved);
	}
	return in_array($action, array('gem', 'afslut', 'slet'), true) && ($owner || $approver) && !$transferred && !$approved;
}

/**
 * Lock a slip after its case, preserving the case -> settlement -> Dyrtid lock order of SST-961.
 *
 * @param int $id Validated wage-slip identifier.
 * @param int|null $targetCaseNumber Destination case number, or null when no case was entered.
 * @param list<int>|null $lockedCases Receives the case IDs locked before the slip.
 * @return array<string, mixed>|false The stored row, or false if the slip is missing or moved to an unlocked case.
 */
function loenLockSlip(int $id, ?int $targetCaseNumber = null, ?array &$lockedCases = null) {
	$lockedCases = array();
	$cases = array();
	$originalCase = 0;
	if ($id) {
		$row = db_fetch_array(db_select("select sag_id from loen where id='$id'", __FILE__ . ' linje ' . __LINE__));
		$originalCase = (int)($row['sag_id'] ?? 0);
		if ($originalCase) {
			$cases[] = $originalCase;
		}
	}
	if ($targetCaseNumber !== null) {
		$row = db_fetch_array(db_select("select id from sager where sagsnr='$targetCaseNumber'", __FILE__ . ' linje ' . __LINE__));
		if ($row) {
			$cases[] = (int)$row['id'];
		}
	}
	sort($cases, SORT_NUMERIC);
	foreach (array_unique($cases) as $caseId) {
		$lockedCase = db_fetch_array(db_select("select id from sager where id='$caseId' for update", __FILE__ . ' linje ' . __LINE__));
		if ($lockedCase) {
			$lockedCases[] = $caseId;
		}
	}
	if (!$id) {
		return false;
	}
	$slip = db_fetch_array(db_select("select * from loen where id='$id' for update", __FILE__ . ' linje ' . __LINE__));
	if ($slip && (int)$slip['sag_id'] !== $originalCase && !loenSlipCaseLocked($slip, $lockedCases)) {
		return false; // A concurrent case move requires a fresh request with the correct lock order.
	}
	return $slip;
}

/**
 * Check whether the slip is case-free or its case was locked before the slip.
 *
 * @param array<string, mixed> $slip The locked wage slip.
 * @param list<int> $lockedCases Case IDs locked before the slip.
 */
function loenSlipCaseLocked(array $slip, array $lockedCases): bool {
	$caseId = (int)$slip['sag_id'];
	return !$caseId || in_array($caseId, $lockedCases, true);
}

/**
 * Reject a locked slip and reopen a copy of its stored content and piecework lines.
 * The reviewer's form is read-only: only the rejection reason is accepted from it.
 *
 * @param array<string, mixed> $slip The stored row already authorized and locked by ret_loen().
 * @param string $reason The submitted explanation.
 * @param string $reviewer The SQL-escaped authenticated username supplied by online.php.
 * @return bool Whether a replacement was inserted and the related rows were updated.
 */
function loenRejectSlip(array $slip, string $reason, string $reviewer): bool {
	$id = (int)$slip['id'];
	$reason = db_escape_string($reason);
	$stamp = time();
	db_modify("update loen set afvist='$stamp',afvist_af='$reviewer',afvist_pga='$reason',godkendt='' where id='$id'", __FILE__ . ' linje ' . __LINE__);
	$columns = 'art,kategori,nummer,hvem,sag_nr,sag_id,oprettet,oprettet_af,ansatte,datoer,fordeling,loen,timer,t50pct,t100pct,mentor,mentor_rate,skur,sum,loendate,tekst,korsel,opg_id,opg_nr,sag_ref,feriefra,ferietil,hourtype';
	$reset = 'afsluttet,afsluttet_af,godkendt,godkendt_af,afregnet,afregnet_af,afvist,afvist_af,afvist_pga,master_id';
	$newId = db_insert_id("insert into loen ($columns,$reset) select $columns,'','','','','','','','','$reason',0 from loen where id='$id'", __FILE__ . ' linje ' . __LINE__);
	if (!$newId) {
		return false;
	}
	if (in_array($slip['art'], array('akk_afr', 'akkord'), true)) {
		$lines = 'vare_id,op,ned,op_25,ned_25,op_30,ned_30,op_40,ned_40,op_60,ned_60,op_70,ned_70,op_100,ned_100,op_160,ned_160,op_30m,ned_30m,pris_op,pris_ned,tekst,procent,varenr';
		db_modify("insert into loen_enheder (loen_id,$lines) select '$newId',$lines from loen_enheder where loen_id='$id'", __FILE__ . ' linje ' . __LINE__);
	}
	db_modify("update loen set afsluttet='',afsluttet_af='',godkendt='',godkendt_af='',master_id='0' where master_id='$id' and coalesce(afregnet,'')=''", __FILE__ . ' linje ' . __LINE__);
	return true;
}
