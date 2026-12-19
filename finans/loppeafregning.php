<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/loppeafregning.php --- ver 5.1.1 --- 2026.12.18 ---
/// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under thefrom kontoplan where regnskabsaar terms of the GNU General Public License (GPL)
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
// Copyright (c) 2016-2026 Danosoft ApS
// -----------------------------------------------------------------------------------
// 20180621 PHR Summer tillægges moms hvis ordrelinjer er momsbelagt. Søg momsfri & momssats
// 20211020 PHR Comparing $gruppesum[$y] to $totalsum and regulating $gruppesum[$y] if diff less than 0.1 to avoid diff in ledger.
// 20250530 PHR Fixed an error in extraction the account no. and added % or text
// 20251119 PHR Changed transdate ($dd) to date of settlement
// 20260714 CX/PHR Skip items whose account part (from character six) is not numeric
// 20261109 CL/SS SST-919: Leave out sales already settled at the cash count (ordrer.settletime > 0); query in loppeafregningSalesQuery().
// 20261110 CL/SS SST-919 review: Leave out only the lines the cash count settles, so a zero-cost line or a line with a NULL value on a settled order stays here.
// 20261218 CL/MMR SST-1164 Count the first five characters of the item number in characters, so a shop code with æ, ø or å gives the right account.
//                 The includes use __DIR__ (Codex).

@session_start();
$s_id=session_id();
		
$modulnr=12;	
$title="loppeafregning";
$css="../css/standard.css";
		
include(__DIR__ . "/../includes/connect.php");
include(__DIR__ . "/../includes/online.php");
include(__DIR__ . "/../includes/std_func.php");
include(__DIR__ . "/../includes/forfaldsdag.php");
require_once __DIR__ . '/../includes/commissionShopCode.php';

/**
 * Commission sales to settle in the journal.
 * Lines the cash count has settled are left out: commission lines with a price and a cost
 * on orders with ordrer.settletime > 0. Other lines on those orders stay, also when a value is NULL.
 *
 * @param string $vareprefix Item number prefix (kb, kn, ...).
 * @param string $varegruppe Item group, or '' for all.
 * @param string $fromDate   First invoice date, Y-m-d.
 * @param string $toDate     Last invoice date, Y-m-d.
 * @return string SQL selecting varenr, gruppe, pris, antal, momssats, momsfri and kostpris.
 */
function loppeafregningSalesQuery($vareprefix, $varegruppe, $fromDate, $toDate) {
	$qtxt = "select varer.varenr, varer.gruppe, batch_salg.pris, batch_salg.antal, ";
	$qtxt.= "ordrelinjer.momssats, ordrelinjer.momsfri, ordrelinjer.kostpris ";
	$qtxt.= "from batch_salg, varer, ordrelinjer, ordrer ";
	$qtxt.= "where varer.varenr like '" . db_escape_string($vareprefix) . "%' and ordrelinjer.id = batch_salg.linje_id and batch_salg.antal != 0 ";
	if ($varegruppe) {
		$qtxt.= "and varer.gruppe = '" . db_escape_string($varegruppe) . "' ";
	}
	$qtxt.= "and ordrer.id = ordrelinjer.ordre_id and (ordrer.settletime = '0' or ordrer.settletime is null ";
	$qtxt.= "or not coalesce(varer.provision > '0' and ordrelinjer.pris != '0' and ordrelinjer.kostpris > '0' ";
	$qtxt.= "and (ordrelinjer.varenr like 'kn%' or ordrelinjer.varenr like 'kb%'), false)) ";
	$qtxt.= "and batch_salg.vare_id = varer.id and batch_salg.fakturadate >= '" . db_escape_string($fromDate) . "' ";
	$qtxt.= "and batch_salg.fakturadate <= '" . db_escape_string($toDate) . "' order by varer.gruppe, varer.varenr, batch_salg.id";
	return $qtxt;
}

$kladde_id=if_isset($_GET['kladde_id']);
#echo "$kladde_id=if_isset($_GET[kladde_id])<br>";	
$fra=if_isset($_POST['fra']);
$til=if_isset($_POST['til']);
$vareprefix=if_isset($_POST['vareprefix']);
$varegruppe=if_isset($_POST['varegruppe']);
#$modkonto=if_isset($_POST['modkonto']);
$bilag=if_isset($_POST['bilag'])*1;
$provision=if_isset($_POST['provision']);
$kundedel=100-usdecimal($provision);

$x=0;
$q=db_select("select * from grupper where art = 'VG' and fiscal_year = '$regnaar' order by kodenr",__FILE__ . " linje " . __LINE__);
while ($r=db_fetch_array($q)) {
	$v_gr[$x]=$r['kodenr'];
	$vg_bskr[$x]=$r['beskrivelse'];
	$vg_modkonto[$x]=0;
	$x++;
}

#echo "$kladde_id && $modkonto && $fra && $til && $vareprefix && $provision<br>";
if ($kladde_id && $fra && $til && $vareprefix) {
	$qtxt = loppeafregningSalesQuery($vareprefix, $varegruppe, usdate($fra), usdate($til));
	$dd=usdate($til);
	$x=0;
	$y=0;
	$varenr=array();
	$invalidVarenr=array();
	$totalsum=0;
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		$kontoNr=commissionItemNoAfterShopCode($r['varenr']);
		if ($kontoNr === '' || !ctype_digit($kontoNr)) {
			if (!isset($invalidVarenr[$r['varenr']])) {
				$invalidVarenr[$r['varenr']]=true;
				print "Varenummeret " . htmlspecialchars($r['varenr']) . " er sprunget over: Kontonummeret efter de første fem tegn skal være numerisk.<br>";
			}
			continue;
		}
		if (in_array($r['varenr'],$varenr)) {
			$sum[$x]+=$r['antal']*$r['pris'];
			$cost[$x]+=$r['antal']*$r['kostpris'];
			$gruppesum[$y]+=$r['antal']*$r['pris'];
			$costSum[$y]+=$r['antal']*$r['kostpris'];
			if (!$r['momsfri']) {
				$sum[$x]+=$r['antal']*$r['pris']*$r['momssats']/100;
				$cost[$x]+=$r['antal']*$r['kostpris']*$r['momssats']/100;
				$gruppesum[$y]+=$r['antal']*$r['pris']*$r['momssats']/100;
			}
		} else {
			$x++;
			$varenr[$x]=$r['varenr'];
			$konto[$x]=$kontoNr;

			$sum[$x]=$r['antal']*$r['pris'];
			$cost[$x]=$r['antal']*$r['kostpris'];
			if (!$r['momsfri']) {
				$sum[$x]+=$r['antal']*$r['pris']*$r['momssats']/100;
				$cost[$x]=$r['antal']*$r['kostpris']*$r['momssats']/100;
			}
			$gruppe[$x]=$r['gruppe'];
			if ($x>1 && $gruppe[$x]!=$gruppe[$x-1]) $y++;
			$gruppesum[$y]+=$r['antal']*$r['pris'];
			$costSum[$y]+=$r['antal']*$r['kostpris'];
			if (!$r['momsfri']) {
				$gruppesum[$y]+=$r['antal']*$r['pris']*$r['momssats']/100;
				$costSum[$y]+=$r['antal']*$r['kostpris']*$r['momssats']/100;
			}
		}
		if ($sum[$x]) $custPart[$x]=100 - ($sum[$x]-$cost[$x]) * 100/$sum[$x];
		else $custPart[$x] = 0;
	}
#	if ($x) $gruppesum[$y]+=$sum[$x];
	$y=0;
	for ($x=1;$x<=count($varenr);$x++) {
		if (is_numeric($provision)) $udbetales[$x]=afrund($sum[$x]/100*$kundedel,2);
		else $udbetales[$x]=afrund($cost[$x],2);
		$totalsum+=$udbetales[$x];
#		$konto=str_replace($vareprefix,'',$varenr[$x]);
		$qtxt="insert into kassekladde (bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,kladde_id,valuta)";
		$qtxt.="  values ";
		$qtxt.="('$bilag','$dd','Afr: $konto[$x] $fra - $til ($custPart[$x]%)','','0','D','$konto[$x]','','$udbetales[$x]','$kladde_id','0')";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	for ($z=0;$z<count($v_gr);$z++) {
		if ($v_gr[$z]==$gruppe[$x-1] && $gruppesum[$y]) {
			if (is_numeric($provision)) $gruppesum[$y]=afrund($gruppesum[$y]/100*$kundedel,2);
			else $gruppesum[$y]=afrund($costSum[$y],2);
			if (abs($gruppesum[$y]-$totalsum) < 0.1) $gruppesum[$y] = $totalsum; #20211020
			$qtxt="insert into kassekladde (bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,kladde_id,valuta)";
			$qtxt.="  values ";
			$qtxt.="('$bilag','$dd','$afregning $fra - $til ','F','$vg_modkonto[$z]','','0','','$gruppesum[$y]','$kladde_id','0')";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
	}
	print count($varenr)." afregninger indsat i kasseklasse!<br><br>";
	print "<a href='kassekladde.php?kladde_id=$kladde_id'>Tilbage til kassekladde</a>";
} else {
	print "<form name='loppeafregning' action='loppeafregning.php?kladde_id=$kladde_id' method='post'>";
	print "<table><tbody>";
	print "<tr><td>Vareprefix</td><td><input type='text' name='vareprefix' value='$vareprefix'></td></tr>";
	print "<tr><td>Varegruppe</td><td><select name='varegruppe' value='$varegruppe'>";
	print "<option value=''></option>";
	for ($x=0;$x<count($v_gr);$x++) print "<option value='$v_gr[$x]'>$v_gr[$x] $vg_bskr[$x]</option>";
	print"</select></td></tr>";
	print "<tr><td>Provision</td><td><input type='text' name='provision' value='$provision'></td></tr>";
	print "<tr><td>Fra dato</td><td><input type='text' name='fra' value='$fra'></td></tr>";
	print "<tr><td>Til dato</td><td><input type='text' name='til' value='$til'></td></tr>";
	print "<tr><td>Bilag</td><td><input type='text' name='bilag' value='$bilag'></td></tr>";
#	print "<tr><td>Modkonto</td><td><input type='text' name='modkonto' value='$modkonto'></td></tr>";
	print "<tr><td colspan='2' style='text-align:center;'><input type='submit' name='loppeafregning' value='Dan liste'>";
	print "</form>";
}

?> 
