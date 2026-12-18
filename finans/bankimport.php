<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- finans/bankimport.php --- ver 5.1.1 --- 2026.12.18 ---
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
// 20200820 PHR Added recognition of outgoing payments from Cultura Sparebank, Norway 20200820
// 20211107 PHR Added recognition of customer account # when importing bank 20201107
// 20210328 PHR Added recognition of payment ID from Jyske Bank 21210328
// 20210714 LOE Translated some texts 
// 20210916 PHR date recognition of yyyymmdd
// 20211022 PHR url decoding 'beskrivelse' and some improvements for Norway 
// 20220120	PHR Translation of weired charset from Sparebanken Vest,Norway
// 20220421	PHR recognition of payments from Sparebanken Vest,Norway
// 20220531	PHR Added kundenr as select option (Sparebanken Vest,Norway)
// 20220617 PHR Better recognition of date formats
// 20220531	PHR Added 'Modtager konto'
// 20230615	PHR php8
// 20230822 MSC - Copy pasted new design into code
// 20231030	PHR Added 'Saldo'
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20250205 PHR Added "betalt = '0' or " and better recognition of FIK string
// 20250829 PHR	Check for lineshift in description
// 20250918 PHR	More check for lineshift in description
// 20251012 PHR Added Currency
// 20251106 PHR Corrected date error
// 20260311 PHR Corrected decimal error
// 20260320 PHR	Removed 'This didn't work'
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261006 CL/LH SST-838: Decode each bank file line byte by byte (valid UTF-8 kept, other bytes read as Windows-1252)
//                instead of guessing one charset for the whole file, which turned æøå into '?'.
// 20261106 CL/MMR SST-962 The column choices are remembered for every column and per number of columns, not only for the first 8 columns.
//                 A freshly uploaded file shows all its columns at once (bank_import_columns_for_upload()), and the choices are saved before the page prints (bank_import_save_columns()).
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261116 CL/MMR SST-962 Review (CodeRabbit): the preview posts the splitter it was made with (previewSplitter), and the choices are saved for that preview (bank_import_columns_for_post()).
//                 «Vis» with a new splitter saves nothing and shows the choices saved for the new number of columns.
//                 vis_data() splits each line with bank_import_split_line() (its own loop, moved unchanged), so the saved choices count the columns the preview shows.
// 20261130 CL/LH A file with a line dated outside the active open fiscal year imports nothing, like manual entry in the journal (checkOpenFiscalYear()).
//                flyt_data() reads the prepared file once, first checks every line's date (nothing is written yet), and only when all are inside the year writes, as before.
//                The refusal names the lines by date, text and amount and shows the preview again.
//                The preview marks the lines red and lists them, using that same first reading of the prepared file (flyt_data() with $scanOnly).
//                The posting account must be digits or a shortcut; it is looked up in the active fiscal year only, and that account's number is the one imported.
// 20261210 CL/LH The cells of a red (refused) preview line are HTML-escaped, so a bank text such as <b>Refund</b> shows as text (Codex on the PR #1246 merge).
//                A rejected account number is printed through jsString() and htmlspecialchars() and escaped in the saved import settings.
// 20261210 CL/LH A refused «Importér» shows the preview again, so vis_data() keeps only known column names (bank_import_column_names()) for the form and the saved import settings (Codex round 3 on PR #1246).
//                vis_data() prints every bank text, the posted splitter, «Vend», file name and voucher number as text.
// 20261217 CL/MMR SST-1020 A bank line «Afr: 10000 ...» goes to debitor 10000: the account is all digits after «Afr:» (commissionSettlementAccount()), not 4.
// 20261218 CL/MMR SST-1020 That debtor must exist, and «Afr: N - Name», which a creditor payment also has, is left unmatched when creditor N exists too (commissionSettlementDebtor(), CodeRabbit).
//                 A line commissionSettlementDebtor() leaves unmatched is not matched by the older «Afr:» date rule either, and every line starts unmatched instead of keeping the previous line's type (Codex).
ini_set("auto_detect_line_endings", true);

@session_start();
$s_id=session_id();
$css="../css/standard.css";
$bankName = NULL;

$title="Bankimport";
include("../includes/connect.php");
$permission_key = 'finans.kassekladde';
include("../includes/online.php");
include("../includes/settings.php");
include("../includes/std_func.php");
include_once(__DIR__ . '/../includes/stdFunc/bankImportEncoding.php');
include_once(__DIR__ . '/../includes/stdFunc/bankImportColumns.php');
include_once(__DIR__ . '/../includes/stdFunc/bankImportFiscalYear.php');
include_once(__DIR__ . '/../includes/commissionAccountNo.php');

global $menu;

$uploadErr = $vend = $previewSplitter = NULL;
$feltnavn = array();
if(($_GET)||($_POST)) {
	if ($_GET) {
		$kladde_id=$_GET['kladde_id'];
		$bilag=$_GET['bilagsnr'];
	} else {
		$import      = if_isset($_POST['import'],NULL);
		$show        = if_isset($_POST['show'],NULL);
		$kladde_id   = if_isset($_POST['kladde_id'],0);
		$filnavn     = if_isset($_POST['filnavn'],NULL);
		$splitter    = if_isset($_POST['splitter'],NULL);
		$previewSplitter = ifset($_POST, 'previewSplitter', null); // SST-962: the splitter the shown preview was made with
		$feltnavn    = if_isset($_POST['feltnavn'],array());
		$feltantal   = if_isset($_POST['feltantal'],0);
		$kontonr     = if_isset($_POST['kontonr'],0);
		$gebyrkonto  = (int)if_isset($_POST['gebyrkonto'],NULL);
		$valuta      = if_isset($_POST['valuta'],NULL);
		$currencyCode = if_isset($_POST['currencyCode'],NULL);
		$bilag       = if_isset($_POST['bilag'],NULL);
		$afd         = if_isset($_POST['afd'],NULL);
		$vend        = if_isset($_POST['vend'],NULL);
		if ($vend) $vend='checked';
	}
	// SST-962: remember the column choices of "Vis" and "Hent" for the shown preview's number of columns, before anything is printed.
	// "Vis" with a new splitter saves nothing and shows the choices saved for the new number of columns.
	if ((!empty($show) || !empty($import)) && $feltnavn) {
		$feltnavn = bank_import_columns_for_post($bruger_id, $filnavn, $charset, $feltnavn, $splitter, $previewSplitter, !empty($show));
	}

	if ($menu=='T') {
		include_once '../includes/top_header.php';
		include_once '../includes/top_menu.php';
		print "<div id=\"header\">"; 
		print "<div class=\"headerbtnLft headLink\"><a href=importer.php?kladde_id=$kladde_id accesskey=L title='Klik her for at komme tilbage'><i class='fa fa-close fa-lg'></i> &nbsp;".findtekst(30,$sprog_id)."</a></div>";     
		print "<div class=\"headerTxt\">$title</div>";     
		print "<div class=\"headerbtnRght headLink\">&nbsp;&nbsp;&nbsp;</div>";     
		print "</div>";
		print "<div class='content-noside'><center>";
	} elseif ($menu=='S') {
		if (file_exists("../includes/sidemenu.php")) include("../includes/sidemenu.php");
	} else {
		print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
		print "<tr><td height = \"25\" align=\"center\" valign=\"top\">";
		print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";
		print "<td width=\"10%\" $top_bund><a href=kassekladde.php?kladde_id=$kladde_id accesskey=L>".findtekst(30, $sprog_id)."</a></td>";
		print "<td width=\"80%\" $top_bund>".findtekst(1391, $sprog_id)." (".findtekst(1072, $sprog_id)." $kladde_id)</td>";
		print "<td width=\"10%\" $top_bund ><br></td>";
		print "</tbody></table>";
		print "</td></tr>";
	}

	$importKontonr = $kontonr; // the account the import writes; the form keeps what was typed
	if (($kontonr) && (strlen($kontonr)==1)) {
		$kontonr=strtoupper($kontonr);
		$query = db_select("select * from kontoplan where genvej='$kontonr' and regnskabsaar='$regnaar'",__FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) $kontonr=$importKontonr=$row['kontonr'];
		else {
			alert("Genvejen $kontonr findes ikke i kontoplanen");
			$kontonr='';
		}
	}
	elseif ($kontonr)	 {
		$tmp=(int)$kontonr;
		if (!ctype_digit(trim((string)$kontonr)) || !$row=db_fetch_array(db_select("select id, kontonr from kontoplan where kontonr=$tmp and regnskabsaar='" . (int)$regnaar . "'",__FILE__ . " linje " . __LINE__))) {
			print "<script>alert(" . jsString(array("Kontonummer ", (string)$kontonr, " findes ikke i kontoplanen")) . ");</script>";
			$show='Vis';
			$import=NULL;
		} else {
			$importKontonr = (int)$row['kontonr']; // the active year's account, e.g. 1234 for 01234
		}
	}
	if (basename($_FILES['uploadedfile']['name'])) {
		if (file_exists("../includes/stdFunc/checkFileUploadError.php")) {
			include_once("../includes/stdFunc/checkFileUploadError.php");
			$uploadErr=checkFileUploadError($_FILES['uploadedfile']);
		}
		$filnavn="../temp/".$db."_".str_replace(" ","_",$brugernavn).".csv";

		if (move_uploaded_file($_FILES['uploadedfile']['tmp_name'], $filnavn)) {
			$qtxt = "select * from grupper where ART = 'KASKL' and kode='3' and kodenr='$bruger_id'";
			if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$kontonr=if_isset($r['box1']);
				$feltantal=if_isset($r['box2']);
				$feltnavn[0]=if_isset($r['box3']);
				$feltnavn[1]=if_isset($r['box4']);
				$feltnavn[2]=if_isset($r['box5']);
				$feltnavn[3]=if_isset($r['box6']);
				$feltnavn[4]=if_isset($r['box7']);
				$feltnavn[5]=if_isset($r['box8']);
				$feltnavn[6]=if_isset($r['box9']);
				$feltnavn[7]=if_isset($r['box10']);
				$gebyrkonto=if_isset($r['box11'],0);
			} else {
				db_modify ("insert into grupper (beskrivelse,art,kode,kodenr) values ('Bankimport','KASKL','3','$bruger_id')",__FILE__ . " linje " . __LINE__);
			}
			if (!$feltantal) $feltantal=1;	
			$feltnavn = bank_import_columns_for_upload($bruger_id, $filnavn, $charset, $feltnavn); // SST-962
			vis_data($kladde_id,$filnavn,'',$feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$vend,$currencyCode,$afd);
		} else {
#cho findtekst(1370, $sprog_id)." >$uploadErr<<br>";
		}
	}
	elseif($show){
		vis_data($kladde_id,$filnavn,$splitter,$feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$vend,$currencyCode,$afd);
	}
	elseif($import){
		if (($kladde_id)&&($filnavn)&&($splitter)&&($kontonr))	{
			$refused = flyt_data($kladde_id,$filnavn,$splitter,$feltnavn,$feltantal,$importKontonr,$gebyrkonto,$bilag,$currencyCode,$afd[0]);
			if ($refused) { // nothing was written: show the preview again with the reason
				vis_data($kladde_id,$filnavn,$splitter,$feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$vend,$currencyCode,$afd,$refused);
			}
		} else {
			vis_data($kladde_id, $filnavn, $splitter, $feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$vend,$currencyCode,$afd);
		}
	}
	else {
		upload($kladde_id, $bilag);
	}
}
print "</tbody></table>";

if ($menu=='T') {
	include_once '../includes/topmenu/footer.php';
} else {
	include_once '../includes/oldDesign/footer.php';
}

################################################################################################################
function upload($kladde_id, $bilag){
global $charset;
global $sprog_id;
global $menu;

print "<tr><td width=100% align=center><table width=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
print "<form enctype=\"multipart/form-data\" action=\"bankimport.php\" method=\"POST\">";
print "<input type=\"hidden\" name=\"MAX_FILE_SIZE\" value=\"100000\">";
print "<input type=\"hidden\" name=\"kladde_id\" value=$kladde_id>";
print "<input type=\"hidden\" name=\"bilag\" value=$bilag>";
print "<tr><td width=100% align=center> ".findtekst(1364, $sprog_id).": <input name=\"uploadedfile\" type=\"file\" /><br /></td></tr>";
print "<tr><td><br></td></tr>";
print "<tr><td align=center><input type=\"submit\" value=\"".findtekst(1078, $sprog_id)."\" /></td></tr>";
print "<tr><td></form></td></tr>";
print "</tbody></table>";
print "</td></tr>";
}

/**
 * The preview.
 *
 * @param array<int, array{line: int, date: string, text: string, amount: string}>|null $refusedLines After a refused
 *        «Importér»: the lines flyt_data() refused, for the message. The red rows always come from this preview's own file.
 */
function vis_data($kladde_id,$filnavn,$splitter,$feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$vend,$currencyCode,$afd,$refusedLines=NULL){
global $baseCurrency,$bruger_id,$charset,$regnaar,$sprog_id;

#if (!count($feltnavn)) $feltnavn=array('','','','','','','','');
// A refused «Importér» lands here with the posted columns: only known names reach the form and the saved settings.
$feltnavn = is_array($feltnavn) ? $feltnavn : array();
foreach ($feltnavn as $y => $name) {
	$name = is_string($name) ? trim($name) : '';
	$feltnavn[$y] = in_array($name, bank_import_column_names(), true) ? $name : '';
}
$bankName = '';
$komma = $punktum = $semikolon = $tabulator = $x = 0;
$currencyAlert = $valuta = array();
$valuta[0] = $baseCurrency;
$x = 1;
$q=db_select("select kodenr,box1 from grupper where art='VK' order by box1",__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	if (trim($r['box1'])) {
		$valutakode[$x]=$r['kodenr'];
		$valuta[$x]=$r['box1'];
		$x++;
	}
}

$x=0;
$afd_nr=array();
$q=db_select("select kodenr,box1 from grupper where art='AFD' order by kodenr",__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$afd_nr[$x]=$r['kodenr'];
	$afd_navn[$x]=$r['box1'];
	$x++;
}

$fp=fopen("$filnavn","r");
if ($fp) {
	$z=0;
	while ($linje=fgets($fp)){
		if ($z == 0 && substr($linje,0,61) == "Planlagt;Type;Fil;Fra konto;Kontonavn;Til konto;Mottakernavn;") {
			$bankName = 'Sparebanken Vest';
		}  
		if ($z<=10) {
			$tmp=$linje;
			while ($tmp=substr(strstr($tmp,";"),1)) $semikolon++;	
			$tmp=$linje;
			while ($tmp=substr(strstr($tmp,","),1)) $komma++;
			$tmp=$linje;
			while ($tmp=substr(strstr($tmp,chr(9)),1)) $tabulator++;
			$tmp='';
		}
		$z++;
	}
	fclose($fp);
	if (($komma>$semikolon)&& ($komma>$tabulator)) {$tmp='Komma'; $feltantal=$komma;}
	elseif (($semikolon>$tabulator)&&($semikolon>$komma)) {$tmp='Semikolon'; $feltantal=$semikolon;}			
	elseif (($tabulator>$semikolon)&&($tabulator>$komma)) {$tmp='Tabulator'; $feltantal=$tabulator;}			
		if (!$splitter) {$splitter=$tmp;}
	if ($splitter=='Komma') $feltantal=$komma;
	elseif ($splitter=='Semikolon') $feltantal=$semikolon;
	elseif ($splitter=='Tabulator') $feltantal=$tabulator;
	$cols=$feltantal+1;
}


$line = bank_import_read_lines($filnavn, $charset);
if ($line !== false) {
	if ($splitter=='Komma') $splittegn=",";
	elseif ($splitter=='Semikolon') $splittegn=";";
	elseif ($splitter=='Tabulator') $splittegn=chr(9);
	
	// -> 20250829
/* This didn't work
	$y = 0;
	$newLine = array();
	for ($i=0;$i<count($line);$i++){
		$tmp = '';
		$ok = 0;
		$tmp .= str_replace("\n",'',$line[$i]);
		$i2 = $i+1;
		$datesplit = array('-','/','.',' ');
		if ($feltnavn[0] != 'dato') $ok = 1;
		elseif ($i2 == count($line))  $ok = 1;
		elseif (is_numeric(substr($line[$i2],0,2)) && is_numeric(substr($line[$i2],5,4)) && in_array(substr($line[$i2],2,1),$datesplit)) $ok = 1;
		elseif (is_numeric(substr($line[$i2],0,4)) && is_numeric(substr($line[$i2],5,2)) && in_array(substr($line[$i2],4,1),$datesplit)) $ok = 1;
		if ($ok) {
			$newLine[$y] = $tmp;
			$tmp = '';
			$y++;
		}

	}
	$line = NULL;
// 20250829 <--
*/
	$feltantal = $y = 0;
#	while ($linje=fgets($fp)) {
	for ($i=0;$i<count($line);$i++){
		$linje = $line[$i];
		if ($linje) {
			$y++;
			$ny_linje[$y]='';
			$linje=trim($linje);
			// SST-962: the split moved unchanged to bank_import_split_line(), so the saved column choices count the columns shown here
			$felt=bank_import_split_line($linje, $splittegn);
			$z=count($felt);
			$x=strlen($linje);
			if ($z>$feltantal) $feltantal=$z-1;
			if (!isset($felt[$x])) $felt[$x] = NULL;
			for ($x=1; $x<=$z; $x++) {
				$ny_linje[$y]=$ny_linje[$y].$felt[$x].chr(9);
			}
			$x++;
			if (!isset($felt[$x])) $felt[$x] = NULL;
			$ny_linje[$y]=$ny_linje[$y].$felt[$x]."\n";
		}
#cho "$y $ny_linje[$y]<br>";
	}
}
$linjeantal=$y;
#$cols=$feltantal;
#cho "$filnavn<br>";
$fp=fopen($filnavn."2","w");
if ($vend) {
 for ($y=$linjeantal;$y>=1;$y--) fwrite($fp,$ny_linje[$y]);
} else {
	for ($y=1;$y<=$linjeantal;$y++) fwrite($fp,$ny_linje[$y]);
}
fclose ($fp);
print "<tr><td width=100% align=center><table width=\"100%\" border=\"0\" cellspacing=\"1\" cellpadding=\"1\"><tbody>";
print "<form enctype=\"multipart/form-data\" action=\"bankimport.php\" method=\"POST\">";
#print "<tr><td colspan=6 width=100% align=center> $filnavn</td></tr>";
print "<tr><td colspan=$cols align=center>";
print "<span title='".findtekst(1392, $sprog_id)."'>\n";
print "Vend <input type=\"checkbox\" name=\"vend\" ".htmlspecialchars((string)$vend, ENT_QUOTES, $charset).">";
print "</span>";
print "<span title='".findtekst(1389, $sprog_id)."'>".findtekst(1377, $sprog_id)."<select name=splitter>\n";
if ($splitter) {print "<option>".htmlspecialchars((string)$splitter, ENT_QUOTES, $charset)."</option>\n";}
if ($splitter!='Semikolon') print "<option>".findtekst(1378, $sprog_id)."</option>\n";
if ($splitter!='Komma') print "<option>".findtekst(1379, $sprog_id)."</option>\n";
if ($splitter!='Tabulator') print "<option>Tabulator</option>\n";
print "</select></span>";
if (count($afd_nr)) {
	print "<span title='".findtekst(1393, $sprog_id)."'> ".findtekst(658, $sprog_id)."<select name='afd'>\n";
	if (!$afd) print "<option value='0'></option>\n";
	for ($x=0;$x<count($afd_nr);$x++) {
		if ($afd_nr[$x]==$afd) print "<option value='$afd_nr[$x]'>$afd_nr[$x]</option>\n";
	}
	for ($x=0;$x<count($afd_nr);$x++) {
		if ($afd_nr[$x]!=$afd) print "<option value='$afd_nr[$x]'>$afd_nr[$x]</option>\n";
	}
	if ($afd) print "<option value='0'></option>\n";
	print "</select>";
}	
if ($v_ant=count($valuta)) {
	$currencyCode = (int)$currencyCode;
	print "<span title='".findtekst(1394, $sprog_id)."'> ".findtekst(1069, $sprog_id)."<select name='currencyCode'>\n";
	for ($x=0;$x<$v_ant;$x++) {
		if ($valutakode[$x]==$currencyCode) print "<option value='$valutakode[$x]'>$valuta[$x]</option>\n";
	}
	print "<option value='0'>DKK</option>\n";
	for ($x=0;$x<$v_ant;$x++) {
		if ($valutakode[$x]!=$currencyCode) print "<option value='$valutakode[$x]'>$valuta[$x]</option>\n";
	}
	print "</select></span>";
}
print "&nbsp;<span title='".findtekst(1395, $sprog_id)."'>".findtekst(1396, $sprog_id)."<input type=text size=8 name=kontonr value='".htmlspecialchars((string)$kontonr, ENT_QUOTES, $charset)."'></span>&nbsp;";
print "&nbsp;<span title='".findtekst(1398, $sprog_id)."'>".findtekst(1397, $sprog_id)."<input type=text size=8 name=gebyrkonto value=$gebyrkonto></span>&nbsp;";
print "<input type=\"hidden\" name=\"filnavn\" value=\"".htmlspecialchars((string)$filnavn, ENT_QUOTES, $charset)."\">";
print "<input type=\"hidden\" name=\"feltantal\" value=$feltantal>";
print "<input type=\"hidden\" name=\"previewSplitter\" value=\"".htmlspecialchars((string)$splitter, ENT_QUOTES)."\">"; // SST-962
print "<input type=\"hidden\" name=\"kladde_id\" value=".(int)$kladde_id.">";
print "&nbsp; <input type=\"submit\" name=\"show\" value=\"".findtekst(1133, $sprog_id)."\" />";
$alertj=findtekst(1399, $sprog_id); $alertk=findtekst(1400, $sprog_id); $alertl=findtekst(1401, $sprog_id);
$alertm=findtekst(1402, $sprog_id); $alertn=findtekst(1403, $sprog_id);
$import = findtekst(1356, $sprog_id); 
if (!in_array("dato",$feltnavn)) alert("$alertj");
elseif (!in_array("beskrivelse",$feltnavn)) alert("$alertk");
elseif (!in_array("belob",$feltnavn)) alert("$alertl");
elseif (!$splitter) alert("$alertm");
elseif (!$kontonr)  alert("$alertn");

elseif (($kladde_id)&&($filnavn)&&($splitter)&&($kontonr)) print "&nbsp; <input type=\"submit\" name=\"import\" value=\"$import\" /></td></tr>";
print "<tr><td colspan=$cols><hr></td></tr>\n";
#if ((!$splitter)||($splitter=='Semikolon')) {$splitter=';';}
#elseif ($splitter=='Komma') {$splitter=',';}
#elseif ($splitter=='Tabulator') {$splitter=chr(9);}
$splitter=chr(9);
print "<tr><td><span title='".findtekst(1404, $sprog_id)."'><input type=text size=4 name=bilag value=\"".htmlspecialchars((string)$bilag, ENT_QUOTES, $charset)."\"></span></td>";
$belob = $beskr = $dato = $kundenr = 0;
for ($y=0; $y<=$feltantal; $y++) {
	if ($feltnavn[$y]=='dato' && $dato==1) {
		$aalert = findtekst(1405, $sprog_id);
		alert("$aalert");
		$feltnavn[$y]='';
	}
	if (($feltnavn[$y]=='beskrivelse') && ($beskr==1)) {
		$abalert = findtekst(1406, $sprog_id);
		alert("$abalert");
		$feltnavn[$y]='';
	}
	if (($feltnavn[$y]=='belob')&&($belob==1)) {
		$acalert = findtekst(1407, $sprog_id);
		alert("$acalert");
		$feltnavn[$y]='';
	}
	if ( $feltnavn[$y]=='kundenr' && $kundenr==1 ) {
		$adalert = findtekst(2053, $sprog_id);
		alert("$adalert");
		$feltnavn[$y]='';
	}
	if ($feltnavn[$y]=='belob' || $feltnavn[$y]=='saldo') print "<td align=right><select name=feltnavn[$y]>\n";
	elseif ($feltnavn[$y]) print "<td><select name=feltnavn[$y]>\n";
	else  print "<td align=center><select name=feltnavn[$y]>\n";
	print "<option>$feltnavn[$y]</option>\n";
	if ($feltnavn[$y]) print "<option></option>\n";
	if ($feltnavn[$y]!='dato') print "<option value=\"dato\">".findtekst(635, $sprog_id)."</option>\n";
	else $dato=1;
	if ($feltnavn[$y]!='beskrivelse') print "<option value=\"beskrivelse\">".findtekst(914, $sprog_id)."</option>\n";
	else $beskr=1;
	if ($feltnavn[$y]!='belob') print "<option value=\"belob\">".findtekst(934, $sprog_id)."</option>\n";
	else $belob=1;
	if ($feltnavn[$y]!='saldo') print "<option value=\"saldo\">Saldo</option>\n";
	else $saldo=1;
	if ($feltnavn[$y]!='kundenr') print "<option value=\"kundenr\">".findtekst(357, $sprog_id)."</option>\n";
	else $kundenr=1;
	if ($feltnavn[$y]!='recieverAccount') print "<option value=\"recieverAccount\">recieverAccount</option>\n";
	else $recieverAccount=1;
	if ($feltnavn[$y]!='currency') print "<option value=\"currency\">".findtekst('776|Valuta', $sprog_id)."</option>\n";
	else $currency=1;
	print "</select>";
}
print "</form>";
// The lines «Importér» would refuse: flyt_data() reads the prepared file written above with the columns chosen above.
$outsideYear = (in_array('dato', $feltnavn) && in_array('belob', $feltnavn) && bank_import_fiscal_year($regnaar)['found']) ? flyt_data($kladde_id,$filnavn,$splitter,$feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$currencyCode,0,true) : array();
$outsideLine = array();
foreach ($outsideYear as $outsideRow) $outsideLine[$outsideRow['line']] = true;
$fp=fopen($filnavn."2","r");
if ($fp) {
	$x=0;
	while($linje=fgets($fp)) {
#	while (!feof($fp)) {
		$skriv_linje=0;
		if ($linje=trim($linje)) {
			$x++;
			$skriv_linje=1;
			$felt = array();
			$felt = explode($splitter, $linje);
			for ($y=0; $y<count($feltnavn); $y++) {
				if (!isset($felt[$y])) $felt[$y] = NULL;
				$felt[$y]=trim($felt[$y]);
				$felt[$y]=trim($felt[$y],'"');
				if ((substr($felt[$y],0,1) == '"')&&(substr($felt[$y],-1) == '"')) $felt[$y]=substr($felt[$y],1,strlen($felt[$y])-2);
				if ($feltnavn[$y]=='dato') { # 20140203
					if (is_numeric($felt[$y]) && strlen($felt[$y])=='8') { #20210916
						$thisYear=date('Y');
						if (substr($felt[$y],0,4) >= $thisYear-2 && 
						substr($felt[$y],0,4) <= $thisYear+2 &&
						substr($felt[$y],4,2) <= 12) {
							$year=substr($felt[$y],0,4);
							$month=substr($felt[$y],4,2);
							$day=substr($felt[$y],6,2);
							$felt[$y] = $day ."-". $month."-". $year; 
						}
					}	 
					$felt[$y]=str_replace("-jan-","-01-",$felt[$y]);
					$felt[$y]=str_replace("-feb-","-02-",$felt[$y]);
					$felt[$y]=str_replace("-mar-","-03-",$felt[$y]);
					$felt[$y]=str_replace("-apr-","-04-",$felt[$y]);
					$felt[$y]=str_replace("-maj-","-05-",$felt[$y]);
					$felt[$y]=str_replace("-jun-","-06-",$felt[$y]);
					$felt[$y]=str_replace("-jul-","-07-",$felt[$y]);
					$felt[$y]=str_replace("-aug-","-08-",$felt[$y]);
					$felt[$y]=str_replace("-sep-","-09-",$felt[$y]);
					$felt[$y]=str_replace("-okt-","-10-",$felt[$y]);
					$felt[$y]=str_replace("-nov-","-11-",$felt[$y]);
					$felt[$y]=str_replace("-dec-","-12-",$felt[$y]);
					$felt[$y]=str_replace(".","-",$felt[$y]);
				}
				if ($feltnavn[$y]=='belob') {
					if ($bankName == 'Sparebanken Vest' && $felt[1] == 'Betaling') $felt[$y] = '-'.$felt[$y]; 
					$felt[$y]=str_replace(chr(194).chr(160),"",$felt[$y]); // 20220120 Weired dot?
					$felt[$y]=str_replace(" ","",$felt[$y]);
					if (nummertjek($felt[$y])=='US') {
						if ($felt[$y]==0) $skriv_linje=0;
						else $felt[$y]=dkdecimal($felt[$y]);
					} elseif (nummertjek($felt[$y])=='DK') {
						if (usdecimal($felt[$y]) ==0 ) $skriv_linje=0;
					}	else {
						$skriv_linje=0;
					}
					if (substr($felt[$y],-2,1) ==',') $felt[$y].='0';
					if (!is_numeric(substr($felt[$y],-2))) $skriv_linje=0;
				}
				if ($feltnavn[$y]=='beskrivelse') { // 20220120
					$felt[$y]=str_replace("%c3%a6","æ",$felt[$y]);
					$felt[$y]=str_replace("%c3%b8","ø",$felt[$y]);
					$felt[$y]=str_replace("%c3%a5","å",$felt[$y]);
					$felt[$y]=str_replace("%c3%86","Æ",$felt[$y]);
					$felt[$y]=str_replace("%c3%98","Ø",$felt[$y]);
					$felt[$y]=str_replace("%c3%85","Å",$felt[$y]);
					$felt[$y]=str_replace("%C3%A6","æ",$felt[$y]);
					$felt[$y]=str_replace("%C3%B8","ø",$felt[$y]);
					$felt[$y]=str_replace("%C3%A5","å",$felt[$y]);
					$felt[$y]=str_replace("%C3%86","Æ",$felt[$y]);
					$felt[$y]=str_replace("%C3%98","Ø",$felt[$y]);
					$felt[$y]=str_replace("%C3%85","Å",$felt[$y]);
				}
				if ($feltnavn[$y]=='currency') {
					$currencyCode = 0;
					if ($skriv_linje && !in_array($felt[$y],$valuta) && !in_array($felt[$y],$currencyAlert)) {
						print "<script type='text/javascript'>alert(" . jsString(array((string)$felt[$y])) . " + ' ikke fundet i Valutaliste - sættes til ' + " . jsString(array((string)$baseCurrency)) . ");</script>";
						$currencyAlert[$x] = $felt[$y];
					}
					for ($i=0;$i<count($valuta);$i++) {
						if ($felt[$y] == $valuta[$i]) $currencyCode = $valutakode[$i];
					}
				}
			}

			if (isset($outsideLine[$x])) { // a line «Importér» refuses: red, including cells the preview would grey out
				print "<tr class='bankimport-outside-year' style='color: #c00; font-weight: bold;'><td>" . ($skriv_linje==1 ? htmlspecialchars((string)$bilag, ENT_QUOTES, $charset) : '-') . "</td>";
				for ($y=0; $y<count($feltnavn); $y++) {
					$align = (isset($feltnavn[$y]) && ($feltnavn[$y]=='belob' || $feltnavn[$y]=='saldo')) ? 'right' : ($feltnavn[$y] ? 'left' : 'center');
					print "<td align=$align>" . htmlspecialchars((string)$felt[$y], ENT_QUOTES, $charset) . "&nbsp;</td>\n";
				}
				print "</tr>";
				if ($skriv_linje==1) $bilag++;
			} elseif ($skriv_linje==1){
				print "<tr><td>" . htmlspecialchars((string)$bilag, ENT_QUOTES, $charset) . "</td>";
				for ($y=0; $y<count($feltnavn); $y++) {
					$cell = htmlspecialchars((string)$felt[$y], ENT_QUOTES, $charset);
					if (isset($feltnavn[$y]) && ($feltnavn[$y]=='belob' || $feltnavn[$y]=='saldo')) {
						print "<td align=right>$cell&nbsp;</td>";
					}
					elseif ($feltnavn[$y]) {print "<td>$cell&nbsp;</td>\n";}
				else print "<td align=center><span style=\"color: rgb(153, 153, 153);\">$cell&nbsp;</span></td>\n";
				}
				print "</tr>";
				$bilag++;
			} else {
				print "<tr><td><span style=\"color: rgb(153, 153, 153);\">-</span></td>\n";
				for ($y=0; $y<count($feltnavn); $y++) {
					$cell = htmlspecialchars((string)$felt[$y], ENT_QUOTES, $charset);
					if (isset($feltnavn[$y]) && ($feltnavn[$y]=='belob' || $feltnavn[$y]=='saldo')) {
						print "<td align=right><span style=\"color: rgb(153, 153, 153);\">$cell&nbsp;</span></td>\n";
					} elseif ($feltnavn[$y]) print "<td><span style=\"color: rgb(153, 153, 153);\">$cell&nbsp;</span></td>\n";
					else print "<td align=center><span style=\"color: rgb(153, 153, 153);\">$cell&nbsp;</span></td>\n";
				}
				print "</tr>";
			}
		}
	}
}
fclose($fp);
// After a refusal: what the import refused, and the red lines of this preview too when they are not the same
// (the splitter, «Vend» or columns were changed without «Vis»).
$messages = array();
if ($refusedLines) $messages[] = array($refusedLines, true);
if ($outsideYear && serialize($outsideYear) !== serialize($refusedLines)) { // line numbers included: equal-looking lines can differ
	$messages[] = array($outsideYear, false);
}
$alertText = array();
foreach ($messages as list($messageLines, $refused)) {
	$outsideText = bank_import_outside_year_message($messageLines, $regnaar, $sprog_id, $refused);
	print "<tr><td colspan=$cols class='bankimport-outside-year-list' style='color: #c00; font-weight: bold;'>" . htmlspecialchars($outsideText, ENT_QUOTES, $charset) . "</td></tr>";
	$alertText[] = bank_import_outside_year_message($messageLines, $regnaar, $sprog_id, $refused, 10);
}
if ($alertText) print "<script>alert(" . jsString(array(implode("\n\n", $alertText))) . ");</script>";
print "</tbody></table>";
print "</td></tr>";
db_modify("update grupper set box1='" . db_escape_string($kontonr) . "', box2='" . (int)$feltantal . "',box11='" . db_escape_string($gebyrkonto) . "' where ART='KASKL' and kode='3' and kodenr='" . (int)$bruger_id . "'",__FILE__ . " linje " . __LINE__);
for ($y=0; $y<=$feltantal; $y++) {
	$box=$y+3;
	if ($box<=10) {
		$box="box$box";
		db_modify("update grupper set $box='" . db_escape_string((string)$feltnavn[$y]) . "' where ART='KASKL' and kode='3' and kodenr='" . (int)$bruger_id . "'",__FILE__ . " linje " . __LINE__);
	}
}
} # endfunc # vis_data

/**
 * «Importér»: writes the prepared file's lines into the journal.
 *
 * It reads the file twice. The first reading only checks each line it would write against the active open fiscal year
 * (checkOpenFiscalYear(), as manual entry); the second writes, and runs only when no line is outside the year.
 *
 * @param bool $scanOnly true: only the first reading (the preview uses it to mark the lines).
 * @return array<int, array{line: int, date: string, text: string, amount: string}> The lines outside the year (nothing was
 *         written when this is not empty); empty after a completed import.
 */
function flyt_data($kladde_id,$filnavn,$splitter,$feltnavn,$feltantal,$kontonr,$gebyrkonto,$bilag,$currencyCode,$afd,$scanOnly=false) {
	global $baseCurrency,	$charset;

	$afd*=1;
	$currencyCode = (int)$currencyCode;

	$valuta[0] = $baseCurrency;
	$valutakode[0] = 0;
	$x = 1;
	$q=db_select("select kodenr,box1 from grupper where art='VK' order by box1",__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if (trim($r['box1'])) {
			$valutakode[$x]=$r['kodenr'];
			$valuta[$x]=$r['box1'];
			$x++;
		}
	}
	$splitter=chr(9);
	$outsideYear = array();
	$firstCurrencyCode = $currencyCode;
	$prepared = @file_get_contents($filnavn."2"); // read once: both passes see the same lines, even if another session prepares a new file meanwhile
	for ($pass = 1; $pass <= 2; $pass++) { // 20261130 1: check every line's date, 2: write (body not re-indented)
	if ($pass == 2) {
		if ($scanOnly || $outsideYear) return $outsideYear;
		transaktion('begin');
	}
	$currencyCode = $firstCurrencyCode;
	$bankName = $amount = $transdate = $beskrivelse = $recieverAccount = $kundenr = $saldo = $currency = NULL;
	$fp = $prepared === false ? false : fopen('php://memory', 'r+');
	if ($fp) {
		fwrite($fp, $prepared);
		rewind($fp);
		$x=0;
		while (!feof($fp)) {
			$kortgebyr=0;
			$skriv_linje=0;
			if ($linje=trim(fgets($fp))) {
				if ($x == 0 && strpos($linje,"\tType\tFil\tFra konto\tKontonavn\tTil konto\tMottakernavn")) {
					$bankName = 'Sparebanken Vest';
				}  
				$x++;
				$skriv_linje=1;
				$felt=array();
				$felt = explode($splitter, $linje);
				for ($y=0; $y<=$feltantal; $y++) {
					if (!isset($felt[$y])) $felt[$y] = ''; // 20261130 a line whose last fields are empty has fewer fields (trim() above)
					$felt[$y]=trim($felt[$y]);
					if ((substr($felt[$y],0,1) == '"')&&(substr($felt[$y],-1) == '"')) $felt[$y]=substr($felt[$y],1,strlen($felt[$y])-2);
					if ($feltnavn[$y]=='dato') { # 20140203 + 20220617
						$felt[$y] = str_replace('-','',$felt[$y]);
						$felt[$y] = str_replace('/','',$felt[$y]);
						$felt[$y] = str_replace('.','',$felt[$y]);
						$felt[$y] = trim($felt[$y],'"');
						$felt[$y] = trim($felt[$y]);
						if (is_numeric($felt[$y]) && strlen($felt[$y])=='8') { #20210916
							$thisYear=date('Y');
							if (substr($felt[$y],0,4) >= $thisYear-2 &&
							substr($felt[$y],0,4) <= $thisYear+2 &&
							substr($felt[$y],4,2) <= 12) {
								$year=substr($felt[$y],0,4);
								$month=substr($felt[$y],4,2);
								$day=substr($felt[$y],6,2);
							} else {
								$day=substr($felt[$y],0,2);
								$month=substr($felt[$y],2,2);
								$year=substr($felt[$y],4,4);
							}
							$felt[$y] = $day ."-". $month."-". $year;
						}
						$felt[$y]=str_replace("-jan-","-01-",$felt[$y]);
						$felt[$y]=str_replace("-feb-","-02-",$felt[$y]);
						$felt[$y]=str_replace("-mar-","-03-",$felt[$y]);
						$felt[$y]=str_replace("-apr-","-04-",$felt[$y]);
						$felt[$y]=str_replace("-maj-","-05-",$felt[$y]);
						$felt[$y]=str_replace("-jun-","-06-",$felt[$y]);
						$felt[$y]=str_replace("-jul-","-07-",$felt[$y]);
						$felt[$y]=str_replace("-aug-","-08-",$felt[$y]);
						$felt[$y]=str_replace("-sep-","-09-",$felt[$y]);
						$felt[$y]=str_replace("-okt-","-10-",$felt[$y]);
						$felt[$y]=str_replace("-nov-","-11-",$felt[$y]);
						$felt[$y]=str_replace("-dec-","-12-",$felt[$y]);
						$felt[$y]=str_replace(".","-",$felt[$y]);
					}
					if ($feltnavn[$y]=='belob') {
						if ($bankName == 'Sparebanken Vest' && $felt[1] == 'Betaling') $felt[$y] = '-'.$felt[$y]; 
						$felt[$y]=str_replace(chr(194).chr(160),"",$felt[$y]); // 20220120 Weired dot?
						$felt[$y]=str_replace(" ","",$felt[$y]);
						if (nummertjek($felt[$y])=='US') $felt[$y]=dkdecimal($felt[$y]);
						elseif (nummertjek($felt[$y])!='DK') $skriv_linje=0;		
					}
					if ($feltnavn[$y]=='beskrivelse') { // 20220120
						$felt[$y]=str_replace("%c3%a6","æ",$felt[$y]);
						$felt[$y]=str_replace("%c3%b8","ø",$felt[$y]);
						$felt[$y]=str_replace("%c3%a5","å",$felt[$y]);
						$felt[$y]=str_replace("%c3%86","Æ",$felt[$y]);
						$felt[$y]=str_replace("%c3%98","Ø",$felt[$y]);
						$felt[$y]=str_replace("%c3%85","Å",$felt[$y]);
						$felt[$y]=str_replace("%C3%A6","æ",$felt[$y]);
						$felt[$y]=str_replace("%C3%B8","ø",$felt[$y]);
						$felt[$y]=str_replace("%C3%A5","å",$felt[$y]);
						$felt[$y]=str_replace("%C3%86","Æ",$felt[$y]);
						$felt[$y]=str_replace("%C3%98","Ø",$felt[$y]);
						$felt[$y]=str_replace("%C3%85","Å",$felt[$y]);
						$felt[$y]=str_replace("+"," ",$felt[$y]);
					}
					if ($feltnavn[$y]=='currency') {
						$currencyCode = 0;
						if (!in_array($felt[$y],$valuta)) $felt[$y] = $baseCurrency;
						for ($i=0;$i<count($valuta);$i++) {
								if ($felt[$y] == $valuta[$i]) $currencyCode = $valutakode[$i];
						}
					}
				}
 			}		
 			if ($skriv_linje==1){
				for ($y=0; $y<=$feltantal; $y++) {
					$bilag=(int)$bilag;
					if ($feltnavn[$y]=='belob')               $amount          = usdecimal($felt[$y]);
					elseif ($feltnavn[$y]=="dato")            $transdate       = usdate($felt[$y]);
					elseif ($feltnavn[$y]=="beskrivelse")     $beskrivelse     = db_escape_string($felt[$y]);
					elseif ($feltnavn[$y]=="recieverAccount") $recieverAccount = db_escape_string($felt[$y]);
					elseif ($feltnavn[$y]=="kundenr")         $kundenr         = db_escape_string($felt[$y]);
					elseif ($feltnavn[$y]=='saldo')           $saldo           = usdecimal($felt[$y]);
					elseif ($feltnavn[$y]=='currency')        $currency        = db_escape_string($felt[$y]);
				}
				if ($amount != 0 && !checkOpenFiscalYear($transdate)) {
					$outsideYear[] = array('line' => $x, 'date' => dkdato($transdate), 'text' => bank_import_line_text($felt, $feltnavn, 'beskrivelse'), 'amount' => bank_import_line_text($felt, $feltnavn, 'belob'));
					if ($pass == 2) { // the fiscal year was changed meanwhile: undo what this pass wrote
						transaktion('rollback');
						return $outsideYear;
					}
				}
				if ($pass == 1) continue;
				$qtxt=NULL;
				$beskrivelse = trim($beskrivelse);
				$saldo = (float)$saldo;
				if ($amount>0) {
					if (strlen($beskrivelse)==22 && substr($beskrivelse,0,3)=='IK ' && is_numeric(substr($beskrivelse,3,19))) { # ?
						$kredit=(int)substr($beskrivelse,3,13);
						$faktura=(int)substr($beskrivelse,16,5);
						$k_type='D';
					} elseif (strlen($beskrivelse)==20 && substr($beskrivelse,-4)=='IK71' && is_numeric(substr($beskrivelse,0,15))) {
						$kredit=(int)substr($beskrivelse,0,9);
						$faktura=(int)substr($beskrivelse,9,5);
						$k_type='D';
						if ($kredit && $faktura) $qtxt="select * from ordrer where fakturanr = '$faktura' and kontonr = '$kredit'";
					} elseif (strlen($beskrivelse)==20 && substr($beskrivelse,-4)=='IK71' && is_numeric(substr($beskrivelse,0,14))) { # Sparekasserne
						$kredit=(int)substr($beskrivelse,0,8);
						$faktura=(int)substr($beskrivelse,8,6);
						$k_type='D';
					} elseif (strlen($beskrivelse)==24 && substr($beskrivelse,0,4)=='IK71' && is_numeric(substr($beskrivelse,5))) { # Danske Bank 20160815
						$kredit=(int)substr($beskrivelse,5,13);
						$faktura=(int)substr($beskrivelse,18,5);
						$k_type='D';
						if ($kredit && $faktura) $qtxt="select * from ordrer where fakturanr = '$faktura' and kontonr = '$kredit'"; # 20170119
					} elseif (strlen($beskrivelse)==32 && substr($beskrivelse,7,10)=='Indbet.ID=' && is_numeric(substr($beskrivelse,17,15))) { # Danske Bank
						$kredit=(int)substr($beskrivelse,17,9);
						$faktura=(int)substr($beskrivelse,26,5);
						$k_type='D';
					} elseif (strlen($beskrivelse)==35 && substr($beskrivelse,0,21)=='Indbetalingskort, nr.' && is_numeric(substr($beskrivelse,22,14))) { # Nordea
						$kredit=(int)substr($beskrivelse,22,7);
						$faktura=(int)substr($beskrivelse,29,5);
						$k_type='D';
					} elseif (strlen($beskrivelse)==40 && substr($beskrivelse,0,6)=='DK-IND' && is_numeric(substr($beskrivelse,22,14))) { # SparNord
						$felt_1="%".substr($beskrivelse,-10);
						$tmp=$amount-3;
						$qtxt= "select fakturanr,kontonr from ordrer where felt_1 LIKE '$felt_1' and sum <= '$amount' and sum >= '$tmp'";
					} elseif (strlen($beskrivelse)==30 && substr($beskrivelse,0,2)=='DK' && is_numeric(substr($beskrivelse,4,7)) && is_numeric(substr($beskrivelse,12,9)) && is_numeric(substr($beskrivelse,25,5))) { # Dankort betaling 20140708 
						$betalings_id="%".substr($beskrivelse,12,9);
						$qtxt="select fakturanr,kontonr,sum,moms from ordrer where betalings_id LIKE '$betalings_id' and sum = '$amount'";
					} elseif (strlen($beskrivelse)==30 && (substr($beskrivelse,0,5)=='DKSSL' || substr($beskrivelse,0,6)=='DK3DSF') && is_numeric(substr($beskrivelse,6,4)) && is_numeric(substr($beskrivelse,11,7)) && is_numeric(substr($beskrivelse,19,11))) { # SparNord Ny 20160909 
						$tmp=$amount-3;
						$betalings_id="%".substr($beskrivelse,21,11);
						$qtxt = "select fakturanr,kontonr,sum,moms from ordrer where betalings_id LIKE '$betalings_id' ";
						$qtxt.= "and sum+moms >= '$tmp' and sum+moms <='$amount'";
					} elseif (substr($beskrivelse,12,3)=='ha_' && is_numeric(substr($beskrivelse,15,5))) { # BetalingsID Jyske Bank 21210328
						$tmp=$amount-3;
						$betalings_id=substr($beskrivelse,12,8);
						$qtxt = "select fakturanr,kontonr,sum,moms from ordrer where betalings_id = '$betalings_id' ";
						$qtxt.= "and sum+moms >= '$tmp' and sum+moms <='$amount'";
					} elseif (strlen($beskrivelse)==22 && (substr($beskrivelse,0,5)=='DKSSL' || substr($beskrivelse,0,6)=='DK3DSF') && is_numeric(substr($beskrivelse,6,4)) && is_numeric(substr($beskrivelse,11,7)) && is_numeric(substr($beskrivelse,19,11))) { # DanskeBank Ny 20161101 
						$tmp=$amount-3;
						$ordrenr=substr($beskrivelse,-4);
						$qtxt="select fakturanr,kontonr,sum,moms from ordrer where ordrenr = '$ordrenr' and sum >= '$tmp' and sum <='$amount' and art='DO'";
					} elseif (substr($beskrivelse,0,6)=='DKSSL ') { #20131119
						list($a,$b,$c)=explode(" ",$beskrivelse);
						$ordrenr=(int)substr($c,7);
						if ($ordrenr) $qtxt="select fakturanr,kontonr from ordrer where ordrenr = '$ordrenr' and sum = '$amount'";
					}
					if ($qtxt) {
						 $qtxt.=" and (betalt = '0' or betalt = '' or betalt is NULL) order by fakturadate limit 1"; #20180314
						if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
							$faktura=$r['fakturanr'];
							$fakturasum=$r['sum']+$r['moms'];
							$kortgebyr=$amount-$fakturasum;
							$kredit=(int)$r['kontonr'];
							$k_type='D';
						} else {
							$faktura='';
							$kortgebyr='0';
							$fakturasum=$amount-$kortgebyr;
							$kredit='0';
							$k_type='';
						}
					} elseif ($kundenr) { #20220531
						$k_type='D';
						$kredit=$kundenr;
					} elseif ($kundenr) { #20220531
						$k_type='D';
						$kredit=$kundenr;
					} elseif ($recieverAccount) { #20220531
						$qtxt = "select kontonr from adresser where bank_konto = '$recieverAccount'";
						if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
							$k_type='D';
							$kredit=$r['kontonr'];
							$amount*=-1;
						}
					} elseif ($curency) { #20251008
						$currencyCode = 0;
						for ($i=0;$i<count($valuta);$i++) {
							if ($currency == $valuta[$i]) $currencyCode = $valutakode[$i];
						}
					} else { #20220120 Finds debitor paid by paylist.
						$kredit='0';
						$faktura='';
						$k_type='';
					}
					$kortgebyr = afrund($kortgebyr,2);
					if ($kortgebyr) {
						$qtxt = "insert into kassekladde ";
						$qtxt.= "(bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,kladde_id,valuta,afd,saldo)";
						$qtxt.= "  values ";
						$qtxt.= "('$bilag','$transdate','$beskrivelse','F','$kontonr','F','0','$faktura','$amount',";
						$qtxt.= "'$kladde_id','$currencyCode','$afd','$saldo')";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						$qtxt = "insert into kassekladde ";
						$qtxt.= "(bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,kladde_id,valuta,afd,saldo)";
						$qtxt.= "  values ";
						$qtxt.= "('$bilag','$transdate','$beskrivelse','F','0','$k_type','$kredit','$faktura','$fakturasum',";
						$qtxt.= "'$kladde_id','$currencyCode','$afd','$saldo')";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						$qtxt= "insert into kassekladde ";
						$qtxt.= "(bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,kladde_id,valuta,afd,saldo)";
						$qtxt.= "  values ";
						$qtxt.= "('$bilag','$transdate','$beskrivelse','F','0','F','$gebyrkonto','$faktura','$kortgebyr','$kladde_id',";
						$qtxt.= "'$currencyCode','$afd','$saldo')";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					} else {
						$qtxt = " insert into kassekladde ";
						$qtxt.= "(bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,faktura,amount,kladde_id,valuta,afd,saldo)";
						$qtxt.= " values ";
						$qtxt.= "('$bilag','$transdate','$beskrivelse','F','$kontonr','$k_type','$kredit','$faktura','$amount','$kladde_id',";
						$qtxt.= "'$currencyCode','$afd','$saldo')";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						$bilag++; #20170630 Flyttet fra over db_mod...
					}
				} elseif ($amount < 0) {
						$d_type=''; # 20261218 each line starts unmatched; was $dtype, so a line no rule matched kept the previous line's type (SST-1020)
						$ktype='F';
						$debet=0;
						$amount=(float)$amount;
					if (strlen($beskrivelse)==30 && substr($beskrivelse,0,2)=='DK' && is_numeric(substr($beskrivelse,4,7)) && is_numeric(substr($beskrivelse,12,9)) && is_numeric(substr($beskrivelse,25,5))) { # Dankort betaling 20150904 
						$betalings_id="%".substr($beskrivelse,12,9);
						$r=db_fetch_array(db_select("select fakturanr,kontonr from ordrer where betalings_id LIKE '$betalings_id' and sum = '$amount'",__FILE__ . " linje " . __LINE__));
						$faktura=$r['fakturanr'];
						$debet=(int)$r['kontonr'];
						$d_type='D';
					} elseif (commissionSettlementAccount($beskrivelse) !== '') { #20201107, 20261217, 20261218 «Afr: N ...»: commissionSettlementDebtor() decides, no older rule after it
						$settlementDebtor = commissionSettlementDebtor($beskrivelse);
						if ($settlementDebtor !== '') {
							$d_type='D';
							$debet=$settlementDebtor;
						}
					} elseif (substr($beskrivelse,0,4)=='Afr:' && substr($beskrivelse,-8,1)=='-' && substr($beskrivelse,-5,1)=='-') { #20170608
						list($tmp,$debet,$tmp)=explode(" ",$beskrivelse);
						$d_type='D';
					} elseif (substr($beskrivelse,0,12)=='Girobetaling' && is_numeric(substr($beskrivelse,13,11))) { #20200820
						$bank=substr($beskrivelse,13,11);
						$d_type='D';
						$qtxt="select kontonr from adresser where bank_konto = '$bank'";
						if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
							$debet=$r['kontonr'];
						}
					} else { #20211022 | if (strpos($beskrivelse,'+')) { 
						$beskrivelse=urldecode($beskrivelse);
#						$beskrivelse=str_replace('%C3%A6','æ',$beskrivelse);
#						$beskrivelse=str_replace('%C3%B8','ø',$beskrivelse);
#						$beskrivelse=str_replace('%C3%A5','å',$beskrivelse);
#						$beskrivelse=str_replace('+',' ',$beskrivelse);
						if (strlen($beskrivelse) < 25) $qtxt = "select kontonr from adresser where firmanavn='$beskrivelse' ";
						else $qtxt = "select kontonr from adresser where firmanavn like '$beskrivelse%' ";
						$qtxt.= "and art = 'D' and bank_konto != ''";
						$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
						$c=0;
						while ($r=db_fetch_array($q)) {
							$debet=$r['kontonr'];
							$c++;
						}
						($c == 1)?$d_type='D':$debet = 0;	
					} if ($kundenr) { #20220531
						$d_type='D';
						$debet=$kundenr;
					}
					$qtxt = "insert into kassekladde (bilag,transdate,beskrivelse,d_type,debet,k_type,kredit,amount,kladde_id,valuta,afd";
					if ($saldo) $qtxt.=',saldo';
					$qtxt.= " ) values ";
					$qtxt.= "('$bilag','$transdate','$beskrivelse','$d_type','$debet','$ktype',";
					$qtxt.= "'$kontonr','".abs($amount)."','$kladde_id','$currencyCode','$afd'";
					if ($saldo) $qtxt.=",'$saldo'";
					$qtxt.= ")";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$bilag++; #20170630 Flyttet fra over db_mod...
				}
			}
		}
	}
#

fclose($fp);
	} # pass
#xit;
	unlink($filnavn); # sletter filen.
	unlink($filnavn."2"); # sletter filen.
	transaktion('commit');
	print "<meta http-equiv=\"refresh\" content=\"0;URL=kassekladde.php?kladde_id=$kladde_id\">";
	return array();
}
function nummertjek ($nummer){
	$nummer=(float)$nummer;
	$komma = $punktum = 0;
	$retur=1;
	$nummerliste=array("1", "2", "3", "4", "5", "6", "7", "8", "9", "0", ",", ".", "-");
	for ($x=0; $x<strlen($nummer); $x++) {
		if (!in_array(substr($nummer,$x,1), $nummerliste)) {
			$retur=0;
		}
	}
	if ($retur) {
		for ($x=0; $x<strlen($nummer); $x++) {
			if (substr($nummer,$x,1)==',') $komma++;
			elseif (substr($nummer,$x,1)=='.') $punktum++;
		}
		if ((!$komma)&&(!$punktum)) $retur='US';
		elseif (($komma==1)&&(substr($nummer,-3,1)==',')) $retur='DK';
		elseif (($punktum==1)&&(substr($nummer,-3,1)=='.')) $retur='US';
		elseif (($komma==1)&&(!$punktum)) $retur='DK';
		elseif (($punktum==1)&&(!$komma)) $retur='US';	
	}
	return $retur;
}
	
