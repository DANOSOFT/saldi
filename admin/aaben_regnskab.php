<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- admin/aaben_regnskab.php --- ver 5.1.1 --- 2026-12-11 ---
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
// 2015.01.04 Initerer variablen $nextver så den bypasser versionskontrol i online.php
// 2018.11.07 Rettet stavefejl i variablen $regnskabsaar linje 63
// 2020.03.08 PHR A lot of changes regarding MySQLi and handling missing or empty databases.
// 2020.02.22 PHR Added call to locator and added global_id;
// 2020.03.11 PHR Added call to betweenUpdates and added global_id to table regnskab if not exist;
// 2023.11.03 PHR Added call to online.php after tjek4opdat
// 2025.05.14 LOE Added check for empty database and added error message if database is empty
// 2025.05.14 LOE Added check for global_id in table regnskab and added error message if not exist as the former failed for mysql insert
// 20261008 CDX/PHR Route locator requests to the PostgreSQL service on ssl3.
// 20260930 SS Roles stage 2 (§7.1): opening a company from the admin panel is written to its audit log (session.revisor_open).
// 20260930 SS Declared permission key 'any' (the page checks the master database itself); unguarded pages are refused in Deny mode.
// 20261012 CL/ASR Access check, same rule as the account list (see below).
// 20261012 CL/ASR Accountant panel: users who belong to a bookkeeper/auditor/group are checked through the partner layer (partner_can + the employee right "work").
//                 A read-only link does not open the ledger (Saldi has no read-only rights level, '2' passes the module check); it is shown in the panel only.
//                 ?goto= opens the ledger at the journal or the document pool instead of the menu.
// 20261109 CL/ASR The global_id column check looks only in the current schema (DATABASE() on MySQL/MariaDB, current_schema() on PostgreSQL) (review #785).
//                 A user whose access list holds '*' (all accounts) may open any numeric account id again, as on master (review #785).
//                 Partner users are checked through the partner layer only when the accountant panel is ready (partner_panel_ready()); until then, and on MySQL/MariaDB, they keep the account list's own rule, as vis_regnskaber.php then shows them that list (review #960).
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261205 ASR Only a plain numeric db_id is accepted, so the partner check, which compares the id as an integer, and the queries below see the same account (review #960).
//              An array in ?goto[]= no longer throws a TypeError.
// 20261205 ASR A closed account is not opened through the accountant panel (CodeRabbit on #960).
// 20261211 CDX/NTR Resolve the accountant panel includes relative to this file.
// 20261211 CDX/NTR Allow signed account row IDs, including the negative IDs reserved for test accounts.

@session_start();
$s_id=session_id();

$css="../css/standard.css";
$title="Aaben regnskab";
$nextver= $globalId = NULL;
$permission_key = 'any'; // gated below: master database only
		
include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/version.php");
include("../includes/tjek4opdat.php");

if ($db != $sqdb) {
	print "<BODY onLoad=\"javascript:alert('Hmm du har vist ikke noget at g&oslash;re her! Dit IP nummer, brugernavn og regnskab er registreret!')\">";
	print "<meta http-equiv=\"refresh\" content=\"1;URL=../index/logud.php\">";
	exit;
}

$requestedId = ifset($_GET, 'db_id', '');
$tmp_db_id = '';
if (is_string($requestedId) && preg_match('/\A(-?)0*([0-9]+)\z/', $requestedId, $idParts)) {
	$validatedId = filter_var(
		$idParts[1] . $idParts[2],
		FILTER_VALIDATE_INT,
		array('options' => array('min_range' => -2147483648, 'max_range' => 2147483647))
	);
	if ($validatedId !== false) {
		$tmp_db_id = (string)$validatedId;
	}
}

// 20261012 CL/ASR Access check (none existed): the same rule as the account list in vis_regnskaber.php – the admin flag
//                  or the account in the user's access list – so everything the list shows can still be opened, and
//                  nothing else can be opened by typing an id in the address.
$r = db_fetch_array(db_select("select rettigheder from brugere where brugernavn = '".db_escape_string($brugernavn)."'", __FILE__ . " linje " . __LINE__));
list($admin, , , $tmp) = array_pad(explode(",", (string)($r ? $r['rettigheder'] : ''), 4), 4, '');
include(__DIR__ . '/../includes/partnerScope.php');
partner_tables_ensure();
$vr_pu = partner_current_user();
$vr_readonly = false;
include_once(__DIR__ . "/../includes/structure/partnerPanelSchema.php"); # partner_panel_ready() (20261109 CL/ASR)
$adgang_til = explode(",", $tmp);
// 20261111 CL/ASR '*' in the list means every account (help text 334 in the user dialog, partner_ledgers()); such a user may
//                  open any account by its numeric id, as before this check existed, but nothing that is not a plain id.
$alle_regnskaber = $tmp_db_id !== '' && in_array('*', array_map('trim', $adgang_til), true);
if ($vr_pu['partner'] && partner_panel_ready()) {
	$vr_ok = partner_can($tmp_db_id, 'open') && partner_user_can('work');
	if ($vr_ok) {
		$vr_lk = partner_link($tmp_db_id);
		$vr_readonly = ($vr_lk && $vr_lk['access'] == 'readonly');
		if ($vr_readonly) {
			$vr_ok = false;
		}
	}
} else {
	$vr_ok = ($admin || $alle_regnskaber || in_array($tmp_db_id, $adgang_til));
}

// 20261205 ASR A closed account is not opened through the panel (CodeRabbit on #960).
if (
	$vr_ok
	&& $vr_pu['partner']
	&& partner_panel_ready()
	&& ($vr_lu = db_fetch_array(db_select(
		"select lukket from regnskab where id = '".(int)$tmp_db_id."'",
		__FILE__ . " linje " . __LINE__
	)))
	&& $vr_lu['lukket'] == 'on'
) {
	$vr_ok = false;
}
if (!$vr_ok || $tmp_db_id === '') {
	print "<center><br><br>".findtekst('1905|Hmm du har vist ikke noget at gøre her! Dit IP nummer, brugernavn og regnskab er registreret!', $sprog_id)."<br><br>";
	print "<a href='vis_regnskaber.php'>".findtekst('2692|Tilbage til oversigt', $sprog_id)."</a></center>";
	exit;
}

$qtxt="select db from regnskab where id = '$tmp_db_id'";
$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
$tmp_db=$r['db'];
if (!db_exists($tmp_db)) {
	print "<center><br><br>";
	print "<center>".findtekst('2690|Regnskab med ID', $sprog_id).": $tmp_db_id ".findtekst('1594|eksisterer ikke', $sprog_id)."<br><br>";
	print "<a href='vis_regnskaber.php'>".findtekst('2692|Tilbage til oversigt', $sprog_id)."</a><br><br>";
	print "<a href='restore.php?db=$tmp_db'>".findtekst('1247|Indlæs sikkerhedskopi', $sprog_id)."</a><br><br>";
	exit;
} else {
	$qtxt="select regnskabsaar from revisor where db_id = '$tmp_db_id' and brugernavn= '$brugernavn'";
	if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		$regnskabsaar=$r['regnskabsaar'];	
	} else {
		$regnskabsaar='0';
		$qtxt="insert into revisor (db_id, brugernavn, regnskabsaar) values ('$tmp_db_id', '$brugernavn', '$regnskabsaar')";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	$db=$tmp_db;
	$db_id=$tmp_db_id;	
}
$connection=db_connect($sqhost,$squser,$sqpass,$tmp_db);
if (!tbl_exists('grupper')) {
	print "<center><br><br>";
	print "<center>Regnskab med ID $tmp_db_id mangler indhold<br><br>";
	print "<a href='vis_regnskaber.php'>Tilbage til oversigt</a><br><br>";
	print "<a href='restore.php?db=$tmp_db'>Indlæs sikkerhedskopi</a><br><br>";
	exit;
}
include("../includes/connect.php");

// Checking if the column exists in the table
if ($db_type == 'mysql' || $db_type == 'mysqli') {
    $qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='regnskab' AND column_name='global_id' AND table_schema = DATABASE()";
} else {
    $qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='regnskab' AND column_name='global_id' AND table_schema = current_schema()";
}

if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
    
    if ($db_type == 'mysql' || $db_type == 'mysqli') {
        db_modify("ALTER TABLE regnskab ADD COLUMN global_id INT DEFAULT 0", __FILE__ . " linje " . __LINE__);
    } else {
        
        db_modify("ALTER TABLE regnskab ADD COLUMN global_id INTEGER DEFAULT 0", __FILE__ . " linje " . __LINE__);
    }
}

$qtxt = "SELECT id, regnskab, global_id FROM regnskab WHERE id = '$tmp_db_id'";
$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

if (if_isset($r, NULL, 'id') && ($_SERVER['SERVER_NAME'] != 'ssl12.saldi.dk')) {
	$dbLocation="://".$_SERVER['SERVER_NAME'].$_SERVER['PHP_SELF'];
	$dbLocation=str_replace("/admin/aaben_regnskab.php","",$dbLocation);
	if ($_SERVER['HTTPS']) $dbLocation="s".$dbLocation;
	$dbLocation="http".$dbLocation;
	$dbAlias=urlencode($r['regnskab']);
	$url = "https://ssl3.saldi.dk/locator/locator.php?action=getDBlocation&dbAlias=$dbAlias&globalId=$r[global_id]";
	$url.= "&dbName=$tmp_db&dbLocation=$dbLocation";
	$result = file_get_contents($url);
	$a = explode(',',json_decode($result, true));
	if ($a[0] && !$globalId) {
		include("../includes/connect.php");
		if ($a[0] && !$r['global_id']) $qtxt = "update regnskab set global_id = '$a[0]' where id = '$db_id'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		include("../includes/online.php"); 
	}
}

$qtxt = "update online set db='$tmp_db', brugernavn='$brugernavn', regnskabsaar='$regnskabsaar', revisor='1',"; 
$qtxt.= "rettigheder='111111111111111111111' where session_id='$s_id'";
db_modify($qtxt,__FILE__ . " linje " . __LINE__);
include("../includes/online.php");
if (!$regnskabsaar) {
	$qtxt="select MAX(kodenr) as regnskabsaar from grupper where art = 'RA'";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$regnskabsaar=$r['regnskabsaar']*1;
	include("../includes/connect.php");
	db_modify("update online set regnskabsaar='$regnskabsaar' where session_id='$s_id'",__FILE__ . " linje " . __LINE__);
	include("../includes/online.php");
}

$qtxt="select box1 from grupper where art = 'VE'";
$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
$dbver=$r['box1'];
$tmp = str_replace(".",";",$dbver);		
list($a, $b, $c)=explode(";", trim($tmp));
if ($dbver<$version) {
	tjek4opdat($dbver,$version);
	include("../includes/online.php");
}
if (file_exists("../includes/betweenUpdates.php")) {
	include("../includes/betweenUpdates.php");
}
include_once("../includes/permissions.php");
if (function_exists('audit_log')) {
	audit_log('session.revisor_open', 'db_id ' . (int) $tmp_db_id . ', ' . $brugernavn, 'session', (string) (int) $tmp_db_id, 'admin');
}
$vr_goto = array('kassekladde' => '../finans/kassekladde.php', 'pulje' => '../finans/pulje_review.php'); # deep links from the accountant panel
$vr_g = is_string($_GET['goto'] ?? null) ? $_GET['goto'] : '';
print "<meta http-equiv=\"refresh\" content=\"1;URL=".($vr_goto[$vr_g] ?? '../index/menu.php')."\">";

?>
</tbody></table>
</body></html>
