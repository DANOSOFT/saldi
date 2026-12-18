<?php
// --- includes/crmContactFunctions.php --- ver 5.1.1 --- 2026.12.18 ---
// Copyright (c) 2026 Danosoft ApS
// 20261218 CDX/ASR Add validated contact persons to leads and debtors, preserving the customer's existing primary contact.

require_once __DIR__ . '/crmPermissions.php';

/**
 * Create a contact in the caller's transaction; the customer lock serializes retry detection and position allocation.
 * Only the first active contact becomes primary, and only when the legacy primary name is empty.
 * Existing contacts, financial fields, lead state and contact-history dates are preserved.
 *
 * @param array<string, mixed> $in cid, n, optional tlf and mail.
 * @return array{id?: int, customer?: array<string, mixed>, unchanged?: bool, error?: string}
 */
function crm_add_contact(array $in): array
{
	if (!crm_can_write()) return array('error' => 'noaccess');
	$customerId = $in['cid'] ?? null;
	if ((!is_int($customerId) && !is_string($customerId)) || !ctype_digit((string) $customerId)) return array('error' => 'customer');
	$cid = filter_var($customerId, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
	if ($cid === false) return array('error' => 'customer');
	$values = array();
	foreach (array('n' => 60, 'tlf' => 60, 'mail' => 254) as $key => $limit) {
		if (isset($in[$key]) && !is_string($in[$key])) return array('error' => 'fields');
		$value = (string) ($in[$key] ?? '');
		if (!mb_check_encoding($value, 'UTF-8') || strpos($value, "\0") !== false) return array('error' => 'contact_length');
		$value = trim($value);
		if (mb_strlen($value, 'UTF-8') > $limit) return array('error' => 'contact_length');
		$values[$key] = $value;
	}
	if ($values['n'] === '') return array('error' => 'contact_name');
	if ($values['mail'] !== '' && !filter_var($values['mail'], FILTER_VALIDATE_EMAIL)) return array('error' => 'contact_email');
	$customer = db_fetch_array(db_select("select id, kontakt, lukket from adresser where id = $cid and art in ('L', 'D') for update", __FILE__ . ' linje ' . __LINE__));
	if (!$customer || trim((string) $customer['lukket']) === 'on') return array('error' => 'customer');
	$active = 0;
	$position = 0;
	$duplicate = 0;
	$q = db_select("select id, navn, tlf, email, posnr, lukket from ansatte where konto_id = $cid for update", __FILE__ . ' linje ' . __LINE__);
	while ($row = db_fetch_array($q)) {
		$position = max($position, (int) $row['posnr']);
		if (trim((string) $row['lukket']) === 'on') continue;
		$active++;
		if (trim(crm_out($row['navn'])) === $values['n'] && trim(crm_out($row['tlf'])) === $values['tlf'] && trim(crm_out($row['email'])) === $values['mail']) {
			$duplicate = $duplicate ?: (int) $row['id'];
		}
	}
	if ($duplicate) {
		return array('id' => $duplicate, 'customer' => crm_customers("a.id = $cid")[$cid], 'unchanged' => true);
	}
	$primary = $active === 0 && trim((string) $customer['kontakt']) === '';
	$position = $primary ? 1 : max(1, $position) + 1;
	$name = crm_in($values['n']);
	$phone = crm_in($values['tlf']);
	$email = crm_in($values['mail']);
	db_modify("insert into ansatte (konto_id, navn, tlf, email, posnr, lukket) values ($cid, '$name', '$phone', '$email', $position, '')", __FILE__ . ' linje ' . __LINE__);
	$id = crm_last_id('ansatte', $cid);
	if ($primary) {
		db_modify("update adresser set kontakt = '$name' where id = $cid", __FILE__ . ' linje ' . __LINE__);
	}
	return array('id' => $id, 'customer' => crm_customers("a.id = $cid")[$cid]);
}
