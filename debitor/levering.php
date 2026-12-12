<?php
// --------------debitor/levering.php--------ver 5.1.1 ----2026-12-11-----
//                           LICENSE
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
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261022 CL/MJ SST-876 Names the items the webshops would not take, after the commit. A
//                 delivery that was rolled back reports nothing: the sale did not happen, so
//                 the shop figures are not what went wrong.
// ----------------------------------------------------------------------
// 2013.05.06 Rettet lidt i fejlh�ndtering.
// 2013.05.08 Tilf�jet "and status < 2" s� status ikke bliver sat tilbage ved klik p� tilbagenap p� mus.
// 2016.09.13 Tilf�jet oioubl S�g 20160913
// 20261027 CDX/MJ SST-876 Drain older webshop updates after the delivery transaction commits.
// 20261029 CDX/MJ SST-876 Align the header version with this branch's behavior changes.
// 20261116 CL/MMR SD-827 Stops Fakturér, Kreditér and Lever before anything is posted when a line would move stock on a warehouse that no longer exists.
//                 The message names the lines, so the user picks an active warehouse first.
//                 The includes in the same block now use __DIR__.
// 20261130 CL/MMR SD-827 The message is built with jsString(), so the letters æ, ø and å show correctly in a regnskab that is not UTF-8.
//                 Its text has the key debtor.order.warehouse_removed in importfiler/tekster_keyed.tsv instead of a number.
// 20261110 CDX/ASR Require module write access before this mutation endpoint runs.
// 20261125 CDX/ASR Use the effective package quick-invoice setting during delivery.
// 20261211 CDX/ASR Keep the removed-warehouse stop with the effective package quick-invoice setting.

@session_start();
$s_id=session_id();

/**
 * Injected by ../includes/online.php, included below:
 * @var int|string $regnaar
 * @var int $sprog_id
 */

$id=NULL;	
if (isset($_GET['id'])) $id = (int)$_GET['id'];
if ($id && $id>=1) { 
	$modulnr=5;
	include(__DIR__ . '/../includes/connect.php');
	$permission_key = 'debitor.ordre';
	$permission_level = 'write';
	include(__DIR__ . '/../includes/online.php');
	include(__DIR__ . '/../includes/std_func.php');
	include(__DIR__ . '/../includes/ordrefunc.php');
	include(__DIR__ . '/../includes/fuld_stykliste.php');
	include_once(__DIR__ . '/orderIncludes/removedWarehouseLines.php');
	$hurtigfakt = ent_quick_invoice((string) if_isset($_GET['hurtigfakt']));
	$genfakt=if_isset($_GET['genfakt']);
	$pbs=if_isset($_GET['pbs']);
	$mail_fakt=if_isset($_GET['mail_fakt']);
	$oioubl=if_isset($_GET['oioubl']); #20160913
	# SD-827: a credit note copies the warehouse of the invoice it credits. If that warehouse has been
	# removed since, posting would put the stock back on it, where no page shows it. Stop before the
	# transaction, so nothing is posted, and send the user back to the order to choose a warehouse.
	$removedWarehouseLines = order_lines_on_removed_warehouse($id, $hurtigfakt, $regnaar);
	if ($removedWarehouseLines) {
		# The texts and item numbers are in the database encoding. jsString() turns them into one
		# ASCII JavaScript string, so the letters survive in a regnskab that is not UTF-8.
		$alert = array(findtekst('debtor.order.warehouse_removed|Lageret på linjen findes ikke længere. Vælg et aktivt lager i feltet Lager på linjen, og prøv igen:', $sprog_id));
		foreach ($removedWarehouseLines as $line) {
			$alert[] = "\n$line[varenr]: " . findtekst('608|Lager', $sprog_id) . " $line[lager]";
		}
		$alert = htmlspecialchars(jsString($alert), ENT_QUOTES, 'UTF-8');
		print "<BODY onLoad=\"javascript:alert($alert)\">";
		print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=" . (int)$id . "\">";
		exit;
	}
	transaktion("begin");
	$svar=levering($id,$hurtigfakt,$genfakt,0);
	if ($svar=='OK') {
		transaktion("commit");
		shopSyncDrainQueue();
		# SST-876: after the commit, so a webshop that would not take the new figure cannot be
		# mistaken for a reason the delivery failed. Before the refresh below, because that
		# hands the page over and anything printed after it is never written.
		shopSyncAlertFailedItems();
		if ($hurtigfakt=='on') {
			db_modify("update ordrer set status= '2' where id='$id' and status < '2'",__FILE__ . " linje " . __LINE__);
			print "<meta http-equiv=\"refresh\" content=\"0;URL=bogfor.php?id=$id&genfakt=$genfakt&mail_fakt=$mail_fakt&pbs=$pbs&oioubl=$oioubl\">"; #20160913
			exit;
		} else print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
	} else {
		transaktion("rollback");
		# SST-876: the delivery did not happen, so the webshop figures are not the user's
		# problem and naming items here would only confuse what did go wrong.
		shopSyncClearFailedItems();
		print "<BODY onLoad=\"javascript:alert('$svar')\">";
	}
}

?>
</body></html>
