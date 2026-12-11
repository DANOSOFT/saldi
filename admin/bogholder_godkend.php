<?php
// --- admin/bogholder_godkend.php --- ver 5.1.1 --- 2026.12.05 ---
// LICENSE: GNU GPL v2 or later; see vis_regnskaber.php for the full notice. Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261012 CL/ASR New.
//                 The accountant panel's one-time links (no login), like godkend.php for proposals: - an invited employee creates their login in the administration layer (partner_invites, employee); - an invited customer user creates their login in the customer account (partner_invites, customer_user; reuses the placeholder/replaced user's row when one is given); - the customer (or Saldi, when the account has no e-mail) approves or rejects a bookkeeper's access request (partner_access_requests); - the customer accepts or rejects taking over payment (partner_requests, payer_to_customer).
//                 Token = 48 hex chars from random_bytes; expired or decided items show a notice only.
// 20261029 CL/ASR Review fixes: an invitation is claimed before anything is created (one acceptance only), a customer invitation needs the firm's current full access and a free user seat, "selected customers" with none selected stays none, only the replaced user is signed out, login names the login page keeps as typed.
// 20261109 CL/ASR Review #960: an employee invitation is accepted only while its sender is still active in the firm and may give its role, rights and customers.
//                 An invitation stored without rights gives no rights, not Work in accounts.
//                 A group's access request says what approval does: the group becomes owner of the company and it moves to the parent's invoice, unless another partner already owns it.
//                 The page opens only when partner_panel_ready() says so, and on a MySQL/MariaDB master it says the link cannot be used there.
//                 A customer user invitation is accepted only while its sender is still active in the firm and still sees the customer.
//                 A group's access request says that another firm that pays for the account keeps paying, and the approved page says when the payment is not changed.
//                 A payer proposal that no longer applies, because the firm has lost its link or no longer pays, shows why it was closed.
//                 An employee who joins a group by invitation is reported to Saldi (addendum K3).
// 20261119 CL/ASR The MySQL/MariaDB notice asks partner_panel_supported() (partnerPanelSchema.php), as operator_panel_supported() is gone with #785's MySQL/MariaDB support.
// 20261203 CL/ASR Fixes from CodeRabbit's review of #960.
//                 An employee invitation is claimed, its login and membership created and the invitation accepted in one transaction, so an error rolls all of it back.
//                 A customer invitation gives its claim back only when this request made it, and the customer login is written in one transaction in the customer database.
//                 A login that replaces a customer user does not keep the former user's second factor or phone number.
//                 The expiry write changes only an invitation or request that is still open and past its date, and seats are counted without auditor rows.
//                 The access approval form carries the terms it showed, and an approval is refused when they have changed.
// 20261203 CL/ASR The access decision's result is handled again: a comment had ended the line before it (CodeRabbit's second round on #960).
// 20261205 ASR A login whose insert returned no id is reported as an error and the invitation is given back, for employees and customer users alike (review #960).
// 20261205 ASR Includes use __DIR__ and request lookups use ifset() (doc/ai/convention_include_paths.md, convention_ifset.md).
// 20261205 ASR CodeRabbit's review of 4b583650 on #960: a customer invitation for a closed account is refused, a replacing login also clears the former user's temporary code, and the access page shows and submits one snapshot of the terms.
include(__DIR__."/../includes/connect.php");
if (!function_exists('db_select')) include(__DIR__."/../includes/db_query.php");
include(__DIR__."/../includes/std_func.php");
include(__DIR__."/../includes/partnerScope.php");
include(__DIR__."/../includes/partnerPanel.php");
$brugernavn = 'gæst';
$sprog_id = 1;
bp_tables_ensure();
if (!bp_ready()) {
	print "<!DOCTYPE html><html><head><meta charset=\"utf-8\"><title>Saldi</title></head><body style=\"font-family:system-ui,sans-serif;max-width:560px;margin:80px auto\">".(partner_panel_supported() ? "<h1 style=\"font-size:20px\">Saldi er lige blevet opdateret</h1><p>Prøv linket igen om et øjeblik.</p>" : "<h1 style=\"font-size:20px\">Linket kan ikke bruges her</h1><p>Bogholderpanelet findes ikke på denne Saldi-installation. Kontakt den, der sendte dig linket.</p>")."</body></html>";
	exit;
} # 20261029 CL/ASR tables not created yet; 20261109 CL/ASR never on a MySQL/MariaDB master (partner_panel_ready())
$t = preg_replace('/[^a-f0-9]/', '', (string)ifset($_REQUEST, 't', ''));
$kind = '';
$row = null;
if (strlen($t) == 48) {
	if ($row = db_fetch_array(db_select("select i.*, p.name as pname, r.regnskab, r.db as rdb from partner_invites i join partners p on p.id = i.partner_id left join regnskab r on r.id = i.regnskab_id where i.token = '$t'", __FILE__ . " linje " . __LINE__))) $kind = 'invite';
	elseif ($row = db_fetch_array(db_select("select a.*, p.name as pname, p.cvr as pcvr, p.kind as pkind, r.regnskab from partner_access_requests a join partners p on p.id = a.partner_id join regnskab r on r.id = a.regnskab_id where a.token = '$t'", __FILE__ . " linje " . __LINE__))) $kind = 'access';
	elseif ($row = db_fetch_array(db_select("select q.*, p.name as pname, r.regnskab from partner_requests q join partners p on p.id = q.partner_id join regnskab r on r.id = q.regnskab_id where q.token = '$t'", __FILE__ . " linje " . __LINE__))) $kind = 'request';
}
$msg = '';
$done = '';
if ($kind == 'invite' && $row['status'] == 'sent' && $row['expires_at'] < date('Y-m-d')) {
	db_modify("update partner_invites set status = 'expired' where id = '".(int)$row['id']."' and status = 'sent' and expires_at < current_date", __FILE__ . " linje " . __LINE__);
	$row['status'] = 'expired';
} # 20261203 CL/ASR only a still-expired invitation, never one the firm has just resent (review #960)
if ($kind == 'access' && $row['status'] == 'open' && $row['expires_at'] < date('Y-m-d')) {
	db_modify("update partner_access_requests set status = 'expired', decided_at = now() where id = '".(int)$row['id']."' and status = 'open' and expires_at < current_date", __FILE__ . " linje " . __LINE__);
	$row['status'] = 'expired';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $row) {
	if ($kind == 'invite' && $row['status'] == 'sent') {
		$un = trim((string)ifset($_POST, 'brugernavn', ''));
		$pw = (string)ifset($_POST, 'kode', '');
		$pw2 = (string)ifset($_POST, 'kode2', '');
		$claimed = false;
		$busy = 'Invitationen bliver allerede brugt. Prøv igen om et øjeblik.';
		if ($un === '' || is_input_too_long($un)) $msg = 'Skriv et brugernavn (højst 80 tegn).';
		elseif (!bp_login_name_ok($un)) $msg = bp_login_name_msg();
		elseif (strlen($pw) < 8) $msg = 'Adgangskoden skal være mindst 8 tegn.';
		elseif ($pw !== $pw2) $msg = 'De to adgangskoder er ikke ens.';
		elseif ($row['kind'] == 'employee') {
			# 20261203 CL/ASR the claim, the login, the membership and the accepted invitation commit together, so an error rolls all of it back: no half-made login, and the invitation stays open (review #960)
			transaktion('begin');
			if (!db_fetch_array(db_select("update partner_invites set status = 'accepting' where id = '".(int)$row['id']."' and status = 'sent' returning id", __FILE__ . " linje " . __LINE__))) $msg = $busy; # a second acceptance waits for the first one's commit and then finds nothing to claim
			elseif (!partner_login_free($un)) $msg = 'Brugernavnet er optaget – vælg et andet.';
			elseif ($ge = bp_invite_sender_error($row)) $msg = $ge; # 20261109 CL/ASR the sender must still be allowed to give this access
			else {
				$r = db_fetch_array(db_select("insert into brugere (brugernavn, rettigheder, status, email) values ('".db_escape_string($un)."', ',,,', true, '".db_escape_string($row['email'])."') returning id", __FILE__ . " linje " . __LINE__));
				$bid = $r ? (int)$r['id'] : 0;
				if (!$bid) $msg = 'Dit login kunne ikke oprettes. Prøv igen, eller kontakt den, der inviterede dig.'; # 20261205 ASR the insert is checked (review #960)
				else {
					db_modify("update brugere set kode = '".db_escape_string(saldikrypt($bid, $pw))."' where id = '$bid'", __FILE__ . " linje " . __LINE__);
					list($scope, $scopeIds) = bp_invite_scope($row['scope']);
					$irights = trim((string)$row['rights']) === '' ? '-' : (string)$row['rights']; # 20261109 CL/ASR no rights ticked stays no rights
					db_modify("insert into partner_users (bruger_id, partner_id, partner_role, rights, scope, name) values ('$bid', '".(int)$row['partner_id']."', '".($row['partner_role'] == 'owner' ? 'owner' : 'employee')."', '".db_escape_string($irights)."', '$scope', '".db_escape_string((string)$row['name'])."')", __FILE__ . " linje " . __LINE__);
					if ($scope == 'selected') {
						foreach ($scopeIds as $rid) db_modify("insert into partner_user_access (bruger_id, regnskab_id) values ('$bid', '$rid')", __FILE__ . " linje " . __LINE__);
					}
					db_modify("update partner_invites set status = 'accepted', accepted_at = now(), result_user_id = '$bid' where id = '".(int)$row['id']."'", __FILE__ . " linje " . __LINE__);
					partner_log('partner.invite_accepted', null, (int)$row['partner_id'], "medarbejder $un (".$row['email'].")");
					partner_log('partner.employee_added', null, (int)$row['partner_id'], "$un (".($row['partner_role'] == 'owner' ? 'owner' : 'employee')."; ".$irights."; ".($scope == 'selected' ? 'udvalgte' : 'alle').") via invitation");
					$done = "<h1>Dit login er oprettet</h1><p>Du er nu medarbejder hos <b>".bp_h($row['pname'])."</b> i Saldi. Log ind med brugernavnet <b>".bp_h($un)."</b> og din adgangskode.</p><p><a class=\"vr-btn vr-primary\" href=\"../index/index.php?regnskab=".rawurlencode($sqdb)."\">Gå til login</a></p>";
				}
			}
			transaktion($msg ? 'rollback' : 'commit');
			if (!$msg) bp_group_notify((int)$row['partner_id'], 'Ny medarbejder', $un.' (via invitation)'); # mail only after the commit
		} elseif (!($claimed = (bool)db_fetch_array(db_select("update partner_invites set status = 'accepting' where id = '".(int)$row['id']."' and status = 'sent' returning id", __FILE__ . " linje " . __LINE__)))) $msg = $busy; # one acceptance per invitation, also on a double click
		else { # customer user in the customer account
			$lk = db_fetch_array(db_select("select access from regnskab_partners where regnskab_id = '".(int)$row['regnskab_id']."' and partner_id = '".(int)$row['partner_id']."' and until is null", __FILE__ . " linje " . __LINE__));
			$regRow = db_fetch_array(db_select("select * from regnskab where id = '".(int)$row['regnskab_id']."'", __FILE__ . " linje " . __LINE__));
			$maxU = $regRow ? bp_ledger_max_users($regRow) : null;
			if (!$lk || $lk['access'] == 'readonly') $msg = $row['pname'].' har ikke længere adgang til at oprette brugere i regnskabet. Kontakt din bogholder.';
			elseif (($regRow['lukket'] ?? '') == 'on') $msg = 'Regnskabet er lukket, så der kan ikke oprettes brugere i det. Kontakt din bogholder.'; # 20261205 ASR (CodeRabbit on #960)
			elseif ($ge = bp_invite_sender_error($row)) $msg = $ge; # 20261109 CL/ASR the sender must still be active in the firm and see the customer (review #960)
			elseif (!bp_tenant_connect($row['rdb'])) $msg = 'Regnskabet kunne ikke åbnes. Kontakt din bogholder.';
			else {
				$ex = db_fetch_array(db_select("select id from brugere where brugernavn = '".db_escape_string($un)."'", __FILE__ . " linje " . __LINE__));
				$rep = (int)$row['replaces_user_id'];
				$old = $rep ? db_fetch_array(db_select("select brugernavn from brugere where id = '$rep'", __FILE__ . " linje " . __LINE__)) : null;
				if ($ex && (int)$ex['id'] != $rep) {
					include(__DIR__."/../includes/connect.php");
					$msg = 'Brugernavnet findes allerede i regnskabet – vælg et andet.';
				} elseif (!$old && $maxU !== null && bp_ledger_seats_used() >= $maxU) {
					include(__DIR__."/../includes/connect.php");
					$msg = 'Regnskabet har ikke plads til flere brugere. Kontakt din bogholder.';
				} else {
					$rights = str_repeat('1', 21); # Saldi has no read-only rights level
					transaktion('begin'); # 20261203 CL/ASR the login and its password in one transaction in the customer database (review #960)
					if ($old) { # reuse the seat: the replaced/placeholder user becomes this user
						# 20261203 CL/ASR the former user's second factor and phone number do not carry over: the code would go to their phone (review #960)
						$uc = array();
						$q = db_select("select column_name from information_schema.columns where table_schema = current_schema() and table_name = 'brugere' and column_name in ('twofactor', 'tlf', 'tmp_kode')", __FILE__ . " linje " . __LINE__);
						while ($c = db_fetch_array($q)) $uc[] = $c['column_name'];
						db_modify("update brugere set brugernavn = '".db_escape_string($un)."', kode = '".db_escape_string(saldikrypt($rep, $pw))."', rettigheder = '$rights', email = '".db_escape_string($row['email'])."'".(in_array('twofactor', $uc) ? ", twofactor = false" : "").(in_array('tlf', $uc) ? ", tlf = ''" : "").(in_array('tmp_kode', $uc) ? ", tmp_kode = ''" : "")." where id = '$rep'", __FILE__ . " linje " . __LINE__);
						$nid = $rep;
					} else {
						$ry = db_fetch_array(db_select("select max(kodenr) as k from grupper where art = 'RA'", __FILE__ . " linje " . __LINE__));
						$aar = ($ry && $ry['k']) ? (int)$ry['k'] : 1;
						$r = db_fetch_array(db_select("insert into brugere (brugernavn, kode, rettigheder, regnskabsaar, email) values ('".db_escape_string($un)."', '', '$rights', '$aar', '".db_escape_string($row['email'])."') returning id", __FILE__ . " linje " . __LINE__));
						$nid = $r ? (int)$r['id'] : 0;
						if ($nid) db_modify("update brugere set kode = '".db_escape_string(saldikrypt($nid, $pw))."' where id = '$nid'", __FILE__ . " linje " . __LINE__);
					}
					transaktion($nid ? 'commit' : 'rollback');
					include(__DIR__."/../includes/connect.php");
					if (!$nid) $msg = 'Dit login kunne ikke oprettes. Prøv igen, eller kontakt din bogholder.'; # 20261205 ASR the insert is checked, so a failure gives the invitation back instead of reporting a login (review #960)
					else {
						if ($old) db_modify("delete from online where db = '".db_escape_string($row['rdb'])."' and brugernavn = '".db_escape_string($old['brugernavn'])."'", __FILE__ . " linje " . __LINE__); # the replaced login is signed out
						db_modify("update partner_invites set status = 'accepted', accepted_at = now(), result_user_id = '$nid' where id = '".(int)$row['id']."'", __FILE__ . " linje " . __LINE__);
						partner_log('partner.invite_accepted', (int)$row['regnskab_id'], (int)$row['partner_id'], "kundebruger $un (".$row['email'].")");
						partner_log($old ? 'ledger.user_replaced' : 'ledger.user_created', (int)$row['regnskab_id'], (int)$row['partner_id'], "$un (alle rettigheder)".($old ? " – overtog bruger $rep" : '').' via invitation');
						$done = "<h1>Dit login er oprettet</h1><p>Du kan nu logge ind i regnskabet <b>".bp_h($row['regnskab'])."</b> med brugernavnet <b>".bp_h($un)."</b> og din adgangskode.</p><p><a class=\"vr-btn vr-primary\" href=\"../index/index.php?regnskab=".rawurlencode($row['regnskab'])."\">Gå til login</a></p>";
					}
				}
			}
		}
		if ($msg && $claimed) db_modify("update partner_invites set status = 'sent' where id = '".(int)$row['id']."' and status = 'accepting'", __FILE__ . " linje " . __LINE__); # give the invitation back after an error, only when this request claimed it (20261203 CL/ASR, review #960)
	} elseif ($kind == 'access' && $row['status'] == 'open' && isset($_POST['decision'])) {
		$by = ($row['sent_to'] == bp_saldi_mail()) ? 'Saldi (link)' : 'kunde (link)';
		$err = bp_access_request_decide($t, $_POST['decision'] == 'accept', $by, (string)ifset($_POST, 'terms', ''));
		if ($err) $msg = $err;
		else $row['status'] = $_POST['decision'] == 'accept' ? 'approved' : 'rejected'; # 20261203 CL/ASR with the terms the page showed (review #960)
	} elseif ($kind == 'request' && $row['status'] == 'open' && isset($_POST['decision'])) {
		$err = bp_request_decide($t, $_POST['decision'] == 'accept', 'kunde (link)');
		if ($err) {
			$msg = $err;
			$st = db_fetch_array(db_select("select status from partner_requests where id = '".(int)$row['id']."'", __FILE__ . " linje " . __LINE__));
			if ($st) $row['status'] = $st['status'];
		} else $row['status'] = $_POST['decision'] == 'accept' ? 'approved' : 'rejected'; # 20261109 CL/ASR a proposal the firm can no longer stand behind is closed (review #960)
	}
}

print "<!DOCTYPE html><html lang=\"da\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width, initial-scale=1\"><meta name=\"robots\" content=\"noindex\"><title>Saldi</title><link rel=\"stylesheet\" href=\"../css/operator_panel.css?v=5.2.1\"><style>body{background:#eef3fb;margin:0;font:14px/1.5 Inter,\"Segoe UI\",system-ui,sans-serif;color:#0b1a3a}.gk{max-width:560px;margin:60px auto;padding:0 20px}.gk .vr-card{padding:26px 28px;--vr-user:#014294;--vr-user-text:#fff}.gk h1{font-size:22px;margin:0 0 6px}.gk p,.gk ul{color:#5b6b85;margin:0 0 14px}.gk ul{padding-left:20px}.gk li{margin:0 0 4px}.gk label{display:block;font-size:13px;color:#5b6b85;margin:0 0 12px}.gk .vr-inp{width:100%;box-sizing:border-box;margin-top:5px}.gk .err{color:#c2410c}</style></head><body><div class=\"gk\"><div style=\"font-weight:700;font-size:20px;margin-bottom:16px\">Saldi</div><div class=\"vr-card\">";
$f = fn($x) => bp_h($x);
if ($done) print $done;
elseif (!$row) print "<h1>Linket er ugyldigt</h1><p>Linket findes ikke eller er allerede brugt. Kontakt den, der sendte dig det.</p>";
elseif ($kind == 'invite') {
	if ($row['status'] == 'accepted') print "<h1>Invitationen er allerede brugt</h1><p>Login er oprettet. Brug login-siden, eller bed om en ny invitation, hvis du har glemt dit brugernavn.</p>";
	elseif ($row['status'] == 'revoked') print "<h1>Invitationen er tilbagekaldt</h1><p>".$f($row['pname'])." har trukket invitationen tilbage.</p>";
	elseif ($row['status'] == 'expired') print "<h1>Invitationen er udløbet</h1><p>Linket gjaldt til ".bp_date($row['expires_at']).". Bed ".$f($row['pname'])." om en ny.</p>";
	else {
		if ($row['kind'] == 'employee') print "<h1>Velkommen til ".$f($row['pname'])."</h1><p>Du er inviteret som ".($row['partner_role'] == 'owner' ? 'ejer' : 'medarbejder')." og får adgang til ".(bp_invite_scope($row['scope'])[0] == 'selected' ? count(bp_invite_scope($row['scope'])[1]).' udvalgte kunder' : 'alle firmaets kunder')." i Saldi. Vælg brugernavn og adgangskode.</p>";
		else print "<h1>Dit login til ".$f($row['regnskab'])."</h1><p>".$f($row['pname'])." har sat adgang op til dig i regnskabet. Vælg brugernavn og adgangskode.</p>";
		if ($row['message']) print "<p><i>".$f($row['message'])."</i></p>";
		print ($msg ? "<p class=\"err\">".$f($msg)."</p>" : "")."<form method=\"post\"><input type=\"hidden\" name=\"t\" value=\"".$f($t)."\"><label>Brugernavn<input class=\"vr-inp\" name=\"brugernavn\" maxlength=\"80\" value=\"".$f((string)ifset($_POST, 'brugernavn', ''))."\" required autofocus></label><label>Adgangskode (mindst 8 tegn)<input class=\"vr-inp\" type=\"password\" name=\"kode\" minlength=\"8\" required></label><label>Gentag adgangskode<input class=\"vr-inp\" type=\"password\" name=\"kode2\" minlength=\"8\" required></label><p style=\"font-size:12.5px\">Linket gælder til ".bp_date($row['expires_at']).".</p><button type=\"submit\" class=\"vr-btn vr-primary\">Opret login</button></form>";
	}
} elseif ($kind == 'access') {
	$grp = ($row['pkind'] == 'koncern'); # 20261109 CL/ASR a group's request says what approval does (review #960)
	if ($row['status'] == 'approved') {
		$lk = db_fetch_array(db_select("select access, payer from regnskab_partners where regnskab_id = '".(int)$row['regnskab_id']."' and partner_id = '".(int)$row['partner_id']."' and until is null", __FILE__ . " linje " . __LINE__));
		if ($grp && $lk && $lk['access'] == 'owner') print "<h1>Selskabet er tilknyttet koncernen</h1><p><b>".$f($row['pname'])."</b> ejer nu ".$f($row['regnskab'])." i Saldi og kan styre brugere og skifte pakke. ".($lk['payer'] == 'partner' ? "Regnskabet kommer på hovedselskabets samlede faktura fra næste periode, og Saldi flytter faktureringen. " : "Betalingen er ikke ændret. ")."Andre bogholderes adgang er ikke ændret.</p>";
		else print "<h1>Adgangen er givet</h1><p><b>".$f($row['pname'])."</b> kan nu arbejde i ".$f($row['regnskab']).". Adgangen kan altid fjernes igen af Saldi eller ".($grp ? "koncernen" : "bogholderen").".</p>";
	} elseif ($row['status'] == 'rejected') print "<h1>Anmodningen er afvist</h1><p>Der er ikke ændret noget for ".$f($row['regnskab']).".</p>";
	elseif ($row['status'] == 'expired') print "<h1>Anmodningen er udløbet</h1><p>Linket gjaldt til ".bp_date($row['expires_at']).". Bed bogholderen om en ny anmodning, hvis det stadig er aktuelt.</p>";
	elseif ($row['status'] == 'cancelled') print "<h1>Anmodningen er trukket tilbage</h1><p>".$f($row['pname'])." har annulleret anmodningen.</p>";
	else {
		$who = $f($row['pname']).($row['pcvr'] ? " (CVR ".$f($row['pcvr']).")" : "");
		$op = bp_other_payer((int)$row['regnskab_id'], (int)$row['partner_id']);
		$terms = ($grp && bp_group_takes_owner((int)$row['regnskab_id'], (int)$row['partner_id'])) ? ($op ? 'owner' : 'owner+payer') : 'access'; # 20261205 ASR one snapshot for the text and the hidden field (bp_access_terms()'s rule) (CodeRabbit on #960)
		if ($terms != 'access') print "<h1>".$f($row['pname'])." vil tilknytte ".$f($row['regnskab'])." til koncernen</h1><p>$who vil optage regnskabet som et selskab i koncernen. Giver I adgang, sker følgende:</p><ul><li>Koncernen bliver ejer af regnskabet i Saldi. Koncernens medarbejdere kan åbne og bogføre i regnskabet og styre brugere.</li>".($terms == 'owner' ? "<li>".$f($op['name'])." betaler i dag for regnskabet, og det ændres ikke.</li>" : "<li>Regnskabet kommer på hovedselskabets samlede faktura fra næste periode, og Saldi flytter faktureringen.</li>")."<li>Koncernen kan derefter skifte pakke uden at spørge jer.</li><li>Andre bogholderes adgang ændres ikke.</li></ul><p>".($op ? "Koncernen kan senere udskille selskabet fra koncernen igen." : "Koncernen kan senere lade selskabet betale selv eller udskille det fra koncernen igen.")."</p>"; # 20261109 CL/ASR another firm that pays keeps paying (bp_other_payer(), review #960)
		elseif ($grp) print "<h1>".$f($row['pname'])." vil tilknytte ".$f($row['regnskab'])." til koncernen</h1><p>$who vil gerne arbejde i jeres regnskab. Regnskabet har allerede en ejer i Saldi, så koncernen bliver ikke ejer: giver I adgang, kan koncernens medarbejdere åbne og bogføre i regnskabet. Jeres pakke, betaling og andre bogholderes adgang ændres ikke, og adgangen kan altid fjernes igen.</p>";
		else print "<h1>".$f($row['pname'])." beder om adgang til ".$f($row['regnskab'])."</h1><p>$who vil gerne arbejde i jeres regnskab. Giver I adgang, kan deres medarbejdere åbne og bogføre i regnskabet. Jeres pakke, betaling og andre bogholderes adgang ændres ikke, og adgangen kan altid fjernes igen.</p>";
		print ($row['message'] ? "<p><i>".$f($row['message'])."</i></p>" : "").($msg ? "<p class=\"err\">".$f($msg)."</p>" : "");
		print "<form method=\"post\" style=\"display:flex;gap:10px\"><input type=\"hidden\" name=\"t\" value=\"".$f($t)."\"><input type=\"hidden\" name=\"terms\" value=\"".$f($terms)."\"><button type=\"submit\" name=\"decision\" value=\"accept\" class=\"vr-btn vr-primary\">Giv adgang</button><button type=\"submit\" name=\"decision\" value=\"reject\" class=\"vr-btn\">Afvis</button></form>";
	}
} else { # payer request
	if ($row['status'] == 'approved') print "<h1>Tak – I overtager betalingen</h1><p>Saldi fakturerer jer direkte for ".$f($row['regnskab'])." fra næste periode. I hører fra Saldi med detaljerne.</p>";
	elseif ($row['status'] == 'rejected') print "<h1>Forslaget er afvist</h1><p>".$f($row['pname'])." betaler fortsat for ".$f($row['regnskab']).".</p>";
	elseif ($row['status'] == 'cancelled') print "<h1>Forslaget er trukket tilbage</h1><p>".($msg ? $f($msg) : $f($row['pname'])." har annulleret forslaget.")."</p>";
	else {
		print "<h1>".$f($row['pname'])." foreslår, at I selv betaler for ".$f($row['regnskab'])."</h1><p>I dag betaler ".$f($row['pname'])." for jeres Saldi-abonnement. Accepterer I, fakturerer Saldi jer direkte fra næste periode. Intet ændres, før I accepterer.</p>".($row['details'] ? "<p><i>".$f($row['details'])."</i></p>" : "").($msg ? "<p class=\"err\">".$f($msg)."</p>" : "");
		print "<form method=\"post\" style=\"display:flex;gap:10px\"><input type=\"hidden\" name=\"t\" value=\"".$f($t)."\"><button type=\"submit\" name=\"decision\" value=\"accept\" class=\"vr-btn vr-primary\">Accepter</button><button type=\"submit\" name=\"decision\" value=\"reject\" class=\"vr-btn\">Afvis</button></form>";
	}
}
print "</div><p style=\"font-size:12px;color:#8a97ad;margin-top:14px\">Saldi · Danosoft ApS</p></div></body></html>";
?>
