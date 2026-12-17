<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ------------------lager/lagerflyt.php-----------ver 5.1.1-------2026-12-17------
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2014-2026 Danosoft ApS
// ----------------------------------------------------------------------
//
// 20170425 - total omskrivning
// 20260526 PHR Fixed bug. In rare cases qty was not removed from the giving stock but just added to the recieving stock
// 20260603 PHR Fixed: $nyt_antal[$x] → $nyt_antal (array-access på scalar gav kun første ciffer → commit fejlede ved antal ≥ 10)
// 20260923 CDX/PHR List each transfer destination once across fiscal years.
// 20261026 LOE MB-65: assign module 9, refuse a read-only stock move and disable the move form.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261030 LOE MB-62 a read-only user sees the stock figure but no move form, instead of a disabled one.
// 20261104 CL/ASR A failed move between warehouses shows the error box (includes/errorReport.php) with a report to Saldi instead of the alert with the phone number.
// 20261105 CL/LH Opening and posting a move no longer reads request keys the links and the form never send (input, variant_id, batch_kob_id, batch_kob_antal).
//                $reg starts at 0 for a move of more than the stock too.
/* 
Ved flytning af varer fra et lager et andet nedskrives rest for disse i det nødvendige antal batch_kob linjer for 
det lager der flyttes fra, 
der oprettes et tilsvarende antal batch_salg linjer uden ordre & linje_id og der oprettes en ny linje i batch_kob 
uden uden ordre & linje_id, med det flyttede antal som antal & rest, snitprisen for de flyttede varer samt nyt lager.
*/ 
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261217 CL/MMR A move no longer overwrites a stock change made while it runs.
//                 It locks the item first, reads the batches locked and writes lagerstatus relative to the row instead of writing back the figure it read.
//                 The form and the move use the warehouse's oldest stock row, and a move of more than that row holds now is refused without writing anything.
//                 Antal with a decimal comma is moved as written, and an Antal that is not a figure or has more than 3 decimals is refused.
//                 Review: a move of batches that balances at 3 decimals (0,7 + 0,6 for 1,3) is committed, and one that does not balance is rolled back.
//                 An Antal under 1 is moved, and 0 gets a message.

@session_start();
$s_id=session_id();

$css="../css/standard.css";

include("../includes/connect.php");
$modulnr = 9;
$permission_key = 'lager.varer';
include("../includes/online.php");
include("../includes/std_func.php");
# MB-65 read-only (2) may look at the move page, but posting a move is a write
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $rettigheder !== '' && ($rettigheder[9] === '2' || $rettigheder[9] < '1')) {
	error_log('MB-65: stock move refused for user ' . $brugernavn . ' (Items right ' . $rettigheder[9] . ')');
	# MB-62 a refused page offers a way back in the Saldi button look: a left arrow and the Tilbage text,
	# and the top window, so the SPA shell opens instead of leaving the user inside the frame
	print "<div style='text-align:center;margin-top:14px;'><a target='_top' title='Tilbage til varelisten'";
	print " href='../index/main.php#/lager/lister/vareliste.php?inframe=1'";
	print " style='display:inline-block;padding:8px 18px;border:1px solid #18689b;border-radius:5px;background:#1c7cb9;"
		. "color:#fff;text-decoration:none;font:14px Arial,Helvetica,sans-serif;'>&#8592; " . findtekst('30|Tilbage', $sprog_id) . "</a></div>\n";
	exit;
}
# MB-65 a read-only user may look, but every move they could post is refused, so the form is not drawn:
# a field they can only be refused from would leave them guessing why it does nothing
$mb65_readonly = ($rettigheder !== '' && ($rettigheder[9] === '2' || $rettigheder[9] < '1'));
include("../includes/db_query.php");

$input = $_GET['input'] ?? '';
if ($input) list($lager, $vare_id)=explode(":", $input);
else {
	$lager = $_GET['lager'] ?? null;
	$vare_id = $_GET['vare_id'] ?? null;
}
# the move form posts no variant, so the item is moved without one
$variant_id = $_POST['variant_id'] ?? '0';
if (!$variant_id) $variant_id = '0';

# Antal is a whole figure with a decimal comma or point (1,5 and 1.5 are the same) and at most 3 decimals, as the stock columns keep;
# anything else is refused, not cut to the number it starts with or rounded differently on the two warehouses
$antalText = trim((string)($_POST['antal'] ?? ''));
$antalOk = (bool)preg_match('/^[0-9]+([.,][0-9]{1,3})?$/', $antalText);
if (isset($_POST['opdater']) && !$antalOk) {
	alert("Antal skal være et tal med højst 3 decimaler, fx 2 eller 1,5");
} elseif (isset($_POST['opdater']) && (float)str_replace(',', '.', $antalText) <= 0) {
	alert("Skriv det antal, der skal flyttes, fx 2 eller 0,5");
}
# Any Antal above 0 is moved, also one under 1 (0,5), as the stock keeps 3 decimals
if (isset($_POST['opdater']) && $antalOk && (float)str_replace(',', '.', $antalText) > 0) {
	$opdater=$_POST['opdater'];
	# The form's values as numbers, once, so every statement below uses the same figures
	$vare_id = (int)$_POST['vare_id'];
	$lager = (int)$_POST['lager'];
	$antal = (float)str_replace(',', '.', $antalText);
	$max_antal = (float)$_POST['max_antal'];
	$nyt_lager = (int)$_POST['nyt_lager'];
	$variant_id = (int)$variant_id;
	# what the move leaves unbalanced; a move of more than the stock moves nothing and leaves it 0
	$reg = 0;

	transaktion("begin");
	if ($antal<=$max_antal && $antal>0 && $_POST['opdater']) {
		# The item is locked first, as lagerreguler() (includes/std_func.php) and lager/modtagelse.php lock it, so another
		# stock change of this item waits for this move, and the stock rows and batches below are read after it is done
		db_select("select id from varer where id='$vare_id' for update", __FILE__ . " linje " . __LINE__);
		# The form showed the stock of the warehouse's oldest row, which may have changed since the form was drawn:
		# the move is checked against that row as it is now, before anything is written
		$qtxt = "select id, beholdning from lagerstatus where vare_id=$vare_id and lager=$lager and variant_id = '$variant_id' order by id for update";
		$sourceRow = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$max_antal = $sourceRow ? (float)$sourceRow['beholdning'] : 0;
		# The stock row moved to is locked now too: stock rows before batches, the order a sale (linjeopdat()) takes them in
		$qtxt = "select id from lagerstatus where vare_id=$vare_id and lager=$nyt_lager and variant_id = '$variant_id' order by id for update";
		$destRow = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	}
	if ($antal<=$max_antal && $antal>0 && $_POST['opdater']) {
		$x=0;
		$sum=0;
		$nyt_antal=$antal;
		$dd=date("Y-m-d");
		$qtxt="select * from batch_kob where vare_id = '$vare_id' and lager = '$lager' and rest > '0' order by id for update";
		$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ((float)$nyt_antal) {
				$bk_pris[$x]=(float)$r['pris'];
				$bk_rest[$x]=(float)$r['rest'];
				$bk_id[$x]=(int)$r['id'];
				if ($nyt_antal>=$bk_rest[$x]) {
					$qtxt="update batch_kob set  rest = '0' where id='$bk_id[$x]'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt = "insert into batch_salg ";
					$qtxt.= "(salgsdate,fakturadate,batch_kob_id,vare_id,linje_id,ordre_id,pris,antal,lev_nr,lager,variant_id)";
					$qtxt.= " values ";
					$qtxt.= "('$dd','$dd','$bk_id[$x]','$vare_id','0','0','$bk_pris[$x]','$bk_rest[$x]','1','$lager','$variant_id')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$reg-= $bk_rest[$x];
					$sum+= $bk_pris[$x]*$bk_rest[$x];
					# Rounded to the 3 decimals the stock keeps, so 0,7 + 0,6 of 1,3 leaves 0 and not a float residue
					$nyt_antal = round($nyt_antal - $bk_rest[$x], 3);
				} else {
					$ny_rest = round($bk_rest[$x] - $nyt_antal, 3);
					$qtxt="update batch_kob set  rest = '$ny_rest' where id='$bk_id[$x]'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt = "insert into batch_salg ";
					$qtxt.= "(salgsdate,fakturadate,batch_kob_id,vare_id,linje_id,ordre_id,pris,antal,lev_nr,lager,variant_id)";
					$qtxt.= " values ";
					$qtxt.= "('$dd','$dd','$bk_id[$x]','$vare_id','0','0','$bk_pris[$x]','$nyt_antal','1','$lager','$variant_id')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$reg-= $nyt_antal;
					$sum+=$bk_pris[$x]*$nyt_antal;
					$nyt_antal=0;
					$qtxt=NULL;
				}
				$x++;
			}
		}
		$stkpris = $sum/$antal;
		if (!$x) { #20260526
			$qtxt = "select kostpris from varer where id = '$vare_id'";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$stkpris=(float)$r['kostpris'];
			$qtxt = "insert into batch_salg ";
			$qtxt.= "(salgsdate,fakturadate,batch_kob_id,vare_id,linje_id,ordre_id,pris,antal,lev_nr,lager,variant_id)";
			$qtxt.= " values ";
			$qtxt.= "('$dd','$dd','0','$vare_id','0','0','$stkpris','$antal','1','$lager','$variant_id')";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			$reg-= $antal;
			$sum = $antal*$stkpris;
		}
		$nyt_antal=$antal;
		$x=0;
/*
		$bk_id=array();
		$qtxt="select * from batch_kob where vare_id = '$vare_id' and kobsdate is NULL and antal='0' and lager = '$nyt_lager' and rest < '0' order by id";
		while ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			if ($nyt_antal){
				$bk_pris[$x]=$r['pris'];
				$bk_rest[$x]=$r['rest'];
				$bk_id[$x]=$r['id']*1;
				if ($nyt_antal >= $bk_rest[$x]) {
					if ($x+1==count($bk_id)) {
						$bk_antal[$x]=$bk_rest[$x]*-1;
						$qtxt="update batch_kob set kobsdate='$dd',fakturadate='$dd',pris='$stkpris',antal=$bk_antal[$x],rest='0' where id='$bk_id[$x]'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						$nyt_antal-=$bk_antal[$x];
					} else {
						$ny_rest=$nyt_antal+$bk_rest[$x];
						$qtxt="update batch_kob set kobsdate='$dd',fakturadate='$dd',pris='$stkpris',antal=$nyt_antal,rest='$ny_rest' where id='$bk_id[$x]'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						$nyt_antal=0;		
					}
				}
			}
		}
		*/
		if ($nyt_antal) {
			$qtxt="insert into batch_kob (kobsdate,fakturadate,vare_id,linje_id,ordre_id,pris,antal,lager,rest,variant_id)";
			$qtxt.=" values ";
			$qtxt.="('$dd','$dd','$vare_id','0','0','$stkpris','$nyt_antal','$nyt_lager','$nyt_antal','$variant_id')";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
		$reg+= $nyt_antal;
		# The stock is written relative to what the row holds, so a stock change committed after a read here is kept.
		# One row per warehouse (the oldest, the one the form shows) takes the move, so a warehouse with two rows does not get it twice.
		$qtxt = "update lagerstatus set beholdning = coalesce(beholdning,0)-$antal where id=" . (int)$sourceRow['id'];
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		if ($destRow) {
			$qtxt = "update lagerstatus set beholdning = coalesce(beholdning,0)+$antal where id=" . (int)$destRow['id'];
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		} else {
			$qtxt = "insert into lagerstatus (vare_id, beholdning, lager,variant_id) ";
			$qtxt.= "values ('$vare_id', '$antal',$nyt_lager,'$variant_id')";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
	}
	# The batches and the stock keep 3 decimals, so a balanced move is 0 at 3 decimals (0,7 + 0,6 - 1,3 is 2.2e-16 as floats)
	if (round($reg, 3)) {
		transaktion('rollback');
		if (!function_exists('saldi_error_box') || saldi_error_box(__FILE__ . " linje " . __LINE__, "lagerflyt: $reg kunne ikke registreres (vare_id $vare_id, variant $variant_id, lager $lager -> $nyt_lager, antal $antal)", '', false, 'app') === 'nosession') alert("Der er sket en fejl ved flytning mellem lagre - Ring til Danosoft på tlf 4690 2208 for opklaring");
	} elseif ($antal > $max_antal) {
		transaktion('rollback');
		alert("Du kan maks flytte ". dkdecimal($max_antal) ."");
	} else {
		alert("$antalText flyttet fra lager $lager til lager $nyt_lager");
		transaktion('commit');
	}
}
// Warehouse numbers identify stock independently of fiscal-year definitions.
$warehouseNames = array();
$qtxt = "select beskrivelse,kodenr from grupper where art='LG' ";
$qtxt .= "order by case when fiscal_year=" . (int)$regnaar . " then 0 else 1 end, ";
$qtxt .= "coalesce(fiscal_year,0) desc,id desc";
$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$warehouseNumber = (int)$r['kodenr'];
	if ($warehouseNumber > 0 && !array_key_exists($warehouseNumber, $warehouseNames)) {
		$warehouseNames[$warehouseNumber] = $r['beskrivelse'];
	}
}
ksort($warehouseNames, SORT_NUMERIC);

$qtxt="select varenr from varer where id=" . (int)$vare_id;
$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
$varenr=$r['varenr'];
# The oldest row of the warehouse, the one a move takes the stock from; no row is no stock
$qtxt="select beholdning from lagerstatus where vare_id=" . (int)$vare_id . " and lager=" . (int)$lager . " and variant_id = '" . (int)$variant_id . "' order by id";
$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
$max_antal = $r ? $r['beholdning'] : 0;
print "<table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" valign = \"top\" align=\"center\"><tbody>";
print "<tr><td align=center colspan=4><b>Flyt vare $varenr fra lager $lager</td></tr>";
if ($mb65_readonly) {
print "<tr><td align=\"center\"><b>Beh.</td><td>&nbsp;</td><td align=\"center\">".dkdecimal($max_antal,2)."</td></tr>";
} else {
print "<form name=ordre lagerflyt.php method=post>";
print "<tr><td align=\"center\"><b>Beh.</td><td>&nbsp;</td><td align=\"center\"><b>Antal</td><td align=\"center\"><b>Til lager</td></tr>";
print "<tr><td colspan=4><hr></td></tr>";
print "<tr><td align=\"right\">".dkdecimal($max_antal,2)."</td><td></td>";
print "<td align=\"center\"><input type=text size=\"2\" name=\"antal\" style=\"text-align:right\" value=\"0\"></td>";
print "<td align=\"center\"><SELECT NAME=nyt_lager>";
foreach ($warehouseNames as $warehouseNumber => $warehouseName) {
	if ($warehouseNumber != $lager) {
		print "<option value='$warehouseNumber'>$warehouseNumber : " . htmlspecialchars($warehouseName, ENT_QUOTES, 'UTF-8') . "</option>";
	}
}
print "</select></td></tr>";
print "<input type=hidden name='vare_id' value='$vare_id'>";
print "<input type=hidden name='lager' value='$lager'>";
print "<input type=hidden name='max_antal' value='$max_antal'>";
print "<tr><td colspan='4'><hr></td></tr>";
print "<tr><td colspan='4' align='center'><input style=\"width:100px;\" type=\"submit\" value=\"Opdater\" name=\"opdater\">&nbsp;&nbsp;<a href='varer.php'><input  style='width:100px;' type='button' Value='Luk'></a></td></tr>";  #<input type=submit value=\"Luk\" name=\"submit\">
print "</form></tr>";
}
print "</td></tr></tbody></table>";
?>
