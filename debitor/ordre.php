<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/ordre.php --- ver 5.1.1 --- 2026-12-19 ---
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
// 20240201 PBLM - Made some adjustments to EasyUBL
// 20240303 PHR - Changed $rabat decimal precision from 3 to 5 
// 20240416 LOE - $std_txt initialized to null
// 20240423 LOE - Some bugs fixed "'" omitted in some database calls added
// 20240425 LOE - Added some classes to control some of the tr
// 20240426 LOE - Fixed the style error in the td display
// 20240630 MMK - debitoripad
// 20240703 PHR - Removed "and samlevare != 'on'" as it blocked invoice for orders with 'samlevare'
// 20240725 PHR - Replaced 'DKK' with $baseCurrency.
// 20240728 PHR - Moved texts to tekster.scv
// 20240815 PHR	-  $title 
// 20240828 PHR - Corrected 'change customer' to search for customer no first and then phone. 
// 20240925	PHR Some translations
// 20241003 PHR More transations
// 20241018 PBLM fixed del ordre
// 20241213 MMK added warning to delete line
// 20241222 LOE Added $_GET methods for some variables to query OPSLAG implementation directly+20241223 added formdata query to vareopslag function
// 20241228 LOE Added a way to check if pricelist url is either GET method or from pricelist file.
// 20241229 LOE Option to select between external and internal pricelist added, and isset($_GET['varenr']) is included to enable this
// 20250213 PHR Vat rate defined by department(afd)
// 20250228 LOE Casting of some variables to explicit int instead of using '*1'
// 20250404 PHR Added call to updateOrderCost
// 20250421 LOE A lot of array values updated with if_isset function to prevent numerous undefined errors, and some clean ups.
// 20250705 PHR $afd is now set if afd exist
// 20250811 PHR Corrected wrong text numbers
// 20250819 LOE $afd checked strictly before usage
// 20250903 LOE Enabled order to still work with account lookup when 'Offer' is active
// 20260121 LOE formularsprog synched with existing language template
// 20260130 LOE Added javascript to sycn the felt_2 to total amount and fixed double creditor note field.
// 20260209 LOE Updated $txt2130 text. and $kontonr casting to int removed for search operations to prevent breaking search functionality. 
// 20260209 Sawaneh fixed the  account lookup redirect 
// 20260217 MMK Added GS1 parsing to ordrelinje creation logic
// 20260218 PHR Adding vare_id if missing #20260218
// 20260219 LOE removed setting sprog(background) from tekster.csv to formularsprog as they both refer to different things.
// 20260219 PHR	Fixed AFD (Department) 
// 20260223 Sawaneh SD-338 account lookup: create customer overlay with backdrop, selectAccount fix, AJAX row click handlers
// 20260223 Sawaneh SD-335 fixed bynavn POST using wrong field, fixed SQL bug , ($_POST['tlf'] -> $_POST['bynavn'])
//             fixed SQL bug: lev_land/lev_email missing column names in UPDATE query
//             added buttonname field to DFM pickup address buttons (buttonname -> name1 -> town fallback) and related fixes
// 20250225 PHR Order taken by ---
// 20250227 PHR if (isset($kontonr)) changed to if (isset($kontonr) && $kontonr)
// 20250227 PHR Scroll to bottom if focus is set to botom orderline   
// 20260302 LOE SD-368: Sets tmp to value_type if set for navigation
// 20260303 PHR Fixed ordrlst (arrows)
// 20260304 Sawaneh SD-369 dfm_url override from pickup address
// 20260305 PHR removed quickfix 20260304 as it made delivey when order was saved
// 20260313 Sawaneh SD-369 stock/lager changes commented out pending review
// 20260312 PHR Fixed random product added when copying og crediting an order
// 20260326 Sawaneh Fixed Fix ourRefStockSwitch order setting to find alternate warehouse when stock is empty
// 20260415 PHR Modtag (Receive) was set to 0 in creditnote
// 20260420 PHR Removed GLS codes
// 20260422 PHR Defined $fast_db as array; 
// 20260423	PHR Warning when $ref id changes
// 20260427 PHR Fixed vat added twice when open order was copies. ($sourceStatus)
// 20260429 PHR Changed 'PBS' to 'BS' as colunm is varchar(2)
// 20260429 PHR - Changed text 1001(Kredit) to 2014(Kreditér)
// 20260429 LOE Updated plukliste conditions for both orders and invoices
// 20260502 LOE Delivery note button under orders now more visible with styling
// 20260505 LOE Added select option for delivery addresses and logic to save it. SD-483
// 20260509 PHR Hack to prevent order beeing created twice when using account lookup in to create the order.
// 20260512 NTR MERGED Live/POS into PROD_TEST
// 20260528 Sawaneh Stock warning popup skips already-saved lines and cache-busts stockWarning JS includes via filemtime
// 20260513 PHR Removed above hack as problen solved in includes/orderFuncIncludes/grid_account_lookup.php
// 20260521 PHR changed '<' to '>' as negative qty was not possible
// 20260528 PHR missing (float) created error
// 20260601 Sawaneh Reconcile orphan stock_warning log rows (linje_id NULL from JS sendBeacon) on form post no more duplicate "Line deleted" + "On order" entries for one approval.
// 20260603 CL/PHR Bilagsikon skiftet fra bilag.php til documents.php (source=debitorOrdrer)
//                  migrateOldBilag.php inkluderet til automatisk migration af gamle bilag
// 20260603 NTR Changed Varenr to posnr in SellerItemID in OIOUBL generation as per Jørgen's email.
// 20260610 CL/PHR Bilagsikon skiftet fra bilag.php til documents.php (source=debitorOrdrer)
// 20260611 LOE Added UI for hvem and updated its logic
// 20260630 Sawaneh Made 'Performed by' (hvem) display-only: removed its order-locking side effects, added a blank option so it can be cleared, and made clearing to blank persist on save
// 20260701 NTR Updated the first plukliste buttons to be the same logic as the second plukliste.
// 20260702 PHR Disabled "if ($vis_saet) $fakturadato = date("d-m-Y");"
// 20260706 PHR Added $tmp to avoid division by zero
// 20260708 MJ Default fakturadato to today when pressing Invoice and the field is empty.
// 20260709 Sawaneh Show delivery address + Extra fields together on open orders (setting-controlled), fixed the Show-delivery-address checkbox, and moved the plukliste/writing-field buttons to the action row
// 20260715 PHR Valuta was omittet when copying order
// 20260806 CX/PHR Show split-order button instead of invoice button when an order is only partly delivered.
// 20260807 CX/PHR Allow free text in the Att. field while retaining customer contact suggestions.
// 20260818 Sawaneh Credit notes: only cap the quantity when the line points the wrong way or more
//                  is credited than invoiced, so it can be reduced. Handles invoice lines that are
//                  themselves negative. Shows the max in the alert. Removed debug_kreditnota logging.
// 20260831 CDX/MJ JOB-106 Allow credit-note return dates before the credit-note order date
// 20260907 CDX/LH Share the invoice payment gate with the assistant's saved-state reader.
// 20260908 CL/Sawaneh SST-763: PBS button on posted PBS invoices opens debitor/pbs_gensend.php
//                     (attempt history + resend after a Nets rejection).
// 20260909 Sawaneh JOB-124: partial-delivery packing-slip buttons pass a returside back to the order.
// 20260910 CL/NTR SST-763: tekst ids 5170-5190 moved to 3385-3404; 5180 replaced by existing 828 (Fakturanr.).
// 20260910 Sawaneh Back button: luk.php returside only on the popup=1 request flag (was the popup
//                  preference, which sent inline/iframe users to the login page); GET, POST and stored returside sanitised.
// 20260911 CDX/MJ JOB-106 Approval guard validates the effective order type: an all-negative DO
//             order only becomes a DK credit note in bogfor(), long after this runs, so a valid
//             return date was refused at approval.
// 20260911 CDX/LH SD-186 Place Udført af beside Vor ref. using the same employee options.
//                  Escape employee selections when saving names containing apostrophes.
// 20260914 CDX/LH Preserve credit-note approval validation alongside the current employee fields.
// 20260828 CL/SZ SD-660: Fixed $tpm/$tmp typo in the pile (prev/next arrows) block - $tpm never
//                existed so the guard from SD-368 (line ~3722, "sets tmp to value_type if set for
//                navigation") always fired unconditionally; harmless in effect since $tmp/$value_type
//                here only ever fed the already-commented-out OLV lookup, but confirmed via history
//                (SD-368) this is genuinely a typo, not a differently-named variable. Added isset()
//                bounds guards to the prev/next $ordrlst[$i-1]/$ordrlst[$i+1] reads; boundary
//                behaviour (NULL at both ends) is unchanged, just no longer warns. Restored the
//                $opValue assignment (and its area$bruger_id.txt write) that #356's plukliste-
//                condition merge accidentally deleted - includes/udskriv.php:423 reads that file to
//                pick the post-print redirect target, so this wasn't just a warning, it silently
//                broke that redirect for every order since #356 merged.
// 20260828 CL/SZ SD-660 (CodeRabbit, PR #526): the invoice form posts to ordre.php without
//                valg, so the unconditional file_put_contents above was clearing the
//                remembered redirect target on every invoice save - the exact same
//                unconditional-overwrite behaviour the original pre-#356 code had, just
//                newly visible now that it's restored. Only write the file when valg is
//                actually present on this request; otherwise leave the previously-written
//                value alone.
// 20260916 CDX/LH Preserve optional performer saves and translate the existing employee fields.
// 20260917 CL/Sawaneh JOB-124 review: both Print plukliste buttons pass a returside (and the
//                      popup=1 flag) like the Foelgeseddel buttons; stored ordrer.returside values
//                      are html_entity_decode()d before nav_sanitize_returside() so &amp;-escaped
//                      multi-parameter return targets are no longer dropped to ordreliste.php.
// 20260918 CDX/PHR Preserve the previous reference when the order form omits ref.
// 20260918 CDX/PHR Store Udført af in performed_by independently of the system field hvem.
// 20260919 CDX/PHR Preserve three-decimal unit prices when displaying and saving orders.
// 20260921 CDX/LH Reconcile employee-field history with master's navigation and price fixes.
// 20260914 Sawaneh    JOB-141: Digital send also asks before resending when the last attempt ended
//                     as SendFailed (set by debitor/api.php) - EasyUBL may have the document anyway.
// 20261006 CL/LH SST-802: Manual invoicing of a webshop order with an empty Fakturadato uses the order date, like fakturer_ordre() does; other orders still default to today.
// 20261008 MJ SST-833 The batch-selection control on a sales line no longer uses the
//                  serial-number icon and alt text. It opens batch(), not serienummer(),
//                  and appeared on items with no serial number at all.
// 20261011 MJ SST-828 The plukliste buttons now follow the order's own status instead of
//                  $opValue ($_GET['valg']), which made them disappear entirely whenever
//                  hurtigfakturering was on. They are shown on anything but a tilbud, so
//                  nothing loses them, and the Send plukliste field in the button row
//                  follows the same rule as the button beside it.
// 20261019 CL/LH MB-74: Reloading (resending) the POST that saved a new order line, or a double-click on Gem, no longer inserts the line again.
//                The order form carries a per-render order_form_token, and the fingerprint of a POST whose new line was committed is kept in the session per order (orderIncludes/orderLineReplay.php).
//                An identical POST for the same order skips only the new-line insert; failed saves are not remembered.
// 20261023 CL/MMR SD-774 A popup asks for the receiver's CVR when an invoice is to be sent Digitalt to an EAN and neither the order nor the debitor card has a CVR.
//                 It opens on load when Udskriv til is Digitalt, and on an open order also when Digitalt is chosen in the list.
//                 Its Gem saves the CVR on the order and, when ticked, on the debitor card (orderIncludes/einvoiceCvr.php, javascript/einvoiceCvrPopup.js).
// 20261023 CL/MMR SST-889 A samlet pris typed in "I alt" right after adding an item left the line without a price field, so the next save stored the price as 0 kr.
//                  The hidden price is now only left out when an enabled visible price field carries it.
// 20261026 CL/MMR SD-774 The popup saves the CVR through debitor/einvoiceCvrSave.php (AJAX) instead of posting the order form, so this page has no save path or redirect of its own for it.
// 20261027 CL/LH PR #681 (NTR): the credit-limit lookup and the Kreditloft warning only run when the order has a
//                konto_id, and kreditmax is read with floatval(ifset($r, 'kreditmax', 0)). if_isset($r['kreditmax']) * 1
//                read the offset before the call, so it warned when there was no konto_id or no adresser row.
// 20261027 CL/MMR SST-902 After Gem the order page computes the moms from the unrounded net, like the invoice (momsupdat() in includes/ordrefunc.php).
//                 A price without moms at 3 decimals (2 x 139,648) showed moms 69,83 and 349,13 after a save, while the invoice posts 69,82 and 349,12.
// 20261004 SS Danske Fragtmænd settings are read from their own group DFM as well as the old GLS group (settings redesign B-D5).
// 20261103 CL/ASR QA round 2: GET links that create an order (konto_id or funktion opret_ordre without an id) or move an order to another customer (konto_id with fokus) need write.
// 20261020 ASR ordrestatus=1 on a new order (from the CRM's Opret ordre) starts it as an order instead of an offer.
// 20261020 ASR An order created from the CRM stores its crm.php returside, so Back still finds the customer after a save.
// 20261020 ASR crm_deal=<id> on a new order links it to that CRM deal (crm_deals.ordre_id).
// 20261104 CL/MMR SST-918 The product note (note_on_orderline) is looked up by the matched item's id, so a variant picked in the quick search or typed as its barcode gets its parent's note (CodeRabbit on PR #979).
// 20261105 CL/LH ordreside() keeps the order's VAT rate in the global $momssats, which ordrelinjer() compares each line's rate with.
//                Only a save set that global, so opening an order without saving counted every line as mixed VAT and stored the lines' VAT (5 x 125,01: 156,27) instead of the VAT of the net that Gem and the invoice give (156,26).
// 20261105 CL/LH Two users adding lines to one order no longer give lines the same posnr (testlab concurrent-posting DEVY-1).
//                The form carries the ids of the lines it was drawn with (order_lines_drawn), and its save puts a new line after the lines it did not show and keeps those off the positions it writes (includes/stdFunc/orderLinePositions.php).
//                The save locks the order row first, so a second save reads the lines the first one wrote, and the sets are numbered under the same lock.
// 20261105 CL/MMR SD-807 The order page shows Digitalt, the payment terms (Forud, Efterkrav, Netto, Lb. md., Konto), Nt/Bt and DB/DG (also in the line tooltips) in the user's language.
//                 The selected Udskriv til and Betaling values are translated too, and their options post the stored Danish value through a value attribute.
//                 Labels are escaped in the page charset, so a stored value with æøå keeps its option value on a non-UTF8 database.
// 20261106 CL/MMR SD-813 The delete-line question, the delivery tooltips, the Copy tooltip and the cost price tooltip follow the user's language.
//                 The delete tooltip of a fully delivered line is translated too; the tooltips are escaped (CodeRabbit).
//                 A translation with a format sprintf() cannot use falls back to the Danish text (orderTekstFormat()), so it cannot stop the page.
//                 The Danish fallback is converted to the page charset on a non-UTF8 database, like findtekst() does (CodeRabbit).
// 20261107 CL/MMR SD-813 The translated texts are filled in by orderTekstUdfyld() instead of sprintf().
//                 Only %s, %1$s and %% are used; any other format falls back to the Danish text, so a translation cannot build a huge string or stop the page (CodeRabbit, Codex).
// 20261110 CDX/ASR Reject unconverted CRM leads as order accounts before creating or reassigning documents.
// 20261110 CDX/ASR Link a new sales document to CRM only when the actor may change CRM.
// 20261111 CL/MJ SST-1002 With Brug samlet pris, a line of a set item that is not a set (saet 0, e.g. a variant) gets a position number.
//                Without one, the next Gem posted an empty position and stopped with a TypeError.
// 20261111 CL/LH Approving a quote on a case order no longer stops: its "Kopi af original Tilbud" insert named lev_email and lev_land twice.
// 20261114 CL/ASR Fakturér's question about today's invoice date carries data-confirm-key="invoice_date", so Saldi's message box offers Vis ikke igen for it.
// 20261117 CL/ASR Del ordre: the remainder line keeps the line's rabatart, procent and omvbet.
//                 A discount in kr per unit became a percentage on the remainder invoice, and a reverse-charge line was charged VAT.
//                 The two orders' totals count the discount, procent and omvbet as momsupdat() does.
// 20261112 CL/MMR SST-1013 Credit limit: an open post in a third currency is converted with its own rate and the order's rate.
//                 It multiplied by the currency code, which stopped the page with a TypeError on PHP 8.
//                 The rate lookup for a base-currency post gets the debug argument db_select() requires (ArgumentCountError on PHP 8).
//                 Without a rate the alert now has its text, and the previous post's amount is no longer counted again.
//                 The alert text and invoice number are encoded with jsString() for the onload attribute.
// 20261112 LOE SST-967 An offer or order for a case runs on the craft right, and the page binds the order, the line ids, the credit reference, the copy and the handlers that are not case work to what the gate proved.
// 20261112 LOE SST-967 The order this page creates is the id the insert returned, not a lookup a concurrent request can win.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261113 LOE SST-967 A copy made through the exception reads the case customer's card, not a posted kontonr's.
// 20261113 LOE SST-967 Only a copy or a credit note inherits the card; an ordinary save keeps the header the user typed.
// 20261113 LOE SST-967 An empty name on a plain save falls back to the case customer's card, not a posted kontonr's.
// 20261117 LOE SST-967 The order's number and mail address come from the case card on every request the exception admits; notes are read by konto_id; the page refuses through perm_refuse().
// 20261117 CL/MMR SST-1026 An apostrophe in Bemærkning til ordre no longer stops Kredit and Kopier with Uforudset hændelse.
//                 $notes is escaped when it is read from the form, like the other order fields, and the update no longer escapes it a second time.
// 20261117 CL/MMR SST-1018 With Brug samlet pris, Kredit gives the new credit note the credited order's payments with the opposite sign before the credit note is created.
//                 The old sign change came after the credit note was already inserted, so a cash amount stayed positive and the card amount became the total minus it.
//                 The sign change is credit_note_payment_amount() in orderIncludes/orderPayment.php. The payment check before Fakturér/Kreditér is unchanged.
// 20261118 CL/MMR SST-1013 The credit-limit queries escape the order currency and the post date, and cast the account id.
//                 A rate of 0 is handled like a missing rate, so it no longer stops the page with a division by zero.
//                 A post without a date is handled like a missing rate too, instead of comparing with an empty date.
//                 A post amount that is not a number (NaN) counts as 0, and a post rate that is not a number gives the no-rate alert, so the sum cannot stop the page.
//                 All invoices without a usable rate are named in one alert after the page has loaded, instead of one onload per post where only the first was shown.
// 20261118 CL/MMR SST-1031 An original quote (OT) on a case no longer shows the general "Kopier" button, only the case copy "Kopiér".
//                 The general copy made a new OT on the same case with quote number 0 and no timestamp.
//                 A new order on a case now gets datotid (creation time), and datotid is escaped in the insert.
//                 The other values in that insert are escaped or cast.
//                 City names from bynavn() and the account-card cvrnr, email, ean and institution are escaped where they are read, like the form values.
//                 The delivery postcode is escaped once where it is read, and the delivery-address save no longer escapes lev_* twice.
//                 $notes is escaped when it is read from the form (the same change as SST-1026), and the update no longer escapes it a second time.
//                 In that order update (Gem) the form values that came in raw are escaped or cast as in the insert.
//                 An email typed in the phone field and the stored debitoripad values in the Gem block are escaped like the form values they replace.
//                 In the print/send handler phone and email stay raw through the 15-character limit and are escaped once in its update.
//                 That update also escapes pbs and mail_fakt (they can come from the account card) after their 2-character clamp.
//                 A general copy posted for an OT on a case (e.g. from a page opened before the update) is sent to the case copy, nothing is written.
//                 The insert that creates an order from the account card escapes or casts its raw values the same way.
// 20261124 LOE SST-967 The order's mail address is pinned at the two writes that run before the case card is read, so a request cannot set it.
// 20261124 LOE SST-967 Copying a stored text, single or in a batch, needs the Ordre right; a save with no case card is refused; a credit reference must sit on an order of the case's customer.
// 20261119 CL/ASR The credit-limit check on a foreign-currency order no longer stops the page on PHP 8.
//                 An unpaid invoice in kroner looked up the order currency's rate with db_select() without its second argument (ArgumentCountError).
//                 An unpaid invoice in a third currency is converted into kroner at its own rate and on into the order's currency at the order's rate; it multiplied by the currency code (TypeError).
//                 Without a rate on the invoice date the warning now says Ingen valutakurs for faktura, and that invoice is left out of the total.
//                 An order without a valuta is checked as a kroner order, so its kroner invoices count in full and no rate is looked up for them.
//                 A credit note made with Kreditér keeps the credited order's reverse charge (omvbet), so its save no longer clears the lines' omvbet and it credits no VAT the invoice never charged.
//                 An open order's VAT-free or reverse-charge line gets rate 0 even without a rate of its own, so a Genfakturer copy or a Del ordre remainder no longer shows and stores VAT on a reverse-charge line.
// 20261124 CL/MMR SST-1049 The delivery-address dropdown's "Choose delivery address" and "No delivery address" options are translated (texts 8530 and 8531).
// 20261124 CL/MMR SST-1050 A webshop order (shop_id set) with no delivery address no longer gets the debtor's primary delivery address written onto it when the order is opened with the delivery address shown.
//                 For a webshop order, empty delivery fields mean the invoice address.
// 20261126 CDX/NTR Pass original browser search text to item lookup without SQL escaping, with an explicit encoding marker.
// 20261130 CL/MMR SST-1018 When the account card fills in a credit note's empty company name, the payment fields it copies change sign too (CodeRabbit).
// 20261130 CL/MMR SST-1013 Credit limit: a post in a foreign currency without a positive rate (empty, 0, negative) gives the no-rate alert and adds 0.
//                 Before, an empty or "0" rate was read as 100 and "0.00" silently added 0. Only a base-currency post defaults to 100 (CodeRabbit).
// 20261130 CL/MMR SST-1051 The item lookup redirects read the item-number field by its real name (vare0, not varenr0), so an item number with an apostrophe reaches the lookup as typed instead of SQL-escaped (ABC'1, not ABC''1).
// 20261130 CL/MMR MB-178 The links that change an order by GET need write: vis_lev_addr, vare_id, tekst_id, tekst_sag_id, updateOrderCost and godkendt=OK.
//                 A link with konto_id that moves the order to another customer needs write too, also without fokus.
//                 That check runs in online.php's permission gate (Codex round 1), so a refusal comes before any output.
//                 The move itself only runs for a request the gate let through for write (Codex round 3).
// 20261201 CL/MMR SST-1013 The no-rate alert names each invoice once and skips posts without an invoice number (Saul/Hugin).
//                 The historical-rate lookup joins valuta.gruppe with nr_cast(grupper.kodenr), like the order-currency lookup.
// 20261201 CL/MMR MB-178 Codex round 12: the permission lines read the request with ifset(); std_func.php is included before them.
// 20261201 CL/MMR MB-178 Codex round 13: the customer move reads the order and customer id with orderGetPositiveInt(), like the gate's check.
//                 So a full-rights link with '+7001' moves the order as before.
//                 The move's SQL uses those numbers and escapes the customer card values read raw (kontonr, betalingsdage, betalingsbet, mailfakt, tlf, pbs) and kundeordnr.
// 20261201 CL/MMR MB-178 Codex round 14: the customer block reads both ids with orderGetPositiveInt() before its first SQL, also for the customer and afd lookups.
//                 The lev_ branch does the same, as its update used the raw order id unquoted.
//                 The user lookup escapes brugernavn, and the debtor-card redirect prints only the whole-number ids and an encoded fokus.
//                 The permission lines and the block's key reads use ifset().
// 20261201 CL/MMR MB-178 Codex round 15: the block reads konto_id and the order row's konto_id and ansat_id with ifset().
// 20261201 CL/MMR MB-178 Codex round 16: a customer link that would fill in the customer details of an incomplete order needs write too (orderGetFillsInCustomer()).
//                 The fill-in itself only runs for a request admitted for write, and its SQL uses the whole-number order id and escapes the raw customer card values.
// 20261201 CL/MMR MB-178 Codex round 18: the request values for the customer links are read once at the permission lines and handed to the gate's check.
//                 The customer move, the delivery-address update and the fill-in are named handlers in orderIncludes/orderCustomerActions.php.
// 20261201 CL/MMR MB-178 Codex round 19: the gate's check returns false for a request online.php has dropped, and the customer actions use the fokus read at the permission lines.
// 20261201 CL/MMR MB-178 Codex round 20: a list value of a request key read at the permission lines counts as missing, and the page's $fokus is that same value.
// 20261201 CL/MMR MB-178 Codex round 24: the same holds for the keys that ask for write (funktion, vis_lev_addr, vare_id, tekst_id, tekst_sag_id, updateOrderCost, godkendt).
// 20261202 CL/MMR SST-1031 The account-card phone fallback (account number as phone) takes the raw account number from the card row, so it is escaped once where phone is written (Saul).
//                 Its phone update runs only with an order id: Kopier clears the id, and the update on id = '' stopped the copy (Codex).
//                 The copy/credit insert takes the account number as text from the card, escaped once; * 1 dropped leading zeros and cut 41'287 to 41 (Codex).
//                 The DFM consignment's phone fallback in ordreside() binds the raw account number in its update; 41'287 broke the query (CodeRabbit).
//                 Bound, not escaped, so a LATIN9 value is stored byte for byte, the same as the phone sent to DFM (Codex).
//                 The copy guard's comment names the writes it runs before; the GET konto_id updates above it can still run first.
// 20261203 CL/MMR SST-1018 When the account card fills in a credit note's empty company name, the credit note keeps the credited order's payments, turned in the Kred branch.
//                 The card's Ekstrafelt 2 and 4 (or the empty value when their labels differ from Ordrefelt 2 and 4) are no longer copied over them. This replaces the 20261130 sign change of the copied fields (Saul).
// 20261204 CL/MMR MB-178 Codex round 31: connect.php and online.php are included with __DIR__ in the edited block before the page output.
//                 The request reads next to the page's $fokus line (ordre_id, sort, funktion, vis_kost, sprog) use ifset() instead of if_isset(), same values.
// 20261204 CL/MMR MB-178 PR review: a text lookup link (ret_tekst with an id) stays a view link with tekst_id or tekst_sag_id, as tekstopslag() exits first.
//                 A customer link whose kundeordnr matches no order needs write, as the page then creates an order. The card's pbs is trimmed again.
//                 The user lookup and the order lock check escape the user name once ($brugernavn_raw), as online.php has escaped $brugernavn.
// 20261204 CL/MMR MB-178 Codex round 35: a provenance block names where $brugernavn_raw comes from.
// 20261204 CL/LH Merge of master into #1199: the credit-limit check of SST-1013 takes an order without a valuta as a kroner order (20261119), so its kroner invoices count in full instead of as posts without a rate.
// 20261208 CL/MMR MB-178 Merge with SST-967: its case checks before the customer move and the fill-in are kept (the fill-in passes it to orderFillInCustomer()).
//                 The customer block takes konto_id from $_GET again after online.php, where SST-967's case gate can set it for a new order.
//                 The request values read at the permission lines include sag_id, as the page reads its id with (int) only without one.
// 20261208 CL/LH Merge of master into #1199: a new order takes its id from the insert (SST-967); the CRM returside and deal link use that id.
// 20261209 CL/LH MB-107 The order note box (Bemærkning til ordre) also shows without orderNoteEnabled when the notes hold a webshop warning for a line that was not created.
//                The note is HTML-escaped in its textarea, as the webshop now writes shop text into it.
// 20261210 CL/MMR MB-178 Merge with master's #1199: an order link with a numeric konto_id asks for write with or without fokus, as on master; the check after online.php still decides for any other konto_id value.
//                 The block after online.php keeps master's output buffer, its CRM deal check and its lead-account guard.
// 20261210 CL/MMR MB-178 Review (Greptile): the text lookup exemption at the permission lines reads the id with (int), as the page does.
// 20261210 CL/MMR SST-1031 Merge of master (SST-967): the print/send handler takes the case card's email raw, as it does the form email, so its update escapes it once.
//                 The redirect of a general copy of an OT on a case checks the posted order against the case the page was admitted for (sag_workflow_order_ok()) before it reads it.
// 20261215 CL/SS SST-821 Print (inline) passes this order and its returside to the print, so Tilbage after printing comes back to the order and from there to where it was opened (e.g. Kassespor).
// 20261217 CL/MMR SST-1063 The new line gives opret_ordrelinje() the raw item number, which it escapes itself, so an item number with an apostrophe (ABC'1) is found and added.
//                 An item picked in the lookup (?vare_id=) is escaped in the query that reads it and HTML-escaped in the Varenr field, so a quote no longer breaks either.
//                 The alert for a line that could not be added is a JavaScript string (jsString()), so an apostrophe in its text no longer breaks it.
//                 The item number, ialt, the picked item's lager and fast_db are read with ifset() instead of if_isset(), so a missing vare0 no longer warns.
// 20261217 CL/MMR SST-1083 Opret fragtbrev til Danske Fragtmænd only runs on a POST, under a row lock on the order, and asks DFM nothing when the order already has a consignment.
//                 fedex_label is set only when DFM saved a consignment (201), and the POST redirects (PRG) and shows the answer once after it.
//                 The DFM credentials are no longer logged to a fixed debug file outside the regnskab.
//                 The block reads the posted pickup group as an integer and its optional fields with ifset(), and includes dfm_consignment.php from __DIR__.
// 20261218 CL/MMR Merged master into MB-178.
// 20261219 CL/MMR SST-1176 A variant picked in the item lookup (?vare_id=..&vsc=<variant barcode>) prefills the new line from the picked item, the variant's text and its own price, as opret_ordrelinje() saves it on Gem.
//                 The prefill no longer reads from an empty lookup or queries the item group with an empty kodenr (SQL error on prices incl. VAT).
//                 The VAT-free check reads box7 from its own result ($r, was the unset $r2).
//                 The pick is read in the request block ($lookupPick), the prefill is orderLookupPrefill(), and the new line's description placeholder is HTML-escaped, so a double quote in a variant text no longer cuts it off (Codex r1).

/**
 * Injected by ../includes/online.php, included below:
 * @var string $brugernavn_raw (the user name as stored, not escaped)
 * @var int $sprog_id
 * @var string $charset
 */
@session_start();
$s_id = session_id();

$antal = $beskrivelse = $enhed = $lagernr = $ordrlst = $pris = $reserveret = $varenr = array();
$lookupPick = array('item_id' => 0, 'variant_barcode' => ''); // SST-1176 the item (and variant) picked in the item lookup, for ordreside()
$afd_lager = $antal[0] = $art = NULL;
$brugernavn = NULL;
$default_procenttillag = $digital = NULL;
$fakturadate = $fakturadato = $felt_1 = $felt_2 = $felt_3 = $felt_4 = $felt_5 = $firmanavn = $fglv = NULL;
$genfakt = $gl_id = $gruppe = NULL;
$konto_id = $kontonr = $kred_ord_id = $krediteret = $kundeordnr = 0;
$lager[0] = $lev_kontakt = $levdate = $lev_navn = $lev_email = $localPrint = NULL;
$masterprojekt = $mail_fakt = $modtaget = $moms = $momsfri[0] = NULL;
$nextfakt = $notes = NULL;
$oioxml = $oioubl = $ordrenr = NULL;
$pbs = $phone = $prev_id = $pris[0] = $procenttillag = $procentvare = NULL;
$qtext = NULL;
$ref = $restordre = $performed_by = $rvnr = NULL;
$sourceStatus = $status = $swap_account = NULL;
$tdlv = NULL;
$valgt = $varenr[0] = $valuta = $vis_lev_addr = $vis_projekt = NULL;
$width = NULL;
$fast_db = array();
$sletslut = $sletstart = 0;

require_once dirname(__DIR__, 1) . '/includes/assist/RecordRules.php';

$modulnr = 5;
// MB-178 std_func.php (ifset()) is loaded before the permission lines below, which read the request with it.
include(__DIR__ . '/../includes/std_func.php');
// GET links that change data need write: konto_id without an order id (or funktion opret_ordre / opret_ordre_kopi) creates an
// order, and konto_id moves an existing order to that customer even without the optional fokus field.
// MB-178 So do these links, whichever way the order is found (id, ordre_id or kundeordnr): vis_lev_addr shows or hides the
// delivery address, an item pick (vare_id) removes the discount line, tekst_id and tekst_sag_id add a text line (with
// slet_tekst, tekst_id deletes a standard text), updateOrderCost recalculates the cost, and godkendt=OK saves a card payment.
// MB-178 The request values the permission lines, the gate's check and the customer links below use, read once here. A list
// value (key[]=...) counts as missing, as the page drops every list value from $_GET further down and never acts on it.
$orderLinkRequest = array();
$orderRequestKeys = array('id', 'ordre_id', 'kundeordnr', 'konto_id', 'fokus', 'ret_tekst', 'funktion', 'vis_lev_addr', 'vare_id', 'tekst_id',
	'tekst_sag_id', 'updateOrderCost', 'godkendt', 'sag_id');
foreach ($orderRequestKeys as $requestKey) {
	$requestValue = ifset($_GET, $requestKey);
	$orderLinkRequest[$requestKey] = is_scalar($requestValue) ? (string) $requestValue : null;
}
$getId = ifset($orderLinkRequest, 'id');
$getOrdreId = ifset($orderLinkRequest, 'ordre_id');
$getKontoId = ifset($orderLinkRequest, 'konto_id');
$getFokus = ifset($orderLinkRequest, 'fokus');
$ordreGetId = $getId || $getOrdreId;
// MB-178 konto_id with an order id and no fokus moves the order only when the customer differs (the case pages link to an
// order with its own customer), and fills in the customer details only on an incomplete order without a firmanavn. A kundeordnr
// that matches no order (and no ordre_id to fall back on) leaves the page without an order, and it then creates one for konto_id.
// online.php runs this check once the company database is open and before any output. A numeric konto_id asks for write
// below whatever this check finds, as on master; the check decides for the other values.
if ($ordreGetId && $getKontoId && !$getFokus) {
	$permission_level_check = function () use ($orderLinkRequest) {
		// online.php empties $_GET when it drops the request (another company was opened in the meantime): nothing to check then.
		if (!is_array($_GET)) {
			return false;
		}
		require_once __DIR__ . '/orderIncludes/orderGetMovesCustomer.php';
		return orderGetMovesCustomer($orderLinkRequest) || orderGetFillsInCustomer($orderLinkRequest) || orderGetCreatesOrder($orderLinkRequest);
	};
}
// MB-178 A text lookup link (ret_tekst with an id) shows the lookup and stops (tekstopslag() exits) before the text lines are
// added, so tekst_id and tekst_sag_id ask for write only without it, as orderGetMovesCustomer() does for konto_id. The page
// reads that id with (int), so an id that reads as 0 ('0.0', 'abc') is no lookup.
$orderTextLookup = ifset($orderLinkRequest, 'ret_tekst') && (int) ifset($orderLinkRequest, 'id') !== 0;
// vis_lev_addr and vare_id count when they are present at all (also '0'), the others when they are not empty.
if ((!$ordreGetId && ($getKontoId || in_array(ifset($orderLinkRequest, 'funktion'), array('opret_ordre', 'opret_ordre_kopi'), true)))
	|| ($ordreGetId && $getKontoId !== null && is_numeric($getKontoId))
	|| ($ordreGetId && $getKontoId && $getFokus)
	|| ifset($orderLinkRequest, 'vis_lev_addr') !== null || ifset($orderLinkRequest, 'vare_id') !== null
	|| (!$orderTextLookup && (ifset($orderLinkRequest, 'tekst_id') || ifset($orderLinkRequest, 'tekst_sag_id')))
	|| ifset($orderLinkRequest, 'updateOrderCost') || ifset($orderLinkRequest, 'godkendt') === 'OK') {
	$permission_level = 'write';
}

$css = "../css/standard.css";
#$css="../css/ordre.css";

# SST-967 an offer or an order for a case is sag work, not the ledger, so this page may run on the craft
# right ($sag_rettigheder[2], the one the Sager pages ask for) instead of the Ordre right. It only declares
# that and hands online.php the ids to check - the case must exist, an order decides its own case, and the
# customer of the order is taken from the case, never from the address. Without a case the module gate
# applies, as it always did. (After std_func.php, because the lookups use ifset().)
$sag_workflow_page = 'sag';
$sag_workflow_sag   = (int) ifset($_GET, 'sag_id', ifset($_POST, 'sag_id', 0));
$sst967_sag_value = ifset($_GET, 'sag_id', ifset($_POST, 'sag_id', ''));
if ($sst967_sag_value !== '' && !is_numeric($sst967_sag_value)) {
	# A case id that is not a number names no case: the gate must refuse rather than cast it.
	$sag_workflow_sag = -1;
}
unset($sst967_sag_value);
$sag_workflow_konto = (int) ifset($_GET, 'konto_id', ifset($_POST, 'konto_id', 0));
# The order can arrive as id or as ordre_id, on the GET or on a POST. An empty id= must not hide an ordre_id,
# so this takes the first one that is actually a number rather than falling through ifset().
$sag_workflow_order = 0;
$sst967_selector_bad = false;
foreach (array(array($_GET, 'id'), array($_POST, 'id'), array($_GET, 'ordre_id'), array($_POST, 'ordre_id')) as $sst967_selector) {
	$sst967_value = $sst967_selector[0][$sst967_selector[1]] ?? '';
	if ($sst967_value === '' || $sst967_value === null) {
		continue;
	}
	if (is_numeric($sst967_value)) {
		if (!$sag_workflow_order) {
			$sag_workflow_order = (int) $sst967_value;
		}
	} else {
		# A selector that is not a number names no order: the gate must refuse the request rather than ignore it,
		# or the page would go on to cast it and write to the order it names.
		$sst967_selector_bad = true;
	}
}
if ($sst967_selector_bad) {
	$sag_workflow_order = -1;
}
unset($sst967_value, $sst967_selector_bad);
unset($sst967_selector);


ob_start();
include(__DIR__ . '/../includes/connect.php');
include(__DIR__ . '/../includes/online.php');
// MB-178 online.php empties $_GET when it drops a request (another company was opened in the meantime); the customer link
// values read above are dropped with it, so the customer actions below do not run either. SST-967's case gate in online.php
// can set konto_id to the case's customer for a new order, so the customer block takes konto_id from $_GET again, as on master.
if (!is_array($_GET)) {
	$getKontoId = null;
	$getFokus = null;
} else {
	$requestKontoId = ifset($_GET, 'konto_id');
	if (is_scalar($requestKontoId)) {
		$getKontoId = (string) $requestKontoId;
	}
}
if (isset($_GET['crm_deal'])) {
	require_permission('crm.access', 'write');
	require_permission('debitor.ordre', 'write');
	require_once __DIR__ . '/../includes/crmPermissions.php';
	if (!crm_order_link_token_valid($_GET)) {
		perm_refuse('csrf crm.order_link', (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? 'ordre.php'), PHP_URL_PATH));
	}
}
$crmLeadBootstrap = ob_get_clean();
include_once(__DIR__ . '/../includes/crmLeadGuard.php');
crm_guard_lead_accounts(
	array($_GET['konto_id'] ?? null, $_POST['konto_id'] ?? null),
	(string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'),
	(int) ($sprog_id ?? 1),
	array('inframe' => $_GET['inframe'] ?? $_POST['inframe'] ?? null, 'popup' => $_GET['popup'] ?? $_POST['popup'] ?? null),
	(string) ($charset ?? 'UTF-8')
);
echo $crmLeadBootstrap;
unset($crmLeadBootstrap);

# SST-967 the gate admitted this page through a case ($sag_workflow_case_id), so every order this page loads
# or saves must be an order of that case. The order id can arrive as id, ordre_id, kundeordnr, one of the
# tekst lookups or on the POST, and the page reassigns $id more than once, so this is checked wherever the id
# is taken from the request and again immediately before each write that uses it. For every other request -
# a user holding the Ordre right, or a page admitted some other way - the case is 0 and nothing is refused.
$sag_workflow_case_id = isset($sag_workflow_case_id) ? (int)$sag_workflow_case_id : 0;
# SST-967 a copy takes its case from the POSTed sag_id, which can differ from the case the gate proved, so the
# admitted case is what the page uses from here on.
if ($sag_workflow_case_id) {
	$sag_id = (int)$sag_workflow_case_id;
}
# The id of an order this page has just created; it belongs to the case by construction and is never refused.
$sst967_created_order = 0;

/**
 * The id of the order this request itself inserted, taken from the connection that inserted it.
 *
 * A lookup by customer and date is not proof: a concurrent request can insert a newer order for the same
 * customer and date, and the page would then hold - and mark as its own - an order from another case.
 *
 * @return int
 */
function ordre_last_insert_id()
{
	if (isset($GLOBALS['db_type']) && ($GLOBALS['db_type'] == 'mysql' || $GLOBALS['db_type'] == 'mysqli')) {
		return function_exists('db_query_connection') ? (int) mysqli_insert_id(db_query_connection(false)) : 0;
	}
	# A book whose order id has no sequence of its own (a restored or converted book) must not turn the page
	# into a database error: ask for the sequence first and report nothing when there is none.
	$r = db_fetch_array(db_select("select pg_get_serial_sequence('ordrer','id') as seq", __FILE__ . " linje " . __LINE__));
	if (!$r || empty($r['seq'])) {
		return 0;
	}
	$r = db_fetch_array(db_select("select currval('" . db_escape_string($r['seq']) . "') as id", __FILE__ . " linje " . __LINE__));

	return isset($r['id']) ? (int) $r['id'] : 0;
}

/**
 * Tells whether an order may be loaded or saved on this request.
 *
 * Every other request - a user holding the Ordre right, or a page admitted some other way - has
 * $sag_workflow_case_id = 0 and is allowed, so nothing outside the case exception changes.
 *
 * @param mixed $order_id The order id the page is about to use.
 *
 * @return bool True when there is no case exception in play, when the page created the order itself, or when
 *              the order belongs to the case that admitted the page.
 */
function sag_workflow_order_ok($order_id) {
	global $sag_workflow_case_id, $sst967_created_order;
	if (!$sag_workflow_case_id || !$order_id) {
		return true;
	}
	if ((int)$sst967_created_order && (int)$sst967_created_order === (int)$order_id) {
		return true;
	}
	$r = db_fetch_array(db_select("select sag_id from ordrer where id = '" . (int)$order_id . "'", __FILE__ . " linje " . __LINE__));

	return ($r && (int)$r['sag_id'] === (int)$sag_workflow_case_id);
}

/**
 * Refuses the request with the gate's own message and a way back to the case list.
 *
 * @return void
 */
/**
 * The case customer's address row, cached, for the writes that happen before the page's own card resolution.
 *
 * A request the exception admits must not be able to set the order's mail address from the request: the order's
 * invoice mail goes to the case's customer. Two handlers run before the resolution block - the GET write that
 * saves a contact with an email, and the POST handler that writes email and mail_fakt - so both read the card
 * here instead of the request.
 *
 * @return array|false The adresser row of the case's customer, or false when the case or its card is missing.
 */
function sag_workflow_case_card() {
	global $sag_workflow_case_id;
	static $card = null;
	if ($card === null) {
		$card = false;
		if ($sag_workflow_case_id) {
			$r = db_fetch_array(db_select("select konto_id from sager where id = '" . (int) $sag_workflow_case_id . "'", __FILE__ . " linje " . __LINE__));
			if ($r) {
				$row = db_fetch_array(db_select("select * from adresser where id = '" . (int) $r['konto_id'] . "' and art='D'", __FILE__ . " linje " . __LINE__));
				if ($row) $card = $row;
			}
		}
	}
	return $card;
}

function sag_workflow_refuse() {
	global $sag_workflow_case_id;
	# The same refusal as the gate: HTTP 403, the audit entry, a JSON body for scripts and one text. The page
	# used to print its own box, so its refusals were not logged and carried no status.
	include_once(__DIR__ . '/../includes/std_func.php');
	include_once(__DIR__ . '/../includes/permissions.php');
	perm_refuse('sag workflow ' . (int) $sag_workflow_case_id, isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '');
}

include_once(__DIR__ . '/orderIncludes/defaultInvoiceDate.php');
include_once(__DIR__ . '/orderIncludes/orderLineReplay.php');
include_once(__DIR__ . '/orderIncludes/einvoiceCvr.php');
include_once(__DIR__ . '/../includes/stdFunc/orderLinePositions.php');

// AJAX endpoint: clear persisted delivery address fields for an order (ntr variant)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['clear_delivery']) && isset($_POST['id']) && is_numeric($_POST['id'])) {
	$clear_id = (int)$_POST['id'];
	# SST-967 the id in the body is checked on its own: this handler writes before the page reaches its own check.
	if (!sag_workflow_order_ok($clear_id)) {
		header('Content-Type: application/json');
		echo json_encode(array('ok' => 0));
		exit;
	}
	if ($_POST['clear_delivery'] == '1' || $_POST['clear_delivery'] === 1) {
		db_modify("UPDATE ordrer SET lev_navn='', lev_addr1='', lev_addr2='', lev_postnr='', lev_bynavn='', lev_land='', lev_kontakt='', lev_email='' WHERE id='" . db_escape_string($clear_id) . "'", __FILE__ . " linje " . __LINE__);
		$_SESSION['no_delivery_order_' . $clear_id] = true;
	} else {
		if (isset($_SESSION['no_delivery_order_' . $clear_id])) unset($_SESSION['no_delivery_order_' . $clear_id]);
	}
	header('Content-Type: application/json');
	echo json_encode(array('ok' => 1));
	exit;
}

// Restore scaffolding context (sag_id) from the order record itself when the URL/POST didn't carry it.
// Many flows redirect back to ordre.php without sag_id (levering.php, bogfor.php, accountLookup,
// sync_stamkort.php, etc.), which used to drop us back into finance styling. Resolving here — before
// online.php runs and emits the finance-button color override — keeps scaffolding styling stable.
if (empty($_GET['sag_id']) && empty($_POST['sag_id'])) {
    $sag_id_lookup = isset($_GET['id']) ? $_GET['id'] : (isset($_POST['id']) ? $_POST['id'] : null);
    if ($sag_id_lookup !== null && is_numeric($sag_id_lookup) && (int)$sag_id_lookup > 0) {
        $r_sag = db_fetch_array(db_select("select sag_id from ordrer where id='" . db_escape_string($sag_id_lookup) . "'", __FILE__ . " linje " . __LINE__));
        if ($r_sag && !empty($r_sag['sag_id']) && (int)$r_sag['sag_id'] > 0) {
            $_GET['sag_id'] = $r_sag['sag_id'];
        }
    }
}
// Defensive scaffolding-context button restore.
// online.php may emit a global `input[type=submit/button] { background:#114691 !important }` rule.
// When sag_id is present we re-apply the scaffolding `.button .green/.blue/.gray/.white/...`
// colors with higher specificity + !important so they win, even if some other path slips the
// finance override past the gate.
if (!empty($_GET['sag_id']) || !empty($_POST['sag_id'])) {
    print "<style>
        input.button.green, input[type=\"submit\"].green, input[type=\"button\"].green {
            background: linear-gradient(to bottom, #7db72f, #4e7d0e) !important;
            background-color: #64991e !important;
            color: #e8f0de !important;
            border: solid 1px #538312 !important;
        }
        input.button.blue, input[type=\"submit\"].blue, input[type=\"button\"].blue {
            background: linear-gradient(to bottom, #00adee, #0078a5) !important;
            background-color: #0095cd !important;
            color: #d9eef7 !important;
            border: solid 1px #0076a3 !important;
        }
        input.button.gray, input[type=\"submit\"].gray, input[type=\"button\"].gray {
            background: linear-gradient(to bottom, #888888, #575757) !important;
            background-color: #6e6e6e !important;
            color: #e9e9e9 !important;
            border: solid 1px #555555 !important;
        }
        input.button.white, input[type=\"submit\"].white, input[type=\"button\"].white {
            background: linear-gradient(to bottom, #ffffff, #ededed) !important;
            background-color: #ffffff !important;
            color: #606060 !important;
            border: solid 1px #b7b7b7 !important;
        }
        input.button.rosy, input[type=\"submit\"].rosy, input[type=\"button\"].rosy {
            background: linear-gradient(to bottom, #f29797, #b73030) !important;
            background-color: #be4646 !important;
            color: #fae7e7 !important;
            border: solid 1px #962f2f !important;
        }
        input.button.orange, input[type=\"submit\"].orange, input[type=\"button\"].orange {
            background: linear-gradient(to bottom, #faa51a, #f47a20) !important;
            background-color: #f78d1d !important;
            color: #fef4e9 !important;
            border: solid 1px #da7c0c !important;
        }
    </style>\n";
}

include("../includes/var2str.php");
include("../includes/ordrefunc.php");

function bg_display_name($sprog_value) {
	global $sprog_id;
	if ($sprog_value === 'Dansk') {
		return ($sprog_id == 1) ? 'Standard' : 'Default';
	}
	return $sprog_value;
}

include(__DIR__ . "/../includes/gs1_parser.php");  # Absolute import
include("../includes/tid2decimal.php");
include("../includes/stdFunc/getKontaktEmail.php");
include_once(__DIR__ . '/orderIncludes/orderPayment.php');


$title = findtekst('1092|Kundeordre', $sprog_id);
$txt370 = findtekst('370|Kontant', $sprog_id);
$txt283 = findtekst('283|Kreditkort', $sprog_id);

$localPrint = if_isset($_COOKIE, NULL, 'localPrint');
#print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>\n";
#print "<script type=\"text/javascript\" src=\"https://code.jquery.com/jquery-latest.min.js\"></script>\n";
#print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/arrowkey.js\"></script>\n";

#####################
// Filter out grid parameters to prevent conflicts
$grid_params = ['ajax', 'grid_id'];
foreach ($grid_params as $param) {
	if (isset($_GET[$param])) {
		unset($_GET[$param]);
	}
}
 
// Also filter array parameters that start with search, sort, etc.
foreach ($_GET as $key => $value) {
	if (is_array($value) || preg_match('/^(search|sort|offset|rowcount|menu)\[/', $key)) {
		unset($_GET[$key]);
	}
}
#################
 
$funktion = if_isset($_GET, NULL, 'funktion');
$tidspkt = date("U"); #20210719

$id        = if_isset($_GET, NULL, 'id');
$funktion  = if_isset($_GET, NULL, 'funktion');
$sag_id    = if_isset($_GET, NULL, 'sag_id'); // 20241126
if ($sag_workflow_case_id) {
	# The case the gate proved wins over this later raw read as well.
	$sag_id = (int) $sag_workflow_case_id;
}
$konto_id  = if_isset($_GET, NULL, 'konto_id');
$showLocalPrint = '';
$qtxt = "select box1 from grupper where art='PV'";




if (($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) && $r['box1'] == 'on') $showLocalPrint = 'on';
$title = findtekst('1092|Kundeordre', $sprog_id);


if (isset($_POST['create_debtor'])) {
	$kontonr = (int)if_isset($_POST['kontonr'], 0);
	$firmanavn = if_isset($_POST['firmanavn']);
	$addr1 = if_isset($_POST['addr1']);
	$addr2 = if_isset($_POST['addr2']);
	$postnr = if_isset($_POST['postnr']);
	$bynavn = if_isset($_POST['bynavn']);
	$email = if_isset($_POST['email']);
	$phone = if_isset($_POST['phone']);
	if (substr($email, 0, 11) == "debitoripad") {
		$q = db_select("select email, firmanavn, phone, addr1, postnr, bynavn from ordrer where id='" . (int)if_isset($_GET, 0, 'id') . "'", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		$email = $r["email"];
		$phone = $r["phone"];
		$firmanavn = $r["firmanavn"];
		$addr1 = $r["addr1"];
		$postnr = $r["postnr"];
		$bynavn = $r["bynavn"];
	}
	$cvrnr = if_isset($_POST['cvrnr']);
	$grp = if_isset($_POST['grp']);
	$ean = if_isset($_POST['ean']);
	$betalingsbet = if_isset($_POST['betalingsbet'], 'netto');

	if (!$grp) { //if not checked, failed for new accounts. //20250903
		if (!$grp) {
			echo "<script>
				alert('Group is required Goto: System->Settings->Debitor/Creditor Group');
				window.location.href = '" . ($_SERVER['HTTP_REFERER'] ?? 'index.php') . "';
			</script>";
			exit;
		}
	}
	if ($betalingsbet == findtekst('370|Kontant', $sprog_id)) $betalingsbet = 'Kontant';
	$betalingsdage = (int)if_isset($_POST['betalingsdage'], 8);
	$kontakt = if_isset($_POST['kontakt']);

	# SST-967 creating a customer record is module work, not case work.
	if (substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
		sag_workflow_refuse();
	}

	$konto_id = create_debtor($kontonr, $firmanavn, $addr1, $addr2, $postnr, $bynavn, $email, $phone, $cvrnr, $grp, $ean, $betalingsbet, $betalingsdage, $kontakt);
	if (!$konto_id) $konto_id = 0;
	if (!$id && isset($_POST['id'])) $id = $_POST['id']; #20260410 - form posts the id
	if (!$id && isset($_GET['id'])) $id = $_GET['id']; #20221019
	print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id&konto_id=$konto_id\">\n";
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_active_pricelist_file'])) {
	# SST-967 this clears the tenant's price-list flags, which is not case work: it needs the Ordre right.
	if (substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
		sag_workflow_refuse();
	}
	$selectedId = (int)$_POST['change_active_pricelist_file']; // SD-639: was raw request input in SQL
	db_modify("UPDATE grupper SET box4 = '' WHERE art = 'PL'", __FILE__ . " linje " . __LINE__);
	db_modify("UPDATE grupper SET box4 = 'Yes' WHERE id = '" . $selectedId . "'", __FILE__ . " linje " . __LINE__);
	error_log("Updated successfully for ID: " . htmlspecialchars($selectedId));
	exit;
}


if (isset($_GET['id']) && isset($_POST['insertItems'])) {
	$insertId = $_POST['insertId'];
	$insertQty = $_POST['insertQty'];
	for ($x = 0; $x < count($insertId); $x++) {
		if ($insertQty[$x]) {
			opret_ordrelinje($_GET['id'], $insertId[$x], '', $insertQty[$x], '', '', '', '', 'DO', '', '', '', '', '', '', '', '', '', '', '', '');
		}
	}
}
$q = db_select("select box2,box4,box9,box12,box13,box14 from grupper where art = 'DIV' and kodenr = '3'", __FILE__ . " linje " . __LINE__);
$r = db_fetch_array($q);

// Get VAT settings from settings table
$vatPrivateCustomers = get_settings_value("vatPrivateCustomers", "ordre", "");
$vatBusinessCustomers = get_settings_value("vatBusinessCustomers", "ordre", "");

// Set default VAT behavior based on settings
$incl_moms = $vatPrivateCustomers; // Default to private customer setting

#$rabatvare_id=$r['box2']*1; #20150317
$rb = $r['box2'];
$rabatvare_id = (int)$rb; #20210715
$hurtigfakt = $r['box4'];
$negativt_lager = $r['box9'];
$procentfakt = $r['box12'];
($r['box13']) ? $box13 = $r['box13'] : $box13 = '0' . chr(9) . '';
list($default_procenttillag, $procentvare) = explode(chr(9), $box13);
$default_procenttillag = str_replace(",", ".", $default_procenttillag);
$brugsamletpris = $r['box14'];
if ($brugsamletpris) {
	$r = db_fetch_array(db_SELECT("select box8 from grupper where art = 'DIV' and kodenr = '5'", __FILE__ . " linje " . __LINE__));
	$svid = (int)$r['box8'];
	$r = db_fetch_array(db_SELECT("select varenr from varer where id = '$svid'", __FILE__ . " linje " . __LINE__));
	$svnr = ($r) ? $r['varenr'] : NULL;
} else $svnr = NULL;
if ($rabatvare_id) { #20150317
	$query = db_select("select varenr from varer where id = '$rabatvare_id'", __FILE__ . " linje " . __LINE__);
	if (pg_num_rows($query) > 0) {
		$r = db_fetch_array($query);
		$rabatvare_nr = $r['varenr'];
	}
} else $rabatvare_nr = NULL;
$qtxt = "select box2 from grupper where art='OreDif'";
($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $difkto = $r['box2'] : $difkto = 0;
$qtxt = "select box12 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
($r = db_fetch_array(db_select($qtxt, __FILE__ . "linje " . __LINE__))) ? $vis_saet = $r['box12'] : $vis_saet = '';
if ($vis_saet) $brugsamletpris = 'on';

$l = 0;
$qtxt = "select kodenr,beskrivelse from grupper where art='LG'"; // No fiscal_year @ art = LG
$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
	$lagernr[$l] = $r['kodenr'];
	$lagernavn[$l] = $r['beskrivelse'];
	$l++;
}
$lagerantal = $l;

if (empty($sag_id)) { #20210715
	$id = if_isset($_GET['id']);
	if (!$id) $id = if_isset($_GET['ordre_id']);
	$id = (int) $id;
}
if ((!$id) && $funktion == 'opret_ordre') {
	$id = opret_ordre($sag_id, $konto_id);
	$sst967_created_order = (int) $id;
}
if ((!$id) && $funktion == 'opret_ordre_kopi') { #20140730
	$id = opret_ordre_kopi($sag_id, $konto_id);
	$sst967_created_order = (int) $id;
}

if ($id && isset($_POST['tilfoj']) && $ekstratekst = (if_isset($_POST['ekstratekst']))) { #20150412
	$r = db_fetch_array(db_select("select max(posnr) as posnr from ordrelinjer where ordre_id='$id'", __FILE__ . " linje " . __LINE__));
	db_modify("insert into ordrelinjer (posnr,beskrivelse,ordre_id) values ('$r[posnr]'+1,'" . db_escape_string($ekstratekst) . "','$id')", __FILE__ . " linje " . __LINE__);
}
if (isset($_GET['kundeordnr']) && $_GET['kundeordnr']) { #20200407
	$qtxt = "select max(id) as id from ordrer where kundeordnr ='" . db_escape_string($_GET['kundeordnr']) . "'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$id = (int) $r['id'];
}
$returside = nav_sanitize_returside(ifset($_GET, 'returside'));
if (isset($sag_id)) { // Returside sættes til 'sager' fra sager.php #20210715
	#  $returside=urlencode("../sager/sager.php?funktion=vis_sag&amp;sag_id=$sag_id");
}
// luk.php only when THIS window is a popup (popup=1 flag), not on the user's popup
// preference: inside the new-design iframe luk.php cannot close anything and
// used to end on the login page.
$isPopupRequest = ifset($_GET, 'popup') === '1' || ifset($_POST, 'popup') === '1';
if ($isPopupRequest) $returside = "../includes/luk.php?id=$id&tabel=ordrer";

if (($ret_tekst = if_isset($_GET, NULL, 'ret_tekst')) && ($id = (int) if_isset($_GET, NULL, 'id'))) tekstopslag($sort, $id);

if (($tekst_id = (int) if_isset($_GET, NULL, 'tekst_id')) && ($id = (int) if_isset($_GET, NULL, 'id'))) {
	# SST-967 the library id reaches a query, so it is the integer that was read.
	if ($slet_tekst = (int) if_isset($_GET, NULL, 'slet_tekst')) {
		# SST-967 the text library belongs to the tenant, so deleting a row from it is not case work.
		if (substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
			sag_workflow_refuse();
		}
		db_modify("delete from ordretekster where id = '$slet_tekst'", __FILE__ . " linje " . __LINE__);
		header("location:ordre.php?id=$id&ret_tekst=$id");
		exit();
	} elseif (substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
		# SST-967 copying a stored text is reading the shared library, so it needs the module right like the view.
		sag_workflow_refuse();
	} elseif ($r = db_fetch_array(db_select("select tekst from ordretekster where id = '$tekst_id'", __FILE__ . " linje " . __LINE__))) {
		db_modify("insert into ordrelinjer (ordre_id,beskrivelse,posnr) values ('$id','" . db_escape_string($r['tekst']) . "','9999')", __FILE__ . " linje " . __LINE__);
	}
}
if (($tekst_sag_id = (int) if_isset($_GET, NULL, 'tekst_sag_id')) && ($id = (int) if_isset($_GET, NULL, 'id'))) {
	# SST-967 the case whose omfang is inserted has to be the case this page was admitted for, and the value
	# used in the query is the integer that was checked.
	if ($sag_workflow_case_id && $tekst_sag_id !== (int) $sag_workflow_case_id) {
		sag_workflow_refuse();
	}
	$r = db_fetch_array(db_select("select omfang from sager where id = '$tekst_sag_id'", __FILE__ . " linje " . __LINE__));
	db_modify("insert into ordrelinjer (ordre_id,beskrivelse,posnr) values ('$id','" . db_escape_string($r['omfang']) . "','9999')", __FILE__ . " linje " . __LINE__);
}
if ($ny_linjetekst = if_isset($_POST, NULL, 'ny_linjetekst')) {
	$ny_linjetekst = db_escape_string($ny_linjetekst);
	# SST-967 the text library is shared by the whole regnskab, so adding a row to it is not case work: a user
	# without the Ordre right skips the library and still gets the text on the validated order's line below.
	if (!$r = db_fetch_array(db_select("select id from ordretekster where tekst = '$ny_linjetekst'", __FILE__ . " linje " . __LINE__))) {
		if (substr((string)$rettigheder, (int)$modulnr, 1) >= '1') {
			db_modify("insert into ordretekster (tekst) values ('$ny_linjetekst')", __FILE__ . " linje " . __LINE__);
		}
	}
	if ($id = (int) if_isset($_POST, NULL, 'id')) {
		db_modify("insert into ordrelinjer (ordre_id,beskrivelse,posnr) values ('$id','$ny_linjetekst','9999')", __FILE__ . " linje " . __LINE__);
	}
}
// Her hentes flere linjetekster til tilbud
$posnrstart = NULL;
if ((isset($_POST['linjetekster'])) && ($id = (int) if_isset($_POST, NULL, 'id'))) {
	# SST-967 the batch copies the same shared library, so the same rule applies before its first read.
	if (substr((string)$rettigheder, (int)$modulnr, 1) < '1') {
		sag_workflow_refuse();
	}
	$r = db_fetch_array(db_select("select max(posnr) as posnr from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__));
	$posnrstart = $r['posnr'] + 100;
	foreach ($_POST['linjetekster'] as $linjetekster) {
		$nyposnr = $posnrstart += 1;
		$linjetekster_id = (int) $linjetekster;
		if ($r = db_fetch_array(db_select("select tekst from ordretekster where id = '$linjetekster_id'", __FILE__ . " linje " . __LINE__))) {
			db_modify("insert into ordrelinjer (ordre_id,beskrivelse,posnr) values ('$id','" . db_escape_string($r['tekst']) . "','$nyposnr')", __FILE__ . " linje " . __LINE__);
		}
	}
}
#$alert = findtekst(15)
if (!$id) $id = ifset($_GET, 'ordre_id');
$id = (int) $id;
$sort = ifset($_GET, 'sort');
$fokus     = $getFokus; // MB-178 the fokus read at the permission lines (null for a list value or a dropped request)
$b_submit  = ifset($_GET, 'funktion');
$vis_kost  = ifset($_GET, 'vis_kost');
$formularsprog = ifset($_POST, 'sprog');
if ($sort && $fokus && $b_submit == 'vareOpslag') {
	$qtxt = "update settings set var_value='$sort' where var_name='vareOpslag' and var_grp='deb_ordre' and user_id='$bruger_id'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	// Redirect to new grid-based product lookup page
	$bordnr_param = isset($bordnr) && $bordnr ? "&bordnr=$bordnr" : "";
	$url = "productLookup.php?id=$id&art=$art&sort=$sort&fokus=$fokus&vis_kost=$vis_kost&ref=" . urlencode($ref) . "$bordnr_param";
	if (isset($afd_lager)) $url .= "&lager=$afd_lager";
	header("Location: $url");
	exit;
} elseif ($sort && $fokus && $b_submit == 'kontoOpslag') {
	sidehoved($id, "ordre.php", "", "", "Kontoopslag");
	kontoopslag($art, $sort, $fokus, $id, $vis_kost, $ref, 0);
}
$bogfor = 1; 

$gruppe = 0;
if ($id && is_numeric($id)) {
	$r = db_fetch_array(db_select("SELECT adresser.gruppe,ordrer.status,ordrer.sprog FROM ordrer,adresser WHERE ordrer.id = '$id' AND adresser.id=ordrer.konto_id", __FILE__ . " linje " . __LINE__));
	$status = if_isset($r, 0, 'status');
	$gruppe = if_isset($r, 0, 'gruppe');

	$formularsprog = if_isset($r, 'Dansk', 'sprog');
}

// Check customer type from kontotype field
if ($id) {
	$qtxt = "SELECT adresser.kontotype FROM ordrer,adresser WHERE ordrer.id = '$id' AND adresser.id=ordrer.konto_id";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$kontotype = if_isset($r, 0, 'kontotype');

	if ($kontotype == 'erhverv') {
		$incl_moms = $vatBusinessCustomers; # Use business customer VAT setting for business customers
	} else {
		$incl_moms = $vatPrivateCustomers; # Use private customer VAT setting for private customers
	}
}
# SST-967 every request-derived $id has been resolved by now (id, ordre_id, kundeordnr, the tekst
# lookups, POST), and the next statements write to that order, so this is where it has to be checked.
if ($id && !sag_workflow_order_ok($id)) {
	sag_workflow_refuse();
}
if (isset($_GET['vis_lev_addr']) && $id) {
	if ($_GET['vis_lev_addr']) $qtxt = "update ordrer set vis_lev_addr='on' where id='$id'";
	else $qtxt = "update ordrer set vis_lev_addr='' where id='$id'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}
if (($kontakt = if_isset($_GET, NULL, 'kontakt')) && ($id)) {
	db_modify("update ordrer set kontakt='" . db_escape_string($kontakt) . "' where id='$id'", __FILE__ . " linje " . __LINE__);
	# SST-967 the mail address of an order the exception admits is the case customer's, not the request's.
	if ($sag_workflow_case_id) {
		$wf_card = sag_workflow_case_card();
		# A case with no debtor card has no address to pin, so the request is refused like the copy paths do;
		# writing the request's address would route the invoice mail to an address the customer does not own.
		if (!$wf_card) {
			sag_workflow_refuse();
		}
		db_modify("update ordrer set email='" . db_escape_string($wf_card['email']) . "' where id='" . (int) $id . "'", __FILE__ . " linje " . __LINE__);
		unset($wf_card);
	} elseif (isset($_GET['email']) && $_GET['email']) {
		db_modify("update ordrer set email='" . db_escape_string($_GET['email']) . "' where id='$id'", __FILE__ . " linje " . __LINE__);
	}
}

////// Tutorial //////
if ($status < 3) {
	$steps = array();
	$steps[] = array(
		"selector" => "[name=kontonr]",
		"content" => findtekst('2613|Når dette felt er aktivt, kan du trykke Enter med det samme for at søge i kundekataloget, eller du kan indtaste et nyt kontonummer og derefter trykke Enter for at oprette en ny kunde', $sprog_id) . "."
	);
	$steps[] = array(
		"selector" => "#debitorkort",
		"content" => findtekst('2614|Når du har oprettet en ordre, kan du klikke her for at se kundens stamdata', $sprog_id) . "."
	);
	$steps[] = array(
		"selector" => "[name=vare0]",
		"content" => findtekst('2615|Her kan du indtaste et varenummer for at tilføje en vare til ordren', $sprog_id) . "."
	);
	$steps[] = array(
		"selector" => "[name=lookUp]",
		"content" => findtekst('2616|Når et varenummerfelt er aktivt, kan du foretage et opslag af alle dine varer ved at klikke her', $sprog_id) . "."
	);
	$steps[] = array(
		"selector" => "[name=udskriv_til]",
		"content" => findtekst('2617|Her kan du vælge, hvordan ordren skal udskrives, når du fakturerer den – f.eks. til mail, som PDF eller sendt gennem NemHandel med digital fakturering', $sprog_id) . "."
	);
	$steps[] = array(
		"selector" => "[name=betalingsbet]",
		"content" => findtekst('2618|Her kan du vælge dine betalingsbetingelser. Disse trækkes automatisk fra kundens opsætning.', $sprog_id)
	);
	$steps[] = array(
		"selector" => "[name=betalingsdage]",
		"content" => findtekst('2619|Her kan du vælge dine betalingsdage. Disse trækkes automatisk fra kundens opsætning.', $sprog_id)
	);
	$steps[] = array(
		"selector" => "[name=ean]",
		"content" => findtekst('2620|Her kan du indtaste et identifikationsnummer (f.eks. GLN eller EAN), for eksempel hvis du fakturerer offentlige instanser såsom kommuner eller bruger digitale faktureringssystemer. Angiv typen og nummeret, f.eks. \'GLN:123456789102\'', $sprog_id)
	);

	include(__DIR__ . "/../includes/tutorial.php");
	create_tutorial("deb-order", $steps);
}
////// Tutorial end //////


// $other_actions = ['print_to', 'copy', 'print', 'credit', 'save', 'submit', 'localPrint',];
// $has_other_action = false;
// foreach ($other_actions as $action) {
//     if (isset($_POST[$action])) {
// 		
//         $has_other_action = true;
//         break;
//     }
// }

// if (isset($_POST['invoice_dragdrop']) && $_POST['invoice_dragdrop'] == '1' && $id && !$has_other_action) {
//     $linjeantal = (int)if_isset($_POST, 0, 'linjeantal');

//     for ($x = 1; $x <= $linjeantal; $x++) {
//         $linje_id_val = if_isset($_POST, NULL, "linje_id")[$x] ?? 0;
//         $posn_val = if_isset($_POST, NULL, "posn$x") ?? 0;

//         if ($linje_id_val && is_numeric($posn_val)) {
//             $qtxt = "UPDATE ordrelinjer SET posnr = '$posn_val' WHERE id = '$linje_id_val' AND ordre_id = '$id'";
//             db_modify($qtxt, __FILE__ . " linje " . __LINE__);
//         }
//     }

//     
//     if (function_exists('updateOrderCost')) {
//         updateOrderCost($id);
//     }

// 	 if (isset($_POST['sprog'])) {
//         $formularsprog = db_escape_string($_POST['sprog']);
//         db_modify("UPDATE ordrer SET sprog = '$formularsprog' WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
//     }

//     if (isset($_POST['pbs'])) {
//         $pbs_val = db_escape_string($_POST['pbs']);
//         db_modify("UPDATE ordrer SET pbs = '$pbs_val' WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
//     }

// 	 if (isset($_POST['email'])) {
//         $email_val = db_escape_string($_POST['email']);
//         db_modify("UPDATE ordrer SET email = '$email_val' WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
//     }

// 	  if (isset($_POST['phone'])) {
//         $phone_val = db_escape_string($_POST['phone']);
//         db_modify("UPDATE ordrer SET phone = '$phone_val' WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
//     }

//     if (isset($_POST['udskriv_til'])) {
//         $udskriv_til_val = db_escape_string($_POST['udskriv_til']);
//         db_modify("UPDATE ordrer SET udskriv_til = '$udskriv_til_val' WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
//     }






// 	if (isset($_POST['genfakt'])) {
// 			$genfakt = trim($_POST['genfakt']);
// 			if ($genfakt !== '') {
// 				if ($genfakt !== '-') {
// 					db_modify("UPDATE ordrer SET nextfakt='".usdate($genfakt)."' WHERE id='$id'", __FILE__ . " linje " . __LINE__);
// 				} else {
// 					db_modify("UPDATE ordrer SET nextfakt=NULL WHERE id='$id'", __FILE__ . " linje " . __LINE__);
// 				}
// 			}
// 		}


// 
//     // print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id&returside=$returside\">\n";
//     // exit;
// }
// MB-178 Whether the permission gate admitted this request for write (a POST, or a GET whose level became 'write' before or
// inside online.php). The customer move and the fill-in below only write for such a request.
$orderWriteAdmitted = (isset($permission_level) && $permission_level === 'write') || ifset($_SERVER, 'REQUEST_METHOD') === 'POST';
if (!strstr((string) $getFokus, 'lev_') && is_numeric($getKontoId)) { # <- 2008.05.11  Bliver kaldt ved skift af kontonr for ordrern
	// MB-178 The customer id and the order id are read as whole numbers with orderGetPositiveInt() before any SQL in this block,
	// the same way as the permission gate's check, so the gate and the move always agree and only those numbers reach the SQL.
	require_once __DIR__ . '/orderIncludes/orderGetMovesCustomer.php';
	require_once __DIR__ . '/orderIncludes/orderCustomerActions.php';
	$konto_id = orderGetPositiveInt($getKontoId);
	$moveOrderId = orderGetPositiveInt($id);
	$q = db_select("select * from adresser where id = '$konto_id'", __FILE__ . " linje " . __LINE__);
	if ($r = db_fetch_array($q)) {
		$kontonr = $r['kontonr'];
		$firmanavn = db_escape_string($r['firmanavn']);
		$addr1 = db_escape_string($r['addr1']);
		$addr2 = db_escape_string($r['addr2']);
		$postnr = trim($r['postnr']);
		$bynavn = trim($r['bynavn']);
		$pbs = trim((string) ifset($r, 'pbs', ''));
		if ($postnr && !$bynavn) $bynavn = bynavn($postnr);
		$bynavn = db_escape_string($bynavn);
		$postnr = db_escape_string($postnr);
		$land = db_escape_string($r['land']);
		$betalingsdage = $r['betalingsdage'];
		$betalingsbet = $r['betalingsbet'];
		if ($vis_saet) {
			$betalingsdage = 0;
			$betalingsbet = 'Kontant';
		}
		$cvrnr = db_escape_string($r['cvrnr']);
		$ean = db_escape_string($r['ean']);
		$institution = db_escape_string($r['institution']);
		$email = db_escape_string(getKontaktEmail($konto_id, 'faktura'));
		$mail_fakt = $r['mailfakt'];
		$phone = $r['tlf'];
		if (empty($phone)) {
			$r_div2 = db_fetch_array(db_select("select box5 from grupper WHERE art = 'DIV' and kodenr='2'", __FILE__ . " linje " . __LINE__));
			if ($r_div2['box5'] === "on") $phone = $kontonr;
		}
		if ($r['pbs_nr'] > 0) {
			$pbs_nr = $r['pbs_nr'];
			$pbs = 'BS';
		}
		$kontakt = db_escape_string($r['kontakt']);
		$notes = db_escape_string($r['notes']);
		$gruppe = db_escape_string($r['gruppe']);
		$kontoansvarlig = db_escape_string($r['kontoansvarlig']);

		$lev_firmanavn = db_escape_string($r['lev_firmanavn']);
		$lev_addr1 = db_escape_string($r['lev_addr1']);
		$lev_addr2 = db_escape_string($r['lev_addr2']);
		$lev_postnr = trim($r['lev_postnr']);
		$lev_bynavn = trim($r['lev_bynavn']);
		if ($lev_postnr && !$lev_bynavn) $lev_bynavn = bynavn($lev_postnr);
		$lev_bynavn = db_escape_string($lev_bynavn);
		$lev_postnr = db_escape_string($lev_postnr);
		$lev_land = db_escape_string($r['lev_land']);
		$lev_kontakt = db_escape_string($r['lev_kontakt']);
		$lev_email = db_escape_string($r['lev_email']);

		(findtekst('244|Ordrefelt 1', $sprog_id) == findtekst('255|Ekstrafelt 1', $sprog_id)) ? $felt_1 = db_escape_string($r['felt_1']) : $felt_1 = '';
		(findtekst('245|Ordrefelt 2', $sprog_id) == findtekst('256|Ekstrafelt 2', $sprog_id)) ? $felt_2 = db_escape_string($r['felt_2']) : $felt_2 = '';
		(findtekst('246|Ordrefelt 3', $sprog_id) == findtekst('257|Ekstrafelt 3', $sprog_id)) ? $felt_3 = db_escape_string($r['felt_3']) : $felt_3 = '';
		(findtekst('247|Ordrefelt 4', $sprog_id) == findtekst('258|Ekstrafelt 4', $sprog_id)) ? $felt_4 = db_escape_string($r['felt_4']) : $felt_4 = '';
		(findtekst('248|Ordrefelt 5', $sprog_id) == findtekst('259|Ekstrafelt 5', $sprog_id)) ? $felt_5 = db_escape_string($r['felt_5']) : $felt_5 = '';
	}

	if (!isset($afd)) $afd = 0;
	if (!isset($ansat_navn)) $ansat_navn = NULL;
	if (!$afd && $moveOrderId) { #20150302+04
		$r = db_fetch_array(db_select("select afd,ref from ordrer where id = '$moveOrderId'", __FILE__ . " linje " . __LINE__));
		$afd = ifset($r, 'afd');
		if (!$afd) error_log("afd is not set for ordre ");
	}

	$current_user_afd = 0;
	$current_user_navn = '';
	$current_user_sprog = ''; // User's background setting
	$qtxt = "select id,ansat_id from brugere where brugernavn = '" . db_escape_string((string) $brugernavn_raw) . "'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	if ($r && ifset($r, 'ansat_id')) {
		$r2 = db_fetch_array(db_select("select navn,afd from ansatte where id = '" . (int) ifset($r, 'ansat_id') . "'", __FILE__ . " linje " . __LINE__));
		if ($r2) {
			$current_user_navn = $r2['navn'];
			$current_user_afd = $r2['afd'];
		}
		// Load user's background setting
		$current_user_sprog = get_settings_value('sprog', 'brugerSprog', 'Dansk', $r['id']);
	} else {
		error_log("ansat_id is not set in the database for brugernavn: $brugernavn");
	}

	if (!isset($ansat_navn) || !$ansat_navn) {
		$ansat_navn = $current_user_navn ? $current_user_navn : $brugernavn;
	}

	if (!$afd && $current_user_afd) {
		$afd = $current_user_afd;
	}


	if ($kontoansvarlig) {
		$query = db_select("select navn,afd from ansatte where id='$kontoansvarlig'", __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		if ($row) {
			$ansat_navn = $row['navn'];
			if (!$afd) $afd = $row['afd'];
		}
	}

	if ($ansat_navn) $ref = $ansat_navn;

	$afd = (int)$afd;

	if ($gruppe) {
		$r = db_fetch_array(db_select("select box1,box3,box4,box6,box8,box9 from grupper where art='DG' and kodenr='$gruppe'", __FILE__ . " linje " . __LINE__));
		$tmp = (int)substr($r['box1'], 1, 1);
		$rabatsats = (float)$r['box6'];
		$formularsprog = $r['box4'];
		// Use user defined background if available
		if ($current_user_sprog) {
			$formularsprog = $current_user_sprog;
		}
		$valuta = $r['box3'];
		$b2b = $r['box8'];
		($r['box9']) ? $omkunde = 'on' : $omkunde = '';
		$qtxt = "select box2 from grupper where art='SM' and kodenr='$tmp'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$momssats = (float)$r['box2'];
	} elseif ($konto_id) {
		$alert1 = findtekst('1822|Debitoren er ikke tilknyttet en debitorgruppe', $sprog_id); #20210806
		print "<BODY onLoad=\"javascript:alert('$alert1')\">\n";
		// MB-178 Only the whole-number ids and an encoded fokus reach the page (an empty order id stays empty).
		$moveOrderIdText = $moveOrderId ? (string) $moveOrderId : '';
		print "<meta http-equiv=\"refresh\" content=\"0;URL=debitorkort.php?id=$konto_id&returside=../debitor/ordre.php&ordre_id=$moveOrderIdText&fokus=" . urlencode((string) $getFokus) . "?id=$moveOrderIdText\">\n";
		exit;
	}

	// SST-967 the order this request names is checked against the case that admitted the page before the move, as on master.
	if ($id && !sag_workflow_order_ok($id)) {
		sag_workflow_refuse();
	}
	// MB-178 The customer move (another customer than the order has) is the named handler orderMoveToCustomer().
	orderMoveToCustomer($moveOrderId, $konto_id, $orderWriteAdmitted, orderPickCustomerValues(get_defined_vars()));
} elseif (strstr((string) $getFokus, 'lev_') && is_numeric($getKontoId) && $id) { # <- 2011.03.29
	// MB-178 As in the block above: the ids reach the SQL only as whole numbers; the update is the named handler orderSetDeliveryCustomer().
	require_once __DIR__ . '/orderIncludes/orderGetMovesCustomer.php';
	require_once __DIR__ . '/orderIncludes/orderCustomerActions.php';
	$konto_id = orderGetPositiveInt($getKontoId);
	$delivery = orderSetDeliveryCustomer(orderGetPositiveInt($id), $konto_id);
	if ($delivery) {
		$lev_navn = (string) ifset($delivery, 'lev_navn', '');
		$lev_addr1 = (string) ifset($delivery, 'lev_addr1', '');
		$lev_addr2 = (string) ifset($delivery, 'lev_addr2', '');
		$lev_postnr = (string) ifset($delivery, 'lev_postnr', '');
		$lev_bynavn = (string) ifset($delivery, 'lev_bynavn', '');
		$lev_kontakt = (string) ifset($delivery, 'lev_kontakt', '');
		$lev_land = (string) ifset($delivery, 'lev_land', '');
	}
}
if (!$id && $konto_id && $kontonr && !strstr($b_submit, 'Opslag')) {
	if (!is_numeric($default_procenttillag)) $default_procenttillag = 0;
	$ordrenr = get_next_order_number('DO');
	if (strlen($phone) > 15) $phone = substr($phone, 0, 15);
	$ordredate = date("Y-m-d");
	$vis_lev_addr = '';
	$afd = (int)$afd;
	// 20261020 ASR CRM "Opret ordre" (debitor/crm.php) opens ordre.php?konto_id=..&ordrestatus=1: the new order starts as an
	//              order (status 1) instead of an offer (status 0). Without the flag nothing changes.
	$newOrderStatus = (isset($_GET['ordrestatus']) && $_GET['ordrestatus'] === '1') ? '1' : '0';
	$qtxt = "insert into ordrer (ordrenr,konto_id,kontonr,firmanavn,addr1,addr2,postnr,bynavn,land,betalingsdage,betalingsbet,";
	$qtxt .= "cvrnr,ean,institution,email,mail_fakt,phone,notes,art,ordredate,momssats,tidspkt,ref,performed_by,";
	$qtxt .= "valuta,sprog,kontakt,pbs,afd,status,restordre,lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_land,lev_email,";
	$qtxt .= "lev_kontakt,vis_lev_addr,felt_1,felt_2,felt_3,felt_4,felt_5,procenttillag,omvbet";
	# SST-967 an order created from a case page belongs to that case, or the case gate could never admit it again.
	$qtxt .= $sag_workflow_case_id ? ",sag_id" : "";
	$qtxt .= ")";
	$qtxt .= " values ";
	$qtxt .= "($ordrenr,'$konto_id','$kontonr','$firmanavn','$addr1','$addr2','$postnr','$bynavn','$land','$betalingsdage','$betalingsbet',";
	$qtxt .= "'$cvrnr','$ean','$institution','$email','$mail_fakt','$phone','$notes','DO','$ordredate','$momssats','$tidspkt','" . db_escape_string((string) $ref) . "','" . db_escape_string((string) $performed_by) . "',";
	$qtxt .= "'$valuta','$formularsprog','$kontakt','$pbs','$afd','$newOrderStatus','0','$lev_firmanavn','$lev_addr1','$lev_addr2','$lev_postnr','$lev_bynavn','$lev_land','$lev_email',";
	$qtxt .= "'$lev_kontakt','$vis_lev_addr','$felt_1','$felt_2','$felt_3','$felt_4','$felt_5','$default_procenttillag','$omkunde'";
	$qtxt .= $sag_workflow_case_id ? ",'$sag_workflow_case_id'" : "";
	$qtxt .= ")";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);

	# SST-967 the order this request created is the id the insert returned, not the newest order for the
	# customer and date, which a concurrent insert can win.
	$sst967_inserted_id = ordre_last_insert_id();

	# Porto vare system
	## Create a new order line on creation from the specified sku
	$sku = get_settings_value("porto_varnr", "ordre", null);
	if ($sku != null && $sst967_inserted_id) {
		# SST-967 the line goes on the order the insert returned. Without that id there is no proof which order
		# this request created - the order number is not unique - so the Porto line is skipped instead.
		$query = db_select("select * from varer where varenr='$sku' or varenr_alias='$sku' or stregkode='$sku' limit 1", __FILE__ . " linje " . __LINE__);
		$vare = db_fetch_array($query);
		opret_ordrelinje($sst967_inserted_id, $vare["id"], $vare["varenr"], 1, $vare["beskrivelse"], $vare["salgspris"], 0, 0, "DO", "", "", "", "", "", "", "", "", "", "", "", "");
	}

	if ($sst967_inserted_id) {
		$id = $sst967_inserted_id;
		# SST-967 this page created it, so the case checks may not refuse it.
		$sst967_created_order = $sst967_inserted_id;
	}
	# When the connection cannot report the inserted id, the page stays on "create" rather than guessing an
	# order by a number that is not unique.
	// 20261020 ASR An order created from the CRM keeps its way back (the customer's drawer): the returside is only in
	//              the first request, and after a save the page would otherwise fall back to the nav stack.
	if ($id && $returside && strpos($returside, 'crm.php?') === 0) {
		db_modify("update ordrer set returside = '" . db_escape_string($returside) . "' where id = '" . (int) $id . "'", __FILE__ . " linje " . __LINE__);
	}
	// 20261020 ASR An offer/order started from a CRM deal is linked to it (crm_deals.ordre_id).
	// Only an actor who may write CRM and sales orders can link a deal that has no document yet.
	if ($id && perm_can('crm.access', 'write') && isset($_GET['crm_deal']) && ctype_digit((string) $_GET['crm_deal']) && tbl_exists('crm_deals')
		&& perm_can('debitor.ordre', 'write')) {
		$crmDeal = (int) $_GET['crm_deal'];
		$crmD = db_fetch_array(db_select("select title from crm_deals where id = '$crmDeal' and konto_id = '" . (int) $konto_id . "' and state = 'open' and (ordre_id is null or ordre_id = 0)", __FILE__ . " linje " . __LINE__));
		if ($crmD) {
			db_modify("update crm_deals set ordre_id = '" . (int) $id . "' where id = '$crmDeal'", __FILE__ . " linje " . __LINE__);
			// 20261026 ASR the deal's history says which quote/order was made for it (CRM review R32)
			include_once(__DIR__ . "/../includes/crmFunctions.php");
			if (function_exists('crm_insert_entry')) {
				crm_insert_entry((int) $konto_id, 'deal', (int) $ansat_id, 0, crm_t('Handel »%s«: %s', crm_out($crmD['title']), crm_t($newOrderStatus === '1' ? 'Ordre %s' : 'Tilbud %s', (int) $ordrenr)), null);
			}
		}
	}
} elseif ($status < 3 && $id && $firmanavn) {
	// MB-178 The fill-in of an incomplete order is the named handler orderFillInCustomer(); the order id reaches the SQL only as a
	// whole number. It returns null when the order does not exist.
	require_once __DIR__ . '/orderIncludes/orderGetMovesCustomer.php';
	require_once __DIR__ . '/orderIncludes/orderCustomerActions.php';
	$fillOrderId = orderGetPositiveInt($id);
	// SST-967 an order without a firmanavn is checked against the case that admitted the page before it is filled in, as on master.
	$filled = orderFillInCustomer($fillOrderId, $orderWriteAdmitted, orderPickCustomerValues(get_defined_vars()), function () use ($id) {
		if ($id && !sag_workflow_order_ok($id)) {
			sag_workflow_refuse();
		}
	});
	if ($filled && !$restordre) {
		$restordre = 0; # 20201215
	}
	if ($filled === null) {
		$query = db_select("select hvem from ordrer where id = '$fillOrderId' and hvem != '' and hvem != '" . db_escape_string((string) $brugernavn_raw) . "'", __FILE__ . " linje " . __LINE__);
		$alert = findtekst('1823|Ordren er overtaget af', $sprog_id);
		if (($row = db_fetch_array($query)) && ifset($row, 'hvem')) {
			print "<BODY onLoad=\"javascript:alert('$alert " . ifset($row, 'hvem') . "')\">\n";
		} elseif (ifset($row, 'hvem')) {
			$alert1 = findtekst('1824|Du er blevet smidt af', $sprog_id); #20210809
			print "<BODY onLoad=\"javascript:alert('$alert1')\">\n";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=$returside\">\n";
		}
	}
}
if ($id && $status < 3 && isset($_GET['vare_id'])) {
	$vare_id[0] = if_isset($_GET, 0, 'vare_id');
	$lager[0] = if_isset($_GET, NULL, 'lager');
	$query = db_select("select grupper.box6 as box6,ordrer.valuta as valuta,ordrer.ordredate as ordredate,ordrer.status as status from ordrer,adresser,grupper where ordrer.id='$id' and adresser.id=ordrer.konto_id and grupper.art='DG' and " . nr_cast("grupper.kodenr") . "=adresser.gruppe", __FILE__ . " linje " . __LINE__);
	$row = db_fetch_array($query);
	if (if_isset($row, NULL, 'status') > 2) {
		print "Hmmm - har du brugt browserens opdater eller tilbageknap???";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php?id=$id\">\n";
		exit;
	} else {
		// Check if $vare_id[0] is not an array and can be a valid database ID
		if (!is_array($vare_id[0]) && (is_int($vare_id[0]) || is_numeric($vare_id[0]))) {
			if ($r = db_fetch_array(db_select("select id,varenr,samlevare,salgspris from varer where id = '$vare_id[0]'", __FILE__ . " linje " . __LINE__))) {
				$varenr[0] = $r['varenr']; // raw, as the user would type it; escaped where a query uses it (SST-1063)
				// If a specific variant barcode is provided (from productLookup), use it so opret_ordrelinje can resolve the correct variant_id
				if (isset($_GET['vsc']) && $_GET['vsc']) {
					$varenr[0] = $_GET['vsc'];
				}
				$lookupPick = array('item_id' => (int)$r['id'], 'variant_barcode' => (string)ifset($_GET, 'vsc', '')); // SST-1176
				gendan_saet($id);
			}
		}
	}
}
# 20261118 SST-1031 a general copy of an original quote (OT) on a case, e.g. from an order form opened before
# the button was hidden, goes to the case copy instead; checked on the stored order before the note, Gem and copy writes below
# (20261202 SST-1031: the GET konto_id account and delivery-account updates above can still run first in a combined request)
# Same precedence as the b_submit dispatch below: the copy button, or a posted b_submit with "Kopi" when no other named button is set.
$copyRequested = !empty($_POST['copy']);
if (!$copyRequested) {
	$namedAction = false;
	foreach (array('credit', 'delete', 'doInvoice', 'deliver', 'receive', 'lookUp', 'print', 'save', 'send') as $actionKey) {
		if (!empty($_POST[$actionKey])) $namedAction = true;
	}
	$copyRequested = !$namedAction && strstr((string) ifset($_POST, 'b_submit', ''), 'Kopi');
}
if ($copyRequested) {
	$copySourceId = (int)(ifset($_POST, 'id', 0) ?: $id);
	if ($copySourceId && !sag_workflow_order_ok($copySourceId)) { # 20261210 SST-1031 SST-967: only an order of the admitted case
		sag_workflow_refuse();
	}
	$r = $copySourceId ? db_fetch_array(db_select("select art, sag_id, konto_id from ordrer where id = '$copySourceId'", __FILE__ . " linje " . __LINE__)) : NULL;
	if ($r && $r['art'] == 'OT' && (int)$r['sag_id']) {
		$copyCaseId = (int)$r['sag_id'];
		$copyAccountId = (int)$r['konto_id'];
		print "<meta http-equiv=\"refresh\" content=\"0;URL=../sager/sager.php?funktion=kopi_ordre&amp;sag_id=$copyCaseId&amp;konto_id=$copyAccountId&amp;ordre_id=$copySourceId&amp;returside=ordre\">\n";
		exit;
	}
}
if (isset($_POST['orderNoteText']) && $id) {
	$orderNoteText = $_POST['orderNoteText'];
	$notes = db_escape_string($orderNoteText);
	$qtxt = "update ordrer set notes='" . db_escape_string($orderNoteText) . "' where id=$id";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
} elseif ($id) {
	$qtxt = "select notes from ordrer where id='$id'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	$orderNoteText = if_isset($r, NULL, 'notes');
}

if (isset($_POST['copy']) && $_POST['copy']) $b_submit = 'Kopier';
elseif (isset($_POST['credit']) && $_POST['credit']) $b_submit = 'Krediter';
elseif (isset($_POST['delete']) && $_POST['delete']) $b_submit = 'Slet';
elseif (isset($_POST['doInvoice']) && $_POST['doInvoice']) $b_submit = 'doInvoice';
elseif (isset($_POST['deliver']) && $_POST['deliver']) $b_submit = 'Lever';
elseif (isset($_POST['receive']) && $_POST['receive']) $b_submit = 'Lever';
elseif (isset($_POST['lookUp']) && $_POST['lookUp']) $b_submit = 'Opslag';
elseif (isset($_POST['print']) && $_POST['print']) $b_submit = 'Udskriv';
elseif (isset($_POST['save']) && $_POST['save']) $b_submit = 'Gem';
elseif (isset($_POST['send']) && $_POST['send']) $b_submit = 'Send';
else $b_submit  = if_isset($_POST, NULL, 'b_submit');
if ($b_submit == 'Credit') $b_submit = 'Krediter';
// MB-74: fingerprint of a POST that adds a new order line, remembered once the line is committed.
$orderLineReplayKey = orderLineReplayKey($_POST, (string)$db, (string)$brugernavn);
$orderLineSaved = false;
if (($b_submit || isset($_POST['udskriv_til'])) && $id = $_POST['id']) {
	$id = (int)$_POST['id']; // SD-639: was raw request input reaching several SQL sinks in this handler unescaped
	if ($id && !sag_workflow_order_ok($id)) {
		sag_workflow_refuse();
	}
	$sum = if_isset($_POST, NULL, 'sum');

	$phone = trim($_POST['phone']);
	$phone = str_replace(' ', '', $phone); # 20261118 SST-1031 escaped once in the update below, after the length limit

	$email = trim($_POST['email']);
	$email = str_replace(' ', '', $email);
	if (substr($email, 0, 11) == "debitoripad") {
		$q = db_select("select email, firmanavn, phone, addr1, postnr, bynavn from ordrer where id='" . (int)if_isset($_GET, 0, 'id') . "'", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		$email = $r["email"];
		$phone = $r["phone"];
		$firmanavn = $r["firmanavn"];
		$addr1 = $r["addr1"];
		$postnr = $r["postnr"];
		$bynavn = $r["bynavn"];
	}

	if (strpos($phone, '@') && !$email) {
		$email = $phone;
		$phone = '';
	}
	if (strlen($phone) > 15) {
		alert("" . findtekst('1825|telefonummer må maks være på 15 cifre', $sprog_id) . "");
		$phone = substr($phone, 0, 15);
	}
	$udskriv_til = db_escape_string($_POST['udskriv_til']); // SD-639: reaches an UPDATE ordrer statement below unescaped
	if ($udskriv_til == 'localPrint') {
		setcookie('localPrint', 'on', time() + 10000000000, '/', 'saldi.dk');
		$localPrint = 'on';
		$udskriv_til = 'PDF';
	} else {
		setcookie('localPrint', 'off', time() + 10, '/', 'saldi.dk');
		$localPrint = NULL;
	}
	$formularsprog = db_escape_string(if_isset($_POST, ($current_user_sprog ? $current_user_sprog : 'Dansk'), 'sprog')); # 2022113 Tilføjet 'sprog # SD-639: reaches an UPDATE ordrer statement below unescaped
	$mail_bilag = if_isset($_POST, NULL, 'mail_bilag'); # 20131122 Tilføjet 'mail_bilag'
	$genfakt = if_isset($_POST, NULL, 'genfakt');
	if ($genfakt == '') $genfakt = '-';
	$ean = db_escape_string(trim($_POST['ean']));
	if (strpos($email, "@") && strpos($email, ".") && strlen($email) > 5 && $udskriv_til == 'email') $mail_fakt = 'on';
	elseif ($udskriv_til == 'email') {
		$alert = findtekst('1826|e-mail ikke gyldig Faktura kan ikke sendes', $sprog_id);
		print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
		$udskriv_til = "PDF";
	}
	if (($udskriv_til == 'oioxml' || $udskriv_til == 'oioubl') && strlen($ean) != 13) {
		$alert1 = findtekst('1827|EAN-nr. ikke gyldigt Ikke', $sprog_id);
		$alert2 = findtekst('1828|men 13 cifre i alt. Der kan ikke udskrives til', $sprog_id);
		print "<BODY onLoad=\"javascript:alert('$alert1 " . strlen($ean) . ", $alert2 $udskriv_til.')\">\n";
		$udskriv_til = "PDF";
	}
	if ($sum < 0 && strstr($udskriv_til, 'PBS')) {
		$udskriv_til = 'PDF';
		$pbs = '';
	}
	if (substr($udskriv_til, 0, 3) == 'PBS') {
		$udskriv_til = 'PBS';
		$pbs = "BS";
	}
	if ($udskriv_til == 'oioubl') $oioubl = "on";

	// safety: ordrer.pbs / mail_fakt / mail_bilag are all varchar(2). Clamp any
	// over-long value so a legacy/long code can't crash the write ("value too long
	// for type character varying(2)"). No-op for normal values (''/on/BS/FI).
	if (strlen((string)$pbs) > 2)        $pbs        = substr((string)$pbs, 0, 2);
	if (strlen((string)$mail_fakt) > 2)  $mail_fakt  = substr((string)$mail_fakt, 0, 2);
	if (strlen((string)$mail_bilag) > 2) $mail_bilag = substr((string)$mail_bilag, 0, 2);
	$mail_bilag = db_escape_string($mail_bilag); // SD-639: raw request input, was reaching the UPDATE below unescaped - escaped AFTER the clamp above so a truncation can never land mid-escape-sequence
	# SST-967 the same rule as above: a request the exception admits takes both mail fields from the case card.
	if ($sag_workflow_case_id) {
		$wf_card = sag_workflow_case_card();
		if (!$wf_card) {
			sag_workflow_refuse();
		}
		$email = (string) $wf_card['email']; # 20261210 SST-1031 raw like the form email here; escaped once in the update below
		$mail_fakt = $wf_card['mailfakt'];
		unset($wf_card);
	}
	$qtxt = "update ordrer set sprog = '$formularsprog', email='" . db_escape_string((string) $email) . "',mail_fakt='" . db_escape_string((string) $mail_fakt) . "',phone='" . db_escape_string((string) $phone) . "',pbs='" . db_escape_string((string) $pbs) . "',";
	$qtxt .= "udskriv_til='$udskriv_til',  mail_bilag='$mail_bilag',ean='$ean' where id='$id'";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	if ($genfakt && $genfakt != '-') db_modify("update ordrer set nextfakt='" . usdate($genfakt) . "' where id='$id'", __FILE__ . " linje " . __LINE__);
	elseif ($genfakt == '-') {
		db_modify("update ordrer set nextfakt=NULL where id='$id'", __FILE__ . " linje " . __LINE__);
		$genfakt = NULL;
	}
}
if (isset($_POST['opdat_mailtext'])) {
	$id = (int)$_POST['id']; // SD-639: was raw request input reaching several SQL sinks in this handler unescaped
	if ($id && !sag_workflow_order_ok($id)) {
		sag_workflow_refuse();
	}
	$mail_subj = db_escape_string(if_isset($_POST['mail_subj']));
	$mail_text = db_escape_string(str_replace("\n", "<br>", if_isset($_POST['mail_text'])));
	db_modify("update ordrer set mail_subj='$mail_subj',mail_text='$mail_text' where id='$id'", __FILE__ . " linje " . __LINE__);
}

if (isset($_REQUEST['newAccountNo']) && $newAccountNo = $_REQUEST['newAccountNo']) {
	if (strtolower($newAccountNo == 'n')) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=debitorkort.php?returside=../debitor/ordre.php&ordre_id=$id&fokus=kontonr\">\n";
		exit;
	} elseif (strtolower($newAccountNo == 'o')) {
		kontoopslag('DO', 'firmanavn', 'kontonr', $id, '', '', '', '', '', '', '', '', '', '', '', '', '');
	} elseif (is_numeric($newAccountNo)) {
		$qtxt = "select id from adresser where art='D' and kontonr='" . db_escape_string($newAccountNo) . "' ";
		$qtxt2 = "select id from adresser where art='D' and tlf='" . db_escape_string($newAccountNo) . "' ";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?fokus=kontonr&id=$id&konto_id=$r[id]\">\n";
			exit;
		} elseif ($r = db_fetch_array(db_select($qtxt2, __FILE__ . " linje " . __LINE__))) {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?fokus=kontonr&id=$id&konto_id=$r[id]\">\n";
			exit;
		} else {
			// SD-338: Account number does not exist - go to kontoopslag to show create customer form
			kontoopslag('DO', 'kontonr', 'kontonr', $id, $newAccountNo, '', '', '', '', '', '', '', '', '', '', '', '');
			exit;
		}
	} elseif ($newAccountNo) {
		$x = 0;
		$qtxt = "select id from adresser where art='D' ";
		$qtxt .= " and (lower(firmanavn) like '" . db_escape_string(strtolower($newAccountNo)) . "')";
		$qtxt .= "or (upper(firmanavn) like '" . db_escape_string(strtoupper($newAccountNo)) . "')";
		$qtxt .= "or (firmanavn like '" . db_escape_string($newAccountNo) . "')";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$ids[$x] = $r['id'];
			$x++;
		}
		if ($x == 1) print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?fokus=kontonr&id=$id&konto_id=$ids[0]\">\n";
		else kontoopslag('DO', 'firmanavn', 'firmanavn', $id, '', $newAccountNo, '', '', '', '', '', '', '', '', '', '', '');
		#    else {
		#      print "<meta http-equiv=\"refresh\" content=\"0;URL=debitorkort.php?";
		#      print "returside=../debitor/ordre.php&ordre_id=$id&fokus=kontonr\">\n";
		#      exit;
		#    }
	}
}

if ($b_submit) {

	$fokus = if_isset($_POST['fokus']);
	if (strstr($b_submit, "Del ordre")) $b_submit = "del_ordre";
	$ordrenr = $_POST['ordrenr'];
	$kred_ord_id = $_POST['kred_ord_id'];
	$art = $_POST['art'];
	$kontonr = db_escape_string(if_isset($_POST, 0, 'kontonr')); //don't cast to int, until tables are all updated such that no values like; 002343, 0048322, etc. which are currently valid, but would be changed if cast to int. # SD-639: was raw request input reaching the SQL below unescaped
	$rb = if_isset($_POST, 0, 'konto_id');
	$konto_id = (int)$rb; #20210719
	if ($id && $kontonr && !$konto_id) { #20150222
		$r = db_fetch_array(db_select("select id from adresser where kontonr = '$kontonr' and art = 'D'", __FILE__ . " linje " . __LINE__));
		if ($konto_id = $r['id']) db_modify("update ordrer set konto_id='$r[id]' where id='$id'", __FILE__ . " linje " . __LINE__);
		else $kontonr = '0';
	}
	$firmanavn = isset($_POST['firmanavn']) ? db_escape_string(trim($_POST['firmanavn'])) : '';
	$addr1 = isset($_POST['addr1']) ? db_escape_string(trim($_POST['addr1'])) : '';
	$addr2 = isset($_POST['addr2']) ? db_escape_string(trim($_POST['addr2'])) : '';
	$postnr = isset($_POST['postnr']) ? trim($_POST['postnr']) : '';
	$bynavn = isset($_POST['bynavn']) ? trim($_POST['bynavn']) : '';

	if ($postnr && !$bynavn) $bynavn = bynavn($postnr);
	$bynavn = db_escape_string((string) $bynavn); # 20261118 SST-1031 also the bynavn() result
	$postnr = db_escape_string($postnr);
	$land = db_escape_string(trim($_POST['land']));
	$email = db_escape_string(trim($_POST['email']));
	$phone = if_isset($_POST['phone']);

	if (strpos($phone, '@') && !$email) {
		$email = db_escape_string((string) $phone); # 20261118 SST-1031 escaped like the email field
		$phone = '';
	}
	if (strlen($phone) > 15) {
		alert("" . findtekst(1825, $sprog_id) . "");
		$phone = substr($phone, 0, 15);
	}
	if (substr($email, 0, 11) == "debitoripad") {
		$q = db_select("select email, firmanavn, phone, addr1, postnr, bynavn from ordrer where id='" . (int)if_isset($_GET, 0, 'id') . "'", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		# 20261118 SST-1031 escaped like the form values they replace; phone is escaped where it is used
		$email = db_escape_string((string) $r["email"]);
		$phone = $r["phone"];
		$firmanavn = db_escape_string((string) $r["firmanavn"]);
		$addr1 = db_escape_string((string) $r["addr1"]);
		$postnr = db_escape_string((string) $r["postnr"]);
		$bynavn = db_escape_string((string) $r["bynavn"]);
	}

	$ean = isset($_POST['ean']) ? db_escape_string(trim($_POST['ean'])) : ''; // Default value if not set
	$kontakt = isset($_POST['kontakt']) ? db_escape_string(trim($_POST['kontakt'])) : '';
	$kontakt_tlf = isset($_POST['kontakt_tlf']) ? db_escape_string(trim($_POST['kontakt_tlf'])) : '';
	$kundeordnr = isset($_POST['kundeordnr']) ? db_escape_string(trim($_POST['kundeordnr'])) : '';
	$lev_navn   = db_escape_string(trim(if_isset($_POST, NULL, 'lev_navn')));
	$lev_addr1  = db_escape_string(trim(if_isset($_POST, NULL, 'lev_addr1')));
	$lev_addr2  = db_escape_string(trim(if_isset($_POST, NULL, 'lev_addr2')));
	$lev_postnr = trim(if_isset($_POST, NULL, 'lev_postnr'));
	$lev_bynavn = trim(if_isset($_POST, NULL, 'lev_bynavn'));
	$lev_email  = db_escape_string(trim(if_isset($_POST, NULL, 'lev_email')));
	$lev_land   = db_escape_string(trim(if_isset($_POST, NULL, 'lev_land')));



	if ($lev_postnr && !$lev_bynavn) $lev_bynavn = bynavn($lev_postnr);
	$lev_bynavn = db_escape_string((string) $lev_bynavn); # 20261118 SST-1031 escaped once here, also the bynavn() result,
	$lev_postnr = db_escape_string((string) $lev_postnr); # as on the account-card path; the queries below use them as they are
	$lev_kontakt = if_isset($_POST, NULL, 'lev_kontakt') ? db_escape_string(trim($_POST['lev_kontakt'])) : '';
	$vis_lev_addr = if_isset($_POST, NULL, 'vis_lev_addr');
	if ($vis_lev_addr != 'on') $vis_lev_addr = ''; // ordrer.vis_lev_addr er varchar(2) ('on'/''): 'off' fra gemt brugerindstilling overflow'er og vaelter hele ordre-opdateringen
	update_settings_value("vis_lev_addr", "ordrer", $vis_lev_addr, "If the adress field should be showen as standard value", $bruger_id);

	$felt_1 = db_escape_string(trim($_POST['felt_1']));
	$felt_2 = db_escape_string(trim($_POST['felt_2']));
	$felt_3 = db_escape_string(trim($_POST['felt_3']));
	$felt_4 = db_escape_string(trim($_POST['felt_4']));
	$felt_5 = db_escape_string(trim(if_isset($_POST['felt_5'])));
	if ($vis_saet) {
		$felt_2 = usdecimal($felt_2, 2);
		$felt_4 = usdecimal($felt_4, 2);
		$felt_5 = db_escape_string(trim(if_isset($_POST['kasse'])));
	}
	$ordredate = usdate(if_isset($_POST['ordredato']));
	$levdato = trim(if_isset($_POST, NULL, 'levdato'));
	#  $genfakt = trim(if_isset($_POST['genfakt']));
	$fakturadato    = trim(if_isset($_POST, NULL, 'fakturadato'));
	if ($b_submit == 'doInvoice' && !$fakturadato) $fakturadato = dkdato(default_invoice_date($id, $ordredate));
	$cvrnr          = db_escape_string(trim(if_isset($_POST, NULL, 'cvrnr')));
	$procenttillag  = usdecimal($procenttillag, 2);
	$institution    = db_escape_string(trim(if_isset($_POST, NULL, 'institution')));
	$moms           = if_isset($_POST, NULL, 'moms') * 1;
	$betalingsbet   = if_isset($_POST, NULL, 'betalingsbet');
	$betalingsdage  = if_isset($_POST, NULL, 'betalingsdage') * 1;
	$valuta         = if_isset($_POST, NULL, 'valuta');
	$ny_valuta      = if_isset($_POST, NULL, 'ny_valuta');
	$projekt        = if_isset($_POST, NULL, 'projekt');
	if (!isset($projekt[0])) $projekt[0] = 0;
	$formularsprog   = if_isset($_POST, 'Dansk', 'sprog');
	
	$lev_adr         = trim(if_isset($_POST, NULL, 'lev_adr'));
	$sum             = if_isset($_POST, NULL, 'sum');

	$linjeantal      = if_isset($_POST, NULL, 'linjeantal');
	$linje_id        = if_isset($_POST, NULL, 'linje_id');
	$linesDrawn      = $_POST['order_lines_drawn'] ?? null; // the ids of the order's lines when the form was drawn
	# SST-967 a save may touch only the admitted order's own lines.
	if ($sag_workflow_case_id && $id && !is_array($linje_id) && $linje_id !== null && $linje_id !== '') {
		# A single posted value is one line id, not "no lines": keep it so the filter can judge it.
		$linje_id = array($linje_id);
	}
	if ($sag_workflow_case_id && $id && is_array($linje_id)) {
		$sst967_line_ids = array();
		$q = db_select("select id from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$sst967_line_ids[(int) $r['id']] = true;
		}
		foreach ($linje_id as $sst967_k => $sst967_v) {
			# Stored as the integer it was checked as: a value like "0+" casts to zero and would otherwise pass
			# the membership check while the raw string reaches the statements.
			$linje_id[$sst967_k] = (int) $sst967_v;
			if ($linje_id[$sst967_k] && !isset($sst967_line_ids[$linje_id[$sst967_k]])) {
				$linje_id[$sst967_k] = 0;
			}
		}
		unset($sst967_line_ids, $q, $r, $sst967_k, $sst967_v);
	}
	$kred_linje_id   = if_isset($_POST, NULL, 'kred_linje_id');
	# SST-967 a credit-note line may only reference a line of the admitted case: its quantity surfaces in an
	# alert, so a posted id of another case would disclose it. A credit always credits an order in its own case.
	if ($sag_workflow_case_id && !is_array($kred_linje_id) && $kred_linje_id !== null && $kred_linje_id !== '') {
		$kred_linje_id = array($kred_linje_id);
	}
	if ($sag_workflow_case_id && is_array($kred_linje_id)) {
		$sst967_kred_ids = array();
		foreach ($kred_linje_id as $sst967_k => $sst967_v) {
			$kred_linje_id[$sst967_k] = (int) $sst967_v;
			if ($kred_linje_id[$sst967_k]) {
				$sst967_kred_ids[$kred_linje_id[$sst967_k]] = true;
			}
		}
		if ($sst967_kred_ids) {
			$sst967_kred_ok = array();
			# SST-967 the line has to sit on an order of the admitted case AND of the case's customer: a line on
			# another customer's order in the same case would otherwise be admitted and its quantity reported.
			$sst967_kred_card = sag_workflow_case_card();
			if (!$sst967_kred_card) {
				sag_workflow_refuse();
			}
			$sst967_kred_where = "ordrer.sag_id = '$sag_workflow_case_id' and ordrer.konto_id = '" . (int) $sst967_kred_card['id'] . "'";
			unset($sst967_kred_card);
			$q = db_select("select ordrelinjer.id from ordrelinjer, ordrer where ordrelinjer.ordre_id = ordrer.id and $sst967_kred_where and ordrelinjer.id in (" . implode(',', array_keys($sst967_kred_ids)) . ")", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$sst967_kred_ok[(int) $r['id']] = true;
			}
			foreach ($kred_linje_id as $sst967_k => $sst967_v) {
				$kred_linje_id[$sst967_k] = (int) $sst967_v;
				if ($kred_linje_id[$sst967_k] && !isset($sst967_kred_ok[$kred_linje_id[$sst967_k]])) {
					$kred_linje_id[$sst967_k] = 0;
				}
			}
			unset($sst967_kred_ok, $q, $r);
		}
		unset($sst967_kred_ids, $sst967_v, $sst967_k);
	}
	$posnr           = if_isset($_POST, NULL, 'posnr');
	$sag_id          = if_isset($_POST, NULL, 'sag_id');
	# SST-967 the posted case cannot override the case the gate proved, so a copy lands in the admitted case.
	if (!empty($sag_workflow_case_id)) {
		$sag_id = (int)$sag_workflow_case_id;
	}
	$sagsnr          = if_isset($_POST, NULL, 'sagsnr');
	$tilbudnr        = if_isset($_POST, NULL, 'tilbudnr');
	$datotid         = if_isset($_POST, NULL, 'datotid');
	$nr              = if_isset($_POST, NULL, 'nr');

	$returside = nav_sanitize_returside(ifset($_POST, 'returside'));
	if ($status < 3) $status = if_isset($_POST, NULL, 'status');
	$godkend = if_isset($_POST, NULL, 'godkend');
	$restordre = if_isset($_POST, NULL, 'restordre');
	($restordre) ? $restordre = "1" : $restordre = "0";
	$omdan_t_fakt = if_isset($_POST, NULL, 'omdan_t_fakt');
	$kreditnota   = if_isset($_POST, NULL, 'kreditnota');
	// Older forms omit ref when no employees are available or the field is disabled.
	$ref          = trim((string) ($_POST['ref'] ?? $_POST['oldRef'] ?? ''));
	$performed_by = isset($_POST['performed_by']) && is_string($_POST['performed_by']) ? $_POST['performed_by'] : null;
	$oldRef       = trim(if_isset($_POST, NULL, 'oldRef'));
	$extAfd       = if_isset($_POST, NULL, 'extAfd');
	$afd          = if_isset($_POST, NULL, 'afd');
	$afd_lager    = if_isset($_POST, NULL, 'afd_lager');
	$fakturanr    = trim(if_isset($_POST, NULL, 'fakturanr'));
	$momssats = usdecimal($_POST['momssats'], 2);
	$procenttillag = usdecimal(if_isset($_POST, 0, 'procenttillag'), 2);
	$mail_subj = db_escape_string(trim(if_isset($_POST, NULL, 'mail_subj')));
	$mail_text = db_escape_string(str_replace("\n", "<br>", if_isset($_POST, NULL, 'mail_text')));
	$enhed         = if_isset($_POST, NULL, 'enhed');
	$vare_id       = if_isset($_POST, NULL, 'vare_id');
	$antal         = if_isset($_POST, NULL, 'antal');
	$serienr       = if_isset($_POST, NULL, 'serienr');
	$samlevare     = if_isset($_POST, NULL, 'samlevare');
	$folgevare     = if_isset($_POST, NULL, 'folgevare');
	$momsfri       = if_isset($_POST, NULL, 'momsfri');
	$tidl_lev      = if_isset($_POST, NULL, 'tidl_lev');
	$kdo           = if_isset($_POST, NULL, 'kdo');
	$rabatart      = if_isset($_POST, NULL, 'rabatart');
	$varemomssats  = if_isset($_POST, NULL, 'varemomssats');
	$omkunde       = if_isset($_POST, NULL, 'omkunde');
	$omvbet        = if_isset($_POST, NULL, 'omvbet');
	$lev_varenr    = if_isset($_POST, NULL, 'lev_varenr');
	$kostpris      = if_isset($_POST, NULL, 'kostpris');
	$saet          = if_isset($_POST, NULL, 'saet');
	$fast_db       = if_isset($_POST, 0, 'fast_db');
	$samlet_pris   = if_isset($_POST, NULL, 'samlet_pris');

	if ($samlet_pris != '-') $samlet_pris = usdecimal($samlet_pris, 2); #20150317
	$bruttosum = if_isset($_POST, NULL, 'bruttosum');
	$ordresum  = if_isset($_POST, NULL, 'ordresum');
	$lager     = if_isset($_POST, NULL, 'lager');

	if ($ref && $oldRef && $ref != $oldRef) {
		$qtxt = "select afd from ansatte where navn = '$ref'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$afd = if_isset($r['afd']);
		if (get_settings_value("ourRefStockSwitch", "ordre", "off") === "on" && $afd) {
			$r_afd = db_fetch_array(db_select("select box1 from grupper where kodenr='$afd' and art='AFD'", __FILE__ . " linje " . __LINE__));
			if ($r_afd && $r_afd['box1']) {
				$afd_lager = $r_afd['box1'];
			} else {
				$r_afd = db_fetch_array(db_select("select kodenr from grupper where box1='$afd' and art='LG'", __FILE__ . " linje " . __LINE__));
				if ($r_afd && $r_afd['kodenr']) $afd_lager = $r_afd['kodenr'];
			}
		}
		$alerttxt = "Ref ændret til $ref";
		if ($afd) $alerttxt.= " & afd til $afd";
		alert ("$alerttxt");
	}

	if ($extAfd && $afd && $extAfd != $afd) {
		$qtxt = "select var_value from settings where var_name = 'maxDepVatRate_" . $afd . "'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			db_modify("update ordrelinjer set vare_id = '0' where vare_id is NULL and ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
			$qtxt = "select box1,box2 from grupper where fiscal_year = '$regnaar' and kodenr = '$afd' and art = 'SM'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$momssats = $r['box2'];
				$qtxt = "update ordrer set momssats='$momssats' where id='$id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				$qtxt = "update ordrelinjer set momssats='$momssats', vat_account = '$r[box1]' where vare_id != '0' and ordre_id = '$id'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
	}
	if (!isset($momsfri[0])) $momsfri[0] = '';
	if (strstr($b_submit, "Kred") && $status < 3) {
		$b_submit = "doInvoice";
	}
	if (strstr($b_submit, 'Modtag')) $b_submit = "Lever";
	if ($art == 'PO' && $status < 3) {
		$art = 'DO';
		db_modify("update ordrer set art='DO' where id='$id'", __FILE__ . " linje " . __LINE__);
	}
	if (($godkend == "on") && ($status == 0) && ($art == 'DO' || $art == 'DK') && $sag_id) { # Kopi af original Tilbud. 20140716
		$r = db_fetch_array(db_select("select tilbudnr from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));

		$x = 0;
		$q = db_select("select art from ordrer where tilbudnr = '$r[tilbudnr]'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$art_tjk[$x] = $r['art'];
			$x++;
		}
		
		if (!$konto_id) { #20150302
			if ($incl_moms) {
				$qtxt = "grupper.box1 from grupper,adresser where";
				$qtxt =  " grupper.kodenr = adresser.gruppe and ";
				$qtxt =  " grupper.art = DG";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$mKode = substr($r['box1'], 1);
				$qtxt = "select box2 from grupper where art = 'SM' and kodenr = '$mKode'";
				$qtxt = "order by box2 desc limit 1";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$momssats = $r['box2'];
			}
			$status = 0;
			$godkend = NULL;
		}

		if (!in_array("OT", $art_tjk)) {


			$r = db_fetch_array(db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));

			$qtxt = "insert into ordrer (konto_id,firmanavn,addr1,addr2,postnr,bynavn,land,kontakt,kontakt_tlf,email,mail_fakt,phone,udskriv_til,kundeordnr,";
			$qtxt .= "lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_land,lev_email,lev_kontakt,ean,institution,betalingsbet,betalingsdage,kontonr,cvrnr,art,";
			$qtxt .= "valuta,valutakurs,sprog,projekt,ordredate,";
			if ($r['levdate']) $qtxt .= "levdate,";
			if ($r['fakturadate']) $qtxt .= "fakturadate,";
			$qtxt .= "notes,ordrenr,sum,momssats,status,ref,fakturanr,";
			if ($r['modtagelse']) $qtxt .= "modtagelse,";
			if ($r['kred_ord_id']) $qtxt .= "kred_ord_id,";
			$qtxt .= "lev_adr,kostpris,moms,hvem,performed_by,tidspkt,betalt,";
			if ($r['nextfakt']) $qtxt .= "nextfakt,";
			$qtxt .= "pbs,afd,mail,mail_cc,mail_bcc,mail_subj,mail_text,";
			$qtxt .= "felt_1,felt_2,felt_3,felt_4,felt_5,vis_lev_addr,restordre,sag_id,tilbudnr,datotid,nr,returside,sagsnr,betalings_id,mail_bilag,";
			$qtxt .= "dokument,procenttillag) values ";
			$qtxt .= "(";
			$qtxt .= "'" . db_escape_string($r['konto_id']) . "','" . db_escape_string($r['firmanavn']) . "','" . db_escape_string($r['addr1']) . "',";
			$qtxt .= "'" . db_escape_string($r['addr2']) . "','" . db_escape_string($r['postnr']) . "','" . db_escape_string($r['bynavn']) . "',";
			$qtxt .= "'" . db_escape_string($r['land']) . "','" . db_escape_string($r['kontakt']) . "','" . db_escape_string($r['kontakt_tlf']) . "',";
			$qtxt .= "'" . db_escape_string($r['email']) . "','" . db_escape_string($r['mail_fakt']) . "',";
			$qtxt .= "'" . db_escape_string($r['phone']) . "','" . db_escape_string($r['udskriv_til']) . "',";
			$qtxt .= "'" . db_escape_string($r['kundeordnr']) . "','" . db_escape_string($r['lev_navn']) . "','" . db_escape_string($r['lev_addr1']) . "',";
			$qtxt .= "'" . db_escape_string($r['lev_addr2']) . "','" . db_escape_string($r['lev_postnr']) . "','" . db_escape_string($r['lev_bynavn']) . "',";
			$qtxt .= "'" . db_escape_string($r['lev_land']) . "','" . db_escape_string($r['lev_email']) . "',";
			$qtxt .= "'" . db_escape_string($r['lev_kontakt']) . "',";
			$qtxt .= "'" . db_escape_string($r['ean']) . "','" . db_escape_string($r['institution']) . "',";
			$qtxt .= "'" . db_escape_string($r['betalingsbet']) . "','" . db_escape_string($r['betalingsdage']) . "','" . db_escape_string($r['kontonr']) . "',";
			$qtxt .= "'" . db_escape_string($r['cvrnr']) . "','OT','" . db_escape_string($r['valuta']) . "',";
			($r['valutakurs']) ? $qtxt .= "'" . db_escape_string($r['valutakurs']) . "'," : $qtxt .= "'100',";
			$qtxt .= "'" . db_escape_string($r['sprog']) . "','" . db_escape_string($r['projekt']) . "','" . db_escape_string($r['ordredate']) . "',";
			if ($r['levdate']) $qtxt .= "'" . db_escape_string($r['levdate']) . "',";
			if ($r['fakturadate']) $qtxt .= "'" . db_escape_string($r['fakturadate']) . "',";
			$qtxt .= "'" . db_escape_string($r['notes']) . "','" . db_escape_string($r['ordrenr']) . "',";
			$qtxt .= "'" . db_escape_string($r['sum']) . "','" . db_escape_string($r['momssats']) . "','0','" . db_escape_string($r['ref']) . "',";
			$qtxt .= "'" . db_escape_string($r['fakturanr']) . "',";
			if ($r['modtagelse'])  $qtxt .= "'" . db_escape_string($r['modtagelse']) . "',";
			if ($r['kred_ord_id']) $qtxt .= "'" . db_escape_string($r['kred_ord_id']) . "',";
			$qtxt .= "'" . db_escape_string($r['lev_adr']) . "',";
			$qtxt .= "'" . db_escape_string($r['kostpris']) . "','" . db_escape_string($r['moms']) . "','" . db_escape_string($r['hvem']) . "','" . db_escape_string((string) ifset($r, 'performed_by')) . "',";
			$qtxt .= "'" . db_escape_string($r['tidspkt']) . "','" . db_escape_string($r['betalt']) . "',";
			if ($r['nextfakt']) $qtxt .= "'" . db_escape_string($r['nextfakt']) . "',";
			$qtxt .= "'" . db_escape_string($r['pbs']) . "','" . db_escape_string($r['afd'] * 1) . "',";
			$qtxt .= "'" . db_escape_string($r['mail']) . "','" . db_escape_string($r['mail_cc']) . "','" . db_escape_string($r['mail_bcc']) . "',";
			$qtxt .= "'" . db_escape_string($r['mail_subj']) . "','" . db_escape_string($r['mail_text']) . "','" . db_escape_string($r['felt_1']) . "',";
			$qtxt .= "'" . db_escape_string($r['felt_2']) . "','" . db_escape_string($r['felt_3']) . "','" . db_escape_string($r['felt_4']) . "',";
			$qtxt .= "'" . db_escape_string($r['felt_5']) . "','" . db_escape_string($r['vis_lev_addr']) . "','" . db_escape_string($r['restordre']) . "',";
			$qtxt .= "'" . db_escape_string($r['sag_id']) . "','" . db_escape_string($r['tilbudnr']) . "','" . db_escape_string($r['datotid']) . "',";
			$qtxt .= "'" . db_escape_string($r['nr']) . "','" . db_escape_string($r['returside']) . "','" . db_escape_string($r['sagsnr']) . "',";
			$qtxt .= "'" . db_escape_string($r['betalings_id']) . "','" . db_escape_string($r['mail_bilag']) . "','" . db_escape_string($r['dokument']) . "',";
			$qtxt .= "'" . db_escape_string($r['procenttillag']) . "')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);

			$r = db_fetch_array(db_select("select max(id) as id from ordrer where sag_id = '$sag_id'", __FILE__ . " linje " . __LINE__));
			$ordre_id = $r['id'];

			$x = 0;
			$q = db_select("select * from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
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
			}
			$ordrelinjeantal = $x;

			for ($x = 1; $x <= $ordrelinjeantal; $x++) {
				if ($ordrelinje_id[$x]) {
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
					db_modify("insert into ordrelinjer (varenr,beskrivelse,enhed,posnr,$pris_tbl[$x] $rabat_tbl[$x] lev_varenr,ordre_id,serienr,$vare_id_tbl[$x] $antal_tbl[$x] $leveres_tbl[$x] $leveret_tbl[$x] $bogf_konto_tbl[$x] oprettet_af,bogfort_af,hvem,tidspkt,$kred_linje_id_tbl[$x] momsfri,$momssats_tbl[$x] $kostpris_tbl[$x] samlevare,projekt,$m_rabat_tbl[$x] $rabatgruppe_tbl[$x] $folgevare_tbl[$x] kdo,rabatart,variant_id,procent) values ('$varenr_OT[$x]','$beskrivelse_OT[$x]','$enhed_OT[$x]','$posnr_OT[$x]',$pris_value[$x] $rabat_value[$x] '$lev_varenr_OT[$x]','$ordre_id','$serienr_OT[$x]',$vare_id_value[$x] $antal_value[$x] $leveres_value[$x] $leveret_value[$x] $bogf_konto_value[$x] '$oprettet_af_OT[$x]','$bogfort_af_OT[$x]','$hvem_OT[$x]','$tidspkt_OT[$x]',$kred_linje_id_value[$x] '$momsfri_OT[$x]',$momssats_value[$x] $kostpris_value[$x] '$samlevare_OT[$x]','$projekt_OT[$x]',$m_rabat_value[$x] $rabatgruppe_value[$x] $folgevare_value[$x] '$kdo_OT[$x]','$rabatart_OT[$x]','$variant_id_OT[$x]','$procent_OT[$x]')", __FILE__ . " linje " . __LINE__);
				}
			}
		}
	}

	for ($x = 0; $x <= $linjeantal; $x++) {
		if (!isset($antal[$x]))        $antal[$x]   = 0;
		if (!isset($tidl_lev[$x]))     $tidl_lev[$x] = 0;
		if (!isset($omvbet[$x]))       $omvbet[$x] = NULL;
		if (!isset($varemomssats[$x])) $varemomssats[$x] = 0;

		$antaldiff[$x]    = 0;
		$varemomssats[$x] = (float)$varemomssats[$x];

		$y = "posn" . $x;
		/* removed 20211021
		#$posnr_ny[$x]=trim(if_isset($_POST[$y])); 
		$rb = trim(if_isset($_POST[$y]));
		$posnr_ny[$x] = (int)$rb; #20210719
		*/
		$posnr_ny[$x] = trim(if_isset($_POST[$y], 0));
		if ($posnr_ny[$x] != "-" && $posnr_ny[$x] != "->" && $posnr_ny[$x] != "<-" && !strpos($posnr_ny[$x], '+')) {
			if ($posnr_ny[$x] == '0') $posnr_ny[$x] = "0,01";
			$posnr_ny[$x] = afrund((100 * str_replace(",", ".", $posnr_ny[$x])), 0);
			#      if ($x==0 && $posnr_ny[$x]) $posnr_ny[$x]*=100;  
		}
		$y = "vare" . $x;
		$varenrInput = trim((string)ifset($_POST, $y, ''));
		$varenr[$x] = db_escape_string($varenrInput);
		if (!$x) $varenr0Raw = $varenrInput; // SST-1063 opret_ordrelinje() escapes the item number itself
		#    if (!$x && !$varenr[$x])$y="vare_".$x;
		#    $varenr[$x]=db_escape_string(trim(if_isset($_POST[$y])));
		$y = "dkan" . $x;
		
		if (isset($_POST[$y])) {
			$dkantal[$x] = trim($_POST[$y]);
			// If user typed dot as decimal separator (e.g. "4.5"), convert to comma for Danish format
			// Only convert if: no comma present AND dot is not a thousands separator (e.g. "1.000")
			if (strpos($dkantal[$x], ',') === false && substr_count($dkantal[$x], '.') === 1) {
				$dot_pos = strpos($dkantal[$x], '.');
				$after_dot = strlen($dkantal[$x]) - $dot_pos - 1;
				// A thousands separator has exactly 3 digits after the dot; a decimal separator does not
				if ($after_dot !== 3) {
					$dkantal[$x] = str_replace('.', ',', $dkantal[$x]);
				}
			}
		} else {
			// Input is disabled/missing, preserve existing quantity
			$val = $antal[$x];
			if ($art == 'DK') $val = $val * -1;
			$dkantal[$x] = dkdecimal($val, 2); 
		}

		if ($x == 0 && $dkantal[$x] == '') $antal[$x] = 1; #20160913
		if ($dkantal[$x] || $dkantal[$x] == '0') {
			if (strstr($dkantal[$x], ":")) $dkantal[$x] = tid2decimal($dkantal[$x], "t");
			$tmp = usdecimal($dkantal[$x], 2);
			$antaldiff[$x] = $tmp - $antal[$x];
			$antal[$x] = usdecimal($dkantal[$x], 2);
			if ($art == 'DK') $antal[$x] = $antal[$x] * -1;
			elseif (($tidl_lev[$x] < 0) && ($tidl_lev[$x] < $antal[$x])) $antal[$x] = $tidl_lev[$x];
		} elseif (!$varenr[$x]) $vare_id[$x] = 0;
		$y = "lagr" . $x;
		if (isset($_POST[$y]) && strlen($_POST[$y])) $lager[$x] = $_POST[$y];
		elseif (!isset($lager[$x])) $lager[$x] = NULL;
		if (!$lager[$x] && $afd_lager) $lager[$x] = $afd_lager;
		if (!is_numeric($lager[$x])) {
			for ($l = 0; $l < count($lagernr); $l++) {
				if (strtolower($lager[$x]) == strtolower($lagernavn[$l])) $lager[$x] = $lagernr[$l];
			}
		}
		$lager[$x] = (int)$lager[$x];
		// When ourRefStockSwitch is ON: if the current warehouse has no stock, find one that does
		if (get_settings_value("ourRefStockSwitch", "ordre", "off") === "on" && $vare_id[$x] && $lager[$x]) {
			$r_stock = db_fetch_array(db_select("SELECT sum(beholdning) as qty FROM lagerstatus WHERE vare_id = '$vare_id[$x]' AND lager = '$lager[$x]'", __FILE__ . " linje " . __LINE__));
			if (!$r_stock || $r_stock['qty'] <= 0) {
				$r_alt = db_fetch_array(db_select("SELECT lager FROM lagerstatus WHERE vare_id = '$vare_id[$x]' AND beholdning > 0 ORDER BY beholdning DESC LIMIT 1", __FILE__ . " linje " . __LINE__));
				if ($r_alt && $r_alt['lager']) $lager[$x] = $r_alt['lager'];
			}
		}
		if (!$varenr[$x] || trim($varenr[$x]) === '') {
			$lager[$x] = 0;
		}
		$y = "leve" . $x;
		if ($hurtigfakt == 'on') $leveres[$x] = $antal[$x];
		else {
			$leveres[$x] = trim(if_isset($_POST[$y]));
			if ($leveres[$x]) {
				// If user typed dot as decimal separator (e.g. "4.02"), convert to comma for Danish format
				if (strpos($leveres[$x], ',') === false && substr_count($leveres[$x], '.') === 1) {
					$dot_pos = strpos($leveres[$x], '.');
					$after_dot = strlen($leveres[$x]) - $dot_pos - 1;
					if ($after_dot !== 3) {
						$leveres[$x] = str_replace('.', ',', $leveres[$x]);
					}
				}
				$leveres[$x] = usdecimal($leveres[$x], 2);
				if ($art == 'DK') {
					$leveres[$x] = $leveres[$x] * -1;
				}
			}
		}
		$y = "beskrivelse" . $x;
		$beskrivelse[$x] = db_escape_string(trim(if_isset($_POST[$y])));
		$beskrivelse[$x] = str_replace(chr(9), ' ', $beskrivelse[$x]);
		$y = "pris" . $x;
		if ($x != 0 || (isset($_POST[$y]) && strlen($_POST[$y]))) {
			if (strpos($_POST[$y], "(") && strpos($_POST[$y], ")")) {
				list($pris[$x], $kp) = explode("(", $_POST[$y]);
				$pris[$x] = usdecimal($pris[$x], 3);
				$kp = str_replace(")", "", $kp);
				if ($kp == "!") {
					if ($vare_id[$x]) { #20170906
						$r = db_fetch_array(db_select("select kostpris from varer where id='$vare_id[$x]'", __FILE__ . " linje " . __LINE__));
						$kostpris[$x] = $r['kostpris']; # *100/$valutakurs;
					}
				} else $kostpris[$x] = usdecimal($kp, 2);
				#        if ($kostpris[$x] && $linje_id[$x]) {
				#          db_modify("update ordrelinjer set kostpris='$kostpris[$x]' where id = '$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
				#        }
			} else $pris[$x] = usdecimal($_POST[$y], 3);
			if ($incl_moms && !$momsfri[$x] && !$omvbet[$x]) {
				$pris[$x] = afrund(($pris[$x] / (100 + $varemomssats[$x]) * 100), 3);
			}
		}
		$y = "raba" . $x;
		$rabat[$x] = usdecimal(if_isset($_POST[$y]), 5);
		if (($x > 0) && (!$rabat[$x])) $rabat[$x] = 0;
		if ($x > 0) { file_put_contents('../temp/debug_rabat.txt', date('H:i:s')." Loop1: x=$x rabat_post=".(isset($_POST[$y])?$_POST[$y]:'n/a')." rabat_val=".$rabat[$x]."\n", FILE_APPEND); }
		$y = "proc" . $x;
		$procent[$x] = usdecimal(if_isset($_POST[$y]), 2);
		if (($x > 0) && (!$procent[$x])) $procent[$x] = 100;
		$y = "ialt" . $x;
		$ialt[$x] = ifset($_POST, $y);
		if (($godkend == "on") && ($status == 0)) {
			# if ($vis_saet) $fakturadato = date("d-m-Y");
			$leveres[$x] = $antal[$x];
			if (isset($linje_id[$x]) && $varenr[$x]) batch($linje_id[$x]);
		}
		if (!$sletslut && $posnr_ny[$x] == '->') $sletstart = $x;
		if ($sletstart && $posnr_ny[$x] == '<-') $sletslut = $x;
	}
	if (($sletstart) && ($sletslut) && ($sletstart < $sletslut)) {
		for ($x = $sletstart; $x <= $sletslut; $x++) $posnr_ny[$x] = "-";
	}
}
if (($status < 3 || strstr($b_submit, "Kopi") || strstr($b_submit, "Kred")) && $b_submit) {
	$rabatsats = 0;
	if (isset($kontonr) && $kontonr) {
		$qtxt = "select gruppe from adresser,grupper where kontonr='$kontonr' ";
		$qtxt .= "and adresser.art='D'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (isset($r['gruppe'])) {
			$grp = (int)$r['gruppe'];
			$qtxt = "select box6 from grupper where art='DG' and kodenr='$grp'";
			($kontonr && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $rabatsats = $r['box6'] : $rabatsats == 0;
		}
		#	} else {
		#		print "<BODY onLoad=\"javascript:alert('Kontonr must not be empty')\">\n";
		#		// Reload the current page.
		#		header("Refresh:0");
		#		exit;
	}
	if (strstr($b_submit, 'Slet')) {
		slet_ordre($id);
		if ($sag_id) { #20140507-2
			header("location:../sager/sager.php?funktion=vis_sag&sag_id=$sag_id");
		} else {
			if (!$returside) $returside = nav_sanitize_returside(ifset($_GET, 'returside'));
			print "<meta http-equiv=\"refresh\" content=\"0;URL=$returside\">\n";
			exit;
		}
	}
	if ($b_submit == 'doInvoice' && $vis_saet) {  #20190521
		if ($felt_1 == 'Konto' && ($betalingsbet == 'Kreditkort' || $betalingsbet == 'Kontant')) $b_submit = 'Gem';
		$qtxt = "select moms from ordrer where id='$id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (afrund($sum + $r['moms'] - ($felt_2 + $felt_4), 2)) {
			$b_submit = 'Gem';
			$a = $sum + $r['moms'];
			$b = $felt_2 + $felt_4;
			if ($art == 'DK' && $felt_2 > 0 && $sum < 0) alert ("Betalt beløb er positivt, det skal være negativt på en kreditota");
			else alert ("Betalt beløb ($b stemmer ikke med sum $a)");
		}
	}
	if ($id && $ny_valuta && $ny_valuta != $valuta && $status < 3) {
		if ($ny_valuta != $baseCurrency) {
			if ($r = db_fetch_array(db_select("select valuta.kurs from valuta,grupper where grupper.art='VK' and grupper.box1='$ny_valuta' and valuta.gruppe=" . nr_cast("grupper.kodenr") . " and valuta.valdate <= '$ordredate' order by valuta.valdate desc", __FILE__ . " linje " . __LINE__))) {
				$valutakurs = $r['kurs'] * 1;
				if ($status < 3) db_modify("update ordrer set valuta='$ny_valuta',valutakurs='$valutakurs' where id='$id'", __FILE__ . " linje " . __LINE__);
			} else {
				$tmp = dkdato($ordredate);
				$alert = findtekst('1694|Der er ikke nogen valutakurs for', $sprog_id);
				print "<BODY onLoad=\"javascript:alert('$alert $valuta den $ordredate')\">\n";
			}
		} else {
			$valutakurs = 100;
			db_modify("update ordrer set valuta='$ny_valuta',valutakurs='$valutakurs' where id='$id'", __FILE__ . " linje " . __LINE__);
		}
		$valuta = $ny_valuta;
	}
	transaktion("begin");
	// First in the transaction: a colleague's save of this order ends before this one reads its lines.
	// Not for Kopi and Kred: they write a new order, and Kred locks the whole ordrer table for its number.
	if ($id && !strstr($b_submit, "Kopi") && !strstr($b_submit, "Kred")) order_lines_lock($id);
	if ($levdato) $levdate = usdate($levdato);
	if ($fakturadato) $fakturadate = usdate($fakturadato);
	#  if (($konto_id)&&(!$ref)&&($status<3)) {
	#    print "<BODY onLoad=\"javascript:alert('Vor ref. SKAL udfyldes')\">\n";
	#  }
	$bogfor = 1;
	if ($godkend == "on" || $omdan_t_fakt == "on" || ($status == 0 && $hurtigfakt == "on")) $status++;
	if ($status == 1) {
		if ($levdato) $levdate = usdate($levdato);
		if (!$levdate) {
			if ($hurtigfakt != 'on') {
				$alert = findtekst('1829|Leveringsdato sat til dags dato.', $sprog_id);
				print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
				$levdate = date("Y-m-d");
			} else $levdate = $ordredate;;
		} elseif (delivery_date_before_order_date(order_becomes_credit_note($id, $art) ? 'DK' : $art, $levdate, $ordredate)) {
			$alert1 = findtekst('1679|Leveringsdato er før ordredato', $sprog_id);
			print "<BODY onLoad=\"javascript:alert('$alert1')\">\n";
			$status = 0;
		}
	}
	if (strstr($b_submit, "Kred")) {
		$art = 'DK';
		$sourceStatus = $status; 
		$query = db_select("select id from ordrer where kred_ord_id = $id", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$row[id]\">\n";
			exit;
		} elseif ($kred_ord_id) {
			$id = '';
			$status = 0;
		} else {
			$kred_ord_id = $id;
			$id = '';
			$status = 0;
		}
		# SST-1018 the credit note is inserted further down in this block, so its payments change sign here.
		if ($vis_saet) {
			$felt_2 = credit_note_payment_amount($felt_2);
			$felt_4 = credit_note_payment_amount($felt_4);
			$creditNotePaymentsTurned = true;
		}
	} elseif (strstr($b_submit, "Kopi")) {
		$gl_id = $id;
		$id = '';
		$sourceStatus = $status;
		$status = 0;
	} elseif (!$art) $art = 'DO';
	if (strlen($ordredate) < 6) $ordredate = date("Y-m-d");
	// For copies, keep header values from the order; only fall back to account card if missing.
	// SST-967 the exception admits this page for one case, so a copy or a credit note taken through it reads the
	// case's customer: a posted kontonr cannot move it to another customer, and it cannot lend it that customer's
	// name, address, phone or delivery details. Both sources fill the same fields below, so they cannot drift.
	// An ordinary save keeps the header the user typed; when it posts no name at all, the card that belongs on the
	// order is the case's customer, never the kontonr the request named.
	$sst967_inherit_header = $sag_workflow_case_id && (strstr($b_submit, 'Kopi') || strstr($b_submit, 'Kred'));
	$order_customer = false;
	if ($sag_workflow_case_id) {
		$wf_case = db_fetch_array(db_select("select konto_id from sager where id = '$sag_workflow_case_id'", __FILE__ . " linje " . __LINE__));
		if ($wf_case) {
			$konto_id = (int) $wf_case['konto_id'];
			$wf_case_card = db_fetch_array(db_select("select * from adresser where id = '$konto_id' and art='D'", __FILE__ . " linje " . __LINE__));
		} else {
			$wf_case_card = false;
		}
		unset($wf_case);
		if ($sst967_inherit_header) {
			# Without the card the copy would keep whatever the request posted, so such a request is refused.
			if (!$wf_case_card) {
				sag_workflow_refuse();
			}
			$order_customer = $wf_case_card;
		} elseif (!$firmanavn) {
			$order_customer = $wf_case_card;
		}
		# The identity of the order is atomic: the number it is filed on and the address its mail goes to come
		# from the case's customer on every request the exception admits, not only on a copy. A plain save may
		# still change the header text; it may not point the order at another customer or another mailbox.
		if ($wf_case_card) {
			$kontonr = db_escape_string($wf_case_card['kontonr']);
			$email = db_escape_string($wf_case_card['email']);
			$mail_fakt = $wf_case_card['mailfakt'];
		}
		unset($wf_case_card);
	} elseif ($kontonr && !$firmanavn) {
		$order_customer = db_fetch_array(db_select("select * from adresser where kontonr = '$kontonr' and art='D'", __FILE__ . " linje " . __LINE__));
	}
	if ($row = $order_customer) {
		if ($row['lukket'] == 'on') {
			$alert1 = findtekst('1830|er lukket', $sprog_id);
			$alert2 = findtekst('440|Konto', $sprog_id);
			alert("$alert2 $row[kontonr] $alert1");
			print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">\n";
			exit;
		}
		$konto_id = $row['id'];
		# SST-967 the copy stores this number, so it comes from the customer record as well, not from the request.
		$kontonr = db_escape_string($row['kontonr']);
		$firmanavn = db_escape_string($row['firmanavn']);
		$addr1 = db_escape_string($row['addr1']);
		$addr2 = db_escape_string($row['addr2']);
		$postnr = db_escape_string($row['postnr']);
		$bynavn = db_escape_string($row['bynavn']);
		$land = db_escape_string($row['land']);
		$kontakt = db_escape_string($row['kontakt']);
		$betalingsdage = $row['betalingsdage'];
		$betalingsbet = $row['betalingsbet'];
		$cvrnr = db_escape_string((string) $row['cvrnr']); # 20261118 SST-1031 escaped like the form values
		$notes = db_escape_string($row['notes']);
		if (empty($phone)) $phone = $row['tlf']; //added by CA for DFM consignment 20210219 dfm_
		if (empty($phone)) {
			$r_div2 = db_fetch_array(db_select("select box5 from grupper WHERE art = 'DIV' and kodenr='2'", __FILE__ . " linje " . __LINE__));
			if ($r_div2['box5'] === "on") {
				$phone = (string) $row['kontonr']; # 20261202 SST-1031 raw like tlf above ($kontonr is already escaped); escaped once where phone is written
				if ((int) $id > 0) { # 20261202 SST-1031 a copy has no order id yet (Kopier clears it); its insert below stores the phone
					db_modify("update ordrer set phone = '" . db_escape_string($phone) . "' where id = '" . (int) $id . "'", __FILE__ . " linje " . __LINE__); #20210506
				}
			}
		}
		$email = db_escape_string((string) $row['email']);
		$ean = db_escape_string((string) $row['ean']);
		$institution = db_escape_string((string) $row['institution']);
		$mail_fakt = $row['mailfakt'];
		$gruppe = $row['gruppe'];

		$lev_firmanavn = db_escape_string($row['lev_firmanavn']); #20190618 ->
		$lev_addr1 = db_escape_string($row['lev_addr1']);
		$lev_addr2 = db_escape_string($row['lev_addr2']);
		$lev_postnr = trim($row['lev_postnr']);
		$lev_bynavn = trim($row['lev_bynavn']);
		if ($lev_postnr && !$lev_bynavn) $lev_bynavn = bynavn($lev_postnr);
		$lev_bynavn = db_escape_string($lev_bynavn);
		$lev_postnr = db_escape_string($lev_postnr);
		$lev_land = db_escape_string($row['lev_land']);
		$lev_kontakt = db_escape_string($row['lev_kontakt']);
		$lev_email = db_escape_string($row['lev_email']);

		$vis_lev_addr = NULL; # <- 20190618

		(findtekst('244|Ordrefelt 1', $sprog_id) == findtekst('255|Ekstrafelt 1', $sprog_id)) ? $felt_1 = db_escape_string($row['felt_1']) : $felt_1 = '';
		(findtekst('246|Ordrefelt 3', $sprog_id) == findtekst('257|Ekstrafelt 3', $sprog_id)) ? $felt_3 = db_escape_string($row['felt_3']) : $felt_3 = '';
		(findtekst('248|Ordrefelt 5', $sprog_id) == findtekst('259|Ekstrafelt 5', $sprog_id)) ? $felt_5 = db_escape_string($row['felt_5']) : $felt_5 = '';
		if (!($creditNotePaymentsTurned ?? false)) { # SST-1018 a credit note keeps the credited order's payments, turned in the Kred branch above
			(findtekst('245|Ordrefelt 2', $sprog_id) == findtekst('256|Ekstrafelt 2', $sprog_id)) ? $felt_2 = db_escape_string($row['felt_2']) : $felt_2 = '';
			(findtekst('247|Ordrefelt 4', $sprog_id) == findtekst('258|Ekstrafelt 4', $sprog_id)) ? $felt_4 = db_escape_string($row['felt_4']) : $felt_4 = '';
		}

		if ($gruppe) {
			$qtxt = "select box1,box3,box4,box6 from grupper ";
			$qtxt .= "where art='DG' and kodenr='$gruppe' and fiscal_year = '$regnaar'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$tmp = (int)substr($r['box1'], 1, 1);
			$std_rabat = (float)$r['box6'];
			if (!$gl_id) { # valuta & sprog skal beholdes v. ordrekopiering.
				$formularsprog = $r['box4'];

				$valuta = $r['box3'];
			}
			$qtxt = "select box2 from grupper where art='SM' and kodenr='$tmp' and fiscal_year = '$regnaar'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) { #20130227
				$momssats = $r['box2'];
			} elseif ($tmp) { #20140403 tilføjet if ($tmp)
				$alert = findtekst('1831|Debitorgrupper forkert opsat', $sprog_id); #20210809
				print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
				print "<meta http-equiv=\"refresh\" content=\"0;URL=ordreliste.php?id=$id\">\n";
				exit;
			} else  $momssats = 0; #20140403
		} else {
			$alert1 = findtekst('1822|Debitoren er ikke tilknyttet en debitorgruppe', $sprog_id);
			print "<BODY onLoad=\"javascript:alert('$alert1')\">\n";
			print "<meta http-equiv=\"refresh\" content=\"0;URL=debitorkort.php?id=$konto_id&returside=../debitor/ordre.php&ordre_id=$id&fokus=$fokus?id=$id\">\n";
			exit;
		}
	}
	unset($order_customer);
	if (!$id && !$gl_id && $konto_id && $firmanavn) {  # Opretter ny ordre fra konto id
		$phone = str_replace('', '', $phone);
		if (strlen($phone) > 15) {
			alert("" . findtekst('1825|telefonummer må maks være på 15 cifre', $sprog_id) . "");
			$phone = substr($phone, 0, 15);
		}

		$ordrenr = get_next_order_number('DO');
		$r = db_fetch_array(db_select("select box1 from grupper where art = 'POS' and kodenr = '3' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$brugervalg = $r['box1']; # 20170419
		if ($brugervalg) $ref = '';
		$afd = (int)$afd;
		// 20261119 A credit note keeps the credited order's reverse charge (ordrer.omvbet), as Del ordre and Kopier do.
		// Without it the credit note drew no O/B box, its save cleared the lines' omvbet, and it credited VAT the invoice never charged.
		$nyOmvbet = '';
		if (strstr($b_submit, 'Kred') && $kred_ord_id) {
			$kredRow = db_fetch_array(db_select("select omvbet from ordrer where id = '" . (int)$kred_ord_id . "'", __FILE__ . " linje " . __LINE__));
			if ($kredRow && $kredRow['omvbet']) $nyOmvbet = 'on';
		}
		$qtxt = "INSERT INTO ordrer (";
		$qtxt .= "ordrenr, konto_id, kontonr, kundeordnr, firmanavn, addr1, addr2, postnr, ";
		$qtxt .= "bynavn, land, kontakt, lev_navn, lev_addr1, lev_addr2, lev_postnr, ";
		$qtxt .= "lev_bynavn, lev_kontakt, lev_land, lev_email, betalingsdage, betalingsbet, ";
		$qtxt .= "cvrnr, ean, institution, email, mail_fakt, phone, notes, art, ordredate,";
		$qtxt .= " momssats, status, ref,performed_by, lev_adr, valuta, projekt, sprog, pbs, afd, restordre, ";
		$qtxt .= "felt_1, felt_2, felt_3, felt_4, felt_5, vis_lev_addr, omvbet";
		$qtxt .= ") VALUES (";
		$qtxt .= "'$ordrenr', '$konto_id', '$kontonr', '$kundeordnr', '$firmanavn', '$addr1', '$addr2', '$postnr', ";
		$qtxt .= "'$bynavn', '$land', '$kontakt', '$lev_firmanavn', '$lev_addr1', '$lev_addr2', '$lev_postnr', ";
		$qtxt .= "'$lev_bynavn', '$lev_kontakt', '$lev_land', '$lev_email', '" . (int) $betalingsdage . "', '" . db_escape_string((string) $betalingsbet) . "', ";
		$qtxt .= "'$cvrnr', '$ean', '$institution', '$email', '" . db_escape_string((string) $mail_fakt) . "', '" . db_escape_string((string) $phone) . "', '$notes', '" . db_escape_string((string) $art) . "', '$ordredate', ";
		$qtxt .= "'" . (float) $momssats . "', " . (int) $status . ", '" . db_escape_string((string) $ref) . "','" . db_escape_string((string) $performed_by) . "', '" . db_escape_string((string) $lev_adr) . "', '" . db_escape_string((string) $valuta) . "', '" . db_escape_string((string) $masterprojekt) . "', '" . db_escape_string((string) $formularsprog) . "', '" . db_escape_string((string) $pbs) . "', '$afd', ";
		$qtxt .= "'0', '$felt_1', '$felt_2', '$felt_3', '$felt_4', '$felt_5', '$vis_lev_addr', '$nyOmvbet')";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);

		# Porto vare system
		## Create a new order line on creation from the specified sku
		$sku = get_settings_value("porto_varnr", "ordre", null);
		if ($sku != null) {
			$query = db_select("select id from ordrer where ordrenr='$ordrenr' and art='DO' limit 1", __FILE__ . " linje " . __LINE__);
			$ordre = db_fetch_array($query);
			$query = db_select("select * from varer where varenr='$sku' or varenr_alias='$sku' or stregkode='$sku' limit 1", __FILE__ . " linje " . __LINE__);
			$vare = db_fetch_array($query);
			opret_ordrelinje($ordre["id"], $vare["id"], $vare["varenr"], 1, $vare["beskrivelse"], $vare["salgspris"], 0, 0, "DO", "", "", "", "", "", "", "", "", "", "", "", "");
		}

		$query = db_select("select id from ordrer where kontonr='$kontonr' and ordredate='$ordredate' order by id desc", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			$id = $row['id'];
			if ($gl_id) {
				$r = (db_fetch_array(db_select("select levdate,ordredate,fakturadate,nextfakt from ordrer where id='$gl_id'", __FILE__ . " linje " . __LINE__)));
				if ($r['nextfakt']) {
					$nextfakt = find_nextfakt($r['fakturadate'], $r['nextfakt']);
					db_modify("update ordrer set levdate='$r[nextfakt]',fakturadate='$r[nextfakt]',nextfakt='$nextfakt',ordredate='$r[ordredate]' where id = $id", __FILE__ . " linje " . __LINE__);
				}
			}
		}
	} elseif ($id && ($kontonr) && ($status < 3)) {
		// Lines this form did not show (added by a colleague, or moved in), before this save writes any line.
		$linesAddedSinceForm = order_lines_added_since($id, $linesDrawn, $linje_id);
		$sum = 0;
		for ($x = 1; $x <= $linjeantal; $x++) {
			#      $antal[$x]*=1;
			$vare_id[$x] = (int)$vare_id[$x];
			if ($lagerantal > 1) {
				$qtxt = "select sum(beholdning) as qty from lagerstatus where vare_id = '$vare_id[$x]' and lager = '$lager[$x]'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$stockQty = $r['qty'];
			}
			$qtxt = "select gruppe,beholdning from varer where id = $vare_id[$x]";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$beholdning[$x] = $r['beholdning'];
				$vare_grp[$x]   = $r['gruppe'];
			} else $beholdning[$x] = $vare_grp[$x] = 0;
			if ($lagerantal > 1) $beholdning[$x] = $stockQty;
			if (!$varenr[$x]) {
				$antal[$x] = 0;
				$pris[$x] = 0;
				$rabat[$x] = 0;
			}
			elseif ($vare_id[$x] || isset($_GET['varenr'])) { #20241229
				if ($art == 'DK') { # DK = Kreditnota
					$kred_linje_id[$x] *= 1;
					if (!$folgevare[$x] || $folgevare[$x] > 0) {
						$qtxt = "select antal from ordrelinjer where id = '$kred_linje_id[$x]' and (vare_id='$vare_id[$x]' or vare_id='0')"; #Vare_id er med for ikke at taelle delvarer med v. samlevarer.
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

						if ($kred_linje_id[$x] > 0 && $r) {
							$forkert_fortegn = ($antal[$x] * $r['antal'] > 0);
							$krediteret_for_meget = (($antal[$x] + $r['antal']) * $r['antal'] < 0);
							if ($forkert_fortegn || $krediteret_for_meget) {
								$antal[$x] = $r['antal'] * -1;
								$alert = findtekst('1832|Der kan højst krediteres', $sprog_id);
								$alert1 = findtekst('1833|Antal reguleret', $sprog_id);
								$alert2 = findtekst('917|Varenr.', $sprog_id);
								print "<BODY onLoad=\"javascript:alert('$alert " . dkdecimal($r['antal'], 2) . ". $alert1 ($alert2: $varenr[$x])')\">\n";
							}
						}
					}
					if ($antaldiff[$x]) db_modify("update ordrelinjer set antal=$antal[$x] where id=$linje_id[$x]", __FILE__ . " linje " . __LINE__);
				} elseif (($antal[$x] < 0) && ($kred_linje_id[$x] > 0)) {
					$query = db_select("select antal from ordrelinjer where id = $kred_linje_id[$x] and vare_id=$vare_id[$x]", __FILE__ . " linje " . __LINE__);
					$row = db_fetch_array($query);
					if ($antal[$x] + $row['antal'] < 0) {
						$antal[$x] = $row['antal'] * -1;
						$alert = findtekst('1834|Der kan højst tages', $sprog_id);
						print "<BODY onLoad=\"javascript:alert('$alert $row[antal] retur. $alert1 ($alert2: $varenr[$x])')\">\n";
					}
				} elseif ($antaldiff[$x] && (!$samlevare[$x] || abs($antal[$x]))) {
					$svar = opret_ordrelinje($id, "$vare_id[$x]", "$varenr[$x]", "$antaldiff[$x]", "$beskrivelse[$x]", "$pris[$x]", "$rabat[$x]", "$procent[$x]", "$art", "$momsfri[$x]", "$posnr_ny[$x]", "$linje_id[$x]", "$incl_moms", "", "$rabatart[$x]", "0", '', '', '', $lager[$x], __LINE__);
					if (!is_numeric($svar)) print "<BODY onLoad=\"javascript:alert('$svar')\">";
				}
				if (
					!$negativt_lager && $leveres[$x] > $beholdning[$x] && (!$hurtigfakt || $b_submit == "doInvoice") && $leveres[$x] > 0 &&
					db_fetch_array(db_select("select id from grupper where kodenr='$vare_grp[$x]' and art='VG' and box8='on' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__))
				) {
					if ($beholdning[$x] <= 0) $leveres[$x] = 0;
					else $leveres[$x] = $beholdning[$x] * 1;
					$tmp = $posnr_ny[$x] / 100;
					if ($hurtigfakt) {
						$tekst = "" . findtekst('1500|Lagerbeholdning', $sprog_id) . ": " . dkdecimal($beholdning[$x], 2) . ". " . findtekst('1835|Der kan højest leveres', $sprog_id) . " $leveres[$x] " . findtekst('1836|fra linjen med', $sprog_id) . " pos.nr. $tmp)";
					} else {
						$tekst = "" . findtekst('1500|Lagerbeholdning', $sprog_id) . ": " . dkdecimal($beholdning[$x], 2) . ". " . findtekst('1835|Der kan højest leveres', $sprog_id) . " $leveres[$x]. " . findtekst('1833|Antal reguleret', $sprog_id) . " (pos.nr. $tmp)";
					}
					print "<BODY onLoad=\"javascript:alert('$tekst')\">\n";
					if ($b_submit == "doInvoice") $b_submit = "Gem";
				}
				$tidl_lev[$x] = 0;
				$qtxt = "select antal from batch_salg where linje_id = $linje_id[$x] and vare_id=$vare_id[$x]";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__); #Vare_id er med for ikke at taelle delvarer med v. samlevarer.
				while ($r = db_fetch_array($q)) $tidl_lev[$x] = $tidl_lev[$x] + $r['antal'];
				if ((($tidl_lev[$x] < 0) && ($antal[$x] > $tidl_lev[$x])) || (($tidl_lev[$x] > 0) && ($antal[$x] < $tidl_lev[$x]))) {
					$antal[$x] = $tidl_lev[$x];
					#          print "<BODY onLoad=\"javascript:alert('Der er allerede leveret $tidl_lev[$x]. Antal reguleret (varenr. $varenr[$x])')\">\n"; udkommenteret  20180913
				} elseif ($antal > 0) {
					if (($tidl_lev[$x] < $antal[$x]) && ($status > 1)) {
						$alert = findtekst('1837|Du kan ikke fakturere, før alt er leveret', $sprog_id);
						if ($omdan_t_fakt == "on") {
							print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
						}
						$status = 1;
					}
					if (!isset($reserveret[$x])) $reserveret[$x] = 0;
					$query = db_select("select antal from reservation where linje_id = $linje_id[$x]", __FILE__ . " linje " . __LINE__);
					while ($row = db_fetch_array($query)) $reserveret[$x] += $row['antal'];
					if (($antal[$x] < $tidl_lev[$x] + $reserveret[$x]) && ($antal[$x] > 0)) {
						$diff = $tidl_lev[$x] + $reserveret[$x] - $antal[$x];
						while ($diff > 0) {
							$query = db_select("select * from reservation where linje_id = $linje_id[$x] order by batch_kob_id desc", __FILE__ . " linje " . __LINE__);
							if ($row = db_fetch_array($query)) {
								if ($diff < $row['antal']) {
									$temp = $row['antal'] - $diff;
									if ($row['batch_kob_id']) $qtxt = "update reservation set antal = '$temp' where linje_id='$linje_id[$x]' and batch_kob_id='$row[batch_kob_id]' and antal='$row[antal]' and vare_id='$row[vare_id]'";
									else $qtxt = "update reservation set antal = '$temp' where linje_id='$linje_id[$x]' and antal='$row[antal]' and vare_id='$row[vare_id]'";
									db_modify("$qtxt", __FILE__ . " linje " . __LINE__);
									$diff = 0;
								} elseif ($diff >= $row['antal']) {

									if ($row['batch_kob_id']) $qtxt = "delete from reservation where linje_id='$linje_id[$x]' and batch_kob_id='$row[batch_kob_id]' and antal='$row[antal]' and vare_id='$row[vare_id]'";
									else $qtxt = "delete from reservation where linje_id='$linje_id[$x]' and antal='$row[antal]' and vare_id='$row[vare_id]'";
									db_modify("$qtxt", __FILE__ . " linje " . __LINE__);
									$diff = $diff - $row['antal'];
								}
							} else $diff = 0;
						}
					}
				}
				// kun gældende for negative referancer
				if (!isset($modtaget[$x])) $modtaget[$x] = 0;
				$query = db_select("select antal from batch_salg where linje_id = $linje_id[$x]", __FILE__ . " linje " . __LINE__);
				while ($row = db_fetch_array($query)) $modtaget[$x] = $modtaget[$x] + $row['antal'];
				if (($antal[$x] > $modtaget[$x]) && ($modtaget[$x] < 0)) {
					$antal[$x] = $modtaget[$x];
					$alert = findtekst('1838|Der er allerede modtaget', $sprog_id);
					$alert1 = findtekst('1833|Antal reguleret', $sprog_id);
					$alert2 = findtekst('917|Varenr.', $sprog_id);
					print "<BODY onLoad=\"javascript:alert('$alert $temp. $alert1 ($alert2. $varenr[$x])')\">\n";
				}
			}
			if (!is_numeric($posnr_ny[$x]) && $posnr_ny[$x] == '-') {
				$lagerfort = NULL;
				if ($vare_id[$x]) {
					$qtxt = "select gruppe from varer where id='$vare_id[$x]'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$qtxt = "select box8 from grupper where art='VG' and kodenr = " . (int)$r['gruppe'] . " and fiscal_year = '$regnaar'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$lagerfort = $r['box8'];
				}
				if ($lagerfort) {
					$query = db_select("select 1 from batch_kob where linje_id = $linje_id[$x] and antal != 0 LIMIT 1", __FILE__ . " linje " . __LINE__); // SELECT 1 is more effective than select * for existance checks
					if ($row = db_fetch_array($query)) {
						$txt = findtekst('1839|Du kan ikke slette en varelinje, når der ér modtaget', $sprog_id) . $row['antal'] . ' varer fra linjen.';
						alert("$txt");
					} else { #20191104
						$qtxt = "select batch_salg.vare_id,varer.gruppe from batch_salg,varer where batch_salg.linje_id = $linje_id[$x] and batch_salg.antal != 0";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						$qtxt = "select box8 from grupper where art='VG' and kodenr='$r[gruppe]' and fiscal_year = '$regnaar'";
						$tmp = NULL;
						if ($r['vare_id'] && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) $tmp = $r['box8'];
						if ($tmp) {
							$txt = findtekst('1840|Du kan ikke slette en varelinje, når der ér leveret varer fra linjen.', $sprog_id);
							alert($txt);
						} elseif ($linje_id[$x]) {
							db_modify("delete from batch_kob where linje_id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							db_modify("delete from batch_salg where linje_id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							db_modify("delete from reservation where linje_id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							db_modify("delete from reservation where batch_salg_id='-$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							db_modify("delete from ordrelinjer where id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							if ($folgevare[$x]) {
								$tmp = $linje_id[$x] * -1;
								db_modify("delete from ordrelinjer where folgevare='$tmp' and ordre_id='$id'", __FILE__ . " linje " . __LINE__);
							}
							db_modify("delete from ordrelinjer where samlevare='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							db_modify("update serienr set salgslinje_id = 0 where salgslinje_id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
						}
					}
				} elseif ($linje_id[$x]) {
					db_modify("delete from ordrelinjer where id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
				}
			} elseif (!strstr($b_submit, "Kopi") && !strstr($b_submit, "Udskriv") && !strstr($b_submit, "Send")) {
				#$alert2 = findtekst('916|Antal', $sprog_id);
				#$alert3 = findtekst('1842|er for stort, reducer antal', $sprog_id);
				if ((!strpos($posnr_ny[$x], '+')) && ($id)) {
					$posnr_ny[$x] = afrund($posnr_ny[$x], 0);
					if ($posnr_ny[$x] >= 1) {
						$alert = str_replace("'", "`", findtekst('1841|Hint! Du skal sætte tegnet - (minus) i feltet Pos for at slette en varelinje.', $sprog_id));
						#						if ($varenr[$x]==$rvnr) $posnr_ny[$x]+=1000;
						// Only update if linje_id is not empty (to avoid SQL errors with empty id)
						if ($linje_id[$x]) {
							db_modify("update ordrelinjer set posnr='$posnr_ny[$x]' where id='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
						}
					} else print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
				}
				if (!isset($projekt[$x])) $projekt[$x] = 0;
				if (!isset($kdo[$x])) $kdo[$x] = NULL;

				// If linje[$x] has POST data for lager but no linje_id, it might be hovedvaren
				// Find hovedvaren's linje_id if this is the hovedvaren (has POST data but no linje_id)
				if (!$linje_id[$x] && isset($_POST["lagr$x"]) && $_POST["lagr$x"]) {
					// Check if there's a hovedvaren (samlevare='on') in the same samlesæt
					// First, find which samlesæt this might belong to by checking other lines
					$found_hovedvaren_id = false;
					if (isset($linjeantal) && $linjeantal) {
						for ($i = 1; $i <= $linjeantal; $i++) {
							if ($i != $x && isset($saet[$i]) && $saet[$i] && isset($samlevare[$i]) && $samlevare[$i] == 'on' && isset($linje_id[$i]) && $linje_id[$i]) {
								// Found a hovedvaren in the same loop - check if this line[2] is the hovedvaren
								$qtxt = "SELECT id FROM ordrelinjer WHERE ordre_id='$id' AND samlevare='on' AND saet='$saet[$i]' LIMIT 1";
								$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
								if ($r && $r['id']) {
									$linje_id[$x] = $r['id'];
									$saet[$x] = $saet[$i];
									$samlevare[$x] = 'on';
									$found_hovedvaren_id = true;
									break;
								}
							}
						}
					}
					// If still not found, try to find any hovedvaren in the order
					if (!$found_hovedvaren_id) {
						$qtxt = "SELECT id, saet FROM ordrelinjer WHERE ordre_id='$id' AND samlevare='on' LIMIT 1";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						if ($r && $r['id']) {
							$linje_id[$x] = $r['id'];
							$saet[$x] = $r['saet'];
							$samlevare[$x] = 'on';
						}
					}
				}

				if ($linje_id[$x]) {
					// Check if this linje_id was already updated by a previous line (to avoid duplicate updates)
					// Use a global array to track updated linje_ids across all iterations
					if (!isset($GLOBALS['updated_linje_ids'])) {
						$GLOBALS['updated_linje_ids'] = array();
					}
					if (in_array($linje_id[$x], $GLOBALS['updated_linje_ids'])) {
						continue; // Skip this line if it was already updated
					}

					if (!$antal[$x]) $antal[$x] = 0;
					// Ensure numeric fields use dot-decimal to avoid PHP warnings and SQL errors
					// NOTE: Don't call usdecimal() again if values are already in US format (already processed above)
					// Only convert if they're still strings with Danish format
					if (is_string($antal[$x]) && (strpos($antal[$x], ',') !== false || (strpos($antal[$x], '.') !== false && substr_count($antal[$x], '.') > 1))) {
						$antal[$x] = usdecimal($antal[$x]);
					} else {
						$antal[$x] = (float)$antal[$x];
					}
					if (is_string($pris[$x]) && (strpos($pris[$x], ',') !== false || (strpos($pris[$x], '.') !== false && substr_count($pris[$x], '.') > 1))) {
						$pris[$x] = usdecimal($pris[$x]);
					} else {
						$pris[$x] = (float)$pris[$x];
					}
					if (is_string($rabat[$x]) && (strpos($rabat[$x], ',') !== false || (strpos($rabat[$x], '.') !== false && substr_count($rabat[$x], '.') > 1))) {
						$rabat[$x] = usdecimal($rabat[$x]);
					} else {
						$rabat[$x] = (float)$rabat[$x];
					}
					file_put_contents('../temp/debug_rabat.txt', date('H:i:s')." SAVE loop: x=$x linje_id=".$linje_id[$x]." final_rabat=".$rabat[$x]."\n", FILE_APPEND);
					if (!isset($leveres[$x]) || $leveres[$x] === '') {
						$leveres[$x] = 0;
					} else {
						if (is_string($leveres[$x]) && strpos($leveres[$x], ',') === false && substr_count($leveres[$x], '.') === 1) {
							$dot_pos = strpos($leveres[$x], '.');
							$after_dot = strlen($leveres[$x]) - $dot_pos - 1;
							if ($after_dot !== 3) {
								$leveres[$x] = str_replace('.', ',', $leveres[$x]);
							}
						}
						if (is_string($leveres[$x]) && (strpos($leveres[$x], ',') !== false || (strpos($leveres[$x], '.') !== false && substr_count($leveres[$x], '.') > 1))) {
							$leveres[$x] = usdecimal($leveres[$x]);
						} else {
							$leveres[$x] = (float)$leveres[$x];
						}
					}
					$sum = $sum + ($pris[$x] - ($pris[$x] / 100 * $rabat[$x])) * $antal[$x];
					if (!isset($leveres[$x])) $leveres[$x] = 0;
					elseif ($antal[$x] > 0 && $leveres[$x] > $antal[$x]) {
						$leveres[$x] = $antal[$x];
					} elseif ($leveres[$x] < 0) {
						if (abs($leveres[$x]) > abs($tidl_lev[$x]) && $art == 'DO' && $antal[$x] > 0) $leveres[$x] = $tidl_lev[$x] * -1; #20260415
					}
					if (!$rabat[$x]) $rabat[$x] = 0;
					if (!$kostpris[$x]) $kostpris[$x] = 0;
					if ($projekt[0]) $projekt[$x] = $projekt[0];
					else $projekt[$x] = $projekt[$x];
					// If this is an underliggende vare (has saet but not samlevare='on'), get lager from hovedvaren
					// Underliggende varer should not be editable - they get lager from hovedvaren
					// BUT: Only if they don't have POST data (since they are disabled, they shouldn't have POST data)
					if ($saet[$x] && $samlevare[$x] != 'on' && (!isset($_POST["lagr$x"]) || !$_POST["lagr$x"])) {
						// Find the hovedvaren (samlevare='on') in the same samlesæt
						$qtxt = "SELECT lager FROM ordrelinjer WHERE ordre_id='$id' AND saet='$saet[$x]' AND samlevare='on' LIMIT 1";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						if ($r && $r['lager']) {
							$lager[$x] = $r['lager'];
						}
					}
					// If linje[$x] has POST data for lager but is identified as hovedvaren (samlevare='on'), use that lager
					// This handles the case where hovedvaren is linje[2] (lagr2) but has no linje_id initially
					if (isset($_POST["lagr$x"]) && $_POST["lagr$x"] && $samlevare[$x] == 'on' && $saet[$x]) {
						// Hovedvaren has POST data - use it directly
						$post_lager = $_POST["lagr$x"];
						// Convert lager name to number if needed
						if (!is_numeric($post_lager)) {
							for ($l = 0; $l < count($lagernr); $l++) {
								if (strtolower($post_lager) == strtolower($lagernavn[$l])) {
									$post_lager = $lagernr[$l];
									break;
								}
							}
						}
						$lager[$x] = (int)$post_lager;
					}

					if ($saet[$x] || $samlevare[$x] == 'on' || ($varenr[$x] && $varenr[$x] == $rvnr)) {
						// Allow lager to be updated even for samlesæt items
						// BUT: This should also update antal, pris, rabat if they are being changed!
						$qtxt = "update ordrelinjer set leveres='$leveres[$x]',lager='$lager[$x]'";
						// Add antal, pris, rabat for all items including samlesæt
						$qtxt .= ",antal=$antal[$x],pris='$pris[$x]',rabat='$rabat[$x]'";
						$qtxt .= " where id='$linje_id[$x]'";
					} else {
						$qtxt = "update ordrelinjer set varenr='$varenr[$x]',antal=$antal[$x],beskrivelse='$beskrivelse[$x]',leveres='$leveres[$x]',";
						$qtxt .= "pris='$pris[$x]',kostpris='$kostpris[$x]',rabat='$rabat[$x]',procent='$procent[$x]',projekt='$projekt[$x]',";
						$qtxt .= "kdo='$kdo[$x]',omvbet='$omvbet[$x]',saet='0',samlevare='$samlevare[$x]',lager='$lager[$x]' where id='$linje_id[$x]'";
					}

					if ($antal[$x] < 100000000000) {
						file_put_contents('../temp/debug_rabat.txt', date('H:i:s')." SQL update: ".$qtxt."\n", FILE_APPEND);
						$result = db_modify($qtxt, __FILE__ . " linje " . __LINE__);

						// Mark this linje_id as updated to avoid duplicate updates
						if (!isset($GLOBALS['updated_linje_ids'])) {
							$GLOBALS['updated_linje_ids'] = array();
						}
						$GLOBALS['updated_linje_ids'][] = $linje_id[$x];
					} else {
						$alert = findtekst('916|Antal', $sprog_id) . " (" . dkdecimal($antal[$x]) . ") " . findtekst('1842|er for stort, reducer antal', $sprog_id);
						print "<BODY onLoad=\"javascript:alert('$alert')\">";
					}
					if ($samlevare[$x] == 'on' && $saet[$x]) {
						// Update lager for all items in the same samlesæt (both underliggende varer and other items in saet)

						// First update underliggende varer (where samlevare = linje_id)
						$q = db_select("SELECT id FROM ordrelinjer WHERE samlevare = '$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
						while ($r = db_fetch_array($q)) {
							db_modify("update ordrelinjer set lager='$lager[$x]' where id='$r[id]'", __FILE__ . " linje " . __LINE__);
						}

						// Also update all other items in the same samlesæt (where saet = saet[$x] but not the hovedvaren itself)
						$q2 = db_select("SELECT id FROM ordrelinjer WHERE ordre_id='$id' AND saet='$saet[$x]' AND id!='$linje_id[$x]' AND (samlevare!='on' OR samlevare IS NULL OR samlevare='')", __FILE__ . " linje " . __LINE__);
						while ($r2 = db_fetch_array($q2)) {
							db_modify("update ordrelinjer set lager='$lager[$x]' where id='$r2[id]'", __FILE__ . " linje " . __LINE__);
						}

						if ($antal[$x]) {
							$q = db_select("SELECT id,antal FROM ordrelinjer WHERE samlevare = '$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							while ($r = db_fetch_array($q)) {
								db_modify("update ordrelinjer set leveres=antal*$leveres[$x]/$antal[$x] where id='$r[id]'", __FILE__ . " linje " . __LINE__);
							}
						} else db_modify("update ordrelinjer set leveres='0' where samlevare='$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
					}
				}
				if ((strpos($posnr_ny[$x], '+')) && ($id)) indsaet_linjer($id, $linje_id[$x], $posnr_ny[$x]);
			}
		}
		// Handle lager changes from hovedvaren (samlevare='on') rendered with hv_* index
		// The hovedvaren form fields use 'hv_X' prefix, so lager input is named 'lagrhv_X'
		foreach ($_POST as $key => $val) {
			if (strpos($key, 'lagrhv_') === 0 && $val !== '') {
				$hv_saet = substr($key, 7); // Extract saet number from 'lagrhv_X'
				$new_lager = $val;
				// Convert lager name to number if needed
				if (!is_numeric($new_lager)) {
					for ($l = 0; $l < count($lagernr); $l++) {
						if (strtolower($new_lager) == strtolower($lagernavn[$l])) {
							$new_lager = $lagernr[$l];
							break;
						}
					}
				}
				$new_lager = (int)$new_lager;
				// Find the hovedvaren (samlevare='on') in this saet and update its lager
				$qtxt = "SELECT id FROM ordrelinjer WHERE ordre_id='$id' AND saet='$hv_saet' AND samlevare='on' LIMIT 1";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($r) {
					$hv_linje_id = $r['id'];
					db_modify("UPDATE ordrelinjer SET lager='$new_lager' WHERE id='$hv_linje_id'", __FILE__ . " linje " . __LINE__);
					// Propagate lager to all underliggende varer (where samlevare = linje_id)
					$q = db_select("SELECT id FROM ordrelinjer WHERE samlevare = '$hv_linje_id'", __FILE__ . " linje " . __LINE__);
					while ($r2 = db_fetch_array($q)) {
						db_modify("UPDATE ordrelinjer SET lager='$new_lager' WHERE id='$r2[id]'", __FILE__ . " linje " . __LINE__);
					}
					// Also propagate to all other items in the same saet (sub-items not linked by samlevare)
					$q2 = db_select("SELECT id FROM ordrelinjer WHERE ordre_id='$id' AND saet='$hv_saet' AND id!='$hv_linje_id' AND (samlevare!='on' OR samlevare IS NULL OR samlevare='')", __FILE__ . " linje " . __LINE__);
					while ($r3 = db_fetch_array($q2)) {
						db_modify("UPDATE ordrelinjer SET lager='$new_lager' WHERE id='$r3[id]'", __FILE__ . " linje " . __LINE__);
					}
				}
			}
		}
		// MB-74: a reload/resend or double-click of the POST that already added this line adds nothing.
		$orderLineReplay = orderLineIsReplay($_SESSION, (int)$id, $orderLineReplayKey);
		// A new line put after every line the form showed also goes after the lines added since.
		$posnr_ny[0] = order_line_new_position($id, $linesAddedSinceForm, $posnr_ny[0]);
		// User clicked 'Opslag'
		if (($posnr_ny[0]) && (!strstr($b_submit, 'Opslag')) && !$orderLineReplay) {
			// Varenr is not set
			if (!$varenr[0] && $beskrivelse[0] && $pris[0]) {
				$i = $tmp = 0;
				$qtxt = "select varenr from varer limit 2";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					if ($r['varenr']) {
						$tmp = $r['varenr'];
						$i++;
					}
				}
				if ($i == 1) {
					$varenr0Raw = $tmp;
					$varenr[0] = db_escape_string($tmp);
					if (!$antal[0]) $antal[0] = 1;
				}
			}
			// Varenr is set
			if ($varenr[0]) {
				// Check if varenr[0] is an exact match - if not, try GS1 parsing before falling back to product lookup (opslag)
				$gs1serial = null;
				$varenr0_original = $varenr[0];
				$exact_match_check = db_fetch_array(db_select("SELECT id, beskrivelse FROM varer WHERE varenr = '$varenr[0]' OR varenr_alias = '$varenr[0]' OR stregkode = '$varenr[0]'", __FILE__ . " linje " . __LINE__));
				// If no exact match in varer, check variant_varer table for variant barcode
				if (!$exact_match_check) {
					$varenr0_up = strtoupper($varenr[0]);
					$variant_check_qtxt = "SELECT id, vare_id, variant_type FROM variant_varer WHERE upper(variant_stregkode) = '$varenr0_up'";
					if (strlen($varenr[0]) == 12 && is_numeric($varenr[0])) {
						$variant_check_qtxt .= " or variant_stregkode='0$varenr[0]'";
					}
					$variant_match = db_fetch_array(db_select($variant_check_qtxt, __FILE__ . " linje " . __LINE__));
					if ($variant_match) {
						// Found variant - look up parent product so the flow continues
						$parent_vare = db_fetch_array(db_select("SELECT id, beskrivelse FROM varer WHERE id = '" . $variant_match['vare_id'] . "'", __FILE__ . " linje " . __LINE__));
						if ($parent_vare) {
							$exact_match_check = $parent_vare;
							// Keep varenr[0] as the variant barcode - opret_ordrelinje() will resolve variant_id from it
						}
					}
				}
				if (!$exact_match_check && get_settings_value("gs1_parsing", "ordre", "off") === "on") {
					// No direct match from raw input - try to extract GTIN from a GS1 barcode and retry
					// GS1 is a barcode / datamatrix standard to encode stuff like
					// expirey dates, batch numbers and serial numbers often used in logistics
					$gs1parsed = parseGS1($varenr[0]);  // See /includes/gs1_parser.php
					$gs1gtin = null;
					// Find GTIN (01) for fetching the item (varenr)
					foreach ($gs1parsed as $gs1element) {
						if ($gs1element['ai'] === '01' && $gs1element['value'] !== '') {
							$gs1gtin = $gs1element['value'];
							break;
						}
					}
					if ($gs1gtin !== null) {
						$gs1varenr = db_escape_string($gs1gtin);
						$gs1match = db_fetch_array(db_select("SELECT id, beskrivelse FROM varer WHERE varenr = '$gs1varenr' OR varenr_alias = '$gs1varenr' OR stregkode = '$gs1varenr'", __FILE__ . " linje " . __LINE__));
						if ($gs1match) {
							// GTIN matched - use it and append any extra GS1 fields to the description
							$varenr0Raw = $gs1gtin;
							$varenr[0] = $gs1varenr;
							$exact_match_check = $gs1match;

							// Prepare suffix for item description with GS1 field data
							$gs1suffix = '';
							foreach ($gs1parsed as $gs1element) {
								// GTIN (already extracted)
								if ($gs1element['ai'] === '01') continue;
								// Serial number (saved for later). For future ref: (10) is batchnumber
								if ($gs1element['ai'] === '21' && $gs1element['value'] !== '') {
									$gs1serial = $gs1element['value'];
								}
								$gs1suffix .= ' ' . $gs1element['label'] . ': ' . $gs1element['value'];
							}
							if ($gs1suffix !== '') {
								// Update item description suffixed with GS1 data
								$gs1suffix_escaped = db_escape_string("\n" . trim($gs1suffix));
								if ($beskrivelse[0] !== '') {
									// $beskrivelse[0] is already escaped (done at line 1318)
									$beskrivelse[0] .= $gs1suffix_escaped;
								} else {
									$beskrivelse[0] = db_escape_string(trim($gs1match['beskrivelse'])) . $gs1suffix_escaped;
								}
							}
						}
						// If GTIN had no match, leave $varenr[0] as original and fall through to product lookup
					}
				}
				if (!$exact_match_check) {
					// Not an exact match - redirect to product lookup with the entered value as search term
					$find_param = urlencode((string) ($_POST['vare0'] ?? $varenr0_original));
					$find_encoding = isset($_POST['vare0']) ? 'browser' : 'database';
					$bordnr_param = isset($bordnr) ? "&bordnr=$bordnr" : "";
					$url = "productLookup.php?id=$id&art=$art&sort=$sort&fokus=varenr&vis_kost=$vis_kost&ref=" . urlencode($ref) . "&find_encoding=$find_encoding&find=$find_param$bordnr_param";
					if (isset($afd_lager)) $url .= "&lager=$afd_lager";
					header("Location: $url");
					exit;
				}
				$samlevare[0] = '';
				if ($brugsamletpris) {
					$r = db_fetch_array(db_select("SELECT id,samlevare,salgspris FROM varer WHERE varenr = '$varenr[0]' or varenr_alias = '$varenr[0]' or stregkode = '$varenr[0]'", __FILE__ . " linje " . __LINE__));
					$samlevare[0] = $r['samlevare'];
				}
				if ($brugsamletpris && $samlevare[0]) {
					if ($incl_moms) $salgspris[0] = $r['salgspris'] + $r['salgspris'] * $momssats / 100;
					opret_saet($id, $r['id'], $salgspris[0], $momssats, $antal[0], $incl_moms, $lager[0]); #20170627
					$orderLineSaved = true;
				} else {
					// Create the orderlinje using opret_ordrelinje
					$svar = opret_ordrelinje($id, "", $varenr0Raw, $antal[0], $beskrivelse[0], $pris[0], $rabat[0], $procent[0], $art, $momsfri[0], $posnr_ny[0], 0, $incl_moms, "", "", 0, "", "", "", $lager[0], __LINE__);

					// If the order is created with an error display
					if (!is_numeric($svar)) print "<BODY onLoad=\"javascript:alert(" . htmlspecialchars(jsString([html_entity_decode((string)$svar, ENT_QUOTES, $charset)]), ENT_QUOTES, 'UTF-8') . ")\">";

					if (is_numeric($svar)) {
						$orderLineSaved = true;
						// note_on_orderline column is added lazily by varekort.php and may not exist on
						// older DBs — check once per request and skip the auto-populate cleanly if not there.
						static $_noteColExists = null;
						if ($_noteColExists === null) {
							$_chk = @db_fetch_array(@db_select("SELECT column_name FROM information_schema.columns WHERE table_name='varer' AND column_name='note_on_orderline' LIMIT 1", __FILE__ . " linje " . __LINE__));
							$_noteColExists = !empty($_chk);
						}
						if ($_noteColExists) {
							// by the matched item's id: a variant barcode in $varenr[0] is not in varer, its parent is
							$noteQtxt = "SELECT notes, note_on_orderline FROM varer WHERE id = '" . (int)$exact_match_check['id'] . "' LIMIT 1";
							if ($noteVare = db_fetch_array(db_select($noteQtxt, __FILE__ . " linje " . __LINE__))) {
								$noteEnabled = (
									$noteVare['note_on_orderline'] === 't' ||
									$noteVare['note_on_orderline'] === true ||
									$noteVare['note_on_orderline'] == 1
								);
								if ($noteEnabled && !empty(trim($noteVare['notes']))) {
									$noteOrdrelinje = db_fetch_array(db_select(
										"SELECT id, beskrivelse FROM ordrelinjer WHERE ordre_id='$id' ORDER BY id DESC LIMIT 1",
										__FILE__ . " linje " . __LINE__
									));
									if ($noteOrdrelinje['id']) {
										$noteItem     = db_escape_string(trim($noteVare['notes']));
										$noteExisting = db_escape_string($noteOrdrelinje['beskrivelse']);
										$noteNewDesc  = $noteExisting ? $noteExisting . "\n" . $noteItem : $noteItem;
										db_modify(
											"UPDATE ordrelinjer SET beskrivelse='$noteNewDesc' WHERE id='$noteOrdrelinje[id]'",
											__FILE__ . " linje " . __LINE__
										);
									}
								}
							}
						}
					}
					// Else link serial from GS1 barcode
					else {
						// Check the serial number was detected by GS1 parsing and the item is a serial number dependent item
						if ($gs1serial !== null && $exact_match_check['id'] && vare_is_serienr_item((int)$exact_match_check['id'])) {
							// Assign the registered serial number to the newly created orderlinje
							$new_linje = db_fetch_array(db_select("SELECT id FROM ordrelinjer WHERE ordre_id = '$id' ORDER BY id DESC LIMIT 1", __FILE__ . " linje " . __LINE__));
							if ($new_linje['id']) gs1_assign_serienr((int)$exact_match_check['id'], $gs1serial, (int)$new_linje['id']);
						}
					}
					if (!$antal[0] && !isset($_POST['indsat'])) { #20151019
						$fokus = 'dkan' . $x;
					}
				}
			} elseif ($beskrivelse[0] && is_numeric($posnr_ny[0])) {
				db_modify("insert into ordrelinjer (ordre_id,posnr,beskrivelse,lager) values ('$id','$posnr_ny[0]','$beskrivelse[0]','$lager[0]')", __FILE__ . " linje " . __LINE__);
				$orderLineSaved = true;
			}
		}
		// The positions this form wrote may be those of lines it never showed. The sets are numbered first, as below.
		order_lines_keep_added_apart($id, $linesAddedSinceForm, (bool)$vis_saet);

		if ($id) {
			$timestamp = $who = NULL;
			// The selected employee must not lock the order; concurrent-edit
			// locking is handled by the ref-based lock when the order is opened. #20260629
			if ($tidspkt && $who) {
				if ($tidspkt - $timestamp < 3600 && $who) {
					$alert = findtekst('1843|Ordren er overtaget af', $sprog_id);
					print "<BODY onLoad=\"javascript:alert('$alert $who')\">\n";
					print "<meta http-equiv=\"refresh\" content=\"0;URL=$returside\">\n";
				}
			} else {
				$tmp = "";
				// A missing field preserves the stored name; an explicit blank clears it.
				if ($performed_by === null) {
					$orderId = intval($id);
					$r = db_fetch_array(db_select("select performed_by from ordrer where id = '$orderId'", __FILE__ . " linje " . __LINE__));
					$performed_by = $r['performed_by'] ?? '';
				}
				if (strlen($levdate) > 6) $tmp = ",levdate='$levdate'";
				if (strlen($fakturadate) > 6) $tmp = $tmp . ",fakturadate='$fakturadate'";
				if ($genfakt) $tmp = $tmp . ",nextfakt='" . usdate($genfakt) . "'";
				$afd    = (int)$afd;
				$status = (int)$status;
				$qtxt = "update ordrer set kontonr='$kontonr',kundeordnr='$kundeordnr',firmanavn='$firmanavn',";
				$qtxt .= "addr1='$addr1',addr2='$addr2',postnr='$postnr',bynavn='$bynavn',land='$land',kontakt='$kontakt',";
				$qtxt .= "kontakt_tlf='$kontakt_tlf',lev_navn='$lev_navn',lev_addr1='$lev_addr1',lev_addr2='$lev_addr2',";
				$qtxt .= "lev_postnr='$lev_postnr',lev_bynavn='$lev_bynavn',lev_email='$lev_email',lev_land='$lev_land',lev_kontakt='$lev_kontakt',vis_lev_addr='$vis_lev_addr',";
				$qtxt .= "felt_1='$felt_1',felt_2='$felt_2',felt_3='$felt_3',felt_4='$felt_4',felt_5='$felt_5',";
				$qtxt .= "betalingsdage='" . (int) $betalingsdage . "',betalingsbet='" . db_escape_string((string) $betalingsbet) . "',cvrnr='$cvrnr',momssats='" . (float) $momssats . "',";
				$qtxt .= "procenttillag='$procenttillag',ean='$ean',institution='$institution',email='$email',mail_fakt='" . db_escape_string((string) $mail_fakt) . "',";
				$qtxt .= "phone='" . db_escape_string((string) $phone) . "',udskriv_til='$udskriv_til',notes='$notes', ";
				$qtxt .= "ordredate='$ordredate',status='$status',ref='" . db_escape_string((string) $ref) . "',";
				$qtxt .= "fakturanr='" . db_escape_string((string) $fakturanr) . "',lev_adr='" . db_escape_string((string) $lev_adr) . "',performed_by='" . db_escape_string((string) $performed_by) . "',tidspkt='$tidspkt',projekt='" . db_escape_string((string) $projekt[0]) . "',";
				$qtxt .= "sprog='" . db_escape_string((string) $formularsprog) . "',pbs='" . db_escape_string((string) $pbs) . "',afd='$afd',restordre='$restordre',mail_subj='$mail_subj',mail_text='$mail_text' $tmp ";
				$qtxt .= "where id=$id";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				if ($vis_saet && $afd && !$felt_5) { #20180316
					$qtxt = "select box1,box3 from grupper where art='POS' and kodenr='1'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$tmparray = explode(chr(9), $r['box3']);
					for ($x = 0; $x < count($tmparray); $x++) {
						if ($tmparray[$x] == $afd) $kasse = $x + 1;
					}
					$qtxt = "update ordrer set felt_5 = '$kasse' where id = '$id'";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
		}
	}

	if ($samlet_pris == '-') { #201503170
		gendan_saet($id);
		$samlet_pris = $ordresum;
	}
	if ($rabatvare_id && $samlet_pris && $ordresum && $samlet_pris != $ordresum) {
		gendan_saet($id);
		$samlet_rabat = 0;
		$rvnr = $rabatvare_nr;
		$rvid = $rabatvare_id;
		if ($rvid && $rvnr) { #20150317
			db_modify("delete from ordrelinjer where vare_id='$rvid' and ordre_id='$id'", __FILE__ . " linje " . __LINE__);
			$bruttosum = 0;
			$bruttosaetsum = 0;
			$alert = findtekst('1844|Intet varenummer til kontering af øredifferencer ved rabat', $sprog_id);
			$q = db_select("select * from ordrelinjer where ordre_id = '$id' and varenr != '$rvnr'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$ms = $r['momssats'];
				if ($momssats < $ms) $ms = $momssats;
				$bruttosum += afrund($r['antal'] * ($r['pris'] + $r['pris'] * $ms / 100), 3);
				if (!$r['saet']) $bruttosaetsum += $r['antal'] * ($r['pris'] + $r['pris'] * $ms / 100);
				elseif ($r['samlevare']) {
					list($tmp) = explode("|", $r['lev_varenr']);
					$bruttosaetsum += (float)$tmp;
				}
			}
			$samlet_rabat = $bruttosum - $samlet_pris;
			($bruttosum) ? $samlet_rabatpct = afrund(($samlet_rabat) * 100 / $bruttosum, 3) : $samlet_rabatpct = 0;
		} else print "<BODY onLoad=\"javascript:alert('$alert')\">"; #fejl($id,'Intet varenummer "R" til kontering af øredifferencer ved rabat');
		if ($bruttosaetsum == $samlet_pris) $samlet_rabatpct = 0;
		if ($samlet_rabatpct) {
			db_modify("update ordrelinjer set rabat=$samlet_rabatpct where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
		}
	}
	// ------------------------------------------------------------------
	// Save/update delivery address based on company name + account_id
	// ------------------------------------------------------------------
	# 20261118 SST-1031 the lev_* values are escaped where they are read (form and account card), so not again here
	if (($b_submit == 'Gem' || $b_submit == 'save') && $id && $konto_id) {
		// Only proceed if essential fields are filled
		if (!empty($lev_navn) && !empty($lev_addr1) && !empty($lev_postnr) && !empty($lev_bynavn)) {
			
			// Demote all existing primary addresses for this customer
			db_modify("UPDATE delivery_addresses 
					SET is_primary = 'f' 
					WHERE account_id = '" . db_escape_string($konto_id) . "'", 
					__FILE__ . " L " . __LINE__);
			
			// Look for existing address with same account_id and company_name
			$qtxt_find = "SELECT id FROM delivery_addresses 
						WHERE account_id = '" . db_escape_string($konto_id) . "'
							AND company_name = '" . $lev_navn . "'
						LIMIT 1";
			$existing = db_fetch_array(db_select($qtxt_find, __FILE__ . " L " . __LINE__));
			
			if ($existing) {
				// Update the existing row with current values
				$qtxt_update = "UPDATE delivery_addresses SET
									address_line1 = '" . $lev_addr1 . "',
									address_line2 = '" . $lev_addr2 . "',
									postal_code   = '" . $lev_postnr . "',
									city          = '" . $lev_bynavn . "',
									country       = '" . $lev_land . "',
									contact_name  = '" . $lev_kontakt . "',
									email         = '" . $lev_email . "',
									is_primary    = 't'
								WHERE id = " . (int)$existing['id'];
				db_modify($qtxt_update, __FILE__ . " L " . __LINE__);
			} else {
				// Insert new address as primary
				$qtxt_insert = "INSERT INTO delivery_addresses 
								(account_id, company_name, address_line1, address_line2, 
								postal_code, city, country, contact_name, email, is_primary, sort_order)
								VALUES (
									'" . db_escape_string($konto_id) . "',
									'" . $lev_navn . "',
									'" . $lev_addr1 . "',
									'" . $lev_addr2 . "',
									'" . $lev_postnr . "',
									'" . $lev_bynavn . "',
									'" . $lev_land . "',
									'" . $lev_kontakt . "',
									'" . $lev_email . "',
									't', 0)";
				db_modify($qtxt_insert, __FILE__ . " L " . __LINE__); 
			}
		}
	}
	// -- Out-of-stock approval logging (Håndtering af salg af udsolgte varer) --
	// The JS preflight attached one note per varenr the user approved. We log one
	// row per (order, varenr) so every approved item — including each samlesæt
	// sub-item, which shares its varenr with the standalone item — is recorded.
	// Deduping by varenr (not by linje_id) is what makes set sub-items log reliably:
	// their order line cannot be told apart from a standalone line by varenr alone.
	if (function_exists('is_stock_warning_enabled') && is_stock_warning_enabled()
		&& isset($_POST['stock_warning_note']) && is_array($_POST['stock_warning_note']) && $id) {
		foreach ($_POST['stock_warning_note'] as $swVarenr => $swNote) {
			$swNote = trim((string)$swNote);
			if ($swNote === '') continue;
			$swVarenrEsc = db_escape_string($swVarenr);
			// One approval row per item per order. If one already exists (e.g. written
			// by the JS sendBeacon), top up its linje_id if it is still missing, then skip.
			$rDup = db_fetch_array(db_select("select id, linje_id from order_stock_warning_log where ordre_id = '$id' and varenr = '$swVarenrEsc' order by id desc limit 1", __FILE__ . " linje " . __LINE__));
			$rLine = db_fetch_array(db_select("select id, vare_id from ordrelinjer where ordre_id = '$id' and varenr = '$swVarenrEsc' order by id desc limit 1", __FILE__ . " linje " . __LINE__));
			if ($rDup && $rDup['id']) {
				if ((empty($rDup['linje_id']) || $rDup['linje_id'] == 0) && $rLine && $rLine['id']) {
					db_modify("update order_stock_warning_log set linje_id = '" . (int)$rLine['id'] . "' where id = '" . (int)$rDup['id'] . "'", __FILE__ . " linje " . __LINE__);
				}
				continue;
			}
			// Resolve vare_id from the order line if present, otherwise from the item card.
			$swVareId  = ($rLine && $rLine['vare_id']) ? (int)$rLine['vare_id'] : 0;
			$swLinjeId = ($rLine && $rLine['id']) ? (int)$rLine['id'] : 0;
			if (!$swVareId) {
				$rV = db_fetch_array(db_select("select id from varer where varenr = '$swVarenrEsc' or stregkode = '$swVarenrEsc' limit 1", __FILE__ . " linje " . __LINE__));
				if ($rV && $rV['id']) $swVareId = (int)$rV['id'];
			}
			if (!$swVareId) continue;
			log_stock_warning($id, $swVareId, $swNote, $swLinjeId ?: null);
		}
	}
	transaktion("commit");
	if ($orderLineSaved) orderLineRememberSave($_SESSION, (int)$id, $orderLineReplayKey);
}
########################## KOPIER #################################
if ((strstr($b_submit, 'Kopi')) || (strstr($b_submit, 'Kred'))) {
	if (strstr($b_submit, "Kred")) {
		# For posted orders (status>=3), the Kred setup at L1489 is inside `status<3` guard and gets skipped.
		# We need to do the setup here: set art, kred_ord_id, clear id, reset status.
		if ($id && $art != 'DK') {
			$art = 'DK';
			$query = db_select("select id from ordrer where kred_ord_id = $id", __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) {
				print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$row[id]\">\n";
				exit;
			} elseif (!$kred_ord_id) {
				$kred_ord_id = $id;
				$id = '';
				$status = 0;
			}
		}
		if ($vis_saet && !($creditNotePaymentsTurned ?? false)) { # SST-1018 not twice
			$felt_2 = credit_note_payment_amount($felt_2);
			$felt_4 = credit_note_payment_amount($felt_4);
		}
	}
	if ((!$id) && ($konto_id)) {
		$qtxt = "select kontonr from adresser where id='$konto_id'"; #20160217
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$kontonr = db_escape_string((string) ifset($r, 'kontonr', '')); # 20261202 SST-1031 text as on the card (* 1 turned 0041287 into 41287 and 41'287 into 41); escaped once for the insert and the lookup below

		$ordrenr = get_next_order_number('DO');

		$tilbudnr = (int)if_isset($tilbudnr, 0);
		$sag_id = (int)if_isset($sag_id, NULL); #20250528
		$sagsnr = (int)if_isset($sagsnr, 0);
		if (!$valuta) { #20260715
			$valuta = 'DKK';
			$valutakurs = 100;
		}
		$nr = (int)if_isset($nr, 0);
		if ($sag_id && !(int)$datotid) $datotid = date('U'); # 20261118 SST-1031 case pages show and sort orders by datotid
		$qtxt = "insert into ordrer";
		$qtxt .= "(ordrenr,konto_id,kontonr,kundeordnr,firmanavn,addr1,addr2,postnr,bynavn,land,kontakt,lev_navn,";
		$qtxt .= "lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_kontakt,lev_email,lev_land,betalingsdage,betalingsbet,cvrnr,ean,institution,";
		$qtxt .= "email,mail_fakt,phone,notes,art,ordredate,momssats,status,ref,performed_by,lev_adr,valuta,projekt,sprog,";
		$qtxt .= "pbs,afd,restordre,procenttillag,sag_id,sagsnr,tilbudnr,datotid,nr,returside,omvbet,felt_1,felt_2,felt_3,felt_4,felt_5)";
		$qtxt .= " values ";
		$qtxt .= "($ordrenr,'$konto_id','$kontonr','$kundeordnr','$firmanavn','$addr1','$addr2','$postnr','$bynavn','$land','$kontakt',";
		$qtxt .= "'$lev_navn','$lev_addr1','$lev_addr2','$lev_postnr','$lev_bynavn','$lev_kontakt','$lev_email','$lev_land','" . (int) $betalingsdage . "','" . db_escape_string((string) $betalingsbet) . "',";
		$qtxt .= "'$cvrnr','$ean','$institution','$email','" . db_escape_string((string) $mail_fakt) . "','" . db_escape_string((string) $phone) . "','$notes','" . db_escape_string((string) $art) . "','$ordredate','" . (float) $momssats . "','" . (int) $status . "','" . db_escape_string((string) $ref) . "','" . db_escape_string((string) $performed_by) . "','" . db_escape_string((string) $lev_adr) . "',";
		$qtxt .= "'" . db_escape_string((string) $valuta) . "','" . db_escape_string((string) $projekt[0]) . "','" . db_escape_string((string) $formularsprog) . "','" . db_escape_string((string) $pbs) . "',".($afd==""?"NULL":"'" . (int) $afd . "'").",'0','$procenttillag',".($sag_id==""?"NULL":"'$sag_id'").",".($sagsnr==""?"NULL":"'$sagsnr'").",".($tilbudnr==""?"NULL":"'$tilbudnr'").",'" . db_escape_string((string) $datotid) . "',";
		$qtxt .= "".($nr==""?"NULL":"'$nr'").",'$returside','" . db_escape_string((string) $omkunde) . "',";
		($art == 'PO') ? $qtxt .= "'','','','','')" : $qtxt .= "'$felt_1','$felt_2','$felt_3','$felt_4','$felt_5')"; #20191004
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$qtxt = "select id from ordrer where kontonr='$kontonr' and ordredate='$ordredate' order by id desc";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			$id = $r['id'];

			if ($gl_id) {
				$qtxt = "select levdate,ordredate,fakturadate,nextfakt from ordrer where id='$gl_id'";
				$r = (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)));
				if ($r['nextfakt']) {
					$nextfakt = find_nextfakt($r['fakturadate'], $r['nextfakt']);
					$qtxt = "update ordrer set levdate='$r[nextfakt]',fakturadate='$r[nextfakt]',nextfakt='$nextfakt',ordredate='$r[ordredate]' where id = $id";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				}
			}
		}
	} else {
	}
	if ($id && strstr($b_submit, 'Kred') && $kred_ord_id) {
		db_modify("update ordrer set kred_ord_id='$kred_ord_id' where id='$id'", __FILE__ . " linje " . __LINE__);

	}
	for ($x = 1; $x <= $linjeantal; $x++) {
		if (!$vare_id[$x] && $antal[$x] && $varenr[$x]) {
			$qtxt = "select id from varer where varenr = '$varenr[$x]' or varenr_alias = '$varenr[$x]' or stregkode = '$varenr[$x]'";
			$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			if ($row = db_fetch_array($query)) $vare_id[$x] = $row['id'];
		}
		if ($vare_id[$x]) {
			$variantId = 0;
			$vareNr = ''; #20211129  ->
			$qtxt = "select variant_id from ordrelinjer where id = '$linje_id[$x]'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) $variantId = $r['variant_id'];
			if ($variantId) {
				$qtxt = "select variant_stregkode from variant_varer where id = '$variantId'";
				if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) $vareNr = $r['variant_stregkode'];
			} # <- 20211129 
			(strstr($b_submit, 'Kopi')) ? $tmp = $antal[$x] * 1 : $tmp = $antal[$x] * -1;
			(strstr($b_submit, 'Kred')) ? $tmp2 = $linje_id[$x] : $tmp2 = '0';
			if (!$momsfri[$x] && !$varemomssats[$x]) $varemomssats[$x] = $momssats;
			if ($varemomssats[$x] > $momssats) $varemomssats[$x] = $momssats;
			if ($momsfri[$x] || $omvbet[$x]) $varemomssats[$x] = 0;
			if ($sourceStatus >= 3 && $incl_moms) $pris[$x] += $pris[$x] * $varemomssats[$x] / 100;
			if ($procenttillag && $procentvare && $varenr[$x] == $procentvare) {
				$tmp = NULL; # der skal bare stå et eller andet :-)
			} elseif ((!$kdo[$x] || strstr($b_submit, 'Kred')) && (!$folgevare[$x] || $folgevare[$x] >= 0)) {

				$svar = opret_ordrelinje(
					$id,
					"$vare_id[$x]",
					"$vareNr",
					"$tmp",
					"$beskrivelse[$x]",
					"$pris[$x]",
					"$rabat[$x]",
					"$procent[$x]",
					"$art",
					"$momsfri[$x]",
					"$posnr[$x]",
					"$tmp2",
					"",
					"",
					"$rabatart[$x]",
					"1",
					$saet[$x],
					$fast_db[$x],
					$lev_varenr[$x],
					$lager[$x],
					__LINE__
				);

				if (!is_numeric($svar)) print "<BODY onLoad=\"javascript:alert('$svar')\">";
				elseif ($vare_id[$x] && ($folgevare[$x] || $projekt[$x] || $fast_db[$x])) {
					$r = db_fetch_array(db_select("select max(id) as id from ordrelinjer where ordre_id='$id' and vare_id = '$vare_id[$x]'", __FILE__ . " linje " . __LINE__));
					if ($r['id']) {
						if ($fast_db[$x]) db_modify("update ordrelinjer set fast_db = '$fast_db[$x]' where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
						if ($folgevare[$x]) db_modify("update ordrelinjer set folgevare='$folgevare[$x]' where id = '$r[id]'", __FILE__ . " linje " . __LINE__);
						if ($projekt[$x])  db_modify("update ordrelinjer set projekt='$projekt[$x]' where id = '$r[id]'", __FILE__ . " linje " . __LINE__); #20130816
						if ($samlevare[$x])  db_modify("update ordrelinjer set samlevare='$samlevare[$x]' where id = '$r[id]'", __FILE__ . " linje " . __LINE__); #20130816
					}
				}
			}
		} else {
			$qtxt = "insert into ordrelinjer (ordre_id,posnr,beskrivelse) values ('$id','$posnr_ny[$x]','$beskrivelse[$x]')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}
	#xit;
}
if ($b_submit == 'Kopier') alert('Ordre kopieret');
##########################UDSKRIFT#################################

if ((strstr($b_submit, "Udskriv")) || (strstr($b_submit, "Send"))) {
	$lagervarer = if_isset($_POST['lagervarer']);
	if ($status >= 3) {
		$temp = "aktura";
		$formular = 4;
		$ps_fil = "formularprint.php";
	} elseif ($status >= 1) {
		if ($udskriv_til == 'historik') {
			$temp = "rdrebek";
			$formular = 2;
			$ps_fil = "formularprint.php";
		} else {
			if (db_fetch_array(db_select("select lev_nr from batch_salg where ordre_id=$id and lev_nr=1", __FILE__ . " linje " . __LINE__))) {
				$formular = 3;
				$ps_fil = "udskriftsvalg.php";
			} elseif (db_fetch_array(db_select("select leveres from ordrelinjer where ordre_id=$id and leveres>0", __FILE__ . " linje " . __LINE__))) {
				$formular = 9;
				$ps_fil = "udskriftsvalg.php";
			} else {
				$temp = "rdrebek";
				$formular = 2;
				$ps_fil = "formularprint.php";
			}
		}
	} else {
		$temp = "ilbud";
		$formular = 1;
		$ps_fil = "formularprint.php";
	}
	if ($udskriv_til == "oioubl" && $status >= 3) {
		if ($art == "DO") $oioubl = 'faktura';
		else $oioubl = 'kreditnota';
		if ($popup) print "<BODY onLoad=\"JavaScript:window.open('oioubl_dok.php?id=$id&doktype=$oioubl' ,'' ,'$jsvars');\">\n";
		else print "<meta http-equiv=\"refresh\" content=\"0;URL=oioubl_dok.php?id=$id&doktype=$oioubl\">\n";
	} elseif ($udskriv_til == "edifakt") {
		if ($art == "DO") $oioubl = 'faktura';
		else $oioxml = 'kreditnota';
		if ($popup) print "<BODY onLoad=\"JavaScript:window.open('oioxml_dok.php?id=$id&doktype=$oioxml' ,'' ,'$jsvars');\">\n";
		else print "<meta http-equiv=\"refresh\" content=\"0;URL=oioxml_dok.php?id=$id&doktype=$oioxml\">\n";
	} elseif (strstr($udskriv_til, 'PBS')) {
		include("pbsfakt.php");
		pbsfakt($id);
		// Check if setting is enabled to automatically send email for PBS invoices
		$qtxt = "select var_value from settings where var_name = 'pbs_auto_email' and var_grp = 'invoice_settings'";
		$r_setting = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if ($r_setting && $r_setting['var_value'] == 'on') {
			// Get order information
			$r = db_fetch_array(db_select("select email, status, art from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
			if ($r['email'] && $r['status'] >= 3 && $r['art'] == 'DO') {
				// Automatically send invoice as email
				$mail_fakt = 'on';
				$udskriv_til = 'email';
				// Redirect to print invoice as email
				if ($popup) {
					print "<BODY onLoad=\"JavaScript:window.open('formularprint.php?id=$id&formular=4&udskriv_til=email&lagervarer=$lagervarer' ,'' ,'$jsvars');\">\n";
				} else {
					print "<meta http-equiv=\"refresh\" content=\"0;URL=formularprint.php?id=$id&formular=4&udskriv_til=email&lagervarer=$lagervarer\">\n";
				}
			}
		}
	} elseif ($udskriv_til == "Digitalt" && $status >= 3 && $art == "DO") {
		$query = db_select("SELECT * FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
		if (db_num_rows($query) <= 0) {
			?>
			<script>
				if (confirm('Ved at sende fakture digitalt, vil du blive oprettet i nemhandel') == true)
					window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank')
			</script>
			<?php
		} else {
			$query = db_select("SELECT digital_status FROM ordrer WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
			$row = db_fetch_array($query);
			$digital_status = $row['digital_status'];
			if ($digital_status == "Sent") {
			?>
				<script>
					if (confirm('fakturen er allerede sendt digitalt vil du sende igen?') == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank');
				</script>
			<?php
			} elseif ($digital_status == "SendFailed") {
			?>
				<script>
					if (confirm(<?php echo json_encode(findtekst('5160|Sidste digitale afsendelse af dette dokument fejlede. EasyUBL kan alligevel have modtaget det - kontrollér status hos EasyUBL før du sender igen. Send igen?', $sprog_id), JSON_UNESCAPED_UNICODE); ?>) == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank');
				</script>
			<?php
			} else {
			?>
				<script>
					window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank')
				</script>
			<?php
			}
		}
	} elseif ($udskriv_til == "Digitalt" && $art == "DO" && ($status == 2 || $status == 1)) {
		$query = db_select("SELECT * FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
		if (db_num_rows($query) <= 0) {
			?>
			<script>
				if (confirm('Ved at sende fakture digitalt, vil du blive oprettet i nemhandel') == true)
					window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank')
			</script>
			<?php
		} else {
			$query = db_select("SELECT digital_status FROM ordrer WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
			$row = db_fetch_array($query);
			$digital_status = $row['digital_status'];
			if ($digital_status == "Sent") {
			?>
				<script>
					if (confirm('fakturen er allerede sendt digitalt vil du sende igen?') == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank');
				</script>
			<?php
			} elseif ($digital_status == "SendFailed") {
			?>
				<script>
					if (confirm(<?php echo json_encode(findtekst('5160|Sidste digitale afsendelse af dette dokument fejlede. EasyUBL kan alligevel have modtaget det - kontrollér status hos EasyUBL før du sender igen. Send igen?', $sprog_id), JSON_UNESCAPED_UNICODE); ?>) == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank');
				</script>
			<?php
			} else {
			?>
				<script>
					window.open('peppol.php?id=<?php echo $id; ?>&type=invoice', '_blank')
				</script>
			<?php
			}
		}
	} elseif ($udskriv_til == "Digitalt" && $art == "DK" && $status >= 3) {
		$query = db_select("SELECT * FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
		if (db_num_rows($query) <= 0) {
			?>
			<script>
				if (confirm("ved at sende faktura/kreditnote digitalt, vil du blive oprettet i nemhandel") == true)
					window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank')
			</script>
			<?php
		} else {
			$query = db_select("SELECT digital_status FROM ordrer WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
			$row = db_fetch_array($query);
			$digital_status = $row['digital_status'];
			if ($digital_status == "Sent") {
			?>
				<script>
					if (confirm('kreditnotaen er allerede sendt digitalt vil du sende igen?') == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank');
				</script>
			<?php
			} elseif ($digital_status == "SendFailed") {
			?>
				<script>
					if (confirm(<?php echo json_encode(findtekst('5160|Sidste digitale afsendelse af dette dokument fejlede. EasyUBL kan alligevel have modtaget det - kontrollér status hos EasyUBL før du sender igen. Send igen?', $sprog_id), JSON_UNESCAPED_UNICODE); ?>) == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank');
				</script>
			<?php
			} else {
			?>
				<script>
					window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank')
				</script>
			<?php
			}
		}
	} elseif ($udskriv_til == "Digitalt" && $art == "DK" && $status <= 2) {
		$query = db_select("SELECT * FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
		if (db_num_rows($query) <= 0) {
			?>
			<script>
				if (confirm("ved at sende faktura/kreditnote digitalt, vil du blive oprettet i nemhandel") == true)
					window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank')
			</script>
			<?php
		} else {
			$query = db_select("SELECT digital_status FROM ordrer WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
			$row = db_fetch_array($query);
			$digital_status = $row['digital_status'];
			if ($digital_status == "Sent") {
			?>
				<script>
					if (confirm('kreditnotaen er allerede sendt digitalt vil du sende igen?') == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank');
				</script>
			<?php
			} elseif ($digital_status == "SendFailed") {
			?>
				<script>
					if (confirm(<?php echo json_encode(findtekst('5160|Sidste digitale afsendelse af dette dokument fejlede. EasyUBL kan alligevel have modtaget det - kontrollér status hos EasyUBL før du sender igen. Send igen?', $sprog_id), JSON_UNESCAPED_UNICODE); ?>) == true)
						window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank');
				</script>
			<?php
			} else {
			?>
				<script>
					window.open('peppol.php?id=<?php echo $id; ?>&type=creditnote', '_blank')
				</script>
			<?php
			}
		}
	} else {
		$oioxml = '';
		$oioubl = '';
		$edifakt = '';
		#    if ($udskriv_til!='historik') $udskriv_til='';
		if ($popup) print "<BODY onLoad=\"JavaScript:window.open('$ps_fil?id=$id&formular=$formular&udskriv_til=$udskriv_til&lagervarer=$lagervarer' ,'' ,',statusbar=no,menubar=no,titlebar=no,toolbar=no,scrollbars=yes,location=1');\">\n";
		else {
			$printReturside = urlencode("../debitor/ordre.php?id=$id" . ($returside ? "&returside=" . urlencode($returside) : ""));
			print "<meta http-equiv=\"refresh\" content=\"0;URL=$ps_fil?id=$id&formular=$formular&udskriv_til=$udskriv_til&lagervarer=$lagervarer&returside=$printReturside\">\n";
		}
	}
}
##########################OPSLAG###Angiv#############################
#+++++++++++++++++++++++++++++++++
$formData = $_POST;
$queryString = http_build_query($formData);
$href = "ordre.php?";
$Urlc = $href . $queryString;
#global $db;echo __LINE__.'URL;;;'.$Urlc;
$directory = "temp/$db";  // Directory path
$priceListUrl = "$directory/pricelisturl.txt";
$option = NULL;
// Ensure the directory exists
if (!is_dir($directory)) {
	if (!mkdir($directory, 0777, true) && !is_dir($directory)) {
		echo "Error: Could not create the directory.";
		exit;
	}
}

// Read or create the file and check if empty
if (!file_exists($priceListUrl)) {
	file_put_contents($priceListUrl, $Urlc);
}
$fileContents = file_get_contents($priceListUrl);

$lookUpValue = '';  // Default to empty if 'lookUp' is not found
$priceLL = '';      // Default to empty if 'pricelist' is not found

if (preg_match('/[?&]lookUp=([^&]*)/', $fileContents, $matches)) {
	$lookUpValue = $matches[1];
}

if (preg_match('/[?&]pricelist=([^&]*)/', $fileContents, $matches)) {
	$priceLL = $matches[1];
}

if ((empty($lookUpValue) && strpos($fileContents, 'lookUp') === false) ||
	(empty($priceLL) && strpos($fileContents, 'pricelist') === false) ||
	strpos($fileContents, 'kontonr=') !== false || strpos($fileContents, 'vare0=') == false
) {
	$priceL = "&pricelist=pricelist";
	if (isset($formData)) {
		if (strpos($fileContents, 'kontonr=') !== false) {
			$newContent = $Urlc . $priceL;
			file_put_contents($priceListUrl, $newContent);
		} elseif (strpos($fileContents, 'vare0=') !== false) {
			$newContent = $Urlc . $priceL;
			file_put_contents($priceListUrl, $newContent);
		} else {
			$newContent = $Urlc . $priceL;
			file_put_contents($priceListUrl, $newContent);
			# echo __LINE__.'in ordre...';

		}
	}
}

$Urlc = file_get_contents($priceListUrl);
if ($Urlc === false || empty(trim($Urlc))) {
	echo "Error: Could not read URL from file or file is empty.";
	exit;
}

$originalUrl = $Urlc;
if (!filter_var($Urlc, FILTER_VALIDATE_URL)) {
	if (strpos($Urlc, 'https://') !== 0) {
		// Add 'https://' to $Urlc only if it doesn't already start with it
		$Urlc = 'https://' . $Urlc;
	}
}

$parsedUrl = parse_url($Urlc);
if (isset($parsedUrl['query']) && !empty($parsedUrl['query'])) {
	parse_str($parsedUrl['query'], $queryParams);
} else {
	file_put_contents('test1.txt', 'Error: URL does not contain a query string.', FILE_APPEND);
}

$queryParamA = !empty($_POST['pricelist']) ? $_POST : $_GET;


$Urlc = $originalUrl;
// Now use the $queryParams to set the variables
if (isset($_GET['fokus']) && ($_GET['fokus'] == 'vare0')) {
	$queryParams = $_GET; // Use GET values when 'vare0' is set.
}
if (isset($queryParams['lookUp']) && isset($queryParamA['lookUp']) && isset($queryParamA['pricelist'])) {
	// if ( isset($queryParams['lookUp']) && isset($_GET['lookUp']) && isset($_GET['pricelist'])) {
	if (if_isset($queryParams, NULL, 'ordrenr')) $ordrenr = $queryParams['ordrenr'];
	if (if_isset($queryParams, NULL, 'status')) $status = $queryParams['status'];
	if (if_isset($queryParams, NULL, 'id')) $id = $queryParams['id'];
	if (if_isset($queryParams, NULL, 'art')) $art = $queryParams['art'];
	if (if_isset($queryParams, NULL, 'kred_ord_id')) $kred_ord_id = $queryParams['kred_ord_id'];
	if (if_isset($queryParams, NULL, 'konto_id')) $kred_ord_id = $queryParams['konto_id'];
	if (if_isset($queryParams, NULL, 'sag_id')) $sag_id = $queryParams['sag_id'];
	if (if_isset($queryParams, NULL, 'afd_lager')) $afd_lager = $queryParams['afd_lager'];
	if (if_isset($queryParams, NULL, 'kontonr')) $kontonr = $queryParams['kontonr'];
	if (if_isset($queryParams, NULL, 'firmanavn')) $firmanavn = $queryParams['firmanavn'];
	if (if_isset($queryParams, NULL, 'addr1')) $addr1 = $queryParams['addr1'];
	if (if_isset($queryParams, NULL, 'addr2')) $addr2 = $queryParams['addr2'];
	if (if_isset($queryParams, NULL, 'postnr')) $postnr = $queryParams['postnr'];
	if (if_isset($queryParams, NULL, 'bynavn')) $bynavn = $queryParams['bynavn'];
	if (if_isset($queryParams, NULL, 'land')) $land = $queryParams['land'];
	if (if_isset($queryParams, NULL, 'kontakt')) $kontakt = $queryParams['kontakt'];
	if (if_isset($queryParams, NULL, 'kundeordnr')) $kundeordnr = $queryParams['kundeordnr'];
	if (if_isset($queryParams, NULL, 'cvrnr')) $cvrnr = $queryParams['cvrnr'];
	if (if_isset($queryParams, NULL, 'ean')) $ean = $queryParams['ean'];
	if (if_isset($queryParams, NULL, 'phone')) $phone = $queryParams['phone'];
	if (if_isset($queryParams, NULL, 'institution')) $institution = $queryParams['institution'];
	if (if_isset($queryParams, NULL, 'email')) $email = $queryParams['email'];
	if (if_isset($queryParams, NULL, 'udskriv_til')) $udskriv_til = $queryParams['udskriv_til'];
	if (if_isset($queryParams, NULL, 'momssats')) $momssats = $queryParams['momssats'];
	if (if_isset($queryParams, NULL, 'mail_bilag')) $mail_bilag = $queryParams['mail_bilag'];
	if (if_isset($queryParams, NULL, 'ordredato')) $ordredato = $queryParams['ordredato'];
	if (if_isset($queryParams, NULL, 'betalingsbet')) $betalingsbet = $queryParams['betalingsbet'];
	if (if_isset($queryParams, NULL, 'betalingsdage')) $betalingsdage = $queryParams['betalingsdage'];
	if (if_isset($queryParams, NULL, 'ny_valuta')) $ny_valuta = $queryParams['ny_valuta'];
	if (if_isset($queryParams, NULL, 'ref')) $ref = $queryParams['ref'];
	if (if_isset($queryParams, NULL, 'felt_1')) $felt_1 = $queryParams['felt_1'];
	if (if_isset($queryParams, NULL, 'felt_2')) $felt_2 = $queryParams['felt_2'];
	if (if_isset($queryParams, NULL, 'felt_3')) $felt_3 = $queryParams['felt_3'];
	if (if_isset($queryParams, NULL, 'felt_4')) $felt_4 = $queryParams['felt_4'];
	if (if_isset($queryParams, NULL, 'felt_5')) $felt_5 = $queryParams['felt_5'];
	if (if_isset($queryParams, NULL, 'lev_navn')) $lev_navn = $queryParams['lev_navn'];
	if (if_isset($queryParams, NULL, 'lev_addr1')) $lev_addr1 = $queryParams['lev_addr1'];
	if (if_isset($queryParams, NULL, 'lev_addr2')) $lev_addr2 = $queryParams['lev_addr2'];
	if (if_isset($queryParams, NULL, 'lev_postnr')) $lev_postnr = $queryParams['lev_postnr'];
	if (if_isset($queryParams, NULL, 'lev_bynavn')) $lev_bynavn = $queryParams['lev_bynavn'];
	if (if_isset($queryParams, NULL, 'lev_kontakt')) $lev_kontakt = $queryParams['lev_kontakt'];
	if (if_isset($queryParams, NULL, 'linjeantal')) $linjeantal = $queryParams['linjeantal'];
	if (if_isset($queryParams, NULL, 'lagervarer')) $lagervarer = $queryParams['lagervarer'];
	if (if_isset($queryParams, NULL, 'fokus')) $fokus = $queryParams['fokus'];
	if (if_isset($queryParams, NULL, 'orderNoteText')) $orderNoteText = $queryParams['orderNoteText'];
	if (if_isset($queryParams, NULL, 'valutakurs')) $valutakurs = $queryParams['valutakurs'];
	if (if_isset($queryParams, NULL, 'option')) $option = $queryParams['option'];
	if (isset($queryParams['lookUp']) && ($queryParams['lookUp'] == 'Lookup') || $queryParams['lookUp'] == 'Opslag') {
		$b_submit = 'Opslag';
	}
}

#+++++++++++++++++++++++++++++
/*
$swap_account = if_isset($_GET['swap_account']);
if ($swap_account) {
	$art=if_isset($_GET['art']);
	$id=if_isset($_GET['id']);
	$fokus='kontonr';
	$b_submit='Opslag';
}
*/

if ($swap_account || strstr($b_submit, 'Opslag') || strstr($b_submit, 'Gem') && (!$id)) {
	
	if (!$id && ($fokus == 'kontakt' || $fokus == 'kontonr' || $fokus == 'firmanavn' || $fokus == 'addr1' || $fokus == 'addr2' || $fokus == 'postnr' || $fokus == 'bynavn' || $fokus == 'land' || $fokus == 'cvrnr' || $fokus == 'ean' || $fokus == 'betalingsdage')) {
		// Check if a numeric account number was entered that doesn't exist - redirect to create new customer
		if ($fokus == 'kontonr' && $kontonr && is_numeric($kontonr)) {
			$qtxt_check = "select id from adresser where art='D' and kontonr='" . db_escape_string($kontonr) . "' ";
			$qtxt_check2 = "select id from adresser where art='D' and tlf='" . db_escape_string($kontonr) . "' ";
			if ($r_check = db_fetch_array(db_select($qtxt_check, __FILE__ . " linje " . __LINE__))) {
				// Account exists - redirect to order with this customer
				print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?fokus=kontonr&id=$id&konto_id=$r_check[id]\">\n";
				exit;
			} elseif ($r_check = db_fetch_array(db_select($qtxt_check2, __FILE__ . " linje " . __LINE__))) {
				// Phone number exists - redirect to order with this customer
				print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?fokus=kontonr&id=$id&konto_id=$r_check[id]\">\n";
				exit;
			} else {
				// SD-338: Account number does not exist - go to kontoopslag to show create customer form
				kontoopslag($art, $sort, $fokus, $id, $kontonr, $firmanavn, $addr1, $addr2, $postnr, $bynavn, $land, $kontakt, $email, $cvrnr, $ean, $betalingsbet, $betalingsdage);
				exit;
			}
		}
		kontoopslag($art, $sort, $fokus, $id, $kontonr, $firmanavn, $addr1, $addr2, $postnr, $bynavn, $land, $kontakt, $email, $cvrnr, $ean, $betalingsbet, $betalingsdage);
	} elseif ((strstr($fokus, 'kontonr')) && (!$status || $hurtigfakt || $swap_account)) {
		kontoopslag($art, $sort, $fokus, $id, '', '', '', '', '', '', '', '', '', '', '', '', '');
		// }elseif(!$hurtigfakt){
	} elseif ((strstr($fokus, 'kontonr')) && ($status >= 1 && $status <= 3) && $art == 'DO') {
		kontoopslag($art, $sort, $fokus, $id, '', '', '', '', '', '', '', '', '', '', '', '', '');
		// echo "<script>
		// 		alert('At least quick invoice is required Go to: System->Settings->Miscellaneous->Order related choices->Use fast invoices');
		// 		window.location.href = '" . ($_SERVER['HTTP_REFERER'] ?? 'index.php') . "';
		// 	</script>";
		// 	exit;
	} else {
		error_log("sortxxxxxxxxxxx: $sort...........fokus: $fokus and artmmmmmmmmm: $art, id: $id, status: $status");
	}

	if ((strstr($fokus, 'lev_navn')) && ($id)) kontoopslag("$art", "$sort", "$fokus", "$id", "$lev_navn", '', '', '', '', '');
	$q = db_select("select box2 from grupper where art = 'PL' AND box12='Yes'", __FILE__ . " linje " . __LINE__);
	if ($s = db_fetch_array($q)) {
		$option = if_isset($option, NULL) . ':' . $s[0];
	}

	if ((strstr($fokus, 'vare')) && ($art != 'DK')) {
		// Redirect to new grid-based product lookup page
		$find_param = urlencode((string) ($_POST['vare0'] ?? $varenr[0] ?? ''));
		$find_encoding = isset($_POST['vare0']) ? 'browser' : 'database';
		$bordnr_param = isset($bordnr) ? "&bordnr=$bordnr" : "";
		$url = "productLookup.php?id=$id&art=$art&sort=$sort&fokus=varenr&vis_kost=$vis_kost&ref=" . urlencode($ref) . "&find_encoding=$find_encoding&find=$find_param$bordnr_param";
		if (isset($afd_lager)) $url .= "&lager=$afd_lager";
		header("Location: $url");
		exit;
	}
	if (strstr($fokus, 'besk') && $beskrivelse[0] && $art != 'DK') {
		// Redirect to new grid-based product lookup page
		$find_param = urlencode((string) ($_POST['beskrivelse0'] ?? $beskrivelse[0]));
		$find_encoding = isset($_POST['beskrivelse0']) ? 'browser' : 'database';
		$bordnr_param = isset($bordnr) ? "&bordnr=$bordnr" : "";
		$url = "productLookup.php?id=$id&art=$art&sort=$sort&fokus=beskrivelse&vis_kost=$vis_kost&ref=" . urlencode($ref) . "&find_encoding=$find_encoding&find=$find_param$bordnr_param";
		if (isset($afd_lager)) $url .= "&lager=$afd_lager";
		header("Location: $url");
		exit;
	}
	if (strstr($fokus, 'besk')) tekstopslag($sort, $id);
	if ((strstr($fokus, 'kontakt')) && ($id)) ansatopslag($sort, $fokus, $id, $vis, $kontakt);
} elseif ($b_submit && !$kontonr && $id) {
	kontoopslag($art, $sort, $fokus, $id, $kontonr, $firmanavn, $addr1, $addr2, $postnr, $bynavn, $land, $kontakt, $email, $cvrnr, $ean, $betalingsbet, $betalingsdage);
	exit;
}

########################## del_ordre  - SKAL VAERE PLACERET FØR "FAKTURER" ################################
if ($b_submit == 'del_ordre') {
	$sum = 0;
	$moms = 0;
	$ny_sum = 0;
	$ny_moms = 0;
	transaktion("begin");
	$r = db_fetch_array(db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__)); #20210312
	$qtxt = "insert into ordrer ";
	$qtxt .= "(ordrenr,konto_id,kontonr,firmanavn,addr1,addr2,postnr,bynavn,land,kontakt,kundeordnr,";
	$qtxt .= "betalingsdage,betalingsbet,cvrnr,ean,institution,notes,art,ordredate,momssats,tidspkt,ref,hvem,performed_by,status,";
	$qtxt .= "lev_navn,lev_addr1,lev_addr2,lev_postnr,lev_bynavn,lev_kontakt,valuta,projekt,sprog,email,mail_fakt,";
	$qtxt .= "phone,pbs,afd,restordre,omvbet,felt_1,felt_2,felt_3,felt_4,felt_5) ";
	$qtxt .= "values ";
	$qtxt .= "('$r[ordrenr]','$r[konto_id]','$r[kontonr]','" . db_escape_string($r['firmanavn']) . "',";
	$qtxt .= "'" . db_escape_string($r['addr1']) . "','" . db_escape_string($r['addr2']) . "',";
	$qtxt .= "'" . db_escape_string($r['postnr']) . "','" . db_escape_string($r['bynavn']) . "',";
	$qtxt .= "'" . db_escape_string($r['land']) . "','" . db_escape_string($r['kontakt']) . "',";
	$qtxt .= "'" . db_escape_string($r['kundeordnr']) . "','$r[betalingsdage]','$r[betalingsbet]',";
	$qtxt .= "'" . db_escape_string($r['cvrnr']) . "','" . db_escape_string($r['ean']) . "',";
	$qtxt .= "'" . db_escape_string($r['institution']) . "','" . db_escape_string($r['notes']) . "','$r[art]',";
	$qtxt .= "'$r[ordredate]','$r[momssats]','$r[tidspkt]','" . db_escape_string($r['ref']) . "','" . db_escape_string((string) $r['hvem']) . "','" . db_escape_string((string) ifset($r, 'performed_by')) . "','$r[status]',";
	$qtxt .= "'" . db_escape_string($r['lev_navn']) . "','" . db_escape_string($r['lev_addr1']) . "',";
	$qtxt .= "'" . db_escape_string($r['lev_addr2']) . "','" . db_escape_string($r['lev_postnr']) . "',";
	$qtxt .= "'" . db_escape_string($r['lev_bynavn']) . "','" . db_escape_string($r['lev_kontakt']) . "',";
	$qtxt .= "'$r[valuta]','$r[projekt]','" . db_escape_string($r['sprog']) . "',";
	$qtxt .= "'" . db_escape_string($r['email']) . "','$r[mail_fakt]','$r[phone]','$r[pbs]','$r[afd]','1','$r[omvbet]',";
	$qtxt .= "'" . db_escape_string($r['felt_1']) . "','" . db_escape_string($r['felt_2']) . "',";
	$qtxt .= "'" . db_escape_string($r['felt_3']) . "','" . db_escape_string($r['felt_4']) . "',";
	$qtxt .= "'" . db_escape_string($r['felt_5']) . "')";
	$r = db_fetch_array(db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__)); #20210312
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	$q = db_select("select id from ordrer where ordrenr=$ordrenr and art='$art' and tidspkt='$tidspkt' order by id desc", __FILE__ . " linje " . __LINE__);
	if ($r = db_fetch_array($q)) $ny_id = $r['id'];
	for ($x = 1; $x <= $linjeantal; $x++) {
		if ($vare_id[$x]) {
			#        if ($r1=db_fetch_array(db_select("select gruppe from varer where id = '$vare_id[$x]'"))) {
			#          if ($r2=db_fetch_array(db_select("select box7 from grupper where art = 'VG' and kodenr = '$r1[gruppe]'"))) {$momsfri[$x] = $r2['box7'];}
			#        }
			$r3 = db_fetch_array(db_select("select momsfri,leveret,samlevare,kostpris,rabatart,omvbet from ordrelinjer where id = '$linje_id[$x]'", __FILE__ . " linje " . __LINE__));
			$ny_antal = $antal[$x] - $r3['leveret'];
			$antal[$x] = $r3['leveret'];
			// the unit price after discount and procent, as momsupdat() counts it
			if ($r3['rabatart'] == 'amount') $nettopris = $pris[$x] - $rabat[$x];
			else $nettopris = $pris[$x] - $pris[$x] * $rabat[$x] / 100;
			$nettopris *= $procent[$x] / 100;
			$sum = $sum + $antal[$x] * $nettopris;
			$ny_sum = $ny_sum + $ny_antal * $nettopris;
			if ($r3['momsfri'] != 'on' && !$r3['omvbet']) {
				$moms = $moms + $antal[$x] * $nettopris / 100 * $momssats;
				$ny_moms = $ny_moms + $ny_antal * $nettopris / 100 * $momssats;
			}
			if ($ny_antal) {
				if ($antal[$x]) {
					$qtxt = "insert into ordrelinjer ";
					$qtxt .= "(ordre_id,posnr,varenr,vare_id,beskrivelse,enhed,antal,pris,kostpris,rabat,rabatart,procent,";
					$qtxt .= "lev_varenr,serienr,kred_linje_id,momsfri,omvbet,samlevare,projekt) ";
					$qtxt .= "values ";
					$qtxt .= "('$ny_id','$posnr_ny[$x]','$varenr[$x]','$vare_id[$x]','$beskrivelse[$x]','$enhed[$x]',";
					$qtxt .= "$ny_antal,'$pris[$x]','$kostpris[$x]','$rabat[$x]','" . db_escape_string($r3['rabatart']) . "','$procent[$x]',";
					$qtxt .= "'$lev_varenr[$x]','$serienr[$x]','$linje_id[$x]','$momsfri[$x]','" . db_escape_string($r3['omvbet']) . "',";
					$qtxt .= "'$r3[samlevare]','$projekt[$x]')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					$ny_linje = db_fetch_array(db_select("select id from ordrelinjer where ordre_id='$ny_id' order by id desc limit 1", __FILE__ . " linje " . __LINE__));
					if ($ny_linje['id'] && $serienr[$x]) {
						db_modify("update serienr set salgslinje_id='$ny_linje[id]' where salgslinje_id='$linje_id[$x]' and batch_salg_id=0", __FILE__ . " linje " . __LINE__);
					}
					$qtxt = "update ordrelinjer set antal='$antal[$x]' where id=$linje_id[$x]";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
				} else {
					db_modify("update ordrelinjer set ordre_id='$ny_id' where id=$linje_id[$x]", __FILE__ . " linje " . __LINE__);
				}
			}
		} else db_modify("insert into ordrelinjer (ordre_id,posnr,beskrivelse) values ('$ny_id','$posnr_ny[$x]','$beskrivelse[$x]')", __FILE__ . " linje " . __LINE__);
	}
	db_modify("update ordrer set sum = '$sum',moms = '$moms',status='2' where id='$id'", __FILE__ . " linje " . __LINE__);
	db_modify("update ordrer set sum = '$ny_sum',moms = '$ny_moms',hvem = '',tidspkt= '' where id='$ny_id'", __FILE__ . " linje " . __LINE__);

	#exit;
	$alert = findtekst('1845|Der er oprettet en ny ordre med samme ordrenr', $sprog_id);
	print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
	#$b_submit='doInvoice';
	transaktion("commit");
}
########################## FAKTURER   - SKAL VAERE PLACERET EFTER "del_ordre" ################################
if ($b_submit == 'doInvoice' && $status < 3) {
	if (!$fakturadate) {
		$fakturadate = default_invoice_date($id);
		db_modify("update ordrer set fakturadate='$fakturadate' where id = '$id'", __FILE__ . " linje " . __LINE__);
	}
	if ($udskriv_til == "oioubl") {
		if ($art == "DO") $oioubl = 'faktura';
		else $oioubl = 'kreditnota';
	} else $oioubl = NULL;
	if ($udskriv_til == "Digitalt") {
		if ($art == "DO") $digital = 'faktura';
		else $digital = 'kreditnota';
	} else $digital = NULL;
	if ($hurtigfakt == 'on') {
		#20150424
		$alert = findtekst('1846|Du kan ikke fakturere uden ordrelinjer', $sprog_id);
		$qtxt = "select count(id) as linjeantal from ordrelinjer ";
		$qtxt .= "where ordre_id = '$id' and posnr >= '0'"; #20240703
		$row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (!$row['linjeantal']) {
			print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
		} elseif ($row['linjeantal'] >= $linjeantal) { #20130506
			for ($x = 1; $x <= $linjeantal; $x++) {
				$tmp = $linje_id[$x] * -1;
				if ($linje_id[$x] && $leveres[$x] && $folgevare[$x] > 0 && !in_array($tmp, $folgevare)) {
					if ($r = db_fetch_array(db_select("select varenr from varer where id = '$folgevare[$x]'", __FILE__ . " linje " . __LINE__))) {
						opret_ordrelinje("$id", "$folgevare[$x]", "$r[varenr]", "$antal[$x]", "", "", "", "100", "$art", "$momsfri[0]", "$posnr_ny[$x]", "0", "$incl_moms", "$kdo[$x]", "", "$kopi", "0", "", "", $lager[$x], __LINE__); #2021116
						$r = db_fetch_array(db_select("select max(id) as id from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__));
						db_modify("update ordrelinjer set leveres='$leveres[$x]',folgevare='$tmp' where id='$r[id]'", __FILE__ . " linje " . __LINE__);
					}
				}
			}
			print "<meta http-equiv=\"refresh\" content=\"0;URL=levering.php?id=$id&hurtigfakt=on&mail_fakt=&pbs=$pbs&oioubl=$oioubl\">\n";
		}
	} elseif ($bogfor != 0) {
		$query = db_select("select * from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__);
		if (!$row = db_fetch_array($query)) print "Du kan ikke fakturere uden ordrelinjer";
		else {
			print "<meta http-equiv=\"refresh\" content=\"0;URL=bogfor.php?id=$id&mail_fakt=$mail_fakt&pbs=$pbs&digital=$digital&oioubl=$oioubl\">\n";
		}
	}
}
################### NEGATIVE LEVERES (subtract from delivered) ####
// 20260304 When user enters negative leveres on a fully-delivered order and clicks Gem,
// trigger the delivery flow to adjust batch_salg records and leveret.
/*
if ($b_submit == 'Gem' && $bogfor != 0 && $status < 3 && $id) {
	$q_neg = db_select("select id from ordrelinjer where ordre_id = '$id' and leveres < 0", __FILE__ . " linje " . __LINE__);
	if (db_fetch_array($q_neg)) {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=levering.php?id=$id\">\n";
		exit;
	}
}
*/
############################ LEVER ################################

if (strstr($b_submit, 'Lev') && $bogfor != 0 && $status < 3) {
	$x = 0;
	/*
		$q=db_select("select * from ordrelinjer where ordre_id = '$id' order by posnr,id",__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$x++;
			$antal[$x]      = $r['antal'];
			$leveres[$x]    = $r['leveres'];
			$folgevare[$x]  = $r['folgevare'];
			$vare_id[$x]    = $r['vare_id'];
			$saet[$x]       = $r['saet'];
			$fast_db[$x]    = $r['fast_db'];
			$lev_varenr[$x] = $r['lev_varenr'];
		}
	*/
	$q = db_select("select * from ordrelinjer where ordre_id = '$id' order by posnr,id", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$x++;
		$linje_id[$x]   = $r['id'];
		$posnr[$x]      = $r['posnr'];
		$antal[$x]      = $r['antal'];
		$leveres[$x]    = $r['leveres'];
		$folgevare[$x]  = $r['folgevare'];
		$vare_id[$x]    = $r['vare_id'];
		$saet[$x]       = $r['saet'];
		$fast_db[$x]    = $r['fast_db'];
		$lev_varenr[$x] = $r['lev_varenr'];
	}
	$linjeantal = $x;
	for ($x = 1; $x <= $linjeantal; $x++) {
		$tmp = $linje_id[$x] * -1;

		if ($linje_id[$x] && $leveres[$x] && $folgevare[$x] > 0 && !in_array($tmp, $folgevare)) {
			if ($r = db_fetch_array(db_select("select varenr from varer where id = '$folgevare[$x]'", __FILE__ . " linje " . __LINE__))) {
				$svar = opret_ordrelinje("$id", "$folgevare[$x]", "$r[varenr]", "$antal[$x]", "", "", "", "100", "$art", "$momsfri[0]", "$posnr_ny[$x]", "0", "$incl_moms", "", "", "0", $saet[$x], $fast_db[$x], $lev_varenr[$x], $lager[$x], __LINE__);
				$r = db_fetch_array(db_select("select max(id) as id from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__));
				db_modify("update ordrelinjer set leveres='$leveres[$x]',folgevare='$tmp' where id='$r[id]'", __FILE__ . " linje " . __LINE__);
			}
		}
	}
	$alert = findtekst('1847|Du kan ikke levere uden ordrelinjer', $sprog_id);
	if (!$x) print "<BODY onLoad=\"javascript:alert('$alert')\">\n";
	else {
		print "<meta http-equiv=\"refresh\" content=\"0;URL=levering.php?id=$id\">\n";
	}
}
$meta_returside = "<meta http-equiv=\"refresh\" content=\"3600;URL=$returside\">\n"; #20142403-2
//print "<meta http-equiv=\"refresh\" content=\"3600;URL=$returside\">\n";

if ($id && $brugsamletpris && $rabatvare_nr && db_fetch_array(db_select("select lev_varenr from ordrelinjer where ordre_id = '$id' and varenr = '$rabatvare_nr'", __FILE__ . " linje " . __LINE__))) {
	$rvnr = $rabatvare_nr;
	$rvid = $rabatvare_id;
}

if ($status < 3 && $vis_saet && $id) { #20170318
	// Under the order's lock, so the sets are not numbered from positions a save is changing.
	$setsOwnTransaction = empty($db_transaktion_depth);
	if ($setsOwnTransaction) transaktion("begin");
	order_lines_lock($id);
	order_sets_number($id);
	if ($setsOwnTransaction) transaktion("commit");
}
if ($status < 3 && isset($_GET['updateOrderCost']) && $_GET['updateOrderCost']) {
	include('orderIncludes/updateOrderCost.php');
	updateOrderCost('$id');
}

###########################################################################

ordreside($id, $regnskab, $lookupPick);
/**
 * @param array{item_id: int, variant_barcode: string} $lookupPick the item and variant picked in the item lookup (SST-1176)
 */
function ordreside($id, $regnskab, array $lookupPick = array())
{
	#  print "<!--Function ordreside start-->";
	global $afd_lager, $art;
	global $b_submit, $bgcolor, $bgcolor5, $bogfor, $bruger_id, $brugsamletpris, $brugervalg, $brugsamletpris;
	global $baseCurrency, $brugernavn, $bruttosum, $bruttosaetsum;
	global $charset;
	global $db, $db_encode, $db_id, $difkto;
	global $fokus, $fakturadate, $fakturadato;
	global $genfakt, $gls_ctId, $gls_user, $gls_pass, $gls_id;
	global $hurtigfakt;
	global $incl_moms;
	global $lagerantal, $lagernavn, $lagernr, $localPrint;
	global $momssats; // the order's VAT rate, which ordrelinjer() compares each line's rate with
	global $oio, $oioubl, $omkunde, $ordresum;
	global $popup, $isPopupRequest, $procentfakt, $procenttillag, $procentvare;
	global $regnaar, $returside, $rvid, $rvnr;
	global $samlet_pris, $samlet_rabat, $samlet_rabatpct, $showLocalPrint, $sprog_id, $sprog, $svnr, $jsvars;
	global $txt370, $txt283;
	global $varenr, $vis_projekt, $vis_saet; #20150306 varenr
	global $width;
	global $menu;
	global $fast_db;
	global $formularsprog;
	


	if ($menu == 'T') {
		include_once '../includes/top_header.php';
		include_once '../includes/top_menu.php';
	#  } else {
	}

	$dkb = 0; #dækningsbidrag;

	$dbi = $vare_id = array();
	$betalt = $disabled = $dfm_user = $landekode = NULL;
	$mail_bilag = $std_txt_title = $tekst2 = $phone = $temp = $value = $std_txt = NULL;
	$dkprocent = $kobs_ordre_pris = $tekstcolor = $tGrossWeight = 0;
	$leveret = array();
	$beskrivelse[0] = NULL;
	$kobs_ordre_id[0] = $lager[0] = $pris[0] = 0;
	if (!isset($masterprojekt)) $masterprojekt = NULL;

	$id = (int)$id; //ensure Id is numeric first.
	$id *= 1;

	$r = db_fetch_array(db_select("select * from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));

	$sag_id = if_isset($r, NULL, 'sag_id') * 1; #20210719
	if ($sag_id) {
		$returside = urlencode("../sager/sager.php?funktion=vis_sag&amp;sag_id=$sag_id&amp;konto_id=$konto_id");
	}
	// 20261020 ASR A stored CRM returside (set when the order was created from crm.php) wins over the default below;
	//              the general stored-returside read further down only runs after this default is set, so it never applies.
	if (!$returside && !$isPopupRequest && strpos((string) if_isset($r, '', 'returside'), 'crm.php?') === 0) {
		$returside = nav_sanitize_returside(html_entity_decode((string) $r['returside'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
	}
	if (!$returside) {
		if ($isPopupRequest) $returside = "../includes/luk.php?id=$id&tabel=ordrer";
		else $returside = "ordreliste.php";
	}
	$addr1 = $addr2 = NULL;
	$batchvare = $betalingsbet = $betalingsdage = $bynavn = NULL;
	$debitorkort = $dbsum = $dkantal = NULL;
	$cvrnr = $ean = $email = NULL;
	$felt_1 = $felt_2 = $felt_3 = $felt_4 = $felt_5 = $firmanavn = NULL;
	$institution = NULL;
	$kontakt = $kontakt_tlf = $konto_id = $kontonr = $kostsum = $kred_ord_id = $krediteret = $kundeordnr = NULL;
	$land = $levdato = $levdiff = $lev_addr1 = $lev_addr2 = $lev_bynavn = $lev_kontakt = $lev_max = $lev_navn = $lev_postnr = $lev_pbs = $lev_pbs_nr = $linjebg = NULL;
	$mail_fakt = $momssats = $momssum = NULL;
	$oio_fakt = $ordredato = $ordrenr = NULL;
	$pbs_nr = $phone = $postnr = $prev_id = NULL;
	$reserveret = NULL;
	$status = NULL;
	$tlf = $tidl_lev = NULL;
	$udskriv_til = NULL;
	$valutakurs = $vis_lev_addr = $betalings_id = NULL;
	$y = NULL;
	$ko_ant = $momsfri = array();
	if (!$id) $fokus = 'kontonr';
	if ($id) {
		$query = db_select("select * from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		$konto_id = if_isset($row, NULL, 'konto_id') * 1;
		$kontonr = if_isset($row, NULL, 'kontonr');
		$firmanavn = if_isset($row, NULL, 'firmanavn');
		$addr1 = if_isset($row, NULL, 'addr1');
		$addr2 = if_isset($row, NULL, 'addr2');
		$postnr = if_isset($row, NULL, 'postnr');
		$bynavn = if_isset($row, NULL, 'bynavn');
		$land = if_isset($row, NULL, 'land');
		$kontakt = if_isset($row, NULL, 'kontakt');
		$kontakt_tlf = if_isset($row, NULL, 'kontakt_tlf');
		$kundeordnr = if_isset($row, NULL, 'kundeordnr');
		$lev_navn = if_isset($row, NULL, 'lev_navn');
		$lev_addr1 = if_isset($row, NULL, 'lev_addr1');
		$lev_addr2 = if_isset($row, NULL, 'lev_addr2');
		$lev_postnr = if_isset($row, NULL, 'lev_postnr');
		$lev_bynavn = if_isset($row, NULL, 'lev_bynavn');
		$lev_land = if_isset($row, NULL, 'lev_land');
		$lev_kontakt = if_isset($row, NULL, 'lev_kontakt');
		$lev_email = if_isset($row, NULL, 'lev_email');
		$vis_lev_addr = if_isset($row, NULL, 'vis_lev_addr');
		$felt_1 = if_isset($row, NULL, 'felt_1');
		$felt_2 = if_isset($row, NULL, 'felt_2');
		$felt_3 = if_isset($row, NULL, 'felt_3');
		$felt_4 = if_isset($row, NULL, 'felt_4');
		$felt_5 = if_isset($row, NULL, 'felt_5');

		$cvrnr = trim(if_isset($row, NULL, 'cvrnr'));
		$ean = if_isset($row, NULL, 'ean');
		$institution = if_isset($row, NULL, 'institution');
		$email = if_isset($row, NULL, 'email');
		$mail_fakt = if_isset($row, NULL, 'mail_fakt');
		$phone = if_isset($row, NULL, 'phone');
		$udskriv_til = if_isset($row, NULL, 'udskriv_til');
		$mail_bilag = if_isset($row, NULL, 'mail_bilag'); // #20131122 tilføj $mail_bilag til visning
		$betalingsbet = trim(if_isset($row, NULL, 'betalingsbet'));
		$betalingsdage = if_isset($row, NULL, 'betalingsdage');
		$betalings_id = if_isset($row, NULL, 'betalings_id');
		$valuta = if_isset($row, NULL, 'valuta');
		$valutakurs = if_isset($row, NULL, 'valutakurs') * 1;
		if (!$valutakurs) $valutakurs = 100;
		$projekt[0] = if_isset($row, NULL, 'projekt');
		$formularsprog = if_isset($row, 'Dansk', 'sprog');
		$pbs = if_isset($row, NULL, 'pbs');
		$afd = if_isset($row, NULL, 'afd');
		$sum = if_isset($row, NULL, 'sum');
		$moms = if_isset($row, NULL, 'moms');
		$ref = trim(if_isset($row, NULL, 'ref'));
		$performed_by = ifset($row, 'performed_by');
		$fakturanr = if_isset($row, NULL, 'fakturanr');
		$lev_adr = if_isset($row, NULL, 'lev_adr');
		$ordrenr = if_isset($row, NULL, 'ordrenr');
		$kred_ord_id = if_isset($row, NULL, 'kred_ord_id') * 1;
		$restordre = if_isset($row, NULL, 'restordre');
		$digitalStatus = if_isset($row, NULL, 'digital_status');
		$ordredate = if_isset($row, null, 'ordredate') ?? date("y-m-d");
		$opValue = if_isset($_GET, NULL, 'valg');
		if ($opValue !== NULL) {
			file_put_contents("../temp/$db/area$bruger_id.txt", $opValue, LOCK_EX);
		}
		$ordredato = dkdato($ordredate);
		if (if_isset($row, NULL, 'levdate')) {
			$levdato = dkdato(if_isset($row, NULL, 'levdate'));
		}

		if (if_isset($row, NULL, 'fakturadate')) {
			$fakturadate = if_isset($row, NULL, 'fakturadate');
			$fakturadato = dkdato(if_isset($row, NULL, 'fakturadate'));
		}

		// Gls label setup
		if (isset($_REQUEST['gls_go'])) {  // BZ
			db_modify("update ordrer set gls_label = true where id = '$id'", __FILE__ . " linje " . __LINE__);
			$tGrossWeight = $_POST['tGrossWeight'] * 1;
			$qtxt = "select var_name,var_value from settings where var_grp in ('GLS', 'DFM')";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['var_name'] == 'gls_id')   $gls_id   = $r['var_value'];
				if ($r['var_name'] == 'gls_user') $gls_user = $r['var_value'];
				if ($r['var_name'] == 'gls_pass') $gls_pass = $r['var_value'];
				if ($r['var_name'] == 'gls_ctId') $gls_ctId = $r['var_value'];
			}
			gls_label($gls_user, $gls_pass, $gls_id, $gls_ctId, $ordrenr, $kundeordnr, $firmanavn, $addr1, $postnr, $bynavn, $land, $email, $lev_navn, $lev_addr1, $lev_postnr, $lev_bynavn, $lev_land, $kontakt, $tGrossWeight);
		}
		// Fedex label setup
		# 20261217 SST-1083 Only a POST asks Danske Fragtmænd (DFM) for a consignment, and only while the order, locked until
		# the answer is saved, has none: a double click, a refresh or a second tab waits for the first and then asks nothing.
		$dfm_post = ifset($_SERVER, 'REQUEST_METHOD') === 'POST' && isset($_POST['dfm_go']);
		$dfm_has_consignment = false;
		if ($dfm_post) {
			transaktion('begin');
			$dfm_lock = db_fetch_array(db_select("select consignmentid from ordrer where id = '$id' for update", __FILE__ . " linje " . __LINE__));
			$dfm_has_consignment = trim((string) ifset($dfm_lock, 'consignmentid', '')) !== '';
		}
		if ($dfm_post && !$dfm_has_consignment) {
			$tGrossWeight = 1;
			
			// Initialize pickup address variables
			$dfm_pickup_addr = $dfm_pickup_name1 = $dfm_pickup_name2 = NULL;
			$dfm_pickup_street1 = $dfm_pickup_street2 = $dfm_pickup_town = $dfm_pickup_zipcode = NULL;
			
			$qtxt = "select var_name,var_value from settings where var_grp in ('GLS', 'DFM')";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if (!isset($r['var_name'])) continue;
				$var_name = $r['var_name'];
				$var_value = ifset($r, 'var_value');

				switch ($var_name) {
					case 'dfm_id':
						$dfm_id              = $var_value;
						break;
					case 'dfm_user':
						$dfm_user            = $var_value;
						break;
					case 'dfm_pass':
						$dfm_pass            = $var_value;
						break;
					case 'dfm_agree':
						$dfm_agree           = $var_value;
						break;
					case 'dfm_hub':
						$dfm_hub             = $var_value;
						break;
					case 'dfm_ship':
						$dfm_ship            = $var_value;
						break;
					case 'dfm_good':
						$dfm_good            = $var_value;
						break;
					case 'dfm_pay':
						$dfm_pay             = $var_value;
						break;
					case 'dfm_url':
						$dfm_url             = $var_value;
						break;
					case 'dfm_delrem':
						$dfm_delrem          = $var_value;
						break;
					case 'dfm_gooddes':
						$dfm_gooddes         = $var_value;
						break;
					case 'dfm_sercode':
						$dfm_sercode         = $var_value;
						break;
				}
			}
			
			// Fetch pickup address based on selected group_id (new multi-address system)
			$selected_pickup_group = intval(ifset($_POST, 'dfm_pickup_group_id', 0));
			if ($selected_pickup_group > 0) {
				$qtxt = "select var_name, var_value from settings where var_grp='DFM_Pickup' and group_id='$selected_pickup_group'";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					switch ($r['var_name']) {
						case 'dfm_pickup_addr':     $dfm_pickup_addr     = $r['var_value']; break;
						case 'dfm_pickup_name1':    $dfm_pickup_name1    = $r['var_value']; break;
						case 'dfm_pickup_name2':    $dfm_pickup_name2    = $r['var_value']; break;
						case 'dfm_pickup_street1':  $dfm_pickup_street1  = $r['var_value']; break;
						case 'dfm_pickup_street2':  $dfm_pickup_street2  = $r['var_value']; break;
						case 'dfm_pickup_town':     $dfm_pickup_town     = $r['var_value']; break;
						case 'dfm_pickup_zipcode':  $dfm_pickup_zipcode  = $r['var_value']; break;
						// Override global DFM credentials if specific ones exist for this pickup address
						case 'dfm_id':      if (!empty($r['var_value'])) $dfm_id      = $r['var_value']; break;
						case 'dfm_user':    if (!empty($r['var_value'])) $dfm_user    = $r['var_value']; break;
						case 'dfm_pass':    if (!empty($r['var_value'])) $dfm_pass    = $r['var_value']; break;
						case 'dfm_agree':   if (!empty($r['var_value'])) $dfm_agree   = $r['var_value']; break;
						case 'dfm_url':     if (!empty($r['var_value'])) $dfm_url     = $r['var_value']; break;
						case 'dfm_hub':     if (!empty($r['var_value'])) $dfm_hub     = $r['var_value']; break;
						case 'dfm_ship':    if (!empty($r['var_value'])) $dfm_ship    = $r['var_value']; break;
						case 'dfm_good':    if (!empty($r['var_value'])) $dfm_good    = $r['var_value']; break;
						case 'dfm_gooddes': if (!empty($r['var_value'])) $dfm_gooddes = $r['var_value']; break;
						case 'dfm_pay':     if (!empty($r['var_value'])) $dfm_pay     = $r['var_value']; break;
						case 'dfm_sercode': if (!empty($r['var_value'])) $dfm_sercode = $r['var_value']; break;
					}
				}
			} else {
				// Fallback: try to get the first pickup address if no specific one selected
				$qtxt = "select var_name, var_value, group_id from settings where var_grp='DFM_Pickup' order by group_id limit 17"; // Increased limit to grab credentials too potentially
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				$first_gid = null;
				while ($r = db_fetch_array($q)) {
					if ($first_gid === null) $first_gid = $r['group_id'];
					if ($r['group_id'] != $first_gid) break; // Only get first group
					switch ($r['var_name']) {
						case 'dfm_pickup_addr':     $dfm_pickup_addr     = $r['var_value']; break;
						case 'dfm_pickup_name1':    $dfm_pickup_name1    = $r['var_value']; break;
						case 'dfm_pickup_name2':    $dfm_pickup_name2    = $r['var_value']; break;
						case 'dfm_pickup_street1':  $dfm_pickup_street1  = $r['var_value']; break;
						case 'dfm_pickup_street2':  $dfm_pickup_street2  = $r['var_value']; break;
						case 'dfm_pickup_town':     $dfm_pickup_town     = $r['var_value']; break;
						case 'dfm_pickup_zipcode':  $dfm_pickup_zipcode  = $r['var_value']; break;
						// Override global DFM credentials if specific ones exist for this pickup address
						case 'dfm_id':      if (!empty($r['var_value'])) $dfm_id      = $r['var_value']; break;
						case 'dfm_user':    if (!empty($r['var_value'])) $dfm_user    = $r['var_value']; break;
						case 'dfm_pass':    if (!empty($r['var_value'])) $dfm_pass    = $r['var_value']; break;
						case 'dfm_agree':   if (!empty($r['var_value'])) $dfm_agree   = $r['var_value']; break;
						case 'dfm_url':     if (!empty($r['var_value'])) $dfm_url     = $r['var_value']; break;
						case 'dfm_hub':     if (!empty($r['var_value'])) $dfm_hub     = $r['var_value']; break;
						case 'dfm_ship':    if (!empty($r['var_value'])) $dfm_ship    = $r['var_value']; break;
						case 'dfm_good':    if (!empty($r['var_value'])) $dfm_good    = $r['var_value']; break;
						case 'dfm_gooddes': if (!empty($r['var_value'])) $dfm_gooddes = $r['var_value']; break;
						case 'dfm_pay':     if (!empty($r['var_value'])) $dfm_pay     = $r['var_value']; break;
						case 'dfm_sercode': if (!empty($r['var_value'])) $dfm_sercode = $r['var_value']; break;
					}
				}
			}


			$form_prodcode = ifset($_POST, 'form_prodcode'); # an unchecked checkbox (private delivery) posts no key
			$form_gooddes = ifset($_POST, 'form_gooddes');

			if (empty($form_prodcode)) {
				$dfm_prodcode = "DayB";
			} else {
				$dfm_prodcode = $form_prodcode;
			}

			if (empty($form_gooddes)) { // Delete  this when a field is added in the dfm_go form with the same parameter
				if (empty($dfm_gooddes)) {
					$dfm_gooddes = "Beskriv godset..."; // Delete this when a field is added in the dfm_go form with the same parameter
				}
			} else {
				$dfm_gooddes = $form_gooddes;
			}
			if (empty($phone)) { #20210506
				$phone = $kontonr;
				# 20261202 SST-1031 kontonr is raw here (CodeRabbit): bound, not escaped, so it is stored byte for byte as it was read
				# (an apostrophe, LATIN9 bytes) and stays the same as the phone sent to DFM; placeholders as standardOrderText.php
				global $db_type;
				$phoneSql = ($db_type == 'mysql' || $db_type == 'mysqli') ? 'update ordrer set phone = ? where id = ?' : 'update ordrer set phone = $1 where id = $2';
				db_modify($phoneSql, __FILE__ . " linje " . __LINE__, false, array((string) $kontonr, (int) $id));
			}

			include __DIR__ . '/func/dfm_consignment.php';
			ob_start(); # what dfm_consignment() prints is shown with its answer after the redirect below
			$dfm_go = dfm_consignment(
				$konto_id,
				$firmanavn,
				$addr1,
				$addr2,
				$postnr,
				$bynavn,
				$land,
				$phone,
				$email,
				$kontakt,
				$lev_navn,
				$lev_addr1,
				$lev_addr2,
				$lev_postnr,
				$lev_bynavn,
				$lev_land,
				$lev_kontakt,
				$id,
				$ordrenr,
				$fakturanr,
				$kundeordnr,
				$tGrossWeight,
				$dfm_id,
				$dfm_user,
				$dfm_pass,
				$dfm_agree,
				$dfm_hub,
				$dfm_ship,
				$dfm_good,
				$dfm_pay,
				$dfm_url,
				$dfm_delrem,
				$dfm_gooddes,
				$dfm_prodcode,
				$dfm_sercode,
				$dfm_pickup_addr,
				$dfm_pickup_name1,
				$dfm_pickup_name2,
				$dfm_pickup_street1,
				$dfm_pickup_street2,
				$dfm_pickup_town,
				$dfm_pickup_zipcode
			);
			$dfm_output = ob_get_clean();
			# dfm_consignment() saves the consignment number only on DFM's 201 answer; only then is the label made
			$dfm_saved = db_fetch_array(db_select("select consignmentid from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__));
			if (trim((string) ifset($dfm_saved, 'consignmentid', '')) !== '') {
				db_modify("update ordrer set fedex_label = true where id = '$id'", __FILE__ . " linje " . __LINE__);
			}
			$_SESSION['dfm_go'][$id] = array('output' => $dfm_output, 'result' => $dfm_go);
		}
		if ($dfm_post) {
			transaktion('commit');
			# Post/Redirect/Get: a refresh of the page that follows repeats the GET, not the POST
			$dfm_back = "ordre.php?id=$id";
			$dfm_returside = nav_sanitize_returside(ifset($_GET, 'returside'));
			if ($dfm_returside) $dfm_back .= '&returside=' . urlencode($dfm_returside);
			if ($isPopupRequest) $dfm_back .= '&popup=1';
			print "<meta http-equiv=\"refresh\" content=\"0;URL=" . htmlspecialchars($dfm_back, ENT_QUOTES) . "\">\n";
			exit;
		}
		if (isset($_SESSION['dfm_go'][$id])) { # the answer to the POST above, shown once
			print $_SESSION['dfm_go'][$id]['output'];
			$dfm_go = $_SESSION['dfm_go'][$id]['result'];
			unset($_SESSION['dfm_go'][$id]);
		}

		if (if_isset($row, false, 'nextfakt')) {
			$genfakt = dkdato($row['nextfakt']);
		}

		$momssats = if_isset($row, 0, 'momssats');
		$procenttillag = if_isset($row, 0, 'procenttillag') * 1;
		$status = if_isset($row, 0, 'status');
		$kontonr = if_isset($row, '', 'kontonr');
		$art = if_isset($row, '', 'art');
		$mail_subj = if_isset($row, '', 'mail_subj');
		$mail_text = str_replace("<br>", "\n", if_isset($row, '', 'mail_text'));
		$dokument = if_isset($row, '', 'dokument');
		include(dirname(__FILE__) . '/orderIncludes/migrateOldBilag.php');
		$sag_id = if_isset($row, 0, 'sag_id') * 1;
		$sagsnr = if_isset($row, 0, 'sagsnr') * 1;
		$tilbudnr = if_isset($row, '', 'tilbudnr');
		$datotid = if_isset($row, '', 'datotid');
		$nr = if_isset($row, 0, 'nr') * 1;
		if (!$returside && if_isset($row, false, 'returside')) {
			// Stored retursides were written with HTML-escaped separators (&amp;), which
			// nav_sanitize_returside() rejects outright - decode them back to '&' first so
			// legitimate multi-parameter return targets survive instead of being dropped.
			$returside = nav_sanitize_returside(html_entity_decode($row['returside'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
		}
		$omkunde = if_isset($row, '', 'omvbet') ? 'on' : '';
		$betalt = if_isset($row, 0, 'betalt');


		if ($udskriv_til == 'ingen' && $status >= '3') $udskriv_til = "PDF";
		#    if ($brugernavn && !$ref) $ref=$brugernavn; #flyttet til efter 'ikke faktureret'

		#    if ($returside=='../includes/luk.php' && !$popup) $returside='';  
		$q = db_select("select art,pbs_nr,pbs from adresser where art = 'S' or id = '$konto_id'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['art'] == 'S') {
				$lev_pbs_nr = $r['pbs_nr'];
				$lev_pbs = $r['pbs'];
			} else $pbs_nr = $r['pbs_nr'];
		}
		$x = 0;
		$krediteret = '';
		$query = db_select("select id,ordrenr from ordrer where kred_ord_id = '$id'", __FILE__ . " linje " . __LINE__);
		while ($row2 = db_fetch_array($query)) {
			$x++;
			if ($x > 1) {
				$krediteret = $krediteret . ",";
			}
			$krediteret = $krediteret . "<a style='color:white;' href=\"ordre.php?id=$row2[id]\">$row2[ordrenr]</a>";
		}
		if ($status < 3) {
			if ($fokus == 'vare0') $fokus = 'dkan' . count($varenr); #20151019
			elseif (substr($fokus, 0, 4) != 'dkan' && substr($fokus, 0, 4) != 'pris') $fokus = 'vare0'; #20151019
		} else $fokus = 'vare0';
	} else {
		$qtxt = "select ansatte.navn as ref,ansatte.afd as afd from ansatte,brugere ";
		$qtxt.= "where ansatte.id::text = brugere.ansat_id::text and brugere.brugernavn='$brugernavn'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$ref = if_isset($r['ref']); #20210719 error thrown here when they are not set
		$afd = if_isset($r['afd']);
	}
	$afd = (int)$afd;
	$afd_navn = NULL;
	$qtxt = "select beskrivelse,box1 from grupper where art = 'AFD' and kodenr = '$afd'";
	if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$afd_navn = $r['beskrivelse'];
		$afd_lager = $r['box1'];
	}
	$qtxt = "select * from grupper where ART = 'bilag' and (box6 ='on' or (box1 !='' and box2 !='' and box3 !=''))";
	($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $bilag = 1 : $bilag = 0;
	$qtxt = "select * from grupper where art = 'DIV' and kodenr = '2' and box7='on'";
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$url = "jobkort.php?returside=ordre.php&konto_id=$konto_id&ordre_id=$id";
		$jobkort = "<a href=$url style=\"text-decoration:none\">";
		$jobkort .= "<input type=\"button\" style=\"width:125px; border-radius: 4px;margin: 5px;\" value=\"" . lcfirst(findtekst('1098|Jobkort', $sprog_id)) . "\" ";
		$jobkort .= "onClick=\"window.navigate('$url')\"></a>"; #20210630
	} else $jobkort = NULL;
	$url = "debitorkort.php?returside=ordre.php&konto_id=$konto_id&ordre_id=$id";
	$debitorkort = "<a href=$url style=\"text-decoration:none\">";
	$debitorkort .= "<input type=\"button\" id='debitorkort' style=\"width:125px; border-radius: 4px;\" value=\"" . findtekst('356|Debitorkort', $sprog_id) . "\" ";
	$debitorkort .= "onClick=\"window.navigate('$url')\"></a>";
	if ($status < 3 && $cvrnr && !is_numeric(substr($cvrnr, 2, 9))) {
		$alert = findtekst('1848|Kontroller CVR nr', $sprog_id);
		if (substr($db, 0, 6) == 'rotary') $cvrnr = NULL;
		else alert("$alert"); #20200211
	}

	######### pile ########## tilfoejet 20080210
	if ($status == 0) $tmp = "tilbud";
	elseif ($status >= 3) $tmp = "faktura";
	else $tmp = "ordrer";
	// 20261011 MJ SST-828 Decided from the order's own status, not from $opValue, which is
	// $_GET['valg'] - the tab the user arrived from. With hurtigfakturering it could never be
	// 'faktura' for an open order, so the buttons were hidden on every one of them.
	// A plukliste belongs to anything that is not a tilbud. With hurtigfakturering there are
	// no tilbud: ordreliste.php lists status 0 under 'ordrer' (line 531) and gives those rows
	// the plukliste icon, so the only case left out is status 0 without hurtigfakturering.
	// $tmp cannot serve here - the next line overwrites it with the navigation value.
	$visPlukliste = $id && ($hurtigfakt == "on" || $status > 0);
	$value_type = if_isset($_GET, 'ordrer', 'valg');
	if($tmp != $value_type) $tmp = $value_type;
	#$r = db_fetch_array(db_select("select box1 from grupper where art = 'OLV' and kodenr = '$bruger_id' and  kode='$tmp'", __FILE__ . " linje " . __LINE__));
	#$ordreliste = explode(",", if_isset($r['box1']));
	$ordrlst=array();
	if (file_exists("../temp/$db/ordrlst$bruger_id.txt")) {
		$ordrlst = explode(";",file_get_contents("../temp/$db/ordrlst$bruger_id.txt"));
	}
	$i = 0;
	$next_id = 0;
	for ($i=0;$i<count($ordrlst);$i++) {
		if ($ordrlst[$i] == $id) {
			if (isset($ordrlst[$i - 1]) && $ordrlst[$i - 1]) $prev_id = $ordrlst[$i - 1];
			else $prev_id = NULL;
			if (isset($ordrlst[$i + 1]) && $ordrlst[$i + 1]) $next_id = $ordrlst[$i + 1];
			else $next_id = NULL;
		}
	}
	######### elip ##########
	$kundeordre = findtekst('1092|Kundeordre', $sprog_id);
	if ($art == 'DK') {

		$query = db_select("select ordrenr from ordrer where id = '$kred_ord_id'", __FILE__ . " linje " . __LINE__);
		$row2 = db_fetch_array($query);
		if ($kred_ord_id) sidehoved($id, "$returside", "", "", "Kunde kreditnota $ordrenr (kreditering af ordre nr: <a  style='color:white;' href=\"ordre.php?id=$kred_ord_id\">$row2[ordrenr]</a>)");
		else sidehoved($id, "$returside", "", "", "Kunde kreditnota $ordrenr");
	} elseif ($krediteret) {
		sidehoved($id, "$returside", "", "", "$kundeordre $ordrenr ( krediteret p&aring; KN nr: $krediteret )");
	} else {
		sidehoved($id, "$returside", "", "", "$kundeordre $ordrenr - $temp");
	}
	// -- Stock-warning banner: sits between the title bar (rendered by sidehoved()) and the order form.
	if ($id && function_exists('is_stock_warning_enabled') && is_stock_warning_enabled()) {
		// Count active vs. deleted approvals. Deleted-line approvals stay in the
		// log for audit trail, but the banner must reflect what's actually on
		// the order right now.
		$rSWtop = db_fetch_array(db_select(
			"select " .
			"  sum(case when ol.id is not null then 1 else 0 end) as active_cnt, " .
			"  sum(case when ol.id is null     then 1 else 0 end) as deleted_cnt, " .
			"  count(*) as total_cnt " .
			"from order_stock_warning_log sw " .
			"left join ordrelinjer ol on ol.id = sw.linje_id " .
			"where sw.ordre_id = '$id'",
			__FILE__ . " linje " . __LINE__
		));
		if ($rSWtop && $rSWtop['total_cnt'] > 0) {
			$swActive  = (int)$rSWtop['active_cnt'];
			$swDeleted = (int)$rSWtop['deleted_cnt'];
			$swTotal   = (int)$rSWtop['total_cnt'];
			$swTopTexts = stock_warning_texts(isset($sprog_id) ? $sprog_id : null);
			$enLang = ((int)(isset($sprog_id) ? $sprog_id : 0) === 2);
			$labelActive  = $enLang ? 'active'  : 'aktiv';
			$labelDeleted = $enLang ? 'deleted' : 'slettet';
			// Build the count text: split shown only when both kinds exist.
			if ($swActive > 0 && $swDeleted > 0) {
				$countTxt = "$swTotal ($swActive $labelActive, $swDeleted $labelDeleted)";
			} elseif ($swActive === 0 && $swDeleted > 0) {
				$countTxt = "0 $labelActive ($swDeleted $labelDeleted)";
			} else {
				$countTxt = (string)$swActive;
			}
			print "<div id='saldi-sw-banner' style='margin:8px auto;padding:10px 14px;max-width:1400px;background:#fff4f4;border:1px solid #d99;border-left:5px solid #b00;border-radius:4px;font-size:14px;font-family:Arial,Helvetica,sans-serif;'>";
			print "<a href='#' onclick=\"saldiSwOpenLog($id);return false;\" style='color:#900;text-decoration:none;'><b>⚠ " . $swTopTexts['banner_text'] . ":</b> $countTxt " . $swTopTexts['banner_suffix'] . "</a>";
			print "</div>\n";
			print "<script>\n";
			print "function saldiSwOpenLog(orderId){\n";
			print "  var uri='/debitor/stockWarningLog.php?id='+orderId;\n";
			print "  if(window.parent && typeof window.parent.update_iframe==='function'){\n";
			print "    window.parent.update_iframe(uri); return;\n";
			print "  }\n";
			print "  // Fallback when not inside the saldi SPA iframe: navigate this window directly.\n";
			print "  var origin = window.location.origin;\n";
			print "  var path = window.location.pathname; // e.g. /saul/debitor/ordre.php\n";
			print "  var root = path.split('/').slice(0,2).join('/'); // /saul\n";
			print "  window.location.href = origin + root + uri;\n";
			print "}\n";
			print "</script>\n";
		}
	}
	if (!$status)  $status = 0;
    $formularsprog = if_isset($formularsprog, 'Dansk');

	if ($status >= 3) {
		print '<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>';
		$actionUrl = "ordre.php?id=$id";

		if ($b_submit == 'Kopier' || isset($_POST['copy'])) {
			$formAction = "ordre.php?sag_id=$sag_id&amp;returside=$returside";
		} else {
			$formAction = "ordre.php?id=$id&amp;sag_id=$sag_id&amp;returside=$returside";
		}
		print "<form name=\"ordre\" id=\"1\" action=\"$formAction\" method=\"post\">\n";
		
		if (function_exists('is_stock_warning_enabled') && is_stock_warning_enabled()) {
			$swTextsJson = json_encode(stock_warning_texts(isset($sprog_id) ? $sprog_id : null), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
			if ($swTextsJson === false) $swTextsJson = '{}';
			// Use a <script type="application/json"> tag rather than executable inline JS so any
			// edge-case in the JSON body cannot cause a JavaScript parse error in the page.
			print "<script type=\"application/json\" id=\"saldi-sw-texts\">$swTextsJson</script>\n";
			$swJsV = @filemtime(__DIR__ . '/../javascript/orderStockWarningSave.js') ?: time();
			$swPopV = @filemtime(__DIR__ . '/../javascript/stockWarningPopup.js') ?: time();
			print "<script src=\"../javascript/stockWarningPopup.js?v=$swPopV\"></script>\n";
			print "<script src=\"../javascript/orderStockWarningSave.js?v=$swJsV\"></script>\n";
			// Emit a pre-approval marker per varenr that already has an approval logged
			// on this order. The cumulative check warns once per item (current stock -
			// total ordered < minimum); once approved, adding more of that item stays
			// silent. Newly added, not-yet-approved items are still evaluated.
			if ($id) {
				$qPreV = db_select(
					"select distinct sw.varenr " .
					"from order_stock_warning_log sw " .
					"where sw.ordre_id = '$id' and sw.varenr is not null and sw.varenr <> ''",
					__FILE__ . " linje " . __LINE__
				);
				while ($rPreV = db_fetch_array($qPreV)) {
					$preVnr = htmlspecialchars($rPreV['varenr'], ENT_QUOTES);
					print "<input type=\"hidden\" name=\"stock_warning_preapproved_varenr[$preVnr]\" value=\"1\">\n";
				}
			}
		}

		// print "<form name=\"ordre\" id=\"$formId\" action=\"$formAction\" method=\"post\">\n";
		// print "<form name=\"ordre\" id=\"1\" action=\"ordre.php?id=$id&amp;sag_id=$sag_id&amp;returside=$returside\" method=\"post\">\n";

		print '<input type="hidden" name="dragdrop_json" id="dragdrop_json">';
		// print '<input type="hidden" name="invoice_dragdrop" value="10">';

		print "<input type=\"hidden\" name=\"ordrenr\" value=\"$ordrenr\">";
		print "<input type=\"hidden\" name=\"status\" value=\"$status\">";
		print "<input type=\"hidden\" name=\"id\" value=\"$id\">";
		print "<input type=\"hidden\" name=\"art\" value=\"$art\">";
		print "<input type=\"hidden\" name=\"kred_ord_id\" value=\"$kred_ord_id\">\n";

		print "<input type=\"hidden\" name=\"konto_id\" value=\"$konto_id\">";
		print "<input type=\"hidden\" name=\"kontonr\" value=\"$kontonr\">";
		print "<input type=\"hidden\" name=\"firmanavn\" value=\"$firmanavn\">";
		print "<input type=\"hidden\" name=\"addr1\" value=\"$addr1\">";
		print "<input type=\"hidden\" name=\"addr2\" value=\"$addr2\">";
		print "<input type=\"hidden\" name=\"postnr\" value=\"$postnr\">";
		print "<input type=\"hidden\" name=\"bynavn\" value=\"$bynavn\">";
		print "<input type=\"hidden\" name=\"land\" value=\"$land\">";
		print "<input type=\"hidden\" name=\"kontakt\" value=\"$kontakt\">";
		print "<input type=\"hidden\" name=\"kontakt_tlf\" value=\"$kontakt_tlf\">";
		print "<input type=\"hidden\" name=\"kundeordnr\" value=\"$kundeordnr\">\n";
		print "<input type=\"hidden\" name=\"lev_navn\" value=\"$lev_navn\">";
		print "<input type=\"hidden\" name=\"lev_addr1\" value=\"$lev_addr1\">";
		print "<input type=\"hidden\" name=\"lev_addr2\" value=\"$lev_addr2\">";
		print "<input type=\"hidden\" name=\"lev_postnr\" value=\"$lev_postnr\">";
		print "<input type=\"hidden\" name=\"lev_bynavn\" value=\"$lev_bynavn\">";
		print "<input type=\"hidden\" name=\"lev_kontakt\" value=\"$lev_kontakt\">";
		print "<input type=\"hidden\" name=\"levdato\" value=\"$levdato\">\n";
		print "<input type=\"hidden\" name=\"genfakt\" value=\"$genfakt\">";
		print "<input type=\"hidden\" name=\"cvrnr\" value=\"$cvrnr\">";
		print "<input type=\"hidden\" name=\"ean\" value=\"$ean\">";
		print "<input type=\"hidden\" name=\"institution\" value=\"$institution\">";
		print "<input type=\"hidden\" name=\"email\" value=\"$email\">";
		print "<input type=\"hidden\" name=\"phone\" value=\"$phone\">";
		print "<input type=\"hidden\" name=\"betalingsbet\" value=\"$betalingsbet\">";
		print "<input type=\"hidden\" name=\"betalingsdage\" value=\"$betalingsdage\">";
		print "<input type=\"hidden\" name=\"betalings_id\" value=\"$betalings_id\">";
		print "<input type=\"hidden\" name=\"momssats\" value=\"" . dkdecimal($momssats, 2) . "\">";
		print "<input type=\"hidden\" name=\"incl_moms\" value=\"$incl_moms\">";
		print "<input type=\"hidden\" name=\"procenttillag\" value=\"" . dkdecimal($procenttillag, 2) . "\">";
		print "<input type=\"hidden\" name=\"ref\" value=\"$ref\">";
		print "<input type=\"hidden\" name=\"performed_by\" value=\"" . htmlspecialchars((string) $performed_by, ENT_QUOTES, 'UTF-8') . "\">";
		print "<input type=\"hidden\" name=\"fakturanr\" value=\"$fakturanr\">";
		print "<input type=\"hidden\" name=\"lev_adr\" value=\"$lev_adr\">";
		print "<input type=\"hidden\" name=\"valuta\" value=\"$valuta\">";
		print "<input type=\"hidden\" name=\"valutakurs\" value=\"$valutakurs\">";
		print "<input type=\"hidden\" name=\"projekt[0]\" value=\"$projekt[0]\">"; #20130816
		print "<input type=\"hidden\" name=\"sprog\" value=\"$formularsprog\">";
		print "<input type=\"hidden\" name=\"pbs\" value=\"$pbs\">";
		print "<input type=\"hidden\" name=\"afd\" value=\"$afd\">";
		print "<input type=\"hidden\" name=\"sum\" value=\"$sum\">";
		print "<input type=\"hidden\" name=\"sag_id\" value=\"$sag_id\">";
		print "<input type=\"hidden\" name=\"sagsnr\" value=\"$sagsnr\">";
		print "<input type=\"hidden\" name=\"tilbudnr\" value=\"$tilbudnr\">";
		print "<input type=\"hidden\" name=\"datotid\" value=\"$datotid\">";
		print "<input type=\"hidden\" name=\"nr\" value=\"$nr\">";
		print "<input type=\"hidden\" name=\"returside\" value=\"$returside\">";
		print "<input type=\"hidden\" name=\"omkunde\" value=\"$omkunde\">";
		print "<input type=\"hidden\" name=\"felt_1\" value=\"$felt_1\">";
		print "<input type=\"hidden\" name=\"felt_3\" value=\"$felt_3\">";
		print "<input type=\"hidden\" name=\"felt_5\" value=\"$felt_5\">";
		if ($vis_saet) { #20181216
			print "<input type=\"hidden\" name=\"felt_2\" value=\"" . dkdecimal($felt_2) . "\">";
			print "<input type=\"hidden\" name=\"felt_4\" value=\"" . dkdecimal($felt_4) . "\">";
		} else {
			print "<input type=\"hidden\" name=\"felt_2\" value=\"$felt_2\">";
			print "<input type=\"hidden\" name=\"felt_4\" value=\"$felt_4\">";
		}
		if ($mail_fakt) $mail_fakt = "checked";

		##### pile ######## tilfoejet 20080210
		$alerttekst = findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id);
		$spantekst = findtekst('198|Klik her for at skifte til forrige ordre på ordrelisten - husk at gemme eventuelle ændringer først.', $sprog_id);
		print "<table cellpadding=\"0\" cellspacing=\"12\" border=\"0\" width=\"100%\" valign = \"top\"><tbody>\n"; #Tabel 1 ->
		if ($prev_id)  print "<tr><td width=\"50%\" title=\"$spantekst\"><a href=\"javascript:confirmClose('ordre.php?id=$prev_id&returside=$returside','$alerttekst')\"><img src=\"../ikoner/left.png\" style=\"border: 0px solid; width: 15px; height: 15px;\"></a></span></td>\n";
		else print "<tr><td width=\"50%\"></td>\n";
		$spantekst = findtekst('199|Klik her for at skifte til næste ordre på ordrelisten - husk at gemme eventuelle ændringer først.', $sprog_id);
		if ($next_id) print "<td width=\"50%\" align=\"right\" title=\"$spantekst\"><a href=\"javascript:confirmClose('ordre.php?id=$next_id&returside=$returside','$alerttekst')\"><img src=\"../ikoner/right.png\" style=\"border: 0px solid; width: 15px; height: 15px;\"></a></span></td></tr>\n";
		else print "<tr><td width=\"50%\"></td>\n";
		print "</tbody></table>\n"; # <- Tabel 1
		##### pile ########
		
		$txt140 = findtekst('140|Adresse', $sprog_id);
		$txt666 = findtekst('666|Postnr & by', $sprog_id);
		print "<table class='dataTableForm' cellpadding='0' cellspacing='0' style='max-width:1400px; margin: 0 auto;' bordercolor='#FFFFFF'  width='100%' border='1' valign = 'top'><tbody>\n"; #Tabel 2 ->
		$ordre_id = $id;
		print "<tr><td width='31%' valign='top'><table cellpadding='0' cellspacing='0' border='0' width='100%'>\n"; #Tabel 2.1 ->
		print "<tr class='tableTexting'><td width='100'><b>" . findtekst('43|Kontonr.', $sprog_id) . "</b></td><td width='100'>$kontonr</td></tr>\n";
		print "<tr class='tableTexting2'><td><b>" . findtekst('1045|Firmanavn', $sprog_id) . "</b></td><td>$firmanavn</td></tr>\n";
		print "<tr class='tableTexting'><td><b>$txt140</b></td><td>$addr1</td></tr>\n";
		print "<tr class='tableTexting2'><td></td><td>$addr2</td></tr>\n";
		print "<tr class='tableTexting'><td><b>$txt666</b></td><td>$postnr $bynavn</td></tr>\n";
		print "<tr class='tableTexting2'><td><b>" . findtekst('47|Land', $sprog_id) . "</b></td><td>$land</td></tr>\n";
		print "<tr class='tableTexting'><td><b>" . findtekst('2530|Att.', $sprog_id) . "</b></td><td>$kontakt</td></tr>\n";
		print "<tr class='tableTexting2'><td><b>" . findtekst('500|Ordrenr.', $sprog_id) . "</b></td><td>" . (is_numeric($kundeordnr) ? intval($kundeordnr) : $kundeordnr) . "</td></tr>\n";
		print "<tr class='tableTexting'><td><b>" . findtekst('48|CVR-nr.', $sprog_id) . "</b></td><td>$cvrnr</td></tr>\n";
		print "<tr class='tableTexting2'><td><b>" . findtekst('379|EAN-nr.', $sprog_id) . "</b></td><td>$ean</td></tr>\n";
		print "<tr class='tableTexting'><td><b>" . findtekst('55|Institution', $sprog_id) . "</b></td><td>$institution</td></tr>\n";
		print "</tbody></table></td>\n"; #  <- Tabel 2.1 
		print "<td width='38%' valign='top'><table cellpadding='0' cellspacing='0' border='0' width='100%'>\n"; #Tabel 2.2 ->
		$alerttekst = findtekst('1849|Husk at opdatere ved at klikke på [OK] til højre for feltet du har ændret!', $sprog_id);
		print "<tr><td><b>" . findtekst('49|Tlf', $sprog_id) . "</b></td>";
		print "<td><input class='inputbox' style='text-align:left;width:130px' type='text' name='phone' ";
		print "value=\"$phone\" $disabled onchange='javascript:this.form.submit()'></td>\n";
		print "<td style='width:60px'><b>" . findtekst('52|E-mail', $sprog_id) . "</b> </td><td style='width:130px'><input class='inputbox' type='text' name='email' style='width:130px' value='$email' onchange='javascript:this.form.submit()'></td></tr>\n";
		print "<tr><td style='color:$tekstcolor;'><b>EAN</b></td><td><input class='inputbox' type='text' style='width:130px' name='ean' value='$ean' onchange='javascript:this.form.submit()' $disabled></td>";
		if (db_fetch_array(db_select("select distinct sprog from formularer where sprog != 'Dansk'", __FILE__ . " linje " . __LINE__))) {
			print "<td title=\"" . findtekst('1468|Sprog som skal anvendes på dokumenter som tilbud, ordrer, fakturaer med videre.', $sprog_id) . "\"><b>" . findtekst('571|Baggrund', $sprog_id) . "</b></span></td>\n";
			print "<td><select class='inputbox' style=\"width:130px\" name=\"sprog\" onchange='this.form.submit()'>\n";
			$q = db_select("select distinct sprog from formularer order by sprog", __FILE__ . " linje " . __LINE__);
			$found = false;
			// Check if $formularsprog is in the available options
			while ($r = db_fetch_array($q)) {
				$display_sprog = bg_display_name($r['sprog']);
				if ($r['sprog'] == $formularsprog && !$found) {
					print "<option value=\"$r[sprog]\" selected>$display_sprog</option>\n";
					$found = true;  // Mark that $formularsprog is already inserted
				} else {
					print "<option value=\"$r[sprog]\">$display_sprog</option>\n";
				}
			}
			print "</select></td></tr>";

		} else{
			error_log("!!!! only Danish language forms set");
			print "</td></tr>";
		}

		print "<tr><td><b>" . findtekst('2104|Udskriv til', $sprog_id) . "</b></td>";
		#		if ($email)
		#if(isset($levered)){$leveret = (int)$leveret;}else{$leveret=0;}print "<tr class='tableTexting2'><td title='".findtekst('1447|Vælg på hvilken måde dokumentet skal udskrives, gemmes eller sendes.', $sprog_id)."'><b>".findtekst('880|Udskriv', $sprog_id)." ".findtekst('904|til', $sprog_id)."</b></td>\n";

		if ($mail_fakt) $udskriv_til = "email";
		#    if ($oioxml) $udskriv_til="oioxml";
		if ($oioubl) $udskriv_til = "oioubl";
		if ($lev_pbs_nr) {
			if ($pbs) $udskriv_til = "PBS";
		}
		if (!$udskriv_til) $udskriv_til = "PDF";
		print "<td><select class='inputbox' style='width:130px' name='udskriv_til' onchange='this.form.submit()'>\n";
		/*
		print "<option>$udskriv_til</option>\n";
		if ($udskriv_til!="PDF") print "<option>PDF</option>\n";
		if ($udskriv_til!="email" && $email) print "<option>email</option>\n";
		if ($udskriv_til!="oioxml" && strlen($ean)==13) print "<option title=\"Kun ved fakturering/kreditering.\">oioxml</option>\n";
		print "</SELECT></td></tr>\n";
		*/
		if ($showLocalPrint && $localPrint == 'on') {
			$udskriv_til = 'localPrint';
			print "<option value=\"localPrint\">" . findtekst('2531|Lokal printer', $sprog_id) . "</option>\n";
		} else {
			print "<option value=\"" . htmlspecialchars((string) $udskriv_til, ENT_QUOTES, $charset) . "\">" . orderPrintToLabel($udskriv_til, $sprog_id) . "</option>\n";
		}
		if ($udskriv_til != "PDF") print "<option>PDF</option>\n";
		if ($showLocalPrint && $localPrint != 'on') print "<option value=\"localPrint\">" . findtekst('2531|Lokal printer', $sprog_id) . "</option>\n";
		if ($udskriv_til != "PDF-tekst") print "<option value='PDF-tekst' title=\"" . findtekst('1448|Udskrives som PDF uden baggrund', $sprog_id) . "\">" . findtekst('1449|PDF-tekst', $sprog_id) . "</option>\n";
		if ($udskriv_til != "email") print "<option value='email' title=\"" . findtekst('1450|Sendes som PDF via e-mail', $sprog_id) . "\">" . findtekst('652|E-mail', $sprog_id) . "</option>\n";
		#		if ($udskriv_til!="oioxml") print "<option title=\"Kun ved fakturering/kreditering.\">oioxml</option>\n"; #PHR 20090803
		if (($pbs || $lev_pbs_nr) && $udskriv_til != "PBS") print "<option value=\"PBS\">PBS</option>\n";
		#		if ($udskriv_til!="ingen") print "<option>ingen</option>\n"; #PHR 20170501
		if ($udskriv_til != "oioubl") print "<option value='oioubl' title=\"" . findtekst('1451|Kun ved fakturering/kreditering', $sprog_id) . "\">oioubl</option>\n"; #PHR 20090803
		if ($udskriv_til != "Digitalt") print "<option value='Digitalt' title='" . findtekst('1451|Kun ved fakturering/kreditering', $sprog_id) . "'>" . findtekst('2532|Digitalt', $sprog_id) . "</option>\n"; #PBLM 12/06-2023
		#		if ($udskriv_til!="edifakt") print "<option title=\"".findtekst('1451|Kun ved fakturering/kreditering', $sprog_id)."\">edifakt</option>\n"; #20140201
		$tmp = if_isset($pbs_nr, 0);
		# 20120822	
		if ($lev_pbs_nr) {
			if ($tmp == 'L') {
				if ($pbs) print "<option value=\"PBS\">PBS</option>\n";
				elseif ($tmp && $udskriv_til != "PBS" && $lev_pbs == 'B') print "<option title=\"" . findtekst('1452|Opkræves via betalingsservice', $sprog_id) . "\">PBS</option>\n";
			}
		}
		$qtxt = "select * from grupper where ART = 'bilag' and (box6 ='on' or (box1 !='' and box2 !='' and box3 !=''))";
		if ($udskriv_til != "historik" && db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			print "<option title=\"" . findtekst('1453|Gem en kopi og vedhæft kundens historik', $sprog_id) . "\">" . findtekst('907|Historik', $sprog_id) . "</option>\n";
		}
		print "</SELECT></td></tr>";

		/*
		print "<tr><td><b>Fakt som mail</td><td><input class=\"inputbox\" type=\"checkbox\" name=\"mail_fakt\" $mail_fakt></td></tr>\n";
		if ($lev_pbs_nr) {
			if ($pbs $tidspkt== "FI") $pbs_fi='checked';
			elseif ($pbs == "BS") $pbs_bs='checked';
			$title="PBS udsender FI-indbetalingskort";
			if (!$pbs_bs) {
				print "<td colspan=\"2\" title=\"$title\">Faktura via PBS (FI)</td><td title=\"$title\"><input class=\"inputbox\" type=\"checkbox\" name=\"pbs_fi\" $pbs_fi onchange=\"javascript:docChange = true;\"></td></tr>\n";
				if ($pbs_nr && !$pbs_fi) print "<tr>\n";
			}
			$title="Opkr&aelig;ves via PBS's betalingsservice";
			if ($pbs_nr && !$pbs_fi) print "<td colspan=\"2\" title=\"$title\">Opkr&aelig;v via PBS (BS)</td><td title=\"$title\"><input class=\"inputbox\" type=\"checkbox\" name=\"pbs_bs\" \"$pbs_bs\" onchange=\"javascript:docChange = true;\"></td></tr>\n";
		} else print "</tr>\n";
		 
		*/

		// 
		print "<tr class='tableTexting'><td width=\"100\"><b>" . findtekst('881|Ordredato', $sprog_id) . "</b></td><td width=\"100\">$ordredato</td>\n"; #20210629
		print "<td><b>" . findtekst('886|Lev. dato', $sprog_id) . "</b></td><td>$levdato</td></tr>\n";
		// print "<td><b>&nbsp;".findtekst('886|Lev. dato', $sprog_id)."</b></td><td>$levdato</td></tr>\n";
		print "<tr class='tableTexting'><td><b>" . findtekst('1094|Fakturadato', $sprog_id) . "</b></td><td>$fakturadato</td>";
		if ($digitalStatus != null || $digitalStatus != "") {
			print "<td><b>&nbsp;Digital Status</b></td><td>$digitalStatus</td></tr>\n";
		} else {
			print "</tr>\n";
		}
		print "<tr class='tableTexting2'><td><b>" . findtekst('82|Genfakturer', $sprog_id) . "</b></td><td><input class = 'inputbox' type = 'text' name=\"genfakt\" size=\"7\" value=\"$genfakt\">&nbsp;<input class='button gray small' type=\"submit\" value=\"OK\" name=\"b_submit\"></td></tr>\n";
		print "<tr class='tableTexting'><td><b>" . findtekst('935|Betaling', $sprog_id) . "</b></td><td>";
		print orderPaymentTermLabel($betalingsbet, $sprog_id);
		print "&nbsp;+&nbsp;$betalingsdage\n";
		print "</td></tr>";
		print "<tr class='tableTexting2'><td><b>" . findtekst('1097|Vor ref.', $sprog_id) . "</b></td><td>$ref &nbsp; $afd_navn</td>";
		print "<td><b>" . findtekst('5231|Udført af', $sprog_id) . "</b></td><td>" . htmlspecialchars((string) $performed_by, ENT_QUOTES, 'UTF-8') . "</td></tr>\n";
		print "<tr class='tableTexting'><td><b>" . findtekst('828|Fakturanr.', $sprog_id) . "</b></td><td>$fakturanr</td></tr>\n";
		$tmp = dkdecimal($valutakurs, 2);
		if ($valuta) print "<tr class='tableTexting2'><td><b>" . findtekst('552|Valuta / Kurs', $sprog_id) . "</b></td><td>$valuta / $tmp</td></tr>\n";
		if ($projekt[0]) print "<tr class='tableTexting'><td><b>" . findtekst('553|Projekt', $sprog_id) . "</b></td><td>$projekt[0]</td></tr>\n";
		if ($vis_saet) print "<tr class='tableTexting2'><td><b>" . findtekst('931|Kasse', $sprog_id) . "</b></td><td>$felt_5</td></tr>\n";
		print "</tbody></table></td>\n"; # <- Tabel 2.2
		print "<td width=\"31%\" valign = 'top'><table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\" valign = 'top'>\n"; #Tabel 2.3 ->
		$vis_addr = get_settings_value("vis_lev_addr", "ordrer", "off", $bruger_id);
		if (!$kontonr || $vis_lev_addr == "on") {
			$txt28 = findtekst('28|Firmanavn', $sprog_id);
			$txt140 = findtekst('140|Adresse', $sprog_id);
			print "<tr class='tableTexting'><td><b>" . findtekst('554|Leveringsadresse', $sprog_id) . "</b><br />&nbsp;</td><td align=\"center\">$jobkort $debitorkort</td></tr>\n";
			print "<tr><td colspan=\"2\"><b><hr></b></tr>\n";
			// Delivery address selector (if account has delivery_addresses table entries)
			$da_options = [];
			if ($konto_id) {
				$q_da = db_select("SELECT * FROM delivery_addresses WHERE account_id = '$konto_id' ORDER BY is_primary DESC, sort_order ASC, id ASC", __FILE__ . " linje " . __LINE__);
				while ($r_da = db_fetch_array($q_da)) {
					$da_options[] = $r_da;
				}
			}
			if (count($da_options) > 0) {
				$da_js_map = 'var daAddrMap = {};\n';
				foreach ($da_options as $da_opt) {
					$js_key = (int)$da_opt['id'];
					$da_js_map .= "daAddrMap[$js_key] = " . json_encode([
						'lev_navn' => $da_opt['company_name'] ?? $da_opt['description'] ?? '',
						'lev_addr1' => $da_opt['address_line1'] ?? '',
						'lev_addr2' => $da_opt['address_line2'] ?? '',
						'lev_postnr' => $da_opt['postal_code'] ?? '',
						'lev_bynavn' => $da_opt['city'] ?? '',
						'lev_land' => $da_opt['country'] ?? '',
						'lev_kontakt' => $da_opt['contact_name'] ?? '',
						'lev_email' => $da_opt['email'] ?? '',
					]) . ";\n";
				}
				print "<tr class='tableTexting2'><td><b>$txt28</b></td><td colspan=\"2\">\n";
				print "<select id='da_select_ntr' class='inputbox' style='width:200px' onchange='daFillDeliveryNtr(this.value)'>\n";
				print "<option value=''>-- " . findtekst('8530|Vælg leveringsadresse', $sprog_id) . " --</option>\n";
				print "<option value='none'>-- " . findtekst('8531|Ingen leveringsadresse', $sprog_id) . " --</option>\n";
				foreach ($da_options as $da_opt) {
					$label = htmlspecialchars($da_opt['description'] ?: $da_opt['company_name'] ?: $da_opt['city']);
					if ($da_opt['is_primary']) $label .= ' ★';
					print "<option value='" . (int)$da_opt['id'] . "'>" . $label . "</option>\n";
				}
				print "</select>\n";
				print "<script>\n" . $da_js_map . "function daFillDeliveryNtr(id) { var f = document.forms['ordre']; if (!f) return; function set(n,v){ if(f.elements[n]) f.elements[n].value = v; } if (id === 'none') { set('lev_navn',''); set('lev_addr1',''); set('lev_addr2',''); set('lev_postnr',''); set('lev_bynavn',''); set('lev_land',''); set('lev_kontakt',''); set('lev_email',''); var idf = f.elements['delivery_address_id']; if (idf) idf.value = ''; // Persist choice
				 var orderId = '" . (int)$id . "'; if (orderId) { var xhr = new XMLHttpRequest(); xhr.open('POST', window.location.pathname); xhr.setRequestHeader('Content-Type','application/x-www-form-urlencoded'); xhr.send('id=' + encodeURIComponent(orderId) + '&clear_delivery=1'); } return; } if (!id) return; if (!daAddrMap[id]) return; var a = daAddrMap[id]; set('lev_navn', a.lev_navn); set('lev_addr1', a.lev_addr1); set('lev_addr2', a.lev_addr2); set('lev_postnr', a.lev_postnr); set('lev_bynavn', a.lev_bynavn); set('lev_land', a.lev_land); set('lev_kontakt', a.lev_kontakt); set('lev_email', a.lev_email); var idf2 = f.elements['delivery_address_id']; if (idf2) idf2.value = id; var orderId2 = '" . (int)$id . "'; if (orderId2) { var xhr2 = new XMLHttpRequest(); xhr2.open('POST', window.location.pathname); xhr2.setRequestHeader('Content-Type','application/x-www-form-urlencoded'); xhr2.send('id=' + encodeURIComponent(orderId2) + '&clear_delivery=0'); } } </script>\n";
			} else {
				print "<tr class='tableTexting2'><td><b>$txt28</b></td><td colspan=\"2\">$lev_navn</td></tr>\n";
			}
			print "<tr class='tableTexting'><td valign = 'top'><b>$txt140</b></td><td colspan=\"2\">$lev_addr1</td></tr>\n";
			print "<tr class='tableTexting2'><td></td><td colspan=\"2\">$lev_addr2</td></tr>\n";
			print "<tr class='tableTexting'><td><b>$txt666</b></td><td>$lev_postnr $lev_bynavn</td></tr>\n";
			print "<tr class='tableTexting2'><td><b>" . findtekst('2530|Att.', $sprog_id) . "</b></td><td colspan=\"2\">$lev_kontakt</td></tr>\n";
			print "<tr><td colspan=\"2\"><b><hr></b></tr>\n";
			print "<tr><td class='tableTexting' colspan=\"2\"><a href=\"ordre.php?id=$id&returside=$returside&vis_lev_addr=0\">" . findtekst('2533|Vis ekstrafelter', $sprog_id) . "</tr>\n";
		} else {
			print "<tr class='tableTexting'><td colspan = '1'><b>" . findtekst('243|Ekstrafelter', $sprog_id) . "</b></td>";
			print "<td align='center' colspan = '2'>$jobkort<br>$debitorkort</td></tr>\n";
			print "<tr><td colspan='2'><b><hr></b></tr>\n";
			if ($vis_saet) {
				if ($felt_1 == 'Kontant') $felt_1 = $txt370;
				if ($felt_3 == 'Kontant') $felt_3 = $txt370;
				print "<tr class='tableTexting2'><td><b>$felt_1</b></td><td align=\"right\">" . dkdecimal($felt_2, 2) . "</td></tr>";
				print "<tr class='tableTexting'><td><b>$felt_3</b></td><td align=\"right\">" . dkdecimal($felt_4, 2) . "</td></tr>";
			} else {
				if (findtekst('244|Ordrefelt 1', $sprog_id)) print "<tr class='tableTexting2'><td><b>" . findtekst('244|Ordrefelt 1', $sprog_id) . "</b></td><td>$felt_1</td></tr>\n";
				if (findtekst('245|Ordrefelt 2', $sprog_id)) print "<tr class='tableTexting'><td><b>" . findtekst('245|Ordrefelt 2', $sprog_id) . "</b></td><td>$felt_2</td></tr>\n";
				if (findtekst('246|Ordrefelt 3', $sprog_id)) print "<tr class='tableTexting2'><td><b>" . findtekst('246|Ordrefelt 3', $sprog_id) . "</b></td><td>$felt_3</td></tr>\n";
				if (findtekst('247|Ordrefelt 4', $sprog_id)) print "<tr class='tableTexting'><td><b>" . findtekst('247|Ordrefelt 4', $sprog_id) . "</b></td><td>$felt_4</td></tr>\n";
				if (findtekst('248|Ordrefelt 5', $sprog_id)) print "<tr class='tableTexting2'><td><b>" . findtekst('248|Ordrefelt 5', $sprog_id) . "</b></td><td>$felt_5</td></tr>\n";
			}
			if ($betalings_id) print "<tr class='tableTexting2'><td><b>" . findtekst('2534|Betalings-ID', $sprog_id) . "</b></td><td align=\"right\">&nbsp;$betalings_id</td></tr>";
			print "<tr><td colspan=\"2\"><b><hr></b></tr>\n";
			print "<tr class='tableTexting'><td colspan=\"2\"><a href=\"ordre.php?id=$id&returside=$returside&vis_lev_addr=1\">" . findtekst('355|Vis leveringsadresse', $sprog_id) . "</td></tr>\n";
			// Plukliste buttons
			// Plukliste buttons — not applicable when the order is viewed inside a scaffolding case.
			if (!$sag_id) {
				include("../includes/topline_settings.php");
				// Merged conditions to avoid duplicate code for pluklisteEmail check
				if ($visPlukliste) {
					$pluklisteEmail = get_settings_value("pluklisteEmail", "ordre", "");
					$printPopupQuery = nav_popup_query($_GET, $_POST);
					$printReturside = urlencode("../debitor/ordre.php?id=$id&returside=$returside");
					print "<tr><td colspan=\"2\"><hr></td></tr>\n";
					print "<tr><td colspan=\"2\"><p style='text-align: center;'><b>Plukliste</b></p></td></tr>\n";
					print "<tr><td colspan=\"2\" style='border:0;height:10px;'></td></tr>\n";
					print "<tr><td colspan=\"2\" style='border:0;border-radius:4px;text-align:center;'><button type='button' onclick=\"window.location.href='udskriftsvalg.php?{$printPopupQuery}id=$id&valg=-1&formular=9&returside=$printReturside'\" style='$buttonStyle;cursor: pointer; padding: 0.2rem; width: 125px;'>Print plukliste</button></td></tr>\n";
					print "<tr><td colspan=\"2\" style='border:0;height:10px;'></td></tr>\n";
					if ($pluklisteEmail) {
						print "<tr><td colspan=\"2\" style='border:0;text-align:center;'>";
						print "<input type='text' id='plukkommentar1' placeholder='Kommentar...' style='width:100%;margin-bottom:4px;padding:0.2rem;box-sizing:border-box;' class='inputbox'>";
						print "<button type='button' onclick=\"var f=document.createElement('form');f.method='POST';f.action='sendPlukliste.php';var i=document.createElement('input');i.type='hidden';i.name='id';i.value='$id';f.appendChild(i);var k=document.createElement('input');k.type='hidden';k.name='kommentar';k.value=document.getElementById('plukkommentar1').value;f.appendChild(k);document.body.appendChild(f);f.submit();\" style='$buttonStyle;cursor:pointer;padding:0.2rem;width:125px'>Send plukliste</button>";
						print "</td></tr>\n";
					}
				}
				print "<input type=\"hidden\" name=\"lev_navn\" value=\"$lev_navn\">\n";
				print "<input type=\"hidden\" name=\"lev_addr1\" value=\"$lev_addr1\"><input type=\"hidden\" name=\"lev_addr2\" value=\"$lev_addr2\">\n";
				print "<input type=\"hidden\" name=\"lev_postnr\" value=\"$lev_postnr\"><input type=\"hidden\" name=\"lev_bynavn\" value=\"$lev_bynavn\">\n";
				print "<input type=\"hidden\" name=\"lev_kontakt\" value=\"$lev_kontakt\">\n";

			}
		}
		$lev_max = 0;
		$q = db_select("select lev_nr from batch_salg where ordre_id = $id", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['lev_nr'] > $lev_max) {
				$lev_max = $r['lev_nr'];
			}
		}
		if ($lev_max > 0) {
			$printPopupQuery = nav_popup_query($_GET, $_POST);
			$printReturside = urlencode("../debitor/ordre.php?id=$id&returside=$returside");
			print "<tr class='tableTexting2'><td colspan=\"2\">&nbsp;</td></tr>\n";
			for ($levnr = 1; $levnr <= $lev_max; $levnr++) {
				print "<tr><td colspan=\"2\" style='border:0;border-radius:4px;text-align:center;'><button type='button' onclick=\"window.location.href='udskriftsvalg.php?{$printPopupQuery}id=$id&valg=$levnr&formular=3&returside=$printReturside'\" style='$buttonStyle;cursor: pointer; padding: 0.2rem; width: 125px;'>" . findtekst('576|Følgeseddel', $sprog_id) . " $levnr</button></td></tr>\n";
			}
		}
		
		if (!$formularsprog) $formularsprog = 'Dansk';
		($art == 'DO') ? $form_nr = 4 : $form_nr = 5;
		$qtxt = "select * from formularer where formular='$form_nr' and art='5' ";
		$qtxt .= "and lower(sprog)='" . strtolower($formularsprog) . "'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['xa'] == '1') $std_subj = $r['beskrivelse'];
			elseif ($r['xa'] == '2') $std_txt_title = $r['beskrivelse'];
			else {
				if (strpos($std_txt_title, '<br>')) list($std_txt, $tmp) = explode("<br>", $std_txt_title);
				else $std_txt = $std_txt_title;
			}
			($mail_text) ? $std_txt_title = $mail_text : $std_txt_title = str_replace("<br>", "\r\n", $std_txt_title);
		}
		print "</tbody></table></td></tr>\n"; # -< Tabel 2.3
		if ($udskriv_til == 'email') {
			print "<tr><td align=\"center\" colspan=\"3\"><table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\"><tbody>\n"; #Tabel 2.4 ->
			print "<tr><td width=\"120px\">" . findtekst('1476|Mail emne', $sprog_id) . "</td><td><input class = 'inputbox' type = 'text' style=\"width:1000px;\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_subj\" placeholder=\"$std_subj\" value=\"$mail_subj\" onchange=\"javascript:docChange = true;\"></td>";
			if ($bilag) {
				$qtxt_doc = "select id from documents where source = 'debitorOrdrer' and source_id = '$id'";
				$clip = db_fetch_array(db_select($qtxt_doc, __FILE__ . " linje " . __LINE__)) ? 'paper.png' : 'clip.png';
				print "<td title=\"" . findtekst('1455|klik her for at vedhæfte et bilag', $sprog_id) . "\"><a href=\"../includes/documents.php?source=debitorOrdrer&ny=ja&sourceId=$id\"><img style=\"border: 0px solid; width:20px; height:20px;\" src=\"../ikoner/$clip\"></a></td>";
			}
			print "</tr><tr><td valign = 'top'>" . findtekst('585|Mail tekst', $sprog_id) . "</td><td title='$std_txt_title'>";
			if ($mail_text) {
				print "<textarea style=\"width:1000px;\" rows=\"2\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_text\" ";
				print "onchange=\"javascript:docChange = true;\">$mail_text</textarea>\n";
			} else {
				print "<input class = 'inputbox' type = 'text' style=\"width:1000px;\" ";
				print "onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_text\" placeholder=\"$std_txt\" value=\"$mail_text\" onchange=\"javascript:docChange = true;\">";
			}
			print "</td><td><input type=\"submit\" value=\"OK\" name=\"opdat_mailtext\"></td></tr></tbody></table></td></tr>\n"; # <- Tabel 2.4
		}
		print "<tr><td align='center' colspan='3'><table class='dataTableForm' cellpadding='0' cellspacing='0' bordercolor='#FFFFFF' border='1' width='100%'><tbody>\n"; #Tabel 2.5 ->
		//print "<tr><td colspan='7'></td></tr>\n<tr>\n"; # udkommenteret 20140502
		// print "<td align='center' class='tableHeader'><b>Pos.</b></td><td align='center' class='tableHeader'><b>".findtekst('917|Varenr.', $sprog_id)."</b></td>
		print "<td align='center' class='tableHeader'><b>Pos.</b></td><td align='center' class='tableHeader'><b>" . findtekst('917|Varenr.', $sprog_id) . "</b></td>";

		// print "<td align='center' class='tableHeader' style='width:30px;'><b>⋮⋮</b></td><td align='center' class='tableHeader'><b>Pos.</b></td><td align='center' class='tableHeader'><b>".findtekst('917|Varenr.', $sprog_id)."</b></td>";
		// print "<td align='center' class='tableHeader' style=''><b>⋮⋮</b></td>";
		// print "<td align='center' class='tableHeader'><b>Pos.</b></td>";
		// print "<td align='center' class='tableHeader'><b>".findtekst('917|Varenr.', $sprog_id)."</b></td>";
		print "<td align='center' class='tableHeader'><b>" . findtekst('916|Antal', $sprog_id) . "</b></td>";
		print "<td align='center' class='tableHeader'><b>" . findtekst('945|Enhed', $sprog_id) . "</b></td>";
		if ($lagerantal > 1) print "<td class='tableHeader' style='text-align:center'><b>" . findtekst('608|Lager', $sprog_id) . "</b></td>";
		print "<td class='tableHeader' align='center'><b>" . findtekst('914|Beskrivelse', $sprog_id) . "</b></td>";
		print "<td class='tableHeader' align='center'><b>" . findtekst('915|Pris', $sprog_id) . "</b></td>";
		print "<td align='center' class='tableHeader'><b>" . findtekst('428|Rabat', $sprog_id) . "</b></td>";
		// print "<td align='center' class='tableHeader'><b>".findtekst('916|Antal', $sprog_id)."</b></td>";
		// print "<td align=\"center\" class='tableHeader'><b>".findtekst('945|Enhed', $sprog_id)."</b></td>";
		// if ($lagerantal>1) print "<td class='tableHeader' style=\"text-align:center\"><b>".findtekst('608|Lager', $sprog_id)."</b></td>";
		// print "<td class='tableHeader' align=\"center\"><b>".findtekst('914|Beskrivelse', $sprog_id)."</b></td><td class='tableHeader' align=\"center\"><b>".findtekst('915|Pris', $sprog_id)."</b></td><td align=\"center\" class='tableHeader'><b>".findtekst('428|Rabat', $sprog_id)."</b></td>\n";
		#    print "<td align=\"center\"><b>Pos.</b></td><td align=\"center\"><b>Varenr.</b></td><td align=\"center\"><b>Antal</b></td><td align=\"center\"><b>Enhed</b></td><td align=\"center\"><b>Beskrivelse</b></td><td align=\"center\"><b>Pris</b></td><td align=\"center\"><b>Rabat</b></td>";
		if ($procentfakt) print "<td class='tableHeader' align=\"center\"><b>" . findtekst('1481|Procent', $sprog_id) . "</b></td>\n";
		print "<td align=\"center\" class='tableHeader'><b>" . findtekst('2373|I alt', $sprog_id) . "</b></td>\n";
		if (db_fetch_array(db_select("select * from grupper where art = 'PRJ' order by kodenr", __FILE__ . " linje " . __LINE__))) {
			$vis_projekt = 'on';
		}
		if ($vis_projekt && !$projekt[0]) print "<td class='tableHeader' align=\"center\" title=\"" . findtekst('1456|Projektnummer. Vises for ordrelinjer tilknyttet et projekt.', $sprog_id) . "\"><b>Proj.</b></td>\n";
		#		else //print "<td></td>\n"; # udkommenteret 20140502
		if ($genfakt) print "<td class='tableHeader' align=\"center\" title=\"" . findtekst('1457|Kun denne ordre: når dette felt er afmærket udelades ordrelinjen ved genfakturering.', $sprog_id) . "\"><b>" . findtekst('2535|KDO', $sprog_id) . "</b></td>\n";
		if ($omkunde) print "<td class='tableHeader' align=\"center\" title =\"" . findtekst('1458|Hvis feltet vises er kunden underlagt reglerne for omvendt betalingspligt.', $sprog_id) . "\"><b>" . findtekst('2536|O/B', $sprog_id) . "</b></td>";
		print "</tr>\n";
		$x = 0;
		$k_sum = 0;
		if (!$ordre_id) $ordre_id = 0;
		$kostpris[0] = 0;

		$query = db_select("select * from ordrelinjer where ordre_id = '$ordre_id' order by posnr", __FILE__ . " linje " . __LINE__);
		while ($row = db_fetch_array($query)) {
			if (($row['posnr'] > 0)) {
				$x++;
				$linje_id[$x] = $row['id'];
				$vare_id[$x] = $row['vare_id'];
				$posnr[$x] = $x;
				$varenr[$x] = $row['varenr'];
				$lev_varenr[$x] = $row['lev_varenr'];
				$beskrivelse[$x] = $row['beskrivelse'];
				$enhed[$x] = $row['enhed'];
				$lager[$x] = (int)$row['lager'];
				$pris[$x] = (float)$row['pris'];
				$rabat[$x] = (float)$row['rabat'];
				$rabatart[$x] = $row['rabatart'];
				$procent[$x] = $row['procent'];
				$antal[$x] = $row['antal'];
				$momsfri[$x] = $row['momsfri'];
				$varemomssats[$x] = $row['momssats'];
				$folgevare[$x] = $row['folgevare'];
				$saet[$x] = $row['saet'];
				$samlevare[$x] = $row['samlevare'];
				$fast_db[$x] = $row['fast_db'];
				$lineCost[$x] = 0;
				($row['omvbet']) ? $omvbet[$x] = 'checked' : $omvbet[$x] = ''; #omvendt betalingspligt
				if (!$varemomssats[$x] || $varemomssats[$x] > $momssats) $varemomssats[$x] = $momssats;
				if ($momsfri[$x] || $omvbet[$x]) $varemomssats[$x] = 0;
				$serienr[$x] = $row['serienr'];
				$kostpris[$x] = $row['kostpris'];
				if (!$samlevare[$x] || !$vis_saet) $k_sum += $kostpris[$x] * $antal[$x]; #20190625
				$projekt[$x] = (int)$row['projekt'];
				$omvbet[$x] = $row['omvbet'];
				$lev_varenr[$x] = $row['lev_varenr'];
				($row['kdo']) ? $kdo[$x] = 'checked' : $kdo[$x] = '';
				$dbi[$x] = 0;
				#/*
				if (!$brugsamletpris) {
					if ($vare_id[$x]) {
						list($koordpr, $koordnr, $koordant, $koordid, $koordart) = explode(chr(9), find_kostpris($vare_id[$x], $linje_id[$x]));
						$kobs_ordre_pris = explode(",", $koordpr);
						$ko_ant[$x] = count($kobs_ordre_pris);
						$kobs_ordre_id = explode(",", $koordid);
						$kobs_ordre_antal = explode(",", $koordant);
						$kobs_ordre_art = explode(",", $koordart);
						$kostpris[$x] = 0;
						for ($y = 0; $y < $ko_ant[$x]; $y++) {
							$kostpris[$x] += (int)$kobs_ordre_pris[$y];
							if ($valutakurs && $valutakurs != 100) $kostpris[$x] *= 100 / $valutakurs;
						}
						$kostpris[$x] /= $ko_ant[$x]; #20141023
						$lineCost[$x] += $kostpris[$x] * $antal[$x];
						#						$kostsum=$kostpris[$x]*$antal[$x];
						# db_modify("update ordrelinjer set kostpris='$kostpris[$x]' where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
						$dbi[$x] = ($pris[$x] - $kostpris[$x]) * $antal[$x];
						if ($pris[$x] != 0) $dg[$x] = $dbi[$x] * 100 / $pris[$x];
						else $dg[$x] = 0;
						$dk_db[$x] = dkdecimal($dbi[$x], 2);
						$dk_dg[$x] = dkdecimal($dg[$x], 2);


					}
				}
				if (($art == 'DK') && ($antal[$x] < 0)) $bogfor == 0;
				if ($serienr[$x]) {
					$serienumre[$x] = NULL;
					$q2 = db_select("select serienr from serienr where salgslinje_id='$linje_id[$x]' order by serienr", __FILE__ . " linje " . __LINE__);
					while ($r2 = db_fetch_array($q2)) ($serienumre[$x]) ? $serienumre[$x] .= ',' . $r2['serienr'] : $serienumre[$x] = $r2['serienr'];
				}
				#*/
				if ($brugsamletpris && $linje_id[$x]) db_modify("update ordrelinjer set posnr='$x' where id = '$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
			}
		}
		$linjeantal = $x;
		print "<input type=\"hidden\" name=\"linjeantal\" value=\"$x\">\n";
		$totalrest = 0;
		for ($x = 1; $x <= $linjeantal; $x++) {
			$dkantal[$x] = $dk_kostpris[$x] = $lineCost[$x] = 0;
			if (!$vare_id[$x] && $varenr[$x]) { # 20260312 Added $varenr[$x] as it always found a vare_id.
				$qtxt = "select id from varer where varenr = '$varenr[$x]' or varenr_alias = '$varenr[$x]' or stregkode = '$varenr[$x]'";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				if ($r = db_fetch_array($q)) {
					$vare_id[$x] = $r['id'];
				}
			}
			if (($varenr[$x]) && ($vare_id[$x])) {
				$row = db_fetch_array(db_select("select gruppe,provisionsfri from varer where id = '$vare_id[$x]'", __FILE__ . " linje " . __LINE__));
				$provisionsfri[$x] = $row['provisionsfri'];
				$row = db_fetch_array(db_select("select box8,box9 from grupper where art='VG' and kodenr='$row[gruppe]' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
				($row['box8'] == 'on') ? $lagervare = 1 : $lagervare = 0;
				($row['box9'] == 'on') ? $batchvare = 1 : $batchvare = 0;
				if ($rabatart[$x] == 'amount') $ialt = ($pris[$x] - $rabat[$x]) * $antal[$x];
				else $ialt = ($pris[$x] - ($pris[$x] / 100 * $rabat[$x])) * $antal[$x];
				if ($provisionsfri[$x]) {
					// 					if ($art=='DO') $kostsum=$ialt;
				}
				#				if ($valutakurs)$kostsum*=$valutakurs/100; #20140116
				$lineCost[$x] = $kostpris[$x] * $antal[$x];
				$dbi[$x] = $ialt - $lineCost[$x];
				$ialt = afrund($ialt, 3);
				if ($ialt != 0) {
					$dg[$x] = $dbi[$x] * 100 / $ialt;
					$dk_dg[$x] = dkdecimal($dg[$x], 2);
				}
				$dk_kostpris[$x] = dkdecimal($kostpris[$x], 2);
				if ($art == 'DO') {
					$dk_db[$x] = dkdecimal($dbi[$x], 2);
					$dk_lineCost[$x] = dkdecimal($lineCost[$x], 2);
				} else {
					$dk_db[$x] = dkdecimal($dbi[$x] * -1, 2);
					$dk_lineCost[$x] = dkdecimal($lineCost[$x] * -1, 2);
				}
				$dkpris = formatOrderUnitPrice($pris[$x]);
				($rabat[$x]) ? $dkrabat = dkdecimal($rabat[$x], 5) : $dkrabat = NULL;
				$dkprocent = dkdecimal($procent[$x], 2);
				if ($momsfri[$x] != 'on' && !$omvbet[$x]) {
					if ($incl_moms) $dkpris = formatOrderUnitPrice($pris[$x] + $pris[$x] * $varemomssats[$x] / 100);
				}
				if ($antal[$x]) {
					if ($art == 'DK') $dkantal[$x] = dkdecimal($antal[$x] * -1, 2);
					else $dkantal[$x] = dkdecimal($antal[$x], 2);
					if (substr($dkantal[$x], -1) == '0') {
						$dkantal[$x] = substr($dkantal[$x], 0, -1);
					}
					if (substr($dkantal[$x], -1) == '0') {
						$dkantal[$x] = substr($dkantal[$x], 0, -2);
					}
				}
				if ($saet[$x] || $rvnr || $lev_varenr[$x]) {
					$dkrabat = NULL;
					if ($lev_varenr[$x]) $dkpris = NULL;
				}
			} else {
				$antal[$x] = '';
				$dkpris = '';
				$dkrabat = '';
				$dkprocent = '';
				$ialt = '';
			}
			if ($rabat[$x] == 0 && $varenr[$x] == "R") {
				continue;
			}
			$title = var2str($beskrivelse[$x], $id, $posnr[$x], $varenr[$x], $dkantal[$x], $enhed[$x], $dkpris, $dkprocent, $serienr[$x], $varemomssats[$x], $rabat[$x]);
			// print "<tr  class='ordrelinje'  >\n";
			print "<tr class='ordrelinje' bgcolor='$linjebg' style='max-width:800px' data-line-id='$x'>\n";

			// print "<td class='drag-handle' style='cursor: move; text-align: center;'>⋮⋮</td>\n"; // Drag handle

			// print "<td class='drag-handle' style='cursor: move; text-align: center; padding: 4px;'>☰</td>\n";
			print "<input type='hidden' name='linje_id[$x]' value='$linje_id[$x]'>\n";
			print "<input type='hidden' name='posn$x' value='$posnr[$x]'><td align='right'>$posnr[$x]</td>\n";
			print "<input type='hidden' name='vare$x' value='$varenr[$x]'><td>$varenr[$x]<br></td>\n";
			print "<input type='hidden' name='dkan$x' value='" . $dkantal[$x] . "'><td align='right'>$dkantal[$x]<br></td>\n";
			print "<input type='hidden' name='enhed[$x]' value='$enhed[$x]'><td align='right'>$enhed[$x]<br></td>\n";
			print "<input type='hidden' name='lager[$x]' value='$lager[$x]'>";
			if ($lagerantal > 1) {
				$lagerDisplay = $lager[$x];
				for ($l = 0; $l < count($lagernr); $l++) {
					if ($lagernr[$l] == $lager[$x]) {
						$lagerDisplay = $lagernavn[$l];
						break;
					}
				}
				print "<td align='right'>$lagerDisplay<br></td>\n";
			}
			print "<input type='hidden' name='beskrivelse$x' ";
			if (strpos($beskrivelse[$x], '"')) print "value='$beskrivelse[$x]'>";
			else print "value=\"$beskrivelse[$x]\"'>";

			print "<td title='$title'>" . str_replace("\n", "<br>", $beskrivelse[$x]) . "&nbsp;</td>\n";
			print "<input type='hidden' name='pris$x' value='" . dkdecimal($pris[$x], 3) . "'><td align='right' title='" . htmlspecialchars(findtekst('950|Kostpris', $sprog_id), ENT_QUOTES, $charset) . " $dk_kostpris[$x]'>$dkpris<br></td>\n";
			#			print "<input type='hidden' name='pris$x' value='$dkpris'><td align='right'>$dkpris<br></td>\n";
			print "<input type='hidden' name='raba$x' value='" . dkdecimal($rabat[$x], 5) . "'><td align='right'>$dkrabat<br></td>\n";
			print "<input type='hidden' name='proc$x' value='$dkprocent'>";
			if ($procentfakt) print "<td align='right'>$dkprocent<br></td>\n";
			print "<input type='hidden' name='serienr[$x]' value='$serienr[$x]'>\n";
			print "<input type='hidden' name='vare_id[$x]' value='$vare_id[$x]'>\n";
			print "<input type='hidden' name='lev_varenr[$x]' value='$lev_varenr[$x]'>\n";
			print "<input type='hidden' name='kdo[$x]' value='$kdo[$x]'>\n";
			print "<input type='hidden' name='rabatart[$x]' value='$rabatart[$x]'>\n";
			print "<input type='hidden' name='momsfri[$x]' value='$momsfri[$x]'>\n";
			print "<input type='hidden' name='varemomssats[$x]' value='$varemomssats[$x]'>\n";
			print "<input type='hidden' name='samlevare[$x]' value='$samlevare[$x]'>\n";
			print "<input type='hidden' name='folgevare[$x]' value='$folgevare[$x]'>\n";
			print "<input type='hidden' name='omvbet[$x]' value='$omvbet[$x]'>\n";
			print "<input type='hidden' name='saet[$x]' value='$saet[$x]'>\n";
			print "<input type='hidden' name='fast_db[$x]' value='$fast_db[$x]'>\n";
			if ($brugsamletpris) {
				$dbsum = $sum - $k_sum;
			} else $dbsum = $dbsum + $dbi[$x];
			if ($ialt) {
				if ($procentfakt) $ialt *= $procent[$x] / 100;
				if ($varenr[$x]) {
					if ($incl_moms && !$momsfri[$x] && !$omvbet[$x]) {
						$tmp = $ialt + $ialt * $momssats / 100;
					} else $tmp = $ialt;
					if ($brugsamletpris) {
						if ($saet[$x] || $varenr[$x] == $rvnr) {
							if ($lev_varenr[$x]) list($tmp) = explode("|", $lev_varenr[$x], 2);
							else $tmp = '';
						} elseif ($rvnr && $incl_moms) { #20150917
							$tmp = $antal[$x] * ($pris[$x] + $pris[$x] * $momssats / 100);
						}
					}
					if ($art == 'DK' && is_numeric($tmp) && $samlevare[$x] != 'on') $tmp *= -1;
					$tmp = dkdecimal($tmp, 2);
				}
				print "<td align=\"right\" title=\"" . htmlspecialchars(findtekst('950|Kostpris', $sprog_id), ENT_QUOTES, $charset) . " $dk_lineCost[$x] * " . htmlspecialchars(findtekst('8456|DB', $sprog_id), ENT_QUOTES, $charset) . ": $dk_db[$x] * " . htmlspecialchars(findtekst('4989|DG', $sprog_id), ENT_QUOTES, $charset) . ": $dk_dg[$x]%\">" . $tmp . "</td>\n";
			} else print "<td>&nbsp;</td>\n";
			print "<input type=\"hidden\" name=\"projekt[$x]\" value=\"$projekt[$x]\">\n";
			
			if ($vis_projekt && !$projekt[0]) {
				if ($projekt[$x]) {
					$qtxt = "select beskrivelse from grupper where art = 'PROJ' and kodenr='$projekt[$x]'";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					print "<td align=\"right\" title=\"$r[beskrivelse]\">$projekt[$x]</td>\n";
				} else {
					print "<td></td>\n";
				}
			}

			if ($genfakt) {
				print "<td align=\"center\">";
				if ($kdo[$x]) print "<b>&radic;</b>";
				print "</td>";
			}

			if ($omvbet[$x]) $omvbet[$x] = "&radic;";
			if ($omkunde) print "<td align=\"center\">$omvbet[$x]</td>\n";
			if ($kobs_ordre_id[0] && $art != 'DK' && $ko_ant[$x] >= 1) {
				for ($y = 0; $y < $ko_ant[$x]; $y++) {
					$spantekst = "K&oslash;bsordre&nbsp;$kobs_ordre_nr[$y] \n antal:&nbsp;$kobs_ordre_antal[$y]&nbsp;&aacute;&nbsp;" . dkdecimal($kobs_ordre_pris[$y], 2);
					if ($kobs_ordre_art[$y] == 'KO') $link = "../kreditor/ordre.php?id=$kobs_ordre_id[$y]";
					else $link = "../debitor/ordre.php?id=$kobs_ordre_id[$y]";
					print "<td align=\"right\" onClick=\"javascript:k_ordre=window.open('$link','ordre' ,'left=10,top=10,width=800,height=400,scrollbars=yes,resizable=yes,menubar=no,location=no');k_ordre.focus();\"onMouseOver=\"this.style.cursor = 'pointer'\" title=\"'$spantekst'\"><img src=\"../ikoner/opslag.png\"></td>\n";
				}
			} else //print "<td><br></td>\n"; # udkommenteret 20140502
				if ($serienr[$x]) {
					print "<td onClick=\"serienummer($linje_id[$x])\" onMouseOver=\"this.style.cursor = 'pointer'\" align=\"right\" title=\"" . findtekst('1497|Serienummer', $sprog_id) . " \"><img alt=\"" . findtekst('1497|Serienummer', $sprog_id) . "\" src=\"../ikoner/serienr.png\"></td>\n";
				}
		}
		# 20150412
		if ($brugsamletpris) {
			print "<tr><td></td><td></td><td></td><td></td><td>";
			if ($lagerantal > 1) print "</td><td>";
			print "<textarea class=\"autosize inputbox ordreText comment\" id=\"comment\" rows=\"1\" cols=\"58\" ";
			print "name=\"ekstratekst\" onfocus=\"document.forms[0].fokus.value=this.name; var val=this.value; this.value=''; this.value= val;\">";
			print "</textarea></td><td colspan=\"3\"><input style=\"width:100%\" type=\"submit\" name=\"tilfoj\" value=\"" . findtekst('1175|Tilføj', $sprog_id) . "\"></td></tr>";
		}
		#		$tmp=$momssum/100*$momssats; #ellers runder den ned ved v. 0,5 re ??
		#		$moms=afrund($tmp,3);
		$kostpris[0] *= 1;
		if ($b_submit == 'del_ordre' || $b_submit == 'doInvoice') db_modify("update ordrer set sum='$sum',kostpris='$kostpris[0]',moms='$moms' where id='$id'", __FILE__ . " linje " . __LINE__);
		if ($art == 'DK') {
			$sum = $sum * -1;
			$momssum = $momssum * -1;
			$moms = $moms * -1;
		}

		#		$tmp=$momssum/100*$momssats; #ellers runder den ned ved v. 0,5 ??
		#		$moms=afrund($tmp,3);
		$ialt = $sum + $moms;
		print "<tr><td colspan='11'><br></td></tr>\n";
		print "<tr><td colspan='11'><table bordercolor='#FFFFFF' border='1' cellspacing='0' cellpadding='0' width='100%'><tbody>\n"; #Tabel 2.5.1 ->
		print "<tr class='tableTexting'>\n";
		#		print "<td align=\"center\">".dkdecimal($procenttillag,2)."% tillæg ".dkdecimal($tillag,2)." </td>\n";
		print "<td width=\"20%\" align=\"center\">" . findtekst('2372|Nettosum', $sprog_id) . ": " . dkdecimal($sum, 2) . "</td>\n";
		print "<td width=\"20%\" align=\"center\" title=\"" . findtekst('2537|Dækningsbidrag', $sprog_id) . ": " . dkdecimal($dbsum, 2) . "\">";
		if (!$vis_saet) print findtekst('2537|Dækningsbidrag', $sprog_id) . ": " . dkdecimal($dbsum, 2);
		print "</td>\n";
		if ($sum * 1) $dg_sum = ($dbsum * 100 / $sum);
		else $dg_sum = dkdecimal(0, 2);
		print "<td width=\"20%\" align=\"center\" title=\"" . findtekst('2538|Dækningsgrad', $sprog_id) . ": " . dkdecimal($dg_sum, 2) . "%\">";
		if (!$vis_saet) print findtekst('2538|Dækningsgrad', $sprog_id) . ": " . dkdecimal($dg_sum, 2) . "%";
		$confirm1 = findtekst('1523|Dokumentet sendes som email til', $sprog_id);
		print "</td>\n";
		print "<td align=\"center\">" . findtekst('770|Moms', $sprog_id) . ": " . dkdecimal($moms, 2) . "</td>\n";
		print "<td align=\"center\" title=\"" . findtekst('2538|Dækningsgrad', $sprog_id) . ": " . dkdecimal($dg_sum, 2) . "%\">" . findtekst('2373|I alt', $sprog_id) . ": " . dkdecimal($ialt, 2) . "</td>\n";
		print "</tbody></table></td></tr>\n"; #<- Tabel 2.5.1
		print "<tr><td align=\"center\" colspan=\"11\">\n";
		print "<table width=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody><tr>\n"; #Tabel 2.5.2 ->

		$qtxt = "select var_value from settings where var_name='orderNoteEnabled'";
		# MB-107 a webshop line that was not created leaves a warning in the notes; it shows without the setting
		$webshopWarning = db_fetch_array(db_select("select id from ordrer where id='$id' and notes like '%linjen blev ikke oprettet%'", __FILE__ . " linje " . __LINE__));
		if (($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) || $webshopWarning) {
			if ($webshopWarning || $r['var_value']) {
				$qtxt = "select notes from ordrer where id='$id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$orderNoteText = $r['notes'];
				($orderNoteText) ? $color = 'red' : $color = 'black';
				print "<div class='textareaBeholder'>";
				print "<title='" . findtekst('1713|Udvid tekstfeltet ved at hive i hjørnet', $sprog_id) . "'>";
				print "<a href='#nav'><span style='color:$color'>" . findtekst('1712|Bemærkning til ordre', $sprog_id) . "</span></a><br />\n";
				print "<div class='expandable' id='nav'>";
				print "<textarea rows='3'cols='100' name='orderNoteText' onchange='javascript:this.form.submit()'>" . htmlspecialchars((string)$orderNoteText, ENT_QUOTES, $charset) . "</textarea>";
				print "</div>\n";
				print "</div>\n";
			}
		}
		if ($art != 'DK') {
			print "<td align=\"center\"><input type=\"submit\" class=\"button gray medium\" ";
			// print "value=\"".findtekst('1100||Kopier', $sprog_id)."\" name=\"b_submit\" ";
			print "value=\"" . findtekst('1100||Kopier', $sprog_id) . "\" name=\"copy\" ";
			print "title=\"" . htmlspecialchars(findtekst('1459|Kopiér til ny ordre med samme indhold', $sprog_id), ENT_QUOTES, $charset) . "\"></td>\n";
		}
		if ($mail_fakt) $tmp = "value=\"&nbsp;Send&nbsp;\" onclick=\"return confirm('$confirm1 $email')\" title=\"" . findtekst('1460|Send som e-mail med vedhæftet PDF-fil. Andre typer behandlinger er valgt fra \'Udskriv til\'', $sprog_id) . "\"";
		else if ($udskriv_til == "Digitalt") $tmp = "value=\"Send\" title=\"" . findtekst('2539|Send faktura digitalt', $sprog_id) . "\"";
		else $tmp = "value=\"" . findtekst('880|Udskriv', $sprog_id) . "\" title=\"" . findtekst('1461|Åbn et PDF-dokument, som kan gemmes eller viderebehandles på anden vis.', $sprog_id) . "\"";
		print "<td align=\"center\"><input type=\"submit\" class=\"button gray medium\" name=\"print\" $tmp></td>\n";
		if ($art == 'DO' && (strstr($udskriv_til, 'PBS') || db_fetch_array(db_select("select id from pbs_ordrer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__)))) {
			$title = findtekst('3394|PBS-historik', $sprog_id) . " / " . findtekst('3385|Gensend til PBS', $sprog_id);
			print "<td align=\"center\"><input type=\"button\" class=\"button gray medium\" value=\"PBS\" title=\"$title\" ";
			print "onclick=\"pbs_gensend=window.open('pbs_gensend.php?id=$id','pbs_gensend','$jsvars');pbs_gensend.focus();\"></td>\n";
		}
		if (($art != 'DK') && (!$krediteret)) {
			$title = findtekst('1462|Klik her for at oprette en kreditnota, som hel eller delvist krediterer denne faktura. Kreditnotaen oprettes som en kreditnotaordre, som kan redigeres inden bogføring. Eksempelvis hvis kun en enkelt faktureret vare skal krediteres.', $sprog_id);
			print "<td align=\"center\" title=\"$title\"><input type=\"submit\" class=\"button gray medium\" value=\"" . findtekst('1001|Kredit', $sprog_id) . "\" name=\"b_submit\"></td>\n";
		}
		print "</tbody></table></td></tr>\n"; #<- Tabel 2.5.2
		print "</tbody></table></td></tr>\n"; #<- Tabel 2.5
		print "</tbody></table></td></tr>\n"; #<- Tabel 2
		print "</form>\n";
	} else { ############################# ordren er ikke faktureret #################################
		if ($id && $brugervalg && !$ref) {
			print tekstboks('Vælg sælger (Vor ref)'); #20170419
		} elseif ($brugernavn && !$ref) $ref = $brugernavn;
		$disabled = 'disabled';
		if (!$konto_id) { #20150302
			if ($incl_moms) {
				$qtxt = "select box2 from grupper where art = 'SM' ";
				$qtxt .= "order by box2 desc limit 1";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$momssats = $r['box2'];
			}
			$status = 0;
		}
		if ($rvnr || $brugsamletpris) {
			$x = 1;
			$linje_id = array();



			$qtxt = "select id from ordrelinjer where ordre_id = '$id' and saet > 0 and varenr!='$rvnr' order by saet,samlevare,posnr,id";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$linje_id[$x] = $r['id'];
				$x++;
			}
			$qtxt = "select id,saet from ordrelinjer where ordre_id = '$id' and rabat > 0 and varenr!='$rvnr' order by saet,samlevare,posnr,id";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if (!$r['saet']) {
					$linje_id[$x] = $r['id'];
					$x++;
				}
			}
			$qtxt = "select * from ordrelinjer where ordre_id = '$id' order by posnr";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if (!in_array($r['id'], $linje_id)) {
					$linje_id[$x] = $r['id'];
					$x++;
				}
			}
			$qtxt = "select id from ordrelinjer where ordre_id = '$id' and vare_id > '0' and (varenr='$svnr' or varenr='$rvnr')";
			if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) { #20150914 Skal kun afvikles hvis der er rabat eller sæt vnr på ordren.
				$qtxt = "select id,varenr from ordrelinjer where ordre_id = '$id' and vare_id > '0' and varenr='$rvnr'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if ($linje_id[$x] = $r['id']) $x++;
				$qtxt = "select * from ordrelinjer where ordre_id = '$id' order by posnr";
				$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					if ((!$r['saet'] && $r['rabat'] * 1 == 0 && $r['varenr'] != $rvnr) || !$r['varenr']) {
						$linje_id[$x] = $r['id'];
						$x++;
					}
				}
				for ($x = 1; $x <= count($linje_id); $x++) {
					if ($linje_id[$x]) {
						// $qtxt="update ordrelinjer set posnr='$x' where id='$linje_id[$x]'";
						// db_modify($qtxt,__FILE__ . " linje " . __LINE__);
					}
				}
			}
		}
		$qtxt = "select max(antal) as antal from ordrelinjer where ordre_id = '$id' and vare_id > '0'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		($r['antal'] < 0) ? $dan_kn = 1 : $dan_kn = NULL;
		print "<div class=\"ordreform\">\n";
		print "<form name=\"ordre\" action=\"ordre.php?id=$id&amp;sag_id=$sag_id&amp;returside=$returside\" method=\"post\">\n";
		print "<input type=\"hidden\" name=\"order_form_token\" value=\"" . orderFormToken() . "\">\n"; // MB-74
		// Read before the lines are drawn, and printed before the fields each line repeats (max_input_vars).
		if ($id) print "<input type=\"hidden\" name=\"order_lines_drawn\" value=\"" . order_lines_drawn($id) . "\">\n";
		if (function_exists('is_stock_warning_enabled') && is_stock_warning_enabled()) {
			$swTextsJson = json_encode(stock_warning_texts(isset($sprog_id) ? $sprog_id : null), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
			if ($swTextsJson === false) $swTextsJson = '{}';

			print "<script type=\"application/json\" id=\"saldi-sw-texts\">$swTextsJson</script>\n";
			$swJsV = @filemtime(__DIR__ . '/../javascript/orderStockWarningSave.js') ?: time();
			$swPopV = @filemtime(__DIR__ . '/../javascript/stockWarningPopup.js') ?: time();
			print "<script src=\"../javascript/stockWarningPopup.js?v=$swPopV\"></script>\n";
			print "<script src=\"../javascript/orderStockWarningSave.js?v=$swJsV\"></script>\n";
			// Pre-approved markers (same as in the other form path) -- prevents the
			// popup from re-firing for varenrs that already have an active approval
			// on this order. Uses a distinct field name so the server-side log
			// writer never treats it as a real, user-entered note.
			if ($id) {
				$qPre2 = db_select(
					"select distinct sw.varenr " .
					"from order_stock_warning_log sw " .
					"join ordrelinjer ol on ol.id = sw.linje_id " .
					"where sw.ordre_id = '$id' and sw.varenr is not null and sw.varenr <> ''",
					__FILE__ . " linje " . __LINE__
				);
				while ($rPre2 = db_fetch_array($qPre2)) {
					$preVnr2 = htmlspecialchars($rPre2['varenr'], ENT_QUOTES);
					print "<input type=\"hidden\" name=\"stock_warning_preapproved[$preVnr2]\" value=\"1\">\n";
				}
			}
		}
		print '<input type="hidden" name="dragdrop_json" id="dragdrop_json">';
		print "<input type=\"hidden\" name=\"update_positions\" value=\"0\" id=\"update_positions\">\n"; #20140716
		print '<input type="hidden" name="dragdrop_json" id="dragdrop_json">';
		print "<input type=\"hidden\" name=\"ordrenr\" value=\"$ordrenr\">\n";
		print "<input type=\"hidden\" name=\"status\" value=\"$status\">\n";
		print "<input type=\"hidden\" name=\"id\" value=\"$id\">\n";
		print "<input type=\"hidden\" name=\"art\" value=\"$art\">\n";
		print "<input type=\"hidden\" name=\"kred_ord_id\" value=\"$kred_ord_id\">\n";
		print "<input type=\"hidden\" name=\"sag_id\" value=\"$sag_id\">\n"; #20140507-1
		print "<input type=\"hidden\" name=\"afd_lager\" value=\"$afd_lager\">\n";
		print "<input type=\"hidden\" name=\"konto_id\" value=\"$konto_id\">\n";
		if ($art == 'OT') { // Når input fields er 'disabled' bliver de ikke opdateret, derfor tilføjes hidden fields #20140716
			print "<input type=\"hidden\" name=\"kontonr\" value=\"$kontonr\">\n";
			print "<input type=\"hidden\" name=\"ref\" value=\"$ref\">\n";
			print "<input type=\"hidden\" name=\"performed_by\" value=\"" . htmlspecialchars((string) $performed_by, ENT_QUOTES, 'UTF-8') . "\">\n";
			print "<input type=\"hidden\" name=\"procenttillag\" value=\"" . dkdecimal($procenttillag, 2) . "\">";

			print "<input type=\"hidden\" name=\"felt_1\" style=\"width:200px\" value=\"$felt_1\">\n";
			print "<input type=\"hidden\" name=\"felt_2\" style=\"width:200px\" value=\"$felt_2\">\n";
			print "<input type=\"hidden\" name=\"felt_3\" style=\"width:200px\" value=\"$felt_3\">\n";
			print "<input type=\"hidden\" name=\"felt_4\" style=\"width:200px\" value=\"$felt_4\">\n";
			print "<input type=\"hidden\" name=\"felt_5\" style=\"width:200px\" value=\"$felt_5\">\n";

			print "<input type=\"hidden\" name=\"lev_navn\" value=\"$lev_navn\">\n";
			print "<input type=\"hidden\" name=\"lev_addr1\" value=\"$lev_addr1\"><input type=\"hidden\" name=\"lev_addr2\" value=\"$lev_addr2\">\n";
			print "<input type=\"hidden\" name=\"lev_postnr\" value=\"$lev_postnr\"><input type=\"hidden\" name=\"lev_bynavn\" value=\"$lev_bynavn\">\n";
			print "<input type=\"hidden\" name=\"lev_kontakt\" value=\"$lev_kontakt\">\n";
			print "<input type=\"hidden\" name=\"delivery_address_id\" id=\"delivery_address_id\" value=\"\">\n";
		}
		#intiering af variabler
		$antal_ialt = 0; #10.10.2007
		$leveres_ialt = 0; #10.10.2007
		$tidl_lev_ialt = 0; #10.10.2007
		$konto_id *= 1;
		$r = db_fetch_array(db_select("select * from adresser where id=$konto_id", __FILE__ . " linje " . __LINE__));

		if (!empty($r) || $r == false) {
			#$k_firmanavn     = if_isset($r['firmanavn']); #20210719 	
			$k_firmanavn     = if_isset($r, NULL, 'firmanavn'); #20210719 	
			$k_addr1         = if_isset($r, NULL, 'addr1');
			$k_addr2         = if_isset($r, NULL, 'addr2');
			$k_postnr        = if_isset($r, NULL, 'postnr');
			$k_land          = if_isset($r, NULL, 'land');
			$k_bynavn        = if_isset($r, NULL, 'bynavn');
			$k_cvrnr         = if_isset($r, NULL, 'cvrnr');
			$k_betalingsbet  = if_isset($r, NULL, 'betalingsbet');
			$k_betalingsdage = if_isset($r, NULL, 'betalingsdage');
			$k_email         = if_isset($r, NULL, 'email');
			$k_ean           = if_isset($r, NULL, 'ean');
			$k_institution   = if_isset($r, NULL, 'institution');
		}

		// Query til kunde kontakt
		$x = 0; #20140826
		$a_email[$x] = $a_kontakt = array();
		$q = db_select("select * from ansatte where konto_id='$konto_id' order by posnr", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$a_kontakt[$x] = htmlspecialchars($r['navn']);
			$a_mobil[$x] = $r['mobil'];
			$a_email[$x] = $r['email'];
			$x++;
		}
		##### pile ######## tilfoejet 20080210
		$alerttekst = findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id);
		$spantekst = findtekst('198|Klik her for at skifte til forrige ordre på ordrelisten - husk at gemme eventuelle ændringer først.', $sprog_id);

		if ($menu == 'T') {
			$widthTable = 'width=100%';
			$styleTable = "class='dataTableForm'";
		} else {
			$widthTable = '';
			$styleTable = "bordercolor=\"#FFFFFF\" border=\"1\"";
		}
		print "<table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\" valign = \"top\"><tbody>\n"; #Tabel 3 ->

		if ($prev_id)  print "<tr><td width=\"50%\" title=\"$spantekst\" class='imgNoTextDeco' style='margin-left: 5px;'><a href=\"javascript:confirmClose('ordre.php?id=$prev_id&returside=$returside','$alerttekst')\"><img class='imgInvert imgFade' src=\"../ikoner/left.png\" style=\"border: 0px solid; width: 15px; height: 15px;\"></a></span></td>\n";
		else print "<tr><td width=\"50%\"></td>\n";
		$spantekst = findtekst('199|Klik her for at skifte til næste ordre på ordrelisten - husk at gemme eventuelle ændringer først.', $sprog_id);
		if ($next_id) print "<td width=\"50%\" align=\"right\" title=\"$spantekst\" class='imgNoTextDeco' style='padding-right: 5px;'><a href=\"javascript:confirmClose('ordre.php?id=$next_id&returside=$returside','$alerttekst')\"><img class='imgInvert imgFade' src=\"../ikoner/right.png\" style=\"border: 0px solid; width: 15px; height: 15px;\"></a></span></td></tr>\n";
		else print "<tr><td width=\"50%\"></td>\n";
		print "</tbody></table>\n"; # <- Tabel 3
		##### pile ########
		print "<table cellpadding=\"0\" cellspacing=\"0\" $styleTable $widthTable style='margin: 0 auto;' valign=\"top\"><tbody>\n"; #Tabel 4 ->
		$ordre_id = $id;
		$ret = 0;
		($art == 'OT') ? $disabled = "disabled='disabled'" : $disabled = NULL; #20140716
		print "<tr><td width=\"31%\"><table cellpadding=\"0\" style='margin-left: auto; margin-right: auto;' cellspacing=\"0\" border=\"0\">\n"; #Tabel 4.1 ->
		print "<tr><td witdh=\"100\">" . findtekst('43|Kontonr.', $sprog_id) . "</td><td colspan=\"2\">\n";
		if (trim($kontonr)) {
			include("../includes/topline_settings.php");
			if ($status > 2 || !$id) {
				print "<input class='inputbox' type='text' style='width:200px;background-color:#ddd;' name='kontonr' ";
				print "readonly='readonly' onfocus='document.forms[0].fokus.value=this.name;' value=\"$kontonr\" $disabled>\n";
			} elseif (isset($_GET['swap_account']) && $_GET['swap_account']) {
				print "<input class='inputbox' type='text' style='width:150px;background-color:#ddd;' name='newAccountNo'";
				print "onfocus='document.forms[0].fokus.value=this.name;' placeholder='$kontonr' value=''>";
				print "<input type='hidden' name='kontonr' value='$kontonr'>";
				$title = findtekst('1463|Klik her for at skifte kunde på denne ordre', $sprog_id);
				print "<a style='text-decoration: none' href='ordre.php?id=$id&amp;sag_id=$sag_id&amp;returside=$returside&art=$art&swap_account=swap'>";
				print "<input class='button gray small' type='submit' title='$title' value=" . findtekst('436|Skift', $sprog_id) . " style='$buttonStyle; width:50px;'>";
				$fokus = 'newAccountNo';
			} else {
				print "<input class='inputbox' type='text' readonly='readonly' style='width:130px;background-color:#ddd;' name='kontonr'";
				print "onfocus='document.forms[0].fokus.value=this.name;' value=\"$kontonr\">";
				$title = findtekst('1463|Klik her for at skifte kunde på denne ordre', $sprog_id);
				print "<a style='text-decoration: none' href='ordre.php?id=$id&amp;sag_id=$sag_id&amp;returside=$returside&art=$art&swap_account=swap'>";
				// print "<a style='text-decoration: none' href='ordre.php?id=$id&returside=$returside'>";
				print "<button class='button gray small' type='button' title='$title' style='$buttonStyle; width:70px;'>" . findtekst('436|Skift', $sprog_id) . "";
			}
		} else {
			print "<input class='inputbox' type='text' style='width:200px' name='kontonr' onfocus='document.forms[0].fokus.value=this.name;'";
			print "value=\"$kontonr\" onchange='javascript:docChange = true;'>";
		}
		print "</td></tr>\n";
		if ($firmanavn == $k_firmanavn) $tekstcolor = "#444444";
		else {
			$tekstcolor = "#ff0000";
			$ret = 1;
		};
		print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_firmanavn\">" . findtekst('28|Firmanavn', $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"firmanavn\" onfocus=\"document.forms[0].fokus.value=this.name;\"  value=\"$firmanavn\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		if ($addr1 == $k_addr1 && $addr2 == $k_addr2) $tekstcolor = "#444444";
		else {
			$tekstcolor = "#ff0000";
			$ret = 1;
		};
		$txt140 = findtekst('140|Adresse', $sprog_id);
		print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_addr1,$k_addr2\">$txt140</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"addr1\" onfocus=\"document.forms[0].fokus.value=this.name;\"  value=\"$addr1\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		print "<tr><td></td><td colspan=\"2\" style=\"color:$tekstcolor;\" ><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"addr2\" onfocus=\"document.forms[0].fokus.value=this.name;\"  value=\"$addr2\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		if ($postnr == $k_postnr) $tekstcolor = "#444444";
		else {
			$tekstcolor = "#ff0000";
			$ret = 1;
		};
		print "<tr><td><span style=\"color:$tekstcolor;\" title=\"$k_postnr\">" . findtekst('650|Postnr.', $sprog_id) . "</span> &amp; ";
		if ($bynavn == $k_bynavn) $tekstcolor = "#444444";
		else {
			$tekstcolor = "#ff0000";
			$ret = 1;
		};
		$txt46 = findtekst('46|By', $sprog_id);
		print "<span style=\"color:$tekstcolor;\" title=\"$k_bynavn\">$txt46</span></td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:45px;\" name=\"postnr\" onfocus=\"document.forms[0].fokus.value=this.name;\"  value=\"$postnr\" onchange=\"javascript:docChange = true;\" $disabled><input class = 'inputbox' type = 'text' style=\"width:152px;margin-left:3px;\" name=\"bynavn\" onfocus=\"document.forms[0].fokus.value=this.name;\" value=\"$bynavn\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		if ($land == $k_land) $tekstcolor = "#444444";
		else {
			$tekstcolor = "#ff0000";
			$ret = 1;
		};
		print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_land\">" . findtekst('593|Lande', $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"land\" onfocus=\"document.forms[0].fokus.value=this.name;\"  value=\"$land\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		if (!$sag_id && count($a_kontakt) <= 1) { #20140826 #20260409 show dropdown when multiple contacts
			print "<tr><td>" . findtekst('2530|Att.', $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"kontakt\" onfocus=\"document.forms[0].fokus.value=this.name;\" value=\"$kontakt\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		} else { #20260807 editable contact field with suggestions
			if (empty($kontakt) && count($a_kontakt) > 0) $kontakt = $a_kontakt[0]; # default to first contact
			print "<script language=\"javascript\" type=\"text/javascript\">\n";
			print "var kontaktTlfMap = {};\n";
			for ($y = 0; $y < count($a_kontakt); $y++) {
				$jsName = json_encode(html_entity_decode($a_kontakt[$y], ENT_QUOTES, 'UTF-8'));
				$jsTlf = json_encode(html_entity_decode($a_mobil[$y], ENT_QUOTES, 'UTF-8'));
				print "kontaktTlfMap[$jsName] = $jsTlf;\n";
			}
			print "</script>\n";
			print "<tr><td>" . findtekst('2530|Att.', $sprog_id) . "</td><td colspan=\"2\">";
			print "<input class='inputbox' type='text' name='kontakt' id='kontakt_input' list='kontakt_options' style=\"width:200px\" value=\"$kontakt\" onchange=\"javascript:docChange = true;\" $disabled>\n";
			print "<datalist id='kontakt_options'>\n";
			for ($y = 0; $y < count($a_kontakt); $y++) {
				print "<option value=\"$a_kontakt[$y]\"></option>\n";
			}
			print "</datalist>\n";
			print "</td></tr>\n";
			print "<tr><td>" . findtekst('2530|Att.', $sprog_id) . " " . strtolower(findtekst('49|Tlf', $sprog_id)) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"kontakt_tlf\" id=\"kontakt_tlf\" onfocus=\"document.forms[0].fokus.value=this.name;\" value=\"$kontakt_tlf\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<script language=\"javascript\" type=\"text/javascript\">
							$('#kontakt_input').on('input change', function () {
								var val = $(this).val();
								if (kontaktTlfMap.hasOwnProperty(val)) {
									$('#kontakt_tlf').val(kontaktTlfMap[val]);
								}
								docChange = true;
							});
						</script>\n";
		}
		if (!$kundeordnr) $kundeordnr = '';
		$kundeordnr_display = (is_numeric($kundeordnr) ? intval($kundeordnr) : $kundeordnr);
		print "<tr><td title=\"" . findtekst('1464|Kundens ordrenummer som refererence', $sprog_id) . "\">" . findtekst('1092|Kundeordre', $sprog_id) . "</td>";
		print "<td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" name=\"kundeordnr\" ";
		print "onfocus=\"document.forms[0].fokus.value=this.name;\" value=\"$kundeordnr_display\" ";
		print "onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		if ($cvrnr != $k_cvrnr || $ean != $k_ean || ($email != $k_email && substr($email, 0, 11) != "debitoripad") || $institution != $k_institution) $ret = 1;
		if ($ret) {
			print "<!-- 1062 Klik her for at synkronisere debitorkort med debitor-informationer fra ordren -->\n";
			print "<tr><td></td><td align=\"center\">
				   <a href=\"sync_stamkort.php?konto_id=$konto_id&ordre_id=$id&retning=op\">
        		   <img src=\"../ikoner/up.png\" title=\"" . findtekst('1062|Klik her for at synkronisere debitorkort med debitor-informationer fra ordren', $sprog_id) . "\" style=\"border: 0px solid; width: 25px; height: 25px;\">
				   </a></td>";
			print "<!-- 1063 Klik her for at synkronisere ordren med debitor-informationer fra debitorkort -->\n";
			print "<td align=\"center\"><a href=\"sync_stamkort.php?konto_id=$konto_id&ordre_id=$id&retning=ned\">
        		   <img src=\"../ikoner/down.png\" title=\"" . findtekst('1063|Klik her for at synkronisere ordren med debitor-informationer fra debitorkort', $sprog_id) . "\" 
				   style=\"border: 0px solid; width: 25px; height: 25px;\"></a></td></tr>\n";
		}
		print "</tbody></table></td>\n\n"; # <- Tabel 4.1
		print "<td width=\"38%\"><table cellpadding=\"0\" cellspacing=\"0\"  style='margin-left: auto; margin-right: auto;'  border=\"0\" width=\"250\">\n"; #Tabel 4.2 ->
		($cvrnr == $k_cvrnr) ? $tekstcolor = "#444444" : $tekstcolor = "#ff0000";
		print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_cvrnr\">" . findtekst('376|CVR-nr.', $sprog_id) . "</td><td><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"cvrnr\" value=\"$cvrnr\" onchange=\"javascript:docChange = true;\" $disabled></td>\n";
		($ean == $k_ean) ? $tekstcolor = "#444444" : $tekstcolor = "#ff0000";
		print "<td>&nbsp;</td><td style=\"color:$tekstcolor;\">" . findtekst('379|EAN-nr.', $sprog_id) . "</td><td><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"ean\" value=\"$ean\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		print "<tr><td>" . findtekst('49|Tlf', $sprog_id) . "</td>";
		print "<td><input class='inputbox' style='text-align:left;width:130px' type='text' name='phone' ";
		print "value=\"$phone\" onchange='javascript:docChange = true;' $disabled></td>\n";
		($institution == $k_institution) ? $tekstcolor = "#444444" : $tekstcolor = "#ff0000";
		print "<td></td><td style=\"color:$tekstcolor;\" title=\"$k_institution\">" . findtekst('55|Institution', $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"institution\" value=\"$institution\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		($email == $k_email) ? $tekstcolor = "#444444" : $tekstcolor = "#ff0000";
		if (!$sag_id) { #20160303
			$debitoripad = get_settings_value("debitoripad", "ordre", "off");
			if ($debitoripad === "on") {
				print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_email\">" . findtekst('52|E-mail', $sprog_id) . "<svg onclick=\"document.location.href = '../debitoripad/choose.php?id=$ordre_id'\" title=\"" . findtekst('2540|Send til en debitor iPad', $sprog_id) . "\" xmlns=\"http://www.w3.org/2000/svg\" height=\"14px\" viewBox=\"0 -960 960 960\" width=\"24px\" fill=\"#090909\"><path d=\"m600-200-56-57 143-143H300q-75 0-127.5-52.5T120-580q0-75 52.5-127.5T300-760h20v80h-20q-42 0-71 29t-29 71q0 42 29 71t71 29h387L544-624l56-56 240 240-240 240Z\"/></svg></td><td><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"email\" value=\"$email\" onchange=\"javascript:docChange = true;\"></td>\n";
			} else {
				print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_email\">" . findtekst('52|E-mail', $sprog_id) . "</td><td><input class=\"inputbox\" type=\"text\" style=\"width:130px\" name=\"email\" value=\"$email\" onchange=\"javascript:docChange = true;\"></td>\n";
			}
		} else {
			print "<tr><td style=\"color:$tekstcolor;\" title=\"$k_email\">" . findtekst('52|E-mail', $sprog_id) . "</td><td><div class=\"ddbox2\"><input class=\"inputbox ddtext2\" type = 'text' name=\"email\" id=\"Textbox2\" value=\"$email\" onchange=\"javascript:docChange = true;\">\n";
			print "<select name=\"DropDownExTextbox2\" id=\"DropDownExTextbox2\" tabindex=\"1000\" class=\"inputbox ddselect2\">\n";
			if ($k_email) {
				print "<option value=\"$k_email\">" . findtekst('35|Kunde', $sprog_id) . ": $k_email</option>\n";
				print "<option style=\"font-size: 1px; background-color: #cccccc;\" disabled></option>";
			}
			for ($y = 0; $y < count($a_email); $y++) {
				print "<option value=\"$a_email[$y]\">$a_kontakt[$y]:&nbsp;&nbsp;$a_email[$y]</option>\n";
			}
			print "<option>&nbsp;</option>\n";
			print "</select></div></td>\n";

			print "<script language=\"javascript\" type=\"text/javascript\">
			
							DropDownIndexClear(\"DropDownExTextbox2\");
							
							$('#DropDownExTextbox2').on('change', function () {
									
									var select = $(this).find('option:selected').val()
									$('#Textbox2').val(select)
									DropDownIndexClear(\"DropDownExTextbox2\");
							});
							
						</script>\n";
		}
		print "<td>&nbsp;</td><td>" . findtekst('880|Udskriv', $sprog_id) . " " . findtekst('904|til', $sprog_id) . "</td>\n";
		if (!$udskriv_til) {
			if ($mail_fakt) $udskriv_til = "email";
			#      if ($oio_fakt) $udskriv_til="oioxml";
			if ($lev_pbs_nr) {
				if ($pbs) $udskriv_til = "PBS";
			}
		}
		print "<td><select class = 'inputbox' style=\"width:130px\" name=\"udskriv_til\">\n";
		if (!$udskriv_til) $udskriv_til = "PDF";
		if ($showLocalPrint && $localPrint == 'on') {
			$udskriv_til = 'localPrint';
			print "<option value=\"localPrint\">" . findtekst('2531|Lokal printer', $sprog_id) . "</option>\n";
		} elseif ($udskriv_til == "PBS" && $lev_pbs != 'B') {
			print "<option value=\"PBS\">PBS</option>\n";
		} else {
			print "<option value=\"" . htmlspecialchars((string) $udskriv_til, ENT_QUOTES, $charset) . "\">" . orderPrintToLabel($udskriv_til, $sprog_id) . "</option>\n";
		}
		if ($udskriv_til != "PDF") print "<option>PDF</option>\n";
		if ($showLocalPrint && $localPrint != 'on') print "<option value='localPrint'>" . findtekst('2531|Lokal printer', $sprog_id) . "</option>\n";
		if ($udskriv_til != "PDF-tekst") print "<option value='PDF-tekst' title=\"" . findtekst('1448|Udskrives som PDF uden baggrund', $sprog_id) . "\">" . findtekst('1449|PDF-tekst', $sprog_id) . "</option>\n";
		if ($udskriv_til != "email") print "<option value='email' title=\"" . findtekst('1450|Sendes som PDF via e-mail', $sprog_id) . "\">" . findtekst('652|E-mail', $sprog_id) . "</option>\n";
		if ($udskriv_til != "ingen") print "<option value='ingen'>" . findtekst('2541|Ingen', $sprog_id) . "</option>\n"; #PHR 20170501
		#		if ($udskriv_til!="oioxml") print "<option title=\"Kun ved fakturering/kreditering.\">oioxml</option>\n"; #PHR 20090803
		#if ($udskriv_til!="oioubl") print "<option value='oioubl' title=\"".findtekst('1451|Kun ved fakturering/kreditering.', $sprog_id)."\">oioubl</option>\n"; #PHR 20090803
		if ($udskriv_til != "Digitalt") print "<option value='Digitalt' title='" . findtekst('1451|Kun ved fakturering/kreditering', $sprog_id) . "'>" . findtekst('2532|Digitalt', $sprog_id) . "</option>\n"; #PBLM 12/06-2023
		#		if ($udskriv_til!="edifakt") print "<option title=\"Kun ved fakturering/kreditering.\">edifakt</option>\n"; #PHR 20140201
		if ($udskriv_til != "historik" && db_fetch_array(db_select("select * from grupper where ART = 'bilag' and (box6='on' or (box1 !='' and box2 !='' and box3 !=''))", __FILE__ . " linje " . __LINE__))) {
			print "<option title=\"" . findtekst('1453|Gem en kopi og vedhæft kundens historik', $sprog_id) . "\">" . findtekst('907|Historik', $sprog_id) . "</option>\n";
		}
		(is_numeric($pbs_nr)) ? $tmp = $pbs_nr : $tmp = 0;
		# 20120822
		if ($lev_pbs_nr) {
			if ($lev_pbs == 'L') {
				if ($tmp) print "<option value=\"PBS\">PBS</option>\n";
			} else {
				if ($udskriv_til != "PBS" && $lev_pbs != 'B') print "<option value=\"PBS_FI\">PBS</option>\n";
				elseif ($tmp && $udskriv_til != "PBS" && $lev_pbs == 'B') print "<option title=\"" . findtekst('1452|Opkræves via betalingsservice', $sprog_id) . "\">PBS</option>\n";
			}
		}
		print "</SELECT></td></tr>\n";
		if (db_fetch_array(db_select("select distinct sprog from formularer where sprog != 'Dansk'", __FILE__ . " linje " . __LINE__))) {
			print "<tr><td title=\"" . findtekst('1468|Sprog som skal anvendes på dokumenter som tilbud, ordrer, fakturaer med videre.', $sprog_id) . "\">" . findtekst('571|Baggrund', $sprog_id) . "</span></td>\n";
			print "<td><select class='inputbox' style=\"width:130px\" name=\"sprog\">\n";

			$q = db_select("select distinct sprog from formularer order by sprog", __FILE__ . " linje " . __LINE__);
			$found = false;

			while ($r = db_fetch_array($q)) {
				$display_sprog = bg_display_name($r['sprog']);
				if ($r['sprog'] == $formularsprog && !$found) {
					print "<option value=\"$r[sprog]\" selected>$display_sprog</option>\n";
					$found = true; 
				} else {
					print "<option value=\"$r[sprog]\">$display_sprog</option>\n";
				}
			}

			print "</select></td>";

		} else print "<tr><td colspan=\"2\"></td>";

		print "<tr><td>" . findtekst('1095|Momssats', $sprog_id) . "</td><td>";
		print "<input class='inputbox' style='text-align:right;width:60px' type='text' name='momssats' ";
		print "value=\"" . dkdecimal($momssats, 2) . "\" onchange='javascript:docChange = true;' $disabled>%</td></tr>\n";
		/*
    	print "<tr><td colspan=2>Send pr. mail&nbsp;</td><td><input class = 'inputbox' type=\"checkbox\" name=\"mail_fakt\" onchange=\"javascript:docChange = true;\" $mail_fakt></td>\n";
		if ($lev_pbs_nr) {
			if ($pbs == "FI") $pbs_fi='checked';
			elseif ($pbs == "BS") $pbs_bs='checked';
			$title="PBS udsender FI indbetalingskort";
			if (!$pbs_bs) { #naeste linje ingen apostrof omkring $pbs_fi
        print "<td colspan=\"2\" title=\"$title\">Faktura via PBS (FI)</td><td title=\"$title\"><input class = 'inputbox' type=\"checkbox\" name=\"pbs_fi\" $pbs_fi onchange=\"javascript:docChange = true;\"></td></tr>\n";
				if ($pbs_nr && !$pbs_fi) print "<tr><td colspan=\"2\"><td>\n";
			}
			$title="Opkr&aelig;ves via PBS betalingsservice";
			if ($pbs_nr && !$pbs_fi) print "<td colspan=\"2\" title=\"$title\">Opkr&aelig;v via PBS (BS)</td><td title=\"$title\"><input class = 'inputbox' type=\"checkbox\" name=\"pbs_bs\" \"$pbs_bs\" onchange=\"javascript:docChange = true;\"></td></tr>\n";
		} else print "</tr>\n";
		*/
		if (!$hurtigfakt && $status <= 1) $std_bilag = "tilbud";
		elseif ($status <= 2) $std_bilag = "ordrer";
		elseif ($status >= 4) $std_bilag = "faktura";
		else $std_bilag = NULL;

		if ($std_bilag && !file_exists("../logolib/" . $db_id . "/" . $std_bilag . "_bilag.pdf")) $std_bilag = NULL;

		($mail_bilag == 'on') ? $checked = "checked='checked'" : $checked = NULL;
		if ($std_bilag && $udskriv_til == "email") {
			$titletext = findtekst('1466|Afmærk her for at medsende standard bilag', $sprog_id);
			print "<tr><td title='$titletext'>" . findtekst('1467|Mail bilag', $sprog_id) . "</td><td title='$titletext'><input type=\"checkbox\" name=\"mail_bilag\" $checked></td>"; #20131122 Checkbox til mail_bilag
		} else print "<tr><td colspan=\"2\"><input type=\"hidden\" name=\"mail_bilag\" value=\"$mail_bilag\"></td>";
		if ($procentvare) print "<td>&nbsp;</td><td>" . findtekst('683|Procenttillæg', $sprog_id) . "&nbsp;</td><td><input class = 'inputbox' style=\"text-align:right;width:35px\" type = 'text' name=\"procenttillag\" value=\"" . dkdecimal($procenttillag, 2) . "\" onchange=\"javascript:docChange = true;\" $disabled>%</td></tr>\n";
		else print "</tr>\n";
		print "<tr><td colspan=\"5\"><hr></td></tr>\n";
		print "<tr><td width=\"20%\">" . findtekst('1096|Ordredato', $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"ordredato\" value=\"$ordredato\" onchange=\"javascript:docChange = true;\" $disabled></td>\n";
		if ($hurtigfakt == 'on') print "<td></td></tr>\n";
		else {
			if ($art == 'DK') print "<td title=\"" . findtekst('1469|Dato for returnering', $sprog_id) . "\">" . findtekst('941|Modt. dato', $sprog_id) . "</td>";
			else print "<td title=\"" . findtekst('886|Dato for levering', $sprog_id) . "\">" . findtekst('550|Lev. dato', $sprog_id) . "</td>";
			print "<td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"levdato\" value=\"$levdato\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
		}
		if ($fakturadato || $status > 0) {
			$dd = dkdato(default_invoice_date($id));
			print "<tr><td ";
			if ($art != 'DK') print "title=\"" . findtekst('1094|Fakturadato', $sprog_id) . "\">" . findtekst('883|Fakt. dato', $sprog_id) . "";
			else print "title=\"" . findtekst('1470|Dato for kreditnota', $sprog_id) . "\">" . findtekst('1471|KN. dato', $sprog_id) . "";
			print "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:130px\" placeholder=\"$dd\" name=\"fakturadato\" value=\"$fakturadato\" onchange=\"javascript:docChange = true;\"></td>\n";
			$tmp = findtekst('1476|Mail emne', $sprog_id);
			if ($art == 'DO') print "<td width=\"20%\" title=\"$tmp\">" . findtekst('82|Genfakturer', $sprog_id) . "</span></td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:130px\" name=\"genfakt\" value=\"$genfakt\" onchange=\"javascript:docChange = true;\"></td>\n";
		}
		$kontobet = array('Efterkrav', 'Forud', 'Netto', 'Lb. md.');
		print "<tr><td>" . findtekst('935|Betaling', $sprog_id) . "</td>\n";
		if ($vis_saet) {
			$r = db_fetch_array(db_select("select box3,box4,box5 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
			$pos_afd = explode(chr(9), $r['box3']); #20170421
			$kortantal = $r['box4'] * 1;
			$korttyper = explode(chr(9), $r['box5']);
			if ($art == 'DK') { #20180822
				$betalingsdage = '0';
				if ($felt_1 == 'Konto') $betalingsbet = 'Konto';
				elseif ($felt_1 == 'Kontant') $betalingsbet = 'Kontant';
				elseif (in_array($felt_1, $korttyper) || $felt_1 == 'Betalingskort') $betalingsbet = 'Kreditkort';
				print "<td>";
				print "<input type='hidden' name='betalingsbet' value='$betalingsbet'>";
				print "<input type='hidden' name='betalingsdage' value='0'>";
				print orderPaymentTermLabel($betalingsbet, $sprog_id);
				print "</td>";
				if ($betalingsbet == 'Netto') print "<td></td>";
			} else {
				if ($felt_1 == 'Konto') { # Rettet 20181218 
					if (!in_array($betalingsbet, $kontobet)) {
						$qtxt = "select betalingsbet,betalingsdage from adresser where id='$konto_id'";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						$betalingsbet = $r['betalingsbet'];
						$betalingsdage = $r['betalingsdage'];
					}
					if (!in_array($betalingsbet, $kontobet)) $betalingsbet = 'Netto';
					print "<td colspan='2'><select class = 'inputbox' style=\"width:96px\" name='betalingsbet'>";
					for ($x = 0; $x < count($kontobet); $x++) {
						if ($kontobet[$x] == $betalingsbet) print "<option value='$kontobet[$x]'>" . orderPaymentTermLabel($kontobet[$x], $sprog_id) . "</option>";
					}
					for ($x = 0; $x < count($kontobet); $x++) {
						if ($kontobet[$x] != $betalingsbet) print "<option value='$kontobet[$x]'>" . orderPaymentTermLabel($kontobet[$x], $sprog_id) . "</option>";
					}
					print "</select>&nbsp;";
					print "<input type='text' style='text-align:right;width:25px' name='betalingsdage' value='$betalingsdage'></td>";
				} elseif ($felt_1 == 'Kontant') $betalingsbet = 'Kontant';
				elseif (in_array($felt_1, $korttyper)) $betalingsbet = 'Kreditkort';
				if ($felt_1 != 'Konto') {
					$betalingsdage = 0;
					print "<td colspan='2'>" . orderPaymentTermLabel($betalingsbet, $sprog_id);
					print "<input type='hidden' name='betalingsbet' value='$betalingsbet'>";
					print "<input type='hidden' name='betalingsdage' value='0'>";
					print "</td>";
				}
			}
			$r = db_fetch_array(db_select("select var_value from settings where var_name = 'card_enabled'", __FILE__ . " linje " . __LINE__));
			$card_enabled = explode(chr(9), $r['var_value']);
			#   	   $card_enabled="'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'.chr(9).'on'";
		}
		if (!$vis_saet) {
			if (!$betalingsbet) $betalingsbet = "Netto";
			if ($art == 'DK') {
				print "<td colspan=\"2\"><select style=\"width:097px;\" class = 'inputbox' style=\"width:130px\" name=\"betalingsbet\">\n";

				if ($betalingsbet == 'Kontant')    print "<option value='Kontant'>$txt370</option>\n";
				if ($betalingsbet == 'Netto')      print "<option value='Netto'>" . findtekst('440|Konto', $sprog_id) . "</option>\n";
				if ($betalingsbet != 'Kontant')    print "<option value='Kontant'>$txt370</option>\n";
				if ($betalingsbet != 'Netto')      print "<option value='Netto'>" . findtekst('372|Netto', $sprog_id) . "</option>\n";
				if ($betalingsbet == 'Kontant' || $betalingsbet == 'Efterkrav' || $betalingsbet == 'Forud' || $betalingsbet == 'Kreditkort') $betalingsdage = '';
				else $betalingsdage = 0;
				print "</SELECT></td>\n";
			} else {
				if (!$betalingsbet) $betalingsbet = "Netto";
				print "<td colspan=\"2\"><select class = 'inputbox' style=\"width:96px\" name=\"betalingsbet\" $disabled>\n";
				print "<option style='color: red !important;' value = '$betalingsbet'>";
				print orderPaymentTermLabel($betalingsbet, $sprog_id);
				print "</option>\n";
				if (!$betalt) {
					if ($betalingsbet != 'Forud')      print "<option value = 'Forud'>" . findtekst('369|Forud', $sprog_id) . "</option>\n";
					if ($betalingsbet != 'Kontant')    print "<option value = 'Kontant'>$txt370</option>\n";
					if ($betalingsbet != 'Kreditkort') print "<option value = 'Kreditkort'>$txt283</option>\n";
					if ($betalingsbet != 'Efterkrav')  print "<option value = 'Efterkrav'>" . findtekst('371|Efterkrav', $sprog_id) . "</option>\n";
					if ($betalingsbet != 'Netto')      print "<option value = 'Netto'>" . findtekst('372|Netto', $sprog_id) . "</option>\n";
					if ($betalingsbet != 'Lb. md.')    print "<option value = 'Lb. md.'>" . findtekst('373|Lb. md.', $sprog_id) . "</option>\n";
				}
				if ($betalingsbet == 'Kontant' || $betalingsbet == 'Efterkrav' || $betalingsbet == 'Forud' || $betalingsbet == 'Kreditkort') $betalingsdage = '';
				elseif (!$betalingsdage) $betalingsdage = 'Nul';
				if ($betalingsdage) {
					if ($betalingsdage == 'Nul') $betalingsdage = 0;
					print "</SELECT>+<input class = 'inputbox' type = 'text' style=\"text-align:right;width:25px\" name=\"betalingsdage\" value=\"$betalingsdage\" onchange=\"javascript:docChange = true;\" $disabled></td>\n";
				}
			}
		}
		$list = array();
		$beskriv = array();
		$list[0] = $baseCurrency;
		$x = 0;
		$q = db_select("select * from grupper where art = 'VK' order by box1 ", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$x++;
			$list[$x] = $r['box1'];
			$beskriv[$x] = $r['beskrivelse'];
		}
		$tmp = $x;
		if ($x > 0) {
			$list[0] = $baseCurrency;
			$beskriv[0] = 'Danske kroner';
			print "<td>" . findtekst('1069|Valuta', $sprog_id) . " </td>\n";
			print "<td><input style=\"width:130px;\" class = 'inputbox' name=\"ny_valuta\" value=\"$valuta\" onfocus=\"document.forms[0].fokus.value=this.name;\"></td><td>";
			if ($valutakurs != 100) print "($valutakurs)";
			print "</td>\n";
		} else //print "<tr><td colspan=\"2\" width=\"200\">\n"; # udkommenteret 15052014
			print "</tr>\n";
		$ansat = array();
		$r = db_fetch_array(db_select("select id from adresser where art = 'S'", __FILE__ . " linje " . __LINE__));
		if (isset($r['id'])) {
			$adr_id = intval($r['id']);
			$x = 0;
			$ansat = array();
			$a_afd = array();
			$q = db_select("select navn,afd from ansatte where konto_id = '$adr_id' and lukket != 'on' order by navn", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$ansat[$x] = $r['navn'];
				$a_afd[$x] = $r['afd'];
				$x++;
			}
			if (!in_array($ref, $ansat)) {
				$escapedRef = db_escape_string((string) $ref);
				$r = db_fetch_array(db_select("select ansatte.navn from ansatte,brugere where brugere.brugernavn='$escapedRef' and ansatte.id=" . nr_cast('brugere.ansat_id'), __FILE__ . " linje " . __LINE__));
				if (!empty($r['navn'])) $ref = $r['navn']; #20210715
			}
		}
		include_once(__DIR__ . '/orderIncludes/renderEmployeeFields.php');
		print renderOrderEmployeeFields($ansat, $ref, $performed_by, findtekst(1097, $sprog_id), !empty($disabled), findtekst('5231|Udført af', $sprog_id));
		$x = 0;
		$afd_navn = array();
		$afd_nr[$x] = array();
		$q = db_select("select * from grupper where art = 'AFD'", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$afd_nr[$x] = $r['kodenr'];
			$afd_navn[$x] = $r['beskrivelse'];
			$x++;
		}
		print "<tr><td colspan='2'>";
		// Ensure afd is set from user settings for new orders before rendering dropdown
		/* Do not enable - does nor work !!!
		 *		if (!$id) {
		 *			$afd = get_settings_value('afd', 'brugerAfd', 1, $bruger_id);
		 *
		}
		*/
		print "<input type = 'hidden' name='extAfd' value='$afd'>";
		if (count($afd_nr) > 1) {
			print "</td>\n";
			print "<td>" . findtekst('1198|Afd.', $sprog_id) . "</td><td><select style=\"width:130px;\" class = 'inputbox' name=\"afd\">";
			for ($x = 0; $x < count($afd_nr); $x++) {
				if ($afd_nr[$x] == $afd) print "<option value=\"$afd_nr[$x]\" selected>$afd_nr[$x] $afd_navn[$x]</option>";
			}
			for ($x = 0; $x < count($afd_nr); $x++) {
				if ($afd_nr[$x] != $afd) print "<option value=\"$afd_nr[$x]\">$afd_nr[$x] $afd_navn[$x]</option>";
			}
			print "</select>";
		} elseif (count($afd_nr) === 1 && isset($afd_nr[0]) && !is_array($afd_nr[0])) {
			$value = htmlspecialchars($afd_nr[0]);
			print "<input type='hidden' name='afd' value='$value'>"; #20250816
		}
		print "</td></tr>\n";

		$kasseantal = 0;
		if ($vis_saet && $afd) {
			if ($r = db_fetch_array(db_select("select box1,box3 from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__))) {
				$kasseafd = explode(chr(9), $r['box3']);
				for ($x = 0; $x < count($kasseafd); $x++) {
					if ($kasseafd[$x] == $afd) $kasseantal++;
				}
			}
			if ($kasseantal == 1) {
				for ($x = 0; $x < count($kasseafd); $x++) {
					$y = $x + 1;
					if ($felt_5 == $y && ($kasseafd[$x] == $afd)) print "<input='hidden' name='kasse' value='$y'>";
				}
			}
			if ($kasseantal > 1) {
				print "<tr><td colspan='3'></td><td>" . findtekst('931|Kasse', $sprog_id) . "</td><td><select style=\"width:125px;\" class = 'inputbox' name=\"kasse\">\n";
				for ($x = 0; $x < count($kasseafd); $x++) {
					$y = $x + 1;
					if ($felt_5 == $y && ($kasseafd[$x] == $afd)) print "<option>$y</option>\n";
				}
				for ($x = 0; $x < count($kasseafd); $x++) {
					$y = $x + 1;
					if ($felt_5 != $y && ($kasseafd[$x] == $afd)) print "<option>$y</option>\n";
				}
				print "</select></td></tr>\n";
			}
		}
		$list = array();
		$beskriv = array();
		$x = 0;
		$q = db_select("select * from grupper where art = 'PRJ' and kodenr != '0' order by kodenr", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$x++;
			$list[$x] = $r['kodenr'];
			$beskriv[$x] = $r['beskrivelse'];
		}
		$projektantal = $x;
		if ($x > 0) {
			$vis_projekt = 'on';
			print "<td title=\"" . findtekst('1473|Hvis hele ordren skal registreres på et projekt, vælges projektet her. Ellers anvendes projektfeltet på ordrelinjen.', $sprog_id) . "\">" . findtekst('553|Projekt', $sprog_id) . "</td>\n";
			print "<td><input class = 'inputbox' name=\"projekt[0]\" value=\"{$projekt[0]}\" onfocus=\"document.forms[0].fokus.value=this.name;\"></td>\n";
		} else print "<tr><td colspan=\"2\" width=\"200\"></tr>\n";


		$txt555 = findtekst('555|Godkend', $sprog_id);
		if ($status == 0 && $hurtigfakt != "on") print "<tr><td>$txt555</td><td><input class = 'inputbox' type=\"checkbox\" name=\"godkend\" $disabled></td></tr>\n";
		elseif ($status < 3 && $hurtigfakt != "on") {

			if ($restordre) $restordre = "checked";
			else $restordre = "";
			print "<tr><td>" . findtekst('2542|Restordre', $sprog_id) . "</td><td><input class = 'inputbox' type=\"checkbox\" name=\"restordre\" $restordre></td>\n";
		}
		print "</tbody></table></td>\n"; # <- Tabel 4.2
		print "<td width=\"31%\" style=\"vertical-align: first;\"><table id=\"delivery_addresses_table\" cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\" valign = 'top' style=\"padding:4px;\">\n"; # Tabel 4.3 ->
		$vis_addr = get_settings_value("vis_lev_addr", "ordrer", "off", $bruger_id);
		// (address on top, extra fields below). The "Show delivery address" checkbox then
		// controls only whether the address block is visible, while extra fields always show.
		$showBothAddrExtra = get_settings_value("showBothAddrExtra", "ordre", "off") === "on";
		include("../includes/topline_settings.php");

		if ($showBothAddrExtra) {
			// New mode: checkbox governs address visibility, extra fields always below.
			$show_addr  = ($vis_addr == "on");
			$show_extra = true;
		} else {
			$show_addr  = ($vis_addr == "on");
			$show_extra = ($vis_addr != "on");
		}

		?>
		<tr><td align="left"><?= $jobkort . " " . $debitorkort ?></td>
		<td align="right">
		<?php if ($showBothAddrExtra) { ?>
			<input type="hidden" name="vis_lev_addr" value="">
			<label style="white-space:nowrap;cursor:pointer;"><?= htmlspecialchars(findtekst('355|Vis leveringsadresse', $sprog_id)) ?>
			<input type="checkbox" id="vis_lev_addr" name="vis_lev_addr" value="on" <?= $vis_addr == 'on' ? 'checked' : '' ?> onchange="document.getElementById('submit').click();"></label>
		<?php } else { ?>
			<input type='hidden' id='vis_lev_addr' name='vis_lev_addr' value='<?= ($vis_addr ?? '') == 'on' ? 'on' : '' ?>'><input type="button" onclick="
			var field = document.getElementById('vis_lev_addr');
			field.value = field.value === 'on' ? '' : 'on';
			document.getElementById('submit').click();"
			style="<?= $buttonStyle ?>; width:65%" value="<?= htmlspecialchars($vis_addr == 'on' ? findtekst('2533|Vis ekstrafelter', $sprog_id) : findtekst('355|Vis leveringsadresse', $sprog_id)) ?>">
		<?php } ?>
		<td></tr>
		<?php
		if (!$showBothAddrExtra) {
			?>
			<tr><td colspan="2"><hr><td></tr>
			<tr><td colspan="2" align="center"><b><?= htmlspecialchars(findtekst('554|Leveringsadresse', $sprog_id)) ?></b></td></tr>
			<tr><td colspan="2"><hr></b></tr>
			<?php
		}

		if ($show_addr) { // implementing selected delivery address in delivery_address table.
			if ($showBothAddrExtra) {
				print "<tr><td colspan=\"2\"><hr></td></tr>\n";
				print "<tr><td colspan=\"2\" align=\"center\"><b>" . htmlspecialchars(findtekst('554|Leveringsadresse', $sprog_id)) . "</b></td></tr>\n";
				print "<tr><td colspan=\"2\"><hr></td></tr>\n";
			}
			$txt28  = findtekst('28|Firmanavn',    $sprog_id);
			$txt140 = findtekst('140|Adresse',     $sprog_id);
			$txt666 = findtekst('666|Postnr & by', $sprog_id);
			#######
			$da_options = [];
			$da_primary = null;
			if ($konto_id) {
				$q_da = db_select(
					"SELECT * FROM delivery_addresses WHERE account_id = '$konto_id' ORDER BY is_primary DESC, sort_order ASC, id ASC",
					__FILE__ . " linje " . __LINE__
				);
				while ($r_da = db_fetch_array($q_da)) {
					$da_options[] = $r_da;
					if ($r_da['is_primary'] && !$da_primary) $da_primary = $r_da;
				}
			}

			// Auto-populate delivery fields if no delivery address set on order yet.
			// Not on a webshop order: there empty delivery fields mean "deliver to the invoice address" (SST-1050).
			$blocked_autofill = isset($_SESSION['no_delivery_order_' . $id]) && $_SESSION['no_delivery_order_' . $id];
			$need_autofill = (!$lev_navn && !$lev_addr1 && !$lev_postnr) && !$blocked_autofill && !orderIsWebshopOrder($id);
			if ($need_autofill && $da_primary) {
				$lev_navn    = htmlspecialchars($da_primary['company_name']);
				$lev_addr1   = htmlspecialchars($da_primary['address_line1']);
				$lev_addr2   = htmlspecialchars($da_primary['address_line2']);
				$lev_postnr  = htmlspecialchars($da_primary['postal_code']);
				$lev_bynavn  = htmlspecialchars($da_primary['city']);
				$lev_land    = htmlspecialchars($da_primary['country']);
				$lev_kontakt = htmlspecialchars($da_primary['contact_name']);
				$lev_email   = htmlspecialchars($da_primary['email']);
				// Persist to order
				$s_comp  = db_escape_string($da_primary['company_name']);
				$s_a1    = db_escape_string($da_primary['address_line1']);
				$s_a2    = db_escape_string($da_primary['address_line2']);
				$s_post  = db_escape_string($da_primary['postal_code']);
				$s_city  = db_escape_string($da_primary['city']);
				$s_land  = db_escape_string($da_primary['country']);
				$s_cont  = db_escape_string($da_primary['contact_name']);
				$s_em    = db_escape_string($da_primary['email']);
				if ($id) {
					db_modify("UPDATE ordrer SET lev_navn='$s_comp', lev_addr1='$s_a1', lev_addr2='$s_a2', lev_postnr='$s_post', lev_bynavn='$s_city', lev_land='$s_land', lev_kontakt='$s_cont', lev_email='$s_em' WHERE id='$id'", __FILE__ . " linje " . __LINE__);
				}
			}

			// Build JS map of addresses for client-side population
			$da_js_map = 'var daAddrMap = {};' . "\n";
			foreach ($da_options as $da_opt) {
				$js_key = (int)$da_opt['id'];
				$da_js_map .= "daAddrMap[$js_key] = " . json_encode([
					'lev_navn'    => $da_opt['company_name'],
					'lev_addr1'   => $da_opt['address_line1'],
					'lev_addr2'   => $da_opt['address_line2'],
					'lev_postnr'  => $da_opt['postal_code'],
					'lev_bynavn'  => $da_opt['city'],
					'lev_land'    => $da_opt['country'],
					'lev_kontakt' => $da_opt['contact_name'],
					'lev_email'   => $da_opt['email'],
				]) . ";\n";
			}

			if (count($da_options) > 0) {
				print "<tr>";
				print "<td colspan='1'></td>";
				print "<td id='delivery_dropdown' colspan='1' align='left' style='padding:0;'>\n";
				print "<select id='da_select' class='inputbox' style='width:200px;' onchange='daFillDelivery(this.value)'>\n";
				print "<option value=''>-- " . findtekst('8530|Vælg leveringsadresse', $sprog_id) . " --</option>\n";
				print "<option value='none'>-- " . findtekst('8531|Ingen leveringsadresse', $sprog_id) . " --</option>\n";
				foreach ($da_options as $da_opt) {
					$label = htmlspecialchars($da_opt['description'] ?: $da_opt['company_name'] ?: $da_opt['city']);
					if ($da_opt['is_primary']) $label .= ' ★';
					$selected = ($need_autofill && $da_opt['is_primary']) ? ' selected' : '';
					print "<option value='" . (int)$da_opt['id'] . "'$selected>$label</option>\n";
				}
				print "</select></td></tr>\n";
				print "<script>\n$da_js_map\n";
				print "function daFillDelivery(id) {
					var f = document.forms['ordre'];
					if (!f) return;
					function set(name, val) {
						var el = f.elements[name];
						if (el) el.value = val;
					}
					if (id === 'none') {
						set('lev_navn', ''); set('lev_addr1', ''); set('lev_addr2', '');
						set('lev_postnr', ''); set('lev_bynavn', ''); set('lev_land', '');
						set('lev_kontakt', ''); set('lev_email', '');
						var idfNone = f.elements['delivery_address_id'];
						if (idfNone) idfNone.value = '';
						docChange = true;
						var orderIdNone = '" . (int)$id . "';
						if (orderIdNone) {
							var xhrNone = new XMLHttpRequest();
							xhrNone.open('POST', window.location.pathname);
							xhrNone.setRequestHeader('Content-Type','application/x-www-form-urlencoded');
							xhrNone.send('id=' + encodeURIComponent(orderIdNone) + '&clear_delivery=1');
						}
						return;
					}
					if (!id || !daAddrMap[id]) return;
					var a = daAddrMap[id];
					set('lev_navn',    a.lev_navn);
					set('lev_addr1',   a.lev_addr1);
					set('lev_addr2',   a.lev_addr2);
					set('lev_postnr',  a.lev_postnr);
					set('lev_bynavn',  a.lev_bynavn);
					set('lev_land',    a.lev_land);
					set('lev_kontakt', a.lev_kontakt);
					set('lev_email',   a.lev_email);
					// Set the hidden field to the selected address ID
					var idField = f.elements['delivery_address_id'];
					if (idField) idField.value = id;
					docChange = true;
					var orderId = '" . (int)$id . "';
					if (orderId) {
						var xhr = new XMLHttpRequest();
						xhr.open('POST', window.location.pathname);
						xhr.setRequestHeader('Content-Type','application/x-www-form-urlencoded');
						xhr.send('id=' + encodeURIComponent(orderId) + '&clear_delivery=0');
					}
				}
				</script>\n";
			} else {
				// No delivery addresses saved — show empty placeholder row
				print "<tr><td id='delivery_dropdown' colspan='2' align='right' style='padding-right:11px; color:#999; font-size:11px;'>";

			}
			#######
			print "<tr><td>$txt28</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" onfocus=\"document.forms[0].fokus.value=this.name;\" name=\"lev_navn\" value=\"$lev_navn\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<tr><td>$txt140</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" onfocus=\"document.forms[0].fokus.value=this.name;\" name=\"lev_addr1\" value=\"$lev_addr1\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<tr><td></td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"lev_addr2\" value=\"$lev_addr2\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<tr><td>$txt666</td><td><input class = 'inputbox' type = 'text' style=\"width:45px\" onfocus=\"document.forms[0].fokus.value=this.name;\" name=\"lev_postnr\" value=\"$lev_postnr\" $disabled><input class = 'inputbox' type = 'text' style=\"width:150px;margin-left:3px;\" name=\"lev_bynavn\" value=\"$lev_bynavn\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<tr><td>" . findtekst(  '47|Land',    $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" onfocus=\"document.forms[0].fokus.value=this.name;\" name=\"lev_land\"    value=\"$lev_land\"    onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<tr><td>" . findtekst('2530|Att.',    $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" onfocus=\"document.forms[0].fokus.value=this.name;\" name=\"lev_kontakt\" value=\"$lev_kontakt\" onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			print "<tr><td>" . findtekst( '398|Kontakt', $sprog_id) . "</td><td colspan=\"2\"><input class = 'inputbox' type = 'text' style=\"width:200px\" onfocus=\"document.forms[0].fokus.value=this.name;\" name=\"lev_email\"   value=\"$lev_email\"   onchange=\"javascript:docChange = true;\" $disabled></td></tr>\n";
			// Carry the extra-field values along only when the extra fields are NOT rendered
			// as real inputs below (otherwise we would submit duplicate felt_* fields).
			if (!$show_extra) {
				print "<input type=\"hidden\" name=\"felt_1\" style=\"width:200px\" value=\"$felt_1\">\n";
				print "<input type=\"hidden\" name=\"felt_2\" style=\"width:200px\" value=\"$felt_2\">\n";
				print "<input type=\"hidden\" name=\"felt_3\" style=\"width:200px\" value=\"$felt_3\">\n";
				print "<input type=\"hidden\" name=\"felt_4\" style=\"width:200px\" value=\"$felt_4\">\n";
				#print "<input type=\"hidden\" name=\"felt_5\" style=\"width:200px\" value=\"$felt_5\">\n";
			}
		}
		if ($show_extra) {
			if ($showBothAddrExtra) {
				print "<tr><td colspan=\"2\"><hr></td></tr>\n";
				print "<tr><td colspan=\"2\" align=\"center\"><b>" . htmlspecialchars(findtekst('243|Ekstrafelter', $sprog_id)) . "</b></td></tr>\n";
				print "<tr><td colspan=\"2\"><hr></td></tr>\n";
			}
			if ($vis_saet) {
				$qtxt = "select box4,box5,box6 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$tmp = (int)$felt_5 - 1;
				if (!isset($pos_afd[$tmp])) $pos_afd[$tmp] = 0;
				($pos_afd[$tmp] == $afd) ? $terminal_ip = explode(chr(9), $r['box4']) : $terminal_ip = NULL;
				/* if($bruger_id == -1){
					var_dump($terminal_ip);
				} */
				$betalingskort = explode(chr(9), $r['box5']);
				$div_kort_kto = trim($r['box6']);
				(isset($felt_2)) ? $felt_2 = (float)$felt_2 : $felt_2 = 0;
				(isset($felt_4)) ? $felt_4 = (float)$felt_4 : $felt_4 = 0;
				if ($fakturadate) {
					if ($terminal_ip[(int)$felt_5 - 1] && !$felt_2) {
						$felt_2 = $betalt;
					} else {
						if (!$felt_2) $felt_2 = $sum + $moms;
					}
					($felt_2 < $sum + $moms) ? $felt_4 = $sum + $moms - $felt_2 : $felt_4 = 0;
				}

				if ($felt_1 == 'Konto') $felt_4 = 0;
				if (isset($terminal_ip[(int)$felt_5 - 1]) && !$betalt) $felt_2 = $sum + $moms - $felt_4;
				$dkfelt_2 = dkdecimal($felt_2, 2);
				$dkfelt_4 = dkdecimal($felt_4, 2);
				$modtaget = dkdecimal(if_isset($_GET['modtaget']), 2);
				if (if_isset($_GET['godkendt']) == 'OK' && usdecimal($modtaget, 2) == usdecimal($dkfelt_2, 2)) {
					$betalt = usdecimal($modtaget, 2);
					if ($_GET['cardscheme']) $felt_1 = $_GET['cardscheme'];
					db_modify("update ordrer set betalt='$betalt',felt_1='$felt_1' where id = '$id'", __FILE__ . " linje " . __LINE__);
				}
				if ($betalt) {
					$disabled = 'disabled';
				} else $disabled = $disabled;
				print "<tr><td><select style='width:110px' name='felt_1' $disabled>";
				#        if ($betalingsbet=='Kreditkort') {
				if ($felt_1) {
					print "<option value='$felt_1'>";
					($felt_1 == 'Kontant') ? print $txt370 : print $felt_1;
					print "</option>";
				}
				#          if (!in_array($felt_1,$korttyper) && $felt_1 != 'Betalingskort' && $terminal_ip[$felt_5-1]) $felt_1=NULL;
				#          elseif (!in_array($felt_1,$korttyper) && !$terminal_ip[$felt_5-1]) $felt_1=NULL;
				
				if ($terminal_ip[(int)$felt_5 - 1]) {
					// #            if ($felt_1) print "<option value='$felt_1'>$felt_1</option>";
					/* if ($felt_1 != 'Betalingskort') print "<option value='Betalingskort'>" . findtekst('710|Betalingskort', $sprog_id) . "</option>"; */
					for ($x = 0; $x < $kortantal; $x++) {
						if ($felt_1 != $korttyper[$x] && $card_enabled[$x]) print "<option value='$korttyper[$x]'>$korttyper[$x]</option>";
					}
				} else {
					if ($felt_1) print "<option value='$felt_1'>$felt_1</option>";
					for ($x = 0; $x < $kortantal; $x++) {
						if ($felt_1 != $korttyper[$x] && $card_enabled[$x]) print "<option value='$korttyper[$x]'>$korttyper[$x]</option>";
					}
				}
				if ($felt_1 != 'Kontant') print "<option value='Kontant'>$txt370</option>";
				if ($felt_1 != 'Konto') print "<option value='Konto'>" . findtekst('440|Konto', $sprog_id) . "</option>";
				#        } else {
				#          ($betalingsbet=='Kontant')?$felt_1='Kontant':$felt_1='Konto';
				#          print "<option value='$felt_1'>$felt_1</option>";
				#        }
				print "</select></td>";
				print "<td><input class = 'inputbox' type = 'text' name='felt_2' style='text-align:right;width:200px' value='$dkfelt_2' $disabled></td>";
				print "</tr>\n";
				if ($felt_1 == 'Konto') {
					print "<tr><td><input type='hidden'  name='felt_3' value='Kontant'>";
					print "<input type='hidden'  name='felt_4' value='0'><td></tr>";
				} else {
					if ($felt_3 == $felt_1) $felt_3 = NULL;
					if ($felt_3 != 'Kontant' && $felt_4 == 0 && $felt_1 != 'Kontant') $felt_3 = 'Kontant';
					print "<tr><td><select style='width:110px' name='felt_3'>";
					if ($felt_3) {
						print "<option value='$felt_3'>";
						($felt_3 == 'Kontant') ? print $txt370 : print $felt_3;
						print "</option>";
					}
					if ($felt_3 != 'Kontant' && $felt_1 != 'Kontant') print "<option value='Kontant'>$txt370</value>";
					for ($x = 0; $x < $kortantal; $x++) {
						if ($felt_3 != $korttyper[$x] && $felt_1 != $korttyper[$x] && !$betalingskort[$x]) print "<option value='$korttyper[$x]'>$korttyper[$x]</option>";
					}
					print "</select></td>";
					print "<td><input class = 'inputbox' type = 'text' name=\"felt_4\" style=\"text-align:right;width:200px\" value=\"$dkfelt_4\" $disabled>";
					if ($disabled) print "<input type=\"hidden\" name=\"felt_4\" value=\"$dkfelt_4\">";
					print "</td></tr>\n\n";
				}
				if (isset($terminal_ip[(int)$felt_5 - 1])) {
					if ($felt_1 == 'Konto' || $felt_1 == 'Kontant') $terminal_ip[(int)$felt_5 - 1] = NULL;
				}
				if ($disabled) {
					print "<input type='hidden' name='felt_1' value='$felt_1'>\n";
					print "<input type='hidden' name='felt_2' value='$dkfelt_2'>\n";
				}
				if (!$felt_5) {
					$felt_5 = 1;
				}
				if (isset($terminal_ip[(int)$felt_5 - 1])) {
					if ($_SERVER['HTTPS']) $url = 'https://';
					else $url = 'http://';
					$url .= $_SERVER['SERVER_NAME'] . $_SERVER['PHP_SELF'];
					if (isset($_COOKIE['salditerm'])) $terminal_ip[(int)$felt_5 - 1] = $_COOKIE['salditerm'];
					if ($terminal_ip[(int)$felt_5 - 1] == 'box' || $terminal_ip[(int)$felt_5 - 1] == 'saldibox') {
						$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
						if ($fp = fopen($filnavn, 'r')) {
							$terminal_ip[(int)$felt_5 - 1] = trim(fgets($fp));
							fclose($fp);
						}
					}
					$tidspkt = date('U');
					$dkfelt_2 = str_replace('.', '', $dkfelt_2);
					#					http://192.168.76.201/pointd/kvittering.php?url=https://udvikling.saldi.dk/udvikling/debitor/pos_ordre.php&id=1&kommando=kortbetaling&belob=129,95&betaling=Dankort&betaling2=&modtaget=129.95&modtaget2=0&indbetaling=&tidspkt=1490181148
					$qtxt = "SELECT * FROM settings WHERE var_name = 'showPaymentLink' ";
					$qtxt .= "AND var_grp = 'deb_ordre' AND var_value = 'on' AND pos_id = $afd";
					/* if($bruger_id == -1) echo  "$qtxt<br>"; */
					#if ($bruger_id == -1) echo  "$qtxt<br>";
					$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
					(db_num_rows($q) > 0) ? $vis_betalingslink = 1 : $vis_betalingslink = 0;
					/* if($bruger_id == -1) echo  "$vis_betalingslink<br>"; */
					if (!$betalt && $vis_betalingslink) $disabled = 'disabled';
					if ($vis_betalingslink) {
						#					($felt_1=='Betalingskort')?$vis_betalingslink=1:$vis_betalingslink=0;
						$vis_betalingslink = 0;
						for ($x = 0; $x < $kortantal; $x++) {
							if ($felt_1 == $korttyper[$x] && $betalingskort[$x]) $vis_betalingslink = 1;
						}
						#if($felt_1 == 'Betalingskort') $vis_betalingslink=1;
					}
					/* echo $vis_betalingslink; */
					if ($vis_betalingslink) {
						$qtxt = "SELECT * FROM settings WHERE var_grp = 'move3500' and pos_id = $afd";
						$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						($r['id']) ? $useLane3000 = 1 : $useLane3000 = 0;
						if ($useLane3000) $href = "payments/lane3000.php?amount=$dkfelt_2&id=$id&return_url=ordre.php&kasse=$afd&";
						else $href = "http://" . $terminal_ip[$felt_5 - 1] . "/pointd/kvittering.php?url=$url&id=$id&&kommando=kortbetaling&";
						$href .= "belob=$dkfelt_2&betaling=&modtaget=$dkfelt_2&modtaget2=0&indbetaling=&tidspkt=" . date("U");
						if (isset($_GET['indbetaling'])) {
							$href .= "&indbetaling=" . $_GET['indbetaling'];
						}
						print "<tr><td><br></td></tr><tr><td colspan='2' align='center'>";
						print "<input type='button' style='width:100%' onclick=\"window.location.href='$href'\" value='Kortbetaling'>";
						print "</td></tr>\n";
					}
				}
			} else {
				if (substr(findtekst('244|Ordrefelt 1', $sprog_id), 0, 1) != "#") print "<tr><td><span onmouseover=\"return overlib('" . findtekst('249|Denne tekst kan rettes under <i>Indstillinger</i> -> <i>Diverse</i> -> <i>Sprog</i><br>Find Id 244 & 249.', $sprog_id) . "',WIDTH=600);\" onmouseout=\"return nd();\">" . findtekst('244|Ordrefelt 1', $sprog_id) . "</span></td><td><input class = 'inputbox' type = 'text' name=\"felt_1\" style=\"width:200px\" value=\"$felt_1\" $disabled></td></tr>\n";
				if (substr(findtekst('245|Ordrefelt 2', $sprog_id), 0, 1) != "#") print "<tr><td><span onmouseover=\"return overlib('" . findtekst('250|Denne tekst kan rettes under <i>Indstillinger</i> -> <i>Diverse</i> -> <i>Sprog</i><br>Find Id 245 & 250.', $sprog_id) . "',WIDTH=600);\" onmouseout=\"return nd();\">" . findtekst('245|Ordrefelt 2', $sprog_id) . "</span></td><td><input class = 'inputbox' type = 'text' name=\"felt_2\" style=\"width:200px\" value=\"$felt_2\" $disabled></td></tr>\n";
				if (substr(findtekst('246|Ordrefelt 3', $sprog_id), 0, 1) != "#") print "<tr><td><span onmouseover=\"return overlib('" . findtekst('251|Denne tekst kan rettes under <i>Indstillinger</i> -> <i>Diverse</i> -> <i>Sprog</i><br>Find Id 246 & 251.', $sprog_id) . "',WIDTH=600);\" onmouseout=\"return nd();\">" . findtekst('246|Ordrefelt 3', $sprog_id) . "</span></td><td><input class = 'inputbox' type = 'text' name=\"felt_3\" style=\"width:200px\" value=\"$felt_3\" $disabled></td></tr>\n";
				if (substr(findtekst('247|Ordrefelt 4', $sprog_id), 0, 1) != "#") print "<tr><td><span onmouseover=\"return overlib('" . findtekst('252|Denne tekst kan rettes under <i>Indstillinger</i> -> <i>Diverse</i> -> <i>Sprog</i><br>Find Id 247 & 252.', $sprog_id) . "',WIDTH=600);\" onmouseout=\"return nd();\">" . findtekst('247|Ordrefelt 4', $sprog_id) . "</span></td><td><input class = 'inputbox' type = 'text' name=\"felt_4\" style=\"width:200px\" value=\"$felt_4\" $disabled></td></tr>\n";
				if (substr(findtekst('248|Ordrefelt 5', $sprog_id), 0, 1) != "#") print "<tr><td><span onmouseover=\"return overlib('" . findtekst('253|Denne tekst kan rettes under <i>Indstillinger</i> -> <i>Diverse</i> -> <i>Sprog</i><br>Find Id 248 & 253.', $sprog_id) . "',WIDTH=600);\" onmouseout=\"return nd();\">" . findtekst('248|Ordrefelt 5', $sprog_id) . "</span></td><td><input class = 'inputbox' type = 'text' name=\"felt_5\" style=\"width:200px\" value=\"$felt_5\" $disabled></td></tr>\n";
			}
			if ($betalings_id) print "<tr><td>" . findtekst('2534|Betalings-ID', $sprog_id) . ":</td><td>&nbsp;$betalings_id</td></tr>";
			//  the Plukliste buttons + "Send plukliste" writing field have been moved
			// out of this cell and now sit alongside the other action buttons (see below).
		}
		// when the address block is not rendered as editable inputs above, the delivery
		// values must still be submitted, so carry them along as hidden fields.
		if (!$show_addr) {
			print "<input type=\"hidden\" name=\"lev_navn\" value=\"$lev_navn\">\n";
			print "<input type=\"hidden\" name=\"lev_addr1\" value=\"$lev_addr1\"><input type=\"hidden\" name=\"lev_addr2\" value=\"$lev_addr2\">\n";
			print "<input type=\"hidden\" name=\"lev_postnr\" value=\"$lev_postnr\"><input type=\"hidden\" name=\"lev_bynavn\" value=\"$lev_bynavn\">\n";
			print "<input type=\"hidden\" name=\"lev_land\" value=\"$lev_land\"><input type=\"hidden\" name=\"lev_email\" value=\"$lev_email\">\n";
			print "<input type=\"hidden\" name=\"lev_kontakt\" value=\"$lev_kontakt\">\n";
		}
		$lev_max = 0;
		$q = db_select("select lev_nr from batch_salg where ordre_id = $id", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['lev_nr'] > $lev_max) {
				$lev_max = $r['lev_nr'];
			}
		}
		if ($lev_max > 0) {
			$printPopupQuery = nav_popup_query($_GET, $_POST);
			$printReturside = urlencode("../debitor/ordre.php?id=$id&returside=$returside");
			print "<tr class='tableTexting2'><td colspan=\"2\">&nbsp;</td></tr>\n";
			for ($levnr = 1; $levnr <= $lev_max; $levnr++) {
				include("../includes/topline_settings.php");
				print "<tr><td colspan=\"2\" style='border:0;border-radius:4px;text-align:center;'><button type='button' onclick=\"window.location.href='udskriftsvalg.php?{$printPopupQuery}id=$id&valg=$levnr&formular=3&returside=$printReturside'\" style='$buttonStyle;cursor: pointer; padding: 0.2rem; width: 125px;'>" . findtekst('576|Følgeseddel', $sprog_id) . " $levnr</button></td></tr>\n";
			}
		}
		print "</td></tr></tbody></table></td></tr>\n"; #<- Tabel 4.3
		$kontonr = (int)$kontonr;
		# SST-967 the notes belong to the order's customer row - the id the page proved - so a number in the
		# request cannot pull another customer's notes onto this order.
		$row2 = db_fetch_array(db_select("select notes from adresser where id = '" . (int) $konto_id . "' and art = 'D'", __FILE__ . " linje " . __LINE__)); #20142403-1
		$notes = str_replace("\n", "<br>", if_isset($row2, NULL, 'notes'));
		if ($notes) print "<tr><td colspan=\"3\" witdh=\"100%\" style=\"color: rgb(255,0,0)\">$notes</td></tr>\n";
		/*
		$query = db_select("select notes from adresser where kontonr = '$kontonr' and art = 'D'",__FILE__ . " linje " . __LINE__);
		if ($row2 = db_fetch_array($query) ) {
			$notes=str_replace("\n","<br>",$row2['notes']);
			print "<tr><td colspan=\"3\" witdh=\"100%\" style=\"color: rgb(255,0,0)\">$notes</td></tr>\n";
		}
		*/
		if ($udskriv_til == 'email') {
			if (!$formularsprog) $formularsprog = 'Dansk';
			($status < 1) ? $form_nr = 1 : $form_nr = 2;
			if ($art == 'DK') $form_nr = 5;
			$q = db_select("select * from formularer where formular='$form_nr' and art='5' and lower(sprog)='" . strtolower($formularsprog) . "'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['xa'] == '1') $std_subj = $r['beskrivelse'];
				elseif ($r['xa'] == '2') $std_txt_title = $r['beskrivelse'];
			}
			if ($art != 'DK')
				$q = db_select("select * from formularer where formular='4' and art='5' and lower(sprog)='" . strtolower($formularsprog) . "'", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['xa'] == '1') $fak_subj = $r['beskrivelse'];
				elseif ($r['xa'] == '2') $fak_text = str_replace("<br>", "", $r['beskrivelse']);
			}
			$subj_title = '';
			if (!$mail_subj && $art != 'DK') $subj_title = "" . findtekst('1474|Ved fakturering ændres emneteksten til', $sprog_id) . ":\n\n$fak_subj";
			$text_title = '';
			if (!$mail_text && $art != 'DK') $text_title = "" . findtekst('1475|Ved fakturering ændres mailteksten til', $sprog_id) . ":\n\n$fak_text";
			if ($tmp) list($std_txt, $tmp) = explode("<br>", $std_txt_title);
			($mail_text) ? $std_txt_title = $mail_text : $std_txt_title = str_replace("<br>", "", $std_txt_title);

			print "<tr><td align=\"center\" colspan=\"3\"><table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\"><tbody>\n"; #Tabel 4.4 ->
			if (!$mail_subj && !$mail_text && $art != 'DK') print "<tr><td></td><td colspan=\"1\" align=\"left\"><small>" . findtekst('2543|Nedenstående tekster ændres ved fakturering, hold musen over beskrivelsen til venstre for at se ændringen.', $sprog_id) . "</small></td>";
			print "<tr><td width=\"120px\" title=\"$subj_title\">" . findtekst('1476|Mail emne', $sprog_id) . "</td><td title=\"$std_subj\"><input class = 'inputbox' type = 'text' style=\"width:1000px;\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_subj\" placeholder=\"$std_subj\" value=\"$mail_subj\" onchange=\"javascript:docChange = true;\"></td>";
			if ($bilag) {
				$qtxt_doc = "select id from documents where source = 'debitorOrdrer' and source_id = '$id'";
				$clip = db_fetch_array(db_select($qtxt_doc, __FILE__ . " linje " . __LINE__)) ? 'paper.png' : 'clip.png';
				if ($clip == 'clip.png') $titleTxt = findtekst('1455|klik her for at vedhæfte et bilag', $sprog_id);
				else $titleTxt = findtekst('1454|klik her for at se bilag', $sprog_id);
				print "<td title=\"" . $titleTxt . "\"><a href=\"../includes/documents.php?source=debitorOrdrer&ny=ja&sourceId=$id\"><img style=\"border: 0px solid; width:20px; height:20px;\" src=\"../ikoner/$clip\"></a></td>";
			}
			print "</tr><tr><td valign = 'top'  title=\"$text_title\">'" . findtekst('585|Mail tekst', $sprog_id) . "'</td><td title='\"$std_txt_title\"'>";
			if ($mail_text) print "<textarea style=\"width:1000px;\" rows=\"2\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_text\" onchange=\"javascript:docChange = true;\">$mail_text</textarea>\n";
			else print "<input class = 'inputbox' type = 'text' style=\"width:1000px;\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_text\" placeholder=\"$std_txt\" value=\"$mail_text\" onchange=\"javascript:docChange = true;\">";
			print "</td></tr></tbody></table></td></tr>\n"; # <- Tabel 4.4	
		}
		print "<tr><td align=\"center\" colspan=\"3\"><table cellpadding=\"0\" cellspacing=\"0\" border=\"0\"><tbody>\n"; # Tabel 4.5 ->
		if ($kontonr) {
			print "<tr class=\"tr4-spacing\" >";
			// if its invoice (faktura) do not show the drag handle only showit for offer and orders

			print "<td class=\"pos-spacing\" align=\"center\"><b>⋮⋮</b></td>";


			print "<td class=\"pos-spacing\" align=\"center\" title=\"" . findtekst('1477|Positionsnummer. Rækkefølgen ændres ved at overskrive positionsnumrene (1,5 hvis mellem 1 og 2). En enkelt linje slettes ved at skrive minustegn som positionsnummer.', $sprog_id) . "\">";
			print "Pos.</td>";

			print "<td class=\"varenr-spacing\" align=\"center\" title=\"" . findtekst('1478|Varenummer. Skriv hele varenumret eller klik på Opslag for at vælge. Hvis du vil vælge mellem varenumre startende med t, så skriv t* i feltet og klik på Opslag.', $sprog_id) . "\">";
			print findtekst('917|Varenr.', $sprog_id) . "</td>";
			print "<td class=\"antal-spacing\" align=\"center\" title=\"" . findtekst('1479|Antal enheder. Timer og minutter kan angives med : som skilletegn. Eksempelvis 5:45 som bliver til 5,75.', $sprog_id) . "\">";
			print findtekst('916|Antal', $sprog_id) . "</td>";
			print "<td class=\"enhed-spacing\" style = 'width:4px;'  align=\"center\">" . findtekst('945|Enhed', $sprog_id) . "</td>"; //Enhed #20240425
			if ($lagerantal > 1) print "<td align=\"center\">" . findtekst('608|Lager', $sprog_id) . "</td>";
			print "<td class=\"besk-spacing\"  align=\"center\" title=\"" . findtekst('1480|Brug [Shift]+[Enter] for et indsætte et linjeskift i en beskrivelseslinje', $sprog_id) . "\">" . findtekst('914|Beskrivelse', $sprog_id) . "</td><td class=\"rabat-spacing\" align=\"center\">" . findtekst('915|Pris', $sprog_id) . "</td><td align=\"center\">" . findtekst('428|Rabat', $sprog_id) . "</td>"; //Beskrivelse, pris,  rabat...
			if ($procentfakt) print "<td align=\"center\">" . findtekst('1481|Procent', $sprog_id) . "</td>";
			print "<td align=\"center\">" . findtekst('2373|I alt', $sprog_id) . "</td>";
			if ($vis_projekt && !$projekt[0]) print "<td align=\"center\">Proj.</td>";
			if ($genfakt) print "<td align=\"center\" title=\"" . findtekst('1482|\'Kun denne ordre\'. Afmærk dette felt hvis ordrelinjen ikke skal med ved genfakturering eller kopiering af ordren.', $sprog_id) . "\">" . findtekst('2535|KDO', $sprog_id) . "</td>\n";
			if ($status >= 1 && $hurtigfakt != 'on') {
				if ($art != 'DK') {
					$tmp = findtekst('1483|Levér', $sprog_id);
					$tmp2 = findtekst('1484|Indtastningsfeltet herunder er det antal, som leveres ved klik på Levér. Antallet i parantes er det, som allerede er leveret.', $sprog_id);
				} else {
					$tmp = findtekst('1485|Modtag', $sprog_id);
					$tmp2 = findtekst('1486|Indtastningsfeltet herunder er det antal, som modtages ved klik på Modtag. Antallet i parantes er det, som allerede er modtaget.', $sprog_id);
				}
				print "<td colspan=\"2\" align=\"center\" title=\"$tmp2\">$tmp</td>";
			}
		}
		if ($omkunde) print "<td title =\"" . findtekst('1487|Hvis feltet vises er kunden underlagt reglerne for omvendt betalingspligt. Er varen ligeledes omfattet vil feltet herunder være afmærket pr default og momsen vil være undertrykt for den pågældende vare.', $sprog_id) . "\">" . findtekst('2536|O/B', $sprog_id) . "</td>";
		print "</tr>\n";
		if (!$status) $status = 0;
		print "<input type=\"hidden\" name=\"status\" value=\"$status\">";
		print "<input type=\"hidden\" name=\"id\" value=\"$id\">\n";

		$x = 0;
		if (!$ordre_id) $ordre_id = 0;
		$kostpris[0] = $kostsum = 0;
		$blandet_moms = $lagervarer = $tGrossWeight = $tNetWeight = $tVolume = 0;
		$fast_db=array();
		$qtxt = "select * from ordrelinjer where ordre_id = '$ordre_id' order by posnr";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		$lines_found = 0;
		$lines_with_posnr_gt_0 = 0;
		$lines_with_numeric_samlevare = 0;
		while ($row = db_fetch_array($q)) {
			$lines_found++;
			if ($row['posnr'] > 0) $lines_with_posnr_gt_0++;
			if (is_numeric($row['samlevare'])) $lines_with_numeric_samlevare++;
			# Fix for duplicate positions: If item has both saet AND samlevare='on', it's a huvudvaren in a saet collection
			# and will be rendered separately at lines 5151-5152, so skip it here
			$is_huvudvaren_in_saet = ($row['saet'] && $row['samlevare'] == 'on');
			if ($row['posnr'] > 0 && !is_numeric($row['samlevare']) && !$is_huvudvaren_in_saet) {  #Hvis "samlevare" er numerisk,indgaar varen i den ordrelinje,der refereres til - hvis "on" er varen en samlevare.
				$x++;
				$linje_id[$x]        = $row['id'];
				$kred_linje_id[$x]   = $row['kred_linje_id'];
				$posnr[$x]           = $row['posnr'];
				$varenr[$x]          = HtmlEntities(trim($row['varenr']), ENT_COMPAT, $charset);     // Do not remove 'HtmlEntities'
				$beskrivelse[$x]     = HtmlEntities(trim($row['beskrivelse']), ENT_COMPAT, $charset); // Needed with csvimport.
				if ($beskrivelse[$x] == ".") $beskrivelse[$x] = "";
				$enhed[$x]           = HtmlEntities(trim($row['enhed']), ENT_COMPAT, $charset);
				$lager[$x]           = $row['lager'];
				$pris[$x]            = $row['pris'];
				$rabat[$x]           = $row['rabat'] * 1;
				$rabatart[$x]        = $row['rabatart'];
				$procent[$x]         = $row['procent'] * 1;
				$antal[$x]           = $row['antal'] * 1;
				$leveres[$x]         = $row['leveres'];
				$leveret[$x]         = $row['leveret'];
				$vare_id[$x]         = $row['vare_id'];
				$momsfri[$x]         = $row['momsfri'];
				$rabatgruppe[$x]     = $row['rabatgruppe'];
				$m_rabat[$x]         = $row['m_rabat'] * -1;
				$folgevare[$x]       = $row['folgevare'] * 1;
				$varemomssats[$x]    = $row['momssats'] * 1;
				$fast_db[$x]         = (float)$row['fast_db'] * 1;
				$saet[$x]            = $row['saet'];
				$lev_varenr[$x]      = $row['lev_varenr'];
				$kostpris[$x]        = $row['kostpris'];
				if ($vare_id[$x]) {
					$qtxt = "select netweight,netweightunit,grossweight,grossweightunit,length,width,height from ";
					$qtxt .= "varer where id='$vare_id[$x]'";
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$grossWeight[$x]     = $r2['grossweight'];
					$netWeight[$x]       = $r2['netweight'];
					$grossWeightUnit[$x] = $r2['grossweightunit'];
					$netWeightUnit[$x]   = $r2['netweightunit'];
					$itemLength[$x]          = $r2['length'];
					$itemWidth[$x]           = $r2['width'];
					$itemHeight[$x]          = $r2['height'];
					$volume[$x]              = $itemLength[$x] * $itemWidth[$x] * $itemHeight[$x];
				} else {
					$grossWeight[$x] = $netWeight[$x] = $volume[$x] = $itemLength[$x] = $itemWidth[$x] = $itemHeight[$x] = 0;
					$grossWeightUnit[$x] = $netWeightUnit[$x] = 'kg';
				}
				if ($grossWeightUnit[$x] == 'g') $grossWeight[$x] /= 1000;
				if ($netWeightUnit[$x] == 'g')   $netWeight[$x] /= 1000;

				$tGrossWeight += $grossWeight[$x] * $antal[$x];
				$tNetWeight += $netWeight[$x] * $antal[$x];
				$tVolume += $volume[$x] * $antal[$x];

				($row['omvbet']) ? $omvbet[$x] = 'checked' : $omvbet[$x] = NULL;
				if (!$momsfri[$x] && !$varemomssats[$x]) $varemomssats[$x] = $momssats;
				elseif ($varemomssats[$x] > $momssats) $varemomssats[$x] = $momssats;
				// 20261119 A VAT-free or reverse-charge line has no VAT whatever its rate, as in the posted order's block above.
				// It was an elseif, so a line without a rate of its own (a Genfakturer copy, a Del ordre remainder) got the order's rate and the page showed and stored VAT on it.
				if ($momsfri[$x] || $omvbet[$x]) $varemomssats[$x] = 0;
				$serienr[$x] = trim($row['serienr']);
				$samlevare[$x] = $row['samlevare'];
				$projekt[$x] = $row['projekt'];
				($row['kdo']) ? $kdo[$x] = 'checked' : $kdo[$x] = NULL;
				$dbi[$x] = $dg[$x] = $dk_db[$x] = $dk_dg[$x] = $ko_ant[$x] = 0;
				if ($vare_id[$x]) { # 20170703
					#          $r2=db_fetch_array(db_select("select kostpris from varer where id='$vare_id[$x]'")); # udkommenteret 20170906
					#          $kostpris[$x]=$r2['kostpris']*100/$valutakurs; 
					#        }
					#        if ($vare_id[$x]) {
					if ($fast_db[$x]) {
						$kostpris[$x] = $pris[$x] * $fast_db[$x];
						#          } else {
						#            $r2=db_fetch_array(db_select("select kostpris from varer where id='$vare_id[$x]'"));
						#            $kostpris[$x]=$r2['kostpris']*100/$valutakurs;
					}
					if (!$samlevare[$x] || !$vis_saet) $kostsum += $kostpris[$x] * $antal[$x]; #20170703 Tilføjet if (!$samlevare[$x] || !$vis_saet)

					if (!$lager[$x] && $afd_lager) {
						$lager[$x] = $afd_lager;
						db_modify("update ordrelinjer set lager = '$lager[$x]' where id = '$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
					}
					// When ourRefStockSwitch is ON: if the current warehouse has no stock, find one that does
					if (get_settings_value("ourRefStockSwitch", "ordre", "off") === "on" && $vare_id[$x] && $lager[$x]) {
						$r_stock = db_fetch_array(db_select("SELECT sum(beholdning) as qty FROM lagerstatus WHERE vare_id = '$vare_id[$x]' AND lager = '$lager[$x]'", __FILE__ . " linje " . __LINE__));
						if (!$r_stock || $r_stock['qty'] <= 0) {
							$r_alt = db_fetch_array(db_select("SELECT lager FROM lagerstatus WHERE vare_id = '$vare_id[$x]' AND beholdning > 0 ORDER BY beholdning DESC LIMIT 1", __FILE__ . " linje " . __LINE__));
							if ($r_alt && $r_alt['lager']) {
								$lager[$x] = $r_alt['lager'];
								db_modify("update ordrelinjer set lager = '$lager[$x]' where id = '$linje_id[$x]'", __FILE__ . " linje " . __LINE__);
							}
						}
					}
					/*					
					db_modify("update ordrelinjer set kostpris='$kostpris[$x]' where id='$linje_id[$x]'",__FILE__ . " linje " . __LINE__);
					*/
					if ($rabatart[$x] == 'amount') $dbi[$x] = $pris[$x] - $rabat[$x]; #20140424 -= 
					else $dbi[$x] = $pris[$x] - ($pris[$x] * $rabat[$x] / 100); #20140424 -= 
					$dbi[$x] -= $kostpris[$x]; #20140424 -= 
					if ($pris[$x] != 0) $dg[$x] = $dbi[$x] * 100 / $pris[$x];
					else $dg[$x] = 0;
					$dk_db[$x] = dkdecimal($dbi[$x], 2);
					$dk_dg[$x] = dkdecimal($dg[$x], 2);
					
				}
				if (($art == 'DK') && ($antal[$x] < 0)) $bogfor == 0;
				if ($serienr[$x]) {
					$serienumre[$x] = NULL;
					$q2 = db_select("select serienr from serienr where salgslinje_id='$linje_id[$x]' order by serienr", __FILE__ . " linje " . __LINE__);
					while ($r2 = db_fetch_array($q2)) ($serienumre[$x]) ? $serienumre[$x] .= ',' . $r2['serienr'] : $serienumre[$x] = $r2['serienr'];
				}
				if (!$lagervarer && $vare_id[$x]) {
					$qtxt = "select grupper.box8 from varer,grupper where varer.id = '$vare_id[$x]' ";
					$qtxt .= "and grupper.art='VG' and grupper.kodenr=varer.gruppe";
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if ($r2['box8']) $lagervarer = 1;
				}
			}
		}
		$linjeantal = $x;

		$moms = 0;
		$sum = 0;

		$ny_pos = 0;
		$saetnr = 0;
		$saetpris = 0;
		$saet_sum_before = 0;
		$saet_moms_before = 0;
		for ($x = 1; $x <= $linjeantal; $x++) {
			if ($saet[$x]) {
				if ($saetnr && $saetnr != $saet[$x]) { # tilføjer linjen for sætpris # udeladt 20170318
					#        $qtxt="select beskrivelse from ordrelinjer where saet = '$saetnr' and ordre_id='$id' and samlevare='on'";
					#        $r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
					#        list($sum,$dbsum,$blandet_moms,$moms)=explode(chr(9),ordrelinjer($x,$sum,$dbsum,$blandet_moms,$moms,$antal_ialt,'0','0','0','0',$linje_id[$x],'0','','',$r['beskrivelse'],'',$r['lager'],$saetpris,$rabat[$x],'percent','100','1','0',$vare_id[$x],'','0','0',$momssats,'','on','','','','','','','','','','','0','','0',$saetnr,__LINE__));
					$saetpris = 0;
				}
				if (!$saetpris) {
					$saet_sum_before = $sum;
					$saet_moms_before = $moms;
					print "<tr><td><br></td></tr>";
				}
				$linjesum = $pris[$x] * $antal[$x];
				$linjesum -= $linjesum * $rabat[$x] / 100;
				$linjesum += $linjesum * $varemomssats[$x] / 100;
				$saetpris += afrund($linjesum,3);
				$saetnr = $saet[$x];
			} elseif ($saetnr) { #udeladt 21070318  
				#      $r=db_fetch_array(db_select("select beskrivelse from ordrelinjer where saet = '$saetnr' and ordre_id='$id' and samlevare='on'",__FILE__ . " linje " . __LINE__));
				#      list($sum,$dbsum,$blandet_moms,$moms)=explode(chr(9),ordrelinjer($x,$sum,$dbsum,$blandet_moms,$moms,$antal_ialt,'0','0','0','0','0','0','','',$r['beskrivelse'],'',$r['lager'],$saetpris,'0','percent','100','1','0','0','','0','0','0','','','','','','','','','','','','','0','','0',$saetnr,__LINE__));
				$saetpris = 0;
				$saetnr = 0;
				print "<tr><td><br></td></tr>";
			}
			if (!$folgevare[$x] || $folgevare[$x] >= 0) {
				if (!isset($leveret[$x])) $leveret[$x] = 0;
				list($sum, $dbsum, $blandet_moms, $moms, $antal_ialt, $leveres_ialt, $tidl_lev_ialt, $tidl_lev[$x], $levdiff) =
					explode(chr(9), ordrelinjer(
						$x,
						$sum,
						$dbsum,
						$blandet_moms,
						$moms,
						$antal_ialt,
						$leveres_ialt,
						$tidl_lev_ialt,
						$levdiff,
						$projekt[0],
						$linje_id[$x],
						$kred_linje_id[$x],
						$posnr[$x],
						$varenr[$x],
						$beskrivelse[$x],
						$enhed[$x],
						$lager[$x],
						$pris[$x],
						$rabat[$x],
						$rabatart[$x],
						$procent[$x],
						$antal[$x],
						$leveres[$x],
						$leveret[$x],
						$vare_id[$x],
						$momsfri[$x],
						$rabatgruppe[$x],
						$m_rabat[$x],
						$varemomssats[$x],
						$serienr[$x],
						$samlevare[$x],
						$folgevare[$x],
						$projekt[$x],
						$kdo[$x],
						$kobs_ordre_pris,
						$ko_ant[$x],
						$kostpris[$x],
						$dbi[$x],
						$dg[$x],
						$dk_db[$x],
						$dk_dg[$x],
						'0',
						$omvbet[$x],
						$saet[$x],
						$saetnr,
						$grossWeight[$x],
						$netWeight[$x],
						$itemLength[$x],
						$itemWidth[$x],
						$itemHeight[$x],
						$volume[$x],
						__LINE__
					));
			}
			if ($samlevare[$x] == 'on') {
				$q = db_select("select * from ordrelinjer where ordre_id = '$ordre_id' and samlevare = '$linje_id[$x]' order by id", __FILE__ . " linje " . __LINE__);
				while ($r = db_fetch_array($q)) {
					$antal_ialt += $r['antal'];
					if ($r['antal'] != 0) {
						$tmp = 0;
						$q2 = db_select("select antal from batch_salg where linje_id = '$r[id]' and ordre_id='$id' and vare_id = '$r[vare_id]'", __FILE__ . " linje " . __LINE__);
						while ($r2 = db_fetch_array($q2)) {
							$tmp = $tmp + $r2['antal'];
						}
						if ($art == 'DK') $dkantal = dkdecimal(abs($r['antal']), 2);
						else $dkantal = dkdecimal($r['antal'], 2);
						if (substr($dkantal, -1) == '0') $dkantal = substr($dkantal, 0, -1);
						if (substr($dkantal, -1) == '0') $dkantal = substr($dkantal, 0, -2);
					}
					$tidl_lev_ialt += $tmp;
					print "<tr><td></td><td>$r[varenr]</td><td align=\"right\">$dkantal</td><td>$r[enhed]</td><td>$r[lager]</td><td>$r[beskrivelse]</td></tr>";
				}
			}
			print "<input type=\"hidden\" name=\"samlevare[$x]\" value=\"$samlevare[$x]\">\n";
			if ($folgevare[$x] > 0) {
				$x_nr = 0;
				$fv_linje_id = 0;
				for ($i = 1; $i <= $linjeantal; $i++) {
					$tmp = $linje_id[$x] * -1;
					if ($tmp == $folgevare[$i]) {
						$x_nr = $i;
						$fv_linje_id = $linje_id[$i] * 1;
						$fv_varenr = $varenr[$i];
						$fv_salgspris = $pris[$i];
						$fv_kostpris = $kostpris[$i];
						$fv_enhed = $enhed[$i];
						$fv_beskrivelse = $beskrivelse[$i];
						$fv_varemomssats = $varemomssats[$i];
						$fv_db = $fv_salgspris - $fv_kostpris;
						($fv_salgspris != 0) ? $fv_dg = $fv_db * 100 / $fv_salgspris : $fv_dg = 0;
					}
				}
				if (!$fv_linje_id) {
					global $regnaar;
					$qtxt = "select varer.varenr,varer.beskrivelse,varer.enhed,varer.salgspris,varer.kostpris,varer.grossweight,";
					$qtxt .= "varer.netweight,varer.grossweightunit,varer.netweightunit,varer.length,varer.width,varer.height,";
					$qtxt .= "grupper.box4,grupper.box7 from varer,grupper where ";
					$qtxt .= "varer.id = '$folgevare[$x]' and grupper.art='VG' and grupper.kodenr=varer.gruppe";
					$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					$fv_linje_id            = 0;
					$fv_varenr              = $r['varenr'];
					$fv_salgspris           = $r['salgspris'];
					$fv_kostpris            = $r['kostpris'];
					$fv_enhed               = $r['enhed'];
					$fv_beskrivelse         = $r['beskrivelse'];
					$fv_momsfri             = $r['box7'];
					$fv_grossWeight         = $r['grossweight'];
					$fv_netWeight           = $r['netweight'];
					$fv_grossWeightUnit     = $r['grossweightunit'];
					$fv_netWeightUnit       = $r['netweightunit'];
					$fv_itemLength          = $r['length'];
					$fv_itemWidth           = $r['width'];
					$fv_itemHeight          = $r['height'];
					$fv_volume              = $fv_itemLength * $fv_itemWidth * $fv_itemHeight;

					if ($fv_grossWeightUnit == 'g') $fv_grossWeight /= 1000;
					if ($fv_netWeightUnit == 'g')   $fv_netWeight /= 1000;

					$tGrossWeight += $fv_grossWeight * $antal[$x];
					$tNetWeight += $fv_netWeight * $antal[$x];
					$tVolume += $fv_volume * $antal[$x];
					$fv_db = $fv_salgspris - $fv_kostpris;
					($fv_salgspris != 0) ? $fv_dg = $fv_db * 100 / $fv_salgspris : $fv_dg = 0;
					$qtxt = "select moms from kontoplan where kontonr = '$r[box4]' and regnskabsaar = '$regnaar'";
					$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
					if ($tmp = trim($r2['moms'])) { # f.eks S3
						$tmp = substr($tmp, 1); #f.eks 3
						$qtxt = "select box2 from grupper where art = 'SM' and kodenr = '$tmp' and fiscal_year = '$regnaar'";
						$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
						if ($r2['box2']) $fv_varemomssats = $r2['box2'] * 1;
					} else $fv_varemomssats = $momssats;
				}
				$fv_dk_db = dkdecimal($fv_db, 2);
				$fv_dk_dg = dkdecimal($fv_dg, 2);
				list($sum, $dbsum, $blandet_moms, $moms) = explode(chr(9), ordrelinjer($x_nr, $sum, $dbsum, $blandet_moms, $moms, $antal_ialt, $leveres_ialt, $tidl_lev_ialt, $levdiff, $projekt[0], $fv_linje_id, 0, $x, $fv_varenr, $fv_beskrivelse, $fv_enhed, $lager[$x], $fv_salgspris, 0, 'percent', $procent[$x], $antal[$x], $leveres[$x], $leveret[$x], $folgevare[$x], $fv_momsfri, 0, 0, $fv_varemomssats, 0, 0, 0, $projekt[$x], $kdo[$x], 0, 0, $fv_kostpris, $fv_db, $fv_dg, $fv_dk_db, $fv_dk_dg, '1', '', $saet[$x], $saetnr, $fv_grossWeight, $fv_netWeight, $fv_itemLength, $fv_itemWidth, $fv_itemHeight, $fv_volume, __LINE__));
			}

			print "<input type=\"hidden\" name=\"folgevare[$x]\" value=\"$folgevare[$x]\">\n";
			if ($saet[$x] && $saetpris) {
				$y = $x + 1;
				if (!$samlevare[$x] && $saet[$x] && ($saet[$x + 1] != $saet[$x] || $samlevare[$x + 1])) {
					$r = db_fetch_array(db_select("select id,varenr,beskrivelse,lager,vare_id,pris,antal,rabat from ordrelinjer where saet = '$saet[$x]' and ordre_id='$id' and samlevare='on'", __FILE__ . " linje " . __LINE__));
					if ($r) { # Render even if varenr is empty (ordrelinjer now handles this for collections)
						# The hlavovaren's pris holds the rounding diff between sæt total and sum of sub-items.
						# When discount is applied, this diff also gets rabat but is excluded from $sum
						# (because ordrelinjer skips samlevare='on'). Add the discounted diff to $sum here.
						$hlavovaren_rabat = (float)$r['rabat'];
						$hlavovaren_diff = $r['pris'] * (1 - $hlavovaren_rabat / 100);
						$sum += $hlavovaren_diff;

						# Use saetpris if available, otherwise use hovedvaren's own price * antal
						$display_price = $saetpris != 0 ? round($saetpris) : round($r['pris'] * ($r['antal'] ?: 1));
						# Use a unique index for the hlavovaren to prevent its hidden inputs from overwriting the last sub-item's form fields
						$hv_idx = 'hv_' . $saet[$x];
						list($sum, $dbsum, $blandet_moms, $moms) = explode(chr(9), ordrelinjer($hv_idx, $sum, $dbsum, $blandet_moms, $moms, $antal_ialt, '0', '0', '0', '0', $r['id'], '0', '', $r['varenr'], $r['beskrivelse'], '', $r['lager'], $display_price, '0', 'percent', '100', '1', '0', '0', $r['vare_id'], '', '0', '0', '0', '', 'on', '', '', '', '', '', '', '', '', '', '', '0', '', $saet[$x], $saetnr, $grossWeight[$x], $netWeight[$x], $itemLength[$x], $itemWidth[$x], $itemHeight[$x], $volume[$x], __LINE__));
						# Correct rounding: saetpris includes VAT rounded per-item, but sum+moms
						# are accumulated separately causing small discrepancies (e.g. 0.02)
						$saet_sub_total = ($sum - $saet_sum_before) + ($moms - $saet_moms_before);
						$saet_correction = $display_price - $saet_sub_total;
						if (abs($saet_correction) > 0) {
							$moms += $saet_correction;
						}
					}
					$saetnr = 0;
					$saetpris = 0;
				}
			}
		}
		if ($brugsamletpris && $samlet_rabat && $samlet_pris && $samlet_pris != $ordresum) {
			$x++;
			#cho __line__." $sum<br>";
			$diff = afrund($samlet_pris - ($sum + $moms), 3);
			$tmp = $sum + $moms;
			if ($samlet_rabat && $tmp != 0) { #20260706 Added $tmp to avoid division by zero
				$ms = afrund($moms * 100 / ($sum + $moms), 2); #20150318
				$r = db_fetch_array(db_select("select id,beskrivelse from varer where varenr = '$rvnr' or varenr_alias = '$rvnr' or stregkode = '$rvnr'", __FILE__ . " linje " . __LINE__));
				opret_ordrelinje($id, $r['id'], $rvnr, 1, $r['beskrivelse'], $diff, $ms, 100, 'DO', '', '', '0', '', '', '', '', '', '0', '0', $lager[0], __LINE__);
				$r = db_fetch_array(db_select("select * from ordrelinjer where ordre_id = '$id' and varenr = '$rvnr'", __FILE__ . " linje " . __LINE__));
				$vist_rabat = $samlet_pris - $bruttosaetsum . "|" . $samlet_pris;
				#cho __line__." $sum<br>";
				db_modify("update ordrelinjer set lev_varenr='$vist_rabat' where id='$r[id]'", __FILE__ . " linje " . __LINE__);
				#cho __line__." $sum<br>";
				list($sum, $dbsum, $blandet_moms, $moms) = explode(chr(9), ordrelinjer($x, $sum, $dbsum, $blandet_moms, $moms, $antal_ialt, '0', '0', '0', '0', $r['id'], '0', '99', $rvnr, $r['beskrivelse'], '', $r['lager'], $r['pris'], $r['rabat'], 'percent', '100', '1', '0', '0', $r['vare_id'], '', '0', '0', $momssats, '', '', '', '', '', '', '', '', '', '', '', '', '0', '', '0', '0', $grossWeight[$x], $netWeight[$x], $itemLength[$x], $itemWidth[$x], $itemHeight[$x], $volume[$x], __LINE__));
			}
		}
		// SST-902: the unrounded net (lines at 3 decimals), from which the moms below is computed as the invoice does it
		$sumBeforeRounding = $sum;
		$sum = afrund($sum, 2);
		$moms = afrund($moms, 2);

		print "<input type=\"hidden\" name=\"linjeantal\" value=\"$linjeantal\">\n";
		print "<input type=\"hidden\" name=\"lagervarer\" value=\"$lagervarer\">\n";
		if ($status >= 1 && $bogfor != 0 && !$leveres_ialt && $tidl_lev_ialt && $antal_ialt != $tidl_lev_ialt) $del_ordre = 'on';
		else $del_ordre = '';
		if ($kontonr) { # && !$disabled
			$x++;
			$antal[0] = 1;
			$posnr[0] = $linjeantal + 1;
			if ($varenr[0] && isset($_GET['vare_id']) || isset($_GET['varenr'])) { //20150407+20241229
				$fokus = "dkan0"; #20150306 + value i dkan0
				$lager[0] = (int)ifset($_GET, 'lager', 0);

				if (isset($_GET['varenr'])) {
					//+++++ Insert into varer table if not exist 
					// $rsva = $_GET['varenr'];
					// $qr = db_select("select * from varer where varenr = '$rsva'",__FILE__ . " linje " . __LINE__);
					// if (!$rq = db_fetch_array($qr)) {
					//   echo "Nothing here";
					// }
					//+++++
					$beskrivelse = isset($_GET['beskrivelse']) ? [mb_convert_encoding($_GET['beskrivelse'], 'UTF-8', 'ISO-8859-1')] : null;
					$pris = isset($_GET['salgspris']) ? [mb_convert_encoding($_GET['salgspris'], 'UTF-8', 'ISO-8859-1')] : null;

					$gruppe = isset($_GET['gruppe']) ? $_GET['gruppe'] : null;
					$gruppe =  mb_convert_encoding($gruppe, 'UTF-8', 'ISO-8859-1');

					#print "<input type=\"hidden\" name=\"indsat\" value=\"".$_GET['vare_id']."\">"; //For external file, this would be from?
				} else {
					// SST-1176 a variant picked in the lookup is prefilled from its item, its text and its own price (orderLookupPrefill())
					$prefill = orderLookupPrefill((int)ifset($lookupPick, 'item_id', 0), (string)ifset($lookupPick, 'variant_barcode', ''), (string)$varenr[0], (string)$art);
					$beskrivelse[0] = $prefill['beskrivelse'];
					$gruppe = $prefill['gruppe'];
					$pris[0] = $prefill['pris'];
					print "<input type=\"hidden\" name=\"indsat\" value=\"" . $_GET['vare_id'] . "\">";
				}
				if ($incl_moms || isset($_GET['moms'])) {
					if (isset($_GET['varenr']) || isset($_GET['moms'])) {
						//from external source
					} elseif ($gruppe) { // SST-1176 no item found: no item group to look up and no price to add VAT to
						$qtxt = "select box7 from grupper where art='VG' and kodenr='$gruppe' and box7='on' and fiscal_year = '$regnaar'";
						if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
							$momsfri[0] = $r['box7'];
						} else {
							$pris[0] += $pris[0] * $momssats / 100;
						}
					}
				}
			} else {
				$varenr[0] = NULL;
				#        $antal[0]=NULL;
			}
			if (!$lager[0] && $afd_lager) $lager[0] = $afd_lager;
			// When ourRefStockSwitch is ON: if the current warehouse has no stock, find one that does
			if (get_settings_value("ourRefStockSwitch", "ordre", "off") === "on" && $vare_id[0] && $lager[0]) {
				$r_stock = db_fetch_array(db_select("SELECT sum(beholdning) as qty FROM lagerstatus WHERE vare_id = '$vare_id[0]' AND lager = '$lager[0]'", __FILE__ . " linje " . __LINE__));
				if (!$r_stock || $r_stock['qty'] <= 0) {
					$r_alt = db_fetch_array(db_select("SELECT lager FROM lagerstatus WHERE vare_id = '$vare_id[0]' AND beholdning > 0 ORDER BY beholdning DESC LIMIT 1", __FILE__ . " linje " . __LINE__));
					if ($r_alt && $r_alt['lager']) $lager[0] = $r_alt['lager'];
				}
			}
			if ($lagerantal > 1) {
				$stockId = $lager[0];
				for ($l = 0; $l < count($lagernr); $l++) {
					if ($lagernr[$l] == $lager[0]) $lager[0] = $lagernavn[$l];
				}
			}
			if ($art != 'OT') { // ordrelinje til indtastning behøves ikke at vises ved 'Original tilbud' #20140716
				$fast_db1 = ifset(ifset($fast_db, 0, 0), 0, 0);
				// print "<tr class='ordrelinje'>\n";
				print "<tr class='ordrelinje' data-line-id='$x'>\n";
				#print "<td colspan = '2' valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right;width:50px;\" name=\"posn0\" value=\"$posnr[0]\"></td>\n";
				// print "<td colspan = '0' valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right;width:50px;\" name=\"posn0\" value=\"$posnr[0]\"></td>\n"; #20240426
				//  print "<td valign = 'top'>";

				print "<td style='background:#f9f9f9;'></td>"; // Empty cell for input row
				print "<td valign='top'><input class='inputbox' type='text' style='text-align:right;width:50px;' name='posn0' value='$posnr[0]'></td>\n";
				if ($art == 'DK') print "<td valign = 'top'><input class = 'inputbox' readonly=\"readonly\" size=\"12\" name=\"vare0\" onfocus=\"document.forms[0].fokus.value=this.name;\"></td>\n";
				else  print "<td valign = 'top'><input class = 'inputbox' style=\"padding:2px;\" type = 'text' size=\"12\" name=\"vare0\" onfocus=\"document.forms[0].fokus.value=this.name;\" value=\"" . htmlspecialchars((string)$varenr[0], ENT_QUOTES, $charset) . "\"></td>\n"; #20180305
				print "<td valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right;width:50px\" name=\"dkan0\" placeholder=\"$antal[0]\"></td>\n";
				print "<td valign = 'top'><input class = 'inputbox' type = 'text' style=\"background: none repeat scroll 0 0 #e4e4ee\" readonly=\"readonly\" size=\"4px\"></td>\n"; #enhed0
				//print "<td valign = 'top'><input class = 'inputbox' type = 'text' size=\"58\" name=\"beskrivelse0\" onfocus=\"document.forms[0].fokus.value=this.name;\"></td>\n";
				if ($lagerantal > 1) {
					print "<td valign = 'top'>";
					print "<input type=\"hidden\" name=\"lager[0]\" value=\"$lager[0]\">";
					print "<input class = 'inputbox' type = 'text' style=\"text-align:right;width:35px\" name=\"lagr0\" placeholder=\"$lager[0]\"></td>\n";
				}
				print "<td valign = 'top'><textarea class=\"autosize inputbox ordreText comment\" id=\"comment\" rows=\"1\" cols=\"58\" name=\"beskrivelse0\" placeholder=\"" . htmlspecialchars((string)$beskrivelse[0], ENT_QUOTES, $charset, false) . "\" onfocus=\"document.forms[0].fokus.value=this.name; var val=this.value; this.value=''; this.value= val;\"></textarea></td>\n"; #2013.11.27 Ændret til textarea, så hele texten vises #2013.11.29 indsat ny onfocus da chrome ikke satte curser efter tekst
				print "<td valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right\" size=\"10\" name=\"pris0\" placeholder=\"" . formatOrderUnitPrice($pris[0]) . "\"></td>\n";
				print "<td valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right\" size=\"4\" name=\"raba0\">\n";
				if ($procentfakt) print "</td><td valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right\" size=\"4\" name=\"proc0\" value=\"100,00\">\n";
				else print "<input type=\"hidden\" name=\"proc0\" value=\"100,00\">\n";
				print "<input type = 'hidden' name = 'fast_db[0]' value = '" . $fast_db1 . "'></td>";
				print "<td valign='top'>
        <input class='inputbox' 
        type='text' 
        style='background: none repeat scroll 0 0 #e4e4ee' 
        readonly='readonly' 
        size='10'>
        </td>\n";
				if ($vis_projekt && !$masterprojekt) print "<td></td>";
				if ($genfakt) print "<td title=\"" . findtekst('1488|Afmærk dette felt hvis ordrelinjen ikke skal med ved genfakturering / kopiering.', $sprog_id) . "\"><input class = 'inputbox' name=\"kdo[0]\" type=\"checkbox\"></td>\n";
				if ($status  < 2) {

					print "<td> </td>"; // Empty cell for input row
					print "<td> </td>"; // Empty cell for input row
				}
				$txt1489 = str_replace('\n', "\n", findtekst('1489|Indsættes for at lave fed tekst. Sæt cursoren imellem <b> og </b>. (F.eks. <b>Lorem ipsum</b>)', $sprog_id));
				$txt1490 = str_replace('\n', "\n", findtekst('1490|Indsættes for at lave kursiv tekst. Sæt cursoren imellem <i> og </i>. (F.eks. <i>Lorem ipsum</i>) Kan også bruges til tom linje. Her insættes <i></i> uden tekst.', $sprog_id));
				print "<td valign = 'top' colspan=\"2\"><input type=\"button\" name=\"insert\" class=\"button white small bold\" value=\"B\" style=\"border-radius: 4px;\" onClick=\"this.form.beskrivelse0.value=this.form.beskrivelse0.value.concat('<b></b>'); this.form.beskrivelse0.focus();\" title=\"$txt1489\">\n"; #2013.11.29 Sætter fokus på felt ved clik
				print "<input type=\"button\" name=\"insert\" class=\"button white small italic\" value=\"I\" style=\"border-radius: 4px;\" onClick=\"this.form.beskrivelse0.value=this.form.beskrivelse0.value.concat('<i></i>'); this.form.beskrivelse0.focus();\" title='$txt1490'></td>\n";
				print "</tr>\n";
			}
			if ($procenttillag) {
				$r = db_fetch_array(db_select("select beskrivelse from varer where varenr = '$procentvare' or varenr_alias = '$procentvare' or stregkode = '$procentvare'", __FILE__ . " linje " . __LINE__));
				$tillag = $sum * $procenttillag / 100;
				$beskr = var2str($r['beskrivelse'], $id, $posnr[$x], $varenr[$x], $dkantal[$x], $enhed[$x], $dkpris, $dkprocent, $serienr[$x], $varemomssats[$x], $dkrabat[$x]);
				$beskr = str_replace('$procenttillæg;', dkdecimal($procenttillag, 2), $beskr);
				print "<tr>\n";
				print "<td></td>\n";
				print "<td>$procentvare</td>\n";
				print "<td></td>\n";
				print "<td></td>\n";
				print "<td>$beskr</td>\n";
				print "<td></td>\n";
				print "<td></td>\n";
				print "<td></td>\n";
				print "<td align=right>" . dkdecimal($tillag, 2) . "</td>\n";
				if ($art != 'OT') print "<td></td>\n"; #20140716
				print "</tr>\n";
				$sum += $tillag;
				$sumBeforeRounding += $tillag;
				$dbsum += $tillag;
				$moms += $tillag / 100 * $momssats;
			}

			print "<input type=\"hidden\" name=\"sum\" value=\"$sum\">\n";

			// SST-902: from the unrounded net and rounded to øre, like momsupdat() in includes/ordrefunc.php does when the order is invoiced.
			// With the rounded $sum, 2 x 139,648 showed and stored moms 69,825 (69,83 / 349,13) while the invoice is 69,82 / 349,12.
			if (!$blandet_moms && !$incl_moms) $moms = afrund($sumBeforeRounding * $momssats / 100, 2); #tilfojet 20100923 grundet afrundingsfejl på ordre med rabat
			$moms = afrund($moms * 1, 3);

			$kostpris[0] *= 1;
			if ($sum < 100000000000 && $kostsum < 100000000000) {
				db_modify("update ordrer set sum=$sum,kostpris=$kostsum,moms=$moms where id=$id", __FILE__ . " linje " . __LINE__);
			} elseif ($sum >= 100000000000) print tekstboks("Beløbet (" . dkdecimal($sum) . ") er for stort, reducer pris eller vareantal");
			else print tekstboks("Kostsummen (" . dkdecimal($kostsum) . ") er for stor, reducer kostpris eller vareantal");

			if ($art == 'DK') {
				$sum = $sum * -1;
				$moms = $moms * -1;
			}
			$ialt = ($sum + $moms);

			$r = db_fetch_array(db_select("select sum(antal) as total from ordrelinjer where ordre_id = '$id'", __FILE__ . " linje " . __LINE__));


			print "<tr><td colspan='12'><table bordercolor='#FFFFFF' border='1' cellspacing='0' cellpadding='0' width='100%'><tbody>\n"; # Tabel 4.5.1 ->
			print "<tr>\n";
			print "<td width=\"14.2%\" align=\"center\">" . findtekst('8457|Nt/Bt', $sprog_id) . " " . number_format($tNetWeight, 1, ',', '.') . "/";
			print number_format($tGrossWeight, 1, ',', '.') . " Kg</td>\n";
			print "<td width=\"14.2%\" align=\"center\">";
			print findtekst("2373|I alt", $sprog_id) . " " . rtrim(rtrim(dkdecimal($r["total"], 3), '0'), ",") . " / ";
			print number_format($tVolume, 0, ',', '.') . " cm&sup3;</td>\n";
			print "<td align=\"center\">";
			print findtekst('2372|Nettosum', $sprog_id) . " " . dkdecimal($sum, 2) . "</td>\n";
			if ($vis_saet) $dkb = $sum - $kostsum;
			else $dkb = $dbsum;
			$dbLabel = htmlspecialchars(findtekst('8456|DB', $sprog_id), ENT_QUOTES, $charset);
			$dgLabel = htmlspecialchars(findtekst('4989|DG', $sprog_id), ENT_QUOTES, $charset);
			if (get_settings_value("showDB", "ordre", "") != "on") {
				print "<td width=\"14.2%\" align=\"center\"  title=\"$dbLabel: $baseCurrency " . dkdecimal($dkb * $valutakurs / 100, 2) . "\">";
				if (!$vis_saet) print "$dbLabel: " . dkdecimal($dkb, 2);
			} else {
				print "<td width=\"14.2%\" align=\"center\" >";
			}
			print "</td>\n";
			if ($sum) $dg_sum = ($dkb * 100 / $sum);
			else $dg_sum = dkdecimal(0, 2);
			if (get_settings_value("showDG", "ordre", "") != "on") {
				print "<td width=\"14.2%\" align=\"center\"  title=\"$dgLabel:" . dkdecimal($dg_sum, 2) . "%\">";
				if (!$vis_saet) print "$dgLabel: " . dkdecimal($dg_sum, 2) . "%";
			} else {
				print "<td width=\"14.2%\" align=\"center\" >";
			}
			print "</td>\n";
			print "<td width=\"14.2%\" align=\"center\" align=\"center\">";
			print findtekst('770|Moms', $sprog_id) . ":&nbsp;" . dkdecimal($moms, 2) . "</td>\n";
			if (get_settings_value("showDG", "ordre", "") != "on") {
				print "<td width=\"14.2%\" align=\"center\" align=\"center\" title=\"$dgLabel:" . dkdecimal($dg_sum, 2) . "%\">";
			} else {
				print "<td width=\"14.2%\" align=\"center\" align=\"center\" >";
			}
			print findtekst('2373|I alt', $sprog_id) . ":";
			if ($brugsamletpris && $art == 'DO') {
				print "<input type=\"hidden\" name=\"ordresum\" value=\"" . afrund($ialt, 2) . "\">";
				print "<input style=\"width:100px;text-align:right\" type = 'text' name=\"samlet_pris\" value=\"" . dkdecimal($ialt, 2) . "\">";
			} else print dkdecimal($ialt, 2);
			print "</td>\n";
		}
		print "</tbody></table></td></tr>\n"; # <- Tabel 4.5.1
		if ($fokus != 'dkan' . count($vare_id)) print "<input type=\"hidden\" name=\"fokus\">\n"; #20151019
		print "<tr><td align=\"center\" colspan=\"12\">\n";
		print "<table width=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody><tr>\n"; # Tabel 4.5.2 ->

		$qtxt = "select var_value from settings where var_name='orderNoteEnabled'";
		# MB-107 a webshop line that was not created leaves a warning in the notes; it shows without the setting
		$webshopWarning = db_fetch_array(db_select("select id from ordrer where id='$id' and notes like '%linjen blev ikke oprettet%'", __FILE__ . " linje " . __LINE__));
		if (($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) || $webshopWarning) {
			if ($webshopWarning || $r['var_value']) {
				$qtxt = "select notes from ordrer where id='$id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$orderNoteText = $r['notes'];
				($orderNoteText) ? $color = 'red' : $color = 'black';
				print "<div class='textareaBeholder'>";
				print "<a href='#nav'><span title='" . findtekst('1713|Udvid tekstfeltet ved at hive i hjørnet', $sprog_id) . "' style='color:$color; font-weight:bold;'>" . findtekst('1712|Bemærkning til ordre', $sprog_id) . "</span></a><br />\n";
				print "<div class='expandable' id='nav'><div class='textwrapper'>";
				print "<textarea rows='3' style='width:100%;' name='orderNoteText'>" . htmlspecialchars((string)$orderNoteText, ENT_QUOTES, $charset) . "</textarea>";
				print "</div>\n";
				print "</div>\n";
				print "</div>\n";
			}
		}

		// TODO: Change button border radius here
		if ($status < 3) {
			if ($levdiff) $status = 1;
			elseif ($status == 1) $status++;
			//if ($status<1) $width="33%";
			//elseif ($sum!=0) $width="25%";
			if ($hurtigfakt == 'on' && $fakturadato) print "<input type=\"hidden\" name=\"levdato\" value=\"$fakturadato\">\n";
			print "<input type=\"hidden\" name=\"valutakurs\" value=\"$valutakurs\">\n";
			print "<input type=\"hidden\" name=\"status\" value=\"$status\">\n";
			$txt = findtekst('3|Gem', $sprog_id);
			print "<td align=\"center\" width=$width><input type=\"submit\" class=\"button green medium\" id=\"submit\" style=\"width:75px; border-radius: 4px;\" accesskey=\"g\" value=\"$txt\" name = 'save' onclick=\"javascript:docChange = false;\"></td>\n";

			if ($art != 'OT') { # Fjerner knappen opslag hvis art er = OT (original tilbud) #20140716
				$txt = findtekst('644|Opslag', $sprog_id);
				print "<td align=\"center\" width=$width><input type=\"submit\" class=\"button blue medium\" style=\"width:75px; border-radius: 4px;\" accesskey=\"o\" value=\"$txt\" name ='lookUp' "; #
				if ($art == "DK") print "disabled=\"disabled\" ";
				print "onclick=\"javascript:docChange = false;\"></td>\n";
			}

			if ($status <= 3 && $bogfor != 0 && $hurtigfakt != 'on' && $leveres_ialt) {
				if ($art == 'DO') print "<td align=\"center\"  width=$width><input type=\"submit\" class=\"button gray medium\" style=\"width:75px; border-radius: 4px;\" accesskey=\"l\" value=\"" . findtekst('1483|Levér', $sprog_id) . "\" name=\"deliver\" onclick=\"javascript:docChange = false;\"></td>\n";
				else print "<td align=\"center\" width=$width title=\"" . findtekst('1491|Klik her for at tage varer retur', $sprog_id) . "\"><input type=\"submit\"  class=\"button gray medium\" style=\"width:75px; border-radius: 4px;\" accesskey=\"l\" value=\"" . findtekst('1485|Modtag', $sprog_id) . "\" name=\"receive\" onclick=\"javascript:docChange = false;\"></td>\n";
			}
			$confirm2  = findtekst('1524|Faktura sendes som email til', $sprog_id); #Faktura sendes som email til
			$confirm3  = findtekst('1525|Faktura tilføjes PBS/Nets liste!', $sprog_id);
			$confirm4  = findtekst('1526|Faktura genereres som OIOUBL fil!', $sprog_id); #Faktura genereres som OIOUBL fil!
			$confirm5  = findtekst('1527|Fakturadato sættes til', $sprog_id);
			$confirm6  = findtekst('1528|Betalingsbetingelser er sat til', $sprog_id);
			$confirm7  = findtekst('1529|dage og betaling til', $sprog_id);
			$confirm8  = findtekst('1530|Vil du det?', $sprog_id);
			$confirm9  = findtekst('1531|Fakturadato er ikke idag!', $sprog_id);
			$confirm10 = findtekst('1533|Ordre omdannes til kreditnota ved fakturering!', $sprog_id);
			$confirm11 = findtekst('1534|Kreditnota sendes pr. mail til', $sprog_id);
			$confirm12 = findtekst('1535|Tilbud udskrives som PDF. Ved fakturering udskrives til OIOUBL', $sprog_id);
			$confirm13 = findtekst('1536|Ordrebekrftelse udskrives som PDF. Ved fakturering udskrives til OIOUBL', $sprog_id);
			$confirm14 = findtekst('1537|Tilbud sendes pr mail til', $sprog_id);
			$confirm15 = "";
			$confirm16 = findtekst('1538|Ordrebekræftelse sendes pr mail til', $sprog_id);
			$txt1	   = findtekst('1539|Klik her for at opdele ordren i 2.<br>Den ene vil indeholde ikke leverede varer<br>Den anden vil indeholde leverede varer', $sprog_id);
			$txt2      = findtekst('1540|Handicappet', $sprog_id);
			$txt3      = findtekst('1541|Vælg betalingsmåde', $sprog_id);

			$tiltext   = findtekst('1532|Beløb til betaling stemmer ikke', $sprog_id);
			if ($del_ordre != 'on' && (($status == 2 && $bogfor != 0) || ($status > 0 && $hurtigfakt == 'on'))) {
				$disabled = NULL;
				$titletext = '';
				$tmp = "";
				$dd = dkdato(default_invoice_date($id));

				if ($art != 'DK' && !$dan_kn) {
					if ($udskriv_til == 'email') $tmp = "onclick=\"return confirm('$confirm2 $email')\"";
					elseif ($udskriv_til == 'PBS') $tmp = "onclick=\"return confirm('$confirm3')\"";
					elseif ($udskriv_til == 'oioubl') $tmp = "onclick=\"return confirm('$confirm4')\"";
					elseif (!$fakturadato) $tmp = "data-confirm-key=\"invoice_date\" onclick=\"return confirm('$confirm5 $dd!')\"";
					else $tmp = "";
					if ($vis_saet) {
						if (($betalingsbet == 'Netto' || $betalingsbet == 'Lb.md') && is_numeric($felt_2) && $felt_2 != 0) { #20150313
							$tmp = "onclick=\"return confirm('$confirm6 $betalingsbet $betalingsdage $confirm7 $felt_1!\\\n $confirm8')\"";
						} else {
							if ($fakturadate && $fakturadate != date('Y-m-d')) $tmp = "onclick=\"return confirm('$confirm9\\\n $confirm8')\"";
						}
						// PHP 8 fatal on new orders where these are NULL/string -- cast to float first.
						$diff = abs((float)$felt_2 + (float)$felt_4 - ((float)$sum + (float)$moms));
						if ($diff > 0.01) {
							$disabled = 'disabled';
							$titletext = "$tiltext ($felt_2+$felt_4 - $sum+$moms = $diff)";
						}
						if (!$betalt && $vis_betalingslink) $disabled = 'disabled';
					}
					$disabled = '';
					
					$lockPayment = get_settings_value("lockedInvoiceButton", "debitor", "");
					if (saldi_assist_invoice_payment_locked($betalt, (bool)($vis_betalingslink ?? false), (string)$lockPayment, (string)$ref, (string)$felt_1)) {
						$disabled = 'disabled';
					}
					
					$txt = findtekst('2374|Fakturér', $sprog_id);
					$disabled_style = ($disabled) ? "opacity:0.6; cursor:not-allowed; background-color:#cccccc;" : "";
					print "<td align='center' width='$width' title='$titletext'><input $disabled type='submit' class='button gray medium' style='width:75px; border-radius: 4px; $disabled_style' accesskey='f' value='$txt' name='doInvoice' $tmp></td>\n";
				} else {
					if ($vis_saet) {
						$disabled = NULL;
						$titletext = '';
						if ($art == 'DO') $diff = afrund(($felt_2 + $felt_4) - ($sum + $moms), 2);
						else $diff = afrund(($felt_2 + $felt_4) + ($sum + $moms), 2);
						if ($diff) {
							$disabled =  $txt2;
							$titletext = $txt3;
						}
					}
					if ($art == 'DO' && $dan_kn) $tmp = "onclick=\"return confirm('$confirm10')\"";
					if ($mail_fakt) $tmp = "onclick=\"return confirm('$confirm11 $email')\"";
					
					print "<td align=\"center\" width=\"$width\" title=\"$titletext\"><input $disabled type=\"submit\" class=\"button gray medium\" style=\"width:75px; border-radius:4px;\" accesskey=\"f\" value=\"Kredit&eacute;r\" name=\"b_submit\" $tmp></td>\n";
				}
			} elseif ($del_ordre == 'on') {
				$txt = "$txt1";
				print "<td align=\"center\" width=\"$width\" >
					<span onmouseover=\"return overlib('$txt',WIDTH=800);\" onmouseout=\"return nd();\">
					<input type=\"submit\" class=\"button gray medium\" accesskey=\"f\" value=\"Del ordre\" name=\"b_submit\" style=\"width:75px; border-radius:4px;\" onclick=\"javascript:docChange = false;\"></span></td>\n";
			}
			if ($linjeantal > 0 && $konto_id && ($art == 'DO' || $art == 'OT')) { # skal også med ved 'original tilbud' (OT) #20140716
				if ($udskriv_til == 'oioubl' && $status <= 1) $tmp = "onclick=\"return confirm('$confirm12')\"";
				elseif ($udskriv_til == 'oioubl' && $status < 3) $tmp = "onclick=\"return confirm('$confirm13')\"";
				elseif ($mail_fakt && $status < 1) $tmp = "onclick=\"return confirm('$confirm14 $email')\"";
				elseif ($mail_fakt && $hurtigfakt && $status < 3) $tmp = "onclick=\"return confirm('$confirm15 $email')\"";
				elseif ($mail_fakt && $status < 2) $tmp = "onclick=\"return confirm('$confirm16 $email')\"";
				else $tmp = "";
				if ($udskriv_til == 'email') {
					$b_name = 'send';
					$txt  = findtekst('2310|Send', $sprog_id);
				} else {
					$b_name = 'print';
					$txt = findtekst('880|Udskriv', $sprog_id);
				}

				print "<td align=\"center\" width=$width><input type=\"submit\" class=\"button gray medium\" style=\"width:75px; border-radius: 4px;\" value=\"$txt\" name=\"$b_name\" $tmp title=\"$tekst2\" onclick=\"javascript:docChange = false;\"></td>\n";
			}
			# 20261118 SST-1031 an OT on a case is copied with the case copy below; the general copy made a broken OT on the same case
			if ($art != 'DK' && !($art == 'OT' && $sag_id)) print "<td align=\"center\"><input type=\"submit\" class=\"button gray medium\" style=\"width:75px; border-radius: 4px;\" value=\"" . findtekst('1100|Kopier', $sprog_id) . "\" name=\"copy\" title=\"" . findtekst('1459|Kopiér til ny ordre med samme indhold', $sprog_id) . "\"></td>\n";
			$txt = findtekst('2375|Sæt', $sprog_id);
			if ($status < 3 && !$betalt && $vis_saet && $konto_id) {
				print "<td align=\"center\" width=$width><input type=\"button\" class=\"button gray medium\" style=\"width:75px; border-radius: 4px;\" value=\"$txt\" name=\"ret_saet\" title=\"" . findtekst('1498|Klik her for at oprette eller rette i varesæt', $sprog_id) . "\" onclick=\"jacascript:window.location.href='saetpris.php?id=$id'\"></td>\n";
			} elseif ($status < 3 && $brugsamletpris && $svnr && $konto_id) {
				print "<td align=\"center\" width=$width><input type=\"button\" class=\"button gray medium\" style=\"width:75px; border-radius: 4px;\" value=\"$txt\" name=\"ret_saet\" title=\"" . findtekst('1498|Klik her for at oprette eller rette i varesæt', $sprog_id) . "\" onclick=\"jacascript:window.location.href='saetpris.php?id=$id'\"></td>\n";
			}
			$tekst = findtekst('155|Vil du slette denne ordre?', $sprog_id);
			$tekst2 = findtekst('156|Klik her for at slette hele ordren. Hvis du blot vil slette en ordrelinje skal du sætte - (minus) som pos.nr.', $sprog_id);
			if (count($leveret) == 0 && !$betalt && $art != 'OT' && $id) {
				print "<td align=\"center\"><input type=\"submit\" class=\"button rosy medium\" style=\"width:75px; border-radius: 4px;\" value=\"" . findtekst('1099|Slet', $sprog_id) . "\" name=\"delete\" onclick=\"return confirm('$tekst')\" title=\"$tekst2\"></td>\n";
			}
			#this is such incase lerevet is aleady array, it won't return wrong value
			#    }
			if ($art == 'OT' && $sag_id) {
				print "<td align=\"center\"><a class=\"button gray medium mozMedium\" style=\"\" ";
				print "title=\"" . findtekst('1492|klik her for at kopiér tilbud til ny sag', $sprog_id) . "\" ";
				print "href=\"../sager/sager.php?funktion=kopi_ordre&amp;sag_id=$sag_id&amp;konto_id=$konto_id&amp;";
				print "ordre_id=$id&amp;returside=ordre\">" . findtekst('1493|Kopiér', $sprog_id) . "</a></td>\n";
			}

			if (!$sag_id) {
				include("../includes/topline_settings.php");
				$pluklisteEmail = get_settings_value("pluklisteEmail", "ordre", "");
				$printPopupQuery = nav_popup_query($_GET, $_POST);
				$printReturside = urlencode("../debitor/ordre.php?id=$id&returside=$returside");
				if ($visPlukliste) {
					print "<td align=\"center\"><button type='button' onclick=\"window.location.href='udskriftsvalg.php?{$printPopupQuery}id=$id&valg=-1&formular=9&returside=$printReturside'\" style='$buttonStyle;cursor:pointer;border-radius:4px;padding:0.2rem;width:110px;'>Print plukliste</button></td>\n";
				}
				// Writing field: same rule as the button beside it. Until SST-828 this was gated on
				// the mail setting alone, so it showed on invoices and tilbud where the button did not.
				if ($visPlukliste && $pluklisteEmail) {
					print "<td align=\"center\" style=\"white-space:nowrap;\">";
					print "<input type='text' id='plukkommentar2' placeholder='Kommentar...' style='width:120px;margin-right:4px;padding:0.2rem;box-sizing:border-box;vertical-align:middle;' class='inputbox'>";
					print "<button type='button' onclick=\"var f=document.createElement('form');f.method='POST';f.action='sendPlukliste.php';var i=document.createElement('input');i.type='hidden';i.name='id';i.value='$id';f.appendChild(i);var k=document.createElement('input');k.type='hidden';k.name='kommentar';k.value=document.getElementById('plukkommentar2').value;f.appendChild(k);document.body.appendChild(f);f.submit();\" style='$buttonStyle;cursor:pointer;border-radius:4px;padding:0.2rem;width:110px;vertical-align:middle;'>Send plukliste</button>";
					print "</td>\n";
				}
			}
			print "</tbody></table></td></tr>\n"; # <- Tabel 4.5.2
			print "</form>\n";
			print "</tbody></table></td></tr>\n"; # <- Tabel 4.5

			//print "<tr><td></td></tr>\n";
		} # end if ($status < 3)
		if ($konto_id) {
			$r = db_fetch_array(db_select("select kreditmax from adresser where id = '" . (int)$konto_id . "'", __FILE__ . " linje " . __LINE__));
			if ($kreditmax = floatval(ifset($r, 'kreditmax', 0))) { // 20210719 checked whether it is set as it was throwing a boolean error // Changed it from string * int to floatval to avoid type errors.
				if ($valutakurs) $kreditmax = $kreditmax * 100 / $valutakurs;
				$q = db_select("select * from openpost where konto_id = '" . (int)$konto_id . "' and udlignet='0'", __FILE__ . " linje " . __LINE__);
				$tilgode = 0;
				// 20261119 An order without a valuta is in kroner, as bogfor_nu() posts it; it was taken for a foreign currency without a rate.
				$kreditValuta = $valuta ? $valuta : $baseCurrency;
				$noRateInvoices = array(); // invoices whose post could not be converted, shown in one alert after the loop
				$noRateFound = false;
				while ($r = db_fetch_array($q)) {
					if (!$r['valuta']) $r['valuta'] = $baseCurrency;
					if (!$r['valutakurs'] && $r['valuta'] == $baseCurrency) $r['valutakurs'] = 100; // only a base-currency post may default to 100
					// NULL or NaN cannot be calculated with: such an amount counts as 0
					$postAmount = is_numeric($r['amount']) ? (float)$r['amount'] : 0;
					// a foreign post needs a positive rate; a missing, zero, negative or non-numeric rate means it cannot be converted
					$postRate = is_numeric($r['valutakurs']) ? (float)$r['valutakurs'] : 0;
					if (!is_finite($postRate) || $postRate <= 0) $postRate = null;
					$opp_amount = 0; // a post that cannot be converted adds nothing, and the previous post's amount is not counted again
					$noRate = false;
					if ($kreditValuta == $baseCurrency && $r['valuta'] != $baseCurrency) {
						if ($postRate === null) $noRate = true;
						else $opp_amount = $postAmount * $postRate / 100;
					} elseif ($kreditValuta != $baseCurrency && $r['valuta'] == $baseCurrency) {
						$r3 = false; // a post without a date has no rate to look up
						if ($r['transdate']) {
							$r3 = db_fetch_array(db_select("select kurs from grupper,valuta where grupper.art='VK' and grupper.box1='" . db_escape_string((string)$kreditValuta) . "' and valuta.gruppe = " . nr_cast('grupper.kodenr') . " and valuta.valdate <= '" . db_escape_string((string)$r['transdate']) . "' order by valuta.valdate desc", __FILE__ . " linje " . __LINE__));
						}
						$rateKurs = ($r3 && is_numeric($r3['kurs'])) ? (float)$r3['kurs'] : 0;
						if ($rateKurs > 0) $opp_amount = $postAmount * 100 / $rateKurs; // a rate of 0 or no rate is handled as no rate
						else $noRate = true;
					} elseif ($kreditValuta != $baseCurrency && $r['valuta'] != $baseCurrency && $r['valuta'] != $kreditValuta) {
						if ($postRate === null) $noRate = true;
						else {
							$tmp = $postAmount * $postRate / 100; // the post in the base currency
							$opp_amount = ($valutakurs) ? $tmp * 100 / $valutakurs : $tmp; // and in the order's currency
						}
					} else $opp_amount = $postAmount;
					if ($noRate) {
						$noRateFound = true;
						$noRateInvoice = trim((string)$r['faktnr']); // a post without an invoice number is not named, and each invoice only once
						if ($noRateInvoice !== '') $noRateInvoices[] = $noRateInvoice;
					}
					$tilgode = $tilgode + $opp_amount;
				}
				if ($noRateFound) {
					$noRateInvoices = array_values(array_unique($noRateInvoices));
					$alertJs = jsString(array(findtekst('1850|Ingen valutakurs for faktura', $sprog_id), ($noRateInvoices) ? ' ' . implode(', ', $noRateInvoices) : ''));
					print "<script>window.addEventListener('load', function () { alert($alertJs); });</script>\n";
				}
				if ($kreditmax < $ialt + $tilgode) {
					$tmp = dkdecimal(($ialt + $tilgode) - $kreditmax, 2);
					$alert1 = findtekst('1851|Kreditloft overskrides med', $sprog_id); #20210809
					print "<big><span style='color:#FF0000';>$alert1 $valuta $tmp</span></big><br>\n";
				}
			} # end  if ($kreditmax....
		}
		print "</tbody></table></td></tr>\n"; # <- Tabel 4
		print "</form>\n"; # 
	} # end else for (if ($status>=3))

	// SD-774: the popup asking for the receiver's CVR (orderIncludes/einvoiceCvr.php).
	einvoiceCvrPopupView(
		array(
			'id'             => $id,
			'art'            => $art,
			'status'         => $status,
			'udskriv_til'    => $udskriv_til,
			'digital_status' => $digitalStatus ?? '',
			'ean'            => $ean,
			'cvrnr'          => $cvrnr,
			'land'           => $land,
			'konto_id'       => $konto_id,
		),
		einvoiceCvrRedirectPending($b_submit),
		$sprog_id,
		$db_encode
	);

	# Malene, dette er enden

	# ADD LINK TO GLS!! 
	$qtxt = "select var_name,var_value from settings where var_grp in ('GLS', 'DFM')";
	$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($r['var_name'] == 'gls_id')    $gls_id    = $r['var_value'];
		if ($r['var_name'] == 'gls_user')  $gls_user  = $r['var_value'];
		if ($r['var_name'] == 'gls_pass')  $gls_pass  = $r['var_value'];
		if ($r['var_name'] == 'gls_ctId')  $gls_ctId  = $r['var_value'];
		if ($r['var_name'] == 'dfm_id')    $dfm_id    = $r['var_value'];
		if ($r['var_name'] == 'dfm_user')  $dfm_user  = $r['var_value'];
		if ($r['var_name'] == 'dfm_pass')  $dfm_pass  = $r['var_value'];
		if ($r['var_name'] == 'dfm_agree') $dfm_agree = $r['var_value'];
		if ($r['var_name'] == 'dfm_hub')   $dfm_hub   = $r['var_value'];
		if ($r['var_name'] == 'dfm_type')  $dfm_type  = $r['var_value'];
	}

	if (($gls_user) || (($dfm_user) && ($status >= 3))) print "<tr><td align=\"center\"><br>";
	if ($gls_user) {
		$q = db_select("select gls_label, fedex_label from ordrer where id = '$id'", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);

		// Button is always blue by default, turns green only after successful download
		$gls_stil = "background-color: #4a90d9; border: 1px #8f8f9d solid; border-radius: 4px; color: white;";
		$fedex_stil = $r["fedex_label"] == "t" ? "background-color: #6bff92; border: 1px #8f8f9d solid; border-radius: 4px;" : "border-radius: 4px;";

		//print "<form name=\"form\" action=\"http://api.gls.dk/ws/\"  method=\"POST\">".
		print "<div style='text-align: center;'>";

		print "<iframe id='gls_download_frame' name='gls_download_frame' style='display:none;'></iframe>";

		print "<form name=\"GLS\" id=\"gls_form\" method=\"POST\" target=\"gls_download_frame\">";
		print "<input type=\"hidden\" name=\"tGrossWeight\" value=\"$tGrossWeight\">\n";
		print "\n<input type=\"submit\" id=\"gls_btn\" name=\"gls_go\" value=\"GLS Label\" style='$gls_stil'></form>";
		
		print "<script>
		document.getElementById('gls_btn').addEventListener('click', function(e) {
			var btn = this;
			btn.style.setProperty('color', 'gray', 'important');
			setTimeout(function() {
				btn.style.setProperty('background-color', '#38ca5e', 'important');
				btn.style.setProperty('color', 'white', 'important');
			}, 2000);
		});
		</script>";
		/* GLS knap slut */
		print "<div style='margin-top: 10px;'></div>";
		print "<form name=\"fedexlabel_form\" action=\"https://www.fedex.com/shipping/shipEntryAction.do\" target=\"_blank\" method=\"POST\">";
		$txtWeight = ceil($tGrossWeight);
		if ($txtWeight < 1) $txtWeight = 1;
		print
			"\n<input type=\"hidden\" name=\"txtAction\" value=\"70120\">" .            //this is a must!
			"\n<input type=\"hidden\" name=\"txtConsigneeNo\" value=\"" . $kontonr . "\">" .        //this is a must!
			"\n<input type=\"hidden\" name=\"txtWeight\" value=\"$txtWeight\">" .
			"\n<input type=\"hidden\" name=\"txtCountryNum\" value=\"208\">" .        //country codes can be fund in source on GLS site.
			"\n<input type=\"hidden\" name=\"billingData.referenceData.yourReference\" value=\"" . $ordrenr . "\">" .  //ordre ref.
			"\n<input type=\"hidden\" name=\"notificationData.recipientNotifications.email\" value=\"" . $email . "\">" .
			"\n<input type=\"hidden\" name=\"notificationData.recipientNotifications..pickupNotificationFlag\" value=\"true\">" .
			"\n<input type=\"hidden\" name=\".companyName\" value=\"" . $firmanavn . "\">" .
			"\n<input type=\"hidden\" name=\"toData.addressLine1\" value=\"" . $addr1 . "\">" .
			"\n<input type=\"hidden\" name=\"toData.addressLine2\" value=\"" . $addr2 . "\">" .
			"\n<input type=\"hidden\" name=\"toData.city\" value=\"" . $bynavn . "\">" .
			"\n<input type=\"hidden\" name=\"toData.zipPostalCode\" value=\"" . $postnr . "\">" .
			"\n<input type=\"hidden\" name=\"toData.contactName\" value=\"" . $kontakt . "\">" .
			"\n<input type=\"hidden\" name=\"toData.countryCode\" value=\"$landekode\">" .
			"\n<input type=\"hidden\" name=\"toData.taxID\" value=\"" . $cvrnr . "\">" .   //kunde org.nr
			"\n<input type=\"hidden\" name=\"toData.phoneNumber\" value=\"" . $tlf . "\">" .  //tlf.nummer
			"\n<input type=\"hidden\" name=\"psdData.numberOfPackages\" value=\"1\">" .  //antal pakker
			"\n<input type=\"hidden\" name=\"psdData.mpsRowDataList[0].weight\" value=\"1\">" .  //pakkens vægt i kg
			"\n<input type=\"hidden\" name=\"psdData.serviceType\" value=\"International Economy\">" .  //fedex fragttype
			"\n<input type=\"hidden\" name=\"psdData.packageType\" value=\"Your Packaging\">" .  //emballage type
			"\n<input type=\"hidden\" name=\"psdData.serviceType\" value=\"International Economy\">" .  //
			"\n<input type=\"hidden\" name=\"billingData.selectedBillDutiesAndTaxIndex\" value=\"R\">" .  //modtager betaler afgifter
			"\n<input type=\"hidden\" name=\"billingData.referenceData.invoiceNumber\" value=\"$fakturanr\">";  //fedex fragttype
		"\n<input type=\"hidden\" name=\"commodityData.totalCustomsValue\" value=\"$sum\">" .  //fedex fragttype
			"\n<input type=\"hidden\" name=\"commodityData.documentShipping\" value=\"false\">";  //
		# 20190502
		print "\n<input type=\"hidden\" name=\"toData.addressData.countryCode\" value=\"$landekode\">";
		if (!empty($lev_navn)) print "\n<input type=\"hidden\" name=\"toData.addressData.companyName\" value=\"" . $lev_navn . "\">";
		else print "\n<input type=\"hidden\" name=\"toData.addressData.companyName\" value=\"" . $firmanavn . "\">";
		if (!empty($lev_postnr)) {
			print "\n<input type=\"hidden\" name=\"toData.addressData.zipPostalCode\" value=\"" . $lev_postnr . "\">";
			print "\n<input type=\"hidden\" name=\"toData.addressData.city\" value=\"" . $lev_bynavn . "\">";
			print "\n<input type=\"hidden\" name=\"toData.addressData.addressLine1\" value=\"" . $lev_addr1 . "\">";
			print "\n<input type=\"hidden\" name=\"toData.addressData.addressLine2\" value=\"" . $lev_addr2 . "\">";
		} else {
			print "\n<input type=\"hidden\" name=\"toData.addressData.zipPostalCode\" value=\"" . $postnr . "\">";
			print "\n<input type=\"hidden\" name=\"toData.addressData.city\" value=\"" . $bynavn . "\">";
			print "\n<input type=\"hidden\" name=\"toData.addressData.addressLine1\" value=\"" . $addr1 . "\">";
			print "\n<input type=\"hidden\" name=\"toData.addressData.addressLine2\" value=\"" . $addr2 . "\">";
		}
		if (!empty($lev_kontakt)) print "\n<input type=\"hidden\" name=\"toData.addressData.contactName\" value=\"" . $lev_kontakt . "\">";
		else print "\n<input type=\"hidden\" name=\"toData.addressData.contactName\" value=\"" . $kontakt . "\">";
		print "\n<input type=\"submit\" value=\"Send til Fedex\" style='$fedex_stil' onclick=\"this.style.color = 'gray'\"></form>";
		print "</div>";
		print "</td></tr>";
	}
	if (($dfm_user) && ($status >= 3)) {
		$dfm_q = db_select("select consignmentid from ordrer where id='$id'", __FILE__ . " linje " . __LINE__);
		if ($dfm_row = db_fetch_array($dfm_q)) $confignmentnr = $dfm_row['consignmentid'];
		if (strlen($confignmentnr) > 1) {  // Confignment number exists
			print "<tr><td align=\"center\">\n";
			print "<p style='font-weight:bold; font-size: 16px; text-align: center;'>" . findtekst('1057|Danske Fragtmænd', $sprog_id) . "</p><!--Danske Fragtmænd--><br />\n";
			print "\n\n<p style='text-align: center;'>";
			print findtekst('1037|Fragtbrev', $sprog_id) . ": " . $confignmentnr;
			print "</p>\n\n";
		} else {
			print "<tr><td align=\"center\">\n";
			print "<p style='font-weight:bold; font-size: 16px; text-align: center;'>" . findtekst('1057|Danske Fragtmænd', $sprog_id) . "</p><!--Danske Fragtmænd--><br />\n";

			$qtxt = "select var_name,var_value from settings where var_grp in ('GLS', 'DFM')";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				if ($r['var_name'] == 'dfm_gooddes') $form_gooddes = $r['var_value'];
			}
			
			// Fetch available pickup addresses
			$dfm_pickup_options = array();
			$qtxt = "select group_id, var_name, var_value from settings where var_grp='DFM_Pickup' order by group_id, var_name";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$gid = $r['group_id'] ?: 0;
				if (!isset($dfm_pickup_options[$gid])) {
					$dfm_pickup_options[$gid] = array('name1' => '', 'town' => '', 'zipcode' => '', 'buttonname' => '');
				}
				$field = str_replace('dfm_pickup_', '', $r['var_name']);
				if (isset($dfm_pickup_options[$gid][$field])) {
					$dfm_pickup_options[$gid][$field] = $r['var_value'];
				}
			}

			if (! empty($dfm_go)) {
				print "\n\n<p>";
				print $dfm_go;
				if (stristr($dfm_go, "catest")) $form_gooddes = "catest";
				print "</p>\n\n";
			}
			print "<form name=\"DFM\"  method=\"POST\">\n";
			print "<center><table width=50% align=center border=0 cellspacing=2 cellpadding=0><tbody>";
			print "<tr><td>" . findtekst('1042|Levering til privatadresse', $sprog_id) . ": </td>\n";
			print "<td><input type=\"checkbox\" name=\"form_prodcode\" checked value=\"DayP\"></td>\n</tr>\n";
			print "<tr>\n<td>";
			print "" . findtekst('1041|Beskrivelse af gods som standard', $sprog_id) . ": </td>\n";
			print "<td><input type = 'text' name=\"form_gooddes\" value=\"$form_gooddes\">";
			print "</td>\n</tr>\n";
			
			print "</table></center>\n";
			print "<input type=\"hidden\" name=\"tGrossWeight\" value=\"$tGrossWeight\">\n";
			print "<input type=\"hidden\" name=\"dfm_pickup_group_id\" id=\"dfm_pickup_group_id\" value=\"0\">\n";
			
			// Pickup address buttons (instead of dropdown, for dyslexic-friendly UI)
			print "<center><br>\n";
			print "<div style=\"display:flex; flex-wrap:wrap; gap:10px; justify-content:center; padding:10px 0;\">\n";
			if (count($dfm_pickup_options) > 0) {
				// Alternative pickup addresses exist - only show buttons for those (not the default)
				foreach ($dfm_pickup_options as $gid => $addr) {
					$town = htmlspecialchars(trim($addr['town']));
					$name1 = htmlspecialchars(trim($addr['name1']));
					$buttonname = htmlspecialchars(trim($addr['buttonname']));
					// Priority: buttonname first, then name1, then town, then fallback to #gid
					if ($buttonname) {
						$locationLabel = $buttonname;
					} elseif ($name1) {
						$locationLabel = $name1;
					} elseif ($town) {
						$locationLabel = $town;
					} else {
						$locationLabel = "#$gid";
					}
					$btnValue = "Opret fragtbrev til Danske Fragtmænd $locationLabel";
					print "<button type=\"submit\" name=\"dfm_go\" value=\"$btnValue\" ";
					print "style=\"padding:6px 14px; cursor:pointer;\" ";
					print "onclick=\"document.getElementById('dfm_pickup_group_id').value='$gid';\">Opret fragtbrev til Danske Fragtmænd <b>$locationLabel</b></button>\n";
				}
			} else {
				// No extra pickup addresses, just show single button for default
				print "<button type=\"submit\" name=\"dfm_go\" value=\"Opret fragtbrev til Danske Fragtmænd\" ";
				print "style=\"padding:6px 14px; cursor:pointer;\">Opret fragtbrev til Danske Fragtmænd</button>\n";
			}
			print "</div>\n";
			print "</center></form>";;
		}
	}
	if (($gls_user) || (($dfm_user) && ($status >= 3))) print "</tr></td>\n";

	print "<!--Function ordreside slut-->";
}

/**
 * Tell whether an order came from a webshop, i.e. it has a shop order id (ordrer.shop_id set and not 0).
 * Such orders are created by insert_shop_order() in api/rest_api.php or through api/v2/ordrer.php.
 *
 * @param int|string|null $orderId The order id (ordrer.id).
 * @return bool True when the order has a non-zero shop_id.
 */
function orderIsWebshopOrder($orderId) {
	$orderId = (int)$orderId;
	if (!$orderId) return false;
	$qtxt = "select shop_id from ordrer where id = '$orderId'";
	$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	return $r && (int)$r['shop_id'] !== 0;
}

/**
 * Keep the stored unit-price precision in form values, with at least two decimals.
 * Totals and VAT continue to use their existing monetary rounding.
 *
 * @return string Danish unit price with two or three decimal places.
 */
function formatOrderUnitPrice($price)
{
	if (!is_numeric($price)) {
		return (string)$price;
	}
	$formatted = dkdecimal($price, 3);
	return substr($formatted, -1) === '0' ? substr($formatted, 0, -1) : $formatted;
}

/**
 * The new line's prefill for an item picked in the item lookup (SST-1176). A variant is picked by its barcode, which is
 * only in variant_varer: the line gets the item's description with the variant's text and the variant's own price, as
 * opret_ordrelinje() saves it on Gem (not on an item with a quantity discount, SST-959). Otherwise the item is looked up
 * by number, alias or barcode in varer, as before. Nothing found gives an empty description, group 0 and no price.
 *
 * @param int    $itemId         varer.id of the picked item (0 when none)
 * @param string $variantBarcode the picked variant's barcode, raw ('' when no variant was picked)
 * @param string $varenr         the item number on the new line, raw
 * @param string $art            the order's art ('DK' for a credit note gets no variant text, as in opret_ordrelinje())
 * @return array{beskrivelse: string, gruppe: int, pris: float|string}
 */
function orderLookupPrefill(int $itemId, string $variantBarcode, string $varenr, string $art): array
{
	$variant = NULL;
	if ($itemId && $variantBarcode !== '') {
		$qVsc = db_escape_string(strtoupper($variantBarcode));
		$qtxt = "select variant_type, variant_salgspris from variant_varer where vare_id = '$itemId' and upper(variant_stregkode) = '$qVsc'";
		$variant = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	}
	if ($variant) {
		$r = db_fetch_array(db_select("select * from varer where id = '$itemId'", __FILE__ . " linje " . __LINE__));
	} else {
		$qVarenr = db_escape_string($varenr); // SST-1063 the picked item's number is raw
		$r = db_fetch_array(db_select("select * from varer where varenr='$qVarenr' or varenr_alias='$qVarenr' or stregkode='$qVarenr'", __FILE__ . " linje " . __LINE__));
	}
	$prefill = array(
		'beskrivelse' => (string)ifset($r, 'beskrivelse', ''),
		'gruppe'      => (int)ifset($r, 'gruppe', 0),
		'pris'        => ifset($r, 'salgspris', ''),
	);
	if ($variant && $r) {
		$variantText = array();
		foreach (explode(chr(9), (string)$variant['variant_type']) as $typeId) {
			$qtxt = "select beskrivelse from variant_typer where id = '" . (int)$typeId . "'";
			if ((int)$typeId && $rt = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$variantText[] = $rt['beskrivelse'];
			}
		}
		if ($art != 'DK' && $variantText) {
			$prefill['beskrivelse'] .= ' ' . implode(' ', $variantText);
		}
		$mAntal = trim(explode(';', (string)$r['m_antal'])[0]);
		if (!is_numeric($mAntal)) {
			$mAntal = 0;
		}
		if ((float)$variant['variant_salgspris'] > 0 && !$mAntal) {
			$prefill['pris'] = (float)$variant['variant_salgspris'];
		}
	}
	return $prefill;
}

/**
 * Fills values into a text that may only use the placeholders %s (the next value), %1$s to %99$s (that value)
 * and %% (a percent sign), the forms the order page's translated texts need. Any other % sequence (a width,
 * padding, another conversion, a % at the end) makes the text unusable, so a translation can never build a huge
 * string or stop the page. One pass over the text; sprintf() is not used.
 *
 * @param string $tekst    The text with placeholders.
 * @param array  $vaerdier The values, in order.
 * @return string|null The filled-in text, or null when the text uses another format or a value that is not there.
 */
function orderTekstUdfyld($tekst, array $vaerdier)
{
	$ud     = '';
	$fra    = 0;
	$naeste = 0;
	while (($pct = strpos($tekst, '%', $fra)) !== false) {
		$ud   .= substr($tekst, $fra, $pct - $fra);
		$efter = substr($tekst, $pct + 1, 4);
		if ($efter !== '' && $efter[0] === '%') {
			$ud .= '%';
			$fra = $pct + 2;
		} elseif ($efter !== '' && $efter[0] === 's') {
			if (!array_key_exists($naeste, $vaerdier)) return null;
			$ud .= (string)$vaerdier[$naeste++];
			$fra = $pct + 2;
		} elseif (preg_match('/^([1-9][0-9]?)\$s/', $efter, $m)) {
			$nr = (int)$m[1] - 1;
			if (!array_key_exists($nr, $vaerdier)) return null;
			$ud .= (string)$vaerdier[$nr];
			$fra = $pct + 1 + strlen($m[0]);
		} else {
			return null;
		}
	}
	return $ud . substr($tekst, $fra);
}

/**
 * Puts values into a translated text. The translation may use %s, %1$s and %% (orderTekstUdfyld()); a custom
 * translation with any other format (a width, padding, another conversion, too few values) falls back to the
 * built-in Danish text, so a translation can never stop the order page.
 *
 * @param string $tekst     The translated text from findtekst().
 * @param string $standard  The built-in Danish text with the same placeholders (UTF-8, converted to the page charset here).
 * @param mixed  ...$vaerdier The values to put in.
 * @return string The formatted text (not escaped).
 */
function orderTekstFormat($tekst, $standard, ...$vaerdier)
{
	$udfyldt = orderTekstUdfyld((string)$tekst, $vaerdier);
	if ($udfyldt !== null) return $udfyldt;
	global $db_encode;
	// findtekst() returns ISO-8859-1 on a non-UTF8 database, so the Danish fallback must be converted the same way.
	if ($db_encode != "UTF8") {
		$standard = mb_convert_encoding($standard, 'ISO-8859-1', 'UTF-8');
	}
	return (string)orderTekstUdfyld($standard, $vaerdier);
}

/**
 * The label of a stored payment term (ordrer.betalingsbet) in the user's language.
 * The stored value stays the Danish key; the texts are the ones the debitor card and the POS payment select (Konto) use.
 * A value without a text of its own is shown as stored.
 *
 * @param string|null $betalingsbet Stored payment term, e.g. 'Netto' or 'Lb. md.'.
 * @param int|string  $sprog_id     The user's language id.
 * @return string HTML-ready label.
 */
function orderPaymentTermLabel($betalingsbet, $sprog_id)
{
	global $charset;
	$texts = array(
		'Forud'      => '369|Forud',
		'Kontant'    => '370|Kontant',
		'Efterkrav'  => '371|Efterkrav',
		'Netto'      => '372|Netto',
		'Lb. md.'    => '373|Lb. md.',
		'Kreditkort' => '283|Kreditkort',
		'Konto'      => '440|Konto',
	);
	$betalingsbet = (string) $betalingsbet;
	if (isset($texts[$betalingsbet])) {
		return findtekst($texts[$betalingsbet], $sprog_id);
	}
	return htmlspecialchars($betalingsbet, ENT_QUOTES, $charset);
}

/**
 * The label of a stored "Udskriv til" value (ordrer.udskriv_til) in the user's language.
 * The option keeps the stored value in its value attribute, so only the shown text changes.
 * A value without a text of its own (PDF, oioubl, PBS) is shown as stored.
 *
 * @param string|null $udskriv_til Stored value, e.g. 'PDF', 'email' or 'Digitalt'.
 * @param int|string  $sprog_id    The user's language id.
 * @return string HTML-ready label.
 */
function orderPrintToLabel($udskriv_til, $sprog_id)
{
	global $charset;
	$texts = array(
		'PDF-tekst' => '1449|PDF-tekst',
		'email'     => '652|E-mail',
		'ingen'     => '2541|Ingen',
		'Digitalt'  => '2532|Digitalt',
		'historik'  => '907|Historik',
	);
	$udskriv_til = (string) $udskriv_til;
	if (isset($texts[$udskriv_til])) {
		return findtekst($texts[$udskriv_til], $sprog_id);
	}
	return htmlspecialchars($udskriv_til, ENT_QUOTES, $charset);
}

function ordrelinjer($x, $sum, $dbsum, $blandet_moms, $moms, $antal_ialt, $leveres_ialt, $tidl_lev_ialt, $levdiff, $masterprojekt, $linje_id, $kred_linje_id, $posnr, $varenr, $beskrivelse, $enhed, $lager, $pris, $rabat, $rabatart, $procent, $antal, $leveres, $leveret, $vare_id, $momsfri, $rabatgruppe, $m_rabat, $varemomssats, $serienr, $samlevare, $folgevare, $projekt, $kdo, $kobs_ordre_pris, $ko_ant, $kostpris, $dkb, $dg, $dk_db, $dk_dg, $readonly, $omvbet, $saet, $saetnr, $grossWeight, $netWeight, $itemLength, $itemWidth, $itemHeight, $volume, $linje)
{
	print "<!--function ordrelinjer start-->";
	global $art;
	global $charset;
	global $brugsamletpris;
	global $difkto;
	global $genfakt;
	global $fokus, $flgv;
	global $hurtigfakt;
	global $incl_moms, $id;
	global $lagerantal, $lagernavn, $lagernr;
	global $momssats;
	global $ny_pos;
	global $omkunde;
	global $procentfakt;
	global $reserveret, $rvnr;
	global $status;
	global $valuta, $valutakurs, $vis_projekt, $vis_saet;
	global $tdlv, $txt370;
	global $sprog_id;

	$pris_num = is_numeric($pris) ? (float)$pris : 0;
	$kostpris_num = is_numeric($kostpris) ? (float)$kostpris : 0;
	$db_new = $pris_num - $kostpris_num;
	$db_original = afrund($db_new, 2);
	$dg_original = ($pris_num != 0) ? afrund($db_new / $pris_num * 100, 2) : 0;

	if (!isset($reserveret[$x])) $reserveret[$x] = 0;
	$beskrivelse = str_replace("&lt;br&gt;", "\r\n", $beskrivelse);
	$beskrivelse = str_replace("&lt;BR&gt;", "\r\n", $beskrivelse);
	$dkantal = $dkpris = $dkprocent = $dkrabat = $tidl_lev = 0;
	# if (!$x) $x--; #20160915
	if ($folgevare) $flgv = $folgevare;
	if (!$samlevare || !$brugsamletpris || !$saet) $ny_pos++; #20150317 #20261111 SST-1002
	#lse cho "$beskrivelse $pris<br>";
	#  if (!$ny_pos) $ny_pos=1;
	if ($readonly) $readonly = "readonly=\"readonly\"";
	if ($varenr || ($saet && $samlevare)) {
		if ($rabatart == 'amount') $ialt = ($pris - $rabat) * $antal;
		else $ialt = ($pris - ($pris / 100 * $rabat)) * $antal;
		if ($procentfakt) {
			$ialt *= $procent / 100;
		} else $procent = 100;
		$ialt = afrund($ialt, 3); # 20150130 rettet til 3 decimaler


		# Hovedvaren (samlevare='on') is display-only for sæt collections - sub-items already add to $sum
		# Wait, the comment says sub-items already add to $sum, but for "samlevare=on", the user's issue implies the total is wrong because these items are NOT adding to the sum, and the sub-items are missing or not calculating. The debug log shows saet=0, so it's NOT a saet, but just an item with samlevare=on. In that case, we MUST add to $sum!
		if (!$saet || $samlevare != 'on' || $saet == 0) $sum += $ialt;
		$dkpris = formatOrderUnitPrice($pris);
		$dkrabat = dkdecimal($rabat, 5);
		while (substr($dkrabat, -1) == '0') $dkrabat = trim($dkrabat, '0');
		if ((substr($dkrabat, 0, 1) == ','))  $dkrabat = '0' . $dkrabat;
		if ((substr($dkrabat, -1) == ','))  $dkrabat = trim($dkrabat, ',');
		$dkprocent = dkdecimal($procent, 2);


		if ($momsfri != 'on') {
			$moms += afrund($ialt * $varemomssats / 100, 3); # 20150130 rettet til 3 decimaler
			if ($varemomssats != $momssats) $blandet_moms = 1; #tilfojet 20100923 grundet afrundingsfejl på ordre med rabat
			if ($incl_moms) $dkpris = formatOrderUnitPrice($pris + $pris * $varemomssats / 100);
		} else $blandet_moms = 1; #tilfojet 20100923 grundet afrundingsfejl på ordre med rabat
		if ($antal) {
			if ($art == 'DK') $dkantal = dkdecimal($antal * -1, 2);
			else $dkantal = dkdecimal($antal, 2);
			if (substr($dkantal, -1) == '0') $dkantal = substr($dkantal, 0, -1);
			if (substr($dkantal, -1) == '0') $dkantal = substr($dkantal, 0, -2);
		}
	} else {
		$antal = 0;
		$dkantal = '';
		$dkpris = '';
		$dkrabat = '';
		$ialt = '';
	}
	// Disable fields for OT orders, saetnr items, or rabat items
	if ($art == 'OT' || $saetnr || ($rvnr && $rabat)) {
		$disabled = 'disabled';
	} else {
		$disabled = NULL;
	}
	#  if ($x) {
	// Hidden inputs will be printed inside the TR element to enable drag-and-drop
	// Store values for later use inside the TR
	$hidden_inputs = "";
	$hidden_inputs .= "<input type=\"hidden\" name=\"linje_id[$x]\" value=\"$linje_id\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"kred_linje_id[$x]\" value=\"$kred_linje_id\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"vare_id[$x]\" value=\"$vare_id\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"antal[$x]\" value=\"$antal\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"serienr[$x]\" value=\"$serienr\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"momsfri[$x]\" value=\"$momsfri\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"varemomssats[$x]\" value=\"$varemomssats\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"proc$x\" value=\"$procent\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"saet[$x]\" value=\"$saet\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"samlevare[$x]\" value=\"$samlevare\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"kostpris[$x]\" value=\"$kostpris\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"lager[$x]\" value=\"$lager\">\n";
	#  if ($art=='OT' || $saetnr || ($rvnr && $rabat)) { // Når input fields er 'disabled' bliver de ikke opdateret, derfor tilføjes hidden fields
	$hidden_inputs .= "<input type=\"hidden\" name=\"beskrivelse$x\" value=\"$beskrivelse\">\n";
	// The hidden price may only give way to an enabled visible price field, or the price is saved as 0
	$priceFieldShown = !$disabled && (($saet && $samlevare) || (!$saet && !$saetnr && !$rvnr));
	if ($fokus != "pris$x" || !$priceFieldShown) $hidden_inputs .= "<input type=\"hidden\" name=\"pris$x\" value=\"$dkpris\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"raba$x\" value=\"$dkrabat\">\n";
	$hidden_inputs .= "<input type=\"hidden\" name=\"vare$x\" value=\"$varenr\">\n"; #Tilføjet 20161011 Hvis fjernes fungerer "samlet pris ikke"
	$hidden_inputs .= "<input type=\"hidden\" name=\"posn$x\" value=\"$ny_pos\">\n";
	if ($saet) {
		$hidden_inputs .= "<input type=\"hidden\" name=\"dkan$x\" value=\"$dkantal\">\n";
	}
	if ($fokus == 'dkan' . $x) { #20151019
		$hidden_inputs .= "<input type=\"hidden\" name=\"dkantal[$x]\" value=\"$dkantal\">\n";
		$hidden_inputs .= "<input type=\"hidden\" name=\"fokus\" value=\"pris$x\">\n";
	}
	#  }
	$prplho = NULL;

	if ($fokus == 'pris' . $x) { #20151019
		if ($pris == 0) $prplho = "placeholder=\"0,00\"";
		else $fokus = 'vare0';
	}
	#  }
	#  }
	
	// Start the row and print hidden inputs for ALL row types
	($x) ? $y = NULL : $y = '_';
    // Main collection items should be visible now
    $rowStyle = "";
	print "<tr class='ordrelinje' $rowStyle data-line-id='$x'>\n";
	print "<td style='display:none;'>$hidden_inputs</td>\n";
	
	print "<td class='drag-handle' style='cursor:grab; text-align:center; vertical-align:middle; width:30px; background:#f5f5f5;'>⋮⋮</td>";

	$txtColor = 'black';
	$qtyTitle = '';
		$stockQty = $min_lager = 0;
		if ($lager && $vare_id) {
			$g = 0;
			$stockGrp = array();
			$qtxt = "select kodenr as grp from grupper where art = 'VG' and box8 = 'on'";
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$stockGrp[$g] = $r['grp'];
				$g++;
			}
			$qtxt = "select min_lager,gruppe,beholdning from varer where varer.id = '$vare_id'"; #20210503
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$min_lager = $r['min_lager'];
				$gruppe = $r['gruppe'];
				// Get stock quantity - sum across ALL warehouses for the title display
				if ($lagerantal > 1 && $lager) {
					$qtxt = "select sum(beholdning) as qty from lagerstatus where vare_id = '$vare_id'";
					($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $stockQty = $r2['qty'] : $stockQty = 0;
				} else {
					$qtxt = "select sum(beholdning) as qty from lagerstatus where vare_id = '$vare_id'";
					($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $stockQty = $r2['qty'] : $stockQty = 0;
					if (!$stockQty) $stockQty = $r['beholdning'];
				}
				// Check if ordered quantity exceeds available stock
				if (in_array($gruppe, $stockGrp) && ($antal - $leveret) > $stockQty) { ## NTR - 20260518 - Changed it so stock required doesn't count already delivered.
					$txtColor = 'red';
					$qtyTitle = "Obs!! Antal (" . dkdecimal($antal - $leveret, 0) . ") overstiger beholdning (" . dkdecimal($stockQty, 0) . ")"; ## NTR - 20260518 - Changed it so stock required doesn't count already delivered.
				} elseif (in_array($gruppe, $stockGrp) && $min_lager > 0 && $stockQty < $min_lager) {
					$txtColor = 'red';
					$qtyTitle = "Obs!! Beholdning (" . dkdecimal($stockQty, 0) . ") mindre end " . dkdecimal($min_lager, 0);
				} elseif ($stockQty) {
					$qtyTitle = "Beholdning: " . dkdecimal($stockQty, 0);
				}
			}
		}
		($x) ? $y = NULL : $y = '_';
		// TR and hidden inputs already printed above
		
		print "<td valign='top'><input class='inputbox' type='text' style='text-align:right;width:50px;' name='posn$x' value='$ny_pos' $disabled></td>\n";
		$title = htmlspecialchars(findtekst('8457|Nt/Bt', $sprog_id), ENT_QUOTES, $charset) . " " . number_format($grossWeight, 1, ',', '.') . "/" . number_format($netWeight, 1, ',', '.') . " kg. ";
		$title .= "L: " . number_format($itemLength, 0, ',', '.') . " B: " . number_format($itemWidth, 0, ',', '.') . " ";
		$title .= "H: " . number_format($itemHeight, 0, ',', '.') . " =  " . number_format($volume, 0, ',', '.') . " cm&sup3;";
		print "<td valign='top' title='$title'>";
		print "<input class='inputbox' type='text' style='background: none repeat scroll 0 0 #e4e4ee' readonly=\"readonly\" ";
		print "size=\"12\" name=\"vare$y$x\" onfocus=\"document.forms[0].fokus.value=this.name;\" value=\"$varenr\" ";
		print "onchange=\"javascript:docChange = true;\" $disabled></td>\n";

		if ($fokus == 'dkan' . $x) {
			print "<td valign = 'top' title = '$qtyTitle'><input class = 'inputbox' type = 'text' ";
			print "style=\"color:$txtColor;text-align:right;width:50px\" $readonly name=\"dkan$x\" placeholder=\"$dkantal\" value=\"\" $disabled onfocus='this.select()'></td>\n";
		} else {
			print "<td valign = 'top' title = '$qtyTitle'><input class = 'inputbox' type = 'text' style=\"color:$txtColor;text-align:right;width:50px;\" $readonly name=\"dkan$x\" value=\"$dkantal\" $disabled onfocus='this.select()'></td>\n";
		}
		print "<td valign = 'top'><input class = 'inputbox' type = 'text' style=\"background: none repeat scroll 0 0 #e4e4ee\" readonly=\"readonly\" size=\"4px\" value=\"$enhed\" onchange=\"javascript:docChange = true;\" $disabled></td>\n";
		$lagerId = $lager;
		if ($lagerantal > 1) {
			for ($l = 0; $l < count($lagernr); $l++) {
				if ($lagernr[$l] == $lager) {
					$lager = $lagernavn[$l];
				}
			}
			// Disable lager for underliggende varer in samlesæt (they should get lager from hovedvaren)
			// Only allow editing on hovedvaren (samlevare='on') or items not in a samlesæt
			$is_underliggende_vare = ($saet && $samlevare != 'on');
			$lagerDisabled = ($art == 'OT' || ($rvnr && $rabat) || $is_underliggende_vare) ? 'disabled' : NULL;
			print "<td valign = 'top'><input class = 'inputbox' type = 'text' style=\"text-align:right;width:35px\" name=\"lagr$x\" value=\"$lager\" onchange=\"javascript:docChange = true;\" $lagerDisabled></td>\n";
		}
		$title = var2str($beskrivelse, $id, $posnr, $varenr, $dkantal, $enhed, $dkpris, $dkprocent, $serienr, $varemomssats, $dkrabat);
		//print "<td valign = 'top' title=\"$title\"><input class = 'inputbox' type = 'text' $readonly size=\"58\" name=\"beskrivelse$x\" value=\"$beskrivelse\" onchange=\"javascript:docChange = true;\"></td>\n";

		if (($rvnr && $varenr == $rvnr) || ($saetnr && $samlevare)) $dis = $disabled;
		elseif ($saetnr || ($rvnr && $rabat)) $dis = NULL;
		else $dis = $disabled;
		print "<td valign = 'top' title=\"$title\"><textarea class=\"autosize inputbox ordreText comment\" $readonly rows=\"1\" cols=\"58\" name=\"beskrivelse$x\" onchange=\"javascript:docChange = true;\" $dis>$beskrivelse</textarea></td>\n";
	// The DB/DG labels of the price and sum tooltips below
	$dbLabel = htmlspecialchars(findtekst('8456|DB', $sprog_id), ENT_QUOTES, $charset);
	$dgLabel = htmlspecialchars(findtekst('4989|DG', $sprog_id), ENT_QUOTES, $charset);
	if ($saet) {
		// Hidden inputs pris, raba, posn are already in $hidden_inputs
		if ($samlevare) {
			// Print Price and Discount for main item ONLY
			print "<td valign = 'top' title=\"" . findtekst('1499|Kost', $sprog_id) . ": " . dkdecimal($kostpris, 2) . " - $dbLabel: $dk_db - $dgLabel: $dk_dg%\"><input class = 'inputbox' type = 'text' $readonly style=\"text-align:right;\" size=\"10\" $prplho name=\"pris$x\" value=\"$dkpris\" onchange=\"javascript:docChange = true;\" onfocus=\"if(this.value == '0,00') {this.value=''}\" onblur=\"if(this.value == ''){this.value ='0,00'}\" $disabled></td>\n";
			$title = $dkantal . "*" . dkdecimal(($rabat / 100) * $pris, 2) . "% = " . dkdecimal($antal * ($rabat / 100) * $pris, 2);
			print "<td valign = 'top' title=\"$title\"><input class = 'inputbox' type = 'text' $readonly style=\"text-align:right\" size=\"4\" name=\"raba$x\" value=\"$dkrabat\" onchange=\"javascript:docChange = true;\" onfocus=\"if(this.value == '0,00') {this.value=''}\" onblur=\"if(this.value == ''){this.value ='0,00'}\" $disabled></td>\n";
		} else {
			// Just print empty cells to maintain table alignment for sub-items
			print "<td></td><td></td>";
		}
	} elseif ($saetnr) {
		// Hidden inputs are in $hidden_inputs
		print "<td></td><td></td>";
	} elseif (!$rvnr) {
		print "<td valign = 'top' title=\"" . findtekst('1499|Kost', $sprog_id) . ": " . dkdecimal($kostpris, 2) . " - $dbLabel: $db_original - $dgLabel: $dg_original%\"><input class = 'inputbox' type = 'text' $readonly style=\"text-align:right;\" size=\"10\" $prplho name=\"pris$x\" value=\"$dkpris\" onchange=\"javascript:docChange = true;\" onfocus=\"if(this.value == '0,00') {this.value=''}\" onblur=\"if(this.value == ''){this.value ='0,00'}\" $disabled></td>\n"; #2013.11.29 Fjerner 0,00 ved fokus, og tilføjer 0,00 hvis feltet er tomt
		$title = $dkantal . "*" . dkdecimal(($rabat / 100) * $pris, 2) . "% = " . dkdecimal($antal * ($rabat / 100) * $pris, 2);
		print "<td valign = 'top' title=\"$title\"><input class = 'inputbox' type = 'text' $readonly style=\"text-align:right\" size=\"4\" name=\"raba$x\" value=\"$dkrabat\" onchange=\"javascript:docChange = true;\" onfocus=\"if(this.value == '0,00') {this.value=''}\" onblur=\"if(this.value == ''){this.value ='0,00'}\" $disabled></td>\n";
	} else print "<td></td><td></td>";

	if ($procentfakt) {
		print "<td valign = 'top' title=\"$title\"><input class = 'inputbox' type = 'text' $readonly style=\"text-align:right\" size=\"4\" name=\"proc$x\" value=\"$dkprocent\" onchange=\"javascript:docChange = true;\" $disabled></td>\n";
		$dkb = $dkb - ((100 - $procent) / 100 * $pris);
	}
	$dkb = (float)$dkb * (float)$antal;
	if ($ialt && $ialt != 0) $dg = $dkb * 100 / $ialt;
	else $dg = $ialt = 0;
	$dbsum = $dbsum + $dkb;
	$dk_db = dkdecimal($dkb, 2);
	$dk_dg = dkdecimal($dg, 2);
	if ($art == 'DK') $ialt = (float)$ialt * -1;
	if ($varenr || ($saet && $samlevare)) {
		if ($rvnr) {
			$disabled = 'disabled';
			if ($incl_moms && !$momsfri) $tmp = dkdecimal($antal * ($pris + $pris * $varemomssats / 100), 2);
			else $tmp = dkdecimal($pris, 2);
		} else {
			if ($incl_moms && !$momsfri) $tmp = dkdecimal($ialt + $ialt * $varemomssats / 100, 2);
			else $tmp = dkdecimal($ialt, 2);
		}
	} else $tmp = NULL;
	if ($saet) {
		if ($samlevare) {
			print "<td valign = 'top' align=\"right\" title=\"$dbLabel: $dk_db - $dgLabel: $dk_dg%\"><input class = 'inputbox' type = 'text' readonly=\"readonly\" style=\"background: none repeat scroll 0 0 #e4e4ee; text-align:right\" size=\"10\" value=\"$tmp\" $disabled></td>\n";
		} else {
			print "<td></td>";
		}
	} elseif ($saetnr || $varenr == $rvnr) {
		if ($saetnr) {
			$qtxt = "select lev_varenr from ordrelinjer where samlevare='on' and saet='$saetnr' and ordre_id='$id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		} else {
			$qtxt = "select lev_varenr from ordrelinjer where varenr='$rvnr' and ordre_id='$id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		}
		list($lev_vnr) = explode("|", $r['lev_varenr']);
		print "<td valign = 'top' align=\"right\" title=\"$dbLabel: $dk_db - $dgLabel: $dk_dg%\"><input class = 'inputbox' type = 'text' readonly=\"readonly\" style=\"background: none repeat scroll 0 0 #e4e4ee; text-align:right\" size=\"10\" value=\"" . dkdecimal($lev_vnr, 2) . "\" disabled></td>\n";
	} else {
		print "<td valign = 'top' align=\"right\" title=\"$dbLabel: $dk_db - $dgLabel: $dk_dg%\"><input class = 'inputbox' type = 'text' readonly=\"readonly\" style=\"background: none repeat scroll 0 0 #e4e4ee; text-align:right\" size=\"10\" value=\"$tmp\" $disabled></td>\n";
	}
	if ($vis_projekt && !$masterprojekt) {
		print "<td><select class = 'inputbox' name=\"projekt[$x]\">\n";
		$list = array();
		$beskriv = array();
		$z = 0;
		$q = db_select("select * from grupper where art = 'PRJ' and kodenr != '0' order by kodenr", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$z++;
			$list[$z] = $r['kodenr'];
			$beskriv[$z] = $r['beskrivelse'];
		}
		for ($a = 0; $a <= $z; $a++) {
			if ($projekt != $list[$a]) print "<option  value=\"$list[$a]\" title=\"$beskriv[$a]\">$list[$a]</option>\n";
			else print "<option value=\"$list[$a]\" title=\"$beskriv[$a]\" selected=\"selected\">$list[$a]</option>\n";
		}
		print "</select></td>";
	}
	if ($genfakt) print "<td title=\"" . findtekst('1494|Afmærk dette felt hvis ordrelinjen ikke skal med ved genfakturering / kopiering.', $sprog_id) . "\"><input class = 'inputbox' name=\"kdo[$x]\" type=\"checkbox\" $kdo></td>\n";

	#       }
	#      else print "<td></td>";
	if ($status >= 1 && $hurtigfakt != 'on') {
		if ($varenr && !$vare_id) { #20260218
			$qtxt = "select id from varer where varenr = '$varenr'";
			($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $vare_id = $r['id'] : $vare_id = 0;
 		}
		if ($vare_id) {
			$batch = "?";
			#          print "<td title=\"kostpris\">Projekt</span></td>\n";
						$tidl_lev = 0;
			if ($lagerantal > 1) {
				if (!$lagerId) $lagerId = 0;
				$qtxt = "select sum(beholdning) as qty from lagerstatus where vare_id = '$vare_id' and lager = '$lagerId'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$stockQty = $r['qty'];
			}
			$qtxt = "select gruppe,beholdning from varer where id = $vare_id";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$beholdning = isset($r['beholdning']) ? $r['beholdning'] : 0;
			if ($lagerantal > 1) $beholdning = $stockQty;
			$gruppe = isset($r['gruppe']) ? (int)$r['gruppe'] : 0;
			$qtxt = "select box6,box8,box9 from grupper where art='VG' and kodenr='$gruppe'";
			$query = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			$row = $query ? db_fetch_array($query) : false;
			(isset($row['box6']) && $row['box6'] == 'on') ? $omvare = 1 : $omvare = 0; # vare som er omfattet af omvendt betalingspligt 
			(isset($row['box8']) && $row['box8'] == 'on') ? $lagervare = 1 : $lagervare = 0;
			(isset($row['box9']) && $row['box9'] == 'on') ? $batchvare = 1 : $batchvare = 0;
			$q = db_select("select * from batch_salg where linje_id = '$linje_id' and ordre_id=$id and vare_id = $vare_id", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$y++;
				$batch = 'V';
				$tidl_lev = $tidl_lev + $r['antal'];
				if ($batchvare) {
					$z = 0;
					$query = db_select("select * from reservation where vare_id = $vare_id", __FILE__ . " linje " . __LINE__);
					while ($row = db_fetch_array($query)) {
						if (($row['linje_id'] == $linje_id) || ($row['batch_salg_id'] == $linje_id * -1)) {
							$z = $z + $row['antal'];
							$batch = "V";
						} elseif ($row['batch_kob_id'] < 0) $reserveret[$x] += +$row['antal'];
						#            elseif ($row['batch_salg_id']==0) $paavej=$paavej+$row['antal'];
					}
					if ($z + $tidl_lev < $antal) $batch = "?";
				} else $batch = "";
				if (($tidl_lev < $antal) || ($batch == "?")) $status = 1;
				if ($folgevare) $tdlv = $tidl_lev;
				elseif ($flgv) {
					$tidl_lev = $tdlv;
					$flgv = NULL;
				}
			}
			if ($art == 'DK') {
				$dklev = dkdecimal($leveres * -1, 2);
				$dk_tidl_lev = dkdecimal($tidl_lev * -1, 2);
				$lever_modtag = "modtag";
			} else {
				$dklev = dkdecimal($leveres, 2);
				$dk_tidl_lev = dkdecimal($tidl_lev, 2);
				$lever_modtag = "lever";
			}

			if (substr($dklev, -1) == '0') $dklev = substr($dklev, 0, -1);
			if (substr($dklev, -1) == '0') $dklev = substr($dklev, 0, -2);
			if (substr($dk_tidl_lev, -1) == '0') $dk_tidl_lev = substr($dk_tidl_lev, 0, -1);
			if (substr($dk_tidl_lev, -1) == '0') $dk_tidl_lev = substr($dk_tidl_lev, 0, -2);
			print "<input type=\"hidden\" name=tidl_lev[$x] value=\"$dk_tidl_lev\">\n";
			$temp = $beholdning - $reserveret[$x];
			$status = 2;
			$beholdning = $beholdning * 1;
			$beholdning = dkdecimal($beholdning, 2);
			if (substr($beholdning, -1) == '0') $beholdning = substr($beholdning, 0, -1);
			if (substr($beholdning, -1) == '0') $beholdning = substr($beholdning, 0, -2);
			if (!$lagervare) $beholdning = findtekst('8480|ikke lagerført', $sprog_id);
			$levdiff = afrund(abs($antal) - abs($tidl_lev), 2) != 0; #NTR - 20260518
			if ($samlevare && $saet) {

				$tmp = NULL;
			} else {
				if (abs($antal) != abs($tidl_lev)) {
					print "<td title=\"" . htmlspecialchars(findtekst('1500|Lagerbeholdning', $sprog_id) . ": $beholdning. " . ($art == 'DK' ? findtekst('8482|Mangler fortsat at modtage resten.', $sprog_id) : findtekst('8481|Mangler fortsat at levere resten.', $sprog_id)), ENT_QUOTES, $charset) . "\"><input class = 'inputbox' $readonly type = 'text' style=\"background: none repeat scroll 0 0 #ffa; text-align:right\" size=\"4\" name=\"leve$x\" value=\"$dklev\" onchange=\"javascript:docChange = true;\"></td>\n";
				} else {
					print "<td title=\"" . htmlspecialchars(findtekst('1500|Lagerbeholdning', $sprog_id) . ": $beholdning. " . ($art == 'DK' ? findtekst('8484|Intet modtaget endnu.', $sprog_id) : findtekst('8483|Intet leveret endnu.', $sprog_id)), ENT_QUOTES, $charset) . "\"><input class = 'inputbox' $readonly type = 'text' style=\"text-align:right\" size=\"4\" name=\"leve$x\" value=\"$dklev\" onchange=\"javascript:docChange = true;\"></td>\n";
				}
				print "<td title=\"" . htmlspecialchars($art == 'DK' ? orderTekstFormat(findtekst('8486|Tidligere modtaget %s på denne ordre.', $sprog_id), 'Tidligere modtaget %s på denne ordre.', $dk_tidl_lev) : orderTekstFormat(findtekst('8485|Tidligere leveret %s på denne ordre.', $sprog_id), 'Tidligere leveret %s på denne ordre.', $dk_tidl_lev), ENT_QUOTES, $charset) . "\">($dk_tidl_lev)</td>\n";
				// 20261008 MJ SST-833 This opens batch(), not serienummer(), so it no longer uses the
				// serial-number icon and alt text. MEDSHOP read the serial icon on an item with no
				// serial number as the feature misbehaving. 1496 is the text already on its title.
				if ($batchvare && $antal > 0) print "<td align=\"center\" onClick=\"batch($linje_id)\" title=\"" . findtekst('1496|Vælg fra købsordre', $sprog_id) . "\"><img alt=\"" . findtekst('1496|Vælg fra købsordre', $sprog_id) . "\" src=\"../ikoner/opslag.png\"></td>\n";
				elseif ($serienr) print "<td align=\"center\" onClick=\"serienummer($linje_id)\" title=\"" . findtekst('1501|Vælg serienr', $sprog_id) . "\"><img alt=\"" . findtekst('1497|Serienummer', $sprog_id) . "\" src=\"../ikoner/serienr.png\"></td>\n";

				if ($linje_id && $leveret != $tidl_lev) db_modify("update ordrelinjer set leveret=$tidl_lev where id=$linje_id", __FILE__ . " linje " . __LINE__);
			}
		} else {
			print "<td></td>";
			print "<td></td>";
		}
	} elseif ($serienr) {

		print "<td align=\"center\" onClick=\"serienummer($linje_id)\" title=\"" . findtekst('1501|Vælg serienr', $sprog_id) . "\"><img alt=\"" . findtekst('1497|Serienummer', $sprog_id) . "\" src=\"../ikoner/serienr.png\"></td>\n"; #20210715

	} else {
		print "<td></td>";

	}

	#      if ($samlevare=='on') print "<td align=\"center\" onClick=\"stykliste($vare_id)\" title=\"Vis stykliste\"><img alt=\"Stykliste\" src=\"../ikoner/ stykliste.png\"></td>\n";
	if (!$saetnr) {
		$delBtn = "<svg xmlns='http://www.w3.org/2000/svg ' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='#d0021b' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'><line x1='18' y1='6' x2='6' y2='18'></line><line x1='6' y1='6' x2='18' y2='18'></line></svg> ";
		if (abs($antal) == abs($tidl_lev)) {
			# Fully delivered
			$txt2130 = findtekst('8488|Vil du slette denne vare og lægge den tilbage på lager?', $sprog_id);
		} else {
			# Not fully delivered
			$txt2130 = findtekst('2130|Slet ordrelinje', $sprog_id);
		}
		print "<td valign = 'top' align='right' title='" . htmlspecialchars($txt2130, ENT_QUOTES, $charset) . "'>";
		print "<button type='button' style='background: #eeeef0; color: #fff; border-radius: 4px; padding-left: 2px; padding-right: 2px;' ";
		print "onclick=\"if (confirm(" . htmlspecialchars(jsString(array(orderTekstFormat(findtekst('8479|Slet linje %s?', $sprog_id), 'Slet linje %s?', $x))), ENT_QUOTES, $charset) . ")) { document.getElementsByName('posn$x')[1].value='-'; ";
		print "var __swF=document.getElementsByName('ordre')[0]; if(__swF){__swF.dataset.swSkipPreflight='1';} ";
		print "document.getElementsByName('ordre')[0].submit.click(); }\">$delBtn</button></td>\n";
	} else print "<td></td>";
	if (!$rabat && $m_rabat && !$rabatgruppe) {
		print "</tr><tr>\n";
		print "<td><input class = 'inputbox' readonly=\"readonly\" style=\"text-align:right;width:50px;\" value=$x></td>\n";
		print "<td><input class = 'inputbox' readonly=\"readonly\" size=\"12\" value=\"\"></td>\n";
		print "<td><input class = 'inputbox' readonly=\"readonly\" style=\"text-align:right;width:50px\" value=\"$dkantal\"></td>\n";
		print "<td><input class = 'inputbox' readonly=\"readonly\" size=\"3\" value=\"$enhed\"></td>\n";
		#print "<td><input class = 'inputbox' readonly=\"readonly\" style=\"text-align:right;width:35px\" value=\"$lager\"></td>\n";
		$rabatpct = afrund($m_rabat * 100 / $pris, 2);
		($rabatart == 'amount') ? $rabattxt = findtekst('466|Mængderabat', $sprog_id) : $rabattxt = findtekst('467|Mængderabat $rabatpct %', $sprog_id);
		$rabattxt = str_replace('$rabatpct', $rabatpct, $rabattxt);
		$title = var2str($rabattxt, $id, $posnr, $varenr, $dkantal, $enhed, $dkpris, $dkprocent, $serienr[$x], $varemomssats, $dkrabat);
		print "<td title=\"$title\"><input class = 'inputbox' readonly=\"readonly\" size=\"58\" value=\"$rabattxt\"></td>\n";
		if ($momsfri != 'on') {
			$moms += afrund($m_rabat * $antal * $varemomssats / 100, 2);
			if ($varemomssats != $momssats) $blandet_moms = 1; #tilfojet 20100923 grundet afrundingsfejl på ordre med rabat
		}
		$sum += afrund($m_rabat * $antal, 2); #20180725
		if ($incl_moms) $m_rabat += $m_rabat * $varemomssats / 100;
		print "<td><input class = 'inputbox' readonly=\"readonly\" style=\"text-align:right\" size=\"10\" value=\"" . dkdecimal($m_rabat, 2) . "\"></td>\n";
		print "<td><input class = 'inputbox' readonly=\"readonly\" style=\"text-align:right\" size=\"4\" value=\"\" onchange=\"javascript:docChange = true;\"></td>\n";
		print "<td><input class = 'inputbox' readonly=\"readonly\" style=\"text-align:right\" size=\"10\" value=\"" . dkdecimal($m_rabat * $antal, 2) . "\"></td>\n";
	}

	if ($omkunde) print "<td valign = 'top'><input class = 'inputbox' type=\"checkbox\" style=\"background: none repeat scroll 0 0 #e4e4ee\" name=\"omvbet[$x]\" onchange=\"javascript:docChange = true;\" $omvbet></td>\n";

	print "</tr>\n";
	if ($readonly) {
		print "<input type=\"hidden\" name=\"posn$x\" value=\"$ny_pos\">\n";
		#print "<input type=\"hidden\" name=\"vare$x\" value=\"$varenr\">\n";
		print "<input type=\"hidden\" name=\"dkan$x\" value=\"$dkantal\">\n";
		print "<input type=\"hidden\" name=\"beskrivelse$x\" value=\"$beskrivelse\">\n";
		print "<input type=\"hidden\" name=\"pris$x\" value=\"$dkpris\">\n";
		print "<input type=\"hidden\" name=\"raba$x\" value=\"$dkrabat\">\n";
	}
	$antal_ialt = $antal_ialt + $antal; #10.10.2007
	$leveres_ialt = $leveres_ialt + abs($leveres); #abs tilfoejet 2009.01.26 grundet manglende lev_mulighed med ens antal positive og negative leveringer i ordre 98 i saldi_104
	$tidl_lev_ialt = $tidl_lev_ialt + $tidl_lev; #10.10.2007
	
	return ($sum . chr(9) . $dbsum . chr(9) . $blandet_moms . chr(9) . $moms . chr(9) . $antal_ialt . chr(9) . $leveres_ialt . chr(9) . $tidl_lev_ialt . chr(9) . $tidl_lev . chr(9) . $levdiff);
	print "<!--function ordrelinjer slut-->";
} # endfunc ordrelinjer;

function find_vare_id($varenr)
{
	$query = db_select("select id from varer where varenr = '$varenr' or varenr_alias = '$varenr' or stregkode = '$varenr'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		return $row[id];
	}
}

######################################################################################################################################
function find_konto_id($kontonr)
{
	$query = db_select("select id from adresser where kontonr = '$kontonr'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		return $row[id];
	}
}
######################################################################################################################################
function find_betalingsdage($konto_idnr)
{
	$query = db_select("select betalingsdage from adresser where id = '$konto_id'", __FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		return $row[betalingsdage];
	}
}
###########################################################################################################################
/*
function batch ($linje_id) {
	$leveres=0;
	$query = db_select("select * from ordrelinjer where id = '$linje_id'",__FILE__ . " linje " . __LINE__);
	if ($row = db_fetch_array($query)) {
		$antal=$row['antal'];
		$leveres=$row['leveres'];
		$posnr=$row['posnr'];
		$vare_id=$row['vare_id'];
		$varenr=$row['varenr'];
		$serienr=$row['serienr'];
		$query = db_select("select status,art,konto_id,ref from ordrer where id = '$row[ordre_id]'",__FILE__ . " linje " . __LINE__);
		$row = db_fetch_array($query);
		$konto_id=$row['konto_id'];
		$status=$row['status'];
		$art=$row['art'];

		if ($row= db_fetch_array(db_select("select afd from ansatte where navn = '$row[ref]'",__FILE__ . " linje " . __LINE__))) {
			if ($row= db_fetch_array(db_select("select kodenr from grupper where box1='$row[afd]' and art='LG'",__FILE__ . " linje " . __LINE__))) {$lager=$row['kodenr']*1;}
		}
	}

	$query = db_select("select * from batch_salg where linje_id = $linje_id",__FILE__ . " linje " . __LINE__);
	while($row = db_fetch_array($query)) $leveres=$antal-$row[antal];

	if (($antal>=0)&&($art!="DK")&&($vare_id)){
		$x=0;
		$rest=array();
		$lev_rest=$leveres;

		if (isset($lager)) $query = db_select("select * from batch_kob where vare_id=$vare_id and rest > 0 and lager = $lager order by kobsdate",__FILE__ . " linje " . __LINE__);
		else $query = db_select("select * from batch_kob where vare_id=$vare_id and rest > 0 order by kobsdate",__FILE__ . " linje " . __LINE__);
		while ($row = db_fetch_array($query)) {
			$x++;
			$batch_kob_id=$row['id'];
			$kobsdate=$row['kobsdate'];
			$rest=$row['rest'];
			$reserveret=0;
#      $pris=$row[pris];
			$q2 = db_select("select ordrenr from ordrer where id=$row[ordre_id]",__FILE__ . " linje " . __LINE__);
			$r2 = db_fetch_array($q2);
			$ordrenr=$r2[ordrenr];
			if ($rest>=$lev_rest) {
				$valg=$lev_rest;
				$lev_rest=0;
			}
			else {
				$valg=$rest;
				$lev_rest=$lev_rest-$rest;
			}
		}
		$batch_antal=$x;
	}
	if ($lev_rest==0) {
		 db_modify("delete from reservation where linje_id=$linje_id",__FILE__ . " linje " . __LINE__);
		 $temp=$linje_id*-1;
		 db_modify("delete from reservation where batch_salg_id=$temp",__FILE__ . " linje " . __LINE__);
		 for ($x=1; $x<=$batch_antal; $x++){
			 $lager=$lager*1;
			 if (($valg>0)&&(!$res_linje_id)) {db_modify("insert into reservation (linje_id,vare_id,batch_kob_id,antal,lager) values ($linje_id,$vare_id,$batch_kob_id,$valg,$lager)",__FILE__ . " linje " . __LINE__);}
			 elseif (($valg>0)&&($res_linje_id)) {db_modify("insert into reservation (linje_id,vare_id,batch_salg_id,antal,lager) values ($res_linje_id,$vare_id,$temp,$valg,$lager)",__FILE__ . " linje " . __LINE__);}
		 }
	}
}
*/
##############################################################################
function indsaet_linjer($ordre_id, $linje_id, $posnr)
{
	$posnr = str_replace('+', ':', $posnr); #jeg ved ikke hvorfor,men den vil ikke splitte med "+"
	list($posnr, $antal) = explode(':', $posnr);
	if (is_numeric($posnr) && is_numeric($antal)) {
		db_modify("update ordrelinjer set posnr='$posnr' where id='$linje_id'", __FILE__ . " linje " . __LINE__);
		for ($x = 1; $x <= $antal; $x++) {
			db_modify("insert into ordrelinjer (posnr,ordre_id) values ('$posnr','$ordre_id')", __FILE__ . " linje " . __LINE__);
		}
	}
}
##############################################################################
if ($fokus) {
	print "<script>
(function () {
  var f = document.forms['ordre'];
  if (!f) return;

  var el = f.elements['$fokus'] || document.querySelector('[name=\"$fokus\"], #' + (window.CSS && CSS.escape ? CSS.escape('$fokus') : '$fokus'));
  if (el && el.length) el = el[0];
  if (!el) return;

  el.focus();

  function scrollInContainer() {
    var container = document.querySelector('.ordreform');
    var scroller = container || document.scrollingElement || document.documentElement;

    // Hvis vi har .ordreform, scroll den – ellers scroll dokumentet
    if (container) {
      var cRect = container.getBoundingClientRect();
      var eRect = el.getBoundingClientRect();

      // elementets top/bund relativt til containerens scrollTop
      var top    = (eRect.top - cRect.top) + container.scrollTop;
      var bottom = top + eRect.height;

      var margin = 24;

      if (bottom > container.scrollTop + container.clientHeight - margin) {
        container.scrollTop = bottom - container.clientHeight + margin;
      } else if (top < container.scrollTop + margin) {
        container.scrollTop = top - margin;
      }
    } else {
      // fallback: almindelig scroll i dokumentet
      if (el.scrollIntoView) el.scrollIntoView({ block: 'nearest', inline: 'nearest' });
      else scroller.scrollTop = el.offsetTop;
    }
  }

  // Vent lige til browseren har flyttet fokus + renderet
  requestAnimationFrame(function () {
    requestAnimationFrame(scrollInContainer);
  });
})();
</script>";
}print "</tbody></table>";



if ($menu == 'T') {
	include_once '../includes/topmenu/footer.php';
} else {
	include_once '../includes/oldDesign/footer.php';
}

?>
<!--  -->

<?php if (get_settings_value("ordreAutocomplete", "ordre", "on", $bruger_id) === "on") { ?>
<link rel="stylesheet" type="text/css" href="../css/ordreAutocomplete.css">
<script src="../javascript/ordreAutocomplete.js?v=<?php echo time(); ?>"></script>
<?php } ?>
<script src="../javascript/tablenav.js"></script>
<script src ="orderIncludes/syncFieldsWithTsum.js"></script>


<link rel="stylesheet" href="orderIncludes/ordre_dragdrop.css">
<script src="../javascript/Sortable.min.js"></script>
<script src="orderIncludes/ordre_dragdrop.js"></script>
<!-- <script src ="orderIncludes/invoice_dragdrop.js"></script> -->
<style>
        .ordreform {
                overflow: auto;
                height: calc(100vh - 50px);
        }
</style>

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
        window.orderUnlocked = true;
        let data = new URLSearchParams();
        data.append("id", "<?php echo (int)$id; ?>");
        data.append("event", evtName);
        if (navigator.sendBeacon) {
            navigator.sendBeacon("../includes/unlock_order.php", data);
        } else {
            let xhr = new XMLHttpRequest();
            xhr.open('POST', '../includes/unlock_order.php', false);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.send(data.toString());
        }
    }
}
window.addEventListener("beforeunload", function() { unlockOrderBeacon('beforeunload'); });
window.addEventListener("pagehide", function() { unlockOrderBeacon('pagehide'); });
</script>
<script>
document.addEventListener("focusin", function(e) {
    var el = e.target;

    if (!(el instanceof HTMLElement)) return;

    // Kun inputfelter (så vi ikke scroller på alt muligt andet)
    if (!el.matches("input, textarea, select")) return;

    el.scrollIntoView({
        behavior: "auto",   // skift til "smooth" hvis I vil have glidende scroll
        block: "nearest",
        inline: "nearest"
    });
});
</script>
<script>
(function () {
  function findField(name) {
    var f = document.forms['ordre'];
    if (f && f.elements && f.elements[name]) return f.elements[name];
    return document.querySelector('[name="' + CSS.escape(name) + '"]') || document.getElementById(name);
  }

  function isScrollable(el) {
    if (!el) return false;
    var cs = getComputedStyle(el);
    var oy = cs.overflowY;
    return (oy === 'auto' || oy === 'scroll') && el.scrollHeight > el.clientHeight;
  }

  function getScrollParent(el) {
    var p = el.parentElement;
    while (p && p !== document.body) {
      if (isScrollable(p)) return p;
      p = p.parentElement;
    }
    return document.scrollingElement || document.documentElement;
  }

  function reveal(el) {
    if (!el) return;

    // Nogle felter kan være collections
    if (el.length && el[0]) el = el[0];

    try { el.focus(); } catch (e) {}

    // Vent til alt er tegnet + evt. JS har flyttet ting
    setTimeout(function () {
      var sp = getScrollParent(el);

      // Hvis vi scroller i et container-element
      if (sp && sp !== document.scrollingElement && sp !== document.documentElement && sp !== document.body) {
        var cRect = sp.getBoundingClientRect();
        var eRect = el.getBoundingClientRect();
        var top = (eRect.top - cRect.top) + sp.scrollTop;
        var bottom = top + eRect.height;
        var margin = 30;

        if (bottom > sp.scrollTop + sp.clientHeight - margin) {
          sp.scrollTop = bottom - sp.clientHeight + margin;
        } else if (top < sp.scrollTop + margin) {
          sp.scrollTop = top - margin;
        }
      } else {
        // Scroll i dokumentet (iframe)
        if (el.scrollIntoView) el.scrollIntoView({ block: 'center', inline: 'nearest' });
      }
    }, 50);

    // Ekstra “sikkerheds-scroll” lidt senere (nogle scripts justerer layout efter load)
    setTimeout(function () {
      if (el && el.scrollIntoView) el.scrollIntoView({ block: 'center', inline: 'nearest' });
    }, 200);
  }

  window.addEventListener('load', function () {
    if (!window.__saldiFocus) return;
    var el = findField(window.__saldiFocus);
    reveal(el);
  });
})();
</script>
