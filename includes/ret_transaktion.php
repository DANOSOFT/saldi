<?php
// ----------includes/ret_transaktion.php-------------ver 5.1.1-----2026-12-04-----
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
// 
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med DANOSOFT ApS eller anden rettighedshaver til programmet.
//
// Dette program er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
//
// En dansk oversaettelse af licensen kan laeses her:
// http://www.fundanemt.com/gpl_da.html
//
// Copyright (c) 2004-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261204 CL/MMR SST-1073 Saving a new project passes db_modify() its required caller argument and escapes the value with db_escape_string().
//                 The call had only one argument, so every save stopped with a fatal error and the posting kept its project.
//                 The PRJ lookups compare grupper.kodenr only with a whole number in its range, so an empty or text value no longer gives a query error.
//                 The current value and the options are HTML escaped.

ob_start();
@session_start();
$s_id=session_id();
$title="Ret transaktion";
$modulnr=1;
$css="../css/standard.css";
$felter=array('projekt');

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");

$id = if_isset($_GET['id'])*1;
$felt= if_isset($_GET['felt']);
$returside=if_isset($_GET['returside']);
$ny_feltvaerdi=if_isset($_POST['ny_feltvaerdi']);

print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>"; #Tabel1 ->
	print "<tr><td height = 25 align=center valign=top>";
	print "<table width=\"100%\" align=center border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>"; # Tabel 1.1 ->
		print "<tr><td width=\"10%\" $top_bund>";
		print "<a href=\"../finans/kontrolspor.php\" accesskey=\"L\">Luk</a></td>";
		print "<td width=80% $top_bund>Kontrolspor</td>";
		print "<td width=10% $top_bund><br></td></tr>";
	print "</tbody></table></tr>\n"; # <- Tabel 1.1

if (!in_array($felt,$felter)) {
 print "<BODY onLoad=\"javascript:alert('Forsøg på manipulation konstateret - handling afbrudt')\">";
 exit;
}

$r=db_fetch_array(db_select("select $felt from transaktioner where id = '$id'",__FILE__ . " linje " . __LINE__));
$feltvaerdi=$r[$felt];

if ($id && $ny_feltvaerdi && $ny_feltvaerdi!=$feltvaerdi) {
	db_modify("update transaktioner set $felt = '".db_escape_string($ny_feltvaerdi)."' where id = '$id'",__FILE__ . " linje " . __LINE__);
	$feltvaerdi=$ny_feltvaerdi;
}
// grupper.kodenr is an integer column: compare only a value that is a project number, so an empty or text value
// (a posting without a project, or one no PRJ group matches) opens the editor without a query error
$feltvaerdi = (string)$feltvaerdi;
$projektnr = null;
// a whole number with an optional sign, within the integer column's range; leading zeros do not count
if (preg_match('/^([+-]?)0*(\d{1,10})$/', trim($feltvaerdi), $tal)) {
	$heltal = (int)($tal[1] . $tal[2]);
	if ($heltal >= -2147483648 && $heltal <= 2147483647) $projektnr = $heltal;
}
$beskrivelse = '';
if ($projektnr !== null) {
	$r=db_fetch_array(db_select("select beskrivelse from grupper where art = 'PRJ' and kodenr = '$projektnr'",__FILE__ . " linje " . __LINE__));
	if ($r) $beskrivelse = $r['beskrivelse'];
}


print "<form name=\"ret_transaktion\" action=\"ret_transaktion.php?id=$id&felt=$felt&returside=$returside\" method=\"post\">";
 print "<td align=\"center\"><table border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>"; # Tabel 1.2 ->
print "<tr><td align=\"center\" colspan=\"2\"><b>Vælg nyt projektnr og tryk OK</br><hr></br></b></td></tr>";
print "<tr><td><select name=ny_feltvaerdi>";
print "<option value=\"".htmlspecialchars($feltvaerdi, ENT_QUOTES)."\">".htmlspecialchars($feltvaerdi, ENT_QUOTES)." - ".htmlspecialchars((string)$beskrivelse, ENT_QUOTES)."</option>";
$qtxt = "select * from grupper where art = 'PRJ' and kodenr != '0'";
if ($projektnr !== null) $qtxt.= " and kodenr != '$projektnr'";
$q=db_select("$qtxt order by kodenr",__FILE__ . " linje " . __LINE__);
while ($r=db_fetch_array($q)) {
	print "<option value=\"".htmlspecialchars((string)$r['kodenr'], ENT_QUOTES)."\">".htmlspecialchars((string)$r['kodenr'], ENT_QUOTES)." - ".htmlspecialchars((string)$r['beskrivelse'], ENT_QUOTES)."</option>";
}
#print "<tr><td><input type=\"text\" name=ny_feltvaerdi value=\"$feltvaerdi\">";
print "<td><input type=submit value=\"OK\" name=\"submit\"></td></tr>";
print "</tbody></table></td>"; # <- Tabel 1.2
print "</form>\n";
print "</tbody></table>"; # <- Tabel 1
print "</body></html>"; 
  
?>