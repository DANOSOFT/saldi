<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/formFuncIncludes/oldSendMail.php --- ver 5.1.1 --- 2026-12-17 ---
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
//
// 20211028 PHR moved this function rom ../formfunc,php  
// 20221124 PHR Added $mail->ReturnPath = $afsendermail;
// 20-09-2024 PBLM added betalingsLink functionality
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20260818 CL/LH Disabled shared-key payment-link minting in mail templates.
// 20260819 Sawaneh Echo 'Mail sent to' confirmation like sendMail.php does, so
//                  callers show it regardless of which mailer is loaded.
// 20260909 Sawaneh SST-759: Rejected recipient feedback names the offending character
//                  and offers the ASCII suggestion via emailLookalike.php.
// 20261130 CL/MMR SST-1052 The FTP attachment is fetched with ncftpRun() (no shell) and renamed in PHP.
// 20261217 CL/MMR SD-916 send_mails() takes further PDFs to attach, used for the open invoices sent with an account statement.
//                 The mail check file, the PHPMailer autoloader and the old phpmailer class are included through __DIR__ (same files as before).
//
/*if(!class_exists('phpmailer')) {
	ini_set("include_path", ".:../phpmailer");
	require_once("class.phpmailer.php");
}*/

/**
 * Sends a document by mail with the old PHPMailer, used when vendor/autoload.php is missing.
 *
 * @param array<int, array{path: string, name: string}> $extraAttachments SD-916 further PDFs to attach,
 *        such as the open invoices sent with an account statement.
 */
function send_mails($ordre_id,$filnavn,$email,$mailsprog,$form_nr,$subjekt,$mailtext,$mailbilag,$mailnr,$extraAttachments = array()) {
print "<!--function send_mails start-->";
	global $charset;
	global $db,$db_id,$deb_valuta,$deb_valutakurs;
	global $mailantal;
	global $formular,$formularsprog;
	global $webservice;
	global $ansat_id;
	global $bruger_id;
	global $exec_path;
#	global $id; // hent 'mail_bilag' fra ordrer + leveringsaddr.
	global $returside;
	global $sprog_id;

	$email=str_replace(' ','',$email);
	if (strpos($email,';')) $emails=explode(';',$email);
	elseif (strpos($email,',')) $emails=explode(',',$email);
	else $emails[0]=$email;
	for ($x=0;$x<count($emails);$x++) {
		if (!filter_var($emails[$x], FILTER_VALIDATE_EMAIL)) { #20200122
			include_once(__DIR__ . "/emailLookalike.php");
			return emailRecipientRejected($emails[$x], $ordre_id, $sprog_id, $mailantal);
		}
	}
	$bilag=$brugermail=$mail_bilag=NULL;
	
	$ordre_id*=1; #21040423
 	$qtxt="select mail_bilag,lev_addr1,lev_postnr,lev_bynavn,sag_id from ordrer where id='$ordre_id'";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$mail_bilag=$r['mail_bilag'];
	$lev_addr1=$r['lev_addr1']; # 2013.11.27 Henter leveringsaddr.
	$lev_postnr=$r['lev_postnr'];
	$lev_bynavn=$r['lev_bynavn'];
	$sag_id=$r['sag_id']; # 2013.11.27 Henter sags_id 
	//$mail_bilag='on'; // skal hentes fra ordrer
	
	#2013.11.19 Her finder vi hvilket bilag der skal hentes
	if($formular<=1) $bilag="tilbud_bilag"; 
	if($formular==2) $bilag="ordrer_bilag";
	if($formular==4) $bilag="faktura_bilag";
	if ($bilag) $mail_bilag='on'; #20191216

	if(!$bilag || !file_exists("../logolib/$db_id/$bilag.pdf")) { #2013.11.21 Hvis fil(bilag) IKKE eksistere sættes $mail_bilag til NULL, selvom $mail_bilag er sat til 'on'
		$mail_bilag=NULL;
	}
	
	$emails=array();
	$email=str_replace(",",";",$email);
	if (strpos($email,";")) {
		$emails=explode(";",$email);
	} else $emails[0]=$email;

	$qtxt="select * from formularer where formular='$form_nr' and art='5' and lower(sprog)='".strtolower($formularsprog)."'";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if (!$subjekt && $r['xa']=='1') $subjekt=$r['beskrivelse'];
		elseif (!$mailtext && $r['xa']=='2') $mailtext=$r['beskrivelse'];
		elseif ($r['xa']=='3') $bilagnavn=$r['beskrivelse']; #2013.11.21 Finder bilag-navn
	}
	if (strpos($mailtext,'$firmanavn')) {
		$qtxt = "select firmanavn from ordrer where id = '$ordre_id'";
		if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			$mailtext = str_replace('$firmanavn',$r['firmanavn'],$mailtext);
		}
	}
	if (strpos($mailtext,'$betalingslink') !== false) {
		# Payment-link minting disabled pending per-tenant key handling.
		$mailtext = str_replace('$betalingslink','',$mailtext);
	}
	# 20260817 CL/LH $abonnementslink parity with sendMail.php (derived at send
	# time, before the generic resolvers; '' when not a subscription customer).
	if (strpos($mailtext,'$abonnementslink') !== false || strpos($subjekt,'$abonnementslink') !== false) {
		include_once(__DIR__ . "/subscriptionLink.php");
		$abonnementslink = subscriptionLinkUrl($ordre_id);
		# 20260820 CL/LH styled CTA block (shared builder) instead of a naked anchor.
		$mailtext = str_replace('$abonnementslink', subscriptionLinkHtml($abonnementslink), $mailtext);
		$subjekt  = str_replace('$abonnementslink', '', $subjekt);
	}
	$mailtext = str_replace("\n\r","\n\r<br>",$mailtext);

	(isset($bilagnavn) && $bilagnavn)?$bilagnavn=$bilagnavn:$bilagnavn="Bilag"; #2013.11.21 Hvis bilag-navn er tom, insættes 'Bilag' som navn
	if ($sag_id) $subjekt=$subjekt." vedr.: $lev_addr1, $lev_postnr $lev_bynavn"; #2013.11.27 Her tilføjes leveringsaddr. til subjekt hvis der er sag_id
	
	$qtxt="select * from adresser where art='S'";
	$row = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$afsendermail=$row['email'];
	$afsendernavn=$row['firmanavn'];
	$afsendermail=str_replace(",",";",$afsendermail);
	$afsendermails=explode(";",$afsendermail);
	$from=$afsendermails[0];
	($row['felt_1'])?$smtp=$row['felt_1']:$smtp='localhost';
	($row['felt_2'])?$smtp_user=$row['felt_2']:$smtp_user=NULL;
	($row['felt_3'])?$smtp_pwd=$row['felt_3']:$smtp_pwd=NULL;
	($row['felt_4'])?$smtp_enc=$row['felt_4']:$smtp_enc=NULL;

	if ($row['mailfakt'] && $ansat_id) {
		$r = db_fetch_array(db_select("select * from ansatte where id='$ansat_id'",__FILE__ . " linje " . __LINE__));
		$brugermail=$r['email'];
	}
	if (!$afsendermails[0] || !$afsendernavn) {
		if (!$webservice) {
			print "<BODY onLoad=\"javascript:alert('Firmanavn eller e-mail for afsender ikke udfyldt.\\nSe (Indstillinger -> stamdata).\\nMail ikke afsendt!')\">";
		}
		return("Missing sender mail");
	}
	$fakturanavn=basename($filnavn);
	
	if ($mailbilag && $ordre_id) {
		$ftpfilnavn="bilag_".$ordre_id;
		$r=db_fetch_array(db_select("select * from grupper where art='bilag'",__FILE__ . " linje " . __LINE__));
			if($box6=$r['box6']) {
			$mappe='bilag';
			$undermappe="ordrer";
			$bilagfilnavn="bilag_".$bilag_id;
			$google_docs=$r['box7'];
			$fra="../bilag/".$db."/".$mappe."/".$undermappe."/".$ftpfilnavn;
			$til="../temp/".$db."/".$mailbilag;
			system ("cp '$fra' '$til'\n");
		} else {
			$r=db_fetch_array(db_select("select * from grupper where art='FTP'",__FILE__ . " linje " . __LINE__));
			$box1=$r['box1'];
			$box2=$r['box2'];
			$box3=$r['box3'];
			$mappe=$r['box4'];
			$undermappe="ordrer";
			$ftpfilnavn="bilag_".$ordre_id;
			require_once(__DIR__ . '/../ncftpFunc.php');
			ncftpRun($box1, $box2, $box3, array("cd $mappe", "cd $undermappe", "get $ftpfilnavn", "bye"), "../temp/$db", "ftplog");
			if ($mailbilag && file_exists("../temp/$db/$ftpfilnavn")) {
				rename("../temp/$db/$ftpfilnavn", "../temp/$db/$mailbilag");
			}
		}
	}
	
	if (strpos($subjekt,'$')!== false) {
		$ordliste=explode(" ",$subjekt);
		$subjekt='';
		for ($a=0;$a<count($ordliste);$a++) {
			if (substr($ordliste[$a],0,1)=='$') {
				$tmp=substr($ordliste[$a],1);
				# 20260817 CL/LH tier-1 allowlist (see mailTokenAllowlist.php)
				include_once(__DIR__ . "/mailTokenAllowlist.php");
				if (ordrer_mail_token_allowed($tmp)) {
					$r=db_fetch_array(db_select("select $tmp from ordrer where id='$ordre_id'",__FILE__ . " linje " . __LINE__));
					$ordliste[$a]=$r[$tmp];
				} else {
					$ordliste[$a]='';
				}
			}
			$subjekt.=$ordliste[$a]." ";
		}
	}
	if (strpos($mailtext,'$')!== false) {
		$mailtext=str_replace('<br>$','<br> $',$mailtext);
		$ordliste=explode(" ",$mailtext);
		$mailtext='';
		for ($a=0;$a<count($ordliste);$a++) {
			if (substr($ordliste[$a],0,1)=='$') {
				$tmp=substr($ordliste[$a],1);
				$br='';
				if (strpos($tmp,'<br>')) {
					list($tmp,$br)=explode("<br>",$tmp,2);
					if (!$br) $br=" ".$br; #Eller æder den linjeskiftet hvis der ikke er noget efter <br>  
				}
				$tmp=trim($tmp);
				# 20260817 CL/LH tier-1 allowlist (see mailTokenAllowlist.php)
				include_once(__DIR__ . "/mailTokenAllowlist.php");
				if (ordrer_mail_token_allowed($tmp)) {
					$qtxt="select $tmp from ordrer where id='$ordre_id'";
					$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					$ordliste[$a]=$r[$tmp];
				} else {
					$ordliste[$a]='';
				}
				if ($br) {
					$ordliste[$a].="<br>".$br;
				}
			} 
			$mailtext.=$ordliste[$a]." ";
		}
	}
	$tidspkt=date('U');
	if (file_exists("../temp/$db/mailchk.php")) {
		include (__DIR__ . "/../../temp/$db/mailchk.php");
		if ($ordre_id == $chkOid && $email == $chkMail && $subjekt == $chkSubj && $filnavn == $chkFil && $tidspkt < $chkTid+30) {
			alert("Vent 30 sekunder inden du sender samme mail igen");
			return;
			exit;
		}
	}
	$chkfil=fopen("../temp/$db/mailchk.php",'w');
	fwrite ($chkfil, "<?php\n");
	fwrite ($chkfil, "$"."chkOid='$ordre_id';\n");
	fwrite ($chkfil, "$"."chkMail='$email';\n");
	fwrite ($chkfil, "$"."chkSubj='$subjekt';\n");
	fwrite ($chkfil, "$"."chkTid='$tidspkt';\n");
	fwrite ($chkfil, "$"."chkFil='$filnavn';\n");
	fwrite ($chkfil, "?>\n");
	fclose($chkfil);	
	
	if ($charset=="UTF-8" || $webservice) {
#		$subjekt=mb_convert_encoding($subjekt, 'ISO-8859-1', 'UTF-8');
#		$mailtext=mb_convert_encoding($mailtext, 'ISO-8859-1', 'UTF-8');
#		$bilagnavn=mb_convert_encoding($bilagnavn, 'ISO-8859-1', 'UTF-8');
#		$afsendernavn=mb_convert_encoding($afsendernavn, 'ISO-8859-1', 'UTF-8');
	}
	if (file_exists ("../temp/$db/mailCheck.txt")) {
		$fp=fopen("../temp/$db/mailCheck.txt","r");
		while($line=fgets($fp)) {
			$chk[$x]=$line;
		}
	}
#	echo "XX<br>";
	if (file_exists(__DIR__ . "/../../../vendor/autoload.php")) {
		require_once __DIR__ . "/../../../vendor/autoload.php"; //PHPMailer Object
		$mail = new  PHPMailer\PHPMailer\PHPMailer();
		$mail->SMTPOptions = array( 
			'ssl' => array( 
				'verify_peer' => false, 
				'verify_peer_name' => false, 
				'allow_self_signed' => true 
			) 
		);
	} elseif(!class_exists('phpmailer')) {
		if (file_exists(__DIR__ . '/../../phpmailer/class.phpmailer.php')) {
			ini_set("include_path", ".:../phpmailer");
			require_once(__DIR__ . '/../../phpmailer/class.phpmailer.php');
		}
	}

	$mail->CharSet = 'UTF-8';
	if (file_exists(__DIR__ . "/../../../vendor/autoload.php")) $mail->IsSMTP(); // send via SMTP
	$mail->SMTPDebug  = 2;
	$mail->Host  = $smtp; // SMTP servers 
	if ($smtp!='localhost') {
		if ($smtp_user) {
			$mail->SMTPAuth = true;     // turn on SMTP authentication
			$mail->Username = $smtp_user;  // SMTP username
			$mail->Password = $smtp_pwd; // SMTP password
			if ($smtp_enc) $mail->SMTPSecure = $smtp_enc; // SMTP kryptering
		}
	} else {
		$mail->SMTPAuth = false;
#	if (strpos($_SERVER['SERVER_NAME'],'saldi.dk')) $mail->Sender = 'mailer@saldi.dk';
		if (strpos($_SERVER['SERVER_NAME'],'saldi.dk')) { #20121016
			$from = $db.'@'.$_SERVER['SERVER_NAME'];
		}
	}
#xit;
	$mail->From = $from;
	$mail->FromName = $afsendernavn;
	$mail->ReturnPath = $afsendermail;
	if (file_exists("../../vendor/autoload.php")) {
		$mail->AddReplyTo($afsendermails[0],$afsendernavn);
		$mail->AddAddress($emails[0]);
	}
	for ($i=1;$i<count($emails);$i++) $mail->AddCC($emails[$i]); 
	for ($i=0;$i<count($afsendermails);$i++) $mail->AddBCC($afsendermails[$i]); 
#	$mail->AddBCC($afsendermail);
	if ($brugermail) $mail->AddBCC($brugermail);
	#	$mail->AddAddress("ellen@site.com");               // optional name
	#	$mail->AddReplyTo("info@site.com","Information");

	$mail->WordWrap = 50;  // set word wrap
#	$mail->AddAttachment("$mappe/mailtext.html");
	$mail->AddAttachment("$filnavn","$fakturanavn","base64","application/pdf");      // attachment
	foreach ($extraAttachments as $extraAttachment) {
		$mail->AddAttachment($extraAttachment['path'], $extraAttachment['name'], 'base64', 'application/pdf');
	}
	if ($mailbilag) $mail->AddAttachment("../temp/$db/$mailbilag","$mailbilag","base64","application/pdf");      // attachment
	if ($mail_bilag) $mail->AddAttachment("../logolib/$db_id/$bilag.pdf","$bilagnavn.pdf"); // kun hvis checkbox er 'on'.
	#	$mail->AddAttachment("/tmp/image.jpg", "new.jpg");
	$mail->IsHTML(true);                               // send as HTML
	$ren_text=html_entity_decode($mailtext,ENT_COMPAT,$charset);
	# 20260820 CL/LH parity with sendMail.php: flatten anchors to "text: url",
	# then strip remaining tags (the CTA block's <table>) from the plain part.
	$ren_text=preg_replace('/<a[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is','$2: $1',$ren_text) ?? $ren_text;
	$ren_text=str_replace("<br>","\n",$ren_text);
	$ren_text=str_replace("<b>","*",$ren_text);
	$ren_text=str_replace("</b>","*",$ren_text);
	$ren_text=str_replace("<hr>","------------------------------",$ren_text);
	$ren_text=strip_tags($ren_text);
	$mail->Subject  =  "$subjekt";
	$mail->Body     =  "$mailtext";
	$mail->AltBody  =  "$ren_text";
	$svar=NULL;
	print "<!--";
	if(!$mail->Send()){
 		$svar = "Mailer Error: " . $mail->ErrorInfo;
	}
	print "-->";
	if ($svar) {
		echo $svar."<br>";
		exit;
	}
	if (!$webservice) {
/*
	if ($mailantal>=100) {
			if ($brugermail) $tekst="Mail sendt til $email\\nBCC til $afsendermail\\nBCC til $brugermail.";
			else $tekst="Mail sendt til $email\\nBCC til $afsendermail.";
			alert($tekst);
		}	else 
	*/	
		if ($mailantal>1 && $mailnr==$mailantal) {
			if ($brugermail) $tekst="$mailantal mails sendt\\nBCC til $afsendermail\\nBCC til $brugermail.";
			else $tekst="$mailantal mails sendt\\nBCC til $afsendermail.";
			alert($tekst);
		}
	}
	echo findtekst('3370|Mail sendt til', $sprog_id)." ".htmlspecialchars($email, ENT_QUOTES)."<br>";
	return("Mail sent to $email");
	print "<!--function send_mails slut-->";
}

?>
