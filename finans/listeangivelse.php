<?php
//                         ___   _   _   __  _
//                        / __| / \ | | |  \| |
//                        \__ \/ _ \| |_| | | |
//                        |___/_/ \_|___|__/|_|
//
// --- finans/listeangivelse.php --- ver 5.1.1 --- 2026-12-03 ---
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
// Copyright (c) 2010-2026 Danosoft ApS
// ----------------------------------------------------------------------------
// 
// 20130210 Break ændret til break 
// 20140729 CA  - Listeanvisning ændres fra kvartal til måned - ca. Søg 20140729
// 20160602 PHR	- Tilføjet hhv "$euvarekonto &&" & "$euydelseskonto &&" da der blev lavet lister på varelinjer uden kontonr.  
// 20160824 PHR	- Hack til at vise lister hvis $euvarekonto mm ikke er udfyldt. #20160824
// 20171130 PHR - varer.varenr ændret til varer.vare_id så varer der har ændret varenr også kommer med. Søg 20171130
// 20260303 PHR - PHP8
// 20260522 PHR - Fiscal year
// 20260604 CL/PHR reads baseCountry from settings, passes to cvrnr_land/cvrnr_omr
// 20261113 CL/ASR Goods or services is decided by eu_sales_list_kind() (includes/euSalesListKind.php), not by MR box3/box4.
//                 Those are the box A purchase accounts, so EU service sales were listed as goods.
//                 The EU sales account the line was posted to decides (MR box6 services, box5 goods), then the item group's Varer/ydelser setting, then box4 as before.
//                 The MR row is the one of the fiscal year (as the VAT report reads it), not the last row of any year.
//                 The period's month and year are cast to whole numbers, and record 2 carries the period's last day again ($kvartal_slutdato was left undefined when the list went from quarters to months in 2014, so the field was empty).
//                 Bulgaria and Croatia count as EU countries (cvrnr_omr() in includes/std_func.php).
// 20261203 CL/MMR SST-1071 The file's customer lines (field 3) and «Periode (1)» get the month's end date.
//                 They still used $kvartal_slutdato and $kvartal_slutdato_yymmdd from the quarterly version (20140729), so both were empty.
//                 $linjebg and $listehtml start empty before the debtor loop.
//                 The month is read as a number and written with two digits once, so «02.2028» no longer becomes «002».
//                 A period that is not month.year (one or two digits, then a four-digit year not starting with 0) shows «Ugyldig periode» before the debtor and invoice queries and before any file.
//                 The seller's second address line is shown when addr2 is filled in; it tested an undefined $addr2, so the line never showed.
//                 The seller's address is escaped as text (<, > and & show as characters; stored entities are kept).
//                 Provenance docblocks for $charset and $db_encode, which the address escaping reads.

/**
 * Injected by ../includes/online.php, included below (set only when $header is not 'nix'):
 * @var string $charset
 */
/**
 * Injected by ../includes/connect.php, included below (written there by index/install.php):
 * @var string $db_encode
 */

@session_start();
$s_id=session_id();
$title="Listeangivelse";
$modulnr=4;
$css="../css/standard.css";

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
include_once(__DIR__ . "/../includes/euSalesListKind.php");


$listefilnavn = "../temp/listeangivelse_".trim($db)."_".date('ymdH').".csv";

include("../includes/topline_settings.php");

$debughtml="<!-- DEBUG INFO - start -->\n<div style='background: yellow'>\n";

$bodyhtml="";

$bottomhtml ="</div>\n";
$bottomhtml.="</div>\n";
$bottomhtml.="\n</body>\n</html>";

$md[1]="januar"; $md[2]="februar"; $md[3]="marts"; $md[4]="april"; $md[5]="maj"; $md[6]="juni"; $md[7]="juli"; $md[8]="august"; $md[9]="september"; $md[10]="oktober"; $md[11]="november"; $md[12]="december";

if ($popup) {
	$returside="../includes/luk.php";
} else {
	$returside="rapport.php";
}

$query=db_select("select cvrnr, firmanavn, addr1, addr2, postnr, bynavn from adresser where art = 'S'",__FILE__ . " linje " . __LINE__);
// The seller's address is shown as text: an address may hold <, > or &. Entities already stored (e.g. &oslash;) are kept
$adrCharset = !empty($charset) ? $charset : ((isset($db_encode) && $db_encode != "UTF8") ? "ISO-8859-1" : "UTF-8");
$adrTekst = function ($v) use ($adrCharset) {
	return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, $adrCharset, false);
};
while ($row=db_fetch_array($query)) {
	$egetcvrnr=preg_replace('/\D/', '', $row['cvrnr']);
	$adrhtml = $adrTekst($row['firmanavn'])."<br />\n";
	$adrhtml.= $adrTekst($row['addr1'])."<br />\n";
	if (trim((string)$row['addr2']) !== '') $adrhtml.= $adrTekst($row['addr2'])."<br />\n";
	$adrhtml.= $adrTekst($row['postnr']." ".$row['bynavn']);
}

// The EU sales accounts of Indstillinger > Moms (MR box5/box6, and box4 as the list read it before) for the fiscal year.
$euAccounts = eu_sales_accounts((int) $regnaar);
$debughtml.="<p>[".$euAccounts['goods']."|".$euAccounts['services']."|".$euAccounts['legacy_services']."]</p>\n";

if ($_POST){ # 20140729 Start afsnit 1
        $listeperiode=isset($_POST['listeperiode'])? $_POST['listeperiode']:NULL;
} elseif ($_GET) {
        $listeperiode=isset($_GET['listeperiode'])? $_GET['listeperiode']:NULL;
} else {
	# $bodyhtml.=vis_alle_kvartaler();
	$bodyhtml.="\n<h1>Ingen perioder valgt</h1>\n<p>Klik p&aring; linket Tilbage og v&aelig;lg en periode.</p>\n\n";
	$tophtml = listetopmenu("Listeangivelse");
	print $tophtml.$bodyhtml.$bottomhtml;
	exit;
}

// A period is month.year: one or two digits for the month (13-24 roll into the next year) and four for the year, not starting with 0 (no rollover past 9999)
$periode_ok = is_string($listeperiode) && preg_match('/^(\d{1,2})\.([1-9]\d{3})\z/', $listeperiode, $periode_del) && (int)$periode_del[1] >= 1 && (int)$periode_del[1] <= 24 && !((int)$periode_del[1] > 12 && (int)$periode_del[2] === 9999);
if (!$periode_ok) {
	$bodyhtml.="\n<h1>Ugyldig periode</h1>\n<p>Perioden skal skrives som m&aring;ned.&aring;r, fx 12.2026. Klik p&aring; linket Tilbage og v&aelig;lg en periode.</p>\n\n";
	$tophtml = listetopmenu("Listeangivelse");
	print $tophtml.$bodyhtml.$bottomhtml;
	exit;
}
$liste_md = (int)$periode_del[1];
$liste_aar = (int)$periode_del[2];

if ( $liste_md > 12 ) {
	$liste_md=$liste_md-12;
	$liste_aar++;
}
$liste_md = sprintf('%02d', $liste_md);
$liste_startdato=$liste_aar."-".$liste_md."-01";
$liste_slutdato=$liste_aar."-".$liste_md."-".sidste_dag_i_maaned($liste_aar, $liste_md);
$liste_slutdato_yymmdd=substr($liste_aar,2,2).$liste_md.sidste_dag_i_maaned($liste_aar, $liste_md); # 20140729 slut afsnit 1

#$query=db_select("select * from grupper where art = 'RA' order by box2 desc",__FILE__ . " linje " . __LINE__);
#$x=0;
#while ($row = db_fetch_array($query)) {
#}
#$regnaar[0]=

$datafil = "0,".$egetcvrnr.",LISTE,,,,,,";

$eu_debitorgrp[0] = 2;
$totalsumdkk=0;
$antal_poster=0;
$linjebg='';
$listehtml='';
$r_bc = db_fetch_array(db_select("select var_value from settings where var_name='baseCountry' limit 1",__FILE__ . " linje " . __LINE__));
$baseCountry = $r_bc['var_value'] ?: 'dk';

$query=db_select("select id, cvrnr from adresser where art = 'D'",__FILE__ . " linje " . __LINE__);
while ($row = db_fetch_array($query)) {
	$varesumdkk=0;
	$ydelsessumdkk=0;
	$fakturaer=0;
	$debitorcvrnr=$row['cvrnr'];
	if ( cvrnr_omr(cvrnr_land($debitorcvrnr, $baseCountry), $baseCountry) == "EU" ) { 
		echo "<!-- <p>Hvis i EU </p> -->\n" ;
	} else { 
		continue;
	}
	$debughtml.="<p>Debitor: ".$row['id']."</p>\n";
	$debughtml.= "\n<table>\n";
	$debughtml.= "<tr><th>Dato</th><th>Cvrnr.</th><th>Bel&oslash;b</th><th>Valuta</th></tr>\n";
	$q=db_select("select id, fakturadate, kontonr,firmanavn, sum, cvrnr, valuta, valutakurs from ordrer where konto_id = '$row[id]' and fakturadate >= '$liste_startdato' and fakturadate <= '$liste_slutdato' and status = '4' order by cvrnr",__FILE__ . " linje " . __LINE__); # 20140729 afsnit 2
	while ($r = db_fetch_array($q)) {
		$fakturaer++;
		if ( $r['cvrnr'] ) { 
			$modtagercvrnr=$r['cvrnr'];
		} else {
			$modtagercvrnr=$debitorcvrnr;
		}
		$modtagerfirma=$r['firmanavn'];
		$modtagerlandekode = strtoupper(substr($modtagercvrnr, 0, 2));
		$modtagercvrnr = strtoupper(substr($modtagercvrnr, 2));
		$qtxt="select ordrelinjer.pris as pris, ordrelinjer.antal as antal, ordrelinjer.rabat as rabat, grupper.box12 as konto, grupper.box5 as varetype from "; #20171130
		$qtxt.="ordrelinjer, varer, grupper where ordrelinjer.ordre_id = '" . (int) $r['id'] . "' and ordrelinjer.vare_id=varer.id ";
		$qtxt.="and varer.gruppe=grupper.kodenr and grupper.art='VG' and grupper.fiscal_year='" . (int) $regnaar . "' order by ordrelinjer.posnr";
		$qq=db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($rr = db_fetch_array($qq)) {
			$debughtml.="<tr><td>".$rr['antal']." a ".$rr['pris']." (-".$rr['rabat']."</td><td>Konto: ".$rr['konto']."</td></tr>\n";
			// A line of a group without an EU sales account only counts while no EU services account is set up (#20160824 #20160602).
			$kind = eu_sales_list_kind($rr['varetype'], $rr['konto'], $euAccounts);
			if ($kind == 'goods') {
				$varesumdkk+= number_format($r['valutakurs']*$rr['pris']*$rr['antal']*((100-$rr['rabat'])/100)/100,0,'','');
			} elseif ($kind == 'services') {
				$ydelsessumdkk+= number_format($r['valutakurs']*$rr['pris']*$rr['antal']*((100-$rr['rabat'])/100)/100,0,'','');
			}
		}


		if ( $varesumdkk || $ydelsessumdkk ) {
			if ( strlen($r['kontonr']) > 10 ) {
				$internref="xxxxxxxxxx";
			} else {
				$internref=substr($r['kontonr'],0,10);
			} 
		}
	}

	if ( $fakturaer > 0 ) {
		if ( $varesumdkk <> 0 || $ydelsessumdkk <> 0 ) {
			$totalsumdkk+=$varesumdkk+$ydelsessumdkk;
			$antal_poster++;
			$datalinje="2,".$internref.",".$liste_slutdato.",".$egetcvrnr.",".$modtagerlandekode.",".$modtagercvrnr.",".$varesumdkk.",0,".$ydelsessumdkk;
			$datafil .= "\n".$datalinje;
		}

		if ($linjebg!=$bgcolor) {
			$linjebg=$bgcolor; $color='#000000';
		} else {
			$linjebg=$bgcolor5; $color='#000000';
		}

		$listehtml.= "<tr style='background: $linjebg'><td style='font-weight: bold; background: $linjebg; color: $color'>".$modtagerlandekode."</td><td style='font-weight: bold; background: $linjebg; color: $color'>".$modtagercvrnr."</td><td>".$modtagerfirma."</td><td style='font-weight: bold; background: $linjebg; color: $color'>".$varesumdkk."</td><td style='font-weight: bold; background: $linjebg; color: $color'>&nbsp;</td><td style='font-weight: bold; background: $linjebg; color: $color'>".$ydelsessumdkk."</td></tr>\n";
	}
	$debughtml.= "</table>\n\n";
} 

$tophtml = listetopmenu("Listeangivelse ".$liste_md.". måned ".$liste_aar); # 20140729 afsnit 3

if ( $antal_poster > 0 ) {
	$datafil .= "\n10,".$antal_poster.",".$totalsumdkk.",,,,,,\n";
	
	$debughtml.="<p>fopen: '".fopen($listefilnavn,"w")."'</p>\n";
	$fp=fopen($listefilnavn,"w");
	if ($fp) {
		fwrite($fp,$datafil);
		$bodyhtml.="<h2>Indsend via SKAT's hjemmeside</h2>\n\n";
		$bodyhtml.="<p>Hent denne <a href='".$listefilnavn."' title='Listeangivelsesfil som kan l&aelig;gges op via SKATs hjemmeside'>listeangivelsesfil</a>\n";
		$bodyhtml.="og send den via <a href='http://skat.dk/'>SKAT's hjemmeside</a>.</p>\n";
		$bodyhtml.="<hr />\n\n";
	} else {
		$debughtml.="<p>\$fp = '".$fp."'<br />\$listefilnavn = '".$listefilnavn."'</p>\n";
	}
	fclose($fp);

	$bodyhtml.="<h2>Data til udfyldelse af papirblanket</h2>\n\n";
	$bodyhtml.="<p>S&aelig;lgers CVR-/SE-nr.: <strong>".$egetcvrnr."</strong></p>\n";
	$bodyhtml.="<p>S&aelig;lgers navn og adresse:<br /><strong>".$adrhtml."</strong></p>\n";
	$bodyhtml.="<p>Periode (1): <strong>".$liste_slutdato_yymmdd."</strong></p>\n"; # Sidste dag i perioden i formatet YYMMDD
	$bodyhtml.="<p>Periodens samlede varesalg, ydelsessalg og trekantshandel til EUlande<br />\nuden moms i hele danske kr. (2):<br />\n";
	$bodyhtml.="<strong>".$totalsumdkk."</strong></p>\n";
	$bodyhtml.="<table>\n";
	$bodyhtml.="<tr>\n";
	$bodyhtml.="<td>Landekode for <br />varemodtager <strong>(3)</strong></td>\n";
	$bodyhtml.="<td>Varemodtagerens <br />moms-nr.<strong>(4)</strong></td>\n";
	$bodyhtml.="<td>Varemodtagerens <br />navn</td>\n";
	$bodyhtml.="<td>Samlet varesalg mv. <br />i danske kroner <strong>(5)</strong></td>\n";
	$bodyhtml.="<td style=\"color:#666\" title=\"Trekantshandel er endnu ikke underst&oslash;ttet.\">";
	$bodyhtml.="Bel&oslash;b for trekants-<br />handel i danske kroner <strong>(6)</strong></td>\n";
	$bodyhtml.="<td>Bel&oslash;b for tjeneste-<br />ydelser i danske kroner</td>\n";
	$bodyhtml.="</tr>\n";
	$bodyhtml.=$listehtml;
	$bodyhtml.="</table>\n\n";
	$bodyhtml.="<p>Husk at underskrive papirblanketten inden afsendelse.</p>\n\n";
} else { # Hvis ingen poster
	$bodyhtml.="<h2>Ingen poster i perioden!</h2>\n";
	$bodyhtml.="<p>Der er ikke sendt nogen fakturaer med CVR-nr. (momsnr.) tilh&oslash;rende EU-lande i perioden.</p>\n";
	$bodyhtml.="<p>Hvis der er sendt fakturaer til EU-lande i perioden, så kontroll&eacute;r at CVR-nummeret er angivet med \n";
	$bodyhtml.="landekoden forrest - eksempelvis DE for tyske kunder og FR for franske.</p>\n";

}

$debughtml .= "<pre>$datafil</pre>\n\n";

$debughtml .= "</div>\n<!-- DEBUG INFO - end -->\n\n";

if ( isset($_POST['debug']) || isset($_GET['debug']) ) {
	print $tophtml.$bodyhtml.$debughtml.$bottomhtml;
} else {
	print $tophtml.$bodyhtml.$bottomhtml;
}


function listetopmenu($tekst) {
	global $returside, $bgcolor, $buttonStyle, $topStyle, $sprog_id;

	$tilbage_icon = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8l-4 4 4 4M16 12H9"/></svg>';

	$html  = "<style>html,body{margin:0;padding:0;height:100%;overflow:hidden;}</style>\n";
	$html .= "<div id='laPageFlex' style='display:flex;flex-direction:column;height:100vh;box-sizing:border-box;'>\n";
	$html .= "<div style='flex:0 0 auto;padding:8px 8px 0 8px;box-sizing:border-box;background-color:$bgcolor;'>\n";
	$html .= "<table bgcolor='#eeeef0' width='100%' cellpadding='0' cellspacing='0' border='0' id='tableA'><tbody>";
	$html .= "<tr><td colspan=8 align=center>";
	$html .= "<table width='100%' align='center' border='0' cellspacing='4' cellpadding='0'><tbody>";
	$html .= "<td width='10%' align='center'><a accesskey=L href=\"$returside\">
		   <button style='$buttonStyle; width:100%; display:flex; align-items:center; gap:5px;' onMouseOver=\"this.style.cursor='pointer'\">$tilbage_icon".findtekst(30, $sprog_id)."</button></a></td>";
	$html .= "<td width='90%' align='center' style='$topStyle'>$tekst</td>";
	$html .= "</tbody></table>";
	$html .= "</td></tr></tbody></table>";
	$html .= "</div>\n";
	$html .= "<div id='laGridWrapper' style='flex:1 1 auto;min-height:0;overflow-y:auto;width:100%;background-color:$bgcolor;padding:0 8px;box-sizing:border-box;'>\n";

	return $html;
}


function vis_alle_perioder() { # 20140729 afsnit 4
	$retur="";
	
	$retur.="\n\n<h1>Her bliver alle perioder listet</h1>\n\n";

	return $retur;
}


function varelinjer($ordre_id, $faktdate, $udlign_date, $provision, $faktnr, $firmanavn, $pro_procent)
{
	global $kostkilde;

	$linje_id=array();
#	$q1 = db_select("SELECT DISTINCT ordrelinjer.id as linje_id, ordrelinjer.vare_id as vare_id, ordrelinjer.antal as antal, ordrelinjer.pris as pris, ordrelinjer.rabat as rabat, varer.kostpris as kostpris, varer.gruppe as gruppe, batch_salg.batch_kob_id as batch_kob_id from ordrelinjer, varer, batch_salg where ordrelinjer.ordre_id='$ordre_id' and varer.id = ordrelinjer.vare_id and batch_salg.linje_id=ordrelinjer.id");
	$q1 = db_select("SELECT DISTINCT ordrelinjer.id as linje_id, ordrelinjer.vare_id as vare_id, ordrelinjer.antal as antal, ordrelinjer.pris as pris, ordrelinjer.rabat as rabat, varer.kostpris as kostpris, varer.gruppe as gruppe from ordrelinjer, varer where ordrelinjer.ordre_id='$ordre_id' and varer.id = ordrelinjer.vare_id");
	$y=1000;
	while ($r1 = db_fetch_array($q1)) {
		if (!in_array($r1[linje_id], $linje_id)) {
			$y++;
			$linje_id[$y]=$r1['linje_id'];
			$pris[$y]=0;
			$kostpris[$y]=0;
			$pris[$y]=($r1['pris']-($r1['pris']/100*$r1['rabat']))*$r1['antal'] ;
			$pris[$x]=$pris[$x]+$pris[$y];
			if ($kostkilde=='kort') {
				$kostpris[$y]=$r1['kostpris']*$r1['antal'];
				$kostpris[$x]=$kostpris[$x]+$kostpris[$y];
			} else {
				$r2=db_fetch_array(db_select("SELECT box8 from grupper where art='VG' and kodenr = '$r1[gruppe]'"));
				if ($r2[box8]=='on') {
					$q3=db_select("SELECT batch_salg.antal as antal, batch_kob.pris as kostpris from batch_kob, batch_salg where batch_salg.linje_id='$r1[linje_id]' and batch_kob.id=batch_salg.batch_kob_id");
					while ($r3=db_fetch_array($q3)) {
			#		$r3=db_fetch_array(db_select("SELECT pris as kostpris from batch_kob where id= '$r1[batch_kob_id]'"));
						$kostpris[$y]=$r3['kostpris']*$r3['antal'];
# if ($faktnr==168) echo "168 - $pris[$y]=($r1[pris]-($r1[pris]/100*$r1[rabat]))*$r1[antal]  ---  $kostpris[$y]=$r3[kostpris]*$r3[antal]<br>";
# if ($faktnr==173) echo "173 - $pris[$y]=($r1[pris]-($r1[pris]/100*$r1[rabat]))*$r1[antal]  ---  $kostpris[$y]=$r3[kostpris]*$r3[antal]<br>";
# if ($faktnr==174) echo "174 - $pris[$y]=($r1[pris]-($r1[pris]/100*$r1[rabat]))*$r1[antal]  ---  $kostpris[$y]=$r3[kostpris]*$r3[antal]<br>";
						$kostpris[$x]=$kostpris[$x]+$kostpris[$y];
					}
				} else {
					$kostpris[$y]=$r1['kostpris']*$r1['antal'];
					$kostpris[$x]=$kostpris[$x]+$kostpris[$y];
				}
			}
		}
	}
	$tmp=$pris[$x] - $kostpris[$x];
	$tmp2=$tmp/100*$provision/100*$pro_procent;
	print "<tr><td>".dkdato($faktdate)."</td><td> ".dkdato($udlign_date)."</td>";
	print "<td align=right onClick=\"javascript:d_ordre=window.open('../debitor/ordre.php?id=$ordre_id','d_ordre','scrollbars=yes,resizable=yes,dependent=yes');d_ordre.focus();\" onMouseOver=\"this.style.cursor = 'pointer'\"><u><span title=\"$firmanavn\">$faktnr</span></u></td>";
	print "<td align=right>".dkdecimal($kostpris[$x])."</td><td align=right>".dkdecimal($pris[$x])."</td><td align=right>".dkdecimal($tmp)."</td><td align=right>".dkdecimal($tmp2)."</td></tr>";

	return array($pris[$x],$kostpris[$x],$tmp2);	
}

function predato($dato)
{
	list($dag, $md, $aar)=explode("-",$dato);
	if ($md==1) {
		$md=12;
		$aar=$aar-1;
	}
	else $md=$md-1;
	$dag=$dag*1;
	$md=$md*1;
	if($dag<10) $dag="0".$dag;
	if($md<10) $md="0".$md;
	$dato=$dag."-".$md."-".$aar;
	return $dato;
}

function slutdato($dato)
{
	list($dag, $md, $aar)=explode("-",$dato);
	if ($dag==1) {
		$dag=31;
		while (!checkdate($md,$dag,$aar)) {
			$dag=$dag-1;
			if ($dag<28) break 1;
		}
	} elseif($md==12) {
		$md=1;
		$aar=$aar+1;
		$dag=$dag-1;
	} else {
		$dag=$dag-1;
		$md=$md+1;
	}
	$dag=$dag*1;
	$md=$md*1;
	if($dag<10) $dag="0".$dag;
	if($md<10) $md="0".$md;
	$dato=$dag."-".$md."-".$aar;
	return $dato;
}

?>
