<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- lager/lister/vareliste.php --- ver 5.1.1 --- 2026.12.14 ---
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
// 20240417 MMK  - Added suport for reloading page, and keeping current URI, DELETED old system that didnt work
// 20241017 PBLM - Added link to booking
// 20250526 LOE  - Sets v.lukket to '' instead of v.lukket.
// 20250617 PBLM - Fixed bug where you could not search for leverandør in vareliste.
// 20260213 LOE  - Added returside as variable used in topLineVarer.php and optimized search with supplied varenr.
// 20260415 LOE  - Added Categories column with search functionality in vareliste. 
// 20260908 CDX/LH Keep missing stock blank while preserving numeric stock search and sorting (SST-767).
// 20260910 CDX/PHR Added optional purchased and sold quantity totals from the purchase/sales report sources.
// 20260911 LOE SD-685: filter selections are keyed, column setup follows the code.
// 20260916 CDX/LH Sort DG by its selected alias so DISTINCT queries accept the expression.
// 20260924 CDX/PHR Match the DG sort expression to the DISTINCT select expression.
// 20261005 CDX/PHR Add total webshop stock synchronization to the item-list action dropdown.
// 20261026 LOE MB-65: assign module 9 so the Items right is consulted before the page opens.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261214 CL/SS MB-222 Vis udgået and the red row use item_is_closed() / item_closed_sql(): only '1' and the old 'on' are discontinued, as on the item card and at the POS.
@session_start();
$s_id = session_id();

$css = "../../css/standard.css?v=20";

$include_start = microtime(true);
include("../../includes/std_func.php");
require_once __DIR__ . '/../../includes/stdFunc/itemClosed.php';
include("../../includes/connect.php");
$modulnr = 9;
$permission_key = 'lager.varer';
include("../../includes/online.php");
include("../../includes/stdFunc/dkDecimal.php");

$valg = "Vareliste";
$returside = if_isset($_GET,  get_relative()."index/menu.php", "returside");
include("topLineVarer.php");
// Performance logging
$start_time = microtime(true);
$log_file = "../../temp/$db/vareliste_performance.log";

function log_performance($message, $start_time = null) {
    global $log_file;
    $current_time = microtime(true);
    if ($start_time) {
        $elapsed = round(($current_time - $start_time) * 1000, 2);
        $message .= " (took {$elapsed}ms)";
    }
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($log_file, "[$timestamp] $message\n", FILE_APPEND | LOCK_EX);
    return $current_time;
}

log_performance("Page load started");

$grid_start = microtime(true);
include(get_relative() . "includes/grid.php");
log_performance("Grid include loaded", $grid_start);

$vatOnItemCard = get_settings_value("vatOnItemCard", "items", "on") == "on"
    ? true : false;

// Columnconfig

$columns_start = microtime(true);
$columns = array();

$columns[] = array(
    "field" => "varenr",
    "headerName" => findtekst('917|Varenr.', $sprog_id),
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=lister/vareliste.php";

        $notes = htmlspecialchars($row['notes'] ? $row["notes"] : '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'><a href='$url'>$value</a></td>";
    },
    "sqlOverride" => "v.varenr",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        // Split search term into words and match all words
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "(v.varenr ILIKE '%$word%' OR v.varenr_alias ILIKE '%$word%' OR stregkode ILIKE '%$word%')";
            }
        }
        return !empty($conditions) ? "(" . implode(" AND ", $conditions) . ")" : "1=1";
    },
);

$columns[] = array(
    "field" => "varenr_alias",
    "headerName" => findtekst('917|Varenr.', $sprog_id)." (alias)", #Varenr. (alias)
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=lister/vareliste.php";

        $notes = htmlspecialchars($row['notes'] ? $row["notes"] : '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'><a href='$url'>$value</a></td>";
    },
    "sqlOverride" => "v.varenr",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        // Split search term into words and match all words
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "(v.varenr ILIKE '%$word%' OR v.varenr_alias ILIKE '%$word%')";
            }
        }
        return !empty($conditions) ? "(" . implode(" AND ", $conditions) . ")" : "1=1";
    },
    "hidden" => true,
);

$columns[] = array(
    "field" => "beskrivelse",
    "headerName" => findtekst('138|Navn', $sprog_id),
    "width" => "3",
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=lister/vareliste.php";

        $notes = htmlspecialchars($row['notes'] ? $row["notes"] : '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$value</td>";
    },
    "sqlOverride" => "v.beskrivelse",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        // Split search term into words and match all words
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "(v.beskrivelse ILIKE '%$word%' OR v.beskrivelse_alias ILIKE '%$word%')";
            }
        }
        return !empty($conditions) ? "(" . implode(" AND ", $conditions) . ")" : "1=1";
    },
);

$columns[] = array(
    "field" => "beskrivelse_alias",
    "headerName" => findtekst('138|Navn', $sprog_id)." (alias)", #Navn (alias)
    "width" => "3",
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=lister/vareliste.php";

        $notes = htmlspecialchars($row['notes'] ? $row["notes"] : '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'>$value</td>";
    },
    "sqlOverride" => "v.beskrivelse",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        // Split search term into words and match all words
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "(v.beskrivelse ILIKE '%$word%' OR v.beskrivelse_alias ILIKE '%$word%')";
            }
        }
        return !empty($conditions) ? "(" . implode(" AND ", $conditions) . ")" : "1=1";
    },
    "hidden" => true,
);

$columns[] = array(
    "field" => "trademark",
    "headerName" => findtekst('2015|Varemærke', $sprog_id),
    "hidden" => false,
    "sqlOverride" => "v.trademark"
);
$columns[] = array(
    "field" => "varegruppe",
    "headerName" => findtekst('429|Varegruppe', $sprog_id),
    "sqlOverride" => "vg.beskrivelse",
    "hidden" => false,
);
$columns[] = array(
    "field" => "momssats",
    "headerName" => findtekst('1095|Momssats', $sprog_id),
    "width" => "0.5",
    "sqlOverride" => "sm.box2",
    "hidden" => true,
);
$columns[] = array(
    "field" => "stregkode",
    "headerName" => findtekst('2016|Stregkode', $sprog_id),
    "sqlOverride" => "v.stregkode"
);
$columns[] = array(
    "field" => "notes",
    "headerName" => findtekst('391|Bemærkning', $sprog_id),
    "sqlOverride" => "v.notes",
    "hidden" => true,
);
$columns[] = array(
    "field" => "notes_internal",
    "headerName" => findtekst('2144|Intern note', $sprog_id),
    "sqlOverride" => "v.notes_internal",
    "hidden" => true,
);
$columns[] = array(
    "field" => "leverandør",
    "headerName" => findtekst('951|Leverandør', $sprog_id),
    "width" => "1.5",
    "sqlOverride" => "ol.lev", // Fixed: changed from "levs.lev" to "ol.lev"
    "render" => function ($value, $row, $column) {
        $html = "<td align='$column[align]'>";
        if ($value) {
            foreach (explode("\n", $value) as $lev) {
                list($id, $kontonr, $name) = explode("\t", $lev);
                $url = "../../kreditor/kreditorkort.php?id=$id&returside=../lager/lister/vareliste.php";
                $html .= "<span><a href='$url'>$kontonr</a> : $name</span><br>";
            }
        }
        $html .= "</td>";
        return $html;
    },
);
$columns[] = array(
    "field" => "lev_varenr",
    "headerName" => findtekst('952|Lev. varenr.', $sprog_id),
    "width" => "1",
    "sqlOverride" => "ol.lev_varenr",
    "render" => function ($value, $row, $column) {
        $html = "<td align='$column[align]'>";
        if ($value) {
            foreach (explode("\n", $value) as $nr) {
                if (trim($nr) !== '') {
                    $html .= "<span>" . trim($nr) . "</span><br>";
                }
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
$columns[] = array(
    "field"      => "kategorier",
    "headerName" => findtekst('388|Kategorier', $sprog_id),
    "width"      => "2",
    "hidden"     => false,
    "sqlOverride" => "(SELECT string_agg(g.box1, ', ' ORDER BY g.box1) FROM grupper g WHERE g.art = 'V_CAT' AND g.id::text = ANY(string_to_array(v.kategori, chr(9))))",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        $words = preg_split('/\s+/', trim($term));
        $conditions = array();
        foreach ($words as $word) {
            if (!empty($word)) {
                $word = db_escape_string($word);
                $conditions[] = "EXISTS (
                    SELECT 1 FROM grupper g 
                    WHERE g.art = 'V_CAT' 
                    AND g.id::text = ANY(string_to_array(v.kategori, chr(9)))
                    AND g.box1 ILIKE '%$word%'
                )";
            }
        }
        return !empty($conditions)
            ? "(" . implode(" AND ", $conditions) . ")"
            : "1=1";
    },
);

// Loop to generate lager fields (lager1, lager2, lager3, ...)
$lager_query_start = microtime(true);
$query = "SELECT kodenr, beskrivelse FROM grupper WHERE art='LG' GROUP BY kodenr, beskrivelse ORDER BY kodenr";
$SQLLagerFetch = "";
$SQLLagerJoin = "";
$lagere = array();

$q = db_select($query, __FILE__ . " line " . __LINE__);
while ($row = db_fetch_array($q)) {
    // Keep COALESCE selected for DISTINCT sorting and retain NULL separately for display.
    $SQLLagerFetch .= "COALESCE(ls$row[kodenr].beholdning, 0) AS lager$row[kodenr],\n";
    $SQLLagerFetch .= "ls$row[kodenr].beholdning AS lager$row[kodenr]_raw,\n";
    $SQLLagerJoin .= "LEFT JOIN lagerstatus_grouped ls$row[kodenr] ON v.id = ls$row[kodenr].vare_id AND ls$row[kodenr].lager = $row[kodenr]\n";
    $lagere[] = "lager" . $row['kodenr'];

    $columns[] = array(
        "field" => "lager" . $row['kodenr'],
        "headerName" => (string) $row['beskrivelse'],
        "type" => "number",
        "align" => "right",
        "lagerId" => $row['kodenr'],
        "width" => "0.2",
        "sqlOverride" => "COALESCE(ls$row[kodenr].beholdning, 0)",
        "render" => function ($value, $row, $column) {
            if ($row["samlevare"] == "on") {
                return "<td></td>";
            }
            // The grid formats missing stock as zero; use the nullable SQL value for display.
            if ($row[$column['field'] . '_raw'] === null) {
                return "<td align='$column[align]'></td>";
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
log_performance("Lager fields query and setup", $lager_query_start);

// Add lager_total field
$columns[] = array(
    "field" => "lager_total",
    "headerName" => findtekst('2373|I alt', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(lt.lager_total, 0)",
    "render" => function ($value, $row, $column) {
        if ($row["samlevare"] == "on") {
            return "<td></td>";
        }
        if ($row['lager_total_raw'] === null) {
            return "<td align='$column[align]'></td>";
        }
        if (!$value) {
            return "<td align='$column[align]'>0,00</td>";
        }
        return "<td align='$column[align]'>$value</td>";
    }
);

$columns[] = array(
    "field" => "kobt",
    "headerName" => "Købt",
    "description" => "Antal, hele historikken",
    "type" => "number",
    "align" => "right",
    "width" => "0.3",
    "hidden" => true,
    "sqlOverride" => "COALESCE(pt.kobt, 0)"
);
$columns[] = array(
    "field" => "solgt",
    "headerName" => "Solgt",
    "description" => "Antal, hele historikken",
    "type" => "number",
    "align" => "right",
    "width" => "0.3",
    "hidden" => true,
    "sqlOverride" => "COALESCE(st.solgt, 0)"
);

// Continue adding other fields if needed
$columns[] = array(
    "field" => "salgspris",
    "headerName" => findtekst('949|Salgspris', $sprog_id),
    "description" => "(".strtolower(findtekst('4994|Ekskl. moms', $sprog_id)).")",
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "hidden" => (!$vatOnItemCard),
    "sqlOverride" => "v.salgspris"
);
$columns[] = array(
    "field" => "momspris",
    "headerName" => findtekst('949|Salgspris', $sprog_id),
    "description" => "(".strtolower(findtekst('2747|Inkl. moms', $sprog_id)).")",
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "hidden" => $vatOnItemCard,
    "sqlOverride" => "CASE 
        WHEN vg.box7 = 'on' THEN v.salgspris
        ELSE (100+sm.box2::float)/100*v.salgspris
    END"
);

$columns[] = array(
    "field" => "kostpris",
    "headerName" => findtekst('950|Kostpris', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.5",
    "sqlOverride" => "v.kostpris"
);

$columns[] = array(
    "field" => "dg",
    "headerName" => findtekst('4989|DG', $sprog_id),
    "type" => "number",
    "align" => "right",
    "sqlOverride" => "
    CASE
        WHEN v.salgspris = 0 THEN 0
        ELSE (v.salgspris - v.kostpris) / v.salgspris * 100
    END",
    "width" => "0.5",
    "valueGetter" => function ($value, $row, $column) {
        return dkdecimal($value, 1) . "%";
    },
    "decimalPrecision" => 1,
);

log_performance("Column configuration completed", $columns_start);

// Filtersetup
// TODO: filterName og valgenes "name" står bevidst på dansk. grid.php bruger dem som nøgle
//       til brugerens gemte filtervalg, så en oversættelse nulstiller fluebenene.
$filters_start = microtime(true);
$filters = array();

// Vargrupper
$varegrupper_start = microtime(true);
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

log_performance("Varegrupper filter query", $varegrupper_start);

$leverandor_start = microtime(true);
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
        "sqlOn" => "ol.kontonr_concat = '$row[kontonr]'", // Fixed: changed from levs.lev to ol.kontonr_concat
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

log_performance("Leverandøre filter query", $leverandor_start);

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

log_performance("All filters setup completed", $filters_start);

$data_start = microtime(true);
$data = array(
    "table_name" => "varer",
    "query" => "WITH optimized_levs AS (
    SELECT
        vl.vare_id,
        string_agg(a.kontonr::TEXT, ' ') AS kontonr_concat,
        string_agg(a.id || '\t' || a.kontonr::TEXT || '\t' || a.firmanavn, '\n') AS lev,
        string_agg(COALESCE(vl.lev_varenr, ''), '\n') AS lev_varenr
    FROM
        vare_lev vl
    LEFT JOIN
        adresser a ON vl.lev_id = a.id AND a.art = 'K'
    GROUP BY
        vl.vare_id
),
lager_totals AS (
    -- Single calculation of lager totals 
    SELECT 
        vare_id,
        SUM(beholdning) AS lager_total
    FROM lagerstatus
    GROUP BY vare_id
),
purchase_totals AS (
    SELECT vare_id, SUM(antal) AS kobt
    FROM batch_kob
    WHERE COALESCE(linje_id, 0) != 0 AND fakturadate IS NOT NULL
    GROUP BY vare_id
),
sale_totals AS (
    SELECT bs.vare_id, SUM(bs.antal) AS solgt
    FROM batch_salg bs
    INNER JOIN ordrelinjer ol ON ol.id = bs.linje_id
    WHERE COALESCE(bs.ordre_id, 0) != 0 AND bs.fakturadate IS NOT NULL
    GROUP BY bs.vare_id
),
lagerstatus_grouped AS (
    -- Group lagerstatus by vare_id and lager to avoid duplicates
    SELECT 
        vare_id, 
        lager, 
        SUM(beholdning) AS beholdning
    FROM lagerstatus
    GROUP BY vare_id, lager
)
SELECT DISTINCT
    v.id AS id,                     
    v.varenr AS varenr,
    v.varenr_alias AS varenr_alias,
    v.lukket AS lukket,             
    v.beskrivelse AS beskrivelse,
    v.beskrivelse_alias AS beskrivelse_alias,
    v.trademark AS trademark,       
    v.stregkode AS stregkode,       
    v.enhed AS enhed,               
    v.notes as notes,
    v.notesinternal as notes_internal,
    v.samlevare AS samlevare,
    $SQLLagerFetch
    COALESCE(lt.lager_total, 0) AS lager_total,  
    lt.lager_total AS lager_total_raw,
    COALESCE(pt.kobt, 0) AS kobt,
    COALESCE(st.solgt, 0) AS solgt,
    v.salgspris AS salgspris,       
    v.kostpris AS kostpris, 
    (
    SELECT string_agg(g.box1, ', ' ORDER BY g.box1)
    FROM grupper g
    WHERE g.art = 'V_CAT'
    AND g.id::text = ANY(string_to_array(v.kategori, chr(9)))
    ) AS kategorier,    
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
    ol.lev as leverandør,
    ol.lev_varenr as lev_varenr
FROM varer v
$SQLLagerJoin
LEFT JOIN lager_totals lt ON v.id = lt.vare_id  -- Use optimized CTE
LEFT JOIN purchase_totals pt ON v.id = pt.vare_id
LEFT JOIN sale_totals st ON v.id = st.vare_id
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
LEFT JOIN optimized_levs ol ON v.id = ol.vare_id  -- Use optimized CTE
WHERE {{WHERE}} 
ORDER BY {{SORT}}
",

    'rowStyle' => function ($row) {
        return item_is_closed($row['lukket']) ? "color: #f00;" : "";
    },
    "columns" => $columns,
    "filters" => $filters,
);

log_performance("Data array configuration completed", $data_start);
####################
$initial_search = array();
// Only use varenr GET param as initial search when NOT returning from varekort.
// When returning from varekort, vare_id is set in the URL and the stored DB search should be preserved.
if (isset($_GET['varenr']) && !empty($_GET['varenr']) && !isset($_GET['vare_id'])) {
    $varenr_param = trim($_GET['varenr']);
    $initial_search['varenr'] = $varenr_param;
}

// Merge with any existing search parameters
if (isset($_GET['search']['varelst' . $vatOnItemCard])) {
    $initial_search = array_merge(
        $initial_search,
        $_GET['search']['varelst' . $vatOnItemCard]
    );
}

// Set the search parameter if we have initial search values
if (!empty($initial_search)) {
    $_GET['search']['varelst' . $vatOnItemCard] = $initial_search;
}

################
$grid_render_start = microtime(true);
print "<div style='width: 100%; height: calc(100vh - 34px - 16px);'>";
create_datagrid("varelst$vatOnItemCard", $data);
// Keep this item-list action out of the shared grid used by unrelated pages.
if (substr((string) $rettigheder, 9, 1) === '1') {
    $shopStockGridId = json_encode('datatable-varelst' . $vatOnItemCard);
    print "<script>
    (function () {
        const grid = document.getElementById($shopStockGridId);
        const menu = grid ? grid.querySelector('.dropdown-content') : null;
        if (!menu) return;
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = 'Opdater webshopbeholdning';
        button.addEventListener('click', function () { window.location.href = '../webshopStock.php'; });
        menu.appendChild(button);
    }());
    </script>";
}

print "</div>";
log_performance("Grid rendering completed", $grid_render_start);

$steps = array();
$steps[] = array(
    "selector" => ".navbtn-top",
    "content" => findtekst('2639|Vareliste: Den liste du ser forneden. Ordrevisning: Se, hvilke ordrer dine varer indgår i. Indkøb: Opret hurtigt indkøbslister automatisk eller manuelt. Serienumre: Sporing og administration af serienummer-varer.', $sprog_id)
);
$steps[] = array(
    "selector" => "#create-new",
    "content" => findtekst('2640|Klik her for at oprette en ny vare', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".varenr,.beskrivelse",
    "content" => findtekst('2641|Din vareliste vises her. Klik på et varenummer for at åbne det.', $sprog_id)
);
if ($lagere) {
    $steps[] = array(
        "selector" => "." . implode(",.", $lagere),
        "content" => findtekst('2642|Klik på et lagerbeholdningstal for at lave en intern overførsel af lagerenheder', $sprog_id)."."
    );
}
$steps[] = array(
    "selector" => ".lager_total",
    "content" => findtekst('2643|Søg på lagerbeholdning. For eksempel: "10" – Viser varer med lagerbeholdning på præcist 10. "1:10" – Viser varer med lagerbeholdning mellem 1 og 10.', $sprog_id)
);
$steps[] = array(
    "selector" => ".dg",
    "content" => findtekst('2644|Undersøg dækningsgraden for dine varer, for at finde eventuelle optimeringer', $sprog_id)."."
);



include(get_relative() . "includes/tutorial.php");
create_tutorial("vareliste", $steps);

// Final performance log
$total_time = microtime(true) - $start_time;
log_performance("Total page load completed in " . round($total_time * 1000, 2) . "ms");

// Output performance summary to browser console for debugging
echo "<script>console.log('Vareliste performance log written to /tmp/vareliste_performance.log');</script>";
?>
