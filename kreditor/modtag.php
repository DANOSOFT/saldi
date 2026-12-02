<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- kreditor/modtag.php --- ver 5.1.1 --- 2026.12.02 ---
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
//
// 2013.08.30 Fejl v. "interne shops" (Rotary) de der blev forsøgt kald til ikke eksisterende url.Søn 20130830
// 2013.10.01 Opdat_beholdning blev ikke åbnet v. webshop.
// 20141005 Div i forbindelse med omvendt betalingspligt, samt nogle generelle ændringer således at varereturnering nu bogføres
//	som negativt køb og ikke som salg.
// 20141005 Ændret + til - pga fejl ved netagiv modtagelse på samme lev ordre.
// 20150118 sætter kobsdate hvis ikke sat. Søg kobsdate.
// 20161022 PHR - tilretning iht flere afd pr lager. 20161022
// 20170123 PHR - Diverse i forhold til varianter
// 20181003 PHR - Lille udefinerbar rettelse
// 20221106 PHR - Various changes to fit php8 / MySQLi
// 20231025 PHR Added call to sync_shop_vare and log to stocklog.
// 20240626 PHR Added 'fiscal_year' in queries
// 20250207 PHR Corrected error in 'bogf_konto' as is used wrong account !
// 20260908 CDX/LH Lock creditor orders before receipt validation and batch changes (SST-765).
// 20260914 CL/SZ Block receipt of a batch/expiry-tracked line whose batch_due_date or
//                batch_batch_no is empty, mirroring the existing serial-number check; also
//                escaped batch_due_date and fixed a "0" batch-no being treated as empty in
//                every batch_kob insert/update built from these two fields (MB-36).
// 20260914 CL/SZ Added docstrings to reservation()/returnering() (CodeRabbit, PR #608).
// 20260917 SZ Split the batch-info hard-stop above: batch_due_date is required only when
//             item_has_due_date() is true, batch_no is required when that OR the item's
//             group has box9='on' - box9 governs lot/batch tracking independently of expiry
//             tracking, and item_has_due_date() itself used to query box9 before this PR,
//             so box9-only items already relied on this validation (MB-36).
// 20260917 SZ Guard the box9 lookup above against a missing grupper row (CodeRabbit,
//             PR #608) - degrades to "not tracked" instead of a PHP warning.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261016 CL/MJ SST-876 A webshop that will not take the stock update is now named on screen and in the log instead of passing unnoticed. Havemoebelland received supplier orders for days while DirekteImport.dk and havemoebelland.dk kept the old figures and Saldi reported nothing. The receipt itself is correct either way, so this warns after the commit and never rolls back.
//                Also removed the dead second branch of the four warehouse lookups below.
// 20261022 CL/MJ SST-876 The receipt marks its lines and tells the webshops once, after the goods are committed, rather than syncing inside the line loop.
// 20261028 CDX/MJ SST-876 Preserve receipt price and SKU adapter calls alongside batched stock updates.
// 20261112 CL/MMR SST-1010 The stock log user name is cut to the 10 characters stocklog.username holds, since a longer name stopped the receipt.
//                 The log line is only written when the confirmStockChange setting is on, as on the item card.
//                 The name is taken unescaped from the session's online row and escaped once after cutting, so an apostrophe is stored as typed.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261116 CL/MMR SST-1010 The stock log takes the unescaped name online.php now provides, so no second lookup can fail.
//                 Where that name is missing and the online row cannot be read either, no stock log line is written and the reason is logged.
// 20261118 CL/MMR SST-1033 A receipt of a stock item in a batch-controlled group stays on its own lot.
//                 It no longer covers negative rest on other lots (holes, other purchase orders), which left the lot short and stopped the next delivery.
// 20261202 CL/MMR SST-1033 (review) A hole the batch-controlled receipt no longer fills is still tied to the purchase line, without taking units.
//                 Posting the purchase invoice then prices it and the earlier sale through it, which otherwise kept the estimated cost.
/**
 * Injected by ../includes/online.php, included below (unescaped user name of this session; set since #1033,
 * absent on older code, where the stock log reads the name from the online row instead):
 * @var string|null $brugernavn_raw
 */
@session_start();
$s_id=session_id();

include("../includes/connect.php");
$permission_key = 'kreditor.ordre';
include("../includes/online.php");
include("../includes/std_func.php");

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php\">";
	exit;
}
	
?>
<script language="JavaScript">
<!--
function fejltekst(tekst) {
	alert(tekst);
	window.location.replace("ordre.php?id=<?php echo $id?>");
}
-->
</script>
<?php

$aarstart = '';
$aarslut  = '';
$query = db_select("select box1, box2, box3, box4 from grupper where art='RA' and kodenr='$regnaar'",__FILE__ . " linje " . __LINE__);
if ($row = db_fetch_array($query)) {
	$year=substr(str_replace(" ","",$row['box2']),-2);
	$aarstart=str_replace(" ","",$year.$row['box1']);
	$year=substr(str_replace(" ","",$row['box4']),-2);
	$aarslut=str_replace(" ","",$year.$row['box3']);
}
$r=db_fetch_array(db_select("select box6 from grupper where art = 'DIV' and kodenr = '3'",__FILE__ . " linje " . __LINE__));
$fifo=$r['box6'];

// Serialize receipt eligibility with posting and order saves.
transaktion("begin");
$query = db_select("select * from ordrer where id = '$id' for update",__FILE__ . " linje " . __LINE__);
$row = db_fetch_array($query);
if (!$row) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php\">";
	transaktion("rollback");
	exit;
}
$art=$row['art'];
$kred_ord_id=$row['kred_ord_id'];
$ref=$row['ref'];
if ($row['status']>2) {
	print "<BODY onLoad=\"fejltekst('Hmmm - har du brugt browserens opdater eller tilbageknap???')\">";
	 #	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	transaktion("rollback");
	exit;
} elseif (!$row['levdate']) {
	print "<BODY onLoad=\"fejltekst('Leveringsdato ikke udfyldt')\">";
	 #	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	transaktion("rollback");
	exit;
}
elseif ($row['levdate']<$row['ordredate']) {
	print "<BODY onLoad=\"fejltekst('Leveringsdato er f&oslash;r ordredato')\">";
	 #	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	transaktion("rollback");
	exit;
} else $fejl=0;

$levdate=$row['levdate'];
list ($year, $month, $day) = explode ('-', $row['levdate']);
$year=substr($year,-2);
$ym=$year.$month;
if (empty($aarstart) || empty($aarslut) || ($ym<$aarstart) || ($ym>$aarslut)) {
	print "<BODY onLoad=\"fejltekst('Leveringsdato udenfor regnskabs&aring;r')\">";
	 #	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	transaktion("rollback");
	exit;
}

if ($fejl==0) {
	$x=0;
	$query = db_select("select * from ordrelinjer where ordre_id = '$id'",__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		if (($row['posnr']>0)&&(strlen(trim(($row['varenr'])))>0)) {
			$x++;
			$posnr[$x]=$row['posnr'];
			$linje_id[$x]=$row['id'];
			$kred_linje_id[$x]=$row['kred_linje_id']*1;
			$vare_id[$x]=$row['vare_id'];
			$varenr[$x]=$row['varenr'];
			$vare_id[$x]=$row['vare_id'];
			$leveres[$x]=$row['leveres'];
#			$pris[$x]=$row['pris']-($row['pris']*$row['rabat']/100);
			$serienr[$x]=trim($row['serienr']);
			$variant_id[$x]=$row['variant_id'];
			if (!$variant_id[$x]) $variant_id[$x] = 0;
			$lager[$x]=$row['lager']*1;
			if (!$lager[$x]) $lager[$x]=1;
			$batch_due_date[$x] = $row['batch_due_date'];
			$batch_batch_no[$x] = $row['batch_batch_no'];
		}
	}
	$linjeantal=$x;
	for ($x=1; $x<=$linjeantal; $x++) {
		if (($leveres[$x]>0)&&($serienr[$x])&&($art!='KK')){
			$sn_antal[$x]=0; 
			$query = db_select("select * from serienr where kobslinje_id = '$linje_id[$x]' and batch_kob_id=0",__FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($query)){
				$sn_antal[$x]=$sn_antal[$x]+1000;
				$y=$sn_antal[$x]+$x;
				$sn_id[$y]=$row['id'];
			}
			if ($leveres[$x]>$sn_antal[$x]/1000){
				print "<BODY onLoad=\"fejltekst('Serienumre ikke udfyldt')\">";
				transaktion("rollback");
				exit;
			}
		}
		$dueDateTracked = item_has_due_date($vare_id[$x]);
		$r = db_fetch_array(db_select(
			"select g.box9 from varer v join grupper g on g.kodenr = v.gruppe and g.art = 'VG' and g.fiscal_year = '$regnaar' where v.id = '$vare_id[$x]'",
			__FILE__ . " linje " . __LINE__
		));
		$batchNoTracked = $dueDateTracked || (trim((string) ($r['box9'] ?? '')) == 'on');
		$batchDueDateEmpty = ($batch_due_date[$x] === null || $batch_due_date[$x] === '');
		$batchBatchNoEmpty = ($batch_batch_no[$x] === null || $batch_batch_no[$x] === '');
		if (($leveres[$x]>0)&&($art!='KK')&&(($dueDateTracked&&$batchDueDateEmpty)||($batchNoTracked&&$batchBatchNoEmpty))){
			print "<BODY onLoad=\"fejltekst('Batchoplysninger ikke udfyldt')\">";
			transaktion("rollback");
			exit;
		}
		if (($leveres[$x]<0)&&($serienr[$x])){
			$sn_antal[$x]=0; 
			if ($art=='KK') $query = db_select("select * from serienr where kobslinje_id = -$kred_linje_id[$x] and batch_salg_id<=0",__FILE__ . " linje " . __LINE__);
			else $query = db_select("select * from serienr where salgslinje_id = $linje_id[$x] and batch_salg_id<=0",__FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($query)) {
				$sn_antal[$x]=$sn_antal[$x]+1000;
				$y=$sn_antal[$x]+$x;
				$sn_id[$y]=$row['id'];
			}
			if ($leveres[$x]!=$sn_antal[$x]/-1000) {
				print "<BODY onLoad=\"fejltekst('Serienumre ikke valgt')\">";
				print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
				transaktion("rollback");
				exit;
			}
		}
	}
	$lotOwnReceipt = array();
	$lotsBefore = array();
	# SST-876: collected per item and reported after the commit - a shop that refuses the
	# update must not undo a receipt that is otherwise correct.
	for ($x=1; $x<=$linjeantal; $x++) {
		$sn_start=0;
		$qtxt="select id, gruppe, beholdning from varer where id='$vare_id[$x]'";
		$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$gruppe[$x]=$r['gruppe'];
		$vare_beholdning=$r['beholdning']+$leveres[$x];
		if ($variant_id[$x]) {
			$qtxt="select variant_beholdning from variant_varer where id = '$variant_id[$x]'";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$variant_beholdning=$r['variant_beholdning']+$leveres[$x];
		}
		if (($vare_id[$x])&&($leveres[$x]!=0)) {
			$qtxt = "select * from grupper where art='VG' and kodenr='$gruppe[$x]' and fiscal_year = '$regnaar'";
			$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
			$r = db_fetch_array($q);
			$box1=trim($r['box1']); $box2=trim($r['box2']); $box3=trim($r['box3']); $box4=trim($r['box4']); $box8=trim($r['box8']); $box9=trim($r['box9']);
			$lotOwnReceipt[$x] = ($box8 == 'on' && $box9 == 'on');
			if ($box8!='on') { # Dvs varen er IKKE lagerfoert.
				if (!$box3) {
					print "<BODY onLoad=\"javascript:alert('Varenr $varenr[$x] (Pos nr: $posnr[$x]) er ikke tilnykttet nogen varegruppe, modtagelse afbrudt')\">";
					print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
					transaktion("rollback");
					exit;
				}
				$qtxt = "update ordrelinjer set bogf_konto='$box3' where id='$linje_id[$x]'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
# PHR - Pris fjernet 06.04.08 - Prisen skal ikke saettes ved modtagelse
				$_due = ($batch_due_date[$x] !== null && $batch_due_date[$x] !== '') ? ",'" . db_escape_string($batch_due_date[$x]) . "'" : ",NULL";
				$_bno = ($batch_batch_no[$x] !== null && $batch_batch_no[$x] !== '') ? ",'" . db_escape_string($batch_batch_no[$x]) . "'" : ",NULL";
				db_modify("insert into batch_kob(vare_id,variant_id,linje_id,kobsdate,ordre_id,antal,lager,due_date,batch_no) values ('$vare_id[$x]','$variant_id[$x]','$linje_id[$x]','$levdate','$id','$leveres[$x]','$lager[$x]'$_due$_bno)",__FILE__ . " linje " . __LINE__);
			} else { #hvis varen ER lagerfoert
				db_modify("update varer set beholdning='$vare_beholdning' where id='$vare_id[$x]'",__FILE__ . " linje " . __LINE__);
				if ($variant_id[$x]) db_modify("update variant_varer set variant_beholdning='$variant_beholdning' where id='$variant_id[$x]'",__FILE__ . " linje " . __LINE__);
				 if (!$lager[$x]) { #20161022
					$r=db_fetch_array(db_select("select afd from ansatte where navn = '$ref'",__FILE__ . " linje " . __LINE__));
					if ($afd=$r['afd']) {
						$r=db_fetch_array(db_select("select box1 from grupper where kodenr='$afd' and art = 'AFD'",__FILE__ . " linje " . __LINE__));
						$lager[$x]=$r['box1'];
						if (!$lager[$x]) {
							$r=db_fetch_array(db_select("select kodenr from grupper where box1='$afd' and art='LG'",__FILE__ . " linje " . __LINE__));
							$lager[$x]=$r['kodenr'];
						}
					}
				}
				
				$lager[$x]*=1;
				$qtxt="select * from lagerstatus where vare_id='$vare_id[$x]' and variant_id='$variant_id[$x]'";
				# SST-876: this compared $lager - the whole array - against 1, which php 8 always
				# answers true for, so the second branch never ran. Just as well, since it appended
				# an unterminated SQL string literal. The branch that did run is the correct one
				# and is now the only one; $lager[$x] is cast to a number just above. Three more
				# copies of the same ternary sit in the batch_kob lookups further down.
				$qtxt.=" and lager = '$lager[$x]'";
				$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
				if ($r=db_fetch_array($q)) $qtxt="update lagerstatus set beholdning=$r[beholdning]+$leveres[$x] where id=$r[id]";
				else $qtxt="insert into lagerstatus (vare_id, variant_id, lager, beholdning) values ('$vare_id[$x]', '$variant_id[$x]', '$lager[$x]', '$leveres[$x]')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);	
				if ($box9=='on') {
					if ($leveres[$x]<0) returnering($id,$linje_id[$x],$leveres[$x],$vare_id[$x], $variant_id[$x],$pris[$x],$serienr[$x],$lager[$x],$kred_linje_id[$x],$levdate);#Varereturnering
					else {
						# SST-1033: the line's lots before this receipt; a lot written now cannot have given units to a hole tied earlier.
						$lotsBefore[$x]=array();
						$qLot=db_select("select id from batch_kob where linje_id='$linje_id[$x]' and antal!='0'",__FILE__ . " linje " . __LINE__);
						while ($rLot=db_fetch_array($qLot)) $lotsBefore[$x][]=(int)$rLot['id'];
						reservation($linje_id[$x],$leveres[$x],$vare_id[$x],$serienr[$x],$lager[$x]);
					}
				} else {
					$qtxt = "update ordrelinjer set bogf_konto='$box3' where id='$linje_id[$x]'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
#					if ($fifo) {
#						$rest=$leveres[$x]-($leveres[$x]-$beholdning);
#						if ($rest<0) $rest=0;
#						elseif ($rest>$leveres[$x])$rest=$leveres[$x];	
						$_due = ($batch_due_date[$x] !== null && $batch_due_date[$x] !== '') ? ",'" . db_escape_string($batch_due_date[$x]) . "'" : ",NULL";
						$_bno = ($batch_batch_no[$x] !== null && $batch_batch_no[$x] !== '') ? ",'" . db_escape_string($batch_batch_no[$x]) . "'" : ",NULL";
						db_modify("insert into batch_kob(vare_id,variant_id,linje_id,kobsdate,ordre_id,antal,rest,lager,due_date,batch_no) values ('$vare_id[$x]','$variant_id[$x]','$linje_id[$x]','$levdate','$id','$leveres[$x]','$leveres[$x]','$lager[$x]'$_due$_bno)",__FILE__ . " linje " . __LINE__);
#					} else {
					#Pris fjernet fra nedenstaende 06.04.08 - Prisen skal ikke saettes ved modtagelse
#						db_modify("insert into batch_kob(vare_id, linje_id, kobsdate, ordre_id, antal,rest) values ($vare_id[$x],$linje_id[$x],'$levdate','$id','$leveres[$x]','$leveres[$x]')",__FILE__ . " linje " . __LINE__);
#					}
				}
			}
			db_modify("update ordrelinjer set leveres=0 where id = $linje_id[$x]",__FILE__ . " linje " . __LINE__);
			$qtxt="select id,var_value from settings where var_name = 'confirmStockChange' and var_grp = 'items'";
			if (($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) && $r['var_value']) {
				$qtxt="select ordrenr from ordrer where id = '$id'";
				($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)))?$ordreNr=$r['ordrenr']:$ordreNr=NULL;
				$qtxt = "select ansatte.navn,ansatte.initialer from ansatte,brugere where brugere.id = '$bruger_id' ";
				$qtxt.= "and ansatte.id = brugere.ansat_id";
				if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))){
					$initials = db_escape_string(trim(substr($r['initialer'],0,10)));
				} else {
					$initials = '';
				}
				// $brugernavn is already escaped by online.php, so cut the raw session name (this also covers revisor sessions)
				// and escape it once (stocklog.username is varchar(10)). Without $brugernavn_raw (code before #1033), read the
				// name from this session's online row in the master database, as online.php does.
				$rawUserName = null;
				if (isset($brugernavn_raw)) {
					$rawUserName = (string)$brugernavn_raw;
				} else {
					$qtxt = "select brugernavn from online where session_id = '" . db_escape_string($s_id) . "' order by logtime desc limit 1";
					if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__, true))) {
						$rawUserName = (string)$r['brugernavn'];
					}
				}
				if ($rawUserName === null) {
					// A failed query has already been reported by db_select(); never write a log line without a user
					error_log("modtag.php: no stocklog line for item $vare_id[$x] on purchase order $ordreNr, the session user name could not be read");
				} else {
					$userName = db_escape_string(mb_substr($rawUserName, 0, 10));
					$qtxt = "insert into stocklog (item_id,username,initials,correction,reason,logtime) values ";
					$qtxt.= "('$vare_id[$x]','$userName','$initials','$leveres[$x]','indkøbsordre $ordreNr','".date('U')."')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
			# SST-876: marked, not sent. The receipt sends once when every line is posted, so a
			# receipt of thirteen lines is thirteen sends rather than thirteen times eight calls,
			# and a set several of the lines belong to is sent once.
			shopSyncMark($vare_id[$x],$variant_id[$x],$lager[$x],'all');
/*
			$qtxt = "select box2 from grupper where art = 'DIV' and kodenr = '5'";
echo "$qtxt<br>";
			$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$shopurl=trim($r['box2']);
echo "$shopurl<br>";
			if (strlen($shopurl)>1) { #20131001
				$qtxt="select beholdning,publiceret from varer where id = '$vare_id[$x]'";
				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				if ($r['publiceret']) {
					$shop_beholdning=$r['beholdning'];
					if ($variant_id[$x]) {
						$qtxt="select variant_beholdning from variant_varer where id = '$variant_id[$x]'";
						$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
						$shop_beholdning=$r['variant_beholdning'];
					}
					$qtxt="select shop_id from shop_varer where saldi_id = '$variant_id[$x]'";
					$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					$shop_beholdning=$r['variant_beholdning'];
					$r=db_fetch_array(db_select("select sum(ordrelinjer.antal-ordrelinjer.leveret) as antal from ordrer,ordrelinjer where ordrelinjer.vare_id = '$vare_id[$x]' and ordrelinjer.variant_id = '$variant_id[$x]' and ordrelinjer.ordre_id = ordrer.id and (ordrer.art='DO' or ordrer.art='DK') and (ordrer.status='1' or ordrer.status='2') and ordrer.id!='$id'",__FILE__ . " linje " . __LINE__));
					$shop_beholdning-=$r['antal'];
					$r=db_fetch_array($q=db_select("select shop_id from shop_varer where saldi_id='$vare_id[$x]' and saldi_variant='$variant_id[$x]'",__FILE__ . " linje " . __LINE__));
					$shop_id=$r['shop_id'];
					$url=$shopurl."/opdat_beholdning.php?vare_id=$vare_id[$x]&shop_id=$shop_id&beholdning=$shop_beholdning";
					print "<body onload=\"javascript:window.open('$url','opdat:beholdning');\">";
				}
			}
*/
		}
	}
	for ($x=1; $x<=$linjeantal; $x++) {
		if ($leveres[$x]<0) { #returnering af vare
		$qtxt="select * from batch_kob where ordre_id='$id' and vare_id='$vare_id[$x]' and linje_id='$linje_id[$x]'";
		$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			while ($r=db_fetch_array($q)) { 
				$rest=$r['rest'];	
				if ($rest) {
					$qtxt="select * from batch_kob where ordre_id != '$id' and vare_id = '$vare_id[$x]' and rest > '0' and linje_id != '$linje_id[$x]'";
					# SST-876: $lager is the array, so this was always the branch taken; the other
					# one built invalid SQL. Kept as it behaved, with the dead branch removed.
					$qtxt.=" and lager = '$lager[$x]'";
					$qtxt.=" order by id";
					$q2=db_select($qtxt,__FILE__ . " linje " . __LINE__);
					while ($r2=db_fetch_array($q2)) {
					if ($r2['rest']+$rest>=0){
							$ny_rest=$r['rest']-$rest; #20141014
							$rest=0;
						}	else {
							$ny_rest=0;
							$rest=$rest+$r['rest'];
						}
						($r2['kobsdate'])?$kobsdate=$r2['kobsdate']:$kobsdate=$levdate; #20150118
						$qtxt="update batch_kob set kobsdate='$kobsdate',rest='$ny_rest' where id = '$r2[id]'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						($r['kobsdate'])?$kobsdate=$r['kobsdate']:$kobsdate=$levdate; #20150118
						$qtxt="update batch_kob set kobsdate='$kobsdate',rest='$rest' where id = '$r[id]'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
				}
				if ($rest) {
					$qtxt="select * from batch_kob where ordre_id!='$id' and vare_id='$vare_id[$x]' and rest>'0' and linje_id!='$linje_id[$x]'";
					# SST-876: $lager is the array, so this was always the branch taken; the other
					# one built invalid SQL. Kept as it behaved, with the dead branch removed.
					$qtxt.=" and lager = '$lager[$x]'";
					$qtxt.=" order by id";
					$q2=db_select($qtxt,__FILE__ . " linje " . __LINE__);
					while ($r2=db_fetch_array($q2)) {
						if ($rest) {
						if ($r2['rest']+$rest>=0){
							$ny_rest=$r2['rest']+$rest; #20141014

							$rest=0;
							}	else {
							$ny_rest=0;
							$rest=$rest+$r2['rest'];
						}
						($r2['kobsdate'])?$kobsdate=$r2['kobsdate']:$kobsdate=$levdate; #20150118
						$qtxt="update batch_kob set kobsdate='$kobsdate',rest='$ny_rest' where id = $r2[id]<br>";
#xit;
						db_modify("update batch_kob set kobsdate='$kobsdate',rest='$ny_rest' where id = $r2[id]",__FILE__ . " linje " . __LINE__);
						($r['kobsdate'])?$kobsdate=$r['kobsdate']:$kobsdate=$levdate; #20150118
						$qtxt="update batch_kob set kobsdate='$kobsdate',rest='$rest' where id = $r[id]";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}}
				}
			}
		} 
		# SST-1033: with batch control (box9) the receipt is its own lot with its own batch number and
		# expiry date, and reservation() has already given it the units sold before it arrived. Covering an
		# older lot's negative rest here took units from it that the next delivery then could not find.
		elseif ($leveres[$x]>0 && empty($lotOwnReceipt[$x])) { #Modtagelse af vare
			# finder tidligere modtagelser af samme vare på samme linje i samme ordre.
			$q=db_select("select * from batch_kob where ordre_id='$id' and vare_id='$vare_id[$x]' and linje_id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
			while ($r=db_fetch_array($q)) { 
				$rest=$r['rest'];	
				if ($rest) { #Finder andre linjer i samme ordre med samme vare hvor varen er solgt inden varenodtagelse. 
					$q2=db_select("select * from batch_kob where ordre_id='$id' and vare_id='$vare_id[$x]' and rest<'0' and linje_id!='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
					while ($r2=db_fetch_array($q2)) {
						if ($rest+$r2['rest']>=0){
							$ny_rest=+$rest+$r2['rest'];
							$rest=0;
						}	else {
							$ny_rest=0;
							$rest=$rest+$r2['rest'];
						}
						($r2['kobsdate'])?$kobsdate=$r2['kobsdate']:$kobsdate=$levdate; #20150118
						db_modify("update batch_kob set kobsdate='$kobsdate',rest='$ny_rest' where id = $r2[id]",__FILE__ . " linje " . __LINE__);
						($r['kobsdate'])?$kobsdate=$r['kobsdate']:$kobsdate=$levdate; #20150118
						db_modify("update batch_kob set kobsdate='$kobsdate',rest='$rest' where id = $r[id]",__FILE__ . " linje " . __LINE__);
					}
				}
				if ($rest) {
					$qtxt="select * from batch_kob where antal='0' and ordre_id='0' and vare_id='$vare_id[$x]' and rest<'0' and linje_id!='$linje_id[$x]'";
					# SST-876: $lager is the array, so this was always the branch taken; the other
					# one built invalid SQL. Kept as it behaved, with the dead branch removed.
					$qtxt.=" and lager = '$lager[$x]'";
					$q2=db_select($qtxt,__FILE__ . " linje " . __LINE__);
					while ($r2=db_fetch_array($q2)) {
						if ($rest) {
							if ($r2['rest']+$rest>=0){
								$ny_rest=0;
								$ny_antal=abs($r2['rest']);
								$rest=$r2['rest']+$rest;
								($r2['kobsdate'])?$kobsdate=$r2['kobsdate']:$kobsdate=$levdate; #20150118
								db_modify("update batch_kob set kobsdate='$kobsdate',antal='$ny_antal',ordre_id='$id',linje_id='$linje_id[$x]',rest='$ny_rest' where id = $r2[id]",__FILE__ . " linje " . __LINE__);
								($r['kobsdate'])?$kobsdate=$r['kobsdate']:$kobsdate=$levdate; #20150118
								db_modify("update batch_kob set kobsdate='$kobsdate',antal=antal-$ny_antal,rest='$rest' where id = '$r[id]'",__FILE__ . " linje " . __LINE__);
							}
/*
							else {
								$ny_rest=$rest+$r2['rest'];
								$rest=0;
							}
*/
						}
					}
				}
				if ($rest) {
					$q2=db_select("select * from batch_kob where ordre_id!='0' and ordre_id!='$id' and vare_id='$vare_id[$x]' and rest<'0' and linje_id!='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
					while ($r2=db_fetch_array($q2)) {
						if ($rest) {
							if ($r2['rest']+$rest>=0){
								$ny_rest=0;
								$rest=$r2['rest']+$rest;
							}	else {
								$ny_rest=$rest+$r2['rest'];
								$rest=0;
							}
							($r2['kobsdate'])?$kobsdate=$r2['kobsdate']:$kobsdate=$levdate; #20150118
							db_modify("update batch_kob set kobsdate='$kobsdate',rest='$ny_rest' where id = $r2[id]",__FILE__ . " linje " . __LINE__);
							($r['kobsdate'])?$kobsdate=$r['kobsdate']:$kobsdate=$levdate; #20150118
							db_modify("update batch_kob set kobsdate='$kobsdate',rest='$rest' where id = $r[id]",__FILE__ . " linje " . __LINE__);
						}
					}
				}
			}
		}
		# SST-1033: the batch-controlled receipt keeps its units, but a hole it would have filled (a sale with no
		# lot to take from, at an estimated cost) is still tied to this purchase line. kreditor/bogfor.php then
		# gives it, and the sale through it, the invoice price. Its rest stays negative, so no units move.
		# As in the old branch above, each lot on the line is offered the holes on its own, in id order, and a
		# hole must fit whole in what is left of that lot. The old branch took the units of holes tied at an
		# earlier receipt from the lots the line had then; a tied hole does not say from which, so each of those
		# lots counts them all (this never ties more than the old branch), and a lot written by this receipt
		# counts none. When another line of the order has negative rest, the old step a used up the first lot
		# (also one with rest 0: its rest arrives as the string '0.000', which is true), so that lot ties nothing.
		elseif ($leveres[$x]>0) {
			$qtxt="select coalesce(sum(rest),0) as rest from batch_kob where ordre_id='$id' and vare_id='$vare_id[$x]' and linje_id='$linje_id[$x]' and antal='0' and rest<'0'";
			$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$tied=-(float)$r['rest'];
			$qtxt="select id from batch_kob where ordre_id='$id' and vare_id='$vare_id[$x]' and rest<'0' and antal!='0' and linje_id!='$linje_id[$x]'";
			$stepA=(bool)db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$qtxt="select id,rest from batch_kob where ordre_id='$id' and vare_id='$vare_id[$x]' and linje_id='$linje_id[$x]' and antal!='0' order by id";
			$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			while ($r=db_fetch_array($q)) {
				if ($stepA) {
					$stepA=false;
					continue;
				}
				$rest=(float)$r['rest'];
				if (in_array((int)$r['id'],$lotsBefore[$x] ?? array(),true)) {
					$rest-=$tied;
				}
				if ($rest<=0) {
					continue;
				}
				$qtxt="select id,rest,kobsdate from batch_kob where antal='0' and ordre_id='0' and vare_id='$vare_id[$x]' and rest<'0' and linje_id!='$linje_id[$x]'";
				$qtxt.=" and lager = '$lager[$x]' order by id";
				$q2=db_select($qtxt,__FILE__ . " linje " . __LINE__);
				while ($rest>0 && ($r2=db_fetch_array($q2))) {
					if (round($r2['rest']+$rest,3)>=0) {
						$rest+=$r2['rest'];
						($r2['kobsdate'])?$kobsdate=$r2['kobsdate']:$kobsdate=$levdate;
						db_modify("update batch_kob set kobsdate='$kobsdate',ordre_id='$id',linje_id='$linje_id[$x]' where id = '$r2[id]'",__FILE__ . " linje " . __LINE__);
					}
				}
			}
		}
#*/		
	}
	transaktion("commit");
#xit;
} #endif ($fejl==0);

/**
 * Records a batch-tracked goods receipt for a lagerf&oslash;rt (stock-managed) order line:
 * creates or updates the matching batch_kob row (carrying over the line's expiry
 * date/batch number), reassigns any open reservation onto it, and moves its
 * serial numbers across.
 *
 * @param int    $linje_id  ordrelinjer.id being received
 * @param float  $leveres   Quantity received on this call
 * @param int    $vare_id   Item id
 * @param string $serienr   'on' if the item is serial-number tracked
 * @param int    $lager     Warehouse id
 * @return void
 */
function reservation($linje_id, $leveres, $vare_id, $serienr,$lager) {
	global $id;
	global $levdate;

	$res_sum=0;
	$query = db_select("select antal from reservation where linje_id=$linje_id and batch_salg_id<0",__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {$res_sum=$res_sum+$row['antal'];}
	if ($leveres<$res_sum) {
		print "<BODY onLoad=\"fejltekst('Der er reserveret flere varer end der modtages - foretag proiritering')\">";
		transaktion("rollback");
		exit;
	} 
	$res_sum=0;
	$y=0;
	$query = db_select("select batch_kob_id, antal, batch_salg_id from reservation where linje_id=$linje_id",__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		$batch_kob_id=$row['batch_kob_id'];
		if ($row['batch_salg_id']>0) {
			$y++;
			$res_antal[$y]=$row['antal'];
			$res_sum=$res_sum+$row['antal'];
		}
	}
	$res_linje_antal=$y;
	$rest=$leveres-$res_sum;
	// Get expiry date data from ordrelinjer
	$_ol = db_fetch_array(db_select("select batch_due_date, batch_batch_no from ordrelinjer where id=$linje_id", __FILE__ . " linje " . __LINE__));
	$_due_val = ($_ol && $_ol['batch_due_date'] !== null && $_ol['batch_due_date'] !== '') ? ",'" . db_escape_string($_ol['batch_due_date']) . "'" : ",NULL";
	$_bno_val = ($_ol && $_ol['batch_batch_no'] !== null && $_ol['batch_batch_no'] !== '') ? ",'" . db_escape_string($_ol['batch_batch_no']) . "'" : ",NULL";
	if (!$batch_kob_id) {
		db_modify("insert into batch_kob(linje_id, ordre_id, vare_id, kobsdate, antal, rest, lager, due_date, batch_no) values ($linje_id, $id, $vare_id, '$levdate', $leveres, $rest, $lager $_due_val $_bno_val)",__FILE__ . " linje " . __LINE__);
		$row = db_fetch_array(db_select("select id from batch_kob where linje_id=$linje_id and ordre_id=$id and kobsdate='$levdate' and	antal=$leveres and rest=$rest",__FILE__ . " linje " . __LINE__));
		$batch_kob_id=$row['id'];
	}
	else {
		$_due_set = ($_ol && $_ol['batch_due_date'] !== null && $_ol['batch_due_date'] !== '') ? ",due_date='" . db_escape_string($_ol['batch_due_date']) . "'" : ",due_date=NULL";
		$_bno_set = ($_ol && $_ol['batch_batch_no'] !== null && $_ol['batch_batch_no'] !== '') ? ",batch_no='" . db_escape_string($_ol['batch_batch_no']) . "'" : ",batch_no=NULL";
		db_modify("update batch_kob set kobsdate='$levdate', ordre_id=$id, vare_id=$vare_id, antal=$leveres, rest=$rest $_due_set $_bno_set where id=$batch_kob_id",__FILE__ . " linje " . __LINE__);
	}
	db_modify("delete from reservation where batch_kob_id=$batch_kob_id and linje_id=$linje_id",__FILE__ . " linje " . __LINE__); 
	$query = db_select("select batch_salg_id from reservation where linje_id=$linje_id and batch_salg_id<0",__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		db_modify("update reservation set linje_id=$row[batch_salg_id]*-1, batch_kob_id=$batch_kob_id where batch_salg_id=$row[batch_salg_id]",__FILE__ . " linje " . __LINE__); 
	}
	db_modify("update reservation set batch_salg_id = 0 where batch_kob_id =$batch_kob_id",__FILE__ . " linje " . __LINE__); 

	if ($serienr) {
		db_modify("update serienr set batch_kob_id=$batch_kob_id where kobslinje_id=$linje_id",__FILE__ . " linje " . __LINE__);
	}
}

/**
 * Records a return of previously-received, batch-tracked goods: reduces `rest` on
 * the original batch_kob row(s) for the credited line, reassigns their serial
 * numbers, and inserts a new batch_kob row for the return carrying over the
 * line's expiry date/batch number.
 *
 * @param int    $id            ordrer.id of the credit note
 * @param int    $linje_id      ordrelinjer.id of the credited line
 * @param float  $leveres       Quantity being returned (negative)
 * @param int    $vare_id       Item id
 * @param int    $variant_id    Variant id, or 0
 * @param float  $pris          Unit price
 * @param string $serienr       'on' if the item is serial-number tracked
 * @param int    $lager         Warehouse id
 * @param int    $kred_linje_id Original kreditor order line being credited
 * @param string $levdate       Delivery date
 * @return void
 */
function returnering ($id,$linje_id,$leveres,$vare_id, $variant_id,$pris, $serienr,$lager,$kred_linje_id, $levdate) {
	global $id;
	$rest=$leveres;

	$y=0;   

	if (!$kred_linje_id) {
		print "<BODY onLoad=\"fejltekst('Batch ikke valgt')\">";
		transaktion("rollback");
		exit;
	}
	$query = db_select("select * from batch_kob where linje_id=$kred_linje_id",__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		$batch_kob_id=$row['id'];
		$batch_antal=$row['antal'];
		$batch_rest=$row['rest'];
		$batch_pris=$row['pris'];
		if ($batch_rest+$leveres>=0) {
			db_modify("update batch_kob set rest=$batch_rest+$leveres where id=$batch_kob_id",__FILE__ . " linje " . __LINE__);
			$rest=$rest-$batch_rest;
			if ($serienr) {
				db_modify("update serienr set batch_kob_id=-$batch_kob_id where batch_kob_id=$batch_kob_id and kobslinje_id=-$kred_linje_id",__FILE__ . " linje " . __LINE__);
			}
		}
	}
	// Get expiry date data from ordrelinjer for returnering
	$_ol = db_fetch_array(db_select("select batch_due_date, batch_batch_no from ordrelinjer where id=$linje_id", __FILE__ . " linje " . __LINE__));
	$_due_val = ($_ol && $_ol['batch_due_date'] !== null && $_ol['batch_due_date'] !== '') ? ",'" . db_escape_string($_ol['batch_due_date']) . "'" : ",NULL";
	$_bno_val = ($_ol && $_ol['batch_batch_no'] !== null && $_ol['batch_batch_no'] !== '') ? ",'" . db_escape_string($_ol['batch_batch_no']) . "'" : ",NULL";
	db_modify("insert into batch_kob(linje_id, ordre_id, vare_id, variant_id, kobsdate,antal,rest,lager,due_date,batch_no) values ('$linje_id', '$id', '$vare_id', '$variant_id','$levdate', '$leveres','0',$lager $_due_val $_bno_val)",__FILE__ . " linje " . __LINE__);
}


# SST-876: the goods are received and committed by now, so this is where the webshops are
# told, and where a shop that did not take the new figure is reported - the user knows to
# look rather than assuming the shop is in step. Anything that could not be delivered stays
# on the queue for the next request.
$shopSync = shopSyncFlush();
if (shopSyncFailed($shopSync)) {
	$shopSyncItems = implode(', ', shopSyncFailedItems());
	error_log("saldi: shop stock sync failed on receipt of order $id for: $shopSyncItems");
	shopSyncAlertFailedItems($sprog_id, 'fejltekst');
}
#	print "<a href=ordre.php?id=$id accesskey=L>Luk</a>";
print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";

?>
</tbody></table>
</td></tr>
</tbody></table>
</body></html>