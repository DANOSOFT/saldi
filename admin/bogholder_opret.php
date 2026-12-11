<?php
ob_start(); # for the redirect after an action (vr_prg)
@session_start();
$s_id=session_id();
// --- admin/bogholder_opret.php --- ver 5.1.1 --- 2026.12.11 ---
// LICENSE: GNU GPL v2 or later; see vis_regnskaber.php for the full notice. Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261012 CL/ASR New.
//                 "Opret og tilknyt" in the accountant panel (bogholderpanelet), for employees with the right "Oprette kunder" in a firm Saldi allows to create accounts (partners.can_create): - Opret kunderegnskab: a new account in the customer's name with company details, the payment model (the firm pays Finans in the bookkeeper scheme, or the customer pays a chosen plan with a 30-day trial), the customer's first user (create now, invite by e-mail, or later) and the responsible employee.
//                 The account is created by create_regnskab() from includes/opretfunc.php. - Tilknyt eksisterende regnskab: look up by number, name or known CVR and send an access request that the customer approves by e-mail (or Saldi, when the account has no e-mail).
//                 Nothing about the customer's plan, payer or other bookkeepers changes.
// 20261029 CL/ASR Group mode: a new company is owned by the group (access 'owner'), gets any plan without a trial and is invoiced via the parent by default or pays itself; linking an existing company makes the group its owner.
// 20261029 CL/ASR Review fixes: the chosen payer is written in both models, the creator and the responsible employee get access when they only see selected customers, the password is hashed as typed, login names are checked.
// 20261109 CL/ASR Group mode: the texts for linking an existing company say that the group becomes its owner and puts it on the parent's invoice when no one else owns it, and that the account is otherwise only opened to the group (review #960).
//                 Creating a company says that the group owns it from the start, not the customer.
//                 The account found under Tilknyt eksisterende and the list of requests show the account's e-mail masked, as the firm has no access to the account yet.
//                 For a group, the found account says that the payment does not change while another firm pays for it.
//                 A company created by a group is reported to Saldi by mail (addendum K3), and the link text says that another firm that pays keeps paying.
//                 The found account shows a group the same conditional text for every account, so the group no longer learns before approval whether another firm owns or pays for it.
//                 Creating or inviting the customer's first user needs Manage users and Work in accounts; without them only Not yet is offered and accepted.
//                 When Saldi has not let the firm manage the customer's users, the texts say so and point to Saldi instead of to a colleague.
// 20261203 CL/ASR Review #960 (CodeRabbit): passwords are used as typed and never kept in the session, the chart-of-accounts choice survives a validation error, and a note about an access request replaces the confirmation.
// 20261205 ASR A lookup by number or CVR no longer shows the account's name or masked e-mail, so numbers cannot be tried one by one to list customers (review #960).
// 20261205 ASR Includes use __DIR__ and request lookups use ifset() (doc/ai/convention_include_paths.md, convention_ifset.md).
// 20261205 ASR CodeRabbit's review of 4b583650 on #960: the confirmation of an access request names the account by number, and a customer invitation from the create page reconnects to the master and reports an error when the placeholder user cannot be read.
// 20261211 CDX/NTR Resolve the accountant panel includes relative to this file.

$css="../css/standard.css";
$title="Bogholderpanel";
include(__DIR__."/../includes/connect.php");
include(__DIR__."/../includes/std_func.php");
$modulnr=101;
$online_result=include(__DIR__."/../includes/online.php"); // the only auth check, must run for every request regardless of $_POST content (SD-615)
if ($online_result === 'Session expired' || $db != $sqdb) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=../index/logud.php\">";
	exit;
}
include(__DIR__."/../includes/version.php");
include(__DIR__."/../includes/topline_settings.php");
include(__DIR__."/../includes/partnerScope.php");
include(__DIR__."/../includes/entitlements.php");
include(__DIR__."/../includes/partnerPanel.php");
include(__DIR__ . '/vr_ui.php');
include(__DIR__ . '/inc_betalinger.php');
include(__DIR__ . '/inc_proeve.php');
include(__DIR__ . '/bogholder_ui.php');
include(__DIR__ . "/../includes/opretfunc.php"); // create_regnskab(), shared with admin/opret.php, operator_opret.php and the sign-up API
$me = bp_require_partner();
ent_tables_ensure();
tr_tables_ensure();
$notes = vr_flash();
$pid = bp_pid();
$p = bp_partner();
$custWord = bp_cust_word();
$tab = ifset($_GET, 'tab', 'ny') == 'tilknyt' ? 'tilknyt' : 'ny';
$crumbs = array(bp_crumb_root(), bp_t('Opret og tilknyt','Create and link'));

if (!bp_can('create')) {
	bp_open($crumbs, bp_t('Opret og tilknyt','Create and link'), bp_t('Kræver rettigheden "Oprette kunder" – og at Saldi har givet firmaet lov til at oprette regnskaber.','Requires the right "Create customers" – and that Saldi allows the firm to create accounts.'));
	print "<section class=\"vr-sect\"><div class=\"vr-card\"><div class=\"vr-empty\"><b>".($p['can_create'] === 't' ? bp_t('Din bruger har ikke rettigheden','Your user does not hold the right') : bp_t('Firmaet må ikke oprette regnskaber endnu','The firm may not create accounts yet'))."</b><span>".($p['can_create'] === 't' ? bp_t('Bed firmaets ejer om rettigheden Oprette kunder under Mit firma › Medarbejdere.','Ask the firm\'s owner for the right Create customers under My firm › Employees.') : bp_t('Kontakt Saldi for at få oprettelse slået til for firmaet.','Contact Saldi to have creation enabled for the firm.'))."</span></div></div></section>";
	bp_close();
	exit;
}

// ---------- actions ----------
if (isset($_POST['bp_action'])) {
	$a = $_POST['bp_action'];
	if ($a == 'request') {
		$rid = (int)ifset($_POST, 'regnskab_id', 0);
		list($id, $note) = bp_access_request_create($rid, trim((string)ifset($_POST, 'message', '')));
		if (!$id || $note) $notes[] = $note;
		else $notes[] = bp_t('Anmodningen om adgang til regnskab nr.','The access request for account no.').' '.$rid.' '.bp_t('er sendt','was sent'); # 20261203 CL/ASR a note (sent to Saldi, or saved but not sent) replaces the confirmation (review #960)
		vr_prg($notes, 'bogholder_opret.php?tab=tilknyt');
	}
	if ($a == 'create') {
		$f = array();
		foreach (array('regnskab','firmanavn','cvrnr','addr1','postnr','bynavn','kontakt','tlf','email','model','plan','userMode','brugernavn','kode','kode2','uname','uemail','umessage') as $k) $f[$k] = in_array($k, array('kode', 'kode2'), true) ? (string)ifset($_POST, $k, '') : trim((string)ifset($_POST, $k, '')); # 20261203 CL/ASR the password exactly as typed (review #960)
		$resp = (int)ifset($_POST, 'responsible', 0);
		$std = isset($_POST['std_kto_plan']);
		$err = array();
		if ($f['regnskab'] === '') $err[] = bp_t('Regnskabets navn mangler','The account name is missing');
		elseif (is_input_too_long($f['regnskab'], 60)) $err[] = findtekst('5150|Regnskabsnavnet må højst være 60 tegn', $sprog_id);
		elseif (db_fetch_array(db_select("select 1 from regnskab where regnskab = '".db_escape_string($f['regnskab'])."'", __FILE__ . " linje " . __LINE__))) $err[] = findtekst('2682|Regnskab', $sprog_id).' '.$f['regnskab'].' '.findtekst('2683|findes allerede', $sprog_id);
		if ($f['cvrnr'] !== '' && !preg_match('/^\d{8}$/', preg_replace('/\D/', '', $f['cvrnr']))) $err[] = bp_t('CVR skal være 8 cifre','CVR must be 8 digits');
		if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $err[] = bp_t('Kundens e-mail er ikke gyldig','The customer e-mail is not valid');
		if (!in_array($f['model'], array('partner','customer'), true)) $err[] = bp_t('Vælg betalingsmodel','Choose the payment model');
		$grp = bp_is_group();
		if (($f['model'] == 'customer' || $grp) && !($grp ? isset(ent_catalog()['plans'][$f['plan']]) : in_array($f['plan'], array('finans','professionel','business'), true))) $err[] = bp_t('Vælg pakke','Choose the plan');
		$cu = bp_can('users') && bp_can('work');
		$cuFirm = ($p['can_manage_users'] ?? '') === 't'; # 20261109 CL/ASR a customer login gets all rights, so creating or inviting one needs Manage users and Work in accounts, as on the card, and a firm Saldi lets manage the customer's users (review #960)
		if (!$cu && $f['userMode'] != 'none') $err[] = $cuFirm ? bp_t('Kundens bruger kan kun oprettes eller inviteres af en medarbejder med rettighederne Administrere brugere og Arbejde i regnskaber, da brugeren får alle rettigheder i regnskabet. Vælg Ikke endnu.','The customer user can only be created or invited by an employee with the rights Manage users and Work in accounts, as the user gets all rights in the account. Choose Not yet.') : bp_t('Saldi har ikke givet firmaet lov til at styre kundens brugere, så kundens bruger kan ikke oprettes eller inviteres herfra. Vælg Ikke endnu, og kontakt Saldi for at få oprettet den første bruger i regnskabet.','Saldi has not allowed the firm to manage the customer\'s users, so the customer\'s user cannot be created or invited here. Choose Not yet and contact Saldi to have the first user in the account created.');
		elseif ($f['userMode'] == 'now') {
			if ($f['brugernavn'] === '' || is_input_too_long($f['brugernavn'])) $err[] = bp_t('Brugernavn til kundens administrator mangler','The customer administrator username is missing');
			elseif (!bp_login_name_ok($f['brugernavn'])) $err[] = bp_login_name_msg();
			if (strlen($f['kode']) < 6) $err[] = bp_t('Adgangskoden skal være mindst 6 tegn','The password must be at least 6 characters');
			if ($f['kode'] !== $f['kode2']) $err[] = bp_t('De to adgangskoder er ikke ens','The two passwords differ');
		} elseif ($f['userMode'] == 'invite') {
			if (!filter_var($f['uemail'], FILTER_VALIDATE_EMAIL)) $err[] = bp_t('Skriv en gyldig e-mail til kundens bruger','Enter a valid e-mail for the customer user');
		} elseif ($f['userMode'] != 'none') $err[] = bp_t('Vælg, hvordan kundens bruger oprettes','Choose how the customer user is created');
		if ($resp && !bp_employee($resp)) $resp = 0;
		if ($err) {
			$_SESSION['bp_opret_form'] = array_diff_key($f, array('kode' => 1, 'kode2' => 1)) + array('responsible' => $resp, 'std_kto_plan' => $std ? 1 : 0);
			vr_prg($err, 'bogholder_opret.php', 'warn');
		} # 20261203 CL/ASR no passwords in the session; the chart choice is kept (review #960)
		// ---- create the account with create_regnskab() (includes/opretfunc.php), as admin/opret.php and operator_opret.php do
		@set_time_limit(600);
		$cvrClean = preg_replace('/\D/', '', $f['cvrnr']);
		$adminUser = $f['userMode'] == 'now' ? $f['brugernavn'] : 'kunde';
		$adminPw = $f['userMode'] == 'now' ? $f['kode'] : bin2hex(random_bytes(12));
		$company = array('kontakt' => db_escape_string($f['kontakt']), 'firmanavn' => db_escape_string($f['firmanavn'] !== '' ? $f['firmanavn'] : $f['regnskab']), 'addr1' => db_escape_string($f['addr1']), 'addr2' => '', 'postnr' => db_escape_string($f['postnr']), 'bynavn' => db_escape_string($f['bynavn']), 'tlf' => db_escape_string($f['tlf']), 'email' => db_escape_string($f['email']), 'cvrnr' => db_escape_string($cvrClean));
		$ws = $GLOBALS['webservice'] ?? null;
		$GLOBALS['webservice'] = 1; # like the sign-up API: no master user gets the account added to an adgang_til list because it shares the administrator's name
		ob_start();
		$res = create_regnskab(db_escape_string($f['regnskab']), db_escape_string($adminUser), $adminPw, db_escape_string($f['email']), 0, 0, $std ? 'on' : NULL, $company);
		ob_end_clean();
		$GLOBALS['webservice'] = $ws;
		$db = $sqdb;
		if (!$res['ok']) vr_prg(array(bp_t('Regnskabet kunne ikke oprettes','The account could not be created').($res['error'] == 'exists' ? ': '.bp_t('navnet findes allerede','the name already exists') : '')), 'bogholder_opret.php', 'warn');
		$db_id = (int)$res['db_id'];
		$newdb = $res['db'];
		db_modify("update regnskab set lukket = '' where id = '$db_id' and lukket is null", __FILE__ . " linje " . __LINE__);
		// plan, payer, trial follow-up
		if ($grp) {
			ent_write_plan($db_id, $f['plan'], date('Y-m-d'), 'manual');
			db_modify("insert into regnskab_trial (regnskab_id, started, ends, source, resolved, resolved_at, updated_by) values ('$db_id', current_date, current_date, 'opret', 'exempt', now(), '".db_escape_string(ent_actor())."')", __FILE__ . " linje " . __LINE__);
		} # a group company has no trial
		elseif ($f['model'] == 'partner') {
			ent_write_plan($db_id, 'finans', date('Y-m-d'), 'manual');
			db_modify("insert into regnskab_trial (regnskab_id, started, ends, source, resolved, resolved_at, updated_by) values ('$db_id', current_date, current_date, 'opret', 'exempt', now(), '".db_escape_string(ent_actor())."')", __FILE__ . " linje " . __LINE__);
		} else {
			if ($f['plan'] == 'finans') ent_write_plan($db_id, 'finans', date('Y-m-d'), 'manual');
			else ent_start_trial($db_id, $f['plan'], 30);
			tr_register($db_id);
		}
		db_modify("insert into regnskab_partners (regnskab_id, partner_id, access, created_by, note, payer, responsible_bruger_id) values ('$db_id', '$pid', '".($grp ? 'owner' : 'full')."', '".(int)$me['id']."', '".($grp ? 'oprettet af koncernen' : 'oprettet af bogholder')."', '".($f['model'] == 'partner' ? 'partner' : 'customer')."', ".($resp ?: 'NULL').")", __FILE__ . " linje " . __LINE__);
		partner_log('ledger.created', $db_id, $pid, $f['regnskab'].' – '.($grp ? ent_plan_name($f['plan']).', '.($f['model'] == 'partner' ? 'faktureres via hovedselskabet' : 'betaler selv') : ($f['model'] == 'partner' ? 'firmaet betaler Finans (ordning)' : 'kunden betaler: '.$f['plan'])).($cvrClean ? " – CVR $cvrClean" : ''));
		partner_log('partner.link_added', $db_id, $pid, $p['name'].' ('.($grp ? 'owner' : 'full').') – ved oprettelse');
		if ($grp) bp_group_notify($pid, 'Nyt selskab', $f['regnskab'].' (id '.$db_id.'), '.ent_plan_name($f['plan']).', '.($f['model'] == 'partner' ? 'faktureres via hovedselskabet' : 'betaler selv')); # addendum K3
		bp_set_payer($db_id, $pid, $f['model'] == 'partner' ? 'partner' : 'customer', bp_t('ved oprettelse','at creation'));
		foreach (array_unique(array((int)$me['id'], (int)$resp)) as $sb) {
			$se = $sb ? bp_employee($sb) : null;
			if ($se && $se['scope'] == 'selected') db_modify("insert into partner_user_access (bruger_id, regnskab_id) values ('$sb', '$db_id')", __FILE__ . " linje " . __LINE__);
		} # the creator and the responsible employee can open it, also with selected customers only
		// company details and work counts into the panel's cache right away
		$one = array($db_id => array('id' => $db_id, 'db' => $newdb, 'closed' => false, 'cache' => null));
		bp_cache_refresh($one, true);
		$done = array(bp_t('Regnskabet','The account').' '.$f['regnskab'].' '.bp_t('er oprettet','was created').($grp ? ' – '.ent_plan_name($f['plan']).', '.($f['model'] == 'partner' ? bp_t('faktureres via hovedselskabet','invoiced via the parent') : bp_t('betaler selv','pays itself')) : ($f['model'] == 'partner' ? ' – '.bp_t('Finans i bogholderordningen','Finans in the scheme') : ' – '.bp_t('kunden betaler','the customer pays').' '.ent_plan_name($f['plan']).($f['plan'] != 'finans' ? ' ('.bp_t('30 dages prøve','30-day trial').')' : ''))));
		if ($f['userMode'] == 'invite') {
			$uid = 0;
			if (bp_tenant_connect($newdb)) {
				$u = db_fetch_array(db_select("select id from brugere where brugernavn = 'kunde'", __FILE__ . " linje " . __LINE__));
				$uid = $u ? (int)$u['id'] : 0;
				include(__DIR__."/../includes/connect.php");
			}
			$db = $sqdb; # 20261205 ASR back on the master either way (CodeRabbit on #960)
			if (!$uid) $done[] = bp_t('Invitationen er ikke sendt, fordi regnskabets bruger "kunde" ikke kunne læses. Invitér fra kortets fane Brugere.','The invitation was not sent, because the account\'s user "kunde" could not be read. Invite from the card\'s Users tab.');
			else {
				list($iid, $e) = bp_invite_create('customer_user', $db_id, $f['uname'], $f['uemail'], array('role' => 'all', 'message' => $f['umessage'], 'replaces' => $uid));
				$done[] = $e ? ($iid ? $e : bp_t('Invitationen kunne ikke sendes','The invitation could not be sent').': '.$e) : bp_t('Invitation sendt til','Invitation sent to').' '.$f['uemail'];
			}
		} elseif ($f['userMode'] == 'none') $done[] = $cu ? bp_t('Ingen kundebruger endnu – invitér fra kortets fane Brugere (Udskift ved brugeren "kunde").','No customer user yet – invite from the card\'s Users tab (Replace on the user "kunde").') : ($cuFirm ? bp_t('Ingen kundebruger endnu – en kollega med rettighederne Administrere brugere og Arbejde i regnskaber kan invitere brugeren fra kortets fane Brugere.','No customer user yet – a colleague with the rights Manage users and Work in accounts can invite the user from the card\'s Users tab.') : bp_t('Ingen kundebruger endnu – Saldi har ikke givet firmaet lov til at styre kundens brugere. Kontakt Saldi for at få oprettet den første bruger i regnskabet.','No customer user yet – Saldi has not allowed the firm to manage the customer\'s users. Contact Saldi to have the first user in the account created.'));
		unset($_SESSION['bp_opret_form']);
		vr_prg($done, "bogholder_panel.php?regnskab_id=$db_id");
	}
}

$acts = $tab == 'ny' ? "<a class=\"vr-btn\" href=\"bogholder_opret.php?tab=tilknyt\">".bp_t('Tilknyt eksisterende i stedet','Link an existing one instead')."</a>" : "<a class=\"vr-btn\" href=\"bogholder_opret.php\">".bp_t('Opret nyt i stedet','Create a new one instead')."</a>";
bp_open($crumbs, $tab == 'ny' ? bp_t('Opret kunderegnskab','Create customer account') : bp_t('Tilknyt eksisterende regnskab','Link existing account'), $tab == 'ny' ? (bp_is_group() ? bp_t('Selskabet oprettes med standardkontoplan og ejes af koncernen fra start; koncernen får adgang med det samme. Tager normalt under et minut.','The company is created with the standard chart of accounts and is owned by the group from the start; the group gets access at once. Usually takes under a minute.') : bp_t('Regnskabet oprettes i kundens navn med standardkontoplan. Kunden ejer regnskabet; firmaet får adgang med det samme. Tager normalt under et minut.','The account is created in the customer\'s name with the standard chart of accounts. The customer owns it; the firm gets access at once. Usually takes under a minute.')) : (bp_is_group() ? bp_t('Find selskabets regnskab og send en anmodning. Selskabet godkender via e-mail. Har regnskabet ingen anden ejer i Saldi, bliver koncernen ejer, og selskabet kommer på hovedselskabets samlede faktura, medmindre et andet firma betaler for det. Andre bogholderes adgang ændres ikke.','Find the company\'s account and send a request. The company approves by e-mail. If no one else owns the account in Saldi, the group becomes its owner and the company goes on the parent\'s combined invoice, unless another firm pays for it. Other bookkeepers\' access does not change.') : bp_t('Find kundens regnskab og send en anmodning. Kunden godkender via e-mail, og intet andet ændres: ikke pakke, ikke betaler, ikke andre bogholderes adgang.','Find the customer\'s account and send a request. The customer approves by e-mail and nothing else changes: not plan, not payer, not other bookkeepers\' access.')), $acts);
vr_note($notes, vr_flash_kind());
vr_tabs(array('ny' => array(bp_t('Opret kunderegnskab','Create customer account'), 'bogholder_opret.php', null), 'tilknyt' => array(bp_t('Tilknyt eksisterende','Link existing'), 'bogholder_opret.php?tab=tilknyt', count(bp_access_requests('open')) ?: null)), $tab);

if ($tab == 'ny') {
	$f = isset($_SESSION['bp_opret_form']) ? $_SESSION['bp_opret_form'] : array();
	$v = fn($k, $d = '') => bp_h((string)($f[$k] ?? $d));
	$cur = count(bp_scheme_rows());
	list(, $list, $pct, $tot) = bp_price_calc($cur);
	list(, , $pct1, $tot1) = bp_price_calc($cur + 1);
	$cat = ent_catalog();
	print "<form method=\"post\" id=\"opret\"><input type=\"hidden\" name=\"bp_action\" value=\"create\">";
	print "<section class=\"vr-sect\"><h2>".(bp_is_group() ? bp_t('Selskabet','The company') : bp_t('Kunden','The customer'))."</h2><div class=\"vr-card\"><div class=\"vr-form bp-wide\"><div class=\"bp-cols\"><label>".bp_t('Regnskabets navn i Saldi','Account name in Saldi')."<input class=\"vr-inp\" name=\"regnskab\" value=\"".$v('regnskab')."\" maxlength=\"60\" required id=\"fRegnskab\" oninput=\"var x=document.getElementById('fFirma');if(!x.dataset.touched)x.value=this.value\"></label><label>".bp_t('Firmanavn (stamdata)','Company name (master data)')."<input class=\"vr-inp\" name=\"firmanavn\" value=\"".$v('firmanavn')."\" maxlength=\"60\" id=\"fFirma\" oninput=\"this.dataset.touched=1\"></label><label>CVR<input class=\"vr-inp\" name=\"cvrnr\" value=\"".$v('cvrnr')."\" maxlength=\"20\" inputmode=\"numeric\"></label><label>".bp_t('Kontaktperson','Contact person')."<input class=\"vr-inp\" name=\"kontakt\" value=\"".$v('kontakt')."\" maxlength=\"60\"></label><label>".bp_t('Adresse','Address')."<input class=\"vr-inp\" name=\"addr1\" value=\"".$v('addr1')."\" maxlength=\"60\"></label><label>".bp_t('Postnr. og by','Zip and city')."<span class=\"vr-inline\" style=\"flex-wrap:nowrap\"><input class=\"vr-inp\" name=\"postnr\" value=\"".$v('postnr')."\" style=\"width:90px\" maxlength=\"10\"><input class=\"vr-inp\" name=\"bynavn\" value=\"".$v('bynavn')."\" maxlength=\"60\"></span></label><label>".bp_t('Telefon','Phone')."<input class=\"vr-inp\" name=\"tlf\" value=\"".$v('tlf')."\" maxlength=\"20\"></label><label>".bp_t('Kundens e-mail','Customer e-mail')."<input class=\"vr-inp\" type=\"email\" name=\"email\" value=\"".$v('email')."\" maxlength=\"60\"><span class=\"bp-note-inline\">".bp_t('bruges til godkendelser af opgraderinger og betalerskift','used for approving upgrades and payer changes')."</span></label></div></div></div></section>";
	if (bp_is_group()) { # 20261029 CL/ASR group: the plan is always chosen; invoiced via the parent by default, or the company pays itself
		print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Pakke og betaling','Plan and payment')."</h2><div class=\"vr-card\"><div class=\"vr-form bp-wide\"><label>".bp_t('Pakke','Plan')."<select name=\"plan\" class=\"vr-sel\">";
		foreach ($cat['plans'] as $pk => $pl) print "<option value=\"$pk\"".(($f['plan'] ?? 'professionel') == $pk ? " selected" : "").">".bp_h($pl['name'])." · ".($pl['price_ore'] === null ? bp_t('efter aftale','by agreement') : bp_kr((int)$pl['price_ore']).'/'.bp_t('md.','mo.'))."</option>";
		print "</select><span class=\"bp-note-inline\">".bp_t('Ingen prøveperiode – selskabet starter på den valgte pakke.','No trial – the company starts on the chosen plan.')."</span></label><div class=\"bp-choice\">";
		print "<label><input type=\"radio\" name=\"model\" value=\"partner\"".(($f['model'] ?? 'partner') == 'partner' ? " checked" : "")."><b>".bp_t('Faktureres via hovedselskabet','Invoiced via the parent company')."</b>".bp_t('Selskabets abonnement kommer på koncernens samlede faktura. Det er udgangspunktet.','The company\'s subscription goes on the group\'s combined invoice. This is the default.')."</label>";
		print "<label><input type=\"radio\" name=\"model\" value=\"customer\"".(($f['model'] ?? '') == 'customer' ? " checked" : "")."><b>".bp_t('Selskabet betaler selv','The company pays itself')."</b>".bp_t('Selskabet får sin egen faktura fra Saldi. Kan ændres senere under selskabets Handlinger.','The company gets its own invoice from Saldi. Can be changed later under the company\'s Actions.')."</label></div></div></div></section>";
	} else {
		print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Betalingsmodel','Payment model')."</h2><div class=\"vr-card\"><div class=\"vr-form bp-wide\"><div class=\"bp-choice\">";
		print "<label><input type=\"radio\" name=\"model\" value=\"partner\"".(($f['model'] ?? 'partner') == 'partner' ? " checked" : "")." onchange=\"modelChange()\"><b>".bp_t('Firmaet betaler – Finans i bogholderordningen','The firm pays – Finans in the scheme')."</b>".bp_t('Finans-pakken afregnes med jer efter mængderabat. Ingen prøveperiode. Én kundebruger er med uden merpris.','The Finans plan is settled with you at the volume discount. No trial. One customer user is included at no extra cost.')."<i>".bp_t('Jeres ordning','Your scheme').": $cur → ".($cur + 1)." ".bp_t('regnskaber','accounts').", ".bp_kr($tot)." → ".bp_kr($tot1)." ".bp_t('pr. md.','per month')." (".($pct + 0)." % → ".($pct1 + 0)." % ".bp_t('rabat','discount').")".(BP_PRICING_PROVISIONAL ? ' · '.bp_t('foreløbige satser','provisional rates') : '')."</i></label>";
		print "<label><input type=\"radio\" name=\"model\" value=\"customer\"".(($f['model'] ?? '') == 'customer' ? " checked" : "")." onchange=\"modelChange()\"><b>".bp_t('Kunden betaler selv','The customer pays')."</b>".bp_t('Saldi fakturerer kunden direkte for den valgte pakke. Professionel og Business starter med 30 dages gratis prøve, derefter Finans, hvis kunden ikke vælger.','Saldi invoices the customer directly for the chosen plan. Professionel and Business start with a 30-day free trial, then Finans unless the customer chooses.')."<span id=\"planBox\" style=\"display:block;margin-top:10px\"><select name=\"plan\" class=\"vr-sel\" style=\"width:100%\">";
		foreach ($cat['plans'] as $pk => $pl) {
			if ($pl['price_ore'] !== null) print "<option value=\"$pk\"".(($f['plan'] ?? 'professionel') == $pk ? " selected" : "").">".bp_h($pl['name'])." · ".bp_kr((int)$pl['price_ore'])."/".bp_t('md.','mo.').($pk != 'finans' ? ' · '.bp_t('30 dages prøve','30-day trial') : '')."</option>";
		}
		print "</select></span></label></div></div></div></section>";
	}
	$cu = bp_can('users') && bp_can('work');
	$cuFirm = ($p['can_manage_users'] ?? '') === 't'; # 20261109 CL/ASR only the choices the employee may use: a customer login gets all rights; the note names the firm's permission when Saldi has switched it off (review #960)
	print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".(bp_is_group() ? bp_t('Selskabets første bruger','The company\'s first user') : bp_t('Kundens bruger','The customer\'s user'))."</h2><div class=\"vr-card\"><div class=\"vr-form bp-wide\"><div class=\"bp-choice\" style=\"grid-template-columns:".($cu ? '1fr 1fr 1fr' : '1fr')."\">";
	$um = $cu ? ($f['userMode'] ?? 'invite') : 'none';
	if (!$cu) print "<label><input type=\"radio\" name=\"userMode\" value=\"none\" checked><b>".bp_t('Ikke endnu','Not yet')."</b>".bp_t('Kun firmaet arbejder i regnskabet indtil videre.','Only the firm works in the account for now.')."</label></div><p class=\"bp-note-inline\">".($cuFirm ? bp_t('At oprette eller invitere kundens bruger kræver rettighederne Administrere brugere og Arbejde i regnskaber, da brugeren får alle rettigheder i regnskabet. En kollega med de rettigheder kan invitere brugeren fra kortets fane Brugere bagefter.','Creating or inviting the customer\'s user requires the rights Manage users and Work in accounts, as the user gets all rights in the account. A colleague with those rights can invite the user from the card\'s Users tab afterwards.') : bp_t('Saldi har ikke givet firmaet lov til at styre kundens brugere, så firmaet kan ikke oprette eller invitere brugeren. Kontakt Saldi for at få oprettet den første bruger i regnskabet.','Saldi has not allowed the firm to manage the customer\'s users, so the firm cannot create or invite the user. Contact Saldi to have the first user in the account created.'))."</p>";
	else print "<label><input type=\"radio\" name=\"userMode\" value=\"invite\"".($um == 'invite' ? " checked" : "")." onchange=\"userChange()\"><b>".bp_t('Invitér pr. e-mail','Invite by e-mail')."</b>".bp_t('Kunden vælger selv brugernavn og adgangskode via et link.','The customer chooses username and password through a link.')."</label><label><input type=\"radio\" name=\"userMode\" value=\"now\"".($um == 'now' ? " checked" : "")." onchange=\"userChange()\"><b>".bp_t('Opret nu','Create now')."</b>".bp_t('I vælger brugernavn og adgangskode og giver dem til kunden.','You choose username and password and hand them to the customer.')."</label><label><input type=\"radio\" name=\"userMode\" value=\"none\"".($um == 'none' ? " checked" : "")." onchange=\"userChange()\"><b>".bp_t('Ikke endnu','Not yet')."</b>".bp_t('Kun firmaet arbejder i regnskabet indtil videre.','Only the firm works in the account for now.')."</label></div>";
	if ($cu) print "<div id=\"uInvite\" class=\"bp-cols\"><label>".bp_t('Navn','Name')."<input class=\"vr-inp\" name=\"uname\" value=\"".$v('uname')."\"></label><label>E-mail<input class=\"vr-inp\" type=\"email\" name=\"uemail\" value=\"".$v('uemail')."\"></label><label style=\"grid-column:1/-1\">".bp_t('Besked (valgfri)','Message (optional)')."<input class=\"vr-inp\" name=\"umessage\" value=\"".$v('umessage')."\"></label></div>";
	print ($cu ? "<div id=\"uNow\" class=\"bp-cols\"><label>".bp_t('Brugernavn','Username')."<input class=\"vr-inp\" name=\"brugernavn\" value=\"".$v('brugernavn')."\" maxlength=\"80\"></label><span></span><label>".bp_t('Adgangskode (mindst 6 tegn)','Password (min. 6)')."<input class=\"vr-inp\" type=\"password\" name=\"kode\"></label><label>".bp_t('Gentag adgangskode','Repeat password')."<input class=\"vr-inp\" type=\"password\" name=\"kode2\"></label></div>" : "")."</div></div></section>";
	print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Internt','Internal')."</h2><div class=\"vr-card\"><div class=\"vr-form bp-wide\"><div class=\"bp-cols\"><label>".bp_t('Ansvarlig medarbejder','Responsible employee')."<select name=\"responsible\" class=\"vr-sel\"><option value=\"0\">".bp_t('– ingen –','– none –')."</option>";
	foreach (bp_employees() as $e) {
		if ($e['active']) print "<option value=\"".(int)$e['bruger_id']."\"".((int)($f['responsible'] ?? $me['id']) == (int)$e['bruger_id'] ? " selected" : "").">".bp_h($e['name'] ?: $e['brugernavn'])."</option>";
	}
	print "</select></label><label class=\"vr-chk\" style=\"align-self:end\"><input type=\"checkbox\" name=\"std_kto_plan\"".(!isset($f['regnskab']) || !empty($f['std_kto_plan']) ? " checked" : "")."> ".findtekst('2689|Opret standardkontoplan', $sprog_id)."</label></div>";
	print "<div><button type=\"submit\" class=\"vr-btn vr-primary\" onclick=\"this.disabled=true;this.textContent='".bp_t('Opretter…','Creating…')."';this.form.submit()\">".bp_t('Opret kunderegnskab','Create customer account')."</button> <span class=\"bp-note-inline\">".bp_t('Alt logges i firmaets historik.','Everything is logged in the firm\'s history.')."</span></div></div></div></section></form>";
	print "<script>function modelChange(){if(".(bp_is_group() ? 'true' : 'false').")return;var c=document.querySelector('input[name=model][value=customer]').checked;document.getElementById('planBox').style.opacity=c?1:.45;document.querySelector('select[name=plan]').disabled=!c;}function userChange(){var c=document.querySelector('input[name=userMode]:checked'),m=c?c.value:'none',a=document.getElementById('uInvite'),b=document.getElementById('uNow');if(a)a.hidden=m!=='invite';if(b)b.hidden=m!=='now';}modelChange();userChange();</script>";
} else {
	$s = trim((string)ifset($_GET, 's', ''));
	$found = null;
	$fnote = '';
	if ($s !== '') {
		list($found, $fnote) = bp_find_ledger($s);
		if ($found && partner_link((int)$found['id'])) {
			$fnote = bp_t('I har allerede adgang til','You already have access to').' '.$found['regnskab'];
			$found = null;
		}
	}
	print "<section class=\"vr-sect\"><h2>".bp_t('Find regnskabet','Find the account')."</h2><div class=\"vr-card\"><form method=\"get\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"tab\" value=\"tilknyt\"><div class=\"vr-inline\"><label style=\"flex:1;min-width:260px\">".bp_t('Regnskabsnummer, regnskabsnavn eller CVR','Account number, account name or CVR')."<input class=\"vr-inp\" name=\"s\" value=\"".bp_h($s)."\" required autofocus placeholder=\"".bp_t('Fx 391, Byens Blomster eller 12345678','e.g. 391, Byens Blomster or 12345678')."\"></label><button type=\"submit\" class=\"vr-btn\" style=\"align-self:flex-end\">".bp_t('Søg','Search')."</button></div><p class=\"bp-note-inline\">".bp_t('Navnet skal skrives præcist, som kunden har det i Saldi. Regnskabsnummeret står i kundens Saldi under Indstillinger.','The name must match the customer\'s name in Saldi exactly. The account number is in the customer\'s Saldi under Settings.')."</p></form>";
	if ($s !== '') {
		if ($found) print "<div style=\"padding:0 20px 18px\"><div class=\"bp-consequence\"><b>".bp_t('Fundet','Found').": ".(!ctype_digit($s) ? bp_h($found['regnskab'])."</b> <span class=\"vr-mut2\">· ".bp_t('nr.','no.')." ".(int)$found['id']."</span>" : bp_t('regnskab nr.','account no.')." ".(int)$found['id']."</b> <span class=\"vr-mut2\">· ".bp_t('navnet vises ikke ved søgning på nummer eller CVR','the name is not shown for a number or CVR search')."</span>")."<br>".($found['email'] ? bp_t('Anmodningen sendes til regnskabets registrerede e-mail','The request is sent to the account\'s registered e-mail').(!ctype_digit($s) ? ' ('.bp_h(bp_mask_email($found['email'])).')' : '').'. '.bp_t('Kunden godkender med ét klik.','The customer approves with one click.') : bp_t('Regnskabet har ingen e-mail registreret, så anmodningen sendes til Saldi, der godkender på kundens vegne.','The account has no e-mail, so the request goes to Saldi, who approves on the customer\'s behalf.'))."<br>".(!bp_is_group() ? bp_t('Pakke, betaler og andre bogholderes adgang ændres ikke. Adgangen kan altid fjernes igen.','Plan, payer and other bookkeepers\' access are not changed. The access can always be removed again.') : bp_t('Når selskabet godkender, bliver koncernen ejer af regnskabet, medmindre det allerede har en anden ejer i Saldi. Bliver koncernen ejer, kommer selskabet på hovedselskabets samlede faktura fra næste periode, medmindre et andet firma betaler for det; Saldi får besked og flytter faktureringen. Den, der godkender, ser i anmodningen, hvad det betyder for netop dette regnskab. Andre bogholderes adgang ændres ikke.','When the company approves, the group becomes the owner of the account, unless it already has another owner in Saldi. If the group becomes the owner, the company goes on the parent\'s combined invoice from next period, unless another firm pays for it; Saldi is told and moves the invoicing. Whoever approves sees in the request what it means for this account. Other bookkeepers\' access does not change.'))."</div><form method=\"post\" class=\"vr-form bp-wide\" style=\"padding:0\"><input type=\"hidden\" name=\"bp_action\" value=\"request\"><input type=\"hidden\" name=\"regnskab_id\" value=\"".(int)$found['id']."\"><label>".bp_t('Besked til kunden (valgfri)','Message to the customer (optional)')."<input class=\"vr-inp\" name=\"message\" placeholder=\"".bp_t('Fx: Som aftalt pr. telefon overtager vi bogføringen fra 1. november','e.g. As agreed by phone we take over the bookkeeping from 1 November')."\"></label><div><button type=\"submit\" class=\"vr-btn vr-primary\">".bp_t('Send anmodning om adgang','Send access request')."</button></div></form></div>";
		else print "<div class=\"vr-foot\"><span class=\"vr-st\"><span class=\"vr-dot vr-warn\"></span>".bp_h($fnote)."</span></div>";
	}
	print "</div></section>";
	$reqs = array_slice(bp_access_requests(), 0, 10);
	$rt = array('open' => array(bp_t('Afventer svar','Awaiting reply'), 'vr-warn'), 'approved' => array(bp_t('Godkendt','Approved'), 'vr-ok'), 'rejected' => array(bp_t('Afvist','Rejected'), 'vr-bad'), 'cancelled' => array(bp_t('Trukket tilbage','Cancelled'), 'vr-off'), 'expired' => array(bp_t('Udløbet','Expired'), 'vr-bad'));
	print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Seneste anmodninger','Latest requests')."</h2><div class=\"vr-card\">";
	foreach ($reqs as $r) print "<div class=\"bp-row\"><div><b>".bp_h($r['regnskab'])."</b><small>".bp_t('sendt','sent')." ".bp_date($r['sent_at'])." ".bp_t('til','to')." ".($r['sent_to'] == bp_saldi_mail() ? 'Saldi' : bp_h(bp_mask_email($r['sent_to'])))." · <span class=\"vr-st\"><span class=\"vr-dot ".$rt[$r['status']][1]."\"></span>".$rt[$r['status']][0]."</span></small></div><div class=\"bp-acts\"><a href=\"bogholder_firma.php?tab=invitationer#anmodninger\">".bp_t('Håndtér','Manage')." &rsaquo;</a></div></div>";
	if (!$reqs) print "<div class=\"vr-empty\"><span>".bp_t('Ingen anmodninger endnu.','No requests yet.')."</span></div>";
	print "</div></section>";
}
bp_close();
?>
