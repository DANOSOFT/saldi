<?php
// --- includes/structure/mySaleRememberSchema.php --- ver 5.1.1 --- 2026-12-18 ---
// LICENSE: GNU GPL v2 or later. Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// History:
// 20261218 CL/SS SST-815 Created: the table Mit salg keeps remembered sign-ins in (mysale/mySaleRemember.php).

require_once __DIR__ . '/../database/ensureTable.php';

/**
 * The regnskab's mysale_remember table: a remembered sign-in's token as SHA-256, the customer, the password hash it was
 * issued with, and when it expires (Unix time). No change on a repeat. Called from includes/betweenUpdates.php.
 *
 * @return bool true when the table was created or changed
 */
function mysale_remember_schema() {
	return db_ensure_table('mysale_remember', array(
		new DB_ENSURE(DB_ENSURE::TEXT, array('token_hash', 'pw_hash')),
		new DB_ENSURE(DB_ENSURE::INTEGER, array('deb_id')),
		new DB_ENSURE(DB_ENSURE::BIGINT, array('expires')),
	));
}
