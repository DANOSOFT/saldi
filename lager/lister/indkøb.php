<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- lager/lister/indkøb.php --- ver 5.1.1 --- 2026.12.14 ---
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
// 20260909 CDX/LH SST-783: Return orders opened from Indkøb to the purchase tab.
// 20260911 LOE SD-685: filter selections are keyed, column setup follows the code.
// 20261016 MJ SST-871 The four texts on the Bestil button and its alerts read ids 4982-4985,
//                  which hold them, instead of 3389-3392, which SST-763 had already given to the
//                  PBS resend. The list printed "Fakturaen har ikke været med i nogen PBS-leverance"
//                  on a created order, and MEDSHOP read that as a failure and ordered again.
// 20261103 CL/MJ The Indkoebsordre hover box dates its orders by the expected delivery date (ordrer.levdate) instead of the order date, as in ordrestatus.php.
//                An order without a delivery date is still listed, with a dash for the date.
// 20261103 CL/ASR $modulnr 9 (Lager) declared, so the purchase list follows the stock right; nothing else changed here.
// 20261103 CL/ASR QA round 2: Bestil checks each answer from orderapi.php, so a refused order shows the refusal and no longer reports Bestillinger oprettet.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261214 CL/SS MB-222 Vis udgået and the red row use item_is_closed() / item_closed_sql(): only '1' and the old 'on' are discontinued, as on the item card and at the POS.
@session_start();
$s_id = session_id();
$modulnr = 9;

$css = "../../css/standard.css?v=20";

include ("../../includes/std_func.php");
require_once __DIR__ . '/../../includes/stdFunc/itemClosed.php';
include ("../../includes/connect.php");
include ("../../includes/online.php");
include ("../../includes/stdFunc/dkDecimal.php");

$valg = "Indkøb";
include ("topLineVarer.php");

include (get_relative()."includes/grid.php");

$vatOnItemCard = get_settings_value("vatOnItemCard", "items", "on") == "on"
    ? true : false;

// Form handling removed - now using AJAX calls to orderapi.php

################################################################
#
# Genbestil setup
#
################################################################

?>
<div id="bestilForm">
    <!-- Using AJAX calls to orderapi.php instead of form submission -->
    <div style="width:100%; display: flex; justify-content: flex-end">
        <button type="button" id="autoudfyldBtn" style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="m422-232 207-248H469l29-227-185 267h139l-30 208ZM320-80l40-280H160l360-520h80l-40 320h240L400-80h-80Zm151-390Z"/></svg>
            <?php echo findtekst('4981|Autoudfyld', $sprog_id) ?>
        </button>
        &nbsp;
        <button type="button" id="bestilBtn" style="display: flex; align-items: center; gap: 5px; cursor: pointer;">
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M280-80q-33 0-56.5-23.5T200-160q0-33 23.5-56.5T280-240q33 0 56.5 23.5T360-160q0 33-23.5 56.5T280-80Zm400 0q-33 0-56.5-23.5T600-160q0-33 23.5-56.5T680-240q33 0 56.5 23.5T760-160q0 33-23.5 56.5T680-80ZM246-720l96 200h280l110-200H246Zm-38-80h590q23 0 35 20.5t1 41.5L692-482q-11 20-29.5 31T622-440H324l-44 80h480v80H280q-45 0-68-39.5t-2-78.5l54-98-144-304H40v-80h130l38 80Zm134 280h280-280Z"/></svg>
            <?php echo findtekst('2218|Bestil', $sprog_id) ?>
        </button>
    </div>
</div>

<script>
    document.getElementById('autoudfyldBtn').addEventListener('click', function () {
        // Get all inputs with class 'genbestil-inp'
        const inputs = document.querySelectorAll('.genbestil-inp');

        inputs.forEach(input => {
            console.log(input);
            const genb = input.getAttribute('genbestil');
            if (genb != 0) {
                input.value=genb;
            }
        });
    });
    document.getElementById('bestilBtn').addEventListener('click', function () {
        // Get all inputs with class 'genbestil-inp'
        const inputs = document.querySelectorAll('.genbestil-inp');
        const data = [];

        inputs.forEach(input => {
            const value = input.value.trim(); // Trim to remove any extra spaces
            if (value) {
                const id = input.id.replace('genb-', ''); // Extract the $row[id]
                data.push({ id, value });
            }
        });

        if (data.length > 0) {
            // Show loading state
            this.disabled = true;
            this.innerHTML = '<?php echo findtekst("4982|Bestiller", $sprog_id) ?>...';
            
            // Process each item with AJAX calls to orderapi.php
            processOrders(data).then(() => {
                // Reset button
                this.disabled = false;
                this.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M280-80q-33 0-56.5-23.5T200-160q0-33 23.5-56.5T280-240q33 0 56.5 23.5T360-160q0 33-23.5 56.5T280-80Zm400 0q-33 0-56.5-23.5T600-160q0-33 23.5-56.5T680-240q33 0 56.5 23.5T760-160q0 33-23.5 56.5T680-80ZM246-720l96 200h280l110-200H246Zm-38-80h590q23 0 35 20.5t1 41.5L692-482q-11 20-29.5 31T622-440H324l-44 80h480v80H280q-45 0-68-39.5t-2-78.5l54-98-144-304H40v-80h130l38 80Zm134 280h280-280Z"/></svg> <?php echo findtekst("2218|Bestil", $sprog_id) ?>';
                // Clear all input values
                inputs.forEach(input => {
                    input.value = '';
                });
                alert('<?php echo findtekst("4983|Bestillinger oprettet", $sprog_id) ?>!');
            }).catch((error) => {
                // Reset button on error
                this.disabled = false;
                this.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M280-80q-33 0-56.5-23.5T200-160q0-33 23.5-56.5T280-240q33 0 56.5 23.5T360-160q0 33-23.5 56.5T280-80Zm400 0q-33 0-56.5-23.5T600-160q0-33 23.5-56.5T680-240q33 0 56.5 23.5T760-160q0 33-23.5 56.5T680-80ZM246-720l96 200h280l110-200H246Zm-38-80h590q23 0 35 20.5t1 41.5L692-482q-11 20-29.5 31T622-440H324l-44 80h480v80H280q-45 0-68-39.5t-2-78.5l54-98-144-304H40v-80h130l38 80Zm134 280h280-280Z"/></svg> <?php echo findtekst("2218|Bestil", $sprog_id) ?>';
                alert('<?php echo findtekst("4984|Fejl ved oprettelse af bestillinger", $sprog_id) ?>!');
            });
        } else {
            alert('<?php echo findtekst("4985|Ingen værdier angivet", $sprog_id) ?>');
        }
    });

    async function processOrders(data) {
        const promises = data.map(item => {
            return fetch('../../lager/orderapi.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `vare_id=${encodeURIComponent(item.id)}&antal=${encodeURIComponent(item.value)}`
            });
        });

        try {
            const responses = await Promise.all(promises);
            // A refused or failed order (HTTP 403 with a JSON message, or any other error status) is not a success.
            const failed = responses.find(r => !r.ok);
            if (failed) {
                let message = '';
                try { message = (await failed.json()).message || ''; } catch (e) {}
                if (message) alert(message);
                throw new Error('HTTP ' + failed.status);
            }
        } catch (error) {
            console.error('Error processing orders:', error);
            throw error;
        }
    }
</script>


<?php

################################################################
#
# Datasetup
#
################################################################

// Columnconfig

$columns = array();

$columns[] = array(
    "field" => "varenr",
    "headerName" => findtekst('917|Varenr.', $sprog_id),
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[id]&returside=lister/vareliste.php";

        $notes = htmlspecialchars($row['notes'] ? $row["notes"] : '', ENT_QUOTES, 'UTF-8');
        return "<td title='$notes' align='$column[align]' onclick=\"window.location.href='$url'\" style='cursor:pointer'><a href='$url'>$value</a></td>";
    },
    "sqlOverride" => "v.varenr"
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
            $url = "../../$type/ordre.php?id=$id&returside=../lager/lister/indkøb.php";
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
// Add lager_total field
$columns[] = array(
    "field" => "lager_total",
    "headerName" => findtekst('948|Beholdn.', $sprog_id),
    "type" => "number",
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "COALESCE(ls.lager_total, 0)",
    "render" => function ($value, $row, $column) {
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
    "width" => "0.2",
    "sqlOverride" => "v.min_lager",
    "render" => function ($value, $row, $column) {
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
    "width" => "0.2",
    "sqlOverride" => "v.max_lager",
    "render" => function ($value, $row, $column) {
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
    "align" => "right",
    "width" => "0.2",
    "sqlOverride" => "CAST(GREATEST(v.volume_lager, 1) AS NUMERIC)",
    "render" => function ($value, $row, $column) {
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
        if ($value == "0,00" || !$value) {
            return "<td align='$column[align]'>0,00</td>";
        }
        return "<td align='$column[align]' style='cursor:pointer;' onclick=\"document.getElementById('genb-$row[id]').value='$value'\"><b><u>$value</u></b></td>";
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
    "hidden" => true,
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
    "hidden" => true,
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
        "sqlOn" => "levs.kontonr_concat LIKE '%$row[kontonr]%'", // Use EXISTS for efficient lookups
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

    "query" => "WITH levs AS (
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
    ORDER BY o.ordredate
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
WHERE {{WHERE}} AND levs.lev IS NOT NULL AND v.samlevare != 'on' AND vg.box8 = 'on'
ORDER BY {{SORT}}

",

    'rowStyle' => function ($row) {
        return item_is_closed($row['lukket']) ? "color: #f00;" : "";
    },
    'metaColumn' => function ($row) {
        return "<td><input 
            id='genb-$row[id]' 
            type='text' 
            style='width: 75px; text-align: right;' 
            class='inputbox genbestil-inp' 
            placeholder='0,00'
            genbestil='$row[genbestil]'
        ></td>";
    },
    "columns" => $columns,
    "filters" => $filters,
);


print "<div style='width: 100%; height: calc(100vh - 30px - 34px - 16px);'>";
create_datagrid("indkøb", $data);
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
    "selector" => ".leverandør",
    "content" => findtekst('2650|Når du laver en ny indkøbsliste, vises kun varer med en tilknyttet leverandør. Bestillingsforslag vil automatisk blive knyttet til den øverste leverandør på varekortet, hvis der er flere leverandører.', $sprog_id)
);
$steps[] = array(
    "selector" => ".in_sales_offer,.in_buy_order",
    "content" => findtekst('4992|Viser hvor mange varer der er i tilbud, ordrer eller indkøbsforslag', $sprog_id)."<br><br>".findtekst('4993|Hold musen over et beholdningstal for at se hvilke ordrer varen er inkluderet i. Du får en liste med ordrenumre og datoer.', $sprog_id)
);
$steps[] = array(
    "selector" => ".lager_total",
    "content" => findtekst('2647|Viser hvor mange enheder af varen der er på lager', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".min_lager,.max_lager",
    "content" => findtekst('2651|Disse bruges til genbestilling. Når beholdningen falder under minimum, foreslår systemet at genbestille nok til at nå maksimum.', $sprog_id)
);
$steps[] = array(
    "selector" => ".volume_lager",
    "content" => findtekst('2652|Hvis varen skal bestilles i bestemte mængder, kan du sætte systemet op til at bestille i partier af f.eks.', $sprog_id)." 8."
);
$steps[] = array(
    "selector" => ".genbestil",
    "content" => findtekst('2648|Her ser du hvor meget systemet anbefaler, at du genbestiller. Dette beregnes ud fra lagerbeholdning, ordrer og andre faktorer.', $sprog_id)
);
$steps[] = array(
    "selector" => ".sales_last_6_months,.sales_last_1_month",
    "content" => findtekst('2649|Se, hvor meget du har solgt af varen i løbet af de sidste 6 måneder, 3 måneder eller den seneste måned', $sprog_id)."."
);
$steps[] = array(
    "selector" => "#autoudfyldBtn",
    "content" => findtekst('2653|Klik for at autoudfylde alle beregnede genbestillingsværdier', $sprog_id)."."
);
$steps[] = array(
    "selector" => "#bestilBtn",
    "content" => findtekst('2654|Opret et indkøbsforslag baseret på de indtastede vareværdier. Det opretter en ny ordre til leverandøren eller tilføjer varen til et åbent indkøbsforslag med dagens dato.', $sprog_id)
);

include (get_relative()."includes/tutorial.php");
create_tutorial("vareliste", $steps);

?>
