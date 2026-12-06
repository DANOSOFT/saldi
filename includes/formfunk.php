<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/formfunk.php --- ver 5.1.1 --- 2026-12-05 ---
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
// 2020.01.22 PHR function send_mails. Added mail format check #20200122
// 2020.02.07 PHR	Changed above to support multiple mails seperated by ';' or ','
// 2020.04.05 PHR Function kontoprint. Due date (forfaldsdato) now read from openposttable if exist there.
// 2020.05.05 PHR Insert if to avoid mutiple similar lines (saldi_390 reminder 1489 #2)  20200505
// 2020.06.08 PHR Some correction regarding currency / rate in reminders
// 2021.10.28 PHR ordrer.notes will now linebreak if line length > 5 chars
// 20230421 PHR Function modulus10 - cuts beginning of customer no instead of end, if too long
// 20230712 PHR Added $creditedinvoice;
// 20240918 PBLM Added function betalingslink
// 20241002 PHR 'Kontant' in texts replaced by text ID 370
// 20250630 PHR Somebody has removed brackets in line 2285 & 2289 - Why !!!
// 20250925 LOE Kilde added to kontoprint function and used to determine which records to print
// 20251231 LOE Adding department supported path for background uploads
// 20260219 LOE some cleanup to work with or without department
// 20260224 PHR Fixed missing $db_id after logolib
// 20260302 PHR	Fixed locaton if location for stock points to another stock
// 20260303 PHR removed call to old phpmailer
// 20260313 Sawaneh SD-420 Map tlf to phone column for order forms
// 20260312 PHR reminder was not attached if background didn't exist
// 20260320 PHR cleanup (pdftk)
// 20260325 PHR Added 'center' when using html
// 20260422 LOE added leveret to show up when printing.
// 20260424 LOE populate leveres and leveret from batch_salg if empty, for invoice printing.
// 20260426 PHR Outcommented change by PBLM as it has to be modified
// 20260528 Sawaneh Print out-of-stock approval note under item description; fall back to formular 3 when requested formularer layout is missing
// 20260611 LOE Added hvem to show up in printing of necessary documents.
// 20260623 Sawaneh Log 'Reason' (out-of-stock approval note) now prints only on the delivery note, not on quotes/orders/invoices.
// 20260702 CDX/NTR Changed the logic of already seen posnr, to posnr + varenr, so that discounts (rabat), which has the same posnr as the item, will be printed instead of forgoten.
// 20260702 PK/NTR added order_stock_warning_log to print on formular 3 (delivery note (følgeseddel)).
// 20260706 MJ Creditor PDF filenames now use creditorSuggestion/creditorOrder/creditorInvoice prefix.
// 20260805 MJ konto_udtog: tilfoej udtog-pladsholder til at vise udestående saldo fra openpost
// 20260812 MJ konto_udtog: konverter beloeb per-raekke via valuta/valutakurs (som skyldig/forfalden)
// 20260814 LH Rykkerprint: pass rykker ordre-id to send_mails (was hardcoded 0) so mail-template variables like $kontonr work in rykker mails
// 20260819 Sawaneh kontoprint: removed debug output and duplicate 'Mail sent to'
//                  confirmation when mailing account statements as PDF.
// 20260820 CDX/PHR Keep reminder amounts unchanged when the open item and reminder use the same currency.
// 20260820 Sawaneh Supplier order print totals now match the printed line sums and the
//                  booked amounts: sum of rounded line sums, VAT on the total (1-3 oere diff).
//                  Supplier orders no longer print VAT-inclusive prices (customer setting).
// 20260911 CDX/LH SD-186 Load performed-by value when printing or emailing order documents.
// 20260915 CDX/PHR Preserve discount line price when no numeric set price is stored in lev_varenr.
// 20260914 CDX/LH SST-784: Escape parentheses and backslashes only in PostScript output.
// 20260914 CDX/LH SST-789: Pass the ordered non-email print batch to PDF conversion.
// 20260916 CDX/LH Initialize the page count on every appended print-batch document.
// 20260917 CL/LH SST-784: Escape the page-break "formular variabler" text at the PostScript boundary too.
// 20260917 CL/LH Delivery note always prints the delivery address; vis_lev_addr no longer gates formular 3 (Havemoebelland).
// 20260925 CL/LH SST-823: Embed the EPS logo with the EPSF inclusion wrapper (own state, its showpage disabled) and end every PostScript
//             page with exactly one showpage; a missing logo.eps lost pages 2..N (SD-490 root cause). HTML email pages merge in page order.
// 20260929 CDX/PHR Honor form line widths, colors and typography in HTML/PDF output.
// 20260929 CDX/PHR Preserve legacy HTML rendering for tenants until they explicitly select the new layout.
// 20260930 CDX/PHR Fit descriptions using actual font and neighbouring field widths; share wrapping with page preflight.
// 20261001 MJ SST-784 Wrap the remaining print text by characters, not bytes. wordwrap() counts
//                  bytes, so on UTF-8 every ae/oe/aa spent two of the column budget and a Danish
//                  line broke early by its number of non-ASCII characters. The order-line
//                  description is no longer among them: formWrapDescription() above measures
//                  characters and real font width, which supersedes this. What is left are the
//                  three sites it does not cover - the description fallback used by the tekster
//                  path, the lokation suffix and the varenr column.
// 20261001 MJ SST-819 kontoprint(): printing a range of accounts printed only the first one.
//             The branch test compared konto_fra with itself, so the range query was dead code and
//             konto_til was ignored. The revived query also treats a NULL lukket as open.
// 20261008 CDX/PHR Isolate statement and reminder print directories without deleting other requests.
// 20261020 CDX/PHR Include only existing letterheads in print batch manifests.
// 20261023 CL/LH MB-58: Tell udskriv.php when the print was a bulk print (id=-1), because $id
//                holds the last printed order by then.
// 20261103 LOE SST-908 kontoprint(): kilde=openpost prints the open posts only, and its
//                opening balance and running balance then cover those posts only. A NULL
//                udlignet counts as open, as it does in the ledger.
// 20261103 CL/ASR The form editor's print-language lock is read from the settings table through fe_printlang_get() in includes/formEditorState.php instead of a JSON file under logolib.
// 20261103 CL/SZ SD-797 With set prices shown, a felt_4 that is no number (text or empty) stopped the print with a TypeError.
//                It now counts as 0, so felt_3 and felt_4 print blank as for 0.
//
#use PHPMailer\PHPMailer\PHPMailer;
#use PHPMailer\PHPMailer\Exception; 
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261126 CL/ASR Stripe port (#821): an invoice to a customer with Udskriv til = Stripe takes the e-mail path, and the delivery hook caches its PDF for the invoice & payment page and sends no mail.
//                 With the invoice format link (Indstillinger » E-mail) an e-mail invoice is sent as the link mail (stripe_mail_invoice_link()) instead of a PDF attachment.
//                 tools/stripe_invoice_pdf.php sets $GLOBALS['saldi_pdf_only'] to get the PDF back whatever the order's Udskriv til.
// 20261022 CDX/LH Keep each batch mail tied to its order; fall back on link delivery errors and report them.
// 20261022 CDX/LH Use the renderer private workspace and quote conversion paths while preserving interactive print directories.
// 20261022 CL/LH S5 Udskriv til = Stripe now mails the pre-charge notice through the same delivery hook.
// 20261126 CL/ASR Stripe port (#850): every queued mail keeps its own order id ($mail_ordre_id) and is sent by formSendMailEntry() in formFuncIncludes/invoiceMailDelivery.php.
//                 A failed link mail or pre-charge notice falls back to the classic PDF mail, and formularprint() returns the delivery errors instead of OK.
//                 With $GLOBALS['saldi_pdf_only'] the PDF is rendered in the private directory the CLI renderer passes ($GLOBALS['saldi_pdf_work_dir']); the shell paths are quoted.
// 20261025 CL/ASR Udskriv til 'Link' is mailed like 'email' (the delivery step picks the link mail).
// 20261126 CL/ASR Stripe port (#873): an order or a mass print with Udskriv til 'Link' (E-mail med link) takes the e-mail path, and formSendMailEntry() sends the link mail.
// 20261109 CL/ASR rykkerprint(): every ticked reminder is printed or sent with its own form, and a printed one no longer lands in a mailed one's file (A8).
//                 Reminders are checked against renteloven § 9 b before they are printed or mailed.
//                 Link reminders are mailed with payment links (formSendReminderEntry()); their fee lines say "opkræves på din næste faktura" outside "I alt".
//                 Staff messages come as one alert before the redirect.
// 20261109 CL/ASR Review fixes in rykkerprint(): a carried fee says where it went in any status (next invoice / charged on invoice X / waived) and is never in "I alt"; a link reminder's PDF leaves out what its mail leaves out (D3); every reminder of a batch writes its own HTML page ("Brug html"), so printed reminders no longer land on top of each other; a draft link reminder printed on paper counts as sent.
// 20261111 CL/ASR The reminder letter's $rykker_gebyr / $rykker_rente say where a carried fee goes ("100,00 – opkræves på din næste faktura"), as the fee lines do.
// 20261111 CDX/ASR Render link reminder deadlines consistently with the mail.
// 20261126 CL/ASR Stripe port (#1098): rykkerprint() and the reminder letter variables from the source lines above; the link reminder mail is in formFuncIncludes/reminderMailDelivery.php.
// 20261117 CDX/ASR Return reminder delivery results to the scheduler; isolate generated files per request.
// 20261126 CL/ASR Stripe port (#1147): rykkerprint() takes $returnResults for the automatic reminder run, renders each mailed reminder in the request's own print directory, refuses to print a tracked automatic reminder without "Send pr. mail", and stops with an exception when ps2pdf or the background fails.
// 20261126 ASR Review I4: rykkerprint() prints and sends only reminder orders (art R1-R3).
// 20261126 ASR Review I5: the reminder letter's fee ($rykker_gebyr, $forfalden_gebyr) is the reminder's own fee from its lines (formReminderLetterFee()), not today's fee item price.
// 20261126 ASR Review I7: in rykkerprint() a reminder whose PDF, background or delivery fails is named in the message ("Rykker X er ikke sendt: ..."), and the rest of the batch is sent.
//              The output comment is closed before the message, and the automatic run still gets the exception.
//              A reminder the automatic flow tracks is refused with a message while the flow is off here (owner default Q10), instead of an error page.
// 20261126 ASR Review M1: rykkerprint() goes on to the print or the report only after its message is read (formReminderAlertThenGo()), not by a meta refresh right after a non-blocking alert.
// 20261126 ASR Review GPT-R-7: rykkerprint() dates a tracked automatic reminder that has not gone out on the day it is sent (ReminderAutomation::dateForDispatch()) before it renders it, so its PDF and mail state a deadline from that day.
// 20261126 ASR Review GPT-R-8: the reminder letter's overdue balance ($forfalden_sum, $rykker_sum) leaves out the open items its lines leave out (formReminderPdfTreatment(): a link reminder's paid, settled or credited invoices), so it agrees with the lines and "I alt".
// 20261127 ASR Review GPT-H-1: rykkerprint() checks a reminder printed on paper once more and records it as sent under the customer's dispatch lock (formReminderPrintChecked()), before anything of it is printed.
//              A refused one is left out with its message, as at the first check.
// 20261205 CDX/ASR Allow scheduled invoice mail to render in its own directory, without deleting another request's print files; tolerate the exhausted line cursor when checking discounts.

require_once __DIR__ . '/formFuncIncludes/invoiceMailDelivery.php';
require_once __DIR__ . '/formFuncIncludes/reminderMailDelivery.php';
require_once __DIR__ . '/formFuncIncludes/htmlStyle.php';
require_once __DIR__ . '/formFuncIncludes/htmlLayoutVersion.php';
require_once __DIR__ . '/formFuncIncludes/descriptionLayout.php';
include_once(__DIR__ . "/stdFunc/mbWordwrap.php");

if (!function_exists('skriv')) {
	function skriv($id, $str, $fed, $italic, $color, $tekst, $tekstinfo, $x, $y, $format, $form_font, $formular, $line)
	{
		print "<!--function skriv start-->";
		global $side;
		global $connection;
		global $psfp;
		global $htmfp;
		global $htminitxt;
		global $mappe;
		global $printfilnavn;
		global $printerid;
		global $returside;
		global $form_id;
		global $subtotal;
		#	global $id;
		global $sum;
		global $ref;
		global $hvem;
		global $transportsum;
		global $formularsprog;
		global $charset;
		global $deb_valuta;
		global $valuta;
		global $deb_valutakurs;
		global $valutakurs;
		global $logo;
		global $logoart;
		global $startfed;
		global $big;
		global $small, $sprog_id;
		global $startitalic;
		global $slutfed;
		global $slutbig;
		global $slutsmall;
		global $slutitalic;
		global $locat;

		$x1 = 0;
		$Opkt = 0;

		$txt370 = findtekst('370|Kontant', $sprog_id);
		$tekst = str_replace('Kontant', $txt370, $tekst);

		$vare_note = $tekst1 = NULL;
		if ($slutfed)
			$startfed = $slutfed = NULL;
		if ($slutbig)
			$big = $slutbig = NULL;
		if ($slutsmall)
			$small = $slutsmall = NULL;
		if ($slutitalic)
			$startitalic = $slutitalic = NULL;
		if (!isset($incr_x))
			$incr_x = 0;
		if (!isset($incr_y))
			$incr_y = 0;

		$format = strtoupper($format);

		if (substr($tekst, 0, 3) == "<b>") {
			$startfed = 'on';
			$tekst = str_replace("<b>", "", $tekst);
		}
		if (substr($tekst, -4) == "</b>") {
			$slutfed = 'on';
			$tekst = str_replace("</b>", "", $tekst);
		}
		if (substr($tekst, 0, 3) == "<i>") {
			$startitalic = 'on';
			$tekst = str_replace("<i>", "", $tekst);
		}
		if (substr($tekst, -4) == "</i>") {
			$slutitalic = 'on';
			$tekst = str_replace("</i>", "", $tekst);
		}
		if (substr($tekst, 0, 7) == "<small>") {
			$small = 'on';
			$tekst = str_replace("<small>", "", $tekst);
		}
		if (substr($tekst, -8) == "</small>") {
			$slutsmall = 'on';
			$tekst = str_replace("</small>", "", $tekst);
		}
		if (substr($tekst, 0, 5) == "<big>") {
			$big = 'on';
			$tekst = str_replace("<big>", "", $tekst);
		}
		if (substr($tekst, -6) == "</big>") {
			$slutbig = 'on';
			$tekst = str_replace("</big>", "", $tekst);
		}
		$tmp = strlen($color);
		for ($a = $tmp; $a < 9; $a++)
			$color = "0" . $color;
		$tmp1 = substr($color, -9, 3);
		$tmp2 = substr($color, -6, 3);
		$tmp3 = substr($color, -3, 3);
		$tmp1 = (float) $tmp1;
		$tmp2 = (float) $tmp2;
		$tmp3 = (float) $tmp3;
		$htmp1 = $tmp1 * 2.55;
		$htmp2 = $tmp2 * 2.55;
		$htmp3 = $tmp3 * 2.55;
		$htmp1 = dechex($htmp1);
		$htmp2 = dechex($htmp2);
		$htmp3 = dechex($htmp3);
		if (strlen($htmp1) < 2)
			$htmp1 = '0' . $htmp1;
		if (strlen($htmp2) < 2)
			$htmp2 = '0' . $htmp2;
		if (strlen($htmp3) < 2)
			$htmp3 = '0' . $htmp3;
		$htmcolor = '#' . $htmp1 . $htmp2 . $htmp3;
		$tmp1 = substr($color, -9, 3) / 100;
		$tmp2 = substr($color, -6, 3) / 100;
		$tmp3 = substr($color, -3, 3) / 100;
		$color = "$tmp1 $tmp2 $tmp3 setrgbcolor";
		$x = (float) $x * 2.86;
		$y2 = (float) $y * 2.86;

		if ($format == 'H') {
			$format = "$color dup stringwidth pop\nneg 0 rmoveto";
		} elseif ($format == 'C') {
			$format = "$color dup stringwidth pop\n2 div neg 0 rmoveto";
		} else {
			$format = "$color";
		}

		$htmlFont = $form_font;
		$htmlLayoutVersion = formHtmlLayoutVersion();
		if (($fed == 'on' || $startfed == 'on') && ($italic != 'on'))
			$form_font = $form_font . '-Bold-ISOLatin9 findfont';
		elseif (($fed != 'on' || $startfed == 'on') && ($italic == 'on'))
			$form_font = $form_font . '-Italic-ISOLatin9 findfont';
		elseif (($fed == 'on' || $startfed == 'on') && ($italic == 'on'))
			$form_font = $form_font . '-BoldItalic-ISOLatin9 findfont';
		elseif ($form_font == "Times" || $form_font == "Palatino" || $form_font == "NewCenturySchlbk")
			$form_font = $form_font . '-Roman-ISOLatin9 findfont';   // these families' regular face is "-Roman"
		else
			$form_font = $form_font . '-ISOLatin9 findfont';
		if (strstr($tekstinfo, 'ordrelinjer')) {
			list($tekstinfo, $Opkt) = explode("_", $tekstinfo, 2);
			if ($y <= $Opkt) { # Sideskift
				global $tekst1;
				global $x1;

				$tekst1 = $tekst; # Ellers forsvinder den tekst som skulle til at blive skrevet (rabat)
				$x1 = $x;
				$preside = $side - 1;
				$nextside = $side + 1;
				$dk_transportsum = dkdecimal($transportsum, 2);
				$query = db_select("select * from formularer where formular = $formular and side = '!S' and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__);
				while ($row = db_fetch_array($query)) {
					if ($row['color'] != '0') {
						$tmp = strlen($color);
						for ($a = $tmp; $a < 9; $a++)
							$color = "0" . $color;
						$tmp1 = substr($color, -9, 3) / 100;
						$tmp2 = substr($color, -6, 3) / 100;
						$tmp3 = substr($color, -3, 3) / 100;
						$color = "$tmp1 $tmp2 $tmp3 setrgbcolor";
					} else {
						$color = "0 setgray";
					}
					if ($row['justering'] == 'H') {
						$format = "$color dup stringwidth pop\nneg 0 rmoveto";
					} elseif ($row['justering'] == 'C') {
						$format = "$color dup stringwidth pop\n2 div neg 0 rmoveto";
					} else {
						$format = "$color";
					}

					$z = -1;
					$n = 0;
					$streng = array();
					for ($x = 0; $x < strlen($row['beskrivelse']); $x++) {
						if ((substr($row['beskrivelse'], $x, 1) == "$") || ($z == $n)) {
							if ($z != $n)
								$n++;
							$z = $n;
							if (substr($row['beskrivelse'], $x, 1) != " ") {
								(isset($streng[$n])) ? $streng[$n] .= substr($row['beskrivelse'], $x, 1) : $streng[$n] = substr($row['beskrivelse'], $x, 1);
							} else {
								$n++;
								$streng[$n] = " ";
							}
						} else {
							(isset($streng[$n])) ? $streng[$n] .= substr($row['beskrivelse'], $x, 1) : $streng[$n] = substr($row['beskrivelse'], $x, 1);
						}
					}
					$streng_antal = $n;
					$ny_streng = "";
					for ($i = 0; $i <= $streng_antal; $i++) {
						if (isset($streng[$i]) && substr($streng[$i], 0, 1) == "$") {
							$streng[$i] = substr($streng[$i], 1);
							list($tabel, $variabel) = explode("_", $streng[$i], 2);
							if ($tabel == "ordre") {
								if ($variabel == 'creditedinvoice') {
									$qtxt = "kred_ord_id from ordrer where id=$id";
									exit;
								}
								if ($variabel == "rykkerdate")
									$variabel = "fakturadate";
								if ($variabel == "tlf")
									$variabel = "phone";
								$qtxt = "select $variabel from ordrer where id=$id";
								$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
							} elseif ($tabel == "eget" || $tabel == "egen") {
								$db_variabel = ($variabel == 'cvr') ? 'cvrnr' : (($variabel == 'fax') ? 'mobile' : $variabel);
								$q2 = db_select("select $db_variabel as $variabel from adresser where art='S'", __FILE__ . " linje " . __LINE__);
							} elseif (($tabel == "adresser") || ($tabel == "adresser")) {
								$db_variabel = ($variabel == 'cvr') ? 'cvrnr' : (($variabel == 'fax') ? 'mobile' : $variabel);
								$q2 = db_select("select $db_variabel as $variabel from adresser where id='$id'", __FILE__ . " linje " . __LINE__);
							} elseif ($tabel == "ansat" && $ref) {
								$r2 = db_fetch_array(db_select("select id from adresser where art='S'", __FILE__ . " linje " . __LINE__));
								$q2 = db_select("select $variabel from ansatte where konto_id=$r2[id] and navn = '$ref'", __FILE__ . " linje " . __LINE__);
							}
							if ($tabel != "formular") {
								$r2 = db_fetch_array($q2);
								$streng[$i] = $r2[$variabel];
							} else {
								if ($variabel == 'ialt')
									$streng[$i] = $ialt;
								if ($variabel == 'moms')
									$streng[$i] = $moms;
								if ($variabel == 'momsgrundlag')
									$streng[$i] = $momsgrundlag;
								if ($variabel == 'preside')
									$streng[$i] = $preside;
								if ($variabel == 'nextside')
									$streng[$i] = $nextside;
								if ($variabel == 'side')
									$streng[$i] = $side;
								if ($variabel == 'sum')
									$streng[$i] = $sum;
								if ($variabel == 'transportsum')
									$streng[$i] = $dk_transportsum;
								if ($variabel == 'forfaldsdato')
									$streng[$i] = $forfaldsdato;
							}
						}
						if (!isset($streng[$i]))
							$streng[$i] = NULL;
						(isset($ny_streng)) ? $ny_streng = $ny_streng . $streng[$i] : $ny_streng = $streng[$i];
						#if ($charset=="UTF-8") $ny_streng=utf8_iso8859($ny_streng);
					}
					if ($ny_streng) {
						if ($small || $big) {
							if ($small)
								$ny_str = $str - 2;
							if ($big)
								$ny_str = $str + 2;
						} else
							$ny_str = $str;
						# udskrivning af formular variabler
						if ($row['xa']) {
							fwrite($psfp, "/$form_font\n$row[str] scalefont\nsetfont\nnewpath\n" . $row['xa'] * 2.86 . " " . $row['ya'] * 2.86 . " moveto (" . strtr(utf8_iso8859($ny_streng), array('\\' => '\\\\', '(' => '\\(', ')' => '\\)')) . ") $format show\n");
							#	fwrite($htmfp,"<div style=\"position:absolute;top:".$row['xa']."mm;left:".$row['xb']."mm;\">".__line__."$ny_streng</div>\n");
							$a = $row['xa'];
							$b = 297 - $row['ya'];
							$htmlTextStyle = formHtmlTextStyle($row['font'], $htmlLayoutVersion === 1 ? $ny_str : $row['str'], $row['fed'] === 'on', $row['kursiv'] === 'on', $htmlLayoutVersion);
							if (strpos($format, 'div neg')) {
								$a = 210 - $a;
								fwrite($htmfp, "<div style=\"position:absolute;left:" . $a . "mm;top:" . $b . "mm;transform:translate(-50%, -50%);\"><span style=\"color:$htmcolor;$htmlTextStyle\">" . $ny_streng . "</span></div>\n");
							} elseif (strpos($format, 'neg')) {
								$a = 210 - $a;
								fwrite($htmfp, "<div style=\"position:absolute;right:" . $a . "mm;top:" . $b . "mm\"><span style=\"color:$htmcolor;$htmlTextStyle\">" . $ny_streng . "</span></div>\n");
							} else {
								fwrite($htmfp, "<div style=\"position:absolute;left:" . $a . "mm;top:" . $b . "mm\"><span style=\"color:$htmcolor;$htmlTextStyle\">" . $ny_streng . "</span></div>\n");
							}
						}
					}
				}
				isset($ya) ? $y = $ya : $y = NULL;
				$y = bundtekst($id);
				$y2 = $y * 2.86;

				$fsize = filesize("../includes/faktinit.htm");
				$initfil = fopen("../includes/faktinit.htm", "r");
				$htm_ini = fread($initfil, $fsize);
				fclose($initfil);

				$tmp = $mappe;
				$tmp .= "/";
				$tmp .= $printfilnavn;
				$tmp .= "_";
				$tmp .= $side;
				$tmp .= ".htm";
				$htmfp = fopen($tmp, "w");
				fwrite($htmfp, $htm_ini);
				if ($logoart == 'PS')
					fwrite($psfp, $logo);
				formulartekst($id, $formular, $formularsprog);
			}
		}
		if ($small || $big) {
			if ($small)
				$ny_str = $str - 2;
			if ($big)
				$ny_str = $str + 2;
		} else
			$ny_str = $str;
		#if ($charset=="UTF-8") $tekst=utf8_iso8859($tekst);
		# herunder y2/2.86>Opkt tilfoejet 20110127 grundet 1 ordrelinje på ny side ogsaa skrives nder ordrelinjefelt v. ombrudt kommentar saldi_2 ordre id 3310
		if ($fed == 'on' || $startfed == 'on') {
			$f1 = "<b>";
			$f2 = "</b>";
		} else {
			$f1 = NULL;
			$f2 = NULL;
		}
		if ($italic == 'on' || $startitalic == 'on') {
			$i1 = "<i>";
			$i2 = "</i>";
		} else {
			$i1 = NULL;
			$i2 = NULL;
		}
		if ($x && $tekst && $y2 / 2.86 > $Opkt) {
			if ($x != '22') {
				$psTekst = strtr(utf8_iso8859($tekst), array('\\' => '\\\\', '(' => '\\(', ')' => '\\)'));
				fwrite($psfp, "/$form_font\n$str scalefont\nsetfont\nnewpath\n$x $y2 moveto (" . $psTekst . ") $format show\n");
			}
			$a = $x / 2.86;
			$b = 297 - $y2 / 2.86;
			$htmlTextStyle = formHtmlTextStyle($htmlFont, $ny_str, $fed === 'on' || $startfed === 'on', $italic === 'on' || $startitalic === 'on', $htmlLayoutVersion);
			if (strpos($format, 'neg')) {
				$a = 210 - $a;
				fwrite($htmfp, "<div style=\"position:absolute;right:" . $a . "mm;top:" . $b . "mm\"><span style=\"color:$htmcolor;$htmlTextStyle\">$f1$i1" . $tekst . "$f2$i2</span></div>\n");
			} else {
				fwrite($htmfp, "<div style=\"position:absolute;left:" . $a . "mm;top:" . $b . "mm\"><span style=\"color:$htmcolor;$htmlTextStyle\">$f1$i1" . $tekst . "$f2$i2</span></div>\n");
			}
		}
		#if ($tekst1) exit;
		return $y;
		print "<!--function skriv slut-->";
	}
} #endfunc skriv();

if (!function_exists('ombryd')) {
	function ombryd($id, $str, $fed, $italic, $color, $tekst, $tekstinfo, $x, $y, $format, $form_font, $laengde, $formular, $linespace, $wrappedDescription = null)
	{

		print "<!--function ombryd start-->";
		global $vare_note;

		$lokation = NULL;
		if (strpos($tekst, chr(9))) {
			$parts = explode(chr(9), $tekst);
			$tekst = $parts[0];
			$lokation = $parts[1] ?? NULL;
			$vare_note = $parts[2] ?? NULL;
		}
		$tekst = $wrappedDescription !== null ? $wrappedDescription : mb_wordwrap($tekst, $laengde, "\n", true);
		$nytekst = "";
		if (strstr($tekstinfo, 'ordrelinjer')) {
			list($tmp, $Opkt) = explode("_", $tekstinfo);
		}
		for ($z = 1; $z <= strlen($tekst); $z++) {
			$tegn = substr($tekst, $z - 1, 1);
			$nytekst = $nytekst . $tegn;
			if (strstr($tegn, "\n")) {
				$nytekst = trim($nytekst);
				if (strlen($nytekst) >= 1 || $wrappedDescription !== null) {
					$tmp = $y;
					if ($y >= $Opkt) {
						$y = skriv($id, $str, $fed, $italic, $color, $nytekst, $tekstinfo, $x, $y, $format, $form_font, $formular, __LINE__);
					}
					if ($y != $tmp) { #aendret 2011.01.27 grundet manglende linje efter sideskift - saldi_2 ordre id 3310
						#					if ($y<$Opkt) {
						# sikring af ombrudt tekst v. sideskift.
						$y = skriv($id, $str, $fed, $italic, $color, $nytekst, $tekstinfo, $x, $y, $format, $form_font, $formular, __LINE__);
					}
					$y = $y - $linespace;
				}
				$nytekst = "";
			}
		}
		$nytekst = trim($nytekst);
		if (strlen($nytekst) >= 1) {
			$y = skriv($id, $str, $fed, $italic, $color, $nytekst, $tekstinfo, $x, $y, $format, $form_font, $formular, __LINE__);
		}
		if ($lokation) {
			$lokation = mb_wordwrap($lokation, $laengde, "\n", true);
			$lok_lines = explode("\n", $lokation);
			foreach ($lok_lines as $lok_line) {
				$lok_line = trim($lok_line);
				if (strlen($lok_line) >= 1) {
					$y = $y - $linespace;
					$y = skriv($id, $str, $fed, $italic, $color, $lok_line, $tekstinfo, $x, $y, $format, $form_font, $formular, __LINE__);
				}
			}
		}
		if ($vare_note) {
			$y = $y - $linespace;
			$y = skriv($id, $str, $fed, $italic, $color, $vare_note, $tekstinfo, $x, $y, $format, $form_font, $formular, __LINE__);
		}
		return $y;
		print "<!--function ombryd slut-->";
	}
}

if (!function_exists('find_form_tekst')) {
	function find_form_tekst($id, $sidetekst, $formular, $y_pos, $linjeafstand, $pos_part)
	{
		print "<!--function find_form_tekst start-->";
		global $bruger_id, $brugernavn, $brugsamletpris;
		global $deb_valuta, $deb_valutakurs;
		global $formularsprog;
		global $gebyr;
		global $htmfp;
		global $ialt;
		global $lev_nr;
		#	global $linjeafstand;
		global $moms, $momsgrundlag;
		global $psfp;
		global $ref, $hvem, $regnaar, $returside;
		global $side, $sum;
		global $transportsum;
		global $valuta, $valutakurs, $vis_saet;
		global $ya;


		$dk_transportsum = dkdecimal($transportsum, 2);
		if (!$deb_valutakurs)
			$deb_valutakurs = 100; #20140628

			$id *= 1;
		$pre_xa = "";
		$preside = $side - 1;
		$udskriv = 1;

		#	if ($pospart==2) $y_pos = $y_pos - $linjeafstand;
		if ($pos_part)
			$pos_part = "and ya = '" . $pos_part . "'";
		else
			$pos_part = "";

		if ($side == "1")
			$qtxt = "select * from formularer where formular = $formular and (side = 'A' or side = '1') and lower(sprog)='$formularsprog'";
		if ($sidetekst == 'S')
			$qtxt = "select * from formularer where formular = $formular and side ='S' and lower(sprog)='$formularsprog'";
		elseif ($side != "1")
			$qtxt = "select * from formularer where formular = $formular and (side = 'A' or side = '!1') and lower(sprog)='$formularsprog' $pos_part order by xb, xa";
		$query = db_select("$qtxt", __FILE__ . " linje " . __LINE__);

		// Check if PBS is set and setting is enabled to replace payment instructions
		$pbs_replace_payment_text = false;
		if ($id) {
			$qtxt_pbs = "select pbs, udskriv_til from ordrer where id = '$id'";
			$r_pbs = db_fetch_array(db_select($qtxt_pbs, __FILE__ . " linje " . __LINE__));
			$pbs_check = trim($r_pbs['pbs']);
			if ($pbs_check && ($pbs_check == 'BS' || $pbs_check == 'FI' || strstr($r_pbs['udskriv_til'], 'PBS'))) {
				$qtxt_setting = "select var_value from settings where var_name = 'pbs_auto_email' and var_grp = 'invoice_settings'";
				$r_setting = db_fetch_array(db_select($qtxt_setting, __FILE__ . " linje " . __LINE__));
				if ($r_setting && $r_setting['var_value'] == 'on') {
					$pbs_replace_payment_text = true;
				}
			}
		}

		while ($row = db_fetch_array($query)) {
			// Handle specific payment instruction formularer IDs when PBS is set
			// Groups: (546, 1911, 2611) = first line, (539, 1882, 2582) = second line, (559, 1883, 2583) = third line
			// Show all three IDs from the first group (546, 1911, 2611) with PBS text, hide all others
			if ($pbs_replace_payment_text) {
				$formularer_id = $row['id'];
				if ($formularer_id == 546 || $formularer_id == 1911 || $formularer_id == 2611) {
					// Hide all IDs from the first group
					$row['beskrivelse'] = '';
					$udskriv = 0;
				} elseif ($formularer_id == 539 || $formularer_id == 1882 || $formularer_id == 2582 ||
					$formularer_id == 559 || $formularer_id == 1883 || $formularer_id == 2583) {
					// Hide all IDs from the second and third groups
					$row['beskrivelse'] = '';
				$udskriv = 0;
					}
					if($formularer_id == 549 || $formularer_id == 1909 || $formularer_id == 2609 || $formularer_id == 850 || $formularer_id == 1910 || $formularer_id == 2610 || $formularer_id == 849 || $formularer_id == 1908 || $formularer_id == 2608 || $formularer_id == 520 || $formularer_id == 1907 || $formularer_id == 2607 || $formularer_id == 848 || $formularer_id == 1906 || $formularer_id == 2606 || $formularer_id == 521 || $formularer_id == 1905 || $formularer_id == 2605 || $formularer_id == 847 || $formularer_id == 1894 || $formularer_id == 2594) {
						$row['beskrivelse'] = '';
						$udskriv = 0;
					}
					if($formularer_id == 525 || $formularer_id == 1893 || $formularer_id == 2593){
						$row['beskrivelse'] = 'Fakturaen er tilmeldt betalingsservice';
					}
			}
			$z = -1;
			$y = 0;
			$streng = array();
			$streng[$y] = NULL;
			$if = array();
			if (in_array((int)$formular, array(6, 7, 8), true)) {
				$row['beskrivelse'] = formReminderDeadlineText((int)$id, $row['beskrivelse']);
			}
			for ($x = 0; $x < strlen($row['beskrivelse']); $x++) { # strengen loebes igennem
				if (((substr($row['beskrivelse'], $x, 1) == "$") || ($z == $y)) && (substr($row['beskrivelse'], 0, 4) != "+73<")) { #hvis strengen er en variabel eller en betalingskode
					if (!isset($if[$y]))
						$if[$y] = 0;
					if ($if[$y] != '1' && $z != $y)
						$y++; #Hvis enden af strengen ikke er naaet
						$z = $y;
					#|| ($streng[$y]=="betalingsid" && substr($row['beskrivelse'],$x,1)=="(")
					if ((substr($row['beskrivelse'], $x, 1) != " " && substr($row['beskrivelse'], $x, 1) != ";")) { # alm variabel opbygges
						if (!isset($if[$y]))
							$if[$y] = NULL;
						if (($if[$y] == '1') && (substr($row['beskrivelse'], $x, 1) == ")")) { # opbygning af "if-variabel" slut
							#						$streng[$y]=substr($streng[$y],0,strlen($streng[$y])-1);
							list($if_tabel, $if_variabel) = explode("_", $streng[$y], 2); #07.10.2007 -->
							if (substr($if_tabel, 1) == "ordre") {
								$qtxt = "select $if_variabel from ordrer where id=$id";
								$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
								$tmp = $r[$if_variabel];
								if (!$tmp) { #Variablen er ikke fundet så der skal ikke udskrives noget.
									$udskriv = 0;
									$row['beskrivelse'] = "";
									$x = 0;
									$y = 0;
								} # <-- 07.10.2007
							}
							$if_nr = $y;
							$streng[$y] = '';
							#							$if[$y+1]='!'; # Kun 1 if accepteres. - 20121109
							$if[$y] = '0';
							$y++;
						} else { # if-variabel opbygning fortsætter
							if (!isset($streng[$y]))
								$streng[$y] = NULL;
							$streng[$y] = $streng[$y] . substr($row['beskrivelse'], $x, 1);
						}
					} else { #alm variabel opbygning slut
						$y++;
						$streng[$y] = NULL;
						if (substr($row['beskrivelse'], $x, 1) == "(")
							$streng[$y] = ";";
						if (substr($row['beskrivelse'], $x, 1) != ";")
							$streng[$y] = " ";
					}
				} else { #Hivs strengen ikke er en variabel eller en batalingskode
					if (!isset($streng[$y]))
						$streng[$y] = NULL;
					$streng[$y] .= substr($row['beskrivelse'], $x, 1);
					if ($streng[$y] == 'if(') { #Så skal der tjekkes om variablen mellem i parantesen har en værdi
						$if[$y] = '1'; # når $if[$y] skal variablen opbygges
						$streng[$y] = ''; # 'if(' er ikke en del af variablen.
					} elseif ($streng[$y] == 'if(!') {
						$if[$y] = '2';
						$streng[$y] = '';
					} # endif
				} # end if-else
			} # endfor ($x=0; $x<strlen($row['beskrivelse'])
			$streng_antal = $y;
			$ny_streng = $q2 = NULL;
			for ($x = 0; $x <= $streng_antal; $x++) {
				$if[$x] = NULL;
				if (isset($streng[$x]) && substr($streng[$x], 0, 1) == "$") {
					$streng[$x] = substr($streng[$x], 1);
					list($tabel, $variabel) = explode("_", $streng[$x], 2);

					if (($tabel == "ordre") && (($variabel == "lev_navn") || ($variabel == "lev_addr1") || ($variabel == "lev_addr2") || ($variabel == "lev_postnr") || ($variabel == "lev_bynavn") || ($variabel == "lev_kontakt")) && (($formular == 3) || get_settings_value("showBothAddrExtra", "ordre", "off") === "on")) {
						$variabel = tjek_lev_addr($variabel, $id, $formular);
					}
					if ($tabel == "afdeling" && $variabel == "note") {
						$qtxt = "select afd from ordrer where id=$id";
						if ($tmp = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))[0]) {
							$qtxt = "select box2 from grupper where art = 'AFD' and kodenr='$tmp'";
							$streng[$x] = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))[0];
						}
					}
					if ($tabel == "ordre") {
						if (strtolower($variabel) == 'creditedinvoice') {
							$qtxt = "select kred_ord_id from ordrer where id=$id";
							if ($tmp = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))[0]) {
								$qtxt = "select fakturanr from ordrer  where id = '$tmp'";
								$streng[$x] = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))[0];
								$q2 = $variabel = NULL;
							}
						} elseif ($variabel == "rykkerdate")
							$variabel = "fakturadate";
						if ($variabel == "tlf")
							$variabel = "phone";
						if ($variabel) {
							$qtxt = "select $variabel from ordrer where id=$id";
							$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
						}
					} elseif ($tabel == "eget" || $tabel == "egen") {
						$db_variabel = ($variabel == 'cvr') ? 'cvrnr' : (($variabel == 'fax') ? 'mobile' : $variabel);
						$q2 = db_select("select $db_variabel as $variabel from adresser where art='S'", __FILE__ . " linje " . __LINE__);
					} elseif ($tabel == "adresser" || $tabel == "konto") {
						if ($variabel == 'udtog') {
							// 20260805 MJ konto_udtog: udestående saldo fra openpost
							// 20260812 MJ Konverter beløb per-række via valuta/valutakurs som skyldig/forfalden
							if ($formular == 11) {
								$kid = (int)$id;
							} else {
								$r2 = db_fetch_array(db_select("select konto_id from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
								$kid = (int)$r2['konto_id'];
							}
							$_udtog_q   = db_select("select amount,valuta,valutakurs from openpost where konto_id='$kid' and udlignet='0'", __FILE__ . " linje " . __LINE__);
							$_udtog_sum = 0;
							while ($_udtog_r = db_fetch_array($_udtog_q)) {
								$_udtog_valuta = $_udtog_r['valuta'] ?: 'DKK';
								$_udtog_kurs   = (float)($_udtog_r['valutakurs'] ?: 100);
								$_udtog_dkk    = $_udtog_r['amount'] * $_udtog_kurs / 100;
								if ($deb_valuta != 'DKK' && $deb_valuta != $_udtog_valuta)
									$_udtog_amount = $_udtog_dkk * 100 / $deb_valutakurs;
								elseif ($deb_valuta == $_udtog_valuta)
									$_udtog_amount = $_udtog_r['amount'];
								else
									$_udtog_amount = $_udtog_dkk;
								if ($deb_valuta == 'DKK')
									$_udtog_amount = $_udtog_dkk;
								$_udtog_sum += $_udtog_amount;
							}
							$streng[$x] = dkdecimal(afrund($_udtog_sum, 2), 2);
							$q2 = NULL;
						} elseif ($variabel == 'valuta') {
							$qtxt = "select gruppe from adresser where id='$id'";
							$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							$qtxt = "select box3 as valuta from grupper where art='DG' and kodenr='$r2[gruppe]' ";
							$qtxt .= "and fiscal_year = $regnaar";
							$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
						} else {
							$db_variabel = ($variabel == 'cvr') ? 'cvrnr' : (($variabel == 'fax') ? 'mobile' : $variabel);
							$q2 = db_select("select $db_variabel as $variabel from adresser where id='$id'", __FILE__ . " linje " . __LINE__);
						}
					} elseif ($tabel == "kunde") {
						$db_variabel = ($variabel == 'cvr') ? 'cvrnr' : (($variabel == 'fax') ? 'mobile' : $variabel);
						$q2 = db_select("select $db_variabel as $variabel from adresser where art='D' and id=$id", __FILE__ . " linje " . __LINE__);
					} elseif ($tabel == "levering") {
						$q2 = db_select("select $variabel from batch_salg where ordre_id=$id and lev_nr=$lev_nr", __FILE__ . " linje " . __LINE__);
					} elseif ($tabel == "ansat") {
						$r2 = db_fetch_array(db_select("select id from adresser where art='S'", __FILE__ . " linje " . __LINE__));
						$q2 = db_select("select $variabel from ansatte where konto_id=$r2[id] and navn='$ref'", __FILE__ . " linje " . __LINE__);
					} elseif ($formular == 11 && ($tabel == "forfalden" || $tabel == "skyldig")) { #20191107 finder forfalden_sum / skyldig_sum på kontokort
						$opensum = 0;
						$dd = date("Y-m-d");
						$qtxt = "select * from openpost where konto_id='$id' and udlignet='0'";
						$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
						while ($r2 = db_fetch_array($q2)) {
							if (!$r2['valuta']) {
								$r2['valuta'] = 'DKK';
							}
							if (!$r2['valutakurs']) {
								$r2['valutakurs'] = 100;
							}
							$valuta = $r2['valuta'];
							$valutakurs = (float) $r2['valutakurs'];
							$dkkamount = $r2['amount'] * $valutakurs / 100;
							if ($deb_valuta != "DKK" && $deb_valuta != $valuta)
								$amount = $dkkamount * 100 / $deb_valutakurs;
							elseif ($deb_valuta == $valuta)
								$amount = $r2['amount'];
							else
								$amount = $dkkamount;
							if ($deb_valuta == 'DKK')
								$amount = $dkkamount;
							if ($tabel == 'skyldig' || $dd >= $r2['forfaldsdate'])
								$opensum += afrund($amount, 2);
						}
						$q2 = NULL;
						$sum = dkdecimal($opensum, 2);
					} elseif ($tabel == "forfalden" || $tabel == "rykker") { # finder forfalden_sum på rykker - $tabel=="rykker" indsat 14.04.08
						// 20261126 ASR Review I5: the fee this reminder carries (capped when it was made), in its currency; the fee item's
						// price only for a form that is no reminder
						$gebyr = formReminderLetterFee((int)$id, (int)$formular, (string)$formularsprog, (string)$deb_valuta, (float)$deb_valutakurs);
						$r2 = db_fetch_array(db_select("select yb from formularer where beskrivelse='GEBYR' and formular='$formular' and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__));
						$rentevare = (int) $r2['yb'];
						$rente = 0; #20141211
						$q2 = db_select("select * from ordrelinjer where ordre_id = '$id' and vare_id = '$rentevare'", __FILE__ . " linje " . __LINE__);
						while ($r2 = db_fetch_array($q2))
							$rente += $r2['pris'];
						$forfalden = 0;
						// 20261126 ASR Review GPT-R-8: the open items rykkerprint() leaves out of the lines are not in the balance either
						$pdfTreatment = $id ? formReminderPdfTreatment((int)$id) : array('carried' => false, 'suffix' => '', 'skip' => array());
						$q2 = db_select("select * from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
						while ($r2 = db_fetch_array($q2)) {
							$amount = 0;    #Tilføjet 20110822 grundet 2x forfaldent
							$dkkamount = 0; #Tilføjet 20110822 grundet 2x forfaldent
							if ($r2['enhed'] && in_array((int)$r2['enhed'], $pdfTreatment['skip'], true)) continue;
							if ($r2['enhed']) {
								$qtxt = "select amount,valuta,valutakurs from openpost where id='$r2[enhed]'";
								$r3 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
								if (!$r3['valuta'])
									$r3['valuta'] = 'DKK';
								if (!$r3['valutakurs'])
									$r3['valutakurs'] = 100;
								$valuta = $r3['valuta'];
								$valutakurs = (float) $r3['valutakurs'];
								$dkkamount = $r3['amount'] * $valutakurs / 100;
								if ($deb_valuta != "DKK" && $deb_valuta != $valuta)
									$amount = $dkkamount * 100 / $deb_valutakurs;
								elseif ($deb_valuta == $valuta)
									$amount = $r3['amount'];
								else
									$amount = $dkkamount;
							}
							if ($deb_valuta == 'DKK')
								$amount = $dkkamount;
							$forfalden += afrund($amount, 2); #20140628 finder forfalden_sum;
						}
						$q2 = NULL;
						$sum = dkdecimal($forfalden, 2);
						$gebyr = dkdecimal($gebyr, 2);
						$rente = dkdecimal($rente, 2);
						// 20261111 CL/ASR a link reminder's fee and interest that go on the next invoice say so in the letter text too
						// ($rykker_gebyr / $rykker_rente), as on the fee lines: "100,00 – opkræves på din næste faktura"
						if ($tabel == "rykker" && $id) {
							if ($pdfTreatment['carried']) {
								$gebyr .= $pdfTreatment['suffix'];
								if ($rente !== '0,00') $rente .= $pdfTreatment['suffix'];
							}
						}
					}
					if ($q2 && $tabel != "formular" && $tabel != "forfalden" && $tabel != "skyldig" && $tabel != "rykker") {
						$r2 = db_fetch_array($q2);
						if (strstr($variabel, 'date')) {
							$streng[$x] = dkdato($r2[$variabel]);
						} elseif ($variabel == 'momssats') {
							list($streng[$x], $tmp) = explode(",", dkdecimal($r2[$variabel], 2));
							$tmp = (float) $tmp;
							if ($tmp)
								$streng[$x] .= "," . $tmp;
						} elseif ($vis_saet && substr($variabel, 0, 5) == 'felt_') { #20150302
							if ($variabel == "felt_2") {
								$streng[$x] = dkdecimal($r2[$variabel], 2);
							} elseif ($variabel == "felt_3" || $variabel == "felt_4") {
								$r3 = db_fetch_array(db_select("select felt_4 from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
								if ((float)$r3['felt_4'] == 0) { #20261103 CL/SZ SD-797 a felt_4 that is no number counts as 0; '* 1' threw a TypeError
									$streng[$x] = '';
								} elseif ($variabel == "felt_3")
									$streng[$x] = $r2[$variabel];
								elseif ($variabel == "felt_4")
									$streng[$x] = dkdecimal($r2[$variabel], 2);
							} else
								$streng[$x] = $r2[$variabel];
						} elseif ($variabel == "afd" && $r2[$variabel]) {
							$r3 = db_fetch_array(db_select("select beskrivelse from grupper where art = 'AFD' and kodenr = '$r2[$variabel]'", __FILE__ . " linje " . __LINE__));
							($r3['beskrivelse']) ? $streng[$x] = $r3['beskrivelse'] : $streng[$x] = $r2[$variabel];
						} else {
							$streng[$x] = $r2[$variabel];
							if ($variabel == 'betalingsbet' && strtolower($formularsprog) == 'engelsk')
								if ($streng[$x] == 'Netto') $streng[$x] = "Net";
								elseif ($streng[$x] == 'Forud') $streng[$x] = "Prepayment";
								elseif ($streng[$x] == 'Kontant') $streng[$x] = "Cash";
								elseif ($streng[$x] == 'Kreditkort') $streng[$x] = "Credit Card";
								elseif ($streng[$x] == 'Efterkrav') $streng[$x] = "Cash on Delivery";
								elseif ($streng[$x] == 'Lb.Md') $streng[$x] = "Current month";

						}
					} else {
						if ($variabel == 'date')
							$streng[$x] = date("d-m-Y");
						if ($variabel == 'ialt')
							$streng[$x] = $ialt;
						if ($variabel == 'ialt_heltal')
							list($streng[$x], $tmp) = explode(",", $ialt);
						if ($variabel == 'ialt_decimal')
							list($tmp, $streng[$x]) = explode(",", $ialt);
						if ($variabel == 'ialt')
							$streng[$x] = $ialt;
						if ($variabel == 'moms')
							$streng[$x] = $moms;
						if ($variabel == 'momsgrundlag')
							$streng[$x] = $momsgrundlag;
						if ($variabel == 'preside')
							$streng[$x] = $preside;
						if ($variabel == 'nextside')
							$streng[$x] = $nextside;
						if ($variabel == 'side')
							$streng[$x] = $side;
						if ($variabel == 'sum')
							$streng[$x] = $sum;
						if ($variabel == 'sum_heltal')
							list($streng[$x], $tmp) = explode(",", $sum);
						if ($variabel == 'sum_decimal')
							list($tmp, $streng[$x]) = explode(",", $sum);
						if ($variabel == 'transportsum')
							$streng[$x] = $dk_transportsum;
						if ($variabel == 'forfaldsdato')
							$streng[$x] = find_forfaldsdato($id);
						if ($variabel == 'lev_nr')
							$streng[$x] = $lev_nr;
						if ($variabel == 'gebyr')
							$streng[$x] = $gebyr;
						if ($variabel == 'rente')
							$streng[$x] = $rente;
						if ($variabel == 'kontosaldo')
							$streng[$x] = dkdecimal(find_saldo($id), 2);
						if (strstr($variabel, 'betalingsid'))
							$streng[$x] = modulus_10($id);
						if ($variabel == 'betalingslink') {
							include_once("../includes/formFuncIncludes/paymentLink.php");
							$streng[$x] = paymentLink($id);
						}
						if ($variabel == 'grossWeight')
							$streng[$x] = dkdecimal(findWeight($id, 'grossWeight', $lev_nr), 2);
						if ($variabel == 'netWeight')
							$streng[$x] = dkdecimal(findWeight($id, 'netWeight', $lev_nr), 2);
					}
				}
				if ($if[$x] == "!" && $if[$x] != "0") {
					$if[$x + 1] == $streng[$x];
					$streng[$x] = '';
				} elseif (($if[$x]) && ($streng[$x])) {
					$streng[$x] = $if[$x] . " " . $streng[$x];
				}
				if (isset($streng[$x]))
					$ny_streng .= $streng[$x];
			} #endfor ($x=0; $x<=$streng_antal; $x++)
			if ($ny_streng && $udskriv) {
				if ($y_pos) {
					if (!$pre_xa || $pre_xa >= $row['xa']) {
						$y_pos = $y_pos - $linjeafstand;
						$pre_xa = $row['xa'];
					}
					$row['ya'] = $y_pos;
				}
				if ($variabel == 'notes') { #20211028
					$row['ya'] = ombryd($id, $row['str'], $row['fed'], $row['kursiv'], $row['color'], $ny_streng, 'tekster', $row['xa'], $row['ya'], $row['justering'], $row['font'], '75', $formular, '4');
				} else {
					skriv($id, "$row[str]", "$row[fed]", "$row[kursiv]", "$row[color]", "$ny_streng", 'header', "$row[xa]", "$row[ya]", "$row[justering]", "$row[font]", "$formular", __LINE__);
				}
			} # endif($ny_streng&&$udskriv)
			$udskriv = 1;
		} # endwhile
		if ($linjeafstand) $y_pos = $y_pos - $linjeafstand;
		return ($y_pos);
		print "<!--function find_form_tekst slut-->";
	}
}

if (!function_exists('find_forfaldsdato')) {
	function find_forfaldsdato($id)
	{
		print "<!--function find_forfaldsdato start-->";
		$q = db_select("select fakturadate, betalingsbet, betalingsdage from ordrer where id=$id", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		if ($r['fakturadate']) {
			$fakturadate = $r['fakturadate'];
			$betalingsbet = $r['betalingsbet'];
			$betalingsdage = $r['betalingsdage'];
		} else
			return '';
		list($faktaar, $faktmd, $faktdag) = explode("-", $fakturadate);
		$forfaldsaar = $faktaar;
		$forfaldsmd = $faktmd;
		$forfaldsdag = $faktdag;
		$slutdag = 31;
		if (($fakturadate) && in_array($betalingsbet, array("Netto", "netto", "Lb. md."))) { # Define ultimo
			while (!checkdate($forfaldsmd, $slutdag, $forfaldsaar)) {
				$slutdag--;
				if ($slutdag < 27)
					break 1;
			}
			if ($betalingsbet != "Netto") {
				$forfaldsdag = $slutdag;
			} # Saa maa det vaere lb. md
			$forfaldsdag = $forfaldsdag + $betalingsdage;
			while ($forfaldsdag > $slutdag) {
				$forfaldsmd++;
				if ($forfaldsmd > 12) {
					$forfaldsaar++;
					$forfaldsmd = 1;
				}
				$forfaldsdag = $forfaldsdag - $slutdag;
				$slutdag = 31;
				while (!checkdate($forfaldsmd, $slutdag, $forfaldsaar)) {
					$slutdag--;
					if ($slutdag < 27)
						break 1;
				}
			}
		}
		$forfaldsdato = dkdato($forfaldsaar . "-" . $forfaldsmd . "-" . $forfaldsdag);
		return $forfaldsdato;
		print "<!--function find_forfaldsdato slut-->";
	}
}

if (!function_exists('tjek_lev_addr')) {
	function tjek_lev_addr($variabel, $id, $formular = NULL)
	{
		print "<!--function tjek_lev_addr start-->";
		if ($variabel == "lev_navn")
			$tmp = "firmanavn";
		else
			$tmp = substr($variabel, 4);
		// 20260917 CL/LH The delivery note (formular 3) always uses the delivery address when one is set.
		// In "show both" mode the order's Show-delivery-address flag (vis_lev_addr) only gates the other forms.
		$vis_lev_cond = "";
		if ($formular != 3 && get_settings_value("showBothAddrExtra", "ordre", "off") === "on") {
			$vis_lev_cond = " and vis_lev_addr='on'";
		}
		$query = db_select("select $tmp from ordrer where id=$id and lev_navn!='' and lev_addr1!='' and lev_postnr!='' and lev_bynavn!=''$vis_lev_cond", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			return $variabel;
		} else {
			return $tmp;
		}
		print "<!--function tjek_lev_addr slut-->";
	}
}

if (!function_exists('modulus_10')) {
	function modulus_10($id)
	{
		print "<!--function modulus_10 start-->";
		# Genererer betalingsid for kortart 71.
		# Kortart 71 bestaar af 15 cifrer, hvor det sidste er kontrolciffer.
		global $formularsprog;

		$faktlen = 14;
		$kontolen = 0;
		if ($r = db_fetch_array(db_select("select xa,ya from formularer where formular=4 and art=0 and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__))) {
			$faktlen = (int) $r['xa'];
			$kontolen = (int) $r['ya'];
		} elseif ($r = db_fetch_array(db_select("select beskrivelse from formularer where formular=4 and beskrivelse like '%betalingsid(%' and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__))) {
			$streng = $r['beskrivelse'];
			$start = strpos($streng, 'betalingsid(') + 12; # 1 karakter efter startparantesen
			$slut = strpos($streng, ')');
			$len = $slut - $start;
			$streng = substr($streng, $start, $len);
			list($kontolen, $faktlen) = explode(",", $streng);
		}
		$r = db_fetch_array(db_select("select fakturanr, kontonr from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
		$fakturanr = trim($r['fakturanr']);
		$kontonr = trim($r['kontonr']);
		if (strpos($fakturanr, '-'))
			$fakturanr = '0';
		if (strlen($fakturanr) > $faktlen)
			$fakturanr = substr($fakturanr, -$faktlen);
		if (strlen($kontonr) > $kontolen)
			$kontonr = substr($kontonr, -$kontolen);
		$y = 0;



		while (strlen($fakturanr) < $faktlen)
			$fakturanr = '0' . $fakturanr;
		while (strlen($kontonr) < $kontolen)
			$kontonr = '0' . $kontonr;

		$betalingsid = $kontonr . $fakturanr;

		if (strlen($betalingsid) > 14)
			$betalingsid = substr($betalingsid, -14); #betalingsid reduceres til 14 cifre;
		elseif (strlen($betalingsid) < 14) {
			while (strlen($betalingsid) < 14)
				$betalingsid = '0' . $betalingsid; #betalingsid øges til 14 cifre;
		}

		$kontrol = array();
		for ($x = 13; $x >= 0; $x--) {
			if ($y == 0) {
				$kontrol[$x] = substr($betalingsid, $x, 1) * 2;
				if ($kontrol[$x] > 9)
					$kontrol[$x] = substr($kontrol[$x], 0, 1) + substr($kontrol[$x], 1, 1);
				$y = 1;
			} else {
				$kontrol[$x] = substr($betalingsid, $x, 1);
				$y = 0;
			}
			$kontrolsum = $kontrolsum + $kontrol[$x];
		}
		$kontrolciffer = 10 - substr($kontrolsum, -1, 1);
		if ($kontrolciffer == 10)
			$kontrolciffer = 0;
		$betalingsid = $betalingsid . $kontrolciffer;
		#		print "<BODY onLoad=\"JavaScript:alert('betalingsid = $betalingsid');\">";
		return ($betalingsid);
		print "<!--function modulus_10 slut-->";
	}
}

if (!function_exists('formularprint')) {
	function formularprint($id, $formular, $lev_nr, $charset, $udskriv_alle_til, $background_file = null, $printWorkDirectory = null)
	{
		print "<!--function formularprint start-->";

		($udskriv_alle_til == 'inkasso') ? $inkasso = 'on' : $inkasso = NULL;

		include("../includes/std_func.php");
		include("../includes/var2str.php");
		include_once("../includes/stdFunc/getKontaktEmail.php");

		global $bruger_id, $brugsamletpris;
		global $charset;
		global $db, $db_id, $dkdato;
		global $exec_path;
		global $form_id, $formularsprog, $psfp;
		global $htminitxt, $htmfp;
		global $gebyr;
		global $ialt;
		#	global $id;
		global $lev_nr, $linjeafstand, $logo, $logoart;
		global $mailantal, $mappe, $moms, $momsgrundlag, $momssats;
		global $nextside;
		global $pdftk, $ps2pdf, $printerid, $printfilnavn;
		global $ref, $hvem, $regnaar, $returside;
		global $s_id, $side, $sprog_id, $subtotal, $sum;
		global $transportsum;
		global $vis_saet, $weasyprint;
		global $y, $ya, $locat;
		$bgr = $psfp1 = $htmfp1 = $kommentarprint = $rvnr = $skjul_nul_lin = NULL;
		$folgeseddel = $mailantal = $nomailantal = 0;
		$mail_ordre_id = $mailDeliveryErrors = array();
		$side_x = 210;
		$side_y = 297;

		$side_x = afrund($side_x * 2.86, 0);
		$side_y = afrund($side_y * 2.86, 0);

		$preview = NULL;
		if(!$returside) $returside = if_isset($_GET, NULL, 'returside');
		$ps_ini = "%!\n%%Creator: Saldi\n%%Pages: 1\n%%BoundingBox: 0 0 $side_x $side_y\n%%EndComments\n<< /PageSize [$side_x $side_y] >> setpagedevice\n";
		#$ps_ini="%!\n%%Creator: Saldi\n%%Pages: 1\n%%EndComments\n";

		$form = array();

		$q = db_SELECT("select box2,box14 from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		$rabatvare_id = if_isset($r['box2'], 0);
		$brugsamletpris = $r['box14'];
		if ($vis_saet)
			$brugsamletpris = 'on';

		$bulkPrint = ($id == -1);
		if ($id == -1) {	# Saa er der flere fakturaer
			$ordre_antal = $_GET['ordre_antal'];
			$ordreliste = $_GET['skriv'];
			$ordre_id = explode(",", $ordreliste);
			if (strpos($formular, ",")) {
				list($formular, $folgeseddel) = explode(",", $formular);
			}
		} elseif (!is_numeric($id)) {
			$preview = 1;
			$ordre_id[0] = 0;
			$ordre_antal = 1;
		} else {
			$ordre_id[0] = $id;
			$ordre_antal = 1;
		}
		if ($formular == 3)
			$folgeseddel = 1;
		if ($formular != 3 && $folgeseddel) {
			for ($q = 0; $q < $ordre_antal; $q++) {
				$form[$q] = $formular;
				$r = db_fetch_array(db_select("select lev_addr1,lev_postnr from ordrer where id = $ordre_id[$q]", __FILE__ . " linje " . __LINE__));
				if ($r['lev_addr1'] && $r['lev_postnr']) {
					$form[$q] = 3;
					$ordre_antal++;
					for ($z = $ordre_antal; $z > $q; $z--) {
						$ordre_id[$z] = $ordre_id[$z - 1];
					}
					$q++;
					$form[$q] = $formular;
				}
			}
		}

		$qtxt = "select box6,box12 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$vis_saet = trim($r['box12']);
		if ($vis_saet)
			$brugsamletpris = 'on';

		$r = db_fetch_array(db_select("select * from grupper where art='DIV' and kodenr='3'", __FILE__ . " linje " . __LINE__));

		// Get VAT settings from settings table
		$vatPrivateCustomers = get_settings_value("vatPrivateCustomers", "ordre", "");
		$vatBusinessCustomers = get_settings_value("vatBusinessCustomers", "ordre", "");
		// $id is the order id check if it is a business customer (erhverv) or private customer (privat)
		if ($id) {
			$qtxt = "SELECT adresser.kontotype FROM ordrer,adresser WHERE ordrer.id = '$id' AND adresser.id=ordrer.konto_id";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$kontotype = if_isset($r, 0, 'kontotype');
			if ($kontotype == 'erhverv') {
				$incl_moms = $vatBusinessCustomers; // Use business customer VAT setting for business customers
			} else {
				$incl_moms = $vatPrivateCustomers; // Use private customer VAT setting for private customers
			}
		}

		if ($folgeseddel) {
			$kommentarprint = $r['box3'];
			$skjul_nul_lin = $r['box8'];
		}
		$fsize = filesize("../includes/faktinit.ps");
		$initfil = fopen("../includes/faktinit.ps", "r");
		$ps_ini = $ps_ini . fread($initfil, $fsize);
		fclose($initfil);
		$fsize = filesize("../includes/faktinit.htm");
		$initfil = fopen("../includes/faktinit.htm", "r");
		$htm_ini = fread($initfil, $fsize);
		fclose($initfil);

		if ($printWorkDirectory !== null || !empty($GLOBALS['saldi_pdf_only'])) {
			// The CLI renderer or scheduled sender owns this private per-render directory and its cleanup.
			$mappe = $printWorkDirectory ?? (string)($GLOBALS['saldi_pdf_work_dir'] ?? '');
			if ($mappe === '' || !is_dir($mappe) || is_link($mappe)) {
				throw new RuntimeException('Missing private invoice render directory');
			}
		} else {
			if (!file_exists("../temp/$db")) {
				mkdir("../temp/$db", 0775);
			}
			$mappe = "../temp/$db/" . abs($bruger_id);
			if (!$inkasso) {
				system("rm -r " . escapeshellarg($mappe));
			}
			if (!is_dir($mappe)) {
				mkdir($mappe, 0775);
			}
		}
		if ($ordre_antal > 1) {
			$printfilnavn = 'udskrift';
			if ($formular <= 1)
				$printfilnavn = "tilbud";
			if ($formular == 2)
				$printfilnavn = "ordrebek";
			if ($formular == 3)
				$printfilnavn = "flg_seddel";
			if ($formular == 4)
				$printfilnavn = "faktura";
			if ($formular == 9)
				$printfilnavn = "plukliste";
			if ($formular == 12)
				$printfilnavn = "creditorSuggestion";
			if ($formular == 13)
				$printfilnavn = "creditorOrder";
			if ($formular == 14)
				$printfilnavn = "creditorInvoice";
			#		$psfp1=fopen("$mappe/$printfilnavn.ps","w");
			#		$htmfp1=fopen("$mappe/$printfilnavn.htm","w");
		}
		$printBatchName = $printfilnavn ?? 'udskrift';
		$printBatchDocuments = array();
		unset($_SESSION['printBatch']);
		for ($o = 0; $o < $ordre_antal; $o++) {
			$printBatchIndex = null;
			#		$psfp=$psfp1;
			#		$htmfp=$htmfp1;
			$ordre_id[$o] *= 1;
			if (isset($form[$o]))
				$formular = $form[$o];
			$varenr = array();
			$lev_varenr = array();
			$leveres = array();
			$leveret = array();
			$vare_id = array();
			$linje_id = array();
			$antal = array();
			$tidl_lev = array();
			$rest = array();
			$enhed = array();
			$rabat = array();
			$momssats = array();
			$pris = array();
			$l_sum = array();
			$linjesum = array();
			$sum = '';
			$transportsum = 0;
			if ($preview) {
				$ref = 'Egen ref';
				$ordrenr = 'Ordrenummer';
				$fakturanr = 'Fakturanummer';
				$mail_fakt = '';
				$email[0] = 'Kundens email';
				$pbs = '';
			} else {
				$qtxt = "select afd,status,email,ordrenr,fakturanr,mail_fakt,pbs,art,ref,hvem,sprog,udskriv_til,mail_subj,mail_text,dokument,procenttillag ";
				$qtxt .= "from ordrer where id = '$ordre_id[$o]'";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				$row = db_fetch_array($q);
				$status = $row['status'];
				$afd = $row['afd'];
				$art = $row['art'];
				$ref = $row['ref'];
				$hvem = $row['hvem'];
				$ordrenr = $row['ordrenr'];
				if (!$udskriv_alle_til)
					$udskriv_til = $row['udskriv_til'];
				else
					$udskriv_til = $udskriv_alle_til;
				// 20261019 CL/ASR tools/stripe_invoice_pdf.php (no session) runs the engine in inkasso mode
				// to get a PDF back; force the mail path regardless of the order's print channel.
				if (!empty($GLOBALS['saldi_pdf_only'])) $udskriv_til = 'email';
				// 20261025 CL/ASR "E-mail med link" is mailed like e-mail; formSendMailEntry() reads the order's
				// stored Udskriv til and sends the link mail instead of attaching the PDF.
				if ($udskriv_til === 'Link') $udskriv_til = 'email';

				// Check if PBS is set and setting is enabled to automatically send email
				$pbs = trim($row['pbs']);
				$debug_file = "../temp/$db/pbs_email_debug.log";
				$debug_msg = "\n" . date("Y-m-d H:i:s") . " - formfunk.php PBS Email Debug for order ID: $ordre_id[$o]\n";
				$debug_msg .= "PBS value: " . var_export($pbs, true) . "\n";
				$debug_msg .= "udskriv_til: " . var_export($udskriv_til, true) . "\n";
				$debug_msg .= "udskriv_alle_til: " . var_export($udskriv_alle_til, true) . "\n";

				if ($pbs && ($pbs == 'BS' || $pbs == 'FI' || strstr($row['udskriv_til'], 'PBS'))) {
					$debug_msg .= "PBS condition met\n";
					$qtxt_setting = "select var_value from settings where var_name = 'pbs_auto_email' and var_grp = 'invoice_settings'";
					$r_setting = db_fetch_array(db_select($qtxt_setting, __FILE__ . " linje " . __LINE__));
					$debug_msg .= "Setting query: $qtxt_setting\n";
					$debug_msg .= "Setting result: " . var_export($r_setting, true) . "\n";
					$debug_msg .= "Order email: " . var_export($row['email'], true) . "\n";
					$debug_msg .= "Status: " . var_export($status, true) . "\n";
					$debug_msg .= "Art: " . var_export($art, true) . "\n";

					if ($r_setting && $r_setting['var_value'] == 'on' && $row['email'] && $status >= 3 && $art == 'DO') {
						$debug_msg .= "All conditions met - setting mail_fakt to 'on'\n";
						// Automatically set mail_fakt to send email
						$mail_fakt = 'on';
						if (!$udskriv_alle_til && $udskriv_til != 'email') {
							$debug_msg .= "Changing udskriv_til from '$udskriv_til' to 'email'\n";
							$udskriv_til = 'email';
						}
						$debug_msg .= "Final mail_fakt: " . var_export($mail_fakt, true) . "\n";
						$debug_msg .= "Final udskriv_til: " . var_export($udskriv_til, true) . "\n";
					} else {
						$debug_msg .= "Conditions NOT met:\n";
						$debug_msg .= "  - Setting enabled: " . ($r_setting && $r_setting['var_value'] == 'on' ? 'YES' : 'NO') . "\n";
						$debug_msg .= "  - Has email: " . ($row['email'] ? 'YES (' . $row['email'] . ')' : 'NO') . "\n";
						$debug_msg .= "  - Status >= 3: " . ($status >= 3 ? 'YES (' . $status . ')' : 'NO (' . $status . ')') . "\n";
						$debug_msg .= "  - Art == DO: " . ($art == 'DO' ? 'YES (' . $art . ')' : 'NO (' . $art . ')') . "\n";
					}
				} else {
					$debug_msg .= "PBS condition NOT met\n";
				}
				file_put_contents($debug_file, $debug_msg, FILE_APPEND);
				if ($udskriv_til == 'ingen') { #20170501
					return 'OK';
					exit;
				}
				$fakturanr = $row['fakturanr'];
				($inkasso) ? $mail_fakt = 'on' : $mail_fakt = $row['mail_fakt'];
				$email[0] = $row['email'];
				// Combine order email with type-specific kontakt_emails
				$r_ke = db_fetch_array(db_select("SELECT konto_id FROM ordrer WHERE id = '$ordre_id[$o]'", __FILE__ . " linje " . __LINE__));
/* 20260422 Made remark by phr as is must nog send to more mails when not asked to
				if ($r_ke && $r_ke['konto_id']) {
					$ke_type = '';
					if ($formular == 0 || $formular == 1) $ke_type = 'tilbud';
					elseif ($formular == 2) $ke_type = 'ordre';
					elseif ($formular == 4 || $formular == 5) $ke_type = 'faktura';
					elseif ($formular >= 6) $ke_type = 'rykker';
					if ($ke_type) {
						$ke_emails = getAllKontaktEmails($r_ke['konto_id'], $ke_type);
						if ($ke_emails) {
							// Merge order email + kontakt_emails, deduplicate
							$all = array_filter(array_map('trim', preg_split('/[;,]/', $email[0] . ';' . $ke_emails)));
							$email[0] = implode(';', array_unique($all));
						}
					}
				}
*/
				if ($email[0] && ($udskriv_alle_til == 'email' || $udskriv_alle_til == 'Link'))
					$mail_fakt = 'on';
				$pbs = $row['pbs'];
				$mail_subj = $row['mail_subj'];
				$mail_text = $row['mail_text'];
				$mail_bilag = $row['dokument'];
				$procenttillag = (float) $row['procenttillag'];
				#	$ordresum=$row['sum'];
				#	$ordremomssum=$row['moms'];
				$formularsprog = strtolower($row['sprog']);

				if (!$formularsprog)
					$formularsprog = "dansk";
				// Per-form print-language lock (set in the visual form editor):
				// force the whole print into one language regardless of the
				// customer's language. No lock file => behaviour unchanged.
				// 20261005 Sawaneh G6.1 (FE3): the lock lives in the settings table (a lock file from before is moved there).
				include_once(__DIR__ . '/formEditorState.php');
				$fe_pl_sprog = fe_printlang_get($db_id, (int) $formular);
				if ($fe_pl_sprog !== '') {
					// value is interpolated into SQL below; restrict to a safe charset.
					$fe_lang = preg_replace('/[^\p{L}\p{N} ._\-]/u', '', $fe_pl_sprog);
					if ($fe_lang !== '') $formularsprog = strtolower($fe_lang);
				}
				if (($formular == 4) || ($formular == 5)) {
					if (!$fakturanr) { #20130508
						return ("Fakturering afbrudt ($ordre_id[$o] -> $ordrenr -> Fakturanr mangler) ");
					} elseif ($row['status'] < 3) { #20130508
						return ("Fakturering afbrudt (Status ikke opdateret)");
					} elseif ($row['art'] == "DK")
						$formular = 5;
					else
						$formular = 4;
				}
				$y = 185;
				$antal_ordrelinjer = 25;
				$x = 0;

				$qtxt = "select adresser.gruppe,ordrer.procenttillag from ordrer,adresser ";
				$qtxt .= "where ordrer.id = '$ordre_id[$o]' and adresser.id=ordrer.konto_id";
				$r = db_fetch_array(db_SELECT($qtxt, __FILE__ . " linje " . __LINE__));
				$gruppe = (int) $r['gruppe'];
				$procenttillag = $r['procenttillag'];
				$qtxt = "select box8 from grupper where art='DG' and kodenr='$gruppe' and fiscal_year = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$b2b = $r['box8'];
			}
			if ($afd) {
				$r = db_fetch_array(db_select("select beskrivelse,box1 from grupper where art = 'AFD' and kodenr = '$afd'", __FILE__ . " linje " . __LINE__));
				$afd_navn = $r['beskrivelse'];
				$afd_lager = $r['box1'];
			} else {
				$afd_navn = NULL;
				$afd_lager = NULL;
			}

			#$bgr="bg";
			// if ($formular == 5 && file_exists("../logolib/$db_id/kreditnota_bg.pdf"))
			// 	$bgr = "kreditnota_bg";
			// elseif ($formular >= 3 && file_exists("../logolib/$db_id/faktura_bg.pdf"))
			// 	$bgr = "faktura_bg";
			// elseif ($formular == 2 && file_exists("../logolib/$db_id/ordrer_bg.pdf"))
			// 	$bgr = "ordrer_bg";
			// elseif ($formular <= 1 && file_exists("../logolib/$db_id/tilbud_bg.pdf"))
			// 	$bgr = "tilbud_bg";
			// elseif (file_exists("../logolib/$db_id/bg.pdf"))
			// 	$bgr = "bg";
			// <?php
/* 			if ($background_file && file_exists($background_file)) {
				$bgr = basename($background_file, '.pdf'); // e.g. 'English_ordrer_bg'
				$background_pdf_path = $background_file;
			} else { */
				// Determine background type based on formular type
				$bg_type = 'bg';
				if ($formular == 5) $bg_type = "kreditnota_bg";
				elseif ($formular >= 3) $bg_type = "faktura_bg";
				elseif ($formular == 2) $bg_type = "ordrer_bg";
				elseif ($formular <= 1) $bg_type = "tilbud_bg";

				// Initialize variables
				$bgr = $bg_type;
				$background_pdf_path = "../logolib/$db_id/$bg_type.pdf"; // Fallback default

				// Helper to check for file existence and set path
				$found = false;

				// Normalize language
				$lang_lower = strtolower($formularsprog);
				$is_default_lang = ($lang_lower == 'dansk' || $lang_lower == 'danish');

				// 1. Check Department + Language Specific (if not Default)
				if ($afd > 0 && !$is_default_lang) {
					$lang_suffix = $lang_lower . "_";
					$check_path = "../logolib/$db_id/$afd/{$lang_suffix}{$bg_type}.pdf";
					if (file_exists($check_path)) {
						$bgr = $bg_type . $lang_suffix;
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 2. Check Department + Default (Dansk/No prefix)
				if (!$found && $afd > 0) {
					$check_path = "../logolib/$db_id/$afd/$bg_type.pdf";
					if (file_exists($check_path)) {
						$bgr = $bg_type;
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 3. Check Department + Generic + Language Specific (if not Default)
				if (!$found && $afd > 0 && !$is_default_lang) {
					$lang_suffix = $lang_lower . "_";
					$check_path = "../logolib/$db_id/$afd/{$lang_suffix}bg.pdf";
					if (file_exists($check_path)) {
						$bgr = "bg" . $lang_suffix;
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 4. Check Department + Generic + Default
				if (!$found && $afd > 0) {
					$check_path = "../logolib/$db_id/$afd/bg.pdf";
					if (file_exists($check_path)) {
						$bgr = "bg";
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 5. Check Global + Language Specific (if not Default)
				if (!$found && !$is_default_lang) {
					$lang_suffix = $lang_lower . "_";
					$check_path = "../logolib/$db_id/{$lang_suffix}{$bg_type}.pdf";
					if (file_exists($check_path)) {
						$bgr = $bg_type . $lang_suffix;
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 6. Check Global + Default (Dansk) - explicit check
				if (!$found) {
					$check_path = "../logolib/$db_id/$bg_type.pdf";
					if (file_exists($check_path)) {
						$bgr = $bg_type;
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 7. Check Global + Generic + Language Specific (if not Default)
				if (!$found && !$is_default_lang) {
					$lang_suffix = $lang_lower . "_";
					$check_path = "../logolib/$db_id/{$lang_suffix}bg.pdf";
					if (file_exists($check_path)) {
						$bgr = "bg" . $lang_suffix;
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

				// 8. Check Global + Generic + Default (Last Resort) - already set as default at top, but explicit check here helps logic flow
				if (!$found) {
					$check_path = "../logolib/$db_id/bg.pdf";
					if (file_exists($check_path)) {
						$bgr = "bg";
						$background_pdf_path = $check_path;
						$found = true;
					}
				}

			/* } */
			print "<!-- kommentar for at skjule uddata til siden \n";
			if (!file_exists("../logolib/$db_id"))
				mkdir("../logolib/$db_id");
			if (file_exists($pdftk) && (file_exists("../logolib/$db_id/$bgr.pdf") || ($background_pdf_path && file_exists($background_pdf_path)))) {
				$logoart = 'PDF';
			} elseif ($udskriv_til == 'PDF-tekst') {
				$logoart = 'PDF';
				// } elseif (file_exists("../logolib/$db_id/$formular.ps")) {
				// 	$logo = "../logolib/$db_id/$formular.ps";
				// 	$logoart = 'PS';
				// } elseif (file_exists("../logolib/$db_id/$bgr.ps")) {
				// 	$logo = "../logolib/$db_id/$bgr.ps";
				// 	$logoart = 'PS';
			} elseif($afd > 0 && file_exists("../logolib/$db_id/afd$afd/$formular.ps")) {

				$logo = "../logolib/$db_id/afd$afd/$formular.ps";
				$logoart = 'PS';
				$logo_found = true;
			} elseif ($afd > 0 && file_exists("../logolib/$db_id/afd$afd/$bgr.ps")) {
				$logo = "../logolib/$db_id/afd$afd/$bgr.ps";
				$logoart = 'PS';
				$logo_found = true;
			} else {
				$query = db_select("select * from formularer where formular = '$formular' and art = '1' and beskrivelse = 'LOGO' and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__);
				if ($row = db_fetch_array($query)) {
					$logo_X = $row['xa'] * 2.86;
					$logo_Y = $row['ya'] * 2.86;
				} else {
					$logo_X = 430;
					$logo_Y = 758;
				}
				if (file_exists("../logolib/logo_$db_id.eps"))
					$logo = "../logolib/logo_$db_id.eps";
				else
					$logo = "../logolib/logo.eps";
				$logoart = 'EPS';
			}
			print "-->\n";

			if ($logoart != 'PDF') {
				if (file_exists($logo)) {
					$fsize = filesize($logo);
					$logofil = fopen($logo, "r");
					$translate = 0;
					$logo = "";
					while (!feof($logofil)) {
						$linje = fgets($logofil);
						if ($logoart == 'EPS') {
							if (substr($linje, 0, 2) != "%!") {
								if (strstr($linje, "translate") && (!$translate)) {
									$linje = "$logo_X $logo_Y translate \n";
									$translate = 1;
								}
								$logo = $logo . $linje;
							}
						} else {
							if (strstr($linje, 'showpage'))
								$linje = '';
							if (strstr($linje, '%%PageTrailer'))
								$linje = '';
							if (strstr($linje, '%%Trailer'))
								$linje = '';
							if (strstr($linje, '%%Pages:'))
								$linje = '';
							if (strstr($linje, '%%EOF'))
								$linje = '';
							$logo = $logo . $linje;
						}
					}
					fclose($logofil);
				} else {
					$logo = ''; // never write the bare file path into the PostScript (Ghostscript aborts at the first page break)
				}
			}
			########################


			$query = db_select("select * from formularer where formular = '$formular' and art = '3' and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__);
			//log query
			#error_log("Querying formularer for form $formular, art 3, language $formularsprog: select * from formularer where formular = '$formular' and art = '3' and lower(sprog)='$formularsprog'");
			$found = false;
			while ($row = db_fetch_array($query)) {
				$found = true;

				if ($row['beskrivelse'] == 'generelt') {
					$antal_ordrelinjer = $row['xa'];
					$ya = $row['ya'];
					$linjeafstand = $row['xb'];
					#		$Opkt=$y-($antal_ordrelinjer*$linjeafstand);
				} else {
					$x++;
					$variabel[$x] = $row['beskrivelse'];

					$justering[$x] = $row['justering'];
					$xa[$x] = $row['xa'];
					$str[$x] = $row['str'];
					$laengde[$x] = $row['xb'];
					$color[$x] = $row['color'];
					$fed[$x] = $row['fed'];
					$kursiv[$x] = $row['kursiv'];
					$form_font[$x] = $row['font'];
				}
				$var_antal = $x;
			}
			# Fall back to other languages, then to formular 3, when the requested layout is missing.
			if (!$found || $var_antal == 0) {
				$fallback_queries = array(
					"select * from formularer where formular = '$formular' and art = '3' and lower(sprog)='dansk'",
					"select * from formularer where formular = '$formular' and art = '3'",
					"select * from formularer where formular = '3' and art = '3' and lower(sprog)='$formularsprog'",
					"select * from formularer where formular = '3' and art = '3' and lower(sprog)='dansk'",
					"select * from formularer where formular = '3' and art = '3'",
				);
				foreach ($fallback_queries as $fq) {
					if ($found && $var_antal > 0) break;
					$found = false;
					$x = 0;
					$query = db_select($fq, __FILE__ . " linje " . __LINE__);
					while ($row = db_fetch_array($query)) {
						$found = true;
						if ($row['beskrivelse'] == 'generelt') {
							$antal_ordrelinjer = $row['xa'];
							$ya = $row['ya'];
							$linjeafstand = $row['xb'];
						} else {
							$x++;
							$variabel[$x] = $row['beskrivelse'];
							$justering[$x] = $row['justering'];
							$xa[$x] = $row['xa'];
							$str[$x] = $row['str'];
							$laengde[$x] = $row['xb'];
							$color[$x] = $row['color'];
							$fed[$x] = $row['fed'];
							$kursiv[$x] = $row['kursiv'];
							$form_font[$x] = $row['font'];
						}
						$var_antal = $x;
					}
				}
			}

			if (!$found || $var_antal == 0) {
				echo "<script>alert('Background values not set for this form');</script>";
				echo "<button onclick='window.history.go(-3)'>Go Back</button>";
				exit;
			}

			if ($formular == 3 && !$lev_nr) {
				$qtxt = "select MAX(lev_nr) as lev_nr from batch_salg where ordre_id = $ordre_id[$o]";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$lev_nr = (int) $r2['lev_nr'];
			}  
			if ($formular == 3 || $formular == 9)
				$udskriv_til = 'PDF';
			// 20261019 CL/ASR Udskriv til = Stripe (enrolled debtor): same path as e-mail so the delivery hook
			// below caches the PDF and mails the pre-charge notice with the invoice link, card and charge date
			// (formSendMailEntry -> stripe_mail_invoice_notice); tools/stripe_charge_due.php charges on that date.
			if (($mail_fakt && $formular != 3 && $udskriv_til == 'email') || ($formular == 4 && $udskriv_til == 'Stripe' && !$inkasso)) {
				$mailantal++;
				$filnavne = [
					1 => "tilbud$ordrenr",
					2 => "ordrebek$ordrenr",
					4 => "fakt$fakturanr",
					5 => "kn$fakturanr",
					9 => "plukliste$ordrenr",
					12 => "forslag$ordrenr",
					13 => "rekvisition.$ordrenr",
					14 => "lev_fakt.$ordrenr"
				];

				if ($db == "saldi_1022") {
					$dato = date('Y-m-d');
					$filnavne = [
						1 => "$ordrenr-tilbud-$kontonr-$dato",
						2 => "$ordrenr-ordrebek-$kontonr-$dato",
						4 => "$fakturanr-fakt-$kontonr-$dato",
						5 => "$fakturanr-kn-$kontonr-$dato",
						9 => "$ordrenr-plukliste-$kontonr-$dato",
						12 => "$ordrenr-forslag-$kontonr-$dato",
						13 => "$ordrenr-rekvisition-$kontonr-$dato",
						14 => "$ordrenr-lev_fakt-$kontonr-$dato"
					];
				}

				$printfilnavn = $filnavne[$formular] ? $filnavne[$formular] : $filnavne[1]; // Default to "tilbud"

				$email[$mailantal] = $email[0];
				$mailsprog[$mailantal] = $formularsprog;
				$form_nr[$mailantal] = $formular;
				$pfliste[$mailantal] = $printfilnavn;
				$mail_ordre_id[$mailantal] = $ordre_id[$o];
				$pfnavn = $mappe . "/" . $printfilnavn;
				$psfp = fopen("$pfnavn.ps", "w");
				#		$psfp=$psfp2;
				$htmfp = fopen("$pfnavn.htm", "w");
				#		$htmfp=$htmfp2;
			} else {
				$nomailantal++;
				#		if ($ordre_antal<=1) { #mere sigeende navn til udskrifter.
				$flgs_navn = $fakturanr ? "flgs{$fakturanr}_{$lev_nr}" : "flgs{$ordrenr}_{$lev_nr}";
				$filnavne = [
					1 => "tilbud$ordrenr",
					2 => "ordrebek$ordrenr",
					3 => $flgs_navn,
					4 => "fakt$fakturanr",
					5 => "kn$fakturanr",
					9 => "plukliste$ordrenr",
					12 => "creditorSuggestion$ordrenr",
					13 => "creditorOrder$ordrenr",
					14 => "creditorInvoice$ordrenr"
				];
				if ($db == "saldi_1022") {
					$dato = date('Y-m-d');
					$flgs_navn_1022 = $fakturanr ? "{$fakturanr}_{$lev_nr}-flgs-$kontonr-$dato" : "{$ordrenr}_{$lev_nr}-flgs-$kontonr-$dato";
					$filnavne = [
						1 => "$ordrenr-tilbud-$kontonr-$dato",
						2 => "$ordrenr-ordrebek-$kontonr-$dato",
						3 => $flgs_navn_1022,
						4 => "$fakturanr-fakt-$kontonr-$dato",
						5 => "$fakturanr-kn-$kontonr-$dato",
						9 => "$ordrenr-plukliste-$kontonr-$dato",
						12 => "$ordrenr-creditorSuggestion-$kontonr-$dato",
						13 => "$ordrenr-creditorOrder-$kontonr-$dato",
						14 => "$ordrenr-creditorInvoice-$kontonr-$dato"
					];
				}

				$printfilnavn = $filnavne[$formular] ? $filnavne[$formular] : $filnavne[1]; // Default to "tilbud"

				#if ($formular<=1) $printfilnavn="tilbud".$ordrenr;
				#if ($formular==2) $printfilnavn="ordrebek".$ordrenr;
				#if ($formular==3) $printfilnavn="flgs".$ordrenr."_".$lev_nr;
				#if ($formular==4) $printfilnavn="fakt".$fakturanr;
				#if ($formular==5) $printfilnavn="kn".$fakturanr;
				$pfnavn = $mappe . "/" . $printfilnavn;
				$psfp = fopen("$pfnavn.ps", "w");
				$htmfp = fopen("$pfnavn.htm", "w");
				// A default filename is only a candidate; tenants without letterhead must still print.
				$printBatchBackground = is_file($background_pdf_path ?? '') ? $background_pdf_path : '';
				$printBatchDocuments[] = array('name' => $printfilnavn, 'background' => $printBatchBackground, 'pages' => 1);
				$printBatchIndex = count($printBatchDocuments) - 1;
				#		} else {
				#			fclose ($htmfp);
				#			$pfnavn=$mappe."/".$printfilnavn.".".$ordrenr;
				#			$htmfp=fopen($pfnavn.".htm","w");
				#		}
			}

			$side = 1;
			if ($logoart == 'PS')
				fwrite($psfp, $logo);
			fwrite($psfp, $ps_ini);
			/*
			 *					  $htminitxt="<html>\n";
			 *					  $htminitxt.="<head>\n";
			 *					  $htminitxt.="<meta charset=\"UTF-8\"/>\n";
			 *					  $htminitxt.="<title>$printfilnavn</title>\n";
			 *					  $htminitxt.="<style>\n";
			 *					  $htminitxt.="@page {\n";
			 *					  $htminitxt.="size: A4;\n";
			 *					  $htminitxt.="margin: 0;\n";
			 *					  $htminitxt.="padding: 0;\n";
			 *					  $htminitxt.="}\n";
			 *					  $htminitxt.="body {\n";
			 *					  $htminitxt.="height: 297mm;\n";
			 *					  $htminitxt.="width: 210mm;\n";
			 *					  $htminitxt.="margin-left: auto;\n";
			 *					  $htminitxt.="margin-right: auto;\n";
			 *					  $htminitxt.="}\n";
			 *					  $htminitxt.="</style>\n";
			 *					  $htminitxt.="</head>\n";
			 *					  $htminitxt.="<body>\n";
			 */
			global $valg;
			fwrite($htmfp, $htm_ini);
			$rabat[0] = formulartekst($ordre_id[$o], $formular, $formularsprog);
			if ($ordre_id[$o]) {
				$id = $ordre_id[$o];
				$x = 0;
				$sum = 0;
				$moms = 0;
				$momssum = 0;
				$tmp = 0;
				$saetnr = 0;
				$posnr = array();
				if ($preview) {
					for ($x = 1; $x <= 22; $x++) {
						$posnr[$x] = $x;
						$varenr[$x] = utf8_iso8859('Varenr') . $x;
						$projekt[$x] = utf8_iso8859('Projektnr');
						$beskrivelse[$x] = utf8_iso8859('Eksempel på en linjetekst');
					}
				} else {
					if ($brugsamletpris) {
						$qtxt = "select varenr from ordrelinjer where ordre_id = $ordre_id[$o] and vare_id='$rabatvare_id'";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						if ($r['varenr']) {
							$rabatvarenr = $r['varenr'];
							$rvnr = 1;
						} else
							$rvnr = 0;
					}
					#		if ($rvnr) $qtxt="select * from ordrelinjer where ordre_id = '$ordre_id[$o]' order by saet,posnr";
					#		else
					#20150302
					$qtxt = "update ordrelinjer set samlevare='' where samlevare is NULL"; #20180302
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					if ($brugsamletpris && $formular == 3) {
						$qtxt = "select * from ordrelinjer where ordre_id = '$ordre_id[$o]' and samlevare != 'on' ";
						if ($rabatvarenr)
							$qtxt .= "and varenr != '$rabatvarenr' ";
						$qtxt .= "order by posnr";
					} else
						$qtxt = "select * from ordrelinjer where ordre_id = '$ordre_id[$o]' order by posnr,id";
					$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
					$x = 0;
					// 20190115 herover: tilføjet ,id til 'order by' -- herunder: tilføjet  || $row['folgevare']
					// grundet manglende varenr 9494600512 på fakt 4193 i saldi_401

					// Track printed line keys to avoid duplicates, but allow discounts to be printed.
					$printedLineKeys = array();

					while ($row = db_fetch_array($q)) {
						$printedLineKey = trim($row['posnr']) . "\t" . trim($row['varenr']);

						if ($row['posnr'] > 0 && (!$row['samlevare'] || !is_numeric($row['samlevare'])) && (!isset($printedLineKeys[$printedLineKey]) || $row['folgevare'])) {
							$x++;
							$printedLineKeys[$printedLineKey] = 1;
							$posnr[$x] = trim($row['posnr']);
							$varenr[$x] = trim($row['varenr']);
							$lev_varenr[$x] = trim($row['lev_varenr']);
							$projekt[$x] = ($row['projekt']);
							$beskrivelse[$x] = trim($row['beskrivelse']);
							// Append the out-of-stock approval note (the log 'Reason') under the item
							// description, but ONLY on the delivery note (følgeseddel, formular 3).
							// It is for internal use and must never appear on quotes, orders, invoices
							// or any other document type. $formular here is the current document's type
							// (set per-document from $form[$o] at the top of this loop).
							if ($formular == 3) {
								$_sw_lid = (int)$row['id'];
								if ($_sw_lid > 0) {
									$_sw_r = @db_fetch_array(@db_select("select note from order_stock_warning_log where linje_id = '$_sw_lid' order by id desc limit 1", __FILE__ . " linje " . __LINE__));
									if ($_sw_r && isset($_sw_r['note']) && trim($_sw_r['note']) !== '') {
										$beskrivelse[$x] .= "\n" . trim($_sw_r['note']);
									}
								}
							}
							$enhed[$x] = trim($row['enhed']);
							$serienr[$x] = trim($row['serienr']);

							$linje_id[$x] = $row['id'];
							$linjesum[$x] = 0;
							$pris[$x] = $procent[$x] = $rabat[$x] = $saet[$x] = $samlevare[$x] = $lager[$x] = $varemomssats[$x] = NULL;
							if ($varenr[$x]) {
								$vare_id[$x] = $row['vare_id'];
								$antal[$x] = (float) $row['antal'];
								$leveres[$x] = (float) $row['leveres'];
								$leveret[$x] = (float) $row['leveret'];
								$dkantal[$x] = str_replace(".", ",", $antal[$x]);
								$momsfri[$x] = $row['momsfri'];
								$omvbet[$x] = $row['omvbet'];
								$saet[$x] = $row['saet'];
								$samlevare[$x] = $row['samlevare'];
								$lager[$x] = (int) $row['lager'];
								if (!$lager[$x] && $afd_lager)
									$lager[$x] = $afd_lager;
								$varemomssats[$x] = (float) $row['momssats'];
								if (!$momsfri[$x] && !$varemomssats[$x])
									$varemomssats[$x] = $momssats;
								if ($varemomssats[$x] > $momssats)
									$varemomssats[$x] = $momssats;

								# Get trademark
								$qtxt_varer = "select * from varer where id = '$vare_id[$x]' limit 1";
								$r_varer = db_fetch_array(db_select($qtxt_varer, __FILE__ . " linje " . __LINE__));
								$trademark[$x] = ($r_varer["trademark"]);

								(isset($dkantal[$x]) && strpos($dkantal[$x], ",")) ? list($a, $b) = explode(",", $dkantal[$x]) : $b = 0;
								#						list($a,$b)=explode(",",$dkantal[$x]);
								if ($b) {
									$dkantal[$x] = "$a,$b";
								} #else $dkantal[$x]=$a;
								if ($formular == 5) {
									$antal[$x] = $antal[$x] * -1;
									$dkantal[$x] = str_replace("-", "", $dkantal[$x]);
								}
								if ($formular == 3 || $formular == 9) {
									for ($z = 0; $z <= count($variabel ?? []); $z++) {
										if (isset($variabel[$z]) && $variabel[$z] == 'lokation') {
											$qtxt="select lok1 as location from lagerstatus where vare_id = '$vare_id[$x]' and lager = '$lager[$x]'";
											$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
											if ($r2['location']) {
												if (substr($r2['location'],0,2) == '=L') {
													$getLocation = substr($r2['location'],2);
													$qtxt = "select lok1 as location from lagerstatus ";
													$qtxt.= "where vare_id = '$vare_id[$x]' and lager = '$getLocation'";
													$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
												}
											}
											if ($r2['location']) $beskrivelse[$x].=chr(9)."Lok: ".$r2['location'];
										}
										if (isset($variabel[$z]) && $variabel[$z] == 'vare_note') {
											$qtxt = "select notes from varer where id='$vare_id[$x]'";
											$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
											if ($r2['notes']) {
												$beskrivelse[$x] .= chr(9) . "(" . $r2['notes'] . ")";
											}
										}
									}

									$lev_nr *= 1;
									$lev_antal[$x] = 0;
									$q2 = db_select("select antal from batch_salg where linje_id = $linje_id[$x] and lev_nr = $lev_nr", __FILE__ . " linje " . __LINE__);
									while ($r2 = db_fetch_array($q2)) {
										$lev_antal[$x] = $lev_antal[$x] + $r2['antal'];
									}
									$tidl_lev[$x] = 0;
									$q2 = db_select("select antal from batch_salg where linje_id = $linje_id[$x] and lev_nr < $lev_nr", __FILE__ . " linje " . __LINE__);
									while ($r2 = db_fetch_array($q2)) {
										$tidl_lev[$x] = $tidl_lev[$x] + $r2['antal'];
									}
									$rest[$x] = $antal[$x] - $lev_antal[$x] - $tidl_lev[$x];
								}
								####################### populate leveres and leveret from batch_salg if empty
								if (!$leveres[$x] && !$leveret[$x]) {
									$total_lev = 0;
									$q2 = db_select("select antal from batch_salg where linje_id = $linje_id[$x]", __FILE__ . " linje " . __LINE__);
									while ($r2 = db_fetch_array($q2)) {
										$total_lev += $r2['antal'];
									}
									#$leveres[$x] = $total_lev;
									$leveret[$x] = $total_lev;
								}
								#######################
								$enhed[$x] = $row['enhed'];
								$pris[$x] = $row['pris'];
								#							if ($rvnr) {
								#								if ($varenr[$x]=='R') list($pris[$x])=explode("|",$row['lev_varenr']);
								#								$rabat[$x]=0;
								#							} else {
								$rabat[$x] = $row['rabat'];
								#							}
								$procent[$x] = ($row['procent']);
								($row['rabat'] != 0) ? $m_rabat[$x] = 0 : $m_rabat[$x] = (float) $row['m_rabat'];
								$rabatart[$x] = $row['rabatart'];
								if ($rabatart[$x] == "amount") {
									$l_sum[$x] = afrund(($pris[$x] - $rabat[$x]) * $antal[$x], 2);
									$linjesum[$x] = ($pris[$x] - $rabat[$x]) * $antal[$x];
									$linjemoms[$x] = $varemomssats[$x] / 100 * (($pris[$x] - $rabat[$x]) * $antal[$x]);
								} else {
									$l_sum[$x] = afrund($row['pris'] * $antal[$x] - ($pris[$x] * $antal[$x] * $rabat[$x] / 100), 2); #Afrunding tilfoejet 2009.01.26 grundet diff i ordre 98 i saldi_104
									$linjesum[$x] = $row['pris'] * $antal[$x] - ($pris[$x] * $antal[$x] * $rabat[$x] / 100);
									$linjemoms[$x] = $varemomssats[$x] / 100 * ($pris[$x] * $antal[$x] - ($row['pris'] * $antal[$x] * $rabat[$x] / 100));
								}
								if ($momsfri[$x] == 'on' || $omvbet[$x])
									$linjemoms[$x] = 0;
								if ($procent[$x] || $procent[$x] == '0') {
									$l_sum[$x] = afrund($l_sum[$x] - ($l_sum[$x] * (100 - $procent[$x]) / 100), 2);
									$linjesum[$x] = afrund($linjesum[$x] - ($linjesum[$x] * (100 - $procent[$x]) / 100), 2);
									$linjemoms[$x] = afrund($linjemoms[$x] - ($linjemoms[$x] * (100 - $procent[$x]) / 100), 2);
								}
								if ($art == 'KO' || $art == 'KK') $sum += $l_sum[$x]; #20260820 Kreditorordrer: summen skal svare til de udskrevne (afrundede) linjesummer
								else $sum += $linjesum[$x];
								if ($momsfri[$x] != 'on' && !$omvbet[$x]) {
									$moms += afrund($l_sum[$x] * $varemomssats[$x] / 100, 3); #Decimaltal aendret til 3 2010.12.17 grundet momsdiff (0,01 kr) i ordre id 371 i saldi_297
									$momssum += afrund($linjesum[$x], 2); #Afrunding tilfoejet 2009.01.26 grundet diff i ordre 98 i saldi_104
									if ($incl_moms && !$b2b && $art != 'KO' && $art != 'KK') { #20260820 Kunde-momsindstillingen gaelder ikke leverandoerordrer
										$tmp = afrund($pris[$x] + $pris[$x] * $varemomssats[$x] / 100, 2);
										if ($rabatart[$x] == "amount")
											$linjesum[$x] = ($tmp - $rabat[$x]) * $antal[$x];
										else
											$linjesum[$x] = $tmp * $antal[$x] - ($tmp * $antal[$x] * $rabat[$x] / 100);
										$pris[$x] = $tmp;
									}
								}
								if ($rvnr) {
									if ($varenr[$x] == $rabatvarenr) {
										$setPrice = explode('|', (string)$row['lev_varenr'])[0];
										if (is_numeric($setPrice)) {
											$pris[$x] = (float)$setPrice;
										}
									}
									$rabat[$x] = 0;
									$linjesum[$x] = ($pris[$x] - $rabat[$x]) * $antal[$x];
								}
							} else {
								$dkantal[$x] = NULL;
								$varemomssats[$x] = NULL;
							}
							$beskrivelse[$x] = var2str(
								$beskrivelse[$x],
								$ordre_id[$o],
								$posnr[$x],
								$varenr[$x],
								$dkantal[$x],
								$enhed[$x],
								$pris[$x],
								$procent[$x],
								$serienr[$x],
								$varemomssats[$x],
								$rabat[$x]
							);
							if ($formular == 3 && $skjul_nul_lin && !$lev_antal[$x])
								$varenr[$x] = NULL; #
						} else {

							$dkantal[$x] = NULL;
						}
						if ($saet[$x]) {
							if ($lev_varenr[$x]) {
								list($linjesum[$x]) = explode("|", $lev_varenr[$x], 2);
								$dkantal[$x] = '';
							} else
								$linjesum[$x] = '';
							$pris[$x] = '';
							/*
							 *															  if ($saetnr && $saetnr!=$saet[$x]) {
							 *																  $r=db_fetch_array(db_select("select beskrivelse from varer where id = '$svid'",__FILE__ . " linje " . __LINE__));
							 *																  $beskrivelse[$x]=$r['beskrivelse'];
							 *																  $linjesum[$x]=$saetpris;
							 *																  $saet[$x]=0;
							 *																  $saetpris=0;
							 *																  $saetpris=afrund($linjesum[$x-1],2);
						} else $saetpris+=afrund($linjesum[$x],2);
						$saetnr=$saet[$x];
							*/
						}
					}
					/*
					 *										  if ($saet[$x] && $saetnr) {
					 *											  $x++;
					 *											  $r=db_fetch_array(db_select("select beskrivelse from varer where id = '$svid'",__FILE__ . " linje " . __LINE__));
					 *											  $beskrivelse[$x]=$r['beskrivelse'];
					 *											  $linjesum[$x]=$saetpris;
					 *											  $saetpris=0;
				}
				*/
					$tmp = (float) ($row['rabat'] ?? 0);
					if ($x > 0 && $formular < 4 && !$tmp && $m_rabat[$x] && $status < 3) {
						$y = $x;
						$x++;
						$posnr[$x] = $posnr[$y];
						$vare_id[$x] = $vare_id[$y];
						$varenr[$x] = $varenr[$y];
						$lev_varenr[$x] = $lev_varenr[$y];
						$antal[$x] = $antal[$y];
						$projekt[$x] = $projekt[$y];
						#				$beskrivelse[$x]=findtekst(366,$sprog_id);
						$dkantal[$x] = $dkantal[$y];
						$trademark[$x] = $trademark[$y];
						$lev_antal[$x] = $lev_antal[$y];
						$leveres[$x] = $leveres[$y];
						$leveret[$x] = $leveret[$y];
						$tidl_lev[$x] = $tidl_lev[$y];
						$rest[$x] = $rest[$y];
						$lokation[$x] = $lokation[$y];
						$enhed[$x] = '';
						$rabat[$x] = $rabat[$y];
						($incl_moms && !$b2b) ? $tmp = $m_rabat[$y] + $m_rabat[$y] * $varemomssats[$y] / 100 : $tmp = $m_rabat[$y];
						$pris[$x] = $tmp * -1;
						$rabatpct = afrund($tmp * 100 / usdecimal($pris[$y]), 2);
						$l_sum[$x] = afrund($tmp * -$antal[$x], 3);
						$linjesum[$x] = $l_sum[$x];
						#				$linjesum[$x]=dkdecimal($l_sum[$x],2);
						if ($varemomssats[$y] > 0)
							$linjemoms[$x] = $varemomssats[$y] * $linjesum[$x] * 0.01;
						else
							$linjemoms[$x] = $varemomssats[$y] * $linjesum[$x];
						$sum -= $m_rabat[$y] * $antal[$y];
						#					$sum+=$l_sum[$x];
						if ($momsfri[$y] != 'on' && !$omvbet[$x]) {
							$moms -= afrund($m_rabat[$y] * $antal[$x] * $varemomssats[$y] / 100, 3);
							$momssum -= afrund($m_rabat[$y] * $antal[$x], 2);
						}
						($rabatart[$x] == 'amount') ? $beskrivelse[$x] = findtekst(466, $sprog_id) : $beskrivelse[$x] = findtekst(467, $sprog_id);
						$beskrivelse[$x] = str_replace('$rabatpct', $rabatpct, $beskrivelse[$x]);
					}
					$linjeantal = $x;
				}
				if ($status < 3 && $procenttillag > 0) {
					$r = db_fetch_array(db_select("select box13 from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__));
					list($tmp, $procentvare) = explode(chr(9), $r['box13']);
					$qtxt = "select beskrivelse from varer where varenr='$procentvare'";
					if ($procentvare && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
						$x++;
						$linjeantal++;
						$posnr[$x] = $posnr[$x - 1] + 1;
						$varenr[$x] = $procentvare;
						$beskrivelse[$x] = $r['beskrivelse'];
						$procent[$x] = $r['procent'];
						$dkantal[$x] = 1;
						$linjesum[$x] = $sum * $procenttillag / 100;
						if ($momssats)
							$momssum += $linjesum[$x];
						$linjemoms[$x] = $linjesum[$x] / 100 * $momssats;
						$sum += $sum * $procenttillag / 100;
						$moms += $linjemoms[$x];
						$pris[$x] = $linjesum[$x];
					}
				}
				$y = $ya;
				$y_tjek = $y;
				$Opkt = $y - ($antal_ordrelinjer * $linjeafstand);
				$remaining_varenr = [];
				for ($x = 1; $x <= $linjeantal; $x++) {
					if (!isset($l_sum[$x]))
						$l_sum[$x] = NULL;
					if (!isset($linjesum[$x]))
						$linjesum[$x] = NULL;
					if (!isset($linjemoms[$x]))
						$linjemoms[$x] = NULL;
					$beskrivelse[$x] = str_replace('$procenttillæg;', dkdecimal($procenttillag, 2), $beskrivelse[$x]);
					#				$beskrivelse[$x]=str_replace('$procenttillæg',dkdecimal	($procenttillag,2),$beskrivelse[$x]);
					$beskrivelse[$x] = str_replace('$antal;', $dkantal[$x], $beskrivelse[$x]);
					$beskrivelse[$x] = str_replace('$pris;', $pris[$x], $beskrivelse[$x]);
					$beskrivelse[$x] = str_replace('$linjesum;', $linjesum[$x], $beskrivelse[$x]);
					$beskrivelse[$x] = str_replace('$varenr;', $varenr[$x], $beskrivelse[$x]);
					$beskrivelse[$x] = str_replace('$rabat;', $rabat[$x], $beskrivelse[$x]);
					$beskrivelse[$x] = str_replace('$procent;', $procent[$x], $beskrivelse[$x]);
					/*
					 *											  $beskrivelse[$x]=str_replace('$antal',$dkantal[$x],$beskrivelse[$x]);
					 *											  $beskrivelse[$x]=str_replace('$pris',$pris[$x],$beskrivelse[$x]);
					 *											  $beskrivelse[$x]=str_replace('$linjesum',$linjesum[$x],$beskrivelse[$x]);
					 *											  $beskrivelse[$x]=str_replace('$varenr',$varenr[$x],$beskrivelse[$x]);
					 *											  $beskrivelse[$x]=str_replace('$rabat',$rabat[$x],$beskrivelse[$x]);
					 *											  $beskrivelse[$x]=str_replace('$procent',$procent[$x],$beskrivelse[$x]);
					 */
					if ($charset == "utf-8") {
						#$varenr[$x]=utf8_iso8859($varenr[$x]);
						#$lev_varenr[$x]=utf8_iso8859($lev_varenr[$x]);
						#$beskrivelse[$x]=utf8_iso8859($beskrivelse[$x]);
					}
					/*
					 *										  if ($saet[$x]) {
					 *											  $linjesum[$x]='';
					 *											  $linjemoms[$x]='';
					 *											  $pris[$x]='';
					 *											  $rabat[$x]='';
					 *											  $procent[$x]='';
				} else {
					*/
					($varenr[$x]) ? $linjesum[$x] = dkdecimal($linjesum[$x], 2) : $linjesum[$x] = NULL;
					$linjemoms[$x] = dkdecimal($linjemoms[$x], 2);
					$pris[$x] = dkdecimal($pris[$x], 2);
					$rabat[$x] = dkdecimal($rabat[$x], get_settings_value("rabatdecimal", "ordre", 2));
					$procent[$x] = dkdecimal($procent[$x], 2);
					#			}
					if ($x > 1)
						$transportsum = $transportsum + $l_sum[$x - 1];
					$skriv = 0;
					if ($kommentarprint || $formular != 3 || $varenr[$x] || (isset($beskrivelse[$x]) && $beskrivelse[$x] !== ''))
						$skriv = 1; #Fordi tekst uden varenr ikke skal med paa foelgesedlen med mindre det er angivet i "formularprint";
					#				if ($saet[$x] && $samlevare[$x]) $skriv=0; #Fordi tekst uden varenr ikke skal med paa foelgesedlen med mindre det er angivet i "formularprint";
					if ($skriv) {


						// Pre-check: Calculate if description will wrap and if it will fit on current page
						// If not, move entire order line to next page before writing any fields
						$beskriv_z = 0;
						for ($z_tmp = 1; $z_tmp <= $var_antal; $z_tmp++) {
							if ($variabel[$z_tmp] == "beskrivelse") {
								$beskriv_z = $z_tmp;
								break;
							}
						}
						// Use the configured maximum, but measure actual text instead of assuming
						// every glyph is 0.55em and every neighbouring value is eight characters.
						$beskriv_laengde = $beskriv_z ? (int)ifset($laengde, $beskriv_z, 0) : 0;
						$wrappedText = null;
						if ($beskriv_z) {
							$descriptionValues = array(
								'posnr' => ifset($posnr ?? array(), $x, ''),
								'varenr' => ifset($varenr ?? array(), $x, ''),
								'lev_varenr' => ifset($lev_varenr ?? array(), $x, ''),
								'leveres' => ifset($leveres ?? array(), $x, ''),
								'leveret' => ifset($leveret ?? array(), $x, ''),
								'projekt' => ifset($projekt ?? array(), $x, ''),
								'antal' => ifset($dkantal ?? array(), $x, ''),
								'trademark' => ifset($trademark ?? array(), $x, ''),
								'lev_antal' => ifset($lev_antal ?? array(), $x, ''),
								'tidl_lev' => ifset($tidl_lev ?? array(), $x, ''),
								'lev_rest' => ifset($rest ?? array(), $x, ''),
								'pris' => ifset($pris ?? array(), $x, ''),
								'enhed' => ifset($enhed ?? array(), $x, ''),
								'momssats' => ifset($varemomssats ?? array(), $x, ''),
								'varemomssats' => ifset($varemomssats ?? array(), $x, ''),
								'rabat' => ifset($rabat ?? array(), $x, ''),
								'procent' => ifset($procent ?? array(), $x, ''),
								'linjemoms' => ifset($linjemoms ?? array(), $x, ''),
								'linjesum' => ifset($linjesum ?? array(), $x, ''),
							);
							if (usdecimal($descriptionValues['rabat']) == 0) {
								$descriptionValues['rabat'] = '';
							}
							$descriptionColumns = array();
							for ($z_tmp = 1; $z_tmp <= $var_antal; $z_tmp++) {
								$field = ifset($variabel, $z_tmp, '');
								if ($field === 'beskrivelse' || $field === 'lokation' || $field === 'vare_note') {
									continue;
								}
								$descriptionColumns[] = array(
									'x' => (float)ifset($xa, $z_tmp, 0),
									'align' => strtoupper(ifset($justering, $z_tmp, 'V')),
									'text' => substr($field, 0, 8) === 'fritekst' ? substr($field, 9) : ifset($descriptionValues, $field, $field),
									'font' => ifset($form_font, $z_tmp, 'Helvetica'),
									'size' => (float)ifset($str, $z_tmp, 0),
									'bold' => ifset($fed, $z_tmp, '') === 'on',
									'italic' => ifset($kursiv, $z_tmp, '') === 'on',
								);
							}
							$legacyHtml = formHtmlLayoutVersion() === 1;
							$descriptionWidth = formDescriptionAvailableWidth(array(
								'x' => (float)ifset($xa, $beskriv_z, 0),
								'align' => strtoupper(ifset($justering, $beskriv_z, 'V')),
							), $descriptionColumns, $legacyHtml);
							$check_tekst = explode(chr(9), $beskrivelse[$x], 2)[0];
							$wrappedText = formWrapDescription($check_tekst, $beskriv_laengde, $descriptionWidth,
								ifset($form_font, $beskriv_z, 'Helvetica'), (float)ifset($str, $beskriv_z, 0),
								ifset($fed, $beskriv_z, '') === 'on', ifset($kursiv, $beskriv_z, '') === 'on', $legacyHtml);
							$descLines = count(explode("\n", $wrappedText));
							$totalHeightNeeded = ($descLines - 1) * $linjeafstand;

							// If description would spill to next page, move entire line to next page first
							if ($descLines > 1 && ($y - $totalHeightNeeded) <= $Opkt && $y >= $Opkt) {
								// Force a page break before writing any fields
								$y = skriv($id, "$str[$beskriv_z]", "$fed[$beskriv_z]", "$kursiv[$beskriv_z]", "$color[$beskriv_z]", "", "ordrelinjer_" . $Opkt, "$xa[$beskriv_z]", $Opkt - 1, "$justering[$beskriv_z]", "$form_font[$beskriv_z]", "$formular", __LINE__);
							}
						}

						for ($z = 1; $z <= $var_antal; $z++) {
							if (substr($variabel[$z], 0, 8) == "fritekst") {
								$tmp = substr($variabel[$z], 9);
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$tmp", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($y_tjek != $y) { #Det først skrevne felt på en linje bliver "ædt" ved sideskift. Derfor dette dummy felt.
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
								$y_tjek = $y;
							}
							if ($variabel[$z] == "posnr")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$posnr[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "varenr") {
								// 20260818 LH MB-20: xa positions are template units (mm, x2.86 -> points in skriv())
								// but str is a point size - the missing 2.86 factor made the span ~3x too small, so
								// item numbers wrapped after 12-15 chars although the column fits more. Compute the
								// span in points, and never wrap earlier than the widest of the configured laengde
								// and the physical span.
								$vn_span = ($beskriv_z && $str[$z] > 0)
									? max(12, (int)((($xa[$beskriv_z] - $xa[$z]) * 2.86) / (0.55 * $str[$z])))
									: 0;
								$vn_wrap = max((int)$laengde[$z], $vn_span);
								if ($vn_wrap > 0 && mb_strlen($varenr[$x]) > $vn_wrap) {
									$vn_wrapped = explode("\n", mb_wordwrap($varenr[$x], $vn_wrap, "\n", true));
								} else {
									$vn_wrapped = [$varenr[$x]]; 
								}
								// Render first line in the loop (preserves page-break dummy-field logic)
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", trim($vn_wrapped[0]), "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__); # ellers kommer varenummer ikke med paa 1. linje paa side 2 . og 3
								// Store any remaining wrapped lines for rendering after the loop
								if (count($vn_wrapped) > 1) {
									$remaining_varenr[$x] = ['lines' => array_slice($vn_wrapped, 1), 'z' => $z];
								}
							} elseif ($variabel[$z] == "lev_varenr")
									$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$lev_varenr[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__); # ellers kommer varenummer ikke med paa 1. linje paa side 2 . og 3
									elseif ($variabel[$z] == "leveres")
										$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$leveres[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "leveret")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$leveret[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "projekt")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$projekt[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "antal")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$dkantal[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__); #ellers kommer antal ikke med paa 1. linje paa side 2 . og 3
								elseif ($variabel[$z] == "trademark")
									$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$trademark[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "lev_antal")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$lev_antal[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "tidl_lev")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$tidl_lev[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "lev_rest")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$rest[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "pris")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$pris[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "enhed")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$enhed[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "momssats")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$varemomssats[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "rabat") {
								$rabattxt = "";
								if (usdecimal($rabat[$x]) != 0) {
									$rabattxt = $rabat[$x];
								}
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$rabattxt", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							} elseif ($variabel[$z] == "procent")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$procent[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "linjemoms")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$linjemoms[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							#						elseif ($variabel[$z]=="lokation") $svar=skriv($id,"$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$lokation[$x]", "ordrelinjer_".$Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]","$formular",__line__ );
							elseif ($variabel[$z] == "varemomssats")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$varemomssats[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "linjesum")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$linjesum[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] != "beskrivelse" && $variabel[$z] != "lokation" && $variabel[$z] != "vare_note")
								$svar = skriv($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$variabel[$z]", "fritekst_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							elseif ($variabel[$z] == "beskrivelse")
								$skriv_beskriv[$x] = $z;
						}
						// Render any remaining wrapped varenr lines below the first line
						$y_after_varenr = $y;
						if (!empty($remaining_varenr[$x])) {
							$z_vn = $remaining_varenr[$x]['z'];
							$vn_y = $y - $linjeafstand;
							foreach ($remaining_varenr[$x]['lines'] as $vnr_line) {
								skriv($id, "$str[$z_vn]", "$fed[$z_vn]", "$kursiv[$z_vn]", "$color[$z_vn]", trim($vnr_line), "ordrelinjer_" . $Opkt, "$xa[$z_vn]", "$vn_y", "$justering[$z_vn]", "$form_font[$z_vn]", "$formular", __LINE__);
								$y_after_varenr = $vn_y;
								$vn_y -= $linjeafstand;
							}
						}
						if ($z = $skriv_beskriv[$x]) {
							$y2 = ombryd($id, "$str[$z]", "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$beskrivelse[$x]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", ($beskriv_laengde > 0 ? $beskriv_laengde : max(1, mb_strlen($check_tekst, 'UTF-8'))), $formular, $linjeafstand, $wrappedText);
						}
						// Use the lowest y (most wrapped lines wins)
						$y2 = min($y_after_varenr, $y2 ?? $y);
						$y = $y2;
						if ($y == 0)
							$y = $ya;
						$y = $y - $linjeafstand;
					}
				}
				if (!$preview && ($art == 'KO' || $art == 'KK')) { #20260820 Kreditorordrer: moms af totalen som ved skaerm og bogfoering (kreditor/orderIncludes/openOrderLines.php)
					($art == 'KK') ? $moms = $momssum / 100 * $momssats - 0.0001 : $moms = $momssum / 100 * $momssats + 0.0001;
					$moms = afrund($moms, 3);
				}
				if ($brugsamletpris) {
					$r = db_fetch_array(db_select("select sum,moms from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
					$sum = $r['sum'];
					$moms = $r['moms'];
				}

				$momssum = afrund($momssum, 2);
				$sum = afrund($sum, 2);
				$ialt = dkdecimal($sum + $moms, 2);
				$momsgrundlag = dkdecimal($momssum, 2);
				$moms = dkdecimal($moms, 2);
				$sum = dkdecimal($sum, 2);
			}

			if ($id) {
				find_form_tekst($id, 'S', $formular, 0, $linjeafstand, ""); # Sum paa sidste side.
			}

			if ($ordre_id[$o]) {
				bundtekst($ordre_id[$o]); # Uden denne skrives kun side 1
			}
			fclose($psfp);
			fclose($htmfp);
			if ($printBatchIndex !== null) {
				$printBatchDocuments[$printBatchIndex]['pages'] = max(1, (int)$side - 1);
			}
		}
		// UDSKRIVNING
		if ($mailantal > 0) {
			$r = db_fetch_array(db_select("select box3 from grupper where art='PV' and kodenr='1'", __FILE__ . " linje " . __LINE__));
			($r['box3']) ? $formgen = 'html' : $formgen = 'ps';
			for ($x = 1; $x <= $mailantal; $x++) {
				#		print "<!-- kommentar for at skjule uddata til siden \n";
				if ($formgen == 'html') {
					rename($mappe . "/" . $pfliste[$x] . ".htm", $mappe . "/" . $pfliste[$x] . "_1.htm");
					$i = 1;
					$sidepdf = array();
					while (file_exists($mappe . "/" . $pfliste[$x] . "_" . $i . ".htm")) {
						$indfil = $mappe . "/" . $pfliste[$x] . "_" . $i . ".htm";
						$udfil = $mappe . "/" . $pfliste[$x] . "_" . $i . ".pdf";
						system("weasyprint -e UTF-8 " . escapeshellarg($indfil) . " " . escapeshellarg($udfil));
						$sidepdf[] = escapeshellarg($udfil);
						$i++;
					}
					// Merge in page order; the shell glob _*.pdf put _10.pdf before _2.pdf
					system("$pdftk " . implode(' ', $sidepdf) . " output " . escapeshellarg("$mappe/$pfliste[$x].pdf"));
					if (file_exists($mappe . "/" . $pfliste[$x] . "_*.htm")) {
						unlink($mappe . "/" . $pfliste[$x] . "_*.htm");
					}
					#				unlink ($mappe."/".$pfliste[$x]."_*.pdf");
				} else {

					system("$ps2pdf " . escapeshellarg("$mappe/$pfliste[$x].ps") . " " . escapeshellarg("$mappe/$pfliste[$x].pdf"));
				}
				#			print "--> \n";
				// if ($logoart == 'PDF') {
				// 	#			print "<!-- kommentar for at skjule uddata til siden \n";
				// 	$out = $mappe . "/" . $pfliste[$x] . "x.pdf";
				// 	system("$pdftk $mappe/$pfliste[$x].pdf background ../logolib/$db_id/$bgr.pdf output $out");
				// 	system("mv $out $mappe/$pfliste[$x].pdf");
				// 	#				print "--> \n";
				// }

				if ($logoart == 'PDF' && $background_pdf_path && file_exists($background_pdf_path)) {
					$out = $mappe . "/" . $pfliste[$x] . "x.pdf";
					system("$pdftk " . escapeshellarg("$mappe/$pfliste[$x].pdf") . " background " . escapeshellarg($background_pdf_path) . " output " . escapeshellarg($out));
					rename($out, "$mappe/$pfliste[$x].pdf");
				}
				if ($inkasso) {
					return ("$mappe/$pfliste[$x].pdf");
					exit;
				}
				$delivery = formSendMailEntry($mail_ordre_id, $x, "$mappe/$pfliste[$x].pdf", $email[$x],
					$mailsprog[$x], $form_nr[$x], (string)($mail_subj ?? ''), (string)($mail_text ?? ''), (string)($mail_bilag ?? ''));
				$svar = $delivery['result'];
				if ($delivery['error'] !== '') {
					$mailDeliveryErrors[] = $delivery['error'];
				}
			}
		} elseif ($nomailantal > 0) {
			print "<big><b>Vent - Udskrift genereres</b></big><br>";
			$mappe = str_replace('../temp/', '', $mappe);
			if (count($printBatchDocuments) > 1) {
				$printfilnavn = $printBatchName . '-batch';
				$_SESSION['printBatch'] = array(
					'file' => $mappe . '/' . $printfilnavn,
					'documents' => $printBatchDocuments
				);
			}
			// 20260807 MJ urlencode returside saa search-parametre ikke laekaer som separate GET-parametre i udskriv.php
			// 20260812 MJ Brug is_string-guard saa array-input ikke giver PHP-advarsel (null/array -> tom streng)
			print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/udskriv.php?locat=$locat&ps_fil=$mappe/$printfilnavn&amp;id=$id&amp;udskriv_til=$udskriv_til&amp;art=$art" . ($bulkPrint ? '&amp;bulk=1' : '') . "&amp;bgr=" . urlencode($background_pdf_path) . "&returside=" . urlencode(is_string($returside ?? null) ? $returside : '') . "\">";
		} elseif ($popup)
			print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
		#else print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
		return $mailDeliveryErrors ? implode('\n', $mailDeliveryErrors) : 'OK';
		print "<!--function formularprint slut-->";
	}
} #endfunc formularprint;

if (!function_exists('formulartekst')) {
	function formulartekst($id, $formular, $formularsprog)
	{
		print "<!--function formulartekst start-->";
		#	global $formular;
		global $momssats;
		global $dkdato;
		global $connection;
		global $psfp;
		global $htminitxt;
		global $htmfp;
		global $mappe;
		global $printfilnavn;
		global $returside;
		global $side;
		global $art;

		$rabat = NULL;
		if ($id) {
			$rabat = 0;

			include("../includes/ordreopslag.php");
			if ($art == "DO") {
				$art = "Faktura";
			} else {
				$art = "Kreditnota";
			}

			$query = db_select("select * from ordrelinjer where ordre_id = '$id' and rabat > '0'", __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				$rabat = "y";
			}

			$faktdato = dkdato($fakturadate);
			$query = db_select("select * from ordrelinjer where ordre_id = '$id' and rabat > '0'", __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				$rabat = "y";
			}
		}

		$qtxt = "select * from formularer where formular = '$formular' and art = '1' and beskrivelse != 'LOGO' and lower(sprog)='$formularsprog'";
		$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($row = db_fetch_array($query)) {
			$xa = $row['xa'] * 2.86;
			$ya = $row['ya'] * 2.86;
			$xb = $row['xb'] * 2.86;
			$yb = $row['yb'] * 2.86;
			$lw = $row['str'];
			$color = $row['color'];
			$tmp = strlen($color);
			for ($a = $tmp; $a < 9; $a++)
				$color = "0" . $color;
			$tmp1 = substr($color, -9, 3) / 100;
			$tmp2 = substr($color, -6, 3) / 100;
			$tmp3 = substr($color, -3, 3) / 100;
			$color = "$tmp1 $tmp2 $tmp3 setrgbcolor";

			if ($xa) {
				fwrite($psfp, " $xa $ya moveto $xb $yb lineto $lw setlinewidth $color stroke \n");
				fwrite($htmfp, formHtmlLine($row, formHtmlLayoutVersion()));
			}
		}
		if ($id)
			find_form_tekst($id, 'A', $formular, 0, 0, 0);
		return $rabat;
		print "<!--function formulartekst slut-->";
	}
}

if (!function_exists('bundtekst')) {
	function bundtekst($id)
	{
		print "<!--function bundtekst start-->";
		global $logo;
		global $logoart;
		global $psfp;
		global $htminitxt;
		global $htmfp;
		global $mappe;
		global $nextside;
		global $printfilnavn;
		global $returside;

		global $side;
		global $y;
		global $ya;
		global $linjeafstand;

		$y = $ya - $linjeafstand;
		$side = $side + 1;


		// Embed the EPS logo with the EPSF inclusion wrapper (own saved state and stacks, its showpage disabled),
		// so exactly one showpage below ends every page. Relying on the logo's own showpage lost pages 2..N
		// when logo.eps was missing or had none (SD-490).
		if ($logoart == 'EPS' && $logo !== '') {
			fwrite($psfp, "\n/b4_Inc_state save def\n/dict_count countdictstack def\n/op_count count 1 sub def\nuserdict begin\n/showpage { } def\n");
			fwrite($psfp, $logo);
			fwrite($psfp, "\ncount op_count sub {pop} repeat\ncountdictstack dict_count sub {end} repeat\nb4_Inc_state restore\n");
		}
		fwrite($psfp, "showpage\n");
		fwrite($htmfp, "</body>\n</html>\n");
		#fclose($htmfp);
		#$htmfp=fopen($mappe."/".$printfilnavn."_$side.htm","w");
		#fwrite($htmfp,$htminitxt);

		return ($y); #indsat 2011.01.27 grundet tomme sider v. sideskift i kommentar. saldi_2 ordre id 3310
		# fwrite($psfp,"showpage");
		print "<!--function bundtekst slut-->";
	}
}
if (!function_exists('send_mails')) {
	if (file_exists("../../vendor/autoload.php"))
		include("../includes/formFuncIncludes/sendMail.php");
	else
		include("../includes/formFuncIncludes/oldSendMail.php");
}
if (!function_exists('find_saldo')) {
	function find_saldo($ordre_id)
	{
		print "<!--function find_saldo start-->";
		$r = db_fetch_array(db_select("select konto_id,ordredate,fakturadate from ordrer where id = '$ordre_id'", __FILE__ . " linje " . __LINE__));
		$konto_id = $r['konto_id'];
		$ordredate = $r['ordredate'];
		$fakturadate = $r['fakturadate'];
		($fakturadate) ? $transdate = $fakturadate : $transdate = $ordredate;

		$r = db_fetch_array(db_select("select sum(amount) as saldo from openpost where konto_id = '$konto_id' and transdate<='$transdate'", __FILE__ . " linje " . __LINE__));
		$kontosaldo = (float) $r['saldo'];
		return ($kontosaldo);
		print "<!--function find_saldo slut-->";
	}
}
if (!function_exists('utf8_iso8859')) {
	# Konverterer tekst fra UTF til ISO 8859-X - i første omgang kun for X=15, men senere mere generelt
	# Der kan angives hvilken udgave af ISO 8859 der skal konverteres til og ukendte tegn bliver
	# erstattet af tegnet ? (spørgsmålstegn). Angives 0 som udgave, forsøger funktionen selv at finde
	# den udgave, som passer bedst. Angives ingen benyttes udgave 15.
	# 2014-04-14 Claus Agerskov
	function utf8_iso8859($utf8tekst, $iso8859 = 15)
	{
		$utf8tekst = str_replace("¤", "€", $utf8tekst);
		$utf8tekst = str_replace("¦", "|", $utf8tekst);
		$utf8tekst = str_replace("¨", chr(34), $utf8tekst);
		$utf8tekst = str_replace("´", "'", $utf8tekst);
		$utf8tekst = str_replace("¸", ",", $utf8tekst);
		$utf8tekst = str_replace("¼", "1/4", $utf8tekst);
		$utf8tekst = str_replace("½", "1/2", $utf8tekst);
		$utf8tekst = str_replace("¾", "3/4", $utf8tekst);
		$isotekst = iconv("UTF-8", "ISO-8859-15//TRANSLIT", $utf8tekst);
		return ($isotekst);
		#	print "<!--function utf8_iso8859 slut-->";
	}
}
if (!function_exists('rykkerprint')) {
	function rykkerprint($konto_id, $rykker_id, $rykkernr, $maaned_fra, $maaned_til, $regnaar, $inkasso, bool $returnResults = false)
	{

		global $bg_fil, $bruger_id;
		global $db, $db_id, $deb_valuta, $deb_valutakurs;
		global $exec_path, $formularsprog, $psfp;
		global $htmfp, $ialt, $valuta, $s_id;
		global $pdftk,$ps2pdf,$weasyprint;

		if (!$formularsprog) $formularsprog = 'dansk';
		$deliveries = array();
		$mailantal = 0;
		$nomailantal = 0;
		$reminderMessages = array();   // 20261109 CL/ASR staff messages of the batch: one alert before the redirect
		$formular = $rykkernr + 5;
		if ($formular < 6) {
			$formular = 6;
		}
		$bg = "nix";

		$pfnavn = abs($bruger_id) . "_" . date("his") . "/" . "$rykkernr";

		$fsize = filesize("../includes/faktinit.ps");
		$fp = fopen("../includes/faktinit.ps", "r");
		#	$htmfp=fopen("../temp/$db/$pfnavn","w");

		$ps_ini = fread($fp, $fsize);
		fclose($fp);

		print "<!-- kommentar for at skjule uddata til siden \n";
		if (!file_exists("../logolib/$db_id")) {
			mkdir("../logolib/$db_id");
		}
		if ($pdftk && file_exists("../logolib/$db_id/bg.pdf")) {
			$logoart = 'PDF';
		} elseif (file_exists("../logolib/$db_id/$formular.ps")) {
			$logo = "../logolib/$db_id/$formular.ps";
			$logoart = 'PS';
		} elseif (file_exists("../logolib/$db_id/bg.ps")) {
			$logo = "../logolib/$db_id/bg.ps";
			$logoart = 'PS';
		} else {
			/*
			 *			$formularsprog = strtolower($formularsprog);
			 *			if (!$formularsprog || $formularsprog == 'dansk')
			 *				$tmp = "'dansk' or sprog=''";
			 *			else
			 *				$tmp = "'" . $formularsprog . "'";
			 */
			$qtxt = "select * from formularer where formular = '$formular' and art = '1' and beskrivelse = 'LOGO' and lower(sprog)='$formularsprog'";
			$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				$logo_X = $row['xa'] * 2.86;
				$logo_Y = $row['ya'] * 2.86;
			} else {
				$logo_X = 430;
				$logo_Y = 758;
			}
			if (file_exists("../logolib/logo_$db_id.eps")) {
				$logo = "../logolib/logo_$db_id.eps";
			}
			else {
				$logo = "../logolib/logo.eps";
			}
			$logoart = 'EPS';
		}
		print "-->\n";
		$logoart = 'PDF';
		if ($logoart != 'PDF') {
			$fsize = filesize($logo);
			$logofil = fopen($logo, "r");
			$translate = 0;
			$logo = "";
			while (!feof($logofil)) {
				$linje = fgets($logofil);
				if ($logoart == 'EPS') {
					if (substr($linje, 0, 2) != "%!") {
						if (strstr($linje, "translate") && (!$translate)) {
							$linje = "$logo_X $logo_Y translate \n";
							$translate = 1;
						}
						$logo = $logo . $linje;
					}
				} else {
					if (strstr($linje, 'showpage')) {
						$linje = '';
					}
					if (strstr($linje, '%%PageTrailer')) {
						$linje = '';
					}
					if (strstr($linje, '%%Trailer')) {
						$linje = '';
					}
					if (strstr($linje, '%%Pages:')) {
						$linje = '';
					}
					if (strstr($linje, '%%EOF')) {
						$linje = '';
					}
					$logo = $logo . $linje;
				}
			}
			fclose($logofil);
		}

		// Each print request keeps its own files so another tab cannot delete them.
		$printDirectory = abs((int) $bruger_id) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8));
		$mappe = "../temp/$db/" . $printDirectory;
		if (!mkdir($mappe, 0775)) {
			throw new RuntimeException('Udskriftsmappen kunne ikke oprettes.');
		}
		#	if ($inkasso) $printfilnavn=abs($bruger_id)."_".date("his")."/"."$inkasso";
		#	else
		if ($rykkernr[0]) {
			$printfilnavn = $printDirectory . "/" . "$rykkernr[0]";
		}
		else {
			$printfilnavn = $printDirectory . "/" . "rykker";
		}
		$psfp = fopen("../temp/$db/$printfilnavn.ps", "w");
		$htmfp = fopen("../temp/$db/$printfilnavn.htm", "w");
		$htminitxt = "<html>\n";
		$htminitxt .= "<head>\n";
		$htminitxt .= "<meta charset=\"UTF-8\"/>\n";
		$htminitxt .= "<title>$printfilnavn</title>\n";
		$htminitxt .= "<style>\n";
		$htminitxt .= "@page {\n";
		$htminitxt .= "size: A4;\n";
		$htminitxt .= "margin: 0;\n";
		$htminitxt .= "padding: 0;\n";
		$htminitxt .= "}\n";
		$htminitxt .= "body {\n";
		$htminitxt .= "height: 297mm;\n";
		$htminitxt .= "width: 210mm;\n";
		$htminitxt .= "margin-left: auto;\n";
		$htminitxt .= "margin-right: auto;\n";
		$htminitxt .= "}\n";
		$htminitxt .= "</style>\n";
		$htminitxt .= "</head>\n";
		$htminitxt .= "<body>\n";
		fwrite($htmfp, $htminitxt);
		// 20261109 CL/ASR One entry per reminder also when the caller passes no account list (bulk "Udskriv", inkasso), so every
		// ticked reminder is handled, not only the first (A8). Printed reminders always go to the batch print file.
		if (!is_array($konto_id)) $konto_id = array();
		for ($q = count($konto_id); $q < count($rykker_id); $q++) $konto_id[$q] = '';
		$batchPsfp = $psfp;
		$batchHtmfp = $htmfp;
		$mailHtm = array();   // 20261109 CL/ASR a mailed reminder's HTML (its PDF comes from its PS file), removed after the batch
		for ($q = 0; $q < count($konto_id); $q++) {
			#		$psfp=$psfp1;
			#		$htmfp=$htmfp1;
			// 20261126 ASR Review I4: an id that is not a reminder order (art R1-R3) is neither printed nor sent
			if ($rykker_id[$q] && !db_fetch_array(db_select("select id from ordrer where id = " . (int)$rykker_id[$q] . " and art like 'R%'", __FILE__ . " linje " . __LINE__))) {
				continue;
			}
			// 20261109 CL/ASR renteloven § 9 b before anything is printed or mailed (fee cap, fees on at most 3 reminders, 10 days
			// between reminders): a refused reminder is left out with a message. The layout follows each reminder's own level.
			if ($rykker_id[$q] && !$inkasso) {
				$refusal = formReminderRefusal((int)$rykker_id[$q]);
				require_once __DIR__ . '/reminderAutomation.php';
				$autoService = reminder_automation_service();
				if ($autoService && $autoService->job((int)$rykker_id[$q])) {
					$autoOrder = db_fetch_array(db_select('select mail_fakt from ordrer where id=' . (int)$rykker_id[$q], __FILE__ . ' line ' . __LINE__));
					// 20261126 ASR Review I7 (owner default Q10): while the flow is off here it is neither printed nor sent by hand
					$autoOff = formReminderAutomationOffRefusal((int)$rykker_id[$q], $autoService);
					if ($autoOff !== '') $refusal = $autoOff;
					elseif (($autoOrder['mail_fakt'] ?? '') !== 'on') $refusal = 'Automatiske rykkere skal godkendes og sendes pr. mail fra rykkeroversigten.';
				}
				if ($refusal !== '') {
					$reminderMessages[] = $refusal;
					continue;
				}
				// 20261126 ASR Review GPT-R-7: a tracked reminder that has not gone out is dated on the day it is sent, before it is rendered
				if ($autoService && $autoService->job((int)$rykker_id[$q])) {
					try {
						$autoService->dateForDispatch((int)$rykker_id[$q], (string)($GLOBALS['brugernavn'] ?? 'scheduler'));
					} catch (Throwable $e) {
						$reminderMessages[] = formReminderText(8135, 'Rykker {rykker} er ikke sendt: {tekst}',
							array('rykker' => formReminderNumber((int)$rykker_id[$q]), 'tekst' => $e->getMessage()));
						continue;
					}
				}
			}
			if ($rykker_id[$q] && ($rForm = db_fetch_array(db_select("select art from ordrer where id = " . (int)$rykker_id[$q], __FILE__ . " linje " . __LINE__)))) {
				$formular = ($rForm['art'] == 'R3') ? 8 : (($rForm['art'] == 'R2') ? 7 : 6);
			}
			$x = 0;
			$qtxt = "select * from formularer where formular = $formular and art = 3 and lower(sprog)='$formularsprog'";
			$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($query)) {
				if ($row['beskrivelse'] == 'generelt') {
					$antal_ordrelinjer = $row['xa'];
					$ya = $row['ya'];
					$linjeafstand = $row['xb'];
					$Opkt = $ya - ($antal_ordrelinjer * $linjeafstand);
				} else {
					$x++;
					$variabel[$x] = $row['beskrivelse'];
					$justering[$x] = $row['justering'];
					$xa[$x] = $row['xa'];
					$str[$x] = $row['str'];
					$laengde[$x] = $row['xb'];
					$color[$x] = $row['color'];
					$fed[$x] = $row['fed'];
					$kursiv[$x] = $row['kursiv'];
					$form_font[$x] = $row['font'];
				}
				$var_antal = $x;
			}

			$side = 1;
			$forfalden = 0;
			if (($konto_id[$q]) || ($rykker_id[$q])) {
				$id = $rykker_id[$q];

				$qtxt = "select ordrer.mail_fakt as mailfakt,ordrer.email as email,ordrer.art,ordrer.art as art,ordrer.ordredate as rykkerdate,";
				$qtxt .= "ordrer.sprog as sprog, ordrer.valuta as valuta,ordrer.felt_5 as inkasso from ordrer, adresser, grupper";
				$qtxt .= " where ";
				$qtxt .= "ordrer.id = $rykker_id[$q] and ordrer.art like 'R%' and adresser.id=ordrer.konto_id and " . nr_cast("grupper.kodenr") . " = adresser.gruppe and grupper.art = 'DG'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				($inkasso) ? $mailfakt = 'on' : $mailfakt = $r['mailfakt'];
				// 20261127 ASR Review GPT-H-1: a reminder printed on paper is checked again and counts as sent under the customer's dispatch lock,
				// so another reminder for the same invoice sent at the same time is checked after it (a mailed one: formSendReminderEntry())
				if (!$mailfakt && $rykker_id[$q] && !$inkasso) {
					$refusal = formReminderPrintChecked((int)$rykker_id[$q]);
					if ($refusal !== '') {
						$reminderMessages[] = $refusal;
						continue;
					}
				}
				if ($mailfakt) {
					$mailantal++;
					$pfnavn = $printDirectory . "/Rykker" . $rykker_id[$q];
					$pfliste[$mailantal] = $pfnavn;
					$pfnavn = $db . "/" . $pfnavn;
					$psfp2 = fopen("../temp/$pfnavn", "w");
					$psfp = $psfp2;
					// 20261109 CL/ASR its HTML must not go into the batch's printed page
					$htmfp = fopen("../temp/$pfnavn.htm", "w");
					$mailHtm[] = "../temp/$pfnavn.htm";
					#				if ($r['felt_5']) $email[$mailantal]=$r['felt_5'];
					$email[$mailantal] = $r['email'];
					$mailsprog[$mailantal] = strtolower((string)$r['sprog']);
					$mailRykkerId[$mailantal] = $rykker_id[$q]; // 20260814 LH
					#			$form_nr[$mailantal]=$formular;
				} else {
					$nomailantal++;
					$psfp = $batchPsfp;   // 20261109 CL/ASR after a mailed reminder, back to the batch print file
					// 20261109 CL/ASR each printed reminder its own HTML page file: <c>.htm, <c>_2.htm, ... (udskriv.php merges them in
					// order), as the positions on a page are absolute
					if ($nomailantal > 1) {
						$htmfp = fopen("../temp/$db/{$printfilnavn}_$nomailantal.htm", "w");
						fwrite($htmfp, $htminitxt);
					} else {
						$htmfp = $batchHtmfp;
					}
					// 20261109 CL/ASR a draft link reminder on paper is sent: formReminderPrintChecked() above (20261127 ASR Review GPT-H-1)
				}
				fwrite($psfp, $ps_ini);
				$formularsprog = strtolower((string)$r['sprog']);
				$art = $r['art'];
				$rykkerdate = $r['rykkerdate'];
				$deb_valuta = $r['valuta'] ?: 'DKK';
				if (!$valuta) {
					$valuta = 'DKK';
				}
				if (!$deb_valuta) {
					$valuta = 'DKK';
				}
				if ($art == 'R2') {
					$formular = 7;
				} elseif ($art == 'R3') {
					$formular = 8;
				}
				// 20261109 CL/ASR only a mailed reminder sets its form number; a printed one overwrote the previous mail's
				if ($mailfakt) $form_nr[$mailantal] = $formular;
				if (!$formularsprog) {
					$formularsprog = "dansk";
				}
				if ($deb_valuta != 'DKK') {
					$qtxt = "select kurs from grupper, valuta where grupper.art='VK' and grupper.box1='$deb_valuta' ";
					$qtxt .= "and valuta.gruppe = " . nr_cast("grupper.kodenr") . " and valuta.valdate <= '$rykkerdate' order by valuta.valdate desc";
				} else {
					$qtxt = NULL;
				}
				if ($qtxt && $r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
					$deb_valutakurs = $r2['kurs'];
				} else {
					$deb_valutakurs = 100;
				}
				$x = 0;
				$sum = 0;
				$momssum = 0;
				$tmp = 0;
				$y = $ya;
				$forfalden = 0;
				$dkkforfalden = 0;
				$amount = 0;
				// 20261109 CL/ASR a link reminder: where its fee went (stripe_reminders.fee_mode = next) and what its mail leaves out
				$pdfTreatment = formReminderPdfTreatment((int)$rykker_id[$q]);
				$qtxt = "select serienr as forfaldsdato, beskrivelse, pris as amount, enhed as openpost_id, vare_id ";
				$qtxt .= "from ordrelinjer where ordre_id = '$rykker_id[$q]' order by serienr,varenr desc";
				$q1 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r1 = db_fetch_array($q1)) {
					if ($r1['openpost_id'] && in_array((int)$r1['openpost_id'], $pdfTreatment['skip'], true)) {
						continue;   // 20261109 CL/ASR paid, settled or in flight: not on the link reminder (D3)
					}
					if ($r1['openpost_id']) {
						$qtxt = "select faktnr, amount, valuta, valutakurs, transdate from openpost where id = '$r1[openpost_id]'";
						if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
							$faktnr = $r2['faktnr'];
							if (!$r2['valuta']) {
								$r2['valuta'] = 'DKK';
							}
							if (!$r2['valutakurs']) {
								$r2['valutakurs'] = 100;
							}
							$valuta = $r2['valuta'];
							$valutakurs = (float) $r2['valutakurs'];
							$dkkamount = $r2['amount'] * $valutakurs / 100;
							if ($deb_valuta == $valuta) {
								$amount = $r2['amount'];
							} elseif ($deb_valuta != "DKK") {
								$amount = $dkkamount * 100 / $deb_valutakurs;
							} else {
								$amount = $dkkamount;
							}
						}
					} else {
						$faktnr = '';
						$amount = $r1['amount'];
						if ($deb_valuta == "DKK") {
							$dkkamount = $r1['amount'];
							$amount = $dkkamount * 100 / $deb_valutakurs;
						} else {
							$amount = $r1['amount'];
							$dkkamount = $amount * $deb_valutakurs / 100;
						}
					}
					if ($deb_valuta == 'DKK') {
						$amount = $dkkamount;
					}
					// 20261109 CL/ASR carried fee and interest (item lines) say where they are charged and stay out of "I alt"
					if ($pdfTreatment['carried'] && !$r1['openpost_id'] && (int)$r1['vare_id'] > 0) {
						$r1['beskrivelse'] .= $pdfTreatment['suffix'];
					} else {
						$forfalden += afrund($amount, 2); #20140628
						$dkkforfalden += afrund($dkkamount, 2); #20140628
					}
					$belob = dkdecimal($amount, 2);
					if ($amount) { #20200505
						for ($z = 1; $z <= $var_antal; $z++) {
							if ($variabel[$z] == "dato") {
								$z_dato = $z;
								skriv($id, $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", dkdato($r1['forfaldsdato']), "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "faktnr" && $faktnr) {
								$z_faktnr = $z;
								skriv($id, $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$faktnr", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if (strstr($variabel[$z], "bel") && $belob) {
								$z_belob = $z;
								skriv($id, $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", $belob, "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if (strtolower($variabel[$z]) == "beskrivelse") {
								$z_beskrivelse = $z;
								($laengde[$z]) ? $beskr = (substr($r1['beskrivelse'], 0, $laengde[$z])) : $beskr = $r1['beskrivelse']; #20190430
								skriv($id, $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$beskr", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
						}
					}
					$y = $y - 4;
				}
			}
			$ialt = dkdecimal($forfalden, 2);
			formulartekst($rykker_id[$q], $formular, $formularsprog);
			#		$ialt=dkdecimal($forfalden,2);
			find_form_tekst("$rykker_id[$q]", "S", "$formular", "0", "$linjeafstand", "");
			bundtekst($konto_id[$q]);
			if ($mailfakt) {
				fclose($psfp);
				fclose($htmfp);
			}
		}
		if (is_resource($batchPsfp)) fclose($batchPsfp);
		if (is_resource($htmfp)) fclose($htmfp);
		if (is_resource($batchHtmfp)) fclose($batchHtmfp);
		if ($mailantal > 0) {
			if (!isset($exec_path)) $exec_path = "/usr/bin";
			for ($x = 1; $x <= $mailantal; $x++) {
				// 20261126 ASR Review I7: a reminder that fails is named in the message and the batch goes on with the next one
				try {
					print "<!-- kommentar for at skjule uddata til siden \n";
					try {
						$source = "../temp/$db/$pfliste[$x]";
						$pdf = $source . '.pdf';
						system($ps2pdf . ' ' . escapeshellarg($source) . ' ' . escapeshellarg($pdf), $pdfStatus);
						if ($pdfStatus !== 0 || !is_file($pdf)) {
							throw new RuntimeException('Rykkerens PDF kunne ikke dannes.');
						}
						if ($logoart === 'PDF' && is_file("../logolib/$db_id/bg.pdf")) {
							$out = $source . 'x.pdf';
							system($pdftk . ' ' . escapeshellarg($pdf) . ' background ' . escapeshellarg("../logolib/$db_id/bg.pdf") . ' output ' . escapeshellarg($out), $backgroundStatus);
							if ($backgroundStatus !== 0 || !is_file($out) || !rename($out, $pdf)) {
								throw new RuntimeException('Rykkerens baggrund kunne ikke tilføjes.');
							}
						}
					} finally {
						print "--> \n";   // 20261126 ASR Review I7: closed also when the PDF fails, so no message ends up inside the comment
					}
					if ($inkasso) {
						return ("../temp/$db/$pfliste[$x].pdf");
						exit;
					} else {
						// 20261109 CL/ASR link reminders get the mail with payment links (classic PDF mail as fallback); classic ones as before
						$delivery = formSendReminderEntry((int)$mailRykkerId[$x], "../temp/$db/$pfliste[$x].pdf", (string)$email[$x], (string)$mailsprog[$x], $form_nr[$x]);
						$deliveries[(int)$mailRykkerId[$x]] = $delivery;
						$svar = $delivery['result'];
						if ($delivery['message'] !== '') {
							$reminderMessages[] = $delivery['message'];
						}
					}
				} catch (Throwable $e) {
					if ($returnResults || $inkasso) throw $e;   // the automatic run and inkasso report it themselves
					$reminderMessages[] = formReminderText(8135, 'Rykker {rykker} er ikke sendt: {tekst}',
						array('rykker' => formReminderNumber((int)$mailRykkerId[$x]), 'tekst' => $e->getMessage()));
				}
			}
		}
		foreach ($mailHtm as $file) {
			if (file_exists($file)) unlink($file);
		}
		if ($returnResults) return $deliveries;
		// 20261126 ASR Review M1: the page moves on once the message is read
		if ($nomailantal > 0) {
			print formReminderAlertThenGo($reminderMessages, "../includes/udskriv.php?ps_fil=$db/$printfilnavn&id=$id&art=R&udskriv_til=PDF");
			exit;
		}
		print formReminderAlertThenGo($reminderMessages, 'rapport.php?rapportart=openpost');
		exit;
	}
} #endfunc rykkerprint
#######################################################################################################
if (!function_exists('kontoprint')) {
	function kontoprint($konto_fra, $konto_til, $dato_fra, $dato_til, $kontoart, $email, $lang = 'Dansk')
	{
		global $bruger_id;
		global $db, $db_id;
		global $formularsprog;
		global $htmfp;
		global $mappe;
		global $printfilnavn, $psfp, $regnaar, $y;
		global $s_id;
		global $pdftk,$ps2pdf,$weasyprint;

		$kilde = ifset($_GET, 'kilde', NULL);
		if (!$kilde) {
			$kilde = ifset($_POST, 'kilde', NULL);
		}
		$openPostOnly = ($kilde == 'openpost');

		$dkkforfalden = $nomailantal = $mailantal = 0;
		$mailsprog = 'Dansk';
		($dato_fra) ? $dato_fra = usdate($dato_fra) : $dato_fra = "1970-01-01";
		$dato_til = usdate($dato_til);

		$formular = 11;

		$fsize = filesize("../includes/faktinit.ps");
		$fp = fopen("../includes/faktinit.ps", "r");
		$ps_ini = fread($fp, $fsize);
		fclose($fp);
		$fp = fopen("../includes/faktinit.htm", "r");
		$htm_ini = fread($fp, $fsize);
		fclose($fp);

		if (!isset($formularsprog) || !$formularsprog)
			$formularsprog = 'dansk';
		$r = db_fetch_array(db_select("select count(id) as antal from formularer where formular = '$formular' and lower(sprog)='$formularsprog'", __FILE__ . " linje " . __LINE__));
		if ($r['antal'] < 5) {
			include("../includes/formularimport.php");
			formularimport("../importfiler/formular.txt", '11');
		}
		// Each print request keeps its own files so another tab cannot delete them.
		$printDirectory = abs((int) $bruger_id) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(8));
		$mappe = "../temp/$db/" . $printDirectory;
		if (!mkdir($mappe, 0775)) {
			throw new RuntimeException('Udskriftsmappen kunne ikke oprettes.');
		}
		$printfilnavn = "$mappe/" . "kontoudtog";
		$psfp = fopen("$printfilnavn.ps", "w");
		$htmfp = fopen("$printfilnavn.htm", "w");
		fwrite($psfp, $ps_ini);
		fwrite($htmfp, $htm_ini);
		if (!$konto_til && $konto_fra)
			$konto_til = $konto_fra;
		if (!$konto_til)
			$konto_til = '9999999999';
		if (!$konto_fra)
			$konto_fra = '1';
		// SST-819 review: the loop below assigns these only inside its while, so a selection
		// matching nothing left them undefined and count($konto_id) threw a TypeError on PHP
		// 8. Reachable before this change with a nonexistent account number, and now also
		// with a range that contains only closed accounts.
		$konto_id = array();
		$x = 0;
		if (is_numeric($konto_fra)) {
			#20161124
			// SST-819 This compared $konto_fra with itself, so it was never true and the range
			// branch below was unreachable: printing a span of accounts silently printed only
			// the one in konto_fra and ignored konto_til. The 2016 note beside it says the
			// intent was "if konto_fra = konto_til, search specifically on kontonr", so the
			// comparison is against konto_til.
			// lukket is '' on most rows but NULL on others, and NULL != 'on' is NULL, not true -
			// which would have dropped those accounts from a range print instead.
			if ($konto_fra != $konto_til) {
				// is_numeric() above constrains konto_fra but nothing constrains konto_til or
				// kontoart, and both arrive from $_GET via debitor/kontoprint.php. While this
				// branch was dead that did not reach the database; enabling it, it does, so
				// escape them here.
				$konto_fra_esc = db_escape_string($konto_fra);
				$konto_til_esc = db_escape_string($konto_til);
				$kontoart_esc  = db_escape_string($kontoart);
				$qtxt = "select id,gruppe from adresser where kontonr>='$konto_fra_esc' and kontonr<='$konto_til_esc' and art = '$kontoart_esc' and (lukket is null or lukket != 'on')";
			} else {
				$qtxt = "select id,gruppe from adresser where kontonr='$konto_fra' and art = '$kontoart'";
			}
		} elseif ($konto_fra && $konto_fra != '*') {
			$konto_fra = str_beskrivelsreplace("*", "%", $konto_fra);
			$tmp1 = strtolower($konto_fra);
			$tmp2 = strtoupper($konto_fra);
			$qtxt = "select id,gruppe from adresser where (firmanavn like '$konto_fra' or lower(firmanavn) like '$tmp1' or upper(firmanavn) like '$tmp2') and art = '$kontoart' order by firmanavn";
		} else
			$qtxt = "select id,gruppe from adresser where art = '$kontoart' order by firmanavn";
		$q = db_select("$qtxt", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$konto_id[$x] = $r['id'];
			$kontoGruppe[$x] = $r['gruppe'];
			$x++;
		}
		for ($i = 0; $i < count($konto_id); $i++) {
			$udskrevet = NULL;
			$x = 0;
			$qtxt = "select * from formularer where formular = '$formular' and art = '3'";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($q)) {
				if ($row['beskrivelse'] == 'generelt') {
					$antal_ordrelinjer = $row['xa'];
					$ya = $row['ya'];
					$linjeafstand = $row['xb'];
					$Opkt = $ya - ($antal_ordrelinjer * $linjeafstand);
				} else {
					$x++;
					$variabel[$x] = $row['beskrivelse'];
					$justering[$x] = $row['justering'];
					$xa[$x] = $row['xa'];
					$str[$x] = $row['str'];
					$laengde[$x] = $row['xb'];
					$color[$x] = $row['color'];
					$fed[$x] = $row['fed'];
					$kursiv[$x] = $row['kursiv'];
					$form_font[$x] = $row['font'];
				}
				$var_antal = $x;
			}
			$side = 1;
			$forfalden = 0;
			$qxt = "select count(id) as postantal from openpost where konto_id='$konto_id[$i]' and transdate >= '$dato_fra'";
			$r = db_fetch_array(db_select("$qxt", __FILE__ . " linje " . __LINE__));
			$postantal[$i] = $r['postantal'];
			if ($konto_id[$i] && $postantal[$i]) {
				$q = db_select("select * from adresser where id=$konto_id[$i]", __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$betalingsbet = $r['betalingsbet'];
					$betalingsdage = $r['betalingsdage'];
					$qtxt = "select box3 from grupper where art='DG' and kodenr='$r[gruppe]' and fiscal_year = '$regnaar'";
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$kontovaluta = $r2['box3'];
					if (!$kontovaluta)
						$kontovaluta = 'DKK';

					if ($email)
						$mailantal++;
					else
						$nomailantal++;
					$debet = 0;
					$kredit = 0;
					$form_nr[$mailantal] = $formular;
					if (!$formularsprog)
						$formularsprog = "dansk";
					$y = $ya;
					if ($kontovaluta == 'DKK')
						$dagskurs = 100;
					else {
						$qtxt = "select kodenr from grupper where box1 = '$kontovaluta' and art='VK'";
						$r1 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						$valutakode = $r1['kodenr'];

						// Check if valutakode is valid before proceeding
						if (!empty($valutakode) && is_numeric($valutakode)) {
							$qtxt = "select kurs from valuta where gruppe ='$valutakode' and valdate <= '$dato_til' order by valdate desc limit 1";
							$r1 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							$dagskurs = $r1['kurs'];
						} else {
							// Fallback: use default exchange rate
							$dagskurs = 100;
						}
					}
					if ($dato_fra > '1970-01-01') {
						$saldo = 0;
						$qtxt = "select transdate,amount,valuta,valutakurs from openpost where konto_id='$konto_id[$i]' and transdate < '$dato_fra'";
						if ($openPostOnly) {
							$qtxt .= " and (udlignet != '1' or udlignet is null)";
						}
						$qtxt .= " order by transdate";
						$q1 = db_select("$qtxt", __FILE__ . " linje " . __LINE__);
						while ($r1 = db_fetch_array($q1)) {
							if ($kontovaluta == $r1['valuta'])
								$saldo += $r1['amount'];
							else {
								$qtxt = "select kodenr from grupper where box1 = '$kontovaluta' and art='VK'";
								$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
								$valutakode = $r2['kodenr'];

								// Check if valutakode is valid before proceeding
								if (!empty($valutakode) && is_numeric($valutakode)) {
									$qtxt = "select kurs from valuta where gruppe ='$valutakode' and valdate <= '$r1[transdate]' order by valdate desc limit 1";
									$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
									if ($r2 && !empty($r2['kurs'])) {
										$dagskurs = $r2['kurs'];
										$saldo += $r1['amount'] * $r1['valutakurs'] / $r2['kurs'];
									} else {
										// Fallback: use amount as-is if no exchange rate found
										$saldo += $r1['amount'];
									}
								} else {
									// Fallback: use amount as-is if no valutakode found
									$saldo += $r1['amount'];
								}
							}
						}
						for ($z = 1; $z <= $var_antal; $z++) {
							if ($variabel[$z] == "beskrivelse") {
								$z_beskrivelse = $z;
								skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", "Primosaldo", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "saldo") {
								$z_saldo = $z;
								$dksaldo = dkdecimal($saldo);
								if (!$dksaldo)
									$dksaldo = "0,00";
								skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$dksaldo", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
						}
					} else {
						$saldo = 0;
						$dksaldo = "0,00";
					}
					$y = $y - 4;
					$qxt = "select * from openpost where konto_id='$konto_id[$i]'  and transdate >= '$dato_fra' and transdate <= '$dato_til'";
					if ($openPostOnly) {
						$qxt .= " and (udlignet != '1' or udlignet is null)";
					}
					$qxt .= " order by transdate,id";
					$q1 = db_select("$qxt", __FILE__ . " linje " . __LINE__);
					while ($r1 = db_fetch_array($q1)) {

						$valuta = $r1['valuta'];
						$amount = $r1['amount'];
						$valutakurs = (float) $r1['valutakurs'];
						$ordre_id = $r1['refnr'];
						if (!$valuta)
							$valuta = 'DKK';
						if (!$valutakurs)
							$valutakurs = 100;
						$debet = 0;
						$kredit = 0;
						($amount >= 0) ? $debet = $amount : $kredit = $amount * -1;

						// Convert debit and credit to customer's preferred currency
						if ($kontovaluta != $valuta) {
							// Get exchange rate for customer's currency
							$qtxt = "select kodenr from grupper where box1 = '$kontovaluta' and art='VK'";
							$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							$valutakode = $r2['kodenr'];

							if (!empty($valutakode) && is_numeric($valutakode)) {
								$qtxt = "select kurs from valuta where gruppe ='$valutakode' and valdate <= '$r1[transdate]' order by valdate desc limit 1";
								$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
								if ($r2 && !empty($r2['kurs'])) {
									$customer_kurs = $r2['kurs'];
									// Convert from transaction currency to customer currency
									$debet = $debet * $valutakurs / $customer_kurs;
									$kredit = $kredit * $valutakurs / $customer_kurs;
								}
							}
						}
						#				$saldo+=$debet-$kredit;
						$dkkamount = $amount * 100 / $valutakurs;
						if ($r1['forfaldsdate'])
							$forfaldsdato = dkdecimal($r1['forfaldsdate']); #20200405
							elseif ($debet)
								$forfaldsdato = forfaldsdag($r1['transdate'], $betalingsbet, $betalingsdage);
						/*
					}
					if ($deb_valuta!="DKK" && $deb_valuta!=$valuta) $amount=$dkkamount*100/$deb_valutakurs;
					elseif ($deb_valuta==$valuta) $amount=$r2['amount'];
					else $amount=$dkkamount;
					*/
						if ($kontovaluta == $r1['valuta'])
							$saldo += afrund($r1['amount'], 2);
						elseif ($kontovaluta != $baseCurrency) {
							$qtxt = "select kodenr from grupper where box1 = '$kontovaluta' and art='VK'";
							$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							$valutakode = $r2['kodenr'];

							// Check if valutakode is valid before proceeding
							if (!empty($valutakode) && is_numeric($valutakode)) {
								$qtxt = "select kurs from valuta where gruppe ='$valutakode' and valdate <= '$r1[transdate]' order by valdate desc limit 1";
								$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
								if ($r2 && !empty($r2['kurs'])) {
									$saldo += afrund($r1['amount'] * $r1['valutakurs'] / $r2['kurs'], 2);
								} else {
									// Fallback: use amount as-is if no exchange rate found
									$saldo += afrund($r1['amount'], 2);
								}
							} else {
								// Fallback: use amount as-is if no valutakode found
								$saldo += afrund($r1['amount'], 2);
							}
							#							$saldo=afrund($saldo,2);
						} else {
							$saldo += afrund($r1['amount'], 2);
						}
						#			$saldo+=$amount; 20150316
						$dkkforfalden += $dkkamount;
						$belob = dkdecimal($amount, 2);
						for ($z = 1; $z <= $var_antal; $z++) {
							if ($variabel[$z] == "dato") {
								$z_dato = $z;
								$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", dkdato($r1['transdate']), "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "forfaldsdato") {
								$z_forfaldsdato = $z;
								$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", $forfaldsdato, "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "faktnr") {
								$z_faktnr = $z;
								$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$r1[faktnr]", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "beskrivelse") {
								$z_beskrivelse = $z;
								$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", substr($r1['beskrivelse'], 0, $laengde[$z]), "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "debet") {
								$z_debet = $z;
								if ($debet)
									$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", dkdecimal($debet, 2), "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "kredit") {
								$z_kredit = $z;
								if ($kredit)
									$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", dkdecimal($kredit, 2), "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if ($variabel[$z] == "saldo") {
								$z_saldo = $z;
								$dksaldo = dkdecimal($saldo, 2);
								if (!$dksaldo)
									$dksaldo = "0,00";
								$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", "$dksaldo", "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
							if (strstr($variabel[$z], "bel") && $belob) {
								$z_belob = $z;
								$y = skriv('0', $str[$z], "$fed[$z]", "$kursiv[$z]", "$color[$z]", $belob, "ordrelinjer_" . $Opkt, "$xa[$z]", "$y", "$justering[$z]", "$form_font[$z]", "$formular", __LINE__);
							}
						}
						$y = $y - 4;
						if ($y <= $Opkt) {
							$y = formulartekst($konto_id[$i], $formular, $formularsprog);
							$ialt = dkdecimal($forfalden, 2);
							find_form_tekst(0, "S", "$formular", "0", "$linjeafstand", "");
							bundtekst(0);
							$qtxt = "select * from formularer where formular = '$formular' and art = '3' and beskrivelse='generelt'";
							$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
							$y = $r['ya'];
							$udskrevet = $side - 1; #20150410
						}
					}
					if ($udskrevet != $side) {
						formulartekst($konto_id[$i], $formular, $formularsprog);
						$ialt = dkdecimal($forfalden, 2);
						find_form_tekst(0, "S", "$formular", "0", "$linjeafstand", "");
						bundtekst(0);
					}
				}
			}
		}
		fclose($psfp);
		fclose($htmfp);
		#if ($mailantal>0) include("mail_faktura.php");
		if ($mailantal > 0) {
			if (!isset($exec_path))
				$exec_path = "/usr/bin";
			#	$qtxt="select * from formularer where formular = '11' and art = '5' and sprog='Dansk' order by xa,id";
			#	$r=db_fetch_array(db_select($qtxt",__FILE__ . " linje " . __LINE__));
			// SST-819 review: this ran once per account. $printfilnavn is a single document
			// holding every selected account's statement, and nothing below varies with the
			// counter, so a range of N accounts converted and emailed the same combined PDF N
			// times. Harmless while the range branch was dead and only ever yielded one
			// account; a visible regression once it works. Send it once.

			#		print "<!-- kommentar for at skjule uddata til siden \n";$db/$printfilnavn
			system("$ps2pdf $printfilnavn.ps $printfilnavn.pdf");
			if (file_exists($pdftk) && file_exists("../logolib/$db_id/bg.pdf")) {
				$out = $printfilnavn . "x.pdf";
				system("$pdftk $printfilnavn.pdf background ../logolib/$db_id/bg.pdf output $out");
				if (file_exists("$printfilnavn.pdf"))
					unlink("$printfilnavn.pdf");
				system("mv $out $printfilnavn.pdf");
				#		} else {
				#			if (file_exists("$printfilnavn.pdf")) unlink ("$printfilnavn.pdf");
				#			system ("mv ../temp/$db/$printfilnavn.pdf $printfilnavn.pdf");
			}
			send_mails(0, "$printfilnavn.pdf", $email, $mailsprog, $formular, '', '', '', 0);
		}
		if ($nomailantal > 0) {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/udskriv.php?ps_fil=$printfilnavn&udskriv_til=PDF&udskrift=kontokort\">";
		}
		return;
		#print "<a href=\"../includes/luk.php\">Luk</a>";
		exit;
	}
} #endfunc kontoprint
function findWeight($id, $wType, $deliverNo)
{
	$wType = strtolower($wType);
	$weight = 0;
	if ($wType == 'netweight' || $wType == 'grossweight') {
		$qtxt = "select batch_salg.antal,varer.$wType as weight from batch_salg,varer where ";
		$qtxt .= "batch_salg.ordre_id='$id' and batch_salg.lev_nr='$deliverNo' and batch_salg.vare_id=varer.id";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$weight += $r['antal'] * $r['weight'];
		}
	}
	return "$weight";
}
