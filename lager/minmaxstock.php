<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// -----------lager/minmaxstock.php------------ver 5.1.1-------2026.12.06----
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
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20260729 LOE Initiated some variables to array, and guarded against unset groups and items to avoid warnings and errors.
// 20261022 CL/NTR "Luk" link: build the return query with http_build_query() and print the href quoted and HTML-escaped (XSS via vgrp & co.).
//                 afd is cast to int and vgrp/vnr/vname escaped before they go into SQL; GET reads use ifset().
// 20261206 GEM/LH Extracted min/max reorder calculation into lager/minmaxstockHelper.php.

@session_start();
$s_id=session_id();
$css="../css/standard.css";
 
$title="Beholdningsrapport";
$modulnr=15;

$vk_kost=NULL;

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php"); 
include(__DIR__ . "/minmaxstockHelper.php");

$vGr = array();
$warehouses = array();
$items = array();
$stockRows = array();

$afd = (int)ifset($_GET, 'afd', 0);
$vgrp = ifset($_GET, 'vgrp');
$vnr = ifset($_GET, 'vnr');
$vname = ifset($_GET, 'vname');

$itemId = array();

if ($popup) {
	$returside = "../includes/luk.php";
} else {
	$returside = "rapport.php?" . http_build_query([
		'varenr' => (string)$vnr, 'afd' => (string)$afd, 'varegruppe' => (string)$vgrp, 'varenavn' => (string)$vname,
	]);
}

$lokMinMax=if_isset($_POST,NULL,'lokMinMax');

if ($menu=='T') {
	include_once '../includes/top_header.php';
	include_once '../includes/top_menu.php';
	print "<div id=\"header\"> 
			<div class=\"headerbtnLft\"></div>
			<span class=\"headerTxt\"></span>";     
	print "<div class=\"headerbtnRght\"></div>";       
	print "</div><!-- end of header -->
		<div class=\"maincontentLargeHolder\">\n";
} else {
	print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\" align=\"center\"><tbody>"; #A
	print "<tr><td width=100%>";
	print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"3\" cellpadding=\"0\"><tbody>"; #B
	print "<td width=\"10%\" $top_bund><a href=\"" . htmlspecialchars($returside, ENT_QUOTES) . "\" accesskey=L>Luk</a></td>";
	print "<td width=\"80%\" $top_bund>Varerapport - forside</td>";
	print "<td width=\"10%\" $top_bund><a href='../temp/$db/minmax$bruger_id.csv'>csv</a></td></tr>";
	print "</tbody></table></td></tr>"; #B slut
	print "</tr><tr><td height=\"99%\" \"width=100%\" align=\"center\" valign=\"middle\">";
}
$x=0;
$qtxt = "select kodenr,beskrivelse from grupper where art = 'VG' and box8 = 'on' ";
if ($vgrp) $qtxt.= " and kodenr='" . db_escape_string($vgrp) . "' ";
$qtxt.= "order by kodenr";
$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$vGr[$x]=$r['kodenr'];
	$vGrDescription[$x]=$r['beskrivelse'];
	$x++;
}
$qtxt = "select kodenr,beskrivelse from grupper where art = 'LG' ";
if ($afd) $qtxt.= "and kodenr='$afd' ";
$qtxt.= "order by kodenr";
$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$warehouses[] = array('kodenr' => $r['kodenr'], 'beskrivelse' => $r['beskrivelse']);
}
$qtxt = "select id,varenr,beskrivelse,min_lager,max_lager,gruppe from varer where lukket != 'on' and min_lager > '0' ";
if ($vnr && $vnr != '*') {
	$vnr=db_escape_string(str_replace('*','%',$vnr));
	$qtxt.= "and (varenr like '$vnr' or lower(varenr) like '". strtolower($vnr) ."' ";
	$qtxt.= "or upper(varenr) like '". strtoupper($vnr) ."') ";
}
if ($vname && $vname != '*') {
	$vname=db_escape_string(str_replace('*','%',$vname));
	$qtxt.= "and (beskrivelse like '$vname' or lower(beskrivelse) like '". strtolower($vname) ."' ";
	$qtxt.= "or upper(beskrivelse) like '". strtoupper($vname) ."') ";
}
$qtxt.= "order by gruppe, varenr";
$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	if (in_array($r['gruppe'],$vGr)) {
		$itemId[] = $r['id'];
		$items[] = $r;
	}
}
$qtxt = "select * from lagerstatus ";
if ($afd) $qtxt.= "where lager = '$afd' ";
$qtxt.= "order by vare_id,variant_id,lager";
$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	if (in_array($r['vare_id'],$itemId)) {
		$stockRows[] = $r;
	}
}
$bgc=$bgcolor2;
$fp=fopen("../temp/$db/minmax$bruger_id.csv",'w');
print "<table border=\"0\" cellspacing=\"2\" cellpadding=\"0\" align=\"center\"><tbody>";
print "<tr bgcolor='$bgc'><td>Afd</td><td>Varenr</td><td>Beskrivelse</td><td width='80px'>Beholdning</td>";
print "<td width='80px' align='center'>Min</td><td width='80px' align='center'>Max</td>";
print "<td width='80px' align='center'>Køb</td><tr>";
fwrite($fp,"Afd;Varenr;Beskrivelse;Beholdning;Min;Max;".mb_convert_encoding('Køb', 'ISO-8859-1', 'UTF-8')."\n");
if (empty($vGr) || empty($items)) {
	print "<tr><td colspan='7' align='center'>".findtekst('1685|Item does not belong to any item group - check item and settings!',$sprog_id)."</td></tr>";
} elseif (empty($warehouses)) {
	print "<tr><td colspan='7' align='center'>No stock locations match the selected department!</td></tr>"; //to be translated by Sors at a later time.
} elseif (empty($stockRows)) {
	print "<tr><td colspan='7' align='center'>No stock data found for the selected filters!</td></tr>";
}
foreach (minmaxstock_calculate_rows($vGr, $items, $warehouses, $stockRows, $db) as $row) {
	($bgc == $bgcolor) ? $bgc = $bgcolor2 : $bgc = $bgcolor;
	print "<tr bgcolor='$bgc'>";
	print "<td>{$row['warehouse']}</td><td>{$row['varenr']}</td><td>{$row['beskrivelse']}</td>";
	print "<td align='right'>{$row['stock_dk']}</td><td align='right'>{$row['min_dk']}</td>";
	print "<td align='right'>{$row['max_dk']}</td><td align='right'>{$row['buy_dk']} </td>";
	print "</tr>\n";
	fwrite($fp, $row['csv_line']);
}
fclose ($fp);
print "</tbody></table></td></tr>";
?>
</html>

