<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- lager/lister/ordrestatus.php --- ver 5.1.1 --- 2026.12.14 ---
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
// Copyright (c) 2024-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 17042024 MMK - Added suport for reloading page, and keeping current URI, DELETED old system that didnt work
// 17-10-2024 PBLM - Added link to booking
// 20260807 CL/MS Converted hardcoded Danish UI text to findtekst() calls for multi-language support
// 20260911 LOE SD-685: filter selections are keyed, column setup follows the code.
// 20260923 CDX/PHR Generate warehouse columns and joins once per warehouse across fiscal years.
// 20261013 CL/MJ The Indkoebsordre hover box dates its orders by the expected delivery date (ordrer.levdate) instead of the order date, and says so in the column header.
//                An order without a delivery date is still listed, with a dash for the date.
// 20261030 CL/MJ Text 7636/7637 are now 8407/8408: #921 also adds 7636, and findtekst() keeps the first text a tenant stores for an id.
// 20261103 CL/ASR $permission_key declared for the roles and permissions system, as every page does now; nothing else changed here.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261214 CL/SS MB-222 Vis udgået and the red row use item_is_closed() / item_closed_sql(): only '1' and the old 'on' are discontinued, as on the item card and at the POS.
@session_start();
$s_id = session_id();

$css = "../../css/standard.css?v=20";

include ("../../includes/std_func.php");
require_once __DIR__ . '/../../includes/stdFunc/itemClosed.php';
include ("../../includes/connect.php");
$permission_key = 'lager.varer';
include ("../../includes/online.php");
include ("../../includes/stdFunc/dkDecimal.php");

$valg = "Ordrevisning";
include ("topLineVarer.php");

include (get_relative()."includes/grid.php");

$vatOnItemCard = get_settings_value("vatOnItemCard", "items", "on") == "on"
    ? true : false;

################################################################
#
# Datasetup
#
################################################################

// Columnconfig

$columns = array();

$columns[] =    array(
    "field" => "varenr",
    "headerName" => findtekst('917|Varenr.', $sprog_id),
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=../lager/lister/ordrestatus.php";

        $notes = htmlspecialchars($row['notes'] ?? '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]'><a href='$url'>$value</a></td>";
    },
    "sqlOverride" => "v.varenr"
);
$columns[] =    array(
    "field" => "beskrivelse",
    "headerName" => findtekst('138|Navn', $sprog_id),
    "width" => "3",
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=lister/vareliste.php";

        $notes = htmlspecialchars($row['notes'] ?? '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$value</td>";
    },
    "sqlOverride" => "v.beskrivelse"
);
$columns[] =    array(
    "field" => "trademark",
    "headerName" => findtekst('2015|Varemærke', $sprog_id),
    "hidden" => false,
    "sqlOverride" => "v.trademark"
);
$columns[] =    array(
    "field" => "varegruppe",
    "headerName" => findtekst('429|Varegruppe', $sprog_id),
    "sqlOverride" => "vg.beskrivelse",
    "hidden" => false,
);
$columns[] =    array(
    "field" => "momssats",
    "headerName" => findtekst('1095|Momssats', $sprog_id),
    "width" => "0.5",
    "sqlOverride" => "sm.box2",
    "hidden" => true,
);
$columns[] =    array(
    "field" => "stregkode",
    "headerName" => findtekst('2016|Stregkode', $sprog_id),
    "sqlOverride" => "v.stregkode"
);
$columns[] = array(
    "field" => "leverandør",
    "headerName" => findtekst('951|Leverandør', $sprog_id),
    "width" => "1.5",
    "sqlOverride" => "levs.lev",
    "render" => function ($value, $row, $column) {
        $html = "<td align='$column[align]'>";
        if ($value) {
            foreach (explode("\n", $value) as $lev) {
                list($id, $kontonr, $name) = explode("\t", $lev);
                $url = "../../kreditor/kreditorkort.php?id=$id&returside=../lager/lister/indkøb.php";
                $html .= "<span><a href='$url'>$kontonr</a> : $name</span><br>";
            }
        }
        $html .= "</td>";
        return $html;
    },
);
$columns[] = array(
    "field" => "enhed",
    "headerName" => findtekst('945|Enhed', $sprog_id),
    "width" => "0.5",
    "sqlOverride" => "v.enhed"
);

// Add in_sales_offer field
function renderColumn($value, $row, $column, $type, $idField, $orderField, $amountField, $dateField, $style = "", $dateText = '438|Dato') {
    global $sprog_id;
    if ($value == "0,00" || !$value) {
        return "<td align='$column[align]' style='$style'>0,00</td>";
    }

    // Extract the details for ordrenr, antal, and date from $row
    $ids = $row[$idField];
    $orders = $row[$orderField];
    $amounts = $row[$amountField];
    $dates = $row[$dateField];

    // Create a dropdown with table details
    $details = '';
    // Only the order numbers decide whether there is a table. An order with no date belongs in
    // the list as much as a dated one, and the date list is empty when that is the only order.
    if ($orders) {
        $idList = explode(', ', (string)$ids);
        $ordrenrList = explode(', ', (string)$orders);
        $antalList = explode(', ', (string)$amounts);
        $dateList = explode(', ', (string)$dates);

        $details .= '<table>';
        $details .= '<thead><tr><th>'.findtekst('500|Ordrenr.', $sprog_id).'</th><th>'.findtekst('916|Antal', $sprog_id).'</th><th>'.findtekst($dateText, $sprog_id).'</th><th>('.count($idList).')</th></tr></thead>';
        $details .= '<tbody>';
        foreach ($ordrenrList as $index => $ordrenr) {
            $id = ifset($idList, $index, '');
            $antal = ifset($antalList, $index, '');
            $date = ifset($dateList, $index, '');
            $url = "../../$type/ordre.php?id=$id&returside=../lager/lister/ordrestatus.php";
            $details .= "<tr><td><a href='$url'>$ordrenr</a></td><td>".dkdecimal($antal)."</td><td colspan=2>".($date !== '' ? dkdato($date) : '&ndash;')."</td></tr>";
        }
        $details .= '</tbody></table>';
    }

    // Return the table with hover dropdown
    return "
        <td align='$column[align]' style='$style; position: relative; cursor: context-menu'>
            <b>$value</b>
            <div class='hover-dropdown'>
                $details
            </div>
        </td>";
}

$columns[] = array(
    "field" => "in_sales_offer",
    "headerName" => findtekst('812|Tilbud', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(os.in_sales_offer, 0)",
    "render" => function ($value, $row, $column) {
        return renderColumn($value, $row, $column, 'debitor', 'sales_offer_orders_id', 'sales_offer_orders', 'sales_offer_orders_antal', 'sales_offer_orders_date', 'border-left: 1px black solid');
    }
);
$columns[] = array(
    "field" => "in_sales_order",
    "headerName" => findtekst('605|Ordre', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(os.in_sales_order, 0)",
    "render" => function ($value, $row, $column) {
        return renderColumn($value, $row, $column, 'debitor', 'sales_order_orders_id', 'sales_order_orders', 'sales_order_orders_antal', 'sales_order_orders_date');
    }
);
$columns[] = array(
    "field" => "in_buy_proposal",
    "headerName" => findtekst('954|Indkøbsforslag', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(os.in_buy_proposal, 0)",
    "render" => function ($value, $row, $column) {
        return renderColumn($value, $row, $column, 'kreditor', 'buy_proposal_orders_id', 'buy_proposal_orders', 'buy_proposal_orders_antal', 'buy_proposal_orders_date');
    }
);
$columns[] = array(
    "field" => "in_buy_order",
    "headerName" => findtekst('4986|Indkøbsordre', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(os.in_buy_order, 0)",
    "render" => function ($value, $row, $column) {
        return renderColumn($value, $row, $column, 'kreditor', 'buy_order_orders_id', 'buy_order_orders', 'buy_order_qty', 'buy_order_date', 'border-right: 1px black solid', '8407|Forventet lev. dato');
    }
);



// Prefer the selected fiscal-year name, then the latest available definition.
$query = "SELECT kodenr, beskrivelse FROM grupper WHERE art='LG' ";
$query .= "ORDER BY CASE WHEN fiscal_year=" . (int)$regnaar . " THEN 0 ELSE 1 END, ";
$query .= "COALESCE(fiscal_year,0) DESC, id DESC";
$warehouseRows = array();
$q = db_select($query, __FILE__ . " line " . __LINE__);
while ($row = db_fetch_array($q)) {
    $warehouseNumber = (int)$row['kodenr'];
    if ($warehouseNumber > 0 && !isset($warehouseRows[$warehouseNumber])) {
        $row['kodenr'] = $warehouseNumber;
        $warehouseRows[$warehouseNumber] = $row;
    }
}
ksort($warehouseRows, SORT_NUMERIC);

// Generate each column and SQL alias exactly once, even after a fiscal-year rollover.
$SQLLagerFetch = "";
$SQLLagerJoin  = "";
$lagere = array();

foreach ($warehouseRows as $row) {
    $SQLLagerFetch .= "COALESCE(ls$row[kodenr].beholdning, 0) AS lager$row[kodenr],\n";
    $SQLLagerJoin  .= "LEFT JOIN LagerSummary ls$row[kodenr] ON v.id = ls$row[kodenr].vare_id AND ls$row[kodenr].lager = $row[kodenr]\n";
    $lagere[] = "lager" . $row['kodenr'];

    $columns[] = array(
        "field" => "lager" . $row['kodenr'],
        "headerName" => (string)$row['beskrivelse'],
        "type" => "number",
        "align" => "right",
        "lagerId" => $row['kodenr'],
        "width" => "0.2",
        "sqlOverride" => "COALESCE(ls$row[kodenr].beholdning, 0)",
        "render" => function ($value, $row, $column) {
            if ($row["samlevare"] == "on" || $row["lagerfort"] != "on") {
                return "<td></td>";
            } 
            if (!$value) {
                return "<td align='$column[align]'>0,00</td>";
            }
            if ($value != "0,00") {
                $url = "../lagerflyt.php?lager=$column[lagerId]&vare_id=$row[id]&returside=../lager/lister/vareliste.php";
                return "<td align='$column[align]'><a href='$url'>$value</a></td>";
            } else {
                return "<td align='$column[align]'>$value</td>";
            }
        }
    );
}

// Add lager_total field
$columns[] = array(
    "field" => "lager_total",
    "headerName" => findtekst('2373|I alt', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(ls.lager_total, 0)",
    "render" => function ($value, $row, $column) {
        if ($row["samlevare"] == "on" || $row["lagerfort"] != "on") {
            return "<td></td>";
        } 
        if ($value == "0,00" || !$value) {
            return "<td align='$column[align]'>0,00</td>";
        }
        return "<td align='$column[align]'><b>$value</b></td>";
    }
);

$columns[] = array(
    "field" => "min_lager",
    "headerName" => findtekst('2153|Min.', $sprog_id),
    "type" => "number",
    "align" => "right",
    "hidden" => true,
    "width" => "0.2",
    "sqlOverride" => "v.min_lager",
    "render" => function ($value, $row, $column) {
        if ($row["samlevare"] == "on" || $row["lagerfort"] != "on") {
            return "<td></td>";
        } 
        if ($value == "0,00" || !$value) {
            return "<td align='$column[align]'>0,00</td>";
        }
        return "<td align='$column[align]'><b>$value</b></td>";
    }
);
$columns[] = array(
    "field" => "max_lager",
    "headerName" => findtekst('2154|Maks.', $sprog_id),
    "type" => "number",
    "align" => "right",
    "hidden" => true,
    "width" => "0.2",
    "sqlOverride" => "v.max_lager",
    "render" => function ($value, $row, $column) {
        if ($row["samlevare"] == "on" || $row["lagerfort"] != "on") {
            return "<td></td>";
        } 
        if ($value == "0,00" || !$value) {
            return "<td align='$column[align]'>0,00</td>";
        }
        return "<td align='$column[align]'><b>$value</b></td>";
    }
);
$columns[] = array(
    "field" => "volume_lager",
    "headerName" => "Vol.",
    "type" => "number",
    "hidden" => true,
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "CAST(GREATEST(v.volume_lager, 1) AS NUMERIC)",
    "render" => function ($value, $row, $column) {
        if ($row["samlevare"] == "on" || $row["lagerfort"] != "on") {
            return "<td></td>";
        } 
        if ($value == "1,00" || !$value) {
            return "<td align='$column[align]'>1,00</td>";
        }
        return "<td align='$column[align]'><b>$value</b></td>";
    }
);
$columns[] = array(
    "field" => "genbestil",
    'defaultSort' => true,
    'defaultSortDirection' =>'desc',
    "headerName" => findtekst('4987|Gen.', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "CASE 
            WHEN (COALESCE(ls.lager_total, 0) - COALESCE(os.in_sales_order, 0) 
                + COALESCE(os.in_buy_proposal, 0) + COALESCE(os.in_buy_order, 0)) < v.min_lager THEN
                CEIL(
                    (v.max_lager - 
                     (COALESCE(ls.lager_total, 0) - COALESCE(os.in_sales_order, 0) 
                     + COALESCE(os.in_buy_proposal, 0) + COALESCE(os.in_buy_order, 0))) 
                    / GREATEST(v.volume_lager, 1)
                ) * GREATEST(v.volume_lager, 1)
            ELSE 0
        END::numeric",
    "render" => function ($value, $row, $column) {
        if ($row["samlevare"] == "on" || $row["lagerfort"] != "on") {
            return "<td></td>";
        } 
        if ($value == "0,00" || !$value) {
            return "<td align='$column[align]'>0,00</td>";
        }
        return "<td align='$column[align]'><b>$value</b></td>";
    }
);


$columns[] = array(
    "field" => "sales_last_6_months",
    "headerName" => "6".findtekst('4990|md.', $sprog_id), #6md.
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(ss.sales_last_6_months, 0)",
    "render" => function ($value, $row, $column) {
        return "<td align='{$column['align']}' style='border-left: 1px black solid'>{$value}</td>";
    }
);
$columns[] = array(
    "field" => "sales_last_3_months",
    "headerName" => "3".findtekst('4990|md.', $sprog_id), #3md.
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(ss.sales_last_3_months, 0)",
);
$columns[] = array(
    "field" => "sales_last_1_month",
    "headerName" => "1".findtekst('4990|md.', $sprog_id), #1md.
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(ss.sales_last_1_month, 0)",
    "render" => function ($value, $row, $column) {
        return "<td align='{$column['align']}' style='border-right: 1px black solid'>{$value}</td>";
    }
);

// Continue adding other fields if needed
$columns[] = array(
    "field" => "salgspris",
    "headerName" => findtekst('4988|Salgspris u.m.', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "hidden" => true,
    "sqlOverride" => "v.salgspris"
);
$columns[] = array(
    "field" => "momspris",
    "headerName" => findtekst('949|Salgspris', $sprog_id),
    "description" => "(".strtolower(findtekst('2747|Inkl. moms', $sprog_id)).")",
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "sqlOverride" => "CASE 
        WHEN vg.box7 = 'on' THEN v.salgspris
        ELSE (100+sm.box2::float)/100*v.salgspris
    END"
);

$columns[] = array(
    "field" => "dg",
    "headerName" => findtekst('4989|DG', $sprog_id),
    "type" => "number",
    "align" => "right",
    "sqlOverride" => "
    ROUND(CASE 
               WHEN v.salgspris = 0 THEN 0 
               ELSE (v.salgspris - v.kostpris) / v.salgspris * 100 
           END, 2)",
    "width" => "0.5",
    "valueGetter" => function ($value, $row, $column) {
        return dkdecimal($value, 1)."%";
    },
    "decimalPrecision" => 1,
);

$columns[] = array(
    "field" => "kostpris",
    "headerName" => findtekst('950|Kostpris', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "sqlOverride" => "v.kostpris"
);

// Filtersetup
// TODO: filterName og valgenes "name" står bevidst på dansk. grid.php bruger dem som nøgle
//       til brugerens gemte filtervalg, så en oversættelse nulstiller fluebenene.
$filters = array();

// Vargrupper
$query = "SELECT * FROM grupper WHERE art='VG' AND fiscal_year=$regnaar ORDER BY beskrivelse";
$q = db_select($query, __FILE__ . " line " . __LINE__);
$VGs = array();
while ($row = db_fetch_array($q)) {
    $VGs[] = array(
        "optionKey" => "vg_" . $row["kodenr"],
        "name" => $row["beskrivelse"],
        "checked" => "",
        "sqlOn" => "vg.kodenr = $row[kodenr]",
        "sqlOff" => "",
    );
}
$filters[] = array(
    "filterKey" => "varegrupper",
    "filterName" => "Varegrupper",
#   "filterName" => findtekst('774|Varegrupper', $sprog_id),
    "joinOperator" => "or",
    "options" => $VGs
);

$query = "SELECT kontonr, firmanavn
FROM 
    adresser a
INNER JOIN vare_lev vl ON vl.lev_id = a.id
WHERE 
    art='K'
GROUP BY a.kontonr, a.firmanavn
";
$q = db_select($query, __FILE__ . " line " . __LINE__);
$levs = array();
while ($row = db_fetch_array($q)) {
    $levs[] = array(
        "optionKey" => "lev_" . $row["kontonr"],
        "name" => $row["firmanavn"],
        "checked" => "",
        "sqlOn" => "levs.kontonr_concat LIKE '%$row[kontonr]%'", 
        "sqlOff" => "",
    );
}
$filters[] = array(
    "filterKey" => "leverandorer",
    "filterName" => "Leverandøre",
#   "filterName" => findtekst('988|Leverandører', $sprog_id),
    "joinOperator" => "or",
    "options" => $levs
);

// Misc
$filters[] = array(
    "filterKey" => "misc",
    "filterName" => "Misc",
#   "filterName" => findtekst('782|Diverse', $sprog_id),
    "joinOperator" => "and",
    "options" => array(
        array(
            "optionKey" => "show_discontinued",
            "name" => "Vis udgået",
#           "name" => findtekst('4991|Vis udgået', $sprog_id),
            "checked" => "checked",
            "sqlOn" => "",
            "sqlOff" => "(not " . item_closed_sql('v.lukket') . ")",
        )
    )
);


$data = array(
    "table_name" => "varer",

    "query" => "WITH LagerSummary AS (
    SELECT 
        vare_id,          
        lager,            
        SUM(beholdning) AS beholdning
    FROM lagerstatus
    GROUP BY vare_id, lager
),
levs AS (
    SELECT 
        vl.vare_id, 
        string_agg(a.kontonr::TEXT, ' ') AS kontonr_concat, -- Cast to TEXT
        string_agg(a.id || '\t' || a.kontonr::TEXT || '\t' || a.firmanavn, '\n') AS lev
    FROM 
        vare_lev vl
    LEFT JOIN 
        adresser a 
    ON 
        vl.lev_id = a.id AND a.art = 'K' -- No syntax issue here
    GROUP BY 
        vl.vare_id
),
sales_summary AS (
    SELECT 
        v.id AS vare_id,
        SUM(CASE WHEN subquery.ordredate >= CURRENT_DATE - INTERVAL '1 month' THEN subquery.antal ELSE 0 END) AS sales_last_1_month,
        SUM(CASE WHEN subquery.ordredate >= CURRENT_DATE - INTERVAL '3 months' THEN subquery.antal ELSE 0 END) AS sales_last_3_months,
        SUM(CASE WHEN subquery.ordredate >= CURRENT_DATE - INTERVAL '6 months' THEN subquery.antal ELSE 0 END) AS sales_last_6_months
    FROM varer v
    LEFT JOIN (
        SELECT 
            ol.vare_id, 
            ol.antal, 
            o.ordredate 
        FROM ordrelinjer ol
        INNER JOIN ordrer o 
            ON o.id = ol.ordre_id AND o.art = 'DO'
        WHERE o.ordredate >= CURRENT_DATE - INTERVAL '6 months'
    ) subquery ON v.id = subquery.vare_id
    GROUP BY v.id
),
categorized_orders AS (
    SELECT 
        ol.vare_id AS vare_id,
        ol.id AS linjeid,
        o.ordrenr::text AS ordrenr,
        o.ordrenr AS ordrenr_sort,
        o.id::text AS ordreid,
        o.status AS status,
        o.art AS art,
        ol.antal AS antal,
        ol.leveret AS leveret,
        o.ordredate AS ordredate,
        o.levdate AS levdate,
        CASE 
            WHEN o.status < 1 AND o.art = 'DO' THEN 'sales_offer_qty'
            WHEN o.status < 3 AND o.art = 'DO' THEN 'sales_order_qty'
            WHEN o.status < 1 AND o.art = 'KO' THEN 'buy_proposal_qty'
            WHEN o.status < 3 AND o.art = 'KO' THEN 'buy_order_qty'
        END AS category
    FROM ordrelinjer ol
    INNER JOIN ordrer o 
        ON ol.ordre_id = o.id
    WHERE o.status IN (0,1,2)
),
order_summary AS (
    SELECT 
        vare_id,
        COALESCE(SUM(CASE WHEN category = 'sales_offer_qty' THEN antal ELSE 0 END), 0)                                      AS in_sales_offer,
        STRING_AGG(CASE WHEN category   = 'sales_offer_qty' THEN ordrenr ELSE NULL END, ', ')                               AS sales_offer_orders,
        STRING_AGG(CASE WHEN category   = 'sales_offer_qty' THEN ordreid ELSE NULL END, ', ')                               AS sales_offer_orders_id,
        STRING_AGG(CASE WHEN category   = 'sales_offer_qty' THEN antal::text ELSE NULL END, ', ')                           AS sales_offer_orders_antal,
        STRING_AGG(CASE WHEN category   = 'sales_offer_qty' THEN ordredate::text ELSE NULL END, ', ')                       AS sales_offer_orders_date,

        COALESCE(SUM(CASE WHEN category = 'sales_order_qty' THEN (antal - COALESCE(leveret, 0)) ELSE 0 END), 0)             AS in_sales_order,
        STRING_AGG(CASE WHEN category   = 'sales_order_qty' THEN ordrenr ELSE NULL END, ', ')                               AS sales_order_orders,
        STRING_AGG(CASE WHEN category   = 'sales_order_qty' THEN ordreid ELSE NULL END, ', ')                               AS sales_order_orders_id,
        STRING_AGG(CASE WHEN category   = 'sales_order_qty' THEN (antal - COALESCE(leveret, 0))::text ELSE NULL END, ', ')  AS sales_order_orders_antal,
        STRING_AGG(CASE WHEN category   = 'sales_order_qty' THEN ordredate::text ELSE NULL END, ', ')                       AS sales_order_orders_date,

        COALESCE(SUM(CASE WHEN category = 'buy_proposal_qty' THEN antal ELSE 0 END), 0)                                     AS in_buy_proposal,
        STRING_AGG(CASE WHEN category   = 'buy_proposal_qty' THEN ordrenr ELSE NULL END, ', ')                              AS buy_proposal_orders,
        STRING_AGG(CASE WHEN category   = 'buy_proposal_qty' THEN ordreid ELSE NULL END, ', ')                              AS buy_proposal_orders_id,
        STRING_AGG(CASE WHEN category   = 'buy_proposal_qty' THEN antal::text ELSE NULL END, ', ')                          AS buy_proposal_orders_antal,
        STRING_AGG(CASE WHEN category   = 'buy_proposal_qty' THEN ordredate::text ELSE NULL END, ', ')                      AS buy_proposal_orders_date,

        COALESCE(SUM(CASE WHEN category = 'buy_order_qty' THEN (antal - COALESCE(leveret, 0)) ELSE 0 END), 0)               AS in_buy_order,
        -- renderColumn() zips these four lists by index, so they have to agree on both length
        -- and order. Every one of them carries the same ORDER BY, ending on linjeid, which is
        -- unique - without a unique last key two rows with the same date and order number
        -- could sort differently in one list than in another. COALESCE keeps an undated order
        -- in the date list: STRING_AGG drops NULLs, which would move every later date up onto
        -- the wrong order.
        STRING_AGG(CASE WHEN category   = 'buy_order_qty' THEN ordrenr ELSE NULL END, ', '
            ORDER BY levdate NULLS LAST, ordrenr_sort, linjeid)                                                             AS buy_order_orders,
        STRING_AGG(CASE WHEN category   = 'buy_order_qty' THEN ordreid ELSE NULL END, ', '
            ORDER BY levdate NULLS LAST, ordrenr_sort, linjeid)                                                             AS buy_order_orders_id,
        STRING_AGG(CASE WHEN category   = 'buy_order_qty' THEN (antal - COALESCE(leveret, 0))::text ELSE NULL END, ', '
            ORDER BY levdate NULLS LAST, ordrenr_sort, linjeid)                                                             AS buy_order_qty,
        STRING_AGG(CASE WHEN category   = 'buy_order_qty' THEN COALESCE(levdate::text, '') ELSE NULL END, ', '
            ORDER BY levdate NULLS LAST, ordrenr_sort, linjeid)                                                             AS buy_order_date
    FROM categorized_orders
    GROUP BY vare_id
)
SELECT 
    v.id AS id,                     
    v.varenr AS varenr,             
    v.lukket AS lukket,             
    v.beskrivelse AS beskrivelse,   
    v.trademark AS trademark,       
    v.stregkode AS stregkode,       
    v.enhed AS enhed,               
    v.notes as notes,
    v.notesinternal as notes_internal,
    v.min_lager AS min_lager,
    v.max_lager AS max_lager,
    GREATEST(v.volume_lager, 1) AS volume_lager, -- Pakningsmængde
    v.samlevare AS samlevare,
    vg.box8 AS lagerfort,
    CASE 
        WHEN COALESCE(ls.lager_total, 0) - COALESCE(os.in_sales_order, 0) 
            + COALESCE(os.in_buy_proposal, 0) + COALESCE(os.in_buy_order, 0) < v.min_lager
        THEN GREATEST(
                1,
                FLOOR(
                    (v.max_lager - 
                    (COALESCE(ls.lager_total, 0) - COALESCE(os.in_sales_order, 0) 
                        + COALESCE(os.in_buy_proposal, 0) + COALESCE(os.in_buy_order, 0))
                    ) / GREATEST(v.volume_lager, 1)
                )
            ) * GREATEST(v.volume_lager, 1)
        ELSE 0
    END AS genbestil,

    $SQLLagerFetch
    COALESCE(ls.lager_total, 0) AS lager_total,  
    v.salgspris AS salgspris,       
    v.kostpris AS kostpris,         
    CASE 
        WHEN v.salgspris = 0 THEN 0  
        ELSE (v.salgspris - v.kostpris) / v.salgspris * 100  
    END AS dg,                      
    vg.beskrivelse AS varegruppe,    
    CASE 
        WHEN vg.box7 = 'on' THEN NULL   
        ELSE kp.moms                    
    END AS momsgruppe,                
    CASE 
        WHEN vg.box7 = 'on' THEN NULL   
        ELSE sm.box2                    
    END AS momssats,                  
    CASE 
        WHEN vg.box7 = 'on' THEN v.salgspris  
        ELSE (100 + sm.box2::float) / 100 * v.salgspris  
    END AS momspris,                  
    levs.lev AS leverandør,                         

    COALESCE(ss.sales_last_1_month, 0) AS sales_last_1_month,
    COALESCE(ss.sales_last_3_months, 0) AS sales_last_3_months,
    COALESCE(ss.sales_last_6_months, 0) AS sales_last_6_months,

    COALESCE(os.in_sales_offer, 0) AS in_sales_offer,
    os.sales_offer_orders AS sales_offer_orders,
    os.sales_offer_orders_id AS sales_offer_orders_id,
    os.sales_offer_orders_antal AS sales_offer_orders_antal,
    os.sales_offer_orders_date AS sales_offer_orders_date,

    COALESCE(os.in_sales_order, 0) AS in_sales_order,
    os.sales_order_orders AS sales_order_orders,
    os.sales_order_orders_id AS sales_order_orders_id,
    os.sales_order_orders_antal AS sales_order_orders_antal,
    os.sales_order_orders_date AS sales_order_orders_date,

    COALESCE(os.in_buy_proposal, 0) AS in_buy_proposal,
    os.buy_proposal_orders AS buy_proposal_orders,
    os.buy_proposal_orders_id AS buy_proposal_orders_id,
    os.buy_proposal_orders_antal AS buy_proposal_orders_antal,
    os.buy_proposal_orders_date AS buy_proposal_orders_date,

    COALESCE(os.in_buy_order, 0) AS in_buy_order,
    os.buy_order_orders AS buy_order_orders,
    os.buy_order_orders_id AS buy_order_orders_id,
    os.buy_order_qty AS buy_order_qty,
    os.buy_order_date AS buy_order_date

FROM varer v
$SQLLagerJoin
LEFT JOIN (
    SELECT 
        vare_id, 
        SUM(beholdning) AS lager_total  
    FROM lagerstatus
    GROUP BY vare_id
) ls ON v.id = ls.vare_id
LEFT JOIN grupper vg ON vg.kodenr = v.gruppe AND vg.fiscal_year = $regnaar AND vg.art = 'VG'
LEFT JOIN kontoplan kp ON kp.kontonr::text = vg.box4 AND regnskabsaar = $regnaar AND vg.box7 != 'on'
LEFT JOIN grupper sm 
    ON sm.kodenr::text = 
        CASE 
            WHEN LENGTH(kp.moms) > 1 THEN SUBSTRING(kp.moms FROM 2 FOR LENGTH(kp.moms) - 1)  
            ELSE NULL  
        END
    AND sm.fiscal_year = $regnaar 
    AND sm.art = 'SM'
LEFT JOIN levs ON v.id = levs.vare_id
LEFT JOIN sales_summary ss ON v.id = ss.vare_id
LEFT JOIN order_summary os ON v.id = os.vare_id
WHERE {{WHERE}}
ORDER BY {{SORT}}

",

    'rowStyle' => function ($row) {
        return item_is_closed($row['lukket']) ? "color: #f00;" : "";
    },
    "columns" => $columns,
    "filters" => $filters,
);


print "<div style='width: 100%; height: calc(100vh - 34px - 16px);'>";
create_datagrid("ordrestat", $data);
print "</div>";

?>

<style>
    .hover-dropdown {
        display: none;
        position: absolute;
        top: 100%;
        left: 0;
        background: #fff;
        border: 1px solid #ccc;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
        z-index: 10;
        max-height: 300px;
        overflow: scroll;
    }
    td:hover .hover-dropdown {
        display: block;
    }
    .hover-dropdown table {
        border-collapse: collapse;
        width: 100%;
    }
    .hover-dropdown th, .hover-dropdown td {
        border: 1px solid #ddd;
        padding: 2px;
        text-align: left;
    }
    .hover-dropdown th {
        background-color: #f2f2f2;
    }
</style>

<?php
$steps = array();
$steps[] = array(
    "selector" => "#back-btn",
    "content" => findtekst('2645|Klik her for at vende tilbage til varelisten', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".in_sales_offer,.in_buy_order",
    "content" => findtekst('8408|Ordrestatus viser, hvor mange varer der er i tilbud, ordrer eller indkøbsforslag.<br><br>Hold musen over et beholdningstal for at se, hvilke ordrer varen er inkluderet i. Du får en liste med ordrenumre og datoer. For indkøbsordrer er datoen den forventede leveringsdato.', $sprog_id)
);
$steps[] = array(
    "selector" => ".lager_total",
    "content" => findtekst('2647|Viser hvor mange enheder af varen der er på lager', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".genbestil",
    "content" => findtekst('2648|Her ser du hvor meget systemet anbefaler, at du genbestiller. Dette beregnes ud fra lagerbeholdning, ordrer og andre faktorer.', $sprog_id)
);
$steps[] = array(
    "selector" => ".sales_last_6_months,.sales_last_1_month",
    "content" => findtekst('2649|Se, hvor meget du har solgt af varen i løbet af de sidste 6 måneder, 3 måneder eller den seneste måned', $sprog_id)."."
);

include (get_relative()."includes/tutorial.php");
create_tutorial("vareliste", $steps);

?>