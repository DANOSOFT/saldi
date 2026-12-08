<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/betweenUpdates.php --- ver 5.1.1 --- 2026.12.08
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
// 20261019 CL/LH MB-73: default 0 for ordrelinjer.leveret.
//                One-time backfill of NULL leveret on sales, credit note and POS lines from their batch_salg delivery records.
// 20261020 CL/NTR Convert brugere.ansat_id to integer (nullable, no default) on PostgreSQL and MySQL tenants where it is text/varchar.
// 20261027 CL/LH MB-73 (review): the leveret backfill runs in id windows under a try-lock with a time budget per
//                login (includes/opdat_func/backfillOrderLineDelivered.php) instead of one UPDATE at the first login.
//                The SET DEFAULT check also matches MariaDB, which reports a missing default as the text 'NULL'.
// 20261027 NTR New Release - Moved everything into opdat_5.0.php
// 20261028 CL/LH MB-72: One-time backfill of openpost.udlign_date for settled groups that have none.
// 20261028 CDX/NTR Apply the tekst_key schema migration to both tenant and master databases.
// 20261029 CL/MMR SST-841: rentalperiod.payment_id and payment_url (the Vibrant payment the server created for a booking).
// 20261031 CL/ASR The redesign's migrations for the settings system, users and roles, the audit log and the notification center are appended after master's blocks; they were never in opdat_5.0.php. audit_log is created here too, with opdat_5.0.php's schema, before they add columns to it: a company created at 5.1.0 never runs opdat_5.0.php.
//                 A sentinel comment marks the end of the tekst_key migration, where TekstKeyMigrationTest stops reading.
// 20261031 CL/ASR Texts 7031 (personal text size) and 7021 (checklists lead) reworded; the cached old wording is removed.
// 20261102 CL/ASR Self-service signup (signup/, doc/signup.md): its master-database tables and the trial columns on regnskab, moved here from the flow's own first-use setup.
//                 Serialized with an advisory lock; a settings flag (system/signup_schema) marks it done.
// 20261103 CL/ASR QA: the audit_log indexes on objekt_type/objekt_id are made after all three columns exist (and made later where an earlier login stopped before them); the role tables, the built-in roles and the user migration run under a PostgreSQL advisory lock, so two first logins at once cannot seed the roles twice.
// 20261103 CL/ASR QA round 2: the built-in Kun visning role loses its dangerous keys (settings.backup) once, and role rows for keys no longer in the registry are removed.
// 20261104 CL/ASR The batch/expiry tools moved to Varerapport: the built-in Lager role gets Se Oversigt, the expiry warning and news, and the built-in Indkøb role loses the expiry warning, once and only where their Oversigt keys are still the old defaults.
// 20261104 CL/ASR QA round 3: the PostgreSQL advisory lock now also covers the settings migrations up to the stale texts, so two first logins at once cannot insert the same settings flag twice.
//                 The one-time role changes at the end of the file run under the same lock, check their flag again once they hold it, and run in one transaction with their flag.
//                 Text 7815 (the restore's warning about a backup of another ledger) is reworded; the cached old wording is removed.
// 20261104 CL/ASR QA round 3: the till account per currency is copied once from the tab list in grupper VK box4 to the settings rows VK/till_account_<currency> per till (includes/opdat_func/migrateTillAccounts.php), so switching the currency on in the till no longer loses it.
//                 box4 is left as it is, and a till that already has a row for the currency keeps it.
// 20261104 CL/MMR SST-841 CodeRabbit (PR #969): the rentalperiod table and column lookups only look at the active schema (current_schema() / DATABASE()).
// 20261105 CL/ASR The one-time role changes and the till account copy are moved up before master's MB-73 block, so MB-73 and the signup block stay at the end.
//                 OrderLineDeliveredBackfillTest runs the file from MB-73 to the end with stubbed database functions.
// 20261110 CL/MMR SST-841 CodeRabbit (PR #969): PostgreSQL adds the rentalperiod columns with IF NOT EXISTS, so two first logins at once cannot fail.
//                 MySQL adds them under a per-database GET_LOCK and reads the columns again while holding it.
// 20261110 CDX/NTR Release 5.1.1: move pending migrations into opdat_5.1.php and retain the bounded backfill continuation.
// 20261111 CL/ASR SD-731: the operator panel's master-database tables (includes/structure/operatorPanelSchema.php), last in the file.
// 20261113 CDX/NTR Keep pending roles and settings migrations after the released 5.1.1 backfill continuation.
// 20261113 CDX/NTR Use shared update dialect helpers for schema filters, column definitions, index lookups and integer conversions.
// 20261113 CDX/NTR Name the built-in role flag is_built_in and rename existing system columns before role seeding.
// 20261118 CL/MMR SST-841 (master merge): the rentalperiod payment-column block is the last entry again, after the roles/settings migrations master's 5.1.1 work placed after the backfill continuation.
// 20261118 CL/MMR SST-841 Codex round 22: the MySQL lock result of the rentalperiod block is read through ifset().
// 20261124 CDX/NTR Use shared database compatibility helpers and the operator-panel structure include.
// 20261130 CL/MMR SST-841 (master merge): the rentalperiod payment-column block stays the last entry, after the SD-731 operator-panel block.
// 20261202 CL/MMR SST-841 Review (PR #969): the rentalperiod column lookup names its column (AS column_name), as MySQL 8.0 returns COLUMN_NAME in upper case.
// 20261120 CL/PS Self-service signup: signup_pending gets the source columns (utm_*, gclid, gbraid, wbraid, referrer, landing).
// 20261208 CL/PS Master merge: the signup source-column block sits before the rentalperiod block, which stays the last entry.

/**
 * Injected by includes/connect.php via the entry page that includes this file:
 * @var string $db_type
 */

// ===== PROTECTED: when a version is cut (see doc/ai/convention_database_changes.md), COPY this =====
// ===== segment into the opdat_<major>.<minor>.php file - do not move it. The moved statements =====
// ===== call these helpers, and this file keeps needing them for the next release. =====
include_once(__DIR__ . '/opdat_func/deleteStaleTekst.php');
// guardrails-allow migrations until 2026-12-31 by NTR: helper must load before the existing roles/settings migrations; dialect extraction preserves their order
require_once __DIR__ . '/opdat_func/databaseDialect.php';
// guardrails-allow migrations until 2026-12-31 by NTR: rename the existing role flag before perm_ensure_default_roles reads is_built_in
require_once __DIR__ . '/opdat_func/migrateRoleBuiltInFlag.php';
// ===== END PROTECTED =====

// guardrails-allow migrations until 2026-12-31 by NTR: 5.1.1 version cut retains the resumable backfill below
// Released MB-73 work can span several logins; keep this continuation outside the version gate.
// It returns immediately once the completion flag is set. Do not move it into a future release gate.
require_once __DIR__ . '/opdat_func/backfillOrderLineDelivered.php';
backfillOrderLineDelivered($db_type);

// 20261002 Sawaneh Text 5646 (no active fiscal year) named the old "System » Indstillinger" menu. Rows still holding the
// old wording are removed so findtekst() re-seeds them from tekster.csv; edited texts are left alone.
foreach (array('Aktivér et regnskabsår under System » Indstillinger » Regnskabsår', 'Activate a fiscal year under System » Settings » Fiscal year', 'Aktiver et regnskapsår under System » Innstillinger » Regnskapsår') as $gammel5646) {
	db_modify("delete from tekster where tekst_id = '5646' and tekst = '" . db_escape_string($gammel5646) . "'", __FILE__ . " linje " . __LINE__);
}

// 20261016 Sawaneh Review (PR #803): every information_schema check of ours filters on the schema, as master's newer
//                  blocks do: on MySQL the view spans every database the user can see, so the first tenant's tables
//                  would hide the others' missing ones.
$sawanehSchema = opdat_schema_filter($db_type);

// 20260916 Sawaneh Roles & permissions (user/settings system spec, part 2): roles,
// role_permissions, brugere.role_id and the audit log. Built-in roles are seeded and users
// holding every legacy right get the Administrator role; see includes/permissions.php.
$sawanehMysql = opdat_is_mysql($db_type);
$sawanehId = opdat_id_column($db_type);
$sawanehNow = opdat_timestamp_column($db_type);
// One login at a time creates the role tables, seeds the built-in roles and migrates the users (released after the settings migrations below).
// A session lock: it also ends with the connection if a statement stops the login.
if (!$sawanehMysql) {
	db_select("select pg_advisory_lock(hashtext('saldi_roles_migration'))", __FILE__ . " linje " . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='roles'" . $sawanehSchema;
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "CREATE TABLE roles (
		$sawanehId,
		role_key varchar(30),
		navn varchar(80) NOT NULL,
		beskrivelse text,
		is_built_in boolean DEFAULT false,
		oprettet $sawanehNow)";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}
// Existing tenants must be upgraded before perm_ensure_default_roles() reads is_built_in below.
migrateRoleBuiltInFlag($db_type);
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='role_permissions'" . $sawanehSchema;
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "CREATE TABLE role_permissions (
		role_id integer NOT NULL,
		permission_key varchar(60) NOT NULL,
		level varchar(5) NOT NULL,
		PRIMARY KEY (role_id, permission_key))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='brugere' AND column_name='role_id'" . $sawanehSchema;
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	db_modify("ALTER TABLE brugere ADD COLUMN role_id integer", __FILE__ . " linje " . __LINE__);
}

// 20261016 Sawaneh Review (PR #803): the table is created by master's SD-724 block just above (both engines, DATETIME on
//                  MySQL); our create, Postgres-only, is gone. The column additions below still run on older tables.
// 20261031 CL/ASR Depends on audit_log. Master's SD-724 create (20261003/20261004 CL/SZ) moved to includes/opdat_5.0.php at
//                 the 5.1.0 cut, and that file never runs for a company created at 5.1.0 or later (includes/opretfunc.php
//                 stamps the current version and creates no audit_log), so the ALTER TABLE audit_log below would stop its
//                 login. The same create, with opdat_5.0.php's schema, is repeated here; it is skipped where the table exists.
$auditLogMysql = opdat_is_mysql($db_type);
$auditLogId = opdat_id_column($db_type);
$auditLogTimestamp = opdat_timestamp_column($db_type, true);
$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_name = 'audit_log'";
$qtxt .= opdat_schema_filter($db_type);
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	if ($auditLogMysql) {
		db_modify("CREATE TABLE IF NOT EXISTS audit_log (
			$auditLogId,
			tidspunkt $auditLogTimestamp,
			bruger_id INTEGER,
			brugernavn VARCHAR(80),
			handling VARCHAR(60) NOT NULL,
			objekt_type VARCHAR(30),
			objekt_id VARCHAR(60),
			detaljer TEXT,
			ip VARCHAR(45),
			kilde VARCHAR(30),
			INDEX audit_log_tidspunkt_idx (tidspunkt),
			INDEX audit_log_bruger_idx (bruger_id),
			INDEX audit_log_objekt_idx (objekt_type, objekt_id)
		)", __FILE__ . " linje " . __LINE__);
	} else {
		db_modify("CREATE TABLE IF NOT EXISTS audit_log (
			$auditLogId,
			tidspunkt $auditLogTimestamp,
			bruger_id INTEGER,
			brugernavn VARCHAR(80),
			handling VARCHAR(60) NOT NULL,
			objekt_type VARCHAR(30),
			objekt_id VARCHAR(60),
			detaljer TEXT,
			ip VARCHAR(45),
			kilde VARCHAR(30)
		)", __FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX IF NOT EXISTS audit_log_tidspunkt_idx ON audit_log (tidspunkt)", __FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX IF NOT EXISTS audit_log_bruger_idx ON audit_log (bruger_id)", __FILE__ . " linje " . __LINE__);
		db_modify("CREATE INDEX IF NOT EXISTS audit_log_objekt_idx ON audit_log (objekt_type, objekt_id)", __FILE__ . " linje " . __LINE__);
	}
}

include_once(__DIR__ . "/permissions.php");
perm_ensure_default_roles();

// 20260927 Sawaneh Notification center (topbar spec §3.2): notifications + per-user read state.
// 20261002 Sawaneh Most companies already hold an older, unused table of the same name (id, msg, read_status; from
// admin/opret.php and opdat_4.0.php, all its readers are commented out). The new table is recognised by its 'type'
// column; the old one is kept under another name, so nothing is deleted.
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='notifications' and column_name='type'" . $sawanehSchema;
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='notifications'" . $sawanehSchema;
	if (db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$legacyName = 'notifications_legacy';
		if (db_fetch_array(db_select("SELECT column_name FROM information_schema.columns WHERE table_name='$legacyName'" . $sawanehSchema, __FILE__ . " linje " . __LINE__))) {
			$legacyName .= '_' . date('YmdHis');
		}
		db_modify("ALTER TABLE notifications RENAME TO $legacyName", __FILE__ . " linje " . __LINE__);
		if (!opdat_is_mysql($db_type)) {
			// The old key and sequence keep the names the new table wants.
			db_modify("ALTER INDEX IF EXISTS notifications_pkey RENAME TO {$legacyName}_pkey", __FILE__ . " linje " . __LINE__);
			db_modify("ALTER SEQUENCE IF EXISTS notifications_id_seq RENAME TO {$legacyName}_id_seq", __FILE__ . " linje " . __LINE__);
		}
	}
	$qtxt = "CREATE TABLE notifications (
		$sawanehId,
		user_id integer,
		type varchar(30) NOT NULL,
		title text,
		body text,
		link text,
		created $sawanehNow,
		expires date,
		source_key varchar(80))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	if (!opdat_is_mysql($db_type)) {
		db_modify("DROP INDEX IF EXISTS notifications_user_idx", __FILE__ . " linje " . __LINE__);
	}
	db_modify("CREATE INDEX notifications_user_idx ON notifications (user_id, created)", __FILE__ . " linje " . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='notification_read'" . $sawanehSchema;
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	$qtxt = "CREATE TABLE notification_read (
		notification_id integer NOT NULL,
		user_id integer NOT NULL,
		read_at $sawanehNow,
		PRIMARY KEY (notification_id, user_id))";
	db_modify($qtxt, __FILE__ . " linje " . __LINE__);
}

// 20260929 Sawaneh Settings redesign phase 4a: the change history of a settings section (spec §8.12)
// reads setting_key / section / old_value / new_value from audit_log, and the PoS licence becomes a
// real flag (decision 9): set to 'on' where the installation has the PoS module today.
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='audit_log' and column_name='setting_key'" . $sawanehSchema;
// Each column guarded on its own (review, PR #803): a login that died after the first ALTER must not leave the rest out.
foreach (array('setting_key' => 'varchar(120)', 'section' => 'varchar(80)', 'old_value' => 'text', 'new_value' => 'text') as $auditCol => $auditType) {
	$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='audit_log' and column_name='$auditCol'" . $sawanehSchema;
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		db_modify("ALTER TABLE audit_log ADD COLUMN $auditCol $auditType", __FILE__ . " linje " . __LINE__);
		if ($auditCol === 'section') {
			db_modify("CREATE INDEX audit_log_section_idx ON audit_log (section, id)", __FILE__ . " linje " . __LINE__);
		}
	}
}
$qtxt = "select id from settings where var_grp = 'system' and var_name = 'pos_licence'";
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__)) && file_exists(__DIR__ . "/../debitor/pos_ordre.php")) {
	db_modify("insert into settings (var_grp, var_name, var_value, var_description, user_id) values ('system', 'pos_licence', 'on', 'PoS licence flag, set by the operator', 0)", __FILE__ . " linje " . __LINE__);
}

// 20260929 Sawaneh Roles stage 2 (Requirements_roles_stage2_EN.md §3): the audit log records what was
// changed (objekt_type, objekt_id) and from where (kilde); brugere.status is taken into use (closed users).
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='audit_log' and column_name='objekt_type'" . $sawanehSchema;
foreach (array('objekt_type' => 'varchar(30)', 'objekt_id' => 'varchar(60)', 'kilde' => 'varchar(30)') as $auditCol => $auditType) {
	$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='audit_log' and column_name='$auditCol'" . $sawanehSchema;
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		db_modify("ALTER TABLE audit_log ADD COLUMN $auditCol $auditType", __FILE__ . " linje " . __LINE__);
	}
}
// The indexes once all three columns exist (the objekt_id index cannot be made before its column).
foreach (array('audit_log_bruger_idx' => 'bruger_id', 'audit_log_objekt_idx' => 'objekt_type, objekt_id') as $auditIdx => $auditIdxCols) {
	$qtxt = opdat_index_query($db_type, 'audit_log', $auditIdx);
	if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		db_modify("CREATE INDEX $auditIdx ON audit_log ($auditIdxCols)", __FILE__ . " linje " . __LINE__);
	}
}
// 20261003 Sawaneh Aligned with the roles spec §3 so the document-pool work (SD-724) shares the table: handling 60 wide,
// tidspunkt not null. Runs once; a table made by SD-724 already looks like this.
$qtxt = "SELECT character_maximum_length AS character_maximum_length FROM information_schema.columns WHERE table_name='audit_log' and column_name='handling'" . $sawanehSchema;
// PostgreSQL syntax: only a table from before SD-724 can be narrower, and such a table only exists on PostgreSQL.
if (!$sawanehMysql && ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) && (int) $r['character_maximum_length'] > 0 && (int) $r['character_maximum_length'] < 60) {
	db_modify("ALTER TABLE audit_log ALTER COLUMN handling TYPE varchar(60)", __FILE__ . " linje " . __LINE__);
	db_modify("UPDATE audit_log SET tidspunkt = now() WHERE tidspunkt IS NULL", __FILE__ . " linje " . __LINE__);
	db_modify("ALTER TABLE audit_log ALTER COLUMN tidspunkt SET NOT NULL", __FILE__ . " linje " . __LINE__);
}
$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name='brugere' and column_name='status'" . $sawanehSchema;
if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	db_modify("ALTER TABLE brugere ADD COLUMN status boolean", __FILE__ . " linje " . __LINE__);
}

// 20260930 Sawaneh Roles stage 2 (§6.2): every user without a role gets one; other rights patterns become
// custom roles, kept for review on the dashboard. Last in the file, after the audit_log columns exist.
perm_migrate_users();

// 20260930 Sawaneh Audit log for administrators only (Adam 2026-09-30): the read level the built-in Bogholder and
// Revisor roles got on 2026-09-30 is taken back once. Custom roles are left as their administrator set them.
$qtxt = "select id from settings where var_grp = 'permissions' and var_name = 'audit_admin_only'";
if (perm_tables_ready() && !db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	db_modify("delete from role_permissions where permission_key = 'settings.audit.read' and role_id in (select id from roles where role_key in ('bogholder', 'revisor'))", __FILE__ . " linje " . __LINE__);
	db_modify("insert into settings (var_grp, var_name, var_value, var_description, user_id) values ('permissions', 'audit_admin_only', '" . date('Ymd') . "', 'Audit log read removed from Bogholder and Revisor', 0)", __FILE__ . " linje " . __LINE__);
}

// 20261001 Sawaneh Settings redesign §7.2: one row per setting. Duplicates are merged (removed rows kept in
// settings_removed) and the unique index is added once; after that only the index lookup runs.
include_once(__DIR__ . "/settings/uniqueIndex.php");
settings_unique_migrate();

// 20261002 Sawaneh Risk review R9: the same for the settings arts of grupper (removed rows kept in grupper_removed).
include_once(__DIR__ . "/settings/grupperIndex.php");
grupper_unique_migrate();

// 20261003 Sawaneh G6.3 (05b bug 45): the payment-list mail text used its own spelling of the key; one spelling for all mail texts.
// Read first, then update by id: MySQL refuses an UPDATE that selects from its own table (error 1093).
if (!db_fetch_array(db_select("select id from settings where var_grp = 'paylist' and var_name = 'mailText'", __FILE__ . " linje " . __LINE__))) {
	$q = db_select("select id from settings where var_grp = 'paylist' and var_name = 'mailtext'", __FILE__ . " linje " . __LINE__);
	while ($r = db_fetch_array($q)) {
		db_modify("update settings set var_name = 'mailText' where id = " . (int) $r['id'], __FILE__ . " linje " . __LINE__);
	}
}

// 20261002 Sawaneh Settings 4b (G5.7): the packaging tables are created here when the module is on, not when a page
// renders (spec P5). G2.5: paymentDays was written under 'payment' but only read under 'payment_list'; copied once.
// 20261005 Sawaneh Settings 4c (§8.2): grupper.inaktiv - rows that are in use are hidden from choice lists instead of deleted.
if (!db_fetch_array(db_select("select column_name from information_schema.columns where table_name = 'grupper' and column_name = 'inaktiv'" . $sawanehSchema, __FILE__ . " linje " . __LINE__))) {
	db_modify("alter table grupper add column inaktiv boolean default false", __FILE__ . " linje " . __LINE__);
}
// 20261004 Sawaneh When the new settings first ran here (settings_ui/landed_at): the transition banner is shown to users
//                  with activity from before that moment only (settings redesign §8.10).
if (!db_fetch_array(db_select("select id from settings where var_grp = 'settings_ui' and var_name = 'landed_at'", __FILE__ . " linje " . __LINE__))) {
	db_modify("insert into settings (var_grp, var_name, var_value, var_description, user_id) values ('settings_ui', 'landed_at', '" . date('Y-m-d H:i:s') . "', 'First login after the settings redesign', 0)", __FILE__ . " linje " . __LINE__);
}
// 20261004 Sawaneh G9.2 (B-D5): the Danske Fragtmænd settings get their own group; debitor/ordre.php reads both until 4f.
db_modify("update settings set var_grp = 'DFM' where var_grp = 'GLS' and var_name like 'dfm\\_%'", __FILE__ . " linje " . __LINE__);
// 20261004 Sawaneh The packaging tables are created for every company (idempotent), so switching the module on in
// settings only sets the flag (spec §7.5: no DDL in save handlers) and works before the next login.
include_once(__DIR__ . "/emballage_schema.php");
ensure_emballage_schema();
if (!db_fetch_array(db_select("select id from settings where var_grp = 'payment_list' and var_name = 'paymentDays'", __FILE__ . " linje " . __LINE__))) {
	$r = db_fetch_array(db_select("select var_value from settings where var_grp = 'payment' and var_name = 'paymentDays' and coalesce(var_value, '') <> ''", __FILE__ . " linje " . __LINE__));
	if ($r) {
		db_modify("insert into settings (var_grp, var_name, var_value, var_description, user_id) values ('payment_list', 'paymentDays', '" . db_escape_string((string) $r['var_value']) . "', 'Default payment days', 0)", __FILE__ . " linje " . __LINE__);
	}
}

// 20261020 CL/NTR brugere.ansat_id must be integer (it references ansatte.id); older tenants have text/varchar.
// Blank values become NULL so the conversion cannot fail on them. Idempotent: only runs while the column is still a text type.
$ansatIdSchema = opdat_schema_filter($db_type);
$ansatIdType = db_fetch_array(db_select("select data_type as data_type from information_schema.columns where table_name = 'brugere' and column_name = 'ansat_id'$ansatIdSchema", __FILE__ . " linje " . __LINE__));
if ($ansatIdType && in_array(strtolower($ansatIdType['data_type']), ['text', 'character varying', 'varchar', 'char', 'tinytext', 'mediumtext', 'longtext'], true)) {
	foreach (opdat_nullable_integer_queries($db_type, 'brugere', 'ansat_id') as $qtxt) {
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
}

// 20261031 CL/ASR Text 7031 (help for the personal text size) promised all text, but the size only applies to the topbar,
// Oversigt and Indstillinger. Rows still holding the old wording are removed so findtekst() re-seeds the new one.
deleteStaleTekst(7031, array(
	'Gør al tekst ca. 11 % større. Browserens egen zoom virker oveni.',
	"Makes all text about 11 % larger. The browser's own zoom works on top.",
	'Gjør all tekst ca. 11 % større. Nettleserens egen zoom virker i tillegg.',
));

// 20261031 CL/ASR Text 7021 (lead of sager/tjeklister.php) said the checklists had moved out of Indstillinger; they are reached
// from Indstillinger > Organisation again, so the sentence is dropped.
deleteStaleTekst(7021, array(
	'Tjeklister til sager: faser, grupper og tjekpunkter. Flyttet hertil fra Indstillinger.',
	'Checklists for cases: phases, groups and check points. Moved here from Settings.',
	'Sjekklister for saker: faser, grupper og sjekkpunkter. Flyttet hit fra Innstillinger.',
));
// 20261104 CL/ASR Text 7815 (admin/restore.php) called a backup of a ledger with another name one of ANOTHER company; it compares
// ledger names, so it now says that. Rows still holding the old wording are removed so findtekst() re-seeds the new one.
deleteStaleTekst(7815, array(
	'Sikkerhedskopien er fra et ANDET firma: %s. Dette regnskab hedder %s. Gendanner du, bliver regnskabets data erstattet af det andet firmas data.',
	"The backup is from ANOTHER company: %s. This ledger is called %s. If you restore, the data of this ledger will be replaced by the other company's data.",
	'Sikkerhetskopien er fra et ANNET firma: %s. Dette regnskapet heter %s. Hvis du gjenoppretter, blir regnskapets data erstattet av det andre firmaets data.',
));
// 20261104 CL/ASR The lock taken before the role tables ends here: the one-time settings rows above (landed_at, paymentDays) cannot be
// inserted twice by two first logins at once. The one-time role changes below take the lock again for their own section,
// and the time-budgeted MB-73 backfill after them has its own try-lock.
if (!$sawanehMysql) {
	db_select("select pg_advisory_unlock(hashtext('saldi_roles_migration'))", __FILE__ . " linje " . __LINE__);
}

// 20261103 CL/ASR QA round 2 (restricted roles): the built-in Kun visning role got read on every key with a legacy position,
// dangerous ones too, and read on Sikkerhedskopi (settings.backup) let it create a full backup. Its dangerous rows are removed
// once and the rights strings of its users rendered again. Role rows for keys that have left the registry
// (dashboard.block.suggestions, 1 Nov 2026) are removed in the same step. Flagged in settings, like audit_admin_only above.
include_once(__DIR__ . "/permissions.php");
// 20261104 CL/ASR QA round 3: the one-time role changes below run one login at a time (the flag is read once the lock is held)
// and each in one transaction with its flag, so a login that stops halfway leaves the role as it was.
if (!$sawanehMysql) {
	db_select("select pg_advisory_lock(hashtext('saldi_roles_migration'))", __FILE__ . " linje " . __LINE__);
}
$qtxt = "select id from settings where var_grp = 'permissions' and var_name = 'readonly_no_dangerous'";
if (perm_tables_ready() && !db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	transaktion('begin');
	$permDangerous = array();
	$permKnown = array();
	foreach (permission_registry() as $permKey => $permDef) {
		$permKnown[] = "'" . db_escape_string($permKey) . "'";
		if (!empty($permDef['dangerous'])) {
			$permDangerous[] = "'" . db_escape_string($permKey) . "'";
		}
	}
	$r = db_fetch_array(db_select("select id from roles where role_key = 'kunvisning'", __FILE__ . " linje " . __LINE__));
	if ($r && $permDangerous) {
		db_modify("delete from role_permissions where role_id = " . (int) $r['id'] . " and permission_key in (" . implode(', ', $permDangerous) . ")", __FILE__ . " linje " . __LINE__);
		perm_sync_role((int) $r['id']);
	}
	db_modify("delete from role_permissions where permission_key not in (" . implode(', ', $permKnown) . ")", __FILE__ . " linje " . __LINE__);
	db_modify("insert into settings (var_grp, var_name, var_value, var_description, user_id) values ('permissions', 'readonly_no_dangerous', '" . date('Ymd') . "', 'Dangerous keys removed from Kun visning, unknown keys from all roles', 0)", __FILE__ . " linje " . __LINE__);
	transaktion('commit');
}

// 20261104 CL/ASR The expiry report, batch overview, sales by postcode and item trace moved from Debitorrapport (right 12) to
// Varerapport (right 15, lager.rapporter; owner, 4 Nov 2026), and the expiry warning in the bell with them. In the built-in
// roles the warning (dashboard.block.expiry) now goes with lager.rapporter: Lager gets Se Oversigt, the warning and news,
// Indkøb loses the warning. Applied once, to a stored built-in role only while its Oversigt keys are still the old defaults
// (Lager none, Indkøb view, warning and news), and the rights strings of its users are rendered again. Flagged in settings.
include_once(__DIR__ . "/permissions.php");
$qtxt = "select id from settings where var_grp = 'permissions' and var_name = 'stock_reports_lager_rapporter'";
if (perm_tables_ready() && !db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
	transaktion('begin');
	// role_key => array(Oversigt keys of the old default (sorted), keys to add at read, keys to remove)
	$permStockRoles = array(
		'lager'   => array(array(), array('dashboard.view', 'dashboard.block.expiry', 'dashboard.block.news'), array()),
		'indkoeb' => array(array('dashboard.block.expiry', 'dashboard.block.news', 'dashboard.view'), array(), array('dashboard.block.expiry')),
	);
	foreach ($permStockRoles as $permRoleKey => $permChange) {
		$permRole = db_fetch_array(db_select("select id from roles where role_key = '$permRoleKey'", __FILE__ . " linje " . __LINE__));
		if (!$permRole) {
			continue;
		}
		$permRoleId = (int) $permRole['id'];
		$permDash = array();
		$permQ = db_select("select permission_key from role_permissions where role_id = $permRoleId and permission_key like 'dashboard.%'", __FILE__ . " linje " . __LINE__);
		while ($permRow = db_fetch_array($permQ)) {
			$permDash[] = (string) $permRow['permission_key'];
		}
		sort($permDash, SORT_STRING);
		if ($permDash !== $permChange[0]) {
			continue; // changed by an administrator (or already the new default): left as it is
		}
		foreach ($permChange[1] as $permKey) {
			db_modify("insert into role_permissions (role_id, permission_key, level) values ($permRoleId, '" . db_escape_string($permKey) . "', 'read')", __FILE__ . " linje " . __LINE__);
		}
		foreach ($permChange[2] as $permKey) {
			db_modify("delete from role_permissions where role_id = $permRoleId and permission_key = '" . db_escape_string($permKey) . "'", __FILE__ . " linje " . __LINE__);
		}
		perm_sync_role($permRoleId);
	}
	db_modify("insert into settings (var_grp, var_name, var_value, var_description, user_id) values ('permissions', 'stock_reports_lager_rapporter', '" . date('Ymd') . "', 'Expiry warning moved to the roles with Varerapport (Lager in, Indkoeb out)', 0)", __FILE__ . " linje " . __LINE__);
	transaktion('commit');
}
if (!$sawanehMysql) {
	db_select("select pg_advisory_unlock(hashtext('saldi_roles_migration'))", __FILE__ . " linje " . __LINE__);
}

// 20261104 CL/ASR Decision 22 (2026-10-09) moved the till account per currency from the tab list in grupper VK box4
// (index kasse-1, the old POS settings page) to settings VK/till_account_<currency> per till (pos_id), and made box4
// the "used in the till" flag. Saving that flag ('1'/'0') overwrites a list, so the accounts are copied to the new
// rows once, under a lock and in one transaction with the flag system/vk_till_accounts_migrated. box4 is not changed:
// findBoxSale() and posbogfor() read the new rows first and the list only while no row is stored.
require_once __DIR__ . '/opdat_func/migrateTillAccounts.php';
migrateTillAccounts($db_type);

// 20261111 CL/ASR SD-731 operator panel: its tables live in the master database. operator_panel_schema() uses the master
// connection ($global = true) and runs once per master (settings flag 'operator_panel_schema'); later logins only read the flag.
// It only runs in a real login, where $db and $sqdb are set (not in a test that evaluates this file), and only on PostgreSQL.
if (isset($GLOBALS['db'], $GLOBALS['sqdb'])) {
	// guardrails-allow migrations until 2026-12-31 by NTR: relocate the existing schema include without changing migration order
	include_once(__DIR__ . '/structure/operatorPanelSchema.php');
	operator_panel_schema();
}

// 20261120 CL/PS Self-service signup: where a signup came from (doc/signup.md, "Kilde"). The website's form sends the
// visit's campaign parameters (utm_*), Google Ads click ids (gclid/gbraid/wbraid, only with consent to marketing), the
// referring site and the first page, and signup_pending keeps them, so trials can be followed to paying customers per
// channel. Master only, from any tenant's login, under the same lock as the 5.1.1 signup block; once done a master
// settings flag (system/signup_kilde_schema) makes it a single query per login. Until then signup_create_pending()
// stores a signup without these columns.
if (isset($GLOBALS['db'], $GLOBALS['sqdb']) && $GLOBALS['db'] !== $GLOBALS['sqdb']) {
	$signupKildeFlag = "SELECT var_value FROM settings WHERE var_grp = 'system' AND var_name = 'signup_kilde_schema'";
	if (!db_fetch_array(db_select($signupKildeFlag, __FILE__ . " linje " . __LINE__, true))) {
		$signupKildeMysql = opdat_is_mysql($db_type);
		$signupKildeLock = $signupKildeMysql ? "GET_LOCK('saldi:signup_schema', 30)" : "pg_advisory_lock(hashtext('saldi:signup_schema'))";
		$signupKildeUnlock = $signupKildeMysql ? "RELEASE_LOCK('saldi:signup_schema')" : "pg_advisory_unlock(hashtext('saldi:signup_schema'))";
		$signupKildeLocked = db_fetch_array(db_select("SELECT $signupKildeLock AS acquired", __FILE__ . " linje " . __LINE__, true));
		// A MySQL lock timeout skips the block; the next login tries again.
		if (!$signupKildeMysql || (int) ifset($signupKildeLocked, 'acquired', 0) === 1) {
			try {
				// Another login may have finished it while this one waited for the lock, and the table only exists once the 5.1.1 block has run.
				$qtxt = "SELECT table_name FROM information_schema.tables WHERE table_name = 'signup_pending'" . opdat_schema_filter($db_type);
				if (!db_fetch_array(db_select($signupKildeFlag, __FILE__ . " linje " . __LINE__, true)) && db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__, true))) {
					$signupKildeColumns = array(
						'utm_source' => 100, 'utm_medium' => 100, 'utm_campaign' => 150, 'utm_term' => 150, 'utm_content' => 150,
						'gclid' => 200, 'gbraid' => 200, 'wbraid' => 200, 'referrer' => 100, 'landing' => 200,
					);
					foreach ($signupKildeColumns as $signupKildeColumn => $signupKildeLength) {
						$qtxt = "SELECT column_name FROM information_schema.columns WHERE table_name = 'signup_pending' AND column_name = '$signupKildeColumn'" . opdat_schema_filter($db_type);
						if (!db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__, true))) {
							db_modify("ALTER TABLE signup_pending ADD COLUMN $signupKildeColumn VARCHAR($signupKildeLength)", __FILE__ . " linje " . __LINE__, true);
						}
					}
					$qtxt = "INSERT INTO settings (var_name, var_grp, var_value, var_description) VALUES ('signup_kilde_schema', 'system', '1', ";
					$qtxt.= "'Self-service signup: source columns on signup_pending (includes/betweenUpdates.php, 20261120)')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__, true);
				}
			} finally {
				db_select("SELECT $signupKildeUnlock", __FILE__ . " linje " . __LINE__, true);
			}
		}
	}
}

// 20261029 CL/MMR SST-841: rentalperiod.payment_id and payment_url hold the Vibrant payment the server created for
// a booking, so only that payment can approve it. Only accounts that use the rental module (the table exists) get
// the columns; the login-free booking pages only check for them (includes/vibrantPayment.php).
// Both lookups are limited to the active schema, as a rentalperiod table in another schema must not decide it.
// Two first logins at the same moment can both find them missing: PostgreSQL adds them with IF NOT EXISTS, MySQL
// (no IF NOT EXISTS) takes a per-database lock and reads the columns again while holding it. A MySQL login that does
// not get the lock in time leaves the columns to the next login.
if (isset($db) && is_string($db) && $db !== '') {
	$rentalMysql = in_array($db_type, ['mysql', 'mysqli'], true);
	$rentalSchema = $rentalMysql ? "table_schema = DATABASE()" : "table_schema = current_schema()";
	$rentalTable = db_fetch_array(db_select(
		"SELECT table_name FROM information_schema.tables WHERE $rentalSchema AND table_name = 'rentalperiod'",
		__FILE__ . " linje " . __LINE__
	));
	if ($rentalTable) {
		$rentalWanted = array('payment_id' => 'varchar(100)', 'payment_url' => 'varchar(500)');
		// MySQL 8.0 returns information_schema columns in upper case (COLUMN_NAME) unless they are named in the query
		$rentalColumnsQuery = "SELECT column_name AS column_name FROM information_schema.columns WHERE $rentalSchema AND table_name = 'rentalperiod'";
		$rentalColumns = array();
		$q = db_select($rentalColumnsQuery, __FILE__ . " linje " . __LINE__);
		while ($q && $r = db_fetch_array($q)) {
			$rentalColumns[] = $r['column_name'];
		}
		$rentalMissing = array_diff(array_keys($rentalWanted), $rentalColumns);
		if ($rentalMissing && !$rentalMysql) {
			foreach ($rentalMissing as $column) {
				db_modify("ALTER TABLE rentalperiod ADD COLUMN IF NOT EXISTS $column $rentalWanted[$column]", __FILE__ . " linje " . __LINE__);
			}
		} elseif ($rentalMissing) {
			$rentalLock = "CONCAT('saldi:rental_payment:', MD5(DATABASE()))";
			$rentalLocked = db_fetch_array(db_select("SELECT GET_LOCK($rentalLock, 30) AS acquired", __FILE__ . " linje " . __LINE__));
			if ((int)ifset($rentalLocked, 'acquired', 0) === 1) {
				try {
					// Another login may have added them while this one waited for the lock.
					$rentalColumns = array();
					$q = db_select($rentalColumnsQuery, __FILE__ . " linje " . __LINE__);
					while ($q && $r = db_fetch_array($q)) {
						$rentalColumns[] = $r['column_name'];
					}
					foreach (array_diff(array_keys($rentalWanted), $rentalColumns) as $column) {
						db_modify("ALTER TABLE rentalperiod ADD COLUMN $column $rentalWanted[$column]", __FILE__ . " linje " . __LINE__);
					}
				} finally {
					db_select("SELECT RELEASE_LOCK($rentalLock)", __FILE__ . " linje " . __LINE__);
				}
			}
		}
	}
}

?>
