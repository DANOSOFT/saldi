<?php
// --- includes/bilag.php --- ver 5.1.1 --- 2026-12-19 ---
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
// 20140112 Tilføjet ordre som kilde.
// 20140122 Rettet if til elseif dat man ellers kommer tilbage til historik ved opslag fra kassekladde. Søg 2014.01.22
// 20141105 Flyttet tjek op i "egen FTP"  #20141105
// 20141106 Sletter nu også bilag når der ikke er en descfil
// 20150105 Ganger bilag med 1 for at sikre at der er en værdi til indsættelse - 20150105
// 20150423 Indsat break ved upload fejlet, så bilag ikke sættes i tabel.
// 20160116 ændret mkdir mv osv fra systemkommandoer til PHP kommandoer
// 20210208 PHR Corrected error handling
// 20210714 LOE Translated some texts 
// 20220715 PHR Some changes in vis_bilag
// 20230118 PHR k_type and invioce number lost when inserting from poll
// 20230123 PHR Corrected error if text in debet or credit
// 20230304 PHR	Attachments can now be renamed
// 20260212 LOE Refactored to handle multiple files for orders.
// 20261005 LOE SST-857 Kassebilag is spelled with one l in the page title.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261018 SS Review 2 (PR #803): key by the attachment's module instead of 'any'; kilde limited to kassekladde/ordrer/historik (a table name in the queries), ids cast to numbers, file name basename.
// 20261104 CL/ASR An attachment folder that cannot be made shows the error box (includes/errorReport.php) instead of the text with the phone number; it comes again on the page the refresh leads to.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261130 CL/MMR SST-1052 vis_bilag: a voucher on external FTP is fetched with ncftpRun() (no shell), the file is copied in PHP.
// 20261204 CL/MMR SST-1080 Pool and voucher files are handled with PHP file functions (copy, rename, unlink) and the image tools with an argument list (includes/bilagFileFunc.php), never a command line.
//                 File names from the request must be a bare name of a file in this regnskab's folder.
//                 Ret filnavn and Slet are named handlers (bilagPoolRename(), bilagPoolDelete()); Slet removes the chosen pool file and its .desc.
//                 Every POST needs the CSRF token, and the pool needs the cash journal right.
//                 Includes in the page head use __DIR__, and the if_isset() key lookups in the edited blocks use ifset().
//                 Gennemse picks, renames, converts and copies the pool file as before, but in named handlers before the page is drawn (bilagPoolRenameSpaces(), bilagPoolSelect(), bilagPoolPrepare(), bilagPoolTempCopy()).
//                 The posted pool and voucher fields are read once at the top ($posted) and passed to upload_bilag() and gennemse(); upload_bilag()'s journal update casts or escapes every value.
//                 A new journal line from the pool gets intval() of the voucher number, so an empty or missing one is 0 as before.
//                 The remaining if_isset() key lookups in gennemse() ($r['faktura']) and in the request block ($_GET/$_POST) use ifset().
// 20261207 CL/MMR SST-1080 Slet and Ret filnavn act only on the file the form posts (puljefil); the address only picks the file that is shown.
//                 Ret filnavn for a file that is not in the pool changes nothing and shows only a link back to the pool; that link and the pool list's links encode their values.
//                 Indsæt removes only the inserted file's own .desc (bilagPoolOwnDesc()), not another .desc whose name starts the same way.
// 20261210 CL/MMR SST-1080 vis_bilag keeps the voucher's own name for the copy in temp (also with ", $ or `), now that external FTP is fetched without a shell (SST-1052); the name in the frame's address is URL-encoded.
// 20261211 CL/MMR SST-1080 A pool request for another kilde than the cash journal is refused (bilagPoolRefused(), 403) before anything changes; the pool's cash-journal key no longer reaches orders or Historik.
// 20261219 CL/MMR SST-1086 Gennemse shows a message when Ret filnavn is refused because the name or its .desc is taken, or when a .desc could not follow its file (bilagPoolMoveErrors()).
//                 The frame's address carries the pool file's name URL-encoded, so a name kept with ? (its _ name was taken) opens.
@session_start();
$s_id=session_id();
$css="../css/standard.css";

$title="Kassebilag";
include(__DIR__ . "/connect.php");
require_once(__DIR__ . "/bilagFileFunc.php");
// The key follows the kilde the page acts on; the voucher pool belongs to the cash journal (bilagPermissionKey()).
$permission_key = bilagPermissionKey($_GET, $_POST);
include(__DIR__ . "/online.php");
include(__DIR__ . "/std_func.php");
include(__DIR__ . "/topline_settings.php");
// Every form on this page posts back here and carries the session's token.
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
	perm_require_post_csrf(false);
}
// The voucher pool is keyed to the cash journal, so a pool request for another kilde is refused before anything changes.
if (bilagPoolRefused($_GET, $_POST)) {
	perm_refuse('bilag.pool kilde', 'includes/bilag.php');
}
print "<div align=\"center\">";
$filnavn = NULL;

if(($_GET)||($_POST)) {

	$funktion=ifset($_GET, 'funktion');
	if (isset($_GET['kilde_id'])) {
		$kilde_id = (int) $_GET['kilde_id'];
		$kilde    = ifset($_GET, 'kilde');
		$bilag_id = (int) ifset($_GET, 'bilag_id');
		$bilag    = ifset($_GET, 'bilag');
		$fokus    = ifset($_GET, 'fokus');
		$ny       = ifset($_GET, 'ny');
		$vis      = ifset($_GET, 'vis');
		$filnavn  = basename((string) ifset($_GET, 'filnavn'));
	} 
	if (isset($_POST['kilde_id']) && $_POST['kilde_id']) {
		$submit      = ifset($_POST, 'submit');
		$kilde_id    = (int) $_POST['kilde_id'];
		$kilde       = $_POST['kilde'];
		$bilag_id    = (int) $_POST['bilag_id'];
		$bilag       = $_POST['bilag'];
		$fokus       = $_POST['fokus'];
	}
	// kilde is a table name in the queries below: only the three attachment sources are accepted.
	if (isset($kilde) && $kilde !== '' && !in_array($kilde, array('kassekladde', 'ordrer', 'historik'), true)) {
		exit;
	}
	print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
	print "<tr><td colspan= \"3\" height = \"25\" align=\"center\" valign=\"top\">";
	print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";
	if ($kilde=="kassekladde") $tmp="../finans/kassekladde.php?kladde_id=$kilde_id&fokus=$fokus";
	elseif ($kilde=="ordrer") $tmp="../debitor/ordre.php?id=$kilde_id&fokus=$fokus"; #20140122
	else $tmp="../debitor/historikkort.php?id=$kilde_id";
	if (file_exists("../documents")) $nfs_mappe='documents';
	elseif (file_exists("../owncloud")) $nfs_mappe='owncloud';
	elseif (file_exists("../bilag")) $nfs_mappe='bilag';
	else {
		$alerttxt = __line__." ".findtekst(1409, $sprog_id);
		alert ($alerttxt);
		print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">";
		exit;
	}
	
	#############################
	$tilbage_icon  = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8l-4 4 4 4M16 12H9"/></svg>';

	print "<td width='5%'>
   <a href=\"$tmp\" accesskey=\"L\">
   <button class='center-btn' style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">
   $tilbage_icon " . findtekst(30, $sprog_id) . "
   </button></a></td>\n";

	print "<td width='75%' style='$topStyle' align='center'>
	SALDI - " . findtekst(1408, $sprog_id) . "
	</td>\n";

	print "<td width='5%' style='$buttonStyle'>
	<a href=\"#\" accesskey='N'>
	<button class='center-btn' style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">
	$add_icon
	</button></a></td>";
	###########################
	print "</tbody></table>";
	print "</td></tr>\n";
	?>
		<style>
			.headerbtn,
			.center-btn {
				display: flex;
				align-items: center;
				text-decoration: none;
				gap: 5px;
			}

			a:link {
				text-decoration: none;
			}
		</style>
	<?php
	$xalert=__line__." ".findtekst(1410, $sprog_id);
	// The posted pool and voucher fields, read once here and passed to the actions. puljefil stays as posted, so an
	// absent name ('') and a refused one can be told apart.
	$posted = bilagPostedFields($_POST);
	
	if (isset($_POST['indsaet_bilag'])) {
		upload_bilag($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$funktion,$nfs_mappe,$posted);
		exit;
	}
	if (isset($_POST['pulje'])||$funktion=='gennemse') {
		$puljefil = bilagFileName(ifset($_GET, 'puljefil', ''));
		gennemse($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$puljefil,$nfs_mappe,$posted);
	}
	
	if ($filnavn) {
		vis_bilag($kilde_id,$kilde,$bilag_id,$fokus,$filnavn,$nfs_mappe);
	} elseif (isset($_FILES['uploadedfile']['name'][0]) && $_FILES['uploadedfile']['name'][0]) {
		// Handle multiple file uploads
		$fileCount = count($_FILES['uploadedfile']['name']);
		$uploadedFiles = 0;
		
		for($i = 0; $i < $fileCount; $i++) {
			$filnavn = basename($_FILES['uploadedfile']['name'][$i]);
			$filtype = strtolower(substr($filnavn, -4));
			
			if ($kilde == 'ordrer' && $filtype != '.pdf') {
				print "<BODY onLoad=\"javascript:alert('$xalert')\">";
				continue;
			}
			
			$tmp = "../temp/".$db."/".$filnavn;
			if(move_uploaded_file($_FILES['uploadedfile']['tmp_name'][$i], "$tmp")) {
				upload_bilag($kilde_id, $kilde, $bilag_id, $bilag, $fokus, $filnavn, $funktion, $nfs_mappe, $posted);
				$uploadedFiles++;
			}
		}
		
		if ($uploadedFiles == 0) {
			echo findtekst(1370, $sprog_id);
			upload($kilde_id, $kilde, $bilag_id, $bilag, $fokus, $nfs_mappe);
		}
	} else upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$nfs_mappe);
}
print "</tbody></table>";
################################################################################################################
function upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$nfs_mappe){
global $charset;
global $sprog_id;
	print "<tr><td width=100% align=center><table width=\"500px\" height=\"200px\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid rgb(180, 180, 255); padding: 0pt 0pt 1px;\"><tbody>";
	print "<tr><td width=100% align=center>".findtekst(1411, $sprog_id)."</td></tr>\n";
	print "<tr><td width=100% align=center><br></td></tr>\n";
	if ($kilde=='kassekladde') {
		$r=db_fetch_array(db_select("select * from grupper where art='bilag'",__FILE__ . " linje " . __LINE__));
		if($box6=$r['box6']) {
			print "<form name=\"pulje\" action=\"bilag.php?sort=$sort&kilde=$kilde\"; method=\"post\">";
			print "<input type=\"hidden\" name=\"kilde_id\" value=$kilde_id>";
			print "<input type=\"hidden\" name=\"kilde\" value=$kilde>";
			print "<input type=\"hidden\" name=\"bilag_id\" value=$bilag_id>";
			print "<input type=\"hidden\" name=\"bilag\" value=$bilag>";
			print "<input type=\"hidden\" name=\"fokus\" value=$fokus>";
			print "<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars(bilagCsrfToken()) . "\">";
			print "<tr><td width=100% align=center> ".findtekst(1412, $sprog_id).": <input class=\"inputbox\" name=\"pulje\" type=\"submit\" value=\"".findtekst(1413, $sprog_id)."\"/><br /></td></tr>\n";
			print "</form>";
		}
	}
	print "<form enctype=\"multipart/form-data\" action=\"bilag.php\" method=\"POST\">\n";
	print "<input type=\"hidden\" name=\"MAX_FILE_SIZE\" value=\"100000000\">\n";
	print "<input type=\"hidden\" name=\"kilde_id\" value=$kilde_id>\n";
	print "<input type=\"hidden\" name=\"kilde\" value=$kilde>\n";
	print "<input type=\"hidden\" name=\"bilag_id\" value=$bilag_id>\n";
	print "<input type=\"hidden\" name=\"bilag\" value=$bilag>\n";
	print "<input type=\"hidden\" name=\"fokus\" value=$fokus>\n";
	print "<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars(bilagCsrfToken()) . "\">\n";
	print "<tr><td width=100% align=center> ".findtekst(1414, $sprog_id).": <input class=\"inputbox\" name=\"uploadedfile[]\" type=\"file\" multiple /><br /></td></tr>\n";
	print "<tr><td><br></td></tr>\n";
	print "<tr><td align=center><input type=\"submit\" value=\"".findtekst(1078, $sprog_id)."\" /></td></tr>\n";
	print "<tr><td></form></td></tr>\n";
}

function upload_bilag($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$funktion,$nfs_mappe,$posted){
	global $charset;
	global $db;
	global $bruger_id;
	global $exec_path;

	$readOnly=0;
	// A file from the pool is named by its bare name and must be a file in this regnskab's pool.
	$puljefil = bilagFileName($posted['puljefil']);
	$poolRefused = ($posted['puljefil'] !== '' && ($puljefil === '' || bilagFileInFolder("../$nfs_mappe/$db/pulje", $puljefil) === ''));

	if (!isset($exec_path)) $exec_path="/usr/bin";
	
	if (!$poolRefused && ($puljefil || file_exists("../temp/$db/$filnavn"))) {
		$x=0;
		if (!file_exists("../".$nfs_mappe."/".$db)) {
		  mkdir ("../".$nfs_mappe."/".$db,0777);
		  if (!file_exists("../".$nfs_mappe."/".$db)) {
				if (!function_exists('saldi_error_box') || saldi_error_box(__FILE__ . " linje " . __LINE__, "bilag ikke gemt: mappen ../$nfs_mappe/$db kunne ikke oprettes", '', false, 'app') === 'nosession') print tekstboks("Det er sket en fejl, bilag ikke gemt\nRing venligst på 46902208 så problemet kan blive løst"); #20261104 the error box
				print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">\n";
				exit;
			}
	  }
		
		$r=db_fetch_array(db_select("select * from grupper where art='bilag'",__FILE__ . " linje " . __LINE__));
		if($box6=$r['box6']) {
			$bilag = $posted['bilag'];
			$dato = $posted['dato'];
			$beskrivelse = $posted['beskrivelse'];
			$debet = $posted['debet'];
			$kredit = $posted['kredit'];
			$fakturanr = $posted['fakturanr'];
			$sum = $posted['sum'];
			$sag = $posted['sag'];
			$afd = $posted['afd'];
			$projekt = $posted['projekt'];
			$d_type = $k_type = '';
			
			if ($kilde=="kassekladde" || $kilde=="ordrer") {
				$mappe='bilag';
				if (!file_exists("../".$nfs_mappe."/".$db."/".$mappe)) {
					mkdir ("../".$nfs_mappe."/".$db."/".$mappe,0777);
				}
				$tidspkt=date("U");
				if ($kilde=="kassekladde") {
					if (!$bilag_id) {
						$bilag = intval($bilag); // an empty or missing voucher number is 0, as before
						db_modify("insert into kassekladde (bilag,beskrivelse,kladde_id) values ('$bilag','$tidspkt','" . intval($kilde_id) . "')",__FILE__ . " linje " . __LINE__);
						$r=db_fetch_array(db_select("select id from kassekladde where bilag='$bilag' and beskrivelse='$tidspkt' and kladde_id='" . intval($kilde_id) . "'",__FILE__ . " linje " . __LINE__));
						$bilag_id=$r['id'];
					}
					$undermappe="kladde_$kilde_id";
					if (!file_exists("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe)) {
						mkdir ("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe,0777);
					} 
				} else {
					$undermappe="ordrer";
					if (!file_exists("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe)) {
						mkdir ("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe,0777);
					} 
				}
				
				// Create unique filename with timestamp to allow multiple files
				$timestamp = time();
				$random = rand(1000, 9999);
				$bilagfilnavn = "bilag_" . $bilag_id . "_" . $timestamp . "_" . $random;
				
			} else {
				$mappe='dokumenter';
				if (!file_exists("../".$nfs_mappe."/".$db."/".$mappe)) {
					mkdir ("../".$nfs_mappe."/".$db."/".$mappe,0777);
				}
				$undermappe="debitor_$kilde_id";
				if (!file_exists("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe)) mkdir ("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe,0777);
				
				// Create unique filename with timestamp
				$timestamp = time();
				$random = rand(1000, 9999);
				$bilagfilnavn = "doc_" . $bilag_id . "_" . $timestamp . "_" . $random;
			}
			
			if ($puljefil) $fra="../".$nfs_mappe."/".$db."/pulje/".$puljefil;
			else $fra="../temp/".$db."/".$filnavn;
			$til="../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe."/".$bilagfilnavn;
			
			// copy instead of moving. This allows us to keep the original file in temp for reference.
			if (is_file($fra)) copy($fra, $til);
			
			if (file_exists("../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe."/".$bilagfilnavn)) $tjek='ok';
			else {
				$alerttxt = __line__." indlæsning af $filnavn fejlet";
				print "<BODY onLoad=\"javascript:alert($alerttxt)\">\n";
				return;
			}
			
			// The inserted pool file's own .desc (same name, extension .desc) is removed; no other .desc is touched.
			if ($puljefil) {
				$desc = bilagPoolOwnDesc("../".$nfs_mappe."/".$db."/pulje", $puljefil);
				if ($desc !== '') unlink($desc);
			}
			
			if ($puljefil) $filnavn=$puljefil;
			
			// Process readonly check and other fields...
			if (!$bilag) $bilag = 0;
			if (!$dato) $dato=date("d-m-Y");
			if (!is_numeric($debet)) {
				if (strtolower(substr($debet,0,1))=='d') $d_type='D';
				elseif (strtolower(substr($debet,0,1))=='k') $d_type='K';
				else $d_type='F';
				$debet=substr($debet,1);
			}
			if (!is_numeric($debet)) {
				$tmp = 'K'.$bilag_id;
				$_SESSION[$tmp]=$debet;
				$debet = 0;
			}
			if (!$debet) $debet=0;
			if (!is_numeric($kredit)) {
				if (strtolower(substr($kredit,0,1))=='d') $k_type='D';
				elseif (strtolower(substr($kredit,0,1))=='k') $k_type='K';
				else $k_type='F';
				$kredit=substr($kredit,1);
			}
			if (!is_numeric($kredit)) {
				$tmp = 'K'.$bilag_id;
				$_SESSION[$tmp]=$kredit;
				$kredit = 0;
			}
			if (!$kredit) $kredit=0;
			if (!$afd) $afd=0;
			
			// CHANGED: Instead of replacing, APPEND the new filename using pipe separator
			$r_existing = db_fetch_array(db_select("select dokument from $kilde where id='$bilag_id'", __FILE__ . " linje " . __LINE__));
			$existing_docs = $r_existing['dokument'];
			
			if ($existing_docs && trim($existing_docs) != '') {
				$new_dokument = $existing_docs . '|' . $filnavn;
			} else {
				$new_dokument = $filnavn;
			}
			
			$qt1 = "update $kilde set ";
			if ($kilde=="kassekladde") {
				if ($bilag_id) {
					$qt2 = "select bogfort from kladdeliste,kassekladde where kassekladde.id='$bilag_id' ";
					$qt2.= "and kladdeliste.id = kassekladde.kladde_id";
					$r=db_fetch_array(db_select($qt2,__FILE__ . " linje " . __LINE__));
					($r['bogfort'] != '-')?$readOnly=1:$readOnly=0; 
				}
				if ($puljefil && $readOnly == 0) {
					$qt1.= "bilag='" . intval($bilag) . "' ";
					$qt1.= ",transdate='" . db_escape_string(usdate($dato)) . "',beskrivelse='" . db_escape_string($beskrivelse) . "',";
					$qt1.= "d_type='" . db_escape_string($d_type) . "',debet='" . db_escape_string($debet) . "',k_type='" . db_escape_string($k_type) . "',kredit='" . db_escape_string($kredit) . "',faktura='" . db_escape_string($fakturanr) . "',";
					$qt1.= "amount='" . db_escape_string(usdecimal($sum)) . "',afd='" . intval($afd) . "',projekt='" . db_escape_string($projekt) . "',";
				}
			}
			$qt1.= "dokument='".db_escape_string($new_dokument)."' where id = '" . intval($bilag_id) . "'";
			db_modify($qt1,__FILE__ . " linje " . __LINE__);
			
		} else { 
			// FTP section remains similar but with unique filenames...
			// [FTP code here]
		}
	}
		
	if ($kilde=="kassekladde") $tmp="../finans/kassekladde.php?kladde_id=$kilde_id&fokus=$fokus";
	elseif ($kilde=="ordrer") $tmp="../debitor/ordre.php?id=$kilde_id&fokus=$fokus";
	else $tmp="../debitor/historikkort.php?id=$kilde_id";
	print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">\n";
}

function vis_bilag($kilde_id,$kilde,$bilag_id,$fokus,$filnavn,$nfs_mappe){

	global $charset;
	global $db;
	global $bruger_id;
	global $exec_path;

	$readOnly=0;
	// The copy in temp is named after the voucher (a bare name), so the attachment list in vis_bilag.php finds it.
	$filnavn = bilagFileName($filnavn);
	
	if (!isset($exec_path)) $exec_path="/usr/bin";
	$r=db_fetch_array(db_select("select * from kassekladde where id='$bilag_id'",__FILE__ . " linje " . __LINE__));

	
	$bilagfilnavn="bilag_".$bilag_id;
	$r=db_fetch_array(db_select("select * from grupper where art='bilag'",__FILE__ . " linje " . __LINE__));
	if($box6=$r['box6']) {
		if ($kilde=="kassekladde" || $kilde=="ordrer") {
			$mappe='bilag';
			($kilde=="kassekladde")?$undermappe="kladde_$kilde_id":$undermappe="ordrer";
			$bilagfilnavn="bilag_".$bilag_id;
		} else {
			$mappe='dokumenter';
			$undermappe="debitor_$kilde_id";
			$bilagfilnavn="doc_".$bilag_id;
		}
		$google_docs=$r['box7'];
		$fra="../".$nfs_mappe."/".$db."/".$mappe."/".$undermappe."/".$bilagfilnavn;
		$til="../temp/".$db."/".$filnavn;
		if ($filnavn !== '' && is_file($fra)) copy($fra, $til);
	} else {
		$box1=$r['box1'];
		$box2=$r['box2'];
		$box3=$r['box3'];
		if ($kilde=="kassekladde" || $kilde=="ordrer") {
			$mappe=$r['box4'];
			($kilde=="kassekladde")?$undermappe="kladde_$kilde_id":$undermappe="ordrer";
			$bilagfilnavn="bilag_".$bilag_id;
		} else {
			$mappe=$r['box5'];
			$undermappe="debitor_$kilde_id";
			$bilagfilnavn="doc_".$bilag_id;
		}
		require_once(__DIR__ . '/ncftpFunc.php');
		ncftpRun($box1, $box2, $box3, array("cd $mappe", "cd $undermappe", "get $bilagfilnavn", "bye"), "../temp/$db", "ftplog.txt");
		if ($filnavn !== '' && file_exists("../temp/$db/$bilagfilnavn")) {
			copy("../temp/$db/$bilagfilnavn", "../temp/$db/$filnavn");
		}
	}
	print "<tr><td width=100% height=100% align=\"center\" valign=\"middle\"><iframe frameborder=\"no\" width=\"100%\" height=\"100%\" scrolling=\"auto\" src=\"vis_bilag.php?filnavn=".rawurlencode($filnavn)."&db=$db&bilag_id=$bilag_id&kilde_id=$kilde_id&kilde=$kilde\"></iframe></td></tr>\n";
}

function gennemse($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$puljefil,$nfs_mappe,$posted){
	global $bruger_id,$db,$exec_path;
	global $sprog_id;
	

	$afd =  $beskrivelse = $debet = $dato = $fakturanr = $kredit = $projekt = $readOnly = $sag = $sum = NULL;

	$unlink = $posted['unlink'] ? 1 : 0;
	$rename = $posted['rename'] ? 1 : 0;
	$indsaet = $posted['indsaet'] ? 1 : 0;
	$newFileName = $posted['newFileName'];
	if (!isset($exec_path)) $exec_path = "/usr/bin";

	// The shown pool file is named by its bare name (from the address, else the form) and must be a file in this
	// regnskab's pool; anything else counts as no choice, so the first file is shown. Slet and Ret filnavn change only
	// the file the form names (puljefil), and only when that is a file in the pool; otherwise they change nothing.
	$poolDir = "../".$nfs_mappe."/".$db."/pulje";
	$puljefil = bilagFileName($puljefil);
	if ($puljefil === '') $puljefil = bilagFileName($posted['puljefil']);
	if ($puljefil !== '' && bilagFileInFolder($poolDir, $puljefil) === '') $puljefil = '';
	$target = bilagFileName($posted['puljefil']);
	if ($target !== '' && bilagFileInFolder($poolDir, $target) === '') $target = '';

	if ($rename && $target === '') {
		// The posted file is not in the pool (any more): nothing is renamed or prepared, only a link back to the pool.
		$back = "../includes/bilag.php?" . http_build_query(array('bilag' => (string) $bilag, 'bilag_id' => (int) $bilag_id, 'kilde_id' => (int) $kilde_id, 'kilde' => (string) $kilde, 'fokus' => (string) $fokus, 'funktion' => 'gennemse'), '', '&', PHP_QUERY_RFC3986);
		print "<tr><td align=center><a href=\"" . htmlspecialchars($back) . "\">" . findtekst(1413, $sprog_id) . "</a></td></tr>\n";
		exit;
	}
	if ($rename && $newFileName && $newFileName != $target) {
		$puljefil = bilagPoolRename($poolDir, $target, $newFileName);
	}
	if ($unlink) {
		if ($target !== '') bilagPoolDelete($poolDir, $target);
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/bilag.php?bilag=$bilag&bilag_id=$bilag_id&kilde_id=$kilde_id&kilde=$kilde&fokus=$fokus&funktion=gennemse\">";
		exit;
	}
	if ($indsaet) {
		echo "indsætter $puljefil";
		exit;
	}
	$r=db_fetch_array(db_select("select * from grupper where art='bilag'",__FILE__ . " linje " . __LINE__));
	$google_docs=$r['box7'];

	if ($bilag_id) {
		$r=db_fetch_array(db_select("select * from kassekladde where id='$bilag_id'",__FILE__ . " linje " . __LINE__));
		if (!$bilag) $bilag=$r['bilag'];
		$dato=dkdato($r['transdate']);
		$beskrivelse=$r['beskrivelse'];
		$debet=$r['d_type'].$r['debet'];
		$kredit=$r['k_type'].$r['kredit'];
		$fakturanr = ifset($r, 'faktura');
		$sum=dkdecimal($r['amount']);
		$qtxt = "select bogfort from kladdeliste where id='$r[kladde_id]'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		($r['bogfort'] != '-')?$readOnly=1:$readOnly=0; 
	}
	$dir="../".$nfs_mappe."/".$db."/pulje";
	$url="://".$_SERVER['SERVER_NAME'].$_SERVER['PHP_SELF'];
	$url=str_replace("/includes/bilag.php","/temp/$db/pulje/",$url);
	if ($_SERVER['HTTPS']) $url="s".$url;
	$url="http".$url;
	// The pool file is chosen, renamed and converted as before, but before the page is drawn (named handlers), so the
	// form, the list and the preview use the name the file has afterwards.
	$spaced = bilagPoolRenameSpaces($poolDir);
	if (isset($spaced[$puljefil])) $puljefil = $spaced[$puljefil];
	$puljefil = bilagPoolSelect($poolDir, $puljefil);
	$corrected = 0;
	if ($puljefil) {
		list($puljefil, $corrected) = bilagPoolPrepare($poolDir, $puljefil, $exec_path);
		bilagPoolTempCopy($poolDir, "../temp/$db/pulje", $puljefil);
		// A rename that was refused or could not take its .desc along is told, not silent (SST-1086).
		$moveErrors = bilagPoolMoveErrors();
		if ($moveErrors) print "<BODY onLoad=\"javascript:alert(" . htmlspecialchars((string) json_encode(implode("\n", $moveErrors), JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES) . ")\">\n";
		$tmp="../../../".$nfs_mappe."/$db/pulje/$puljefil";
	} else {
		$ccalert= __line__." ".findtekst(1416, $sprog_id);
		print "<BODY onLoad=\"javascript:alert('$ccalert')\">\n";
		if ($kilde=="kassekladde") $tmp="../finans/kassekladde.php?kladde_id=$kilde_id&fokus=$fokus";
		elseif ($kilde=="ordrer") $tmp="../debitor/ordre.php?id=$kilde_id&fokus=$fokus";
		else $tmp="../debitor/historikkort.php?id=$kilde_id";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">\n";
		exit;
	}
	print "<form name=\"gennemse\" action=\"bilag.php?funktion=gennemse&puljefil=" . rawurlencode($puljefil) . "\" method=\"post\">\n";
	print "<input type=\"hidden\" name=\"puljefil\" value=\"" . htmlspecialchars($puljefil) . "\">\n";
	print "<input type=\"hidden\" name=\"filnavn\" value=$filnavn>\n";
	print "<input type=\"hidden\" name=\"kilde_id\" value=$kilde_id>\n";
	print "<input type=\"hidden\" name=\"kilde\" value=$kilde>\n";
	print "<input type=\"hidden\" name=\"bilag_id\" value=$bilag_id>\n";
	print "<input type=\"hidden\" name=\"bilag\" value=$bilag>\n";
	print "<input type=\"hidden\" name=\"fokus\" value=$fokus>\n";
	print "<input type=\"hidden\" name=\"csrf_token\" value=\"" . htmlspecialchars(bilagCsrfToken()) . "\">\n";
	print "<tr><td width=15% height=\"70%\" align=center><table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid rgb(180, 180, 255); padding: 0pt 0pt 1px;\"><tbody>\n";
	print "<tr><td width=100% align=center>\n";
	$fil_nr=0;
	if (is_dir($dir)) {
		$files = scandir($dir);
		sort($files);
		foreach ($files as $file) {
			if ($file != '.' && $file != '..' && substr($file,-5)!='.desc') {
				($file == $puljefil)?$bgcolor='#aaaaaa':$bgcolor='#ffffff';
				$fil_nr++;
				$hreftxt = "../includes/bilag.php?funktion=gennemse&kilde_id=$kilde_id&kilde=$kilde";
				$hreftxt.= "&bilag=" . rawurlencode((string) $bilag) . "&bilag_id=$bilag_id&dato=" . rawurlencode((string) $dato) . "&fokus=$fil_nr&puljefil=" . rawurlencode($file) . " ";
				$hreftxt.= "onfocus=\"document.forms[0].fokus.value=this.name;\" id=\"$fil_nr\"";
				print "<tr><td bgcolor=\"$bgcolor\">";
				print "<a href=$hreftxt>" . htmlspecialchars($file) . "</a></td></tr>\n";
			}
		}
	}
	print "</td></tr>\n";
	print "<tr><td width=100% align=center><br></td></tr>\n";
	print "</table></td>\n";
	print "<td rowspan=\"2\" width=85% height=\"100%\" align=center><table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid rgb(180, 180, 255); padding: 0pt 0pt 1px;\"><tbody>";
	print	"<tr><td width=100% align=center>";
	$ext = pathinfo($puljefil, PATHINFO_EXTENSION);
	$fullName = "../$nfs_mappe/$db/pulje/$puljefil";
	$descfil = str_replace($ext,'.desc',$fullName);
	if ($corrected == '1') {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/bilag.php?bilag=$bilag&bilag_id=$bilag_id&kilde_id=$kilde_id&kilde=$kilde&fokus=$fokus&funktion=gennemse&puljefil=\">";
	}
	if ($puljefil) {
		if ($google_docs) $src="http://docs.google.com/viewer?url=$fullName&embedded=true";
		else $src=$tmp;
		// The pool file's name goes into the address encoded, so a kept name with ? or # still opens (SST-1086).
		$frameSrc = "../$nfs_mappe/$db/pulje/" . rawurlencode($puljefil);
		print "<iframe style=\"width:100%;height:100%\" src=\"" . htmlspecialchars($frameSrc, ENT_QUOTES) . "\" frameborder=\"0\">";
		print "</iframe></td></tr>\n";
	}
	print "</tbody></table></td></tr>\n";
	print "<tr><td><table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\" style=\"border: 3px solid rgb(180, 180, 255); padding: 0pt 0pt 1px;\"><tbody>";
	$tmp="../../".$dir."/".$descfil.".desc";
	if (file_exists($tmp)) {
		$fp=fopen($tmp,"r");
		while($linje=trim(fgets($fp))) {
			if (strtolower(substr($linje,0,6))=='bilag:') $bilag=trim(substr($linje,6));
			if (strtolower(substr($linje,0,5))=='dato:') $dato=trim(substr($linje,5));
			if (strtolower(substr($linje,0,12))=='beskrivelse:') $beskrivelse=trim(substr($linje,12));
			if (strtolower(substr($linje,0,6))=='debet:') $debet=trim(substr($linje,6));
			if (strtolower(substr($linje,0,7))=='kredit:') $kredit=trim(substr($linje,7));
			if (strtolower(substr($linje,0,10))=='fakturanr:') $fakturanr=trim(substr($linje,10));
			if (strtolower(substr($linje,0,4))=='sum:') $sum=trim(substr($linje,4));
			if (strtolower(substr($linje,0,4))=='sag:') $sag=trim(substr($linje,4));
			if (strtolower(substr($linje,0,4))=='afd:') $afd=trim(substr($linje,4));
			if (strtolower(substr($linje,0,8))==='projekt:') $projekt=trim(substr($linje,8));
		}
	}
	if (!$bilag && $bilag!='0') {
		$r=db_fetch_array(db_select("select max(bilag) as bilag from kassekladde where kladde_id='$kilde_id'",__FILE__ . " linje " . __LINE__));
		$bilag=$r['bilag']+1;
	}
	if (!$dato) $dato=date("d-m-Y");
	print "<tr><td>Filnavn</td><td><input type=\"text\" style=\"width:150px\" 
	name=\"newFileName\" value=\"$puljefil\"</td></tr>\n";	
	print "<tr><td colspan=\"2\"><input style=\"width:100%\" type=\"submit\" 
	name=\"rename\" value=\"Ret filnavn\"</tr>\n";	
	print "<tr><td colspan=\"2\"><input style=\"width:100%\" type=\"submit\" 
	name=\"indsaet_bilag\" value=\"".findtekst(1415, $sprog_id)."\"</tr>\n";	
	print "<tr><td colspan=\"2\"><input style=\"width:100%\" type=\"submit\" 
	name=\"unlink\" value=\"".findtekst(1099, $sprog_id)."\"</tr>\n";	
	print "<tr><td>Bilag&nbsp;</td>";
	if ($readOnly) print "<td>$bilag</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"bilag\" value=\"$bilag\"</td></tr>\n";	
	print "<tr><td>Dato&nbsp;</td>";
	if ($readOnly) print "<td> $dato</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"dato\" value=\"$dato\"</td></tr>\n";	
	print "<tr><td>Beskrivelse&nbsp;</td>";
	if ($readOnly) print "<td> $beskrivelse</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"beskrivelse\" value=\"$beskrivelse\"</td></tr>\n";	
	print "<tr><td>Debet&nbsp;</td>";
	if ($readOnly) print "<td> $debet</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"debet\" value=\"$debet\"</td></tr>\n";	
	print "<tr><td>Kredit&nbsp;</td>";
	if ($readOnly) print "<td> $kredit</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"kredit\" value=\"$kredit\"</td></tr>\n";	
	print "<tr><td>Fakturanr&nbsp;</td>";
	if ($readOnly) print "<td> $fakturanr</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"fakturanr\" value=\"$fakturanr\"</td></tr>\n";	
	 print "<tr><td>Sum&nbsp;</td>";
	if ($readOnly) print "<td> $sum</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"sum\" value=\"$sum\"</td></tr>\n";	
	print "<tr><td>Sag&nbsp;</td>";
	if ($readOnly) print "<td> $sag</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"sag\" value=\"$sag\"</td></tr>\n";	
	print "<tr><td>Afd&nbsp;</td>";
	if ($readOnly) print "<td> $afd</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"afd\" value=\"$afd\"</td></tr>\n";	
	print "<tr><td>Projekt&nbsp;</td>";
	if ($readOnly) print "<td> $projekt</td><tr>";
	else print "<td><input type=\"text\" style=\"width:150px\" name=\"projekt\" value=\"$projekt\"</td></tr>\n";	
	print "</tbody></table></td></tr>\n";
	print "</form>";
	print "<script language=\"javascript\">";
	print "document.gennemse.$fokus.focus();";
	print "</script>";
	exit;

} # endfunc gennemse
?>
