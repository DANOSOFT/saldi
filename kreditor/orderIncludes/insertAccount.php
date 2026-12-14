<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- kreditor/ordreIncludes/insertAccount.php --- ver 5.1.1 --- 2026-11-29 ---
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
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20230509 PHR php8
// 20230718 LOE Minor modification
// 20231207 PHR lock table while finding next ordrenr.
// 20240626 PHR Added 'fiscal_year' in queries
// 20270226 PHR $art set to 'KO' if empty
// 20260710 MJ Preserve ref: use global $ref (from form) or look up employee naam, not raw brugernavn.
// 20260713 MJ Fix structural bug: orphaned if(!$afd){ caused all main logic to be skipped when afd was set. Also restore afd lookup from ansatte.
// 20260902 CL/LH  L4 finding master-data-supplier DEVY-1: selecting the supplier used to stamp today's date over an Ordredato the operator had already typed, and never stored Levdato. Keep the dates from the form (kreditor/ordre.php passes them along) and only fall back to today when nothing was entered.
// 20260908 CDX/LH Preserve the caller transaction during creditor order creation (SST-765).
// 20261105 CL/LH The new order's contact, delivery address and e-mail are set empty before the insert reads them (testlab DEVY-7).
//                What is stored is unchanged, as the unset values were stored empty too.
// 20261105 CL/MMR SST-951 A new creditor order takes the language (Sprog) of its creditor group, so it prints with that language's forms.
// 20261129 CL/SZ MB-139 bynavn from the supplier card stays unescaped in the global and is escaped where this file builds its SQL.
//                kreditor/ordre.php escapes it again in update ordrer, so an order made from an item number saved King''s Lynn for King's Lynn.

if (!function_exists('insertAccount')) {
/**
 * Create or update the creditor order header.
 *
 * @param int|string|null $id Order id, or zero to create a new order.
 * @param int|string $konto_id Creditor account id. returns zero if false-ness.
 * @param bool $manageTransaction False when the caller owns an active transaction.
 * @return int|string Order id, or zero if no order was created.
 */
function insertAccount($id, $konto_id, $manageTransaction = true) {
	global $addr1,$addr2,$art;
	global $betalingsbet,$betalingsdate,$brugernavn,$bynavn;
	global $cvrnr;
	global $gruppe;
	global $kred_ord_id;
	global $lager,$land;
	global $momssats;
	global $postnr,$regnaar;
	global $status,$sum;
	global $valuta,$omlev,$afd;
	global $ref;
	global $ordredate,$levdate;
	$tidspkt=date("U");

	if (!$konto_id) {
		return 0;
		exit;
	}
	if (!$id)          $id          = 0;
	if (!$kred_ord_id) $kred_ord_id = 0;
	if (!$lager)       $lager       = 0;
	if (!$status)      $status      = 0;
	if (!$sum)         $sum         = 0;
	if (!$art)         $art         = 'KO';
	// Not taken from the supplier: the order starts without contact, delivery address and e-mail.
	$kontakt = $email = '';
	$lev_navn = $lev_addr1 = $lev_addr2 = $lev_postnr = $lev_bynavn = $lev_kontakt = '';

	// Resolve the ref (our-reference) to store: prefer the already-selected employee
	// name ($ref from the POST form), then look it up from the employee table, then
	// fall back to the raw login name so the field is never left blank.
	$insert_ref = $ref ? $ref : null;
	$r_brg = db_fetch_array(db_select("select ansat_id from brugere where brugernavn = '$brugernavn'", __FILE__ . " linje " . __LINE__));
	if ($r_brg && $r_brg['ansat_id']) {
		$r_emp = db_fetch_array(db_select("select navn, afd from ansatte where id = " . (int)$r_brg['ansat_id'], __FILE__ . " linje " . __LINE__));
		if ($r_emp) {
			if (!$insert_ref && $r_emp['navn']) $insert_ref = $r_emp['navn'];
			if (!$afd && $r_emp['afd']) $afd = $r_emp['afd'];
		}
	}
	if (!$insert_ref) $insert_ref = $brugernavn;
	$afd = (int)$afd;

	// Set lager based on afd if lager is not already set
	if (!$lager && $afd) {
		$r_afd_lg = db_fetch_array(db_select("select box1 from grupper where kodenr='$afd' and art = 'AFD'",__FILE__ . " linje " . __LINE__));
		if ($r_afd_lg && $r_afd_lg['box1']) {
			$lager = (int)$r_afd_lg['box1'];
		}
	}

	$qtxt = "select * from adresser where id = '$konto_id'";
	$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
	if ($r = db_fetch_array($q))
	{
		$kontonr       = trim($r['kontonr']);
		$firmanavn     = db_escape_string(trim($r['firmanavn']));
		$addr1         = db_escape_string(trim($r['addr1']));
		$addr2         = db_escape_string(trim($r['addr2']));
		$postnr        = trim($r['postnr']);
		$bynavn        = trim($r['bynavn']);
		$land          = db_escape_string(trim($r['land']));
		$betalingsdage = $r['betalingsdage'];
		$betalingsbet  = trim($r['betalingsbet']);
		$cvrnr         = trim($r['cvrnr']);
		$notes         = db_escape_string(trim($r['notes']));
		$gruppe        = trim($r['gruppe']);
		$mail_fakt     = db_escape_string(trim($r['mailfakt']));
		if ($email && $mail_fakt) $udskriv_til = "email";
		else $udskriv_til = "PDF";
	}
	$formularsprog = '';
	if ($gruppe) {
		$qtxt = "select box1, box3, box4, box9 from grupper where art='KG' and kodenr='$gruppe' and fiscal_year = '$regnaar'";
		$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		$valuta = trim($r['box3']);
		$omlev  = trim($r['box9']);
		// SST-951: the group's Sprog decides which forms the order prints with, as on a sales order
		$formularsprog = trim((string)ifset($r, 'box4', ''));
		if (substr($r['box1'],0,1)=='K') {
			$tmp  = (float)substr($r['box1'],1,1);
			$qtxt = "select box2 from grupper where art='KM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
			$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
			$r = db_fetch_array($q);
			$momssats = (float)trim($r['box2']);
		} elseif (substr($r['box1'],0,1)=='E') {
			$momssats='0.00';
		} elseif (substr($r['box1'],0,1)=='Y') { 
			$momssats='0.00';
		}
	} elseif ($konto_id) print "<BODY onLoad=\"javascript:alert('Kreditor er ikke tilknyttet en kreditorgruppe')\">";
	$momssats=(float)usdecimal($momssats);
	if ((!$id)&&($firmanavn)) {
		if ($manageTransaction) {
			transaktion('begin');
		}
		// 20260902 CL/LH  L4 finding master-data-supplier DEVY-1: selecting the supplier used to
		// stamp today's date over an Ordredato the operator had already typed, and never stored
		// Levdato. Keep the dates from the form (kreditor/ordre.php passes them along) and only
		// fall back to today when nothing was entered.
		$ordredate = trim((string)$ordredate);
		if (strlen($ordredate) < 6) $ordredate = date("Y-m-d");
		$levdate = trim((string)$levdate);
		$levdate_sql = (strlen($levdate) >= 6) ? "'" . db_escape_string($levdate) . "'" : "NULL";
		$ordrenr = get_next_order_number('KO', false);
		$qtxt = "insert into ordrer ";
		$qtxt.= "(ordrenr,konto_id,kontonr,firmanavn,addr1,addr2,postnr,bynavn,land,kontakt,lev_navn,lev_addr1,";
		$qtxt.= "lev_addr2,lev_postnr,lev_bynavn,lev_kontakt,betalingsdage,betalingsbet,cvrnr,notes,art,ordredate,levdate,";
		$qtxt.= "email,momssats,status,ref,afd,lager,sum,hvem,tidspkt,valuta,kred_ord_id,omvbet,sprog)";
		$qtxt.= " values ";
		$qtxt.= "($ordrenr,$konto_id,'$kontonr','$firmanavn','$addr1','$addr2','$postnr','" . db_escape_string($bynavn) . "',";
		$qtxt.= "'$land','$kontakt','$lev_navn','$lev_addr1','$lev_addr2','$lev_postnr','$lev_bynavn','$lev_kontakt',";
		$qtxt.= "'$betalingsdage','$betalingsbet','$cvrnr','$notes','$art','" . db_escape_string($ordredate) . "',$levdate_sql,'$email','$momssats',$status,";
		$qtxt.="'$insert_ref','$afd','$lager','$sum','$brugernavn','$tidspkt','$valuta','$kred_ord_id','$omlev',";
		$qtxt.="'" . db_escape_string($formularsprog ? $formularsprog : 'Dansk') . "')";
/*		
		$qtxt = "insert into ordrer ";
		$qtxt.= "(ordrenr, konto_id, kontonr, firmanavn, addr1, addr2, postnr, bynavn, land,betalingsdage,  ";
		$qtxt.= "betalingsbet, cvrnr, notes, art, ordredate, momssats, status, hvem, tidspkt, valuta,omvbet, ";
		$qtxt.= " email, mail_fakt, udskriv_til,)";
		$qtxt.= " values ";
		$qtxt.= "($ordrenr, '$konto_id', '$kontonr', '$firmanavn', '$addr1', '$addr2', '$postnr', '$bynavn', ";
		$qtxt.= "'$land', '$betalingsdage', '$betalingsbet', '$cvrnr', '$notes', '$art', '$ordredate', '$momssats',";
		$qtxt.= "'0', '$brugernavn', '$tidspkt', '$valuta','$omlev', '$email', '$mail_fakt', '$udskriv_til')";
*/
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		if ($manageTransaction) {
			transaktion('commit');
		}
		$qtxt = "select max(id) as id from ordrer where ordrenr = '$ordrenr' and konto_id = '$konto_id' and tidspkt = '$tidspkt'";
		if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			$id=$r['id'];
		} else {
			alert("Something went wrong - call support");
			return '0';
			exit;
		}
	}
	elseif($firmanavn) {
		$q = db_select("select tidspkt from ordrer where id=$id and hvem='$brugernavn'",__FILE__ . " linje " . __LINE__);
		if ($r = db_fetch_array($q)) {
			$qtxt = "update ordrer set konto_id=$konto_id, kontonr='$kontonr', firmanavn='$firmanavn', ";
			$qtxt.= "addr1='$addr1', addr2='$addr2', postnr='$postnr', bynavn='" . db_escape_string($bynavn) . "', land='$land', ";
			$qtxt.= "betalingsdage='$betalingsdage', betalingsbet='$betalingsbet', cvrnr='$cvrnr', ";
			$qtxt.= "momssats='$momssats', notes='$notes', hvem = '$brugernavn', tidspkt='$tidspkt', ";
			$qtxt.= "valuta='$valuta', email='$email', mail_fakt='$mail_fakt', udskriv_til='$udskriv_til' ";
			$qtxt.= "where id=$id";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
		else {
			$q = db_select("select hvem from ordrer where id=$id",__FILE__ . " linje " . __LINE__);
			if ($r = db_fetch_array($q)) {
				alert ('Ordren er overtaget af $r[hvem]');
			} else alert ('Du er blevet smidt af');
		}
	}
	return $id;
}}
?>

