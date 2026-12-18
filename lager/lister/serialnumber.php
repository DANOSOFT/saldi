<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- lager/lister/serialnumber.php --- ver 5.1.1 --- 2026-12-18 ---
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
// 20260608 CL/PHR - ABS(sn.salgslinje_id) i JOIN så negative salgslinje_id (kreditnota-retur) også viser salgsordren
// 20260608 CL/PHR - Filter "ikke solgt": sn.salgslinje_id <= 0 i stedet for so.ordrenr IS NULL (retur-serienr. vises som tilgængelige)
// 20260710 MJ Use COALESCE(v.varenr, kl.varenr, sl.varenr) so serienr records with stale/missing vare_id still appear and are searchable by varenr.
// 20260710 MJ ABS(sn.kobslinje_id) i JOIN så negative kobslinje_id (retur til leverandør) også viser indkøbsordren.
// 20260710 MJ Ekstra COALESCE-fallbacks via ordrelinjer.vare_id→varer og batch_kob/batch_salg.vare_id→varer så serienr med tom/manglende ordrelinjer.varenr stadig søges.
// 20260813 Sawaneh - "Not sold" filter: sn.salgslinje_id = 0 instead of <= 0, so negative history rows (credited sales) are no longer shown as available. Credited return serials still appear via the fresh row with salgslinje_id = 0 from krediter().
// 20260911 LOE SD-685: filter selections are keyed, column setup follows the code.
// 20260917 M - Column headers, filters and the rename/delete dialogs pulled from findtekst().
// 20260917 M - Translated values interpolated into JavaScript string literals are addslashes()'d, and the page title follows the language via document.title.
// 20260929 CL/NTR Cancelling the rename prompt no longer opens the rename confirmation.
// 20260929 CL/NTR Replaced addslashes() with json_encode() (+ htmlspecialchars() in onclick attributes) for JS string literals, so translated text cannot break out of the script or attribute context.
// 20260930 CL/NTR JS string literals are built with jsString() from std_func: legacy (non-UTF8) text is converted to UTF-8 part by part and the output stays ASCII.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261104 LOE MB-62 A read-only Items user may not rename or delete a serial number.
//              The write icons are not drawn and a posted form is refused before either db_modify.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261218 CL/MMR SST-1163 The rename and delete dialogs read the serial number as Windows-1252 (typed in the browser), so € – ’ in it show instead of invisible characters on a LATIN9 regnskab.
@session_start();
$s_id = session_id();

$css = "../../css/standard.css?v=20";
// Danish fallback only: online.php prints <head><title>$title</title> while it is being
// included, i.e. before it has resolved the session language into $sprog_id. The translated
// title is set further down.
$title = "Serienr.";

include ("../../includes/std_func.php");
include ("../../includes/connect.php");
$permission_key = 'lager.varer';
include ("../../includes/online.php");
include ("../../includes/stdFunc/dkDecimal.php");

/**
 * jsString() comes from includes/stdFunc/jsString.php, which std_func.php includes. It is used
 * for every text placed inside a JavaScript string literal on this page: it converts legacy
 * (non-UTF8) database text to UTF-8 part by part and returns a quoted, ASCII-only JS literal.
 * Inside the double-quoted onclick attributes below its result is also passed through
 * htmlspecialchars().
 *
 * @see jsString()
 */

// $sprog_id is known from here on. index/main.php copies the iframe title into the browser
// tab when the frame loads, so correcting document.title here makes the tab follow the language.
print "<script>document.title = ".jsString(array(findtekst('5232|Serienr.', $sprog_id))).";</script>\n";

$valg = "Serienumre";
include ("topLineVarer.php");

// MB-62 a read-only Items user may read serial numbers but not rename or delete one: the writes below
// are refused here as well as unoffered by the grid, so a posted form cannot write either.
$mb62_readonly = ($rettigheder !== '' && (substr($rettigheder, 9, 1) === '2' || substr($rettigheder, 9, 1) < '1'));
if ($_SERVER['REQUEST_METHOD'] == "POST" && isset($_POST["serienr_id"]) && isset($_POST["vare_id"])) {
    if ($mb62_readonly) {
        error_log('MB-62: serial number write refused for user ' . $brugernavn . ' (Items right ' . substr($rettigheder, 9, 1) . ')');
    } else {
        if (isset($_POST['rename']) && $_POST['rename']) {
            $name = db_escape_string($_POST['rename']);
            $serienr_id = db_escape_string($_POST['serienr_id']);
            $vare_id = db_escape_string($_POST['vare_id']);
            db_modify("UPDATE serienr SET serienr = '$name' WHERE id=$serienr_id AND vare_id=$vare_id", __FILE__ . " line " . __LINE__);
        }
        if (isset($_POST['delete']) && $_POST['delete']) {
            $serienr_id = db_escape_string($_POST['serienr_id']);
            $vare_id = db_escape_string($_POST['vare_id']);
            db_modify("DELETE FROM serienr WHERE id=$serienr_id AND vare_id=$vare_id", __FILE__ . " line " . __LINE__);
        }
    }
}

include (get_relative()."includes/grid.php");

// Columnconfig

$columns = array();

$columns[] =    array(
    "field" => "id",
    "headerName" => findtekst('1497|Serienummer', $sprog_id)." ID", #Serienummer ID
    "sqlOverride" => "sn.id",
    "type" => "number",
    "valueGetter" => function ($value, $row, $column) {
        return $value; 
    },
    "hidden" => true,
);
$columns[] =    array(
    "field" => "varenr",
    "headerName" => findtekst('917|Varenr.', $sprog_id),
    "render" => function ($value, $row, $column) {
        $url = "../../lager/varekort.php?id=$row[vare_id]&returside=../lager/lister/serialnumber.php";
        return "<td align='$column[align]'><a href='$url'>$value</a></td>";
    },
    "sqlOverride" => "COALESCE(v.varenr, kl.varenr, sl.varenr, klv.varenr, slv.varenr, bkv.varenr, bsv.varenr)",
    "generateSearch" => function ($column, $term) {
        $term = db_escape_string($term);
        return "(COALESCE(v.varenr, kl.varenr, sl.varenr, klv.varenr, slv.varenr, bkv.varenr, bsv.varenr) ILIKE '%$term%')";
    },
    "width" => "0.5",
);
$columns[] =    array(
    "field" => "beskrivelse",
    "headerName" => findtekst('967|Varenavn', $sprog_id),
    "width" => "3",
    "sqlOverride" => "COALESCE(v.beskrivelse, kl.beskrivelse, sl.beskrivelse, klv.beskrivelse, slv.beskrivelse, bkv.beskrivelse, bsv.beskrivelse)"
);
$columns[] =    array(
    "field" => "stregkode",
    "headerName" => findtekst('2016|Stregkode', $sprog_id),
    "sqlOverride" => "v.stregkode"
);
$columns[] =    array(
    "field" => "serienr",
    "headerName" => findtekst('1497|Serienummer', $sprog_id),
    "sqlOverride" => "sn.serienr"
);
/*$columns[] =    array(
    "field" => "kobs_kontonr1",
    "headerName" => "Købs kontor",
    "sqlOverride" => "ko.kontonr",
    "render" => function ($value, $row, $column) {
        $url = "../../kreditor/kreditorkort.php?id=$row[kobs_konto]&returside=../includes/datagrid/serialnumber.php";
        return "<td align='$column[align]'><a href='$url'>$value</a></td>";
    },
    "align" => "right",
    "width" => 0.5,
    "hidden" => true,
);
$columns[] =    array(
    "field" => "kobs_firmanavn",
    "headerName" => "Købs firmanavn",
    "sqlOverride" => "ko.firmanavn",
    "hidden" => true,
);*/
/*$columns[] = array(
    "field" => "salgs_kontonr1",
    "headerName" => "Salgs kontor",
    "sqlOverride" => "so.kontonr",
    "render" => function ($value, $row, $column) {
        $url = "../../debitor/debitorkort.php?id=$row[salgs_konto]&returside=../includes/datagrid/serialnumber.php";
        return "<td align='$column[align]'><a href='$url'>$value</a></td>";
    },
    "align" => "right",
    "width" => 0.5,
    "hidden" => true,
);
$columns[] = array(
    "field" => "salgs_firmanavn",
    "headerName" => "Salgs firmanavn",
    "sqlOverride" => "so.firmanavn",
    "hidden" => true,
);*/
$columns[] = array(
    "field" => "kobs_kontonr",
    "headerName" => findtekst('951|Leverandør', $sprog_id),
    "width" => "1.5",
    "sqlOverride" => "LOWER(ko.kontonr)",
    "generateSearch" => function ($column, $term) {
        return "(LOWER(ko.kontonr) LIKE LOWER('%$term%') OR LOWER(ko.firmanavn) LIKE LOWER('%$term%'))";
    },
    "render" => function ($value, $row, $column) {
        $html = "<td align='$column[align]'>";
        if ($value) {
            $url = "../../kreditor/kreditorkort.php?id=$row[kobs_konto]&returside=../lager/lister/serialnumber.php";
            $html .= "<span><a href='$url'>$row[kobs_kontonr]</a> : $row[kobs_firmanavn]</span><br>";
        }
        $html .= "</td>";
        return $html;
    },
);
$columns[] = array(
    "field" => "kobs_ordre",
    "headerName" => findtekst('605|Ordre', $sprog_id),
    "sqlOverride" => "ko.ordrenr",
    "render" => function ($value, $row, $column) {
        $url = "../../kreditor/ordre.php?id=$row[kobs_ordre]&returside=../lager/lister/serialnumber.php";
        return "<td align='$column[align]'><a href='$url'>$row[kobs_ordre_nr]</a></td>";
    },
    "valueGetter" => function ($value, $row, $column) {
        return $value;  // Disable the default dkdecimal for numbers
    },
    "type" => "number",
    "width" => 0.5,
);

$columns[] = array(
    "field" => "salgs_kontonr",
    "headerName" => findtekst('4995|Køber', $sprog_id),
    "width" => "1.5",
    "sqlOverride" => "LOWER(so.kontonr)",
    "generateSearch" => function ($column, $term) {
        return "(LOWER(so.kontonr) LIKE LOWER('%$term%') OR LOWER(so.firmanavn) LIKE LOWER('%$term%'))";
    },
    "render" => function ($value, $row, $column) {
        $html = "<td align='$column[align]'>";
        if ($value) {
            $url = "../../kreditor/kreditorkort.php?id=$row[salgs_konto]&returside=../lager/lister/serialnumber.php";
            $html .= "<span><a href='$url'>$row[salgs_kontonr]</a> : $row[salgs_firmanavn]</span><br>";
        }
        $html .= "</td>";
        return $html;
    },
);
$columns[] = array(
    "field" => "salgs_ordre_nr",
    "headerName" => findtekst('605|Ordre', $sprog_id),
    "render" => function ($value, $row, $column) {
        $url = "../../debitor/ordre.php?id=$row[salgs_ordre]&returside=../lager/lister/serialnumber.php";
        return "<td align='$column[align]'><a href='$url'>$row[salgs_ordre_nr]</a></td>";
    },
    "valueGetter" => function ($value, $row, $column) {
        return $value;  // Disable the default dkdecimal for numbers
    },
    "type" => "number",
    "sqlOverride" => "so.ordrenr",
    "width" => 0.5,
);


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
        "sqlOn" => "v.gruppe = $row[kodenr]",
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

$filters[] = array(
    "filterKey" => "misc",
    "filterName" => "Misc",
#   "filterName" => findtekst('782|Diverse', $sprog_id),
    "joinOperator" => "and",
    "options" => array(
        array(
            "optionKey" => "show_empty_serial",
            "name" => "Vis tomme serienr værdier",
#           "name" => findtekst('4998|Vis rækker uden serienummer', $sprog_id),
            "checked" => "",
            "sqlOn" => "",
            "sqlOff" => "sn.serienr != '' AND sn.serienr IS NOT NULL",
        ),
        array(
            "optionKey" => "show_unsold_serial",
            "name" => "Vis kun serienumre der ikke er solgt",
#           "name" => findtekst('4999|Vis kun serienumre der ikke er solgt', $sprog_id),
            "checked" => "",
            "sqlOn" => "sn.salgslinje_id = 0",
            "sqlOff" => "",
        )
    )
);

$data = array(
    "table_name" => "serienr",

    "query" => "SELECT
    sn.id AS id,
    sn.vare_id AS vare_id,
    COALESCE(v.varenr, kl.varenr, sl.varenr, klv.varenr, slv.varenr, bkv.varenr, bsv.varenr) AS varenr,
    COALESCE(v.beskrivelse, kl.beskrivelse, sl.beskrivelse, klv.beskrivelse, slv.beskrivelse, bkv.beskrivelse, bsv.beskrivelse) AS beskrivelse,
    v.stregkode AS stregkode,
    sn.serienr AS serienr,

    kl.ordre_id AS kobs_ordre,
    ko.ordrenr AS kobs_ordre_nr,
    ko.konto_id AS kobs_konto,
    ko.kontonr AS kobs_kontonr,
    ko.firmanavn AS kobs_firmanavn,

    sl.ordre_id AS salgs_ordre,
    so.ordrenr AS salgs_ordre_nr,
    so.konto_id AS salgs_konto,
    so.kontonr AS salgs_kontonr,
    so.firmanavn AS salgs_firmanavn
FROM serienr sn
LEFT JOIN varer v ON sn.vare_id = v.id

LEFT JOIN ordrelinjer kl ON ABS(sn.kobslinje_id) = kl.id
LEFT JOIN ordrer ko ON kl.ordre_id = ko.id

LEFT JOIN ordrelinjer sl ON ABS(sn.salgslinje_id) = sl.id
LEFT JOIN ordrer so ON sl.ordre_id = so.id

LEFT JOIN varer klv ON kl.vare_id = klv.id
LEFT JOIN varer slv ON sl.vare_id = slv.id
LEFT JOIN batch_kob bk ON ABS(sn.batch_kob_id) = bk.id
LEFT JOIN varer bkv ON bk.vare_id = bkv.id
LEFT JOIN batch_salg bs ON ABS(sn.batch_salg_id) = bs.id
LEFT JOIN varer bsv ON bs.vare_id = bsv.id

WHERE
    {{WHERE}}
ORDER BY
    {{SORT}}
",

    'rowStyle' => function ($row) {
        if ($row['salgs_ordre'] == "") {
            return "color: #555;";
        } else {
            return ""; 
        }
    },
    // Only show metaColumn if settings rettighedder
    'metaColumn' => (substr($rettigheder,1,1) && !$mb62_readonly) ? function ($row) {
        global $sprog_id;
        if ($row['salgs_ordre'] == "") {
            // The three values below are JavaScript expressions placed inside double-quoted onclick
            // attributes: jsString() makes each a safe JS string literal, htmlspecialchars() makes
            // the literal safe inside the HTML attribute. A serial number is typed in the browser, so on a
            // LATIN9 regnskab it is Windows-1252 (findtekst()'s ISO-8859-1 reads the same).
            $serienr       = $row['serienr'];
            $renamePrompt  = htmlspecialchars(jsString(array(findtekst('4996|Hvad skal serienummeret omdøbes til?', $sprog_id), "\n", findtekst('1497|Serienummer', $sprog_id), ": ", $serienr), "Windows-1252"), ENT_QUOTES, 'UTF-8');
            $renameConfirm = htmlspecialchars(jsString(array(findtekst('4997|Omdøb', $sprog_id), " ", $serienr, " ", findtekst('904|til', $sprog_id), " "), "Windows-1252"), ENT_QUOTES, 'UTF-8');
            $deleteConfirm = htmlspecialchars(jsString(array(findtekst('1099|Slet', $sprog_id), " ", $serienr, "?"), "Windows-1252"), ENT_QUOTES, 'UTF-8');

            return <<<HTML
            <td class='filler-row'> <!-- Automatically gets removed on export -->
                <div style='display: flex;'>
                    <svg
                        onclick="
                            const name = prompt({$renamePrompt});
                            if (name === null) return;

                            document.getElementsByName('serienr_id')[0].value='{$row['id']}';
                            document.getElementsByName('vare_id')[0].value='{$row['vare_id']}';
                            document.getElementsByName('rename')[0].value=name;

                            if (confirm({$renameConfirm}+name+'?')) {
                                document.getElementsByName('rename')[0].form.submit();
                            } else {
                                document.getElementsByName('rename')[0].value='';
                            }

                            "
                        style="cursor: pointer"
                        xmlns="http://www.w3.org/2000/svg" height="22px" viewBox="0 -960 960 960" width="22px" fill="#000000"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/>
                    </svg>
                    <svg 
                        onclick="
                            document.getElementsByName('serienr_id')[0].value='{$row['id']}';
                            document.getElementsByName('vare_id')[0].value='{$row['vare_id']}';
                            document.getElementsByName('delete')[0].value=1;

                            if (confirm({$deleteConfirm})) {
                                document.getElementsByName('rename')[0].form.submit();
                            } else {
                                document.getElementsByName('delete')[0].value='';
                            }

                            "
                        style="cursor: pointer"
                        xmlns="http://www.w3.org/2000/svg" height="22px" viewBox="0 -960 960 960" width="22px" fill="#000000"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/>
                    </svg>
                </div>
            </td>
HTML;
        } else {
            return "<td></td>"; 
        }
    } : NULL,

    "columns" => $columns,
    "filters" => $filters,
);


print "<div style='width: 100%; height: calc(100vh - 34px - 16px);'>";
create_datagrid("serienr", $data);
print "</div>";

print <<<HTML
    <form method='post' action=''>
        <input name="serienr_id" type="hidden">
        <input name="vare_id" type="hidden">
        <input name="rename" type="hidden">
        <input name="delete" type="hidden">
</form>
HTML;
?>

<?php
$steps = array();
$steps[] = array(
    "selector" => "#back-btn",
    "content" => findtekst('2645|Klik her for at vende tilbage til varelisten', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".serienr",
    "content" => findtekst('2655|Søg efter et eksisterende serienummer i dit system', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".lager_total",
    "content" => findtekst('2647|Viser hvor mange enheder af varen der er på lager', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".kobs_kontonr,.kobs_ordre",
    "content" => findtekst('2656|Her kan du se hvor varen blev købt, hvilken leverandør den blev købt hos, og ordrenummeret', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".salgs_kontonr,.salgs_ordre_nr",
    "content" => findtekst('2657|Her kan du finde oplysninger om hvor varen blev solgt, hvem køberen var, og ordrenummeret', $sprog_id)."."
);
$steps[] = array(
    "selector" => ".salgs_kontonr,.salgs_ordre_nr,#tmp",
    "content" => findtekst('2658|Hvis serienummeret ikke er solgt, kan du slette eller redigere det', $sprog_id)."."
);


include (get_relative()."includes/tutorial.php");
create_tutorial("vareliste", $steps);

?>