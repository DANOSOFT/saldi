<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/stdFunc/easyUblWebhookKey.php --- ver 5.1.1 --- 2026-12-09 ---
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
// 20261109 CL/SZ SST-987 Created.
//                Each account gets a secret key that is part of the webhook URL sent to EasyUBL, so debitor/easyUBL.php can tell a call from EasyUBL from one made by anyone who knows a companyId.
//                Until webhookKeyRequired is set for the account, a call without the right key is only logged, so incoming invoices are not lost while accounts are registered again with the new URL.
// 20261126 CL/SZ SST-987 A new key is read back after it is saved, so the key registered at EasyUBL is the stored one even when two registrations run at once.
// 20261209 CL/SZ SST-987 A new key is saved by easyubl_webhook_store_new_key(), an insert that does nothing when a key is already saved.
//                update_settings_value() updated the row when another registration had inserted its key since this one read an empty key, so the stored key and the registered key could differ.
//                The key is read as the oldest webhookKey row (easyubl_webhook_saved_key()), and an empty webhookKey row gets the key.
//                Without the unique index two registrations in the same moment can still disagree; that tenant needs the company saved again before webhookKeyRequired is set.
//
// All functions work on the connection to the account's own database, as they read and write its settings table.

include_once(__DIR__ . '/../std_func.php');

if (!function_exists('easyubl_webhook_saved_key')) {
	/**
	 * The account's saved webhook key, or '' when it has none. With more than one row (two registrations
	 * that saved at the same moment on a table without the unique index) the oldest row is the key, so
	 * every reader that runs after both have committed gets the same one.
	 *
	 * @return string
	 */
	function easyubl_webhook_saved_key() {
		$qtxt = "SELECT var_value FROM settings WHERE var_name = 'webhookKey' AND var_grp = 'easyUBL' ORDER BY id LIMIT 1";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		return $r ? (string)$r['var_value'] : '';
	}
}

if (!function_exists('easyubl_webhook_store_new_key')) {
	/**
	 * Saves a new webhook key only when the account has none. A key that is already saved is never
	 * replaced, not even by a registration that read an empty key a moment earlier (update_settings_value()
	 * would update the row another registration had just inserted). An empty webhookKey row gets the key.
	 * Without the unique index (a tenant where its login migration failed, or MySQL) two registrations in
	 * the same moment can still both insert. The oldest row is the key once both have committed, but the
	 * registration that committed first may already have registered its own key: that tenant needs the
	 * company saved again before webhookKeyRequired is set.
	 *
	 * @param string $key 64 hexadecimal characters, from random_bytes().
	 *
	 * @return void
	 */
	function easyubl_webhook_store_new_key($key) {
		global $db_type;
		$key = db_escape_string((string)$key);
		$description = 'Secret in the EasyUBL webhook URL (SST-987)';
		# a row that is there but empty gets the key, only while it is still empty
		$qtxt = "UPDATE settings SET var_value = '$key' WHERE var_name = 'webhookKey' AND var_grp = 'easyUBL' AND coalesce(var_value, '') = ''";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		$qtxt = "INSERT INTO settings (var_name, var_grp, var_value, var_description) SELECT 'webhookKey', 'easyUBL', '$key', '$description'";
		if ($db_type == 'mysql' || $db_type == 'mysqli') {
			$qtxt .= " FROM DUAL";
		}
		$qtxt .= " WHERE NOT EXISTS (SELECT 1 FROM settings WHERE var_name = 'webhookKey' AND var_grp = 'easyUBL')";
		if ($db_type != 'mysql' && $db_type != 'mysqli') {
			# with settings_key_unique (includes/settings/uniqueIndex.php) a second insert at the same moment does nothing
			$qtxt .= " ON CONFLICT DO NOTHING";
		}
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
	}
}

if (!function_exists('easyubl_webhook_key')) {
	/**
	 * The account's webhook key, created and saved the first time it is needed.
	 *
	 * The key never changes once it is saved, because EasyUBL only learns a new one when the
	 * company is registered or updated with the URL again.
	 *
	 * @return string 64 hexadecimal characters.
	 */
	function easyubl_webhook_key() {
		$key = easyubl_webhook_saved_key();
		if ($key === '') {
			$key = bin2hex(random_bytes(32));
			easyubl_webhook_store_new_key($key);
			# the key that is registered is the one that was stored: a registration running at the same moment
			# may have saved its key first, and the insert above then saves nothing
			$stored = easyubl_webhook_saved_key();
			if ($stored !== '') {
				$key = $stored;
			}
		}
		return $key;
	}
}

if (!function_exists('easyubl_webhook_url')) {
	/**
	 * The webhook URL registered at EasyUBL for this account, with the account's key.
	 *
	 * @param string $domain      "https://" and the server name, for example "https://ssl8.saldi.dk".
	 * @param string $firstFolder The installation folder, for example "laja".
	 *
	 * @return string For example "https://ssl8.saldi.dk/laja/debitor/easyUBL.php?key=<64 hex>".
	 */
	function easyubl_webhook_url($domain, $firstFolder) {
		return "$domain/$firstFolder/debitor/easyUBL.php?key=" . easyubl_webhook_key();
	}
}

if (!function_exists('easyubl_webhook_redact')) {
	/**
	 * Text for a debug file under temp/ with the account's webhook key replaced, as temp/ is under
	 * the web root and the registration data and EasyUBL's reply can hold the keyed webhook URL.
	 *
	 * @param string $text The text about to be written.
	 *
	 * @return string The same text with every occurrence of the key replaced by "REDACTED".
	 */
	function easyubl_webhook_redact($text) {
		$key = easyubl_webhook_saved_key();
		return $key === '' ? (string)$text : str_replace($key, 'REDACTED', (string)$text);
	}
}

if (!function_exists('easyubl_webhook_key_check')) {
	/**
	 * Compares the key a webhook call came with to the account's saved key.
	 *
	 * Reading never creates a key: an account without one has not been registered with a keyed URL.
	 *
	 * @param mixed $givenKey The key from the request (?key=), or null when there is none.
	 *
	 * @return array{valid: bool, reason: string, required: bool}
	 *         valid    true only when the account has a key and the call came with exactly that key;
	 *         reason   'ok', 'no key in request', 'no key saved' or 'wrong key', for the log;
	 *         required true when webhookKeyRequired is '1', so a call that is not valid must be refused.
	 */
	function easyubl_webhook_key_check($givenKey) {
		$savedKey = easyubl_webhook_saved_key();
		$required = (string)get_settings_value('webhookKeyRequired', 'easyUBL', '') === '1';
		$givenKey = is_string($givenKey) ? $givenKey : '';

		if ($givenKey === '') {
			$reason = 'no key in request';
		} elseif ($savedKey === '') {
			$reason = 'no key saved';
		} elseif (!hash_equals($savedKey, $givenKey)) {
			$reason = 'wrong key';
		} else {
			$reason = 'ok';
		}
		return ['valid' => $reason === 'ok', 'reason' => $reason, 'required' => $required];
	}
}
