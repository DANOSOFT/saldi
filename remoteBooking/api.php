<?php 
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- remoteBooking/api.php --- ver 5.1.1 --- 2026-12-04 ---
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
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20261029 CL/MMR SST-840: The account name from the request is validated, and every request value is cast or escaped before it reaches SQL.
//                 The includes in the entry block now use __DIR__.
// 20261030 CL/MJ SST-876 Drain deferred webshop updates only after the caller commits successfully.
// 20261111 CL/MMR SST-993 createCust no longer fails when an account number is not a number.
//                 The next free number comes from bookingNextFreeKontonr(), which only reads four-digit numeric kontonr.
// 20261111 CL/MMR SST-996 A rejected booking also deletes its order lines, not only the order and the booking.
//                 The reject branch of updateBooking is the named handler rejectBooking().
// 20261120 CL/MMR SST-996 (review): rejectBooking() stops when the booking lookup fails and deletes the order only for a real order id.
//                 Its deletes run in one transaction; a failed delete is rolled back and updateBooking answers with an error.
// 20261120 CL/MMR SST-996 (review): a failed BEGIN or COMMIT also makes updateBooking answer with an error, not "deleted".
// 20261120 CL/MMR SST-996 (review): a failed booking lookup answers with JSON only, without db_select()'s alert script in front.
// 20261120 CL/MMR SST-996 (review): the booking is read with FOR UPDATE inside the transaction, so an order attached at the same moment is not left behind.
// 20261120 CL/MMR SST-996 (review): the whole rejection (BEGIN to COMMIT) runs inside the output buffer.
//                 PHP warnings from a failed DELETE or COMMIT no longer come in front of updateBooking's JSON answer.
// 20261204 CL/MMR SST-996 (review): rejectBooking() stops at the first failed DELETE.
//                 A failed delete is reported once, not again for each later delete in the aborted transaction.
// 20261204 CL/MMR SST-996 (review): rejectBooking() switches off mysqli's strict error reporting while it runs.
//                 On MySQL/MariaDB a failed query is then logged, mailed and rolled back as on PostgreSQL, instead of throwing.
// 20261204 CL/MMR SST-996 (review): the booking lookup returns on a repeated failure too, instead of db_select() exiting.
//                 So the rollback and the restore of mysqli's reporting always run.
//


$header = "nix";
$bg = "nix";
include(__DIR__ . "/../includes/connect.php");
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . "/../includes/publicTenantDb.php");
$db = public_tenant_db(ifset($_GET, "id", ""));
include(__DIR__ . "/../includes/ordrefunc.php");

$connection = db_connect($sqhost, $squser, $sqpass, $db);
$query = db_select("SELECT box1, box2, box3, box4, kodenr FROM grupper WHERE art = 'RA'", __FILE__ . " linje " . __LINE__);
$currentYear = date('Y');
$currentMonth = date('m');
$regnaar;
while($row = db_fetch_array($query)){
    $box1 = $row['box1']; // Starting month
    $box2 = $row['box2']; // Starting year
    $box3 = $row['box3']; // Ending month
    $box4 = $row['box4']; // Ending year
    $kodenr = $row['kodenr'];

    // Check if the current year and month fall within the range
    if (($currentYear > $box2 || ($currentYear == $box2 && $currentMonth >= $box1)) &&
        ($currentYear < $box4 || ($currentYear == $box4 && $currentMonth <= $box3))) {
        // The current year and month fall within the range
        // Do something with $kodenr
        $regnaar = $kodenr;
    }
}

$baseCurrency = get_settings_value("baseCurrency", "globals", "");
if($baseCurrency == ""){
    $baseCurrency = "DKK";
}
if(isset($_GET["getAllProducts"])){
    $query = db_select("SELECT * FROM rentalremote WHERE is_active = 1", __FILE__ . " linje " . __LINE__);
        $res = [];
        while ($row = db_fetch_array($query)) {
            // Filter out numeric keys
            /* $row = array_filter($row, function($key) {
                return !is_numeric($key);
            }, ARRAY_FILTER_USE_KEY); */
        
            $productId = $row['product_id'];
        
            // Fetch product details
            $productQuery = db_select("SELECT beskrivelse, varenr, enhed, salgspris, fotonavn, m_antal, m_rabat, m_type FROM varer WHERE id = $productId", __FILE__ . " linje " . __LINE__);
            $res2 = db_fetch_array($productQuery);
            $row["product_name"] = $res2["beskrivelse"];
            $row["product_number"] = $res2["varenr"];
            $row["unit"] = $res2["enhed"];
            $row["price"] = $res2["salgspris"]*1.25;
            $row["m_antal"] = $res2["m_antal"];
            $row["m_rabat"] = $res2["m_rabat"];
            $row["m_type"] = $res2["m_type"];
            $row["sku"] = $res2["varenr"];
    
            // Fetch rental periods
            $periodsQuery = db_select("SELECT id, amount FROM rentalremoteperiods WHERE rentalremote_id = $row[id]", __FILE__ . " linje " . __LINE__);
            $row["periods"] = [];
            if ($periodsQuery) {
                while ($res3 = db_fetch_array($periodsQuery)) {
                    // Filter out numeric keys
                    /* $res3 = array_filter($res3, function($key) {
                        return !is_numeric($key);
                    }, ARRAY_FILTER_USE_KEY); */
                    $row["periods"][] = $res3;
                }
            }
            $res[] = $row;
        }
        echo json_encode($res);
}

if(isset($_GET["getAllDates"])){
    $productId = (int)$_GET["getAllDates"];
    // Move the condition related to rentalperiods into the ON clause of the LEFT JOIN
    $query = db_select("SELECT ri.id, rp.rt_from, rp.rt_to FROM rentalitems ri LEFT JOIN rentalperiod rp ON ri.id = rp.item_id AND (rp.rt_to > EXTRACT(EPOCH FROM CURRENT_DATE) OR rp.rt_to IS NULL) WHERE ri.product_id = $productId", __FILE__ . " linje " . __LINE__);
    
    $results = [];
    $itemIds = [];
    while($row = db_fetch_array($query)){
        // Filter out numeric keys
        $filtered_row = array();
        foreach ($row as $key => $value) {
            if (!is_numeric($key)) {
                $filtered_row[$key] = $value;
            }
        }
        $row = $filtered_row;
        $itemIds[] = $row["id"];
        $results[] = $row;
    }

    $query = db_select("SELECT item_id, rr_from, rr_to FROM rentalreserved WHERE item_id = ANY(ARRAY[" . implode(",", array_map("intval", $itemIds)) . "])", __FILE__ . " linje " . __LINE__);

    while($row = db_fetch_array($query)){
        // Filter out numeric keys
        $filtered_row = array();
        foreach ($row as $key => $value) {
            if (!is_numeric($key)) {
                $filtered_row[$key] = $value;
            }
        }
        $row = $filtered_row;
        $row['rt_from'] = $row['rr_from'];
        $row["rt_to"] = $row["rr_to"];
        $row["id"] = $row["item_id"];
        unset($row["rr_to"]);
        unset($row['rr_from']);
        unset($row["item_id"]);
        $results[] = $row;
    }
    
    echo json_encode($results);
}

if(isset($_GET["createBooking"])){
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) $data = array();
    $data["item_id"] = (int)ifset($data, "item_id", 0);
    $data["cust_id"] = (int)ifset($data, "cust_id", 0);
    $data["weeks"] = (float)ifset($data, "weeks", 0);
    if ($data["item_id"] <= 0 || $data["cust_id"] <= 0) {
        http_response_code(400);
        echo json_encode(["error" => "Invalid booking"]);
        exit;
    }
    // make timestamp to unix timestamp
    $from = strtotime($data["start_date"]);
    $to = strtotime($data["end_date"]);
    $expiryTime = time() + 360;
    $expiryTime = date('Y-m-d H:i:s', $expiryTime);
    $query = db_select("SELECT * FROM rentalclosed", __FILE__ . " linje " . __LINE__);
    // if there is closed dates between the selected dates extend the end date by the number of days closed
    while($row = db_fetch_array($query)){
        $closedDate = strtotime($row["day"]);
        if($closedDate >= $from && $closedDate <= $to){
            $to = strtotime("+1 day", $to);
        }
    }
    db_modify("INSERT INTO rentalperiod (item_id, cust_id, rt_from, rt_to, order_id, expiry_time) VALUES ($data[item_id], $data[cust_id], $from, $to, 0, TO_TIMESTAMP('$expiryTime', 'YYYY-MM-DD HH24:MI:SS'))", __FILE__ . " linje " . __LINE__);
    $query = db_select("SELECT id FROM rentalperiod WHERE item_id = $data[item_id] AND cust_id = $data[cust_id] AND rt_from = $from AND rt_to = $to", __FILE__ . " linje " . __LINE__);
    $data["booking_id"] = db_fetch_array($query)["id"];
    if($data["unit"] == "Dag"){
        $data["days"] = $data["weeks"];
    }else{
        $data["days"] = $data["weeks"] * 7;
    }
    $data["fromDate"] = date("Y-m-d", $from);
    $data["toDate"] = date("Y-m-d", $to);
    CreateOrder($data);
    echo json_encode(["id" => $data["booking_id"]]);
}

if(isset($_GET["getRentalReserved"])){
    $query = db_select("SELECT * FROM rentalreserved", __FILE__ . " linje " . __LINE__);
    $res = [];
    while($row = db_fetch_array($query)){
        $res[] = $row;
    }
    echo json_encode($res);
}

if(isset($_GET["createCust"])){
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) $data = array();
    $data["email"] = strtolower((string)ifset($data, "email", ""));
    // check if email already exists
    $query = db_select("SELECT id FROM adresser WHERE email = '" . db_escape_string($data['email']) . "'", __FILE__ . " linje " . __LINE__);
    if(db_num_rows($query) > 0){
        $row = db_fetch_array($query);
        $id = $row["id"];
        $url = $_SERVER['REQUEST_URI'];
        $pathSegments = array_filter(explode('/', $url));
        $firstFolder = reset($pathSegments);
        $url = $_SERVER['REQUEST_SCHEME'] . "://" . $_SERVER['HTTP_HOST'] . "/" . $firstFolder . "/remoteBooking/createCust.php";
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        $data["id"] = $id;
        $data["db"] = $db;
        $data["email"] = strtolower($data["email"]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type:application/json'));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        curl_close($ch);
        echo json_encode(["id" => $id]);
        return;
    }
    $data["cust_nr"] = bookingNextFreeKontonr();
    // create date in format YYYY-MM-DD
    $date = date("Y-m-d");
    $cust = array();
    foreach (array("name", "addr", "zip", "city", "tlf", "email") as $key) {
        $cust[$key] = db_escape_string((string)ifset($data, $key, ""));
    }
    db_modify("INSERT INTO adresser (firmanavn, addr1, postnr, bynavn, tlf, email, kontonr, gruppe, mysale, art, oprettet, betalingsbet) VALUES ('$cust[name]', '$cust[addr]', '$cust[zip]', '$cust[city]', '$cust[tlf]', '$cust[email]', '" . (int)$data["cust_nr"] . "', 1, 'on', 'D', '$date', 'Netto')", __FILE__ . " linje " . __LINE__);
    $query = db_select("SELECT id FROM adresser ORDER BY id DESC LIMIT 1", __FILE__ . " linje " . __LINE__);
    $id = db_fetch_array($query)["id"];

    $url = $_SERVER['REQUEST_URI'];
    $pathSegments = array_filter(explode('/', $url));
    $firstFolder = reset($pathSegments);
    $url = $_SERVER['REQUEST_SCHEME'] . "://" . $_SERVER['HTTP_HOST'] . "/" . $firstFolder . "/remoteBooking/createCust.php";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    $data["id"] = $id;
    $data["db"] = $db;
    $data["email"] = strtolower($data["email"]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type:application/json'));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $response = curl_exec($ch);
    curl_close($ch);
    echo json_encode(["id" => $id]);
}

/**
 * The lowest free account number from 1000 to 9999 for a customer created by the public booking.
 * SST-993: only kontonr that hold a number from 1000 to 9999 are read (no cast in SQL), so an account number
 * with letters (e.g. "SST876") or more than 9 digits no longer stops the query with a cast error.
 *
 * @return int|null The number, or null when 1000-9999 are all taken.
 */
function bookingNextFreeKontonr() {
    // Same values the old kontonr::integer cast read as 1000-9999: surrounding whitespace, an optional "+" and leading zeros.
    $query = db_select("SELECT kontonr FROM adresser WHERE kontonr ~ '^[[:space:]]*[+]?0*[1-9][0-9]{3}[[:space:]]*$'", __FILE__ . " linje " . __LINE__);
    $taken = [];
    while ($row = db_fetch_array($query)) {
        if (preg_match('/^\s*\+?0*([1-9][0-9]{3})\s*$/', $row["kontonr"], $m)) {
            $taken[(int)$m[1]] = true;
        }
    }
    for ($i = 1000; $i <= 9999; $i++) {
        if (!isset($taken[$i])) {
            return $i;
        }
    }
    return null;
}

/**
 * Removes a booking that was not approved (no payment): its order lines, its order and the booking itself.
 * SST-996: the order lines were left behind before. All three deletes run in one transaction, so a failed
 * delete leaves the booking, its order and its lines as they were.
 *
 * Everything the database layer prints while this runs (db_select()'s alert script or error box, PHP warnings from a
 * failed query when display_errors is on) is dropped, so updateBooking's answer is always one JSON document that
 * index.js can parse. Logging and the fejl@ mail are unchanged. The booking lookup asks db_select() to return false on a
 * repeated failure too (instead of exiting), so the rollback and the restore below always run. Should anything else
 * exit, PHP flushes the buffer through the handler, which turns it into the same JSON error under HTTP 500; the open
 * transaction then ends with the connection, so nothing is deleted.
 *
 * @param int $bookingId rentalperiod.id of the booking.
 * @return bool true when the booking is gone (or never existed), false when the lookup, a delete, BEGIN or COMMIT failed.
 */
function rejectBooking($bookingId) {
    $previousCode = http_response_code();
    http_response_code(500); // in effect only if something below exits
    ob_start(function () {
        return json_encode(["status" => "error", "message" => "The booking could not be deleted"]);
    });
    // mysqli's strict reporting (the PHP 8.1+ default) makes a failed query throw instead of returning false. Then
    // db_modify() could not log, mail or flag the failure, and the rollback below it would not run. It is switched off
    // for the rejection only and restored afterwards, so a MySQL/MariaDB failure takes the same path as on PostgreSQL.
    $mysqliDriver = class_exists('mysqli_driver') ? new mysqli_driver() : null;
    $previousReportMode = $mysqliDriver ? $mysqliDriver->report_mode : null;
    if ($mysqliDriver) {
        mysqli_report(MYSQLI_REPORT_OFF);
    }
    try {
        $deleted = rejectBookingTransaction($bookingId);
    } finally {
        if ($mysqliDriver) {
            mysqli_report($previousReportMode);
        }
    }
    ob_end_clean();
    http_response_code($previousCode ?: 200);
    return $deleted;
}

/**
 * The transaction behind rejectBooking(); call rejectBooking(), which keeps its output out of the JSON answer.
 *
 * @param int $bookingId rentalperiod.id of the booking.
 * @return bool true when the booking is gone (or never existed), false when the lookup, a delete, BEGIN or COMMIT failed.
 */
function rejectBookingTransaction($bookingId) {
    global $db_modify_fejl, $webservice;
    $bookingId = (int)$bookingId;
    if (transaktion('begin') === false) {
        transaktion('rollback'); // only to close transaktion()'s nesting count again
        return false;
    }
    // FOR UPDATE: an order attached to the booking at the same moment (CreateOrder, rental.php) waits until this
    // rejection is done, so the order id read here is the one deleted below.
    $query = db_select("SELECT order_id FROM rentalperiod WHERE id = $bookingId FOR UPDATE", __FILE__ . " linje " . __LINE__, returnOnError: true);
    if ($query === false) {
        transaktion('rollback');
        return false; // the lookup failed: delete nothing, or the order and its lines would lose their booking
    }
    $res = db_fetch_array($query);
    $orderId = $res ? (int)$res["order_id"] : 0;
    $prevWebservice = $webservice;
    $webservice = 1; // a failed db_modify() sets $db_modify_fejl and returns, instead of exiting, so it can be rolled back (SD-595)
    // Each DELETE runs only while the earlier ones succeeded: after a failed one the transaction is aborted anyway, and
    // running the rest would only log and mail the same failure again ("current transaction is aborted").
    if ($orderId > 0) { // a booking without an order never touches order id 0 or lines with ordre_id 0
        db_modify("DELETE FROM ordrelinjer WHERE ordre_id = $orderId", __FILE__ . " linje " . __LINE__);
        if (!$db_modify_fejl) {
            db_modify("DELETE FROM ordrer WHERE id = $orderId", __FILE__ . " linje " . __LINE__);
        }
    }
    if (!$db_modify_fejl) {
        db_modify("DELETE FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__);
    }
    $webservice = $prevWebservice;
    if ($db_modify_fejl) {
        transaktion('rollback');
        return false;
    }
    return transaktion('commit') !== false; // the database can still refuse the COMMIT (e.g. a deferred constraint): then nothing was deleted
}

function fakturer_ordre($saldi_id,$udskriv_til,$pos_betaling) {
	global $db,$db_skriv_id,$regnaar;
	global $db_modify_fejl; #20260729 SZ (SD-595)
	global $webservice; #20260729 SZ was a local shadow, so db_modify() never saw webservice mode as active on write failure and exited hard instead of returning an error (SD-595)
	$brugernavn = "Booking";
	$webservice = 1;
	
	
	$log=fopen("../temp/$db/rest_api.log","a");
	fwrite($log,__line__." ".date("Y-m-d H:i:s")."\n");

	$qtxt="select * from ordrelinjer where ordre_id='$saldi_id'";
	fwrite($log,__line__." $qtxt\n");
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	$linjesum=0;
	while ($r=db_fetch_array($q)) {
		$linjesum+=$r['antal']*$r['pris']-($r['antal']*$r['pris']*$r['rabat']/100);
		fwrite($log,__line__." $linjesum+=$r[antal]*$r[pris]-($r[antal]*$r[pris]*$r[rabat]/100)\n");
	}
	$qtxt="select betalingsbet,tidspkt,sum,moms,felt_1,felt_2 from ordrer where id='$saldi_id'";
	fwrite($log,__line__." $qtxt\n");
	$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
	$ordresum=$r['sum'];
	$ordremoms=$r['moms'];
	$betalingsbet=$r['betalingsbet'];
	$betalingstype=$r['felt_1'];
	$betalingsum=$r['felt_2'];
	$tidspkt=$r['tidspkt'];
#	$r=db_fetch_array(db_select("select * from ordrer where id = '$saldi_id'",__FILE__ . " linje " . __LINE__));
#	$betalt=$r['sum']+$r['moms'];
#	$korttype=$r['felt_1'];
	$varesum=$varemoms=0;
	$qtxt="select antal,pris,rabat,momssats from ordrelinjer where ordre_id='$saldi_id' and vare_id > 0";
	fwrite($log,__line__." $qtxt\n");
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while($r=db_fetch_array($q)) {
		$linjepris=$r['antal']*($r['pris']-$r['pris']*$r['rabat']/100);
		fwrite($log,__line__." Svar : $linjepris=$r[antal]*($r[pris]-$r[pris]*$r[rabat]/100)\n");
		$linjemoms=$linjepris*$r['momssats']/100;
		$varesum+=afrund($linjepris,3);
		$varemoms+=afrund($linjemoms,3);
		fwrite($log,__line__." $varesum -> $varemoms\n");
	}
	fwrite($log,__line__." abs($ordresum-$varesum)>0.01 || abs($ordremoms-$varemoms)>0.01)\n");
	if (abs($ordresum-$varesum)>0.01 || abs($ordremoms-$varemoms)>0.01) {
		$svar='Error in amount ('.$ordresum.'+'.$ordremoms.') vs. item amount ('.$varesum.'+'.$varemoms.')';
		fwrite($log,__line__." Svar : $svar\n");
		fclose($log);
		return($svar);
		exit;
	}
	transaktion('begin');
	$qtxt="update ordrer set fakturadate=ordredate where id='$saldi_id'";
	fwrite($log,__line__." $qtxt\n");
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);	
	$qtxt="update ordrelinjer set leveres = antal where ordre_id='$saldi_id'";
	fwrite($log,__line__." $qtxt\n");
	db_modify($qtxt,__FILE__ . " linje " . __LINE__);	
	$svar=levering($saldi_id,'on',NULL,'on');
	fwrite($log,__line__." Betalingsbet: $betalingsbet\n");
	if ($betalingsbet!='Forud' && $betalingsbet!='Lb. Md' && $betalingsbet!='Netto') {
		$betalingsdiff=abs($ordresum+$ordremoms-$betalingsum);
		if ($pos_betaling && $betalingsdiff >= 0.01) {
			fwrite($log,__line__." Ordresum : $ordresum\n");
			fwrite($log,__line__." Ordremoms : $ordremoms\n");
			fwrite($log,__line__." Betalingssum : $betalingsum\n");
			$svar='Error in amount ('.$ordresum.'+'.$ordremoms.') vs. paid amount ('.$betalingsum.') : diff '.$betalingsdiff;
		}
	}
	if ($svar=='OK') {
/*
		if ($pos_betaling) { #20190123
			$qtxt="insert into pos_betalinger(ordre_id,betalingstype,amount,valuta,valutakurs)values('$saldi_id','$betalingstype','$betalingsum','DKK','100')";
			$qtxt=chk4utf8($qtxt);
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);
			fwrite($log,__line__." Ordre ID $saldi_id faktureret ($svar)\n");
		}
*/		
		$svar=bogfor($saldi_id,'on');
		if ($tidspkt) {	
			$qtxt="update ordrer set tidspkt='$tidspkt' where id='$saldi_id'";
			fwrite($log,__line__." $qtxt\n");
			db_modify($qtxt,__FILE__ . " linje " . __LINE__);	
		}
	} 
	if ($svar != 'OK') {
		fwrite($log,__line__." Svar : $svar\n");
		fclose($log);
		transaktion('rollback'); #20260805 CL/SZ close the outer transaction on failure too, not just success - otherwise db_transaktion_depth never returns to 0 and the next invoice call in this request won't reset $db_modify_fejl (SD-595, CodeRabbit)
		return($svar);
	}
	fclose ($log);
	transaktion ('commit');
	if ($db_modify_fejl) { #20260729 SZ a write failed inside the posting transaction; do not report success (SD-595)
		return "Database write failed while posting order $saldi_id";
	}
	shopSyncDrainQueue();
	return($saldi_id);
}

if(isset($_GET["updateBooking"])){
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) $data = array();
    $status = ifset($data, "status", "");
    $bookingId = (int)ifset($data, "id", 0);
    if($status != "approved"){
        if (!rejectBooking($bookingId)) {
            http_response_code(500);
            echo json_encode(["status" => "error", "message" => "The booking could not be deleted"]);
            exit;
        }
        echo json_encode(["status" => "deleted"]);
        exit;
    }else{
        $query = db_select("SELECT * FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__);
        $res = db_fetch_array($query);
        $orderId = $res ? (int)$res["order_id"] : 0;
        db_modify("UPDATE rentalperiod SET expiry_time = NULL WHERE id = $bookingId", __FILE__ . " linje " . __LINE__);
        fakturer_ordre($orderId, "email", 0);
        echo json_encode(["status" => "approved"]);
    }
}

if(isset($_GET["getOrder"])){
    $id = (int)$_GET["getOrder"];
    $query = db_select("SELECT * FROM rentalperiod WHERE id = $id", __FILE__ . " linje " . __LINE__);
    $res = db_fetch_array($query);
    $orderId = $res ? (int)$res["order_id"] : 0;
    $query = db_select("SELECT * FROM ordrer WHERE id = $orderId", __FILE__ . " linje " . __LINE__);
    $order = db_fetch_array($query);
    $query = db_select("SELECT * FROM ordrelinjer WHERE ordre_id = $orderId", __FILE__ . " linje " . __LINE__);
    $orderLines = [];
    while($row = db_fetch_array($query)){
        $orderLines[] = $row;
    }
    $order["orderLines"] = $orderLines;
    echo json_encode($order);
}

if(isset($_GET["getClosedDates"])){
    $query = db_select("SELECT * FROM rentalclosed", __FILE__ . " linje " . __LINE__);
    $i = 0;
    if(db_num_rows($query) <= 0){
        echo json_encode(["msg" => "Der er ingen lukkede dage", "success" => false]);
        exit();
    }
    while($res = db_fetch_array($query)){
        $closedDays[$i]["id"] = $res["id"];
        $closedDays[$i]["date"] = $res["day"];
        $i++;
    }
    echo json_encode($closedDays);
}

function CreateOrder($data){
    global $regnaar;
    $query = db_select("SELECT box1, box2, box3, box4, kodenr FROM grupper WHERE art = 'RA'", __FILE__ . " linje " . __LINE__);
    $currentYear = date('Y');
    $currentMonth = date('m');
    $momssats = 0;

    $query = db_select("SELECT gruppe FROM varer WHERE varenr = '" . db_escape_string((string)ifset($data, "sku", "")) . "'", __FILE__ . " linje " . __LINE__);
    $gruppe = db_fetch_array($query)["gruppe"];

    $q_vg = db_select("SELECT beskrivelse, kodenr, box4, box7 FROM grupper WHERE fiscal_year = " . (int)$regnaar . " AND art = 'VG' AND kodenr = " . (int)$gruppe, __FILE__ . " linje " . __LINE__);
    $r_vg = db_fetch_array($q_vg);

    if ($r_vg && is_array($r_vg)) {
        # Get momssats, checks if it is not momsfri
        if ($r_vg["box7"] != "on") {
            $q_konto = db_select("SELECT moms FROM kontoplan WHERE regnskabsaar = " . (int)$regnaar . " AND kontonr = " . (int)$r_vg['box4'], __FILE__ . " linje " . __LINE__);
            $konto_result = db_fetch_array($q_konto);
            $momstype = $konto_result ? $konto_result["moms"] : null;

            if ($momstype) {
                $momstype = trim($momstype, 'S');
                $q_moms = db_select("SELECT box2 FROM grupper WHERE fiscal_year = " . (int)$regnaar . " AND kode = 'S' AND kodenr = " . (int)$momstype . " AND art = 'SM'", __FILE__ . " linje " . __LINE__);
                $moms_result = db_fetch_array($q_moms);
                $momssats = $moms_result ? $moms_result["box2"] : 0;
            } else {
                $momssats = 0;
            }
        } else {
            $momssats = 0;
        }
    } else {
        // Handle the case where $r_vg is not an array
        error_log("Failed to fetch data for gruppe: $gruppe");
    }
    
    $query = db_select("SELECT * FROM rentalitems WHERE id = " . (int)$data["item_id"], __FILE__ . " linje " . __LINE__);
    $res = db_fetch_array($query);
    $query = db_select("SELECT invoice_date FROM rentalsettings", __FILE__ . " linje " . __LINE__);
    $invoiceDate = db_fetch_array($query)["invoice_date"];
    $product["product_id"] = $res["product_id"];
    $product["name"] = $res["item_name"];
    $query = db_select("SELECT * FROM varer WHERE id = " . (int)$product["product_id"], __FILE__ . " linje " . __LINE__);
    $res = db_fetch_array($query);
    $product["description"] = $res["beskrivelse"];
    $product["product_number"] = $res["varenr"];
    $product["disc_type"] = $res["m_type"];
    $product["unit"] = $res["enhed"];
    if($product["unit"] == "Dag"){
        $weeks = floor($data["days"]);
    }else{
        $weeks = floor($data["days"]/7);
    }
    if(strtolower($res["enhed"]) == "dag"){
        $paidWeeks = $data["days"];
    }else{
        $paidWeeks = number_format($data["days"]/7, 2);
    }
    $discountPeriods = array();
    $discountArray = array();
        
    if($res["m_antal"] != "" && $res["m_rabat"] != "" && $res["m_antal"] != "0" && $res["m_rabat"] != "0"){
    if(strpos($res["m_antal"], ";")){
        $discountPeriods = explode(";", $res["m_antal"]);
        $discountArray = explode(";", $res["m_rabat"]);
    }else{
        $discountPeriods[0] = $res["m_antal"];
        $discountArray[0] = $res["m_rabat"];
    }
    $i = -1;
    foreach($discountPeriods as $period){
        if($period <= $weeks){
            $i++;
        }
    }
    if($i > -1){
        if($product["disc_type"] == "percent"){
            if(strtolower($res["enhed"]) == "dag"){
                $discount = $discountArray[$i];
                $product["price"] = $res["salgspris"] * $data["days"];
                $discountAmount = ($product["price"] * $discount) / 100;
                $rabatart = "percent";
            }else{
                $discount = $discountArray[$i];
                $product["price"] = $res["salgspris"] * $paidWeeks;
                $discountAmount = ($product["price"] * $discount) / 100;
                $rabatart = "percent";
            }
        }else{
            if(strtolower($res["enhed"]) == "dag"){
                $discount = $discountArray[$i];
                $product["price"] = $res["salgspris"] * $data["days"];
                $discountAmount = $discount * $data["days"];
                $rabatart = "amount";
            }else{
                $discount = $discountArray[$i];
                $product["price"] = $res["salgspris"] * $paidWeeks;
                $discountAmount =  $discount * $paidWeeks;
                $rabatart = "amount";
            }
        }
    }else{
        if(strtolower($res["enhed"]) == "dag"){
            $product["price"] = $res["salgspris"] * $data["days"];
            $discountAmount = 0.00;
            $discount = 0.00;
            $rabatart = "";
        }else{
            $product["price"] = $res["salgspris"] * $paidWeeks;
            $discountAmount = 0.00;
            $discount = 0.00;
            $rabatart = "";
        }
    }
    }else{
        if(strtolower($res["enhed"]) == "dag"){
            $product["price"] = $res["salgspris"] * $data["days"];
            $discountAmount = 0.00;
            $discount = 0.00;
            $rabatart = "";
        }else{
            $product["price"] = $res["salgspris"] * $paidWeeks;
            $discountAmount = 0.00;
            $discount = 0.00;
            $rabatart = "";
        }
    }
    $sum = ($product["price"] - $discountAmount);
    $moms = ($product["price"] - $discountAmount) * 0.25;
    $incMoms = $sum + $moms;
    $basePrice = $res["salgspris"];
    
    
    $query = db_select("SELECT * FROM adresser WHERE id = " . (int)$data["cust_id"], __FILE__ . " linje " . __LINE__);
    $res2 = db_fetch_array($query);
    $customer["id"] = $res2["id"];
    $customer["name"] = $res2["firmanavn"];
    $customer["account_number"] = $res2["kontonr"];
    $customer["phone"] = $res2["tlf"];
    $customer["email"] = $res2["email"];
    $customer["address"] = $res2["addr1"];
    $customer["zip"] = $res2["postnr"];
    $customer["city"] = $res2["bynavn"];
    $customer["art"] = "DO";
    $customer["valuta"] = "DKK";
    $customer["payment_condition"] = "netto";
    $customer["payment_days"] = 1;
    $customer["konto_id"] = (int)$res2["id"];
    $enhed = $res["enhed"];
    if(strtolower($enhed) == "dag" && $data["days"] > 1){
        $enhed = "Dage";
    }elseif(strtoLower($enhed) == "uge" && $paidWeeks > 1){
        $enhed = "Uger";
    }
    $esc = array();
    foreach (array("name", "address", "zip", "city", "email", "account_number") as $key) {
        $esc[$key] = db_escape_string((string)$customer[$key]);
    }
    $date = date("Y-m-d");
    $ordrenr = get_next_order_number('DO');
    if($invoiceDate){
        $query = db_modify("INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, betalingsdage, kontonr, art, valuta, ordredate, fakturadate, levdate, ordrenr, sum, status, konto_id, momssats, nextfakt, moms, betalingsbet, udskriv_til) VALUES ('$esc[name]', '$esc[address]', '$esc[zip]', '$esc[city]', '$esc[email]', $customer[payment_days], '$esc[account_number]', '$customer[art]', '$customer[valuta]', '$date', '$data[fromDate]', '$data[fromDate]', $ordrenr, $sum, 1, $customer[konto_id], $momssats, '$data[toDate]', $moms, 'Kreditkort', 'email')", __FILE__ . " linje " . __LINE__);
    }else{
        $query = db_modify("INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, betalingsdage, kontonr, art, valuta, ordredate, levdate, ordrenr, sum, status, konto_id, momssats, nextfakt, moms, betalingsbet, udskriv_til) VALUES ('$esc[name]', '$esc[address]', '$esc[zip]', '$esc[city]', '$esc[email]', $customer[payment_days], '$esc[account_number]', '$customer[art]', '$customer[valuta]', '$date', '$data[fromDate]', $ordrenr, $sum, 1, $customer[konto_id], $momssats, '$data[toDate]', $moms, 'Kreditkort', 'email')", __FILE__ . " linje " . __LINE__);
    }
    $query = db_select("SELECT id FROM ordrer WHERE ordrenr = $ordrenr AND art LIKE 'D%'", __FILE__ . " linje " . __LINE__);
    $order_id = db_fetch_array($query)["id"];
    opret_ordrelinje($order_id, $product["product_id"], $product["product_number"], $paidWeeks, $product["description"], $basePrice, $discount, '100', 'D', '', '1', '', '', '', $rabatart, '0', '', '', '', '', __LINE__, 25);
    db_modify("INSERT INTO ordrelinjer (antal, posnr, pris, rabat, momssats, ordre_id, beskrivelse) VALUES (1, 2, 0, 0, 0, $order_id, '" . db_escape_string("Stand: " . $product["name"]) . "')", __FILE__ . " linje " . __LINE__);
    db_modify("INSERT INTO ordrelinjer (antal, posnr, pris, rabat, momssats, ordre_id, beskrivelse) VALUES (1, 3, 0, 0, 0, $order_id, 'Udlejning: Fra $data[fromDate] til $data[toDate]')", __FILE__ . " linje " . __LINE__);
    if($discountAmount > 0){
        // reduce decimal to 2 digits
        $discountAmount = number_format($discountAmount, 2);
        // change from . to ,
        $discountAmount = str_replace(".", ",", $discountAmount);
        db_modify("INSERT INTO ordrelinjer (antal, posnr, pris, rabat, momssats, ordre_id, beskrivelse) VALUES (1, 4, 0, 0, 0, $order_id, 'Rabat $discountAmount kr.')", __FILE__ . " linje " . __LINE__);
    }
    db_modify("UPDATE rentalperiod SET order_id = " . (int)$order_id . " WHERE id = " . (int)$data["booking_id"], __FILE__ . " linje " . __LINE__);
}
