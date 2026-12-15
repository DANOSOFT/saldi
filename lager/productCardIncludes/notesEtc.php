<?php 
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ----/lager/varekort_includes/notesEtx.php----ver 5.1.1---2026-12-14-----
// LICENS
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
// 2020.11.22 PHR - Created this file from notes section of ../varekort.php
// 17/05-2023 PBLM - Fixed made rental button work
// 20230827 PHR - Changed $box8 to $stockItem
// 20240527 MMK - Added Wolt intergration settings
// 20260902 Sawaneh Added id pcSecNotes so the field-visibility panel can toggle the section
// 20261103 CL/SS SD-802 'Tillad oversalg' checkbox (varer.oversalg) where the Shopify schema added the column
// 20261114 CL/ASR The "Volt intergeret" checkbox is gone: the Wolt integration it was meant for was never built, and nothing saved or read it.
// 20261209 CL/SS Udgået was shown ticked for an item stored with lukket='' (PHP 8: '' == 0 is false), so saving the card closed it.
//                Now ticked only for a set value, the same test the save and the POS scan use.
// 20261214 CL/SS MB-222 Udgået is ticked through item_is_closed(), as the item list and the POS scan decide it: only '1' and the old 'on'.

include("../includes/topline_settings.php");
require_once __DIR__ . '/../../includes/stdFunc/itemClosed.php';

print "\n<!-- productCardIncludes/notesEtc.php start -->\n";

print "<tr><td id='pcSecNotes' valign='top' colspan='3'><table border='0' width='100%'><tbody>\n"; # Notetabel ->
 
$noteChecked = $note_on_orderline ? 'checked' : '';
print "<tr><td valign='top'>".findtekst(391,$sprog_id)."&nbsp;
<label title='When checked, the item note is automatically copied to the order line description when this item is added to an order'>\n
<input class='inputbox' type='checkbox' name='note_on_orderline' $noteChecked>\n
&nbsp;Add note to order line</label>\n
</td>\n";

print "<td colspan='6'><textarea name='notes' rows='4' cols='100'>$notes</textarea></td>\n";

print "<td><button type='button' style='$buttonStyle; width:100%; height:20px' id='rentItem'>".findtekst('2050|Udlejning', $sprog_id)."</button></td>\n";
print "</tr>\n";

print "<tr><td valign='top'>".findtekst(2144,$sprog_id)."</td>\n";
print "<td colspan='6'><textarea name='notesInternal' rows='".($notesInternal != "" ? 4 : 2)."' cols='100'>$notesInternal</textarea></td>\n";
print "</tr><tr>\n";
($serienr == 'on')?$checked = 'checked':$checked = null;
if  ($stockItem == 'on') print "<td></td><td>Serienr.&nbsp;<input class='inputbox' type='checkbox' name='serienr' $checked></td>\n";
# print "<td>Serienr&nbsp;<input class='inputbox' type=checkbox name=serienr></td>\n";
else print "<td></td>\n";
$r=db_fetch_array(db_select("select count(id) as lev_antal from vare_lev where vare_id='$id'",__FILE__ . " linje " . __LINE__));
$lev_antal=$r['lev_antal']*1;
($samlevare)?$checked='checked':$checked=''; 
($beholdning || $lev_antal || $varianter)?$readonly='disabled':$readonly='';
$title = "Afmærk her hvis varen er en samlevare ";
$title.= "Feltet er låst, hvis beholdningen er forskellig fra 0, der er varianter på varen eller varen indgår i en uafsluttet ordre";
print "<td><span title='$title'>Samlevare</span>";
print "&nbsp;<input $readonly title='$title' class='inputbox' type=checkbox name='samlevare' $checked></td>";
if ($readonly) print "<input type=hidden name='samlevare' value='$samlevare'>";
if (!item_is_closed($lukket)) print "<td>Udg&aring;et &nbsp;<input class='inputbox' type=checkbox name=lukket></td>";
else print "<td>Udg&aring;et &nbsp;<input class='inputbox' type=checkbox name=lukket checked></td>";
if ($oversellColumn) print "<td>" . findtekst(8030, $sprog_id) . "&nbsp;<input class='inputbox' type='checkbox' name='oversalg' " . ($oversalg == 'on' ? 'checked' : '') . "></td>";
print "</tbody></table></td></tr>\n";# <- Note tabel 
print "<!-- varekort_includes/notesEtc.php end -->\n"; 

?>
<script>
    document.getElementById('rentItem').addEventListener('click', () => {
        fetch("../rental/rental.php?subItemId=<?php print $id; ?>")
        .then(res => res.json())
        .then(res => {
            alert(res.message)
        })
    });
</script>
