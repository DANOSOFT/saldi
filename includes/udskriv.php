<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/udskriv.php --- ver 5.1.1 --- 2026-12-10---
// LICENS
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
// 2013.03.20 Tilføjet mulighed for fravalg af logo på udskrift. Søg "PDF-tekst"
// 2013.12.02	Efter udskrivning af kreditorordre, åbnes ordre som debitorordre. Tilføjer $art. Søg $art.
// 2013.12.10	Efter udskrivning, åbnes ordren 2. gang v. popup. Tilføjet "|| $popup", søg 20131210
// 2014.06.13 Har sat gammel og ny kode sammen, så det virker til både saldi og stillads. Søg efter 'stillads' for indsat kode
// 2016.11.25 PHR Indført html som formulargenerator som alternativ til postscript. Søg htmfp, .htm & weasyprint
// 2017.03.24	PHR Blev smidt af efter udskriv som PDF grundet at det ikke mere kører i popup. Søg art='R'
// 2018.04.18	PHR Tilføjet udskriv til='fil'
// 2019.01.03 PHR	Tilføjet '.ps' 20190103
// 2019.04.16 PHR - Added localPrint for printing through local webserver (raspberry) 
// 2019.10.23 PHR - $exec_path now read from admin settings #20191023
// 2019.11.05 PHR - Varius cleanup
// 2020.01.13 PHR - Print from 'genfakturer' returned to includes/ordreliste.php which does not exist. 20200113
// 20230522 PHR php8
// 20260102 LOE Added alert to install pdftk if not already done.
// 20260217 LOE Updated the $href for 'DO' type.
// 20260320 PHR cleanup (pdftk)
// 20260428 LOE added more options for 'DO' type and updated faktura navigation for pick list.
// 20260512 LOE Updated the code to allow printing multiple files no matter the state of 'Use HTML / CSS for form generation-SD-490'
// 20260812 MJ Valider returside til relative stier; undgaar open-redirect og XSS via JS/href-kontekst
// 20260820 CX/PHR Return reminder prints to the reminder instead of the debtor order form.
// 20260901 CL/LH SD-664: ret <?= i dobbelt-quoted streng (redirect ved manglende pdftk blev aldrig udfort)
//             og giv retur-link ved 'PDF-fil ikke fundet' i stedet for blindgyde (browser-Back re-POSTer)
// 20260909 Sawaneh JOB-124: menu S honours a returside pointing at the debtor order instead of forcing the order list.
// 20260914 CDX/LH SST-789: Render session-owned invoice batches before publishing a PDF.
// 20260925 CL/LH SST-823 + SST-780: PostScript prints use only the .ps (it has every page; appending the _N.htm pages
//             printed pages 2..N twice) and keep the document name instead of "udskrift". HTML pages merge in numeric order.
// 20261006 CL/LH SST-851: Tilbage/Luk on the print page acts once; a repeated click while the order loads is ignored.
// 20261023 CL/LH MB-58: Tilbage after printing from an order returns to that order again, not the order list.
//                The route now follows where the print started (bulk/list/order) instead of the area file,
//                which only records the list tab the last order was opened from.
// 20261103 CL/ASR $permission_key declared for the roles and permissions system, as every page does now; nothing else changed here.
// 20261104 CL/ASR A PDF print that cannot be made shows the error box (includes/errorReport.php) with a report to Saldi instead of "Kontakt support"; Tilbage stays below it.
// 20261105 CL/MMR SD-807 The PDF error texts and the print choice screen (Luk, Udskriftsvalg) are shown in the user's language.
//                 The print-batch error is escaped in the page charset.
// 20261109 CL/SZ MB-137 historik() escapes the order's contact and reference before looking them up in ansatte.
// 20261112 CL/MMR SST-1015 Removed the DIAG error_log line written on every print.
// 20261113 CDX/NTR Keep error reporting and translate the PDF fallback in the page charset.
// 20261120 CDX/NTR Prepare non-A4 backgrounds as real PDFs and rebuild invalid cached copies.
// 20261120 CDX/NTR Extract background preparation into a directly testable helper.
// 20261127 CDX/NTR Return single POS delivery-note PDFs to the same checkout sale in both menu layouts.
// 20261130 CL/MMR SST-1052 historik(): the document is uploaded and checked with ncftpRun() (no shell); files are moved in PHP and ps2pdf gets a quoted file name.
// 20261201 CDX/NTR Use the checkout's explicit return URL for delivery notes.
// 20261210 CL/SZ MB-137 historik() escapes the order's contact and reference without encoding conversion (db_escape_string(..., false)), so a LATIN9 database keeps their bytes (CodeRabbit).

@session_start();
$s_id=session_id();
header('Expires: Mon, 01 Jan 2017 05:00:00 GMT'); 
header('Cache-Control: no-store, no-cache, must-revalidate');  
header('Cache-Control: post-check=0, pre-check=0', FALSE); 
header('Pragma: no-cache');

$css="../css/standard.css";		
		
include("../includes/connect.php");
$permission_key = 'any';
include("../includes/online.php");
include("../includes/std_func.php");

if (!isset($exec_path)) $exec_path="/usr/bin";
$localPrint=if_isset($_COOKIE, NULL, 'localPrint');
$udfil=$zx=NULL;

$ps_fil        = if_isset($_GET, NULL, 'ps_fil');
$printBatch = null;
if (is_string($ps_fil) && isset($_SESSION['printBatch']['file']) && $_SESSION['printBatch']['file'] === $ps_fil
    && dirname($ps_fil) === $db . '/' . abs((int)$bruger_id)) {
	$printBatch = $_SESSION['printBatch']['documents'];
}
$valg          = if_isset($_GET, NULL, 'valg');
$logoart       = if_isset($_GET, NULL, 'logoart');
$id            = if_isset($_GET, NULL, 'id');
$udskriv_til   = if_isset($_GET, NULL, 'udskriv_til');
$udskrift      = if_isset($_GET, NULL, 'udskrift');
$bgr           = if_isset($_GET, NULL, 'bgr');          # stillads
$art           = if_isset($_GET, NULL, 'art');
$ordreliste    = if_isset($_GET, NULL, 'ordreliste');
$ordre_antal   = if_isset($_GET, NULL, 'ordre_antal');
$returside    = if_isset($_GET, NULL, 'returside');
// 20260812 MJ Begraens til same-origin stier — afviser protokoller (javascript:, http://) og cross-origin URL'er
// 20260916 Sawaneh Declared $permission_key (roles & permissions, phase 3)
// 20261008 CDX/PHR Explain unavailable print files without incorrectly blaming PS2PDF.
$returside = (function($s) {
    $s = trim((string)$s);
    if ($s === '' || $s === 'ordreliste.php') return $s; // 'ordreliste.php' normaliseres nedenfor linje 93
    if (!mb_check_encoding($s, 'UTF-8')) return '';       // afvis ugyldig UTF-8 (json_encode returnerer false)
    if (preg_match('/[a-zA-Z][a-zA-Z0-9+\-.]*:/', $s)) return ''; // afvis protokol-URL'er (javascript:, http://)
    if (substr($s, 0, 2) === '//') return '';             // afvis protokol-relative URL'er (//evil.com)
    // Godkend relative stier (../x) og rod-relative stier (/x) — begge er same-origin
    // nav_back_url() gemmer $_SERVER['REQUEST_URI'] som /debitor/... saa rod-relative skal accepteres
    if (substr($s, 0, 3) === '../') return $s;
    if (substr($s, 0, 1) === '/') return $s;
    return '';
})($returside);
$locat      = if_isset($_GET, NULL, 'locat');
$bulk       = if_isset($_GET, NULL, 'bulk'); # formularprint() was called with id=-1
if ($art == 'R' && $id) {
	$returside = "../debitor/rykker.php?rykker_id=" . (int)$id;
}
$requestedReturside = $returside; # before the udskriv_til=PDF default below
if ($udskriv_til == 'PDF') { // refer ../includes/udskriv.php
	
	if (substr($art,0,1) == 'K' && !$returside) $returside = '../kreditor/ordreliste.php';
	elseif (!$returside) $returside = '../debitor/ordreliste.php';
    if (!$pdftk || !file_exists($pdftk)) {
        error_log("ERROR: pdftk is not installed. Please install pdftk first.");
        
        // Use JavaScript to alert and then redirect
        echo "<script>
                alert('ERROR: pdftk is not installed. Please install pdftk first.');
                setTimeout(function() {
                    window.location.href = " . json_encode($returside) . ";
                }, 1000); // 1 second delay
              </script>";
        exit();
    }
}

if ($returside=='ordreliste.php') { #20200113
	if ($art=='KO' || $art=='KK') $returside="../kreditor/ordreliste.php";
	else $returside="../debitor/ordreliste.php";
}

if ($udskriv_til=='historik') {
	historik($id,$ps_fil);
	$valg="tilbage";
}
if ($ordreliste) {
	$ordre_id = explode(",",$ordreliste);
}
if ($id && !$art) {
	$r=db_fetch_array(db_select("select art from ordrer where id = '$id'",__FILE__ . " linje " . __LINE__));
	$art=$r['art'];
} 
if (!$art) $art='DO';

if ($valg=="tilbage" && !$bgr) {
	if ((!$id && $art!='R') || $popup ) { # 20131210
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
  	exit;
	} else {
		if ($art=='R') print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/rykker.php?rykker_id=$id\">";
		elseif (substr($art,0,1)=='K') print "<meta http-equiv=\"refresh\" content=\"0;URL=../kreditor/ordre.php?id=$id\">";
		elseif ($art=='PO') print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/pos_ordre.php?id=$id\">";
		else print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/ordre.php?id=$id\">";
  	exit;
	}
} elseif ($valg=="tilbage" && $bgr) {# stillads
  if ($popup || (!$id && $art!='R')) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
  	exit;
	} else {
		if ($art=='R') print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/rykker.php?rykker_id=$id\">";
		else print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/ordre.php?id=$id\">";
  	exit;
	}
}
if (!$valg) {
	$valg="pdf";
	$qtxt="select id,box1 from grupper where art='PV'";
	if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		if ($r['box1']=='on') {
			$ip=$_SERVER['REMOTE_ADDR'];
			print "<!--!";
			system("lpq -P $ip", $tjek);
			print "-->";
			if ($tjek) {
				$ip=NULL;
			} else $valg='ip';
		}
	}
}
if ($valg) {
	include("../includes/connect.php"); #20191023
	$r=db_fetch_array(db_select("select var_value from settings where var_name='ps2pdf'",__FILE__ . " linje " . __LINE__));
	if ($r['var_value']) $ps2pdf=$r['var_value'];
	else $ps2pdf="$exec_path/ps2pdf";
	include("../includes/online.php");
	$log=fopen("../temp/$db/udskriv.log","a");
	fwrite($log,__line__." Valg: $valg\n");
	$qtxt="select box1,box2,box3 from grupper where art='PV'";
	fwrite($log,__line__." $qtxt\n");
  $r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if ($valg=="pdf" || $valg=="ip")  {
#		print "<!--";
	if ($printBatch !== null) {
		require_once __DIR__ . '/stdFunc/renderPrintBatch.php';
		try {
			renderPrintBatch(
				__DIR__ . '/../temp/' . $db . '/' . abs((int)$bruger_id),
				$printBatch,
				basename($ps_fil) . '.pdf',
				empty($r['box2']) && !empty($r['box3']),
				!empty($r['box2']) ? $r['box2'] : $ps2pdf,
				$pdftk,
				$udskriv_til !== 'PDF-tekst' && $udskriv_til !== 'fil'
			);
		} catch (RuntimeException $error) {
			fwrite($log, 'Print batch failed: ' . $error->getMessage() . "\n");
			if (!function_exists('saldi_error_box') || saldi_error_box(__FILE__ . ' linje ' . __LINE__, 'Print batch failed: ' . $error->getMessage(), '', false, 'app') === 'nosession') print '<p>' . htmlspecialchars(findtekst('8446|PDF-udskriften kunne ikke oprettes. Kontakt support.', $sprog_id), ENT_QUOTES, $charset) . '</p>';
			print '<a href="' . htmlspecialchars($returside ?: '../debitor/ordreliste.php', ENT_QUOTES, 'UTF-8') . '">' . findtekst('30|Tilbage', $sprog_id) . '</a>';
			exit;
		}
	} elseif (isset($r['box2']) && $r['box2']) {
	fwrite($log,__line__." system (\"$r[box2] ../temp/$ps_fil.ps ../temp/$ps_fil.pdf\"\n");
			system ("$r[box2] ../temp/$ps_fil.ps ../temp/$ps_fil.pdf");
		} elseif (isset($r['box3']) && $r['box3'] && $udskrift!='kontokort') { # Brug html
		// 20260925 SST-780/SST-823: skriv() writes page 1 to <c>.htm and page N to <c>_N.htm. Merge exactly those,
		// in numeric order, and keep the document name (not "udskrift"). Batches of several orders go through renderPrintBatch().
		list($a,$b,$c)=explode("/",$ps_fil);
		$htmfil = array("../temp/$a/$b/$c.htm");
		for ($side = 2; file_exists("../temp/$a/$b/{$c}_$side.htm"); $side++) {
			$htmfil[] = "../temp/$a/$b/{$c}_$side.htm";
		}
		$sidepdf = array();
		foreach ($htmfil as $i => $hf) {
			if (file_exists($hf) && filesize($hf)) {
				$sidepdf[] = count($htmfil) > 1 ? "../temp/$a/$b/{$c}_side" . ($i + 1) . ".pdf" : "../temp/$a/$b/$c.pdf";
				fwrite($log,__line__." system (\"weasyprint -e UTF-8 $hf " . end($sidepdf) . "\")\n");
				system ("weasyprint -e UTF-8 " . escapeshellarg($hf) . " " . escapeshellarg(end($sidepdf)));
			}
		}
		if (count($htmfil) > 1) {
			fwrite($log,__line__." system (\"$pdftk " . implode(' ', $sidepdf) . " cat output ../temp/$a/$b/$c.pdf\")\n");
			system ("$pdftk " . implode(' ', array_map('escapeshellarg', $sidepdf)) . " cat output " . escapeshellarg("../temp/$a/$b/$c.pdf"));
			foreach ($sidepdf as $sp) {
				if (file_exists($sp)) unlink($sp);
			}
		}
		foreach (array_merge($htmfil, array("../temp/$a/$b/$c.ps")) as $tmpfil) {
			if (file_exists($tmpfil)) unlink($tmpfil);
		}
	} else { # Brug PostScript
		// 20260925 SST-823: skriv()/bundtekst() write every page to <c>.ps. The <c>_N.htm files are only the HTML
		// variant of pages 2..N and must not be appended (that printed pages 2..N twice), so they are just removed.
		$ps_fil=str_replace("../temp/","",$ps_fil);
		$ps_fil=str_replace("$db/$db","$db",$ps_fil);
		list($a,$b,$c)=explode("/",$ps_fil);
		$psfil = "../temp/$a/$b/$c.ps";
		if (file_exists($psfil) && filesize($psfil)) {
			fwrite($log,__line__." system (\"$ps2pdf $psfil ../temp/$a/$b/$c.pdf\")\n");
			system ("$ps2pdf " . escapeshellarg($psfil) . " " . escapeshellarg("../temp/$a/$b/$c.pdf"));
		}
		foreach (array_merge(array($psfil, "../temp/$a/$b/$c.htm"), glob("../temp/$a/$b/{$c}_*.htm") ?: array()) as $tmpfil) {
			if (file_exists($tmpfil)) unlink($tmpfil);
		}
	}
	
	if ($zx) { # Brug PostScript 
		$tmp = system ("ls");
			fwrite($log,__line__." system (\"$ps2pdf ../temp/$ps_fil.ps ../temp/$ps_fil.pdf\")\n");
			
			
			#system ("$ps2pdf ../temp/$ps_fil.ps ../temp/$ps_fil.pdf");
			if (file_exists("../temp/$ps_fil.ps") && filesize("../temp/$ps_fil.ps") > 0) {
				system ("$ps2pdf ../temp/$ps_fil.ps ../temp/$ps_fil.pdf");
			} else {
				fwrite($log, "Error: PS file not found or empty: ../temp/$ps_fil.ps\n");
			}
		}

		fwrite($log,__line__." if (file_exists(\"../temp/$ps_fil.pdf\")\n");
		$ps_fil=str_replace("../temp/$db","",$ps_fil);
		// if (file_exists("../temp/$ps_fil.pdf")) {
		// 	if (strpos($ps_fil,'tilbud') && file_exists("../logolib/$db_id/tilbud_bg.pdf")) $bg_fil="../logolib/$db_id/tilbud_bg.pdf";
		// 	elseif (strpos($ps_fil,'ordre') && file_exists("../logolib/$db_id/ordrer_bg.pdf")) $bg_fil="../logolib/$db_id/ordrer_bg.pdf";
		// 	elseif (strpos($ps_fil,'fakt') && file_exists("../logolib/$db_id/faktura_bg.pdf")) $bg_fil="../logolib/$db_id/faktura_bg.pdf";
		// 	elseif (file_exists("../logolib/$db_id/bg.pdf")) $bg_fil="../logolib/$db_id/bg.pdf";
if (file_exists("../temp/$ps_fil.pdf")) {
    // Use the background file from GET if provided and exists
    // if (isset($_GET['bgr']) && $_GET['bgr'] && file_exists($_GET['bgr'])) {
    //     $bg_fil = $_GET['bgr'];
    // }

	if (isset($_GET['bgr']) && $_GET['bgr']) {
    $bgr_param = urldecode($_GET['bgr']);
	
    if (file_exists($bgr_param)) {
        $bg_fil = $bgr_param;
    }
}
	 elseif (strpos($ps_fil,'tilbud') && file_exists("../logolib/$db_id/tilbud_bg.pdf")) $bg_fil="../logolib/$db_id/tilbud_bg.pdf";
    elseif (strpos($ps_fil,'ordre') && file_exists("../logolib/$db_id/ordrer_bg.pdf")) $bg_fil="../logolib/$db_id/ordrer_bg.pdf";
    elseif (strpos($ps_fil,'fakt') && file_exists("../logolib/$db_id/faktura_bg.pdf")) $bg_fil="../logolib/$db_id/faktura_bg.pdf";
    elseif (file_exists("../logolib/$db_id/bg.pdf")) $bg_fil="../logolib/$db_id/bg.pdf";
			print "<!-- kommentar for at skjule uddata til siden \n";
			# $pdftk = trim(shell_exec("which pdftk") ?? '');
			# error_log("DIAG: pdftk_bin=$pdftk");

			if ($printBatch === null && $pdftk && file_exists($bg_fil) && $udskriv_til != 'PDF-tekst' && $udskriv_til != 'fil') {
				require_once __DIR__ . '/stdFunc/preparePrintBackground.php';
				$bg_fil = preparePrintBackground($bg_fil);
				$out = "../temp/" . $ps_fil . "x.pdf";
				system("$pdftk ../temp/$ps_fil.pdf background $bg_fil output $out", $rc);
				error_log("DIAG: pdftk rc=$rc, out_exists=" . (file_exists($out) ? 'YES' : 'NO'));
				if (file_exists($out)) {
					unlink("../temp/$ps_fil.pdf");
					rename($out, "../temp/$ps_fil.pdf");
				}
			}
			print "--> \n";
			
			if ($localPrint == 'on') {
				$qtxt="select id,box1 from grupper where art='PV'";
				$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				if ($r['box1']=='on') { 
					$filnavn="http://saldi.dk/kasse/".$_SERVER['REMOTE_ADDR'].".ip";
					if ($fp=fopen($filnavn,'r')) {
						$ip=trim(fgets($fp));
						fclose ($fp);
					} else $ip=NULL;
				}
			}
			if ($localPrint == 'on' && $ip) {
				$url="://".$_SERVER['SERVER_NAME'].=$_SERVER['PHP_SELF'];
				$url=str_replace("/includes/udskriv.php","",$url);
				if ($_SERVER['HTTPS']) $url="s".$url;
				$url="http".$url;
				if ($art=='R') $returside=$url."/debitor/rykker.php?rykker_id=".(int)$id;
				elseif ($art=='PO') $returside=$url."/debitor/pos_ordre.php";
				else $returside=$url."/debitor/ordre.php";
				$url.="/temp/$ps_fil";
				$printfil=end(explode('/', $ps_fil));
				$url=str_replace($printfil,'',$url);
				$qtxt="select firmanavn,fakturanr from ordrer where id=$id";
				$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$firmanavn=htmlentities($r['firmanavn']);
				$fakturanr=htmlentities($r['fakturanr']);
				print "<meta http-equiv=\"refresh\" content=\"0;URL=http://$ip/localprint.php?printfil=$printfil.pdf&url=$url&id=$id&returside=" . urlencode($returside) . "&bruger_id=$bruger_id&firmanavn=$firmanavn&fakturanr=$fakturanr\">\n";
				exit;
			} elseif ($valg=='ip') {
				print "<!--!";
				system("lpr -P $ip ../temp/$ps_fil.pdf &");
				print "--> \n";
				if ($art=='R') print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/rykker.php?rykker_id=$id\">";
				elseif ($art=='PO') print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/pos_ordre.php?id=$id\">";
				else print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/ordre.php?id=$id\">";
				exit;
			} elseif ($udskriv_til=='fil') {
				$r=db_fetch_array(db_select("select * from ordrer where id='$id'",__FILE__ . " linje " . __LINE__));
				print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/ordreliste.php?gem_id=$id&gem=../temp/$ps_fil.pdf&download=$r[kundeordnr]_$r[firmanavn].pdf\">";
				exit;
			}

			global $menu;

			include("../includes/topline_settings.php");
			if ($menu == 'S') {
				print "<table width=100% height=100%><tbody>"; 
				if ($returside) {
				 if ($art == 'R') {
					$href = "../debitor/rykker.php?rykker_id=" . (int)$id;
				 } elseif (substr($art,0,1)=='K'){
					$href="\"../kreditor/ordre.php?tjek=$id&id=$id&returside=" . urlencode($returside) . "\" accesskey=\"L\"";
				 } elseif (strpos($returside, '../debitor/ordre.php?') === 0 || strpos($returside, '../debitor/pos_ordre.php?') === 0) {
					$href = "\"" . htmlspecialchars($returside, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "\" accesskey=\"L\"";
				 } elseif (strpos($returside, "ordreliste.php") !== false && ($bulk || $locat || $requestedReturside)) {
					// Bulk print, or a print started from the order list: back to the list. Any art (DO, DK, PO)
					// reaches this point; R and K* are handled above.
					$href = "../debitor/ordreliste.php";
				 } else {
					// Single print started from the order itself (e.g. right after invoicing); returside is only
					// the udskriv_til=PDF default here: back to that order.
					$href = "../debitor/ordre.php?tjek=$id&id=$id&returside=" . urlencode($returside);
				 }
				} else { 
					$href = "udskriv.php?valg=tilbage&id=$id&art=$art\" accesskey=\"L\"";
				} 
				// A second click while the order page is still loading must not reach the
				// order's own Tilbage/Luk, which sits at the same spot (SST-851).
				print "<td width='10%'><a href=$href onclick=\"if (this.dataset.navigating) { return false; } this.dataset.navigating = '1'; this.querySelector('button').disabled = true;\">
					   <button style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">$ordre_antal ".findtekst('30|Tilbage', $sprog_id)."</button></a></td>";

				print "<td width='80%' align='center' title='".findtekst('2179|Klik her for at åbne filen i nyt vindue, højreklik her for at gemme', $sprog_id)."'>
					   <a href=../temp/$ps_fil.pdf target=blank>
					   <button style='$topStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">".findtekst('2180|Vis PDF udskrift', $sprog_id)."</button></a></td>";

				print "<td width='10%' align='right' style='$topStyle'></td>";
				print "<tr><td width=100% height=99% align='center' valign='middle' colspan='3'><iframe frameborder='0' width='100%' height='100%' scrolling='auto' src='../temp/$ps_fil.pdf'></iframe></td></tr>";
				print "</tbody></table>";

			} else {
				print "<table width=100% height=100%><tbody>";
				if ($returside) $href="\"" . htmlspecialchars($returside, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "\" accesskey=\"L\"";
				else $href="\"udskriv.php?valg=tilbage&id=$id&art=$art\" accesskey=\"L\"";
				print "<td width=\"10%\" height=\"1%\" $top_bund><a href=$href onclick=\"if (this.dataset.navigating) { return false; } this.dataset.navigating = '1';\">$ordre_antal ".findtekst('2172|Luk', $sprog_id)."</a></td>";
				print "<td width=\"80%\" $top_bund align=\"center\" title=\"".findtekst('2179|Klik her for at åbne filen i nyt vindue, højreklik her for at gemme', $sprog_id).">";
				print "<a href=../temp/$ps_fil.pdf target=blank>".findtekst('2180|Vis PDF udskrift', $sprog_id)."</a>";
				print "</td>";
				print "<td width=\"10%\" $top_bund align = \"right\"></td>";
				print "<tr><td width=100% height=99% align=\"center\" valign=\"middle\" colspan=\"3\"><iframe frameborder=\"0\" width=\"100%\" height=\"100%\" scrolling=\"auto\" src=\"../temp/$ps_fil.pdf\"></iframe></td></tr>";
				print "</tbody></table>";
			}
			print exit;

		} else {
			$fejl_retur = $returside ? htmlspecialchars($returside, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '../debitor/ordreliste.php';
			$pdfFejl = jsString(array(findtekst('8447|PDF-filen kunne ikke oprettes eller er ikke længere tilgængelig. Dan udskriften igen.', $sprog_id)));
			print "<BODY onLoad=\"javascript:alert(" . htmlspecialchars($pdfFejl, ENT_QUOTES, 'UTF-8') . ")\">";
			print "<p><a href=\"$fejl_retur\">" . findtekst('2172|Luk', $sprog_id) . "</a></p>";
		}
	}
  if ($valg=="printer") {
    system ("$r[box1] ../temp/$ps_fil");
    print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
    exit;
  }
	if ($valg==-1)	$ps_fil="formularprint.php?id=$id&formular=$formular";
	else {
		$ip=$_SERVER['REMOTE_ADDR'];
		print "<!--!";
		system("lpq -P $ip", $tjek);
		print "-->";
		if ($tjek) $ip=NULL;
		$ps_fil="formularprint.php?id=$id&formular=3&udskriv_til=printer&ip=$ip";
	}

  fclose ($log);
  #xit;
}

global $menu;

include ("../includes/topline_settings.php");

if ($menu == 'S') {
	print "<table width=\"100%\" height=\"75%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
	print "<tr><td height=\"1%\" align=\"center\" valign=\"top\">";
	print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"1\" cellpadding=\"0\"><tbody>";

	print "<td width=\"10%\"><a href=\"udskriv.php?valg=tilbage\" accesskey=\"L\">
		   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">" . findtekst('2172|Luk', $sprog_id) . "</button></a></td>";

	print "<td width=\"80%\" align=\"center\" style='$topStyle'>" . findtekst('8448|Udskriftsvalg', $sprog_id) . "</td>";

	print "<td width=\"10%\" align = \"right\" style='$topStyle'><br></td>";

	print "</tbody></table>";
	print "</td></tr>";
	print "<tr><td height=\"99%\" align = center valign = middle>";
	print "<table cellpadding=\"1\" cellspacing=\"1\" border=\"0\"><tbody>";

	print "<tr><td align=center><a href='udskriv.php?valg=pdf&ps_fil=$ps_fil'>
		   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">PDF</button></a></td></tr>";

	print "<tr><td align=center><a href='udskriv.php?valg=printer&ps_fil=$ps_fil'>
		   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">Printer</button></a></td></tr>";

	print "</tbody></table></td>";
	print "</tbody></table>";

} else {
	print "<table width=\"100%\" height=\"75%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
	print "<tr><td height=\"1%\" align=\"center\" valign=\"top\">";
	print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"1\" cellpadding=\"0\"><tbody>";
	print "<td width=\"10%\" $top_bund><a href=\"udskriv.php?valg=tilbage\" accesskey=\"L\">" . findtekst('2172|Luk', $sprog_id) . "</a></td>";
	print "<td width=\"80%\" $top_bund align=\"center\">" . findtekst('8448|Udskriftsvalg', $sprog_id) . "</td>";
	print "<td width=\"10%\" $top_bund align = \"right\"><br></td>";
	print "</tbody></table>";
	print "</td></tr>";
	print "<tr><td height=\"99%\" align = center valign = middle>";
	print "<table cellpadding=\"1\" cellspacing=\"1\" border=\"0\"><tbody>";
	print "<tr><td align=center> <a href='udskriv.php?valg=pdf&ps_fil=$ps_fil'>PDF</a></td></tr>";
	print "<tr><td align=center> <a href='udskriv.php?valg=printer&ps_fil=$ps_fil'>Printer</a></td></tr>";
	print "</tbody></table></td>";
	print "</tbody></table>";
}

exit;

function historik($id,$filnavn) {
global $db;
global $bruger_id;
global $sprog_id;
global $exec_path;

	$r=db_fetch_array(db_select("select var_value from settings where var_name='ps2pdf'",__FILE__ . " linje " . __LINE__));
	if ($r['var_value']) $ps2pdf=$r['var_value'];
	else $ps2pdf="$exec_path/ps2pdf";

	if (!file_exists("$filnavn")) {
	print "<BODY onLoad=\"javascript:alert('indl&aelig;sning af $filnavn fejlet')\">";
		return ('indl&aelig;sning af $filnavn fejlet');
	}
	$dd=date("Y-m-d");
	$r=db_fetch_array(db_select("select * from ordrer where id='$id'",__FILE__ . " linje " . __LINE__));
	$kundeordnr=$r['kundeordnr'];
	$konto_id=$r['konto_id'];
	$kontakt=db_escape_string($r['kontakt'] ?? '', false);
	$ref=db_escape_string($r['ref'] ?? '', false);
	$status=$r['status'];
	$art=$r['art'];

	if (!$status) $notat = findtekst(488,$sprog_id);
	elseif ($status==1 || $status==2) $notat = findtekst(489,$sprog_id);
	elseif ($art=='DO') $notat = findtekst(498,$sprog_id);
	else $notat = findtekst(499,$sprog_id);
	$tidspkt=date("H:i");
	$notat=str_replace('$time',$tidspkt,$notat);

	$r=db_fetch_array(db_select("select id from adresser where art='S'",__FILE__ . " linje " . __LINE__));
	$egen_id=$r['id']*1;

	$r=db_fetch_array(db_select("select * from ansatte where konto_id='$egen_id' and navn = '$ref'",__FILE__ . " linje " . __LINE__));
	$ansat_id=$r['id']*1;
	
	$r=db_fetch_array(db_select("select * from ansatte where konto_id='$konto_id' and navn = '$kontakt'",__FILE__ . " linje " . __LINE__));
	$kontakt_id=$r['id']*1;

	db_modify("insert into historik(konto_id,kontakt_id,ansat_id,notat,notedate,kontaktet) values ('$konto_id','$kontakt_id','$ansat_id','$notat','$dd','$dd')",__FILE__ . " linje " . __LINE__);
	$r=db_fetch_array(db_select("select id from historik where konto_id='$konto_id' and kontakt_id='$kontakt_id' and ansat_id='$ansat_id' and notat='$notat' and notedate='$dd'",__FILE__ . " linje " . __LINE__));
	$bilag_id=$r['id'];

	$r=db_fetch_array(db_select("select * from grupper where art='FTP'",__FILE__ . " linje " . __LINE__));
	$box1=$r['box1'];
	$box2=$r['box2'];
	$box3=$r['box3'];
	$mappe=$r['box5'];
	$undermappe="debitor_$konto_id";
	$ftpfilnavn="doc_".$bilag_id;

	require_once(__DIR__ . '/ncftpFunc.php');
	$ftpDir="../temp/$db";
	$pdfnavn=$ftpfilnavn.".pdf";
	$putDirCommands = array("mkdir $mappe", "cd $mappe", "mkdir $undermappe", "cd $undermappe");
	$getDirCommands = array("cd $mappe", "cd $undermappe");
	$verified = false;
	// The print file is only touched when ncftp can run. The PDF is uploaded and checked by downloading it again
	// (ncftpPutVerified()); it is only removed after that, otherwise it stays as <name>.pdf.
	if (ncftpCanRun($box1, $box2, $box3, array_merge($putDirCommands, array("put $ftpfilnavn", "bye")))) {
		// A file left by an earlier run must not be taken for this print's PDF.
		foreach (array($ftpfilnavn, $pdfnavn) as $old) {
			if (is_file("$ftpDir/$old")) {
				unlink("$ftpDir/$old");
			}
		}
		if (file_exists("$ftpDir/../$filnavn")) {
			rename("$ftpDir/../$filnavn", "$ftpDir/$ftpfilnavn");
		}
		system("cd ".escapeshellarg($ftpDir)."\n$ps2pdf ".escapeshellarg($ftpfilnavn)."\n");
		// As before: the original is removed even when ps2pdf made no PDF, so only a PDF can be uploaded.
		if (file_exists("$ftpDir/$ftpfilnavn")) {
			unlink("$ftpDir/$ftpfilnavn");
		}
		if (is_file("$ftpDir/$pdfnavn")) {
			$verified = ncftpPutVerified($box1, $box2, $box3, $putDirCommands, $getDirCommands, $ftpDir, $pdfnavn, $ftpfilnavn, "ftplog");
			if ($verified) {
				unlink("$ftpDir/$pdfnavn");
			}
		}
	}
	$langt_filnavn="../temp/$db/".$ftpfilnavn;
	if ($verified) {
		$tmp=explode("/",$filnavn);
		$filnavn=($tmp[count($tmp)-1]);
		$filnavn.=".pdf";
		$filnavn=db_escape_string($filnavn);
		db_modify("update historik set dokument='$filnavn' where id='$bilag_id'",__FILE__ . " linje " . __LINE__);
		$alerttekst=findtekst(490,$sprog_id);
		print "<BODY onLoad=\"javascript:alert('$alerttekst')\">";
	} else {
		$alerttekst=findtekst(506,$sprog_id);
		print "<BODY onLoad=\"javascript:alert('$alerttekst')\">";
	}
}
?>
