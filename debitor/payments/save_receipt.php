<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- payments/save_receipt.php --- ver 5.1.1 --- 2026.12.14 ---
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
// 20240227 PHR Added include print_receipt
// 20260720 NTR Recreate temp/$db if missing (cleared daily) before saving receipt
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261103 CL/ASR QA: $permission_key is 'pos.kasse|debitor.ordre', so a till user (pos.kasse) can pay by terminal once enforcement is 'deny'.
//
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261214 CL/MMR SST-1142 A receipt that cannot be written (folder or file) is answered with HTTP 500 instead of 200.
//                 The terminal pages then know the card receipt is missing, and the receipt data is printed back only after a saved receipt.
//                 A write counts only when the whole file is written, and only this endpoint's output buffers are dropped on a failure.
//                 The buffer starts before the includes, so the page frame online.php prints is dropped with the rest on a failure.
ob_start(); // all the endpoint prints, online.php's page frame too, so save_receipt_failed() can answer 500 with only its message
$save_receipt_ob_level = ob_get_level();

@session_start();
$s_id = session_id();

global $db;

include ("../../includes/connect.php");
$permission_key = 'pos.kasse|debitor.ordre'; // the till (pos.kasse) and the order page both pay by terminal
include ("../../includes/online.php");
include ("../../includes/std_func.php");
include ("../../includes/stdFunc/dkDecimal.php");
include ("../../includes/stdFunc/usDecimal.php");

$json = json_decode(file_get_contents('php://input'), true);
$data = $json["data"];
$id = $json["id"];
$type = $json["type"];
$kasse = isset($json["kasse"]) ? $json["kasse"] : null;
$terminal_id = isset($json["terminal_id"]) ? $json["terminal_id"] : null;

$directory = "../../temp/$db";

/**
 * Answer that the receipt could not be saved, note it in the server's error log, and stop.
 *
 * @param string $why What could not be written.
 *
 * @return void
 */
function save_receipt_failed($why) {
	error_log('save_receipt.php: ' . $why);
	global $save_receipt_ob_level;
	// A warning printed by the failed write must not send the 200 headers first; only this endpoint's buffers are dropped
	while (ob_get_level() >= $save_receipt_ob_level && ob_get_level() > 0) {
		ob_end_clean();
	}
	http_response_code(500);
	print 'Receipt could not be saved';
	exit;
}

// temp/$db is cleared daily, so recreate it if it is missing before writing
if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
	save_receipt_failed("could not create $directory");
}

// Set the initial filename
$filename = "$directory/receipt_$id.txt";

// Check if the file already exists
$counter = 1;
while (file_exists($filename)) {
    // If the file exists, increment the counter and try again
    $filename = "$directory/receipt_$id-$counter.txt";
    $counter++;
}

$receipt_json = json_encode($data);
if ($receipt_json === false) {
	save_receipt_failed('could not encode the terminal answer as JSON');
}
if (file_put_contents($filename, $receipt_json) !== strlen($receipt_json)) {
	save_receipt_failed("could not write $filename");
}

// For flatpay transactions, also save a copy with terminal_id filename
if (($type == 'flatpay' || $type == 'move3500') && $terminal_id) {
    $terminal_filename = "$directory/terminal_$id.txt";
    
    // Check if the terminal file already exists
    $terminal_counter = 1;
    while (file_exists($terminal_filename)) {
        // If the file exists, increment the counter and try again
        $terminal_filename = "$directory/terminal_$terminal_id-$terminal_counter.txt";
        $terminal_counter++;
    }
    
    if (file_put_contents($terminal_filename, $receipt_json) !== strlen($receipt_json)) {
        save_receipt_failed("could not write $terminal_filename");
    }
}
$print_receipt = 1;
if ($print_receipt) include_once("print_receipt.php");

echo "<pre>";
print_r($data);
echo "</pre>";
