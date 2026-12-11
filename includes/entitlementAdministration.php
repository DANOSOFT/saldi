<?php
// 20261211 CDX/ASR Let Saldi operators inspect and explicitly switch the rollout mode of new website ledgers.

/** @return array<int, string> Rollout modes for account lists, read in one master query. */
function ent_rollout_modes_by_ledger(): array
{
	$out = array();
	$query = db_select('SELECT regnskab_id, plan_key, enforcement FROM regnskab_entitlements', __FILE__ . ' linje ' . __LINE__, true);
	while ($row = db_fetch_array($query)) {
		$out[(int) $row['regnskab_id']] = ent_rollout_mode($row);
	}
	return $out;
}

/**
 * Called by the CSRF-protected operator subscription controller before Post/Redirect/Get.
 * Existing ledgers cannot be enrolled here. A plan change or billing sync never changes the mode.
 *
 * @return string|null Stable error key, or null on success; mode and operator audit are committed together.
 */
function ent_set_enforcement(int $rid, string $mode, string $expected, string $reason, bool $reviewed): ?string
{
	if (empty($GLOBALS['sqdb']) || ($GLOBALS['db'] ?? '') !== $GLOBALS['sqdb']
		|| !function_exists('partner_current_user') || empty(partner_current_user()['is_operator'])) {
		return 'operator_required';
	}
	if (!ent_runtime_ready()) return 'not_ready';
	if (!in_array($mode, array(EntitlementMode::OBSERVE, EntitlementMode::ENFORCE), true)) return 'invalid_mode';
	$reason = trim($reason);
	if ($reason === '' || mb_strlen($reason) > 500) return 'reason_required';
	if ($mode === EntitlementMode::ENFORCE && !$reviewed) return 'review_required';
	$started = false;
	try {
		ent_administration_write('BEGIN');
		$started = true;
		$row = db_with_exceptions(static fn() => db_fetch_array(db_select("SELECT plan_key, enforcement FROM regnskab_entitlements WHERE regnskab_id = $rid FOR UPDATE", __FILE__ . ' linje ' . __LINE__, true)));
		$current = ent_rollout_mode($row ?: null);
		$error = $current === EntitlementMode::LEGACY ? 'legacy_account' : ($current !== $expected ? 'stale_mode' : null);
		if ($error !== null) {
			ent_administration_write('ROLLBACK');
			return $error;
		}
		if ($mode !== $current) {
			$escapedMode = db_escape_string($mode);
			ent_administration_write("UPDATE regnskab_entitlements SET enforcement = '$escapedMode', updated_at = now() WHERE regnskab_id = $rid");
			$details = db_escape_string(ent_actor() . ': ' . $current . ' -> ' . $mode . ' — ' . $reason);
			$actor = partner_current_user();
			$actorId = (int) $actor['id'];
			$partnerId = !empty($actor['partner']['partner_id']) ? (int) $actor['partner']['partner_id'] : 'NULL';
			ent_administration_write("INSERT INTO partner_log (actor_bruger_id, actor_partner_id, regnskab_id, action, details) VALUES ($actorId, $partnerId, $rid, 'entitlement.enforcement_changed', '$details')");
		}
		ent_administration_write('COMMIT');
		ent_resolve_flush($rid);
		return null;
	} catch (Throwable $error) {
		if ($started) db_modify('ROLLBACK', __FILE__ . ' linje ' . __LINE__, true);
		error_log('Entitlement rollout change failed for ledger ' . $rid);
		return 'save_failed';
	}
}

/** @return void Check each master write so a failed audit cannot leave an unaudited mode change. */
function ent_administration_write(string $sql): void
{
	$result = db_with_exceptions(static fn() => db_modify($sql, __FILE__ . ' linje ' . __LINE__, true));
	if ($result === false || !empty($GLOBALS['db_modify_fejl'])) {
		throw new RuntimeException('Entitlement administration write failed');
	}
}
