<?php
// ----------sager/bilag_sager.php------------ver 5.1.1-----2026-12-19-----------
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
// http://www.fundanemt.com/gpl_da.html
//
// Copyright (c) 2004-2026 Danosoft ApS
// ----------------------------------------------------------------------
// Tilføjet fase og kategori fra sagstyring
// 20170303	Tilføjet tilknytning af bilag til kontrolskema i funktion ret_bilag. Søg #20170303
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261103 CL/MMR SD-799 The task names of the forms ("Opgave N") follow the user's language.
// 20261104 LOE SST-940 Format datotid through datotidTilTekst(), so a text date cannot stop the report.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261130 CL/MMR SST-1052 vis_bilag() fetches the file with ncftpRun() (no shell) and renames it in PHP.
// 20261207 CL/MMR SST-1076 Hardened file handling: the unused file name branch and vis_bilag() are removed.
//                 Ids from the request are read as numbers, the category is escaped in SQL and request values in the form.
//                 The page follows the Sager rights (no $permission_key = 'any'); the voucher form's save is retBilagGem().
//                 That save runs before the page draws anything and then redirects to the case.
// 20261208 CL/MMR SST-1076 The voucher form's save runs before the page is drawn; what the includes printed is dropped, so its redirect always works.
//                 Request values in the forms are escaped in the page's charset.
//                 Ids and texts from the request go through bilagRequestId()/bilagRequestText(): a list is no id and no text.
//                 The request is read once at the top; ret_bilag() and retBilagGem() get its values as parameters.
//                 The upload is bilagGemUpload() before anything is drawn, then a redirect; the employee's name is escaped in its insert.
//                 The saved form's fields are read once (bilagRequestFields()).
//                 Nothing is read from the request before the includes; the includes' output is held until the controller has run.
//                 Array defaults use if_array().
//                 The uploader's name is escaped once also for a user without an employee ($brugernavn_raw).
// 20261211 CL/MMR SST-1076 Review: $ansat_id is read once as $ansatId; an auditor (revisor) session has none (includes/online.php).
// 20261211 CL/MMR SST-1134 The upload accepts only the file types in sagerIncludes/bilagUpload.php (others are refused with a message, nothing stored).
//                 The file is named after the id its own insert returns (db_insert_id()), not max(id) for the same second; a row whose file could not be stored is deleted.
//                 The insert casts the id and escapes the category and the uploader's name (sagerBilagUploader()).
//                 The id comes from sagerBilagIndsaet(); when the insert fails (id 0) no file is stored and no row is deleted.
//                 The upload error redraws the form with the description too (upload() takes nine arguments; eight stopped the page).
// 20261211 CL/MMR SST-1076 Merged with SST-1134: the upload uses the type list, own id and uploader from bilagUpload.php.
//                 A refused file type stores nothing and shows the message.
// 20261218 CL/MMR SST-1076 Review: the upload reads the file type from the name as posted and escapes the name with ENT_SUBSTITUTE, so a name with an invalid byte is stored, not skipped; a text field sent as a list stops the upload with a message.
// 20261219 CL/MMR SST-1107 The voucher forms escape the description, the phases and the categories from the database in the page's charset, so a text with " ' or < is shown and saved unchanged.
//                 Review: the phase lists read the phase with ifset(), as their loops run one past the last phase (the empty option).
/**
 * Set by ../includes/online.php, included below:
 * @var string $db
 * @var int $sprog_id
 * @var string $ansat_navn
 * @var string $charset
 * @var string $brugernavn_raw
 * @var int|null $ansat_id The user's employee; not set for an auditor (revisor) session, so it is read once as $ansatId
 */
@session_start();
$s_id = session_id();

include(__DIR__ . "/../includes/connect.php");
// What the includes print is held until the controller below has run: dropped when a save or an upload redirects,
// sent on otherwise (ob_end_flush() before the page is drawn).
ob_start();
include(__DIR__ . "/../includes/online.php");
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . '/sagerIncludes/bilagRequest.php');
include_once(__DIR__ . '/sagerIncludes/bilagUpload.php');
include_once(__DIR__ . '/sagerIncludes/sagerTxt.php');

// Request values, read once here as numbers or texts (sagerIncludes/bilagRequest.php); the code below gets them as
// variables and the functions as parameters. kilde_id comes from the address, else from the form, and so do the values
// that go with it.
$gemBilag = (ifset($_POST, 'ret_bilag') !== null);
$uploadFiler = if_array($_FILES, 'uploadedfile'); // the files PHP received for uploadedfile[]
if (!is_array($uploadFiler)) $uploadFiler = array();
$sag_id   = bilagRequestId($_GET, 'sag_id');
//$sag_id = if_isset($_POST['sag_id']);
$konto_id = bilagRequestId($_GET, 'konto_id');
$kilde_id = bilagRequestId($_GET, 'kilde_id');
$kildeRequest = ($kilde_id > 0) ? $_GET : $_POST;
if ($kilde_id <= 0) {
	$kilde_id = bilagRequestId($_POST, 'kilde_id');
}
$kilde         = bilagRequestText($kildeRequest, 'kilde');
$bilag_id      = bilagRequestId($kildeRequest, 'bilag_id');
$bilag         = bilagRequestText($kildeRequest, 'bilag');
$fokus         = bilagRequestText($kildeRequest, 'fokus');
$fase          = bilagRequestText($kildeRequest, 'fase');
$formFelter    = bilagRequestFields($_POST, array('beskrivelse', 'bilag_fase', 'ny_kategori', 'kategori'));
$gemTekster    = ifset($formFelter, 'allText', false);
$beskrivelse   = ifset($formFelter, array('values', 'beskrivelse'), '');
$bilag_fase    = ifset($formFelter, array('values', 'bilag_fase'), '');
$valgtKategori = trim(ifset($formFelter, array('values', 'ny_kategori'), ''));
if (!$valgtKategori) $valgtKategori = ifset($formFelter, array('values', 'kategori'), '');
$skemaer       = bilagRequestSkemaer($_POST);
$uploadNavne   = ifset($uploadFiler, 'name');

// Her updateres fase, kategori og bilag til bilag + tilknyt af arbejdsseddel: saved before anything is drawn, then back
// to the case (Post/Redirect/Get).
if ($gemBilag && $gemTekster && $bilag_id > 0 && $kilde_id > 0) {
	retBilagGem($bilag_id, $beskrivelse, $bilag_fase, $valgtKategori, $skemaer);
	ob_end_clean();
	header("Location: sager.php?sag_id=$kilde_id&funktion=vis_sag");
	exit;
}

// online.php sets $ansat_id only for a user who is not an auditor (revisor); 0 is no employee.
$ansatId = isset($ansat_id) ? (int) $ansat_id : 0;

// Who uploads: the employee's name, else the user name unescaped (online.php sets $ansat_navn to the already escaped
// $brugernavn for a user without an employee; sagerBilagUploader()); the upload handler escapes it once.
$uploaderNavn = sagerBilagUploader($ansatId, isset($ansat_navn) ? $ansat_navn : '', $brugernavn_raw);

// Her gemmes de valgte filer (upload): before anything is drawn, then back to the case (Post/Redirect/Get). A missing
// file or description, or a file that could not be stored, comes back as a message on the form below. As for the
// voucher form above, a text field sent as a list (ny_kategori[]=..., bilag_fase[]=...) stores nothing: the form shows
// the upload error instead.
$uploadBesked = '';
if ($kilde_id > 0 && !$bilag_id && $uploadNavne) {
	if ($gemTekster) {
		$uploadBesked = bilagGemUpload($kilde_id, $uploadFiler, $beskrivelse, $valgtKategori, $fase, $bilag_fase, $uploaderNavn, $db, $charset, $sprog_id);
	} else {
		$uploadBesked = findtekst('3152|Der er sket en fejl under upload, prøv venligst igen', $sprog_id);
	}
	if ($uploadBesked === '') {
		ob_end_clean();
		header("Location: sager.php?sag_id=$kilde_id&funktion=vis_sag");
		exit;
	}
}
ob_end_flush();


$bg     = "nix";
$header = 'nix';

$menu_sager   = 'id="menuActive"';
$menu_dagbog  = NULL;
$menu_kunder  = NULL;
$menu_loen    = NULL;
$menu_ansatte = NULL;
		
$modulnr = 0;
		
global $brugernavn;
global $db;
global $ansat_navn;
		
$r               =  db_fetch_array(db_select("select * from sager where id='$sag_id'",__FILE__ . " linje " . __LINE__)); // mister sag_id når der oploades??
$sagsnr          = $r['sagsnr'];
$sag_beskrivelse = htmlspecialchars($r['beskrivelse']);
$udf_addr1       = htmlspecialchars($r['udf_addr1']);
$udf_postnr      = $r['udf_postnr'];
$udf_bynavn      = htmlspecialchars($r['udf_bynavn']);
		
include_once __DIR__ . '/../includes/top_header_sager_small.php';
include_once __DIR__ . '/../includes/top_sagsmenu.php';
print "<div id=\"breadcrumbbar\">

			<ul id=\"breadcrumb\">
				<li><a href=\"sager.php\" title=\"".findtekst('2781|Hjem', $sprog_id)."\"><img src=\"../img/home.png\" alt=\"".findtekst('2781|Hjem', $sprog_id)."\" class=\"home\" /></a></li>
				<!--<li><a href=\"#\" title=\"Sample page 1\">Sample page 1</a></li>-->
				<li><a href=\"sager.php?funktion=vis_sag&amp;sag_id=$sag_id&amp;konto_id=$konto_id\" title=\"".findtekst('2792|Sag', $sprog_id).": $sagsnr, $sag_beskrivelse, $udf_addr1, $udf_postnr $udf_bynavn\">".findtekst('2813|Tilbage til sag', $sprog_id)." $sagsnr</a></li>\n";
print "<li>".findtekst('671|Bilag', $sprog_id)."</li>
			</ul>
		</div><!-- end of breadcrumbbar -->\n";
		
//print "<div class=\"maincontentLargeHolder\">\n";
//print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable\">\n";
//print "<tbody>\n";

$filnavn = NULL;

if ($kilde_id > 0) {
	if ($bilag_id) {
		ret_bilag($bilag_id, $kilde, $kilde_id);
	} else upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$uploadBesked,$beskrivelse);
}
################################################################################################################
/**
 * Saves the voucher form "Ret fase & kategori i bilag": description, phase, category and the forms (tjekskema) the
 * voucher is attached to. The texts are escaped for SQL here.
 *
 * @param int $bilagId The voucher's id (bilag.id).
 * @param string $beskrivelse The description as typed.
 * @param string $fase The phase (bilag_fase) as chosen.
 * @param string $kategori The category: the new one typed, else the one chosen.
 * @param list<array{id: int, valg: string}> $skemaer The forms listed in the form, with 'on'/'off' (bilagRequestSkemaer()).
 * @return void
 */
function retBilagGem($bilagId, $beskrivelse, $fase, $kategori, array $skemaer) {
	$bilagId = (int) $bilagId;
	$beskrivelse = db_escape_string((string) $beskrivelse);
	$fase = db_escape_string((string) $fase);
	$kategori = db_escape_string((string) $kategori);
	foreach ($skemaer as $skema) {
		$skemaId = (int) ifset($skema, 'id', 0);
		$r = db_fetch_array(db_select("select * from bilag_tjekskema where bilag_id = '$bilagId' and tjekskema_id = '$skemaId'",__FILE__ . " linje " . __LINE__));
		$chk_id = (int) ifset($r, 'id', 0);
		$chk_tjekskema_id = ifset($r, 'tjekskema_id');
		if (ifset($skema, 'valg', '') == 'on' && !$chk_tjekskema_id) {
			db_modify("INSERT INTO bilag_tjekskema (tjekskema_id,bilag_id) VALUES ('$skemaId','$bilagId')",__FILE__ . " linje " . __LINE__);
		} elseif (ifset($skema, 'valg', '') == 'off' && $chk_tjekskema_id) {
			db_modify("delete from bilag_tjekskema where id = '$chk_id'",__FILE__ . " linje " . __LINE__);
		}
	}
	db_modify("update bilag set beskrivelse='$beskrivelse',bilag_fase='$fase',kategori='$kategori' where id = '$bilagId'",__FILE__ . " linje " . __LINE__);
}
/**
 * Stores the files posted with the upload form "Vedhæft bilag" on a case: one bilag row per file (a number in front
 * of the name when there are several) and the file under bilag/<db>/<case>/<id>.<type>. Every text is escaped for SQL.
 * Only the file types of sagerBilagTilladteFiltyper() are taken; <id> is the id the row's own insert returns.
 *
 * @param int $kildeId The case's id.
 * @param array<string, mixed> $uploadFiler The files PHP received for uploadedfile[] (name, tmp_name, ... as lists).
 * @param string $beskrivelse The description typed.
 * @param string $kategori The category: the new one typed, else the one chosen.
 * @param string $fase The form's phase number (hidden field fase).
 * @param string $bilagFase The phase chosen (bilag_fase).
 * @param string $hvem Who uploads (the employee's name, ansatte.navn).
 * @param string $db The regnskab's database name (names the folder).
 * @param string $charset The page's charset.
 * @param int $sprogId The user's language.
 * @return string '' when every file is stored, else the message for the form (no file, no description, a file type
 *                that is not allowed (nothing stored), or a file that could not be stored).
 */
function bilagGemUpload($kildeId, array $uploadFiler, $beskrivelse, $kategori, $fase, $bilagFase, $hvem, $db, $charset, $sprogId) {
	$navne = if_array($uploadFiler, 'name');
	if (!is_array($navne)) $navne = array();
	$tmpNavne = if_array($uploadFiler, 'tmp_name');
	if (!is_array($tmpNavne)) $tmpNavne = array();
	$foersteNavn = bilagRequestText($navne, 0);
	$harFil = !empty($foersteNavn); // as master: no name, or the name «0», is no file
	if (!$harFil && $beskrivelse) return findtekst('3146|Vælg én eller flere filer der skal uploades', $sprogId);
	if (!$beskrivelse && $harFil) return findtekst('3147|Beskrivelse er ikke udfyldt', $sprogId);
	if (!$harFil && !$beskrivelse) return findtekst('3148|Der mangler både beskrivelse og filer', $sprogId) . "!";
	// Only the file types on the list in sagerIncludes/bilagUpload.php: a post with any other type stores nothing.
	$postedeNavne = array();
	for ($x = 0; $x < count($navne); $x++) $postedeNavne[] = bilagRequestText($navne, $x);
	$afviste = sagerBilagAfvisteFiler($postedeNavne);
	if ($afviste) return sagerBilagAfvistBesked($afviste, $charset, $sprogId);
	$kildeId = (int) $kildeId;
	$fase = (int) $fase;
	$besked = '';
	$count = count($navne);
	for ($x = 0; $x < $count; $x++) {
		$postetNavn = basename(bilagRequestText($navne, $x));
		$filtype = sagerBilagFiltype($postetNavn); // only a type on the list, in lower case, read from the name as posted
		if ($filtype === '') continue; // an empty file field
		$filnavn = htmlentities($postetNavn, ENT_COMPAT | ENT_SUBSTITUTE, $charset); // ENT_SUBSTITUTE replaces a byte that is invalid in the charset, so the name is never ''
		// Hvis der er flere end 1 fil får filerne et nr foran navnet
		$nyfilnavn = ($count > 1) ? ($x + 1) . "_" . $filnavn : $filnavn;
		$datotid = date('U');
		$qtxt = "insert into bilag(navn,filtype,beskrivelse,datotid,assign_to,assign_id,kategori,fase,hvem,bilag_fase) values ";
		$qtxt.= "('".db_escape_string($nyfilnavn)."','".db_escape_string($filtype)."','".db_escape_string((string) $beskrivelse)."',";
		$qtxt.= "'$datotid','sager','$kildeId','".db_escape_string((string) $kategori)."','$fase','".db_escape_string((string) $hvem)."','".db_escape_string((string) $bilagFase)."')";
		$ny_id = sagerBilagIndsaet($qtxt, __FILE__ . " linje " . __LINE__); // the row's own id names the file, 0 when the insert failed
		if (!file_exists("../bilag/".$db."/".$kildeId)) {
			if (!file_exists("../bilag")) mkdir("../bilag",0777);
			if (!file_exists("../bilag/".$db)) mkdir("../bilag/".$db,0777);
			if (!file_exists("../bilag/".$db."/".$kildeId)) mkdir("../bilag/".$db."/".$kildeId);
		}
		$tmp = "../bilag/".$db."/".$kildeId."/".$ny_id.".".$filtype;
		if ($ny_id <= 0 || !move_uploaded_file(bilagRequestText($tmpNavne, $x), $tmp)) { // nothing is stored without its own row
			if ($ny_id > 0) db_modify("delete from bilag where id = '$ny_id'", __FILE__ . " linje " . __LINE__); // no row without its file
			$besked = findtekst('3152|Der er sket en fejl under upload, prøv venligst igen', $sprogId);
		}
	}
	return $besked;
}
/**
 * Draws the upload form "Vedhæft bilag" for a case.
 *
 * @param int $kilde_id The case's id.
 * @param string $kilde Where the page was opened from ('sager').
 * @param int $bilag_id The voucher's id (0 for a new one).
 * @param string $bilag A value the form passes on.
 * @param string $fokus A value the form passes on.
 * @param string|null $filnavn Not used.
 * @param string $fase A value the form passes on.
 * @param string $messages The message shown above the button.
 * @param string|null $beskrivelse The description typed so far.
 * @return void
 */
function upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$messages,$beskrivelse){
	global $charset;
	global $sprog_id;


	if ($kilde=='sager') {
		$x=0;
		$q=db_select("select distinct(kategori) from bilag where assign_to = 'sager' order by kategori",__FILE__ . " linje " . __LINE__);
		while ($r=db_fetch_array($q)) {
			if ($r['kategori']) {
				$x++;
				$sags_kat[$x]=$r['kategori'];
			}
		}
	}

	// Query til fase
	$bilag_status = NULL;
	if ($kilde=='sager') {
		$x=0;
		$q = db_select("select * from tjekliste where assign_to = 'sager' and assign_id = '0' order by fase",__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$tjek_id[$x]=$r['id'];
			$tjek_sub_id[$x]=$r['sub_id'];
			$tjek_punkt[$x]=$r['tjekpunkt'];
			$tjek_fase[$x]=$r['fase']*1;
			$x++;
		}
	}
	print "<div class=\"maincontentLargeHolder\">\n";
	print "<form enctype=\"multipart/form-data\" action=\"bilag_sager.php?sag_id=$kilde_id\" method=\"POST\">\n";
	print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable\">\n";
	print "<tbody>\n";
	print "<tr><td width=\"100%\" align=\"center\">\n";
	print "<table width=\"500\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid lightgray; #padding: 0pt 0pt 1px;\">\n";
	print "<tbody>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=\"center\"><h3>".findtekst('1411|Vedhæft bilag', $sprog_id)."</h3></td></tr>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=center><br>\n";

	print "<input type=\"hidden\" name=\"MAX_FILE_SIZE\" value=\"100000000\">\n";
	print "<input type=\"hidden\" name=\"kilde_id\" value=\"".(int) $kilde_id."\">\n";
	print "<input type=\"hidden\" name=\"kilde\" value=\"".htmlspecialchars((string) $kilde, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"bilag_id\" value=\"".(int) $bilag_id."\">\n";
	print "<input type=\"hidden\" name=\"bilag\" value=\"".htmlspecialchars((string) $bilag, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"fokus\" value=\"".htmlspecialchars((string) $fokus, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"fase\" value=\"".htmlspecialchars((string) $fase, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";

	print "</td></tr>\n";
	print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td><input style=\"width:400px\" type=\"text\" name=\"beskrivelse\" value=\"".htmlspecialchars((string) $beskrivelse, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\"></td></tr>\n";
	print "<tr><td>".findtekst('2836|Fase', $sprog_id)."</td><td><select style=\"width:400px\" name=\"bilag_fase\">\n";
	for($y=0;$y<=count($tjek_id);$y++) {
		$punkt = ifset($tjek_punkt, $y); // null one past the last phase: the empty option
		$punktHtml = htmlspecialchars((string) $punkt, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
		if ($bilag_status==$punkt) print "<option value=\"$punktHtml\">$punktHtml</option>";
	}
	for($y=0;$y<=count($tjek_id);$y++) {
		$punkt = ifset($tjek_punkt, $y); // null one past the last phase: the empty option
		$punktHtml = htmlspecialchars((string) $punkt, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
		if ($bilag_status!=$punkt) print "<option value=\"$punktHtml\">$punktHtml</option>";
	}
	print "</select></td></tr>\n";
	if ($sags_kat[1]) {
		print "<tr><td>".findtekst('2837|Kategori', $sprog_id)."</td><td><select style=\"width:400px\" name=\"kategori\">\n";
		print "<option value=\"\">&nbsp;</option>\n";
		$x=1;
		while ($sags_kat[$x]) {
			$katHtml = htmlspecialchars((string) $sags_kat[$x], ENT_QUOTES | ENT_SUBSTITUTE, $charset);
			print "<option value=\"$katHtml\">$katHtml</option>\n";
			$x++;
		}
		print "</select></td></tr>\n";
	}
	print "<tr><td>".findtekst('3154|Evt. ny kategori', $sprog_id)."</td><td><input style=\"width:400px\" type=\"text\" name=\"ny_kategori\"></td></tr>\n";

	// Tilføj [] i name og multiple for at vælge flere filer til opload
	print "<tr><td>".findtekst('3150|Vælg bilag', $sprog_id).":</td><td><input class=\"inputbox\" name=\"uploadedfile[]\" type=\"file\" multiple/><br /></td></tr>\n";
	print "<tr><td colspan=\"2\" align=\"center\"><i style=\"color:red;\">&nbsp;$messages</i></td></tr>\n";
	//print "<tr><td colspan=\"2\" align=\"center\"><i style=\"color:red;\">";
	//$count= count($messages); for ($i =0; $i < $count; $i++){echo $messages[$i]."<br>";}
	//print "</i></td></tr>\n";
	print "<tr><td colspan=\"2\" align=\"center\"><input type=\"submit\" class=\"button gray medium\" value=\"".findtekst('1078|Hent', $sprog_id)."\" /></td></tr>\n";
	print "</tbody>\n";
	print "</table>\n";
	print "</td></tr>\n";
	print "</tbody>\n";
	print "</table>\n";
	print "</form>\n";
	print "</div><!-- end of maincontentLargeHolder -->\n";
}
/*
function upload_til_ftp($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn){
	global $charset;
	global $db;
	global $bruger_id;
	global $exec_path;

	if (!isset($exec_path)) $exec_path="/usr/bin";
	
	if (file_exists("../temp/$db/$filnavn")) {
		
		$ftpfilnavn="bilag_".$bilag_id;
		
		$r=db_fetch_array(db_select("select * from grupper where art='FTP'",__FILE__ . " linje " . __LINE__));
		$box1=$r['box1'];
		$box2=$r['box2'];
		$box3=$r['box3'];
		if ($kilde=="kassekladde") {
			$mappe=$r['box4'];
			$undermappe="kladde_$kilde_id";
			$ftpfilnavn="bilag_".$bilag_id;
		} else {
			$mappe=$r['box5'];
			$undermappe="debitor_$kilde_id";
			$ftpfilnavn="doc_".$bilag_id;
		}
		$fp=fopen("../temp/$db/ftpscript.$bruger_id","w");
		if ($fp) {
			fwrite ($fp, "mkdir $mappe\ncd $mappe\nmkdir $undermappe\ncd $undermappe\nput $ftpfilnavn\nbye\n");
		}
		fclose($fp);
		$fp=fopen("../temp/$db/ftplog","w");
		fwrite ($fp, "cd ../temp/$db\n\rmv \"$filnavn\" \"$ftpfilnavn\"\n\r$exec_path/ncftp ftp://$box2:$box3@$box1\n\rrm $ftpfilnavn\n\r");
		fclose($fp);
		$kommando="cd ../temp/$db\nmv \"$filnavn\" \"$ftpfilnavn\"\n$exec_path/ncftp ftp://".$box2.":".$box3."@".$box1." < ftpscript.$bruger_id >> ftplog\nrm $ftpfilnavn\n";#rm ftpscript.$bruger_id";
		system ($kommando);
		$fp=fopen("../temp/$db/ftpscript.$bruger_id","w");
		if ($fp) {
			fwrite ($fp, "cd $mappe\ncd $undermappe\nget $ftpfilnavn\nbye\n");
		}
		fclose($fp);
		$kommando="cd ../temp/$db\n$exec_path/ncftp ftp://".$box2.":".$box3."@".$box1." < ftpscript.$bruger_id >> ftplog\n";
		system ($kommando);
		$langt_filnavn="../temp/$db/".$ftpfilnavn;
		if (file_exists($langt_filnavn)) {
			$filnavn=db_escape_string($filnavn);
			db_modify("update $kilde set dokument='$filnavn' where id='$bilag_id'",__FILE__ . " linje " . __LINE__);
			print "<BODY onLoad=\"javascript:alert('$filnavn er indl&aelig;st')\">";
		} else {
			print "<BODY onLoad=\"javascript:alert('indl&aelig;sning af $filnavn fejlet')\">";
		}
	} print "<BODY onLoad=\"javascript:alert('indl&aelig;sning af $filnavn fejlet')\">";
	if ($kilde=="kassekladde") $tmp="../finans/kassekladde.php?kladde_id=$kilde_id&fokus=$fokus";
	else $tmp="../debitor/historikkort.php?id=$kilde_id";
	print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">";
}
*/
/**
 * Draws the voucher form "Ret fase & kategori i bilag" for a case's voucher.
 *
 * @param int $bilag_id The voucher's id (bilag.id), as the page read it.
 * @param string $kilde Where the page was opened from ('sager').
 * @param int $kilde_id The case's id.
 * @return void
 */
function ret_bilag($bilag_id, $kilde, $kilde_id) {
	global $charset;
	global $sprog_id;
	
	$bilag_id=(int) $bilag_id;
	$kilde_id=(int) $kilde_id;
	
	// Query til kategori
	if ($kilde=='sager') {
		$x=0;
		$q=db_select("select distinct(kategori) from bilag where assign_to = 'sager' order by kategori",__FILE__ . " linje " . __LINE__);
		while ($r=db_fetch_array($q)) {
			if ($r['kategori']) {
				$x++;
				$sags_kat[$x]=$r['kategori'];
			}
		}
	}

	// Query til fase
	if ($kilde=='sager') {
		$x=0;
		$q = db_select("select * from tjekliste where assign_to = 'sager' and assign_id = '0' order by fase",__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$tjek_id[$x]=$r['id'];
			$tjek_sub_id[$x]=$r['sub_id'];
			$tjek_punkt[$x]=$r['tjekpunkt']; 
			$tjek_fase[$x]=$r['fase']*1;
			$x++;
		}
	}

	$r=db_fetch_array(db_select("select * from bilag where id='$bilag_id'",__FILE__ . " linje " . __LINE__));
	$bilag_beskrivelse=$r['beskrivelse'];
	$bilag_fase=$r['bilag_fase'];
	$bilag_kategori=$r['kategori'];
	/*
	// Query til arbejdsseddel id
	$r=db_fetch_array(db_select("select * from tjekliste where assign_to = 'sager' and fase = '1' and assign_id = '0' ",__FILE__ . " linje " . __LINE__)); 
	$tjekliste_id=$r['id'];
	//echo "$tjekliste_id<br>";
	*/
	// Query til arbejdssedler på sagen
	if ($kilde=='sager') { #20170303
		$x=0;
		$q = db_select("SELECT tjekskema.id as tjekskemaid,tjekskema.tjekliste_id,tjekskema.datotid,tjekskema.opg_navn,tjekskema.hvem,bilag_tjekskema.id as bilag_tjekskema_id,bilag_tjekskema.tjekskema_id,bilag_tjekskema.bilag_id FROM tjekskema 
										LEFT JOIN bilag_tjekskema ON tjekskema.id = bilag_tjekskema.tjekskema_id AND bilag_tjekskema.bilag_id = '$bilag_id'
										WHERE sag_id = '$kilde_id' ORDER BY tjekskema.id",__FILE__ . " linje " . __LINE__); //  AND tjekliste_id = '$tjekliste_id'
		while ($r = db_fetch_array($q)) {
			$tjekskema_id[$x]=$r['tjekskemaid']*1;
			$tjekskema_tjekliste_id[$x]=$r['tjekliste_id'];
			$tjekskema_dato[$x]=datotidTilTekst($r['datotid'], 'd-m-Y');
			$tjekskema_opg[$x]=htmlspecialchars($r['opg_navn']);
			$tjekskema_hvem[$x]=htmlspecialchars($r['hvem']);
			$bilag_tjekskema_id[$x]=$r['bilag_tjekskema_id'];
			$bilag_tjekskema_tjekskema_id[$x]=$r['tjekskema_id'];
			$bilag_tjekskema_bilag_id[$x]=$r['bilag_id'];
			$x++;
		}
	}

	print "<div class=\"maincontentLargeHolder\">\n";
	print "<form method=\"post\" action=\"bilag_sager.php?sag_id=$kilde_id&amp;bilag_id=$bilag_id\">\n";
	print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable\">\n";
	print "<tbody>\n";
	print "<tr><td width=\"100%\" align=\"center\">\n";
	print "<table width=\"600\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid lightgray; padding: 0pt 0pt 1px;\">\n";
	print "<tbody>\n";
	print "<tr><td width=\"100%\" align=\"center\">\n";
	print "<table width=\"500\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\">\n";
	print "<tbody>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=\"center\">".findtekst('3151|Ret fase & kategori i bilag', $sprog_id)."</td></tr>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=center><br>\n";

	print "<input type=\"hidden\" name=\"kilde_id\" value=\"$kilde_id\">\n";
	print "<input type=\"hidden\" name=\"kilde\" value=\"".htmlspecialchars((string) $kilde, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"bilag_id\" value=\"$bilag_id\">\n";

	print "</td></tr>\n";
	if ($kilde=='sager') {
		print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td><input style=\"width:400px\" type=\"text\" name=\"beskrivelse\" value=\"".htmlspecialchars((string) $bilag_beskrivelse, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\"></td></tr>\n";
		//print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td><b>$bilag_beskrivelse</b></td></tr>\n";
		print "<tr><td>".findtekst('2836|Fase', $sprog_id)."</td><td><select style=\"width:400px\" name=\"bilag_fase\">\n";
		for($y=0;$y<=count($tjek_id);$y++) {
			$punkt = ifset($tjek_punkt, $y); // null one past the last phase: the empty option
			$punktHtml = htmlspecialchars((string) $punkt, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
			if ($bilag_fase==$punkt) print "<option value=\"$punktHtml\">$punktHtml&nbsp;</option>";
		}
		for($y=0;$y<=count($tjek_id);$y++) {
			$punkt = ifset($tjek_punkt, $y); // null one past the last phase: the empty option
			$punktHtml = htmlspecialchars((string) $punkt, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
			if ($bilag_fase!=$punkt) print "<option value=\"$punktHtml\">$punktHtml&nbsp;</option>";
		}
		print "</select></td></tr>\n";
		if ($sags_kat[1]) {
			print "<tr><td>".findtekst('2837|Kategori', $sprog_id)."</td><td><select style=\"width:400px\" name=\"kategori\">\n";
			if ($bilag_kategori==NULL) print "<option value=\"\">&nbsp;</option>\n";
			$x=1;
			while ($sags_kat[$x]) {
				$katHtml = htmlspecialchars((string) $sags_kat[$x], ENT_QUOTES | ENT_SUBSTITUTE, $charset);
				if ($bilag_kategori==$sags_kat[$x]) print "<option value=\"$katHtml\">$katHtml</option>\n";
				$x++;
			}
			$x=1;
			while ($sags_kat[$x]) {
				$katHtml = htmlspecialchars((string) $sags_kat[$x], ENT_QUOTES | ENT_SUBSTITUTE, $charset);
				if ($bilag_kategori!=$sags_kat[$x]) print "<option value=\"$katHtml\">$katHtml</option>\n";
				$x++;
			}
			if ($bilag_kategori!=NULL) print "<option value=\"\">&nbsp;</option>\n";
			print "</select></td></tr>\n";
		}
		#print "<tr><td>".findtekst('3154|Evt. ny kategori', $sprog_id)."</td><td><input style=\"width:400px\" type=\"text\" name=\"ny_kategori\"></td></tr>\n";
	}

	#print "<tr><td>".findtekst('3150|Vælg bilag', $sprog_id).":</td><td><input class=\"inputbox\" name=\"uploadedfile\" type=\"file\" /><br /></td></tr>\n";
	print "<tr><td colspan=\"2\"><br></td></tr>\n";
	print "</tbody>\n";
	print "</table>\n";

	if ($tjekskema_id) { #20170303
		print "<table border=\"0\" cellspacing=\"0\" width=\"486\" class=\"dataTableNone\">
				<!--<colgroup>
					<col width=\"100\">
					<col width=\"100\">
					<col width=\"250\">
					<col width=\"50\">
				</colgroup>-->
				<tbody>
					<tr>
						<td colspan=\"5\"><p><b>".findtekst('3155|Tilknyt bilag til skema', $sprog_id).":</b></p></td>
					</tr>
					<tr class=\"tableBilagSagerHead\">
						<td><p>".findtekst('2824|Skema', $sprog_id)."</p></td>
						<td><p>".findtekst('2800|Opgave', $sprog_id)."</p></td>
						<td><p>".findtekst('438|Dato', $sprog_id)."</p></td>
						<td><p>".findtekst('3133|Konduktør', $sprog_id)."</p></td>
						<td>&nbsp;</td>
					</tr>
				</tbody>\n";

		print "<tbody class=\"tableBilagSagerZebra\">\n";
		for ($x=0;$x<count($tjekskema_id);$x++) {
			$skemacheked = NULL;
			$tjekpunkt = NULL;
		
			($bilag_tjekskema_tjekskema_id[$x] == $tjekskema_id[$x])?$skemacheked = 'checked':$skemacheked = NULL;
		
			$r=db_fetch_array(db_select("select * from tjekliste where id='$tjekskema_tjekliste_id[$x]'",__FILE__ . " linje " . __LINE__));
			$tjekpunkt=$r['tjekpunkt'];
		
			print "<tr>
						<td><p>$tjekpunkt</p></td>
						<td><p>".opgave_navn_txt($tjekskema_opg[$x])."&nbsp;</p></td>
						<td><p>$tjekskema_dato[$x]</p></td>
						<td><p>$tjekskema_hvem[$x]</p></td>
						<td style=\"text-align: center;\"><input type=\"hidden\" name=\"skemavalg[$x]\" value=\"off\"><input type=\"checkbox\" name=\"skemavalg[$x]\" $skemacheked><input type=\"hidden\" name=\"tjekskema[$x]\" value=\"$tjekskema_id[$x]\"></td>
					</tr>";
		}
		print "</tbody>\n";
		print "<tbody><tr><td class=\"tableBilagSagerBorder\" colspan=\"5\">&nbsp;</td></tr></tbody>\n";
		print "</table>\n";
	}

	print "<table width=\"500\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\">\n";
	print "<tbody>\n";
	print "<tr><td colspan=\"2\" align=\"center\"><input type=\"submit\" name=\"ret_bilag\" class=\"button gray medium\" value=\"".findtekst('3|Gem', $sprog_id)."\" /></td></tr>\n";
	print "</tbody>\n";
	print "</table>\n";
	print "</td></tr>\n";
	print "</tbody>\n";
	print "</table><!-- end of datatable -->\n";
	print "</td></tr>\n";
	print "</tbody>\n";
	print "</table><!-- end of 3px border table -->\n";
	print "</form>\n";
	print "</div><!-- end of maincontentLargeHolder -->\n";
}
//print "</tbody></table>";
print "</div><!-- end of wrapper2 -->\n";