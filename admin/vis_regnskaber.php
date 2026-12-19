<?php
// --- admin/vis_regnskaber.php --- ver 5.1.1 --- 2026.12.18 ---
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
// 20210328 PHR Some cleanup.
// 20210916 LOE Translated some texts
// 20250201 Add hostname to psql
// 20250503 LOE Updated with improved if_isset func.
// 20260507 CL/PHR Blå topline med hvid tekst. Admin Panel link styres af settings.showAdminPanel. Fjernet apostroffer fra Vis/Skjul Luk.
// 20260521 PHR Added email.
// 20260717 CL/NTR Warning (accept to continue) before opening a regnskab, only on master at
//                  ssl3.saldi.dk. Click fetches details from master_warning_info.php and shows
//                  db name, db version, master version and why opening live from master is risky.
// 20260728 NTR Fixed lukket, booking and email being shuffled/missing.
// 20260728 CL/NTR Changed how show/hide closed button is rendered, both so all params are preserved, but also so we don't have duplicate markup. Also made it a http_build_query so that it's easier to read.
//                 Both the mobile and computer version.
// 20260928 CL/NTR regnskab has no booking column, so the Booking column warned on every row and
//                  sorting by it was a fatal error. It now comes from license_features (feature_key
//                  'booking', see license_manager.php) via a left join, and the sort/sort2 params are
//                  whitelisted before they reach ORDER BY.
// 20261008 CL/ASR New page layout aligned with the settings/front-page redesign (one card, search, status as dot + text, edit mode with save bar, dialogs instead of confirm()).
//                 Same features and same GET/POST parameters as before: sort/sort2/desc, showClosed, rediger, beregn, submit.
//                 The dead $menu=='S' branch and the hard-coded blue topline are gone; buttons use the user's buttonColor.
//                 Output is now escaped.
//                 Recalculation no longer echoes its SQL; it reports a summary instead.
//                 Edit mode, saving and recalculation are admin-only (users with adgang_til get the read-only list).
//                 New texts go through vr_t() (da/en) instead of findtekst('plain text'), which is uncached.
// 20261020 CL/ASR Review fixes: LATIN9-safe JSON for the page script, the hidden save bar is inert, the table scrolls sideways on narrow windows, saving keeps sort and Vis lukkede, sort links and Vis lukkede ask before dropping unsaved changes, tall dialogs scroll.
// 20261023 CL/ASR Ret/Lås, Vis lukkede and Genberegn keep the sort direction the page was opened with (they carried the toggled value and flipped the order when sorted on one column); rows lose the pointer cursor in edit mode.
// 20261029 CL/ASR "Sidst aktiv" rounds the day count (DST), the recalculation dialog says it covers every account in the list (search does not narrow it), the save bar wraps on phone widths, recalculation reconnects to master after creating a missing database, unsaved edits are guarded on every way off the page, and a late master warning response for an earlier click is ignored.
// 20261109 CL/ASR History lines put in date order, one sentence per continuation line; no code change.
// 20261109 CL/ASR Partner users are sent to the accountant panel only when it is ready (partner_panel_ready(): PostgreSQL master, both panels' tables created); otherwise they keep this page (review #960).
// 20261111 CL/ASR Review fixes: the empty-cell dashes are HTML entities and the master warning dialog is converted to the page charset, so LATIN9 installs show them correctly.
//                 An open dialog keeps the keyboard (Tab cycles inside it, the page shortcuts wait) and gives focus back to the button or link that opened it.
//                 The empty message stays visible while searching a list that has no rows.
//                 A Ctrl/Cmd/Shift-click on Lås, a sort link or Vis lukkede opens another tab without asking, so the unsaved-changes guard stays on in this one.
// 20261113 CDX/NTR Format last activity safely in normal and edit views when registry rows contain date strings.
// 20261113 CL/ASR Same fix for the new layout: vr_ts() turns regnskab.sidst into Unix seconds (legacy rows hold a calendar date) before vr_rel() and the date tooltip use it.
// 20261113 CL/ASR Ids, the posting limit, hints and closed rows use --text-2 instead of --text-3, so they are readable in the light theme.
//                 The off switch and the closed-status dot use --text-3 instead of --text-4. The design-system token values are unchanged.
// 20261117 CDX/NTR Show the Admin Panel link only to master users with admin rights.
// 20261211 CDX/NTR Resolve the accountant panel includes relative to this file.
// 20261217 CL/MMR SST-1058 Saving and Genberegn only run on a POST that carries the session's csrf_token (perm_require_post_csrf()) from an admin.
//                 Genberegn is a form in its dialog instead of a beregn=1 link; afterwards the page redirects to the list (Post/Redirect/Get), so reloading does not run it again.
//                 The update that turned lukket NULL into '' on every page load is gone; the list reads NULL as open instead.
//                 In the two edited blocks, if_isset() lookups are now ifset()/if_array() and the reconnects include connect.php relative to this file.
// 20261218 CDX/ASR Booking is inactive in the account list until an administrator explicitly grants it.

/**
 * Injected by ../includes/online.php, included below:
 * @var string $brugernavn_raw
 */

@session_start();
$s_id=session_id();

$css="../css/standard.css";
$title="vis regnskaber";

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
require_once __DIR__ . '/../includes/stdFunc/lastActivityDate.php';
require_once __DIR__ . '/../includes/stdFunc/masterAdminRight.php';
// 20261012 CL/ASR Users who belong to a bookkeeper, auditor or group (partner_users) have their own customer list in the accountant panel; everyone else keeps this page unchanged.
include(__DIR__ . '/../includes/partnerScope.php');
partner_tables_ensure();
include_once(__DIR__ . "/../includes/structure/partnerPanelSchema.php"); # partner_panel_ready() (20261109 CL/ASR)
if (partner_current_user()['partner'] && partner_panel_ready()) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=../admin/bogholder_panel.php\">";
	exit;
}
include("../includes/topline_settings.php");

$saldiregnskab = NULL; # Lukkes / Betalt til / Logintekst are kept out of this page (see Admin Panel)
$lukket=array();

$rediger    = if_isset($_GET, NULL, 'rediger');
$showClosed = if_isset($_GET, NULL, 'showClosed');
$sort       = if_isset($_GET, NULL, 'sort');
$sort2      = if_isset($_GET, NULL, 'sort2');
$desc       = if_isset($_GET, NULL, 'desc');

$modulnr    = 102;

if ($db != $sqdb) {
	$alert = findtekst('1905|Hmm du har vist ikke noget at gøre her! Dit IP nummer, brugernavn og regnskab er registreret!', $sprog_id); #20210916
	print "<BODY onLoad=\"javascript:alert('$alert')\">";
	print "<meta http-equiv=\"refresh\" content=\"1;URL=../index/logud.php\">";
	exit;
}

$q = db_select("select * from brugere where brugernavn = '$brugernavn'",__FILE__ . " linje " . __LINE__);
$r = db_fetch_array($q);
list($admin,$oprette,$slette,$tmp)=explode(",",$r['rettigheder'],4);
$adgang_til=explode(",",$tmp);
// Editing (rediger / submit) and recalculation are for administrators only. Users who only have
// adgang_til a few regnskaber get the read-only list.
if (!$admin) $rediger = NULL;

$vr_saved = NULL; # number of regnskaber written by the last POST
$vr_notes = array(); # messages from the recalculation

// 20261217 CL/MMR SST-1058 Saving (submit) and recalculation (beregn) change the registry, so they need a POST with the
//                 session's csrf_token, refused with 403 before anything is written. A GET never starts either of them.
if (empty($_SESSION['csrf_token'])) {
	$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$vr_isPost = (ifset($_SERVER, 'REQUEST_METHOD', '') === 'POST');
$beregn = NULL;
if ($vr_isPost && (isset($_POST['submit']) || isset($_POST['beregn']))) {
	// The master database's pages do not get permissions.php from online.php.
	include_once(__DIR__ . "/../includes/permissions.php");
	perm_require_post_csrf(false);
	if (!isset($_POST['submit']) && $admin) $beregn = 1;
}
// Notes from a recalculation that redirected back to the list (see vr_redirect() below).
if (!$vr_isPost && !empty($_SESSION['vr_recalc_notes'])) {
	$vr_notes = (array) $_SESSION['vr_recalc_notes'];
	unset($_SESSION['vr_recalc_notes']);
}

if ($vr_isPost && isset($_POST['submit']) && $admin) {
	$rediger="on";
	$db_antal = ifset($_POST, 'db_antal');
	$id = ifset($_POST, 'id');
	$gl_brugerantal = ifset($_POST, 'gl_brugerantal');
	$gl_posteringer = ifset($_POST, 'gl_posteringer');
	$brugerantal = ifset($_POST, 'brugerantal');
	$posteringer = ifset($_POST, 'posteringer');
	$gl_lukket = ifset($_POST, 'gl_lukket');
	$lukket = if_array($_POST, 'lukket');
	$gl_lukkes = ifset($_POST, 'gl_lukkes');
	$lukkes = ifset($_POST, 'lukkes');
	$gl_betalt_til = ifset($_POST, 'gl_betalt_til');
	$betalt_til = ifset($_POST, 'betalt_til');
	$gl_logintekst = ifset($_POST, 'gl_logintekst');
	$logintekst = ifset($_POST, 'logintekst');

	$vr_saved = 0;
	for ($x=1;$x<=$db_antal; $x++) {
		if (!isset($id[$x])) continue;
		$brugerantal[$x] = (int) preg_replace('/\D/', '', ifset($brugerantal, $x, 0));
		$posteringer[$x] = (int) preg_replace('/\D/', '', ifset($posteringer, $x, 0));
		$lukket[$x]      = (isset($lukket[$x]) && $lukket[$x]) ? 'on' : '';
		$gl_brugerantal[$x] = (int) ifset($gl_brugerantal, $x, 0);
		$gl_posteringer[$x] = (int) ifset($gl_posteringer, $x, 0);
		$gl_lukket[$x]      = ifset($gl_lukket, $x, '');
		if (!isset($lukkes[$x]) || !$lukkes[$x]) $lukkes[$x]="2099-12-31";
		else $lukkes[$x]=usdate($lukkes[$x]);
		if (!isset($betalt_til[$x]) || !$betalt_til[$x]) $betalt_til[$x]="2099-12-31";
		else $betalt_til[$x]=usdate($betalt_til[$x]);
		if (
			$gl_brugerantal[$x]!=$brugerantal[$x] ||
			$gl_posteringer[$x]!=$posteringer[$x] ||
			$gl_lukket[$x]!=$lukket[$x] ||
			($saldiregnskab && (
				ifset($gl_lukkes, $x, '')!=$lukkes[$x] ||
				ifset($gl_betalt_til, $x, '')!=$betalt_til[$x] ||
				ifset($gl_logintekst, $x, '')!=ifset($logintekst, $x, '')
			))
		){
			$vr_id = (int) $id[$x];
			if ($saldiregnskab) $qtxt="update regnskab set brugerantal='$brugerantal[$x]',posteringer='$posteringer[$x]',lukket='$lukket[$x]',lukkes='$lukkes[$x]',betalt_til='$betalt_til[$x]',logintekst='".db_escape_string($logintekst[$x])."' where id = '$vr_id'";
			else $qtxt="update regnskab set brugerantal='$brugerantal[$x]',posteringer='$posteringer[$x]',lukket='$lukket[$x]' where id = '$vr_id'";
			if ($vr_id) {
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$vr_saved++;
			}
		}
	}
}

$r_ap = db_fetch_array(db_select("select var_value from settings where var_name='useAdminPanel'", __FILE__ . " linje " . __LINE__));
$showAdminPanel = ($r_ap && $r_ap['var_value']) && masterUserHasAdminRights($brugernavn_raw);

// Warn before opening a regnskab, but only on the master install at ssl3.saldi.dk.
// The click is intercepted by vrWarnOpen() (printed below), which fetches the regnskab's
// details on demand from master_warning_info.php, so no per-database work happens on load.
$vr_serverName  = if_isset($_SERVER, '', 'SERVER_NAME');
$vr_pathParts   = explode('/', trim(if_isset($_SERVER, '', 'PHP_SELF'), '/'));
$vr_firstFolder = if_isset($vr_pathParts, '', 0);
$vr_warnOpen    = ($vr_serverName == 'ssl3.saldi.dk' && $vr_firstFolder == 'master');


// ---------- helpers for the view ----------
function vr_cs() { global $db_encode; return ($db_encode == 'UTF8') ? 'UTF-8' : 'ISO-8859-1'; }
function vr_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, vr_cs()); }
function vr_num($n) { return number_format((int)$n, 0, ',', '.'); }
// Texts that have no id in tekster.csv yet. Danish/English by $sprog_id (1 = da, 2 = en, else da), converted
// to the database charset like findtekst() does. Deliberately not findtekst('plain text'): that path does two
// queries and a full read of tekster.csv per call and is never cached. Add ids to tekster.csv when convenient.
function vr_t($da, $en) {
	global $sprog_id, $db_encode;
	$t = ($sprog_id == 2) ? $en : $da;
	return ($db_encode == 'UTF8') ? $t : mb_convert_encoding($t, 'ISO-8859-1', 'UTF-8');
}
function vr_ts($value) { # regnskab.sidst as Unix seconds, 0 when unknown; legacy rows hold a calendar date (see lastActivityDate.php)
	if (lastActivityDate($value) === '-') return 0;
	$value = trim((string) $value);
	return is_numeric($value) ? (int) $value : (int) strtotime($value);
}

function vr_rel($ts) { # relative "sidst aktiv" text; $ts is unix time
	if (!$ts) return '&ndash;';
	$days = (int) round((strtotime(date('Y-m-d')) - strtotime(date('Y-m-d', $ts))) / 86400); # round: a span across the DST change is 23 or 25 hours
	if ($days <= 0) return vr_t('i dag', 'today');
	if ($days == 1) return vr_t('i går', 'yesterday');
	if ($days < 7)   return $days.' '.vr_t('dage siden', 'days ago');
	if ($days < 60)  { $w = (int) round($days/7); return $w.' '.($w==1 ? vr_t('uge siden', 'week ago') : vr_t('uger siden', 'weeks ago')); }
	if ($days < 400) { $mo = (int) round($days/30); return $mo.' '.vr_t('mdr. siden', 'months ago'); }
	$yr = (int) floor($days/365); return $yr.' '.vr_t('år siden', 'years ago');
}

$id=array(); $regnskab=array(); $db_navn=array();

$sortable = ['id', 'regnskab', 'brugerantal', 'posteringer', 'posteret', 'sidst', 'booking', 'lukket', 'lukkes', 'betalt_til', 'logintekst'];
if (!in_array($sort, $sortable, true)) $sort='regnskab';
if (!in_array($sort2, $sortable, true)) $sort2='id';
if ($sort==$sort2) {
	if (!$desc) {
		$order="order by $sort desc";
		$desc='on';
	} else {
		$order="order by $sort";
		$desc='';
	}
} else {
	$order="order by $sort,$sort2";
	$desc='';
}

$x=0;
// The Booking column mirrors license_features (feature_key 'booking', edited in license_manager.php);
// regnskab itself has no booking column. A regnskab without a row counts as disabled, matching
// is_feature_licensed() in includes/license_func.php. The alias makes "order by booking" work.
$qtxt = "SELECT 1 FROM information_schema.tables WHERE table_name = 'license_features'";
if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "select regnskab.*, case when lf.enabled and (lf.expires_at is null or lf.expires_at >= current_date) then 'on' else '' end as booking";
	$qtxt.= " from regnskab left join license_features lf on lf.regnskab_id = regnskab.id and lf.feature_key = 'booking'";
} else {
	$qtxt = "select regnskab.*, '' as booking from regnskab";
}
$qtxt.= " where regnskab.db != '$sqdb'";
if (!$showClosed) $qtxt.= " and coalesce(lukket, '') != 'on'"; # NULL counts as open (SST-1058: no longer rewritten to '' on every page load)
$qtxt.= " $order";
$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
while ($r=db_fetch_array($q)) {
	if ($admin || in_array($r['id'],$adgang_til)) {
		$id[$x]=$r['id'];
		$regnskab[$x]=$r['regnskab'];
		$db_navn[$x]=$r['db'];
		$posteringer[$x]=$r['posteringer']*1;
		$posteret[$x]=$r['posteret']*1;
		$brugerantal[$x]=$r['brugerantal']*1;
		$sidst[$x]=$r['sidst'];
		$email[$x]=$r['email'];
		$booking[$x]=($r['booking'] == 'on') ? 'on' : '';
		$lukket[$x]=($r['lukket'] == 'on') ? 'on' : '';
		$x++;
	}
}
// Counts for the heading, independent of showClosed.
$vr_open = $vr_closed = 0;
$q=db_select("select lukket, id from regnskab where db != '$sqdb'",__FILE__ . " linje " . __LINE__);
while ($r=db_fetch_array($q)) {
	if ($admin || in_array($r['id'],$adgang_til)) {
		if ($r['lukket'] == 'on') $vr_closed++; else $vr_open++;
	}
}

if ($beregn && $admin) {
	$fp=fopen("../temp/$sqdb/tmp.sh","w");
	fwrite($fp,"#!/bin/sh\n");
	fwrite($fp,"export PGPASSWORD='$sqpass'\n");
	fwrite($fp,"psql --host=$sqhost --username=$squser -l > ../temp/dbliste.txt\n");
	fclose($fp);
	system("/bin/sh '../temp/$sqdb/tmp.sh'");
	unlink ("../temp/$sqdb/tmp.sh");
	$dbs=file("../temp/dbliste.txt");
	unlink("../temp/dbliste.txt");
	$dbliste=array();
	$l=0;
	for ($i=0;$i<count($dbs);$i++) {
		if (strpos($dbs[$i],"|") && strpos($dbs[$i],"_")) {
			list($tmp1,$tmp2)=explode("|",$dbs[$i],2);
			if (strpos($tmp1,"_")) {
				$dbliste[$l]=trim($tmp1);
				$l++;
			}
		}
	}
	$y=date("Y")-1;
	$m=date("m");
	$d=date("d");
	$dd=$y."-".$m."-".$d;
	$vr_recalced=0;
	for ($x=0;$x<count($id);$x++) {
		if (in_array($db_navn[$x],$dbliste)) {
			$qtxt = "SELECT datname FROM pg_database WHERE datname = '$db_navn[$x]'";
			if (db_fetch_array($q = db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				db_connect ("$sqhost", "$squser", "$sqpass", "$db_navn[$x]", __FILE__ . " linje " . __LINE__);
				$qtxt="select * from pg_tables where tablename='transaktioner'";
				if (db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
					$r=db_fetch_array(db_select("select count(id) as transantal from transaktioner where logdate >= '$dd'",__FILE__ . " linje " . __LINE__));
					$posteret[$x]=$r['transantal']*1;
					if ($r=db_fetch_array(db_select("select max(logdate) as logdate from transaktioner",__FILE__ . " linje " . __LINE__))) {
						$sidst[$x]=strtotime($r['logdate']);
					}
					if ($r=db_fetch_array(db_select("select * from batch_salg order by id desc limit 1",__FILE__ . " linje " . __LINE__))) {
						if (isset($r['modtime']) &&  $r['modtime']) {
							if (strtotime($r['modtime']) > $sidst[$x]) $sidst[$x]=strtotime($r['modtime']);
						}
					}
				} else $sidst[$x]=NULL;
				include(__DIR__ . "/../includes/connect.php");
			} else {
				$vr_notes[] = vr_t('Opretter database', 'Creating database')." $db_navn[$x]";
				db_create($db_navn[$x]);
				include(__DIR__ . "/../includes/connect.php"); # db_create leaves the connection on the new database
			}
		} else {
			$vr_notes[] = vr_t('Opretter database', 'Creating database')." $db_navn[$x]";
			db_create($db_navn[$x]);
			include(__DIR__ . "/../includes/connect.php");
			$sidst[$x]=NULL;
		}
		if (!$sidst[$x]) $sidst[$x]=0;
		$qtxt = "update regnskab set posteret='".(int)$posteret[$x]."',sidst='".(int)$sidst[$x]."' where id='".(int)$id[$x]."'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		$vr_recalced++;
	}
	array_unshift($vr_notes, vr_t('Posteringer og seneste aktivitet er genberegnet for', 'Entries and latest activity recalculated for')." $vr_recalced ".vr_t('regnskaber', 'accounts'));
	// Post/Redirect/Get: show the list again by GET, so a reload does not repeat the recalculation.
	$_SESSION['vr_recalc_notes'] = $vr_notes;
	vr_redirect(vr_url(['sort'=>ifset($_GET, 'sort'), 'sort2'=>ifset($_GET, 'sort2'), 'desc'=>ifset($_GET, 'desc') ? 'on' : NULL, 'showClosed'=>$showClosed]));
}

function vr_url($params) { # link to this page with the given state
	$params = array_filter($params, fn($v) => isset($v) && $v !== '' && $v !== false);
	return 'vis_regnskaber.php'.($params ? '?'.http_build_query($params) : '');
}
function vr_redirect($url) { # 303 to a GET of this page; the page head is usually printed already, then the browser replaces the entry
	if (!headers_sent()) {
		header('Location: '.$url, true, 303);
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=".vr_h($url)."\">";
		print "<script>window.location.replace(".json_encode($url).");</script>";
	}
	exit;
}
function vr_sort_th($col, $label, $title='', $cls='') {
	global $sort, $sort2, $desc, $rediger, $showClosed;
	$on = ($sort == $col);
	$arrow = $on ? ($desc ? ' <span class="vr-ar" aria-hidden="true">&#9660;</span>' : ' <span class="vr-ar" aria-hidden="true">&#9650;</span>') : '';
	$aria = $on ? ($desc ? 'descending' : 'ascending') : 'none';
	$th = "<th aria-sort=\"$aria\"".($cls ? " class=\"$cls\"" : "").">";
	$href = vr_url(['sort'=>$col, 'sort2'=>$sort, 'desc'=>$desc, 'rediger'=>$rediger, 'showClosed'=>$showClosed]);
	return $th."<a href=\"".vr_h($href)."\"".($title ? " title=\"".vr_h($title)."\"" : "").">".vr_h($label)."$arrow</a></th>";
}

$vr_count = count($id);
$vr_closedLabel = vr_t('Vis lukkede', 'Show closed');
# The sort block above has already toggled $desc (that is what makes a header clicked twice alternate), so the links
# that keep the current view take the direction the page was opened with, as the save form does; otherwise Ret/Lås,
# Vis lukkede and Genberegn would flip the order when the list is sorted on one column.
$vr_desc0 = if_isset($_GET, NULL, 'desc') ? 'on' : NULL;
$vr_toggleClosed = vr_url(['sort'=>$sort, 'sort2'=>$sort2, 'desc'=>$vr_desc0, 'rediger'=>$rediger, 'showClosed'=>$showClosed ? NULL : 'on']);
$vr_toggleEdit   = vr_url(['sort'=>$sort, 'sort2'=>$sort2, 'desc'=>$vr_desc0, 'showClosed'=>$showClosed, 'rediger'=>$rediger ? NULL : 'on']);
$vr_recalcUrl    = vr_url(['sort'=>$sort, 'sort2'=>$sort2, 'desc'=>$vr_desc0, 'showClosed'=>$showClosed]); # the recalculation form posts beregn here
$vr_csrfInput    = "<input type=\"hidden\" name=\"csrf_token\" value=\"".vr_h($_SESSION['csrf_token'])."\">";

print "<link rel=\"stylesheet\" href=\"../css/vis_regnskaber.css?v=20261029\">\n";
print "<div class=\"vr\" style=\"--vr-user:".vr_h($buttonColor).";--vr-user-text:".vr_h($buttonTxtColor).";\">\n";

// ---------- page head ----------
print "<div class=\"vr-head\">\n<div class=\"vr-title\">\n";
print "<a class=\"vr-back\" href=\"../index/admin_menu.php\" accesskey=\"L\">&larr; ".findtekst('30|Tilbage', $sprog_id)."</a>\n";
print "<h1>".vr_t('Regnskaber', 'Accounts')."</h1>\n";
if ($admin) print "<p class=\"vr-lead\">".vr_t('Alle regnskaber på denne installation. Klik på et regnskab for at åbne det, eller tryk Ret for at ændre brugergrænse, posteringsgrænse og lukning.', 'All accounts on this installation. Click an account to open it, or press Edit to change the user limit, the posting limit and closing.')."</p>\n";
else print "<p class=\"vr-lead\">".vr_t('Regnskaber du har adgang til. Klik på et regnskab for at åbne det.', 'Accounts you have access to. Click an account to open it.')."</p>\n";
print "</div>\n<div class=\"vr-acts\">\n";
if ($showAdminPanel) print "<a class=\"vr-btn vr-quiet\" href=\"admin_panel.php\">Admin Panel</a>\n";
print "<a class=\"vr-tog\" role=\"switch\" aria-checked=\"".($showClosed ? 'true' : 'false')."\" href=\"".vr_h($vr_toggleClosed)."\"><span>$vr_closedLabel</span><span class=\"vr-sw\"></span></a>\n";
if ($admin) {
	if ($rediger) print "<a class=\"vr-btn\" aria-pressed=\"true\" href=\"".vr_h($vr_toggleEdit)."\" id=\"vrLock\" data-confirm=\"".vr_t('Du har ugemte ændringer. Forlad uden at gemme?', 'You have unsaved changes. Leave without saving?')."\">".findtekst('1908|Lås', $sprog_id)." <kbd>R</kbd></a>\n";
	else print "<a class=\"vr-btn\" href=\"".vr_h($vr_toggleEdit)."\" accesskey=\"R\">".findtekst('1206|Ret', $sprog_id)." <kbd>R</kbd></a>\n";
}
if ($admin || $oprette) print "<a class=\"vr-btn vr-primary\" href=\"opret.php\">+ ".findtekst('339|Opret regnskab', $sprog_id)."</a>\n";
print "</div>\n</div>\n";

if ($vr_notes) {
	print "<div class=\"vr-note\" role=\"status\">";
	foreach ($vr_notes as $n) print "<div>".vr_h($n)."</div>";
	print "</div>\n";
}

// ---------- list ----------
print "<section class=\"vr-sect\">\n";
print "<h2>".vr_t('Alle regnskaber', 'All accounts')." <small>$vr_open ".vr_t('åbne', 'open')." &middot; $vr_closed ".vr_t('lukkede', 'closed')."</small></h2>\n";
print "<div class=\"vr-card\">\n";
print "<div class=\"vr-bar\"><label class=\"vr-search\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.2\" stroke-linecap=\"round\" aria-hidden=\"true\"><circle cx=\"11\" cy=\"11\" r=\"7\"/><path d=\"M20 20l-3.5-3.5\"/></svg><input type=\"search\" id=\"vrQ\" placeholder=\"".vr_t('Søg på navn, database eller e-mail', 'Search by name, database or e-mail')."\" autocomplete=\"off\" aria-label=\"".findtekst('913|Søg', $sprog_id)."\"></label>";
print "<span class=\"vr-hint\">".($rediger ? vr_t('Ret tallene direkte i listen. Kun ændrede rækker gemmes.', 'Edit the numbers directly in the list. Only changed rows are saved.') : vr_t('Klik på et regnskab for at åbne det', 'Click an account to open it'))."</span></div>\n";

if ($rediger) print "<form name=\"regnskaber\" id=\"vrForm\" action=\"".vr_h(vr_url(array_intersect_key($_GET, array_flip(['sort','sort2','desc','showClosed']))))."\" method=\"post\">$vr_csrfInput\n"; # the same state the page was opened with (sort toggles direction, so the computed values would flip it)

print "<div class=\"vr-table-scroll\">\n<table class=\"vr-t".($rediger ? " vr-edit" : "")."\" id=\"vrTable\">\n<thead><tr>"; # scrolls sideways on narrow windows (the card clips); vr-edit = no pointer cursor on rows, a click opens nothing in edit mode
print vr_sort_th('id', 'Id', '', 'vr-r vr-id');
print vr_sort_th('regnskab', findtekst('2682|Regnskab', $sprog_id));
print vr_sort_th('brugerantal', findtekst('777|Brugere', $sprog_id), vr_t('Maks. antal brugere', 'Maximum number of users'), 'vr-r');
print vr_sort_th('posteret', findtekst('1910|Posteringer', $sprog_id), vr_t('Posteringer de seneste 12 måneder / posteringsgrænse', 'Entries in the last 12 months / entry limit'), 'vr-r');
print vr_sort_th('sidst', vr_t('Sidst aktiv', 'Last active'), '', 'vr-r');
print vr_sort_th('booking', findtekst('1116|Booking', $sprog_id));
print "<th>e-mail</th>";
print vr_sort_th('lukket', findtekst('494|Status', $sprog_id));
print "</tr></thead>\n<tbody>\n";

$vr_openAttr = $vr_warnOpen ? " onclick=\"return vrWarnOpen(this);\"" : "";
for ($x=0;$x<$vr_count;$x++) {
	$sidst[$x] = vr_ts($sidst[$x]);
	$n = $x+1; # form index, as before (db_antal counts from 1)
	$pct = $posteringer[$x] ? min(100, (int) round($posteret[$x] / $posteringer[$x] * 100)) : 0;
	$isClosed = ($lukket[$x] == 'on');
	$q_attr = vr_h(mb_strtolower($regnskab[$x].' '.$db_navn[$x].' '.$email[$x], vr_cs()));
	$openHref = "aaben_regnskab.php?db_id=".(int)$id[$x];
	print "<tr".($isClosed ? " class=\"vr-closed\"" : "")." data-q=\"$q_attr\" data-href=\"$openHref\">";
	print "<td class=\"vr-r vr-id\">";
	if ($rediger) {
		print "<input type=\"hidden\" name=\"id[$n]\" value=\"".(int)$id[$x]."\">";
		print "<input type=\"hidden\" name=\"gl_lukket[$n]\" value=\"".vr_h($lukket[$x])."\">";
		print "<input type=\"hidden\" name=\"gl_brugerantal[$n]\" value=\"".(int)$brugerantal[$x]."\">";
		print "<input type=\"hidden\" name=\"gl_posteringer[$n]\" value=\"".(int)$posteringer[$x]."\">";
	}
	print (int)$id[$x]."</td>";
	print "<td class=\"vr-nm\"><a href=\"$openHref\"$vr_openAttr>".vr_h($regnskab[$x])."</a><small>".vr_h($db_navn[$x])."</small></td>";
	if ($rediger) {
		print "<td class=\"vr-r\"><input class=\"vr-e\" type=\"text\" inputmode=\"numeric\" name=\"brugerantal[$n]\" value=\"".vr_num($brugerantal[$x])."\" data-orig=\"".(int)$brugerantal[$x]."\" aria-label=\"".findtekst('777|Brugere', $sprog_id)."\"></td>";
		print "<td class=\"vr-r\"><span class=\"vr-cap\"><span class=\"vr-mut\">".vr_num($posteret[$x])." /</span><input class=\"vr-e\" type=\"text\" inputmode=\"numeric\" name=\"posteringer[$n]\" value=\"".vr_num($posteringer[$x])."\" data-orig=\"".(int)$posteringer[$x]."\" aria-label=\"".vr_t('Posteringsgrænse', 'Entry limit')."\"></span></td>";
	} else {
		print "<td class=\"vr-r\">".vr_num($brugerantal[$x])."</td>";
		print "<td class=\"vr-r\"><span class=\"vr-cap\" title=\"".vr_num($posteret[$x])." ".findtekst('5320|af', $sprog_id)." ".vr_num($posteringer[$x])." ($pct %)\"><span>".vr_num($posteret[$x])."</span><span class=\"vr-mut2\">/ ".vr_num($posteringer[$x])."</span><span class=\"vr-b\"><i".($pct >= 90 ? " class=\"vr-hi\"" : "")." style=\"width:$pct%\"></i></span></span></td>";
	}
	print "<td class=\"vr-r vr-mut\"".($sidst[$x] ? " title=\"".date("d-m-Y",$sidst[$x])."\"" : "").">".vr_rel($sidst[$x])."</td>";
	print "<td>".($booking[$x] ? "<span class=\"vr-st\"><span class=\"vr-dot vr-ok\"></span>".findtekst('83|Ja', $sprog_id)."</span>" : "<span class=\"vr-mut2\">&ndash;</span>")."</td>";
	print "<td class=\"vr-mut\">".($email[$x] ? vr_h($email[$x]) : "<span class=\"vr-mut2\">&ndash;</span>")."</td>";
	if ($rediger) {
		print "<td><label class=\"vr-tog\"><input type=\"checkbox\" class=\"vr-swin\" name=\"lukket[$n]\" value=\"on\"".($isClosed ? " checked" : "")." data-orig=\"".($isClosed ? '1' : '0')."\"><span class=\"vr-sw\"></span><span class=\"vr-swtx\" data-on=\"".findtekst('387|Lukket', $sprog_id)."\" data-off=\"".vr_t('Åbent', 'Open')."\">".($isClosed ? findtekst('387|Lukket', $sprog_id) : vr_t('Åbent', 'Open'))."</span></label></td>";
	} else {
		print "<td><span class=\"vr-st\"><span class=\"vr-dot ".($isClosed ? 'vr-off' : 'vr-ok')."\"></span>".($isClosed ? findtekst('387|Lukket', $sprog_id) : vr_t('Åbent', 'Open'))."</span></td>";
	}
	print "</tr>\n";
}
print "</tbody>\n</table>\n</div>\n";
print "<div class=\"vr-empty\" id=\"vrEmpty\"".($vr_count ? " hidden" : "")."><b>".vr_t('Ingen regnskaber matcher', 'No accounts match')."</b><span>".vr_t('Prøv et andet søgeord, eller slå Vis lukkede til.', 'Try another search term, or switch on Show closed.')."</span></div>\n";
print "<div class=\"vr-foot\"><span><span id=\"vrFoot\" data-one=\"".vr_t('regnskab vist', 'account shown')."\" data-many=\"".vr_t('regnskaber vist', 'accounts shown')."\">$vr_count ".($vr_count == 1 ? vr_t('regnskab vist', 'account shown') : vr_t('regnskaber vist', 'accounts shown'))."</span> &middot; ".vr_t('posteringer er talt for de seneste 12 måneder', 'entries are counted for the last 12 months')."</span><span class=\"vr-grow\"></span>";
if ($admin && !$rediger) print "<button type=\"button\" class=\"vr-btn vr-quiet\" id=\"vrRecalc\">".findtekst('1916|Genberegn posteringer', $sprog_id)."</button>";
print "</div>\n";

if ($rediger) {
	print "<input type=\"hidden\" name=\"db_antal\" value=\"$vr_count\">\n";
	print "<div class=\"vr-save\" id=\"vrSave\" inert><div><span class=\"vr-msg\"><span class=\"vr-dot vr-warn\"></span><span id=\"vrSaveMsg\" data-one=\"".vr_t('regnskab ændret', 'account changed')."\" data-many=\"".vr_t('regnskaber ændret', 'accounts changed')."\"></span></span><span class=\"vr-grow\"></span><kbd>Ctrl S</kbd><button type=\"button\" class=\"vr-btn vr-quiet\" id=\"vrUndo\">".findtekst('159|Fortryd', $sprog_id)."</button><input type=\"submit\" class=\"vr-btn vr-primary\" name=\"submit\" value=\"".findtekst('898|Opdatér', $sprog_id)."\"></div></div>\n";
	print "</form>\n";
}
print "</div>\n</section>\n";

// ---------- dialogs and toast ----------
print "<div class=\"vr-scrim\" id=\"vrScrim\"></div>\n";
if ($admin && !$rediger) {
	print "<div class=\"vr-dlg\" id=\"vrDlgRecalc\" role=\"dialog\" aria-modal=\"true\" aria-labelledby=\"vrDlgRecalcT\"><h3 id=\"vrDlgRecalcT\">".vr_t('Genberegn posteringer for alle regnskaber på listen?', 'Recalculate entries for all accounts in the list?')."</h3><p>".vr_t('Saldi tæller posteringer de seneste 12 måneder og finder seneste aktivitet i hvert regnskabs database. Det kan tage et øjeblik, og regnskaber uden database bliver oprettet undervejs. Søgefeltet afgrænser ikke genberegningen, og lukkede regnskaber kommer kun med, når Vis lukkede er slået til.', 'Saldi counts entries in the last 12 months and finds the latest activity in each account database. It may take a moment, and accounts without a database are created on the way. The search box does not narrow the recalculation, and closed accounts are only included when Show closed is on.')."</p><form class=\"vr-bs\" method=\"post\" action=\"".vr_h($vr_recalcUrl)."\">$vr_csrfInput<button type=\"button\" class=\"vr-btn\" data-close>".findtekst('5|Annullér', $sprog_id)."</button><button type=\"submit\" class=\"vr-btn vr-primary\" name=\"beregn\" value=\"1\">".vr_t('Genberegn', 'Recalculate')."</button></form></div>\n";
}
if ($vr_warnOpen) {
	print mb_convert_encoding("<div class=\"vr-dlg\" id=\"vrDlgWarn\" role=\"dialog\" aria-modal=\"true\" aria-labelledby=\"vrDlgWarnT\"><h3 id=\"vrDlgWarnT\">Du er ved at åbne et live-regnskab fra master</h3><div class=\"vr-ls\" id=\"vrWarnList\"></div><p id=\"vrWarnText\">Åbner du et live-regnskab fra master, kan du ændre databasestrukturen, så den bliver inkompatibel med live-versionen, eller forhindre at fremtidige opdateringer migrerer korrekt.</p><div class=\"vr-bs\"><button type=\"button\" class=\"vr-btn\" data-close>Annullér</button><a class=\"vr-btn vr-primary\" id=\"vrWarnGo\" href=\"#\">Åbn alligevel</a></div></div>\n", vr_cs(), 'UTF-8'); # literal Danish text: the page is ISO-8859-1 on LATIN9 installs
}
print "<div class=\"vr-toast\" id=\"vrToast\" role=\"status\"></div>\n";
print "</div>\n"; # .vr

// ---------- script ----------
$vr_savedMsg = '';
if ($vr_saved !== NULL) {
	$vr_savedMsg = $vr_saved ? "$vr_saved ".($vr_saved == 1 ? vr_t('regnskab opdateret', 'account updated') : vr_t('regnskaber opdateret', 'accounts updated')) : vr_t('Ingen ændringer', 'No changes');
}
$vr_js_saved = json_encode(mb_convert_encoding($vr_savedMsg, 'UTF-8', vr_cs())); # vr_t() returns LATIN9 bytes on LATIN9 installs; json_encode needs UTF-8
$vr_js_warn  = $vr_warnOpen ? 'true' : 'false';
$vr_js_fail  = json_encode(mb_convert_encoding(vr_t('Kunne ikke hente regnskabets oplysninger. Vil du fortsætte alligevel?', 'Could not fetch the account details. Continue anyway?'), 'UTF-8', vr_cs()));
print <<<JS
<script>
(function () {
	var vr = document.querySelector('.vr');
	var q = document.getElementById('vrQ');
	var rows = Array.prototype.slice.call(document.querySelectorAll('#vrTable tbody tr'));
	var empty = document.getElementById('vrEmpty');
	var foot = document.getElementById('vrFoot');
	var form = document.getElementById('vrForm');
	var saveBar = document.getElementById('vrSave');
	var scrim = document.getElementById('vrScrim');
	var toastEl = document.getElementById('vrToast');
	var toastT;

	function toast(t) {
		toastEl.textContent = t; toastEl.classList.add('vr-on');
		clearTimeout(toastT); toastT = setTimeout(function () { toastEl.classList.remove('vr-on'); }, 2800);
	}
	var dlgOpen = null, dlgFrom = null; /* the open dialog and the control that opened it (focus returns there on close) */
	function openDlg(el, from) {
		if (dlgOpen && dlgOpen !== el) dlgOpen.classList.remove('vr-open');
		dlgOpen = el; dlgFrom = from; scrim.classList.add('vr-on'); el.classList.add('vr-open');
		var b = el.querySelector('[data-close]'); if (b) b.focus();
	}
	function closeDlg() {
		if (!dlgOpen) return;
		scrim.classList.remove('vr-on'); dlgOpen.classList.remove('vr-open'); dlgOpen = null;
		if (dlgFrom) dlgFrom.focus(); dlgFrom = null;
	}
	scrim.addEventListener('click', closeDlg);
	Array.prototype.forEach.call(document.querySelectorAll('.vr-dlg [data-close]'), function (b) { b.addEventListener('click', closeDlg); });

	/* search: filters the rendered rows on name, database and e-mail */
	function filter() {
		var s = (q.value || '').trim().toLowerCase(), n = 0;
		rows.forEach(function (tr) { var hit = !s || tr.getAttribute('data-q').indexOf(s) !== -1; tr.style.display = hit ? '' : 'none'; if (hit) n++; });
		empty.hidden = n > 0;
		if (foot) foot.textContent = n + ' ' + (n === 1 ? foot.getAttribute('data-one') : foot.getAttribute('data-many'));
	}
	q.addEventListener('input', filter);

	/* row click opens the regnskab (not when clicking an input or link) */
	rows.forEach(function (tr) {
		tr.addEventListener('click', function (e) {
			if (form || e.target.closest('a,input,label,button')) return;
			var a = tr.querySelector('td.vr-nm a'); if (a) a.click();
		});
	});

	/* edit mode: save bar shows how many rows differ from the stored values */
	if (form) {
		var fields = Array.prototype.slice.call(form.querySelectorAll('input[data-orig]'));
		function changedRows() {
			var ids = {};
			fields.forEach(function (f) {
				var cur = f.type === 'checkbox' ? (f.checked ? '1' : '0') : String(parseInt(String(f.value).replace(/\\D/g, ''), 10) || 0);
				var chg = cur !== f.getAttribute('data-orig');
				f.classList.toggle('vr-chg', chg);
				if (chg) ids[f.closest('tr').getAttribute('data-href')] = 1;
			});
			return Object.keys(ids).length;
		}
		function update() {
			var n = changedRows(), m = document.getElementById('vrSaveMsg');
			m.textContent = n + ' ' + (n === 1 ? m.getAttribute('data-one') : m.getAttribute('data-many'));
			saveBar.classList.toggle('vr-on', n > 0);
			if (n > 0) saveBar.removeAttribute('inert'); else saveBar.setAttribute('inert', ''); /* hidden bar stays out of the Tab order */
			fields.forEach(function (f) { if (f.type === 'checkbox') { var t = f.parentNode.querySelector('.vr-swtx'); if (t) t.textContent = f.checked ? t.getAttribute('data-on') : t.getAttribute('data-off'); } });
		}
		form.addEventListener('input', update);
		form.addEventListener('change', update);
		document.getElementById('vrUndo').addEventListener('click', function () { form.reset(); update(); });
		document.addEventListener('keydown', function (e) {
			if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's' && saveBar.classList.contains('vr-on') && !dlgOpen) { e.preventDefault(); form.querySelector('input[name=submit]').click(); }
		});
		var lock = document.getElementById('vrLock');
		var leaving = false; /* set once the user has saved or already confirmed leaving */
		form.addEventListener('submit', function () { leaving = true; });
		if (lock) Array.prototype.forEach.call(document.querySelectorAll('#vrLock, .vr-head a.vr-tog, #vrTable thead a'), function (a) { a.addEventListener('click', function (e) { if (e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return; if (changedRows() > 0) { if (confirm(lock.getAttribute('data-confirm'))) leaving = true; else e.preventDefault(); } }); }); /* Lås, sort links and Vis lukkede all ask before dropping unsaved changes; a modified click opens another tab or window, so this page and its guard stay */
		window.addEventListener('beforeunload', function (e) { if (!leaving && changedRows() > 0) { e.preventDefault(); e.returnValue = ''; } }); /* every other way off the page: account links, Tilbage, browser back */
		update();
		var saved = $vr_js_saved; if (saved) toast(saved);
	}

	/* recalculation: ask first */
	var rc = document.getElementById('vrRecalc');
	if (rc) rc.addEventListener('click', function () { openDlg(document.getElementById('vrDlgRecalc'), rc); });

	document.addEventListener('keydown', function (e) {
		if (dlgOpen) { /* an open dialog keeps the keyboard: Esc closes it, Tab cycles inside it, the page shortcuts wait */
			var f = dlgOpen.querySelectorAll('a[href],button'), at = document.activeElement;
			if (e.key === 'Escape') closeDlg();
			else if (e.key === 'Tab' && f.length && (!dlgOpen.contains(at) || at === (e.shiftKey ? f[0] : f[f.length - 1]))) { e.preventDefault(); (e.shiftKey ? f[f.length - 1] : f[0]).focus(); }
			return;
		}
		if (e.target.matches && e.target.matches('input,select,textarea')) return;
		if (e.key === '/' || ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k')) { e.preventDefault(); q.focus(); }
	});

	/* master@ssl3 only: intercept the click, fetch this regnskab's details and warn in a dialog */
	if ($vr_js_warn) {
		var warnSeq = 0;
		window.vrWarnOpen = function (link) {
			var seq = ++warnSeq;
			var id = new URLSearchParams(link.search).get('db_id');
			var dlg = document.getElementById('vrDlgWarn'), list = document.getElementById('vrWarnList'), go = document.getElementById('vrWarnGo');
			var name = link.textContent;
			function row(k, v) { var d = document.createElement('div'), a = document.createElement('span'), b = document.createElement('span'); a.textContent = k; b.textContent = v; d.appendChild(a); d.appendChild(b); return d; }
			go.href = link.href;
			list.innerHTML = ''; list.appendChild(row('Regnskab', name));
			fetch('master_warning_info.php?db_id=' + encodeURIComponent(id), {credentials: 'same-origin'})
				.then(function (r) { return r.json(); })
				.then(function (d) {
					if (seq !== warnSeq) return; /* another account was clicked while this one loaded */
					if (d.error) { alert(d.error); return; }
					list.appendChild(row('Database', d.db)); list.appendChild(row('Databasens version', d.dbver)); list.appendChild(row('Masters version', d.master));
					openDlg(dlg, link);
				})
				.catch(function () { if (seq === warnSeq && confirm($vr_js_fail)) window.location.href = link.href; });
			return false;
		};
	}
})();
</script>
JS;
?>
</body></html>
