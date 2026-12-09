<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/pos_ordre_includes/boxCountMethods/findBoxSale.php --- ver 5.1.1 --- 2026.12.09 ---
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
//
// 20260605 CL/PHR findBoxSale: inkluder kasse_nr=0 transaktioner for ordrer tilhørende denne kasse i kasseopgørelsen
//
// PHR Changed DKK to $baseCurrency
// 20260523 CL/PHR Fixed typo: status = ' 3' (space before 3) corrected to status = '3' in else-branch
// 20260523 CL/PHR Changed INNER JOIN with pos_betalinger to LEFT JOIN with COALESCE fallback to ordrer.felt_1/valuta,
//                 so orders without pos_betalinger rows (art='DO') are included in cash balance calculation
// 20260523 CL/PHR Fixed negative tilgang: skip retur calculation when pos_betalinger has no rows (NULL amount)
// 20260907 CDX/PHR Expose included orders for cash report assignment.
// 20260908 CDX/LH Limit immediate-posting report assignments to counted accounts; keep calculation read-only.
// 20261019 CL/LH MB-70: Count only POS orders (and debtor orders when sets are enabled), as posbogfor() posts them.
//                Ordinary invoices with a transaction on the register no longer inflate the turnover.
//                A sale without payment type is logged and shown as "Ukendt betalingstype" instead of a nameless bucket.
//                A missing (NULL) payment type no longer reaches substr()/strtolower().
// 20261009 SS The till account per currency comes from settings VK/till_account_<currency> per till (decision 22); box4 list only as fallback.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261117 CL/ASR POS-F2: Cash taken in a foreign currency on a POS order (the order is in the base currency) is counted as that currency's takings.
//                 It is no longer a card named 'Kontant' in the base-currency count when the count assistant counts that currency.
//                 With immediate posting it is taken out of the base-currency takings until the count has moved it to its own till account.
//                 With immediate posting, today's postings of earlier counts on the currency's till account are its float, so a later count does not move them again.
// 20261117 CL/ASR An unposted (status 3) sale dated before the active fiscal year is counted, as the day close now posts it.
//                 With POS box9 (posted at the sale) the status 3 sales of account customers are counted too, as the day close posts them.
// 20261118 CL/ASR A status 3 sale counts only when posSaleFiscalYear() gives it a fiscal year, the rule posbogfor() posts by: a sale dated in a deleted fiscal year or in none is not counted.
//                 With box9, cash taken in a foreign currency on a status 3 sale is counted with that currency and not as a card named 'Kontant', as without box9.
// 20261209 CL/MMR SST-1116: Only sales from the active fiscal year are counted again, in both branches, as before 20261117.
//                  An unposted sale from an earlier year made the per-rate turnover lines wrong, and the close posted it into that year and rewrote the opening balances of every following year.
//                  The till number is cast to an integer on entry, as the count page passes it from the request.
function findBoxSale ($kasse,$optalt,$valuta,&$reportOrderIds = null) {
	$kasse = (int)$kasse; # SST-1116: the count page passes the till number from the request
	include_once(__DIR__ . '/posSaleFiscalYear.php');
	$reportOrderIds = array();
	$saleYear = array(); # posSaleFiscalYear() per sale date: a status 3 sale without a fiscal year is not posted by posbogfor(), so it is not counted
	echo "<!-- function findBoxSale begin -->"; 
  	global $baseCurrency,$db,$regnaar;
	global $sprog_id,$straksbogfor;
	global $vis_saet;
	$retur=0;
	$kontosum = $accountPayment = 0;
	$vatRates = $vatAmounts = '';
	$dd=date("Y-m-d");
	$r=db_fetch_array(db_select("select * from grupper where art = 'RA' and kodenr = '$regnaar'",__FILE__ . " linje " . __LINE__));
	$startmd=$r['box1'];
	$startaar=$r['box2'];
	$slutmd=$r['box1'];
	$slutaar=$r['box2'];

	($startaar && $startmd)?$regnstart=$startaar.'-'.$startmd.'-01':$regnstart='2000-01-01';
	($slutaar && $slutmd)?$regnslut=$slutaar.'-'.$slutmd.'-31':$regnslut=date('Y').'-12-31';
#	if (($regnstart > $dd || $regnslut < $dd) && substr($dd,4) !='-01-01') {
#		print tekstboks("Du er ikke i aktivt regnskabsår, morgenbeholdning kan være misvisende");
#	}
	$alert1 = findtekst(1872, $sprog_id);
	if ($regnstart=='2000-01-01') alert($alert1);
	$qtxt = "select * from grupper where art = 'POS' and kodenr = '1' and fiscal_year = '$regnaar'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$kassekonti=explode(chr(9),$r['box2']);
	$kortantal=(int)$r['box4'];
	$kortnavne=$r['box5'];
	$kortnavn   = explode(chr(9),$kortnavne);
	$l_cardName = explode(chr(9),strtolower($kortnavne));
	$kortkonti=$r['box6'];
	$kortkonto=explode(chr(9),$kortkonti);
	$straksbogfor=$r['box9'];
	$baseTillAccount = (int)($kassekonti[$kasse-1] ?? 0); # the sale posts all cash to this account, also foreign cash
	$o_liste=NULL; #20150519
	if ($valuta!=$baseCurrency) {
		$kortantal=0;
		$kortnavn=array();
	}
	$qtxt = "select box1,box2,box6,box12 from grupper where art = 'POS' and kodenr = '2' and fiscal_year = '$regnaar'";
	$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	($byttepenge=$r['box1'])?$fast_morgen=1:$fast_morgen=0;
	$otherCardsAccount = (int)$r['box6'];
	# Select orders as posbogfor() in pos_ordre.php does: POS orders only, plus debtor
	# orders handed in at the register when sets are enabled (vis_saet, box12).
	$includeDebtorOrders = (bool)trim((string)($r['box12'] ?? ''));
	# Cash taken in a currency the count assistant (box2, as in cashBalance.php) counts in the till (VK box4 '1')
	# is counted with that currency, which moves it to its own till account, so it is left out of the base currency.
	$countedCurrencies = array();
	if ($valuta == $baseCurrency && !empty($r['box2'])) {
		$q = db_select("select box1 from grupper where art = 'VK' and box4 = '1' order by box1",__FILE__ . " linje " . __LINE__);
		while ($r2 = db_fetch_array($q)) {
			if ($r2['box1'] && $r2['box1'] != $baseCurrency) $countedCurrencies[] = $r2['box1'];
		}
	}
	# A POS order is in the base currency: cash taken in a foreign currency is found by its payment row.
	if ($valuta == $baseCurrency) {
		$orderCurrencySql = "ordrer.valuta = '$valuta'";
	} else {
		$currencySql = db_escape_string($valuta);
		$orderCurrencySql = "(ordrer.valuta = '$currencySql' or (pos_betalinger.valuta = '$currencySql' and pos_betalinger.betalingstype = 'Kontant'))";
	}
	$acountExists = $kortsum = array();
	for ($i=0;$i<count($kortnavn);$i++) {
		if (!in_array($kortkonto[$i],$acountExists)) {
			$qtxt = "select id from kontoplan where regnskabsaar = '$regnaar' and kontonr = '$kortkonto[$i]' ";
			$qtxt.= "and kontotype = 'S'";
			if (!db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				alert ("Fejl i kontoopsætning. Konto $kortkonto[$i] $kortnavn[$i] eksisterer ikke");
				print "<meta http-equiv=\"refresh\" content=\"0;URL=pos_ordre.php\">\n";
				exit;
			} else $acountExists[$i] = $kortkonti[$i];
		}
		$kortsum[$i] = 0;
	}
	if ($valuta!=$baseCurrency) {
		$r = db_fetch_array(db_select("select * from grupper where art = 'VK' and box1='$valuta'",__FILE__ . " linje " . __LINE__));
		// Decision 22 (2026-10-09): the till account per currency lives in settings VK/till_account_<currency> per till;
		// the old tab list in box4 is read only while no key is stored (box4 '1' is the "used in till" flag).
		$kassekonti = (trim((string) $r['box4']) === '1') ? array() : explode(chr(9), (string) $r['box4']);
		$tillAccount = trim((string) get_settings_value('till_account_' . $valuta, 'VK', '', NULL, (int) $kasse));
		if ($tillAccount !== '') $kassekonti[$kasse-1] = $tillAccount;
		if (empty($kassekonti[$kasse-1])) {
			return("Kontonr mangler for $valuta"); #20160824 
			exit;
		}
	}
	$k=$kasse-1;
	if (!$fast_morgen) {
		$kassekonti[$k]*=1;
		$qtxt="select primo from kontoplan where regnskabsaar = '$regnaar' and kontonr = '$kassekonti[$k]'";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		$byttepenge=$r['primo'];
		} # 20160215-2 Flyttet sluttuborg fra under '(if (!$fast_morgen))' længere nede
		if ($straksbogfor) $qtxt="select sum(debet) as debet,sum(kredit) as kredit from transaktioner where transdate < '$dd' and transdate >= '$regnstart' and kontonr = '$kassekonti[$k]'"; # and kasse_nr='$kasse'
		else { #20150519 -->
			$qtxt="select logdate,logtime from transaktioner where transdate >= '$regnstart' and ";
			$qtxt.="beskrivelse like 'Kasseoptaelling%' and kontonr='0' and debet='0' and kredit='0' and kasse_nr='$kasse' order by id desc limit 1"; #20161116
			if (!$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
				$qtxt="select logdate,logtime from transaktioner where transdate >= '$regnstart' and ";
				$qtxt.="(beskrivelse like 'Dagsafslutning - kasse $kasse' or beskrivelse like 'Overført til Kasse - pengeskab $valuta fra kasse $kasse'";
				$qtxt.=" or beskrivelse like 'Overført til Kasse - pengeskab fra kasse $kasse') order by id desc limit 1"; #20160607 + 20160223 ændret "%" til " - kassenr: $kasse"
			}
			$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			if ($r['logdate'] && $r['logtime']) { #20150601 + 20160220-3
				$logdate=$r['logdate'];
				$logtime=$r['logtime'];
			} else { #20170102 
				$logdate=$regnstart;
				$logtime='00:00';
			}
			$qtxt = "select distinct(t.ordre_id) from transaktioner t left join ordrer o on t.ordre_id = o.id";
			$qtxt.= " where (t.logdate > '$logdate' or (t.logdate = '$logdate' and t.logtime > '$logtime'))";
			$qtxt.= " and (t.kasse_nr='$kasse' or (t.kasse_nr=0 and o.felt_5='$kasse'))";
			if ($includeDebtorOrders) $qtxt.= " and (o.art = 'PO' or o.art like 'D%')";
			else $qtxt.= " and o.art = 'PO'";
			$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			$o=0;
			$oList=array();
			while($r=db_fetch_array($q)) {
				if ($r['ordre_id']) {
					($o_liste)?$o_liste.=" or ordrer.id='$r[ordre_id]'":$o_liste.="ordrer.id='$r[ordre_id]'"; #20151211 Tilføjet 
					$oList[$o]=$r['ordre_id'];
					$o++;
				}
			}
			$v = 0;
			$vatValue = array();
			for ($o=0;$o<count($oList);$o++) {
				$chkSum=0;
				$qtxt = "select * from ordrelinjer where ordre_id = '$oList[$o]'";
				$q=db_select($qtxt,__FILE__ . " linje " . __LINE__); 
				while($r=db_fetch_array($q)) {
					if (!in_array($r['momssats'],$vatValue)) {
						$vatValue[$v] = $r['momssats'];
						$v++;
					}
					for($i==0;$i<count($vatValue);$i++) {
						if ($r['momssats'] == $vatValue[$i]) {
							$turnover[$i] = $r['antal']*$r['pris'];
							if ($r['rabat']) {
								if ($r['rabarart'] == 'amount') $turnover[$i]-= ($r['rabat']*$r['antal']);
								else $turnover[$i]-= $turnover[$i]*$r['rabat']/100; 
							} elseif ($r['m_rabat']) {
								if ($r['rabarart'] == 'amount') $turnover[$i]-= ($r['rabat']*$r['antal']);
								else $turnover[$i]-= $turnover[$i]*$r['rabat']/100; 
							}	
						}
						$chkSum += $turnover[$i];
					}
				}
			}
			$qtxt="select sum(debet) as debet,sum(kredit) as kredit from transaktioner where transdate >= '$regnstart' and kontonr = '$kassekonti[$k]'"; # and kasse_nr='$kasse'
			if ($logdate && $logtime) $qtxt.=" and (kladde_id != '0' or (logdate < '$logdate' or (logdate = '$logdate' and logtime <= '$logtime')))"; # 20161116 #20150519 #20151211 Tilføjet if...
		}
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		if (!$fast_morgen) $byttepenge+=$r['debet']-$r['kredit']; # 20160215-2 Tilføjet 'if (!$fast_morgen))' 
	#	} # 20160215-2 Sluttuborg flyttet op
	if ($straksbogfor) {
		$qtxt="select sum(debet) as debet,sum(kredit) as kredit from transaktioner ";
		$qtxt.="where transdate >= '$regnstart' and transdate = '$dd' and kontonr = '$kassekonti[$k]'";
		$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)); # and kasse_nr='$kasse'
		$tilgang=$r['debet']-$r['kredit'];
		# The sale posts foreign cash to the base-currency till account, and the count moves it to the currency's own
		# till account ('Kassesalg <currency>'). Cash taken since the last count is still on the base-currency account:
		# it is taken out of the base-currency takings and counted as the takings of its own currency.
		$cashCurrencies = ($valuta == $baseCurrency) ? $countedCurrencies : array($valuta);
		if ($cashCurrencies && $baseTillAccount) {
			$qtxt = "select id from transaktioner where transdate >= '$regnstart' and beskrivelse like 'Kasseoptaelling%' ";
			$qtxt.= "and kontonr='0' and debet='0' and kredit='0' and kasse_nr='" . (int)$kasse . "' order by id desc limit 1";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$lastCountId = ($r) ? (int)$r['id'] : 0;
			$qtxt = "select sum(pos_betalinger.amount) as amount from pos_betalinger, ordrer ";
			$qtxt.= "where pos_betalinger.ordre_id = ordrer.id and ordrer.felt_5 = '" . (int)$kasse . "' and pos_betalinger.betalingstype = 'Kontant' ";
			$qtxt.= "and pos_betalinger.valuta in ('" . implode("','", array_map('db_escape_string', $cashCurrencies)) . "') ";
			$qtxt.= "and ordrer.id in (select ordre_id from transaktioner where id > $lastCountId ";
			$qtxt.= "and transdate >= '$regnstart' and kontonr = '$baseTillAccount')";
			$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			$foreignCash = ($r) ? (float)$r['amount'] : 0;
			if ($valuta == $baseCurrency) {
				$tilgang -= $foreignCash;
			} else {
				# Postings on the currency's own till account today come from earlier counts (no sale posts there):
				# they are what the till held after that count, not takings for posbogfor() to move again.
				if (!$fast_morgen) $byttepenge += $tilgang;
				$tilgang = $foreignCash;
			}
		}
		# 20261117 box9 posts a sale at once only without a customer (konto_id 0). A sale to an account customer stays
		# at status 3 and posbogfor() posts it at the day close, so it is counted here as in the branch below:
		# Konto as sale on account, cards per card, cash net of change in the till.
		$qtxt="select ordrer.id as ordre_id, ";
		$qtxt.="COALESCE(pos_betalinger.betalingstype, ordrer.felt_1) as betalingstype, ";
		$qtxt.="COALESCE(pos_betalinger.amount, ordrer.sum + ordrer.moms) as amount, ";
		$qtxt.="COALESCE(pos_betalinger.valuta, ordrer.valuta) as valuta, ordrer.sum, ordrer.moms, ordrer.fakturadate ";
		$qtxt.="from ordrer left join pos_betalinger on ordrer.id = pos_betalinger.ordre_id ";
		# 20261209 SST-1116 Only the active fiscal year, as posbogfor() posts only that year.
		$qtxt.="where ordrer.felt_5='$kasse' and ordrer.status = '3' and ordrer.fakturadate >= '$regnstart' and ordrer.fakturadate <= '$dd' and $orderCurrencySql ";
		if ($includeDebtorOrders) $qtxt.= "and (ordrer.art = 'PO' or ordrer.art like 'D%') ";
		else $qtxt.= "and ordrer.art = 'PO' ";
		$qtxt.="order by ordrer.id";
		$openOrderSum = array();
		$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r=db_fetch_array($q)) {
			if (!isset($saleYear[$r['fakturadate']])) $saleYear[$r['fakturadate']] = posSaleFiscalYear($r['fakturadate']);
			if (!$saleYear[$r['fakturadate']]) continue;
			$betalingstype=(string)$r['betalingstype'];
			if (trim($betalingstype) === '') {
				error_log(sprintf("findBoxSale: order %d on register %d has no payment type", $r['ordre_id'], $kasse));
				$betalingstype = findtekst('5450|Ukendt betalingstype', $sprog_id);
			}
			if (substr($betalingstype,0,14)=='Betalingskort|')$betalingstype='Betalingskort';
			if (!isset($openOrderSum[$r['ordre_id']])) {
				$openOrderSum[$r['ordre_id']] = $r['sum']+$r['moms'];
				$reportOrderIds[] = (int)$r['ordre_id'];
			}
			if (strtolower($betalingstype)=='konto') $kontosum+=$r['amount'];
			elseif ($betalingstype=='Kontant' && ($r['valuta'] == $valuta || ($valuta==$baseCurrency && $r['valuta'] == ''))) {
				$tilgang+=$r['amount'];
			} elseif ($betalingstype=='Kontant' && in_array($r['valuta'],$countedCurrencies)) {
				# Counted with its own currency (see $countedCurrencies), not as a card.
			} else {
				if (!in_array(strtolower($betalingstype),$l_cardName)) {
					$i = count($kortnavn);
					$l_cardName[$i] = strtolower($betalingstype);
					$kortnavn[$i]   = $betalingstype;
					$kortkonto[$i]  = $otherCardsAccount;
					$kortsum[$i]    = 0;
				}
				for ($x=0;$x<count($kortnavn);$x++) {
					if (strtolower($betalingstype)==strtolower($kortnavn[$x])) $kortsum[$x]+=$r['amount'];
				}
			}
		}
		foreach ($openOrderSum as $openOrderId => $openSum) {
			$qtxt="select sum(amount) as amount from pos_betalinger where ordre_id='$openOrderId'";
			$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			if ($valuta==$baseCurrency && is_numeric($r['amount'])) $tilgang-=$r['amount']-$openSum;
		}
	} else {
		$tilgang=0;
		$oid=0;
		$b = $v = 0;
		$oid=$osum=$oVat=array();
#		$kontosalg='';
		$kontosum = 0;
		$tmp=NULL;
		($o_liste)?$tmp=" and (ordrer.status='3' or $o_liste)":$tmp=" and ordrer.status='3'"; #20150519
		$qtxt="select ordrer.id as ordre_id, ";
		$qtxt.="COALESCE(pos_betalinger.betalingstype, ordrer.felt_1) as betalingstype, ";
		$qtxt.="COALESCE(pos_betalinger.amount, ordrer.sum + ordrer.moms) as amount, ";
		$qtxt.="COALESCE(pos_betalinger.valuta, ordrer.valuta) as valuta, ";
		$qtxt.="ordrer.sum, ordrer.moms, ordrer.status, ordrer.fakturadate ";
		$qtxt.="from ordrer left join pos_betalinger on ordrer.id = pos_betalinger.ordre_id ";
		# 20261209 SST-1116 A sale from before regnstart is not counted, as posbogfor() does not post it.
		$qtxt.="where ordrer.felt_5='$kasse' $tmp and ordrer.fakturadate >= '$regnstart' ";
		$qtxt.="and ordrer.fakturadate <= '$dd' and $orderCurrencySql ";
		if ($includeDebtorOrders) $qtxt.= "and (ordrer.art = 'PO' or ordrer.art like 'D%') ";
		else $qtxt.= "and ordrer.art = 'PO' ";
		if (count($oList)) $qtxt.= "and ordrer.status >= '3' ";
		else $qtxt.= "and ordrer.status = '3'";
		$qtxt.=" order by betalingstype, ordrer.id";
		$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r=db_fetch_array($q)) {
			if ($r['status'] == '3') {
				if (!isset($saleYear[$r['fakturadate']])) $saleYear[$r['fakturadate']] = posSaleFiscalYear($r['fakturadate']);
				if (!$saleYear[$r['fakturadate']]) continue;
			}
			if ($r['status'] == '3' || in_array($r['ordre_id'],$oList)) {
				$betalingstype=$r['betalingstype']; #20170317
				if (trim((string)$betalingstype) === '') {
					# A nameless bucket is added to the turnover but never saved as a payment row
					# on the report, so name it and leave a trace of the order behind it.
					error_log(sprintf("findBoxSale: order %d on register %d has no payment type", $r['ordre_id'], $kasse));
					$betalingstype = findtekst('5450|Ukendt betalingstype', $sprog_id);
				}
				if (substr($betalingstype,0,14)=='Betalingskort|')$betalingstype='Betalingskort';	
				if (!in_array($r['ordre_id'],$oid)) {
					$oid[$b]  = $r['ordre_id'];
					$reportOrderIds[] = (int)$r['ordre_id'];
					$oVat[$b] = (float)$r['moms'];
					$osum[$b] = $r['sum']+$r['moms'];
#$tsum+=$osum[$b];
					$bvaluta[$b] = $r['valuta'];
					$b++;
				}
#					if (strtolower($r['betalingstype'])=='konto') $kontosalg.=$oid[$b].chr(9);
				if (strtolower((string)$r['betalingstype'])=='konto') $kontosum+=$r['amount'];
				elseif ($valuta==$baseCurrency && $r['betalingstype']=='Kontant' && ($r['valuta'] == $valuta || $r['valuta'] == '')) {
					$tilgang+=$r['amount'];
				} elseif ($valuta!=$baseCurrency && $r['betalingstype']=='Kontant' && $r['valuta'] == $valuta) {
					$tilgang+=$r['amount'];
				} elseif ($r['betalingstype']=='Kontant' && in_array($r['valuta'],$countedCurrencies)) {
					# Counted with its own currency (see $countedCurrencies), not as a card.
				} else {
					if (!in_array(strtolower($betalingstype),$l_cardName)) {
						$i = count($kortnavn);
						$l_cardName[$i] = strtolower($betalingstype);
						$kortnavn[$i]   = $betalingstype;
						$kortkonto[$i]  = $otherCardsAccount;
						$kortsum[$i]    = 0;
					}
					for ($x=0;$x<count($kortnavn);$x++) {
						if (strtolower($betalingstype)==strtolower($kortnavn[$x])) { # 20170816
							$kortsum[$x]+=$r['amount'];
						}
					}
				}
			}
		}
	$vatRate  = array();
	$accountPayment = 0;
	for ($b=0;$b<count($oid);$b++) {
		$lineCount=0;
		$qtxt="select sum(amount) as amount from pos_betalinger where ordre_id=$oid[$b]";
		$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
		if (is_numeric($r['amount'])) $retur+=($r['amount']-$osum[$b]);
		$qtxt="select * from ordrelinjer where ordre_id=$oid[$b]";
		$q = db_select($qtxt,__FILE__ . " linje " . __LINE__);
		while ($r=db_fetch_array($q)) {
			$lineCount++;
			if ($r['momsfri']) $r['momssats'] = 0;
			if (in_array($r['momssats'],$vatRate)) {
				for ($i=0;$i<count($vatRate);$i++) {
					if ($vatRate[$i] == $r['momssats']) {
						if ($r['rabat'] && $r['rabatart'] == 'amount') $discount = $r['rabat'] * $r['antal'];
						elseif ($r['rabat']) $discount = $r['pris']  * $r['antal'] * $r['rabat'] / 100;
						else $discount = 0;
						$vatAmount[$i] += $r['pris']*$r['antal']-$discount;
					}
				}
			} else {
				$i=count($vatRate);
				if ($r['rabat'] && $r['rabatart'] == 'amount') $discount = $r['rabat'] * $r['antal'];
				elseif ($r['rabat']) $discount = $r['pris']  * $r['antal'] * $r['rabat'] / 100;
				else $discount = 0;
				$vatAmount[$i] = $r['pris']*$r['antal']-$discount;
				$vatRate[$i] = (float)$r['momssats'];
			}
		}
		if (!$lineCount && !$oVat[$b]) $accountPayment+= $osum[$b]; 
	}
	$vatRates = $vatAmounts = '';
	
	for ($i=0;$i<count($vatRate);$i++) {
		if ($i) {
			$vatRates.= chr(9).$vatRate[$i];
			$vatAmounts.= chr(9).$vatAmount[$i];
		} else {
			$vatRates = $vatRate[$i];
			$vatAmounts = $vatAmount[$i];
		}
	}
	if ($valuta==$baseCurrency) $tilgang-=$retur;
	}
	if ($straksbogfor && $kortantal) { #20150121b
		for ($x=0;$x<$kortantal;$x++) {
			if ($kortkonto[$x]) {
				$qtxt = "select sum(debet) as debet,sum(kredit) as kredit from transaktioner ";
				$qtxt.= "where transdate = '$dd' and kontonr = '$kortkonto[$x]'";
				$r = db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)); # and kasse_nr = '$kasse'
				$kortsum[$x]+=$r['debet']-$r['kredit'];
			}
		}
	}
	if ($straksbogfor && func_num_args() >= 4) {
		$reportRegister = (int)$kasse;
		$reportCurrency = db_escape_string($valuta);
		$qtxt = "select distinct o.id from ordrer o join transaktioner t on t.ordre_id = o.id ";
		$qtxt.= "where o.felt_5 = '$reportRegister' and o.status >= 3 and o.valuta = '$reportCurrency' ";
		// Match the cash and card predicates used by the totals above, including
		// the fiscal-year bound on cash and the absence of cards for foreign currency.
		$cashAccount = (int)$kassekonti[$k];
		$reportStart = db_escape_string($regnstart);
		$accountPredicate = "(t.kontonr = '$cashAccount' and t.transdate >= '$reportStart')";
		$cardAccounts = array_filter(array_map('intval', array_slice($kortkonto, 0, $kortantal)));
		if ($cardAccounts) {
			$accountPredicate .= ' or t.kontonr in (' . implode(',', array_unique($cardAccounts)) . ')';
		}
		$qtxt.= "and t.transdate = '$dd' and ($accountPredicate)";
		$q = db_select($qtxt, __FILE__ . ' line ' . __LINE__);
		while ($r = db_fetch_array($q)) {
			$reportOrderIds[] = (int)$r['id'];
		}
	}
#	$kassesum=dkdecimal($byttepenge+$tilgang);
#	$byttepenge=dkdecimal($byttepenge);
#	$tilgang=dkdecimal($tilgang);
	$kortsummer = NULL;
	$diff=$optalt-($byttepenge+$tilgang);
	($diff<0)?$prefix=NULL:$prefix="+";
	for ($x=0;$x<count($kortnavn);$x++) {
		if ($x) {
			$kortnavne.=chr(9).$kortnavn[$x];
			$kortkonti.=chr(9).$kortkonto[$x];
			$kortsummer.=chr(9).$kortsum[$x];
		} else {
			$kortnavne=$kortnavn[0];
			$kortkonti=$kortkonto[0];
			$kortsummer=$kortsum[0];
		}
	}

	$valutaer='';
	$valutasummer=0;
	/*	
	$valutasummer=$valutasum[0];
	for ($x=1;$x<count($valuta);$x++) {
		$valutaer.=chr(9).$valutasum[$x];
		$valutasummer.=chr(9).$valutasum[$x];
	}
*/	
	echo "<!-- function findBoxSale end -->";

#	if ($kontosalg) $kontosalg=trim($kontosalg,chr(9));
	return array($byttepenge,$tilgang,$diff,$kortantal,$kortkonti,$kortnavne,$kortsummer,$kontosum,$valutaer,$valutasummer,$vatRates,$vatAmounts,$accountPayment);
} # endfunc findBoxSale
?>
