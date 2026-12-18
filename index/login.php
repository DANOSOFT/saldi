<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- index/login.php --- ver 5.1.1 --- 2026-12-18 ---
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
//
// 20220118 PHR - Added 'if ($db != $sqdb && $dbver > '4.0.4')'
// 20200222 PHR - Added call to locator and added global_id;
// 20200225 PHR - Added call to 'includes/betewwnUpdates';
// 20220618 PHR - Laguage now fetched from cookie instead of table 'settings'
// 20230718 LOE - Made some modifications + 20230725
// 20240417 PHR - Unified login - redirets to correct server.
// 20240417 PHR - 'regnskab' and 'brugernavn' is now case-insensitive
// 20240425 LOE - Made some modifications.
// 20240502 LOE - Fixed some bugs concerning "PHP type juggling" and some variables checked for set or not
// 20241202 LOE - Added session for retrieving globalId from other pages.
// 20250129 Increase session_id length constraint from 30 to 32 on table online.
// 20250314 LOE	- Sanitized some inputs to mitigate against XSS attack
// 20250325 LOE - Fixed 'ansat_id'  "Undefined array key" notice and checks that other variables are set before use if $userId exists
// 20250405 LOE - Revised with several improvements
// 20250614 PHR - sanitize prevented login for users with, among other things, email as username
// 20260114 PHR - column tlf will be added if it does not exist. Else twofactor crashes.
// 20260120 PHR fetch from settings disabled if table settings does not exist
// 20260320 PHR cleanup (pdftk)
// 20260420 PHR Removed test codes// 20260422 PHR	Removed sanitize input from password at it sometimes changes the length of the password
// 20260422 PHR Fixed cancel not working.
// 20260422 LOE Updated sanitize_input function to allow more characters for email address like usernames.
// 20260425 LOE Fixed a bug where same account name with different case could cause login issues. Now first tries to find exact match and only if that fails, it tries case-insensitive match.
// 20260707 MJ Restore rykkertjek.php include at login (was commented out)
// 20262707 PK Have outcomment rykkertjek.php again, as phpmailer is missing and you can't log in to the individual accounts. Can only log in as admin.
// 20260908 CL/NTR sanitize_input: added 'u' modifier, escaped '-' and switched to \p{L}\p{M}\p{N} so letters
//                  in any language (æøåÆØÅ, áé, ü ...) and hyphen are kept (previously '_-æ' was a byte range).
//                  Widened whitelist to currency symbols and inert punctuation (£$€{}[]()#%!?,:=*^~|` /);
//                  only < > " ' \ ; & and tab/newline are still stripped. Returns false on malformed UTF-8.
// 20260908 NTR    sanitize_input: length check now counts characters (mb_strlen) instead of bytes, so æøå no longer
//                  use up two positions each. Added $allowed_length parameter (default 80); regnskab is passed 60
//                  to match varchar(60) on regnskab.regnskab.
// 20260908 CL/NTR sanitize_input: input that is not valid UTF-8 is converted from ISO-8859-1 first, so æøå
//                  posted from an ISO-8859-1 page is filtered instead of rejected, and the result is converted
//                  back to the page charset so a non-UTF8 database still matches. Length check now uses the
//                  shared is_input_too_long() from std_func.php.
// 20260908 CDX/PHR Preserve Danish characters when redisplaying an unknown account.
// 20260908 CDX/PHR Count login input characters directly to support older std_func.php installations.
// 20260916 SS Successful login written to audit_log (roles & permissions, spec R7).
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20260924 Sawaneh SST-757: A user without regnskabsaar takes the fiscal year online.php falls back to.
// 20260929 SS Roles stage 2 (§8.4, §8.6): tmp_kode read and written in the common format; ?invite= opens the invitation page.
// 20260930 SS Roles stage 2 (§7.1): login.failed, login.2fa_failed, login.ip_blocked and session.forced_logout in the audit log.
// 20260930 SS Indexes on online.session_id and online.logtime (roles spec §4.7, without the primary key: see comment); created only when missing.
// 20261008 CDX/PHR Validate ssl3 locator replies and send installation URL and user email.
// 20261018 SS Review 2 (PR #803): the invitation's auto-login data is taken from the session before the reset at the top, which lost it.
// 20261029 CDX/NTR Share online log permissions with the web server.
// 20261102 CL/NTR Share the tenant SQL log permissions like includes/login.php does.
// 20261102 CL/ASR The message for a closed account is plain text, so sanitize_input() in login() no longer empties or garbles it.
// 20261105 CL/LH The version read at login goes to regnskab.version through tjek4opdat_skriv_version(), which writes only under the update lock.
//                Written straight away, a version read before another login updated the regnskab took regnskab.version back, and the update ran again.
// 20261105 CL/LH The IP limit is checked by user_ip_allowed() (includes/stdFunc/userIpAllowed.php), which the REST login and token refresh now share.
//                Addresses may also be separated by spaces or semicolons, as Brugere og roller reads them, and a limit without any address limits nothing.
// 20261105 CL/MMR SD-807 The login messages and the max users and already logged in screens use the language chosen on the login page (languageId cookie, 1-3).
//                 A message that names the account is kept within 80 characters (loginFejltxt()), so a long account name no longer makes it disappear.
// 20261113 CDX/NTR Keep reset-token validation and login auditing alongside translated login messages.
// 20261118 CL/MMR SST-1016 The max users screen no longer counts or lists the customer sessions from Mit salg, Mine labels, labelprint and booking (shown by their account number or e-mail).
//                 They are recognised by online.rettigheder '0' together with online.regnskabsaar 0, which a user login never writes.
// 20261114 CL/ASR Failed logins are counted per user and per IP address (includes/loginThrottle.php): five wrong attempts are answered at once, then the user's login pauses.
//                 A wrong two-factor code counts too, and a temporary password from Glemt adgangskode works during a pause.
// 20261114 CL/ASR Two-factor login runs before the session gets its row in online, and the session counts as logged in only once the code is right. Rules and storage in includes/twoFactor.php.
//                 The user chooses SMS or e-mail and can ask for a new code or for the other way on the code page; without a phone number and an e-mail the user is not let in.
//                 The code is no longer written over the temporary password in brugere.tmp_kode. A wrong code is answered on the code page and counted with the wrong passwords.
//                 The question about another login ("Log ud og fortsæt") is asked once the password and the code are right, it takes the temporary password too, and posted values are escaped where they are printed.
// 20261124 CL/ASR The includes of includes/loginThrottle.php and includes/twoFactor.php are resolved from this file's folder (__DIR__), not the caller's working directory.
//                 The history lines of 20261114 are reworded; no code change.
// 20261124 CL/ASR Comments state the current rule; no code change.
// 20261127 CL/LH A user with two-factor login has no session until the code is verified: the online row is written under a key no browser can send and gets the session id only after the code.
//                Two-factor login also holds where the database returns 1 (MySQL/MariaDB), and a user without phone number and e-mail is refused.
//                login.success is written after the code, not after the password.
// 20261127 CL/LH A user with two-factor login has no session until the code is verified: the online row is written under a key no browser can send and gets the session id only after the code.
//                Two-factor login also holds where the database returns 1 (MySQL/MariaDB), and a user without phone number and e-mail is refused.
// 20261127 CDX/NTR Route both main-login logs through private application storage.
// 20261127 CDX/NTR Keep both main-login logs in this installation's temp/database folder.
// 20261204 CL/LH Merge of master into #1199: the two-factor step of 20261114 stays, and runs before the session's row in online is written.
//                The row a text message needs while it is sent is written under the key no browser can send of 20261127.
//                A user row that cannot be read counts as two-factor (includes/twoFactor.php), as in 20261127.
// 20261218 CL/MMR SST-1113 After the update at login, the activity log rows a restore kept in temp/<db>/audit_log_kept_*.json go into audit_log (includes/restoreLogKept.php).

if (isset($_GET['invite'])) {
	$inviteToken = preg_match('/^\d{1,9}-[a-f0-9]{48}$/', (string) $_GET['invite']) ? (string) $_GET['invite'] : '';
	header('Location: invite.php?t=' . $inviteToken);
	exit;
}
ob_start(); //Starter output buffering 
@session_start();
// The auto-login after an invitation (invite.php) is read before the session is reset below, else it is lost.
$inviteLogin = (!empty($_POST['invite_login']) && isset($_SESSION['invite_login']) && is_array($_SESSION['invite_login'])) ? $_SESSION['invite_login'] : null;
// So is the note that this browser has just given the right two-factor code (set in the two-factor step below). The
// questions that can follow the code, "allerede logget ind - fortsæt?" and the user limit, post the login once more,
// and the code is not asked for a second time.
$tfaPassedBefore = (isset($_SESSION['twofactor_ok']) && is_array($_SESSION['twofactor_ok'])) ? $_SESSION['twofactor_ok'] : null;
session_unset();
session_destroy();

@session_start();
$s_id=session_id();
// This request is the login itself. includes/online.php lets a session that still owes its two-factor code through
// here only (the code is sent and checked below), never on another page.
$GLOBALS['saldiLoginFlow'] = true;
$css="../css/std.css";
$title="login";
$fortsaet=NULL;
$nextver='';

include("../includes/connect.php");
include("../includes/db_query.php");
include("../includes/tjek4opdat.php");
include("../includes/std_func.php");
require_once(__DIR__ . '/../includes/locatorClient.php');
require_once __DIR__ . '/../includes/sharedFile.php';
require_once __DIR__ . '/../includes/stdFunc/userIpAllowed.php';
require_once __DIR__ . '/../includes/applicationLog.php';

// Nobody is logged in yet, so the messages on this page use the language chosen on the login page.
$languageId = (int) ifset($_COOKIE, 'languageId', 1);
if ($languageId < 1 || $languageId > 3) {
	$languageId = 1;
}

#print "<!--";
$timezone = system("timedatectl 2>/dev/null | grep \"Time zone\"", $errcode);
#print "-->";
if ($errcode === 0) {
	list($tmp,$timezone) = explode(":",$timezone);
	list($timezone,$tmp) = explode("(",$timezone);
	$timezone = trim($timezone);
} else {
	$timezone = 'Europe/Copenhagen';
}
date_default_timezone_set($timezone);

$ansat_id=$bruger_id=null;


$query = db_select("SELECT brugernavn FROM brugere",__FILE__ . " linje " . __LINE__);
$row = db_fetch_array($query);
$adminUsers = [];
while ($row = db_fetch_array($query)) {
	$adminUsers[] = $row['brugernavn'];
}

// clean up online table if its older than 24 hours
$udlob = time() - 86400; // 24 hours
$qtxt = "DELETE FROM online WHERE logtime < '$udlob'";
db_modify($qtxt, __FILE__ . " linje " . __LINE__);


$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='regnskab' and column_name = 'invoices'";
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "ALTER table regnskab ADD column invoices int DEFAULT(0)";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}
// Increase session_id length constraint to 32 on table online if needed.
// Must be done before insertion of record in online, therefore not included in betweenUpdates.
$qtxt="SELECT column_name, data_type, character_maximum_length FROM information_schema.columns 
		WHERE table_name = 'online' AND column_name = 'session_id' AND character_maximum_length < 32";
if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
	$qtxt = "ALTER TABLE online ALTER COLUMN session_id TYPE varchar(32)";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
}
// The online table (master database) is read by session and by time on every request. Plain indexes:
// a primary key on session_id would break mySale, which inserts one session per company it tries.
if ($db_type == 'mysql' || $db_type == 'mysqli') {
	foreach (array('online_session_idx' => 'session_id', 'online_logtime_idx' => 'logtime') as $idxName => $idxCol) {
		$qtxt = "SELECT index_name FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'online' AND index_name = '$idxName'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			// guardrails-allow migrations until 2027-06-30 by ASR: the online table is in the master database, which the per-company update chain never touches; the index is looked up before it is created
			db_modify("CREATE INDEX $idxName ON online ($idxCol)", __FILE__ . " linje " . __LINE__);
		}
	}
} else {
	// Look first: CREATE INDEX IF NOT EXISTS still takes a lock on the table at every login.
	foreach (array('online_session_idx' => 'session_id', 'online_logtime_idx' => 'logtime') as $idxName => $idxCol) {
		$qtxt = "SELECT indexname FROM pg_indexes WHERE tablename = 'online' AND indexname = '$idxName'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			// guardrails-allow migrations until 2027-06-30 by ASR: the online table is in the master database, which the per-company update chain never touches; the index is looked up before it is created
			db_modify("CREATE INDEX IF NOT EXISTS $idxName ON online ($idxCol)", __FILE__ . " linje " . __LINE__);
		}
	}
}
#$_COOKIE['timezone'] = $timezone;#20210929
$qtxt = "SELECT table_name FROM information_schema.columns WHERE table_name = 'settings'";
(db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))?$useSettings=1:$useSettings=0;

if ($useSettings) {
	$r=db_fetch_array(db_select("select var_value from settings where var_name='alertText'",__FILE__ . " linje " . __LINE__));
	if (isset($r['var_value'])) $_SESSION['customAlertText']=$r['var_value'];
	$r=db_fetch_array(db_select("select var_value from settings where var_name='ps2pdf'",__FILE__ . " linje " . __LINE__)); #20211007
	if (isset($r['var_value'])) $_SESSION['ps2pdf']=$r['var_value'];
	$r=db_fetch_array(db_select("select var_value from settings where var_name='pdftk'",__FILE__ . " linje " . __LINE__));
#if (isset($r['var_value'])) $_SESSION['pdftk']=$r['var_value']; #20211006 This is not available in develop database
	$r=db_fetch_array(db_select("select var_value from settings where var_name='ftp'",__FILE__ . " linje " . __LINE__));
	if (isset($r['var_value'])) $_SESSION['ftp']=$r['var_value'];
	$r=db_fetch_array(db_select("select var_value from settings where var_name='dbdump'",__FILE__ . " linje " . __LINE__));
	if (isset($r['var_value'])) $_SESSION['dbdump']=$r['var_value'];
	$r=db_fetch_array(db_select("select var_value from settings where var_name='tar'",__FILE__ . " linje " . __LINE__));
	if (isset($r['var_value'])) $_SESSION['tar']=$r['var_value'];
	$r=db_fetch_array(db_select("select var_value from settings where var_name='zip'",__FILE__ . " linje " . __LINE__));
	if (isset($r['var_value'])) $_SESSION['zip']=$r['var_value'];
}

#$r=db_fetch_array(db_select("select var_value from settings where var_grp='localization'",__FILE__ . " linje " . __LINE__));#20211006
#if ($r['var_value']) $_SESSION['lang2']=$r['var_value'];

if ($db_encode=="UTF8") $charset="UTF-8";
else $charset="ISO-8859-1";
PRINT "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\">\n
<html>\n
<head><title>$title</title><meta http-equiv=\"content-type\" content=\"text/html; charset=$charset\">\n";
if ($css) PRINT "<link rel=\"stylesheet\" type=\"text/css\" href=\"$css\" />";
print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/login.css\" />";
print "</head>";

$dbMail=NULL;
/**
 * SQL condition for the online rows that count as users on the max users screen.
 * Mit salg, Mine labels, labelprint and booking insert the customer with rettigheder '0' and regnskabsaar 0
 * (brugernavn = account number, e-mail or 'booking'). A user login never writes regnskabsaar 0: it sets the user's
 * year or leaves it NULL until includes/online.php fills in an open year. So a user is counted whatever its rettigheder.
 *
 * @return string condition on the online table, without a leading AND
 */
function maxUsersUserSessionCondition() {
	return "NOT (COALESCE(rettigheder, '') = '0' AND COALESCE(regnskabsaar, -1) = 0)";
}

/**
 * Whitelist-filter a login form value (account name, username, error text) before it is
 * looked up in the database or echoed back into the login form.
 *
 * Trims the value, removes every character outside the whitelist (letters in any language,
 * digits, currency symbols, space and inert punctuation; see the comment above the regex for
 * the exact list and why < > " ' \ ; & tab and newline are dropped), then enforces a maximum
 * length in characters (not bytes), which is how Postgres measures varchar(n).
 *
 * This is defence in depth only: values must still go through db_escape_string() before
 * being interpolated into SQL and htmlspecialchars() before being printed as HTML.
 *
 * @param string $input          Raw value in UTF-8 or ISO-8859-1 (the two page charsets this file
 *                               serves); it is normalised to UTF-8 while filtering and handed back
 *                               in the page charset ($charset).
 * @param int    $allowed_length Maximum length in characters after filtering. Default 80;
 *                               pass 60 for regnskab to match varchar(60) on regnskab.regnskab.
 *
 * @return string|false The filtered value in the page charset, or false if it is longer than
 *                      $allowed_length or could not be read as UTF-8.
 */
function sanitize_input($input, $allowed_length = 80) {
	global $charset;

	// Trim the input to remove any leading/trailing whitespace
	$input = trim($input);
	// Normalise to UTF-8. The browser posts in the page charset, which is ISO-8859-1 when $db_encode
	// is not UTF8. The whitelist regex ('u' modifier) and the length check both work on UTF-8, so an
	// ISO-8859-1 æøå would otherwise be rejected as malformed. ISO-8859-1 is the only other charset
	// this file serves (see where $charset is set), so any non-UTF-8 input is converted from that.
	if (!mb_check_encoding($input, 'UTF-8')) {
		$input = mb_convert_encoding($input, 'UTF-8', 'ISO-8859-1');
	}
	// Allow: letters in any language (\p{L} incl. æøåÆØÅ, áé, ü, ñ ...), combining accent marks (\p{M}),
	// digits (\p{N}), currency symbols (\p{Sc}: £ $ € ...), a plain space, and the punctuation
	// @ . _ + - ! # % ( ) * , : = ? [ ] ^ { | } ~ ` / which is inert inside a quoted SQL string or HTML attribute.
	// Remove: < > " ' (break out of HTML text / attributes, ' also ends a SQL literal), \ (SQL/JS escape),
	// ; (ends a SQL statement), & (starts an HTML entity; call sites run htmlspecialchars before this
	// function, so a stray & would re-form entities), and tab/newline (tab is the cookie separator
	// on the huskmig cookie and the value is written to log files).
	// The 'u' modifier is required so UTF-8 input is matched as characters, not bytes,
	// and '-' is escaped so it is a literal hyphen and not a range operator.
	$input = preg_replace('/[^\p{L}\p{M}\p{N}\p{Sc} @._+\-!#%()*,:=?\[\]^{|}~`\/]/u', '', $input);

	// preg_replace returns null on malformed UTF-8 (because of the 'u' modifier); treat that as invalid input.
	if ($input === null) {
		return false;
	}

	if (mb_strlen($input, 'UTF-8') > $allowed_length) {
		return false;
	}

	// Hand the value back in the page charset, so the database lookup, the huskmig cookie and the
	// form echo see the same encoding they received: a non-UTF8 database stores ISO-8859-1.
	// Characters ISO-8859-1 cannot represent (€, Cyrillic ...) become '?', which such a database
	// could not have stored anyway.
	if ($charset == 'ISO-8859-1') {
		$input = mb_convert_encoding($input, 'ISO-8859-1', 'UTF-8');
	}

	return $input;
}

/**
 * Builds a login error message that names a value (the account name, a phone number) and still fits
 * the 80 characters that login() and index/index.php accept for fejltxt. The value is filtered the
 * way login() filters the message and, if the message in the user's language would be too long,
 * shortened with "...", so the message is shown instead of being dropped.
 *
 * @param string $format Translated text with one %s.
 * @param string $value  The value to put in, e.g. the account name the user typed.
 *
 * @return string The message, at most 80 characters, in the page charset.
 */
function loginFejltxt($format, $value) {
	global $charset;

	$maxLength = 80;
	$value = sanitize_input(htmlspecialchars((string)$value, ENT_COMPAT, $charset), 1000);
	if ($value === false) {
		$value = '';
	}
	$room = $maxLength - mb_strlen(sprintf($format, ''), $charset);
	if (mb_strlen($value, $charset) > $room) {
		$value = mb_substr($value, 0, max(0, $room - 3), $charset) . '...';
	}
	return sprintf($format, $value);
}
/* file_put_contents("passwords.txt", "regnskab: $regnskab, brugernavn: $brugernavn, password: $password\n", FILE_APPEND); */
if (isset($_POST['regnskab'])) {
	if ($regnskab = trim($_POST['regnskab'])){
		$brugernavn = isset($_POST['brugernavn']) ? sanitize_input(htmlspecialchars(trim($_POST['brugernavn']), ENT_COMPAT, $charset)) : null;
		$password = isset($_POST['password']) ? trim($_POST['password']) : null;
		// 20261014 Sawaneh Review: the auto-login after an invitation reads the password from the session (set by invite.php within the last minute).
		if ($password === null && $inviteLogin !== null) {
			$iv = $inviteLogin;
			$inviteLogin = null;
			if ((time() - (int) $iv['at']) < 60 && $iv['regnskab'] === $regnskab && $iv['brugernavn'] === (string) $_POST['brugernavn']) {
				$password = (string) $iv['password'];
			}
		}
		$timestamp = isset($_POST['timestamp']) ? sanitize_input(trim($_POST['timestamp'])) : null;
		$fortsaet = isset($_POST['fortsaet']) ? sanitize_input(trim($_POST['fortsaet'])) : null;
	}
	if (isset($_POST['huskmig'])) {
		if ($_POST['huskmig']) setcookie("saldi_huskmig",$_POST['huskmig'].chr(9).$regnskab.chr(9).$brugernavn,time()+60*60*24*365*10);
		else setcookie("saldi_huskmig",$huskmig.chr(9).$regnskab.chr(9).$brugernavn,time()-1);
	}#20211018
	if (isset($_COOKIE['timezone'])) $timezone=$_COOKIE['timezone']; 
	if (!isset($timezone)) $timezone='Europe/Copenhagen';
	date_default_timezone_set($timezone);
	$qtxt="select version from regnskab where id='1'"; 
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if ($useSettings) {
		$r=db_fetch_array(db_select("select var_value from settings where var_name='timezone'",__FILE__ . " linje " . __LINE__));
		if ($timezone=$r['var_value']) {
			date_default_timezone_set($timezone);
			#setcookie("saldi_timezone",$timezone,time(+60*60*24*365*10));
			setcookie("saldi_timezone",$timezone,time() + (60*60*24*7*10*365));#20211007
		} else {
			date_default_timezone_set('Europe/Copenhagen');
        }
	}
	$unixtime=date("U");
	// Failed logins are counted on the server (includes/loginThrottle.php). A paused address is answered here; a
	// paused user goes on to the password check below, where only a temporary password from Glemt adgangskode is tried.
	include_once(__DIR__ . "/../includes/loginThrottle.php");
	$throttleIp = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$throttleRegnskab = (string) $regnskab;
	$throttleUser = (string) (isset($brugernavn) ? $brugernavn : '');
	$throttleLang = isset($_COOKIE['languageId']) ? $_COOKIE['languageId'] : 1;
	$throttlePausedUntil = 0;
	if ($regnskab && isset($password) && $password !== null) {
		$throttleNow = login_throttle_status($throttleRegnskab, $throttleUser, $throttleIp);
		if ($throttleNow['by'] === 'ip') {
			$loginHelp = 1;
			login($regnskab, $brugernavn, login_throttle_message('paused', $throttleLang, $throttleNow['until']));
			exit;
		}
		if ($throttleNow['by'] === 'user') {
			$throttlePausedUntil = $throttleNow['until'];
		}
	}
	$qtxt = "select * from regnskab where regnskab = '$sqdb'";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$masterversion=$r["version"];
	$asIs = db_escape_string($regnskab);
	$low = strtolower($regnskab);
	$low = str_replace('Æ','æ',$low);
	$low = str_replace('Ø','ø',$low);
	$low = str_replace('Å','å',$low);
	$low = str_replace('É','é',$low);
	$low = db_escape_string($low);
	$up = strtoupper($regnskab);
	$up = str_replace('æ','Æ',$up);
	$up = str_replace('ø','Ø',$up);
	$up = str_replace('å','Å',$up);
	$up = str_replace('é','É',$up);
	$up = db_escape_string($up);

	//$qtxt = "select * from regnskab where regnskab = '$asIs' or lower(regnskab) = '$low' or upper(regnskab) = '$up'";
	$qtxt = "select * from regnskab where regnskab = '$asIs'"; //former code failed sometimes for same account name with different case.
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if (!$r) {
		// Only fall back to case-insensitive if no exact match found
		$qtxt = "select * from regnskab where lower(regnskab) = '$low'";
		$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	}
	if ($r){
		$dbuser = trim(if_isset($r['dbuser'], ''));
		$dbver = trim(if_isset($r['version'], ''));
		// $dbpass = trim(if_isset($r['dbpass'], ''));
		// $dbpass = trim(if_isset($r["dbpass"],''));
		$db         = trim(if_isset($r["db"],''));
		$db_id      = trim(if_isset($r["id"],''));
		$post_max   = (int)if_isset($r['posteringer'],0);
		$bruger_max = (int)if_isset($r['brugerantal'],0);
		$lukket     = trim(if_isset($r["lukket"],''));
		$dbMail = if_isset($r["email"],null);
		if(if_isset($r,null,'global_id')){
			  $globalId = $r['global_id'];
			  $_SESSION['globalId']= $globalId; //20241202
		}
		if (!$db) {
			$db=$sqdb;
			db_modify("update regnskab set db='$sqdb' where id='$db_id'",__FILE__ . " linje " . __LINE__);
		}
		if ($lukket) {
			if (!$mastername) $mastername='SALDI';
			if (!$mastertel) $mastertel='+45 4690 2208';
			// Plain text: login() runs fejltxt through sanitize_input(), which strips quotes, < > and & and refuses
			// more than 80 characters, so the old "Regnskab '<name>' er lukket!<br>..." arrived empty or garbled.
			$fejltxt = loginFejltxt(findtekst('8431|Regnskabet er lukket. Ring %s for genåbning', $languageId), $mastertel);
			login($regnskab,$brugernavn,$fejltxt);
 			exit;
		}
 		if (isset($afbryd)) {
			login($regnskab,$brugernavn,$fejltxt);
 		}
		$tmp=date("U");
		if ($masterversion > "1.1.3") db_modify("update regnskab set sidst='$tmp' where id = '$db_id'",__FILE__ . " linje " . __LINE__);
	}	else {
		$decoded = loginLocatorRequest(array('action' => 'getLocation', 'dbAlias' => $regnskab));
		$location = is_array($decoded) && ifset($decoded, 'status') === 'success'
			? loginLocatorLocation(ifset($decoded, 'location')) : '';
		if ($location !== '') {
			$url = htmlspecialchars(preg_replace('#^http://#', 'https://', $location) . '/index/login.php', ENT_QUOTES, 'UTF-8');
			print "<form name=\"login\" METHOD=\"POST\" ACTION=\"$url\" onSubmit=\"return handleLogin(this);\">\n";
			print "<input type=\"hidden\" name=\"regnskab\" value=\"$regnskab\">\n";
			// The posted values go back into the page as they came, escaped for HTML.
			$fwd = function ($value) use ($charset) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, $charset); };
			print "<input type=\"hidden\" name=\"brugernavn\" value=\"" . $fwd(isset($_POST['brugernavn']) ? $_POST['brugernavn'] : '') . "\">\n";
			print "<input type=\"hidden\" name=\"password\"  value=\"" . $fwd(isset($_POST['password']) ? $_POST['password'] : '') . "\">\n";
			if(isset($_COOKIE['languageId'])){
				print "<input type=\"hidden\" name=\"languageId\"  value=\"" . (int) $_COOKIE['languageId'] . "\">\n"; #20220330
			}
			print "<body onload=\"document.login.submit()\">";
			print "</form>";
			?>
			<script>
				document.forms['login'].submit();
			</script>
		<?php
		exit();
		}
		if ($regnskab) $fejltxt = loginFejltxt(findtekst('8429|Regnskab %s findes ikke', $languageId), $regnskab);
		if ($regnskab && function_exists('login_throttle_fail')) login_throttle_fail('', '', $throttleIp);
		login($regnskab,$brugernavn,$fejltxt);
 	}
} else {
	
	#include("../includes/connect.php");#20210929
	login($regnskab,$brugernavn,$fejltxt);
	exit;
}

$query = db_select("SELECT id, brugerantal FROM regnskab", __FILE__ . " linje " . __LINE__);
while($row = db_fetch_array($query)) {
	$brugerantal = $row['brugerantal'];
	$id = $row['id'];
	if($brugerantal == 0){
		db_modify("UPDATE regnskab SET brugerantal = 1 WHERE id = $id", __FILE__ . " linje " . __LINE__);
	}
}

#$qtxt = "select id, var_value from settings where var_name = 'languageId'";
#$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)); 
#($r['var_value'])? $languageId = $r['var_value'] : $languageId = 1;
$spor = null; 
db_modify("delete from online where session_id = '$s_id'",__FILE__ . " linje " . __LINE__);
$loginLogName = '.ht_' . rawurlencode((string)$db) . '.log';
$loginLogPath = applicationLogDirectory((string)$db) . '/' . $loginLogName;
if ($db && applicationLogPathAllowed($loginLogPath) && !file_exists($loginLogPath)) {
	applicationLogPutContents(
		$loginLogName,
		"-- ".$brugernavn." ".date("Y-m-d H:i:s").": ".$spor."\n" . "\\connect $db;\n",
		true,
		(string)$db
	);
}
if ($db) {
	$qtxt = "delete from online where (brugernavn='$asIs' or lower(brugernavn)='$low' or upper(brugernavn)='$up') ";
	$qtxt.= "and db = '$db'";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
}
else db_modify("delete from online where db=''",__FILE__ . " linje " . __LINE__); 
$permission_key = 'any';
include("../includes/online.php"); #20211115 moved from line 259
# Versions kontrol / opdatering af database.
if ( $db && $db!=$sqdb ) {
	if (!file_exists("../temp/$db")) {
		mkdir("../temp/$db");
	}
	if($db_id > 1) {
		if (!strpos($_SERVER['PHP_SELF'],"stillads") && !strpos($_SERVER['PHP_SELF'],"udvikling") && !strpos($_SERVER['PHP_SELF'],"beta")) {
#			db_modify("update grupper set box3 = '' where art='USET'",__FILE__ . " linje " . __LINE__); #fjernes når topmenu fungerer.
		}
		$qtxt="select box1 from grupper where art = 'VE'";
		if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			if (!$dbver || $dbver>$r['box1']) $dbver=$r['box1'];
			include(__DIR__ . '/../includes/connect.php');
			if ($dbver) tjek4opdat_skriv_version($dbver);
			include(__DIR__ . '/../includes/online.php'); #20211008 moved from line 259
		}
	}
	if ($dbver<$version) {
		tjek4opdat($dbver,$version);
		include("../includes/online.php");
	}
}
#$qtxt = "select id, var_value from settings where var_name = 'languageId'";
#$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)); 
#if ($r['var_value']) $languageId = $r['var_value'];
$userId=NULL;
if (isset ($brug_timestamp) && !empty($throttlePausedUntil)) {
	// Paused after too many wrong attempts: the password is not tried.
} elseif (isset ($brug_timestamp)) {
	$qtxt = "select * from brugere where brugernavn='".db_escape_string($brugernavn)."' ";
	$qtxt.= "and (upper(md5('$timestamp' || upper(kode)))=upper('$password'))";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$userId=$r['id'];
} else {
	$asIs = db_escape_string($brugernavn);
	$low = strtolower($brugernavn);
	$low = str_replace('Æ','æ',$low);
	$low = str_replace('Ø','ø',$low);
	$low = str_replace('Å','å',$low);
	$low = str_replace('É','é',$low);
	$low = db_escape_string($low);
	$up = strtoupper($brugernavn);
	$up = str_replace('æ','Æ',$up);
	$up = str_replace('ø','Ø',$up);
	$up = str_replace('å','Å',$up);
	$up = str_replace('é','É',$up);
	$up = db_escape_string($up);
	$qtxt = "select * from brugere where brugernavn='$asIs' or lower(brugernavn)='$low' or upper(brugernavn)='$up' limit 1";
	$r  = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$brugernavn = isset($r['brugernavn']) ? $r['brugernavn'] : $brugernavn;
	$ip_address = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
	if (!user_ip_allowed(isset($r['ip_address']) ? $r['ip_address'] : NULL, (string) $ip_address)) {
		$fejltxt = findtekst('8432|Din IP-adresse er ikke godkendt til at logge ind.', $languageId);
		login_audit('login.ip_blocked', (string) $brugernavn, isset($r['id']) ? (string) $r['id'] : '');
		echo "<script type='text/javascript'>
			alert(" . json_encode(mb_convert_encoding($fejltxt, 'UTF-8', $charset), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");
				window.location.href = 'index.php';
			</script>";
		exit;
	}
	$pw1  = md5($password);
	$pw2  = saldikrypt(isset($r['id']) ? $r['id'] : null, $password);
	$rkode = isset($r['kode']) ? $r['kode'] : null;
	if ($rkode && empty($throttlePausedUntil) && ($rkode == $pw1 || $rkode == $pw2)) {
		$userId      = isset($r['id']) ? $r['id'] : null;
		$rettigheder = trim(if_isset($r['rettigheder'], ''));
		$regnskabsaar = isset($r['regnskabsaar']) ? $r['regnskabsaar'] : '';
		$ansat_id = isset($r['ansat_id']) ? ($db != $sqdb ? $r['ansat_id'] * 1 : NULL) : NULL; #20250325	
	}
	if ($ansat_id && $db!=$sqdb) {
		$r=db_fetch_array(db_select("select * from ansatte where id='$ansat_id'",__FILE__ . " linje " . __LINE__));
		$ansat_grp=$r['gruppe']*1;
		$userMail = $r['email'];
		$r=db_fetch_array(db_select("select box2 from grupper where id='$ansat_grp'",__FILE__ . " linje " . __LINE__));
		$sag_rettigheder=$r['box2'];		
	}
	if (!$userId) {
		$qtxt = "select * from brugere where brugernavn='".db_escape_string($brugernavn)."'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		if (isset($r['tmp_kode'])) {
			include_once("../includes/tmpCode.php");
			$tmpState = tmp_code_check($r['tmp_kode'], 'reset', (string) $password);
			if ($tmpState == 'ok') {
				$userId=$r['id'];
				$rettigheder=trim(if_isset($r['rettigheder'], '')); #20150209 + næste 2
				$regnskabsaar=$r['regnskabsaar'];
				$ansat_id=$r['ansat_id']*1;
			} elseif ($tmpState == 'expired') $tmpCodeExpired = 1;
		}
	}
}
if (!$dbMail && $db != $sqdb) {
	$qtxt = "select email from adresser where art = 'S'";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$mainMail = $r['email'];
} else $mainMail = $dbMail;
// 20260929 Sawaneh Roles stage 2 (§8.2): a closed user (brugere.status = false) cannot log in.
if ($userId && $db != $sqdb) {
	$statusRow = db_fetch_array(db_select("select * from brugere where id = '" . (int) $userId . "'", __FILE__ . " linje " . __LINE__));
	if ($statusRow && array_key_exists('status', $statusRow) && in_array($statusRow['status'], array('f', false, '0', 0), true)) {
		$fejltxt = "Din bruger er lukket. Kontakt din administrator. / Your user is closed. Contact your administrator.";
		echo "<script type='text/javascript'>alert(" . json_encode($fejltxt) . "); window.location.href = 'index.php';</script>";
		exit;
	}
}
// ---- Two-factor login ------------------------------------------------------------------------------------------
// The password was right. A user with two-factor login is not logged in until the code is right too, so the step
// runs here: before the session gets its row in the master table online, and before anything is shown about the
// ledger's other users. From the first line $_SESSION['twofactor_pending'] says for which ledger and user the code
// is still owed, and includes/online.php refuses that login on every other page. The rules and the code's storage are in
// includes/twoFactor.php, the page is index/tofaktor.php.
if ($userId && $db != $sqdb && (int) $db_id !== 1) {
	include_once(__DIR__ . "/../includes/twoFactor.php");
	$tfaUser = twofactor_user((int) $userId);
	if ($tfaUser['on']) {
		$_SESSION['twofactor_pending'] = array('db' => (string) $db, 'user' => (string) $brugernavn);
		$tfaLang = isset($throttleLang) ? $throttleLang : 1;
		$tfaMethods = $tfaUser['methods'];
		if (!$tfaMethods) {
			// Two-factor is on, but the user has no phone number and no e-mail, so no code can be sent. The user is
			// not let in without one: an administrator adds one under Brugere & roller.
			login_audit('login.2fa_failed', (string) $brugernavn . ' (ingen telefon eller e-mail til koden)', (string) $userId);
			include("../includes/connect.php");
			login($regnskab, $brugernavn, login_throttle_message('tfa_nocontact', $tfaLang));
			exit;
		}
		$tfaNow = time();
		$tfaRemembered = (is_array($tfaPassedBefore) && isset($tfaPassedBefore['db'], $tfaPassedBefore['uid'], $tfaPassedBefore['at'])
			&& $tfaPassedBefore['db'] === $db && (int) $tfaPassedBefore['uid'] === (int) $userId && $tfaNow - (int) $tfaPassedBefore['at'] < 300);
		$tfaState = twofactor_state((int) $userId);
		$tfaLive = ($tfaState['code'] !== '' && $tfaNow <= $tfaState['expire']);
		// tfa_action: 'resend' asks for a new code, 'sms' or 'email' asks for one the other way (index/tofaktor.php).
		$tfaAction = isset($_POST['tfa_action']) ? (string) $_POST['tfa_action'] : '';
		$tfaWantsNew = in_array($tfaAction, array('resend', 'sms', 'email'), true);
		if (in_array($tfaAction, array('sms', 'email'), true)) {
			$tfaRequested = $tfaAction;
		} elseif (isset($_POST['tfa_method'])) {
			$tfaRequested = (string) $_POST['tfa_method'];
		} else {
			$tfaRequested = $tfaLive ? $tfaState['method'] : '';
		}
		$tfaMethod = twofactor_pick($tfaMethods, $tfaUser['preferred'], $tfaRequested);
		$tfaCode = '';
		foreach (array('code_1', 'code_2', 'code_3', 'code_4', 'code_5', 'code_6') as $tfaField) {
			$tfaCode .= isset($_POST[$tfaField]) ? (string) $_POST[$tfaField] : '';
		}
		$tfaCode = (string) preg_replace('/\D/', '', $tfaCode);
		$tfaNotice = '';
		$tfaError = '';
		$tfaSendOutput = '';
		// The right code was given in this browser within the last five minutes, and the login was not finished yet
		// (a question came in between): the step is passed.
		$tfaPassed = $tfaRemembered;
		if (!$tfaPassed && $tfaCode !== '' && !$tfaWantsNew) {
			if ($tfaLive && hash_equals((string) $tfaState['code'], $tfaCode)) {
				$tfaPassed = true;
			} else {
				login_audit('login.2fa_failed', (string) $brugernavn, (string) $userId);
				$tfaFail = login_throttle_fail($throttleRegnskab, $throttleUser, $throttleIp);
				if ($tfaFail['until']) {
					// Too many wrong codes: the user's login pauses, as after too many wrong passwords.
					include("../includes/connect.php");
					$loginHelp = 1;
					login($regnskab, $brugernavn, login_throttle_message('paused', $tfaLang, $tfaFail['until']));
					exit;
				}
				$tfaError = $tfaLive ? 'wrong' : 'expired';
			}
		}
		if ($tfaPassed) {
			if (!$tfaRemembered) {
				// A code works once.
				$tfaState['code'] = '';
				$tfaState['expire'] = 0;
				twofactor_save_state((int) $userId, $tfaState);
			}
			$_SESSION['twofactor_ok'] = array('db' => $db, 'uid' => (int) $userId, 'at' => $tfaRemembered ? (int) $tfaPassedBefore['at'] : $tfaNow);
			unset($_SESSION['twofactor_pending']);
		} else {
			if ($tfaLive && $tfaWantsNew && $tfaNow - (int) $tfaState['sent'][$tfaMethod] < TWOFACTOR_RESEND_WAIT) {
				// A code went out this way a moment ago: no new one yet (a text message costs the ledger money).
				$tfaNotice = 'wait';
				$tfaMethod = twofactor_pick($tfaMethods, $tfaUser['preferred'], $tfaState['method']);
			} elseif (!$tfaLive || $tfaWantsNew) {
				$tfaNew = twofactor_new_code();
				$tfaBrowserSessionId = $s_id;
				if ($tfaMethod === 'sms') {
					// send_sms() reads the ledger from the session's row in online (through includes/online.php, by the
					// global $s_id), so the row is there while the message is sent and is removed again below. It is
					// written under a key no browser can send (session ids have no ':', #1236), so no page accepts it,
					// even should the request die before the row is removed as the request ends.
					$s_id = '2fa:' . bin2hex(random_bytes(14));
					register_shutdown_function(function () use ($s_id) {
						try {
							db_modify("delete from online where session_id = '$s_id'", __FILE__ . " linje " . __LINE__, true);
						} catch (Throwable $error) {
							// Nothing more to do here: no browser can send the key, and old rows are cleaned up at login.
						}
					});
					$qtxt = "insert into online (session_id, brugernavn, db, dbuser, rettigheder, logtime, language_id) values ";
					$qtxt.= "('$s_id', '" . db_escape_string($brugernavn) . "', '$db', '$dbuser', '" . db_escape_string((string) $rettigheder) . "', '$unixtime', '" . (int) $languageId . "')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__, true);
					if ($regnskabsaar) {
						db_modify("update online set regnskabsaar = '" . (int) $regnskabsaar . "' where session_id = '$s_id'", __FILE__ . " linje " . __LINE__, true);
					}
				}
				$tfaSent = twofactor_send($tfaMethod, $tfaMethods[$tfaMethod], $tfaNew, $tfaLang, $tfaSendOutput);
				db_modify("delete from online where session_id = '$s_id'", __FILE__ . " linje " . __LINE__, true);
				$s_id = $tfaBrowserSessionId;
				if ($tfaSent) {
					$tfaState = array('expire' => $tfaNow + TWOFACTOR_TTL, 'code' => $tfaNew, 'method' => $tfaMethod, 'sent' => $tfaState['sent']);
					$tfaState['sent'][$tfaMethod] = $tfaNow;
					twofactor_save_state((int) $userId, $tfaState);
					$tfaNotice = ($tfaError === 'expired') ? 'expired' : ($tfaWantsNew ? 'new' : '');
					$tfaError = '';
				} else {
					$tfaError = 'sendfail';
				}
			}
			// The page is a document of its own: what this file has printed so far (its own head) is dropped.
			while (ob_get_level()) {
				ob_end_clean();
			}
			include(__DIR__ . "/tofaktor.php");
			exit;
		}
	}
}
# Check whether the user exsists

if ($userId) {
	$db_skriv_id=NULL;
		if (!isset($sqhost) || !isset($dbuser) || !isset($sqpass) || !isset($sqdb)) {
			$message = "Please check your credentials."; 
			// Safely encode the message using json_encode to prevent XSS
			echo "<script type='text/javascript'>
				alert(" . json_encode($message) . ");
					window.location.href = 'index.php';
				</script>";
    
			exit;
		}
		if ($db_type=='mysql') {
			if (!mysql_select_db("$sqdb")) die( "Unable to connect to MySQL");
		} elseif ($db_type=='mysqli') {
			if (!mysqli_select_db($connection,$sqdb)) die( "Unable to connect to MySQLi");
		} else {
			$connection = db_connect ("'$sqhost'", "'$dbuser'", "'$sqpass'", "'$sqdb'", __FILE__ . " linje " . __LINE__);
			if (!$connection) die( "Unable to connect to PostgreSQL");
		}	
		include("../includes/connect.php"); #20111105

	// "Log ud og fortsæt" from the user-limit question below. It runs for a user whose password (and two-factor
	// code) is right.
	if (isset($_POST['force_logout']) && isset($_POST['user_to_logout'])) {
		$user_to_logout = db_escape_string($_POST['user_to_logout']);
		$forcedLogoutOf = (string) $_POST['user_to_logout'];
		// Remove the selected user from online table
		$qtxt = "DELETE FROM online WHERE brugernavn = '$user_to_logout' AND db = '$db'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}

	# Get 2fa keys for SMS
	if (!empty($useSettings)) {
	$qtxt = "SELECT var_value FROM settings WHERE var_name='nexmo_api_key' AND var_grp='2fa'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if(isset($r["var_value"])) $nexmo_api_key = $r["var_value"]; //20240502 Checks first that it is set before assigning it
	

	$qtxt = "SELECT var_value FROM settings WHERE var_name='nexmo_api_secret' AND var_grp='2fa'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	if(isset($r["var_value"])) $nexmo_api_secret = $r["var_value"];
	}
	/* $userName = "revisor";
	db_connect ("$sqhost", "$squser", "$sqpass", "$db");
	$query = db_select("SELECT user_id FROM settings WHERE var_name = 'revisor' AND var_grp = 'system'", __FILE__ . " linje " . __LINE__);
	if ($r = db_fetch_array($query)) {
		$userId = $r['user_id'];
		$query = db_select("SELECT brugernavn FROM brugere WHERE id = '$userId'", __FILE__ . " linje " . __LINE__);
		if ($r = db_fetch_array($query)) {
			$userName = $r['brugernavn'];
		}
	} else {
		$userId = 0; // Default value if not found
	} */
	include("../includes/connect.php");
	if ($sqdb != $regnskab) {
		$udlob = time() - 14400; // 4 hours
		// if mysql or mysqli
		if($db_type == 'mysql' || $db_type == 'mysqli') {
			$query = db_select("SELECT COUNT(DISTINCT brugernavn) as user_count
			FROM online
			WHERE revisor != 1 AND " . maxUsersUserSessionCondition() . "
			AND db = '$db' AND brugernavn != '$userName'", __FILE__ . " linje " . __LINE__);
		}else{
			$query = db_select(
			"SELECT COUNT(DISTINCT brugernavn) as user_count 
			FROM online 
			WHERE db = '$db' AND revisor IS NOT true AND " . maxUsersUserSessionCondition() . " AND brugernavn != '$userName'",
			__FILE__ . " linje " . __LINE__
			);
		}

		$r = db_fetch_array($query);
		$y = (int) $r['user_count'];

		$bruger_max = 2; // Default value
		$q = db_select("SELECT brugerantal FROM regnskab WHERE db = '$db'", __FILE__ . " linje " . __LINE__);
		if ($r = db_fetch_array($q)) {
			$bruger_max = (int) $r['brugerantal'];
		}

		if($db_type == 'mysql' || $db_type == 'mysqli') {
			$query = db_select(
			"SELECT brugernavn, logtime 
			FROM online 
			WHERE db = '$db' 
			AND revisor != 1 AND " . maxUsersUserSessionCondition() . " AND brugernavn != '$userName'",
			__FILE__ . " linje " . __LINE__
			);
		}else{
			$query = db_select(
			"SELECT brugernavn, logtime 
			FROM online 
			WHERE db = '$db' 
			AND revisor IS NOT true AND " . maxUsersUserSessionCondition() . " AND brugernavn != '$userName'",
			__FILE__ . " linje " . __LINE__
			);
		}
		$activeUsers = [];
		while ($row = db_fetch_array($query)) {
			$activeUsers[] = $row['brugernavn'];
		}
		$activeUsers = implode(", ", $activeUsers);
		if ($bruger_max > 0 && $y >= $bruger_max) {
		?>
		<style>
		.force-logout-container {
			max-width: 400px;
			margin: 40px auto;
			padding: 20px;
			background: white;
			border-radius: 8px;
			box-shadow: 0 2px 4px rgba(0,0,0,0.1);
			font-family: Arial, sans-serif;
		}
		.force-logout-title {
			color: #333;
			font-size: 1.2em;
			margin-bottom: 20px;
			text-align: center;
		}
		.force-logout-info {
			color: #666;
			margin: 10px 0;
			text-align: center;
		}
		.force-logout-select {
			width: 100%;
			padding: 8px;
			margin: 10px 0;
			border: 1px solid #ddd;
			border-radius: 4px;
			background: #f8f8f8;
		}
		.force-logout-buttons {
			display: flex;
			justify-content: center;
			gap: 10px;
			margin-top: 20px;
		}
		.btn {
			padding: 8px 16px;
			border: none;
			border-radius: 4px;
			cursor: pointer;
			font-weight: 500;
			transition: background-color 0.2s;
		}
		.btn-primary {
			background: #007bff;
			color: white;
		}
		.btn-primary:hover {
			background: #0056b3;
		}
		.btn-secondary {
			background: #6c757d;
			color: white;
		}
		.btn-secondary:hover {
			background: #545b62;
		}
	</style>";
		<form method="POST" action="login.php">
			<input type="hidden" name="regnskab" value="<?= htmlspecialchars($regnskab) ?>">
			<input type="hidden" name="brugernavn" value="<?= htmlspecialchars($brugernavn) ?>">
			<input type="hidden" name="password" value="<?= htmlspecialchars($password) ?>">
			<input type="hidden" name="timestamp" value="<?= time() ?>">
			
			<div class="force-logout-container">
				<h2 class="force-logout-title"><?= sprintf(findtekst('8424|Max antal samtidige brugere (%s) er overskredet', $languageId), $bruger_max) ?></h2>
				
				<p class="force-logout-info"><?= findtekst('8425|Aktive brugere:', $languageId) ?> <?= htmlspecialchars($activeUsers) ?></p>
				
				<p class="force-logout-info"><?= findtekst('8426|Vælg en bruger at logge ud:', $languageId) ?></p>
				<select name="user_to_logout" class="force-logout-select">
					<?php
					if($db_type == 'mysql' || $db_type == 'mysqli') {
						$query = db_select(
						"SELECT brugernavn, logtime 
						FROM online 
						WHERE db = '$db' 
						AND revisor != 1 AND " . maxUsersUserSessionCondition() . " AND brugernavn != '$userName'",
						__FILE__ . " linje " . __LINE__
						);
					}else{
						$query = db_select(
							"SELECT brugernavn, logtime 
							FROM online 
							WHERE db = '$db' 
							AND revisor IS NOT true AND " . maxUsersUserSessionCondition() . " AND brugernavn != '$userName'",
							__FILE__ . " linje " . __LINE__
						);
					}
					while ($row = db_fetch_array($query)) {
						$last_active = ($db_type == 'mysql' || $db_type == 'mysqli') ? 
							date("H:i:s", strtotime($row['logtime'])) : 
							date("H:i:s", $row['logtime']);
						echo '<option value="' . htmlspecialchars($row['brugernavn']) . '">' 
							. htmlspecialchars($row['brugernavn']) . ' (' . findtekst('8427|Sidst aktiv', $languageId) . ': ' . $last_active . ')</option>';
					}
					?>
				</select>
				
				<div class="force-logout-buttons">
					<input type="submit" name="force_logout" value="<?= htmlspecialchars(findtekst('8428|Log ud og fortsæt', $languageId), ENT_QUOTES, $charset) ?>" class="btn btn-primary">
					<input type="button" value="<?= htmlspecialchars(findtekst('81|Afbryd', $languageId), ENT_QUOTES, $charset) ?>" onclick="window.location.href='index.php'" class="btn btn-secondary">
				</div>
			</div>
		</form>
		<?php
		exit;
			
		}

		$asIs = db_escape_string($brugernavn);
		$low = db_escape_string(strtolower(strtr($brugernavn, ['Æ'=>'æ','Ø'=>'ø','Å'=>'å','É'=>'é'])));
		$up  = db_escape_string(strtoupper(strtr($brugernavn, ['æ'=>'Æ','ø'=>'Ø','å'=>'Å','é'=>'É'])));

		$qtxt = "SELECT * FROM online 
				WHERE (brugernavn = '$asIs' OR lower(brugernavn) = '$low' OR upper(brugernavn) = '$up') 
				AND db = '$db' 
				AND session_id != '$s_id'";

		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		if ($r = db_fetch_array($q)) {
			$last_time = $r['logtime'];
			if (!$fortsaet && (time() - $last_time < 3600)) {
				online($regnskab, $db, $userId, $brugernavn, $password, $timestamp, $s_id, $languageId);
			} elseif (!$fortsaet) {
				$qtxt = "DELETE FROM online 
						WHERE (brugernavn = '$asIs' OR lower(brugernavn) = '$low' OR upper(brugernavn) = '$up') 
						AND db = '$db' 
						AND session_id != '$s_id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
	}
	$qtxt = "insert into online (session_id, brugernavn, db, dbuser, logtime,language_id) values ";
	$qtxt.= "('$s_id', '".db_escape_string($brugernavn)."', '$db', '$dbuser', '$unixtime','$languageId')";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	#	if (($regnskabsaar)&&($db)) {
#		$qtxt = "update online set rettigheder='$rettigheder', regnskabsaar='$regnskabsaar', language_id='$languageId' ";
#		$qtxt.= "where session_id = '$s_id'";
#	} else $qtxt = "update online set rettigheder='$rettigheder', language_id='$languageId' where session_id = '$s_id'";
	
	$qtxt = "SELECT * FROM INFORMATION_SCHEMA.COLUMNS ";
	$qtxt.= "WHERE table_name = 'online' AND column_name = 'rettigheder' ";
	$qtxt.= "AND DATA_TYPE = 'character varying' AND CHARACTER_MAXIMUM_LENGTH < 50";
	if (db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		$qtxt = "ALTER TABLE online ALTER COLUMN rettigheder type varchar(50)";
		db_modify($qtxt, __FILE__ . "linje" . __LINE__);
	}
	$qtxt = "update online set brugernavn = '". db_escape_string($brugernavn) ."', rettigheder='$rettigheder' ";
	if (($regnskabsaar)&&($db)) $qtxt.= ", regnskabsaar='$regnskabsaar'";
	if ($dbver > '4.0.4') $qtxt.= ", language_id='$languageId' ";
	$qtxt.= "where session_id = '$s_id'";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	if ($login=="cookie") {setcookie("saldi_std",$regnskab,time()+60*60*24*30);}
	include("../includes/online.php"); #20111105
	include_once("../includes/permissions.php");
	// Logged in: the note that the two-factor code was given has done its job (see the two-factor step above).
	unset($_SESSION['twofactor_ok']);
	if (function_exists('audit_log')) {
		audit_log('login.success', $db, 'session', (string) $db);
		if (!empty($forcedLogoutOf)) {
			audit_log('session.forced_logout', $brugernavn . ' -> ' . $forcedLogoutOf, 'session', (string) $db);
		}
	}
	if (!$regnskabsaar && $db != $sqdb) $regnskabsaar = if_isset($regnaar, '');

	// Logged in (and past the two-factor step): the count of wrong attempts for this user is gone.
	if (function_exists('login_throttle_success')) login_throttle_success($throttleRegnskab, $throttleUser);
	if ($post_max && $db!=$sqdb) {
		$r=db_fetch_array(db_select("select box6 from grupper where art = 'RA' and kodenr = '".(int)$regnskabsaar."'",__FILE__ . " linje " . __LINE__));
		$post_antal=$r['box6']*1;
#		if (($sqdb=="saldi" || $sqdb=="gratis" || $sqdb=="udvikling") && $post_max<=9000 && $post_max < $post_antal ) {
			$diff=$post_antal-$post_max;
			if ($sqdb=="gratis" && $post_antal>$post_max) {
				$alerttxt="Dit maksikale posteringsantal ($post_max) er overskredet.\\nDer er i alt foretaget $post_antal posteringer inden for de sidste 12 m&aring;neder.\\nDu kan bestille et professionelt regnskab p&aring; http://saldi.dk med hotline og automatisk \\nsikkerhedskopiering p&aring; hurtigere systemer, og let flytte hele dit regnskab dertil.\\nEller du kan kontakte DANOSOFT p&aring; tlf 4690 2208 og h&oslash;re om mulighederne for ekstra gratis posteringer.\\n";
			} elseif ($sqdb=="demo" && $post_antal>500) {
				$alerttxt="Dette system er beregnet til demonstration / selvstudie i Saldi og må ikke anvendes kommercielt\\n";
				$alerttxt.="Såfremt du ønsker at anvende systemet kommercielt bedes du venligst oprettet et regnekab på http://saldi.dk\\n";
				print "<BODY onLoad=\"javascript:alert('$alerttxt')\">";
			}
#		}
	}
} else $afbryd=1;
ob_end_flush();	//Sender det "bufferede" output afsted...
#################################################################### *XCK IER DWN 20211094
if(!isset($afbryd)){
	if (file_exists("$db.html")) print "<BODY onLoad=\"JavaScript:window.open('$db.html')\">";
	$db_skriv_id = NULL;
	$dbLocation = loginLocatorInstallation($_SERVER);
	
	applicationLogPutContents(
		'.ht_online.log',
		date("Y-m-d")." ".date("H:i:s")." ".getenv("remote_addr")." ".$s_id." ".$regnskab." ".$brugernavn."\n",
		true,
		(string)$db
	);
	if ($regnskab==$sqdb) {
		if ($dbver<$version) tjek4opdat($dbver,$version); #20130919
		print "<meta http-equiv=\"refresh\" content=\"0;URL=admin_menu.php\">";
		exit;
	} else {
		if ($fortsaet) {
			include("../includes/connect.php");
			db_modify("delete from online where brugernavn = '".db_escape_string($brugernavn)."' and db = '$db' and session_id != '$s_id'",__FILE__ . " linje " . __LINE__);
			include("../includes/online.php");
		}
		if (1==1) {
			// User email may come from the employee record; fall back to the authenticated user.
			if (empty($userMail) && $userId) {
				$mailRow = db_fetch_array(db_select("SELECT email FROM brugere WHERE id=" . (int) $userId, __FILE__ . " linje " . __LINE__));
				$userMail = ifset($mailRow, 'email', '');
			}
			$result = loginLocatorRequest(array(
				'action' => 'getDBlocation', 'globalId' => (int) if_isset($globalId, 0),
				'dbName' => $db, 'dbMail' => $mainMail, 'dbAlias' => $regnskab,
				'dbLocation' => $dbLocation, 'userId' => (int) $userId,
				'userName' => $brugernavn, 'userMail' => if_isset($userMail, '')
			));
			$locatorId = loginLocatorGlobalId($result, $db, (int) if_isset($globalId, 0));
			if ($locatorId && (empty($globalId) || (!$dbMail && $mainMail))) {
				$globalId = $locatorId;
				include(__DIR__ . '/../includes/connect.php');
				$qtxt = "UPDATE regnskab SET global_id=" . (int) $globalId . ", email='" . db_escape_string($mainMail) . "' WHERE id=" . (int) $db_id;
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				include(__DIR__ . '/../includes/online.php');
			}
			if (!empty($globalId)) {
				$_SESSION['globalId']= $globalId; //20241202
				$qtxt = "select id, var_value from settings where var_grp = 'globals' and var_name = 'globalId'"; 
				if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
					if ($r['var_value'] != $globalId) {
						db_modify("update settings set var_value = '$globalId' where id = '$r[id]'",__FILE__ . " linje " . __LINE__);
					}
				} else {
					$qtxt="insert into settings (var_grp,var_name,var_value,var_description,user_id) values ";
					$qtxt.="('globals','globalId','$globalId','unique global account Id','0')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
		}
		// if (substr($rettigheder,5,1)=='1') include("../debitor/rykkertjek.php"); #20262707
		# Lager status mail
		if (file_exists("../lager/lagerstatusmail.php")) {
			$email = get_settings_value("mail", "lagerstatus", "");
			if ($email) include("../lager/lagerstatusmail.php");
		}
		transtjek();
		}
		if (file_exists("../utils/rotary_addrsync.php") && is_numeric($regnskab) && !file_exists("../temp/$db/rotary_addrsync.txt")) {
			include("../utils/rotary_addrsync.php");
		}
		if (file_exists("../includes/betweenUpdates.php")) {
			include("../includes/betweenUpdates.php");
		}
		// SST-1113: activity log rows a restore kept in a file because the restored ledger had no audit_log, now that the update made it
		include_once(__DIR__ . "/../includes/restoreLogKept.php");
		restore_log_import_kept(__DIR__ . "/../temp/$db");
		hent_shop_ordrer(0,'');
if (!$sag_rettigheder && !$rettigheder && $brugernavn == 'kds?') print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/kds/\">";
if (!$sag_rettigheder&&$rettigheder) {

		print "<meta http-equiv=\"refresh\" content=\"0;URL=../index/menu.php\">";
	}	elseif (substr($sag_rettigheder,2,1)) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../sager/sager.php\">";
	} elseif (substr($sag_rettigheder,0,1)) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../sager/loen.php\">";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=index.php\">";
	}
} else {
	login_audit('login.failed', (string) $brugernavn, '');
	include("../includes/connect.php");
	db_modify("delete from online where session_id='$s_id'",__FILE__ . " linje " . __LINE__);
	include("../includes/std_func.php");
	// The answer comes at once. From the third wrong attempt it says how many are left, and after the fifth the user's
	// login pauses (includes/loginThrottle.php). An attempt made during a pause is not counted.
	if (!empty($tmpCodeExpired)) {
		// The temporary password was the right one, but too old. Not a guess, so it is not counted.
		$fejltxt = findtekst('8430|Midlertidig adgangskode udløbet', $languageId);
	} elseif (!empty($throttlePausedUntil)) {
		$fejltxt = login_throttle_message('paused', $throttleLang, $throttlePausedUntil);
	} elseif (function_exists('login_throttle_fail')) {
		$throttleResult = login_throttle_fail($throttleRegnskab, $throttleUser, $throttleIp);
		$fejltxt = $throttleResult['until'] ? login_throttle_message('paused', $throttleLang, $throttleResult['until']) : login_throttle_message('wrong', $throttleLang, $throttleResult['remaining']);
	} else {
		$fejltxt = findtekst('8421|Fejl i brugernavn eller adgangskode', $languageId);
	}
	$loginHelp = 1;
	login($regnskab,$brugernavn,$fejltxt);
#	print "<meta http-equiv=\"refresh\" content=\"0;URL=index.php?regnskab=".htmlentities($regnskab,ENT_COMPAT,$charset)."&navn=".htmlentities($brugernavn,ENT_COMPAT,$charset)."\">";
	exit;
}

/**
 * Audit entry for a refused login (roles stage 2, §7.1), written to the company database the
 * connection points at. Never the password or a code.
 */
function login_audit($handling, $attemptedName, $userId) {
	global $db, $sqdb;
	if (!$db || $db == $sqdb) return;
	include_once("../includes/permissions.php");
	if (function_exists('audit_log')) {
		audit_log($handling, 'brugernavn: ' . mb_substr((string) $attemptedName, 0, 80), $userId !== '' ? 'bruger' : '', (string) $userId, 'login');
	}
}

/**
 * Ask whether to continue when the user already has an active session, or send a wrong password
 * back to the login page. Prints the form and ends the request.
 *
 * @param string $regnskab   Account name from the login form.
 * @param string $db         Database of the account.
 * @param int    $userId     Id of the user in brugere.
 * @param string $brugernavn Username.
 * @param string $password   Password from the login form, posted again when the user continues.
 * @param string $timestamp  Timestamp from the login form.
 * @param string $s_id       Session id of this login.
 * @param int    $languageId Language of the texts (1 Danish, 2 English, 3 Norwegian), chosen on the login page.
 *
 * @return void
 */
function online($regnskab,$db,$userId,$brugernavn,$password,$timestamp,$s_id,$languageId) {
	global $charset;
	global $sqhost,$squser,$sqpass;
	global $dbuser,$dbpass,$db_type;
	global $nonce;
	if (!$dbuser) $dbuser = $squser;
	if (!$dbpass) $dbpass = $sqpass;
	if (isset($_POST['vent'])) { #20250325
		if (strlen($_POST['vent']) > 80) {
			// Sanitize the message by encoding any special characters
			$message = htmlspecialchars("Input for vent is too long.", ENT_QUOTES, 'UTF-8');
			echo "<script nonce='{$nonce}'>alert('$message');</script>";
		
			echo "<script nonce='{$nonce}'>window.location.href = 'index.php';</script>";
			exit;
		}
		$vent = htmlspecialchars($_POST['vent'], ENT_QUOTES, 'UTF-8'); 
	}

	if ($db_type=='mysql') {
		if (!mysql_select_db("$db")) die( "Unable to connect to MySQL"); #20170911
	} else {
		$connection = db_connect ("'$sqhost'", "'$dbuser'", "'$dbpass'", "'$db'", __FILE__ . " linje " . __LINE__);
		if (!$connection) die( "Unable to connect to PostgreSQL");
	}
	$r=db_fetch_array(db_select("select * from brugere where brugernavn='".db_escape_string($brugernavn)."'",__FILE__ . " linje " . __LINE__));
	$pw1=md5($password);
	$pw2=saldikrypt($r['id'],$password);
	if ($r['kode']==$pw1 || $r['kode']==$pw2) $pw_ok=1;
	else $pw_ok=0;
	// The temporary password from Glemt adgangskode is accepted here as in the login above: a user who was logged
	// in somewhere else got "Fejl i brugernavn eller adgangskode" on the way in with it.
	if (!$pw_ok && !empty($r['tmp_kode'])) {
		include_once("../includes/tmpCode.php");
		if (tmp_code_check($r['tmp_kode'], 'reset', (string) $password) == 'ok') $pw_ok=1;
	}
	if ($pw_ok) {
		print "<FORM METHOD=POST NAME=\"login\" ACTION=\"login.php\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"regnskab\" VALUE=\"$regnskab\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"brugernavn\" VALUE=\"$brugernavn\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"password\" VALUE=\"" . htmlspecialchars((string) $password, ENT_QUOTES | ENT_SUBSTITUTE, $charset ?: 'UTF-8') . "\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"timestamp\" VALUE=\"$timestamp\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"vent\" VALUE=\"$vent\">";
		print "<table width=50% align=center border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
		print "<tr><td colspan=\"2\" align=\"center\" valign=\"center\"> <big><b>" . sprintf(findtekst('8422|Brugeren %s er allerede logget ind.', $languageId), "<i>$brugernavn</i>") . "</b></big></td></tr>";
		print "<tr><td colspan=\"2\" align=\"center\"> <big><b>" . findtekst('8423|Vil du fortsætte?', $languageId) . "</b></big></td></tr>";
		print "<tr>";
		print "<tr><td><br></td></tr>";
		print "<tr><td><br></td></tr>";
		print "<tr><td><br></td></tr>";
		print "<td align=\"center\"><INPUT TYPE=\"submit\" name=\"afbryd\" VALUE=\"" . htmlspecialchars(findtekst('81|Afbryd', $languageId), ENT_QUOTES, $charset) . "\"></td>";
		print "<td align=\"center\"><INPUT TYPE=\"submit\" name=\"fortsaet\" VALUE=\"" . htmlspecialchars(findtekst('1991|Fortsæt', $languageId), ENT_QUOTES, $charset) . "\"></td>";
		print "</tr>";
	} else {
		print "<FORM METHOD=POST NAME=\"login\" ACTION=\"index.php\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"regnskab\" VALUE=\"$regnskab\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"brugernavn\" VALUE=\"$brugernavn\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"password\" VALUE=\"" . htmlspecialchars((string) $password, ENT_QUOTES | ENT_SUBSTITUTE, $charset ?: 'UTF-8') . "\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"timestamp\" VALUE=\"$timestamp\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"vent\" VALUE=\"$vent\">";
		print "<INPUT TYPE=\"hidden\" NAME=\"fejltxt\" VALUE=\"" . htmlspecialchars(findtekst('8421|Fejl i brugernavn eller adgangskode', $languageId), ENT_QUOTES, $charset) . "\">";
#		print "<tr><td colspan=\"2\" align=\"center\" valign=\"center\"> <big><b>Fejl i brugernavn eller adgangskode</b></big></td></tr>";
#		print "<tr>";
#		print "<tr><td><br></td></tr>";
#		print "<tr><td><br></td></tr>";
#		print "<td align=\"center\"><INPUT TYPE=\"submit\" name=\"afbryd\" VALUE=\"Ok\"></td>";
#		print "</tr>";
		print "<body onload=\"document.login.submit()\">\n";
		print "</FORM>";
	}
	exit;
}

function login($regnskab,$brugernavn,$fejltxt) {

	$timestamp = time(); //unix timestamp
	global	$charset;
	global 	$nonce;
	$regnskab = isset($regnskab) ? sanitize_input(htmlspecialchars($regnskab, ENT_COMPAT, $charset), 60) : null;
	$brugernavn = isset($brugernavn) ? sanitize_input(htmlspecialchars($brugernavn, ENT_COMPAT, $charset)) : null;
	$fejltxt = isset($fejltxt) ? sanitize_input(htmlspecialchars($fejltxt, ENT_COMPAT, 'UTF-8')) : null;



	if (isset($_POST['vent'])) { #20250314
		if (strlen($_POST['vent']) > 80) {
			// Sanitize the message by encoding any special characters
			$message = htmlspecialchars("Input for vent is too long.", ENT_QUOTES, 'UTF-8');
			echo "<script nonce='{$nonce}'>alert('$message');</script>";
		
			echo "<script nonce='{$nonce}'>window.location.href = 'index.php';</script>";
        	exit;
		}
		$vent = htmlspecialchars($_POST['vent'], ENT_QUOTES, 'UTF-8'); 
	}
	// Failed logins are counted in includes/loginThrottle.php. The form field vent is sent empty, for an older login
	// page on another server.
	$vent = '';
	print "<form name=\"login\" action=\"index.php\" method=\"POST\">\n";
	if (!empty($GLOBALS['loginHelp'])) print "<input type=\"hidden\" name=\"loginhelp\" value=\"1\">\n";
	print "<input type=\"hidden\" name=\"regnskab\" value=\"$regnskab\">\n";
	print "<input type=\"hidden\" name=\"brugernavn\" value=\"$brugernavn\">\n";
	print "<input type=\"hidden\" name=\"fejltxt\" value=\"$fejltxt\">\n";
	print "<input type=\"hidden\" name=\"timestamp\" value=\"$timestamp\">\n";
	print "<input type=\"hidden\" name=\"vent\" value=\"$vent\">\n";
	print "</form>\n";
#	exit;
	print "<body onload=\"document.login.submit()\">\n";
	#print "<meta http-equiv=\"refresh\" content=\"0;url=index.php?regnskab=$regnskab&navn=$brugernavn\">";
	exit;
	global $charset;
	global $version;

	include("../includes/std_func.php");

		

		// Sanitize
		if (isset($_GET['navn'])) {
			$navn = sanitize_input(htmlspecialchars($_GET['navn'], ENT_COMPAT, $charset));
		}

		if (isset($_GET['brugernavn'])) {
			$brugernavn = sanitize_input(htmlspecialchars($_GET['brugernavn'], ENT_COMPAT, $charset));
		}

		if (isset($_GET['regnskab'])) {
			$regnskab = sanitize_input(htmlspecialchars($_GET['regnskab'], ENT_COMPAT, $charset), 60);
		}

		if (isset($_GET['tlf'])) {
			$tlf = sanitize_input($_GET['tlf']);
		}
		
	if (isset($brug_timestamp)) {
		?>
		<script language="javascript" type="text/javascript" src="../javascript/md5.js"></script>

		<script language="javascript" type="text/javascript">
			function handleLogin (loginForm) {
				var inputTimestamp = loginForm.timestamp.value;
				var inputPassword = loginForm.password.value;

				loginForm.password.value = hex_md5(inputTimestamp+hex_md5(inputPassword));
				return true;
			}
		</script>
		<?php
	}
#	if ($db_encode=="UTF8") $charset="UTF-8";
#	else $charset="ISO-8859-1";
	if (file_exists("../doc/vejledning.pdf")) $vejledning="../doc/vejledning.pdf";
	else $vejledning="http://saldi.dk/dok/komigang.html";

	PRINT "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\">\n
	<html>\n
	<head><title>$title</title>";
	if ($css) PRINT "<link rel=\"stylesheet\" type=\"text/css\" href=\"$css\">";
	print "<meta http-equiv=\"content-type\" content=\"text/html; charset=$charset\"></head>\n";
	print "<body><table style=\"width:100%;height:100%;\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";# Tabel 1 ->
	print "<tr><td align=\"center\" valign=\"top\">";
	print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>"; #Tabel 1.1 ->
	print "<tr><td  style=\"border: 1px solid rgb(180, 180, 255);padding: 0pt 0pt 1px;background:url(../img/grey1.gif);\" width=\"45%\"> Ver $version</td>";
	print "<td style=\"border: 1px solid rgb(180, 180, 255);padding: 0pt 0pt 1px;;background:url(../img/grey1.gif)\" width=\"10%\" align = \"center\"> <a href=\"$vejledning\" target=\"_blank\">Vejledning</a></td>\n";
	print "<td style=\"border: 1px solid rgb(180, 180, 255);padding: 0pt 0pt 1px;;background:url(../img/grey1.gif)\" width=\"45%\" align = \"right\">&nbsp;</td></tr>\n";
	print "</tbody></table></td></tr><tr><td align=\"center\" valign=\"middle\">\n"; # <- tabel 1.1 slut
	print "<table width=\"350\" align=\"center\" border=\"5\" cellspacing=\"5\" cellpadding=\"5\"><tbody>"; # tabel 1.2 ->
	print "<tr><td><FORM name=\"login\" METHOD=\"POST\" ACTION=\"login.php\" onSubmit=\"return handleLogin(this);\"><table width=\"100%\" align=center border=\"0\" cellspacing=\"0\" cellpadding=\"1\"><tbody>"; # tabel 1.2.1 ->

	if (isset($mastername)&&$mastername) $tmp="<big><big><big><b>$mastername</b></big></big></big>";   
	elseif (strpos($_SERVER['PHP_SELF'],"beta")) $tmp="<big><big><big><b>!!! BETA !!!</b></big></big></big>";
	else $tmp="<big><big><big><b>SALDI</b></big></big></big>";
	print "<tr><td colspan=\"2\">";
	print "<table width=\"100%\"><tbody><tr><td width=\"10%\">"; # tabel 1.2.1.1 ->
	print "";
	if (file_exists("../img/logo.png")) print "<img style=\"border:0px solid;width:50px;heigth:50px\" alt=\"\" src=\"../img/logo.png\">";
	print "</td><td width=\"80%\" align=\"center\">$tmp</td><td width=\"10%\" align=\"right\">";
	if (file_exists("../img/logo.png")) print "<img style=\"border:0px solid;width:50px;heigth:50px\" alt=\"\" src=\"../img/logo.png\"></td></tr>\n";
	print "</tbody></table></td></tr>"; # <- tabel 1.2.1.1
	print "<tr><td colspan=\"2\"><hr></td></tr>\n";
	print "<tr><td>".findtekst(322,$sprog_id)."</td>";
	print "<td width=\"2%\">";
	if ($login=="dropdown") {
		print "<select name=regnskab>";
		$query = db_select("select regnskab from regnskab order by regnskab asc",__FILE__ . " linje " . __LINE__);
		if (db_num_rows($query)==0)	{
			print "<option>Ingen regnskaber oprettet</option>";
			} else {
				while ($r = db_fetch_array($query))
				print "<option>".$r['regnskab']."</option>";
				print "</select>";
		}
	}
	if (($login=="cookie")&&(!$navn)){
		if (isset($_COOKIE['saldi_regnskab'])) {
			$regnskab=$_COOKIE['saldi_regnskab'];
		}
	}
	print "<input class=\"inputbox\" style=\"width:160px\" type=\"TEXT\" NAME=\"regnskab\" value=\"$regnskab\">";
	print "</tr><tr><td>".findtekst(323,$sprog_id)."</td><td><INPUT class=\"inputbox\" style=\"width:160px\" TYPE=\"TEXT\" NAME=\"login\" value=\"$navn\"></td></tr>\n";
	print "<tr><td>".findtekst(324,$sprog_id)."</td>";
	print	"<td><INPUT class=\"inputbox\" style=\"width:160px\" TYPE=\"password\" NAME=\"password\" value=\"$kode\"></td></tr>\n";
	print "<tr><td colspan=\"2\" align=\"center\"><br></td></tr>\n";
	print "<tr><td colspan=\"2\" align=\"center\"><input type=\"submit\" name=\"pwtjek\" value=\"Login\"></td></tr>\n";
	if (isset($mastername) && strtolower($mastername)=='rotary') {
		print "<tr><td colspan=\"2\" align=center>".findtekst(325,$sprog_id)."</td></tr>\n";
	}
	print "</tbody></table><INPUT TYPE=\"HIDDEN\" name=\"timestamp\" value=\"".date("U")."\"></FORM></td></tr>\n"; # <- tabel 1.2.1
	print	"</tbody></table></td></tr>\n"; # <- tabel 1.2
#	print "<tr><td align=\"center\" valign=\"bottom\">";
#	print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody><tr>"; # tabel 1.3 ->
#	print "<td width=\"20%\" style=\"border: 1px solid rgb(180, 180, 255);padding: 0pt 0pt 1px;background:url(../img/grey1.gif);\" align=\"left\">&nbsp;Copyright&nbsp;&copy;&nbsp;2003-2012&nbsp;DANOSOFT&nbsp;ApS</td>";
#	print "<td width=\"60%\" style=\"border: 1px solid rgb(180, 180, 255);padding: 0pt 0pt 1px;background:url(../img/grey1.gif);\" align=\"center\">Et <a href=\"http://saldi.dk\" target=\"blank\">SALDI</a> regnskab</td>";
#	print "<td width=\"20%\" style=\"border: 1px solid rgb(180, 180, 255);padding: 0pt 0pt 1px;background:url(../img/grey1.gif);\" align=\"left\"><br></td>";
#	print "</tr></tbody></table>"; # <- tabel 1.3
#	print "</td></tr>\n";
#	print "</tbody></table>"; # <- tabel 1
	if (!isset($_COOKIE['saldi_std'])) {
		print "<script language=\"javascript\" type=\"text/javascript\">";
		print "document.login.regnskab.focus();";
		print "</script>";
	} else {
		print "<script language=\"javascript\" type=\"text/javascript\">";
		print "document.login.login.focus();";
		print "</script>";
	}
}

?>