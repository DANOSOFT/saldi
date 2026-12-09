<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- api/varesync.php --- ver 5.1.1 --- 2026.12.09 ---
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
// 2018.04.24 Omskrevet variant delen så det inditificeres på variant_id i stedet for på stregkode så det er muligt at ændre stregkode på shop.
// 2018.06.26 Kontrol for stregkodedubletter. søg $strktjek
// 2019.06.19 Forbedret dubletkontrol.
// 2019.11.04 Added utf8_encode to $stregkode[$y] 20191104
// 2020.10.27 if new items is created in Saldi stock qty is inserted from shop. 'Lagerreguler'
// 2020.11.19 Some changes in 'Lagerreguler'
// 2021-03-12 PHR filenames for products is now randomized to avoid same caches file to be fetched.
// 2022-02-09 PHR added kostpris;
// 2024-03-18	PHR Speed optimation.
// 2024-03-27 PHR Some improvemnets
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20261105 CL/SZ MB-119 $svSaldiId starts as an empty array, so 'Opdater fra shop' no longer dies in in_array() when shop_varer is empty.
// 20261105 CL/SZ MB-121 $variantVareId starts as an empty array, so a shop with no variant rows no longer dies in in_array() at the end of the run.
// 20261105 CL/SZ MB-125 The $sProduct... arrays start empty, so 'Hent nye varer' and 'Opdater fra shop' no longer die in in_array() when varer is empty.
// 20261105 CL/SZ MB-133 Initialize $stockVariant and $vt_id so a new variant no longer hits a fatal count() on null when the file has no qty column or variant_typer is empty.
// 20261105 CL/SZ MB-134 Product qty column is cast to float, so a qty file no longer dies on its header line under PHP 8.
// 20261105 CL/SZ MB-119 'Opdater fra shop' only adds a shop_varer link when the row has a shop id, so a row without one no longer blocks the real link on a later sync.
// 20261125 CL/SZ MB-145 A variant label that exists under another category is created under its own category, so the variant no longer gets variant_type 0. The last stock message names the item instead of a variant-file value. Variant labels are escaped in these queries.
// 20261125 CL/SZ MB-192 Every variant barcode is read for the product barcode check, not only the last one, and each clash message ends its line. The barcode messages are shown when the run stops at a missing variant file.
// 20261125 CL/SZ MB-109 The shop files are read as CSV, so a ';' inside quotes stays in its field. The qty and kostpris columns are found by header name in their usual positions, also in LF files and after a BOM. A new item whose item number has an apostrophe gets its stock.
// 20261125 CL/SZ MB-110 A bad row in the shop product file (price, group or cost not a number, an invalid shop id, an item number twice, a shop id that belongs to another product) is skipped with a message naming the CSV row and item number, instead of stopping the run halfway or creating a second product. A shop id is no longer linked to a second product.
// 20261125 CL/SZ MB-110 Review: Opdater fra shop checks the shop id only where it links it, so a bad shop id no longer stops a price update. A shop id guessed from the item number or EAN barcode is dropped when it can't be used, and the item is still created.
// 20261126 CL/SZ MB-110 The sync messages escape item numbers in the page's charset (varesyncHtml()), so æøå show on a LATIN9 install. 'Opdater fra shop' also drops a guessed shop id another product owns, so it no longer reports a link for an id the shop never sent.
// 20261126 CL/SZ MB-109 A qty or kostpris header only has to contain the name in its column, as before, so kostpris_dkk still imports cost prices.
// 20261126 CL/SZ MB-192 The variant barcode check compares the barcodes as text, so 01234 no longer matches a variant's 1234.
// 20261204 CL/MMR SST-1087 Sets the item is part of are recalculated when the sync changes its cost price.
// 20261209 CL/SZ MB-145 A variant label is converted to the connection encoding when the line is read, so the existing-label check matches what was stored.
//                It no longer adds the label again on every sync when the shop's encoding differs from the database's.
// 20261209 CL/SZ MB-109 A blank line in a shop file keeps its row, so the products still line up with the separate stock file on pos_95, pos_85 and laja_7.
// 20261209 CL/SZ MB-110 A blank line is not reported as a skipped row.
// 20261209 CL/SZ MB-110 The new-item stock match compares item numbers as text, so a skipped 00123 row's qty no longer goes to item 123. A shop id linked to an item without an item number counts as taken.
// 20261209 CL/SZ MB-110 Review: a new item's group must be a whole number (varesyncNewItemGroupProblem()), as varer.gruppe is an integer column; 1.5 or 1e2 passed is_numeric() and stopped the run at the insert.
//                Opdater fra shop doesn't write the group, so it still accepts any number there.
// 20261209 CL/SZ MB-110 varesyncHtml() shows the product loop's UTF-8 item numbers in LATIN9 on a LATIN9 page (Greptile); an item number read from the database is not converted.
// 20261209 CL/SZ MB-109 Review: a doubled quote at the end of a field is kept ("Str. ""XL""" is Str. "XL"), as the fields are no longer trimmed of '"' after str_getcsv().
//                A line that isn't well-formed CSV (an undoubled quote) is split on ';' as before, so it still imports. The separate stock file loses its quotes where it is read.


/**
 * Splits a shop CSV file into rows of fields: ';' separated, '"' quoted, so a ';' inside quotes
 * stays in its field. A UTF-8 BOM and the CR of CRLF line ends are dropped. Each line keeps its row
 * number, a blank line as an empty row: pos_95, pos_85 and laja_7 pair a separate stock file with
 * the products file by row number.
 * A quote inside a quoted field is written doubled: "Str. ""XL""" is Str. "XL". A line that isn't well-formed CSV
 * (an undoubled quote, as in "Fladskaerm 55"";"5") is split on ';' and its fields lose their enclosing quotes, as before
 * MB-109, so such a row imports as it did.
 *
 * @param string|false $content the file as read by file_get_contents()
 * @return array<int, array<int, string>>
 */
function varesyncCsvRows($content) {
	$content = (string)$content;
	if (substr($content, 0, 3) == "\xEF\xBB\xBF") {
		$content = substr($content, 3);
	}
	# every field is either "quoted, with "" for a quote" (spaces around it allowed, as str_getcsv() skips them)
	# or has no quote and no ';' at all
	$field = '(?:[ \t]*+"(?:[^"]++|"")*+"[ \t]*+|[^;"]*+)';
	$wellFormed = '/^' . $field . '(?:;' . $field . ')*+$/';
	$rows = array();
	foreach (explode("\n", $content) as $line) {
		$line = rtrim($line, "\r");
		if (trim($line) === '') {
			$rows[] = array();
			continue;
		}
		if (preg_match($wellFormed, $line) !== 0) { # false (a PCRE limit on a huge line) reads it as CSV, as before the check
			$rows[] = str_getcsv($line, ';', '"', '');
			continue;
		}
		# an undoubled quote: read the line as before MB-109
		$fields = array();
		foreach (explode(';', $line) as $value) {
			$fields[] = trim($value, '"');
		}
		$rows[] = $fields;
	}
	return $rows;
}

/**
 * Whether the header row (the first row) of a shop CSV file has this column name at this position.
 * The header there only has to contain the name, as the whole-line check before MB-109 allowed.
 * The rows are read by position, so an optional column only counts where its layout expects it.
 *
 * @param array<int, array<int, string>> $rows from varesyncCsvRows()
 * @param int $position 0-based column index, e.g. 8 for qty in the product file
 * @param string $name e.g. 'qty' or 'kostpris'
 * @return int 1 or 0, as the callers' $useQty / $useCost flags
 */
function varesyncHeaderAt($rows, $position, $name) {
	if (!isset($rows[0][$position])) {
		return 0;
	}
	# the name only has to be part of the header there, as before: kostpris_dkk and shop_qty still count
	return (strpos(strtolower(trim($rows[0][$position], "\" \t")), $name) !== false) ? 1 : 0;
}

/**
 * Why a product row from the shop file can't be used, or '' when it can.
 * Prices, groups and costs must be numbers (a Danish '12,34' is not).
 *
 * @param string $price salgspris
 * @param string $group gruppe
 * @param string|int $cost kostpris, 0 when the file has no kostpris column
 * @return string the reason, for the 'CSV-række … sprunget over' message
 */
function varesyncRowProblem($price, $group, $cost) {
	global $sprog_id;
	if (!is_numeric($price)) {
		return findtekst('webshop.sync.bad_price|salgsprisen er ikke et tal', $sprog_id);
	}
	if (!is_numeric($group)) {
		return findtekst('webshop.sync.bad_group|varegruppen er ikke et tal', $sprog_id);
	}
	if (!is_numeric($cost)) {
		return findtekst('webshop.sync.bad_cost|kostprisen er ikke et tal', $sprog_id);
	}
	return '';
}

/**
 * Why the group of a new item can't be stored, or '' when it can.
 * varer.gruppe is an integer column, so 1.5 or 1e2 (numbers to is_numeric()) would fail the insert and stop the run.
 * Opdater fra shop doesn't write the group, so it is only checked for a new item.
 *
 * @param string $group gruppe, already a number to varesyncRowProblem()
 * @return string the reason, for the 'CSV-række … sprunget over' message
 */
function varesyncNewItemGroupProblem($group) {
	global $sprog_id;
	$group = trim((string)$group);
	if (!ctype_digit($group) || (float)$group > 2147483647) {
		return findtekst('webshop.sync.group_not_whole|varegruppen er ikke et helt tal', $sprog_id);
	}
	return '';
}

/**
 * Text for the sync's HTML messages, escaped in the page's own charset.
 * On a LATIN9 page, text the caller marks as UTF-8 (the product loop converts the shop's text to UTF-8) is shown in
 * LATIN9. Text from the database is already in the page's encoding and is not converted.
 * Without it PHP assumes UTF-8, so on a LATIN9 install an æ, ø or å became a replacement character.
 *
 * @param string|null $text An item number or a value from the shop file.
 * @param bool $utf8Text true for text the product loop has converted to UTF-8
 * @return string
 */
function varesyncHtml($text, $utf8Text = false) {
	$charset = $GLOBALS['charset'] ?? '';
	$text = (string)$text;
	# the product loop turns the shop's text into UTF-8; a LATIN9 page shows it in LATIN9, as db_escape_string() stores it
	if ($utf8Text && $charset && strtoupper($charset) != 'UTF-8' && mb_check_encoding($text, 'UTF-8')) {
		$text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
	}
	return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, $charset ? $charset : 'UTF-8');
}

/**
 * Why a shop id can't be stored in shop_varer.shop_id (an integer column), or '' when it can or is empty.
 *
 * @param string|int $shopId 0 or '' when the row has none
 * @return string the reason, for the messages
 */
function varesyncShopIdProblem($shopId) {
	global $sprog_id;
	$shopId = (string)$shopId;
	if ($shopId !== '' && $shopId !== '0' && (!ctype_digit($shopId) || (float)$shopId > 2147483647)) {
		return sprintf(findtekst('webshop.sync.bad_shop_id|shop-id %s er ikke et gyldigt id', $sprog_id), varesyncHtml($shopId));
	}
	return '';
}

/**
 * The item number of the product a shop id is already linked to, or null when it is free.
 * The item number can be '', so only null means free. A link to a product that no longer
 * exists counts as free, as before.
 *
 * @param string|int $shopId
 * @param list<string|int> $svShopId shop_varer.shop_id per link
 * @param list<string|int> $svSaldiId shop_varer.saldi_id per link, same index
 * @return string|null
 */
function varesyncShopIdOwner($shopId, $svShopId, $svSaldiId) {
	for ($i=0;$i<count($svShopId);$i++) {
		if ($svShopId[$i] == $shopId) {
			$qtxt = "select varenr from varer where id = '" . (int)$svSaldiId[$i] . "'";
			if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				return (string)$r['varenr'];
			}
		}
	}
	return null;
}

function varesync($valg) {
	global $brugernavn,$db,$sprog_id;
	# if ($db == 'pos_8') transaktion('begin');
	$showtxt=NULL;
	$newItemsId = $vare_id = $fileRowOfItem = $derivedShopId = array();
	db_modify("update shop_varer set saldi_variant='0' where saldi_variant is NULL",__FILE__ . " linje " . __LINE__);
	db_modify("update shop_varer set shop_variant='0' where shop_variant is NULL",__FILE__ . " linje " . __LINE__);
	$x=0;
	$qtxt="select * from shop_varer order by saldi_id,shop_id,saldi_variant,shop_variant";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		if ($x) {
			if ($r['saldi_id']==$a && $r['shop_id']==$b && $r['saldi_variant']==$c && $r['shop_variant']==$d) {
				db_modify("delete from shop_varer where id = '$r[id]'",__FILE__ . " linje " . __LINE__);
			}
		}
		$a=$r['saldi_id'];$b=$r['shop_id'];$c=$r['saldi_variant'];$d=$r['shop_variant'];
		$x++;
	}
#	if (file_exist("../temp/$db/productList.txt")) unlink("../temp/$db/productList.txt");
	$plf = fopen("../temp/$db/productList.txt",'w');
	$i = 0;
	$sProductId = $sProductNo = $sProductPrice = $sProductCost = $sProductName = $sProductBarcode = array();
	$qtxt="select * from varer order by id"; #20240327. File is read by client, and existing products is excluded from list
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		$sProductId[$i]      = $r['id'];
		$sProductNo[$i]      = db_escape_string($r['varenr']);
		$sProductPrice[$i]   = $r['salgspris'];
		$sProductCost[$i]    = $r['kostpris'];
		$sProductName[$i]    = db_escape_string($r['beskrivelse']);
		$sProductBarcode[$i] = $r['stregkode'];
		if ($valg == 1) fwrite($plf,"$sProductNo[$i]\n");
		$i++;
	}
	fclose($plf);

	$i = 0;
	$svSaldiId = $svShopId = array();
	$qtxt="select * from shop_varer order by saldi_id";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		$svSaldiId[$i]      = $r['saldi_id'];
		$svSaldiVariant[$i] = $r['saldi_variant'];
		$svShopId[$i]       = $r['shop_id'];
		$svShopVariant[$i]  = $r['shop_variant'];
		$i++;
	}

	if ($valg==1) {
		$qtxt="select max(shop_id) as shop_id from shop_varer";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$next_id=$r['shop_id']+1;
	} else {
		$next_id=1;
	}
	$qtxt="select box4 from grupper where art='API'";
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$api_fil=trim($r['box4']);
	$tmparray=explode("/",$api_fil);
	$lagerfil='';
	for ($x=0;$x<count($tmparray)-1;$x++) {
		$lagerfil.=$tmparray[$x]."/";
	}
	$x=0;
	$varBarCode = array();
	$qtxt="select variant_stregkode from variant_varer";
	$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		$varBarCode[$x]=$r['variant_stregkode'];
		$x++;
	}
	$header="User-Agent: Mozilla/5.0 Gecko/20100101 Firefox/23.0";
	file_put_contents("../temp/$db/restApiVarer.log","db = $db\n", FILE_APPEND);
	if ($db== 'pos_95' || $db == 'pos_85' || $db == 'laja_7') {
		$pfn='prod_'.date('Hi');
		$lf=$lagerfil."files/$pfn.csv";
		$pStck='pStck_'.date('Hi');
		$sf=$lagerfil."files/$pStck.csv";
		file_put_contents( "../temp/$db/restApiVarer.log","lf = $lf, sf = $sf\n", FILE_APPEND);
		shell_exec("nohup curl '$api_fil?products_id=*&filename=$sf'\n");
		system ("cd ../temp/$db/\nwget $sf\n");
		$stockfile=file_get_contents("../temp/$db/$pStck.csv");
		unlink("../temp/$db/$pStck.csv");
		$stockline=explode("\n",$stockfile);
		for ($y=0;$y<count($stockline);$y++){
			list($stockItemNo[$y],$stock[$y])=explode(";",$stockline[$y]);
			$stockItemNo[$y]=trim($stockItemNo[$y],'"'); # this file is still split on ';', so its quotes are removed here
		}
		$stockfile=NULL;
	} else {
		if (file_exists("../temp/$db/shop_products.csv")) unlink("../temp/$db/shop_products.csv");
		$lf=$lagerfil."files/shop_products.csv";
		$pfn='shop_products';
	}
	shell_exec("nohup curl '$api_fil?products_id=*&filename=$pfn.csv'\n");
	system ("cd ../temp/$db/\nwget $lf\n");
	$indhold=file_get_contents("../temp/$db/$pfn.csv");
	$linje=varesyncCsvRows($indhold);
	$useQty=varesyncHeaderAt($linje,8,'qty');
	$useCost=varesyncHeaderAt($linje,4,'kostpris');
	$shop_encode='';
	for ($y=0;$y<count($linje);$y++){
		$shop_id[$y]=0;
		if ($useQty) {
			list($shop_id[$y],$varenr[$y],$stregkode[$y],$salgspris[$y],$beskrivelse[$y],$gruppe[$y],$tilbud[$y],$notes[$y],$stock[$y])=array_pad($linje[$y],9,'');
			$stock[$y]=(float)$stock[$y];
		} elseif ($useCost) {
			list($shop_id[$y],$varenr[$y],$stregkode[$y],$salgspris[$y],$kostpris[$y],$beskrivelse[$y],$gruppe[$y],$tilbud[$y],$notes[$y])=array_pad($linje[$y],9,'');
			$variant_qty[$y]=0;
		} else {
			list($shop_id[$y],$varenr[$y],$stregkode[$y],$salgspris[$y],$beskrivelse[$y],$gruppe[$y],$tilbud[$y],$notes[$y])=array_pad($linje[$y],8,'');
			$variant_qty[$y]=0;
		}

#		list($shop_id[$y],$varenr[$y],$stregkode[$y],$salgspris[$y],$beskrivelse[$y],$gruppe[$y],$tilbud[$y],$notes[$y])=explode(";",$linje[$y]);
		# varesyncCsvRows() has removed the enclosing quotes; a trim of '"' here would cut a doubled quote at the end of a field
		$shop_id[$y]=trim($shop_id[$y]); # 20261125 a shop id of only spaces counts as none
		$stockItemNo[$y]=$varenr[$y];
		$kostpris[$y]=if_isset($kostpris[$y],0);
		if (!$kostpris[$y]) $kostpris[$y]=0;

		$newstock[$y]=0;
if ($brugernavn=='phr') echo "$varenr[$y]	$stregkode[$y]<br>";
		if (!$shop_id[$y]) {
			if (substr($stregkode[$y],0,3)=='EAN' && is_numeric(substr($stregkode[$y],3))) $shop_id[$y]=substr($stregkode[$y],3);
			elseif (is_numeric($varenr[$y])) $shop_id[$y]=$varenr[$y];
			$derivedShopId[$y] = ($shop_id[$y]) ? 1 : 0; # 20261125 guessed, not sent by the shop
		}
		if (!$shop_encode) {
			$tmp=$beskrivelse[$y];
			($tmp=mb_convert_encoding($beskrivelse[$y], 'UTF-8', 'ISO-8859-1'));
			if (strpos($tmp,'æ') || strpos($tmp,'ø')  || strpos($tmp,'å')) $shop_encode='iso-8859';
			elseif (strpos($tmp,'Æ') || strpos($tmp,'Ø')  || strpos($tmp,'Å')) $shop_encode='iso-8859';
		}
	}
	if (!$shop_encode) $shop_encode = 'utf8';
	$strktjek=array();
	for ($y=0;$y<count($linje);$y++) {
		if ($shop_encode=='iso-8859') {
			$beskrivelse[$y]=mb_convert_encoding($beskrivelse[$y], 'UTF-8', 'ISO-8859-1');
			$varenr[$y]=mb_convert_encoding($varenr[$y], 'UTF-8', 'ISO-8859-1');
			$stregkode[$y]=mb_convert_encoding($stregkode[$y], 'UTF-8', 'ISO-8859-1'); #20191104
		}
		$dbvnr=NULL;
		$rowProblem = ''; # 20261125 a bad row is skipped with a message before anything is written
		$knownItem = in_array(db_escape_string($varenr[$y]),$sProductNo);
		$rowUsed = ($valg=='1') ? !$knownItem : $knownItem;
		if ($linje[$y] === array()) {
			$rowUsed = false; # 20261209 a blank line keeps its row number but is not a row to check
		}
		if ($rowUsed && ($y > 0 || is_numeric($salgspris[$y]))) { # the first row is the header when its price is not a number
			if (!empty($derivedShopId[$y]) && (varesyncShopIdProblem($shop_id[$y]) !== '' || varesyncShopIdOwner($shop_id[$y],$svShopId,$svSaldiId) !== null)) {
				$shop_id[$y] = 0; # a guessed shop id that can't be used is dropped, the item itself is still imported
			}
			$rowProblem = varesyncRowProblem($salgspris[$y],$gruppe[$y],$kostpris[$y]);
			if (!$rowProblem && $valg=='1') {
				$rowProblem = varesyncShopIdProblem($shop_id[$y]); # in Opdater the shop id is only checked where it is linked
			}
			if (!$rowProblem && $valg=='1') {
				$rowProblem = varesyncNewItemGroupProblem($gruppe[$y]);
			}
			if ($valg=='1' && isset($fileRowOfItem[$varenr[$y]])) {
				if (!$rowProblem) {
					$rowProblem = sprintf(findtekst('webshop.sync.duplicate_item|varenummeret står også i CSV-række %s', $sprog_id), $fileRowOfItem[$varenr[$y]]);
				}
			} elseif ($valg=='1') {
				$fileRowOfItem[$varenr[$y]] = $y+1; # the first row counts, also when it is skipped
			}
			if (!$rowProblem && $valg=='1' && $shop_id[$y]) {
				$ownerNo = varesyncShopIdOwner($shop_id[$y],$svShopId,$svSaldiId);
				if ($ownerNo !== null) {
					$rowProblem = sprintf(findtekst('webshop.sync.shop_id_taken|shop-id %s hører allerede til varenr %s', $sprog_id), $shop_id[$y], varesyncHtml($ownerNo));
				}
			}
			if ($rowProblem) {
				$showtxt.=sprintf(findtekst('webshop.sync.row_skipped|CSV-række %s, varenr %s: %s. Rækken er sprunget over.', $sprog_id), $y+1, varesyncHtml($varenr[$y], true), $rowProblem)."<br>";
			}
		}
		if ($rowProblem) {
			$stregkode[$y]=NULL; # a skipped row's barcode doesn't clear the barcode of a later row
		} elseif ($stregkode[$y] && in_array("$stregkode[$y]",$strktjek)) {
			for ($i=0;$i<count($strktjek);$i++) {
				if ($strktjek[$i]==$stregkode[$y]) {
					$dbvnr=$varenr[$i];
					$dbbesk=$beskrivelse[$i];
				}
			}
#			alert("Stregkode $stregkode[$y] bruges også i $dbvnr:$dbbesk\\n stregkode slettes for $varenr[$y]:$beskrivelse[$y]");
			$showtxt.="Stregkode $stregkode[$y] bruges også i $dbvnr:$dbbesk -- stregkode slettet for $varenr[$y]:$beskrivelse[$y]<br>";
			$stregkode[$y]=NULL;
		} elseif ($stregkode[$y] && in_array((string)$stregkode[$y],$varBarCode,true)) {
			$showtxt.="Stregkode $stregkode[$y] bruges også i varianter,  -- stregkode slettet for $varenr[$y]:$beskrivelse[$y]<br>";
			$stregkode[$y]=NULL;
		}
		$strktjek[$y]=$stregkode[$y];
		$itemNo[$y]=$varenr[$y]; # 20261125 kept for the last stock message, the variant step reuses $varenr
		$beskrivelse[$y]=db_escape_string($beskrivelse[$y]);
		$varenr[$y]=db_escape_string($varenr[$y]);

		if (!$rowProblem && is_numeric($salgspris[$y]) && is_numeric($gruppe[$y])) {
			if ($valg=='1' && !in_array($varenr[$y],$sProductNo) && is_numeric($salgspris[$y]) && is_numeric($gruppe[$y])) {
				echo "Opretter $varenr[$y], $beskrivelse[$y]<br>";
				$query = db_select("SELECT var_value FROM settings WHERE var_name = 'min_beholdning' AND var_grp = 'productOptions'", __FILE__ . " linje " . __LINE__);
				if(db_num_rows($query) > 0){
					$r = db_fetch_array($query);
					$minBeholdning = (int)$r["var_value"];
					$qtxt = "insert into varer (varenr,stregkode,beskrivelse,salgspris,kostpris,gruppe,beholdning,lukket,min_lager) ";
					$qtxt.= "values ";
					$qtxt.= "('$varenr[$y]','$stregkode[$y]','$beskrivelse[$y]','$salgspris[$y]','$kostpris[$y]','$gruppe[$y]','0','0',$minBeholdning)";
				}else{
					$qtxt = "insert into varer (varenr,stregkode,beskrivelse,salgspris,kostpris,gruppe,beholdning,lukket) ";
					$qtxt.= "values ";
					$qtxt.= "('$varenr[$y]','$stregkode[$y]','$beskrivelse[$y]','$salgspris[$y]','$kostpris[$y]','$gruppe[$y]','0','0')";
				}
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$qtxt="select id from varer where varenr='$varenr[$y]'";
				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$vare_id[$y]=$r['id'];
				$n=count($newItemsId);
				$newItemsNo[$n]=$varenr[$y];
				$newItemsId[$n]=$vare_id[$y];
				if ($shop_id[$y]) {
					$newItemsShopId[$n]=$shop_id[$y];
					$qtxt = "insert into shop_varer (saldi_id,shop_id,saldi_variant,shop_variant) ";
					$qtxt.= "values ('$vare_id[$y]','$shop_id[$y]','0','0')";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$svShopId[] = $shop_id[$y]; # 20261125 a later row in this file sees the link
					$svSaldiId[] = $vare_id[$y];
				}
				for($s=0;$s<count($stockItemNo);$s++) {
					if ((string)$stockItemNo[$s] === (string)$itemNo[$y]) { # 20261209 as text, so 00123 is not 123
						$newstock[$y]=$stock[$s];
						lagerreguler($vare_id[$y],$stock[$s],0,0,date("Y-m-d"),'0');
						if ($stock[$s]) echo "Sætter $itemNo[$y] til ".dkdecimal($stock[$s])." stk<br>";
						break; # 20261125 the first row wins, a skipped duplicate row's qty is not used
					}
				}
			} elseif ($valg=='2' && $salgspris[$y] && in_array($varenr[$y],$sProductNo)) {
				for ($i=0;$i<count($sProductId);$i++) {
					if ($sProductNo[$i] == $varenr[$y]) {
						$vare_id[$y] = $sProductId[$i];
						if ($beskrivelse[$y] != $sProductName[$i] || $stregkode[$y] !=  $sProductBarcode[$i]
							|| $salgspris[$y] - $sProductPrice[$i] || ($kostpris[$y] > 0 && $kostpris[$y] != $sProductCost[$i])) {
							$qtxt = "update varer set beskrivelse='$beskrivelse[$y]',";
							$qtxt.= "stregkode='$stregkode[$y]',salgspris='$salgspris[$y]',";
							if ($kostpris[$y] > 0) $qtxt.= "kostpris='$kostpris[$y]',";
							$qtxt.= "special_price='0' where id = '$sProductId[$i]'";

file_put_contents("../temp/$db/varesync.log","$qtxt\n",FILE_APPEND);
#if ($brugernavn=='phr') echo __line__." $qtxt<br>";
							db_modify($qtxt,__FILE__ . " linje " . __LINE__);
							if ($kostpris[$y] > 0 && $kostpris[$y] != $sProductCost[$i]) { # 20261204 sets follow the new cost price
								include_once(__DIR__ . '/../lager/productCardIncludes/updateParentPrice.php');
								updateParentPrice($sProductId[$i], 0, 0);
							}
						}
						if ($tilbud[$y]) {
							$qtxt = "update varer set special_price='$tilbud[$y]',special_from_date='2018-01-01',";
							$qtxt.= "special_to_date='2099-12-31' where id = '$sProductId[$i]'";
							db_modify($qtxt,__FILE__ . " linje " . __LINE__);
						}
						if ($shop_id[$y] && !in_array($sProductId[$i],$svSaldiId)) {
							$linkProblem = varesyncShopIdProblem($shop_id[$y]); # 20261125
							if (!$linkProblem) {
								$ownerNo = varesyncShopIdOwner($shop_id[$y],$svShopId,$svSaldiId);
								if ($ownerNo !== null) {
									$linkProblem = sprintf(findtekst('webshop.sync.shop_id_taken|shop-id %s hører allerede til varenr %s', $sprog_id), $shop_id[$y], varesyncHtml($ownerNo));
								}
							}
							if ($linkProblem) {
								$showtxt.=sprintf(findtekst("webshop.sync.link_skipped|CSV-række %s, varenr %s: %s. Shop-id'et er ikke knyttet til varen.", $sprog_id), $y+1, varesyncHtml($itemNo[$y], true), $linkProblem)."<br>";
							} else {
								$qtxt = "insert into shop_varer (saldi_id,saldi_variant,shop_id,shop_variant) ";
								$qtxt.= "values ('" . (int)$sProductId[$i] . "','0','" . (int)$shop_id[$y] . "','0')";
								db_modify($qtxt,__FILE__ . " linje " . __LINE__);
								$svShopId[] = $shop_id[$y];
								$svSaldiId[] = $sProductId[$i];
							}
						}
					}
				}
			}
		}
	}
	############################# Varianter #########################
	$shop_encode = NULL;
	$mangler = $s_variant_id = $stockVariant = $strktjek = $var_id = $var_type = $vt_id = $vt_var = array();
		$qtxt="SELECT column_name FROM information_schema.columns WHERE table_name='variant_varer' and column_name='variant_kostpris'";
	if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
		db_modify("ALTER TABLE variant_varer add column	variant_kostpris numeric(15,3)",__FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE variant_varer add column	variant_salgspris numeric(15,3)",__FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE variant_varer add column	variant_vejlpris numeric(15,3)",__FILE__ . " linje " . __LINE__);
		db_modify("ALTER TABLE variant_varer add column	variant_id int4",__FILE__ . " linje " . __LINE__);
	}
	$x=0;
	$qtxt="select * from varianter order by id";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		$var_id[$x]=$r['id'];
		$var_type[$x]=$r['beskrivelse'];
		$x++;
	}
	$x=0;
	$qtxt="select * from variant_typer order by variant_id,beskrivelse";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		$vt_id[$x]=$r['id'];
		$vt_var_id[$x]=$r['variant_id'];
		$vt_var[$x]=$r['beskrivelse'];
		$x++;
	}
	if ($db=='pos_85') {
		$useQty=1;
		$vfn='var_'.date('Hi');
		$lf=$lagerfil."files/$vfn.csv";
		$sfn='vStck_'.date('Hi');
		$sf=$lagerfil."files/$sfn.csv";
		$header="User-Agent: Mozilla/5.0 Gecko/20100101 Firefox/23.0";
		shell_exec("nohup curl '$api_fil?variant=*&filename=$vfn.csv'\n");
echo 	"cd ../temp/$db/<br>wget $lf<br>";
		system ("cd ../temp/$db/\nwget $lf\n");
		#		$systxt="/usr/bin/wget --no-cache --no-check-certificate --spider --header='$header' '$api_fil?variant=*&filename=$vfn.csv' \n";
#		$result=system ($systxt);
		if (file_exists("../temp/$db/$sfn.csv")) unlink("../temp/$db/$sfn.csv");
		system ("cd ../temp/$db/\nwget $sf\n");
		if (!file_exists("../temp/$db/$vfn.csv")) {
			echo $showtxt;
			exit;
		}
		if (file_exists("../temp/$db/$sfn.csv")) {
			$stockfile=file_get_contents("../temp/$db/$sfn.csv");
#			unlink("../temp/$db/$sfn.csv");
			$stockline=explode("\n",$stockfile);
			for ($y=0;$y<count($stockline);$y++){
				list($stockVariant[$y],$stock[$y])=explode(";",$stockline[$y]);
				}
			$stockfile=NULL;
		}
	} else {
		$lf=$lagerfil."files/shop_variants.csv";
		$vfn='shop_variants';
		if (file_exists("../temp/$db/$vfn.csv")) unlink ("../temp/$db/$vfn.csv");
#echo "nohup curl '$api_fil??variant=*&filename=$vfn.csv'<br>";
#		shell_exec("nohup curl '$api_fil??variant=*&filename=$vfn.csv'\n");
		$systxt="/usr/bin/wget --no-cache --no-check-certificate --spider --header='$header' '$api_fil?variant=*&filename=$vfn.csv' \n";
		$result=system ($systxt);
		if (file_exists("../temp/$db/$vfn.csv")) unlink ("../temp/$db/$vfn.csv");
		$systxt="cd ../temp/$db/\nwget --no-cache --no-check-certificate --header='$header' '$lf'\n";
		$result=system ($systxt);
		if (!file_exists("../temp/$db/$vfn.csv")) {
			echo $showtxt;
			exit;
		}
	}
	$indhold=file_get_contents("../temp/$db/$vfn.csv");
#	unlink("../temp/$db/$vfn.csv");
	$linje=varesyncCsvRows($indhold);
	$useQty=varesyncHeaderAt($linje,7,'qty');
	for ($y=0;$y<count($linje);$y++){
		$shop_id[$y]=0;
		if ($useQty) {
			list($varenr[$y],$parent_id[$y],$variant_id[$y],$stregkode[$y],$variant[$y],$variant_type[$y],$variant_text[$y],$stock[$y])=array_pad($linje[$y],8,'');
			$stockVariant[$y]=$stregkode[$y];
#if ($brugernavn=='phr') echo __line__." $varenr[$y],$parent_id[$y],$variant_id[$y],$stregkode[$y]<br>";
		} else {
			list($varenr[$y],$parent_id[$y],$variant_id[$y],$stregkode[$y],$variant[$y],$variant_type[$y],$variant_text[$y])=array_pad($linje[$y],7,'');
			if (!isset($stock[$y])) $stock[$y]=0;
#if ($brugernavn=='phr') echo __line__." $varenr[$y],$parent_id[$y],$variant_id[$y],$stregkode[$y]<br>";

		}
		# the enclosing quotes are gone (varesyncCsvRows()); only spaces are trimmed, so a doubled quote at the end stays
		$parent_id[$y]    = trim($parent_id[$y]);
		$varenr[$y]       = trim($varenr[$y]);
		$variant_id[$y]   = trim($variant_id[$y]);
		$stregkode[$y]    = trim($stregkode[$y]);
		$variant[$y]      = db_normalize_encoding(trim($variant[$y])); # 20261209 compared with variant_typer below
		$variant_type[$y] = trim($variant_type[$y]);
		$variant_text[$y] = trim($variant_text[$y]);
		$stock[$y]        = trim($stock[$y]);
		if ($stregkode[$y] && in_array("$stregkode[$y]",$strktjek)) {
			$alert= "Stregkode $stregkode[$y] brugt i anden variant .\\n";
			$showtxt.="Stregkode $stregkode[$y] brugt i anden variant. -- ";

			if ($variant_id) {
				$alert.= "Stregkode rettet til EAN$variant_id[$y]";
				$showtxt.="Stregkode rettet til EAN$variant_id[$y]<br>";
				$stregkode[$y]="EAN".$variant_id[$y];
			} else {
				$alert.= "Varianten $variant[$y] for varenr: $varenr[$y] udeladt";
				$showtxt.="Varianten $variant[$y] for varenr: $varenr[$y] udeladt<br>";
			}
#			alert("$alert");
		} else {
			$strktjek[count($strktjek)]=$stregkode[$y];
		}
		$variant_id[$y] = (int)$variant_id[$y];
		if (!$shop_encode) {
			$tmp=$variant_text[$y];
#			if (strpos($tmp,'æ') || strpos($tmp,'ø')  || strpos($tmp,'å')) $shop_encode='utf8';
#			elseif (strpos($tmp,'Æ') || strpos($tmp,'Ø')  || strpos($beskrivelse[$y],'Å')) $shop_encode='utf8';
			$tmp=mb_convert_encoding($variant_text[$y], 'UTF-8', 'ISO-8859-1');
			if (strpos($tmp,'æ') || strpos($tmp,'ø')  || strpos($tmp,'å')) $shop_encode='iso-8859';
			elseif (strpos($tmp,'Æ') || strpos($tmp,'Ø')  || strpos($tmp,'Å')) $shop_encode='iso-8859';
		}
	}
	if (!$shop_encode) $shop_encode = 'utf8';
#if ($brugernavn=='phr') transaktion ('begin');
	$m = 0;
	$variantVareId = array();
#	$mangler = $var_type = array();
	for ($y=1;$y<count($linje);$y++) {
		$saldi_var_id[$y] = 0;
		$s_var_id[$y]     = 0;
		$parent_id[$y]    = (int)$parent_id[$y];
		if ($variant_type[$y] && !in_array($variant_type[$y],$var_type) && !in_array($variant_type[$y],$mangler)) {
#			alert ("Varianten \"$variant_type[$y]\" ikke oprettet");
			$showtxt.="Varianten \"$variant_type[$y]\" ikke oprettet<br>";

			$mangler[$m]=$variant_type[$y];
			$m++;
		}
		for ($z=0;$z<count($var_type);$z++) {
			if ($var_type[$z]!=$variant_type[$y]) {
				continue;
			}
			$vtExists = false; # 20261125 the label counts as existing only under this category
			for ($x=0;$x<count($vt_id);$x++) {
				if ($vt_var[$x]==$variant[$y] && $vt_var_id[$x]==$var_id[$z]) {
					$vtExists = true;
				}
			}
			if (!$vtExists) {
				$variantSql = db_escape_string($variant[$y], false);
				$qtxt="insert into variant_typer (beskrivelse,variant_id) values ('$variantSql','$var_id[$z]')";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$qtxt="select id from variant_typer where beskrivelse='$variantSql' and variant_id='$var_id[$z]'";
				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$v=count($vt_id);
				$vt_id[$v]=$r['id'];
				$vt_var_id[$v]=$var_id[$z];
				$vt_var[$v]=$variant[$y];
			}
		}
		for ($x=0;$x<count($var_id);$x++) {
			if (isset($variant_type[$y]) && isset($var_type[$x]) && $variant_type[$y] == 	$var_type[$x]) {
				$s_var_id[$y]=$var_id[$x];
			} 
		}
		$s_variant[$y]=0;
		if ($parent_id[$y] && $s_var_id[$y]) {
			for ($x=0;$x<count($vt_id);$x++) {
				if ($s_var_id[$y]==$vt_var_id[$x] && $vt_var[$x]==$variant[$y]) {
					$s_variant[$y]=$vt_id[$x];
				}
			}
		}
		if ($parent_id[$y] && $variant_id[$y]) {
		if ($shop_encode=='iso-8859') {
			$variant_text[$y]=mb_convert_encoding($variant_text[$y], 'UTF-8', 'ISO-8859-1');
			$varenr[$y]=mb_convert_encoding($varenr[$y], 'UTF-8', 'ISO-8859-1');
		}
		$variant_text[$y]=db_escape_string($variant_text[$y]);
		$varenr[$y]=db_escape_string($varenr[$y]);
		$qtxt="select id from varer where varenr = '$varenr[$y]'";
		if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) $saldiVareId[$y]=$r['id'];
		else $saldiVareId[$y]=NULL;
		$qtxt="select id,saldi_id,saldi_variant from shop_varer where shop_id='$parent_id[$y]' and shop_variant='$variant_id[$y]'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		if (isset ($r['saldi_variant']) && in_array($r['saldi_variant'],$s_variant_id)) {
			$qtxt="delete from shop_varer where id = '$r[id]'";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		} elseif(isset($r['saldi_id'])) {
			$variantVareId[$y]=$r['saldi_id'];
			$s_variant_id[$y]=$r['saldi_variant'];
		} else {
			$variantVareId[$y]=$s_variant_id[$y]=0;
		}
		if ($s_variant_id[$y] && $saldiVareId[$y] && $saldiVareId[$y] != $variantVareId[$y]) {
			$qtxt="update shop_varer set saldi_id = '$saldiVareId[$y]' where id='$s_variant_id[$y]'";
#if ($brugernavn=='phr') echo __line__." ".$qtxt."<br>";
			$variantVareId[$y] = $saldiVareId[$y];
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		}
		$qtxt="select id,saldi_id from shop_varer where shop_id='$parent_id[$y]'";
#if ($brugernavn == 'phr') echo __line__." $qtxt<br>";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
#echo $r['saldi_id'] ." && $variantVareId[$y] != ". $r['saldi_id'] ."<br>";
		if (isset($r['saldi_id']) && $variantVareId[$y] != $r['saldi_id']) {
			$variantVareId[$y] = $r['saldi_id'];
			$qtxt = "select id from variant_typer where beskrivelse = '" . db_escape_string($variant[$y], false) . "'";
			if ($s_var_id[$y]) $qtxt.= " and variant_id = '" . (int)$s_var_id[$y] . "'"; # 20261125
			if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$qtxt = "select id from variant_varer where vare_id = '$variantVareId[$y]' and variant_type ='$r[id]'";
				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				if (!empty($r['id'])	&& $s_variant_id[$y] != $r['id']) {
					$s_variant_id[$y] = $r['id'];
					$z=0;
					$qtxt="select id from shop_varer where saldi_id = '$variantVareId[$y]' and saldi_variant ='$s_variant_id[$y]' order by id";
					while ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
						if ($z == 0) $qtxt = "update shop_varer set shop_id='$parent_id[$y]', shop_variant = '$variant_id[$y]' where id = '$r[id]'";
						else $qtxt = "delete from shop_varer where id = '$r[id]'";
						$z++;
					}
					if ($z == 0 && $s_variant_id[$y]) {
						$qtxt = "insert into shop_varer (saldi_id,saldi_variant,shop_id,shop_variant) values ";
						$qtxt.= "('$variantVareId[$y]','$s_variant_id[$y]','$parent_id[$y]','$variant_id[$y]')";
#if ($brugernavn == 'phr') echo __line__." $qtxt<br>";
						db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
				}
			}
		}
		if (isset($s_variant_id[$y]) && $s_variant_id[$y]) { # 20180918
			$qtxt="select variant_stregkode from variant_varer where id='$s_variant_id[$y]'";
			if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$qtxt="update variant_varer set variant_stregkode='$stregkode[$y]' where id='$s_variant_id[$y]'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			} else $s_variant_id[$y]=NULL;
		} else {
			$qtxt="select saldi_id from shop_varer where shop_id='$parent_id[$y]'";
			if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$variantVareId[$y]=$r['saldi_id'];
				$s_variant_id[$y]=NULL;
			}
		}
		if ($variantVareId[$y] && $s_variant_id[$y]) {
			$qtxt="update variant_varer set vare_id='$variantVareId[$y]',variant_type='$s_variant[$y]' where id='$s_variant_id[$y]'";
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		} elseif ($variantVareId[$y]) {
			$qtxt="select id from variant_varer where variant_stregkode='$stregkode[$y]'";
#if ($brugernavn=='phr') echo $qtxt."<br>";
				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				if (!empty($r['id'])) { #Har haft ændret denne til (!$r['']) og udkommenteret de næste 3 linjer. Det betød at autoindsatte varianter ikke blev korrekte.
					$s_variant_id[$y]=$r['id'];
					$qtxt="update variant_varer set vare_id='$variantVareId[$y]',variant_type=$s_variant[$y] where id='$s_variant_id[$y]'";
				} else {
					$qtxt="select id from variant_varer where vare_id = '$variantVareId[$y]' and variant_type = '$s_variant[$y]'";
						if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
						$qtxt = NULL;
 					} else {
						$qtxt = "insert into variant_varer";
						$qtxt.= "(vare_id,variant_type,variant_beholdning,variant_stregkode,lager,variant_salgspris,";
						$qtxt.= "variant_kostpris,variant_vejlpris,variant_id)";
						$qtxt.= "values ";
						$qtxt.= "('$variantVareId[$y]','$s_variant[$y]','1','$stregkode[$y]','0','0','0','0','1')";
					}
#if ($brugernavn=='phr') echo $qtxt."<br>";
					if ($qtxt) db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt="select id from variant_varer where variant_stregkode='$stregkode[$y]'";
#if ($brugernavn=='phr') echo $qtxt."<br>";
					$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					$s_variant_id[$y]=$r['id'];
#if ($brugernavn=='phr') echo $s_variant_id[$y]."<br>";
#if ($brugernavn=='phr') echo __line__ ." ". count($stockVariant) ."<br>";
#if ($brugernavn=='phr') echo "$s=0;$s<". count($stockVariant) ." ;$s++<br>";
					for($s=0;$s<count($stockVariant);$s++) {
#if ($brugernavn=='phr') echo __line__  ." $stockVariant[$s] == $stregkode[$y] <br>";
						if ($stockVariant[$s]==$stregkode[$y]) {
if ($db == 'pos_85') echo "lagerreguler($variantVareId[$y],$stock[$s],0,0,".date("Y-m-d").",$s_variant_id[$y])";
							lagerreguler($variantVareId[$y],$stock[$s],0,0,date("Y-m-d"),$s_variant_id[$y]);
							echo "Sætter $stockVariant[$s] til $stock[$s] stk<br>";
						}
					}
				}
				$qtxt="select id from shop_varer where shop_variant='$variant_id[$y]'";

				$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
				$qtxt=NULL;
				if (!empty($r['id'])) {
					$qtxt="update shop_varer set saldi_variant='$s_variant_id[$y]',shop_variant=$variant_id[$y] where id='$r[id]'";
				} elseif ($variantVareId[$y] && $parent_id[$y] && $s_variant_id[$y] && $variant_id[$y]) {
					$qtxt="insert into shop_varer";
					$qtxt.="(saldi_id,shop_id,saldi_variant,shop_variant) ";
					$qtxt.="values ";
					$qtxt.="('$variantVareId[$y]','$parent_id[$y]','$s_variant_id[$y]','$variant_id[$y]')";
				}
				if ($qtxt && $s_variant_id[$y]) {
#if ($brugernavn=='phr') echo "$qtxt<br>";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					$qtxt="update varer set varianter='1' where id=$variantVareId[$y]";
					db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				}
			}
		}
	}
	for($s=0;$s<count($vare_id);$s++) {
		if (!in_array($vare_id[$s],$variantVareId) && $newstock[$s]) {
			lagerreguler($vare_id[$s],$newstock[$s],0,0,date("Y-m-d"),'0');
			echo "Sætter $itemNo[$s] til $newstock[$s] stk<br>"; # 20261125
		}
	}
	echo $showtxt;
}

?>
