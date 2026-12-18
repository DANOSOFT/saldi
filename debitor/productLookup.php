<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/productLookup.php --- ver 5.1.1 --- 2026-12-18 ---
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
// Product lookup page using grid system for order entry 
// Based on vareliste.php grid implementation
// 20260513 CL/PHR Addet lager_ialt som valghmulighed
// 20260618 CL/PHR replaced lower(vv.variant_type) by lower(vv.variant_type::text) to avoid Fatal error
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261125 CL/MMR SST-1051 Customer orders show items from the active external price list (Prislister).
//                 The chosen one is created as an item before it goes on the order.
// 20261125 CL/MMR SST-1051 An item is only created by POST for an open customer order or credit note.
// 20261125 CL/MMR SST-1051 The price-list message also names a file larger than 20 MB.
// 20261125 CL/MMR SST-1051 The price file is searched record by record (externalPriceListSearch/Find).
// 20261125 CL/MMR SST-1051 The preview converts the exact price text from the helper to a number for display.
// 20261125 CDX/NTR Escape imported catalogue text before the grid adds search highlighting.
// 20261125 CDX/NTR Preserve the selected warehouse through external item creation, selection and failure redirects.
// 20261125 CDX/NTR Route description lookups and their automatic grid search to the description field.
// 20261125 CDX/NTR Keep warehouse context when the grid submits and retry failed creation by item number.
// 20261125 CDX/NTR Use the shared grid text escaping instead of page-specific value getters.
// 20261126 CDX/NTR Normalize legacy search text before JSON encoding and retain a valid JavaScript literal on failure.
// 20261126 CDX/NTR Validate creation CSRF before output and bind each price-list submission to its original tenant.
//                  The controller captures its request before online.php can clear a stale tenant submission.
// 20261126 CDX/NTR Render UTF-8 catalogue strings as entities on legacy pages and submit item numbers explicitly as UTF-8.
// 20261126 CDX/NTR Keep creation responses free of classic-menu and stale-tenant output before status headers.
// 20261126 CDX/NTR Decode browser search fields in their submitted charset and retain database-encoded order fallbacks.
// 20261218 CL/MMR SST-1163 The automatic search tells jsString() that the search term is ISO-8859-15, as before, now that jsString() reads other LATIN9 text as Windows-1252.
@session_start();
$s_id = session_id();
$priceListPost = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['plVarenr']);
$priceListItemNo = $_POST['plVarenr'] ?? '';
$priceListAccount = $_POST['thisDb'] ?? null;
if ($priceListPost) {
    require_once(__DIR__ . '/../includes/permissions.php');
    perm_require_post_csrf(false);
    if (!is_string($priceListItemNo) || $priceListItemNo === '' || !is_string($priceListAccount) || $priceListAccount === '') {
        http_response_code(400);
        print '<p>400</p>';
        exit;
    }
    // Authenticate creation POSTs without page output.
    $header = 'nix';
    $bg = 'nix';
    // This controller checks the captured tenant after authentication, before any write or output.
    unset($_POST['thisDb']);
    ob_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$css = "../css/standard.css?v=20";

$include_start = microtime(true);
include("../includes/std_func.php");
include("../includes/connect.php");
$permission_key = 'debitor.ordre';
include("../includes/online.php");
if ($priceListPost) {
    ob_end_clean();
    header('Content-Type: text/html; charset=UTF-8');
}
if ($priceListPost && $priceListAccount !== $db) {
    if (!headers_sent()) {
        http_response_code(409);
    }
    print '<p>Regnskabet er skiftet. Åbn vareopslaget igen.</p>';
    exit;
}
include("../includes/stdFunc/dkDecimal.php");
include("../includes/ordrefunc.php");

// Get parameters from order page
$id = if_isset($_GET, NULL, 'id');
$art = if_isset($_GET, NULL, 'art');
$sort = if_isset($_GET, NULL, 'sort');
$fokus = if_isset($_GET, NULL, 'fokus');
$vis_kost = if_isset($_GET, NULL, 'vis_kost');
$ref = if_isset($_GET, NULL, 'ref');
$find = if_isset($_GET, NULL, 'find');
if (($_GET['find_encoding'] ?? '') === 'browser') {
    require_once(__DIR__ . '/../includes/orderFuncIncludes/externalPriceList.php');
    $find = externalPriceListDatabaseText(externalPriceListSearchTerm(['find' => (string) $find], 'find')) ?? '';
}
$bordnr = if_isset($_GET, NULL, 'bordnr');
$afd_lager = if_isset($_GET, NULL, 'lager');
$priceListWarehouseParam = '&lager=' . urlencode((string) $afd_lager);

// Get VAT settings from settings table
$vatPrivateCustomers = get_settings_value("vatPrivateCustomers", "ordre", "");
$vatBusinessCustomers = get_settings_value("vatBusinessCustomers", "ordre", "");

// Handle product selection - redirect back to order
if (isset($_GET['vare_id'])) {
    $vare_id = $_GET['vare_id'];
    $href = ($art == 'PO') ? "pos_ordre.php" : "ordre.php";
    $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
    $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
    $vsc_param = (isset($_GET['vsc']) && $_GET['vsc']) ? "&vsc=" . urlencode($_GET['vsc']) : "";
    $url = "$href?id=$id&vare_id=$vare_id&fokus=$fokus$bordnr_param$lager_param$vsc_param";
    header("Location: $url");
    exit;
}

// Handle multiple item insertion
if (isset($_GET['insertItems']) && isset($_GET['vare_id']) && isset($_GET['antal'])) {
    $href = ($art == 'PO') ? "pos_ordre.php" : "ordre.php";
    $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
    $url = "$href?id=$id&fokus=$fokus$bordnr_param";
    // Add items as query parameters
    $vare_ids = is_array($_GET['vare_id']) ? $_GET['vare_id'] : array($_GET['vare_id']);
    $antals = is_array($_GET['antal']) ? $_GET['antal'] : array($_GET['antal']);
    foreach ($vare_ids as $idx => $vare_id) {
        if (isset($antals[$idx]) && $antals[$idx] > 0) {
            $url .= "&vare_id[]=$vare_id&antal[]=" . $antals[$idx];
        }
    }
    header("Location: $url");
    exit;
}

// SST-1051: an item chosen from the active external price list (POST) is created in the item file, then added like
// any other chosen item. Only for an open customer order (or credit note) that exists.
if ($priceListPost) {
    $orderId = (int) $id;
    include_once(__DIR__ . '/../includes/orderFuncIncludes/externalPriceList.php');
    $selection = externalPriceListSelectItem($orderId, $priceListItemNo);
    if ($selection['status'] !== 200) {
        http_response_code(400);
        print "<script>alert(" . json_encode("Varer fra prislisten kan kun sættes på en åben kundeordre.") . "); history.back();</script>";
        exit;
    }
    $newItemId = $selection['itemId'];
    if ($newItemId) {
        header("Location: ordre.php?id=$orderId&vare_id=$newItemId&fokus=" . urlencode((string) $fokus) . $priceListWarehouseParam);
        exit;
    }
    $backUrl = "productLookup.php?id=$orderId&art=" . urlencode($selection['art']) . "&fokus=" . urlencode((string) $fokus) . $priceListWarehouseParam;
    $searchEncoding = ($GLOBALS['db_encode'] ?? 'UTF8') === 'UTF8' ? 'UTF-8' : 'Windows-1252';
    $retryItemNo = mb_convert_encoding($priceListItemNo, $searchEncoding, 'UTF-8');
    $backUrl .= '&' . http_build_query(array('search' => array("productLookup$orderId" => array('varenr' => $retryItemNo, 'beskrivelse' => ''))));
    $message = "Varen $priceListItemNo kunne ikke oprettes fra prislisten. Tjek at prislisten har en varegruppe, og at varen findes i prisfilen.";
    print "<script>alert(" . json_encode($message) . "); window.location.href = " . json_encode($backUrl) . ";</script>";
    exit;
}

// Clear old grid state
db_modify("DELETE FROM datatables WHERE tabel_id='productLookup$id' AND user_id='$bruger_id'", __FILE__ . " linje " . __LINE__);

// Set default values
if (!$sort) {
    if ($bruger_id) {
        $qtxt = "select var_value from settings where var_name='itemLookup' and var_grp='deb_order' and user_id='$bruger_id'";
        if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            $sort = $r['var_value'];
            if ($sort == "ordredate") {
                $sort = "varenr";
            }
        } else {
            $sort = 'beskrivelse';
        }
    } else {
        $sort = 'beskrivelse';
    }
}

if (!$fokus) {
    $fokus = 'varenr';
}

if (!$ref) {
    $ref = $brugernavn;
}

// Load order/customer VAT context if possible
$kontotype = NULL;
if ($id) {
    $order_qtxt = "SELECT o.art, o.ref, o.momssats, a.kontotype
                   FROM ordrer o
                   LEFT JOIN adresser a ON a.id = o.konto_id
                   WHERE o.id = '$id'";
    if ($r = db_fetch_array(db_select($order_qtxt, __FILE__ . " linje " . __LINE__))) {
        if (!$art) $art = $r['art'];
        if (!$ref) $ref = $r['ref'];
        if (!isset($momssats) || $momssats === '' || $momssats === NULL) {
            $momssats = $r['momssats'];
        }
        $kontotype = $r['kontotype'];
    }
}

// Get department and warehouse info
$afd = 0;
if (!$afd && $ref) {
    $qtxt = "select ansatte.afd from ansatte where navn='$ref'";
    ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $afd = $r['afd'] : $afd = 0;
    if (!$afd) {
        $qtxt = "select ansat_id from brugere where brugernavn='$ref'";
        ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $ansat_id = $r['ansat_id'] : $ansat_id = 0;
        $qtxt = "select afd from ansatte where id='$ansat_id'";
        ($ansat_id && $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) ? $afd = $r['afd'] : $afd = 0;
    }
}

$lager = NULL;
if ($afd) {
    $qtxt = "select box1 from grupper where kodenr='$afd' and art = 'AFD'";
    $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
    $lager = (int) $r['box1'];
    if (!$lager) {
        $qtxt = "select kodenr from grupper where box1='$afd' and art = 'LG'";
        $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
        $lager = (int) $r['kodenr'];
    }
}

// Get order info if id is provided
if ($id && (!$art || !$ref)) {
    $r = db_fetch_array(db_select("select art,ref from ordrer where id='$id'", __FILE__ . " linje " . __LINE__));
    if (!$art) $art = $r['art'];
    if (!$ref) $ref = $r['ref'];
}

if ($art == 'PO' && !strpos($_SERVER['PHP_SELF'], 'pos_ordre')) {
    $art = 'DO';
}

// Set VAT behavior and rate for lookup display
if ($art == 'PO') {
    $incl_moms = 'on';
} else {
    if ($kontotype == 'erhverv') {
        $incl_moms = $vatBusinessCustomers;
    } else {
        $incl_moms = $vatPrivateCustomers;
    }
}
if (!isset($momssats) || $momssats === '' || $momssats === NULL) {
    if ($id) {
        $momssats = find_momssats($id, NULL);
    }
}
if ($momssats === '' || $momssats === NULL) {
    $momssats = 25; // Fallback VAT rate
}

// Determine href for return links
if ($art == 'DO' || $art == 'DK') {
    $href = "ordre.php";
    $kundeordre = findtekst(1092, $sprog_id);
    $title = "$kundeordre $id - Vareopslag";
} elseif ($art == 'PO') {
    $href = "pos_ordre.php";
    $title = "POS ordre $id - Vareopslag";
} else {
    $href = "ordre.php";
    $title = "Vareopslag";
}

// Include header
if ($art == 'DO' || $art == 'DK') {
    sidehoved($id, "../debitor/ordre.php", "../lager/varekort.php", $fokus, $title);
} elseif ($art == 'PO') {
    // POS order header would go here if needed
}

// Include grid system
include(get_relative() . "includes/grid.php");

// Get VAT-free groups
$momsfri = array();
$x = 0;
$q = db_select("select kodenr from grupper where art='VG' and box7 = 'on' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
    $momsfri[$x] = $r['kodenr'];
    $x++;
}

// Get warehouses - use GROUP BY to ensure unique warehouse numbers
$lg_nr = array();
$lg_navn = array();
$seen_kodenr = array(); // Track seen warehouse numbers to prevent duplicates
$x = 0;
$q = db_select("select beskrivelse,kodenr from grupper where art = 'LG' GROUP BY kodenr, beskrivelse order by kodenr", __FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)) {
    // Only add if we haven't seen this kodenr before
    if (!in_array($r['kodenr'], $seen_kodenr)) {
        $lg_navn[$x] = $r['beskrivelse'];
        $lg_nr[$x] = $r['kodenr'];
        $seen_kodenr[] = $r['kodenr'];
        $x++;
    }
}

// Column configuration
$columns = array();

// Varenr column
$columns[] = array(
    "field" => "varenr",
    "headerName" => "Varenr",
    "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager) {
        $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
        $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
        $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
        $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
        $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
        $alias = htmlspecialchars($row['varenr_alias'] ? $row['varenr_alias'] : '', ENT_QUOTES, 'UTF-8');
        $stregkode = htmlspecialchars($row['stregkode'] ? $row['stregkode'] : '', ENT_QUOTES, 'UTF-8');
        $variant_label = $row['vv_variant_text'] ? " <small style='color:#666'>(" . htmlspecialchars($row['vv_variant_text'], ENT_QUOTES, 'UTF-8') . ")</small>" : "";
        return "<td align='$column[align]' onclick=\"event.preventDefault(); window.location.href='$url'\" style='cursor:pointer'><a href='$url' onclick=\"event.stopPropagation();\">$value</a>$variant_label<span style='display:none;'>$alias $stregkode</span></td>";
    },
    "sqlOverride" => "v.varenr",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "(lower(v.varenr) like '%$word%' or lower(v.varenr_alias) like '%$word%' or lower(v.stregkode) like '%$word%' or lower(v.beskrivelse) like '%$word%' or lower(vv.variant_stregkode) like '%$word%' or lower(vv.variant_type::text) like '%$word%' or lower(vv.variant_text) like '%$word%')";
            }
        }
        return !empty($conditions) ? "(" . implode(" AND ", $conditions) . ")" : "1=1";
    },
);

// Enhed column
$columns[] = array(
    "field" => "enhed",
    "headerName" => "Enhed",
    "width" => "0.5",
    "sqlOverride" => "v.enhed",
    "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager) {
        $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
        $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
        $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
        $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
        $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
        return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$value</td>";
    },
);

// Beskrivelse column
$columns[] = array(
    "field" => "beskrivelse",
    "headerName" => "Beskrivelse",
    "width" => "3",
    "sqlOverride" => "v.beskrivelse",
    "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager) {
        $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
        $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
        $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
        $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
        $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
        $variant_label = $row['vv_variant_text'] ? " <small style='color:#666'>(" . htmlspecialchars($row['vv_variant_text'], ENT_QUOTES, 'UTF-8') . ")</small>" : "";
        return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$value$variant_label</td>";
    },
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "(lower(v.beskrivelse) like '%$word%' or lower(v.trademark) like '%$word%' or lower(v.stregkode) like '%$word%' or lower(vv.variant_stregkode) like '%$word%' or lower(vv.variant_text) like '%$word%')";
            }
        }
        return !empty($conditions) ? "(" . implode(" AND ", $conditions) . ")" : "1=1";
    },
);

// Salgspris column
$columns[] = array(
    "field" => "salgspris",
    "headerName" => "Salgspris",
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "sqlOverride" => "COALESCE(vv.variant_salgspris, v.salgspris)",
    "valueGetter" => function ($value, $row, $column) {
        return $value;
    },
    "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager, $incl_moms, $momssats, $momsfri) {
        $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
        $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
        $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
        $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
        $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
        $basePrice = is_numeric($value) ? (float) $value : (float) str_replace(',', '.', $value);
        if ($incl_moms && !in_array($row['gruppe'], $momsfri)) {
            $salgspris = $basePrice + $basePrice * $momssats / 100;
        } else {
            $salgspris = $basePrice;
        }
        $formatted = dkdecimal($salgspris, 2);
        return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$formatted</td>";
    },
);

// Warehouse columns (if multiple warehouses)
$SQLLagerFetch = "";
$SQLLagerJoin = "";
$SQLLagerTotalParts = array();
$used_lager_aliases = array(); // Track used aliases to prevent duplicates
if (count($lg_nr) > 1) {
    foreach ($lg_nr as $lg_idx => $lg_kodenr) {
        // Ensure unique alias - use index if duplicate kodenr
        $alias_key = "ls" . $lg_kodenr;
        if (in_array($alias_key, $used_lager_aliases)) {
            $alias_key = "ls" . $lg_kodenr . "_" . $lg_idx;
        }
        $used_lager_aliases[] = $alias_key;
        
        $columns[] = array(
            "field" => "lager" . $lg_kodenr,
            "headerName" => (string) $lg_navn[$lg_idx],
            "type" => "number",
            "align" => "right",
            "width" => "0.2",
            "searchable" => true,
            "decimalPrecision" => 2,
            "sqlOverride" => "COALESCE($alias_key.beholdning, 0)",
            "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $lg_kodenr) {
                $lagerId = $column['lagerId'];
                $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
                $lager_param = "&lager=$lg_kodenr";
                $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
                $url = "$href?id=$id&vare_id=$row[id]&fokus=$fokus$bordnr_param$lager_param$vsc_param";
                if ($row["samlevare"] == "on") {
                    return "<td></td>";
                }
                if (!$value) {
                    return "<td align='$column[align]'>0,00</td>";
                }
                $formatted = dkdecimal($value, 2);
                return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'><a href='$url'>$formatted</a></td>";
            },
            "generateSearch" => function ($column, $term) use ($alias_key) {
                $field = "COALESCE($alias_key.beholdning, 0)";
                $term = db_escape_string($term);
                // Check for number range (e.g., "10:50" or "10,50")
                if (strstr($term, ':') || strstr($term, ',')) {
                    $term = str_replace(',', ':', $term);
                    list($num1, $num2) = explode(":", $term, 2);
                    return "round({$field}::numeric, 2) >= '".usdecimal($num1)."' 
                            AND 
                            round({$field}::numeric, 2) <= '".usdecimal($num2)."'";
                } else {
                    $term = usdecimal($term);
                    return "round({$field}::numeric, 2) >= $term 
                            AND 
                            round({$field}::numeric, 2) <= $term";
                }
            },
            "lagerId" => $lg_kodenr,
        );
        $SQLLagerFetch .= "COALESCE($alias_key.beholdning, 0) AS lager$lg_kodenr,\n";
        $SQLLagerJoin .= "LEFT JOIN lagerstatus $alias_key ON v.id = $alias_key.vare_id AND $alias_key.lager = $lg_kodenr\n";
        $SQLLagerTotalParts[] = "COALESCE($alias_key.beholdning, 0)";
    }
    // I alt column - sum of all warehouses
    $totalExpr = "(" . implode(" + ", $SQLLagerTotalParts) . ")";
    $SQLLagerFetch .= "$totalExpr AS lager_ialt,\n";
    $columns[] = array(
        "field" => "lager_ialt",
        "headerName" => "I alt",
        "type" => "number",
        "align" => "right",
        "width" => "0.2",
        "searchable" => false,
        "decimalPrecision" => 2,
        "sqlOverride" => $totalExpr,
        "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager) {
            $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
            $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
            $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
            $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
            $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
            if ($row["samlevare"] == "on") {
                return "<td></td>";
            }
            $formatted = dkdecimal($value, 2);
            return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'><strong>$formatted</strong></td>";
        },
    );
} else {
    // Single warehouse - show total inventory
    $columns[] = array(
        "field" => "beholdning",
        "headerName" => "Beholdning",
        "type" => "number",
        "align" => "right",
        "width" => "0.5",
        "searchable" => true,
        "decimalPrecision" => 2,
        "sqlOverride" => "COALESCE(v.beholdning, 0)",
        "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager) {
            $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
            $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
            $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
            $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
            $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
            // Calculate reserved items
            $reserveret = 0;
            $vare_id = $row['id'];
            $q2 = db_select("select * from batch_kob where vare_id='$vare_id' and rest > 0", __FILE__ . " linje " . __LINE__);
            while ($r2 = db_fetch_array($q2)) {
                $q3 = db_select("select * from reservation where batch_kob_id=$r2[id]", __FILE__ . " linje " . __LINE__);
                while ($r3 = db_fetch_array($q3))
                    $reserveret = $reserveret + $r3['antal'];
            }
            $formatted = dkdecimal($value, 2);
            $title = $reserveret > 0 ? " title='Reserveret: $reserveret'" : "";
            return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'$title>$formatted</td>";
        },
        "generateSearch" => function ($column, $term) {
            $field = "COALESCE(v.beholdning, 0)";
            $term = db_escape_string($term);
            // Check for number range (e.g., "10:50" or "10,50")
            if (strstr($term, ':') || strstr($term, ',')) {
                $term = str_replace(',', ':', $term);
                list($num1, $num2) = explode(":", $term, 2);
                return "round({$field}::numeric, 2) >= '".usdecimal($num1)."' 
                        AND 
                        round({$field}::numeric, 2) <= '".usdecimal($num2)."'";
            } else {
                $term = usdecimal($term);
                return "round({$field}::numeric, 2) >= $term 
                        AND 
                        round({$field}::numeric, 2) <= $term";
            }
        },
    );
}

// Kostpris column (if vis_kost is on)
if ($vis_kost == 'on') {
    $columns[] = array(
        "field" => "kostpris",
        "headerName" => "Kostpris",
        "type" => "number",
        "align" => "right",
        "width" => "0.5",
        "sqlOverride" => "(SELECT kostpris FROM vare_lev WHERE vare_id = v.id ORDER BY posnr LIMIT 1)",
        "render" => function ($value, $row, $column) use ($href, $id, $fokus, $bordnr, $afd_lager) {
            $bordnr_param = ($bordnr) ? "&bordnr=$bordnr" : "";
            $lager_param = ($afd_lager) ? "&lager=$afd_lager" : "";
            $fokus_param = ($fokus) ? "&fokus=$fokus" : "";
            $vsc_param = ($row['vv_stregkode']) ? "&vsc=" . urlencode($row['vv_stregkode']) : "";
            $url = "$href?id=$id&vare_id=$row[id]$fokus_param$bordnr_param$lager_param$vsc_param";
            $formatted = dkdecimal($value, 2);
            return "<td align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$formatted</td>";
        },
    );
}

// Build base query - grid system will add WHERE and SORT
$query = "SELECT
    v.id AS id,
    v.varenr AS varenr,
    v.varenr_alias AS varenr_alias,
    v.stregkode AS stregkode,
    v.enhed AS enhed,
    v.beskrivelse AS beskrivelse,
    v.trademark AS trademark,
    COALESCE(vv.variant_salgspris, v.salgspris) AS salgspris,
    v.beholdning AS beholdning,
    v.gruppe AS gruppe,
    v.samlevare AS samlevare,
    vv.id AS vv_id,
    vv.variant_stregkode AS vv_stregkode,
    vv.variant_text AS vv_variant_text,
    $SQLLagerFetch
    (SELECT kostpris FROM vare_lev WHERE vare_id = v.id ORDER BY posnr LIMIT 1) AS kostpris
FROM varer v
LEFT JOIN variant_varer vv ON vv.vare_id = v.id AND vv.variant_stregkode IS NOT NULL AND vv.variant_stregkode != ''
$SQLLagerJoin
WHERE v.lukket != '1' AND {{WHERE}}
ORDER BY {{SORT}}";

// Grid data configuration
$data = array(
    "table_name" => "varer",
    "query" => $query,
    "columns" => $columns,
    "filters" => array(), // Can add filters later if needed
);

// SST-1051: matching rows from the active external price list, above the item grid
if ($art == 'DO' || $art == 'DK') {
    include_once(__DIR__ . '/../includes/orderFuncIncludes/externalPriceList.php');
    $priceList = externalPriceListActive();
    $gridSearch = if_array(if_array($_GET, 'search'), "productLookup$id");
    $searchItemNo = externalPriceListSearchTerm($gridSearch, 'varenr', $fokus === 'beskrivelse' ? '' : (string) $find);
    $searchText = externalPriceListSearchTerm($gridSearch, 'beskrivelse', $fokus === 'beskrivelse' ? (string) $find : '');
    if ($priceList && ($searchItemNo !== '' || $searchText !== '')) {
        $priceListFound = externalPriceListSearch($priceList, $searchItemNo, $searchText);
        print "<div id='priceListMatches' style='margin: 4px 8px 8px 8px; max-height: 35vh; overflow: auto;'>";
        print "<b>Fra prislisten " . externalPriceListHtml($priceList['name']) . "</b>";
        if ($priceListFound === null) {
            print "<div style='color: #a00;'>Prisfilen kunne ikke bruges. Den kunne ikke hentes, er større end 20 MB eller mangler en af kolonnerne varenr, kostpris og salgspris.</div>";
        } else {
            $priceListGroup = externalPriceListGroup($priceList);
            if (!$priceListFound) {
                print "<div>Ingen nye varer i prislisten matcher søgningen.</div>";
            } else {
                print "<table style='width: 100%; border-collapse: collapse; table-layout: auto;'>";
                print "<tr style='display: table-row;'><th style='text-align: left; padding: 2px 6px;'>Varenr</th><th style='text-align: left; padding: 2px 6px;'>Enhed</th><th style='text-align: left; padding: 2px 6px;'>Beskrivelse</th><th style='text-align: right; padding: 2px 6px;'>Salgspris</th><th></th></tr>";
                foreach ($priceListFound as $priceListRow) {
                    $chooseUrl = "productLookup.php?id=" . (int) $id . "&art=" . urlencode((string) $art) . "&fokus=" . urlencode((string) $fokus) . $priceListWarehouseParam;
                    print "<tr style='display: table-row;'>";
                    print "<td style='padding: 2px 6px;'>" . externalPriceListHtml($priceListRow['varenr']) . "</td>";
                    print "<td style='padding: 2px 6px;'>" . externalPriceListHtml($priceListRow['enhed']) . "</td>";
                    print "<td style='padding: 2px 6px;'>" . externalPriceListHtml($priceListRow['beskrivelse']) . "</td>";
                    $priceListPrice = (float) $priceListRow['salgspris'];
                    if ($incl_moms && !in_array($priceListGroup, $momsfri)) {
                        $priceListPrice = $priceListPrice * (1 + (float) $momssats / 100);
                    }
                    print "<td style='text-align: right; padding: 2px 6px;'>" . dkdecimal($priceListPrice, 2) . "</td>";
                    print "<td style='text-align: right; padding: 2px 6px;'><form method='post' accept-charset='UTF-8' action='" . htmlspecialchars($chooseUrl) . "' style='margin: 0;'><input type='hidden' name='plVarenr' value='" . externalPriceListHtml($priceListRow['varenr']) . "'><input type='hidden' name='csrf_token' value='" . htmlspecialchars($_SESSION['csrf_token']) . "'><input type='hidden' name='thisDb' value='" . htmlspecialchars($db) . "'><input type='submit' value='Opret og v&#230;lg'></form></td>";
                    print "</tr>";
                }
                print "</table>";
            }
        }
        print "</div>";
    }
}

// Render grid
print "<div style='width: 100%; height: calc(100vh - 34px - 16px);'>";
create_datagrid("productLookup$id", $data);
print "</div>";

// Add JavaScript for ESC key to return to order and to preserve order context in links
print "<script type=\"text/javascript\" src=\"https://code.jquery.com/jquery-latest.min.js\"></script>\n";
print "<script language=\"javascript\" type=\"text/javascript\" src=\"../javascript/arrowkey.js\"></script>\n";
print "<script type=\"text/javascript\">
    $(document).ready(function () {
        // Store order context
        var orderContext = {
            id: '$id',
            art: '$art',
            fokus: '$fokus',
            bordnr: '$bordnr',
            lager: '$afd_lager',
            href: '$href'
        };
        
        // Intercept all product links to ensure they include order context
        $(document).on('click', '#datatable-productLookup$id a[href*=\"vare_id\"]', function(e) {
            e.preventDefault();
            e.stopPropagation();
            var href = $(this).attr('href');
            
            // Parse the href to extract the file and query string
            var parts = href.split('?');
            var file = parts[0];
            var queryString = parts[1] || '';
            
            // Parse query parameters
            var params = {};
            if (queryString) {
                queryString.split('&').forEach(function(param) {
                    var keyValue = param.split('=');
                    if (keyValue.length === 2) {
                        params[decodeURIComponent(keyValue[0])] = decodeURIComponent(keyValue[1]);
                    }
                });
            }
            
            // Ensure order context is preserved, but don't override lager if it's already in the URL
            params.id = orderContext.id;
            if (orderContext.art) params.art = orderContext.art;
            if (orderContext.fokus) params.fokus = orderContext.fokus;
            if (orderContext.bordnr) params.bordnr = orderContext.bordnr;
            // Only set lager if it's not already in the URL (preserve warehouse-specific lager from clicked link)
            if (!params.lager && orderContext.lager) {
                params.lager = orderContext.lager;
            }
            
            // Reconstruct the URL
            var paramPairs = [];
            for (var key in params) {
                if (params.hasOwnProperty(key)) {
                    paramPairs.push(encodeURIComponent(key) + '=' + encodeURIComponent(params[key]));
                }
            }
            var newUrl = file + '?' + paramPairs.join('&');
            window.location.href = newUrl;
            return false;
        });
        
        // Also handle row clicks
        $(document).on('click', '#datatable-productLookup$id td[onclick*=\"vare_id\"]', function(e) {
            var onclick = $(this).attr('onclick');
            if (onclick && onclick.indexOf('vare_id') > -1) {
                e.preventDefault();
                e.stopPropagation();
                // Extract the full URL from onclick
                var urlMatch = onclick.match(/window\.location\.href=['\"]([^'\"]+)['\"]/);
                if (urlMatch) {
                    // Use the URL directly from onclick (it already has the correct lager parameter)
                    window.location.href = urlMatch[1];
                } else {
                    // Fallback: construct URL manually
                    var match = onclick.match(/vare_id=([^&'\"]+)/);
                    if (match) {
                        var vare_id = match[1];
                        var lagerMatch = onclick.match(/lager=([^&'\"]+)/);
                        var url = orderContext.href + '?id=' + orderContext.id + '&vare_id=' + vare_id;
                        if (orderContext.fokus) url += '&fokus=' + orderContext.fokus;
                        if (orderContext.bordnr) url += '&bordnr=' + orderContext.bordnr;
                        // Use lager from onclick if present, otherwise use orderContext.lager
                        if (lagerMatch) {
                            url += '&lager=' + lagerMatch[1];
                        } else if (orderContext.lager) {
                            url += '&lager=' + orderContext.lager;
                        }
                        window.location.href = url;
                    }
                }
                return false;
            }
        });
        
        // ESC key to return to order
        $('input[type=\"text\"],textarea,a[href]').keyup(function (e) {
            if (e.which === 27) {
                window.location.href = orderContext.href + '?id=' + orderContext.id;
            }
        });
        
        // Preserve order context in grid form by adding hidden fields
        var form = $('#datatable-wrapper-productLookup$id form');
        if (form.length) {
            if (!form.find('input[name=\"id\"]').length) {
                form.append('<input type=\"hidden\" name=\"id\" value=\"' + orderContext.id + '\">');
            }
            if (orderContext.art && !form.find('input[name=\"art\"]').length) {
                form.append('<input type=\"hidden\" name=\"art\" value=\"' + orderContext.art + '\">');
            }
            if (orderContext.fokus && !form.find('input[name=\"fokus\"]').length) {
                form.append('<input type=\"hidden\" name=\"fokus\" value=\"' + orderContext.fokus + '\">');
            }
            if (orderContext.bordnr && !form.find('input[name=\"bordnr\"]').length) {
                form.append('<input type=\"hidden\" name=\"bordnr\" value=\"' + orderContext.bordnr + '\">');
            }
            if (orderContext.lager && !form.find('input[name=\"lager\"]').length) {
                form.append('<input type=\"hidden\" name=\"lager\" value=\"' + orderContext.lager + '\">');
            }
        }
        // Match the order's item-number or description lookup, including its automatic grid search.
        // On LATIN9 the term is ISO-8859-15 on both paths: externalPriceListDatabaseText() for browser input, and the
        // database fallback holds item text that the catalogue stores as ISO-8859-15 (€ is 0xA4).
        var findParam = " . (jsString(array((string) $find), 'ISO-8859-15') ?: '""') . ";
        if (findParam) {
            var searchInput = $('input[name=\"search[productLookup" . $id . "][" . ($fokus === 'beskrivelse' ? 'beskrivelse' : 'varenr') . "]\"]');
            if (searchInput.length && !searchInput.val()) {
                searchInput.val(findParam);
                // Auto-submit the form to trigger the search
                searchInput.closest('form').submit();
            }
        }
    });
</script>";
?>
