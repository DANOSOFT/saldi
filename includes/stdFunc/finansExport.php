<?php
// ---- includes/stdFunc/finansExport.php --- ver 5.1.1 --- 2026-12-11 ---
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
// 20261209 CL/ASR Created: the finance module's exports (csv files and the SAF-T file) are named, guarded and linked in one place.
//                 A file is written to temp/<db>/ as before, now with the user's id in its name, so two users of a company no longer get each other's export.
//                 It is fetched through finans/tempDownload.php, which asks for a login and the right to the page that wrote it.
//                 The folder gets a .htaccess that refuses the files by their own address where the server reads .htaccess.
// 20261209 CL/ASR finans_csv_cell(): a text cell of a CSV export (a posting text, an account name, an invoice number) keeps its columns.
//                 Its " are doubled and it is quoted when it holds ; or ", and it never runs as a formula in a spreadsheet (' before = + - @).
// 20261210 CL/ASR An export names the pages that write it, each with the gates online.php puts it behind ($modulnr and the key).
//                 finans_export_access() lets a user fetch it who may open one of them, in either enforcement mode.
//                 The 'log' mode let any logged-in user fetch a file, and Kontokort opened on its own (finans.regnskab) could not fetch its CSV in 'deny'.
// 20261210 CL/ASR Merge with the reports' area: finans_export_path() takes the report as a part of the name (rapport-kontokort_7.csv, regnskab-balance_7.csv), so Kontokort, Kontokort med moms, Emballage and each statement write a file of their own.
//                 Two tabs of one user overwrote each other's rapport.csv or regnskab.csv. The browser still saves it as rapport.csv or regnskab.csv.
// 20261210 CL/ASR A user's export carries a secret of the login in its name (finans_export_token(), as import_upload_path() does), and tempDownload.php hands it out only to that login.
//                 The name was the company, the report and a small user id: a server that does not read .htaccess (AllowOverride None) handed it to anyone who guessed it.
//                 The SAF-T file carries a random secret, the user's earlier files of a name are removed when a new one is written, and finans_export_clean_folder() removes the names without a secret once at login.
// 20261210 CL/ASR A CSV export is sent with the charset it is written in: ISO-8859-1 (rapportCsvText()), Regnskab Basis UTF-8 with its BOM.
//                 PHP's default_charset added UTF-8 to the bare text/csv, so a client that trusts the header showed æøå wrongly.
// 20261210 CL/ASR (review) The secret of an export's name is the login's own random secret (finans_export_login_secret(), in the session) for the company and the user, no longer the session id.
//                 PHP keeps the browser's session id through a logout and the next login (session.use_strict_mode off), so the next user of the browser had the same secret.
//                 Logout removes the login's exports (finans_export_forget_login()), and the folder's clean-up runs once more for the names of the session's secret.
// 20261210 CL/ASR (review) A LATIN9 company's CSV is sent as ISO-8859-15, the bytes rapportCsvText() leaves as they are: as ISO-8859-1 a client showed € as ¤.
// 20261210 CL/ASR (review) A new export no longer removes the file of the same name of another login: every revisor is user -1, so a second revisor's report removed the first one's before it was fetched.
//                 The names without a secret go as before; another login's files go when no login has written them for a day (finans_export_sweep(), the online row's lifetime), and each login's at its logout.
//                 Logout removes every file whose name carries the login's secret, for whichever user and company it wrote it (finans_export_forget_login()).
//                 A cash register that changed the login's user (pos_ordre.php) or a revisor who opened another company left the earlier ones.
// 20261211 CL/ASR Merge with master (SST-967): an empty rights string gives no right, as includes/online.php has refused it since #1067.
//                 finans_export_access() checks the module position of an empty string too, so it opens no export.
if (!function_exists('finans_export_path')) {
	/** The first line of the rules below; a folder that has it is left alone. Raise the number when the rules change. */
	define('FINANS_EXPORT_GUARD_MARK', '# saldi-finans-export v1');
	/**
	 * Seconds after which a user's export that no login has written again goes (finans_export_sweep()): a day, as index/login.php
	 * removes a login's online row when it has not been used for a day. A page writes its export again each time it is opened.
	 */
	define('FINANS_EXPORT_STALE', 86400);

	/**
	 * The exports of the finance module: the name a file starts with => the pages that write it. A name not listed here is
	 * never served, and a file is handed to whoever may open one of its pages (finans_export_access()).
	 *
	 * Each page is given as includes/online.php gates it: the position of the old rights string it declares ($modulnr, null
	 * when it declares none) and its key ($permission_key, or the key of that position when it declares none). Keep a line
	 * as the page declares it; tests/includes/finansExport.test.php reads the pages and fails when they differ.
	 *
	 * @return array<string, array<string, array{0: ?int, 1: string}>> kind => page (from the root) => [$modulnr, key]
	 */
	function finans_export_kinds(): array
	{
		$rapport = array('finans/rapport.php' => array(4, 'finans.rapporter'));
		return array(
			'regnskab'           => array('finans/regnskab.php' => array(3, 'finans.regnskab')) + $rapport, // and the statements of Rapporter
			'rapport'            => $rapport + array(                                                       // Kontokort, Kontokort med moms, Emballage
				'finans/kontokort_standalone.php'      => array(null, 'finans.regnskab'),                     // and the Udskriv windows of the two
				'finans/kontokort_moms_standalone.php' => array(null, 'finans.regnskab'),
			),
			'moms_afstemning'    => $rapport,
			'moms_oss'           => $rapport,
			'moms_rubrik'        => $rapport,
			'moms_transaktioner' => $rapport,
			'kontrolspor'        => array('finans/kontrolspor.php' => array(4, 'finans.rapporter')),
			'budget'             => array('finans/budget.php' => array(4, 'finans.rapporter')),
			'listeangivelse'     => array('finans/listeangivelse.php' => array(4, 'finans.rapporter')),
			'regnskabbasis'      => array('finans/regnskabbasis.php' => array(null, 'finans.regnskab')),
		);
	}

	/**
	 * The pages of the SAF-T file, in the form of finans_export_kinds(): saftCreator.php writes it, saft.php lists and links it.
	 *
	 * @return array<string, array{0: ?int, 1: string}>
	 */
	function finans_export_saft_pages(): array
	{
		return array(
			'finans/saft.php'        => array(null, 'finans.regnskab'),
			'finans/saftCreator.php' => array(null, 'finans.regnskab'),
		);
	}

	/**
	 * Whether the logged-in user may open one of the pages that write an export, judged as includes/online.php judges each
	 * page, in either enforcement mode. The old module gate refuses a page whose position of the rights string is below '1'
	 * (a user without a rights string is not checked, as there). The roles gate refuses a key the user cannot read only when
	 * the company's enforcement is 'deny'; in 'log' online.php lets the user in and writes the refusal to the audit log.
	 *
	 * @param array<string, array{0: ?int, 1: string}> $pages       finans_export_request()['pages']
	 * @param string                                   $rettigheder the user's rights string, as online.php leaves it
	 * @param bool                                     $deny        the company's enforcement is 'deny' (perm_enforcement_mode())
	 * @param callable                                 $canRead     function (string $key): bool, the user may read the key (perm_can())
	 * @return string 'open': a page lets the user in; 'logged': a page lets the user in only because the roles gate is in
	 *                'log', which online.php writes to the audit log; 'refused': no page lets the user in
	 */
	function finans_export_access(array $pages, string $rettigheder, bool $deny, callable $canRead): string
	{
		$access = 'refused';
		foreach ($pages as $gate) {
			list($modulnr, $key) = $gate;
			// the old module gate, as online.php writes it
			if ($modulnr !== null && substr($rettigheder, $modulnr, 1) < '1') {
				continue;
			}
			if ($canRead($key)) {
				return 'open';
			}
			if (!$deny) {
				$access = 'logged';
			}
		}
		return $access;
	}

	/** The company's own temp folder as a finance page reaches it (the pages run in finans/, like their ../temp/ paths before). */
	function finans_export_dir(): string
	{
		return '../temp/' . trim((string) ($GLOBALS['db'] ?? ''));
	}

	/**
	 * Refuses the finance exports and the SQL error logs of a company's temp folder by their own address.
	 *
	 * Other modules link straight to their files in the same folder (OIOUBL, PDFs, multiroute), so only these names are
	 * refused. A server that does not read .htaccess needs the same rule in its own configuration.
	 */
	function finans_export_guard(string $dir, bool $wholeFolder = false): void
	{
		static $done = array();
		$real = realpath($dir);
		if ($real === false || isset($done[$real]) || !is_dir($real)) {
			return;
		}
		$done[$real] = true;
		$file = $dir . '/.htaccess';
		$now = is_file($file) ? (string) @file_get_contents($file) : '';
		if (strpos($now, FINANS_EXPORT_GUARD_MARK) !== false) {
			return;
		}
		$deny = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
		$rules = FINANS_EXPORT_GUARD_MARK . ": fetched through finans/tempDownload.php (login), never by their own address\n";
		if ($wholeFolder) {
			$rules .= $deny;
		} else {
			$names = implode('|', array_map('preg_quote', array_keys(finans_export_kinds())));
			$rules .= "<FilesMatch \"^((" . $names . ")[A-Za-z0-9_-]*\\.csv|(lasterror|selectfejl)\\.txt)\$\">\n" . $deny . "</FilesMatch>\n";
		}
		@file_put_contents($file, ($now !== '' && substr($now, -1) !== "\n" ? $now . "\n" : $now) . $rules, LOCK_EX);
	}

	/** The kinds that several reports write: each report adds its own part to the name (finans_export_path()). */
	function finans_export_part_kinds(): array
	{
		return array('rapport', 'regnskab');
	}

	/**
	 * The login's own random secret (32 hex), kept in its session: made at the first export of a login, read by every later
	 * request of it. login.php and logud.php empty the session (session_unset(), session_destroy()), so the next login has
	 * none until it writes an export and then gets a new one.
	 *
	 * The secret was the session id once, and PHP keeps the browser's session id through a logout and the next login unless
	 * session.use_strict_mode is on (it is off by default): the next user of the same browser had the same secret, read it
	 * off a link to their own export and could fetch the earlier login's files by their address where the server does not
	 * read .htaccess. Without a session (a script run on its own) the secret is one of the request, never one to work out.
	 *
	 * @param bool $make make one when the login has none (a page that writes an export); finans/tempDownload.php only reads
	 * @return string the secret, or '' when the login has none and $make is false
	 */
	function finans_export_login_secret(bool $make = true): string
	{
		static $request = '';
		if (session_status() === PHP_SESSION_ACTIVE) {
			$secret = $_SESSION['finans_export_secret'] ?? '';
			if (is_string($secret) && preg_match('/^[0-9a-f]{32}$/D', $secret)) {
				return $secret;
			}
			if (!$make) {
				return '';
			}
			$_SESSION['finans_export_secret'] = bin2hex(random_bytes(16));
			return $_SESSION['finans_export_secret'];
		}
		if ($request === '' && $make) {
			$request = bin2hex(random_bytes(16));
		}
		return $request;
	}

	/**
	 * The secret last part of a user's export name: 32 hex of the login's secret (finans_export_login_secret()) for the
	 * company and the user, so it reveals neither the secret nor another company's or user's part.
	 *
	 * The company's temp folder is served by the web server, and a server that does not read .htaccess (AllowOverride None)
	 * hands out any name that can be guessed. The part is the same in every request of the login, so the link a page prints
	 * finds the file it wrote, and nobody else can work it out. finans/tempDownload.php hands a file only to the login whose
	 * secret it carries.
	 *
	 * @return string 32 hex, or '' without a secret (no file is named or handed out by that)
	 */
	function finans_export_token(string $loginSecret, string $db, int $userId): string
	{
		if ($loginSecret === '') {
			return '';
		}
		return substr(hash_hmac('sha256', 'saldi finans export ' . $db . ' ' . $userId, $loginSecret), 0, 32);
	}

	/** The secret part of the logged-in user's export names in this login, for the company that is open (finans_export_token()). */
	function finans_export_login_token(bool $make = true): string
	{
		return finans_export_token(finans_export_login_secret($make), trim((string) ($GLOBALS['db'] ?? '')), (int) ($GLOBALS['bruger_id'] ?? 0));
	}

	/**
	 * Notes in the login's session the company the login has written an export for (finans_export_path()), so its logout
	 * looks through that company's folder too: a revisor opens one company after another in one login (admin/aaben_regnskab.php).
	 */
	function finans_export_note_company(string $db): void
	{
		if (session_status() !== PHP_SESSION_ACTIVE || !preg_match('/^[A-Za-z0-9_]+$/D', $db)) {
			return;
		}
		$noted = $_SESSION['finans_export_companies'] ?? array();
		if (!is_array($noted)) {
			$noted = array();
		}
		if (!isset($noted[$db])) {
			$noted[$db] = true;
			$_SESSION['finans_export_companies'] = $noted;
		}
	}

	/**
	 * Removes at logout (index/logud.php) every export the login wrote, so none outlives it: in the company that is open and
	 * in each company noted in its session (finans_export_note_company()), whichever user of the login wrote it. Its links stay
	 * in the browser's history, and a server that does not read .htaccess would hand the files out by their address to whoever
	 * reads them there.
	 *
	 * A file is the login's when its name carries the login's secret for that company and the user in the name
	 * (finans_export_token()): only this login can have written it. The login's user can change on the way (the cash register's
	 * change of user, debitor/pos_ordre.php, keeps the session), so the user's id of the moment does not find them all.
	 * Another login's files, the same user's in another browser too, carry another secret and stay.
	 */
	function finans_export_forget_login(): void
	{
		$secret = finans_export_login_secret(false);
		$companies = array();
		if (session_status() === PHP_SESSION_ACTIVE) {
			$noted = $_SESSION['finans_export_companies'] ?? array();
			$companies = is_array($noted) ? $noted : array();
			unset($_SESSION['finans_export_companies']);
		}
		$open = trim((string) ($GLOBALS['db'] ?? ''));
		if ($open !== '' && $open !== trim((string) ($GLOBALS['sqdb'] ?? ''))) {
			$companies[$open] = true;
		}
		if ($secret === '') {
			return;
		}
		foreach (array_keys($companies) as $db) {
			$db = (string) $db;
			if (!preg_match('/^[A-Za-z0-9_]+$/D', $db)) {
				continue;
			}
			foreach (glob('../temp/' . $db . '/*.csv') ?: array() as $file) {
				$export = finans_export_request(basename($file));
				if ($export !== null && $export['user'] !== null
					&& hash_equals(finans_export_token($secret, $db, $export['user']), (string) $export['token']) && is_file($file)) {
					@unlink($file);
				}
			}
		}
	}

	/**
	 * Removes the users' exports of a company's folder that no login has written for FINANS_EXPORT_STALE seconds, whoever
	 * wrote them: the files of a login that ended without a logout (a closed browser, an expired session). Once a request.
	 *
	 * A file of another login is left alone until then, as that login may still fetch it: every revisor is user -1, and the
	 * same user can be logged in in two browsers. Only names that carry a login's secret are looked at (finans_export_request()).
	 *
	 * @param string $dir  the company's temp folder (temp/<db>)
	 * @param string $keep the file the page is about to write
	 */
	function finans_export_sweep(string $dir, string $keep = ''): void
	{
		static $done = array();
		$real = realpath($dir);
		if ($real === false || isset($done[$real])) {
			return;
		}
		$done[$real] = true;
		$limit = time() - FINANS_EXPORT_STALE;
		foreach (glob($dir . '/*.csv') ?: array() as $file) {
			if ($file === $keep) {
				continue;
			}
			$export = finans_export_request(basename($file));
			if ($export === null || $export['token'] === null || !is_file($file)) {
				continue;
			}
			$written = @filemtime($file);
			if ($written !== false && $written < $limit) {
				@unlink($file);
			}
		}
	}

	/**
	 * Where the logged-in user's export $name is written: temp/<db>/<name>_<user id>_<secret>.csv, or
	 * temp/<db>/<name>-<part>_<user id>_<secret>.csv, the secret being finans_export_login_token() of this login.
	 *
	 * The folder is guarded first. The file the page wrote under the fixed name before 9 Dec 2026 (regnskab.csv,
	 * rapport.csv ...) is removed, so no old statement is left lying there, and so is the user's file of the name without the
	 * secret (before 10 Dec 2026). The file of the name of another login stays while that login may fetch it: a revisor's is
	 * user -1 for every revisor, and a user can be logged in twice. It goes at that login's logout (finans_export_forget_login()),
	 * or when no login has written it for a day (finans_export_sweep()). The company is noted in the login's session for its logout.
	 *
	 * @param string $name one of finans_export_kinds(); the budget adds its period (budget_20261-202612)
	 * @param string $part for a kind of finans_export_part_kinds(): the report (kontokort, kontokort_moms, balance ...), so the
	 *                     reports of one user, in two tabs, do not overwrite each other's file; lower-case letters and _
	 */
	function finans_export_path(string $name, string $part = ''): string
	{
		$dir = finans_export_dir();
		$name = preg_replace('/[^A-Za-z0-9_-]/', '', $name);
		$part = trim((string) preg_replace('/[^a-z_]/', '', strtolower($part)), '_');
		$part = (string) preg_replace('/_+/', '_', $part);
		finans_export_guard($dir);
		if (is_file("$dir/$name.csv")) {
			@unlink("$dir/$name.csv");
		}
		$stem = "$dir/$name" . ($part !== '' ? '-' . $part : '') . '_' . (int) ($GLOBALS['bruger_id'] ?? 0);
		$path = $stem . '_' . finans_export_login_token() . '.csv';
		if (is_file("$stem.csv")) {
			@unlink("$stem.csv");
		}
		finans_export_sweep($dir, $path);
		finans_export_note_company(trim((string) ($GLOBALS['db'] ?? '')));
		return $path;
	}

	/**
	 * Removes once, at login (includes/betweenUpdates.php), the users' exports of a company's folder: the fixed names of
	 * before 9 Dec 2026 (rapport.csv), the per-user names of before 10 Dec 2026 (rapport-kontokort_7.csv), which anyone could
	 * fetch by their address where the server does not read .htaccess, and the names whose secret was the session id (until
	 * 10 Dec 2026), which the next user of the same browser could work out. A page writes its export again when it is opened.
	 * A SAF-T file without a secret keeps its content and gets one (finans_export_saft_secret()), so the page still lists it.
	 * The marker .finans_export_login_secrets says the folder has been looked through.
	 *
	 * @param string $dir the company's temp folder (temp/<db>)
	 */
	function finans_export_clean_folder(string $dir): void
	{
		$marker = $dir . '/.finans_export_login_secrets';
		if (!is_dir($dir) || is_file($marker)) {
			return;
		}
		$kinds = implode('|', array_map('preg_quote', array_keys(finans_export_kinds())));
		$export = '/^(' . $kinds . ')(-[a-z]+(?:_[a-z]+)*)?(_[0-9]*-[0-9]*)?(_-?[0-9]+)?(_[0-9a-f]{32})?\.csv$/D';
		foreach (glob($dir . '/*.csv') ?: array() as $file) {
			if (preg_match($export, basename($file)) && is_file($file)) {
				@unlink($file);
			}
		}
		// the marker of the clean-up that left the names with a session's secret
		if (is_file($dir . '/.finans_export_secret_names')) {
			@unlink($dir . '/.finans_export_secret_names');
		}
		foreach (glob($dir . '/financial/*.xml') ?: array() as $file) {
			if (is_file($file) && !preg_match('/_[0-9a-f]{32}\.xml$/D', $file)) {
				@rename($file, substr($file, 0, -4) . '_' . finans_export_saft_secret() . '.xml');
			}
		}
		@touch($marker);
	}

	/** The link to an export written to finans_export_path(), from a page in finans/: the download asks for a login. */
	function finans_export_url(string $path): string
	{
		return 'tempDownload.php?f=' . rawurlencode(basename($path));
	}

	/**
	 * One text cell of a finance CSV export: a posting text, an account name, an invoice number or a project.
	 *
	 * A text that starts like a formula (= + - @, a tab or a carriage return) and is not a number gets a ' in front, so a
	 * spreadsheet shows it instead of running it: bank, supplier and e-invoice texts come from outside (=HYPERLINK(...)).
	 * The cell is in quotes with each " doubled, so a ; or " in the text keeps the columns. With $quoted false (the exports
	 * that write their texts bare) it is quoted only when the text needs it, so an ordinary text is written as before.
	 * Amounts (dkdecimal()) and dates are not texts and do not go through here. Encode the text first: the ' and the
	 * quotes are ASCII, so the cell is the same in UTF-8 and ISO-8859-1.
	 */
	function finans_csv_cell($value, bool $quoted = true): string
	{
		$text = (string) $value;
		if ($text !== '' && strpos("=+-@\t\r", $text[0]) !== false && !preg_match('/^[-+]?[0-9.]*[0-9](,[0-9]+)?$/D', $text)) {
			$text = "'" . $text;
		}
		if ($quoted || strpbrk($text, ";\"\r\n") !== false) {
			return '"' . str_replace('"', '""', $text) . '"';
		}
		return $text;
	}

	/** The folder of the company's SAF-T file (finans/saftCreator.php), with a trailing slash; nothing in it is fetched by its address. */
	function finans_export_saft_dir(): string
	{
		$dir = finans_export_dir() . '/financial';
		finans_export_guard($dir, true);
		return $dir . '/';
	}

	/** The link to the SAF-T file $fileName of finans_export_saft_dir(), from a page in finans/. */
	function finans_export_saft_url(string $fileName): string
	{
		return 'tempDownload.php?f=' . rawurlencode('financial/' . basename($fileName));
	}

	/**
	 * The secret last part of a SAF-T file's name (saftCreator.php): 32 random hex. The name was the public CVR number and the
	 * second it was made. The file is the company's, listed to every user who may open SAF-T, so it is random, not the login's.
	 */
	function finans_export_saft_secret(): string
	{
		return bin2hex(random_bytes(16));
	}

	/** The name a SAF-T file is shown and saved under: its name without the secret (SAF-T Financial_<cvr>_<YmdHis>.xml). */
	function finans_export_saft_name(string $fileName): string
	{
		return (string) preg_replace('/_[0-9a-f]{32}(\.xml)$/D', '$1', basename($fileName));
	}

	/**
	 * What a request to finans/tempDownload.php?f=$requested asks for, or null when it is not a finance export.
	 *
	 * Only a name the module writes is taken, never a path: <kind>_<user id>_<secret>.csv, or financial/<SAF-T file>.xml.
	 *
	 * @param string $dbEncode the installation's $db_encode (includes/connect.php): UTF8, or LATIN9 for any other value, as
	 *                         db_connect() sets the connection's encoding
	 * @return array{file: string, pages: array<string, array{0: ?int, 1: string}>, user: ?int, token: ?string, name: string, type: string}|null
	 *         file: path below temp/<db>/; pages: the pages that write it (finans_export_kinds()), one of which the user must
	 *         be let into; user: the user whose file it is (null: the company's); token: the login's secret in its name
	 *         (finans_export_token(); null for the company's SAF-T file); name: the name the browser saves it under;
	 *         type: its content type, with the charset the file is written in
	 */
	function finans_export_request(string $requested, string $dbEncode = 'UTF8'): ?array
	{
		if (preg_match('#^financial/([^/\\\\]+\.xml)$#D', $requested, $m)) {
			if ($m[1][0] === '.' || preg_match('/[\x00-\x1f"]/', $m[1])) {
				return null;
			}
			return array('file' => 'financial/' . $m[1], 'pages' => finans_export_saft_pages(), 'user' => null, 'token' => null,
				'name' => finans_export_saft_name($m[1]), 'type' => 'application/xml');
		}
		// <kind>_<user id>_<secret>.csv; the budget alone has its period in between (budget_20261-202612_7_<secret>.csv), and a
		// kind that several reports write has the report (rapport-kontokort_7_<secret>.csv)
		$kinds = finans_export_kinds();
		if (!preg_match('/^([a-z]+(?:_[a-z]+)?)(-[a-z]+(?:_[a-z]+)*)?(_[0-9]*-[0-9]*)?_(-?[0-9]+)_([0-9a-f]{32})\.csv$/D', $requested, $m) || !isset($kinds[$m[1]])
			|| (($m[3] !== '') !== ($m[1] === 'budget'))
			|| ($m[2] !== '' && !in_array($m[1], finans_export_part_kinds(), true))) {
			return null;
		}
		// the browser saves the file under the name it had before it carried the user's id (and the report); the budget's name
		// always had its period and the user's id, never the secret
		$name = $m[1] === 'budget' ? $m[1] . $m[3] . '_' . $m[4] . '.csv' : $m[1] . '.csv';
		// rapportCsvText() (and moms_csv_text()) makes a UTF-8 company's texts ISO-8859-1 and leaves a LATIN9 company's bytes as
		// the connection gives them, ISO-8859-15 (€ is 0xA4, ¤ in ISO-8859-1); the pages' own headings are ISO-8859-1 letters both
		// have. Regnskab Basis writes UTF-8 with a BOM (finans/regnskabbasis.php). A bare text/csv gets PHP's default_charset (UTF-8).
		$type = 'text/csv; charset=' . ($m[1] === 'regnskabbasis' ? 'UTF-8' : ($dbEncode === 'UTF8' ? 'ISO-8859-1' : 'ISO-8859-15'));
		return array('file' => $requested, 'pages' => $kinds[$m[1]], 'user' => (int) $m[4], 'token' => $m[5], 'name' => $name, 'type' => $type);
	}
}
