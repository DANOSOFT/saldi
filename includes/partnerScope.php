<?php
// --- includes/partnerScope.php --- ver 5.1.1 --- 2026.12.11 ---
// LICENSE: GNU GPL v2 or later; see admin/vis_regnskaber.php for the full notice.
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261010 CL/ASR New. Partner layer (bogholder/revisor firms and koncern parents) over regnskaber, phase P1 of Requirements_accountant_and_operator_panels_EN.md.
//                 Master-only. Creates its own tables on first use and never alters existing tables: the link user -> partner lives in partner_users, not as a column on brugere.
//                 Scope resolution replaces the adgang_til list in brugere.rettigheder for users who belong to a partner; everyone else keeps the legacy rule.
// 20261012 CL/ASR Accountant panel (admin/bogholder_*.php): the weaknesses noted in the hand-over are closed here – an employee's customer scope is explicit (partner_users.scope all|selected, so an emptied list no longer means "all"), employees can be deactivated (partner_users.active), rights per employee (partner_users.rights: work,create,users,prices,subscription), a responsible employee and the payer per customer link (regnskab_partners.responsible_bruger_id, payer customer|partner), and new ids come from INSERT … RETURNING.
//                 Columns are added to the layer's own tables only (partner_cols_ensure).
// 20261029 CL/ASR No tables are created here any more: they come from the update chain (operatorPanelSchema.php). partner_layer_ready() lets pages treat everyone as a non-partner user until the tables exist.
// 20261109 CL/ASR partner_layer_ready() asks operator_panel_ready() (the schema flag, PostgreSQL only) instead of information_schema, so a MySQL/MariaDB master never reads the layer's tables (review #785).
// 20261109 CL/ASR partner_mail_host() gives the host for links in the panels' mails: SERVER_NAME only when it is saldi.dk, a saldi.dk subdomain or the host in the setting admin/public_host, otherwise that setting or saldi.dk, never a host taken from the request's Host header (review #960).
// 20261116 CL/ASR New partner_revoke_legacy(): when a partner's link to an account ends, the account also leaves the adgang_til list of the partner's users, because vis_regnskaber.php and aaben_regnskab.php still decide access by that list (review #785).
//                 partner_move_ledger() calls it for the partner the account leaves.
// 20261116 CL/ASR MySQL/MariaDB masters are supported too (review #785, SirRolin).
//                 New ids come from db_insert_id() instead of INSERT … RETURNING, and partner_can() reads can_create through db_bool().
// 20261124 CDX/NTR Use shared database compatibility helpers and the operator-panel structure include.
// 20261211 CDX/NTR Use the configured mail host and revoke signed account IDs in legacy access lists.

if (!function_exists('partner_tables_ensure')) {
include_once(__DIR__ . '/database/compatibility.php');

function partner_tables_ensure() {
	# 20261029 CL/ASR The tables come from the update chain (includes/structure/operatorPanelSchema.php via betweenUpdates.php).
	return;
}
// 20261012 CL/ASR Columns the accountant panel needs on the layer's own tables (idempotent, cheap information_schema checks).
function partner_cols_ensure() {
	# 20261029 CL/ASR The tables come from the update chain (includes/structure/operatorPanelSchema.php via betweenUpdates.php).
	return;
}
// Rights an employee of a partner can hold (owners hold all). key => [label da, label en, description da, description en]
function partner_rights_all() {
	return array(
		'work'         => array('Arbejde i regnskaber', 'Work in accounts', 'Åbne og bogføre i de kunder, medarbejderen har adgang til', 'Open and post in the customers the employee may see'),
		'create'       => array('Oprette kunder', 'Create customers', 'Oprette nye kunderegnskaber og anmode om adgang til eksisterende', 'Create customer accounts and request access to existing ones'),
		'users'        => array('Administrere brugere', 'Manage users', 'Invitere og redigere medarbejdere og kundebrugere', 'Invite and edit employees and customer users'),
		'prices'       => array('Se priser', 'See prices', 'Se prisoverblik, mængderabat og firmaets egne fakturaer', 'See the price overview, volume discount and the firm\'s invoices'),
		'subscription' => array('Ændre abonnementer', 'Change subscriptions', 'Foreslå opgraderinger, skifte betaler og opsige', 'Propose upgrades, change payer and cancel'),
	);
}
// Does the current partner user hold a right? Owners hold all; employees what partner_users.rights lists (default: work).
function partner_user_can($right) {
	$u = partner_current_user();
	if (!$u['partner'] || !$u['partner']['active']) return false;
	if ($u['partner']['partner_role'] == 'owner') return true;
	$r = $u['partner']['rights']; $list = ($r === null || $r === '') ? array('work') : array_filter(array_map('trim', explode(',', $r)));
	return in_array($right, $list, true);
}
// The current partner's active link to a ledger (or any partner's with $pid), or null.
function partner_link($regnskab_id, $pid = null) {
	$u = partner_current_user(); if ($pid === null) $pid = $u['partner'] ? (int)$u['partner']['partner_id'] : 0;
	if (!$pid) return null;
	$r = db_fetch_array(db_select("select * from regnskab_partners where regnskab_id = '".(int)$regnskab_id."' and partner_id = '".(int)$pid."' and until is null", __FILE__ . " linje " . __LINE__));
	return $r ? $r : null;
}
// 20261011 CL/ASR Group billing on the partner (own table): 'individual' (each ledger pays) or 'consolidated' (billed via
//                  billing_regnskab_id, default the home ledger). Per-ledger exceptions live in regnskab_billing.payer_regnskab_id.
function partner_billing_cols_ensure() {
	# 20261029 CL/ASR The tables come from the update chain (includes/structure/operatorPanelSchema.php via betweenUpdates.php).
	return;
}
// Move a ledger from one partner to another: the old link gets an end date, a new one starts. Nothing on the ledger
// (lifecycle, snapshots, log, entitlements) is touched, so history stays with the ledger.
function partner_move_ledger($rid, $from_pid, $to_pid, $access, $note) {
	$rid = (int)$rid; $from_pid = (int)$from_pid; $to_pid = (int)$to_pid;
	$to = db_fetch_array(db_select("select * from partners where id = '$to_pid' and status = 'active'", __FILE__ . " linje " . __LINE__)); if (!$to) return 'Ukendt partner';
	if ($access == 'owner' && db_fetch_array(db_select("select 1 from regnskab_partners where regnskab_id = '$rid' and access = 'owner' and until is null and partner_id <> '$from_pid'", __FILE__ . " linje " . __LINE__))) return 'Regnskabet har allerede en anden ejer';
	db_modify("update regnskab_partners set until = now() where regnskab_id = '$rid' and partner_id = '$from_pid' and until is null", __FILE__ . " linje " . __LINE__);
	db_modify("insert into regnskab_partners (regnskab_id, partner_id, access, created_by, note) values ('$rid', '$to_pid', '".db_escape_string($access)."', '".(int)partner_current_user()['id']."', '".db_escape_string($note)."')", __FILE__ . " linje " . __LINE__);
	db_modify("delete from partner_user_access where regnskab_id = '$rid' and bruger_id in (select bruger_id from partner_users where partner_id = '$from_pid')", __FILE__ . " linje " . __LINE__);
	partner_revoke_legacy($from_pid, array($rid)); # 20261116 CL/ASR the old partner's users lose the account in the legacy list as well
	partner_log('partner.ledger_moved', $rid, $to_pid, "fra partner $from_pid til ".$to['name']." ($access)".($note ? " – $note" : ''));
	return '';
}

/** Read a signed regnskab row ID in the database's integer range. */
function partner_regnskab_id($value): ?int {
	if (!is_string($value) || !preg_match('/\A(-?)0*([0-9]+)\z/', $value, $parts)) {
		return null;
	}
	$id = filter_var(
		$parts[1] . $parts[2],
		FILTER_VALIDATE_INT,
		array('options' => array('min_range' => -2147483648, 'max_range' => 2147483647))
	);
	return $id === false ? null : $id;
}

// 20261116 CL/ASR The legacy access list (the fourth field of brugere.rettigheder) still decides access in vis_regnskaber.php and
//                  aaben_regnskab.php, and partner_migrate_adgang_til() copied it into the partner without clearing it. When a
//                  partner's link to an account ends, the account leaves the list of each of the partner's users, so they can no
//                  longer open it (review #785). Each change is logged with the list as it was. Returns the user names that still
//                  reach every account through the admin flag or '*', which this does not take away.
function partner_revoke_legacy($pid, $rids) {
	$rids = array_values(array_filter(array_map('intval', (array)$rids)));
	$kept = array();
	if (!$rids) return $kept;
	$q = db_select("select b.id, b.brugernavn, b.rettigheder from brugere b join partner_users pu on pu.bruger_id = b.id where pu.partner_id = '" . (int)$pid . "' order by b.id", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		list($a, $o, $s, $tmp) = array_pad(explode(",", (string)$r['rettigheder'], 4), 4, '');
		$list = array_values(array_filter(array_map('trim', explode(",", $tmp)), 'strlen'));
		$left = array_values(array_filter($list, fn($x) => !in_array(partner_regnskab_id($x), $rids, true)));
		if ($a == 'on' || in_array('*', $list, true)) $kept[] = $r['brugernavn'];
		if (count($left) == count($list)) continue;
		db_modify("update brugere set rettigheder = '" . db_escape_string("$a,$o,$s," . implode(",", $left)) . "' where id = '" . (int)$r['id'] . "'", __FILE__ . " linje " . __LINE__);
		partner_log('partner.legacy_access_removed', count($rids) == 1 ? $rids[0] : null, (int)$pid, $r['brugernavn'] . ': ' . implode(',', array_diff($list, $left)) . ' (adgang_til før: ' . $tmp . ')');
	}
	return $kept;
}
// Plain text for the page's note (vr_note() escapes it): who still reaches every account after partner_revoke_legacy().
function partner_kept_note($kept) {
	return $kept ? ' ' . vr_t('Bemærk:', 'Note:') . ' ' . implode(', ', $kept) . ' ' . vr_t('kan stadig åbne alle regnskaber via sine brugerrettigheder (administrator eller *).', 'can still open every account through their user rights (admin or *).') : '';
}

// 20261029 CL/ASR True when the partner layer's tables exist in the master database. Between a deploy and the first login
//                  to an account (which runs betweenUpdates.php) they may not yet; callers then treat everyone as a
//                  non-partner user, so the existing pages keep working.
// 20261109 CL/ASR The schema flag decides (operator_panel_ready()), and it is set only once every table and column is there.
//                  On a MySQL/MariaDB master it is never set, and the panel stays off.
function partner_layer_ready() {
	include_once(__DIR__ . '/structure/operatorPanelSchema.php');
	return operator_panel_ready();
}

// Use the configured host on self-hosted installations. Otherwise accept only Saldi-hosted names.
function partner_mail_host() {
	static $h = null;
	if ($h !== null) return $h;
	$r = db_fetch_array(db_select("select var_value from settings where var_grp = 'admin' and var_name = 'public_host'", __FILE__ . " linje " . __LINE__, true)); # the master's settings
	$conf = strtolower(trim((string)($r ? $r['var_value'] : '')));
	$ok = '/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/';
	if (preg_match($ok, $conf)) {
		return $h = $conf;
	}
	$sn = strtolower((string)($_SERVER['SERVER_NAME'] ?? ''));
	return $h = (preg_match($ok, $sn) && ($sn === 'saldi.dk' || str_ends_with($sn, '.saldi.dk'))) ? $sn : 'saldi.dk';
}

// The master user row of the current session.
function partner_current_user() {
	global $brugernavn;
	static $u = null;
	if ($u !== null) return $u;
	partner_tables_ensure();
	$r = db_fetch_array(db_select("select id, brugernavn, rettigheder from brugere where brugernavn = '" . db_escape_string($brugernavn) . "'", __FILE__ . " linje " . __LINE__));
	$u = $r ? $r : array('id' => 0, 'brugernavn' => $brugernavn, 'rettigheder' => '');
	list($u['admin'], $u['oprette'], $u['slette'], $tmp) = array_pad(explode(",", $u['rettigheder'], 4), 4, '');
	$u['adgang_til'] = array_filter(array_map('trim', explode(",", $tmp)));
	$u['is_operator'] = ($u['admin'] == 'on');
	$p = !partner_layer_ready() ? null : db_fetch_array(db_select("select pu.partner_id, pu.partner_role, pu.rights, pu.scope, pu.active, pu.name as user_name, p.kind, p.name, p.cvr, p.can_create, p.can_manage_features, p.can_manage_users, p.home_regnskab_id from partner_users pu join partners p on p.id = pu.partner_id where pu.bruger_id = '" . (int)$u['id'] . "' and p.status = 'active'", __FILE__ . " linje " . __LINE__));
	if ($p) $p['active'] = ($p['active'] === 't' || $p['active'] === true || $p['active'] === '1' || $p['active'] === null);
	$u['partner'] = $p ? $p : null;
	return $u;
}

// Ledger ids the current user may see. NULL = all (operator).
function partner_ledgers() {
	$u = partner_current_user();
	if ($u['is_operator']) return null;
	$ids = array();
	if ($u['partner']) {
		if (!$u['partner']['active']) return array(); # deactivated employee: nothing
		$pid = (int)$u['partner']['partner_id'];
		$scoped = array(); $selected = ($u['partner']['scope'] == 'selected'); # 20261012 CL/ASR explicit scope: an empty selection is "none", not "all"
		if ($selected) { $q = db_select("select regnskab_id from partner_user_access where bruger_id = '" . (int)$u['id'] . "'", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) $scoped[] = (int)$r['regnskab_id']; }
		$q = db_select("select regnskab_id from regnskab_partners where partner_id = '$pid' and until is null", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) { $id = (int)$r['regnskab_id']; if (!$selected || in_array($id, $scoped)) $ids[] = $id; }
		if ($u['partner']['home_regnskab_id'] && $u['partner']['partner_role'] == 'owner') $ids[] = (int)$u['partner']['home_regnskab_id'];
		return array_values(array_unique($ids));
	}
	foreach ($u['adgang_til'] as $a) if ($a === '*') return null; elseif ((int)$a) $ids[] = (int)$a; # legacy rule
	return $ids;
}

// $what: open | users | features | create | manage (operator-only)
function partner_can($regnskab_id, $what = 'open') {
	$u = partner_current_user();
	if ($u['is_operator']) return true;
	if ($what == 'manage') return false;
	if ($what == 'create') return $u['partner'] && db_bool($u['partner']['can_create']) && partner_user_can('create');
	$ids = partner_ledgers();
	if ($ids === null) return true;
	return in_array((int)$regnskab_id, $ids);
}

function partner_log($action, $regnskab_id = null, $partner_id = null, $details = '') {
	$u = partner_current_user();
	$pid = $partner_id !== null ? (int)$partner_id : ($u['partner'] ? (int)$u['partner']['partner_id'] : 'NULL');
	$rid = $regnskab_id !== null ? (int)$regnskab_id : 'NULL';
	db_modify("insert into partner_log (actor_bruger_id, actor_partner_id, regnskab_id, partner_id, action, details) values ('" . (int)$u['id'] . "', " . ($u['partner'] ? (int)$u['partner']['partner_id'] : 'NULL') . ", $rid, " . ($pid === 'NULL' ? 'NULL' : "'$pid'") . ", '" . db_escape_string($action) . "', '" . db_escape_string($details) . "')", __FILE__ . " linje " . __LINE__);
}

// Partners (active links) per ledger: array regnskab_id => array of ['id','name','kind','access']
function partner_links_by_ledger() {
	$out = array();
	$q = db_select("select rp.regnskab_id, rp.access, p.id, p.name, p.kind from regnskab_partners rp join partners p on p.id = rp.partner_id where rp.until is null and p.status = 'active' order by p.name", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $out[(int)$r['regnskab_id']][] = $r;
	return $out;
}

function partner_all($kind = null) {
	$out = array();
	$q = db_select("select * from partners where status = 'active'" . ($kind ? " and kind = '" . db_escape_string($kind) . "'" : "") . " order by name", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $out[] = $r;
	return $out;
}

// One-off, idempotent: turn legacy adgang_til lists into partners. Returns number of partners created.
function partner_migrate_adgang_til() {
	$n = 0;
	$q = db_select("select id, brugernavn, rettigheder from brugere order by id", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		list($a, $o, $s, $tmp) = array_pad(explode(",", $r['rettigheder'], 4), 4, '');
		$ids = array_filter(array_map('intval', explode(",", $tmp)));
		if (strpos($tmp, '*') !== false || !$ids) continue;
		if (db_fetch_array(db_select("select 1 from partner_users where bruger_id = '" . (int)$r['id'] . "'", __FILE__ . " linje " . __LINE__))) continue;
		$p = array('id' => db_insert_id("insert into partners (kind, name, created_by) values ('bogholder', '" . db_escape_string($r['brugernavn']) . "', '" . (int)partner_current_user()['id'] . "')", __FILE__ . " linje " . __LINE__));
		$pid = (int)$p['id'];
		db_modify("insert into partner_users (bruger_id, partner_id, partner_role) values ('" . (int)$r['id'] . "', '$pid', 'owner')", __FILE__ . " linje " . __LINE__);
		foreach ($ids as $id) db_modify("insert into regnskab_partners (regnskab_id, partner_id, created_by, note) values ('$id', '$pid', '" . (int)partner_current_user()['id'] . "', 'migreret fra adgang_til')", __FILE__ . " linje " . __LINE__);
		partner_log('partner.migrated', null, $pid, $r['brugernavn'] . ': ' . implode(',', $ids));
		$n++;
	}
	return $n;
}

// 20261012 CL/ASR Partner created together with its own ledger (operator_opret.php "Regnskabstype"). $kind: bogholder|revisor|koncern.
// $login = array(username, password) creates a master login as partner owner (refused if the username exists in master).
function partner_kinds() { return array('bogholder', 'revisor', 'koncern'); }
function partner_login_free($username) { return !db_fetch_array(db_select("select 1 from brugere where brugernavn = '".db_escape_string($username)."'", __FILE__ . " linje " . __LINE__)); }
function partner_create_for_ledger($rid, $kind, $name, $cvr, $can_create, $login = null) {
	if (!in_array($kind, partner_kinds(), true)) return array(0, 'Ukendt type');
	partner_tables_ensure();
	$r = array('id' => db_insert_id("insert into partners (kind, name, cvr, home_regnskab_id, can_create, created_by) values ('$kind', '".db_escape_string($name)."', '".db_escape_string($cvr)."', '".(int)$rid."', ".($can_create ? 'true' : 'false').", '".(int)partner_current_user()['id']."')", __FILE__ . " linje " . __LINE__)); $pid = (int)$r['id'];
	partner_log('partner.created', (int)$rid, $pid, "$kind: $name (med eget regnskab)");
	if ($login && $login[0] !== '' && strlen($login[1]) >= 6) {
		if (!partner_login_free($login[0])) return array($pid, 'Login findes allerede i masterlaget – medarbejder kan tilføjes på partnerkortet');
		$u = array('id' => db_insert_id("insert into brugere (brugernavn, rettigheder, status) values ('".db_escape_string($login[0])."', ',,,', true)", __FILE__ . " linje " . __LINE__)); $bid = (int)$u['id'];
		db_modify("update brugere set kode = '".db_escape_string(saldikrypt($bid, $login[1]))."' where id = '$bid'", __FILE__ . " linje " . __LINE__);
		db_modify("insert into partner_users (bruger_id, partner_id, partner_role) values ('$bid', '$pid', 'owner')", __FILE__ . " linje " . __LINE__);
		partner_log('partner.employee_added', (int)$rid, $pid, "login ".$login[0]." (ejer)");
	}
	return array($pid, '');
}

} // function_exists
?>
