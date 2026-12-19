<?php
//
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20261103 CL/MMR SD-799 The created/transferred/approved/rejected "by" labels use the author text.
// 20261218 LOE SST-937 The created/transferred/approved/rejected dates go through datotidTilDatoOgTid(), so a text value cannot stop the slip page with a date() TypeError.
// 20261218 LOE SST-937 (review) The four slip dates are trimmed before the date rows are drawn, so a space-only value omits the row and does not hide the approved date.
// 20261218 LOE SST-937 (review) The trimmed dates are display-only ($visOprettet, $visAfsluttet, $visGodkendt, $visAfvist), so the rest of the page still uses the stored values.

function vis_loen($id) {
	global $charset;
	global $sprog_id;
	global $bgcolor;
	global $brugernavn;
	global $ansat_id;
	global $sag_rettigheder;

	$id*=1;
	$ansat_id=array();
	$loen_km=array();
	$r=db_fetch_array(db_select("select * from loen where id = '$id'",__FILE__ . " linje " . __LINE__));
	$loen_nr=$r['nummer']*1;
	$loen_tekst=$r['tekst'];
	$hvem=$r['hvem'];
	$sag_id=$r['sag_id']*1;
	$opg_id=$r['opg_id']*1;
	$sag_ref=$r['sag_ref'];
	$loendate=$r['loendate'];
	$oprettet=$r['oprettet'];
	$afsluttet=$r['afsluttet'];
	$godkendt=$r['godkendt'];
	$afvist=$r['afvist'];
	$oprettet_af=$r['oprettet_af'];
	$afsluttet_af=$r['afsluttet_af'];
	$godkendt_af=$r['godkendt_af'];
	$afvist_af=$r['afvist_af'];
	$afvist_pga=$r['afvist_pga'];
	$listevalg=$r['kategori'];
	$loen=$r['loen'];
	$sum=$r['sum'];
	$opg_nr=$r['opg_nr'];
	$opgave_id=$r['opg_id'];
	$master_id=$r['master_id'];
	$loen_art=$r['art'];
	$feriefra=$r['feriefra']; // indsat 20140627
	$ferietil=$r['ferietil']; // indsat 20140627
	if ($loen_art=='akk_afr' && !$afsluttet) {
		$ansatte=NULL;
		$datoer=NULL;
		$fordeling=$r['fordeling'];
		$loen_fordeling=explode(chr(9),$fordeling);
		$timer=NULL;
		$t50pct=NULL;
		$t100pct=NULL;
		$loen_dato=NULL;
		$skur1=NULL;
		$skur2=NULL;
		$korsel=NULL;
#		$fordeling=NULL;
	} else {
		$ansatte=$r['ansatte'];
		$datoer=$r['datoer'];
		$fordeling=$r['fordeling'];
		$timer=$r['timer'];
		$t50pct=$r['t50pct'];
		$t100pct=$r['t100pct'];
		list($skur1,$skur2)=explode("|",$r['skur']);
		list($km,$km_sats,$km_fra)=explode("|",$r['korsel']);
	if ($ansatte) {
			$ansat_id=explode(chr(9),$ansatte);
			$loen_fordeling=explode(chr(9),$fordeling);
			$loen_date=explode(chr(9),$datoer);
			$loen_loen=explode(chr(9),$loen);
			$loen_timer=explode(chr(9),$timer);
			$loen_50pct=explode(chr(9),$t50pct);
			$loen_100pct=explode(chr(9),$t100pct);
			$loen_skur1=explode(chr(9),$skur1);
			$loen_skur2=explode(chr(9),$skur2);
			$loen_km=explode(chr(9),$km);
		} 
	}
	if ($loen_art=='akkord' || $loen_art=='akktimer'){
		if ($master_id) {
			if ($r2=db_fetch_array(db_select("select nummer from loen where id='$master_id' and sag_id='$sag_id' and opg_id='$opg_id'",__FILE__ . " linje " . __LINE__))) {
				$master_nr=$r2['nummer'];
			}	else {
				db_modify("update loen set master_id='0',godkendt='' where id='$id'",__FILE__ . " linje " . __LINE__);
				$master_id=NULL;
				$master_nr=NULL;
				$godkendt=NULL;
			}
		} 
	}
	if (!$afsluttet) {
		$r=db_fetch_array(db_select("select * from grupper where art='loen'",__FILE__ . " linje " . __LINE__));
		list($skur_sats1,$skur_sats2)=explode(chr(9),$r['box1']);
		$sygdom_sats=$r['box2'];
		$skole_sats=$r['box3'];
		$plads_sats=$r['box7'];
		list($traineemdr,$traineepct)=explode(chr(9),$r['box5']);
		list($km_sats,$km_fra)=explode(chr(9),$r['box6']);
		//list($overtid_50pct,$overtid_100pct)=explode(chr(9),$r['box8']);
	}
	
	if ($loen_art=='akk_afr' && $sag_id && !$afsluttet) {
	## 20130301 Finder ikke afvist selvom afvist er '' - derfor dette.	
#		if ($opg_id) $qtxt="select * from loen where sag_id = '$sag_id' and opg_id='$opg_id' and art='akktimer' and afvist='' and (master_id='$id' or master_id=0 or master_id is NULL) and id != '$id' order by loendate";
#		else $qtxt="select * from loen where sag_id = '$sag_id' and kategori = '$listevalg' and art='akktimer' and afsluttet='' and afvist='' and  and id != '$id' order by loendate";
		#20131003 tilføjet and opg_id='$opg_id' 
		$qtxt="select * from loen where sag_id = '$sag_id' and opg_id='$opg_id' and art='akktimer' and id != '$id' and (master_id='$id' or master_id='0' or master_id is NULL) order by loendate";
		$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
		$y;
		while ($r=db_fetch_array($q)) {
			if (!trim($r['afvist']) and ((!trim($r['afsluttet']) and $r['kategori']==$listevalg) || $r['opg_id']==$opg_id)) {	## 20130301 Query finder ikke afvist selvom afvist er '' - derfor dette.	
# 			if (!trim($r['afvist']) and !trim($r['afsluttet']) and $r['opg_id']==$opg_id)) {	## 20130301 Query finder ikke afvist selvom afvist er '' - derfor dette.	
				if ($ansatte){ # 20141103 
					$ansatte.=chr(9).$r['ansatte'];
					$fordeling.=chr(9).$r['fordeling'];
					$loen.=chr(9).$r['loen'];
					$timer.=chr(9).$r['timer'];
					$t50pct.=chr(9).$r['t50pct'];
					$t100pct.=chr(9).$r['t100pct'];
					list($s1,$s2)=explode("|",$r['skur']);
					$skur1.=chr(9).$s1;
					$skur2.=chr(9).$s2;
					list($k1,$km_sats,$km_fra)=explode("|",$r['korsel']);
					$km.=chr(9).$k1;
				} else {
					$ansatte=$r['ansatte'];
					$fordeling=$r['fordeling'];
					$loen=$r['loen'];
					$timer=$r['timer'];
					$t50pct=$r['t50pct'];
					$t100pct=$r['t100pct'];
					list($s1,$s2)=explode("|",$r['skur']);
					$skur1=$s1;
					$skur2=$s2;
					list($k1,$km_sats,$km_fra)=explode("|",$r['korsel']);
					$km=$k1;
				}
				for($x=0;$x<=substr_count($r['ansatte'],chr(9));$x++) ($ldate)?$ldate.=chr(9).$r['loendate']:$ldate=$r['loendate'];
				$tmp=array(); #20131003 + næste 4 linjer
				$tmp=explode(chr(9),$r['ansatte']);
				for($x=0;$x<count($tmp);$x++) { 
					($akk_nr)?$akk_nr.=chr(9).$r['nummer']:$akk_nr=$r['nummer'];
				}

			}
			#			$tmp=	
		}
		if ($ansatte) {
			$akkord_nr=explode(chr(9),$akk_nr); #20131003
			$ansat_id=explode(chr(9),$ansatte);
			$loen_fordeling=explode(chr(9),$fordeling);
			$loen_loen=explode(chr(9),$loen);
			$loen_timer=explode(chr(9),$timer);
			$loen_50pct=explode(chr(9),$t50pct);
			$loen_100pct=explode(chr(9),$t100pct);
			$loen_date=explode(chr(9),$ldate);
			$loen_skur1=explode(chr(9),$skur1);
			$loen_skur2=explode(chr(9),$skur2);
			$loen_km=explode(chr(9),$km);
		}
	}
	$x=0;
	$a_id=array();$a_vare_id=array();$a_stk=array();$a_txt=array();$a_pris=array();$a_pct=array();
	$q = db_select("SELECT * FROM loen_enheder WHERE loen_id = '$id' and vare_id = '0'",__FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		$a_id[$x]=$r['id'];
		$a_vare_id[$x]=$r['vare_id'];
		$a_stk[$x]=$r['op']*1;
		$a_txt[$x]=$r['tekst'];
		$a_pris[$x]=$r['pris_op']*1;
		$a_pct[$x]=$r['procent']*1;
		$x++;
	}
	if ($sag_id) {
		$x=0;
		$q = db_select("SELECT * FROM opgaver WHERE status != 'Ordrebekræftelse' AND status != 'Tilbud' AND status != 'Afsluttet' AND assign_to = 'sager' AND assign_id = '$sag_id' ORDER BY nr",__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$opgave_id[$x]=$r['id'];
			$opgave_nr[$x]=$r['nr'];
			$opgave_beskrivelse[$x]=$r['beskrivelse'];
			$x++;
		}
	}
	$aa_sum=0;
	$aa_v_id=array();
	$x=0;
	if ($loen_art=='akk_afr' || $loen_art=='akkord') {
		$q=db_select("SELECT * FROM loen_enheder WHERE loen_id = '$id'",__FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if (!in_array($r['vare_id'],$aa_v_id) || $r['vare_id']<0) { #20130607 
				if ($r['vare_id']) $aa_v_id[$x]=$r['vare_id'];
				$aa_sum+=($r['op']*$r['pris_op']);
				$aa_sum+=($r['op_25']*$r['pris_op']*0.25);
				$aa_sum+=($r['op_40']*$r['pris_op']*0.4);
				$aa_sum+=($r['op_60']*$r['pris_op']*0.6);
				$aa_sum+=($r['op_30m']*$r['op_30m']*0.1);
				$aa_sum+=($r['ned']*$r['pris_ned']);
				$aa_sum+=($r['ned_25']*$r['pris_ned']*0.25);
				$aa_sum+=($r['ned_40']*$r['pris_ned']*0.4);
				$aa_sum+=($r['ned_60']*$r['pris_ned']*0.6);
				$aa_sum+=($r['ned_30m']*$r['pris_ned']*0.1);
				$x++;
			} else db_modify("delete from loen_enheder WHERE id = '$r[id]'",__FILE__ . " linje " . __LINE__);
			
		}
	}
	$aa_sum80=$aa_sum*0.8;
	$aa_sum20=$aa_sum*0.2;
	$r=db_fetch_array(db_select("select sagsnr,udf_addr1 from sager where id = '$sag_id'",__FILE__ . " linje " . __LINE__));
	$sag_nr=$r['sagsnr'];
	$sag_addr=$r['udf_addr1'];

	for ($x=0;$x<count($ansat_id);$x++) {
		$ansat_id[$x]*=1;
		$r=db_fetch_array(db_select("select * from ansatte where id = '$ansat_id[$x]'",__FILE__ . " linje " . __LINE__));
		$medarb_nr[$x]=$r['nummer'];
		$medarb_navn[$x]=$r['navn'];
		$medarb_trainee[$x]=$r['trainee'];
		$medarb_startdate[$x]=$r['startdate'];
		$medarb_loen[$x]=str_replace(",",".",$r['loen'])*1;
		$medarb_extraloen[$x]=str_replace(",",".",$r['extraloen'])*1;
	}
		
	($afsluttet || $godkendt)?$readonly="readonly=\"readonly\"":$readonly=NULL;
	($afsluttet)?$status=findtekst('3026|Afventer godk.', $sprog_id):$status=findtekst('3027|Under indtast.', $sprog_id);
	if($godkendt)$status=findtekst('2937|Godkendt', $sprog_id);
	if($afvist)$status=findtekst('3011|Afvist', $sprog_id);
	
	$y=0;
#	$q=db_select("select id,kodenr,art,box1 from grupper where art ='V_CAT' order by box1",__FILE__ . " linje " . __LINE__);
#	while ($r=db_fetch_array($q)) {
#		$y++;
#		$cat_id[$y]=$r['kodenr'];
#		$cat_navn[$y]=$r['box1'];
#	}
	$q=db_select("select id,kodenr,beskrivelse from grupper where art ='VG' and box10='on' order by beskrivelse",__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		$cat_id[$y]=$r['kodenr'];
		$cat_navn[$y]=$r['beskrivelse'];
		$y++;
	}

	$antal_cat=$y;
	if($loendate=='1970-01-01') { 
		$loendate='';
		$loendato='';
		$datotext_errortxt="<span style=\"color: red;\">".findtekst('3019|Dato ikke udfyldt', $sprog_id)."</span>";
		$datotext_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else { 
		$loendato=dkdato($loendate); 
		setlocale(LC_TIME, "danish"); 
		if ($loendate==NULL) {
			$loen_datotext=NULL;
		} else {
			$loen_datotext = strftime('%A den %d. %B %Y',strtotime($loendate));
			if ($db_encode=='UTF8') $loen_datotext=mb_convert_encoding($loen_datotext, 'UTF-8', 'ISO-8859-1'); 
			$dato = date('d-m-y');
			$tid = date('H:i');
		}
	}
	/* Validering når lønseddel indlæses */ #20150623-1
	if (strstr($loen_art,'akk') && !$sag_nr) { 
		$sagsnr_errortxt="<span style=\"color: red;\">".findtekst('3020|Sagsnr. ikke valgt', $sprog_id)."</span>";
		$sagsnr_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
		$sagsnr_errortxt=NULL;
		$sagsnr_error=NULL;
	}
	if ((strstr($loen_art,'akk') || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='timer') && !$opg_id) {
		$opgnr_errortxt="<span style=\"color: red;\">".findtekst('3021|Opgave ikke valgt', $sprog_id)."</span>";
		$opgnr_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
		$opgnr_errortxt=NULL;
		$opgnr_error=NULL;
	}
	if (!$feriefra && $ferietil) {
		$feriefratil_errortxt="<span style=\"color: red;\">".findtekst('3022|Ferie Fra er ikke valgt', $sprog_id)."</span>";
		$feriefra_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} elseif ($feriefra && !$ferietil) {
		$feriefratil_errortxt="<span style=\"color: red;\">".findtekst('3023|Ferie Til er ikke valgt', $sprog_id)."</span>";
		$ferietil_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} elseif (!$feriefra && !$ferietil) {
		$feriefratil_errortxt="<span style=\"color: red;\">".findtekst('3024|Ferie Fra og Til er ikke valgt', $sprog_id)."</span>";
		$feriefra_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
		$ferietil_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;\"";
	} else {
		$feriefratil_errortxt=NULL;
		$feriefra_error=NULL;
		$ferietil_error=NULL;
	}
	if(!$loen_tekst && ((strstr($loen_art,'akk')) || $loen_art=='aconto' || $loen_art=='regulering' || $loen_art=='timer')) {
		$loentext_errortxt="<span style=\"color: red;\">".findtekst('3025|Udført er ikke udfyldt', $sprog_id)."</span>";
		$loentext_error="style=\"border: 1px solid red;-webkit-padding-before: 1px;-webkit-padding-after: 1px;-webkit-padding-start: 1px;-webkit-padding-end: 1px;width: 560px;\"";
		//print "<BODY onLoad=\"javascript:alert('Udført er ikke udfyldt')\">"; // laves o til css-validering??
	} else {
		$loentext_errortxt=NULL;
		$loentext_error=NULL;
	}
	
#######################################
	print "<div id=\"printableArea\">\n";
	print "<form name=\"loen\" action=\"loen.php?id=$id&funktion=ret_loen\" method=\"post\">
		<input type=\"hidden\" name=\"id\" value=\"$id\">
		<input type=\"hidden\" name=\"sag_id\" value=\"$sag_id\">
		<input type=\"hidden\" name=\"opg_id\" value=\"$opg_id\">
		<input type=\"hidden\" name=\"gl_opg_id\" value=\"$opg_id\">
		<input type=\"hidden\" name=\"sag_nr\" value=\"$sag_nr\">
		<input type=\"hidden\" name=\"sag_ref\" value=\"$sag_ref\">
		<input type=\"hidden\" name=\"loen_nr\" value=\"$loen_nr\">
		<input type=\"hidden\" name=\"oprettet\" value=\"$oprettet\">
		<input type=\"hidden\" name=\"afsluttet\" value=\"$afsluttet\">
		<input type=\"hidden\" name=\"godkendt\" value=\"$godkendt\">
		<input type=\"hidden\" name=\"loen_tekst\" value=\"$loen_tekst\">"; #20150618
		if (!$afsluttet) {
			print "<input type=\"hidden\" name=\"skur_sats1\" value=\"$skur_sats1\">
			<input type=\"hidden\" name=\"skur_sats2\" value=\"$skur_sats2\">
			<input type=\"hidden\" name=\"km_sats\" value=\"$km_sats\">
			<input type=\"hidden\" name=\"km_fra\" value=\"$km_fra\">";
		}
		for($x=0;$x<count($a_id);$x++) print "<input type=\"hidden\" name=\"a_id[$x]\" value=\"$a_id[$x]\">";
		for ($x=0;$x<count($ansat_id);$x++) {
			print "<input type=\"hidden\" name=\"ansat_id[$x]\" value=\"$ansat_id[$x]\">"; 
			print "<input type=\"hidden\" name=\"loen_id[$x]\" value=\"$loen_id[$x]\">"; 
		}
		print "<div class=\"content\">
			<h3>".findtekst('2785|Lønindtastning', $sprog_id)."</h3>
				<div class=\"contentA\" style=\"#width: 758px;\">
					<div class=\"row\">
						<div class=\"leftSmall\">".findtekst('438|Dato', $sprog_id).": </div>
						<div class=\"rightSmall\"><input name=\"loendato\" id=\"datepicker\" type=\"text\" $readonly class=\"textMedium printBorderNone\" $datotext_error value=\"$loendato\"/></div><div class=\"rightNoWidth\"><p>$loen_datotext $datotext_errortxt</p></div> 
						<div class=\"clear\"></div>
					</div>
					<div class=\"row\">
						<div class=\"leftSmall\">".findtekst('2994|Løntype', $sprog_id).":</div>
						<div class=\"rightLarge\">
							<select name=\"loen_art\" $readonly class=\"loen_art printSelect2\" style=\"width:100%;\">";
								if ($loen_art=='aconto') print "<option value=\"aconto\">".findtekst('2998|Aconto', $sprog_id)."</option>";
								elseif ($loen_art=='akktimer') print "<option value=\"akktimer\">".findtekst('2809|Dyrtid', $sprog_id)."</option>";
								elseif ($loen_art=='akk_afr') print "<option value=\"akk_afr\">".findtekst('2810|Akkordafregning', $sprog_id)."</option>";
								elseif ($loen_art=='akkord') print "<option value=\"akkord\">".findtekst('2811|Akkord med dyrtid', $sprog_id)."</option>";
								elseif ($loen_art=='timer') print "<option value=\"timer\">".findtekst('2802|Timeløn', $sprog_id)."</option>";
								elseif ($loen_art=='plads') print "<option value=\"plads\">".findtekst('2804|Pladsarbejde', $sprog_id)."</option>";
								elseif ($loen_art=='skole') print "<option value=\"skole\">".findtekst('2805|Skoleophold', $sprog_id)."</option>";
								elseif ($loen_art=='sygdom') print "<option value=\"sygdom\">".findtekst('2806|Sygdom', $sprog_id)."</option>";
								elseif ($loen_art=='barn_syg') print "<option value=\"barn_syg\">".findtekst('2807|Barn syg', $sprog_id)."</option>";
								elseif ($loen_art=='ferie') print "<option value=\"ferie\">".findtekst('2808|Ferie', $sprog_id)."</option>"; # 20140627
								elseif ($loen_art=='regulering') print "<option value=\"regulering\">".findtekst('3000|Regulering', $sprog_id)."</option>";
								else print "<option value=\"0\"></option>";
								if ($loen_art!='aconto' && substr($sag_rettigheder,6,1)) print "<option value=\"aconto\">".findtekst('2998|Aconto', $sprog_id)."</option>";
								if ($loen_art!='akktimer') print "<option value=\"akktimer\">".findtekst('2809|Dyrtid', $sprog_id)."</option>";
								if ($loen_art!='akk_afr') print "<option value=\"akk_afr\">".findtekst('2810|Akkordafregning', $sprog_id)."</option>";
								if ($loen_art!='akkord') print "<option value=\"akkord\">".findtekst('2811|Akkord med dyrtid', $sprog_id)."</option>";
								if ($loen_art!='timer') print "<option value=\"timer\">".findtekst('2802|Timeløn', $sprog_id)."</option>";
								if ($loen_art!='plads') print "<option value=\"plads\">".findtekst('2804|Pladsarbejde', $sprog_id)."</option>";
								if ($loen_art!='skole') print "<option value=\"skole\">".findtekst('2805|Skoleophold', $sprog_id)."</option>";
								if ($loen_art!='sygdom') print "<option value=\"sygdom\">".findtekst('2806|Sygdom', $sprog_id)."</option>";
								if ($loen_art!='barn_syg') print "<option value=\"barn_syg\">".findtekst('2807|Barn syg', $sprog_id)."</option>";
								if ($loen_art!='ferie') print "<option value=\"ferie\">".findtekst('2808|Ferie', $sprog_id)."</option>"; #20140627
								if ($loen_art!='regulering' && substr($sag_rettigheder,6,1)) print "<option value=\"regulering\">".findtekst('3000|Regulering', $sprog_id)."</option>";
							print "</select>
						</div>
						<div class=\"clear\"></div></div>";
						if ($loen_art=='akk_afr' || $loen_art=='akkord' || $loen_art=='akktimer') {
							print "<div class=\"row\"><div class=\"leftSmall\">".findtekst('2995|Type', $sprog_id).":</div>
							<div class=\"rightLarge\">
								<select name=\"nyt_listevalg\" $readonly class=\"akkordlistevalg printSelect2\" style=\"width: 100%;\">";
									if (!$listevalg) print "<option value=\"0\">".findtekst('586|Vælg', $sprog_id)." ".lcfirst(findtekst('2995|Type', $sprog_id))."</option>"; #Vælg type
									for ($y=0;$y<$antal_cat;$y++) {
										if ($cat_id[$y]==$listevalg) print "<option value=$cat_id[$y]>$cat_navn[$y]</option>";
									}						  
									if (!$readonly) {
										for ($y=0;$y<$antal_cat;$y++) {
											if ($cat_id[$y]!=$listevalg) print "<option value=$cat_id[$y]>$cat_navn[$y]</option>";
										}						  
									}
								print "</select><input type=\"hidden\" name=\"listevalg\" value=\"$listevalg\">
							</div>
							<div class=\"clear\"></div></div>";
						} else print "<input type=\"hidden\" name=\"listevalg\" value=\"$listevalg\">";
#					print "</div>";
					if ($loen_art!='sygdom' && $loen_art!='barn_syg' &&  $loen_art!='skole' &&  $loen_art!='plads' && $loen_art!='ferie') { #20140627 
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('2792|Sag', $sprog_id).":</div>
							<div class=\"rightSmall\"><input type=\"text\" $readonly placeholder=\"".findtekst('2819|Sagsnr.', $sprog_id)."\" class=\"textMedium sagsnr printBorderNone printBg\" $sagsnr_error name=\"sag_nr\" value=\"$sag_nr\"></div>
							<div class=\"rightXLarge\"><input type=\"text\" $readonly placeholder=\"".findtekst('3053|Sagsadresse', $sprog_id)."\" class=\"textXLong sagsaddr printBorderNone printBg\" $sagsnr_error name=\"sag_addr\" value=\"$sag_addr\"></div>
							<div class=\"rightNoWidth\"><p>$sagsnr_errortxt</p></div>
							<!--<div class=\"rightMedium\"><p id=\"message\">Ingen resultat fundet</p></div>-->
							<div class=\"clear\"></div>
						</div>";
						if ($sag_id && $opgave_id) {	
							print "<div class=\"row\">
								<div class=\"leftSmall\">".findtekst('2800|Opgave', $sprog_id).":</div>
								<div class=\"rightNoWidth\"><select $readonly $opgnr_error name=\"opg_id\" class=\"printSelect2\">";
								for ($x=0;$x<count($opgave_id);$x++) {
									if ($opg_id==$opgave_id[$x]) print "<option value=\"$opgave_id[$x]\">$opgave_nr[$x]: $opgave_beskrivelse[$x]</option>"; 
								}
								if (!$opg_id) print "<option value=\"0\">&nbsp;</option>";
								for ($x=0;$x<count($opgave_id);$x++) {
									if ($opg_id!=$opgave_id[$x]) print "<option value=\"$opgave_id[$x]\">$opgave_nr[$x]: $opgave_beskrivelse[$x]</option>"; 
								}
								if ($opg_id) print "<option opg_id=\"0\">&nbsp;</option>";
								print "</select></div>
								<div class=\"rightNoWidth\"><p>$opgnr_errortxt</p></div>
								<!--<div class=\"rightMedium\"><p id=\"message\">Ingen resultat fundet</p></div>-->
								<div class=\"clear\"></div>
							</div>";
						}
					}
					if ($loen_art=='ferie') { #20140627
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('3031|Fra/Til', $sprog_id).": </div>
							<div class=\"rightSmall\"><input name=\"feriefra\" id=\"feriefra\" type=\"text\" $readonly class=\"textMedium printBorderNone printBg\" $feriefra_error value=\"$feriefra\"/></div>
							<div class=\"rightSmall\"><input name=\"ferietil\" id=\"ferietil\" type=\"text\" $readonly class=\"textMedium printBorderNone printBg\" $ferietil_error value=\"$ferietil\"/></div>
							<div class=\"rightNoWidth\"><p>$feriefratil_errortxt</p></div>
							<div class=\"clear\"></div>
						</div>";
					}
					if ($afvis) {
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('3029|Årsag til afvisning', $sprog_id).":</div>";
							print "<div class=\"right\"><textarea class=\"printTextArea textAreaLoen autosize\" name=\"afvist_pga\" cols=\"78\" rows=\"3\">$afvist_pga</textarea></div>
							<div class=\"clear\"></div>
						</div>";
					} else { #20140627
						print "<div class=\"row\">";
							if ($loen_art=='sygdom' || $loen_art=='barn_syg' || $loen_art=='skole' || $loen_art=='plads' || $loen_art=='ferie') print "<div class=\"leftSmall\">".findtekst('391|Bemærkning', $sprog_id).":</div>";
							else print "<div class=\"leftSmall\">".findtekst('3028|Udført', $sprog_id).":</div>";
							print "<div class=\"rightXXLarge\"><textarea $readonly $loentext_error class=\"printTextArea textAreaLoen autosize\" name=\"loen_tekst\" style=\"width:560px;\" cols=\"78\" rows=\"3\">$loen_tekst</textarea></div>
							<div class=\"rightNoWidth\"><p>$loentext_errortxt</p></div>
							<div class=\"clear\"></div>
						</div>";
					}
					if ($afvist_pga) {
						print "<div class=\"row\">
							<div class=\"leftSmall\">".findtekst('3029|Årsag til afvisning', $sprog_id).":</div>";
							print "<div class=\"right\"><b style=\"color: #cd3300;padding-left: 4px;\">$afvist_pga</b></div>
							<div class=\"clear\"></div>
						</div>";
					}
					print "</div><!-- end of contentA -->";

				$visOprettet  = trim((string)$oprettet);
				$visAfsluttet = trim((string)$afsluttet);
				$visGodkendt  = trim((string)$godkendt);
				$visAfvist    = trim((string)$afvist);
				if ($visOprettet) {
						print "<table border=\"0\" cellspacing=\"0\" width=\"780\">
						<tr>
							<td><b>".findtekst('65|Oprettet', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".datotidTilDatoOgTid($visOprettet, findtekst('2883|kl.', $sprog_id))."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $oprettet_af</td>
							<td><b>".findtekst('1134|Løbenr.', $sprog_id).":&nbsp;</b>$loen_nr</td>
							<td><b>".findtekst('494|Status', $sprog_id).":&nbsp;</b>$status</td>
							
						</tr>";
					if ($visAfsluttet) {
						print "<tr><td><b>".findtekst('2790|Overført', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".datotidTilDatoOgTid($visAfsluttet, findtekst('2883|kl.', $sprog_id))."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $afsluttet_af</td></tr>";
					}
					if ($visGodkendt) {
						print "<tr><td><b>".findtekst('2937|Godkendt', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".datotidTilDatoOgTid($visGodkendt, findtekst('2883|kl.', $sprog_id))."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $godkendt_af</td>";
 							if ($master_nr) print"<td><b>".findtekst('3034|Afr. på', $sprog_id)."&nbsp; : </b>$master_nr</td>"; #20151215
							print "</tr>";
					}
					if ($visAfvist) {
						print "<tr><td><b>".findtekst('3011|Afvist', $sprog_id).":</b></td><td>".findtekst('2882|d.', $sprog_id)."".datotidTilDatoOgTid($visAfvist, findtekst('2883|kl.', $sprog_id))."</td>
							<td><b>".lcfirst(findtekst('8417|Af', $sprog_id)).":</b> $afvist_af</td></tr>";
					}
					print "</table>";
				}
			print "</div><!-- end of content -->
			<div class=\"content\">
				<table class=\"akkordTable ansatteTable\">
					<thead class=\"akkordTableBorderBottom\">
					<tr>";
						if ($loen_art=='akk_afr') print "<th class=\"alignLeft\">".findtekst('438|Dato', $sprog_id)."</th>";
						print "<th class=\"alignLeft\">".findtekst('2248|Nr.', $sprog_id)."</th>
						<th class=\"alignLeft\">".findtekst('138|Navn', $sprog_id)."</th>";
						if ($loen_art!='aconto' && $loen_art!='regulering' && $loen_art!='ferie') print "<th>".findtekst('2980|Timer', $sprog_id)."</th>";
						if ($loen_art=='akk_afr'||$loen_art=='akktimer'||$loen_art=='akkord'||$loen_art=='timer') {
							print "<th>50%</th>
							<th>100%</th>";
							print "<th width=\"36\" title=\"".findtekst('3047|Skur - lav sats', $sprog_id)." ($skur_sats1)\">S(L)</th>";
							print "<th width=\"36\" title=\"".findtekst('3048|Skur - høj sats', $sprog_id)." ($skur_sats2)\">S(H)</th>";
							print "<th>".findtekst('2996|Km', $sprog_id)."</th>";
							print "<th>".findtekst('2795|Sum', $sprog_id)."</th>";
							if ($loen_art=='timer') print "<th>".findtekst('2997|Timetillæg', $sprog_id)."</th>";
							else print "<th>".findtekst('2988|Akkord', $sprog_id)."</th>";
						}
						if ($loen_art=='aconto') print "<th>".findtekst('3035|Aconto beløb', $sprog_id)."</th>";
						elseif ($loen_art=='regulering') print "<th>".findtekst('934|Beløb', $sprog_id)."</th>";
						elseif ($loen_art!='ferie') print "<th>".findtekst('2373|I alt', $sprog_id)."</th>";
						//else print "<th>I Alt</th>";
						print "<!--<th width=\"20\"></th>-->
					</tr>
					</thead>
				<tbody class=\"akkordTableBody akkordTableBorderAll\">\n";
				
				$l_timer=0;
				for($x=0;$x<=count($ansat_id);$x++) {
				if (isset($loen_timer[$x])) {
				if ($loen_fordeling[$x]) $fordel_timer[$x]=$loen_timer[$x]*$loen_fordeling[$x]/100;
					else $fordel_timer[$x]=$loen_timer[$x];
					$l_timer+=$fordel_timer[$x];
					}
				}
				$f_sum=0;
				$t_sum=0;
				if ($loen_art!='aconto' && $loen_art!='regulering') $sum=0;
				$aa=count($ansat_id);
				if ($aa<1) $aa++;
				if ($loen_art=='akk_afr' || $readonly) {
					$beskyttet="readonly=\"readonly\"";
					$aa--;
				} elseif ($loen_art=='aconto' || $loen_art=='regulering') $aa=0;
				for($x=0;$x<=$aa;$x++) {
					$aa_belob[$x]=0;
#					$loen_sum[$x]=0;
					if ($loen_art!='akk_afr') $loen_date[$x]=$loendate;
					if (!isset($ansat_id[$x])) $ansat_id[$x]=NULL;
					if (!isset($medarb_nr[$x])) $medarb_nr[$x]=NULL;
					if (!isset($medarb_navn[$x])) $medarb_navn[$x]=NULL;
					if (!isset($loen_fordeling[$x])) $loen_fordeling[$x]=NULL;
					if (!isset($loen_loen[$x])) $loen_loen[$x]=0;
					if (!isset($loen_timer[$x])) $loen_timer[$x]=0;
					if (!isset($loen_50pct[$x])) $loen_50pct[$x]=0;
					if (!isset($loen_100pct[$x])) $loen_100pct[$x]=0;
					if (!isset($loen_date[$x])) $loen_date[$x]=NULL;
					if (!isset($loen_skur1[$x])) $loen_skur1[$x]=0;
					elseif ($loen_skur1[$x]>0) $l_skur1[$x]="checked=\"checked\"";
					else $l_skur1[$x]=NULL;
					if (!isset($loen_skur2[$x])) $loen_skur2[$x]=0;
					elseif ($loen_skur2[$x]>0) $l_skur2[$x]="checked=\"checked\""; 
					else $l_skur2[$x]=NULL;
					if (!isset($loen_km[$x])) $loen_km[$x]=0;
					if (!$afsluttet && $ansat_id[$x]) {
						if ($loen_art=='sygdom') $loen_loen[$x]=$sygdom_sats;
						elseif ($loen_art=='barn_syg') $loen_loen[$x]=$sygdom_sats;	
						elseif ($loen_art=='skole') $loen_loen[$x]=$skole_sats;
						elseif ($loen_art=='plads') $loen_loen[$x]=$plads_sats;
						elseif ($loen_art=='timer') $loen_loen[$x]=$medarb_loen[$x];#+$medarb_extraloen[$x];
						else $loen_loen[$x]=$medarb_extraloen[$x];
					} 
#					$t_belob[$x]=$loen_loen[$x]*$loen_timer[$x]+$loen_loen[$x]*$loen_50pct[$x]/2+$loen_loen[$x]*$loen_100pct[$x];
					$t_belob[$x]=$loen_loen[$x]*$loen_timer[$x]+$overtid_50pct*$loen_50pct[$x]+$overtid_100pct*$loen_100pct[$x];
					if ($loen_timer[$x] && $l_timer) $aa_belob[$x]=$aa_sum/$l_timer*$fordel_timer[$x];
					$loen_sum[$x]=$t_belob[$x]+$aa_belob[$x]+$loen_skur1[$x]+$loen_skur2[$x];
					if ($loen_km[$x] || $skur1[$x] || $skur2[$x]){ #&& $loen_art!='akk_afr') {
						$t_km=0;
						$tjek=0;
						
						$qtxt="select * from loen where (art='akktimer' or art='akkord' or art='timer') and loendate='$loen_date[$x]' and id < '$id' and afvist = '' order by id";
						$q=db_select($qtxt,__FILE__ . " linje " . __LINE__); # finder hvormeget kørsel personen har haft samme dag. (incl aktuelle seddel). 
						while ($r=db_fetch_array($q)) {
							$a=explode(chr(9),$r['ansatte']);
							if (in_array($ansat_id[$x],$a)) {
								$k=explode("|",$r['korsel']);
								for ($i=0;$i<count($a);$i++) { #20150623
									if ($a[$i]==$ansat_id[$x]) {
										$t_km+=$k[0];    
									}
								}
							}
							$tjek=1;
						} # 20150617 Flytte fra over '$fratræk' længere nede da km blev forkert
						if ($t_km==$loen_km[$x]) {
							if ($km_fra<=$loen_km[$x]) {
								$fratraek[$x]=$km_fra;
							}	else $fratraek[$x]=$loen_km[$x];
						} elseif ($t_km-$loen_km[$x]<$km_fra) $fratraek[$x]=$km_fra-$t_km; # 20150928 
					}
					if ($loen_km[$x] >= $fratraek[$x]) $loen_sum[$x]+=($loen_km[$x]-$fratraek[$x])*$km_sats; 
					else $fratraek[$x]=$loen_km[$x]; # 20151009
					if ($x<=count($ansat_id)) $sum+=$loen_sum[$x];
					$t_sum+=$fordel_timer[$x];
					if (!$loen_loen[$x]) $loen_loen[$x]=NULL;
					if (!$loen_timer[$x]) $loen_timer[$x]=NULL;
					if (!$loen_50pct[$x]) $loen_50pct[$x]=NULL;
					if (!$loen_100pct[$x]) $loen_100pct[$x]=NULL;
					if (!$loen_km[$x]) $loen_km[$x]=NULL;
					if (!$loen_sum[$x]) $loen_sum[$x]=NULL;
					if ($loen_fordeling[$x] && $loen_fordeling[$x]<100) $medarb_navn[$x].=" (".findtekst('3033|Under oplæring', $sprog_id).")";
					
					print "<tr>\n";
						if ($loen_art=='akk_afr') print "<td title=\"".findtekst('3050|Akkordseddel nr.', $sprog_id).": $akkord_nr[$x]\"><input type=\"text\" $beskyttet placeholder=\"".findtekst('438|Dato', $sprog_id)."\" name=\"loen_date[$x]\" class=\"medarbejdernr printBorderNone\" value=\"".dkdato($loen_date[$x])."\" style=\"width:66px;\"></td>\n";
						print "<td><input type=\"text\" $beskyttet placeholder=\"".findtekst('3054|Med. nr.', $sprog_id)."\" name=\"medarb_nr[$x]\" class=\"medarbejdernr printBorderNone\" value=\"$medarb_nr[$x]\" style=\"width:56px;\"></td>
						<td><input type=\"text\" $beskyttet placeholder=\"".findtekst('3055|Medarbejdernavn', $sprog_id)."\" name=\"medarb_navn[$x]\" class=\"medarbejdernavn printBorderNone\" value=\"$medarb_navn[$x]\" style=\"width:260px\">\n";
						if ($loen_art!='ferie') print "</td>\n";
						if ($loen_art!='aconto' && $loen_art!='regulering' && $loen_art!='ferie') print "<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_timer[$x]\" class=\"zeroValue alignRight printBorderNone\" value=\"".str_replace(".",",",$loen_timer[$x])."\" style=\"width:33px;\"></td>\n";
						if ($loen_art=='akk_afr'||$loen_art=='akktimer'||$loen_art=='akkord'||$loen_art=='timer') {
							print "<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_50pct[$x]\" class=\"alignRight printBorderNone\" value=\"".str_replace(".",",",$loen_50pct[$x])."\" style=\"width:33px;\"></td>
							<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_100pct[$x]\" class=\"alignRight printBorderNone\" value=\"".str_replace(".",",",$loen_100pct[$x])."\" style=\"width:33px;\"></td>\n";
							if ($beskyttet || $retskur[$x]) {
								print "<td class=\"alignCenter\"><input name=\"skur1[$x]\" disabled=\"disabled\" type=\"checkbox\" $l_skur1[$x]></td><td class=\"alignCenter\"><input name=\"skur2[$x]\" disabled=\"disabled\" type=\"checkbox\" $l_skur2[$x]></td>\n";
							} else print "<td class=\"alignCenter\"><input name=\"skur1[$x]\" type=\"checkbox\" $l_skur1[$x]></td><td class=\"alignCenter\"><input name=\"skur2[$x]\" type=\"checkbox\" $l_skur2[$x]></td>\n";
							print "<td title=\"".findtekst('3051|Fratrukket', $sprog_id)." $fratraek[$x] ".lcfirst(findtekst('3052|Kilometer', $sprog_id))."\"><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"loen_km[$x]\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($loen_km[$x])."\" style=\"width:33px;\"></td>
							<td><input type=\"text\" readonly=\"readonly\" placeholder=\"0,00\" name=\"t_belob[$x]\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($t_belob[$x])."\" style=\"width:50px;\"></td>
							<td><input type=\"text\" readonly=\"readonly\" placeholder=\"0,00\" name=\"aa_belob[$x]\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($aa_belob[$x])."\" style=\"width:50px;\"></td>\n";
						}
//						<!--						<td><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"fordel_belob[$x]\" class=\"alignRight\" value=\"".dkdecimal($fordel_belob[$x])."\" style=\"width:60px;\"></td>-->
						if ($loen_art=='aconto' || $loen_art=='regulering') print "<td class=\"alignRight\" ><input type=\"text\" $beskyttet placeholder=\"0,00\" name=\"dksum\" class=\"alignRight printBorderNone\" value=\"".dkdecimal($sum)."\" style=\"width:70px;\">\n";
						elseif ($loen_art!='ferie') print "<td class=\"alignRight\" ><input type=\"text\" readonly=\"readonly\" placeholder=\"0,00\" name=\"loen_sum[$x]\" class=\"alignRight placeholderLoen printBorderNone\" value=\"".dkdecimal($loen_sum[$x])."\" style=\"width:50px;\">\n";
						print "<input type=\"hidden\" name=\"loen_loen[$x]\" value=\"$loen_loen[$x]\">\n";
						if ($beskyttet || $retskur[$x]) {
								print "<input name=\"skur1[$x]\" type=\"hidden\" value=\"$l_skur1[$x]\"><input name=\"skur2[$x]\" type=\"hidden\" value=\"$l_skur2[$x]\">\n";
						}
#						<!--<td><button class=\"xmark delRow \"></button></td>-->
					print "</td></tr>\n";
					
				}
				print "</tbody>\n";
				if ($loen_art!='ferie') { # 20140627
					print "<tbody class=\"akkordTableBody akkordTableBorderBottom\">";
					if ($loen_art=='timer' || $loen_art=='akktimer' || $loen_art=='akkord')$colspan=9;
					elseif ($loen_art=='akk_afr')$colspan=10;
					else $colspan=3;
					print "<tr><td colspan=\"2\"><b>".findtekst('2795|Sum', $sprog_id)."</b></td><td class=\"alignRight\" colspan=\"$colspan\"><b>".dkdecimal($sum)."</b><input type=\"hidden\" name=\"sum\" value=\"$sum\"></td>";
					print "</tbody>";
					//print "<input type=\"hidden\" name=\"sum\" value=\"$sum\">";
				}
				if (!$afsluttet || $afslut) db_modify("update loen set sum='$sum' where id='$id'",__FILE__ . " linje " . __LINE__); #20130604

#				print "<tbody class=\"akkordTableBody\">
#					<tr>
#						<td colspan=\"8\"class=\"alignRight\">Tilføj ny række&nbsp;</td>
#						<td><button class=\"cross addRow\" ></button></td>
#					</tr>
#				</tbody> -->
		print "</table>  
		</div><!-- end of content -->";
		print "<div class=\"content link\">
		 
			<!--<h3><a id=\"aTag\" href=\"javascript:toggleAndChangeText();\">Vis akkordliste &#9658;</a></h3>-->";
			if (count($ansat_id) && $listevalg && ($loen_art=='akk_afr' || $loen_art=='akkord')) {
				print "<hr><h3><a id=\"aTag\" style=\"cursor:pointer;\">".findtekst('3032|Vis akkordliste', $sprog_id)." &#9658;</a></h3>
				<table class=\"akkordTableListe #akkordTableListeBody akkordlisteSort loenindtastning\"  border=\"0\" style=\"#cellspacing:0px;\" id=\"toggle\">
					<thead style=\"border-bottom: 1px solid #d3d3d3;\">
						<tr>
							<th rowspan=\"2\" width=\"30\">".findtekst('2508|Op', $sprog_id)."</th>
							<th rowspan=\"2\" width=\"30\">".findtekst('2509|Ned', $sprog_id)."</th>
							<th rowspan=\"2\">".findtekst('3001|Betegnelse', $sprog_id)."</th>
							<th rowspan=\"2\" class=\"alignRight\">".findtekst('3002|Pris op', $sprog_id)."</th>
							<th rowspan=\"2\" class=\"alignRight\">".findtekst('3003|Pris ned', $sprog_id)."</th>
							<th rowspan=\"2\" class=\"alignRight\" width=\"50px\">".findtekst('2795|Sum', $sprog_id)."</th>
							<th colspan=\"2\" width=\"25px\">25%</th>
							<th colspan=\"2\" width=\"25px\">40%</th>
							<th colspan=\"2\" width=\"25px\">60%</th>
							<th colspan=\"2\" width=\"25px\">+30m</th>
							<th rowspan=\"2\" class=\"alignRight\">".findtekst('934|Beløb', $sprog_id)."</th>
						</tr>
						<tr class=\"akkordListeHead2\">
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							<th>".findtekst('2508|Op', $sprog_id)."</th>
							<th>".findtekst('2509|Ned', $sprog_id)."</th>
							</tr>
					</thead>";
					
				print "<tbody>";
				$sum=vis_liste($id,$listevalg,$afsluttet,$godkendt);
				print "<tr>
					<td colspan=\"13\" class=\"tableSagerBorder\"><b>".findtekst('3006|Lønlinjer ialt', $sprog_id).":</b></td>
					<td colspan=\"2\" align=\"right\" class=\"tableSagerBorder\" style=\"padding-right: 1px;\"><b>".dkdecimal($sum)."</b></td>
				</tr>
			</tbody>
			</table>"; 
			}
			print "</div><!-- end of content -->";

				if ($loen_art=='akk_afr' || $loen_art=='akkord') {
					print "<div class=\"content\">
						<hr>
						<h3>".findtekst('630|Andet', $sprog_id)."</h3>
						<table class=\"akkordTable andetTable\">
								<thead>
									<tr>
										<th width=\"40\">".findtekst('3004|Stk.', $sprog_id)."</th>
										<th width=\"600\">".findtekst('1163|Tekst', $sprog_id)."</th>
										<th width=\"1\">".findtekst('3005|Stykpris', $sprog_id)."</th>
										<!--<th width=\"80\">Procentsats</th>-->
										<th class=\"alignRight\">".findtekst('934|Beløb', $sprog_id)."</th>
										<!--<th width=\"20\"></th>-->
									</tr>
								</thead>
								<tbody class=\"akkordTableBody akkordTableBorderAll\">";
								$a_sum=0;	
								for($x=0;$x<=count($a_id);$x++) {
									if (!isset($a_stk[$x])) $a_stk[$x]=NULL;
									if (!isset($a_pris[$x])) $a_pris[$x]=NULL;
									if (!isset($a_txt[$x])) $a_txt[$x]=NULL;
#									if (!isset($a_pct[$x])) $a_pct[$x]=NULL;
									$a_linjesum[$x]=$a_stk[$x]*$a_pris[$x];
									$a_sum+=$a_linjesum[$x];
									print "<tr>
										<td><input type=\"text\" $readonly style=\"width:36px; text-align: right;\" class=\"printBorderNone\" name=\"a_stk[$x]\" value=\"".str_replace(".",",",$a_stk[$x])."\"></td>
										<td><input type=\"text\" $readonly style=\"width:596px; text-align: left;\" class=\"printBorderNone\" name=\"a_txt[$x]\" value=\"$a_txt[$x]\"></td>
										<td><input type=\"text\" $readonly style=\"width:76px; text-align: right;\" class=\"printBorderNone\" placeholder=\"0,00\" name=\"a_pris[$x]\" value=\"".dkdecimal($a_pris[$x])."\"></td>
										<!--<td><input type=\"text\" $readonly style=\"width:76px; text-align: right;\" placeholder=\"100%\" name=\"a_pct[$x]\" value=\"".str_replace(".",",",$a_pct[$x])."\"></td>-->
										<td class=\"alignRight\">".dkdecimal($a_linjesum[$x])."<input type=\"hidden\" name=\"a_id[$x]\" value=\"$a_id[$x]\"></td>
										<!--<td><button class=\"xmark delRow2\"></button></td>-->
									</tr>";
								}
								print "</tbody>
								<tbody class=\"akkordTableBody2 akkordTableBorderBottomAll\">

									<tr>
										<td colspan=\"3\"><b>".findtekst('3007|Andet ialt', $sprog_id).":</b></td>
										<td colspan=\"1\" class=\"alignRight\"><b>".dkdecimal($a_sum)."
										<input type=\"hidden\" name=\"a_sum\" value=\"$a_sum\"></b></td>

									</tr>
									<tr>
										<td colspan=\"3\"><b>".findtekst('3008|Akkord ialt', $sprog_id).":</b></td>
										<td colspan=\"1\" class=\"alignRight\"><b>".dkdecimal($sum)."
										<input type=\"hidden\" name=\"sum\" value=\"$sum\"></b></td>
									</tr>
									<tr>
										<td colspan=\"3\"><b>".findtekst('3009|Til fordeling', $sprog_id).":</b></td>
										<td colspan=\"1\" class=\"alignRight\" style=\"#border-bottom: 3px double #444;\">
										<b>".dkdecimal($a_sum+$sum)."</b></td> 
								</tr>
								</tbody>
						</table>
					</div><!-- end of content -->";
					}
					print "<div class=\"content printDisplayNone\">
						<hr>";
					print "<div class=\"contentA\">";
						if (!$afsluttet) { # 20140627
							print "<input name=\"gem\" type=\"submit\" class=\"button gray medium\" value=\"".findtekst('3|Gem', $sprog_id)."\" >";
							if (!$sum && !$a_sum && $id) print "<input name=\"slet\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1099|Slet', $sprog_id)."\" onclick=\"return confirm('".findtekst('3036|Bekræft sletning', $sprog_id)."')\">"; // Indsat $id, så slet først kommer frem efter der er trykket gem
							print "<input name=\"luk\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('2172|Luk', $sprog_id)."\">";
							//if ((($loen_art && $loen_art!='akktimer') || $opg_id) && $sum) print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							if (($loen_art=='akktimer' || $loen_art=='akk_afr' || $loen_art=='akkord') && $sum && $loendato && $loen_tekst && ($opg_nr || ($sag_id && !$opgave_id)) && (!empty($medarb_nr[0]))) print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							if (($loen_art=='timer' || $loen_art=='aconto' || $loen_art=='regulering') && $sum && $loendato && $loen_tekst && (!$sag_id || $opg_nr || ($sag_id && !$opgave_id)) && (!empty($medarb_nr[0]))) print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							if (($loen_art=='plads' || $loen_art=='sygdom' || $loen_art=='barn_syg' || $loen_art=='skole') && $sum && $loendato && (!empty($medarb_nr[0]))) print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
							if ($loen_art=='ferie' && $feriefra && $ferietil && $loendato && (!empty($medarb_nr[0]))) print "<input name=\"afslut\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('1228|Overfør', $sprog_id)."\" onclick=\"return confirm('".findtekst('3012|Bekræft overførsel', $sprog_id)."')\">";
						}
						if (substr($sag_rettigheder,6,1) && $afsluttet && !$godkendt && !$afvist) {
							print "<input name=\"godkend\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('555|Godkend', $sprog_id)."\" onclick=\"return confirm('".findtekst('3013|Bekræft godkendelse', $sprog_id)."')\">";
							print "<input name=\"afvis\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('3010|Afvis', $sprog_id)."\" onclick=\"return confirm('".findtekst('3014|Bekræft afvisning', $sprog_id)."')\">";
						}
						if (substr($sag_rettigheder,6,1) && $godkendt && !$afregnet) {
							print "<input name=\"afvis\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"".findtekst('3010|Afvis', $sprog_id)."\" onclick=\"return confirm('".findtekst('3015|Vil du afvise denne godkendte seddel?', $sprog_id)."')\">";
#							print "<input name=\"tilbagefoer\" type=\"submit\" class=\"button gray medium textSpaceLarge\" value=\"Tilbagef&oslash;r\" onclick=\"return confirm('Vil du tilbageføre denne seddel?')\">";						
						}
						print "</div></div>
					</form>";	
				if ($afvis && !$afvist_pga) {
					$txt=findtekst('3018|Skriv årsag til afvisning og klik afvis igen', $sprog_id)."!";
					print "<BODY onLoad=\"javascript:alert('$txt')\">";
				}	
	print "</div><!-- end of printableArea -->";
}

?>
