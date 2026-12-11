<?php
ob_start(); # for the redirect after an action (vr_prg)
@session_start();
$s_id=session_id();
// --- admin/bogholder_panel.php --- ver 5.1.1 --- 2026.12.11 ---
// LICENSE: GNU GPL v2 or later; see vis_regnskaber.php for the full notice. Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261012 CL/ASR New.
//                 Customers in the accountant panel (bogholderpanelet): the customer list (search on name, CVR and number; filters on responsible employee, plan, payer, status and attention; favourites) and the customer card (?regnskab_id=) with tabs Oversigt (company details, key figures, access), Brugere (the customer's users, invite/create/lock, the firm's employees apart), Funktioner (included features on/off within the plan, locked ones propose an upgrade), Abonnement (plan, payer, trial, cancellation, scheduled changes, propose upgrade with the consequences shown), Handlinger (end the firm's access, change payer, cancel, archive – each with its consequences) and Log.
//                 ?open=<id>[&goto=kassekladde|pulje] records the ledger as recently opened and enters it.
//                 Builds on the operator panel's includes (entitlements, proposals, billing payer) without changing them.
// 20261029 CL/ASR Group mode: the group changes a company's plan directly, chooses whether it is invoiced via the parent or pays itself, and detaches a company instead of ending a bookkeeper's access.
// 20261029 CL/ASR Review fixes: a read-only link opens nothing and changes nothing in the customer (Saldi has no read-only rights level), each action names its right, a proposal goes to the account's own e-mail, ending access revokes open customer invitations and signs the firm out of the account, no user name in inline script.
// 20261109 CL/ASR Review #960: a read-only link accepts only an allow-list of actions (responsible employee, withdrawing the firm's own request, ending the firm's access), so proposals, payer changes, cancellation and archiving are refused.
//                 The card hides those forms on a read-only link and says why.
//                 Switching features needs the right Change subscriptions as well as the firm's permission, and the Features tab says which one is missing.
//                 The Log tab uses the same rule as the firm log: no other firm's entries, and Saldi's or the customer's plan, proposal and account entries only while the firm had its own link.
//                 Withdrawing a request works only on the account the action is posted for, and ending the firm's access withdraws its open requests.
//                 A group switches the payer and detaches a company only where it owns the company, and neither a group nor a bookkeeper becomes payer while another firm pays.
//                 Inviting, creating and reopening customer users, who get all rights, also needs the right Work in accounts.
//                 Detaching a company from a group mails Saldi (addendum K3).
//                 The Abonnement tab lists only the firm's own open proposals and shows other firms' and Saldi's proposals as a count, without sender or recipient.
//                 A group cannot change payment through payer_partner or a payer request, and a bookkeeper takes over payment only through payer_partner, never through a bare request.
//                 Ending access withdraws only payer requests and marks the link as ended by the firm, so a cancellation or archiving stays open for Saldi, as the confirmation box and the note say.
//                 The payer filter in the customer list matches the Betaler column and has an option for another firm.
//                 The K3 mail goes to Saldi only when a group detaches a company it owns.
// 20261203 CL/ASR Review #960 (CodeRabbit): a group cannot change the payer in either direction while another firm pays, company details save only the fields that were changed, users cannot be created, invited or reopened in a closed account, and the Open links follow bp_can_open().
// 20261203 CL/ASR When the firm ends its own access, its users also leave the account in their adgang_til list (partner_revoke_legacy(), CodeRabbit's second round on #960).
// 20261203 CL/ASR Taking over payment and a group's payer switch go through bp_payer_locked(), so the check for another paying firm and the change happen under one account lock (CodeRabbit's fourth round on #960).
// 20261205 ASR Review #960 (sawaneh1, Zayn): the firm ends its access under the account lock and only while it does not pay, so a takeover at the same moment cannot leave a paying firm without access.
//              A feature switch changes only the firm's own override and is refused while one from Saldi is active, and a favourite needs access to the account.
// 20261205 ASR Includes use __DIR__ and request lookups use ifset() (doc/ai/convention_include_paths.md, convention_ifset.md).
// 20261205 ASR CodeRabbit's review of 4b583650 on #960: ending the firm's access also removes its users' access in the same transaction, so a request that stops halfway leaves no access behind.
//              The firm's feature switch is marked with the firm, so it stays the firm's own when the employee who made it leaves, and the upgrade preview's texts are converted to UTF-8 before json_encode().
// 20261211 CDX/NTR Resolve the accountant panel includes relative to this file.
// 20261211 CDX/NTR Replace feature overrides atomically and reuse the account user limit.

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
include(__DIR__ . '/inc_forslag.php');
include(__DIR__ . '/inc_abonnement.php'); # ent_live_usage_quick() for the group's downgrade guard
include(__DIR__ . '/bogholder_ui.php');
if ($db != $sqdb) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=../index/logud.php\">";
	exit;
}
$me = bp_require_partner();
ent_tables_ensure();
fs_tables_ensure();
$notes = vr_flash();
$pid = bp_pid();
$custWord = bp_cust_word();

// ---------- open a ledger from the panel (records "recently opened", then the normal entry) ----------
if ($open = (int)ifset($_GET, 'open', 0)) {
	if (!partner_can($open, 'open') || !bp_can('work')) {
		vr_prg(array(bp_t('Du har ikke adgang til at åbne regnskabet','You may not open the account')), 'bogholder_panel.php', 'warn');
		$_SERVER['REQUEST_METHOD'] = 'POST';
		vr_prg(array(bp_t('Du har ikke adgang til at åbne regnskabet','You may not open the account')), 'bogholder_panel.php', 'warn');
	}
	$ol = partner_link($open);
	if ($ol && $ol['access'] == 'readonly') {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		vr_prg(array(bp_t('Firmaet har kun læseadgang til regnskabet. Se oplysningerne her i panelet, eller bed kunden om fuld adgang.','The firm has read-only access to the account. See the details here in the panel, or ask the customer for full access.')), 'bogholder_panel.php?regnskab_id='.$open, 'warn');
	}
	bp_recent_add($open);
	bp_log('ledger.opened', $open, (string)ifset($_GET, 'goto', ''));
	$goto = in_array(ifset($_GET, 'goto', ''), array('kassekladde', 'pulje'), true) ? '&goto='.$_GET['goto'] : '';
	while (ob_get_level()) ob_end_clean();
	print "<meta http-equiv=\"refresh\" content=\"0;URL=aaben_regnskab.php?db_id=$open$goto\">";
	exit;
}

$rid = (int)ifset($_GET, 'regnskab_id', 0);
$tab = (string)ifset($_GET, 'tab', 'oversigt');

// ---------- actions (list and card) ----------
if (isset($_POST['bp_action'])) {
	$a = $_POST['bp_action'];
	$arid = (int)ifset($_POST, 'regnskab_id', $rid);
	if ($a == 'fav') {
		$on = bp_fav_toggle($arid);
		$notes[] = $on === null ? bp_t('Regnskabet er ikke tilknyttet','The account is not linked') : ($on ? bp_t('Tilføjet til favoritter','Added to favourites') : bp_t('Fjernet fra favoritter','Removed from favourites'));
	} elseif (!$arid || !partner_can($arid, 'open')) $notes[] = bp_t('Regnskabet er ikke tilknyttet','The account is not linked');
	else {
		$reg = db_fetch_array(db_select("select * from regnskab where id = '$arid'", __FILE__ . " linje " . __LINE__));
		$alink = partner_link($arid);
		if ($alink && $alink['access'] == 'readonly' && !in_array($a, array('responsible', 'request_cancel', 'unlink'), true)) $notes[] = bp_t('Firmaet har kun læseadgang til regnskabet','The firm has read-only access to the account'); # 20261109 CL/ASR allow-list: on a read-only link only the firm's own matters (responsible employee, withdrawing its own request, ending its access)
		elseif (bp_is_group() && ($a == 'payer_partner' || ($a == 'request' && in_array((string)ifset($_POST, 'kind', ''), array('payer_to_partner', 'payer_to_customer'), true)))) $notes[] = bp_t('En koncern kan ikke skifte betaling herfra. Brug selskabets Handlinger › Betaling, som kun findes for selskaber, koncernen ejer.','A group cannot change payment from here. Use the company\'s Actions › Payment, which is only offered for companies the group owns.'); # 20261109 CL/ASR a group switches payment only through group_payer, which needs owner access (review #960)
		elseif ($a == 'request' && (string)ifset($_POST, 'kind', '') == 'payer_to_partner') $notes[] = bp_t('Betalingen kan ikke overtages via en anmodning. Brug Overtag betalingen under Handlinger › Betaling.','Payment cannot be taken over through a request. Use Take over payment under Actions › Payment.'); # 20261109 CL/ASR taking over payment goes through payer_partner, which refuses while another firm pays (review #960)
		elseif ($a == 'responsible' && !bp_can('users')) $notes[] = bp_t('Handlingen kræver retten Administrere brugere','The action requires the right Manage users');
		elseif ($a == 'company' && !bp_can('work')) $notes[] = bp_t('Handlingen kræver retten Arbejde i regnskaber','The action requires the right Work in accounts');
		elseif ($a == 'responsible') {
			$e = bp_set_responsible($arid, (int)ifset($_POST, 'bruger_id', 0));
			$notes[] = $e ?: bp_t('Ansvarlig medarbejder gemt','Responsible employee saved');
		} elseif ($a == 'company') {
			$f = array();
			foreach (array('firmanavn','cvrnr','addr1','postnr','bynavn','kontakt','tlf','email') as $k) {
				$v = (string)ifset($_POST, $k, '');
				if (!isset($_POST['orig_'.$k]) || (string)$_POST['orig_'.$k] !== $v) $f[$k] = $v;
			}
			$e = $f ? bp_ledger_company_save($reg, $f) : '';
			$notes[] = $e ?: ($f ? bp_t('Virksomhedsoplysninger gemt','Company details saved') : bp_t('Intet er ændret','Nothing changed'));
		} # 20261203 CL/ASR only the fields the accountant changed, so a value the customer changed meanwhile is not written back from the cache (review #960)
		elseif (in_array($a, array('user_create', 'user_invite', 'user_unlock'), true) && ($reg['lukket'] ?? '') == 'on') $notes[] = bp_t('Regnskabet er lukket, så der kan ikke oprettes, inviteres eller genåbnes brugere i det.','The account is closed, so users cannot be created, invited or reopened in it.'); # 20261203 CL/ASR (review #960)
		elseif (in_array($a, array('user_create', 'user_invite', 'user_unlock'), true) && bp_can('users') && !bp_can('work')) $notes[] = bp_t('Kundebrugere med alle rettigheder kræver også rettigheden Arbejde i regnskaber','Customer users with all rights also require the right Work in accounts'); # 20261109 CL/ASR a customer login gives the books, so Manage users alone cannot create, invite or reopen one (review #960)
		elseif ($a == 'user_create' && bp_can('users')) {
			list($nid, $e) = bp_ledger_user_create($reg, ifset($_POST, 'brugernavn', ''), (string)ifset($_POST, 'kode', ''), ifset($_POST, 'email', ''), ifset($_POST, 'tlf', ''), 'all');
			$notes[] = $e ?: bp_t('Brugeren er oprettet i regnskabet','The user was created in the account');
		} elseif ($a == 'user_invite' && bp_can('users')) {
			list($iid, $e) = bp_invite_create('customer_user', $arid, ifset($_POST, 'name', ''), ifset($_POST, 'email', ''), array('role' => 'all', 'message' => ifset($_POST, 'message', ''), 'replaces' => (int)ifset($_POST, 'replaces', 0)));
			$notes[] = $e ?: bp_t('Invitationen er sendt til','Invitation sent to').' '.trim((string)ifset($_POST, 'email', ''));
		} elseif (($a == 'user_lock' || $a == 'user_unlock') && bp_can('users')) {
			$e = bp_ledger_user_set($reg, (int)ifset($_POST, 'user_id', 0), $a == 'user_lock' ? 'lock' : 'unlock');
			$notes[] = $e ?: ($a == 'user_lock' ? bp_t('Brugeren er lukket','The user is locked') : bp_t('Brugeren er genåbnet med alle rettigheder','The user is reopened with all rights'));
		} elseif ($a == 'feature' && bp_can('features')) {
			$fk = trim((string)ifset($_POST, 'feature_key', ''));
			$to = ifset($_POST, 'to', 'off') == 'on' ? 'on' : 'off';
			$ent0 = ent_resolve($arid);
			$cat0 = ent_catalog();
			if (!$ent0['plan'] || !isset($cat0['feature_names'][$fk]) || $fk == 'finans.core') $notes[] = bp_t('Funktionen kan ikke ændres','The feature cannot be changed');
			elseif (!in_array($cat0['features'][$ent0['plan']['plan_key']][$fk] ?? 'none', array('included','basic'))) $notes[] = bp_t('Funktionen er ikke med i pakken – foreslå en opgradering i stedet','The feature is not in the plan – propose an upgrade instead');
			else {
				# 20261205 ASR the firm changes only its own switch: an override Saldi (or another firm) set stays, and the switch is refused while it is active (review #960)
				$ovw = "regnskab_id = '$arid' and kind = 'feature' and key = '".db_escape_string($fk)."' and (expires_at is null or expires_at >= current_date)";
				$own = "(created_by like '% · bp:".(int)$pid."' or created_by in (select b.brugernavn from brugere b join partner_users pu on pu.bruger_id = b.id where pu.partner_id = '".(int)$pid."'))"; # 20261205 ASR marked with the firm, so the switch stays the firm's own after the employee leaves (CodeRabbit on #960)
				transaktion('begin');
				try {
					$e = db_with_exceptions(function () use ($arid, $fk, $to, $ovw, $own, $pid) {
						db_fetch_array(db_select("select id from regnskab where id = '$arid' for update", __FILE__ . " linje " . __LINE__));
						if (db_fetch_array(db_select("select 1 from regnskab_overrides where $ovw and not ($own)", __FILE__ . " linje " . __LINE__))) {
							return bp_t('Saldi har en særlig aftale om funktionen for kunden, så den kan ikke ændres herfra. Kontakt Saldi.','Saldi has a separate arrangement for this feature for the customer, so it cannot be changed from here. Contact Saldi.');
						}
						db_modify("update regnskab_overrides set expires_at = current_date - 1 where $ovw and $own", __FILE__ . " linje " . __LINE__);
						if ($to == 'off') {
							return ent_add_override(
								$arid,
								'feature',
								$fk,
								'off',
								bp_t('Slået fra af','Switched off by').' '.bp_display_name().' ('.bp_partner()['name'].')',
								date('Y-m-d', strtotime('+10 years')),
								' · bp:'.(int)$pid
							);
						}
						ent_log('entitlement.override_expired', $arid, "feature $fk – slået til igen af ".bp_display_name());
						return '';
					});
				} catch (RuntimeException $error) {
					$e = bp_t('Funktionen kunne ikke ændres','The feature could not be changed');
				}
				transaktion($e ? 'rollback' : 'commit');
				$notes[] = $e ?: ($to == 'off' ? bp_t('Funktionen er slået fra for kunden','The feature is switched off for the customer') : bp_t('Funktionen er slået til igen','The feature is switched on again'));
			}
		} elseif ($a == 'propose' && bp_can('subscription')) {
			$key = (string)ifset($_POST, 'plan_key', '');
			$to = filter_var(trim((string)$reg['email']), FILTER_VALIDATE_EMAIL) ? trim((string)$reg['email']) : '';
			$reason = trim((string)ifset($_POST, 'reason', ''));
			$e = fs_create($arid, 'plan', $key, $reason, $to, $pid);
			$notes[] = $e ?: ($to ? bp_t('Forslaget er sendt til','The proposal was sent to').' '.$to : bp_t('Forslaget er oprettet – Saldi afgør det, da kunden ingen e-mail har','Proposal created – Saldi decides, as the customer has no e-mail'));
		} elseif ($a == 'request' && bp_can('subscription')) {
			$e = bp_request_create($arid, (string)ifset($_POST, 'kind', ''), trim((string)ifset($_POST, 'details', '')), trim((string)ifset($_POST, 'effective_from', '')));
			$notes[] = $e ?: bp_t('Anmodningen er sendt','The request was sent');
		} elseif ($a == 'request_cancel' && bp_can('subscription')) {
			$e = bp_request_cancel((int)ifset($_POST, 'request_id', 0), $arid);
			$notes[] = $e ?: bp_t('Anmodningen er annulleret','The request was cancelled');
		} elseif ($a == 'group_plan' && bp_is_group()) {
			$e = bp_group_set_plan($reg, (string)ifset($_POST, 'plan_key', ''), trim((string)ifset($_POST, 'effective_from', '')), (string)ifset($_POST, 'reason', ''), isset($_POST['force']));
			$ef = trim((string)ifset($_POST, 'effective_from', ''));
			$notes[] = $e ?: (($ef && $ef > date('Y-m-d')) ? bp_t('Pakkeskiftet er planlagt','The plan change is scheduled') : bp_t('Pakken er skiftet','The plan was changed'));
		} elseif ($a == 'group_payer' && bp_is_group() && bp_can('subscription') && (!$alink || $alink['access'] != 'owner')) $notes[] = bp_t('Koncernen ejer ikke selskabet','The group does not own the company'); # 20261109 CL/ASR as for the plan: only on a company the group owns (review #960)
		elseif ($a == 'group_payer' && bp_is_group() && bp_can('subscription') && bp_other_payer($arid, $pid)) $notes[] = bp_t('Et andet firma betaler i dag for regnskabet, så betalingen kan ikke ændres herfra. Kontakt Saldi.','Another firm pays for the account today, so payment cannot be changed from here. Contact Saldi.'); # 20261203 CL/ASR in both directions: the company paying itself would also override the other firm (review #960)
		elseif ($a == 'group_payer' && bp_is_group() && bp_can('subscription')) {
			$to = ifset($_POST, 'to', '') == 'partner' ? 'partner' : 'customer';
			$why = trim((string)ifset($_POST, 'details', ''));
			if ($e = bp_payer_locked($arid, $pid, $to, bp_display_name().($why ? ": $why" : ''))) $notes[] = $e;
			else {
				bp_mail(bp_saldi_mail(), '[Koncernpanel] Betaler ændret: '.$reg['regnskab'], bp_mail_wrap('Betaler ændret i koncern', array(bp_h(bp_partner()['name']).': '.bp_h($reg['regnskab']).' (id '.$arid.') '.($to == 'partner' ? 'faktureres nu via hovedselskabet' : 'betaler nu selv').'. '.bp_h($why).' Opdatér faktureringen.')));
				$notes[] = $to == 'partner' ? bp_t('Selskabet faktureres nu via hovedselskabet. Saldi er orienteret.','The company is now invoiced via the parent. Saldi has been told.') : bp_t('Selskabet betaler nu selv. Saldi er orienteret.','The company now pays itself. Saldi has been told.');
			}
		} # 20261203 CL/ASR under the account lock (bp_payer_locked())
		elseif ($a == 'payer_partner' && bp_can('subscription') && bp_other_payer($arid, $pid)) $notes[] = bp_t('Et andet firma betaler i dag for regnskabet, så betalingen kan ikke overtages herfra. Kontakt Saldi.','Another firm pays for the account today, so payment cannot be taken over from here. Contact Saldi.'); # 20261109 CL/ASR never a second payer (review #960)
		elseif ($a == 'payer_partner' && bp_can('subscription')) {
			$det = trim((string)ifset($_POST, 'details', ''));
			$e = bp_payer_locked($arid, $pid, 'partner', bp_display_name(), fn() => bp_request_create($arid, 'payer_to_partner', $det));
			$notes[] = $e ?: bp_t('Firmaet er registreret som betaler – Saldi flytter faktureringen','The firm is registered as payer – Saldi moves the invoicing');
		} elseif ($a == 'unlink' && (bp_is_owner() || bp_can('subscription'))) {
			# 20261205 ASR under the account lock every payer change takes: the link is read again there and ended only while the firm does not pay, so a takeover at the same moment never leaves a paying firm without access (review #960)
			$reason = trim((string)ifset($_POST, 'reason', ''));
			transaktion('begin');
			db_fetch_array(db_select("select id from regnskab where id = '$arid' for update", __FILE__ . " linje " . __LINE__));
			$l = partner_link($arid);
			$ended = ($l && $l['payer'] != 'partner') ? db_fetch_array(db_select("update regnskab_partners set until = now(), note = concat(coalesce(note,''), '".db_escape_string(bp_self_end_mark().$reason)."') where id = '".(int)$l['id']."' and until is null and coalesce(payer, '') <> 'partner' returning id", __FILE__ . " linje " . __LINE__)) : null;
			if ($ended) {
				db_modify("delete from partner_user_access where regnskab_id = '$arid' and bruger_id in (select bruger_id from partner_users where partner_id = '$pid')", __FILE__ . " linje " . __LINE__);
				partner_revoke_legacy($pid, array($arid)); /* 20261203 CL/ASR and the classic adgang_til list (review #960) */
				db_modify("delete from partner_favorites where regnskab_id = '$arid' and bruger_id in (select bruger_id from partner_users where partner_id = '$pid')", __FILE__ . " linje " . __LINE__);
				db_modify("update partner_invites set status = 'revoked' where partner_id = '$pid' and regnskab_id = '$arid' and status in ('sent', 'expired')", __FILE__ . " linje " . __LINE__);
				bp_end_partner_sessions($reg['db'], $pid);
			} # 20261205 ASR in the same transaction as the end of the link (CodeRabbit on #960)
			transaktion($ended ? 'commit' : 'rollback');
			if (!$l) $notes[] = bp_t('Ingen adgang at afslutte','No access to end');
			elseif (!$ended) $notes[] = bp_is_group() ? bp_t('Selskabet faktureres via hovedselskabet. Lad selskabet betale selv først.','The company is invoiced via the parent. Let it pay itself first.') : bp_t('Firmaet betaler for regnskabet. Skift betaler eller opsig abonnementet først.','The firm pays for the account. Change payer or cancel the subscription first.');
			else {
				$keep = array();
				foreach (bp_requests($arid, 'open') as $oq) {
					if (in_array($oq['kind'], array('payer_to_partner', 'payer_to_customer'), true)) bp_request_cancel((int)$oq['id'], $arid);
					else $keep[] = '"'.bp_request_label($oq['kind']).'"';
				} # 20261109 CL/ASR only payer requests end with the firm's access, and Saldi is told; a cancellation or archiving concerns the customer's account and stays open for Saldi (review #960)
				bp_log(bp_is_group() && $l['access'] == 'owner' ? 'partner.company_detached' : 'partner.link_removed', $arid, bp_partner()['name'].' – '.bp_t('afsluttet af','ended by').' '.bp_display_name().($reason ? ": $reason" : ''));
				if ($l['access'] == 'owner') bp_group_notify($pid, 'Selskab udskilt', $reg['regnskab'].' (id '.$arid.')'.($reason ? " – $reason" : '')); # 20261109 CL/ASR only a real detach: a group never invoiced a company it did not own (review #960)
				vr_prg(array_merge(array(bp_t('Firmaets adgang til','The firm\'s access to').' '.$reg['regnskab'].' '.bp_t('er afsluttet','has ended')), !$keep ? array() : array(count($keep) == 1 ? bp_t('Anmodningen','The request').' '.$keep[0].' '.bp_t('står stadig åben hos Saldi og bliver gennemført. Kontakt Saldi, hvis den ikke skal gennemføres alligevel.','is still open with Saldi and will be carried out. Contact Saldi if it should not be carried out after all.') : bp_t('Anmodningerne','The requests').' '.implode(' '.bp_t('og','and').' ', $keep).' '.bp_t('står stadig åbne hos Saldi og bliver gennemført. Kontakt Saldi, hvis de ikke skal gennemføres alligevel.','are still open with Saldi and will be carried out. Contact Saldi if they should not be carried out after all.'))), 'bogholder_panel.php');
			}
		} else $notes[] = bp_t('Handlingen kræver en rettighed, du ikke har','The action requires a right you do not hold');
	}
	vr_prg($notes);
}

// ====================================================================== CARD
if ($rid) {
	$c = bp_customer($rid);
	if (!$c || !partner_can($rid, 'open')) {
		bp_open(array(bp_crumb_root(), array(ucfirst($custWord), 'bogholder_panel.php'), bp_t('Regnskab','Account')), bp_t('Regnskabet findes ikke, eller I har ikke adgang','Account not found, or no access'), '');
		print "<p><a class=\"vr-btn\" href=\"bogholder_panel.php\">&larr; ".findtekst('30|Tilbage', $sprog_id)."</a></p>";
		bp_close();
		exit;
	}
	$one = array($rid => $c);
	bp_cache_refresh($one, false);
	$c = $one[$rid];
	$reg = db_fetch_array(db_select("select * from regnskab where id = '$rid'", __FILE__ . " linje " . __LINE__));
	$ent = ent_resolve($rid);
	$cat = ent_catalog();
	$link = $c['link'];
	$readonly = $link && $link['access'] == 'readonly';
	if (!in_array($tab, array('oversigt','brugere','funktioner','abonnement','handlinger','log'), true)) $tab = 'oversigt';
	$lead = bp_status_html($c).' · '.bp_plan_html($c).' · '.bp_t('Betaler','Payer').': '.bp_payer_html($c).($c['cvr'] ? ' · CVR '.bp_h($c['cvr']) : '').($c['responsible'] ? ' · '.bp_t('Ansvarlig','Responsible').': '.bp_h($c['responsible']) : '').($readonly ? ' · <span class="vr-pill">'.bp_t('kun læsning','read only').'</span>' : '');
	$acts = bp_star_html($c).(bp_can_open($c) ? "<a class=\"vr-btn vr-primary\" href=\"".bp_open_href($rid)."\" target=\"_blank\" rel=\"noopener\">".bp_t('Åbn regnskab','Open account')." &nearr;</a>" : '');
	bp_open(array(bp_crumb_root(), array(ucfirst($custWord), 'bogholder_panel.php'), $reg['regnskab']), $reg['regnskab'], $lead, $acts, $c['is_home'] ? bp_t('eget regnskab','own account') : '');
	vr_note($notes, vr_flash_kind());
	$tu = fn($t) => "bogholder_panel.php?regnskab_id=$rid&tab=$t";
	$nOpen = count(array_filter($c['requests'])) + count(array_filter($c['proposals'], fn($p) => $p['status'] == 'open'));
	vr_tabs(array('oversigt' => array(bp_t('Oversigt','Overview'), $tu('oversigt'), null), 'brugere' => array(bp_t('Brugere','Users'), $tu('brugere'), $c['cache'] && $c['cache']['users_active'] !== null ? (int)$c['cache']['users_active'] : null), 'funktioner' => array(bp_t('Funktioner','Features'), $tu('funktioner'), null), 'abonnement' => array(bp_t('Abonnement','Subscription'), $tu('abonnement'), null), 'handlinger' => array(bp_t('Handlinger','Actions'), $tu('handlinger'), $nOpen ?: null), 'log' => array(bp_t('Log','Log'), $tu('log'), null)), $tab);

	if ($tab == 'oversigt') {
		$cc = $c['cache'] ?: array();
		print "<section class=\"vr-sect\"><h2>".bp_t('Nøgletal','Key figures')." <small>".($cc && $cc['checked_at'] ? bp_t('læst','read').' '.vr_rel($cc['checked_at']).' '.bp_h(substr($cc['checked_at'], 11, 5)) : bp_t('ikke læst endnu','not read yet'))."</small></h2><div class=\"vr-card\"><div class=\"vr-stats bp-kpis\">";
		print "<div class=\"vr-stat\"><span>".bp_t('Åbne kladder','Open journals')."</span><b>".($cc ? (int)$cc['open_journals'] : '–')."</b><small>".($cc ? vr_num((int)$cc['journal_lines']).' '.bp_t('linjer','lines').(bp_can_open($c) && $c['open_journals'] ? ' · <a href="'.bp_open_href($rid, 'kassekladde').'" target="_blank" rel="noopener">'.bp_t('Åbn kassekladden','Open the journal').'</a>' : '') : '')."</small></div>";
		print "<div class=\"vr-stat\"><span>".bp_t('Bilag i puljen','Documents in the pool')."</span><b>".($cc ? (int)$cc['pool_docs'] : '–')."</b><small>".(bp_can_open($c) && $c['pool_docs'] ? '<a href="'.bp_open_href($rid, 'pulje').'" target="_blank" rel="noopener">'.bp_t('Behandl bilag','Process documents').'</a>' : bp_t('afventer behandling','awaiting processing'))."</small></div>";
		print "<div class=\"vr-stat\"><span>".bp_t('Posteringer 12 mdr.','Entries 12 m')."</span><b>".vr_num($reg['posteret'])."</b><small>".($ent['plan'] && $ent['limits']['included_postings'] !== null ? bp_t('af','of').' '.vr_num($ent['limits']['included_postings']).' '.bp_t('inkluderet','included') : bp_t('opdateres hver nat','updated nightly'))."</small></div>";
		print "<div class=\"vr-stat\"><span>".bp_t('Sidst aktiv','Last active')."</span><b style=\"font-size:18px\">".vr_rel($reg['sidst'])."</b><small>".($cc && $cc['users_active'] !== null ? (int)$cc['users_active'].' '.bp_t('brugere i regnskabet','users in the account') : '')."</small></div>";
		print "</div></div></section>";
		print "<div class=\"vr-grid2\" style=\"margin-top:22px\"><section class=\"vr-sect\"><h2>".bp_t('Virksomhedsoplysninger','Company details')." <small>".bp_t('fra regnskabets stamdata','from the account\'s master data')."</small></h2><div class=\"vr-card\">";
		if (!$readonly && !$c['closed']) {
			print "<form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"company\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\">".implode('', array_map(fn($k, $ck) => "<input type=\"hidden\" name=\"orig_$k\" value=\"".bp_h($cc[$ck] ?? '')."\">", array('firmanavn','cvrnr','addr1','postnr','bynavn','kontakt','tlf','email'), array('firma','cvr','addr1','postnr','bynavn','kontakt','tlf','email')))."<div class=\"bp-cols\"><label>".bp_t('Firmanavn','Company name')."<input class=\"vr-inp\" name=\"firmanavn\" value=\"".bp_h($cc['firma'] ?? '')."\" maxlength=\"60\"></label><label>CVR<input class=\"vr-inp\" name=\"cvrnr\" value=\"".bp_h($cc['cvr'] ?? '')."\" maxlength=\"20\"></label><label>".bp_t('Adresse','Address')."<input class=\"vr-inp\" name=\"addr1\" value=\"".bp_h($cc['addr1'] ?? '')."\" maxlength=\"60\"></label><label>".bp_t('Postnr. og by','Zip and city')."<span class=\"vr-inline\" style=\"flex-wrap:nowrap\"><input class=\"vr-inp\" name=\"postnr\" value=\"".bp_h($cc['postnr'] ?? '')."\" style=\"width:90px\" maxlength=\"10\"><input class=\"vr-inp\" name=\"bynavn\" value=\"".bp_h($cc['bynavn'] ?? '')."\" maxlength=\"60\"></span></label><label>".bp_t('Kontaktperson','Contact person')."<input class=\"vr-inp\" name=\"kontakt\" value=\"".bp_h($cc['kontakt'] ?? '')."\" maxlength=\"60\"></label><label>".bp_t('Telefon','Phone')."<input class=\"vr-inp\" name=\"tlf\" value=\"".bp_h($cc['tlf'] ?? '')."\" maxlength=\"20\"></label><label style=\"grid-column:1/-1\">E-mail<input class=\"vr-inp\" type=\"email\" name=\"email\" value=\"".bp_h($cc['email'] ?? '')."\" maxlength=\"60\"></label></div><div><button type=\"submit\" class=\"vr-btn\">".findtekst('3|Gem', $sprog_id)."</button> <span class=\"bp-note-inline\">".bp_t('Gemmes i kundens regnskab og logges.','Saved in the customer account and logged.')."</span></div></form>";
		}
		if ($readonly || $c['closed']) {
			print "<div class=\"vr-kv\">";
			foreach (array(array(bp_t('Firmanavn','Company name'), $cc['firma'] ?? ''), array('CVR', $cc['cvr'] ?? ''), array(bp_t('Adresse','Address'), trim(($cc['addr1'] ?? '').', '.($cc['postnr'] ?? '').' '.($cc['bynavn'] ?? ''), ', ')), array(bp_t('Kontakt','Contact'), $cc['kontakt'] ?? ''), array(bp_t('Telefon','Phone'), $cc['tlf'] ?? ''), array('E-mail', $cc['email'] ?? '')) as $kv) print "<div><span>$kv[0]</span><b>".($kv[1] !== '' ? bp_h($kv[1]) : '–')."</b></div>";
			print "</div>";
		}
		print "</div></section>";
		print "<section class=\"vr-sect\"><h2>".bp_t('Adgang og ansvar','Access and responsibility')."</h2><div class=\"vr-card\"><div class=\"vr-kv\">";
		print "<div><span>".bp_t('Firmaets adgang','The firm\'s access')."</span><b>".($link ? ($link['access'] == 'readonly' ? bp_t('Kun læsning','Read only') : bp_t('Fuld adgang','Full access')).' <span class="vr-mut2">· '.bp_t('siden','since').' '.bp_date($link['since']).'</span>' : ($c['is_home'] ? bp_t('Eget regnskab','Own account') : '–'))."</b></div>";
		print "<div><span>".bp_t('Regnskabets e-mail','Account e-mail')."</span><b>".($reg['email'] ? bp_h($reg['email']) : '<span class="vr-mut2">–</span>')."</b></div>";
		print "<div><span>".bp_t('Database','Database')."</span><b>".bp_h($reg['db']).' <span class="vr-mut2">· id '.$rid.'</span>'."</b></div></div>";
		if ($link) {
			print "<form method=\"post\" class=\"vr-inline\" style=\"padding:12px 20px;border-top:1px solid var(--grid)\"><input type=\"hidden\" name=\"bp_action\" value=\"responsible\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><b style=\"font-weight:500;min-width:150px\">".bp_t('Ansvarlig medarbejder','Responsible employee')."</b><select name=\"bruger_id\" class=\"vr-sel\"".(bp_is_owner() || bp_can('users') ? '' : ' disabled')."><option value=\"0\">".bp_t('– ingen –','– none –')."</option>";
			foreach (bp_employees() as $e) {
				if ($e['active']) print "<option value=\"".(int)$e['bruger_id']."\"".($c['responsible_id'] == (int)$e['bruger_id'] ? " selected" : "").">".bp_h($e['name'] ?: $e['brugernavn'])."</option>";
			}
			print "</select>".(bp_is_owner() || bp_can('users') ? "<button type=\"submit\" class=\"vr-btn vr-quiet\">".findtekst('3|Gem', $sprog_id)."</button>" : "")."</form>";
		}
		$emps = array_filter(bp_employees(), function($e) use ($rid) {
			return $e['active'] && ($e['scope'] != 'selected' || in_array($rid, bp_employee_scope((int)$e['bruger_id'])));
		});
		print "<div style=\"padding:10px 20px 14px;border-top:1px solid var(--grid)\"><b style=\"font-weight:600;font-size:13px\">".bp_t('Medarbejdere med adgang','Employees with access')." <small class=\"vr-mut2\">".count($emps)."</small></b><div class=\"bp-rights\" style=\"margin-top:8px\">";
		foreach ($emps as $e) print "<span>".bp_h($e['name'] ?: $e['brugernavn'])."</span>";
		if (!$emps) print "<span class=\"vr-mut2\">".bp_t('ingen','none')."</span>";
		print "</div><p class=\"bp-note-inline\" style=\"margin-top:8px\">".bp_t('Medarbejdere tæller ikke i kundens brugergrænse.','Employees do not count against the customer\'s user limit.')."</p></div>";
		print "</div></section></div>";

	} elseif ($tab == 'brugere') {
		$lu = bp_ledger_users($reg);
		$users = array_filter($lu['users'], fn($u) => !$u['revisor']);
		$revs = array_filter($lu['users'], fn($u) => $u['revisor']);
		$maxU = bp_ledger_max_users($reg);
		$schemeFinans = ($c['payer'] == 'partner' && ($c['plan_key'] == 'finans' || !$c['plan_key']));
		$lvl = array('all' => bp_t('Alle rettigheder','All rights'), 'readonly' => bp_t('Kun læsning','Read only'), 'limited' => bp_t('Begrænset','Limited'), 'locked' => bp_t('Lukket','Locked'));
		print "<section class=\"vr-sect\"><h2>".(bp_is_group() ? bp_t('Selskabets brugere','The company\'s users') : bp_t('Kundens brugere','Customer users'))." <small>".count($users).' '.bp_t('af','of').' '.($maxU === null ? bp_t('ubegrænset','unlimited') : $maxU).($schemeFinans && !bp_is_group() ? ' · '.bp_t('én kundebruger er med i bogholderbetalt Finans','one customer user is included in firm-paid Finans') : '')."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Brugernavn','Username')."</th><th>E-mail</th><th>".bp_t('Telefon','Phone')."</th><th>2FA</th><th>".bp_t('Rettigheder','Rights')."</th><th></th></tr></thead><tbody>";
		if (!$lu['ok']) print "<tr><td colspan=\"6\" class=\"vr-mut\" style=\"padding:20px\">".bp_t('Kunne ikke læse fra regnskabets database','Could not read the account database')."</td></tr>";
		foreach ($users as $u) {
			$uid = (int)$u['id'];
			print "<tr".($u['level'] == 'locked' ? " class=\"vr-closed\"" : "")."><td class=\"vr-nm\"><a>".bp_h($u['brugernavn'])."</a></td><td class=\"vr-mut\">".($u['email'] ? bp_h($u['email']) : '–')."</td><td class=\"vr-mut\">".($u['tlf'] ? bp_h($u['tlf']) : '–')."</td><td>".($u['twofactor'] ? '<span class="vr-st"><span class="vr-dot vr-ok"></span>'.bp_t('Ja','Yes').'</span>' : '<span class="vr-mut2">–</span>')."</td><td><span class=\"vr-st\"><span class=\"vr-dot ".($u['level'] == 'locked' ? 'vr-off' : ($u['level'] == 'all' ? 'vr-ok' : 'vr-warn'))."\"></span>".$lvl[$u['level']]."</span></td><td class=\"vr-r\" style=\"white-space:nowrap\">";
			if (bp_can('users') && !$readonly) {
				$uw = bp_can('work'); # 20261109 CL/ASR reopening and replacing give a login with all rights, so they also need Work in accounts; locking does not
				if ($u['level'] == 'locked') {
					if ($uw) print "<form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"bp_action\" value=\"user_unlock\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><input type=\"hidden\" name=\"user_id\" value=\"$uid\"><button type=\"submit\" class=\"vr-link\">".bp_t('Genåbn','Reopen')."</button></form>";
				} else print ($uw && !$c['closed'] ? "<a class=\"vr-link\" href=\"#\" data-uid=\"$uid\" data-note=\"".bp_h(bp_t('Udskifter','Replaces').' '.$u['brugernavn'])."\" onclick=\"document.getElementById('inv').scrollIntoView();document.getElementById('invRep').value=this.dataset.uid;document.getElementById('invRepNote').textContent=this.dataset.note;return false\">".bp_t('Udskift','Replace')."</a> · " : "")."<form method=\"post\" style=\"display:inline\" onsubmit=\"return confirm('".bp_t('Luk brugeren? Al adgang fjernes, men brugeren bevares og kan genåbnes.','Lock the user? All access is removed, but the user is kept and can be reopened.')."')\"><input type=\"hidden\" name=\"bp_action\" value=\"user_lock\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><input type=\"hidden\" name=\"user_id\" value=\"$uid\"><button type=\"submit\" class=\"vr-link\">".bp_t('Luk','Lock')."</button></form>";
			}
			print "</td></tr>";
		}
		if ($lu['ok'] && !$users) print "<tr><td colspan=\"6\" class=\"vr-mut\" style=\"padding:20px\">".bp_t('Kunden har ingen brugere endnu – invitér den første nedenfor.','The customer has no users yet – invite the first one below.')."</td></tr>";
		print "</tbody></table>";
		if (bp_can('users') && !bp_can('work') && !$readonly && !$c['closed']) print "<div class=\"vr-foot\"><span>".bp_t('At invitere, oprette og genåbne kundebrugere kræver også rettigheden Arbejde i regnskaber, da brugerne får alle rettigheder i regnskabet.','Inviting, creating and reopening customer users also requires the right Work in accounts, as the users get all rights in the account.')."</span></div>";
		if (bp_can('users') && bp_can('work') && !$readonly && !$c['closed']) {
			$full = ($maxU !== null && count($users) >= $maxU);
			print "<div class=\"vr-foot\" style=\"display:block\" id=\"inv\"><div class=\"vr-grid2\"><div><b style=\"font-weight:600;display:block;margin-bottom:8px\">".bp_t('Invitér kundebruger','Invite customer user')." <span class=\"bp-note-inline\" id=\"invRepNote\"></span></b><form method=\"post\" class=\"vr-form\" style=\"padding:0\"><input type=\"hidden\" name=\"bp_action\" value=\"user_invite\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><input type=\"hidden\" name=\"replaces\" id=\"invRep\" value=\"0\"><div class=\"bp-cols\"><label>".bp_t('Navn','Name')."<input class=\"vr-inp\" name=\"name\"></label><label>E-mail<input class=\"vr-inp\" type=\"email\" name=\"email\" required></label></div><div class=\"bp-cols\"><label>".bp_t('Rettigheder','Rights')."<input class=\"vr-inp\" value=\"".bp_t('Alle rettigheder','All rights')."\" disabled></label><label>".bp_t('Besked (valgfri)','Message (optional)')."<input class=\"vr-inp\" name=\"message\"></label></div><div><button type=\"submit\" class=\"vr-btn vr-primary\">".bp_t('Send invitation','Send invitation')."</button> <span class=\"bp-note-inline\">".($full ? bp_t('Brugergrænsen er nået – brug Udskift ved en eksisterende bruger.','The user limit is reached – use Replace on an existing user.') : bp_t('Kunden vælger selv brugernavn og adgangskode.','The customer chooses username and password.'))."</span></div></form></div>";
			print "<div><b style=\"font-weight:600;display:block;margin-bottom:8px\">".bp_t('Opret bruger nu','Create user now')."</b><form method=\"post\" class=\"vr-form\" style=\"padding:0\"><input type=\"hidden\" name=\"bp_action\" value=\"user_create\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><div class=\"bp-cols\"><label>".bp_t('Brugernavn','Username')."<input class=\"vr-inp\" name=\"brugernavn\" required></label><label>".bp_t('Adgangskode (mindst 6 tegn)','Password (min. 6)')."<input class=\"vr-inp\" type=\"password\" name=\"kode\" required></label></div><div class=\"bp-cols\"><label>E-mail<input class=\"vr-inp\" type=\"email\" name=\"email\"></label><label>".bp_t('Rettigheder','Rights')."<input class=\"vr-inp\" value=\"".bp_t('Alle rettigheder','All rights')."\" disabled></label></div><div><button type=\"submit\" class=\"vr-btn\"".($full ? ' disabled' : '').">".bp_t('Opret','Create')."</button> <span class=\"bp-note-inline\">".bp_t('Roller pr. modul kommer med roller etape 2.','Per-module roles come with roles stage 2.')."</span></div></form></div></div></div>";
		}
		print "</div></section>";
		$inv = array_filter(bp_invites(), fn($i) => $i['kind'] == 'customer_user' && (int)$i['regnskab_id'] == $rid && in_array($i['status'], array('sent','expired')));
		if ($inv) {
			print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Åbne invitationer','Open invitations')."</h2><div class=\"vr-card\">";
			foreach ($inv as $i) print "<div class=\"bp-row\"><div><b>".bp_h($i['name'] ?: $i['email'])."</b><small>".bp_h($i['email'])." · ".bp_t('sendt','sent')." ".bp_date($i['sent_at'])." · ".($i['status'] == 'sent' ? bp_t('gælder til','valid until').' '.bp_date($i['expires_at']) : bp_t('udløbet','expired'))."</small></div><div class=\"bp-acts\"><a href=\"bogholder_firma.php?tab=invitationer\">".bp_t('Håndtér','Manage')." &rsaquo;</a></div></div>";
			print "</div></section>";
		}
		if ($revs) {
			print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Revisor-/bogholderbrugere i regnskabet','Auditor/bookkeeper users in the account')." <small>".bp_t('tæller ikke i grænsen','not counted')."</small></h2><div class=\"vr-card\">";
			foreach ($revs as $u) print "<div class=\"bp-row\"><div><b>".bp_h($u['brugernavn'])."</b><small>".($u['email'] ? bp_h($u['email']) : '')."</small></div><span class=\"vr-pill\">revisor</span></div>";
			print "</div></section>";
		}

	} elseif ($tab == 'funktioner') {
		if (!$ent['plan']) print "<section class=\"vr-sect\"><div class=\"vr-card\"><div class=\"vr-empty\"><b>".bp_t('Regnskabet har ingen pakke endnu','The account has no plan yet')."</b><span>".bp_t('Funktioner styres af pakken. Se fanen Abonnement.','Features follow the plan. See the Subscription tab.')."</span></div></div></section>";
		else {
			$planLv = $cat['features'][$ent['plan']['plan_key']];
			$fov = array();
			foreach ($ent['overrides'] as $o) {
				if ($o['kind'] == 'feature') $fov[$o['key']] = $o;
			}
			$areas = array();
			foreach ($cat['feature_names'] as $fk => $fn) $areas[$fn[1]][] = array($fk, $fn[0], $planLv[$fk] ?? 'none', $ent['features'][$fk] ?? 'none');
			$lvTxt = array('included' => bp_t('Inkluderet','Included'), 'basic' => bp_t('Basis','Basic'), 'addon' => bp_t('Tillæg','Add-on'), 'none' => '');
			$needs = function($fk) use ($cat) {
				foreach ($cat['plans'] as $pk => $pl) {
					if (in_array($cat['features'][$pk][$fk] ?? 'none', array('included','basic'))) return $pl['name'];
				}
				return '';
			};
			print "<p class=\"bp-sub\" style=\"margin-bottom:16px\">".bp_t('Pakke','Plan')." <b>".bp_h($ent['plan']['name'])."</b>. ".($readonly ? bp_t('Firmaet har kun læseadgang til regnskabet og kan ikke ændre funktioner.','The firm has read-only access to the account and cannot change features.') : (bp_can('features') ? bp_t('Inkluderede funktioner kan slås fra for kunden, så menuen bliver enklere. Funktioner uden for pakken kan foreslås som opgradering – kunden godkender, før noget koster penge.','Included features can be switched off for the customer. Features outside the plan can be proposed as an upgrade – the customer approves before anything is charged.') : (bp_partner()['can_manage_features'] === 't' ? bp_t('Ændring af funktioner kræver rettigheden Ændre abonnementer.','Changing features requires the right Change subscriptions.') : bp_t('Firmaet må ikke ændre funktioner for kunden – kontakt Saldi.','The firm may not change features – contact Saldi.'))))."</p>";
			foreach ($areas as $an => $fs) {
				print "<section class=\"vr-sect\" style=\"margin-top:14px\"><h2>".bp_h($an)."</h2><div class=\"vr-card bp-feat\">";
				foreach ($fs as $f) {
					list($fk, $name, $plv, $eff) = $f;
					$inPlan = in_array($plv, array('included','basic'));
					$on = in_array($eff, array('included','basic'));
					$ov = $fov[$fk] ?? null;
					$core = ($fk == 'finans.core');
					print "<div class=\"vr-frow".(!$on ? ' vr-off' : '')."\"><div><b style=\"font-weight:400\">".bp_h($name)."</b>".($ov ? "<small>".($ov['value'] == 'on' ? bp_t('tildelt af Saldi','granted by Saldi') : bp_t('slået fra','switched off'))." · ".bp_h($ov['reason'])."</small>" : "")."</div><span class=\"vr-lvl\">".($inPlan ? $lvTxt[$plv] : ($plv == 'addon' ? bp_t('Tillæg','Add-on') : ($needs($fk) ? bp_t('Kræver','Requires').' '.bp_h($needs($fk)) : bp_t('Ikke tilgængelig','Not available'))))."</span>";
					if ($core) print "<span class=\"vr-mut2\" style=\"font-size:12px\">".bp_t('kan ikke slås fra','cannot be switched off')."</span>";
					elseif ($inPlan && bp_can('features') && !$readonly) print "<form method=\"post\" style=\"display:inline;justify-self:end\"><input type=\"hidden\" name=\"bp_action\" value=\"feature\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><input type=\"hidden\" name=\"feature_key\" value=\"".bp_h($fk)."\"><input type=\"hidden\" name=\"to\" value=\"".($on ? 'off' : 'on')."\"><button class=\"vr-sw\" type=\"submit\" role=\"switch\" aria-checked=\"".($on ? 'true' : 'false')."\" title=\"".($on ? bp_t('Slå fra for kunden','Switch off for the customer') : bp_t('Slå til igen','Switch on again'))."\" style=\"border:0;cursor:pointer\"></button></form>";
					elseif ($inPlan) print "<span class=\"vr-st\"><span class=\"vr-dot ".($on ? 'vr-ok' : 'vr-off')."\"></span>".($on ? bp_t('Til','On') : bp_t('Fra','Off'))."</span>";
					elseif ($on) print "<span class=\"vr-st\"><span class=\"vr-dot vr-ok\"></span>".bp_t('Til','On')."</span>";
					elseif (bp_can('subscription') && !$readonly && $plv != 'addon' && $needs($fk)) print "<a class=\"vr-link\" href=\"".$tu('abonnement')."#opgrader\">".bp_t('Foreslå opgradering','Propose upgrade')."</a>";
					else print "<span></span>";
					print "</div>";
				}
				print "</div></section>";
			}
		}

	} elseif ($tab == 'abonnement') {
		$P = $ent['plan'];
		$tr = $c['trial'];
		$props = fs_open($rid);
		$my = array_filter($props, fn($p) => (int)$p['partner_id'] == $pid);
		$nOther = count($props) - count($my); # 20261109 CL/ASR other firms' and Saldi's proposals only as a count, without sender or recipient (review #960)
		print "<div class=\"vr-grid2\"><section class=\"vr-sect\"><h2>".bp_t('Abonnement','Subscription')."</h2><div class=\"vr-card\">";
		if ($P) print "<div class=\"vr-planhead\"><div><span class=\"vr-planname\">".bp_h($P['name'])."</span>".($c['status'][0] == 'trial' ? " <span class=\"vr-pill\">".bp_t('prøveperiode','trial')."</span>" : "")."</div><div class=\"vr-planprice\">".($ent['price_ore'] === null ? bp_t('efter aftale','by agreement') : bp_kr($ent['price_ore']).' / '.($ent['interval'] == 'year' ? bp_t('år','year') : bp_t('md.','mo.')))." <small>".bp_t('ekskl. moms','excl. VAT')."</small></div></div>";
		print "<div class=\"vr-kv\">";
		if (!$P) print "<div><span>".bp_t('Pakke','Plan')."</span><b><span class=\"vr-mut2\">".bp_t('ingen pakke endnu','no plan yet')."</span></b></div>";
		print "<div><span>".bp_t('Betaler','Payer')."</span><b>".bp_payer_html($c)."</b></div>";
		print "<div><span>".bp_t('Status','Status')."</span><b>".bp_status_html($c)."</b></div>";
		if ($tr) print "<div><span>".bp_t('Prøveperiode','Trial')."</span><b>".bp_date($tr['started'])." – ".bp_date($tr['ends']).($tr['resolved'] == 'paid' ? ' <span class="vr-mut2">· '.bp_t('betalt','paid').'</span>' : '')."</b></div><div><span>".bp_t('Betalingsstart','Billing starts')."</span><b>".($tr['resolved'] == 'paid' ? bp_t('i gang','started') : bp_date(date('Y-m-d', strtotime($tr['ends'].' +1 day'))))."</b></div>";
		elseif ($ent['row'] && $ent['row']['valid_from']) print "<div><span>".bp_t('Gældende fra','Valid from')."</span><b>".bp_date($ent['row']['valid_from'])."</b></div>";
		if ($c['sub_status'] == 'canceled') print "<div><span>".bp_t('Opsigelsesdato','Cancellation date')."</span><b>".bp_date($c['period_end'])."</b></div>";
		foreach ($ent['pending'] as $pc) print "<div><span>".bp_t('Planlagt ændring','Scheduled change')."</span><b>".bp_h(ent_plan_name($pc['plan_key']))." ".bp_t('fra','from')." ".bp_date($pc['effective_from'])."</b></div>";
		if ($reg['lukkes'] && $reg['lukkes'] != '2099-12-31' && !$c['closed']) print "<div><span>".bp_t('Lukkes','Closes')."</span><b>".bp_date($reg['lukkes'])."</b></div>";
		print "</div>";
		if ($P) {
			$lim = fn($v) => $v === null ? bp_t('ubegrænset','unlimited') : vr_num($v);
			print "<div class=\"vr-stats\" style=\"border-top:1px solid var(--grid)\"><div class=\"vr-stat\"><span>".bp_t('Brugere','Users')."</span><b style=\"font-size:20px\">".$lim($ent['limits']['max_users'])."</b></div><div class=\"vr-stat\"><span>".bp_t('Posteringer','Entries')."</span><b style=\"font-size:20px\">".$lim($ent['limits']['included_postings'])."</b><small>".bp_t('12 mdr.','12 m')."</small></div><div class=\"vr-stat\"><span>".bp_t('Varer','Items')."</span><b style=\"font-size:20px\">".$lim($ent['limits']['max_items'])."</b></div><div class=\"vr-stat\"><span>".bp_t('Webshops','Webshops')."</span><b style=\"font-size:20px\">".$lim($ent['limits']['max_webshops'])."</b></div></div>";
		}
		print "<div class=\"vr-foot\"><span>".bp_t('Inkluderede funktioner ses under Funktioner. Pris og fakturering styres af Saldi.','Included features are under Features. Price and invoicing are managed by Saldi.')."</span></div></div></section>";
		if (bp_is_group()) { # 20261029 CL/ASR the group changes plans itself (no proposal)
			print "<section class=\"vr-sect\" id=\"opgrader\"><h2>".bp_t('Skift pakke','Change plan')." <small>".bp_t('koncernen skifter selv – Saldi får besked og retter faktureringen','the group changes it itself – Saldi is told and updates the invoicing')."</small></h2><div class=\"vr-card\">";
			if (bp_can('subscription') && !$c['closed'] && $link && $link['access'] == 'owner') {
				$today = date('Y-m-d');
				print "<form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"group_plan\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><div class=\"bp-cols\"><label>".bp_t('Pakke','Plan')."<select name=\"plan_key\" class=\"vr-sel\">";
				foreach ($cat['plans'] as $pk => $pl) print "<option value=\"$pk\"".($P && $P['plan_key'] == $pk ? " selected" : "").">".bp_h($pl['name'])." · ".($pl['price_ore'] === null ? bp_t('efter aftale','by agreement') : bp_kr((int)$pl['price_ore']).'/'.bp_t('md.','mo.'))."</option>";
				print "</select></label><label>".bp_t('Gælder fra','Effective from')."<input class=\"vr-inp\" type=\"date\" name=\"effective_from\" value=\"$today\" min=\"$today\"></label></div><label>".bp_t('Note (valgfri)','Note (optional)')."<input class=\"vr-inp\" name=\"reason\"></label><label class=\"vr-chk\"><input type=\"checkbox\" name=\"force\"> ".bp_t('Skift, selv om selskabet bruger mere, end den nye pakke tillader','Change even if the company uses more than the new plan allows')."</label>";
				print "<div class=\"bp-consequence\">".bp_t('En dato i fremtiden planlægger skiftet. En mindre pakke tjekkes mod selskabets brugere, varer og posteringer. Faktureres selskabet via hovedselskabet, kommer prisen på koncernens samlede faktura.','A future date schedules the change. A smaller plan is checked against the company\'s users, items and entries. If the company is invoiced via the parent, the price goes on the group\'s combined invoice.')."</div><div><button type=\"submit\" class=\"vr-btn vr-primary\">".bp_t('Skift pakke','Change plan')."</button></div></form>";
			} else print "<div class=\"vr-empty\" style=\"padding:20px\"><span>".(!bp_can('subscription') ? bp_t('Pakkeskift kræver rettigheden Ændre abonnementer.','Plan changes require the right Change subscriptions.') : bp_t('Koncernen ejer ikke dette regnskab, så pakken styres af regnskabets egen ejer.','The group does not own this account, so its own owner manages the plan.'))."</span></div>";
			print "</div></section>";
		} else {
		// upgrade proposal
			print "<section class=\"vr-sect\" id=\"opgrader\"><h2>".bp_t('Opgradering','Upgrade')." <small>".bp_t('kunden godkender via e-mail, før noget koster penge','the customer approves by e-mail before anything is charged')."</small></h2><div class=\"vr-card\">";
			foreach ($my as $o) print "<div class=\"vr-frow\"><div><b>".bp_h(fs_price_text($o['kind'], $o['key']))."</b><small>".bp_t('foreslået af','proposed by')." ".bp_h($o['pname'] ?: $o['proposed_by'])." ".bp_date($o['created']).($o['sent_to'] ? ' · '.bp_t('sendt til','sent to').' '.bp_h($o['sent_to']) : '').' · '.bp_t('gælder til','valid until').' '.bp_date($o['expires_at'])."</small></div><span class=\"vr-lvl\">".bp_t('Afventer kunden','Awaiting the customer')."</span><span></span></div>";
			if ($nOther) print "<div class=\"vr-frow\"><div><b style=\"font-weight:400\">".($nOther == 1 ? bp_t('1 forslag fra Saldi eller et andet firma afventer kunden','1 proposal from Saldi or another firm awaits the customer') : $nOther.' '.bp_t('forslag fra Saldi eller andre firmaer afventer kunden','proposals from Saldi or other firms await the customer'))."</b></div><span></span><span></span></div>";
			if (bp_can('subscription') && !$c['closed'] && !$my && !$readonly) {
				$rank = $P ? (int)$P['sort'] : 0;
				$opts = array_filter($cat['plans'], fn($pl) => (int)$pl['sort'] > $rank && $pl['price_ore'] !== null);
				if ($opts) {
					$cur = count(bp_scheme_rows());
					list(, , $pctNow, $totNow) = bp_price_calc($cur);
					list(, , $pctAfter, $totAfter) = bp_price_calc(max(0, $cur - 1));
					print "<form method=\"post\" class=\"vr-form bp-wide\"><input type=\"hidden\" name=\"bp_action\" value=\"propose\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><div class=\"bp-cols\"><label>".bp_t('Ny pakke','New plan')."<select name=\"plan_key\" class=\"vr-sel\" id=\"upPlan\" onchange=\"upCons()\">";
					foreach ($opts as $pk => $pl) print "<option value=\"$pk\" data-price=\"".(int)$pl['price_ore']."\">".bp_h($pl['name'])." · ".bp_kr((int)$pl['price_ore'])."/".bp_t('md.','mo.')."</option>";
					print "</select></label><label>".bp_t('Sendes til kundens e-mail','Sent to the customer\'s e-mail')."<input class=\"vr-inp\" value=\"".bp_h($reg['email'] ?: bp_t('ingen – Saldi afgør forslaget','none – Saldi decides the proposal'))."\" disabled title=\"".bp_t('Regnskabets e-mail hos Saldi. Kunden ændrer den selv under Indstillinger.','The account\'s e-mail at Saldi. The customer changes it under Settings.')."\"></label></div><label>".bp_t('Begrundelse til kunden','Reason for the customer')."<input class=\"vr-inp\" name=\"reason\" placeholder=\"".bp_t('Fx: I har brug for flere brugere og lagerstyring','e.g. You need more users and inventory')."\" required></label>";
					print "<div class=\"bp-consequence\" id=\"upCons\"></div><div><button type=\"submit\" class=\"vr-btn vr-primary\">".bp_t('Send forslag til kunden','Send the proposal to the customer')."</button></div></form>";
					print "<script>var UP={payer:".json_encode($c['payer']).",now:".(int)$totNow.",after:".(int)$totAfter.",pNow:".(float)$pctNow.",pAfter:".(float)$pctAfter.",cur:".(int)$cur.",curPrice:".($ent['price_ore'] === null ? 0 : (int)$ent['price_ore']).",t:".json_encode(array_map(fn($x) => mb_convert_encoding($x, 'UTF-8', vr_cs()), array('a' => bp_t('Kundens pris bliver','The customer\'s price becomes'), 'b' => bp_t('pr. md. ekskl. moms (i dag','per month excl. VAT (today'), 'c' => bp_t('Kunden overtager betalingen, når forslaget godkendes. Regnskabet forlader bogholderordningen:','The customer takes over payment when the proposal is approved. The account leaves the scheme:'), 'd' => bp_t('regnskaber','accounts'), 'e' => bp_t('rabat','discount'), 'f' => bp_t('Kunden betaler i forvejen selv; jeres ordning påvirkes ikke.','The customer already pays; your scheme is unaffected.'))))."};function kr(o){return (Math.round(o/100)).toLocaleString('da-DK')+' kr.'}function upCons(){var s=document.getElementById('upPlan'),p=parseInt(s.options[s.selectedIndex].getAttribute('data-price')),h='<b>'+UP.t.a+' '+kr(p)+'</b> '+UP.t.b+' '+(UP.curPrice?kr(UP.curPrice):'0 kr.')+').';if(UP.payer==='partner'){h+='<br>'+UP.t.c+' '+UP.cur+' → '+Math.max(0,UP.cur-1)+' '+UP.t.d+', '+kr(UP.now)+' → '+kr(UP.after)+' ('+UP.pNow+' % → '+UP.pAfter+' % '+UP.t.e+').';}else h+='<br>'+UP.t.f;document.getElementById('upCons').innerHTML=h;}upCons();</script>";
				} else print "<div class=\"vr-empty\" style=\"padding:20px\"><span>".bp_t('Regnskabet har allerede den største pakke.','The account already has the largest plan.')."</span></div>";
			} elseif (!$my && !($nOther && bp_can('subscription') && !$readonly)) print "<div class=\"vr-empty\" style=\"padding:20px\"><span>".($readonly ? bp_t('Firmaet har kun læseadgang til regnskabet og kan ikke foreslå ændringer.','The firm has read-only access to the account and cannot propose changes.') : (bp_can('subscription') ? bp_t('Ingen åbne forslag.','No open proposals.') : bp_t('Opgraderinger kræver rettigheden Ændre abonnementer.','Upgrades require the right Change subscriptions.')))."</span></div>";
			print "</div></section>";
		}
		print "</div>";

	} elseif ($tab == 'handlinger') {
		$kinds = bp_request_kinds();
		$openReq = bp_requests($rid, 'open');
		$keepN = count(array_filter($openReq, fn($q) => !in_array($q['kind'], array('payer_to_partner', 'payer_to_customer'), true))); # 20261109 CL/ASR a cancellation or archiving stays open for Saldi when the access ends (review #960)
		$keepTxt = !$keepN ? '' : '<br><b>'.bp_t('Åbne anmodninger','Open requests').':</b> '.($keepN == 1 ? bp_t('Opsigelsen eller arkiveringen ovenfor står stadig åben hos Saldi og bliver gennemført, også når adgangen er afsluttet. Annullér den først, hvis den ikke skal gennemføres.','The cancellation or archiving above stays open with Saldi and will be carried out, also after the access has ended. Withdraw it first if it should not be carried out.') : bp_t('Opsigelsen og arkiveringen ovenfor står stadig åbne hos Saldi og bliver gennemført, også når adgangen er afsluttet. Annullér dem først, hvis de ikke skal gennemføres.','The cancellation and archiving above stay open with Saldi and will be carried out, also after the access has ended. Withdraw them first if they should not be carried out.'));
		print "<section class=\"vr-sect\"><h2>".bp_t('Åbne anmodninger','Open requests')." <small>".count($openReq)."</small></h2><div class=\"vr-card\">";
		foreach ($openReq as $q) print "<div class=\"bp-row\"><div><b>".bp_h(bp_request_label($q['kind']))."</b><small>".bp_t('sendt','sent')." ".bp_date($q['created'])." ".bp_t('af','by')." ".bp_h($q['by_login'])." · ".bp_t('afventer','awaiting')." ".($q['kind'] == 'payer_to_customer' ? bp_t('kundens accept','the customer\'s acceptance') : 'Saldi').($q['effective_from'] ? ' · '.bp_t('ønsket','requested').' '.bp_date($q['effective_from']) : '')."<br>".bp_h($q['details'])."</small></div><div class=\"bp-acts\"><form method=\"post\"><input type=\"hidden\" name=\"bp_action\" value=\"request_cancel\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><input type=\"hidden\" name=\"request_id\" value=\"".(int)$q['id']."\"><button type=\"submit\" class=\"vr-link\">".bp_t('Annullér','Cancel')."</button></form></div></div>";
		if (!$openReq) print "<div class=\"vr-empty\" style=\"padding:20px\"><span>".bp_t('Ingen åbne anmodninger.','No open requests.')."</span></div>";
		print "</div></section>";
		if (!bp_can('subscription') && !bp_is_owner()) print "<p class=\"bp-sub\" style=\"margin-top:16px\">".bp_t('Betaler, opsigelse og arkivering kræver rettigheden Ændre abonnementer.','Payer, cancellation and archiving require the right Change subscriptions.')."</p>";
		else {
			$today = date('Y-m-d');
			$box = function($id, $title, $cons, $fields, $btn, $cls = '') use ($rid, $today) {
				return "<details class=\"bp-more vr-card\" style=\"margin-top:12px\"><summary class=\"vr-frow\" style=\"grid-template-columns:minmax(0,1fr) auto\"><div><b>".$title."</b><small>".bp_t('Se konsekvenser og udfør','See the consequences and apply')."</small></div><span class=\"vr-link\">".bp_t('Åbn','Open')."</span></summary><div><div class=\"bp-consequence\">$cons</div><form method=\"post\" class=\"vr-form bp-wide\" style=\"padding:0\" onsubmit=\"return confirm('".bp_t('Er du sikker?','Are you sure?')."')\"><input type=\"hidden\" name=\"bp_action\" value=\"".$id."\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\">$fields<div><button type=\"submit\" class=\"vr-btn $cls\">".$btn."</button></div></form></div></details>";
			};
			$reason = "<label>".bp_t('Begrundelse (påkrævet)','Reason (required)')."<input class=\"vr-inp\" name=\"details\" required></label>";
			$dateF = "<label>".bp_t('Ønsket dato','Requested date')."<input class=\"vr-inp\" type=\"date\" name=\"effective_from\" value=\"$today\" min=\"$today\" style=\"width:180px\"></label>";
			print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Betaling','Payment')."</h2>";
			if (bp_can('subscription') && !$c['closed'] && !$c['is_home'] && !$readonly) {
				$otherPays = ($c['payer'] != 'partner' && bp_other_payer($rid, $pid));
				$otherTxt = "<p class=\"bp-sub\">".bp_t('Et andet firma betaler i dag for regnskabet, så betalingen kan ikke flyttes herfra. Kontakt Saldi.','Another firm pays for the account today, so the payment cannot be moved from here. Contact Saldi.')."</p>"; # 20261109 CL/ASR never a second payer (review #960)
				if (bp_is_group() && (!$link || $link['access'] != 'owner')) print "<p class=\"bp-sub\">".bp_t('Koncernen ejer ikke dette regnskab, så betalingen styres af regnskabets egen ejer.','The group does not own this account, so its own owner manages the payment.')."</p>"; # 20261109 CL/ASR as for the plan: only on a company the group owns (review #960)
				elseif (bp_is_group() && $otherPays) print $otherTxt;
				elseif (bp_is_group()) { # 20261029 CL/ASR the group decides directly; Saldi is told by mail
					if ($c['payer'] == 'partner') print $box('group_payer', bp_t('Lad selskabet betale selv','Let the company pay itself'), bp_t('Selskabet får sin egen faktura fra næste periode og forsvinder fra hovedselskabets samlede faktura. Pakken ændres ikke. Saldi får besked og flytter faktureringen.','The company gets its own invoice from next period and leaves the parent\'s combined invoice. The plan does not change. Saldi is told and moves the invoicing.'), "<input type=\"hidden\" name=\"to\" value=\"customer\"><label>".bp_t('Note (valgfri)','Note (optional)')."<input class=\"vr-inp\" name=\"details\"></label>", bp_t('Selskabet betaler selv','The company pays itself'));
					else print $box('group_payer', bp_t('Faktureres via hovedselskabet','Invoice via the parent company'), bp_t('Selskabets abonnement kommer på hovedselskabets samlede faktura fra næste periode. Pakken ændres ikke. Saldi får besked og flytter faktureringen.','The company\'s subscription goes on the parent\'s combined invoice from next period. The plan does not change. Saldi is told and moves the invoicing.'), "<input type=\"hidden\" name=\"to\" value=\"partner\"><label>".bp_t('Note (valgfri)','Note (optional)')."<input class=\"vr-inp\" name=\"details\"></label>", bp_t('Fakturér via hovedselskabet','Invoice via the parent'));
				} elseif ($c['payer'] == 'partner') {
					$cur = count(bp_scheme_rows());
					list(, , $p0, $t0) = bp_price_calc($cur);
					list(, , $p1, $t1) = bp_price_calc(max(0, $cur - 1));
					print $box('request', $kinds['payer_to_customer'][0], bp_h($kinds['payer_to_customer'][1]).'<br><b>'.bp_t('Jeres ordning','Your scheme').':</b> '.$cur.' → '.max(0, $cur - 1).' '.bp_t('regnskaber','accounts').', '.bp_kr($t0).' → '.bp_kr($t1).' '.bp_t('pr. md.','per month').' ('.($p0 + 0).' % → '.($p1 + 0).' % '.bp_t('rabat','discount').'). <b>'.bp_t('Kunden','The customer').':</b> '.bp_kr($ent['price_ore'] ?? bp_finans_price_ore()).' '.bp_t('pr. md. ekskl. moms.','per month excl. VAT.'), "<input type=\"hidden\" name=\"kind\" value=\"payer_to_customer\">".$reason, bp_t('Send forslag til kunden','Send proposal to the customer'));
				} elseif ($otherPays) print $otherTxt;
				else {
					$cur = count(bp_scheme_rows());
					list(, , $p0, $t0) = bp_price_calc($cur);
					list(, , $p1, $t1) = bp_price_calc($cur + 1);
					$finansOnly = (!$c['plan_key'] || $c['plan_key'] == 'finans');
					print $box('payer_partner', $kinds['payer_to_partner'][0], bp_h($kinds['payer_to_partner'][1]).'<br><b>'.bp_t('Jeres ordning','Your scheme').':</b> '.$cur.' → '.($cur + 1).' '.bp_t('regnskaber','accounts').', '.bp_kr($t0).' → '.bp_kr($t1).' '.bp_t('pr. md.','per month').' ('.($p0 + 0).' % → '.($p1 + 0).' % '.bp_t('rabat','discount').').'.($finansOnly ? '' : '<br><b>'.bp_t('Bemærk','Note').':</b> '.bp_t('ordningen dækker Finans; regnskabet har','the scheme covers Finans; the account is on').' '.bp_h($c['plan_name']).' – '.bp_t('Saldi afklarer prisen, før skiftet gennemføres.','Saldi settles the price before the change is made.')), $reason, bp_t('Overtag betalingen','Take over payment'));
				}
			} elseif ($c['is_home']) print "<p class=\"bp-sub\">".bp_t('Firmaets eget regnskab faktureres som i dag.','The firm\'s own account is invoiced as today.')."</p>";
			elseif ($readonly) print "<p class=\"bp-sub\">".bp_t('Firmaet har kun læseadgang til regnskabet, så betaler, opsigelse og arkivering kan ikke ændres herfra. Firmaet kan stadig afslutte sin egen adgang nedenfor.','The firm has read-only access to the account, so payer, cancellation and archiving cannot be changed from here. The firm can still end its own access below.')."</p>";
			print "</section>";
			print "<section class=\"vr-sect\" style=\"margin-top:22px\"><h2>".bp_t('Ophør og arkivering','Termination and archiving')."</h2>";
			if (bp_can('subscription') && !$c['closed'] && !$readonly && $c['sub_status'] != 'canceled') print $box('request', $kinds['cancel_subscription'][0], bp_h($kinds['cancel_subscription'][1]).($c['payer'] == 'partner' ? '<br><b>'.bp_t('Betaling','Payment').':</b> '.(bp_is_group() ? bp_t('selskabet forsvinder fra hovedselskabets samlede faktura ved ophør.','the company leaves the parent\'s combined invoice at termination.') : bp_t('regnskabet forlader jeres ordning ved ophør.','the account leaves your scheme at termination.')) : '<br><b>'.bp_t('Betaling','Payment').':</b> '.bp_t('kundens fakturering stopper efter sidste periode.','the customer\'s invoicing stops after the last period.')), "<input type=\"hidden\" name=\"kind\" value=\"cancel_subscription\"><div class=\"bp-cols\">$dateF</div>$reason", bp_t('Send opsigelse','Send cancellation'), 'vr-danger');
			if (bp_can('subscription') && !$c['closed'] && !$readonly) print $box('request', $kinds['archive'][0], bp_h($kinds['archive'][1]), "<input type=\"hidden\" name=\"kind\" value=\"archive\"><div class=\"bp-cols\">$dateF</div>$reason", bp_t('Bed om arkivering','Request archiving'), 'vr-danger');
			if ($link && bp_is_group() && $link['access'] == 'owner') print $box('unlink', bp_t('Udskil selskabet fra koncernen','Detach the company from the group'), bp_t('Bruges fx ved salg af selskabet. Koncernens medarbejdere mister adgangen med det samme, og koncernen ejer ikke længere regnskabet i Saldi. Regnskabet, selskabets egne brugere og abonnementet fortsætter. Selskabet skal betale selv, før det kan udskilles.','Used for example when the company is sold. Group employees lose access at once and the group no longer owns the account in Saldi. The account, the company\'s own users and the subscription continue. The company must pay itself before it can be detached.').$keepTxt, "<label>".bp_t('Note (valgfri)','Note (optional)')."<input class=\"vr-inp\" name=\"reason\"></label>", bp_t('Udskil selskabet','Detach the company'), 'vr-danger');
			elseif ($link) print $box('unlink', bp_t('Afslut firmaets adgang til regnskabet','End the firm\'s access to the account'), bp_t('Medarbejderne mister adgangen med det samme. Regnskabet, kundens brugere og abonnementet rører sig ikke.','Employees lose access at once. The account, the customer\'s users and the subscription are untouched.').($c['payer'] == 'partner' ? '<br><b>'.bp_t('Kan ikke udføres nu','Cannot be done now').':</b> '.bp_t('firmaet betaler for regnskabet – skift betaler eller opsig først.','the firm pays for the account – change payer or cancel first.') : '').$keepTxt, "<label>".bp_t('Note (valgfri)','Note (optional)')."<input class=\"vr-inp\" name=\"reason\"></label>", bp_t('Afslut adgang','End access'), 'vr-danger');
			print "</section>";
		}

	} else { # log
		$rows = bp_log_rows(bp_log_where($rid), 300); # 20261109 CL/ASR the same rule as the firm log: no other firm's entries, Saldi's and the customer's only while the firm had the link
		print "<section class=\"vr-sect\"><h2>".bp_t('Historik','History')." <small>".bp_t('hvem gjorde hvad, hvornår – og hvornår det træder i kraft','who did what, when – and when it takes effect')."</small></h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".bp_t('Tidspunkt','Time')."</th><th>".bp_t('Hvem','Who')."</th><th>".bp_t('Hvad','What')."</th><th>".bp_t('Detaljer','Details')."</th><th>".bp_t('Træder i kraft','Takes effect')."</th></tr></thead><tbody>";
		foreach ($rows as $l) print "<tr><td class=\"vr-mut vr-num\">".bp_h(substr($l['ts'], 0, 16))."</td><td>".bp_h($l['uname'] ?: $l['brugernavn'])." <span class=\"vr-mut2\">(".($l['pname'] ? bp_h($l['pname']) : 'Saldi').")</span></td><td>".bp_h(bp_action_label($l['action']))."</td><td class=\"vr-mut\">".bp_h($l['details'])."</td><td class=\"vr-mut\">".(($ef = bp_effective_from_details($l['details'])) ? bp_date($ef) : '–')."</td></tr>";
		if (!$rows) print "<tr><td colspan=\"5\" class=\"vr-mut\" style=\"padding:20px\">".bp_t('Ingen hændelser endnu','No events yet')."</td></tr>";
		print "</tbody></table></div></section>";
	}
	bp_close();
	exit;
}

// ====================================================================== LIST
$showClosed = (string)ifset($_GET, 'showClosed', '') === 'on';
$f = (string)ifset($_GET, 'f', '');
$q = trim((string)ifset($_GET, 'q', ''));
$fEmp = (int)ifset($_GET, 'emp', 0);
$fPlan = (string)ifset($_GET, 'plan', '');
$fPayer = (string)ifset($_GET, 'payer', '');
$fStatus = (string)ifset($_GET, 'status', '');
$sort = (string)ifset($_GET, 'sort', 'navn');
$rows = bp_customers($showClosed);
bp_cache_refresh($rows);
$all = $rows;
if ($fEmp && bp_is_owner()) $rows = array_filter($rows, fn($r) => $r['responsible_id'] == $fEmp);
if ($fPlan !== '') $rows = array_filter($rows, fn($r) => $fPlan == 'none' ? !$r['plan_key'] : $r['plan_key'] == $fPlan);
if ($fPayer !== '') $rows = array_filter($rows, fn($r) => $fPayer == 'partner' ? $r['payer'] == 'partner' : ($r['payer'] != 'partner' && ($fPayer == 'other' ? !empty($r['other_payer']) : ($fPayer == 'customer' && empty($r['other_payer']))))); # 20261109 CL/ASR as the Betaler column: another firm that pays is neither the firm nor the customer (review #960)
if ($fStatus !== '') $rows = array_filter($rows, fn($r) => $r['status'][0] == $fStatus);
if ($f == 'attention') $rows = array_filter($rows, fn($r) => $r['attention']);
elseif ($f == 'work') $rows = array_filter($rows, fn($r) => $r['work']);
elseif ($f == 'trial') $rows = array_filter($rows, fn($r) => $r['status'][0] == 'trial');
elseif ($f == 'fav') $rows = array_filter($rows, fn($r) => $r['fav']);
if ($q !== '') {
	$ql = mb_strtolower($q);
	$rows = array_filter($rows, fn($r) => mb_strpos(mb_strtolower($r['regnskab'].' '.$r['firma'].' '.$r['db']), $ql) !== false || ($r['cvr'] && strpos($r['cvr'], preg_replace('/\D/', '', $q) ?: '§') !== false) || (ctype_digit($q) && (int)$q == (int)$r['id']));
}
$sorters = array('navn' => fn($a, $b) => strcasecmp($a['regnskab'], $b['regnskab']), 'sidst' => fn($a, $b) => (int)$b['sidst'] <=> (int)$a['sidst'], 'arbejde' => fn($a, $b) => ($b['journal_lines'] + $b['pool_docs'] * 10) <=> ($a['journal_lines'] + $a['pool_docs'] * 10), 'status' => fn($a, $b) => strcmp($a['status'][0], $b['status'][0]));
if (!isset($sorters[$sort])) $sort = 'navn';
uasort($rows, $sorters[$sort]);
$lurl = fn($o) => vr_url('bogholder_panel.php', array_merge(array('f' => $f, 'q' => $q, 'emp' => $fEmp ?: '', 'plan' => $fPlan, 'payer' => $fPayer, 'status' => $fStatus, 'sort' => $sort, 'showClosed' => $showClosed ? 'on' : ''), $o));
$acts = "<a class=\"vr-tog\" role=\"switch\" aria-checked=\"".($showClosed ? 'true' : 'false')."\" href=\"".bp_h($lurl(array('showClosed' => $showClosed ? '' : 'on')))."\"><span>".bp_t('Vis lukkede','Show closed')."</span><span class=\"vr-sw\"></span></a>";
if (bp_can('create')) $acts .= "<a class=\"vr-btn\" href=\"bogholder_opret.php?tab=tilknyt\">".bp_t('Tilknyt regnskab','Link account')."</a><a class=\"vr-btn vr-primary\" href=\"bogholder_opret.php\">+ ".bp_t('Opret kunderegnskab','Create customer account')."</a>";
$nAll = count($all);
$nFav = count(array_filter($all, fn($r) => $r['fav']));
$nAtt = count(array_filter($all, fn($r) => $r['attention']));
$nWork = count(array_filter($all, fn($r) => $r['work']));
$nTrial = count(array_filter($all, fn($r) => $r['status'][0] == 'trial'));
bp_open(array(bp_crumb_root(), ucfirst($custWord)), ucfirst($custWord), bp_h(bp_partner()['name']).' · '.$nAll.' '.bp_cust_word($nAll != 1).' '.bp_t('du har adgang til. Klik på en kunde for kortet, eller på Åbn for at gå ind i regnskabet.','you have access to. Click a customer for the card, or Open to enter the account.'), $acts);
vr_note($notes, vr_flash_kind());
vr_tabs(array('' => array(bp_t('Alle','All'), $lurl(array('f' => '')), $nAll), 'fav' => array(bp_t('Favoritter','Favourites'), $lurl(array('f' => 'fav')), $nFav), 'work' => array(bp_t('Arbejde venter','Work waiting'), $lurl(array('f' => 'work')), $nWork), 'trial' => array(bp_t('Prøveperiode','Trial'), $lurl(array('f' => 'trial')), $nTrial), 'attention' => array(bp_t('Kræver handling','Need a decision'), $lurl(array('f' => 'attention')), $nAtt)), in_array($f, array('fav','work','trial','attention')) ? $f : '');
print "<section class=\"vr-sect\"><div class=\"vr-card\">";
print "<form method=\"get\" action=\"bogholder_panel.php\"><input type=\"hidden\" name=\"f\" value=\"".bp_h($f)."\"><input type=\"hidden\" name=\"sort\" value=\"".bp_h($sort)."\"><input type=\"hidden\" name=\"showClosed\" value=\"".($showClosed ? 'on' : '')."\"><div class=\"vr-bar\"><label class=\"vr-search\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.2\" stroke-linecap=\"round\" aria-hidden=\"true\"><circle cx=\"11\" cy=\"11\" r=\"7\"/><path d=\"M20 20l-3.5-3.5\"/></svg><input type=\"search\" name=\"q\" value=\"".bp_h($q)."\" placeholder=\"".bp_t('Søg på navn, CVR eller regnskabsnummer','Search by name, CVR or account number')."\" autocomplete=\"off\"></label><span class=\"vr-grow\"></span><span class=\"vr-hint\">".bp_t('Enter søger · stjernen gemmer som favorit','Enter searches · the star keeps a favourite')."</span></div>";
print "<div class=\"bp-filters\">";
if (bp_is_owner()) {
	print "<select name=\"emp\" class=\"vr-sel\" onchange=\"this.form.submit()\"><option value=\"\">".bp_t('Alle medarbejdere','All employees')."</option>";
	foreach (bp_employees() as $e) print "<option value=\"".(int)$e['bruger_id']."\"".($fEmp == (int)$e['bruger_id'] ? " selected" : "").">".bp_t('Ansvarlig','Responsible').": ".bp_h($e['name'] ?: $e['brugernavn'])."</option>";
	print "</select>";
}
print "<select name=\"plan\" class=\"vr-sel\" onchange=\"this.form.submit()\"><option value=\"\">".bp_t('Alle pakker','All plans')."</option>";
foreach ($cat0 = ent_catalog()['plans'] as $pk => $pl) print "<option value=\"$pk\"".($fPlan == $pk ? " selected" : "").">".bp_h($pl['name'])."</option>";
print "<option value=\"none\"".($fPlan == 'none' ? " selected" : "").">".bp_t('Ingen pakke','No plan')."</option></select>";
print "<select name=\"payer\" class=\"vr-sel\" onchange=\"this.form.submit()\"><option value=\"\">".bp_t('Alle betalere','All payers')."</option><option value=\"partner\"".($fPayer == 'partner' ? " selected" : "").">".(bp_is_group() ? bp_t('Hovedselskabet betaler','The parent company pays') : bp_t('Firmaet betaler','The firm pays'))."</option><option value=\"customer\"".($fPayer == 'customer' ? " selected" : "").">".(bp_is_group() ? bp_t('Selskabet betaler selv','The company pays itself') : bp_t('Kunden betaler','The customer pays'))."</option><option value=\"other\"".($fPayer == 'other' ? " selected" : "").">".bp_t('Et andet firma betaler','Another firm pays')."</option></select>";
print "<select name=\"status\" class=\"vr-sel\" onchange=\"this.form.submit()\"><option value=\"\">".bp_t('Alle statusser','All statuses')."</option>";
foreach (array('active' => bp_t('Aktiv','Active'), 'trial' => bp_t('Prøveperiode','Trial'), 'trial_over' => bp_t('Prøve udløbet','Trial ended'), 'canceled' => bp_t('Opsagt','Cancelled'), 'closed' => bp_t('Lukket','Closed')) as $k => $t) print "<option value=\"$k\"".($fStatus == $k ? " selected" : "").">$t</option>";
print "</select>";
if ($q !== '' || $fPlan !== '' || $fPayer !== '' || $fStatus !== '' || $fEmp) print "<a class=\"vr-link bp-reset\" href=\"".bp_h($lurl(array('q' => '', 'plan' => '', 'payer' => '', 'status' => '', 'emp' => '')))."\">".bp_t('Nulstil filtre','Reset filters')."</a>";
print "</div></form>";
$th = function($k, $label, $cls = '') use ($sort, $lurl) {
	return "<th".($cls ? " class=\"$cls\"" : "")." aria-sort=\"".($sort == $k ? 'ascending' : 'none')."\"><a href=\"".bp_h($lurl(array('sort' => $k)))."\">".$label.($sort == $k ? ' <span class="vr-ar">&#9650;</span>' : '')."</a></th>";
};
print "<table class=\"vr-t\"><thead><tr><th class=\"bp-starcell\"></th>".$th('navn', bp_t('Kunde','Customer'))."<th>".bp_t('Ansvarlig','Responsible')."</th><th>".bp_t('Pakke','Plan')."</th><th>".bp_t('Betaler','Payer')."</th>".$th('status', bp_t('Status','Status')).$th('arbejde', bp_t('Arbejde','Work')).$th('sidst', bp_t('Sidst aktiv','Last active'), 'vr-r')."<th></th></tr></thead><tbody>";
foreach ($rows as $r) {
	$id = (int)$r['id'];
	print "<tr".($r['closed'] ? " class=\"vr-closed\"" : "")." onclick=\"location.href='bogholder_panel.php?regnskab_id=$id'\" style=\"cursor:pointer\"><td class=\"bp-starcell\">".bp_star_html($r)."</td><td class=\"vr-nm bp-cust\"><a href=\"bogholder_panel.php?regnskab_id=$id\">".bp_h($r['regnskab'])."</a>".($r['is_home'] ? " <span class=\"vr-pill\">".bp_t('eget','own')."</span>" : "")."<small>".($r['cvr'] ? 'CVR '.bp_h($r['cvr']).' · ' : '').bp_t('nr.','no.')." $id".($r['firma'] && mb_strtolower($r['firma']) != mb_strtolower($r['regnskab']) ? ' · '.bp_h($r['firma']) : '')."</small></td>";
	print "<td class=\"vr-mut\">".($r['responsible'] ? bp_h($r['responsible']) : '<span class="vr-mut2">–</span>')."</td><td class=\"vr-mut\">".bp_plan_html($r)."</td><td class=\"vr-mut\">".bp_payer_html($r)."</td><td class=\"bp-att\">".bp_status_html($r).($r['attention'] ? "<br>".bp_attention_html($r) : "")."</td><td>".bp_work_html($r, true)."</td><td class=\"vr-r vr-mut\">".vr_rel($r['sidst'])."</td>";
	print "<td class=\"vr-r\" style=\"white-space:nowrap\"><a class=\"vr-link\" href=\"bogholder_panel.php?regnskab_id=$id\" onclick=\"event.stopPropagation()\">".bp_t('Kort','Card')."</a>".(bp_can_open($r) ? " · <a class=\"vr-link\" href=\"".bp_open_href($id)."\" target=\"_blank\" rel=\"noopener\" onclick=\"event.stopPropagation()\">".bp_t('Åbn','Open')."</a>" : "")."</td></tr>";
}
if (!$rows) print "<tr><td colspan=\"9\" style=\"padding:0\"><div class=\"vr-empty\"><b>".($nAll ? bp_t('Ingen kunder matcher','No customers match') : bp_t('Ingen kunder endnu','No customers yet'))."</b><span>".($nAll ? bp_t('Prøv et andet søgeord, eller nulstil filtrene.','Try another search, or reset the filters.') : bp_t('Tilknyt et regnskab, der allerede findes, eller opret et nyt i kundens navn.','Link an existing account, or create a new one in the customer\'s name.'))."</span>".(!$nAll && bp_can('create') ? "<div class=\"bp-empty-cta\"><a class=\"vr-btn\" href=\"bogholder_opret.php?tab=tilknyt\">".bp_t('Tilknyt regnskab','Link account')."</a><a class=\"vr-btn vr-primary\" href=\"bogholder_opret.php\">+ ".bp_t('Opret kunderegnskab','Create customer account')."</a></div>" : "")."</div></td></tr>";
print "</tbody></table><div class=\"vr-foot\"><span>".count($rows)." ".bp_t('vist','shown')." · ".bp_updated_html($all)."</span><span class=\"vr-grow\"></span><span class=\"bp-updated\">".bp_t('Posteringer og sidst aktiv opdateres hver nat','Entries and last active refresh nightly')."</span></div></div></section>";
bp_close();
?>
