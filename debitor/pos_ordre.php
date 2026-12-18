<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/pos_ordre.php --- ver 5.1.1 --- 2026.12.17 ---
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
// 2019-01-06 - PHR Tilføjet mulighed for totalrabat - Søg 'totalrabat'  
// 2019-01-07 - PHR Kortbeløb kan nu rettes ved kasseoptælling - Søg 'change_cardvalue'  
// 2019-01-11 - PHR Decimalfejl i $udtages.   
// 2019-01-23 - LN	(pos_txt_print) Udtræk af momssatser fra de enkelte varelinjer til bruge for detaljeret bon. 20190123
// 2019-02-15 - CA Moved the function varescan (itemscan in English) to the independent file debitor/func/pos_ordre_itemscan.php 20190215
// 2019-03-12 - LN Call newly made functions, to make and print x-report, z-report, and added argument to betaling
// 2019-03-14 - PHR Varius minor changes related to 'kasseoptælling'.
// 2019-03-14	- PHR	Varius changes in function 'kassebeholdning' according to 'change_cardvalue'
// 2019-03-18 LN Inlude new file to set txt on pos_ordre frontpage
// 2019-03-19 LN Add new check such that pos_txt_print is not called wrong if it is a report
// 2019-03-19 LN Call new function to get unique box id
// 2019-03-20 LN Set Z-report button on box count after pressing accept when country is Norway
// 2019-04-24 PHR various changes related to tilfravalg as added item was without price at 'bon' and addes items was listed trible after finished. // 2019-05-03 LN Moved pos_txt_print function to separate file.
// 2019-08-13 PHR Added 'refresh to pos_ordre.php' at end of function 'posbogfor' to avoid repeated 'cash takeout' 20190813
// 2019-09-03 PHR Added $varemomssats in function pos_txt_print. Pos prints had errors in item rabate on different VAT items. 20190903
// 2019-10-02 PHR Function posbogfor Added accounting of VAT if diff account is taxed. look for $diffVat.
// 2019-10-30 PHR Function posbogfor Corrected accounting of VAT if diff account is taxed.
// 2019-11-30 PHR Function posbogfor Corrected accounting of diff in different currency.
// 20200112 PHR	Added $initId to avoid double accounting if refreshing after return from printserver not present 
// 20200603	PHR	Added '$ny_beskrivelse' to opret_ordrelinje. 
// 20200619 PHR Added "&& !$vare_id_ny && !$folger" to 20200112
// 20200804 PHR	Minor changes to $pfs (PosFontSize)
// 20200929 PHR  Added "or stregkode = '$varenr_ny'" - 20200929
// 20201029	PHR If using 'on amount' when new item is about to be inserted and no price is given, finish is canceled and alert shown. 
// 20201109 PHR In 'skift_bruger' password is required even if same user.
// 20201114 PHR Enhanged 'tilfravalg' add/remove to food items, (fx. extra bacon or no tomatoes in burger) $tilfravalgNy
// 20201117 PHR replaced 'localhost' by $printserver to make customer display usable with Raspberry 
// 20201206 PHR Corrected params in call to 'kundedisplay'
// 20210112 PHR Lots of changes related to 'settleCommission'
// 20210125 PHR Lots of changes related to 'voucher'
// 20210225 PHR Function find_kassesalg. line starting with '($o_liste)?' was by mistake commented out.
// 20210310 PHR Fixed some errors created by cleanup in undefined vars. related to '$bordnr'. 
// 20210311 PHR Fixed more errors in acount sale and printing last receipt. 
// 20210320 PHR Made it possible to change qty in items with add ons 202103220
// 20210403 PHR If barcode is scanned in dicsount box, it is now treaded as new item. 20210403
// 20210410 PHR Added createPayList
// 20210429 PHR Changer box5 to felt_5 #20210429
// 20210623 PR Rewritten routine as order id sometimes changed after inserting first item.
// 20210810 LOE Changed this variable name to beskrivelse_ny for a 't' value substring
// 20210811 LOE $fokus!="beskrivelse_ny added to this block of code
// 20210812 LOE Added $beskrivelse_old variable;
// 20210813 LOE Added this block of code to take care of text 
// 20210815 LOE Set up $default_discounttxt for initial rabat on the frontend
// 20210817 LOE Translated some texts
// 20210820 LOE Translated alert texts
// 20210822 PHR	rewritten some parts of discounttxt and added $newDiscounttxt.	
// 20210823 PHR	Initialization of $kasse. (line 219)
// 20210826 PHR	changed elseif to if ad it sometimes got an order from another 'kasse' after account lookup. 
// 20210903 PHR changed from max (id) to sort by tidspkt desc limit 1 as it is not always the highest ID 
// 20210906 PHR Added textNew - check same date in pos_ordre_itemscan.
// 20220222 PHR Added Rounded checksum in X-report
// 20220614 PHR Tilfravalg was reset when changing price or rebate. See pos_ordre_itemscan.php too. 
// 20220726	PHR Added barcodeNew to be inserted into orderline colunm 'barcode'
// 20230617 PHR php8
// 20231223 PHR find_kassesalg omdøbt og flyttet til findBoxSale
// 20240227	PK	commented out due to duplication in database (will be written in cashBalance.php)
// 20240415 PHR Moved function delbetal to pos_ordre_includes/paymentFunc/partPayment.php
// 20240723 PHR added fiscal_year in queries for art = 'POS'
// 20240729 PHR Various translations
// 20250526 PHR added "if ($returside == 'kassespor.php') .... " to function primary_menu as 'retur til kassespor' didn't work
// 20250619 PHR proforma button can nov be called anything - not nessecary 'proforma'
// 20250701 PHR Updated call to 'moveToOwnAccount' who work without 'moveToCustomerAccount' set
// 20250701 PHR Check if order exists. if not set id to 0
// 20250806 PHR php8 issue in sizeof($_POST)
// 20250816 PHR Compared and merged changes from ssl7
// 20260827 CDX/PHR Use supplier account lookup from the customer button in test_31.
// 20251007 PHR Changed "$_POST['proforma'] == 'Proforma')" to "$_POST['proforma'])" 
// 20260204 PHR Back button did not work if focus was 'Modtaget'
// 20260211 PHR Updated cashCount 
// 20260225 PHR Updated cashCount
// 20260316 PHR Corrected Currency error in cashCount
// 20260403 PHR Added && '$leveres[0] != 0' as leveres else is set to 0 if qty was changed and kokkelprint became reset.
// 20260523 CL/PHR function posbogfor: Changed payment type query to LEFT JOIN with COALESCE(felt_1) so orders
//                 without pos_betalinger rows are included when finding distinct betaling types
// 20260523 CL/PHR function posbogfor: Changed order lookup query to LEFT JOIN with COALESCE(felt_1/valuta)
//                 so art='DO' orders without pos_betalinger are passed to bogfor_nu
// 20260601 Sawaneh Out-of-stock popup now also fires for sub-items of a samlesæt (set), not just the master varenr
// 20260604 PHR change_cardvalue: (float)$ny_kortsum[$x] → usdecimal() — dansk format "12.378,02" blev tolket som 12.378
// 20260707 MJ Add kasse to form action URL so drawer kasse is preserved on POST; restore commented-out drawer redirect in aabn_skuffe
// 20260901 CL/LH opdater_konto: validated o_art mode from lookup row click; KO loads creditor
//                 accounts only, and a missing/wrong-art account no longer wipes the order
// 20260904 Sawaneh WP-1.3c: luk.php returside now set on the popup=1 request flag, not the popup preference
// 20260907 CDX/LH Preserve popup context through POS forms, redirects and menu actions.
// 20260907 CDX/PHR Include calculated cash balances in the approval freshness check.
// 20260907 CDX/PHR Assign the cash report to included sales that were already posted.
// 20260908 CDX/LH Keep approval validation and eligible-order reads in one transaction snapshot.
// 20260914 CL/SZ SST-744: function posbogfor: on the $id (cash-line) branch, show bogfor_nu's
//             actual return instead of a hardcoded generic uoverensstemmelse alert, which masked
//             actionable errors (e.g. a missing VAT code on a posting account) from the user.
// 20260914 CL/SZ SST-744: function posbogfor: CodeRabbit review - embed the alert text via
//             json_encode() instead of a manual string-replace, matching index/login.php's
//             existing pattern for the same problem.
// 20261002 CL/SZ SST-812: Hand the final focus() to javascript/posScanBuffer.js (inlined in the head by includes/online.php), which replays scanner keystrokes typed while a scan reloads the page.
//                The final focus() call now escapes $fokus and falls back to varenr_ny when the named field is missing or hidden, instead of throwing and leaving no focus.
// 20261002 CL/SZ SST-813: function kundedisplay: the saldi.dk box-IP lookup moved to kundedisplayBoxLookup() with a 2 s timeout, tried once per request and logged on failure.
//                An unreachable saldi.dk no longer holds the POS request for the 60 s default socket timeout.
// 20261002 CL/SZ SST-813: Load stockWarningPopup.js with a filemtime version, as ordre.php does, so POS terminals pick up the keyboard/focus fix instead of a cached copy.
// 20261002 CL/SZ SST-813: function kundedisplayBoxLookup: CodeRabbit review - make the 2 s a total limit for the whole lookup (cURL CURLOPT_TIMEOUT_MS), since the stream wrapper's timeout is per read.
//                The stream fallback without cURL now gives the read only the time left after opening.
// 20261023 CL/LH MB-95: "på beløb" set item: opret_saet() was called with 6 of its 7 arguments (ArgumentCountError on PHP 8),
//                the lager landing in $incl_moms. Pass usdecimal($pris_ny, 2), 'on', $lager_ny like the other POS opret_saet() call.
// 20260928 SS Declared $permission_key = 'pos.kasse' (point-of-sale access per role).
// 20261104 CL/ASR function posbogfor: the till account per currency is read as findBoxSale() reads it, from settings VK/till_account_<currency> for the till and from the box4 list only while no such row is stored.
//                 A box4 that is the "used in the till" flag '1' is no longer taken as account 1 for till 1.
// 20261027 CDX/MJ SST-876 Drain webshop retry updates after the gift-card settlement transaction commits.
// 20261029 CDX/MJ SST-876 Align the header version with this branch's behavior changes.
// 20261104 CL/ASR function posbogfor: the till account per currency is read as findBoxSale() reads it, from settings VK/till_account_<currency> for the till and from the box4 list only while no such row is stored.
//                 A box4 that is the "used in the till" flag '1' is no longer taken as account 1 for till 1.
// 20261109 CL/SS SST-919: kasseoptalling: default commission from-date from commissionDefaultFromDate(), the day of the register's last settled sale.
// 20261112 CL/SS MB-49: The card terminal's return shows afslut()'s error, as the other afslut() callers do.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261117 CL/ASR POS-F3: function posbogfor: a foreign-currency cash difference on a difference account with a VAT code posts a balanced voucher as the base-currency branch does.
//                 The difference account takes the amount ex VAT, the VAT account the VAT on the same side, and the till account row carries no VAT.
//                 POS-F8: The counted takings and difference in a foreign currency keep their decimals instead of being cut to whole units, and takings, difference and withdrawal are posted in the base currency rounded to whole cents.
//                 POS-F2: function kasseoptalling: the turnover in the count form includes the takings counted in foreign currencies, which findBoxSale() no longer lists as a card named 'Kontant'.
// 20261117 CL/ASR function posbogfor: a sale with a Konto part is posted once, on its own with its receivable, whatever the other tenders.
//                 Unposted sales on account and sales dated before the active fiscal year are posted too, in their own fiscal year.
//                 After a posting into an earlier fiscal year the following years' opening balances are updated.
//                 The count stops with a message before posting when the period of a sale is locked, also in the active year.
//                 It also stops when the year of a sale is missing, closed for posting, or its result cannot be carried to the active year.
// 20261118 CL/ASR function posbogfor: a sale dated in a deleted fiscal year or in none is not posted and does not stop the close; it keeps status 3 and is listed in a warning after the close (owner's decision 18 Nov 2026).
//                 The fiscal year of a sale comes from posSaleFiscalYear(), which findBoxSale() also uses, so the count expects only what the close posts.
//                 The commission of a sale from an earlier fiscal year is moved to the commission account in that year, dated as the sale.
//                 The checks that an earlier year's result reaches the active year moved unchanged to posSaleFiscalYear.php.
//                 The count is also refused when the close posted into an earlier fiscal year on an account that is not in that year's chart.
// 20261119 CL/ASR function posbogfor: a sale from an earlier fiscal year on a chart without a Sideskift account is posted and carried onto 6940, and where its year's result has no account at all it is posted and listed in a warning after the close instead of refusing the count (owner's decision 19 Nov 2026).
// 20261119 CL/ASR function posbogfor: a close that posts a sale from an earlier fiscal year takes the opening-balance carry's lock before its transaction, so its snapshot never misses another session's carry and no other carry writes over its own (p1-pos-close-R1).
//                 Such a sale that came after that check, or a lock the database refuses, rolls the close back and asks the clerk to approve the count again.
//                 A till account of an earlier year that the carry does not take onto the till's account in the active year is listed for the bookkeeper after the close (p1-pos-close-F4).
//                 A row of the active year that the carry writes and another session changed after the close's snapshot also rolls the close back and asks the clerk to approve again, instead of the database error box and its mail.
// 20261124 CL/MJ MB-188: A payment on account, or an amount ending in k, without a customer opens the customer lookup (kontoopslag()) instead of stopping on the undefined pos_kontoopslag().
// 20261125 CL/SS MB-49: The terminal and day-end refusal alerts go through jsString(), so a LATIN9 text with æøå is not blank.
// 20261125 CL/ASR function posbogfor: the close's own refusals and warnings (fiscal years, carry, till accounts) go through posTextUtf8() and posTextHtml(), so on a LATIN9 ledger a fiscal year name with æøå no longer blanks the alert.
// 20261209 CL/MMR SST-1116: function posbogfor: only sales from the active fiscal year are posted again (fakturadate >= regnstart), as before 20261117.
//                 Unposted sales from earlier years were posted into those years without a warning, and the opening-balance carry then rewrote the primo of every following year up to the active one.
//                 posCloseCarries() gets the same lower bound, so an old unposted sale no longer makes the close wait for the carry's lock.
// 20261217 CL/MMR SST-1128: The user-switch dialog keeps the order, table and menu it was opened from, and the switch is handled before the order is chosen.
//                 After the right password the till goes back to that order, table and menu; after a wrong one the user is unchanged and the till goes back to it too.
//                 Without an order or table (the timeout switch) the till chooses the order as before, and a wrong password opens the dialog again.
//                 The user name is escaped in the password check and in the Ekspedient button's lookup, and the order id there is cast to a number.
//                 The switch dialog compares user names as strings, so with the user 1 active the user 01 is still offered, and the other way round.
@session_start();
$s_id = session_id();
ob_start();
$modulnr = 5;
$permission_key = 'pos.kasse';
$title = "POS Ordre";
$css = "../css/pos.css";
$addRemove = $afd = $afslut = $antal_ny = $afd_lager = $afd_navn = NULL;
$barcodeNew = $beskrivelse_ny = $betaling = $betaling2 = $bordnavn = $bordnr = NULL;
$country = NULL;
$delayLoad = $del_bord = $delbetaling = NULL;
$kasse = $konto_id = NULL;
$fokus = "varenr_ny";
$id = $initId = $indbetaling = NULL;
$modtaget = $modtaget2 = NULL;
$next_varenr = $ny_bruger = NULL;
$obstxt = NULL;
#$printserver="localhost";
$pre_bordnr = $pris_ny = NULL;
$rabat_ny = $ref = NULL;
$saldi_bet = $skift_bruger = $status = $svar = $svnr = NULL;
$valutakurs = '100';
$vare_id = $vis_kassenr = NULL;

$bord = $koekkenprinter = $lagernr = $lagernavn = array();

(isset($_COOKIE['saldi_pfs'])) ? $pfs = $_COOKIE['saldi_pfs'] : $pfs = 10;
$ifs = $pfs * 1.3;

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
$posIsPopup = !empty($_GET['popup']) || !empty($_POST['popup']);
$posReturnTarget = nav_sanitize_returside($_GET['returside'] ?? $_POST['returside'] ?? null);
$posNavigationQuery = $posIsPopup ? 'popup=1&' : '';
if ($posReturnTarget !== '') {
	$posNavigationQuery .= 'returside=' . rawurlencode($posReturnTarget) . '&';
}
include("../includes/ordrefunc.php");
include("../includes/posmenufunc.php");
include("../debitor/func/pos_ordre_itemscan.php"); # 20190215


include("pos_ordre_includes/boxCountMethods/boxCount.php"); #20190219
include("pos_ordre_includes/boxCountMethods/printBoxCount.php"); #20190219
include("pos_ordre_includes/boxCountMethods/boxCountText.php"); #20190219

include("pos_ordre_includes/frontpage/itemTxt.php"); #20190219 

#include("pos_ordre_includes/voucherFunc/setup.php"); # 20181220
include("pos_ordre_includes/voucherFunc/checkVoucher.php"); # 13-11-2024
#include("pos_ordre_includes/divFuncs/takeAway/setup.php");
include("pos_ordre_includes/report/reportSetup.php");

include("pos_ordre_includes/helperMethods/helperFunc.php"); #20190219 
include("pos_ordre_includes/helperMethods/helperFuncII.php"); #20190219 

include("pos_ordre_includes/posTxtPrint/posTxtPrintFunc.php"); #20190503

include("pos_ordre_includes/showPosLines/showPosLinesFunc.php"); #20190510 

include("pos_ordre_includes/exitFunc/exit.php"); #20190510

global $baseCurrency;
$valuta = $baseCurrency;
if(isset($_GET["payment_id"])){
	$_SESSION["payment_id"] = $_GET['payment_id'];
}

if (get_settings_value("mobilepos", "POS", "off", NULL, $kasse = $_COOKIE["saldi_pos"]) == "on") {
	$width = get_settings_value("mobilwidth", "POS", "510", null, $_COOKIE["saldi_pos"]);
	$zoom = usdecimal(get_settings_value("mobilzoom", "POS", "1.0", null, $_COOKIE["saldi_pos"]));
	print "<meta name='viewport' content='width=$width, initial-scale=$zoom, maximum-scale=$zoom, user-scalable=0'>";
}
global $menu;
if ($menu == 'T') {
	if (!$bgcolor)
		$bgcolor = "#000000";
	print "<body bgcolor=\"$bgcolor\" link=\"#000000\" vlink=\"#000000\" alink=\"#000000\">\n";
	print "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\">\n
	<html>\n
	<head><title>$title</title><meta http-equiv=\"content-type\" content=\"text/html; charset=$charset;\">\n
	<meta http-equiv=\"content-language\" content=\"da\">\n
	<meta name=\"google\" content=\"notranslate\">\n";
	global $meta_returside;
	if ($meta_returside)
		print "$meta_returside"; #20140502
	if ($css)
		print "<link rel=\"stylesheet\" type=\"text/css\" href=\"$css\">\n";
	else
		print "<link rel=\"stylesheet\" type=\"text/css\" href=\"../css/saldimenu.css\"/>\n";
	if (substr($title, 0, 3) == 'POS') { # 21071009
		($title == 'POS_ordre' && isset($_COOKIE['saldi_pfs'])) ? $pfs = $_COOKIE['saldi_pfs'] : $pfs = 10;
		print "<style> body {font-family: Arial, Helvetica, sans-serif;font-size: " . $pfs . "pt;} </style>";
		print "<style> table {font-family: Arial, Helvetica, sans-serif;font-size: " . $pfs . "pt;} </style>";
	}
	print "<script type=\"text/javascript\" src=\"../javascript/jquery-1.8.0.min.js\"></script>\n"; #20140502
	print "<script type=\"text/javascript\" src=\"../javascript/jquery.autosize.js\"></script>\n"; #20140502
	print "<script LANGUAGE=\"JavaScript\" SRC=\"../javascript/overlib.js\"></script>\n";
	print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>\n"; #20140502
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
		$(document).ready(function () {

			if(typeof $('.autosize') !== 'undefined' && typeof $('.autosize').autosize !== 'undefined') $('.autosize').autosize();
		});
		// jQuery funktion til ordrelinjer i ordre.php. Ved tryk på enter submitter formen og ved shift+enter laver den ny linje i textarea
		$(function () {
			$('textarea.comment').keyup(function (e) {
				if (e.which == 13 && !e.shiftKey) {
					$("#submit").click();
				}
			});
		});
		// $(document).on('focus', 'textarea', function(){
		//            autosize($('textarea'));  //20201218
		//});	
	</script>
	<?php
	# <-- 20140502
	print "</head>\n";
}


$receipt_id = if_isset($_GET['receipt_id'], 0);

$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='ordrelinjer' and ";
$qtxt.= "column_name = 'barcode'";
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "ALTER TABLE ordrelinjer ADD COLUMN barcode varchar(20)";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}


$logfile = "../temp/$db/posOrder.log";
if (file_exists($logfile)) chmod($logfile, 0666);
#$tracelog = fopen($logfile,"a");
$tracelog = NULL;
if ($tracelog) fwrite($tracelog, date("Ymd His") . "\n");
#$calculatedCashTxt = setCashCountText();

include("pos_ordre_includes/divFuncs/drawer/drawerStatusFunc.php");
#takeAwaySetup();
#voucherSetup();
preDrawerCheck();
global $initial_price; #from debitor/pos_ordre_includes/showPosLines/productLines.php

ini_set('display_errors', '0');

// Projekt kan knytttes til menu, f.eks dag og aften så man kan trække en rapport på hvor man har sin indtjening. 
// Projektet knyttes til varen så det både kan være dag og aften på samme bon. 
if (isset($_GET['printXreport']) && $_GET['printXreport']) {

	udskriv_kasseopg($_GET['id'], $_GET['kasse'], "../temp/$db/Xreport" . $_GET['kasse'] . ".txt");
}
if (isset($_GET['udskriv_kasseopg']) && $_GET['udskriv_kasseopg']) {
	$id = if_isset($_GET['id'], 0);
	if ($tracelog) {
		fwrite($tracelog, __FILE__ . " " . __LINE_ . " Calls udskriv_kasseopg($id,$_GET[kasse]),$_GET[udskriv_kasseopg]) (udskriv_kasseopg)\n");
	}
	udskriv_kasseopg($id, $_GET['kasse'], $_GET['udskriv_kasseopg']);
}
if (isset($_GET['xRapport']) && $_GET['xRapport']) {
	$id = $_GET['id'];
	if ($tracelog) {
		fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls udskriv_kasseopg($id,$_GET[kasse],$_GET[udskriv_xrapport]) (udskriv_xrapport)\n");
	}
	udskriv_kasseopg($id, $_GET['kasse'], $_GET['udskriv_xrapport']);
}
$projekt = NULL;
$tid = date("H:i");
$qtxt = "select box9 from grupper where art='POSBUT' and (box7 < box8) and (box7<'$tid' and box8>'$tid')";
if ($afd)
	$qtxt .= " and (box12='$afd' or box12='') order by box12 desc limit 1";
$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
$projekt = $r['box9'];
if (!$projekt) {
	$qtxt = "select box9 from grupper where art='POSBUT' and (box7 > box8) and ((box7>'$tid' and box8>'$tid') or ";
	$qtxt.= "(box7<'$tid' and box8<'$tid'))";
	if ($afd) $qtxt.= " and (box12='$afd' or box12='') order by box12 desc limit 1";
	($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $projekt = $r['box9'] : $projekt = '';
}
if (isset($_GET['skift_bruger'])) {
	if ($_GET['skift_bruger'] == 1) {
		skift_bruger(null, null, 1, posUserSwitchReturn($_GET));
	} elseif ($_GET['skift_bruger'] == 2 && $_GET['brugernavn']) {
		skift_bruger($_GET['brugernavn'], null, 2);
	}
	exit;
}
if (isset($_POST['ny_bruger'])) {
	// SST-1128: the switch from the dialog is handled here, before the order and table are chosen from the user,
	// and the till then goes back to the order, table and menu the dialog was opened from
	$retur = posUserSwitchReturn($_POST, 'retur_');
	$nyBruger = ifset($_POST, 'ny_bruger', '');
	$kode = ifset($_POST, 'kode', '');
	if (is_string($nyBruger) && $nyBruger !== '') {
		skift_bruger($nyBruger, is_string($kode) ? $kode : '', 1, $retur);
	}
	print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}" . http_build_query($retur) . "\">\n";
	exit;
}
if (isset($_POST['bon']) && $_POST['bon']) {
	$id = find_bon($_POST['bon']);
}
if (isset($_GET['find_bon']) && $_GET['find_bon'] == 1) {
	find_bon(null);
	exit;
}
if ($bordvalg = if_isset($_POST['bordvalg'])) {
	$bordnr = NULL;
	if (isset($_POST['varenr_ny']) && $_POST['varenr_ny'] && is_numeric($_POST['varenr_ny']) && $_POST['varenr_ny'] >= 0) {
		$bordnr_ny = $_POST['varenr_ny'];
		$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		if ($r['box7'])
			$bord = explode(chr(9), $r['box7']); #20140508
		if (count($bord) >= $bordnr_ny) {
			$bordnr = $bordnr_ny - 1;
		}
	}
	$_POST['varenr_ny'] = NULL;
	$fokus = NULL;
	# Check if the old system is in use.
	$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	if ($r[0]) {
		$bord = explode(chr(9), str_replace("\n", "  ", $r[0]));
	} else {
		$bord = array();
	}
	if (count($bord) == 0) {
		if ($bordnr || $bordnr == '0') {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}bordnr=$bordnr\">\n";
		} else {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=../bordplaner/table_plan.php?id=$id\">\n";
		}
	} else {
		if ($bordnr || $bordnr == '0') {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}bordnr=$bordnr\">\n";
		} else {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=../bordplaner/bordplan.php?id=$id\">\n";
		}
	}
	exit;
}
$gem = if_isset($_POST['gem']);
$vouherNumber = if_isset($_POST['vouherNumber']);
if (isset($_GET['id']) && $_GET['id'])
	$id = $_GET['id'];
if (isset($_POST['kasse']) && $_POST['kasse']) {
	$kasse = $_POST['kasse']; #20150402
	setcookie('saldi_pos', $kasse, time() + 60 * 60 * 24 * 30, '/');
	if (isset($pfs) && $pfs)
		setcookie('saldi_pfs', $pfs, time() - 60, '/');
} elseif (!$kasse && isset($_COOKIE['saldi_pos']))
	$kasse = $_COOKIE['saldi_pos'];
$qtxt = "select box7 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'";
$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
if ($r['box7']) $bord = explode(chr(9), $r['box7']); #20140508
if (isset($_GET['bordnr']))
	$bordnr = $_GET['bordnr'];
if (isset($_POST['id']) && $_POST['id'])
	$id = $_POST['id'];
if (!$id && !$bordnr && $bordnr != '0') { #20150305
	for ($i = 0; $i < count($bord); $i++) {
		if (strstr(strtolower($bord[$i]), strtolower($brugernavn))) {
			$bordnr = $i;
			$konto_id = if_isset($_GET['konto_id']);
			setcookie("saldi_bordnr", $bordnr, time() + 60 * 60 * 24 * 30); #20150505-2
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}bordnr=$bordnr&konto_id=$konto_id\">\n"; #20150401
			exit;
			break 1;
		}
	}
}
if (!$bordnr && $bordnr != '0')
	$bordnr = $_COOKIE['saldi_bordnr']; #20150505-2
if (isset($_GET['flyt_til']) && $id) { #20140508
	$bordnr = $_GET['flyt_til'];
	$r = db_fetch_array(db_select("select momssats,felt_5 from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
	$momssats = $r['momssats'];
	$kasse = $r['felt_5']; #20210429
	$delflyt = if_isset($_GET['delflyt']);
	if ($delflyt) {
		if ($r = db_fetch_array(db_select("select id from ordrer where art='PO' and status < '3' and nr = '$bordnr'", __FILE__ . " linje " . __LINE__))) {
			$ny_id = $r['id'];
		} else {
			$ny_id = opret_posordre(NULL, $kasse);
		}
		$a = array();
		$a = explode("|", $delflyt);
		for ($x = 0; $x < count($a); $x++) {

			list($df_linje_id[$x], $df_vare_id[$x], $df[$x]) = explode(":", $a[$x]);
		}
		$a = NULL;
		$ny_vare_id = array();
		$x = 0;
		$qtxt = "select id,vare_id from ordrelinjer where ordre_id = '$ny_id'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if (!in_array($r['vare_id'], $ny_vare_id)) {
				$ny_linje_id[$x] = $r['id'];
				$ny_vare_id[$x] = $r['vare_id'];
				$x++;
			}
		}
		/*
					  $x=0;
					  $qtxt="select * from ordrelinjer where ordre_id = '$id'";
					  $q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
					  while($r=db_fetch_array($q)) {
						  $linje_id[$x]=$r['id'];
						  $vare_id[$x]=$r['vare_id'];
						  $varenr[$x]=$r['varenr'];
						  $antal[$x]=$r['antal'];
						  $pris[$x]=$r['pris'];
						  $rabat[$x]=$r['rabat'];
						  $x++;
					  }
				  */
		transaktion('begin');
		for ($x = 0; $x < count($df_vare_id); $x++) {
			if ($df[$x] && in_array($df_vare_id[$x], $ny_vare_id)) {
				for ($n = 0; $n < count($ny_vare_id); $n++) {
					if ($ny_vare_id[$n] == $df_vare_id[$x]) {
						$qtxt = "update ordrelinjer set antal=antal+$df[$x] where id='$ny_linje_id[$n]'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
				}
			} elseif ($df[$x]) {
				$qtxt = "select * from ordrelinjer where id=$df_linje_id[$x]";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				opret_ordrelinje($ny_id, $r['vare_id'], $r['varenr'], $df[$x], '', $r['pris'], $r['rabat'], 100, 'PO', '', '', '0', '', '', '', '0', '0', '', '', $r['lager'], __LINE__);
			}
		}
		for ($x = 0; $x < count($df_vare_id); $x++) {
			if ($df[$x]) {
				$qtxt = "select * from ordrelinjer where id=$df_linje_id[$x]";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r['antal'] == $df[$x])
					$qtxt = "delete from ordrelinjer where id='$df_linje_id[$x]'";
				else
					$qtxt = "update ordrelinjer set antal=antal-$df[$x] where id='$df_linje_id[$x]'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
		transaktion('commit');
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$ny_id\">\n";
	} else {
		$qtxt = "select id from ordrer where art='PO' and status < '3' and nr = '$bordnr'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			db_modify("update ordrelinjer set ordre_id='$r[id]' where ordre_id='$id'", __FILE__ . " linje " . __LINE__);
			db_modify("update ordrer set hvem='' where id='$id'", __FILE__ . " linje " . __LINE__);
			$id = $r['id'];
		} else {
			db_modify("update ordrer set nr='$bordnr',hvem='$brugernavn' where id='$id'", __FILE__ . " linje " . __LINE__);
		}
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">\n";
	}
} elseif (!$id && (count($bord) < 1 || (count($bord) >= 1 && ($bordnr >= '0' || isset($_GET['bordnr']))))) { #20210623
	if (isset($_GET['bordnr']))
		$bordnr = $_GET['bordnr'];
	if ($bordnr || $bordnr == '0') {
		setcookie("saldi_bordnr", $bordnr, time() + 60 * 60 * 24 * 30);
	}
	$qtxt = "SELECT table_name FROM information_schema.columns WHERE table_name='pos_events'";
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		include("../includes/betweenUpdates.php");
	}
	$qtxt = "select ev_type from pos_events order by ev_id desc limit 1";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if (isset($r['ev_type']) && $r['ev_type'] == '3002') {
		$qtxt = "insert into pos_events (ev_type,ev_time,cash_register_id,employee_id,order_id,file,line) ";
		$qtxt .= "values ";
		$qtxt .= "('13001','" . date('U') . "','$kasse','$bruger_id','0','" . __FILE__ . "','" . __LINE__ . "')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
	$qtxt = "select max(id) as id from ordrer where art='PO' and status < '3'";
	$qtxt.= " and (hvem = '$brugernavn' or ordredate < '" . date("Y-m-d") . "')";

	# Check if the old system is in use.
	$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	if ($r[0]) {
		if (count($bord) >= 1 && $bordnr || $bordnr == '0')
			$qtxt .= " and nr = '$bordnr' ";
	} else {
		if ($r = db_fetch_array(db_select("select id from table_plan", __FILE__ . " linje " . __LINE__))) {
			if (count($r) >= 0 && $bordnr || $bordnr == '0') {
				$qtxt .= " and nr = '$bordnr' ";
			}
		}
	}
	if ($kasse) $qtxt .= " and felt_5 = '$kasse' "; #20210826
	($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $id = $r['id'] : $id = 0;
	if ($id && !count($bord)) {
		$qtxt = "select ordredate from ordrer where id='$id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (strtotime($r['ordredate']) < date('U') - 60 * 60 * 48) {
			$qtxt = "update ordrer set konto_id='0',  kontonr='0',firmanavn='',addr1='',addr2='',postnr='',";
			$qtxt .= "bynavn='',land='',betalingsdage='0',betalingsbet='Kontant',cvrnr='',ean='',institution='',";
			$qtxt .= "email='',kontakt='',art='PO',valuta='$baseCurrency',valutakurs='100',kundeordnr='',";
			$qtxt .= "ordredate='" . date("Y-m-d") . "',hvem='',ref='',nr=NULL where id = '$id'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			db_modify("delete from ordrelinjer where ordre_id='$id'", __FILE__ . " linje " . __LINE__);
		}
		#	} elseif ($id) {
#		$qtxt="update ordrer set nr='$bordnr' where id = '$id'";
#		db_modify ($qtxt,__FILE__ . " linje " . __LINE__);
	}
}
/*
if (isset($_POST['kasse']) && $_POST['kasse']) {
	$kasse=$_POST['kasse']; #20150402
	setcookie("saldi_pos",$kasse,time()+60*60*24*30);
	setcookie($_COOKIE['saldi_pfs'],$pfs,time()-60);
	setcookie($_COOKIE['saldi_pfs'],$pfs,time()-60,'/');
}
if (isset($_POST['id']) && $_POST['id']) $id=$_POST['id'];
if (!$id && !$bordnr && $bordnr != '0') { #20150305
	if (isset($_POST['ny_bruger']) && $_POST['ny_bruger']) skift_bruger($_POST['ny_bruger'],$_POST['kode'],1); #20150402
	for ($i=0;$i<count($bord);$i++) {
		if (strstr(strtolower($bord[$i]),strtolower($brugernavn))) {
			$bordnr=$i;
			$konto_id=if_isset($_GET['konto_id']);
			setcookie("saldi_bordnr",$bordnr,time()+60*60*24*30); #20150505-2
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?bordnr=$bordnr&konto_id=$konto_id\">\n"; #20150401
			exit;
			break 1;
		}
	}
} if (!$bordnr && $bordnr != '0') $bordnr=$_COOKIE['saldi_bordnr']; #20150505-2
*/
if (!$id && !$bordnr && $bordnr != '0' && count($bord)) { #20141210 + #20150305
	if (!$kasse) $kasse = if_isset($_POST['kasse']);
	if (!$kasse) $kasse = find_kasse(0);
	$qtxt = "select id,nr,felt_5 from ordrer where art='PO' and status < '3' and hvem= '$brugernavn' and ordredate >= '2014-12-10'";
	$qtxt.= " and (felt_5='$kasse' or felt_5='' or felt_5 is NULL)";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$id = $r['id'];
	$bordnr = $r['nr']; #20140822
	if ($id && !$r['felt_5'])
		db_modify("update ordrer set felt_5='$kasse' where id='$id'", __FILE__ . " linje " . __LINE__);
}
if (strlen($bordnr) == 0 && count($bord) && $id) { #20150323
// This means tables is enables but this order does not have a table assigned why it is assignet to the first free table.
	$qtxt = "select nr from ordrer where id = '$id'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r['nr'] || $r['nr'] == '0')
		$bordnr = $r['nr'];
	else {
		$x = 0;
		$qtxt = "select id,nr,hvem from ordrer where art = 'PO' and status < 3 order by nr";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		$optaget = array();
		while ($r = db_fetch_array($q)) {
			if ($r['hvem'] && is_numeric($r['nr'])) {
				$optaget[$x] = $r['nr'];
				$x++;
			}
		}
		$bordnr = 0;
		while (in_array($bordnr, $optaget))
			$bordnr++;
		if ($id) {
			db_modify("update ordrer set nr='$bordnr' where id='$id'", __FILE__ . " linje " . __LINE__);
			#	print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?id=$id&bordnr=$bordnr\">\n";
			#	exit;
		}
	}
}

$l = 0;
$q = db_select("select * from grupper where art='LG'", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$lagernr[$l] = $r['kodenr'];
	$lagernavn[$l] = $r['beskrivelse'];
	$l++;
}
$lagerantal = $l;
if (!$id || $id == 0) {
	$id = 0;
	include("pos_ordre_includes/showPosLines/productLines.php");
}

$r = db_fetch_array(db_select("select box2 from grupper where art='OreDif'", __FILE__ . " linje " . __LINE__));
$difkto = if_isset($r['box2'], NULL);
$returside = $posReturnTarget;
if (!$returside) {
	if ($posIsPopup) {
		$returside = "../includes/luk.php";
	} else {
		$returside = "../index/menu.php";
	}
}
$qtxt = "select box3 from grupper where art = 'POS' and kodenr = '3' and fiscal_year = '$regnaar'";
($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $kundedisplay = $r['box3'] : $kundedisplay = NULL;

print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>\n";
$luk = (if_isset($_GET['luk']));
if ($luk) {
	if ($kundedisplay)
		kundedisplay('****   Lukket   ****', '', 1);
	print "<meta http-equiv=\"refresh\" content=\"0;URL=$returside\">\n";
}
$kasse = if_isset($_GET['kasse']);
$menu_id = if_isset($_GET['menu_id']);
if (isset($_POST['sidemenu'])) $sidemenu = if_isset($_POST['sidemenu']);
else $sidemenu = if_isset($_GET['sidemenu']);
$bundmenu = if_isset($_GET['bundmenu']);
$kassebeholdning = if_isset($_GET['kassebeholdning']);
if ($kasse && $kassebeholdning && !isset($_POST['zRapport'])) {
	$calc = findtekst('2390|Beregn',$sprog_id);
	if (isset($_POST['calculate']) || (isset($_POST['optael']) && $_POST['optael'] == findtekst('555|Godkend',$sprog_id))) {
		$cookievalue = (int)$_POST['ore_10'] . chr(9) . (int)$_POST['ore_20'] . chr(9) . (int)$_POST['ore_50'] . chr(9) . (int)$_POST['kr_1'] .
		chr(9) . (int)$_POST['kr_2'] . chr(9) . (int)$_POST['kr_5'] . chr(9) . (int)$_POST['kr_10'] . chr(9) . (int)$_POST['kr_20'] .
		chr(9) . (int)$_POST['kr_50'] . chr(9) . (int)$_POST['kr_100'] . chr(9) . (int)$_POST['kr_200'] . chr(9) . (int)$_POST['kr_500'] .
		chr(9) . $_POST['kr_1000'] . chr(9) . usdecimal($_POST['kr_andet'], 2) . chr(9) . if_isset($_POST['rappen_5'], 0) .
		chr(9) . if_isset($_POST['rappen_10'], 0) . chr(9) . if_isset($_POST['rappen_20'], 0);
		$optval = if_isset($_POST['optval'], array());
		$reportNumber = if_isset($_POST['reportNumber']);
		if (count($optval)) {
			for ($x = 0; $x < count($optval); $x++) {
				$optval[$x] = usdecimal($optval[$x]);
				$cookievalue .= chr(9) . $optval[$x];
			}
		}
		setcookie("saldi_kasseoptael", $cookievalue, time() + 600);
		$optalt = (int) $_POST['ore_10'] * 0.1 +
			(int) $_POST['ore_20'] * 0.2 +
			(int) $_POST['ore_50'] * 0.5 +
			(int) $_POST['kr_1'] +
			(int) $_POST['kr_2'] * 2 +
			(int) $_POST['kr_5'] * 5 +
			(int) $_POST['kr_10'] * 10 +
			(int) $_POST['kr_20'] * 20 +
			(int) $_POST['kr_50'] * 50 +
			(int) $_POST['kr_100'] * 100 +
			(int) $_POST['kr_200'] * 200 +
			(int) $_POST['kr_500'] * 500 +
			(int) $_POST['kr_1000'] * 1000 +
			(float) usdecimal($_POST['kr_andet'], 2);
			(int) $_POST['rappen_5'] * 0.05 +
			(int) $_POST['rappen_10'] * 0.1 +
			(int) $_POST['rappen_20'] * 0.2;
		(isset($_POST['optael']) && $_POST['optael'] == findtekst('555|Godkend',$sprog_id)) ? $godkendt = 1 : $godkendt = 0;
		if ($godkendt && round($optalt - $_POST['optalt'], 2) != 0) { #20180822 + 20220222 
			$godkendt = 0;
			$alert = findtekst(1862, $sprog_id); #20210820
			alert("$alert");
		}
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls kassebeholdning($kasse,$optalt,$godkendt,$cookievalue)\n");
		include_once("pos_ordre_includes/boxCountMethods/cashBalance.php");
		cashBalance($kasse, $optalt, $godkendt, $cookievalue);
	} elseif (!isset($_POST['optael']) && !isset($_POST['calculate']) && !isset($_POST['cancel'])) {
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls kassebeholdning($kasse,0,0,'')\n");
		include_once("pos_ordre_includes/boxCountMethods/cashBalance.php");
		cashBalance($kasse, 0, 0, '');
	}
}
if (!$kasse || $kasse == "?")
	$kasse = find_kasse($kasse);
elseif ($kasse == "opdat") {
	$kasse = $_POST['kasse'];
	setcookie("saldi_pos", $kasse, time() + 60 * 60 * 24 * 30);
}
if (!isset($_COOKIE['saldi_pfs']) || !$_COOKIE['saldi_pfs'] || !$id) {
	if (!$id)
		$old_pfs = $_COOKIE['saldi_pfs'];
	$qtxt = "select box2 from grupper where art = 'POS' and kodenr = '3' and fiscal_year = '$regnaar'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$tmparray = explode(chr(9), $r['box2']);
	if ($tmparray[$kasse - 1])
		$pfs = $tmparray[$kasse - 1];
	setcookie('saldi_pfs', $pfs, time() - 60);
	setcookie('saldi_pfs', $pfs, time() + 60 * 60 * 24 * 365, '/');
	if ($pfs && $pfs != $old_pfs) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">\n"; # 20140424b
	}
}
$ifs = $pfs * 1.3;

if ($kasse = trim($kasse)) {
	$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr='1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$kasseantal = (int) $r['box1'];
	$a = explode(chr(9), $r['box3']);
	$b = $kasse - 1;
	$afd = (int) $a[$b];
	if ($r = db_fetch_array(db_select("select * from grupper where art = 'AFD' and kodenr='$afd'", __FILE__ . " linje " . __LINE__))) {
		$afd_navn = $r['beskrivelse'];
		$afd_lager = $r['box1'];
	}
}
$initId = $id;
$godkendt = if_isset($_GET['godkendt']); # 20131205
if ($godkendt == 'OK') { # 20131205
	$id = if_isset($_GET['id']);

	$betaling = if_isset($_GET['betaling']);
	if (!$betaling && isset($_GET['cardscheme']))
		$betaling = if_isset($_GET['cardscheme']);

	if (!$betaling && isset($_GET['amount']))
		$betaling = if_isset($_GET['amount']);
	$betaling2 = if_isset($_GET['betaling2']);

	$modtaget = if_isset($_GET['modtaget']);
	if (!$modtaget && isset($_GET['amount']))
		$modtaget = if_isset($_GET['amount']);
	$modtaget2 = if_isset($_GET['modtaget2']);

	$indbetaling = if_isset($_GET['indbetaling']);

	$kortnavn = if_isset($_GET['kortnavn']);
	if (!$kortnavn && isset($_GET['cardscheme']))
		$kortnavn = if_isset($_GET['cardscheme']);

	$delbetaling = if_isset($_GET['delbetaling']);
	
	$gf = fopen("../temp/$db/godkendt.txt", "a"); # 20180816

	fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s"));
	fwrite($gf, "betaling:$betaling,betaling2:$betaling2,modtaget:$modtaget,modtaget2:$modtaget2,");
	fwrite($gf, "indbetaling:$indbetaling,kortnavn:$kortnavn,delbetaling:$delbetaling\n");
	fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s") . " " . $_SERVER['HTTP_REFERER'] . "\n");

	if ($delbetaling) {
		fwrite($gf, "delbetal($id,$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling,$godkendt,$kortnavn,$receipt_id, __line__)\n");
		fclose($gf);
		include_once("pos_ordre_includes/paymentFunc/partPayment.php");
		delbetal($id, $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling, $godkendt, $kortnavn, $receipt_id, __LINE__);
	} else {
		fwrite($gf, "afslut($id,$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling,$godkendt,$kortnavn,$receipt_id, __line__)\n");
		fclose($gf);
		$svar = afslut($id, $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling, $godkendt, $kortnavn, $receipt_id, __LINE__); #20140129 Tilføjet $kortnavn
		if ($svar) {
			print "<script>alert(" . jsString(array($svar)) . ");</script>\n";
		}
	}

	#} elseif ($godkendt) {
#	setcookie("saldi_bet",$cookietxt,time()-3600);
#} elseif(!$godkendt && isset($_COOKIE['saldi_bet']) && $tmp=$_COOKIE['saldi_bet']){#
	#print "<meta http-equiv=\"refresh\" content=\"0;URL=$tmp\">\n";
} elseif ($godkendt == 'afvist' || $godkendt == 'afbrudt' || $godkendt == 'Afstemning er ikke foretaget' || $godkendt == 'Terminal ikke startet' || strpos($godkendt, 'afbrudt')) {
	$id = if_isset($_GET['id']);
	$qtxt = "delete from pos_betalinger where ordre_id = '$id' and betalingstype='!'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$gf = fopen("../temp/$db/godkendt.txt", "a"); # 20180816
	fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s") . " " . $_SERVER['HTTP_REFERER'] . "\n");
	fwrite($gf, $godkendt . "\n" . $qtxt . "\n");
	fclose($gf);
}

$bon = trim(strtoupper(if_isset($_POST['bon'])));
$tilbage = if_isset($_POST['tilbage']);
if ($tilbage && $kundedisplay)
	kundedisplay('', '', '1');
if (isset($_GET['id']) && $_GET['id'] && !isset($_POST['bordvalg']) && $_POST['bordvalg']) { #20140822
	$id = $_GET['id'];
	if ($r = db_fetch_array(db_select("select nr from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__)))
		$bordnr = $r['nr'];
}
(isset($_GET['vare_id'])) ? $vare_id = $_GET['vare_id'] : $vare_id = 0; #20210320    
(isset($_GET['lager'])) ? $lager_ny = $_GET['lager'] : $lager_ny = 0; #20210320
(isset($_GET['vare_id_ny'])) ? $vare_id_ny = $_GET['vare_id_ny'] : $vare_id_ny = 0; #20210320
$folger = (int) if_isset($_GET['folger']);
if (isset($_GET['antal_ny']) && $_GET['antal_ny'])
	$antal_ny = $_GET['antal_ny']; #20210320
$giftcardAntal = (int) if_isset($_GET['giftcardAntal']);
$giftcardPris = (float) if_isset($_GET['giftcardPris']);
$totalrabat = if_isset($_POST['totalrabat']);
if ($totalrabat && $id) {
	$discountTxt = $t = str_replace('%', '', $totalrabat);
	$totalrabat = NULL;
	for ($x = strlen($t); $x >= strlen($t) - 2; $x--) {
		if (is_numeric(substr($t, $x, 1)))
			$totalrabat = substr($t, $x, 1) . $totalrabat;
	}
	if ($totalrabat) {
		$qtxt = "select id,beskrivelse,rabat from ordrelinjer where ordre_id = '$id' and vare_id >= 0";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['rabat']) {
				$newDiscount = $totalrabat + $r['rabat'] - ($r['rabat'] * $totalrabat / 100);
				$newDiscountTxt = $r['beskrivelse'] . "+$discountTxt";
			} else {
				$newDicsount = $totalrabat;
				$newDiscountTxt = $discountTxt;
			}
			$qtxt = " update ordrelinjer set rabat = '$newDiscount' where id='$r[id]'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}
}
if ($vare_id_ny && !$vare_id) {
	if ($folger) {
		$qtxt = "select max(id) as linje_id from ordrelinjer where ordre_id='$id' and vare_id='$folger'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$tmp = (int) $r['linje_id'];
		$r = db_fetch_array(db_select("select tilfravalg from ordrelinjer where id='$tmp'", __FILE__ . " linje " . __LINE__));
		($r['tilfravalg']) ? $tmp2 = $r['tilfravalg'] . chr(9) . $vare_id_ny : $tmp2 = $vare_id_ny;
		db_modify("update ordrelinjer set tilfravalg='$tmp2' where id='$tmp'", __FILE__ . " linje " . __LINE__);
		$vare_id_ny = NULL;
	}
	$vare_id = $vare_id_ny;
} elseif (($vare_id_ny && $vare_id) || (!$id && isset($_POST['afslut']) && $_POST['afslut'])) { #20161014-4
	if (!$id || $id == 0)
		$id = opret_posordre(NULL, $kasse);
	if (!isset($momssats)) { #20140526
		$r = db_fetch_array(db_select("select momssats from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
		$momssats = $r['momssats'];
	}
	$qtxt = "select varenr,beskrivelse,salgspris,samlevare from varer where id = '$vare_id'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r['samlevare']) {
		opret_saet($id, $vare_id, $pris_ny, $momssats, $antal_ny, $incl_moms, $lager_ny);
		#	} elseif (isset($giftcardPris) && isset($giftcardAntal)) {  #2020114
#		$sum=opret_ordrelinje($id,$vare_id,$r['varenr'],$giftcardAntal,'',$giftcardPris,0,100,'PO','','','0','on','','','','','','0',$lager_ny,__LINE__);
	} else {
		if (file_exists("../temp/$db/pos$id.txt")) {
			list($barcodeNew,$b,$pris_ny) = explode('|',file_get_contents("../temp/$db/pos$id.txt"));
			unlink ("../temp/$db/pos$id.txt");
		} else $b = NULL;
		$sum = opret_ordrelinje($id, $vare_id, $r['varenr'], 1, $b, $pris_ny, 0, 100, 'PO', '', '', '0', 'on', '', '', '', '', '', '0', $lager_ny, __LINE__); #20140426
		if ($folger && $vare_id_ny) {
			$qtxt = "select max(id) as linje_id from ordrelinjer where ordre_id='$id' and vare_id='$vare_id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if (isset($_GET['tilfravalgNy']) && $_GET['tilfravalgNy'])
				$tilfravalgNy = str_replace('|', chr(9), $_GET['tilfravalgNy']);
			($tilfravalgNy) ? $tilfravalgNy .= chr(9) . $vare_id_ny : $tilfravalgNy = $vare_id_ny;
			$qtxt = "update ordrelinjer set tilfravalg='$tilfravalgNy'";
			if ($antal_ny)
				$qtxt .= ", antal='$antal_ny'"; #20210320
			$qtxt .= " where id='$r[linje_id]'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			$vare_id_ny = NULL;
			$folger = $vare_id;
		}
	}
	if ($id && !$vare_id_ny && !$folger && $initId == '0') { #20200112
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">";
		exit;
	}
	$vare_id = $vare_id_ny;
}
$funktion = if_isset($_GET['funktion']);
if (in_array($funktion, ['vareopslag'], true)) {
	$sort = (int) if_isset($_GET['sort']);
	$funktion('PO', $sort, $fokus, $id, "", "", "");
}
$spec_func = if_isset($_GET['spec_func']);
if ($spec_func) {
	$kode = if_isset($_POST['kode']);
	include("../includes/spec_func.php");
	$svar = $spec_func('xx', $id, $kode);
	if (!is_numeric($svar)) {
		print "<BODY onLoad=\"javascript:alert('$svar')\">\n";
	} else
		$konto_id = $svar;
}
#20140508 ->
/*
if (!$_POST['bordvalg'] && isset($_GET['bordnr']) && $_GET['bordnr']) $bordnr=$_GET['bordnr']*1;
if (isset($_POST['bordnr']) && $_GET['bordnr']) $bordnr=$_POST['bordnr']*1;
if (isset($_POST['pre_bordnr'])) $pre_bordnr=$_POST['pre_bordnr'];
if (($pre_bordnr || $pre_bordnr=='0') && ($bordnr || $bordnr=='0') && $pre_bordnr != $bordnr && !$bordnr_ny) {
	$r=db_fetch_array(db_select("select max(id) as id from ordrer where nr='$bordnr'",__FILE__ . " linje " . __LINE__));
	$id=$r['id']*1;
}
*/
if (isset($_POST['flyt_bord'])) {
	# Check if the old system is in use.
	$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	if ($r[0]) {
		$bord = explode(chr(9), str_replace("\n", "  ", $r[0]));
	} else {
		$bord = array();
	}
	if (count($bord) == 0) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../bordplaner/table_plan.php?id=$id&flyt=$bordnr\">\n";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../bordplaner/bordplan.php?id=$id&flyt=$bordnr\">\n";
	}

}
$df = if_isset($_POST['delflyt']);
$delflyt = NULL;
if ($df) {
	$flyt = 0;
	for ($x = 1; $x <= count($df); $x++) {
		list($a, $b, $c) = explode(':', $df[$x]);
		if ($c)
			$flyt = 1;
		if ($x == 1)
			$delflyt = $df[$x];
		else
			$delflyt .= "|" . $df[$x];
	}
}
if ($delflyt && $flyt) {
	# Check if the old system is in use.
	$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	if ($r[0]) {
		$bord = explode(chr(9), str_replace("\n", "  ", $r[0]));
	} else {
		$bord = array();
	}

	if (count($bord) == 0) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../bordplaner/table_plan.php?id=$id&flyt=$bordnr&delflyt=$delflyt\">\n";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../bordplaner/bordplan.php?id=$id&flyt=$bordnr&delflyt=$delflyt\">\n";
	}
}
if (!$id && $kasse && !isset($_GET['bordnr'])) {
	$qtxt = "select box13 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r['box13']) {
		$tmparray = explode(chr(9), $r['box13']);
		$bordnr = $tmparray[$kasse - 1];
	}
}
#$del_bord=if_isset($_POST['del_bord']);
# <- 20140508
$kontonr = if_isset($_POST['kontonr']);
if (!$kontonr)
	$kontonr = '0';
if (!$konto_id)
	$konto_id = if_isset($_GET['konto_id']);
$opslag_art = (if_isset($_GET, '', 'o_art') == 'KO') ? 'KO' : 'PO'; # validated lookup mode from account lookup row click
if ($konto_id || $kontonr) {
	$konto_id = (int)$konto_id;
	$id = opdater_konto($konto_id, $kontonr, $id, $opslag_art);
	$r = db_fetch_array(db_select("select momssats,sum,betalt,betalingsbet from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	$betalingsbet = $r['betalingsbet'];
	$momssats = (float) $r['momssats'];
	if ($betalingsbet != 'Kontant')
		$modtaget = (float) $r['betalt'];
	$sum = (float) $r['sum'];
	$betaling = 'ukendt';
	#	if ($modtaget <= $sum) $id=afslut($id,'konto',$modtaget);
#	else $betaling='ukendt';
}
if (if_isset($_POST['koekken'])) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=koekkenprint.php?id=$id&bordnr=$bordnr&bordnavn=$bordnavn\">\n";
} elseif (if_isset($_POST['send_koekken'])) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=koekkenprint.php?id=$id&bordnr=$bordnr&bordnavn=$bordnavn&send_nu=1\">\n";
} elseif (if_isset($_POST['kor_bord'])) {
	print "<meta http-equiv=\"refresh\" content=\"0;URL=koekkenprint.php?id=$id&bordnr=$bordnr&bordnavn=$bordnavn&kor_bord=1\">\n";
}
if (if_isset($_POST['saet'])) {
	gendan_saet($id);
	print "<meta http-equiv=\"refresh\" content=\"0;URL=saetpris.php?id=$id\">\n";
}
$r = db_fetch_array(db_select("select box6,box12 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
$div_kort_kto = $r['box6'];
$vis_saet = trim($r['box12']);
if ($vare_id) {
	$r = db_fetch_array(db_select("select varenr from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
	$varenr_ny = $r['varenr'];
} elseif (sizeof($_POST) > 1 || (isset($_GET['fokus']) && $_GET['fokus'] == 'kontonr')) {
	$ny_bruger = if_isset($_POST['ny_bruger']);
	$kode = if_isset($_POST['kode']);
	if (isset($_SESSION['creditType'])) {
		countCorrection($id, $kasse);
	}
	$indbetal = if_isset($_POST['indbetal']);
	if ($indbetal || $afslut) {
		$qtxt = "select kodenr from grupper where art = 'POSBUT' and box6='A'";
		if ($afd)
			$qtxt .= " and (box12='$afd' or box12='') order by box12 desc limit 1";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
			$sidemenu = $r['kodenr'];
	} else $indbetaling = if_isset($_POST['indbetaling']);
	$sum = if_isset($_POST['sum']);
	$afrundet = if_isset($_POST['afrundet']);
	$betaling = if_isset($_POST['betaling']);
	if (substr($betaling, 0, 9) == "Betalings" && !strpos($betaling, 'på beløb'))
		$betaling = 'Betalingskort'; #20170914
	elseif (substr($betaling, 0, 8) == "Bet.kort")
		$betaling = 'Betalingskort på beløb';
	$betaling2 = if_isset($_POST['betaling2']);
	$kontonr = if_isset($_POST['kontonr']);
	$modtaget = if_isset($_POST['modtaget']);
	$betvaluta = if_isset($_POST['betvaluta']);
	$betvalkurs = if_isset($_POST['betvalkurs']);
	$rest = if_isset($_POST['rest']); #20161010
#	$modtaget2=if_isset($_POST['modtaget2']);
	$kundeordnr = if_isset($_POST['kundeordnr']);
	$fokus = if_isset($_POST['fokus']);
	$varenr_ny = db_escape_string(trim(if_isset($_POST['varenr_ny'])));
	$lager_ny = if_isset($_POST['lager_ny']);
	$tilfravalgNy = if_isset($_POST['tilfravalgNy']);
	if (count($lagernr)) {
		if ($lager_ny && !is_numeric($lager_ny)) {
			for ($l = 0; $l < count($lagernr); $l++) {
				if (strtolower($lager_ny) == strtolower($lagernavn[$l]))
					$lager_ny = $lagernr[$l];
			}
		}
		if ($lager_ny && !is_numeric($lager_ny)) {
			print tekstboks("Lager >$lager_ny< ikke fundet");
			$lager_ny = $afd_lager;
		}
		if (!$lager_ny)
			$lager_ny = $afd_lager;
		$lager_ny = (int) $lager_ny;
	}
	if ($varenr_ny == 't') {
		$varenr_ny = NULL;
		$sidemenu = NULL;
	} else
		$afslut = if_isset($_POST['afslut']);

	$leveret = if_isset($_POST['leveret']);
	if (isset($_POST['antal_ny']))
		$antal_ny = strtolower(trim($_POST['antal_ny']));
	#checkVoucherBuy($antal_ny);
	if (if_isset($_POST['antal'], NULL)) { #20140623
		if (!$antal_ny && $antal_ny != '0')
			$antal_ny = $_POST['antal'];
		elseif ($antal_ny == 't' || $antal_ny == 'p' || $antal_ny == 'r' || $antal_ny == 'a')
			$antal_ny = $_POST['antal'] . $antal_ny;
		if ($varenr_ny != 'v')
			$fokus = 'antal_ny';
	}
	$pris_ny = if_isset($_POST['pris_ny']);
	if (!$pris_ny && if_isset($_POST['pris_old'])) {
		$pris_ny = $_POST['pris_old'];
	}
	if (if_isset($_POST['pris']) || $pris_ny) { #20140814 -> 20161013 tilføjet $pris_ny ellers fungerer den ikke med 0 pris?
		if (isset($_POST['pris_old']))
			countPriceCorrectionSetup($pris_ny, $_POST['pris_old']);
		if (!$pris_ny && $pris_ny != '0')
			$pris_ny = $_POST['pris'];
		elseif ($pris_ny == 'p' || $pris_ny == 'r' || $pris_ny == 'a') {
			$antal_ny .= $pris_ny;
			$pris_ny = $_POST['pris'];
		} elseif (substr($pris_ny, -1) == 'p' || substr($pris_ny, -1) == 'r' || substr($pris_ny, -1) == 'a') {
			$antal_ny .= substr($pris_ny, -1);
			$pris_ny = substr($pris_ny, 0, strlen($pris_ny) - 1);
		}
		if ($varenr_ny != 'v')
			$fokus = 'antal_ny';
	}
	$beskrivelse_ny = db_escape_string(trim(if_isset($_POST['beskrivelse_ny'])));
	$beskrivelse_old = db_escape_string(trim(if_isset($_POST['beskrivelse_old']))); #20210812
	$barcodeNew = db_escape_string(trim(if_isset($_POST['barcodeNew'])));
	$momssats = (if_isset($_POST['momssats']));
	$rabat_ny = if_isset($_POST['rabat_ny']);
	if (!$rabat_ny && $rabat_ny != '0' && if_isset($_POST['rabat_old']))
		$rabat_ny = $_POST['rabat_old'];
	if (strpos($betaling, 'på beløb') && strlen($varenr_ny) > 1) { #20201029
		$priceNew = (float) usdecimal($pris_ny);
		if ($varenr_ny && !$priceNew) {
			$betaling = NULL;
		}
	}
	if (strpos($betaling, 'på beløb')) {
		if (!$id || $id == 0)
			$id = opret_posordre(NULL, $kasse);
		$antal_ny = 1;
		if ($id && $varenr_ny && strlen($varenr_ny) > 1) {
			$qtxt = "select id,salgspris,beskrivelse,samlevare from varer where varenr = '$varenr_ny' or stregkode='$varenr_ny'";
			if (strlen($varenr_ny) == 12 && is_numeric($varenr_ny))
				$qtxt .= " or stregkode='0$varenr_ny'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($r['samlevare']) {
				opret_saet($id, $r['id'], usdecimal($pris_ny, 2), $momssats, $antal_ny, 'on', $lager_ny); #20261023
			} else
				$linje_id = opret_ordrelinje($id, $r['id'], $varenr_ny, 1, '', usdecimal($pris_ny, 2), 0, 100, 'PO', '', '', '0', 'on', '', '', '', '', '', '0', $lager_ny, __LINE__); #20140226
			if ($linje_id && $tilfravalgNy) {
				db_modify("update ordrelinjer set tilfravalg = '$tilfravalgNy' where id = '$linje_id'", __FILE__ . " linje " . __LINE__);
			}
		}
		$varenr_ny = NULL;
		if ($kundedisplay) {
			kundedisplay($r['beskrivelse'], $r['pris_ny'] * $r['antal'], 0);
			#			kundedisplay('Subtotal',$sum,0);
		}
	}
	if (strtolower($antal_ny) == 'a') {
		$antal_ny = 1;
		$afslut = NULL;
	}
	$sum = (float)$sum;
	if ($kundeordnr && $id)
		db_modify("update ordrer set kundeordnr = '$kundeordnr' where id='$id'", __FILE__ . " linje " . __LINE__);

	if (strstr($pris_ny, ",")) { #Skaerer orebelob ned til 2 cifre.
		list($kr, $ore) = explode(",", $pris_ny);
		$ore = substr($ore, 0, 2);
		$pris_ny = $kr . "," . $ore;
	}
	if (isset($_POST['ny']) && $_POST['ny'] == "Ny kunde") {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}\">\n";
		exit;
		#		$id=0;
#		$kontonr=0;
#		$menu_id=NULL;
#		$bon=NULL;
	}
	$xReport = (isset($_POST['xRapport']) && $_POST['xRapport'] == "X-Rapport") ? True : False;
	$zReport = (isset($_POST['zRapport']) && $_POST['zRapport'] == "Z-Rapport") ? True : False;
	if (!$id && !$varenr_ny && $kundedisplay)
		kundedisplay('**** Velkommen ****', '', '1');
	if ((isset($_POST['kopi']) && $_POST['kopi'] == "Kopier") || (isset($_POST['proforma']) && $_POST['proforma']) || (isset($_POST['udskriv']) && $_POST['udskriv']) || $xReport || $zReport) {
		$momssats = (float) $momssats;
		if ($id && (!$xReport && !$zReport)) {
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls: pos_txt_print($id,$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling)\n");
			$delayLoad = pos_txt_print($id, $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling);
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " delayLoad = $delayLoad\n");
		} elseif (isset($_POST['kopier']) && $_POST['kopier'] == "Kopier" && $linjeantal > 0) {
			$tmp = $kasse;
			if (!$tmp)
				$tmp = 1;
			$qtxt = "select max(id) as id from ordrer where art = 'PO' and status >= '3' and felt_5 = '$tmp'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls: pos_txt_print($id,$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling)\n");
			$delayLoad = pos_txt_print($r['id'], $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling);
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " delayLoad = $delayLoad\n");
		} elseif ($xReport || $zReport) {
			$reportVar = setReportType($xReport, $zReport);
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls: pos_txt_print($id,$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling,$reportVar)\n");
			pos_txt_print($id, $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling, $reportVar);
		} elseif (getCountry() == "Norway") {
			printWarningMessage("proforma");
		} elseif (!$id || $id = '0') {
			$tmp = $kasse;
			if (!$tmp)
				$tmp = 1;
			$qtxt = "select max(id) as id from ordrer where art = 'PO' and status >= '3' and felt_5 = '$tmp'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls: pos_txt_print($id,$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling)\n");
			$delayLoad = pos_txt_print($r['id'], $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling);
		}
	} elseif (isset($_POST['udskriv_sidste']) && $_POST['udskriv_sidste']) {
		$momssats = (float) $momssats;
		$tmp = $kasse;
		if (!$tmp)
			$tmp = 1;
		$qtxt = "select id from ordrer where art = 'PO' and fakturadate = '" . date('Y-m-d') . "' and status >= '3' and felt_5 = '$tmp' ";
		$qtxt .= "order by tidspkt desc limit 1"; #20210903
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls: pos_txt_print($r[id],$betaling,$betaling2,$modtaget,$modtaget2,$indbetaling)\n");
		$delayLoad = pos_txt_print($r['id'], $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling);
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " delayLoad = $delayLoad\n");
	}
	if (isset($_POST['skuffe'])) { #LN 20190218 Remove check of what the skuffe index equals, because we now have different languages
		aabn_skuffe($id, $kasse);
	}
	if (isset($_POST['krediter'])) {
		list($ny_id, $samlet_pris) = explode(";", krediter_pos($id)); #20170622-1
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$ny_id&samlet_pris=$samlet_pris\">\n"; #20170622-1
		$_SESSION['creditType'] = 'krediter';		# LN 20190206
	} elseif (isset($_POST['return'])) {		# LN 20190206
		list($ny_id, $samlet_pris) = explode(";", krediter_pos($id)); #20170622-1		
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$ny_id&samlet_pris=$samlet_pris\">\n"; #20170622-1
		$_SESSION['creditType'] = 'return';
	} elseif (isset($_POST['Udskriv'])) {
		$_SESSION['creditType'] = 'printReceipt';
	}
	if ($fokus == "antal_ny" && $antal_ny != '0' && !$pris_ny && substr($antal_ny, -1) != 't')
		$antal_ny .= "p";
	if ($fokus == "pris_ny" && $pris_ny != 'f' && substr($pris_ny, -1) != 'r')
		$fokus = "antal_ny"; #20130310 tilføjet: "&& substr($pris_ny,-1)!='r'" samt 2 næste linjer
	if ($fokus == "pris_ny" && $pris_ny != 'f' && substr($pris_ny, -1) == 'r') {
		$pris_ny = str_replace("r", "", $pris_ny);
		$fokus = 'rabat_ny';
	} elseif ($fokus == "rabat_ny" && $pris_ny != 'f')
		$fokus = "antal_ny";
	if ($fokus == "antal_ny" && (substr($antal_ny, -1) == 'p' || substr($antal_ny, -1) == 'r') || substr($antal_ny, -1) == 't') {
		if (substr($antal_ny, -1) == 'p')
			$fokus = 'pris_ny';
		elseif (substr($antal_ny, -1) == 't')
			$fokus = 'beskrivelse_ny'; #20210810 
		else
			$fokus = 'rabat_ny';
		if (strlen($antal_ny) > 1)
			$antal_ny = substr($antal_ny, 0, strlen($antal_ny) - 1);
		else
			$antal_ny = 1;
	} elseif ($fokus == "varenr_ny" && ($varenr_ny == 'a' || $varenr_ny == 'v' || strlen($varenr_ny) > 1)) {
		if ($varenr_ny == 'v') {
			vareopslag('PO', "", 'varenr', $id, "", "$ref", "");
		} elseif (!$id && $varenr_ny == 'a') { #20161014-3
			$varenr_ny = NULL;
			/*	
							 } elseif (strlen($varenr_ny)>1) {
								 $qtxt="SELECT id,vare_id,variant_type FROM variant_varer WHERE variant_stregkode = '$varenr_ny'"; #20160220
								 if (strlen($varenr_ny)==12 && is_numeric($varenr_ny)) $qtxt.=" or variant_stregkode='0$varenr_ny'";
								 if (!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
									 $qtxt="select id from varer where varenr = '$varenr_ny' or lower(varenr) = '".strtolower($varenr_ny)."'";
									 $qtxt.=" or lower(stregkode) = '".strtolower($varenr_ny)."'";
									 if (strlen($varenr_ny)==12 && is_numeric($varenr_ny)) $qtxt.=" or stregkode='0$varenr_ny'";
									 if(!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
									 vareopslag('PO',"",'beskrivelse', $id,"","$ref","*$varenr_ny*");
									 }
								 }
					 */
		}
	}
	if ($fokus == "pris_ny" && substr($pris_ny, -1) == 'r') {
		$pris_ny = substr($pris_ny, 0, strlen($pris_ny) - 1);
		$fokus = "rabat_ny";
	} elseif (isset($_POST['forfra']) && $id) {
		if (isset($_SESSION['creditType'])) {
			unset($_SESSION['creditType']);
		}
		$id *= 1;
		hent_shop_ordrer('', '');
		$r = db_fetch_array(db_select("select sum(amount) as amount from pos_betalinger where ordre_id = '$id'", __FILE__ . " linje " . __LINE__));
		if ($r['amount']) { #20180704
			print "<table align='center' width='100%'><tbody>";
			print "<tr><td><br></td></tr>";
			print "<tr><td align='center'><big>Der er modtaget " . dkdecimal($r['amount']) . " på denne bestilling</big></td></tr>";
			print "<tr><td><br></td></tr>";
			print "<tr><td align='center'><big>Bestillingen kan ikke nulstilles</big></td></tr>";
			print "<tr><td><br></td></tr>";
			print "<tr><td align='center'><input type=\"button\" style=\"width:100px;\" onclick=\"window.location.href='pos_ordre.php?{$posNavigationQuery}id=$id'\" value=\"OK\"></td></tr>\n";
			print "</tbody></table>";
			exit;
		} elseif ($_POST['sum']) {
			$price = (float) $_POST['sum'];
			db_modify("insert into deleted_order (price, kasse, ordre_id) values ('$price', '$kasse', '$id')", __FILE__ . " linje " . __LINE__);
		}
		$r = db_fetch_array(db_select("select status from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
		$status = $r['status'];
		if ($status < 3) {
			$qtxt = "select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year ='$regnaar'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$moms = explode(chr(9), $r['box7']);
			$x = $kasse - 1;
			if ($moms[$x]) {
				$r = db_fetch_array(db_select("select * from grupper where art = 'SM' and kodenr = '$moms[$x]'", __FILE__ . " linje " . __LINE__));
				$momssats = $r['box2'];
			} else
				$momssats = '0';
			#$nr*=1;
			$dd = date("Y-m-d");
			$qtxt = "update ordrer set konto_id='0', kontonr='0',firmanavn='',addr1='',addr2='',postnr='',bynavn='',land='',betalingsdage='0',";
			$qtxt .= "betalingsbet='Kontant',cvrnr='',ean='',institution='',email='',kontakt='',art='PO',";
			$qtxt .= "valuta='$baseCurrency',valutakurs='100',kundeordnr='',ordredate='$dd',hvem='',";
			$qtxt .= "momssats='$momssats',ref='' where id = '$id'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			db_modify("delete from ordrelinjer where ordre_id='$id'", __FILE__ . " linje " . __LINE__);
			$varenr_ny = '';
			$antal_ny = '';
			$modtaget = '';
			$betaling = '';
			$indbetaling = '';
			$fokus = "varenr_ny";
			$r = db_fetch_array(db_select("select id from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
			$id = $r['id'];
		}
		if ($kundedisplay)
			kundedisplay('', '', '1');
	} elseif (substr($modtaget, -1) == 't' || substr($modtaget2, -1) == 't')
		$betaling = "";
	#	elseif (substr($modtaget,-1)=='d' && !$betaling) $betaling="creditcard";
	elseif (substr($modtaget, -1) == 'c' && !$betaling)
		$betaling = "kontant";
	elseif (substr($modtaget, -1) == 'g' && !$betaling)
		$betaling = "voucher";
	elseif (substr($modtaget, -1) == 'k' || $betaling == "konto") {
		if (substr($modtaget, 0, 1) == '+')
			$modtaget = $sum + usdecimal(substr($modtaget, 1, strlen($modtaget) - 1), 2);
		elseif (!is_numeric(substr($modtaget, -1)))
			$modtaget = substr($modtaget, 0, strlen($modtaget) - 1);
		if (!$modtaget || !$kontonr)
			kontoopslag('PO', "", "kontonr", $id, "", "", "", "", "", "", "", "", "", "", "", "", "");
	} elseif (isset($_POST['debitoropslag']) || isset($_POST['kreditoropslag'])) {
		(isset($_POST['debitoropslag']) && $db != 'test_31') ? $tmp = 'PO' : $tmp = 'KO';
		kontoopslag($tmp, "", "kontonr", $id, "", "", "", "", "", "", "", "", "", "", "", "", "");
	} elseif (isset($_POST['stamkunder']) || isset($_GET['stamkunder'])) {
		stamkunder('PO', "", "varenr_ny", $id, "", "", "", "", "", "", "", $sum);
	} elseif (isset($_POST['kontoudtog'])) {
		kontoudtog($id, $konto_id);
	} elseif (isset($_POST['vouchersale'])) {
		vouchersale($id, $konto_id);
	} elseif (isset($_POST['voucherstatus'])) {
		voucherstatus($id, $konto_id);
	}

	if ($indbetaling) {
		if (substr($indbetaling, -1) == 't' || substr($modtaget, -1) == 't') { #20260204
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">\n";
			exit;
		}
		$indbetaling = str_replace("a", "", $indbetaling);
		if ($fokus == 'indbetaling') { #20160220-2
			if (!is_numeric(str_replace(",", "", $indbetaling))) {
				$i = str_replace($b, '', $indbetaling);
				$usi = (str_replace(".", "", $i));
				$usi = (str_replace(",", ".", $usi));
				if (is_numeric($usi)) {
					$m = (float) usdecimal($modtaget, 2);
					if ($usi > $m && $modtaget != '') {
						$alert1 = findtekst(1863, $sprog_id);
						print "<BODY onLoad=\"javascript:alert('$alert1')\">\n";
						$indbetaling = 'Indbetaling konto';
						$modtaget = 0;
					} elseif (!$modtaget) {
						$indbetaling = $i;
						$modtaget = $i;
					} elseif ($usi == $m) {
						$fokus = 'modtaget';
						$tmp = $modtaget;
						$modtaget = $indbetaling;
						$indbetaling = $tmp;
					} else {
						$indbetaling = $i;
					}
				}
			}
		} elseif ($fokus == 'modtaget') { #20160418
			if ($indbetaling && $m == '')
				$modtaget = $indbetaling; #20161205
			if (!is_numeric(str_replace(",", "", $modtaget))) {
				$b = substr($modtaget, -1);
				$m = str_replace($b, '', $modtaget);
				$usm = (str_replace(".", "", $m));
				$usm = (str_replace(",", ".", $usm)); # 20151205 rettet usi til usm
				if (is_numeric($usm)) {
					$i = (float) usdecimal($indbetaling, 2);
					if ($i > $usm && $m != '') {
						$alert = findtekst(1863, $sprog_id);
						print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
						$indbetaling = 'Indbetaling konto';
						$modtaget = 0;
					} elseif (!$m) {
						$indbetaling = $i;
						$modtaget = $i;
					} elseif ($usm == $i) {
						$fokus = 'modtaget';
						$modtaget = $indbetaling;
						$indbetaling = $m;
					}
				}
			}
		}
		$tmp = trim(str_replace(".", "", $indbetaling));
		$tmp = str_replace(",", ".", $tmp);
		if (is_numeric($tmp)) {
			$indbetaling = (float) usdecimal($indbetaling, 2);
			$modtaget = (float) usdecimal($modtaget, 2);
			if ($indbetaling < 0 && $modtaget != $indbetaling) { #20160902
				$alert1 = findtekst(1864, $sprog_id);
				print "<BODY onLoad=\"javascript:alert('$alert1')\">\n";
				$indbetaling = 'Indbetaling konto'; #20160220-2
				$modtaget = 0; #20160220-2
			}
			if ($indbetaling > $modtaget && $modtaget != 0) {
				$alert = findtekst(1863, $sprog_id);
				print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
				#				$indbetaling=$modtaget;
				$indbetaling = 'Indbetaling konto'; #20160220-2
				$modtaget = 0; #20160220-2
			}
		}
	} elseif ($indbetal) {
		$indbetaling = $indbetal;
		#exit;
	} elseif ($betaling && ($betaling != 'ukendt' || substr($modtaget, 0, 1) == '/')) { #20160817
		if (substr($modtaget, 0, 1) == '/') { #Delbetaling
			$modtaget = substr($modtaget, 1);
			if (!is_numeric(substr($modtaget, -1))) {
				$delbetaling = usdecimal(substr($modtaget, 0, strlen($modtaget) - 1));
				$sluttegn = substr($modtaget, -1);
			} else {
				$delbetaling = $modtaget;
				$sluttegn = '';
			}
			$modtaget = dkdecimal($sum / $delbetaling, 2);
			$modtaget .= $sluttegn;
		}# else $delbetaling=if_isset($_POST['delbetaling']);
		if (substr($modtaget, 0, 1) == '+')
			$modtaget = $sum + usdecimal(substr($modtaget, 1, strlen($modtaget) - 1), 2);
		elseif (strlen($modtaget) == 1 && !is_numeric($modtaget))
			$modtaget = '';
		elseif (!is_numeric(substr($modtaget, -1)))
			$modtaget = usdecimal(substr($modtaget, 0, strlen($modtaget) - 1), 2);
		else
			$modtaget = usdecimal($modtaget, 2);
		if (!$modtaget) {
			$modtaget = $sum;
			$r = db_fetch_array(db_select("select sum(amount) as amount from pos_betalinger where ordre_id='$id'", __FILE__ . " linje " . __LINE__));
			$modtaget -= $r['amount'];
			$rest = $modtaget;
			if ($betaling == 'Kontant')
				$modtaget = pos_afrund($modtaget, $difkto, '');
			if ($betvalkurs) {
				$modtaget *= 100 / $betvalkurs;
				$rest = $modtaget;
			}
		} #else $modtaget*=100/$betvalkurs;
		if (substr($modtaget2, 0, 1) == '+')
			$modtaget2 = $sum + usdecimal(substr($modtaget2, 1, strlen($modtaget2) - 1), 2);
		elseif (!is_numeric(substr($modtaget2, -1)))
			$modtaget2 = usdecimal(substr($modtaget2, 0, strlen($modtaget2) - 1), 2);
		else
			$modtaget2 = usdecimal($modtaget2, 2);
		$modtaget2 = (float) $modtaget2;
		#		if (!$modtaget2) $modtaget2=$sum;
	} else
		$modtaget = usdecimal($modtaget, 2);
		$modtaget = floatval($modtaget);
		$betalt   = $modtaget + $modtaget2;
	if ($betaling == 'Konto' && $sum && !$modtaget * 1)
		$modtaget = $sum;

	if ($delbetaling) {
		if ($betaling == 'Kontant')
			$modtaget = pos_afrund($modtaget, $difkto, '');
	}
	if (($betalt || ($afslut == 'on') && is_numeric($betalt)) || (!$sum && ($afslut || $betaling))) { #20150522 + 20161014 20161017
		if (!$indbetaling && !$sum && $afslut == "Afslut" && !$betaling) {
			$betaling = "ukendt";
		}
		$afslut = "OK";
		if (!is_numeric($sum))
			$afslut = NULL;
		if (!$sum && !$betaling)
			$afslut = NULL;
		#20161014-2 -> 3 linjer		
#		if  ($betaling == 'Kontant' && $sum > 0 && $betalt < pos_afrund($rest,$difkto,'') && !$indbetaling) $afslut=NULL; #20160611
#		elseif ($betaling == 'Konto' && $betalingsbet == 'Kontant' && $betalt < pos_afrund($rest,$difkto,'') && !$indbetaling) $afslut=NULL;
#		elseif ($betaling != 'Kontant' && $betalt < $rest && !$indbetaling) $afslut=NULL; # 20130613 Indsat $betaling != 'Kontant'		
		if (!$betaling)
			$afslut = NULL;
		if (strpos($betaling, 'på beløb'))
			$afslut = NULL;
		if ($betaling == "ukendt")
			$afslut = NULL;
		if ($betaling2 && $betaling2 == "ukendt")
			$afslut = NULL;
		if ($modtaget2 && (!$betaling2 || $betaling2 == "ukendt"))
			$afslut = NULL;
		if ($indbetaling && !$modtaget)
			$afslut = NULL;
		if ($afslut == "OK") {
			$svar = afslut($id, $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling, NULL, NULL, $receipt_id, __LINE__);
			if ($svar)
				print "<BODY onLoad=\"javascript:alert('$svar')\">\n";
			else {
				print "<meta http-equiv=\"refresh\" content=\"0;URL=$php_self\">\n";
			}
		} elseif ($delbetaling && $betaling != 'ukendt') {
			include_once("pos_ordre_includes/paymentFunc/partPayment.php");
			$svar = delbetal($id, $betaling, $betaling2, $modtaget, $modtaget2, $indbetaling, NULL, NULL, $receipt_id, __LINE__);
			if ($svar)
				print "<BODY onLoad=\"javascript:alert('$svar')\">\n";
			else {
				print "<meta http-equiv=\"refresh\" content=\"0;URL=$php_self\">\n";
			}
		}
	} else {
		if ($rabat_ny) {
			$tmp = str_replace(",", "", $rabat_ny);
			$tmp = str_replace(".", "", $tmp);
			$tmp = str_replace("*", "", $tmp);
			if (!is_numeric($tmp) || $tmp > 9999999) { #20210403
				$next_varenr = $tmp;
				$rabat_ny = 0;
			}
		}
		$tmp = str_replace(",", ".", $antal_ny);
		if ($varenr_ny == "a") {
			$betaling = "ukendt";
			$varenr_ny = NULL;
		} elseif ($antal_ny == "a") {
			$betaling = "ukendt";
			$antal_ny = 1;
		} elseif ($antal_ny && !is_numeric($tmp) || $tmp > 99999) { # Så er der skannet et varenummer ind som antal
			$next_varenr = $antal_ny;
			$antal_ny = 1;
		} elseif ($fokus == "antal_ny") {
			if ($antal_ny == "0")
				$varenr_ny = NULL;
			elseif (!strlen($antal_ny))
				$antal_ny = 1;
			else
				$antal_ny = usdecimal($antal_ny, 2);
		} elseif ($antal_ny == "0" && if_isset($_POST['antal']))
			$varenr_ny = NULL; #20140623
		#if ($varenr_ny && $antal_ny && $fokus!="pris_ny" && $fokus!="rabat_ny") {
		if ($varenr_ny && $antal_ny && $fokus != "pris_ny" && $fokus != "rabat_ny" && $fokus != "beskrivelse_ny") {# 20210811 beskrivelse_ny added 
			if (!$id || $id == 0) {
				$id = opret_posordre(NULL, $kasse);
			}
			if ($id && !is_numeric($id)) {
				alert("$id");
			} else {
				if (strlen($rabat_ny) > 1 && substr($rabat_ny, -1) == '*') { #20140828-2
					$rabat_ny *= 1;
					db_modify("update ordrelinjer set rabat='$rabat_ny' where ordre_id='$id' and vare_id >'0' and rabat=0", __FILE__ . " linje " . __LINE__);
				}
				$qtxt = "select id,samlevare,varenr from varer where varenr = '$varenr_ny' or stregkode = '$varenr_ny'"; #20200929
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				#-- Out-of-stock warning gate (Håndtering af salg af udsolgte varer) --
				$stockWarningConfirmed = (isset($_POST['stock_warning_confirmed']) && $_POST['stock_warning_confirmed'] == '1');
				$stockWarningNote      = isset($_POST['stock_warning_note']) ? trim($_POST['stock_warning_note']) : '';
				$stockWarningOn        = is_stock_warning_enabled();
				$stockInfo             = $stockWarningOn ? check_stock_warning($r['id'], $antal_ny) : array('out_of_stock' => false);
				$swLogVareId           = $r['id'];
				if ($stockWarningOn && empty($stockInfo['out_of_stock']) && trim($r['samlevare']) === 'on') {
					$qSub = db_select("select vare_id, antal from styklister where indgaar_i = '" . (int)$r['id'] . "' and vare_id is not null and vare_id > 0", __FILE__ . " linje " . __LINE__);
					while ($rSub = db_fetch_array($qSub)) {
						$subAntal = (float)$rSub['antal'] * (float)$antal_ny;
						$subInfo = check_stock_warning((int)$rSub['vare_id'], $subAntal);
						$insufficient = ($subAntal > 0 && (float)$subInfo['beholdning'] < $subAntal);
						if (!empty($subInfo['out_of_stock']) || $insufficient) {
							$desc = trim((string)$subInfo['beskrivelse']) . ' (samlesæt: ' . (string)$r['varenr'];
							if ($insufficient) $desc .= ', kræver ' . rtrim(rtrim(number_format($subAntal, 3, '.', ''), '0'), '.') . ' på lager: ' . rtrim(rtrim(number_format((float)$subInfo['beholdning'], 3, '.', ''), '0'), '.');
							$desc .= ')';
							$subInfo['beskrivelse']  = $desc;
							$subInfo['out_of_stock'] = true;
							$stockInfo   = $subInfo;
							$swLogVareId = (int)$rSub['vare_id'];
							break;
						}
					}
				}
				$blockOnStockWarning   = ($stockWarningOn && $stockInfo['out_of_stock'] && !$stockWarningConfirmed);
				if ($blockOnStockWarning) {
					$swPayload = array(
						'formName'    => 'pos_ordre',
						'varenr'      => (string)$stockInfo['varenr'],
						'beskrivelse' => (string)$stockInfo['beskrivelse'],
						'extra' => array(
							'varenr_ny' => (string)$varenr_ny,
							'antal_ny'  => (string)$antal_ny,
							'pris_ny'   => (string)$pris_ny,
							'rabat_ny'  => (string)$rabat_ny,
							'lager_ny'  => (string)$lager_ny,
						),
					);
					$swPayloadJson = json_encode($swPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
					if ($swPayloadJson === false) $swPayloadJson = '{}';
					$swTextsJson = json_encode(stock_warning_texts(isset($sprog_id) ? $sprog_id : null), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
					if ($swTextsJson === false) $swTextsJson = '{}';
					print "<script type=\"application/json\" id=\"saldi-sw-texts\">$swTextsJson</script>\n";
					print "<script type=\"application/json\" id=\"saldi-sw-pos-payload\">$swPayloadJson</script>\n";
					$swPopFile = __DIR__ . '/../javascript/stockWarningPopup.js';
					$swPopV = file_exists($swPopFile) ? filemtime($swPopFile) : time();
					print "<script src=\"../javascript/stockWarningPopup.js?v=$swPopV\"></script>\n";
					print "<script>document.addEventListener('DOMContentLoaded',function(){if(!window.SaldiStockWarning)return;var el=document.getElementById('saldi-sw-pos-payload');var __sw={};try{__sw=JSON.parse(el.textContent||el.innerText||'{}');}catch(e){return;}__sw.onCancel=function(){var f=document.forms['pos_ordre'];if(f){if(f.elements['antal_ny'])f.elements['antal_ny'].value='';var vn=f.elements['varenr_ny'];if(vn){vn.value='';try{vn.focus();}catch(e2){}}}};SaldiStockWarning.show(__sw);});</script>\n";
				}
				if (!$blockOnStockWarning) {
					if ($r['samlevare'])
						opret_saet($id, $r['id'], usdecimal($pris_ny, 2), $momssats, $antal_ny, 'on', $lager_ny);
					else {
						($beskrivelse_ny) ? $textNew = $beskrivelse_ny : $textNew = $beskrivelse_old; #20210906
						$svar = opret_ordrelinje($id, '', $varenr_ny, $antal_ny, $textNew, usdecimal($pris_ny, 2), usdecimal($rabat_ny, 2), 100, 'PO', '', '', '0', 'on', '', '', '', '', '', '0', $lager_ny, __LINE__); #20140226 + 20140814 + 20200603
					}
					if ($stockWarningConfirmed && $stockWarningNote !== '' && $stockInfo['out_of_stock']) {
						$swLinjeId = 0;
						// Find the line for the item that was actually warned about (master or sub-item of a samlesæt).
						$rSW = db_fetch_array(db_select("select max(id) as lid from ordrelinjer where ordre_id = '$id' and vare_id = '" . (int)$swLogVareId . "'", __FILE__ . " linje " . __LINE__));
						if ($rSW && $rSW['lid']) $swLinjeId = $rSW['lid'];
						log_stock_warning($id, $swLogVareId, $stockWarningNote, $swLinjeId);
					}
				}
				if (!$blockOnStockWarning) {
					if (usdecimal($pris_ny, 2) == 0.00)
						$obstxt = "Obs, vare $varenr_ny sælges til kr 0,00";
					if ($svar && !is_numeric($svar)) {
						print "<BODY onLoad=\"javascript:alert('$svar')\">\n";
						$fokus = "pris_ny";
					} else {
						$qtxt = "select max(id) as linje_id from ordrelinjer where ordre_id = '$id' and varenr='$varenr_ny'";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						if ($r['linje_id'] && isset($leveret[0]) && is_numeric($leveret[0]) && $leveret[0] != 0) { #20260403
							$qtxt = "update ordrelinjer set leveret='$leveret[0]' where id='$r[linje_id]'";
							db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						}
						$varenr_ny = $next_varenr;
						$tmp = $antal_ny; #Til kundedisplay
						$antal_ny = NULL;
						#			$sum=0;
					}
				}
			}
		} elseif ($varenr_ny)
				$sum = find_pris($varenr_ny);
		// else $sum=0;
	}
}

############################
global $regnaar;
$x = 0;
if ($id) {
	$qtxt = "select id from ordrer where id = '$id' and art = 'PO'";
	if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) $id = 0;
}
if ($id && $gem) {
	if (!$afd) { #20150302
		$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr='1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$kasseantal = (int) $r['box1'];
		$afdelinger = explode(chr(9), $r['box3']);
		$tmp = $kasse - 1;
		$afd = (int) $afdelinger[$tmp];
	}
	$ordrenr = get_next_order_number('DO');
	if (db_fetch_array(db_select("select id from adresser where kontonr = '1'", __FILE__ . " linje " . __LINE__)))
		$kontonr = 1;
	else
		$kontonr = 0;
	db_modify("update ordrer set art='DO',afd='$afd',ordrenr='$ordrenr',kontonr='$kontonr' where id='$id'", __FILE__ . " linje " . __LINE__);
	db_modify("update ordrelinjer set posnr=posnr*-1 where ordre_id='$id'", __FILE__ . " linje " . __LINE__);
	db_modify("update ordrelinjer set posnr=posnr+100 where ordre_id='$id'", __FILE__ . " linje " . __LINE__);
	#print "<BODY onLoad=\"javascript:alert('Tilbud gemt')\">\n";
	print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}\">\n";
}
if (!$id || $id == 0) {
	$r = db_fetch_array(db_select("select box7,box10 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	if ($r['box7'])
		$bord = explode(chr(9), $r['box7']); #20140508
	if ($r['box10'])
		$koekkenprinter = explode(chr(9), $r['box10']); #20140820 + 20140925
	$dd = date("Y-m-d");
	$vis_kassenr = 1;

	if (is_numeric($bordnr) && (count($bord) || $bordnr)) { #20210930
		$qtxt = "select max(id) as id from ordrer where status < '3' and art = 'PO' and nr='$bordnr'";  #20140508
	} else
		$qtxt = "select max(id) as id from ordrer where status < '3' and art = 'PO' and ref = '$brugernavn'";
	$qtxt .= " and ordredate >= '2021-03-01'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r['id'] && $id = $r['id']) {  #20140508 + 20140828 
		$r = db_fetch_array(db_select("select nr from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
		$bordnr = (int) $r['nr'];
	}
}
#exit;

if ($id) {
	$qtxt = "select * from pos_betalinger where ordre_id = '$id' and betalingstype='!'";
	if (!$godkendt && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		registrer_betaling($r['id'], $r['ordre_id'], $r['betalingstype'], $r['amount'], $r['valuta'], $r['valutakurs'], $terminal_ip); #ordrefunc
		exit;
	}
}

/*
if ($vis_kassenr) {
	$kasse=trim($kasse);
	$r=db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'",__FILE__ . " linje " . __LINE__));
	$kasseantal=$r['box1']*1;
	$afd=explode(chr(9),$r['box3']);
	$tmp=$kasse-1;
	$r = db_fetch_array(db_select("select * from grupper where art = 'AFD' and kodenr='$afd[$tmp]'",__FILE__ . " linje " . __LINE__));
	$afd_navn=$r['beskrivelse'];
	$afd_lager=$r['box1'];
}
*/
if ($ny_bruger && (string) $ny_bruger !== (string) $brugernavn || $skift_bruger == 1) {
	skift_bruger($ny_bruger, $kode, 1);
}
if (!isset($momssats))
	$momssats = find_momssats($id, $kasse);
# Overordnet tabel
$tilfravalgNy = str_replace('|', chr(9), if_isset($_GET['tilfravalgNy']));
$delFrTfv = if_isset($_GET['delFrTfv']);
if ($tilfravalgNy && ($delFrTfv || $delFrTfv == '0')) {
	$tfv = explode(chr(9), $tilfravalgNy);
	$tilfravalgNy = NULL;
	for ($x = 0; $x < count($tfv); $x++) {
		if ($x != $delFrTfv)
			$tilfravalgNy .= $tfv[$x] . chr(9);
	}
	$tilfravalgNy = trim($tilfravalgNy, chr(9));
} else $tilfravalgNy = if_isset($_POST['tilfravalgNy']); #20220614
print "<form name='pos_ordre' action='pos_ordre.php?{$posNavigationQuery}id=$id&kasse=$kasse&bundmenu=$bundmenu&sidemenu=$sidemenu&bordnr=$bordnr";
print "&del_bord=$del_bord&tilfravalgNy=" . str_replace(chr(9), '|', $tilfravalgNy) . "' method='post' autocomplete='off'>\n";
print "<table width=\"100%\" height=\"100%\" bordercolor=\"#ffffff\" border=\"0\" cellpadding=\"0\" cellspacing=\"0\"><tbody>\n"; # Tabel 1 ->
# 1 kvadrat.
print "<tr><td valign=\"bottom\"><table width=\"100%\" height=\"100%\" border=\"0\"><tbody>\n"; # Tabel 1.1a -> 
print "<tr><td width=\"100%\" height=\"10%\" valign=\"top\">\n";
# inputfelter til varenr mm. i 1 kvadrat
print "<table width=\"100%\" border=\"0\"><tbody>\n"; # Tabel 1.2 -> 
if ($id && isset($_GET['betaling']) && $_GET['betaling'] == 'ukendt') $betaling = 'ukendt';
# if ($id && $betaling) $sum=betaling($id,$momssats,$betaling,$betaling2,$modtaget,$modtaget2, $kasse);
#/*
if ($id && $betaling) {
	include('../debitor/pos_ordre_includes/voucherFunc/voucherPay.php');
	voucherPay($id, $betaling, $modtaget);
	if (isset($_COOKIE['giftcard']) && $_COOKIE['giftcard'] == true) {
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls betaling($id,$momssats,$betaling,$betaling2,$modtaget,$modtaget2, $kasse)\n");
		$sum = betaling($id, $momssats, $betaling, $betaling2, $modtaget, $modtaget2, $kasse);
		$qtxt = "select sum (amount*valutakurs/100) as paid from pos_betalinger where ordre_id='$id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$leftToPay = $sum - $r['paid'];
		if (afrund($leftToPay, 2) == 0)
			include("../debitor/pos_ordre_includes/exitFunc/settlePOS.php"); #20190510
		if ($svar == 'OK') { #20150213
			transaktion("commit");
			shopSyncDrainQueue();
			if ($tracelog)
				fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls: pos_txt_print($id,'','','','','')\n");
			pos_txt_print($id, '', '', '', '', '');
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">\n";
			exit;
		}
	} else {
		setcookie('giftcard', '', time() - 3600);
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls betaling($id,$momssats,$betaling,$betaling2,$modtaget,$modtaget2, $kasse)\n");
		$sum = betaling($id, $momssats, $betaling, $betaling2, $modtaget, $modtaget2, $kasse);

		#		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?id=$id\">\n";
#		exit(0);
	}
} elseif (!$indbetaling) {
	list($varenr_ny, $pris_ny, $status) = explode(chr(9), varescan($id, $momssats, $varenr_ny, $antal_ny, $pris_ny, $beskrivelse_ny, $rabat_ny, $lager_ny));#20210811
	#cho __line__." $beskrivelse_ny<br>";
} else {
	$indbetaling = (float) $indbetaling;
	$modtaget = (float) $modtaget;
	$modtaget2 = (float) $modtaget2;
	$betaling = (float) $betaling;
	indbetaling($id, $indbetaling, $modtaget, $modtaget2, $betaling);
}
if (strpos($betaling, onAmount())) {
	if (substr($betaling, 0, 7) == "Kontant" || substr($betaling, 0, 7) == "Cash")
		$betaling = 'Kontant';
	elseif (substr($betaling, 0, 13) == "Betalingskort")
		$betaling = 'Betalingskort';
	else {
		$r = db_fetch_array(db_select("select box5 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$korttyper = explode(chr(9), $r['box5']);
		for ($x = 0; $x < count($korttyper); $x++) {
			if (strtolower($korttyper[$x]) == str_replace(' på beløb', '', strtolower($betaling))) {
				$betaling = str_replace(' på beløb', '', $betaling);
			} elseif (strtolower($korttyper[$x]) == str_replace(' on amount', '', strtolower($betaling))) {
				$betaling = str_replace(' on amount', '', $betaling);
			}
		}
	}
	if (!$indbetaling) {
		$tmp = 0;
		$q = db_select("select * from pos_betalinger where ordre_id = '$id' order by id", __FILE__ . " linje " . __LINE__); #20160121
		while ($r = db_fetch_array($q)) {
			$tmp += $r['amount'];
		}
		$modtaget = $sum - $tmp;
	}
	$svar = afslut($id, $betaling, NULL, $modtaget, 0, NULL, NULL, NULL, NULL, $receipt_id, __LINE__);
	if ($svar) {
		print "<BODY onLoad=\"javascript:alert('$svar')\">\n";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">\n";
	}
}
if ($varenr_ny == 'fejl')
	fejl($id, "$status");

print "</tbody></table></td></tr>\n"; # <- Tabel 1.2
print "</tbody></table></td>\n"; # <- Tabel 1.1a
print "<td valign=\"top\" align=\"center\">\n";
$omv_menu = get_settings_value("omv_menu", "POS", "off", null, $kasse);
function primary_menu() {
	print "\n<!-- Function primary_menu (start)-->\n";
	global $status, $fokus, $bundmenu, $sidemenu, $afslut, $kasse, $id, $vare_id, $afd, $returside;

	# If there is not share table
	if ($afslut || $status >= 3 || $fokus == 'modtaget') {
		if ($status >= 3)
			$qtxt = "select kodenr from grupper where art = 'POSBUT' and kode='H' and box6='B'";
		else
			$qtxt = "select kodenr from grupper where art = 'POSBUT' and kode='H' and box6='A'";
		if ($returside == 'kassespor.php') menubuttons($id, $r['kodenr'], $vare_id, 'H');
		elseif ($afd)
			$qtxt .= " and (box12='$afd' or box12='') order by box12 desc limit 1";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
			menubuttons($id, $r['kodenr'], $vare_id, 'H');
		else {
			print "<table border=\"0\" CELLPADDING=\"2px\" CELLSPACING=\"2px\"><tbody>"; # Tabel 1.1b ->
			tastatur($kasse, $status, 'H');
			print "</tbody></table>"; # <- Tabel 1.1b 
		}
	} elseif ($sidemenu) {
		menubuttons($id, $sidemenu, $vare_id, 'H');
	} else {
		if ($afd) db_modify("update grupper set box12= '' where art='POSBUT' and box12 is NULL", __FILE__ . " linje " . __LINE__); #fjernes 20170104
		$qtxt = "select kodenr from grupper where art = 'POSBUT' and kode='H' and (box6='on' or box6='H')";
		if ($afd) $qtxt .= " and (box12='$afd' or box12='') order by box12 desc limit 1";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			menubuttons($id, $r['kodenr'], $vare_id, 'H');
		} else {
			print "<table border=\"0\" CELLPADDING=\"2px\" CELLSPACING=\"2px\"><tbody>"; # Tabel 1.1b ->
			tastatur($kasse, $status);
			print "</tbody></table>"; # <- Tabel 1.1b 
		}
	}
	print "</td></tr>\n";
	print "<tr><td colspan=\"2\" valign=\"middle\" align=\"center\">"; #<table border=\"2\"><tbody>\n";
	print "\n<!-- Function primary_menu (slut)-->\n";
}
function secondary_menu() {
	print "\n<!-- Function secondary_menu (start)-->\n";
	global $status, $fokus, $bundmenu, $id, $vare_id, $afd;

	if ($status < 3 && $fokus != 'modtaget' && $fokus != 'modtaget2') {
		if ($bundmenu)
			menubuttons($id, $bundmenu, $vare_id, 'B');
		else {
			$qtxt = "select kodenr from grupper where art = 'POSBUT' and kode='B' and (box6='on' or box6='H')";
			if ($afd)
				$qtxt .= " and (box12='$afd' or box12='') order by box12 desc limit 1";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
				menubuttons($id, $r['kodenr'], $vare_id, 'B');
			else
				menubuttons($id, NULL, $vare_id, 'B');
		}
	}
	print "\n<!-- Function secondary_menu (slut)-->\n";
}
# Primarry menu gets swapped for mobile users
$omv_menu!="on" ? primary_menu() : secondary_menu();
print "</td></tr>\n";
print "<tr><td colspan=\"2\" valign=\"middle\" align=\"center\">"; #<table border=\"2\"><tbody>\n";
$omv_menu!="on" ? secondary_menu() : primary_menu();

#print "</td></tbody></table></td></tr>\n";
print "</td></tbody></table></td></tr>\n";
print "</FORM>\n";
ob_end_flush();
if ($delayLoad == true) {
	sleep(3);
}

function betaling($id, $momssats, $betaling, $betaling2, $modtaget, $modtaget2, $kasse) {
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	print "\n<!-- Function betaling (start)-->\n";
	global $baseCurrency,$betalingsbet;
	global $fokus;
	global $ifs;
	global $kontonr;
	global $db, $difkto;
	global $delbetaling;
	global $pfs, $regnaar;
	global $sprog_id;
	global $vis_saet;
	global $tracelog;
	global $sprog_id;

	$retur = NULL;

	/*
		   $betvaluta=if_isset($_POST['betvaluta']);
		   $betvalsum=if_isset($_POST['betvalsum']);
		   $prevalkurs=if_isset($_POST['betvalkurs']);	
		   if (!$prevalkurs) $prevalkurs=100;
		   
		   if ($betvaluta && $betvaluta!='$baseCurrency') {
			   $dd=date("Y-m-d");
			   $qtxt="select kodenr from grupper where art = 'VK' and box1 = '$betvaluta'";
			   $r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			   $qtxt="select kurs from valuta where valdate <='$dd' and gruppe='$r[kodenr]' order by valdate desc limit 1";
			   $r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			   $betvalkurs=$r['kurs'];
		   } else $betvalkurs=100;
		   if ($betvalkurs!=$prevalkurs) $modtaget=NULL;
		   elseif ($betvalkurs!=100) $modtaget*=$betvalkurs/100; 
	   */
	list($modtaget, $valmodt, $betvaluta, $betvalkurs) = explode(chr(9), posvaluta($modtaget));

	$fokus = "modtaget";
	if ($id) {
		$qtxt = "select * from ordrer where id = '$id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$konto_id = (int)$r['konto_id'];
		$kontonr = $r['kontonr'];
		$firmanavn = $r['firmanavn'];
		$addr1 = $r['addr1'];
		$post_by = $r['postnr'] . " " . $r['bynavn'];
		$kundeordnr = $r['kundeordnr'];
		$status = $r['status'];
		$betalingsbet = $r['betalingsbet'];
		$sum = $r['sum'];
		$moms = $r['moms'];
		$ref = $r['ref'];
		#		if ($betalingsbet =='Kontant') $betalingsbet=NULL; 20160928
		if ($status > 2) { #20150324
			$alert1 = findtekst(1865, $sprog_id);
			alert("$alert1 $ref");
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id\">\n";
		}
		if ($konto_id) {
			print "<tr><td><b>$kontonr</b>\n";
			if ($kundeordnr) {
				print "&nbsp;&nbsp;&nbsp; " . findtekst('2129|Rekv. nr.', $sprog_id) . ": $kundeordnr";
			}
			print "</td></tr>\n";
			print "<tr><td colspan=\"2\"><b>D $firmanavn</b></td></tr>\n";
			if (!$vis_saet) {
				if ($betalingsbet != 'Kontant') { #20160928
					list($betalingsbet, $kreditmax, $saldo) = explode(";", find_saldo($konto_id, $sum, $moms));
				}
				if ($betalingsbet == 'Kontant')
					print "<tr><td colspan=\"2\"><b>" . findtekst(1866, $sprog_id) . "</b></td>\n";
			}
		}
		(isset($betaling)) ? $show = 0 : $show = 1;
		if ($sum + $moms != $modtaget || $sum == 0)
			$show = 1;
		if ($show) {
			print "<tr><td><table border=\"0\" width=\"100%\"><tbody>\n";
			#		print "<tr><td colspan='6'>Gavenr $vouherNumber</td></tr>";
			print "<tr><td>". findtekst('320|Varenummer',$sprog_id) ."</td>";
			print "<td align=\"right\">". findtekst('916|Antal',$sprog_id) ."</td>";
			print "<td>Varenavn</td><td align=\"right\">Pris</td><td align=\"right\">Sum</td></tr>\n";
			print "<tr><td colspan=\"6\"><hr></td></tr>\n";
		}
		if ($tracelog)
		fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls vis_pos_linjer($id,$momssats,$status,NULL,$show)\n");
		list($sum, $rest, $afrundet, $kostsum) = explode(chr(32), vis_pos_linjer($id, $momssats, $status, NULL, $show));
		if ($betalingsbet != 'Kontant')
			$modtaget = $sum;
		elseif ($modtaget == '' && $rest != $sum)
			$modtaget = $rest;
		if ($modtaget && $afrundet)
			$retur = $modtaget - $afrundet;
		elseif ($modtaget)
			$retur = $modtaget - $rest;
		if ($betaling != 'ukendt' && $sum <> 0 && $sum + $moms == $modtaget && $retur == $modtaget - $rest) {
			return $sum;
			exit;
		}
	}
	print "<input type=\"hidden\" name=\"fokus\" value=\"$fokus\" />\n";
	print "<input type=\"hidden\" name=\"betaling\" value=\"$betaling\" />\n";
	print "<input type=\"hidden\" name=\"sum\" value=\"$sum\" />\n";
	print "<input type=\"hidden\" name=\"delbetaling\" value=\"$delbetaling\" />\n";
	print "<input type=\"hidden\" name=\"rest\" value=\"$rest\" />\n";

	if ($valmodt) $tmp = $valmodt;
	elseif ($modtaget && $betvalkurs != '100') {
		$tmp = $modtaget * 100 / $betvalkurs;
	} elseif ($modtaget) $tmp = $modtaget;
	else $tmp = "";
	
	if ($betalingsbet && $betalingsbet != 'Kontant') {
		if ($tmp) {
			print "<input type=\"hidden\" name=\"modtaget\" value=\"" . dkdecimal($tmp, 2) . "\">\n";
		} else {
			print "<input type=\"hidden\" name=\"modtaget\" value=\"\">\n";
		}			
	} elseif (substr($betaling, 0, 9) != 'Kontant p') {
		if ($betvaluta != $baseCurrency) {
			$betaling = 'Kontant';
		}
		if ($delbetaling) {
			$tmp = $rest / $delbetaling;
			print "<tr><td>".findtekst('2428|Delbetaling)', $sprog_id)." 1/$delbetaling ".strtolower(findtekst('638|Af)', $sprog_id))." $rest</td><td colspan= \"4\" align=\"right\">\n";
		} else {
			print "<tr><td>$betaling $betvaluta";
			/*
								 if ( $betaling=='voucher' ) { 
									 print "</td>";
									 print "<td colspan=\"3\">Gavekortnummer: <input class=\"inputbox\" type=\"text\" style=\"width:$w;font-size:$ifs;text-align:right\" name = \"recievedVoucherNumber\" value=\"$recievedVoucherNumber\"></td>\n";
									 print "<td align=\"right\">\n";
								 } else 
					 */
			print "</td><td colspan=\"4\" align=\"right\">\n";
		}
		if ($tmp)
			$tmp = dkdecimal($tmp, 2);
		$betvalsum = $sum * 100 / $betvalkurs;
		print "<input type=\"hidden\" name=\"delbetaling\" value=\"on\">";
		print "<input type=\"hidden\" name=\"betvalkurs\" value=\"$betvalkurs\">";
		print "<input type=\"hidden\" name=\"afslut\" value=\"on\">";
		$w = 100 / 10 * $pfs;
		print "<input class=\"inputbox\" type=\"text\" style=\"width:$w;font-size:$ifs;text-align:right\" name = \"modtaget\" placeholder=\"" . dkdecimal($rest, 2) . "\" value=\"$tmp\"></td></tr>\n";
		if ($betaling != "ukendt" && ($retur < 0 || $modtaget2)) {
			$color = "color: rgb(255, 0, 0);";
			if ($modtaget2)
				$tmp = dkdecimal($modtaget2, 2);
			else
				$tmp = "";
			#			if (!$betaling2) $betaling2="ukendt";
#			$fokus="modtaget2";
#			$retur=$retur+$modtaget2;
#			print "<tr><td>$betaling2</td><td colspan= \"4\" align=\"right\"><input class=\"inputbox\" type=\"text\" style=\"width:100px\" style=\"text-align:right\" name = \"modtaget2\" value=\"$tmp\"></td></tr>\n";
		} else {
			$color = "color: rgb(0, 0, 0);";
		}
		#		$retur=pos_afrund($retur);
		if ($betvalkurs && $betvalkurs != 100) {
			#			$retur=$modtaget*100/$betvalkurs-$betvalsum;
#			$retur=pos_afrund($retur*$betvalkurs/100);
		}
		#		if ($retur >= 0) {
#cho __LINE__." <br>";			
		print "<tr><td>".findtekst('2296|Retur', $sprog_id);
		if ($betvaluta != $baseCurrency)
			print " ()<br>";
		$retur = pos_afrund($retur, $difkto, '');
		print "</td><td colspan= \"4\" align=\"right\"><span style=\"$color\">" . dkdecimal($retur, 2) . "</span></td></tr>\n";
		#		}
	}
	print "<tr><td colspan=\"6\"><input STYLE=\"width: 100%;height: 0.01em;\" type=submit name=\"OK\" value=\"\"></td></tr>\n";
	print "</tbody></table>\n";
	countPriceCorrection($id, $sum, $kasse);
	print "\n<!-- Function betaling (slut)-->\n";
	return ($sum);
} #endfunc betaling

/**
 * Shows the POS user-switch dialog, switches the session's user after checking that user's password, or (mode 2) switches without one.
 *
 * @param string|null $ny_bruger User name; empty together with $kode shows the dialog
 * @param string|null $kode      Password posted from the dialog
 * @param int         $pwtjek    1 = dialog and password check, 2 = switch to $ny_bruger without a password (the Ekspedient button)
 * @param array<string, string> $retur Order, table and menu to go back to, from posUserSwitchReturn() (SST-1128)
 * @return void
 */
function skift_bruger($ny_bruger, $kode, $pwtjek, $retur = array()) {
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	global $brugernavn;
	global $s_id;
	global $db;
	global $ifs;
	global $sprog_id;


	if (!$ny_bruger && !$kode) {
		$x = 0;
		$q = db_select("select brugernavn from brugere order by brugernavn", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$loginnavn[$x] = $r['brugernavn'];
			$x++;
		}
		print "<table><tbody>\n";
		print "<tr><td colspan=\"2\" align=\"center\">\n";
		print "<form name=pos_ordre action=\"pos_ordre.php?{$posNavigationQuery}\" method=\"post\" autocomplete=\"off\">\n";
		print "<big><b>" . findtekst('2251|Vælg brugernavn og angiv adgangskode', $sprog_id) . "</b></big>\n";
		print "</td></tr>\n";
		$stil = find_stil('select', 2, 0);
		print "<tr><td><big>" . findtekst('2252|Ekspedient', $sprog_id) . ": </big><select class=\"inputbox\" style=\"width:100px;font-size:$ifs;\" NAME=\"ny_bruger\">\n";
		print "<option>$brugernavn</option>\n";
		for ($x = 0; $x < count($loginnavn); $x++) {
			// strict: a loose != would treat the user names 01 and 1 as the same user and leave the other one out
			if ((string) $loginnavn[$x] !== (string) $brugernavn) {
				print "<option>$loginnavn[$x]</option>\n";
			}
		}
		print "</option></td>\n";
		print "<td><input class=\"inputbox\" type=\"password\" style=\"width:100px;font-size:$ifs;\" name=\"kode\" value=\"\"></td></tr>\n";
		print "<tr><td colspan=\"2\" align=center>\n";
		// SST-1128: whole numbers only (posUserSwitchReturn), so they need no escaping
		foreach ($retur as $key => $value) {
			print "<input type=\"hidden\" name=\"retur_$key\" value=\"$value\">\n";
		}
		$stil = find_stil('knap', 3, 0);
		print "<input type=\"submit\" style=\"width:400px;font-size:$ifs;\" name=\"skift_password\" value=\"OK\">\n";
		print "</form>\n";
		print "</td></tr>\n";
		print "</tbody></table>\n";
	} elseif ($pwtjek == 2) {
		$id = (int) ifset($_GET, 'id', 0);
		$menu_id = ifset($_GET, 'menu_id');
		$qtxt = "select brugernavn from brugere where brugernavn = '" . db_escape_string($ny_bruger) . "' or lower(brugernavn) = '" . db_escape_string(strtolower($ny_bruger)) . "'";
		$qtxt .= " or upper(brugernavn) = '" . db_escape_string(strtoupper($ny_bruger)) . "'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($brugernavn = $r['brugernavn']) {
			if ($id) { #20170417
				$qtxt = "select status from ordrer where id = '$id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r['status'] >= 3) {
					$id = 0;
				}
			}
			include(__DIR__ . '/../includes/connect.php');
			$qtxt = "update online set brugernavn='" . db_escape_string($brugernavn) . "' where session_id='$s_id' and db = '$db'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id&menu_id=$menu_id\">\n";
		} else {
			$alert1 = findtekst(1867, $sprog_id);
			print "<BODY onLoad=\"javascript:alert('$ny_bruger $alert1')\">\n";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$id&menu_id=$menu_id\">\n";
		}
	} else {
		$nyBrugerSql = db_escape_string($ny_bruger);
		$r = db_fetch_array(db_select("select id from brugere where brugernavn ='$nyBrugerSql'", __FILE__ . " linje " . __LINE__));
		$pw1 = md5($kode);
		$pw2 = saldikrypt($r['id'], $kode);
		if (db_fetch_array(db_select("select id from brugere where brugernavn ='$nyBrugerSql' and (kode = '$pw1' or kode ='$pw2')", __FILE__ . " linje " . __LINE__))) {
			include(__DIR__ . '/../includes/connect.php');
			db_modify("update online set brugernavn='$nyBrugerSql' where session_id='$s_id' and db = '$db'", __FILE__ . " linje " . __LINE__);
			$brugernavn = $ny_bruger;
			print "<input type=\"hidden\" name=\"brugernavn\" value=\"$brugernavn\">\n";
			include(__DIR__ . '/../includes/online.php');
		} else {
			$alert = findtekst(1868, $sprog_id);
			print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
			// SST-1128: back to the order or table the dialog was opened from, without one (the timeout switch) the dialog again
			$returQuery = http_build_query($retur);
			$target = ($returQuery !== '') ? $returQuery : 'skift_bruger=1';
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}{$target}\">\n";
			exit;
		}
	}
}

/**
 * SST-1128: reads the order, table and menu the till showed when the user-switch dialog was opened, so the till can go back to them after the switch.
 * Only whole numbers are kept, and the order id only when it is above 0 (the timeout switch sends id=0 and keeps the usual choice of order).
 *
 * @param array<string, mixed> $source $_GET when the dialog is opened, $_POST when it is posted
 * @param string               $prefix Prefix of the keys in $source ('retur_' for the dialog's hidden fields)
 * @return array<string, string> Some of the keys id, bordnr, sidemenu, bundmenu and menu_id, in that order
 */
function posUserSwitchReturn(array $source, string $prefix = ''): array {
	$retur = array();
	foreach (array('id', 'bordnr', 'sidemenu', 'bundmenu', 'menu_id') as $key) {
		$value = ifset($source, $prefix . $key, '');
		if (is_string($value) && ctype_digit($value) && ($key !== 'id' || (int) $value > 0)) {
			$retur[$key] = (string) (int) $value;
		}
	}
	return $retur;
}

function find_bon($bon) {
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	global $db;
	global $sprog_id;


	if ($bon) {
		$bon = strtoupper($bon);
		if ($bon == 'S') {
			$kasse = stripslashes($_COOKIE['saldi_pos']);
			$faktnr = 0;
			$q = db_select("select id,fakturanr from ordrer where felt_5='$kasse' and art = 'PO' and status >= '3'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['fakturanr'] > $faktnr) {
					$faktnr = $r['fakturanr'];
					$id = (int) $r['id'];
				}
			}
			if (!$id) {
				$r = db_fetch_array(db_select("select max(id) as id from ordrer where art = 'PO' and status >= '3'", __FILE__ . " linje " . __LINE__));
				$id = (int) $r['id'];
			}
		} elseif ($bon) {
			$r = db_fetch_array(db_select("select id,nr from ordrer where fakturanr = '" . db_escape_string($bon) . "' and art = 'PO'", __FILE__ . " linje " . __LINE__));
			$id = $r['id'];
		}
		$_SESSION['receiptId'] = $bon;
		return ($id);
		exit;
	} else {
		print "<table><tbody>\n";
		print "<tr><td colspan=\"2\" alingn=\"center\">\n";
		print "<form name=find_bon action=\"pos_ordre.php?{$posNavigationQuery}\" method=\"post\" autocomplete=\"off\">\n";
		print "<big><b>" . findtekst('2249|Skriv bonnummer eller S for sidste bon', $sprog_id) . ":</b></big>\n";
		print "</td></tr>\n";
		#	if ($status>=3 && !$bon && $id) { #20140708
#		$r=db_fetch_array($q=db_select("select fakturanr from ordrer where id = '$id'",__FILE__ . " linje " . __LINE__));
#		$tmp=$r['fakturanr'];
#	}
#	else $tmp=$bon;
		$stil = find_stil('select', 2, 0);
		print "<td><span title=\"" . findtekst(1861, $sprog_id) . "\"><big>" . findtekst('2250|Bon', $sprog_id) . ": </big><input class=\"inputbox\" style=\"width:100px;font-size:$ifs;\" type=\"text\" name=\"bon\" size=\"6\" value=\"$tmp\"></span>\n";
		$stil = find_stil('knap', 1, 0);
		print "<input type=\"submit\" $stil name=\"find_bon\" value=\"OK\">\n";
		print "</form>\n";
		print "</td></tr>\n";
		print "</tbody></table>\n";
		print "<script language=\"javascript\">\n";
		print "document.find_bon.bon.focus();";
		print "</script>\n";
		exit;
	}
}

function opret_posordre($konto_id, $kasse) {
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	global $baseCurrency, $bordnr, $bruger_id, $brugernavn;
	global $db;
	global $firmanavn;
	global $kontonr;
	global $momssats;
	global $notes, $regnaar;
	global $varenr_ny;

	if (!$kasse)
		$kasse = find_kasse(0);
	if (!$kasse)
		$kasse = 1;

	if (file_exists("../temp/$db/$kasse.tid") && file_get_contents("../temp/$db/$kasse.tid") >= date("U")) { #20181024
		print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}\">\n";
		exit;
	} else
		file_put_contents("../temp/$db/$kasse.tid", date("U") + 1);

	hent_shop_ordrer('', '');

	$r = db_fetch_array(db_select("select box4 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$x = $kasse - 1;
	$tmp = explode(chr(9), $r['box4']);
	$terminal_ip = trim($tmp[$x]);
/*
	if (isset($_COOKIE['salditerm']) && $_COOKIE['salditerm'])
		$terminal_ip = $_COOKIE['salditerm'];
	if ($terminal_ip == 'box' || $terminal_ip == 'saldibox') {
		$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
		if ($fp = fopen($filnavn, 'r')) {
			$terminal_ip = trim(fgets($fp));
			fclose($fp);
		}
	}
*/
	if ($terminal_ip) {
		setcookie("salditerm", $terminal_ip, time() + 3600, '/');
	}
	if ($kasse && !$_GET['bordnr'] && !isset($_GET['flyt_til'])) {
		$qtxt = "select box13 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r['box13']) {
			$tmparray = explode(chr(9), $r['box13']);
			$bordnr = $tmparray[$kasse - 1];
		}
	}

	if (!$bordnr && $bordnr != '0')
		$bordnr = if_isset($_GET['bordnr']);
	if (!$bordnr && $bordnr != '0')
		$bordnr = if_isset($_GET['flyt_til']);
	if (!$varenr_ny && ($bordnr || $bordnr == '0')) {
		$qtxt = "select id from ordrer where art='PO' and nr = '$bordnr' and felt_5='$kasse' and status < '3'";
		if ($r = db_fetch_array($q = db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}id=$r[id]\">\n";
		}
	}
		$ordrenr = get_next_order_number('PO');
	$ordredate = date("Y-m-d");
	$tidspkt = date("U");
	$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	#	$id=$r['id'];
#	$kasseantal=$r['box1']*1;
	$moms = explode(chr(9), $r['box7']);
	$x = $kasse - 1;
	if ($moms[$x]) {
		$r = db_fetch_array(db_select("select * from grupper where art = 'SM' and kodenr = '$moms[$x]'", __FILE__ . " linje " . __LINE__));
		$momssats = $r['box2'];
	} else
		$momssats = '0';
	if (!is_numeric($bordnr))
		$bordnr = 0;
	if (!is_numeric($kontonr))
		$kontonr = 0;
	# 20141210 Tilføjet felt_5
	$qtxt = "insert into ordrer (ordrenr,konto_id,kontonr,firmanavn,addr1,addr2,postnr,bynavn,land,";
	$qtxt .= "betalingsdage,betalingsbet,cvrnr,ean,institution,email,mail_fakt,notes,art,";
	$qtxt .= "ordredate,momssats,hvem,tidspkt,ref,valuta,sprog,kontakt,pbs,status,nr,felt_5)";
	$qtxt .= "	values ";
	$qtxt .= "('$ordrenr','0','$kontonr','$firmanavn','','','','','','0','Kontant','','','','','','$notes','PO',";
	$qtxt .= "'$ordredate','$momssats','$brugernavn','$tidspkt','$brugernavn','$baseCurrency','','','','0','$bordnr','$kasse')";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$qtxt = "select id from ordrer where hvem='$brugernavn' and tidspkt='$tidspkt' order by id desc";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$id = $r['id'];
	$qtxt = "insert into pos_events (ev_type,ev_time,cash_register_id,employee_id,order_id,file,line) ";
	$qtxt .= "values ";
	$qtxt .= "('13003','" . date('U') . "','$kasse','$bruger_id','$id','" . __FILE__ . "','" . __LINE__ . "')";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	return ($id);
} # endfunc opret_posordre()

function find_saldo($konto_id, $sum, $moms)
{ #20160928
	global $db;

	$konto_id *= 1;
	$qtxt = "select kreditmax,betalingsbet from adresser where id = '$konto_id'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$kreditmax = (float) $r['kreditmax'];
	$betalingsbet = $r['betalingsbet'];
	$qtxt = "select sum(amount) as saldo from openpost where konto_id='$konto_id' and udlignet !='1'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$saldo = $r['saldo'];
	if ($betalingsbet == 'Forud' && $saldo - $sum + $moms > 0)
		$betalingsbet = 'Kontant';
	elseif ($kreditmax && $kreditmax - $saldo < $sum + $moms)
		$betalingsbet = 'Kontant';
	return ("$betalingsbet;$kreditmax;$saldo");
}

function indbetaling($id, $indbetaling, $modtaget, $modtaget2, $betaling){
	global $fokus;
	global $ifs;
	global $sprog_id,$status;
	if ($fokus == 'indbetaling')
		$fokus = 'modtaget';
	else
		$fokus = 'indbetaling';
	$saldo = 0;
	$r = db_fetch_array(db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	$konto_id = $r['konto_id'];
	$status = $r['status'];
	$kontonr = $r['kontonr'];
	$firmanavn = $r['firmanavn'];
	$addr1 = $r['addr1'];
	$addr2 = $r['addr2'];
	$postnr_by = $r['postnr'] . " " . $r['bynavn'];
	if ($status < 3) {
		$q = db_select("select * from openpost where konto_id = '$konto_id'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$saldo = $saldo + $r['amount'];
		}
		list($a, $b) = explode(",", $indbetaling);
		if (!$indbetaling || !is_numeric($indbetaling)) {
			$indbetaling = $saldo;
			$modtaget = '';
			$modtaget2 = '';
		}
		$modtaget = (float) $modtaget;
		$modtaget2 = (float) $modtaget2;
		$indbetaling = (float) $indbetaling;
		if ($modtaget + $modtaget2 - $indbetaling > 0)
			$retur = dkdecimal($modtaget + $modtaget2 - $indbetaling, 2);
		else
			$retur = "0,00";
	} else {
		$saldo = $r['felt_3'];
		$indbetaling = $r['sum'];
		$retur = dkdecimal($r['felt_2'] - $indbetaling, 2);
	}
	$ny_saldo = dkdecimal($saldo - $indbetaling, 2);
	$saldo = dkdecimal($saldo);
	if ($indbetaling != 0)
		$indbetaling = dkdecimal($indbetaling, 2);
	else
		$indbetaling = NULL;
	if ($modtaget)
		$fokus = "modtaget";
	if ($modtaget != 0)
		$modtaget = dkdecimal($modtaget, 2);
	else
		$modtaget = NULL;
	if ($modtaget2) {
		$modtaget2 = dkdecimal($modtaget2, 2);
		$fokus = "modtaget";
	}
	($indbetaling < 0) ? $color = "#FF0000" : $color = "#FFFFFF";
	print "<input type=\"hidden\" name=\"id\" value=\"$id\">\n";
	print "<input type=\"hidden\" name=\"fokus\" value=\"$fokus\">\n";
	print "<input type=\"hidden\" name=\"sidemenu\" value=\"1\">\n";
	print "<tr><td><b>$kontonr</b></td></tr>\n";
	print "<tr><td><b>$firmanavn</b></td></tr>\n";
	print "<tr><td><b>$addr1</b></td></tr>\n";
	print "<tr><td><b>$addr2</b></td></tr>\n";
	print "<tr><td><b>$postnr_by</b></td></tr>\n";
	print "<tr><td colspan=2 width=400px><hr></td></tr>\n";
	#	while (strlen($saldo) < 10) $saldo=" ".$saldo;
	$txt1073 = findtekst('1073|Saldo', $sprog_id);
	print "<tr><td>$txt1073</td><td align=\"right\">$saldo</td></tr>\n";
	print "<tr><td colspan=\"2\"><br></td></tr>";
	print "<tr><td><b>".findtekst('2567|Indbetaling', $sprog_id)."</b>";
	if ($status < 3) {
		$txt2568 = findtekst('2568|Det beløb, der skal indsættes på kontoen', $sprog_id);
		print " - $txt2568!</td><td rowspan=\"2\" align=\"right\">";
		print "<input class=\"inputbox\" type=\"text\" style=\"width:80px;text-align:right;font-size:$ifs;background-color:$color\" ";
		print "name=\"indbetaling\" value=\"$indbetaling\"></td></tr>\n";
		$txt2569 = findtekst('2569|Ved udbetaling skal beløbet være negativt', $sprog_id);
		print "<td> $txt2569!</td></tr>";
	} else {
		print "</td><td align=\"right\">$indbetaling</td></tr>\n";
	}
	if ($status < 3) {
		print "<tr><td colspan=\"2\"><br></td></tr>";
		$txt1265 = findtekst('1265|Betalt', $sprog_id);
		$txt2570 = findtekst('2570|Det beløb der betales f.eks. hvis der betales', $sprog_id);
		$txt2571 = findtekst('2571|med kort og kunden samtidig vil hæve kontant', $sprog_id);
		print "<tr><td><b>$txt1265</b> - $txt2570</td></tr><tr><td>$txt2571.</td>";
		print "<td rowspan=\"3\" valign=\"top\" align=\"right\">";
		if (!$modtaget && $indbetaling && $fokus == 'modtaget') {
			$placeholder = "placeholder=\"$betalt\"";
		} else
			$placeholder = NULL;
		print "<input class=\"inputbox\" $placeholder type=\"text\" style=\"width:80px;text-align:right\" name=\"modtaget\" value=\"$modtaget\"></td></tr>\n";
		$txt2572 = findtekst('2572|Feltet kan efterlades tomt for ind-/udbetaling på beløb', $sprog_id);
		$txt2573 = findtekst('2573|Ved udbetaling <b>skal</b> feltet efterlades tomt', $sprog_id);
		print "<tr><td>$txt2572.</td></tr>";
		print "<tr><td>$txt2573!</td></tr>";
	} else
		print "<tr><td>Betalt</td><td align=\"right\">$modtaget</td></tr>\n";
	print "<tr><td colspan=\"2\"><br></td></tr>";
	print "<tr><td>".findtekst('2298|Ny saldo', $sprog_id)."</td><td align=\"right\">$ny_saldo</td></tr>\n";
	print "<tr><td>".findtekst('2296|Retur', $sprog_id)."</td><td align=\"right\">$retur</td></tr>\n";
	print "<td colspan=\"6\"><input STYLE=\"width: 100%;height: 0.01em;\" type=submit name=\"OK\" value=\"\"></td></tr>\n";
} # function indbetaling


function opdater_konto($konto_id, $kontonr, $id, $o_art = 'PO') {
	#Opdaterer kontoinformation på ordren
	global $baseCurrency, $db, $kasse;
	global $kundeordnr;

	if (!$id || $id == 0)
		$id = opret_posordre(0, $kasse);
	$konto_id *= 1;
	$kontonr *= 1;
	$r = db_fetch_array(db_select("select status from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	$status = $r['status'];
	if ($status < 3) {
		# In supplier lookup mode (KO) only accept creditor accounts
		if ($konto_id) {
			$art_filter = ($o_art == 'KO') ? " and art = 'K'" : "";
			$r = db_fetch_array(db_select("select * from adresser where id = '$konto_id'$art_filter", __FILE__ . " linje " . __LINE__));
		} else {
			$adr_art = ($o_art == 'KO') ? 'K' : 'D';
			$r = db_fetch_array(db_select("select * from adresser where kontonr = '$kontonr' and art = '$adr_art'", __FILE__ . " linje " . __LINE__));
		}
		if (!$r || !$r['id']) {
			return ($id); # unknown or wrong-art account: leave the order untouched
		}
		$konto_id = $r['id'];
		if ($r['lukket']) {
			$betalingsbet = 'Kontant';
			$betalingsdage = '0';
		} else {
			($r['betalingsbet']) ? $betalingsbet = $r['betalingsbet'] : $betalingsbet = 'Kontant';
			$betalingsdage = (int) $r['betalingsdage'];
		}
		$konto_id *= 1;
		$qtxt = "update ordrer set konto_id='$konto_id', kontonr='$r[kontonr]',firmanavn='" . db_escape_string($r['firmanavn']) . "',";
		$qtxt .= "addr1='" . db_escape_string($r['addr1']) . "',addr2='" . db_escape_string($r['addr2']) . "',postnr='" . db_escape_string($r['postnr']) . "',";
		$qtxt .= "bynavn='" . db_escape_string($r['bynavn']) . "',land='" . db_escape_string($r['land']) . "',";
		$qtxt .= "betalingsdage='$betalingsdage',betalingsbet='$betalingsbet',cvrnr='" . db_escape_string($r['cvrnr']) . "',";
		$qtxt .= "ean='" . db_escape_string($r['ean']) . "',institution='" . db_escape_string($r['institution']) . "',";
		$qtxt .= "email='" . db_escape_string($r['email']) . "',kontakt='" . db_escape_string($r['kontakt']) . "',art='PO',valuta='$baseCurrency',valutakurs='100' ";
		$qtxt .= "where id = '$id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
	return ($id);
} # endfunc opdater_konto()


function find_kasse($kasse)
{
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	global $afd, $db, $id, $regnaar, $sprog_id;

	$id = (int)$id;

	if ($kasse != "?" && isset($_COOKIE['saldi_pos'])) {
		$kasse = stripslashes($_COOKIE['saldi_pos']);
		$qtxt = "select * from grupper where art = 'POS' and kodenr='1' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($kasse > $r['box1'])
			$kasse = '?';
		else
			return ($kasse);
	}
	if (!$kasse || $kasse == "?") {
		print "<form name=pos_ordre action=\"pos_ordre.php?{$posNavigationQuery}kasse=opdat&del_bord=$del_bord&id=$id\" method=\"post\" autocomplete=\"off\">\n";
		$qtxt = "select * from grupper where art = 'POS' and kodenr='1' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$kasseantal = (int) $r['box1'];
		$afd = explode(chr(9), $r['box3']);
		if ($id) {
			$r = db_fetch_array(db_select("select felt_5,afd from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
			$nuv_kasse = $r['felt_5'];
			$nuv_afd = $r['afd'];
		} elseif (isset($_COOKIE['saldi_pos'])) {
			$nuv_kasse = stripslashes($_COOKIE['saldi_pos']);
		}
		if (!$nuv_kasse)
			$nuv_kasse = 1;
		#		(isset($_COOKIE['saldi_pfs']))?$pfs=$_COOKIE['saldi_pfs']:$pfs=10;

		$afd_nr = $afd_navn = array();
		if ($kasseantal) {
			$x = 0;
			$q = db_select("select * from grupper where art = 'AFD' order by kodenr", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$afd_nr[$x] = $r['kodenr'];
				$afd_navn[$x] = $r['beskrivelse'];
				$x++;
			}
		}
		if (!$afd[0])
			$afd[0] = 1;

		$stil = find_stil('select', 2, 1);
		print "<center><table><tbody>";
		#		print "<tr><td title='".findtekst(766,$sprog_id)."'>".findtekst(765,$sprog_id)."</td>";
#		print "<td><input class='inputbox' type='text' style='text-align:right;font-size:$ifs;width:25px' name='pfs' value='$pfs'></td></tr>";
	if ($db == 'pos_73') {
		for ($x = 0; $x < count($afd); $x++) {
			$kasse = $x + 1;
			print "<tr><td><input type = 'submit' style = 'width:200px;height:50px;' name = 'kasse' value='$kasse'></td></tr>";
		}
	}	else {
			print "<tr><td>" . findtekst('2253|Vælg kasse', $sprog_id) . "</td><td><SELECT $stil NAME=\"kasse\">\n";
			for ($x = 0; $x < count($afd); $x++) {
				$kasse = $x + 1;
				if (!count($afd_nr) && $kasse == $nuv_kasse)
					print "<option value=\"$kasse\">$kasse</option>\n";
				for ($y = 0; $y < count($afd_nr); $y++) {
					if ($kasse == $nuv_kasse && $afd[$x] == $afd_nr[$y])
						print "<option value=\"$kasse\">$kasse: $afd_navn[$y]</option>\n";
				}
			}
			for ($x = 0; $x < count($afd); $x++) {
				$kasse = $x + 1;
				if (!count($afd_nr) && $kasse != $nuv_kasse)
					print "<option value=\"$kasse\">$kasse: $afd_navn[$y]</option>\n";
				for ($y = 0; $y < count($afd_nr); $y++) {
					if ($kasse != $nuv_kasse && $afd[$x] == $afd_nr[$y])
						print "<option value=\"$kasse\">$kasse: $afd_navn[$y]</option>\n";
				}
			}
			print "</SELECT></td></tr>\n";
}
		/*
				if (!$kasse || $kasse=="?") {
					  print "<form name=pos_ordre action=\"pos_ordre.php?kasse=opdat&del_bord=$del_bord\" method=\"post\" autocomplete=\"off\">\n";
					  $r=db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'",__FILE__ . " linje " . __LINE__));
					  $kasseantal=$r['box1']*1;
					  $afd=explode(chr(9),$r['box3']);
					  if ($kasseantal) {
						  $x=0;
						  $q = db_select("select * from grupper where art = 'AFD' order by kodenr",__FILE__ . " linje " . __LINE__);
						  while ($r = db_fetch_array($q)) {
							  $afdnr[$x]=$r['kodenr'];
							  $afdnavn[$x]=$r['beskrivelse'];
							  $x++;
						  }
					  }
					  if ($id) {
						  $r=db_fetch_array(db_select("select felt_5,afd from ordrer where id = '$id'",__FILE__ . " linje " . __LINE__));
						  $nuv_kasse=$r['felt_5'];
						  $nuv_afd=$r['afd'];
			  #cho "Kasse $nuv_kasse $nuv_afd<br>";
					  } elseif (isset($_COOKIE['saldi_pos'])) {
						  $nuv_kasse=stripslashes($_COOKIE['saldi_pos']);
					  }
					  if (!$nuv_kasse) $nuv_kasse=1;

					  $stil=find_stil('select',2,1);
					  print "V&aelig;lg kasse<SELECT $stil NAME=\"kasse\">\n";
			  #		if (count($afd)) {
						  for($y=0;$y<count($afdnr);$y++) {
							  if ($nuv_kasse==$afdnr[$y]) $afd_navn=$afdnavn[$y];
						  }
						  print	"<option value=\"$nuv_kasse\">$nuv_kasse $afd_navn</option>\n";
						  for($x=1;$x<=count($afd);$x++) {
			  #cho "X $x<br>";
							  for($y=0;$y<count($afdnr);$y++) {
								  if ($afd[$x-1]==$afdnr[$y]) $afd_navn=$afdnavn[$y];
							  }
							  if ($nuv_kasse!=$afd[$x-1])	print	"<option value=\"$x\">$x $afd_navn</option>\n";
						  }
			  #		} else {
			  #			if ($nuv_kasse) print print	"<option value=\"$nuv_kasse\">$nuv_kasse</option>\n";
			  #			for($x=1;$x<=count($kasseantal);$x++) {
			  #				if ($nuv_kasse!=$x)	print	"<option value=\"$x\">$x</option>\n";
			  #			}
			  #		}
					  print "</SELECT></td>\n";;
			  */
		$stil = find_stil('knap', 1, 3);
		print "<tr><td colspan='2'><hr></td></tr>\n";
		print "<tr><td colspan='2' align='center'><INPUT TYPE=\"submit\" style=\"width:100%\" NAME=\"submit\" VALUE=\"OK\"></td></tr>\n";
		print "</tbody></table>";
		print "</form>\n";
	}
	exit;
}

function fejl($id, $fejltekst)
{

	alert($fejltekst);
	print "<meta http-equiv=\"refresh\" content=\"0;URL=$php_self\">\n";

}

/**
 * Closes out a POS cash-drawer count for $kasse: posts the day's pending orders via bogfor_nu(),
 * then records cash/card/account totals to the report table.
 *
 * @param int $kasse Cash register (kasse) number being closed.
 * @param string $regnstart Start of the active fiscal year. Sales dated before it are not posted (SST-1116).
 * @param int $reportNumber Report batch number this closing is filed under.
 * @param string|null $cashCountSignature Optional signature for cash count verification.
 * @param bool $requireCashCountSignature Whether a cash count signature is required.
 * 
 * @return bool False when the cash count changed; true after posting. */
function posbogfor($kasse, $regnstart, $reportNumber, $cashCountSignature = null, $requireCashCountSignature = false)
{
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	global $afd;
	global $baseCurrency,$bruger_id, $brugernavn;
	global $db, $db_type;
	global $regnaar, $reportNumber;
	global $vis_saet;
	global $tracelog;

	include_once(__DIR__ . '/pos_ordre_includes/boxCountMethods/cashCountSnapshot.php');
	# 20261119 p1-pos-close-R1: a close that posts a sale from an earlier fiscal year carries it into the active year's
	# opening balances. It takes the carry's lock before its transaction, so its REPEATABLE READ snapshot is taken after
	# any other carry (a journal posted into last year, Gem on a year card, a new fiscal year, another till's close) has
	# committed, and no other carry commits before this close has. A close of the active year only takes no lock.
	# The close catches a refused lock itself (true), so the clerk is asked to approve the count again.
	include_once(__DIR__ . '/pos_ordre_includes/boxCountMethods/posSaleFiscalYear.php');
	include_once(__DIR__ . '/../includes/updateFollowingOpeningBalances.php');
	$carryLocked = false;
	if (posCloseCarries($kasse, $vis_saet, $regnstart)) { # 20261209 SST-1116 Only the dates the close posts (fakturadate >= regnstart), so an old open sale takes no lock.
		try {
			openingCarryLockBeforeTransaction(true);
			$carryLocked = true;
		} catch (OpeningCarryConflict $e) {
			error_log('Saldi POS day close: ' . $e->getMessage());
			$txt = "Kasseoptællingen er ikke bogført. Kasse " . (int) $kasse . ": " . posOpeningCarryConflictText() . "\nIntet er bogført. Godkend kasseoptællingen igen.";
			echo "<br>Svar " . nl2br(posTextHtml($txt)) . "<br>\n";
			print "<script>alert(" . json_encode(posTextUtf8($txt), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");</script>\n";
			exit;
		}
	}
	if (!beginCashCountPosting($kasse, $baseCurrency, $cashCountSignature, $db_type, $requireCashCountSignature)) {
		openingCarryUnlock();
		return false;
	}

	$kasse = (int)$kasse;
	$regnstart = db_escape_string($regnstart);
	$qtxt = "insert into pos_events (ev_type,ev_time,cash_register_id,employee_id,order_id,file,line) ";
	$qtxt .= "values ('13009','" . date('U') . "','$kasse','" . (int)$bruger_id . "','0','" . __FILE__ . "','" . __LINE__ . "')";
	db_modify($qtxt, __FILE__ . ' line ' . __LINE__);
	$dd = date("Y-m-d");
	$logtime = date("H:i:s");
	$udtages = if_isset($_POST['udtages']);
	$kassediff = if_isset($_POST['kassediff']);
	$kassediff = afrund($kassediff, 2);
	if ($udtages) {
		$udtages = (float) usdecimal($udtages, 2);
	}
	$valuta = if_isset($_POST['valuta'], array());
	$ValutaUdtages = if_isset($_POST['ValutaUdtages']);
	$ValutaKasseDiff = if_isset($_POST['ValutaKasseDiff']);
	$ValutaTilgang = if_isset($_POST['ValutaTilgang']);
	$settleCommission = if_isset($_POST['settleCommission']);
	$createPayList = if_isset($_POST['createPayList']);
	for ($x = 0; $x < count($valuta); $x++) {
		$ValutaUdtages[$x] = (float) usdecimal($ValutaUdtages[$x], 2);
		// The count form posts these as plain decimal numbers (kasseoptalling()): keep the cents.
		$ValutaKasseDiff[$x] = (float) $ValutaKasseDiff[$x];
		$ValutaTilgang[$x] = (float) $ValutaTilgang[$x];
	}
	$qtxt = "select var_value from settings where var_name = 'change_cardvalue'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$change_cardvalue = $r['var_value'];

	$qtxt = "select id,var_value from settings where var_name = 'commissionAccountUsed' and var_grp = 'items'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$commissionAccountUsed = $r['var_value'];
	$qtxt = "select id,var_value from settings where var_name = 'commissionAccountNew' and var_grp = 'items'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$commissionAccountNew = $r['var_value'];

	$qtxt = "select id,var_value from settings where var_name = 'customerCommissionAccountNew' and var_grp = 'items'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$customerCommissionAccountNewId = $r['id'];
	$customerCommissionAccountNew = $r['var_value'];

	$qtxt = "select id,var_value from settings where var_name = 'customerCommissionAccountUsed' and var_grp = 'items'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$customerCommissionAccountUsedId = $r['id'];
	$customerCommissionAccountUsed = $r['var_value'];

	$qtxt = "select id,var_value from settings where var_name = 'ownCommissionAccountNew' and var_grp = 'items'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$ownCommissionAccountNewId = $r['id'];
	$ownCommissionAccountNew = $r['var_value'];

	$qtxt = "select id,var_value from settings where var_name = 'ownCommissionAccountUsed' and var_grp = 'items'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$ownCommissionAccountUsedId = $r['id'];
	$ownCommissionAccountUsed = $r['var_value'];

	$r = db_fetch_array(db_select("select ansat_id from brugere where brugernavn = '$brugernavn'", __FILE__ . " linje " . __LINE__));
	$ansat_id = (int) $r['ansat_id'];

	$r = db_fetch_array(db_select("select box2,box3 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$kassekonti = explode(chr(9), $r['box2']);
	$kassekonto = $kassekonti[$kasse - 1];
	$afdelinger = explode(chr(9), $r['box3']);
	$afd = (int) $afdelinger[$kasse - 1];

	# --> 20140709
	$r = db_fetch_array(db_select("select box8,box9 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$mellemkonti = explode(chr(9), $r['box8']);
	$mellemkonto = $mellemkonti[$kasse - 1];
	$diffkonti = explode(chr(9), $r['box9']);
	$diffkonto = $diffkonti[$kasse - 1];
	# <-- 20140709
	$diffVatAccount = $diffVatRate = 0;

	if ($diffkonto) {
		$qtxt = "select moms from kontoplan where kontonr = '$diffkonto' and regnskabsaar = '$regnaar'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			if ($tmp = trim($r['moms'])) { # f.eks S3
				$tmp1 = substr($tmp, 0, 1) . 'M'; #f.eks 3
				$tmp2 = substr($tmp, 1); #f.eks 3
				$qtxt = "select box1,box2 from grupper where art = '$tmp1' and kodenr = '$tmp2'";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r2['box1']) {
					$diffVatAccount = (int) $r2['box1'];
				}
				if ($r2['box2']) {
					$diffVatRate = (int) $r2['box2'];
				}
			}
		}
	}
	$x = 0;
	$fakturadate = array();
	$qtxt = "select distinct(fakturadate) as fakturadate from ordrer where felt_5='$kasse' ";
	if ($vis_saet) {
		$qtxt .= "and (art = 'PO' or art like 'D%') and status='3' ";
	}
	else {
		# 20261117 A sale on account counts too: its date was only listed when the same day had a cash sale.
		$qtxt .= "and art = 'PO' and status='3' ";
	}
	# 20261209 SST-1116 Lower bound at regnstart again: a sale from an earlier fiscal year is not posted into that year.
	$qtxt .= "and fakturadate >= '$regnstart' order by fakturadate";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($r['fakturadate']) {
			$fakturadate[$x] = $r['fakturadate'];
			$x++;
		}
	}
	# 20261117 Every listed date is checked before anything is posted. A date before regnstart is posted in the fiscal
	# year it belongs to. Nothing is posted and the count is refused with a message when the period of a date is locked
	# (moms_periode_luk, also in the active year), when the year of a date is closed for posting, or when a year between
	# it and the active year is missing or deleted (posResultCarryRefusal()).
	# 20261119 The year's result is no reason to refuse (owner's decision 19 Nov 2026): without a Sideskift account the
	# carry puts it on the status account after the Resultat account (6940), and where it has no account at all the close
	# goes through with a warning (posCarryOpeningBalances() below).
	# 20261118 The fiscal year of a date is posSaleFiscalYear(), which findBoxSale() uses to count the same sales. A date
	# in a deleted fiscal year or in no fiscal year (for example a test sale before the first year) does not stop the
	# close (owner's decision 18 Nov 2026): its sales are not posted, keep status 3, and are listed in a warning.
	# 20261119 With $retry the reason is another session's carry, not something to correct (p1-pos-close-R1).
	$refuse = function ($reasons, $retry = false) use ($kasse) {
		transaktion('rollback');
		openingCarryUnlock();
		$txt = "Kasseoptællingen er ikke bogført. Kasse $kasse har ikke-bogførte salg, som ikke kan bogføres nu:\n";
		$txt.= implode("\n", $reasons) . ($retry ? "\nIntet er bogført. Godkend kasseoptællingen igen." : "\nRet forholdet, og godkend kasseoptællingen igen.");
		echo "<br>Svar " . nl2br(posTextHtml($txt)) . "<br>\n";
		print "<script>alert(" . json_encode(posTextUtf8($txt), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");</script>\n";
		exit;
	};
	$activeYear = $regnaar;
	$fiscalYears = posFiscalYears();
	$postYear = $refused = $noYearDates = array();
	$listedDates = $fakturadate;
	$fakturadate = array();
	foreach ($listedDates as $listedDate) {
		$saleYear = posSaleFiscalYear($listedDate);
		if (!$saleYear) {
			$noYearDates[] = $listedDate;
			continue;
		}
		$x = count($fakturadate);
		$fakturadate[$x] = $listedDate;
		$postYear[$x] = $saleYear;
		$saleDate = date('d-m-Y', strtotime($listedDate));
		if (function_exists('check_periode_luk') && ($periodErr = check_periode_luk($listedDate))) {
			$refused[] = "$saleDate: $periodErr";
			continue;
		}
		if ($saleYear == $activeYear) {
			continue;
		}
		if (trim((string) $fiscalYears[$saleYear]['box5']) != 'on') {
			$fyName = trim((string) $fiscalYears[$saleYear]['beskrivelse']) ?: $saleYear;
			$refused[] = "$saleDate: regnskabsåret $fyName er lukket for bogføring.";
			continue;
		}
		if ($carryRefusal = posResultCarryRefusal($saleYear, $activeYear, $fiscalYears)) {
			$refused[] = "$saleDate: $carryRefusal";
		}
	}
	if ($refused) {
		$refuse($refused);
	}
	# 20261119 p1-pos-close-R1: a sale from an earlier fiscal year that was not there when the close checked before its
	# transaction (made or redated meanwhile) is not carried without the lock: nothing is posted, and approved again the
	# close takes the lock first.
	if (!$carryLocked && ($lateDates = array_keys(array_diff($postYear, array($activeYear))))) {
		$refuse(array(implode(', ', array_map(function ($x) use ($fakturadate) {
			return date('d-m-Y', strtotime($fakturadate[$x]));
		}, $lateDates)) . ": " . posLateEarlierYearSaleText()), true);
	}
	# 20261118 The rows this close posts get transaktioner ids above this one (see posAccountsOutsideChart() below).
	$r = db_fetch_array(db_select("select max(id) as id from transaktioner", __FILE__ . " linje " . __LINE__));
	$firstTransId = (int) $r['id'];
	# 20261118 The sales of the dates without a fiscal year, listed for the bookkeeper after the close is committed.
	$noYearWarning = '';
	if ($noYearDates) {
		$qtxt = "select fakturanr, fakturadate, sum, moms from ordrer where felt_5='$kasse' and status='3' ";
		$qtxt.= "and (art = 'PO'" . (($vis_saet) ? " or art like 'D%'" : "") . ") ";
		$qtxt.= "and fakturadate in ('" . implode("','", array_map('db_escape_string', $noYearDates)) . "') order by fakturadate, id";
		$noYearWarning = "Kasse $kasse har salg, som ikke er bogført, fordi regnskabsåret for salgsdatoen er slettet eller ikke findes. ";
		$noYearWarning.= "De er ikke talt med i kassens forventede beløb og står fortsat som ikke bogført. Giv bogholderen denne liste:";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$noYearWarning.= "\n" . date('d-m-Y', strtotime($r['fakturadate'])) . ", bon " . $r['fakturanr'] . ": ";
			$noYearWarning.= dkdecimal($r['sum'] + $r['moms'], 2) . ", kasse $kasse";
		}
	}

	for ($x = 0; $x < count($fakturadate); $x++) {
		$y = 0;
		$betaling[$x] = array();
		$qtxt = "select distinct COALESCE(pos_betalinger.betalingstype, ordrer.felt_1) as betaling ";
		$qtxt.= "from ordrer left join pos_betalinger on ordrer.id = pos_betalinger.ordre_id where ";
		$qtxt.= "ordrer.felt_5='$kasse' and ordrer.status='3' and ordrer.fakturadate = '$fakturadate[$x]' ";
		$qtxt.= "order by betaling";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['betaling']) {
				$betaling[$x][$y] = $r['betaling'];
				$y++;
			}
		}
	}#xit;	

	$x = 0;
	$k = $kasse - 1;
	for ($x = 0; $x < count($valuta); $x++) {
		$r = db_fetch_array(db_select("select * from grupper where art = 'VK' and box1 = '$valuta[$x]'", __FILE__ . " linje " . __LINE__));
		// Decision 22: as findBoxSale(), the settings row VK/till_account_<currency> of the till first, the box4 list
		// only while none is stored ('1' in box4 is the "used in the till" flag, not an account).
		$tmp = (trim((string) $r['box4']) === '1') ? array() : explode(chr(9), (string) $r['box4']);
		$ValutaKonti[$x] = $tmp[$k] ?? '';
		$tillAccount = trim((string) get_settings_value('till_account_' . db_escape_string(trim((string) $r['box1'])), 'VK', '', NULL, (int) $kasse));
		if ($tillAccount !== '') $ValutaKonti[$x] = $tillAccount;
		$tmp = explode(chr(9), $r['box5']);
		$ValutaMlKonti[$x] = $tmp[$k];
		$tmp = explode(chr(9), $r['box6']);
		$ValutaDifKonti[$x] = $tmp[$k];
		$kodenr = $r['kodenr'];
		$r2 = db_fetch_array(db_select("select kurs from valuta where gruppe = '$kodenr' and valdate <= '$dd' order by valdate desc limit 1", __FILE__ . " linje " . __LINE__));
		$valutakurs[$x] = $r2['kurs'];
		// Posted in the base currency, rounded to whole cents.
		$ValutaUdtages[$x] = afrund($ValutaUdtages[$x] * $valutakurs[$x] / 100, 2);
		$ValutaKasseDiff[$x] = afrund($ValutaKasseDiff[$x] * $valutakurs[$x] / 100, 2);
		$ValutaTilgang[$x] = afrund($ValutaTilgang[$x] * $valutakurs[$x] / 100, 2);
		$ValutaDiffVatAccount[$x] = $ValutaDiffVatRate[$x] = 0;
		if ($ValutaDifKonti[$x]) {
			$qtxt = "select moms from kontoplan where kontonr = '$ValutaDifKonti[$x]' and regnskabsaar = '$regnaar'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				if ($tmp = trim($r['moms'])) { # f.eks S3
					$tmp = substr($tmp, 1); #f.eks 3
					$qtxt = "select box1,box2 from grupper where art = 'SM' and kodenr = '$tmp'";
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if ($r2['box1']) {
						$ValutaDiffVatAccount[$x] = (int) $r2['box1'];
					}
					if ($r2['box2']) {
						$ValutaDiffVatRate[$x] = (int) $r2['box2'];
					}
				}
			}
		}
	}
	$x = count($valuta);
	$valuta[$x] = $baseCurrency;
	$qtxt = "update pos_betalinger set valuta = '$baseCurrency' where valuta is NULL or valuta = ''";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	#20161010
/*
	$k=0;
	$qtxt="select id from adresser where art='K'";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)){
		$kr_id[$k]=$r['id'];
		$k++;
	}
*/

	$ko_id = NULL; #Salg på konto
	$koYear = array();
	include_once(__DIR__ . '/pos_ordre_includes/boxCountMethods/findBoxSale.php');
	include_once(__DIR__ . '/pos_ordre_includes/boxCountMethods/assignCashReport.php');
	$cashReportOrderIds = array();
	foreach (array_unique($valuta) as $cashReportCurrency) {
		findBoxSale($kasse, 0, $cashReportCurrency, $currencyOrderIds);
		$cashReportOrderIds = array_merge($cashReportOrderIds, $currencyOrderIds);
	}
	// $qtxt = "insert into pos_events (ev_type,ev_time,cash_register_id,employee_id,order_id,file,line) "; #20240227
	// $qtxt.= "values ";
	// $qtxt.= "('13009','". date('U') ."','$kasse','$bruger_id','0','".__file__."','".__line__."')";
	// db_modify ($qtxt,__FILE__ . " linje " . __LINE__);
	$dd = date("Y-m-d");
	$qtxt = "select max(report_number) as repno from report";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$reportNumber = $r['repno'] + 1;
	$qtxt = "insert into report (date,type,description,count,total,report_number) ";
	$qtxt.= "values ('$dd','Head line','Cash count, box $kasse','0','0','$reportNumber')";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	assignCashReport($cashReportOrderIds, $reportNumber);
	if (count($fakturadate) && (($ownCommissionAccountNew) || ($ownCommissionAccountUsed))) {
		# 20261118 moveToOwnAccount.php reclassifies the commission of the status 3 sales dated within $fakturadate in
		# $regnaar, dated $commissionDate or else today. The dates of the active year are settled together as of today,
		# as before. A date in an earlier fiscal year is settled on its own, dated that date in that year, so the
		# commission is moved in the year and VAT period its sale is posted in.
		$closeDates = $fakturadate;
		$commissionRuns = array();
		foreach ($closeDates as $x => $closeDate) {
			$commissionRuns[($postYear[$x] == $activeYear) ? 'active' : $closeDate][] = $x;
		}
		foreach ($commissionRuns as $commissionRun) {
			$fakturadate = array();
			foreach ($commissionRun as $x) {
				$fakturadate[] = $closeDates[$x];
			}
			$commissionDate = null;
			if ($postYear[$commissionRun[0]] != $activeYear) {
				$regnaar = $postYear[$commissionRun[0]];
				$commissionDate = $fakturadate[0];
			}
			include(__DIR__ . '/pos_ordre_includes/settleCommission/moveToOwnAccount.php');
			$regnaar = $activeYear;
		}
		$fakturadate = $closeDates;
	}
	if (($settleCommission || $createPayList) && (($customerCommissionAccountNew && $commissionAccountNew) || ($customerCommissionAccountUsed && $commissionAccountUsed))) {
		include(__DIR__ . '/pos_ordre_includes/settleCommission/moveToCustomerAccount.php');
	}
	for ($z = 0; $z < count($valuta); $z++) { #201606132 Flyttet fra nederst (af de 3 for løkker) til øverst"
		for ($x = 0; $x < count($fakturadate); $x++) {
			for ($y = 0; $y < count($betaling[$x]); $y++) {
				$id = $kto_id = NULL;
				$k = 0;

				$qtxt = "select ordrer.id, ordrer.konto_id from ordrer ";
				$qtxt .= "left join pos_betalinger on ordrer.id = pos_betalinger.ordre_id ";
				$qtxt .= "where ordrer.felt_5='$kasse' ";
				$qtxt .= "and ordrer.fakturadate='$fakturadate[$x]' ";
				$qtxt .= "and COALESCE(pos_betalinger.betalingstype, ordrer.felt_1) = '" . $betaling[$x][$y] . "' ";
				$qtxt .= "and COALESCE(pos_betalinger.valuta, ordrer.valuta) = '$valuta[$z]' and ordrer.status='3'";
				if (strtolower($betaling[$x][$y]) != 'konto') {
					# 20261117 A sale with a Konto part is posted on its own below, with its receivable, and only there.
					$qtxt .= " and not exists (select 1 from pos_betalinger kp where kp.ordre_id = ordrer.id and lower(kp.betalingstype) = 'konto')";
				}
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					if (strtolower($betaling[$x][$y]) == 'konto') {
						#						($id)?$id.=",".$r['id']:$id=$r['id'];
						if (!in_array($r['id'], explode(',', (string) $ko_id))) { # 20261117 once, also with two Konto parts
							($ko_id) ? $ko_id .= "," . $r['id'] : $ko_id = $r['id']; # salg på konto
							$koYear[$r['id']] = $postYear[$x];
						}
					} else {
						($id) ? $id .= "," . $r['id'] : $id = $r['id'];
						($kto_id) ? $kto_id .= "," . $r['konto_id'] : $kto_id = $r['konto_id'];
					}
					#					$oid[$k]=$r['id'];
#					$kto_id[$k]=$r['konto_id'];
#					$k++;
				}
				$qtxt = "select box9 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($id) {
					#				$svar='OK';
					$regnaar = $postYear[$x]; # 20261117 posted in the fiscal year of the sale date
					$svar = bogfor_nu("$id", "Dagsafslutning");
					$regnaar = $activeYear;
					if ($svar == 'OK') {
						echo '';
					} else {
						# 20260914 CL/SZ SST-744: show bogfor_nu's actual return instead of the generic
						# uoverensstemmelse alert (findtekst 1869), which masked actionable errors like a
						# missing VAT code on a posting account; $txt1/$txt2 were assigned but never used.
						# 20260914 CL/SZ CodeRabbit: use json_encode (with HEX flags) instead of a manual
						# str_replace to embed $svar in the inline script - matches the existing pattern in
						# index/login.php and safely handles quotes/backslashes/markup in one call.
						echo "<br>Svar $svar<br>\n";
						print "<script>alert(" . jsString(array($svar)) . ");</script>\n";
						exit;
					}
				}
			} # 20160612 Flyttet fra under nedenstående blok
		} # 20160612 Flyttet fra under nedenstående blok
		if ($ko_id) {
			$k_oid = explode(',', $ko_id);
			for ($k = 0; $k < count($k_oid); $k++) {
				if ($k_oid[$k]) {
					#cho "bogfor_nu($k_oid[$k],'')<br>";
					$regnaar = $koYear[$k_oid[$k]] ?? $activeYear; # 20261117 posted in the fiscal year of the sale date
					$svar = bogfor_nu($k_oid[$k], '');
					$regnaar = $activeYear;
					if ($svar != 'OK') {
						echo $svar . "<br>";
						exit;
					}
				}
			}
			$ko_id = NULL; # 20261117 posted; not again for the next currency
		}
		if ($valuta[$z] == $baseCurrency || !$valuta[$z]) {
			if ($kassekonto && $mellemkonto && $udtages) {
				# --> 20140709
				$qtxt = "select beskrivelse from kontoplan where kontonr = '$mellemkonto' and regnskabsaar = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$mellemnavn = db_escape_string($r['beskrivelse']);
				# <-- 20140709 + *-1 ved udtages hvis < 0
				if ($udtages > 0) {
					$debet = 0;
					$kredit = $udtages;
				} else {
					$debet = $udtages * -1;
					$kredit = 0;
				}
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Overført til $mellemnavn fra kasse $kasse','$kassekonto','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Overført til $mellemnavn fra kasse $kasse','$mellemkonto','0','$kredit',";
				$qtxt.= "'$debet',0,'$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			if ($kassekonto && $diffkonto && $kassediff) {
				#$logtime=date("H:i");#20170223
				if ($diffVatRate) {
					$diffExVat = afrund($kassediff / (1 + $diffVatRate / 100), 2);
					$diffVat = $kassediff - $diffExVat;
				} else {
					$diffExVat = $kassediff;
					$diffVat = 0;
				}
				if ($kassediff > 0) {
					$debet = $kassediff;
					$kredit = 0;
				} else {
					$debet = 0;
					$kredit = $kassediff * -1;
				}
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number,moms) values ";
				$qtxt.= "('0','$dd','Kassedifference, kasse $kasse','$kassekonto','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber','0')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($diffExVat > 0) {
					$debet = 0;
					$kredit = $diffExVat;
				} else {
					$debet = $diffExVat * -1;
					$kredit = 0;
				}
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number,moms) values ";
				$qtxt.= "('0','$dd','Kassedifference, kasse $kasse','$diffkonto','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber','" . $diffVat * -1 . "')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($diffVat) {
					if ($diffVat > 0) {
						$debet = 0;
						$kredit = $diffVat;
					} else {
						$kredit = 0;
						$debet = $diffVat * -1;
					}
					$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
					$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number,moms) values ";
					$qtxt.= "('0','$dd','Kassedifference, kasse $kasse','$diffVatAccount','0','$debet','$kredit',";
					$qtxt.= "0,'$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber','0')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
		} else {
			if ($ValutaKonti[$z] && $ValutaTilgang[$z]) {
				if ($ValutaTilgang[$z] > 0) {
					$debet = $ValutaTilgang[$z];
					$kredit = 0;
				} else {
					$debet = 0;
					$kredit = $ValutaTilgang[$z] * -1;
				}
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Kassesalg $valuta[$z], kasse $kasse','$ValutaKonti[$z]','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Kassesalg $valuta[$z], kasse $kasse','$kassekonto','0','$kredit','$debet',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			if ($ValutaKonti[$z] && $ValutaMlKonti[$z] && $ValutaUdtages[$z]) {
				$r = db_fetch_array(db_select("select beskrivelse from kontoplan where kontonr = '$ValutaMlKonti[$z]' and regnskabsaar = '$regnaar'", __FILE__ . " linje " . __LINE__));
				$mellemnavn = db_escape_string($r['beskrivelse']);
				#<-- 20140709 + *-1 ved udtages hvis < 0
				if ($ValutaUdtages[$z] > 0) {
					$debet = 0;
					$kredit = $ValutaUdtages[$z];
				} else {
					$debet = $ValutaUdtages[$z] * -1;
					$kredit = 0;
				}
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Overført til $mellemnavn fra kasse $kasse','$ValutaKonti[$z]','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Overført til $mellemnavn fra kasse $kasse','$ValutaMlKonti[$z]','0','$kredit','$debet',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			# --> 20140709
			if ($ValutaKonti[$z] && $ValutaDifKonti[$z] && $ValutaKasseDiff[$z]) {
				// As the base-currency difference above: the till account takes the whole difference, the difference
				// account the amount ex VAT on the other side, and the VAT account the VAT on that same side.
				if ($ValutaDiffVatRate[$z]) {
					$ValutaDiffExVat[$z] = afrund($ValutaKasseDiff[$z] / (1 + $ValutaDiffVatRate[$z] / 100), 2);
					$ValutaDiffVat[$z] = $ValutaKasseDiff[$z] - $ValutaDiffExVat[$z];
				} else {
					$ValutaDiffExVat[$z] = $ValutaKasseDiff[$z];
					$ValutaDiffVat[$z] = 0;
				}
				if ($ValutaKasseDiff[$z] > 0) {
					$debet = $ValutaKasseDiff[$z];
					$kredit = 0;
				} else {
					$debet = 0;
					$kredit = $ValutaKasseDiff[$z] * -1;
				}
				$qtxt = "insert into transaktioner  (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number,moms) values ";
				$qtxt.= "('0','$dd','Kassedifference $valuta[$z], kasse $kasse','$ValutaKonti[$z]','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber','0')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($ValutaDiffExVat[$z] > 0) {
					$debet = 0;
					$kredit = $ValutaDiffExVat[$z];
				} else {
					$debet = $ValutaDiffExVat[$z] * -1;
					$kredit = 0;
				}
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number,moms) values ";
				$qtxt.= "('0','$dd','Kassedifference $valuta[$z], kasse $kasse','$ValutaDifKonti[$z]','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber','" . $ValutaDiffVat[$z] * -1 . "')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($ValutaDiffVat[$z]) {
					if ($ValutaDiffVat[$z] > 0) {
						$debet = 0;
						$kredit = $ValutaDiffVat[$z];
					} else {
						$debet = $ValutaDiffVat[$z] * -1;
						$kredit = 0;
					}
					$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
					$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number,moms) values ";
					$qtxt.= "('0','$dd','Kassedifference, kasse $kasse','$ValutaDiffVatAccount[$z]','0','$debet','$kredit',";
					$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber','0')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
		}

		if ($change_cardvalue && $kassekonto) {
			$diffsum = 0;
			$ny_kortsum = if_isset($_POST['ny_kortsum']);
			$kortsum = if_isset($_POST['kortsum']);
			$kortnavn = if_isset($_POST['kortnavn']);
			$kontkonto = if_isset($_POST['kontkonto']);
			for ($y = 0; $y < count($kortnavn); $y++) {
				$ny_kortsum[$y] = usdecimal($ny_kortsum[$y], 2);
				if ($diff = $ny_kortsum[$y] - $kortsum[$y]) {
					$debet = 0;
					$kredit = 0;
					($diff > 0) ? $debet = $diff : $kredit -= $diff;
					$diffsum += $diff;
					$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
					$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
					$qtxt.= "('0','$dd','Efterpost - bet.kort kasse $kasse','$kontkonto[$y]','0','$debet','$kredit',";
					$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
			if (abs(afrund($diffsum, 2)) >= 0.01) {
				$debet = 0;
				$kredit = 0;
				($diffsum > 0) ? $kredit = $diffsum : $debet -= $diffsum;
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt.= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt.= "('0','$dd','Efterpost - bet.kort kasse $kasse','$kassekonto','0','$debet','$kredit',";
				$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
		$logtime = date("U") + 60;
		$logtime = date("H:i:s", $logtime);
		$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
		$qtxt.= " kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
		$qtxt.= "('0','$dd','Kasseoptaelling,kasse $kasse','0','0','0','0',";
		$qtxt.= "'0','$afd','$dd','$logtime','','$ansat_id','0','$kasse','$reportNumber')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__); # 20161116
	}
	# 20261117 Sales posted into an earlier fiscal year change its closing balances: carry them into the following
	# years' opening balances (primo), as finans/bogfor.php does after posting a journal into an earlier year. One walk
	# from the oldest year also passes the later ones. If the walk does not reach the active year because a year is
	# missing or a status account has no account in the next year, everything is rolled back and the count is refused.
	# 20261119 If it stops because a year's result has no account in the next year's chart, the close is committed and
	# the bookkeeper gets a warning after it, as for the sales without a fiscal year (owner's decision 19 Nov 2026).
	# 20261119 The close took the carry's lock before its transaction (p1-pos-close-R1, above), so the carry reads what
	# every other carry committed and no other carry can write over it before this close commits. Should the lock still
	# be refused, or a posting into the active year (which takes no lock) have changed a row the carry writes after this
	# close's snapshot, or a deadlock end the carry (posCarryOpeningBalances() 'retry'), everything is rolled back and the
	# clerk approves the count again.
	$earlierYears = array_diff($postYear, array($activeYear));
	# 20261118 An amount on an account that is not in the chart of the year it was posted into would be left out of that
	# year's result and of the active year's opening balances: everything is rolled back and the count is refused.
	if ($earlierYears && ($outsideChart = posAccountsOutsideChart($kasse, $firstTransId, $earlierYears, $fiscalYears))) {
		$refuse($outsideChart);
	}
	$carryWarning = $tillWarning = '';
	if ($earlierYears) {
		$carry = posCarryOpeningBalances(min($earlierYears), $activeYear, $fiscalYears);
		$dates = array();
		foreach (array_keys($earlierYears) as $x) {
			$dates[] = date('d-m-Y', strtotime($fakturadate[$x]));
		}
		if ($carry['retry']) {
			$refuse(array(implode(', ', $dates) . ": " . $carry['retry']), true);
		}
		if ($carry['refusal']) {
			$refuse(array(implode(', ', $dates) . ": " . $carry['refusal']));
		}
		if ($carry['warning']) {
			$carryWarning = "Kasse $kasse har salg fra et tidligere regnskabsår, som er bogført i deres eget regnskabsår, men ikke ført til primo i det aktive regnskabsår. ";
			$carryWarning.= "Giv bogholderen denne besked:\n" . implode(', ', $dates) . ": " . $carry['warning'];
			$carryWarning.= "\nEr salgene betalt kontant, mangler beløbet i kassens primo, indtil primo er opdateret, så næste kasseoptælling kan vise det som en difference. ";
			$carryWarning.= "Bogføres en sådan difference, skal den tilbageføres, når primo er opdateret, ellers står beløbet to gange på kassekontoen.";
		}
		# 20261119 p1-pos-close-F4: the cash of an earlier year's sale is on that year's till account, and the carry takes it
		# onto that account's Overfør til. When that is not the till's account in the active year, the count misses it
		# there. The close goes through (owner's decision 19 Nov 2026) and the bookkeeper is told what to correct.
		$currencyTills = array();
		foreach ($valuta as $x => $currency) {
			if ($currency != $baseCurrency && !empty($ValutaKonti[$x])) {
				$currencyTills[$currency] = (int) $ValutaKonti[$x];
			}
		}
		if ($tillLines = posTillCarryWarnings($kasse, $firstTransId, $earlierYears, $activeYear, $fiscalYears, (int) $kassekonto, $currencyTills)) {
			$tillWarning = "Kasse $kasse har kontantsalg fra et tidligere regnskabsår, som er bogført på en kassekonto, som primo ikke fører over på kassens kassekonto i det aktive regnskabsår. ";
			$tillWarning.= "Giv bogholderen denne besked:\n" . implode("\n", $tillLines);
			$tillWarning.= "\nIndtil det er rettet, mangler beløbet på kassens kassekonto, så næste kasseoptælling kan vise det som en difference. ";
			$tillWarning.= "Bogføres en sådan difference, skal den tilbageføres, når det er rettet, ellers står beløbet to gange.";
		}
	}
	#	transaktion('rollback');
	$qtxt = "insert into pos_events (ev_type,ev_time,cash_register_id,employee_id,order_id,file,line) ";
	$qtxt.= "values ";
	$qtxt.= "('13006','" . date('U') . "','$kasse','$bruger_id','0','" . __FILE__ . "','" . __LINE__ . "')";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	transaktion('commit');
	openingCarryUnlock(); # 20261119 p1-pos-close-R1: the carry's lock, when the close took it
	# <-- 20140709
	setcookie("saldi_kasseoptael", NULL, time() - 10); #20200112
	# 20261118 The count is posted; the sales without a fiscal year are listed for the bookkeeper.
	# 20261119 So are the sales whose year's result could not be carried into the active year's opening balances, and the
	# till accounts of earlier years that the carry does not take onto the till's account in the active year.
	foreach (array($noYearWarning, $carryWarning, $tillWarning) as $warning) {
		if ($warning) {
			echo "<br>" . nl2br(posTextHtml($warning)) . "<br>\n";
			print "<script>alert(" . json_encode(posTextUtf8($warning), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");</script>\n";
		}
	}
	$pfnavn = "../temp/" . $db . "/kasseopg" . str_replace("-", "", $kasse) . ".txt";
	print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?{$posNavigationQuery}udskriv_kasseopg=$pfnavn&kasse=$kasse\">\n"; #20190813
	return true;
} #?id=$id&udskriv_kasseopg=$pfnavn&kasse=$kasse

function kasseoptalling( // Called from cashBalance.php
	$kasse,
	$optalt,
	$ore_10,
	$ore_20,
	$ore_50,
	$kr_1,
	$kr_2,
	$kr_5,
	$kr_10,
	$kr_20,
	$kr_50,
	$kr_100,
	$kr_200,
	$kr_500,
	$kr_1000,
	$kr_andet,
	$optval
) {
	$posNavigationQuery = nav_popup_query($_GET, $_POST);
	$ore_10 = (int) $ore_10;
	$ore_20 = (int) $ore_20;
	$ore_50 = (int) $ore_50;
	$kr_1 = (int) $kr_1;
	$kr_2 = (int) $kr_2;
	$kr_5 = (int) $kr_5;
	$kr_10 = (int) $kr_10;
	$kr_20 = (int) $kr_20;
	$kr_50 = (int) $kr_50;
	$kr_100 = (int) $kr_100;
	$kr_200 = (int) $kr_200;
	$kr_500 = (int) $kr_500;
	$kr_1000 = (int) $kr_1000;
	$kr_andet = (float) $kr_andet;

	global $baseCurrency, $bordnr, $bruger_id;
	global $db;
	global $id, $ifs;
	global $log;
	global $optalt;
	global $regnaar;
	global $sprog_id; #20210817

	$color = 0;
	$country = getCountry();
	$udtages = if_isset($_POST['udtages']);
	if ($udtages) {
		$udtages = usdecimal($udtages);
		setcookie("saldiPOSfromBox", $udtages, time() + 600);
	} else
		$udtages = if_isset($_COOKIE["saldiPOSfromBox"]);
	$optplusbyt = if_isset($_POST['optplusbyt']);
	$ny_kortsum = if_isset($_POST['ny_kortsum']);
	$tidl_optalt = if_isset($_POST['tidl_optalt']);

	$change_cardvalue = $useCommission = $comissionSetteTime = NULL;
	$qtxt = "select var_value from settings where var_name = 'change_cardvalue' limit 1";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$change_cardvalue = $r['var_value'];
	$qtxt = "select var_value from settings where var_name = 'useCommission' and var_grp = 'items'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$useCommission = $r['var_value'];
	$qtxt = "select var_value from settings where var_name = 'comissionSetteTime' and var_grp = 'items'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$comissionSetteTime = $r['var_value'];

	$commissionAccountUsed = $commissionAccountNew = $customerCommissionAccountNew = $customerCommissionAccountUsed = NULL;
	$qtxt = "select id,var_value from settings where var_name = 'commissionAccountUsed' and var_grp = 'items'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$commissionAccountUsed = $r['var_value'];
	$qtxt = "select id,var_value from settings where var_name = 'commissionAccountNew' and var_grp = 'items'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$commissionAccountNew = $r['var_value'];
	$qtxt = "select id,var_value from settings where var_name = 'customerCommissionAccountNew' and var_grp = 'items'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$customerCommissionAccountNew = $r['var_value'];
	$qtxt = "select id,var_value from settings where var_name = 'customerCommissionAccountUsed' and var_grp = 'items'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
		$customerCommissionAccountUsed = $r['var_value'];

	$qtxt = "select id from grupper where art = 'POS' and kodenr='2' and box7 != '' and fiscal_year = '$regnaar'";
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$qtxt = "select ordrer.id,ordrer.nr from ordrer,ordrelinjer where ordrer.art = 'PO' and ordrer.status < 3 and ";
		$qtxt.= "ordrer.nr >= '0' and ordrer.felt_5 = '$kasse' and ordrelinjer.ordre_id=ordrer.id and ordrelinjer.id > 0";
		$txt = '';
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		$chk = array();
		$i = 0;
		while ($r = db_fetch_array($q)) {
			if (!in_array($r['id'], $chk)) {
				$txt = $i + 1;
				$chk[$i] = $r['id'];
				$i++;
			}
		}
		if ($txt) {
			$txt = "" . findtekst(1852, $sprog_id) . ": $txt";
			print tekstboks($txt);
		}
	}
	include_once(__DIR__ . "/pos_ordre_includes/boxCountMethods/findBoxSale.php");
	include_once(__DIR__ . "/pos_ordre_includes/boxCountMethods/cashCountSnapshot.php");
	$svar = findBoxSale($kasse, $optalt, $baseCurrency);
	$cashCountSales = array($baseCurrency => $svar);
	$byttepenge = $svar[0];
	$tilgang = (float)$svar[1];
	$diff = (float)$svar[2];
	$kortantal = $svar[3];
	$kontkonto = explode(chr(9), $svar[4]);
	$kortnavn = explode(chr(9), $svar[5]);
	$kortsum = explode(chr(9), $svar[6]);
	if (!$kortsum) $kortsum = array(); 
	$kontosum = (float)$svar[7];
	($svar[10]) ? $vatRates = explode(chr(9), $svar[10]) : $vatRates = array();
	($svar[11]) ? $vatAmounts = explode(chr(9), $svar[11]) : $vatAmounts = array();
	$accountPayment = $svar[12];
	$omsatning = $tilgang + $kontosum;

	$r = db_fetch_array(db_select("select box8,box9,box14 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$mellemkonti = explode(chr(9), $r['box8']);
	$mellemkonto = $mellemkonti[$kasse - 1];
	$diffkonti = explode(chr(9), $r['box9']);
	$diffkonto = $diffkonti[$kasse - 1];
	($r['box14']) ? $udtag0 = 'on' : $udtag0 = NULL;

	$kortdiff = 0;
	if ($change_cardvalue) {
		for ($x = 0; $x < count($kortsum); $x++) {
			$ny_kortsum[$x] = usdecimal($ny_kortsum[$x], 2);
			$kortsum[$x] = (float)$kortsum[$x];
			$kortdiff += $kortsum[$x] - $ny_kortsum[$x];
		}
		$kortdiff = afrund($kortdiff, 2);
	}

	$x = 0;
	$k = $kasse - 1;
	$tmp = $valuta = array();
	$q = db_select("select * from grupper where art = 'VK' and box4 = '1' order by box1", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$valuta[$x] = $r['box1'];
		$tmp = explode(chr(9), $r['box4']);
		$ValutaKonti[$x] = $tmp[$k];
		$tmp = explode(chr(9), $r['box5']);
		$ValutaMlKonti[$x] = $tmp[$k];
		$tmp = explode(chr(9), $r['box6']);
		$ValutaDifKonti[$x] = $tmp[$k];
		$kodenr = $r['kodenr'];
		$r2 = db_fetch_array(db_select("select kurs from valuta where gruppe = '$kodenr' order by valdate desc limit 1", __FILE__ . " linje " . __LINE__));
		$valutakurs[$x] = $r2['kurs'];
		$x++;
	}

	print "<table><tbody>\n";
	print "<tr><td width='30%'>";
	print "<table><tbody>\n";
	print "<form name=\"optael\" action=\"pos_ordre.php?{$posNavigationQuery}id=$id&kasse=$kasse&kassebeholdning=on&bordnr=$bordnr\" method=\"post\" autocomplete=\"off\">\n";

	
	
	print "<input type=\"hidden\" name=\"byttepenge\" value=\"$byttepenge\">\n";
	print "<input type=\"hidden\" name=\"optalt\" value=\"$optalt\">\n";
	print "<input type=\"hidden\" name=\"tilgang\" value=\"$tilgang\">\n";
	#	print "<input type=\"hidden\" name=\"kontosalg\" value=\"$kontosalg\">\n";
	print "<input type=\"hidden\" name=\"kontosum\" value=\"$kontosum\">\n";
	for ($x = 0; $x < count($kontkonto); $x++) {
		print "<input type=\"hidden\" name=\"kontkonto[$x]\" value=\"$kontkonto[$x]\">\n";
		print "<input type=\"hidden\" name=\"kortnavn[$x]\" value=\"$kortnavn[$x]\">\n";
		print "<input type=\"hidden\" name=\"kortsum[$x]\" value=\"$kortsum[$x]\">\n";
		$omsatning += $kortsum[$x];
	}
	if (!$optalt && $_COOKIE['saldi_kasseoptael']) {
		$kr = array(0.1, 0.2, 0.5, 1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 1);
		$ot = explode(chr(9), $_COOKIE['saldi_kasseoptael']);
		for ($o = 0; $o < count($ot); $o++) {
			if (!isset($kr[$o])) $kr[$o] = 0;
			$optalt += (float) $kr[$o] * (float) $ot[$o];
		}
		$kr = $ot = NULL;
	}
	$optalt = (float)$optalt;
	$byttepenge = (float)$byttepenge;
	
	$kassediff = $optalt - ($byttepenge + $tilgang);
	$kassediff -= $kortdiff;

	if (!$optalt) {
		$optalt = $ore_10 * 0.1 + $ore_20 * 0.2 + $ore_50 * 0.5 + $kr_1 + $kr_2 * 2 + $kr_5 * 5 + $kr_10 * 10 + $kr_20 * 20 + $kr_50 * 50 + $kr_100 * 100 + $kr_200 * 200 + $kr_500 * 500 + $kr_1000 * 1000 + $kr_andet; # + $fiveRappen * 0.05 + $tenRappen * 0.1 + $twentyRappen * 0.2;
	}
	if ((!$optalt && $optalt != '0') || $optalt != $tidl_optalt) {
		($udtag0) ? $udtages = 0 : $udtages = $tilgang + $kassediff;
	}

	$forventet = $byttepenge + $tilgang + $kortdiff;
	(isset($_POST['calculate']) || (isset($_POST['optael']) && $_POST['optael'])) ? $ny_morgen = $optalt - $udtages : $ny_morgen = 0; #20200112
	// The takings counted in each foreign currency are part of the day's turnover, which specifyAmount() puts in the
	// form for the cash count report (printBoxCount.php), so they are found before it.
	$foreignSales = array();
	for ($x = 0; $x < count($valuta); $x++) {
		if ($valuta[$x]) {
			$foreignSales[$x] = findBoxSale($kasse, $optval[$x] * $valutakurs[$x] / 100, $valuta[$x]);
			if (is_array($foreignSales[$x])) $omsatning += $foreignSales[$x][1];
		}
	}
	specifyAmount($omsatning, $kassediff, $optalt, $db, $kasse, $ifs, $ore_10, $ore_20, $ore_50, $kr_1, $kr_2, $kr_5, $kr_10, $kr_20, $kr_50, $kr_100, $kr_200, $kr_500, $kr_1000, $kr_andet); #, $fiveRappen, $tenRappen, $twentyRappen
	if ($valuta[0]) {
		for ($x = 0; $x < count($valuta); $x++) {
			print "<tr><td align=\"right\">$valuta[$x]</td><td></td><td align=\"right\">";
			print "<input style=\"width:100;text-align:right;font-size:$ifs;\" name=\"optval[$x]\" value=\"" . dkdecimal($optval[$x], 2) . "\"></td></tr>\n";
			if ($log)
				file_put_contents($logfil, "$valuta[$x] $optval[$x]\n", FILE_APPEND);
		}
	}
	$pfnavn = "../temp/" . $db . "/kasseopg" . str_replace("-", "", $kasse) . ".txt";
	cashCountResult($pfnavn, $kasse, $id, $byttepenge, $ny_morgen, $tilgang, $forventet, $optalt, $kassediff, $color, $mellemkonto, $udtages);
	$logfil = "../temp/" . $db . "/kasseopg" . str_replace("-", "", $kasse) . ".log";

	for ($x = 0; $x < count($valuta); $x++) {
		if ($valuta[$x]) {
			$svar = $foreignSales[$x];
			$cashCountSales[$valuta[$x]] = $svar;
			if (is_array($svar)) { #20160824
				$byttepenge = $svar[0] * 100 / $valutakurs[$x];
				$tilgang = $svar[1] * 100 / $valutakurs[$x];
				$diff = $svar[2] * 100 / $valutakurs[$x];
				$ValutaKasseDiff[$x] = $optval[$x] - ($byttepenge + $tilgang);
				#cho "$valuta[$x] TG $tilgang Om $omsatning<br>"; 	
				print "<tr><td colspan=\"3\" align=\"center\">";
				print "<input type=\"hidden\" name=\"valuta[$x]\" value=\"$valuta[$x]\">\n";
				print "<input type=\"hidden\" name=\"ValutaKasseDiff[$x]\" value=\"$ValutaKasseDiff[$x]\">\n";
				print "<input type=\"hidden\" name=\"ValutaByttePenge[$x]\" value=\"$byttepenge\">\n";
				print "<input type=\"hidden\" name=\"ValutaTilgang[$x]\" value=\"$tilgang\">\n";
				print "<b>--- $valuta[$x] ---</b></td></tr>\n";
				print "<tr><td colspan=\"2\"><b>xMorgenbeholdning</b></td><td align=\"right\"><b>" . dkdecimal($byttepenge, 2) . "</b> $valuta[$x]</td></tr>\n";
				print "<tr><td colspan=\"2\"><b>Dagens tilgang</b></td><td align=\"right\"><b>" . dkdecimal($tilgang, 2) . "</b> $valuta[$x]</td></tr>\n";
				print "<tr><td colspan=\"2\"><b>Forventet beholdning</b></td><td align=\"right\"><b>" . dkdecimal($byttepenge + $tilgang, 2) . "</b> $valuta[$x]</td></tr>\n";
				print "<tr><td colspan=\"2\"><b>Optalt beholdning</b></td><td align=\"right\"><b>" . dkdecimal($optval[$x], 2) . "</b> $valuta[$x]</td></tr>\n";
				print "<tr><td colspan=\"2\"><b>Difference</b></td><td align=\"right\">";
				print "<b>" . dkdecimal($ValutaKasseDiff[$x], 2) . "</b> $valuta[$x]</td></tr>\n";
				file_put_contents($logfil, "Morgenbeholdning $byttepenge\n", FILE_APPEND);
				file_put_contents($logfil, "Dagens tilgang $tilgang\n", FILE_APPEND);
				file_put_contents($logfil, "Forventet beholdning " . $byttepenge + $tilgang . "\n", FILE_APPEND);
				file_put_contents($logfil, "Optalt beholdning $optalt $baseCurrency\n", FILE_APPEND);
				file_put_contents($logfil, "Difference $ValutaKasseDiff[$x]\n", FILE_APPEND);
			} else { #20160824
				print "<tr><td colspan=\"2\" align=\"center\">$svar</td></tr>\n";
			}
			if ($optalt || $optalt == '0') {
				if ($ValutaMlKonti[$x]) {
					print "<tr><td colspan=\"2\"><b>Udtages fra kasse</b></td>";
					print "<td align=\"right\">";
					print "<input type=\"text\" style=\"width:100;text-align:right;font-size:$ifs;\" name=\"ValutaUdtages[$x]\" value=\"" . dkdecimal(pos_afrund($optval[$x] - $byttepenge, '', ''), 2) . "\">";
					print "$valuta[$x]</td></tr>\n";
				} else
					($ValutaUdtages[$x] = 0);
				if ($log)
					file_put_contents($logfil, "Udtages $ValutaUdtages[$x] $valuta[$x]\n", FILE_APPEND);
			}
		}
	}
	$cashCountSignature = cashCountSignature($cashCountSales);
	print "<input type='hidden' name='cashCountSignature' value='$cashCountSignature'>\n";
#	$calcTxtArr = setCashCountText();
	if (($optalt || $optalt == '0') && isset($_POST['calculate'])) { #LN 20190219
#		if($kortdiff) {
#			$disabled='disabled';
#			$title='Der kan ikke godkendes når der er differencer på betalingskort';
#		} else {
		$disabled = NULL;
		$title = findtekst(1853, $sprog_id);
		#		}
		$acceptPrint = acceptPrint();

		if ($useCommission && (($customerCommissionAccountNew && $commissionAccountNew) || ($customerCommissionAccountUsed && $commissionAccountUsed))) {
			$commissionFromDate = $commissionToDate = $lastSettle = NULL;
			$qtxt = "select var_value as settletime from settings where var_name = 'commissionFromDate' and var_grp = 'items'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			include_once(__DIR__ . '/pos_ordre_includes/settleCommission/commissionDefaultFromDate.php');
			$defaultFromDate = commissionDefaultFromDate($kasse, $r ? $r['settletime'] : '');
			if ($defaultFromDate) {
				$lastSettle = dkdato($defaultFromDate);
			}
			$title = findtekst(1854, $sprog_id);
			if ($lastSettle)
				$title .= "\n" . findtekst(1856, $sprog_id) . ": " . $lastSettle . "";
			if (isset($_POST['commissionFromDate'])) {
				$commissionFromDate = dkdato(usdate($_POST['commissionFromDate']));
			}
			if (isset($_POST['commissionToDate'])) {
				$commissionToDate = dkdato(usdate($_POST['commissionToDate']));
			}
			if (!$commissionFromDate)
				$commissionFromDate = $lastSettle;
			if (!$commissionFromDate)
				$commissionFromDate = date("d-m-Y");
			if (strlen($commissionFromDate) == 10)
				$commissionFromDate = substr($commissionFromDate, 0, 6) . substr($commissionFromDate, -2);
			if (!$commissionToDate)
				$commissionToDate = date("d-m-y");
			$title1 = findtekst(1856, $sprog_id);
			$title2 = findtekst(1857, $sprog_id);
			$title3 = findtekst(1858, $sprog_id);
			print "<tr><td title = '$title'>";
			print "" . findtekst(1859, $sprog_id) . "</td><td title = '$title'><input type = 'checkbox' name = 'settleCommission'></td><td align = 'right'>";
			print "<span title = '$title1'>";
			print "<input type = 'text' style = 'width:62px;' name = 'commissionFromDate' value = '$commissionFromDate'>";
			print "</span> - <span title = '$title2'>";
			print "<input type = 'text' style = 'width:62px;' name = 'commissionToDate' value = '$commissionToDate'>";
			print "</span></td></tr>";
			print "<tr><td>" . findtekst(1860, $sprog_id) . "";
			print "</td><td><input type = 'checkbox' name = 'createPayList'></td>";
		} else print "<tr><td colspan = '2'><b>Z-Rapport</b></td>";
		$title = findtekst(1853, $sprog_id);
		$txt   = findtekst('555|Godkend',$sprog_id);
		print "<td align = 'right' colspan = '1' title = '$title'>";// Accept(Godkend) button
		print "<input $disabled style = 'width:135px;' type = 'submit' name = 'optael' value = '$txt' "; // Godkend button keeps 'optael' name
		print "onclick = \"javascript:return confirm('$acceptPrint')\"></td></tr>\n";
	}
	if (!count($valuta) && $tilgang != '0,00') displayLine(findtekst('370|Kontant',$sprog_id),$tilgang,$baseCurrency);
	if ($kontosum) {
		print "<tr><td colspan='2'><b>" . findtekst(592, $sprog_id) . "</b></td><td align='right'><b>" . dkdecimal($kontosum, 2) . "</b> $baseCurrency</td></tr>\n";
		if ($log)
			file_put_contents($logfil, "Konto $kontosum\n", FILE_APPEND);
	}
	setCreditCards($kontkonto, $kortnavn, $change_cardvalue, $kortsum, $ny_kortsum, $vatRates, $vatAmounts, $accountPayment, $ifs, $kortdiff, $omsatning, $log, $id);
	print "</tr></tbody></table>\n";
	exit;
}

/*
function flyt_bord($id,$bordnr,$delflyt) { #20140508
	global $brugernavn;
	global $s_id;
	global $db;

	#cho "Klik på et af nedenstående borde for at flytte gæsterne fra $bordnr:<br>\n";
	print "<a href=\"pos_ordre.php?id=$id&bordnr=$bordnr\">Fortryd</a><br>\n";
	
	$x=0;
	$optaget=array();
	$q=db_select("select id,nr from ordrer where art = 'PO' and status<'3'",__FILE__ . " linje " . __LINE__); 
	while($r=db_fetch_array($q)){
		if($r['nr'] && $r2=db_fetch_array(db_select("select id from ordrelinjer where ordre_id='$r[id]'",__FILE__ . " linje " . __LINE__))){ 
			$optaget[$x]=$r['nr'];
#cho "$r[id] Optaget $x -> $optaget[$x]<br>\n";
			$x++;
		}
	}

	$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr='2'",__FILE__ . " linje " . __LINE__)); 
	$bord=explode(chr(9),$r['box7']); #20140507
	for ($x=0;$x<count($bord);$x++){
		$tmp=$x+1;
		if (!in_array($tmp,$optaget) || $delflyt) {
			if ($delflyt) print "<a href=\"pos_ordre.php?id=$id&flyt_til=$tmp&delflyt=$delflyt\">$bord[$x]</a><br>\n";
			else print "<a href=\"pos_ordre.php?id=$id&flyt_til=$tmp\">$bord[$x]</a><br>\n";
		}
	}
	exit;
}
*/


function kundedisplay($beskrivelse, $pris, $ryd)
{
	#cho "Incl $incl_moms<br>\n";
	global $db, $fast_morgen, $kasse;
	global $printserver, $regnaar;
	global $kundedisplay;

	if (!$printserver) {
		$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$printer_ip = explode(chr(9), $r['box3']);
		$tmp = $kasse - 1;
		$printserver = $printer_ip[$tmp];
		if (!$printserver || strtolower($printserver) == 'box') {
			$printserver = kundedisplayBoxLookup();
		}
	}
	if ($printserver) {
		$params = "scrollbars=no,resizable=no,status=no,location=no,toolbar=no,menubar=no,";
		$params .= "width=100,height=100,top=1000,left=2000";
		$href = "" . ($printserver == 'android' ? "saldiprint://" : "http://$printserver") . "/kundedisplay.php?tekst=" . urlencode($beskrivelse) . "&pris=" . dkdecimal($pris, 2) . "&ryd=$ryd";
		print "<script type=\"text/javascript\">window.open('$href','','$params');</script>";
	}
}

/**
 * Looks up the customer display box's IP for this terminal on saldi.dk.
 *
 * The lookup runs whenever the customer display is updated (new sale, payment,
 * totals, quick-item buttons) while kundedisplay is on and no printserver is set
 * for the kasse. Without a timeout, a slow or unreachable saldi.dk held the POS
 * request for PHP's default_socket_timeout (60 s), which froze the screen.
 * A failed lookup is tried only once per request and logged, and the page
 * continues without the customer display.
 *
 * The 2 s limit covers the whole lookup. The http stream wrapper's own timeout
 * applies to each read, so a server that answers slowly or trickles bytes could
 * stretch it to several times that; cURL's CURLOPT_TIMEOUT_MS is a total limit.
 * Without cURL the stream fallback gives the read only the time left after
 * opening.
 *
 * @return string The box IP, or '' when the lookup failed or timed out.
 */
function kundedisplayBoxLookup()
{
	static $result = null;
	if ($result !== null) return $result;

	$result = '';
	$timeout = 2.0;
	$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
	$started = microtime(true);
	if (function_exists('curl_init')) {
		$ch = curl_init($filnavn);
		curl_setopt_array($ch, array(
			CURLOPT_RETURNTRANSFER    => true,
			CURLOPT_FAILONERROR       => true,
			CURLOPT_NOSIGNAL          => true,
			CURLOPT_CONNECTTIMEOUT_MS => (int)($timeout * 1000),
			CURLOPT_TIMEOUT_MS        => (int)($timeout * 1000),
		));
		$body = curl_exec($ch);
		curl_close($ch);
		if (is_string($body)) $result = trim(strtok($body, "\n"));
	} else {
		$context = stream_context_create(array('http' => array('timeout' => $timeout)));
		$fp = fopen($filnavn, 'r', false, $context);
		if ($fp) {
			$remaining = $timeout - (microtime(true) - $started);
			if ($remaining > 0) {
				stream_set_timeout($fp, (int)$remaining, (int)(($remaining - (int)$remaining) * 1000000));
				$line = fgets($fp);
				if ($line !== false) $result = trim($line);
			}
			fclose($fp);
		}
	}
	if ($result === '') {
		error_log(sprintf("kundedisplay: box lookup %s failed after %.1f s, customer display skipped", $filnavn, microtime(true) - $started));
	}
	return $result;
}


###############################################################

function find_stil($type, $nr, $fs) {
	global $bgcolor, $bgcolor2, $bgcolor3, $bgcolor5;
	global $db, $pfs;

	if (!$pfs)
		$pfs = 10;

	$r = db_fetch_array(db_select("select * from grupper where art='POSBUT' and kodenr='0'", __FILE__ . " linje " . __LINE__));
	$cols = $r['box2'];
	$rows = $r['box3'];
	$height = $r['box4'];
	$width = $r['box5'];
	$radius = $r['box11'];
	$fontsize = $r['box10'];
	if (!$fontsize)
		$fontsize = $height * $width / 200;
	if (!$width)
		$width = 100;
	if (!$height)
		$height = 40;
	if (!$fontsize)
		$fontsize = 25;

	if ($fs)
		$fontsize *= $fs;

	if ($nr > 1) {
		$width = $width * $nr;
		$width += $nr * 4;
	}

	if ($type == 'knap') {
		$stil = "STYLE=\"
			display: table-cell;
			moz-border-radius:" . $radius . "px;
			-webkit-border-radius:" . $radius . "px;
			width:" . $width / 10 * $pfs . "px;
			height:" . $height / 10 * $pfs . "px;
			text-align:center;
			vertical-align:middle;
			font-size:" . $fontsize / 10 * $pfs . "px; 
			color: black;
			border: 1px solid $bgcolor2;
			white-space: normal;
			background-color: $bgcolor;\"";
	} elseif ($type == 'select' || $type == 'input') {
		$stil = "STYLE=\"
			width:" . $width . "px;
			height:" . $height . "px;
			text-align:center;
			white-space: normal;
			font-size:" . $fontsize . "px;\"";
	}
	return ("$stil");
}
function aabn_skuffe($id, $kasse)
{
	global $bruger_id, $db;
	global $regnaar, $tracelog;

	$qtxt = "select box3,box4,box5,box6 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$x = $kasse - 1;
	$tmp = explode(chr(9), $r['box3']);
	$printserver = isset($tmp[$x]) ? trim($tmp[$x]) : '';
	if ($printserver == 'box' || $printserver == 'saldibox') {
		$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
		if ($fp = fopen($filnavn, 'r')) {
			$printserver = trim(fgets($fp));
			fclose($fp);
		}
	}
	$url = "://" . $_SERVER['SERVER_NAME'] . $_SERVER['PHP_SELF'];
	$url = str_replace("/debitor/pos_ordre.php", "", $url);
	if ($_SERVER['HTTPS'])
		$url = "s" . $url;
	$url = "http" . $url;
	countDrawOpening($kasse);
	// 20260902 CL/LH  L4 finding pos-day-close DEVY-4: with no print server configured for this
	// register the page used to redirect to http://localhost/saldiprint.php, which is unreachable
	// from a browser on any other machine (ERR_CONNECTION_REFUSED). Return to the POS instead.
	if (!$printserver) {
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " No printserver for box $kasse - skipping saldiprint (openDrawer)\n");
		print "<meta http-equiv=\"refresh\" content=\"0;URL=$url/debitor/pos_ordre.php\">\n";
		exit;
	}
	if ($tracelog)
		fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls $printserver/saldiprint.php (openDrawer)\n");
	print "<meta http-equiv=\"refresh\" content=\"0;URL=" . ($printserver == 'android' ? "saldiprint://" : "http://$printserver") . "/saldiprint.php?url=$url&bruger_id=$bruger_id&id=$id&skuffe=1&returside=$url/debitor/pos_ordre.php\">\n";
	exit;
}

function udskriv_kasseopg($id, $kasse, $pfnavn)
{
	global $db;
	global $bruger_id;
	global $regnaar, $tracelog;

	$bon = '';
	$fp = fopen("$pfnavn", "r");
	while ($linje = fgets($fp)) {
		$bon .= $linje;
	}
	$bon = urlencode($bon);
	$r = db_fetch_array(db_select("select box3,box4,box5,box6 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$x = $kasse - 1;
	$tmp = explode(chr(9), $r['box3']);
	$printserver = isset($tmp[$x]) ? trim($tmp[$x]) : '';
	if ($printserver == 'box' || $printserver == 'saldibox') {
		$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
		if ($fp = fopen($filnavn, 'r')) {
			$printserver = trim(fgets($fp));
			fclose($fp);
		}
	}
	$url = "://" . $_SERVER['SERVER_NAME'] . $_SERVER['PHP_SELF'];
	$url = str_replace("/debitor/pos_ordre.php", "", $url);
	if ($_SERVER['HTTPS'])
		$url = "s" . $url;
	$url = "http" . $url;
	// 20260902 CL/LH  L4 finding pos-day-close DEVY-4: the Z/X report is already persisted and
	// written to $pfnavn at this point; with no print server configured, go back to the POS
	// instead of redirecting the browser to an unreachable http://localhost/saldiprint.php.
	if (!$printserver) {
		if ($tracelog)
			fwrite($tracelog, __FILE__ . " " . __LINE__ . " No printserver for box $kasse - skipping saldiprint (kasseopg)\n");
		print "<meta http-equiv=\"refresh\" content=\"0;URL=$url/debitor/pos_ordre.php\">\n";
		exit;
	}
	if ($tracelog)
		fwrite($tracelog, __FILE__ . " " . __LINE__ . " Calls $printserver/saldiprint.php\n");
	if ($printpopup) {
		if (!isset($jsvars)) $jsvars = '';
		print "<BODY onLoad=\"JavaScript:window.open('" . ($printserver == 'android' ? "saldiprint://" : "http://$printserver") . "/saldiprint.php?";
		print "printfil=$pfnavn&url=$url&bruger_id=$bruger_id&bonantal=1&bon=$bon&skuffe=1&gem=1' , '' , '$jsvars');\">\n";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=" . ($printserver == 'android' ? "saldiprint://" : "http://$printserver") . "/saldiprint.php?printfil=$pfnavn&url=$url&";
		print "bruger_id=$bruger_id&bonantal=$bonantal&id=$id&returside=$url/debitor/pos_ordre.php&bon=$bon&skuffe=1&gem=1\">\n";
		exit;
	}
	exit;
}


function posvaluta($modtaget) {
	global $baseCurrency, $db;

	$betvaluta = if_isset($_POST['betvaluta']);
	$betvalsum = if_isset($_POST['betvalsum']);
	$prevalkurs = if_isset($_POST['betvalkurs']);
	if (!$prevalkurs)
		$prevalkurs = 100;
	$valmodt = $modtaget;
	if ($betvaluta && $betvaluta != $baseCurrency) {
		$dd = date("Y-m-d");
		$qtxt = "select kodenr from grupper where art = 'VK' and box1 = '$betvaluta'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$qtxt = "select kurs from valuta where valdate <='$dd' and gruppe='$r[kodenr]' order by valdate desc limit 1";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$betvalkurs = $r['kurs'];
	} else {
		$betvalkurs = 100;
		$betvaluta = $baseCurrency;
	}
	if ($betvalkurs != $prevalkurs) {
		$modtaget = NULL;
		$valmodt = NULL;
	} elseif ($betvalkurs != 100) {
		$modtaget *= $betvalkurs / 100;
	}

	return ($modtaget . chr(9) . $valmodt . chr(9) . $betvaluta . chr(9) . $betvalkurs);
}



if (!$varenr_ny && $fokus != 'modtaget' && $fokus != 'modtaget2' && $fokus != 'indbetaling' && $fokus != 'delflyt')
	$fokus = "varenr_ny";
#cho $fokus;
if ($obstxt)
	alert($obstxt);

?>

</body>
</html>

<script language="javascript">
<?php $fokusJs = json_encode((string) $fokus, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
if (window.PosScanBuffer) {
	PosScanBuffer.focus(<?php echo $fokusJs ?>);
} else if (document.pos_ordre && document.pos_ordre.elements[<?php echo $fokusJs ?>]) {
	document.pos_ordre.elements[<?php echo $fokusJs ?>].focus();
}
</script>
<!--
<script type="text/javascript">
cellh = (document.getElementById('varelin').offsetHeight);
alert(cellh);
document.getElementById('vindue').style.height = cellh;
</script>
-->
