<?php #topkode_start
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---------debitor/formularprint-----ver 5.1.1---2026-12-17------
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
// 
// 17012013 Oprydning i forb. med fejlsøgning i ret_genfakt.php
// 08042014 Ændret returside til ordre.php
// 20150106 Indsat "returside"
// 20170505 Ved $udskriv_til=='ingen' returneres uden udskrift.
// 20260102 LOE Added department support for background files
// 20260309 PHR Fixed error in $returside after printing
// 20260309 PHR Fixed another error in $returside after printing
// 20260909 Sawaneh SST-759: POST email_fix_from applies the recipient suggestion from send_mails() after explicit acceptance
// 20260909 Sawaneh JOB-124: accept returside from GET as well as POST.
// 20260916 Sawaneh Declared $permission_key (roles & permissions, phase 3)
// 20260917 CL/Sawaneh JOB-124: honour the popup=1 request flag when closing after a print.
// 20260928 CL/NTR Use ifset() instead of if_isset($_GET[...]) for lev_nr/udskriv_til/locat/formular
//                  to stop undefined array key warnings when those params are absent.
// 20261109 CL/SZ SST-926: with kvittering=genfakt, tell the re-invoicing receipt in the opener how many invoices were actually e-mailed,
//                 also when an SMTP error stops the page.
// 20261217 CL/SZ MB-147: the receipt counts the invoices that weren't mailed as printed, also when others were mailed.


session_start();
$s_id=session_id();

include("../includes/connect.php");
$permission_key = 'debitor.ordre';
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/formfunk.php");
include("../includes/var2str.php");
/**
 * Find the appropriate background PDF file for a given background, document type and department.
 *   
 *
 * @param string $background  The desired background (e.g., 'Dansk', 'Product_background', 'All')
 * @param string $file_type The document type ('bg', 'ordrer_bg', 'faktura_bg', 'tilbud_bg')
 * @param int    $department Department ID (0 = All)
 * @return string|null Full path to the PDF file, or null if not found
 */
function find_background_file($background, $file_type, $department) {
    global $db_id;
    
    $base_dir = "../logolib/$db_id/";
    $dept_dir = ($department > 0) ? "../logolib/$db_id/$department/" : $base_dir;
    
    $is_default = in_array(strtolower($background), ['dansk', 'danish', 'all', '']);
    $lang_suffix = $is_default ? '' : '_' . strtolower($background);

    // Department + language-specific
    if ($department > 0 && !$is_default) {
        $path = $dept_dir . $file_type . $lang_suffix . ".pdf";
        if (file_exists($path)) return $path;
    }

    //  Department + no suffix (covers Dansk and All)
    if ($department > 0) {
        $path = $dept_dir . $file_type . ".pdf";
        if (file_exists($path)) return $path;
    }

    //  Base + language-specific
    if (!$is_default) {
        $path = $base_dir . $file_type . $lang_suffix . ".pdf";
        if (file_exists($path)) return $path;
    }

    //  Base + no suffix (final fallback)
    $path = $base_dir . $file_type . ".pdf";
    if (file_exists($path)) return $path;

    // Generic bg.pdf fallback
    if ($file_type !== 'bg') {
        $path = $base_dir . "bg.pdf";
        if (file_exists($path)) return $path;
    }

    return null;
}
// 20260909 Sawaneh SST-759: the user accepted the suggested recipient correction shown by
// send_mails(); the suggestion is re-derived server-side from the rejected address.
if (isset($_POST['email_fix_from']) && isset($_POST['id'])) {
    $id = (int)$_POST['id'];
    $formular = (int)if_isset($_POST['formular']);
    if ($rettigheder && substr($rettigheder, 5, 1) < '1') {
        print tekstboks(findtekst('5221|Du har ikke rettigheder til at ændre ordrens e-mailadresse', $sprog_id));
        exit;
    }
    include_once(__DIR__ . "/../includes/formFuncIncludes/emailLookalike.php");
    $newEmail = emailLookalikeApply($id, $_POST['email_fix_from']);
    if ($newEmail === '') {
        print "<script type='text/javascript'>alert(" . json_encode(findtekst('5216|Ordrens e-mailadresse er ændret siden - kontrollér og send igen', $sprog_id), JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG) . ");</script>";
        print "<meta http-equiv=\"refresh\" content=\"0;URL=ordre.php?id=$id\">";
        exit;
    }
    print findtekst('5220|E-mailadressen på ordren er rettet til', $sprog_id) . " " . htmlspecialchars($newEmail, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "<br>";
    print "<meta http-equiv=\"refresh\" content=\"1;URL=formularprint.php?id=$id&formular=$formular&udskriv_til=email\">";
    exit;
}
$returside = ifset($_POST, 'returside');
if (!$returside) {
    $returside = nav_sanitize_returside(ifset($_GET, 'returside'));
}
// A popup print window closes through luk.php; udskriftsvalg.php forwards the
// popup=1 request flag so this does not depend on the popup preference alone.
$isPopupRequest = nav_popup_query($_GET, $_POST) !== '';
$sag_id = 0;
$sag_q = '';
if (isset($_GET['id']) && $_GET['id']){
    $id = if_isset($_GET['id']);
    
    $formular = ifset($_GET, 'formular');
    $lev_nr = ifset($_GET, 'lev_nr');
    $udskriv_til = ifset($_GET, 'udskriv_til');
    $locat = ifset($_GET, 'locat');
    
    // Get order's background, department, and scaffolding context
    $r = db_fetch_array(db_select("SELECT sprog, afd FROM ordrer WHERE id='$id'", __FILE__ . " linje " . __LINE__));
    $sprog = isset($r['sprog']) ? $r['sprog'] : 'Dansk';
    $order_department = isset($r['afd']) ? (int)$r['afd'] : 0;
    $r_sag = $id ? db_fetch_array(db_select("select sag_id from ordrer where id='" . db_escape_string($id) . "'", __FILE__ . " linje " . __LINE__)) : null;
    $sag_id = ($r_sag && !empty($r_sag['sag_id']) && (int)$r_sag['sag_id'] > 0) ? (int)$r_sag['sag_id'] : 0;
    $sag_q = $sag_id ? "&sag_id=$sag_id" : "";
   
    // Allow department override via GET parameter (e.g., for testing or admin)
    $department = isset($_GET['department']) ? (int)$_GET['department'] : $order_department;
    
    // Map form type to background file type
    $file_type = 'bg'; // default for all forms
    if ($formular == 'ordre') {
        $file_type = 'ordrer_bg';
    } elseif ($formular == 'faktura') {
        $file_type = 'faktura_bg';
    } elseif ($formular == 'tilbud') { 
        $file_type = 'tilbud_bg';
    }
    
    // Find the appropriate background file using the new fallback logic
    $background_file = find_background_file($sprog, $file_type, $department);
    
    // The re-invoicing receipt (genfakturer.php) waits for this report. It runs at shutdown so that it is
    // also sent when send_mails() stops the page with exit on an SMTP error; complete is false then.
    if (ifset($_GET, 'kvittering') == 'genfakt') {
        register_shutdown_function(function () {
            global $svar, $mailSentCount, $nomailantal;
            $complete = (isset($svar) && $svar == 'OK');
            // MB-147: the invoices that weren't mailed are printed, also when others in the batch were mailed.
            $printed = $complete ? (int)$nomailantal : 0;
            $message = json_encode(array('type' => 'saldi-genfakt-print', 'mails' => (int)$mailSentCount, 'prints' => $printed, 'complete' => $complete));
            print "<script type='text/javascript'>if (window.opener) { window.opener.postMessage($message, window.location.origin); }</script>";
        });
    }
    if ($udskriv_til == 'ingen') {
        $svar = 'OK';
    } else {
        // Pass the found background file path to formularprint
        $svar = formularprint($id, $formular, $lev_nr, $charset, $udskriv_til, $background_file);
    }
    
    if ($svar && $svar != 'OK') {
        print "<BODY onLoad=\"javascript:alert('$svar')\">";
        if ($returside) {
            print "<meta http-equiv=\"refresh\" content=\"1;URL=$returside\">";
            exit;
        }
        print "<meta http-equiv=\"refresh\" content=\"0;URL=../debitor/ordre.php?id=$id$sag_q\">";
        exit;
    }
}

// Redirect after printing

if ($returside) {
    if (strpos($returside,'?')) $url = "$returside&locat=$locat"; # 20260309
    else $url = "$returside?locat=$locat";
    if ($sag_id && strpos($url, 'sag_id=') === false && (strpos($url, 'ordre.php') !== false || strpos($url, 'ordreliste.php') !== false)) {
        $url .= "&sag_id=$sag_id";
    }
    print "<meta http-equiv=\"refresh\" content=\"1;URL=$url\">";
} elseif ($isPopupRequest || $popup) {
    print "<meta http-equiv=\"refresh\" content=\"1;URL=../includes/luk.php\">";
    exit;
} elseif (is_numeric($id) && $id > 1) {
    print "<meta http-equiv=\"refresh\" content=\"1;URL=ordre.php?id=$id$sag_q\">";
    exit;
} else {
echo __file__." ".__line__."<br>";
    print "<meta http-equiv=\"refresh\" content=\"1;URL=ordreliste.php\">";
}
