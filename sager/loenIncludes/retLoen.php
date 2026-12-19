<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- sager/loenIncludes/retLoen.php --- ver 5.1.1 --- 2026-12-17 ---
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
// 20230703 PHR New up/down height add on's was omitted in new note (seddel) whe denied (afvist)
// 20231005 PHR mentor and km now omittet on hoursalary (timeløn)
// 20250305 PHR Error if no employes in includes 'dyrtid'note.
// 20250903 PHR changed dkdecimal($sum) to $sum
// 20260126 PHR *1 replaced by (float) in $medarb_loen
// 20260319 LOE Added $t_sum_total  
// 20261007 LOE SD-728 'Til fordeling' shows the payslip total, so the 'Andet' lines are not counted twice.
// 20261103 CL/MMR SD-799 The created/transferred/approved/rejected "by" labels use the author text, so English shows "by".
// 20261104 CL/MMR SST-943 Gem and Overfør no longer save a slip, or its piecework lines, without a date.
//                 The slip is shown as stored with the typed values put back and the messages "Dato ikke udfyldt" and "Obs - Du har ikke gemt.".
// 20261104 CL/MMR SST-943 A stopped save also skips the writes made while the slip is drawn (sum, duplicate lines, master_id); vis_liste() gets it as a parameter.
//                 The list type selector keeps the type the piecework lines are drawn for.
// 20261105 CL/MMR SST-943 A stopped save also says that amounts and totals are not updated until the slip is saved with a date.
// 20261105 CL/MMR SST-943 A date that does not exist or is not a date (31-02-2026, 32-13-2026, abc) is refused like a missing date (Morten).
// 20261105 CL/MMR SST-943 Only the documented date forms are accepted, so extra digits (0311202699) are refused instead of cut off.
// 20261105 CL/MMR SST-943 A four-digit year is read as written: a year before 1000 (05-11-0026) is refused, only two digits are a short year (CodeRabbit).
// 20261106 CL/MMR SST-961 Overfør of an akkordafregning no longer takes Dyrtid slips without a date along.
//                 A Dyrtid slip without a date on its list is named in red with a link, and it cannot be transferred until the slip has a date.
//                 When the transfer is refused, the slip keeps the transfer state stored in the database and is saved like a Gem (Codex).
//                 A Dyrtid slip without a date that is already linked to the slip is not stamped either (CodeRabbit).
//                 The date rule has one owner, akkDyrtidMedDatoSql(), used by the transfer and by the list of slips without a date.
//                 Overfør locks the listed Dyrtid slips before the date check, and a slip transferred after its form was opened is not saved over (Codex).
//                 The transfer locks the case, then the akkordafregning, then its Dyrtid slips, in the same order as Afvis and Godkend.
//                 Two transfers on one case wait for each other instead of deadlocking.
// 20261110 CDX/NTR SST-980 Validate request IDs and enforce stored ownership, approval rights and state before all wage-slip writes.
//                  Bind piecework changes to their slip and keep unauthorized or finalized rendering read-only.
//                  Normalize other save inputs and use ifset() for submitted fields.
// 20261111 CL/LH A wage slip whose type is not in the tenant's type list (stillads_14's list, or Regulering) keeps that type.
//                Before, the select showed the first type and Gem overwrote loen.art with it.
// 20261113 CL/LH The wage slip type options escape their value, so a stored loen.art cannot add markup to the page.
//                The kept type's label is escaped in the page charset, so a LATIN9 type is not shown blank.
// 20261210 CDX/NTR Preserve selected hourly rates and render wage-slip refusals in the page encoding.
//                  Submit zero when clearing the task selection.
// 20261210 CDX/NTR Persist the recalculated total in the same transaction as the authorized transfer.
// 20261210 CDX/NTR Verify the destination case lock and commit recalculated transfers before rendering.
//                  Use the numeric date when PHP intl is unavailable.
// 20261211 CDX/NTR Show orphaned slips read-only and treat a blank case as no case.
//                  Set refusal status codes while response headers are writable.
// 20261211 CDX/NTR Preserve explicit case zero, require a fresh rejection reason, and redirect after committing a settlement.
// 20261215 CDX/NTR SST-980 Share the Dyrtid roster and transfer rules, refuse stale rosters and confirm rejection and transfer commits.
// 20261217 CDX/NTR Keep new slips owned by the current login and persist their first transfer.

require_once(__DIR__ . '/loenAccess.php');

function ret_loen() {
	global $bruger_id, $brugernavn;
	global $charset;
	global $db,$db_encode;
	global $sag_rettigheder;
	global $overtid_50pct,$overtid_100pct;
	global $mentor,$regnaar;
	global $sprog_id;

	if (!is_numeric($overtid_50pct))  $overtid_50pct  = 0;
	if (!is_numeric($overtid_100pct)) $overtid_100pct = 0;

	$a_sum=$afvis=$afvist=$afvist_pga=$afs=$afregnet=$afslut=$afsluttet=$ansatte=NULL;
	$beskyttet=NULL;
	$datoer=$decimaler=NULL;
	$fejltxt=$feriefra=$ferietil=$fordel_timer=$fordeling=NULL;
	$godkendt = NULL;
	$korsel=NULL;
	$listevalg=$listevalg_ny=$loen=$loen_art=$loen_datotext=$loen_tekst=$loendate=NULL;
	$master_nr=NULL;
	$opg_nr=$opgave_id=$oprettet=NULL;
	$retskur=array();
	$s_loendateFra=$s_loendateTil=$sag_ref=$soeg=$skur_1=$skur_2=$skur_sats1=$skur_sats2=NULL;
	$t50pct=$t100pct=$timeArt=$timer=$timersum=NULL;

	$id = $loen_nr = $opg_id = $sag_id = $telt_antal = 0;
	$dyrtidUdenDato = array(); # 20261106 SST-961

	$a_pct = $fratraek = $hourTypes = array();

	if ($luk=ifset($_POST, 'luk')) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=loen.php?funktion=loenliste\">";
		exit;
	}
	try {
		$request = loenRequest($_GET, $_POST);
	} catch (InvalidArgumentException $error) {
		if (!headers_sent()) {
			http_response_code(400);
		}
		print htmlspecialchars(findtekst_utf8('salary.invalid_request|Ugyldig lønseddel eller handling', $sprog_id), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return;
	}
	$id = $request['id'];
	$approver = (bool)substr((string)$sag_rettigheder, 6, 1);
	$gem = NULL;
	$transferSaved = false;
	$redirectAfterTransfer = false;
	$datoMangler = loenDatoMangler($_POST); # 20261104 SST-943
	transaktion('begin');
	$creationOwner = $brugernavn;
	if (!$id && !$datoMangler && in_array($request['action'], array('gem', 'afslut'), true) && (int)$bruger_id !== -1) {
		// Both login editors lock this row before renaming its wage-slip owners.
		$userId = (int)$bruger_id;
		$login = db_fetch_array(db_select("select brugernavn from brugere where id='$userId' for update", __FILE__ . " linje " . __LINE__));
		$creationOwner = $login ? db_escape_string((string)$login['brugernavn'], false) : '';
	}
	$targetCaseNumber = in_array($request['action'], array('gem', 'afslut'), true) ? ($_POST['sag_nr'] ?? null) : null;
	$storedSlip = loenLockSlip($id, $targetCaseNumber, $lockedCases);
	$owner = $storedSlip && db_escape_string((string)$storedSlip['oprettet_af']) === $brugernavn;
	$canWriteSlip = $storedSlip && loenSlipCaseLocked($storedSlip, $lockedCases)
		&& loenMayChange($storedSlip, $owner, $approver, $request['action']);
	$allowed = $id
		? ($storedSlip && ($request['action'] === 'view' || $canWriteSlip))
		: ($request['action'] === 'view' || ($creationOwner !== '' && in_array($request['action'], array('gem', 'afslut'), true)));
	if (!$allowed) {
		transaktion('rollback');
		if (!headers_sent()) {
			http_response_code(403);
		}
		print htmlspecialchars(findtekst_utf8('salary.access_denied|Du må ikke ændre denne lønseddel', $sprog_id), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return;
	}
	// Ownership and lifecycle fields belong to the stored slip, even when the form submits hidden copies.
	foreach (array('oprettet', 'oprettet_af', 'afsluttet', 'afsluttet_af', 'godkendt', 'godkendt_af', 'afvist', 'afvist_af') as $field) {
		$_POST[$field] = $storedSlip ? (string)($storedSlip[$field] ?? '') : '';
	}
	if ($storedSlip && in_array($request['action'], array('afvis', 'godkend'), true)) {
		// A reviewer acts on the stored slip and its actual related slips, not a forged case/task or content.
		$_POST['sag_id'] = (int)$storedSlip['sag_id'];
		$_POST['opg_id'] = (int)$storedSlip['opg_id'];
	}

	if ($request['action'] === 'afvis') {
		$afvis = true;
		$rejectionReason = $_POST['afvist_pga'] ?? '';
		if (!is_string($rejectionReason)) {
			transaktion('rollback');
			if (!headers_sent()) {
				http_response_code(400);
			}
			return;
		}
		if (trim($rejectionReason) !== '') {
			try {
				$rejected = db_with_exceptions(fn() => loenRejectSlip($storedSlip, $rejectionReason, $brugernavn));
			} catch (RuntimeException $error) {
				$rejected = false;
			}
			if (!$rejected) {
				transaktion('rollback');
			}
			if (!$rejected || !loenCommitAction()) {
				loenSaveError('salary.rejection_failed|Lønsedlen kunne ikke afvises', $sprog_id, 500);
				return;
			}
			print '<meta http-equiv="refresh" content="0;URL=loen.php?funktion=loenliste">';
			return;
		}
	}
	if (!$datoMangler && ($gem=ifset($_POST, 'gem')|| $afslut=ifset($_POST, 'afslut'))) {
		# 20160830 ->
		$afs  = ifset($_POST, 'afs');
		$gemt = ifset($_POST, 'gemt');
#cho "Gemt $gemt";
		if ($afslut)
		{
			$afs++;
			if ($afs<3)
			{
				$gem=$afslut;
				$afslut=NULL;
			}
		}
		elseif ($gem) $gemt++;

		# <- 20160830
		$listevalg      = (int)ifset($_POST, 'listevalg', 0);
		$listevalg_ny   = ifset($_POST, 'listevalg_ny', 0);
		$op             = ifset($_POST, 'op');
		$ned            = ifset($_POST, 'ned');
		$op_25          = ifset($_POST, 'op_25');
		$ned_25         = ifset($_POST, 'ned_25');
		$op_30          = ifset($_POST, 'op_30');
		$ned_30         = ifset($_POST, 'ned_30');
		$op_40          = ifset($_POST, 'op_40');
		$ned_40         = ifset($_POST, 'ned_40');
		$op_60          = ifset($_POST, 'op_60');
		$ned_60         = ifset($_POST, 'ned_60');
		$op_70          = ifset($_POST, 'op_70');
		$ned_70         = ifset($_POST, 'ned_70');
		$op_100         = ifset($_POST, 'op_100');
		$ned_100        = ifset($_POST, 'ned_100');
		$op_160         = ifset($_POST, 'op_160');
		$ned_160        = ifset($_POST, 'ned_160');
		$op_30m         = ifset($_POST, 'op_30m');
		$ned_30m        = ifset($_POST, 'ned_30m');
		$pris_op        = ifset($_POST, 'pris_op', array());
		$pris_ned       = ifset($_POST, 'pris_ned', array());
		$vare_id        = ifset($_POST, 'vare_id', array());
		$vare_nr        = ifset($_POST, 'varenr', array()); // indsat 20142803
		$vare_tekst     = ifset($_POST, 'vare_tekst');
		$tr_id          = ifset($_POST, 'tr_id');
		$tr_antal       = ifset($_POST, 'tr_antal');
		$tr_pris        = (float)str_replace(',', '.', (string)ifset($_POST, 'tr_pris', 0));
		$telt_id        = ifset($_POST, 'telt_id');
		$telt_antal     = ifset($_POST, 'telt_antal');
		$telt_pris      = (float)str_replace(',', '.', (string)ifset($_POST, 'telt_pris', 0));
		$enhed_id       = ifset($_POST, 'enhed_id');
		$loen_nr        = ifset($_POST, 'loen_nr');
		$loen_art       = db_escape_string((string)ifset($_POST, 'loen_art', ''));
		$loen_tekst     = db_escape_string(ifset($_POST, 'loen_tekst'));
		$loen_ansatte   = ifset($_POST, 'ansatte');
		$loen_date      = ifset($_POST, 'loen_date');
		$loen_fordeling = ifset($_POST, 'loen_fordeling', array());
		$loen_timer     = ifset($_POST, 'loen_timer', array());
		$loen_50pct     = ifset($_POST, 'loen_50pct', array());
		$loen_100pct    = ifset($_POST, 'loen_100pct', array());
		$loen_loen      = ifset($_POST, 'loen_loen', array());
		$skur1          = ifset($_POST, 'skur1', array());
		$skur2          = ifset($_POST, 'skur2', array());
		$skur_sats1     = (float)str_replace(',', '.', (string)ifset($_POST, 'skur_sats1', 0));
		$skur_sats2     = (float)str_replace(',', '.', (string)ifset($_POST, 'skur_sats2', 0));
		$loen_km        = ifset($_POST, 'loen_km', array());
		$km_sats        = (float)str_replace(',', '.', (string)ifset($_POST, 'km_sats', 0));
		$km_fra         = (float)str_replace(',', '.', (string)ifset($_POST, 'km_fra', 0));
		$loen_mentor    = ifset($_POST, 'loen_mentor', array());
		$mentorRate     = (float)str_replace(',', '.', (string)ifset($_POST, 'mentorRate', 0));
		$hvem           = db_escape_string(ifset($_POST, 'hvem'));
		$sag_nr         = $targetCaseNumber ?? 0;
		$sag_id         =(int)ifset($_POST, 'sag_id');
		$sag_ref        = db_escape_string((string)ifset($_POST, 'sag_ref', ''));
		$opg_nr         = ifset($_POST, 'opg_nr', 0);
		$gl_opg_id      = ifset($_POST, 'gl_opg_id', 0);
		$opg_id         = ifset($_POST, 'opg_id', 0);
		$loendato       = ifset($_POST, 'loendato');
		$loendate       = usdate($loendato);
		$oprettet       = ifset($_POST, 'oprettet');
		$oprettet_af    = db_escape_string((string)ifset($_POST, 'oprettet_af', ''));
		$afsluttet      = ifset($_POST, 'afsluttet');
		$godkendt       = ifset($_POST, 'godkendt');
		$godkendt_af    = db_escape_string((string)ifset($_POST, 'godkendt_af', ''));
		$afvist         = ifset($_POST, 'afvist');
		$afvist_af      = db_escape_string((string)ifset($_POST, 'afvist_af', ''));
		$afvist_pga     = db_escape_string((string)ifset($_POST, 'afvist_pga', ''));
#		$tilbagefoer    = ifset($_POST, 'tilbagefoer');
		$loen_id        = ifset($_POST, 'loen_id');
		$ansat_id       = ifset($_POST, 'ansat_id');
		$medarb_nr      = ifset($_POST, 'medarb_nr');
		$medarb_navn    = ifset($_POST, 'medarb_navn');
		$sum            = (float)str_replace(',', '.', (string)ifset($_POST, 'sum', 0));
#		$hiddenSum      = ifset($_POST, 'hiddenSum', 0);
		$dksum          = ifset($_POST, 'dksum');
		$a_id           = ifset($_POST, 'a_id');
		$a_stk          = ifset($_POST, 'a_stk', array());
		$a_txt          = ifset($_POST, 'a_txt');
		$a_pris         = ifset($_POST, 'a_pris');
		$a_pct          = ifset($_POST, 'a_pct', array());
		$feriefra       = db_escape_string((string)ifset($_POST, 'feriefra', '')); // indsat 20140627
		$ferietil       = db_escape_string((string)ifset($_POST, 'ferietil', '')); // indsat 20140627
		$hourType       = ifset($_POST, 'hourType', array());
		if ($opg_id && !$opg_nr) {
			$r=db_fetch_array(db_select("select nr from opgaver where id = '$opg_id'",__FILE__ . " linje " . __LINE__));
			$opg_nr=(int)$r['nr'];
		}

		if (($loen_art=='akk_afr' || $loen_art=='akkord') && $targetCaseNumber !== null) {
				$qtxt =  "select id,nummer from loen where (art='akk_afr' or art='akkord') ";
				$qtxt.=  "and sag_nr = '$sag_nr' and opg_nr = '$opg_nr' and afsluttet = '' and afvist = '' and id != '$id'";
				if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)) && $r['id']) {
								$fejltxt = findtekst('3038|Der eksisterer allerede en uafsluttet akkordseddel', $sprog_id)." (".lcfirst(findtekst('2248|Nr.', $sprog_id))." $r[nummer]) ";
								$fejltxt.= findtekst('3039|for den', $sprog_id)." ".$loendate." ".findtekst('3040|på sag nr.', $sprog_id)." $sag_nr, ".findtekst('3041|opgave nr.', $sprog_id)." $opg_nr!";
								$sag_nr = 0;
								$targetCaseNumber = null;
#				$sag_id=0;
								$opg_nr=0;
				}
		}
		if ($loen_art=='akktimer' && $targetCaseNumber !== null) {
#cho "select id from loen where (art='akktimer' or art='akkord') and loendate='".usdate($loendato)."' and sag_nr = '$sag_nr' and opg_nr = '$opg_nr' and afsluttet = '' and (master_id='$id' or master_id='0' or master_id=NULL) and id != '$id'<br>";
			$r=db_fetch_array(db_select("select id,nummer from loen where (art='akktimer' or art='akkord') and loendate='".usdate($loendato)."' and sag_nr = '$sag_nr' and opg_nr = '$opg_nr' and afsluttet = '' and afvist = '' and (master_id='$id' or master_id='0' or master_id=NULL) and id != '$id'",__FILE__ . " linje " . __LINE__));
			if ($r['id']) {
				$fejltxt = findtekst('3042|Der eksisterer allerede en uafsluttet akkordtimeseddel', $sprog_id)." (".lcfirst(findtekst('2248|Nr.', $sprog_id))." $r[nummer]) ".findtekst('3039|for den', $sprog_id)." ".$loendate." ".findtekst('3040|på sag nr.', $sprog_id)." $sag_nr, ".findtekst('3041|opgave nr.', $sprog_id)." $opg_nr!";
#				$sag_nr  = '0';
#				$sag_id  = 0;
				$opg_nr  = 0;
			}
		}
		if ($afslut=isset($_POST['afslut']) && $afslut) {
			$afsluttet    = date("U");
			$afsluttet_af = $id ? $brugernavn : $creationOwner;
		} else $afsluttet_af = NULL;
		for ($x=0;$x<count($medarb_nr);$x++) {
			$skur1[$x] = if_isset($skur1[$x],0);
			$skur2[$x] = if_isset($skur2[$x],0);
			if (($skur1[$x] || $skur2[$x]) && $loen_art!='akk_afr') { #20130226 + 20130322 ( and afvist<'1')
				$qtxt = "select * from loen where (art='akktimer' or art='akkord' or art='timer') and loendate='$loendate' ";
				$qtxt.= "and id < '$id' and (afvist<'1' or afvist is NULL) order by id";
				$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
				while ($r=db_fetch_array($q)) {
					$a=explode(chr(9),$r['ansatte']);
					if (in_array($ansat_id[$x],$a)) {
						list($s1,$s2) = explode("|",$r['skur']);
						$sk1 = explode(chr(9),$s1);
						$sk2 = explode(chr(9),$s2);
							for ($i=0;$i<count($a);$i++) {
							if ($a[$i]==$ansat_id[$x]) {
								$ret_skur[$x] = NULL;
								if ($sk1[$i]||$sk2[$i]){
									$ret_skur[$x] = "off";
									$fejltxt      = findtekst('3043|Der er allerede registreret skur', $sprog_id)." ".findtekst('2882|d.', $sprog_id)."".dkdato($loendate)." ".findtekst('3044|for medarb. nr.', $sprog_id)." $medarb_nr[$x] ".findtekst('3045|på seddel', $sprog_id)." $r[nummer]";
									#print "<BODY onLoad=\"javascript:alert('$txt')\">";
									$skur1[$x]    = NULL;
									$skur2[$x]    = NULL;
								}
							}
						}
					}
				}
			}

			if (!isset($medarb_navn[$x]))$medarb_navn[$x]=NULL;
			$loen_timer[$x]     = usdecimal(if_isset($loen_timer[$x],0),6);
			$loen_50pct[$x]     = usdecimal(if_isset($loen_50pct[$x],0));
			$loen_100pct[$x]    = usdecimal(if_isset($loen_100pct[$x],0));
			$loen_km[$x]        = usdecimal(if_isset($loen_km[$x],0));
			$loen_mentor[$x]    = usdecimal(if_isset($loen_mentor[$x],0));
			$loen_date[$x]      = if_isset($loen_date[$x],date('d-m-Y'));
			$loen_fordeling[$x] = (float)ifset($loen_fordeling, $x, 0);
			$loen_loen[$x] = (float)str_replace(',', '.', (string)ifset($loen_loen, $x, 0));
			if ($loen_fordeling[$x]) $loen_fordeling[$x] = (float)$loen_fordeling[$x];
			if ($loen_date[$x]) $loen_datoer[$x]   = usdate($loen_date[$x]);
			if ($loen_timer[$x]) $loen_timer[$x]   = str_replace(",",".",$loen_timer[$x]);
			if ($loen_50pct[$x]) $loen_50pct[$x]   = str_replace(",",".",$loen_50pct[$x]);
			if ($loen_100pct[$x]) $loen_100pct[$x] = str_replace(",",".",$loen_100pct[$x]);
			if ($skur1[$x]) {
				$skur1[$x] = $skur_sats1;
				$skur2[$x] = 0;
			} elseif ($skur2[$x])	{
				$skur2[$x] = $skur_sats2;
				$skur1[$x] = 0;
			} else {$skur1[$x]=0;$skur2[$x]=0;}
			if ($loen_km[$x]) $loen_km[$x]=(float)str_replace(",",".",$loen_km[$x]);
			if 	(!$medarb_nr[$x] && !$medarb_navn[$x]) $ansat_id[$x]=0;
			if (is_numeric($medarb_nr[$x])) {
				$r=db_fetch_array(db_select("select id,trainee,startdate from ansatte where nummer='$medarb_nr[$x]'",__FILE__ . " linje " . __LINE__));
				$ansat_id[$x]=(int)$r['id'];
				if ($r['trainee']) {
					if ($loen_art=='akk_afr') $loen_fordeling[$x]=tjek_fordeling($ansat_id[$x],$r['startdate'],$loen_datoer[$x]); #20130905
					else $loen_fordeling[$x]=tjek_fordeling($ansat_id[$x],$r['startdate'],$loendate);
				}	else $loen_fordeling[$x]=100;
				if ($ansat_id[$x]) {
					$selectedHourType = ifset($hourType, $x, '');
					// Tabs delimit employee rows in loen.hourType.
					$selectedHourType = is_string($selectedHourType) && !str_contains($selectedHourType, chr(9))
						? db_escape_string($selectedHourType)
						: '';
					if($ansatte){
						$ansatte  .= chr(9).$ansat_id[$x];
						$loen     .= chr(9).$loen_loen[$x];
						$fordeling.= chr(9).$loen_fordeling[$x];
						$timer    .= chr(9).$loen_timer[$x];
						$t50pct   .= chr(9).$loen_50pct[$x];
						$t100pct  .= chr(9).$loen_100pct[$x];
						$skur_1   .= chr(9).$skur1[$x];
						$skur_2   .= chr(9).$skur2[$x];
						$mentor   .= chr(9).$loen_mentor[$x];
						$korsel   .= chr(9).$loen_km[$x];
						$datoer   .= chr(9).$loen_datoer[$x];
						$timeArt  .= chr(9).$selectedHourType;
					} else {
						$ansatte   = $ansat_id[$x];
						$loen      = $loen_loen[$x];
						$fordeling = $loen_fordeling[$x];
						$timer     = $loen_timer[$x];
						$t50pct    = $loen_50pct[$x];
						$t100pct   = $loen_100pct[$x];
						$skur_1    = $skur1[$x];
						$skur_2    = $skur2[$x];
						$mentor    = $loen_mentor[$x];
						$korsel    = $loen_km[$x];
						$datoer    = $loen_datoer[$x];
						$timeArt   = $selectedHourType;
					}
				}
			}
#cho "fordeling $fordeling<br>";
			if ($medarb_navn[$x] && !$ansat_id[$x]) {
				$medarb_navn[$x]=db_escape_string($medarb_navn[$x]);
				$r=db_fetch_array(db_select("select id from ansatte where navn='$medarb_navn[$x]'",__FILE__ . " linje " . __LINE__));
				$ansat_id[$x]=(int)$r['id'];
			} else $ansat_id[$x]=0;
			if ($ansat_id[$x]) {
				($ansatte)?$ansatte.=chr(9).$ansat_id[$x]:$ansatte=$ansat_id[$x];
			}
		}
		$skur=$skur_1."|".$skur_2;
		$korsel.="|$km_sats|$km_fra";
		$qtxt = "select id,ref from SAGER where sagsnr='$sag_nr'";
		if ($targetCaseNumber !== null && ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))) {
			$sag_id = (int)$r['id'];
			if (!in_array($sag_id, $lockedCases, true)) {
				transaktion('rollback');
				if (!headers_sent()) {
					http_response_code(409);
				}
				print htmlspecialchars(findtekst_utf8('salary.invalid_request|Ugyldig lønseddel eller handling', $sprog_id), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
				return;
			}
			$sag_ref = db_escape_string((string)$r['ref']);
		}	else {
			$sag_id  = 0;
			$sag_ref = NULL;
		}
		if ($afslut && $loen_art=='akk_afr' && $sag_id) { # 20261106 SST-961
			// Lock the case, this slip and the Dyrtid slips on its list until commit, so nobody can change a date between this check and the transfer.
			akkDyrtidLaas($id, $sag_id, $opg_id);
		}
		if ($afslut && $loen_art=='akk_afr' && $sag_id && akkDyrtidUdenDato($id, $sag_id, $opg_id)) { # 20261106 SST-961
			// A Dyrtid slip without a date is on the list: the slip is saved as with Gem and not transferred.
			// Its transfer state comes from the database, not from the form (an open slip stays open).
			$afslut = NULL;
			$afs    = NULL;
			$gemt   = 1; // this pass counts as the first Gem pass, so one more follows as for a Gem
			$stored = db_fetch_array(db_select("select afsluttet,afsluttet_af from loen where id='" . (int)$id . "'", __FILE__ . " linje " . __LINE__));
			$afsluttet    = db_escape_string($stored ? (string)$stored['afsluttet'] : '');
			$afsluttet_af = db_escape_string($stored ? (string)$stored['afsluttet_af'] : '');
		}
		$transferRoster = array();
		if ($afslut && $loen_art === 'akk_afr' && $sag_id) {
			$transferRoster = akkDyrtidRoster($id, $sag_id, $opg_id);
			if (($_POST['dyrtid_roster'] ?? '') !== akkDyrtidRosterRevision($sag_id, $opg_id, $transferRoster)) {
				transaktion('rollback');
				loenSaveError('salary.dyrtid_roster_changed|Dyrtidssedlerne er ændret. Åbn akkordafregningen igen før overførsel.', $sprog_id, 409);
				return;
			}
		}
		if (!$oprettet) $oprettet=date('U');
		#		$loendate=usdate($loendato);

		/* Validering af lønindtastning */ #20150623-1
		if (!$loendato || $loendato=="01-01-1970") {
			$loendato = "01-01-1970";
			$loendate = usdate($loendato);
			$datotext_errortxt = "<span style=\"color: red;\">".findtekst('3019|Dato ikke udfyldt', $sprog_id)."</span>";
			$datotext_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
			//print "<BODY onLoad=\"javascript:alert('Dato ikke udfyld')\">"; // laves om til css-validering???
		} else {
			$datotext_errortxt = NULL;
			$datotext_error    = NULL;
		}
		if (strstr($loen_art,'akk') && $targetCaseNumber === null) { // Er ikke sikker på at det er nødvendigt at have 'aconto,regulering,timer' med???
			$sagsnr_errortxt = "<span style=\"color: red;\">".findtekst('3020|Sagsnr. ikke valgt', $sprog_id)."</span>";
			$sagsnr_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
			//print "<BODY onLoad=\"javascript:alert('Sagsnr ikke valgt')\">"; // laves om til css-validering???
		} else {
			$sagsnr_errortxt = NULL;
			$sagsnr_error    = NULL;
		}
		if ((strstr($loen_art,'akk') || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='timer') && !$opg_nr) {
			$opgnr_errortxt = "<span style=\"color: red;\">".findtekst('3021|Opgave ikke valgt', $sprog_id)."</span>";
			$opgnr_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
		} else {
			$opgnr_errortxt = NULL;
			$opgnr_error    = NULL;
		}
		if (!$feriefra && $ferietil) {
			$feriefratil_errortxt = "<span style=\"color: red;\">".findtekst('3022|Ferie Fra er ikke valgt', $sprog_id)."</span>";
			$feriefra_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
		} elseif ($feriefra && !$ferietil) {
			$feriefratil_errortxt = "<span style=\"color: red;\">".findtekst('3023|Ferie Til er ikke valgt', $sprog_id)."</span>";
			$ferietil_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
		} elseif (!$feriefra && !$ferietil) {
			$feriefratil_errortxt = "<span style=\"color: red;\">".findtekst('3024|Ferie Fra og Til er ikke valgt', $sprog_id)."</span>";
			$feriefra_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
			$ferietil_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
		} else {
			$feriefratil_errortxt = NULL;
			$feriefra_error       = NULL;
			$ferietil_error       = NULL;
		}
		if(!$loen_tekst && ((strstr($loen_art,'akk')) || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='timer' || $loen_art=='kontor')) {
			$loentext_errortxt = "<span style=\"color: red;\">".findtekst('3025|Udført er ikke udfyldt', $sprog_id)."</span>";
			$loentext_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
			//print "<BODY onLoad=\"javascript:alert('Udført er ikke udfyldt')\">"; // laves o til css-validering??
		} else {
			$loentext_errortxt = NULL;
			$loentext_error    = NULL;
		}
		if ($id) {
			if ($loen_art=='aconto' || $loen_art=='regulering') $sum=usdecimal($dksum);
			if ($loen_art != 'akk_afr') $datoer = ''; # 20240409
			$afvist = $storedSlip['afvist'];
			$afvist_af = db_escape_string((string)$storedSlip['afvist_af']);
			if (!$afvis) {
				$qtxt = "update loen set art='$loen_art',kategori='$listevalg',nummer='$loen_nr',sag_id='$sag_id',opg_id='$opg_id',";
				$qtxt.= "sag_nr='$sag_nr',opg_nr='$opg_nr',oprettet='$oprettet',afsluttet='$afsluttet',afsluttet_af='$afsluttet_af',";
				$qtxt.= "afvist='$afvist',afvist_af='$afvist_af',datoer='$datoer',ansatte='$ansatte',fordeling='$fordeling',";
				$qtxt.= "loen='$loen',timer='$timer',t50pct='$t50pct',t100pct='$t100pct',skur='$skur',mentor='$mentor',";
				$qtxt.= "mentor_rate='$mentorRate',sum='$sum',loendate='$loendate',tekst='$loen_tekst',korsel='$korsel',";
				$qtxt.= "sag_ref='$sag_ref',feriefra='$feriefra',ferietil='$ferietil',hourType='$timeArt' where id='$id'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$transferSaved = (bool)$afslut;
				if ($opg_id!=$gl_opg_id && $gl_opg_id) { #20131004
					$qtxt = "update loen set master_id='0' where id='$id'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
		}
		if (!$id) {
			$oprettet_af = $creationOwner;
			$oprettet = date('U');
			$r = db_fetch_array(db_select("select max(nummer) as nummer from loen",__FILE__ . " linje " . __LINE__));
			$loen_nr = (int)$r['nummer'] + 1;
			$qtxt = "insert into loen (art,kategori,nummer,hvem,sag_nr,sag_id,oprettet,afsluttet,afsluttet_af,godkendt,afregnet,oprettet_af,ansatte,datoer,fordeling,loen,timer,t50pct,t100pct,mentor,skur,sum,loendate,tekst,korsel,opg_id,opg_nr,sag_ref,afvist,afvist_af,afvist_pga,feriefra,ferietil) values ('$loen_art','$listevalg','$loen_nr','','$sag_nr','$sag_id','$oprettet','$afsluttet','$afsluttet_af','','','$oprettet_af','$ansatte','$datoer','$fordeling','$loen','$timer','$t50pct','$t100pct','$mentor','$skur','$sum','$loendate','$loen_tekst','$korsel','$opg_id','$opg_nr','$sag_ref','','','$afvist_pga','$feriefra','$ferietil')";
			try {
				$id = db_with_exceptions(fn() => db_insert_id($qtxt, __FILE__ . " linje " . __LINE__));
			} catch (RuntimeException $error) {
				$id = 0;
			}
			if (!$id) {
				transaktion('rollback');
				loenSaveError('salary.save_failed|Lønsedlen kunne ikke gemmes', $sprog_id, 500);
				return;
			}
			$transferSaved = (bool)$afslut;
		}
		if ($transferSaved && $loen_art === 'akk_afr') {
			akkDyrtidTransfer($id, $sag_id, $opg_id, $afsluttet, $afsluttet_af, $transferRoster);
			$redirectAfterTransfer = true;
		}
#cho "loen_art $loen_art<br>";
		if (($loen_art=='akk_afr' || $loen_art=='akkord')) {
			$akksum     = 0;
			$tr_antal   = (float)str_replace(",",".",$tr_antal);
			$telt_antal = (float)str_replace(",",".",$telt_antal);
		if ($tr_id) {
#cho "update loen_enheder set op='$tr_antal',pris_op='$tr_pris' where id='$tr_id' and loen_id='$id'<br>";
				$qtxt = "update loen_enheder set op='$tr_antal',pris_op='$tr_pris' where id='$tr_id' and loen_id='$id'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			} elseif ($tr_antal) {
				$tmp=$listevalg."|Transport";
				$qtxt = "insert into loen_enheder ";
				$qtxt.= "(loen_id,vare_id,op,ned,op_25,ned_25,op_30,ned_30,op_40,ned_40,op_60,ned_60,op_70,ned_70,";
				$qtxt.= "op_100,ned_100,op_160,ned_160,op_30m,ned_30m,pris_op   ,pris_ned,tekst,procent) values ";
				$qtxt.= "('$id','-1','$tr_antal','0','0','0','0','0','0','0','0','0','0','0',";
				$qtxt.= "'0','0','0','0','0','0','$tr_pris','0','$tmp','0')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
		if ($listevalg=='7' || ($db != 'stillads_5' && $listevalg=='11') || ($db == 'stillads_5' && $listevalg=='13')) {
				if ($telt_id && $telt_antal) {
					$qtxt = "update loen_enheder set op='$telt_antal',pris_op='$telt_pris' where id='$telt_id' and loen_id='$id'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				} elseif ($telt_antal && $telt_pris) { #20150602
					$tmp=$listevalg."|Telt";
					$qtxt = "insert into loen_enheder ";
					$qtxt.= "(loen_id,vare_id,op,ned,op_25,ned_25,op_30,ned_30,op_40,ned_40,op_60,ned_60,op_70,ned_70,";
					$qtxt.= "op_100,ned_100,op_160,ned_160,op_30m,ned_30m,pris_op,pris_ned,tekst,procent) values ";
					$qtxt.= "('$id','-2','$telt_antal','0','0','0','0','0','0','0','0','0','0','0',";
					$qtxt.= "'0','0','0','0','0','0','$telt_pris','0','$tmp','0')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
			for ($x=0;$x<count($vare_id);$x++) {
				$op[$x]      = (int)str_replace(",",".",if_isset($op[$x],0));
				$ned[$x]     = (int)str_replace(",",".",if_isset($ned[$x],0));
				$op_25[$x]   = (int)str_replace(",",".",if_isset($op_25[$x],0));
				$ned_25[$x]  = (int)str_replace(",",".",if_isset($ned_25[$x],0));
				$op_30[$x]   = (int)str_replace(",",".",if_isset($op_30[$x],0));
				$ned_30[$x]  = (int)str_replace(",",".",if_isset($ned_30[$x],0));
				$op_40[$x]   = (int)str_replace(",",".",if_isset($op_40[$x],0));
				$ned_40[$x]  = (int)str_replace(",",".",if_isset($ned_40[$x],0));
				$op_60[$x]   = (int)str_replace(",",".",if_isset($op_60[$x],0));
				$ned_60[$x]  = (int)str_replace(",",".",if_isset($ned_60[$x],0));
				$op_70[$x]   = (int)str_replace(",",".",if_isset($op_70[$x],0));
				$ned_70[$x]  = (int)str_replace(",",".",if_isset($ned_70[$x],0));
				$op_100[$x]  = (int)str_replace(",",".",if_isset($op_100[$x],0));
				$ned_100[$x] = (int)str_replace(",",".",if_isset($ned_100[$x],0));
				$op_160[$x]  = (int)str_replace(",",".",if_isset($op_160[$x],0));
				$ned_160[$x] = (int)str_replace(",",".",if_isset($ned_160[$x],0));
				$op_30m[$x]  = (int)str_replace(",",".",if_isset($op_30m[$x],0));
				$ned_30m[$x] = (int)str_replace(",",".",if_isset($ned_30m[$x],0));

#cho "$enhed_id[$x] Op $op[$x] Ned $ned[$x]<br>";

#				$op[$x]*=1;$ned[$x]*=1;$op_25[$x]*=1;$ned_25[$x]*=1;$op_40[$x]*=1;$ned_40[$x]*=1;$op_60[$x]*=1;$ned_60[$x]*=1;$op_30m[$x]*=1;$ned_30m[$x]*=1;$pris_op[$x]*=1;$pris_ned[$x]*=1;
				$vare_tekst[$x] = db_escape_string((string)ifset($vare_tekst, $x, ''));
				$vare_nr[$x] = db_escape_string((string)ifset($vare_nr, $x, ''));
				$pris_op[$x]  = afrund($pris_op[$x],2);
				$pris_ned[$x] = afrund($pris_ned[$x],2);
				$linjesum[$x] = $op[$x]      * $pris_op[$x];
				$linjesum[$x]+= $op_25[$x]   * $pris_op[$x]*0.25;
				$linjesum[$x]+= $op_30[$x]   * $pris_op[$x]*0.30;
				$linjesum[$x]+= $op_40[$x]   * $pris_op[$x]*0.4;
				$linjesum[$x]+= $op_60[$x]   * $pris_op[$x]*0.6;
				$linjesum[$x]+= $op_70[$x]   * $pris_op[$x]*0.70;
				$linjesum[$x]+= $op_100[$x]  * $pris_op[$x]*1;
				$linjesum[$x]+= $op_160[$x]  * $pris_op[$x]*1.6;
				$linjesum[$x]+= $ned[$x]     * $pris_ned[$x];
				$linjesum[$x]+= $ned_25[$x]  * $pris_ned[$x]*0.25;
				$linjesum[$x]+= $ned_30[$x]  * $pris_ned[$x]*0.30;
				$linjesum[$x]+= $ned_40[$x]  * $pris_ned[$x]*0.4;
				$linjesum[$x]+= $ned_60[$x]  * $pris_ned[$x]*0.6;
				$linjesum[$x]+= $ned_70[$x]  * $pris_ned[$x]*0.70;
				$linjesum[$x]+= $ned_100[$x] * $pris_ned[$x]*1;
				$linjesum[$x]+= $ned_160[$x] * $pris_ned[$x]*1.6;
				$akksum+=$linjesum[$x];
				if (isset($enhed_id[$x]) && $enhed_id[$x] && !$afvist) {
					if ($op[$x]||$ned[$x]) {
#cho "update loen_enheder set op='$op[$x]',ned='$ned[$x]',op_25='$op_25[$x]',ned_25='$ned_25[$x]',op_40='$op_40[$x]',ned_40='$ned_40[$x]',op_60='$op_60[$x]',ned_60='$ned_60[$x]',op_30m='$op_30m[$x]',ned_30m='$ned_30m[$x]',pris_op='$pris_op[$x]',pris_ned='$pris_ned[$x]',tekst='$vare_tekst[$x]',procent='0' where id='$enhed_id[$x]' and loen_id='$id'";
						$qtxt = "update loen_enheder set ";
						$qtxt.= "op='$op[$x]',ned='$ned[$x]',op_25='$op_25[$x]',ned_25='$ned_25[$x]',";
						$qtxt.= "op_30='$op_30[$x]',ned_30='$ned_30[$x]',op_40='$op_40[$x]',ned_40='$ned_40[$x]',";
						$qtxt.= "op_60='$op_60[$x]',ned_60='$ned_60[$x]',op_70='$op_70[$x]',ned_70='$ned_70[$x]',";
						$qtxt.= "op_100='$op_100[$x]',ned_100='$ned_100[$x]',op_160='$op_160[$x]',ned_160='$ned_160[$x]',";
						$qtxt.= "op_30m='$op_30m[$x]',ned_30m='$ned_30m[$x]',pris_op='$pris_op[$x]',";
						$qtxt.= "pris_ned='$pris_ned[$x]',tekst='$vare_tekst[$x]',procent='0' where id='$enhed_id[$x]' and loen_id='$id'";
					}	else $qtxt = "delete from loen_enheder where id='$enhed_id[$x]' and loen_id='$id'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				} elseif (($op[$x] || $ned[$x]) && (!$afvist || $afvist_pga)) {
#cho "C insert into loen_enheder (loen_id,vare_id,op,ned,pris_op,pris_ned,tekst,procent) values ('$id','$vare_id[$x]','$op[$x]','$ned[$x]','$pris_op[$x]','$pris_ned[$x]','$vare_tekst[$x]','0')<br>";
					if (is_numeric($vare_id[$x])) {
						$qtxt = "insert into loen_enheder ";
						$qtxt.= "(loen_id,vare_id,op,ned,op_25,ned_25,op_30,ned_30,op_40,ned_40,op_60,ned_60,op_70,ned_70,";
						$qtxt.= "op_100,ned_100,op_160,ned_160,op_30m,ned_30m,pris_op,pris_ned,tekst,procent,varenr) values ";
						$qtxt.= "('$id','$vare_id[$x]','$op[$x]','$ned[$x]','$op_25[$x]','$ned_25[$x]','$op_30[$x]','$ned_30[$x]',";
						$qtxt.= "'$op_40[$x]','$ned_40[$x]','$op_60[$x]','$ned_60[$x]','$op_70[$x]','$ned_70[$x]',";
						$qtxt.= "'$op_100[$x]','$ned_100[$x]','$op_160[$x]','$ned_160[$x]','$op_30m[$x]','$ned_30m[$x]',";
						$qtxt.= "'$pris_op[$x]','$pris_ned[$x]','$vare_tekst[$x]','0','$vare_nr[$x]')";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
				}
			}

			for ($x=0;$x<count($a_stk);$x++) {
				$a_stk[$x]  = usdecimal($a_stk[$x])*1;
				$a_pris[$x] = usdecimal($a_pris[$x])*1;
				$a_txt[$x]  = db_escape_string(trim($a_txt[$x]));
				if (!isset($a_pct[$x]) || $a_pct[$x]=='') $a_pct[$x]=100;
				else $a_pct[$x]=usdecimal($a_pct[$x]);
				$akksum+=$a_stk[$x]*$a_pris[$x];
				if (isset($a_id[$x]) && $a_id[$x] && !$afvist) {
#cho "Stk: $a_stk[$x] ID: $a_id[$x]<br>";
					if ($a_stk[$x]) {
					#cho "update loen_enheder set op='$a_stk[$x]',ned='0',pris_op='$a_pris[$x]',pris_ned='0',tekst='$a_txt[$x]',procent='$a_pct[$x]' where id='$a_id[$x]' and loen_id='$id'<br>";
						db_modify("update loen_enheder set op='$a_stk[$x]',ned='0',pris_op='$a_pris[$x]',pris_ned='0',tekst='$a_txt[$x]',procent='$a_pct[$x]' where id='$a_id[$x]' and loen_id='$id'",__FILE__ . " linje " . __LINE__);
					} else {
#cho "delete from loen_enheder where id='$a_id[$x]' and loen_id='$id'<br>";
						db_modify("delete from loen_enheder where id='$a_id[$x]' and loen_id='$id'",__FILE__ . " linje " . __LINE__);
					}
				} elseif ($a_stk[$x]) {
#cho "E insert into loen_enheder (loen_id,vare_id,op,ned,pris_op,pris_ned,tekst,procent) values ('$id','0','$a_stk[$x]','0','$a_pris[$x]','0','$a_txt[$x]','$a_pct[$x]')<br>";
					db_modify("insert into loen_enheder (loen_id,vare_id,op,ned,pris_op,pris_ned,tekst,procent) values ('$id','0','$a_stk[$x]','0','$a_pris[$x]','0','$a_txt[$x]','$a_pct[$x]')",__FILE__ . " linje " . __LINE__);
				}
			}
		} # endif ($loen_art=='akk_afr')

	} elseif ($godkend=ifset($_POST, 'godkend')) {
		$sag_id = ifset($_POST, 'sag_id', 0);
		$opg_id = ifset($_POST, 'opg_id', 0);
#cho "$sag_id ".$_POST['sag_id'],"<br>";
		$godkendt    = date("U");
		$godkendt_af = $brugernavn;
		if ($id) {
			db_modify("update loen set godkendt='$godkendt',godkendt_af='$godkendt_af' where id='$id'",__FILE__ . " linje " . __LINE__);
			$qtxt ="update loen set godkendt='$godkendt',godkendt_af='$godkendt_af' ";
			$qtxt.="where master_id='$id' and sag_id='$sag_id' and opg_id ='$opg_id' and afvist='' and coalesce(afregnet,'')='' and coalesce(afsluttet,'')!=''";# 20170524 Tilføjet  "and  afvist=''"
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			db_modify("update loen set master_id='0' where master_id='$id' and coalesce(afregnet,'')='' and (sag_id!='$sag_id' or opg_id !='$opg_id')",__FILE__ . " linje " . __LINE__);
			transaktion('commit');
			print "<BODY onLoad=\"javascript:alert('".findtekst('3016|Sedlen er godkendt', $sprog_id)."!')\">";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=loen.php?funktion=loenliste\">";
			return;
		}
	} elseif ($slet=ifset($_POST, 'slet')) {
		if ($id) {
			db_modify("delete from loen where id='$id'",__FILE__ . " linje " . __LINE__);
			db_modify("delete from loen_enheder where loen_id='$id'",__FILE__ . " linje " . __LINE__);
		}
		transaktion('commit');
		print "<BODY onLoad=\"javascript:alert('".findtekst('3017|Sedlen er slettet', $sprog_id)."!')\">";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=loen.php?funktion=loenliste\">";
		return;
	}
#xit;
	$canEditSlip = false;
	$renderCaseLocked = $transferSaved;
	if (!$transferSaved) {
		transaktion('commit');
		transaktion('begin');
		$renderSlip = loenLockSlip((int)$id, null, $renderLockedCases);
		$renderCaseLocked = $renderSlip && loenSlipCaseLocked($renderSlip, $renderLockedCases);
		$renderOwner = $renderSlip && db_escape_string((string)$renderSlip['oprettet_af']) === $brugernavn;
		$canEditSlip = $renderCaseLocked && loenMayChange($renderSlip, $renderOwner, $approver, 'gem');
	}
	$allowRenderWrites = !$datoMangler && $canEditSlip;
	$id       = (int)$id;
	$ansat_id = array();
	$loen_km  = array();
	if ($r=db_fetch_array(db_select("select * from loen where id = '$id'",__FILE__ . " linje " . __LINE__))) {
		$loen_nr      = (int)$r['nummer'];
		$loen_tekst   = $r['tekst'];
		$hvem         = $r['hvem'];
		$sag_id       = (int)$r['sag_id'];
		$opg_id       = (int)$r['opg_id'];
		$sag_ref      = $r['sag_ref'];
		$loendate     = $r['loendate'];
		$oprettet     = $r['oprettet'];
		$afsluttet    = $r['afsluttet'];
		$godkendt     = $r['godkendt'];
		$afvist       = $r['afvist'];
		$afregnet     = $r['afregnet'];
		$oprettet_af  = $r['oprettet_af'];
		$afsluttet_af = $r['afsluttet_af'];
		$godkendt_af  = $r['godkendt_af'];
		$afvist_af    = $r['afvist_af'];
		$afvist_pga   = $r['afvist_pga'];
		$listevalg    = $r['kategori'];
		$loen         =$r['loen'];
		$sum          =$r['sum'];
		$master_id    =$r['master_id'];
#cho "S $sum<br>";
		$loen_art     = $r['art'];
		$feriefra     = $r['feriefra']; // indsat 20140627
		$ferietil     = $r['ferietil']; // indsat 20140627
		if ($loen_art=='akk_afr' && !$afsluttet) {
			$ansatte   = NULL;
			$datoer    = NULL;
			$fordeling = $r['fordeling'];
			$loen_fordeling = explode(chr(9),$fordeling);
			$timer     = NULL;
			$t50pct    = NULL;
			$t100pct   = NULL;
			$loen_dato = NULL;
			$skur1     = array();
			$skur2     = array();
			$korsel    = NULL;
#			$fordeling = NULL;
		} else {
			$ansatte   = $r['ansatte'];
			$datoer    = $r['datoer'];
			$fordeling = $r['fordeling'];
			$timer     = $r['timer'];
			$t50pct    = $r['t50pct'];
			$t100pct   = $r['t100pct'];
			$ht        = $r['hourtype'];
			$mentor    = $r['mentor'];
			$mentorRate= $r['mentor_rate'];
			list($skur1,$skur2)        = explode("|",$r['skur']);
			list($km,$km_sats,$km_fra) = explode("|",$r['korsel']);
#cho "$km,$km_sats,$km_fra<br>";
		if ($ansatte) {
				$ansat_id       = explode(chr(9),$ansatte);
				$loen_fordeling = explode(chr(9),$fordeling);
				$loen_date      = explode(chr(9),$datoer);
				$loen_loen      = explode(chr(9),$loen);
#cho __line__." $timer<br>";
				$loen_timer     = explode(chr(9),$timer);
				$loen_50pct     = explode(chr(9),$t50pct);
				$loen_100pct    = explode(chr(9),$t100pct);
				$loen_skur1     = explode(chr(9),$skur1);
				$loen_skur2     = explode(chr(9),$skur2);
				$loen_mentor    = explode(chr(9),$mentor);
				$loen_km        = explode(chr(9),$km);
				$loen_timeArt   = explode(chr(9),$ht);
			}
		}
	}
	if ($datoMangler) $listevalg = (int)ifset($_POST, 'listevalg', 0); # 20261104 SST-943 the list type that was on the screen
	$qtxt = "select var_value from settings where var_name = 'hideSalary'";
	if ($p=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)))	$hideSalary = $p['var_value'];
	else $hideSalary = NULL;

	if ($loen_art=='akkord' || $loen_art=='akktimer'){ #Hvis masteren er afvist og master_id ikke er fjernet fjernes master_id så der kan opsamles igen
		if ($master_id) {
#cho "select nummer from loen where id='$master_id'<br>";
			if ($r2=db_fetch_array(db_select("select nummer from loen where id='$master_id' and sag_id='$sag_id' and opg_id='$opg_id'",__FILE__ . " linje " . __LINE__))) {
				$master_nr = $r2['nummer'];
#cho "Bundet på seddel nr $master_nr<br>";
			}	else {
#cho "update loen set master_id='0',godkendt='' where id='$id'<br>";
				if ($allowRenderWrites) db_modify("update loen set master_id='0' where id='$id'",__FILE__ . " linje " . __LINE__); # 20261104 SST-943 not when the save was stopped #20161012 Fjernet godkendt='' da udbetalte sedler bliver afregnet igen.
				$master_id = NULL;
				$master_nr = NULL;
#				$godkendt=NULL; #20161012
			}
		}
	}
	if (!$afsluttet) {
		$r = db_fetch_array(db_select("select * from grupper where art='loen'",__FILE__ . " linje " . __LINE__));
		list($skur_sats1,$skur_sats2) = explode(chr(9),$r['box1']);
		$sygdom_sats = $r['box2'];
		$skole_sats  = $r['box3'];
		$plads_sats  = $r['box7'];
		list($traineemdr,$traineepct) = explode(chr(9),$r['box5']);
		list($km_sats,$km_fra) = explode(chr(9),$r['box6']);
		//list($overtid_50pct,$overtid_100pct)=explode(chr(9),$r['box8']);
		$qtxt = "select var_value from settings where var_name = 'mentorRate'";
		if ($p=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)))	$mentorRate = (float)$p['var_value'];
		else $mentorRate = 0;
	}

	$dyrtidRosterRevision = '';
	if ($loen_art=='akk_afr' && $sag_id && !$afsluttet) {
		$dyrtidRoster = akkDyrtidRoster($id, $sag_id, $opg_id);
		$dyrtidRosterRevision = akkDyrtidRosterRevision($sag_id, $opg_id, $dyrtidRoster);
		foreach ($dyrtidRoster as $r) {
			if ($ansatte){ # 20141103
				$ansatte  .= chr(9).$r['ansatte'];
				$fordeling.= chr(9).$r['fordeling'];
				$loen     .= chr(9).$r['loen'];
#cho __line__." ".$r['timer']."<br>";
				$timer    .= chr(9).$r['timer'];
				$t50pct   .= chr(9).$r['t50pct'];
				$t100pct  .= chr(9).$r['t100pct'];
				$mentor   .= chr(9).$r['mentor'];
				list($s1,$s2) = explode("|",$r['skur']);
				$skur1    .= chr(9).$s1;
				$skur2    .= chr(9).$s2;
				list($k1,$km_sats,$km_fra) = explode("|",$r['korsel']);
				$km.= chr(9).$k1;
			} else {
				$ansatte   = $r['ansatte'];
				$fordeling = $r['fordeling'];
				$loen      = $r['loen'];
				$timer     = $r['timer'];
				$t50pct    = $r['t50pct'];
				$t100pct   = $r['t100pct'];
				$mentor    = $r['mentor'];
				list($s1,$s2) = explode("|",$r['skur']);
				$skur1     = $s1;
				$skur2     = $s2;
				list($k1,$km_sats,$km_fra) = explode("|",$r['korsel']);
				$km        = $k1;
			}
			for($x=0;$x<=substr_count($r['ansatte'],chr(9));$x++) {
if ($brugernavn == 'saldi') echo "$r[loendate]<br>";
				($ldate)?$ldate.=chr(9).$r['loendate']:$ldate=$r['loendate'];
			}
			$tmp = array(); #20131003 + næste 4 linjer
			$tmp = explode(chr(9),$r['ansatte']);
			for($x=0;$x<count($tmp);$x++) {
				($akk_nr)?$akk_nr.=chr(9).$r['nummer']:$akk_nr=$r['nummer'];
			}
		}
		$dyrtidUdenDato = akkDyrtidUdenDato($id, $sag_id, $opg_id); # 20261106 SST-961
		if ($ansatte) {
			$akkord_nr      = explode(chr(9),$akk_nr); #20131003
			$ansat_id       = explode(chr(9),$ansatte);
			$loen_fordeling = explode(chr(9),$fordeling);
			$loen_loen      = explode(chr(9),$loen);
			$loen_timer     = explode(chr(9),$timer);
			$loen_50pct     = explode(chr(9),$t50pct);
			$loen_100pct    = explode(chr(9),$t100pct);
			$loen_date      = explode(chr(9),$ldate);
			$loen_skur1     = explode(chr(9),$skur1);
			$loen_skur2     = explode(chr(9),$skur2);
			$loen_mentor    = explode(chr(9),$mentor);
			$loen_km        = explode(chr(9),$km);
		}
	}
	$x=0;
	$a_id=array();$a_vare_id=array();$a_stk=array();$a_txt=array();$a_pris=array();$a_pct=array();
	$qtxt="SELECT * FROM loen_enheder WHERE loen_id = '$id' and vare_id = '0'";
	$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$a_id[$x]      = $r['id'];
		$a_vare_id[$x] = $r['vare_id'];
		$a_stk[$x]     = $r['op']*1;
		$a_txt[$x]     = $r['tekst'];
		$a_pris[$x]    = $r['pris_op']*1;
		$a_pct[$x]     = $r['procent']*1;
		$x++;
	}
	if ($sag_id) {
		$x=0;
		if ($afsluttet) $qtxt = "SELECT * FROM opgaver where id = '$opg_id'"; #20240617
		elseif ($opg_id) {
			$qtxt = "SELECT * FROM opgaver where id = '$opg_id' OR ";
			$qtxt.= "(status != 'Ordrebekræftelse' AND status != 'Tilbud' ";
			$qtxt.= "AND status != 'Afsluttet' AND assign_to = 'sager' AND assign_id = '$sag_id') ORDER BY nr";
		} else {
			$qtxt = "SELECT * FROM opgaver WHERE status != 'Ordrebekræftelse' AND status != 'Tilbud' ";
			$qtxt.= "AND status != 'Afsluttet' AND assign_to = 'sager' AND assign_id = '$sag_id' ORDER BY nr";
		}
		$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$opgave_id[$x]=$r['id'];
			$opgave_nr[$x]=$r['nr'];
			$opgave_beskrivelse[$x]=$r['beskrivelse'];
			$x++;
		}
	}
	$aa_sum=0;
	$aa_v_id=array();
	$x=0;
	if ($loen_art=='akk_afr' || $loen_art=='akkord') {
		$q=db_select("SELECT * FROM loen_enheder WHERE loen_id = '$id'",__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if (!in_array($r['vare_id'],$aa_v_id) || $r['vare_id']<0) { #20130607
				if ($r['vare_id']) $aa_v_id[$x]=$r['vare_id'];
				$aa_sum+=($r['op']*$r['pris_op']);
				$aa_sum+=($r['op_25']*$r['pris_op']*0.25);
				$aa_sum+=($r['op_30']*$r['pris_op']*0.30);
				$aa_sum+=($r['op_40']*$r['pris_op']*0.4);
				$aa_sum+=($r['op_60']*$r['pris_op']*0.6);
				$aa_sum+=($r['op_70']*$r['pris_op']*0.70);
				$aa_sum+=($r['op_100']*$r['pris_op']*1);
				$aa_sum+=($r['op_160']*$r['pris_op']*1.6);
				$aa_sum+=($r['op_30m']*$r['pris_op']*0.1);
				$aa_sum+=($r['ned']*$r['pris_ned']);
				$aa_sum+=($r['ned_25']*$r['pris_ned']*0.25);
				$aa_sum+=($r['ned_30']*$r['pris_ned']*0.30);
				$aa_sum+=($r['ned_40']*$r['pris_ned']*0.4);
				$aa_sum+=($r['ned_60']*$r['pris_ned']*0.6);
				$aa_sum+=($r['ned_70']*$r['pris_ned']*0.70);
				$aa_sum+=($r['ned_100']*$r['pris_ned']*1);
				$aa_sum+=($r['ned_160']*$r['pris_ned']*1.6);
				$aa_sum+=($r['ned_30m']*$r['pris_ned']*0.1);
				$x++;
			} elseif ($allowRenderWrites) db_modify("delete from loen_enheder WHERE id = '$r[id]'",__FILE__ . " linje " . __LINE__); # 20261104 SST-943 not when the save was stopped

#cho "$r[vare_id] || $r[tekst] $r[op] $r[ned]<br>";
#cho "$r[op]*$r[pris_op] | $r[ned]*$r[pris_ned] |".$r['op']*$r['pris_op']."|".$r['ned']*$r['pris_ned']."| aa_sum $aa_sum<br>";
		}
	}
	$aa_sum80 = $aa_sum*0.8;
	$aa_sum20 = $aa_sum*0.2;
	$qtxt     = "select sagsnr,udf_addr1 from sager where id = '$sag_id'";
	if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		$sag_nr=$r['sagsnr'];
		$sag_addr=$r['udf_addr1'];
	} else {
		$sag_nr   = null;
		$sag_addr = NULL;
	}

	$x    = 0;
	$qtxt = "select * from settings where var_grp='casePayment'";
	$q    = db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		$hourTypes[$x]      = $r['var_name'];
		$hourDescription[$x]= $r['var_description'];
		$hourValue[$x]      = $r['var_value'];
		$x++;
	}


	for ($x=0;$x<count($ansat_id);$x++) {
		if ($ansat_id[$x]) { #20250305
			$ansat_id[$x]         = (int)$ansat_id[$x];
			$r=db_fetch_array(db_select("select * from ansatte where id = '$ansat_id[$x]'",__FILE__ . " linje " . __LINE__));
			$medarb_nr[$x]        = $r['nummer'];
			$medarb_navn[$x]      = $r['navn'];
#cho "$medarb_nr[$x] $medarb_navn[$x]<br>";
			$medarb_trainee[$x]   = $r['trainee'];
			$medarb_startdate[$x] = $r['startdate'];
			$medarb_loen[$x]      = (float)str_replace(",",".",$r['loen']);
			$medarb_extraloen[$x] = (float)str_replace(",",".",$r['extraloen']);
#cho "$medarb_trainee[$x] t $traineemdr $traineepct<br>";
		}
	}
	($afsluttet || $godkendt || ($id && !$canEditSlip))?$readonly="readonly=\"readonly\"":$readonly=NULL;
	($afsluttet)?$status=findtekst('3026|Afventer godk.', $sprog_id):$status=findtekst('3027|Under indtast.', $sprog_id);
	if($godkendt)$status=findtekst('2937|Godkendt', $sprog_id);
	if($afvist)$status=findtekst('3011|Afvist', $sprog_id);

	$y=0;
#	$q=db_select("select id,kodenr,art,box1 from grupper where art ='V_CAT' order by box1",__FILE__ . " linje " . __LINE__);
#	while ($r=db_fetch_array($q)) {
#		$y++;
#		$cat_id[$y]=$r['kodenr'];
#		$cat_navn[$y]=$r['box1'];
#	}
	if (!$regnaar) { # 20240409
		$qtxt    = "select max(kodenr) as kodenr from grupper where art = 'RA'";
		$r       = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$regnaar = $r['kodenr'];
	}
	$qtxt = "select id,kodenr,beskrivelse from grupper where ";
	$qtxt.= "art ='VG' and box10='on' and fiscal_year = '$regnaar' order by beskrivelse";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		$cat_id[$y]=$r['kodenr'];
		$cat_navn[$y]=$r['beskrivelse'];
		$y++;
	}

	$antal_cat=$y;
	$employeeCount = count($ansat_id);
	$l_timer = 0;
	for ($x = 0; $x <= $employeeCount; $x++) {
		$fordel_timer[$x] = 0;
		if (isset($loen_timer[$x])) {
			$fordel_timer[$x] = $loen_fordeling[$x]
				? (float)$loen_timer[$x] * (float)$loen_fordeling[$x] / 100
				: (float)$loen_timer[$x];
			$l_timer += $fordel_timer[$x];
		}
	}
	$f_sum = 0;
	$t_sum = $t_sum_total = $aa_sum_total = 0;
	if ($loen_art!='aconto' && $loen_art!='regulering') $sum=0;
	$aa = $employeeCount;
	if ($aa<1) $aa++;
	if ($loen_art=='akk_afr' || $readonly) {
		$beskyttet="readonly='readonly'";
		$aa--;
	} elseif ($loen_art=='aconto' || $loen_art=='regulering') $aa=0;
	for($x=0; $x<=$aa;$x++) { # Must be <=
		$aa_belob[$x]=0;
#					$loen_sum[$x]=0;
		if ($loen_art!='akk_afr')        $loen_date[$x]      = $loendate;
		if (!isset($ansat_id[$x]))       $ansat_id[$x]       = NULL;
		if (!isset($medarb_nr[$x]))      $medarb_nr[$x]      = NULL;
		if (!isset($medarb_navn[$x]))    $medarb_navn[$x]    = NULL;
		if (!isset($loen_fordeling[$x])) $loen_fordeling[$x] = NULL;
		if (!isset($loen_loen[$x]))      $loen_loen[$x]      = 0;
		if (!isset($loen_timer[$x]))     $loen_timer[$x]     = 0;
		$loen_50pct[$x] = if_isset($loen_50pct[$x],0);
		if (!isset($loen_100pct[$x])) $loen_100pct[$x]=0;
		if (!isset($loen_date[$x]))      $loen_date[$x]=NULL;
		$l_skur1[$x]=NULL;
		if (!isset($loen_skur1[$x]) || !$loen_skur1[$x]) $loen_skur1[$x]=0;
		elseif ($loen_skur1[$x]>0) $l_skur1[$x]="checked='checked'";
		$l_skur2[$x]=NULL;
		if (!isset($loen_skur2[$x]) || !$loen_skur2[$x]) $loen_skur2[$x]=0;
		elseif ($loen_skur2[$x]>0) $l_skur2[$x]="checked='checked'";
#					$l_mentor[$x]=NULL;
#					if (!isset($loen_mentor[$x])) $loen_mentor[$x]=0;
#					elseif ($loen_mentor[$x]>0) $l_mentor[$x]="checked='checked'";
		$loen_mentor[$x] = (float)if_isset($loen_mentor[$x],0);
		$loen_km[$x]     = (float)if_isset($loen_km[$x],0);
		if (!$afsluttet && $ansat_id[$x]) {
			if ($loen_art=='sygdom') $loen_loen[$x]=$sygdom_sats;
			elseif ($loen_art=='barn_syg') $loen_loen[$x]=$sygdom_sats;
			elseif ($loen_art=='skole') $loen_loen[$x]=$skole_sats;
			elseif ($loen_art=='plads') $loen_loen[$x]=$plads_sats;
			elseif ($loen_art=='timer') {
				if ( $loen_timeArt[$x] ) {
					for ( $h=0; $h < count($hourTypes); $h++) {
						if ( $loen_timeArt[$x] == $hourTypes[$h]) $loen_loen[$x]=$hourValue[$h];
					}
				} else $loen_loen[$x]=$medarb_loen[$x];#+$medarb_extraloen[$x];
			} else $loen_loen[$x]=$medarb_extraloen[$x];
		}
		if (!is_numeric($loen_loen[$x]))   $loen_loen[$x]   = 0;
		if (!is_numeric($loen_timer[$x]))  $loen_timer[$x]  = 0;
		if (!is_numeric($loen_50pct[$x]))  $loen_50pct[$x]  = 0;
		if (!is_numeric($loen_100pct[$x])) $loen_100pct[$x] = 0;
		$loen_mentor[$x] = (float)$loen_mentor[$x];

		if (!isset($skur1[$x])) $skur1[$x] = 0;
		if (!isset($skur2[$x])) $skur2[$x] = 0;

		$t_belob[$x] =
		$loen_loen[$x]  * $loen_timer[$x] +
		$overtid_50pct  * $loen_50pct[$x] +
		$overtid_100pct * $loen_100pct[$x];
		if ($loen_mentor[$x]) {
			$t_belob[$x] += $mentorRate * $loen_mentor[$x];
		}
		if ($loen_timer[$x] && $l_timer) $aa_belob[$x]=$aa_sum/$l_timer*$fordel_timer[$x];
		$loen_sum[$x]=
		$t_belob[$x]+
		$aa_belob[$x]+
		$loen_skur1[$x]+
		$loen_skur2[$x];
		###
		$t_sum_total += $t_belob[$x];
		###
		if ($loen_date[$x] && ($loen_km[$x] || $skur1[$x] || $skur2[$x])){ #20180117
			$t_km = 0;
			$tjek = 0;
			$qtxt = "select * from loen where (art='akktimer' or art='akkord' or art='timer') ";
			$qtxt.= "and loendate='$loen_date[$x]' and nummer < '$loen_nr' and afvist = '' order by id";
			$q=db_select($qtxt,__FILE__ . " linje " . __LINE__); # finder hvormeget kørsel personen har haft samme dag. (incl aktuelle seddel).
			while ($r=db_fetch_array($q)) {
				$a=explode(chr(9),$r['ansatte']);
				if (in_array($ansat_id[$x],$a)) {
					$k=explode("|",$r['korsel']);
					for ($i=0;$i<count($a);$i++) { #20150623
						if ($a[$i]==$ansat_id[$x]) {
							if ($k[0]) $t_km+=(float)$k[0];
						}
					}
				}
				$tjek=1;
			} # 20150617 Flytte fra over '$fratræk' længere nede da km blev forkert
			if ($t_km==$loen_km[$x]) {
				if ($km_fra<=$loen_km[$x]) {
					$fratraek[$x]=$km_fra;
				}	else $fratraek[$x]=$loen_km[$x];
			} elseif ($t_km-$loen_km[$x]<$km_fra) $fratraek[$x]=$km_fra-$t_km; # 20150928
			if ($fratraek[$x]<0) $fratraek[$x]=0;
		}
		if (!isset($fratraek[$x])) $fratraek[$x] = 0;
		(float)$km_sats;
		if (!$km_sats) $km_sats = 0;
		if ($loen_km[$x] >= $fratraek[$x]) $loen_sum[$x]+=($loen_km[$x]-$fratraek[$x])*$km_sats;
		else $fratraek[$x]=$loen_km[$x]; # 20151009
		if ($x<=count($ansat_id)) $sum+=$loen_sum[$x];
		if ($x<=count($ansat_id)) $timersum += $loen_timer[$x]; # 20160819
		$t_sum+=$fordel_timer[$x];
		if (!isset($loen_loen[$x])   || !$loen_loen[$x])   $loen_loen[$x]    = 0;
		if (!isset($loen_timer[$x])  || !$loen_timer[$x])  $loen_timer[$x]   = 0;
		if (!isset($loen_50pct[$x])  || !$loen_50pct[$x])  $loen_50pct[$x]   = 0;
		if (!isset($loen_100pct[$x]) || !$loen_100pct[$x]) $loen_100pct[$x]  = 0;
		if (!isset($loen_mentor[$x]) || !$loen_mentor[$x]) $loen_mentor[$x]  = 0;
		if (!isset($loen_km[$x])     || !$loen_km[$x])     $loen_km[$x]      = 0;
		if (!isset($loen_sum[$x])    || !$loen_sum[$x])    $loen_sum[$x]     = 0;
	}
	if ($allowRenderWrites || $transferSaved) {
		db_modify("update loen set sum='$sum' where id='$id'", __FILE__ . " linje " . __LINE__);
	}
	if ($transferSaved) {
		if (!loenCommitAction()) {
			loenSaveError('salary.transfer_failed|Lønsedlen kunne ikke overføres', $sprog_id, 500);
			return;
		}
		if ($redirectAfterTransfer) {
			print '<meta http-equiv="refresh" content="0;URL=loen.php?funktion=loenliste">';
		}
	}

	$datotext_error = $datotext_errortxt = NULL;
	if ($loendate=='1970-01-01' || $datoMangler) { # 20261104 SST-943 also when Gem/Overfør was stopped for a missing date
		if ($loendate=='1970-01-01') $loendate = '';
		$loendato = '';
		$datotext_errortxt = "<span style=\"color: red;\">".findtekst('3019|Dato ikke udfyldt', $sprog_id)."</span>";
		if ($datoMangler) $datotext_errortxt .= " <span style=\"color: red;\"><b>".findtekst('5280|Obs - Du har ikke gemt.', $sprog_id)."</b> ".findtekst('8420|Beløb og summer er ikke opdateret, før sedlen er gemt med dato.', $sprog_id)."</span>";
		$datotext_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
/*
		$weekdays = array('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday');
		$ugedage  = array('Mandag','Tirsdag','Onsdag','Torsdag','Fredag','Lørdag','Søndag');
		$months   = array('January','February','March','May','June', 'July','October');
		$maaneder = array('Januar','Februar','Marts','Maj','Juni', 'Juli','Oktober');
*/
		$loendato=dkdato($loendate);
		if ($sprog_id == 2) { $date_locale = 'en_GB'; $date_pattern = 'EEEE d MMMM y'; }
		elseif ($sprog_id == 3) { $date_locale = 'nb_NO'; $date_pattern = 'EEEE d. MMMM y'; }
		else { $date_locale = 'da_DK'; $date_pattern = 'EEEE d. MMMM y'; }
		setlocale(LC_TIME, $date_locale.'.UTF-8');
#		setlocale(LC_ALL, );
		if ($loendate==NULL) {
			$loen_datotext = NULL;
		} elseif (!class_exists(IntlDateFormatter::class)) {
			$loen_datotext = $loendato;
		} else {

			$fmt = new IntlDateFormatter(
				$date_locale,
				IntlDateFormatter::FULL,
				IntlDateFormatter::NONE,
				'Europe/Copenhagen'
			);
			$fmt->setPattern($date_pattern);
			$loen_datotext = $fmt->format(new DateTime($loendate));
#			if ($db_encode=='UTF8') $loen_datotext=utf8_encode($loen_datotext);

			$dato = date('d-m-y');
			$tid  = date('H:i');
		}
	}
	/* Validering når lønseddel indlæses */ #20150623-1
	if (strstr($loen_art,'akk') && $sag_nr === null) {
		$sagsnr_errortxt = "<span style=\"color: red;\">".findtekst('3020|Sagsnr. ikke valgt', $sprog_id)."</span>";
		$sagsnr_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
		$sagsnr_errortxt = NULL;
		$sagsnr_error    = NULL;
	}
	if ((strstr($loen_art,'akk') || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='timer') && !$opg_id) {
		$opgnr_errortxt = "<span style=\"color: red;\">".findtekst('3021|Opgave ikke valgt', $sprog_id)."</span>";
		$opgnr_error    = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
		$opgnr_errortxt = NULL;
		$opgnr_error    = NULL;
	}
	if (!$feriefra && $ferietil) {
		$feriefratil_errortxt = "<span style=\"color: red;\">".findtekst('3022|Ferie Fra er ikke valgt', $sprog_id)."</span>";
		$feriefra_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} elseif ($feriefra && !$ferietil) {
		$feriefratil_errortxt = "<span style=\"color: red;\">".findtekst('3023|Ferie Til er ikke valgt', $sprog_id)."</span>";
		$ferietil_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} elseif (!$feriefra && !$ferietil) {
		$feriefratil_errortxt = "<span style=\"color: red;\">".findtekst('3024|Ferie Fra og Til er ikke valgt', $sprog_id)."</span>";
		$feriefra_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
		$ferietil_error       = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
		$feriefratil_errortxt = NULL;
		$feriefra_error       = NULL;
		$ferietil_error       = NULL;
	}
	if(!$loen_tekst && ((strstr($loen_art,'akk')) || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='timer' || $loen_art=='kontor')) {
		$loentext_errortxt = "<span style=\"color: red;\">".findtekst('3025|Udført er ikke udfyldt', $sprog_id)."</span>";
		$loentext_error = "style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;width: 560px;\"";
		//print "<BODY onLoad=\"javascript:alert('Udført er ikke udfyldt')\">"; // laves o til css-validering??
	} else {
		$loentext_errortxt = NULL;
		$loentext_error    = NULL;
	}

	if ($datoMangler) { # 20261104 SST-943 the fields show what was typed, so the messages about the stored slip are left out
		$sagsnr_errortxt = $sagsnr_error = $opgnr_errortxt = $opgnr_error = $loentext_errortxt = $loentext_error = NULL;
		$feriefratil_errortxt = $feriefra_error = $ferietil_error = NULL;
	}

#######################################
	print "<div id=\"printableArea\">\n";
	print "<form name=\"loen\" action=\"loen.php?funktion=ret_loen\" method=\"post\">
		<input type=\"hidden\" name=\"id\" value=\"$id\">
		<input type=\"hidden\" name=\"sag_id\" value=\"$sag_id\">
		<input type=\"hidden\" name=\"opg_id\" value=\"$opg_id\">
		<input type=\"hidden\" name=\"gl_opg_id\" value=\"$opg_id\">
		<input type=\"hidden\" name=\"dyrtid_roster\" value=\"$dyrtidRosterRevision\">
		<input type=\"hidden\" name=\"sag_nr\" value=\"$sag_nr\">
		<input type=\"hidden\" name=\"sag_ref\" value=\"$sag_ref\">
		<input type=\"hidden\" name=\"loen_nr\" value=\"$loen_nr\">
		<input type=\"hidden\" name=\"oprettet\" value=\"$oprettet\">
		<input type=\"hidden\" name=\"afsluttet\" value=\"$afsluttet\">
		<input type=\"hidden\" name=\"godkendt\" value=\"$godkendt\">
		<input type=\"hidden\" name=\"loen_tekst\" value=\"$loen_tekst\">"; #20150618
		if (!$afsluttet) {
			print "<input type=\"hidden\" name=\"skur_sats1\" value=\"$skur_sats1\">
			<input type=\"hidden\" name=\"skur_sats2\" value=\"$skur_sats2\">
			<input type=\"hidden\" name=\"km_sats\" value=\"$km_sats\">
			<input type=\"hidden\" name=\"km_fra\" value=\"$km_fra\">
			<input type=\"hidden\" name=\"mentorRate\" value=\"$mentorRate\">";
		}
		for($x=0;$x<count($a_id);$x++) print "<input type=\"hidden\" name=\"a_id[$x]\" value=\"$a_id[$x]\">";
		for ($x=0;$x<$employeeCount;$x++) {
			print "<input type=\"hidden\" name=\"ansat_id[$x]\" value=\"$ansat_id[$x]\">";
			# print "<input type=\"hidden\" name=\"loen_id[$x]\" value=\"$loen_id[$x]\">";
		}
		if ($db=='stillads_14' || $db=='udvikling_2') {
			$loenart_1 = array('akkord','timer','torretid','plads','skole','sygdom','barn_syg','ferie');
			$loenart_2 = array(findtekst('2801|Timepris, Akkord', $sprog_id),findtekst('2802|Timeløn', $sprog_id),findtekst('2803|Timeløn, Tørretid', $sprog_id),findtekst('2804|Pladsarbejde', $sprog_id),findtekst('2805|Skoleophold', $sprog_id),findtekst('2806|Sygdom', $sprog_id),findtekst('2807|Barn syg', $sprog_id),findtekst('2808|Ferie', $sprog_id));
		} else {
			$loenart_1 = array('aconto','akktimer','akk_afr','akkord','timer','kontor','plads','skole','sygdom','barn_syg','ferie');
			$loenart_2 = array(findtekst('2998|Aconto', $sprog_id),findtekst('2809|Dyrtid', $sprog_id),findtekst('2810|Akkordafregning', $sprog_id),findtekst('2811|Akkord med dyrtid', $sprog_id),findtekst('2802|Timeløn', $sprog_id),findtekst('2999|Kontorarbejde', $sprog_id),findtekst('2804|Pladsarbejde', $sprog_id),findtekst('2805|Skoleophold', $sprog_id),findtekst('2806|Sygdom', $sprog_id),findtekst('2807|Barn syg', $sprog_id),findtekst('2808|Ferie', $sprog_id));
		}
		// loen.php skips the charset of online.php, so it is taken from the database encoding, as in rates.php.
		$loenartCharset = $charset ? $charset : (($db_encode == 'UTF8') ? 'UTF-8' : 'ISO-8859-1');
		// A slip whose type is not in the list above keeps it as an option. Otherwise the select shows the first type, and Gem writes that over loen.art.
		if ($loen_art && !in_array($loen_art, $loenart_1)) {
			$loenartTekst = array(
				'aconto'     => findtekst('2998|Aconto', $sprog_id),
				'akktimer'   => findtekst('2809|Dyrtid', $sprog_id),
				'akk_afr'    => findtekst('2810|Akkordafregning', $sprog_id),
				'akkord'     => findtekst('2811|Akkord med dyrtid', $sprog_id),
				'kontor'     => findtekst('2999|Kontorarbejde', $sprog_id),
				'torretid'   => findtekst('2803|Timeløn&comma; Tørretid', $sprog_id),
				'regulering' => findtekst('3000|Regulering', $sprog_id),
			);
			$loenart_1[] = $loen_art;
			$loenart_2[] = $loenartTekst[$loen_art] ?? htmlspecialchars($loen_art, ENT_QUOTES, $loenartCharset);
		}
		print "<div class=\"content\">
			<h3>".findtekst('2785|Lønindtastning', $sprog_id)."</h3>
				<div class=\"contentA\" style=\"#width: 758px;\">
					<div class=\"row\">
						<div class=\"leftSmall\">".findtekst('438|Dato', $sprog_id).": </div>
						<div class=\"rightSmall\"><input name=\"loendato\" id=\"datepicker\" type=\"text\" $readonly class=\"textMedium printBorderNone\" $datotext_error value=\"$loendato\"/></div><div class=\"rightNoWidth\"><p>$loen_datotext $datotext_errortxt</p></div>
						<div class=\"clear\"></div>
					</div>
					<div class=\"row\">
						<div class=\"leftSmall\">".findtekst('2994|Løntype', $sprog_id).":</div>
						<div class=\"rightLarge\">
							<select name=\"loen_art\" $readonly class=\"loen_art printSelect2\" style=\"width:100%;\">";
								for ($l=0;$l<count($loenart_1);$l++){
									if ($loen_art==$loenart_1[$l]) print "<option value=\"" . htmlspecialchars($loenart_1[$l], ENT_QUOTES, $loenartCharset) . "\">$loenart_2[$l]</option>";
								}
								for ($l=0;$l<count($loenart_1);$l++){
									if ($loen_art!=$loenart_1[$l]) print "<option value=\"" . htmlspecialchars($loenart_1[$l], ENT_QUOTES, $loenartCharset) . "\">$loenart_2[$l]</option>";
								}
/*
								if ($loen_art=='aconto') print "<option value=\"aconto\">Aconto</option>";
								elseif ($loen_art=='akktimer') print "<option value=\"akktimer\">Dyrtid</option>";
								elseif ($loen_art=='akk_afr') print "<option value=\"akk_afr\">Akkord afregning</option>";
								elseif ($loen_art=='akkord') print "<option value=\"akkord\">Akkord med dyrtid</option>";
								elseif ($loen_art=='timer') print "<option value=\"timer\">Timeløn</option>";
								elseif ($loen_art=='plads') print "<option value=\"plads\">Pladsarbejde</option>";
								elseif ($loen_art=='skole') print "<option value=\"skole\">Skoleophold</option>";
								elseif ($loen_art=='sygdom') print "<option value=\"sygdom\">Sygdom</option>";
								elseif ($loen_art=='barn_syg') print "<option value=\"barn_syg\">Barn syg</option>";
								elseif ($loen_art=='ferie') print "<option value=\"ferie\">Ferie</option>"; # 20140627
								elseif ($loen_art=='regulering') print "<option value=\"regulering\">Regulering</option>";
								else print "<option value=\"0\"></option>";
}
								# if ($loen_art!='aconto' && substr($sag_rettigheder,6,1)) print "<option value=\"aconto\">Aconto</option>"; 20161006
								if ($loen_art!='akktimer') print "<option value=\"akktimer\">Dyrtid</option>";
								if ($loen_art!='akk_afr') print "<option value=\"akk_afr\">Akkord afregning</option>";
								if ($loen_art!='akkord') print "<option value=\"akkord\">Akkord med dyrtid</option>";
								if ($loen_art!='timer') print "<option value=\"timer\">Timeløn</option>";
								if ($loen_art!='plads') print "<option value=\"plads\">Pladsarbejde</option>";
								if ($loen_art!='skole') print "<option value=\"skole\">Skoleophold</option>";
								if ($loen_art!='sygdom') print "<option value=\"sygdom\">Sygdom</option>";
								if ($loen_art!='barn_syg') print "<option value=\"barn_syg\">Barn syg</option>";
								if ($loen_art!='ferie') print "<option value=\"ferie\">Ferie</option>"; #20140627
								# if ($loen_art!='regulering' && substr($sag_rettigheder,6,1)) print "<option value=\"regulering\">Regulering</option>"; 20161006
*/
							print "</select>
						</div>
						<div class=\"clear\"></div></div>";
						if ($loen_art=='akk_afr' || $loen_art=='akkord' || $loen_art=='akktimer') {
							if ($listevalg_ny && $listevalg_ny!=$listevalg && $gemt > 1) $listevalg=$listevalg_ny;
							print "<div class=\"row\"><div class=\"leftSmall\">".findtekst('2995|Type', $sprog_id).": </div>
							<div class=\"rightLarge\">
								<select name=\"listevalg_ny\" $readonly class=\"akkordlistevalg printSelect2\" style=\"width: 100%;\">";
									if (!$listevalg) print "<option value=\"0\">".findtekst('586|Vælg', $sprog_id)." ".lcfirst(findtekst('2995|Type', $sprog_id))."</option>"; #Vælg type
									for ($y=0;$y<$antal_cat;$y++) {
										if ($cat_id[$y]==$listevalg) print "<option value=$cat_id[$y]>$cat_navn[$y]</option>";
									}
									if (!$readonly) {
										for ($y=0;$y<$antal_cat;$y++) {
											if ($cat_id[$y]!=$listevalg) print "<option value=$cat_id[$y]>$cat_navn[$y]</option>";
										}
									}
								print "</select>
							</div>
							<div class=\"clear\"></div></div>";
						}
						print "<input type=\"hidden\" name=\"listevalg\" value=\"$listevalg\">";
#					print "</div>";
					if ($loen_art!='sygdom' && $loen_art!='barn_syg' &&  $loen_art!='skole' &&  $loen_art!='plads' && $loen_art!='ferie') { #20140627
					print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('2792|Sag', $sprog_id).":</div>
							<div class=\"rightSmall\"><input type=\"text\" $readonly placeholder=\"".findtekst('2819|Sagsnr.', $sprog_id)."\" class=\"textMedium sagsnr printBorderNone printBg\" $sagsnr_error name=\"sag_nr\" value=\"$sag_nr\"></div>
							<div class=\"rightXLarge\"><input type=\"text\" $readonly placeholder=\"".findtekst('3053|Sagsadresse', $sprog_id)."\" class=\"textXLong sagsaddr printBorderNone printBg\" $sagsnr_error name=\"sag_addr\" value=\"$sag_addr\"></div>
							<div class=\"rightNoWidth\"><p>$sagsnr_errortxt</p></div>
							<!--<div class=\"rightMedium\"><p id=\"message\">Ingen resultat fundet</p></div>-->
							<div class=\"clear\"></div>
						</div>";
						if ($sag_id && $opgave_id) {
							print "<div class=\"row\">
								<div class=\"leftSmall\">".findtekst('2800|Opgave', $sprog_id).":</div>
								<div class=\"rightNoWidth\"><select $readonly $opgnr_error name=\"opg_id\" class=\"printSelect2\">";
								for ($x=0;$x<count($opgave_id);$x++) {
									if ($opg_id==$opgave_id[$x]) print "<option value=\"$opgave_id[$x]\">$opgave_nr[$x]: $opgave_beskrivelse[$x]</option>";
								}
								if (!$opg_id) print "<option value=\"0\">&nbsp;</option>";
								for ($x=0;$x<count($opgave_id);$x++) {
									if ($opg_id!=$opgave_id[$x]) print "<option value=\"$opgave_id[$x]\">$opgave_nr[$x]: $opgave_beskrivelse[$x]</option>";
								}
								if ($opg_id) print "<option value=\"0\">&nbsp;</option>";
								print "</select></div>
								<div class=\"rightNoWidth\"><p>$opgnr_errortxt</p></div>
								<!--<div class=\"rightMedium\"><p id=\"message\">Ingen resultat fundet</p></div>-->
								<div class=\"clear\"></div>
							</div>";
						}
					}
					if ($loen_art=='ferie') { #20140627
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('3031|Fra/Til', $sprog_id).": </div>
							<div class=\"rightSmall\"><input name=\"feriefra\" id=\"feriefra\" type=\"text\" $readonly class=\"textMedium printBorderNone printBg\" $feriefra_error value=\"$feriefra\"/></div>
							<div class=\"rightSmall\"><input name=\"ferietil\" id=\"ferietil\" type=\"text\" $readonly class=\"textMedium printBorderNone printBg\" $ferietil_error value=\"$ferietil\"/></div>
							<div class=\"rightNoWidth\"><p>$feriefratil_errortxt</p></div>
							<div class=\"clear\"></div>
						</div>";
					}
					if ($afvis) {
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('3029|Årsag til afvisning', $sprog_id).":</div>";
							print "<div class=\"right\"><textarea class=\"printTextArea textAreaLoen autosize\" name=\"afvist_pga\" cols=\"78\" rows=\"3\"></textarea></div>
							<div class=\"clear\"></div>
						</div>";
					} else { #20140627
						print "<div class=\"row\">";
							if ($loen_art=='sygdom' || $loen_art=='barn_syg' || $loen_art=='skole' || $loen_art=='plads' || $loen_art=='ferie') print "<div class=\"leftSmall\">".findtekst('391|Bemærkning', $sprog_id).":</div>";
							else print "<div class=\"leftSmall\">".findtekst('3028|Udført', $sprog_id).":</div>";
							print "<div class=\"rightXXLarge\"><textarea $readonly $loentext_error class=\"printTextArea textAreaLoen autosize\" name=\"loen_tekst\" style=\"width:560px;\" cols=\"78\" rows=\"3\">$loen_tekst</textarea></div>
							<div class=\"rightNoWidth\"><p>$loentext_errortxt</p></div>
							<div class=\"clear\"></div>
						</div>";
					}
					if ($afvist_pga && $afvist) { // Tilføjet '&& $afvist', så det kun er de afviste sedler som ser det #20161031
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('3029|Årsag til afvisning', $sprog_id).":</div>";
							print "<div class=\"right\"><b style=\"color: #cd3300;padding-left: 4px;\">$afvist_pga</b></div>
							<div class=\"clear\"></div>
						</div>";
					}
					// Her er det kun de nye sedler efter de er blevet afvist #20161031
					// ----------------------------------
					if ($afvist_pga && !$afvist) {
						print "<div class=\"row\">
							<div class=\"leftSmall\"><i>".findtekst('3030|Afvist pga.', $sprog_id).":</i></div>";
							print "<div class=\"right\"><i style=\"color: #cd3300;padding-left: 4px;\">$afvist_pga</i></div>
							<div class=\"clear\"></div>
						</div>";
					}
					// ----------------------------------
					print "</div><!-- end of contentA -->";

				if ($oprettet) {
						print "<table border=\"0\" cellspacing=\"0\" width=\"780\" style=\"font-size: 12px\">
						<tr>
							<td><b>".findtekst('65|Oprettet', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".date("d-m-Y", $oprettet)." ".findtekst('2883|kl.', $sprog_id)." ".date("H:i", $oprettet)."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $oprettet_af</td>
							<td><b>".findtekst('1134|Løbenr.', $sprog_id).":&nbsp;</b>$loen_nr</td>
							<td><b>".findtekst('494|Status', $sprog_id).":&nbsp;</b>$status</td>

						</tr>";
					if ($afsluttet) {
						print "<tr><td><b>".findtekst('2790|Overført', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".date("d-m-Y", $afsluttet)." ".findtekst('2883|kl.', $sprog_id)." ".date("H:i", $afsluttet)."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $afsluttet_af</td></tr>";
					}
					if ($godkendt && !$afvist) { #20170524 Tilføjet '&& !$afvist'
						print "<tr><td><b>".findtekst('2937|Godkendt', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".date("d-m-Y", $godkendt)." ".findtekst('2883|kl.', $sprog_id)." ".date("H:i", $godkendt)."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $godkendt_af</td>";
 							if ($master_nr) print "<td><b>".findtekst('3034|Afr. på', $sprog_id)."&nbsp;: </b>$master_nr</td>"; #20151215
							print "</tr>";
					}
					if ($afvist) {
						print "<tr><td><b>".findtekst('3011|Afvist', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".date("d-m-Y", $afvist)." ".findtekst('2883|kl.', $sprog_id)." ".date("H:i", $afvist)."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $afvist_af</td></tr>";
					}
					print "</table>";
				}
			print "</div><!-- end of content -->
			<div class=\"content\">
				<table class=\"akkordTable ansatteTable\">
					<thead class=\"akkordTableBorderBottom\">
					<tr>";
						if ($loen_art=='akk_afr') print "<th class=\"alignLeft\">".findtekst('438|Dato', $sprog_id)."</th>";
						print "<th class=\"alignLeft\">".findtekst('2248|Nr.', $sprog_id)."</th>
						<th class=\"alignLeft\">".findtekst('138|Navn', $sprog_id)."</th>";
						if ($loen_art=='timer') print "<th title='".findtekst('3046|Anvendes hvis en anden sats end medarbejderens timeløn benyttes', $sprog_id)."'>".findtekst('2995|Type', $sprog_id)."</th>";
						if ($loen_art!='aconto' && $loen_art!='regulering' && $loen_art!='ferie') print "<th>".findtekst('2980|Timer', $sprog_id)."</th>";
						if ($loen_art=='akk_afr'||$loen_art=='akktimer'||$loen_art=='akkord'||$loen_art=='timer') {
							print "<th>50%</th>
							<th>100%</th>";
							print "<th width='36' title='".findtekst('3047|Skur - lav sats', $sprog_id)." (".dkdecimal($skur_sats1)."'>S(L)</th>";
							print "<th width='36' title='".findtekst('3048|Skur - høj sats', $sprog_id)." (".dkdecimal($skur_sats2)."'>S(H)</th>";
							if ($loen_art!='timer') { //20231005
								print "<th width='36' title='".findtekst('3049|Mentortillæg', $sprog_id)." (".dkdecimal($mentorRate).")'>".findtekst('2991|Mentor', $sprog_id)."</th>";
								print "<th>".findtekst('2996|Km', $sprog_id)."</th>";
							}
							print "<th>".findtekst('2795|Sum', $sprog_id)."</th>";
							if ($loen_art=='timer') print "<th>".findtekst('2997|Timetillæg', $sprog_id)."</th>";
							else print "<th>".findtekst('2988|Akkord', $sprog_id)."</th>";
						}
						if ($loen_art=='aconto') print "<th>".findtekst('3035|Aconto beløb', $sprog_id)."</th>";
						elseif ($loen_art=='regulering') print "<th>".findtekst('934|Beløb', $sprog_id)."</th>";
						elseif ($loen_art!='ferie') print "<th>".findtekst('2373|I alt', $sprog_id)."</th>";
						//else print "<th>".findtekst('2373|I alt', $sprog_id)."</th>";
						print "<!--<th width='20'></th>-->
					</tr>
					</thead>
				<tbody class='akkordTableBody akkordTableBorderAll'>\n";

				for ($x=0; $x<=$aa; $x++) {
					if ($loen_fordeling[$x] && $loen_fordeling[$x]<100) $medarb_navn[$x].=" (".findtekst('3033|Under oplæring', $sprog_id).")";
					print "<tr>\n";
						if ($loen_art=='akk_afr') print "<td title='".findtekst('3050|Akkord seddel nr.', $sprog_id).": $akkord_nr[$x]'><input type='text' $beskyttet placeholder='".findtekst('438|Dato', $sprog_id)."' name='loen_date[$x]' class='medarbejdernr printBorderNone' value='".dkdato($loen_date[$x])."' style='width:66px;'></td>\n";
						print "<td><input type='text' $beskyttet placeholder='".findtekst('3054|Med. nr.', $sprog_id)."' name='medarb_nr[$x]' class='medarbejdernr printBorderNone' value='$medarb_nr[$x]' style='width:56px;'></td>
						<td><input type='text' $beskyttet placeholder='".findtekst('3055|Medarbejdernavn', $sprog_id)."' name='medarb_navn[$x]' class='medarbejdernavn printBorderNone' value='$medarb_navn[$x]' style='width:260px'>\n";
						if ($loen_art!='ferie') print "</td>\n";
						if ($loen_art=='timer') {
							print "<td>";
							if (count($hourTypes)) {
								print "<select style='width:75px;' name='hourType[$x]'>";
								if (!$loen_timeArt[$x]) print "<option value=''></option>";
								for ($h=0;$h<count($hourTypes);$h++) {
									if ($loen_timeArt[$x]==$hourTypes[$h]) print "<option value='$hourTypes[$h]'>$hourDescription[$h]</option>";
								}
								if ($loen_timeArt[$x]) print "<option value=''></option>";
								for ($h=0;$h<count($hourTypes);$h++) {
									if ($loen_timeArt[$x]!=$hourTypes[$h]) print "<option value='$hourTypes[$h]'>$hourDescription[$h]</option>";
								}
								print "</select>";
							}
							print "</td>";
						}
						if ($loen_timer[$x]  == 0.000) $loen_timer[$x]  = 0;
						if ($loen_50pct[$x]  == 0.00)  $loen_50pct[$x]  = 0;
						if ($loen_100pct[$x] == 0.00)  $loen_100pct[$x] = 0;
						if ($loen_mentor[$x] == 0.00)  $loen_mentor[$x] = 0;

						if ($loen_art!='aconto' && $loen_art!='regulering' && $loen_art!='ferie') {
							print "<td class=\"alignRight\"><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_timer[$x]\"
								class=\"zeroValue alignRight printBorderNone\" value=\"". str_replace(".",",",$loen_timer[$x]) ."\"
								style=\"width:33px;\"></td>\n";
						}
						if ($loen_art=='akk_afr'||$loen_art=='akktimer'||$loen_art=='akkord'||$loen_art=='timer') {
							print "<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_50pct[$x]\"
								class=\"alignRight printBorderNone\" value=\"". str_replace(".",",",$loen_50pct[$x]) ."\"
								style=\"width:33px;\"></td>";
							print "<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_100pct[$x]\"
								class=\"alignRight printBorderNone\" value=\"". str_replace(".",",",$loen_100pct[$x]) ."\"
								style=\"width:33px;\"></td>\n";
							if ($beskyttet) { #($beskyttet || $retskur[$x])
								print "<td class='alignCenter'><input name='skur1[$x]' disabled='disabled'
									type='checkbox' $l_skur1[$x]></td>";
								print "<td class='alignCenter'><input name='skur2[$x]' disabled='disabled'
									type='checkbox' $l_skur2[$x]></td>\n";
#								print "<td class='alignCenter'><input name='loen_mentor[$x]' disabled='disabled'
#									type='checkbox' $l_mentor[$x]></td>\n";
							} else {
								print "<td class=\"alignCenter\"><input name=\"skur1[$x]\" type=\"checkbox\" $l_skur1[$x]></td>";
								print "<td class=\"alignCenter\"><input name=\"skur2[$x]\" type=\"checkbox\" $l_skur2[$x]></td>\n";
#								print "<td class=\"alignCenter\"><input name=\"loen_mentor[$x]\" type=\"checkbox\" $l_mentor[$x]></td>\n";
							}
							if ($loen_art!='timer') { //20231005
								print "<td title=\"\"><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_mentor[$x]\"
								class=\"alignRight printBorderNone\" value=\"". str_replace(".",",",$loen_mentor[$x]) ."\"
								style=\"width:33px;\"></td>\n";
								print "<td title=\"".findtekst('3051|Fratrukket', $sprog_id)." $fratraek[$x] ".lcfirst(findtekst('3052|Kilometer', $sprog_id))."\"><input type=\"text\" $beskyttet placeholder=\"0,00\"
								name=\"loen_km[$x]\" class=\"alignRight printBorderNone\" value=\"". str_replace(".",",",$loen_km[$x]). "\"
								style=\"width:33px;\"></td>\n";
							}
							if($hideSalary && $loen_art == 'timer'){
							print "<td><input type=\"text\" readonly=\"readonly\"  name=\"hideSalary\" class=\"alignRight printBorderNone\" value=\"\" disabled=\"disabled\" style=\"width:50px;\"></td>\n";
							print "<input type=\"hidden\" name=\"t_belob[$x]\" value=\"$loen_loen[$x]\">\n";
							print "<input type=\"hidden\" name=\"mentorRate\" value=\"$mentorRate\">\n";
							}
							else {
							print "<td><input type=\"text\" readonly=\"readonly\" placeholder=\"0,00\" name=\"t_belob[$x]\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($t_belob[$x],2)."\" style=\"width:50px;\"></td>\n";
							}
							print "<td><input type=\"text\" readonly=\"readonly\" placeholder=\"0,00\" name=\"aa_belob[$x]\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($aa_belob[$x],2)."\" style=\"width:50px;\"></td>\n";
						}
//						<!--<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"fordel_belob[$x]\" class=\"alignRight\" value=\"".dkdecimal($fordel_belob[$x])."\" style=\"width:60px;\"></td>-->
						if ($loen_art=='aconto' || $loen_art=='regulering') print "<td class=\"alignRight\" ><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"dksum\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($sum,2)."\" style=\"width:70px;\">\n";
						elseif ($loen_art!='ferie') {

						if($hideSalary && $loen_art == 'timer'){
							print "<td class=\"alignRight\" ><input type=\"text\" readonly=\"readonly\" name=\"hideSalary2\" class=\"alignRight placeholderLoen printBorderNone\" value=\"\" disabled=\"disabled\" style=\"width:50px;\">\n";
							print "<input type=\"hidden\" name=\"loen_sum[$x]\" value=\"".dkdecimal($loen_sum[$x],2)."\">\n";
							}
							else {
							print "<td class=\"alignRight\" ><input type=\"text\" readonly=\"readonly\" placeholder=\"0,00\" name=\"loen_sum[$x]\" class=\"alignRight placeholderLoen printBorderNone\" value=\"".dkdecimal($loen_sum[$x],2)."\" style=\"width:50px;\">\n";
							}


						print "<input type=\"hidden\" name=\"loen_loen[$x]\" value=\"$loen_loen[$x]\">\n";
						}
						if ($beskyttet) {  #($beskyttet || $retskur[$x])
								print "<input name=\"skur1[$x]\" type=\"hidden\" value=\"$l_skur1[$x]\">
								<input name=\"skur2[$x]\" type=\"hidden\" value=\"$l_skur2[$x]\">";
#								<input name=\"loen_mentor[$x]\" type=\"hidden\" value=\"$l_mentor[$x]\">\n";
						}
#						<!--<td><button class=\"xmark delRow \"></button></td>-->
					print "</td></tr>\n";
					
				}
				print "</tbody>\n";
				if ($loen_art!='aconto' && $loen_art!='regulering' && $loen_art!='ferie') { # 20140627,20160819
					print "<tbody class=\"akkordTableBody akkordTableBorderBottom\">";
					if ($loen_art=='akktimer' || $loen_art=='akkord') {$colspan1=2;$colspan2=9;}
					elseif ($loen_art=='akk_afr' || $loen_art=='timer') {$colspan1=3;$colspan2=10;} 
					else {$colspan1=2;$colspan2=1;}

					       if($hideSalary && $loen_art == 'timer'){
							  print "<tr><td colspan=\"1\"><b>".findtekst('2795|Sum', $sprog_id)."</b></td>
								<td class=\"alignRight\" colspan=\"$colspan1\"><b>". str_replace(".",",",$timersum). "</b></td>
								<td class=\"alignRight\" colspan=\"$colspan2\">
									<input type=\"hidden\" name=\"hiddenSum\" value=\"$sum\">
								</td>";
								print "<input type=\"hidden\" name=\"sum\" value=\"".$sum."\">\n"; #20250903
							}
							else {
								if ($loen_art == 'timer') {
									$colspan_empty = $colspan2-6;
								} else {
									if($colspan2>9){
									 $colspan_empty = $colspan2-4;
									}else{
									 $colspan_empty = $colspan2-3;
									}
								}
								$colspan_t_sum  = 1; 
								$colspan_aa_sum = 1;
								$colspan_i_alt  = 1;
								print "<tr><td colspan=\"1\"><b>".findtekst('2795|Sum', $sprog_id)."</b></td>
									<td class=\"alignRight\" colspan=\"$colspan1\"><b>". str_replace(".",",",$timersum) ."</b></td>
									<td colspan=\"$colspan_empty\"></td>
									<td class=\"alignRight\" style=\"text-align:center;\"><b>" . dkdecimal($t_sum_total,2) . "</b></td>
									<td class=\"alignRight\" colspan=\"$colspan_aa_sum\"><b>".dkdecimal($aa_sum_total,2)."</b></td>
									<td class=\"alignRight\" colspan=\"$colspan_i_alt\"><b>".dkdecimal($sum,2)."</b>
										<input type=\"hidden\" name=\"sum\" value=\"$sum\">
									</td>";
							}

					print "</tbody>";
					//print "<input type=\"hidden\" name=\"sum\" value=\"$sum\">";
				}

#				print "<tbody class=\"akkordTableBody\">
#					<tr>
#						<td colspan=\"8\"class=\"alignRight\">Tilføj ny række&nbsp;</td>
#						<td><button class=\"cross addRow\" ></button></td>
#					</tr>
#				</tbody> -->
		print "</table>
		</div><!-- end of content -->";
		$seddel_total = $sum; # the payslip total, incl. the 'Andet' lines that $a_sum below is a breakdown of
		print "<div class=\"content link\">
			<!--<h3><a id=\"aTag\" href=\"javascript:toggleAndChangeText();\">".findtekst('3032|Vis akkordliste', $sprog_id)." &#9658;</a></h3>-->";
			if (count($ansat_id) && $listevalg && ($loen_art=='akk_afr' || $loen_art=='akkord')) {
				print "<hr><h3><a id=\"aTag\" style=\"cursor:pointer;\">".findtekst('3032|Vis akkordliste', $sprog_id)." &#9658;</a></h3>
				<table class=\"akkordTableListe #akkordTableListeBody akkordlisteSort loenindtastning\"  border=\"0\" style=\"#cellspacing:0px;\" id=\"toggle\">
					<thead style=\"border-bottom: 1px solid #d3d3d3;\">
						<tr>
							<th rowspan=\"2\" width=\"30\">".findtekst('2508|Op', $sprog_id)."</th>
							<th rowspan=\"2\" width=\"30\">".findtekst('2509|Ned', $sprog_id)."</th>
							<th rowspan=\"2\">".findtekst('3001|Betegnelse', $sprog_id)."</th>
							<th rowspan=\"2\" class=\"alignRight\">".findtekst('3002|Pris op', $sprog_id)."</th>
							<th rowspan=\"2\" class=\"alignRight\">".findtekst('3003|Pris ned', $sprog_id)."</th>
							<th rowspan=\"2\" class=\"alignRight\" width=\"50px\">".findtekst('2795|Sum', $sprog_id)."</th>";
						if ($listevalg < 1) print "
							<th colspan=\"2\" width=\"25px\">25%</th>
							<th colspan=\"2\" width=\"25px\">40%</th>
							<th colspan=\"2\" width=\"25px\">60%</th>
							<th colspan=\"2\" width=\"25px\">+30m</th>";
						else print "
							<th colspan=\"2\" width=\"25px\">30%</th>
							<th colspan=\"2\" width=\"25px\">70%</th>
							<th colspan=\"2\" width=\"25px\">100%</th>
							<th colspan=\"2\" width=\"25px\">160%</th>";
						print "<th rowspan=\"2\" class=\"alignRight\">".findtekst('934|Beløb', $sprog_id)."</th>
						</tr>
						<tr class=\"akkordListeHead2\">
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							</tr>
					</thead>";

				print "<tbody>";
				include_once(__DIR__ . '/visListe.php');
				$sum=vis_liste($id,$listevalg,$afsluttet,$godkendt,$telt_antal,$datoMangler,!$allowRenderWrites); # SST-943 / SST-980
				print "<tr>
					<td colspan=\"13\" class=\"tableSagerBorder\"><b>".findtekst('3006|Lønlinjer ialt', $sprog_id).":</b></td>
					<td colspan=\"2\" align=\"right\" class=\"tableSagerBorder\" style=\"padding-right: 1px;\"><b>".dkdecimal($sum,2)."</b></td>
				</tr>
			</tbody>
			</table>";
			}
			print "</div><!-- end of content -->";

				if ($loen_art=='akk_afr' || $loen_art=='akkord') {
					print "<div class=\"content\">
						<hr>
						<h3>".findtekst('630|Andet', $sprog_id)."</h3>
						<table class=\"akkordTable andetTable\">
								<thead>
									<tr>
										<th width=\"40\">".findtekst('3004|Stk.', $sprog_id)."</th>
										<th width=\"600\">".findtekst('1163|Tekst', $sprog_id)."</th>
										<th width=\"1\">".findtekst('3005|Stykpris', $sprog_id)."</th>
										<!--<th width=\"80\">Procentsats</th>-->
										<th class=\"alignRight\">".findtekst('934|Beløb', $sprog_id)."</th>
										<!--<th width=\"20\"></th>-->
									</tr>
								</thead>
								<tbody class=\"akkordTableBody akkordTableBorderAll\">";
								$a_sum=0;
								for($x=0;$x<=count($a_id);$x++) { # <= is as it must be to get an empty line.
									if (!isset($a_stk[$x])) $a_stk[$x]=NULL;
									if (!isset($a_pris[$x])) $a_pris[$x]=NULL;
									if (!isset($a_txt[$x])) $a_txt[$x]=NULL;
#									if (!isset($a_pct[$x])) $a_pct[$x]=NULL;
									$a_linjesum[$x]=$a_stk[$x]*$a_pris[$x];
									$a_sum+=$a_linjesum[$x];
#									$a_id[$x] = if_isset($a_id[$x],NULL);
									print "<tr>
										<td><input type=\"text\" $readonly style=\"width:36px; text-align: right;\"
										class=\"printBorderNone\" name=\"a_stk[$x]\" value=\"".str_replace(".",",",$a_stk[$x])."\"></td>
										<td><input type=\"text\" $readonly
										style=\"width:596px; text-align: left;\"
										class=\"printBorderNone\" name=\"a_txt[$x]\" value=\"$a_txt[$x]\"></td>
										<td><input type=\"text\" $readonly
										style=\"width:76px; text-align: right;\" class=\"printBorderNone\" placeholder=\"0,00\"
										name=\"a_pris[$x]\" value=\"".dkdecimal($a_pris[$x],2)."\"></td>";
#										<!--<td><input type=\"text\" $readonly
#										style=\"width:76px; text-align: right;\" placeholder=\"100%\"
#										name=\"a_pct[$x]\" value=\"".str_replace(".",",",$a_pct[$x])."\"></td>-->
									print "<td class=\"alignRight\">".dkdecimal($a_linjesum[$x],2);
									if (isset($a_id[$x])) print "<input type=\"hidden\" name=\"a_id[$x]\" value=\"$a_id[$x]\">";
									print "</td>
										<!--<td><button class=\"xmark delRow2\"></button></td>-->";
									print "</tr>";
								}
								# $aa_sum holds the 'Andet' lines and is distributed over the employees by hours (linje 1298),
								# so they are already inside the payslip total. With no hours to distribute on they are not
								# part of it yet, and are added here as before. #20261007
								$til_fordeling = if_isset($l_timer) ? $seddel_total : $a_sum+$sum;
								print "</tbody>
								<tbody class=\"akkordTableBody2 akkordTableBorderBottomAll\">
									<tr>
										<td colspan=\"3\"><b>".findtekst('3007|Andet ialt', $sprog_id).":</b></td>
										<td colspan=\"1\" class=\"alignRight\"><b>".dkdecimal($a_sum,2)."</b></td>
									</tr>
									<tr>
										<td colspan=\"3\"><b>".findtekst('3008|Akkord ialt', $sprog_id).":</b></td>
										<td colspan=\"1\" class=\"alignRight\"><b>".dkdecimal($sum,2)."</b></td>
									</tr>
									<tr>
										<td colspan=\"3\"><b>".findtekst('3009|Til fordeling', $sprog_id).":</b></td>
										<td colspan=\"1\" class=\"alignRight\" style=\"#border-bottom: 3px double #444;\"><b>".dkdecimal($til_fordeling,2)."</b></td>
								</tr>
								</tbody>
						</table>
					</div><!-- end of content -->";
					}
					print "<div class=\"content printDisplayNone\">
						<hr>";
					print "<div class=\"contentA\">";
						if (!$afsluttet && (!$id || $canEditSlip)) { # 20140627 / SST-980
							if ($dyrtidUdenDato) { # 20261106 SST-961
								print akkDyrtidUdenDatoTekst($dyrtidUdenDato, $sprog_id);
							}
							print "<input name=\"gem\" type=\"submit\" class=\"button gray medium\" value=\"".findtekst('3|Gem', $sprog_id)."\" >";
							if (!$sum && !$a_sum && $id) {
								print "<input name=\"slet\" type=\"submit\" class=\"button gray medium textSpaceLarge\"
								value=\"".findtekst('1099|Slet', $sprog_id)."\" onclick=\"return confirm('".findtekst('3036|Bekræft sletning', $sprog_id)."')\">"; // Indsat $id, så slet først kommer frem efter der er trykket gem
							}
							print "<input name=\"luk\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('2172|Luk', $sprog_id)."\">";
							//if ((($loen_art && $loen_art!='akktimer') || $opg_id) && $sum) print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							if (($loen_art=='akktimer' || $loen_art=='akk_afr' || $loen_art=='akkord')
							&& $sum && $loendato && $loen_tekst && ($opg_nr || ($sag_id && !$opgave_id)) && (!empty($medarb_nr[0])) && !$dyrtidUdenDato) {
								print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							}
							if (($loen_art=='timer' || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='kontor')
							&& $sum && $loendato && $loen_tekst && (!$sag_id || $opg_nr || ($sag_id && !$opgave_id))
							&& (!empty($medarb_nr[0]))) {
								print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\"
								value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							}
							if (($loen_art=='plads' || $loen_art=='sygdom' || $loen_art=='barn_syg' || $loen_art=='skole')
							&& $sum && $loendato && (!empty($medarb_nr[0]))) {
								print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\"
								value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							}
							if ($loen_art=='ferie' && $feriefra && $ferietil && $loendato && (!empty($medarb_nr[0]))) {
								print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\"
								value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							}
							if ($afs && !$dyrtidUdenDato) { #20160830 + 20261106 SST-961
								print "<input type=\"hidden\" name=\"fejltxt\" value=\"$fejltxt\">\n";
								print "<input type=\"hidden\" name=\"listevalg_ny\" value=\"$listevalg_ny\">\n";
								print "<input type=\"hidden\" name=\"afs\" value=\"$afs\">\n";
								print "<input type=\"hidden\" name=\"afslut\" value=\"1\">\n";
								print "<SCRIPT LANGUAGE=\"JavaScript\">document.forms[0].submit();</SCRIPT>";
							} elseif ($gem && $gemt<2) {
								print "<input type=\"hidden\" name=\"fejltxt\" value=\"$fejltxt\">\n";
								print "<input type=\"hidden\" name=\"listevalg_ny\" value=\"$listevalg_ny\">\n";
								print "<input type=\"hidden\" name=\"gem\" value=\"$gem\">\n";
								print "<input type=\"hidden\" name=\"gemt\" value=\"$gemt\">\n";
								print "<SCRIPT LANGUAGE=\"JavaScript\">document.forms[0].submit();</SCRIPT>";
							} elseif(isset($_POST['fejltxt']) && $_POST['fejltxt']) print tekstboks($_POST['fejltxt']);
						}
						if ($renderCaseLocked && $approver && $afsluttet && !$godkendt && !$afvist) {
							print "<input name=\"godkend\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('555|Godkend', $sprog_id)."\" onclick=\"return confirm('".findtekst('3013|Bekræft godkendelse', $sprog_id)."')\">";
							print "<input name=\"afvis\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('3010|Afvis', $sprog_id)."\" onclick=\"return confirm('".findtekst('3014|Bekræft afvisning', $sprog_id)."')\">";
						}
						if ($renderCaseLocked && $approver && $godkendt && !$afregnet && !$afvist) { #20170524 Tilføjet '&& !$afvist'
							print "<input name=\"afvis\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('3010|Afvis', $sprog_id)."\" onclick=\"return confirm('".findtekst('3015|Vil du afvise denne godkendte seddel?', $sprog_id)."')\">";
#							print "<input name=\"tilbagefoer\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"Tilbagef&oslash;r\" onclick=\"return confirm('Vil du tilbageføre denne seddel?')\">";
						}
						print "</div></div>
					</form>";
				if ($datoMangler && !$readonly) loenGenindsaet($_POST); # 20261104 SST-943
				if ($afvis) {
					$txt = findtekst('3018|Skriv årsag til afvisning og klik afvis igen', $sprog_id)."!";
					print "<BODY onLoad=\"javascript:alert('$txt')\">";
				}
	print "</div><!-- end of printableArea -->";
	if (!$transferSaved) {
		transaktion('commit');
	}
} # endfunc ret_loen

/**
 * Tells whether a Gem or Overfør post of the wage slip form lacks its date (SST-943).
 * An empty field, "0", a date that reads as 01-01-1970 (what a slip without a date is stored with), and a date that
 * does not exist or is not a date (loenDatoUgyldig()) count as missing.
 * Afvis, Godkend, Slet and Luk are not checked: they do not save typed values, and the approver cannot type a date.
 *
 * @param array<string, mixed> $post The posted form fields ($_POST).
 * @return bool True when Gem/Overfør must not save the slip.
 */
function loenDatoMangler($post) {
	if (empty($post['gem']) && empty($post['afslut'])) return false;
	$dato = trim((string)ifset($post, 'loendato', ''));
	return (!$dato || loenDatoUgyldig($dato));
}

/**
 * Tells whether a typed wage slip date does not exist or is not a date (SST-943, Morten 2026-11-05).
 * usdate() never refuses: 31-02-2026 becomes 28-02-2026 and 32-13-2026 or "abc" become today. This reads the
 * typed text the same way usdate() does (dd-mm-yyyy with - . / or space, dd-mm, ddmm, ddmmyy, ddmmyyyy, or just the
 * day) and checks that usdate() keeps that day, month and year. The short forms (15, 0311, 03-11-26) still work.
 * A date that reads as 01-01-1970 (how a slip without a date is stored) also counts as invalid.
 * A four-digit year is read as written, so a year before 1000 (05-11-0026, 05110026) is refused; only a two-digit
 * year is a short year (26 = 2026), as usdate() reads it (CodeRabbit on PR #1025).
 *
 * @param string $dato The typed date (already trimmed, not empty).
 * @return bool True when the date must be refused like a missing date.
 */
function loenDatoUgyldig($dato) {
	// Only the forms usdate() is meant for: day, ddmm, ddmmyy, ddmmyyyy, or d[-m[-yy|yyyy]] with - . / or space
	if (!preg_match('/^([0-9]{1,2}|[0-9]{4}|[0-9]{6}|[0-9]{8}|[0-9]{1,2}[-.\/ ][0-9]{1,2}([-.\/ ]([0-9]{2}|[0-9]{4}))?)$/', $dato)) return true;
	$tekst = preg_replace('/[.\/ ]/', '-', $dato);
	$aar = NULL;
	$aarTekst = '';
	$maaned = NULL;
	if (strpos($tekst, '-') !== false) {
		$dele = explode('-', $tekst);
		$dag = (int)$dele[0];
		if (isset($dele[1]) && $dele[1] !== '') $maaned = (int)$dele[1];
		if (isset($dele[2]) && $dele[2] !== '') $aarTekst = $dele[2];
	} elseif (strlen($tekst) <= 2) {
		$dag = (int)$tekst;
		$maaned = (int)date('m');
	} else {
		$dag = (int)substr($tekst, 0, 2);
		$maaned = (int)substr($tekst, 2, 2);
		if (strlen($tekst) > 4) $aarTekst = substr($tekst, 4, strlen($tekst) > 6 ? 4 : 2);
	}
	if ($aarTekst !== '') {
		// a four-digit year is the year as written: 0026 is not 2026, and no wage slip is dated before 1000
		if (strlen($aarTekst) == 4 && (int)$aarTekst < 1000) return true;
		$aar = (int)$aarTekst;
		// only a two-digit year is a short year, read the way usdate() reads it
		if (strlen($aarTekst) == 2) $aar += ($aar < 80) ? 2000 : 1900;
	}
	$gemt = usdate($dato);
	if ($gemt == '1970-01-01') return true;
	list($gAar, $gMaaned, $gDag) = array_map('intval', explode('-', $gemt));
	if ($dag < 1 || $gDag != $dag) return true;
	if ($maaned !== NULL && $gMaaned != $maaned) return true;
	if ($aar !== NULL && $gAar != $aar) return true;
	return false;
}

/**
 * Puts the values of a Gem/Overfør that was stopped for a missing date back into the wage slip form (SST-943).
 * Nothing was saved, so the form is drawn from the stored slip with the same fields in the same places as the
 * posted form. The browser then sets every posted field back to its posted value, also as the field's default,
 * so printing and the next save use what was typed. Read-only fields keep their drawn value. The date stays empty,
 * and the list type selector keeps the type the piecework lines are drawn for (a type change is not applied).
 *
 * @param array<string, string|array<int|string, string>> $post The posted form fields ($_POST).
 * @return void Prints a <script> element after the form.
 */
function loenGenindsaet($post) {
	$felter = array();
	foreach ($post as $navn => $vaerdi) {
		if (is_array($vaerdi)) {
			foreach ($vaerdi as $nr => $v) {
				if (!is_array($v)) $felter[$navn.'['.$nr.']'] = (string)$v;
			}
		} else {
			$felter[$navn] = (string)$vaerdi;
		}
	}
	unset($felter['loendato']);
	unset($felter['listevalg_ny']); # the list type stays the one the piecework lines are drawn for
	$json = json_encode($felter, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
	if ($json === false) return;
	print "<script type=\"text/javascript\">
	(function (v) {
		var f = document.forms['loen'];
		if (!f) return;
		for (var i = 0; i < f.elements.length; i++) {
			var e = f.elements[i], t = (e.type || '').toLowerCase(), har = v.hasOwnProperty(e.name);
			if (!e.name || e.disabled || e.readOnly || t == 'submit' || t == 'button') continue;
			if (t == 'checkbox') {
				e.checked = e.defaultChecked = har;
			} else if (!har) {
				continue;
			} else if (t == 'radio') {
				e.checked = e.defaultChecked = (e.value == v[e.name]);
			} else if (e.tagName == 'SELECT') {
				for (var o = 0; o < e.options.length; o++) {
					e.options[o].defaultSelected = (e.options[o].value == v[e.name]);
					if (e.options[o].defaultSelected) e.selectedIndex = o;
				}
			} else {
				e.value = e.defaultValue = v[e.name];
			}
		}
	})($json);
	</script>\n";
}

/** Confirm that the wage-slip transaction was stored before reporting success. */
function loenCommitAction(): bool {
	try {
		if (empty($GLOBALS['db_modify_fejl']) && transaktion('commit')) {
			return true;
		}
	} catch (mysqli_sql_exception $error) {
		error_log($error->getMessage());
	}
	if (!empty($GLOBALS['db_modify_fejl']) || db_is_mysql()) {
		transaktion('rollback');
	}
	return false;
}

/** Show the failed action while the wage page still has writable response headers. */
function loenSaveError(string $message, int $sprog_id, int $status): void {
	if (!headers_sent()) {
		http_response_code($status);
	}
	print '<p>' . htmlspecialchars(findtekst_utf8($message, $sprog_id), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
}

/** @return string SQL condition for slips that can still join a settlement. */
function akkDyrtidOpenStatusSql(): string {
	return "trim(coalesce(afregnet,''))='' and trim(coalesce(godkendt,''))='' and trim(coalesce(afvist,''))=''";
}

/** @return list<array<string, mixed>> The ordered Dyrtid slips displayed on this settlement. */
function akkDyrtidRoster($id, $sag_id, $opg_id): array {
	$result = db_select("select * from loen where " . akkDyrtidListeSql($id, $sag_id, $opg_id) . " order by loendate, id", __FILE__ . " linje " . __LINE__);
	$rows = array();
	while ($row = db_fetch_array($result)) {
		$rows[] = $row;
	}
	return $rows;
}

/**
 * Link the Dyrtid slips in the locked roster and finish any other slips already linked to this settlement.
 *
 * @param string $closedBy SQL-escaped login name.
 * @param list<array<string, mixed>> $roster The Dyrtid slips checked before the settlement was written.
 */
function akkDyrtidTransfer(int $id, int $sag_id, int $opg_id, int $afsluttet, string $closedBy, array $roster): void {
	$eligible = '1=0';
	if ($roster) {
		$rosterIds = implode(',', array_map('intval', array_column($roster, 'id')));
		$eligible = "id in ($rosterIds) and " . akkDyrtidListeSql($id, $sag_id, $opg_id) . ' and ' . akkDyrtidMedDatoSql();
	}
	$linked = "master_id='$id' and coalesce(art,'') != 'akktimer' and " . akkDyrtidOpenStatusSql();
	$qtxt = "update loen set afsluttet='$afsluttet',afsluttet_af='$closedBy',master_id='$id' where ($eligible) or ($linked)";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}

/** Detect roster changes while the settlement form was open. */
function akkDyrtidRosterRevision(int $sag_id, int $opg_id, array $rows): string {
	return hash('sha256', serialize(array($sag_id, $opg_id, $rows)));
}

/**
 * The one SQL rule for "this Dyrtid slip has a date" (SST-961). A missing date is stored as 01-01-1970, so a
 * date up to 01-01-1970 (also a typo year such as 0201) or NULL counts as no date. Overfør of an akkordafregning
 * only stamps Dyrtid slips that meet it, and akkDyrtidUdenDato() lists the ones that do not, so both use this rule.
 *
 * @return string SQL condition on loen.loendate, true only for a real date.
 */
function akkDyrtidMedDatoSql() {
	return "coalesce(loendate > '1970-01-01', false)";
}

/**
 * The SQL condition for the Dyrtid slips on an akkordafregning's list (same case and task, art 'akktimer', not
 * the slip itself, linked to this slip or to none, unpaid, unapproved and unrejected).
 * The roster, the missing-date check, row locking and transfer use this same condition.
 *
 * @param int $id     The akkordafregning (loen.id).
 * @param int $sag_id The case (sager.id).
 * @param int $opg_id The task (opgaver.id); 0 = no task.
 * @return string SQL condition on loen, values cast to int.
 */
function akkDyrtidListeSql($id, $sag_id, $opg_id) {
	$id     = (int)$id;
	$sag_id = (int)$sag_id;
	$opg_id = (int)$opg_id;
	return "sag_id='$sag_id' and opg_id='$opg_id' and art='akktimer' and id != '$id' and (master_id='$id' or master_id='0' or master_id is NULL) and " . akkDyrtidOpenStatusSql();
}

/**
 * Locks the Dyrtid slips on an akkordafregning's list (with or without a date) until the transaction of
 * ret_loen() ends. Overfør calls it before it checks their dates, so another user cannot change a date between
 * the check and the transfer; a save of such a slip waits until the transfer is committed.
 * Lock order: the case, then the akkordafregning, then the slips in id order. Afvis and Godkend also lock the
 * akkordafregning before its slips, and the case lock serializes transfers on the same case.
 *
 * @param int $id     The akkordafregning (loen.id).
 * @param int $sag_id The case (sager.id).
 * @param int $opg_id The task (opgaver.id); 0 = no task.
 * @return void
 */
function akkDyrtidLaas($id, $sag_id, $opg_id) {
	db_select("select id from sager where id='" . (int)$sag_id . "' for update", __FILE__ . " linje " . __LINE__);
	db_select("select id from loen where id='" . (int)$id . "' for update", __FILE__ . " linje " . __LINE__);
	$q = db_select("select id from loen where " . akkDyrtidListeSql($id, $sag_id, $opg_id) . " order by id for update", __FILE__ . " linje " . __LINE__);
	while (db_fetch_array($q)) {
		// the rows are only locked
	}
}

/**
 * The Dyrtid slips without a date on an akkordafregning's list: the same rows as the list in ret_loen()
 * (same case and task, art 'akktimer', not the slip itself, not linked to another slip, not rejected).
 * A missing date is stored as 01-01-1970; a year up to 1970 is treated the same way. Such a slip is
 * counted in the akkordafregning, but payroll never pays its Dyrtid part, so Overfør waits until it has
 * a date.
 *
 * @param int $id     The akkordafregning (loen.id); 0 for a slip that is not saved yet.
 * @param int $sag_id The case (sager.id).
 * @param int $opg_id The task (opgaver.id); 0 = no task.
 * @return array<int, array{id: int, nummer: string}> One entry per slip, ordered by number.
 */
function akkDyrtidUdenDato($id, $sag_id, $opg_id) {
	$slips = array();
	$qtxt = "select id,nummer from loen where " . akkDyrtidListeSql($id, $sag_id, $opg_id) . " and not " . akkDyrtidMedDatoSql() . " order by nummer";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$slips[] = array('id' => (int)$r['id'], 'nummer' => $r['nummer']);
	}
	return $slips;
}

/**
 * The red note on an akkordafregning that lists Dyrtid slips without a date, with a link to each slip.
 *
 * @param array<int, array{id: int, nummer: string}> $slips From akkDyrtidUdenDato().
 * @param int $sprog_id The user's language.
 * @return string HTML paragraph.
 */
function akkDyrtidUdenDatoTekst($slips, $sprog_id) {
	$links = array();
	foreach ($slips as $slip) {
		$links[] = "<a href=\"loen.php?id=" . (int)$slip['id'] . "&amp;funktion=ret_loen\">" . htmlspecialchars((string)$slip['nummer']) . "</a>";
	}
	$tekst = "<p style=\"color: red;\"><b>" . findtekst('8461|Dyrtidssedler uden dato', $sprog_id) . ":</b> ";
	$tekst.= lcfirst(findtekst('2248|Nr.', $sprog_id)) . " " . implode(', ', $links) . ". ";
	$tekst.= findtekst('8462|Akkordafregningen kan ikke overføres, før sedlerne har en dato. En overført seddel skal først afvises af en godkender.', $sprog_id) . "</p>\n";
	return $tekst;
}

?>
