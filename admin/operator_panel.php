<?php
// 20261124 CDX/NTR Use shared database compatibility helpers and the operator-panel structure include.
// 20261126 CL/ASR An account without a single plan shows what the billing ledger's recurring orders have instead (an older product, several plans or no order), in the list and on the overview tab.
ob_start();
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- admin/operator_panel.php --- ver 5.1.1 --- 2026-12-11 ---
// 20261012 CL/ASR Operator copy of admin/admin_panel.php for Saldi staff only (vr_require_operator). The original page is
//                  unchanged for bookkeepers and everyone else; this copy carries the operator panel's changes.
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// Admin Panel - Comprehensive admin page for managing customer accounts,
// feature licenses, usage stats, and account settings.
// 20261012 CL/ASR Post/Redirect/Get after every action (vr_prg): the card and lists are always drawn from fresh data.
// 20261012 CL/ASR Tabs "Nye kunder" (trial, days left) and "Overskredet prøveperiode" (follow-up), inc_proeve.php.
// 20261012 CL/ASR Specialtilpasninger (inc_special.php): Abonnement tab, Oversigt note, header link, list marker.
// 20261012 CL/ASR Tab "Egne installationer" (self-hosted customers with a support agreement), inc_installationer.php.
// 20261012 CL/ASR Merged with "Regnskaber" for operators: one sidebar entry; master@ssl3 open-warning and "Genberegn nu"
//                  ported from vis_regnskaber.php.
// 20261011 CL/ASR Purchase proposals with customer approval link (inc_forslag.php, godkend.php) on the Abonnement tab;
//                  create users in the customer ledger from the Brugere tab (ajax user_action=create).
// 20261010 CL/ASR Rebuilt as Saldi's own administration panel in the new shell (admin/vr_ui.php): customer list with
//                  tabs (Normale kunder / Bogholdere/revisorer / Koncernregnskaber / Alle), customer card with
//                  Oversigt, Abonnement (includes/entitlements.php, replaces the three licence flags), Brugere,
//                  Betalinger (Saldi API, unchanged), Indstillinger, Bogholdere and Log. Operators only.
//                  Backend (API helpers, POST actions, ajax endpoints) kept as before; license_features bulk
//                  update stays reachable under Indstillinger until the entitlement layer replaces it (E0).
// 20261029 CL/ASR regnskab.lukkes_kommentar is added by the update chain, not at request time.
//                  Trailing whitespace removed from the lines this panel adds.
// 20261109 CL/ASR The Brugere tab's "Nulstil tabeller" and "Slet bruger" buttons pass only the user id; the name for the confirm text and the note is looked up in USERS, so a user name with an apostrophe can neither break the buttons nor run as script.
//                 Missing GET/POST keys (regnskab_id, sort, dir, action, user_action) no longer raise undefined-key warnings.
//                 The catalogue seed (ent_tables_ensure()) runs after the staff check, not before it.
//                 The Oversigt tab lists the open requests to Saldi from the accountant panel (payer change, cancellation, archiving) with "Markér som håndteret" and "Afvis", logged for the firm (review #960).
//                 A rejected payer request gives the payment back to the customer; until now nothing outside the accountant panel read these requests.
//                 Requests from a firm whose link has ended are closed as cancelled before the list is drawn, and the hint for a cancellation points to Indstillinger › Status og livscyklus.
//                 Enter in the note field submits nothing, as the form's first submit button is a disabled, hidden one; a decision always needs a click.
//                 A cancellation or archiving from a firm whose link has ended stays on the list only when the firm ended that link itself; Saldi's unlink, move and firm closure still close the firm's requests.
//                 Such a row says that the firm no longer has access to the account and whether the firm is closed in Saldi, and asks Saldi to confirm the request with the customer before carrying it out.
// 20261116 CL/ASR Unlinking a bookkeeper on the customer card also takes the account out of the adgang_til list of the partner's users (partner_revoke_legacy()), so «… har ikke længere adgang» holds for the account list and aaben_regnskab.php too (review #785).
//                 A user who still reaches every account through admin or '*' is named in the message.
//                 The Betalinger tab finds the billing customer by an exact match (bill_key(), bill_fetch()).
// 20261116 CL/ASR MySQL/MariaDB masters are supported too (review #785, SirRolin). The numeric sort columns cast through CAST(… AS SIGNED) there, the search uses like (ilike on PostgreSQL through db_select()), and boolean columns are read through db_bool().
//                 The Brugere tab writes twofactor as true/false, which MySQL/MariaDB accepts for its tinyint column, and the ledger's database is selected after db_connect() (db_connect_database()).
//                 The legacy licence flags are only read and written where the install has a license_features table.
// 20261211 CDX/NTR Resolve the accountant panel includes relative to this file.

@session_start();
$s_id = session_id();

$modulnr = 104; // Admin module
$css = "../css/standard.css";
$title = "Admin Panel";

include("../includes/connect.php");
include("../includes/online.php");
include("../includes/std_func.php");
include("../includes/topline_settings.php");
include("../includes/partnerScope.php");
include(__DIR__ . '/../includes/partnerPanel.php'); # 20261109 CL/ASR requests from the accountant panel (bp_saldi_requests(), bp_request_settle())
include("../includes/entitlements.php");
include("vr_ui.php");
include("inc_abonnement.php");
include("inc_forbrug.php");
include("inc_betalinger.php");
include("inc_lifecycle.php");
include("inc_forslag.php");
include("inc_installationer.php");
include("inc_special.php");
include("inc_proeve.php");
partner_tables_ensure();


include("../includes/saldiBillingApi.php");
// Security check
if ($db != $sqdb) {
    print "<BODY onLoad=\"javascript:alert('Hmm du har vist ikke noget at gøre her!')\">";
    print "<meta http-equiv=\"refresh\" content=\"1;URL=../index/logud.php\">";
    exit;
}

$vr_me = partner_current_user();
vr_require_operator(); # Saldi staff only; everyone else keeps the existing pages
ent_tables_ensure(); # catalogue rows on first use, after the staff check

// Available features for license management
$available_features = array(
    'booking' => 'Booking / Udlejning',
    'lager'   => 'Lager (Varer)',
    'kreditor' => 'Kreditor'
);

$message = '';
$message_type = 'success';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // --- License bulk update ---
    if ($action === 'bulk_update' && db_table_exists('license_features')) { # legacy flags: not every install has the table
        $regnskab_id = (int)$_POST['regnskab_id'];

        foreach ($available_features as $feature_key => $feature_name) {
            $enabled = isset($_POST['feature_' . $feature_key]) ? 'true' : 'false';
            $expires_at = $_POST['expires_' . $feature_key] ? "'" . db_escape_string($_POST['expires_' . $feature_key]) . "'" : 'NULL';

            $qtxt = "SELECT id FROM license_features WHERE regnskab_id = $regnskab_id AND feature_key = '$feature_key'";
            $existing = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

            if ($existing) {
                $qtxt = "UPDATE license_features SET enabled = $enabled, expires_at = $expires_at, updated_at = NOW()
                         WHERE regnskab_id = $regnskab_id AND feature_key = '$feature_key'";
            } else {
                $qtxt = "INSERT INTO license_features (regnskab_id, feature_key, enabled, expires_at)
                         VALUES ($regnskab_id, '$feature_key', $enabled, $expires_at)";
            }
            db_modify($qtxt, __FILE__ . " linje " . __LINE__);
        }

        $message = "Licenser opdateret!";
        partner_log('license.updated', $regnskab_id, null, 'license_features via adminpanel');
    }

    // --- Account settings update ---
    if ($action === 'update_settings') {
        $regnskab_id = (int)$_POST['regnskab_id'];
        $brugerantal = (int)$_POST['brugerantal'];
        $posteringer = (int)$_POST['posteringer'];
        $lukket = isset($_POST['lukket']) ? 'on' : '';
        $betalt_til = $_POST['betalt_til'] ? "'" . db_escape_string($_POST['betalt_til']) . "'" : "'2099-12-31'";
        $logintekst = db_escape_string(if_isset($_POST['logintekst'], ''));
        $lukkes_post = trim(if_isset($_POST['lukkes'], ''));
        $lukkes_sql = ($lukkes_post && $lukkes_post !== '') ? "'" . db_escape_string($lukkes_post) . "'" : "NULL";
        $lukkes_kommentar = db_escape_string(if_isset($_POST['lukkes_kommentar'], ''));

        $qtxt = "UPDATE regnskab SET brugerantal='$brugerantal', posteringer='$posteringer', lukket='$lukket',
                 betalt_til=$betalt_til, logintekst='$logintekst',
                 lukkes=$lukkes_sql, lukkes_kommentar='$lukkes_kommentar' WHERE id = $regnskab_id";
        db_modify($qtxt, __FILE__ . " linje " . __LINE__);

        $message = "Indstillinger opdateret!";
        partner_log('ledger.settings_updated', $regnskab_id, null, "brugerantal=$brugerantal posteringer=$posteringer lukket='$lukket' betalt_til=$betalt_til lukkes=$lukkes_sql");
    }
}

// Handle AJAX License toggle
if (isset($_GET['ajax_license_toggle']) && $_SERVER['REQUEST_METHOD'] === 'POST' && db_table_exists('license_features')) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    $reg_id = (int)($input['regnskab_id'] ?? 0);
    $feature = if_isset($input['feature_key'], '');

    if (!$reg_id || !$feature) {
        echo json_encode(['error' => 'Mangler parametre']);
        exit;
    }

    $qtxt = "SELECT id, enabled FROM license_features WHERE regnskab_id = $reg_id AND feature_key = '" . db_escape_string($feature) . "'";
    $existing = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

    if ($existing) {
        $is_on = ($existing['enabled'] && $existing['enabled'] != 'f' && $existing['enabled'] != '0');
        $new_state = $is_on ? 'false' : 'true';
        $qtxt = "UPDATE license_features SET enabled = $new_state, updated_at = NOW() WHERE id = " . $existing['id'];
        db_modify($qtxt, __FILE__ . " linje " . __LINE__);
        echo json_encode(['success' => true, 'new_state' => $new_state === 'true']);
    } else {
        $qtxt = "INSERT INTO license_features (regnskab_id, feature_key, enabled) VALUES ($reg_id, '" . db_escape_string($feature) . "', false)";
        db_modify($qtxt, __FILE__ . " linje " . __LINE__);
        echo json_encode(['success' => true, 'new_state' => false]);
    }
    exit;
}

// Handle AJAX Invoice fetch
if (isset($_GET['ajax_invoice_id'])) {
    while (ob_get_level()) { ob_end_clean(); } // Clean ANY previous output (notices etc)
    header('Content-Type: application/json');
    $invoice_id = (int)$_GET['ajax_invoice_id'];
    $token = get_saldi_api_token();
    if (!$token) {
        echo json_encode(['error' => 'Kunne ikke logge ind på Saldi API']);
        exit;
    }

    // Fetch single invoice by passing 'id' as param
    $invoice_details = fetch_saldi_api('/debitor/invoices/index.php', $token, ['id' => $invoice_id]);

    if ($invoice_details === null) {
        echo json_encode(['error' => 'Invoice not fundet fra API']);
        exit;
    }

    echo json_encode(['invoice' => $invoice_details]);
    exit;
}

// Handle AJAX User operations
if (isset($_GET['ajax_users']) && isset($_GET['regnskab_id'])) {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json');
    $reg_id = (int)$_GET['regnskab_id'];

    // Get client DB name
    $qtxt = "SELECT db FROM regnskab WHERE id = $reg_id";
    $reg_row = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
    if (!$reg_row || !$reg_row['db']) {
        echo json_encode(['error' => 'Regnskab ikke fundet']);
        exit;
    }
    $client_db = $reg_row['db'];
    $client_conn = db_connect_database($client_db, __FILE__ . " linje " . __LINE__);
    if (!$client_conn) {
        echo json_encode(['error' => 'Kunne ikke forbinde til klient-database: ' . $client_db]);
        exit;
    }

    $user_action = $_GET['user_action'] ?? 'list';

    if ($user_action === 'list') {
        $users = [];
        $hasRev = (bool)db_fetch_array(db_select("select 1 from information_schema.columns where table_name = 'brugere' and column_name = 'revisor'", __FILE__ . " linje " . __LINE__));
        $q = db_select("SELECT id, brugernavn, rettigheder, ansat_id, ip_address, tlf, email, twofactor".($hasRev ? ", revisor" : "")." FROM brugere ORDER BY brugernavn", __FILE__ . " linje " . __LINE__);
        while ($r = db_fetch_array($q)) {
            $r['twofactor'] = ($r['twofactor'] === 't' || $r['twofactor'] === true || $r['twofactor'] === '1') ? true : false;
            $r['revisor'] = $hasRev && db_bool($r['revisor']); # counted apart, as on the tab
            $users[] = $r;
        }
        // Reconnect master
        include("../includes/connect.php");
        echo json_encode(['users' => $users]);
        exit;
    }

    if ($user_action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') { // 20261011 CL/ASR create a user in the customer db
        $input = json_decode(file_get_contents('php://input'), true);
        $un = trim((string)($input['brugernavn'] ?? '')); $pw = (string)($input['password'] ?? ''); $role = (($input['role'] ?? 'all') === 'readonly') ? 'readonly' : 'all';
        $fail = function($m) { include("../includes/connect.php"); echo json_encode(['error' => $m]); exit; };
        if ($un === '' || strlen($pw) < 6) $fail('Brugernavn og adgangskode (min. 6 tegn) er påkrævet');
        if (db_fetch_array(db_select("SELECT id FROM brugere WHERE brugernavn = '" . db_escape_string($un) . "'", __FILE__ . " linje " . __LINE__))) $fail('Brugernavnet findes allerede i regnskabet');
        $rights = str_repeat($role === 'readonly' ? '2' : '1', 21);
        $ry = db_fetch_array(db_select("SELECT max(kodenr) as k FROM grupper WHERE art = 'RA'", __FILE__ . " linje " . __LINE__)); $regnaar = ($ry && $ry['k']) ? (int)$ry['k'] : 1;
        db_modify("INSERT INTO brugere (brugernavn, kode, rettigheder, regnskabsaar, email, tlf) VALUES ('" . db_escape_string($un) . "', '', '$rights', '$regnaar', '" . db_escape_string(trim((string)($input['email'] ?? ''))) . "', '" . db_escape_string(trim((string)($input['tlf'] ?? ''))) . "')", __FILE__ . " linje " . __LINE__);
        $nr = db_fetch_array(db_select("SELECT id FROM brugere WHERE brugernavn = '" . db_escape_string($un) . "' ORDER BY id DESC LIMIT 1", __FILE__ . " linje " . __LINE__)); $nid = (int)$nr['id'];
        db_modify("UPDATE brugere SET kode = '" . db_escape_string(saldikrypt($nid, $pw)) . "' WHERE id = $nid", __FILE__ . " linje " . __LINE__);
        include("../includes/connect.php");
        partner_log('ledger.user_created', $reg_id, null, "$un ($role)");
        echo json_encode(['success' => true, 'id' => $nid]);
        exit;
    }
    if ($user_action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $user_id = (int)($input['user_id'] ?? 0);
        if (!$user_id) { echo json_encode(['error' => 'Mangler bruger-ID']); exit; }

        $sets = [];
        if (isset($input['password']) && $input['password'] !== '' && strpos($input['password'], '****') === false) {
            $encrypted = saldikrypt($user_id, $input['password']);
            $sets[] = "kode='" . db_escape_string($encrypted) . "'";
        }
        if (isset($input['email'])) {
            $sets[] = "email='" . db_escape_string(trim($input['email'])) . "'";
        }
        if (isset($input['tlf'])) {
            $sets[] = "tlf='" . db_escape_string(trim($input['tlf'])) . "'";
        }
        if (isset($input['twofactor'])) {
            $sets[] = 'twofactor=' . ($input['twofactor'] ? 'true' : 'false'); # a boolean literal both databases take (MySQL/MariaDB refuses 't'/'f' in a tinyint)
        }
        if (isset($input['ip_address'])) {
            $sets[] = "ip_address='" . db_escape_string(trim($input['ip_address'])) . "'";
        }

        if (count($sets) > 0) {
            $qtxt = "UPDATE brugere SET " . implode(', ', $sets) . " WHERE id = $user_id";
            db_modify($qtxt, __FILE__ . " linje " . __LINE__);
        }
        // Reconnect master
        include("../includes/connect.php");
        partner_log('ledger.user_updated', $reg_id, null, "bruger $user_id: ".implode(', ', array_map(function($x) { return preg_replace("/=.*/", '', $x); }, $sets))); // 20261012 CL/ASR fields only, never values
        echo json_encode(['success' => true]);
        exit;
    }

    if ($user_action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $user_id = (int)($input['user_id'] ?? 0);
        if (!$user_id) { echo json_encode(['error' => 'Mangler bruger-ID']); exit; }

        // Check if user has ansat_id, close the employee
        $r = db_fetch_array(db_select("SELECT ansat_id FROM brugere WHERE id = $user_id", __FILE__ . " linje " . __LINE__));
        if ($r && $r['ansat_id']) {
            db_modify("UPDATE ansatte SET lukket='on', slutdate='" . date('Y-m-d') . "' WHERE id = " . (int)$r['ansat_id'], __FILE__ . " linje " . __LINE__);
        }
        $vr_un = db_fetch_array(db_select("SELECT brugernavn FROM brugere WHERE id = $user_id", __FILE__ . " linje " . __LINE__));
        db_modify("DELETE FROM brugere WHERE id = $user_id", __FILE__ . " linje " . __LINE__);

        // Reconnect master
        include("../includes/connect.php");
        partner_log('ledger.user_deleted', $reg_id, null, ($vr_un ? $vr_un['brugernavn'] : 'ukendt')." (id $user_id)"); // 20261012 CL/ASR
        echo json_encode(['success' => true]);
        exit;
    }

    if ($user_action === 'clear_datatables' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $user_id = (int)($input['user_id'] ?? 0);
        if (!$user_id) { echo json_encode(['error' => 'Mangler bruger-ID']); exit; }

        db_modify("DELETE FROM datatables WHERE user_id = $user_id", __FILE__ . " linje " . __LINE__);

        // Reconnect master
        include("../includes/connect.php");
        partner_log('ledger.user_tables_reset', $reg_id, null, "bruger $user_id"); // 20261012 CL/ASR
        echo json_encode(['success' => true]);
        exit;
    }

    echo json_encode(['error' => 'Ukendt handling']);
    exit;
}


// ============================================================
// VIEW
// ============================================================
$filter_regnskab = (int)($_GET['regnskab_id'] ?? 0);
// 20261012 CL/ASR self-hosted installation card
$inst_id = (int)if_isset($_GET, 0, 'inst_id');
if ($inst_id || (isset($_POST['inst_action']) && $_POST['inst_action'] == 'create')) {
	inst_tables_ensure(); $inst_notes = vr_flash(); if ($message) $inst_notes[] = $message;
	inst_actions($inst_notes, $inst_id);
	if ($inst_id) sp_actions(0, $inst_id, $inst_notes);
	$inst = $inst_id ? inst_get($inst_id) : null;
	vr_prg($inst_notes, $inst ? null : 'operator_panel.php?ltab=egne');
	if (!$inst) { vr_open(array(array('Administrationspanel', 'operator_panel.php'), vr_t('Installation','Installation')), vr_t('Installationen findes ikke','Installation not found'), ''); vr_close(); print "</body></html>"; exit; }
	$itab = if_isset($_GET, 'oversigt', 'tab'); if (!in_array($itab, array('oversigt','betalinger','log'), true)) $itab = 'oversigt';
	inst_card_render($inst, $itab, $inst_notes); exit;
}
$tab    = if_isset($_GET, 'oversigt', 'tab');
$ltab   = if_isset($_GET, 'normale', 'ltab');
$search = trim((string)if_isset($_GET, '', 'search'));
$showClosed = if_isset($_GET, '', 'showClosed');
$notes = vr_flash(); if ($message) $notes[] = $message;

if ($filter_regnskab) {
	// ---------------- customer card ----------------
	$rid = $filter_regnskab;
	$reg = db_fetch_array(db_select("SELECT * FROM regnskab WHERE id = $rid", __FILE__ . " linje " . __LINE__));
	if (!$reg) { vr_open(array(array('Administrationspanel', 'operator_panel.php'), 'Kunde'), vr_t('Regnskabet findes ikke','Account not found'), ''); vr_close(); print "</body></html>"; exit; }
	// Auto-close if the scheduled date has passed (as before)
	if ($reg['lukket'] != 'on' && !empty($reg['lukkes']) && $reg['lukkes'] !== '2099-12-31' && strtotime($reg['lukkes']) <= strtotime(date('Y-m-d'))) {
		db_modify("UPDATE regnskab SET lukket='on' WHERE id=" . (int)$reg['id'], __FILE__ . " linje " . __LINE__);
		db_modify("DELETE FROM online WHERE db='" . db_escape_string($reg['db']) . "'", __FILE__ . " linje " . __LINE__);
		$reg['lukket'] = 'on'; partner_log('ledger.auto_closed', $rid, null, 'lukkes '.$reg['lukkes']);
	}
	ent_tab_actions($rid, $reg, $notes);
	ent_forbrug_actions($rid, $notes);
	bill_actions($rid, $notes);
	lc_actions($rid, $notes);
	$vr_cfg0 = bill_get($rid); $vr_to0 = $vr_cfg0['payer_email'] ?: $reg['email'];
	fs_actions($rid, $notes, $vr_to0);
	sp_actions($rid, 0, $notes);
	// partner links (operator)
	if (isset($_POST['vr_action'])) {
		if ($_POST['vr_action'] == 'link') {
			$pid = (int)if_isset($_POST, 0, 'partner_id'); $access = in_array(if_isset($_POST, 'full', 'access'), array('full','readonly','owner'), true) ? $_POST['access'] : 'full';
			$p = db_fetch_array(db_select("select * from partners where id = '$pid' and status = 'active'", __FILE__ . " linje " . __LINE__));
			if (!$p) $notes[] = vr_t('Partneren findes ikke','Partner not found');
			elseif (db_fetch_array(db_select("select 1 from regnskab_partners where regnskab_id = '$rid' and partner_id = '$pid' and until is null", __FILE__ . " linje " . __LINE__))) $notes[] = vr_t('Partneren har allerede adgang','The partner already has access');
			elseif ($access == 'owner' && db_fetch_array(db_select("select 1 from regnskab_partners where regnskab_id = '$rid' and access = 'owner' and until is null", __FILE__ . " linje " . __LINE__))) $notes[] = vr_t('Regnskabet har allerede en ejer','The account already has an owner');
			else { db_modify("insert into regnskab_partners (regnskab_id, partner_id, access, created_by, note) values ('$rid', '$pid', '$access', '".(int)$vr_me['id']."', '".db_escape_string(trim(if_isset($_POST, '', 'note')))."')", __FILE__ . " linje " . __LINE__); partner_log('partner.link_added', $rid, $pid, $p['name'].' ('.$access.')'); $notes[] = vr_h($p['name']).' '.vr_t('har nu adgang','now has access'); }
		} elseif ($_POST['vr_action'] == 'unlink') {
			$lid = (int)if_isset($_POST, 0, 'link_id');
			$l = db_fetch_array(db_select("select rp.*, p.name from regnskab_partners rp join partners p on p.id = rp.partner_id where rp.id = '$lid' and rp.regnskab_id = '$rid' and rp.until is null", __FILE__ . " linje " . __LINE__));
			if ($l) { db_modify("update regnskab_partners set until = now() where id = '$lid'", __FILE__ . " linje " . __LINE__); partner_log('partner.link_removed', $rid, (int)$l['partner_id'], $l['name']); $kept = partner_revoke_legacy((int)$l['partner_id'], array($rid)); $notes[] = $l['name'].' '.vr_t('har ikke længere adgang','no longer has access').partner_kept_note($kept); }
		} elseif ($_POST['vr_action'] == 'req_settle' && bp_ready()) { # 20261109 CL/ASR a request from the accountant panel is closed here (review #960)
			$done = (if_isset($_POST, '', 'decision') == 'done');
			$e = bp_request_settle((int)if_isset($_POST, 0, 'request_id'), $rid, $done, trim((string)if_isset($_POST, '', 'note')), 'Saldi ('.$vr_me['brugernavn'].')');
			$notes[] = $e ?: ($done ? vr_t('Anmodningen er markeret som håndteret. Firmaet kan se det i sin log.','The request is marked as handled. The firm can see it in its log.') : vr_t('Anmodningen er afvist. Firmaet kan se det i sin log.','The request is rejected. The firm can see it in its log.'));
		}
	}
	vr_prg($notes); # POST -> redirect, so the card below is always drawn from fresh data
	lc_apply_due($rid); $reg = db_fetch_array(db_select("SELECT * FROM regnskab WHERE id = $rid", __FILE__ . " linje " . __LINE__));
	// live data from the customer database
	$live = array('ok' => false, 'cvr' => '', 'firma' => '', 'users' => 0, 'trans12' => null, 'last' => null, 'items' => null, 'online' => 0);
	$time_limit = time() - 1200; $qr = db_fetch_array(db_select("SELECT COUNT(DISTINCT session_id) as cnt FROM online WHERE db = '".db_escape_string($reg['db'])."' AND logtime >= '$time_limit'", __FILE__ . " linje " . __LINE__)); $live['online'] = (int)$qr['cnt'];
	if ($reg['db'] && $reg['db'] != $sqdb && db_exists($reg['db']) && db_connect_database($reg['db'], __FILE__ . " linje " . __LINE__)) {
		$live['ok'] = true;
		if ($r = db_fetch_array(db_select("select firmanavn, cvrnr from adresser where art = 'S' order by id limit 1", __FILE__ . " linje " . __LINE__))) { $live['firma'] = $r['firmanavn']; $live['cvr'] = str_replace(' ', '', preg_replace('/^DK\s*/i', '', trim((string)$r['cvrnr']))); }
		if (tbl_exists('brugere')) { $cols = array(); $q = db_select("select column_name from information_schema.columns where table_name = 'brugere'", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) $cols[] = $r['column_name']; $r = db_fetch_array(db_select("select count(*) as n from brugere".(in_array('revisor', $cols) ? " where revisor is not true" : ""), __FILE__ . " linje " . __LINE__)); $live['users'] = (int)$r['n']; }
		if (tbl_exists('transaktioner')) { $r = db_fetch_array(db_select("select count(id) as n, max(logdate) as l from transaktioner where logdate >= '".date('Y-m-d', strtotime('-1 year'))."'", __FILE__ . " linje " . __LINE__)); $live['trans12'] = (int)$r['n']; $live['last'] = $r['l']; }
		if (tbl_exists('varer')) { $r = db_fetch_array(db_select("select count(id) as n from varer", __FILE__ . " linje " . __LINE__)); $live['items'] = (int)$r['n']; }
		include("../includes/connect.php");
	}
	$ent = ent_resolve($rid); $cat = ent_catalog();
	$links = array(); $q = db_select("select rp.*, p.name, p.kind from regnskab_partners rp join partners p on p.id = rp.partner_id where rp.regnskab_id = '$rid' and rp.until is null order by p.name", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) $links[] = $r;
	$home = db_fetch_array(db_select("select * from partners where home_regnskab_id = '$rid' and status = 'active'", __FILE__ . " linje " . __LINE__));
	$isClosed = ($reg['lukket'] == 'on');
	if (!in_array($tab, array('oversigt','abonnement','forbrug','brugere','betalinger','indstillinger','log'), true)) $tab = 'oversigt';

	$lcs = lc_state($rid, $reg); $lead = '<span class="vr-st"><span class="vr-dot '.($lcs['state'] == 'active' ? 'vr-ok' : ($lcs['state'] == 'suspended' ? 'vr-warn' : 'vr-off')).'"></span>'.($lcs['state'] == 'active' ? vr_t('Aktiv','Active') : ($lcs['state'] == 'suspended' ? vr_t('Suspenderet','Suspended') : findtekst('387|Lukket', $sprog_id))).'</span> · '.vr_h($reg['db']).' · ID '.$rid.' · '.($ent['plan'] ? vr_h($ent['plan']['name']) : vr_t('ingen pakke','no plan')).($links ? ' · '.vr_t('Bogholder','Accountant').': '.implode(', ', array_map(fn($l) => vr_h($l['name']), $links)) : ($home ? ' · '.vr_t('partnerens eget regnskab','the partner\'s own account') : ' · '.vr_t('direkte kunde','direct customer')));
	if ($trl = tr_card_lead($rid, $reg)) $lead .= ' · '.$trl;
	$spa = sp_list($rid, 0, true); if ($spa) { $spi = count(array_filter($spa, fn($x) => db_bool($x['important']))); $lead .= ' · <a href="operator_panel.php?regnskab_id='.$rid.'&tab=abonnement#special" style="color:'.($spi ? 'var(--warn-ink)' : 'inherit').'">'.count($spa).' '.(count($spa) == 1 ? vr_t('specialtilpasning','customization') : vr_t('specialtilpasninger','customizations')).'</a>'; } # 20261012 CL/ASR
	vr_open(array(array('Administrationspanel', 'operator_panel.php'), array(vr_t('Regnskaber','Accounts'), 'operator_panel.php'), $reg['regnskab']), $reg['regnskab'], $lead, "<a class=\"vr-btn vr-primary\" href=\"aaben_regnskab.php?db_id=$rid\"".vr_warn_attr().">".vr_t('Åbn regnskab','Open account')."</a>", $home ? strtolower(vr_kind($home['kind'])) : '');
	vr_note($notes, vr_flash_kind());
	$tu = fn($t) => "operator_panel.php?regnskab_id=$rid&tab=$t";
	vr_tabs(array(
		'oversigt' => array(vr_t('Oversigt','Overview'), $tu('oversigt'), null),
		'abonnement' => array(vr_t('Abonnement','Subscription'), $tu('abonnement'), null),
		'forbrug' => array(vr_t('Forbrug','Usage'), $tu('forbrug'), null),
		'brugere' => array(vr_t('Brugere','Users'), $tu('brugere'), $live['ok'] ? $live['users'] : null),
		'betalinger' => array(vr_t('Betalinger','Payments'), $tu('betalinger'), null),
		'indstillinger' => array(vr_t('Indstillinger','Settings'), $tu('indstillinger'), null),
		'log' => array(vr_t('Log','Log'), $tu('log'), null),
	), $tab);

	if ($tab == 'oversigt') {
		sp_render_compact($rid, 0, "operator_panel.php?regnskab_id=$rid&tab=abonnement");
		$maxU = $ent['plan'] ? $ent['limits']['max_users'] : (int)$reg['brugerantal']; $incP = $ent['plan'] ? $ent['limits']['included_postings'] : (int)$reg['posteringer'];
		$pU = ($maxU && $live['ok']) ? min(100, (int)round($live['users'] / $maxU * 100)) : 0; $tr = $live['trans12'] !== null ? $live['trans12'] : (int)$reg['posteret']; $pP = $incP ? min(100, (int)round($tr / $incP * 100)) : 0;
		print "<div class=\"vr-grid2\">\n<section class=\"vr-sect\"><h2>".vr_t('Nøgletal','Key figures')."</h2><div class=\"vr-card vr-kv\">";
		print "<div><span>".vr_t('Brugere','Users')."</span><b>".($live['ok'] ? $live['users'] : '?')." ".vr_t('af','of')." ".($maxU === null ? vr_t('ubegrænset','unlimited') : $maxU)." <span class=\"vr-b\" style=\"margin-left:8px\"><i".($pU >= 90 ? " class=\"vr-hi\"" : "")." style=\"width:$pU%\"></i></span></b></div>";
		print "<div><span>".vr_t('Online nu','Online now')."</span><b>".$live['online']."</b></div>";
		print "<div><span>".vr_t('Posteringer 12 mdr.','Entries 12 m')."</span><b>".vr_num($tr)." ".vr_t('af','of')." ".($incP === null ? vr_t('ubegrænset','unlimited') : vr_num($incP))." <span class=\"vr-b\" style=\"margin-left:8px\"><i".($pP >= 90 ? " class=\"vr-hi\"" : "")." style=\"width:$pP%\"></i></span></b></div>";
		print "<div><span>".vr_t('Varer','Items')."</span><b>".($live['items'] !== null ? vr_num($live['items']) : '–')."</b></div>";
		print "<div><span>".vr_t('Sidst aktiv','Last active')."</span><b>".($live['last'] ? vr_rel($live['last']).' <span class="vr-mut2">'.vr_h(substr($live['last'],0,10)).'</span>' : vr_rel($reg['sidst']))."</b></div>";
		print "<div><span>".vr_t('Pakke','Plan')."</span><b>".($ent['plan'] ? vr_h($ent['plan']['name']).($ent['price_ore'] !== null ? ' · '.ent_kr($ent['price_ore']).'/md.' : '') : '<span class="vr-mut2">'.vr_t('ingen pakke','no plan').(($bpl = bill_products_label(bill_products($rid))) !== '' ? ' · '.vr_h($bpl) : '').'</span>')." <a class=\"vr-card-link\" href=\"".$tu('abonnement')."\">".vr_t('Abonnement','Subscription')."</a></b></div>";
		print "</div></section>\n<section class=\"vr-sect\"><h2>".vr_t('Kontoinformation','Account information')."</h2><div class=\"vr-card vr-kv\">";
		foreach (array(array(vr_t('Firma i regnskabet','Company'), $live['firma'] ? vr_h($live['firma']) : '–'), array('CVR', $live['cvr'] ? vr_h($live['cvr']) : '–'), array(vr_t('Database','Database'), vr_h($reg['db'])), array('E-mail', $reg['email'] ? vr_h($reg['email']) : '–'), array(vr_t('Betalt til','Paid until'), $reg['betalt_til'] && $reg['betalt_til'] != '2099-12-31' ? date('d-m-Y', strtotime($reg['betalt_til'])) : '–'), array(vr_t('Lukkes','Closes'), $reg['lukkes'] && $reg['lukkes'] != '2099-12-31' ? date('d-m-Y', strtotime($reg['lukkes'])).' <span class="vr-mut2">('.(int)floor((strtotime($reg['lukkes']) - time())/86400).' '.vr_t('dage','days').')</span>' : '–'), array(vr_t('Logintekst','Login text'), $reg['logintekst'] ? vr_h($reg['logintekst']) : '–'), array(vr_t('Version','Version'), $reg['version'] ? vr_h($reg['version']) : '–')) as $row) print "<div><span>$row[0]</span><b>$row[1]</b></div>";
		print "</div>";
		print "<h2 style=\"margin-top:18px\">".vr_t('Bogholdere og koncern med adgang','Accountants and group with access')."</h2><div class=\"vr-card\">";
		if ($links) foreach ($links as $l) print "<div class=\"vr-frow\"><div><b><a href=\"partnere.php?id=".(int)$l['partner_id']."\">".vr_h($l['name'])."</a> <span class=\"vr-pill\">".vr_h(strtolower(vr_kind($l['kind'])))."</span></b><small>".($l['access']=='owner' ? vr_t('Ejer','Owner') : ($l['access']=='readonly' ? vr_t('Kun læsning','Read only') : vr_t('Fuld adgang','Full access')))." &middot; ".vr_t('siden','since')." ".vr_h(substr($l['since'],0,10))."</small></div><span></span><form method=\"post\" style=\"display:inline\"><input type=\"hidden\" name=\"vr_action\" value=\"unlink\"><input type=\"hidden\" name=\"link_id\" value=\"".(int)$l['id']."\"><button type=\"submit\" class=\"vr-link\" onclick=\"return confirm('".vr_t('Fjern adgangen?','Remove access?')."')\">".vr_t('Frigør','Unlink')."</button></form></div>";
		else print "<div class=\"vr-empty\"><b>".vr_t('Ingen bogholder','No accountant')."</b><span>".($home ? vr_t('Regnskabet er partnerens eget.','This is the partner\'s own account.') : vr_t('Regnskabet er en direkte kunde.','The account is a direct customer.'))."</span></div>";
		print "<div class=\"vr-foot\"><form method=\"post\" class=\"vr-inline\"><input type=\"hidden\" name=\"vr_action\" value=\"link\"><select name=\"partner_id\" class=\"vr-sel\" required><option value=\"\">".vr_t('Vælg bogholder eller koncern…','Choose accountant or group…')."</option>"; foreach (partner_all() as $pp) print "<option value=\"".(int)$pp['id']."\">".vr_h($pp['name'])." · ".vr_h(vr_kind($pp['kind']))."</option>"; print "</select><select name=\"access\" class=\"vr-sel\"><option value=\"full\">".vr_t('Fuld adgang','Full access')."</option><option value=\"readonly\">".vr_t('Kun læsning','Read only')."</option><option value=\"owner\">".vr_t('Ejer (koncern)','Owner (group)')."</option></select><button type=\"submit\" class=\"vr-btn\">+ ".vr_t('Tilknyt','Link')."</button></form></div></div></section>\n</div>\n";
		if (bp_ready() && ($vr_reqs = bp_saldi_requests($rid))) { # 20261109 CL/ASR requests to Saldi from the accountant panel: payer change, cancellation, archiving (review #960)
			$vr_hint = array('payer_to_partner' => vr_t('Firmaet står allerede som betaler i panelet. Flyt faktureringen under Betalinger, og markér derefter anmodningen som håndteret. Afvises den, står kunden igen som betaler.','The firm is already registered as payer in the panel. Move the invoicing under Payments, then mark the request as handled. If it is rejected, the customer is the payer again.'), 'cancel_subscription' => vr_t('Opsig abonnementet under Indstillinger › Status og livscyklus, og markér derefter anmodningen som håndteret.','Cancel the subscription under Settings › Status and lifecycle, then mark the request as handled.'), 'archive' => vr_t('Luk regnskabet under Indstillinger, og markér derefter anmodningen som håndteret.','Close the account under Settings, then mark the request as handled.'));
			print "<section class=\"vr-sect\" id=\"anmodninger\" style=\"margin-top:22px\"><h2>".vr_t('Anmodninger fra bogholdere','Requests from accountants')." <small>".count($vr_reqs)."</small></h2><div class=\"vr-card\">";
			foreach ($vr_reqs as $q) print "<div class=\"vr-frow\" style=\"grid-template-columns:minmax(0,1fr) auto\"><div><b>".vr_h(bp_request_label($q['kind']))." · ".vr_h($q['pname'])."</b><small>".vr_t('sendt','sent')." ".vr_h(substr($q['created'], 0, 10))." ".vr_t('af','by')." ".vr_h($q['by_login']).($q['effective_from'] ? " · ".vr_t('ønsket dato','requested date')." ".vr_h($q['effective_from']) : "")."<br>".vr_t('Begrundelse','Reason').": ".vr_h($q['details']).(isset($vr_hint[$q['kind']]) ? "<br>".$vr_hint[$q['kind']] : "").(!bp_bool($q['has_link']) ? "<br><b>".vr_t('Firmaet har ikke længere adgang til regnskabet.','The firm no longer has access to the account.')."</b> ".vr_t('Det afsluttede selv adgangen og lod anmodningen stå åben.','It ended its access itself and left the request open.').($q['pstatus'] != 'active' ? ' '.vr_t('Firmaet er lukket i Saldi.','The firm is closed in Saldi.') : '').' '.vr_t('Bekræft anmodningen med kunden, før den gennemføres.','Confirm the request with the customer before carrying it out.') : "")."</small></div><form method=\"post\" class=\"vr-inline\"><button type=\"submit\" disabled hidden aria-hidden=\"true\"></button><input type=\"hidden\" name=\"vr_action\" value=\"req_settle\"><input type=\"hidden\" name=\"request_id\" value=\"".(int)$q['id']."\"><input class=\"vr-inp\" name=\"note\" maxlength=\"500\" placeholder=\"".vr_t('Note til firmaet (valgfri)','Note to the firm (optional)')."\" style=\"width:200px\"><button type=\"submit\" name=\"decision\" value=\"done\" class=\"vr-btn vr-primary\">".vr_t('Markér som håndteret','Mark as handled')."</button><button type=\"submit\" name=\"decision\" value=\"reject\" class=\"vr-btn\" onclick=\"return confirm('".vr_t('Afvis anmodningen?','Reject the request?')."')\">".vr_t('Afvis','Reject')."</button></form></div>";
			print "</div></section>\n";
		}
	} elseif ($tab == 'abonnement') {
		ent_tab_render($rid, $ent, $cat);
		sp_render($rid, 0);
		print "<div style=\"height:22px\"></div>";
		fs_render($rid, $ent, $cat, $vr_to0);
	} elseif ($tab == 'forbrug') {
		$usage = ent_usage_collect($reg); if ($usage['ok']) ent_snapshot_store($rid, $usage);
		ent_forbrug_render($rid, $reg, $ent, $cat, $usage);
	} elseif ($tab == 'brugere') {
		print "<section class=\"vr-sect\"><h2>".vr_t('Kundens brugere','Customer users')." <small id=\"usersCnt\">".($live['ok'] ? $live['users'].' '.vr_t('aktive','active') : '')."</small></h2><div id=\"usersFlash\"></div><div class=\"vr-card\"><div class=\"vr-bar\"><label class=\"vr-search\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.2\" stroke-linecap=\"round\"><circle cx=\"11\" cy=\"11\" r=\"7\"/><path d=\"M20 20l-3.5-3.5\"/></svg><input type=\"search\" id=\"uq\" placeholder=\"".vr_t('Søg bruger','Search user')."\" oninput=\"filterUsers(this.value)\"></label><span class=\"vr-hint\">".vr_t('Klik på en bruger for at rette adgangskode, e-mail, telefon, IP og 2FA','Click a user to edit password, e-mail, phone, IP and 2FA')."</span></div><div id=\"usersBox\"><div class=\"vr-empty\"><span>".vr_t('Henter brugere…','Loading users…')."</span></div></div><div class=\"vr-foot\" style=\"display:block\"><b style=\"font-weight:600;display:block;margin-bottom:8px\">".vr_t('Opret bruger i regnskabet','Create user in the account')."</b><div class=\"vr-inline\"><input class=\"vr-inp\" id=\"nuName\" placeholder=\"".vr_t('Brugernavn','Username')."\" style=\"width:170px\"><input class=\"vr-inp\" id=\"nuPw\" type=\"password\" placeholder=\"".vr_t('Adgangskode (min. 6)','Password (min. 6)')."\" style=\"width:170px\"><input class=\"vr-inp\" id=\"nuMail\" type=\"email\" placeholder=\"E-mail\" style=\"width:210px\"><select class=\"vr-sel\" id=\"nuRole\"><option value=\"all\">".vr_t('Alle rettigheder','All rights')."</option><option value=\"readonly\">".vr_t('Kun læsning','Read only')."</option></select><button type=\"button\" class=\"vr-btn vr-primary\" onclick=\"createUser()\">".vr_t('Opret','Create')."</button><span class=\"vr-mut2\" style=\"font-size:12px\">".vr_t('Roller pr. modul kommer med roller etape 2.','Per-module roles come with roles stage 2.')."</span></div></div></div></section>\n";
	} elseif ($tab == 'betalinger') {
		$cfg = bill_get($rid);
		list($search, $by) = bill_key($cfg['billing_kontonr'], $live['cvr'], $reg['regnskab']);
		$data = bill_fetch($search, $by); bill_cache_store($rid, $data, $cfg, $search); $cfg = bill_get($rid);
		bill_render($rid, $reg, $ent, $live, $data, $cfg);
	} elseif ($tab == 'indstillinger') {
		$bt = $reg['betalt_til'] && $reg['betalt_til'] != '2099-12-31' ? date('Y-m-d', strtotime($reg['betalt_til'])) : ''; $lk = $reg['lukkes'] && $reg['lukkes'] != '2099-12-31' ? date('Y-m-d', strtotime($reg['lukkes'])) : '';
		lc_render($rid, $reg, $ent);
		print "<div class=\"vr-grid2\" style=\"margin-top:22px\"><section class=\"vr-sect\"><h2>".vr_t('Grænser og felter','Limits and fields')."</h2><div class=\"vr-card\"><form method=\"post\" action=\"operator_panel.php?regnskab_id=$rid&tab=indstillinger\" class=\"vr-form\"><input type=\"hidden\" name=\"action\" value=\"update_settings\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\">";
		print "<p class=\"vr-sub\">".vr_t('Disse to grænser er de gamle felter på regnskabet. Når pakkelaget håndhæver, styres de fra Abonnement.','These two limits are the legacy fields. Once the entitlement layer enforces, they are managed from Subscription.')."</p>";
		print "<label>".vr_t('Maks. brugere (gammelt felt)','Max users (legacy)')."<input class=\"vr-inp\" type=\"number\" name=\"brugerantal\" value=\"".(int)$reg['brugerantal']."\" min=\"0\"></label><label>".vr_t('Maks. posteringer (gammelt felt)','Max entries (legacy)')."<input class=\"vr-inp\" type=\"number\" name=\"posteringer\" value=\"".(int)$reg['posteringer']."\" min=\"0\"></label>";
		print "<label>".vr_t('Betalt til','Paid until')."<input class=\"vr-inp\" type=\"date\" name=\"betalt_til\" value=\"$bt\"></label><label>".vr_t('Logintekst (vises ved login)','Login text')."<input class=\"vr-inp\" name=\"logintekst\" value=\"".vr_h($reg['logintekst'])."\"></label>";
		print ($isClosed ? "<input type=\"hidden\" name=\"lukket\" value=\"on\">" : "")."<input type=\"hidden\" name=\"lukkes\" value=\"$lk\"><input type=\"hidden\" name=\"lukkes_kommentar\" value=\"".vr_h($reg['lukkes_kommentar'] ?? '')."\">"; # lifecycle is managed in the section above
		print "<div><button type=\"submit\" class=\"vr-btn vr-primary\">".findtekst('3|Gem', $sprog_id)."</button></div></form></div></section>";
		if (db_table_exists('license_features')) { # legacy flags: not every install has the table
		$lic = array(); $q = db_select("SELECT feature_key, enabled, expires_at FROM license_features WHERE regnskab_id = $rid", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) $lic[$r['feature_key']] = $r;
		print "<section class=\"vr-sect\"><h2>".vr_t('Licenser (gamle flag)','Licences (legacy flags)')."</h2><div class=\"vr-card\"><form method=\"post\" action=\"operator_panel.php?regnskab_id=$rid&tab=indstillinger\" class=\"vr-form\"><input type=\"hidden\" name=\"action\" value=\"bulk_update\"><input type=\"hidden\" name=\"regnskab_id\" value=\"$rid\"><p class=\"vr-sub\">".vr_t('De tre flag, koden stadig læser (license_features). Afløses af Abonnement, når pakkelaget håndhæver.','The three flags the code still reads (license_features). Replaced by Subscription once the entitlement layer enforces.')."</p>";
		foreach ($available_features as $k => $n) { $on = !isset($lic[$k]) || db_bool($lic[$k]['enabled']); print "<div class=\"vr-inline\"><label class=\"vr-chk\" style=\"min-width:220px\"><input type=\"checkbox\" name=\"feature_$k\"".($on ? " checked" : "")."> ".vr_h($n)."</label><input class=\"vr-inp\" type=\"date\" name=\"expires_$k\" value=\"".(isset($lic[$k]) && $lic[$k]['expires_at'] ? date('Y-m-d', strtotime($lic[$k]['expires_at'])) : '')."\" title=\"".vr_t('Udløber','Expires')."\"></div>"; }
		print "<div><button type=\"submit\" class=\"vr-btn\">".findtekst('3|Gem', $sprog_id)."</button></div></form></div></section>";
		}
		print "</div>\n";
	} else {
		print "<section class=\"vr-sect\"><h2>".vr_t('Log','Log')."</h2><div class=\"vr-card\"><table class=\"vr-t\"><thead><tr><th>".vr_t('Tidspunkt','Time')."</th><th>".vr_t('Hvem','Who')."</th><th>".vr_t('Hvad','What')."</th><th>".vr_t('Detaljer','Details')."</th></tr></thead><tbody>";
		$q = db_select("select l.*, b.brugernavn, p.name as pname from partner_log l left join brugere b on b.id = l.actor_bruger_id left join partners p on p.id = l.actor_partner_id where l.regnskab_id = '$rid' order by l.id desc limit 300", __FILE__ . " linje " . __LINE__); $n = 0;
		while ($r = db_fetch_array($q)) { $n++; print "<tr><td class=\"vr-mut vr-num\">".vr_h(substr($r['ts'],0,16))."</td><td>".vr_h($r['brugernavn'])." <span class=\"vr-mut2\">(".($r['pname'] ? vr_h($r['pname']) : 'Saldi').")</span></td><td>".vr_h($r['action'])."</td><td class=\"vr-mut\">".vr_h($r['details'])."</td></tr>"; }
		if (!$n) print "<tr><td colspan=\"4\" class=\"vr-mut\">".vr_t('Ingen hændelser endnu','No events yet')."</td></tr>";
		print "</tbody></table></div></section>\n";
	}
	vr_warn_open_js();
	vr_close();
	// ---- JS: users (same ajax endpoints as before) and invoice dialog ----
	print <<<JS
<script>
const REGNSKAB_ID = $rid;
function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
let USERS=[];
function loadUsers(){const box=document.getElementById('usersBox');if(!box)return;fetch('operator_panel.php?ajax_users=1&regnskab_id='+REGNSKAB_ID+'&user_action=list').then(r=>r.json()).then(d=>{if(d.error){box.innerHTML='<div class="vr-empty"><b>'+esc(d.error)+'</b></div>';return;}USERS=d.users||[];renderUsers(USERS);var n=USERS.filter(u=>!u.revisor).length,c=document.getElementById('usersCnt');if(c)c.textContent=n+' aktive';var t=document.querySelector('.vr-tab[aria-selected="true"] .vr-cnt');if(t)t.textContent=n;}).catch(()=>{box.innerHTML='<div class="vr-empty"><b>Kunne ikke hente brugere</b></div>';});}
function renderUsers(list){const box=document.getElementById('usersBox');if(!list.length){box.innerHTML='<div class="vr-empty"><b>Ingen brugere</b></div>';return;}let h='<table class="vr-t"><thead><tr><th>Brugernavn</th><th>E-mail</th><th>Telefon</th><th>2FA</th><th>IP</th><th></th></tr></thead><tbody>';list.forEach(u=>{h+='<tr id="ur'+u.id+'" onclick="toggleUser('+u.id+')" style="cursor:pointer"><td class="vr-nm"><a>'+esc(u.brugernavn)+'</a>'+(u.revisor?' <span class="vr-pill">revisor</span>':'')+'</td><td class="vr-mut">'+esc(u.email||'–')+'</td><td class="vr-mut">'+esc(u.tlf||'–')+'</td><td>'+(u.twofactor?'<span class="vr-st"><span class="vr-dot vr-ok"></span>Ja</span>':'<span class="vr-mut2">–</span>')+'</td><td class="vr-mut">'+esc(u.ip_address||'–')+'</td><td class="vr-r"><span class="vr-link">Ret</span></td></tr>';h+='<tr id="ue'+u.id+'" hidden><td colspan="6" style="background:var(--surface-2)"><div class="vr-inline" style="padding:6px 0 10px;gap:10px"><input class="vr-inp" type="password" id="pw'+u.id+'" placeholder="Ny adgangskode (tom = uændret)" style="width:220px"><input class="vr-inp" id="em'+u.id+'" value="'+esc(u.email||'')+'" placeholder="E-mail (2FA)" style="width:220px"><input class="vr-inp" id="tl'+u.id+'" value="'+esc(u.tlf||'')+'" placeholder="Telefon (2FA)" style="width:150px"><input class="vr-inp" id="ip'+u.id+'" value="'+esc(u.ip_address||'')+'" placeholder="Tilladte IP-adresser" style="width:200px"><label class="vr-chk" style="display:inline-flex;gap:6px;font-size:13px"><input type="checkbox" id="tf'+u.id+'" '+(u.twofactor?'checked':'')+'> 2FA</label><button type="button" class="vr-btn vr-primary" onclick="event.stopPropagation();saveUser('+u.id+')">Gem</button><button type="button" class="vr-btn vr-quiet" onclick="event.stopPropagation();clearDT('+u.id+')">Nulstil tabeller</button><button type="button" class="vr-btn vr-danger" onclick="event.stopPropagation();delUser('+u.id+')">Slet bruger</button></div></td></tr>';});box.innerHTML=h+'</tbody></table>';}
function uFlash(m,bad){const f=document.getElementById('usersFlash');if(!f)return;f.innerHTML='<div class="vr-note '+(bad?'vr-note-warn':'vr-note-ok')+'" role="status"><div>'+esc(m)+'</div></div>';clearTimeout(window.uFlashT);window.uFlashT=setTimeout(()=>{f.innerHTML='';},6000);}
function toggleUser(id){const e=document.getElementById('ue'+id);if(e)e.hidden=!e.hidden;}
function filterUsers(q){q=(q||'').toLowerCase();renderUsers(USERS.filter(u=>((u.brugernavn||'')+' '+(u.email||'')).toLowerCase().includes(q)));}
function post(action,body){return fetch('operator_panel.php?ajax_users=1&regnskab_id='+REGNSKAB_ID+'&user_action='+action,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)}).then(r=>r.json());}
function saveUser(id){post('update',{user_id:id,password:document.getElementById('pw'+id).value,email:document.getElementById('em'+id).value,tlf:document.getElementById('tl'+id).value,ip_address:document.getElementById('ip'+id).value,twofactor:document.getElementById('tf'+id).checked}).then(d=>{if(d.error)uFlash(d.error,1);else{uFlash('Ændringerne er gemt');loadUsers();}});}
function createUser(){var b={brugernavn:document.getElementById('nuName').value.trim(),password:document.getElementById('nuPw').value,email:document.getElementById('nuMail').value.trim(),role:document.getElementById('nuRole').value};if(!b.brugernavn||b.password.length<6){uFlash('Brugernavn og adgangskode (min. 6 tegn) er påkrævet',1);return;}post('create',b).then(d=>{if(d.error)uFlash(d.error,1);else{['nuName','nuPw','nuMail'].forEach(i=>document.getElementById(i).value='');uFlash('Brugeren '+b.brugernavn+' er oprettet');loadUsers();}});}
function uName(id){const u=USERS.find(x=>String(x.id)===String(id));return u?String(u.brugernavn||''):'';}
function delUser(id){const n=uName(id);if(!confirm('Slet brugeren '+n+'? Handlingen kan ikke fortrydes.'))return;post('delete',{user_id:id}).then(d=>{if(d.error)uFlash(d.error,1);else{uFlash('Brugeren '+n+' er slettet');loadUsers();}});}
function clearDT(id){const n=uName(id);if(!confirm('Nulstil gemte tabelopsætninger for '+n+'?'))return;post('clear_datatables',{user_id:id}).then(d=>{if(d.error)uFlash(d.error,1);else uFlash('Tabelopsætninger for '+n+' er nulstillet');});}
function nf(v){return Number(v||0).toLocaleString('da-DK',{minimumFractionDigits:2,maximumFractionDigits:2});}
function openInvoice(id){const s=document.getElementById('invScrim'),d=document.getElementById('invDlg');if(!d)return;s.classList.add('vr-on');d.classList.add('vr-open');document.getElementById('invTitle').textContent='Henter…';document.getElementById('invMeta').textContent='';document.getElementById('invBody').innerHTML='';fetch('operator_panel.php?ajax_invoice_id='+id).then(r=>r.json()).then(x=>{if(x.error){document.getElementById('invTitle').textContent='Fejl';document.getElementById('invBody').textContent=x.error;return;}const inv=x.invoice;document.getElementById('invTitle').textContent=inv.companyName||'Faktura';let ds='-';if(inv.invoiceDate){const p=inv.invoiceDate.split('-');if(p.length===3)ds=p[2]+'-'+p[1]+'-'+p[0];}document.getElementById('invMeta').textContent='Faktura #'+(inv.invoiceNo||inv.orderNo||'-')+' · '+ds;let h='<table class="vr-t"><thead><tr><th>Varenr</th><th>Beskrivelse</th><th class="vr-r">Antal</th><th class="vr-r">Pris</th><th class="vr-r">I alt</th></tr></thead><tbody>';(inv.lines||[]).forEach(l=>{if(!l.description&&!l.sku)return;const q=(l.quantity!=null?l.quantity:'');h+='<tr><td class="vr-mut">'+esc(l.sku||'')+'</td><td>'+esc(l.description||'')+'</td><td class="vr-r">'+esc(q)+' '+esc(l.unit||'')+'</td><td class="vr-r">'+(l.price?nf(l.price):'')+'</td><td class="vr-r">'+((l.quantity&&l.price)?nf(l.quantity*l.price):'')+'</td></tr>';});const sum=parseFloat((inv.economic&&inv.economic.sum)||0),vat=parseFloat((inv.economic&&inv.economic.vat)||0);h+='</tbody></table><div class="vr-kv" style="margin-top:10px"><div><span>Subtotal ekskl. moms</span><b>'+nf(sum)+' DKK</b></div><div><span>Moms</span><b>'+nf(vat)+' DKK</b></div><div><span>I alt</span><b>'+nf(sum+vat)+' DKK</b></div></div>';document.getElementById('invBody').innerHTML=h;}).catch(()=>{document.getElementById('invTitle').textContent='Fejl';});}
function closeInvoice(){document.getElementById('invScrim').classList.remove('vr-on');document.getElementById('invDlg').classList.remove('vr-open');}
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeInvoice();});
loadUsers();
</script>
JS;
	print "</body></html>"; exit;
}

// ---------------- customer list ----------------
if (isset($_POST['vr_recalc'])) { # 20261012 CL/ASR "Genberegn tal" (replaces vis_regnskaber.php?beregn=1 for operators): same measurement as the nightly job
	@set_time_limit(600); $n = 0; $bad = 0;
	$q = db_select("select id, regnskab, db from regnskab where db != '$sqdb' and coalesce(lukket,'') != 'on' order by id", __FILE__ . " linje " . __LINE__); $ids = array(); while ($r = db_fetch_array($q)) $ids[] = $r;
	foreach ($ids as $r) { $u = ent_usage_collect($r); if ($u['ok']) { ent_snapshot_store((int)$r['id'], $u); $n++; } else $bad++; }
	partner_log('ledger.snapshot', null, null, "manuel genberegning: $n regnskaber, $bad uden database");
	$notes[] = vr_t('Tal genberegnet for','Figures recalculated for')." $n ".vr_t('regnskaber','accounts').($bad ? " · $bad ".vr_t('uden database','without database') : '');
}
$sort_col = $_GET['sort'] ?? 'regnskab';
$sort_dir = strtolower((string)($_GET['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
$vr_int = fn($c) => db_is_mysql() ? "CAST(COALESCE(NULLIF($c,''),'0') AS SIGNED)" : "COALESCE(NULLIF($c::text,''),'0')::integer";
$allowed_sorts = array('id' => 'id', 'regnskab' => 'regnskab', 'db' => 'db', 'brugerantal' => $vr_int('brugerantal'), 'posteringer' => $vr_int('posteringer'), 'posteret' => $vr_int('posteret'), 'sidst' => $vr_int('sidst'), 'lukket' => 'lukket');
$order_column = isset($allowed_sorts[$sort_col]) ? $allowed_sorts[$sort_col] : 'regnskab';
if (!in_array($ltab, array('normale','bogholdere','koncerner','alle','nye','overskredet','egne'), true)) $ltab = 'normale';
if (in_array($ltab, array('nye','overskredet'), true)) tr_actions($notes);
vr_prg($notes);
if ($search !== '') $ltab = 'alle'; # a search looks across every customer
$lurl = fn($o) => vr_url('operator_panel.php', array_merge(array('ltab' => $ltab, 'search' => $search, 'sort' => $sort_col, 'dir' => $sort_dir, 'showClosed' => $showClosed), $o));
function ap_th($col, $label, $cls = '') { global $sort_col, $sort_dir, $lurl; $on = ($col === $sort_col); $dir = ($on && $sort_dir === 'asc') ? 'desc' : 'asc'; return "<th".($cls ? " class=\"$cls\"" : "")." aria-sort=\"".($on ? ($sort_dir == 'asc' ? 'ascending' : 'descending') : 'none')."\"><a href=\"".vr_h($lurl(array('sort' => $col, 'dir' => $dir)))."\">".vr_h($label).($on ? ' <span class="vr-ar">'.($sort_dir == 'asc' ? '&#9650;' : '&#9660;').'</span>' : '')."</a></th>"; }
$rows = array(); $where = "db != '$sqdb'"; if ($search !== '') { $s = db_escape_string($search); $where .= " and (regnskab like '%$s%' or db like '%$s%' or email like '%$s%')"; } if (!$showClosed) $where .= " and coalesce(lukket,'') != 'on'";
$q = db_select("select * from regnskab where $where order by $order_column $sort_dir, id", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) $rows[] = $r;
$links = partner_links_by_ledger(); $partners = partner_all(); $plans = ent_plans_by_ledger(); $bplab = bill_products_by_ledger(); # 20261126 CL/ASR what the billing ledger has when it names no single plan
$homes = array(); foreach ($partners as $pp) if ($pp['home_regnskab_id']) $homes[(int)$pp['home_regnskab_id']] = $pp;
$isDirect = fn($r) => empty($links[(int)$r['id']]) && empty($homes[(int)$r['id']]);
$nDirect = count(array_filter($rows, $isDirect)); $nB = count(array_filter($partners, fn($p) => $p['kind'] != 'koncern')); $nK = count(array_filter($partners, fn($p) => $p['kind'] == 'koncern'));
$cntOpen = 0; $cntClosed = 0; $q = db_select("select lukket from regnskab where db != '$sqdb'", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) { if ($r['lukket'] == 'on') $cntClosed++; else $cntOpen++; }

vr_open(array(array('Administrationspanel', 'operator_panel.php'), vr_t('Regnskaber','Accounts')), vr_t('Regnskaber','Accounts'), ($ltab == 'egne' ? vr_t('Kunder, der selv kører Saldi og har en supportaftale med os. Her følger I aftale, version og betalinger – selve installationen styres hos kunden.','Customers running Saldi themselves with a support agreement. Track agreement, version and payments here – the installation itself is managed by the customer.') : vr_t('Alle regnskaber på installationen med pakke, forbrug og status. Klik på et regnskab for kortet med abonnement, brugere, betalinger og indstillinger, eller på Åbn for at gå ind i det.','All accounts on this installation with plan, usage and status. Click an account for its card, or Open to enter it.')),
	($ltab == 'egne' ? "<a class=\"vr-btn vr-primary\" href=\"#ny\">+ ".vr_t('Tilføj installation','Add installation')."</a>" : "<a class=\"vr-tog\" role=\"switch\" aria-checked=\"".($showClosed ? 'true' : 'false')."\" href=\"".vr_h($lurl(array('showClosed' => $showClosed ? '' : 'on')))."\"><span>".vr_t('Vis lukkede','Show closed')."</span><span class=\"vr-sw\"></span></a><a class=\"vr-btn vr-primary\" href=\"operator_opret.php".($ltab == 'bogholdere' ? '?type=bogholder' : ($ltab == 'koncerner' ? '?type=koncern' : ''))."\">+ ".($ltab == 'bogholdere' ? vr_t('Opret bogholder eller revisor','Create bookkeeper or auditor') : ($ltab == 'koncerner' ? vr_t('Opret koncern','Create group') : findtekst('339|Opret regnskab', $sprog_id)))."</a>"));
vr_note($notes, vr_flash_kind());
if ($ltab == 'bogholdere') { $legacy = 0; $q = db_select("select b.id, b.rettigheder from brugere b left join partner_users pu on pu.bruger_id = b.id where pu.bruger_id is null", __FILE__ . " linje " . __LINE__); while ($r = db_fetch_array($q)) { $t = explode(",", $r['rettigheder'], 4); if (isset($t[3]) && strpos($t[3], '*') === false && array_filter(array_map('intval', explode(",", $t[3])))) $legacy++; }
	if ($legacy) print "<div class=\"vr-note vr-note-warn\"><form method=\"post\" action=\"partnere.php\" class=\"vr-inline\"><span>$legacy ".vr_t('masterbrugere har en gammel adgangsliste uden bogholder. Importér dem som bogholdere (én pr. bruger).','master users have a legacy access list without a bookkeeper. Import them as bookkeepers (one per user).')."</span><input type=\"hidden\" name=\"vr_action\" value=\"migrate\"><button class=\"vr-btn\" type=\"submit\">".vr_t('Importér','Import')."</button></form></div>"; }
list($trN, $trO) = tr_counts();
vr_tabs(array('normale' => array(vr_t('Normale kunder','Direct customers'), $lurl(array('ltab' => 'normale')), $nDirect), 'bogholdere' => array(vr_t('Bogholdere/revisorer','Accountants'), $lurl(array('ltab' => 'bogholdere')), $nB), 'koncerner' => array(vr_t('Koncernregnskaber','Group accounts'), $lurl(array('ltab' => 'koncerner')), $nK), 'alle' => array(vr_t('Alle','All'), $lurl(array('ltab' => 'alle')), count($rows)), 'nye' => array(vr_t('Nye kunder','New customers'), 'operator_panel.php?ltab=nye', $trN), 'overskredet' => array(vr_t('Overskredet prøveperiode','Trial expired'), 'operator_panel.php?ltab=overskredet', $trO), 'egne' => array(vr_t('Egne installationer','Self-hosted'), $lurl(array('ltab' => 'egne')), count(inst_all('active')))), $ltab);
if ($ltab == 'egne') { inst_list_render(); vr_close(); print "</body></html>"; exit; }
if ($ltab == 'nye' || $ltab == 'overskredet') { $ltab == 'nye' ? tr_new_render() : tr_over_render(); vr_close(); print "</body></html>"; exit; }
print "<section class=\"vr-sect\"><h2>".vr_t('Regnskaber','Accounts')." <small>$cntOpen ".vr_t('åbne','open')." &middot; $cntClosed ".vr_t('lukkede','closed')."</small></h2><div class=\"vr-card\">";
print "<div class=\"vr-bar\"><form method=\"get\" action=\"operator_panel.php\" class=\"vr-search\" style=\"display:flex\"><input type=\"hidden\" name=\"ltab\" value=\"".vr_h($ltab)."\"><input type=\"hidden\" name=\"sort\" value=\"".vr_h($sort_col)."\"><input type=\"hidden\" name=\"dir\" value=\"".vr_h($sort_dir)."\"><input type=\"hidden\" name=\"showClosed\" value=\"".vr_h($showClosed)."\"><svg width=\"16\" height=\"16\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2.2\" stroke-linecap=\"round\" style=\"align-self:center\"><circle cx=\"11\" cy=\"11\" r=\"7\"/><path d=\"M20 20l-3.5-3.5\"/></svg><input type=\"search\" name=\"search\" value=\"".vr_h($search)."\" placeholder=\"".vr_t('Søg på navn, database eller e-mail','Search by name, database or e-mail')."\"></form>".($search !== '' ? "<a class=\"vr-btn vr-quiet\" href=\"".vr_h($lurl(array('search' => '')))."\">".vr_t('Nulstil','Reset')."</a>" : "")."<span class=\"vr-grow\"></span><span class=\"vr-hint\">".vr_t('Klik på et regnskab for kortet','Click an account for its card')."</span></div>";
print "<table class=\"vr-t\"><thead><tr>".ap_th('id', 'Id', 'vr-r vr-id').ap_th('regnskab', findtekst('2682|Regnskab', $sprog_id))."<th>".vr_t('Pakke','Plan')."</th><th>".vr_t('Tilhører','Belongs to')."</th>".ap_th('brugerantal', findtekst('777|Brugere', $sprog_id), 'vr-r').ap_th('posteret', findtekst('1910|Posteringer', $sprog_id), 'vr-r').ap_th('sidst', vr_t('Sidst aktiv','Last active'), 'vr-r').ap_th('lukket', vr_t('Status','Status'))."<th></th></tr></thead><tbody>";
$spc = sp_counts_by_ledger();
$row = function($r, $indent = false) use ($links, $homes, $plans, $bplab, $sprog_id, $spc) {
	$id = (int)$r['id']; $closed = ($r['lukket'] == 'on'); $pct = $r['posteringer'] > 0 ? min(100, (int)round($r['posteret'] / $r['posteringer'] * 100)) : 0; $home = isset($homes[$id]) ? $homes[$id] : null; $lk = isset($links[$id]) ? $links[$id] : array();
	print "<tr class=\"".($closed ? 'vr-closed' : '').($indent ? ' vr-in' : '')."\" onclick=\"location.href='operator_panel.php?regnskab_id=$id'\" style=\"cursor:pointer\">";
	print "<td class=\"vr-r vr-id\">$id</td><td class=\"vr-nm\"><a href=\"operator_panel.php?regnskab_id=$id\">".vr_h($r['regnskab'])."</a>".($home ? " <span class=\"vr-pill\">".vr_h(strtolower(vr_kind($home['kind'])))."</span>" : "").(isset($spc[$id]) ? " <span class=\"vr-pill\"".($spc[$id][1] ? " style=\"color:var(--warn-ink);border-color:var(--amber)\"" : "")." title=\"".vr_t('Specialtilpasninger','Customizations')."\">".vr_t('tilpasset','customized')." ".$spc[$id][0]."</span>" : "")."<small>".vr_h($r['db'])."</small></td>";
	print "<td class=\"vr-mut\">".(isset($plans[$id]) && $plans[$id] ? vr_h(ent_plan_name($plans[$id])) : (isset($bplab[$id]) ? '<span class="vr-mut2" title="'.vr_h($bplab[$id][1]).'">'.vr_h(mb_strimwidth($bplab[$id][0], 0, 22, vr_cs() == 'UTF-8' ? '…' : '...', vr_cs())).'</span>' : '<span class="vr-mut2">–</span>'))."</td>";
	print "<td class=\"vr-mut\">".($lk ? vr_h($lk[0]['name']).(count($lk) > 1 ? "<span class=\"vr-plus\">+".(count($lk)-1)."</span>" : "") : ($home ? '<span class="vr-mut2">'.vr_t('eget regnskab','own account').'</span>' : '<span class="vr-mut2">'.vr_t('direkte kunde','direct customer').'</span>'))."</td>";
	print "<td class=\"vr-r vr-num\">".vr_num($r['brugerantal'])."</td><td class=\"vr-r\"><span class=\"vr-cap\"><span class=\"vr-num\">".vr_num($r['posteret'])."</span><span class=\"vr-mut2\">/ ".vr_num($r['posteringer'])."</span><span class=\"vr-b\"><i".($pct >= 90 ? " class=\"vr-hi\"" : "")." style=\"width:$pct%\"></i></span></span></td>";
	print "<td class=\"vr-r vr-mut\">".vr_rel($r['sidst'])."</td><td><span class=\"vr-st\"><span class=\"vr-dot ".($closed ? 'vr-off' : 'vr-ok')."\"></span>".($closed ? findtekst('387|Lukket', $sprog_id) : vr_t('Åbent','Open'))."</span></td>";
	print "<td class=\"vr-r\"><a class=\"vr-link\" href=\"operator_panel.php?regnskab_id=$id\" onclick=\"event.stopPropagation()\">".vr_t('Administrer','Manage')."</a> · <a class=\"vr-link\" href=\"aaben_regnskab.php?db_id=$id\"".(vr_warn_open_enabled() ? vr_warn_attr() : " onclick=\"event.stopPropagation()\"").">".vr_t('Åbn','Open')."</a></td></tr>\n";
};
$byId = array(); foreach ($rows as $r) $byId[(int)$r['id']] = $r; $shown = 0;
if ($ltab == 'bogholdere' || $ltab == 'koncerner') {
	foreach ($partners as $pp) { if (($ltab == 'koncerner') != ($pp['kind'] == 'koncern')) continue;
		$members = array(); if ($pp['home_regnskab_id'] && isset($byId[(int)$pp['home_regnskab_id']])) $members[] = (int)$pp['home_regnskab_id']; $nC = 0;
		foreach ($byId as $rid2 => $r2) if (isset($links[$rid2])) foreach ($links[$rid2] as $l) if ((int)$l['id'] == (int)$pp['id']) { $members[] = $rid2; $nC++; }
		$members = array_unique($members); $ne = db_fetch_array(db_select("select count(*) as n from partner_users where partner_id = '".(int)$pp['id']."'", __FILE__ . " linje " . __LINE__));
		print "<tr class=\"vr-grp\"><td colspan=\"9\"><a href=\"partnere.php?id=".(int)$pp['id']."\">".vr_h($pp['name'])."</a><small>$nC ".($pp['kind']=='koncern' ? vr_t('selskaber','companies') : vr_t('kunder','customers'))." &middot; ".(int)$ne['n']." ".vr_t('medarbejdere','employees')."</small></td></tr>\n";
		foreach ($members as $m) { $row($byId[$m], true); $shown++; }
		if (!$members) print "<tr><td colspan=\"9\" class=\"vr-mut2 vr-in\">".vr_t('Ingen regnskaber tilknyttet endnu','No accounts linked yet')."</td></tr>";
	}
} else { foreach ($rows as $r) { if ($ltab == 'normale' && !$isDirect($r)) continue; $row($r); $shown++; } }
if (!$shown) print "<tr><td colspan=\"9\" class=\"vr-mut\" style=\"padding:24px 20px\">".vr_t('Ingen regnskaber matcher','No accounts match')."</td></tr>";
print "</tbody></table><div class=\"vr-foot\"><span>$shown ".vr_t('regnskaber vist','accounts shown')." &middot; ".vr_t('posteringer og sidst aktiv opdateres hver nat kl. 02','entries and last activity refresh nightly at 02:00')."</span><span class=\"vr-grow\"></span><form method=\"post\" onsubmit=\"return confirm('".vr_t('Genberegn posteringer og sidst aktiv for alle åbne regnskaber nu? Det kan tage et minut.','Recalculate entries and last activity for all open accounts now? This may take a minute.')."')\"><button type=\"submit\" name=\"vr_recalc\" value=\"1\" class=\"vr-btn vr-quiet\">".vr_t('Genberegn nu','Recalculate now')."</button></form></div></div></section>\n";
vr_warn_open_js();
vr_close();
print "</body></html>";
?>
