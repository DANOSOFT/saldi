<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
//--- includes/ordrefunc.php ---ver 5.1.1 ----2026-12-08 ---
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
// -----------------------------------------------------------
//
//
// 20200109 PHR - function opret_ordrelinje. Added $folger as 'tilfravalg' was added to former item if same item ID, even if
//									tilfravalg was not chosen on former item - 20200109
// 20200312 PHR - function 'opret_saet'.  Added 'order by posnr' in 'stykliste' query
// 20200621 PHR - adresser.invoiced is updated when order is invoiced.  
// 20200813 PHR - function 'opret_ordrelinje' insertion of posnr less than zero created error in order sum when invoicing. 20200813 
//                  Notice posnr >= 0 in function momsupdat can be removed later
// 20200917 PHR	- Added missing email in create_debtor
// 20201114 PHR function 'opret_ordrelinje': Enhanged 'tilfravalg' add/remove to food items, 
//                (fx. extra bacon or no tomatoes in burger) $tilfravalgNy
// 20201115 PHR  Function gls_label - Added $weight.
// 20201215 PHR function 'opret_ordrelinje': $variantText added to orderline if not PosOrder.
// 20210109 PHR function 'bogfor_nu'. Added report to insert into transaction and openpost
// 20210112 PHR function 'bogfor'. Changed $qtxt as it was very slow when inviocing more than 100 at same day. 
// 20210116 PHR function 'bogfor_nu' Implementation of settle commission & vat regulation (cardVat). 
// 20210126 PHR function 'bogfor' Implementation af voucher. 
// 20210325 PHR function 'opret_ordrelinje' Control if 'tilfravalgNy' esists as item 20210325 
// 20210630 LOE Translated some of these texts from Danish to English and Norsk
// 20220206 PHR $defaultPdays and $defaultPterm is now set if not set.
// 20220331 PHR function krediter_pos: Added " and vare_id != '0' as rounding line made amount error. 
// 20220602 PHR function opret_saet: Added search for items that is part of items that is part of items
// 20220726 PHR	function opret_ordrelinje: Added barcodeNew to write barcode from table mylabel in colunm serienr when adding ordreline.
// 20220726 PHR function bogfor: Column 'mylabel.sold' now set 'mylabel.sold'+'ordrelinjer.antal' to amount if ordrelinjer.serienr = mylabel.barcode
// 20230420 PHR php8 :) + 20230615 
// 20230707 PHR Added call to ../includes/stdFunc/findAccountVat.php in function bogfor
// 20230719 PHR php8
// 20230829 MSC - Copy pasted new design into code
// 20231128 MSC - Made small design changes
// 20240206 PHR Added fiscal_year to group serach
// 20240305 PHR Added strtolower for better recognition.
// 20240416 LOE $kundeordre initialized
// 20240418 PHR Error in SQL query. grupper.art = varer.gruppe changed to grupper.kodenr = varer.gruppe
// 20240725 PHR Replaced 'DKK' with $baseCurrency.
// 20240809 PHR Corrected error in $baseCurrency
// 20240815 PHR Translations in function kontoopslag & ansatopslag
// 20240916 MMK Added search in vareopslag
// 20240917 PBLM Change end of document so <style> is only added if this document is not included in rental
// 20240924 PHR Added check for resend (eg. F5) in insert orderline.
// 20241222 LOE Refactored vareopslag table via renderTable function
// 20241223 LOE Added button for users to choose whether they need pricelist from internal or external source
// 20241228 LOE Started working on implementation of pricelist from csv file
// 20241228 PHR Added departement controlled VAT & Vataccount in function opret_orderlinje - maxDepVatRate
// 20241229 LOE Data from .csv file added to url query 
// 20250106 LOE Added a way to compare varenr from .csv with values in varer table
// 20250116 CA  Rounding 'Afrunding' is calculated totally wrong and should not be on a credit nota (kreditnota) 
// 20250317 LOE Internal pricelist sets to default view.
// 20250408 PHR Function vareopslag: Fix for wrong sort in search.
// 20250421 LOE Delimeter now takes directly from database seteup and default set if not given
// 20250507 PHR (float)$default_procenttillag in function opret_ordre
// 20250529 PHR Function vareopslag moved to includes/orderFuncIncludes/productLookup.php
// 20250625 PHR Omitting errors from sort by by enhancing whitelist.
// 20250902 LOE Moved function kontoOpslag to includes/orderFuncIncludes/accountLookup.php
// 20251007 PHR Lookup for varenr_alias
// 20251115 PHR *1 changet to (int)
// 20251115 LOE Top line design for S menu moved to a different file.
// 20260114 PHR Product search failed if another product had part of the productnumber in its productnumber. (function opret_ordrelinje)
// 20260305 PHR Fix to make sure that cash sale is not acconted on account sale account.
// 20260306 PHR Fixed Stock was always set to 0 when crediting an order.
// 20260312 PHR	Set valuta if not set in bogfor_nu.  
// 20260313 Sawaneh SD-369 stock fallback in opret_ordrelinje commented out pending review
// 20260313 PHR	Renamed Betalingskort to UnknownCard to avoid double posting if cardname is 'Betalingskort'
// 20260415 PHR Modtag (Receive) was set to 0 when delivering a negative quantity
// 20260227 PHR Added more arguments to funtion call at line 1260, as last 4 was missing
// 20260523 CL/PHR function bogfor: Separated $kasse assignment from pos_betalinger insert condition so
//                 orders with felt_5 set but NULL felt_2/felt_4 (eg. Netto/account orders) still get
//                 $kasse set and are processed by postEachSale/straksbogfor
// 20260523 CL/PHR function bogfor_nu: Relaxed pos_betalinger insert condition from ($felt_1 && $felt_3 ...)
//                 to ($felt_1 && is_numeric($felt_2)) so single-payment orders (felt_3=NULL) also get
//                 pos_betalinger inserted and are posted to the correct card account instead of kassekonto
// 20260523 CL/PHR function bogfor_nu: Fixed $id used instead of $ordre_id in INSERT INTO pos_betalinger,
//                 causing SQL error "invalid input syntax for integer" when $id is a comma-separated list
// 20260604 CL/PHR function batch_salg: reads baseCountry from settings, passes to cvrnr_land/cvrnr_omr so domestic CVRs are not routed to EU/export accounts
// 20260604 CL/PHR function bogfor_nu: tightened POS-detection condition - felt_4, felt_5 must also be numeric and felt_5 > 0 to avoid regular orders being treated as POS
// 20260618 Sawaneh Stock warning popup now triggers when sale quantity would leave stock below min_lager
// 20260619 Sawaneh check_stock_warning reads stock from lagerstatus (sum across warehouses) like the order-line red-highlight, not the drifting varer.beholdning field
// 20260630 CDX/PK Changed the cleanup so that negative lines are only deleted if there is also at least one normal line (item no. >= 0) on the same order.
// 20260720 MJ bogfor(): check_periode_luk() called on fakturadate for friendly period-lock error on invoice posting.
// 20260729 CL/NTR function bogfor: Wrapped in transaktion('begin')/('commit'), with transaktion('rollback')
//                 added before every early return/failure path, so a failed posting no longer leaves
//                 partial writes (ordrer/ordrelinjer/kontoplan updates) committed without a matching
//                 transaktioner/kladdeliste row. Requested via CodeRabbit review.
// 20260729 CX/PHR function bogfor: Preserve an existing invoice number and only call get_next_invoice_number when no invoice number is assigned
// 20260729 CL/SZ functions bogfor and momsupdat: check global $db_modify_fejl before reporting
//                "OK" so a failed write inside the posting transaction surfaces as an error
//                instead of a phantom success (SD-595)
// 20260804 SZ function bogfor: the master merge moved the $db_modify_fejl check inside the
//             elseif(!$svar) branch, right after $fejl (which is never reassigned), making it
//             dead code and leaving the committed-success path unchecked; moved it back to
//             sit unconditionally before the shared return (SD-595)
// 20260813 Sawaneh function krediter: replacement serial row insert interpolated the whole
//             $batch_kob_id array as literal "Array" causing a SQL syntax error, so the fresh
//             salgslinje_id=0 row was never created on credit; insert batch_kob_id '0' like the
//             credit path in linjeopdat, and initialize $batch_kob_id as array
// 20260824 Sawaneh JOB-056 function momsupdat: free-text lines (vare_id=0) with their own bogf_konto/momssats
//             were invisible to the mixed-VAT detection, so the flat header-rate recalculation overwrote
//             ordrer.moms with header rate on the whole order while bogfor_nu posts VAT per line rate
//             (invoice 14239: 89.40 DKK ledger imbalance)
// 20260824 Sawaneh JOB-056 function bogfor_nu: new pre-flight check forkontrolPosteringsbalance rejects an
//             out-of-balance order BEFORE any transaktioner/openpost rows are written (previously the
//             imbalance was detected after posting, with no rollback for callers outside bogfor).
//             Also guarded the vatAccount rounding loops against infinite loop on empty SM account list
// 20260811 Sawaneh function batch: automatic batch reservation now uses fefo_order_clause() instead
//                  of 'order by kobsdate', so the batch expiring first is drawn first (FEFO).
//                  Items without due dates are unaffected - they still come out in kobsdate order.
// 20260831 CDX/MJ JOB-106 Allow credit-note return dates before the credit-note order date
// 20260908 CL/Sawaneh SST-763: duplicate pbsfakt() removed; includes/pbsfunc.php is included instead.
// 20260908 CDX/MJ JOB-106 Validate the date against the effective order type: an all-negative DO
//             order is turned into a DK credit note by bogfor(), but only after the date checks
//             had already run, so a valid return date was still rejected for that case
// 20260921 MJ SST-796 linjeopdat(): when a sale runs off negative stock the deficit batch_kob
//             was priced from the static varer.kostpris. Prefer the price on an open, unreceived
//             kreditorordre line for the same item (pris, less line discount, x the order's
//             valutakurs), keep varer.kostpris as the last resort, log which was used, and warn the
//             user once per delivery without blocking it.
// 20260923 MJ SST-796 Same fix applied to the negative-quantity/kreditnota deficit branch, which
//             read varer.kostpris too. Both branches now share deficit_cost_price().
// 20260914 CL/SZ SST-744: function bogfor_nu: moved the vat_account/findAccountVat check for a VAT-liable
//             line to before $d_kontrol/$k_kontrol are incremented for it, so a missing VAT code on the
//             posting account can never inflate the control totals without a matching posting; the
//             returned error now names the offending account and order instead of a bare generic string.
// 20260716 CL/LH Added caller-owned transactions for atomic imports.
// 20260916 CDX/LH Preserve the import transaction while posting; retain master invoice savepoints.
// 20261006 CL/LH SST-851: sidehoved() Tilbage/Luk (menu T and classic layout) ignores clicks in the first 600 ms after it exists, like the menu S header.
// 20261016 CL/MJ SST-876 linjeopdat(): a webshop that refuses the stock update is written to the php error log. Nothing read sync_shop_vare()'s answer before, so a shop could stop taking stock figures for days without a trace.
// 20261019 CL/LH MB-73: linjeopdat() adds the delivered quantity to coalesce(leveret,0), as NULL+n stayed NULL and fast invoicing and credit notes never recorded it.
//                opret_ordrelinje() inserts leveret = 0.
//                krediter_pos() starts the return line at leveret 0, as the sold line's leveret is now recorded and copying it cancelled the return.
//                Braces added to the brace-less ifs in the edited blocks.
// 20261022 CL/MJ SST-876 linjeopdat() marks the line instead of syncing it, and levering() tells the webshops once when every line is posted. An item on two lines was two sends, and a set the lines share was sent once per line: item 13054 is a component in 33 sets, so one order line was 198 webshop calls and the 30 second budget skipped everything after it.
// 20261027 CDX/MJ SST-876 Flush only document items during delivery and drain older webshop updates after posting commits.
// 20261027 CDX/MJ SST-876 Document that transactional delivery defers webshop sends until the transaction owner commits.
// 20261027 CL/LH MB-73 (review): linjeopdat() starts a line whose leveret is still NULL from its earlier batch_salg delivery
//                records instead of 0, so a delivery before the login backfill reaches the line keeps those earlier units.
// 20261008 SS The group discount is read from the discount matrix's 'NR' rows only (settings decision 20).
// 20261016 SS Review (PR #803): a discount row from the old page (DG/VG) still applies when the pair has no matrix row (NR), so no customer loses a discount at deploy.
// 20261029 CDX/MJ SST-876 Align the header version with this branch's behavior changes.
// 20261029 CL/MJ SD-784 opret_ordrelinje() writes the momslog.log debug line only when the file opened.
//                An unwritable temp/<db>/momslog.log no longer stops the order line with a TypeError on PHP 8.
// 20261101 CL/MJ SST-910 linjeopdat(): a return on an item without batch control goes back into the purchase batches.
//                With a reference it raises rest on the batches the original line sold from.
//                The rest of that return, and a return without a reference, gets a batch of its own at the line's cost.
// 20261106 CDX/NTR Use the shared file writer for momslog.log to apply shared runtime permissions.
// 20261110 CL/MJ SST-959 opret_ordrelinje(): a variant added without a price gets its own sales price, when it has one above 0, instead of the item's.
// 20261112 CL/MJ SST-959 Not on an item with a quantity discount: m_rabat() only discounts lines at the item's price (CodeRabbit).
// 20261112 CL/SS MB-49 bogfor_nu(): a POS sale with a card payment that posts nothing is refused instead of set to status 4.
//                A card name without a card account on a 0-kr sale (cash withdrawal) wrote no rows, so the cash count couldn't see the sale.
// 20261112 LOE SST-967 opret_ordre() and opret_ordre_kopi() let the caller's case and customer win; the request is only a fallback.
// 20261112 LOE SST-967 The text-selection view escapes what it prints and keeps only b and i.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261113 CDX/NTR SD-599: Extract GLS labels into their dedicated module.
// 20261116 CL/SS MB-49 bogfor_nu(): the nothing-posted check counts the rows this posting wrote on the till.
//                Day-end posting writes several sales' rows with ordre_id 0, and it is no longer refused.
// 20261117 CL/SS MB-49 bogfor_nu(): the nothing-posted check counts the rows this call inserted, not rows read back from transaktioner.
//                Rows another checkout commits on the same till meanwhile can no longer hide a sale that posted nothing.
// 20261117 CDX/NTR Filter stored order-text lookup HTML, preserving only attribute-free bold and italic formatting.
// 20261117 LOE SST-967 The text-selection view is refused for a page the case exception admitted, because the library is one list for the whole book.
// 20261118 CL/SS MB-49 pos_lines_amount(): an order's lines as absolute amounts after discount, for afslut()'s card-0 refusal.
// 20261118 CL/SS MB-49 bogfor_nu(): a card payment on a 0-kr sale with no card account is refused per sale, before the day-end batch adds them up.
//                Another sale's rows in the same batch no longer hide it.
// 20261119 CDX/NTR Merge master while preserving the SD-599 extraction and both file histories.
// 20261124 LOE SST-967 The library rows keep master's orderTextLookupHtml(); this branch's refusal for an admitted page stays in front of it.
// 20261125 CL/SS MB-49 bogfor_nu(): which payment is a card comes from pos_payment_is_card(), so cash under its Swiss name ('Cash', 'Cash on amount') and a pending terminal row ('!') are not refused.
// 20261125 CL/MMR MB-80 bogfor_nu: a foreign-currency invoice posts its VAT rounded to øre in the invoice currency before conversion, so 250.00 EUR at 745 is 1862.50 and not 1862.49 plus 0.02 currency and -0.01 øre difference rows.
//                 A converted amount is rounded once.
//                 Lines are grouped per revenue account and VAT account, so a line on an account already used with another VAT account is no longer dropped.
//                 A group with net 0 still posts its VAT.
//                 forkontrolPosteringsbalance() predicts with the same code (includes/salesPostingVat.php).
//                 DKK amounts are unchanged; the øre difference account no longer gets cancelling or split rows.
// 20261125 CL/MMR MB-80 (Codex round 1): the 3-decimal control totals decide again whether an invoice balances, as before, so ten DKK revenue groups at 100.005 still post with 0.05 on the øre account.
//                 What is left between the posted 2-decimal rows is booked as one row on the currency or øre difference account.
// 20261125 CL/MMR MB-80 (Codex round 2): the pre-flight decides on the unrounded 3-decimal control difference rounded once, as it did before, so an order at the 0.05 DKK cutoff is refused as before.
// 20261125 CL/MMR MB-80 (Codex round 3): the pre-flight also makes the posting's check (the rounded control sides), so an invoice that check refuses is refused before anything is written; bogfor_nu() decides on the rounded sides as before.
//                 bogfor_nu() includes genberegn.php and forfaldsdag.php via __DIR__.
// 20261125 CL/MMR MB-80 (Codex round 4): forkontrolDifferenceAccount() finds and checks the currency or øre difference account before anything is written; a blank or 0 currency account (VK box3) counts as missing, and a ledger-only rounding then goes to the øre account as before.
// 20261125 CL/MMR MB-80 (Codex round 5): the øre account is checked in kontoplan (kontotype D) also for a ledger-only rounding, so no account the fix chooses can fail after writing.
// 20261125 CL/MMR MB-80 (Codex round 6): a difference account is only required when a difference row is written; a control difference within the limits with balanced posted rows needs none.
// 20261125 CL/MMR MB-80 (Codex round 7): bogfor_nu() posts the groups, projects and VAT the pre-flight computed instead of reading the lines again, and the lines are read in a fixed order (id breaks ties).
// 20261130 CL/MMR MB-80 Merge master, keeping the SD-599 commission settlement extraction next to the sales posting VAT include.
// 20261130 CL/MMR MB-80 (review): forkontrolPosteringsdifference() splits a foreign-currency invoice's VAT per the VAT account bogfor_nu() posts on (findAccountVat() for a line without one).
//                 forkontrolDifferenceAccount() requires kontotype D on the øre account only for a control difference; a ledger-only rounding posts on any existing account, as before MB-80.
// 20261130 CL/MMR MB-80 (CodeRabbit): forkontrolVatAccounts() finds the VAT account of every VAT row before anything is written; bogfor_nu() refuses an order without one there, with the posting loop's message.
// 20261201 CL/MMR MB-80 (review): the VAT account check before writing also covers a POS sale and a day-end batch, from a plan read for the check only.
// 20261201 CL/MMR MB-80 (Codex round 14): the check updates the plan the posting uses, and the posting loop (POS too) takes the VAT accounts it found instead of looking them up again.
// 20261201 CL/MMR MB-80 Merge master, keeping SST-959's variant price in opret_ordrelinje() (#1104) and both file histories.
// 20261203 CL/MMR MB-80 (review): a POS sale or day-end batch posts the groups checked before its first row (no second read of its lines).
//                 Project codes are escaped in the ledger and open-item inserts.
//                 A foreign-currency invoice gets its VAT allocated at any rate, from ordrer.moms also when the header VAT rate is 0.
//                 A VAT account stored on a line must exist in this year's kontoplan before writing.
//                 A ledger-only rounding goes to the øre account as before MB-80 (the currency account only when there is no usable øre account).
// 20261204 CL/MMR MB-80 (Codex round 20): the open item's project list comes from the projects posted on the revenue and VAT rows, not from a second read of the lines.
// 20261204 CL/MMR MB-80 (Codex round 21): the projects are read with the query and order used before MB-80 (no order by), so the open item's project list keeps its old form.
// 20261204 CL/MMR MB-80 (Codex round 22): the VAT allocation breaks øre ties by revenue account, VAT account and project code, not by the order the projects were read.
// 20261204 CL/MMR MB-80 (Codex round 17): a VAT account found from the revenue account's VAT code is used as before (findAccountVat() unchanged), not checked in kontoplan.
// 20261204 CL/MMR MB-80 (Codex rounds 24-25): the plan and MB-80's checks run before the order loop, which inserts the till payment of an ordinary order with till fields, so a refusal writes nothing.
// 20261204 CL/MMR MB-80 (Codex round 26): bogfor_nu() casts the order id (or each id of a list) to an integer before building its queries.
// 20261204 CL/MMR MB-80 (Codex round 27): the difference account must be whole digits; the difference row's and the revenue row's values are cast or escaped.
// 20261204 CL/MMR MB-80 (Codex round 28): every account number the posting reads from the settings (VK box3, OreDif box2, $difkto, a VAT group's account) goes through forkontrolPlainAccount(): whole digits, else missing.
// 20261204 CL/MMR MB-80 (Codex round 29): at most 15 digits (kontonr numeric(15,0)); MB-80's checks run before the report_number column check; the VAT row's values are cast or escaped.
// 20261204 CL/MMR MB-80 (Codex round 30): the VAT row posts the account checked before writing (a stored negative account too); VAT account 1 is refused before writing.
// 20261204 CL/MMR MB-80 (Codex round 31): bogfor_nu()'s single-statement if/else/for bodies on their own line get braces (whitespace and braces only; the compiled code is unchanged).
// 20261204 CL/MMR MB-80 (Codex round 33): every text value bogfor_nu() puts into a quoted SQL value (description, invoice number, account numbers, dates, currency, payment types, employee, debtor group) goes through salesPostingSqlText().
// 20261204 CL/MMR MB-80 (Codex round 35): the final ledger recheck (201701004) checks only the order's own rows outside POS and takes the øre account as a plain account number.
// 20261204 CL/MMR MB-80 (Codex round 36): forkontrolPlainAccount() accepts a negative account number, as kontoplan does.
// 20261204 CL/MMR MB-80 (decision after round 36): the final ledger recheck's correction (øre account, row, balance) is master's again; MB-80 keeps only the quoted lookup and the own-rows scope for a single invoice (POS: SST-1090).
// 20261204 CL/MMR MB-80 (Codex round 37): the numbers on the lines the quoting sweep changed are cast (ids as integers, amounts as numbers); the POS difference branch is master's text again (SST-1090).
// 20261204 CL/MMR MB-80 (Codex round 38): bogfor_nu() reads the order, account, credit-note, employee, open-item ids, afd, the year and the report number as integers, and the debtor balance and the rate as numbers.
// 20261208 CL/MMR MB-80 Merge master (SST-967 #1067 and later), keeping both file histories; SST-959's lines are already in master's history above.

include_once(__DIR__ . '/stdFunc/fefo.php'); # fefo_order_clause() - used by batch()
require_once __DIR__ . '/sharedFile.php';
require_once __DIR__ . '/salesPostingVat.php';
require_once __DIR__ . '/orderFuncIncludes/commissionSettlement.php';
require_once __DIR__ . '/orderFuncIncludes/glsLabel.php';
require_once __DIR__ . '/orderFuncIncludes/posPaymentType.php';

/**
 * Check whether a delivery date invalidly precedes its order date.
 *
 * Customer credit notes use levdate as the return date, so their date is not
 * ordered relative to the date on which the credit note was created.
 *
 * @return bool True when the delivery date is invalid for this order type.
 */
function delivery_date_before_order_date($art, $levdate, $ordredate)
{
	return !$levdate || ($art !== 'DK' && $levdate < $ordredate);
}

/**
 * Decide whether an order will be converted into a credit note when it is posted.
 *
 * bogfor() turns an all-negative DO order into a DK credit note (its $dan_kn flag),
 * but not until after the delivery date has been validated. Callers that validate
 * earlier have to classify the order themselves, or they reject a return date that
 * is legitimately older than the order date.
 *
 * Mirrors the $dan_kn loop in bogfor(): same query, same row order, same conditions.
 *
 * @param int|string $id  Order id.
 * @param string     $art Order type as currently stored.
 * @return bool True when this is a DO order whose lines all point the credit way.
 */
function order_becomes_credit_note($id, $art)
{
	if ($art !== 'DO') {
		return false;
	}
	$id = intval($id);
	$dan_kn = 1;
	$a = 0;
	$z = 0;
	$q = db_select("select vare_id, antal from ordrelinjer where ordre_id = '$id' and antal != '0' order by saet", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$z++;
		if ($r['antal'] < 0) {
			$a += $r['antal'];
		}
		if ($r['vare_id'] && $r['antal'] >= 0) {
			$dan_kn = 0;
		}
		if ($dan_kn && !$a) {
			$dan_kn = 0;
		}
	}
	if ($dan_kn && !$z) {
		$dan_kn = 0;
	}
	return (bool)$dan_kn;
}

function levering($id,$hurtigfakt,$genfakt,$webservice=false) {
	/* echo "<!--function levering start-->"; */
	#cho "$id,$hurtigfakt,$genfakt,$webservice<br>";
	# Denne funktion kontrollerer levering of kalder funktioner som registrerer salget i tabellerne varer,batch_salg og ect batch_kob
	global $afd_lager;
	global $regnaar;
	global $levdate;
	global $lev_nr;
	global $db,$db_skriv_id;

	$fejl=0;

	$lager = array();
	#$fp=fopen("../temp/ordrelev.log","a");
	$r = db_fetch_array(db_select("select afd,art,ref from ordrer where id = $id", __FILE__ . " linje " . __LINE__));
	$afd = $r['afd'];
	$art = $r['art'];
	$ref = $r['ref'];
	if ($afd == '') {
		if ($r['art'] == 'PO' && $r['felt_5']) { #20161011
			if ($r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr='1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__))) {
				$afdelinger = explode(chr(9), $r['box3']);
				$tmp = $r['felt_5'] - 1;
				$afd = $afdelinger[$tmp];
			}
		}
	}

	$variant_varer = array(); //20181223
	$x = 0;
	$qtxt = "SELECT distinct(vare_id) FROM variant_varer";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$variant_varer[$x] = $r['vare_id'];
		$x++;
	}

	if ($afd == '') {
		if ($ref) {
			$r = db_fetch_array(db_select("select ansatte.afd from ansatte where navn='$ref'", __FILE__ . " linje " . __LINE__));
			$afd = $r['afd'] * 1;
			if ($afd == '') {
				$r = db_fetch_array(db_select("select ansat_id from brugere where brugernavn='$ref'", __FILE__ . " linje " . __LINE__));
				$ansat_id = $r['ansat_id'] * 1;
				$r = db_fetch_array(db_select("select afd from ansatte where id='$ansat_id'", __FILE__ . " linje " . __LINE__));
				$afd = $r['afd'] * 1;
				$afd = $r['afd'] * 1;
			}
			db_modify("update ordrer set afd='$afd' where id='$id'", __FILE__ . " linje " . __LINE__);
		}
	}
	if ($afd) { #20161022
		$qtxt = "select box1 from grupper where kodenr='$afd' and art = 'AFD'";
		($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $afd_lager = (int) $r['box1'] : $afd_lager = 0;
		;
		if (!$afd_lager) {
			$qtxt = "select kodenr from grupper where box1='$afd' and art = 'LG'";
			($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $afd_lager = (int) $r['kodenr'] : $afd_lager = 0;
		}
	}
	#exit;
	#transaktion(commit);
	#xit;
	$q = db_select("select lev_nr from batch_salg where ordre_id = $id order by lev_nr", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($lev_nr <= $r['lev_nr']) {
			$lev_nr = $r['lev_nr'] + 1;
		}
	}
	if (!$lev_nr)
		$lev_nr = 1;

	$x = 0;

	db_modify("update variant_varer set variant_beholdning=0 where variant_beholdning is NULL", __FILE__ . " linje " . __LINE__);

	$q = db_select("select id,lager from ordrelinjer where ordre_id = '$id' and posnr > '0' order by posnr", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$x++;
		db_modify("update ordrelinjer set posnr='$x' where id='$r[id]'", __FILE__ . " linje " . __LINE__);
	}
	$query = db_select("select * from ordrer where id = $id", __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);

	$ref = $row['ref'];
	$levdate = $row['levdate'];
	$ordredate = $row['ordredate']; #20150810
	$fakturadate = $row['fakturadate'];
	$art = $row['art'];

	if ($regnaar) { // 20230719
		$qtxt = "select box1, box2, box3, box4 from grupper where art='RA' and kodenr='$regnaar'";
		if ($row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			#	$year=substr(str_replace(" ","",$row['box2']),-2); #aendret 060308 - grundet mulighed for fakt i aar 2208
			$year = trim($row['box2']);
			$aarstart = str_replace(" ", "", $year . $row['box1']);
			#	$year=substr(str_replace(" ","",$row['box4']),-2);
			$year = trim($row['box4']);
			$aarslut = str_replace(" ", "", $year . $row['box3']);
		}
	}

	#if ($hurtigfakt && !$fakturadate) {
	#	$fakturadate=date("Y-m-d");
	#	db_modify("update ordrer set fakturadate = '$fakturadate' where id = $id",__FILE__ . " linje " . __LINE__);
	#}

	if ($hurtigfakt && $fakturadate && $fakturadate != $levdate) {
		db_modify("update ordrer set levdate = fakturadate where id = $id", __FILE__ . " linje " . __LINE__);
		# exit;
		$levdate = $fakturadate;
	}
	if ($hurtigfakt && $fakturadate && (!$ordredate || $ordredate > $fakturadate)) {
		db_modify("update ordrer set ordredate = fakturadate where id = $id", __FILE__ . " linje " . __LINE__);
		$ordredate = $fakturadate;
	}
	$r = db_fetch_array(db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	if (!$r['levdate']) {
		if ($webservice)
			return ('Manglende leveringsdato');
		else
			print "<BODY onLoad=\"javascript:alert('Leveringsdato SKAL udfyldes')\">";
		exit;
	} else {
		$effektiv_art = order_becomes_credit_note($id, $art) ? 'DK' : $art;
		if (!$hurtigfakt && delivery_date_before_order_date($effektiv_art, $r['levdate'], $r['ordredate'])) {
			print "<BODY onLoad=\"javascript:alert('Leveringsdato er f&oslash;r ordredato $r[levdate]<$r[ordredate]')\">";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
			exit;
		}
		list($year, $month, $day) = explode('-', $r['levdate']);
		$year = trim($year);
		$tmp = date("Y");
		if (!$hurtigfakt && $art != 'PO' && !$webservice && !$genfakt && ($year < $tmp - 10 || $year > $tmp + 10)) {
			print "<BODY onLoad=\"javascript:alert('Tjek leveringsdato $levdate')\">";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
			exit;
		}
		if ($hurtigfakt == 'on' && !$fakturadate) {
			$fakturadate = date('Y-m-d');
			db_modify("update ordrer set fakturadate='$fakturadate' where id='$id'", __FILE__ . " linje " . __LINE__);
			#		 #print "<meta http-equiv=\"refresh\" content=\"0;URL=fakturadato.php?id=$id&returside=levering.php&hurtigfakt=on\">";
		#exit;
		}
		if ($fejl == 0) {
			$fakturanr = 1;
			$x = 0;

			$query = db_select("select * from ordrelinjer where ordre_id = '$id' order by posnr,id", __FILE__ . " linje " . __LINE__);
			while ($row = db_fetch_array($query)) {
				if (($row['posnr'] > 0) && (strlen(trim(($row['varenr']))) > 0)) {
					$x++;
					$linje_id[$x] = $row['id'];
					$folgevare[$x] = $row['folgevare'];
					$kred_linje_id[$x] = $row['kred_linje_id'];
					$vare_id[$x] = $row['vare_id'];
					$varenr[$x] = $row['varenr'];
					$antal[$x] = afrund($row['antal'], 3); #20131202
					$leveres[$x] = afrund($row['leveres'], 3); #20131202
					$pris[$x] = $row['pris'];
					$kostpris[$x] = $row['kostpris'];
					$rabat[$x] = $row['rabat'];
					$nettopris[$x] = $row['pris'] - ($row['pris'] * $row['rabat'] / 100);
					$serienr[$x] = trim($row['serienr']);
					$posnr[$x] = $row['posnr'];
					$bogf_konto[$x] = $row['bogf_konto'];
					$variant_id[$x] = (int) $row['variant_id'];
					if ($hurtigfakt == 'on')
						$leveres[$x] = $antal[$x];
					$lager[$x] = $row['lager'] * 1;
					if (!$lager[$x])
						$lager[$x] = 1;
				}
			}
			$linjeantal = $x;
			if (count($variant_varer)) { //20181223
				for ($x = 1; $x <= $linjeantal; $x++) {
					if (!$variant_id[$x] && in_array($vare_id[$x], $variant_varer)) {
						alert("Ingen variantinformation for varenr: $varenr[$x], variantvarer skal indsættes med stregkode");
						print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
						exit;
					}
				}
			}
			for ($x = 1; $x <= $linjeantal; $x++) {
				$tidl_lev = 0;
				$qtxt = "select antal from batch_salg where linje_id = $linje_id[$x]";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$tidl_lev = $tidl_lev + $r['antal'];
				}
				if ($hurtigfakt == 'on')
					$leveres[$x] = $antal[$x] - $tidl_lev;
				if (($antal[$x] > 0) && ($antal[$x] < $leveres[$x] + $tidl_lev)) {
					print "<BODY onLoad=\"javascript:alert('Der er sat for meget til levering (pos nr. $posnr[$x])')\">";
					print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
					exit;
				}
				if ($art != 'PO' && $serienr[$x]) {
					if ($leveres[$x] > 0) {
						$sn_antal[$x] = 0;
						$query = db_select("select * from serienr where salgslinje_id = '$linje_id[$x]' and batch_salg_id=0", __FILE__ . " linje " . __LINE__);
						while ($row = db_fetch_array($query))
							$sn_antal[$x]++;
						if ($leveres[$x] != $sn_antal[$x]) {
							print "<BODY onLoad=\"javascript:alert('Der er sat $leveres[$x] til levering men valgt $sn_antal[$x] serienumre (pos nr: $posnr[$x])')\">";
							print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
							exit;
						}
					}
					if ($leveres[$x] < 0) {
						$sn_antal[$x] = 0;
						if ($art == 'DK')
							$qtxt = "select * from serienr where salgslinje_id = $kred_linje_id[$x]*-1";# 20121001 Rettet KO til DK 
						else
							$qtxt = "select * from serienr where salgslinje_id <0 and vare_id=$vare_id[$x]";
						$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
						while ($row = db_fetch_array($q)) {
							db_modify("insert into serienr (vare_id,kobslinje_id,salgslinje_id,batch_kob_id,batch_salg_id,serienr) values ('$vare_id[$x]','$kred_linje_id[$x]','0','0','0','$row[serienr]')", __FILE__ . " linje " . __LINE__);
							$sn_antal[$x]++;
						}
						if ($leveres[$x] + $sn_antal[$x] != 0) {
							$tmp = $leveres[$x] * -1;
							print "<BODY onLoad=\"javascript:alert('Der er sat $tmp til returnering men valgt $sn_antal[$x] serienumre (pos nr: $posnr[$x])')\">";
							print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
							exit;
						}
					}
				}
				if ($leveres[$x] < 0 && $art == 'DK') {
					$tidl_lev = 0;
					$query = db_select("select * from batch_kob where linje_id = '$linje_id[$x]' and ordre_id=$id", __FILE__ . " linje " . __LINE__);
					while ($row = db_fetch_array($query))
						$tidl_lev = $tidl_lev - $row['antal'];
					if ($leveres[$x] > $tidl_lev + $antal[$x])
						$leveres[$x] = $antal[$x] - $tidl_lev;
				}
				// Limit return delivery, to amounts delivered.
				if ($leveres[$x] < 0 && $art == 'DO') {
					$tidl_lev_do = 0;
					$qtxt = "select antal from batch_salg where linje_id = '$linje_id[$x]' and ordre_id='$id'";
					$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
					while ($row = db_fetch_array($query)) $tidl_lev_do = $tidl_lev_do + $row['antal'];
					if ($tidl_lev_do > 0 && -$leveres[$x] > $tidl_lev_do) $leveres[$x] = $tidl_lev_do * -1;
				}
			}
			for ($x = 1; $x <= $linjeantal; $x++) {
				$sn_start = 0;
				$query = db_select("select * from varer where id='$vare_id[$x]'", __FILE__ . " linje " . __LINE__);
				$row = db_fetch_array($query);
				#			$kostpris[$x]=$row['kostpris'];
				$gruppe[$x] = $row['gruppe'];
				if ($row['beholdning']) {
					$beholdning[$x] = $row['beholdning'];
				} else
					$beholdning[$x] = 0;
				$beholdning[$x] = $beholdning[$x] - $leveres[$x];
				if (trim($row['samlevare']) == 'on') {
					#				samlevare($id,$art,$linje_id[$x], $vare_id[$x], $leveres[$x])
#				for ($a=1; $a<=$leveres[$x]; $a++) samlevare($vare_id[$x], $linje_id[$x]);
				}
				if (!$gruppe[$x]) {
					print "<BODY onLoad=\"javascript:alert('Vare tilh&oslash;rer ikke nogen varegruppe - kontroller vare og indstillinger! (pos nr: $posnr[$x])')\">";
					if ($art == 'PO')
						print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?id=$id\">";
					else
						print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
					exit;
				}
				if ($vare_id[$x] && $leveres[$x]) {
					linjeopdat($id, $gruppe[$x], $linje_id[$x], $beholdning[$x], $vare_id[$x], $leveres[$x], $pris[$x], $nettopris[$x], $rabat[$x], $row['samlevare'], $x, $posnr[$x], $serienr[$x], $kred_linje_id[$x], $bogf_konto[$x], $variant_id[$x], $lager[$x], $webservice);
					#				if (trim($row['samlevare'])=='on') {
#					$q2 = db_select("select * from varer where id='$vare_id[$x]'",__FILE__ . " linje " . __LINE__);
#					while($r2 =db_fetch_array($q2)) 
#				}
				}
			}
		}
	}
	#fclose ($fp);
/* echo "<!--function levering slut-->"; */
	#xit;
	# SST-876: every line is marked. With an open transaction, the flush defers these
	# figures until the owner drains after commit; otherwise it sends the document now.
	# Failed item numbers belong to the screen caller, never a popup in this shared function.
	$shopSync = shopSyncFlush(0); # Document only; the transaction owner drains after commit.
	if (shopSyncFailed($shopSync)) {
		error_log("saldi: shop stock sync failed on order $id for: " . implode(', ', shopSyncFailedItems()));
	}
	return ("OK");
} #endfunc levering

#############################################################################################
function linjeopdat($id, $gruppe, $linje_id, $beholdning, $vare_id, $antal, $pris, $nettopris, $rabat, $samlevare, $linje_nr, $posnr, $serienr, $kred_linje_id, $bogf_konto, $variant_id, $lager, $webservice = false)
{

	#xit;

	# Denne funktion finder de kontonumre fra kontoplanen som de elkelte ordrelinjer skal bogføres på, og tilføjer dem på ordrelinjen 
	# Kaldes fra funktionen levering - 

	# echo "Linjeopdat: $antal - $id - $linje_id - $kred_linje_id<br>";
	global $art;
	global $db, $db_skriv_id;
	global $fakturadate, $fp;
	global $lev_nr, $levdate;
	global $regnaar, $ref;
	global $sn_id;
	global $sprog_id;            # SST-796 for findtekst() on the estimated-cost warning

	$antal *= 1;

	if (!$levdate) {
		$levdate = date("Y-m-d");
	}

	// 20261027 CL/LH MB-73 (review): a line whose leveret is still NULL was created before the column got DEFAULT 0,
	// and the one-time backfill (includes/opdat_func/backfillOrderLineDelivered.php) has not reached it yet; it runs
	// at login, a window at a time, and API, SOAP and remoteBooking deliveries never log in. Such a line starts from
	// its earlier delivery records, summed as the backfill and debitor/ordre.php sum them, so the result is the one
	// the backfill followed by this delivery would give. Read before this delivery writes to batch_salg.
	$qtxt = "select sum(batch_salg.antal) as antal from ordrelinjer, batch_salg where ordrelinjer.id = '" . (int)$linje_id . "'";
	$qtxt .= " and ordrelinjer.leveret is null and batch_salg.linje_id = ordrelinjer.id";
	$qtxt .= " and batch_salg.ordre_id = ordrelinjer.ordre_id and batch_salg.vare_id = ordrelinjer.vare_id";
	$deliveredRecords = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$deliveredBefore = (float)($deliveredRecords['antal'] ?? 0);

	$query = db_select("select * from grupper where art='VG' and kodenr='$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__); #VG = Varegruppe
	if ($row = db_fetch_array($query)) {
		$box1 = trim($row['box1']);
		$box2 = trim($row['box2']);
		$box3 = trim($row['box3']);
		$box4 = trim($row['box4']);
		$box8 = trim($row['box8']);
		$box9 = trim($row['box9']);
	} else {
		$r = db_fetch_array(db_select("select posnr from ordrelinjer where id = '$linje_id'", __FILE__ . " linje " . __LINE__));
		print "<BODY onLoad=\"javascript:alert('Varegruppe ikke opsat korrekt, pos nr $r[posnr]')\">";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	}
	if (!$box3 || !$box4) { # box3 & box4 er kontonumre for varekøb og varesalg
		$fejltekst = "Varegruppe $gruppe mangler kontonummer for varek&oslash;b og/eller varesalg (Indstillinger -> Varegrp)";
		print "<BODY onLoad=\"javascript:alert('$fejltekst')\">";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	}
	if ($box8 != 'on') { #box 8 angiver om vare(gruppen) er lagerført #20130408
		if ($bogf_konto)
			$box4 = $bogf_konto; # hvis funktionen kaldes med en bogføringskonto overruler denne box4
		db_modify("update ordrelinjer set bogf_konto=$box4 where id='$linje_id'", __FILE__ . " linje " . __LINE__);
		$qtxt = "select sum(antal) as leveret from batch_salg where linje_id='$linje_id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r['leveret'] > 0 && $antal < 0) { #20180913
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['antal'] && $r['antal'] + $antal <= 0) {
					$qtxt = "delete from batch_salg where id = '$r[id]'";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					if ($r['batch_kob_id']) {
						$qtxt = "update batch_kob set rest=rest+$r[antal] where id = '$r[batch_kob_id]'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
					$antal += $r['antal'];
				} elseif ($r['antal']) {
					$qtxt = "update batch_salg set antal=antal+$antal where id = '$r[id]'";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					if ($r['batch_kob_id']) {
						$qtxt = "update batch_kob set rest=rest-$antal where id = '$r[batch_kob_id]'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
					$antal = 0;
				}
			}
		}
		if ($antal) {
			if (!$levdate)
				$levdate = date("Y-m-d");
			$qtxt = "insert into batch_salg(batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, pris, lev_nr,lager,variant_id)";
			$qtxt .= " values ";
			$qtxt .= "(0, '$vare_id', '$linje_id', '$levdate', '$id', '$antal', '$pris', '$lev_nr','$lager','$variant_id')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			if ($serienr) {
				$r2 = db_fetch_array(db_select("select max(id) as id from batch_salg where linje_id='$linje_id' and ordre_id='$id'", __FILE__ . " linje " . __LINE__));
				if ($r2['id']) db_modify("update serienr set batch_salg_id=$r2[id] where salgslinje_id='$linje_id' and batch_salg_id=0", __FILE__ . " linje " . __LINE__);
			}
		}
	} else {
		$r = db_fetch_array(db_select("select fast_db from ordrelinjer where id='$linje_id'", __FILE__ . " linje " . __LINE__));
		$fast_db = $r['fast_db'];
		if ($bogf_konto)
			$box4 = $bogf_konto;
		db_modify("update ordrelinjer set bogf_konto=$box4 where id='$linje_id'", __FILE__ . " linje " . __LINE__);
		$qtxt = "update varer set beholdning=$beholdning where id='$vare_id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		if ($beholdning < 0) {
			$qtxt = "select var_value from settings where var_name = 'DisItemIfNeg' and var_grp = 'varer'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$qtxt = "update varer set lukket='1' where id='$vare_id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
		$tmp = $antal * -1;
		$qtxt = "select id,beholdning from lagerstatus where vare_id='$vare_id' and variant_id = '$variant_id' and lager='$lager'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)); #20161011 + næste 2
		if ($lager > 0)
			$ny_beh = $r['beholdning'] + $tmp;
		else
			$ny_beh = $beholdning;
		if ($r['id']) {
			$qtxt = "delete from lagerstatus where vare_id='$vare_id' and variant_id = '$variant_id' and lager='$lager' and id !='$r[id]'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			$qtxt = "update lagerstatus set beholdning='$ny_beh' where id='$r[id]'";
		} else
			$qtxt = "insert into lagerstatus (vare_id,variant_id,beholdning,lager) values ('$vare_id','$variant_id','$tmp','$lager')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		if ($variant_id) {
			db_modify("update variant_varer set variant_beholdning=variant_beholdning+$tmp where id='$variant_id'", __FILE__ . " linje " . __LINE__);
		}
		if ($box9 == 'on') { # #box 9 angiver om vare(gruppen) er underlagt batchkontrol
			if ($antal < 0)
				krediter($id, $levdate, $beholdning, $vare_id, $antal * -1, $pris, $linje_id, $serienr, $kred_linje_id, $lager, $variant_id);
			else
				batch_salg_lev($id, $levdate, $fakturadate, $beholdning, $vare_id, $antal, $pris, $nettopris, $linje_id, $linje_n, $posnr, $serienr, $lager, $variant_id);
		} else {
			if ($bogf_konto)
				$box4 = $bogf_konto;
			$qtxt = "update ordrelinjer set bogf_konto=$box4 where id='$linje_id'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			if ($art == 'DK' || $antal < 0) {
				$tmp = $antal * -1;
				$bk_id = 0;
				if ($kred_linje_id) { # One row per batch: what the original line took from it in all its deliveries
					$qtxt = "select batch_kob_id, sum(antal) as antal, max(id) as id from batch_salg";
					$qtxt .= " where linje_id = '$kred_linje_id' and vare_id = '$vare_id' group by batch_kob_id order by max(id) desc"; #20170507
				} else {
					$qtxt = "select * from batch_salg where linje_id = '$linje_id' and batch_kob_id != 0  order by id desc";
				}
				
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$bs_antal = $r['antal'];
					$bs_id = $r['id'];
					$bk_id = $r['batch_kob_id']; # 20170507
					$qtxt = "select antal,rest,lager from batch_kob where id = '$bk_id'"; #20170507
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if (!$r2) {
						continue; # No batch behind the row (batch_kob_id 0): nothing to give back to
					}
					$tmp2 = $r2['antal'] - $r2['rest']; #$tmp2 er det antal det kan lægges tilbage på linjen.
					if ($kred_linje_id) {
						// 20261101 CL/MJ SST-910 Only a batch in the warehouse the return goes to takes
						//             it back, because a sale only draws from its own warehouse. And only
						//             what the original line took from it, less what earlier credits of
						//             that line already returned to it (their rows are negative).
						if ((int)$r2['lager'] != (int)$lager) {
							continue;
						}
						$qtxt = "select coalesce(sum(bs.antal), 0) as antal from batch_salg bs, ordrelinjer ol where ol.id = bs.linje_id";
						$qtxt .= " and ol.kred_linje_id = '$kred_linje_id' and bs.batch_kob_id = '$bk_id' and bs.vare_id = '$vare_id'";
						$r3 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						$bs_antal += (float)$r3['antal'];
					}

					$max_retur = min($tmp, $tmp2, $bs_antal);
					
					if ($max_retur > 0) {
						$ny_rest = $r2['rest'] + $max_retur;
						// 20261101 CL/MJ SST-910 A credit note with a reference puts the quantity back
						//             on the batches the original line sold from as well, so a later sale
						//             takes its cost from them. It keeps a negative batch_salg row per
						//             batch instead of shrinking the original line's rows.
						$qtxt = "update batch_kob set rest='$ny_rest' where id = '$bk_id'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						if ($kred_linje_id) {
							$qtxt = "insert into batch_salg(batch_kob_id,vare_id,linje_id,salgsdate,ordre_id,antal,pris,lev_nr,lager,variant_id)";
							$qtxt .= " values ";
							$qtxt .= "('$bk_id', '$vare_id', '$linje_id', '$levdate', '$id', '" . ($max_retur * -1) . "', '$pris', '$lev_nr','$lager','$variant_id')";
							db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						} else {
							$qtxt = "update batch_salg set antal=antal-$max_retur where id = '$bs_id'";
							db_modify($qtxt, __FILE__ . " linje " . __LINE__);
							db_modify("delete from batch_salg where id='$bs_id' and antal <= 0", __FILE__ . " linje " . __LINE__);
						}
						$tmp -= $max_retur;
					}
				}

				$tmp = round($tmp, 3); # No batch for a float remainder of the subtraction above
				if ($tmp) { # F.eks negativt salg uden købsreference
					// 20261101 CL/MJ SST-910 The returned quantity no batch takes back gets a batch of
					//             its own, so stock and batches stay equal and a later sale takes its
					//             cost from it. antal stays 0, like a deficit batch, because the
					//             negative batch_salg row already counts the return in
					//             sum(batch_kob.antal) - sum(batch_salg.antal). With a reference
					//             (the original sale came from a deficit or untracked batch) its price
					//             is the original line's cost; without one, or when that is 0, it is
					//             deficit_cost_price().
					$kostpris = 0;
					if ($kred_linje_id && $tmp > 0) {
						$r = db_fetch_array(db_select("select kostpris from ordrelinjer where id = '" . (int)$kred_linje_id . "'", __FILE__ . " linje " . __LINE__));
						$kostpris = (float)($r['kostpris'] ?? 0);
					}
					if (!$kred_linje_id || ($tmp > 0 && $kostpris <= 0)) {
						// 20260923 MJ SST-796 Same stale-cost-price exposure as the normal-sale branch
						//             below: this quantity has no batch_kob behind it, so its cost was
						//             taken from the static varer.kostpris. An open purchase line is the
						//             better estimate. Shared resolver so the two branches cannot drift
						//             apart again.
						include_once(__DIR__ . "/stdFunc/findOpenPurchaseCost.php");
						$kostpris = deficit_cost_price($vare_id, $linje_id, $variant_id, $fp, $sprog_id, 'negativt salg/kreditnota', $webservice);
						db_modify("update ordrelinjer set kostpris='$kostpris' where id ='$linje_id'", __FILE__ . " linje " . __LINE__);
					}
					$tmp2 = $tmp * -1;
					$bk_id = 0;
					if ($tmp > 0) { # A positive line on a credit note is a sale and keeps an unlinked row
						$qtxt = "insert into batch_kob(vare_id, linje_id, ordre_id, kobsdate, fakturadate, antal, rest, pris, lager, variant_id) ";
						$qtxt .= "values ('$vare_id', '0', '0', '$levdate', '$levdate', '0', '$tmp', '$kostpris', '$lager', '$variant_id')";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						$r = db_fetch_array(db_select("select max(id) as id from batch_kob where vare_id='$vare_id' and linje_id='0'", __FILE__ . " linje " . __LINE__));
						$bk_id = (int)$r['id'];
					}
					db_modify("insert into batch_salg(batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, pris, lev_nr,lager,variant_id) values ('$bk_id', '$vare_id', '$linje_id', '$levdate', '$id', '$tmp2', '$pris', '$lev_nr','$lager','$variant_id')", __FILE__ . " linje " . __LINE__);
				}
			} else {
				$tmp = $antal;
				$qtxt = "select * from batch_kob where vare_id = '$vare_id' and rest > '0' and lager = '$lager' order by id";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$ny_rest = $r['rest'];
					if ($tmp && $ny_rest) {
						if ($ny_rest >= $tmp) { #Så kan alle være på samme linje
							$ny_rest = $ny_rest - $tmp;
							$qtxt = "insert into batch_salg(batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, pris, lev_nr,lager,variant_id)";
							$qtxt .= " values ";
							$qtxt .= "('$r[id]', '$vare_id', '$linje_id', '$levdate', '$id', '$tmp', '$pris', '$lev_nr','$lager','$variant_id')";
							db_modify($qtxt, __FILE__ . " linje " . __LINE__);
							$tmp = 0;
						} else { #alle kan ikke være på samme linje så vi lægger det vi kan og går videre til næste linje.
							if ($ny_rest) {
								$qtxt = "insert into batch_salg(batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, pris, lev_nr,lager,variant_id)";
								$qtxt .= " values ";
								$qtxt .= "('$r[id]', '$vare_id', '$linje_id', '$levdate', '$id', '$ny_rest', '$pris', '$lev_nr','$lager','$variant_id')";
								db_modify($qtxt, __FILE__ . " linje " . __LINE__);
							}
							$tmp -= $ny_rest;
							$ny_rest = 0;
						}
					}
					db_modify("update batch_kob set rest='$ny_rest' where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
				}
				if ($tmp) {
					// 20260921 MJ SST-796 Selling off negative stock: no batch_kob with rest > 0
					//             covers this quantity, so a deficit batch is written below. Its price
					//             used to come straight from the static varer.kostpris, which at
					//             Den-Tec was three years old - a machine bought at EUR 18.500 (kurs
					//             7,50 = 138.750 kr) went out on an invoice at 88.100,93 kr, with the
					//             real price sitting on an open purchase line for the same item the
					//             whole time. Prefer that line; keep varer.kostpris as the last resort.
					include_once(__DIR__ . "/stdFunc/findOpenPurchaseCost.php");
					$kostpris = deficit_cost_price($vare_id, $linje_id, $variant_id, $fp, $sprog_id, 'salg fra negativ lagerbeholdning', $webservice);
					db_modify("update ordrelinjer set kostpris='$kostpris' where id ='$linje_id'", __FILE__ . " linje " . __LINE__);
					$tmp2 = $tmp * -1;
					$qtxt = "insert into batch_kob(vare_id, linje_id, ordre_id, antal,rest,pris,lager,variant_id) ";
					$qtxt .= " values ";
					$qtxt .= "('$vare_id', '0', '0','0','$tmp2','$kostpris','$lager','$variant_id')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					$r = db_fetch_array(db_select("select max(id) as id from batch_kob where vare_id='$vare_id' and linje_id=0", __FILE__ . " linje " . __LINE__));
					$qtxt = "insert into batch_salg(batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, pris, lev_nr,lager,variant_id)";
					$qtxt .= " values ";
					$qtxt .= "('$r[id]', '$vare_id', '$linje_id', '$levdate', '$id', '$tmp', '$pris', '$lev_nr','$lager','$variant_id')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
			if ($serienr) {
				$r2 = db_fetch_array(db_select("select max(id) as id from batch_salg where linje_id='$linje_id' and ordre_id='$id'", __FILE__ . " linje " . __LINE__));
				if ($r2['id']) db_modify("update serienr set batch_salg_id=$r2[id] where salgslinje_id='$linje_id' and batch_salg_id=0", __FILE__ . " linje " . __LINE__);
			}
		}
	}
	# SST-876: the line is marked and nothing is sent yet. levering() sends once when every
	# line has been posted, so an item on two lines is one send with the figure the document
	# ended with, and a set shared by several lines is sent once rather than once per line.
	# Item 13054 is a component in 33 sets: its line alone used to be 198 webshop calls.
	shopSyncMark($vare_id, $variant_id, $lager, 'stock'); # std_func.
	// 20261019 CL/LH MB-73 leveret has no default and opret_ordrelinje() never set it, so NULL+$antal stayed
	// NULL and fast invoicing (which never opens debitor/ordre.php's re-sync) left the delivered quantity unrecorded.
	// 20261027 CL/LH MB-73 (review): a NULL line starts from $deliveredBefore (read above), not from 0.
	$qtxt = "update ordrelinjer set leveret = coalesce(leveret,$deliveredBefore)+$antal,leveres=0 where id='$linje_id'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
} # endfunc linjeopdat

#############################################################################################

function bogfor_levering($id, $gruppe, $linje_id, $antal, $box1, $box2, $box3, $box4)
{

	# Denne funktion bruges ikke.....

	global $levdate;
	global $ref;
	$r = db_fetch_array(db_select("select * from ordrelinjer where id = '$linje_id'", __FILE__ . " linje " . __LINE__));
	$amount = $r['kostpris'] * $antal; # OBS antal maa ikke hentes fra ordrelinjer da alt ikke nodvendigvis leveres 
	$projekt = $r['projekt'] * 1;
	$ansat = $r['ansat'] * 1;
	$afd = 0;
	$beskrivelse = "Levering ordre id $id";

	$r = db_fetch_array(db_select("select beholdning from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
	$beholdning = $r['beholdning'];

	if ($beholdning < $antal)
		$antal = $beholdning; #lagerværdi flyttes til varekøb for den del af leveringen som ér på lager

	if ($amount > 0) {
		$konto1 = $box2;
		$konto2 = $box4;
	} else {
		$konto1 = $box2;
		$konto2 = $box4;
		$amount * -1;
	}
	$logdate = date("Y-m-d");
	$logtime = date("H:i");

	db_modify("insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id) values ('0','$levdate','$beskrivelse','$konto1','--','0','$amount','0','$afd','$logdate','$logtime','$projekt','$ansat','$id')", __FILE__ . " linje " . __LINE__);
	db_modify("insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id) values ('0','$levdate','$beskrivelse','$konto2','--','$amount','0','0','$afd','$logdate','$logtime','$projekt','$ansat','$id')", __FILE__ . " linje " . __LINE__);
} # endfunc bogfor_levering

function batch_salg_lev($id, $levdate, $fakturadate, $beholdning, $vare_id, $antal, $pris, $nettopris, $linje_id, $linje_nr, $posnr, $serienr, $lager, $variant_id)
{

	# Denne funktion bruges til ved levering af varer som er underlagt batchkontrol 
	# Kaldes fra funktionen linjeopdat... 

	global $sn_id;
	global $lev_nr;
	global $fp;

	$rest = $antal;
	$sn_start = 0;
	$kobsbelob = 0;
	$a = 0;
	$res_sum = 0;
	$res_linje_antal = 0;

	if (!db_fetch_array(db_select("select * from reservation where linje_id = $linje_id", __FILE__ . " linje " . __LINE__)))
		batch($linje_id);  #Hvis der ikke manuelt er reserveret varer tages automatisk fra den ldste indkbsordre
	$query = db_select("select * from reservation where linje_id = $linje_id", __FILE__ . " linje " . __LINE__); #Finder reserverede varer som er koebt hjem
	while (($row = db_fetch_array($query)) && ($res_sum < $antal)) {
		$x++;
		$batch_kob_id[$x] = $row['batch_kob_id'];
		$res_antal[$x] = $row['antal'];
		$res_sum = $res_sum + $row['antal'];
		$lager = $row['lager'];
		if ($res_sum >= $antal) {  #Indsat 091106 for
			$diff[$x] = $res_sum - $antal;
			$res_antal[$x] = $res_antal[$x] - $diff[$x];
			$res_sum = $antal;
		}
	}
	$res_linje_antal = $x;
	$rest = $rest - $res_sum;

	if ($rest > 0) {  #Hvis ikke alle varer er koebt hjem eller reserveret saaaa....
		if ($r = db_fetch_array(db_select("select * from reservation where batch_salg_id = $linje_id*-1 and antal = $rest", __FILE__ . " linje " . __LINE__))) { #Finder reserverede varer som er bestilt hos lev.
			#Hvis linjen eksisterer indsættes en linje i batch_salg 
			db_modify("insert into batch_salg(vare_id, linje_id, salgsdate, ordre_id, antal, lev_nr,variant_id) values ($vare_id, $linje_id, '$levdate', $id, $rest, '$lev_nr','$variant_id')", __FILE__ . " linje " . __LINE__);
			$q2 = db_select("select id from batch_salg where vare_id=$vare_id and linje_id=$linje_id and salgsdate='$levdate' and ordre_id=$id and antal=$rest and	lev_nr='$lev_nr' order by id desc", __FILE__ . " linje " . __LINE__);
			$r2 = db_fetch_array($q2);
			$batch_salg_lev_id = $r2['id']; #Reservationen opdateres med ID fra batch salg   
			db_modify("update reservation set batch_salg_id='$batch_salg_lev_id' where batch_salg_id=$linje_id*-1", __FILE__ . " linje " . __LINE__);
			lagerstatus($vare_id, $variant_id, $lager, $rest);
		} else {
			print "<BODY onLoad=\"javascript:alert('Reserveret antal stemmer ikke overens med antal til levering (pos nr: $posnr)')\">";
			$r2 = db_fetch_array(db_select("select art from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__)); #20131105
			if ($r2['art'] == 'PO')
				print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php?id=$id\">";
			else
				print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
			exit;
		}
	} else
		$rest = $antal;

	for ($x = 1; $x <= $res_linje_antal; $x++) {
		$query = db_select("select * from batch_kob where id=$batch_kob_id[$x]", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			$kob_antal = $row['antal'];
			$kob_rest = $row['rest'];
			$kob_ordre_id = $row['ordre_id'];
			$kob_pris = $row['pris'];
			$lager = $row['lager'];
			if (!$kob_pris) {
				$kob_pris = '0';
			}
			$kob_rest = $kob_rest - $res_antal[$x];
			db_modify("update batch_kob set rest=$kob_rest where id=$batch_kob_id[$x]", __FILE__ . " linje " . __LINE__);
			db_modify("insert into batch_salg(batch_kob_id, vare_id, linje_id, salgsdate, ordre_id, antal, lev_nr,variant_id) values ($batch_kob_id[$x], $vare_id, $linje_id, '$levdate', $id, $res_antal[$x], '$lev_nr','$variant_id')", __FILE__ . " linje " . __LINE__);
			$query2 = db_select("select id from batch_salg where batch_kob_id=$batch_kob_id[$x] and vare_id=$vare_id and linje_id=$linje_id and salgsdate='$levdate' and ordre_id=$id and antal=$res_antal[$x] and	lev_nr='$lev_nr' order by id desc", __FILE__ . " linje " . __LINE__);
			$row2 = db_fetch_array($query2);
			if ($serienr) {
				db_modify("update serienr set batch_salg_id=$row2[id] where salgslinje_id=$linje_id", __FILE__ . " linje " . __LINE__);
			}
			db_modify("update ordrelinjer set leveres='0' where id='$linje_id'", __FILE__ . " linje " . __LINE__);
			if ($diff[$x])
				db_modify("update reservation set antal='$diff[$x]' where linje_id='$linje_id' and vare_id='$vare_id' and batch_kob_id='$batch_kob_id[$x]'", __FILE__ . " linje " . __LINE__);
			else
				db_modify("delete from reservation where linje_id='$linje_id' and vare_id='$vare_id' and batch_kob_id='$batch_kob_id[$x]'", __FILE__ . " linje " . __LINE__);
			lagerstatus($vare_id, $variant_id, $lager, $rest);
			$rest = 0;
		} else {
			print "<BODY onLoad=\"javascript:alert('Hmm - Indkbsordre kan ikke findes - levering kan ikke foretages - Kontakt systemadministrator')\">";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
			exit;
		}
	}
} # endfunc batch_salg_lev
###############################################################
function lagerstatus($vare_id, $variant_id, $lager, $antal)
{
	global $ref;

	# Denne funktion bruges til regulering af lagerbeholdning i tilfælde hvor der er flere lagre 
	# Kaldes fra funktionen batch_salg_lev... 

	(int) $variant_id;
	if (!$lager) {
		if ($row = db_fetch_array(db_select("select afd from ansatte where navn = '$ref'", __FILE__ . " linje " . __LINE__))) {
			if ($row = db_fetch_array(db_select("select kodenr from grupper where box1='$row[afd]' and art='LG'", __FILE__ . " linje " . __LINE__))) {
				$lager = $row['kodenr'];
			}
		}
	}
	$lager = $lager * 1;

	$query = db_select("select * from lagerstatus where vare_id='$vare_id' and variant_id='$variant_id' and lager='$lager'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		$tmp = $row['beholdning'] - $antal;
		db_modify("update lagerstatus set beholdning=$tmp where id=$row[id]", __FILE__ . " linje " . __LINE__);
	} else { #20140821
		$tmp = $antal * -1;
		db_modify("insert into lagerstatus (vare_id, variant_id, lager, beholdning) values ('$vare_id','$variant_id','$lager','$tmp')", __FILE__ . " linje " . __LINE__);
	}
}
###############################################################
function krediter($id, $levdate, $beholdning, $vare_id, $antal, $pris, $linje_id, $serienr, $kred_linje_id, $lager, $variant_id)
{

	global $sn_id;
	global $lev_nr;
	global $fp;

	$rest = $antal;
	$sn_start = 0;
	$kobsbelob = 0;
	$a = 0;
	$res_sum = 0;
	$batch_kob_id = array();

	$row = db_fetch_array(db_select("select posnr, kred_linje_id from ordrelinjer where id='$linje_id'", __FILE__ . " linje " . __LINE__));
	$kred_linje_id = $row['kred_linje_id'];
	$posnr = $row['posnr'];

	$x = 0;
	$qtxt = "select * from batch_salg where linje_id=$kred_linje_id order by id desc";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$x++;
		$batch_kob_id[$x] = $r['batch_kob_id'];
		$batch_kob_antal[$x] = $r['antal'];
		if ($batch_kob_antal[$x] > $antal)
			$batch_kob_antal[$x] = $antal;
		if (!$batch_kob_id[$x]) {
			?>
			<script language="Javascript">
										<!--
										alert ("Der er observeret en uoverensstemmelse mellem mellem oprindelig ordre og denne (pos nr: <?php echo $posnr ?>) \nRapporter venligst til udviklingsteamet.mail: fejl @saldi.dk")
				//-->
			</script>
			<?php
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
			exit;
		}
	}
	if (count($batch_kob_id)) {
		db_modify("update batch_kob set rest = rest+$antal where id ='$batch_kob_id[1]'", __FILE__ . " linje " . __LINE__);
	}
	$tmp = $antal * -1;
	db_modify("insert into batch_salg(vare_id, linje_id, salgsdate, ordre_id, antal,variant_id) values ($vare_id, $linje_id, '$levdate', $id, $tmp,'$variant_id')", __FILE__ . " linje " . __LINE__);
	#	db_modify("insert into batch_kob(vare_id, linje_id, kobsdate, ordre_id, antal, rest) values ($vare_id, $linje_id, '$levdate', $id, $antal, $antal)",__FILE__ . " linje " . __LINE__);
	#	$r=db_fetch_array(db_select("select max(id) as id from batch_kob where linje_id=$linje_id",__FILE__ . " linje " . __LINE__));
	#	$q = db_select("select id from batch_kob where linje_id=$kred_linje_id",__FILE__ . " linje " . __LINE__);
	#	$batch_kob_id=$r['id'];
	lagerstatus($vare_id, $variant_id, $lager, -$antal);
	if ($serienr || $serienr == '0') {
		$q = db_select("select * from serienr where salgslinje_id=-$kred_linje_id", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$serienr = $r['serienr'];
			db_modify("insert into serienr (kobslinje_id, vare_id, batch_kob_id, serienr, batch_salg_id, salgslinje_id) values ('$linje_id','$vare_id', '0', '$r[serienr]','0','0')", __FILE__ . " linje " . __LINE__);
		}
	}
	#xit;
} # endfunc krediter

###############################################################
function krediter_pos($id)
{
	global $brugernavn;
	global $regnaar, $vis_saet; #20170622

	$id *= 1;
	if (!$id) { #20141105
		return (0);
		exit;
	}
	$r = db_fetch_array(db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
	$konto_id = $r['konto_id'] * 1;
	$firmanavn = db_escape_string($r['firmanavn']);
	$addr1 = db_escape_string($r['addr1']);
	$addr2 = db_escape_string($r['addr2']);
	$postnr = db_escape_string($r['postnr']);
	$bynavn = db_escape_string($r['bynavn']);
	$land = db_escape_string($r['land']);
	$kontakt = db_escape_string($r['kontakt']);
	$email = db_escape_string($r['email']);
	$mail_fakt = db_escape_string($r['mail_fakt']);
	$udskriv_til = db_escape_string($r['udskriv_til']);
	$kundeordnr = db_escape_string($r['kundeordnr']);
	$lev_navn = db_escape_string($r['lev_navn']);
	$lev_addr1 = db_escape_string($r['lev_addr1']);
	$lev_addr2 = db_escape_string($r['lev_addr2']);
	$lev_postnr = db_escape_string($r['lev_postnr']);
	$lev_bynavn = db_escape_string($r['lev_bynavn']);
	$lev_kontakt = db_escape_string($r['lev_kontakt']);
	$ean = db_escape_string($r['ean']);
	$institution = db_escape_string($r['institution']);
	$betalingsbet = db_escape_string($r['betalingsbet']);
	$betalingsdage = $r['betalingsdage'] * 1;
	$kontonr = db_escape_string($r['kontonr']);
	$cvrnr = db_escape_string($r['cvrnr']);
	$art = db_escape_string($r['art']);
	$valuta = db_escape_string($r['valuta']);
	$valutakurs = $r['valutakurs'] * 1;
	$sprog = db_escape_string($r['sprog']);
	$ordredate = db_escape_string($r['ordredate']);
	$levdate = db_escape_string($r['levdate']);
	$fakturadate = db_escape_string($r['fakturadate']);
	$notes = db_escape_string($r['notes']);
	$ordrenr = $r['ordrenr'] * 1;
	$sum = $r['sum'] * -1;
	$orderVatRate = $r['momssats'] * 1;
	$betalings_id = $r['betalings_id'];
	#	$ref=db_escape_string($r['ref']);
	$fakturanr = $r['fakturanr'] * 1;
	$kred_ord_id = $r['kred_ord_id'] * 1;
	$lev_adr = db_escape_string($r['lev_adr']);
	$orderCost = $r['kostpris'] * -1;
	$moms = $r['moms'] * -1;
	$hvem = db_escape_string($r['hvem']);
	$uxtid = db_escape_string($r['uxtid']);
	$pbs = db_escape_string($r['pbs']);
	$mail = db_escape_string($r['mail']);
	$mail_cc = db_escape_string($r['mail_cc']);
	$mail_bcc = db_escape_string($r['mail_bcc']);
	$mail_subj = db_escape_string($r['mail_subj']);
	$mail_text = db_escape_string($r['mail_text']);
	$felt_1 = db_escape_string($r['felt_1']);
	$felt_2 = db_escape_string($r['felt_2']);
	$felt_3 = db_escape_string($r['felt_3']);
	$felt_4 = db_escape_string($r['felt_4']);
	$felt_5 = db_escape_string($r['felt_5']);
	$vis_lev_addr = db_escape_string($r['vis_lev_addr']);
	$betalt = db_escape_string($r['betalt']);
	$projekt = db_escape_string($r['projekt']);
	$bordnr = $r['nr']; # 20141114
	$samlet_pris = $sum + $moms; #20180815

	if ($bordnr || $bordnr == '0') { # 20141114 
		$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		($r['box7']) ? $bord = explode(chr(9), $r['box7']) : $bord = NULL; #20140508

		if ($bord != NULL) { # 20141118
			$optaget = array();
			$x = 0;
			$q = db_select("select id,nr,hvem from ordrer where art = 'PO' and status < 3", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['hvem']) {
					$optaget[$x] = $r['nr'];
					$x++;
				}
			}
			if (in_array($bordnr, $optaget)) {
				for ($x = 0; $x < count($bord); $x++) {
					if (!in_array($x, $optaget)) {
						$ny_nr = $x;
						$x = count($bord);
					}
				}
			} else
				($ny_nr = $bordnr);
		} else
			$ny_nr = 0;
	} else
		$ny_nr = 0;
	if ($vis_saet) { # 20170622
		$r = db_fetch_array(db_select("select varenr from ordrelinjer where varenr='R' and ordre_id='$id'", __FILE__ . " linje " . __LINE__));
		$rvnr = $r['varenr'];
	}
	$ny_nr *= 1;
	$qtxt = "INSERT INTO ordrer ";
	$qtxt .= "(konto_id,firmanavn,addr1,addr2,postnr,bynavn,land,kontakt,email,mail_fakt,";
	$qtxt .= "udskriv_til,kundeordnr,lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,";
	$qtxt .= "lev_kontakt,ean,institution,betalingsbet,betalingsdage,kontonr,cvrnr";
	$qtxt .= ",art,valuta,valutakurs,sprog,ordredate,levdate,notes,ordrenr,sum,";
	$qtxt .= "momssats,status,ref,kred_ord_id,lev_adr,kostpris,moms,hvem,tidspkt,";
	$qtxt .= "pbs,mail,mail_cc,mail_bcc,mail_subj,mail_text,";
	$qtxt .= "felt_1,felt_2,felt_3,felt_4,felt_5,vis_lev_addr,betalt,projekt,nr, betalings_id)";
	$qtxt .= " VALUES ";
	$qtxt .= "('$konto_id','$firmanavn','$addr1','$addr2','$postnr','$bynavn','$land','$kontakt','$email','$mail_fakt',";
	$qtxt .= "'$udskriv_til','$kundeordnr','$lev_navn','$lev_addr1','$lev_addr2','$lev_postnr','$lev_bynavn',";
	$qtxt .= "'$lev_kontakt','$ean','$institution','$betalingsbet','$betalingsdage','$kontonr','$cvrnr',";
	$qtxt .= "'$art','$valuta','$valutakurs','$sprog','$ordredate','$levdate','$notes','$ordrenr','$sum',";
	$qtxt .= "'$orderVatRate','1','$brugernavn','$kred_ord_id','$lev_adr','$orderCost','$moms','$hvem','$tidspkt',";
	$qtxt .= "'$pbs','$mail','$mail_cc','$mail_bcc','$mail_subj','$mail_text','";
	$qtxt .= "$felt_1','$felt_2','$felt_3','$felt_4','$felt_5','$vis_lev_addr','$betalt','$projekt','$ny_nr', '$betalings_id')";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$mrabat = NULL; #20160815
	$r = db_fetch_array(db_select("select max(id) as id from ordrer where ref = '$brugernavn'", __FILE__ . " linje " . __LINE__));
	$ny_id = $r['id'];
	$x = 0;
	$qtxt = "select * from ordrelinjer where ordre_id='$id' and posnr >= '0' and vare_id != '0' order by posnr"; # 20220331
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	$projekt = array();
	while ($r = db_fetch_array($q)) {
		$y = $x - 1;
		if ($x && $r['varenr'] == $varenr[$y] && $r['beskrivelse'] == 'rabat') {
			$dontInsert = 1;
		} else {
			$posnr[$x] = $r['posnr'] * 1;
			$pris[$x] = $r['pris'] * 1;
			$rabat[$x] = $r['rabat'] * 1;
			$vare_id[$x] = $r['vare_id'] * 1;
			$antal[$x] = $r['antal'] * -1;
			$leveres[$x] = $r['leveres'] * 1;
			$leveret[$x] = 0; # 20261019 CL/LH MB-73 nothing is returned yet; the sold line's leveret, now recorded, would cancel the return
			$bogf_konto[$x] = $r['bogf_konto'] * 1;
			$kred_linje_id[$x] = $r['kred_linje_id'] * 1;
			$momsfri[$x] = db_escape_string($r['momsfri']);
			$kostpris[$x] = $r['kostpris'] * 1;
			$samlevare[$x] = db_escape_string($r['samlevare']);
			$rabatgruppe[$x] = $r['rabatgruppe'] * 1;
			$folgevare[$x] = $r['folgevare'] * 1;
			$m_rabat[$x] = $r['m_rabat'] * 1; #0; # 20161027
			$beskrivelse[$x] = db_escape_string($r['beskrivelse']);
			$bogfort_af[$x] = db_escape_string($r['bogfort_af']);
			$enhed[$x] = db_escape_string($r['enhed']);
			$lev_varenr[$x] = db_escape_string($r['lev_varenr']);
			$barcode[$x] = db_escape_string($r['barcode']);
			if ($vis_saet && strpos($lev_varenr[$x], '|')) { #20170622
				list($a, $b) = explode('|', $lev_varenr[$x]);
				if (is_numeric($a) && is_numeric($b)) {
					$a *= -1;
					$b *= -1;
					$lev_varenr[$x] = $a . '|' . $b;
					#			$samlet_pris=$b; #20180824
				}
			}
			$oprettet_af[$x] = db_escape_string($r['oprettet_af']);
			$serienr[$x] = db_escape_string($r['serienr']);
			$tidspkt[$x] = db_escape_string($r['tidspkt']);
			$varenr[$x] = db_escape_string($r['varenr']);
			$momssats[$x] = $r['momssats'] * 1;
			$projekt[$x] = db_escape_string($r['projekt']);
			$variant_id[$x] = $r['variant_id'] * 1;
			$kdo[$x] = db_escape_string($r['kdo']);
			$rabatart[$x] = db_escape_string($r['rabatart']);
			$lager[$x] = $r['lager'] * 1;
			$saet[$x] = $r['saet'] * 1;
			$fast_db[$x] = $r['fast_db'] * 1;
			$x++;
		}
	}
	for ($x = 0; $x < count($vare_id); $x++) {
		if (!$kostpris[$x])
			$kostpris[$x] = 0;

		$qtxt = "insert into ordrelinjer ";
		$qtxt .= "(posnr,pris,rabat,ordre_id,vare_id,antal,leveres,leveret,";
		$qtxt .= "bogf_konto,kred_linje_id,momsfri,kostpris,samlevare,rabatgruppe,";
		$qtxt .= "folgevare,m_rabat,beskrivelse,bogfort_af,enhed,lev_varenr,";
		$qtxt .= "oprettet_af,serienr,tidspkt,varenr,momssats,projekt,variant_id,";
		$qtxt .= "kdo,rabatart,saet,fast_db,lager,barcode)";
		$qtxt .= " values ";
		$qtxt .= "('$posnr[$x]','$pris[$x]','$rabat[$x]','$ny_id','$vare_id[$x]','$antal[$x]','$leveres[$x]','$leveret[$x]',";
		$qtxt .= "'$bogf_konto[$x]','$kred_linje_id[$x]','$momsfri[$x]','$kostpris[$x]','$samlevare[$x]','$rabatgruppe[$x]',";
		$qtxt .= "'$folgevare[$x]','$m_rabat[$x]','$beskrivelse[$x]','$bogfort_af[$x]','$enhed[$x]','$lev_varenr[$x]',";
		$qtxt .= "'$oprettet_af[$x]','$serienr[$x]','$tidspkt[$x]','$varenr[$x]','$momssats[$x]','$projekt[$x]','$variant_id[$x]',";
		$qtxt .= "'$kdo[$x]','$rabatart[$x]','$saet[$x]','$fast_db[$x]','$lager[$x]','$barcode[$x]')";

		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
	#xit;
	return ($ny_id . ";" . $samlet_pris); # 20170622 tilføjet '.";".$samlet_pris' 
} # endfunc krediter_pos

###############################################################
function batch($linje_id)
{
	$lager = $valgt = NULL;

	$leveres = 0;
	$query = db_select("select * from ordrelinjer where id = '$linje_id'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		$antal = $row['antal'] * 1;
		$leveres = $row['leveres'] * 1;
		$posnr = $row['posnr'];
		$vare_id = $row['vare_id'] * 1;
		$varenr = $row['varenr'];
		$serienr = $row['serienr'];
		$query = db_select("select status, art, konto_id, ref from ordrer where id = '$row[ordre_id]'", __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		$konto_id = $row['konto_id'];
		$status = $row['status'];
		$art = $row['art'];

		if ($row = db_fetch_array(db_select("select afd from ansatte where navn = '$row[ref]'", __FILE__ . " linje " . __LINE__))) {
			if ($row = db_fetch_array(db_select("select kodenr from grupper where box1='$row[afd]' and art='LG'", __FILE__ . " linje " . __LINE__))) {
				$lager = $row['kodenr'] * 1;
			}
		}
	} else
		return; #20190315

	$query = db_select("select * from batch_salg where linje_id = $linje_id", __FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query))
		$leveres = $antal - $row['antal'];

	if (($antal >= 0) && ($art != "DK")) {
		$x = 0;
		$rest = array();
		$lev_rest = $leveres;
		# FEFO: batches with the earliest due_date are drawn first. Batches without a due_date
		# sort last and then by kobsdate, so items without expiry dates keep the old FIFO order.
		if ($lager) {
			$query = db_select("select * from batch_kob where vare_id=$vare_id and rest > 0 and lager = $lager order by " . fefo_order_clause(), __FILE__ . " linje " . __LINE__);
		} else {
			$query = db_select("select * from batch_kob where vare_id=$vare_id and rest > 0 order by " . fefo_order_clause(), __FILE__ . " linje " . __LINE__);
		}
		while ($row = db_fetch_array($query)) {
			$x++;
			$batch_kob_id[$x] = $row['id'];
			$kobsdate[$x] = $row['kobsdate'];
			$rest[$x] = $row['rest'];
			$reserveret[$x] = 0;
			#			$pris[$x]=$row[pris];
			$q2 = db_select("select ordrenr from ordrer where id=$row[ordre_id]", __FILE__ . " linje " . __LINE__);
			$r2 = db_fetch_array($q2);
			$ordrenr[$x] = $r2['ordrenr'];
			$q2 = db_select("select * from reservation where batch_kob_id=$row[id]", __FILE__ . " linje " . __LINE__);
			while ($r2 = db_fetch_array($q2)) {
				if ($r2['linje_id'] != $linje_id) {
					$reserveret[$x] = $reserveret[$x] + $r2['antal'];
				} else {
					$valg[$x] = $r2['antal'];
					$valgt .= $r2['antal'];
				}
			}
			$k_ordreantal = $x;
			if (!$valgt) {
				if ($rest[$x] >= $lev_rest) {
					$valg[$x] = $lev_rest;
					$lev_rest = 0;
				} else {
					$valg[$x] = $rest[$x];
					$lev_rest = $lev_rest - $rest[$x];
				}
			}
		}
		$batch_antal = $x;
	}
	if ($lev_rest == 0) {
		db_modify("delete from reservation where linje_id=$linje_id", __FILE__ . " linje " . __LINE__);
		$temp = $linje_id * -1;
		db_modify("delete from reservation where batch_salg_id=$temp", __FILE__ . " linje " . __LINE__);
		for ($x = 1; $x <= $batch_antal; $x++) {
			$lager = $lager * 1;
			if (($valg[$x] > 0) && (!$res_linje_id[$x])) {
				db_modify("insert into reservation (linje_id, vare_id, batch_kob_id, antal, lager) values ($linje_id, $vare_id, $batch_kob_id[$x], $valg[$x], $lager)", __FILE__ . " linje " . __LINE__);
			} elseif (($valg[$x] > 0) && ($res_linje_id[$x])) {
				db_modify("insert into reservation (linje_id, vare_id, batch_salg_id, antal, lager) values ($res_linje_id[$x], $vare_id, $temp, $valg[$x], $lager)", __FILE__ . " linje " . __LINE__);
			}
		}
	}
} # endfinc batch
###############################################################
function samlevare($id, $art, $linje_id, $v_id, $leveres)
{
	# Denne funktion bruges (vist) ikke!
	if ($art == 'DO' || $art == 'PO') {
		include("../includes/fuld_stykliste.php");
		list($vare_id, $stk_antal, $antal) = fuld_stykliste($v_id, '', 'basisvarer');
		for ($x = 1; $x <= $antal; $x++) {
			if ($r = db_fetch_array(db_select("select * from varer where id='$vare_id[$x]'", __FILE__ . " linje " . __LINE__))) {
				$stk_antal[$x] = $stk_antal[$x] * $leveres;
				db_modify("insert into ordrelinjer (ordre_id, varenr, vare_id, beskrivelse, antal, leveres, pris, samlevare, posnr) values ('$id', '$r[varenr]', '$vare_id[$x]', '$r[beskrivelse]', '$stk_antal[$x]', '$stk_antal[$x]', '0', '$linje_id', '100' )", __FILE__ . " linje " . __LINE__);
			}
		}
	} else {
		$r = db_fetch_array(db_select("select antal,posnr,kred_linje_id from ordrelinjer where id='$linje_id'", __FILE__ . " linje " . __LINE__));
		$antal = $r['antal'] * 1;
		$posnr = $r['posnr'] * 1;
		$kred_linje_id = $r['kred_linje_id'] * 1;
		if ($antal && $r = db_fetch_array(db_select("select id,antal from ordrelinjer where id='$kred_linje_id'", __FILE__ . " linje " . __LINE__))) {
			$org_antal = $r['antal'];
			$q = db_select("select * from ordrelinjer where samlevare='$r[id]'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$ny_antal = afrund($r['antal'] * $org_antal / $antal, 2);
				#					values 
#				('$id', '$r[varenr]', '$r[vare_id]', '$r[beskrivelse]', '$ny_antal', '$ny_antal', 0, $linje_id, '$r[posnr]' )<br>";
				db_modify("insert into ordrelinjer (ordre_id, varenr, vare_id, beskrivelse, antal, leveres, pris, samlevare, posnr) 
					values 
				('$id', '$r[varenr]', '$r[vare_id]', '$r[beskrivelse]', '$ny_antal', '$ny_antal', 0, $linje_id, '$r[posnr]' )", __FILE__ . " linje " . __LINE__);
			}
		}
	}
	#exit;
} # endfunc samlevare
###############################################################
function bogfor($id, $webservice=false, $genfakt=false, $callerOwnsTransaction=false)
{
	/* print "<!--function bogfor start-->"; */

	global $baseCurrency, $bruger_id, $brugernavn;
	global $db, $db_skriv_id;
	global $fakturadate;
	global $mail_fakt, $momssats;
	global $pbs;
	global $regnaar, $retur;
	global $sprog_id;
	global $valutakurs;
	global $db_modify_fejl; #20260729 SZ (SD-595)

	$fejl = 0;

	#	$fp=fopen("../temp/ordrefunc.log","a");
#	$linje="select * from ordrer where id = $id";
#	fwrite($fp,$linje."\n");
	$qtxt = "select * from ordrer where id = $id";
	$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	$konto_id = $row['konto_id'];
	$ordredate = $row['ordredate'];
	$levdate = $row['levdate'];
	$fakturadate = $row['fakturadate'];
	if ($fakturadate && function_exists('check_periode_luk') && ($err = check_periode_luk($fakturadate))) {
		return $err;
	}

	if (!$callerOwnsTransaction) transaktion('begin');

	$nextfakt = $row['nextfakt'];
	$art = $row['art'];
	$kred_ord_id = $row['kred_ord_id'];
	$valuta = $row['valuta'];
	$art = $row['art'];
	$afd = $row['afd'];
	$fakturanr = $row['fakturanr'];
	$procenttillag = $row['procenttillag'] * 1;
	$momssats = $row['momssats'];
	$projekt = $row['projekt'];
	if ($art == 'PO') {
		$sum = $row['sum'];
		$moms = afrund($row['moms'], 2);
		$betaling = $row['felt_1'];
		$betalt = $row['felt_2'];
		$betaling2 = $row['felt_3'];
		$betalt2 = $row['felt_4'];
		$kasse = $row['felt_5'];
		$betalingsbet = $row['betalingsbet'];
		if ($betalingsbet == 'Kontant')
			$konto_id = '0';
		$ref = $row['ref'];
		$qtxt = "select box2 from grupper where art='OreDif'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$centDiffAcc = (int) $r['box2'];
		$centDiffVat = 0;
		if ($centDiffAcc) {
			$qtxt = "select id, moms from kontoplan where kontonr='$centDiffAcc'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				if ($r['moms']) {
					$a = substr($r['moms'], 0, 1) . 'M';
					$b = (int) substr($r['moms'], 1);
					$qtxt = "select box2 from grupper where art = '$a' and kodenr = '$b'";
					if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
						$centDiffVat = (float) $r['box2'];
					else
						$centDiffVat = 0;
				}
			}
		}
	} else {
		$ref = NULL;
		if (is_numeric($row['felt_2']) && is_numeric($row['felt_4']) && is_numeric($row['felt_5'])) { #20191001
			$qtxt = "insert into pos_betalinger(ordre_id,betalingstype,amount,valuta,valutakurs) values ('$id','$row[felt_1]','$row[felt_2]','$baseCurrency','100')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			if ((float) $row['felt_4'] != 0) {
				$qtxt = "insert into pos_betalinger(ordre_id,betalingstype,amount,valuta,valutakurs) values ('$id','$row[felt_3]','$row[felt_4]','$baseCurrency','100')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
		$kasse = is_numeric($row['felt_5']) ? (int)$row['felt_5'] : NULL;
	}
	if ($ref && $r = db_fetch_array(db_select("select ansat_id from brugere where brugernavn='$ref'", __FILE__ . " linje " . __LINE__))) {
		if ($r['ansat_id'] && $r = db_fetch_array(db_select("select navn from ansatte where id='$r[ansat_id]'", __FILE__ . " linje " . __LINE__))) {
			db_modify("update ordrer set ref='$r[navn]' where id = '$id'", __FILE__ . " linje " . __LINE__);
		}
	}

	if ($row['status'] > '2') {
		if (!$callerOwnsTransaction) transaktion('rollback');
		return ("invoice allready created for order id $id");
	}
	/*
		   if ($momssats) {
			   $qtxt = "select * from ordrelinjer where ordre_id='$id'and vare_id > 0";
			   $q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			   while ($r = db_fetch_array($q)) {
				   if (!$r['momsfri'] && !$r['momssats']) {
					   echo __line__." ".$r['id']."<br>";
					   $qtxt = "select gruppe,momsfri from varer where id = '$r[vare_id]'";
					   $r2=db_fetch_array(db_select("$qtxt",__FILE__ . " linje " . __LINE__));
					   if (!$r2['momsfri']) {
						   $qtxt = "update ordrelinjer set momssats = '$momssats', momsfri = '' where id = '$r[id]'";
						   db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					   }
				   }
			   }
		   }
	   */
	if ($procenttillag) {
		$sum = 0;
		$q = db_select("select * from ordrelinjer where ordre_id='$id' order by posnr", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['vare_id']) {
				$linjesum = $r['antal'] * $r['pris'];
				if ($r['rabat'])
					$linjesum -= $linjesum * $r['rabat'] / 100;
				$linjesum -= $linjesum * (100 - $r['procent']) / 100;
				$sum += $linjesum;
			}
			$posnr = $r['posnr'];
		}
		$posnr++;
		$tillag = $sum / 100 * $procenttillag;
		$qtxt = "select box13 from grupper where art = 'DIV' and kodenr = '3'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		list($tmp, $procentvare) = explode(chr(9), $r['box13']);
		if ($procentvare) {
			$qtxt = "select * from varer where varenr = '$procentvare'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($r['id']) {
				$tmp = str_replace('$procenttillæg;', $procenttillag, $r['beskrivelse']);
				opret_ordrelinje($id, $r['id'], $r['varenr'], 1, $tmp, $tillag, 0, 100, $art, '', $posnr, '', '', 'on', 'percent', '','','','', $lager,__line__); #20260427
				db_modify("update ordrelinjer set leveres='1' where id='$r[linje_id]'", __FILE__ . " linje " . __LINE__);
				levering($id, '', '', '');
				$sum += $tillag;

				db_modify("update ordrer set sum=sum+$tillag, moms=moms+$tillag/100*$momssats where id = '$id'", __FILE__ . " linje " . __LINE__);
				#xit;	
			} else {
				if (!$callerOwnsTransaction) transaktion('rollback');
				return ('Manglende vare til procenttillæg');
			}
		} else {
			if (!$callerOwnsTransaction) transaktion('rollback');
			return ('Manglende vare til procenttillæg -- ' . $procentvare);
		}
	}
	#	$x=0;
#	$saet=array();
	$z = 0;
	$a = 0;
	$diff = 0;
	$saetsum = 0;
	$saetmoms = 0;
	($art == 'DO') ? $dan_kn = 1 : $dan_kn = 0;
	$qtxt = "select * from ordrelinjer where ordre_id='$id' and antal!='0' order by saet";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__); #20160928 indsat "and antal!='0'" 
	while ($r = db_fetch_array($q)) {
		$z++;
		if ($r['antal'] < 0)
			$a += $r['antal'];
		if ($r['vare_id'] && $r['antal'] >= 0)
			$dan_kn = 0;
		if ($r['saet']) {
			$tmp = $r['pris'] * $r['antal'] - ($r['pris'] * $r['antal'] * $r['rabat'] / 100);
			$saetsum += $tmp;
			if (!$r['momsfri'] && $momssats)
				$saetmoms += $tmp * $momssats / 100;
		}
		if ($dan_kn && !$a)
			$dan_kn = 0;
		if ($r['barcode'] && $r['antal']) {
			$tmp = round($r['antal'], 0);
			$qtxt = "update mylabel set sold = sold+$tmp where barcode = '" . trim($r['barcode']) . "'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}
	#xit;	
	if ($dan_kn && !$z)
		$dan_kn = 0; #20160928
	if ($saetsum) {
		$r = db_fetch_array(db_select("select box2 from grupper where art='OreDif'", __FILE__ . " linje " . __LINE__));
		$centDiffAcc = $r['box2'];
		$tmp = afrund($saetsum + $saetmoms, 2);
		$diff = $tmp - pos_afrund($tmp, $centDiffAcc, $valutakurs);
	}

	$query = db_select("select box1, box2, box3, box4 from grupper where art='RA' and kodenr='$regnaar'", __FILE__ . " linje " . __LINE__);

	if ($row = db_fetch_array($query)) {
		$year = $row['box2'] * 1;
		$month = $row['box1'] * 1; #20130411-2 
		if ($month < 10)
			$month = "0" . $month; #20130411-2
		$aarstart = str_replace(" ", "", $year . $month);
		$year = $row['box4'] * 1;
		$month = $row['box3'] * 1;
		if ($month < 10)
			$month = "0" . $month;
		$aarslut = str_replace(" ", "", $year . $month);
	}
	$query = db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);

	if (!$fakturadate) {
		if (!$callerOwnsTransaction) transaktion('rollback');
		if ($webservice) {
			return ("missing invoicedate for order $id");
		} else {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/fakturadato.php?id=$id&pbs=$pbs&mail_fakt=$mail_fakt&returside=bogfor.php\">";
			exit;
		}
	}
	/* echo __line__."$baseCurrency<br>"; */

	if ($valuta && $valuta != $baseCurrency) {
		$qtxt = "select valuta.kurs as kurs, grupper.box3 as difkto from ";
		$qtxt .= "valuta, grupper where grupper.art='VK' and grupper.box1='$valuta' and ";
		$qtxt .= "valuta.gruppe=grupper.kodenr and valuta.valdate <= '$fakturadate' ";
		$qtxt .= "order by valuta.valdate desc";
		/* echo __line__."$qtxt<br>";
			  echo count($xx); */
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$valutakurs = (float) $r['kurs'];
			$currDiff = (int) $r['difkto'];
			$qtxt = "select id, moms from kontoplan where kontonr='$currDiff' and regnskabsaar='$regnaar'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			} else {
				if (!$callerOwnsTransaction) transaktion('rollback');
				if ($webservice)
					return ("Kontonr $currDiff (kursdiff) eksisterer ikke");
				else {
					return ("Kontonr $currDiff (kursdiff) eksisterer ikke");
				}
			}
			/* echo count($xx); */
			#	exit;
		} else {
			if (!$callerOwnsTransaction) transaktion('rollback');
			$tmp = dkdato($fakturadate);
			return ("Der er ikke nogen valutakurs for $valuta den $tmp (fakturadatoen).");
		}
	} else {
		$valuta = $baseCurrency;
		$valutakurs = 100;
	}

	if (!$levdate) {
		if (!$callerOwnsTransaction) transaktion('rollback');
		if ($webservice)
			return ("Missing deliverydate");
		else
			return ("Leveringsdato SKAL udfyldes");
	}
	if (delivery_date_before_order_date($dan_kn ? 'DK' : $art, $levdate, $ordredate)) {
		if (!$callerOwnsTransaction) transaktion('rollback');
		if ($webservice)
			return ("Deliverydate prior to orderdate");
		else
			return ("Leveringsdato er f&oslash;r ordredato");
	}

	#	if ($fakturadate<$levdate)	{
#		if ($webservice) return ("Invoicedate prior to orderdate");
#		else return ("Fakturadato er f&oslash;r leveringsdato");
#	}

	if (($nextfakt) && ($nextfakt <= $fakturadate)) {
		if (!$callerOwnsTransaction) transaktion('rollback');
		if ($webservice)
			return ("Next_invoicedate prior to invoicedate");
		else
			return ("Genfaktureringsdato skal v&aelig;re efter fakturadato");
	}
	list($year, $month, $day) = explode('-', $fakturadate);
	$year = trim($year);
	$ym = $year . $month;

	if ($art != 'PO' && !$webservice && ($ym < $aarstart || $ym > $aarslut)) {
		if (!$callerOwnsTransaction) transaktion('rollback');
		print "<BODY onLoad=\"javascript:alert('Fakturadato udenfor regnskabs&aring;r')\">";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
		exit;
	}
	if ($valuta && $baseCurrency && $valuta != $baseCurrency) {
		if ($r = db_fetch_array(db_select("select valuta.kurs from valuta, grupper where grupper.art='VK' and grupper.box1='$valuta' and valuta.gruppe=" . nr_cast("grupper.kodenr") . " and valuta.valdate <= '$ordredate' order by valuta.valdate desc", __FILE__ . " linje " . __LINE__))) {
			$valutakurs = $r['kurs'];
		} else {
			if (!$callerOwnsTransaction) transaktion('rollback');
			$tmp = dkdato($ordredate);
			return ("Der er ikke nogen valutakurs for $valuta den $ordredate (ordredatoen)");
		}
	}
	$qtxt = "select * from ordrelinjer where pris != '0' and m_rabat != '0' and rabat = '0' and ordre_id='$id'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$rabatkontonr = $r['bogf_konto'];
		$rabatvareid = $r['id'];
		$rabatvarenr = $r['varenr'];
		if ($r = db_fetch_array(db_select("select box2 from grupper where art = 'DIV' and kodenr='3'", __FILE__ . " linje " . __LINE__))) {
			if ($rabatvareid = (int) $r['box2']) {
				$r = db_fetch_array(db_select("select varenr from varer where id = '$rabatvareid'", __FILE__ . " linje " . __LINE__));
				$rabatvarenr = $r['varenr'];
			} # else $fejl="Manglende varenummer for rabat (Indstillinger -> Diverse -> Ordrerelaterede valg)";
		} # else $fejl="Manglende varenummer for rabat (Indstillinger -> Diverse -> Ordrerelaterede valg)";
	}
	if (!$fejl) {
		if ($art != "PO") {
			// Preserve an invoice number already assigned to the order. This is
			// required when an existing invoice is posted again after an
			// interrupted posting.
			if (!$fakturanr) {
				// get_next_invoice_number also sets fakturanr on the order atomically.
				$fakturanr = get_next_invoice_number($art, $id);
			}
			$ny_id = array();
			$x = 0;
			$q = db_select("select * from ordrelinjer where pris != '0' and m_rabat != '0' and rabat = '0' and ordre_id='$id'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$x++;
				$linje_id[$x] = $r['id'] * 1;
				$linje_m_rabat[$x] = $r['m_rabat'];
				$linje_pris[$x] = $r['pris'];
				$linje_rabatart[$x] = $r['rabatart'];
				$linje_varenr[$x] = $r['varenr'];
				$linje_posnr[$x] = $r['posnr'];
			}
			$linjeantal = $x;
			for ($x = 1; $x <= $linjeantal; $x++) {
				$ny_id[$x] = copy_row("ordrelinjer", $linje_id[$x]);
				$pris = $linje_m_rabat[$x];
				$pris *= -1;
				$rabatpct = afrund($linje_m_rabat[$x] * 100 / $linje_pris[$x], 2);
				($linje_rabatart[$x] == 'amount') ? $beskrivelse = findtekst(466, $sprog_id) : $beskrivelse = findtekst(467, $sprog_id);
				$beskrivelse = str_replace('$rabatpct', $rabatpct, $beskrivelse);
				db_modify("update ordrelinjer set posnr=posnr+0.1,varenr='$rabatvarenr',vare_id='$rabatvareid',pris='$pris',kostpris='0',m_rabat='0',beskrivelse='$beskrivelse',bogf_konto='$rabatkontonr',kdo='on' where id=$ny_id[$x]", __FILE__ . " linje " . __LINE__);
				$r = db_fetch_array(db_select("select * from ordrelinjer where id='$ny_id[$x]'", __FILE__ . " linje " . __LINE__));
			}
		} else { # Så er det en POS ordre
			$diff = 0;
			if ($valuta != $baseCurrency && $betaling == 'Kontant' && !$betaling2) {
				$tmp1 = afrund($sum + $moms, 2);
				$tmp2 = pos_afrund($sum + $moms, $currDiff, $valutakurs);
				if ($afrunding = $tmp2 - $tmp1) {
					if ($moms) {
						$afrundingsmoms = afrund($afrunding * ($moms * 100 / $sum) / 100, 2);
						$afrunding = afrund($afrunding - $afrundingsmoms, 2);
						$sum += $afrunding;
						$moms += $afrundingsmoms;
					}
					$diff = $afrunding;

				}
			}
			#xit;				
			$tmp = afrund($sum + $moms, 2) + $retur;
			if (afrund($sum + $moms, 2) + $retur != $betalt) { #20140613
				$returdiff = afrund($sum + $moms, 2) + $retur - $betalt;
				if (afrund($returdiff, 2) == 0.01)
					$moms = $moms - 0.01;
				elseif (afrund($returdiff, 2) == -0.01)
					$moms = $moms + 0.01;
				db_modify("update ordrer set sum = '$sum',moms='$moms' where id = '$id'", __FILE__ . " linje " . __LINE__);
			}
			$a = afrund($sum + $moms, 2); #20131111 + næste 3 linjer rettet grundet php fejl??
			$b = afrund($betalt + $betalt2, 2);
			if ($konto_id == 0 && $a != $b) {
				$tmp2 = round($retur, 2);
				$tmp1 = pos_afrund($retur, $centDiffAcc, $valutakurs);
				if ($afrunding = afrund($tmp2 - $tmp1, 2)) {
					if ($moms) {
						$afrundingsmoms = afrund($afrunding * ($moms * 100 / $sum) / 100, 2);
						$afrunding = afrund($afrunding - $afrundingsmoms, 2);
						$sum += $afrunding;
						$moms += $afrundingsmoms;
					}
					$diff += $afrunding;
				}
			}
			$diff = afrund($diff, 2); #20140613
			if ($centDiffAcc && $diff) {
				if ($centDiffVat)
					$diffVat = $diff * $centDiffVat / 100;
				else
					$diffVat = 0;
				$nettodiff = $diff - $diffVat;
			}
			if ($nettodiff) {
				$qtxt = "insert into ordrelinjer ";
				$qtxt .= "(posnr,antal,pris,rabat,procent,ordre_id,bogf_konto,momssats,beskrivelse,projekt) ";
				$qtxt .= "values ('0','1', '$nettodiff', 0,100, '$id', '$centDiffAcc', '$centDiffVat','Afrunding','0')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$qtxt = "update ordrer set sum = '$sum',moms='$moms' where id = '$id'";
				db_modify("update ordrer set sum = '$sum',moms='$moms' where id = '$id'", __FILE__ . " linje " . __LINE__);
			}
		}
		batch_kob($id, $art);
		batch_salg($id);
		$tidspkt = date("H:i");
		$betaling_id = "";
		if(isset($_SESSION["payment_id"]) && $_SESSION["payment_id"] != '') {
			$betaling_id = $_SESSION["payment_id"];
		} else {
			$query = db_select("SELECT betalings_id FROM ordrer WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
			if ($r = db_fetch_array($query)) {
				$betaling_id = $r['betalings_id'];
			} else {
				$betaling_id = '';
			}
		}
		$qtxt = "update ordrer set status='3', fakturanr='$fakturanr', tidspkt='$tidspkt', valutakurs='$valutakurs', betalings_id='$betaling_id' where id='$id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		unset($_SESSION['payment_id']);
		if ($afd)
			db_modify("update ordrer set felt_5='$afd' where id='$id' and felt_5 =''", __FILE__ . " linje " . __LINE__);

		$r = db_fetch_array(db_select("select box5 from grupper where art='DIV' and kodenr='3'", __FILE__ . " linje " . __LINE__));

		if (strstr($r['box5'], ';'))
			list($straksbogfor, $tmp) = explode(';', $r['box5']); # 20170404 
		else
			$straksbogfor = $r['box5'];
		if ($art == 'PO') {
			$qtxt = "select var_value from settings where var_name='voucherItems'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$voucherItems = explode(chr(9), $r['var_value']);
			} else
				$voucherItems = array();
			if (count($voucherItems)) {
				$qtxt = "select id,vare_id from ordrelinjer where ordre_id='$id'";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					if ($r['vare_id'] && in_array($r['vare_id'], $voucherItems)) {
						include("../debitor/pos_ordre_includes/voucherFunc/createVoucher.php");
						createVoucher($r['id']);
					}
				}
			}
		}
		if (!$straksbogfor && $kasse) {
			$k = $kasse - 1;
			$qtxt = "select var_value from settings where var_name='postEachSale'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$postEachSale = explode(chr(9), $r['var_value']);
			$straksbogfor = $postEachSale[$k];
		}
		$svar = momsupdat($id);
		if ($art == 'PO' && !$konto_id) {
			$r = db_fetch_array(db_select("select box9 from grupper where art='POS' and kodenr='1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
			$straksbogfor = $r['box9'];
		}
		$qtxt = "update adresser set invoiced='$fakturadate' where id=$konto_id";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		if ($dan_kn)
			db_modify("update ordrer set art = 'DK' where id = '$id'", __FILE__ . " linje " . __LINE__);
		if ($straksbogfor)
			$svar = bogfor_nu($id, $webservice);
		if ($svar != "OK") {
			if (!$callerOwnsTransaction) transaktion('rollback');
			return ($svar);
			exit;
		} else {
			if (!$callerOwnsTransaction) transaktion('commit');
		}
	} elseif (!$svar) {
		if (!$callerOwnsTransaction) transaktion('rollback');
		$svar = $fejl;
	}
	if ($db_modify_fejl && $svar == "OK") $svar = "Database write failed while posting order $id"; #20260729 SZ (SD-595) - unconditional, covers the committed success path too
	if (!$callerOwnsTransaction && $svar === 'OK' && !$db_modify_fejl) {
		shopSyncDrainQueue();
	}
	/* echo "<!--function bogfor slut-->"; */
	return ($svar);
} #endfunc bogfor
#############################################################################################################################
function momsupdat($id)
{
	# Denne funktion løber ordren igennem og tjekker om alle ordrelinjer er momsbelagte og om alle ordrelinjer har samme momssats som ordren.
	# Hvis begge betingelser er opfyldt beregnes momsen ud fra det totale beløb og hvis ikke beregnes momsen for hver ordrelinje og summeres til sidst.
	global $db, $db_skriv_id;
	global $brugernavn, $regnaar;
	global $db_modify_fejl; #20260729 SZ (SD-595)
	$sum = 0;
	$moms = 0;
	$antal_diff_moms = 0; #indfort 20110323 grundet momsafvigelse paa 3 ore i faktura 30283 regnskab 329

	$r = db_fetch_array(db_select("select art,momssats,sum,moms from ordrer where id = $id", __FILE__ . " linje " . __LINE__));
	$art = $r['art'];
	$momssats = $r['momssats'] * 1;
	$ordresum = $r['sum'];
	$ordremoms = $r['moms'];

	$q = db_select("select * from ordrelinjer where ordre_id = '$id' and posnr >= 0", __FILE__ . " linje " . __LINE__); #20200813
	while ($r = db_fetch_array($q)) {
		if ($r['rabatart'] == 'amount')
			$linjesum = ($r['pris'] - $r['rabat']) * $r['antal'];
		else
			$linjesum = ($r['pris'] - ($r['pris'] / 100 * $r['rabat'])) * $r['antal'];
		if ($r['procent'] || $r['procent'] == '0')
			$linjesum *= $r['procent'] / 100;

		$sum += afrund($linjesum, 3);#20150227
		# Skip hlavovaren (sæt correction line) from moms calculation - its diff is already
		# in $sum but moms for the sæt is covered by sub-items. Prevent global recalculation
		# so the corrected moms from the order display is preserved.
		if ($r['samlevare'] == 'on' && $r['saet']) {
			$antal_diff_moms++;
			continue;
		}
		if (($r['vare_id'] || $r['bogf_konto'] > 0) && $r['momsfri'] != 'on' && !$r['omvbet']) {
			if ($r['momssats'] > 0 && $r['momssats'] < $momssats)
				$varemomssats = $r['momssats'];
			elseif (!$r['vare_id']) # fritekstlinje med egen konto: momssatsen er valgt bevidst og maa ikke overskrives
				$varemomssats = $r['momssats'] * 1;
			else {
				if ($r['momssats'] != $momssats)
					db_modify("update ordrelinjer set momssats=$momssats where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
				$varemomssats = $momssats;
			}
			if ($varemomssats != $momssats)
				$antal_diff_moms++;
			if ($r['rabatart'] == 'amount')
				$linjemoms = ($r['pris'] - $r['rabat']) * $r['antal'] / 100 * $varemomssats;
			else
				$linjemoms = ($r['pris'] - ($r['pris'] / 100 * $r['rabat'])) * $r['antal'] / 100 * $varemomssats;
			if ($r['procent'] || $r['procent'] == '0')
				$linjemoms *= $r['procent'] / 100;
			$moms += afrund($linjemoms, 2);
		} else if ($r['vare_id'] || $r['bogf_konto'] > 0)
			$antal_diff_moms++;
	}
	if (!$antal_diff_moms && $art != 'PO') {
		$moms = afrund($sum / 100 * $momssats, 2);
		$sum = afrund($sum, 2); # 20171003
		$sum *= 1;
		$moms *= 1;
		db_modify("update ordrer set sum=$sum, moms=$moms where id = '$id'", __FILE__ . " linje " . __LINE__);
	}
	if ($db_modify_fejl) return ("Database write failed while updating moms for order $id"); #20260729 SZ (SD-595)
	return ("OK");
}
###########################################################
function batch_salg($id)
{
	global $fakturadate;
	global $valutakurs, $version;
	global $momsfri, $momssats;
	global $regnaar;

	$r = db_fetch_array(db_select("select art,cvrnr from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	$cvrnr = $r['cvrnr'];
	$art = $r['art'];
	$r_bc = db_fetch_array(db_select("select var_value from settings where var_name='baseCountry' limit 1", __FILE__ . " linje " . __LINE__));
	$baseCountry = $r_bc['var_value'] ?: 'dk';

	$r = db_fetch_array(db_select("select box6 from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__));
	$fifo = $r['box6'];

	$x = 0;
	$batch_id = array();


	$q = db_select("select * from batch_salg where ordre_id = '$id' order by id", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$qtxt = "select posnr from ordrelinjer where id = '$r[linje_id]'";
		if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			db_modify("delete from batch_salg where id='$r[id]'", __FILE__ . " linje " . __LINE__);
		}
	}
	$q = db_select("select * from batch_salg where ordre_id = '$id' order by id", __FILE__ . " linje " . __LINE__);
	$batch_id = $posnr = array();
	while ($r = db_fetch_array($q)) {
		# Indsat 20101129 - Der bliver undertiden oprettet batch_salg linjer uden tilhorende ordrelinje hvilket giver fejl. Aarsag skal findes.
		$qtxt = "select posnr from ordrelinjer where id = '$r[linje_id]'";
		if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$batch_id[$x] = $r['id'];
			$posnr[$x] = $r2['posnr'];
			$x++;
		} else {
			db_modify("delete from batch_salg where id='$r[id]'", __FILE__ . " linje " . __LINE__);
		}
	}
	array_multisort($posnr, $batch_id); # -> 20190729
	for ($x = 0; $x < count($batch_id); $x++) {
		$r = db_fetch_array(db_select("select * from batch_salg where id = '$batch_id[$x]'", __FILE__ . " linje " . __LINE__));
		$vare_id[$x] = $r['vare_id'];
		$antal[$x] = $r['antal'];
		$batch_kob_id[$x] = $r['batch_kob_id'];
		$batch_linje_id[$x] = $r['linje_id'];
		$qtxt = "select serienr from serienr where batch_salg_id = '$batch_id[$x]'";
		($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $serienr[$x] = $r['serienr'] : $serienr[$x] = '';
	} # <- 20190729
	$mrabatpris = NULL; #20160824
	$mrabatvare = NULL; #20160824
	for ($x = 0; $x < count($batch_id); $x++) {
		$kostpris = 0;
		$qtxt = "select bogf_konto,kostpris,fast_db,id,m_rabat,procent,projekt,pris,rabat,saet,samlevare ";
		$qtxt .= "from ordrelinjer where id = '$batch_linje_id[$x]'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($q);
		$ordre_linje_id = $row['id'];
		$pris = $row['pris'] - ($row['pris'] * $row['rabat'] / 100);
		if ($row['procent'] || $row['procent'] == '0')
			$pris *= $row['procent'] / 100; #20150817
		$linjekostpris = $row['kostpris'] * 1;
		$projekt = $row['projekt'];
		$bogf_konto = $row['bogf_konto'];
		$fast_db = $row['fast_db'];
		$samlevare = $row['samlevare'];
		$saet = $row['saet'];
		$m_rabat = $row['m_rabat'] * 1; #20160905
		if ($valutakurs) {
			$pris = afrund($pris * $valutakurs / 100, 3);
			$linjekostpris = afrund($linjekostpris * $valutakurs / 100, 3);
		}
		if ($m_rabat && !$mrabatpris) { #20160824
			$mrabatpris = $pris - $m_rabat;
			$mrabatvare = $vare_id[$x];
			db_modify("update batch_salg set pris=$mrabatpris, fakturadate='$fakturadate' where id='$batch_id[$x]'", __FILE__ . " linje " . __LINE__);
		} elseif ($mrabatpris && $mrabatvare == $vare_id[$x]) {
			db_modify("update batch_salg set antal=0, fakturadate='$fakturadate' where id='$batch_id[$x]'", __FILE__ . " linje " . __LINE__);
			$mrabatpris = NULL;
			$mrabatvare = NULL;
		} else
			db_modify("update batch_salg set pris=$pris, fakturadate='$fakturadate' where id='$batch_id[$x]'", __FILE__ . " linje " . __LINE__);
		if ($batch_kob_id[$x]) {
			$query = db_select("select pris, ordre_id from batch_kob where id = '$batch_kob_id[$x]'", __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				$kostpris = $row['pris'];
				if ($row['ordre_id']) {
					$query = db_select("select status from ordrer where id = '$row[ordre_id]'", __FILE__ . " linje " . __LINE__);
					$row = db_fetch_array($query);
					if ($row['status']) {
						$kobsstatus = $row['status'];
					}
				} else {
					$kobsstatus = 0;
				}
			}
		}

		$query2 = db_select("select gruppe from varer where id = $vare_id[$x]", __FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query2);
		$gruppe = $row2['gruppe'];
		$query2 = db_select("select * from grupper where art='VG' and kodenr='$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query2);
		$box1 = trim($row2['box1']);
		$box2 = trim($row2['box2']);
		$box3 = trim($row2['box3']);
		$box4 = trim($row2['box4']);
		$box8 = trim($row2['box8']);
		$box9 = trim($row2['box9']);
		$box12 = trim($row2['box12']);
		$box14 = trim($row2['box14']);
		if ($box12 && cvrnr_omr(cvrnr_land($cvrnr, $baseCountry), $baseCountry) == "EU")
			$bf_kto = $box12;
		elseif ($box14 && cvrnr_omr(cvrnr_land($cvrnr, $baseCountry), $baseCountry) == "UD")
			$bf_kto = $box14;
		elseif ($bogf_konto)
			$bf_kto = $bogf_konto;
		else
			$bf_kto = $box4;
		if ($bf_kto && !$momsfri) {
			if (!$regnaar) {
				$y = date('Y');
				$m = date('m');
				$qtxt = "select kodenr from grupper where art='RA' and box2<='$y' and box3<='$m' order by box2 desc limit 1";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$regnaar = $r['kodenr'] * 1;
			}
			$qtxt = "select moms from kontoplan where kontonr = '$bf_kto' and regnskabsaar = '$regnaar'";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($tmp = (int) substr($r2['moms'], 1)) {
				$qtxt = "select box1,box2 from grupper where art = 'SM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$vatAccount = $r2['box1'] * 1;
				($r2['box2'] < $momssats) ? $varemomssats = $r2['box2'] * 1 : $varemomssats = $momssats * 1;
				if ($varemomssats && !$vatAccount) {
					$txt = "Manglende kontonummer for momstype $vatAccName -> $varemomssats -> $momssats";
					alert($txt);
					exit;
				}
			} else {
				$varemomssats = 0;
				$vatAccount = 0;
			}
		} else {
			$varemomssats = 0;
			$vatAccount = 0;
		}
		$r = db_fetch_array(db_select("select box2 from grupper where kodenr='$regnaar' and art='RA'", __FILE__ . " linje " . __LINE__));
		($r['box2'] >= '2015') ? $aut_lager = 'on' : $aut_lager = NULL;

		#		if ($bogf_konto) $box4=$bogf_konto;
		if (!$version)
			include("../includes/version.php");
		$qtxt = "update ordrelinjer set bogf_konto='$bf_kto',momssats='$varemomssats',vat_account='$vatAccount',projekt='$projekt' where id='$ordre_linje_id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		if ($fifo && !$box9) {
			$y = 0;
			$mangler = $antal[$x];
			$kostsum = 0;
			$qtxt = "select * from batch_kob where rest>'0' and vare_id='$vare_id[$x]' and ordre_id!= '$id' order by fakturadate,id";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($mangler && $r = db_fetch_array($q)) {
				$rest = $r['rest'];
				if ($mangler && $rest >= $mangler) {
					$kostsum += $mangler * $r['pris'];
					$rest = $rest - $mangler;
					$mangler = 0;
				} elseif ($mangler && $rest < $mangler) {

					$kostsum += $r['rest'] * $r['pris'];
					$mangler = $mangler - $rest;
					$rest = 0;
				}
				$y++;
			}
			if ($y == 0) {
				$qtxt = "select kostpris from varer where id='$vare_id[$x]'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$kostpris = $r['kostpris'] * 1;
				$kostsum = $kostpris * $mangler;

			}
			if ($antal[$x] - $mangler) {
				$kostpris = $kostsum / ($antal[$x] - $mangler); # -mangler tilfojet 20120607 grundet fejl i lager->varekob v. negativt lager (saldi_444) 
				$kostpris *= 1;
				db_modify("update ordrelinjer set kostpris='$kostpris' where id='$ordre_linje_id'", __FILE__ . " linje " . __LINE__);
			}
			if ($mangler) { #så bliver lagerbeholdningen negativ
				db_modify("update ordrelinjer set kostpris='$kostpris' where id='$ordre_linje_id'", __FILE__ . " linje " . __LINE__);
			}
		}
		if ($box9 == 'on') { # box 9 betyder at der anvendes batch styring
			if ($antal[$x] > 0) {
				if (!$batch_kob_id[$x]) { # saa er varen ikke paa lager, dvs at indkobsordren skal findes i tabellen reservation
					$query = db_select("select linje_id, lager from reservation where batch_salg_id = '$batch_id[$x]'", __FILE__ . " linje " . __LINE__);
					$row = db_fetch_array($query);
					$res_antal = $res_antal + $row['antal'];
					$res_linje_id = $row['linje_id'];
					$lager = $row['lager'];
					$r1 = db_fetch_array(db_select("select ordre_id, pris, rabat, projekt from ordrelinjer where id = '$res_linje_id'", __FILE__ . " linje " . __LINE__));
					$kob_ordre_id = $r1['ordre_id'];
					$projekt = $r1['projekt'];
					$r2 = db_fetch_array(db_select("select valutakurs from ordrer where id = '$kob_ordre_id'", __FILE__ . " linje " . __LINE__));
					$kostpris = ($r1['pris'] - ($r1['pris'] * $r1['rabat'] / 100)) * $r2['valutakurs'] / 100;
					if ($valutakurs && $valutakurs != 100)
						$kostpris *= 100 / $valutakurs;
					db_modify("update ordrelinjer set kostpris = '$kostpris' where id='$ordre_linje_id'", __FILE__ . " linje " . __LINE__);
					# Hvis levering er sket i flere omgange vil der vaere flere batch_salg linjer paa samme kobs linje, derfor nedenstaende.
					if ($row = db_fetch_array(db_select("select id from batch_kob where linje_id='$res_linje_id' and vare_id='$vare_id[$x]' and ordre_id='$kob_ordre_id'", __FILE__ . " linje " . __LINE__))) {
						$batch_kob_id[$x] = $row['id'];
					} else {
						db_modify("insert into batch_kob (linje_id, vare_id, ordre_id, pris, lager,variant_id) values ('$res_linje_id','$vare_id[$x]','$kob_ordre_id','$kostpris','$lager','$variant_id')", __FILE__ . " linje " . __LINE__); #Antal indsaettes ikke - dette styres i "reservation"
						$row = db_fetch_array(db_select("select id from batch_kob where linje_id='$res_linje_id' and vare_id='$vare_id[$x]' and ordre_id='$kob_ordre_id'", __FILE__ . " linje " . __LINE__));
						$batch_kob_id[$x] = $row['id'];
					}
					db_modify("update reservation set batch_kob_id='$batch_kob_id[$x]' where linje_id = '$res_linje_id'", __FILE__ . " linje " . __LINE__);
					db_modify("update batch_salg set batch_kob_id='$batch_kob_id[$x]' where id='$batch_id[$x]'", __FILE__ . " linje " . __LINE__);
				}
				# Nedenstående er muligvis overflødig - skal testes.
				# 20120730 Remmet folgende 3 linjer da de giver forkert lagertræk v. salg før køb.
				$row = db_fetch_array(db_select("select pris,fakturadate from batch_kob where id='$batch_kob_id[$x]'", __FILE__ . " linje " . __LINE__)); # kostprisen findes..
				if ($row['fakturadate'])
					$kostpris = $row['pris'] * 1; #Hvis fakturadatoen ikker er sat, er købsordren ikke bogført og kostprisen fra ordrelinjer anvendes.
				else
					$kostpris = $linjekostpris;
				$row = db_fetch_array(db_select("select kostpris from varer where id=$vare_id[$x]", __FILE__ . " linje " . __LINE__));
				$kostpris = $row['kostpris'] * 1;
			}
			if (!$aut_lager && $box1 && $box2 && $kostpris) { #kostvaerdien flyttes fra "afgang varelager" til "varekob".- hvis der ikke bogfoeres direkte paa varekobs kontoen
				#	if ($valutakurs) $pris=$pris*100/$valutakurs;
				db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto, projekt) values ('-1','$antal[$x]', '$kostpris', 0, '$id', '$box2','$projekt','0')", __FILE__ . " linje " . __LINE__);
				$kostpris = $kostpris * -1;
				db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto, projekt) values ('-1','$antal[$x]', '$kostpris', 0, '$id', '$box3','$projekt','0')", __FILE__ . " linje " . __LINE__);
			}
			#xit;			
		} elseif ($box8 == 'on') { # hvis box8 er 'on' er varen lagerfoert
			$r = db_fetch_array(db_select("select pris,fast_db from ordrelinjer where id='$ordre_linje_id'", __FILE__ . " linje " . __LINE__));
			$fast_db = $r['fast_db'] * 1;
			if ($fast_db) {
				$kostpris = $r['pris'] * $fast_db;
			} else {
				if ($samlevare && $saet)
					$kostpris = 0;
				else {
					$qtxt = "select kostpris from varer where id='$vare_id[$x]'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$kostpris = $r['kostpris'] * 1;
				}
			}
			if (!$fifo) {
				$qtxt = "update ordrelinjer set kostpris = '$kostpris' where id='$ordre_linje_id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			if (!$aut_lager && $box1 && $box2 && ($kostpris || $linjekostpris)) {
				if (!$kostpris)
					$kostpris = $linjekostpris;
				db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto, projekt,saet) values ('-1','$antal[$x]', '$kostpris', '0', '$id', '$box2','$projekt','0')", __FILE__ . " linje " . __LINE__);
				$kostpris = $kostpris * -1;
				db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto, projekt,saet) values ('-1','$antal[$x]', '$kostpris', '0', '$id', '$box3','$projekt','0')", __FILE__ . " linje " . __LINE__);
			}
		}
	}
	if ($art == 'PO') { #201810112
		$qtxt = "select * from ordrelinjer where ordre_id='$id' and m_rabat>0 order by posnr";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$pris = afrund($r['pris'] * $r['antal'] * $r['m_rabat'] / 100, 2);
			$qtxt = "select id from ordrelinjer where ordre_id='$id' and varenr='$r[varenr]' and pris = $r[m_rabat]*-1 ";
			$qtxt .= "and beskrivelse='rabat' and m_rabat=0 and KDO='1'";
			$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			$r2 = db_fetch_array($q2);
			if ($r2['id'])
				db_modify("update batch_salg set antal='0' where linje_id='$r2[id]'", __FILE__ . " linje " . __LINE__);
		}
	}
} # endfunc batch_salg

####### batch_kob anvendes hvis der krediteres en vare - og derfor betragtes som et varekoeb #######
function batch_kob($id, $art)
{
	global $fakturadate;
	global $valutakurs;
	global $regnaar;

	$r = db_fetch_array(db_select("select box6 from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__));
	$fifo = $r['box6'];

	$query = db_select("select * from batch_kob where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		$x++;
		$batch_id = $row['id'];
		$vare_id = $row['vare_id'];
		$antal = $row['antal'];
		$projekt = $row['projekt'];
		$serienr = $row['serienr'];
		$batch_kob_id = $row['batch_kob_id'];
		$query2 = db_select("select id, pris, rabat, projekt, bogf_konto from ordrelinjer where id = $row[linje_id]", __FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query2);
		$ordre_linje_id = $row2['id'];
		$bogf_konto = $row2['bogf_konto'];
		$pris = $row2[pris] - ($row2['pris'] * $row2['rabat'] / 100);
		if ($row['pris']) {
			$diff = $pris - $row['pris'];
		}
		db_modify("update batch_kob set pris=$pris, fakturadate='$fakturadate' where id=$batch_id", __FILE__ . " linje " . __LINE__);
		$query2 = db_select("select gruppe from varer where id = $vare_id", __FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query2);
		$gruppe = $row2['gruppe'];
		$query2 = db_select("select * from grupper where art='VG' and kodenr='$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query2);
		$box1 = trim($row2['box1']);
		$box2 = trim($row2['box2']);
		$box3 = trim($row2['box3']);
		$box4 = trim($row2['box4']);
		$box8 = trim($row2['box8']);
		$box9 = trim($row2['box9']);

		$r = db_fetch_array(db_select("select box2 from grupper where kodenr='$regnaar' and art='RA'", __FILE__ . " linje " . __LINE__));
		($r['box2'] >= '2015') ? $aut_lager = 'on' : $aut_lager = NULL;
		if (!$regnaar) {
			/* echo "regnaar mangler"; */
			exit;
		}
		if ($aut_lager) {
			$box8 = '';
			$box9 = '';
		}

		if ($bogf_konto)
			$box4 = $bogf_konto;
		db_modify("update ordrelinjer set bogf_konto=$box4 where id=$ordre_linje_id", __FILE__ . " linje " . __LINE__);
		if ($box9 == 'on' && $box1 && $box2) { # Batchkontrol og lagerværdi føres.
			$pris = $pris - $diff;
			$pris = $pris * 1;
			if ($valutakurs && $pris)
				$pris = $pris * 100 / $valutakurs;
			db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto,projekt,saet) values ('-1','$antal','$pris','0','$id','$box3','$projekt','0')", __FILE__ . " linje " . __LINE__);
			$pris = $pris * -1;
			db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto,projekt,saet) values ('-1','$antal','$pris','0','$id','$box2','$projekt','0')", __FILE__ . " linje " . __LINE__);
		} elseif ($box8 == 'on' && $box1 && $box2) { # lagerværdi føres. Tilføjet 20120613 lager blev kun reguleret ved kreditering hvis batch var aktiv  !!!  
			$r = db_fetch_array(db_select("select kostpris from varer where id = $vare_id", __FILE__ . " linje " . __LINE__));
			$kostpris = $r['kostpris'] * 1;
			if ($valutakurs && $kostpris)
				$kostpris = $kostpris * 100 / $valutakurs;
			db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto,projekt,saet) values ('-1','$antal','$kostpris','0','$id','$box3','$projekt','0')", __FILE__ . " linje " . __LINE__);
			$kostpris *= -1;
			db_modify("insert into ordrelinjer (posnr, antal, pris, rabat, ordre_id, bogf_konto,projekt,saet) values ('-1','$antal','$kostpris','0','$id','$box2','$projekt','0')", __FILE__ . " linje " . __LINE__);
		}
	}
} # endfunc batch_kob
###############################################################
function bogfor_indbetaling($id, $webservice) {
	include("../includes/genberegn.php");
	include("../includes/forfaldsdag.php");
	global $baseCurrency;
	global $db, $db_skriv_id;
	global $regnaar;
	global $valuta;
	global $valutakurs;
	global $difkto;
	global $title;
	global $kasse;

	$q = db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__);
	if ($r = db_fetch_array($q)) {
		$art = $r['art'];
		$konto_id = $r['konto_id'];
		$kundekontonr = str_replace(" ", "", $r['kontonr']);
		$firmanavn = trim($r['firmanavn']);
		$modtagelse = $r['modtagelse'];
		$transdate = ($r['fakturadate']);
		$fakturanr = $r['fakturanr'];
		$ordrenr = $r['ordrenr'];
		$valuta = $r['valuta'];
		$kred_ord_id = $r['kred_ord_id'];
		if (!$valuta)
			$valuta = $baseCurrency;
		$projekt[0] = $r['projekt'];
		$betalingsbet = $r['betalingsbet'];
		$betalingsdage = $r['betalingsdage'] * 1;
		$betalt = $r['betalt'] * 1;
		$sum = $r['sum'] + $moms;
		$betaling = $r['felt_1'];
		$modtaget = $r['felt_2'];
		$kasse = $r['felt_5'] * 1;
		$ansat = '0';
		$beskrivelse = "Indbetaling konto: $kundekontonr";
		$uxtid = date("U");
		$tmp = $sum * -1;
		$qtxt = "insert into openpost (konto_id,konto_nr,faktnr,amount,beskrivelse,udlignet,transdate,uxtid,kladde_id,refnr,valuta,valutakurs,projekt)";
		$qtxt.= " values ('$konto_id','$kundekontonr','$fakturanr','$tmp','$beskrivelse','0','$transdate','$uxtid','0','$id','$valuta','$valutakurs','$projekt[0]')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array(db_select("select max(id) as id from openpost where konto_id = '$konto_id' and faktnr = '$fakturanr' and refnr='$id'", __FILE__ . " linje " . __LINE__));
		$openpost_id = $r['id'];
		#20161001 ->
		$r = db_fetch_array(db_select("select id from openpost where konto_id = '$konto_id' and amount='$sum' and udlignet !='1' and id != '$openpost_id'", __FILE__ . " linje " . __LINE__));
		$udlign_id = $r['id'];
		if ($openpost_id && $udlign_id)
			db_modify("update openpost set udlignet = '1' where id='$udlign_id' or id='$openpost_id'", __FILE__ . " linje " . __LINE__);
		# <- 20161001
		$r = db_fetch_array(db_select("select gruppe from adresser where id='$konto_id'", __FILE__ . " linje " . __LINE__));
		$qtxt = "select beskrivelse, box2 from grupper where art = 'DG' and kodenr='" . (int) $r['gruppe'] . "' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$kontonr = $r['box2']; # Kontonr aendres fra at vaere leverandoerkontonr til finanskontonr
		$tekst = "Kontonummer for Debitorgruppe `$r[beskrivelse]` er ikke gyldigt";
		if (!$kontonr && $webservice)
			return ($tekst);
		elseif (!$kontonr)
			print "<BODY onLoad=\"javascript:alert('$tekst')\">";
		if ($art == 'PO' && $konto_id && is_numeric($konto_id)) { #20190116
			$k = 0;
			$qtxt = "select id,gruppe from adresser where art='K' and id='$konto_id'";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			if ($r = db_fetch_array($q)) {
				$qtxt = "select box2 from grupper where art='KG' and kodenr='$r[gruppe]' and fiscal_year = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$kontonr = $r['box2'];
				$qtxt = "update ordrer set art='KO' where id='$id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
		$logdate = date("Y-m-d");
		$logtime = date("H:i");
		if ($sum) {
			if ($sum > 0) {
				$kredit = $sum;
				$debet = '0';
			} else {
				$kredit = '0';
				$debet = $sum * -1;
			}

			if ($valutakurs) {
				$kredit = afrund($kredit * $valutakurs / 100, 3);
				$debet = afrund($debet * $valutakurs / 100, 3);
			} # Omregning til DKR.
			$d_kontrol = $d_kontrol + $debet;
			$k_kontrol = $k_kontrol + $kredit;
			$debet = afrund($debet, 2);
			$kredit = afrund($kredit, 2);
			$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr) ";
			$qtxt.= "values ('0','$transdate','$beskrivelse','$kontonr','$fakturanr','$debet','$kredit','0',0,'$logdate','$logtime','0','0','$id','$kasse')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
		$tmparray = array();
		$r = db_fetch_array(db_select("select box6 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$div_kort_kto = trim($r['box6']);
		$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		if ($betaling == 'Kontant') {
			$tmparray = explode(chr(9), $r['box2']);
			$kassekonto = $tmparray[$kasse - 1] * 1;
		} else {
			$tmparray = explode(chr(9), $r['box3']);
			$afd = (int) $tmparray[$kasse - 1];
			$tmparray = explode(chr(9), $r['box2']);
			$kassekonto = $tmparray[$kasse - 1] * 1;
			$kortantal = $r['box4'] * 1;
			$korttyper = explode(chr(9), strtolower($r['box5']));
			$kortkonti = explode(chr(9), $r['box6']);
			$kortnavn = NULL;
			if ($div_kort_kto) { #20140129
				if (!in_array(strtolower($betaling), $korttyper)) {
					$korttyper[$kortantal] = $betaling;
					$kortkonti[$kortantal] = $div_kort_kto;
					$kortantal++;
				}
			}
			for ($x = 0; $x < count($korttyper); $x++) {
				if (strtolower($betaling) == strtolower($korttyper[$x])) { #20240305
					if ($modtaget > 0) { #20180912
						$debet = afrund($modtaget, 2);
						$kredit = '0';
					} else {
						$debet = '0';
						$kredit = afrund($modtaget, 2) * -1;
					}
					$d_kontrol = $d_kontrol + $debet;
					$k_kontrol = $k_kontrol + $kredit;
					$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr) ";
					$qtxt.= "values ('0','$transdate','$beskrivelse','$kortkonti[$x]','$fakturanr','$debet','$kredit','0',$afd,'$logdate','$logtime','$projekt[0]','$ansat','$id','$kasse')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					if ($modtaget != $sum) {
						$debet = 0;
						$kredit = 0;
						($modtaget > $sum) ? $kredit = afrund($modtaget - $sum, 2) : $debet = afrund($sum - $modtaget, 2);
						$d_kontrol = $d_kontrol + $debet;
						$k_kontrol = $k_kontrol + $kredit;
						$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr) ";
						$qtxt.= "values ('0','$transdate','$beskrivelse','$kassekonto','$fakturanr','$debet','$kredit','0',$afd,'$logdate','$logtime','$projekt[0]','$ansat','$id','$kasse')";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
					$sum = 0;
				}
			}
		}
		if ($sum > 0) {
			$debet = $sum;
			$kredit = '0';
		} else {
			$debet = '0';
			$kredit = $sum * -1;
		}
		if ($valutakurs) {
			$kredit = afrund($kredit * $valutakurs / 100, 3);
			$debet = afrund($debet * $valutakurs / 100, 3);
		} # Omregning til DKR.
		$d_kontrol = $d_kontrol + $debet;
		$k_kontrol = $k_kontrol + $kredit;
		$debet = afrund($debet, 2);
		$kredit = afrund($kredit, 2);
		if ($debet || $kredit) {
			$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr) ";
			$qtxt.= "values ('0','$transdate','$beskrivelse','$kassekonto','$fakturanr','$debet','$kredit','0','0','$logdate','$logtime','0','0','$id','$kasse')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
		db_modify("update ordrer set status=4, valutakurs=$valutakurs where id=$id", __FILE__ . " linje " . __LINE__);
	}
	transaktion("commit");
	return ('OK');
}
######################################################################################################################################
/**
 * Pre-flight for bogfor_nu(): predicts the difference between the debtor posting and the revenue and VAT
 * postings, using the same grouping, rounding and VAT allocation as bogfor_nu() (includes/salesPostingVat.php).
 * Two differences decide whether the invoice balances, as before MB-80: 'difference' is the net of the 3-decimal
 * control amounts rounded once (the pre-flight's own number), 'sideDifference' the difference of the debit and
 * credit control totals each rounded to 2 decimals (the number bogfor_nu() checks after posting).
 * 'rounding' is what is left between the posted 2-decimal rows; a positive amount is what bogfor_nu() posts as a
 * credit on the currency or øre difference account.
 *
 * @param int|string $id A single ordrer.id, or a comma-separated list of ids.
 * @param float|string $headerTotal The orders' sum + moms in the invoice currency.
 * @param float|string $valutakurs ordrer.valutakurs (100 for the base currency).
 * @param float|string $headerVat The orders' moms in the invoice currency (used for the foreign-currency VAT allocation).
 * @param string|null $valuta The invoice currency; null or blank is the base currency. A single invoice in another
 *                            currency gets its VAT allocated (salesPostingVatAllocations()), whatever its rate.
 * @return array{
 *   difference: float,  Control debit minus credit in the base currency, rounded once to 2 decimals.
 *   sideDifference: float,  Control debit and credit each rounded to 2 decimals, then subtracted.
 *   rounding: float,    Posted debit minus credit in the base currency, 2 decimals.
 *   projects: array<int, string>,  The projects posted, 1-based, in the order the database listed them (as before MB-80).
 *   projectList: array<int, string>,  The item lines' projects (none when no item line), for the open item's list.
 *   postingLines: array,  salesPostingLoadGroups() for those projects; bogfor_nu() posts exactly these groups.
 *   vatAllocations: array<int, array<int, float>>|null,  salesPostingVatAllocations() for them, or null.
 *   lines: int,         Number of order lines posted (bogfor_nu() allows 2 øre per line in a foreign currency).
 * }
 */
function forkontrolPosteringsdifference($id, $headerTotal, $valutakurs, $headerVat = 0, $valuta = NULL)
{
	global $baseCurrency;
	if (!$valutakurs) {
		$valutakurs = 100;
	}
	if ($valuta === NULL || $valuta === '') {
		$valuta = $baseCurrency;
	}
	if (is_numeric($id)) {
		$tmp = "ordre_id = '" . (int)$id . "'";
	} else {
		$idliste = explode(",", $id);
		$antal = count($idliste);
		$tmp = "(ordre_id = '" . (int)$idliste[0] . "'";
		for ($x = 1; $x < $antal; $x++) {
			$tmp .= " or ordre_id = '" . (int)$idliste[$x] . "'";
		}
		$tmp .= ")";
	}
	# One read of the item lines' projects, with the query and order bogfor_nu() used before MB-80 (no order by; the
	# coalesce stands for its NULL→'' update, which comes later). The open item's project list and the posting both use
	# this read, so they agree (Codex rounds 20-21) and the list keeps its old form, which payments are matched against.
	$p = 0;
	$projekt = array();
	$projectList = array();
	$q = db_select("select distinct(coalesce(projekt,'')) as projekt from ordrelinjer where $tmp and vare_id >'0'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$p++;
		$projekt[$p] = trim($r['projekt']);
		$projectList[] = $projekt[$p];
	}
	$projektantal = ($p) ? $p : 1;
	if (!$p) {
		$projekt[1] = '';
	}
	$postingLines = salesPostingLoadGroups($tmp, $projekt, $projektantal);
	$vatAllocations = null;
	# MB-80 (CodeRabbit): a foreign-currency invoice gets its VAT allocated whatever its rate, also at 100
	if (is_numeric($id) && $valuta != $baseCurrency) {
		$vatAllocations = salesPostingVatAllocations($postingLines['groups'][1], $headerVat, $valutakurs, function ($account) {
			include_once(__DIR__ . '/stdFunc/findAccountVat.php');
			return forkontrolPlainAccount(findAccountVat($account));
		}, $projekt);
	}
	# Debit and credit control totals as bogfor_nu() keeps them
	$control = array('d' => 0, 'k' => 0);
	salesPostingControlSide($control, salesPostingControlAmount(afrund($headerTotal, 3), $valutakurs), 'd');
	$posted = salesPostingAmount(afrund($headerTotal, 3), $valutakurs);
	for ($t = 1; $t <= 2; $t++) {
		$rate = ($t == 1) ? $valutakurs : 0;
		for ($p = 1; $p <= $projektantal; $p++) {
			foreach ($postingLines['groups'][$t][$p] as $y => $group) {
				if (!$group['bogf_konto'] || (!$group['pris'] && !$group['linjemoms'])) {
					continue;
				}
				salesPostingControlSide($control, salesPostingControlAmount($group['pris'], $rate), 'k');
				$posted -= salesPostingAmount($group['pris'], $rate);
				if ($t == 1 && $vatAllocations !== null) {
					salesPostingControlSide($control, $vatAllocations[$p][$y], 'k');
					$posted -= $vatAllocations[$p][$y];
				} else {
					salesPostingControlSide($control, salesPostingControlAmount($group['linjemoms'], $rate), 'k');
					$posted -= salesPostingAmount($group['linjemoms'], $rate);
				}
			}
		}
	}
	return array(
		'difference' => afrund($control['d'] - $control['k'], 2),
		'sideDifference' => afrund(afrund($control['d'], 2) - afrund($control['k'], 2), 2),
		'rounding' => afrund($posted, 2),
		'lines' => $postingLines['lines'],
		'projects' => $projekt,
		'projectList' => $projectList,
		'postingLines' => $postingLines,
		'vatAllocations' => $vatAllocations,
	);
}

function forkontrolPosteringsbalance($id, $headerTotal, $valuta, $valutakurs, $headerVat = 0, $control = NULL)
{
	# 20260824 Sawaneh JOB-056
	# Toerkoersel af posteringsberegningen i bogfor_nu: forudsiger den debet/kredit-difference
	# bogfoeringen vil skabe, saa en ordre i ubalance kan afvises FOER der skrives til
	# transaktioner/openpost. Tolerancerne spejler dem kursdifference-/oeredifference-
	# posteringerne allerede opfanger, saa ordrer der bogfoeres rent i dag paavirkes ikke.
	# 20261125 MB-80: the amounts come from forkontrolPosteringsdifference(), which uses bogfor_nu()'s own grouping, control amounts and thresholds.
	global $baseCurrency;
	if (!$valutakurs) {
		$valutakurs = 100;
	}
	if ($control === NULL) {
		$control = forkontrolPosteringsdifference($id, $headerTotal, $valutakurs, $headerVat, $valuta);
	}
	$maxdif = 2;
	if ($valutakurs != 100) {
		$maxdif += 2 * $control['lines'];
	}
	# MB-80: both of the checks bogfor_nu() made before, the pre-flight's net difference and the posting's
	# difference of the rounded sides, so an invoice is refused here, before any write, if either would refuse it
	foreach (array($control['difference'], $control['sideDifference']) as $diff) {
		if (!$diff) {
			continue;
		}
		if ($valuta != $baseCurrency && abs($diff) <= $maxdif) {
			continue;
		}
		if (abs($diff) < 0.05) {
			continue;
		}
		return $diff;
	}
	return NULL;
}
/**
 * The order's lines added up as absolute amounts after discount, worked out as bogfor_nu() does.
 * 0 means no line carries an amount; an exchange of +100 and -100 gives 200.
 */
function pos_lines_amount(int $ordreId): float {
	$qtxt = "select coalesce(sum(abs(case when rabatart = 'amount' then antal * (pris - coalesce(rabat, 0)) ";
	$qtxt .= "else antal * pris * (100 - coalesce(rabat, 0)) / 100 end)), 0) as lines from ordrelinjer where ordre_id = '$ordreId'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	return (float)($r['lines'] ?? 0);
}
/**
 * An account number read from the settings (VK box3, OreDif box2, the caller's $difkto, a VAT group's account), as
 * the posting writes it: whole digits, possibly negative, at most 15 (kontonr is numeric(15,0)). Anything else is no account, so the posting
 * treats it as missing and refuses before anything is written, instead of casting '3610x' to 3610 (Codex rounds 27-28).
 * The digits are returned as text, so a long account number is not changed by an integer cast.
 *
 * @param mixed $value The configured value.
 * @return string The account number without leading zeroes (with its minus sign), or '' (also for 0).
 */
function forkontrolPlainAccount($value)
{
	$value = trim((string)$value);
	# an account number is whole digits, possibly negative, as kontoplan allows (Codex round 36)
	if (!preg_match('/^(-?)([0-9]+)$/', $value, $m)) {
		return '';
	}
	$digits = ltrim($m[2], '0');
	# kontoplan.kontonr and transaktioner.kontonr are numeric(15,0): a longer number cannot be posted (Codex round 29)
	if ($digits === '' || strlen($digits) > 15) {
		return '';
	}
	return $m[1] . $digits;
}
/**
 * The account bogfor_nu() books the difference between the posted rows on, found before anything is written.
 * When the rounded control sides balance, the difference is only the rounding of the ledger rows, and it goes to the
 * øre difference account (the caller's $difkto, else OreDif box2), as the stored-row check did before MB-80, in any
 * currency; a foreign-currency invoice without a usable øre account uses its currency difference account instead.
 * When the rounded control sides differ, a foreign-currency invoice needs its currency difference account (VK box3;
 * blank or 0 counts as missing), as the old currency difference posting did, and a base-currency invoice the øre
 * account. Every account is checked in kontoplan before it is returned: the currency account as the old currency
 * difference posting checked it; the øre account for a control difference as the old øre difference posting did
 * (kontotype D), and for a ledger-only rounding only that it exists in the year, since the old stored-row check
 * posted it on the configured account whatever its type.
 *
 * @param string $valuta The invoice currency.
 * @param float $sideDifference forkontrolPosteringsdifference()'s 'sideDifference'.
 * @return array{
 *   account: string|null,  Account number to book on.
 *   error: string|null,    Why the invoice cannot be posted, or null.
 * }
 */
function forkontrolDifferenceAccount($valuta, $sideDifference)
{
	global $baseCurrency, $difkto, $regnaar;

	$currencyAccount = '';
	$currencyUsable = false;
	if ($valuta != $baseCurrency) {
		$qtxt = "select box3 from grupper where art='VK' and box1='" . db_escape_string($valuta) . "'";
		# a plain account number only (Codex round 28): '3610x' is no account, as the old kursdiff posting refused it
		$box3 = trim((string)ifset(db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)), 'box3', ''));
		$currencyAccount = forkontrolPlainAccount($box3);
		$qtxt = "select id from kontoplan where kontonr='$currencyAccount' and regnskabsaar='" . (int)$regnaar . "'";
		$currencyUsable = ($currencyAccount !== '' && db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)));
		if ($sideDifference) {
			if ($currencyUsable) {
				return array('account' => $currencyAccount, 'error' => NULL);
			}
			$shown = ($box3 === '') ? '0' : htmlspecialchars($box3, ENT_QUOTES);
			return array('account' => NULL, 'error' => "Kontonr $shown (kursdiff) eksisterer ikke");
		}
	}
	$missing = 'Manglende kontonummer til &oslash;redifferencer - Se indstillinger -> diverse -> &oslash;rediff';
	$r = db_fetch_array(db_select("select box2 from grupper where art = 'OreDif'", __FILE__ . " linje " . __LINE__));
	$account = trim((string)ifset($r, 'box2', ''));
	if (!$sideDifference && $difkto) {
		# the old stored-row check took the øre account set by the caller first
		$account = trim((string)$difkto);
	}
	# a plain account number only (Codex rounds 27-28: it goes into the posting's SQL as such); anything else is no account
	$account = forkontrolPlainAccount($account);
	# a control difference is checked as the old øre difference posting checked it (an existing kontotype D account
	# in this year); a ledger-only rounding only needs the account to exist, as the old stored-row check posted it
	# on any type (MB-80 review)
	$qtxt = "select id from kontoplan where kontonr = '$account' and regnskabsaar='" . (int)$regnaar . "'";
	if ($sideDifference) {
		$qtxt .= " and kontotype = 'D'";
	}
	if ($account && db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		return array('account' => $account, 'error' => NULL);
	}
	if ($currencyUsable) {
		# a foreign-currency ledger-only rounding without a usable øre account
		return array('account' => $currencyAccount, 'error' => NULL);
	}
	return array('account' => NULL, 'error' => $missing);
}
/**
 * Finds the VAT account of every VAT row bogfor_nu() will post from the pre-flight's groups, before anything is
 * written: the line's own VAT account, else its revenue account's (findAccountVat()), as the posting loop does.
 * The found account is stored in the group and in 'foundVatAccounts' (per revenue account), so the posting uses the
 * same one and does not look it up again after its first rows. A VAT account stored on the line must exist in
 * kontoplan for the year being posted.
 *
 * @param array $postingControl forkontrolPosteringsdifference()'s result, updated in place.
 * @param int|string $id The order id(s), for the message.
 * @return string|null Why the order cannot be posted (the posting loop's own message), or null.
 */
function forkontrolVatAccounts(array &$postingControl, $id)
{
	global $regnaar;

	$postingControl['foundVatAccounts'] = array();
	$checkedVatAccounts = array();
	foreach ($postingControl['postingLines']['groups'] as $t => $projects) {
		foreach ($projects as $p => $groups) {
			foreach ($groups as $y => $group) {
				if (!$group['bogf_konto'] || (!$group['pris'] && !$group['linjemoms'])) {
					continue;
				}
				$postedVat = ($t == 1 && $postingControl['vatAllocations'] !== null) ? $postingControl['vatAllocations'][$p][$y] : null;
				if (!(($postedVat !== null) ? $postedVat != 0 : $group['linjemoms'])) {
					continue;
				}
				$storedVatAccount = (int)$group['vat_account'];
				if (!$storedVatAccount) {
					$account = (string)$group['bogf_konto'];
					if (!isset($postingControl['foundVatAccounts'][$account])) {
						include_once(__DIR__ . '/stdFunc/findAccountVat.php');
						# a plain account number only (Codex round 28); anything else is no VAT account
						$vatAccount = forkontrolPlainAccount(findAccountVat($account));
						if (!$vatAccount) {
							return "Kontroller moms & momsopsætning: kontonr $group[bogf_konto] har ingen momskode, men ordre $id har en linje med moms";
						}
						$postingControl['foundVatAccounts'][$account] = $vatAccount;
					}
					$postingControl['postingLines']['groups'][$t][$p][$y]['vat_account'] = $postingControl['foundVatAccounts'][$account];
				}
				# the posting stops at VAT account 1 (master's guard, after its first rows); refused here, before writing
				# (Codex round 30)
				if ((int)$postingControl['postingLines']['groups'][$t][$p][$y]['vat_account'] == 1) {
					return "Kontroller moms & momsopsætning: momskonto 1 kan ikke bruges (ordre $id)";
				}
				# MB-80 (CodeRabbit): a VAT account stored on the line (possibly in an earlier year) must be in this year's
				# kontoplan; an account found from the revenue account's VAT code is used as before (findAccountVat())
				if ($storedVatAccount && !isset($checkedVatAccounts[$storedVatAccount])) {
					$qtxt = "select id from kontoplan where kontonr = '$storedVatAccount' and regnskabsaar = '" . (int)$regnaar . "'";
					if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
						return "Kontroller moms & momsopsætning: momskonto $storedVatAccount findes ikke i kontoplanen for regnskabsaar " . (int)$regnaar . " (ordre $id)";
					}
					$checkedVatAccounts[$storedVatAccount] = true;
				}
			}
		}
	}
	return NULL;
}
/**
 * The orders' totals as bogfor_nu()'s order loop adds them up, read before anything is written, so MB-80's checks can
 * run before that loop inserts the till payment of an ordinary order with till fields (Codex rounds 24-25).
 * An order posts as POS when its art is PO, at the day-end count, or when it has till fields (felt_1 … felt_5), as the
 * loop decides it; the loop then reads or inserts its payment rows.
 *
 * @param int|string $id A single ordrer.id, or a comma-separated list of ids (each cast to an integer here).
 * @param string $kilde bogfor_nu()'s $kilde.
 * @return array{
 *   art: string,       The art the loop ends with (the last order's), 'PO' for a till posting.
 *   sum: float,        Sum of sum + moms.
 *   headerVat: float,  Sum of moms, whatever the header VAT rate.
 *   valuta: string,    The last order's currency, the base currency when blank.
 * }
 */
function forkontrolOrdersHeader($id, $kilde)
{
	global $baseCurrency;

	$ids = array();
	foreach (explode(',', (string)$id) as $orderId) {
		$ids[] = "'" . (int)$orderId . "'";
	}
	$orderCondition = "id in (" . implode(',', $ids) . ")";
	$header = array('art' => '', 'sum' => 0, 'headerVat' => 0, 'valuta' => $baseCurrency);
	$q = db_select("select art, sum, moms, valuta, felt_1, felt_2, felt_4, felt_5 from ordrer where $orderCondition", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$header['art'] = $r['art'];
		if ($kilde == 'Dagsafslutning') {
			$header['art'] = 'PO';
		}
		if ($r['felt_1'] && is_numeric($r['felt_2']) && is_numeric($r['felt_4']) && is_numeric($r['felt_5']) && (int)$r['felt_5'] > 0) {
			$header['art'] = 'PO';
		}
		$header['valuta'] = ($r['valuta']) ? $r['valuta'] : $baseCurrency;
		$header['sum'] += $r['sum'] + $r['moms'];
		$header['headerVat'] += (float)$r['moms'];
	}
	return $header;
}
######################################################################################################################################
/**
 * Posts one or more orders' lines to the ledger (transaktioner/kontoplan), validating VAT/account
 * setup and control-total balance before writing anything.
 *
 * @param int|string $id A single ordrer.id, or a comma-separated list of ids to post together.
 * @param string $kilde Caller context; 'Dagsafslutning' forces POS (cash-drawer) posting rules.
 * @return string 'OK' on success, otherwise a user-facing description of why posting failed.
 */
function bogfor_nu($id, $kilde) {

	include(__DIR__ . '/genberegn.php');
	include(__DIR__ . '/forfaldsdag.php');
	global $baseCurrency;
	$brugernavn;
	global $db, $db_skriv_id;
	global $regnaar, $reportNumber;
	global $valuta;
	global $valutakurs;
	global $difkto;
	global $title;
	global $sprog_id;

	$korttyper = $kortkonti = $vatAccount = $cardPosted = $zeroTotalPayments = array();
	# MB-80 (Codex round 26): the order id, or each id of a list, is an integer before any query is built from it
	$id = is_numeric($id) ? (int)$id : implode(',', array_map('intval', explode(',', (string)$id)));
	// 20260312 next 2 lines
	if (!$valuta)    $valuta      = $baseCurrency;
	if (!$valutakurs) $valutakurs = 100;

	# MB-80: the posting plan and MB-80's own checks run before anything is written: before the report_number column
	# check below (Codex round 29) and before the order loop inserts the till payment of an ordinary order with till
	# fields (Codex rounds 24-25), so a refusal leaves nothing behind. An order the balance pre-flight (JOB-056, after
	# the order loop) refuses is left to that refusal, as before MB-80.
	$ordersHeader = forkontrolOrdersHeader($id, $kilde);
	# MB-80 (review): the allocation gets ordrer.moms also when the header VAT rate is 0 (a free-text line with VAT)
	$postingControl = forkontrolPosteringsdifference($id, $ordersHeader['sum'], $valutakurs, $ordersHeader['headerVat'], $ordersHeader['valuta']);
	if ($ordersHeader['art'] == 'PO') {
		# a POS sale or day-end batch is posted from the same plan, without VAT allocation or difference account check
		$postingControl['vatAllocations'] = NULL;
	}
	$differenceAccount = NULL;
	if ($ordersHeader['art'] == 'PO' || !forkontrolPosteringsbalance($id, $ordersHeader['sum'], $ordersHeader['valuta'], $valutakurs, $ordersHeader['headerVat'], $postingControl)) {
		# the currency or øre difference account is found and checked when a difference row will be written
		if ($ordersHeader['art'] != 'PO' && $postingControl['rounding']) {
			$differenceAccount = forkontrolDifferenceAccount($ordersHeader['valuta'], $postingControl['sideDifference']);
			if ($differenceAccount['error']) {
				return ($differenceAccount['error']);
			}
		}
		# MB-80 (CodeRabbit): every VAT row's account is found and checked, so an order with VAT on an account without
		# a VAT code, or on a stored VAT account missing from this year's kontoplan, is refused here (a net-0 group now
		# posts its VAT too). The checked plan is the one posted (Codex round 14); POS lines are not read again.
		$vatAccountError = forkontrolVatAccounts($postingControl, $id);
		if ($vatAccountError) {
			return ($vatAccountError);
		}
	}

	$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='transaktioner' and column_name='report_number'";
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$qtxt = "ALTER TABLE transaktioner ADD COLUMN report_number int default 0";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}

	($kilde == 'webservice') ? $webservice = 'webservice' : $webservice = NULL;
	$webservice = 'webservice';
	$amount = $lineVatTotal = 0;
	$indbetaling = $konto_id = $kontonr = $no_faktbill = NULL;
	$svar = "OK";

	$reportNumber = (int)$reportNumber; # MB-80 (Codex round 38): an integer, as report_number
	$regnaar = (int)$regnaar; # MB-80: an integer

	#20130820 -->
	$x = 0;
	if ($webservice) {
		$qtxt = "select distinct(kontonr) as kontonr from kontoplan where (kontotype='D' or kontotype='S')";
	} else {
		$qtxt = "select kontonr,moms from kontoplan where regnskabsaar='$regnaar' and (kontotype='D' or kontotype='S')";
	}
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$kontoplan[$x] = $r['kontonr'];
		$x++;
	}
	# <-- 20130820
	$d_kontrol = 0;
	$k_kontrol = 0;
	$d_posted = $k_posted = 0; # MB-80: the posted 2-decimal amounts of the debtor, revenue and VAT rows (not POS card rows)
	$logdate = date("Y-m-d");
	$logtime = date("H:i");
	$uxtid = date("U");
	$q = db_select("select box1, box2, box3, box4, box5 from grupper where art='RB'", __FILE__ . " linje " . __LINE__);
	if ($r = db_fetch_array($q)) {
		if (trim($r['box3']) == "on") {
			$faktbill = 1;
		} else {
			$faktbill = 0;
		}
		if (trim($r['box4']) == "on") {
			$modtbill = 1;
		} else {
			$modtbill = 0;
		}
		if (trim($r['box5']) == "on") {
			$no_faktbill = 1;
			$faktbill = 0;
		} else {
			$no_faktbill = 0;
		}
	}
	$x = 0;
	$qtxt = "select distinct(box1) from grupper where art = 'SM' and box2 != '0.00' and fiscal_year = '$regnaar' order by box1"; #20190428
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$vatAccount[$x] = $r['box1'];
		$vatAmount[$x] = 0;
		$exVatAmount[$x] = 0;
		$x++;
	}

	$projekt = array();
	$idliste = array();
	if (is_numeric($id)) {
		$tmp = "id = '" . $id . "'";
	} else {
		$idliste = explode(",", $id);
		$antal = count($idliste);
		$tmp = "(id = '" . $idliste[0] . "'";
		for ($x = 1; $x < $antal; $x++) {
			$tmp .= " or id = '" . $idliste[$x] . "'";
		}
		$tmp .= ")";
	}
	$x = 0;
	$moms = 0;
	$headerVat = 0; # MB-80: ordrer.moms whatever the header VAT rate, for the foreign-currency VAT allocation
	$sum = 0;
	$modtaget = 0;
	$modtaget2 = 0;
	$betaling = array(); #20150518 (Denne og de to næste er flyttet fra "over select * from pos_betalinger")
	$modtaget = array(); #20150518
	$bnr = -1; #20150518
	$qtxt = "select * from ordrer where $tmp";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$art = $r['art'];
		$afd = (int)$r['afd']; # 21081206 (MB-80: integer)
		if ($kilde == 'Dagsafslutning') {
			$art = 'PO';
		}
		$ordre_id = (int)$r['id']; #20120905 (MB-80: the ids read here are integers, Codex round 38)
		$konto_id = (int)$r['konto_id'];
		$kontonr = str_replace(" ", "", $r['kontonr']);
		$kundeordnr = trim($r['kundeordnr']);
		$firmanavn = trim($r['firmanavn']);
		$modtagelse = $r['modtagelse'];
		$transdate = ($r['fakturadate']);
		$fakturanr = $r['fakturanr'];
		$ordrenr = $r['ordrenr'];
		$momssats = $r['momssats'] * 1;
		$valuta = $r['valuta'];
		$kred_ord_id = (int)$r['kred_ord_id'];
		if (!$valuta) {
			$valuta = $baseCurrency;
		}
		$projekt[0] = salesPostingSqlText($r['projekt']); # MB-80: only used in SQL literals
		$betalingsbet = $r['betalingsbet'];
		$betalingsdage = (int)$r['betalingsdage'];
		$betalt = (float)$r['betalt'];
		$felt_1 = $r['felt_1'];
		$felt_2 = $r['felt_2'];
		$felt_3 = $r['felt_3'];
		$felt_4 = $r['felt_4'];
		$felt_5 = $r['felt_5'];
		$betalings_id = $r['betalings_id'];
		if ($felt_1 && is_numeric($felt_2) && is_numeric($felt_4) && is_numeric($felt_5) && (int)$felt_5 > 0) { #20171004 Alm. ordre der behandles som pos
			$qtxt = "select id from pos_betalinger where ordre_id='$ordre_id' limit 1";
			if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$art = 'PO';
			} else {
				$qtxt = "insert into pos_betalinger(ordre_id,betalingstype,amount,valuta,valutakurs)values('" . (int)$ordre_id . "','" . salesPostingSqlText($felt_1) . "','" . (float)$felt_2 . "','" . salesPostingSqlText($baseCurrency) . "','100')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($felt_3 && $felt_4 > 0) {
					$qtxt = "insert into pos_betalinger(ordre_id,betalingstype,amount,valuta,valutakurs)values('" . (int)$ordre_id . "','" . salesPostingSqlText($felt_3) . "','" . (float)$felt_4 . "','" . salesPostingSqlText($baseCurrency) . "','100')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
				$art = 'PO';
			}
		}
		if ($art == 'PO') { #20150505
			// 20260305 To make sure that cash sale is not acconted on account sale account.
			if ($felt_1 != 'Konto' && $felt_3 != 'Konto') $konto_id	= 0;
			// -----
			$qtxt = "select * from pos_betalinger where ordre_id='$ordre_id' order by betalingstype";
			$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			$orderPaid = array();
			while ($r2 = db_fetch_array($q2)) {
				if (in_array($r2['betalingstype'], $betaling)) {
					for ($c = 0; $c < count($betaling); $c++) {
						if ($betaling[$c] == $r2['betalingstype']) {
							$modtaget[$c] += $r2['amount'];
							$b = $c;
						}
					}
				} else {
					$bnr++;
					$betaling[$bnr] = $r2['betalingstype'];
					$modtaget[$bnr] = $r2['amount'];
					$b = $bnr;
				}
				$orderPaid[$b] = ($orderPaid[$b] ?? 0) + (float)$r2['amount'];
			}
			if (!afrund((float)$r['sum'] + (float)$r['moms'], 2)) {
				foreach ($orderPaid as $b => $paid) {
					$zeroTotalPayments[] = array($b, $paid);
				}
			}
			$kasse = (int)$r['felt_5'];
			if ($betalingsbet == 'Kontant') {
				$konto_id = 0;
				$kontonr = NULL;
			}
		} else {
			$kasse = 0;
		}
		if ($momssats) {
			$moms += $r['moms'] * 1;
		}
		$headerVat += (float)$r['moms'];
		$sum += $r['sum'] + $r['moms'];
		$ordreantal = $x;
		$forfaldsdate = usdate(forfaldsdag($r['fakturadate'], $betalingsbet, $betalingsdage));
		if ($art == 'PO') {
			$r2 = db_fetch_array(db_select("select id, afd from ansatte where initialer = '" . salesPostingSqlText($r['ref']) . "'", __FILE__ . " linje " . __LINE__));
		} else {
			$r2 = db_fetch_array(db_select("select id, afd from ansatte where navn = '" . salesPostingSqlText($r['ref']) . "'", __FILE__ . " linje " . __LINE__));
		}
		#		$afd=$r2['afd']*1;#sikkerhed for at 'afd' har en vaerdi # udkommenteret 20181128
		$ansat = (int)$r2['id'];
		if ($no_faktbill == 1) {
			$bilag = '0';
		} else {
			$bilag = trim($fakturanr);
		}
		$udlign = 0;
		$qtxt = "select pris,vat_price,antal,rabat,momssats,momsfri,vat_account from ordrelinjer where ordre_id='$ordre_id' order by vat_account";
		$q2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r2 = db_fetch_array($q2)) {
			if ($r2['momssats'] && !$r2['momsfri']) {
				if (!$r2['vat_account']) {
					$r2['vat_account'] = $vatAccount[0]; # kan fjernes fra ver 3.7.6 
				}
				$lineTotal = afrund($r2['pris'] * $r2['antal'] - $r2['pris'] * $r2['antal'] * $r2['rabat'] / 100, 2);
				$lineVat = afrund($lineTotal * $r2['momssats'] / 100, 2);
				for ($v = 0; $v < count($vatAccount); $v++) {
					if ($r2['vat_account'] == $vatAccount[$v]) {
						$exVatAmount[$v] += $lineTotal;
						$vatAmount[$v] += $lineVat;
						$lineVatTotal += $lineVat;
					}
				}
			}
		}
	}
	if ($kilde == 'Dagsafslutning') { #20180911
		$konto_id = '0';
		$kontonr = NULL;
	}
	# 20260824 Sawaneh JOB-056 ->
	# MB-80: on the plan read before the order loop (above), which the posting uses
	if ($art != 'PO' && ($balancediff = forkontrolPosteringsbalance($id, $sum, $valuta, $valutakurs, $headerVat, $postingControl))) {
		$svar = "Bogf&oslash;ring afbrudt: ordren balancerer ikke (difference " . dkdecimal($balancediff, 2) . " $baseCurrency). ";
		$svar .= "Ordrens moms stemmer ikke med ordrelinjernes momssatser - &aring;bn ordren, kontroller konto og momssats p&aring; linjerne og gem den igen f&oslash;r bogf&oslash;ring.";
		$message = $db . " | Bogfoering blokeret foer postering: ordre_id=$id, diff=$balancediff | " . __FILE__ . " linje " . __LINE__ . " | " . $brugernavn . " " . date("Y-m-d H:i:s");
		$headers = 'From: fejl@saldi.dk' . "\r\n" . 'Reply-To: fejl@saldi.dk' . "\r\n" . 'X-Mailer: PHP/' . phpversion();
		mail('fejl@saldi.dk', 'SALDI Fejl', $message, $headers);
		return ($svar);
	}
	# <- 20260824 Sawaneh JOB-056
	if ($konto_id && $kontonr) {
		$r = db_fetch_array(db_select("select gruppe from adresser where id='$konto_id'", __FILE__ . " linje " . __LINE__));
		$debitorgruppe = $r['gruppe'];
		$r = db_fetch_array(db_select("select box1 from grupper where art='DG' and kodenr='" . salesPostingSqlText($debitorgruppe) . "' and fiscal_year = '" . (int)$regnaar . "'", __FILE__ . " linje " . __LINE__));
		$momskode = substr(trim($r['box1']), 1, 1);
		if ($moms && !$momskode) {
			return ("Debitorgruppe $debitorgruppe ikke tilnkyttet en momsgruppe");
		}
	} else { #saa er det en kontantordre
		$tmparray = array();
		$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$tmparray = explode(chr(9), $r['box7']);
		$momskode = $tmparray[$kasse - 1];
		if ($moms && !$momskode) {
			return ("Fejl i momskode for kasse $kasse!");
		}
	}
	if (!is_numeric($id) || $betalingsbet == 'Kontant' || $betalingsbet == 'Kreditkort' || ($betalingsbet == 'Forud' && $art == 'PO' && $felt_1 != 'konto')) { #20130820+20150306
		$tmp = NULL;
		$openpost = NULL;
		$r = db_fetch_array(db_select("select * from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__));
		if ($betalingsbet == "Kontant") {
			$tmp = $r['box7'];
		} elseif ($betalingsbet == "Kreditkort") {
			$tmp = $r['box10'];
		}
		if ($tmp) {
			if (in_array($tmp, $kontoplan)) {
				$openpost = NULL;
				$kontonr = $tmp;
			} elseif ($art != 'PO') {	#20170802
				$tekst = "Kontonummer for $betalingsbet er ikke gyldigt\\nTjek Indstillinger > Diverse >Ordrerelaterede valg";
				return ($tekst);
			} else {
				$openpost = NULL;
			}
		} else {
			$openpost = 1;
		}
	} elseif ($art == 'PO' && !$kontonr) {
		$openpost = NULL; #20130917 + #20140115 
	} else {
		$openpost = 1;
	}
	if (substr($art, 1, 1) == 'K' && $openpost && $kred_ord_id) {
		$beskrivelse = "Kreditnota - " . $fakturanr;
		$r = db_fetch_array(db_select("select fakturanr,fakturadate from ordrer where id='$kred_ord_id'", __FILE__ . " linje " . __LINE__));
		$tmp = $sum * -1;
		if ($r2 = db_fetch_array(db_select("select * from openpost where konto_id='" . (int)$konto_id . "' and amount='" . (float)$tmp . "' and faktnr='" . salesPostingSqlText($r['fakturanr']) . "' and transdate='" . salesPostingSqlText($r['fakturadate']) . "' and udlignet != '1'", __FILE__ . " linje " . __LINE__))) {
			($transdate > $r2['transdate']) ? $udlign_date = $transdate : $udlign_date = $r2['transdate'];
			$r2 = db_fetch_array(db_select("select max(udlign_id) as udlign_id from openpost", __FILE__ . " linje " . __LINE__));
			$udlign_id = $r2['udlign_id'] + 1;
			db_modify("update openpost set udlignet='1',udlign_date='" . salesPostingSqlText($udlign_date) . "',udlign_id='" . (int)$udlign_id . "' where konto_id='" . (int)$konto_id . "' and amount='" . (float)$tmp . "' and faktnr='" . salesPostingSqlText($r['fakturanr']) . "' and transdate='" . salesPostingSqlText($r['fakturadate']) . "'", __FILE__ . " linje " . __LINE__);
			$udlign = 1;
		}
	} elseif ($art == 'PO') {
		(is_numeric($id)) ? $beskrivelse = "Bon - " . $fakturanr : $beskrivelse = "Kontantsalg kasse - " . $kasse;
		if ($kilde == 'Dagsafslutning') {
			$beskrivelse = $kilde . " - kassenr: " . $kasse;
		} elseif ($webservice && $betalings_id) {
			$beskrivelse = "Web: " . $kundeordnr . ", Bet.ID: " . $betalings_id; #20181009
		}
	} elseif ($openpost) {
		$beskrivelse = "Faktura - " . $fakturanr;
	} elseif ($webservice) {
		$beskrivelse = "Web: " . $kundeordnr . ", Fakt: " . $fakturanr; #20180914
	} elseif ($betalingsbet == "Kontant") {
		$beskrivelse = "Kontantsalg: Faktura - " . $fakturanr;
	} else {
		$beskrivelse = "Kreditkort salg: Faktura - " . $fakturanr;
	}
	$qtxt = "select id,ordre_id from transaktioner where ordre_id='$ordre_id'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$tekst = "Bogf&oslash;ring afbrudt - tjek kontrolspor id $r[id] oid $r[ordre_id]";
		print "<BODY onLoad=\"javascript:alert('$tekst')\">";
		return ($tekst);
	}
	$postedRows = 0;
	$hmlog = fopen("../temp/$db/hmlog.log", "a");
	if (is_numeric($id)) {
		$id *= 1;
	}
	fwrite($hmlog, __LINE__ . " $kontonr && $konto_id && $openpost && " . is_integer($id) . "\n");
	if ($kontonr && $konto_id && $openpost && is_integer($id)) { #20161211
		$tmp = $sum;
		$qtxt = "select id from openpost where konto_id='" . (int)$konto_id . "' and konto_nr='" . salesPostingSqlText($kontonr) . "' and faktnr='" . salesPostingSqlText($fakturanr) . "' and amount='" . (float)$tmp . "' ";
		$qtxt .= "and beskrivelse='" . salesPostingSqlText($beskrivelse) . "' and udlignet='" . (int)$udlign . "' and transdate='" . salesPostingSqlText($transdate) . "' and kladde_id='" . (int)$udlign . "' and refnr='" . (int)$id . "' ";
		$qtxt .= "and valuta='" . salesPostingSqlText($valuta) . "' and valutakurs='" . (float)$valutakurs . "' and forfaldsdate='" . salesPostingSqlText($forfaldsdate) . "'";
		fwrite($hmlog, __LINE__ . "  $qtxt\n");
		if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			echo "$qtxt<br>";
			$tekst = "Bogf&oslash;ring afbrudt - tjek kontrolspor Fakt. nr $fakturanr";
			print "<BODY onLoad=\"javascript:alert('$tekst')\">";
			return ($tekst);
		}
		if ($udlign && $udlign_id && $udlign_date) {
			$qtxt = "insert into openpost (konto_id,konto_nr,faktnr,amount,beskrivelse,udlignet,udlign_id,udlign_date,transdate,uxtid,kladde_id,refnr,";
			$qtxt .= "valuta,valutakurs,forfaldsdate,projekt) values ('" . (int)$konto_id . "','" . salesPostingSqlText($kontonr) . "','" . salesPostingSqlText($fakturanr) . "','" . (float)$tmp . "','" . salesPostingSqlText($beskrivelse) . "','" . (int)$udlign . "','" . (int)$udlign_id . "',";
			$qtxt .= "'" . salesPostingSqlText($udlign_date) . "','" . salesPostingSqlText($transdate) . "','" . (int)$uxtid . "','" . (int)$udlign . "','" . (int)$id . "','" . salesPostingSqlText($valuta) . "','" . (float)$valutakurs . "','" . salesPostingSqlText($forfaldsdate) . "','$projekt[0]')";
		} else {
			$qtxt = "insert into openpost (konto_id,konto_nr,faktnr,amount,beskrivelse,udlignet,transdate,uxtid,kladde_id,refnr,valuta,valutakurs,";
			$qtxt .= "forfaldsdate,projekt) values ('" . (int)$konto_id . "','" . salesPostingSqlText($kontonr) . "','" . salesPostingSqlText($fakturanr) . "','" . (float)$tmp . "','" . salesPostingSqlText($beskrivelse) . "','" . (int)$udlign . "','" . salesPostingSqlText($transdate) . "','" . (int)$uxtid . "','" . (int)$udlign . "',";
			$qtxt .= "'" . (int)$id . "','" . salesPostingSqlText($valuta) . "','" . (float)$valutakurs . "','" . salesPostingSqlText($forfaldsdate) . "','$projekt[0]')";
		}
		fwrite($hmlog, __LINE__ . "  $qtxt\n");
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array(db_select("select max(id) as id from openpost where konto_id = '" . (int)$konto_id . "' and faktnr = '" . salesPostingSqlText($fakturanr) . "' and refnr='" . (int)$id . "'", __FILE__ . " linje " . __LINE__));
		$openpost_id = (int)$r['id'];
		$r = db_fetch_array(db_select("select gruppe from adresser where id='$konto_id'", __FILE__ . " linje " . __LINE__));
		$r = db_fetch_array(db_select("select beskrivelse, box2 from grupper where art = 'DG' and kodenr='" . salesPostingSqlText($r['gruppe']) . "' and fiscal_year = '" . (int)$regnaar . "'", __FILE__ . " linje " . __LINE__));
		$kontonr = $r['box2']; # Kontonr aendres fra at vaere leverandoerkontonr til finanskontonr

		$tekst = "Kontonummer for Debitorgruppe `$r[beskrivelse]` er ikke gyldigt";
		if (!$kontonr && $webservice) {
			return ($tekst);
		} elseif (!$kontonr) {
			print "<BODY onLoad=\"javascript:alert('$tekst')\">";
		}
	}
	#	fwrite($log, __line__." if ($webservice)\n");
	if ($webservice) { # 20181128
		$log = fopen("../temp/$db/bfweb.log", "a");
		fwrite($log, "\n" . date("H:s:i") . "\n");
		$qtxt = "select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'";
		fwrite($log, __LINE__ . " $qtxt\n");
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r['box5']) {
			$korttyper = explode(chr(9), $r['box5']);
		}
		if ($r['box6']) {
			$kortkonti = explode(chr(9), $r['box6']);
		}
		$txt = "if (";
		$txt .= count($korttyper);
		$txt .= " && ";
		$txt .= $felt_2;
		$txt .= " == ";
		$txt .= $sum;
		$txt .= ")";
		fwrite($log, __LINE__ . " $txt\n");
		if (count($korttyper) && $felt_2 == $sum) { # 20181128
			for ($b = 0; $b < count($korttyper); $b++) {
				fwrite($log, __LINE__ . " if ($korttyper[$b]==$felt_1)\n");
				if (strtolower($korttyper[$b]) == strtolower($felt_1)) {
					$kontonr = $kortkonti[$b];
					fwrite($log, __LINE__ . " $kontonr=$kortkonti[$b]\n");
				}
			}
		}
	}
	fclose($log);

	if (!in_array($kontonr, $kontoplan) && $art != 'PO' && !$webservice) {
		$tekst = "Kontonummer $kontonr findes ikke i kontoplanen for regnskabsaar $regnaar";
		return ($tekst);
		exit;
	}
	# if "$art=='PO' && $sum<br>"; # 20181127 rettet fra ($art=='PO' && $sum) da der ikke er nogen sum ved hævning af kontanter!!
	if ($art == 'PO') { #saa er det en kontantordre (POS) 
		$retur = $sum;
		$tmparray = array();
		$qtxt = "select box6 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$div_kort_kto = trim($r['box6']);
		$qtxt = "select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (!$konto_id) { #20140616
			$tmparray = explode(chr(9), $r['box2']);
			$kassekto = $tmparray[$kasse - 1];
			$kontonr = $kassekto;
		} #else
		$tmparray = explode(chr(9), $r['box3']);
		#		if (!$afd) $afd=$tmparray[$kasse-1]*1; # udkommenteret 20181128
		$tmparray = explode(chr(9), $r['box5']);
		$l_cardNames = explode(chr(9), strtolower($r['box5']));
		$korttyper = explode(chr(9), $r['box5']);
		$l_cartTypes = explode(chr(9), strtolower($r['box5']));
		$kortkonti = explode(chr(9), $r['box6']);
		$kortnavn = NULL;

		/*
					  if ($div_kort_kto) { #20140129
						  $i=count($korttyper); #20231210
						  $qtxt = "select distinct(betalingstype) as paymenttype from pos_betalinger, ordrer ";
						  $qtxt.= "where betalingstype != 'Kontant' and betalingstype != 'Konto' and betalingstype != '!' ";
						  $qtxt.= "and pos_betalinger.amount != 0 ";
						  $qtxt.= "and ordre_id = pos_betalinger.ordre_id and ordrer.status = 3";
						  $q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
						  while ($r = db_fetch_array($q)) {
							  if (!in_array(strtolower($r['paymenttype']),$l_cartTypes)) {
								  if ($div_kort_kto) {
									  $korttyper[$i] = $r['paymenttype'];
									  $kortkonti[$i] = $div_kort_kto;
									  $i++;
								  } else {
									  alert("Konto for $r[paymenttype] mangler");
									  return "Konto for $r[paymenttype] mangler";		
								  }
							  }
						  }
					  }
			  */
		if ($div_kort_kto) { #20140129
			for ($b = 0; $b < count($betaling); $b++) {
				if (
					!in_array(strtolower($betaling[$b]), $l_cardNames)
					&& $betaling[$b] != 'Kontant' && $betaling[$b] != 'Konto'
				) {
					$i = count($kortkonti);
					$korttyper[$i] = $betaling[$b];
					$l_cardNames[$i] = strtolower($betaling[$b]);
					$kortkonti[$i] = $div_kort_kto;
				}
			}
			for ($b = 0; $b < count($betaling); $b++) { #20150505
				if (strpos($betaling[$b], "|")) {
					list($betaling[$b], $kortnavn) = explode("|", $betaling[$b]);
				}
			}
			$i = count($korttyper);
			$korttyper[$i] = 'UnknownCard';
			$kortkonti[$i] = $div_kort_kto;
		}
		for ($x = 0; $x < count($kortkonti); $x++) { #20150505
			for ($b = 0; $b < count($betaling); $b++) {
				$cardVat = $cardVatPercent = $cardVatAccount = 0;
				if (strtolower($betaling[$b]) == strtolower($korttyper[$x])) { #20170816
					$cardPosted[$b] = true;
					$kontonr = $kortkonti[$x]; #20150507
					$qtxt = "select moms from kontoplan where kontonr='" . salesPostingSqlText($kontonr) . "' and regnskabsaar = '" . (int)$regnaar . "'";
					if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
						$kodenr = (int) substr($r['moms'], 1);
						$qtxt = "select box1,box2 from grupper where art = 'SM' ";
						$qtxt .= "and kode='S' and kodenr = '$kodenr' and fiscal_year = '$regnaar'";
						if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
							$cardVatAccount = $r['box1'];
							$cardVatPercent = $r['box2'];
						}
					}
					$debet = afrund($modtaget[$b], 2);
					if ($debet && $cardVatAccount && $cardVatPercent) {
						$cardVat = afrund($debet * $cardVatPercent / (100 + $cardVatPercent), 2);
						$debet -= $cardVat;
					}
					$kredit = '0';
					$d_kontrol = $d_kontrol + $debet;
					$k_kontrol = $k_kontrol + $kredit;
					$retur = $retur - $modtaget[$b];
					$sum = $sum - $modtaget[$b];
					if ($debet) {
						$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,debet,kredit,kladde_id,afd,logdate,logtime,";
						$qtxt .= "projekt,ansat,report_number,kasse_nr,moms,faktura,ordre_id) values ";
						$qtxt .= "('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','" . salesPostingSqlText($kontonr) . "','" . (float)$debet . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "','" . salesPostingSqlText($logtime) . "',";
						$qtxt .= "'$projekt[0]','$ansat','$reportNumber','$kasse','$cardVat',";
						(is_numeric($id)) ? $qtxt .= "'" . salesPostingSqlText($fakturanr) . "','" . (int)$id . "')" : $qtxt .= "'0','0')";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						$postedRows++;
						$qtxt = "update kontoplan set saldo=saldo+'" . (float)$debet . "' where kontonr='" . salesPostingSqlText($kontonr) . "' and regnskabsaar='" . (int)$regnaar . "'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
					if ($cardVat) {
						$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,debet,kredit,kladde_id,afd,logdate,logtime,";
						$qtxt .= "projekt,ansat,report_number,kasse_nr,moms,faktura,ordre_id) values ";
						$qtxt .= "('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','" . salesPostingSqlText($cardVatAccount) . "','" . (float)$cardVat . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "','" . salesPostingSqlText($logtime) . "',";
						$qtxt .= "'$projekt[0]','$ansat','$reportNumber','$kasse','0',";
						(is_numeric($id)) ? $qtxt .= "'" . salesPostingSqlText($fakturanr) . "','" . (int)$id . "')" : $qtxt .= "'0','0')";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						$postedRows++;
						$qtxt = "update kontoplan set saldo=saldo+'" . (float)$cardVat . "' where kontonr='" . salesPostingSqlText($cardVatAccount) . "' and regnskabsaar='" . (int)$regnaar . "'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
				}
			}
		}
		if (!$konto_id) {
			$kontonr = $kassekto; #20150518 (Ellers fortsætter den med at bogføre på samme kontonr) #20150521 
		}
	}
	$sum = afrund($sum, 3);
	if ($sum) {
		if ($sum > 0) {
			$debet = $sum;
			$kredit = '0';
		} else {
			$debet = '0';
			$kredit = $sum * -1;
		}
		$d_kontrol = $d_kontrol + salesPostingControlAmount($debet, $valutakurs);
		$k_kontrol = $k_kontrol + salesPostingControlAmount($kredit, $valutakurs);
		$kredit = salesPostingAmount($kredit, $valutakurs); # Omregning til DKR (MB-80: a foreign currency is rounded once)
		$debet = salesPostingAmount($debet, $valutakurs);
		$d_posted += $debet;
		$k_posted += $kredit;
		if (is_numeric($id)) {
			$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr) values ('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','" . salesPostingSqlText($kontonr) . "','" . salesPostingSqlText($fakturanr) . "','" . (float)$debet . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "','" . salesPostingSqlText($logtime) . "','$projekt[0]','" . (int)$ansat . "','" . (int)$id . "','" . (int)$kasse . "')";
		} else {
			$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr) values ('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','" . salesPostingSqlText($kontonr) . "','0','" . (float)$debet . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "','" . salesPostingSqlText($logtime) . "','$projekt[0]','" . (int)$ansat . "','0','" . (int)$kasse . "')";
		}
		fwrite($hmlog, __LINE__ . "  $qtxt\n");
		fclose($hmlog);
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$postedRows++;
		$tmp = $debet - $kredit;
		$qtxt = "update kontoplan set saldo=saldo+'" . (float)$tmp . "' where kontonr='" . salesPostingSqlText($kontonr) . "' and regnskabsaar='" . (int)$regnaar . "'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
	if ($valutakurs) {
		$maxdif = 2; #Der tillades 2 oeres afrundingsdiff
	}
	$p = 0;
	$projektliste = '';
	if (is_numeric($id)) {
		$tmp = "ordre_id = '" . $id . "'";
	} else {
		$idliste = explode(",", $id);
		$antal = count($idliste);
		$tmp = "(ordre_id = '" . $idliste[0] . "'";
		for ($x = 1; $x < $antal; $x++) {
			$tmp .= " or ordre_id = '" . $idliste[$x] . "'";
		}
		$tmp .= ")";
	}
	db_modify("update ordrelinjer set projekt='' where projekt is NULL and $tmp", __FILE__ . " linje " . __LINE__);
	# 20261125 MB-80: lines are grouped per revenue account AND VAT account (includes/salesPostingVat.php, shared with
	# forkontrolPosteringsbalance()). Before, a line on an account already seen with another VAT account was dropped.
	# The groups, projects and foreign-currency VAT (rounded to øre in the invoice currency before it is converted)
	# are exactly those checked before the first row, POS included; the lines are not read again. The open item's
	# project list comes from the same read as the revenue and VAT rows (Codex round 20), escaped once, in the
	# database's order and with the joining it had before MB-80 (Codex round 21), as the rows.
	$postingLines = $postingControl['postingLines'];
	$vatAllocations = $postingControl['vatAllocations'];
	$projektantal = count($postingControl['projects']);
	foreach ($postingControl['projects'] as $p => $project) {
		$projekt[$p] = salesPostingSqlText($project); # MB-80 (CodeRabbit): a project code with an apostrophe
	}
	foreach ($postingControl['projectList'] as $project) {
		$project = salesPostingSqlText($project);
		($projektliste) ? $projektliste .= "<br>" . $project : $projektliste = $project;
	}
	if ($projektliste && $openpost) {
		db_modify("update openpost set projekt='$projektliste' where id='$openpost_id'", __FILE__ . " linje " . __LINE__);
	}
	if ($valutakurs && $valutakurs != 100) {
		$maxdif = $maxdif + 2 * $postingLines['lines']; #Og yderligere 2 pr ordrelinje.
	}
	for ($t = 1; $t <= 2; $t++) {
		for ($p = 1; $p <= $projektantal; $p++) {
			$bogf_konto = $vat_account = $pris = $linjemoms = $postedVat = array();
			$y = 0;
			foreach ($postingLines['groups'][$t][$p] as $group) {
				$y++;
				$bogf_konto[$y] = $group['bogf_konto'];
				$vat_account[$y] = $group['vat_account'];
				$pris[$y] = $group['pris'];
				$linjemoms[$y] = $group['linjemoms'];
				$postedVat[$y] = ($t == 1 && $vatAllocations !== null) ? $vatAllocations[$p][$y] : null;
			}
			$ordrelinjer = $y;
			if ($indbetaling) {
				$ordrelinjer = 0;
			}
			for ($y = 1; $y <= $ordrelinjer; $y++) {
				if ($bogf_konto[$y] && ($pris[$y] || $linjemoms[$y])) { # MB-80: a group with net 0 still posts its VAT
					if ($pris[$y] > 0) {
						$kredit = $pris[$y];
						$debet = 0;
						$vat = $linjemoms[$y] * -1;
					} else {
						$kredit = 0;
						$debet = $pris[$y] * -1;
						$vat = $linjemoms[$y] * -1;
					}
					$rate = ($t == 1) ? $valutakurs : 0;
					$d_kontrol = $d_kontrol + salesPostingControlAmount($debet, $rate);
					$k_kontrol = $k_kontrol + salesPostingControlAmount($kredit, $rate);
					$kredit = salesPostingAmount($kredit, $rate); # Omregning til DKR.
					$debet = salesPostingAmount($debet, $rate);
					$d_posted += $debet;
					$k_posted += $kredit;
					if ($rate) {
						$vat = $vat * $rate / 100;
					}
					$vat = ($postedVat[$y] !== null) ? $postedVat[$y] * -1 : afrund($vat, 2);
					if ($pris[$y]) {
						# MB-80 (Codex round 27): this insert moved into the MB-80 block, so every value is cast or escaped
						# (projekt is escaped where it is set)
						$rowFaktura = is_numeric($id) ? salesPostingSqlText($fakturanr) : '0';
						$rowOrder = is_numeric($id) ? (int)$id : 0;
						$qtxt = "insert into transaktioner ";
						$qtxt .= "(bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,";
						$qtxt .= "projekt,ansat,ordre_id,kasse_nr,moms)";
						$qtxt .= " values ";
						$qtxt .= "('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','" . (int)$bogf_konto[$y] . "',";
						$qtxt .= "'$rowFaktura','" . (float)$debet . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "',";
						$qtxt .= "'" . salesPostingSqlText($logtime) . "','$projekt[$p]','" . (int)$ansat . "','$rowOrder','" . (int)$kasse . "'," . (float)$vat . ")";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						$postedRows++;
						$tmp = (float)$debet - (float)$kredit;
						$qtxt = "update kontoplan set saldo=saldo+'$tmp' where kontonr='" . (int)$bogf_konto[$y] . "' and regnskabsaar='" . (int)$regnaar . "'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
					if (($postedVat[$y] !== null) ? $postedVat[$y] != 0 : $linjemoms[$y]) {
						if (!$vat_account[$y]) {
							include_once(__DIR__ . '/stdFunc/findAccountVat.php');
							$vat_account[$y] = forkontrolPlainAccount(findAccountVat($bogf_konto[$y])); # MB-80: a plain account number only
						}
						if (!$vat_account[$y]) {
							# 20260914 CL/SZ SST-744: bail out before $d_kontrol/$k_kontrol are touched for this
							# line, so a VAT/account setup problem can never leave the control totals holding an
							# amount that was never actually posted anywhere.
							return ("Kontroller moms & momsopsætning: kontonr $bogf_konto[$y] har ingen momskode, men ordre $id har en linje med moms");
						}
						if ($postedVat[$y] !== null) { # already in the base currency, rounded
							$kredit = max(0, $postedVat[$y]);
							$debet = max(0, $postedVat[$y] * -1);
							$d_kontrol = $d_kontrol + $debet;
							$k_kontrol = $k_kontrol + $kredit;
						} else {
							if ($linjemoms[$y] > 0) {
								$kredit = $linjemoms[$y];
								$debet = 0;
							} else {
								$kredit = 0;
								$debet = $linjemoms[$y] * -1;
							}
							$d_kontrol = $d_kontrol + salesPostingControlAmount($debet, $rate);
							$k_kontrol = $k_kontrol + salesPostingControlAmount($kredit, $rate);
							$kredit = salesPostingAmount($kredit, $rate); # Omregning til DKR.
							$debet = salesPostingAmount($debet, $rate);
						}
						$d_posted += $debet;
						$k_posted += $kredit;
						# MB-80 (Codex round 29): the VAT row of the MB-80 block passes every value as a number or quoted text,
						# as the revenue row (projekt is escaped where it is set)
						# the account forkontrolVatAccounts() checked before writing: a stored line account (an integer, possibly
						# negative, in this year's kontoplan) or a plain account number found from the VAT code (Codex round 30)
						$rowAccount = (int)$vat_account[$y];
						$rowFaktura = is_numeric($id) ? salesPostingSqlText($fakturanr) : '0';
						$rowOrder = is_numeric($id) ? (int)$id : 0;
						$qtxt = "insert into transaktioner ";
						$qtxt .= "(bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id,afd,logdate,logtime,";
						$qtxt .= "projekt,ansat,ordre_id,kasse_nr,moms)";
						$qtxt .= " values ";
						$qtxt .= "('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','$rowAccount',";
						$qtxt .= "'$rowFaktura','" . (float)$debet . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "',";
						$qtxt .= "'" . salesPostingSqlText($logtime) . "','$projekt[$p]','" . (int)$ansat . "','$rowOrder','" . (int)$kasse . "',0)";
						if ($rowAccount == 1) {
							exit; # refused before writing by forkontrolVatAccounts() (MB-80); kept as master's last guard
						}
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						$postedRows++;
						$tmp = (float)$debet - (float)$kredit;
						$qtxt = "update kontoplan set saldo=saldo+'$tmp' where kontonr='$rowAccount' and regnskabsaar='" . (int)$regnaar . "'";
						db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					}
				} elseif ($pris[$y]) {
					$svar = "Fejl i kontoopsætning";
					if (!$webservice) {
						print "<BODY onLoad=\"javascript:alert('$svar')\">";
					} else {
						return ("$svar");
					}
					exit;
				}
			}
		}
	}
	$moms = afrund($moms, 2);
	$lineVatTotal = afrund($lineVatTotal, 2);
	while (count($vatAccount) && afrund($moms - $lineVatTotal, 2) >= 0.01) { #20190311 #20260824 Sawaneh JOB-056 count() da tom kontoliste ellers giver uendelig loekke
		for ($v = 0; $v < count($vatAccount); $v++) {
			if (afrund($moms - $lineVatTotal, 2) >= 0.01) {
				$vatAmount[$v] += 0.01;
				$lineVatTotal += 0.01;
				$moms = afrund($moms, 2);
				$lineVatTotal = afrund($lineVatTotal, 2);
			}
		}
	}
	while (count($vatAccount) && afrund($lineVatTotal - $moms, 2) >= 0.01) { #20190311 #20260824 Sawaneh JOB-056 count()
		for ($v = 0; $v < count($vatAccount); $v++) {
			if (afrund($lineVatTotal - $moms, 2) >= 0.01) {
				$vatAmount[$v] -= 0.01;
				$lineVatTotal -= 0.01;
				$moms = afrund($moms, 2);
				$lineVatTotal = afrund($lineVatTotal, 2);
			}
		}
	}
	if (abs($moms - $lineVatTotal) >= 0.01) {
		alert("Momsfejl $moms != $lineVatTotal");
		return ("Momsfejl $moms != $lineVatTotal");
		exit;
	}

	#xit;
#				$exVatAmount[$v]+=$lineTotal;
#				$vatAmount[$v]+=$lineVat;
#				$lineVatTotal+=$lineVat;
/*
		for ($v=0;$v<count($vatAccount);$v++) {
			if ($vatAmount[$v] > 0) {$kredit=$vatAmount[$v]; $debet='0';}
			else {$kredit='0'; $debet=$vatAmount[$v]*-1;}
			if ($valutakurs) {$kredit=afrund($kredit*$valutakurs/100,3);$debet=afrund($debet*$valutakurs/100,3);} # Omregning til DKR.
			$kredit=afrund($kredit,3);$debet=afrund($debet,3);
			$d_kontrol=$d_kontrol+$debet; $k_kontrol=$k_kontrol+$kredit;
			$diff=afrund($d_kontrol-$k_kontrol,3);
			$absdiff=abs($diff);
			if ($vatAmount[$v] && $valutakurs && $valutakurs!=100 && $absdiff>=0.01 && $absdiff<=0.05) {
				if ($debet > 0) {
					$debet=$debet+$diff;
					$d_kontrol=$d_kontrol+$diff;
				} elseif ($kredit > 0) {
					$kredit=$kredit+$diff;
					$k_kontrol=$k_kontrol+$diff;
				}
			}
			if ($debet || $kredit) { # 20190220
				if (is_numeric($id)) {
					$qtxt ="insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id,kasse_nr)";
					$qtxt.=" values ";
					$qtxt.="('0', '$transdate', '$beskrivelse', '$vatAccount[$v]', '$fakturanr', '$debet', '$kredit', '0', '$afd', '$logdate', '$logtime', '$projekt[0]', '$ansat', '$id','$kasse')";
				} else {
					$qtxt ="insert into transaktioner (bilag, transdate, beskrivelse, kontonr, faktura, debet, kredit, kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id,kasse_nr)";
					$qtxt.=" values ";
					$qtxt.="('0', '$transdate', '$beskrivelse', '$vatAccount[$v]', '0', '$debet', '$kredit', '0', '$afd', '$logdate', '$logtime', '$projekt[0]', '$ansat', '0','$kasse')";
				}
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
				$postedRows++;
				$tmp=$debet-$kredit;
				$qtxt="update kontoplan set saldo=saldo+'$tmp' where kontonr='$vatAccount[$v]' and regnskabsaar='$regnaar'";
				db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			}
		}
*/
	/*
						if ($momskode) {
							$query = db_select("select box1 from grupper where art='SM' and kodenr='$momskode'",__FILE__ . " linje " . __LINE__);
							$row = db_fetch_array($query);
							if ($box1=trim($row['box1'])) {# 20150522 
								if ($moms > 0) {$kredit=$moms; $debet='0';}
								else {$kredit='0'; $debet=$moms*-1;}
								if ($valutakurs) {$kredit=afrund($kredit*$valutakurs/100,3);$debet=afrund($debet*$valutakurs/100,3);} # Omregning til DKR.
								$kredit=afrund($kredit,3);$debet=afrund($debet,3);
								$d_kontrol=$d_kontrol+$debet; $k_kontrol=$k_kontrol+$kredit;
								$diff=afrund($d_kontrol-$k_kontrol,3);
								$absdiff=abs($diff);
								if ($moms && $valutakurs && $valutakurs!=100 && $absdiff>=0.01 && $absdiff<=0.05) {
									if ($debet > 0) {
										$debet=$debet+$diff;
										$d_kontrol=$d_kontrol+$diff;
									} elseif ($kredit > 0) {
										$kredit=$kredit+$diff;
										$k_kontrol=$k_kontrol+$diff;
									}
								}
								$moms=afrund($moms,2);
								if ($moms) {
									if (is_numeric($id)) {
										$qtxt="insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id,kasse_nr) values ('0', '$transdate', '$beskrivelse', '$box1', '$fakturanr', '$debet', '$kredit', '0', '$afd', '$logdate', '$logtime', '$projekt[0]', '$ansat', '$id','$kasse')";
									} else {
										$qtxt="insert into transaktioner (bilag, transdate, beskrivelse, kontonr, faktura, debet, kredit, kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id,kasse_nr) values ('0', '$transdate', '$beskrivelse', '$box1', '0', '$debet', '$kredit', '0', '$afd', '$logdate', '$logtime', '$projekt[0]', '$ansat', '0','$kasse')";
									}
									db_modify($qtxt,__FILE__ . " linje " . __LINE__);
									$postedRows++;
									$tmp=$debet-$kredit;
									$qtxt="update kontoplan set saldo=saldo+'$tmp' where kontonr='$box1' and regnskabsaar='$regnaar'";
									db_modify($qtxt,__FILE__ . " linje " . __LINE__);
								}
								$valutakurs=$valutakurs*1;
							} elseif ($moms) return ("Fejl i momsopsætning");
				 
						}
				*/
	if ($art == 'PO') {
		foreach ($zeroTotalPayments as list($b, $paid)) {
			if (afrund($paid, 2) && empty($cardPosted[$b]) && pos_payment_is_card($betaling[$b])) {
				$txt = findtekst('pos.posting.card_account_missing|Betalingen med %s kan ikke bogføres, da %s ikke har en konto under kortbetalinger. Salget er ikke afsluttet.', $sprog_id);
				return sprintf($txt, $betaling[$b], $betaling[$b]);
			}
		}
		$cardTotal = 0;
		$unpostedCard = '';
		for ($b = 0; $b < count($betaling); $b++) {
			if (!pos_payment_is_card($betaling[$b])) {
				continue;
			}
			$cardTotal += abs((float)$modtaget[$b]);
			if (afrund($modtaget[$b], 2) && empty($cardPosted[$b]) && !$unpostedCard) {
				$unpostedCard = $betaling[$b];
			}
		}
		if (afrund($cardTotal, 2) && !$postedRows) {
			if ($unpostedCard) {
				$txt = findtekst('pos.posting.card_account_missing|Betalingen med %s kan ikke bogføres, da %s ikke har en konto under kortbetalinger. Salget er ikke afsluttet.', $sprog_id);
				return sprintf($txt, $unpostedCard, $unpostedCard);
			}
			return findtekst('pos.posting.nothing_posted|Salget kunne ikke bogføres, da der ikke blev dannet nogen posteringer. Salget er ikke afsluttet.', $sprog_id);
		}
	}
	if (is_numeric($id)) {
		$tmp = "id = '" . $id . "'";
	} else {
		$idliste = explode(",", $id);
		$antal = count($idliste);
		$tmp = "(id = '" . $idliste[0] . "'";
		for ($x = 1; $x < $antal; $x++) {
			$tmp .= " or id = '" . $idliste[$x] . "'";
		}
		$tmp .= ")";
	}
	$tidspkt = date("H:i");
	$qtxt = "update ordrer set status='4',report_number='$reportNumber',valutakurs='" . (float)$valutakurs . "' where $tmp";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	if (is_numeric($id)) {
		$tmp = "ordre_id = '" . $id . "'";
	} else {
		$idliste = explode(",", $id);
		$antal = count($idliste);
		$tmp = "(ordre_id = '" . $idliste[0] . "'";
		for ($x = 1; $x < $antal; $x++) {
			$tmp .= " or ordre_id = '" . $idliste[$x] . "'";
		}
		$tmp .= ")";
	}
	$qtxt = "delete from ordrelinjer where $tmp and posnr < 0 "; #20260630
	$qtxt.= "and exists (select 1 from ordrelinjer ol_keep where ol_keep.ordre_id = ordrelinjer.ordre_id and ol_keep.posnr >= 0)";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$d_kontrol = afrund($d_kontrol, 2);
	$k_kontrol = afrund($k_kontrol, 2);
	if ($brugernavn == 'saldi') {
		echo __LINE__ . " $d_kontrol != $k_kontrol<br>";
	}

	# MB-80: the difference of the rounded control sides decides, as before (forkontrolPosteringsbalance() has
	# already refused an invoice it would refuse). Outside POS the amount booked is what is left between the posted rows.
	$diff = afrund($d_kontrol - $k_kontrol, 2);
	$postedDiff = ($art == 'PO') ? 0 : afrund($d_posted - $k_posted, 2);
	if ($diff || $postedDiff) {
		$bookDiff = ($art == 'PO') ? $diff : $postedDiff;
		$debet = 0;
		$kredit = 0;
		if ($bookDiff < 0) {
			$debet = $bookDiff * -1;
		} elseif ($bookDiff > 0) {
			$kredit = $bookDiff;
		}
		$debet = afrund($debet, 2);
		$kredit = afrund($kredit, 2);
		/*if ($brugernavn == 'saldi') {
				  echo __LINE__ . " Valuta $valuta - Diff $diff - D $debet K $kredit<br>";
				  #	exit;
			  }
			  if ($art == 'PO') { #20140628
				  $r = db_fetch_array(db_select("select box9 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__)); #20170826 +4 linjer
				  $diffkonti = explode(chr(9), $r['box9']);
				  $difkto = $diffkonti[$kasse - 1];
				  $maxdiff = 0.5;
				  /* 20170826
								   $r= db_fetch_array(db_select("select box1,box2 from grupper where grupper.art='OreDif'",__FILE__ . " linje " . __LINE__));
								   $difkto=$r['box2']*1;
								   $maxdif=$r['box1']*100;
						   *//*
				  if (!db_fetch_array(db_select("select id from kontoplan where kontonr='$difkto' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__))) {
					  return ("Kontonr $difkto (Øredifferencer) eksisterer ikke");
				  }
				  $diff = 0;

				  $q = db_select("select debet,kredit from transaktioner where beskrivelse='$beskrivelse' and logdate='$logdate' and logtime='$logtime' and kasse_nr='$kasse'", __FILE__ . " linje " . __LINE__);
				  while ($r = db_fetch_array($q)) {
					  $d = afrund($r['debet'], 2);
					  $k = afrund($r['kredit'], 2);
					  $diff += $d - $k;
				  }
				  if ($diff) {
					  if ($diff < 0)
						  $debet = $diff * -1;
					  else
						  $kredit = $diff;
					  $debet = afrund($debet, 2);
					  $kredit = afrund($kredit, 2);
					  $qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
					  $qtxt .= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
					  if (is_numeric($id)) {
						  $qtxt .= "('0','$transdate','$beskrivelse','$difkto','$fakturanr','$debet','$kredit',";
						  $qtxt .= "'0','$afd','$logdate','$logtime','$projekt[0]','$ansat','$id','$kasse','$reportNumber')";
					  } else {
						  $qtxt .= "('0','$transdate','$beskrivelse','$difkto','0','$debet','$kredit',";
						  $qtxt .= "'0','$afd','$logdate','$logtime','$projekt[0]','$ansat','0','$kasse','$reportNumber')";
					  }
					  $moms = afrund($moms, 2);
					  if ($moms) {
						  if (is_numeric($id)) {
							  $qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id,kasse_nr) values ('0', '$transdate', '$beskrivelse', '$box1', '$fakturanr', '$debet', '$kredit', '0', '$afd', '$logdate', '$logtime', '$projekt[0]', '$ansat', '$id','$kasse')";
						  } else {
							  $qtxt = "insert into transaktioner (bilag, transdate, beskrivelse, kontonr, faktura, debet, kredit, kladde_id, afd, logdate, logtime, projekt, ansat, ordre_id,kasse_nr) values ('0', '$transdate', '$beskrivelse', '$box1', '0', '$debet', '$kredit', '0', '$afd', '$logdate', '$logtime', '$projekt[0]', '$ansat', '0','$kasse')";
						  }
						  db_modify($qtxt, __FILE__ . " linje " . __LINE__);
						  $tmp = $debet - $kredit;
						  $qtxt = "update kontoplan set saldo=saldo+'$tmp' where kontonr='$box1' and regnskabsaar='$regnaar'";
						  db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					  }
					  $valutakurs = $valutakurs * 1;
				  } elseif ($moms)
					  return ("Fejl i momsopsætning");

			  }
			  if (is_numeric($id)) {
				  $tmp = "id = '" . $id . "'";
			  } else {
				  $idliste = explode(",", $id);
				  $antal = count($idliste);
				  $tmp = "(id = '" . $idliste[0] . "'";
				  for ($x = 1; $x < $antal; $x++)
					  $tmp .= " or id = '" . $idliste[$x] . "'";
				  $tmp .= ")";
			  }
			  $tidspkt = date("H:i");
			  $qtxt = "update ordrer set status='4',report_number='$reportNumber',valutakurs='$valutakurs' where $tmp";
			  db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			  if (is_numeric($id))
				  $tmp = "ordre_id = '" . $id . "'";
			  else {
				  $idliste = explode(",", $id);
				  $antal = count($idliste);
				  $tmp = "(ordre_id = '" . $idliste[0] . "'";
				  for ($x = 1; $x < $antal; $x++)
					  $tmp .= " or ordre_id = '" . $idliste[$x] . "'";
				  $tmp .= ")";
			  }
			  db_modify("delete from ordrelinjer where $tmp and posnr < 0", __FILE__ . " linje " . __LINE__);
			  $d_kontrol = afrund($d_kontrol, 2);
			  $k_kontrol = afrund($k_kontrol, 2);
			  if ($diff = afrund($d_kontrol - $k_kontrol, 2)) {
				  $debet = 0;
				  $kredit = 0;
				  if ($diff < 0)
					  $debet = $diff * -1;
				  else
					  $kredit = $diff;
				  $debet = afrund($debet, 2);
				  $kredit = afrund($kredit, 2);*/
		if ($art == 'PO') { #20140628
			$r = db_fetch_array(db_select("select box9 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__)); #20170826 +4 linjer
			$diffkonti = explode(chr(9), $r['box9']);
			$difkto = $diffkonti[$kasse - 1];
			$maxdiff = 0.5;
			/* 20170826
								$r= db_fetch_array(db_select("select box1,box2 from grupper where grupper.art='OreDif'",__FILE__ . " linje " . __LINE__));
								$difkto=$r['box2']*1;
								$maxdif=$r['box1']*100;
						*/
			if (!db_fetch_array(db_select("select id from kontoplan where kontonr='$difkto' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__))) {
				return ("Kontonr $difkto (Øredifferencer) eksisterer ikke");
			}
			$diff = 0;

			$q = db_select("select debet,kredit from transaktioner where beskrivelse='$beskrivelse' and logdate='$logdate' and logtime='$logtime' and kasse_nr='$kasse'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$d = afrund($r['debet'], 2);
				$k = afrund($r['kredit'], 2);
				$diff += $d - $k;
			}
			if ($diff) {
				if ($diff < 0) {
					$debet = $diff * -1;
				} else {
					$kredit = $diff;
				}
				$debet = afrund($debet, 2);
				$kredit = afrund($kredit, 2);
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt .= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				if (is_numeric($id)) {
					$qtxt .= "('0','$transdate','$beskrivelse','$difkto','$fakturanr','$debet','$kredit',";
					$qtxt .= "'0','$afd','$logdate','$logtime','$projekt[0]','$ansat','$id','$kasse','$reportNumber')";
				} else {
					$qtxt .= "('0','$transdate','$beskrivelse','$difkto','0','$debet','$kredit',";
					$qtxt .= "'0','$afd','$logdate','$logtime','$projekt[0]','$ansat','0','$kasse','$reportNumber')";
				}
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$tmp = $debet - $kredit;
				db_modify("update kontoplan set saldo=saldo+'$tmp' where kontonr='$difkto' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
			}
		} elseif (($valuta != $baseCurrency && abs($diff) <= $maxdif) || abs($diff) < 0.05) { #Der maa max vaere en afvigelse paa 1 oere pr ordrelinje m fremmed valuta;
			# MB-80: what is left between the posted rows goes on the currency or øre difference account that
			# forkontrolDifferenceAccount() found before anything was written; nothing is booked when they balance
			if ($debet || $kredit) {
				if ($differenceAccount === NULL) {
					$differenceAccount = forkontrolDifferenceAccount($valuta, $diff);
				}
				if ($differenceAccount['error']) {
					return ($differenceAccount['error']);
				}
				# Codex round 27: every value is cast or escaped here (projekt[0] is escaped where it is read)
				$account = forkontrolPlainAccount($differenceAccount['account']);
				$rowFaktura = is_numeric($id) ? salesPostingSqlText($fakturanr) : '0';
				$rowOrder = is_numeric($id) ? (int)$id : 0;
				$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
				$qtxt .= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
				$qtxt .= "('0','" . salesPostingSqlText($transdate) . "','" . salesPostingSqlText($beskrivelse) . "','$account','$rowFaktura',";
				$qtxt .= "'" . (float)$debet . "','" . (float)$kredit . "','0','" . (int)$afd . "','" . salesPostingSqlText($logdate) . "',";
				$qtxt .= "'" . salesPostingSqlText($logtime) . "','$projekt[0]','" . (int)$ansat . "','$rowOrder','" . (int)$kasse . "','" . (int)$reportNumber . "')";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$tmp = (float)$debet - (float)$kredit;
				db_modify("update kontoplan set saldo=saldo+'$tmp' where kontonr='$account' and regnskabsaar='" . (int)$regnaar . "'", __FILE__ . " linje " . __LINE__);
			}
		} else {
			$svar = "Der er konstateret en uoverensstemmelse i posteringssummen, ID $ordre_id ordre $ordrenr, d=$d_kontrol, k=$k_kontrol kontakt Saldi p&aring; telefon 4690 2208";
			/* if ($art=='PO') echo "$svar<br>"; */
			$message = $db . " | Uoverensstemmelse i posteringssum: ordre_id=$id, d=$d_kontrol, k=$k_kontrol | " . __FILE__ . " linje " . __LINE__ . " | " . $brugernavn . " " . date("Y-m-d H:i:s");
			$headers = 'From: fejl@saldi.dk' . "\r\n" . 'Reply-To: fejl@saldi.dk' . "\r\n" . 'X-Mailer: PHP/' . phpversion();
			mail('fejl@saldi.dk', 'SALDI Fejl', $message, $headers);
			return ("$svar"); #20130506
			exit;
		}
	}
	# 201701004 ->
	# MB-80 (Codex rounds 33-35): the description, date and time are quoted (an invoice number with an apostrophe), and
	# outside POS a single order checks only its own rows, which the posting has already balanced, so another
	# posting's rows with the same description, date, minute and till are not corrected. The rest, and POS and
	# day-end batches, as before MB-80 (the øre account used here for POS: SST-1090).
	$qtxt = "select debet,kredit from transaktioner where beskrivelse='" . salesPostingSqlText($beskrivelse) . "' and logdate='" . salesPostingSqlText($logdate) . "' and logtime='" . salesPostingSqlText($logtime) . "' and kasse_nr='" . (int)$kasse . "'";
	if ($art != 'PO' && is_numeric($id)) {
		$qtxt .= " and ordre_id='" . (int)$id . "'";
	}
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	$diff = 0;
	while ($r = db_fetch_array($q)) {
		$diff += afrund($r['debet'], 2) - afrund($r['kredit'], 2);
	}
	if ($diff = afrund($diff, 2)) {
		if ($diff > 0) {
			$debet = 0;
			$kredit = $diff;
		} else {
			$debet = $diff * -1;
			$kredit = 0;
		}
		if (!$difkto) {
			$r = db_fetch_array(db_select("select * from grupper where art = 'OreDif'", __FILE__ . " linje " . __LINE__));
			$difkto = $r['box2'];
			if (!$difkto) {
				return ('Manglende kontonummer til &oslash;redifferencer - Se indstillinger -> diverse -> &oslash;rediff');
			}
		}
		$qtxt = "insert into transaktioner (bilag,transdate,beskrivelse,kontonr,faktura,debet,kredit,";
		$qtxt .= "kladde_id,afd,logdate,logtime,projekt,ansat,ordre_id,kasse_nr,report_number) values ";
		$qtxt .= "('0','$transdate','$beskrivelse','$difkto','$fakturanr','$debet','$kredit'";
		$qtxt .= ",'0','$afd','$logdate','$logtime','$projekt[0]','$ansat',";
		(is_numeric($id)) ? $qtxt .= "'$id'," : $qtxt .= "'0',";
		$qtxt .= "'$kasse','$reportNumber')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$tmp = $debet - $kredit;
		db_modify("update kontoplan set saldo=saldo+'$tmp' where kontonr='$difkto' and regnskabsaar='$regnaar'", __FILE__ . " linje " . __LINE__);
	}
	# <- 201701004
	if ($konto_id) {
		$r = db_fetch_array(db_select("select sum(amount) as amount from openpost where udlignet!='1' and konto_id = '$konto_id'", __FILE__ . " linje " . __LINE__));
		$saldo = (float)$r['amount'];
		db_modify("update adresser set saldo='$saldo' where id='$konto_id'", __FILE__ . " linje " . __LINE__);
	}
	if ($title != "Massefakturering" && !$webservice && $art != 'PO') {
		genberegn($regnaar);
	}
	#xit;
	return ($svar);
} # endfunc bogfor_nu

######################################################################################################################################
function stamkunder($art, $sort, $fokus, $id, $kontonr, $firmanavn, $addr1, $addr2, $postnr, $bynavn, $kontakt, $sum)
{
	$stil = "STYLE=\"
		display: table-cell;
		moz-border-radius:10px;
		-webkit-border-radius:10px;
		width:109px;
		height:64px;
		text-align:center;
		vertical-align:middle;
		font-size:14px; 
		border: 1px solid ##BEBCCE;
		white-space: normal;
		background-color:";

	$x = 0;
	$linje = 0;
	$linjer = 10;
	$kolonner = 12;
	$start = 0;
	$firmanavn = $konto_id = array();
	if (isset($_GET['stamkunder']))
		$start = $_GET['stamkunder'];
	$qtxt = "select * from adresser where lukket!='on' and art ='D' and kreditmax >= '1' and betalingsdage >= '1' order by firmanavn";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$konto_id[$x] = $r['id'];
		$kontonr[$x] = $r['kontonr'];
		$firmanavn[$x] = $r['firmanavn'];
		$kreditmax[$x] = $r['kreditmax'];
		if ($r['betalingsdage'] == 0)
			$kreditmax[$x] = 0;
		$f1[$x] = strtolower(substr($firmanavn[$x], 0, 1));
		$r2 = db_fetch_array(db_select("select sum(amount) as saldo from openpost where konto_id='$konto_id[$x]'", __FILE__ . " linje " . __LINE__));
		$saldo[$x] = (int)$r2['saldo'];
		$x++;
	}

	$href = "pos_ordre.php";
	$find = "";
	$fokus = "kontonr";

	# and (betalingsdage > '0' or betalingsbet='Lb. md.')
	$style = $stil . "$bgcolor\"";
	$kontantknap = "<input type=\"button\" $style onclick=\"window.location.href='$href?fokus=$fokus&id=$id&konto_id=slet'\" value=\"Kontantkunde\">";

	print "<table border=\"0\" width=\"100%\"><tbody>";
	for ($x = $start; $x < count($konto_id); $x++) {
		if ($linje == 0 && $y == $kolonner) {
			print "<td>$kontantknap</td>";
			print "</tr><tr>";
			$linje++;
			if ($linje == $linjer)
				break 1;
			$y = 0;
		}
		if ($y >= $kolonner) {
			print "</tr><tr>";
			$y = 0;
		} elseif ($y && $y < $kolonner && $f1[$x] && $f1[$x] != $f1[$x - 1]) {
			if ($linje == 0) {
				for ($i = $y + 1; $i < $kolonner; $i++)
					print "<td style=\"width:110px\"></td>";
				print "<td>$kontantknap</td>";
			}
			if ($linje == $linjer - 1) {
				for ($i = $y + 1; $i < $kolonner; $i++)
					print "<td></td>";
				print "</tr><tr><td>";
				for ($i = 1; $i < $kolonner; $i++)
					print "</td><td>";
				$style = $stil . "yellow\"";
				$style = $stil . "yellow\"";
				print "<input type=\"button\" $style onclick=\"window.location.href='$href?fokus=$fokus&id=$id&stamkunder=$x'\" value=\"Næste side\">";
				print "</td>";
			}
			print "</tr><tr>";
			$linje++;
			if ($linje == $linjer) {
				#			print "<td>";
#			$style=$stil."yellow\"";
#			$tmp=0; #$x-($linjer*2);
#			print "<input type=\"button\" $style onclick=\"window.location.href='$href?fokus=$fokus&id=$id&stamkunder=$tmp'\" value=\"Forrige side\">";
#			print "</td>";
				break 1;
			}
			$y = 0;
			if ($y >= $kolonner) {
				if ($linje == $linjer - 1) {
					for ($i = $y + 1; $i < $kolonner; $i++)
						print "<td></td>";
					print "</tr><tr><td>";
					for ($i = 0; $i < $kolonner; $i++)
						print "</td><td>";
					$style = $stil . "yellow\"";
					print "<input type=\"button\" $style onclick=\"window.location.href='$href?fokus=$fokus&id=$id&stamkunder=$x'\" value=\"Næste side\">";
					print "</td>";
				}
				print "</tr><tr>";
				$linje++;
				if ($linje == $linjer) {
					#				if ($stamkunder) {
#					$style=$stil."yellow\"";
#					$tmp=0;
#					print "</td>";
#				}
					break 1;
				}
				$y = 0;
			}
		}
		$y++;
		($saldo[$x] > 0) ? $bgcolor = 'FF0000' : $bgcolor = '0000FF';
		$style = $stil . "$bgcolor; color: #fff\"";
		#	$firmanavn[$x]=str_replace("<br>"," \n ",$firmanavn[$x]);
		while (strlen($firmanavn[$x]) < 12)
			$firmanavn[$x] = " " . $firmanavn[$x] . " ";
		print "<td title=\"Kreditmax:" . dkdecimal($kreditmax[$x], 2) . " Saldo: " . dkdecimal($saldo[$x], 2) . "\">";
		print "<input type=\"button\" $style onclick=\"window.location.href='$href?fokus=$fokus&id=$id&konto_id=$konto_id[$x]'\"";
		print " value=\"$firmanavn[$x]" . dkdecimal($saldo[$x], 0) . "/" . dkdecimal($kreditmax[$x], 0) . "\">";
		print "</td>";
	}
	print "</tr>";
	if ($start) {
		print "<tr><td>";
		$style = $stil . "yellow\"";
		$tmp = 0;
		print "<input type=\"button\" $style onclick=\"window.location.href='$href?fokus=$fokus&id=$id&stamkunder=$tmp'\" value=\"Forrige side\">";
		print "</td></tr>";
	}
	print "</tbody></table>";
	exit;
} # endfunc stamkunder
######################################################################################################################################
function kontoudtog($id)
{
	global $db_id;
	global $printserver, $regnaar;
	global $db_encode;

	$r = db_fetch_array(db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	$k_konto_id = $r['konto_id'];
	$k_kontonr = $r['kontonr'];
	$k_firmanavn = $r['firmanavn'];
	$k_addr1 = $r['addr1'];
	$k_addr2 = $r['addr2'];
	$k_postnr = $r['postnr'];
	$k_k_bynavn = $r['bynavn'];
	$k_tlf = $r['tlf'];
	$k_cvrnr = $r['cvrnr'];

	$r = db_fetch_array(db_select("select * from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	$printer_ip = explode(chr(9), $r['box3']);
	$tmp = $kasse - 1;
	$printserver = $printer_ip[$tmp];
	if (!$printserver)
		$printserver = 'localhost';

	$x = 0;
	$q = db_select("select faktnr,amount,uxtid from openpost where konto_id='$k_konto_id' order by uxtid", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$faktnr[$x] = $r['faktnr'];
		$amount[$x] = $r['amount'];
		$uxtid[$x] = $r['uxtid'];
		$sum += $amount[$x];
		if ($sum)
			$x++;
		else
			$x = 0;
	}
	$antal = $x;

	include("../includes/ConvertCharset.class.php");
	if ($db_encode == "UTF8")
		$FromCharset = "UTF-8";
	else
		$FromCharset = "iso-8859-15";
	$ToCharset = "cp865";
	$convert = new ConvertCharset();

	$pfnavn = "../temp/" . $db . "/" . $bruger_id . ".txt";
	$fp = fopen("$pfnavn", "w");
	$r = db_fetch_array(db_select("select * from adresser where art = 'S'", __FILE__ . " linje " . __LINE__));
	$firmanavn = $r['firmanavn'];
	$addr1 = $r['addr1'];
	$addr2 = $r['addr2'];
	$postnr = $r['postnr'];
	$bynavn = $r['bynavn'];
	$tlf = $r['tlf'];
	$cvrnr = $r['cvrnr'];
	$belob = "beløb";
	if ($firmanavn)
		$firmanavn = $convert->Convert($firmanavn, $FromCharset, $ToCharset);
	if ($addr1)
		$addr1 = $convert->Convert($addr1, $FromCharset, $ToCharset);
	if ($addr2)
		$addr2 = $convert->Convert($addr2, $FromCharset, $ToCharset);
	if ($bynavn)
		$bynavn = $convert->Convert($bynavn, $FromCharset, $ToCharset);
	if ($tlf)
		$tlf = $convert->Convert($tlf, $FromCharset, $ToCharset);
	if ($cvrnr)
		$cvrnr = $convert->Convert($cvrnr, $FromCharset, $ToCharset);
	if ($belob)
		$belob = $convert->Convert($belob, $FromCharset, $ToCharset);

	if ($k_firmanavn)
		$k_firmanavn = $convert->Convert($k_firmanavn, $FromCharset, $ToCharset);
	if ($k_addr1)
		$k_addr1 = $convert->Convert($k_addr1, $FromCharset, $ToCharset);
	if ($k_addr2)
		$k_addr2 = $convert->Convert($k_addr2, $FromCharset, $ToCharset);
	if ($k_bynavn)
		$k_bynavn = $convert->Convert($k_bynavn, $FromCharset, $ToCharset);
	if ($k_tlf)
		$k_tlf = $convert->Convert($k_tlf, $FromCharset, $ToCharset);
	if ($k_cvrnr)
		$k_cvrnr = $convert->Convert($k_cvrnr, $FromCharset, $ToCharset);

	if (file_exists("../debitor/pos_print/kontoprint_$db_id.php"))
		include("../debitor/pos_print/kontoprint_$db_id.php");
	else {
		if ($k_kontonr)
			$bon = "$k_kontonr\n";
		if ($k_firmanavn)
			$bon .= "$k_firmanavn\n";
		if ($k_addr1)
			$bon .= "$k_addr1\n";
		if ($k_postnr)
			$bon .= "$k_postnr $k_bynavn\n";
		if ($k_tlf)
			$bon .= "Tlf.: $k_tlf\n";
		if ($k_cvrnr)
			$bon .= "CVR.: $k_cvrnr\n";
		$bon .= "\n\n";
		$bon .= "Dato  Kl.      Bon             $belob       Saldo\n";
		$bon .= "------------------------------------------------\n";
		$saldo = 0;
		for ($x = 0; $x < $antal; $x++) {
			$dkdato = date("d-m-y H:i", $uxtid[$x]);
			$saldo += $amount[$x];
			$dkamount = dkdecimal($amount[$x], 2);
			$dksaldo = dkdecimal($saldo, 2);
			while (strlen($faktnr[$x]) < 10)
				$faktnr[$x] .= " ";
			while (strlen($dkamount) < 10)
				$dkamount = " " . $dkamount;
			while (strlen($dksaldo) < 10)
				$dksaldo = " " . $dksaldo;
			$bon .= "$dkdato $faktnr[$x] $dkamount $dksaldo\n";
		}
		$bon .= "------------------------------------------------\n";
		$bon .= "------------------------------------------------\n";
		$bon .= "$firmanavn\n\n";
		$bon .= "$addr1\n";
		$bon .= "$postnr $bynavn\n";
		$bon .= "Tlf.: $tlf\n";
		$bon .= "CVR.: $cvrnr\n";
		$bon .= "\n\n";
		$bon = urlencode($bon);
		if (!$printserver || $printserver == 'box') {
			$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
			if ($fp = fopen($filnavn, 'r')) {
				$printserver = trim(fgets($fp));
				fclose($fp);
			}
		}
		($fakturanr) ? $skuffe = 1 : $skuffe = 0;

		$url = "://" . $_SERVER['SERVER_NAME'] .= $_SERVER['PHP_SELF'];
		$url = str_replace("/debitor/pos_ordre.php", "", $url);
		if ($_SERVER['HTTPS'])
			$url = "s" . $url;
		$url = "http" . $url;
		$returside = $url . "/debitor/pos_ordre.php";

		print "<meta http-equiv=\"refresh\" content=\"0;URL=".($printserver == 'android' ? "saldiprint://" : "http://$printserver")."/saldiprint.php?printfil=$tmp&url=$url&bruger_id=$bruger_id&bon=$bon&bonantal=$bonantal&id=$id&skuffe=$skuffe&returside=$returside\">\n";
		exit;

	}
}
######################################################################################################################################

	include_once(__DIR__ . '/orderFuncIncludes/accountLookup.php');

######################################################################################################################################
function ansatopslag($sort, $fokus, $id)
{
	global $bgcolor;
	global $bgcolor5;

	global $menu;

	$txt402 = findtekst(402, $sprog_id); // E-mail
	$txt646 = findtekst(646, $sprog_id); // Navn


	if ($menu == 'T') {
		include_once '../includes/top_menu.php';
	} else {

	}

	if (!$id)
		$id = '0';
	$query = db_select("select konto_id from ordrer where id = $id", __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	$konto_id = $row['konto_id'];

	$fokus = $fokus . "&konto_id=" . $konto_id;

	sidehoved($id, "ordre.php", "../debitor/ansatte.php", $fokus, "Debitorordre $id", __FILE__ . " linje " . __LINE__);
	print "<table class='dataTable' cellpadding=\"1\" cellspacing=\"1\" border=\"0	\" width=\"100%\" valign = \"top\">";
	print "<tbody><tr>";
	print "<td><b><a href=ordre.php?sort=navn&funktion=ansatOpslag&fokus=$fokus&id=$id>$txt646</b></td>";
	print "<td><b><a href=ordre.php?sort=tlf&funktion=ansatOpslag&fokus=$fokus&id=$id>Lokal</b></td>";
	print "<td><b><a href=ordre.php?sort=mobil&funktion=ansatOpslag&fokus=$fokus&id=$id>Mobil</b></td>";
	print "<td><b><a href=ordre.php?sort=email&funktion=ansatOpslag&fokus=$fokus&id=$id>$txt402</b></td>";
	print " </tr>\n";


	$sort = $_GET['sort'];
	if (!$sort) {
		$sort = navn;
	}

	if (!$id) {
		exit;
	}
	$query = db_select("select * from ansatte where konto_id = $konto_id order by $sort", __FILE__ . " linje " . __LINE__);
	while ($row = db_fetch_array($query)) {
		if ($linjebg != $bgcolor) {
			$linjebg = $bgcolor;
			$color = '#000000';
		} else {
			$linjebg = $bgcolor5;
			$color = '#000000';
		}
		print "<tr bgcolor=\"$linjebg\">";
		print "<td><a href='ordre.php?fokus=$fokus&id=$id&kontakt=$row[navn]'>$row[navn]</a></td>";
		print "<td> $row[tlf]</td>";
		print "<td> $row[mobil]</td>";
		print "<td> $row[email]</td>";
		print "</tr>\n";
	}
	print "</tbody></table></td></tr></tbody></table>";

	if ($menu == 'T') {
		include_once '../includes/topmenu/footer.php';
	} else {
		include_once '../includes/oldDesign/footer.php';
	}
	exit;
}
######################################################################################################################################
function opret_ordrelinje($id, $vare_id, $varenr, $antal, $beskrivelse, $pris, $rabat_ny, $procent, $art, $momsfri, $posnr, $linje_id, $incl_moms, $kdo, $rabatart, $kopi, $saet, $fast_db, $lev_varenr, $lager, $linje)
{ #20140426

	if (!$id)
		return ("missing ordre ID");
	global $afd, $barcodeNew;
	global $db, $db_skriv_id;
	global $folger, $formularsprog; #20200109
	global $kundedisplay;
	global $momssats;
	global $procentfakt;
	global $regnaar;
	global $sprog_id, $status;
	global $tilfravalgNy;
	global $vis_saet;
	global $webservice;
	global $voucherNumber;

	if (file_exists("../temp/$db/pos$id.txt"))
		unlink("../temp/$db/pos$id.txt");

	if (isset($_POST['timestamp']) && $_POST['timestamp']) { #20240924
		$timestamp = $_POST['timestamp'] . "|" . $varenr;
		$fn = "../temp/$db/timestamp" . $bruger_id . ".txt";
		$preTimestamp = file_get_contents($fn);
		if ($timestamp == $preTimestamp) {
			return;
			exit;
		} else {
			file_put_contents($fn, $timestamp);
		}
	}

	if (isset($_SESSION['varenr_ny']) && $_SESSION['varenr_ny']) {
		if ($varenr == $barcodeNew)
			$varenr = $_SESSION['varenr_ny'];
		unset($_SESSION["varenr_ny"]);
	}

	if ($tilfravalgNy && !strpos($tilfravalgNy, chr(9))) {
		if (is_numeric($tilfravalgNy)) { # don't use is_int - returns false ???
			$qtxt = "select id from varer where id = '$tilfravalgNy'";
			if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
				$tilfravalgNy = '';
		} else
			$tilfravalgNy = '';
	}
	if (!is_numeric($saet))
		$saet = 0;
	if ($procent == '')
		$procent = 100;
	if (!is_numeric($fast_db))
		$fast_db = 0;
	if (!is_numeric($rabat_ny))
		$rabat_ny = 0;
	$b2b = $debitorgruppe = $debitorrabatgruppe = $omkunde = $valutakurs = 0;
	if (!$afd)
		$afd = 0;
	$dd = date("Y-m-d");
	$tt = date("H:i:s");
	#	if (!is_numeric($pris)) $pris=0; #20130903 - fjernet 20140124

	if ($pris && $pris > 99999999) {
		return ("Ulovlig v&aelig;rdi i prisfelt");
	}
	#fwrite ($log, __line__." Regnaar $regnaar\n");
	if (!$regnaar) {
		$year = date("Y");
		$month = date("m");
		$del1 = "(box1<='$month' and box2<='$year' and box3>='$month' and box4>='$year')";
		$del2 = "(box1<='$month' and box2<='$year' and box3<'$month' and box4>'$year')";
		$del3 = "(box1>'$month' and box2<'$year' and box3>='$month' and box4>='$year')";
		$qtxt = "select kodenr from grupper where art='RA' and ($del1 or $del2 or $del3)"; #20190318
		#fwrite ($log, __line__." $qtxt\n");
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$regnaar = $r['kodenr'] * 1;
			#fwrite ($log, __line__." Regnaar $regnaar\n");
		} elseif ($r = db_fetch_array(db_select("select max(kodenr) as kodenr from grupper where art='RA'", __FILE__ . " linje " . __LINE__))) {
			$regnaar = $r['kodenr'] * 1;
		} else
			$regnaar = 1;
	}
	$qtxt = "select ordrer.art as art,ordrer.status as status,ordrer.valutakurs as valutakurs,ordrer.afd as afd, ";
	$qtxt .= "adresser.gruppe as debitorgruppe,adresser.rabatgruppe as debitorrabatgruppe from ";
	$qtxt .= "adresser,ordrer where ordrer.id='$id'and adresser.id=ordrer.konto_id";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$debitorgruppe = $r['debitorgruppe'];
		$debitorrabatgruppe = $r['debitorrabatgruppe'];
		$valutakurs = $r['valutakurs'];
		$status = $r['status'];
		if (!$afd && $r['afd'])
			$afd = $r['afd'];
	}
	if (!$lager) {
		if ($afd) {
			$r = db_fetch_array(db_select("select box1 from grupper where kodenr='$afd' and art = 'AFD'", __FILE__ . " linje " . __LINE__));
			$lager = $r['box1'];
			if (!$lager) {
				$r = db_fetch_array(db_select("select kodenr from grupper where box1='$afd' and art = 'LG'", __FILE__ . " linje " . __LINE__));
				$lager = $r['kodenr'] * 1;
			}
		} else
			$lager = 0;
	}

	#20260306 Stock was always set to 0 !!
	#if (!$varenr || trim($varenr) === '') $lager = 0;
	$lager = (int)$lager;

	if (!$art)
		$art = $r['art']; #20140424b
	if ($status >= 3) { #20131015
		return ("Der kan ikke tilføjes linjer i en bogført ordre");
		exit;
	}
	$qtxt = "select box8,box9 from grupper where kodenr='$debitorgruppe' and art = 'DG' and fiscal_year = '$regnaar'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$b2b = $r['box8'];
		$omkunde = $r['box9'];
	}
	$varenr = db_escape_string($varenr);
	$varenr_low = strtolower($varenr);
	$varenr_up = strtoupper($varenr);

	$variant_varer = array(); //20181223
	$x = 0;
	$qtxt = "SELECT distinct(vare_id) FROM variant_varer";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$variant_varer[$x] = $r['vare_id'];
		$x++;
	}

	$qtxt = "SELECT id, vare_id, variant_type, variant_salgspris FROM variant_varer WHERE upper(variant_stregkode) = '$varenr_up'";
	if (strlen($varenr) == 12 && is_numeric($varenr)) {
		$qtxt .= " or variant_stregkode='0$varenr'";
	}

	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$vare_id = $r['vare_id'];
		$variant_id = $r['id'];
		$variant_type = $r['variant_type'];
		$variantPrice = (float) $r['variant_salgspris'];
		$variant_type_array = explode(chr(9), $variant_type);
		$variant_descriptions = array();

		// Get description for each variant type
		foreach ($variant_type_array as $type_id) {
			// Skip empty values
			if (empty($type_id))
				continue;

			$qtxt = "SELECT beskrivelse FROM variant_typer WHERE id = '$type_id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

			// Add description to array if found
			if ($r && isset($r['beskrivelse'])) {
				$variant_descriptions[] = $r['beskrivelse'];
			}
		}

		$variantText = implode(' ', $variant_descriptions);

	} else {
		$variant_id = 0;
		$variant_type = $variantText = NULL;
		$variantPrice = 0.0;
	}

	$qtxt = NULL;
	if (isset($vare_id) && $vare_id)
		$qtxt = "select * from varer where id='$vare_id'";
	elseif ($varenr) {
		$qtxt = "select * from varer where varenr = '$varenr' ";
		$qtxt.= "or varenr_alias = '$varenr'";
		if (!db_fetch_array(db_select("$qtxt", __FILE__ . " linje " . __LINE__))) {
			$qtxt.= "or lower(varenr) = '$varenr_low' or upper(varenr) = '$varenr_up' ";
			$qtxt.= "or lower(varenr_alias) = '$varenr_low' or upper(varenr_alias) = '$varenr_up' or varenr_alias LIKE '$varenr'";
			$qtxt .= "or varenr LIKE '%$varenr%' or lower(stregkode) = '$varenr_low' or upper(stregkode) = '$varenr_up' ";
			$qtxt .= "or stregkode LIKE '$varenr'";
		}
		if (strlen($varenr) == 12 && is_numeric($varenr)) {
			$qtxt .= " or stregkode='0$varenr'";
		}
	} elseif ($id && $beskrivelse && $posnr) {
		$qtxt = "insert into ordrelinjer ";
		$qtxt.= "(ordre_id,vare_id,varenr,enhed,beskrivelse,antal,rabat,rabatart,procent,m_rabat,pris,kostpris,momsfri,momssats,";
		$qtxt.= "posnr,projekt,folgevare,rabatgruppe,bogf_konto,kred_linje_id,kdo,serienr,variant_id,leveres,samlevare,omvbet,";
		$qtxt.= "saet,fast_db,tilfravalg,lager) values ";
		$qtxt.= "('$id','0','','','$beskrivelse','0','0','','100','0','0','0','','0','$posnr','0','0','0','0','0','','','0','0',";
		$qtxt.= "'','$omvbet','$saet','$fast_db','',$lager)";
		fwrite($log, __linr__ . " $qtxt\n");
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$qtxt = NULL;
	} else {
		return ("Manglende varenr eller beskrivelse");
		exit;
	}

	#	fwrite($log,__line__." Pris $pris\n");
	if ($qtxt && $r = db_fetch_array(db_select("$qtxt", __FILE__ . " linje " . __LINE__))) {
		$vare_id = $r['id'];
		$varenr = db_escape_string($r['varenr']);
		$enhed = db_escape_string($r['enhed']);
		$folgevare = (int) $r['folgevare'];
		$productPrice = $r['salgspris'];
		$productCost = $r['kostpris'];
		$campaignCost = $r['campaign_cost'];
		$rabatgruppe = $r['rabatgruppe'];
		$varegruppe = (int) $r['gruppe'];
		$samlevare = $r['samlevare'];
		$varerabatgruppe = $r['dvrg'] * 1;
		if (!$pris && $b2b)
			$pris = $r['tier_price'] * 1;
		$specialType = $r['specialtype'];
		$special_price = $r['special_price'] * 1;
		$special_from_date = $r['special_from_date'];
		$special_to_date = $r['special_to_date'];
		$special_from_time = $r['special_from_time'];
		$special_to_time = $r['special_to_time'];
		$serienr = $r['serienr'];
		$beholdning = ($r['beholdning']) * 1;
		(strpos($r['m_antal'], ';')) ? list($m_antal, $temp) = explode(";", $r['m_antal'], 2) : $m_antal = $r['m_antal'];
		$m_antal = trim($m_antal);
		if (!is_numeric($m_antal))
			$m_antal = 0;
		// SST-959 A variant's own price, as the quick search shows it, takes the item's place. 0 is no price:
		// the webshop sync creates variants with variant_salgspris 0 when the shop sends none. Not on an item
		// with a quantity discount: m_rabat() only discounts lines at the item's price, so the line would lose it.
		if ($variant_id && $variantPrice > 0 && !$m_antal) {
			$productPrice = $variantPrice;
		}
		if (!$varegruppe) {
			return ("Varenr $varenr er ikke tilknyttet en varegruppe!");
		}
		if (!$variant_id && in_array($vare_id, $variant_varer)) { //20181223
			return ('Brug stregkode ved variant_varer');
			exit;
		}
		if ($folgevare) {
			$qtxt = "select varenr from varer where id='$folgevare'";
			if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
				$folgevare = 0;
		}
		if (!$beskrivelse) {
			$beskrivelse = db_escape_string(trim($r['beskrivelse']));
			if ($formularsprog) {
				$r2 = db_fetch_array(db_select("select kodenr from grupper where art='VSPR' and box1 = '$formularsprog'", __FILE__ . " linje " . __LINE__));
				$kodenr = $r2['kodenr'] * 1;
				$r2 = db_fetch_array(db_select("select tekst from varetekster where sprog_id='$kodenr' and vare_id='$vare_id'", __FILE__ . " linje " . __LINE__));
				if ($r2['tekst'])
					$beskrivelse = db_escape_string($r2['tekst']);
			}
		}
		#		if (!$posnr && $art!='PO' && $r2=db_fetch_array(db_select("select max(posnr) as posnr from ordrelinjer where ordre_id = '$id'",__FILE__ . " linje " . __LINE__))) {
		if (!$posnr && $r2 = db_fetch_array(db_select("select max(posnr) as posnr from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__))) {
			$posnr = $r2['posnr'] + 1;
		} elseif (!$posnr)
			$posnr = 1;
		$qtxt = "select box4,box6,box7,box8 from grupper ";
		$qtxt .= "where art = 'VG' and kodenr = '$varegruppe' and fiscal_year = '$regnaar'";
		if (!$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$alerttekst = findtekst(320, $sprog_id) . " $varenr " . findtekst(321, $sprog_id);
			return ("$alerttekst");
		}
		$bogfkto = $r2['box4'];
		$omvare = $r2['box6'];
		if (!$momsfri)
			$momsfri = $r2['box7']; #20170207
		$lagerfort = $r2['box8'];
		if (!$bogfkto) {
			$alerttekst = findtekst(319, $sprog_id) . " " . $varegruppe . "!";
			print "<BODY onLoad=\"javascript:alert('$alerttekst')\">";
			return ("$alerttekst");
		}
		if ($bogfkto && !$momsfri) {
			$qtxt = "select var_value from settings where var_name = 'maxDepVatRate_" . $afd . "'"; #20241228
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$qtxt = "select box1,box2 from grupper where fiscal_year = '$regnaar' and kodenr = '$afd' and art = 'SM'";
				if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
					if ($r['box1'])
						$vatAccount = (int) $r['box1'];
					if ($r['box2'])
						$varemomssats = (float) $r['box2'];
				}
			} else {
				$qtxt = "select moms from kontoplan where kontonr = '$bogfkto' and regnskabsaar = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($tmp = (int) substr($r['moms'], 1)) {
					$qtxt = "select box1,box2 from grupper where art = 'SM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if ($r['box1'])
						$vatAccount = (int) $r['box1'];
					if ($r['box2'])
						$varemomssats = (float) $r['box2'];
				} else {
					$varemomssats = $momssats;
					$vatAccount = 0;
				}
			}
		} else {
			$varemomssats = 0;
			$vatAccount = 0;
		}
		$SpecialPeriod = 0;

		if (
			($special_from_date < $dd || ($special_from_date == $dd && $special_from_time <= $tt)) &&
			($special_to_date > $dd || ($special_to_date == $dd && $special_to_time >= $tt))
		)
			$SpecialPeriod = 1;
		if ($SpecialPeriod && $special_price && $specialType == 'percent') {
			if ($rabat_ny == 0)
				$rabat_ny = $special_price;
			$special_price = 0;
		}
		if (!$pris) {
			$ugedag = date('N');
			$uxtid = date("U");
			$tidspkt = date("H:i:s");
			$qtxt = "select salgspris,kostpris from varetilbud where vare_id='$vare_id' and ugedag='$ugedag' ";
			$qtxt .= "and startdag<='$uxtid' and slutdag >='$uxtid' and starttid <='$tidspkt' and sluttid >='$tidspkt'";
			if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$pris = $r2['salgspris'];
				$kostpris = $r2['kostpris'];
			} elseif ($SpecialPeriod && $special_price) {# 20161114
				$pris = $special_price;
				$kostpris = $campaignCost * 1;
			} else {
				if ($pris != '0')
					$pris = $productPrice; #20140124
				$kostpris = $productCost * 1;
				if ($pris == 0 && $kostpris < 1)
					$fast_db = $kostpris;
			}
		} elseif ($momsfri) {
			$kostpris = $productCost * 1;
		} else {
			$ms = $varemomssats;
			if ($momssats < $varemomssats)
				$varemomssats = $momssats;
			if ($incl_moms && $varemomssats)
				$pris = $pris - ($pris * $varemomssats / (100 + $varemomssats)); # 20190111 fjernet: $art=='PO' &&
			else
				$pris *= 1; #20140124
			$kostpris = $productCost * 1;
		}
		#		fwrite($log,__line__." Pris $pris\n");
		if ($pris && $r['salgspris'] == 0 && $kostpris < 1 && $kostpris > 0) {
			$fast_db = $kostpris;
			$kostpris = ($pris - $pris * $rabat_ny / 100) * $kostpris;
		} else
			$fast_db = 0;
	} elseif (!$kopi) {
		if ($webservice) { #20150218
			if ($varenr) {
				#				fwrite($log,__line__." Varenr: $varenr eksisterer ikke\n");
				return ("Varenr: $varenr eksisterer ikke");
			} else {
				return ('0');
			}
			exit;
		} else {
			vareopslag($art, 'varenr', 'beskrivelse', $id, '', '', '%' . $varenr . '%'); #20150215
			exit;
		}
		return ("Varenr: $varenr eksisterer ikke");
	}
	if (!is_numeric($rabatgruppe))
		$rabatgruppe = 0;
	if (!is_numeric($varerabatgruppe))
		$varerabatgruppe = 0;
	$vare_id *= 1;
	$m_rabat = 0;
	$rabat_ny *= 1;

	$r2 = db_fetch_array(db_select("select box11 from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__));
	$advar_negativ_lager = $r2['box11'];
	if ($art == 'DO' && $lagerfort && !$webservice && $advar_negativ_lager) {  #20140131
		$r = db_fetch_array(db_select("select beholdning from varer where id='$vare_id'", __FILE__ . " linje " . __LINE__));
		$beholdning = $r['beholdning'];
		$r = db_fetch_array(db_select("select sum(ordrelinjer.antal) as antal, sum(ordrelinjer.leveret) as leveret from ordrelinjer join ordrer on ordrelinjer.ordre_id=ordrer.id where ordrelinjer.vare_id='$vare_id' and ordrer.art='DO' and ordrer.status<3", __FILE__ . " linje " . __LINE__)); ## 20260423 Clarity
		$i_ordre = $r['antal'] - $r['leveret'];
		$raadig = $beholdning - $i_ordre;
		$tmp = $antal * 1;
		if (!$tmp)
			$tmp = 1;
		if ($raadig <= $tmp) {
			$alerttxt = "Beholdning:\\t" . dkdecimal($beholdning, 2) . "\\nI ordre:\\t\\t" . dkdecimal($i_ordre) . "\\nTil rådighed:\\t" . dkdecimal($raadig);
			alert($alerttxt);
		}
	}
	if ($linje_id && $art == 'DO')
		$tmp = "id='$linje_id'";
	elseif ($art == 'PO') {
		$tmp = "vare_id = '$vare_id' and ordre_id='$id' and pris='$pris' and rabat='$rabat_ny' and variant_id='$variant_id' ";
		$tmp .= "and beskrivelse = '" . db_escape_string($beskrivelse) . "' and tilfravalg='$tilfravalgNy' and barcode = '$barcodeNew'";
	}
	#	fwrite ($log,__line__." $tmp\n");
	$qtxt = "select rabat,posnr,id,antal from ordrelinjer where $tmp";
	#	fwrite($log,__line__." $qtxt\n");
	if (!$folger && !$saet && ((!$kopi && $linje_id && $art == 'DO') || $art == 'PO') && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) { #20200109
		$antaldiff = $antal;
		$antal = $r['antal'] + $antal;
		if (($art != 'PO' || $antal) && $antaldiff && $r['id']) {
			if (abs($antal) < 100000000000) {
				db_modify("update ordrelinjer set m_rabat='0', antal=antal+$antaldiff where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
				if ($samlevare == 'on') {
					db_modify("update ordrelinjer set antal=antal/$r[antal]*$antal where samlevare = '$linje_id'", __FILE__ . " linje " . __LINE__);
				}
				$r2 = db_fetch_array(db_select("select sum(antal) as antal from ordrelinjer where vare_id='$vare_id' and pris='$pris' and rabat='0' and ordre_id='$id'", __FILE__ . " linje " . __LINE__));
				$tmpantal = $r2['antal'];
			} else
				print "<BODY onLoad=\"javascript:alert('Antal (" . dkdecimal($antal) . ") er for stort, reducer antal')\">";
			if ($m_antal && $tmpantal >= $m_antal) {
				m_rabat($r['id'], $vare_id, $r['posnr'], $tmpantal, $id, $pris);
			} else {
				db_modify("update ordrelinjer set m_rabat='0' where ordre_id = '$id' and vare_id = '$vare_id'", __FILE__ . " linje " . __LINE__);
			}
		} elseif ($art == 'PO' && $r['id'])
			db_modify("delete from ordrelinjer where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
	} else {
		if ($kopi || $rabat_ny)
			$rabat = $rabat_ny;
		else {
			if (!$debitorrabatgruppe && !db_fetch_array(db_select("select id from grupper where art='DRG'", __FILE__ . " linje " . __LINE__))) {
				$debitorrabatgruppe = $debitorgruppe;
			}
			if (!$varerabatgruppe && !db_fetch_array(db_select("select id from grupper where art='DVRG'", __FILE__ . " linje " . __LINE__))) {
				$varerabatgruppe = $varegruppe;
			}
			if (!is_numeric($debitorrabatgruppe))
				$debitorrabatgruppe = 0;
			if (!is_numeric($varerabatgruppe))
				$varerabatgruppe = 0;
			if (!isset($rabat))
				$rabat = 0;
			$qtxt = "select rabat,rabatart from rabat where vare='$varerabatgruppe' and debitor='$debitorrabatgruppe' order by case when debitorart='NR' and vareart='NR' then 0 else 1 end, id desc limit 1";
			if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$rabat = $r2['rabat'];
				$rabatart = $r2['rabatart'];
			}
		}
		($linje_id && $art == 'DK') ? $kred_linje_id = $linje_id : $kred_linje_id = '0';
		if (!$varemomssats && $varemomssats != '0') {
			($momsfri) ? $varemomssats = '0' : $varemomssats = $momssats;
		}
		$varemomssats *= 1;
		#		fwrite($log,__line__." Varemomssats $varemomssats\n");
		if ($valutakurs && $valutakurs != 100) {
			$pris = $pris * 100 / $valutakurs;
			$kostpris = $kostpris * 100 / $valutakurs;
		}
		if ($momsfri)
			$VatPrice = $pris;
		else
			$VatPrice = $pris + $pris * $varemomssats / 100;
		#		if ($variant_type) {
		#			$varianter=explode(chr(9),$variant_type);
		#			for ($y=0;$y<count($varianter);$y++) {
		#				$qtxt="select variant_typer.beskrivelse as vt_besk,varianter.beskrivelse as var_besk from variant_typer,varianter";
		#				$qtxt.=" where variant_typer.id = '$varianter[$y]' and variant_typer.variant_id=varianter.id";
		#				$r1=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		#				$beskrivelse.=", ".$r1['var_besk']; #.":".$r1['vt_besk'];
		#			}
		#		}
		# exit;
		($webservice) ? $leveres = $antal : $leveres = 0;
		if ($id && is_numeric($posnr)) {
			sharedFilePutContents("../temp/$db/momslog.log", "varenr $varenr - Varemoms $varemomssats Momskto $vatAccount\n", true);
			if ($varemomssats && !$vatAccount) {
				$alerttxt = __LINE__ . " Manglende konto for salgsmoms (Varenr: $varenr indsat uden moms)";
				alert($alerttxt);
				$varemomssats = 0;
				#				return ('0');
				#				exit;
			}
			if (($samlevare && !$antal) || $antal == '') {
				$antal = 1;
			}
			($omkunde && $omvare) ? $omvbet = 'on' : $omvbet = '';
			$antal *= 1;
			$leveres *= 1;
			// SD-369: Commented out - needs further review before enabling
			// 20260310 Check if the item exists in the department's stock; if not, find a stock that has it
			// if ($lager >= 1 && $vare_id && $lagerfort) {
			// 	$r_ls = db_fetch_array(db_select("select beholdning from lagerstatus where vare_id='$vare_id' and lager='$lager' and beholdning > 0", __FILE__ . " linje " . __LINE__));
			// 	if (!$r_ls) {
			// 		// Item not in department stock - find a stock that has the item
			// 		$r_alt = db_fetch_array(db_select("select lager from lagerstatus where vare_id='$vare_id' and beholdning > 0 order by beholdning desc limit 1", __FILE__ . " linje " . __LINE__));
			// 		if ($r_alt && $r_alt['lager']) {
			// 			$lager = (int)$r_alt['lager'];
			// 		}
			// 		// If no stock has it, keep the department stock as-is
			// 	}
			// }
			if ($lager < 1) {
				$lager = 1;
			}
			$posnr = abs($posnr); #20200813
			#			if ($barcodeNew && !$serienr) $serienr = $barcodeNew;
			if ($art != 'PO' && $art != 'DK' && !$webservice && $variantText) {
				$beskrivelse .= " $variantText"; #20211129
			}
			$qtxt = "insert into ordrelinjer ";
			$qtxt .= "(ordre_id,vare_id,varenr,enhed,beskrivelse,antal,rabat,rabatart,procent,m_rabat,";
			$qtxt .= "pris,vat_price,kostpris,momsfri,momssats,posnr,projekt,folgevare,rabatgruppe,";
			$qtxt .= "bogf_konto,vat_account,kred_linje_id,kdo,serienr,variant_id,leveres,leveret,samlevare,";
			$qtxt .= "omvbet,saet,fast_db,lev_varenr,tilfravalg,lager,barcode) ";
			$qtxt .= "values ";
			$qtxt .= "('$id','$vare_id','$varenr','$enhed','$beskrivelse','$antal','$rabat','$rabatart','$procent','$m_rabat',";
			$qtxt .= "'$pris','$VatPrice','$kostpris','$momsfri','$varemomssats','$posnr','','$folgevare','$rabatgruppe',";
			$qtxt .= "'$bogfkto','$vatAccount','$kred_linje_id','$kdo','$serienr','$variant_id','$leveres','0','$samlevare',"; # 20261019 CL/LH MB-73 nothing is delivered yet
			$qtxt .= "'$omvbet','$saet','$fast_db','$lev_varenr','$tilfravalgNy','$lager','$barcodeNew')";
			#			fwrite($log, __line__." $qtxt\n");
			if (abs($antal) < 100000000000) {
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($kundedisplay) {
					kundedisplay($beskrivelse, $VatPrice * $antal, 0); #20201206
				}
			} else {
				print "<BODY onLoad=\"javascript:alert('Antal (" . dkdecimal($antal) . ") er for stort, reducer antal')\">";
			}
			if ($samlevare && !$beholdning) {
				$r = db_fetch_array(db_select("select max(id) as id from ordrelinjer where vare_id='$vare_id' and ordre_id='$id'", __FILE__ . " linje " . __LINE__));
				#				samlevare($id,$art,$r['id'],$vare_id,$antal); udkommenteret 20131129
			}
		}
		#fclose($log);		
		# finder antal af varen på ordren.
		$qtxt = "select sum(antal) as antal from ordrelinjer where ";
		$qtxt .= "vare_id='$vare_id' and pris != 0 and rabat='0' and ordre_id='$id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$tmpantal = $r['antal'];
		if ($m_antal && $tmpantal >= $m_antal) {
			$qtxt = "select max(id) as id from ordrelinjer where ";
			$qtxt .= "vare_id='$vare_id' and pris != 0 and rabat='0' and ordre_id='$id'";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			m_rabat($r2['id'], $vare_id, 0, $tmpantal, $id, $pris);
		} else {
			db_modify("update ordrelinjer set m_rabat='0' where ordre_id = '$id' and vare_id = '$vare_id'", __FILE__ . " linje " . __LINE__);
		}
	}
	if ($vis_saet && $status)
		db_modify("update ordrer set felt_2='0' where id = '$id'", __FILE__ . " linje " . __LINE__);
	$sum = $pris * $antal;
	return ($sum);
	#	$varenr=$next_varenr;
#	$antal=NULL;
} # endfunc opret_orderlinje
######################################################################################################################################
/**
 * If a serial number from a GS1 scan (AI 21) exists in the serienr table for this product
 * and is currently unassigned, link it to the newly created order line.
 *
 * @param int    $vare_id   Product ID (varer.id)
 * @param string $serial    Serial number value from GS1 AI 21
 * @param int    $linje_id  The new ordrelinjer.id to assign to
 * @return bool  True if a serienr row was updated, false if not found
 */
function gs1_assign_serienr($vare_id, $serial, $linje_id)
{
	$serial_esc = db_escape_string($serial);
	$r = db_fetch_array(db_select(
		"SELECT id FROM serienr WHERE vare_id = '$vare_id' AND serienr = '$serial_esc' AND (salgslinje_id IS NULL OR salgslinje_id = 0)",
		__FILE__ . " linje " . __LINE__
	));
	if (!$r) return false;
	db_modify(
		"UPDATE serienr SET salgslinje_id = '$linje_id' WHERE id = '$r[id]'",
		__FILE__ . " linje " . __LINE__
	);
	return true;
}
######################################################################################################################################
/**
 * Check whether a product has serial number tracking enabled.
 *
 * @param int $vare_id  Product ID (varer.id)
 * @return bool  True if the product has serienr = 'on'
 */
function vare_is_serienr_item($vare_id)
{
	$r = db_fetch_array(db_select(
		"SELECT serienr FROM varer WHERE id = '$vare_id'",
		__FILE__ . " linje " . __LINE__
	));
	return isset($r['serienr']) && $r['serienr'] === 'on';
}
######################################################################################################################################
function m_rabat($linje_id, $vare_id, $posnr, $antal, $ordre_id, $pris)
{

	# finder mængderabat på varen.
	$r = db_fetch_array(db_select("select m_type,m_rabat,m_antal,salgspris,kostpris from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
	$m_antal = explode(";", $r['m_antal']);
	$m_rabat = explode(";", $r['m_rabat']);
	$m_type = $r['m_type'];
	$varepris = $r['salgspris'] * 1;
	$varekost = $r['kostpris'] * 1;

	$x = 0;
	if ($varepris && $pris)
		$pris = $varepris;  #20160810 
	while (isset($m_antal[$x + 1]) && $m_antal[$x + 1] && $antal >= $m_antal[$x + 1]) {
		$x++;
	}
	if ($m_type == 'percent') {
		$m_rabat[$x] = $pris * $m_rabat[$x] / 100;
		if ($varepris == 0 && $varekost >= 0.01 && $varekost <= 0.99) {
			$varekost = ($pris - $m_rabat[$x]) * $varekost;
		}
	}

	$qtxt = "update ordrelinjer set m_rabat = '$m_rabat[$x]', rabatart = '$m_type', kostpris = '$varekost' ";
	$qtxt .= "where ordre_id = '$ordre_id' and vare_id = '$vare_id'and pris = '$pris' and rabat = '0'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}# endfunc m_rabat
######################################################################################################################################
function find_pris($varenr)
{
	global $momssats, $regnaar;

	$pris = NULL;
	$dd = date("Y-m-d");
	$tt = date("H:i:s");
	# 20140704 ->
	if (is_numeric($varenr) && strlen($varenr) == '13') {
		$tmp = substr($varenr, 0, 7) . "XXXXXX";
		if ($r = db_fetch_array(db_select("select salgspris,gruppe from varer where stregkode = '$tmp'", __FILE__ . " linje " . __LINE__))) {
			$pris = substr($varenr, 7, 5) / 100;
			$vg = $r['gruppe'];
		} else {
			$tmp = substr($varenr, 0, 6) . "XXXXXXX";
			if ($r = db_fetch_array(db_select("select salgspris,gruppe from varer where stregkode = '$tmp'", __FILE__ . " linje " . __LINE__))) {
				$pris = substr($varenr, 7, 5) / 100;
				$vg = $r['gruppe'];
			}
		}
	}
	# <- 20140704 + !$pris && herunder.
	$qtxt = "select * from varer where varenr = '$varenr' or stregkode='$varenr' limit 1";
	if (!$pris && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$vare_id = $r['id'];
		$vg = $r['gruppe'];
		$specialType = $r['specialtype'];
		$special_price = $r['special_price'] * 1;
		$special_from_date = $r['special_from_date'];
		$special_to_date = $r['special_to_date'];
		$special_from_time = $r['special_from_time'];
		$special_to_time = $r['special_to_time'];
		if ($special_from_date < $dd && $special_from_time != '00:00:00')
			$special_from_time = '00:00:00'; #20160909
		if ($special_to_date > $dd && $special_to_time == '00:00:00')
			$special_to_time = '23:59:59'; #20160909
		$ugedag = date('N');
		$uxtid = date("U");
		$tidspkt = date("H:i:s");
		$qtxt = "select salgspris,kostpris from varetilbud where vare_id='$vare_id' and ugedag='$ugedag' and startdag<='$uxtid' ";
		$qtxt .= "and slutdag >='$uxtid' and starttid <='$tidspkt' and sluttid >='$tidspkt'";
		if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)) && $pris = $r2['salgspris']) {
			$kostpris = $r2['kostpris'];
		} elseif (
			$specialType == 'price' && $special_price && $special_from_date <= $dd &&
			$special_to_date >= $dd && $special_from_time <= $tt && $special_to_time >= $tt
		) {
			$pris = $r['special_price'] * 1;
			$kostpris = $r['campaign_cost'] * 1;
		} else {
			$pris = $r['salgspris'] * 1;
			$kostpris = $r['kostpris'] * 1;
		}
		$qtxt = "select box4,box7 from grupper where art = 'VG' and kodenr = '$vg' and fiscal_year = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$momsfri = $r['box7'];
		if (!$momsfri) {
			$kontonr = $r['box4'] * 1;
			$qtxt = "select moms from kontoplan where regnskabsaar='$regnaar' and kontonr = '$kontonr'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($r['moms']) {
				$art = substr($r['moms'], 0, 1) . 'M';
				$kodenr = substr($r['moms'], 1);
				$qtxt = "select box2 from  grupper where art = '$art' and kodenr='$kodenr'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$varemomssats = $r['box2'];
				if ($momssats < $varemomssats)
					$varemomssats = $momssats;
				$pris += $pris / 100 * $varemomssats;
				#			}
			}
		}
	}
	return ($pris);
} # endfunc find_pris
######################################################################################################################################
function find_kostpris($vare_id, $linje_id)
{ #Returnerer kostpris i baseCurrency

	$k_stk_ant = NULL;
	$kobs_ordre_art = NULL;
	$kobs_ordre_id = NULL;
	$kobs_ordre_nr = NULL;
	$kostpris = NULL;

	$r = db_fetch_array(db_select("select antal,kred_linje_id,ordre_id from ordrelinjer where id = '$linje_id'", __FILE__ . " linje " . __LINE__));
	$ordre_id = $r['ordre_id'] * 1; #20150119
	if ($r['antal'] < 0 && $r['kred_linje_id'] > 0) { #20141022 Kreditnota, finder kostpris fra oprindelig ordre..
		$antal = $r['antal'];
		$kred_linje_id = $r['kred_linje_id'];
		$r = db_fetch_array(db_select("select kostpris from ordrelinjer where id = '$kred_linje_id'", __FILE__ . " linje " . __LINE__));
		$tmp = $r['kostpris'] . chr(9) . '0' . chr(9) . $antal . chr(9) . '0' . chr(9) . 'KO';
		return ($tmp);
		exit;
	} elseif ($r['antal']) { #20151210 -> 20180629
		$antal = $r['antal']; #20160804
		$qtxt = "select ordrelinjer.kostpris from ordrelinjer,ordrer where ";
		$qtxt .= "ordrelinjer.id = '$linje_id' and ordrer.id=ordrelinjer.ordre_id and ordrer.fakturadate>='20150101'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$tmp = $r['kostpris'] . chr(9) . '0' . chr(9) . $antal . chr(9) . '0' . chr(9) . 'DO';
			return ($tmp);
			exit;
		}
	}
	$x = 0;
	$qtxt = "select * from batch_salg where linje_id = '$linje_id'";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$x++;
		$koid[$x] = NULL;
		$salgsdate = $r['salgsdate'];
		$antal = $r['antal']; #20160804
		$batch_kob_id = $r['batch_kob_id'] * 1;
		if ($batch_kob_id) {
			$qtxt = "select antal,ordre_id,pris,fakturadate,linje_id from batch_kob where id = $batch_kob_id";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$koid[$x] = $r2['ordre_id'];
			$kostpris = $r2['pris'];
		} elseif ($salgsdate) {#20151210 
			$tmp = NULL;
			$qtxt = "select antal,ordre_id,pris,fakturadate,linje_id from batch_kob where vare_id='$vare_id' and kobsdate <= '$salgsdate' order by kobsdate desc limit 1";
			if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
				$tmp = $r2['pris'] . chr(9) . '0' . chr(9) . $antal . chr(9) . '0' . chr(9) . 'KO';
			else {
				$qtxt = "select antal,ordre_id,pris,fakturadate,linje_id from batch_kob where vare_id='$vare_id' and kobsdate > '$salgsdate' order by kobsdate limit 1";
				if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
					$tmp = $r2['pris'] . chr(9) . '0' . chr(9) . $antal . chr(9) . '0' . chr(9) . 'KO';
			}
			if ($tmp) {
				return ($tmp);
				exit;
			}
		}
		if ($koid[$x]) {
			$r3 = db_fetch_array(db_select("select art,valutakurs from ordrer where id = $koid[$x]", __FILE__ . " linje " . __LINE__));
			if ($r3['valutakurs'])
				$valutakurs = $r3['valutakurs']; #20140117
			else
				$valutakurs = 100;
			if ($r3['art'] == 'KO') {
				$qtxt = "select pris from ordrelinjer where id = '$r2[linje_id]'";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				($k_stk_ant) ? $k_stk_ant .= "," . $r['antal'] : $k_stk_ant = $r['antal'];
				($kostpris) ? $kostpris .= "," . $r2['pris'] * $valutakurs / 100 : $kostpris = $r2['pris'] * $valutakurs / 100; #20140117
#				$kostpris[$x]=dkdecimal($r2['pris']*$valutakurs/100);
			} else
				$koid[$x] = 0;
		}
		if (!$koid[$x]) {
			$qtxt = "select varer.kostpris,grupper.box8 from varer,grupper "; #20240418
			$qtxt .= "where varer.id = '$vare_id' and grupper.art = 'VG' and grupper.kodenr = varer.gruppe";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$lagerfort = $r2['box8'];
			#20150119 ->
			$r2 = db_fetch_array(db_select("select ordredate,fakturadate from ordrer where id = '$ordre_id'", __FILE__ . " linje " . __LINE__));
			$ordredate = $r2['ordredate'];
			$fakturadate = $r2['fakturadate'];
			if ($ordredate && $r2 = db_fetch_array(db_select("select pris from batch_kob where vare_id = '$vare_id' and fakturadate<'$ordredate' order by fakturadate desc", __FILE__ . " linje " . __LINE__))) {
				$kostpris += $r2['pris'];
				$k_stk_ant += $r['antal'];
			} elseif ($fakturadate && $r2 = db_fetch_array(db_select("select pris from batch_kob where vare_id = '$vare_id' order by fakturadate", __FILE__ . " linje " . __LINE__))) {
				$kostpris += $r2['pris'];
				$k_stk_ant += $r['antal'];
			} else {
				$r2 = db_fetch_array(db_select("select kostpris from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
				if ($r['antal'] * 1) { #20141121
					$kostpris = $r2['kostpris'];
					$k_stk_ant += $r['antal'];
				}
			}
		}
		if ($koid[$x]) {
			$q3 = db_select("select ordrenr,art from ordrer where id = $koid[$x]", __FILE__ . " linje " . __LINE__);
			$r3 = db_fetch_array($q3);
			($kobs_ordre_nr) ? $kobs_ordre_nr .= ',' . $r3['ordrenr'] : $kobs_ordre_nr = $r3['ordrenr'];
			($kobs_ordre_id) ? $kobs_ordre_id .= ',' . $koid[$x] : $kobs_ordre_id = $koid[$x];
			($kobs_ordre_art) ? $kobs_ordre_art .= ',' . $r3['art'] : $kobs_ordre_art = $r3['art'];

		}
	}
	if (!$x || !$lagerfort) {
		$r = db_fetch_array(db_select("select kostpris from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
		$kostpris = $r['kostpris'];
		$r = db_fetch_array(db_select("select antal from ordrelinjer where id = '$linje_id'", __FILE__ . " linje " . __LINE__));
		$k_stk_ant = $r['antal']; #20121217 Rettet fra 1 i forb. med rettelse af debitor/ordre.php 20121213
	}

	$tmp = $kostpris . chr(9) . $kobs_ordre_nr . chr(9) . $k_stk_ant . chr(9) . $kobs_ordre_id . chr(9) . $kobs_ordre_art;
	return ($tmp);
}
######################################################################################################################################
function find_momssats($id, $kasse)
{
	global $regnaar;

	if ($id)
		$r = db_fetch_array(db_select("select momssats from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
	elseif ($kasse) {
		$tmp = array();
		$r = db_fetch_array(db_select("select box7 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$tmp = explode(chr(9), $r['box7']);
		$momsgrp = $tmp[$kasse - 1]; # Kasseraekken starter med 1 og momsraekken med 0;
		$r = db_fetch_array(db_select("select box2 as momssats from grupper where art = 'SM' and kodenr = '$momsgrp' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
	}
	$momssats = $r['momssats'] * 1;
	return ($momssats);
}
######################################################################################################################################
function grupperabat($antal, $rabatgruppe)
{

	$r = db_fetch_array(db_select("select box1,box2,box3 from grupper where kodenr = '$rabatgruppe' and art = 'VRG'", __FILE__ . " linje " . __LINE__));
	$m_type = $r['box1'];
	$m_rabat = explode(";", $r['box2']);
	$m_antal = explode(";", $r['box3']);
	for ($x = 0; $x < count($m_rabat); $x++) {
		$m_antal[$x] = usdecimal($m_antal[$x]);
		$m_rabat[$x] = usdecimal($m_rabat[$x]);
	}
	$x = 0;

	#	$r=db_fetch_array(db_select("select sum(antal) as antal from varer where rabatgruppe = '$rabatgruppe'",__FILE__ . " linje " . __LINE__));

	if ($antal >= $m_antal[$x]) {
		while ($m_antal[$x + 1] && $antal >= $m_antal[$x + 1]) {
			$x++;
		}
	} else
		$m_rabat[$x] = 0;
	#	if ($m_type =='percent') $m_rabat[$x]=$pris*$m_rabat[$x]/100;
	$m_rabat[$x] = $m_rabat[$x] * -1;
	return ($m_rabat[$x] . ";" . $m_type);
} # endfunc grupperabat
######################################################################################################################################
if (!function_exists('vareopslag')) {
	include(__DIR__ . '/orderFuncIncludes/productLookup.php');
}
######################################################################################################################################
/**
 * Escapes a stored order text for the text-selection view, keeping only the two tags the page tells the
 * user to use (b and i). Everything else is printed as text, so stored markup cannot run in another
 * user's browser while bold and italic still render.
 *
 * @param string $tekst
 *
 * @return string
 */
function ordretekst_print_safe($tekst)
{
	# The install's own charset, because a Latin-1 tenant stores those bytes: with the wrong charset
	# htmlspecialchars() returns an empty string for them, and ENT_SUBSTITUTE keeps a stray byte visible
	# instead of blanking the text.
	$charset = !empty($GLOBALS['charset']) ? $GLOBALS['charset'] : 'UTF-8';
	$safe = htmlspecialchars((string) $tekst, ENT_QUOTES | ENT_SUBSTITUTE, $charset);

	return str_ireplace(array('&lt;b&gt;', '&lt;/b&gt;', '&lt;i&gt;', '&lt;/i&gt;'), array('<b>', '</b>', '<i>', '</i>'), $safe);
}

function tekstopslag($sort, $id)
{
	require_once __DIR__ . '/orderFuncIncludes/standardOrderText.php';
	global $db_encode;
	# SST-967 the text library is one list for the whole book, so a page admitted for one case must not open it:
	# the view lists every stored text and the case's omfang. Case work uses the order's own lines instead.
	if (!empty($GLOBALS['sag_workflow_case_id'])) {
		include_once(__DIR__ . '/std_func.php');
		include_once(__DIR__ . '/permissions.php');
		perm_refuse('tekstopslag for case ' . (int) $GLOBALS['sag_workflow_case_id'], isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
	}
	global $bgcolor;
	global $bgcolor5;
	global $db, $db_skriv_id;
	global $sqhost;
	global $squser;
	global $sqpass;
	global $sag_id;

	$linjebg = NULL;

	if (!isset($fokus)) {
		$fokus = null;
	}

	sidehoved($id, "ordre.php", "", $fokus, findtekst(1092, $sprog_id) . " $id - Vareopslag");
	//print "<td width=100% align=\"center\">\n";
	print "<form name=\"ordre\" action=\"ordre.php?id=$id\" method=\"post\">\n";
	print "<table width='100%' cellpadding=\"0\" cellspacing=\"0\" border=\"0\" align=\"center\" class=\"ordretekstSort\">\n";
	//print "<tbody class=\"dataTableLink dataTableZebra\">\n";
	// indsæt sagens omfang her
	$r = db_fetch_array(db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
	$sag_id = $r['sag_id'] * 1; #20140425 indsat '*1'

	if ($sag_id) { #20140425 Kaldes kun hvis sag_id
		$r = db_fetch_array(db_select("select * from sager where id='$sag_id'", __FILE__ . " linje " . __LINE__));
		$omfang = $r['omfang'];
		if ($omfang) {
			print "<tbody class=\"dataTableLink dataTableBottomBorderGray\">\n";
			print "<tr><td colspan=\"2\"><p style=\"text-align:center;\"><b>Omfang</b></p></td><td align=\"left\" title=\"" . findtekst(491, $sprog_id) . "\" style=\"width:800px;\"><!--tekst 491--><a href=\"ordre.php?id=$id&amp;tekst_sag_id=$sag_id\">" . ordretekst_print_safe($omfang) . "</a></td>\n";
			print "<td colspan=\"2\">&nbsp;</td>\n";
			print "</tr>\n";
			print "</tbody>\n";
		}
	}
	print "<tbody class=\"dataTableLink dataTableZebra ordretekstListe\">\n";
	$x = 0;
	$q = db_select("select * from ordretekster order by sort", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$x++;
		print "<tr id=\"order_$r[id]\">\n";
		print "<td class=\"dragHandle\">&nbsp;</td>\n";
		print "<td align=\"center\">";
		print "	<input type=\"checkbox\" title=\"Afkryds ved insættelse af flere tekster\" name=\"linjetekster[]\" value=\"$r[id]\">";
		print "</td>";
		print "<td align=\"left\" title=\"" . findtekst(491, $sprog_id) . "\" style=\"width:800px;\">";
		print "	<!--tekst 491--><a href=\"ordre.php?id=$id&amp;tekst_id=$r[id]\">" . nl2br(orderTextLookupHtml((string) $r['tekst'], $db_encode)) . "</a>";
		print "</td>\n";
		print "<td title=\"Ret tekst\" align=\"right\">";
		print "	<span style=\"width:16px; display:block;\"><a href=\"ret_tekst_ordre.php?id=$id&amp;tekst_id=$r[id]\">";
		#		print "<!--Tekst 493--><img src=\"../img/cross_mark.png\"></a></td>\n";
		print "	<span class=\"checkmark\"></span></span></a>";
		print "</td>\n";
		print "<td title=\"" . findtekst(492, $sprog_id) . "\" align=\"left\"><!--tekst 492-->";
		print "<a href=\"ordre.php?id=$id&amp;tekst_id=$r[id]&amp;slet_tekst=$r[id]\" onclick=\"return confirm('" . findtekst(493, $sprog_id) . "')\"><!--Tekst 493-->";
		if ($sag_id) {
			print "<span style=\"width:16px; display:block;\"><span class=\"xmark\"></span></a></td>\n"; #20170601 indsat 'if ($sag_id)'
		} else {
			print "<!--Tekst 493--><img src=\"../img/x_mark.png\"></a></td>\n";
		}
		print "</tr>\n";
	}
	print "</tbody>\n";
	print "<tbody class=\"dataTableTopBorderGray\">\n";//<input class=\"inputbox\" type=\"text\" title=\"Hvis teksten skal være fed sættes <b> foran teksten og </b> efter teksten (F.eks. <b>Lorem ipsum</b>). Det samme gøres ved Italic, bare med <i> og </i>.\" style=\"text-align:left;width:800px;\" name=\"ny_linjetekst\">
	print "<tr><td colspan=\"2\"><input type=\"hidden\" name=\"id\" value=\"$id\"><span style=\"display:block;margin-top:3px; text-align:center;\"><b>Ny fast tekst:</b></span></td><td><textarea class=\"textAreaSager autosize kontrolskema_font\" name=\"ny_linjetekst\" rows=\"1\" cols=\"10\" style=\"height:16px;width:800px;\" title=\"Hvis teksten skal være fed sættes &lt;b&gt; foran teksten og &lt;/b&gt; efter teksten (F.eks. &lt;b&gt;Lorem ipsum&lt;/b&gt;). Det samme gøres ved Italic, bare med &lt;i&gt; og &lt;/i&gt;. Hvis der skal insættes en blank linje bruges &lt;i&gt;&lt;/i&gt; uden tekst imellem.\"></textarea></td>\n";
	print "<td colspan=\"2\" style='text-align:center;'><input type=\"submit\" class=\"button gray medium\" accesskey=\"g\" value=\"Gem/Indsæt\" name=\"tekstlinjer\" onclick=\"javascript:docChange = false;\"></td>\n";
	print "</tr>\n";
	print "</tbody></table></form></td></tr></tbody></table>\n";
	print "</div>";
	print "</div><!-- end of wrapper -->\n";
	?>
	<script type="text/javascript">
		// Function som sortere i table
		$("document").ready(function () {
			$(".ordretekstSort .ordretekstListe").tableDnD({
				onDragClass: "highlight",
				onDrop: function (table, row) {
					var orders = $.tableDnD.serialize();
					$.post('../debitor/sort.php', { orders: orders });
				},
				dragHandle: ".dragHandle"
			});
		});
		$("document").ready(function () {
			$(".ordretekstListe tr").hover(function () {
				$(this.cells[0]).addClass('showDragHandle');
			}, function () {
				$(this.cells[0]).removeClass('showDragHandle');
			});
		});
	</script>
	<?php

	global $menu;

	print "</body>\n";
	print "</html>\n";

	if ($menu == 'T') {
		include_once '../includes/topmenu/footer.php';
	} else {
		include_once '../includes/oldDesign/footer.php';
	}

	exit;
}
######################################################################################################################################
function sidehoved($id, $returside, $kort, $fokus, $tekst)
{

	global $bgcolor2;
	global $top_bund;
	global $color;
	global $sprog_id;
	global $charset;
	global $sag_rettigheder;
	global $ansat_navn;
	#$returside; maa ikke vaere global
	global $menu;
	global $meta_returside;
	global $bordnr;
	global $popup;

	$title = $tekst;

	$sag_id = if_isset($_GET,NULL,'sag_id');
	$konto_id = if_isset($_GET,NULL,'konto_id');

	if (!$returside) {
		if ($popup)
			$returside = "../includes/luk.php";
		else
			$returside = "ordreliste.php";
	}
	if ($id) {
		$r = db_fetch_array(db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
		$sag_id = $r['sag_id'];
		$konto_id = $r['konto_id'];
	}
	if ($kort == "../lager/varekort.php" || $kort == "../debitor/debitorkort.php")
		$ny_id = $id;
	else
		$ny_id = 0;

	$alerttekst = findtekst(154, $sprog_id);

	include("../includes/topline_settings.php");
	if ($menu == 'T' && !$sag_id) {
		include_once '../includes/top_header.php';
		include_once '../includes/top_menu.php';
		print "<div id=\"header\">";
		print "<div class=\"headerbtnLft headLink\"><a href=../debitor/ordreliste.php accesskey=L title='Klik her for at komme tilbage til ordreliste' onclick=\"return performance.now() - Number(this.dataset.ready || 0) > 600;\"><i class='fa fa-close fa-lg'></i> &nbsp;" . findtekst(30, $sprog_id) . "</a><script>(function(s){var a=s.previousElementSibling;if(a){a.dataset.ready=performance.now();}})(document.currentScript)</script></div>";
		print "<div class=\"headerTxt\">$tekst</div>";
		print "<div class=\"headerbtnRght headLink\">&nbsp;&nbsp;&nbsp;</div>";
		print "</div>";
		print "<div class='content-noside'>";
	} elseif ($sag_id) {
		$bg = "nix";
		$header = 'nix';

		$menu_sager = 'id="menuActive"';
		$menu_dagbog = NULL;
		$menu_kunder = NULL;
		$menu_loen = NULL;
		$menu_ansatte = NULL;

		$modulnr = 0;

		global $brugernavn;
		global $db, $db_skriv_id;

		$r = db_fetch_array(db_select("select * from sager where id='$sag_id'", __FILE__ . " linje " . __LINE__));
		$sagsnr = $r['sagsnr'];
		$beskrivelse = htmlspecialchars($r['beskrivelse']);
		$udf_addr1 = htmlspecialchars($r['udf_addr1']);
		$udf_postnr = $r['udf_postnr'];
		$udf_bynavn = htmlspecialchars($r['udf_bynavn']);

		$r = db_fetch_array(db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
		$nr = $r['nr'];
		$status = $r['status'];
		$fakturanr = $r['fakturanr'];
		$art = $r['art'];
		$kred_ord_id = $r['kred_ord_id'];

		include_once '../includes/top_header_sager.php';
		include_once '../includes/top_sagsmenu.php';
		print "<div id=\"breadcrumbbar\">

				<ul id=\"breadcrumb\">
					<li><a href=\"../sager/sager.php\" title=\"Hjem\"><img src=\"../img/home.png\" alt=\"Hjem\" class=\"home\" /></a></li>
					<!--<li><a href=\"#\" title=\"Sample page 1\">Sample page 1</a></li>-->
					<li><a href=\"../sager/sager.php?funktion=vis_sag&amp;sag_id=$sag_id&amp;konto_id=$konto_id\" title=\"Sag: $sagsnr, $beskrivelse, $udf_addr1, $udf_postnr $udf_bynavn\">Tilbage til sag $sagsnr</a></li>\n";
		if (strstr($returside, "ordre.php")) {
			print "<li><a href=\"ordre.php?sag_id=$sag_id&amp;konto_id=$konto_id&amp;tjek=$id&amp;id=$id&amp;returside=sager\" title=\"Tilbud til sag: $sagsnr, $beskrivelse, $udf_addr1, $udf_postnr $udf_bynavn\">" . findtekst(812, $sprog_id) . " $nr</a></li>\n";#20210630
			print "<li>" . findtekst(644, $sprog_id) . "</li>\n";
		} elseif ($status >= '3' && $kred_ord_id == NULL) {
			print "<li>" . findtekst(643, $sprog_id) . " $fakturanr</li>\n";
		} elseif ($status == '0' && $art == 'OT') {
			print "<li>" . findtekst(1101, $sprog_id) . " $nr</li>\n";
		} elseif ($kred_ord_id > '0') {
			print "<li>" . findtekst(1102, $sprog_id) . " $fakturanr</li>\n";
		} else {
			print "<li>" . findtekst(812, $sprog_id) . " $nr</li>\n";
		}
		print "</ul>
			</div><!-- end of breadcrumbbar -->\n";

		print "<div class=\"maincontentLargeHolder glow\">\n";
		print "<table border=\"0\" cellspacing=\"0\" id=\"dataTable\" class=\"dataTable2\">\n";
		print "<tbody>\n";

		#	$rightbutton="<a href=\"#\">Ordremenu</a>\t";
#		$rightbutton.="<a href=\"../debitor/ordre.php?returside=../debitor/ordreliste.php?konto_id=$konto_id\">Ny ordre</a>";
#		$rightbutton.="\t<a accesskey=V href=ordrevisning.php?valg=$valg>Visning</a>";
#		include("../includes/topmenu.php");

		#		} elseif ($menu=='S' && !$sag_id) {
#		include("../includes/sidemenu.php");
	} elseif ($menu == 'S' && !$sag_id) {
		include(get_relative()."includes/orderFuncIncludes/topLine.php"); 
	} else {
		/* 20140502 -> Bliver også sat i online.php
									   print "<!DOCTYPE html PUBLIC \"-//W3C//DTD HTML 4.01 Transitional//EN\">\n";
									   print "<html><head>\n";
									   print "<title>Kundeordre</title>\n";
									   print "<meta http-equiv=\"content-type\" content=\"text/html; charset=$charset\">\n";
									   if($meta_returside) print "$meta_returside";
									   print "<script LANGUAGE=\"JavaScript\" SRC=\"../javascript/overlib.js\"></script>";
									   print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>\n";
									   print "</head>\n";
								   */
		print "<body bgcolor=\"#339999\" link=\"#000000\" vlink=\"#000000\" alink=\"#000000\" center=\"\">";
		print "<div align=\"center\">";

		print "<table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>";
		print "<tr><td height = \"25\" align=\"center\" valign=\"top\" colspan=\"6\">";
		print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";
		if (!strstr($returside, "ordre.php"))
			print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('$returside','$alerttekst')\" accesskey=L onclick=\"return performance.now() - Number(this.dataset.ready || 0) > 600;\">" . findtekst(30, $sprog_id) . "</a><script>(function(s){var a=s.previousElementSibling;if(a){a.dataset.ready=performance.now();}})(document.currentScript)</script></td>";
		else
			print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('$returside?id=$id','$alerttekst')\" accesskey=L onclick=\"return performance.now() - Number(this.dataset.ready || 0) > 600;\">" . findtekst(30, $sprog_id) . "</a><script>(function(s){var a=s.previousElementSibling;if(a){a.dataset.ready=performance.now();}})(document.currentScript)</script></td>";
		print "<td width=\"80%\" $top_bund> $color$tekst</td>";
		print "<td width=\"10%\" $top_bund> $color<a href=\"javascript:confirmClose('$kort?returside=$returside&ordre_id=$ny_id&fokus=$fokus','$alerttekst')\" accesskey=N>" . findtekst(39, $sprog_id) . "</a></td>";
		print "</tbody></table>";
		print "</td></tr>\n";
	}
	print "<tr><td valign=\"top\" align=center>\n";

}

######################################################################################################################################
include_once(__DIR__ . '/pbsfunc.php'); # pbsfakt() lives there now (SST-763)
##################################################
function pos_afrund($sum, $difkto, $kurs)
{
	if ($kurs && $kurs != '100') {
		return ($sum);
	}
	if (!$difkto) { #20150724
		$r = db_fetch_array(db_select("select box2 from grupper where art='OreDif'", __FILE__ . " linje " . __LINE__));
		$difkto = $r['box2'];
		if (!$difkto) {
			return ($sum);
			exit;
		}
	}
	$negativ = 0;
	if ($sum < 0) {
		$negativ = 1;
		$sum *= -1;
	}
	if (strpos($sum, "."))
		list($kr, $ore) = explode(".", $sum);
	else {
		$kr = $sum;
		$ore = 0;
	}
	if (strlen($ore) > 2) { # 20150812
		$a = substr($ore, 0, 2);
		$b = substr($ore, 2);
		$c = $a . "." . $b;
		$ore = afrund($c, 0);
	} elseif (strlen($ore) == 1) {
		$ore *= 10;
	}
	#	$ore=substr($sum*100,-2);
	if ($ore < 25)
		$ore = 0;
	elseif ($ore >= 25 && $ore < 75)
		$ore = 50;
	else {
		$kr++;
		$ore = 0;
	}
	$sum = ($kr * 100 + $ore) / 100;
	if ($negativ)
		$sum *= -1;
	return ($sum);
}
###############################################
//---------------- Sagstyring ---------------//

function opret_ordre($sag_id, $konto_id)
{
	global $bruger_id, $brugernavn;
	global $db, $db_skriv_id, $default_procenttillag;
	global $sprog_id;
	global $regnaar;

	# SST-967 the caller's case and customer win; the address is only a fallback, so a validated case cannot be
	# replaced by the raw request value.
	if (!$sag_id) $sag_id = if_isset($_GET['sag_id']);
	if (!$konto_id) $konto_id = if_isset($_GET['konto_id']);
	$tilbud_id = if_isset($_GET['tilbud_id']);
	$returside = urlencode("../sager/sager.php?funktion=vis_sag&amp;sag_id=$sag_id&amp;konto_id=$konto_id");
	//if (!strstr($fokus,'lev_') && isset($_GET['konto_id']) && is_numeric($_GET['konto_id'])) { # <- 20080511
	//$konto_id=$_GET['konto_id'];

	$query = db_select("select * from adresser where id = '$konto_id'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		$kontonr = $row['kontonr'];
		$firmanavn = db_escape_string($row['firmanavn']);
		$addr1 = db_escape_string($row['addr1']);
		$addr2 = db_escape_string($row['addr2']);
		$postnr = trim($row['postnr']);
		$bynavn = trim($row['bynavn']);
		if ($postnr && !$bynavn)
			$bynavn = bynavn($postnr);
		$bynavn = db_escape_string($bynavn);
		$postnr = db_escape_string($postnr);
		$land = db_escape_string($row['land']);
		$betalingsdage = $row['betalingsdage'];
		$betalingsbet = db_escape_string($row['betalingsbet']);
		$cvrnr = db_escape_string($row['cvrnr']);
		$ean = db_escape_string($row['ean']);
		$institution = db_escape_string($row['institution']);
		$email = db_escape_string($row['email']);
		$mail_fakt = $row['mailfakt'];
		if ($row['pbs_nr'] > 0) {
			$pbs_nr = $row['pbs_nr'];
			$pbs = 'bs';
		}
		if (!$sag_id)
			$kontakt = db_escape_string($row['kontakt']); # 20140821-1
		$notes = db_escape_string($row['notes']);
		$gruppe = db_escape_string($row['gruppe']);
		$kontoansvarlig = db_escape_string($row['kontoansvarlig']);

		$lev_firmanavn = db_escape_string($row['lev_firmanavn']);
		$lev_addr1 = db_escape_string($row['lev_addr1']);
		$lev_addr2 = db_escape_string($row['lev_addr2']);
		$lev_postnr = trim($row['lev_postnr']);
		$lev_bynavn = trim($row['lev_bynavn']);
		if ($lev_postnr && !$lev_bynavn)
			$lev_bynavn = bynavn($lev_postnr);
		$lev_bynavn = db_escape_string($lev_bynavn);
		$lev_postnr = db_escape_string($lev_postnr);
		$lev_land = db_escape_string($row['lev_land']);
		$lev_kontakt = db_escape_string($row['lev_kontakt']);


		(findtekst(244, $sprog_id) == findtekst(255, $sprog_id)) ? $felt_1 = db_escape_string($row['felt_1']) : $felt_1 = '';
		(findtekst(245, $sprog_id) == findtekst(256, $sprog_id)) ? $felt_2 = db_escape_string($row['felt_2']) : $felt_2 = '';
		(findtekst(246, $sprog_id) == findtekst(257, $sprog_id)) ? $felt_3 = db_escape_string($row['felt_3']) : $felt_3 = '';
		(findtekst(247, $sprog_id) == findtekst(258, $sprog_id)) ? $felt_4 = db_escape_string($row['felt_4']) : $felt_4 = '';
		(findtekst(248, $sprog_id) == findtekst(259, $sprog_id)) ? $felt_5 = db_escape_string($row['felt_5']) : $felt_5 = '';
	}
	if ($kontoansvarlig) {
		$query = db_select("select navn from ansatte where id='$kontoansvarlig'", __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		$ref = $row['navn'];
	} else {
		$row = db_fetch_array(db_select("select ansat_id from brugere where brugernavn = '$brugernavn'", __FILE__ . " linje " . __LINE__));
		if ($row['ansat_id']) {
			$row = db_fetch_array(db_select("select navn from ansatte where id = $row[ansat_id]", __FILE__ . " linje " . __LINE__));
			if ($row['navn']) {
				$ref = $row['navn'];
			}
		}
	}
	if ($gruppe) {
		$r = db_fetch_array(db_select("select box1,box3,box4,box6,box8 from grupper where art='DG' and kodenr='$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$tmp = substr($r['box1'], 1, 1) * 1;
		#		$rabatsats=$r['box6']*1;
		$formularsprog = $r['box4'];
		$valuta = $r['box3'];
		$b2b = $r['box8'];
		$r = db_fetch_array(db_select("select box2 from grupper where art='SM' and kodenr='$tmp' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$momssats = $r['box2'] * 1;
	} elseif ($konto_id) {
		print "<BODY onLoad=\"javascript:alert('Debitoren er ikke tilknyttet en debitorgruppe')\">\n";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=debitorkort.php?id=$konto_id&returside=../debitor/ordre.php&ordre_id=$id&fokus=$fokus?id=$id\">\n";
		exit;
	}
	// Her oprettes tilbudsnr
	if ($r = db_fetch_array(db_select("select * from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__))) {
		$r = db_fetch_array(db_select("select max(tilbudnr) as tilbudnr from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__));
		$tilbudsnummer = $r['tilbudnr'];
		$ny_tilbudnr = explode("-", $tilbudsnummer); // Her fjerner jeg '-', og laver '$ny_tilbudnr' til et array
		$ny_tilbudnr[1] = sprintf("%02s", ($ny_tilbudnr[1] + 1)); // Her lægges 1 til det sidste nummer. Bruger 'sprintf()' for at sikre et to cifret tal
		$tilbudnr = implode("-", $ny_tilbudnr); // Her sætter jeg begge numre sammen igen med bindestreg
	} else {
		$r = db_fetch_array(db_select("select sagsnr from sager where id = $sag_id", __FILE__ . " linje " . __LINE__));
		$tilbudnr = $r['sagsnr'] .= '-01'; // bindestreg foran tilbudsnr. database skal ændres fra integer til text
	}
	// Her laves nr. Nr bliver brugt til visning af tilbuds-liste i sager.php
	if ($r = db_fetch_array(db_select("select * from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__))) {
		$r = db_fetch_array(db_select("select max(nr) as nr from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__));
		$tilbud_nr = $r['nr'] + 1;
	} else {
		$tilbud_nr = '1';
	}
	// Her hentes oplysninger fra sager
	$r = db_fetch_array(db_select("select * from sager where id='$sag_id'", __FILE__ . " linje " . __LINE__));
	$sagsnr = $r['sagsnr'];
	$konto_id = $r['konto_id'];
	//$firmanavn=htmlspecialchars($r['firmanavn']);
	//$addr1=htmlspecialchars($r['addr1']);
	//$addr2=htmlspecialchars($r['addr2']);
	//$postnr=$r['postnr'];
	//$bynavn=htmlspecialchars($r['bynavn']);
	//$beskrivelse=htmlspecialchars($r['beskrivelse']);
	//$omfang=htmlspecialchars($r['omfang']);
	$udf_firmanavn = $r['udf_firmanavn']; // htmlspecialchars
	$udf_addr1 = $r['udf_addr1']; // htmlspecialchars
	$udf_addr2 = $r['udf_addr2']; // htmlspecialchars
	$udf_postnr = $r['udf_postnr'];
	$udf_bynavn = $r['udf_bynavn']; // htmlspecialchars
	$kundeordnr = $r['kunde_ref_nr']; #20170223
	if ($sag_id) {
		$kontakt = $r['kontakt']; // htmlspecialchars # 20140821-1
		$r = db_fetch_array(db_select("select * from ansatte where navn='$kontakt' and konto_id='$konto_id'", __FILE__ . " linje " . __LINE__));
		$kontakt_tlf = $r['mobil']; #20160127
	}
	//$ref=htmlspecialchars($r['ref']);
	//$oprettet_af=htmlspecialchars($r['oprettet_af']);
	//$dato=date("d-m-y",$r['tidspkt']);
	//$tid=date("H:i",$r['tidspkt']);
	//$status=$r['status'];

	if ((!$id) && ($firmanavn)) {
		$ordrenr = get_next_order_number('DO');

		$ordredate = date("Y-m-d");
		$tidspkt = date("U");
		$default_procenttillag = (float)$default_procenttillag;
		($lev_firmanavn) ? $vis_lev_addr = 'on' : $vis_lev_addr = '';
		$afd = get_settings_value('afd', 'brugerAfd', 1, $bruger_id);
		$afd = (int)$afd;
		db_modify("insert into ordrer (ordrenr,konto_id,kontonr,firmanavn,addr1,addr2,postnr,bynavn,land,betalingsdage,betalingsbet,cvrnr,ean,institution,email,mail_fakt,notes,art,ordredate,momssats,hvem,tidspkt,ref,valuta,sprog,kontakt,kontakt_tlf,pbs,status,restordre,lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_kontakt,vis_lev_addr,felt_1,felt_2,felt_3,felt_4,felt_5,sag_id,tilbudnr,datotid,nr,returside,sagsnr,procenttillag,kundeordnr,afd) values ($ordrenr,'$konto_id','$kontonr','$firmanavn','$addr1','$addr2','$postnr','$bynavn','$land','$betalingsdage','$betalingsbet','$cvrnr','$ean','$institution','$email','$mail_fakt','$notes','DO','$ordredate','$momssats','$brugernavn','$tidspkt','$ref','$valuta','$formularsprog','$kontakt','$kontakt_tlf','$pbs','0','0','$udf_firmanavn','$udf_addr1','$udf_addr2','$udf_postnr','$udf_bynavn','$lev_kontakt','$vis_lev_addr','$felt_1','$felt_2','$felt_3','$felt_4','$felt_5','$sag_id','$tilbudnr','$tidspkt','$tilbud_nr','$returside','$sagsnr','$default_procenttillag','$kundeordnr','$afd')", __FILE__ . " linje " . __LINE__);
		$query = db_select("select id from ordrer where kontonr='$kontonr' and ordredate='$ordredate' order by id desc", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query))
			$id = $row['id'];
	}
	//} 
	return ($id);
}

function lagervaerdi($ordre_id)
{
	global $brugernavn;
	global $db, $db_skriv_id;
	global $regnaar;

	$x = 0;
	$y = 0;
	$vkob = array();
	$lagre = array();
	$q = db_select("select * from grupper where art = 'VG' and fiscal_year = '$regnaar' order by box2", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($r['box2']) {
			if (!in_array($r['box2'], $lagre)) {
				$lagertilg[$x] = $r['box2'];
				$lagerafg[$x] = $r['box2'];
				$lagervaerdi[$x] = 0;
				$x++;
			}
			if (!in_array($r['box3'], $vkob)) {
				$vkob[$y] = $r['box3'];
				$y++;
			}
		}
	}
	for ($x = 0; $x < count($lagre); $x++) {
		$q = db_select("select kodenr from grupper where art = 'VG' and box2 = '$lagre[$x]' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$q2 = db_select("select beholdning,kostpris from varer where gruppe = '$r[kodenr]'", __FILE__ . " linje " . __LINE__);
			while ($r2 = db_fetch_array($q2)) {
				$lagervaerdi[$x] += $r2['beholdning'] * $r2['kostpris'];
			}
		}
	}
	for ($x = 0; $x < count($lagre); $x++) {
		$r = db_fetch_array($q = db_select("select saldo from kontoplan where kontonr = '$lagre[$x]' and regnskabsaar = '$regnaar'", __FILE__ . " linje " . __LINE__));
		/* if ($r['saldo']!=$lagervaerdi[$x]){
						   echo "Lagerdiff! Værdi er:$r[saldo] bør være $lagervaerdi[$x]<br>";
					   } */
	}
}

function opret_ordre_kopi($sag_id, $konto_id)
{ #20140730
	global $brugernavn;
	global $db, $db_skriv_id, $default_procenttillag;
	global $sprog_id;
	global $regnaar;

	# SST-967 the caller's case and customer win here too: the address is only a fallback.
	if (!$konto_id) $konto_id = (int) ifset($_GET, 'konto_id', 0);
	if (!$sag_id) $sag_id = (int) ifset($_GET, 'sag_id', 0);
	$ordre_id = (int) ifset($_GET, 'ordre_id', 0);
	$returside = urlencode("../sager/sager.php?funktion=vis_sag&amp;sag_id=$sag_id&amp;konto_id=$konto_id");

	$query = db_select("select * from adresser where id = '$konto_id'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		$kontonr = $row['kontonr'];
		$firmanavn = db_escape_string($row['firmanavn']);
		$addr1 = db_escape_string($row['addr1']);
		$addr2 = db_escape_string($row['addr2']);
		$postnr = trim($row['postnr']);
		$bynavn = trim($row['bynavn']);
		if ($postnr && !$bynavn)
			$bynavn = bynavn($postnr);
		$bynavn = db_escape_string($bynavn);
		$postnr = db_escape_string($postnr);
		$land = db_escape_string($row['land']);
		$betalingsdage = $row['betalingsdage'];
		$betalingsbet = db_escape_string($row['betalingsbet']);
		$cvrnr = db_escape_string($row['cvrnr']);
		$ean = db_escape_string($row['ean']);
		$institution = db_escape_string($row['institution']);
		$email = db_escape_string($row['email']);
		$mail_fakt = $row['mailfakt'];
		if ($row['pbs_nr'] > 0) {
			$pbs_nr = $row['pbs_nr'];
			$pbs = 'bs';
		}
		$kontakt = db_escape_string($row['kontakt']);
		$notes = db_escape_string($row['notes']);
		$gruppe = db_escape_string($row['gruppe']);
		$kontoansvarlig = db_escape_string($row['kontoansvarlig']);

		$lev_firmanavn = db_escape_string($row['lev_firmanavn']);
		$lev_addr1 = db_escape_string($row['lev_addr1']);
		$lev_addr2 = db_escape_string($row['lev_addr2']);
		$lev_postnr = trim($row['lev_postnr']);
		$lev_bynavn = trim($row['lev_bynavn']);
		if ($lev_postnr && !$lev_bynavn)
			$lev_bynavn = bynavn($lev_postnr);
		$lev_bynavn = db_escape_string($lev_bynavn);
		$lev_postnr = db_escape_string($lev_postnr);
		$lev_land = db_escape_string($row['lev_land']);
		$lev_kontakt = db_escape_string($row['lev_kontakt']);


		(findtekst(244, $sprog_id) == findtekst(255, $sprog_id)) ? $felt_1 = db_escape_string($row['felt_1']) : $felt_1 = '';
		(findtekst(245, $sprog_id) == findtekst(256, $sprog_id)) ? $felt_2 = db_escape_string($row['felt_2']) : $felt_2 = '';
		(findtekst(246, $sprog_id) == findtekst(257, $sprog_id)) ? $felt_3 = db_escape_string($row['felt_3']) : $felt_3 = '';
		(findtekst(247, $sprog_id) == findtekst(258, $sprog_id)) ? $felt_4 = db_escape_string($row['felt_4']) : $felt_4 = '';
		(findtekst(248, $sprog_id) == findtekst(259, $sprog_id)) ? $felt_5 = db_escape_string($row['felt_5']) : $felt_5 = '';
	}
	if ($kontoansvarlig) {
		$query = db_select("select navn from ansatte where id='$kontoansvarlig'", __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		$ref = $row['navn'];
	} else {
		$row = db_fetch_array(db_select("select ansat_id from brugere where brugernavn = '$brugernavn'", __FILE__ . " linje " . __LINE__));
		if ($row['ansat_id']) {
			$row = db_fetch_array(db_select("select navn from ansatte where id = $row[ansat_id]", __FILE__ . " linje " . __LINE__));
			if ($row['navn']) {
				$ref = $row['navn'];
			}
		}
	}
	if ($gruppe) {
		$r = db_fetch_array(db_select("select box1,box3,box4,box6,box8 from grupper where art='DG' and kodenr='$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$tmp = substr($r['box1'], 1, 1) * 1;
		#		$rabatsats=$r['box6']*1;
		$formularsprog = $r['box4'];
		$valuta = $r['box3'];
		$b2b = $r['box8'];
		$r = db_fetch_array(db_select("select box2 from grupper where art='SM' and kodenr='$tmp' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$momssats = $r['box2'] * 1;
	} elseif ($konto_id) {
		print "<BODY onLoad=\"javascript:alert('Debitoren er ikke tilknyttet en debitorgruppe')\">\n";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=debitorkort.php?id=$konto_id&returside=../debitor/ordre.php&ordre_id=$id&fokus=$fokus?id=$id\">\n";
		exit;
	}
	// Her oprettes tilbudsnr
	if ($r = db_fetch_array(db_select("select * from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__))) {
		$r = db_fetch_array(db_select("select max(tilbudnr) as tilbudnr from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__));
		$tilbudsnummer = $r['tilbudnr'];
		$ny_tilbudnr = explode("-", $tilbudsnummer); // Her fjerner jeg '-', og laver '$ny_tilbudnr' til et array
		$ny_tilbudnr[1] = sprintf("%02s", ($ny_tilbudnr[1] + 1)); // Her lægges 1 til det sidste nummer. Bruger 'sprintf()' for at sikre et to cifret tal
		$tilbudnr = implode("-", $ny_tilbudnr); // Her sætter jeg begge numre sammen igen med bindestreg
	} else {
		$r = db_fetch_array(db_select("select sagsnr from sager where id = $sag_id", __FILE__ . " linje " . __LINE__));
		$tilbudnr = $r['sagsnr'] .= '-01'; // bindestreg foran tilbudsnr. database skal ændres fra integer til text
	}
	// Her laves nr. Nr bliver brugt til visning af tilbuds-liste i sager.php
	if ($r = db_fetch_array(db_select("select * from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__))) {
		$r = db_fetch_array(db_select("select max(nr) as nr from ordrer where sag_id='$sag_id'", __FILE__ . " linje " . __LINE__));
		$tilbud_nr = $r['nr'] + 1;
	} else {
		$tilbud_nr = '1';
	}
	// Her hentes oplysninger fra sager
	$r = db_fetch_array(db_select("select * from sager where id='$sag_id'", __FILE__ . " linje " . __LINE__));
	$sagsnr = $r['sagsnr'];
	//$konto_id=$r['konto_id'];
	//$firmanavn=htmlspecialchars($r['firmanavn']);
	//$addr1=htmlspecialchars($r['addr1']);
	//$addr2=htmlspecialchars($r['addr2']);
	//$postnr=$r['postnr'];
	//$bynavn=htmlspecialchars($r['bynavn']);
	//$beskrivelse=htmlspecialchars($r['beskrivelse']);
	//$omfang=htmlspecialchars($r['omfang']);
	$udf_firmanavn = htmlspecialchars($r['udf_firmanavn']);
	$udf_addr1 = htmlspecialchars($r['udf_addr1']);
	$udf_addr2 = htmlspecialchars($r['udf_addr2']);
	$udf_postnr = $r['udf_postnr'];
	$udf_bynavn = htmlspecialchars($r['udf_bynavn']);
	$sag_kontakt = htmlspecialchars($r['kontakt']);
	if ($sag_kontakt) { #20160201
		$kontakt = $sag_kontakt;
		$r = db_fetch_array(db_select("select * from ansatte where navn='$kontakt' and konto_id='$konto_id'", __FILE__ . " linje " . __LINE__));
		$kontakt_tlf = $r['mobil'];
	} elseif ($kontakt && !$sag_kontakt) {
		$r = db_fetch_array(db_select("select * from ansatte where navn='$kontakt' and konto_id='$konto_id'", __FILE__ . " linje " . __LINE__));
		$kontakt_tlf = $r['mobil'];
	}
	//$ref=htmlspecialchars($r['ref']);
	//$oprettet_af=htmlspecialchars($r['oprettet_af']);
	//$dato=date("d-m-y",$r['tidspkt']);
	//$tid=date("H:i",$r['tidspkt']);
	//$status=$r['status'];
	/*
					  cho "konto_id: $konto_id<br>"; #exit();
					  cho "kontakt: $kontakt<br>"; #exit();
					  cho "sag_kontakt: $sag_kontakt<br>"; #exit();
					  cho "kontakt_tlf: $kontakt_tlf<br>"; exit();
					  */
	if ((!$id) && ($firmanavn)) {
		$ordrenr = get_next_order_number('DO');

		$ordredate = date("Y-m-d");
		$tidspkt = date("U");
		$default_procenttillag *= 1;
		($lev_firmanavn) ? $vis_lev_addr = 'on' : $vis_lev_addr = '';
		db_modify("insert into ordrer (ordrenr,konto_id,kontonr,firmanavn,addr1,addr2,postnr,bynavn,land,betalingsdage,betalingsbet,cvrnr,ean,institution,email,mail_fakt,notes,art,ordredate,momssats,hvem,tidspkt,ref,valuta,sprog,kontakt,kontakt_tlf,pbs,status,restordre,lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_kontakt,vis_lev_addr,felt_1,felt_2,felt_3,felt_4,felt_5,sag_id,tilbudnr,datotid,nr,returside,sagsnr,procenttillag) values ($ordrenr,'$konto_id','$kontonr','$firmanavn','$addr1','$addr2','$postnr','$bynavn','$land','$betalingsdage','$betalingsbet','$cvrnr','$ean','$institution','$email','$mail_fakt','$notes','DO','$ordredate','$momssats','$brugernavn','$tidspkt','$ref','$valuta','$formularsprog','$kontakt','$kontakt_tlf','$pbs','0','0','$udf_firmanavn','$udf_addr1','$udf_addr2','$udf_postnr','$udf_bynavn','$lev_kontakt','$vis_lev_addr','$felt_1','$felt_2','$felt_3','$felt_4','$felt_5','$sag_id','$tilbudnr','$tidspkt','$tilbud_nr','$returside','$sagsnr','$default_procenttillag')", __FILE__ . " linje " . __LINE__);

		$r = db_fetch_array(db_select("select max(id) as id from ordrer where sag_id = '$sag_id'", __FILE__ . " linje " . __LINE__));
		$nyordre_id = $r['id'];

		$x = 0;
		$q = db_select("select * from ordrelinjer where ordre_id = '$ordre_id'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$x++;
			$ordrelinje_id[$x] = $r['id'];
			$varenr_OT[$x] = db_escape_string($r['varenr']);
			$beskrivelse_OT[$x] = db_escape_string(trim($r['beskrivelse']));
			$enhed_OT[$x] = db_escape_string($r['enhed']);
			$posnr_OT[$x] = $r['posnr'];
			$pris_OT[$x] = $r['pris'];
			$rabat_OT[$x] = $r['rabat'];
			$lev_varenr_OT[$x] = db_escape_string($r['lev_varenr']);
			//$ordre_id[$x]=$r['ordre_id'];
			$serienr_OT[$x] = db_escape_string($r['serienr']);
			$vare_id_OT[$x] = trim($r['vare_id']);
			$antal_OT[$x] = $r['antal'];
			$leveres_OT[$x] = $r['leveres'];
			$leveret_OT[$x] = $r['leveret'];
			$bogf_konto_OT[$x] = $r['bogf_konto'];
			$oprettet_af_OT[$x] = db_escape_string(trim($r['oprettet_af']));
			$bogfort_af_OT[$x] = db_escape_string(trim($r['bogfort_af']));
			$hvem_OT[$x] = db_escape_string($r['hvem']);
			$tidspkt_OT[$x] = db_escape_string($r['tidspkt']);
			$kred_linje_id_OT[$x] = $r['kred_linje_id'];
			$momsfri_OT[$x] = $r['momsfri'];
			$momssats_OT[$x] = $r['momssats'];
			$kostpris_OT[$x] = $r['kostpris'];
			$samlevare_OT[$x] = $r['samlevare'];
			$projekt_OT[$x] = db_escape_string($r['projekt']);
			$m_rabat_OT[$x] = $r['m_rabat'];
			$rabatgruppe_OT[$x] = $r['rabatgruppe'];
			$folgevare_OT[$x] = $r['folgevare'];
			$kdo_OT[$x] = $r['kdo'];
			$rabatart_OT[$x] = $r['rabatart'];
			$variant_id_OT[$x] = db_escape_string($r['variant_id']);
			$procent_OT[$x] = $r['procent'];
			$lager_OT[$x] = $r['lager'] * 1;
		}
		$ordrelinjeantal = $x;

		for ($x = 1; $x <= count($ordrelinje_id); $x++) {
			if ($ordrelinje_id[$x]) {
				//print_r($ordrelinje_id);exit();
				if ($pris_OT[$x] != NULL) {
					$pris_tbl[$x] = "pris,";
					$pris_value[$x] = "'$pris_OT[$x]',";
				} else {
					$pris_tbl[$x] = NULL;
					$pris_value[$x] = NULL;
				}
				if ($rabat_OT[$x] != NULL) {
					$rabat_tbl[$x] = "rabat,";
					$rabat_value[$x] = "'$rabat_OT[$x]',";
				} else {
					$rabat_tbl[$x] = NULL;
					$rabat_value[$x] = NULL;
				}
				if ($vare_id_OT[$x] != NULL) {
					$vare_id_tbl[$x] = "vare_id,";
					$vare_id_value[$x] = "'$vare_id_OT[$x]',";
				} else {
					$vare_id_tbl[$x] = NULL;
					$vare_id_value[$x] = NULL;
				}
				if ($antal_OT[$x] != NULL) {
					$antal_tbl[$x] = "antal,";
					$antal_value[$x] = "'$antal_OT[$x]',";
				} else {
					$antal_tbl[$x] = NULL;
					$antal_value[$x] = NULL;
				}
				if ($leveres_OT[$x] != NULL) {
					$leveres_tbl[$x] = "leveres,";
					$leveres_value[$x] = "'$leveres_OT[$x]',";
				} else {
					$leveres_tbl[$x] = NULL;
					$leveres_value[$x] = NULL;
				}
				if ($leveret_OT[$x] != NULL) {
					$leveret_tbl[$x] = "leveret,";
					$leveret_value[$x] = "'$leveret_OT[$x]',";
				} else {
					$leveret_tbl[$x] = NULL;
					$leveret_value[$x] = NULL;
				}
				if ($bogf_konto_OT[$x] != NULL) {
					$bogf_konto_tbl[$x] = "bogf_konto,";
					$bogf_konto_value[$x] = "'$bogf_konto_OT[$x]',";
				} else {
					$bogf_konto_tbl[$x] = NULL;
					$bogf_konto_value[$x] = NULL;
				}
				if ($kred_linje_id_OT[$x] != NULL) {
					$kred_linje_id_tbl[$x] = "kred_linje_id,";
					$kred_linje_id_value[$x] = "'$kred_linje_id_OT[$x]',";
				} else {
					$kred_linje_id_tbl[$x] = NULL;
					$kred_linje_id_value[$x] = NULL;
				}
				if ($momssats_OT[$x] != NULL) {
					$momssats_tbl[$x] = "momssats,";
					$momssats_value[$x] = "'$momssats_OT[$x]',";
				} else {
					$momssats_tbl[$x] = NULL;
					$momssats_value[$x] = NULL;
				}
				if ($kostpris_OT[$x] != NULL) {
					$kostpris_tbl[$x] = "kostpris,";
					$kostpris_value[$x] = "'$kostpris_OT[$x]',";
				} else {
					$kostpris_tbl[$x] = NULL;
					$kostpris_value[$x] = NULL;
				}
				if ($m_rabat_OT[$x] != NULL) {
					$m_rabat_tbl[$x] = "m_rabat,";
					$m_rabat_value[$x] = "'$m_rabat_OT[$x]',";
				} else {
					$m_rabat_tbl[$x] = NULL;
					$m_rabat_value[$x] = NULL;
				}
				if ($rabatgruppe_OT[$x] != NULL) {
					$rabatgruppe_tbl[$x] = "rabatgruppe,";
					$rabatgruppe_value[$x] = "'$rabatgruppe_OT[$x]',";
				} else {
					$rabatgruppe_tbl[$x] = NULL;
					$rabatgruppe_value[$x] = NULL;
				}
				if ($folgevare_OT[$x] != NULL) {
					$folgevare_tbl[$x] = "folgevare,";
					$folgevare_value[$x] = "'$folgevare_OT[$x]',";
				} else {
					$folgevare_tbl[$x] = NULL;
					$folgevare_value[$x] = NULL;
				}
				$qtxt = "insert into ordrelinjer ";
				$qtxt .= "(varenr,beskrivelse,enhed,posnr,$pris_tbl[$x] $rabat_tbl[$x] lev_varenr,ordre_id,serienr,";
				$qtxt .= "$vare_id_tbl[$x] $antal_tbl[$x] $leveres_tbl[$x] $leveret_tbl[$x] $bogf_konto_tbl[$x] oprettet_af,bogfort_af,hvem,tidspkt,";
				$qtxt .= "$kred_linje_id_tbl[$x] momsfri,$momssats_tbl[$x] $kostpris_tbl[$x] samlevare,projekt,";
				$qtxt .= "$m_rabat_tbl[$x] $rabatgruppe_tbl[$x] $folgevare_tbl[$x] kdo,rabatart,variant_id,procent,lager)";
				$qtxt .= " values ";
				$qtxt .= "('$varenr_OT[$x]','$beskrivelse_OT[$x]','$enhed_OT[$x]','$posnr_OT[$x]',$pris_value[$x] $rabat_value[$x] '$lev_varenr_OT[$x]',";
				$qtxt .= "'$nyordre_id','$serienr_OT[$x]',";
				$qtxt .= "$vare_id_value[$x] $antal_value[$x] $leveres_value[$x] $leveret_value[$x] $bogf_konto_value[$x] '$oprettet_af_OT[$x]',";
				$qtxt .= "'$bogfort_af_OT[$x]','$hvem_OT[$x]','$tidspkt_OT[$x]',$kred_linje_id_value[$x] '$momsfri_OT[$x]',";
				$qtxt .= "$momssats_value[$x] $kostpris_value[$x] '$samlevare_OT[$x]','$projekt_OT[$x]',";
				$qtxt .= "$m_rabat_value[$x] $rabatgruppe_value[$x] $folgevare_value[$x] '$kdo_OT[$x]',";
				$qtxt .= "'$rabatart_OT[$x]','$variant_id_OT[$x]','$procent_OT[$x]',$lager_OT[$x])";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}

		$query = db_select("select id from ordrer where kontonr='$kontonr' and ordredate='$ordredate' order by id desc", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query))
			$id = $row['id'];
	}
	//} 
	return ($id);
} #endfunc opret_ordre_kopi
/*
function saet_afrund($id,$sum,$moms,$difkto) {
	$diff=0;
	$tmp1=afrund($sum+$moms,2);
	$tmp2=pos_afrund($tmp1,$difkto);
	if ($afrunding=$tmp2-$tmp1) {
		if ($moms) {
			$afrundingsmoms=afrund($afrunding*($moms*100/$sum)/100,2);
			$afrunding=afrund($afrunding-$afrundingsmoms,2);
		} 
		$diff=$afrunding;
	}
	db_modify("insert into ordrelinjer (posnr,antal,pris,rabat,procent,ordre_id,bogf_konto,beskrivelse,projekt,saet) values ('0','1', '$afrunding', 0,100, '$id', '$difkto','Afrunding','0','0')",__FILE__ . " linje " . __LINE__);
	db_modify("update ordrer set sum = sum+$afrunding,moms=moms+$afrundingsmoms where id='$id'",__FILE__ . " linje " . __LINE__);
}
*/
function opret_saet($id, $master_id, $saetpris, $momssats, $antal_ny, $incl_moms, $lager)
{
	global $regnaar;

	gendan_saet($id);
	if (!$antal_ny && $antal_ny != '0')
		$antal_ny = 1;
	$antal_ny *= 1;
	if (!$antal_ny)
		return 0;
	$saetpris *= $antal_ny;
	if (!$saetpris) {
		$r = db_fetch_array(db_select("select salgspris from varer where id = '$master_id'", __FILE__ . " linje " . __LINE__));
		$saetpris = $r['salgspris'];
		if ($incl_moms) {
			$r = db_fetch_array(db_select("select momssats from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
			$momssats = $r['momssats'];
			$saetpris += $saetpris * $momssats / 100;
		}
	}
	if (!$momssats && $incl_moms) {
		$r = db_fetch_array(db_select("select momssats from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
		$momssats = $r['momssats'];
		$saetpris += $saetpris * $momssats / 100;
	}
	$r = db_fetch_array(db_select("select max(saet) as saetnr from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__));
	$saetnr = $r['saetnr'] + 1;
	$normalsum = 0;

	$x = 0;
	$qtxt = "select vare_id,antal from styklister where indgaar_i = '$master_id' order by posnr";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$vare_id[$x] = $r['vare_id'];
		$antal[$x] = $r['antal'] * $antal_ny;
		$x++;
	}
	$y = $x;
	for ($x = 0; $x < count($vare_id); $x++) { #20220602
		$qtxt = "select vare_id,antal from styklister where indgaar_i = '$vare_id[$x]' order by posnr";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$vare_id[$y] = $r['vare_id'];
			$antal[$y] = $r['antal'] * $antal[$x];
			$y++;
		}
	}
	for ($x = 0; $x < count($vare_id); $x++) {
		$qtxt = "select varer.id,varer.varenr,varer.salgspris,varer.beskrivelse,varer.gruppe,grupper.box7 ";
		$qtxt .= "from varer,grupper where varer.id = '$vare_id[$x]' and grupper.kodenr=varer.gruppe";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$varenr[$x] = $r['varenr'];
		$pris[$x] = afrund($r['salgspris'], 2);
		$beskrivelse[$x] = $r['beskrivelse'];
		$momsfri[$x] = $r['box7'];
		if ($incl_moms && $momssats && !$momsfri[$x]) {
			$pris[$x] += afrund($pris[$x] * $momssats / 100, 3);
		}
		$linjepris[$x] = afrund($antal[$x] * $pris[$x], 3);
		$normalsum += $linjepris[$x];
	}
	$rabat = $normalsum - $saetpris;
	$rabat = afrund($rabat * 100 / $normalsum, 3);
	$tjeksum = 0;
	for ($x = 0; $x < count($vare_id); $x++) {
		opret_ordrelinje($id, $vare_id[$x], $varenr[$x], $antal[$x], '', $pris[$x], $rabat, 100, 'PO', '', '', '0', $incl_moms, '', '', '', $saetnr, '', '', $lager, __LINE__);

		$linjesum = $antal[$x] * $pris[$x];
		$linjesum -= afrund($linjesum * $rabat / 100, 3);
		$tjeksum += $linjesum;
	}
	$diff = afrund($saetpris - $tjeksum, 3);
	$r = db_fetch_array(db_select("select id,varenr,salgspris,beskrivelse from varer where id = '$master_id'", __FILE__ . " linje " . __LINE__));
	$lineDiscount = $momssats * 100 / (100 + $momssats); // Giver umiddelbart ikke mening, men det skyldes at selve samlevaren ikke er momsbelagt.
	$lineDiscount = 0; #20220602
	opret_ordrelinje($id, $r['id'], $r['varenr'], 1, '', $diff, $lineDiscount, 100, 'PO', '', '', '0', $incl_moms, '', '', '', $saetnr, '', '', $lager, __LINE__);
	$lev_varenr = $saetpris . "|" . $rabat;
	db_modify("update ordrelinjer set samlevare='on',lev_varenr='$lev_varenr',kostpris='0' where ordre_id='$id' and saet='$saetnr' and vare_id='$master_id'", __FILE__ . " linje " . __LINE__);
	$qtxt = "select antal,pris,rabat from ordrelinjer where ordre_id='$id' and saet='$saetnr' and vare_id='$master_id'<br>";


} #endfunc opret_saet

function gendan_saet($id)
{
	$qtxt = "select box2 from grupper where art = 'DIV' and kodenr = '3'";
	($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $rabatvare_id = $r['box2'] : $rabatvare_id = 0;
	$qtxt = "select id,varenr from ordrelinjer where vare_id = '$rabatvare_id' and ordre_id = $id";
	if ($rabatvare_id && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		/* echo "Fjerner rabatvare $r[varenr]"; */
		db_modify("update ordrelinjer set rabat = '0' where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
		db_modify("delete from ordrelinjer where id='$r[id]'", __FILE__ . " linje " . __LINE__);
		$qtxt = "select id,lev_varenr from ordrelinjer where ordre_id = '$id' and saet > '0' order by saet,samlevare desc";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['lev_varenr'])
				list($saetsum, $rabat) = explode("|", $r['lev_varenr']);
			if (is_numeric($rabat)) {
				db_modify("update ordrelinjer set rabat = '$rabat' where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
			}
		}
	}
	#fclose($log);
} # endfunc gendan_saet

// --- Out-of-stock warning helpers ----------------------------------------
// Returns localized strings for the warning popup, settings UI and log
// banner. sprog_id == 2 -> English, otherwise Danish (the default).
function stock_warning_texts($sprog_id = null)
{
	if ($sprog_id === null && isset($GLOBALS['sprog_id'])) $sprog_id = $GLOBALS['sprog_id'];
	$en = ((int)$sprog_id === 2);
	if ($en) {
		return array(
			'popup_title'         => 'Item low stock',
			'popup_text'          => 'This item has low or no stock - do you still want to proceed with the sale?',
			'btn_no'              => 'No',
			'btn_yes'             => 'Yes, continue',
			'note_title'          => 'Reason required',
			'note_text'           => 'Please enter a reason for selling an out-of-stock item:',
			'note_placeholder'    => 'E.g.: expected back in stock on XX, or customer informed of delay',
			'btn_cancel'          => 'Cancel',
			'btn_confirm'         => 'Confirm sale',
			'error_required'      => 'A reason is required.',
			'setting_label'       => 'Warn when selling out-of-stock items (popup + reason)',
			'setting_title'       => 'Shows a popup and requires an approval note when an out-of-stock item is added to a POS or Debtor order. The approval is logged on the order.',
			'banner_text'         => 'Out-of-stock sales',
			'banner_suffix'       => 'approval(s) logged - click for details',
			'log_heading'         => 'Out-of-stock sales - approvals',
			'col_time'            => 'Time',
			'col_employee'        => 'Employee',
			'col_varenr'          => 'Item no.',
			'col_item'            => 'Item',
			'col_note'            => 'Reason',
			'log_empty'           => 'No out-of-stock approvals logged for this order.',
		);
	}
	return array(
		'popup_title'         => 'Vare er lav eller ikke på lager',
		'popup_text'          => 'Denne vare er lav eller ikke på lager - ønsker du alligevel at fortsætte med salget?',
		'btn_no'              => 'Nej',
		'btn_yes'             => 'Ja, fortsæt',
		'note_title'          => 'Begrundelse påkrævet',
		'note_text'           => 'Angiv venligst en begrundelse for at sælge en udsolgt vare:',
		'note_placeholder'    => 'Fx: Varen forventes hjem d. XX, eller kunden er informeret om forsinkelse',
		'btn_cancel'          => 'Annullér',
		'btn_confirm'         => 'Bekræft salg',
		'error_required'      => 'Begrundelse er påkrævet.',
		'setting_label'       => 'Advar ved salg af udsolgte varer (popup + begrundelse)',
		'setting_title'       => 'Aktiverer popup-advarsel og krav om begrundelse ved salg af udsolgte varer i både POS og Debitor/Ordre. Godkendelsen logges på ordren.',
		'banner_text'         => 'Salg af udsolgte varer',
		'banner_suffix'       => 'godkendelse(r) loggede - klik for detaljer',
		'log_heading'         => 'Salg af udsolgte varer - godkendelser',
		'col_time'            => 'Tidspunkt',
		'col_employee'        => 'Medarbejder',
		'col_varenr'          => 'Varenr',
		'col_item'            => 'Vare',
		'col_note'            => 'Begrundelse',
		'log_empty'           => 'Ingen godkendelser registreret for denne ordre.',
	);
}

function is_stock_warning_enabled()
{
	// Make sure the log table exists before any caller starts querying it.
	// Migration may not have run on older databases; without this the missing
	// relation can break print/PDF headers and quick-invoice flows.
	if (function_exists('_sw_ensure_log_table')) _sw_ensure_log_table();
	if (function_exists('get_settings_value')) {
		return get_settings_value("stockWarningEnabled", "ordre", "off") === "on";
	}
	$r = db_fetch_array(db_select("select var_value from settings where var_name = 'stockWarningEnabled' and grp = 'ordre'", __FILE__ . " linje " . __LINE__));
	return ($r && $r['var_value'] === 'on');
}

// Self-healing schema check: creates order_stock_warning_log if it doesn't
// exist yet. Cached so it only runs the existence query once per request.
function _sw_ensure_log_table()
{
	static $checked = false;
	if ($checked) return true;
	$checked = true;
	$r = @db_fetch_array(@db_select("SELECT table_name FROM information_schema.tables WHERE table_name='order_stock_warning_log' LIMIT 1", __FILE__ . " linje " . __LINE__));
	if ($r) return true;
	@db_modify("CREATE TABLE IF NOT EXISTS order_stock_warning_log (
		id serial NOT NULL,
		ordre_id integer NOT NULL,
		linje_id integer NULL,
		vare_id integer NULL,
		varenr varchar(50) NULL,
		beskrivelse varchar(255) NULL,
		beholdning numeric(15,3) NULL,
		min_lager numeric(15,3) NULL,
		employee_id integer NULL,
		employee_name varchar(100) NULL,
		note text NOT NULL,
		logged_at timestamp DEFAULT CURRENT_TIMESTAMP,
		PRIMARY KEY (id)
	)", __FILE__ . " linje " . __LINE__);
	@db_modify("CREATE INDEX IF NOT EXISTS idx_oswl_ordre ON order_stock_warning_log(ordre_id)", __FILE__ . " linje " . __LINE__);
	return true;
}

function check_stock_warning($vare_id, $sale_qty = 0)
{
	$result = array('out_of_stock' => false, 'beholdning' => 0, 'min_lager' => 0, 'beskrivelse' => '', 'varenr' => '', 'projected_beholdning' => 0);
	if (!$vare_id || !is_numeric($vare_id)) return $result;
	$vare_id = (int)$vare_id;
	$r = db_fetch_array(db_select("select varenr, beskrivelse, beholdning, min_lager, gruppe from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
	if (!$r) return $result;
	$result['varenr']      = $r['varenr'];
	$result['beskrivelse'] = $r['beskrivelse'];
	$gruppe = $r['gruppe'];
	// Current stock must be read the SAME way the order lines display it (and
	// the red-highlight uses): the sum across all warehouses in lagerstatus.
	// varer.beholdning is a separate field that drifts from the real per-warehouse
	// total on multi-warehouse setups, so relying on it made the popup miss sales
	// that bring stock below minimum. Fall back to varer.beholdning only when the
	// item has no per-warehouse rows at all (single-stock / lagerstatus not used).
	$rStock = db_fetch_array(db_select("select sum(beholdning) as qty from lagerstatus where vare_id = '$vare_id'", __FILE__ . " linje " . __LINE__));
	$beholdning = ($rStock && $rStock['qty'] !== null) ? (float)$rStock['qty'] : (float)$r['beholdning'];
	$result['beholdning']  = $beholdning;
	// Trigger rule: stock-tracked item where the proposed sale would leave the
	// remaining stock below the product minimum. The threshold is the product's
	// own min_lager; products without one fall back to 'Standard minimumsbeholdning'.
	$minStock = (float)$r['min_lager'];
	if ($minStock <= 0) $minStock = _sw_standard_min_stock();
	$result['min_lager'] = $minStock;
	$saleQty = is_numeric($sale_qty) ? (float)$sale_qty : 0;
	$projectedStock = $beholdning - $saleQty;
	$result['projected_beholdning'] = $projectedStock;
	$r2 = db_fetch_array(db_select("select kodenr from grupper where art = 'VG' and box8 = 'on' and kodenr = '$gruppe'", __FILE__ . " linje " . __LINE__));
	if ($r2 && $projectedStock < $minStock) {
		$result['out_of_stock'] = true;
	}
	return $result;
}

// 'Standard minimumsbeholdning' from Varerelaterede valg (systemdata/diverse).
// Used as threshold fallback for products without their own min_lager.
function _sw_standard_min_stock()
{
	static $cached = null;
	if ($cached !== null) return $cached;
	$cached = 0;
	$r = db_fetch_array(db_select("select var_value from settings where var_name = 'min_beholdning' and var_grp = 'productOptions'", __FILE__ . " linje " . __LINE__));
	if ($r && is_numeric(trim($r['var_value']))) $cached = (float)trim($r['var_value']);
	return $cached;
}

// Persist an approval log entry for an out-of-stock sale.
function log_stock_warning($ordre_id, $vare_id, $note, $linje_id = null)
{
	global $brugernavn;
	if (function_exists('_sw_ensure_log_table')) _sw_ensure_log_table();
	if (!$ordre_id || $note === null || trim($note) === '') return false;
	$ordre_id = (int)$ordre_id;
	$vare_id  = $vare_id ? (int)$vare_id : 0;
	$linje_id = $linje_id ? (int)$linje_id : 0;
	$info = check_stock_warning($vare_id);
	$varenr      = db_escape_string($info['varenr']);
	$beskrivelse = db_escape_string($info['beskrivelse']);
	$beholdning  = is_numeric($info['beholdning']) ? $info['beholdning'] : 0;
	$min_lager   = is_numeric($info['min_lager']) ? $info['min_lager'] : 0;
	$note_esc    = db_escape_string(trim($note));
	$emp_id = 0; $emp_name = '';
	if (isset($brugernavn) && $brugernavn) {
		$emp_name = db_escape_string($brugernavn);
		$r = db_fetch_array(db_select("select ansat_id from brugere where brugernavn = '$emp_name'", __FILE__ . " linje " . __LINE__));
		if ($r && $r['ansat_id']) {
			$emp_id = (int)$r['ansat_id'];
			$r2 = db_fetch_array(db_select("select navn from ansatte where id = '$emp_id'", __FILE__ . " linje " . __LINE__));
			if ($r2 && $r2['navn']) $emp_name = db_escape_string($r2['navn']);
		}
	}
	$linje_val = $linje_id ? "'$linje_id'" : "NULL";
	$qtxt = "insert into order_stock_warning_log (ordre_id, linje_id, vare_id, varenr, beskrivelse, beholdning, min_lager, employee_id, employee_name, note) values ('$ordre_id', $linje_val, '$vare_id', '$varenr', '$beskrivelse', '$beholdning', '$min_lager', '$emp_id', '$emp_name', '$note_esc')";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	return true;
}

function slet_ordre($ordre_id)
{
	global $regnaar;
	#20171031 ->
	$qtxt = "select status,ordrenr from ordrer where id='$ordre_id'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r['status'] > 2) {
		$txt = "Ordre $r[ordrenr] er faktureret og kan ikke slettes";
		print tekstboks($txt);
		return ($txt);
		exit;
	} else
		$ordrenr = $r['ordrenr'];

	$qtxt = "select id from batch_salg where ordre_id='$ordre_id' limit 1";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r['id'] > 2) {
		$txt = "Der er leveret varer på ordre $ordrenr - den kan ikke slettes";
		print tekstboks($txt);
		return ($txt);
		exit;
	}
	# <- 20171031
	$x = 0;
	$q = db_select("select kodenr from grupper where art = 'VG' and box8='on' and fiscal_year = '$regnaar' order by kodenr", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$gruppe[$x] = $r['kodenr'];
		$x++;
	}
	transaktion('begin');

	db_modify("delete from ordrelinjer where ordre_id=$ordre_id", __FILE__ . " linje " . __LINE__);
	db_modify("delete from ordrer where id=$ordre_id", __FILE__ . " linje " . __LINE__);
	db_modify("delete from shop_ordrer where saldi_id='$ordre_id'", __FILE__ . " linje " . __LINE__);

	$q = db_select("select id,batch_kob_id,antal,vare_id,lager from batch_salg where ordre_id = $ordre_id", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$batch_salg_id = $r['id'];
		$batch_kob_id = $r['batch_kob_id'];
		$antal = $r['antal'];
		$vare_id = $r['vare_id'];
		$lager = $r['lager'] * 1;

		$r = db_fetch_array(db_select("select gruppe from varer where id = $vare_id", __FILE__ . " linje " . __LINE__));
		if (in_array($r['gruppe'], $gruppe)) {
			if ($batch_kob_id) {
				$qtxt = "update batch_kob set rest=rest+$antal where id ='$batch_kob_id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			$qtxt = "update varer set beholdning=beholdning+$antal where id ='$vare_id'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			$qtxt = "update lagerstatus set beholdning=beholdning+$antal where vare_id ='$vare_id' and variant_id ='$variant_id' and lager='$lager'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
		$qtxt = "delete from batch_salg where id ='$batch_salg_id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
	transaktion('commit');
} #endfunc slet_ordre

if (!function_exists('find_nextfakt')) {
	function find_nextfakt($fakturadate, $nextfakt)
	{
		// Denne funktion finder diff mellem fakturadate & nextfakt, tillaegger diff til nextfakt og returnerer denne vaerdi. Hvis baade
		// fakturadate og netffaxt er sidste dag i de respektive maaneder vaelges ogsaa sidste dag i maaned i returvaerdien.
		list($faktaar, $faktmd, $faktdag) = explode("-", $fakturadate);
		list($nextfaktaar, $nextfaktmd, $nextfaktdag) = explode("-", $nextfakt);
		if (!checkdate($faktmd, $faktdag, $faktaar)) {
			/* echo "Fakturadato er ikke en gyldig dato<br>"; */
			exit;
		}
		if (!checkdate($nextfaktmd, $nextfaktdag, $nextfaktaar)) {
			/* echo "Genfaktureringsadato er ikke en gyldig dato<br>"; */
			exit;
		}

		$faktultimo = 0;
		$nextfaktultimo = 0;
		$tmp = $faktdag + 1;
		if (!checkdate($faktmd, $tmp, $faktaar))
			$faktultimo = 1; # hvis dagen efter fakturadag ikke findes fakureres ultimo"
		$tmp = $nextfaktdag + 1;
		if (!checkdate($nextfaktmd, $tmp, $nextfaktaar))
			$nextfaktultimo = 1;
		$faktmd_len = 31;
		while (!checkdate($faktmd, $faktmd_len, $faktaar))
			$faktmd_len--; #finder antal dage i fakturamaaneden
		$dagantal = $nextfaktdag - $faktdag;
		$md_antal = $nextfaktmd - $faktmd;
		$aar_antal = $nextfaktaar - $faktaar;
		if ($dagantal < 0) {
			$dagantal = $dagantal + $faktmd_len;
			$md_antal--;
		}
		while ($md_antal < 0) {
			$aar_antal--;
			$md_antal = $md_antal + 12;
		}
		$nextfaktaar = $nextfaktaar + $aar_antal;
		$nextfaktmd = $nextfaktmd + $md_antal;
		if ($nextfaktmd > 12) {
			$nextfaktaar++;
			$nextfaktmd = $nextfaktmd - 12;
		}
		if ($faktultimo && $nextfaktultimo) {# fast faktura sidste dag i md.
			$nextfaktdag = 31;
			if ($dagantal > 27)
				$nextfaktmd++;
			while (!checkdate($nextfaktmd, $nextfaktdag, $nextfaktaar))
				$nextfaktdag--;
		} else {
			$nextfaktdag = $nextfaktdag + $dagantal;
			if ($nextfaktdag > $faktmd_len) {
				while (!checkdate($nextfaktmd, $nextfaktdag, $nextfaktaar)) {
					$nextfaktmd++;
					if ($nextfaktmd > 12) {
						$nextfaktaar++;
						$nextfaktmd = 1;
					}
					if ($nextfaktdag > $faktmd_len) {
						$faktmd_len = 31; # 2017-01-03 + næste 3
						while (!checkdate($nextfaktmd, $faktmd_len, $nextfaktaar))
							$faktmd_len--;
						$nextfaktdag -= $faktmd_len;
						if ($nextfaktdag < 1)
							$nextfaktdag = 1; #20171101
					}
				}
			} else
				while (!checkdate($nextfaktmd, $nextfaktdag, $nextfaktaar))
					$nextfaktdag--;
		}
		$nextfakt = $nextfaktaar . "-" . $nextfaktmd . "-" . $nextfaktdag;
		return ($nextfakt);
	}
}# endfunc find_nextfakt							

if (!function_exists('registrer_betaling')) {
	function registrer_betaling($betalings_id, $ordre_id, $betalingstype, $amount, $valuta, $valutakurs, $terminal_ip)
	{
		global $db, $db_skriv_id, $regnaar, $sprog_id;

		$godkendt = NULL;

		if ($betalingstype == '!') {
			$termfile = "../temp/$db/$ordre_id-$betalings_id.txt";

			if (file_exists($termfile)) {
				$tf = fopen($termfile, 'r');
				list($korttype, $betalt) = explode(chr(9), trim(fgets($tf)));
				if ($betalt == $amount)
					$godkendt = 'OK';
			}
			$gf = fopen("../temp/$db/godkendt.txt", "a"); #20180816
			if ($godkendt) {
				$txt = "pos_ordre.php?id=$ordre_id&modtaget=$amount&korttype=$korttype&betaling=$korttype&godkendt=OK";
				fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s") . " $txt\n");
				fclose($gf);
				print "<meta http-equiv=\"refresh\" content=\"0;URL=$txt\">\n";
				exit;
			} else {
				$qtxt = "select box5 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$korttyper = explode(chr(9), $r['box5']);
				$qtxt = "select box5 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$betalingskort = explode(chr(9), $r['box5']);
				$indbetaling = 0;
				$qtxt = "select konto_id from ordrer where id = '$ordre_id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r['konto_id']) {
					$qtxt = "select count(id) as tmp from ordrelinjer where ordre_id = '$ordre_id'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if (!$r['tmp'])
						$indbetaling = $amount;
				}
				print "<table align='center'><tbody>";
				fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s"));
				fwrite($gf, " Fejlet betaling: ID $ordre_id  kr. " . dkdecimal($amount, 2) . " \n");
				$txt = "" . findtekst(1114, $sprog_id) . " " . dkdecimal($amount, 2) . ", hvor";
				print "<tr><td>$txt</td></tr>";
				$txt = findtekst(1114, $sprog_id);
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				$txt = findtekst(1113, $sprog_id);
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				$txt = findtekst(1112, $sprog_id);
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				$txt = findtekst(1111, $sprog_id);
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				$txt = findtekst(1109, $sprog_id);
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				$txt = "";
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				$txt = findtekst(1108, $sprog_id);
				#fwrite($gf,"$txt\n");
				print "<tr><td>$txt</td></tr>";
				print "<tr><td><br></td></tr>";
				fclose($gf);
				$txt = findtekst(1108, $sprog_id);
				for ($x = 0; $x < count($korttyper); $x++) {
					if ($betal_type != $korttyper[$x] && $betalingskort[$x]) {
						print "<tr><td align='center'><a href='pos_ordre.php?id=$ordre_id&modtaget=$amount&korttype=$korttyper[$x]&betaling=$korttyper[$x]&indbetaling=$indbetaling&godkendt=OK' onclick=\"return confirm('$txt')\"><button style=\"height:100px;width:300px;\">$korttyper[$x]</button></a></td></tr>";
					}
				}
				$txt = findtekst(1107, $sprog_id);
				print "<tr><td align='center'><br></td></tr>";
				print "<tr><td align='center'><a href='pos_ordre.php?id=$ordre_id&godkendt=afvist'onclick=\"return confirm('$txt')\"><button style=\"height:100px;width:300px;\">" . findtekst(1106, $sprog_id) . "</button></a></td></tr>";
				print "</tbody></table>";
			}
		}
		$gf = fopen("../temp/$db/godkendt.txt", "a"); #20180816
		if ($godkendt) {
			$txt = "pos_ordre.php?id=$ordre_id&modtaget=$amount&korttype=$korttype&betaling=$korttype&godkendt=OK";
			fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s") . " $txt\n");
			fclose($gf);
			print "<meta http-equiv=\"refresh\" content=\"0;URL=$txt\">\n";
			exit;
		} else {
			$qtxt = "select box5 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$korttyper = explode(chr(9), $r['box5']);
			$qtxt = "select box5 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$betalingskort = explode(chr(9), $r['box5']);
			$indbetaling = 0;
			$qtxt = "select konto_id from ordrer where id = '$ordre_id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			if ($r['konto_id']) {
				$qtxt = "select count(id) as tmp from ordrelinjer where ordre_id = '$ordre_id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if (!$r['tmp'])
					$indbetaling = $amount;
			}
			print "<table align='center'><tbody>";
			fwrite($gf, "\n" . __FILE__ . " " . __LINE__ . " " . date("H:i:s"));
			fwrite($gf, " Fejlet betaling: ID $ordre_id  kr. " . dkdecimal($amount, 2) . " \n");
			$txt = "" . findtekst(1114, $sprog_id) . " " . dkdecimal($amount, 2) . ", hvor";
			print "<tr><td>$txt</td></tr>";
			$txt = findtekst(1114, $sprog_id);
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			$txt = findtekst(1113, $sprog_id);
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			$txt = findtekst(1112, $sprog_id);
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			$txt = findtekst(1111, $sprog_id);
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			$txt = findtekst(1109, $sprog_id);
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			$txt = "";
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			$txt = findtekst(1108, $sprog_id);
			#fwrite($gf,"$txt\n");
			print "<tr><td>$txt</td></tr>";
			print "<tr><td><br></td></tr>";
			fclose($gf);
			$txt = findtekst(1108, $sprog_id);
			for ($x = 0; $x < count($korttyper); $x++) {
				if ($betal_type != $korttyper[$x] && $betalingskort[$x]) {
					print "<tr><td align='center'><a href='pos_ordre.php?id=$ordre_id&modtaget=$amount&korttype=$korttyper[$x]&betaling=$korttyper[$x]&indbetaling=$indbetaling&godkendt=OK' onclick=\"return confirm('$txt')\"><button style=\"height:100px;width:300px;\">$korttyper[$x]</button></a></td></tr>";
				}
			}
			$txt = findtekst(1107, $sprog_id);
			print "<tr><td align='center'><br></td></tr>";
			print "<tr><td align='center'><a href='pos_ordre.php?id=$ordre_id&godkendt=afvist'onclick=\"return confirm('$txt')\"><button style=\"height:100px;width:300px;\">" . findtekst(1106, $sprog_id) . "</button></a></td></tr>";
			/*
									print "<tr><td align='center'><hr style=\"width:250px;\"></td></tr>";
									print "<tr><td align='center'>B<a href='pos_ordre.php?id=$ordre_id&godkendt=afvist'><button style=\"width:250px;\">".findtekst(1105,$sprog_id)."</button></a></td></tr>";
									print "<tr><td align='center'><hr style=\"width:250px;\"></td></tr>";
									print "<tr><td align='center'>C<a href='pos_ordre.php?id=$ordre_id&godkendt=afvist'><button style=\"width:250px;\">".findtekst(1104,$sprog_id)."</button></a></td></tr>";
									if ($_SERVER['HTTPS']) $url='https://';
									else $url='http://';
									$url.=$_SERVER['SERVER_NAME'].$_SERVER['PHP_SELF'];
									if (isset($_COOKIE['salditerm']) && $_COOKIE['salditerm']) $terminal_ip=$_COOKIE['salditerm'];
									if ($terminal_ip=='box' || $terminal_ip=='saldibox') {
										$filnavn="http://saldi.dk/kasse/".$_SERVER['REMOTE_ADDR'].".ip";
										if ($fp=fopen($filnavn,'r')) {
											$terminal_ip=trim(fgets($fp));
											fclose ($fp);
										}
									} # else $terminal_ip=$printserver;
									print "<tr><td align='center'><hr style=\"width:250px;\"></td></tr>";
									print "<tr><td align='center'>D<a href='http://$terminal_ip/pointd/point.php?url=$url&id=$ordre_id'><button style=\"width:250px;\">".findtekst(1103,$sprog_id)."</button></td></tr>";
						*/
			print "</tbody></table>";
		}
	}
}
/*  // if uri contains rental
if (strpos($_SERVER['REQUEST_URI'], 'rental') !== false || strpos($_SERVER['REQUEST_URI'], 'mysale' !== false)) {
	// do nothing
}else{
} 

else]<br>";
# if (!in_array($tmp,$bogf_vat) && $r['bogf_konto']) {
one;
}
</style>";
} */

?>
