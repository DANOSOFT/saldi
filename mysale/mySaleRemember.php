<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- mysale/mySaleRemember.php --- ver 5.1.1 --- 2026-12-18 ---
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
// Mit salg's «remember me»: a customer who signed in with their password stays signed in on that browser for 30 days,
// also after the PHP session has ended (the server removes idle sessions after about 24 minutes, and a phone drops the
// session cookie when it closes the browser). The cookie holds the regnskab and a random token; the regnskab's
// mysale_remember table holds the token's SHA-256 with the customer and their password hash at sign-in. A token is
// valid only for that customer of that regnskab, until it expires, while the password is unchanged, and until «Log af».
// History:
// 20261218 CL/SS SST-815 Created.
//                Claude review: «Log af» forgets the sign-in also from a page whose session has ended, and selects the regnskab's database first (MySQL).
//                A new password sign-in replaces the browser's earlier remembered sign-in.

require_once __DIR__ . '/../includes/database/compatibility.php'; // db_table_exists()

/** @return string */
function mySaleRememberCookieName() {
	return 'mySaleRemember';
}

/** @return int seconds a sign-in is remembered */
function mySaleRememberLifetime() {
	return 30 * 86400;
}

/**
 * The regnskab and token in a remember cookie, or null when the value is not one.
 *
 * @param mixed $cookie
 * @return array{db: string, token: string}|null
 */
function mySaleRememberParse($cookie) {
	if (!is_string($cookie) || !preg_match('/\A([A-Za-z0-9_]{1,63})\|([0-9a-f]{64})\z/', $cookie, $m)) {
		return null;
	}
	return array('db' => $m[1], 'token' => $m[2]);
}

/**
 * Store a new remembered sign-in in the regnskab the connection is on, and return the cookie value for it.
 * Expired rows go at the same time. Null when the regnskab doesn't have the table yet (betweenUpdates.php adds it
 * at the next staff login); the customer is then signed in for the session only, as before.
 *
 * @param int    $accountId    adresser.id of the customer
 * @param string $db           the regnskab's database
 * @param string $passwordHash adresser.password the customer signed in with
 * @param int    $now
 * @return string|null
 */
function mySaleRememberIssue($accountId, $db, $passwordHash, $now) {
	if ((int)$accountId < 1 || (string)$passwordHash === '' || !mySaleRememberParse("$db|" . str_repeat('0', 64)) || !db_table_exists('mysale_remember')) {
		return null;
	}
	$token = bin2hex(random_bytes(32));
	db_modify("DELETE FROM mysale_remember WHERE expires < " . (int)$now, __FILE__ . " linje " . __LINE__);
	db_modify("INSERT INTO mysale_remember (token_hash, deb_id, pw_hash, expires) VALUES ('" . hash('sha256', $token) . "', "
		. (int)$accountId . ", '" . db_escape_string((string)$passwordHash) . "', " . ((int)$now + mySaleRememberLifetime()) . ")", __FILE__ . " linje " . __LINE__);
	return "$db|$token";
}

/**
 * Whether a remember cookie signs this customer of this regnskab in: the token is stored for them, has not expired,
 * and was issued with the password they have now. Runs on the regnskab's connection.
 *
 * @param mixed  $cookie       the cookie's value
 * @param int    $accountId    adresser.id the link is for
 * @param string $db           the link's regnskab
 * @param string $passwordHash the customer's adresser.password now
 * @param int    $now
 * @return bool
 */
function mySaleRememberValid($cookie, $accountId, $db, $passwordHash, $now) {
	$parsed = mySaleRememberParse($cookie);
	if (!$parsed || $parsed['db'] !== (string)$db || (int)$accountId < 1 || (string)$passwordHash === '' || !db_table_exists('mysale_remember')) {
		return false;
	}
	$row = db_fetch_array(db_select("SELECT deb_id, pw_hash, expires FROM mysale_remember WHERE token_hash = '" . hash('sha256', $parsed['token']) . "'", __FILE__ . " linje " . __LINE__));
	return $row && (int)$row['deb_id'] === (int)$accountId && (int)$row['expires'] >= (int)$now
		&& hash_equals((string)$row['pw_hash'], (string)$passwordHash);
}

/**
 * Forget the remembered sign-in in a cookie («Log af»), on the regnskab's connection.
 *
 * @param mixed $cookie
 * @return void
 */
function mySaleRememberForget($cookie) {
	$parsed = mySaleRememberParse($cookie);
	if ($parsed && db_table_exists('mysale_remember')) {
		db_modify("DELETE FROM mysale_remember WHERE token_hash = '" . hash('sha256', $parsed['token']) . "'", __FILE__ . " linje " . __LINE__);
	}
}

/**
 * «Log af»: forget the browser's remembered sign-in in the regnskab its cookie names, and remove the cookie. Runs on the
 * master connection (includes/connect.php) and connects to that regnskab only when the master knows it. db_connect()
 * doesn't select the database on MySQL, so it is selected before the delete.
 *
 * @param mixed  $cookie the cookie's value
 * @param string $sqhost
 * @param string $squser
 * @param string $sqpass
 * @return void
 */
function mySaleRememberLogout($cookie, $sqhost, $squser, $sqpass) {
	$parsed = mySaleRememberParse($cookie);
	if ($parsed && db_fetch_array(db_select("SELECT id FROM regnskab WHERE db = '" . db_escape_string($parsed['db']) . "'", __FILE__ . " linje " . __LINE__))) {
		$connection = db_connect($sqhost, $squser, $sqpass, $parsed['db']);
		if ($connection && db_select_database($connection, $parsed['db'])) {
			$GLOBALS['connection'] = $connection;
			mySaleRememberForget($cookie);
		}
	}
	mySaleRememberSendCookie('', time() - 3600);
}

/**
 * Send the remember cookie, or remove it with $value ''. HttpOnly, SameSite=Lax, Secure on HTTPS, for Mit salg's folder.
 *
 * @param string $value
 * @param int    $expires
 * @return void
 */
function mySaleRememberSendCookie($value, $expires) {
	$https = !empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off';
	$path = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/mysale/mysale.php'))), '/') . '/';
	setcookie(mySaleRememberCookieName(), $value, array('expires' => $expires, 'path' => $path, 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'));
}
