<?php
// ----------sager/bilag_sager.php------------ver 5.1.1-----2026-12-08-----------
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
// 20261207 CL/MMR SST-1076 Hardened file handling: the unused file name branch and vis_bilag() are removed.
//                 Ids from the request are read as numbers, the category is escaped in SQL and request values in the form.
//                 The page follows the Sager rights (no $permission_key = 'any'); the voucher form's save is retBilagGem().
//                 That save runs before the page draws anything and then redirects to the case.
// 20261208 CL/MMR SST-1076 online.php draws nothing for the voucher form's save, so its redirect always works.
//                 Request values in the forms are escaped in the page's charset.
//                 Ids and texts from the request go through bilagRequestId()/bilagRequestText(): a list is no id and no text.
@session_start();
$s_id = session_id();

include(__DIR__ . "/../includes/connect.php");
// The voucher form's save (below) draws nothing and redirects, so online.php must not start the page for it.
if (isset($_POST['ret_bilag'])) {
	$bg = "nix";
	$header = 'nix';
}
include(__DIR__ . "/../includes/online.php");
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . '/sagerIncludes/bilagRequest.php');
include_once(__DIR__ . '/sagerIncludes/sagerTxt.php');

// Her updateres fase, kategori og bilag til bilag + tilknyt af arbejdsseddel: saved before anything is drawn, then back
// to the case (Post/Redirect/Get).
if (isset($_POST['ret_bilag'])) {
	$gemBilagId = bilagRequestId($_POST, 'bilag_id');
	$gemKildeId = bilagRequestId($_POST, 'kilde_id');
	if ($gemBilagId > 0 && $gemKildeId > 0) {
		retBilagGem($gemBilagId, $_POST);
		header("Location: sager.php?sag_id=$gemKildeId&funktion=vis_sag");
		exit;
	}
}

$sag_id   = bilagRequestId($_GET, 'sag_id');
//$sag_id = if_isset($_POST['sag_id']);
$konto_id = bilagRequestId($_GET, 'konto_id');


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
$bilag_id = 0;

// The ids are read as numbers: they name the upload folder and the rows the page reads and writes.
$kilde_id = bilagRequestId($_GET, 'kilde_id');
$kildeFraGet = ($kilde_id > 0);
if (!$kildeFraGet) {
	$kilde_id = bilagRequestId($_POST, 'kilde_id');
}
if ($kilde_id > 0) {
	if ($kildeFraGet) {
		$kilde    = bilagRequestText($_GET, 'kilde');
		$bilag_id = bilagRequestId($_GET, 'bilag_id');
		$bilag    = bilagRequestText($_GET, 'bilag');
		$fokus    = bilagRequestText($_GET, 'fokus');
		$ny       = bilagRequestText($_GET, 'ny');
		$vis      = bilagRequestText($_GET, 'vis');
		$fase     = bilagRequestText($_GET, 'fase');
	} else {
		$submit      = bilagRequestText($_POST, 'submit');
		$kilde       = bilagRequestText($_POST, 'kilde');
		$bilag_id    = bilagRequestId($_POST, 'bilag_id');
		$bilag       = bilagRequestText($_POST, 'bilag');
		$fokus       = bilagRequestText($_POST, 'fokus');
		$kategori    = trim(bilagRequestText($_POST, 'ny_kategori'));
		if (!$kategori) $kategori = bilagRequestText($_POST, 'kategori');
		$kategori    = db_escape_string($kategori); // only used in the insert of an upload
		$beskrivelse = bilagRequestText($_POST, 'beskrivelse');
		$fase        = bilagRequestText($_POST, 'fase');
		$bilag_fase  = bilagRequestText($_POST, 'bilag_fase');
	} 
	
	
	if ($bilag_id) {
		ret_bilag($bilag_id);
	} elseif (ifset($_FILES, array('uploadedfile', 'name'))) {
	
		//$filnavn=basename($_FILES['uploadedfile']['name']);
		//$filnavn=htmlentities($filnavn,ENT_COMPAT,$charset);
			//$test=$_FILES['uploadedfile']['name'];
			//echo "file:$test[0]".count($_FILES['uploadedfile']['name']);
			//echo "beskrivelse: $beskrivelse";
			//exit;
			if ((empty($_FILES['uploadedfile']['name'][0])) && $beskrivelse){
				$messages = findtekst('3146|Vælg én eller flere filer der skal uploades', $sprog_id);
				upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$messages,$beskrivelse);
			} elseif ((empty($beskrivelse)) && $_FILES['uploadedfile']['name'][0]){
				$messages = findtekst('3147|Beskrivelse er ikke udfyldt', $sprog_id);
				upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$messages,$beskrivelse);
			} elseif ((empty($_FILES['uploadedfile']['name'][0])) && (empty($beskrivelse))) {
				$messages = findtekst('3148|Der mangler både beskrivelse og filer', $sprog_id)."!";
				upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$messages,$beskrivelse);
			} else {
			$count = count($_FILES['uploadedfile']['name']);
			
			for($x =0; $x< $count;$x++){
				$filnavn=basename($_FILES['uploadedfile']['name'][$x]);
				$filnavn=htmlentities($filnavn,ENT_COMPAT,$charset);
				$i=strlen($filnavn);
			
				$t="";
				$filtype="";
				while ($i>0 && $t!='.'){
				$filtype=$t.$filtype;
					$t=substr($filnavn,$i,1);
					$i--;
				}
				// Hvis der er flere end 1 fil får filerne et nr foran navnet
				if ($count > 1) {
				 $nyfilnavn = ($x+1)."_".$filnavn;
				} else {
				 $nyfilnavn = $filnavn;
				}
				$fase = (int)$fase;
				$datotid=date('U');
				$qtxt = "insert into bilag(navn,filtype,beskrivelse,datotid,assign_to,assign_id,kategori,fase,hvem,bilag_fase) "; 
				$qtxt.= "values ";
				$qtxt.= "('".db_escape_string($nyfilnavn)."','".db_escape_string($filtype)."','".db_escape_string($beskrivelse)."',";
				$qtxt.= "'$datotid','sager','$kilde_id','$kategori','$fase','$ansat_navn','".db_escape_string($bilag_fase)."')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$qtxt = "select max(id) as id from bilag where assign_to = 'sager' and datotid='$datotid'";
				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$ny_id=$r['id']; // lægger 1 til ved hver gang den kører
				if (!file_exists("../bilag/".$db."/".$kilde_id)) {
					if (!file_exists("../bilag")) mkdir("../bilag",0777); 
					if (!file_exists("../bilag/".$db)) mkdir("../bilag/".$db,0777);
					if (!file_exists("../bilag/".$db."/".$kilde_id)) mkdir("../bilag/".$db."/".$kilde_id); 
				}
				$tmp="../bilag/".$db."/".$kilde_id."/".$ny_id.".".$filtype;
				
				//echo "tmp: $tmp<br>";
				/*
				// her er til enkelt fil opload
				$i=strlen($filnavn);
				$t="";
				$filtype="";
				while ($i>0 && $t!='.'){
				$filtype=$t.$filtype;
					$t=substr($filnavn,$i,1);
					$i--;
				} 
				
				$datotid=date('U');
				db_modify("insert into bilag(navn,filtype,beskrivelse,datotid,assign_to,assign_id,kategori,fase,hvem,bilag_fase) values('".db_escape_string($filnavn)."','".db_escape_string($filtype)."','".db_escape_string($beskrivelse)."','$datotid','sager','$kilde_id','$kategori','$fase','$brugernavn','".db_escape_string($bilag_fase)."')",__FILE__ . " linje " . __LINE__);
				$r=db_fetch_array(db_select("select id from bilag where assign_to = 'sager' and datotid='$datotid'",__FILE__ . " linje " . __LINE__));
				$ny_id=$r['id'];
				if (!file_exists("../bilag/".$db."/".$kilde_id)) {
					if (!file_exists("../bilag")) mkdir("../bilag",0777); 
					if (!file_exists("../bilag/".$db)) mkdir("../bilag/".$db,0777);
					if (!file_exists("../bilag/".$db."/".$kilde_id)) mkdir("../bilag/".$db."/".$kilde_id); 
				}
				$tmp="../bilag/".$db."/".$kilde_id."/".$ny_id.".".$filtype;
				*//*
				if(!is_uploaded_file($_FILES['uploadedfile']['tmp_name'][$x]))
        {
					$messages[] = $filnavn.' No file uploaded."<br>"';
        }*/
				if(move_uploaded_file($_FILES['uploadedfile']['tmp_name'][$x],"$tmp")) {
				
					print "<meta http-equiv=\"refresh\" content=\"1;URL=sager.php?sag_id=$kilde_id&funktion=vis_sag\">";
					//$messages[] = $filnavn.' Uploaded."<br>"';
				}	else {
					$messages = findtekst('3152|Der er sket en fejl under upload, prøv venligst igen', $sprog_id);
					upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,$messages);
				}
			}// her slutter løkke til opload 
		}
	} else upload($kilde_id,$kilde,$bilag_id,$bilag,$fokus,$filnavn,$fase,'','');
}
################################################################################################################
/**
 * Saves the voucher form "Ret fase & kategori i bilag": description, phase, category and the forms (tjekskema) the
 * voucher is attached to. The ids are used as numbers and the texts are escaped for SQL.
 *
 * @param int $bilagId The voucher's id (bilag.id).
 * @param array<string, mixed> $post The posted form fields: beskrivelse, bilag_fase, ny_kategori, kategori,
 *                                   tjekskema (the forms' ids) and skemavalg ('on'/'off' per form, same index).
 * @return void
 */
function retBilagGem($bilagId, array $post) {
	$bilagId = (int) $bilagId;
	$beskrivelse = db_escape_string(bilagRequestText($post, 'beskrivelse'));
	$fase = db_escape_string(bilagRequestText($post, 'bilag_fase'));
	$kategori = trim(bilagRequestText($post, 'ny_kategori'));
	if (!$kategori) $kategori = bilagRequestText($post, 'kategori');
	$kategori = db_escape_string($kategori);
	$skemavalg = ifset($post, 'skemavalg', array()); // array fra checkbox
	$tjekskema = ifset($post, 'tjekskema', array()); // array med tjekskema id fra hidden field efter checkbox
	if (is_array($tjekskema) && is_array($skemavalg)) {
		for ($x = 0; $x < count($tjekskema); $x++) {
			$skemaId = bilagRequestId($tjekskema, $x);
			if (!$skemaId) {
				continue;
			}
			$r = db_fetch_array(db_select("select * from bilag_tjekskema where bilag_id = '$bilagId' and tjekskema_id = '$skemaId'",__FILE__ . " linje " . __LINE__));
			$chk_id = bilagRequestId($r, 'id');
			$chk_tjekskema_id = ifset($r, 'tjekskema_id');
			if (ifset($skemavalg, $x) == 'on' && !$chk_tjekskema_id) {
				db_modify("INSERT INTO bilag_tjekskema (tjekskema_id,bilag_id) VALUES ('$skemaId','$bilagId')",__FILE__ . " linje " . __LINE__);
			} elseif (ifset($skemavalg, $x) == 'off' && $chk_tjekskema_id) {
				db_modify("delete from bilag_tjekskema where id = '$chk_id'",__FILE__ . " linje " . __LINE__);
			}
		}
	}
	db_modify("update bilag set beskrivelse='$beskrivelse',bilag_fase='$fase',kategori='$kategori' where id = '$bilagId'",__FILE__ . " linje " . __LINE__);
}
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
		if ($bilag_status==$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]</option>";
	}
	for($y=0;$y<=count($tjek_id);$y++) {
		if ($bilag_status!=$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]</option>";
	}
print "</select></td></tr>\n";
if ($sags_kat[1]) {
	print "<tr><td>".findtekst('2837|Kategori', $sprog_id)."</td><td><select style=\"width:400px\" name=\"kategori\">\n";
	print "<option value=\"\">&nbsp;</option>\n";
	$x=1;
	while ($sags_kat[$x]) {
		print "<option value=\"$sags_kat[$x]\">$sags_kat[$x]</option>\n";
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
function ret_bilag() {
	global $charset;
	global $sprog_id;
	
	$bilag_id=bilagRequestId($_GET, 'bilag_id');
	$kilde=bilagRequestText($_GET, 'kilde');
	$kilde_id=bilagRequestId($_GET, 'kilde_id');
	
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
	print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td><input style=\"width:400px\" type=\"text\" name=\"beskrivelse\" value=\"$bilag_beskrivelse\"></td></tr>\n";
	//print "<tr><td>".findtekst('914|Beskrivelse', $sprog_id)."</td><td><b>$bilag_beskrivelse</b></td></tr>\n";
	print "<tr><td>".findtekst('2836|Fase', $sprog_id)."</td><td><select style=\"width:400px\" name=\"bilag_fase\">\n";
	for($y=0;$y<=count($tjek_id);$y++) {
			if ($bilag_fase==$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]&nbsp;</option>";
		}
		for($y=0;$y<=count($tjek_id);$y++) {
			if ($bilag_fase!=$tjek_punkt[$y]) print "<option value=\"$tjek_punkt[$y]\">$tjek_punkt[$y]&nbsp;</option>";
		}
	print "</select></td></tr>\n";
	if ($sags_kat[1]) {
		print "<tr><td>".findtekst('2837|Kategori', $sprog_id)."</td><td><select style=\"width:400px\" name=\"kategori\">\n";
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