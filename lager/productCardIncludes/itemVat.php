<?php 
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- /lager/productCardIncludes/itemVat.php --- ver 5.1.1 --- 2026-12-18 ---
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
// 
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med saldi.dk aps eller anden rettighedshaver til programmet.
// 
// Dette program er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// En dansk oversaettelse af licensen kan laeses her:
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2019-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20230425 PHR Extracting vatType and vatCode for use in query.
// 20261218 CL/ASR Reads the item group, its sales account and the VAT rate of the fiscal year in use ($regnaar).
//                 Without the year, the item group came from the first fiscal year and the account from the newest.
//                 A ledger whose chart of accounts changed between two years showed and saved prices on the card without VAT, while the item list and orders added it.
//                 Only box7 'on' makes a group VAT-free, also when box7 is NULL, and a missing group or rate gives 0 instead of NULL.
//                 Without a row for the year, the account comes from the newest year, not the highest id.

function vatPercent($group) {
	global $regnaar;
	$group = (int)$group;
	$year = (int)$regnaar;
	$qtxt = "select box4,box7 from grupper where art='VG' and kodenr='$group' ";
	$qtxt.= "order by case when fiscal_year='$year' then 0 else 1 end, fiscal_year desc, id desc limit 1";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if (!$r || $r['box7'] == 'on') return 0;
	$accountNo = (int)$r['box4'];
	$qtxt = "select moms from kontoplan where kontonr='$accountNo' ";
	$qtxt.= "order by case when regnskabsaar='$year' then 0 else 1 end, regnskabsaar desc, id desc limit 1";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$vatType = substr($r['moms'] ?? '',0,1).'M';  #20230425
	$vatCode = substr($r['moms'] ?? '',1);
	if (!ctype_alpha($vatType) || !ctype_digit($vatCode)) return 0;
	$qtxt = "select box2 from grupper where art='$vatType' and kodenr='$vatCode' ";
	$qtxt.= "order by case when fiscal_year='$year' then 0 else 1 end, fiscal_year desc, id desc limit 1";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$rate = str_replace(',','.',trim($r['box2'] ?? ''));
	return is_numeric($rate) ? $rate*1 : 0;
}
?>
