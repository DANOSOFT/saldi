<?php
// ----------sager/bilag_ansatmappe.php------------ver 5.1.1-----2026.12.18-----------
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
//
/*              SKAL RETTES TIL             */
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261130 CL/MMR SST-1052 vis_bilag() fetches the file with ncftpRun() (no shell) and renames it in PHP.
// 20261207 CL/MMR SST-1076 Hardened file handling: the unused file name branch and vis_bilag() are removed.
//                 Ids from the request and the session's ans_id are read as numbers and request values are escaped in the form.
//                 The page follows the Sager rights (no $permission_key = 'any').
// 20261208 CL/MMR SST-1076 Request values in the forms are escaped in the page's charset.
//                 Ids and texts from the request go through bilagRequestId()/bilagRequestText(): a list is no id and no text.
//                 The request is read once at the top; the save is gemAnsatmappeBilag() before anything is drawn, then a redirect.
//                 For that save the output of the includes is buffered and dropped.
//                 ret_bilag() and upload() get the values as parameters.
//                 The upload is ansatmappeGemUpload() before anything is drawn, then a redirect; the employee's name is escaped in its insert.
//                 The saved form's fields are read once (bilagRequestFields()).
//                 Nothing is read from the request before the includes; the includes' output is held until the controller has run.
//                 Array defaults use if_array().
//                 The uploader's name is escaped once also for a user without an employee ($brugernavn_raw).
// 20261211 CL/MMR SST-1076 Review: $ansat_id is read once as $ansatId; an auditor (revisor) session has none (includes/online.php).
// 20261211 CL/MMR SST-1134 The upload accepts only the file types in sagerIncludes/bilagUpload.php (others are refused with a message, nothing stored).
//                 The file is named after the id its own insert returns (db_insert_id()), not max(id) for the same second; a row whose file could not be stored is deleted.
//                 The insert casts the id and escapes the uploader's name (sagerBilagUploader()).
//                 The id comes from sagerBilagIndsaet(); when the insert fails (id 0) no file is stored and no row is deleted.
//                 The upload error redraws the form with the description too (upload() takes nine arguments; eight stopped the page).
// 20261211 CL/MMR SST-1076 Merged with SST-1134: the upload uses the type list, own id and uploader from bilagUpload.php.
//                 A refused file type stores nothing and shows the message.
// 20261218 CL/MMR SST-1076 Review: the upload reads the file type from the name as posted and escapes the name with ENT_SUBSTITUTE, so a name with an invalid byte is stored, not skipped.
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
$s_id=session_id();

include(__DIR__ . "/../includes/connect.php");
// What the includes print is held until the controller below has run: dropped when a save or an upload redirects,
// sent on otherwise (ob_end_flush() before the page is drawn).
ob_start();
include(__DIR__ . "/../includes/online.php");
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . '/sagerIncludes/bilagRequest.php');
include_once(__DIR__ . '/sagerIncludes/bilagUpload.php');

// Request values, read once here as numbers or texts (sagerIncludes/bilagRequest.php); the code below gets them as
// variables and the functions as parameters. kilde_id comes from the address, else from the form, and so do the values
// that go with it.
$gemBilag = (ifset($_POST, 'ret_bilag') !== null);
$uploadFiler = if_array($_FILES, 'uploadedfile'); // the files PHP received for uploadedfile[]
if (!is_array($uploadFiler)) $uploadFiler = array();
$ans_id        = bilagRequestId($_SESSION, 'ans_id'); // set from the address by medarbejdermappe.php
$ansatmappe_id = bilagRequestId($_GET, 'ansatmappe_id');
// online.php sets $ansat_id only for a user who is not an auditor (revisor); 0 is no employee.
$ansatId = isset($ansat_id) ? (int) $ansat_id : 0;
if (!$ans_id) $ans_id = $ansatId; // the user's employee
$kilde_id = bilagRequestId($_GET, 'kilde_id');
$kildeRequest = ($kilde_id > 0) ? $_GET : $_POST;
if ($kilde_id <= 0) {
	$kilde_id = bilagRequestId($_POST, 'kilde_id');
}
$kilde       = bilagRequestText($kildeRequest, 'kilde');
$bilag_id    = bilagRequestId($kildeRequest, 'bilag_id');
$bilag       = bilagRequestText($kildeRequest, 'bilag');
$fokus       = bilagRequestText($kildeRequest, 'fokus');
$fase        = bilagRequestText($kildeRequest, 'fase');
$formFelter  = bilagRequestFields($_POST, array('beskrivelse'));
$gemTekster  = ifset($formFelter, 'allText', false);
$beskrivelse = ifset($formFelter, array('values', 'beskrivelse'), '');
$uploadNavne = ifset($uploadFiler, 'name');

// Her updateres beskrivelsen af bilaget: saved before anything is drawn, then back to the folder (Post/Redirect/Get).
if ($gemBilag && $gemTekster && $bilag_id > 0 && $kilde_id > 0) {
	gemAnsatmappeBilag($bilag_id, $beskrivelse);
	ob_end_clean();
	header("Location: medarbejdermappe.php?funktion=vis_ansatmappe&ansatmappe_id=$kilde_id");
	exit;
}

// Who uploads: the employee's name, else the user name unescaped (online.php sets $ansat_navn to the already escaped
// $brugernavn for a user without an employee; sagerBilagUploader()); the upload handler escapes it once.
$uploaderNavn = sagerBilagUploader($ansatId, isset($ansat_navn) ? $ansat_navn : '', $brugernavn_raw);

// Her gemmes de valgte filer (upload): before anything is drawn, then back to the folder (Post/Redirect/Get). A missing
// file or description, or a file that could not be stored, comes back as a message on the form below.
$uploadBesked = '';
if ($kilde_id > 0 && !$bilag_id && $uploadNavne) {
	$uploadBesked = ansatmappeGemUpload($kilde_id, $ans_id, $uploadFiler, $beskrivelse, $uploaderNavn, $db, $charset, $sprog_id);
	if ($uploadBesked === '') {
		ob_end_clean();
		header("Location: medarbejdermappe.php?funktion=vis_ansatmappe&ansatmappe_id=$kilde_id");
		exit;
	}
}
ob_end_flush();

//$sag_id=if_isset($_GET['sag_id']);
//$sag_id=if_isset($_POST['sag_id']);
//$konto_id=if_isset($_GET['konto_id']);


$bg                    = "nix";
$header                = 'nix';

$menu_sager            = NULL;
$menu_dagbog           = NULL;
$menu_kunder           = NULL;
$menu_loen             = NULL;
$menu_ansatte          = NULL;
$menu_certificering    = NULL;
$menu_medarbejdermappe = 'id="menuActive"';
		
$modulnr = 0;
		
global $brugernavn;
global $db;
global $ansat_navn;
global $ansat_id;
		
	
		
/*
		$r=db_fetch_array(db_select("select * from sager where id='$sag_id'",__FILE__ . " linje " . __LINE__)); // mister sag_id når der oploades??
		$sagsnr=$r['sagsnr'];
		$sag_beskrivelse=htmlspecialchars($r['beskrivelse']);
		$udf_addr1=htmlspecialchars($r['udf_addr1']);
		$udf_postnr=$r['udf_postnr'];
		$udf_bynavn=htmlspecialchars($r['udf_bynavn']);
		*/
		
$r=db_fetch_array(db_select("select * from ansatmappe where id='$ansatmappe_id'",__FILE__ . " linje " . __LINE__));
$ansatmappebeskrivelse=htmlspecialchars($r['beskrivelse']);
		
include_once __DIR__ . '/../includes/top_header_sager_small.php';
include_once __DIR__ . '/../includes/sagsmenu.php';
		
//echo "ansat_id: $ansat_id<br>";echo "ans_id: $ans_id";
		
print "<div id=\"breadcrumbbar\">

			<ul id=\"breadcrumb\">
				<li>";
if (substr($sag_rettigheder,2,1)) print "<a href=\"sager.php\" title=\"".findtekst('2781|Hjem', $sprog_id)."\"><img src=\"../img/home.png\" alt=\"".findtekst('2781|Hjem', $sprog_id)."\" class=\"home\" /></a>";
else print "<a href=\"#\" title=\"".findtekst('2781|Hjem', $sprog_id)."\"><img src=\"../img/home.png\" alt=\"".findtekst('2781|Hjem', $sprog_id)."\" class=\"home\" /></a>";
print "</li>
				<li><a href=\"loen.php\" title=\"".findtekst('2787|Lønliste', $sprog_id)."\">".findtekst('2784|Løn', $sprog_id)."</a></li>
				<li><a href=\"medarbejdermappe.php\" title=\"".findtekst('3093|Medarbejdermappe menu', $sprog_id)."\">".findtekst('3093|Medarbejdermappe menu', $sprog_id)."</a>
				<li><a href=\"medarbejdermappe.php?funktion=medarbejdermappe\" title=\"".findtekst('2779|Medarbejdermappe', $sprog_id)."\">".findtekst('2779|Medarbejdermappe', $sprog_id)."</a></li>";
print "<li title=\"$ansatmappebeskrivelse\"><a href=\"medarbejdermappe.php?funktion=vis_ansatmappe&amp;ansatmappe_id=$ansatmappe_id\" style=\"display:block;max-width:160px;white-space: nowrap;overflow: hidden;text-overflow: ellipsis;\">$ansatmappebeskrivelse</a></li>\n";
print "<li>".findtekst('1411|Vedhæft bilag', $sprog_id)."</li>
			</ul>
		</div><!-- end of breadcrumbbar -->\n";
		
//print "<div class=\"maincontentLargeHolder\">\n";
//print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable\">\n";
//print "<tbody>\n";

$filnavn = NULL;

if ($kilde_id > 0) {
	if ($bilag_id) {
		ret_bilag($bilag_id, $kilde, $kilde_id);
	} elseif ($uploadBesked !== '') {
		upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$uploadBesked,$beskrivelse,$ans_id,$ansatmappe_id);
	} else upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase);
}
################################################################################################################
/**
 * Saves the voucher form of an employee folder voucher (ansatmappebilag): its description.
 *
 * @param int $bilagId The voucher's id (ansatmappebilag.id).
 * @param string $beskrivelse The description as typed.
 * @return void
 */
function gemAnsatmappeBilag($bilagId, $beskrivelse) {
	$bilagId = (int) $bilagId;
	$beskrivelse = db_escape_string((string) $beskrivelse);
	db_modify("update ansatmappebilag set beskrivelse='$beskrivelse' where id = '$bilagId'",__FILE__ . " linje " . __LINE__);
}
/**
 * Stores the files posted with the upload form of an employee's folder: one ansatmappebilag row per file (a number in
 * front of the name when there are several) and the file under ansatmappe/<db>/<employee>/<folder>/<id>.<type>. Every
 * text is escaped for SQL.
 * Only the file types of sagerBilagTilladteFiltyper() are taken; <id> is the id the row's own insert returns.
 *
 * @param int $kildeId The folder's id.
 * @param int $ansId The employee whose folder it is.
 * @param array<string, mixed> $uploadFiler The files PHP received for uploadedfile[] (name, tmp_name, ... as lists).
 * @param string $beskrivelse The description typed.
 * @param string $hvem Who uploads (the employee's name, ansatte.navn).
 * @param string $db The regnskab's database name (names the folder).
 * @param string $charset The page's charset.
 * @param int $sprogId The user's language.
 * @return string '' when every file is stored, else the message for the form (no file, no description, a file type
 *                that is not allowed (nothing stored), or a file that could not be stored).
 */
function ansatmappeGemUpload($kildeId, $ansId, array $uploadFiler, $beskrivelse, $hvem, $db, $charset, $sprogId) {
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
	$ansId = (int) $ansId;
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
		$ny_id = sagerBilagIndsaet("insert into ansatmappebilag(navn,filtype,beskrivelse,datotid,assign_to,assign_id,hvem) values('".db_escape_string($nyfilnavn)."','".db_escape_string($filtype)."','".db_escape_string((string) $beskrivelse)."','$datotid','sager','$kildeId','".db_escape_string((string) $hvem)."')", __FILE__ . " linje " . __LINE__); // the row's own id names the file, 0 when the insert failed
		if (!file_exists("../ansatmappe/".$db."/".$ansId."/".$kildeId)) { // husk at få ans_id med (mellem db og kilde_id)
			if (!file_exists("../ansatmappe")) mkdir("../ansatmappe",0777);
			if (!file_exists("../ansatmappe/".$db)) mkdir("../ansatmappe/".$db,0777);
			if (!file_exists("../ansatmappe/".$db."/".$ansId)) mkdir("../ansatmappe/".$db."/".$ansId,0777);
			if (!file_exists("../ansatmappe/".$db."/".$ansId."/".$kildeId)) mkdir("../ansatmappe/".$db."/".$ansId."/".$kildeId);
		}
		$tmp = "../ansatmappe/".$db."/".$ansId."/".$kildeId."/".$ny_id.".".$filtype;
		if ($ny_id <= 0 || !move_uploaded_file(bilagRequestText($tmpNavne, $x), $tmp)) { // nothing is stored without its own row
			if ($ny_id > 0) db_modify("delete from ansatmappebilag where id = '$ny_id'", __FILE__ . " linje " . __LINE__); // no row without its file
			$besked = findtekst('3152|Der er sket en fejl under upload, prøv venligst igen', $sprogId);
		}
	}
	return $besked;
}
/**
 * Draws the upload form of an employee folder.
 *
 * @param int $kilde_id The folder's id.
 * @param string $kilde Where the page was opened from ('sager').
 * @param int $bilag_id The voucher's id (0 for a new one).
 * @param string $bilag A value the form passes on.
 * @param string $fokus A value the form passes on.
 * @param string|null $filnavn Not used.
 * @param string $fase A value the form passes on.
 * @param string $messages The message shown above the button.
 * @param string|null $beskrivelse The description typed so far.
 * @param int $ans_id The employee whose folder it is, as the page read it.
 * @param int $ansatmappe_id The folder's id from the address.
 * @return void
 */
function upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$messages,$beskrivelse,$ans_id = 0,$ansatmappe_id = 0){

	global $charset;
	global $sprog_id;
		
	$ans_id = (int) $ans_id;
	$ansatmappe_id = (int) $ansatmappe_id;
	
	$r=db_fetch_array(db_select("select * from ansatmappe where id='$ansatmappe_id'",__FILE__ . " linje " . __LINE__));
	$ansatmappebeskrivelse=htmlspecialchars($r['beskrivelse']);
	
	if ($ans_id) {
		$r=db_fetch_array(db_select("SELECT id, navn, initialer FROM ansatte WHERE konto_id = 1 AND id='$ans_id'",__FILE__ . " linje " . __LINE__));
		$ans_id=$r['id'];
		$ans_navn=$r['navn'];
		$ans_ini=$r['initialer'];
	}
	/*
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
	*/
	print "<div class=\"maincontentLargeHolder\">\n";
	print "<form enctype=\"multipart/form-data\" action=\"bilag_ansatmappe.php?ansatmappe_id=$kilde_id\" method=\"POST\">\n";
	print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable\">\n";
	print "<tbody><tr><td>\n";
	print "<table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" align=\"center\" style=\"width:100%;\">\n";
	print "<tbody><tr><td align=\"center\" style=\"color: green;\"><h3>($ans_ini) $ans_navn</h3></td></tr></tbody>\n";
	print "<tbody>\n";
	print "<tr><td width=\"100%\" align=\"center\">\n";
	print "<table width=\"500\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid lightgray; #padding: 0pt 0pt 1px;\">\n";
	print "<tbody>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=\"center\"><h3>".findtekst('3149|Vedhæft bilag til mappe', $sprog_id)."</h3></td></tr>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=center><br>\n";

	print "<input type=\"hidden\" name=\"MAX_FILE_SIZE\" value=\"100000000\">\n";
	print "<input type=\"hidden\" name=\"kilde_id\" value=\"".(int) $kilde_id."\">\n";
	print "<input type=\"hidden\" name=\"kilde\" value=\"".htmlspecialchars((string) $kilde, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"bilag_id\" value=\"".(int) $bilag_id."\">\n";
	print "<input type=\"hidden\" name=\"bilag\" value=\"".htmlspecialchars((string) $bilag, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"fokus\" value=\"".htmlspecialchars((string) $fokus, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"fase\" value=\"".htmlspecialchars((string) $fase, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";

	print "</td></tr>\n";
	print "<tr><td>".findtekst('3121|Mappenavn', $sprog_id).":</td><td><b>$ansatmappebeskrivelse</b></td></tr>\n";
	print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id).":</td><td><input style=\"width:380px\" type=\"text\" name=\"beskrivelse\" value=\"".htmlspecialchars((string) $beskrivelse, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\"></td></tr>\n";
	/*
	print "<tr><td>Fase</td><td><select style=\"width:400px\" name=\"bilag_fase\">\n";
	for($y=0;$y<=count($tjek_id);$y++) {
		if ($bilag_status==$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]</option>";
	}
	for($y=0;$y<=count($tjek_id);$y++) {
		if ($bilag_status!=$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]</option>";
	}
	print "</select></td></tr>\n";
	if ($sags_kat[1]) {
		print "<tr><td>Kategori</td><td><select style=\"width:400px\" name=\"kategori\">\n";
		print "<option value=\"\">&nbsp;</option>\n";
		$x=1;
		while ($sags_kat[$x]) {
			print "<option value=\"$sags_kat[$x]\">$sags_kat[$x]</option>\n";
			$x++;
		}
		print "</select></td></tr>\n";
	}
	print "<tr><td>Evt ny kategori</td><td><input style=\"width:400px\" type=\"text\" name=\"ny_kategori\"></td></tr>\n";
	*/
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
 * Draws the voucher form for a voucher in the folder.
 *
 * @param int $bilag_id The voucher's id, as the page read it.
 * @param string $kilde Where the page was opened from ('sager').
 * @param int $kilde_id The folder's id.
 * @return void
 */
function ret_bilag($bilag_id, $kilde, $kilde_id) {
	global $charset;
	global $sprog_id;
	
	$bilag_id = (int) $bilag_id;
	$kilde_id = (int) $kilde_id;
	/*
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
	*/
	$r=db_fetch_array(db_select("select * from mappebilag where id='$bilag_id'",__FILE__ . " linje " . __LINE__));
	$bilag_beskrivelse=$r['beskrivelse'];
	//$bilag_fase=$r['bilag_fase'];
	//$bilag_kategori=$r['kategori'];
	
	print "<div class=\"maincontentLargeHolder\">\n";
	print "<form method=\"post\" action=\"bilag_mappe.php?mappe_id=$kilde_id&amp;bilag_id=$bilag_id\">\n";
	print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable\">\n";
	print "<tbody>\n";
	print "<tr><td width=\"100%\" align=\"center\">\n";
	print "<table width=\"500\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid lightgray; padding: 0pt 0pt 1px;\">\n";
	print "<tbody>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=\"center\">".findtekst('3151|Ret fase & kategori i bilag', $sprog_id)."</td></tr>\n";
	print "<tr><td colspan=\"2\" width=\"100%\" align=center><br>\n";

	print "<input type=\"hidden\" name=\"kilde_id\" value=\"$kilde_id\">\n";
	print "<input type=\"hidden\" name=\"kilde\" value=\"".htmlspecialchars((string) $kilde, ENT_QUOTES | ENT_SUBSTITUTE, $charset)."\">\n";
	print "<input type=\"hidden\" name=\"bilag_id\" value=\"$bilag_id\">\n";

	print "</td></tr>\n";
	if ($kilde=='sager') {
		print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td><input style=\"width:400px\" type=\"text\" name=\"beskrivelse\" value=\"$bilag_beskrivelse\"></td></tr>\n";
		//print "<tr><td>Beskrivelse</td><td><b>$bilag_beskrivelse</b></td></tr>\n";
		/*
		print "<tr><td>Fase</td><td><select style=\"width:400px\" name=\"bilag_fase\">\n";
		for($y=0;$y<=count($tjek_id);$y++) {
			if ($bilag_fase==$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]&nbsp;</option>";
		}
		for($y=0;$y<=count($tjek_id);$y++) {
			if ($bilag_fase!=$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]&nbsp;</option>";
		}
		print "</select></td></tr>\n";
		if ($sags_kat[1]) {
			print "<tr><td>Kategori</td><td><select style=\"width:400px\" name=\"kategori\">\n";
			if ($bilag_kategori==NULL) print "<option value=\"\">&nbsp;</option>\n";
			$x=1;
			while ($sags_kat[$x]) {
				if ($bilag_kategori==$sags_kat[$x]) print "<option value=\"$sags_kat[$x]\">$sags_kat[$x]</option>\n";
				$x++;
			}
			$x=1;
			while ($sags_kat[$x]) {
				if ($bilag_kategori!=$sags_kat[$x]) print "<option value=\"$sags_kat[$x]\">$sags_kat[$x]</option>\n";
				$x++;
			}
			if ($bilag_kategori!=NULL) print "<option value=\"\">&nbsp;</option>\n";
			print "</select></td></tr>\n";
		}
		#print "<tr><td>Evt ny kategori</td><td><input style=\"width:400px\" type=\"text\" name=\"ny_kategori\"></td></tr>\n";
		*/
	}

	#print "<tr><td>".findtekst('3150|Vælg bilag', $sprog_id).":</td><td><input class=\"inputbox\" name=\"uploadedfile\" type=\"file\" /><br /></td></tr>\n";
	print "<tr><td colspan=\"2\"><br></td></tr>\n";
	print "<tr><td colspan=\"2\" align=\"center\"><input type=\"submit\" name=\"ret_bilag\" class=\"button gray medium\" value=\"".findtekst('3|Gem', $sprog_id)."\" /></td></tr>\n";
	print "</tbody>\n";
	print "</table>\n";
	print "</td></tr>\n";
	print "</tbody>\n";
	print "</table>\n";
	print "</form>\n";
	print "</div><!-- end of maincontentLargeHolder -->\n";
}
//print "</tbody></table>";
print "</div><!-- end of wrapper2 -->\n";

?>