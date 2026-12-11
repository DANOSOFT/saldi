<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- lager/varekort.php --- ver 5.1.1 --- 2026-12-07 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20130210 Break ændret til break 1
// 20131007 Kontrol for cirkulær reference indsat. Søg 20131007
// 20140603 Indsat visning af stregkode. Søg 20140603
// 20140617 ekstra felt "indhold" til angivelse af vægt / rumfang mm. samt automatisk beregning af kg/liter/ pris mm. Søg indhold
// 21040909 Fejltekst fra "barcode" hvis stregkode ikke kan genereres bliver nu undertrykt. #20140909
// 20150210 Beholdninger og lokationer vises nu fra hvert lager.
// 20150521 Shopurl tilrettet til "nyt api". Søg shopurl
// 20151028 understøtter ny også tbarcode
// 20160119 PHR Tilføjet varefoto og regulering af varebeholdning ved gruppeændring fra ikke lagerført til lagerført og vice versa
// 20160130 PHR Tilføjet "tilbudsdage" så man kan vælge hvilke ugedage et tilbud skal være aktivt.
// 20160308 PHR Tilføjet "link til slet shop id dom fjerner binding til shop vare. Søg slet_shopbinding.php og fjernet mulighed for publicering.
// 20160606 PHR Opdat shop_vare erstattet af opdat behold...
// 20161006 PHR hvis prisen er 0.001 vises prisen med 3 decimaler. Hvis brugt i pos indsættes varen til 0 kr oden at der hoppes til pris. 20161006
// 20170106 PHR Mrabat trak moms fra på procentrabat. Ændret "%" til "percent"
// 20170210 PHR - Aktivering af nyt API 20170210 
// 20171030 PHR Overføldige paramatrre i kald til og funktion kontoopslag fjernet. 
// 20171106 PHR Stregkodegenereing flyttet i funktion barcode og der kan nu udskrives labels fra varianter. 
// 20180123 PHR En del rettelser i i forhold til varianter og flere lagre. Beholdninger rettes nu kun i varianter, hvis varianter.
// 20180204 PHR Styklister deaktiveres, hvis der anvendes varianter.
// 20180214 PHR Varianter kan ikke mere slettes hvis der er varianter på lager.
// 20180314 PHR Lager var fast til 1 i kald til 'vareproduktion'. 
// 20190117 MSC - Rettet topmenu design til og rettet isset fejl
// 20190118 PHR - Adjusted for different VAT rates. VAT is defined by 'gruppe' -> 'kontoplan'
// 20190118 PHR - Items can no longer be changed from item with variants or vice versa if there are items in stock.
// 20190123 PHR - Barcode line can now hold more than one barcode. Seperate by ';'
// 20190129 PHR - PHR Incl_moms changed according to'$vatOnItemCard' to fullfill demands for different Vat Rates
// 20190220 MSC - Rettet topmenu design og isset fejl
// 20190321 PHR - Added 'read-only'. Look for $noEdit
// 20190404  LN - Added call to varios functions in productCardIncludes/percentageField and created percentage field.
// 20190409 PHR - Added call to function vatPercent in productCardIncludes/itemVat.php and moved vat calculation there.
// 20190421 PHR - Added confirmDescriptionChange, can be set in 'Indstillinger' > 'VareValg'. 
// 20190321 PHR - Edited 'read-only'. Changed from [10] to [9]
// 20191022 PHR - Added copy option, search 'Kopier'.
// 20191106 PHR - Added $netWeight & $grossWeight
// 20191209 PHR - Added quantity incomming and outgoing. Search incomming / outgoing
// 20200211 PHR - Removed htmlentities varius 
// 20200310 PHR - Changed (!count($lagernavn)) to (count($lagernavn) <= 1)  20200310-1
// 20200310 PHR - Changed = to += 20200310-2
// 20200312 PHR - Added 'order by posnr' in 'stykliste' queries
// 20200326 PHR - Moved function barcode to ../includes/std_func.php
// 20200327 PHR - Changed weight to 3 decimal places
// 20200513 PHR - Various cleanup related to variant handling as variants were disabled when less than 2 variants.  
// 20200611 PHR - handling of ' and " in description.
// 20200612 PHR - Added pattern match on item no (varenr).
// 20200714 PHR - Corrected copy handling
// 20200922 PHR - Added confirmStockChange, can be set in 'Indstillinger' > 'VareValg'. 
// 20201020 PHR - Total qty was inserted as variant qty when adding variant.
// 20201115 PHR - Added weights and measures and moved unit section to productCardIncludes/units.php
// 20210125 PHR - Changed $x to $y af parent loop was reset.
// 20210207 PHR - 'Lagerreguler' must not be run if variants.
// 20210213 PHR - Some cleanup
// 20210223 PHR - Commission is calculated if sales price > 0 and cost = 0 and default commission is set.  
// 20210308 PHR - Added hidden as shock was reset when using FIFO 20210308 
// 20210401 PHR - Changed 'kostpris til real kostpris when salgsspris > 0 20210401 
// 20220117 PHR - Volume is now calulated.
// 20220203 PHR - Moved shop syncronization to function sync_shop_vare
// 20220215 PHR - Vat is withdrawn from m_rabat_array items if $incl_moms is set.
// 20220419 DAPE - dg is now properly calculated without VAT
// 20221004 MLH - Added on_price_list, tier_price_multiplier, tier_price_method, tier_price_rounding, salgspris_multiplier, salgspris_method, salgspris_rounding, retail_price_multiplier, retail_price_method, retail_price_rounding
// 20221004 MLH - Added show_advanced_price_calc
// 20230425 PHR - php8 +20230603
// 20230704 PBLM - Added js to handle changes check
// 20230824 PHR - Moved updateProductPrice routine to seperate file in productsIncludes.
// 20230910 PHR - Moved a several routines to seperate files in productCardIncludes.
// 20231006 PHR - some changes in Variants - Must be totally rewritten
// 20231018 PHR - More changes in Variants - Must be totally rewritten
// 20240105 PHR - Error in $ant_be_af
// 20250815	PHR	- Languages
// 20251025 PHR - Enabled call to updateProductPrice.php and added oldRetailPrice
// 20250512 PHR - Corrected 'shopurl' fetch 	
// 20250512 PHR - added feedback message after product creation 'shopurl' fetch 	
// 26062025 PBLM - Changed alert text to danish
// 20250924 PBLM - Alert for saved product is disabled
// 20260127 Saul - - fixed.  Asking if you want to edit this 'text' if its new item.
// 20260213 LOE  - Updated the back button for debitorkort reference.
// 20260811 Sawaneh Expiry date section is now shown only when 'batchExpiryEnabled' (Varerelaterede
//                  valg) is on and the item's product group has batch control (box9). Expiry fields
//                  are only saved when the section was posted, so a hidden section cannot blank them.
// 20260827 LOE  - SD-652 Added a guard for $varenrAlias and initialized few variables. Updated to use if_isset() for more variables to avoid undefined index notices.
// 20260827 CL/SZ Defined the missing $icon_back and switched the "Tilbage"/
//                "Luk"/"POS menuer"/"Ny" buttons in the $menu=='S' header
//                to the standard icon+flex-start button style used
//                elsewhere; also dropped a leftover debug console.log.
// 20260827 CL/SZ CodeRabbit (MB-23 PR): htmlspecialchars() the plain returside
//                href, and json_encode()+htmlspecialchars() the confirmClose()
//                JS-string args (returside/opener/tekst) instead of raw
//                interpolation; fixed a malformed </a><td> on the Ny button.
// 20260902 Sawaneh Added ids on the section cells (pcSec*) and included
//                  productCardIncludes/fieldVisibility.php: a display-only
//                  panel where each user can show/hide product card sections.
// 20260902 Sawaneh Udløbsdato (showExpirySettings) moved out of the Diverse
//                  cell into its own section box row, like the other sections,
//                  so it separates and toggles independently.
// 20260905 SZ MB-33: "Automatisk prisberegning" checkbox had no column of its own -
//             show_advanced_price_calc is read from POST but never saved, so the
//             checkbox was always redrawn from salgspris/tier/retail_price_multiplier
//             > 0, and unchecking it did nothing since those fields kept their old
//             values. Now zero the multipliers when the box is unchecked so "off"
//             actually persists and stops updateProductPrice.php's auto-overwrite too.
// 20260907 CDX/LH Retain popup context through product-card saves and local navigation.
// 20260921 Sawaneh Merge with the 20260902 layout: the batchExpiryEnabled/box9 condition now wraps the
//                  pcSecExpiry box instead of the old include inside the Diverse box.
// 20260923 CDX/PHR Deduplicate fiscal-year warehouses and preserve actual warehouse numbers.
// 20261001 MJ SST-826 Save a warehouse location for an item that has no lagerstatus row:
//                  create the row with no stock instead of discarding the location. The insert
//                  had been commented out, so on an account with warehouses a location typed
//                  for a new item vanished without a message and could never reach the picking
//                  list. An empty field still creates nothing.
// 20261016 CL/MJ SST-876 Saving the card reports a webshop that refuses the stock update instead of discarding the answer. This is the path Havemoebelland found did push a figure through, so it is also the path where a refusal has to become visible rather than look like success.
// 20261019 CL/MJ SST-876 (review) The warning on the stock-change confirmation path names the item. It read $varenr, which is only filled from the post further down the file, so on that one path the message stopped after "for:".
// 20261021 CL/MJ SST-876 (review) An assembled item reports a refusal too. That branch hands over to vareproduktion.php and exits, so it never reached the check at the end of the block and a refusal recorded while the variants were saved only reached the log.
// 20261026 LOE MB-65: read-only is refused at every write, and viewing the item card writes nothing.
// 20261026 CL/SZ SD-750 Saving syncs the shops when any slot is open for outbound in the shopify_legacy
//                settings, not only when box4 is set.
// 20261029 CL/SS SD-741 A saved item (also a confirmed rename) is queued for the Shopify catalogue after the commit.
// 20261103 CL/SS SD-802 'Tillad oversalg' (varer.oversalg), shown and saved only where the Shopify schema added the column.
// 20261105 CL/SS SD-809 A part added from Vareopslag queues the set for the Shopify catalogue, so a new set doesn't wait for its next save.
//
// 20261027 CDX/MJ SST-876 Retain master read-only protections while merging SST-876 stock-sync warnings.
// 20261029 CDX/MJ SST-876 Align the header version with this branch's behavior changes.
// 20261204 CL/MMR SST-1087 Sets follow their parts after the part's new prices are saved (also parts not marked delvare); a set with an empty vejl. pris gets the sum of its parts' vejl. pris.
// 20261030 LOE MB-62 A read-only user is offered only the buttons that read, not the ones that write.
//              The Ny control in either header layout is not offered either: it opens the blank card the page refuses.
//              Nor are the happy-hour and varenr-alias links, which lead to pages that now refuse the same user.
// 20261114 CL/ASR Grupper stands beside Priser and Tilbud, and Colli moves to the second row.
// 20261114 CL/ASR In menu S the gear of Tilpas visning is a button next to Ny, the same as in the kassekladde top line.
// 20261114 CL/ASR The Diverse box is three boxes, Beholdning, Lokation and Salg, and Kategorier and Varianter move to the next row.
// 20261114 CL/ASR In menu S the POS menuer button only shows when the card was opened from the POS menu editor (posmenuer.php), also after saves.
// 20261116 CL/ASR Annuller on the Salgspris, Kostpris and Beskrivelse questions only puts the old value back (Kostpris also saved the card, before the answer with Saldi's message box), and the submit an Enter in the field or Gem's accesskey starts waits for the answer, also while Saldi's question is open.
// 20261116 CL/ASR OK on the Salgspris, Kostpris and Beskrivelse questions clicks Gem only when it is on the card, so a user who may only read items gets no script error.
// 20261207 CL/LH A variant's stock per warehouse is read from the rows lagerreguler() books (stock_rows_condition()), so a Gem that changes nothing books no stock out of a row saved with warehouse 0 or NULL (review #1199, Loe4g).
ob_start(); //Starts output buffering

@session_start();
$s_id = session_id();
$_SESSION['product_success'] = "Varen er gemt.";
$_SESSION['product_error'] = "Fejl ved gemning af varen.";

$begin = 0;
$folgevare = 0;
$modulnr = 9;
$styklister = 1;
$title = "Varekort";

$ant_indg_i = 0;
$batchItem = $beholdning = $beskrivelse[0] = $betalingsdage = $betegnelse = $box8 = $beskrivelseAlias = NULL;
$commissionItem = $confirmDescriptionChange = $confirmStockChange = $copyId = $ean13 = $enhed = NULL;
$fejl = $find = $fokus = $folgevarenr = NULL;
$grossWeight = $gruppe = NULL;
$kategori = NULL;
$lager = $numberOfStocks = $lev = $lev_ant = NULL;
$m_antal = $m_rabat = $montage = $demontage = NULL;
$netWeight = $ny_beholdning = 0;
$oldDescription = $ordre_id = NULL;
$shop_id = $shopurl = $show_advanced_price_calc = $sort = $stockItem = $submit = NULL;
$rabatgruppe = $ref = $returside = NULL;
$tilbudgruppe = NULL;
$varenr = $variant = $variantVarerVariantId = $vis_kost = NULL;

$campaign_cost = $special_price = $special_from_date = $special_to_date = $retail_price = $tier_price = 0;
$oldCost = $oldSale = $oldRetailPrice = $p_grp_kostpris = $p_grp_salgspris = $p_grp_retail_price = $p_grp_tier_price = 0;
$beskrivelse = $kat_id = $lagerbeh = $ny_lagerbeh = $varianter_id = $variantVarerId = $variantVarerQty = array();
$docfolder=$changeStock=$delvare = $opener =$funktion=$konto_id=$delete_category = $delete_var_type = $rename_category = $show_subcat = $deleteItem = $saveItem = $submit = $acceptStockChange = $cancelStockChange = NULL;

// 20221004
$on_price_list = 1;
$tier_price_multiplier = $salgspris_multiplier = $retail_price_multiplier = 0;
$tier_price_method = $tier_price_rounding = $salgspris_method = $salgspris_rounding = $retail_price_method = $retail_price_rounding = "";

if (file_exists("../documents/"))
    $docfolder = "../documents/";
elseif (file_exists("../bilag/"))
    $docfolder = "../bilag/";
elseif (file_exists($docfolder))
    $docfolder = $docfolder;

$css = "../css/standard.css";

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
$productNavigationQuery = nav_popup_query($_GET, $_POST);
include("../includes/vareopslag.php"); # 20090514
include("../includes/stykliste.php");
include("../includes/fuld_stykliste.php");
include("productCardIncludes/itemVat.php");
include("productCardIncludes/percentageField.php");
include_once("../includes/emballage_schema.php");
$packagingModuleEnabled = (get_settings_value("packagingModuleEnabled", "items", "off") === "on");
if ($packagingModuleEnabled) ensure_emballage_schema();
$batchExpiryEnabled = (get_settings_value("batchExpiryEnabled", "items", "off") === "on");

$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='varer' and column_name='specialtype'";
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
    $qtxt = "ALTER TABLE varer ADD specialtype varchar(10)";
    db_modify($qtxt, __FILE__ . "linje" . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='varer' and column_name='volume_lager'";
if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
    db_modify("ALTER table varer ADD column volume_lager float default 1", __FILE__ . " linje " . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='varer' and column_name='notesinternal'";
if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
    db_modify("ALTER table varer ADD column notesinternal text", __FILE__ . " linje " . __LINE__);
}

$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='varer' and column_name='note_on_orderline'";
if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
    db_modify("ALTER TABLE varer ADD COLUMN note_on_orderline boolean DEFAULT false", __FILE__ . " linje " . __LINE__);
}

$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='varer' and column_name='colli_webfragt'";
if (!$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
    db_modify("ALTER table varer ADD column colli_webfragt float DEFAULT 0", __FILE__ . " linje " . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='varer' and column_name='oversalg'";
$oversellColumn = (bool) db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)); // added by the Shopify schema only
$oversalg = '';
($rettigheder[9] == '2') ? $noEdit = "disabled=true" : $noEdit = NULL;

print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/confirmclose.js\"></script>";

$usePos = 0;
$qtxt = "SELECT id FROM grupper WHERE art = 'POS'";
if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
    $usePos = 1;

$qtxt = "select id,var_value from settings where var_name = 'confirmDescriptionChange' and var_grp = 'items'";
if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
    $confirmDescriptionChange = $r['var_value'];
$qtxt = "select id,var_value from settings where var_name = 'confirmStockChange' and var_grp = 'items'";
if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
    $confirmStockChange = $r['var_value'];



$qtxt = "select box4 from grupper where art = 'API'";
if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
    $shopurl = trim($r['box4']);

// Warehouse definitions are copied between fiscal years; stock uses the warehouse number.
$warehouseNames = array();
$qtxt = "select kodenr,beskrivelse from grupper where art='LG' ";
$qtxt .= "order by case when fiscal_year=" . (int)$regnaar . " then 0 else 1 end, ";
$qtxt .= "coalesce(fiscal_year,0) desc,id desc";
$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
    $warehouseNumber = (int)$r['kodenr'];
    if ($warehouseNumber > 0 && !array_key_exists($warehouseNumber, $warehouseNames)) {
        $warehouseNames[$warehouseNumber] = $r['beskrivelse'];
    }
}
if (!$warehouseNames) {
    $warehouseNames = array(1 => '');
}
ksort($warehouseNames, SORT_NUMERIC);
$numberOfStocks = count($warehouseNames);

$opener = if_isset($_GET, NULL, 'opener');
$id = (int) if_isset($_GET, NULL, 'id');
# MB-62 no id means a new item: a read-only user gets no create form at all
if (!$id && $noEdit) {
    error_log('MB-62: item create refused for user ' . $brugernavn . ' (Items right ' . $rettigheder[9] . ')');
    # MB-62 a refused page offers a way back in the Saldi button look: a left arrow and the Tilbage text,
    # and the top window, so the SPA shell opens instead of leaving the user inside the frame
    print "<div style='text-align:center;margin-top:14px;'><a target='_top' title='Tilbage til varelisten'";
    print " href='../index/main.php#/lager/lister/vareliste.php?inframe=1'";
    print " style='display:inline-block;padding:8px 18px;border:1px solid #18689b;border-radius:5px;background:#1c7cb9;"
    	. "color:#fff;text-decoration:none;font:14px Arial,Helvetica,sans-serif;'>&#8592; " . findtekst('30|Tilbage', $sprog_id) . "</a></div>\n";
    exit;
}
$returside = nav_sanitize_returside($_GET['returside'] ?? null);
if ($returside) {
    $ordre_id = if_isset($_GET, NULL, 'ordre_id') * 1;
    $fokus = if_isset($_GET, NULL, 'fokus');
    $vare_lev_id = if_isset($_GET, NULL, 'leverandor');
    $vis_samlevarer = if_isset($_GET, NULL, 'vis_samlevarer');
    setcookie("saldi", $returside, $ordre_id, $fokus, $vare_lev_id);
}
$funktion = if_isset($_GET, NULL, 'funktion');
if (in_array($funktion, ['kontoopslag'], true)) {
    $funktion(if_isset($_GET, NULL, 'sort'), if_isset($_GET, NULL, 'fokus'), $id, if_isset($_GET, NULL, 'vis_kost'), '', if_isset($_GET, NULL, 'find'), 'varekort.php');
}
# MB-65 a read-only or rightless user may open the card, but nothing here may write. The handlers
# below write from GET as well as POST, so the refusal has to come before them, not inside the POST path.
$mb65_write = false;
foreach (array('copy', 'saveItem', 'deleteItem', 'acceptStockChange', 'delete_category', 'delete_var_type', 'rename_category', 'ChangeDescription', 'supplierLookUp', 'submit') as $mb65_key) {
    if (isset($_POST[$mb65_key]) || isset($_GET[$mb65_key])) $mb65_write = true;
}
if (isset($_GET['konto_id']) && (int)$_GET['konto_id']) $mb65_write = true;
if (isset($_GET['vare_id']) && cirkeltjek($_GET['vare_id']) == 0 && (int)$id != (int)$_GET['vare_id']) $mb65_write = true;
if ($mb65_write && $rettigheder !== '' && ($rettigheder[9] === '2' || $rettigheder[9] < '1')) {
    error_log('MB-65: item write refused for user ' . $brugernavn . ' (Items right ' . $rettigheder[9] . ')');
    # MB-62 a refused page offers a way back in the Saldi button look: a left arrow and the Tilbage text,
    # and the top window, so the SPA shell opens instead of leaving the user inside the frame
    print "<div style='text-align:center;margin-top:14px;'><a target='_top' title='Tilbage til varelisten'";
    print " href='../index/main.php#/lager/lister/vareliste.php?inframe=1'";
    print " style='display:inline-block;padding:8px 18px;border:1px solid #18689b;border-radius:5px;background:#1c7cb9;"
    	. "color:#fff;text-decoration:none;font:14px Arial,Helvetica,sans-serif;'>&#8592; " . findtekst('30|Tilbage', $sprog_id) . "</a></div>\n";
    exit;
}
if ($konto_id = (int) if_isset($_GET, NULL, 'konto_id')) {
    db_modify("insert into vare_lev (lev_id, vare_id, posnr) values ('$konto_id', '$id', '1')", __FILE__ . " linje " . __LINE__);
}
if (isset($_GET['vare_id']) && cirkeltjek($_GET['vare_id']) == 0) {
    $vare_id = $_GET['vare_id'];
    if ($vare_id != $id) {
        db_modify("insert into styklister (vare_id, indgaar_i, antal) values ('$vare_id', '$id', '1')", __FILE__ . " linje " . __LINE__);
        db_modify("update varer set delvare =  'on' where id = '$vare_id'", __FILE__ . " linje " . __LINE__);
        include_once(__DIR__ . '/../includes/shopify/services/catalogue.php');
        shopify_catalogue_item_saved((int) $id);
    }
}
if ($delete_category = (int) if_isset($_GET, NULL, 'delete_category')) {
    db_modify("delete from grupper where id = '$delete_category'", __FILE__ . " linje " . __LINE__);
}
if ($delete_var_type = if_isset($_GET, NULL, 'delete_var_type')) {
    $delete_var_type = (int) $delete_var_type;
    db_modify("delete from variant_varer where id = '$delete_var_type'", __FILE__ . " linje " . __LINE__);
    db_modify("delete from lagerstatus where vare_id='$id' and variant_id = '$delete_var_type'", __FILE__ . " linje " . __LINE__);
    db_modify("delete from shop_varer where saldi_id='$id' and saldi_variant = '$delete_var_type'", __FILE__ . " linje " . __LINE__);
}
$rename_category = if_isset($_GET, NULL, 'rename_category');
$show_subcat = if_isset($_GET, NULL, 'show_subcat');

$deleteItem = if_isset($_POST, NULL, 'deleteItem');
$saveItem = if_isset($_POST, NULL, 'saveItem');
$submit = if_isset($_POST, NULL, 'submit');

if ($deleteItem == 'Slet') {
    $id = (int) if_isset($_POST, NULL, 'id');
    db_modify("delete from varer where id = $id", __FILE__ . " linje " . __LINE__);
    db_modify("delete from shop_varer where saldi_id = $id", __FILE__ . " linje " . __LINE__);
    db_modify("delete from vare_lev where vare_id = '$id'", __FILE__ . " linje " . __LINE__);
    print "<meta http-equiv=\"refresh\" content=\"0;URL=varer.php\">";
    exit;
}
$acceptStockChange = if_isset($_POST, NULL, 'acceptStockChange');
$cancelStockChange = if_isset($_POST, NULL, 'cancelStockChange');

#$acceptStockChange=1;
if ($acceptStockChange) {
    $initials = if_isset($_POST, NULL, 'initials');
    $reason = if_isset($_POST, NULL, 'reason');
    $beholdning = if_isset($_POST, NULL, 'beholdning');
    $ny_beholdning = if_isset($_POST, NULL, 'ny_beholdning');
    $stockchange = $ny_beholdning - $beholdning;
    $qtxt = "select kostpris, varenr from varer where id=$id";
    $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
    $cost = $r['kostpris'] * 1;
    // 20261019 CL/MJ SST-876 Read here because $varenr still holds the NULL from the top of the
    // file on this path - it is only taken from the post further down - so the warning below
    // named no item at all. This row is already being fetched, so it costs nothing.
    $stockChangeItemNo = $r ? (string)$r['varenr'] : '';
    $userName = substr($brugernavn, 0, 10);
    $qtxt = "insert into stocklog (item_id,username,initials,reason,correction,logtime) values ";
    $qtxt .= "('$id','" . db_escape_string($userName) . "','" . db_escape_string($initials) . "','" . db_escape_string($reason) . "',";
    $qtxt .= "'" . $stockchange . "','" . date("U") . "')";
    db_modify($qtxt, __FILE__ . " linje " . __LINE__);
    $lagerbeh = if_isset($_POST, array(), 'lagerbeh');
    $ny_lagerbeh = if_isset($_POST, array(), 'ny_lagerbeh');
    foreach ($warehouseNames as $x => $warehouseName) {
        if (!isset($ny_lagerbeh[$x])) {
            continue;
        }
        #       if ($ny_lagerbeh[$x]!=$lagerbeh[$x]) {
        $shopSync = lagerreguler($id, $ny_lagerbeh[$x], $cost, $x, date("Y-m-d"), '0');
        if (shopSyncFailed($shopSync)) {
            $shopSyncFailed = true;
        }
        #       }
    }
    # SST-876: said before the redirect, or the page reloads and the refusal is never seen.
    if (!empty($shopSyncFailed)) {
        error_log("saldi: shop stock sync failed when adjusting stock for vare_id $id");
        shopSyncAlert($stockChangeItemNo, $sprog_id);
    }
    print "<meta http-equiv='refresh' content='0;URL=varekort.php?{$productNavigationQuery}id=$id'>";
    exit;
} elseif ($cancelStockChange) {
    print "<meta http-equiv='refresh' content='0;URL=varekort.php?{$productNavigationQuery}id=$id'>";
    exit;
}
if (isset($_POST['copy']) && $_POST['copy'])
    $submit = 'copy';
if (isset($_POST['supplierLookUp']) && $_POST['supplierLookUp'])
    $submit = 'supplierLookUp';

# MB-65 every path into this block writes, whatever button carried it, so the refusal sits here as
# well as at the action names above: a new action cannot reach the save by not being named there.
# It tests what the block tests, so a read-only user still sees the card on a plain GET.
$mb65_save_request = $saveItem || (bool) trim((string) $submit);
if ($mb65_save_request && $rettigheder !== '' && ($rettigheder[9] === '2' || $rettigheder[9] < '1')) {
    error_log('MB-65: item save refused for user ' . $brugernavn . ' (Items right ' . $rettigheder[9] . ')');
    # MB-62 a refused page offers a way back in the Saldi button look: a left arrow and the Tilbage text,
    # and the top window, so the SPA shell opens instead of leaving the user inside the frame
    print "<div style='text-align:center;margin-top:14px;'><a target='_top' title='Tilbage til varelisten'";
    print " href='../index/main.php#/lager/lister/vareliste.php?inframe=1'";
    print " style='display:inline-block;padding:8px 18px;border:1px solid #18689b;border-radius:5px;background:#1c7cb9;"
    	. "color:#fff;text-decoration:none;font:14px Arial,Helvetica,sans-serif;'>&#8592; " . findtekst('30|Tilbage', $sprog_id) . "</a></div>\n";
    exit;
}
if ($saveItem || $submit = trim($submit)) {
    $id = (int) if_isset($_POST, 0, 'id');
    $beskrivelse = if_isset($_POST, NULL,'beskrivelse');
    $beskrivelse[0] = trim(if_isset($_POST, NULL,'beskrivelse0')); # fordi fokus ikke fungerer på array navne
    $grossWeight = usdecimal((isset($_POST['grossWeight']) ? $_POST['grossWeight'] : 0), 3);
    $beskrivelseAlias = if_isset($_POST,NULL,'beskrivelseAlias');
    $grossWeightUnit = if_isset($_POST,NULL,'grossWeightUnit');
    $varenr = db_escape_string(trim(if_isset($_POST, '','varenr')));
    $stregkode = db_escape_string(trim(if_isset($_POST, '','stregkode')));
    $oldDescription = trim(if_isset($_POST,NULL,'oldDescription'));
    $enhed = db_escape_string(trim(if_isset($_POST, '','enhed')));
    $enhed2 = db_escape_string(trim(if_isset($_POST, '','enhed2')));

    $forhold = usdecimal(if_isset($_POST,NULL,'forhold'), 2);
    $salgspris = usdecimal(if_isset($_POST,NULL,'salgspris'), 2);
    $salgspris2 = usdecimal(if_isset($_POST,NULL,'salgspris2'), 2);
    $kostpris = if_isset($_POST,NULL,'kostpris');
    $gl_kostpris = if_isset($_POST,NULL,'gl_kostpris');
    $commissionItem = if_isset($_POST,NULL,'commissionItem');
    $kostpris2 = if_isset($_POST, NULL, 'kostpris2');
    $montage = usdecimal(if_isset($_POST,NULL,'montage'), 2); # montagepris til stillads
    $demontage = usdecimal(if_isset($_POST,NULL,'demontage'), 2); # demontagepris til stillads
    $netWeight = usdecimal((isset($_POST['netWeight']) ? $_POST['netWeight'] : 0), 3);
    $netWeightUnit = if_isset($_POST, NULL,'netWeightUnit');
    $length = usdecimal(if_isset($_POST, 0, 'length'), 0);
    $width = usdecimal(if_isset($_POST, 0, 'width'), 0);
    $height = usdecimal(if_isset($_POST, 0, 'height'), 0);
    $indhold = usdecimal(if_isset($_POST, 0, 'indhold'), 2);
    $provisionsfri = trim(if_isset($_POST, NULL, 'provisionsfri'));
    $publiceret = if_isset($_POST, NULL, 'publiceret');
    $publ_pre = if_isset($_POST, NULL, 'publ_pre');
    list($leverandor) = explode(':', if_isset($_POST, NULL, 'leverandor'));
    $vare_lev_id = if_isset($_POST, NULL, 'vare_lev_id');
    $lev_varenr = if_isset($_POST, NULL, 'lev_varenr');
    $lev_antal = if_isset($_POST, NULL, 'lev_antal');
    $lev_pos = if_isset($_POST, NULL, 'lev_pos');
    $gruppe = (int) if_isset($_POST, NULL, 'gruppe');
    $ny_gruppe = if_isset($_POST, NULL, 'ny_gruppe');
    $dvrg_nr[0] = (int) if_isset($_POST, NULL, 'dvrg') ; # DebitorVareRabatGruppe
    $prisgruppe = (int)if_isset($_POST, NULL, 'prisgruppe');
    $tilbudgruppe = (int) if_isset($_POST, NULL, 'tilbudgruppe');
    $rabatgruppe = (int) if_isset($_POST, NULL, 'rabatgruppe');
    $operation = (int) if_isset($_POST, NULL, 'operation');
    $min_lager = if_isset($_POST, NULL, 'min_lager');
    $max_lager = if_isset($_POST, NULL, 'max_lager');
    $volume_lager = if_isset($_POST, NULL, 'volume_lager');
    $beholdning = if_isset($_POST, NULL, 'beholdning');
    $ny_beholdning = if_isset($_POST, NULL, 'ny_beholdning');
    $lukket = if_isset($_POST, NULL, 'lukket');
    $oversalg = (if_isset($_POST, NULL, 'oversalg') == 'on') ? 'on' : '';
    $serienr = db_escape_string(trim(if_isset($_POST, '','serienr')));
    # Only trust the expiry fields when the section was actually rendered, so a hidden
    # section can never blank out an existing due date setup on save.
    $expirySectionPosted = (if_isset($_POST, NULL, 'expiry_section') == '1');
    $has_due_date = (if_isset($_POST,NULL,'has_due_date') == 'on') ? 'true' : 'false';
    $default_shelf_life_days = if_isset($_POST,NULL,'default_shelf_life_days');
    if ($default_shelf_life_days !== null && $default_shelf_life_days !== '') $default_shelf_life_days = intval($default_shelf_life_days);
    else $default_shelf_life_days = null;
    #   list ($gruppe)           =  explode (':', if_isset($_POST,NULL,'gruppe'));
    $notes = db_escape_string(trim(if_isset($_POST, '','notes')));
    $note_on_orderline = (if_isset($_POST, NULL, 'note_on_orderline') == 'on') ? true : false;
    $notesInternal = db_escape_string(trim(if_isset($_POST, NULL, 'notesInternal')));
    $ordre_id = if_isset($_POST, NULL, 'ordre_id');
    $returside = nav_sanitize_returside(if_isset($_POST, NULL, 'returside'));
    $fokus = if_isset($_POST, NULL, 'fokus');
    $vare_sprogantal = if_isset($_POST, NULL, 'vare_sprogantal');
    $vare_sprog_id = if_isset($_POST, NULL, 'vare_sprog_id');
    $vare_tekst_id = if_isset($_POST, NULL, 'vare_tekst_id');
    $trademark = db_escape_string(trim(if_isset($_POST, NULL, 'trademark')));

    $retail_price = usdecimal(if_isset($_POST, NULL,'retail_price'), 2);
    $oldRetailPrice = if_isset($_POST, 0, 'oldRetailPrice');
    $specialType = if_isset($_POST, NULL, 'specialType');
    $special_price = usdecimal(if_isset($_POST, NULL, 'special_price'), 2);
    $tier_price = usdecimal(if_isset($_POST, NULL, 'tier_price'), 2);
    $special_from_date = usdate(if_isset($_POST, NULL, 'special_from_date'));
    $special_to_date = usdate(if_isset($_POST, NULL, 'special_to_date'));
    $special_from_time = if_isset($_POST, NULL, 'special_from_time');
    $special_to_time = if_isset($_POST, NULL, 'special_to_time');
    $colli = usdecimal(if_isset($_POST, NULL, 'colli'), 2);
    $colli_webfragt = usdecimal(if_isset($_POST, NULL, 'colli_webfragt'), 2);
    $outer_colli = usdecimal(if_isset($_POST, NULL, 'outer_colli'), 2);
    $open_colli_price = usdecimal(if_isset($_POST, NULL, 'open_colli_price'), 2);
    $outer_colli_price = usdecimal(if_isset($_POST, NULL, 'outer_colli_price'), 2);
    $campaign_cost = usdecimal(if_isset($_POST, NULL, 'campaign_cost'), 2);
    $folgevarenr = db_escape_string(trim(if_isset($_POST, NULL, 'folgevarenr')));
    $location = db_escape_string(trim(if_isset($_POST, NULL, 'location')));
    $lagerid = if_isset($_POST, NULL, 'lagerid');
    $lagerlok = if_isset($_POST, NULL, 'lagerlok');
    $m_type = if_isset($_POST, NULL, 'm_type');
    $m_rabat_array = if_isset($_POST, array(), 'm_rabat_array');
    $m_antal_array = if_isset($_POST, array(), 'm_antal_array');
    $kat_valg = if_isset($_POST, NULL, 'kat_valg');
    $kat_id = if_isset($_POST, NULL, 'kat_id');
    $ny_kategori = if_isset($_POST, NULL, 'ny_kategori');
    $rename_category = if_isset($_POST, NULL, 'rename_category');
    $vare_varianter = if_isset($_POST, NULL, 'vare_varianter');
    $useVariants = $vare_varianter;
    $varianter_id = if_isset($_POST, array(), 'varianter_id');
    $var_type = if_isset($_POST, NULL, 'var_type');
    $var_type_beh = if_isset($_POST, NULL, 'var_type_beh');
    $var_type_stregk = if_isset($_POST, NULL, 'var_type_stregk');
    $variant_vare_id = if_isset($_POST, NULL, 'variant_vare_id');
    $variant_vare_stregkode = if_isset($_POST, NULL, 'variant_vare_stregkode');
    $variantVarerQty = if_isset($_POST, array(), 'variant_varer_beholdning');
    $lagerbeh = if_isset($_POST, NULL, 'lagerbeh');
    $ny_lagerbeh = if_isset($_POST, array(), 'ny_lagerbeh');
    #20221004
    $on_price_list = if_isset($_POST, NULL, 'on_price_list');
    $tier_price_multiplier = usdecimal(if_isset($_POST, NULL, 'tier_price_multiplier'), 2);
    $tier_price_method = if_isset($_POST, NULL, 'tier_price_method');
    $tier_price_rounding = if_isset($_POST, NULL, 'tier_price_rounding');
    $salgspris_multiplier = usdecimal(if_isset($_POST, NULL, 'salgspris_multiplier'), 2);
    $salgspris_method = if_isset($_POST, NULL, 'salgspris_method');
    $salgspris_rounding = if_isset($_POST, NULL, 'salgspris_rounding');
    $retail_price_multiplier = usdecimal(if_isset($_POST, NULL, 'retail_price_multiplier'), 2);
    $retail_price_method = if_isset($_POST, NULL, 'retail_price_method');
    $retail_price_rounding = if_isset($_POST, NULL, 'retail_price_rounding');
    $show_advanced_price_calc = if_isset($_POST, NULL, 'show_advanced_price_calc');
    if (!$show_advanced_price_calc) {	# MB-33 - the checkbox has no column of its own; zero the multipliers so unchecking actually turns automatic price calc off (it's gated on these being >0, both here and in updateProductPrice.php)
        $tier_price_multiplier = $salgspris_multiplier = $retail_price_multiplier = 0;
    }

    if (!$kat_id)
        $kat_id = array();
    if (!$variant_vare_id)
        $variant_vare_id = array();
    ######### Kategorier #########
    for ($x = 0; $x <= count($kat_id); $x++) {
        #cho "KV $kat_valg[$x]<br>";
        if (isset($kat_valg[$x]) && $kat_valg[$x]) {
            ($kategori) ? $kategori .= chr(9) . $kat_id[$x] : $kategori = $kat_id[$x];
        }
    }
    $cat = explode("|", $ny_kategori);
    $niveau = (count($cat) - 1);
    $ny_kategori = $cat[$niveau];
    if ($niveau) {
        $master = $cat[0];
    } else
        $master = NULL;
    $tmp = findtekst('343|Skriv evt. ny kategori her', $sprog_id);
    $ny_kategori = trim($ny_kategori);
    $master = trim($master);

    if ($commissionItem && $kostpris[0] == '0,00' && $salgspris > 0) {
        $qtxt = "select var_value from settings where var_name='defaultProvision' and var_grp='items'";
        if ($r = db_fetch_array($q = db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            $kostpris[0] = 1 - $r['var_value'] / 100;
        } else
            $kostpris[0] = 0;
    } else
        $kostpris[0] = usdecimal($kostpris[0], 3);

    if ($commissionItem && $kostpris[0] > '0' && $salgspris == 0) {
        $qtxt = "select var_value from settings where var_grp = 'items' and var_name = 'commissionInclVat'";
        if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
            $commissionInclVat = $r['var_value'];
        else
            $commissionInclVat = NULL;
        if ($commissionInclVat) {
            $qtxt = "select var_value from settings where var_grp = 'items' and var_name = 'commissionAccountUsed'";
            if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
                $commissionAccountUsed = $r['var_value'];
            if ($commissionAccountUsed) {
                $qtxt = "select moms from kontoplan where kontonr = '$commissionAccountUsed' and regnskabsaar = '$regnaar'";
                $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
                $vatType = substr($r['moms'], 0, 1) . 'M';
                $vatNo = substr($r['moms'], 1);
                $qtxt = "select box2 from grupper where art = '$vatType' and kodenr = '$vatNo' and fiscal_year = '$regnaar'";
                $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
                $commissionAccountVat = $r['box2'];
            }
        }
        if ($commissionInclVat)
            $kostpris[0] += $kostpris[0] / 100 * $commissionAccountVat;
    }

    $qtxt = "select * from grupper where art='VG' and kodenr = '$gruppe' and fiscal_year = '$regnaar'";
    if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
        $stockItem = if_isset($r['box8'], 0);
        $batchItem = if_isset($r['box9'], 0);
    }
    // Saving syncs the shops when any slot is open for outbound (SD-750); an empty box4 no longer
    // hides box5/box6. Read before the transaction starts.
    $api_fil = (bool) shopify_legacy_endpoints(array('db' => $db), 'outbound');
    transaktion('begin');
    $begin = 1;
    if ($id > 0) { // lock the item and every set above it in one id order before anything is written (SST-1087)
        include_once(__DIR__ . '/productCardIncludes/updateParentPrice.php');
        lockSetsAbove(array($id), true);
    }
    if ($ny_kategori && $ny_kategori != $tmp) {
        $x = 0;
        $qtxt = "select id,box2 from grupper where art='V_CAT' and box1='" . db_escape_string($ny_kategori) . "' and box2='$master'";
        $r = db_fetch_array($q = db_select($qtxt, __FILE__ . " linje " . __LINE__));
        #       $master_id=$r['id']*1;
        if (!$rename_category && $r = db_fetch_array($q = db_select("select id from grupper where art='V_CAT' and lower(box1) = '" . db_escape_string(strtolower($ny_kategori)) . "' and box2='$master'", __FILE__ . " linje " . __LINE__))) {
            $alerttekst = findtekst('344|Kategorien $ny_kategori eksisterer allerede', $sprog_id);
            $alerttekst = str_replace('$ny_kategori', $ny_kategori, $alerttekst);
            print "<BODY onLoad=\"javascript:alert('$alerttekst')\">\n";
        } elseif ($rename_category) {
            db_modify("update grupper set box1='" . db_escape_string($ny_kategori) . "' where id='$rename_category'", __FILE__ . " linje " . __LINE__);
            $rename_category = 0;
        } else {
            $box2 = NULL;
            $qtxt = "select box2 from grupper where id='$master'";
            if ($master && $r = db_fetch_array($q = db_select($qtxt, __FILE__ . " linje " . __LINE__)))
                $box2 = $r['box2'];
            if ($box2)
                $master = $box2 . chr(9) . $master;
            db_modify("insert into grupper(beskrivelse,art,box1,box2) values ('Varekategorier','V_CAT','" . db_escape_string($ny_kategori) . "','$master')", __FILE__ . " linje " . __LINE__);
            $r = db_fetch_array($q = db_select("select id from grupper where art='V_CAT' and lower(box1)= '" . db_escape_string(strtolower($ny_kategori)) . "' and box2='$master'", __FILE__ . " linje " . __LINE__));
            ($kategori) ? $kategori .= chr(9) . $r['id'] : $kategori = $r['id'];
        }
        $r = db_fetch_array(db_select("select box4 from grupper where art='API'", __FILE__ . " linje " . __LINE__));
        if ($shopurl && $shopurl != "!") {
            $url = $shopurl . "/opdat_shop_kat.php";
            #           print "<body onload=\"javascript:window.open('$url','opdat:kat');\">";
        }
    }
    if ($id && is_array($lagerlok)) {
        foreach ($warehouseNames as $x => $warehouseName) {
            if (!isset($lagerlok[$x])) {
                continue;
            }
            // Not named $location: that variable already holds the single-warehouse
            // location from the POST and is written to varer.location further down.
            $stockLocation = db_escape_string($lagerlok[$x]);
            $warehouseNumber = (int) $x;
            $qtxt = "select id from lagerstatus where vare_id='$id' and lager='$warehouseNumber' limit 1";
            if ($r = db_fetch_array($q = db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
                $qtxt = "update lagerstatus set lok1='$stockLocation' where vare_id='$id' and lager='$warehouseNumber'";
                db_modify($qtxt, __FILE__ . " linje " . __LINE__);
            } elseif (trim($lagerlok[$x]) !== '') {
                // SST-826 An item with no stock has no lagerstatus row for the warehouse -
                // showLocations.php only creates one when the recorded stock disagrees with
                // batch_kob/batch_salg, and for a new item both are 0. The insert that
                // belongs here was commented out, so the location was silently dropped and
                // could never reach the picking list. Create the row with no stock, so
                // saving a location records the location and nothing else; the first goods
                // receipt then updates beholdning on this same row.
                $qtxt = "insert into lagerstatus (vare_id,lager,variant_id,beholdning,lok1) ";
                $qtxt .= "values ('$id','$warehouseNumber','0','0','$stockLocation')";
                db_modify($qtxt, __FILE__ . " linje " . __LINE__);
            }
        }
    }

    ######### varianter #########
/*
    $variant=NULL;
    for ($x=0;$x<=count($varianter_id);$x++) {
    if (isset($vare_varianter[$x]) && $vare_varianter[$x]) {
                ($variant)?$variant.=chr(9).$varianter_id[$x]:$variant=$varianter_id[$x];
        }
    }
    if (!$variant) { Do not enable, please!
        db_modify("update batch_kob set variant_id='0' where vare_id='$id' and variant_id!='0'",__FILE__ . " linje " . __LINE__);
        db_modify("update batch_salg set variant_id='0' where vare_id='$id' and variant_id!='0'",__FILE__ . " linje " . __LINE__);
        db_modify("update lagerstatus set variant_id='0' where vare_id='$id' and variant_id!='0'",__FILE__ . " linje " . __LINE__);
    }
*/
    for ($x = 0; $x < count($variant_vare_id); $x++) {
        if (!isset($variantVarerQty[$x])) {
            $variantVarerQty[$x] = array();
        }
        foreach ($warehouseNames as $l => $warehouseName) {
            if (!isset($variantVarerQty[$x][$l])) {
                continue;
            }
            $variantVarerQty[$x][$l] = (float)usdecimal($variantVarerQty[$x][$l], 2);
            if ($variant_vare_stregkode[$x]) {
                $qtxt = "select vare_id from variant_varer where variant_stregkode='$variant_vare_stregkode[$x]' and id !='$variant_vare_id[$x]'";
                if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
                    $qtxt = "select varenr,beskrivelse from varer where id = '$r[vare_id]'";
                    $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
                    alert("Stregkode allerede er brugt i varenr: $r[varenr] $r[beskrivelse]");
                } else {
                    $qtxt = "update variant_varer set variant_stregkode='$variant_vare_stregkode[$x]' where id='$variant_vare_id[$x]'";
                    db_modify($qtxt, __FILE__ . " linje " . __LINE__);
                }
            } else
                alert('Stregkode må ikke slettes');
            $qtxt = "select id,beholdning from lagerstatus where vare_id='$id' and variant_id='$variant_vare_id[$x]' and lager='$l'";
            $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
            transaktion('begin');
            $lager = $l;
            $shopSync = lagerreguler($id, $variantVarerQty[$x][$l], $kostpris[0], $lager, date('Y-m-d'), $variant_vare_id[$x]);
            transaktion('commit');
            # SST-876: the variant quantity is saved; this only records that a shop refused it.
            if (shopSyncFailed($shopSync)) {
                error_log("saldi: shop stock sync failed for variant $variant_vare_id[$x] of vare_id $id");
                $shopSyncFailed = true;
            }
        }
    }
    // When processing the form submission:
    if (isset($_POST['var_type']) && isset($_POST['var_type_stregk'])) {
        // Initialize empty array to store selected variant types
        $selected_types = array();

        // Process each variant type selection
        for ($x = 0; $x < count($_POST['var_type']); $x++) {
            // Only include non-empty selections
            if (!empty($_POST['var_type'][$x])) {
                $selected_types[] = $_POST['var_type'][$x];
            }
        }

        // Create tab-separated string of selected variant types
        $ny_variant_type = implode(chr(9), $selected_types);

        // Get the barcode
        $var_type_stregk = $_POST['var_type_stregk'];

        // Only proceed if we have at least one variant type selected and a barcode
        if (!empty($ny_variant_type) && !empty($var_type_stregk)) {
            // Check if this variant or barcode already exists
            $qtxt = "select id from variant_varer where vare_id='$id' and (variant_type='$ny_variant_type' or variant_stregkode='$var_type_stregk')";
            if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
                alert("stregkode $var_type_stregk eller variant allerde allerede i brug.");
            } else {
                // Set initial inventory for this variant
                ($variantsum) ? $var_type_beh = 0 : $var_type_beh = $beholdning * 1;

                // Insert the new variant
                $qtxt = "insert into variant_varer(vare_id,variant_type,variant_stregkode,variant_beholdning) values ('$id','$ny_variant_type','$var_type_stregk','0')";
                db_modify($qtxt, __FILE__ . " linje " . __LINE__);

                // Get the newly created variant ID
                $qtxt = "select id from variant_varer where vare_id='$id' and variant_type='$ny_variant_type' and variant_stregkode = '$var_type_stregk'";
                $r = db_fetch_array($q = db_select($qtxt, __FILE__ . " linje " . __LINE__));
                $ny_variant_id = $r['id'];

                // Initialize inventory status for this variant
                $qtxt = "insert into lagerstatus (vare_id,variant_id,lager,beholdning) values ('$id','$ny_variant_id','1','0')";
                db_modify($qtxt, __FILE__ . " linje " . __LINE__);
            }
        } else if (!empty($var_type_stregk)) {
            alert("Vælg mindst én variant type.");
        }
    }


    if (($publ_pre || $publiceret) && $shopurl) {
        $kategorier = explode(chr(9), $kategori);
        $shop_kat_id = '';
        for ($x = 0; $x < count($kategorier); $x++) {
            if ($kategorier[$x] && $r = db_fetch_array($q = db_select("select box3 from grupper where id='$kategorier[$x]'", __FILE__ . " linje " . __LINE__))) {
                ($shop_kat_id) ? $shop_kat_id .= chr(9) . $r['box3'] : $shop_kat_id = $r['box3'];
            }
        }
    }
    ######### Følgevarer #########
    if ($folgevarenr) {
        $r = db_fetch_array(db_select("select id from varer where varenr = '$folgevarenr'", __FILE__ . " linje " . __LINE__));
        if ($r['id'])
            $folgevare = $r['id'] * 1;
        elseif (substr($folgevarenr, 0, 4) == 'MENU') {
            $folgevare = substr($folgevarenr, 4) * -1;
        } else
            print "<BODY onLoad=\"javascript:alert('Varenummer $folgevarenr eksisterer ikke!')\">";
    }
    /* 20220215 Is this used for anything???
        if ($rabatgruppe) {
            $r=db_fetch_array(db_select("select * from grupper where art='VRG' and kodenr = '$rabatgruppe'",__FILE__ . " linje " . __LINE__));
            $m_type=$r['box1'];
            $m_rabat_array=explode(";",$r['box2']);
            $m_antal_array=explode(";",$r['box3']);     
        }
    */
    if ($ny_gruppe && $ny_gruppe != $gruppe) {
        $r = db_fetch_array(db_select("select box8 from grupper where art='VG' and kodenr = '$ny_gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
        $tmp1 = ($r['box8']);
        $r = db_fetch_array(db_select("select box8 from grupper where art='VG' and kodenr = '$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
        $tmp2 = ($r['box8']);
        if ($tmp1 == 'on' && $tmp1 != $tmp2) {
            $r = db_fetch_array(db_select("select sum(antal) as antal from batch_kob where vare_id='$id'", __FILE__ . " linje " . __LINE__));
            $ny_beholdning = $r['antal'] * 1;
            $r = db_fetch_array(db_select("select sum(antal) as antal from batch_salg where vare_id='$id'", __FILE__ . " linje " . __LINE__));
            $ny_beholdning = $ny_beholdning - $r['antal'];
            db_modify("update varer set beholdning='$ny_beholdning' where id = '$id'", __FILE__ . " linje " . __LINE__);
            $beholdning = $ny_beholdning;
        } elseif ($tmp1 != 'on') {
            $r = db_fetch_array(db_select("select box12 from grupper where art = 'POS' and kodenr = '2'", __FILE__ . " linje " . __LINE__));
            if (trim($r['box12'])) {
                db_modify("update varer set beholdning='0' where id = '$id'", __FILE__ . " linje " . __LINE__);
                $beholdning = 0;
                $ny_beholdning = 0;
            }
        } else
            db_modify("update varer set beholdning='0' where id = '$id'", __FILE__ . " linje " . __LINE__);
        db_modify("update varer set gruppe = '$ny_gruppe' where id = '$id'", __FILE__ . " linje " . __LINE__);
        $gruppe = $ny_gruppe;
    }

    ######### Moms #########
/*
    if ($provisionPercentage >= 0) {
        $kostpris[0] = calculateCost($kostpris[0], $salgspris, $provisionPercentage);
    }
*/
    $incl_moms = $vatOnItemCard = 0;
    $qtxt = "select var_value from settings where var_name = 'vatOnItemCard' and var_grp = 'items'";
    if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
        $vatOnItemCard = $r['var_value'];
    if ($vatOnItemCard) {
        $incl_moms = vatPercent($gruppe);
        $salgspris *= 100 / (100 + $incl_moms);
        $salgspris2 *= 100 / (100 + $incl_moms);
        if ($specialType != 'percent')
            $special_price *= 100 / (100 + $incl_moms);
    }

    # Genererer tekststrenge med maengderabatter - decimaltaltal rettes til "us" og felter med antal "0" fjernes.
    for ($x = 0; $x < count($m_rabat_array); $x++) {
        if (!isset($m_rabat_array[$x]))
            $m_rabat_array[$x] = 0;
        if (!isset($m_antal_array[$x]))
            $m_antal_array[$x] = 0;
        $tmp1 = usdecimal($m_rabat_array[$x], 8) * 1;
        $tmp2 = usdecimal($m_antal_array[$x], 8) * 1;
        if ($incl_moms && $m_type != "percent")
            $tmp1 *= 100 / (100 + $incl_moms);

        if ($tmp1 && $tmp2) {
            if ($m_antal) {
                $m_rabat = $m_rabat . ";" . $tmp1;
                $m_antal = $m_antal . ";" . $tmp2;
            } else {
                $m_rabat = $tmp1;
                $m_antal = $tmp2;
            }
        }
    }
    if ($prisgruppe) {
        $r = db_fetch_array(db_select("select * from grupper where art='VPG' and kodenr = '$prisgruppe'", __FILE__ . " linje " . __LINE__));
        if ($r['box1'])
            $kostpris[0] = (float) $r['box1'];
        if ($r['box2'])
            $salgspris = (float) $r['box2'];
        if ($r['box3'])
            $retail_price = (float) $r['box3'];
        if ($r['box4'])
            $tier_price = (float) $r['box4'];
    }
    ######## Styklister ->
    $delvare = if_isset($_POST, NULL, 'delvare');
    $samlevare = if_isset($_POST, NULL, 'samlevare');
    $fokus = if_isset($_POST, NULL, 'fokus');
    $be_af_ant = if_isset($_POST, array(), 'be_af_ant');
    $be_af_id = if_isset($_POST, array(), 'be_af_id');
    $ant_be_af = if_isset($_POST, 0, 'ant_be_af');
    $indg_i_id = if_isset($_POST, array(), 'indg_i_id');
    $indg_i_ant = if_isset($_POST, array(), 'indg_i_ant');
    $ant_indg_i = if_isset($_POST, 0, 'ant_indg_i');
    $indg_i_pos = if_isset($_POST, array(), 'indg_i_pos');
    $be_af_pos = if_isset($_POST, array(), 'be_af_pos');
    $be_af_vare_id = if_isset($_POST, array(), 'be_af_vare_id');
    $be_af_vnr = if_isset($_POST, array(), 'be_af_vnr');
    $be_af_beskrivelse = if_isset($_POST, array(), 'be_af_beskrivelse');


    #   if ($deleteItem=='Slet') {
#       db_modify("delete from varer where id = $id",__FILE__ . " linje " . __LINE__);
#       db_modify("delete from shop_varer where saldi_id = $id",__FILE__ . " linje " . __LINE__);
#       transaktion ('commit');
#       print "<meta http-equiv=\"refresh\" content=\"0;URL=varer.php\">";
#   }   else {
    if (($salgspris == 0) && ($salgspris2 > 0) && ($forhold > 0))
        $salgspris = $salgspris2 * $forhold;
    if ($salgspris >= 100000000000) {
        print tekstboks("Salgspris " . dkdecimal($salgspris, 2) . " for høj - nulstillet");
        $salgspris = 0;
    }
    for ($x = 1; $x <= $lev_antal; $x++) {
        if (($lev_pos[$x] != "-") && ($lev_pos[$x])) {
            $lev_pos[$x] = $lev_pos[$x] * 1;
            if (($kostpris[$x] == 0) && ($kostpris2[$x] > 0) && ($forhold > 0))
                $kostpris[$x] = $kostpris2[$x] * $forhold;
            $kostpris[$x] = usdecimal($kostpris[$x], 2);
            $lev_varenr[$x] = db_escape_string(trim($lev_varenr[$x]));
            db_modify("update vare_lev set posnr = $lev_pos[$x], lev_varenr = '$lev_varenr[$x]', kostpris = '$kostpris[$x]' where id = '$vare_lev_id[$x]'", __FILE__ . " linje " . __LINE__);
        } elseif (!$lev_pos[$x]) {
            print "<BODY onLoad=\"javascript:alert('Hint! Du skal s&aelig;tte et - (minus) som pos nr for at slette en leverand&oslash;r!')\">";
        } else
            db_modify("delete from vare_lev where id = '$vare_lev_id[$x]'", __FILE__ . " linje " . __LINE__);
    }
    for ($x = 1; $x <= $vare_sprogantal; $x++) {
        $tmp = db_escape_string($beskrivelse[$x]);
        $qtxt = '';
        if ($vare_tekst_id[$x])
            $qtxt = "update varetekster set tekst='$tmp' where id='$vare_tekst_id[$x]'";
        elseif ($id && $vare_sprog_id[$x] && $tmp) {
            $qtxt = "insert into varetekster(vare_id,sprog_id,tekst) values ('$id','$vare_sprog_id[$x]','$tmp')";
        }
        if ($qtxt)
            db_modify($qtxt, __FILE__ . " linje " . __LINE__);
    }

    if (!$min_lager) {
        $query = db_select("SELECT var_value FROM settings WHERE var_name = 'min_beholdning' AND var_grp = 'productOptions'", __FILE__ . " linje " . __LINE__);
        if (db_num_rows($query) > 0) {
            $r = db_fetch_array($query);
            $min_lager = (int) $r["var_value"];
        } else {
            $min_lager = 0;
        }
    } else {
        $min_lager = usdecimal($min_lager, 2);
    }
    if (!$max_lager)
        $max_lager = '0';
    else
        $max_lager = usdecimal($max_lager, 2);
    if (!$volume_lager)
        $volume_lager = '0';
    else
        $volume_lager = usdecimal($volume_lager, 2);

    if (!$lukket)
        $lukket = '0';
    else
        $lukket = '1';
    if (count($indg_i_ant) && strlen(trim($indg_i_ant[0])) > 1) {
        list($x) = explode(':', $indg_i_ant[0]);
        #           $fejl=cirkeltjek($x, 'vare_id');
    }
    if (isset($be_af_ant[0]) && strlen(trim($be_af_ant[0])) > 1) {
        list($x) = explode(':', $be_af_ant[0]);
    }
    if (!$fejl) {
        if (($samlevare != 'on') && ($ant_be_af > 0)) {
            print "Du skal s&aelig;tte antal til 0 p&aring; samtlige varer som denne vare best&aring;r af, f&oslash;r du fjerner fluebenet i \"samlevare\"!<br>";
            $samlevare = 'on';
        }
        if (!$betalingsdage) {
            $betalingsdage = 0;
        }
        if ($id == 0) {
            if (strpos($varenr, "'")) {
                $alerttxt = "Ikke tilladt tegn i varenummer: Apostrof fjernet";
                alert("$alerttxt");
                $varenr = str_replace("'", "", $varenr);
            }
            $query = db_select("select id from varer where lower(varenr) = '" . strtolower($varenr) . "' or  upper(varenr) = '" . strtoupper($varenr) . "'", __FILE__ . " linje " . __LINE__);
            $row = db_fetch_array($query);
            if ($row['id']) {
                print "<meta http-equiv='refresh' content='0;URL=varekort.php?{$productNavigationQuery}id=$row[id]'>";
                exit;
            } elseif ($varenr) {
                $query = db_select("SELECT var_value FROM settings WHERE var_name = 'min_beholdning' AND var_grp = 'productOptions'", __FILE__ . " linje " . __LINE__);
                if (db_num_rows($query) > 0) {
                    $r = db_fetch_array($query);
                    $minBeholdning = (int) $r["var_value"];
                    db_modify("insert into varer (varenr,lukket,salgspris,kostpris,min_lager) values ('$varenr','0','0','0',$minBeholdning)", __FILE__ . " linje " . __LINE__);
                } else {
                    db_modify("insert into varer (varenr,lukket,salgspris,kostpris) values ('$varenr','0','0','0')", __FILE__ . " linje " . __LINE__);
                }
                $query = db_select("select id from varer where varenr = '$varenr'", __FILE__ . " linje " . __LINE__);
                $row = db_fetch_array($query);
                $id = $row['id'];
                if ($vare_lev_id) {
                    db_modify("insert into vare_lev (lev_id, vare_id, posnr) values ($vare_lev_id, $id, 1)", __FILE__ . " linje " . __LINE__);
                }
                $qtxt = "select id,var_value from settings where var_name = 'defaultCommission' and var_grp = 'items'";
                if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
                    $provision = $r['var_value'];
                    $kostpris[0] = 1 - $provision / 100;
                    $qtxt = "update varer set kostpris = '$kostpris[0]', provision = '$provision' where id = '$id'";
                    db_modify($qtxt, __FILE__ . " linje " . __LINE__);
                }
            } else
                print "<BODY onLoad=\"javascript:alert('Skriv et varenummer i feltet og pr&oslash;v igen!')\">";
        } elseif ($id > 0) {
            // The saved vejl. pris before this save (locked), so the sets get the real change once, also when an old form is saved again
            $r = db_fetch_array(db_select("select kostpris, retail_price from varer where id = '$id' for update", __FILE__ . " linje " . __LINE__));
            $costBeforeSave = (float) $r['kostpris'];
            $retailBeforeSave = (float) $r['retail_price'];
            if (!$leverandor)
                $leverandor = '0';
            if ($stregkode) {
                if ($r = db_fetch_array(db_select("select varenr,beskrivelse from varer where stregkode='$stregkode' and id !='$id'", __FILE__ . " linje " . __LINE__))) {
                    print "<BODY onLoad=\"javascript:alert('Varenr: $r[varenr] | $r[beskrivelse] har samme stregkode')\">";
                    $stregkode = '';
                }
            }
            if ($indhold != round($indhold, 0)) { # 
                $tmp = $indhold;
                db_modify("update varer set indhold='$tmp' where id = '$id'", __FILE__ . " linje " . __LINE__);
                $r = db_fetch_array(db_select("select indhold from varer where id='$id'", __FILE__ . " linje " . __LINE__));
                if ($r['indhold'] != $indhold) {
                    db_modify("ALTER TABLE varer ALTER COLUMN indhold TYPE numeric(15,3)", __FILE__ . " linje " . __LINE__);
                }
            }
            if ($special_from_time) {
                list($t, $m) = explode(":", $special_from_time);
                $t *= 1;
                $t *= 1;
                if ($t > 23)
                    $t = 23;
                if ($m > 59)
                    $m = 59;
                $special_from_time = $t . ":" . $m . ":00";
                list($t, $m) = explode(":", $special_to_time);
                $t *= 1;
                $t *= 1;
                if ($t > 23)
                    $t = 23;
                if ($m > 59)
                    $m = 59;
                if ($m < 59)
                    $s = '00';
                else
                    $s = 59;
                $special_to_time = $t . ":" . $m . ":" . $s;
            } else {
                $special_from_time = "00:00:00";
                $special_to_time = "00:00:00";
            }
            $provision = 0;
            if ($commissionItem) {
                if ($kostpris[0] && $salgspris) {
                    $qtxt = "select kostpris from varer where id = '$id'";
                    if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
                        $oldCost = $r['kostpris'];
                } elseif ($salgspris) {
                    $qtxt = "select salgspris from varer where id = '$id'";
                    if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
                        $oldPrice = $r['salgspris'];
                }
                if (isset($_POST['provision']))
                    $newProvision = usdecimal($_POST['provision']);
                $qtxt = "select provision from varer where id = '$id'";
                if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
                    $provision = $r['provision'];
                if ($salgspris == 0 && $kostpris[0] > 0 && $kostpris[0] < 1) {
                    $tmp = 100 * (1 - $kostpris[0]);
                    $provision = 100 * (1 - $kostpris[0]);
                } elseif ($salgspris > 0 && $provision && $oldPrice == 0 && $kostpris[0] == 0) {
                    $kostpris[0] = $salgspris - ($salgspris * $provision / 100);
                } elseif ($salgspris > 0 && ($kostpris[0] != $oldCost || !$provision)) {
                    $provision = 100 - $kostpris[0] * 100 / $salgspris;
                } elseif ($salgspris > 0 && $newProvision != $provision) { #20210401
                    $kostpris[0] = $salgspris - ($salgspris * $newProvision / 100);
                    $provision = $newProvision;
                } elseif ($salgspris > 0 && $provision > 0 && $kostpris[0]) { #20210401
                    $kostpris[0] = $salgspris - ($salgspris * $provision / 100);
                    #                   $provision=0;
                } elseif ($salgspris > 0 && $newProvision != $provision) { #20210401
                    $kostpris[0] = $salgspris - ($salgspris * $newProvision / 100);
                    $provision = $newProvision;
                } else {
                    $alertxt = "For kommissionsvarer skal kostprisen udgøre den del af salgsprisen den tilfalder ejeren.\\n";
                    $alertxt .= "F.eks. ved 15% i provision skal kostprisen være 0,85, når salgspris er sat til 0";
                    #                   alert ($alertxt);
                }
                if (!is_numeric($provision))
                    $provision = 0;
                $provision = afrund($provision, 0);
            }
            /*
                        if ($salgspris_multiplier > 0) {
                            $salgspris = $kostpris[0]*100/$salgspris_multiplier;
                        }
                        if ($tier_price_multiplier > 0) {
                            $tier_price = $kostpris[0]*100/$tier_price_multiplier;
                        }
            */
            $qtxt = "update varer set stregkode='$stregkode',enhed='$enhed',enhed2='$enhed2',indhold='$indhold',";
            $qtxt .= "forhold='$forhold',salgspris = '$salgspris',kostpris = '$kostpris[0]',";
            $qtxt .= "provisionsfri = '$provisionsfri',gruppe = '$gruppe',prisgruppe = '$prisgruppe',";
            $qtxt .= "tilbudgruppe = '$tilbudgruppe',rabatgruppe = '$rabatgruppe',serienr = '$serienr',";
            $qtxt .= "lukket = '$lukket',notes = '$notes', notesinternal='$notesInternal',samlevare='$samlevare',";
            $qtxt .= "min_lager='$min_lager',max_lager='$max_lager',trademark='$trademark',";
            $qtxt .= "retail_price='$retail_price',volume_lager='$volume_lager',special_price='$special_price',";
            $qtxt .= "tier_price='$tier_price',specialtype='$specialType',special_from_date='$special_from_date',";
            $qtxt .= "special_to_date='$special_to_date',special_from_time='$special_from_time',";
            $qtxt .= "special_to_time='$special_to_time',colli='$colli',outer_colli='$outer_colli', colli_webfragt='$colli_webfragt',";
            $qtxt .= "open_colli_price='$open_colli_price',outer_colli_price='$outer_colli_price',";
            $qtxt .= "campaign_cost='$campaign_cost',location='$location',folgevare='$folgevare',montage='$montage',";
            $qtxt .= "demontage='$demontage',m_type='$m_type',m_antal='$m_antal',m_rabat='$m_rabat',";
            $qtxt .= "dvrg='$dvrg_nr[0]',kategori='$kategori',varianter='$variant',publiceret='$publiceret',";
            $qtxt .= "operation='$operation',netweight='$netWeight',grossweight='$grossWeight',";
            $qtxt .= "netweightunit='$netWeightUnit',grossweightUnit='$grossWeightUnit',length='$length',";
            $qtxt .= "width='$width',height='$height',on_price_list='" . (($on_price_list == 1) ? "1" : "0") . "',";// 20221004
            $qtxt .= "tier_price_method='$tier_price_method',tier_price_rounding='$tier_price_rounding',";// 20221004
            $qtxt .= "tier_price_multiplier='$tier_price_multiplier',salgspris_method='$salgspris_method',";// 20221004
            $qtxt .= "salgspris_rounding='$salgspris_rounding',salgspris_multiplier='$salgspris_multiplier',";// 20221004
            $qtxt .= "retail_price_method='$retail_price_method',retail_price_rounding='$retail_price_rounding',";// 20221004
            $qtxt .= "retail_price_multiplier='$retail_price_multiplier',provision='$provision',";// 20221004
            if ($expirySectionPosted) {
                $qtxt .= "has_due_date=$has_due_date,";
                $qtxt .= "default_shelf_life_days=" . ($default_shelf_life_days !== null ? "'$default_shelf_life_days'" : "NULL") . ",";
            }
            if ($oversellColumn) {
                $qtxt .= "oversalg='$oversalg',";
            }
            $qtxt .= "note_on_orderline=" . ($note_on_orderline ? 'true' : 'false');
            $qtxt .= " where id = '$id'";

         $saved  =  db_modify($qtxt, __FILE__ . " linje " . __LINE__);
            if ($submit == 'copy') {
                $copyItemNo = "kopi_af_$varenr";
                $r = db_fetch_array(db_select("select id from varer where varenr='$copyItemNo'", __FILE__ . " linje " . __LINE__));
                if ($r['id'])
                    alert("ret varenr på kopi af `$varenr` først");
                else {
                   $query = db_select("SELECT string_agg(column_name, ', ') AS all_columns, 
                    string_agg(column_name, ', ') AS dest_columns,
                    string_agg(CASE WHEN column_name = 'varenr' THEN 'varenr || ''_copy''' ELSE column_name END, ', ') AS source_columns
                    FROM information_schema.columns 
                    WHERE table_name = 'varer' AND column_name != 'id'", __FILE__ . " linje " . __LINE__);
                    $row = db_fetch_array($query);
                    $dest_columns = $row['dest_columns'];
                    $source_columns = $row['source_columns'];
                    $copyNr = $varenr . "_copy";
                    // Next, build the INSERT query
                    $qtxt = "INSERT INTO varer ($dest_columns) SELECT $source_columns FROM varer WHERE id = $id";
                    db_modify($qtxt, __FILE__ . " linje " . __LINE__);
                    $r = db_fetch_array(db_select("select id from varer where varenr='$copyNr'", __FILE__ . " linje " . __LINE__));
                    $copyId = $r['id'];

                    $query = db_select("SELECT string_agg(column_name, ', ') AS all_columns, 
                    string_agg(CASE WHEN column_name = 'vare_id' THEN 'vare_id' ELSE column_name END, ', ') AS dest_columns,
                    string_agg(CASE WHEN column_name = 'vare_id' THEN '$copyId' ELSE column_name END, ', ') AS source_columns
                    FROM information_schema.columns 
                    WHERE table_name = 'vare_lev' AND column_name != 'id'", __FILE__ . " linje " . __LINE__);

                    $row = db_fetch_array($query);
                    $dest_columns = $row['dest_columns'];
                    $source_columns = $row['source_columns'];

                    // Next, build the INSERT query using those columns
                    $qtxt = "INSERT INTO vare_lev ($dest_columns) SELECT $source_columns FROM vare_lev WHERE vare_id = $id";

                    // Execute the INSERT query
                     db_modify($qtxt, __FILE__ . " linje " . __LINE__);

                    if ($samlevare == "on"){
                        $query = db_select("SELECT string_agg(column_name, ', ') AS all_columns, 
                        string_agg(CASE WHEN column_name = 'indgaar_i' THEN 'indgaar_i' ELSE column_name END, ', ') AS dest_columns,
                        string_agg(CASE WHEN column_name = 'indgaar_i' THEN '$copyId' ELSE column_name END, ', ') AS source_columns
                        FROM information_schema.columns 
                        WHERE table_name = 'styklister' AND column_name != 'id'", __FILE__ . " linje " . __LINE__);

                        $row = db_fetch_array($query);
                        $dest_columns = $row['dest_columns'];
                        $source_columns = $row['source_columns'];

                        // Next, build the INSERT query using those columns
                        $qtxt = "INSERT INTO styklister ($dest_columns) SELECT $source_columns FROM styklister WHERE indgaar_i = $id";

                        // Execute the INSERT query
                        db_modify($qtxt, __FILE__ . " linje " . __LINE__);
                    }
                }
            }
            $dd = date("Y-m-d");
            /*
            $qtxt="select id,kostpris,transdate from kostpriser where vare_id='$id' order by transdate desc limit 1";
            $r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
            $qtxt=NULL;
            if ($r['transdate'] != $dd && $r['kostpris'] != $kostpris[0]) {
                $qtxt="insert into kostpriser (vare_id,kostpris,transdate) values ('$id','$kostpris[0]','$dd')";
            } elseif ($r['transdate'] == $dd && $r['kostpris'] != $kostpris[0]) {
                $qtxt="update kostpriser set kostpris=$kostpris[0] where id = '$r[id]'";
            }
            */
            if ($kostpris[0]) {
                include_once('../lager/productsIncludes/updateProductPrice.php');
                updateProductPrice($id, $kostpris[0], $dd);
            }
            if (($operation) && ($r = db_fetch_array(db_select("select varenr from varer where operation = '$operation' and id !=$id", __FILE__ . " linje " . __LINE__)))) {
                print "<BODY onLoad=\"javascript:alert('Operationsnr: $operation er i brug af $r[varenr]! Operationsnr ikke &aelig;ndret')\">";
            } elseif ($operation) {
                $r = db_fetch_array(db_select("select box10 from grupper where art='VG' and kodenr = '$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
                if ($r['box10'] != 'on')
                    $operation = 0;
                db_modify("update varer set operation = '$operation' where id = '$id'", __FILE__ . " linje " . __LINE__);
            }

            ######################################## Stykliste ############################################
            if ($samlevare == 'on' && $ant_be_af > 0) {
                for ($x = 1; $x <= $ant_be_af; $x++) {
                    $be_af_ant[$x] = usdecimal($be_af_ant[$x], 2);
                    if ($be_af_pos[$x] == "-")
                        $be_af_ant[$x] = 0;
                    if (($be_af_ant[$x] > 0) && ($be_af_pos[$x])) {
                        $be_af_pos[$x] = round($be_af_pos[$x]);
                        $qtxt = "update styklister set antal = $be_af_ant[$x], posnr = $be_af_pos[$x] where id = '$be_af_id[$x]'";
                    db_modify($qtxt, __FILE__ . " linje " . __LINE__);
                    } else {
                        db_modify("delete from styklister where id = '$be_af_id[$x]'", __FILE__ . " linje " . __LINE__);
                    }
                }
                if (($be_af_vnr[0]) || ($be_af_beskrivelse[0])) {
                    $be_af_pos[0] = round($be_af_pos[0]);
                    if (($be_af_vnr[0]) && ($be_af_beskrivelse[0]))
                        $query = db_select("select id from varer where varenr = '$be_af_vnr[0]' or beskrivelse = '$be_af_beskrivelse[0]'", __FILE__ . " linje " . __LINE__);
                    elseif ($be_af_vnr[0])
                        $query = db_select("select id from varer where varenr = '$be_af_vnr[0]'", __FILE__ . " linje " . __LINE__);
                    elseif ($be_af_beskrivelse[0])
                        $query = db_select("select id from varer where beskrivelse = '$be_af_beskrivelse[0]'", __FILE__ . " linje " . __LINE__);
                    if ($row = db_fetch_array($query)) {
                        if (($row['id'] == $id) || (in_array($row['id'], $be_af_vare_id))) {
                        } elseif (cirkeltjek($row['id']) == 0) {
                            db_modify("insert into styklister (vare_id, indgaar_i, antal, posnr) values ('$row[id]', '$id', '1', '$be_af_pos[0]')", __FILE__ . " linje " . __LINE__);
                            db_modify("update varer set delvare =  'on' where id = '$row[id]'", __FILE__ . " linje " . __LINE__);
                        }
                    } elseif (($be_af_vnr[0]) && ($be_af_beskrivelse[0])) {
                        if (!strpos($be_af_vnr[0], "*"))
                            $be_af_vnr[0] = "*" . $be_af_vnr[0] . "*";
                        if (!strpos($be_af_beskrivelse[0], "*"))
                            $be_af_beskrivelse[0] = "*" . $be_af_beskrivelse[0] . "*";
                        $fokus = "varenr";
                        $find = "'" . $be_af_vnr[0] . "' and beskrivelse like '" . $be_af_beskrivelse[0] . "'";
                    } elseif ($be_af_vnr[0]) {
                        if (!strpos($be_af_vnr[0], "*"))
                            $be_af_vnr[0] = "*" . $be_af_vnr[0] . "*";
                        $fokus = "varenr";
                        $find = "'" . $be_af_vnr[0] . "'";
                    } else {
                        if (!strpos($be_af_beskrivelse[0], "*"))
                            $be_af_beskrivelse[0] = "*" . $be_af_beskrivelse[0] . "*";
                        $fokus = "beskrivelse0";
                        $find = "'" . $be_af_beskrivelse[0] . "'";
                    }
                }
                $kostpris[0] = (float) stykliste($id, 0, '');
                db_modify("update varer set kostpris = '$kostpris[0]' where id = '$id'", __FILE__ . " linje " . __LINE__);
                // A set without a vejl. pris gets the sum of its parts' vejl. pris. A price typed by the user is kept.
                if ((float) $retail_price == 0) {
                    $qtxt = "select coalesce(sum(v.retail_price * s.antal), 0) as retail from styklister s ";
                    $qtxt .= "join varer v on v.id = s.vare_id where s.indgaar_i = '$id'";
                    $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
                    $setRetail = round((float) $r['retail'], 3);
                    if ($setRetail > 0) {
                        $retail_price = $setRetail;
                        db_modify("update varer set retail_price = '$setRetail' where id = '$id'", __FILE__ . " linje " . __LINE__);
                    }
                }
            }
            // Sets this item is part of follow its new prices: cost is recalculated from the parts,
            // vejl. pris gets the change. Runs after the item's own prices are saved.
            if ($id) {
                $r = db_fetch_array(db_select("select kostpris, retail_price from varer where id = '$id'", __FILE__ . " linje " . __LINE__));
                $retailDiff = (float) $r['retail_price'] - $retailBeforeSave;
                if ((float) $r['kostpris'] != $costBeforeSave || $retailDiff != 0) { // a save without a price change leaves the sets alone
                    include_once(__DIR__ . '/productCardIncludes/updateParentPrice.php');
                    updateParentPrice($id, 0, $retailDiff);
                }
            }
            /*
                        if ($delvare=='on') {
                            for ($x=1; $x<=$ant_indg_i; $x++)   {
                                if ($indg_i_ant[$x]>0) {
                                #   $indg_i_ant[$x]=round($indg_i_ant[$x]);
                                    db_modify("update styklister set antal = $indg_i_ant[$x] where id = '$indg_i_id[$x]'",__FILE__ . " linje " . __LINE__);
                                }
                                else {db_modify("delete from styklister where id = '$indg_i_id[$x]'",__FILE__ . " linje " . __LINE__);}
                            }
                            if (strlen(trim($indg_i_ant[0]))>1) {
                                list ($x) = explode(':',$indg_i_ant[0]);
                                $x=trim($x);
                                $query = db_select("select id from varer where varenr = '$x'",__FILE__ . " linje " . __LINE__);
                                $row = db_fetch_array($query);
                                db_modify("insert into styklister (vare_id, indgaar_i, antal) values ($id, $row[id], 1)",__FILE__ . " linje " . __LINE__);
                                db_modify("update varer set samlevare='on' where id = $row[id]",__FILE__ . " linje " . __LINE__);
                            }
                        }
            */
            #############################################################################################
        }
        $leverandor = trim($leverandor);
        if ($leverandor) {
            $query = db_select("select id from adresser where kontonr='$leverandor' and art = 'K'", __FILE__ . " linje " . __LINE__);
            if ($row = db_fetch_array($query)) {
              db_modify("insert into vare_lev (lev_id, vare_id) values ('$row[id]', '$id')", __FILE__ . " linje " . __LINE__);
            }
        }
    }
    #   }
    // alert for saved product is disabled
/*     if ($saved) {
        echo "<script>alert('" . $_SESSION['product_success'] . "');</script>";
        $saved = false;
    } */
    
} elseif ($id && isset($_POST['ChangeDescription']) && $_POST['ChangeDescription'] == 'Ja') {
    $newDecsription = db_escape_string($_POST['newDecsription']);
    $qtxt = "update varer set beskrivelse='$newDecsription' where id='$id'";
  db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}
foreach ($warehouseNames as $x => $warehouseName) {
    if (isset($ny_lagerbeh[$x])) {
        $ny_beholdning += $ny_lagerbeh[$x];
    }
}
if ($confirmStockChange && !$changeStock && $ny_beholdning != $beholdning) {
    include("productCardIncludes/confirmStockChange.php");
}
if ($stockItem) {
    foreach ($warehouseNames as $x => $warehouseName) {
        if (!isset($ny_lagerbeh[$x], $lagerbeh[$x])) {
            continue;
        }
        if ($ny_lagerbeh[$x] != $lagerbeh[$x]) {
            if ($samlevare) {
                # SST-876: this path leaves for vareproduktion.php and exits, so the check at
                # the end of the block is never reached. A refusal recorded while the variants
                # were saved further up would otherwise only reach the log. Printed before the
                # refresh below, which is what makes the browser run it first.
                if (!empty($shopSyncFailed)) {
                    error_log("saldi: shop stock sync failed when saving vare_id $id");
                    shopSyncAlert((string)$varenr, $sprog_id);
                }
                print "<meta http-equiv=\"refresh\" content=\"0;URL=vareproduktion.php?id=$id&antal=1&lager=$x&ny_beholdning=$ny_lagerbeh[$x]&samlevare=$samlevare\">";
                exit;
            } elseif (!count($variant_vare_id)) { #20210208
                $shopSync = lagerreguler($id, $ny_lagerbeh[$x], $kostpris[0], $x, date("Y-m-d"), '0');
                if (shopSyncFailed($shopSync)) {
                    $shopSyncFailed = true;
                }
            }
        } elseif ($api_fil && !count($variant_vare_id) && $x == array_key_last($warehouseNames)) { #20170210 - fixed typo
            $shopSync = sync_shop_vare($id, 0, $x); // 20220203 outcommented lines above
            if (shopSyncFailed($shopSync)) {
                $shopSyncFailed = true;
            }
        }
    }
    # SST-876: the item is saved either way - this only reports that a shop would not take the
    # new figure, so a refusal is not mistaken for a successful publish.
    if (!empty($shopSyncFailed)) {
        error_log("saldi: shop stock sync failed when saving vare_id $id");
        shopSyncAlert((string)$varenr, $sprog_id);
    }
} else {
    sync_shop_price($id);
}

if (!$returside) {
    $returside = $productNavigationQuery !== '' ? "../includes/luk.php?popup=1" : "varer.php";
}
$tekst = findtekst('154|Dine ændringer er ikke blevet gemt! Tryk OK for at forlade siden uden at gemme.', $sprog_id);

if ($begin)
    transaktion('commit');
if ($id && ($begin || ($_POST['ChangeDescription'] ?? '') === 'Ja')) {
    // before the lookups and the rename dialog, which exit; the 30 s let the description written below land first
    include_once(__DIR__ . '/../includes/shopify/services/catalogue.php');
    shopify_catalogue_item_saved((int) $id, 30);
}
if ($submit == 'supplierLookUp')
    kontoopslag("navn", $fokus, $id);
elseif (strstr($submit, "Vare")) {
    if (!$sort)
        $sort = "varenr";
    if (!$fokus)
        $fokus = "varenr";
    vareopslag($sort, $fokus, $id, $vis_kost, $ref, $find, "varekort.php");
}

if ($saveItem) {
    $qtxt = "update varer set beskrivelse_alias = '" . db_escape_string($beskrivelseAlias) . "' where id= '$id'";
    db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}

if ($saveItem && $beskrivelse[0] != $oldDescription) {
    if ($confirmDescriptionChange && $oldDescription)
        include("productCardIncludes/changeDescription.php");
    else {
        $qtxt = "update varer set beskrivelse = '" . db_escape_string($beskrivelse[0]) . "' where id= '$id'";
         db_modify($qtxt, __FILE__ . " linje " . __LINE__);
    }
}
################################################## OUTPUT ####################################################

include("../includes/topline_settings.php");

print "<center><table width=\"100%\" height=\"100%\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>\n";
if ($menu == 'T') {
    include_once '../includes/top_menu.php';
    include_once '../includes/top_header.php';
    print "<div id=\"header\"> 
    <div class=\"headerbtnLft\"><a title=\"Klik her for at lukke varekortet\" class=\"button red small left\" href=$returside accesskey=\"L\">Luk</a></div>
    <span class=\"headerTxt\">$title</span>";
    print "<div class=\"headerbtnRght\"></div>";
    print "</div><!-- end of header -->
        <div class=\"maincontentLargeHolder\">\n";
    print "<center><table border='0' cellspacing='1' width='75%' align='center';>";
} elseif ($menu == 'S') {
    print "<tr><td align=\"center\" valign=\"top\">\n";
    print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>\n";

    $tmp = ($popup) ? "onClick=\"javascript=opener.location.reload();\"" : "";
       $contains = false;

    if (strpos($returside, 'debitorkort.php') !== false) {
        $contains = true;
    }

    $icon_back = '<svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M12 8l-4 4 4 4M16 12H9"></path></svg>';

    // $returside/$opener are request-controlled; confirmTekst/confirmUrl below are
    // JS-string-encoded via json_encode() then HTML-attribute-escaped, since they're
    // interpolated into javascript: hrefs, not just plain HTML attributes.
    $confirmTekst = htmlspecialchars(json_encode((string)$tekst), ENT_QUOTES);

    if ($contains) {
        print "<td width='200px'>
            <a href=\"" . htmlspecialchars($returside, ENT_QUOTES) . "\" accesskey=L>
            <button type='button' class='center-btn' style='$buttonStyle; width:100%; justify-content:flex-start' onMouseOver=\"this.style.cursor = 'pointer'\">"
            . $icon_back . findtekst('30|Tilbage', $sprog_id) . "</button></a></td>\n";

        print "<style>
            a {
                text-decoration: none !important;
            } </style>";
    }else{
       if ($opener != 'varer.php') {
            $confirmUrl = htmlspecialchars(json_encode("$returside?id=$ordre_id&fokus=$fokus&vare_id=$id"), ENT_QUOTES);
            print "<td width=\"10%\">
                <a href=\"javascript:confirmClose($confirmUrl,$confirmTekst)\" accesskey=L>
                <button type='button' class='center-btn' style='$buttonStyle; width:100%; justify-content:flex-start' onMouseOver=\"this.style.cursor='pointer'\">"
                . $icon_back . findtekst('30|Tilbage', $sprog_id) . "</button></a></td>\n";
        } else {
            $confirmUrl = htmlspecialchars(json_encode("$returside?"), ENT_QUOTES);
            print "<td /*width=\"10%\"*/ $tmp><a href=\"javascript:confirmClose($confirmUrl,$confirmTekst)\" accesskey=L>
                <button type='button' class='center-btn' style='$buttonStyle; width:100%; justify-content:flex-start' onMouseOver=\"this.style.cursor='pointer'\">"
                . $icon_back . findtekst('2172|Luk', $sprog_id) . "</button></a></td>\n";
        }
    }
    print "<style>.center-btn{display:flex;align-items:center;text-decoration:none;gap:5px;}</style>\n";
    print "<td align='center' style='$topStyle'>".findtekst('566|Varekort', $sprog_id)."</td>\n";
    // print "<td width='10%' align='center' style='$topStyle'><br></td>\n";

    # Open pos menus
    $icon_posmenu = '<svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 -960 960 960" fill="#ffffff"><path d="M120-520v-320h320v320H120Zm0 400v-320h320v320H120Zm400-400v-320h320v320H520Zm0 400v-320h320v320H520ZM200-600h160v-160H200v160Zm400 0h160v-160H600v160Zm0 400h160v-160H600v160Zm-400 0h160v-160H200v160Z"/></svg>';
    $add_icon = '<svg xmlns="http://www.w3.org/2000/svg" width="20px" height="20px" viewBox="0 -960 960 960" fill="#ffffff"><path d="M440-280h80v-160h160v-80H520v-160h-80v160H280v80h160v160Zm40 200q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm0-80q134 0 227-93t93-227q0-134-93-227t-227-93q-134 0-227 93t-93 227q0 134 93 227t227 93Zm0-320Z"/></svg>';
    if ($id) {
        if ($usePos) {
            # Back to the POS menu editor (MB-23). Hidden until the script below sees that the card was opened from there:
            # the referrer is posmenuer.php, or this card itself after a save while the flag for this item is set.
            print "<td id='pcPosBack' width='10%' align='right' style='display:none'>
        <a href=\"javascript:confirmClose(`../systemdata/posmenuer.php?menu_id=\${getCookie('pos_menu_location').split('-')[0]}&ret_row=\${getCookie('pos_menu_location').split('-')[1]}&ret_col=\${getCookie('pos_menu_location').split('-')[2]}`,'$tekst'); \" accesskey=B>
        <button type='button' class='center-btn' style='$buttonStyle; width:100%; justify-content:flex-start' onMouseOver=\"this.style.cursor='pointer'\">" . $icon_posmenu . "POS menuer" . "</button></a></td>\n";
            print "<script>(function () {
                try {
                    var ref = document.referrer || '', key = 'saldiCardFromPos', item = '" . (int) $id . "';
                    if (ref.indexOf('/systemdata/posmenuer.php') !== -1) { sessionStorage.setItem(key, item); }
                    else if (ref.indexOf('/lager/varekort.php') === -1) { sessionStorage.removeItem(key); }
                    if (sessionStorage.getItem(key) === item) { document.getElementById('pcPosBack').style.display = ''; }
                } catch (e) {}
            })();</script>\n";
        }
        # Create new item: a read-only user is not offered the blank card it would be refused
        $confirmNewUrl = htmlspecialchars(json_encode("varekort.php?{$productNavigationQuery}opener=$opener&returside=$returside&ordre_id=$id"), ENT_QUOTES);
        if (!$noEdit) {
            print "<td width='10%' align='right'>
         <a href=\"javascript:confirmClose($confirmNewUrl,$confirmTekst)\" accesskey=N>
         <button type='button' class='center-btn' style='$buttonStyle; width:100%; justify-content:flex-start' onMouseOver=\"this.style.cursor='pointer'\">" . $add_icon . findtekst('39|Ny', $sprog_id) . "</button></a></td>\n";
        }
        # Gear of the Tilpas visning panel (productCardIncludes/fieldVisibility.php), as in the kassekladde top line
        $pcVisDocked = true;
        $gear_icon = '<svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#FFFFFF"><path d="M370-80l-16-128q-13-5-24.5-12T307-235l-119 50L78-375l103-78q-1-7-1-13.5v-27q0-6.5 1-13.5L78-585l110-190 119 50q11-8 23-15t24-12l16-128h220l16 128q13 5 24.5 12t22.5 15l119-50 110 190-103 78q1 7 1 13.5v27q0 6.5-2 13.5l103 78-110 190-118-50q-11 8-23 15t-24 12L590-80H370Zm112-260q58 0 99-41t41-99q0-58-41-99t-99-41q-59 0-99.5 41T342-480q0 58 40.5 99t99.5 41Z"/></svg>';
        $gear_title = htmlspecialchars(findtekst('3380|Tilpas visning', $sprog_id), ENT_QUOTES);
        print "<td width='3%' align='right'>
         <button type='button' id='pcVisToggle' class='center-btn' style='$buttonStyle; width:100%; justify-content:center' title='$gear_title' onMouseOver=\"this.style.cursor='pointer'\">$gear_icon</button></td>\n";
    }
    print "</td></tbody></table>\n";
    print "</td></tr>\n";
    print "<td align = center valign = center>\n";
    print "<table cellpadding='1' cellspacing='1' border='0' width='80%'><tbody>\n";
} else {
    print "<tr><td align=\"center\" valign=\"top\">\n";
    print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>\n";
    $tmp = ($popup) ? "onClick=\"javascript=opener.location.reload();\"" : "";
    if ($opener != 'varer.php')
        print "<td width=\"10%\" $top_bund><a href=\"javascript:confirmClose('$returside?id=$ordre_id&fokus=$fokus&vare_id=$id','$tekst')\" accesskey=L>".findtekst('30|Tilbage', $sprog_id)."</a></td>\n";
    else
        print "<td width=\"10%\" $tmp $top_bund> <a href=\"javascript:confirmClose('$returside?','$tekst')\" accesskey=L>Luk</a></td>\n";
    print "<td width=\"70%\" $top_bund align=\"center\">".findtekst('566|Varekort', $sprog_id)."</td>\n";

    # Open pos menus
    if ($id)
        print "<td width=\"10%\" $top_bund align=\"right\"><a href=\"javascript:console.log(getCookie('pos_menu_location'));confirmClose(`../systemdata/posmenuer.php?menu_id=\${getCookie('pos_menu_location').split('-')[0]}&ret_row=\${getCookie('pos_menu_location').split('-')[1]}&ret_col=\${getCookie('pos_menu_location').split('-')[2]}`,'$tekst'); \" accesskey=B>" . "POS menuer" . "</a>\n";

    # Create new item: a read-only user is not offered the blank card it would be refused
    if ($id && !$noEdit) {
        print "<td width=\"10%\" $top_bund align=\"right\"><a href=\"javascript:confirmClose('varekort.php?{$productNavigationQuery}opener=$opener&returside=$returside&ordre_id=$id','$tekst')\" accesskey=N>".findtekst('39|Ny', $sprog_id)."</a>\n";
    }
    print "</td></tbody></table>\n";
    print "</td></tr>\n";
    print "<td align = center valign = center>\n";
    print "<table cellpadding=\"1\" cellspacing=\"1\" border=\"0\" width=\"80%\"><tbody>\n";
}
$vare_varianter = array();
if ($id > 0) {
    $query = db_select("select * from varer where id = '$id'", __FILE__ . " linje " . __LINE__);
    $row = db_fetch_array($query);
    $varenr = $row['varenr'];
    $stregkode = $row['stregkode'];
    $beskrivelse[0] = $row['beskrivelse'];
    $beskrivelseAlias = $row['beskrivelse_alias'];
    $enhed = $row['enhed'];
    $enhed2 = $row['enhed2'];
    $indhold = $row['indhold'];
    $forhold = $row['forhold'];
    $salgspris = $row['salgspris'];
    $netprice = $row['salgspris'];
    $kostpris[0] = $row['kostpris'];
    $montage = $row['montage']; # montagepris til stillads
    $demontage = $row['demontage']; # demontagepris til stillads
    $provision = $row['provision'];
    $provisionsfri = $row['provisionsfri'];
    $publiceret = $row['publiceret'];
    $gruppe = $row['gruppe'] * 1;
    $prisgruppe = $row['prisgruppe'] * 1;
    $rabatgruppe = $row['rabatgruppe'] * 1;
    $dvrg_nr[0] = $row['dvrg'] * 1; # DebitorVareRabatGruppe
    $serienr = $row['serienr'];
    $has_due_date = ($row['has_due_date'] === 't' || $row['has_due_date'] === true || $row['has_due_date'] == 1) ? 'on' : '';
    $default_shelf_life_days = $row['default_shelf_life_days'];
    $lukket = $row['lukket'];
    $oversalg = $oversellColumn ? $row['oversalg'] : '';
    $notes = $row['notes'];
    $notesInternal = $row['notesinternal'];

    $note_on_orderline = ($row['note_on_orderline'] === 't' || $row['note_on_orderline'] === true || $row['note_on_orderline'] == 1);

    $delvare = $row['delvare'];
    $samlevare = $row['samlevare'];
    $min_lager = $row['min_lager'];
    $max_lager = $row['max_lager'];
    $volume_lager = $row['volume_lager'];
    $beholdning = $row['beholdning'] * 1;
    $operation = $row['operation'] * 1;
    $trademark = $row['trademark'];
    $location = $row['location'];
    $folgevare = $row['folgevare'] * 1;
    $specialType = $row['specialtype'];
    $special_price = $row['special_price'];
    $campaign_cost = $row['campaign_cost'];
    $special_from_date = $row['special_from_date'];
    $special_to_date = $row['special_to_date'];
    $special_from_time = substr($row['special_from_time'], 0, 5);
    $special_to_time = substr($row['special_to_time'], 0, 5);
    $retail_price = $row['retail_price'];
    $tier_price = $row['tier_price'];
    $colli = $row['colli'];
    $colli_webfragt = $row['colli_webfragt'];
    $outer_colli = $row['outer_colli'];
    $open_colli_price = $row['open_colli_price'];
    $outer_colli_price = $row['outer_colli_price'];
    $campaign_cost = $row['campaign_cost'];
    $m_type = $row['m_type'];
    $m_rabat_array = explode(";", $row['m_rabat']);
    $m_antal_array = explode(";", $row['m_antal']);
    $kategori = explode(chr(9), $row['kategori']);
    $kategori_antal = count($kategori);
    $fotonavn = $row['fotonavn'];
    $grossWeight = $row['grossweight'];
    $netWeight = $row['netweight'];
    $grossWeightUnit = $row['grossweightunit'];
    $netWeightUnit = $row['netweightunit'];
    $length = $row['length'];
    $width = $row['width'];
    $height = $row['height'];

    // 20221004
    $on_price_list = $row['on_price_list'];
    $tier_price_multiplier = $row['tier_price_multiplier'];
    $tier_price_method = $row['tier_price_method'];
    $tier_price_rounding = $row['tier_price_rounding'];
    $salgspris_multiplier = $row['salgspris_multiplier'];
    $salgspris_method = $row['salgspris_method'];
    $salgspris_rounding = $row['salgspris_rounding'];
    $retail_price_multiplier = $row['retail_price_multiplier'];
    $retail_price_method = $row['retail_price_method'];
    $retail_price_rounding = $row['retail_price_rounding'];

    if ($copyId) {
        $id = $copyId;
        $varenr = $copyItemNo;
        print "<body onload=\"alert('Gem før du retter varenummer eller lukker!');\">";
    }

    if ($ny_beholdning)
        $beholdning = $ny_beholdning;
    #    if ($row['varianter']) $vare_varianter=explode(chr(9),$row['varianter']);
#    for ($x=0;$x<count($vare_varianter);$x++) echo __line__." $x $vare_varianter[$x]<br>"; 

    $x = 0;
    $qtxt = "select * from variant_varer where vare_id = '$id'";# order by variant_text";
    $q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
    while ($r = db_fetch_array($q)) {
        $variantVarerId[$x] = $r['id'];
        $variantVarerBarcode[$x] = $r['variant_stregkode'];
        $variantVarerType[$x] = explode(chr(9), $r['variant_type']);
        $variantVarerText[$x] = $r['variant_text'];
        $variantVarerVariantId[$x] = $r['variant_id'];
        $var_beh[$x] = 0;
        foreach ($warehouseNames as $l => $warehouseName) {
            $variantVarerQty[$x][$l] = 0;
            $qtxt = "select sum(beholdning) as beholdning from lagerstatus where " . stock_rows_condition($id, $l, $variantVarerId[$x]) . " having count(*) > 0";
            if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
                $variantVarerQty[$x][$l] = $r2['beholdning'];
                $var_beh[$x] += $variantVarerQty[$x][$l];
            }
        }
        $x++;
    }
    if ($r = db_fetch_array(db_select("select shop_id from shop_varer where saldi_id='$id'", __FILE__ . " linje " . __LINE__))) {
        $shop_id = $r['shop_id'];
        $publiceret = 'on';
    } else {
        $shop_id = NULL;
        #       $publiceret=NULL;
    }
    $qtxt = "select var_value from settings where var_name = 'vatOnItemCard' and var_grp = 'items'";
    if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)))
        $vatOnItemCard = $r['var_value'];
    else
        $vatOnItemCard = NULL;
    /*
       if (!$vatOnItemCard) { // remove this after rel 3.7.6
           $r = db_fetch_array(db_select("select id,box1 from grupper where art = 'DIV' and kodenr = '5'",__FILE__ . " linje " . __LINE__));
           if ($r['box1']) {
               db_modify("update grupper set box1='' where id='$r[id]'",__FILE__ . " linje " . __LINE__);
               $qtxt="select id from settings where var_name = 'vatOnItemCard' and var_grp = 'items'";
               $r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
               if (!$r['id']) {
                   $qtxt="insert into settings(var_grp,var_name,var_value,var_description,user_id) values ";
                   $qtxt.="('items','vatOnItemCard','on','Hvis sat, vises salgspriser incl. moms på varekort ','0')"; 
                   db_modify($qtxt,__FILE__ . " linje " . __LINE__);
                   db_modify("update grupper set box1 = '' where id='$id'",__FILE__ . " linje " . __LINE__);
               }
           }
       }
   // <-
   */
    $incl_moms = 0;
    $gruppe = (int) $gruppe;
    if ($vatOnItemCard) {
        $incl_moms = vatPercent($gruppe);
        /*
                $qtxt="select box4,box7 from grupper where art='VG' and kodenr='$gruppe' and box7!='on'";
                if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
                    $konto = $r['box4'];
                    $qtxt="select moms from kontoplan where kontonr='$r[box4]' order by id desc limit 1";
                    $r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
                    $momsart=substr($r['moms'],0,1).'M';  #20230425
                    $momskode=substr($r['moms'],1);
                    $qtxt="select box2 from grupper where art='$momsart' and kodenr = '$momskode'";
                    $r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
                    $incl_moms=$r['box2']*1;
                }
        */
    }
    $salgspris *= (100 + $incl_moms) / (100);
    if ($specialType != 'percent')
        $special_price *= (100 + $incl_moms) / (100);

    if ($folgevare > 0) {
        $r = db_fetch_array(db_select("select varenr from varer where id = '$folgevare'", __FILE__ . " linje " . __LINE__));
        $folgevarenr = $r['varenr'];
    } elseif ($folgevare < 0) {
        if ($r = db_fetch_array(db_select("select id from grupper where kodenr = '" . abs($folgevare) . "'", __FILE__ . " linje " . __LINE__))) {
            $folgevarenr = 'MENU' . abs($folgevare);
        }
    }
    $x = 0;
    $q = db_select("select * from grupper where art='DVRG' order by kodenr", __FILE__ . " linje " . __LINE__);
    while ($r = db_fetch_array($q)) {
        $x++;
        $dvrg_nr[$x] = $r['kodenr'] * 1;
        $dvrg_navn[$x] = $r['box1'];
    }
    $qtxt = "select * from grupper where art='VPG' and kodenr = '$prisgruppe'";
    if ($prisgruppe && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
        $p_grp_kostpris = (float) $r['box1'];
        $p_grp_salgspris = (float) $r['box2'];
        $p_grp_retail_price = (float) $r['box3'];
        $p_grp_tier_price = (float) $r['box4'];
    }
    $qtxt = "select * from grupper where art='VTG' and kodenr = '$tilbudgruppe'";
    if ($tilbudgruppe && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
        $campaign_cost = (float) $r['box1'];
        $special_price = (float) $r['box2'];
        $special_from_date = (float) $r['box3'];
        $special_to_date = (float) $r['box4'];
    }
    $qtxt = "select * from grupper where art='VRG' and kodenr = '$rabatgruppe'";
    if ($rabatgruppe && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
        $m_type = $r['box1'];
        $m_rabat_array = explode(";", $r['box2']);
        $m_antal_array = explode(";", $r['box3']);
        if ($incl_moms && $m_type == 'amount') { // 20220215
            for ($x = 0; $x < count($m_rabat_array); $x++) {
                $m_rabat_array[$x] = usdecimal($m_rabat_array[$x]) * 100 / (100 + $incl_moms);
            }
        }
    }
    $qtxt = "select var_value from settings where var_name = 'useCommission' and var_grp = 'items'";
    if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
        $useCommission = $r['var_value'];
    } else
        $useCommission = NULL;
    #   $kpris=dkdecimal($row['kostpris']);
    $q = db_select("select * from grupper where art='VG' and kodenr = '$gruppe' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__);
    $r = db_fetch_array($q);
    $stockItem = if_isset($r['box8'], 0);
    $batchItem = if_isset($r['box9'], 0);
} else {
    $gruppe = 1;
    $leverandor = 0;
}
if (!isset($min_lager))
    $min_lager = NULL;
if (!isset($max_lager))
    $max_lager = NULL;
if (!isset($volume_lager))
    $volume_lager = NULL;
if (!isset($has_due_date))
    $has_due_date = '';
if (!isset($default_shelf_life_days))
    $default_shelf_life_days = NULL;

if (!$min_lager)
    $min_lager = 0;
if (!$max_lager)
    $max_lager = 0;
if (!$volume_lager)
    $volume_lager = 0;

$x = 0;
$q = db_select("select * from grupper where art = 'VSPR' order by kodenr", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
    $x++;
    $vare_sprog_id[$x] = $r['kodenr'];
    $vare_sprog[$x] = $r['box1'];
    $vare_tekst_id[$x] = 0;
    $beskrivelse[$x] = null;
    $qtxt = "select * from varetekster where vare_id='$id' and sprog_id = '$vare_sprog_id[$x]'";
    if ($r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
        $vare_tekst_id[$x] = $r2['id'] * 1;
        $beskrivelse[$x] = $r2['tekst'];
    }
}
$vare_sprogantal = $x;

$x = 0;
$q = db_select("select * from varianter", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
    $varianter_id[$x] = $r['id'];
    $varianter_beskrivelse[$x] = $r['beskrivelse'];
    $x++;
}

if ($r = db_fetch_array(db_select("select id from labels limit 1", __FILE__ . " linje " . __LINE__)))
    $labelprint = 1;
else
    $labelprint = NULL;

################################# output #####################################

if (!isset($publiceret))
    $publiceret = NULL;
if (!isset($vare_lev_id))
    $vare_lev_id = NULL;
if (!isset($fifo))
    $fifo = NULL;
if (!isset($varianter))
    $varianter = NULL;
if (!isset($ant_be_af))
    $ant_be_af = NULL;

print "<form name='varekort' action='varekort.php?{$productNavigationQuery}opener=$opener' method='post'>\n";

print "<input type = 'hidden' name=id value='$id'>\n";
print "<input type = 'hidden' name=ordre_id value='$ordre_id'>\n";
print "<input type = 'hidden' name=returside value='$returside'>\n";
print "<input type = 'hidden' name=fokus value='$fokus'>\n";
print "<input type = 'hidden' name=leverandor value='$lev'>\n";
print "<input type = 'hidden' name=lagerantal value='$numberOfStocks'>\n";
print "<input type = 'hidden' name=vare_sprogantal value='$vare_sprogantal'>\n";
print "<input type = 'hidden' name=publ_pre value='$publiceret'>\n";
for ($x = 1; $x <= $vare_sprogantal; $x++) {
    print "<input type = 'hidden' name=vare_sprog_id[$x] value='$vare_sprog_id[$x]'>\n";
}

($noEdit) ? $href = NULL : $href = "ret_varenr.php?id=$id";

$query = db_select("SELECT varenr_alias FROM varer WHERE id = '$id'", __FILE__ . " linje " . __LINE__);
// Safely get varenr_alias; returns NULL if no matching row exists.
$varenrAliasRow = db_fetch_array($query);
$varenrAlias = $varenrAliasRow ? $varenrAliasRow['varenr_alias'] : NULL;
if (substr($rettigheder,7,1) && $id) {
    print "<tr><td colspan=\"1\"></td>\n";
    print "<td colspan=\"1\" align=\"center\"><b>".findtekst('917|Varenr.', $sprog_id).": <a href=\"$href\">$varenr</a></b>";
    if($varenrAlias) { 
        // MB-62 a read-only Items user sees the alias as text: ret_varenralias.php refuses the edit.
        print "<b style='margin-left: 1rem;'>Varenr alias: ";
        print ($noEdit) ? $varenrAlias : "<a href='ret_varenralias.php?id=$id' >$varenrAlias</a>";
        print "</b></td>";
    }else{
        print ($noEdit) ? "" : "<a href='ret_varenralias.php?id=$id' style='margin-left: 1rem;'><b>Tilføj varenr alias</b></a>";
        print "</td>";
    }
    $query = db_select("select * from vare_lev where vare_id='$id'", __FILE__ . " linje " . __LINE__);
    if (db_fetch_array($query)) {
        print "<td colspan=\"1\" align=\"right\">
        <input type='text' id='bestil-antal' placeholder='1,00' size=6 style='text-align: right'></input>
        <button type='button' onclick=\"bestil('$id', document.getElementById('bestil-antal').value)\">Bestil</button>
        </td>\n";

        print '<script>
        function bestil(varenr, antal) {
            if (antal === "") {antal = 1;}
            console.log(varenr, antal);
            // Create form data for the POST request
            const formData = new FormData();
            formData.append("vare_id", varenr);
            formData.append("antal", antal);
        
            // Send the fetch request with proper configuration
            fetch("orderapi.php", {
                method: "POST",
                body: formData,
                credentials: "include"  // Ensure cookies are sent with the request
            })
            .then(response => {
                if (response.status === 200) {
                    alert("Ordren blev gennemført!");
                    console.log("Order successful:", response);
                    window.location.reload()
                } else {
                    throw new Error("Server returned status: " + response.status);
                }
            })
            .catch(error => {
                alert("Fejl: " + error.message);
                console.error("Order error:", error);
            });
        }
        </script>';
        
    } else {
        print "<td colspan=\"1\" align=\"right\">
        <input type='text' disabled title='Bestilling ikke muligt, ingen leverandør fundet' placeholder='Bestilling ikke muligt, ingen leverandør fundet' size=10 style='text-align: right'></input>
        <button type='button' disabled>Bestil</button>
        </td>\n";
    }
} else {
    print "<tr><td colspan=\"3\" align=\"center\"><b>".findtekst('917|Varenr.', $sprog_id).": <a href=\"$href\">$varenr</a></b></td>\n";
}

print "</tr>";
if (!$varenr) {
    ($db == 'saldi_735') ? $pattern = '[a-zA-Z0-9+._ -]+' : $pattern = '[a-zA-Z0-9+._-]+';
    $fokus = "varenr";
    print "<input type=\"hidden\" name=\"vare_lev_id\" value=\"$vare_lev_id\">\n";
    print "<td colspan=\"3\" align=\"center\">\n";
    print "<input class=\"inputbox\" type=\"text\" size=\"25\" name=\"varenr\" value=\"$varenr\" pattern='" . $pattern . "' ";
    print "onchange=\"javascript:docChange = true;\"></td></tr>\n";
    print "<tr><td align=center>".findtekst('2021|Tilladte tegn er: a-z A-Z 0-9 . + -_', $sprog_id)."</td>\n";
    # MB-62 a mass import is a write, so a read-only user is not offered it (the target page does not
    # exist in the repository either - logged as BUG-20261027-1)
    if (!$noEdit) {
    print "<tr><td align=center><a href='varescanimport.php?returside=varekort.php'><button type='button'>Masse vare scan</button></a></td></tr>\n";
    }
} else {
    print "<input type=\"hidden\" name=\"varenr\" value=\"$varenr\">\n";
    print "<tr><td colspan='4' width='100%'><table bordercolor='#FFFFFF' border='1' cellspacing='5' width='100%'><tbody>\n";
    print "<tr><td colspan='2' valign='top'><table border='0' width='100%'><tbody>\n"; # Vareinfo enhedstabel ->
    print "\n<!-- productCardIncludes/showInfo.php begin -->\n";
    include_once("productCardIncludes/showInfo.php");
    print "\n<!-- productCardIncludes/showInfo.php end -->\n";
    ################# VARIANTER #######################
    $showVariants = '1';
    if ($showVariants && count($variantVarerId)) { // Selected Variants is shown
        print "<tr><td colspan=\"2\"><hr></td></tr>\n";
        print "<tr><td colspan=\"2\">".findtekst('472|Varianter', $sprog_id)."</td></tr>\n";
        print "<tr><td colspan=\"2\"><table border=\"0\"><tbody>\n";
        print "\n<!-- productCardIncludes/showVariantsInfo.php begin -->\n";
        include_once('productCardIncludes/showVariantsInfo.php');
        print "\n<!-- productCardIncludes/showVariantsInfo.php end -->\n";
        print "</tbody></table></td>\n";
    } else { // Inputfield for barcode is shown
        print "<tr><td>".findtekst('2016|Stregkode', $sprog_id)."<!--Stregkode--></td><td><input class=\"inputbox\" type=\"text\" style=\"text-alig1n:left;width:400px;\" name=\"stregkode\" value=\"$stregkode\" onchange=\"javascript:docChange = true;\"></td>\n";
    }
    print "</tbody></table></td>\n";
    #print "<tr><td>Varianter</td><td>\n";
    if (!count($variantVarerId) || !$stockItem) {
        ($stregkode) ? $tmp = $stregkode : $tmp = $varenr;
        $png = barcode($tmp);
        if ($png) {
            print "<td align=\"center\"><table width=\"100%\"><tbody>\n";
            if ($labelprint && file_exists($png))
                print "<tr><td align=\"right\"><a href=\"../lager/labelprint.php?id=$id&beskrivelse=" . urlencode($beskrivelse[0]) . "&stregkode=" . urlencode($tmp) . "&src=$png&pris=$salgspris&enhed=$enhed&indhold=$indhold\" target=\"blank\"><img src=\"../ikoner/print.png\" style=\"border: 0px solid;\"></a></td></tr>\n";
            #       print "<tr><td align=\"center\">$beskrivelse[0]</td></tr>\n";
            if (file_exists($png)) {
                print "<tr><td align=\"center\"><img style=\"border:0px solid;\" alt=\"\" src=\"$png\"></td></tr>\n";
            } else {
                print "<tr><td align=\"center\" 
                title=\"Stregkode kan ikke generes.&#xA;varenr. indeholder ugyldige tegn\"><big>!</big></td></tr>\n";
            }
            #       if ($labelprint && file_exists($png)) print "<tr><td align=\"right\"><a href=\"../lager/labelprint.php?stregkode=".urlencode($tmp)."&src=$png&pris=$salgspris\" target=\"blank\"><img src=\"../ikoner/print.png\" style=\"border: 0px solid;\"></a></td></tr>\n";
            print "</tbody></table>\n";
        } else
            print "</tr>\n";
    } else
        print "</tr>\n";
    print "</tr>\n";
    ######### ==> tabel 4
#print "<tr><td colspan=4 width=100%><table border=1 width=100%><tbody>";
    print "<tr><td id='pcSecPrices' width=\"33%\" valign=top><table border=\"0\" width=\"100%\"><tbody>"; # Pris enhedstabel ->
    print "\n<!-- productCardIncludes/showPrices.php begin -->\n";
    include_once("productCardIncludes/showPrices.php");
    print "\n<!-- productCardIncludes/showPrices.php end -->\n";
    print "</tbody></table></td>"; #<- Pris enhedstabel

    print "<td id='pcSecOffer' width=33% valign=top><table border=0 width=100%><tbody>"; # Tilbudstabel ->
    print "\n<!-- productCardIncludes/showDiscounts.php begin -->\n";
    include_once("productCardIncludes/showDiscounts.php");
    print "\n<!-- productCardIncludes/showDiscounts.php end -->\n";
    print "</tbody></table></td>";# <- Tilbudstabel 

    print "<td id='pcSecGroups' valign=top width=33%><table border=0 width=100%><tbody>"; # Gruppe tabel ->
    print "\n<!-- productCardIncludes/showGroups.php begin -->\n";
    include('productCardIncludes/showGroups.php');
    print "\n<!-- productCardIncludes/showGroups.php end -->\n";
    print "</tbody></table></td></tr>";# <- Gruppe tabel

    print "<tr><td id='pcSecColli' valign=top><table border=0 width=100%><tbody>"; # Collitabel ->
    print "\n<!-- productCardIncludes/showColli.php begin -->\n";
    include_once("productCardIncludes/showColli.php");
    print "\n<!-- productCardIncludes/showColli.php end -->\n";
    print "</tbody></table></td>";# <- Collitabel

    print "<td id='pcSecUnits' valign=top><table border='0' width='100%'><tbody>"; # Enhedstabel ->
    print "\n<!-- productCardIncludes/showUnits.php begin -->\n";
    include('productCardIncludes/showUnits.php');
    print "\n<!-- productCardIncludes/showUnits.php end -->\n";
    print "</tbody></table></td>";

    print "<td id='pcSecQtyDiscounts' valign=\"top\"><table border=\"0\" width=\"100%\"><tbody>"; # M-rabat tabel ->
    print "\n<!-- productCardIncludes/showQtyDiscounts.php begin -->\n";
    include('productCardIncludes/showQtyDiscounts.php');
    print "\n<!-- productCardIncludes/showQtyDiscounts.php end -->\n";
    print "</tbody></table></td></tr>";# <- M-rabat tabel 
    # Beholdning, Lokation and Salg: showLocations.php fills one buffer per box; an empty box is left out
    print "\n<!-- productCardIncludes/showLocations.php begin -->\n";
    include('productCardIncludes/showLocations.php');
    print "\n<!-- productCardIncludes/showLocations.php end -->\n";
    $pcStockHead = $operation ? findtekst('items.card.operation|Montage', $sprog_id) : findtekst('980|Beholdning', $sprog_id);
    $pcBoxes = array(
        'pcSecStock'    => array($pcStockHead, $pcStockHtml),
        'pcSecLocation' => array(findtekst('2045|Lokation', $sprog_id), $pcLocationHtml),
        'pcSecSales'    => array(findtekst('5544|Salg', $sprog_id), $pcSalesHtml),
    );
    print "<tr>";
    foreach ($pcBoxes as $pcBoxId => $pcBox) {
        if (trim($pcBox[1]) === '') continue;
        print "<td id='$pcBoxId' valign='top'><table border='0' width='100%'><tbody>";
        print "<tr><td colspan='6'><b>$pcBox[0]</b></td></tr>$pcBox[1]</tbody></table></td>";
    }
    print "</tr>";
#################### KATEGORIER ###########################
    print "<tr><td id='pcSecCategories' valign=\"top\" height=\"200px\">";
    print "<div class=\"vindue\">";
    print "<table border=0 width=100%><tbody>"; # Kategori tabel ->
    print "\n<!-- productCardIncludes/showCategories.php begin -->\n";
    include('productCardIncludes/showCategories.php');
    print "\n<!-- productCardIncludes/showCategories.php end -->\n";
    print "</tbody></table></div></td>";#  <- Kategori tabel

    ####################################### VARIANTER #############################################
    print "<td id='pcSecVariants' valign=\"top\" height=\"200px\"><div class=\"vindue\"><table border=\"0\" width=\"100%\"><tbody>"; #
    print "\n<!-- productCardIncludes/useVariants.php begin -->\n";
    include('productCardIncludes/useVariants.php');
    print "\n<!-- productCardIncludes/useVariants.php end -->\n";
    print "</tbody></table></div></td></tr>";#  <- Variant tabel

    ####################################### UDLØBSDATO #############################################
    # Requires both the company setting (Varerelaterede valg) and batch control on the
    # item's product group (grupper.box9).
    if ($batchExpiryEnabled && trim((string) $batchItem) == 'on') {
        print "<tr><td id='pcSecExpiry' valign=\"top\"><table border=\"0\" width=\"100%\"><tbody>"; # Udløbsdato tabel ->
        print "\n<!-- productCardIncludes/showExpirySettings.php begin -->\n";
        include('productCardIncludes/showExpirySettings.php');
        print "\n<!-- productCardIncludes/showExpirySettings.php end -->\n";
        print "</tbody></table></td><td></td><td></td></tr>";#  <- Udløbsdato tabel
    }

    ####################################### NOTER/BESKRIVELSE #############################################
    print "\n<!-- productCardIncludes/notesEtc.php begin -->\n";
    include('productCardIncludes/notesEtc.php');
    print "\n<!-- productCardIncludes/notesEtc.php end -->\n";

    print "<tr>";

    ####################################### STYKLISTER #############################################
    if (!isset($samlevare))
        $samlevare = NULL;

    if ($samlevare != 'on') {
        if ($id) {
            $x = 0;
            $vare_lev_id = array();
            $query = db_select("select * from vare_lev where vare_id='$id' order by posnr", __FILE__ . " linje " . __LINE__);
            while ($row = db_fetch_array($query)) {
                $x++;
                $vare_lev_id[$x] = $row['id'];
                $lev_id[$x] = $row['lev_id'];
                $lev_varenr[$x] = $row['lev_varenr'];
                $kostpris[$x] = $row['kostpris'];
                if ($x == 1 && !$lev_varenr[$x] && !$kostpris[$x]) {
                    $lev_varenr[$x] = $varenr;
                    $kostpris[$x] = $kostpris[0] * 1;
                    # MB-65 the default is shown either way; only a user who may edit stores it
                    if (!$noEdit) {
                        $qtxt = "update vare_lev set lev_varenr='" . db_escape_string($lev_varenr[$x]) . "',kostpris='$kostpris[$x]' where id='$row[id]'";
                        db_modify($qtxt, __FILE__ . " linje " . __LINE__);
                    }
                }
            }
            $lev_ant = $x;
            if ($lev_ant) {
                print "<input type = 'hidden' name=lev_antal value=$lev_ant>";
                print "<tr><td colspan=3><table border=0 width=100%><tbody>";
                print "<tr><td> Pos.</td><td> Leverand&oslash;r</td><td> Varenr.</td><td align='right'> Indkøbspris ($enhed)</td>";
                if (($enhed2) && ($forhold > 0)) {
                    print "<td align='right'> Indkøbspris ($enhed2)</td>";
                }
                print "</tr>";
                for ($x = 1; $x <= $lev_ant; $x++) {
                    $query = db_select("select kontonr, firmanavn from adresser where id='$lev_id[$x]'", __FILE__ . " linje " . __LINE__);
                    $row = db_fetch_array($query);
                    $y = dkdecimal($kostpris[$x], 2);
                    print "
			<td>
				<span title='Pos = minus sletter leverand&oslash;ren';>
					<input class=\"inputbox\" type = 'text' size=1 name=lev_pos[$x] value=$x onchange=\"javascript:docChange = true;\">
				</span>
			</td>
			<td> 
				$row[kontonr]:" . $row['firmanavn'] . "
			</td>
			<td>
				<input class=\"inputbox\" type = 'text' style=text-align:right size=9 name=lev_varenr[$x] value=\"$lev_varenr[$x]\" onchange=\"javascript:docChange = true;\">
			</td>
			<td style=text-align:right>
				<input class=\"inputbox\" type = 'text' style=text-align:right size=9 name=kostpris[$x] value=\"$y\" onchange=\"javascript:docChange = true;\">
			</td>";
                    if (($enhed2) && ($forhold > 0)) {
                        $y = dkdecimal($kostpris[$x] / $forhold, 2);
                        print "<td><input class=\"inputbox\" type = 'text' style=text-align:right size=9 name=kostpris2[$x] value=\"$y\" onchange=\"javascript:docChange = true;\"></td>";
                    }
                    print "</td></tr>";
                    print "<input class=\"inputbox\" type = 'hidden' name=vare_lev_id[$x] value=$vare_lev_id[$x]>";
                }
                print "</tbody></table>";
            }
        }
    }
    print "</tr></tbody></table></td></tr>";
    print "<tr><td colspan=5 width=100%><table border=0 width=100%><tbody>";

    $be_af_sum = 0;
    if ($samlevare == 'on') {
        $query = db_select("select * from styklister where indgaar_i=$id order by posnr", __FILE__ . " linje " . __LINE__);
        $x = 0;
        while ($row = db_fetch_array($query)) {
            $x++;
            $query2 = db_select("select * from varer where id = $row[vare_id]", __FILE__ . " linje " . __LINE__);
            $row2 = db_fetch_array($query2);
            $be_af_vnr[$x] = $row2['varenr'];
            $be_af_beskrivelse[$x] = $row2['beskrivelse'];
            $be_af_enhed[$x] = $row2['enhed'];
            $be_af_ant[$x] = $row['antal'];
            $be_af_id[$x] = $row2['id'];
            $be_af_stykliste_id[$x] = $row['id'];
            $be_af_kostpris[$x] = $row2['kostpris'];
            $be_af_sum += $be_af_kostpris[$x] * $be_af_ant[$x];
            print "<input type = 'hidden' name=be_af_id[$x] value='$row[id]'>";
            print "<input type = 'hidden' name=be_af_vare_id[$x] value='$row[vare_id]'>";
            print "<input type = 'hidden' name=be_af_vnr[$x] value='$be_af_vnr[$x]'>";
            print "<input type = 'hidden' name=be_af_beskrivelse[$x] value='$be_af_beskrivelse[$x]'>";
        }
        $ant_be_af = $x;
    }

    if (!isset($delvare))
        $delvare = NULL;

    if ($delvare == 'on') {
        $qtxt = "select * from styklister where vare_id=$id order by posnr";
        $q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
        $x = 0;
        while ($row = db_fetch_array($q)) {
            $query2 = db_select("select * from varer where id = $row[indgaar_i]", __FILE__ . " linje " . __LINE__);
            $row2 = db_fetch_array($query2);
            if ($row2['id'] == $id) { #20131007
                # MB-65 the alert is shown either way; only a user who may edit removes the row
                if (!$noEdit) {
                    db_modify("delete from styklister where id='$row[id]'", __FILE__ . " linje " . __LINE__);
                    $txt = "Cirkulær reference konstateret, varenr.: $row2[varenr] fjernet fra stykliste";
                } else {
                    $txt = "Cirkulær reference konstateret, varenr.: $row2[varenr] - kontakt en bruger med rettigheder";
                }
                print "<BODY onLoad=\"javascript:alert('$txt')\">";
            } else {
                $x++;
                $indg_i_vnr[$x] = $row2['varenr'];
                $indg_i_beskrivelse[$x] = $row2['beskrivelse'];
                $indg_i_enhed[$x] = $row2['enhed'];
                $indg_i_ant[$x] = $row['antal'];
                $indg_i_id[$x] = $row2['id'];
                print "<input type = 'hidden' name=indg_i_id[$x] value='$row[id]'>";
            }
        }
        if ($x == 0) {
            print "<input type = 'hidden' name=delvare value=''>";
            $delvare = '';
        }
        $ant_indg_i = $x;
    }

    # Vises hvis varen er en stykliste
    if ($samlevare == 'on') {
        $be_af_pos[0] = 0;
        ($beholdning) ? $readonly = 'readonly' : $readonly = '';
        print "<tr><td valign=top><table width=20%><tbody><tr><td> <a href=stykliste.php?id=$id>Stykliste</a></td></tr>";
        print "</tbody></table></td>";
        print "<td></td><td><table border=0 width=80%><tbody id='stykliste-tbody'>";
        print "<tr><td width=20></td><td> Pos.</td><td width=80> V.nr.</td><td width=300> Beskrivelse</td><td> Antal</td></tr>";
        for ($x = 1; $x <= $ant_be_af; $x++) {
            $dkantal = dkdecimal($be_af_ant[$x], 2);
            if (substr($dkantal, -1) == '0')
                $dkantal = substr($dkantal, 0, -1);
            if (substr($dkantal, -1) == '0')
                $dkantal = substr($dkantal, 0, -2);
            print "<tr class='stykliste-row' data-stykliste-id='$be_af_stykliste_id[$x]' data-vare-id='$id'>";
            print "<td class='stykliste-drag-handle'><b>⋮⋮</b></td>";
            print "<td><input class=\"inputbox\" type=\"text\" size=2 style=\"text-align:right\" name=\"be_af_pos[$x]\" value=\"$x\" $readonly></td>";
            print "<td><a href='?opener=&id=$be_af_id[$x]&returside=varer.php&vis_samlevarer=on'>$be_af_vnr[$x]</a></td><td>$be_af_beskrivelse[$x]</td>";
            print "<td><input class=\"inputbox\" type=\"text\" size=\"2\" style=\"text-align:right\" name=\"be_af_ant[$x]\" value=\"$dkantal\" $readonly>&nbsp;$be_af_enhed[$x]</td>";
            print "<td align='right' title='Varens kostpris'>" . dkdecimal($be_af_kostpris[$x] * $be_af_ant[$x], 2) . "</td>";
            print "</tr>";
        }
        print "<tr><td colspan='4'></td><td>Kostpris i alt:</td>";
        print "<td align='right' style='border-top: 1px #151515 solid'>" . dkdecimal($be_af_sum, 2) . "</td><tr>";
        $be_af_pos[0] = $ant_be_af + 1;
        print "</tr>";
        print "</tr></tbody></table></td></tr>";
        print "<input type = 'hidden' name=ant_be_af value='$ant_be_af'>";
    }

    # Vises hvis varen indegår i en stykliste
    if ($delvare == 'on') {
        if ($vis_samlevarer) {
            print "<tr><td valign=top width=10%><span title='Klik her for at lukke oversigten'><a href=varekort.php?{$productNavigationQuery}opener=$opener&id=$id&returside=$returside>Indg&aring;r i</a></td><td></td><td><table width=80% border=0><tbody>";
            print "<tr><td> Pos.</td><td width=80> V.nr.</td><td width=300> Beskrivelse</td><td> Antal</td></tr>";
            for ($x = 1; $x <= $ant_indg_i; $x++) {
                print "<tr><td><input class=\"inputbox\" type = 'text' size=2 name=indg_i_ant[$x] value=$x></td><td><a href='?id=$indg_i_id[$x]'>$indg_i_vnr[$x]</a></td><td>$indg_i_beskrivelse[$x]</td><td align=\"right\">$indg_i_ant[$x]</td></tr>";
            }
            print "<input type=\"hidden\" name=\"vis_samlevarer\" value=\"on\">";
        } else {
            print "<tr><td colspan=3><table width=100% border='0' cellspacing='1'><tbody>";
            print "<tr><td width=100% align=center><a href=varekort.php?{$productNavigationQuery}opener=$opener&id=$id&returside=$returside&vis_samlevarer=on>Denne vare indg&aring;r i andre varer - Klik for oversigt</a></td></tr>";
        }

        #   print "<tr><td><input class=\"inputbox\" type = 'text' size=2 name=indg_i_ant[$x] value=$x></td><td colspan=2><SELECT class=\"inputbox\" NAME=indg_i_ant[0]>";
#   print "<option>$row[varenr]&nbsp;".substr($row['beskrivelse'],0,60)."</option>";
#   $query = db_select("select * from varer where id != $id order by varenr",__FILE__ . " linje " . __LINE__);
#   while ($row = db_fetch_array($query)) {
#       if ((!in_array($row['id'], $be_af_id))&&(!in_array($row['id'], $indg_i_id))){print "<option>$row[varenr] : ".substr($row['beskrivelse'],0,60)."</option>";}
#   }   
#   print "</SELECT></td>";
        print "</tr></tbody></table></td></tr>";
    }

    print "</td></tr></tbody></table></td></tr>";
    # <== tabel 4
}

if (!isset($kostpris[0]))
    $kostpris[0] = 0;

if ($menu == 'T') {
    $hrlinje = "<hr width=75%>";
} else {
    $hrlinje = "<hr width=100%>";
}
print "<tr><td colspan=4><center>$hrlinje</td></tr>";
print "<tr><td colspan=4 align=center><table width=100%><tbody>";

print "<input type = 'hidden' name=ant_indg_i value='$ant_indg_i'>";
print "<input type = 'hidden' name=returside value='$returside'>";
print "<input type = 'hidden' name=fokus value='$fokus'>";
print "<input type = 'hidden' name=ordre_id value='$ordre_id'>";
print "<input type = 'hidden' name=delvare value='$delvare'>";
print "<input type = 'hidden' name=gl_kostpris value='$kostpris[0]'>";
print "<input type = 'hidden' name='oldRetailPrice' value='$retail_price'>";


# MB-62 the row opens either way; a read-only user gets no Save in it
print "<tr>";
if (!$noEdit) {
print "<td align = center><input class='button green medium' style='width:150px;' type=submit accesskey=\"g\" ";
print "value=\"".findtekst('3|Gem', $sprog_id)."\" name=\"saveItem\" onclick=\"javascript:docChange = false;\"></td>";
}

($beholdning || $noEdit) ? $disabled = 'disabled' : $disabled = '';
# MB-62 a read-only user is shown what may be read and nothing that writes: copy, item lookup,
# supplier lookup and delete all run a save, so they are not drawn at all
if ($varenr && $samlevare == 'on') {
    $txt1100 = findtekst('1100|Kopier', $sprog_id); //Kopier
    if (!$noEdit) {
    print "<td align = center><input class='button blue medium' style='width:150px;' type=submit accesskey='k' value='$txt1100' name='copy'></td>";
    print "<td align = center><input class='button blue medium' style='width:150px;' type=submit title='Inds&aelig;t varer i stykliste' accesskey=\"l\" value=\"Vareopslag\" name=\"submit\" onclick=\"javascript:docChange = false;\" $disabled></td>";
    }
} elseif ($varenr) {
    $txt1100 = findtekst('1100|Kopier', $sprog_id); //Kopier
    $txt2049 = findtekst('2049|Leverandøropslag', $sprog_id); //Leverandøropslag
    $txt3056 = findtekst('3295|Lagerhistorik', $sprog_id);    //Lagerhistorik
    if (!$noEdit) {
    print "<td align = center><input class='button blue medium' style='width:150px;' type=submit accesskey='k' value='$txt1100' name='copy'></td>";
    print "<td align = center><input class='button blue medium' style='width:150px;' type=submit accesskey='l' value='$txt2049' name='supplierLookUp' onclick='javascript:docChange = false;'></td>";
    }
    print "<td align = center><input class='button blue medium' style='width:150px;' type=button accesskey='o' value='$txt3056' name='stockHistory' onclick='javascript:docChange = false;location.href = \"productCardIncludes/stockLog.php?id=$id\"'></td>";
}
if ($id && !$noEdit) {
    $txt1099 = findtekst('1099|Slet', $sprog_id); //Slet
    $q = db_select("select distinct(id) from ordrelinjer where vare_id = $id", __FILE__ . " linje " . __LINE__);
    if (!db_fetch_array($q) && $lev_ant < 1 && $ant_be_af < 1 && $ant_indg_i < 1) {
        print "<td align=center><input style='width:150px;' class='button red medium' type=submit ";
        print "value=\"$txt1099\" name=\"deleteItem\" OnClick=\"return confirm('Slet varenr $varenr ?')\"></td>";
    }
}
# MB-62 the packaging page only writes, so a read-only user is offered no button to it
if ($id && $packagingModuleEnabled && !$noEdit) {
    $emb_btn   = ($sprog_id == 2) ? 'Packaging' : 'Emballage';
    $emb_btn_t = ($sprog_id == 2) ? 'Manage packaging for this product' : 'Administrér emballage for denne vare';
    print "<td align=center><a href='emballage.php?id=$id' style='text-decoration:none;'><input style='width:150px;' class='button blue medium' type='button' value='$emb_btn' title='$emb_btn_t'></a></td>";
}
print "</form>";
print "</tr></tbody></table></td></tr>";
print "</tr></tbody></table></td></tr>";

if ($varenr) {
    print "\n<!-- productCardIncludes/fieldVisibility.php begin -->\n";
    include('productCardIncludes/fieldVisibility.php');
    print "\n<!-- productCardIncludes/fieldVisibility.php end -->\n";
}


function prisopdatx2($id, $diff)
{
    $x = 0;
    $y = 0;
    $q1 = db_select("select * from styklister where vare_id =$id", __FILE__ . " linje " . __LINE__);
    while ($r1 = db_fetch_array($q1)) {
        $x++;
        $indgaar_i[$x] = $r1['indgaar_i'];
        $belob = $r1['antal'] * $diff;
        db_modify("update varer set kostpris=kostpris+$belob where id=$indgaar_i[$x]", __FILE__ . " linje " . __LINE__);
    }
    $y = $x;
    for ($y = 1; $y <= $x; $y++) {
        $q1 = db_select("select * from styklister where vare_id=$indgaar_i[$y]", __FILE__ . " linje " . __LINE__);
        while ($r1 = db_fetch_array($q1)) {
            if ($r1['indgaar_i'] != $id) {
                $x++;
                $vare_id[$x] = $r1['id'];
                $indgaar_i[$x] = $r1['indgaar_i'];
                $antal[$x] = $r1['antal'];
                db_modify("update varer set kostpris=kostpris+$diff*$antal[$x] where id=$vare_id[$x]", __FILE__ . " linje " . __LINE__);
            } else {
                $vare_id[$x] = $r1['id'];
                $r2 = db_fetch_array(db_select("select varenr from varer where id=$vare_id[$y]", __FILE__ . " linje " . __LINE__));
                db_modify("delete from styklister where id=$r1[id]", __FILE__ . " linje " . __LINE__);
                print "<BODY onLoad=\"javascript:alert('Cirkul&aelig;r reference registreret varenr.: $r2[varenr] fjernet fra styklisten')\">";
            }
        }
    }
}


function prisopdat_xx($id)
{

    $x = 0;
    $query = db_select("select id from varer where delvare = 'on' and samlevare != 'on'", __FILE__ . " linje " . __LINE__); #finder varer paa laveste nevieu
    while ($row = db_fetch_array($query)) {
        $x++;
        $vare_id[$x] = $row['id'];
    }
    $vareantal = $x;

    $x = 0;
    $query = db_select("select * from styklister", __FILE__ . " linje " . __LINE__);
    while ($row = db_fetch_array($query)) {
        $x++;
        $s_id[$x] = $row['id'];
        $s_vare_id[$x] = $row['vare_id'];
        $s_antal[$x] = $row['antal'];
        $s_indgaar_i[$x] = $row['indgaar_i'];
    }
    $antal_s = $x;
    $kontrol = array();
    $x = 0;
    for ($a = 1; $a <= $vareantal; $a++) {
        $kostpris = 0;
        for ($b = 1; $b <= $antal_s; $b++) {
            if ($vare_id[$a] == $s_indgaar_i[$b]) {
                $query = db_select("select kostpris from vare_lev where vare_id = $s_vare_id[$b] order by posnr", __FILE__ . " linje " . __LINE__); #finder varer 1 nivaau lavere
                if ($row = db_fetch_array($query)) {
                    $kostpris = $kostpris + $row['kostpris'] * $s_antal[$b];
                } else {
                    $query = db_select("select kostpris from varer where id = $s_vare_id[$b]", __FILE__ . " linje " . __LINE__); #finder varer 1 nivaau lavere
                    $row = db_fetch_array($query);
                    $kostpris = $kostpris + $row['kostpris'] * $s_antal[$b];
                }
            }
            if ($vare_id[$a] == $s_vare_id[$b]) {
                $vareantal++;
                $vare_id[$vareantal] = $s_indgaar_i[$b];
            }
        }
        if ($kostpris > 0) {
            db_modify("update varer set kostpris='$kostpris' where id=$vare_id[$a]", __FILE__ . " linje " . __LINE__);
        }
    }
    for ($a = 1; $a <= $vareantal; $a++) {
    }
}

function kategorier($x, $id, $kat_niveau, $kategori_antal, $kat_id, $kategori, $kat_beskrivelse, $kat_master)
{
    $productNavigationQuery = nav_popup_query($_GET, $_POST);
    global $sprog_id;
    $checked = "";
    for ($y = 0; $y <= $kategori_antal; $y++) {
        if ($kat_id == $kategori[$y])
            $checked = "checked";
    }
    print "<tr><td title=\"ID=$kat_id\">";
    for ($i = 0; $i < $kat_niveau; $i++) {
        print "-&nbsp;";
    }
    #   if ($kat_niveau) print " ";
    print "$kat_master -> $kat_beskrivelse";
    #           if ($show_subcat!=$kat_id[$x]) print "&nbsp;<a href=\"varekort.php?id=$id&show_subcat=$kat_id[$x]\">&nbsp;-></a>";
    print "</td>\n";
    $tekst = findtekst('395|Afmærk her for at knytte $firmanavn til denne kategori', $sprog_id);
    #               $tekst=str_replace('$firmanavn',$firmanavn,$tekst); 
    print "<td title=\"$tekst\" align=\"center\"><!--tekst 395--><input type=\"checkbox\" name=\"kat_valg[$x]\" $checked></td>\n";
    print "<td title=\"".findtekst('396|Klik her for at omdøbe denne kategori', $sprog_id)."\"><!--tekst 396--><a href=\"varekort.php?{$productNavigationQuery}id=$id&    =$kat_id\" onclick=\"return confirm('Vil du omd&oslash;be denne kategori?')\"><img src=../ikoner/rename.png border=0></a></td>\n";
    print "<td title=\"".findtekst('397|Klik her for at slette denne kategori', $sprog_id)."\"><!--tekst 396--><a href=\"varekort.php?{$productNavigationQuery}id=$id&delete_category=$kat_id\" onclick=\"return confirm('Vil du slette denne katagori?')\"><img src=../ikoner/delete.png border=0></a></td>\n";
    print "</tr>\n";
    print "<input type=\"hidden\" name=\"kat_id[$x]\" value=\"$kat_id\">\n";
} # endfunc kategorier

function samletjek($id)
{
    $x = 0;
    $indgaar_i = array();
    $vare_id = array();
    $query = db_select("select vare_id, indgaar_i from styklister where vare_id != $id", __FILE__ . " linje " . __LINE__);
    while ($row = db_fetch_array($query)) {
        $x++;
        $indgaar_i[$x] = $row['indgaar_i'];
        $vare_id[$x] = $row['vare_id'];
    }
    $query = db_select("select id from varer where id != $id and samlevare='on'", __FILE__ . " linje " . __LINE__);
    while ($row = db_fetch_array($query)) {
        if (!in_array($row['id'], $indgaar_i)) {
            db_modify("update varer set samlevare = '' where id=$row[id]", __FILE__ . " linje " . __LINE__);
        } else {
            db_modify("delete from vare_lev where vare_id=$row[id]", __FILE__ . " linje " . __LINE__);
        }
    }
    $query = db_select("select id from varer where id != $id and delvare='on'", __FILE__ . " linje " . __LINE__);
    while ($row = db_fetch_array($query)) {
        if (!in_array($row['id'], $vare_id)) {
            db_modify("update varer set delvare = '' where id=$row[id]", __FILE__ . " linje " . __LINE__);
        }
    }
}

function cirkeltjek($vare_id)
{
    global $id;
    $x = 0;
    $fejl = 0;
    $query = db_select("select styklister.vare_id as vare_id, varer.samlevare as samlevare from styklister, varer where indgaar_i=$vare_id and varer.id=$vare_id", __FILE__ . " linje " . __LINE__);
    while ($row = db_fetch_array($query)) {
        if ($id == $row['vare_id']) {
            print "<BODY onLoad=\"javascript:alert('Cirkulær reference registreret')\">";
            $x = 0;
            $fejl = 1;
            break 1;
        } elseif (($row['samlevare'] == 'on') && ($fejl != 1)) {
            $x++;
            $s_vare_id[$x] = $row['vare_id'];
        }
    }
    for ($a = 1; $a <= $x; $a++) {
        $query = db_select("select styklister.vare_id as vare_id, varer.samlevare as samlevare from styklister, varer where indgaar_i=$s_vare_id[$a] and varer.id=$s_vare_id[$a]", __FILE__ . " linje " . __LINE__);

        while ($row = db_fetch_array($query)) {
            if ($id == $row['vare_id']) {
                print "<BODY onLoad=\"javascript:alert('Cirkulær reference registreret')\">";
                $a = $x;
                $fejl = 1;
                break 1;
            } elseif (($row['samlevare'] == 'on') && ($fejl != 1)) {
                $x++;
                $s_vare_id[$x] = $row['vare_id'];
            }
        }
    }
    if ($fejl > 0)
        return $fejl;
}

######################################################################################################################################
function kontoopslag($sort, $fokus, $id)
{
    $productNavigationQuery = nav_popup_query($_GET, $_POST);
    global $bgcolor2;
    global $top_bund;
    global $returside;
    global $ordre_id;
    global $fokus;
    global $vare_lev_id;
    global $opener;
    global $menu;

    include("../includes/topline_settings.php");

    # Malenes topmenu
    if ($menu == 'T') {
        include_once '../includes/top_header.php';
        include_once '../includes/top_menu.php';
        print "<div id=\"headerSmallWindow\">
        <div class=\"headerLittlebtnLft\"><a class=\"button red small right\" href=$returside accesskey=L>Luk</a></div>
        <span class=\"headerLittleTxt\">Varekort</span>";
        print "<div class=\"headerLittlebtnRght\"></div>";
        print "</div><!-- end of header -->
            <div class=\"maincontentLargeHolder\">\n";
        print "<table class='dataTable2' cellpadding=\"1\" cellspacing=\"1\" border=\"0  \" width=\"100%\" valign = \"top\">";
        print "<tbody><tr><td colspan=8>";
        print "<table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"2\" cellpadding=\"0\"><tbody>";

    } elseif ($menu == 'S') {
        print "<table width='100%'><tbody>";

        print "<td width=\"10%\">
           <a href=varekort.php?opener=$opener&returside=$returside&ordre_id=$ordre_id&vare_id=$id&id=$id&fokus=$fokus accesskey=L>
           <button style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">Luk</button></a></td>";

        print "<td width=\"80%\" align='center' style='$topStyle'>Varekort</td>";

        print "<td width=\"10%\" align=\"right\" onClick=\"JavaScript:window.open('../kreditor/kreditorkort.php?returside=../includes/luk.php', '', 'statusbar=no,menubar=no,titlebar=no,toolbar=no,scrollbars=yes,resizable=yes');\">
           <button style='$buttonStyle; width:100%' onMouseOver=\"this.style.cursor='pointer'\">Ny</button></td>";
        print "</tbody></table></td></tr>";

    } else {
        print "<table width='100%'><tbody>";
        print "<td width=\"10%\" $top_bund><a href=varekort.php?{$productNavigationQuery}opener=$opener&returside=$returside&ordre_id=$ordre_id&vare_id=$id&id=$id&fokus=$fokus accesskey=L>Luk</a></td>";
        print "<td width=\"80%\" $top_bund align=\"center\">Varekort</td>";
        print "<td width=\"10%\" $top_bund align=\"right\" onMouseOver=\"this.style.cursor = 'pointer'\"; onClick=\"JavaScript:window.open('../kreditor/kreditorkort.php?returside=../includes/luk.php', '', 'statusbar=no,menubar=no,titlebar=no,toolbar=no,scrollbars=yes,resizable=yes');\"><u>Ny</u></td>";
        print "</tbody></table></td></tr>";
    }
    print "<table width='100%'><tbody>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=kontonr&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Kontonr</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=firmanavn&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Navn</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=addr1&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Adresse</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=addr2&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Adresse2</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=postnr&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Postnr</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=bynavn&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>bynavn</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=land&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>land</b></td>";
    #   print"<td><b><a href=varekort.php?opener=$opener&sort=kontakt&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Kontaktperson</b></td>";
    print "<td><b><a href=varekort.php?{$productNavigationQuery}opener=$opener&sort=tlf&funktion=kontoOpslag&id=$id&returside=$returside&ordre_id=$ordre_id&vare_id=$id&$fokus=$fokus>Telefon</b></td>";
    print " </tr>";

    if (!isset($_GET['sort']))
        $_GET['sort'] = null;
    $sort = $_GET['sort'];
    if (!$sort) {
        $sort = 'firmanavn';
    }

    $q = db_select("select id, kontonr, firmanavn, addr1, addr2, postnr, bynavn, land, kontakt, tlf from adresser where art = 'K' order by $sort", __FILE__ . " linje " . __LINE__);
    while ($row = db_fetch_array($q)) {
        $kontonr = str_replace(" ", "", $row['kontonr']);
        print "<tr>";
        print "<td><a href=varekort.php?{$productNavigationQuery}id=$id&konto_id=$row[id]&returside=$returside&vare_lev_id=$row[id]>$row[kontonr]</a></td>";
        print "<td>$row[firmanavn]</td>";
        print "<td>$row[addr1]</td>";
        print "<td>$row[addr2]</td>";
        print "<td>$row[postnr]</td>";
        print "<td>$row[bynavn]</td>";
        print "<td>$row[land]</td>";
        #       print "<td>$row[kontakt]</td>";
        print "<td>$row[tlf]</td>";
        print "</tr>";
    }

    print "</tbody></table></td></tr></tbody></table>";
    exit;
}
if ($menu == 'T') {
    print "</tbody>
    </table>
    </td></tr>
    <tr><td align = \"center\" valign = \"bottom\">
            <table width=\"75%\" align=\"center\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>
                <td width=\"75%\"><br></td>
            </tbody></table>
    </td></tr>
    </tbody></table></body></html>
    ";
} elseif ($menu == 'S') {
    print "</tbody>
    </table>
    </td></tr>
    </tbody></table></body></html>
    ";
} else {
    print "</tbody>
    </table>
    </td></tr>
    <tr><td align = \"center\" valign = \"bottom\">
            <table width=\"100%\" align=\"center\" border=\"0\" cellspacing=\"0\" cellpadding=\"0\"><tbody>
                <td width=\"100%\" $top_bund><br></td>
            </tbody></table>
    </td></tr>
    </tbody></table></body></html>
    ";
}
if (!$fokus)
    $fokus = "varenr";
print "<script language=\"javascript\">
document.varekort.$fokus.focus();
</script>";
?>
<script>
    // Saldi's message box (javascript/saldi-dialog.js) answers confirm() in a change event with false at once and shows the
    // question. OK sets the new value again and repeats the change, and confirm() then answers true, so OK saves below.
    // The false branch therefore only puts the old value back. A submit the browser starts straight after the change
    // (Enter in the field, or Gem's accesskey, which first moves the focus to Gem) is held, so the answer decides. With
    // Saldi's box a submit is also held while its question is on screen (Gem's accesskey pressed on the open question).
    // The box cancels that click itself as well; the card holds it too, as a browser may still run an older copy of the
    // box from its cache. The first submit after the answer goes through.
    // The browser's own box has the answer already: there only Enter is held, and Gem saves as it did.
    // A user who may only read items has no Gem (MB-62): there OK saves nothing.
    function pcKeepOldValue(field, oldValue) {
        field.value = oldValue;
        const form = field.form;
        if (!form || (!window.SaldiDialog && document.activeElement !== field)) return;
        const unsaved = window.docChange;
        const asking = () => document.querySelector("#sdlg-root [role=alertdialog]") !== null;
        let sameTask = true;
        const hold = (ev) => {
            if (!sameTask && !asking()) { form.removeEventListener("submit", hold, true); return; }
            ev.preventDefault(); ev.stopImmediatePropagation(); window.docChange = unsaved;
        };
        form.addEventListener("submit", hold, true);
        setTimeout(() => { sameTask = false; if (!asking()) form.removeEventListener("submit", hold, true); }, 0);
    }

    const salgspris = document.querySelector("input[name=salgspris]");
    if (salgspris) {
        const oldPrice = salgspris.value;
        // Only verify if old price was not 0 or empty
        if (oldPrice != "" && parseFloat(oldPrice.replace(',','.')) !== 0) { 
            salgspris.addEventListener("change", (e) => {
                if (confirm("Er du sikker på du vil ændre salgsprisen?") == true) {
                    salgspris.value = e.target.value;
                    const form = document.querySelector("[name=saveItem]");
                    if (form) form.click()
                } else {
                    pcKeepOldValue(salgspris, oldPrice);
                }
            })
        }
    }

    const kostpris = document.querySelector("#costPrice");
    if (kostpris) {
        const oldCost = kostpris.value;
        // Only verify if old cost was not 0 or empty
        if (oldCost != "" && parseFloat(oldCost.replace(',','.')) !== 0) {
            kostpris.addEventListener("change", (e) => {
                if (confirm("Er du sikker på du vil ændre kostprisen?") == true) {
                    kostpris.value = e.target.value;
                    const form = document.querySelector("[name=saveItem]");
                    if (form) form.click()
                } else {
                    pcKeepOldValue(kostpris, oldCost);
                }
            })
        }
    }

    const beskrivelse = document.querySelector("input[name=beskrivelse0]");
    if (beskrivelse) {
        const oldDescription = beskrivelse.value;
        // Only verify if old description was not empty
        if (oldDescription != "") {
            beskrivelse.addEventListener("change", (e) => {
                if (confirm("Er du sikker på du vil ændre beskrivelsen?") == true) {
                    beskrivelse.value = e.target.value;
                    const form = document.querySelector("[name=saveItem]");
                    if (form) form.click()
                } else {
                    pcKeepOldValue(beskrivelse, oldDescription);
                }
            })
        }
    }
    function getCookie(cname) {
        let name = cname + "=";
        let decodedCookie = decodeURIComponent(document.cookie);
        let ca = decodedCookie.split(';');
        for (let i = 0; i < ca.length; i++) {
            let c = ca[i];
            while (c.charAt(0) == ' ') {
                c = c.substring(1);
            }
            if (c.indexOf(name) == 0) {
                return c.substring(name.length, c.length);
            }
        }
        return "";
    }
</script>
<script src="../javascript/Sortable.min.js"></script>
<script src="../javascript/stykliste_dragdrop.js"></script>
<style>
.stykliste-drag-handle {
    cursor: grab;
    text-align: center;
    vertical-align: middle;
    width: 20px;
    color: #666;
    font-size: 14px;
    user-select: none;
}
.stykliste-drag-handle:active,
body.is-dragging .stykliste-drag-handle {
    cursor: grabbing;
}
.stykliste-row.sortable-ghost { opacity: 0.4; }
.stykliste-row.sortable-chosen { background-color: #f0f0f0; }
</style>
