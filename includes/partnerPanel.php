<?php
// --- includes/partnerPanel.php --- ver 5.1.1 --- 2026.12.11 ---
// LICENSE: GNU GPL v2 or later; see admin/vis_regnskaber.php for the full notice.
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261012 CL/ASR New.
//                 Library for the accountant panel (bogholderpanelet, admin/bogholder_*.php), built on includes/partnerScope.php.
//                 Own tables only, created on first use: invitations (employees and customer users), access requests to existing ledgers, requests to Saldi (payer change, cancellation, archiving), favourites, recently opened, a work cache per customer (open journals, documents in the pool, company details from the customer database, refreshed every 10 minutes) and provisional volume pricing for the bookkeeper scheme.
//                 Nothing here changes the operator panel or the customer pages; the operator's includes (entitlements, proposals, trials) are read through their own functions.
// 20261029 CL/ASR Group mode (partners.kind = 'koncern', addendum 29/10): the group owns its companies (access 'owner'), companies are invoiced via the parent by default and may pay themselves, the group changes plans directly without a proposal, and each group employee counts as one ERP user across all companies.
// 20261029 CL/ASR Review fixes: group and scheme prices count the whole firm, invitations and their list follow the employee's customer scope, expired invitations can be resent, no rights stays no rights, user seats are checked on creation, the payer is always mirrored to billing, an accepted upgrade moves payment once, a group taking in a company pays for it, sessions are ended only for the person concerned.
// 20261029 CL/ASR Group mode (koncern); the tables are created by the update chain (includes/structure/partnerPanelSchema.php).
// 20261109 CL/ASR Review #960: an employee with Manage users can no longer change their own row or an owner's row, give the owner role, or give rights and customers they do not hold themselves.
//                 The last active owner can never be demoted, deactivated or removed.
//                 An employee invitation is checked again on acceptance against what its sender may still give, and a resend makes the resender its sender.
//                 Switching a customer's features also needs the employee's right Change subscriptions.
//                 The firm log and the customer log show the firm's own entries and Saldi's or the customer's plan, proposal and account entries only while the firm had its own link, never another firm's, and employees only see their own customers.
//                 A group's access request mail says what approval does: the group becomes owner and the company moves to the parent's invoice, unless another partner owns it (bp_group_takes_owner()).
//                 Approving such a request mails Saldi to move the invoicing, as a payer change in the group panel does.
//                 Requests to Saldi are closed in the operator panel (bp_saldi_requests(), bp_request_settle()), and the mail to Saldi links to the customer's card there.
//                 A rejected or withdrawn request to take over payment gives the payment back to the customer.
//                 Links in mails use partner_mail_host(), never a host from the request's Host header.
//                 bp_ready() is partner_panel_ready(), so the panel never opens on a MySQL/MariaDB master, and the information_schema lookups are limited to current_schema().
//                 Withdrawing a request needs the account the action is posted for, and Saldi gets a mail when the firm withdraws a request it was asked to carry out.
//                 Open requests are closed as cancelled once the firm's link ends (bp_requests_sweep()), and a customer can accept a payer proposal only while the firm still has its link and pays.
//                 The panel never makes a second firm the payer (bp_other_payer()): a group let into an account that another firm pays for becomes its owner, the payment stays as it is, and the mail says so.
//                 Tilknyt eksisterende matches an account name exactly, and the account's e-mail is only shown and logged masked (bp_mask_email()).
//                 A customer user invitation is accepted only while its sender is still active in the firm and still sees the customer, and resending one needs the right Work in accounts, as sending it does.
//                 Names in mail headings are escaped once.
//                 Saldi gets a mail when a group creates or detaches a company or adds, deactivates, reactivates or removes an employee (addendum K3; each active employee is one ERP user, K2).
//                 An invitation is accepted only while Saldi still lets the firm manage users.
//                 A customer user invitation needs a sender with Manage users and Work in accounts, both when it is sent and when it is accepted.
//                 An access request is refused for the master database and for closed accounts, the same accounts the search leaves out (bp_findable_where()).
//                 A cancellation or archiving stays open for Saldi when the firm ended its own link (bp_self_end_mark()), and is still closed when Saldi ends the link, moves the account or closes the firm.
//                 A payer request always ends with the link.
//                 Saldi's list of requests says when the firm no longer has access to the account and whether the firm is closed.
//                 Each customer row names another firm that pays for the account through its own link, for the payer label.
// 20261203 CL/ASR Fixes from CodeRabbit's review of #960.
//                 A failed connect to a customer database opens the master connection again (bp_tenant_connect()), so the request's later master queries still work.
//                 Plan seats are counted without auditor and bookkeeper rows (bp_ledger_seats_used()), as the Users tab counts them.
//                 A customer database that cannot be read no longer uses the cache refresh budget, and the number of failed reads is returned.
//                 An accepted upgrade moves payment to the customer only while the firm has paid since the acceptance, and the change, the billing mirror and its completion record commit together.
//                 Employee rights are read by one parser (bp_rights_list()), when an invitation is sent and when it is accepted.
//                 A CVR lookup chooses only among accounts that may be found, and asks for the account number when several match.
//                 An invitation or access request whose mail could not be sent is saved and says so, pointing to Resend.
//                 An access request is not approved for a closed account, or when what approval gives has changed since the page was shown (bp_access_terms()).
//                 A manager reactivates an employee only when the employee's rights and customers are within the manager's own.
// 20261203 CL/ASR CodeRabbit's second round on #960.
//                 bp_access_request_decide() runs in one transaction with the request row and the account's active links locked, so the terms checked are the terms written, and Saldi is mailed after the commit.
//                 bp_cache_refresh() starts at a random account among those due when there are more than the budget, so unreadable accounts cannot keep the same later ones waiting.
//                 bp_employee_remove() also takes the firm's accounts out of the employee's adgang_til list, which the opening check falls back to.
// 20261203 CL/ASR bp_access_request_decide() also locks the account row, so decisions on one account run one at a time, and its link insert uses ON CONFLICT DO NOTHING: a link another firm creates at the same moment loses or wins on the unique indexes, and losing gives the changed-terms message (CodeRabbit's third round on #960).
// 20261203 CL/ASR New bp_payer_locked(): the panel's payer changes take the same account lock and check for another paying firm under it (CodeRabbit's fourth round on #960).
// 20261203 CL/ASR Every payer change from the panel now runs under the account lock: a firm stepping back to 'customer' (an accepted proposal, a rejected or withdrawn takeover request, an accepted upgrade) is checked again under the lock, and bp_set_payer() never clears or overrides the billing mirror of another firm that pays (CodeRabbit's fifth round on #960).
// 20261203 CL/ASR bp_sync_proposals() checks each proposal again under the account lock with the same rule that picked it (not applied yet, no payer change since, the firm still pays), so two syncs never apply one upgrade twice (CodeRabbit's sixth round on #960).
// 20261205 ASR Review #960 (sawaneh1, Zayn): bp_payer_locked() also requires the firm's active link under the lock, so a link that ended meanwhile gets no payer and no billing mirror.
//              A customer's decision on a payer request is recorded only while the request is still open, and an acceptance records it under the account lock.
//              Access requests show the account's name only once the customer has approved, so a number the firm typed does not tell it whose account that is.
//              A favourite is added only for an account the user can open, and bp_ledger_user_create() checks that the insert returned an id.
//              Includes use __DIR__ (doc/ai/convention_include_paths.md).
// 20261205 ASR CodeRabbit's review of 4b583650 on #960: resending, revoking and withdrawing invitations and requests change only a row that is still open, and report it otherwise.
//              A customer user's login and password are written in one transaction, and a username longer than the login page accepts is refused.
//              The work cache is written with one upsert, within each column's width, and a failed read in a customer database keeps the earlier figures.
//              The first company details are cut to the same widths as an update, a group's plan change stops when the company's usage cannot be read, and the firm's history shows an account's name only for accounts it has had access to.
// 20261211 CDX/NTR Validate panel fields and serialize access requests and employee creation.

if (!function_exists('bp_tables_ensure')) {

define('BP_CACHE_SECONDS', 600);     # work cache age before a customer database is read again
define('BP_INVITE_DAYS', 14);        # invitations and access requests expire after this
define('BP_PRICING_PROVISIONAL', true); # the volume tiers are placeholders until the price is decided

// ---------- tables ----------
function bp_tables_ensure() {
	# 20261029 CL/ASR The tables come from the update chain (includes/structure/partnerPanelSchema.php via betweenUpdates.php).
	return;
}

// ---------- small helpers (work with or without admin/vr_ui.php) ----------
// 20261029 CL/ASR True once the update chain has created the accountant panel's tables (settings flag on the master).
// 20261109 CL/ASR partner_panel_ready(): PostgreSQL master, operator panel ready and the flag at the current version; never true on MySQL/MariaDB (review #960).
function bp_ready() {
	include_once(__DIR__.'/structure/partnerPanelSchema.php');
	return partner_panel_ready();
}
function bp_h($s) {
	return function_exists('vr_h') ? vr_h($s) : htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}
function bp_t($da, $en) {
	return function_exists('vr_t') ? vr_t($da, $en) : $da;
}
function bp_date($d) {
	return $d ? date('d-m-Y', strtotime(substr((string)$d, 0, 10))) : '–';
}
function bp_token() {
	return bin2hex(random_bytes(24));
}
function bp_me() {
	return partner_current_user();
}
function bp_pid() {
	$u = partner_current_user();
	return $u['partner'] ? (int)$u['partner']['partner_id'] : 0;
}
function bp_is_owner() {
	$u = partner_current_user();
	return $u['partner'] && $u['partner']['partner_role'] == 'owner';
}
function bp_display_name() {
	$u = partner_current_user();
	return ($u['partner'] && $u['partner']['user_name']) ? $u['partner']['user_name'] : $u['brugernavn'];
}
// A right of the current employee, combined with what Saldi allows the firm (partners.can_*).
function bp_can($right) {
	$u = partner_current_user();
	if (!$u['partner']) return false;
	if ($right == 'features') return $u['partner']['can_manage_features'] === 't' && partner_user_can('subscription'); # 20261109 CL/ASR the firm's flag and the employee's right Change subscriptions
	if (!partner_user_can($right)) return false;
	if ($right == 'create') return $u['partner']['can_create'] === 't';
	if ($right == 'users') return $u['partner']['can_manage_users'] === 't';
	return true;
}
function bp_partner() {
	static $p = null;
	if ($p === null) {
		bp_tables_ensure();
		$p = db_fetch_array(db_select("select * from partners where id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__)) ?: array();
	}
	return $p;
}
function bp_kind_label() {
	$p = bp_partner();
	return $p ? vr_kind($p['kind']) : bp_t('Bogholder', 'Bookkeeper');
}
function bp_cust_word($plural = true) {
	$p = bp_partner();
	$k = $p ? $p['kind'] : 'bogholder';
	return $k == 'koncern' ? ($plural ? bp_t('selskaber','companies') : bp_t('selskab','company')) : ($plural ? bp_t('kunder','customers') : bp_t('kunde','customer'));
}
function bp_is_group() {
	$p = bp_partner();
	return $p && $p['kind'] == 'koncern';
}
function bp_panel_name() {
	return bp_is_group() ? bp_t('Koncernpanel','Group panel') : bp_t('Bogholderpanel','Accountant panel');
}
// Group pricing: monthly price of the companies invoiced via the parent + one ERP user per active employee.
// [companies[], plans_ore, unpriced_n, users_n, user_price_ore, users_ore, total_ore]
function bp_group_price() {
	$rows = array_filter(bp_customers(false, true), fn($r) => !$r['closed'] && ($r['is_home'] || $r['payer'] == 'partner'));
	$plans = 0;
	$unpriced = 0;
	$list = array();
	foreach ($rows as $r) {
		$e = ent_resolve((int)$r['id']);
		$m = null;
		if ($e['plan'] && $e['price_ore'] !== null) $m = ($e['interval'] == 'year') ? (int)round($e['price_ore'] / 12) : (int)$e['price_ore'];
		if ($m === null) $unpriced++;
		else $plans += $m;
		$list[] = array($r, $e['plan'] ? $e['plan']['name'] : '', $m);
	}
	$users = count(array_filter(bp_employees(), fn($e) => $e['active']));
	$c = ent_catalog();
	$up = isset($c['plans']['erp']) && $c['plans']['erp']['extra_user_price_ore'] !== null ? (int)$c['plans']['erp']['extra_user_price_ore'] : 22900;
	return array($list, $plans, $unpriced, $users, $up, $users * $up, $plans + $users * $up);
}
// Group: change a company's plan directly (no proposal). Same downgrade guard as the operator panel.
// 20261109 CL/ASR Addendum K3: a group's own changes are reported to Saldi by mail, with the number of ERP users (K2).
function bp_group_notify($pid, $title, $line) {
	$p = db_fetch_array(db_select("select name, kind from partners where id = '".(int)$pid."'", __FILE__ . " linje " . __LINE__));
	if (!$p || $p['kind'] != 'koncern') return;
	$n = db_fetch_array(db_select("select count(*) as n from partner_users where partner_id = '".(int)$pid."' and active is not false", __FILE__ . " linje " . __LINE__));
	bp_mail(bp_saldi_mail(), '[Koncernpanel] '.$title.': '.$p['name'], bp_mail_wrap($title.' i koncern', array(bp_h($p['name']).': '.bp_h($line).'.', 'Koncernen har nu '.(int)$n['n'].' aktive medarbejdere (ERP-brugere). Opdatér faktureringen.')));
}
function bp_group_set_plan($reg, $plan_key, $date, $reason, $force) {
	if (!bp_is_group() || !bp_can('subscription')) return bp_t('Handlingen kræver retten Ændre abonnementer','The action requires the right Change subscriptions');
	$l = partner_link((int)$reg['id']);
	if (!$l || $l['access'] != 'owner') return bp_t('Koncernen ejer ikke selskabet','The group does not own the company');
	$c = ent_catalog();
	if (!isset($c['plans'][$plan_key])) return bp_t('Ukendt pakke','Unknown plan');
	if (function_exists('ent_live_usage_quick') && !$force) {
		$use = ent_live_usage_quick($reg);
		if (!$use) return bp_t('Selskabets forbrug kunne ikke læses, så pakken er ikke skiftet. Prøv igen om lidt.','The company\'s usage could not be read, so the plan was not changed. Try again shortly.');
		$conf = ent_conflicts($plan_key, $use);
		if ($conf) return bp_t('Pakken er ikke skiftet, fordi selskabet bruger mere, end den nye pakke tillader:','The plan was not changed because the company uses more than the new plan allows:').' '.implode(' ', $conf);
	}
	$e = ent_set_plan((int)$reg['id'], $plan_key, $date, trim($reason).' ('.bp_t('skiftet af koncernen','changed by the group').': '.bp_display_name().')');
	if ($e) return $e;
	bp_mail(bp_saldi_mail(), '[Koncernpanel] Pakkeskift: '.$reg['regnskab'], bp_mail_wrap('Pakkeskift i koncern', array(bp_h(bp_partner()['name']).' har skiftet '.bp_h($reg['regnskab']).' (id '.(int)$reg['id'].') til '.bp_h($c['plans'][$plan_key]['name']).' fra '.bp_h($date ?: date('Y-m-d')).'. Opdatér genfaktureringen.')));
	return '';
}
function bp_url($page, $params = array()) { # absolute link to a page in admin/ (for mails)
	$host = partner_mail_host(); # 20261109 CL/ASR a trusted host, never one taken from the request's Host header (review #960)
	$dir = rtrim(dirname((string)($_SERVER['PHP_SELF'] ?? '/admin/x.php')), '/');
	if (basename($dir) != 'admin') $dir = preg_replace('#/[^/]*$#', '', $dir).'/admin';
	return 'https://'.$host.$dir.'/'.$page.($params ? '?'.http_build_query($params) : '');
}
function bp_mail($to, $subject, $html) {
	if (!$to || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
	if (php_sapi_name() == 'cli') return true; # tests and jobs never send
	if (function_exists('vr_mail')) return vr_mail($to, $subject, $html);
	return @mail($to, '=?UTF-8?B?'.base64_encode($subject).'?=', $html, "From: Saldi <info@saldi.dk>\r\nReply-To: info@saldi.dk\r\nContent-Type: text/html; charset=UTF-8\r\n");
}
function bp_mail_wrap($title, $lines, $btnText = '', $btnUrl = '') { # one plain, readable mail layout
	$h = "<div style=\"font-family:Inter,Segoe UI,system-ui,sans-serif;font-size:15px;line-height:1.6;color:#0b1a3a;max-width:560px\"><p style=\"font-size:18px;font-weight:600;margin:0 0 12px\">".bp_h($title)."</p>";
	foreach ((array)$lines as $l) $h .= "<p style=\"margin:0 0 10px\">".$l."</p>";
	if ($btnUrl) $h .= "<p style=\"margin:18px 0\"><a href=\"".bp_h($btnUrl)."\" style=\"background:#014294;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px;font-weight:600\">".bp_h($btnText)."</a></p><p style=\"font-size:13px;color:#5b6b85\">".bp_t('Virker knappen ikke, så kopiér dette link:','If the button does not work, copy this link:')."<br>".bp_h($btnUrl)."</p>";
	return $h."<p style=\"color:#5b6b85;font-size:13px;margin-top:18px\">".bp_t('Venlig hilsen','Kind regards')."<br>Saldi · Danosoft ApS</p></div>";
}
function bp_saldi_mail() { # where requests to Saldi go
	$r = db_fetch_array(db_select("select var_value from settings where var_grp = 'admin' and var_name = 'partner_request_mail'", __FILE__ . " linje " . __LINE__));
	return ($r && filter_var($r['var_value'], FILTER_VALIDATE_EMAIL)) ? $r['var_value'] : 'info@saldi.dk';
}
// A login name the login page keeps as typed (index/login.php sanitize_input() drops other characters, e.g. an apostrophe).
function bp_login_name_ok($un) {
	return (bool)preg_match('/^[\p{L}\p{M}\p{N}\p{Sc} @._+\-!#%()*,:=?\[\]^{|}~`\/]+$/u', (string)$un);
}
function bp_login_name_msg() {
	return bp_t('Brugernavnet må kun indeholde bogstaver, tal, mellemrum og tegn som . _ - @ (ikke apostrof eller anførselstegn)','The username may only contain letters, digits, spaces and characters like . _ - @ (no apostrophe or quotes)');
}
function bp_bool($v) {
	return $v === 't' || $v === true || $v === '1' || $v === 1;
}
function bp_log($action, $rid = null, $details = '') {
	partner_log($action, $rid, bp_pid() ?: null, $details);
}

// ---------- customers of the current partner ----------
// Rows: regnskab + link + plan + trial + cache + responsible + open items. Scoped by partner_ledgers() (employee scope).
function bp_customers($includeClosed = true, $wholeFirm = false) { # $wholeFirm: every linked ledger, also outside the employee's scope (firm-level prices)
	static $cache = array();
	$k = ($includeClosed ? 'all' : 'open').($wholeFirm ? '-firm' : '');
	if (isset($cache[$k])) return $cache[$k];
	bp_tables_ensure();
	$pid = bp_pid();
	if ($wholeFirm) {
		$ids = array();
		if ($pid) {
			$hm = bp_partner();
			if (!empty($hm['home_regnskab_id'])) $ids[] = (int)$hm['home_regnskab_id'];
			$q = db_select("select regnskab_id from regnskab_partners where partner_id = '$pid' and until is null", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) $ids[] = (int)$r['regnskab_id'];
			$ids = array_values(array_unique($ids));
		}
	} else {
		$ids = partner_ledgers();
		if ($ids === null) $ids = array();
	}
	$out = array();
	if (!$ids) return $cache[$k] = $out;
	$in = implode(',', array_map('intval', $ids));
	$plans = function_exists('ent_plans_by_ledger') ? ent_plans_by_ledger() : array();
	$ent = array();
	if (function_exists('ent_tables_ensure')) {
		ent_tables_ensure();
		$q = db_select("select regnskab_id, subscription_status, current_period_end from regnskab_entitlements where regnskab_id in ($in)", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $ent[(int)$r['regnskab_id']] = $r;
	}
	$trial = array();
	if (db_fetch_array(db_select("SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'regnskab_trial'", __FILE__ . " linje " . __LINE__))) {
		$q = db_select("select * from regnskab_trial where regnskab_id in ($in)", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $trial[(int)$r['regnskab_id']] = $r;
	}
	$cache_rows = array();
	$q = db_select("select * from partner_ledger_cache where regnskab_id in ($in)", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $cache_rows[(int)$r['regnskab_id']] = $r;
	$links = array();
	$q = db_select("select rp.*, b.brugernavn as resp_login, pu.name as resp_name from regnskab_partners rp left join brugere b on b.id = rp.responsible_bruger_id left join partner_users pu on pu.bruger_id = rp.responsible_bruger_id where rp.partner_id = '$pid' and rp.until is null and rp.regnskab_id in ($in)", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $links[(int)$r['regnskab_id']] = $r;
	$props = array();
	if (db_fetch_array(db_select("SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'partner_proposals'", __FILE__ . " linje " . __LINE__))) {
		$q = db_select("select regnskab_id, status, kind, key, decided_at, created from partner_proposals where partner_id = '$pid' and regnskab_id in ($in) and (status = 'open' or decided_at >= now() - interval '30 days')", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $props[(int)$r['regnskab_id']][] = $r;
	}
	$reqs = array();
	$q = db_select("select regnskab_id, kind, status, created from partner_requests where partner_id = '$pid' and status = 'open' and regnskab_id in ($in)", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $reqs[(int)$r['regnskab_id']][] = $r;
	$oth = array();
	$q = db_select("select rp.regnskab_id, p.name from regnskab_partners rp join partners p on p.id = rp.partner_id where rp.partner_id <> '$pid' and rp.payer = 'partner' and rp.until is null and rp.regnskab_id in ($in)", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $oth[(int)$r['regnskab_id']] = $r['name']; # 20261109 CL/ASR another firm that pays through its own link, for the payer label (bp_payer_html(), review #960)
	$favs = bp_favorites();
	$home = (int)(bp_partner()['home_regnskab_id'] ?? 0);
	$q = db_select("select id, regnskab, db, lukket, lukkes, sidst, posteret, posteringer, brugerantal, email, betalt_til from regnskab where id in ($in) order by regnskab", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$id = (int)$r['id'];
		$closed = ($r['lukket'] == 'on');
		if (!$includeClosed && $closed) continue;
		$r['closed'] = $closed;
		$r['is_home'] = ($id == $home);
		$r['link'] = isset($links[$id]) ? $links[$id] : null;
		$r['payer'] = $r['link'] ? $r['link']['payer'] : 'customer';
		$r['other_payer'] = isset($oth[$id]) ? $oth[$id] : null;
		$r['responsible_id'] = $r['link'] ? (int)$r['link']['responsible_bruger_id'] : 0;
		$r['responsible'] = $r['link'] ? ($r['link']['resp_name'] ?: $r['link']['resp_login']) : '';
		$r['plan_key'] = isset($plans[$id]) ? $plans[$id] : null;
		$r['plan_name'] = $r['plan_key'] && function_exists('ent_plan_name') ? ent_plan_name($r['plan_key']) : ($r['plan_key'] ?: '');
		$r['sub_status'] = isset($ent[$id]) ? $ent[$id]['subscription_status'] : '';
		$r['period_end'] = isset($ent[$id]) ? $ent[$id]['current_period_end'] : null;
		$r['trial'] = isset($trial[$id]) ? $trial[$id] : null;
		$r['trial_left'] = $r['trial'] ? (int)round((strtotime($r['trial']['ends']) - strtotime(date('Y-m-d'))) / 86400) : null;
		$r['cache'] = isset($cache_rows[$id]) ? $cache_rows[$id] : null;
		$r['cvr'] = $r['cache'] ? (string)$r['cache']['cvr'] : '';
		$r['firma'] = $r['cache'] ? (string)$r['cache']['firma'] : '';
		$r['open_journals'] = $r['cache'] ? (int)$r['cache']['open_journals'] : 0;
		$r['journal_lines'] = $r['cache'] ? (int)$r['cache']['journal_lines'] : 0;
		$r['pool_docs'] = $r['cache'] ? (int)$r['cache']['pool_docs'] : 0;
		$r['proposals'] = isset($props[$id]) ? $props[$id] : array();
		$r['requests'] = isset($reqs[$id]) ? $reqs[$id] : array();
		$r['fav'] = in_array($id, $favs);
		$r['status'] = bp_status($r);
		$r['attention'] = bp_attention($r);
		$r['work'] = ($r['open_journals'] > 0 || $r['pool_docs'] > 0);
		$out[$id] = $r;
	}
	return $cache[$k] = $out;
}
function bp_customer($rid) {
	$c = bp_customers(true);
	return isset($c[(int)$rid]) ? $c[(int)$rid] : null;
}
// Subscription/ledger status: [key, text, dot]
function bp_status($r) {
	if ($r['closed']) return array('closed', bp_t('Lukket','Closed'), 'vr-off');
	if ($r['sub_status'] == 'canceled') return array('canceled', bp_t('Opsagt','Cancelled').($r['period_end'] ? ' · '.bp_t('ophører','ends').' '.bp_date($r['period_end']) : ''), 'vr-warn');
	if ($r['trial'] && !$r['trial']['resolved'] && $r['trial_left'] !== null) {
		if ($r['trial_left'] >= 0) return array('trial', bp_t('Prøveperiode','Trial').' · '.($r['trial_left'] == 0 ? bp_t('sidste dag','last day') : $r['trial_left'].' '.($r['trial_left'] == 1 ? bp_t('dag','day') : bp_t('dage','days'))), $r['trial_left'] <= 7 ? 'vr-warn' : 'vr-ok');
		if (!$r['plan_key'] || $r['trial']['resolved'] != 'paid') return array('trial_over', bp_t('Prøve udløbet','Trial ended'), 'vr-bad');
	}
	return array('active', bp_t('Aktiv','Active'), 'vr-ok');
}
// Things that need a decision or follow-up (not daily work): list of [kind, text, href]
function bp_attention($r) {
	$id = (int)$r['id'];
	$o = array();
	$st = $r['status'][0];
	if ($st == 'trial' && $r['trial_left'] <= 7) $o[] = array('trial_soon', bp_t('Prøveperioden udløber om','Trial ends in').' '.$r['trial_left'].' '.($r['trial_left'] == 1 ? bp_t('dag','day') : bp_t('dage','days')), "bogholder_panel.php?regnskab_id=$id&tab=abonnement");
	if ($st == 'trial_over') $o[] = array('trial_over', bp_t('Prøveperioden er udløbet uden pakke','Trial ended without a plan'), "bogholder_panel.php?regnskab_id=$id&tab=abonnement");
	if ($st == 'canceled') $o[] = array('canceled', bp_t('Abonnementet er opsagt','Subscription cancelled'), "bogholder_panel.php?regnskab_id=$id&tab=abonnement");
	foreach ($r['proposals'] as $p) {
		if ($p['status'] == 'open') $o[] = array('proposal_open', bp_t('Opgradering afventer kundens accept','Upgrade awaits the customer'), "bogholder_panel.php?regnskab_id=$id&tab=abonnement");
		elseif (in_array($p['status'], array('rejected','expired'))) $o[] = array('proposal_failed', bp_t('Opgradering blev ikke gennemført','Upgrade was not completed').' ('.($p['status'] == 'rejected' ? bp_t('afvist','rejected') : bp_t('udløbet','expired')).')', "bogholder_panel.php?regnskab_id=$id&tab=abonnement");
	}
	foreach ($r['requests'] as $rq) $o[] = array('request_open', bp_request_label($rq['kind']).' · '.bp_t('afventer','awaiting').' '.($rq['kind'] == 'payer_to_customer' ? bp_t('kunden','the customer') : 'Saldi'), "bogholder_panel.php?regnskab_id=$id&tab=handlinger");
	return $o;
}

// ---------- work cache: open journals and documents in the pool, company details ----------
// 20261203 CL/ASR Returns the accounts read; $failed counts those that could not be read. A failed read no longer uses the budget,
//                  so accounts whose database is missing cannot keep the rest from being read; failed attempts have their own cap (review #960).
function bp_cache_refresh(&$rows, $force = false, $max = 80, &$failed = null) {
	global $sqhost, $squser, $sqpass;
	bp_tables_ensure();
	$n = 0;
	$failed = 0;
	$cut = time() - BP_CACHE_SECONDS;
	$due = array();
	foreach ($rows as $id => $r) {
		$c = $r['cache'];
		if (!$force && $c && $c['checked_at'] && strtotime($c['checked_at']) > $cut) continue;
		if ($r['closed'] && $c) continue;
		$due[] = $id;
	}
	if (count($due) > $max) {
		$o = random_int(0, count($due) - 1);
		$due = array_merge(array_slice($due, $o), array_slice($due, 0, $o));
	} # 20261203 CL/ASR a random starting point, so accounts that cannot be read cannot keep the same later ones waiting every time (review #960)
	foreach ($due as $id) {
		if ($n >= $max || $failed >= $max) break;
		unset($r);
		$r = &$rows[$id];
		$live = bp_ledger_live($r);
		if (!$live['ok']) {
			$failed++;
			continue;
		}
		$n++;
		# 20261205 ASR each text within its cache column's width (partnerPanelSchema.php), and one upsert, so two refreshes of a new account cannot both insert (CodeRabbit on #960)
		$v = array();
		foreach (array('firma' => 120, 'cvr' => 20, 'email' => 120, 'tlf' => 40, 'addr1' => 120, 'postnr' => 10, 'bynavn' => 60, 'kontakt' => 120) as $f => $len) $v[$f] = "'".db_escape_string(mb_substr((string)$live[$f], 0, $len))."'";
		foreach (array('open_journals','journal_lines','pool_docs','users_active') as $f) $v[$f] = ($live[$f] === null ? 'NULL' : (int)$live[$f]);
		db_modify("insert into partner_ledger_cache (regnskab_id, ".implode(', ', array_keys($v)).", checked_at) values ('$id', ".implode(', ', $v).", now()) on conflict (regnskab_id) do update set ".implode(', ', array_map(fn($k) => "$k = excluded.$k", array_keys($v))).", checked_at = excluded.checked_at", __FILE__ . " linje " . __LINE__);
		$r['cache'] = db_fetch_array(db_select("select * from partner_ledger_cache where regnskab_id = '$id'", __FILE__ . " linje " . __LINE__));
		$r['cvr'] = (string)$live['cvr'];
		$r['firma'] = (string)$live['firma'];
		$r['open_journals'] = (int)$live['open_journals'];
		$r['journal_lines'] = (int)$live['journal_lines'];
		$r['pool_docs'] = (int)$live['pool_docs'];
		$r['work'] = ($r['open_journals'] > 0 || $r['pool_docs'] > 0);
	}
	unset($r);
	return $n;
}
// 20261203 CL/ASR Connects to a customer database. db_connect() sets the global connection before it returns, so a failed
//                  connect left it false and the next master query failed too; the master connection is opened again then (review #960).
function bp_tenant_connect($rdb) {
	global $sqhost, $squser, $sqpass;
	if (!$rdb || !db_exists($rdb)) return false;
	if (@db_connect($sqhost, $squser, $sqpass, $rdb, __FILE__ . " linje " . __LINE__)) return true;
	include(__DIR__."/connect.php");
	return false;
}
// 20261203 CL/ASR Customer users that take a plan seat, counted on the customer connection: auditor and bookkeeper rows (brugere.revisor) do not (review #960).
function bp_ledger_seats_used() {
	$rev = db_fetch_array(db_select("select 1 from information_schema.columns where table_schema = current_schema() and table_name = 'brugere' and column_name = 'revisor'", __FILE__ . " linje " . __LINE__));
	$r = db_fetch_array(db_select("select count(*) as n from brugere".($rev ? " where revisor is not true" : ""), __FILE__ . " linje " . __LINE__));
	return (int)($r['n'] ?? 0);
}
// Live read in one customer database (cheap queries only).
function bp_ledger_live($reg) {
	global $sqhost, $squser, $sqpass;
	$u = array('ok' => false, 'firma' => '', 'cvr' => '', 'email' => '', 'tlf' => '', 'addr1' => '', 'postnr' => '', 'bynavn' => '', 'kontakt' => '', 'open_journals' => null, 'journal_lines' => null, 'pool_docs' => null, 'users_active' => null);
	if (!bp_tenant_connect($reg['db'])) return $u;
	$u['ok'] = true;
	$bad = false;
	$one = function($q) use (&$bad) {
		$res = @db_select($q, __FILE__ . " linje " . __LINE__);
		if ($res === false) {
			$bad = true;
			return array();
		}
		$r = @db_fetch_array($res);
		return $r ? $r : array();
	}; # 20261205 ASR a failed read is not a count of zero (CodeRabbit on #960)
	if (tbl_exists('adresser')) {
		$r = $one("select firmanavn, cvrnr, email, tlf, addr1, postnr, bynavn, kontakt from adresser where art = 'S' order by id limit 1");
		if ($r) {
			$u['firma'] = (string)$r['firmanavn'];
			$u['cvr'] = str_replace(' ', '', preg_replace('/^DK\s*/i', '', trim((string)$r['cvrnr'])));
			foreach (array('email','tlf','addr1','postnr','bynavn','kontakt') as $f) $u[$f] = (string)$r[$f];
		}
	}
	if (tbl_exists('kladdeliste')) {
		$r = $one("select count(*) as n from kladdeliste where bogfort = '-'");
		$u['open_journals'] = (int)($r['n'] ?? 0);
	}
	if (tbl_exists('kassekladde')) {
		$r = $one("select count(*) as n from kassekladde");
		$u['journal_lines'] = (int)($r['n'] ?? 0);
	}
	if (tbl_exists('pool_files')) {
		$r = $one("select count(*) as n from pool_files");
		$u['pool_docs'] = (int)($r['n'] ?? 0);
	}
	if (tbl_exists('brugere')) {
		$cols = array();
		$q = db_select("select column_name from information_schema.columns where table_schema = current_schema() and table_name = 'brugere'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $cols[] = $r['column_name'];
		$r = $one("select count(*) as n from brugere".(in_array('revisor', $cols) ? " where revisor is not true" : ""));
		$u['users_active'] = (int)($r['n'] ?? 0);
	}
	include(__DIR__."/connect.php");
	if ($bad) $u['ok'] = false; # the cache keeps its earlier figures
	return $u;
}
function bp_cache_age($rows) {
	$t = null;
	foreach ($rows as $r) {
		if ($r['cache'] && $r['cache']['checked_at'] && (!$t || $r['cache']['checked_at'] < $t)) $t = $r['cache']['checked_at'];
	}
	return $t;
}

// ---------- favourites and recently opened ----------
function bp_favorites() {
	static $f = null;
	if ($f !== null) return $f;
	bp_tables_ensure();
	$f = array();
	$q = db_select("select regnskab_id from partner_favorites where bruger_id = '".(int)bp_me()['id']."'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $f[] = (int)$r['regnskab_id'];
	return $f;
}
function bp_fav_toggle($rid) {
	$uid = (int)bp_me()['id'];
	$rid = (int)$rid;
	if (db_fetch_array(db_select("select 1 from partner_favorites where bruger_id = '$uid' and regnskab_id = '$rid'", __FILE__ . " linje " . __LINE__))) {
		db_modify("delete from partner_favorites where bruger_id = '$uid' and regnskab_id = '$rid'", __FILE__ . " linje " . __LINE__);
		return false;
	}
	if (!partner_can($rid, 'open')) return null; # 20261205 ASR a favourite only for an account the user can open; one already set can always be removed (review #960)
	db_modify("insert into partner_favorites (bruger_id, regnskab_id) values ('$uid', '$rid')", __FILE__ . " linje " . __LINE__);
	return true;
}
function bp_recent_add($rid) {
	$uid = (int)bp_me()['id'];
	$rid = (int)$rid;
	if (!$uid || !$rid) return;
	db_modify("delete from partner_recent where bruger_id = '$uid' and regnskab_id = '$rid'", __FILE__ . " linje " . __LINE__);
	db_modify("insert into partner_recent (bruger_id, regnskab_id) values ('$uid', '$rid')", __FILE__ . " linje " . __LINE__);
	db_modify("delete from partner_recent where bruger_id = '$uid' and regnskab_id not in (select regnskab_id from partner_recent where bruger_id = '$uid' order by opened_at desc limit 12)", __FILE__ . " linje " . __LINE__);
}
function bp_recent($limit = 6) {
	$o = array();
	$q = db_select("select regnskab_id, opened_at from partner_recent where bruger_id = '".(int)bp_me()['id']."' order by opened_at desc limit ".(int)$limit, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $o[(int)$r['regnskab_id']] = $r['opened_at'];
	return $o;
}

// ---------- pricing for the bookkeeper scheme (provisional) ----------
function bp_tiers() {
	bp_tables_ensure();
	$o = array();
	$q = db_select("select * from partner_pricing_tiers order by min_count", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $o[] = $r;
	return $o;
}
function bp_finans_price_ore() {
	if (function_exists('ent_catalog')) {
		$c = ent_catalog();
		if (isset($c['plans']['finans']) && $c['plans']['finans']['price_ore'] !== null) return (int)$c['plans']['finans']['price_ore'];
	}
	return 9900;
}
// [count, list_ore, discount_pct, total_ore, avg_ore, tier]
function bp_price_calc($n) {
	$n = max(0, (int)$n);
	$list = bp_finans_price_ore();
	$pct = 0;
	$tier = null;
	foreach (bp_tiers() as $t) {
		if ($n >= (int)$t['min_count'] && ($t['max_count'] === null || $n <= (int)$t['max_count'])) {
			$pct = (float)$t['discount_pct'];
			$tier = $t;
		}
	}
	$total = (int)round($n * $list * (1 - $pct / 100));
	return array($n, $list, $pct, $total, $n ? (int)round($total / $n) : 0, $tier);
}
function bp_scheme_rows() {
	return array_filter(bp_customers(false, true), fn($r) => $r['payer'] == 'partner' && !$r['closed']);
}
function bp_kr($ore) {
	return number_format($ore / 100, 0, ',', '.').' kr.';
}

// ---------- invitations (employees and customer users) ----------
function bp_invite_create($kind, $rid, $name, $email, $opt = array()) {
	bp_tables_ensure();
	$email = trim((string)$email);
	$name = trim((string)$name);
	if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) {
		return array(0, bp_t('Skriv en gyldig e-mail på højst 120 tegn','Enter a valid e-mail of at most 120 characters'));
	}
	if (mb_strlen($name) > 120) {
		return array(0, bp_t('Navnet må højst være 120 tegn','The name may be at most 120 characters'));
	}
	if (!in_array($kind, array('employee', 'customer_user'), true)) return array(0, 'Ukendt type');
	if ($kind == 'customer_user' && !partner_can((int)$rid, 'open')) return array(0, bp_t('Regnskabet er ikke tilknyttet','The account is not linked'));
	if ($kind == 'customer_user' && !(bp_can('users') && bp_can('work'))) return array(0, bp_t('Kundebrugere med alle rettigheder kræver rettighederne Administrere brugere og Arbejde i regnskaber','Customer users with all rights require the rights Manage users and Work in accounts')); # 20261109 CL/ASR for every caller, as on the card (review #960)
	if ($kind == 'employee') {
		list($sc, $sids) = bp_invite_scope($opt['scope'] ?? 'all');
		$ge = bp_grant_error($opt['partner_role'] ?? 'employee', explode(',', (string)($opt['rights'] ?? '')), $sc, $sids);
		if ($ge) return array(0, $ge);
	} # 20261109 CL/ASR no more than the sender may give
	if (db_fetch_array(db_select("select 1 from partner_invites where partner_id = '".bp_pid()."' and kind = '$kind' and email = '".db_escape_string($email)."' and status = 'sent' and expires_at >= current_date".($rid ? " and regnskab_id = '".(int)$rid."'" : ""), __FILE__ . " linje " . __LINE__))) return array(0, bp_t('Der er allerede en åben invitation til den e-mail','There is already an open invitation for that e-mail'));
	$tok = bp_token();
	$exp = date('Y-m-d', strtotime('+'.BP_INVITE_DAYS.' days'));
	$r = db_fetch_array(db_select("insert into partner_invites (partner_id, kind, regnskab_id, name, email, partner_role, rights, scope, role, message, token, created_by, sent_at, expires_at, replaces_user_id) values ('".bp_pid()."', '$kind', ".($rid ? "'".(int)$rid."'" : 'NULL').", '".db_escape_string($name)."', '".db_escape_string($email)."', '".db_escape_string((string)($opt['partner_role'] ?? 'employee'))."', '".db_escape_string((string)($opt['rights'] ?? 'work'))."', '".db_escape_string((string)($opt['scope'] ?? 'all'))."', '".db_escape_string((string)($opt['role'] ?? 'all'))."', '".db_escape_string((string)($opt['message'] ?? ''))."', '$tok', '".(int)bp_me()['id']."', now(), '$exp', ".(!empty($opt['replaces']) ? "'".(int)$opt['replaces']."'" : 'NULL').") returning id", __FILE__ . " linje " . __LINE__));
	$id = (int)($r['id'] ?? 0);
	if (!$id) {
		return array(0, bp_t('Invitationen kunne ikke gemmes','The invitation could not be saved'));
	}
	$sent = bp_invite_mail($id);
	bp_log('partner.invite_sent', $rid ?: null, "$kind: $name <$email>".(!empty($opt['replaces']) ? ' (udskifter bruger '.(int)$opt['replaces'].')' : ''));
	return array($id, $sent ? '' : bp_mail_failed_msg(bp_t('Invitationen','The invitation'), $email)); # 20261203 CL/ASR saved but not sent: say so and point to Send igen (review #960)
}
function bp_invite_mail($id) {
	$i = db_fetch_array(db_select("select i.*, p.name as pname, r.regnskab from partner_invites i join partners p on p.id = i.partner_id left join regnskab r on r.id = i.regnskab_id where i.id = '".(int)$id."'", __FILE__ . " linje " . __LINE__));
	if (!$i) return;
	$url = bp_url('bogholder_godkend.php', array('t' => $i['token']));
	if ($i['kind'] == 'employee') $html = bp_mail_wrap(bp_t('Du er inviteret som medarbejder hos','You are invited as an employee of').' '.$i['pname'], array(bp_h(bp_display_name()).' '.bp_t('har inviteret dig til at arbejde i','has invited you to work in').' '.bp_h($i['pname']).bp_t('s kunderegnskaber i Saldi. Du vælger selv brugernavn og adgangskode.','\'s customer accounts in Saldi. You choose your own username and password.'), $i['message'] ? '<i>'.bp_h($i['message']).'</i>' : '', bp_t('Linket virker til','The link works until').' '.bp_date($i['expires_at']).'.'), bp_t('Opret dit login','Create your login'), $url);
	else $html = bp_mail_wrap(bp_t('Dit login til','Your login to').' '.$i['regnskab'].' '.bp_t('i Saldi','in Saldi'), array(bp_h($i['pname']).' '.bp_t('har oprettet adgang til dig i regnskabet','has set up access for you in the account').' <b>'.bp_h($i['regnskab']).'</b>. '.bp_t('Du vælger selv brugernavn og adgangskode.','You choose your own username and password.'), $i['message'] ? '<i>'.bp_h($i['message']).'</i>' : '', bp_t('Linket virker til','The link works until').' '.bp_date($i['expires_at']).'.'), bp_t('Opret dit login','Create your login'), $url);
	return bp_mail($i['email'], ($i['kind'] == 'employee' ? bp_t('Invitation til','Invitation to').' '.$i['pname'] : 'Saldi: '.$i['regnskab']), $html);
}
function bp_mail_failed_msg($what, $to) {
	return $what.' '.bp_t('er gemt, men e-mailen til','is saved, but the e-mail to').' '.$to.' '.bp_t('kunne ikke sendes. Brug Send igen, når mailen virker.','could not be sent. Use Resend once mail works.');
}
function bp_invite_resend($id) {
	$i = bp_invite_get($id);
	if (!$i || !in_array($i['status'], array('sent', 'expired'), true)) return bp_t('Invitationen er ikke åben','The invitation is not open');
	if ($i['kind'] == 'employee') {
		list($sc, $sids) = bp_invite_scope($i['scope']);
		$ge = bp_grant_error($i['partner_role'], explode(',', (string)$i['rights']), $sc, $sids);
		if ($ge) return $ge;
	} # 20261109 CL/ASR the resender vouches for it and becomes its sender (checked again on acceptance)
	elseif (!bp_can('work')) return bp_t('Kundebrugere med alle rettigheder kræver også rettigheden Arbejde i regnskaber','Customer users with all rights also require the right Work in accounts'); # 20261109 CL/ASR as for a new customer user invitation (review #960)
	if (!db_fetch_array(db_select("update partner_invites set status = 'sent', expires_at = '".date('Y-m-d', strtotime('+'.BP_INVITE_DAYS.' days'))."', sent_at = now(), created_by = '".(int)bp_me()['id']."' where id = '".(int)$id."' and status in ('sent', 'expired') returning id", __FILE__ . " linje " . __LINE__))) return bp_t('Invitationen er ikke åben','The invitation is not open');
	$sent = bp_invite_mail($id);
	bp_log('partner.invite_resent', $i['regnskab_id'] ?: null, $i['email']);
	return $sent ? '' : bp_mail_failed_msg(bp_t('Invitationen','The invitation'), $i['email']);
}
function bp_invite_revoke($id) {
	$i = bp_invite_get($id);
	if (!$i || $i['status'] != 'sent') return bp_t('Invitationen er ikke åben','The invitation is not open');
	if (!db_fetch_array(db_select("update partner_invites set status = 'revoked' where id = '".(int)$id."' and status = 'sent' returning id", __FILE__ . " linje " . __LINE__))) return bp_t('Invitationen er ikke åben','The invitation is not open');
	bp_log('partner.invite_revoked', $i['regnskab_id'] ?: null, $i['email']);
	return '';
}
// An employee invitation's scope: 'all', or 'sel:' + ledger ids (may be empty = no customers yet). Older rows hold the bare id list.
function bp_invite_scope($s) {
	if ($s === null || $s === 'all') return array('all', array());
	return array('selected', array_values(array_filter(array_map('intval', explode(',', preg_replace('/^sel:/', '', (string)$s))))));
}
// 20261109 CL/ASR On acceptance (no login): an employee invitation still needs a sender who may give what it gives (review #960).
//                 The sender must be active in the firm; an owner may give everything, an employee with Manage users only the rights and customers they hold, never the owner role.
//                 A customer user invitation needs a sender who is still active in the firm, still holds Manage users and Work in accounts (an owner holds all rights) and still sees the customer, so a deactivated, demoted or removed employee's open invitations die with their access.
//                 Either kind needs a firm that Saldi still lets manage users (partners.can_manage_users), as sending does.
// 20261203 CL/ASR A stored rights list as partner_user_can() reads it: trimmed entries, null or '' = the legacy 'work', '-' = no rights (review #960).
function bp_rights_list($s) {
	return ($s === null || $s === '') ? array('work') : array_values(array_filter(array_map('trim', explode(',', (string)$s)), 'strlen'));
}
function bp_invite_sender_error($i) {
	$no = 'Invitationen kan ikke længere bruges, fordi den, der sendte den, ikke længere må give den adgang. Bed firmaet om en ny invitation.';
	$s = db_fetch_array(db_select("select partner_role, rights, scope, active from partner_users where bruger_id = '".(int)$i['created_by']."' and partner_id = '".(int)$i['partner_id']."'", __FILE__ . " linje " . __LINE__));
	if ($i['kind'] == 'customer_user') $no = 'Invitationen kan ikke længere bruges, fordi den, der sendte den, ikke længere må give adgang til regnskabet. Bed din bogholder om en ny invitation.';
	if (!$s || !($s['active'] === null || bp_bool($s['active']))) return $no;
	$pf = db_fetch_array(db_select("select can_manage_users from partners where id = '".(int)$i['partner_id']."'", __FILE__ . " linje " . __LINE__));
	if (!$pf || !bp_bool($pf['can_manage_users'])) return $no; # 20261109 CL/ASR Saldi still lets the firm manage users
	$sr = bp_rights_list($s['rights']);
	if ($i['kind'] == 'customer_user') return (($s['partner_role'] == 'owner' || (in_array('users', $sr, true) && in_array('work', $sr, true))) && ($s['scope'] != 'selected' || db_fetch_array(db_select("select 1 from partner_user_access where bruger_id = '".(int)$i['created_by']."' and regnskab_id = '".(int)$i['regnskab_id']."'", __FILE__ . " linje " . __LINE__)))) ? '' : $no; # 20261109 CL/ASR a customer login needs a sender who is still active, still holds Manage users and Work in accounts and still sees the customer
	if ($s['partner_role'] == 'owner') return '';
	if ($i['partner_role'] == 'owner' || !in_array('users', $sr, true) || array_diff(array_intersect(array_keys(partner_rights_all()), array_map('trim', explode(',', (string)$i['rights']))), $sr)) return $no;
	list($sc, $ids) = bp_invite_scope($i['scope']);
	if ($s['scope'] != 'selected') return '';
	if ($sc != 'selected') return $no;
	$mine = array();
	$q = db_select("select a.regnskab_id from partner_user_access a join regnskab_partners rp on rp.regnskab_id = a.regnskab_id and rp.partner_id = '".(int)$i['partner_id']."' and rp.until is null where a.bruger_id = '".(int)$i['created_by']."'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $mine[] = (int)$r['regnskab_id'];
	return array_diff($ids, $mine) ? $no : '';
}
function bp_invite_get($id) {
	$i = db_fetch_array(db_select("select * from partner_invites where id = '".(int)$id."' and partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__));
	return ($i && (!$i['regnskab_id'] || partner_can((int)$i['regnskab_id'], 'open'))) ? $i : null;
}
function bp_invites($status = null) {
	bp_tables_ensure();
	db_modify("update partner_invites set status = 'expired' where status = 'sent' and expires_at < current_date", __FILE__ . " linje " . __LINE__);
	$o = array();
	$q = db_select("select i.*, r.regnskab, b.brugernavn as by_login from partner_invites i left join regnskab r on r.id = i.regnskab_id left join brugere b on b.id = i.created_by where i.partner_id = '".bp_pid()."'".($status ? " and i.status = '".db_escape_string($status)."'" : "")." order by i.id desc", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if (!$r['regnskab_id'] || partner_can((int)$r['regnskab_id'], 'open')) $o[] = $r;
	}
	return $o;
}

// ---------- access requests to existing ledgers ----------
// 20261109 CL/ASR The firm never sees the e-mail of an account it has no access to, only a masked form such as k***@d***.dk (review #960).
function bp_mask_email($e) {
	return preg_match('/^(.)[^@]*@(.).*?(\.[^.@]*)?$/u', (string)$e, $m) ? $m[1].'***@'.$m[2].'***'.($m[3] ?? '') : '***';
}
// 20261109 CL/ASR The accounts a firm may look up and ask for access to: not the master database, not closed (review #960).
function bp_findable_where() {
	global $sqdb;
	return "db != '".db_escape_string($sqdb)."' and coalesce(lukket,'') != 'on'";
}
// Find a ledger by number, name or (cached) CVR. Returns [row|null, note]
function bp_find_ledger($s) {
	$s = trim((string)$s);
	if ($s === '') return array(null, bp_t('Skriv regnskabsnummer, navn eller CVR','Enter account number, name or CVR'));
	$w = bp_findable_where();
	if (ctype_digit($s) && strlen($s) == 8) {
		$q = db_select("select r.id, r.regnskab, r.email from partner_ledger_cache c join regnskab r on r.id = c.regnskab_id where c.cvr = '".db_escape_string($s)."' and $w order by r.id limit 2", __FILE__ . " linje " . __LINE__);
		$m = array();
		while ($r = db_fetch_array($q)) $m[] = $r;
		if (count($m) == 1) return array($m[0], '');
		if ($m) return array(null, bp_t('Flere regnskaber har det CVR – brug regnskabsnummeret','Several accounts have that CVR – use the account number'));
		return array(null, bp_t('Ingen kunde med det CVR-nummer er kendt. Prøv regnskabsnummer eller navn.','No customer with that CVR is known. Try the account number or name.'));
	}
	if (ctype_digit($s)) {
		$r = db_fetch_array(db_select("select id, regnskab, email from regnskab where id = '".(int)$s."' and $w", __FILE__ . " linje " . __LINE__));
		return $r ? array($r, '') : array(null, bp_t('Intet regnskab med det nummer','No account with that number'));
	}
	$q = db_select("select id, regnskab, email from regnskab where lower(regnskab) = lower('".db_escape_string($s)."') and $w", __FILE__ . " linje " . __LINE__);
	$rows = array();
	while ($r = db_fetch_array($q)) $rows[] = $r; # 20261109 CL/ASR the exact name, so % and _ cannot probe other accounts' names (review #960)
	if (count($rows) == 1) return array($rows[0], '');
	if (count($rows) > 1) return array(null, bp_t('Flere regnskaber matcher – brug regnskabsnummeret','Several accounts match – use the account number'));
	return array(null, bp_t('Intet regnskab med det navn. Navnet skal skrives præcist, som kunden har det i Saldi.','No account with that name. The name must match the customer\'s name in Saldi exactly.'));
}
function bp_access_request_create($rid, $message) {
	bp_tables_ensure();
	$rid = (int)$rid;
	$pid = bp_pid();
	// Serialize request creation on the same ledger row used for access decisions.
	transaktion('begin');
	$reg = db_fetch_array(db_select("select id, regnskab, email from regnskab where id = '$rid' and ".bp_findable_where()." for update", __FILE__ . " linje " . __LINE__));
	if (!$reg) {
		transaktion('rollback');
		return array(0, bp_t('Regnskabet findes ikke','Account not found')); # 20261109 CL/ASR the same accounts as the search (review #960)
	}
	if (partner_link($rid)) {
		transaktion('rollback');
		return array(0, bp_t('I har allerede adgang til regnskabet','You already have access to the account'));
	}
	if (db_fetch_array(db_select("select 1 from partner_access_requests where partner_id = '$pid' and regnskab_id = '$rid' and status = 'open'", __FILE__ . " linje " . __LINE__))) {
		transaktion('rollback');
		return array(0, bp_t('Der er allerede en åben anmodning','There is already an open request'));
	}
	$to = filter_var((string)$reg['email'], FILTER_VALIDATE_EMAIL) ? $reg['email'] : bp_saldi_mail();
	$tok = bp_token();
	$exp = date('Y-m-d', strtotime('+'.BP_INVITE_DAYS.' days'));
	$r = db_fetch_array(db_select("insert into partner_access_requests (partner_id, regnskab_id, requested_by, message, token, sent_to, sent_at, expires_at) values ('$pid', '$rid', '".(int)bp_me()['id']."', '".db_escape_string($message)."', '$tok', '".db_escape_string($to)."', now(), '$exp') returning id", __FILE__ . " linje " . __LINE__));
	if (empty($r['id'])) {
		transaktion('rollback');
		return array(0, bp_t('Anmodningen kunne ikke gemmes','The request could not be saved'));
	}
	transaktion('commit');
	$sent = bp_access_request_mail((int)$r['id']);
	bp_log('partner.access_requested', $rid, 'regnskab nr. '.$rid.' → '.($to == $reg['email'] ? bp_mask_email($to) : 'Saldi').($message ? ' – '.$message : ''));
	if (!$sent) return array((int)$r['id'], bp_mail_failed_msg(bp_t('Anmodningen','The request'), $to == $reg['email'] ? bp_mask_email($to) : 'Saldi')); # 20261203 CL/ASR saved but not sent (review #960)
	return array((int)$r['id'], $to == $reg['email'] ? '' : bp_t('Regnskabet har ingen e-mail – anmodningen er sendt til Saldi, som godkender på kundens vegne.','The account has no e-mail – the request went to Saldi, who approves on the customer\'s behalf.'));
}
function bp_access_request_mail($id) {
	$a = db_fetch_array(db_select("select a.*, p.name as pname, p.cvr as pcvr, p.kind as pkind, r.regnskab from partner_access_requests a join partners p on p.id = a.partner_id join regnskab r on r.id = a.regnskab_id where a.id = '".(int)$id."'", __FILE__ . " linje " . __LINE__));
	if (!$a) return false;
	$url = bp_url('bogholder_godkend.php', array('t' => $a['token']));
	if ($a['pkind'] == 'koncern') { # 20261109 CL/ASR says what approval does (review #960): the group becomes owner and the company moves to the parent's invoice, unless the account already has an owner
		$own = bp_group_takes_owner((int)$a['regnskab_id'], (int)$a['partner_id']);
		$op = $own ? bp_other_payer((int)$a['regnskab_id'], (int)$a['partner_id']) : null; # 20261109 CL/ASR another firm that pays keeps paying
		$what = $own ? bp_t('som et selskab i koncernen. Godkender I, bliver koncernen ejer af regnskabet i Saldi og kan styre brugere og skifte pakke uden at spørge jer.','as a company in the group. If you approve, the group becomes the owner of the account in Saldi and can manage users and change the plan without asking you.').' '.($op ? bp_h($op['name']).' '.bp_t('betaler i dag for regnskabet, så betalingen ændres ikke.','pays for the account today, so the payment does not change.') : bp_t('Regnskabet kommer på hovedselskabets samlede faktura fra næste periode, og Saldi flytter faktureringen.','The account goes on the parent company\'s combined invoice from next period, and Saldi moves the invoicing.')).' '.bp_t('Andre bogholderes adgang ændres ikke.','Other bookkeepers\' access does not change.') : bp_t('som et selskab i koncernen. Regnskabet har allerede en ejer i Saldi, så godkender I, kan koncernens medarbejdere åbne og bogføre i regnskabet, men koncernen bliver ikke ejer. Pakke, betaling og andre bogholderes adgang ændres ikke.','as a company in the group. The account already has an owner in Saldi, so if you approve, the group\'s employees can open and post in the account, but the group does not become its owner. Plan, payment and other bookkeepers\' access do not change.');
		return bp_mail($a['sent_to'], bp_t('Tilknytning af','Linking').' '.$a['regnskab'].' '.bp_t('til','to').' '.$a['pname'], bp_mail_wrap($a['regnskab'].' '.bp_t('tilknyttes koncernen','joins the group').' '.$a['pname'], array(bp_h($a['pname']).' '.bp_t('vil tilknytte regnskabet','wants to link the account').' <b>'.bp_h($a['regnskab']).'</b> '.$what, $a['message'] ? '<i>'.bp_h($a['message']).'</i>' : '', bp_t('Linket virker til','The link works until').' '.bp_date($a['expires_at']).'.'), bp_t('Se anmodningen','View the request'), $url));
	}
	$html = bp_mail_wrap($a['pname'].' '.bp_t('beder om adgang til','requests access to').' '.$a['regnskab'], array(bp_h($a['pname']).($a['pcvr'] ? ' (CVR '.bp_h($a['pcvr']).')' : '').' '.bp_t('vil gerne arbejde i jeres regnskab','would like to work in your account').' <b>'.bp_h($a['regnskab']).'</b> '.bp_t('i Saldi. Giver du adgang, kan deres medarbejdere åbne og bogføre i regnskabet. Pakke, betaling og andre bogholderes adgang ændres ikke.','in Saldi. If you approve, their employees can open and post in the account. Plan, payment and other bookkeepers\' access are not changed.'), $a['message'] ? '<i>'.bp_h($a['message']).'</i>' : '', bp_t('Du kan altid fjerne adgangen igen. Linket virker til','You can always remove the access again. The link works until').' '.bp_date($a['expires_at']).'.'), bp_t('Se anmodningen','View the request'), $url);
	return bp_mail($a['sent_to'], bp_t('Anmodning om adgang til','Access request for').' '.$a['regnskab'], $html);
}
// 20261205 ASR The account's name shows only once the customer has approved: a number the firm typed must not tell it whose account that is (review #960).
function bp_access_requests($status = null) {
	bp_tables_ensure();
	db_modify("update partner_access_requests set status = 'expired', decided_at = now() where status = 'open' and expires_at < current_date", __FILE__ . " linje " . __LINE__);
	$o = array();
	$q = db_select("select a.*, r.regnskab, b.brugernavn as by_login from partner_access_requests a join regnskab r on r.id = a.regnskab_id left join brugere b on b.id = a.requested_by where a.partner_id = '".bp_pid()."'".($status ? " and a.status = '".db_escape_string($status)."'" : "")." order by a.id desc", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($r['status'] != 'approved') $r['regnskab'] = bp_t('Regnskab nr.','Account no.').' '.(int)$r['regnskab_id'];
		$o[] = $r;
	}
	return $o;
}
function bp_access_request_resend($id) {
	$a = db_fetch_array(db_select("select * from partner_access_requests where id = '".(int)$id."' and partner_id = '".bp_pid()."' and status = 'open'", __FILE__ . " linje " . __LINE__));
	if (!$a) return bp_t('Anmodningen er ikke åben','The request is not open');
	db_modify("update partner_access_requests set expires_at = '".date('Y-m-d', strtotime('+'.BP_INVITE_DAYS.' days'))."', sent_at = now() where id = '".(int)$id."'", __FILE__ . " linje " . __LINE__);
	$sent = bp_access_request_mail((int)$id);
	bp_log('partner.access_request_resent', (int)$a['regnskab_id'], $a['sent_to'] == bp_saldi_mail() ? 'Saldi' : bp_mask_email($a['sent_to']));
	return $sent ? '' : bp_mail_failed_msg(bp_t('Anmodningen','The request'), $a['sent_to'] == bp_saldi_mail() ? 'Saldi' : bp_mask_email($a['sent_to']));
}
function bp_access_request_cancel($id) {
	$a = db_fetch_array(db_select("select * from partner_access_requests where id = '".(int)$id."' and partner_id = '".bp_pid()."' and status = 'open'", __FILE__ . " linje " . __LINE__));
	if (!$a) return bp_t('Anmodningen er ikke åben','The request is not open');
	if (!db_fetch_array(db_select("update partner_access_requests set status = 'cancelled', decided_at = now(), decided_by = '".db_escape_string(bp_me()['brugernavn'])."' where id = '".(int)$id."' and status = 'open' returning id", __FILE__ . " linje " . __LINE__))) return bp_t('Anmodningen er ikke åben','The request is not open');
	bp_log('partner.access_request_cancelled', (int)$a['regnskab_id'], '');
	return '';
}
// 20261109 CL/ASR A group that is let in becomes the account's owner only when no other partner owns it (addendum 29/10: "koncernen bliver ejer (hvis ingen anden ejer)").
//                 The approval page, the mail and bp_access_request_decide() use this one rule.
function bp_group_takes_owner($rid, $pid) {
	return !db_fetch_array(db_select("select 1 from regnskab_partners where regnskab_id = '".(int)$rid."' and access = 'owner' and until is null and partner_id <> '".(int)$pid."'", __FILE__ . " linje " . __LINE__));
}
// The terms bind approval to the existing paying firm when ownership and payment are separate.
function bp_access_terms($rid, $pid, ?array &$payer = null): string {
	$payer = null;
	$k = db_fetch_array(db_select("select kind from partners where id = '".(int)$pid."'", __FILE__ . " linje " . __LINE__));
	if (!$k || $k['kind'] != 'koncern' || !bp_group_takes_owner($rid, $pid)) return 'access';
	$payer = bp_other_payer($rid, $pid);
	return $payer ? 'owner:'.(int)$payer['id'] : 'owner+payer';
}
// Customer (or Saldi) decides via the token page. $by = text for the log. $terms = the terms the page showed (bp_access_terms()), null when not known.
function bp_access_request_decide($token, $accept, $by, $terms = null) {
	# 20261203 CL/ASR one transaction: the request row and the account's active links are locked first, so the terms checked are the terms written, a link ending or a payer change on the account waits for the decision, and a second click waits and then finds the request decided (review #960)
	transaktion('begin');
	$fail = function ($m) {
		transaktion('rollback');
		return $m;
	};
	$a = db_fetch_array(db_select("select a.*, p.name as pname from partner_access_requests a join partners p on p.id = a.partner_id where a.token = '".db_escape_string($token)."' and a.status = 'open' for update of a", __FILE__ . " linje " . __LINE__));
	if (!$a) return $fail(bp_t('Anmodningen er ikke længere åben','The request is no longer open'));
	if ($a['expires_at'] < date('Y-m-d')) {
		db_modify("update partner_access_requests set status = 'expired', decided_at = now() where id = '".(int)$a['id']."'", __FILE__ . " linje " . __LINE__);
		transaktion('commit');
		return bp_t('Anmodningen er udløbet','The request has expired');
	}
	$rid = (int)$a['regnskab_id'];
	$pid = (int)$a['partner_id'];
	db_fetch_array(db_select("select id from regnskab where id = '$rid' for update", __FILE__ . " linje " . __LINE__)); # 20261203 CL/ASR decisions on the same account wait for each other, and the terms below are read after the previous one committed
	$lq = db_select("select id from regnskab_partners where regnskab_id = '$rid' and until is null for update", __FILE__ . " linje " . __LINE__);
	while (db_fetch_array($lq)); # held until the commit
	if ($accept) {
		$cl = db_fetch_array(db_select("select lukket from regnskab where id = '$rid'", __FILE__ . " linje " . __LINE__));
		if (!$cl || $cl['lukket'] == 'on') return $fail(bp_t('Regnskabet er lukket, så der kan ikke gives adgang til det. Afvis anmodningen, eller kontakt Saldi.','The account is closed, so access cannot be given. Reject the request, or contact Saldi.'));
	} # 20261203 CL/ASR (review #960)
	if ($accept && $terms !== null && $terms !== bp_access_terms($rid, $pid)) return $fail(bp_t('Vilkårene har ændret sig, siden siden blev vist. Læs dem igen, og godkend på ny.','The terms have changed since the page was shown. Read them again and approve again.')); # 20261203 CL/ASR (review #960)
	$saldiMail = null;
	if ($accept && !db_fetch_array(db_select("select 1 from regnskab_partners where regnskab_id = '$rid' and partner_id = '$pid' and until is null", __FILE__ . " linje " . __LINE__))) {
		$kind = db_fetch_array(db_select("select kind from partners where id = '$pid'", __FILE__ . " linje " . __LINE__));
		$acc = ($kind && $kind['kind'] == 'koncern' && bp_group_takes_owner($rid, $pid)) ? 'owner' : 'full'; # a group owns the companies it takes in
		# 20261203 CL/ASR a link another firm creates at this moment is not locked above; the unique indexes on regnskab_partners (one active link per firm, one active owner) settle it,
		#                  and ON CONFLICT turns the loser into the changed-terms message instead of a database error (review #960)
		if (!db_fetch_array(db_select("insert into regnskab_partners (regnskab_id, partner_id, access, created_by, note, payer) values ('$rid', '$pid', '$acc', ".((int)$a['requested_by'] ?: 'NULL').", 'godkendt af $by', 'customer') on conflict do nothing returning id", __FILE__ . " linje " . __LINE__))) return $fail(bp_t('Vilkårene har ændret sig, siden siden blev vist. Læs dem igen, og godkend på ny.','The terms have changed since the page was shown. Read them again and approve again.'));
		partner_log('partner.link_added', $rid, $pid, $a['pname']." ($acc) – ".bp_t('adgang godkendt af','access approved by').' '.$by);
		if ($acc == 'owner' && !bp_other_payer($rid, $pid)) { # group rule: invoiced via the parent unless changed; 20261109 CL/ASR not while another firm pays for the account (review #960)
			bp_set_payer($rid, $pid, 'partner', bp_t('selskabet er optaget i koncernen','the company joined the group'));
			$rn = db_fetch_array(db_select("select regnskab from regnskab where id = '$rid'", __FILE__ . " linje " . __LINE__));
			$rn = $rn ? $rn['regnskab'] : "id $rid"; # 20261109 CL/ASR Saldi moves the invoicing by hand, as after a payer change in the group panel (review #960)
			$saldiMail = array('[Koncernpanel] Betaler ændret: '.$rn, bp_mail_wrap('Betaler ændret i koncern', array(bp_h($a['pname']).': '.bp_h($rn).' (id '.$rid.') er optaget i koncernen og ejes nu af koncernen (godkendt af '.bp_h($by).'). Selskabet faktureres nu via hovedselskabet. Opdatér faktureringen.'))); # mailed after the commit
		}
	}
	db_modify("update partner_access_requests set status = '".($accept ? 'approved' : 'rejected')."', decided_at = now(), decided_by = '".db_escape_string($by)."' where id = '".(int)$a['id']."'", __FILE__ . " linje " . __LINE__);
	partner_log($accept ? 'partner.access_approved' : 'partner.access_rejected', $rid, $pid, $by);
	transaktion('commit');
	if ($saldiMail) bp_mail(bp_saldi_mail(), $saldiMail[0], $saldiMail[1]);
	return '';
}

// ---------- requests to Saldi and the customer (payer, cancellation, archiving) ----------
function bp_request_kinds() {
	return array('payer_to_partner' => array(bp_t('Firmaet overtager betalingen','The firm takes over payment'), bp_t('Kundens Finans-abonnement flyttes ind i jeres bogholderordning. I faktureres fra næste periode; kundens egen fakturering stopper. Saldi gennemfører skiftet.','The customer\'s Finans subscription moves into your scheme. You are invoiced from next period; the customer\'s own invoicing stops. Saldi completes the change.')), 'payer_to_customer' => array(bp_t('Kunden overtager betalingen','The customer takes over payment'), bp_t('Regnskabet forlader jeres ordning, og kunden faktureres selv fra næste periode. Kunden skal acceptere via e-mail, før skiftet sker. Jeres mængderabat beregnes på ét regnskab mindre.','The account leaves your scheme and the customer is invoiced from next period. The customer must accept by e-mail first. Your volume discount is recalculated on one account less.')), 'cancel_subscription' => array(bp_t('Opsig abonnementet','Cancel the subscription'), bp_t('Abonnementet ophører ved periodens udløb, og regnskabet lukkes derefter. Data bevares, men ingen kan logge ind. Saldi gennemfører opsigelsen og bekræfter datoen.','The subscription ends at period end and the account is then closed. Data is kept, but no one can log in. Saldi completes the cancellation and confirms the date.')), 'archive' => array(bp_t('Arkivér regnskabet','Archive the account'), bp_t('Regnskabet lukkes for login og bevares som arkiv. Et betalende abonnement skal opsiges først. Saldi gennemfører arkiveringen.','The account is closed for login and kept as an archive. A paid subscription must be cancelled first. Saldi completes the archiving.')));
}
function bp_request_label($kind) {
	$k = bp_request_kinds();
	return isset($k[$kind]) ? $k[$kind][0] : $kind;
}
function bp_request_create($rid, $kind, $details, $date = '') {
	bp_tables_ensure();
	$rid = (int)$rid;
	$pid = bp_pid();
	$kinds = bp_request_kinds();
	if (!isset($kinds[$kind])) return bp_t('Ukendt handling','Unknown action');
	if (!partner_link($rid)) return bp_t('Regnskabet er ikke tilknyttet','The account is not linked');
	if (db_fetch_array(db_select("select 1 from partner_requests where partner_id = '$pid' and regnskab_id = '$rid' and kind = '$kind' and status = 'open'", __FILE__ . " linje " . __LINE__))) return bp_t('Der er allerede en åben anmodning af den type','There is already an open request of that type');
	if (trim((string)$details) === '') return bp_t('Begrundelse er påkrævet','A reason is required');
	$reg = db_fetch_array(db_select("select regnskab, email from regnskab where id = '$rid'", __FILE__ . " linje " . __LINE__));
	$toCustomer = ($kind == 'payer_to_customer');
	$to = $toCustomer ? (filter_var((string)$reg['email'], FILTER_VALIDATE_EMAIL) ? $reg['email'] : '') : bp_saldi_mail();
	if ($toCustomer && !$to) return bp_t('Regnskabet har ingen e-mail, så kunden kan ikke acceptere. Bed Saldi om hjælp.','The account has no e-mail, so the customer cannot accept. Ask Saldi for help.');
	$tok = $toCustomer ? bp_token() : null;
	$ef = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date) ? "'$date'" : 'NULL';
	$r = db_fetch_array(db_select("insert into partner_requests (partner_id, regnskab_id, kind, details, effective_from, token, sent_to, created_by) values ('$pid', '$rid', '$kind', '".db_escape_string($details)."', $ef, ".($tok ? "'$tok'" : 'NULL').", '".db_escape_string($to)."', '".(int)bp_me()['id']."') returning id", __FILE__ . " linje " . __LINE__));
	$p = bp_partner();
	if ($toCustomer) bp_mail($to, bp_t('Betaling for','Payment for').' '.$reg['regnskab'].' '.bp_t('i Saldi','in Saldi'), bp_mail_wrap($p['name'].' '.bp_t('foreslår, at I selv betaler for','proposes that you pay for').' '.$reg['regnskab'], array(bp_h($p['name']).' '.bp_t('betaler i dag for jeres Saldi-abonnement. De foreslår, at I overtager betalingen fra næste periode. Accepterer I, fakturerer Saldi jer direkte for pakken','pays for your Saldi subscription today. They propose that you take over payment from next period. If you accept, Saldi invoices you directly for the plan').' <b>'.bp_h(bp_customer($rid)['plan_name'] ?: 'Finans').'</b>.', '<i>'.bp_h($details).'</i>', bp_t('Intet ændres, før I accepterer.','Nothing changes until you accept.')), bp_t('Se forslaget','View the proposal'), bp_url('bogholder_godkend.php', array('t' => $tok))));
	else bp_mail($to, '[Bogholderpanel] '.$kinds[$kind][0].': '.$reg['regnskab'], bp_mail_wrap($kinds[$kind][0].' – '.$reg['regnskab'].' (id '.$rid.')', array(bp_t('Fra','From').': '.bp_h($p['name']).' / '.bp_h(bp_display_name()), ($ef != 'NULL' ? bp_t('Ønsket dato','Requested date').': '.bp_date($date).'<br>' : '').bp_t('Begrundelse','Reason').': '.bp_h($details), bp_t('Gennemfør ændringen, og markér derefter anmodningen som håndteret (eller afvis den) på kundens kort i operatørpanelet under Oversigt › Anmodninger fra bogholdere. Anmodning nr.','Make the change, then mark the request as handled (or reject it) on the customer\'s card in the operator panel under Overview › Requests from accountants. Request no.').' '.(int)$r['id'].'.'), bp_t('Åbn kundens kort','Open the customer\'s card'), bp_url('operator_panel.php', array('regnskab_id' => $rid)).'#anmodninger')); # 20261109 CL/ASR the operator panel lists and closes these requests (review #960)
	bp_log('partner.request_created', $rid, $kinds[$kind][0].($ef != 'NULL' ? " fra $date" : '').' – '.$details.' → '.$to);
	return '';
}
function bp_requests($rid = null, $status = null) {
	bp_tables_ensure();
	$o = array();
	$q = db_select("select q.*, r.regnskab, b.brugernavn as by_login from partner_requests q join regnskab r on r.id = q.regnskab_id left join brugere b on b.id = q.created_by where q.partner_id = '".bp_pid()."'".($rid ? " and q.regnskab_id = '".(int)$rid."'" : "").($status ? " and q.status = '".db_escape_string($status)."'" : "")." order by q.id desc", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $o[] = $r;
	return $o;
}
function bp_request_cancel($id, $rid) { # 20261109 CL/ASR only a request on the account the action is posted for, so the customer scope holds (review #960)
	$r = db_fetch_array(db_select("select * from partner_requests where id = '".(int)$id."' and partner_id = '".bp_pid()."' and regnskab_id = '".(int)$rid."' and status = 'open'", __FILE__ . " linje " . __LINE__));
	if (!$r) return bp_t('Anmodningen er ikke åben','The request is not open');
	if (!db_fetch_array(db_select("update partner_requests set status = 'cancelled', decided_at = now(), decided_by = '".db_escape_string(bp_me()['brugernavn'])."' where id = '".(int)$id."' and status = 'open' returning id", __FILE__ . " linje " . __LINE__))) return bp_t('Anmodningen er ikke længere åben','The request is no longer open');
	bp_log('partner.request_cancelled', (int)$r['regnskab_id'], bp_request_label($r['kind']));
	$back = bp_request_payer_back($r, bp_display_name().': '.bp_t('anmodningen er annulleret','the request was cancelled'));
	if ($r['kind'] != 'payer_to_customer') { # 20261109 CL/ASR Saldi was asked by mail, so Saldi is told by mail that the request is withdrawn
		$reg = db_fetch_array(db_select("select regnskab from regnskab where id = '".(int)$r['regnskab_id']."'", __FILE__ . " linje " . __LINE__));
		$rn = $reg ? $reg['regnskab'] : 'id '.(int)$r['regnskab_id'];
		bp_mail(bp_saldi_mail(), '[Bogholderpanel] '.bp_t('Anmodning trukket tilbage','Request withdrawn').': '.$rn, bp_mail_wrap(bp_request_label($r['kind']).' – '.bp_t('trukket tilbage','withdrawn').' – '.$rn.' (id '.(int)$r['regnskab_id'].')', array(bp_t('Fra','From').': '.bp_h(bp_partner()['name']).' / '.bp_h(bp_display_name()), bp_t('Firmaet har trukket anmodning nr.','The firm has withdrawn request no.').' '.(int)$r['id'].' '.bp_t('tilbage, så den skal ikke gennemføres.','so it must not be carried out.').' '.($back ? bp_t('Kunden står igen som betaler i panelet. Har I allerede flyttet faktureringen til firmaet, så flyt den tilbage til kunden.','The customer is the payer again in the panel. If you have already moved the invoicing to the firm, move it back to the customer.') : bp_t('Har I allerede gennemført den, så kontakt firmaet.','If you have already carried it out, contact the firm.')))));
	}
	return '';
}
// 20261109 CL/ASR Saldi's side of the requests (review #960): the customer card in the operator panel lists the open requests to Saldi and closes them as handled or rejected, with an optional note to the firm.
//                 The firm registers itself as payer when it asks to take over payment, so a payer request that is rejected (or withdrawn by the firm) gives the payment back to the customer.
function bp_request_payer_back($r, $by) {
	if ($r['kind'] != 'payer_to_partner') return false;
	$rid = (int)$r['regnskab_id'];
	$pid = (int)$r['partner_id'];
	return bp_payer_locked($rid, $pid, 'customer', $by, fn() => bp_firm_pays($rid, $pid) ? '' : 'not paying', false) === '';
} # 20261203 CL/ASR under the account lock, checked again there (CodeRabbit's fifth round on #960)
// 20261109 CL/ASR A request lives only while its firm still has the link it was made under (review #960).
//                 When Saldi unlinks or moves the account, or closes the firm, the firm's open requests on it are closed as cancelled, so Saldi is not asked to act on them and the customer cannot accept them.
//                 Only when the firm ended that link itself (its note carries bp_self_end_mark()) does a cancellation or archiving it asked for stay open for Saldi, as the panel told the firm; a payer request always ends with the link.
function bp_self_end_mark() {
	return ' | afsluttet af bogholder: ';
} # appended to regnskab_partners.note by the firm's own unlink (admin/bogholder_panel.php)
function bp_requests_sweep($rid = 0) {
	$self = "exists (select 1 from regnskab_partners re where re.regnskab_id = q.regnskab_id and re.partner_id = q.partner_id and re.since <= q.created and re.until >= q.created and re.note like '%".db_escape_string(trim(bp_self_end_mark()))."%')"; # the link the request was made under was ended by the firm itself
	$q = db_select("update partner_requests q set status = 'cancelled', decided_at = now(), decided_by = 'adgang ophørt' where q.status = 'open'".($rid ? " and q.regnskab_id = '".(int)$rid."'" : "")." and not exists (select 1 from regnskab_partners rp where rp.regnskab_id = q.regnskab_id and rp.partner_id = q.partner_id and rp.until is null and rp.since <= q.created) and (q.kind in ('payer_to_partner', 'payer_to_customer') or not $self) returning q.regnskab_id, q.partner_id, q.kind", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) partner_log('partner.request_cancelled', (int)$r['regnskab_id'], (int)$r['partner_id'], bp_request_label($r['kind']).' – '.bp_t('firmaets adgang til regnskabet er ophørt','the firm\'s access to the account has ended'));
}
// 20261109 CL/ASR Another firm that pays for the account through its own active link, or null (review #960).
//                 The panel never makes a second firm the payer: a group that is let in, a group's payer switch and a bookkeeper taking over payment all leave the payment as it is while another firm pays.
function bp_other_payer($rid, $pid) {
	$r = db_fetch_array(db_select("select p.id, p.name from regnskab_partners rp join partners p on p.id = rp.partner_id where rp.regnskab_id = '".(int)$rid."' and rp.partner_id <> '".(int)$pid."' and rp.payer = 'partner' and rp.until is null limit 1", __FILE__ . " linje " . __LINE__));
	return $r ?: null;
}
function bp_saldi_requests($rid) {
	bp_requests_sweep($rid);
	$o = array();
	$q = db_select("select q.*, p.name as pname, p.status as pstatus, exists (select 1 from regnskab_partners rp where rp.regnskab_id = q.regnskab_id and rp.partner_id = q.partner_id and rp.until is null) as has_link, b.brugernavn as by_login from partner_requests q join partners p on p.id = q.partner_id left join brugere b on b.id = q.created_by where q.regnskab_id = '".(int)$rid."' and q.status = 'open' and q.kind <> 'payer_to_customer' order by q.id", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $o[] = $r;
	return $o;
}
function bp_request_settle($id, $rid, $done, $note, $by) {
	bp_requests_sweep($rid); # 20261109 CL/ASR also when the page was drawn before the firm's link ended
	$r = db_fetch_array(db_select("select * from partner_requests where id = '".(int)$id."' and regnskab_id = '".(int)$rid."' and status = 'open' and kind <> 'payer_to_customer'", __FILE__ . " linje " . __LINE__));
	if (!$r || !db_fetch_array(db_select("update partner_requests set status = '".($done ? 'done' : 'rejected')."', decided_at = now(), decided_by = '".db_escape_string(mb_substr($by, 0, 60))."', note = '".db_escape_string($note)."' where id = '".(int)$id."' and status = 'open' returning id", __FILE__ . " linje " . __LINE__))) return bp_t('Anmodningen er ikke længere åben','The request is no longer open'); # one decision per request, also on a double click
	if (!$done) bp_request_payer_back($r, $by.': '.bp_t('anmodningen er afvist','the request was rejected'));
	partner_log($done ? 'partner.request_done' : 'partner.request_rejected', (int)$rid, (int)$r['partner_id'], bp_request_label($r['kind']).' – '.$by.($note !== '' ? ': '.$note : ''));
	return '';
}
// Customer accepts a payer change via the token page.
function bp_request_decide($token, $accept, $by) {
	$r = db_fetch_array(db_select("select q.*, p.name as pname from partner_requests q join partners p on p.id = q.partner_id where q.token = '".db_escape_string($token)."' and q.status = 'open'", __FILE__ . " linje " . __LINE__));
	if (!$r) return bp_t('Forslaget er ikke længere åbent','The proposal is no longer open');
	$rid = (int)$r['regnskab_id'];
	$pid = (int)$r['partner_id'];
	$l = partner_link($rid, $pid); # 20261109 CL/ASR only while the firm still has its link and still pays; otherwise the proposal is closed and nothing changes (review #960)
	if (!$l || $l['payer'] != 'partner') {
		db_modify("update partner_requests set status = 'cancelled', decided_at = now(), decided_by = '".db_escape_string($by)."' where id = '".(int)$r['id']."' and status = 'open'", __FILE__ . " linje " . __LINE__);
		partner_log('partner.request_cancelled', $rid, $pid, bp_request_label($r['kind']).' – '.bp_t('firmaet betaler ikke længere for regnskabet','the firm no longer pays for the account'));
		return bp_t('Forslaget gælder ikke længere, fordi','The proposal no longer applies, because').' '.$r['pname'].' '.bp_t('ikke længere betaler for regnskabet. Intet er ændret.','no longer pays for the account. Nothing was changed.');
	}
	# 20261205 ASR the decision is recorded only while the request is still open, and an acceptance records it under the same account lock as the payer change, so a request the firm withdrew or the sweep closed meanwhile is neither accepted nor rejected (review #960)
	$claim = fn() => db_fetch_array(db_select("update partner_requests set status = '".($accept ? 'approved' : 'rejected')."', decided_at = now(), decided_by = '".db_escape_string($by)."' where id = '".(int)$r['id']."' and status = 'open' returning id", __FILE__ . " linje " . __LINE__)) ? '' : 'closed';
	$e = $accept ? bp_payer_locked($rid, $pid, 'customer', $by, fn() => bp_firm_pays($rid, $pid) ? $claim() : 'not paying', false) : $claim();
	if ($e === 'closed') return bp_t('Forslaget er ikke længere åbent','The proposal is no longer open');
	if ($e !== '') {
		db_modify("update partner_requests set status = 'cancelled', decided_at = now(), decided_by = '".db_escape_string($by)."' where id = '".(int)$r['id']."' and status = 'open'", __FILE__ . " linje " . __LINE__);
		return bp_t('Forslaget gælder ikke længere, fordi','The proposal no longer applies, because').' '.$r['pname'].' '.bp_t('ikke længere betaler for regnskabet. Intet er ændret.','no longer pays for the account. Nothing was changed.');
	} # 20261203 CL/ASR under the account lock, with the firm's payment checked again there (CodeRabbit's fifth round on #960)
	partner_log($accept ? 'partner.request_approved' : 'partner.request_rejected', $rid, $pid, bp_request_label($r['kind']).' – '.$by);
	if ($accept) bp_mail(bp_saldi_mail(), '[Bogholderpanel] Betaler skiftet til kunden: regnskab '.$rid, bp_mail_wrap('Kunden overtager betalingen', array('Regnskab id '.$rid.' – kunden har accepteret at overtage betalingen fra '.bp_h($r['pname']).'. Opdatér faktureringen i faktureringsregnskabet.')));
	return '';
}
// Set who pays on the link (the panel's own flag) and mirror it to the operator's payer where possible.
function bp_set_payer($rid, $pid, $payer, $by) {
	db_modify("update regnskab_partners set payer = '".($payer == 'partner' ? 'partner' : 'customer')."' where regnskab_id = '".(int)$rid."' and partner_id = '".(int)$pid."' and until is null", __FILE__ . " linje " . __LINE__);
	$p = db_fetch_array(db_select("select * from partners where id = '".(int)$pid."'", __FILE__ . " linje " . __LINE__));
	if (!function_exists('ent_actor')) include_once(__DIR__.'/entitlements.php');
	if (!function_exists('bill_set_payer')) include_once(__DIR__.'/../admin/inc_betalinger.php');
	if ($payer == 'partner' || !bp_other_payer($rid, $pid)) # 20261203 CL/ASR a firm stepping back never clears or overrides the billing mirror of another firm that pays (CodeRabbit's fifth round on #960)
	{
		bill_set_payer((int)$rid, ($payer == 'partner' && $p && $p['home_regnskab_id']) ? (int)$p['home_regnskab_id'] : 0);
		if ($payer != 'partner' && $p && ($p['billing_mode'] ?? '') == 'consolidated') db_modify("update regnskab_billing set payer_regnskab_id = '".(int)$rid."' where regnskab_id = '".(int)$rid."'", __FILE__ . " linje " . __LINE__);
	} # the company itself, overriding the partner's consolidated model
	$isK = ($p && $p['kind'] == 'koncern');
	partner_log('partner.payer_changed', (int)$rid, (int)$pid, ($payer == 'partner' ? ($isK ? 'faktureres via hovedselskabet' : 'bogholderfirmaet betaler') : ($isK ? 'selskabet betaler selv' : 'kunden betaler selv')).' – '.$by);
}
// 20261203 CL/ASR A payer change from the panel runs under the account lock that bp_access_request_decide() also takes, and checks for another paying firm only once the lock is held,
//                  so a takeover and a group's approval at the same moment can never leave two firms paying (CodeRabbit's fourth round on #960).
//                  $before runs inside the lock before the change (e.g. the request record) and returns '' or the reason to stop. Returns '' or the reason.
//                  $refuse = false lets a firm step back to 'customer' while another firm pays (bp_set_payer() then leaves that firm's billing mirror alone).
//                  Inside a transaction a caller already holds, it takes the lock in that transaction and leaves begin and commit to the caller.
function bp_payer_locked($rid, $pid, $to, $by, $before = null, $refuse = true) {
	$rid = (int)$rid;
	$pid = (int)$pid;
	$own = empty($GLOBALS['db_transaktion_depth']);
	if ($own) transaktion('begin');
	$stop = function ($m) use ($own) {
		if ($own) transaktion('rollback');
		return $m;
	};
	db_fetch_array(db_select("select id from regnskab where id = '$rid' for update", __FILE__ . " linje " . __LINE__));
	if (!partner_link($rid, $pid)) return $stop(bp_t('Regnskabet er ikke tilknyttet','The account is not linked')); # 20261205 ASR read under the lock: a link that ended meanwhile gets no payer and no billing mirror (review #960)
	if ($refuse && bp_other_payer($rid, $pid)) return $stop(bp_t('Et andet firma betaler i dag for regnskabet, så betalingen kan ikke ændres herfra. Kontakt Saldi.','Another firm pays for the account today, so payment cannot be changed from here. Contact Saldi.'));
	if ($before && ($e = $before())) return $stop($e);
	bp_set_payer($rid, $pid, $to, $by);
	if ($own) transaktion('commit');
	return '';
}
// The firm still pays on its active link (read again under the lock).
function bp_firm_pays($rid, $pid) {
	$l = partner_link((int)$rid, (int)$pid);
	return $l && $l['payer'] == 'partner';
}
// An accepted upgrade proposed by the partner moves future payment to the customer (requirement: upgrade from Finans).
// 20261203 CL/ASR Only while the firm has paid since the acceptance: a payer change after the proposal was decided settles who pays, so an old proposal never moves payment back.
//                  The link, the billing mirror and the completion record are written in one transaction, and Saldi is mailed only after the commit (review #960).
function bp_sync_proposals() {
	if (bp_is_group()) return;
	if (!db_fetch_array(db_select("SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = 'partner_proposals'", __FILE__ . " linje " . __LINE__))) return;
	$pid = bp_pid();
	# 20261203 CL/ASR the same rule picks the proposals and is checked again for each one under the account lock, so a second sync that picked the same proposal before the first applied it (and the firm took over payment again) changes nothing (CodeRabbit's sixth round on #960)
	$due = "select pp.id, pp.regnskab_id, pp.key from partner_proposals pp join regnskab_partners rp on rp.regnskab_id = pp.regnskab_id and rp.partner_id = pp.partner_id and rp.until is null where pp.partner_id = '$pid' and pp.kind = 'plan' and pp.status = 'accepted' and rp.payer = 'partner' and pp.decided_at >= rp.since and not exists (select 1 from partner_log l where l.action = 'partner.proposal_payer_applied' and l.details = 'proposal ' || pp.id) and not exists (select 1 from partner_log l2 where l2.action = 'partner.payer_changed' and l2.regnskab_id = pp.regnskab_id and l2.partner_id = pp.partner_id and l2.ts > pp.decided_at)";
	$q = db_select($due, __FILE__ . " linje " . __LINE__);
	$rows = array();
	while ($r = db_fetch_array($q)) $rows[] = $r;
	foreach ($rows as $r) {
		$rr = (int)$r['regnskab_id'];
		if (bp_payer_locked($rr, $pid, 'customer', 'godkendt opgradering til '.$r['key'], function () use ($rr, $pid, $r, $due) {
			if (!db_fetch_array(db_select($due." and pp.id = '".(int)$r['id']."'", __FILE__ . " linje " . __LINE__))) return 'no longer due';
			partner_log('partner.proposal_payer_applied', $rr, $pid, 'proposal '.(int)$r['id']);
			return '';
		}, false) !== '') continue;
		bp_mail(bp_saldi_mail(), '[Bogholderpanel] Opgradering godkendt – kunden betaler selv: regnskab '.(int)$r['regnskab_id'], bp_mail_wrap('Opgradering godkendt', array('Regnskab id '.(int)$r['regnskab_id'].' er opgraderet til '.bp_h($r['key']).' efter forslag fra bogholderen. Fremtidig betaling flyttes til kunden – opdatér faktureringen.')));
	}
}

// ---------- the customer's users (in the customer database) ----------
function bp_ledger_users($reg) {
	global $sqhost, $squser, $sqpass;
	$o = array('ok' => false, 'users' => array());
	if (!bp_tenant_connect($reg['db'])) return $o;
	$o['ok'] = true;
	if (tbl_exists('brugere')) {
		$cols = array();
		$q = db_select("select column_name from information_schema.columns where table_schema = current_schema() and table_name = 'brugere'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $cols[] = $r['column_name'];
		$sel = array('id', 'brugernavn', 'rettigheder');
		foreach (array('email', 'tlf', 'twofactor', 'revisor', 'ansat_id') as $c) $sel[] = in_array($c, $cols) ? $c : "NULL as $c";
		$q = db_select("select ".implode(', ', $sel)." from brugere order by brugernavn", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$r['revisor'] = bp_bool($r['revisor']);
			$r['twofactor'] = bp_bool($r['twofactor']);
			$rt = (string)$r['rettigheder'];
			$r['level'] = (strlen($rt) > 10 && strpos($rt, '1') === false && strpos($rt, '2') === false) ? 'locked' : ((strlen($rt) > 10 && strpos($rt, '0') === false && strpos($rt, '2') === false) ? 'all' : ((strlen($rt) > 10 && strpos($rt, '1') === false) ? 'readonly' : 'limited'));
			$o['users'][] = $r;
		}
	}
	include(__DIR__."/connect.php");
	return $o;
}
function bp_ledger_user_create($reg, $un, $pw, $email, $tlf, $role) {
	global $sqhost, $squser, $sqpass;
	$un = trim((string)$un);
	if ($un === '' || strlen($pw) < 6) return array(0, bp_t('Brugernavn og adgangskode (mindst 6 tegn) er påkrævet','Username and password (at least 6 characters) are required'));
	if (!bp_login_name_ok($un)) return array(0, bp_login_name_msg());
	if (is_input_too_long($un)) return array(0, bp_t('Brugernavnet må højst være 80 tegn','The username may be at most 80 characters'));
	$max = bp_ledger_max_users($reg); # on master, before switching to the customer database
	if (!bp_tenant_connect($reg['db'])) return array(0, bp_t('Kunne ikke forbinde til regnskabet','Could not connect to the account'));
	$fail = function($m) {
		include(__DIR__."/connect.php");
		return array(0, $m);
	};
	if (db_fetch_array(db_select("select id from brugere where brugernavn = '".db_escape_string($un)."'", __FILE__ . " linje " . __LINE__))) return $fail(bp_t('Brugernavnet findes allerede i regnskabet','The username already exists in the account'));
	if ($max !== null && bp_ledger_seats_used() >= $max) return $fail(bp_t('Pakken har ikke flere brugere. Udskift en bruger, eller foreslå en større pakke.','The plan has no more users. Replace a user, or propose a larger plan.'));
	$rights = str_repeat('1', 21); # Saldi has no read-only rights level; the customer's administrator narrows the rights per module
	$ry = db_fetch_array(db_select("select max(kodenr) as k from grupper where art = 'RA'", __FILE__ . " linje " . __LINE__));
	$aar = ($ry && $ry['k']) ? (int)$ry['k'] : 1;
	transaktion('begin'); # the login and its password together
	$r = db_fetch_array(db_select("insert into brugere (brugernavn, kode, rettigheder, regnskabsaar, email, tlf) values ('".db_escape_string($un)."', '', '$rights', '$aar', '".db_escape_string(trim((string)$email))."', '".db_escape_string(trim((string)$tlf))."') returning id", __FILE__ . " linje " . __LINE__));
	$nid = $r ? (int)$r['id'] : 0;
	if (!$nid) {
		transaktion('rollback');
		return $fail(bp_t('Brugeren kunne ikke oprettes i regnskabet','The user could not be created in the account'));
	} # 20261205 ASR (review #960)
	db_modify("update brugere set kode = '".db_escape_string(saldikrypt($nid, $pw))."' where id = '$nid'", __FILE__ . " linje " . __LINE__);
	if (!empty($GLOBALS['db_modify_fejl'])) {
		transaktion('rollback');
		return $fail(bp_t('Brugeren kunne ikke oprettes i regnskabet','The user could not be created in the account'));
	}
	transaktion('commit');
	include(__DIR__."/connect.php");
	bp_log('ledger.user_created', (int)$reg['id'], "$un (alle rettigheder)");
	return array($nid, '');
}
// Users the customer's plan allows (null = no limit). Accounts without a plan keep the old behaviour: regnskab.brugerantal
// was never enforced, and older accounts hold more users than it says.
function bp_ledger_max_users($reg) {
	if (!function_exists('ent_resolve')) include_once(__DIR__.'/entitlements.php');
	$ent = ent_resolve((int)$reg['id']);
	return ($ent['plan'] && $ent['limits']['max_users'] !== null) ? (int)$ent['limits']['max_users'] : null;
}
// Sign the firm's employees out of a customer account (they came in through the panel, so the session is marked revisor).
function bp_end_partner_sessions($rdb, $pid, $bid = 0) {
	if (!$rdb) return;
	db_modify("delete from online where db = '".db_escape_string($rdb)."' and revisor and brugernavn in (select b.brugernavn from brugere b join partner_users pu on pu.bruger_id = b.id where pu.partner_id = '".(int)$pid."'".($bid ? " and pu.bruger_id = '".(int)$bid."'" : "").")", __FILE__ . " linje " . __LINE__);
}
// Lock = no module access (reversible, kept in the account); unlock = all rights again, the customer's admin narrows them.
function bp_ledger_user_set($reg, $uid, $mode) {
	global $sqhost, $squser, $sqpass;
	$uid = (int)$uid;
	if (!bp_tenant_connect($reg['db'])) return bp_t('Kunne ikke forbinde til regnskabet','Could not connect to the account');
	$u = db_fetch_array(db_select("select brugernavn, rettigheder from brugere where id = '$uid'", __FILE__ . " linje " . __LINE__));
	if (!$u) {
		include(__DIR__."/connect.php");
		return bp_t('Brugeren findes ikke','User not found');
	}
	$n = max(21, strlen((string)$u['rettigheder']));
	db_modify("update brugere set rettigheder = '".str_repeat($mode == 'lock' ? '0' : '1', $n)."' where id = '$uid'", __FILE__ . " linje " . __LINE__);
	include(__DIR__."/connect.php"); # back on master before touching online (the $global flag only works when $db was switched)
	if ($mode == 'lock') db_modify("delete from online where db = '".db_escape_string($reg['db'])."' and brugernavn = '".db_escape_string($u['brugernavn'])."'", __FILE__ . " linje " . __LINE__);
	bp_log($mode == 'lock' ? 'ledger.user_locked' : 'ledger.user_unlocked', (int)$reg['id'], $u['brugernavn']);
	return '';
}
function bp_ledger_company_save($reg, $f) {
	global $sqhost, $squser, $sqpass;
	if (isset($f['email']) && mb_strlen(trim((string)$f['email'])) > 60) {
		return bp_t('E-mail må højst være 60 tegn','E-mail may be at most 60 characters');
	}
	if (!bp_tenant_connect($reg['db'])) return bp_t('Kunne ikke forbinde til regnskabet','Could not connect to the account');
	$set = array();
	$ins = array();
	foreach (array('firmanavn' => 60, 'addr1' => 60, 'postnr' => 10, 'bynavn' => 60, 'kontakt' => 60, 'tlf' => 20, 'email' => 60, 'cvrnr' => 20) as $k => $len) {
		if (isset($f[$k])) {
			$ins[$k] = db_escape_string(mb_substr(trim((string)$f[$k]), 0, $len));
			$set[] = "$k = '".$ins[$k]."'";
		}
	} # 20261205 ASR the first insert uses the same widths (CodeRabbit on #960)
	$row = db_fetch_array(db_select("select id from adresser where art = 'S' order by id limit 1", __FILE__ . " linje " . __LINE__));
	if ($row) db_modify("update adresser set ".implode(', ', $set)." where id = '".(int)$row['id']."'", __FILE__ . " linje " . __LINE__);
	else db_modify("insert into adresser (art, ".implode(', ', array_keys($ins)).") values ('S', '".implode("', '", $ins)."')", __FILE__ . " linje " . __LINE__);
	include(__DIR__."/connect.php");
	db_modify("update partner_ledger_cache set checked_at = NULL where regnskab_id = '".(int)$reg['id']."'", __FILE__ . " linje " . __LINE__);
	bp_log('ledger.company_updated', (int)$reg['id'], implode(', ', array_keys($f)));
	return '';
}
function bp_set_responsible($rid, $bid) {
	$bid = (int)$bid;
	if ($bid && !db_fetch_array(db_select("select 1 from partner_users where bruger_id = '$bid' and partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__))) return bp_t('Medarbejderen hører ikke til firmaet','The employee does not belong to the firm');
	db_modify("update regnskab_partners set responsible_bruger_id = ".($bid ?: 'NULL')." where regnskab_id = '".(int)$rid."' and partner_id = '".bp_pid()."' and until is null", __FILE__ . " linje " . __LINE__);
	$n = $bid ? db_fetch_array(db_select("select b.brugernavn, pu.name from brugere b join partner_users pu on pu.bruger_id = b.id where b.id = '$bid'", __FILE__ . " linje " . __LINE__)) : null;
	bp_log('partner.responsible_set', (int)$rid, $n ? ($n['name'] ?: $n['brugernavn']) : 'ingen');
	return '';
}

// ---------- employees ----------
function bp_employees() {
	bp_tables_ensure();
	$o = array();
	$q = db_select("select pu.*, b.brugernavn, b.email, (select count(*) from partner_user_access a where a.bruger_id = pu.bruger_id) as n_scope, (select count(*) from regnskab_partners rp where rp.responsible_bruger_id = pu.bruger_id and rp.partner_id = pu.partner_id and rp.until is null) as n_resp from partner_users pu join brugere b on b.id = pu.bruger_id where pu.partner_id = '".bp_pid()."' order by pu.partner_role desc, coalesce(pu.name, b.brugernavn)", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$r['active'] = bp_bool($r['active']) || $r['active'] === null;
		$r['rights_list'] = ($r['partner_role'] == 'owner') ? array_keys(partner_rights_all()) : (($r['rights'] === null || $r['rights'] === '') ? array('work') : array_filter(array_map('trim', explode(',', $r['rights']))));
		$o[] = $r;
	}
	return $o;
}
function bp_employee($bid) {
	foreach (bp_employees() as $e) {
		if ((int)$e['bruger_id'] == (int)$bid) return $e;
	}
	return null;
}
// 20261109 CL/ASR Limits for employees with the right Manage users (review #960). An owner may do everything.
//                 An employee may not change their own row or an owner's row, may only give the rights they hold and the customers they see (all customers only when they see all), and never the owner role.
//                 The last active owner is never demoted, deactivated or removed, whoever tries.
function bp_my_rights() {
	return array_values(array_filter(array_keys(partner_rights_all()), 'partner_user_can'));
}
function bp_my_scope_all() {
	$u = partner_current_user();
	return $u['partner'] && ($u['partner']['partner_role'] == 'owner' || $u['partner']['scope'] != 'selected');
}
function bp_may_manage($e) {
	return $e && (bp_is_owner() || ($e['partner_role'] != 'owner' && (int)$e['bruger_id'] != (int)bp_me()['id']));
}
function bp_grant_error($role, $rights, $scope, $ids) {
	if (bp_is_owner()) return '';
	if ($role == 'owner') return bp_t('Kun firmaets ejer kan give rollen Ejer','Only the firm\'s owner can give the role Owner');
	if (array_diff(array_intersect(array_keys(partner_rights_all()), (array)$rights), bp_my_rights())) return bp_t('Du kan ikke give rettigheder, som du ikke selv har','You cannot give rights you do not hold yourself');
	$cw = bp_cust_word();
	$msg = bp_t('Du kan kun give adgang til '.$cw.', som du selv har adgang til','You can only give access to '.$cw.' you have access to yourself');
	if ($scope != 'selected') return bp_my_scope_all() ? '' : $msg;
	return array_diff(array_filter(array_map('intval', (array)$ids)), array_keys(bp_customers(true))) ? $msg : '';
}
function bp_owners_left($except) {
	return (int)db_fetch_array(db_select("select count(*) as n from partner_users where partner_id = '".bp_pid()."' and partner_role = 'owner' and coalesce(active, true) and bruger_id <> '".(int)$except."'", __FILE__ . " linje " . __LINE__))['n'];
}
function bp_last_owner_msg() {
	return bp_t('Firmaet skal have mindst én aktiv ejer','The firm must keep at least one active owner');
}
function bp_employee_scope($bid) {
	$o = array();
	$q = db_select("select regnskab_id from partner_user_access where bruger_id = '".(int)$bid."'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $o[] = (int)$r['regnskab_id'];
	return $o;
}
function bp_employee_save_scope($bid, $scope, $ids) {
	$bid = (int)$bid;
	$e = bp_employee($bid);
	if (!$e) return bp_t('Medarbejderen hører ikke til firmaet','The employee does not belong to the firm');
	if (!bp_may_manage($e)) return bp_t('Du kan ikke ændre din egen eller en ejers adgang','You cannot change your own or an owner\'s access');
	$mine = array_keys(bp_customers(true));
	$ids = array_values(array_intersect(array_map('intval', (array)$ids), $mine));
	if (!bp_is_owner()) {
		$ids = array_values(array_unique(array_merge($ids, array_diff(bp_employee_scope($bid), $mine))));
		if (!bp_my_scope_all()) $scope = $e['scope'];
	} # 20261109 CL/ASR an employee changes only the customers they see themselves, and "all" only when they see all
	db_modify("delete from partner_user_access where bruger_id = '$bid'", __FILE__ . " linje " . __LINE__);
	if ($scope == 'selected') {
		foreach ($ids as $rid) db_modify("insert into partner_user_access (bruger_id, regnskab_id) values ('$bid', '$rid')", __FILE__ . " linje " . __LINE__);
	}
	db_modify("update partner_users set scope = '".($scope == 'selected' ? 'selected' : 'all')."' where bruger_id = '$bid'", __FILE__ . " linje " . __LINE__);
	if ($scope == 'selected') db_modify("delete from online where brugernavn = '".db_escape_string(bp_employee($bid)['brugernavn'])."' and revisor and db != '".db_escape_string($GLOBALS['sqdb'])."'", __FILE__ . " linje " . __LINE__);
	bp_log('partner.employee_access_changed', null, "bruger $bid: ".($scope == 'selected' ? count($ids).' udvalgte ('.implode(',', $ids).')' : 'alle'));
	return '';
}
function bp_employee_save($bid, $f) {
	$bid = (int)$bid;
	$e = bp_employee($bid);
	if (!$e) return bp_t('Medarbejderen hører ikke til firmaet','The employee does not belong to the firm');
	if (!bp_may_manage($e)) return bp_t('Du kan ikke ændre din egen eller en ejers adgang','You cannot change your own or an owner\'s access');
	$rights = array_values(array_intersect(array_keys(partner_rights_all()), (array)($f['rights'] ?? array())));
	$role = ($f['partner_role'] ?? 'employee') == 'owner' ? 'owner' : 'employee';
	if (!bp_is_owner()) {
		$mine = bp_my_rights();
		$rights = array_values(array_intersect(array_keys(partner_rights_all()), array_merge(array_intersect($rights, $mine), array_diff($e['rights_list'], $mine))));
		$role = 'employee';
	} # 20261109 CL/ASR an employee toggles only the rights they hold; the others stay as they were
	if ($e['partner_role'] == 'owner' && $role != 'owner' && $e['active'] && !bp_owners_left($bid)) return bp_last_owner_msg();
	db_modify("update partner_users set name = '".db_escape_string(mb_substr(trim((string)($f['name'] ?? '')), 0, 120))."', partner_role = '$role', rights = '".(implode(',', $rights) ?: '-')."' where bruger_id = '$bid' and partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__);
	if (isset($f['email'])) db_modify("update brugere set email = '".db_escape_string(trim((string)$f['email']))."' where id = '$bid'", __FILE__ . " linje " . __LINE__);
	if ($role != 'owner' && !in_array('work', $rights, true)) db_modify("delete from online where brugernavn = '".db_escape_string($e['brugernavn'])."' and revisor and db != '".db_escape_string($GLOBALS['sqdb'])."'", __FILE__ . " linje " . __LINE__); # out of the customer accounts now
	bp_log('partner.employee_updated', null, $e['brugernavn'].": $role, ".implode(',', $rights));
	return '';
}
function bp_employee_active($bid, $on) {
	$bid = (int)$bid;
	$e = bp_employee($bid);
	if (!$e) return bp_t('Medarbejderen hører ikke til firmaet','The employee does not belong to the firm');
	if ($bid == (int)bp_me()['id']) return bp_t('Du kan ikke deaktivere dig selv','You cannot deactivate yourself');
	if (!bp_may_manage($e)) return bp_t('Kun firmaets ejer kan deaktivere eller aktivere en ejer','Only the firm\'s owner can deactivate or activate an owner');
	if (!$on && $e['partner_role'] == 'owner' && $e['active'] && !bp_owners_left($bid)) return bp_last_owner_msg();
	if ($on && !bp_is_owner()) { # 20261203 CL/ASR a manager reactivates only an employee whose rights and customers they could give (review #960)
		$ids = array();
		$q = db_select("select regnskab_id from partner_user_access where bruger_id = '$bid'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) $ids[] = (int)$r['regnskab_id'];
		if (bp_grant_error($e['partner_role'], bp_rights_list($e['rights']), $e['scope'] == 'selected' ? 'selected' : 'all', $ids)) return bp_t('Medarbejderen har rettigheder eller kunder, som du ikke selv har. Indskrænk medarbejderens adgang først, eller bed ejeren aktivere medarbejderen.','The employee has rights or customers you do not hold yourself. Narrow the employee\'s access first, or ask the owner to activate the employee.');
	}
	db_modify("update partner_users set active = ".($on ? 'true' : 'false')." where bruger_id = '$bid' and partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__);
	if (!$on) db_modify("delete from online where brugernavn = '".db_escape_string($e['brugernavn'])."' and (db = '".db_escape_string($GLOBALS['sqdb'])."' or revisor)", __FILE__ . " linje " . __LINE__);
	bp_log($on ? 'partner.employee_activated' : 'partner.employee_deactivated', null, $e['brugernavn']);
	bp_group_notify(bp_pid(), $on ? 'Medarbejder aktiveret' : 'Medarbejder deaktiveret', $e['brugernavn']);
	return '';
}
function bp_employee_remove($bid) {
	$bid = (int)$bid;
	$e = bp_employee($bid);
	if (!$e) return bp_t('Medarbejderen hører ikke til firmaet','The employee does not belong to the firm');
	if ($bid == (int)bp_me()['id']) return bp_t('Du kan ikke fjerne dig selv','You cannot remove yourself');
	if (!bp_is_owner()) return bp_t('Kun firmaets ejer kan fjerne medarbejdere','Only the firm\'s owner can remove employees');
	if ($e['partner_role'] == 'owner' && $e['active'] && !bp_owners_left($bid)) return bp_last_owner_msg();
	# 20261203 CL/ASR the employee also leaves the classic adgang_til list for the firm's accounts, which aaben_regnskab.php falls back to for a user who is no longer a partner user (review #960)
	$frids = array();
	$q = db_select("select regnskab_id from regnskab_partners where partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $frids[] = (int)$r['regnskab_id'];
	$u = db_fetch_array(db_select("select rettigheder from brugere where id = '$bid'", __FILE__ . " linje " . __LINE__));
	list($ua, $uo, $us, $ut) = array_pad(explode(",", (string)($u ? $u['rettigheder'] : ''), 4), 4, '');
	$ul = array_values(array_filter(array_map('trim', explode(",", $ut)), 'strlen'));
	$uleft = array_values(array_filter($ul, fn($x) => !in_array(partner_regnskab_id($x), $frids, true)));
	if ($u && count($uleft) != count($ul)) {
		db_modify("update brugere set rettigheder = '".db_escape_string("$ua,$uo,$us,".implode(",", $uleft))."' where id = '$bid'", __FILE__ . " linje " . __LINE__);
		partner_log('partner.legacy_access_removed', null, bp_pid(), $e['brugernavn'].': '.implode(',', array_diff($ul, $uleft)).' (adgang_til før: '.$ut.')');
	}
	db_modify("delete from partner_users where bruger_id = '$bid' and partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__);
	db_modify("delete from partner_user_access where bruger_id = '$bid'", __FILE__ . " linje " . __LINE__);
	db_modify("update regnskab_partners set responsible_bruger_id = NULL where responsible_bruger_id = '$bid' and partner_id = '".bp_pid()."'", __FILE__ . " linje " . __LINE__);
	db_modify("delete from online where brugernavn = '".db_escape_string($e['brugernavn'])."' and (db = '".db_escape_string($GLOBALS['sqdb'])."' or revisor)", __FILE__ . " linje " . __LINE__);
	bp_log('partner.employee_removed', null, $e['brugernavn']);
	bp_group_notify(bp_pid(), 'Medarbejder fjernet', $e['brugernavn']);
	return '';
}
// Create a master login + employee row directly (owner knows the password), or accept an invitation.
function bp_employee_create($username, $password, $name, $email, $role, $rights, $scope, $ids, $viaInvite = 0) {
	if (!$viaInvite && ($ge = bp_grant_error($role, $rights, $scope, $ids))) return array(0, $ge); # 20261109 CL/ASR no more than the creator may give
	$username = trim((string)$username);
	if ($username === '' || is_input_too_long($username)) return array(0, bp_t('Brugernavnet mangler eller er for langt','Username missing or too long'));
	if (!bp_login_name_ok($username)) return array(0, bp_login_name_msg());
	if (strlen($password) < 8) return array(0, bp_t('Adgangskoden skal være mindst 8 tegn','The password must be at least 8 characters'));
	if (!partner_login_free($username)) return array(0, bp_t('Brugernavnet er optaget – vælg et andet','The username is taken – choose another'));
	$rights = array_values(array_intersect(array_keys(partner_rights_all()), (array)$rights));
	$ids = array_unique(array_map('intval', (array)$ids));
	transaktion('begin');
	try {
		$bid = db_with_exceptions(function () use ($username, $password, $name, $email, $role, $rights, $scope, $ids) {
			$r = db_fetch_array(db_select("insert into brugere (brugernavn, rettigheder, status, email) values ('".db_escape_string($username)."', ',,,', true, '".db_escape_string(trim((string)$email))."') returning id", __FILE__ . " linje " . __LINE__));
			$bid = (int)($r['id'] ?? 0);
			if (!$bid) {
				return 0;
			}
			db_modify("update brugere set kode = '".db_escape_string(saldikrypt($bid, $password))."' where id = '$bid'", __FILE__ . " linje " . __LINE__);
			db_modify("insert into partner_users (bruger_id, partner_id, partner_role, rights, scope, name) values ('$bid', '".bp_pid()."', '".($role == 'owner' ? 'owner' : 'employee')."', '".(implode(',', $rights) ?: '-')."', '".($scope == 'selected' ? 'selected' : 'all')."', '".db_escape_string(mb_substr(trim((string)$name), 0, 120))."')", __FILE__ . " linje " . __LINE__);
			if ($scope == 'selected') {
				foreach ($ids as $rid) {
					if ($rid) db_modify("insert into partner_user_access (bruger_id, regnskab_id) values ('$bid', '$rid')", __FILE__ . " linje " . __LINE__);
				}
			}
			return $bid;
		});
	} catch (RuntimeException $error) {
		$bid = 0;
	}
	if (!$bid) {
		transaktion('rollback');
		return array(0, bp_t('Medarbejderen kunne ikke oprettes','The employee could not be created'));
	}
	transaktion('commit');
	bp_log('partner.employee_added', null, "$username ($role; ".implode(',', $rights)."; ".($scope == 'selected' ? count((array)$ids).' udvalgte' : 'alle').")".($viaInvite ? " via invitation $viaInvite" : ''));
	bp_group_notify(bp_pid(), 'Ny medarbejder', $username);
	return array($bid, '');
}

// ---------- texts for the log ----------
function bp_action_label($a) {
	static $m = null;
	if ($m === null) $m = array(
		'partner.link_added' => bp_t('Adgang til regnskab oprettet','Access to account created'), 'partner.link_removed' => bp_t('Adgang til regnskab afsluttet','Access to account ended'), 'partner.ledger_moved' => bp_t('Regnskab flyttet','Account moved'),
		'partner.employee_added' => bp_t('Medarbejder tilføjet','Employee added'), 'partner.employee_removed' => bp_t('Medarbejder fjernet','Employee removed'), 'partner.employee_updated' => bp_t('Medarbejder ændret','Employee updated'), 'partner.employee_access_changed' => bp_t('Kundeadgang ændret','Customer access changed'), 'partner.employee_deactivated' => bp_t('Medarbejder deaktiveret','Employee deactivated'), 'partner.employee_activated' => bp_t('Medarbejder aktiveret','Employee activated'),
		'partner.invite_sent' => bp_t('Invitation sendt','Invitation sent'), 'partner.invite_resent' => bp_t('Invitation gensendt','Invitation resent'), 'partner.invite_revoked' => bp_t('Invitation tilbagekaldt','Invitation revoked'), 'partner.invite_accepted' => bp_t('Invitation accepteret','Invitation accepted'),
		'partner.access_requested' => bp_t('Adgang anmodet','Access requested'), 'partner.access_request_resent' => bp_t('Anmodning gensendt','Request resent'), 'partner.access_request_cancelled' => bp_t('Anmodning tilbagekaldt','Request cancelled'), 'partner.access_approved' => bp_t('Adgang godkendt','Access approved'), 'partner.access_rejected' => bp_t('Adgang afvist','Access rejected'),
		'partner.request_created' => bp_t('Anmodning sendt','Request sent'), 'partner.request_cancelled' => bp_t('Anmodning annulleret','Request cancelled'), 'partner.request_approved' => bp_t('Anmodning godkendt','Request approved'), 'partner.request_rejected' => bp_t('Anmodning afvist','Request rejected'), 'partner.request_done' => bp_t('Anmodning gennemført af Saldi','Request completed by Saldi'), 'partner.payer_changed' => bp_t('Betaler ændret','Payer changed'), 'partner.responsible_set' => bp_t('Ansvarlig medarbejder sat','Responsible employee set'),
		'partner.updated' => bp_t('Firmaoplysninger ændret','Firm details updated'), 'partner.company_detached' => bp_t('Selskab udskilt fra koncernen','Company detached from the group'), 'partner.created' => bp_t('Firma oprettet','Firm created'),
		'ledger.user_created' => bp_t('Bruger oprettet i regnskabet','User created in the account'), 'ledger.user_locked' => bp_t('Bruger lukket','User locked'), 'ledger.user_unlocked' => bp_t('Bruger genåbnet','User unlocked'), 'ledger.user_replaced' => bp_t('Kundebruger udskiftet','Customer user replaced'), 'ledger.company_updated' => bp_t('Virksomhedsoplysninger ændret','Company details updated'), 'ledger.created' => bp_t('Regnskab oprettet','Account created'), 'ledger.opened' => bp_t('Regnskab åbnet','Account opened'),
		'entitlement.override_added' => bp_t('Funktion ændret','Feature changed'), 'entitlement.override_expired' => bp_t('Funktion følger pakken igen','Feature follows the plan again'), 'entitlement.plan_changed' => bp_t('Pakke ændret','Plan changed'), 'entitlement.plan_scheduled' => bp_t('Pakkeskift planlagt','Plan change scheduled'), 'entitlement.plan_applied' => bp_t('Planlagt pakkeskift gennemført','Scheduled plan change applied'), 'entitlement.trial_started' => bp_t('Prøveperiode startet','Trial started'), 'entitlement.subscription_cancelled' => bp_t('Abonnement opsagt','Subscription cancelled'), 'entitlement.subscription_resumed' => bp_t('Abonnement genoptaget','Subscription resumed'),
		'proposal.created' => bp_t('Opgradering foreslået','Upgrade proposed'), 'proposal.accepted' => bp_t('Opgradering godkendt','Upgrade approved'), 'proposal.rejected' => bp_t('Opgradering afvist','Upgrade rejected'), 'proposal.expired' => bp_t('Forslag udløbet','Proposal expired'),
		'ledger.closed' => bp_t('Regnskab lukket','Account closed'), 'ledger.suspended' => bp_t('Regnskab suspenderet','Account suspended'), 'ledger.reopened' => bp_t('Regnskab genåbnet','Account reopened'), 'ledger.closed_scheduled' => bp_t('Lukning planlagt','Closing scheduled'), 'billing.payer_set' => bp_t('Fakturering: betaler sat','Billing: payer set'),
	);
	return isset($m[$a]) ? $m[$a] : $a;
}
// "takes effect" date from a log row's details (fra YYYY-MM-DD / til YYYY-MM-DD / ophør YYYY-MM-DD)
function bp_effective_from_details($d) {
	return preg_match('/(?:fra|from|ophør|til|until)\s+(\d{4}-\d{2}-\d{2})/u', (string)$d, $m) ? $m[1] : '';
}
// 20261109 CL/ASR The log rows the current user may see (review #960): the firm's own entries, and Saldi's or the customer's plan, proposal and account entries on a customer only from the time the firm had its own link to it (or on the owner's own account), never another firm's entries.
//                 Employees see customer entries only for the customers in their current scope. $rid narrows to one customer.
function bp_log_where($rid = 0) {
	$pid = bp_pid();
	$own = "(l.actor_partner_id = '$pid' or l.partner_id = '$pid')";
	$home = bp_is_owner() ? (int)(bp_partner()['home_regnskab_id'] ?? 0) : 0;
	$cust = "($own or (l.actor_partner_id is null and l.partner_id is null and (l.action like 'entitlement.%' or l.action like 'proposal.%' or l.action like 'ledger.%') and (exists (select 1 from regnskab_partners w where w.regnskab_id = l.regnskab_id and w.partner_id = '$pid' and l.ts >= w.since and (w.until is null or l.ts <= w.until))".($home ? " or l.regnskab_id = '$home'" : "").")))";
	if (!bp_is_owner()) {
		$ids = array_map('intval', (array)partner_ledgers());
		$cust .= " and l.regnskab_id in (".($ids ? implode(',', $ids) : '0').")";
	}
	return $rid ? "l.regnskab_id = '".(int)$rid."' and $cust" : "((l.regnskab_id is null and $own) or (l.regnskab_id is not null and $cust))";
}
// 20261205 ASR The account's name only for an account the acting firm has had access to (or for Saldi's entries); otherwise the history shows the number (CodeRabbit on #960).
function bp_log_rows($where, $limit = 200) {
	$o = array();
	$q = db_select("select l.*, b.brugernavn, pu.name as uname, p.name as pname, case when l.actor_partner_id is null or exists (select 1 from regnskab_partners rp where rp.regnskab_id = l.regnskab_id and rp.partner_id = l.actor_partner_id) then r.regnskab end as regnskab from partner_log l left join brugere b on b.id = l.actor_bruger_id left join partner_users pu on pu.bruger_id = l.actor_bruger_id left join partners p on p.id = l.actor_partner_id left join regnskab r on r.id = l.regnskab_id where $where order by l.id desc limit ".(int)$limit, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) $o[] = $r;
	return $o;
}

} // function_exists
?>
