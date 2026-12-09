<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- systemdata/regnskabskort.php --- ver 5.1.1 -- 2026-12-04 --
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
// ----------------------------------------------------------------------------
// 2013.02.10 Break ændret til break 1
// 2015-01-02 Tilrettet til dynamisk lagerværdi. Søg find_lagervaerdi
// 20150327 CA  Topmenudesign tilføjet søg 20150327
// 20170516 Div oprydning samt tilføjelse af laas_lager Søg laas
// 20190221 MSC - Rettet topmenu design og isset fejl
// 20190225 MSC - Rettet topmenu design
// 20210101 PHR - Various changes and cleanup. Accounting now alloewd by default.
// 20210709 LOE - Translated these texts
// 20220103 PHR - Made some cleanup, set it to save twice and set year active when new year created.
// 20220614 MSC - Implementing new design
// 20230609 PHR - php8
// 20231230 PHR - Added individual groups for each year.
// 20250522	PHR	- (int)$id
// 20250702 PHR - PHP8
// 20261007 MJ SST-829 A new accounting year no longer copies the art='LG' rows.
//                  Warehouses are not per-year data - stock is keyed on grupper.kodenr
//                  - so each copy only added a duplicate to every warehouse list.
// 20261005 SS Settings redesign G1.2: the year list and "create" live in Indstillinger » Virksomhed » Regnskabsår; this page without an id redirects there and keeps the opening balance.
//             Audit fixes: F4 (primo transfer query built with = instead of .=), F5 (the previous year was tested as the year itself), F7 (dead lock-stock redirect), F8 (aaben unchecked), F9 (posted values cast/escaped).
// 20261008 SS Settings 4e: the old top-menu ($menu=='T') branches removed; the else legs stay (spec §7.6 R3).
// 20261105 CL/LH A save POST (no ?id) no longer warns Undefined array key "id": the redirect guard and $id read the id with ifset($_GET, 'id').
// 20261112 CL/MMR SST-1005 Gem/opdatér also updates the opening balances of the later years, and says so when a balance cannot be transferred.
//                 The year before is carried forward again, so a fixed «Overfør til» clears the message; a blocked transfer leaves the later years alone.
//                 A blocked transfer into the saved year keeps that year's opening balances as they were; the alert text is JSON-encoded.
// 20261113 CL/MMR SST-1005 The «Overfør til» choices that change on the year before are written before this year is locked, and unchanged ones are not written there at all (Codex round 9).
//                 A deleted year before this one is recognised by the timestamp deleteFiscalYear.php writes too, the card shows the year before's marker, not its own, and the Debet/Kredit opening balances of the first year after a deleted year are saved (Codex round 17).
//                 The posted year number is cast to an integer, and the «Overfør til» loop only reads saldo when the form posted it (Codex round 18).
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261116 CL/MMR SST-1005 Merged with the settings redesign: the «Overfør til» loop of year 1 and a year after a deleted year keeps the F4 fix (.=, cast values) and only runs when the form posted saldo.
//                 A year after a deleted year shows its opening balance read-only again (fiscalYearInc/yearX1.php), so its Debet/Kredit save is gone; the later years are still carried from it.
// 20261119 CL/ASR When last year's chart has no Sideskift (X) account, Gem saves the Overfør til and writes the opening with updateFollowingOpeningBalances() (owner's decision 19 Nov 2026).
//                 It uses place mode for a year whose chart it copies and delta mode otherwise, so it no longer drops last year's result.
// 20261119 CL/ASR Gem takes the opening-balance carry's lock before its transaction (p1-pos-close-R1).
//                 It warns when the carry stops at this year because the result has no Resultat account with a status account after it, so the rows write the opening without the result (p1-yearend-F1, owner's decision 19 Nov 2026).
// 20261119 CL/ASR The warning also comes where the carry stops at this year because a status account of last year has no account in it, so the rows leave out the result already in the opening and that balance (p1-yearend-F1, review round 2).
//                 It says what the rows wrote: what was left out with its amount, or that no result is missing when last year's result was already moved onto a status account, and the opening's sum.
//                 The result it calls left out counts the postings on 6935 Årets resultat and other accounts that are neither S nor D, as the carry's place rule does, so a result closed by D 6935 / K 6940 within last year is no longer reported as missing (review round 6).
// 20261120 CL/ASR Gem keeps the opening-balance carry's lock until the card has recalculated the saved year (genberegn()), so a POS day close waiting for the lock no longer starts in between and fails on a row the recalculation rewrites (p1-pos-close-N1).
// 20261120 CL/MMR SST-1005 A failed statement during the save, also in the card's own primo reset, leaves the message that asks for Gem/opdatér again (Codex round 22).
// 20261120 CL/MMR SST-1005 A COMMIT the database refuses also leaves that message, and the card commits through followingOpeningBalanceCommit() (Codex round 23).
// 20261125 CL/MMR SST-1005 The settings rows the carry-forward writes are created before the card's transaction begins, so MySQL never waits for their creation lock inside it (Codex round 31).
// 20261126 CL/MMR SST-1005 The failure guard is armed before those rows are prepared, and a missing year before this one is a boundary like a deleted one: the card shows and keeps this year's own opening balances (CodeRabbit on PR #1109).
// 20261130 CL/LH Live backport of master's #1033 fix (audit F4/F9): the year-1 primo transfer is built with .= (it ran the invalid SQL "kontonr=... and regnskabsaar=N", so the whole save was rolled back), with the posted values cast/escaped.
//                A previous year deleted by deleteFiscalYear() (box10 holds a timestamp) counts as deleted, so its successor's primo is no longer reset to 0.
//                Live only: after a deleted year the save leaves primo as it is and adds no posted transfer (master adds it): there is nothing to transfer from, and a card opened before the deletion would add a stale one.
// 20261204 CL/LH Merge of master into #1199: Gem keeps master's carry-forward (SST-1005), which puts back the year's opening and alerts when the transfer into it is blocked.
//                Without a Sideskift account last year, Gem saves the Overfør til and skips the rows (20261119), and that carry-forward writes the opening, by the change only.
//                The warning of 20261119 about an opening written from the rows is gone, since that opening is now put back.
@session_start();
$s_id=session_id();

$aut_lager=$aaben=$beskrivelse=$laast=$setFiscialYear=NULL;

$modulnr=2;
$title="Regnskabskort";
$css="../css/standard.css";

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/genberegn.php");
include("../includes/topline_settings.php");

if (!(int) ifset($_GET, 'id', 0) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Location: settingsSection.php?s=company.fiscal_years&moved=regnskabskort#create');
	exit;
}

print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";
include("top.php");
	print "<table cellpadding=\"1\" cellspacing=\"1\" border=\"1\"><tbody>";
	print "<table width=100% height=100% border=0 cellspacing=0 cellpadding=0><tbody>"; ####################table 1a start.
	print "<tr><td align='center' valign=top>";
	print "<a href=\"javascript:confirmClose('regnskabsaar.php','". findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id) ."')\">";
	if ($menu=='S') {
		print "<button style = '$buttonStyle; width: 10%' onMouseOver=\"this.style.cursor='pointer'\">";
	} else {
		print "<button style = 'width: 80px;'>";
	}
	print findtekst('2172|Luk', $sprog_id)."</button></a>";
	print "<table width=100% align='center' border=0 cellspacing=4 cellpadding=0><tbody>\n"; ##############table 2b start
	print "<tr>\n";
	print "</tbody></table>\n"; #####################################################table 2b slut.
	print "</td></tr>\n";
	print "<tr>\n";
	print "<td align = center valign = center>";
	print "<table class='dataTable2' cellpadding=0 cellspacing=0 border=1><tbody>\n"; ############################	##table 3b start

$id=ifset($_GET, 'id');

if ($_POST) {
	$id = (int)if_isset($_POST['id'],0);
	$beskrivelse = if_isset($_POST['beskrivelse']);
	$kodenr = (int) if_isset($_POST['kodenr'], 0);
	$kode = db_escape_string((string) if_isset($_POST['kode'], ''));
	$startmd = if_isset($_POST['startmd']);
	$startaar = if_isset($_POST['startaar']);
	$slutmd = if_isset($_POST['slutmd']);
	$slutaar = if_isset($_POST['slutaar']);
	$aaben = isset($_POST['aaben']) ? 'on' : '';
	$fakt = (int) if_isset($_POST['fakt'], 0);
	$modt = (int) if_isset($_POST['modt'], 0);
	$no_faktbill = isset($_POST['no_faktbill']) ? 'on' : '';
	$faktbill = isset($_POST['faktbill']) ? 'on' : '';
	$modtbill = isset($_POST['modtbill']) ? 'on' : '';
	$kontoantal = if_isset($_POST['kontoantal']);
	$kontonr = if_isset($_POST['kontonr']);
	$debet=if_isset($_POST['debet']);
	$kredit=if_isset($_POST['kredit']);
	$saldo = if_isset($_POST['saldo']);
	$overfor_til = if_isset($_POST['overfor_til']);
#		$primotal = if_isset($_POST['primotal']);
	$aar=date("Y");
	$topaar=$aar+10;
	$bundaar=$aar-20;
	$fejl=0;
	$startmd=$startmd*1;
	$startaar=$startaar*1;
	$slutmd=$slutmd*1;
	$slutaar=$slutaar*1;

	if (!$beskrivelse){
		$beskrivelse = $startaar;
		if ($startaar != $slutaar) $beskrivelse.= "/".$slutaar;
	}
	if (($startmd<1)||($startmd>12)){
		alert(findtekst('2476|Startmåned', $sprog_id)." ".strtolower(findtekst('2480|Skal være mellem', $sprog_id))." 1 ".strtolower(findtekst('2481|Og', $sprog_id))." 12!");
		$startmd="";
	}
	elseif ($startmd<10) $startmd="0".$startmd;
	if (($slutmd<1)||($slutmd>12)){
		alert(findtekst('2477|Slutmåned', $sprog_id)." ".strtolower(findtekst('2480|Skal være mellem', $sprog_id))." 1 ".strtolower(findtekst('2481|Og', $sprog_id))." 12!");
		$slutmd="";
	}
	elseif ($slutmd<10) $slutmd="0".$slutmd;
	if (($startaar<$bundaar)||($startaar>$topaar)){
		alert(findtekst('2478|Startår', $sprog_id)." ".strtolower(findtekst('2480|Skal være mellem', $sprog_id))." $bundaar ".strtolower(findtekst('2481|Og', $sprog_id))." $topaar!");
		$startaar="";
	}
	if (($slutaar<$bundaar)||($slutaar>$topaar)){
		alert(findtekst('2479|Slutår', $sprog_id)." ".strtolower(findtekst('2480|Skal være mellem', $sprog_id))." $bundaar ".strtolower(findtekst('2481|Og', $sprog_id))." $topaar!");
		$slutaar="";
	}
	$startdato=$startaar.$startmd;
	$slutdato=$slutaar.$slutmd;
	if ($slutdato<=$startdato){
		alert(findtekst('2482|Regnskabsår skal slutte senere end det starter', $sprog_id));
		$aaben="";
	}
	$qtxt = "select id from grupper where kodenr = '$kodenr' and art = 'RA'";
	if ((($id!=0)||(!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)))) &&
	(($startmd)&&($slutmd)&&($startdato)&&($slutdato)&&($startaar)&&($slutaar)&&($beskrivelse))) {
		// The opening-balance carry's lock before this save's transaction (p1-pos-close-R1): a carry in another session (a
		// POS day close, a journal posted into last year, a new fiscal year) is waited for, the save reads what it
		// committed, and no other carry writes over this save's opening before it has committed.
		include_once(__DIR__ . '/../includes/updateFollowingOpeningBalances.php');
		openingCarryLockBeforeTransaction();
		// SST-1005: a failed statement anywhere in this save ends the request (db_modify() exits) and rolls all of it back;
		// the guard then stores the message that tells the user to press Gem/opdatér again (Codex round 22). It is armed
		// before the settings rows are prepared, which can fail too (CodeRabbit on PR #1109).
		$openingGuard = followingOpeningBalanceFailureGuard($kodenr - 1, $kodenr - 1);
		// The settings rows the carry-forward writes exist before the transaction begins (Codex round 31).
		followingOpeningBalancePrepareRows();
		transaktion ("begin");
		// SST-1005: the «Overfør til» choices that change on the year before are written first, so this card never
		// holds its own year while it waits for a journal posting in the year before. Then this year's opening
		// balances before the save, kept if the transfer into the year cannot be made.
		followingOpeningBalanceSaveLastYearChoices($kodenr, $kontonr, $overfor_til, $kontoantal);
		$primoBeforeSave = followingOpeningBalancePrimo($kodenr, true);
		($id == 0)?$nn=2:$nn=1;
		for($n=0;$n<$nn;$n++) { // 1. time it must be rerun to catch and update last year's result.
		if ($id == 0){
			$qtxt = "insert into grupper (beskrivelse,kodenr,kode,art,box1,box2,box3,box4,box5)";
			$qtxt.= " values ";
			$qtxt.= "('".db_escape_string($beskrivelse)."','$kodenr','$kode','RA','$startmd',";
			$qtxt.= "'$startaar','$slutmd','$slutaar','$aaben')";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			$qtxt = "select id from grupper where kodenr = '$kodenr' and art = 'RA'";
			$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
			$row = db_fetch_array($query);
			$id = $row['id'];
			$setFiscialYear=1;
		}
		if ($n == 0) {
			$qtxt = "select id from grupper where fiscal_year = '$kodenr' and art != 'RA'";
			if (!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$tmp =$kodenr - 1;
				// 20261007 MJ SST-829 Warehouses are not tied to an accounting year - stock is
				// keyed on grupper.kodenr, and the rest of the code reads art='LG' without
				// fiscal_year. Copying them gave every warehouse an extra row per year, which
				// every list that does not de-duplicate then showed twice. Only the copy is
				// narrowed; the guard above asks whether this year was already populated, and
				// changing what that counts could make a half-migrated tenant copy twice.
				$qtxt = "select * from grupper where fiscal_year > '0' and fiscal_year = '$tmp' and art != 'RA' and art != 'LG'";
				$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$qtxt = "CREATE TEMP TABLE tmp (like grupper)";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt = "INSERT INTO tmp SELECT * FROM grupper WHERE id = '$r[id]'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt = "UPDATE tmp SET id = nextval('grupper_id_seq'), fiscal_year = '$kodenr'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt = "INSERT INTO grupper SELECT * from tmp";
					db_modify("INSERT INTO grupper SELECT * from tmp",__FILE__ . " linje " . __LINE__);
					db_modify("DROP TABLE tmp",__FILE__ . " linje " . __LINE__);
				}
			}
		}
		if ($kodenr==1) {
			for ($x=1; $x<=$kontoantal; $x++) {
				$sum=0;
				if ($debet[$x]) $sum+=usdecimal($debet[$x]);
				if ($kredit[$x]) $sum-=usdecimal($kredit[$x]);
				$qtxt = "update kontoplan set primo='$sum' where kontonr='$kontonr[$x]' and regnskabsaar='1'";
				db_modify ($qtxt,__FILE__ . " linje " . __LINE__);
			}
			if (db_fetch_array(db_select("select * from grupper where art = 'RB'",__FILE__ . " linje " . __LINE__))) {
				$qtxt = "update grupper set box1 = '$fakt', box2 = '$modt', box3 = '$faktbill', box4 = '$modtbill', box5 = '$no_faktbill' ";
				$qtxt.= "where art = 'RB'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			} else {
				$qtxt = "insert into grupper (beskrivelse,kodenr,kode,art,box1,box2,box3,box4,box5) values ";
				$qtxt.= "('Regnskabsbilag','1','1','RB','$fakt','$modt','$faktbill','$modtbill','$no_faktbill')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
		if ($id>0 && $kodenr>0) {
			$qtxt = "select kodenr from grupper where id = '$id' and art = 'RA'";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$preNo = $r['kodenr'] -1;
			if ($preNo) {
				$qtxt = "select box10 from grupper where art = 'RA' and kodenr = '$preNo'";
				$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				// SST-1005: deleteFiscalYear.php marks a deleted year with a timestamp, older deletions with 'on'. A missing
				// year before this one has no accounts to carry either, so this year keeps its own opening balances.
				$preDeleted = (!$r || followingOpeningBalanceYearDeleted($r['box10'])) ? 1 : 0;
			}
			$qtxt = "update grupper set beskrivelse = '".db_escape_string($beskrivelse)."', kodenr = '$kodenr', kode = '$kode', ";
			$qtxt.= "box1 = '$startmd', box2 = '$startaar', box3 = '$slutmd', box4 = '$slutaar', box5 = '$aaben' where id = '$id'";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			if ($kodenr==1 || $preDeleted){
				// SST-1005: only a form with «Overfør til» posts saldo; fiscalYearInc/yearX1.php posts none.
				// After a deleted year there is nothing to transfer from; a transfer posted from a card opened before the deletion is stale (#1245).
				for ($x=1; $kodenr==1 && is_array($saldo) && is_array($overfor_til) && $x<=$kontoantal; $x++) {
					if (!empty($saldo[$x]) && !empty($overfor_til[$x])) {
						$qtxt = "update kontoplan set primo=primo+" . (float) $saldo[$x] . ",overfor_til=" . (int) $overfor_til[$x] . " where ";
						$qtxt.= "kontonr='" . db_escape_string((string) $kontonr[$x]) . "' and regnskabsaar=" . (int) $kodenr;
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
				}
			} else {
				$qtxt = "select id from kontoplan where regnskabsaar = '$kodenr'";
				$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
				if($row = db_fetch_array($query)) {
					// Without a Sideskift (X) account last year the card has no Resultat row, so the rows below would take the
					// result off this year. Only the Overfør til is saved, as the rows do, and the rows are skipped: the opening
					// is written by updateOpeningBalancesAfterYearSave() below, which carries the balance accounts by that
					// Overfør til and moves the result account after the Resultat account (6940) by the change only, from the
					// opening the year has now. Where that carry is blocked, the year keeps this opening and the card says why.
					$skipRows = false;
					$qtxt = "select id from kontoplan where kontotype = 'X' and regnskabsaar = '" . ($kodenr - 1) . "'";
					if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
						for ($x=1; $x<=$kontoantal; $x++) {
							$transferTo = (int) ifset($overfor_til, $x, 0);
							if ($transferTo) {
								// SST-1005: on the year before only when it changes; followingOpeningBalanceSaveLastYearChoices() did that above.
								$qtxt = "update kontoplan set overfor_til='$transferTo' where kontonr='" . ((int) ifset($kontonr, $x, 0)) . "' and ";
								$qtxt.= "(regnskabsaar='$kodenr' or (regnskabsaar=$kodenr-1 and coalesce(overfor_til,0)<>'$transferTo'))";
								db_modify($qtxt, __FILE__ . " linje " . __LINE__);
							}
						}
						$skipRows = true;
					}
					if (!$skipRows) {
						$qtxt = "update kontoplan set primo='0' where  regnskabsaar = '$kodenr'";
						db_modify ($qtxt,__FILE__ . " linje " . __LINE__);
						for ($x=0; $x<=$kontoantal; $x++) {
							$overfor_til[$x]=(int)$overfor_til[$x];
							$kontonr[$x]=$kontonr[$x]*1;
							if ($overfor_til[$x]) {
								$saldo[$x]=(float)$saldo[$x]; #phr 20110605
								// SST-1005: on the year before only when it changes; an existing year already did that above.
								$qtxt = "update kontoplan set overfor_til='$overfor_til[$x]' where kontonr='$kontonr[$x]' and ";
								$qtxt.= "(regnskabsaar='$kodenr' or (regnskabsaar=$kodenr-1 and coalesce(overfor_til,0)<>'$overfor_til[$x]'))";
								db_modify ($qtxt,__FILE__ . " linje " . __LINE__);
								$qtxt = "update kontoplan set primo=primo+'$saldo[$x]' where kontonr='$overfor_til[$x]' and regnskabsaar=$kodenr";
								db_modify ($qtxt,__FILE__ . " linje " . __LINE__);
							}
						}
					}
				} else {
					$qtxt = "select * from kontoplan where regnskabsaar=$kodenr-1 order by kontonr";
					$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
					$y=0;
					while ($row = db_fetch_array($query)) {
						if ($row['kontotype']=="S") {
						$belob=$row['saldo'];
						} else $belob='0';
						if (!$belob) $belob='0';
						if (!$row['fra_kto']) $row['fra_kto']='0';
						if (!$row['til_kto']) $row['til_kto']='0';
						if (!$row['overfor_til']) $row['overfor_til']='0';
						$qtxt = "insert into kontoplan ";
						$qtxt.= "(kontonr,beskrivelse,kontotype,moms,fra_kto,til_kto,lukket,";
						$qtxt.= "primo,regnskabsaar,overfor_til,genvej,valuta)";
						$qtxt.= " values ";
						$qtxt.= "('$row[kontonr]','".db_escape_string($row['beskrivelse'])."','$row[kontotype]','$row[moms]',";
						$qtxt.= "'$row[fra_kto]','$row[til_kto]','$row[lukket]','$belob','$kodenr','$row[overfor_til]',";
						$qtxt.= "'$row[genvej]','". (int)$row['valuta'] ."')";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
					// The copy opens each balance account with its own saldo, the result on no account. Without a Sideskift
					// (X) account last year, place it as Indstillinger » Regnskabsår » Opret does (settings_fiscal_year_create()).
					$qtxt = "select id from kontoplan where kontotype = 'X' and regnskabsaar = '" . ($kodenr - 1) . "'";
					if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
						$placeStop = $placeDeferred = null;
						updateFollowingOpeningBalances($kodenr - 1, $placeStop, $placeDeferred, OPENING_CARRY_PLACE);
					}
				}
			}
		}
		}
		// SST-1005: as if Gem/opdatér was pressed on this year and every later year.
		$openingStop = updateOpeningBalancesAfterYearSave($kodenr, $primoBeforeSave);
		// A refused COMMIT ends the request like a failed statement; the guard is only disarmed once it is committed.
		if (followingOpeningBalanceCommit() && $openingGuard) followingOpeningBalanceFailureGuard(null);
		if ($openingStop) {
			print followingOpeningBalanceAlertScript($openingStop, $sprog_id);
		}
	}
}
if ($setFiscialYear) {
	include("../includes/connect.php");
	db_modify("update online set regnskabsaar = '$kodenr' where session_id = '$s_id'",__FILE__ . " linje " . __LINE__);
	if ($revisor) {
		$qtxt = "update revisor set regnskabsaar = '$kodenr' where brugernavn = '$brugernavn' and db_id='$db_id'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	include("../includes/online.php");
	if (!$revisor) db_modify("update brugere set regnskabsaar = '$kodenr' where id = '$bruger_id'",__FILE__ . " linje " . __LINE__);
}

if ($id > 0) {
	$qtxt = "select kodenr from grupper where id = '$id' and art = 'RA'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	// SST-1005: the year before this one (it read this year's own marker), deleted with a timestamp or 'on'.
	$preNo = (int)$r['kodenr'] - 1;
	$preDeleted = 0;
	if ($preNo > 0) {
		$qtxt = "select box10 from grupper where art = 'RA' and kodenr = '$preNo'";
		$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		include_once(__DIR__ . '/../includes/updateFollowingOpeningBalances.php');
		// A missing year before this one is shown like a deleted one: this year's own opening balances, read-only.
		$preDeleted = (!$r || followingOpeningBalanceYearDeleted($r['box10'])) ? 1 : 0;
	}

	$query = db_select("select * from grupper where id = '$id' and art = 'RA'",__FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		genberegn($row['kodenr']);
		if (function_exists('openingCarryUnlock')) openingCarryUnlock(); // held since Gem (p1-pos-close-N1)
		if ($row['kodenr']==1) {
			include_once("fiscalYearInc/year1.php");
			year1($row['id'], $row['kodenr'], $row['beskrivelse'], $row['box1'], $row['box2'], $row['box3'], $row['box4'], $row['box5'],'');
		} elseif ($preDeleted) {
			include_once("fiscalYearInc/yearX1.php");
			yearX1($row['id'], $row['kodenr'], $row['beskrivelse'], $row['box1'], $row['box2'], $row['box3'], $row['box4'], $row['box5'],$row['box9']);
		} else {
			include_once("fiscalYearInc/yearX.php");
			yearX($row['id'], $row['kodenr'], $row['beskrivelse'], $row['box1'], $row['box2'], $row['box3'], $row['box4'], $row['box5'],$row['box9']);
		}
	}
} else {
	// Create a new fical year
#	Print "<BODY onLoad=\"javascript:alert('$tekst')\">";
#	print "<BODY onLoad=\"javascript:velkommen=window.open('velkommen.html','velkommen','".$jsvars."';) velkommen.focus();\";"
	print "<BODY onLoad=\"javascript:docChange = true;\">";
	$x=0;
	$q = db_select("select * from grupper where art = 'RA' order by kodenr desc",__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($x <= $r['kodenr']) $x = $r['kodenr'];
	}
	$query = db_select("select * from grupper where art = 'RA' and kodenr='$x'",__FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		// Create the next fiscal year using last year as month values
		$x++;
		if ($row['box3']==12) {
			$startmd  = 1;
			$startaar = $row['box4']+1;
		} else {
			$startmd  = $row['box3']+1;
			$startaar = $row['box4'];
		}
		$slutmd  = $row['box3'];
		$slutaar = $row['box4']+1;
		$deleted = $row['box10'];
	} else {
		// Create the first year with sensable defaults
		$beskrivelse = date('Y');
		$startaar    = date('Y');
		$startmd     = '01';
		$slutaar     = date('Y');
		$slutmd      = '12';
		$aaben       = 'on';
	}

	if ($x==0) {
		include_once("fiscalYearInc/year1.php");
		year1($id, 1, $beskrivelse, $startmd, $startaar, $slutmd, $slutaar, $aaben,$aut_lager);
	} else {
		include_once("fiscalYearInc/yearX.php");
		yearX($id, $x, $beskrivelse, $startmd, $startaar, $slutmd, $slutaar, $aaben,$aut_lager);
	}
}

######################################################################################################################
?>