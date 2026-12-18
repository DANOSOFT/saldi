<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/structure/mySaleRememberSchema.php --- ver 5.1.1 --- 2026-12-18 ---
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
// Copyright (c) 2026 Danosoft ApS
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
