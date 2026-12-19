<?php
// --- includes/crmPermissions.php --- ver 5.1.1 --- 2026.12.15 ---
// Copyright (c) 2026 Danosoft ApS
// 20261110 CDX/ASR Centralize strict CRM access, API read actions and live calendar-recipient checks.
// 20261214 CL/MMR SST-1141: The CRM calendar feed and its recipient check also refuse a user whose status is the text 'false' (closed in an older ledger with a varchar status, before betweenUpdates.php makes it boolean).
// 20261215 CL/MMR SST-1141 / SST-1146: the closed-user check is user_status_closed() (includes/userStatus.php), which reads text without case and surrounding spaces, as the conversion in includes/betweenUpdates.php does.

require_once __DIR__ . '/permissions.php';
require_once __DIR__ . '/userStatus.php';

/** CRM grants are independent of debtor access and enforced in both rollout modes. */
function crm_can_read(): bool
{
	return perm_can('crm.access', 'read');
}

/** Whether the current user may change CRM data or calendar subscription tokens. */
function crm_can_write(): bool
{
	return perm_can('crm.access', 'write');
}

/**
 * Unknown actions fail closed. Token creation/revocation are writes even though the URL lookup only reads.
 * @param array<string, mixed> $input
 */
function crm_action_permission(string $action, array $input = array()): string
{
	if ($action === 'ical') {
		return in_array($input['mode'] ?? '', array('new', 'off'), true) ? 'write' : 'read';
	}
	return in_array($action, array('search', 'place', 'customer', 'data', 'busy'), true) ? 'read' : 'write';
}

/**
 * A CRM case link in the legacy sales-order GET flow needs the initiating CRM page's session token.
 * @param array<string, mixed> $input
 */
function crm_order_link_token_valid(array $input): bool
{
	$expected = $_SESSION['csrf_token'] ?? null;
	$provided = $input['crm_csrf'] ?? null;
	return is_string($expected) && $expected !== '' && is_string($provided) && hash_equals($expected, $provided);
}

/**
 * Live recipient check for sessionless feeds and notifications; null status is a legacy active account.
 * @param array{status?: mixed, rettigheder?: string} $user
 */
function crm_user_can_read(int $id, array $user): bool
{
	if ($id <= 0 || user_status_closed($user['status'] ?? null)) {
		return false;
	}
	$levels = perm_user_levels($id, (string) ($user['rettigheder'] ?? ''));
	return in_array($levels['crm.access'] ?? 'none', array('read', 'write'), true);
}
