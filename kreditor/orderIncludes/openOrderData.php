<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- kreditor/orderIncludes/openOrderData.php --- ver 5.1.1 --- 2026-12-03 ---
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
// 20221106 PHR - Various changes to fit php8 / MySQLi
// 20221104 MLH added lookup function for the delivery address fields
// 20221104 MLH added Rekv.nr. field
// 20221104 MLH added email and udskriv_til
// 20230105 MLH added mail_text and mail_subj
// 20250415 LOE Some variables initialized and others checked before using.
// 20250503 LOE reordered mix-up text_id from tekster.csv in findtekst()
// 20260217 PHR Added 'kundeordrnr'
// 20260312 PHR Added Afd, depNumbers, depNames, oldDep, employees & oldRef
// 20260521 LOE Added check to set afd based on first employee if no match is found for ref in employees list
// 20260713 MJ Fix ref SELECT: add selected='selected', preserve stored ref when not in active employee list, fix </select> typo. Same fix for afd SELECT.
// 20260811 Sawaneh Header padded with the second empty cell for status < 1, so the Expiry date and
//                  Batch no. columns line up with the inputs on draft orders.
// 20260923 CL/SZ Include varer.has_due_date in the has_expiry_items check, not just group-level
//                 box9 (CodeRabbit, PR #608): an item flagged has_due_date under a group without
//                 box9='on' was skipping the whole batch input block and saving NULL over any
//                 existing batch data.
// 20260924 CL/SZ Left-join grupper instead of inner-joining it (CodeRabbit, PR #608): an item
//                 with has_due_date=TRUE but no current-year VG group row was still being
//                 dropped by the join before the has_due_date check ran.
// 20261013 CL/MJ On a purchase order the delivery-date field is labelled Forventet lev. dato (text 8407) instead of sharing text 886 with sales orders, where it keeps reading Dato for levering.
// 20261030 CL/MJ Text 7636 is now 8407: #921 also adds 7636, and findtekst() keeps the first text a tenant stores for an id.
// 20261105 CL/LH $firstEmployee starts empty, so the Afd fallback no longer reads it unset when Vor ref. is already the first employee or there are none (testlab DEVY-7).
// 20261105 CL/MMR SST-951 The order's language (Baggrund, as on a sales order) can be chosen on a saved order when forms exist in more than one language.
//                 A blank order has no field: the order gets its language from the supplier's group when it is created.
//                 The mail subject and text placeholders follow the order's language instead of always Dansk.
// 20261109 CL/SZ MB-136 The Att. (kontakt) field escapes its value, so a name like Bo O'Neill shows in full and is not saved back as Bo O.
// 20261120 CL/SZ MB-139 The header fields (address, e-mail, CVR-nr., delivery address and Rekv. nr.) escape their values, so O'Brien Trading shows in full and Gem no longer saves it back as O.
// 20261126 CL/SZ MB-136 An order without a contact prints an empty Att. field without a deprecation.
// 20261126 CL/SZ MB-139 The escaping keeps ENT_SUBSTITUTE, so a value with a byte the charset can't read shows with a replacement character instead of an empty field that Gem would save.
// 20261203 CL/SZ MB-136 The Att. (kontakt) field keeps ENT_SUBSTITUTE too, like the other header fields since MB-139.
//
/*
$attachId    = null;
$email       = null;
$kundeordnr  = null;
$projekt[0]  = null;
$udskriv_til = null;
*/
include '../includes/topline_settings.php';
print "<!-- BEGIN orderIncludes/openOrderData.php -->";
/*
$attachId    = if_isset($attachId,NULL);
$email       = if_isset($email,NULL);
$kundeordnr  = if_isset($kundeordnr,NULL);
$projekt[0]  = if_isset($projekt[0],NULL);
$ref         = if_isset($ref,NULL);
$udskriv_til = if_isset($udskriv_til,'PDF');
*/
print "<tr><td><table cellpadding='0' cellspacing='0' border='0'style='width:355px' >";
print "<tr><td style='width:100px'>".findtekst(276,$sprog_id)."</td><td style='width:250px'>";
if (trim($kontonr)) {
	print "<input class='inputbox' readonly=readonly style='width:250px' name='kontonr' onfocus='document.forms[0].fokus.value=this.name;' value='$kontonr'></td></tr>\n";
} else {
	print "<input class='inputbox' type='text' style='width:250px' name='kontonr' onfocus='document.forms[0].fokus.value=this.name;' ";
	print "value='$kontonr' onchange='javascript:docChange = true;'></td></tr>\n";
}
print "<tr><td>".findtekst(360,$sprog_id)."</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name='firmanavn' ";
print "onfocus='document.forms[0].fokus.value=this.name;' value='" . htmlspecialchars($firmanavn ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>".findtekst(648,$sprog_id)."</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name='addr1' ";
print "onfocus='document.forms[0].fokus.value=this.name;' value='" . htmlspecialchars($addr1 ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td></td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name='addr2' ";
print "onfocus='document.forms[0].fokus.value=this.name;' value='" . htmlspecialchars($addr2 ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>".findtekst(549,$sprog_id)."</td>";
print "<td><input class='inputbox' type='text' style='width:50px' name='postnr' ";
print "onfocus='document.forms[0].fokus.value=this.name;' value='" . htmlspecialchars($postnr ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'>";
print "<input class='inputbox' type='text' style='width:200px' name=bynavn onfocus='document.forms[0].fokus.value=this.name;' value='" . htmlspecialchars($bynavn ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>".findtekst(364,$sprog_id)."</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name='land' ";
print "value='" . htmlspecialchars($land ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>Att.:</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name='kontakt' ";
print "onfocus='document.forms[0].fokus.value=this.name;' value='" . htmlspecialchars($kontakt ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "</tbody></table></td>";
print "<td><table cellpadding='0' cellspacing='0' border='0'>";
if (!$id) {
	print "<tr><td colspan='4' width='100%' align='center' valign='top'><span title='".findtekst(1507, $sprog_id)."'>";
	print "<a href=ublimport.php>".findtekst(943,$sprog_id)."</a></span></td></tr>";
	print "<tr><td colspan='4' width='100%'><hr width='90%'></td></tr>";
	$id = 0;
}
#20221104 BEGIN
print "<tr><td>".findtekst(402,$sprog_id)."</td>";
print "<td><input class='inputbox' type='text' style='width:110px;' name='email' value='" . htmlspecialchars($email ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td>";
print "<td>".findtekst(2306,$sprog_id)."</td><td><select class='inputbox' style='width:130px' name='udskriv_til' onchange='javascript:docChange = true;'>\n";  #onchange='this.form.submit()'
print "<option value='PDF' ".((!$email || $udskriv_til=="PDF")?"selected='selected'":"").">PDF</option>\n";
print "<option value='email' ".(($email && $udskriv_til=="email")?"selected='selected'":"")." title=\"".findtekst(1450, $sprog_id)."\">".findtekst(652, $sprog_id)."</option>\n";
print "</SELECT></td></tr>\n";
#20221104 END
// SST-951: the language of the order's documents, like the Baggrund select on a sales order (debitor/ordre.php).
// Only on a saved order: on a blank one the posted default would overwrite the language insertAccount() takes from the supplier's group.
if ($id && db_fetch_array(db_select("select distinct sprog from formularer where sprog != 'Dansk'", __FILE__ . " linje " . __LINE__))) {
	$orderSprog = empty($formularsprog) ? 'Dansk' : $formularsprog;
	print "<tr><td></td><td></td>";
	print "<td title=\"" . findtekst('1468|Sprog som skal anvendes på dokumenter som tilbud, ordrer, fakturaer med videre.', $sprog_id) . "\">" . findtekst('571|Baggrund', $sprog_id) . "</td>";
	print "<td><select class='inputbox' style='width:130px' name='sprog' onchange='javascript:docChange = true;'>\n";
	$sprogQ = db_select("select distinct sprog from formularer order by sprog", __FILE__ . " linje " . __LINE__);
	while ($sprogRow = db_fetch_array($sprogQ)) {
		$sprogValue    = htmlspecialchars($sprogRow['sprog'], ENT_QUOTES);
		$sprogLabel    = ($sprogRow['sprog'] === 'Dansk') ? (($sprog_id == 1) ? 'Standard' : 'Default') : $sprogValue;
		$sprogSelected = (strtolower($sprogRow['sprog']) === strtolower($orderSprog)) ? " selected='selected'" : '';
		print "<option value='$sprogValue'$sprogSelected>$sprogLabel</option>\n";
	}
	print "</select></td></tr>\n";
}

print "<tr><td>CVR-nr.</td>";
print "<td><input class='inputbox' type='text' style='width:110px;' name=cvrnr value='" . htmlspecialchars($cvrnr ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td>";
$dkmomssats=dkdecimal($momssats,2);
print "<td>".findtekst(770,$sprog_id)."</td><td><input class='inputbox' type='text' style='text-align:right;width:110px;' name='momssats' value='$dkmomssats' ";
print "onchange='javascript:docChange = true;'>%</td></tr>\n";
print "<tr><td>".findtekst(881,$sprog_id)."</td><td><input class='inputbox' type='text' style='text-align:right;width:110px;' name='ordredato' value='$ordredato' ";
print "onchange='javascript:docChange = true;'></td>";
print "<td>".findtekst('8407|Forventet lev. dato',$sprog_id)."</td><td><input class='inputbox' type='text' type='text' style='text-align:right;width:110px;' name='levdato' value='$levdato' ";
print "onchange='javascript:docChange = true;'></td></tr>\n";
$list=array();
$beskriv=array();
$list[0]='DKK';
$x=0;
$q = db_select("select * from grupper where art = 'VK' order by box1 ",__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)){
	$x++;
	$list[$x]=$r['box1'];
	$beskriv[$x]=$r['beskrivelse'];
}
$tmp=$x;
if ($x>0) {
	$list[0]='DKK';
	$beskriv[0]='Danske kroner';
	print "<tr><td>Valuta</td>";
	print "<td><input class='inputbox' style='width:110px;' name='valuta' value='$valuta' onfocus='document.forms[0].fokus.value=this.name;'></td>";
} else print "<tr><td width=200></tr>";
$list=array();
$beskriv=array();
$x=0;
$q = db_select("select * from grupper where art = 'PRJ' order by kodenr",__FILE__ . " linje " . __LINE__);
while ($r = db_fetch_array($q)){
	$x++;
	$list[$x]=$r['kodenr'];
	$beskriv[$x]=$r['beskrivelse'];
}
$prj_antal=$x;
if ($x>0) {
	$vis_projekt='1';
	print "<td><span title= '".findtekst(950, $sprog_id)."';>".findtekst(553, $sprog_id)."</span></td>";
	print "<td><input class='inputbox' style='width:110px;' name='projekt[0]' value='{$projekt[0]}' onfocus='document.forms[0].fokus.value=this.name;'></td></tr>";
} else print "<tr><td</tr>";

print "<tr><td>".findtekst(935,$sprog_id)."</td>";
print "<td colspan='1'><select style='text-align:right;width:75px;' class='inputbox' name=betalingsbet>";
print "<option>$betalingsbet</option>";
if ($betalingsbet!='Forud') print "<option>".findtekst(369,$sprog_id)."</option>";
if ($betalingsbet!='Kontant') print "<option>".findtekst(370,$sprog_id)."</option>";
if ($betalingsbet!='Efterkrav') print "<option>".findtekst(371,$sprog_id)."</option>";
if ($betalingsbet!='Netto') print "<option>".findtekst(372,$sprog_id)."</option>";
if ($betalingsbet!='Lb. md.') print "<option>Lb. md.</option>";
if (($betalingsbet=='Kontant')||($betalingsbet=='Efterkrav')||($betalingsbet=='Forud')) $betalingsdage='';
	elseif (!$betalingsdage) $betalingsdage='Nul';
if ($betalingsdage) {
	if ($betalingsdage=='Nul') $betalingsdage=0;
	print "</SELECT>&nbsp;+<input class='inputbox' type='text' style='text-align:right;width:35px;' name='betalingsdage' value='$betalingsdage' "; 
	print "onchange='javascript:docChange = true;'></td>";
}
print "<td>";
if ($id) {
	$txt671 = findtekst('671|Bilag', $sprog_id);
	print "<b>$txt671</b></td><td align = 'center'>";
	// if (count($attachId) >= 1) {
	// 	print "<select name = 'showAttachment' id = 'showAttachment'>";
	// 	for ($x=0;$x<count($attachId);$x++) {
	// 		print "<option value = '$attachName[$x]'>substr($attachName[$x],0,25)</option>";
	// 	}	

	if (is_array($attachId) && count($attachId) >= 1) {
        print "<select name = 'showAttachment' id = 'showAttachment'>";
        for ($x = 0; $x < count($attachId); $x++) {
            $shortName = substr($attachName[$x], 0, 25);
            print "<option value = '$attachName[$x]'>$shortName</option>";
        }

		print "</select><br>";
		print "<script type='text/javascript'>
			var urlmenu = document.getElementById( 'menu1' )
			urlmenu.onchange = function() { 
				window.open( this.options[ this.selectedIndex ].value, '_self');
			};
		</script>";
	}
	$qtxt = "select id from documents where source = 'creditorOrder' and source_id = '$id'";
	if ($r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) $clip = 'paper.png';
	else $clip = 'clip.png';
	print "<a href='../includes/documents.php?source=creditorOrder&&ny=ja&sourceId=$id'>";
	print "<img src='../ikoner/$clip' style='width:20px;height:20px;'></a>";
}
print "</td></tr>";

$txt1097 = findtekst('1097|Vor ref.', $sprog_id);
print "<tr><td>$txt1097</td>";
#print "<td><input class='inputbox' style='width:110px;' name='ref' value='$ref' onfocus='document.forms[0].fokus.value=this.name;'></td>";
print "<td>";
print "<input type = 'hidden' name = 'oldRef' value = '$ref'>";
$firstEmployee = '';
if (count($employees)) {
	$refInList = in_array($ref, $employees);
	print "<select class='inputbox' style='width:110px;'  name = 'ref'>";
	if ($ref && !$refInList) {
		print "<option value='$ref' selected='selected'>$ref</option>";
	}
	for ($i=0;$i<count($employees);$i++) {
		$sel = ($ref == $employees[$i]) ? " selected='selected'" : "";
		print "<option value='$employees[$i]'$sel>$employees[$i]</option>";
		if ($i == 0 && $ref != $employees[$i]) $firstEmployee = $employees[$i];
	}
	print "</select>";
} else print $ref;
print "</td>";

//use the $firstEmployee to get the afd
if(!$afd && $firstEmployee){
	$query = db_select("SELECT afd FROM ansatte WHERE navn = '$firstEmployee'",__FILE__ . " linje " . __LINE__);
	if($r = db_fetch_array($query)){
		$afd = $r['afd'];
	}
}

if (count($depNumbers)) {
	print "<td>Afd</td>";
#print "<td><input class='inputbox' style='width:110px;' name='adf' value='$afd' onfocus='document.forms[0].fokus.value=this.name;'></td>";
print "<td>";
print "<input type = 'hidden' name = 'oldDep' value = '$afd'>";
	print "<select class='inputbox' style='width:110px;'  name = 'afd'>";
	for ($i=0;$i<count($depNumbers);$i++) {
		$sel = ($afd == $depNumbers[$i]) ? " selected='selected'" : "";
		print "<option value='$depNumbers[$i]'$sel>$depNumbers[$i] : $depNames[$i]</option>";
	}
	print "</select>";
}
print "</tr>";
if (count($lager_nr)) {
	print "<tr><td>Lager</td>";
	print "<td colspan='1'><select style='text-align:right;width:110px;' class='inputbox' name='lager'>";
	for ($x=0;$x<count($lager_nr);$x++) {
		if ($lager==$lager_nr[$x]) print "<option value='$lager_nr[$x]'>$lager_nr[$x]: $lager_navn[$x]</option>";
	}
	for ($x=0;$x<count($lager_nr);$x++) {
		if ($lager!=$lager_nr[$x]) print "<option value='$lager_nr[$x]'>$lager_nr[$x]: $lager_navn[$x]</option>";
	}
	print "</td></tr>";
}

if ($status==0){print "<tr><td>".findtekst('555|Godkend', $sprog_id)."</td><td><input class='inputbox' type=checkbox name=godkend></td></tr>\n";}
#elseif ($status==1) {
#	$query = db_select("select * from batch_kob where ordre_id=$id",__FILE__ . " linje " . __LINE__);
#	if(db_fetch_array($query)){print "<tr><td>Dan lev. fakt.</td><td><input class='inputbox' type=checkbox name=godkend></td></tr>\n";}
#	else {
#$query = db_select("select * from batch_salg where ordre_id=$id",__FILE__ . " linje " . __LINE__);
#if(db_fetch_array($query)){print "<tr><td>Dan lev. fakt.</td><td><input class='inputbox' type=checkbox name=godkend></td></tr>\n";}
#	}
#}
#elseif ($status==1){print "<tr><td>Modtag</td><td><input class='inputbox' type=checkbox name=modtag></td></tr>\n";}
else {
	print "<tr><td width=200>".findtekst('828|Fakturanr.', $sprog_id)."</td><td colspan='2'><input class='inputbox' type='text' size=23 name=fakturanr value='$fakturanr' onchange='javascript:docChange = true;'></td></tr>\n";
}
print "</tbody></table></td>";
print "<td align=center><table border = '0' cellpadding= '0' cellspacing= '0'>";
print "<tr><td colspan='2' ><button type='button' class='button gray medium' style='width:100%; cursor: pointer; $buttonStyle' onclick=\"window.location.href='orderIncludes/dropshipping.php?id=$id'\">".findtekst('554|Leveringsadresse', $sprog_id)."</button></td></tr>\n";
print "<tr><td colspan='2' align=center><hr></td></tr>\n";
print "<tr><td>".findtekst('360|Firmanavn', $sprog_id)."</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name=lev_navn value='" . htmlspecialchars($lev_navn ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>".findtekst('648|Adresse', $sprog_id)."</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name=lev_addr1 value='" . htmlspecialchars($lev_addr1 ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td></td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name=lev_addr2 value='" . htmlspecialchars($lev_addr2 ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>".findtekst('549|Postnr, by', $sprog_id)."</td><td><input class='inputbox' type='text' size=4 name=lev_postnr value='" . htmlspecialchars($lev_postnr ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'>&nbsp;<input class='inputbox' type='text' size=16 name=lev_bynavn value='" . htmlspecialchars($lev_bynavn ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>Att.:</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name=lev_kontakt value='" . htmlspecialchars($lev_kontakt ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n";
print "<tr><td>".findtekst('2129|Rekv. nr.', $sprog_id).":</td><td colspan='2'><input class='inputbox' type='text' style='width:250px' name='kundeordnr' value='" . htmlspecialchars($kundeordnr ?? '', ENT_QUOTES | ENT_SUBSTITUTE, $charset) . "' onchange='javascript:docChange = true;'></td></tr>\n"; #20221104
print "</td></tr></tbody></table></td>";
print "</td></tr>";



#20230105 BEGIN
if ($udskriv_til=='email') {
	if (empty($formularsprog)) $formularsprog = 'Dansk';

	if ($status<=1) $form_nr=12;
	if ($status==2) $form_nr=13;
	if ($status>2) $form_nr=14;

	$std_subj = $std_txt = $std_txt_title = '';
	
	$q = db_select("select * from formularer where formular='$form_nr' and art='5' and lower(sprog)='".strtolower($formularsprog)."'",__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		if ($r['xa']=='1') $std_subj=$r['beskrivelse'];
		elseif ($r['xa']=='2') $std_txt_title=$r['beskrivelse'];
		else {
			if (strpos($std_txt_title,'<br>')) list($std_txt,$tmp)=explode("<br>",$std_txt_title);
			else $std_txt=$std_txt_title;
		}	
		($mail_text)?$std_txt_title=$mail_text:$std_txt_title=str_replace("<br>","",$std_txt_title);
	}
	print "<tr><td align=\"center\" colspan=\"3\"><table cellpadding=\"0\" cellspacing=\"0\" border=\"0\" width=\"100%\"><tbody>\n"; #Tabel 2.4 ->
	print "<tr><td width=\"120px\">Mail emne</td><td><input class=\"inputbox\" type=\"text\" style=\"width:1000px;\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_subj\" placeholder=\"$std_subj\" value=\"$mail_subj\" onchange=\"javascript:docChange = true;\"></td>";
	print "</tr><tr><td valign=\"top\">".findtekst('585|Mail tekst', $sprog_id)."</td><td title=\"$std_txt_title\">";
	if ($mail_text) {
		print "<textarea style=\"width:1000px;\" rows=\"2\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_text\" onchange=\"javascript:docChange = true;\">$mail_text</textarea>\n";
	} else {
		print "<input class=\"inputbox\" type=\"text\" style=\"width:1000px;\" onfocus=\"document.forms[0].fokus.value=this.name;\"name=\"mail_text\" placeholder=\"$std_txt\" value=\"$mail_text\" onchange=\"javascript:docChange = true;\">";
	}
	print "</td></tr></tbody></table></td></tr>\n"; # <- Tabel 2.4
}
#20230105 END
print "<tr><td align=center colspan=3><table cellpadding='1' cellspacing='0' width='100%' border = '0'><tbody>";
print "<tr>";

if ($status==1) {
	print "<td align=center title='".findtekst('1502|Position (ordrelinjenummer)', $sprog_id)."'>Pos.</td><td align=center title='".findtekst(320, $sprog_id)."'>".findtekst(917, $sprog_id).".</td><td align=center title='".findtekst(1511, $sprog_id)."'>".findtekst(952, $sprog_id).".</td><td align=center>".findtekst(916, $sprog_id)."</td><td align=center>".findtekst(945, $sprog_id)."</td><td align=center>".findtekst(914,$sprog_id)."</td><td align=center>".findtekst(915, $sprog_id)."</td><td align=center title='".findtekst(1503, $sprog_id)."'>%</td><td align=center>".findtekst(947, $sprog_id)."</td>";
	if ($vis_projekt && $projekt[0]) print "<td align=center title='".findtekst(1509, $sprog_id)."'>Proj.</td>";
	if ($art=='KK') print "<td colspan='2' align='center' title='".findtekst(1508, $sprog_id)."'>".findtekst(937, $sprog_id)."</td>";
	elseif ($submit == 'split') {
		print "<td colspan='2' align='center' title='".findtekst(200, $sprog_id)."'>".findtekst(2009, $sprog_id)."</td>";
	} else print "<td colspan='2' align='center' title='".findtekst(1510, $sprog_id)."'>".findtekst(1485, $sprog_id)."</td>";
}
else {
	print "<td align=center title='".findtekst(1502, $sprog_id)."'>Pos.</td><td align=center title='".findtekst(320, $sprog_id)."'>".findtekst(917, $sprog_id).".</td><td align=center title='".findtekst(1511, $sprog_id)."'>".findtekst(952, $sprog_id).".</td><td align=center>".findtekst(916, $sprog_id)."</td><td>".findtekst(945, $sprog_id)."</td><td align=center>".findtekst(914,$sprog_id)."</td><td align=center>".findtekst(915, $sprog_id)."</td><td align=center title='".findtekst(1503, $sprog_id)."'>%</td><td align=center>".findtekst(947, $sprog_id)."</td>";
	if ($vis_projekt && $projekt[0]) print "<td align=center title='".findtekst(1509, $sprog_id)."'>Proj.</td>";
	# Two pads: every line prints two empty cells when status < 1 (openOrderLines.php), so the
	# header needs both or the trailing columns - Expiry date / Batch no. - sit one column off.
	elseif ($status < 1) print "<td></td><td></td>";
	if ($status >= 2) {
		if ($art=='KK') print "<td colspan='2' align='center' title='".findtekst(1508, $sprog_id)."'>".findtekst(937, $sprog_id)."</td>";
		else print "<td colspan='2' align='center' title='".findtekst(1510, $sprog_id)."'>".findtekst(1485, $sprog_id)."</td>";
	}
}
if ($omlev) print "<td title ='".findtekst(1512, $sprog_id)."'>O/B</td>";

// Check if any items on this order belong to a product group with batch tracking enabled
// (grupper.box9 = 'on' for art='VG'). Query DB directly since line data is loaded after this header.
$has_expiry_items = false;
if ($id) {
	$_eq = db_select("SELECT ol.vare_id FROM ordrelinjer ol JOIN varer v ON v.id = ol.vare_id LEFT JOIN grupper g ON g.kodenr = v.gruppe AND g.art = 'VG' AND g.fiscal_year = '$regnaar' WHERE ol.ordre_id = '$id' AND (g.box9 = 'on' OR v.has_due_date = TRUE) LIMIT 1", __FILE__ . " linje " . __LINE__);
	if (db_fetch_array($_eq)) $has_expiry_items = true;
}
if ($has_expiry_items) {
	print "<td align='center' style='min-width:130px;white-space:nowrap;'>".findtekst('5001|Udl&oslash;bsdato', $sprog_id)."</td>";
	print "<td align='center' style='min-width:90px;white-space:nowrap;'>".findtekst('5005|Batchnr.', $sprog_id)."</td>";
}
if ($labelprint) print "<td></td>";

print "</tr>\n";
print "<!-- END orderIncludes/openOrderData.php -->";

?>
	
