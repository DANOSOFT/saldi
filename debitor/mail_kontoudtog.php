<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/mail_kontoudtog.php --- ver 5.1.1 --- 2026-12-17 ---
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
// Copyright (c) 2008-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20120906 break ændret til break 1
// 20121004 Gmail afviser mails hvor 'from' ikke er *.saldi.dk søg 20121029
// 20131004 Tilføjet AddReplyTo. Søg AddReplyTo
// 20140128 Ændret from til korrekt afsendermail. Søg 20140128
// 20150305 Finder selv sidste dato hvor saldi var 0. 20150305-1
// 20150305 Kan nu håndtere flere mailadresser adskilt med ;  20150305-2
// 20150505 Hvis der er forvalgte datoer overrules 20150305-1
// 20180907 Kontoudtog kan nu sendes som vedhæftet PDF - del af indhold flyttet til function kontoprint i includes/formfunc
// 20190618 valuta omregnes nu iht valutakurs.
// 20190816 PHR Connection to external smtp server added. Search for $smtp
// 20191106 PHR Minor changes in senders name / email
// 20191106 PHR '(strpos($kontoliste,':')' replaced by '(strpos($kontoliste,';')'
// 20200120 PHR $afsendernavn replaced by $r[firmanavn] in html file af senders name was represented instead of recipient
// 20201027 PHR 'bizsys' replaced by 'post' when sending mails.
// 20210805 LOE Translated texts
// 20220226 PHR function send_htmlmails, Added: $mail->CharSet = "$charset";
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20250924 LOE Added static footer with email and period inputs + buttons
// 20250925 LOE Kilde added to determine which emails to send
// 20260303 PHR removed call to old phpmailer
// 20260602 PHR Removed echo "Mail sent to ...";
// 20260706 MJ Use kontakt_emails 'kontoudtog' address when sending account statements.
// 20260819 Sawaneh Show a confirmation per sent mail instead of a blank page when
//                  sending account statements with 'Send mail(s)'.
// 20260908 CDX/LH Initialize statement date before sending, compare ISO dates and close spans.
// 20261103 LOE SST-908 kilde=openpost limits the statement to the open posts, and the
//                saldo then covers those posts only. A NULL udlignet counts as open.
// 20261217 CL/MMR SD-916 Checkbox «Vedhæft åbne fakturaer»: both send buttons attach a PDF of each open invoice and credit note on the statement.
//                 The mail stays under a size limit, and the page lists what was attached and what was left out.
//                 A statement that alone passes the limit is not sent when the box is ticked; posted account ids are cast to whole numbers.
//                 Where only the old mailer exists, «Send som PDF» sends the statement as before and says the invoices need «Send mail(s)».
//                 When the statement PDF cannot be made or attached, nothing goes to that recipient and the page says so.

@session_start();
$s_id=session_id();

$css="../css/standard.css";
$formular=11;
$modulnr=12;

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/forfaldsdag.php");
include("../includes/formfunk.php");
include_once("../includes/stdFunc/getKontaktEmail.php");
include_once(__DIR__ . "/../includes/formFuncIncludes/statementInvoices.php");

$dato_fra=$dato_til=NULL;
$email=NULL;
$forfaldsum=$fra=$fromdate=NULL;
$konto_id=$kontoantal=$kontoliste=NULL;
$send_mails=$send_pdfs=NULL;
$attachInvoices=false;
$til=NULL;
$currentdate=date("Y-m-d");

if (isset($_POST['retur']) && $_POST['retur']) {
	print "<body onload=\"javascript:opener.focus();window.close();\">";
	#		print "<meta http-equiv=\"refresh\" content=\"0;URL=rapport.php?rapportart=openpost\">";
	exit;
} elseif (isset($_POST) && $_POST) {
	$send_mails=if_isset($_POST['send_mails']);
	$send_pdfs=if_isset($_POST['send_pdfs']);
	$kontoantal=$_POST['kontoantal'];
	$dato_fra=$_POST['dato_fra'];
	$dato_til=$_POST['dato_til'];
	#	$regnaar=$_POST['regnaar'];
	// SD-916 Account ids are whole numbers before any query uses them.
	$konto_id=array_map('intval', if_array($_POST, 'konto_id'));
	$email=$_POST['email'];
	$fra=$_POST['fra'];
	$til=$_POST['til'];
	$kilde=ifset($_POST, 'kilde', NULL);
	$attachInvoices=(ifset($_POST, 'vedhaeft_fakturaer', '') == 'on');
}
else {
	$kontoliste=if_isset($_GET['kontoliste']);
	$kontoantal=if_isset($_GET['kontoantal']);
	$dato_fra=if_isset($_GET['dato_fra']);
	$dato_til=if_isset($_GET['dato_til']);
	$kilde=ifset($_GET, 'kilde', NULL);
	#	$dato_til=$_GET['dato_til'];
	for($x=1;$x<=$kontoantal;$x++) { #20150505
		($dato_fra)?$fra[$x]=dkdato(usdate($dato_fra)):$fra[$x]=NULL;
		($dato_til)?$til[$x]=dkdato(usdate($dato_til)):$til[$x]=NULL;
	}
}

if ($send_mails) {
	$sent_emails = send_htmlmails($kontoantal, $konto_id, $email, $fra, $til, $kilde, $attachInvoices);
	print "<div style=\"text-align: center;\"><br>";
	if (!array_filter(array_column($sent_emails, 'sent'))) {
		print findtekst('3371|Ingen mails afsendt', $sprog_id)."<br>";
	}
	$senttxt = findtekst('3370|Mail sendt til', $sprog_id);
	foreach ($sent_emails as $sent_email) {
		if ($sent_email['sent']) {
			print $senttxt." ".htmlspecialchars($sent_email['email'], ENT_QUOTES)."<br>";
		}
		if ($sent_email['notice']) {
			print $sent_email['notice']."<br><br>";
		}
	}
	print "<form name=luk action=../includes/luk.php method=post>";
	print "<br><input type=submit value=\"Luk\" name=\"luk\">";
	print "</form></div>";
	exit;
} elseif ($send_pdfs) {
	$oldMailerNoticeShown = false;
	for ($x=1;$x<=count($konto_id);$x++) {
		$qtxt="select kontonr,art from adresser where id='$konto_id[$x]'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		#		echo "kontoprint($r[kontonr],$r[kontonr],$fra[$x],$til[$x],$r[art],$email[$x])<br>";
		$invoicePdfs = NULL;
		if ($attachInvoices && $email[$x] && statementPdfMailCanAttach()) {
			$invoicePdfs = statementInvoicePdfs($konto_id[$x], ($fra[$x] ? usdate($fra[$x]) : '1970-01-01'), usdate($til[$x]));
		} elseif ($attachInvoices && $email[$x] && !$oldMailerNoticeShown) {
			// The old mailer cannot attach files on PHP 8: the statement goes as before, and the page says why.
			print "<div style=\"text-align: center;\"><b style='color:#b00000'>".findtekst('statement.invoices_need_html_mail|Fakturaerne er ikke vedhæftet, fordi «Send som PDF» ikke kan vedhæfte dem på denne server. Brug «Send mail(s)».', $sprog_id)."</b></div>";
			$oldMailerNoticeShown = true;
		}
		$attachmentResult = kontoprint($r['kontonr'],$r['kontonr'],$fra[$x],$til[$x],$r['art'],$email[$x],'Dansk',($invoicePdfs ? $invoicePdfs['files'] : NULL));
		if ($invoicePdfs) {
			$notice = '';
			if ($attachmentResult && $attachmentResult['statementFailed']) {
				$notice = statementNotCreatedNotice($email[$x]);
			} elseif ($attachmentResult && $attachmentResult['statementTooLarge']) {
				$notice = statementTooLargeNotice($email[$x]);
			} elseif ($attachmentResult && $attachmentResult['sent']) {
				$notice = statementInvoiceNotice(array_column($attachmentResult['included'], 'fakturanr'), $attachmentResult['skipped'], $invoicePdfs['failed']);
			} elseif (!$attachmentResult) {
				// No invoice PDF to attach: none in the period, or none could be made.
				$notice = statementInvoiceNotice(array(), array(), $invoicePdfs['failed']);
			}
			if ($notice) {
				print "<div style=\"text-align: center;\">$notice</div>";
			}
			statementInvoiceCleanup($invoicePdfs['folder']);
		}
	}
	print "<form name=luk action=../includes/luk.php method=post>";
	print "<div style=\"text-align: center;\"><br><br><input type=submit value=\"Luk\" name=\"luk\">";
	print "</form></div>";
	exit;
}
#xit;
/*
 * $query = db_select("select * from grupper where kodenr='$regnaar' and art='RA'",__FILE__ . " linje " . __LINE__);
 * $r = db_fetch_array($query);
 * $startmaaned=$r['box1']*1;
 * $startaar=$r['box2']*1;
 * $slutmaaned=$r['box3']*1;
 * $slutaar=$r['box4']*1;
 * $slutdato=31;
 */
/*
 * if ($dato_fra) $slutmaaned=substr($dato_til,2,2);
 * if ($dato_til) $slutmaaned=substr($dato_til,2,2);
 *
 * #	if ($slutmaaned<10){$slutmaaned="0".$slutmaaned;}
 * while (!checkdate($slutmaaned,$slutdato,$slutaar))	{
 *	$slutdato=$slutdato-1;
 *	if ($slutdato<28) break 1;
 * }
 *
 * $regnstart = $startaar. "-" . $startmaaned . "-" . '01';
 * $regnslut = $slutaar . "-" . $slutmaaned . "-" . $slutdato;
 */
print "<table width = 100% cellpadding=\"0\" cellspacing=\"0\" border=\"0\"><tbody>";
/*
 * for ($x=1; $x<=12; $x++) {
 *	if ($maaned_fra==$md[$x]){$maaned_fra=$x;}
 *	if ($maaned_til==$md[$x]){$maaned_til=$x;}
 *	if (strlen($maaned_fra)==1){$maaned_fra="0".$maaned_fra;}
 *	if (strlen($maaned_til)==1){$maaned_til="0".$maaned_til;}
 * }
 *
 * $query = db_select("select * from grupper where kodenr='$regnaar' and art='RA'",__FILE__ . " linje " . __LINE__);
 * $r = db_fetch_array($query);
 * $startmaaned=$r['box1']*1;
 * $startaar=$r['box2']*1;
 * $slutmaaned=$r['box3']*1;
 * $slutaar=$r['box4']*1;
 * $slutdato=31;
 */
/*
 * if ($maaned_fra) {$startmaaned=$maaned_fra;}
 * if ($maaned_til) {$slutmaaned=$maaned_til;}
 *
 * #	if ($slutmaaned<10){$slutmaaned="0".$slutmaaned;}
 *
 * while (!checkdate($slutmaaned,$slutdato,$slutaar))	{
 *	$slutdato=$slutdato-1;
 *	if ($slutdato<28) break 1;
 * }
 *
 * $regnstart = $startaar. "-" . $startmaaned . "-" . '01';
 * $regnslut = $slutaar . "-" . $slutmaaned . "-" . $slutdato;
 */
print "<form name=kontoudtog action=mail_kontoudtog.php method=post>";

for($x=1; $x<=$kontoantal; $x++) {
	if (isset($kontoliste)) {
		(strpos($kontoliste,';'))?list($konto_id[$x], $kontoliste)=explode(";", $kontoliste, 2):$konto_id[$x]=$kontoliste;
	}
	if (!isset($email[$x])) $email[$x]=NULL;
	if (!isset($fromdate[$x])) $fromdate[$x]=NULL;

	#	if (!$fra[$x]) $fra[$x]=$dato_fra;
	if ($fra[$x]) $fromdate[$x]=usdate($fra[$x]);
	#	$fra[$x]=dkdato($fromdate[$x]);
	#	else $fromdate[$x]= $dato_fra;
	if (!$til[$x]) $til[$x]=$dato_til;
	$todate[$x]=usdate($til[$x]);
	$til[$x]=dkdato($todate[$x]);
	#	else {$todate[$x]= $dato_fra;}
	/*
	 *	if ( $regnaar ) {
	 *		$fra[$x]=dkdato($fromdate[$x]);
} else {
	# startdato i foerste regnskabsaar
	$query = db_select("select * from grupper where art='RA' order by box2, box1",__FILE__ . " linje " . __LINE__);
	$r = db_fetch_array($query);
	$startmaaned=$r['box1']*1;
	$startaar=$r['box2']*1;
	$fra[$x]=dkdato($startaar. "-" . $startmaaned . "-01");
}
*/
	$til[$x]=dkdato($todate[$x]);
	$query = db_select("select * from adresser where id='$konto_id[$x]'",__FILE__ . " linje " . __LINE__);
	$r = db_fetch_array($query);
	if (!$email[$x]) $email[$x] = getKontaktEmail($konto_id[$x], 'kontoudtog');
	$accountId[$x]=$r['id'];
	$r2=db_fetch_array(db_select("select box3 from grupper where art='DG' and kodenr='$r[gruppe]'",__FILE__ . " linje " . __LINE__));
	$kontovaluta[$x]=$r2['box3'];
	if (!$kontovaluta[$x]) $kontovaluta[$x]='DKK';
	print "<tr><td colspan=8><hr style=\"height: 10px; background-color: rgb(200, 200, 200);\"></td></tr>";
	print "<tr><td colspan=\"5\">$r[firmanavn]</td><td colspan=\"2\" align=\"right\">Dato</td><td align=right> ".date('d-m-Y')."</td></tr>\n";
	print "<tr><td colspan=\"5\">$r[addr1]</td><td colspan=\"2\" align=\"right\">".findtekst(804, $sprog_id).".</td><td align=right> $r[kontonr]</td></tr>\n";
	if ( $r['addr2'] ) print "<tr><td colspan=\"8\">$r[addr2]</td></tr>\n";
	print "<tr><td colspan=\"8\">$r[postnr] $r[bynavn]</td></tr>\n";
	print "<tr><td colspan=\"6\">Tlf. $r[tlf]</td><td align=right>".findtekst(776, $sprog_id)."</td><td align=right>$kontovaluta[$x]</td></tr>\n";
	print "<tr><td><br></td></tr>";
	print "<tr><td><br></td></tr>";
	print "<tr><td width=10%> Dato</td><td width=5%> Bilag</td><td width=5%> Faktura</td><td width=40% align=center> Tekst</td><td> Forfaldsdato</td><td width=10% align=right> Debet</td><td width=10% align=right> Kredit</td><td width=10% align=right> Saldo</td></tr>";
	print "<tr><td colspan=8><hr></td></tr>";
	$betalingsbet=trim($r['betalingsbet']);
	$betalingsdage=$r['betalingsdage'];
	$kontosum=0;
	$primo=0;
	$primoprint=0;
	if (!$fromdate[$x]) { #20150305-1
		$y=0;
		// Both arrays are filled by the loop below; a query that matches nothing - every post
		// settled with the open view selected - left them unset and count() threw on PHP 8.2.
		$td=array();
		$am=array();
		$qtxt="select * from openpost where konto_id=$konto_id[$x] and transdate<='$todate[$x]'";
		if ($kilde == 'openpost') {
			$qtxt .= " and (udlignet != '1' or udlignet is null)";
		}
		$qtxt .= " order by transdate, faktnr";
		$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$td[$y]=$r['transdate'];
			($y)?$am[$y]=$am[$y-1]+afrund($r['amount'],2):$am[$y]=afrund($r['amount'],2);
			$y++;
		}
		for ($y=0;$y<count($td);$y++) {
			if (!$y) $fromdate[$x]=$td[$y];
			if ($am[$y]==0 && $y<count($td)-1) $fromdate[$x]=$td[$y+1];
			$fra[$x]=dkdato($fromdate[$x]);
		}
		// No open post means no date to derive from. Fall back to the end of the period, so the
		// start date below is not built from an empty value.
		if (!$td && $todate[$x]) {
			$fromdate[$x]=$todate[$x];
			$fra[$x]=dkdato($fromdate[$x]);
		}
	}
	if (!$fromdate[$x]) {
		$fromdate[$x]=usdate($fra[$x]);
	}
	if (strpos($email[$x]," ")) {
		$email[$x]=str_replace(" ","",$email[$x]);
		$qtxt="update adresser set email='$email[$x]' where id='$accountId[$x]'";
		db_modify($qtxt,__FILE__ . " linje " . __LINE__);
	}
	$query = db_select("select * from openpost where konto_id=$konto_id[$x] and transdate<='$todate[$x]'" . ($kilde == 'openpost' ? " and (udlignet != '1' or udlignet is null)" : "") . " order by transdate, faktnr",__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($query)) {
		$amount=afrund($r['amount'],2);
		$forfaldsdag=NULL;
		$forfaldsdate=NULL;
		$valuta=$r['valuta'];
		if (!$valuta) $valuta='DKK';
		$valutakurs=$r['valutakurs'];
		if (!$valutakurs) $valutakurs=100;
		// Convert to customer's preferred currency
		if ($valuta!=$kontovaluta[$x]) {
			// Get exchange rate for customer's currency
			$qtxt = "select kodenr from grupper where box1 = '$kontovaluta[$x]' and art='VK'";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$valutakode = $r2['kodenr'];

			if (!empty($valutakode) && is_numeric($valutakode)) {
				$qtxt = "select kurs from valuta where gruppe ='$valutakode' and valdate <= '$r[transdate]' order by valdate desc limit 1";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r2 && !empty($r2['kurs'])) {
					$customer_kurs = $r2['kurs'];
					// Convert from transaction currency to customer currency
					$DKKamount = $amount * $valutakurs / $customer_kurs;
				} else {
					// Fallback: use amount as-is if no exchange rate found
					$DKKamount = $amount;
				}
			} else {
				// Fallback: use amount as-is if no valutakode found
				$DKKamount = $amount;
			}
		} else {
			$DKKamount = $amount;
		}
		if ($r['forfaldsdate']) {
			$forfaldsdate=$r['forfaldsdate'];
			$forfaldsdag=dkdato($forfaldsdate);
		}
		if ($r['transdate']<$fromdate[$x]) {
			$primoprint=0;

			$kontosum=$kontosum+$DKKamount;
		}
		else {
			if ($primoprint==0) {
				$tmp=dkdecimal($kontosum,2);
				$linjebg=$bgcolor5; $color='#000000';
				print "<tr bgcolor=\"$linjebg\"><td colspan=\"3\"></td><td> ".findtekst(1165, $sprog_id)."</td><td colspan=\"3\"></td><td align=right> $tmp</td></tr>";
				$primoprint=1;
			}
			if ($linjebg!=$bgcolor){$linjebg=$bgcolor; $color='#000000';}
			elseif ($linjebg!=$bgcolor5){$linjebg=$bgcolor5; $color='#000000';}
			print "<tr bgcolor=\"$linjebg\"><td align=left> ".dkdato($r['transdate'])."&nbsp;</td><td> $r[refnr]</td>";
			print "<td align=right> $r[faktnr]&nbsp;</td><td> $r[beskrivelse]";
			if ($kontovaluta[$x] != $valuta) print " ($valuta $amount)";
			print "</td>";
			if ($DKKamount < 0) $tmp=0-$DKKamount;
			else $tmp=$DKKamount;
			$tmp=dkdecimal($tmp,2);
			if (!$forfaldsdag && $DKKamount > 0) {
				$forfaldsdag=forfaldsdag($r['transdate'], $betalingsbet, $betalingsdage);
				$forfaldsdate=usdate($forfaldsdag);
			}
			if (($r['udlignet']!='1')&&($forfaldsdate<$currentdate)) $stil="<span style='color: rgb(255, 0, 0);'>";
			else $stil="<span style='color: rgb(0, 0, 0);'>";
			if ($DKKamount > 0) {
				print "<td>$stil$forfaldsdag</span></td><td align=right>$stil $tmp</span></td><td></td>";
				$forfaldsum+=$DKKamount;
			}
			else {print "<td></td><td></td><td align=right> $tmp</td>";}

			$kontosum=$kontosum+$DKKamount;
			$tmp=dkdecimal($kontosum,2);
			print "<td align=right> $tmp</td>";
			print "</tr>";
		}
	}
	if ($primoprint==0) {
		$tmp=dkdecimal($kontosum,2);
		print "<tr><td></td><td></td><td></td><td> ".findtekst(1165, $sprog_id)."</td><td></td><td></td><td></td><td align=right> $tmp</td></tr>";
	}
	print "<tr><td colspan=8><hr></td></tr>";
	print "<tr><td colspan=8> email til: <input type=text name=email[$x] value=$email[$x]> Periode: <input type=text style=\"text-align:right\" size=10 name=fra[$x] value=$fra[$x]> - <input type=text style=\"text-align:right\" size=10 name=til[$x] value=$til[$x]></td></tr>";
	print "<tr><td colspan=8><hr style=\"height: 10px; background-color: rgb(200, 200, 200);\"></td></tr>";
	print "<tr><td colspan=8><hr></td></tr>";
	print "<input type = hidden name=konto_id[$x] value=$konto_id[$x]>";
}
print "<input type = hidden name=kontoantal value=$kontoantal>";
print "<input type = hidden name=kilde value='" . htmlspecialchars((string)$kilde, ENT_QUOTES) . "'>";
print "<input type = hidden name=dato_fra value=$dato_fra>";
print "<input type = hidden name=dato_til value=$dato_til>";
#print "<input type = hidden name=regnaar value=$regnaar>";
print "<tr><td colspan=10 align=center>";
$spantxt=htmlspecialchars(sprintf(findtekst('statement.attach_open_invoices_help|Vedhæfter en PDF af hver åben faktura og kreditnota på kontoudtoget. Mailens vedhæftninger holdes under %s MB i alt.', $sprog_id), statementMailLimitMegabytes()), ENT_QUOTES);
$checked=($attachInvoices) ? 'checked' : '';
print "<label title='$spantxt'><input type=\"checkbox\" name=\"vedhaeft_fakturaer\" value=\"on\" $checked> ".findtekst('statement.attach_open_invoices|Vedhæft åbne fakturaer', $sprog_id)."</label>&nbsp;&nbsp;";
$spantxt=findtekst(1797, $sprog_id); #20210805
print "<span title='$spantxt'><input type=\"submit\" style=\"width:110px;\" value=\"Opdat&eacute;r\" name=\"update\">&nbsp;</span>";
$spantxt=findtekst(1798, $sprog_id);
print "<span title='$spantxt'><input type=\"submit\" style=\"width:110px;\" value=\"Send mail(s)\" name=\"send_mails\">&nbsp;</span>";
$qtxt="select * from formularer where formular='11' and art='5' and lower(sprog)='dansk'";
$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
$mailtext=$subjekt=NULL;
while ($r = db_fetch_array($q)) {
	if (!$subjekt && $r['xa']=='1') $subjekt=$r['beskrivelse'];
	elseif (!$mailtext && $r['xa']=='2') $mailtext=$r['beskrivelse'];
}
if ($mailtext && $subjekt) {
	$disabled=NULL;
	$spantxt=findtekst(1799, $sprog_id);
} else {
	$disabled='disabled';
	$spantxt=findtekst(1800, $sprog_id);
}
print "<span title='$spantxt'><input type=\"submit\" style=\"width:110px;\" value=\"Send som PDF\" name=\"send_pdfs\" $disabled>&nbsp;</span>";
$spantxt=findtekst(1801, $sprog_id);
print "<span title='$spantxt'><input type=\"submit\" style=\"width:110px;\" value=\"Retur\" name=\"retur\"></td></span>";
print "</form>\n";

/**
 * Mails each account its statement as an HTML file.
 *
 * @param bool $attachInvoices SD-916 also attach a PDF of each open invoice and credit note on the
 *        statement, as many as STATEMENT_MAIL_ATTACHMENT_LIMIT allows.
 * @return array<int, array{email: string, sent: bool, notice: string}> One entry per statement: sent is false when
 *         the statement alone passes STATEMENT_MAIL_ATTACHMENT_LIMIT with $attachInvoices; notice tells which
 *         invoices were attached or left out, or why the statement was not sent (empty without $attachInvoices).
 */
function send_htmlmails($kontoantal, $konto_id, $email, $fra, $til, $kilde = NULL, $attachInvoices = false) {

	global $bgcolor,$bgcolor5,$brugernavn;
	global $charset,$currentdate;
	global $db;
	global $forfaldsum;
	global $subjekt;
	global $sprog_id;

	$sent_emails = array();

	$r = db_fetch_array(db_select("select * from adresser where art = 'S'",__FILE__ . " linje " . __LINE__));
	$afsendermail=$r['email'];
	$afsendernavn=$r['firmanavn'];
	$from=$afsendermail;

	// Determine from address for saldi.dk hosted servers
	if (strpos($_SERVER['SERVER_NAME'],'saldi.dk')) {
		if ($_SERVER['SERVER_NAME']=='ssl.saldi.dk') $from = $db.'@ssl.saldi.dk';
		elseif ($_SERVER['SERVER_NAME']=='ssl2.saldi.dk') $from = $db.'@ssl2.saldi.dk';
		elseif ($_SERVER['SERVER_NAME']=='ssl3.saldi.dk') $from = $db.'@ssl3.saldi.dk';
		else $from = 'kanikkebesvares@saldi.dk';
		$from=str_replace('bizsys_','post_',$from);
	}

	for($x=1; $x<=$kontoantal; $x++) {
		// SD-916 Whole-number account id and escaped dates before they go into the queries below.
		$konto_id[$x]=(int)ifset($konto_id, $x, 0);
		if (($konto_id[$x])&&($email[$x])&&($fra[$x])&&($til[$x])&&(strpos($email[$x], '@'))) {
			$fromdate[$x]=db_escape_string(usdate($fra[$x]));
			$todate[$x]=db_escape_string(usdate($til[$x]));
			$mailtext = "<!DOCTYPE html PUBLIC '-//W3C//DTD HTMP 4.01 Transitional//EN'>\n";
			$mailtext .= "<html><head><meta content='text/html; charset=ISO-8859-15' http-equiv='content-type'>\n";
			$mailtext .= "<title>".findtekst('1802|Kontoudtog fra', $sprog_id)." $afsendernavn</title></head>\n";
			$mailtext .= "<body bgcolor=$bgcolor link='#000000' vlink='#000000' alink='#000000' center=''>\n";
			$mailtext .= "<table width = 100% cellpadding='0' cellspacing='0' border='0'><tbody>\n";
			$mailtext .= "<tr><td colspan='5'><b>$afsendernavn</b></td><td colspan='2' align='right'>".findtekst('438|Dato', $sprog_id)."3</td><td align=right> ".date('d-m-Y')."</td></tr>\n";
			$mailtext .= "<tr><td colspan=8><hr></td></tr>\n";
			$mailtext .= "<tr><td colspan='8' style='font-size:115%;font-weight:bold'>".findtekst('1803|Kontoudtog', $sprog_id)."</td></tr>\n";
			$r = db_fetch_array(db_select("select * from adresser where id=$konto_id[$x]",__FILE__ . " linje " . __LINE__));
			$r2 = db_fetch_array(db_select("select box3 from grupper where art='DG' and kodenr='$r[gruppe]'",__FILE__ . " linje " . __LINE__));
			$kontovaluta[$x]=$r2['box3'];
			if (!$kontovaluta[$x]) $kontovaluta[$x]='DKK';
			$mailtext .= "<tr><td colspan='5'>$r[firmanavn]</td>";
			$mailtext .= "<td colspan='2' align='right'>".findtekst('804|Kontonr.', $sprog_id).".</td>";
			$mailtext .= "<td align=right> $r[kontonr]</td></tr>\n";
			$mailtext .= "<tr><td colspan='5'>$r[addr1]</td>";
			$mailtext .= "<td colspan='2' align='right'>".findtekst('776|Valuta', $sprog_id)."</td>";
			$mailtext .= "<td align=right> $kontovaluta[$x]</td></tr>\n";
			if ( $r['addr2'] ) $mailtext .= "<tr><td colspan='8'>$r[addr2]</td></tr>\n";
			$mailtext .= "<tr><td colspan='8'>$r[postnr] $r[bynavn]</td></tr>\n";
			$mailtext .= "<tr><td><br></td></tr>\n";
			$mailtext .= "<tr><td width='10%'>".findtekst('438|Dato', $sprog_id)."4</td>";
			$mailtext .= "<td width='5%'>".findtekst('671|Bilag', $sprog_id)."</td>";
			$mailtext .= "<td width='5%'>".findtekst('643|Faktura', $sprog_id)."</td>";
			$mailtext .= "<td width='40%' align='center'>".findtekst('1163|Tekst', $sprog_id)."</td>";
			$mailtext .= "<td>".findtekst('1164|Forfaldsdato', $sprog_id)."</td>";
			$mailtext .= "<td width='10%' align='right'>".findtekst('1000|Debet', $sprog_id)."</td>";
			$mailtext .= "<td width='10%' align='right'>".findtekst('1001|Kredit', $sprog_id)."</td>";
			$mailtext .= "<td width='10%' align='right'> ".findtekst('442|Kontosaldo', $sprog_id)."</td></tr>\n";
			$mailtext .= "<tr><td colspan=8><hr></td></tr>\n";
			$betalingsbet=trim($r['betalingsbet']);
			$betalingsdage=$r['betalingsdage'];
			$kontosum=0;
			$primo=0;
			$primoprint=0;
			$query = db_select("select * from openpost where konto_id=$konto_id[$x] and transdate<='$todate[$x]'" . ($kilde == 'openpost' ? " and (udlignet != '1' or udlignet is null)" : "") . " order by transdate, faktnr",__FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($query)) {
				$amount=afrund($r['amount'],2);
				$valuta=$r['valuta'];
				if (!$valuta) $valuta='DKK';
				$valutakurs=$r['valutakurs'];
				if (!$valutakurs) $valutakurs=100;
				// Convert to customer's preferred currency
				if ($valuta!=$kontovaluta[$x]) {
					// Get exchange rate for customer's currency
					$qtxt = "select kodenr from grupper where box1 = '$kontovaluta[$x]' and art='VK'";
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$valutakode = $r2['kodenr'];

					if (!empty($valutakode) && is_numeric($valutakode)) {
						$qtxt = "select kurs from valuta where gruppe ='$valutakode' and valdate <= '$r[transdate]' order by valdate desc limit 1";
						$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						if ($r2 && !empty($r2['kurs'])) {
							$customer_kurs = $r2['kurs'];
							// Convert from transaction currency to customer currency
							$DKKamount = $amount * $valutakurs / $customer_kurs;
						} else {
							// Fallback: use amount as-is if no exchange rate found
							$DKKamount = $amount;
						}
					} else {
						// Fallback: use amount as-is if no valutakode found
						$DKKamount = $amount;
					}
				} else {
					$DKKamount = $amount;
				}

				$forfaldsdag=NULL;
				$forfaldsdate=$r['forfaldsdate'];
				if ($forfaldsdate) $forfaldsdag=dkdato($forfaldsdate);
				if ($r['transdate']<$fromdate[$x]) {
					$primoprint=0;
					$kontosum=$kontosum+$DKKamount;
				}
				else {
					if ($primoprint==0) {
						$tmp=dkdecimal($kontosum,2);
						$linjebg=$bgcolor5; $color='#000000';
						$mailtext .= "<tr bgcolor='$linjebg'><td colspan='3'></td><td>".findtekst('1165|Primosaldo', $sprog_id)."</td><td colspan='3'></td><td align=right> $tmp</td></tr>\n";
						$primoprint=1;
					}
					if ($linjebg!=$bgcolor){$linjebg=$bgcolor; $color='#000000';}
					elseif ($linjebg!=$bgcolor5){$linjebg=$bgcolor5; $color='#000000';}
					$mailtext .= "<tr bgcolor='$linjebg'><td> ".dkdato($r['transdate'])."&nbsp;</td><td> $r[refnr]&nbsp;</td>";
					$mailtext .= "<td> $r[faktnr]&nbsp;</td><td> $r[beskrivelse]";
					if ($kontovaluta[$x] != $valuta) $mailtext .= " ($valuta $amount)";
					$mailtext .= "</td>\n";
					if ($DKKamount < 0) $tmp=0-$DKKamount;
					else $tmp=$DKKamount;
					$tmp=dkdecimal($tmp,2);
					if (!$forfaldsdag) {
						$forfaldsdag=forfaldsdag($r['transdate'], $betalingsbet, $betalingsdage);
						$forfaldsdate=usdate($forfaldsdag);
					}
					if ($r['udlignet'] != '1' && $forfaldsdate<$currentdate) $stil="<span style='color: rgb(255, 0, 0);'>";
					else {$stil="<span style='color: rgb(0, 0, 0);'>";}
					if ($DKKamount > 0) {
						$mailtext .= "<td>$stil$forfaldsdag</span></td><td align=right>$stil $tmp</span></td><td></td>\n";
						$forfaldsum=$forfaldsum+$DKKamount;
					}
					else $mailtext .= "<td></td><td></td><td align=right>$stil$tmp</span></td>\n";

					$kontosum=$kontosum+$DKKamount;
					$tmp=dkdecimal($kontosum,2);
					$mailtext .= "<td align=right> $tmp</td>\n";
					$mailtext .= "</tr>\n";
				}
			}
			if ($primoprint==0) {
				$tmp=dkdecimal($kontosum,2);
				$mailtext .= "<tr><td></td><td></td><td></td><td> ".findtekst('1165|Primosaldo', $sprog_id)."</td><td></td><td></td><td></td><td align=right> $tmp</td></tr>\n";
			}
			$mailtext .= "<tr><td colspan='8'><hr></td></tr>\n";
			$r = db_fetch_array(db_select("select * from adresser where art = 'S'",__FILE__ . " linje " . __LINE__));
			$mailtext .= "<tr><td colspan='8'>\n";
			if ( $r['bank_konto'] ) {
				$mailtext .= "<p>Et eventuelt udest&aring;ende bedes indbetalt hurtigst muligt p&aring; vores bankkonto med\n";
				if ( $r['bank_reg'] ) $mailtext .= " reg.nr. ".$r['bank_reg']." og";
				$mailtext .= " kontonr. ".$r['bank_konto'];
				if ( $r['bank_navn'] )  $mailtext .= " i ".$r['bank_navn'];
				$mailtext .= ".</p>\n";
			}
			if ( $r['tlf'] ) {
				$mailtext .= "<p>Hvis du har sp&oslash;rgsm&aring;l, s&aring; kontakt os p&aring; telefon ".$r['tlf'];
				$mailtext .= ".</p>\n</td></tr>\n";
			}
			$mailtext .= "<tr><td colspan='8'><hr></td></tr>\n";
			$mailtext .= "<tr><td colspan='8' align='center'>\n";
			$mailtext .= "<p style='font-size:80%'>".$r['firmanavn'];
			if ( $r['addr1'] ) $mailtext .= " * ".$r['addr1'];
			if ( $r['addr2'] ) $mailtext .= " * ".$r['addr2'];
			if ( $r['postnr'] ) $mailtext .= " * ".$r['postnr']." ".$r['bynavn'];
			if ( $r['tlf'] ) $mailtext .= " * tlf ".$r['tlf'];
			if ( $r['mobile'] ) $mailtext .= " * mobile ".$r['mobile'];
			if ( $r['cvrnr'] ) $mailtext .= " * cvr ".$r['cvrnr'];
			$mailtext .= "<p>\n</td></tr>\n";
			$mailtext .= "</table></body></html>\n";

			$r = db_fetch_array(db_select("select * from adresser where art='S'",__FILE__ . " linje " . __LINE__));
			$afsendermail=$r['email'];
			$afsendernavn=$r['firmanavn'];

			if ($charset=="UTF-8") {
				$mailtext=mb_convert_encoding($mailtext, 'ISO-8859-1', 'UTF-8');
				$afsendernavn=mb_convert_encoding($afsendernavn, 'ISO-8859-1', 'UTF-8');
				$afsendermail=mb_convert_encoding($afsendermail, 'ISO-8859-1', 'UTF-8');
			}

			// Build MIME multipart email with attachment using php mail()
			$boundary = md5(uniqid(time()));
			$attachment_content = $mailtext;

			// Build mail body (inline HTML)
			$mailbody = "<html><body>\n";
			$mailbody .= "<p>Hermed fremsendes kontoudtog fra ".$afsendernavn.".</p>\n";
			$mailbody .= "<p>Den vedlagte fil er en HTML-fil og kan ses i din webbrowser eksempelvis \n";
			$mailbody .= "ved at dobbeltklikke p&aring; den.</p>\n";
			$mailbody .= "<hr />\n<p>";
			$mailbody .= $r['firmanavn']."<br />\n";
			if ( $r['addr1'] ) $mailbody .= $r['addr1']."<br />\n";
			if ( $r['addr2'] ) $mailbody .= $r['addr2']."<br />\n";
			if ( $r['postnr'] ) $mailbody .= $r['postnr']." ".$r['bynavn']."<br />\n";
			if ( $r['tlf'] ) $mailbody .= "tlf ".$r['tlf'];
			if ( $r['mobile'] ) $mailbody .= " * mobile ".$r['mobile'];
			if ( $r['cvrnr'] ) $mailbody .= " * cvr ".$r['cvrnr'];
			$mailbody .= "</p></body></html>";

			if ($charset=="UTF-8"){
				$mailbody=mb_convert_encoding($mailbody, 'ISO-8859-1', 'UTF-8');
			}

			// Build MIME message with HTML body + HTML file attachment
			$mime_body = "--$boundary\r\n";
			$mime_body .= "Content-Type: text/html; charset=ISO-8859-1\r\n";
			$mime_body .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
			$mime_body .= $mailbody . "\r\n\r\n";
			$mime_body .= "--$boundary\r\n";
			$mime_body .= "Content-Type: text/html; charset=ISO-8859-1; name=\"kontoudtog.html\"\r\n";
			$mime_body .= "Content-Transfer-Encoding: base64\r\n";
			$mime_body .= "Content-Disposition: attachment; filename=\"kontoudtog.html\"\r\n\r\n";
			$mime_body .= chunk_split(base64_encode($attachment_content)) . "\r\n";
			$invoicePdfs = NULL;
			$notice = '';
			if ($attachInvoices && statementAttachmentsWithinLimit(strlen($attachment_content), array())['statementTooLarge']) {
				// The statement alone passes the mail size limit: not sent, and the page says so.
				$sent_emails[] = array('email' => $email[$x], 'sent' => false, 'notice' => statementTooLargeNotice($email[$x]));
				continue;
			}
			if ($attachInvoices) {
				$invoicePdfs = statementInvoicePdfs($konto_id[$x], $fromdate[$x], $todate[$x]);
				$fit = statementAttachmentsWithinLimit(strlen($attachment_content), $invoicePdfs['files']);
				foreach ($fit['included'] as $invoiceFile) {
					$mime_body .= "--$boundary\r\n";
					$mime_body .= "Content-Type: application/pdf; name=\"".$invoiceFile['name']."\"\r\n";
					$mime_body .= "Content-Transfer-Encoding: base64\r\n";
					$mime_body .= "Content-Disposition: attachment; filename=\"".$invoiceFile['name']."\"\r\n\r\n";
					$mime_body .= chunk_split(base64_encode(file_get_contents($invoiceFile['path']))) . "\r\n";
				}
				$notice = statementInvoiceNotice(array_column($fit['included'], 'fakturanr'), $fit['skipped'], $invoicePdfs['failed']);
			}
			$mime_body .= "--$boundary--\r\n";

			// Build recipients list
			$to_addresses = array();
			$splitter=NULL;
			if (strpos($email[$x],";")) $splitter=';';
			elseif (strpos($email[$x],",")) $splitter=',';
			if ($splitter) {
				$tmp=explode($splitter,$email[$x]);
				for ($i=0;$i<count($tmp);$i++) {
					if (strpos($tmp[$i],"@")) $to_addresses[] = trim($tmp[$i]);
				}
			} else {
				$to_addresses[] = $email[$x];
			}
			$to = implode(', ', $to_addresses);

			// Build headers
			$mail_subject = "Kontoudtog fra $afsendernavn";
			$headers = "From: $afsendernavn <$from>\r\n";
			$headers .= "Reply-To: $afsendermail\r\n";
			$headers .= "Bcc: $afsendermail\r\n";
			$headers .= "MIME-Version: 1.0\r\n";
			$headers .= "Content-Type: multipart/mixed; boundary=\"$boundary\"\r\n";

			$mailSent = mail($to, $mail_subject, $mime_body, $headers);
			if ($invoicePdfs) {
				statementInvoiceCleanup($invoicePdfs['folder']);
			}
			if (!$mailSent) {
				echo "Fejl i afsendelse til $email[$x]<p>";
				exit;
			}
			$sent_emails[] = array('email' => $email[$x], 'sent' => true, 'notice' => $notice);
		}
	}
	return $sent_emails;
}
?>
