<?php
ob_start(); # for the redirect after an action (vr_prg)
@session_start();
$s_id=session_id();
// --- admin/bogholder_firma.php --- ver 5.1.1 --- 2026.12.11 ---
// LICENSE: GNU GPL v2 or later; see vis_regnskaber.php for the full notice. Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261012 CL/ASR New.
//                 "Mit firma" in the accountant panel (bogholderpanelet): the firm's own details (contact, invoicing), employees (invite by e-mail or create directly, role, rights, customer scope, deactivate, remove), invitations and access requests (status, resend, revoke), prices (the bookkeeper scheme: accounts in the scheme, total and average, provisional volume tiers and a calculator that changes nothing), the firm's own Saldi invoices (billing ledger API, read-only) and the firm-wide log.
//                 Replaces the "Mit firma" view that lived in partnere.php before the operator panel was split out.
//                 Owners manage; employees see what their rights allow.
// 20261029 CL/ASR Group mode: Priser shows the group's monthly price (companies invoiced via the parent + one ERP user per employee) instead of the bookkeeper scheme's volume tiers.
// 20261029 CL/ASR Review fixes: CVR is no longer edited by the firm and the firm's invoices are looked up by Saldi's billing customer number or CVR only (not the name); an invitation for selected customers keeps an empty selection.
// 20261109 CL/ASR Review #960: an employee with Manage users sees Edit and Deactivate only for colleagues who are not owners and not themselves, and can only tick the rights and customers they hold.
//                 An invitation with no rights ticked is stored as no rights, so the new employee does not get Work in accounts on acceptance.
//                 The Log tab shows the firm's own entries and Saldi's or the customer's plan, proposal and account entries only while the firm had its own link, within the employee's customer scope.
//                 The right Change subscriptions is described as also covering the customer's features, which it now gates.
//                 Under Priser the count and the price still cover the whole firm, but the lists name only the customers the user sees, with a line for the rest.
//                 An editor who sees selected customers only is shown a colleague's "all customers" scope as text, as the scope mode cannot be changed by them.
//                 The list of access requests shows the account's e-mail masked.
//                 Under Priser for a group, the footer says that companies not invoiced via the parent are not listed, which also covers a company that another firm pays for.
// 20261203 CL/ASR Review #960 (CodeRabbit): without a billing customer number the firm's invoices are looked up by CVR as a CVR, and the next price date is the first day of the next month on any day.
// 20261205 ASR Includes use __DIR__ and request lookups use ifset() (doc/ai/convention_include_paths.md, convention_ifset.md).
// 20261211 CDX/NTR Resolve the accountant panel includes relative to this file.

$css="../css/standard.css";
$title="Bogholderpanel";
include(__DIR__."/../includes/connect.php");
include(__DIR__."/../includes/online.php");
include(__DIR__."/../includes/std_func.php");
include(__DIR__."/../includes/topline_settings.php");
include(__DIR__."/../includes/partnerScope.php");
include(__DIR__."/../includes/entitlements.php");
include(__DIR__."/../includes/partnerPanel.php");
include(__DIR__ . '/vr_ui.php');
include(__DIR__ . '/inc_betalinger.php');
include(__DIR__ . '/bogholder_ui.php');
if ($db != $sqdb) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=../index/logud.php\">";
	exit;
}
$me = bp_require_partner();
$notes = vr_flash();
$p = bp_partner();
$pid = bp_pid();
$owner = bp_is_owner();
$custWord = bp_cust_word();
$tab = (string)ifset($_GET, 'tab', 'oversigt');
if (!in_array($tab, array('oversigt','medarbejdere','invitationer','priser','fakturaer','log'), true)) $tab = 'oversigt';
$rights = partner_rights_all();
$myRights = bp_my_rights();
$myAll = bp_my_scope_all(); # 20261109 CL/ASR what this user may give
$rights['subscription'][2] = 'Foreslå opgraderinger, slå kundens funktioner fra og til, skifte betaler og opsige'; # 20261109 CL/ASR the right also covers features in the panel (the shared text is in partnerScope.php)

// ---------- actions ----------
if (isset($_POST['bp_action'])) {
	$a = $_POST['bp_action'];
	if ($a == 'firm' && $owner) {
		$set = array();
		foreach (array('name' => 120, 'contact_name' => 120, 'contact_email' => 120, 'contact_phone' => 40, 'address' => 120, 'zip' => 10, 'city' => 60, 'billing_email' => 120, 'billing_ref' => 60) as $k => $len) $set[] = "$k = '".db_escape_string(mb_substr(trim((string)ifset($_POST, $k, '')), 0, $len))."'";
		if (trim((string)ifset($_POST, 'name', '')) === '') $notes[] = bp_t('Firmanavn mangler','Firm name missing');
		else {
			db_modify("update partners set ".implode(', ', $set)." where id = '$pid'", __FILE__ . " linje " . __LINE__);
			bp_log('partner.updated', null, bp_t('firmaoplysninger','firm details'));
			$notes[] = bp_t('Firmaoplysninger gemt','Firm details saved');
		}
	} elseif ($a == 'emp_invite' && bp_can('users')) {
		list($iid, $e) = bp_invite_create('employee', 0, ifset($_POST, 'name', ''), ifset($_POST, 'email', ''), array('partner_role' => $owner && ifset($_POST, 'partner_role', '') == 'owner' ? 'owner' : 'employee', 'rights' => implode(',', array_intersect(array_keys($rights), (array)ifset($_POST, 'rights', array()))) ?: '-', 'scope' => ifset($_POST, 'scope', 'all') == 'selected' ? 'sel:'.implode(',', array_map('intval', (array)ifset($_POST, 'ids', array()))) : 'all', 'message' => ifset($_POST, 'message', '')));
		$notes[] = $e ?: bp_t('Invitationen er sendt til','The invitation was sent to').' '.trim((string)ifset($_POST, 'email', ''));
	} elseif ($a == 'emp_create' && bp_can('users')) {
		list($bid, $e) = bp_employee_create(ifset($_POST, 'brugernavn', ''), (string)ifset($_POST, 'kode', ''), ifset($_POST, 'name', ''), ifset($_POST, 'email', ''), $owner && ifset($_POST, 'partner_role', '') == 'owner' ? 'owner' : 'employee', (array)ifset($_POST, 'rights', array()), ifset($_POST, 'scope', 'all'), (array)ifset($_POST, 'ids', array()));
		$notes[] = $e ?: bp_t('Medarbejderen er oprettet og kan logge ind nu','The employee was created and can log in now');
	} elseif ($a == 'emp_save' && bp_can('users')) {
		$bid = (int)ifset($_POST, 'bruger_id', 0);
		$e = bp_employee_save($bid, array('name' => ifset($_POST, 'name', ''), 'email' => ifset($_POST, 'email', ''), 'partner_role' => $owner ? ifset($_POST, 'partner_role', 'employee') : (bp_employee($bid)['partner_role'] ?? 'employee'), 'rights' => (array)ifset($_POST, 'rights', array())));
		if (!$e) $e = bp_employee_save_scope($bid, ifset($_POST, 'scope', 'all'), (array)ifset($_POST, 'ids', array()));
		$notes[] = $e ?: bp_t('Medarbejderen er gemt','The employee was saved');
	} elseif (($a == 'emp_off' || $a == 'emp_on') && bp_can('users')) {
		$e = bp_employee_active((int)ifset($_POST, 'bruger_id', 0), $a == 'emp_on');
		$notes[] = $e ?: ($a == 'emp_on' ? bp_t('Medarbejderen er aktiveret','The employee is activated') : bp_t('Medarbejderen er deaktiveret og logget ud','The employee is deactivated and logged out'));
	} elseif ($a == 'emp_remove' && $owner) {
		$e = bp_employee_remove((int)ifset($_POST, 'bruger_id', 0));
		$notes[] = $e ?: bp_t('Medarbejderen er fjernet fra firmaet','The employee was removed from the firm');
	} elseif ($a == 'inv_resend' && bp_can('users')) {
		$e = bp_invite_resend((int)ifset($_POST, 'id', 0));
		$notes[] = $e ?: bp_t('Invitationen er sendt igen','The invitation was resent');
	} elseif ($a == 'inv_revoke' && bp_can('users')) {
		$e = bp_invite_revoke((int)ifset($_POST, 'id', 0));
		$notes[] = $e ?: bp_t('Invitationen er tilbagekaldt','The invitation was revoked');
	} elseif ($a == 'req_resend' && bp_can('create')) {
		$e = bp_access_request_resend((int)ifset($_POST, 'id', 0));
		$notes[] = $e ?: bp_t('Anmodningen er sendt igen','The request was resent');
	} elseif ($a == 'req_cancel' && bp_can('create')) {
		$e = bp_access_request_cancel((int)ifset($_POST, 'id', 0));
		$notes[] = $e ?: bp_t('Anmodningen er trukket tilbage','The request was cancelled');
	} else $notes[] = bp_t('Handlingen kræver en rettighed, du ikke har','The action requires a right you do not hold');
	vr_prg($notes);
}

$emps = bp_employees();
$custs = bp_customers(true);
$lead = bp_h(vr_kind($p['kind'])).($p['cvr'] ? ' · CVR '.bp_h($p['cvr']) : '').' · '.count($custs).' '.$custWord.' · '.count($emps).' '.bp_t('medarbejdere','employees');
bp_open(array(bp_crumb_root(), bp_t('Mit firma','My firm')), $p['name'], $lead, bp_can('users') ? "<a class=\"vr-btn vr-primary\" href=\"bogholder_firma.php?tab=medarbejdere#inviter\">".bp_t('Invitér medarbejder','Invite employee')."</a>" : '');
vr_note($notes, vr_flash_kind());
$tu = fn($t) => "bogholder_firma.php?tab=$t";
$tabs = array('oversigt' => array(bp_t('Firmaoplysninger','Firm details'), $tu('oversigt'), null), 'medarbejdere' => array(bp_t('Medarbejdere','Employees'), $tu('medarbejdere'), count($emps)));
if (bp_can('users') || bp_can('create')) $tabs['invitationer'] = array(bp_t('Invitationer og anmodninger','Invitations and requests'), $tu('invitationer'), count(bp_invites('sent')) + (bp_can('create') ? count(bp_access_requests('open')) : 0) ?: null);
if (bp_can('prices')) {
	$tabs['priser'] = array(bp_t('Priser','Prices'), $tu('priser'), null);
	$tabs['fakturaer'] = array(bp_t('Fakturaer','Invoices'), $tu('fakturaer'), null);
}
$tabs['log'] = array(bp_t('Log','Log'), $tu('log'), null);
if (!isset($tabs[$tab])) $tab = 'oversigt';
vr_tabs($tabs, $tab);

$scopeField = function($name, $scopeVal, $ids) use ($custs, $myAll) {
	if (!$myAll && $scopeVal != 'selected') return "<label>".bp_t('Ser kunder','Sees customers')."<input class=\"vr-inp\" value=\"".bp_t('Alle firmaets kunder','All the firm\'s customers')."\" disabled><input type=\"hidden\" name=\"scope\" value=\"all\"><span class=\"bp-note-inline\">".bp_t('Kun en, der selv ser alle firmaets kunder, kan ændre det.','Only someone who sees all the firm\'s customers can change this.')."</span></label>"; # 20261109 CL/ASR shown, not offered: bp_employee_save_scope() keeps "all" for an editor who sees selected customers only (review #960)
	$h = "<label>".bp_t('Ser kunder','Sees customers')."<select name=\"scope\" class=\"vr-sel\" onchange=\"this.form.querySelector('.bp-ids').hidden=this.value!=='selected'\"><option value=\"all\"".($scopeVal != 'selected' ? " selected" : "").($myAll ? "" : " disabled").">".bp_t('Alle firmaets kunder','All the firm\'s customers')."</option><option value=\"selected\"".($scopeVal == 'selected' ? " selected" : "").">".bp_t('Kun udvalgte','Selected only')."</option></select></label><div class=\"bp-ids bp-checks\"".($scopeVal == 'selected' ? '' : ' hidden').">";
	foreach ($custs as $c) {
		if (!$c['closed'] || in_array((int)$c['id'], $ids)) $h .= "<label><input type=\"checkbox\" name=\"ids[]\" value=\"".(int)$c['id']."\"".(in_array((int)$c['id'], $ids) ? " checked" : "")."> ".bp_h($c['regnskab'])."</label>";
	}
	return $h."</div>";
};
$rightsField = function($sel, $disabled = false) use ($rights, $myRights) {
	$h = "<div class=\"bp-checks\">";
	foreach ($rights as $k => $t) $h .= "<label><input type=\"checkbox\" name=\"rights[]\" value=\"$k\"".(in_array($k, $sel) ? " checked" : "").($disabled || !in_array($k, $myRights, true) ? " disabled" : "")."> <span>".bp_h($t[0])."<small>".bp_h($t[2])."</small></span></label>";
	return $h."</div>";
};
$hidHtml = fn($n) => "<div class=\"bp-row\"><div><small>".bp_t('Tallene ovenfor omfatter også '.$n.' '.bp_cust_word($n != 1).', som du ikke har adgang til, og som derfor ikke vises her.','Not listed here: '.$n.' '.bp_cust_word($n != 1).' you have no access to, included in the figures above.')."</small></div></div>"; # 20261109 CL/ASR price lists name only the customers the user sees

if ($tab == 'oversigt') {
	print "<div class=\"vr-grid2\"><section class=\"vr-sect\"><h2>".bp_t('Firmaoplysninger','Firm details')."</h2><div class=\"vr-card\">";
	if ($owner) {
		print "<form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"firm\"><div class=\"bp-cols\"><label>".bp_t('Firmanavn','Firm name')."<input class=\"vr-inp\" name=\"name\" value=\"".bp_h($p['name'])."\" required maxlength=\"120\"></label><label>CVR<input class=\"vr-inp\" value=\"".bp_h($p['cvr'])."\" disabled title=\"".bp_t('CVR ændres af Saldi, da jeres fakturaer findes ud fra det','CVR is changed by Saldi, as your invoices are found by it')."\"></label><label>".bp_t('Kontaktperson','Contact person')."<input class=\"vr-inp\" name=\"contact_name\" value=\"".bp_h($p['contact_name'] ?? '')."\"></label><label>".bp_t('Telefon','Phone')."<input class=\"vr-inp\" name=\"contact_phone\" value=\"".bp_h($p['contact_phone'] ?? '')."\"></label><label style=\"grid-column:1/-1\">".bp_t('E-mail (kontakt)','E-mail (contact)')."<input class=\"vr-inp\" type=\"email\" name=\"contact_email\" value=\"".bp_h($p['contact_email'] ?? '')."\"></label><label>".bp_t('Adresse','Address')."<input class=\"vr-inp\" name=\"address\" value=\"".bp_h($p['address'] ?? '')."\"></label><label>".bp_t('Postnr. og by','Zip and city')."<span class=\"vr-inline\" style=\"flex-wrap:nowrap\"><input class=\"vr-inp\" name=\"zip\" value=\"".bp_h($p['zip'] ?? '')."\" style=\"width:90px\"><input class=\"vr-inp\" name=\"city\" value=\"".bp_h($p['city'] ?? '')."\"></span></label></div>";
		print "<b style=\"font-weight:600;font-size:13px;margin-top:6px\">".bp_t('Fakturering fra Saldi','Invoicing from Saldi')."</b><div class=\"bp-cols\"><label>".bp_t('Faktura-e-mail','Invoice e-mail')."<input class=\"vr-inp\" type=\"email\" name=\"billing_email\" value=\"".bp_h($p['billing_email'] ?? '')."\"></label><label>".bp_t('Reference / EAN','Reference / EAN')."<input class=\"vr-inp\" name=\"billing_ref\" value=\"".bp_h($p['billing_ref'] ?? '')."\"></label></div><div><button type=\"submit\" class=\"vr-btn vr-primary\">".findtekst('3|Gem', $sprog_id)."</button></div></form>";
	} else {
		print "<div class=\"vr-kv\">";
		foreach (array(array(bp_t('Firmanavn','Firm name'), $p['name']), array('CVR', $p['cvr']), array(bp_t('Kontakt','Contact'), trim(($p['contact_name'] ?? '').' · '.($p['contact_email'] ?? '').' · '.($p['contact_phone'] ?? ''), ' ·')), array(bp_t('Adresse','Address'), trim(($p['address'] ?? '').', '.($p['zip'] ?? '').' '.($p['city'] ?? ''), ', ')), array(bp_t('Faktura-e-mail','Invoice e-mail'), $p['billing_email'] ?? '')) as $kv) print "<div><span>$kv[0]</span><b>".($kv[1] !== '' && $kv[1] !== null ? bp_h($kv[1]) : '–')."</b></div>";
		print "</div><div class=\"vr-foot\"><span>".bp_t('Kun firmaets ejer kan rette oplysningerne.','Only the firm\'s owner can edit the details.')."</span></div>";
	}
	print "</div></section><section class=\"vr-sect\"><h2>".bp_t('Aftalen med Saldi','The agreement with Saldi')."</h2><div class=\"vr-card vr-kv\">";
	$home = $p['home_regnskab_id'] && isset($custs[(int)$p['home_regnskab_id']]) ? $custs[(int)$p['home_regnskab_id']] : null;
	print "<div><span>".bp_t('Type','Type')."</span><b>".bp_h(vr_kind($p['kind']))."</b></div><div><span>".bp_t('Eget regnskab','Own account')."</span><b>".($home ? "<a href=\"bogholder_panel.php?regnskab_id=".(int)$home['id']."\">".bp_h($home['regnskab'])."</a>".($home['plan_name'] ? ' <span class="vr-mut2">· '.bp_h($home['plan_name']).'</span>' : '') : '<span class="vr-mut2">–</span>')."</b></div><div><span>".bp_t('Må oprette kunderegnskaber','May create customer accounts')."</span><b>".($p['can_create'] === 't' ? bp_t('Ja','Yes') : bp_t('Nej – kontakt Saldi','No – contact Saldi'))."</b></div><div><span>".bp_t('Må styre kundens funktioner','May manage customer features')."</span><b>".($p['can_manage_features'] === 't' ? bp_t('Ja','Yes') : bp_t('Nej','No'))."</b></div><div><span>".bp_t('Må styre kundens brugere','May manage customer users')."</span><b>".($p['can_manage_users'] === 't' ? bp_t('Ja','Yes') : bp_t('Nej','No'))."</b></div><div><span>".bp_t('I bogholderordningen','In the scheme')."</span><b>".count(bp_scheme_rows())." ".bp_t('Finans-regnskaber','Finans accounts')."</b></div><div><span>".bp_t('Kunde hos Saldi siden','Saldi customer since')."</span><b>".bp_date($p['created'])."</b></div>";
	print "</div></section></div>";

} elseif ($tab == 'medarbejdere') {
	$edit = (int)ifset($_GET, 'ret', 0);
	print "<section class=\"vr-sect\"><h2>".bp_t('Medarbejdere','Employees')." <small>".count($emps)."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Navn','Name')."</th><th>".bp_t('Rolle','Role')."</th><th>".bp_t('Rettigheder','Rights')."</th><th>".bp_t('Ser','Sees')."</th><th class=\"vr-r\">".bp_t('Ansvarlig for','Responsible for')."</th><th>".bp_t('Sidst set','Last seen')."</th><th></th></tr></thead><tbody>";
	foreach ($emps as $e) {
		$bid = (int)$e['bruger_id'];
		$isMe = ($bid == (int)$me['id']);
		print "<tr".(!$e['active'] ? " class=\"vr-closed\"" : "").($edit == $bid ? " style=\"background:var(--surface-2)\"" : "")."><td class=\"vr-nm\"><a href=\"bogholder_firma.php?tab=medarbejdere&ret=$bid#ret\">".bp_h($e['name'] ?: $e['brugernavn'])."</a><small>".bp_h($e['brugernavn']).($e['email'] ? ' · '.bp_h($e['email']) : '').(!$e['active'] ? ' · '.bp_t('deaktiveret','deactivated') : '')."</small></td><td>".($e['partner_role'] == 'owner' ? bp_t('Ejer','Owner') : bp_t('Medarbejder','Employee'))."</td><td><div class=\"bp-rights\">";
		foreach ($rights as $k => $t) print "<span".(in_array($k, $e['rights_list']) ? '' : ' class="bp-off"').">".bp_h($t[0])."</span>";
		print "</div></td><td class=\"vr-mut\">".($e['scope'] == 'selected' ? (int)$e['n_scope'].' '.bp_t('udvalgte','selected') : bp_t('Alle','All'))."</td><td class=\"vr-r vr-num\">".(int)$e['n_resp']."</td><td class=\"vr-mut\">".($e['last_seen'] ? vr_rel($e['last_seen']) : '–')."</td><td class=\"vr-r\" style=\"white-space:nowrap\">";
		if (bp_can('users') && bp_may_manage($e)) {
			print "<a class=\"vr-link\" href=\"bogholder_firma.php?tab=medarbejdere&ret=$bid#ret\">".bp_t('Redigér','Edit')."</a>";
			if (!$isMe) print " · <form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"bp_action\" value=\"".($e['active'] ? 'emp_off' : 'emp_on')."\"><input type=\"hidden\" name=\"bruger_id\" value=\"$bid\"><button type=\"submit\" class=\"vr-link\">".($e['active'] ? bp_t('Deaktivér','Deactivate') : bp_t('Aktivér','Activate'))."</button></form>";
			if ($owner && !$isMe) print " · <form method=\"post\" style=\"display:inline\" onsubmit=\"return confirm('".bp_t('Fjern medarbejderen fra firmaet? Loginet bevares, men mister al adgang.','Remove the employee from the firm? The login is kept but loses all access.')."')\"><input type=\"hidden\" name=\"bp_action\" value=\"emp_remove\"><input type=\"hidden\" name=\"bruger_id\" value=\"$bid\"><button type=\"submit\" class=\"vr-link\">".bp_t('Fjern','Remove')."</button></form>";
		}
		print "</td></tr>";
	}
	print "</tbody></table><div class=\"vr-foot\"><span>".(bp_is_group() ? bp_t('Hver medarbejder tæller som én ERP-bruger på tværs af alle selskaber og tæller ikke i det enkelte selskabs brugergrænse. Ejere har alle rettigheder.','Each employee counts as one ERP user across all companies and not against a single company\'s user limit. Owners hold all rights.') : bp_t('Medarbejdere tæller ikke i kundernes brugergrænser. Ejere har alle rettigheder.','Employees do not count against customer user limits. Owners hold all rights.'))."</span></div></div></section>";
	if ($edit && bp_can('users') && ($e = bp_employee($edit)) && bp_may_manage($e)) {
		$isOwnerRow = $e['partner_role'] == 'owner';
		print "<section class=\"vr-sect\" id=\"ret\" style=\"margin-top:22px\"><h2>".bp_t('Redigér','Edit').": ".bp_h($e['name'] ?: $e['brugernavn'])."</h2><div class=\"vr-card\"><form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"emp_save\"><input type=\"hidden\" name=\"bruger_id\" value=\"$edit\"><div class=\"bp-cols\"><label>".bp_t('Navn','Name')."<input class=\"vr-inp\" name=\"name\" value=\"".bp_h($e['name'])."\"></label><label>E-mail<input class=\"vr-inp\" type=\"email\" name=\"email\" value=\"".bp_h($e['email'])."\"></label></div>";
		if ($owner) print "<label>".bp_t('Rolle i firmaet','Role in the firm')."<select name=\"partner_role\" class=\"vr-sel\" onchange=\"document.getElementById('rtsBox').style.opacity=this.value==='owner'?.5:1\"><option value=\"employee\"".(!$isOwnerRow ? " selected" : "").">".bp_t('Medarbejder','Employee')."</option><option value=\"owner\"".($isOwnerRow ? " selected" : "").">".bp_t('Ejer – alle rettigheder','Owner – all rights')."</option></select></label>";
		print "<div id=\"rtsBox\"".($isOwnerRow ? ' style="opacity:.5"' : '')."><b style=\"font-weight:600;font-size:13px;display:block;margin-bottom:6px\">".bp_t('Rettigheder','Rights')."</b>".$rightsField($e['rights_list'])."</div>".$scopeField('scope', $e['scope'], bp_employee_scope($edit))."<div><button type=\"submit\" class=\"vr-btn vr-primary\">".findtekst('3|Gem', $sprog_id)."</button> <a class=\"vr-btn vr-quiet\" href=\"bogholder_firma.php?tab=medarbejdere\">".findtekst('5|Annullér', $sprog_id)."</a></div></form></div></section>";
	}
	if (bp_can('users')) {
		print "<div class=\"vr-grid2\" style=\"margin-top:22px\" id=\"inviter\"><section class=\"vr-sect\"><h2>".bp_t('Invitér medarbejder','Invite employee')." <small>".bp_t('vælger selv login via e-mail','chooses login by e-mail')."</small></h2><div class=\"vr-card\"><form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"emp_invite\"><div class=\"bp-cols\"><label>".bp_t('Navn','Name')."<input class=\"vr-inp\" name=\"name\" required></label><label>E-mail<input class=\"vr-inp\" type=\"email\" name=\"email\" required></label></div>".($owner ? "<label>".bp_t('Rolle i firmaet','Role in the firm')."<select name=\"partner_role\" class=\"vr-sel\"><option value=\"employee\">".bp_t('Medarbejder','Employee')."</option><option value=\"owner\">".bp_t('Ejer – alle rettigheder','Owner – all rights')."</option></select></label>" : "")."<b style=\"font-weight:600;font-size:13px\">".bp_t('Rettigheder','Rights')."</b>".$rightsField(array_intersect(array('work'), $myRights)).$scopeField('scope', $myAll ? 'all' : 'selected', array())."<label>".bp_t('Besked (valgfri)','Message (optional)')."<input class=\"vr-inp\" name=\"message\"></label><div><button type=\"submit\" class=\"vr-btn vr-primary\">".bp_t('Send invitation','Send invitation')."</button></div></form></div></section>";
		print "<section class=\"vr-sect\"><h2>".bp_t('Opret medarbejder direkte','Create employee directly')." <small>".bp_t('du vælger brugernavn og adgangskode','you choose username and password')."</small></h2><div class=\"vr-card\"><form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"emp_create\"><div class=\"bp-cols\"><label>".bp_t('Navn','Name')."<input class=\"vr-inp\" name=\"name\"></label><label>E-mail<input class=\"vr-inp\" type=\"email\" name=\"email\"></label><label>".bp_t('Brugernavn','Username')."<input class=\"vr-inp\" name=\"brugernavn\" required maxlength=\"80\"></label><label>".bp_t('Adgangskode (mindst 8 tegn)','Password (min. 8)')."<input class=\"vr-inp\" type=\"password\" name=\"kode\" required minlength=\"8\"></label></div>".($owner ? "<label>".bp_t('Rolle i firmaet','Role in the firm')."<select name=\"partner_role\" class=\"vr-sel\"><option value=\"employee\">".bp_t('Medarbejder','Employee')."</option><option value=\"owner\">".bp_t('Ejer – alle rettigheder','Owner – all rights')."</option></select></label>" : "")."<b style=\"font-weight:600;font-size:13px\">".bp_t('Rettigheder','Rights')."</b>".$rightsField(array_intersect(array('work'), $myRights)).$scopeField('scope', $myAll ? 'all' : 'selected', array())."<div><button type=\"submit\" class=\"vr-btn\">".bp_t('Opret medarbejder','Create employee')."</button></div></form></div></section></div>";
	}

} elseif ($tab == 'invitationer') {
	$stTxt = array('sent' => array(bp_t('Afventer svar','Awaiting reply'), 'vr-warn'), 'accepted' => array(bp_t('Accepteret','Accepted'), 'vr-ok'), 'revoked' => array(bp_t('Tilbagekaldt','Revoked'), 'vr-off'), 'expired' => array(bp_t('Udløbet','Expired'), 'vr-bad'));
	if (bp_can('users')) {
		$inv = bp_invites();
		print "<section class=\"vr-sect\"><h2>".bp_t('Invitationer','Invitations')." <small>".count(array_filter($inv, fn($i) => $i['status'] == 'sent'))." ".bp_t('åbne','open')."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Til','To')."</th><th>".bp_t('Type','Type')."</th><th>".bp_t('Sendt','Sent')."</th><th>".bp_t('Gælder til','Valid until')."</th><th>".bp_t('Status','Status')."</th><th></th></tr></thead><tbody>";
		foreach ($inv as $i) print "<tr><td class=\"vr-nm\"><a>".bp_h($i['name'] ?: $i['email'])."</a><small>".bp_h($i['email'])."</small></td><td class=\"vr-mut\">".($i['kind'] == 'employee' ? bp_t('Medarbejder','Employee').($i['partner_role'] == 'owner' ? ' ('.bp_t('ejer','owner').')' : '') : bp_t('Kundebruger','Customer user').($i['regnskab'] ? ' · '.bp_h($i['regnskab']) : '').($i['replaces_user_id'] ? ' · '.bp_t('udskiftning','replacement') : ''))."</td><td class=\"vr-mut\">".bp_date($i['sent_at'])." <span class=\"vr-mut2\">· ".bp_h($i['by_login'])."</span></td><td class=\"vr-mut\">".bp_date($i['expires_at'])."</td><td><span class=\"vr-st\"><span class=\"vr-dot ".$stTxt[$i['status']][1]."\"></span>".$stTxt[$i['status']][0]."</span></td><td class=\"vr-r\" style=\"white-space:nowrap\">".(in_array($i['status'], array('sent','expired')) ? "<form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"bp_action\" value=\"inv_resend\"><input type=\"hidden\" name=\"id\" value=\"".(int)$i['id']."\"><button type=\"submit\" class=\"vr-link\">".bp_t('Gensend','Resend')."</button></form>" : "").($i['status'] == 'sent' ? " · <form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"bp_action\" value=\"inv_revoke\"><input type=\"hidden\" name=\"id\" value=\"".(int)$i['id']."\"><button type=\"submit\" class=\"vr-link\">".bp_t('Tilbagekald','Revoke')."</button></form>" : "")."</td></tr>";
		if (!$inv) print "<tr><td colspan=\"6\" class=\"vr-mut\" style=\"padding:20px\">".bp_t('Ingen invitationer endnu.','No invitations yet.')."</td></tr>";
		print "</tbody></table><div class=\"vr-foot\"><span>".bp_t('Gensend forlænger gyldigheden med','Resend extends validity by')." ".BP_INVITE_DAYS." ".bp_t('dage. Udskiftning af en kundebruger: brug Udskift på kundens Brugere-fane.','days. To replace a customer user, use Replace on the customer\'s Users tab.')."</span></div></div></section>";
	}
	if (bp_can('create')) {
		$reqs = bp_access_requests();
		$rt = array('open' => array(bp_t('Afventer svar','Awaiting reply'), 'vr-warn'), 'approved' => array(bp_t('Godkendt','Approved'), 'vr-ok'), 'rejected' => array(bp_t('Afvist','Rejected'), 'vr-bad'), 'cancelled' => array(bp_t('Trukket tilbage','Cancelled'), 'vr-off'), 'expired' => array(bp_t('Udløbet','Expired'), 'vr-bad'));
		print "<section class=\"vr-sect\" id=\"anmodninger\" style=\"margin-top:22px\"><h2>".bp_t('Anmodninger om adgang til eksisterende regnskaber','Access requests for existing accounts')." <small>".count(array_filter($reqs, fn($r) => $r['status'] == 'open'))." ".bp_t('åbne','open')."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Regnskab','Account')."</th><th>".bp_t('Sendt til','Sent to')."</th><th>".bp_t('Sendt','Sent')."</th><th>".bp_t('Status','Status')."</th><th></th></tr></thead><tbody>";
		foreach ($reqs as $r) print "<tr><td class=\"vr-nm\"><a>".bp_h($r['regnskab'])."</a>".($r['message'] ? "<small>".bp_h($r['message'])."</small>" : "")."</td><td class=\"vr-mut\">".($r['sent_to'] == bp_saldi_mail() ? 'Saldi' : bp_h(bp_mask_email($r['sent_to'])))."</td><td class=\"vr-mut\">".bp_date($r['sent_at'])." <span class=\"vr-mut2\">· ".bp_h($r['by_login'])."</span></td><td><span class=\"vr-st\"><span class=\"vr-dot ".$rt[$r['status']][1]."\"></span>".$rt[$r['status']][0].($r['decided_by'] ? ' <span class="vr-mut2">· '.bp_h($r['decided_by']).'</span>' : '')."</span></td><td class=\"vr-r\" style=\"white-space:nowrap\">".($r['status'] == 'open' ? "<form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"bp_action\" value=\"req_resend\"><input type=\"hidden\" name=\"id\" value=\"".(int)$r['id']."\"><button type=\"submit\" class=\"vr-link\">".bp_t('Gensend','Resend')."</button></form> · <form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"bp_action\" value=\"req_cancel\"><input type=\"hidden\" name=\"id\" value=\"".(int)$r['id']."\"><button type=\"submit\" class=\"vr-link\">".bp_t('Træk tilbage','Cancel')."</button></form>" : "")."</td></tr>";
		if (!$reqs) print "<tr><td colspan=\"5\" class=\"vr-mut\" style=\"padding:20px\">".bp_t('Ingen anmodninger endnu.','No requests yet.')." <a href=\"bogholder_opret.php?tab=tilknyt\">".bp_t('Tilknyt et regnskab','Link an account')."</a></td></tr>";
		print "</tbody></table></div></section>";
	}

} elseif ($tab == 'priser' && bp_is_group()) {
	list($rows, $plans, $unpriced, $users, $up, $usersOre, $total) = bp_group_price();
	print "<section class=\"vr-sect\"><h2>".bp_t('Koncernens månedspris','The group\'s monthly price')." <small>".bp_t('selskaber faktureret via hovedselskabet og koncernens brugere','companies invoiced via the parent and the group\'s users')."</small></h2><div class=\"vr-card\"><div class=\"bp-calc-out\" style=\"border-top:0\"><div class=\"bp-price\"><span>".bp_t('Selskaber på samlet faktura','Companies on the combined invoice')."</span><b>".count($rows)."</b></div><div class=\"bp-price\"><span>".bp_t('Pakker','Plans')."</span><b>".bp_kr($plans)."</b></div><div class=\"bp-price\"><span>".bp_t('Koncernbrugere','Group users')."</span><b>".bp_kr($usersOre)."<small>$users × ".bp_kr($up)."</small></b></div><div class=\"bp-price\"><span>".bp_t('Samlet pr. måned','Total per month')."</span><b>".bp_kr($total)."<small>".bp_t('ekskl. moms','excl. VAT')."</small></b></div></div>";
	print "<div class=\"vr-foot\"><span>".bp_t('Hver aktiv medarbejder i koncernen tæller som én ERP-bruger, uanset hvor mange selskaber vedkommende arbejder i.','Each active employee in the group counts as one ERP user, however many companies they work in.').($unpriced ? ' '.$unpriced.' '.bp_t('selskab(er) har pris efter aftale og er ikke med i summen.','company/companies are priced by agreement and are not in the total.') : '')."</span></div></div></section>";
	print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Selskaber på den samlede faktura','Companies on the combined invoice')." <small>".count($rows)."</small></h2><div class=\"vr-card\">";
	$mine = bp_customers(false);
	$hid = 0; # 20261109 CL/ASR the count and the price cover the whole group; only the companies the user sees are listed (review #960)
	foreach ($rows as $x) {
		list($r, $pn, $m) = $x;
		if (!isset($mine[(int)$r['id']])) {
			$hid++;
			continue;
		}
		print "<div class=\"bp-row\"><div><b><a href=\"bogholder_panel.php?regnskab_id=".(int)$r['id']."\">".bp_h($r['regnskab'])."</a></b><small>".($pn ? bp_h($pn) : bp_t('ingen pakke','no plan')).($r['is_home'] ? ' · '.bp_t('hovedselskab','parent company') : '')."</small></div><div class=\"bp-acts\"><span class=\"vr-mut\">".($m === null ? bp_t('efter aftale','by agreement') : bp_kr($m).'/'.bp_t('md.','mo.'))."</span></div></div>";
	}
	if ($hid) print $hidHtml($hid);
	if (!$rows) print "<div class=\"vr-empty\"><span>".bp_t('Ingen selskaber faktureres via hovedselskabet endnu.','No companies are invoiced via the parent yet.')."</span></div>";
	print "<div class=\"vr-foot\"><span>".bp_t('Selskaber, der ikke faktureres via hovedselskabet, står ikke her. Betaleren ændres under selskabets Handlinger.','Companies not invoiced via the parent are not listed. The payer is changed under the company\'s Actions.')."</span></div></div></section>";

} elseif ($tab == 'priser') {
	$scheme = bp_scheme_rows();
	list($n, $list, $pct, $total, $avg, $tier) = bp_price_calc(count($scheme));
	$calcN = max(0, (int)ifset($_GET, 'n', $n));
	print "<section class=\"vr-sect\"><h2>".bp_t('Prisoverblik','Price overview')." <small>".bp_t('bogholderordningen: Finans-regnskaber firmaet betaler for','the scheme: Finans accounts the firm pays for')."</small>".(BP_PRICING_PROVISIONAL ? " <span class=\"bp-prov\">".bp_t('foreløbige satser – prisen er ikke fastsat endnu','provisional rates – the price is not decided yet')."</span>" : "")."</h2><div class=\"vr-card\"><div class=\"bp-calc-out\" style=\"border-top:0\"><div class=\"bp-price\"><span>".bp_t('Regnskaber i ordningen','Accounts in the scheme')."</span><b>$n</b></div><div class=\"bp-price\"><span>".bp_t('Samlet pr. måned','Total per month')."</span><b>".bp_kr($total)."<small>".bp_t('ekskl. moms','excl. VAT')."</small></b></div><div class=\"bp-price\"><span>".bp_t('Gennemsnit pr. regnskab','Average per account')."</span><b>".($n ? bp_kr($avg) : '–')."</b></div><div class=\"bp-price\"><span>".bp_t('Forventet afregning','Expected settlement')."</span><b>".bp_kr($total)."<small>".bp_date(date('Y-m-d', strtotime('first day of next month')))."</small></b></div></div>";
	print "<div class=\"vr-foot\"><span>".bp_t('Mængderabat','Volume discount').": ".($pct + 0)." % ".bp_t('ved','at')." $n ".bp_t('regnskaber','accounts')." · ".bp_t('listepris','list price')." ".bp_kr($list)."/".bp_t('md.','mo.')." ".bp_t('pr. Finans-regnskab. Rabatten beregnes automatisk, når antallet ændres.','per Finans account. The discount follows the count automatically.')."</span></div></div></section>";
	print "<div class=\"vr-grid2\" style=\"margin-top:22px\"><section class=\"vr-sect\"><h2>".bp_t('Prisberegner','Price calculator')." <small>".bp_t('ændrer intet','changes nothing')."</small></h2><div class=\"vr-card\"><form method=\"get\" class=\"bp-calc\" style=\"border-top:0\"><input type=\"hidden\" name=\"tab\" value=\"priser\"><label>".bp_t('Antal Finans-regnskaber','Number of Finans accounts')."<input class=\"vr-inp\" type=\"number\" name=\"n\" min=\"0\" max=\"5000\" value=\"$calcN\" id=\"calcN\" oninput=\"calc()\"></label><button type=\"submit\" class=\"vr-btn vr-quiet\">".bp_t('Beregn','Calculate')."</button></form><div class=\"bp-calc-out\" id=\"calcOut\"></div>";
	$tiersJs = array();
	foreach (bp_tiers() as $t) $tiersJs[] = array((int)$t['min_count'], $t['max_count'] === null ? null : (int)$t['max_count'], (float)$t['discount_pct']);
	print "<script>var TIERS=".json_encode($tiersJs).",LIST=$list,T=".json_encode(array('a' => bp_t('Regnskaber','Accounts'), 'b' => bp_t('Rabat','Discount'), 'c' => bp_t('Samlet pr. md.','Total per month'), 'd' => bp_t('Gennemsnit','Average'))).";function kr(o){return Math.round(o/100).toLocaleString('da-DK')+' kr.'}function calc(){var n=Math.max(0,parseInt(document.getElementById('calcN').value)||0),p=0;TIERS.forEach(function(t){if(n>=t[0]&&(t[1]===null||n<=t[1]))p=t[2]});var tot=Math.round(n*LIST*(1-p/100));document.getElementById('calcOut').innerHTML='<div class=\"bp-price\"><span>'+T.a+'</span><b>'+n+'</b></div><div class=\"bp-price\"><span>'+T.b+'</span><b>'+p+' %</b></div><div class=\"bp-price\"><span>'+T.c+'</span><b>'+kr(tot)+'</b></div><div class=\"bp-price\"><span>'+T.d+'</span><b>'+(n?kr(tot/n):'–')+'</b></div>';}calc();</script></div></section>";
	print "<section class=\"vr-sect\"><h2>".bp_t('Mængdetrin','Volume tiers')."</h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Antal regnskaber','Accounts')."</th><th class=\"vr-r\">".bp_t('Rabat','Discount')."</th><th class=\"vr-r\">".bp_t('Pris pr. regnskab','Price per account')."</th></tr></thead><tbody>";
	foreach (bp_tiers() as $t) print "<tr".($tier && (int)$tier['id'] == (int)$t['id'] ? " style=\"background:var(--surface-2)\"" : "")."><td>".(int)$t['min_count'].($t['max_count'] === null ? '+' : ' – '.(int)$t['max_count']).($tier && (int)$tier['id'] == (int)$t['id'] ? ' <span class="vr-pill">'.bp_t('jeres trin','your tier').'</span>' : '')."</td><td class=\"vr-r vr-num\">".((float)$t['discount_pct'] + 0)." %</td><td class=\"vr-r vr-num\">".bp_kr((int)round($list * (1 - (float)$t['discount_pct'] / 100)))."</td></tr>";
	print "</tbody></table><div class=\"vr-foot\"><span>".bp_t('Satserne er foreløbige, indtil Saldi har fastsat prisen for bogholderordningen. Priserne gælder Finans; større pakker faktureres kunden direkte.','The rates are provisional until Saldi sets the scheme price. The prices cover Finans; larger plans are invoiced to the customer directly.')."</span></div></div></section></div>";
	print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Regnskaber i ordningen','Accounts in the scheme')." <small>".count($scheme)."</small></h2><div class=\"vr-card\">";
	$mine = bp_customers(false);
	$hid = 0; # 20261109 CL/ASR the count and the price cover the whole scheme; only the customers the user sees are listed (review #960)
	foreach ($scheme as $r) {
		if (!isset($mine[(int)$r['id']])) $hid++;
		else print "<div class=\"bp-row\"><div><b><a href=\"bogholder_panel.php?regnskab_id=".(int)$r['id']."\">".bp_h($r['regnskab'])."</a></b><small>".bp_plan_html($r)." · ".bp_status_html($r)."</small></div><div class=\"bp-acts\"><span class=\"vr-mut\">".bp_kr((int)round($list * (1 - $pct / 100)))."/".bp_t('md.','mo.')."</span></div></div>";
	}
	if ($hid) print $hidHtml($hid);
	if (!$scheme) print "<div class=\"vr-empty\"><span>".bp_t('Ingen regnskaber i ordningen endnu. Vælg "Firmaet betaler" ved oprettelse, eller overtag betalingen fra kundens kort.','No accounts in the scheme yet. Choose "The firm pays" when creating, or take over payment from the customer card.')."</span></div>";
	print "</div></section>";

} elseif ($tab == 'fakturaer') {
	include(__DIR__."/../includes/saldiBillingApi.php");
	bill_cache_ensure();
	$search = '';
	$by = 'kontonr';
	if ($p['home_regnskab_id']) {
		$bc = bill_get((int)$p['home_regnskab_id']);
		$search = $bc['billing_kontonr'];
	}
	if (!$search) {
		$search = $p['cvr'];
		$by = 'cvr';
	} # 20261203 CL/ASR the CVR is looked up as a CVR, not as a customer number (review #960) # Saldi-maintained only (the firm cannot edit CVR), never the editable name
	$data = trim((string)$search) !== '' ? bill_fetch($search, $by) : array();
	$c = $data['customer'] ?? null;
	$inv = $data['invoices'] ?? array();
	$days = $c ? (int)($c['betaling']['betalingsdage'] ?? 0) : 0;
	$stTxt = array('paid' => array(bp_t('Betalt','Paid'), 'vr-ok'), 'pending' => array(bp_t('Afventer betaling','Awaiting payment'), 'vr-warn'), 'overdue' => array(bp_t('Forfalden','Overdue'), 'vr-bad'));
	$open = 0;
	$openN = 0;
	$rows = array();
	foreach ($inv as $i) {
		list($st, $due, $tot) = bill_classify($i, $days);
		if ($st != 'paid') {
			$open += $tot;
			$openN++;
		}
		$rows[] = array($i, $st, $due, $tot);
	}
	print "<div class=\"vr-grid2\"><section class=\"vr-sect\"><h2>".bp_t('Firmaets betalinger til Saldi','The firm\'s payments to Saldi')."</h2><div class=\"vr-card vr-kv\"><div><span>".bp_t('Udestående','Outstanding')."</span><b>".($openN ? number_format($open, 2, ',', '.')." DKK <span class=\"vr-mut2\">· $openN ".bp_t('fakturaer','invoices')."</span>" : '0,00 DKK')."</b></div><div><span>".bp_t('Betalingsbetingelser','Payment terms')."</span><b>".($c ? bp_h(($c['betaling']['betalingsbet'] ?? '–').' '.$days.' '.bp_t('dage','days')) : '–')."</b></div><div><span>".bp_t('Faktureringskunde','Billing customer')."</span><b>".($c ? bp_h($c['firmanavn'] ?? '')." <span class=\"vr-mut2\">· ".bp_t('kundenr.','no.')." ".bp_h($c['kontonr'])."</span>" : '<span class="vr-mut2">'.bp_t('ikke fundet','not found').'</span>')."</b></div><div><span>".bp_t('Faktura-e-mail','Invoice e-mail')."</span><b>".bp_h($p['billing_email'] ?: ($c['email'] ?? '–'))."</b></div></div>".(isset($data['error']) ? "<p class=\"bp-sub\" style=\"margin-top:10px;color:var(--warn-ink)\">".bp_h($data['error'])."</p>" : "")."</section>";
	print "<section class=\"vr-sect\"><h2>".bp_t('Faktureringsoplysninger','Billing details')."</h2><div class=\"vr-card vr-kv\"><div><span>".bp_t('Firma','Firm')."</span><b>".bp_h($p['name'])."</b></div><div><span>CVR</span><b>".bp_h($p['cvr'] ?: '–')."</b></div><div><span>".bp_t('Reference','Reference')."</span><b>".bp_h($p['billing_ref'] ?: '–')."</b></div><div><span>".bp_t('Betalingskanal','Payment channel')."</span><b>".($c && !empty($c['pbs']['active']) ? 'Betalingsservice' : ($c && !empty($c['stripe']['status']) ? bp_t('Kort på fil','Card on file') : bp_t('Faktura','Invoice')))."</b></div></div><div class=\"vr-foot\" style=\"margin-top:0\"><span>".bp_t('Ret faktura-e-mail og reference under Firmaoplysninger. Betalingskort og ændringer i aftalen: kontakt Saldi.','Edit invoice e-mail and reference under Firm details. Payment cards and agreement changes: contact Saldi.')."</span></div></section></div>";
	print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Fakturaer','Invoices')." <small>".count($rows)."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Faktura','Invoice')."</th><th>".bp_t('Dato','Date')."</th><th>".bp_t('Forfald','Due')."</th><th class=\"vr-r\">".bp_t('Beløb inkl. moms','Amount incl. VAT')."</th><th>".bp_t('Status','Status')."</th></tr></thead><tbody>";
	foreach ($rows as $r) {
		list($i, $st, $due, $tot) = $r;
		print "<tr><td class=\"vr-nm\"><a>#".bp_h($i['invoiceNo'] ?? $i['orderNo'] ?? '-')."</a></td><td class=\"vr-mut\">".bp_date($i['invoiceDate'] ?? '')."</td><td class=\"vr-mut\">".bp_date($due)."</td><td class=\"vr-r vr-num\">".number_format($tot, 2, ',', '.')."</td><td><span class=\"vr-st\"><span class=\"vr-dot ".$stTxt[$st][1]."\"></span>".$stTxt[$st][0]."</span></td></tr>";
	}
	if (!$rows) print "<tr><td colspan=\"5\" class=\"vr-mut\" style=\"padding:20px\">".(isset($data['error']) ? bp_t('Fakturaerne kunne ikke hentes fra Saldi lige nu.','The invoices could not be fetched from Saldi right now.') : bp_t('Ingen fakturaer endnu.','No invoices yet.'))."</td></tr>";
	print "</tbody></table></div></section>";

} else {
	$rows = bp_log_rows(bp_log_where(), 300); # 20261109 CL/ASR own entries, Saldi's and the customer's only while the firm had the link, within the employee's scope
	print "<section class=\"vr-sect\"><h2>".bp_t('Historik','History')." <small>".bp_t('adgang, brugere og abonnementer på tværs af firmaet','access, users and subscriptions across the firm')."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Tidspunkt','Time')."</th><th>".bp_t('Hvem','Who')."</th><th>".bp_t('Hvad','What')."</th><th>".bp_t('Regnskab','Account')."</th><th>".bp_t('Detaljer','Details')."</th><th>".bp_t('Træder i kraft','Takes effect')."</th></tr></thead><tbody>";
	foreach ($rows as $l) print "<tr><td class=\"vr-mut vr-num\">".bp_h(substr($l['ts'], 0, 16))."</td><td>".bp_h($l['uname'] ?: $l['brugernavn'])." <span class=\"vr-mut2\">(".($l['pname'] ? bp_h($l['pname']) : 'Saldi').")</span></td><td>".bp_h(bp_action_label($l['action']))."</td><td class=\"vr-mut\">".($l['regnskab_id'] ? "<a href=\"bogholder_panel.php?regnskab_id=".(int)$l['regnskab_id']."\">".bp_h($l['regnskab'] ?: '#'.$l['regnskab_id'])."</a>" : '–')."</td><td class=\"vr-mut\">".bp_h($l['details'])."</td><td class=\"vr-mut\">".(($ef = bp_effective_from_details($l['details'])) ? bp_date($ef) : '–')."</td></tr>";
	if (!$rows) print "<tr><td colspan=\"6\" class=\"vr-mut\" style=\"padding:20px\">".bp_t('Ingen hændelser endnu','No events yet')."</td></tr>";
	print "</tbody></table></div></section>";
}
bp_close();
?>
