<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/online.php --- ver 5.1.1 --- 2026-12-08---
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
// 20120905 $ansat_navn bliver nu sat her. Søg 20120905
// 20130120 $sag_rettigheder bliver nu sat her. Søg 20130120
// 20140112 ændres headertekst til så google ikke tror at siderne er på norsk 
// 20140117 Remmet 2 linjer og fjernet id  + $g_id fre 3. linje (Gav efterfølgende duplicate key value violates unique constraint "grupper_pkey") . Søg 20140117
// 20140502	Indsat javascript i header til ordrelinje udfoldning - PHR Danosoft.Søg 20140502  
// 20150104 Indsat kontrol for om database er blevet opdateret. Søg 20150104
// 20150104 Ændret alert til tekstboks. Søg tekstboks
// 20170213 Initialiserer $meta_returside.
// 20171009 Table / body styles flyttet fra css/pos.css så font size kan sættes som variabel. søg 21071009
// 20190110 timezone og andre systemvariabler hentes nu fra tabellen settings. 
// 20190412 customAlertText hentes nu fra tabellen settings. 
// 20190412 PHR - "1)!='1')" changed to "1)<'1')" to support read only function. 20190529
// 20190605 PHR Check for version from 'regnskab' before trying to fetch from 'settings' 20190605.
// 20190704 RG (Rune Grysbæk) Mysqli implementation 
// 20190821 PHR Check if account is closed ($lukket). 
// 20200225 PHR Some corrections regarding MySQLi;
// 20200928 PHR Added '$db_id &&' to avoid error if no db_id when calling labelprint.php from mylabel.php 20200928 
// 20200930 PHR Added  'order by logtime desc limit 1' to 'select * from online'
// 20201218 LOE Added this to replace the previous function as it displays autosize not a function error 20201218
// 20210916 LOE Added lingua as language set for admins* 
// 20211001 PHR	Simplyfying language
// 20211018 LOE fixed some bugs..checking if the select and fetch query is true.
// 20211220 PHR removed if ($r['box5']) from '20210928'. Why was it set?? 
// 20220105 PHR Sets $sprog_id=$languageID
// 20220212 PHR	MySale users removed from 'grupper' 
// 20230725 LOE Initilized $webservice and some modifications.
// 20230801 LOE Minor modifications; javascript and css path 
// 20231107 PK Added css- and javascript-link for flatpickr
// 20240422 PHR Added 'S' in box3 when insertion uset in grupper
// 26042024 PBLM changed the path of the javascript and css files to be relative to the file location for flatpickr
// 23-05-2024 PBLM Setup notification from easyUBL
// 20251119 PHR added  && $title != "POS Ordre" to if (!$isApiCall) 
// 20260115 PHR fetch from settings disabled if $ver < '3.7.2'
// 20260120 PHR fetch from settings disabled if table settings does not exist
// 20260129 PHR More updates to make it work with very old releases.
// 20260320 PHR cleanup (pdftk)
// 20260402 PHR Bypass style if title = 'Bordplan'
// 20260424 PHR Added thisDb to prevent admins updating in the wrong accunt
// 20260904 Sawaneh WP-1.3: nav_push popup arg now uses the popup=1 request flag, not the user preference
// 20260909 CDX/LH SST-782: Use the light default for missing or empty background settings.
// 20260916 SS Denied module access is now written to audit_log (the message always said so).
//             Phase 3 gate: perm_enforce_request() after the legacy check ($permission_key / $permission_level / $permission_post_read declared by the page, $modulnr as fallback); auditor sessions get the Revisor role once enforcement is 'deny'.
// 20260924 Sawaneh SST-757: Empty online.regnskabsaar falls back to the newest open fiscal year and is written back to online and brugere.
//                  Users created via Sager -> Ansatte had none, and every fiscal_year = '' query failed on Postgres.
// 20261001 SS Settings insert skipped when a parallel request already added the key (unique index on settings).
// 20261002 SS Same for the USET row in grupper (unique index on the settings arts of grupper).
// 20261002 CL/SZ SST-812: Inline javascript/posScanBuffer.js first in the head of the POS Ordre page, so scanner keystrokes typed while the page loads are not lost.
// 20261004 SS $brugernavn_raw holds the user name unescaped; $brugernavn stays escaped as before.
// 20261031 CL/ASR <html data-theme/data-size> and css/saldi-fonts.css only on the shell, the dashboard and the settings pages (systemdata except kontoplan.php and kontokort.php).
//                 Every other page prints master's plain <html>.
// 20261031 CL/ASR $skipLogtime (set by the topbar's polling endpoints, index/notifications.php and index/globalSearch.php) leaves online.logtime alone, so a tab that only polls still ages out.
// 20261101 CL/ASR The per-user colours (settings colors/buttonColor and buttonTxtColor) are no longer read: $buttonColor and $buttonTxtColor are always the standard #114691 / #ffffff, as for a user who never chose a colour.
// 20261102 CL/ASR $regnskab_pakke: the account's package from the self-service signup, used by finans/bogfor.php.
// 20261103 CL/ASR QA round 2: the old module gate refuses through perm_refuse(), so both gates give the same translated text (5548), HTTP 403 and the way back to Oversigt.
// 20261104 CL/ASR A fatal PHP error (E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR) on an HTML page with a session shows the error box of includes/errorReport.php, so the user can send a report.
//                 API, JSON, webservice and CLI requests, redirects and non-HTML answers (PDF, CSV) are left as before.
//                 A page load also shows the box of an earlier page that moved on before it could be seen (a meta refresh right after a failed query).
// 20261105 CL/LH The tenant's lower grupper version goes to regnskab.version through tjek4opdat_skriv_version(), which writes only under the update lock, as at login.
// 20261105 CL/LH A form drawn in another regnskab (thisDb) ends the request after the message, instead of running the page on an emptied $_POST and $_GET.
//                On diverse.php (Kontoindstillinger) that died in the settings permission gate and the page chrome.
//                The posted thisDb in the message goes through jsString(), so a forged value cannot run script.
// 20261105 CL/LH The old module gate checks the Kontoplan right (position 0) on the pages that declare system.kontoplan: kontoplan.php, kontokort.php and stdktoplan.php refuse a user without it.
//                $modulnr 0 means no module check, so such a user opened the chart of accounts and its balances by URL.
//                This includes a user without a rights string (NULL, '' or '0'), such as a Sager employee's login, which the gate skipped before.
// 20261105 CL/MMR SD-807 'Session expired' uses the language chosen on the login page (languageId cookie), as there is no online row, and 'Account closed' is translated.
//                 'Account closed' uses the login page language during login and loads std_func.php itself, as some pages include online.php first.
// 20261106 CL/MMR SD-812 The 'account switched', 'logged out' and 'no rights' messages are translated; the account switch alert is JS-escaped.
//                 Their blocks include std_func.php through __DIR__.
// 20261112 LOE SST-967 An empty rights string is no rights; the sag workflow and the Mit Salg label page are the exceptions, and every order or history row a request names is bound to what the gate proved.
//              The label page's Mit Salg proof is that the account has no brugere row.
// 20261109 ASR The CRM (debitor/crm.php) is a UI chrome page too: it is built from css/saldi-kit.css, so it gets css/saldi-fonts.css (Inter, Saldi Grotesk), data-theme and data-size like the dashboard and the settings pages.
// 20261109 NTR - Moved the cookie include below the comment header.
// 20261112 CL/MMR SST-1005 Call refreshFollowingOpeningBalances(), so postings in an earlier fiscal year reach the later years' opening balances.
// 20261113 CDX/NTR Merge translated session messages with role enforcement and error reporting.
// 20261113 CDX/NTR Normalize the file header for guardrail checks.
// 20261113 LOE SST-967 The module refusal is #1033's perm_refuse(), and an admitted case or Mit Salg page reaches the role gate as 'any'.
// 20261114 CL/ASR Saldi's own message box (javascript/saldi-dialog.js via includes/dialogHead.php) in place of the browser's alert() and confirm() on every page with this head, except the POS pages.
// 20261114 CL/ASR A session that still owes its two-factor code ($_SESSION['twofactor_pending'], set by index/login.php) is not logged in on any page but the login itself.
// 20261116 CL/MMR SST-1005 Merged with the permission gates: refreshFollowingOpeningBalances() now runs after the module gate and perm_enforce_request(), so a refused request writes nothing.
// 20261130 CL/MMR MB-178 A page may set $permission_level_check (a Closure) that decides write once the company database is open and before any output.
// 20261201 CL/MMR MB-178 Codex round 19: a provenance block names where $permission_level_check comes from.
// 20261203 CL/MMR SD-706 $skipPageInit (set by a page that answers with a file, such as the cash journal's CSV download) skips the page setup: no user settings row (USET), no navigation entry and no opening-balance check.
//                 An empty fiscal year is used for the request only, saved neither on the session nor on the user, so the next page saves both.
//                 The session, its logtime and both permission gates run as before.
// 20261204 CL/MMR MB-178 Codex round 32: the language fallback in the block that runs the permission check has braces.
// 20261208 CL/LH Merge of master into #1199: master's SST-967 gate replaces the old module gate, and the Kontoplan pages (system.kontoplan, position 0) are refused right after it.
//                They are refused also without a rights string, as the old gate of 20261105 did.

/**
 * Set by the page that includes this file, before the include (debitor/ordre.php for its customer links); other pages leave it unset.
 * @var Closure|null $permission_level_check
 */
include_once(__DIR__ . '/stdFunc/cookie.php'); // 20261009 Sawaneh saldi_setcookie() on every page, also before login

#include("../includes/connect.php"); #20211001
if (!isset($buttonColor))    $buttonColor = '#114691';
if (!isset($buttonTxtColor)) $buttonTxtColor = '#ffffff';
if (!isset($uiTheme))        $uiTheme = 'light';
if (!isset($uiSize))         $uiSize = 'normal'; // text size: normal | large (front-page addendum 3 §3.3), printed as data-size
if (!isset($nextver))        $nextver = 0;
if (!isset($useSettings))    $useSettings = '';

$url = $_SERVER['REQUEST_URI'];
$questionMarkPos = strpos($url, '?');
if ($questionMarkPos !== false) {
	$path = substr($url, 0, $questionMarkPos);
} else {
	$path = $url;
}
$slashCount = substr_count($path, '/');
$relativePath = str_repeat('../', max(0, $slashCount - 2));

// 20261005 Sawaneh The timezone cookie is gone (settings redesign G1.3): the setting below decides.
// 20261006 Sawaneh Every page prints its breadcrumb for the shell (page_auto_breadcrumb(), stdFunc/pageChrome.php).
// 20261009 Sawaneh $uiSize (settings ui/text_size per user) printed as <html data-size>, css/saldi-fonts.css linked (shell/settings/dashboard only).
// 20261013 Sawaneh data-size is also set by a one-line script: pages print a <title> before this html tag, and not every
// 20261124 LOE SST-967 History entries are ordered oldest first again; the case admission still refuses through the gate.
//                  parser merges the attributes of a second html tag onto the element it already created.
date_default_timezone_set('Europe/Copenhagen');
	#$r=db_fetch_array(db_select("select lukket,version from regnskab where id='1'",__FILE__ . " linje " . __LINE__)); # 20190605
$r = db_fetch_array(db_select("select id, var_value from settings where var_name='timezone'", __FILE__ . " linje " . __LINE__));
if ($r['var_value']) {
	$timezone = $r['var_value'];
	if (in_array($timezone, timezone_identifiers_list(), true)) {
		date_default_timezone_set($timezone);
	}
} else {
	$timezone = 'Europe/Copenhagen';
	if ($r['id']) $qtxt = "update settings set var_value='$timezone' where id='$r[id]'";
	else {
		$qtxt = "insert into settings (var_name,var_value,var_description)";
		$qtxt .= " values ";
		$qtxt .= "('timezone','$timezone','Generel tidszone. Anvendes hvis der ikke er sat tidszone i det enkelte regnskab')";
		$qtxt .= (in_array($GLOBALS['db_type'], array('mysql', 'mysqli')) ? '' : ' ON CONFLICT DO NOTHING');
	}
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}
$qtxt = "select var_value from settings where var_name='alertText'";
$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
$r ? $customAlertText = $r['var_value'] : $customAlertText = NULL; #20211018
$r = db_fetch_array(db_select("select var_value from settings where var_name='ps2pdf'", __FILE__ . " linje " . __LINE__));
$r ? $ps2pdf = $r['var_value'] : $ps2pdf = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='pdftk'", __FILE__ . " linje " . __LINE__));
$r ? $pdftk = $r['var_value'] : $pdftk = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='ftp'", __FILE__ . " linje " . __LINE__));
$r ? $ftp = $r['var_value'] : $ftp = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='dbdump'", __FILE__ . " linje " . __LINE__));
$r ? $dbdump = $r['var_value'] : $dbdump = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='tar'", __FILE__ . " linje " . __LINE__));
$r ? $tar = $r['var_value'] : $tar = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='zip'", __FILE__ . " linje " . __LINE__));
$r ? $zip = $r['var_value'] : $zip = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='weasyprint' or var_name='html2pdf'", __FILE__ . " linje " . __LINE__));
$r ? $weasyprint = $r['var_value'] : $weasyprint = NULL;
$r = db_fetch_array(db_select("select var_value from settings where var_name='systemLanguage'", __FILE__ . " linje " . __LINE__));
$r ? $systemLanguage = $r['var_value'] : $systemLanguage = 'Dansk';

if (!isset($meta_returside)) $meta_returside = NULL;
$db_skriv_id = NULL; #bruges til at forhindre at skrivninger til masterbasen logges i de enkelte regnskaber.
if (!isset($modulnr))    $modulnr = NULL;
if (!isset($db_type))    $db_type = "postgres";
if (!isset($webservice)) $webservice = NULL;
$ip = $_SERVER['REMOTE_ADDR'];
$ip              = substr($ip, 0, 10);
$sag_rettigheder = NULL;
# SST-967 the rights the session row itself carries, before the brugere lookup below replaces
# $rettigheder. A Mit Salg session has no brugere row, so this is where its placeholder '0' survives.
$online_rights = NULL;
$unixtime        = date("U");

$qtxt = "select * from online where session_id = '$s_id' order by logtime desc limit 1";
$q = db_select($qtxt, __FILE__ . " linje " . __LINE__, true);
$r = db_fetch_array($q);
// Two-factor login: index/login.php sets $_SESSION['twofactor_pending'] (ledger and user) when the password is right
// and removes it when the code is right too. Until then that login is not a session, on any page but the login
// itself, even if it has a row in online (the row is there for a moment while the code is sent as a text message).
// A row for another ledger or user in the same browser (mySale, a ledger opened from the admin pages) is left alone.
$tfaPending = (isset($_SESSION['twofactor_pending']) && is_array($_SESSION['twofactor_pending'])) ? $_SESSION['twofactor_pending'] : null;
if ($r && $tfaPending && empty($GLOBALS['saldiLoginFlow']) && isset($tfaPending['db'], $tfaPending['user'])
	&& (string) $tfaPending['db'] === trim((string) $r['db'])
	&& mb_strtolower((string) $tfaPending['user'], 'UTF-8') === mb_strtolower((string) $r['brugernavn'], 'UTF-8')) {
	db_modify("delete from online where session_id = '$s_id'", __FILE__ . " linje " . __LINE__, true);
	$r = false;
}
if ($r) {
	$dbuser = trim(if_isset($r['dbuser'], ''));
	$db = trim(if_isset($r['db'], ''));
	$regnaar = trim(if_isset($r['regnskabsaar'], ''));
	$brugernavn = db_escape_string($r['brugernavn']);
	$brugernavn_raw = (string) $r['brugernavn']; // unescaped, for values that are escaped again later (audit_log)
	$rettigheder = $r['rettigheder'];
	$online_rights = $r['rettigheder'];
	$superUserPermission = $rettigheder;
	$revisor = $r['revisor'];
	$logtime = $r['logtime'];
	($r['language_id']) ? $languageID = $r['language_id'] : $languageID = 0;
	$sprog_id = $languageID;
	if ($logtime && empty($skipLogtime)) {
		$qtxt = "update online set logtime = '$unixtime' where session_id = '$s_id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__, true);
	}
} elseif ($title != 'login' && $title != 'opdat' && $title != 'logud' && $title != 'Aaben regnskab') {
	if ($webservice) return ('Session expired');
	else {
		if (!$nextver) { # 20150125
			// check if std_func exists in the includes folder
			include(__DIR__ . '/std_func.php');
			// No online row, so the texts (also the close button of tekstboks()) use the language chosen on the login page.
			$sprog_id = (int) ifset($_COOKIE, 'languageId', 1);
			if ($sprog_id < 1 || $sprog_id > 3) {
				$sprog_id = 1;
			}
			$txt = '&nbsp;' . findtekst('8433|Din session er udløbet - du skal logge ind igen', $sprog_id);
			print tekstboks($txt);
			print "<meta http-equiv=\"refresh\" content=\"4;URL=../index/logud.php\">";
			exit;
		}
	}
}
if (isset($_POST['thisDb']) && $db && strpos($db,'_') && $db != $_POST['thisDb']) {
	include_once(__DIR__ . '/std_func.php'); // findtekst(), and jsString() through stdFunc/jsString.php
	$postedDb = is_scalar($_POST['thisDb']) ? (string) $_POST['thisDb'] : ''; // posted by the form, so escaped for the script below
	$txt = sprintf(findtekst('8463|Du har skiftet regnskab fra %s til %s, handling afbrudt', $sprog_id), $postedDb, $db);
	print "<script type='text/javascript'>alert(" . jsString(array($txt)) . ");</script>";
	print "<meta http-equiv=\"refresh\" content=\"0;URL=../index/index.php\">";
	$_POST = $_GET = NULL;
	exit; // the rest of this file and the page do not run on the emptied request (the settings gate and the page chrome need arrays)
}

$labelprint = 0;
if ($sqdb == 'udvikling') $labelprint = 1;
$kundedisplay = 0;

if ($modulnr && $modulnr < 100 && $db == $sqdb) { #Lukker vinduet hvis revisorbruger er logget af
	include(__DIR__ . '/std_func.php');
	$txt = findtekst('8464|Du har logget ud - vinduet lukkes', $sprog_id);
	print tekstboks($txt);
	print "<meta http-equiv=\"refresh\" content=\"4;URL=../includes/luk.php\">";
	exit;
}
if ($row = db_fetch_array(db_select("select * from regnskab where db = '$db'", __FILE__ . " linje " . __LINE__, true))) {
	$db_id = $row['id'];
	$db_skriv_id = $db_id;
	$db_ver = $row['version']; # 20150104
	$regnskab = $row['regnskab'];
	$max_posteringer = $row['posteringer'];
	$regnskab_pakke = (string)($row['pakke'] ?? ''); // package from the self-service signup ('' = account set up by hand)
	$lukket = $row['lukket'];

	if ($lukket != 'on' && !empty($row['lukkes']) && $row['lukkes'] !== '2099-12-31') {
		if (strtotime($row['lukkes']) <= strtotime(date('Y-m-d'))) {
			db_modify("UPDATE regnskab SET lukket='on' WHERE id=" . (int)$row['id'], __FILE__ . " linje " . __LINE__);
			db_modify("DELETE FROM online WHERE db='" . db_escape_string($row['db']) . "'", __FILE__ . " linje " . __LINE__);
			$lukket = 'on';
		}
	}

}

if (isset($db_id) && isset($db) && isset($sqdb) && $db != $sqdb) { #20200928
	$menu=NULL;
	if (!$nextver) { # 20150104
#		if ($version > $db_ver) {
			if ($db_type == 'mysql') {
				if (!mysql_select_db($db))
					die("Unable to connect to MySQL");
			} elseif ($db_type == 'mysqli') { #RG_mysqli
				$connection = db_connect($sqhost, $squser, $sqpass, $db);
				if (!mysqli_select_db($connection, $db))
					die("Unable to connect to MySQLi");
			} else {
					$connection = db_connect($sqhost, $squser, $sqpass, $db, __FILE__ . " linje " . __LINE__);
				if (!$connection)
					die("Unable to connect to PostgreSQL");
			}
#				if (tbl_exists('grupper')) {
				$qtxt = "select box1 from grupper where art='VE'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r['box1'] < $db_ver) {
					$db_ver = $r['box1'];
					include(__DIR__ . '/connect.php');
					include_once(__DIR__ . '/tjek4opdat.php');
					tjek4opdat_skriv_version($db_ver);
#				}
				if ($version > $db_ver && $title != 'Aaben regnskab') {
					tjek4opdat($db_ver, $version);
				}
#			} else {
#				echo "stopper her";
#				exit;
			}
#			}
	}
	if ($db_type == 'mysql') {
		if (!mysql_select_db($db))
			die("Unable to connect to MySQL");
	} elseif ($db_type == 'mysqli') {
		if (!mysqli_select_db($connection, $db))
			die("Unable to connect to MySQL");
	} else {
		$connection = db_connect($sqhost, $squser, $sqpass, $db, __FILE__ . " linje " . __LINE__);
		if (!$connection)
			die("Unable to connect to PostgreSQL");
	}
	if (isset($regnaar) && $regnaar === '') {
		include_once(__DIR__ . '/std_func.php');
		$fallbackYear = newest_active_fiscal_year();
		if ($fallbackYear) {
			$regnaar = (string) $fallbackYear;
			// A file download ($skipPageInit) uses the year for this request only: the next page saves it on the
			// session and the user, as it would have without the download
			if (empty($skipPageInit)) {
				$qtxt = "update online set regnskabsaar = '$fallbackYear' where session_id = '" . db_escape_string($s_id) . "'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__, true);
				if (!$revisor) {
					$qtxt = "update brugere set regnskabsaar = '$fallbackYear' where brugernavn = '$brugernavn' and regnskabsaar is null";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
				error_log("online.php: empty regnskabsaar for user '$brugernavn' in $db, set to newest open fiscal year $fallbackYear");
			}
		}
	}
	if ($db_ver > '3.7.4') {
		$qtxt = "select var_value from settings where var_name = 'baseCurrency'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$baseCurrency = $r['var_value'];
		} else $baseCurrency = 'DKK';
	} else $baseCurrency = 'DKK';
	if (!$revisor) {
		if ($lukket) {
			// Some pages include online.php before std_func.php, so findtekst() may not be loaded yet.
			include_once(__DIR__ . '/std_func.php');
			// During login there is no online row yet (the closing date has just passed), so use the language chosen on the login page.
			$closedLanguageId = (ifset($title) == 'login') ? (int) ifset($_COOKIE, 'languageId', 1) : (int) $sprog_id;
			if ($closedLanguageId < 1 || $closedLanguageId > 3) {
				$closedLanguageId = 1;
			}
			echo findtekst('8434|Regnskabet er lukket', $closedLanguageId);
			print "<meta http-equiv=\"refresh\" content=\"4;URL=../index/index.php\">";
			exit;
		}
		$r = db_fetch_array(db_select("select * from brugere where brugernavn= '$brugernavn'", __FILE__ . " linje " . __LINE__));
		$bruger_id = $r['id'];
		$rettigheder = trim(if_isset($r['rettigheder'], ''));
		$ansat_id = $r['ansat_id'] * 1;
		#		if ($r['language_id']) $languageID=$sprog_id=$r['language_id'];
		if ($ansat_id) { #20120905 
			$r = db_fetch_array(db_select("select * from ansatte where id = '$ansat_id'", __FILE__ . " linje " . __LINE__));
			$ansat_navn = $r['navn'];
			if (isset($r['gruppe'])) {
				$ansat_gruppe = (int) $r['gruppe']; #20120905
				$r = db_fetch_array(db_select("select * from grupper where id = '$ansat_gruppe'", __FILE__ . " linje " . __LINE__));
				$sag_rettigheder = $r['box2'];
			}
		} else {
			$ansat_navn = $brugernavn;
			$sag_rettigheder = NULL;
		}
	} else {
		$bruger_id = -1;
		// Phase 3 (spec decision 2): once enforcement is 'deny', an auditor/master-admin
		// session holds the read-only Revisor role instead of every right.
		include_once(__DIR__ . "/permissions.php");
		if (perm_tables_ready() && perm_enforcement_mode() === 'deny') {
			$rettigheder = perm_legacy_string(perm_levels_from_role(perm_role_id_by_key('revisor')));
		}
	}
	if (!$sprog_id) {
		$sprog_id = 1;
	}

	# SST-967 the module gate. It is computed here, before the user-settings block below, because a session
	# with no brugere row leaves $bruger_id empty and would otherwise skip the gate altogether - the Mit Salg
	# sessions are exactly that shape, and one of them could open any module page, including the stock-move
	# page. Three terms decide it:
	# - an empty rights string is NO rights. It used to switch the whole condition off, because the first
	#   term asked whether the string was truthy, and a user whose string is empty could open every page that
	#   sets $modulnr by typing its address;
	# - a page that belongs to the sag workflow runs on the craft right instead, once it has proven its
	#   request. The page declares $sag_workflow_page, and the proof runs here because this is the first
	#   point where the tenant database is open:
	#     'sag'      - an offer or an order for a case: the case must exist, an order decides its own case,
	#                  and the customer comes from the case, never from the request;
	#     'customer' - a customer's history, reached from a case: the customer must have a case;
	# - lager/labelprint.php is the one module page a Mit Salg session needs. It declares $mysale_label_page,
	#   and the proof is that the account has no brugere row - which is what makes it a shop account rather
	#   than a user - on a session inside a tenant, with the placeholder rights, and not the booking account.
	# SST-967 the case that admitted this page, for the page to check the orders it loads or saves. It stays
	# 0 for every other page and every other user, which is what keeps the finance lane untouched.
	$sag_workflow_case_id = 0;
	$sag_workflow_allowed = false;
	# Whether the module right is what would have to admit this page; the exception may only narrow the page
	# for a user who does not hold it (a user with the Ordre right keeps the page's own behaviour).
	$no_module_right = ($modulnr) && (substr((string)$rettigheder, (int)$modulnr, 1) < '1');
	if (!empty($sag_workflow_page) && substr((string)$sag_rettigheder, 2, 1)) {
		$wf_konto = (int) ($sag_workflow_konto ?? 0);
		if ($sag_workflow_page === 'sag') {
			$wf_sag = (int) ($sag_workflow_sag ?? 0);
			$wf_order = (int) ($sag_workflow_order ?? 0);
			$wf_selectors = array();
			# Every order the request names has to be of that case, not only the one that decided it: the page
			# takes its id from id or ordre_id, on the GET and on the POST, and any of them can reach a write -
			# a valid id= on the address with a different id on the POST body was a way past the case.
			foreach (array(array($_GET, 'id'), array($_POST, 'id'), array($_GET, 'ordre_id'), array($_POST, 'ordre_id')) as $wf_source) {
				if (isset($wf_source[0][$wf_source[1]]) && is_numeric($wf_source[0][$wf_source[1]]) && (int) $wf_source[0][$wf_source[1]] > 0) {
					$wf_selectors[(int) $wf_source[0][$wf_source[1]]] = true;
				}
			}
			# kundeordnr is not an id, so the order it selects is looked up here.
			if (!empty($_GET['kundeordnr'])) {
				$wf_row = db_fetch_array(db_select("select max(id) as id from ordrer where kundeordnr = '" . db_escape_string($_GET['kundeordnr']) . "'", __FILE__ . " linje " . __LINE__));
				if ($wf_row && $wf_row['id']) {
					$wf_selectors[(int) $wf_row['id']] = true;
				}
			}
			$wf_order_konto = 0;
			if ($wf_order) {
				$wf_row = db_fetch_array(db_select("select sag_id, konto_id from ordrer where id = '$wf_order'", __FILE__ . " linje " . __LINE__));
				$wf_order_sag = $wf_row ? (int) $wf_row['sag_id'] : 0;
				$wf_order_konto = $wf_row ? (int) $wf_row['konto_id'] : 0;
				$wf_sag = (!$wf_order_sag || ($wf_sag && $wf_sag !== $wf_order_sag)) ? 0 : $wf_order_sag;
			}
			if ($wf_sag) {
				$wf_row = db_fetch_array(db_select("select konto_id from sager where id = '$wf_sag'", __FILE__ . " linje " . __LINE__));
				$wf_customer = $wf_row ? (int) $wf_row['konto_id'] : 0;
				# Both relationships have to hold: the order is in the case, and it belongs to the case's
				# customer. An order moved to another customer would otherwise borrow the case.
				if ($wf_order && (!$wf_order_konto || $wf_order_konto !== $wf_customer)) {
					$wf_customer = 0;
				}
				foreach (array_keys($wf_selectors) as $wf_selector) {
					if ($wf_selector === $wf_order) {
						continue;
					}
					# The same both relationships as the order that decided the case: in the case, and on the
					# case's customer. A second order of the same case but another customer must not borrow it.
					$wf_row = db_fetch_array(db_select("select sag_id, konto_id from ordrer where id = '$wf_selector'", __FILE__ . " linje " . __LINE__));
					if (!$wf_row || (int) $wf_row['sag_id'] !== $wf_sag || (int) $wf_row['konto_id'] !== $wf_customer) {
						$wf_customer = 0;
						break;
					}
				}
				if ($wf_customer && (!$wf_konto || $wf_konto === $wf_customer)) {
					$sag_workflow_allowed = true;
					if ($no_module_right) {
						$sag_workflow_case_id = $wf_sag;
					}
					# The order belongs to the case's customer, whatever the address tried to pass in. This is
					# pinned only when the exception is what admits the page, so a user with the module right
					# keeps the page's own behaviour. The POST matters as much as the GET - debitor/ordre.php
					# saves with $_POST['konto_id'] - or a craft user could book the order on another customer
					# while the case in the URL keeps the page open.
					# Pin the customer only while the page is about to CREATE an order: once an order id is in the
					# request the order already owns its customer, and setting $_GET['konto_id'] would make
					# debitor/ordre.php take its "skift kontonr" branch and rewrite that order's customer.
					if (substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
						if (!$wf_order) {
							$_GET['konto_id'] = $wf_customer;
						}
						$_POST['konto_id'] = $wf_customer;
					}
				}
			}
		} elseif ($sag_workflow_page === 'customer' && $wf_konto) {
			$wf_row = db_fetch_array(db_select("select id from sager where konto_id = '$wf_konto' limit 1", __FILE__ . " linje " . __LINE__));
			$sag_workflow_allowed = (bool) $wf_row;
			# The pinning and the row check belong to the exception: a user who holds the module right keeps the
			# page's own behaviour, as on the order page.
			if ($sag_workflow_allowed && substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
				# The save path files the note and the contact dates on the customer in $_POST['id'] - not only
				# on $_POST['konto_id'] - and the delete path names the history row by its id, so both have to
				# be the customer this request proved, or the page could write on another customer's history.
				# The row can be named on the GET (the delete link) or on the POST body (the save form), and a
				# value that is not a row of this customer is refused either way.
				foreach (array(array($_GET, 'historik_id'), array($_POST, 'historik_id')) as $wf_source) {
					if (!isset($wf_source[0][$wf_source[1]]) || trim((string) $wf_source[0][$wf_source[1]]) === '') {
						continue;
					}
					$wf_hist_id = (int) $wf_source[0][$wf_source[1]];
					$wf_row = $wf_hist_id > 0 ? db_fetch_array(db_select("select id from historik where id = '$wf_hist_id' and konto_id = '$wf_konto' limit 1", __FILE__ . " linje " . __LINE__)) : false;
					if (!$wf_row) {
						$sag_workflow_allowed = false;
						break;
					}
				}
				if ($sag_workflow_allowed) {
					$_POST['konto_id'] = $wf_konto;
					$_POST['id'] = $wf_konto;
				}
			}
		}
		unset($wf_row, $wf_sag, $wf_order, $wf_order_sag, $wf_order_konto, $wf_customer, $wf_selectors, $wf_source, $wf_selector, $wf_hist_id);
	}
	unset($wf_konto);
	$mysale_label_ok = false;
	if (!empty($mysale_label_page) && (string)$online_rights === '0' && $brugernavn !== 'booking'
			&& isset($db) && $db !== '' && $db !== $sqdb) {
		$mysale_row = db_fetch_array(db_select("select id from brugere where brugernavn = '$brugernavn' limit 1", __FILE__ . " linje " . __LINE__));
		$mysale_label_ok = !$mysale_row;
		unset($mysale_row);
	}
	$no_module_right = ($modulnr) && (substr((string)$rettigheder, (int)$modulnr, 1) < '1');
	if ($no_module_right && !$sag_workflow_allowed && !$mysale_label_ok) { #20190529
		# #1033's shared refusal: HTTP 403, the audit entry, JSON to scripts and one text for both gates. The
		# exceptions above are what keeps an admitted case or Mit Salg page out of it.
		include_once(__DIR__ . '/std_func.php');
		include_once(__DIR__ . '/permissions.php');
		perm_refuse('modulnr ' . (int) $modulnr, isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
	}
	// $modulnr 0 means "no module check", so a page cannot name the Kontoplan right (position 0) with it. The chart-of-accounts
	// pages (systemdata/kontoplan.php, kontokort.php, stdktoplan.php) declare that right's key instead, and are checked on position 0,
	// also for a user without a rights string (NULL, '' or '0'; a Sager employee's login has none), who holds no right.
	if (!$modulnr && isset($permission_key) && $permission_key === 'system.kontoplan' && substr((string)$rettigheder, 0, 1) < '1') {
		include_once(__DIR__ . '/std_func.php');
		include_once(__DIR__ . '/permissions.php');
		perm_refuse('modulnr 0', isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
	}
	// SD-706: a file download ($skipPageInit) is no page: no USET row, colours or navigation entry
	if (!strpos($css, 'mysale') && $bruger_id && empty($skipPageInit)) {
		$jsvars = "statusbar=0,menubar=0,titlebar=0,toolbar=0,scrollbars=1,resizable=1,dependent=1";
		$qtxt = "select box1,box2,box3,box4,box5 from grupper where art = 'USET' and kodenr = '$bruger_id'";
		if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			#			$r = db_fetch_array(db_select("select max(id) as id from grupper",__FILE__ . " linje " . __LINE__)); 20140117 
#			$g_id=$r['id']+1;
			db_modify("insert into grupper(beskrivelse,art,kodenr,box1,box2,box3,box4,box5) values ('Usersettings','USET','$bruger_id','$jsvars','','S','#eeeef0','')" . (in_array($db_type, array('mysql', 'mysqli')) ? '' : ' ON CONFLICT DO NOTHING'), __FILE__ . " linje " . __LINE__);
		} else {
			$jsvars = $r['box1'];
			$popup = $r['box2'];
			$menu = $r['box3'];
			$bgcolor = $r['box4'];
			$bgnuance1 = $r['box5']; #20210928
			if (strpos($jsvars, "reziseable")) { #tilfoejet 20090730 grundet stavefejl i reziseable
				$jsvars = str_replace("reziseable", "resizable", $jsvars);
				db_modify("update grupper set box1='$jsvars' where  art = 'USET' and kodenr = '$bruger_id'", __FILE__ . " linje " . __LINE__);
			}
		}
		// 20260904 Sawaneh WP-1.3: skip recording only when THIS request is a popup window
		// (popup=1 on the URL), not when the user merely prefers popups — the preference
		// made the nav stack permanently empty for those users, and genuine popups
		// opened by others polluted the opener's stack.
		# SST-967 a page this user may not see never reaches this point: the gate above has already
		# refused it, so the stack only has to skip this request when it is a popup window.
		nav_push(null, !empty($_GET['popup']) || !empty($_POST['popup']));
		if ($db_ver > '3.7.4') {
			// The personal colour choice is gone: everyone gets the standard colours (stored rows are left alone).
			$buttonColor = '#114691'; // Default button color
			$buttonTxtColor = '#ffffff'; // Default button text color
			// The user's text size (Normal / Større, front-page addendum 3 §3.3): <html data-size> on the shell, settings and dashboard.
			$qtxt = "select var_value from settings where var_name = 'text_size' and var_grp = 'ui' and user_id = '$bruger_id'";
			if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				if (trim((string) $r['var_value']) === 'large') $uiSize = 'large';
			}
		}
		$textcolor = "#000077";
		$textcolor2 = "#009900";
		$textcolor3 = "#6666aa"; # Svagere tekst til det som er mindre vigtigt
		if (!isset($bgcolor) || $bgcolor === '') $bgcolor = "#eeeef0"; #alm baggrund
		if (!isset($bgcolor2)) $bgcolor2 = "#BEBCCE"; #top & bundlinjer
		if (!isset($bgcolor3)) $bgcolor3 = "#cccccc";
		if (!isset($bgcolor4)) $bgcolor4 = "#d0d0f0";
		if (!isset($bgcolor5)) {
			$bgcolor5 = NULL;
			for ($x = 1; $x <= 5; $x = $x + 2) {
				$a = hexdec(substr($bgcolor, $x, 2));
				if ($a <= "224")
					$a += 32;
				else
					$a -= 32;
				$bgcolor5 .= dechex($a);
			}
			# $bgcolor5="#e0e0f0";
		}
		if (!isset($bgnuance1)) $bgnuance1 = "+01+01-55"; # Aendring af nuancen til gult ved skiftende linjer
	}
	if ($menu == 'T') {
		$header = 'nix';
		$bg = 'nix';
		$css = NULL;
	}
	// 20260916 Phase 3 gate (spec R4). Pages declare $permission_key ('any' = every logged-in
	// user), optionally $permission_level = 'write' and $permission_post_read = true (POST is a
	// filter, not a write). Undeclared pages fall back to $modulnr. Until the company switches
	// enforcement to 'deny', this only records what would have been refused in audit_log.
	// The helpers (perm_require_post_csrf, audit_log) are available on every page; the gate itself runs as before.
	// SST-967 only a request the exception actually admitted reaches the role model as 'any' - the key for every
	// logged-in user - because the exception replaces the module right, not the login or the role. A user who
	// holds the module right keeps the key its page declared, so #1033's gate decides that request as on master,
	// even when the page proved a case. $no_module_right is what makes the exception the reason the page opened.
	$sst967_admitted = ($no_module_right && $sag_workflow_allowed) || $mysale_label_ok;
	include_once(__DIR__ . "/permissions.php");
	// MB-178 A page whose GET link writes only when stored data differs sets $permission_level_check to a Closure that
	// returns true for a write. It runs here, with the company database open and before any output, so a refusal is a
	// clean HTTP 403. Only a Closure counts, never a function name, which a request could not supply anyway.
	if (isset($permission_level_check) && $permission_level_check instanceof Closure && $permission_level_check()) {
		$permission_level = 'write';
	}
	if (!$webservice && !$nextver) {
		perm_enforce_request(
			$sst967_admitted ? 'any' : (isset($permission_key) ? (string) $permission_key : null),
			isset($permission_level) ? (string) $permission_level : 'read',
			!empty($permission_post_read),
			($modulnr !== NULL && $modulnr !== '') ? (int) $modulnr : null
		);
	}
	// SST-1005: postings that reached an earlier fiscal year are carried into the later years' opening balances
	// once a session in a later year opens a page that both permission gates above allow. Normally one indexed query; see includes/updateFollowingOpeningBalances.php.
	if ($db_ver > '3.7.4' && $regnaar && !$webservice && !$nextver && !(isset($css) && strpos($css, 'mysale') !== false) && empty($skipPageInit)) {
		include_once(__DIR__ . '/updateFollowingOpeningBalances.php');
		refreshFollowingOpeningBalances($regnaar);
	}
}

$javaPath = "../javascript";
if (!file_exists($javaPath)) {
	if (file_exists("../../javascript")) $javaPath = "../../javascript";
	elseif (file_exists("../../../javascript")) $javaPath = "../../../javascript";
}
$cssPath = "../css";
if (!file_exists($cssPath)) {
	if (file_exists("../../css")) $cssPath = "../../css";
	elseif (file_exists("../../../css")) $cssPath = "../../../css";
}
////<!-- PRINT "<!DOCTYPE html>\n -->
if ($header != 'nix') {
	if ($db_encode == "UTF8") $charset = "UTF-8";
	else $charset = "ISO-8859-1";
	// The new layout's fonts, text size and light tokens: only the shell, the dashboard, the settings pages
	// (systemdata, except the chart of accounts, which keeps master's look) and the CRM. Every other page gets a plain <html>.
	$uiChromePage = isset($_SERVER['SCRIPT_NAME']) && preg_match('#/(index/(main|dashboard)|systemdata/(?!(kontoplan|kontokort)\.php$)[A-Za-z0-9_]+|debitor/crm)\.php$#', (string) $_SERVER['SCRIPT_NAME']);
	print "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\">\n
	
	" . ($uiChromePage ? "<html data-theme=\"$uiTheme\"" . ($uiSize === 'large' ? " data-size=\"large\"" : '') . ">" : "<html>") . "\n
	<head><title>$title</title>" . (($uiChromePage && $uiSize === 'large') ? "<script>document.documentElement.setAttribute('data-size','large')</script>" : '') . "<meta http-equiv=\"content-type\" content=\"text/html; charset=$charset;\">\n
	<meta http-equiv=\"content-language\" content=\"da\">\n
	<meta name=\"google\" content=\"notranslate\">\n";
	// print '<!DOCTYPE html>';
	// print '<html>';
	// print '<head>';
	// print '<title>$title</title>';
	// print '<meta charset="$charset">';
	// print '<meta http-equiv="content-language" content="da">';
	// print '<meta name="google" content="notranslate">';
	if ($meta_returside)
		print "$meta_returside"; #20140502
	// Before the stylesheets and other scripts, so scanner keystrokes that arrive while the page loads are kept (SST-812).
	if ($title == 'POS Ordre') print "<script type=\"text/javascript\">" . file_get_contents(__DIR__ . '/../javascript/posScanBuffer.js') . "</script>\n";
	if ($uiChromePage) print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$cssPath/saldi-fonts.css?v=2\">\n"; // 20261009 Sawaneh fonts + text size (shell/settings/dashboard only)
	if ($css) print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$css\">\n";
	else      print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$cssPath/saldimenu.css\"/>\n";
	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$cssPath/saft.css\"/>\n";
	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$cssPath/prism.css\"/>\n";
	print "<link rel=\"stylesheet\" href=\"$cssPath/flatpickr.min.css\">\n"; #20231107
	if (substr($title, 0, 3) == 'POS') { # 21071009
		($title == 'POS_ordre' && isset($_COOKIE['saldi_pfs'])) ? $pfs = $_COOKIE['saldi_pfs'] : $pfs = 10;
		print "<style> body {font-family: Arial, Helvetica, sans-serif;font-size: " . $pfs . "pt;} </style>";
		print "<style> table {font-family: Arial, Helvetica, sans-serif;font-size: " . $pfs . "pt;} </style>";
	}
	print "<script type=\"text/javascript\" src=\"$javaPath/jquery-1.8.0.min.js\"></script>\n"; #20140502
	print "<script type=\"text/javascript\" src=\"$javaPath/jquery.autosize.js\"></script>\n"; #20140502
	print "<script LANGUAGE=\"JavaScript\" src=\"$javaPath/overlib.js\"></script>\n";
	print "<script language=\"javascript\" type=\"text/javascript\" src=\"$javaPath/confirmclose.js\"></script>\n"; #20140502
	// Saldi's message box instead of the browser's alert()/confirm() (owner, 14 Nov 2026). Not on the POS pages: a scanner keeps typing while a box is open.
	if (substr((string) $title, 0, 3) != 'POS') {
		include_once(__DIR__ . '/dialogHead.php');
		print saldi_dialog_head($javaPath, $javaPath . '/../index/dialogPref.php');
	}
	print "<script src=\"$javaPath/flatpickr.js\"></script>\n"; #20231107
	/* print "<script src=\"https://npmcdn.com/flatpickr/dist/flatpickr.min.js\"></script>\n"; #20231107
	print "<script src=\"https://npmcdn.com/flatpickr/dist/l10n/da.js\"></script>\n"; #20231107 */
	#	print "<script src=\"../javascript/sweetalert.min.js\"></script>";
#	print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/sweetalert.css\">";

	#print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/main.css\"/>\n";
	print "
	<script type=\"text/javascript\">
	
	var linje_id=0;
	var vare_id=0;
	var antal=0;
	function serienummer(linje_id,antal){
		window.open(\"serienummer.php?linje_id=\"+ linje_id,\"\",\"left=10,top=10,width=400,height=400,scrollbars=yes,resizable=yes,menubar=no,location=no\")
	}
	function batch(linje_id,antal){
		window.open(\"batch.php?linje_id=\"+ linje_id,\"\",\"left=10,top=10,width=400,height=400,scrollbars=yes,resizable=yes,menubar=no,location=no\")
	}
	function stykliste(vare_id){
		window.open(\"../lager/fuld_stykliste.php?id=\"+ vare_id,\"\",\"left=10,top=10,width=400,height=400,scrollbars=yes,resizable=yes,menubar=no,location=no\")
	}
	
	</script>";
	#20140502 -->
	?> 
	<script type="text/javascript">
		// jQuery funktion til autosize på textarea 
		$(document).ready(function(){
			if(typeof $('.autosize') !== 'undefined' && typeof $('.autosize').autosize !== 'undefined') $('.autosize').autosize()
		});
		// jQuery funktion til ordrelinjer i ordre.php. Ved tryk på enter submitter formen og ved shift+enter laver den ny linje i textarea
		$(function() {
			$('textarea.comment').keyup(function(e) {
				if (e.which == 13 && ! e.shiftKey) {
					$("#submit").click()
				}
			})
		})

	</script>
	<?php
	# <-- 20140502
	// 20261006 Sawaneh Breadcrumb on every page (topbar addendum 2026-10-05 §3-4, Adam 2026-10-06): from the central page map.
	include_once(__DIR__ . "/stdFunc/findTxt.php");
	include_once(__DIR__ . "/stdFunc/pageChrome.php");
	print page_auto_breadcrumb(isset($title) ? (string) $title : '', isset($sprog_id) ? (int) $sprog_id : 1, $charset) . "\n";
	print "</head>\n";
}
/*
// get backtrace file to ignore popup notification on pos
	$qtxt="SELECT column_name FROM information_schema.columns WHERE table_name='notifications'";
	if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		$qtxt = "CREATE TABLE notifications (id SERIAL PRIMARY KEY, msg varchar(255), read_status int)";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	$backtrace = debug_backtrace();
	$lastCall = end($backtrace);

	if($lastCall["file"] != "pos_ordre.php"){
		// get notifications for the user
		$query = db_select("SELECT * FROM notifications WHERE read_status = 0", __FILE__ . " linje " . __LINE__);
		while($notification = db_fetch_array($query)) {
			// Send the notification to the user
			?>
			<div class="relative z-10" aria-labelledby="modal-title" role="dialog" aria-modal="true">
				<!--
					Background backdrop, show/hide based on modal state.

					Entering: "ease-out duration-300"
					From: "opacity-0"
					To: "opacity-100"
					Leaving: "ease-in duration-200"
					From: "opacity-100"
					To: "opacity-0"
				-->
				<div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity"></div>

				<div class="fixed inset-0 z-10 w-screen overflow-y-auto">
					<div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
					<!--
						Modal panel, show/hide based on modal state.

						Entering: "ease-out duration-300"
						From: "opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
						To: "opacity-100 translate-y-0 sm:scale-100"
						Leaving: "ease-in duration-200"
						From: "opacity-100 translate-y-0 sm:scale-100"
						To: "opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
					-->
					<div class="relative transform overflow-hidden rounded-lg bg-white text-left shadow-xl transition-all sm:my-8 sm:w-full sm:max-w-lg">
						<div class="bg-white px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
						<div class="sm:flex sm:items-start">
							<div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-red-100 sm:mx-0 sm:h-10 sm:w-10">
							<svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
								<path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z" />
							</svg>
							</div>
							<div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left">
							<h3 class="text-base font-semibold leading-6 text-gray-900" id="modal-title">Notifikation</h3>
							<div class="mt-2">
								<p class="text-sm text-gray-500"><?php echo $notification["msg"]; ?></p>
							</div>
							</div>
						</div>
						</div>
						<div class="bg-gray-50 px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
						<button type="button" class="mt-3 inline-flex w-full justify-center rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50 sm:mt-0 sm:w-auto">OK</button>
						</div>
					</div>
					</div>
				</div>
			</div>
			<?php
			// Mark the notification as read
			db_modify("UPDATE notifications SET read_status = 1 WHERE id = $notification[id]", __FILE__ . " linje " . __LINE__);
		}
	}
*/
if ($bg != 'nix') {
	if (empty($bgcolor)) $bgcolor = "#eeeef0";
	print "<body bgcolor=\"$bgcolor\" link=\"#000000\" vlink=\"#000000\" alink=\"#000000\">\n";
}

// Check if this is an API call
$isApiCall = (
    isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false ||
    isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false ||
    strpos($_SERVER['REQUEST_URI'], '/api/') !== false ||
    strpos($_SERVER['REQUEST_URI'], '/restapi/') !== false ||
    isset($_GET['api']) ||
    isset($_POST['api'])
);
// 20261104 CL/ASR A fatal PHP error on an HTML page shows the error box (includes/errorReport.php), and so does a box an earlier page moved past; API, JSON and webservice requests are left alone.
if (!$isApiCall && !$webservice && PHP_SAPI !== 'cli') {
	include_once(__DIR__ . '/errorReport.php');
	saldi_error_page_start();
}

$pathParts = explode('/', trim($path, '/'));
$firstFolder = '';
if (isset($pathParts[0])) {
    $firstFolder = $pathParts[1];
}
/* if($bruger_id == -1){
	print_r($pathParts);
	exit;
} */
// Wrap the style output in the API check.
// Also skip when the current request is for a scaffolding-context page, so scaffolding button
// classes (.green/.blue/.gray/.white) are not overridden by the finance color.
$inScaffoldingContext = !empty($_GET['sag_id']) || !empty($_POST['sag_id']);
if (
	!$inScaffoldingContext
	&& strpos($path, 'debitor/ordre.php') !== false
	&& (isset($_GET['id']) || isset($_POST['id']) || isset($_GET['tjek']))
) {
	$orderContextId = null;
	if (!empty($_GET['id']) && is_numeric($_GET['id'])) $orderContextId = (int) $_GET['id'];
	elseif (!empty($_POST['id']) && is_numeric($_POST['id'])) $orderContextId = (int) $_POST['id'];
	elseif (!empty($_GET['tjek']) && is_numeric($_GET['tjek'])) $orderContextId = (int) $_GET['tjek'];
	if ($orderContextId) {
		$r_sag = db_fetch_array(db_select("select sag_id from ordrer where id='$orderContextId'", __FILE__ . " linje " . __LINE__));
		if ($r_sag && !empty($r_sag['sag_id']) && (int)$r_sag['sag_id'] > 0) {
			$inScaffoldingContext = true;
			$_GET['sag_id'] = (int)$r_sag['sag_id'];
		}
	}
}
if (!$isApiCall && substr($title, 0, 3) != 'POS' && $title != 'Bordplan' && $firstFolder != "sager" && strpos($path, 'pos_ordre.php') === false && !$inScaffoldingContext) {
?>
<style>
	/* type submit and type button */
	input[type="submit"],
	input[type="button"],
	button[type="submit"],
	.menu_button {
		background: <?php echo $buttonColor; ?> !important;
		background-color: <?php echo $buttonColor; ?> !important;
		color: <?php echo $buttonTxtColor; ?> !important;
		border: 1px solid <?php echo $buttonColor; ?> !important;
		cursor: pointer;
	}
</style>
<?php
}
