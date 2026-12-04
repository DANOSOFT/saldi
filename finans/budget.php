<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// -------------finans/budget.php ----------- ver 5.1.1 --- 2026.12.04 ---
//                           LICENSE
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
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------------
//
// 20130210 -Break ændret til break 1
// 20140909 - Dubletter i regnskab saldi_660  
// 20140923 - Definerer $MD som array da den bruges både som en og 2 dimentionelt. Følge af 20140909
// 20141007 - Definerer $id & $amount som arrays da de bruges både som en og 2 dimentionelt. Følge af 20140909
// 20141219 - rettelse til 20141007 - $id & $amount skal ikke devineres som arrays ved "udflyld med sidste års tal".
// 20150622 CA  Budgetdata kan hentes som CSV-fil. 
// 21081121 PHR Oprydning udefinerede variabler.
// 20181217 msc Design tilrettelse
// 20181221 MSC Rettet topmenu design til
// 20190216 PHR	Ændret csv til ISO-8859-1.
// 20210312 LOE Translated the former Danish text here to English and Applied findtekst function to this and the menu items
// 20220926 MSC Removed a 2 number in title for budget
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20260601 PHR inserted (float) before Round()
// 20261030 CDX/PHR Make Enter save the budget instead of filling it with last year's figures.
// 20261030 CDX/NTR Cast budget IDs to int and replace if_isset calls with ifset.
//                  Read posted IDs safely and initialize the ID grid independently of duplicate cleanup, including when filling from last year's figures.
// 20261030 CDX/NTR Reject saves with missing budget dimensions before any includes or database writes.
// 20261030 CDX/NTR Keep the default Save button rendered off-screen for old Internet Explorer.
// 20261105 CL/LH Gem posts the grid (kontonr, amount and id of every cell) as one field, budget_grid, through a script below the form.
//                Every account posted 25 fields, so a chart of more than about 40 open accounts passed PHP's max_input_vars (1000).
//                PHP then dropped the rest of the post with the Gem at its end, and the page came back unsaved without a word.
//                A grid post that lost its Gem that way is refused like an incomplete save, and the insert escapes the account number.
// 20261113 CL/ASR The Hjælp cell is hidden (the top bar has Hjælp); it stays in the page for the tour.
// 20261118 CL/MMR SST-1034 The Hjælp button now opens a guide to the page; before, it did nothing.
//                 «Udfyld med sidste års tal» is explained and asks before it replaces figures.
//                 The percent accepts a decimal comma.
// 20261130 CL/MMR SST-1034 A percent that is not a number (fx «+ 10,5») stops the fill instead of filling with 0 %.
//                 The fill question and hints keep their text on ISO-8859-1 accounts.
//                 A «%s» typed into the hint translation can no longer stop the page.
//                 Hjælp asks first when figures are not saved.
//                 The arrow keys move the cursor in a field instead of the guide.
//                 A refused fill keeps the typed month figures and shows its message in the page.
//                 Gem and that page read the amounts with the same function, budgetRowAmounts().
// 20261203 CL/MMR SD-838 A «Resultat/budget» button next to Budget opens that report for the budget's fiscal year.
//                 It posts the report form the way Finans → Rapporter fills it in, built by budgetReportFields().
// 20261204 CL/LH Merge of master into #1199: a refused fill (SST-1034) reads the posted month figures from budget_grid, which the script below the form sends in place of the grid's own fields (20261105).
//                Before, the figures typed before a refused fill were lost on screen.
//
// The script below the form sends the grid as one JSON field; without the script it comes as the form's own fields.
$budgetGrid=isset($_POST['budget_grid']) ? json_decode((string) $_POST['budget_grid'], true) : $_POST;
// A save needs both counts and a grid that can be read. A post of the grid with neither Gem nor Udfyld was cut short by
// PHP's max_input_vars before the Gem at the end of the form: it is refused too, instead of drawing the page as if saved.
$budgetFormPost=isset($_POST['gem']) || isset($_POST['kontonr']) || isset($_POST['budget_grid']);
if (!isset($_POST['udfyld']) && $budgetFormPost && (!isset($_POST['gem'], $_POST['kontoantal'], $_POST['maanedantal']) || !is_array($budgetGrid))) {
	http_response_code(400);
	exit('Budget submission is incomplete. Reload the page and try again.');
}

@session_start();
$s_id=session_id();
$css="../css/standard.css";
		
$modulnr=4;	
$title="Budget";

$linjebg=$returside=NULL;
		
include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/finansfunk.php");
include("../includes/topline_settings.php");
include("../includes/grid.php");

include_once '../includes/oldDesign/header.php';

/**
 * The amounts Gem stores for one account row of the posted form. Gem and the redisplay after a refused fill both
 * use this, so the total and the CSV file shown then match what the next Gem stores.
 * A first month ending in «*» (fx «5000*») gives every month that amount. A comma in the last four characters,
 * but not as the first of them, is a decimal comma (usdecimal()); otherwise the text is cast to float.
 *
 * @param mixed $row The posted amount[x] row: month number => typed text.
 * @param int $maanedantal Number of months in the fiscal year.
 * @return array<int, float> Month number (1..$maanedantal) => amount rounded to whole kroner.
 */
function budgetRowAmounts($row, $maanedantal) {
	if (!is_array($row)) $row=array();
	$amounts=array();
	$setall=NULL;
	for ($z=1;$z<=$maanedantal;$z++) {
		$value=isset($row[$z]) ? $row[$z] : 0;
		if ($z==1 && substr($value,-1)=='*') {
			$setall=str_replace('*','',$value);
		}
		if ($setall || $setall=='0') $value=$setall;
		$tmp=substr($value,-4);
		if (strpos($tmp,",")) $value=usdecimal($value);
		$amounts[$z]=round((float)$value, 0);
	}
	return $amounts;
}

/**
 * The fields the «Resultat/budget» button posts to rapport.php (SD-838).
 * They open that report for the budget's fiscal year, from its first to its last month and over all accounts:
 * the values Finans → Rapporter fills in by default. The filters the report form can show (department, employee,
 * project) are sent empty, which means all of them, as on that form.
 * rapport.php only runs a report from a POST with submit, so the button cannot be a plain link.
 *
 * @param int $regnaar The fiscal year the budget page shows (grupper art 'RA' kodenr).
 * @param int $startaar First calendar year of the fiscal year (box2).
 * @param int $startmaaned First month of the fiscal year, 1-12 (box1).
 * @param int $slutaar Last calendar year of the fiscal year (box4).
 * @param int $slutmaaned Last month of the fiscal year, 1-12 (box3).
 * @return array{
 *   rapportart: string,   Always 'budget' (Resultat/budget).
 *   regnaar: string,      $regnaar.
 *   maaned_fra: string,   '<startaar>|<startmaaned>', the first month of the fiscal year (rapport.php splits it).
 *   dato_fra: string,     '1'.
 *   maaned_til: string,   '<slutaar>|<slutmaaned>', the last month of the fiscal year.
 *   dato_til: string,     '31'; the report moves it back to the month's last day.
 *   konto_fra: string,    '', from the first account.
 *   konto_til: string,    '', to the last one; rapport.php stops a budget report before the Sideskift account.
 *   afd: string,          '', all departments.
 *   ansat_fra: string,    '', all employees.
 *   ansat_til: string,    ''.
 *   projekt_fra: string,  '', all projects.
 *   projekt_til: string,  ''.
 *   submit: string,       'OK': rapport.php runs the report instead of showing its front page.
 * } The fields in the order the form prints them.
 */
function budgetReportFields($regnaar, $startaar, $startmaaned, $slutaar, $slutmaaned) {
	return array(
		'rapportart'  => 'budget',
		'regnaar'     => (string) (int) $regnaar,
		'maaned_fra'  => (int) $startaar . '|' . (int) $startmaaned,
		'dato_fra'    => '1',
		'maaned_til'  => (int) $slutaar . '|' . (int) $slutmaaned,
		'dato_til'    => '31',
		'konto_fra'   => '',
		'konto_til'   => '',
		'afd'         => '',
		'ansat_fra'   => '',
		'ansat_til'   => '',
		'projekt_fra' => '',
		'projekt_til' => '',
		'submit'      => 'OK',
	);
}

if (!isset($_POST['udfyld']) && isset($_POST['gem'])) {
	$kontoantal=$_POST['kontoantal'];
	$maanedantal=$_POST['maanedantal'];
	$kontonr=if_array($budgetGrid, 'kontonr');
	$amount=if_array($budgetGrid, 'amount');
	for ($x=1;$x<=$kontoantal;$x++) {
		$rowAmounts=budgetRowAmounts(ifset($amount, [$x], array()), $maanedantal);
		for ($z=1;$z<=$maanedantal;$z++) {
			$b_id=(int) ifset($budgetGrid, ['id',$x,$z], 0);
			$tal=$rowAmounts[$z];
			if ($b_id) {
				db_modify("update budget set amount='$tal' where id='$b_id'",__FILE__ . " linje " . __LINE__);
			} elseif ($tal) {
				$qtxt="insert into budget(regnaar,kontonr,md,amount) values ($regnaar,'".db_escape_string($kontonr[$x])."','$z','$tal')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
	}
	db_modify("delete from budget where amount = 0",__FILE__ . " linje " . __LINE__);
}

$icon_regnskab = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#ffffff"><path d="M319-250h322v-60H319v60Zm0-170h322v-60H319v60ZM220-80q-24 0-42-18t-18-42v-680q0-24 18-42t42-18h361l219 219v521q0 24-18 42t-42 18H220Zm331-554v-186H220v680h520v-494H551ZM220-820v186-186 680-680Z"/></svg>';
$help_icon = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#FFFFFF"><path d="M478-240q21 0 35.5-14.5T528-290q0-21-14.5-35.5T478-340q-21 0-35.5 14.5T428-290q0 21 14.5 35.5T478-240Zm-36-154h74q0-33 7.5-52t42.5-52q26-26 41-49.5t15-56.5q0-56-41-86t-97-30q-57 0-92.5 30T342-618l66 26q5-18 22.5-39t53.5-21q32 0 48 17.5t16 38.5q0 20-12 37.5T506-526q-44 39-54 59t-10 73Zm38 314q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>';
$icon_budget = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#ffffff"><path d="M560-440q-50 0-85-35t-35-85q0-50 35-85t85-35q50 0 85 35t35 85q0 50-35 85t-85 35ZM280-320q-33 0-56.5-23.5T200-400v-320q0-33 23.5-56.5T280-800h560q33 0 56.5 23.5T920-720v320q0 33-23.5 56.5T840-320H280Zm80-80h400q0-33 23.5-56.5T840-480v-160q-33 0-56.5-23.5T760-720H360q0 33-23.5 56.5T280-640v160q33 0 56.5 23.5T360-400Zm440 240H120q-33 0-56.5-23.5T40-240v-440h80v440h680v80ZM280-400v-320 320Z"/></svg>';
$icon_report = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#ffffff"><path d="M640-160v-280h160v280H640Zm-240 0v-640h160v640H400Zm-240 0v-440h160v440H160Z"/></svg>';

$udfyld=ifset($_POST, ['udfyld'], '');
$procentInput=trim((string) ifset($_POST, ['procent'], ''));
// Danish users type «10,5»: the comma is the decimal separator here, so 10,5 % stays 10,5 % (it became 10 before).
// Anything else that is not a plain number (fx «+ 10,5») stops the fill: a (float) cast would make it 0 %.
$procentValid=($procentInput === '' || preg_match('/^[+-]?[0-9]+([.,][0-9]+)?$/', $procentInput));
$procent=$procentValid ? (float) str_replace(',', '.', $procentInput) : 0;
// A refused fill shows the month figures as they were posted (not saved), with a message by the percent field.
$fillRejected=($udfyld && !$procentValid);
$postedByKonto=array();
if ($fillRejected) {
	$udfyld='';
	// The script below the form posts the grid as budget_grid; $budgetGrid is that grid, or $_POST without the script.
	$postedKontonr=if_array($budgetGrid, 'kontonr');
	$postedAmount=if_array($budgetGrid, 'amount');
	if (is_array($postedKontonr) && is_array($postedAmount)) {
		foreach ($postedKontonr as $postedX => $postedKonto) {
			if (isset($postedAmount[$postedX]) && is_array($postedAmount[$postedX])) {
				$postedByKonto[trim((string) $postedKonto)]=$postedAmount[$postedX];
			}
		}
	}
}
$plusminus=ifset($_POST, ['plusminus']);

$query = db_select("select * from grupper where kodenr='$regnaar' and art='RA'",__FILE__ . " linje " . __LINE__);
$r = db_fetch_array($query);
$beskrivelse[0]=$r['beskrivelse'];
$startmaaned=$r['box1'];
$startaar=$r['box2'];
$slutmaaned=$r['box3'];
$slutaar=$r['box4'];
$slutdato=31;
$filnavn="../temp/$db/budget_".$startaar.$startmaaned."-".$slutaar.$slutmaaned."_".$bruger_id.".csv"; # 20150622 del 1 start
$fp=fopen($filnavn,"w"); # 20150622 del 1 slut
		

$x=0;
$md=array(); #20140923
$q=db_select("select id,amount,md,kontonr from budget where regnaar='$regnaar' order by kontonr,md,id",__FILE__ . " linje " . __LINE__); #20140909
while ($r=db_fetch_array($q)) {
	$b_id=(int) $r['id'];
	$md[$x]=$r['md'];
	$kontonr[$x]=$r['kontonr'];
	if ($x && $md[$x]==$md[$x-1] && $kontonr[$x]==$kontonr[$x-1]) db_modify("delete from budget where id = '$b_id'",__FILE__ . " linje " . __LINE__);
	$x++;
}
print "<tr><td height='25' align='center' valign='top'>";
print "<table width='100%' align='center' border='0' cellspacing='2' cellpadding='0'><tbody>";
print "<td width='75%' style='$topStyle' align='left'><table border='0' cellspacing='2' cellpadding='0'><tbody>";

print "<td id='budget-regnskab-link' width='200px' align='center'>
    <a href='regnskab.php?returside=$returside'>
    <button class='headerbtn' style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">
    $icon_regnskab ".findtekst('849|Regnskab', $sprog_id)."
    </button></a></td>";

print "<td>&nbsp;</td>";

print "<td width='200px' align='center'>
    <button class='headerbtn' style='$butDownStyle; width:100%'>
    $icon_budget Budget
    </button></td>";

print "<td>&nbsp;</td>";

// SD-838: the report Resultat/budget for this budget, see budgetReportFields(). A form of its own, outside the budget form.
// The button has no type attribute, like the Regnskab tab: it still submits its form, and online.php's
// button[type="submit"] rule would otherwise paint it in the bar's colour instead of the tab colour.
print "<td id='budget-report-link' width='200px' align='center'>";
print "<form name='budgetreport' action='rapport.php' method='post' style='margin:0'>";
foreach (budgetReportFields($regnaar, $startaar, $startmaaned, $slutaar, $slutmaaned) as $fieldName => $fieldValue) {
	print "<input type='hidden' name='$fieldName' value='" . htmlspecialchars($fieldValue, ENT_QUOTES) . "'>";
}
print "<button class='headerbtn' style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">
    $icon_report ".findtekst('519|Resultat/budget', $sprog_id)."
    </button></form></td>";

print "</tbody></table></td>";

print "<td id='tutorial-help' hidden width='5%' style='$buttonStyle'>
    <button class='center-btn' style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">
    $help_icon ".findtekst('2564|Hjælp', $sprog_id)."
    </button></td>";

print "</tbody></table></td></tr>";
print "</tbody></table>";

while (!checkdate($slutmaaned, $slutdato, $slutaar)) {
#echo "$slutdato, $slutmaaned, $slutaar	";				
	$slutdato=$slutdato-1;
	if ($slutdato<28) break 1;
}
#echo "slutdato $slutdato<br>";		
$regnstart = $startaar. "-" . $startmaaned . "-" . '01';
$regnslut = $slutaar . "-" . $slutmaaned . "-" . $slutdato;

$md=array(); #20140923
$tmpaar=$startaar;
$md[1][0]=$startmaaned;
$md[1][1]=$regnstart;
$md[1][2]=0;
$x=1;

while ($md[$x][1]<$regnslut) {
	$x++;
	$md[$x][0]=$md[$x-1][0]+1;
	if ($md[$x][0]>12) {
		$tmpaar++;
		$md[$x][0]=1;
	}
	if ($md[$x][0]<10) $tmp="0".$md[$x][0];
	else $tmp=$md[$x][0];
	$md[$x][1]=$tmpaar. "-" .$tmp."-01"; 
	$md[$x][2]=0;
}

if ($udfyld) {

	$tmpaar=$startaar-1;
	$prestart = $startaar-1 . "-" . $startmaaned . "-" . '01';
	$preslut = $slutaar-1 . "-" . $slutmaaned . "-" . $slutdato;
	$md[1][0]=$startmaaned;
	$md[1][1]=$prestart;
	$md[1][2]=0;
	$x=1;
	while ($md[$x][1]<$preslut) {
		$x++;
		$md[$x][0]=$md[$x-1][0]+1;
		if ($md[$x][0]>12) {
			$tmpaar++;
			$md[$x][0]=1;
		}
		if ($md[$x][0]<10) $tmp="0".$md[$x][0];
		else $tmp=$md[$x][0];
		$md[$x][1]=$tmpaar. "-" .$tmp."-01"; 
		$md[$x][2]=0;
	}
}
#echo $md[1][0];
#echo $md[1][1];
#echo $md[1][2];
#echo "<br>";
$maanedantal=$x-1;

$x=0;
$qtxt="select * from kontoplan where regnskabsaar='$regnaar' and lukket != 'on' order by kontonr";
$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$x++;
	$konto_id[$x]=$r['id'];
	$kontonr[$x]=trim($r['kontonr']);
	$kontotype[$x]=$r['kontotype'];
	$beskrivelse[$x]=$r['beskrivelse'];
	$fra_kto[$x]=$r['fra_kto'];
		
	if ($udfyld && ($kontotype[$x]=='D' || $kontotype[$x]=='S')) {
		$qtxt="select * from transaktioner where transdate>='$prestart' and transdate<='$preslut' and kontonr='$kontonr[$x]' order by transdate";
		$q2 = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r2 = db_fetch_array($q2)) {
		 	for ($y=1; $y<=$maanedantal; $y++) {
				if (!isset($amount[$x][$y])) $amount[$x][$y]=0;
				if (($md[$y][1]<=$r2['transdate'])&&($md[$y+1][1]>$r2['transdate'])) {
			 		$md[$y][2]+=afrund($r2['debet'],0)-afrund($r2['kredit'],0);
					$amount[$x][$y]+=afrund($r2['debet'],0)-afrund($r2['kredit'],0);
				}
			}
		}
	}
}

$kontoantal=$x;

$id=array();
if (!$udfyld) {
	$amount=array(); #20141007
}
for ($x=1; $x<=$kontoantal; $x++) {
	$q=db_select("select id,amount,md from budget where regnaar='$regnaar' and kontonr='$kontonr[$x]' order by md",__FILE__ . " linje " . __LINE__);
	$b=0;
	while ($r=db_fetch_array($q)) {
		$b=$r['md'];
		$id[$x][$b]=$r['id'];
		if (!$udfyld) $amount[$x][$b]=$r['amount'];
	}
}
// Refused fill: the posted month figures replace the saved ones on screen. $amountShown keeps the text exactly as
// typed (fx «5000* » with its space, which Gem does not read as «*»). $amount gets what the next Gem would store
// from this form, via budgetRowAmounts(), for the total and the CSV file.
$amountShown=array();
for ($x=1; $x<=$kontoantal; $x++) {
	if (!isset($postedByKonto[$kontonr[$x]])) continue;
	$formRow=array();
	for ($z=1; $z<=$maanedantal; $z++) {
		if (isset($postedByKonto[$kontonr[$x]][$z]) && !is_array($postedByKonto[$kontonr[$x]][$z])) {
			$amountShown[$x][$z]=(string) $postedByKonto[$kontonr[$x]][$z];
			$formRow[$z]=$amountShown[$x][$z];
		} else {
			$formRow[$z]=ifset($amount, [$x,$z], 0);
		}
	}
	try {
		$amount[$x]=budgetRowAmounts($formRow, $maanedantal);
	} catch (TypeError $e) {
		// Text Gem cannot read either (fx «a,bc»): the fields still show it, the total counts it as 0.
		for ($z=1; $z<=$maanedantal; $z++) $amount[$x][$z]=0;
	}
}

$query = db_select("select * from grupper where kodenr='$regnaar' and art='RA'",__FILE__ . " linje " . __LINE__);
$r = db_fetch_array($query);
$startmaaned=$r['box1']*1;
$startaar=$r['box2']*1;
$slutmaaned=$r['box3']*1;
$slutaar=$r['box4']*1;
$slutdato=31;
$regnskabsaar=$r['beskrivelse'];

while (!checkdate($slutmaaned,$slutdato,$slutaar)){
	$slutdato=$slutdato-1;
	if ($slutdato<28)break 1;
}

$regnstart = $startaar. "-" . $startmaaned . "-" . '01';
$regnslut = $slutaar . "-" . $slutmaaned . "-" . $slutdato;

// print "<tr><td valign=\"top\"> ";
// if ($menu=='T') {
// } else {
// 	print "<table width=100% cellpadding=\"0\" cellspacing=\"1px\" border=\"0\" valign = \"top\" align='center'> ";
// }
// print "<tbody>";

print "<style>
.budget-wrapper {
    height: calc(100vh - 50px);
    width: 100%;
    overflow: auto;
    position: relative;
}
.budget-wrapper table {
    border-collapse: collapse;
    width: 100%;
}
.budget-wrapper table thead {
    position: sticky;
    top: 0;
    z-index: 10;
    background-color: #f4f4f4;
}
.budget-wrapper table thead td {
    /* border-bottom: 2px solid #ddd; */
    background-color: #f4f4f4;
    padding: 8px;
}
.budget-wrapper table tbody tr:nth-child(2n) {
    background-color: #e0e0f0;
}
.budget-wrapper table tbody tr:hover {
    background-color: #f9f9f9;
}
.headerbtn, .center-btn {
    display: flex;
    align-items: center;
    text-decoration: none;
    gap: 5px;
}

.budget-wrapper table tfoot {
    position: sticky;
    bottom: 0;
    z-index: 10;
    background-color: #f4f4f4;
    border-top: 2px solid #ddd;
}
</style>";

print "<div class='budget-wrapper' id='budget-wrapper'>";
print "<form name=budget action='budget.php?regnaar=$regnaar&returside=$returside' method=post>";
// The first submit button makes Enter save the budget.
// Keep it rendered off-screen for very old Internet Explorer versions, and out of the tab order.
print "<button type='submit' name='gem' value='1' tabindex='-1' aria-hidden='true' style='position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden;'></button>";
print "<table width='100%' cellpadding='0' cellspacing='1px' border='0' valign='top'>";
print "<thead>";
// json_encode() and htmlspecialchars() need the page's encoding: an ISO-8859-1 account would otherwise get an empty question and tooltip.
$htmlCharset = ($db_encode == 'UTF8') ? 'UTF-8' : 'ISO-8859-1';
$fillHint = findtekst('budget.fill.hint|Henter sidste års bogførte tal for hver konto og måned og lægger procenten til (+) eller trækker den fra (-). Tallene i felterne bliver erstattet. Intet gemmes, før du trykker Gem.', $sprog_id);
$fillConfirm = findtekst_utf8('budget.fill.confirm|Tallene i felterne bliver erstattet med sidste års tal. Konti uden tal sidste år bliver tomme, og når du trykker Gem, slettes deres gemte budget. Vil du fortsætte?', $sprog_id);
$fillInvalidPercent = findtekst_utf8('budget.fill.invalid_percent|Skriv procenten som et tal, fx 10 eller 10,5. Tallene er ikke ændret.', $sprog_id);
print "<tr><td><br></td><td id='budget-fill' colspan=15 title=\"".htmlspecialchars($fillHint, ENT_QUOTES, $htmlCharset)."\">".findtekst(806, $sprog_id)." ";
print "<select class=\"inputbox\" NAME=\"plusminus\">";
if ($plusminus) print "<option value=\"$plusminus\">$plusminus</option>";
if ($plusminus != "+") print "<option value=\"+\">+</option>";
if ($plusminus != "-") print "<option value=\"-\">-</option>";
print "</select>";
// A rejected percent is shown as typed, so it can be corrected.
$procentShown = $procentValid ? str_replace('.', ',', (string) $procent) : htmlspecialchars($procentInput, ENT_QUOTES, $htmlCharset);
print " &nbsp;<input class=\"inputbox\" type=\"text\" style=\"text-align:right\" size=2 name=\"procent\" value=\"$procentShown\">% &nbsp;";
if ($fillRejected) {
	// Printed in the page, not alert(): the message must also show without JavaScript.
	print "<span id='budget-fill-error' style='color:#c00000; font-weight:bold;'>".htmlspecialchars(findtekst('budget.fill.invalid_percent|Skriv procenten som et tal, fx 10 eller 10,5. Tallene er ikke ændret.', $sprog_id), ENT_QUOTES, $htmlCharset)."</span> &nbsp;";
}
// Ask before replacing figures, but only when a month field holds a figure (an empty budget has nothing to lose).
print "<input class='button blue small' type=submit name=udfyld value=OK onclick=\"return budgetConfirmFill(this.form, ".htmlspecialchars(json_encode($fillConfirm), ENT_QUOTES).", ".htmlspecialchars(json_encode($fillInvalidPercent), ENT_QUOTES).");\">";

print "</td></tr>";
print "<tr>";
print "<td><b>".findtekst(804, $sprog_id)."</b></td>";
print "<td><b>".findtekst(805, $sprog_id)."</b></td>";
$budget_csvdata="\"Kontonr\";\"Kontonavn\";";
$budget_csvdata.=periodeoverskrifter($maanedantal, $startaar, $startmaaned, 1, "regnskabsmaaned", $regnskabsaar);
print "<td align=right><b> I alt</b></td>";
$budget_csvdata.="\"I alt\"\n";
print "</tr>";
print "</thead>";
print "<tbody>";
// print "<tr><td><b>".findtekst(804, $sprog_id)."</b></td> ";
// print "<td><b>".findtekst(805, $sprog_id)."</b></td> ";
// ##print "<td title=\"Ved regnskabs&aring;rets begyndelse. De fleste overf&oslash;rt fra regnskabet &aring;ret f&oslash;r.\" align=right><b> Primo</a></b></td> ";
// #for ($z=1; $z<=$maanedantal; $z++) {
// #	print "<td width=20 title=\"$z. regnskabsm&aring;ned\"><b> MD_$z<b><br></td>";
// #}
// $budget_csvdata="\"Kontonr\";\"Kontonavn\";"; # 20150622 del 2 start
// $budget_csvdata.=periodeoverskrifter($maanedantal, $startaar, $startmaaned, 1, "regnskabsmaaned", $regnskabsaar);
// print "<td align=right><b> I alt</a></b></td> "; 
// $budget_csvdata.="\"I alt\"\n"; # 20150622 del 2 slut
// print "</tr>";

$y='';
$firstAmountShown = false;
for ($x=1; $x<=$kontoantal; $x++){
	$budget_csvdata.="\"$kontonr[$x]\";\"$beskrivelse[$x]\";"; #20150622
	print "<input type=\"hidden\" name=\"kontonr[$x]\" value=\"$kontonr[$x]\">";
	if ($linjebg!=$bgcolor){$linjebg=$bgcolor; $color='#000000';}
	else {$linjebg=$bgcolor5; $color='#000000';}
	print "<tr bgcolor=$linjebg>";
	if ($kontotype[$x]=='H') {
		print "<td><b>$kontonr[$x]<br></b></td>";
		print "<td colspan=15><b>$beskrivelse[$x]<br></b></td>";
	} elseif ($kontotype[$x]!='Z') {
#		if ($kontotype[$x]!='Z') {$link="<a href=kontospec.php?kontonr=$kontonr[$x]&month=";}
#		else {$link='';}
		print "<td>$kontonr[$x]<br></td>";
		print "<td>$beskrivelse[$x]<br></td>";
		$ultimo[$x]=0;
#		print "<td align=right>$tal<br></td>";
		for ($z=1; $z<=$maanedantal; $z++) {
			if (!isset($amount[$x][$z])) $amount[$x][$z]=0;
			if (!isset($id[$x][$z])) $id[$x][$z]=0;
			if ($kontotype[$x]!='Z') {
				if ($udfyld) {
					$tmp=afrund($amount[$x][$z]*$procent/100,0);
					if ($plusminus == "+") $amount[$x][$z]=afrund($amount[$x][$z]+$tmp,0);
					else $amount[$x][$z]=afrund($amount[$x][$z]-$tmp,0);
				}
				$tal=$amount[$x][$z];
				$ultimo[$x]+=$tal;
				if (!$tal) $tal="";
				$talShown = isset($amountShown[$x][$z]) ? htmlspecialchars($amountShown[$x][$z], ENT_QUOTES, $htmlCharset) : $tal;
				// Plain replace, not sprintf(): an edited translation with two «%s» would stop the page.
				($z==1)?$title=str_replace('%s', $kontonr[$x], findtekst('budget.star.hint|Sæt * efter værdien for at få samme beløb i alle felter for konto %s', $sprog_id)):$title=NULL;
				// The guide's «*» step needs exactly one target: the first month field of the first account row.
				$firstAmount = (!$firstAmountShown && $z==1) ? " id='budget-first-amount'" : '';
				if ($firstAmount) $firstAmountShown = true;
				print "<td title=\"".htmlspecialchars((string) $title, ENT_QUOTES, $htmlCharset)."\" align='right'><input$firstAmount type=\"text\" size=\"6\" style=\"text-align:right\" name=\"amount[$x][$z]\" value=\"$talShown\"></td>";
				$tmp=$id[$x][$z];
				print "<input type = \"hidden\" name=\"id[$x][$z]\" value=\"$tmp\">"; 
			}	else print "<td align=right>$tal<br></td>";
			$budget_csvdata.="\"$tal\";"; # 20150622
		}
		print "<td align=right>$ultimo[$x]<br></td>";
		$budget_csvdata.="\"$ultimo[$x]\";"; # 20150622
		$y='';
		print "</tr>";
	} else {
		print "<td>$kontonr[$x]<br></td>";
		print "<td>$beskrivelse[$x]<br></td>";
		$ultimo[$x]=0;
		for ($z=1;$z<=$maanedantal; $z++) {
			if (!isset($amount[$x][$z])) $amount[$x][$z]=0;
			if (!isset($id[$x][$z])) $id[$x][$z]=0;
			$tal=0;
			for ($y=1;$y<$x;$y++) {
				if ($kontonr[$y]>=$fra_kto[$x]) {
					if (!isset($amount[$y][$z])) $amount[$y][$z]=0;
				 	$tal+=$amount[$y][$z];
				}
			}
			print "<td align=right>$tal<br></td>";
			$budget_csvdata.="\"$tal\";"; # 20150622
			$ultimo[$x]+=$tal;
		}
		print "<td align=right>$ultimo[$x]<br></td></tr>";
		$budget_csvdata.="\"$ultimo[$x]\";"; # 20150622
	}
	if ($kontotype[$x]=='H') {$linjebg='#ffffff'; $color='#ffffff';}
	$budget_csvdata.="\n"; # 20150622
}

if ($fp) { # 20150622 del 3 start
	fwrite ($fp, mb_convert_encoding($budget_csvdata, 'ISO-8859-1', 'UTF-8'));
	fclose($fp);
}

// print "<input type='hidden' name='kontoantal' value='$kontoantal'>\n";
// print "<input type='hidden' name='maanedantal' value='$maanedantal'>\n";
// print "<tr>\n";
// print "<td colspan='20'><center><input class='button green medium' style='width:150px;' type='submit' name='gem' value='".findtekst('3|Gem', $sprog_id)."' accesskey='g'>\n</center></td></tr>";  # 20210312
// print "<tr><td colspan='20'><center>".findtekst('807|Hent budget som datafil ved at højreklikke på', $sprog_id)." <a href='".$filnavn."'>".findtekst('809|dette link', $sprog_id)."</a> ".findtekst('808|og vælg &apos;Gem link som ..', $sprog_id)."'</center></td></tr>"; 
// print "</tr>\n";
// print "</form>\n"; # 20150622 del 3 slut

print "</tbody>";
print "<tfoot>";
print "<tr>";
print "<td colspan='20' style='text-align:center; padding:15px;'>";
print "<input type='hidden' name='kontoantal' value='$kontoantal'>\n";
print "<input type='hidden' name='maanedantal' value='$maanedantal'>\n";
print "<input id='budget-save' class='button green medium' style='width:150px;' type='submit' name='gem' value='".findtekst('3|Gem', $sprog_id)."' accesskey='g'>";
print "<br><br>";
print findtekst('807|Hent budget som datafil ved at højreklikke på', $sprog_id)." <a id='budget-csv' href='".$filnavn."'>".findtekst('809|dette link', $sprog_id)."</a> ".findtekst('808|og vælg &apos;Gem link som ..', $sprog_id)."'";
print "</td></tr>";
print "</tfoot>";
####################################################################################################

print "</table>";
print "</form>\n";
// The grid goes as one field, so the post stays a handful of fields however many accounts the chart has (see the save above).
print <<<'JS'
<script>
(function () {
	var form = document.forms.budget;
	if (!form || !window.JSON) { return; }
	form.addEventListener('formdata', function (e) {
		var grid = {kontonr: {}, amount: {}, id: {}}, names = [];
		e.formData.forEach(function (value, name) {
			var m = /^(kontonr|amount|id)\[(\d+)\](?:\[(\d+)\])?$/.exec(name);
			if (!m) { return; }
			names.push(name);
			if (m[3] === undefined) {
				grid[m[1]][m[2]] = value;
			} else {
				grid[m[1]][m[2]] = grid[m[1]][m[2]] || {};
				grid[m[1]][m[2]][m[3]] = value;
			}
		});
		names.forEach(function (name) { e.formData.delete(name); });
		e.formData.append('budget_grid', JSON.stringify(grid));
	});
})();
</script>
JS;
print "</div>";
?>
<script>
// The month fields show figures that are not saved yet: last year's figures after «Udfyld», or the posted figures after a refused fill.
var budgetFilled = <?php print ($udfyld || $fillRejected) ? 'true' : 'false'; ?>;

function budgetConfirmFill(form, question, invalidPercent) {
	// Same rule as the server: empty, or a number with an optional sign and decimal comma or point.
	if (!/^\s*([+-]?[0-9]+([.,][0-9]+)?)?\s*$/.test(form.procent.value)) {
		window.alert(invalidPercent);
		return false;
	}
	var fields = form.querySelectorAll("input[name^='amount[']");
	for (var i = 0; i < fields.length; i++) {
		// A regex, not trim(): trim() is missing in old Internet Explorer, and the form would then fill without asking.
		if (/\S/.test(fields[i].value)) {
			return window.confirm(question);
		}
	}
	return true;
}

function budgetHasUnsaved(form) {
	if (budgetFilled) return true;
	var fields = form.querySelectorAll("input[name^='amount[']");
	for (var i = 0; i < fields.length; i++) {
		if (fields[i].value !== fields[i].defaultValue) return true;
	}
	return false;
}

if (document.addEventListener) {
	// Hjælp restarts the guide by reloading the page, which drops figures that are not saved: ask first.
	// Capture phase on the document, so this runs before the guide's own click handler on #tutorial-help.
	document.addEventListener('click', function (event) {
		var help = document.getElementById('tutorial-help');
		if (!help || !help.contains(event.target)) return;
		if (budgetHasUnsaved(document.forms.budget) && !window.confirm(<?php print json_encode(findtekst_utf8('budget.help.unsaved|Du har tal, der ikke er gemt. Hjælp genindlæser siden, og så går de tabt. Vil du fortsætte?', $sprog_id), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>)) {
			event.stopPropagation();
			event.preventDefault();
		}
	}, true);
	// Left/Right arrow in a field moves the cursor; without this the guide's keydown handler on the document
	// would also jump to the previous or next step.
	document.forms.budget.addEventListener('keydown', function (event) {
		var key = event.key || event.keyCode;
		if ((key === 'ArrowLeft' || key === 'ArrowRight' || key === 37 || key === 39) && /^(INPUT|SELECT|TEXTAREA)$/.test(event.target.tagName)) {
			event.stopPropagation();
		}
	});
}
</script>
<?php
// Guide for the Hjælp button (#tutorial-help): without create_tutorial() the button did nothing.
$steps = array();
$steps[] = array(
	"selector" => "#budget-fill",
	"content" => findtekst('budget.guide.fill|Udfyld med sidste års tal: henter sidste års bogførte tal for hver konto og måned. Vælg + eller - og en procent for at lægge til eller trække fra, og tryk OK. Tallene i felterne bliver erstattet, og konti uden tal sidste år bliver tomme. Intet gemmes, før du trykker Gem, og så slettes det gemte budget på de tomme konti', $sprog_id).".",
);
$steps[] = array(
	"selector" => "#budget-first-amount",
	"content" => findtekst('budget.guide.star|Skriv beløbet for hver måned. Sætter du * efter beløbet i første måned, fx 5000*, får alle måneder for kontoen det beløb, når du trykker Gem', $sprog_id).".",
);
$steps[] = array(
	"selector" => "#budget-save",
	"content" => findtekst('budget.guide.save|Tryk Gem (eller Enter) for at gemme budgettet', $sprog_id).".",
);
$steps[] = array(
	"selector" => "#budget-csv",
	"content" => findtekst('budget.guide.csv|Her kan du hente budgettet som en CSV-fil', $sprog_id).".",
);
$steps[] = array(
	"selector" => "#budget-regnskab-link",
	"content" => findtekst('budget.guide.followup|Følg op på budgettet under Finans → Rapporter → Resultat/budget, som viser resultat, budget og afvigelse pr. konto. Under Regnskab kan du klikke på et kontonummer og se kontoens tal og budget som en graf', $sprog_id).".",
);
include(__DIR__ . "/../includes/tutorial.php");
create_tutorial("budget", $steps);

if ($menu=='T') {
	include_once '../includes/topmenu/footer.php';
} else {
	include_once '../includes/oldDesign/footer.php';
}
?>
