<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ----------/lager//labelprint_includes/newlabel.php--ver 5.1.1---2026-12-17	---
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
// Copyright (c) 2020-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 
// 20200702 PHR Added support for more labels.
// 20200812 PHR Changed _b to kb and _n to kn 
// 20200812 PHR Added ' and hidden is 'FALSE' 
// 20201205 PHR timestamp written to lastprint when printed
// 20240123 PHR Added $firstprint & $lastprint.
// 20260819 CL/NTR $minbeskrivelse/$minpris fall back to the item's own description and price when
//                 no mit salg rows were read, so a print without an account is not left blank.
// 20260824 CL/NTR Track mit salg rows per cell in $hasMyLabelRow instead of one flag per print, and
//                 reset the cell arrays per label, so each cell falls back individually and no data
//                 leaks from the previous label on the sheet.
// 20260826 CL/SZ  Printing a specific label (a plain item-card print, or one entry of a printIds
//                 batch) now renders exactly one cell instead of the template's full rows x cols
//                 sheet grid - only a real full-sheet ($page, no specific id) print still uses the
//                 whole grid. Fixes a single-label print producing an extra, effectively blank
//                 second label (MB-16).
// 20260907 CL/LH  The sheet gate no longer requires $account/$condition: an account-less
//                 $page print (any template with $rows) fills the grid again from the item's
//                 own description/price; the mylabel sheet query stays inside
//                 if ($account && $condition) where MB-16 needs it.
// 20260914 CL/NTR The one-cell gate is a specific label ($labels[$l]) or single=1, no longer
//                 $page: only the mit salg sheet print ever sends page, so gating on it made
//                 every item-card/order-line print one cell instead of the template's grid.
// 20260914 CDX/LH Port ssl3 blank description and price fields for unused commission cells.
// 20260914 LOE SST-790: a zero price is left blank on the label ($pris and $minpris),
//                 the mylabel price is tested on its raw value, not the formatted "0,00".
// 20260916 LOE SST-790: $dkkpris is blanked on a zero price too (review follow-up).
// 20261009 CL/NTR $enhedspris/$enhed branch reads $r['salgspris'] instead of the non-existent
//                 $r['pris'] (varer has no pris column), matching the sibling else branch.
// 20261217 CL/MMR SST-1020 The account taken from a kommission item number or barcode is all digits after the 3-character shop code (commissionItemNoAccount()), not 4, so kbsil10000 gives 10000.

include_once(__DIR__ . '/../../includes/commissionAccountNo.php');

$line=explode("\n",$txt);
$top=$txt='';
$cols=$rows=1;
$txtlen=100;
$endbottom=$endtop=0;
$createdate=$ip=$ipLine=NULL;
$barcode=$description=$price=$rawprice=$createdate=$firstprint=$lastprint=$hasMyLabelRow=array();
for ($x=0;$x<count($line);$x++) {
	if (substr($line[$x],0,3)=='$ip') {
		list($tmp,$ip)=explode("=",$line[$x]);
		$ipLine=$line[$x];
	} 
	if (substr($line[$x],0,5)=='$cols') {
		list($tmp,$cols)=explode("=",$line[$x]);
		$cols=(int)$cols;
	} elseif (substr($line[$x],0,5)=='$rows') {
		list($tmp,$rows)=explode("=",$line[$x]);
		$rows=(int)$rows;
	} elseif (substr($line[$x],0,7)=='$txtlen') {
		list($tmp,$txtlen)=explode("=",$line[$x]);
		$txtlen=(int)$txtlen;
	} elseif (trim($line[$x])=='<top>') {
		$top = $line[$x];
	} elseif ($top && $endtop==0) {
		$top.= $line[$x];
		if (trim($line[$x])=='</top>') $endtop=1;
	} elseif (trim($line[$x])=='<bottom>') {
		$bottom = $line[$x];
	} elseif ($bottom && $endbottom==0) {
		$bottom.= $line[$x];
		if (trim($line[$x])=='</bottom>') $bottom=1;
	} elseif (trim($line[$x])) {
		$txt.= $line[$x];
	}
}
if ($ipLine) $txt = str_replace($ipLine.'\n','',$txt);
if ($qty) {
	$qty = substr($qty,0,3);
	$qty*=1;
	if (!$qty) $qty=1;
	while (strlen($qty) < 3) $qty = '0'.$qty;
	$txt = str_replace('$qty',$qty,$txt);
}
if ($printIds) {
	$labels=explode(',',$printIds);
} else $labels[0]=$labelId;

if (($varenr || $stregkode) && (!$account || !$condition)) {
	$itemNo = $varenr ? $varenr : $stregkode;
	$itemAccount = commissionItemNoAccount($itemNo);
	if ($itemAccount !== '') {
		$condition = substr($itemNo,1,1);
		$account = $itemAccount;
	}
}
$fp=fopen($filename,'w');
fwrite ($fp, $top);
for ($l=0;$l<count($labels);$l++) {
	// $rows/$cols describe the physical sheet layout and a print fills the whole grid
	// unless it asks for one cell. The mit salg sheet print fills it with ONE mylabel
	// row per (row,col) - the $page branch below; any other print (item card, order
	// line, ...) fills every cell from the item's own data. Printing a specific label
	// ($labels[$l] set - one mit salg cell, or one entry of a printIds batch) or
	// passing single=1 renders exactly one cell, otherwise every other cell in the
	// grid renders with fallback/blank data nobody asked for (MB-16: a single-label
	// print produced a second, effectively blank label). 20260826 CL/SZ, 20260914 CL/NTR.
	$sheetPrint = (!$labels[$l] && !$single && $rows > 0 && $cols > 0);
	$cellRows = $sheetPrint ? $rows : 1;
	$cellCols = $sheetPrint ? $cols : 1;
	for ($a=1;$a<=$cellRows;$a++) {
		for ($b=1;$b<=$cellCols;$b++) {
			$barcode[$a][$b]=NULL;
			$description[$a][$b]=NULL;
			$price[$a][$b]=NULL;
			$rawprice[$a][$b]=NULL;
			$hasMyLabelRow[$a][$b]=false;
		}
	}
	if ($account && $condition) {
		$qtxt =" select id from adresser where kontonr = '$account' and art='D'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$accountId=$r['id'];
		if ($id) $qtxt =" select id,varenr from varer where id='$id'";
		else {
			$qtxt =" select id,varenr from varer where varenr like lower('";
			($condition=='new')?$qtxt.= "kn___$account":$qtxt.= "kb___$account";
			$qtxt.="')";
		}
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$id=$r['id'];
		$varenr=$r['varenr'];
		$qtxt=NULL;
		if ($labels[$l]) {
			$qtxt = "select * from mylabel ";
			$qtxt.= "where account_id = '$accountId' and id='$labels[$l]' and hidden = FALSE";
		} elseif ($page) {
			$qtxt = "select * from mylabel ";
			$qtxt.= "where account_id = '$accountId' and page='$page' and condition='$condition' and hidden = FALSE order by row,col";
		}
		if ($qtxt) {
			$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			while ($r=db_fetch_array($q)) {
				if ($labels[$l]) {
					$row=$col=1;
				} else {
					$row=$r['row'];
					$col=$r['col'];
				}
				$hasMyLabelRow[$row][$col]=true;
				$barcode[$row][$col]=$r['barcode'];
				$createdate[$row][$col]=date('dmy',$r['created']);
				$description[$row][$col]=$r['description'];
				if ($r['firstprint']) $firstprint[$row][$col]=date("dmy",$r['firstprint']);
				else $firstprint[$row][$col] = NULL;
				if ($r['lastprint']) $lastprint[$row][$col]=date("dmy",$r['lastprint']);
				else $lastprint[$row][$col] = NULL;
				$price[$row][$col]=$r['price'];
				$rawprice[$row][$col]=$r['price'];
				if ($price[$row][$col]) {
					$price[$row][$col]=dkdecimal($price[$row][$col]);
					$qtxt="update mylabel set lastprint='". date('U') ."' where id = '$r[id]'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
		}
	}
	$r=db_fetch_array(db_select("select * from varer where id='$id'",__FILE__ . " linje " . __LINE__));
	$momsfri='on';
	$salgspris=$r['salgspris']; #20160505
	$gruppe=$r['gruppe'];
#$salgspris2=$r['salgspris2'];
	$special_price=$r['special_price'];
	$qtxt="select var_value from settings where var_name = 'vatOnItemCard' and var_grp = 'items'";
	$r2 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$vatOnItemCard=$r2['var_value'];
	$qtxt="select box4,box7 from grupper where art='VG' and kodenr='$gruppe' and box7!='on'";
	if ($vatOnItemCard && $r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {	
		$konto = $r2['box4'];
		$qtxt="select moms from kontoplan where kontonr='$r2[box4]' order by id desc limit 1";
		$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$momskode=str_replace("S","",$r2['moms']);
		if (ctype_digit($momskode)) {
			$qtxt="select box2 from grupper where art='SM' and kodenr = '$momskode'";
			$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		} else {
			$r2=false;
		}
		$incl_moms= $r2 ? floatval($r2['box2']) : 25; // $r2 can be false if not found, default to 25% VAT
		$salgspris*=(100+$incl_moms)/(100);
		$special_price*=(100+$incl_moms)/(100);
		
	}
	if (!$img && !$brotherTD) { #20200407
		if ($stregkode) $img=barcode($stregkode);
		elseif ($varenr) $img=barcode($varenr);
	}
	if (!$brotherTD) fwrite ($fp, "<div id=\"main\">\n");
	for ($a=1;$a<=$cellRows;$a++) {
		for ($b=1;$b<=$cellCols;$b++) {
			$labelTxt=$txt;
			# SST-790: a zero price leaves the label field empty instead of printing "0,00"/"0,-".
			# Tested on the raw value: the formatted "0,00" is not == 0 under PHP 8.
			if (is_numeric($salgspris) && $salgspris == 0) {
				$vispris="";
				$dkkpris="";
			} else {
				$vispris=dkdecimal($salgspris,2);
				$dkkpris=str_replace(',00',',-',dkdecimal($salgspris,2));
			}
			# Uden mit salg data - et print uden konto - ville labelen komme ud tom, så
			# $minbeskrivelse/$minpris falder tilbage til varens egen beskrivelse og pris.
			// Unused commission cells stay blank for handwritten descriptions and prices.
			if (!$hasMyLabelRow[$a][$b] && $account && $condition) {
				$minbeskrivelse = '';
				$minpris = '';
			} elseif ($hasMyLabelRow[$a][$b]) {
				$minbeskrivelse=$description[$a][$b];
				if ($rawprice[$a][$b] === NULL || $rawprice[$a][$b] === '' || (is_numeric($rawprice[$a][$b]) && $rawprice[$a][$b] == 0)) {
					$minpris = "";
				} else {
					$minpris=$price[$a][$b];
				}
			} else {
				$minbeskrivelse=$r['beskrivelse'];
				$minpris=$vispris;
			}
			$labelTxt=str_replace('$minbeskrivelse',$minbeskrivelse,$labelTxt);
			$labelTxt=str_replace('$beskrivelse',$r['beskrivelse'],$labelTxt);
			$labelTxt=str_replace('$minpris',$minpris,$labelTxt);
			$labelTxt=str_replace('$varenr',$r['varenr'],$labelTxt);
			$labelTxt=str_replace('$trademark',$r['trademark'],$labelTxt);
			$labelTxt=str_replace('$barcode',$barcode[$a][$b],$labelTxt);
			$labelTxt=str_replace('$urlbarcode',urlencode($barcode[$a][$b]),$labelTxt);
			$labelTxt=str_replace('$createdate',if_isset($createdate, null, [$a, $b]),$labelTxt);
			$labelTxt=str_replace('$firstprint',if_isset($firstprint, null, [$a, $b]),$labelTxt);
			$labelTxt=str_replace('$lastprint',if_isset($lastprint, null, [$a, $b]),$labelTxt);
			if ($brotherTD) $labelTxt=str_replace('$stregkode',$barcode[$a][$b],$labelTxt);
			elseif ($barcode[$a][$b]) {
				$labelTxt=str_replace('$stregkode',$barcode[$a][$b],$labelTxt);
			} else {
				if ($r['stregkode']) $labelTxt=str_replace('$stregkode',$r['stregkode'],$labelTxt);
				else $labelTxt=str_replace('$stregkode',$r['varenr'],$labelTxt);
			}
			if (strpos($labelTxt,'$enhedspris/$enhed')) {
				if ($r['enhed'] && $r['indhold']) {
					$labelTxt=str_replace('$enhedspris',dkdecimal(($r['salgspris']/$r['indhold']),2),$labelTxt);
					$labelTxt=str_replace('$enhed',$r['enhed'],$labelTxt);
				} else {
					$labelTxt=str_replace('($enhedspris/$enhed)','',$labelTxt);
					$labelTxt=str_replace('$enhedspris/$enhed','',$labelTxt);
				}
			} else {
				if ($r['salgspris'] && $r['indhold']!=0) {
					$labelTxt=str_replace('$enhedspris',dkdecimal(($r['salgspris']/$r['indhold']),2),$labelTxt);
				} elseif ($r['salgspris']) $labelTxt=str_replace('$enhedspris',dkdecimal(($r['salgspris']),2),$labelTxt);
				$labelTxt=str_replace('$enhed',$r['enhed'],$labelTxt);
			}
			if (strpos($labelTxt,'$lev_varenr[')) { #20170628
				$x=1;
				$qtxt="select * from vare_lev where vare_id='$id' order by posnr";
				$q2=db_select($qtxt,__FILE__ . " linje " . __LINE__);
				while($r2=db_fetch_array($q2)) {
					$labelTxt=str_replace('$lev_varenr['.$x.']',$r2['lev_varenr'],$labelTxt);
					$x++;
				}
			}
			if (strpos($labelTxt,'$variant')) { #20170628
				$qtxt="select variant_id,variant_type from variant_varer where variant_stregkode='$stregkode'";
				$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$variant_id=$r2['variant_id'];
				if ($variant_id) {
					$variant_type_id=explode(chr(9),$r2['variant_type']);
					$qtxt="select beskrivelse from varianter where id='$variant_id'";
					$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					$variant=$r2['beskrivelse'];
					$qtxt="select beskrivelse from variant_typer where id='$variant_type_id[0]'";
					$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					$variant_type=$r2['beskrivelse'];
				} else $variant=$variant_type=NULL;
			}  
			$labelTxt=str_replace('$variant',$variant." ".$variant_type,$labelTxt);
			$labelTxt=str_replace('$kostpris',$r['kostpris'],$labelTxt);
			if ($barcode[$a][$b]) {
					$myImg=barcode($barcode[$a][$b]);
					$labelTxt=str_replace('$img',$myImg,$labelTxt);
			} else $labelTxt=str_replace('$img',$img,$labelTxt);
			if ($price[$a][$b]) $labelTxt=str_replace('$beskrivelse',$price[$a][$b],$labelTxt);
			$labelTxt=str_replace('$pris',$vispris,$labelTxt);
			$labelTxt=str_replace('$dkkpris',$dkkpris,$labelTxt);
			$labelTxt=str_replace('$enhed',$r['enhed'],$labelTxt);
			$labelTxt=str_replace('$location','$lokation',$labelTxt); #20170628
			if (strpos($labelTxt,'$lokation')) { #20170628
				$qtxt="select lok1 from lagerstatus where vare_id=$id and lager=1";
				$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$labelTxt=str_replace('$lokation',$r2['lok1'],$labelTxt); #20180323
			}
			$labelTxt=str_replace('$varemrk',$r['trademark'],$labelTxt);
			$labelTxt=str_replace('$indhold',$r['indhold'],$labelTxt);
			$labelTxt=str_replace('$notes',$r['notes'],$labelTxt);
			$labelTxt=str_replace('$special_pris',$special_price,$labelTxt);
			$labelTxt=str_replace('$special_fra_dato',dkdato($r['special_from_date']),$labelTxt);
			$labelTxt=str_replace('$special_til_dato',dkdato($r['special_to_date']),$labelTxt);
			$labelTxt=str_replace('$special_fra_tid',substr($r['special_from_time'],0,5),$labelTxt);
			$labelTxt=str_replace('$special_til_tid',substr($r['special_to_time'],0,5),$labelTxt);
			fwrite($fp,$labelTxt);
		} 
		if ($brotherTD) fwrite ($fp,"\n");
		else fwrite ($fp,"<br>");
	}	
	if (!$brotherTD) fwrite ($fp, "</div>\n");
}
fclose($fp);
?>
