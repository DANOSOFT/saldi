<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- kreditor/ordre.php --- ver 5.1.1 --- 2026-12-17 ---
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
// 20200827 PHR Added protection against delete if items recieved. 20200827
// 20201002	PHR Orderline will no be created if no id.
// 20201021 changed from '=substr($fokus,4)' to '=0' as $focus is 'varenr'?;
// 20210514 LOE	These texts were translated but not entered here previously
// 20210716 LOE Translation of title tags , and general fixing of some bugs
// 20211125 PHR Added link to document and done some cleanup 
// 20211201 PHR error in check for item group corrected. 
// 20211201 PHR $_GET['vare_id'] removed from 120 as it is in line 125
// 20220124 PHR	several translation issues rgarding submit.
// 20220124 PHR replaced 'vareOpslag' with 'lookup' everywhere
// 20220331 PHR changed various if statements from 'Kopi' & 'Kred' to 'copy' & 'credit' 
// 20220627 MSC - Implementing new design
// 20220629 MSC - Implementing new design
// 20221106 PHR - Various changes to fit php8 / MySQLi
// 20220124 MLH added debitor lookup funcionality
// 20220124 MLH added kundeordnr / Rekv.nr.
// 20220124 MLH added udskriv_til, email and mail_fakt
// 20230105 MLH added mail_text and mail_subj
// 20230215 PHR Various minor corrections
// 20230503 PHR php8 + email was missing when inserting creditor.
// 20230509 PHR more php8.
// 20231025 PHR Added call to sync_shop_vare.
// 20231219 MSC - Copy pasted new design into code
// 20240626 PHR Added 'fiscal_year' in queries
// 20250715 PHR Removed '//' at line above '/* saul ??'
// 20250908 LOE Moved kontoosplag function to ../includes/kreditorOrderFuncIncludes/accountLookup.php
// 20251113 PHR	Added some undefined vareables
// 20251115 PHR Added missing "'"
// 20251124 LOE Readded session_start which was removed causing page to request login again and again
// 20251203 LOE Moved S menu's top table to ../includes/kreditorOrderFuncIncludes/topLine_S.php
// 20251210 LOE vareopslag function moved to productLookup.php
// 20260217 PHR kundeordrnr
// 20260219 PHR if ($leveres[$x] < $antal[$x] + $tidl_lev[$x]) changed to if ($leveres[$x] && $leveres[$x] < $antal[$x] + $tidl_lev[$x])
// 20260223 LOE Fixed SD-350-creditor-order-lookup-does-not-work-on-new-supplier-order
// 20260225 PHR Order taken by ---
// 20260421 LOE Set antal to 1 if empty
// 20260506 sawaneh Added create_creditor POST handler and redirect to kontoopslag when typed kontonr/firmanavn has no match
// 20260728 MJ Fix: kreditorOrdreAutocomplete sendte ikke konto_id til itemSearch; viste varer.kostpris i stedet for leverandoerspecifik vl.kostpris
// 20260811 Sawaneh Save batch_due_date/batch_batch_no on the order line - the expiry date and
//                  batch no fields were rendered and read back, but never written on save.
// 20260827 Sawaneh create supplier: before insert the kontonr is re-checked across all arts, and a
//                 number taken meanwhile (stale prefill or a debtor holding it) is replaced with a
//                 fresh one from get_next_number, so no cross-art duplicate can be created (SST-753)
// 20260902 CL/LH  Carry the dates the operator typed before choosing a supplier (the lookup navigates here by GET, see accountLookup.php selectAccount) into the new order header. 
//                 usdate('') returns today, so only convert values that were actually supplied.
// 20260908 CDX/LH Lock creditor order status before saving, deleting or adding lines.
// 20260908 SZ SST-755: Luk links and the unload beacon now carry the row's tidspkt, so
//                 includes/luk.php / unlock_order.php can confirm this tab still holds
//                 the lock before releasing it.
// 20260910 SZ SST-755 (CodeRabbit): the unload beacon now checks sendBeacon()'s return
//                 value before treating the lock as released, falling back to the sync
//                 XHR when it fails (same fix as finans/ordre.php and kassekladde.php).
// 20260923 SZ SST-755 (CodeRabbit): Luk links and the unload beacon now carry a per-render
//                 lockToken instead of tidspkt, since tidspkt alone didn't distinguish two
//                 tabs open on the same order before either one saved.
// 20260924 SZ SST-755 (CodeRabbit): both refresh_lock_token() calls now also pass the
//                 observed tidspkt, so a stale render can't overwrite a token a concurrent
//                 tidspkt change has since replaced.
// 20260924 CL/SZ MB-36 fixed the same never-written batch_due_date/batch_batch_no gap as
//                Sawaneh's 20260811 change above, independently and later; merging master
//                superseded MB-36's version of that save logic with Sawaneh's (already
//                submitted-vs-not-submitted safe, plus date-format validation and a
//                batch_batch_no length cap that MB-36's version lacked).
// 20261007 MJ SST-829 The Lager dropdown offers each warehouse once. Creating an
//                  accounting year used to copy the art='LG' rows into it, so every
//                  warehouse gained a row per year and this list showed them all.
// 20261019 CL/MJ SST-872 A line typed into a creditor order takes the supplier's purchase price
//                  from the supplier list, not the item's general cost price. The lookup used to
//                  sit inside if (!$lev_varenr[0]), and the block above it fills lev_varenr in
//                  whenever the typed number is also the supplier's number - which it is for
//                  every supplier that uses our own item numbers - so for those items the lookup
//                  was skipped and the line fell back to varer.kostpris. samlevare() reads the
//                  supplier's price per component for the same reason.
// 20261030 CL/MJ SST-872 A supplier row whose price is 0 ("0.000" from the database) falls back to the item's cost price, on the typed line and in samlevare().
// 20261103 CL/ASR QA round 2: opening the page with konto_id and no order id creates an order, so it needs write.
// 20261105 CL/LH Ny, an item picked on the blank order and the first Gem no longer raise PHP warnings (testlab DEVY-7).
//                ordreside() gives a new order afd, email, kundeordnr, udskriv_til, projekt and attachId, as an opened order has them.
//                $bogfor starts as NULL, and an item picked before a supplier no longer reads the order that was not created.
//                A supplier typed in Kontonr. takes its currency from its creditor group's row ($row['box3'], not $r['box3']).
//                The save looks up the exchange rate after the supplier, so the header stores the rate of the currency it stores.
//                A currency without a rate stores 0, as a rate of 0 does, instead of breaking the header update.
//                An opened order reads $_GET['kontonr'] only when it is there.
// 20261105 CL/LH Two users adding lines to one purchase order no longer give lines the same posnr (testlab concurrent-posting DEVY-1, same code as debitor/ordre.php).
//                The form carries the ids of the lines it was drawn with (order_lines_drawn), and its save puts a new line after the lines it did not show and keeps those off the positions it writes (includes/stdFunc/orderLinePositions.php).
//                A line moved in from another order keeps its id, and counts as one the form did not show.
// 20261105 CL/MMR SST-951 Saving the order header stores the chosen language (sprog) when that language has forms, and a restordre keeps the order's language.
//                 ordreside() reads ordrer.sprog, so the language select and the mail texts on the order show it.
//                 In the edited POST block the three-argument if_isset() lookups are now ifset() with the same keys and defaults, and ordreside() includes its order parts with __DIR__.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261116 CL/MMR SST-1024 An item added to an approved purchase order (status 1 or more, or approved in the same save) is inserted with leveres = antal, as approval does for the lines already on the order.
//                 The line used to get leveres NULL, so «Modtag» showed empty, and the next «Gem» (also Enter in any field) stored 0, so «Modtag» received 0 of it.
//                 The choice is the new function newLineReceiveQuantity(), so the save branch only calls it.
//                 The same applies to an item picked through «Opslag» (GET vare_id), which inserts its line separately.
//                 newLineQuantity() gives an empty quantity on a credit note (KK) -1 instead of +1, so its «Returner» starts at 1 too (Codex round 1).
// 20261117 CL/MMR SST-1024 After «Opslag» an empty «Antal» keeps the quantity the page showed (antaDefault<n>, new function opslagLineQuantities()), and «Modtag» follows «Antal» until the user changes it (Saul's review).
//                 Gem or Enter used to post Antal 0 with Modtag 1, which cleared the line to 0 / 0, and Antal 5 kept Modtag 1.
//                 The posted Antal is read with ifset(), so a credit note without the empty line 0 raises no undefined-key warning (Codex round 3).
// 20261119 CL/MMR SST-1041 On a new order without a supplier, an item picked in the search list gets the item's supplier no. 1, as item number + Enter does.
//                 A pick from the Lev. varenr. search takes that supplier row, with its number and price. An item with no supplier shows a message on both paths.
//                 Review (CodeRabbit): the pick sends the supplier row id (vare_lev.id), and a vare_id without an order id needs write permission.
//                 Codex review round: the write check reads the order id as an integer like the vare_id branch.
//                 An item pick with an id that is not a whole number (or not a string) is refused before the contact update and the item branch.
//                 Review (Saul): a picked supplier row with price 0 gives 0 on the line, like the supplier lookup on the other paths.
// 20261120 CL/SZ MB-139 ordreside() takes $charset as a global, so openOrderData.php can escape the header fields in the install's charset.
//                Saving the header escapes postnr, bynavn, lev_postnr, lev_bynavn, cvrnr and kundeordnr, so an apostrophe in them no longer breaks update ordrer or insert into ordrer.
//                postnr and bynavn are escaped where the SQL is built, so the account lookup still gets them unescaped; filling them from the supplier card no longer escapes bynavn early.
//                Filling the header from the supplier card escapes cvrnr.
// 20261210 CL/MMR SST-1024 newLineReceiveQuantity() says in its comment why it returns SQL text: both insert paths put it straight into the values list (Lawrence's review).
// 20261217 CL/MMR SST-1042 A variant picked in the search list (GET vare_id with variant_stregkode) gives the line the variant (variant_id) and its text in the description, as the variant barcode + Enter does.
//                 The new function pickedItemVariant() takes the variant only when the barcode is a variant of the picked item.
//                 Codex round 1: a barcode that matches one variant exactly is that variant, also when another variant's barcode differs only in case.
//                 Codex round 2: the stored barcodes are compared trimmed, as the search list sends them, so a space at the end no longer hides the variant.
@session_start();
$s_id=session_id();

?>
<script type="text/javascript">
	function serienummer(linje_id, antal) {
		window.open("serienummer.php?linje_id=" + linje_id, "",
			"left=10,top=10,width=400,height=400,scrollbars=yes,resizable=yes,menubar=no,location=no")
	}

	function batch(linje_id, antal) {
		window.open("batch.php?linje_id=" + linje_id, "",
			"left=10,top=10,width=400,height=400,scrollbars=yes,resizable=yes,menubar=no,location=no")
	}
</script>

<!--<script type="text/javascript">
function fejltekst(tekst) {
	alert(tekst);
	window.location.replace("../includes/luk.php?");
}
</script>-->
<script src="../javascript/confirmclose.js"></script>

<?php
$title="Kreditorordre";
$css="../css/standard.css";
$modulnr=7;
// A konto_id without an order id creates a purchase order from a GET link, so it needs write.
// SST-1041 So does a vare_id without an order id: the item's supplier is looked up and the order created.
// The order id is read as an integer, as the vare_id branch below reads it, so the check and the creation agree.
$requestedOrderId = (isset($_GET['id']) && is_scalar($_GET['id'])) ? (int) $_GET['id'] : 0;
if (!$requestedOrderId && (!empty($_GET['konto_id']) || !empty($_GET['vare_id']))) {
	$permission_level = 'write';
}

$id=$konto_id=$debitor_id=$projekt=0;
$bogfor=$hurtigfakt=$krediteret=$labelprint=$lev_adr=$momssum=$negativt_lager=$sort=$submit=NULL;
$antal[0]=$beskrivelse[0]=$enhed[0]=$lev_varenr[0]=$pris[0]=$rabat[0]=NULL;
$batch=array();
$valg=NULL;
include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
require_once __DIR__ . '/../includes/stdFunc/unlockRecord.php';
require_once __DIR__ . '/../includes/stdFunc/orderLinePositions.php';
// 20260923 SZ SST-755 (CodeRabbit): one random per-render token, reused by both sidehoved()'s
// exit link and the unload beacon further down (see refresh_lock_token() in unlockRecord.php).
$sessionLockToken = bin2hex(random_bytes(16));

$returside = if_isset($_GET,NULL,'returside');
########
if (isset($_COOKIE['valg'])) {
	$valg = $_COOKIE['valg']; // coming from ordreliste
}

#######
#if ($popup) $returside="../includes/luk.php";
#elseif (!$returside) $returside="../kreditor/ordreliste.php";
if (!$returside || strpos($returside, 'ordreliste.php') === 0) {
	$qs = (strpos($returside, '?') !== false) ? substr($returside, strpos($returside, '?')) : '';
	$returside = "../kreditor/ordreliste.php" . $qs;
}
print "\n";

$tidspkt=date("U");
print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";

if (isset($_GET['tjek']) && $tjek=$_GET['tjek'])	{
	$qtxt = "select tidspkt, hvem from ordrer where status < 3 and id = '$tjek' and hvem != '$brugernavn'";
	if ($row = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		$orderTime  = $row['tidspkt'];
		if (!$orderTime) $orderTime = 0; 
		if ( $tidspkt-($orderTime) < 3600 && $row['hvem'] && $row['hvem'] != $brugernavn ) {
			print "<BODY onLoad=\"javascript:alert('Ordren er i brug af $row[hvem]')\">";
			if ($popup) print "<meta http-equiv=\"refresh\" content=\"0;URL=../includes/luk.php\">";
			else print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php\">";
		}
		else {
			db_modify("update ordrer set hvem = '$brugernavn', tidspkt='$tidspkt' where id = '$tjek'",__FILE__ . " linje " . __LINE__);
		}
	}
	else {
		db_modify("update ordrer set hvem = '$brugernavn', tidspkt='$tidspkt' where id = '$tjek'",__FILE__ . " linje " . __LINE__);
	}
}

$qtxt = "select box4 from grupper where art = 'DIV' and kodenr = '2'";
if ($r=db_fetch_array(db_SELECT($qtxt,__FILE__ . " linje " . __LINE__))) $hurtigfakt=$r['box4'];
$qtxt = "select box9 from grupper where art = 'DIV' and kodenr = '3'";
if ($r=db_fetch_array(db_SELECT($qtxt,__FILE__ . " linje " . __LINE__))) $negativt_lager=$r['box9'];
if($r=db_fetch_array(db_select("select id from labels limit 1",__FILE__ . " linje " . __LINE__))) $labelprint=1;
else $labelprint=NULL;

$id = if_isset($_GET, NULL, 'id');
$vis = if_isset($_GET, NULL, 'vis');
$sort = if_isset($_GET, NULL, 'sort');
$fokus = if_isset($_GET, NULL, 'fokus');
$submit = if_isset($_GET, NULL, 'funktion');
$kontakt = if_isset($_GET, NULL, 'kontakt');
// SST-1041 An item pick (vare_id) with an order id that is not a whole number (or '' / 'null' for a new order) is
// refused here, before the contact update and the item branch below write anything.
if (!empty($_GET['vare_id'])) {
	$rawOrderId = ($id === NULL || is_scalar($id)) ? trim((string) $id) : NULL;
	if ($rawOrderId === NULL || ($rawOrderId !== '' && $rawOrderId !== 'null' && !ctype_digit($rawOrderId))) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php\">";
		exit;
	}
}


if (if_isset($_POST, NULL, 'copy'))        $submit = 'copy';
elseif (if_isset($_POST, NULL, 'credit'))  $submit = 'credit';
elseif (if_isset($_POST, NULL, 'lookup'))  $submit = 'lookup';
elseif (if_isset($_POST, NULL, 'postNow')) $submit = 'postNow';
elseif (if_isset($_POST, NULL, 'print'))   $submit = 'print';
elseif (if_isset($_POST, NULL, 'receive')) $submit = 'receive';
elseif (if_isset($_POST, NULL, 'return'))  $submit = 'receive';
elseif (if_isset($_POST, NULL, 'save'))    $submit = 'save';
elseif (if_isset($_POST, NULL, 'split'))   $submit = 'split';



$lager = if_isset($_GET, NULL, 'lager');
$konto_id = if_isset($_GET, NULL, 'konto_id');

if ((!$id || $id === 'null') && $konto_id) {
	// 20260902 CL/LH  Carry the dates the operator typed before choosing a supplier (the lookup
	// navigates here by GET, see accountLookup.php selectAccount) into the new order header.
	// usdate('') returns today, so only convert values that were actually supplied.
	$ordredate = trim(if_isset($_GET, '', 'ordredato')) !== '' ? usdate(trim($_GET['ordredato'])) : '';
	$levdate   = trim(if_isset($_GET, '', 'levdato'))   !== '' ? usdate(trim($_GET['levdato']))   : '';
	include_once(__DIR__ . '/orderIncludes/insertAccount.php');
	$id = insertAccount(0, $konto_id);
	if ($id) {
		$params = $_GET;
		$params['id'] = $id;
		$url = "ordre.php?" . http_build_query($params);
		print "<meta http-equiv=\"refresh\" content=\"0;URL=$url\">";
		exit;
	}
}

if (isset($_POST['create_creditor'])) {
	$ny_kontonr = (int) if_isset($_POST, 0, 'kontonr');
	$firmanavn  = db_escape_string(trim(if_isset($_POST, '', 'firmanavn')));
	$addr1      = db_escape_string(trim(if_isset($_POST, '', 'addr1')));
	$addr2      = db_escape_string(trim(if_isset($_POST, '', 'addr2')));
	$postnr     = db_escape_string(trim(if_isset($_POST, '', 'postnr')));
	$bynavn     = trim(if_isset($_POST, '', 'bynavn'));
	if ($postnr && !$bynavn) $bynavn = bynavn($postnr);
	$bynavn     = db_escape_string($bynavn);
	$tlf        = db_escape_string(trim(if_isset($_POST, '', 'tlf')));
	$kontakt    = db_escape_string(trim(if_isset($_POST, '', 'kontakt')));
	$email      = db_escape_string(trim(if_isset($_POST, '', 'email')));
	$cvrnr      = db_escape_string(trim(if_isset($_POST, '', 'cvrnr')));
	$grp        = (int) if_isset($_POST, 0, 'grp');
	$betalingsbet  = db_escape_string(if_isset($_POST, 'Netto', 'betalingsbet'));
	$betalingsdage = (int) if_isset($_POST, 8, 'betalingsdage');

	if (!$firmanavn) {
		print "<BODY onLoad=\"javascript:alert('Navn er påkrævet'); history.back();\">";
		exit;
	}
	if (!$ny_kontonr) $ny_kontonr = get_next_number('adresser', 'K');

	$qtxt = "select id from adresser where kontonr='$ny_kontonr' and art='K'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$new_konto_id = $r['id'];
	} else {
		$qtxt = "select id from adresser where kontonr='$ny_kontonr'";
		if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$ny_kontonr = get_next_number('adresser', 'K');
		}
		$qtxt  = "insert into adresser (kontonr,firmanavn,addr1,addr2,postnr,bynavn,tlf,kontakt,email,cvrnr,gruppe,betalingsbet,betalingsdage,art,lukket) values ";
		$qtxt .= "('$ny_kontonr','$firmanavn','$addr1','$addr2','$postnr','$bynavn','$tlf','$kontakt','$email','$cvrnr','$grp','$betalingsbet','$betalingsdage','K','')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array(db_select("select id from adresser where kontonr='$ny_kontonr' and art='K'", __FILE__ . " linje " . __LINE__));
		$new_konto_id = $r['id'];
	}

	$post_id = (int) if_isset($_POST, 0, 'id');
	if (!$post_id) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?konto_id=$new_konto_id\">";
	} else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$post_id&konto_id=$new_konto_id\">";
	}
	exit;
}
if ( !empty($kontakt) && $id ) {
	db_modify("update ordrer set kontakt='$kontakt' where id=$id",__FILE__ . " linje " . __LINE__);
}
if(isset($_GET['vare_id']) && $_GET['vare_id']) { #20210716 
	transaktion("begin");
	$id = (int) $id;
	$vare_id[0]=db_escape_string($_GET['vare_id']);
	$linjenr=0; # 20201021 changed from substr($fokus,4)*1;
	if ($id) {
		$query = db_select("select konto_id, kontonr, status, art, omvbet from ordrer where id = $id for update",__FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		if (!$row || $row['status']>2) {
			transaktion("rollback");
			print "Hmmm - har du brugt browserens opdater eller tilbageknap???";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php?id=$id\">";
			exit;
		}
		$omlev=$row['omvbet'];
		$konto_id=$row['konto_id'];
		$opslagStatus = (int)$row['status']; # SST-1024
		$opslagArt = $row['art'];
		$query = db_select("select posnr from ordrelinjer where ordre_id = '$id' order by posnr desc",__FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) $posnr[0]=$row['posnr']+1;
		else $posnr[0]=1;
	}
	else $posnr[0]=1;

	$query = db_select("select * from varer where id = '$vare_id[0]'",__FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		$varenr[0]    = $row['varenr'];
		$serienr[0]   = $row['serienr'];
		$samlevare[0] = $row['samlevare'];
		if (!$beskrivelse[0]) $beskrivelse[0] = $row['beskrivelse'];
		if (!$enhed[0])       $enhed[0]       = $row['enhed'];
		if (!$pris[0])        $pris[0]        = $row['kostpris'];
		if (!$rabat)         $rabat           = $row['rabat'];
	}
	// SST-1042 A variant row picked in the search list sends the variant's barcode. The line gets the variant, and its
	// text in the description, as item number + Enter gives it. A barcode that is not a variant of this item is ignored.
	$pickedVariant = pickedItemVariant($vare_id[0], ifset($_GET, 'variant_stregkode', ''));
	if ($pickedVariant) $beskrivelse[0] .= $pickedVariant['text'];
	if (!$id && !$konto_id) {
		// SST-1041 An item picked in the search list on a new order without a supplier gets the item's supplier no. 1,
		// as typing the item number and pressing Enter does. A pick from the Lev. varenr. search sends the supplier row
		// (vare_lev.id) that was picked; it is used, with its number and price, when it belongs to this item.
		$pickedLevRowId = (int) ifset($_GET, 'vare_lev_id', 0);
		$qtxt = "select vare_lev.id, vare_lev.lev_id, vare_lev.lev_varenr, vare_lev.kostpris from vare_lev, adresser";
		$qtxt.= " where vare_lev.vare_id = '" . (int) $vare_id[0] . "' and adresser.id = vare_lev.lev_id order by vare_lev.posnr";
		$supplierRows = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		$firstSupplier = $pickedSupplier = null;
		while ($supplierRow = db_fetch_array($supplierRows)) {
			if ($firstSupplier === null) $firstSupplier = $supplierRow;
			if ($pickedLevRowId && (int) $supplierRow['id'] === $pickedLevRowId) {
				$pickedSupplier = $supplierRow;
				break;
			}
		}
		if ($pickedSupplier) {
			$konto_id = (int) $pickedSupplier['lev_id'];
			$lev_varenr[0] = trim((string) $pickedSupplier['lev_varenr']);
			$pris[0] = $pickedSupplier['kostpris']; // as the supplier lookup below does, a price of 0 included
			$pickedLevRow = true;
		} elseif ($firstSupplier) {
			$konto_id = (int) $firstSupplier['lev_id'];
		} else {
			transaktion("rollback");
			noSupplierForItemAlert($varenr[0] ?? '');
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php\">";
			exit;
		}
	}
	if ((!$pris[0] || !$lev_varenr[0]) && $vare_id[0] && $konto_id && empty($pickedLevRow)) {
		$qtxt = "select * from vare_lev where vare_id = '$vare_id[0]' and lev_id = '$konto_id'";
		$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			$pris[0]=$row['kostpris'];
			$lev_varenr[0]=$row['lev_varenr'];
		}
	}
	if (!$id) {
		include_once(__DIR__ . '/orderIncludes/insertAccount.php');
		$id = insertAccount($id, $konto_id, false);
	}
	$pris[0]=$pris[0]*1;
	$antal[0] = newLineQuantity($antal[0], $opslagArt ?? ''); # SST-1024: -1 on a credit note
	if (!$rabat) $rabat=0;

	$r=db_fetch_array(db_select("select momssats,valuta,ordredate from ordrer where id='$id'",__FILE__ . " linje " . __LINE__));
	# false when no order exists: an item picked on a blank order has no supplier, so insertAccount() created none
	$momssats=$r['momssats'] ?? NULL; #20141107
	$valuta=$r['valuta'] ?? NULL;
	$ordredate=$r['ordredate'] ?? NULL;
	if ($valuta && $valuta!='DKK') {
		if ($r= db_fetch_array(db_select("select valuta.kurs from valuta, grupper where grupper.art='VK' and grupper.box1='$valuta' and valuta.gruppe=grupper.kodenr::INT and valuta.valdate <= '$ordredate' order by valuta.valdate desc",__FILE__ . " linje " . __LINE__))) {
			$pris[0]=$pris[0]*100/$r['kurs'];
		} else {
			$tmp = dkdato($ordredate);
			print "<BODY onLoad=\"javascript:alert('Der er ikke nogen valutakurs for $valuta den $ordredate')\">";
		}
	}

	if ($linjenr=='0' && $konto_id) { # 20201002
		if ($serienr[0]) $antal[0]=afrund($antal[0],0);
		if ($vare_id[0]) {
			$qtxt = "select gruppe from varer where id = '$vare_id[0]'";
			if ($r1 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$qtxt = "select box4,box6,box7,box8 from grupper where art = 'VG' and kodenr = '$r1[gruppe]' ";
				$qtxt.= " and fiscal_year = '$regnaar'";
				$r2 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$bogfkto[0] = $r2['box4'];
				$omvare[0] = $r2['box6'];
				$momsfri[0] = $r2['box7'];
				$lagerfort[0] = $r2['box8'];
			}
			if ($omvare[0] && $rabatsats>$r2['box6']) $rabatsats=$r2['box6'];
			if ($bogfkto[0] && !$momsfri[0]) {
				$r2 = db_fetch_array(db_select("select moms from kontoplan where kontonr = '$bogfkto[0]' and regnskabsaar = '$regnaar'",__FILE__ . " linje " . __LINE__));
				if ($tmp=trim($r2['moms'])) { # f.eks S3
					$tmp=substr($tmp,1); #f.eks 3
					$qtxt = "select box2 from grupper where art = 'SM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
					$r2 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					if ($r2['box2']) $varemomssats[0]=$r2['box2']*1;
				}	else $varemomssats[0]=$momssats;
			} elseif (!$momsfri[0]) $varemomssats[0]=$momssats;
			else $varemomssats[0]=$momssats;
			if ($samlevare[0]) { 
				samlevare($id,$art,$vare_id[0],$antal[0]);
			} else {
				($omlev && $omvare[0])?$omvbet[0]='on':$omvbet[0]='';
				$lager = (int)$lager;
				$nyLeveres = newLineReceiveQuantity($opslagStatus ?? 0, $antal[0]); # SST-1024
				$qtxt = "insert into ordrelinjer (ordre_id,posnr,varenr,vare_id,beskrivelse,enhed,pris,lev_varenr,serienr,antal,leveres,momsfri,samlevare,omvbet,momssats,lager";
				$qtxt.= ($pickedVariant ? ",variant_id" : "") . ") values "; # SST-1042
				$qtxt.= "('$id','$posnr[0]','".db_escape_string($varenr[0])."','$vare_id[0]','".db_escape_string($beskrivelse[0])."',";
				$qtxt.= "'$enhed[0]','$pris[0]','".db_escape_string($lev_varenr[0])."','".db_escape_string($serienr[0])."','$antal[0]',$nyLeveres,";
				$qtxt.= "'$momsfri[0]','".db_escape_string($samlevare[0])."','$omvbet[0]','$varemomssats[0]','$lager'";
				$qtxt.= ($pickedVariant ? ",'" . (int) $pickedVariant['id'] . "'" : "") . ")"; # SST-1042
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
	}
	transaktion("commit");
}

////// Tutorial //////

$steps = array();
$steps[] = array(
	"selector" => "[name=kontonr]",
	"content" => findtekst('2635|Indtast kontonummeret på kreditor, og klik \'Gem\' for at hente kreditors oplysninger', $sprog_id)."."
);
$steps[] = array(
	"selector" => "[name=vare0]",
	"content" => findtekst('2615|Her kan du indtaste et varenummer for at tilføje en vare til ordren', $sprog_id)."."
);
$steps[] = array(
	"selector" => "[name=lookup]",
	"content" => findtekst('2616|Når et varenummerfelt er aktivt, kan du foretage et opslag af alle dine varer ved at klikke her', $sprog_id)."."
);
$steps[] = array(
	"selector" => "[name=udskriv_til]",
	"content" => findtekst('2636|Her kan du vælge, hvordan ordren skal udskrives, når du fakturerer den', $sprog_id)."."
);
$steps[] = array(
	"selector" => "[name=betalingsbet]",
	"content" => findtekst('2637|Her kan du vælge dine betalingsbetingelser. Disse trækkes automatisk fra kreditor opsætning', $sprog_id)."."
);
$steps[] = array(
	"selector" => "[name=betalingsdage]",
	"content" => findtekst('2638|Her kan du vælge dine betalingsdage. Disse trækkes automatisk fra kreditor opsætning', $sprog_id)."."
);

include(__DIR__ . "/../includes/tutorial.php");
create_tutorial("kred-order", $steps);

////// Tutorial end //////

$status = null;
if(isset($_POST['status'])) $status=$_POST['status'];
	if ((is_numeric($status) && $status<3) || (isset($_POST['credit'])) || isset($_POST['copy'])) { #20120816
		$fokus = ifset($_POST, 'fokus');

		if (ifset($_POST, 'credit')) $submit = 'credit';
		elseif (ifset($_POST, 'copy')) $submit = 'copy';
		
		$id = (int) ifset($_POST, 'id', 0);
		$ordrenr = ifset($_POST, 'ordrenr');
		$kred_ord_id = ifset($_POST, 'kred_ord_id');
		$art = ifset($_POST, 'art');
		$konto_id = ifset($_POST, 'konto_id');
		$kontonr = ifset($_POST, 'kontonr');
		$firmanavn = db_escape_string(trim(ifset($_POST, 'firmanavn')));
		$addr1 = db_escape_string(trim(ifset($_POST, 'addr1')));
		$addr2 = db_escape_string(trim(ifset($_POST, 'addr2')));
		$postnr = trim(ifset($_POST, 'postnr'));
		$bynavn = trim(ifset($_POST, 'bynavn'));
		
		if ($postnr && !$bynavn) $bynavn = bynavn($postnr);
		$land = db_escape_string(trim(ifset($_POST, 'land')));
		$kontakt = db_escape_string(trim(ifset($_POST, 'kontakt')));
		$lev_navn = db_escape_string(trim(ifset($_POST, 'lev_navn')));
		$lev_addr1 = db_escape_string(trim(ifset($_POST, 'lev_addr1')));
		$lev_addr2 = db_escape_string(trim(ifset($_POST, 'lev_addr2')));
		$lev_postnr = ifset($_POST, 'lev_postnr');
		$lev_bynavn = trim(ifset($_POST, 'lev_bynavn'));
		if ($lev_postnr && !$lev_bynavn) $lev_bynavn = bynavn($lev_postnr);
		$lev_postnr = db_escape_string($lev_postnr ?? '');
		$lev_bynavn = db_escape_string($lev_bynavn ?? '');
		$lev_kontakt = db_escape_string(trim(ifset($_POST, 'lev_kontakt')));
		$kundeordnr = db_escape_string(ifset($_POST, 'kundeordnr', ''));
		$ordredate = usdate(ifset($_POST, 'ordredato'));
		$levdate = usdate(trim(ifset($_POST, 'levdato')));
		$cvrnr = db_escape_string(trim(ifset($_POST, 'cvrnr')));
		$betalingsbet = ifset($_POST, 'betalingsbet');
		// $betalingsdage = if_isset($_POST, NULL, 'betalingsdage');
		$betalingsdage = ifset($_POST, 'betalingsdage');
		if ($betalingsdage === null || $betalingsdage === '') {
			$betalingsdage = 1; // default fallback
		}
		$valuta = ifset($_POST, 'valuta');
		$projekt = ifset($_POST, 'projekt');
		$lev_adr = trim(ifset($_POST, 'lev_adr'));
		$sum = ifset($_POST, 'sum');
		$linjeantal = ifset($_POST, 'linjeantal');
		$linje_id = ifset($_POST, 'linje_id');
		$linesDrawn = $_POST['order_lines_drawn'] ?? null; // the ids of the order's lines when the form was drawn
		$kred_linje_id = ifset($_POST, 'kred_linje_id');
		$vare_id = ifset($_POST, 'vare_id');
		$posnr = ifset($_POST, 'posnr');
		$status = ifset($_POST, 'status');
		$godkend = ifset($_POST, 'godkend');
		$kreditnota = ifset($_POST, 'kreditnota');
		$ref = trim(ifset($_POST, 'ref'));
		$afd = ifset($_POST, 'afd', 0);
		$lager = trim(ifset($_POST, 'lager', 0));
		$fakturanr = db_escape_string(trim(ifset($_POST, 'fakturanr')));
		$momssats = ifset($_POST, 'momssats');
		$lev_varenr = ifset($_POST, 'lev_varenr');
		$momsfri = ifset($_POST, 'momsfri');
		$serienr = ifset($_POST, 'serienr');
		$omvbet = ifset($_POST, 'omvbet');
		$omlev = ifset($_POST, 'omlev');
		$email = db_escape_string(trim(ifset($_POST, 'email')));
		$udskriv_til = trim(ifset($_POST, 'udskriv_til'));
		// SST-951: the order's language from the Baggrund select; only a language that has forms is saved
		$formularsprog = null;
		$postedSprog = trim((string)ifset($_POST, 'sprog', ''));
		if ($postedSprog !== '') {
			$sprogCheck = "select sprog from formularer where sprog = '" . db_escape_string($postedSprog) . "' limit 1";
			if (db_fetch_array(db_select($sprogCheck, __FILE__ . " linje " . __LINE__))) $formularsprog = $postedSprog;
		}
		$mail_subj   = db_escape_string(ifset($_POST, 'mail_subj')); #20230105
		$mail_text   = db_escape_string(str_replace("\n","<br>",ifset($_POST, 'mail_text'))); #20230105
		$varemomssats= ifset($_POST, '$varemomssats'); #20141106
		// if (!$betalingsdage)  $betalingsdage = 0;
		if ($betalingsdage === null || $betalingsdage === '') {
			$betalingsdage = 1;
		}
		if (!$momssats) $momssats = 0;
		$momssats = usdecimal($momssats);
		if(!isset($sletslut)){ $sletslut=null;}
		if(!isset($sletstart)){ $sletstart=null;}   #20210716
		if(!isset($tidl_lev)){ $tidl_lev=null;}
		if(!isset($leveret)){ $leveret=null;}
		if(!isset($notes)){ $notes=null;}
		if (!$lager) $lager = 0;

		if ($kred_ord_id) {
			$r=db_fetch_array(db_select("select ordrenr from ordrer where id = '$kred_ord_id'",__FILE__ . " linje " . __LINE__));
				$kred_ord_nr=$r['ordrenr'];
			}
		if ($momssats > 0 && $konto_id) {
			$r = db_fetch_array(db_select("select gruppe from adresser where id='$konto_id'",__FILE__ . " linje " . __LINE__));
			$gruppe=$r['gruppe']*1;
			$qtxt = "select box1,box2,box9 from grupper where art = 'KG' and kodenr='$gruppe' and fiscal_year = '$regnaar'";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$box1=substr(trim($r['box1']),0,1);
			(trim($r['box9']))?$omlev='on':$omlev='';
			if (!$box1 || $box1=='E') {
				$momssats=0;	# Erhvervelsesmoms beregnes automatisk ved bogforing.
				if ($box1) $tekst = "Erhvervelsesmoms beregnes automatisk ved bogf&oslash;ring.";
				else $tekst = "Leverand&oslash;rgruppen er ikke tilknyttet en momsgruppe";
			#	print "<BODY onLoad=\"javascript:alert('$tekst')\">";
			} elseif (!$box1 || $box1=='Y') {
				$momssats=0;	# Ydelsesmoms beregnes automatisk ved bogforing.
				if ($box1) $tekst = "Ydelsesmoms beregnes automatisk ved bogf&oslash;ring.<br>";
				else $tekst = "Leverand&oslash;rgruppen er ikke tilknyttet en momsgruppe";
				print "<BODY onLoad=\"javascript:alert('$tekst')\">";
			}
		}
		transaktion("begin");
		if (!$status) $status = 0;
		// Hold the same header lock as receipt/posting until this save commits.
		include_once(__DIR__ . "/orderIncludes/lockOrderForSave.php");
		$destinationId = null;
		if (!empty($_POST['moveOrderLines'])) {
			$destinationId = filter_var($_POST['MoveItemsTo'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
			if ($destinationId === false) $destinationId = -1;
		}
		$allowPostedSource = in_array($submit, array('copy', 'credit'), true) && empty($_POST['delete']) && $destinationId === null;
		if (!lockCreditorOrderForSave($id, $status, $destinationId, $allowPostedSource, $linje_id)) {
			transaktion("rollback");
			print "Ordren er ændret, slettet eller kan ikke modtage linjer. Åbn den igen før du fortsætter.";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php\">";
			exit;
		}

		if (isset($_POST['delete']) && $_POST['delete']) {
			$qtxt = "select id from batch_kob where ordre_id='$id' limit 1";
			if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				transaktion("rollback");
				alert('der ér modtaget varer på denne ordre, slet afbrudt');
			} else {
				$qtxt = "select dokument from ordrer where id='$id'";
				$documentRow = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				db_modify("delete from ordrelinjer where ordre_id=$id", __FILE__ . " linje " . __LINE__);
				db_modify("delete from ordrer where id=$id", __FILE__ . " linje " . __LINE__);
				transaktion("commit");
				if ($documentRow && $documentRow['dokument'] && is_file("../bilag/$db/scan/{$documentRow['dokument']}")) {
					unlink("../bilag/$db/scan/{$documentRow['dokument']}");
				}
			}
			$back_url = "ordreliste.php" . ($valg ? "?valg=$valg" : "");
			print "<meta http-equiv=\"refresh\" content=\"0;URL=$back_url\">";
			exit;
		}

		for ($x=0;$x<=$linjeantal;$x++) {
			$solgt[$x]=0;
			$y="posn".$x;
			$posnr_ny[$x]=trim($_POST[$y]);
			if (!$posnr_ny[$x]) $posnr_ny[$x] = 0;  
			if ($posnr_ny[$x]!="-" && $posnr_ny[$x]!="->" && $posnr_ny[$x]!="<-" && !strpos($posnr_ny[$x],'+')) {
				$posnr_ny[$x]=afrund(100*str_replace(",",".",$posnr_ny[$x]),0);
			}
			$y="vare".$x;
			$varenr[$x]=db_escape_string(trim($_POST[$y]));
			$y="anta".$x;
			$antal[$x]=ifset($_POST, $y); # a credit note made with «Kreditér» has no empty line 0
			$y="leve".$x;
			$leveres[$x]=ifset($_POST, $y);
			// SST-1024: the line «Opslag» just added keeps its shown quantity, and «Modtag» follows it.
			list($antal[$x], $leveres[$x]) = opslagLineQuantities($antal[$x], $leveres[$x], ifset($_POST, "antaDefault$x"));
			if ($antal[$x]){
				$antal[$x]=usdecimal($antal[$x],2);
				if ($art=='KK') $antal[$x]=$antal[$x]*-1;
			}
			if ($leveres[$x]){
				$leveres[$x]=usdecimal($leveres[$x],2);
				if ($art=='KK') $leveres[$x]=$leveres[$x]*-1;
			} else $leveres[$x] = 0;
			$y="lev_varenr".$x;
			$lev_varenr[$x]=db_escape_string(trim(ifset($_POST, $y)));
			$y="beskrivelse".$x;
			$beskrivelse[$x]=db_escape_string(trim($_POST[$y]));
			$y="pris".$x;
			if (($x!=0)||($_POST[$y])||($_POST[$y]=='0')) $pris[$x]=usdecimal($_POST[$y],2);
			$y="raba".$x;
			$rabat[$x]=usdecimal($_POST[$y],2);
			if ($x>0 && !$rabat[$x]) $rabat[$x]=0;
#			$y="ialt".$x;
#			$ialt[$x]=if_isset($_POST[$y]);
			if ($godkend == "on" && $status == 0) $leveres[$x]=$antal[$x];
			if (!$sletslut && $posnr_ny[$x]=="->") $sletstart=$x;
			if ($sletstart && $posnr_ny[$x]=="<-") $sletslut=$x;
			$projekt[$x] = ifset($projekt, $x);
			# Expiry date / batch no for batch controlled items. NULL means the inputs were not
			# rendered for this line, so the columns must be left untouched when saving.
			$batch_due_date[$x] = $batch_batch_no[$x] = NULL;
			$tmp_due = ifset($_POST, 'batch_due_date');
			if (is_array($tmp_due) && isset($tmp_due[$x])) {
				$tmp_due = trim($tmp_due[$x]);
				$batch_due_date[$x] = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tmp_due)) ? $tmp_due : '';
			}
			$tmp_bno = ifset($_POST, 'batch_batch_no');
			if (is_array($tmp_bno) && isset($tmp_bno[$x])) {
				$batch_batch_no[$x] = db_escape_string(substr(trim($tmp_bno[$x]), 0, 100));
			}
		}
		if ($sletstart && $sletslut && $sletstart<$sletslut) {
			for ($x=$sletstart; $x<=$sletslut; $x++) {
				$posnr_ny[$x]="-";
			}
		}
		if (isset($_POST['moveOrderLines']) && $_POST['moveOrderLines']) {
			include(__DIR__ . "/orderIncludes/moveOrderLines.php");
		}

		$bogfor=1;
		if (!$sum)    $sum   = 0;
		if (!$status) $status= 0;


		if ($submit == 'credit') $art='KK';
		if ($submit == 'credit'|| $submit == 'copy') {
			if ($art!='KK') {
				$id='';
				$status=0;
			}
			else	{
				$kred_ord_id=$id;
				$id='';
				$status=0;
			}
		}
		elseif (!$art) $art='KO';
		$original_status = $status; // Save original POST status before godkend promotion
		if ($godkend == "on") {
			if ($status==0) $status=1;
			elseif ($status==1) $status=2;
		}
		if (strlen($ordredate)<6) $ordredate=date("Y-m-d");
		if (($kontonr)&&(!$firmanavn)) {
			$query = db_select("select * from adresser where kontonr = '$kontonr' and art = 'K'",__FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				$konto_id=$row['id'];
				$firmanavn=db_escape_string($row['firmanavn']);
				$addr1=db_escape_string($row['addr1']);
				$addr2=db_escape_string($row['addr2']);
				$postnr=$row['postnr'];
				$bynavn=$row['bynavn'];
				$land=db_escape_string($row['land']);
			 	$kontakt=db_escape_string($row['kontakt']);
				$betalingsdage=$row['betalingsdage'];
				$betalingsbet=$row['betalingsbet'];
				$cvrnr=db_escape_string($row['cvrnr'] ?? '');
				$amail=db_escape_string($row['email']);
				$notes=db_escape_string($row['notes']);
				$gruppe=$row['gruppe'];
			}
			if ($gruppe) {
				$qtxt = "select box1,box3,box9 from grupper where art='KG' and kodenr='$gruppe' and fiscal_year = '$regnaar'";
				$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
				$row = db_fetch_array($query);
				$omlev=$row['box9'];
				if (substr($row['box1'],0,1)=='K') {
					$tmp= substr($row['box1'],1,1)*1;
					$valuta=$row['box3'];
					$qtxt = "select box2 from grupper where art='KM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
					$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
					$row = db_fetch_array($query);
					$momssats=trim($row['box2'])*1;
				} elseif (substr($row['box1'],0,1)=='E') {
					$momssats='0.00';
				} elseif (substr($row['box1'],0,1)=='Y') { 
					$momssats='0.00';
				}
			} elseif ($konto_id) print "<BODY onLoad=\"javascript:alert('Kreditor ikke tilknyttet en kreditorgruppe')\">";
		}
		// If user typed a kontonr/firmanavn that doesn't match any creditor,
		// open the lookup overlay (which auto-shows the create-new-supplier form).
		if (!$id && !$konto_id && ($kontonr || $firmanavn)) {
			include(__DIR__ . "/../includes/kreditorOrderFuncIncludes/accountLookup.php");
			$lookup_find = $kontonr ? $kontonr : $firmanavn;
			$lookup_fokus = $kontonr ? 'kontonr' : 'firmanavn';
			transaktion("rollback");
			kontoopslag($sort, $lookup_fokus, $id, $lookup_find);
			exit;
		}
		if (!$id && !$konto_id && !$firmanavn && $varenr[0]) {
			$varenr[0]=strtoupper($varenr[0]);
			$qtxt = "SELECT variant_type,vare_id FROM variant_varer WHERE upper(variant_stregkode) = '$varenr[0]'";
			if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$vare_id[0]=$r['vare_id'];
				$variant_type[0]=$r['variant_type'];
			} else $variant_type[0]='';
			if ($variant_type[0] && $vare_id[0]) $string="select varer.id as vare_id, vare_lev.lev_id as konto_id, adresser.firmanavn as firmanavn from vare_lev,varer,adresser where varer.id = '$vare_id[0]' and vare_lev.vare_id = '$vare_id[0]' and adresser.id = vare_lev.lev_id order by vare_lev.posnr";
			else $string="select varer.id as vare_id, vare_lev.lev_id as konto_id, adresser.firmanavn as firmanavn from vare_lev,varer,adresser where (upper(varer.varenr) = '$varenr[0]' or upper(varer.stregkode) = '$varenr[0]') and vare_lev.vare_id = varer.id and adresser.id = vare_lev.lev_id order by vare_lev.posnr";
			$r=db_fetch_array(db_select($string,__FILE__ . " linje " . __LINE__));
			$konto_id  = ifset($r, 'konto_id', 0);
			$firmanavn = ifset($r, 'firmanavn', '');
			// SST-1041 $varenr[0] is escaped for SQL here, so the message shows the number as it was typed.
			if (!$konto_id) noSupplierForItemAlert(strtoupper(trim((string) ifset($_POST, 'vare0', ''))));
			include_once(__DIR__ . '/orderIncludes/insertAccount.php');
			$id = insertAccount($id, $konto_id, false);
		}
		# The rate is looked up after the supplier lookup and insertAccount() above, which can give the order its
		# creditor group's currency, so the header update below stores the rate of the currency it stores.
		# This runs inside the save's transaction, where a failing query would abort the save: a currency without
		# a VK group looks up group 0, and without a rate the order stores 0, as it does for a rate of 0.
		if ($valuta && $valuta!='DKK') {
			$qtxt = "select kodenr from grupper where art = 'VK' and box1 = '" . db_escape_string($valuta) . "'";
			$r= db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$valutakode = $r ? (int)$r['kodenr'] : 0;
			$ordredato = dkdato($ordredate);
			$qtxt = "select kurs from valuta where valdate <= '$ordredate' and gruppe = '$valutakode' ";
			$qtxt.= "order by valuta.valdate limit 1";
			if ($r= db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$valutakurs=$r['kurs']*1; #20120814 *1 + naeste linje tilfojet.
				if (!$valutakurs) print "<BODY onLoad=\"javascript:alert('Der er ikke nogen valutakurs for $valuta den $ordredato')\">";
			} else {
				$valutakurs=0;
				print "<BODY onLoad=\"javascript:alert('Der er ikke nogen valutakurs for $valuta den $ordredato')\">";
			}
		} else $valutakurs=100;
		if ( !$id && $konto_id && $firmanavn) {
			include_once(__DIR__ . '/orderIncludes/insertAccount.php');
			$id = insertAccount($id, $konto_id, false);
		}	elseif(($konto_id)&&($firmanavn)) {
			// Lines this form did not show (added by a colleague, or moved in). The order is locked, so a save that ran meanwhile has committed its lines.
			$linesAddedSinceForm = order_lines_added_since($id, $linesDrawn, $linje_id);
			$sum=0;
			for($x=1; $x<=$linjeantal; $x++) {
				if (!($antal[$x])) $antal[$x] = 0;
				$antal[$x]=afrund($antal[$x],2);
				
				if (!$varenr[$x]) {$antal[$x]=0; $pris[$x]=0; $rabat[$x]=0;}
				elseif ($antal[$x]<0 && $art!='KK' && !$negativt_lager) {
					$query = db_select("select gruppe, beholdning from varer where varenr = '$varenr[$x]' or stregkode = '$varenr[$x]'",__FILE__ . " linje " . __LINE__);
					$row = db_fetch_array($query);
					if (!$row['beholdning']){$row['beholdning']=0;}
					if ($row['beholdning']-$antal[$x]<0) {
						$tmp=abs($antal[$x]);
						list($a,$b)=explode(",",dkdecimal($row['beholdning'],2));
						if ($b*1) $a=$a.",".$b*1;
						print "<BODY onLoad=\"javascript:alert('Du kan ikke returnere $antal[$x] n&aring;r lagerbeholdningen er $a ! (Varenr: $varenr[$x])')\">";
						$bogfor=0;
					}
					if ($status == 1 && $bogfor) $status = 2;
				}
				elseif (($art=='KK')&&($kred_ord_id)) { ###################	 Kreditnota ####################

					if (!$vare_id[$x]) $vare_id[$x]=find_vare_id($varenr[$x]);
					if (!$hurtigfakt && $vare_id[$x]) {
						$qtxt = "select grupper.box8, grupper.box9 from grupper,varer where varer.id = '$vare_id[$x]' ";
						$qtxt.= "and grupper.kodenr = varer.gruppe and grupper.art='VG' and grupper.fiscal_year='$regnaar'";
						$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
						$batch[$x]=$r['box9'];
						if ($r['box8'] == 'on') {
							$rest=0;
							if ($batch[$x]) $query = db_select("select id, rest, lager from batch_kob where vare_id = '$vare_id[$x]' and ordre_id = '$kred_ord_id'",__FILE__ . " linje " . __LINE__);
							else $query = db_select("select id, antal, lager from batch_kob where vare_id = '$vare_id[$x]' and ordre_id = '$kred_ord_id'",__FILE__ . " linje " . __LINE__);
							while ($row = db_fetch_array($query)) {
								if ($batch && $row['rest']) $rest=$rest+$row['rest'];
								else $rest=$rest+$row['antal'];
								$llager[$x]=$row['lager'];
							}
							$tmp=((int) $leveres[$x])*-1;
							if (($rest<$tmp)&&($llager[$x]<='0')) {
								if ($batch[$x]) print "<BODY onLoad=\"javascript:alert('Du kan ikke returnere $tmp n&aring;r der er $rest tilbage fra ordre nr: $kred_ord_nr! (Varenr: $varenr[$x])')\">";
								else print "<BODY onLoad=\"javascript:alert('Du kan ikke returnere $tmp n&aring;r der er k&oslash;bt $rest på ordre nr: $kred_ord_nr! (Varenr: $varenr[$x])')\">";
								$bogfor=0;
							} elseif (!$negativt_lager) {
								$r = db_fetch_array(db_select("select beholdning from varer where id = '$vare_id[$x]'",__FILE__ . " linje " . __LINE__));
								if ($r['beholdning']<$tmp) {
									print "<BODY onLoad=\"javascript:alert('Du kan ikke returnere $tmp n&aring;r lagerbeholdningen er $r[beholdning]! (Varenr: $varenr[$x])')\">";
									$bogfor=0;
								}
							}
						}
					} elseif (!$vare_id[$x] && $varenr[$x]) { 
						print "<BODY onLoad=\"javascript:alert('Varenr: $varenr[$x] eksisterer ikke??')\">";
						$bogfor=0;
					}
					if ($antal[$x]>0) {
						print "<BODY onLoad=\"javascript:alert('Du kan ikke kreditere et negativt antal (Varenr: $varenr[$x])')\">";
						$antal[$x]=$antal[$x]*-1;
						$bogfor=0;
					}
				} ############################ Kreditnota slut ######################
				if (!$vare_id[$x]){$vare_id[$x]=find_vare_id($varenr[$x]);}
				if (($posnr_ny[$x]=="-")&&($status<1)) {
					$query = db_select("select * from batch_kob where linje_id = $linje_id[$x]",__FILE__ . " linje " . __LINE__);
					if ($row = db_fetch_array($query)) {
						print "<BODY onLoad=\"javascript:alert('Du kan ikke slette varelinje $posnr_ny[$x] da der &eacute;r solgt vare(r) fra denne batch')\">";
					} else {
						db_modify("delete from reservation where linje_id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
						db_modify("delete from ordrelinjer where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
					}
				}
				elseif ($submit != 'copy') {
					if (!$antal[$x]) $antal[$x]=0; # 20240628 changed =1 to =0
					if ($antal[$x] > 99999999) {
						alert ("Ulovlig værdi i Antal ($antal[$x])");
						$antal[$x] = 1;
					}
					if ($original_status > 0) { // Only enter delivery logic if order was already status 1+ (not for 0→1 suggestion acceptance)
						$tidl_lev[$x]=0;
						if ($vare_id[$x]) {
							if ($serienr[$x]) {
								$sn_antal=0;
								$qtxt = "select * from serienr where kobslinje_id = '$linje_id[$x]' order by serienr";
								$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
								while ($row = db_fetch_array($query)){$sn_antal++;}
								if (($sn_antal>0)&&($antal[$x]<$sn_antal)) {
									 print "<BODY onLoad=\"javascript:alert('Posnr: $posnr_ny[$x] - $varenr[$x] Antal kan ikke v&aelig;re mindre end antal registrerede serienr!')\">";
									$antal[$x]=$sn_antal;
								}
								$qtxt = "select * from serienr where salgslinje_id = '$linje_id[$x]' order by serienr";
								$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
								while ($row = db_fetch_array($query)){$sn_antal--;}
								if (($sn_antal<0)&&($antal[$x]>$sn_antal)&&($art!='KK'))	{
									 print "<BODY onLoad=\"javascript:alert('Posnr: $posnr_ny[$x] - $varenr[$x] Antal kan ikke v&aelig;re st&oslash;rre end antal serienr!')\">";
									$antal[$x]=$sn_antal;
								}
								$qtxt = "select * from serienr where salgslinje_id = '$linje_id[$x]' order by serienr";
								$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
								while ($row = db_fetch_array($query)){$sn_antal++;}
								if (($sn_antal>0)&&($antal[$x]<$sn_antal)&&($art=='KK'))	{
									 print "<BODY onLoad=\"javascript:alert('Posnr: $posnr_ny[$x] - $varenr[$x] Antal kan ikke v&aelig;re mindre end antal serienr!')\">";
									 $antal[$x]=$sn_antal;
								}
							}
							$status=2;
							$reserveret[$x]=0;
							$query = db_select("select * from reservation where linje_id = $linje_id[$x] and batch_salg_id!=0",__FILE__ . " linje " . __LINE__);
							if (!$query) {
							  error_log("no reservations found");
							}else{
								while ($row = db_fetch_array($query))$reserveret[$x]=$reserveret[$x]+$row['antal'];
								$reserveret[$x]=afrund($reserveret[$x],2);
								if ($antal[$x]>=0 && $antal[$x]<$reserveret[$x]) {
									print "<BODY onLoad=\"javascript:alert('Der er $reserveret[$x] reservationer p&aring; varenr. $varenr[$x]: antal &aelig;ndret fra $antal[$x] til $reserveret[$x]!')\">";
									$antal[$x]=$reserveret[$x]; $submit='save'; $status=1;
								}
							}
							
							$tidl_lev[$x]=0;
							$qtxt = "select * from batch_kob where linje_id = '$linje_id[$x]'";
							$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
							while($row = db_fetch_array($query)){
								$tidl_lev[$x]+=$row['antal'];
								$solgt[$x]=-$row['rest'];
							}
							$tidl_lev[$x]=afrund($tidl_lev[$x],2);
							if ($posnr_ny[$x]=="-") {
								if ($tidl_lev[$x]!=0) $posnr_ny[$x]=0;
								elseif ($solgt[$x]!=0) $posnr_ny[$x]=0;
								elseif ($reserveret[$x]!=0) {
									$posnr_ny[$x]=$posnr[$x];
									print "<BODY onLoad=\"javascript:alert('Varenr: $varenr[$x] Der er reserveret varer fra denne varelinje - linjen kan ikke slettes!')\">";
								}
								else {
									db_modify("delete from reservation where linje_id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
									db_modify("delete from ordrelinjer where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
									$posnr_ny[$x]=1;
								}
								if (!$posnr_ny[$x]) {
									$r=db_fetch_array(db_select("select posnr from ordrelinjer where id = '$linje_id[$x]'",__FILE__ . " linje " . __LINE__));
									$posnr_ny[$x]=$r['posnr'];
								}
							} elseif ($antal[$x]>0) {
/* 20150209			if ($antal[$x]<$solgt[$x]) { 20150309
									print "<BODY onLoad=\"javascript:alert('Varenr $varenr[$x]: antal &aelig;ndret fra $antal[$x] til $solgt[$x]!')\">";
									$antal[$x]=$solgt[$x]; $submit = 'save'; $status=1;
								} */
								if ($antal[$x]<$tidl_lev[$x]) {
									print "<BODY onLoad=\"javascript:alert('Varenr $varenr[$x]: antal &aelig;ndret fra $antal[$x] til $tidl_lev[$x]!')\">";
									$antal[$x]=$tidl_lev[$x]; $submit='save'; $status=1;
								}
								if ($leveres[$x]>$antal[$x]-$tidl_lev[$x]) {
									$temp=$antal[$x]-$tidl_lev[$x];
									print "<BODY onLoad=\"javascript:alert('Varenr. $varenr[$x]: antal klar til modtagelse &aelig;ndret fra $leveres[$x] til $temp!')\">";
									$leveres[$x]=$temp; $submit = 'save'; $status=1;
								}
								elseif ($leveres[$x]<0) {
									$temp=0;
									print "<BODY onLoad=\"javascript:alert('Varenr. $varenr[$x]: modtag &aelig;ndret fra $leveres[$x] til $tidl_lev[$x]!')\">";
									$leveres[$x]=$temp; $submit = 'save'; $status=1;
								}
							} else {
								$tidl_lev[$x]=0;
								$qtxt = "select * from batch_kob where linje_id = '$linje_id[$x]'";
								$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
								while($row = db_fetch_array($query)) $tidl_lev[$x]+=$row['antal'];
								if ($antal[$x]>$tidl_lev[$x]) {
									print "<BODY onLoad=\"javascript:alert('Varenr. $varenr[$x]: antal &aelig;ndret fra $antal[$x] til $tidl_lev[$x]!')\">";
									$antal[$x]=$tidl_lev[$x]; $submit = 'save'; $status=1;
								}
								if ($leveres[$x] && $leveres[$x] < $antal[$x] + $tidl_lev[$x]) {
									$tmp1=$leveres[$x]*-1;
									$tmp2=abs($antal[$x]+$tidl_lev[$x]);

									print "<BODY onLoad=\"javascript:alert('Posnr $posnr_ny[$x] :return&eacute;r &aelig;ndret fra $tmp1 til $tmp2!')\">";
									$leveres[$x]=$antal[$x]+$tidl_lev[$x]; $submit = 'save'; $status=1;
								}
								elseif ($leveres[$x] > 0) {
									$tmp1=$leveres[$x]*-1;
									$tmp2=0;
									print "<BODY onLoad=\"javascript:alert('Varenr $varenr[$x]: return&eacute;r &aelig;ndret fra $tmp1 til $tmp2!')\">";
									$leveres[$x]=0; $submit = 'save'; $status=1;
								}
							}
							if (afrund($antal[$x]-$tidl_lev[$x],2)) $status=1;
						} elseif ($posnr_ny[$x]=="-") {
							db_modify("delete from ordrelinjer where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
							$posnr_ny[$x]=1;
						}
					}
					if (!$leveres[$x]){$leveres[$x]=0;}
					$sum=$sum+($pris[$x]-($pris[$x]/100*$rabat[$x]))*$antal[$x];
					if ((!strpos($posnr_ny[$x], '+'))&&($id)) {
						$posnr_ny[$x]=afrund($posnr_ny[$x],0);
						if ($posnr_ny[$x]>=1) {
							db_modify("update ordrelinjer set posnr='$posnr_ny[$x]' where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
						} else {
							print "<BODY onLoad=\"javascript:alert('Hint! Du skal s&aelig;tte et - (minus) som pos nr for at slette en varelinje')\">";
						}
					}
					if (($status<2)||(($antal[$x]>0)&&($status==2)&&($antal[$x]>=$tidl_lev[$x]))||(($antal[$x]<0)&&($status==2)&&($antal[$x]<=$tidl_lev[$x]))) {
						if ($serienr[$x]) $antal[$x]=afrund($antal[$x],0);
						if (! $tidl_lev[$x]) $tidl_lev[$x]=0;
						if ($omvbet[$x]) $omvbet[$x]='on';
						if ($rabat[$x] === '' || $rabat[$x] === null) $rabat[$x] = 0;
						$qtxt = "update ordrelinjer set beskrivelse='$beskrivelse[$x]', antal='$antal[$x]', leveres='$leveres[$x]', ";
						$qtxt.= "leveret='$tidl_lev[$x]', pris='$pris[$x]', rabat='$rabat[$x]', projekt='$projekt[$x]',  ";
						$qtxt.= "omvbet='$omvbet[$x]',lager='$lager'";
						// Only touch batch_due_date/batch_batch_no when this line actually submitted
						// that input - openOrderLines.php doesn't render them for a line whose
						// tracking flag is off, and an unconditional SET was wiping stored batch
						// data for any line whose tracking flag changed since it was last saved
						// (CodeRabbit, PR #608). $batch_due_date[$x]/$batch_batch_no[$x] are set
						// per-line above, NULL when that line's input wasn't submitted.
						if (ifset($batch_due_date, $x) !== NULL) {
							$qtxt.= ",batch_due_date=" . ($batch_due_date[$x] ? "'$batch_due_date[$x]'" : "NULL");
						}
						if (ifset($batch_batch_no, $x) !== NULL) {
							$qtxt.= ",batch_batch_no=" . ($batch_batch_no[$x] !== '' ? "'$batch_batch_no[$x]'" : "NULL");
						}
						$qtxt.= " where id='$linje_id[$x]'";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					} 
#					if ($leveret[$x]!=$tidl_lev[$x]) {
#						db_modify("update ordrelinjer set leveret='$tidl_lev[$x]' where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
#					}
#					if ((strpos($posnr_ny[$x], '+'))&&($id)) indsaet_linjer($id, $linje_id[$x], $posnr_ny[$x]);
				}
			}
			// A new line put after every line the form showed also goes after the lines added since.
			$posnr_ny[0] = order_line_new_position($id, $linesAddedSinceForm, $posnr_ny[0]);
			if ( $posnr_ny[0] > 0 && $submit != 'lookup' ) {
				if (!$varenr[0] && $lev_varenr[0] && $konto_id) {
					$qtxt = "select varer.varenr from varer, vare_lev where vare_lev.lev_varenr = '$lev_varenr[0]' and vare_lev.lev_id = '$konto_id' and vare_lev.vare_id = varer.id";
					if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
						$varenr[0] = $r['varenr'];
					}
				}
				if ($varenr[0] && $konto_id) {
					$qtxt = "select varer.varenr from varer, vare_lev where vare_lev.lev_varenr = '$varenr[0]' and vare_lev.lev_id = '$konto_id' and vare_lev.vare_id = varer.id";
					if ($r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
						$lev_varenr[0] = $varenr[0];
						$varenr[0] = $r['varenr'];
					}
				}

				if ($varenr[0]) {
					$varenr[0]=strtoupper($varenr[0]);
					if ($r=db_fetch_array(db_select("SELECT id,vare_id,variant_type FROM variant_varer WHERE upper(variant_stregkode) = '$varenr[0]'",__FILE__ . " linje " . __LINE__))) {
						$vare_id[0]=$r['vare_id'];
						$variant_type[0]=$r['variant_type'];
						$variant_id[0]=$r['id'];
					} else {
							$variant_type[0]=0;
							$variant_type[0]='';
					}
					if ($variant_type[0] && $vare_id[0]) $string="SELECT * FROM varer WHERE id = '$vare_id[0]'";
					else $string="SELECT * FROM varer WHERE upper(varenr) = '$varenr[0]' or upper(stregkode) = '$varenr[0]'";
					if ($r0 = db_fetch_array(db_select("$string",__FILE__ . " linje " . __LINE__))) {
#						$variant_type[0]=$r0['variant'];
						$vare_id[0]=$r0['id'];
						$varenr[0]=db_escape_string($r0['varenr']);
						$serienr[0]=trim($r0['serienr']);
						$samlevare[0]=trim($r0['samlevare']);
						if (!$beskrivelse[0]) $beskrivelse[0]=db_escape_string($r0['beskrivelse']);
						if (!$enhed[0])$enhed[0]=db_escape_string($r0['enhed']);
						if (!$rabat[0]) $rabat[0]=$r0['rabat'];
						$antal[0] = newLineQuantity($antal[0], $art); # SST-1024: -1 on a credit note
						if (!$rabat[0]) $rabat[0]=0;
						if ($antal[0] > 99999999) {
							alert ("Ulovlig værdi i \"Antal\" ($antal[0])");
							$antal[0] = 1;
						}
						// 20261019 CL/MJ SST-872 Read whatever lev_varenr already holds: it is filled in
						// a few lines above whenever the typed number is also the supplier's number,
						// and gating this on it being empty is what sent MEDSHOP's orders out at the
						// item's 1.390,00 instead of sound-wize's 900,00.
						if (!$konto_id) {
							$qtxt = "select id from adresser where kontonr = '" . db_escape_string($kontonr) . "' and art = 'K'";
							if ($r1=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
								$konto_id=$r1['id'];
							}
						}
						if ($konto_id) {
							$qtxt = "select kostpris, lev_varenr from vare_lev where vare_id = '" . (int)$vare_id[0] . "' and lev_id = '" . (int)$konto_id . "'";
							if ($r1=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
								if (!$pris[0] && (float)$r1['kostpris'] != 0) $pris[0]=$r1['kostpris']; # "0.000" from numeric(15,3) is true in PHP
								// Guarded now: this used to be reached only with lev_varenr empty, so
								// assigning unconditionally would overwrite a number typed on the line.
								if (!$lev_varenr[0]) $lev_varenr[0]=db_escape_string($r1['lev_varenr']);
							}
						}
						// Still the fallback, and still only when nothing above produced a price - a
						// supplier that is not in the list, or is in it with no price of its own.
						if (!$pris[0]) $pris[0]=$r0['kostpris'];
						$pris[0]=$pris[0]*1;
						if ($valuta && $valuta!='DKK') {
							if ($r1=db_fetch_array(db_select("select valuta.kurs from valuta, grupper where grupper.art='VK' and grupper.box1='$valuta' and valuta.gruppe=grupper.kodenr::INT and valuta.valdate <= '$ordredate' order by valuta.valdate desc",__FILE__ . " linje " . __LINE__))) {
								$pris[0]=$pris[0]*100/$r1['kurs'];
							} else {
								$tmp = dkdato($ordredate);
								print "<BODY onLoad=\"javascript:alert('Der er ikke nogen valutakurs for $valuta den $ordredate')\">";
							}
						}
						if ($serienr[0]) $antal[0]=afrund($antal[0],0);
						if ($r1=db_fetch_array(db_select("select gruppe from varer where id = '$vare_id[0]'",__FILE__ . " linje " . __LINE__))) {
							$qtxt = "select box4,box6,box7,box8 from grupper where art = 'VG' and kodenr = '$r1[gruppe]'";
							$qtxt.= "and fiscal_year = '$regnaar'";
							$r2=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
							$bogfkto[0] = $r2['box4'];
							$omvare[0] = $r2['box6'];
							$momsfri[0] = $r2['box7'];
							$lagerfort[0] = $r2['box8'];
						}
						# if (($omvare[0]!=NULL)&&($rabatsats>$r2['box6'])) $rabatsats=$r2['box6'];
						if ($bogfkto[0] && !$momsfri[0]) {
							$r2 = db_fetch_array(db_select("select moms from kontoplan where kontonr = '$bogfkto[0]' and regnskabsaar = '$regnaar'",__FILE__ . " linje " . __LINE__));
							if ($tmp=trim($r2['moms'])) { # f.eks S3
								$tmp=substr($tmp,1); #f.eks 3
								$qtxt = "select box2 from grupper where art = 'SM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
								$r2 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
								if ($r2['box2']) $varemomssats[0]=$r2['box2']*1;
							}	else $varemomssats[0]=$momssats;
						} elseif (!$momsfri[0]) $varemomssats[0]=$momssats;
						else $varemomssats[0]=$momssats;
						if ($variant_type[0]) {
							$varianter=explode(chr(9),$variant_type[0]);
							for ($y=0;$y<count($varianter);$y++) {
								$qtxt = "select variant_typer.beskrivelse as vt_besk,varianter.beskrivelse as var_besk from variant_typer,varianter ";
								$qtxt.= "where variant_typer.id = '$varianter[$y]' and variant_typer.variant_id=varianter.id";
								$r1=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
								$beskrivelse[0].=", ".$r1['var_besk'].":".$r1['vt_besk'];
							}
						}
						if ($samlevare[0]) {
							samlevare($id,$art,$vare_id[0],$antal[0]);
						} else {
							($omlev && $omvare[0])?$omvbet[0]='on':$omvbet[0]=''; #20150415
							// SST-1024: $status is already promoted here when «Godkend» is ticked in the same save.
							$nyLeveres = newLineReceiveQuantity($status, $antal[0]);
							$qtxt = "insert into ordrelinjer "; 
							$qtxt.= "(ordre_id,posnr,varenr,vare_id,beskrivelse,enhed,antal,leveres,pris,";
							$qtxt.= "rabat,serienr,lev_varenr,momsfri,variant_id,samlevare,omvbet,momssats,lager) values ";
							$qtxt.= "('$id','$posnr_ny[0]','$varenr[0]','$vare_id[0]','$beskrivelse[0]','$enhed[0]','$antal[0]',$nyLeveres,";
							$qtxt.= "'$pris[0]','$rabat[0]','$serienr[0]','$lev_varenr[0]','$momsfri[0]','$variant_id[0]',";
							$qtxt.= "'$samlevare[0]','$omvbet[0]',$varemomssats[0],'$lager')";
							db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						}
					} else {
						$submit='Lookup';
					}
				if ($status==2) $status=1;
				}
				elseif ($beskrivelse[0]) {
					$qtxt = "insert into ordrelinjer (ordre_id, posnr, beskrivelse) values ('$id', '$posnr_ny[0]', '$beskrivelse[0]')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					if ($status==2) $status=1;
				}
			}
			// The positions this form wrote may be those of lines it never showed.
			order_lines_keep_added_apart($id, $linesAddedSinceForm);
			if($submit != 'lookup' && $submit != 'split'){
				$query = db_select("select tidspkt from ordrer where id=$id and (hvem='$brugernavn' or hvem='' or hvem is null)",__FILE__ . " linje " . __LINE__);
				if ($row = db_fetch_array($query)) {
					$qtxt="update ordrer set firmanavn='$firmanavn',addr1='$addr1',addr2='$addr2',postnr='" . db_escape_string($postnr ?? '') . "',";
					$qtxt.="bynavn='" . db_escape_string($bynavn ?? '') . "',land='$land',kontakt='$kontakt',lev_navn='$lev_navn',";
					$qtxt.="lev_addr1='$lev_addr1',	lev_addr2='$lev_addr2',lev_postnr='$lev_postnr',lev_bynavn='$lev_bynavn',";
					$qtxt.="lev_kontakt='$lev_kontakt',betalingsdage='$betalingsdage',betalingsbet='$betalingsbet',";
					$qtxt.="cvrnr='$cvrnr',momssats='$momssats',notes='$notes',art='$art',ordredate='$ordredate',";
					if (strlen($levdate)>=6)$qtxt.="levdate='$levdate',";
					$qtxt.="status=$status,ref='$ref',lager='$lager',afd='$afd',fakturanr='$fakturanr',lev_adr='$lev_adr',";
	/* saul ??
					$condition = prepareSearchTerm($fakturanr);
					$qtxt = "select * from ordrer where fakturanr $condition";
	*/
					$qtxt.="hvem = '$brugernavn',tidspkt='$tidspkt',valuta='$valuta',valutakurs='$valutakurs',";
					$qtxt.="email='$email', udskriv_til='$udskriv_til', projekt='$projekt[0]', ";
					if ($formularsprog !== null) $qtxt.="sprog='" . db_escape_string($formularsprog) . "', ";
					$qtxt.="mail_subj='$mail_subj',mail_text='$mail_text',kundeordnr='$kundeordnr' ";
					$qtxt.="where id=$id";
	#				exit;
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}else {
					$query = db_select("select hvem from ordrer where id=$id and hvem != '' and hvem != '$brugernavn'",__FILE__ . " linje " . __LINE__);
					if ($row = db_fetch_array($query)) {
						print "<BODY onLoad=\"javascript:alert('Ordren er overtaget af $row[hvem]')\">"; 
						print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php\">";
					}
				}
			}
		}
		if ( $godkend=='on' && $status==2 ) {
			$opret_ny=0;
			for($x=1; $x<=$linjeantal; $x++) {
				if ($antal[$x]!=$tidl_lev[$x]) {$opret_ny=1;}
			}
			if ($opret_ny==1)	{
				$query = db_select("select hvem from ordrer where id=$id",__FILE__ . " linje " . __LINE__);
				// SST-951: the restordre keeps the language of the order it comes from
				$r_sprog = db_fetch_array(db_select("select sprog from ordrer where id = '" . (int)$id . "'", __FILE__ . " linje " . __LINE__));
				$restSprog = db_escape_string((string)ifset($r_sprog, 'sprog', ''));
				$qtxt = "insert into ordrer ";
				$qtxt.= "(ordrenr, konto_id, kontonr, firmanavn, addr1, addr2, postnr, bynavn, land, kontakt, ";
				$qtxt.= "lev_navn,	lev_addr1, lev_addr2, lev_postnr, lev_bynavn, lev_kontakt, betalingsdage, ";
				$qtxt.= "betalingsbet, cvrnr, notes, art, ordredate, momssats, status, ref, sum, lev_adr, valuta, afd, sprog) values ";
				$qtxt.= "($ordrenr, $konto_id, '$kontonr', '$firmanavn', '$addr1', '$addr2', '" . db_escape_string($postnr ?? '') . "', '" . db_escape_string($bynavn ?? '') . "', '$land', '$kontakt', ";
				$qtxt.= "'$lev_navn',	'$lev_addr1',	'$lev_addr2',	'$lev_postnr',	'$lev_bynavn', '$lev_kontakt', '$betalingsdage', ";
				$qtxt.= "'$betalingsbet', '$cvrnr', '$notes', '$art', '$ordredate', '$momssats', 1, '$ref', '$sum', '$lev_adr', '$valuta', '$afd', '$restSprog')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$query = db_select("select id from ordrer where ordrenr='$ordrenr' order by id desc",__FILE__ . " linje " . __LINE__);
				$row = db_fetch_array($query);
				$ny_id=$row['id'];
				$ny_sum=0;
				for($x=1; $x<=$linjeantal; $x++) {
					if ($antal[$x]!=$tidl_lev[$x]) {
						$diff[$x]=$antal[$x]-$tidl_lev[$x];
						$antal[$x]=$tidl_lev[$x];
						if ($serienr[$x]) $antal[$x]=afrund($antal[$x],0);
						$r1 =	db_fetch_array(db_select("select gruppe from varer where id = '$vare_id[$x]'",__FILE__ . " linje " . __LINE__));
						$qtxt = "select box6,box7 from grupper where art = 'VG' and kodenr = '$r1[gruppe]' and ";
						$qtxt.= "fiscal_year = '$regnaar'";
						$r2 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
						$bogfkto[$x] = $r2['box4'];
						(trim($r2['box6']))?$omvare[$x]='on':$omvare[$x]='';
						$momsfri[$x] = $r2['box7'];
						$lagerfort[$x] = $r2['box8'];
						if ($bogfkto[$x] && !$momsfri[$x]) {
							$r2 = db_fetch_array(db_select("select moms from kontoplan where kontonr = '$bogfkto[$x]' and regnskabsaar = '$regnaar'",__FILE__ . " linje " . __LINE__));
							if ($tmp=trim($r2['moms'])) { # f.eks S3
								$tmp=substr($tmp,1); #f.eks 3
								$qtxt = "select box2 from grupper where art = 'SM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
								$r2 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
								if ($r2['box2']) $varemomssats[$x]=$r2['box2']*1;
							}	else $varemomssats[$x]=$momssats;
						} elseif (!$momsfri[$x]) $varemomssats[$x]=$momssats;
						else $varemomssats[$x]=$momssats;
				
						db_modify("insert into ordrelinjer (ordre_id, posnr, varenr, vare_id, beskrivelse, enhed, antal, pris, rabat, serienr, lev_varenr, momsfri,projekt,momssats,lager) values ('$ny_id', '$posnr_ny[$x]', '$varenr[$x]', '$vare_id[$x]', '$beskrivelse[$x]', '$enhed[$x]', '$diff[$x]', '$pris[$x]', '$rabat[$x]', '$serienr[$x]', '$lev_varenr[$x]','$momsfri[$x]','$projekt[$x]','$varemomssats[$x]','$lager')",__FILE__ . " linje " . __LINE__);
						db_modify("update ordrelinjer set antal=$antal[$x] where id = $linje_id[$x]",__FILE__ . " linje " . __LINE__);
						$ny_sum=$ny_sum+$diff[$x]*($pris[$x]-$pris[$x]*$rabat[$x]/100);
					}
				}
				db_modify("update ordrer set sum=$ny_sum where id = $ny_id",__FILE__ . " linje " . __LINE__);
			}
		}
		if ($submit == 'copy' || $submit == 'credit') {
#			if ($kred_ord_id) {
#				db_modify("update ordrer set kred_ord_id='$kred_ord_id' where id='$id'",__FILE__ . " linje " . __LINE__);}
			for($x=1; $x<=$linjeantal; $x++) {
#				$posnr[$x]=$x;	
				if (!$vare_id[$x] && $varenr[$x]) {
					$query = db_select("select id from varer where varenr = '$varenr[$x]' or stregkode = '$varenr[$x]'",__FILE__ . " linje " . __LINE__);
					if ($row = db_fetch_array($query)) $vare_id[$x]=$row['id'];
				}
				if ($submit == 'credit' && $vare_id[$x] && !$hurtigfakt) {
					$antal[$x]=0;
					$query = db_select("select rest from batch_kob where vare_id = '$vare_id[$x]' and ordre_id = $kred_ord_id",__FILE__ . " linje " . __LINE__);
					while ($row = db_fetch_array($query)) $antal[$x]=$antal[$x]-$row['rest'];
				} elseif ($hurtigfakt && $submit == 'credit' && $antal[$x]) $antal[$x]=$antal[$x]*-1;
				if ($serienr[$x]) $serienr[$x]="on";
				if ($varemomssats[$x]=='') $varemomssats[$x]=find_varemomssats($linje_id[$x]); #20141106
				if ($vare_id[$x]) {
					db_modify("insert into ordrelinjer (ordre_id,posnr,varenr,vare_id,beskrivelse,enhed,antal,pris,rabat,serienr,lev_varenr,momsfri,kred_linje_id,momssats,lager) values ('$id','$x','$varenr[$x]','$vare_id[$x]','$beskrivelse[$x]','$enhed[$x]',$antal[$x],'$pris[$x]','$rabat[$x]','$serienr[$x]','$lev_varenr[$x]','$momsfri[$x]','$linje_id[$x]','$varemomssats[$x]','$lager')",__FILE__ . " linje " . __LINE__);
				} else {
					db_modify("insert into ordrelinjer (ordre_id,posnr,beskrivelse,enhed) values ('$id','$x','$beskrivelse[$x]','$enhed[$x]')",__FILE__ . " linje " . __LINE__);
				}
			}
		} 
		$vis=1;
		if ( $submit == 'postNow' && $bogfor!=0 && $status==2 ) {
			if ($valuta && $valuta!='DKK') {
				if ($r= db_fetch_array(db_select("select valuta.kurs from valuta, grupper where grupper.art='VK' and grupper.box1='$valuta' and valuta.gruppe=grupper.kodenr::INT and valuta.valdate <= '$ordredate' order by valuta.valdate desc",__FILE__ . " linje " . __LINE__))) {
					$valutakurs=$r['kurs'];
				} else {
					$valutakurs='';
				}
			} else $valutakurs=100;
			if (!$valutakurs) {
				$tmp = dkdato($ordredate);
				print "<BODY onLoad=\"javascript:alert('Der er ikke nogen valutakurs for $valuta den $ordredate')\">";
			} elseif(!$fakturanr) print "<BODY onLoad=\"javascript:alert('Fakturanummer mangler')\">";
			else {
				db_modify("update ordrer set valutakurs = '$valutakurs' where id = '$id'",__FILE__ . " linje " . __LINE__);
				$linjeantal=0;
				$q = db_select("select id from ordrelinjer where ordre_id = '$id' order by posnr",__FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$linjeantal++;
					$linje_id[$linjeantal]=$r['id'];
				}
				for ($x=1;$x<=$linjeantal;$x++) {
					db_modify("update ordrelinjer set posnr = '$x' where id = '$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
				}
				if (!$linjeantal) print "<BODY onLoad=\"javascript:alert('Du kan ikke fakturere uden ordrelinjer')\">";
				else print "<meta http-equiv=\"refresh\" content=\"0;URL=bogfor.php?id=$id\">";
			}
		}
		transaktion("commit");
	}
	if ($submit == 'print') {
		$id=if_isset($_POST['id']);
		if (if_isset($_POST['status'])) $status=$_POST['status'];
		$ps_fil="formularprint.php";
		if ($status < 1) $formular=12;
		elseif ($status < 3) $formular=13;
		else $formular=14;
  	$udskriv_til=(($_POST['udskriv_til'] && $_POST['email'])?$_POST['udskriv_til']:'PDF');
print "<meta http-equiv=\"refresh\" content=\"0;URL=$ps_fil?id=$id&formular=$formular&udskriv_til=$udskriv_til\">\n";
	}
########################## OPSLAG / lookup ################################

	if ($submit == 'lookup') {
		// Refresh order ownership before lookup
		if ($id && $bruger_id=='-1') { // only admin can modify this as the owner can already do that above
			db_modify("update ordrer set hvem = '$brugernavn', tidspkt='$tidspkt' where id = '$id'",__FILE__ . " linje " . __LINE__);
		}
		

		include("../includes/kreditorOrderFuncIncludes/accountLookup.php");
		
		if ((strstr($fokus,'kontonr'))&&(!$id)) {kontoopslag($sort, $fokus, $id, $kontonr);}
		if ((strstr($fokus,'firmanavn'))&&(!$id)) {kontoopslag($sort, $fokus, $id, $firmanavn);}
		if ((strstr($fokus,'addr1'))&&(!$id)) {kontoopslag($sort, $fokus, $id, $addr1);}
		if ((strstr($fokus,'addr2'))&&(!$id)) {kontoopslag($sort, $fokus, $id, $addr2);}
		if ((strstr($fokus,'postnr'))&&(!$id)) {kontoopslag($sort, $fokus, $id, $postnr);}
		if ((strstr($fokus,'bynavn'))&&(!$id)) {kontoopslag($sort, $fokus, $id, $bynavn);}
		#if ((strstr($fokus,'vare'))&&($art!='DK')) {vareopslag($sort, 'varenr', $id, $vis, $ref, $varenr[0],$lager);}
		#if ((strstr($fokus,'besk'))&&($art!='DK')) {vareopslag($sort, 'beskrivelse', $id, $vis, $ref, $beskrivelse[0],$lager);}
		##############

		if (!$sort) {
			$sort = 'varenr';
		}
		
		if ($sort && $fokus && (strstr($fokus,'vare') || strstr($fokus,'besk') ) ) {
			
			$bordnr_param = isset($bordnr) && $bordnr ? "&bordnr=$bordnr" : "";
			$url = "productLookup.php?id=$id&art=$art&sort=$sort&fokus=$fokus&vis_kost=$vis_kost&ref=" . urlencode($ref) . "$bordnr_param";
			if (isset($afd_lager)) $url .= "&lager=$afd_lager";
			if ($konto_id) $url .= "&konto_id=$konto_id&kontonr=" . urlencode($kontonr) . "&vis=1&firmanavn=" . urlencode($firmanavn);
			if (strstr($fokus, 'lev_varenr') && $lev_varenr[0]) $url .= "&find=" . urlencode($lev_varenr[0]);
			elseif (strstr($fokus, 'vare') && $varenr[0]) $url .= "&find=" . urlencode($varenr[0]);
			elseif (strstr($fokus, 'besk') && $beskrivelse[0]) $url .= "&find=" . urlencode($beskrivelse[0]);
			// Pass search values directly as grid search params so they appear in the column inputs
			$grid_valg = isset($_COOKIE['valg']) ? $_COOKIE['valg'] : '';
			$grid_id = "KPductLookup_$grid_valg";
			if ($konto_id && $firmanavn) $url .= "&search[$grid_id][firmanavn]=" . urlencode($firmanavn);
			if (strstr($fokus, 'lev_varenr') && $lev_varenr[0]) $url .= "&search[$grid_id][lev_varenr]=" . urlencode($lev_varenr[0]);
			elseif (strstr($fokus, 'vare') && $varenr[0]) $url .= "&search[$grid_id][varenr]=" . urlencode($varenr[0]);
			header("Location: $url");
			exit; 

		}
		##############
		if (strstr($fokus,'kontakt')){ansatopslag($sort, $fokus, $id, $vis);}
	}

##########################BOGFOR################################

	if ( ($submit=='receive' || $submit=='return') && $bogfor!=0 ) {
		$query = db_select("select * from ordrelinjer where ordre_id = '$id'",__FILE__ . " linje " . __LINE__);
		if (!$row = db_fetch_array($query)) {Print "Du kan ikke modtage uden ordrelinjer";}
		else {print "<meta http-equiv=\"refresh\" content=\"0;URL=modtag.php?id=$id\">";}
	}
	if ($popup) print "<meta http-equiv=\"refresh\" content=\"3600;URL=../includes/luk.php\">";
	else print "<meta http-equiv=\"refresh\" content=\"3600;URL=ordreliste.php\">";
	echo "<script>console.log('bogfor: $bogfor');</script>";
	
	ordreside($id);


######################################################################################################################################

function ordreside($id) {

	global $art;
	global $bogfor,$brugernavn,$charset;
	global $db,$fokus;
	global $krediteret;
	global $labelprint;
	global $menu,$momssum;
	global $returside,$regnaar;
	global $sort,$sprog_id,$submit;

	$lager = $betalingsdage = $fakturanr = $gruppe = $kred_ord_id = $konto_id = $momssats = $ordrenr = $status = 0;
	$addr1 = $addr2 = $betalingsbet = $bynavn = $cvrnr = $firmanavn = $kontakt = $kontonr = $land = '';
	$lev_navn = $lev_addr1 = $lev_addr2 = $lev_bynavn = $lev_kontakt = $lev_postnr = $levdato = '';
	$momssats = $omlev = $ordredato = $postnr = $ref = $valuta = $vis_projekt = '';
	# Also read by orderIncludes/openOrder.php and openOrderData.php; only an opened order (if ($id) below) sets them.
	$afd = $email = $kundeordnr = '';
	$udskriv_til = 'PDF';
	$projekt = array('');
	$attachId = array();
	$formularsprog = '';
	
	$antal = $posnr = $salgspris = array();
	$ordre_id=0;

	$r=db_fetch_array(db_SELECT("select box4 from grupper where art = 'DIV' and kodenr = '3'",__FILE__ . " linje " . __LINE__));
	$hurtigfakt=$r['box4'];

	if (!$id) $fokus='kontonr';

	print "<form name='ordre' action='ordre.php' method='post'>";
	// Read before the lines are drawn, and printed before the fields each line repeats (max_input_vars).
	if ($id) print "<input type='hidden' name='order_lines_drawn' value='" . order_lines_drawn($id) . "'>";
	print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";

	if ($id) {
		$q = db_select("select * from ordrer where id = '$id'",__FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		$ordre_id      = $r['id'];
		$kontonr       = $r['kontonr'];
		$konto_id      = $r['konto_id'];
		$firmanavn     = $r['firmanavn'];
		$addr1         = $r['addr1'];
		$addr2         = $r['addr2'];
		$postnr        = $r['postnr'];
		$bynavn        = $r['bynavn'];
		$land          = $r['land'];
		$kontakt       = $r['kontakt'];
		$kundeordnr    = $r['kundeordnr'];
		$lev_navn      = $r['lev_navn'];
		$lev_addr1     = $r['lev_addr1'];
		$lev_addr2     = $r['lev_addr2'];
		$lev_postnr    = $r['lev_postnr'];
		$lev_bynavn    = $r['lev_bynavn'];
		$lev_kontakt   = $r['lev_kontakt'];
		$cvrnr         = $r['cvrnr'];
		$ean           = $r['ean'];
		$institution   = $r['institution'];
		$betalingsbet  = $r['betalingsbet'];
		$betalingsdage = $r['betalingsdage'];
		$valuta        = $r['valuta'];
		$projekt[0]    = $r['projekt'];
		$valutakurs    = $r['valutakurs'];
		$modtagelse    = $r['modtagelse'];
		$ref           = trim($r['ref']);
		$lager         = $r['lager'];
		$afd           = $r['afd'] ?? 0;

		// If afd is not set on the order, look up from the current user
		if (!$afd) {
			$qtxt_afd = "select ansat_id from brugere where brugernavn = '$brugernavn'";
			$r_afd = db_fetch_array(db_select($qtxt_afd, __FILE__ . " linje " . __LINE__));
			if ($r_afd && $r_afd['ansat_id']) {
				$r_ansat = db_fetch_array(db_select("select afd from ansatte where id = '" . $r_afd['ansat_id'] . "'", __FILE__ . " linje " . __LINE__));
				if ($r_ansat) {
					$afd = $r_ansat['afd'];
				}
			}
		}
		$afd = (int)$afd;

		// Set lager based on afd if lager is not already set
		if (!$lager && $afd) {
			$r_afd_lager = db_fetch_array(db_select("select box1 from grupper where kodenr='$afd' and art = 'AFD'", __FILE__ . " linje " . __LINE__));
			if ($r_afd_lager && $r_afd_lager['box1']) {
				$lager = (int)$r_afd_lager['box1'];
			}
		}
		$fakturanr     = $r['fakturanr'];
		$lev_adr       = $r['lev_adr'];
		$ordrenr       = $r['ordrenr'];
		$kred_ord_id   = $r['kred_ord_id'];
		$searchedAccountNr = $_GET['kontonr'] ?? NULL;
		if($searchedAccountNr) $kontonr = $searchedAccountNr;
		
		if($r['ordredate']) $ordredato=dkdato($r['ordredate']);
		else $ordredato = date("d-m-y");
		if ($r['levdate']) $levdato=dkdato($r['levdate']);
		$momssats      = $r['momssats'];
		$status        = $r['status'];
		if (!$status) $status=0;
		$art           = $r['art'];
		$omlev         = $r['omvbet'];
		$document      = $r['dokument'];
		$email         = $r['email'];
		$formularsprog = $r['sprog'];
		if ($email && $r['udskriv_til']) $udskriv_til = $r['udskriv_til'];
		else $udskriv_til = 'PDF';
		$mail_subj=$r['mail_subj']; #20230105
		$mail_text=str_replace("<br>","\n",$r['mail_text']); #20230105
		if (!$valuta) {
			$valuta      = 'DKK';
			$valutakurs  = 100;
		}
		$x = 0;
		$query = db_select("select id, ordrenr from ordrer where kred_ord_id = '$id' and art ='KK'",__FILE__ . " linje " . __LINE__);
		while ($row2 = db_fetch_array($query)) {
			$x++;
			if ($x>1) $krediteret = $krediteret.", ";
			$krediteret=$krediteret."<a href=ordre.php?id=$row2[id]>$row2[ordrenr]</a>";
		}
		if ($status<3) $fokus='vare0';
		else $fokus='';
	}
	$x = 0;
	if ($r=db_fetch_array(db_select("select id from adresser where art = 'S'",__FILE__ . " linje " . __LINE__))) {
		$q2=db_select("select navn from ansatte where konto_id = '$r[id]' and lukket != 'on' order by navn",__FILE__ . " linje " . __LINE__);
			while ($r2=db_fetch_array($q2)) {
			$ansatte_navn[$x]=$r2['navn'];
			$x++;
		} 
	} else alert ("Stamdata mangler");
	$x = 0;
	$lager_nr = array();
	// 20261007 MJ SST-829 One entry per warehouse. Creating an accounting year used to copy
	// the LG rows into it, so a tenant with ten warehouses and two years had two rows for
	// each and this dropdown offered every warehouse twice. Preferring the current year and
	// then the newest row matches how Indstillinger picks the definition to edit
	// (systemdata/syssetup.php). Keyed on kodenr alone: pairing it with beskrivelse, as
	// productLookup.php does, still duplicates once a later year's copy has been renamed.
	$qtxt = "select kodenr,beskrivelse from grupper where art='LG' ";
	$qtxt.= "order by kodenr, case when fiscal_year = " . (int)$regnaar . " then 0 else 1 end, ";
	$qtxt.= "coalesce(fiscal_year,0) desc, id desc";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	$set_lagre = array();
	while ($r=db_fetch_array($q)) {
		if (isset($set_lagre[$r['kodenr']])) continue;
		$set_lagre[$r['kodenr']] = 1;
		$lager_nr[$x]=$r['kodenr'];
		$lager_navn[$x]=$r['beskrivelse'];
		$x++;
	}
	$lager = (int)$lager;
	if ($submit == 'credit' || $art=='KK') {
		$qtxt = "select ordrenr from ordrer where id = '$kred_ord_id'";
		$query = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query);
		sidehoved($id, "$returside", "", "", "Leverand&oslash;r kreditnota $ordrenr (kreditering af ordre nr: <a href=ordre.php?id=$kred_ord_id>$row2[ordrenr]</a>)");
	} elseif ($krediteret) {
		sidehoved($id, "$returside", "", "", "Leverand&oslash;rordre $ordrenr (krediteret p&aring; KN nr: $krediteret)");
	}	else {
		sidehoved($id, "$returside", "", "", "Leverand&oslash;rordre $ordrenr");
	}
	if (!$status) $status=0;
	print "<input type=\"hidden\" name=\"ordrenr\" value=\"$ordrenr\">";
	print "<input type=\"hidden\" name=\"fakturanr\" value=\"$fakturanr\">";
	print "<input type=\"hidden\" name=\"status\" value=\"$status\">";
	print "<input type=\"hidden\" name=\"id\" value=\"$id\">";
	print "<input type=\"hidden\" name=\"art\" value=\"$art\">";
	// print "<input type=\"hidden\" name=momssats value=$momssats>";
	print "<input type=\"hidden\" name=\"konto_id\" value=\"$konto_id\">";
	print "<input type=\"hidden\" name=\"kred_ord_id\" value=\"$kred_ord_id\">";
	print "<input type=\"hidden\" name=\"lager\" value=\"$lager\">";
	print "<input type=\"hidden\" name=\"afd\" value=\"$afd\">";
	print "<input type=\"hidden\" name=\"omlev\" value=\"$omlev\">";

	if ($status>=3) {
		include(__DIR__ . '/orderIncludes/closedOrder.php');
	} else {
		if ($submit == 'split') {
			include(__DIR__ . '/orderIncludes/splitOrder.php');
		} else {
			include(__DIR__ . '/orderIncludes/openOrder.php');
			include(__DIR__ . '/orderIncludes/openOrderLines.php');
		}
	}
            print "</tbody>
            </table>
            </td>
            </tr>\n";
            print "</form>";
    print "</tbody>
    </table>
    </td>
    </tr>
    </tbody>
    </table>
    </td>
    </tr>\n";
    print "<tr>
        <td></td>
    </tr>\n";


}# end function ordreside
######################################################################################################################################

######################################################################################################################################
function ansatopslag($sort, $fokus, $id){

	global $bgcolor,$bgcolor5;
	global $charset;
	global $memu;
	global $sprog_id;

	if ($menu=='T') {
		include_once '../includes/top_header.php';
		include_once '../includes/top_menu.php';
	}

	sidehoved($id, "../kreditor/ordre.php", "../kreditor/kreditorkort.php", $fokus, "Leverand&oslash;rordre $id");
	# print"<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
	# print"<tr>
	//<td valign=\"top\">";
	print"<table cellpadding='1' cellspacing='1' border='0	' width='100%' valign='top'
	class='dataTable'>";
	print"<tbody>
	<tr>";
	print"<td><b><a
				href=ordre.php?sort=navn&funktion=ansatOpslag&x=$x&fokus=$fokus&id=$id>Navn</b>
	</td>";
	print"<td><b><a
				href=ordre.php?sort=tlf&funktion=ansatOpslag&x=$x&fokus=$fokus&id=$id>Lokal</b>
	</td>";
	print"<td><b><a
				href=ordre.php?sort=mobil&funktion=ansatOpslag&x=$x&fokus=$fokus&id=$id>Mobil</b>
	</td>";
	print"<td><b><a
				href=ordre.php?sort=email&funktion=ansatOpslag&x=$x&fokus=$fokus&id=$id>E-mail</b>
	</td>";
	print" </tr>\n";


	$sort = $_GET['sort'];
	if (!$sort) $sort = "navn";
	if (!$id) $id = '0'; # <- 2009.05.10

	$query = db_select("select konto_id from ordrer where id = $id",__FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	$konto_id = $row['konto_id']*1; # <- 2009.05.10

	$query = db_select("select * from ansatte where konto_id = $konto_id order by $sort",__FILE__ . " linje " . __LINE__); # <- 2009.05.10
	while ($row = db_fetch_array($query))	{
		if ($linjebg!=$bgcolor){$linjebg=$bgcolor; $color='#000000';}
		else {$linjebg=$bgcolor5; $color='#000000';}
		print "<tr bgcolor=\"$linjebg\">";
		print "<td><a href='ordre.php?fokus=$fokus&id=$id&kontakt=$row[navn]'>".htmlentities($row['navn'],ENT_COMPAT,$charset)."</a></td>";
		print "<td> $row[tlf]</td>";
		print "<td> $row[mobil]</td>";
		print "<td> $row[email]</td>";
		print "</tr>\n";
	}

	print "</tbody></table></td></tr></tbody></table>";

	if ($menu=='T') {
		include_once '../includes/topmenu/footer.php';
	} else {
		include_once '../includes/oldDesign/footer.php';
	}

	exit;
}
######################################################################################################
function vareopslag($sort, $fokus, $id, $vis, $ref, $find, $lager) {
	global $bgcolor,$bgcolor5;
	global $charset;
	global $konto_id,$kontonr;
	global $linjebg;
	global $menu;
	global $sprog_id,$x; #20210716

	if ($menu=='T') {
		include_once '../includes/top_header.php';
		include_once '../includes/top_menu.php';
	}

	if ($find) $find=str_replace("*","%",$find);

	if (!$konto_id) {
		if ((!$kontonr)&&($id)) {
			$query = db_select("select kontonr from ordrer where id = $id",__FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) $kontonr=trim($row[kontonr]);
		}
		if ($kontonr) {
			$query = db_select("select id from adresser where kontonr = '$kontonr' and art = 'K'",__FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) $konto_id=$row[id];
		}
	}

	sidehoved($id, "../kreditor/ordre.php", "../lager/varekort.php", "$fokus&leverandor=$konto_id", "Leverand&oslash;rordre $id");
	#	print"<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
	#	print"<tr><td valign=\"top\">";
	$listeantal=0;
	if ($id) {
		$q=db_select("select id,beskrivelse from grupper where art='PL' and box4='on' and box1='$konto_id' order by beskrivelse",__FILE__ . " linje " . __LINE__);
		while ($r=db_fetch_array($q)) {
			$listeantal++;
			$prisliste[$listeantal]=$r['id'];
			$listenavn[$listeantal]=$r['beskrivelse'];
		}
		print "<table cellpadding='1' cellspacing='1' border='0' width='100%' valign='top' class='dataTable'><tbody><tr>";
		if ($listeantal) {
			print "<form name=\"prisliste\" action=\"../includes/prislister.php?start=0&ordre_id=$id&fokus=$fokus\" method=\"post\">";
			print "<td><select name=prisliste>";
			for($x=1;$x<=$listeantal;$x++) print "<option value=\"$prisliste[$x]\">$listenavn[$x]</option>";
			print "</select><input type = 'submit' style = 'width:120px;'name=\"prislist\" value=\"Vis\"></td>"; 
		}
	}

	print"<table cellpadding=\"1\" cellspacing=\"1\" border=\"0\" width=\"100%\" valign = \"top\" class='dataTable'>";
	print"<tbody><tr>";
	print"<td><b><a href=ordre.php?sort=varenr&funktion=lookup&x=$x&fokus=$fokus&id=$id&vis=$vis&lager=$lager>".findtekst(917, $sprog_id)."</a></b></td>";
	print"<td><b> ".findtekst(945, $sprog_id)."</b></td>";
	print"<td><b><a href=ordre.php?sort=beskrivelse&funktion=lookup&x=$x&fokus=$fokus&id=$id&vis=$vis&lager=$lager>".findtekst(914,$sprog_id)."</a></b></td>";
	print"<td align=right><b><a href=ordre.php?sort=salgspris&funktion=lookup&x=$x&fokus=$fokus&id=$id&vis=$vis&lager=$lager>".findtekst(949, $sprog_id)."</a></b></td>";
	print"<td align=right><b> ".findtekst(950, $sprog_id)."</b></td>";
	print"<td align=right><b> ".findtekst(980, $sprog_id)."</b></td>";
	#	print"<td width=2%></td>";
	print"<td align><b> ".findtekst(966, $sprog_id)."</b></td>";
	if ($kontonr)	{
		if ($vis) {print"<td align=right><a href=ordre.php?sort=$sort&funktion=lookup&x=$x&fokus=$fokus&id=$id&lager=$lager><span title='".findtekst(1517, $sprog_id)."'>".findtekst(565, $sprog_id)."</span></a></td>";}
		else {print"<td align=right><a href=ordre.php?sort=$sort&funktion=lookup&x=$x&fokus=$fokus&id=$id&vis=1&lager=$lager><span title='".findtekst(1518, $sprog_id)."'>".findtekst(1519, $sprog_id)."</span></a></td>";}
	}
		print" </tr>\n";

	$sort = if_isset($_GET['sort']);
	if (!$sort) $sort = 'varenr';


	$vare_id=array();
	if (($vis)&&($konto_id)) {
		$temp=" and lev_id = ".$konto_id;
	}

	$y=0;
	$skjul_vare_id=array();
	$vis_vare_id=array();
	$query = db_select("select * from vare_lev",__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		$y++;
		if (!$konto_id || !$vis || $row['lev_id']==$konto_id || $row['lev_id']=='0') {
			$vis_vare_id[$y]=$row['vare_id'];
		}	else $skjul_vare_id[$y]=$row['vare_id'];
	}

	if (!$sort) $sort = 'varenr';

	if (!$kontonr){$x++;}
	elseif ($x>1) {print "<td colspan=9><hr></td>";}
	if ($find) {
		$query = db_select("select * from varer where lukket != '1' and $fokus like '$find' order by $sort",__FILE__ . " linje " . __LINE__);
	}
	else {
		$query = db_select("select * from varer where lukket != '1' order by $sort",__FILE__ . " linje " . __LINE__);
	}
	$vist=0;
	while ($row = db_fetch_array($query)) {
		$vare_id=$row['id'];
		if (($konto_id && !in_array($vare_id,$skjul_vare_id)) || in_array($vare_id,$vis_vare_id)) {
			$varenr=db_escape_string(trim($row['varenr']));
			$x=0;
			$query2 = db_select("select * from vare_lev where vare_id = $row[id] $temp",__FILE__ . " linje " . __LINE__);
			while ($row2 = db_fetch_array($query2)) {
				$x++;
				$y++;
				if ($linjebg!=$bgcolor){$linjebg=$bgcolor; $color='#000000';}
				else {$linjebg=$bgcolor5; $color='#000000';}
				print "<tr bgcolor=\"$linjebg\">";
				print "<td><a href=\"ordre.php?vare_id=$vare_id&fokus=$fokus&konto_id=$row2[lev_id]&id=$id&lager=$lager\">".htmlentities($varenr,ENT_COMPAT,$charset)."</a></td>";
				print "<td>$row[enhed]<br></td>";
				print "<td> $row[beskrivelse]<br></td>";
				$salgspris=dkdecimal($row['salgspris'],2);
				print "<td align=right> $salgspris<br></td>";
				$kostpris=dkdecimal($row2['kostpris'],2);
				print "<td align=right> $kostpris<br></td>";
				if ($lager>=1){
					$q2 = db_select("select * from batch_kob where vare_id=$vare_id and rest>0 and lager=$lager",__FILE__ . " linje " . __LINE__);
					while ($r2 = db_fetch_array($q2)) {
						$q3 = db_select("select * from reservation where batch_kob_id=$r2[id]",__FILE__ . " linje " . __LINE__);
						while ($r3 = db_fetch_array($q3)) {$reserveret=$reserveret+$r3[antal];}
					}
					$linjetext="<span title= '".findtekst(1520, $sprog_id).": $reserveret'>";
					if ($r2= db_fetch_array(db_select("select beholdning from lagerstatus where vare_id=$row[id] and lager=$lager",__FILE__ . " linje " . __LINE__))) {
						print "<td align=right>$linjetext $r2[beholdning] &nbsp;</span></td>";
					} else print "<td align=right>$linjetext 0 &nbsp;</span></td>";
				}
				else {print "<td align=right> $row[beholdning] &nbsp;</td>"; }
#			print "<td></td>";

				$levquery = db_select("select kontonr, firmanavn from adresser where id=$row2[lev_id]",__FILE__ . " linje " . __LINE__);
				if ($levrow = db_fetch_array($levquery)){
					print "<td>".htmlentities($levrow['firmanavn'],ENT_COMPAT,$charset)."</td>";
				}
				else {
					print "<td></td>";
				}
				print "<td align=right><a
				href=\"../lager/varekort.php?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus&id=$row[id]&lager=$lager\">Ret</a>
				</td>";
				print "
				</tr>\n";
				$vist=1;
			}
			// if ($konto_id && $y==1) print "
			// <meta http-equiv=\"refresh\"
			// content=\"0;URL=ordre.php?vare_id=$vare_id&fokus=$fokus&konto_id=$row2[lev_id]&id=$id\">";
		}

		if ($kontonr && !$vist && $row['samlevare']!='on' && !in_array($vare_id,$skjul_vare_id)) {

			# if ((!in_array($row[id], $vare_id))&&($vist==0)&&($row['samlevare']!='on')&&($konto_id)) {
			if ($linjebg!=$bgcolor){$linjebg=$bgcolor; $color='#000000';}
			else {$linjebg=$bgcolor5; $color='#000000';}
			print "<tr bgcolor=\"$linjebg\">";
			print "<td><a href=\"ordre.php?vare_id=$vare_id&fokus=$fokus&id=$id&lager=$lager\">$row[varenr]</a></td>
			";
			print "<td>$row[enhed]<br></td>";
			print "<td> ".htmlentities($row['beskrivelse'],ENT_COMPAT,$charset)."<br></td>";
			$salgspris=dkdecimal($row['salgspris'],2);
			print "<td align=right> $salgspris<br></td>";
			$kostpris=dkdecimal($row['kostpris'],2);
			print "<td align=right> $kostpris<br></td>";
			print "<td></td>
			<td></td>";
			print "<td align=right><a
			href=\"../lager/varekort.php?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus&id=$row[id]&lager=$lager\">Ret</a>
			</td>";
			print "
			</tr>\n";
		}
	}
	print "
		</tbody>
	</table>
	</td>
	</tr>
	</tbody>
	</table>";
	print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";

	if ($menu=='T') {
		include_once '../includes/topmenu/footer.php';
	} else {
		include_once '../includes/oldDesign/footer.php';
	}

	exit;
}
######################################################################################################################################
function sidehoved($id, $returside, $kort, $fokus, $tekst) {
	global $bgcolor2;
	global $brugernavn;
	global $color;
	global $menu;
	global $sprog_id;
	global $top_bund;
	global $valg;
	global $sessionLockToken;

	$title= 'Leverandør ordre';
	$alerttekst=findtekst(154,$sprog_id);

	// 20260908 SZ SST-755: append the row's current tidspkt to every Luk link so
	// includes/luk.php can confirm this tab still holds the lock before releasing it.
	// 20260923 SZ SST-755 (CodeRabbit): now appends &lockToken instead - $sessionLockToken is
	// one random value per render, reused for the unload beacon too, so a second tab on the
	// same order that hasn't saved anything yet (and so still shares this tab's tidspkt) no
	// longer shares a valid release credential.
	$sidehovedLockToken = NULL;
	if ($id) {
		$sidehovedLockRow = db_fetch_array(db_select("select tidspkt from ordrer where id=" . (int)$id . " and hvem='$brugernavn'", __FILE__ . " linje " . __LINE__));
		if ($sidehovedLockRow && $sidehovedLockRow['tidspkt'] !== '' && $sidehovedLockRow['tidspkt'] !== null) {
			$sidehovedLockToken = $sessionLockToken;
			refresh_lock_token('ordrer', (int)$id, $brugernavn, $sidehovedLockToken, $sidehovedLockRow['tidspkt']);
		}
	}
	$sidehovedTidspktQs = $sidehovedLockToken !== null ? "&lockToken=" . urlencode($sidehovedLockToken) . "&tidspkt=" . urlencode($sidehovedLockRow['tidspkt']) : "";

	include("../includes/topline_settings.php");
	print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";

	if ($menu=='T') {
		include_once '../includes/top_header.php';
		include_once '../includes/top_menu.php';
		print "<div id=\"header\">";
		if ($kort) print "<div class=\"headerbtnLft headLink\"><a href=../kreditor/ordre.php?id=$id&fokus=$fokus
				accesskey=L title='Klik her for at komme tilbage'><i class='fa fa-close fa-lg'></i>
				&nbsp;".findtekst(30,$sprog_id)."</a></div>";
		else print "<div class=\"headerbtnLft headLink\"><a
				href=\"javascript:confirmClose('../includes/luk.php?returside=$returside&tabel=ordrer&id=$id$sidehovedTidspktQs','$alerttekst')\"
				accesskey=L title='Klik her for at komme tilbage'><i class='fa fa-close fa-lg'></i>
				&nbsp;".findtekst(30,$sprog_id)."</a></div>";
		print "<div class=\"headerTxt\">$title</div>";
		if (($kort!="../lager/varekort.php" && $returside != "ordre.php")&&($id)) {
			print "<div class=\"headerbtnRght
				headLink\"><a accesskey=N
				href=\"javascript:confirmClose('ordre.php?returside=ordreliste.php','$alerttekst')\"
				title='Klik her for at lave ny ordre'><i class='fa fa-plus-square fa-lg'></i></a></div>";
		} elseif (($kort=="../lager/varekort.php" && $returside == "ordre.php")&&($id)) {
			print "<div
				class=\"headerbtnRghtheadLink\"><a accesskey=N href=\"$kort?returside=$returside&ordre_id=$id\"
				title='Klik her for at lave ny ordre'><i class='fa fa-plus-square fa-lg'></i></a></div>";
		} elseif ($kort=="../kreditor/kreditorkort.php") {
			print "<div class=\"headerbtnRght headLink\"><a accesskey=V href=kreditorvisning.php
				title='Klik her for at ændre visning'><i class='fa fa-gear fa-lg'></i></a> &nbsp; <a accesskey=N
				href=\"javascript:confirmClose('$kort?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus','$alerttekst')\"
				title='Klik her for at lave ny ordre'><i class='fa fa-plus-square fa-lg'></i></a></div>";
		}
		elseif (($id)||($kort!="../lager/varekort.php")) {
			print "<div class=\"headerbtnRght headLink\"><a accesskey=N
				href=\"javascript:confirmClose('$kort?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus','$alerttekst')\"
				title='Klik her for at lave ny ordre'><i class='fa fa-plus-square fa-lg'></i></a></div>";
		} else {print "<div class=\"headerbtnRght headLink\">&nbsp;&nbsp;&nbsp;</div>";}
		print "</div>";
		print "<div class='content-noside'>";

	} elseif ($menu=='k') {
		print "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\"><html><head><title>".findtekst(547,$sprog_id)."</title><meta http-equiv=\"content-type\" content=\"text/html; charset=ISO-8859-1\"></head>";
		print "<body bgcolor=\"#339999\" link=\"#000000\" vlink=\"#000000\" alink=\"#000000\" center=\"\">";
		print "<div align=\"center\">";
		print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
		print "<tr><td height = \"25\" align=\"center\" valign=\"top\">";
		print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";
		if ($kort) {
			print "<td width=10%><a href=../kreditor/ordre.php?id=$id&fokus=$fokus accesskey=L>
			       <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">Luk</button></a></td>";
		} else {
			print "<td width=10%><a href=javascript:confirmClose('../includes/luk.php?returside=$returside&tabel=ordrer&id=$id$sidehovedTidspktQs','$alerttekst') accesskey=L>
				   <button type='button' style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\" onclick=\"loacation.href('ordreliste.php')\">".findtekst(30, $sprog_id)."</button></a></td>";
		}
		print "<td width='80%' align='center' style='$topStyle'>$tekst</td>";

		if (($kort!="../lager/varekort.php" && $returside != "ordre.php")&&($id)) {
			print "<td width='10%'><a href=\"javascript:confirmClose('ordre.php?returside=ordreliste.php','$alerttekst')\" accesskey=N>
				   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">".findtekst(39, $sprog_id)."</button></a></td>";
		} elseif (($kort=="../lager/varekort.php" && $returside == "ordre.php")&&($id)) {
				print "<td width='10%'><a href=\"$kort?returside=$returside&ordre_id=$id\" accesskey=N>
					   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">".findtekst(39, $sprog_id)."</button></a></td>";
		} elseif ($kort=="../kreditor/kreditorkort.php") {
			print "<td width='5%' onClick=\"javascript:kreditor_vis=window.open('kreditorvisning.php','kreditor_vis','scrollbars=1,resizable=1');kreditor_vis.focus();\" onMouseOver=\"this.style.cursor = 'pointer'\">
				   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\" title='".findtekst(1521, $sprog_id)."'>"
				   .findtekst(813, $sprog_id)."</button></td>"; #20210716
			print "<td width='5%'>
				   <a href=\"javascript:confirmClose('$kort?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus','$alerttekst')\" accesskey=N>
				   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">".findtekst(39, $sprog_id)."</button></a></td>";
		} elseif (($id)||($kort!="../lager/varekort.php")) {
			print "<td width='10%'>
				   <a href=\"javascript:confirmClose('$kort?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus','$alerttekst')\" accesskey=N>
				   <button style='$butUpStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">".findtekst(39, $sprog_id)."</button></a></td>";
		} else {
			print "<td width='10%' align='center' style='$topStyle'><br></td>";
		}
		print "</tbody></table>";
		print "</td></tr>\n";
		print "<tr><td valign=\"top\" align=center>";
	} elseif ($menu=='S') {
		include('../includes/kreditorOrderFuncIncludes/topLine_S.php');
	} else {
		print "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\"><html><head><title>".findtekst(547,$sprog_id)."</title><meta http-equiv=\"content-type\" content=\"text/html; charset=ISO-8859-1\"></head>";
		print "<body bgcolor=\"#339999\" link=\"#000000\" vlink=\"#000000\" alink=\"#000000\" center=\"\">";
		print "<div align=\"center\">";

		print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
		print "<tr><td height = \"25\" align=\"center\" valign=\"top\">";
		print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";
		#	if ($returside != "ordre.php") {print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('$returside?tabel=ordrer&id=$id','$alerttekst')\" accesskey=L>Luk</a></td>";}
		#	else {print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('ordre.php?id=$id','$alerttekst')\" accesskey=L>Luk</a></td>";}
		if ($kort) print "<td width=\"10%\" $top_bund> $color<a href=../kreditor/ordre.php?id=$id&fokus=$fokus accesskey=L>Luk</a></td>";
		else print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('../includes/luk.php?returside=$returside&tabel=ordrer&id=$id$sidehovedTidspktQs','$alerttekst')\" accesskey=L>".findtekst(30, $sprog_id)."</a></td>";
		print "<td width=\"80%\" $top_bund> $color$tekst</td>";
		if (($kort!="../lager/varekort.php" && $returside != "ordre.php")&&($id)) {print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('ordre.php?returside=ordreliste.php','$alerttekst')\" accesskey=N>".findtekst(39, $sprog_id)."</a></td>";}
		else if (($kort=="../lager/varekort.php" && $returside == "ordre.php")&&($id)) {print "<td width=\"10%\" $top_bund> $color<a href=\"$kort?returside=$returside&ordre_id=$id\" accesskey=N>".findtekst(39, $sprog_id)."</a></td>";}
		elseif ($kort=="../kreditor/kreditorkort.php") {
			print "<td width=\"5%\"$top_bund onClick=\"javascript:kreditor_vis=window.open('kreditorvisning.php','kreditor_vis','scrollbars=1,resizable=1');kreditor_vis.focus();\" onMouseOver=\"this.style.cursor = 'pointer'\"> <span title='".findtekst(1521, $sprog_id)."'><u>".findtekst(813, $sprog_id)."</u></span></td>"; #20210716
			print "<td width=\"5%\" $top_bund> $color<a href=\"javascript:confirmClose('$kort?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus','$alerttekst')\" accesskey=N>".findtekst(39, $sprog_id)."</a></td>";
		}	elseif (($id)||($kort!="../lager/varekort.php")) {
			print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('$kort?returside=../kreditor/ordre.php&ordre_id=$id&fokus=$fokus','$alerttekst')\" accesskey=N>".findtekst(39, $sprog_id)."</a></td>";
		} else {
			print "<td width=\"10%\" $top_bund><br></td>";
		}
		print "</tbody></table>";
		print "</td></tr>\n";
		print "<tr><td valign=\"top\" align=center>";
	}

}
######################################################################################################################################
function find_vare_id ($varenr) {
	$qtxt = "select id from varer where varenr = '$varenr' or stregkode = '$varenr'";
	if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		return ($r['id']);
	}	else return (0);
}
######################################################################################################################################
/**
 * SST-1024: the «Modtag» quantity (ordrelinjer.leveres) a line added on a purchase order or credit note starts with,
 * as an SQL literal for the insert.
 *
 * On an approved order (status 1 or more) the new line is ready to receive in full, like the lines approval set
 * (leveres = antal), so «Modtag» shows the quantity and the next «Gem» keeps it. A draft (status 0) keeps NULL,
 * because approval fills it in later.
 *
 * It returns SQL text because both insert paths (the typed line and the «Opslag» pick) put it straight into the
 * INSERT's values list. $antal is cast to float, so only a number in quotes or NULL can come out.
 *
 * @param int|string $status the order status after any «Godkend» promotion in this save
 * @param int|float|string $antal the line quantity from newLineQuantity(), so negative on a credit note
 * @return string "'<antal>'" or "NULL"
 */
function newLineReceiveQuantity($status, $antal) {
	return ((int)$status >= 1) ? "'" . (float)$antal . "'" : "NULL";
}

/**
 * SST-1024: the quantity of a line added on a purchase order or credit note.
 *
 * A typed quantity is already parsed and, on a credit note (KK), negated by the line loop. An empty one defaults to
 * one piece: 1 on a purchase order, -1 on a credit note, the sign every KK line is stored with (it used to be +1,
 * which the page showed as -1 and the next save turned into -1 / Returner 0).
 *
 * @param int|float|string|null $antal the parsed quantity, empty when none was typed
 * @param string|null $art the order art (KO or KK)
 * @return int|float|string the quantity to store
 */
function newLineQuantity($antal, $art) {
	if ($antal) return $antal;
	return ($art == 'KK') ? -1 : 1;
}

/**
 * SST-1024: the posted «Antal» and «Modtag» of the line «Opslag» just added, before they are parsed.
 *
 * After «Opslag» the page shows that line's «Antal» empty with the quantity as placeholder, and posts the quantity as
 * antaDefault<n>. An empty «Antal» keeps that quantity, so «Gem» (also Enter) no longer turns it into 0. «Modtag»
 * («Returner» on a credit note) was shown with the same quantity; while it still shows that, it follows «Antal», so
 * typing 5 in «Antal» receives 5. A «Modtag» the user changed is kept. Every other line posts no antaDefault<n> and
 * is returned unchanged. Both values stay as posted (Danish format, positive on a credit note); the caller parses them.
 *
 * @param string|null $anta the posted «Antal»
 * @param string|null $leve the posted «Modtag», null or empty when the column is not shown (draft)
 * @param string|null $antaDefault the posted antaDefault<n>, null or empty on every other line
 * @return array{0: string|null, 1: string|null} [«Antal», «Modtag»] as posted strings
 */
function opslagLineQuantities($anta, $leve, $antaDefault) {
	if ($antaDefault === null || trim($antaDefault) === '') return array($anta, $leve);
	$modtagFollows = ($leve !== null && trim($leve) !== '' && usdecimal($leve, 2) == usdecimal($antaDefault, 2));
	if ($anta === null || trim($anta) === '') $anta = $antaDefault;
	if ($modtagFollows) $leve = $anta;
	return array($anta, $leve);
}
######################################################################################################################################
/**
 * Tell the user that a new order without a supplier cannot take this item, because no supplier was found for it.
 *
 * @param string $itemNo The item number the user typed or picked.
 * @return void Prints a script that shows the message.
 */
function noSupplierForItemAlert($itemNo) {
	global $sprog_id;
	$txt = findtekst('creditor.order.no_supplier_for_item|Der blev ikke fundet en leverandør til varenummer %s. Vælg leverandøren under Kontonr. først.', $sprog_id);
	$msg = json_encode(sprintf($txt, $itemNo), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
	print "<script type=\"text/javascript\">alert($msg);</script>";
}
######################################################################################################################################
/**
 * SST-1042: the variant of a picked item, from the variant barcode a variant row of the search list sends.
 *
 * The variant is taken only when the barcode is a variant of this item, so a barcode of another item's variant gives
 * the plain item. The search list sends the stored barcode trimmed (debitor/itemSearch.php), so the stored barcodes are
 * compared trimmed (Codex round 2), and a variant whose barcode then matches exactly is the one: two variants of one
 * item can have barcodes that differ only in case, as the item card allows (Codex round 1). Without an exact match a
 * barcode that matches one variant regardless of case is used, as item number + Enter matches it; one that matches
 * several, or two variants with the same barcode, give the plain item rather than a guess.
 * The text is what item number + Enter adds to the description, ", <variant>:<value>" per variant type.
 *
 * @param int|string $itemId the picked item (varer.id)
 * @param mixed $barcode the variant barcode from the link, empty for a row without a variant
 * @return array{
 *   id: int,      variant_varer.id, stored as the line's variant_id.
 *   text: string, appended to the line's description.
 * }|null null when there is no barcode or it is not a variant of this item
 */
function pickedItemVariant($itemId, $barcode) {
	$barcode = is_scalar($barcode) ? trim((string) $barcode) : '';
	if ($barcode === '' || !(int) $itemId) return null;
	// Every variant of the item is compared in PHP, trimmed as debitor/itemSearch.php trims the barcode it sends:
	// a stored barcode with a space at either end still matches (Codex round 2).
	$qtxt = "select id, variant_type, variant_stregkode from variant_varer where vare_id = '" . (int) $itemId . "' order by id";
	$exact = $anyCase = array();
	$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($q)) {
		$stored = trim((string) $row['variant_stregkode']);
		if (strtoupper($stored) !== strtoupper($barcode)) continue;
		$anyCase[] = $row;
		if ($stored === $barcode) $exact[] = $row;
	}
	if (count($exact) == 1) $r = $exact[0];
	elseif (!$exact && count($anyCase) == 1) $r = $anyCase[0];
	else return null;
	$text = '';
	foreach (explode(chr(9), (string) $r['variant_type']) as $typeId) {
		if (!(int) $typeId) continue;
		$qtxt = "select variant_typer.beskrivelse as vt_besk, varianter.beskrivelse as var_besk from variant_typer, varianter";
		$qtxt.= " where variant_typer.id = '" . (int) $typeId . "' and variant_typer.variant_id = varianter.id";
		if ($r1 = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
			$text .= ", " . $r1['var_besk'] . ":" . $r1['vt_besk'];
		}
	}
	return array('id' => (int) $r['id'], 'text' => $text);
}
######################################################################################################################################
function samlevare($id,$art,$v_id,$leveres) {
	global $lager;
	if ($art=='KO') {
		include ("../includes/fuld_stykliste.php");
		list($vare_id,$stk_antal,$antal) = fuld_stykliste($v_id, '', 'basisvarer');
		// 20261019 CL/MJ SST-872 The components go in at this supplier's own price where it has
		// one, the same rule the typed line follows, instead of always the item's cost price. The
		// supplier is read from the order because samlevare() is not told who it is.
		$konto_id = 0;
		if ($r=db_fetch_array(db_select("select konto_id from ordrer where id = '" . (int)$id . "'",__FILE__ . " linje " . __LINE__))) {
			$konto_id = (int)$r['konto_id'];
		}
		for ($x=1; $x<=$antal; $x++) {
			if ($r=db_fetch_array(db_select("select * from varer where id='$vare_id[$x]'",__FILE__ . " linje " . __LINE__))) {
				$stk_antal[$x]=$stk_antal[$x]*$leveres;
				$pris = $r['kostpris'];
				if ($konto_id) {
					$qtxt = "select kostpris from vare_lev where vare_id = '" . (int)$vare_id[$x] . "' and lev_id = '" . (int)$konto_id . "'";
					if ($r1=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
						if ((float)$r1['kostpris'] != 0) $pris = $r1['kostpris']; # "0.000" from numeric(15,3) is true in PHP
					}
				}
				db_modify("insert into ordrelinjer (ordre_id,varenr,vare_id,beskrivelse,antal,leveres,pris,posnr,lager) values ('$id', '$r[varenr]', '$vare_id[$x]', '$r[beskrivelse]', '$stk_antal[$x]', '$stk_antal[$x]', '$pris','100',$lager)",__FILE__ . " linje " . __LINE__);
			}
		}
	} 
/*
else {
		$r=db_fetch_array(db_select("select antal,posnr,kred_linje_id from ordrelinjer where id='$linje_id'",__FILE__ . " linje " . __LINE__));
		$antal=$r['antal']*1;
		$posnr=$r['posnr']*1;
		$kred_linje_id=$r['kred_linje_id']*1;
		if ($antal && $r=db_fetch_array(db_select("select id,antal from ordrelinjer where id='$kred_linje_id'",__FILE__ . " linje " . __LINE__))) {
			$org_antal=$r['antal'];
			$q=db_select("select * from ordrelinjer where samlevare='$r[id]'",__FILE__ . " linje " . __LINE__);
			while ($r=db_fetch_array($q)) {
				$ny_antal=afrund($r['antal']*$org_antal/$antal,2);
					values 
				('$id', '$r[varenr]', '$r[vare_id]', '$r[beskrivelse]', '$ny_antal', '$ny_antal', '$r[pris]', '$r[posnr]' )<br>";
				db_modify("insert into ordrelinjer (ordre_id, varenr, vare_id, beskrivelse, antal, leveres, pris, posnr) 
					values 
				('$id', '$r[varenr]', '$r[vare_id]', '$r[beskrivelse]', '$ny_antal', '$ny_antal', '$r[pris]', '$r[posnr]' )",__FILE__ . " linje " . __LINE__);
			}
		}
	}
*/
#exit;
}
##############################################################################
function indsaet_linjer($ordre_id, $linje_id, $posnr) {
	$posnr = str_replace('+',':',$posnr); #jeg ved ikke hvorfor, men den vil ikke splitte med "+"
	list ($posnr, $antal) = explode (':', $posnr);
	db_modify("update ordrelinjer set posnr='$posnr' where id='$linje_id'",__FILE__ . " linje " . __LINE__);
	for ($x=1; $x<=$antal; $x++) {
		db_modify("insert into ordrelinjer (posnr, ordre_id) values ('$posnr', '$ordre_id')",__FILE__ . " linje " . __LINE__);
	}
}
if ($fokus) {
	print "<script language=\"javascript\">";
	print "document.ordre.$fokus.focus();";
	print "</script>";
}
print "</tbody></table>
</td></tr>
</tbody></table>";

if ($menu=='T') {
	include_once '../includes/topmenu/footer.php';
	print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";
}

?>

<?php if (get_settings_value("ordreAutocomplete", "ordre", "on", $bruger_id) === "on") { ?>
<link rel="stylesheet" type="text/css" href="../css/ordreAutocomplete.css">
<script src="../javascript/kreditorOrdreAutocomplete.js?v=<?php print @filemtime(__DIR__ . '/../javascript/kreditorOrdreAutocomplete.js') ?: time(); ?>"></script>
<?php } ?>

<style>
.ordreform { 
        overflow-x: auto;
        height: calc(100vh - 50px);
}
</style>

<?php
// 20260908 SZ SST-755: added table+tidspkt (required by the now-generalized, whitelisted
// unlock_order.php) - re-read fresh here rather than trusting an earlier-computed value, since
// $id can be reassigned by insertAccount() etc. earlier in this same render.
// 20260923 SZ SST-755 (CodeRabbit): beacon now sends lockToken instead of tidspkt, reusing the
// same $sessionLockToken minted at the top of this file (and re-stamping it here too, in case
// $id changed since then) - see sidehoved()'s exit link earlier in this file for why.
$beaconLockToken = NULL;
if ($id) {
	$beaconRow = db_fetch_array(db_select("select tidspkt from ordrer where id=" . (int)$id . " and hvem='$brugernavn'", __FILE__ . " linje " . __LINE__));
	if ($beaconRow && $beaconRow['tidspkt'] !== '' && $beaconRow['tidspkt'] !== null) {
		$beaconLockToken = $sessionLockToken;
		refresh_lock_token('ordrer', (int)$id, $brugernavn, $beaconLockToken, $beaconRow['tidspkt']);
	}
}
if ($beaconLockToken) {
?>
<script>
let isSubmitting = false;
document.addEventListener("DOMContentLoaded", function () {
    const forms = document.querySelectorAll("form");
    forms.forEach(form => {
        form.addEventListener("submit", function () {
            isSubmitting = true;
        });
    });
});
function unlockOrderBeacon(evtName) {
    if (!isSubmitting && !window.orderUnlocked) {
        let data = new URLSearchParams();
        data.append("table", "ordrer");
        data.append("id", "<?php echo (int)$id; ?>");
        data.append("lockToken", "<?php echo htmlspecialchars($beaconLockToken, ENT_QUOTES); ?>");
        data.append("tidspkt", "<?php echo htmlspecialchars($beaconRow['tidspkt'], ENT_QUOTES); ?>");
        data.append("event", evtName);
        // sendBeacon() can return false (queue full/rejected) without sending anything - only
        // treat the lock as released, and skip the sync XHR fallback, once one of the two has
        // actually gone out (CodeRabbit).
        let queued = navigator.sendBeacon && navigator.sendBeacon("../includes/unlock_order.php", data);
        if (!queued) {
            let xhr = new XMLHttpRequest();
            xhr.open('POST', '../includes/unlock_order.php', false);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send(data.toString());
        }
        window.orderUnlocked = true;
    }
}
window.addEventListener("beforeunload", function() { unlockOrderBeacon('beforeunload'); });
window.addEventListener("pagehide", function() { unlockOrderBeacon('pagehide'); });
</script>
<?php } ?>
