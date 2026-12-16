<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- mysale/mysale.php -----ver 5.1.1 ----2026-12-16--------------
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
// 20200617 PHR Design issues
// 20200702 PHR Looking in 'labels' for 'minpris'
// 20200924 MSC Datepicker
// 20200930 PHR Addad 'delete from online' 
// 20201001 MSC Datepicker ver 2
// 20201223 PHR Added sort option 
// 20210503 PHR	Added password option.
// 20210505 PHR Password cookie set if referer is develop/debitor/debitor.php
// 20210829 PHR	varoius minor changes
// 20210901 LOE to manage users via IPs
// 20210906 PHR	changes MyTmpPass.dat to .ht_MyTmpPass to avoid display in browser
// 20220212 PHR Updated password handling and replaced cookies with session vars
// 20220530 PHR resetPW was newer hit and no mail sent. Added '&& !$resetPW' to if ($account)  
// 20230311 PHR Various updates according to PHP8 
// 20230918 PHR Check if db exists 
// 20260915 CDX/PHR Resolve the shop from a logged-in Saldi session before customer lookup.
// 20260915 CDX/PHR Customer logout returns to customer-number entry and preserves the staff session.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261105 CL/LH Every sign-in records the regnskab with the customer (mySaleSignIn()).
//                The password is skipped only for a session signed in as that customer of that regnskab (mySaleSignedInAs()), not for the same customer id at another shop.
//                A temporary code signs in the customer number and regnskab of the recovery row it matches, not the regnskab of the file's last row or another customer with the same e-mail.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261214 CL/MMR MB-210: Glemt kode escapes the posted e-mail and account number in the customer lookup.
//                 The regnskab check and the online clean-up escape the regnskab name from the link.
//                 The sign-in link's hex loop has its own counter, so the clean-up after a mail removes the regnskab's online row instead of reading past the list.
//                 PHPMailer is loaded by __DIR__ and only when not loaded yet; the includes in the touched blocks use __DIR__.
// 20261215 CL/MMR MB-210 review: Glemt kode looks up only a numeric customer number, the only kind the sign-in accepts (is_numeric() on the link's number), so no code is mailed for a link that cannot sign in.
// 20261216 CL/MMR MB-210 review 2: Glemt kode's popups (mail sent, send failed, no match) print the typed e-mail and number through jsString(), so an apostrophe no longer breaks the popup's script.
@session_start();
$s_id=session_id();
header('Cache-Control: no-store, private');
require_once(__DIR__ . '/shopLookup.php');

if (($_POST['action'] ?? '') === 'logout_customer') {
	$logoutToken = $_POST['logoutToken'] ?? null;
	if (!mySaleCustomerLogout($_SESSION, $logoutToken)) {
		http_response_code(403);
		echo 'Sessionen er ændret. Genindlæs siden og prøv igen.';
		exit;
	}
	include(__DIR__ . '/../includes/connect.php');
	mySaleRemoveCustomerSession($s_id);
	setcookie('mylabel', '', time() - 3600, '/');
	header('Location: mysale.php', true, 303);
	exit;
}

if (empty($_GET['id']) && empty($_GET['tmpcode'])) {
	$sessionCookie = $_COOKIE[session_name()] ?? null;
	if (!is_string($sessionCookie) || $sessionCookie !== $s_id) {
		header('Location: ../index/index.php', true, 303);
		exit;
	}
	$customerNumber = is_string($_POST['kundenummer'] ?? null) ? trim($_POST['kundenummer']) : '';
	include(__DIR__ . '/../includes/connect.php');
	$lookup = mySaleShopLookup($s_id, $customerNumber, $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'],
		function ($tenant) use ($sqhost, $squser, $sqpass, &$db) {
			$db = $tenant;
			return db_connect($sqhost, $squser, $sqpass, $tenant);
		});
	if ($lookup['redirect'] !== '') {
		header('Location: ' . $lookup['redirect'], true, 303);
		exit;
	}
	mySaleShopLookupForm($customerNumber, $lookup);
	exit;
}

$accountId=$f=$t=$tmpcode=$s=NULL;
if (!isset($_SESSION['mySalePw'])) $_SESSION['mySalePw'] = NULL;
if (!isset($_SESSION['mySaleAcId'])) $_SESSION['mySaleAcId'] = NULL;

$quickpay = 1;

print "<html>";
print "	<head><title>Mit Salg</title><meta http-equiv='content-type' content='text/html; charset=UTF-8;'>
	<meta http-equiv='content-language' content='da'>
</head><body>";

if (!empty($_GET['id'])) {
	if (empty($_SESSION['mySaleLogoutToken'])) {
		$_SESSION['mySaleLogoutToken'] = bin2hex(random_bytes(32));
	}
	mySaleCustomerLogoutButton($_SESSION['mySaleLogoutToken']);
}

$menu = 'mySale';
if(isMobileDevice()) {
	$mobile=1;
	$css='../css/mysale_m.css';
} else {
	$mobile=0;
	$css='../css/mysale.css';
}
$medlem = $sort = $tilsalg = $tmp = '';

$showMySale = 1;
(isset($_GET['id']))?         $id=$_GET['id']:                  $id=NULL;
(isset($_GET['condition']))?  $condition=$_GET['condition']:    $condition=NULL;
(isset($_GET['newSort']))?    $newSort=$_GET['newSort']:        $newSort=NULL;
(isset($_GET['sort']))?       $sort=$_GET['sort']:              $sort=NULL;
(isset($_GET['editProfile']))?$editProfile=$_GET['editProfile']:$editProfile=NULL;
(isset($_GET['email']))?      $email=$_GET['email']:            $email=NULL;
(isset($_GET['tmpcode']))?    $tmpcode=$_GET['tmpcode']:        $tmpcode=NULL;
(isset($_POST['pw']))?        $pw=$_POST['pw']:                 $pw=NULL;
(isset($_POST['resetPW']))?   $resetPW=$_POST['resetPW']:       $resetPW=NULL;

#echo $_SERVER['REMOTE_ADDR'];
if ($tmpcode) {
	$tmp='';
	for ($x=0;$x<strlen($tmpcode);$x=$x+2) {
		$tmp.=chr(hexdec(substr($tmpcode,$x,2)));
	}
	list($email,$tmppw)=explode('|',$tmp);
	if ($email && $tmppw) {
#echo "$email && $tmppw<br>";
		$found = 0;
		$fp = fopen("../temp/.ht_MyTmpPass","r"); 
		while ($tmp = fgets($fp)) {	
#cho "$tmp<br>";
			list ($a,$b,$c,$d,$e) = explode (chr(9),$tmp);
#cho "$a<br>$b<br>$c<br>$d<br>";

			if ($a === $email && $b === $tmppw) {
				$found = 1;
#cho "Found $found<br>";
				if ($e <= date('U')+60*60) $found=2;
#cho "Found $found<br>";
				break; // $c and $d stay this row's: the regnskab and customer number the code was issued for
			}
		}
		if ($found == 1) alert('Midertidig kode udløbet');
		elseif ($found == 2) {	
			// resetPW (below) sent the code for customer number $d with this e-mail in regnskab $c.
			// Sign in that customer of that regnskab, not the e-mail's link at another shop or another customer's with the same e-mail.
			include ('../includes/connect.php');
			$tmpLinks = array();
			$qtxt = "select deb_id,link from mysale where email = '". db_escape_string($email) ."' and db = '". db_escape_string($c) ."'";
			$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) $tmpLinks[(int)$r['deb_id']] = $r['link'];
			$tmpAccountId = 0;
			if ($tmpLinks && ($tmpConnection = db_connect($sqhost, $squser, $sqpass, $c)) && db_select_database($tmpConnection, $c)) {
				$qtxt = "select id from adresser where lower(email) = '". db_escape_string($email) ."' and kontonr = '". db_escape_string($d) ."'";
				$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
				while (!$tmpAccountId && ($r = db_fetch_array($q))) {
					if (isset($tmpLinks[(int)$r['id']])) $tmpAccountId = (int)$r['id'];
				}
			}
			if ($tmpAccountId) {
				$id = $tmpLinks[$tmpAccountId];
				mySaleSignIn($_SESSION, $s_id, $tmpAccountId, $c);
				print "<meta http-equiv=\"refresh\" content=\"0;URL='mysale.php?id=$id&condition=$condition&editProfile=1'\">";
				exit;
			}
		}
	} else $_SESSION['mySaleDb'] = $_SESSION['mySaleAcId'] = $_SESSION['mySalePw'] = NULL;
}

if ($id) {
$link = $id;
	$tmp='';
	for ($x=0;$x<strlen($id);$x=$x+2) {
		$tmp.=chr(hexdec(substr($id,$x,2)));
#if ($_SERVER['REMOTE_ADDR'] == '87.62.100.183') echo  substr($id,$x,2) ." | ". chr(hexdec(substr($id,$x,2)))."<br>";
	}
	list($kto,$db,$ssl)=explode('@',$tmp);
	if (strpos($kto,"|")) list($accountId,$account)=explode('|',$kto);
	else $account=$kto;
}
#if ($_SERVER['REMOTE_ADDR'] == '87.62.100.183') echo "db $db<br>";

if (file_exists('redirect.php')) include ('redirect.php');
if ($id && !is_numeric($account)) {
#echo "$id <br> $tmp <br> $account - $kto - $db - $ssl" ;
	file_put_contents("../temp/mysaleError.txt","$id",FILE_APPEND);
	print "<center><br><br><br><br><b>Fejl i ID<br><br>Kontakt butikken for nyt ID</b>";
	exit;
}
if (!$accountId) $accountId = 0;
if (!$account)    $account = 0;
(isset($_POST['dateFrom']))?$from=$_POST['dateFrom']:$from=NULL;
(isset($_POST['dateTo']))?$to=$_POST['dateTo']:$to=NULL;
if (isset($_POST['condition'])) $condition=$_POST['condition'];

$accountId = (int)$accountId;
$totalPrice=$qty=$yourTotalPrice=0;
#cho __line__." connect<br>";	
include(__DIR__ . '/../includes/connect.php');
include(__DIR__ . '/../includes/std_func.php');
// revomoves leftover.
$logtime = date('U');
$tmp = $logtime - 10;
$qtxt = "select id from regnskab where db = '". db_escape_string($db) ."'"; #20230918
if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
	print "<center><br><br><br><br><b>Konto ikke fundet<br><br>Kontakt butikken.</b>";
	exit;
}
$qtxt = "delete from online where rettigheder = '0' and regnskabsaar = '0' and logtime < '". $logtime ."'";
db_modify($qtxt,__FILE__ . " linje " . __LINE__);
# 20260828 SST-743: staff access from debitor_kommission.php. Replaces the 20210505 referer bypass,
# which stopped matching when kommissionslisten left debitor/debitor.php and the link became
# cross-origin (browsers then send only the origin as referer). The list appends
# st=sha256(bizsys session id); accept it when it matches a logged-in staff session for the same db.
if (isset($_GET['st']) && $accountId && $db) {
	$st = strtolower(preg_replace('/[^A-Fa-f0-9]/','',$_GET['st']));
	if (strlen($st) == 64) {
		$qtxt = "select session_id from online where db = '". db_escape_string($db) ."' and rettigheder <> '0'";
		$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($rs=db_fetch_array($q)) {
			if (hash_equals(hash('sha256',(string)$rs['session_id']),$st)) {
				mySaleSignIn($_SESSION, $s_id, $accountId, $db);
				break;
			}
		}
	}
}
if ($account && !$resetPW) {
	setcookie("mylabel","$account|$db",time()-60,"/");
	$qtxt="SELECT column_name FROM information_schema.columns WHERE table_name='online' and column_name='sprog'";
	if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		db_modify("ALTER table online ADD column sprog varchar(10)",__FILE__ . " linje " . __LINE__);
	}
	$qtxt = "insert into online(session_id,brugernavn,db,dbuser,rettigheder,regnskabsaar,logtime,revisor,sprog)";
	$qtxt.= " values ";
	$qtxt.= "('$s_id','". db_escape_string($account) ."','". db_escape_string($db) ."','". db_escape_string($squser) ."',";
	$qtxt.= "'0',0,'". date('U') ."',FALSE,'1')";
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	$permission_key = 'any';
	include ('../includes/online.php');

	$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='ordrelinjer' and ";
	$qtxt.= "column_name = 'barcode'";
	if (!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		$qtxt = "ALTER TABLE ordrelinjer ADD COLUMN barcode varchar(20)";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}

	$lineColor = $bgcolor5;
	if(!isset($_SESSION['linkLog']) && $_SESSION['mySaleAcId'] != $accountId){
		$_SESSION['linkLog'] = 1;
		}
	($id && !mySaleSignedInAs($_SESSION, $s_id, $accountId, $db))?$askPW=1:$askPW=0;
	if ($askPW) {
		$qtxt="SELECT column_name FROM information_schema.columns WHERE table_name='adresser' and column_name='password'";
		if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			db_modify("ALTER table adresser ADD column password varchar(50)",__FILE__ . " linje " . __LINE__);
		}
		$qtxt = "select id,email,password from adresser where id = '$accountId'";
		if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			$accountId = $r['id'];
			$email     = $r['email'];
			$acPw      = $r['password'];
			if ($accountId && $db && $email && $link) {
				include ('../includes/connect.php');
				$qtxt = "select * from mysale where deb_id = '$accountId' and db ='$db'";
				if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
					if ($email != $r['email'] || $link != $r['link']) {
						$qtxt = "update mysale set email = '". db_escape_string($email) ."', link = '". db_escape_string($link) ."' where id = '$r[id]'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
				} else {
					$qtxt = "insert into mysale (deb_id,db,email,link) values ";
					$qtxt.= "('$accountId','$db','". db_escape_string($email) ."','". db_escape_string($link) ."')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			include ('../includes/online.php');
			}
			if ($acPw) {
				if ($pw && saldikrypt($accountId,$pw) == $acPw) {
					mySaleSignIn($_SESSION, $s_id, $accountId, $db);
					print "<meta http-equiv=\"refresh\" content=\"0;URL='mysale.php?id=$id'\">";
				} else {
					$askPW = 1;
					$_SESSION['mySaleDb'] = $_SESSION['mySaleAcId'] = $_SESSION['mySalePw'] = NULL;
				}
			} else {
				$askPW = 0;
				mySaleSignIn($_SESSION, $s_id, $accountId, $db);
			}
			if ($askPW) {
				askPW($accountId,$email,$mobile);
				$editProfile = $showMySale = NULL;
			}
		}
	}
} else {
	if ($_POST['email'] && $_POST['pw']) {
		include ('../includes/std_func.php');
		$email = strtolower($_POST['email']);
		$pw = $_POST['pw'];
			if ($resetPW) {
				$found=$x=0;
				if ($db) $databases[$x]=$db;
				else {
					$qtxt = "select db from mysale where lower (email) = '". db_escape_string($email) ."'";
#					$qtxt.= " && account_no = '". db_escape_string($pw) ."'";
					$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
					while ($r=db_fetch_array($q)) {
						$databases[$x]=$r['db'];
						$x++;
					}
				}
				$found=$x=0;
				while ($found == '0' && $x<count($databases)) {
					$qtxt = "insert into online(session_id,brugernavn,db,dbuser,rettigheder,regnskabsaar,logtime,revisor,sprog)";
					$qtxt.= " values ";
					$qtxt.= "('$s_id','". db_escape_string($email) ."','". db_escape_string($databases[$x]) ."','". db_escape_string($squser) ."',";
					$qtxt.= "'0',0,'". date('U') ."',FALSE,'1')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					include(__DIR__ . '/../includes/online.php');
					$qtxt = "select id,kontonr,firmanavn from adresser where lower(email) = '". db_escape_string($email) ."' and kontonr = '". db_escape_string($pw) ."'";
					// Only a number the sign-in accepts (is_numeric() on the link's number above): a code for any other could not sign in.
					$r2 = is_numeric($pw) ? db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)) : false;
					if ($r2) {
						$found=1;
						$data = '1234567890ABCDEFGHIJKLMNOPQRSTUVWXYZabcefghijklmnopqrstuvwxyz';
						$tmppw = substr(str_shuffle($data), 0, 8);
						$fp=fopen("../temp/.ht_MyTmpPass","a"); 
						fwrite($fp, $email.chr(9).$tmppw.chr(9).$databases[$x].chr(9).$r2['kontonr'].chr(9).date('U')."\n");
						fclose($fp);
						$hexcode = '';
						$txt = $email.'|'.$tmppw;
						for ($i=0;$i<strlen($txt);$i++) $hexcode.= dechex(ord(substr($txt,$i,1))); // $x is the regnskab's index, used below
						ini_set("include_path", ".:../phpmailer"); // where class.phpmailer.php finds its own files
						if (!class_exists('PHPMailer')) require(__DIR__ . '/../phpmailer/class.phpmailer.php'); // a test may have a stand-in loaded
						$subj = 'Glemt adgangskode til Mit Salg';
						$message = "Kære $r2[firmanavn],\n\n";
						$message.= "Nogen, måske dig?, har bestilt et midlertidigt login for konto $r2[kontonr] til 'Mit Salg'\n";
						$message.= "er det ikke dig, kan du ignorere denne mail, ellers kan du få adgang på nedenstående link\n\n";
						$message.= "https://".$_SERVER['SERVER_NAME'].$_SERVER['PHP_SELF']."?tmpcode=$hexcode\n\n";
						$message.= "Denner mail kan ikke besvares\n";
						$mail = new PHPMailer();
						$mail->IsSMTP();                                   // send via SMTP
						$mail->Host  = "localhost"; // SMTP servers
						$mail->SMTPAuth = false;     // turn on SMTP authentication
						$afsendermail='mysale@'.$_SERVER['SERVER_NAME'];
						$afsendernavn='Mit Salg';
						$mail->From  = $afsendermail;
						$mail->FromName = $afsendernavn;
						$mail->AddAddress($email);
						$mail->CharSet = 'UTF-8';
						$mail->Subject  =  "Login til 'Mit Salg'";
						$mail->Body     =  $message;
						// jsString() (includes/stdFunc/jsString.php, loaded by std_func.php): the typed e-mail may hold an apostrophe
						$popup = $mail->Send() ? array("Mail sent to ", $email, ", kundenr. ", $r2['kontonr']) : array("Fejl i afsendelse til ", $email, ", kundenr. ", $r2['kontonr']);
						print "<script type='text/javascript'>alert(" . jsString($popup) . ");</script>";
					}
#cho __line__." connect<br>";	
					include(__DIR__ . '/../includes/connect.php');
					$qtxt = "delete from online where session_id = '$s_id' and brugernavn = '". db_escape_string($email) ."' and db = '". db_escape_string($databases[$x]) ."'";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$x++;
				}
				if ($found == 0) print "<script type='text/javascript'>alert(" . jsString(array($email, " matcher ikke konto ", $pw)) . ");</script>";
				print "<meta http-equiv=\"refresh\" content=\"0;URL='mysale.php?id=$id&email=$email'\">";
				exit;
			} else {
#cho __line__." CSS $css<br>";
				$x=0;
				$qtxt = "select db from mysale where lower (email) = '". db_escape_string($email) ."'";
#cho __line__." $qtxt<br>";
				$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
				while ($r=db_fetch_array($q)) {
					$databases[$x]=$r['db'];
#cho __line__." $databases[$x]<br>";
					$x++;
				}
				$found = $x = '0';
				while ($found == '0' && $x<count($databases)) {
					$qtxt = "insert into online(session_id,brugernavn,db,dbuser,rettigheder,regnskabsaar,logtime,revisor,sprog)";
					$qtxt.= " values ";
					$qtxt.= "('$s_id','". db_escape_string($email) ."','". db_escape_string($databases[$x]) ."','". db_escape_string($squser) ."',";
					$qtxt.= "'0',0,'". date('U') ."',FALSE,'1')";
#cho __line__." $qtxt<br>";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
#cho __line__." CSS $css<br>";
#cho __line__." online<br>";	
					include ('../includes/online.php');
#cho __line__." CSS $css<br>";
					$found=0;
					$qtxt="SELECT column_name FROM information_schema.columns WHERE table_name='adresser' and column_name='password'";
#cho __line__." $qtxt<br>";
					if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
						db_modify("ALTER table adresser ADD column password varchar(50)",__FILE__ . " linje " . __LINE__);
					}
					$qtxt = "select id,kontonr,password from adresser where lower(email) = '". db_escape_string($email) ."'";
#cho __line__." $db $qtxt<br>";
					$q2 = db_select($qtxt,__FILE__ . " linje " . __LINE__);
					while ($r2=db_fetch_array($q2)) {
#cho __line__." $db $qtxt<br>";
					$encPw = saldikrypt($r2['id'],$pw);
#cho "$r2[id] -> $r2[password] == $encPw<br>";					
					if ($r2['password'] == $encPw) {
							$accountId = $r2['id'];
							$account   = $r2['kontonr'];
							$found     = $databases[$x];
						}
					}
#cho __line__." CSS $css<br>";
					
#cho __line__." $db $found<br>";
#cho __line__." connect<br>";	
					include ('../includes/connect.php');
					if ($found) {
						$qtxt = "select link from mysale where deb_id = '$accountId' and email = '$email' and db='$found'";
#						setcookie("mySalePw", $s_id,0,"/");
						mySaleSignIn($_SESSION, $s_id, $accountId, $found);
						$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
						if ($r=db_fetch_array($q)) {
							$link = $r['link'];
							list ($tmp,$id) = explode ('?id=',$link);
							for ($z=0;$z<strlen($id);$z=$z+2) $tmp.=chr(hexdec(substr($id,$z,2)));
							list($kto,$db,$ssl)=explode('@',$tmp);
							if (strpos($kto,"|")) list($a,$b)=explode('|',$kto);
							if ($accountId == $a) {
	#							include ('../includes/connect.php');
	#							$qtxt = "delete from online where session_id='$s_id' and brugernavn='$account' and db='$db'";
	#							db_modify($qtxt,__FILE__ . " linje " . __LINE__);

#								print "<meta http-equiv=\"refresh\" content=\"0;URL='mysale.php?id=$id&email=$email'\">";
								exit;
							}
#cho "CSS $css<br>";	
							if (!$css) {
								if(isMobileDevice()) {
									$mobile=1;
									$css='../css/mysale_m.css';
								} else {
									$mobile=0;
									$css='../css/mysale.css';
								}
							}
#							include ('../includes/online.php');
						}
					} else {
						$qtxt = "delete from online where session_id='$s_id' and brugernavn='". db_escape_string($email) ."' and db='$databases[$x]'";
#cho __line__." $qtxt<br>";	
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
#cho __line__." online<br>";	
					if ($found) include ('../includes/online.php');
					$x++;
				} #else alert('Email ikke genkendt');
			} 
#cho __line__." $db $found<br>";
		} else {
			print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$css\">\n";
			print "<center>Velkommen til 'mit salg'</center>";
			askPW($accountId,$email,$mobile);
			exit;	
		}
		if (!$found) {
			alert('Forkert adgangskode');
			print "<meta http-equiv=\"refresh\" content=\"0;URL='mysale.php?id=$id&email=$email'\">";
			$editProfile = $showMySale = NULL;
#		} else {
#			$_SESSION['mySalePw'] = $s_id;
#			$_SESSION['mySaleAcId'] = $accountId;
		}
		
}
 	#test
    #test2
    #test3
 	
#cho __line__." CSS $css<br>";
	
#cho __line__." $db $found<br>";
#xit;
if ($editProfile) {
	include("editProfile.php");
#	if ($quickpay) include("quickpay.php");
}
elseif ($showMySale) include("showMySale.php");
print "</body></html>";
#cho __line__." connect<br>";	
include ('../includes/connect.php');
$qtxt = "delete from online where session_id='$s_id' and brugernavn='$account' and db='$db'";
db_modify($qtxt,__FILE__ . " linje " . __LINE__);
#cho __line__." CSS $css<br>";

function askPW($accountId,$email,$mobile) {
	global $id;
	($mobile)?$width='300px':$width='150px';
	print "<center><table >";
	print "<tr><td colspan = '4' align='center'><form action='mysale.php?id=$id' method='post'>Skriv email og adgangskode.</td></tr>";
	print "<tr><td colspan = '4' align='center'></td></tr>";
	print "<tr><td></td><td style = 'width:$width'>Email</td><td style = 'width:$width'>";
	print "<input  style = 'width:$width' name = 'email' type = 'text' value='$email'><td></td></td></tr>";
	print "<tr><td></td><td>Adgangskode</td>";
	print "<td><input  style = 'width:$width' name = 'pw' type = 'password'></td><td></td></tr>";
	print "<tr><td colspan = '4' align='center'><br></td></tr>";
	if ($mobile) {
	print "<tr><td></td><td colspan = '2'>";
	print "<input style = 'width:". $width * 2 .";height:60px;' name = 'ok' type = 'submit' value = 'OK'></td></td></td></tr>";
	print "<tr><td colspan='4'></td></tr><tr><td></td><td colspan = '2'>";
	print "<input style = 'width:". $width * 2 .";height:60px;' name = 'resetPW' type = 'submit' value = 'Glemt kode'><td></td></td></tr>";
	} else {
	print "<tr><td></td><td><input style = 'width:$width;' name = 'ok' type = 'submit' value = 'OK'></td>";
	print "<td><input style = 'width:$width;' name = 'resetPW' type = 'submit' value = 'Glemt kode'><td></td></td></tr>";
	}
	print "<tr><td colspan = '4' align='center'><br></td></tr>";
	print "<tr><td colspan = '4' align='center'>Har du glemt adgangskoden så skriv din email samt dit</td></tr>";
	print "<tr><td colspan = '4' align='center'>kundenummer som adgangskode og klik på 'Glemt kode'.</td></tr>";
	print "<tr><td colspan = '4' align='center'>Så sender vi et link med en midlertidig adgangskode</td></tr>";
	print "</form></table>";
	$showMySale = NULL;
}

function isMobileDevice() {
    return preg_match("/(android|avantgo|blackberry|bolt|boost|cricket|docomo|fone|hiptop|mini|mobi|palm|phone|pie|tablet|up\.browser|up\.link|webos|wos)/i", $_SERVER["HTTP_USER_AGENT"]);
}
?>
