<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ----------/lager/labelprint.php----------------ver 5.1.1---2026-12-17 ---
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
// Copyright (c) 2016-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 
// 2014.06.17 Tilføjet pris pr. enhed på etiketter, hvis de er der. PHR - Danosoft. 20140617
// 2014.09.01 Tilføjet opsætning til Cognitive printer - Anvendes hvis det ikke er beskrivelse.
// 2015.09.02 Indsat kontrol for uønsket sql kald.
// 2016.05.05 PHR $salgspris mm blev ikke sat hvis $incl_moms ikke var sat. #20160505
// 2017.01.17 PHR Tilføjet $notes. #20170117
// 2017.06.28 PHR Tilføjet $lokation & $lev_varenr. #20170628
// 2020.04.07 PHR Barcode created if not defined.  #20200407
// 2020.07.02	PHR Added support for more labels.
// 2020-09-15 PHR If mylabel cookie session is written to online
// 2020-11-06 PHR img created if not exist; 20201106
// 2021-02-04 PHR Added brotherTD
// 2021-04-07	PHR Added  '&& $stregkode' as labelprint from creditororder failed with line disabled and and failed with line enabled. 
// 20260819 CL/NTR Mit salg layouts are matched on '$minpris'/'$minbeskrivelse' rather than a bare
//                 'minpris', so a layout using only $minbeskrivelse also counts as mit salg.
// 20260914 CL/NTR Added single=1: asks newlabel.php for one label cell instead of the template's
//                 rows x cols grid. Carried through the layout chooser and Brother qty forms.
// 20261112 LOE SST-967 The Mit Salg session this page prints for keeps its own module gate lifted.
// 20261112 LOE SST-967 Review 19 stopped this page minting the row; withdrawn, see 20261113.
// 20261113 LOE SST-967 The row is minted here again as on master, because Mit Salg deletes its own (MB-157).
// 20261217 CL/MMR SST-1020 $kundenr on an item-card label is the customer in the kommission item number with commissionItemNoAccount(), so a shop code with ø (kbsø110000) gives 10000.
//                 Other item numbers keep the text from position 5, as before.

@session_start();
$s_id=session_id();
$title="Labelprint";
$modulnr=9;
$css="../css/standard.css";
$bg='nix';
$bottom=$diffkto=NULL;
$variant=$variant_type=NULL;
$labelNames = array();

include("../includes/connect.php");
if (isset($_COOKIE['mylabel'])) {
	list($account,$db)=explode("|",$_COOKIE['mylabel']);
	$qtxt = "select * from online where session_id = '$s_id'";
	if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		setcookie("mylabel","$account|$db",time()-60,"/");
		$account=NULL;
	} else {
		# Mit Salg deletes its own session row at the end of every page it renders, before the print window it
		# opens reaches this page, so the row has to be created here as on master. That a client cookie can mint
		# a row the label exception trusts is a known weakness (MB-157), not something this page can decide.
		$qtxt = "insert into online(session_id,brugernavn,db,dbuser,rettigheder,regnskabsaar,logtime,revisor)";
		$qtxt.= " values ";
		$qtxt.= "('$s_id','". db_escape_string($account) ."','". db_escape_string($db) ."','". db_escape_string($squser) ."',";
		$qtxt.= "'0',0,'". date('U') ."','0')";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
}
# SST-967 the Mit Salg label page makes its own session row with rettigheder = '0' (mysale/mylabel.php and
# mysale/mysale.php) and prints through this page. Such a row is refused by every module page under the gate,
# so this page declares itself and includes/online.php decides: it lifts the gate for a session inside a
# tenant whose placeholder rights are '0', whose account is not the internal booking user, and whose account
# has no brugere row - which is what makes it a shop account rather than a user.
$mysale_label_page = true;

include("../includes/online.php");
include("../includes/std_func.php");
include_once(__DIR__ . '/../includes/commissionAccountNo.php');

$id        = (int) if_isset($_GET, 0, ['id']);
$labelId   = if_isset($_GET, null, ['labelId']);
$img       = if_isset($_GET, null, ['src']);
$stregkode = if_isset($_GET, null, ['stregkode']);
$varenr    = if_isset($_GET, null, ['varenr']);
$account   = (int) if_isset($_GET, 0, ['account']);
$condition = if_isset($_GET, null, ['condition']);
$page      = if_isset($_GET, null, ['page']);
$labelName = if_isset($_GET, null, ['labelName']);
$printIds  = if_isset($_GET, null, ['printIds']);
$single    = (int) if_isset($_GET, 0, ['single']); # 1 = render one label cell, not the template's rows x cols grid
$print     = strtolower(if_isset($_GET, null, ['print']));
$qty       = if_isset($_POST, null, ['qty']);
if (!$labelName) $labelName=if_isset($_POST, null, ['labelName']);

if (!$labelName) {
	$x=0;
	$qtxt="select labeltype,labelname,labeltext from labels where account_id=0 order by labelname";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		if ($account) {
			# Only a mit salg layout can show the debitor's own description and price, so those are
			# the only ones worth offering here. Printing without an account takes every layout, as
			# newlabel.php falls back to the item's own description and price.
			$mySaleLabel=(strpos($r['labeltext'],'$minpris') !== false || strpos($r['labeltext'],'$minbeskrivelse') !== false);
			if ($print == $r['labeltype'] && $mySaleLabel) {
				$labelNames[$x]=$r['labelname'];
				$x++;
			}
		} else {
			$labelNames[$x]=$r['labelname'];
			$x++;
		}
	}
	if ($x > 1) {
		$action = "labelprint.php?id=$id&varenr=$varenr&account=$account&condition=$condition&page=$page&printIds=$printIds";
		$action.= "&stregkode=$stregkode&src=$img&labelId=$labelId&single=$single";
		print "<form action='$action' method='POST'>";
		print "<center><br><br>Vælg label layout<br>";
		print "<select name='labelName' onchange='javascript:this.form.submit()'>";
		print "<option></option>";
		for ($x=0;$x<count($labelNames);$x++) print "<option value='$labelNames[$x]'>$labelNames[$x]</option>";
		print "</select></form>";
		if (isset($_COOKIE['mylabel']) && $_COOKIE['mylabel'] && $account && $db) {
			include ('../includes/connect.php');
			$qtxt = "delete from online where session_id='$s_id' and brugernavn='$account' and db='$db'";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
		exit;
	} elseif ($labelNames) $labelName = $labelNames[0];
} elseif ((strtolower(substr($labelName,0,9)) == 'brothertd') && !$qty) {
	$action = "labelprint.php?id=$id&varenr=$varenr&account=$account&condition=$condition&page=$page&printIds=$printIds";
	$action.= "&stregkode=$stregkode&src=$img&labelId=$labelId&single=$single";
	print "<form action='$action' method='POST'>";
	print "<input type='hidden' name='labelName'value='$labelName'>";
	print "<center><br><br>Vælg antal &nbsp;";
	print "<input type=text name='qty' value='1'> &nbsp;";
	print "<input type=submit name='go' value='Udskriv'>";
	for ($x=0;$x<count($labelNames);$x++) print "<option value='$labelNames[$x]'>$labelNames[$x]</option>";
	print "</select></form>";
	if (isset($_COOKIE['mylabel']) && $_COOKIE['mylabel'] && $account && $db) {
		include ('../includes/connect.php');
		$qtxt = "delete from online where session_id='$s_id' and brugernavn='$account' and db='$db'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	exit;
}  

$banned=array('<?','<?php','?>');
$qtxt="select labeltext from labels where labelname='". db_escape_string($labelName) ."' and account_id='0'";
$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
if ($r['labeltext']) $txt=$r['labeltext'];
else {
	$r=db_fetch_array(db_select("select box1 from grupper where art='LABEL'",__FILE__ . " linje " . __LINE__));
	$txt=$r['box1'];
}
(strtolower(substr($labelName,0,9)) == 'brothertd')?$brotherTD=1:$brotherTD=0;
$mylabel=0;
if ($brotherTD) {
	$mylabel=1;
} elseif ($printIds) {
	$mylabel=1;
} elseif (strpos($txt,'$minpris') || strpos($txt,'$minbeskrivelse') || strpos($txt,'$rows')) $mylabel=1; 
if (strpos($txt,'$kundenr')) {
	if (!$account && !$varenr && $id) {
		$r=db_fetch_array(db_select("select varenr from varer where id = '$id'",__FILE__ . " linje " . __LINE__));
		$varenr = $r['varenr'];
		$itemAccount = commissionItemNoAccount($varenr);
		$account = ($itemAccount !== '') ? $itemAccount : substr($varenr,5);
	}
	$txt = str_replace('$kundenr',$account,$txt);
}
for ($x=0;$x<count($banned);$x++) {
	if (strpos($txt,$banned[$x])) {
		print "<BODY onLoad=\"JavaScript:alert('Illegal værdi i labeltekst')\">";
		exit;
	}
}
if (!$stregkode && $varenr) $stregkode = $varenr;
if (!$img && $stregkode) $img=barcode($stregkode); #20210407
$filename="../temp/$db/label".rand(100, 999)."html";
if ($mylabel) include("labelprint_includes/newlabel.php");
else include("labelprint_includes/oldlabel.php");
if ($brotherTD) include("labelprint_includes/BrotherTD.php");
else {
	include ($filename);
	print "<body onLoad=\"javascript:window.print();\">\n";
}
if (isset($_COOKIE['mylabel']) && $_COOKIE['mylabel'] && $account && $db) {
	include ('../includes/connect.php');
	$qtxt = "delete from online where session_id='$s_id' and brugernavn='$account' and db='$db'";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
}
print " <br>\n";
print "<BODY onload=\"javascript:window.close()\">\n";
?>
