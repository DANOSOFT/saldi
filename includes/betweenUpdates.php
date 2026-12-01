<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/betweenUpdates.php --- ver 5.1.1 --- 2026.12.01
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
// 20261027 NTR New Release - Moved everything into opdat_5.0.php
// 20261028 CL/LH MB-72: One-time backfill of openpost.udlign_date for settled groups that have none.
// 20261028 CDX/NTR Apply the tekst_key schema migration to both tenant and master databases.
// 20261019 CL/LH MB-73: default 0 for ordrelinjer.leveret.
//                One-time backfill of NULL leveret on sales, credit note and POS lines from their batch_salg delivery records.
// 20261027 CL/LH MB-73 (review): the leveret backfill runs in id windows under a try-lock with a time budget per
//                login (includes/opdat_func/backfillOrderLineDelivered.php) instead of one UPDATE at the first login.
//                The SET DEFAULT check also matches MariaDB, which reports a missing default as the text 'NULL'.
// 20261102 CL/ASR Self-service signup (signup/, doc/signup.md): its master-database tables and the trial columns on regnskab, moved here from the flow's own first-use setup.
//                 Serialized with an advisory lock; a settings flag (system/signup_schema) marks it done.
// 20261110 CDX/NTR Release 5.1.1: move pending migrations into opdat_5.1.php and retain the bounded backfill continuation.
// 20261118 CL/LH Install the tenant Enable Banking schema (includes/opdat_func/ebSchemaInstall.php) idempotently.
// 20261118 CL/LH Delete the removed Aiia integration's OAuth Client ID and Client Secret rows from the master database's settings table (from #877).
// 20261130 CL/LH The automatic AI scan's columns on pool_files (includes/structure/poolScanSchema.php), last in the file.
// 20261201 CDX/NTR Load the pool scan schema helper from includes/structure.

/**
 * Injected by includes/connect.php via the entry page that includes this file:
 * @var string $db_type
 */

// ===== PROTECTED: when a version is cut (see doc/ai/convention_database_changes.md), COPY this =====
// ===== segment into the opdat_<major>.<minor>.php file - do not move it. The moved statements =====
// ===== call these helpers, and this file keeps needing them for the next release. =====
include_once(__DIR__ . '/opdat_func/deleteStaleTekst.php');
// ===== END PROTECTED =====

// guardrails-allow migrations until 2026-12-31 by NTR: 5.1.1 version cut retains the resumable backfill below
// Released MB-73 work can span several logins; keep this continuation outside the version gate.
// It returns immediately once the completion flag is set. Do not move it into a future release gate.
require_once __DIR__ . '/opdat_func/backfillOrderLineDelivered.php';
backfillOrderLineDelivered($db_type);

// 20261118 CL/LH Enable Banking bank feed tables (bank_connections, bank_accounts, bank_transactions, ...).
require_once __DIR__ . '/opdat_func/ebSchemaInstall.php';
if (!ebSchemaReady()) {
	ebEnsureSchema();
}

// 20261118 CL/LH The Aiia bank integration is removed (Enable Banking replaces it, #877), so nothing reads its OAuth client
// credentials any more. They are the 'Client ID' and 'Client Secret' rows with var_grp 'OAuth' in the master database's
// settings table (the Aiia code read them with db_select(..., true)), so they are deleted there. Only those two rows: the
// per-user 'oauth_data' rows and the 'bank_integration' preference rows are left alone. The column check keeps a master
// database whose settings table has no var_grp from failing the login, and looking for the rows first means later logins only read.
$aiiaCredentialsMysql = in_array($db_type, ['mysql', 'mysqli'], true);
$qtxt = "SELECT 1 FROM information_schema.columns WHERE table_name = 'settings' AND column_name = 'var_grp'";
$qtxt.= $aiiaCredentialsMysql ? " AND table_schema = DATABASE()" : " AND table_schema = current_schema()";
if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__, true))) {
	$aiiaCredentialsWhere = "var_grp = 'OAuth' AND var_name IN ('Client ID', 'Client Secret')";
	if (db_fetch_array(db_select("SELECT id FROM settings WHERE $aiiaCredentialsWhere", __FILE__ . " linje " . __LINE__, true))) {
		db_modify("DELETE FROM settings WHERE $aiiaCredentialsWhere", __FILE__ . " linje " . __LINE__, true);
	}
}

// 20261130 CL/LH A document that lands in the pool is read by AI scan on the server (includes/docsIncludes/poolAutoScan.php).
// The columns that queue it and count its tries are added once; the documents already in the pool are not queued.
include_once(__DIR__ . '/structure/poolScanSchema.php');
pool_scan_schema();

?>
