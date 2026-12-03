<?php #topkode_start
@session_start();
$s_id=session_id();

// ---------debitor/oioubl_dok.php----ver 5.1.1---2026-12-03---------
// LICENS
//
// Dette program er fri software. Du kan gendistribuere det og / eller
// modificere det under betingelserne i GNU General Public License (GPL)
// som er udgivet af The Free Software Foundation; enten i version 2
// af denne licens eller en senere version efter eget valg.
// Fra og med version 3.2.2 dog under iagttagelse af følgende:
// 
// Programmet må ikke uden forudgående skriftlig aftale anvendes
// i konkurrence med DANOSOFT ApS eller anden rettighedshaver til programmet.
// 
// Programmet er udgivet med haab om at det vil vaere til gavn,
// men UDEN NOGEN FORM FOR REKLAMATIONSRET ELLER GARANTI. Se
// GNU General Public Licensen for flere detaljer.
// 
// En dansk oversaettelse af licensen kan laeses her:
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
//
// 2012.09.20 Tilføjet integration med ebconnect
// 2015.12.23 Rettet addslashes til db_escape_string
// 2026.08.14 Sawaneh SST-726 Int-cast id and whitelist doktype from request
// 2026.08.28 CL MB-22: valideringsfejl-mailadresse rettet fra oio@saldi.dk til Support@danosoft.dk
//
#$testdok="Tester"; # Skal slettes naar test er faerdig
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261130 CL/MMR SST-1052 The OIOUBL file is sent and checked with ncftpPutVerified() (no shell); one alert per outcome.
// 20261203 CL/MMR SST-1052 A send that could not be checked by downloading it again says so and asks the user to check with ebConnect before sending again, instead of "fejlet".
$css="../css/standard.css";

#$form=array();

include("../includes/connect.php");
$permission_key = 'debitor.ordre';
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/oioublfunk.php");
include("../includes/var2str.php");
include("../includes/topline_settings.php");

$id        = (int)if_isset($_GET, 0,['id']);
$doktype   = strtolower(if_isset($_GET, '', ['doktype']));
if ($doktype != "faktura" && $doktype != "kreditnota") {
	$doktype = "";
}
// overriden immediately after by the next line, so this is redundant
//$returside = if_isset($_GET, null, ['returside']);
if ($popup) $returside = "../includes/luk.php";
else $returside = "ordre.php?id=$id";


$bg = "nix";

## TIL TEST - START
#$id = 2;
#$doktype = "faktura";
## TIL TEST - END

# Udskriv OIOUBL-faktura
$printfilnavn = "doktype-".$doktype."_dokid-".$id.".xml";
$testdok      = NULL;

if ( ! file_exists("../temp/$db") ) mkdir("../temp/$db", 0775);


print "<div align=\"center\">
<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>
	<tr><td height = \"25\" align=\"center\" valign=\"top\">
		<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"4\" cellpadding=\"0\"><tbody>";
		if ($menu=='S') {
			print "
			<td width=\"10%\" align=center><a href=\"$returside\" accesskey=L>
			<button class='center-btn' style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor = 'pointer'\">Luk</button></a></div></td>
			<td width=\"80%\" style='$topStyle' align=center>$title</a></div></td>
			<td width=\"10%\" style='$topStyle' align=center><br></div></td>";
		} else {
			print "
			<td width=\"10%\" align=center><div class=\"top_bund\"><a href=\"$returside\" accesskey=L>Luk</a></div></td>
			<td width=\"80%\" align=center><div class=\"top_bund\">$title</a></div></td>
			<td width=\"10%\" align=center><div class=\"top_bund\"><br></div></td>";
		}
		print "
		</tr>
		</tbody></table>
	</td></tr>
 <tr><td valign=\"top\">
<table cellpadding=\"1\" cellspacing=\"1\" border=\"0\" width=\"100%\" valign = \"top\">
<tbody>";


$fp=fopen("../temp/$db/$printfilnavn","w");
if ((strtolower($doktype)=="faktura")||(strtolower($doktype)=="kreditnota")) fwrite($fp,oioubldoc_faktura($id, $doktype, $testdok));
fclose($fp);

// 2012.09.20 Integration med ebconnect.
$r=db_fetch_array(db_select("select box8 from grupper where art = 'DIV' and kodenr = '2'",__FILE__ . " linje " . __LINE__));
if ($r['box8']) {
	list($oiourl,$oiobruger,$oiokode)=explode(chr(9),$r['box8']);
	if ($oiourl&&$oiobruger&&$oiokode) {
		require_once(__DIR__ . '/../includes/ncftpFunc.php');
		// Sent and checked by downloading it again into a fresh folder (ncftpPutVerified()); the local XML is kept.
		$sent = ncftpPutVerified($oiourl, $oiobruger, $oiokode, array("set confirm-close no"), array(), "../temp/$db", $printfilnavn, $printfilnavn, "oioftplog");
		$langt_filnavn="../temp/$db/".$printfilnavn;
		// One message per outcome (the credential hint used to follow every send, also a successful one).
		if ($sent && file_exists($langt_filnavn)) {
			$printfilnavn=db_escape_string($printfilnavn);
			print "<BODY onLoad=\"javascript:alert('$printfilnavn er afsendt')\">";
		} else {
			print "<BODY onLoad=\"javascript:alert('Afsendelse af $printfilnavn kunne ikke bekr&aelig;ftes: filen kunne ikke hentes tilbage fra ebConnect. Tjek hos ebConnect, om filen er modtaget, f&oslash;r du sender igen, og tjek brugernavn og adgangskode til ftp hos ebConnect')\">";
		}
	} else {
		print "<BODY onLoad=\"javascript:alert('Afsendelse af $printfilnavn fejlet tjek brugernavn og adgangskode til ftp hos ebConnect')\">";
	}
	print "<meta http-equiv=\"refresh\" content=\"0;URL=$returside\">";

} else {

	print "\n\n\n<h1>Gem OIOUBL-filen</h1>\n\n";
	print "<p>Gem OIOUBL-filen ved at h&oslash;jreklikke p&aring; linket nedenfor og v&aelig;lge <b>Gem link som...</b> eller lignende.</p>\n\n";
	print "<p><a href=\"../temp/$db/$printfilnavn\" title=\"Gem OIOUBL-filen ved at h&oslash;jreklikke p&aring; linket og v&aelig;lge 'Gem link som...' eller lignende\">";
	print "OIOUBL-filen $printfilnavn</a></p>\n\n";

	print "\n<h1>Send OIOUBL-filen</h1>\n\n";
	print "Du kan bl.a. sende oioubl-filen via <a href=\"http://www.sproom.net\" target=\"blank\">Sproom</a>\n\n";

	print "\n<h1>Test OIOUBL-filen</h1>\n\n";
	print "<p>Hvis du vil teste OIOUBL-filen kan validering af filen ske med \n";
	print "<a href=\"https://oioubl-demo.nemhandel.dk/validation\" title=\"ITST - OIOUBL Online Validator\" target=\"blank\">OIOUBL Validator</a>.</p>\n";
	print "<p>Hvis OIOUBL-filen ikke validerer, s&aring; send filen vedlagt en e-mail til \n";
	print "<a href=\"mailto:Support@danosoft.dk\">Support@danosoft.dk</a>, s&aring; vi kan finde &aring;rsagen. P&aring; forh&aring;nd tak.</p>\n\n";  

}

print "</body></html>";

?>
