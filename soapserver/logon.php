<?php
// #----------------- soapserver/logon.php -----ver 5.1.1---- 2026.12.16 ----------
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
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261127 CDX/NTR Write SOAP login audit entries to private application log storage.
// 20261127 CDX/NTR Scope SOAP login logging to this installation's database folder.
// 20261215 CL/MMR MB-232 The account, user name and session id are escaped in the SQL.
//                 The password is checked in the company database first, and only a right password writes the session row, with the user's rights and fiscal year.
// 20261216 CL/MMR MB-232 Review: a closed account, a closed user and a client address outside the user's IP limit are refused before the session row is written, with an error answer.
//                 A password stored with saldikrypt() is accepted too, as on the web and REST logins.
//                 $db_type from connect.php is global, as the database helpers read it.
ini_set("soap.wsdl_cache_enabled", "1");

function logon($string) {
	@session_start();
	$s_id=session_id();
	list($regnskab,$brugernavn,$password)=array_pad(explode(chr(9),(string)$string),3,'');
	$unixtime=date("U");
	require_once __DIR__ . '/../includes/db_query.php';
	require_once __DIR__ . '/../includes/applicationLog.php';
	// Set by includes/connect.php below. The database helpers in includes/db_query.php read the engine as a global,
	// so it is global here too; the connection settings stay local.
	global $db_type;
	/**
	 * Set by includes/connect.php, included here inside the function, so they are local to logon():
	 * @var string $sqhost
	 * @var string $squser
	 * @var string $sqpass
	 */
	include(__DIR__ . '/../includes/connect.php');
	include_once(__DIR__ . '/../includes/std_func.php'); // saldikrypt() and ifset()
	include_once(__DIR__ . '/../includes/stdFunc/userIpAllowed.php'); // the IP limit check of the web and REST logins
	$sIdSql = db_escape_string($s_id);
	db_modify("delete from online where session_id = '$sIdSql'",__FILE__ . " linje " . __LINE__);
	$qtxt = "select * from regnskab where regnskab = '" . db_escape_string($regnskab) . "'";
	if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		if (ifset($r, 'lukket') == 'on') {
			$return="1".chr(9)."Financial report is closed";
		} elseif ($db = trim($r['db'])) {
			// The user is checked in the company database before the session row is written in the master database,
			// as the web and REST logins check it: the password (md5() or saldikrypt()), a closed user and the IP limit.
			$connection = db_connect($sqhost,$squser,$sqpass,$db);
			if ($connection && db_select_database($connection,$db)) {
				$brugernavnSql = db_escape_string($brugernavn);
				$user = NULL;
				$q = db_select("select * from brugere where brugernavn = '$brugernavnSql' order by id",__FILE__ . " linje " . __LINE__);
				while (!$user && ($row = db_fetch_array($q))) {
					$kode = (string)$row['kode'];
					if ($kode !== '' && ($kode === md5($password) || $kode === saldikrypt($row['id'], $password))) {
						$user = $row;
					}
				}
				include(__DIR__ . '/../includes/connect.php'); // back to the master database
				if (!$user || in_array(ifset($user, 'status'), array('f', false, '0', 0), true)) {
					$return="1".chr(9)."Username or password error";
				} elseif (!user_ip_allowed(ifset($user, 'ip_address'), (string)ifset($_SERVER, 'REMOTE_ADDR', ''))) {
					$return="1".chr(9)."IP address not approved";
				} else {
					$rettigheder = trim((string)$user['rettigheder']);
					$regnskabsaar = (int)$user['regnskabsaar'];
					$qtxt = "insert into online (session_id, brugernavn, db, dbuser, rettigheder, regnskabsaar) values ";
					$qtxt.= "('$sIdSql', '$brugernavnSql', '" . db_escape_string($db) . "', '" . db_escape_string($squser) . "', ";
					$qtxt.= "'" . db_escape_string($rettigheder) . "', '$regnskabsaar')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$permission_key = 'any';
					include(__DIR__ . '/../includes/online.php');
					include(__DIR__ . '/../includes/connect.php');
					applicationLogPutContents(
						'.ht_' . rawurlencode((string)$db) . '.log',
						"-- ".$brugernavn." ".date("Y-m-d H:i:s").": OK jeg er inde ".$s_id."\n",
						true,
						(string)$db
					);
					$return='0'.chr(9).$s_id;
				}	
			} else $return="1".chr(9)."Connection to database failed";
		} else $return="1".chr(9)."Unknown finacial report";
	} else return $return="1".chr(9)."Unknown finacial report";
	return ($return);
}
$server = new SoapServer("logon.wsdl");
$server->addFunction("logon");
$server->handle();
?>
