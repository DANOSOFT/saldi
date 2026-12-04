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
// 20261029 CL/MMR SST-841: updateBooking approves and invoices only a payment the server confirms with Vibrant.
//                 It deletes only a pending booking whose payment never started, failed or was cancelled.
//                 The action is the named handler update_booking_payment() in includes/vibrantPayment.php.
// 20261130 CL/MMR SST-913: A booking's item line keeps the booking's own discount, also none, so the account's group discount no longer makes the paid header and the line differ.
// 20261130 CL/MMR SST-913: CreateOrder() rounds the header like momsupdat(): VAT on the net to whole øre, then the net to øre.
//                 The amount sent to Vibrant is then the invoiced amount.
// 20261203 CL/MMR SST-913: fakturer_ordre() posts the invoice only when it comes to the amount paid through the payment link (booking_invoice_matches_payment()).
//                 Otherwise the order stays open in Saldi for manual invoicing, and the booking answers invoice_failed.
// 20261203 CL/MMR SST-913 (Lui's pre-check on PR #971): CreateOrder() takes the VAT rate from the booked item (rentalitems.product_id), not from the request's sku.
// 20261203 CL/MMR SST-913 Codex round 10: the paid amount is the one stored with the payment binding, so an order changed after the link was made is not invoiced automatically.
// 20261203 CL/MMR SST-913: history for the change of 20261130: fakturer_ordre() counts an 'amount' discount as kroner per unit, as posting does.
// 20261203 CL/MMR SST-913: history for the change of 20261030: CreateOrder() passes its VAT rate on to opret_ordrelinje(), and the order's VAT follows that rate.
// 20261203 CL/MMR SST-913 Codex round 16: CreateOrder() passes its VAT rate to opret_ordrelinje() as an argument instead of through a global $momssats.
// 20261203 CL/MMR SST-913 Codex round 17: fakturer_ordre() reads each item line's quantity, price, discount, discount kind and VAT rate through ifset() into locals for its check and log line.
// 20261203 CL/MMR SST-913: CreateOrder() reads the booking price for the header through ifset().
// 20261203 CL/MMR SST-913 Codex round 19: CreateOrder()'s quantity-discount block is indented one level inside its condition (no behaviour change).
// 20261203 CL/MMR SST-913 Codex round 24: fakturer_ordre()'s header-vs-item-lines check is booking_header_matches_lines() (includes/vibrantPayment.php), which the payment link page runs too.
// 20261204 CL/MMR SST-913 Codex round 36: CreateOrder()'s opret_ordrelinje() call reads the item id, number and description through ifset().
// 20261204 CL/MMR SST-913 Codex round 36: the quantity-discount block SST-913 re-indented reads the item row, the request and the discount steps through ifset().
// 20261204 CL/MMR SST-913 Codex round 37: CreateOrder() reads the item's quantity-discount steps and discounts once through ifset() for the guard and the block.
// 20261204 CL/MMR SST-913 Codex round 42: fakturer_ordre() opens rest_api.log in the installation's temp/<db> (sharedFileOpen(), memory when it cannot be opened).
// 20261204 CL/MMR SST-913: CreateOrder() writes whatever the shared opret_ordrelinje() prints to the server log, so createBooking answers JSON only.
//


$header = "nix";
$bg = "nix";
include(__DIR__ . "/../includes/connect.php");
include(__DIR__ . "/../includes/std_func.php");
include_once(__DIR__ . "/../includes/publicTenantDb.php");
include_once(__DIR__ . "/../includes/vibrantPayment.php");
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

function fakturer_ordre($saldi_id,$udskriv_til,$pos_betaling) {
	global $db,$db_skriv_id,$regnaar;
	global $db_modify_fejl; #20260729 SZ (SD-595)
	global $webservice; #20260729 SZ was a local shadow, so db_modify() never saw webservice mode as active on write failure and exited hard instead of returning an error (SD-595)
	$brugernavn = "Booking";
	$webservice = 1;
	
	
	// the installation's temp/<db>, whatever the caller's working directory; memory when the log cannot be opened
	$log=sharedFileOpen(__DIR__ . "/../temp/$db/rest_api.log","a") ?: fopen('php://memory','a');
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
	// The header must match its item lines; the payment link page checks the same before a booking can be paid
	$svar=booking_header_matches_lines($saldi_id);
	fwrite($log,__line__." Header vs. item lines: $svar\n");
	if ($svar!='OK') {
		fclose($log);
		return($svar);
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
		// The customer paid the amount stored with the payment link's binding: post the invoice only for exactly that amount
		$svar=booking_invoice_matches_payment($saldi_id);
		fwrite($log,__line__." Invoice vs. paid amount: $svar\n");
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
    echo json_encode(update_booking_payment($db, is_array($data) ? $data : array(), function ($orderId) {
        return fakturer_ordre($orderId, "email", 0);
    }));
    exit;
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

    // The VAT rate comes from the booked item's own item group, never from the request's sku, so a caller cannot pick a VAT-free item's rate
    $query = db_select("SELECT varer.gruppe FROM rentalitems JOIN varer ON varer.id = rentalitems.product_id WHERE rentalitems.id = " . (int)ifset($data, "item_id", 0), __FILE__ . " linje " . __LINE__);
    $gruppe = ifset(db_fetch_array($query), "gruppe", 0);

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
        
    // the item's quantity-discount steps (varer.m_antal) and discounts (varer.m_rabat), read once
    $quantitySteps = (string)ifset($res, "m_antal", "");
    $quantityDiscounts = (string)ifset($res, "m_rabat", "");
    if($quantitySteps != "" && $quantityDiscounts != "" && $quantitySteps != "0" && $quantityDiscounts != "0"){
        if(strpos($quantitySteps, ";")){
            $discountPeriods = explode(";", $quantitySteps);
            $discountArray = explode(";", $quantityDiscounts);
        }else{
            $discountPeriods[0] = $quantitySteps;
            $discountArray[0] = $quantityDiscounts;
        }
        $i = -1;
        foreach($discountPeriods as $period){
            if($period <= $weeks){
                $i++;
            }
        }
        if($i > -1){
            if(ifset($product, "disc_type") == "percent"){
                if(strtolower(ifset($res, "enhed")) == "dag"){
                    $discount = ifset($discountArray, $i);
                    $product["price"] = ifset($res, "salgspris") * ifset($data, "days");
                    $discountAmount = (ifset($product, "price") * $discount) / 100;
                    $rabatart = "percent";
                }else{
                    $discount = ifset($discountArray, $i);
                    $product["price"] = ifset($res, "salgspris") * $paidWeeks;
                    $discountAmount = (ifset($product, "price") * $discount) / 100;
                    $rabatart = "percent";
                }
            }else{
                if(strtolower(ifset($res, "enhed")) == "dag"){
                    $discount = ifset($discountArray, $i);
                    $product["price"] = ifset($res, "salgspris") * ifset($data, "days");
                    $discountAmount = $discount * ifset($data, "days");
                    $rabatart = "amount";
                }else{
                    $discount = ifset($discountArray, $i);
                    $product["price"] = ifset($res, "salgspris") * $paidWeeks;
                    $discountAmount =  $discount * $paidWeeks;
                    $rabatart = "amount";
                }
            }
        }else{
            if(strtolower(ifset($res, "enhed")) == "dag"){
                $product["price"] = ifset($res, "salgspris") * ifset($data, "days");
                $discountAmount = 0.00;
                $discount = 0.00;
                $rabatart = "";
            }else{
                $product["price"] = ifset($res, "salgspris") * $paidWeeks;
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
    // The header holds what momsupdat() (includes/ordrefunc.php) posts: the net to 3 decimals, the VAT on that net rounded
    // to whole øre, and then the net rounded to øre. vibrantPaymentLink.php charges sum + moms, so payment and invoice match.
    $net = afrund(ifset($product, "price", 0) - $discountAmount, 3);
    $moms = afrund($net / 100 * $momssats, 2);
    $sum = afrund($net, 2);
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
    // The customer pays the order header (sum + moms) through Vibrant, so the item line must carry the booking's own discount.
    // $kopi = '1' makes opret_ordrelinje() keep $discount/$rabatart as given, also 0, instead of the account's group discount (rabat table).
    // opret_ordrelinje() is the shared order-line code and can print PHP warnings; createBooking answers JSON, so whatever
    // it prints goes to the server log instead of the answer
    ob_start();
    opret_ordrelinje($order_id, ifset($product, "product_id"), ifset($product, "product_number"), $paidWeeks, ifset($product, "description"), $basePrice, $discount, '100', 'D', '', '1', '', '', '', $rabatart, '1', '', '', '', '', __LINE__, $momssats); // the order's VAT rate, passed explicitly
    $printed = trim((string)ob_get_clean());
    if ($printed !== '') {
        error_log("CreateOrder: opret_ordrelinje() for order $order_id printed: " . strip_tags($printed));
    }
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
