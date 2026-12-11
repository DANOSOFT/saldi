<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/rapport_includes/regnskab.php--ver 5.1.1 ----2026-12-11--------------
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
//
// 20190430 PHR Definition of undefined variables
// 20190506 PHR Added lastYearBegin line as it was missing.
// 20190923 PHR Removed '&& $rapportart!='lastYear'. 30109023  
// 20190924 PHR Added option 'Poster uden afd". when "afdelinger" is used. $afd='0' 
// 20210125 PHR Corrected error in 'deferred financial year' and added csv option.
// 20210317 PHR changed dkdecimal($aarsum[$x],2) back to $tmp;   
// 20230110 MSC - Implementing new design
// 20230829 MSC - Copy pasted new design into code
// 20340226 PHR Budget error when "staggered financial year" if maaned_fra was in second year 
// 20240614 PHR Fixed an error in budget
// 20260907 NTR/CL $vis_kto now defaults to 0 and is set only for accounts with postings,
//                 budget amounts or stock relation, and is added to the row filter so
//                 accounts that balance out to 0 are still shown. Budget flag now checks
//                 the summed amount, and lastYear sum uses $lastYearYear instead of
//                 indexing the integer $lastYear.
// 20261103 CL/MMR SST-933 The csv link carries the download attribute, so Safari saves the file instead of showing it as text.
//                 regnskab() has braces on its one-line if/else/while bodies and includes its files via __DIR__ (no behaviour change).
// 20261103 LOE SST-936 Cast or escape the department, employee and project filters before they reach the query.
//              The department-name lookup is cast as well.
// 20261119 CL/ASR Without a Sideskift account Resultat, Budget and Sidste år show the result side and Balance the balance side of the chart, split by account type in regnskab_kontoside(), while every amount is computed as before.
//                 A sum over both sides goes with the first account it adds up when its range starts at that account, else with most of them (one over the whole chart by its place), and a heading over both sides with the sum that closes its group.
// 20261119 CL/ASR The entry above keeps each sentence on one line (header only, no behaviour change).
// 20261203 CL/MMR SD-838 Resultat/budget has a «Budget» button to the budget page (Finans → Regnskab → Budget).
// 20261204 CL/MMR SD-838 The Budget column of Resultat/budget sums the right fiscal months for every fiscal year.
//                 Before, months were left out unless the fiscal year lay within one calendar year or ran July-June (April-March counted six).
// 20261208 CL/MMR SST-899 A sum account (Z) that totals 0 is shown when an account in its range has postings, budget or stock relation.
//                 A sum account with a currency divides by its own rate, and by none when the rate is missing (no division by zero).
// 20261211 CDX/ASR Hide budget-editing navigation by package while keeping financial reports and exports available.

function regnskab($regnaar, $maaned_fra, $maaned_til, $aar_fra, $aar_til, $dato_fra, $dato_til, $konto_fra, $konto_til, $rapportart, $ansat_fra, $ansat_til, $afd, $projekt_fra, $projekt_til, $simulering, $lagerbev) {
	print "<!--Function regnskab start-->\n";
	global $ansatte, $ansatte_id, $afd_navn;
	global $bgcolor, $bgcolor4, $bgcolor5;
	global $connection;
	global $db;
	global $md, $menu;
	global $prj_navn_fra;
	global $prj_navn_til;
	global $top_bund;
	global $sprog_id;

	$budget = $lastYear = $show0 = NULL;
	$kto_periode = $periodesum = $varekob = $varelager_i = $varelager_u = array();
	$lastYearPeriodSum = $lastYearYearSum = array();
	#if ($rapportart=='lastYear')$show0=1;
	$dim = '';
	if (($afd || $afd == '0' || $ansat_fra || $projekt_fra) && $rapportart != 'budget') { #20190923
		$projekt_fra = str2low($projekt_fra);
		$projekt_til = str2low($projekt_til);
		$dim = dimensionSqlFragment($afd, $ansat_fra, $ansat_til, $ansatte_id, $projekt_fra, $projekt_til);
	}


	if ($rapportart == 'budget') {
		$budget = 1;
		$cols1 = 2;
		$cols2 = 3;
		$cols3 = 4;
		$cols4 = 5;
		$cols5 = 6;
		$cols6 = 7;
	} elseif ($rapportart == 'lastYear') {
		$lastYear = 1;
		$cols1 = 2;
		$cols2 = 3;
		$cols3 = 4;
		$cols4 = 5;
		$cols5 = 6;
		$cols6 = 7;
	} else {
		$budget = $lastYear = 0;
		$cols1 = 1;
		$cols2 = 2;
		$cols3 = 3;
		$cols4 = 4;
		$cols5 = 5;
		$cols6 = 6;
	}

	$qtxt = "select firmanavn,cvrnr from adresser where art='S'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$firmanavn = $r['firmanavn'];
	}
	$vatNo     = $r['cvrnr'];
	$qtxt = "select beskrivelse from grupper where art='AFD' and kodenr='" . (int)$afd . "'";
	if (($afd || $afd == '0') && ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))) {
		$afd_navn = $r['beskrivelse'];
	}

	$regnaar = $regnaar * 1; #fordi den er i tekstformat og skal vaere numerisk

	$maaned_fra = trim($maaned_fra);
	$maaned_til = trim($maaned_til);
	// A bound from ?konto_fra[]= arrives as an array; trim() throws on that, so a value that is
	// not a scalar is treated as a bound that cannot match (the whole-number test below rejects it).
	$konto_fra = ($konto_fra === NULL) ? '' : (is_scalar($konto_fra) ? trim((string)$konto_fra) : '?');
	$konto_til = ($konto_til === NULL) ? '' : (is_scalar($konto_til) ? trim((string)$konto_til) : '?');
	// An empty bound is the whole range; a bound that is not a whole number matches nothing.
	$konto_fraSql = ($konto_fra === '') ? 0 : (preg_match('/^\d+$/', (string)$konto_fra) ? (int)$konto_fra : PHP_INT_MAX);
	$konto_tilSql = ($konto_til === '') ? PHP_INT_MAX : (preg_match('/^\d+$/', (string)$konto_til) ? (int)$konto_til : 0);

	$mf = $maaned_fra;
	$mt = $maaned_til;

	for ($x = 1; $x <= 12; $x++) {
		if ($maaned_fra == $md[$x]) {
			$maaned_fra = $x;
		}
		if ($maaned_til == $md[$x]) {
			$maaned_til = $x;
		}
		if (strlen($maaned_fra) == 1) {
			$maaned_fra = "0" . $maaned_fra;
		}
		if (strlen($maaned_til) == 1) {
			$maaned_til = "0" . $maaned_til;
		}
		if (strlen($dato_fra) == 1) {
			$dato_fra = "0" . $dato_fra;
		}
		if (strlen($dato_til) == 1) {
			$dato_til = "0" . $dato_til;
		}
	}

	$query = db_select("select * from grupper where kodenr='$regnaar' and art='RA'", __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	#	$regnaar=$row[kodenr];
	$startmaaned = $row['box1'] * 1; //1
	$startaar = $row['box2'] * 1; //2021
	$slutmaaned = $row['box3'] * 1; //12
	$slutaar = $row['box4'] * 1; //2021
	$slutdato = 31;
/*
	if ($aar_fra < $aar_til) { #20210107
		if ($maaned_til > $slutmaaned) {
			$aar_til = $aar_fra;
		} elseif ($maaned_fra < $startmaaned) {
			$aar_fra = $aar_til;
		}
	}
*/
	
	$regnaarstart = $startaar . "-" . $startmaaned . "-" . '01';

	if ($rapportart == 'budget') {
		// budget.md numbers the months of the fiscal year 1..N from its first month (finans/budget.php), so a month's
		// number is its distance in months from the start of the fiscal year, plus one. This replaces a chain of five
		// cases that was only right for fiscal years within one calendar year and for July-June (SD-838, found by Loe4g).
		$startmd = ((int)$aar_fra - $startaar) * 12 + (int)$maaned_fra - $startmaaned + 1;
		$slutmd = ((int)$aar_til - $startaar) * 12 + (int)$maaned_til - $startmaaned + 1;
	}

	if (strlen($startmaaned) == 1) {
		$startmaaned = "0" . $startmaaned;
	}
	if (strlen($slutmaaned) == 1) {
		$slutmaaned = "0" . $slutmaaned;
	}

	$regnAarStart = $startaar . "-" . $startmaaned . "-" . '01';
	$lastYearBegin = $startaar - 1 . "-" . $startmaaned . "-" . '01';
	if ($rapportart == 'lastYear') {
		$regnAarStart = $startaar - 1 . "-" . $startmaaned . "-" . '01';
	}


	if ($maaned_fra) {
		$startmaaned = $maaned_fra;
	}
	if ($maaned_til) {
		$slutmaaned = $maaned_til;
	}
	if ($dato_fra) {
		$startdato = $dato_fra;
	}
	if ($dato_til) {
		$slutdato = $dato_til;
	}

	while (!checkdate($startmaaned, $startdato, $startaar)) {
		$startdato = $startdato - 1;
		if ($startdato < 28) {
			break 1;
		}
	}

	while (!checkdate($slutmaaned, $slutdato, $slutaar)) {
		$slutdato = $slutdato - 1;
		if ($slutdato < 28) {
			break 1;
		}
	}

	$regnstart = $aar_fra . "-" . $startmaaned . "-" . $startdato;
	$regnslut = $aar_til . "-" . $slutmaaned . "-" . $slutdato;
	$lastYearBegin = $aar_fra - 1 . "-" . $startmaaned . "-" . $startdato; #20190506
	$lastYearEnd = $aar_til - 1 . "-" . $slutmaaned . "-" . $slutdato;

	($startaar >= '2015') ? $aut_lager = 'on' : $aut_lager = NULL;

	if ($aut_lager && $lagerbev) {
		$x = 0;
		$varekob = array();
		$q = db_select("select box1,box2,box3 from grupper where art = 'VG' and box8 = 'on'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['box1'] && $r['box2'] && !in_array($r['box3'], $varekob)) {
				$varelager_i[$x] = $r['box1'];
				$varelager_u[$x] = $r['box2'];
				$varekob[$x] = $r['box3'];
				$x++;
			}
		}
		$q = db_select("select box1,box2,box11 from grupper where art = 'VG' and box8 = 'on' and box11 != ''", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['box1'] && $r['box2'] && !in_array($r['box11'], $varekob)) {
				$varelager_i[$x] = $r['box1'];
				$varelager_u[$x] = $r['box2'];
				$varekob[$x] = $r['box11'];
				$x++;
			}
		}
		$q = db_select("select box1,box2,box13 from grupper where art = 'VG' and box8 = 'on' and box13 != ''", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['box1'] && $r['box2'] && !in_array($r['box13'], $varekob)) {
				$varelager_i[$x] = $r['box1'];
				$varelager_u[$x] = $r['box2'];
				$varekob[$x] = $r['box13'];
				$x++;
			}
		}
	}
	$x = 0;
	$valdate = array();
	$valkode = array();
	$q = db_select("select * from valuta order by gruppe,valdate desc", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$y = $x - 1;
		if (!isset($valkode[$x])) {
			$valkode[$x] = NULL;
		}
		if ((!$x) || $r['gruppe'] != $valkode[$x] || $valdate[$x] >= $regnstart) {
			$valkode[$x] = $r['gruppe'];
			$valkurs[$x] = $r['kurs'];
			$valdate[$x] = $r['valdate'];
			$x++;
		}
	}
	$csvfile = "../temp/$db/regnskab.csv";
	$csv = fopen($csvfile, "w");

	// load topline settings menu
	include(__DIR__ . '/../../includes/topline_settings.php');
	// SD-838: Resultat/budget gets a button to the budget page, whose «Resultat/budget» button leads back here.
	$budgetLabel = ($rapportart == 'budget' && ent_visible('finans.budget')) ? findtekst('1067|Budget', $sprog_id) : '';
	if ($menu == 'T') {
		$title = "Rapport • $rapportart";

		include_once(__DIR__ . '/../../includes/top_header.php');
		include_once(__DIR__ . '/../../includes/top_menu.php');
		
		$backUrl = "rapport.php?rapportart=$rapportart&regnaar=$regnaar&dato_fra=$startdato&maaned_fra=$mf&aar_fra=$aar_fra&dato_til=$slutdato&maaned_til=$mt&aar_til=$aar_til&konto_fra=$konto_fra&konto_til=$konto_til&ansat_fra=$ansat_fra&ansat_til=$ansat_til&afd=$afd&projekt_fra=$projekt_fra&projekt_til=$projekt_til&simulering=$simulering&lagerbev=$lagerbev";
		$leftbutton = "<a title=\"" . findtekst('30|Tilbage', $sprog_id) . "\" href=\"$backUrl\" accesskey='L' style='text-decoration: none;'><i class='fa fa-close fa-lg'></i> " . findtekst('30|Tilbage', $sprog_id) . "</a>";
		$rightbutton = "<a href='$csvfile' download title='CSV' style='color:#ffffff; text-decoration: none;'><i class='fa fa-download fa-lg'></i> CSV</a>";
		if ($budgetLabel) {
			$rightbutton = "<a id='report-budget-link' href='budget.php' style='color:#ffffff; text-decoration: none;'><i class='fa fa-money fa-lg'></i> $budgetLabel</a> &nbsp; $rightbutton";
		}
		
		print "<div id=\"header\">";
		print "<div class=\"headerbtnLft headLink\">$leftbutton</div>";
		print "<div class=\"headerTxt\">" . findtekst(895, $sprog_id) . "</div>";
		print "<div class=\"headerbtnRght headLink\">$rightbutton</div>";
		print "</div>";
		print "<div class='content-noside'>";
		print "<div style=\"position: sticky; top: 0; z-index: 100;\">";
		print "<table class='dataTable' border='0' cellspacing='1' width='100%'>";
	} elseif ($menu == 'S') {
		$title = findtekst(895, $sprog_id);
		$tilbage_icon  = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8l-4 4 4 4M16 12H9"/></svg>';
		
		print "<table bgcolor='#eeeef0' width='100%' cellpadding='0' cellspacing='0' border='0' id='tableA'><tbody>";
		print "<tr><td colspan=8 align=center>";
		print "<table width='100%' align='center' border='0' cellspacing='4' cellpadding='0'><tbody>";
		
		$backUrl = "rapport.php?rapportart=$rapportart&regnaar=$regnaar&dato_fra=$startdato&maaned_fra=$mf&aar_fra=$aar_fra&dato_til=$slutdato&maaned_til=$mt&aar_til=$aar_til&konto_fra=$konto_fra&konto_til=$konto_til&ansat_fra=$ansat_fra&ansat_til=$ansat_til&afd=$afd&projekt_fra=$projekt_fra&projekt_til=$projekt_til&simulering=$simulering&lagerbev=$lagerbev";
		
		print "<td width=\"5%\"><a href=\"javascript:confirmClose('$backUrl','')\" accesskey=L style='text-decoration: none;'>";
		print "<button class='headerbtn' type='button' style='$buttonStyle; width: 100%; display: flex; align-items: center; gap: 5px;' onMouseOver=\"this.style.cursor = 'pointer'\">";
		print "$tilbage_icon " . findtekst('30|Tilbage', $sprog_id) . "</button></a></td>";
		
		print "<td width='75%' align='center' style='$topStyle'>" . findtekst('895|Finansrapport', $sprog_id) . "</td>";
		if ($budgetLabel) {
			$budget_icon = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#ffffff"><path d="M560-440q-50 0-85-35t-35-85q0-50 35-85t85-35q50 0 85 35t35 85q0 50-35 85t-85 35ZM280-320q-33 0-56.5-23.5T200-400v-320q0-33 23.5-56.5T280-800h560q33 0 56.5 23.5T920-720v320q0 33-23.5 56.5T840-320H280Zm80-80h400q0-33 23.5-56.5T840-480v-160q-33 0-56.5-23.5T760-720H360q0 33-23.5 56.5T280-640v160q33 0 56.5 23.5T360-400Zm440 240H120q-33 0-56.5-23.5T40-240v-440h80v440h680v80ZM280-400v-320 320Z"/></svg>';
			// One link styled as the buttons next to it, no <button> inside the <a>: one control and one focus stop.
			print "<td width='5%'><a id='report-budget-link' class='headerbtn' href='budget.php' style='$buttonStyle; width: 100%; box-sizing: border-box; display: flex; align-items: center; gap: 5px; padding: 1px 6px; font-size: 13.33px; white-space: nowrap; text-decoration: none;'>";
			print "$budget_icon $budgetLabel</a></td>";
		}
		print "<td width='5%' align='center' style='$topStyle'><a href='$csvfile' download style='color:#ffffff; text-decoration: none;'>csv</a></td>";
		
		print "</tbody></table>";
		print "</td></tr></tbody></table>";
		print "<div style=\"position: sticky; top: 0; z-index: 100;\">";
		print "<table class='dataTable' border='0' cellspacing='1' width='100%'>";
	} else {
		print "<table width=100% cellpadding=\"0\" cellspacing=\"1px\" border=\"0\" valign = \"top\" align='center'> ";
		print "<tr><td colspan=\"$cols6\" height=\"8\">";
		print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"3\" cellpadding=\"0\"><tbody>"; #B
		print "<td width=\"10%\" $top_bund>&nbsp;</td>";
		print "<td width=\"80%\" $top_bund>" . findtekst(895, $sprog_id) . "</td>";
		print "<td width=\"10%\" $top_bund>" . ($budgetLabel ? "<a id='report-budget-link' href='budget.php'>$budgetLabel</a>" : "&nbsp;") . "</td>";
		print "</tbody></table>"; #B slut
		print "</td></tr>";
	}
	if ($rapportart == 'resultat') {
		($simulering) ? $tmp = "Simuleret resultat" : $tmp = "Resultat";
	} elseif ($rapportart == 'budget') {
		($simulering) ? $tmp = "Simuleret resultat/budget" : $tmp = "Resultat/budget";
	} elseif ($rapportart == 'lastYear') {
		($simulering) ? $tmp = "Simuleret resultat/sidste år" : $tmp = "Resultat/sidste år";
	} elseif ($rapportart == 'balance') {
		($simulering) ? $tmp = "Simuleret Balance" : $tmp = "Balance";
	} else {
		($simulering) ? $tmp = "Simuleret Regnskab" : $tmp = "Regnskab";
	}
	print "<tr><td colspan=\"$cols4\"><big><big>$tmp</big></big></td>";

	print "<td colspan=\"$cols2\" align=right><table style=\"text-align: left; width: 100%;\" border=\"0\" cellspacing=\"1\" cellpadding=\"1\"><tbody><tr>";
	if ($afd || $afd == '0') {
		print "<td>Afdeling</td>";
		print "<td>$afd: $afd_navn</td></tr>";
	}
	print "<td colspan = '5'></td><td align = 'right'>Regnskabs&aring;r: $regnaar. : ";
#	print "<tr><td colspan = '2'></td>";
	if ($startdato < 10) {
		$startdato = "0" . $startdato * 1;
	}
	print "$startdato/$mf $aar_fra - $slutdato/$mt $aar_til</td></tr>";
	if ($ansat_fra) {
		if (!$ansat_til || $ansat_fra == $ansat_til) {
			print "<tr><td>Medarbejder</td><td>$ansatte</td></tr>";
		} else {
			print "<tr><td>Medarbejdere</td><td>$ansatte</td></tr>";
		}
	}
	if ($afd || $afd == '0') {
		print "<tr><td>Afdeling</td><td>$afd_navn</td></tr>";
	}
	if ($projekt_fra) {
		print "<td>Projekt:</td><td>";
		#		print "<tr><td>Projekt $prj_navn_fra</td>";
		if (!strstr($projekt_fra, "?")) {
			if ($projekt_til && $projekt_fra != $projekt_til) {
				print "Fra: $projekt_fra, $prj_navn_fra<br>Til : $projekt_til, $prj_navn_til";
			} else {
				print "$projekt_fra, $prj_navn_fra";
			}
		} else {
			print "$projekt_fra, $prj_navn_fra";
		}
		print "</td></tr>";
	}
	print "</tbody></table></td></tr>";
	print "<tr><td colspan=\"4\"><big><b>cvr: $vatNo | <big><b>$firmanavn</b></big></td>";
	fwrite($csv, "\"\";\"$firmanavn\";\"Perioden\";");
	print "<td align=right> Perioden </td>";
	if ($rapportart == 'budget') {
		print "<td align=right> Budget </td><td align=right> Afvigelse </td></tr>";
		fwrite($csv, "\"Budget\";\"Afvigelse\"\n");
	} elseif ($rapportart == 'lastYear') {
		print "<td align=right> Sidste år </td></tr>";
		fwrite($csv, "\"Sidste år\"\n");
	} else {
		print "<td align=right> &Aring;r til dato </td></tr>";
		fwrite($csv, "\"År til dato\"\n");
	}
	print "<tr><td colspan=\"$cols6\"><hr></td></tr>";
	fwrite($csv, "\"\";\"-------------------\"\n");
	print "</tbody></table>";
	print "</div>"; // close sticky wrapper
	print "<div style=\"overflow-y: auto; max-height: calc(100vh - 115px);\">";
	print "<table class='dataTable' border='0' cellspacing='1' width='100%'><tbody>";
	$x = 0;
	$query = db_select("select * from kontoplan where regnskabsaar='$regnaar' order by kontonr", __FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		$x++;
		$kontonr[$x] = $row['kontonr'] * 1;
		$ktonr[$x] = $kontonr[$x];
		$kontobeskrivelse[$x] = $row['beskrivelse'];
		$kontotype[$x] = $row['kontotype'];
		$fra_kto[$x] = $row['fra_kto'] * 1;
		$primo[$x] = afrund($row['primo'], 2);
		$saldo[$x] = $row['saldo'] * 1;
		$lukket[$x] = $row['lukket']; #20120927
		$aarsum[$x] = 0;
		$kto_aar[$x] = 0;
		$kto_periode[$x] = 0;
		$vis_kto[$x] = 0;
		$kontovaluta[$x] = $row['valuta'];
		$kontokurs[$x] = $row['valutakurs'];
		if (!$dim && $kontotype[$x] == "S") {
			$primo[$x] = afrund($row['primo'], 2);
		} else {
			$primo[$x] = 0;
		}
		if ($primo[$x] && $kontovaluta[$x]) {
			for ($y = 0; $y <= count($valkode); $y++) {
				if ($valkode[$y] == $kontovaluta[$x] && $valdate[$y] <= $slutdato) {
					$kontokurs[$x] = $valkurs[$y];
					break 1;
				}
			}
		} else {
			$primokurs[$x] = 100;
		}

	}
	$kto_antal = $kontoantal = $x;

	$x = 0;

	for ($x = 1; $x <= $kontoantal; $x++) {
		$qtxt = "select * from transaktioner where transdate>='$regnAarStart' and transdate<='$regnslut' $dim and kontonr=$ktonr[$x]";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$vis_kto[$x] = 1;
		}
		$qtxt = "select * from transaktioner where transdate>='$regnAarStart' and transdate<='$regnslut' and kontonr='$ktonr[$x]' $dim";
		if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$vis_kto[$x] = 1;
		}
		if ($simulering) {
			$qtxt = "select * from simulering where transdate>='$regnAarStart' and transdate<='$regnslut' $dim and kontonr=$ktonr[$x]";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$vis_kto[$x] = 1;
			}
			$qtxt = "select * from simulering where transdate>='$regnAarStart' and transdate<='$regnslut' and kontonr='$ktonr[$x]' $dim";
			if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$vis_kto[$x] = 1;
			}
		}
		if ($aut_lager && $lagerbev) {
			// 20260907 - NTR - Changed to single line instead of 3 if statements for performance.
			if (in_array($kontonr[$x], $varekob) || in_array($kontonr[$x], $varelager_i) || in_array($kontonr[$x], $varelager_u)) {
				$vis_kto[$x] = 1;
			}
		}
		if ($kontotype[$x] == 'R') {
			$vis_kto[$x] = 1;
		}
	}

	if ($rapportart == 'budget') {
		for ($x = 1; $x <= $kontoantal; $x++) {
			if (!$lukket[$x]) { #20120927	
				$qtxt = "select sum(amount) as amount from budget where regnaar='$regnaar' and kontonr='$ktonr[$x]' ";
				$qtxt .= "and md >= '$startmd' and md <= '$slutmd'";
				if (($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) && $r['amount'] != 0) {
					$vis_kto[$x] = 1;
				}
			}
		}
	}
	//////////////////
	for ($x = 1; $x <= $kontoantal; $x++) {
		$kto_aar[$x] = 0;
		$kto_periode[$x] = 0; # Herunder tilfoejes primovaerdi.
		$qtxt = "select primo from kontoplan where regnskabsaar='$regnaar' and kontonr=$ktonr[$x] and kontotype='S'";
		if ((($rapportart == 'balance' || $rapportart == 'regnskab') && !$afd && $afd != '0' && !$projekt_fra && !$ansat_fra) && ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))) {
			$kto_aar[$x] = afrund($r2['primo'], 2);
		}
		$qtxt = "select * from transaktioner where transdate>='$regnAarStart' and transdate<='$regnslut' and kontonr='$ktonr[$x]' $dim";
		$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($row = db_fetch_array($query)) {
			if ($row['transdate'] >= $regnstart) {
				$kto_periode[$x] = $kto_periode[$x] + afrund($row['debet'], 2) - afrund($row['kredit'], 2);

			}
			if ($rapportart != 'budget') {
				$kto_aar[$x] = $kto_aar[$x] + afrund($row['debet'], 2) - afrund($row['kredit'], 2); #


			}
		}

		if ($simulering) {
			$query = db_select("select * from simulering where transdate>='$regnAarStart' and transdate<='$regnslut' and kontonr='$ktonr[$x]' $dim", __FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($query)) {
				if ($row['transdate'] >= $regnstart) {
					$kto_periode[$x] = $kto_periode[$x] + afrund($row['debet'], 2) - afrund($row['kredit'], 2);
				}
				if ($rapportart != 'budget') {
					$kto_aar[$x] = $kto_aar[$x] + afrund($row['debet'], 2) - afrund($row['kredit'], 2);
				}
			}
		}
		if ($aut_lager && $lagerbev) {
			if (in_array($ktonr[$x], $varekob)) {
				$l_a_primo[$x] = find_lagervaerdi($ktonr[$x], $regnAarStart, 'start');
				$l_a_sum[$x] = find_lagervaerdi($ktonr[$x], $regnslut, 'slut');
				$l_p_primo[$x] = find_lagervaerdi($ktonr[$x], $regnstart, 'start');
				# Varekøb (debet) debiteres lager primo og krediteres lager saldo. Dvs tallet mindskes hvis lager øges 
				$kto_aar[$x] += $l_a_primo[$x];
				$kto_aar[$x] -= $l_a_sum[$x];
				$kto_periode[$x] += $l_p_primo[$x];
				$kto_periode[$x] -= $l_a_sum[$x];
			}
			if (in_array($ktonr[$x], $varelager_i) || in_array($ktonr[$x], $varelager_u)) {
				$l_a_primo[$x] = find_lagervaerdi($ktonr[$x], $regnAarStart, 'start');
				$l_a_sum[$x] = find_lagervaerdi($ktonr[$x], $regnslut, 'slut');
				$l_p_primo[$x] = find_lagervaerdi($ktonr[$x], $regnstart, 'start');
				$kto_aar[$x] -= $l_a_primo[$x]; #20150125 + næste 3 linjer
				$kto_aar[$x] += $l_a_sum[$x];
				$kto_periode[$x] -= $l_p_primo[$x];
				$kto_periode[$x] += $l_a_sum[$x];
			}
		}
	}
	#return alert("$dim");
	////////////////////
	if ($rapportart == 'lastYear') {
		for ($x = 1; $x <= $kontoantal; $x++) {
			$lastYearYear[$x] = 0;
			$lastYearPeriod[$x] = 0; # Herunder tilfoejes primovaerdi.
			$query = db_select("select * from transaktioner where transdate>='$lastYearBegin' and transdate<='$lastYearEnd' and kontonr='$ktonr[$x]' $dim", __FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($query)) {
				if ($row['transdate'] >= $lastYearBegin) {
					$lastYearYear[$x] += afrund($row['debet'], 2) - afrund($row['kredit'], 2);
				}
			}
			if ($aut_lager && $lagerbev) {
				if (in_array($ktonr[$x], $varekob)) {
					#				$lastYearPrimo[$x]=find_lagervaerdi($ktonr[$x],$regnAarStart,'start');
					$lastYearSum[$x] = find_lagervaerdi($ktonr[$x], $regnslut, 'slut');
					#					$lastYearPeriodPrimo[$x]=find_lagervaerdi($ktonr[$x],$regnstart,'start');
					# Varekøb (debet) debiteres lager primo og krediteres lager saldo. Dvs tallet mindskes hvis lager øges 
#					$lastYearYear[$x]+=$lastYearPrimo[$x];				
					$lastYearYear[$x] -= $lastYearSum[$x];
					#					$lastYearPeriod[$x]+=$lastYearPeriodPrimo[$x];
					$lastYearPeriod[$x] -= $lastYearSum[$x];
				}
			}
		}
	} elseif ($rapportart == 'budget') {
		for ($x = 1; $x <= $kontoantal; $x++) {
			if (/*$vis_kto[$x] && */$kontotype[$x] == 'D') { #20120927 + 20181031 // commented out $vis_kto[$x] since previously that value was always 1, but now it starts at 0 and not lukket accounts gets set to 1 instead, so to keep the logic of "always be on".
				$qtxt = "select sum(amount) as amount from budget where ";
				$qtxt .= "regnaar='$regnaar' and kontonr='$ktonr[$x]' and md >= '$startmd' and md <= '$slutmd'";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$kto_aar[$x] = afrund($r2['amount'], 2);
			}
		}
		$kto_antal = $kontoantal;
	}

	for ($x = 1; $x <= $kontoantal; $x++) { # Her fanges konti med primovaerdi og ingen bevaegelser i perioden.
		if (!in_array($kontonr[$x], $ktonr) && !$afd && $afd != '0' && !$projekt_fra && !$ansat_fra) {
			if ($primo[$x]) {
				$kto_antal++;
				$ktonr[$kto_antal] = $kontonr[$x];
				$kto_aar[$kto_antal] = $primo[$x];
				#				if (in_array($ktonr[$kto_antal],$varekob)) {
#			$l_a_primo[$kto_antal]=find_lagervaerdi($ktonr[$kto_antal],$varekob,$regnstart);
#			$l_a_sum[$kto_antal]=find_lagervaerdi($ktonr[$kto_antal],$varekob,$regnslut);
#				$l_p_primo[$x]=find_lagervaerdi($kontonr[$x],$varekob,$regnAarStart);
#			$kto_aar[$kto_antal]-=$l_a_primo[$kto_antal];
#			$kto_aar[$kto_antal]+=$l_a_sum[$kto_antal];
#				$periodesum[$x]-=$l_p_primo[$x];
#				$periodesum[$x]+=$l_a_sum[$x]; 
#		}
			}
		}
	}
	for ($x = 1; $x <= $kontoantal; $x++) { # Her fanges konti med lagerrelation & primovaerdi og ingen bevaegelser i perioden.
		if (in_array($kontonr[$x], $varelager_i) || in_array($kontonr[$x], $varelager_u)) {
			if (in_array($kontonr[$x], $ktonr)) {
				$kto_antal++;
				$ktonr[$kto_antal] = $kontonr[$x];
				$kto_aar[$kto_antal] = 0;
			}
		}
	}

	for ($x = 1; $x <= $kontoantal; $x++) {
		if ($kontotype[$x] == 'R') {
			for ($y = 1; $y <= $kontoantal; $y++) { #20140825
				if ($ktonr[$y] == $fra_kto[$x]) {
					$aarsum[$x] = $aarsum[$y];
					$periodesum[$x] = $periodesum[$y];
					$kto_aar[$x] = $aarsum[$x]; #20140909 rettet fra = $kto_aar[$y] 
					$kto_periode[$x] = $periodesum[$x]; #20140909 rettet fra = $kto_periode[$y]
				}
			}
		}
		if (!isset($periodesum[$x])) {
			$periodesum[$x] = 0;
		}
		for ($y = 1; $y <= $kto_antal; $y++) {
			if (!isset($kto_periode[$y])) {
				$kto_periode[$y] = 0;
			}
			if (($kontotype[$x] == 'D') || ($kontotype[$x] == 'S')) {
				if ($kontonr[$x] == $ktonr[$y]) {
					$aarsum[$x] = $aarsum[$x] + $kto_aar[$y];
					$periodesum[$x] = $periodesum[$x] + $kto_periode[$y];
				}
			} elseif ($kontotype[$x] == 'Z') {
				if (($fra_kto[$x] <= $ktonr[$y]) && ($kontonr[$x] >= $ktonr[$y]) && ($kontonr[$x] != $ktonr[$y])) {
					$aarsum[$x] = $aarsum[$x] + $kto_aar[$y];
					$periodesum[$x] = $periodesum[$x] + $kto_periode[$y];
					// 20261208 SST-899 Show the sum line when an account in its range is shown, even if the sum is 0.
					if ($y <= $kontoantal && !empty($vis_kto[$y]) && ($kontotype[$y] == 'D' || $kontotype[$y] == 'S')) {
						$vis_kto[$x] = 1;
					}
				}
			}
		}
	}
	if ($lastYear) {
		for ($x = 1; $x <= $kontoantal; $x++) {
			if (!isset($lastYearPeriodSum[$x])) {
				$lastYearPeriodSum[$x] = 0;
			}
			if (!isset($lastYearYearSum[$x])) {
				$lastYearYearSum[$x] = 0;
			}
			for ($y = 1; $y <= $kto_antal; $y++) {
				if (!isset($lastYearPeriod[$y])) {
					$lastYearPeriod[$y] = 0;
				}
				if (($kontotype[$x] == 'D') || ($kontotype[$x] == 'S')) {
					if ($kontonr[$x] == $ktonr[$y]) {
						$lastYearYearSum[$x] += $lastYearYear[$y]; // 20260907 - NTR - Changed variable for the integer lastYear to lastYearYear as it was trying to access an array element.
						$lastYearPeriodSum[$x] += $lastYearPeriod[$y];
					}
				} elseif ($kontotype[$x] == 'Z') {
					if (($fra_kto[$x] <= $ktonr[$y]) && ($kontonr[$x] >= $ktonr[$y]) && ($kontonr[$x] != $ktonr[$y])) {
						$lastYearYearSum[$x] += $lastYearYear[$y];
						$lastYearPeriodSum[$x] += $lastYearPeriod[$y];
					}
				}

			}
		}
	}

	// Without a Sideskift account (kontotype X) finans/rapport.php cannot split the chart by account number, so the result
	// reports show the result side of the chart and Balance its balance side (regnskab_kontoside()). Only the lines shown
	// change: every amount, sum and Resultat line is computed above as before.
	$kontoside = array();
	$visSide = '';
	if ($kontoantal && in_array($rapportart, array('balance', 'resultat', 'budget', 'lastYear'), true) && !in_array('X', $kontotype, true)) {
		$visSide = ($rapportart == 'balance') ? 'S' : 'D';
		$kontoside = regnskab_kontoside($kontonr, $kontotype, $fra_kto);
	}
	// The first line shown can now be an account instead of a heading (a split by type), so the row colour starts set.
	$linjebg = $bgcolor;
	for ($x = 1; $x <= $kontoantal; $x++) {
		if ($visSide && $kontoside[$x] && $kontoside[$x] != $visSide) {
			continue;
		}
		if ($kontonr[$x] >= $konto_fraSql && $kontonr[$x] <= $konto_tilSql && ($aarsum[$x] || $periodesum[$x] || $kontotype[$x] == 'H' || $kontotype[$x] == 'R' || $vis_kto[$x] || $show0 || ($kontotype[$x] == 'Z' && $x == $kontoantal))) { #20190220 // 20260907 - NTR - Added $vis_kto[$x] to show accounts with postings but that's balanced out.
			if ($kontotype[$x] == 'H') {
				$linjebg = $bgcolor;
				print "<tr><td><br></td></tr>";
				fwrite($csv, "\"\"\n");
				$tmp = kontobemaerkning($kontobeskrivelse[$x]);
				print "<tr bgcolor=\"$bgcolor5\"><td $tmp colspan=\"$cols6\"><b>$kontobeskrivelse[$x]</b></td></tr>";
				fwrite($csv, "\" \";\"$kontobeskrivelse[$x]\"\n");
				print "<tr><td colspan=\"$cols6\"><hr></td></tr>";
				fwrite($csv, "\" \";\"---------------------\"\n");
			} elseif ($kontotype[$x] == 'Z') {
				print "<tr><td colspan=\"$cols6\"><hr></td></tr>";
				fwrite($csv, "\" \";\"---------------------\"\n");
				$tmp = kontobemaerkning($kontobeskrivelse[$x]);
				if (!$budget && !$lastYear) {
					print "<td><br></td>";
					#					fwrite($csv, "\"\";");
				}
				print "<td $tmp colspan=\"$cols3\"><b> $kontobeskrivelse[$x] </b></td>";
				fwrite($csv, "\"\";\"$kontobeskrivelse[$x]\";");
				// 20261208 SST-899 The sum line uses its own rate, and a missing or zero rate (also "0.0000" from the database) shows the DKK amount instead of dividing by zero.
				if ($kontovaluta[$x] && (float) $kontokurs[$x] != 0) {
					$tmp = $periodesum[$x] * 100 / $kontokurs[$x];
					$title = "DKK " . dkdecimal($periodesum[$x], 2) . " Kurs: " . dkdecimal($kontokurs[$x], 2);
				} else {
					$tmp = $periodesum[$x];
					$title = NULL;
				}
				print "<td align=\"right\" title=\"$title\"><b>" . dkdecimal($tmp, 2) . "</b></td>";
				fwrite($csv, "\"" . dkdecimal($tmp, 2) . "\";");
				if ($kontovaluta[$x] && (float) $kontokurs[$x] != 0) {
					$tmp = $aarsum[$x] * 100 / $kontokurs[$x];
					$title = "DKK " . dkdecimal($aarsum[$x], 2) . " Kurs: " . dkdecimal($kontokurs[$x], 2);
				} else {
					if ($lastYear) {
						$tmp = $lastYearYearSum[$x];
					} else {
						$tmp = $aarsum[$x];
					}
					$title = NULL;
				}
				print "<td align=\"right\" title=\"$title\"><b>" . dkdecimal($tmp, 2) . "</b></td>";
				fwrite($csv, "\"" . dkdecimal($tmp, 2) . "\";");
				if ($rapportart == 'budget') {
					if ($kontovaluta[$x] && (float) $kontokurs[$x] != 0) {
						$tmp = $aarsum[$x] * 100 / $kontokurs[$x];
						$title = "DKK " . dkdecimal($aarsum[$x], 2) . " Kurs: " . dkdecimal($kontokurs[$x], 2);
					} else {
						if ($aarsum[$x]) {
							$tmp = ($periodesum[$x] - $aarsum[$x]) * 100 / $aarsum[$x];
						} else {
							$tmp = "--";
						}
						$title = NULL;
					}
					print "<td align=\"right\" title=\"$title\"><b>" . dkdecimal($tmp, 2) . "%</b></td>";
					fwrite($csv, "\"" . dkdecimal($tmp, 2) . "\"");
				}
				print "</tr>";
				fwrite($csv, "\n");
				print "<tr><td colspan=\"$cols6\"><hr></td></tr>";
				fwrite($csv, "\"\";\"--------------------\"\n");
			} else {
				if ($kontovaluta[$x]) {
					$qtxt = "select box1 from grupper where art = 'VK' and kodenr = '$kontovaluta[$x]'";
					$valname[$x] = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))[0];
				} else {
					$valname[$x] = 'DKK';
				}
				if (in_array($kontonr[$x], $varekob)) {
					$title = "Heraf på lager: " . dkdecimal($l_a_sum[$x] - $l_p_primo[$x], 2);
				} else {
					$title = '';
				}
				($linjebg != $bgcolor5) ? $linjebg = $bgcolor5 : $linjebg = $bgcolor;
				print "<tr bgcolor=\"$linjebg\"><td>$kontonr[$x]</td>";
				fwrite($csv, "\"$kontonr[$x]\";");
				$tmp = kontobemaerkning($kontobeskrivelse[$x]);
				print "<td $tmp colspan=\"3\">$kontobeskrivelse[$x]</td>";
				fwrite($csv, "\"$kontobeskrivelse[$x]\";");
				if ($kontovaluta[$x]) {
					$tmp = $periodesum[$x]; #*100/$kontokurs[$x];
					$title = "$valname[$x] " . dkdecimal($periodesum[$x] / $kontokurs[$x] * 100, 2) . " Kurs: " . dkdecimal($kontokurs[$x], 2);
				} else {
					$tmp = $periodesum[$x];
					$title = NULL;
				}
				print "<td align=\"right\" title=\"$title\">" . dkdecimal($tmp, 2) . "</td>";
				fwrite($csv, "\"" . dkdecimal($tmp, 2) . "\";");
				if ($kontovaluta[$x]) {
					$tmp = $aarsum[$x] * 100 / $kontokurs[$x];
					$title = "$valname[$x] " . dkdecimal($aarsum[$x] / $kontokurs[$x] * 100, 2) . " Kurs: " . dkdecimal($kontokurs[$x], 2);
				} else {
					$tmp = $aarsum[$x];
					$title = NULL;
				}
				if ($lastYear) {
					$tmp = dkdecimal($lastYearYear[$x], 2); #aar til dato
				} else {
					$tmp = dkdecimal($aarsum[$x], 2);
				}
				print "<td align=\"right\" title=\"$title\">" . $tmp . "</td>"; #20210317
				fwrite($csv, "\"" . $tmp . "\";");
				if ($rapportart == 'budget') {
					if ($kontovaluta[$x] && $aarsum[$x]) {
						$tmp = (($periodesum[$x] - $aarsum[$x]) * 100 / $aarsum[$x]) * 100 / $kontokurs[$x];
						$title = "$valname[$x]  " . dkdecimal($periodesum[$x], 2) . " Kurs: " . dkdecimal($kontokurs[$x], 2);
					} elseif ($aarsum[$x]) {
						$tmp = ($periodesum[$x] - $aarsum[$x]) * 100 / $aarsum[$x];
						$title = NULL;
					} else {
						$tmp = "--";
					}
					print "<td align=\"right\">" . dkdecimal($tmp, 2) . "%</td>"; #afvigelse fra budget
					fwrite($csv, "\"" . dkdecimal($tmp, 2) . "\"");
				}
				print "</tr>";
				fwrite($csv, "\n");
			}
		}
	}
	fclose($csv);
	print "<tr><td colspan=\"$cols6\"><hr></td></tr>";
	print "</tbody></table>";
	print "</div>"; // close scrollable overflow wrapper

	if ($menu == 'T') {
		include_once(__DIR__ . '/../../includes/topmenu/footer.php');
	} else {
		include_once(__DIR__ . '/../../includes/oldDesign/footer.php');
	}
	print "<!--Function regnskab slut-->\n";
}
#################################################################################################

/**
 * The side of the statement each line of a chart of accounts is on, for Resultat, Resultat/budget, Resultat/sidste år
 * and Balance on a chart without a Sideskift account (kontotype X). With a Sideskift account finans/rapport.php splits
 * the chart by account number around it; without one regnskab() splits it by account type:
 * - a Drift account (D) is on the result side, 'D'; a Status account (S) and a Resultat account (R, the year's result
 *   in the equity) are on the balance side, 'S';
 * - a sum account (Z) is on the side of the D, S and R accounts it adds up, those numbered from its fra_kto up to but
 *   not including its own number, as regnskab() sums them. A sum that adds up accounts of both sides:
 *   - whose range starts at the first of them, as each sum of the standard chart starts at its group's first account,
 *     is on the side of that account, so accounts numbered later in the group do not take it along, however many there
 *     are (e.g. 7450 Leverandører over 7440 and the D accounts 7441 and 7445, or 3820 Andre skatter and 4999 Årets
 *     resultat with S accounts 3815 and 3816);
 *   - whose range starts before the first of them, e.g. at its heading as in importfiler/kontoplan2.txt, is on the side
 *     of most of them, as that first account may be one numbered before the group's own (e.g. 59999 AKTIVER IALT from
 *     50000 with a D account 50500 before 50800);
 *   - that adds up at least half of the accounts of each side (e.g. a Balancekontrol over the whole chart), wherever
 *     its range starts, or that starts before the first of them and adds up as many of each side, goes by its place in
 *     the chart instead: it is on the side of the first account or settled sum after it, or, when none follows, of the
 *     last one before it;
 * - a heading (H) is on the side of the D, S and R accounts between it and the next heading. When they are of both
 *   sides, it is on the side of the first sum among them that has one, the sum that closes its group, so accounts
 *   numbered among the other side's accounts do not take it along; without such a sum, on the side of most of them.
 *   With as many of each, or none, it is on the side of the first line after it that has a side;
 * - every other line, a sum that adds up no D, S or R account or a line of another type, is on the side of the first
 *   line after it that has a side, and a line after the last of those is on the side of that last one. In a chart
 *   without D, S and R accounts no line has a side, ''.
 *
 * @param array<int, int|float> $kontonr the chart in account number order, as regnskab() reads it
 * @param array<int, string|null> $kontotype the account types, with the keys of $kontonr
 * @param array<int, int|float> $fra_kto the first account each sum account adds up, with the keys of $kontonr
 * @return array<int, string> 'D', 'S' or '' for each key of $kontonr, in its order
 */
function regnskab_kontoside($kontonr, $kontotype, $fra_kto) {
	$typeSide = array('D' => 'D', 'S' => 'S', 'R' => 'S');
	$order = array_keys($kontonr);
	$lines = count($order);
	// The D, S and R accounts by their type.
	$account = array();
	$total = array('D' => 0, 'S' => 0);
	foreach ($order as $x) {
		$account[$x] = $typeSide[(string)$kontotype[$x]] ?? '';
		if ($account[$x]) {
			$total[$account[$x]]++;
		}
	}
	$own = $account;
	// A sum goes with the accounts it adds up ('' when it adds up none). Over both sides it goes with the first of them
	// when its range starts at that account, the one its group starts with, and with most of them when its range starts
	// before it (at its heading). One that adds up half of each side's accounts or more, or that starts before its first
	// account and adds up as many of each side, is placed below.
	$byPlace = array();
	foreach ($order as $i => $x) {
		if ($kontotype[$x] != 'Z') {
			continue;
		}
		$found = array('D' => 0, 'S' => 0);
		$first = '';
		$firstNr = 0;
		foreach ($order as $y) {
			if ($account[$y] && $fra_kto[$x] <= $kontonr[$y] && $kontonr[$y] < $kontonr[$x]) {
				$found[$account[$y]]++;
				if (!$first) {
					$first = $account[$y];
					$firstNr = $kontonr[$y];
				}
			}
		}
		if (!$found['D'] || !$found['S']) {
			$own[$x] = $first;
		} elseif ($found['D'] * 2 >= $total['D'] && $found['S'] * 2 >= $total['S']) {
			$byPlace[] = $i;
		} elseif ($firstNr == $fra_kto[$x]) {
			$own[$x] = $first;
		} elseif ($found['D'] != $found['S']) {
			$own[$x] = ($found['D'] > $found['S']) ? 'D' : 'S';
		} else {
			$byPlace[] = $i;
		}
	}
	// Such a sum takes the side of the first line after it that has one so far, or else of the last one before it.
	$settled = $own;
	foreach ($byPlace as $i) {
		$side = '';
		for ($j = $i + 1; $j < $lines && !$side; $j++) {
			$side = $settled[$order[$j]];
		}
		for ($j = $i - 1; $j >= 0 && !$side; $j--) {
			$side = $settled[$order[$j]];
		}
		$own[$order[$i]] = $side;
	}
	// A heading goes with the accounts up to the next heading. Over both sides it goes with the first sum among them that
	// has a side, the one that closes its group, or without one with most of the accounts; with as many of each, or
	// none, it is left to the next step.
	foreach ($order as $i => $x) {
		if ($kontotype[$x] != 'H') {
			continue;
		}
		$found = array('D' => 0, 'S' => 0);
		$sum = '';
		for ($j = $i + 1; $j < $lines && $kontotype[$order[$j]] != 'H'; $j++) {
			$y = $order[$j];
			if ($account[$y]) {
				$found[$account[$y]]++;
			} elseif (!$sum && $kontotype[$y] == 'Z') {
				$sum = $own[$y];
			}
		}
		if ($found['D'] && $found['S'] && $sum) {
			$own[$x] = $sum;
		} elseif ($found['D'] != $found['S']) {
			$own[$x] = ($found['D'] > $found['S']) ? 'D' : 'S';
		}
	}
	// A line without a side of its own takes the side of the first line after it that has one.
	$after = array();
	$next = '';
	foreach (array_reverse($order) as $x) {
		if ($own[$x]) {
			$next = $own[$x];
		}
		$after[$x] = $next;
	}
	// A line after the last of those takes the side of that last one.
	$kontoside = array();
	$previous = '';
	foreach ($order as $x) {
		if ($own[$x]) {
			$previous = $own[$x];
		}
		$kontoside[$x] = $after[$x] ? $after[$x] : $previous;
	}
	return $kontoside;
}
?>
