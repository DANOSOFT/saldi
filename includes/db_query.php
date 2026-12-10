<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/db_query.php ---ver 5.1.1 ----2026-12-10--------------
//                           LICENSE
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
// 20230730 LOE - Minor modification, abolute path to std_func
// 20250121 connection as first parameter in pg_*
// 20250510 LOE Replaced mysql_query() with mysqli_query() to adjust for php7&above
// 20250510 LOE Added check for empty database and added error message if database is empty
// 20250808 PHR replaced if_isset by if(isset()
// 20250808 PHR Added to function db_escape_string: $qtext = mb_convert_encoding($qtext, 'UTF-8', 'Windows-1252');
// 20260305 PHR trying to prevent writing to db_modify.log if writing is in masterbase
// 20260611 NTR Cache global and tenant db connections separately
// 20260729 CL/SZ db_modify/transaktion: track write failures in $db_modify_fejl (reset on
//                'begin', set when a webservice-mode write fails) so posting-path callers
//                can detect a failed statement even though they ignore db_modify's return (SD-595)
// 20260804 SZ transaktion(): only reset $db_modify_fejl on the outermost 'begin' (track nesting
//             depth), so bogfor()'s own inner begin/commit no longer erases a failure recorded
//             by the caller's outer transaction before bogfor() ran (SD-595)
// 20260820 Sawaneh The fallback alert text used the HTML entity &aelig;, which JS alert() shows
//                  literally; replaced with a literal æ like the rest of the string
// 20260824 CL/SZ db_select(): ROLLBACK the connection on a Postgres query error - reproduced
// 20260907 CL/LH db_select(): drop the pg ROLLBACK from #503 - it turned failed postings into partial commits
//                that without it, one failed query inside an open transaction ("current
//                transaction is aborted...") silently fails every later query on that same
//                connection for the rest of the request; confirmed harmless when no
//                transaction is open (SST-672)
// 20260925 CL/NTR Added db_escape_like_pattern() to escape a search term's own '%'/'_' wildcard
//                characters before a caller wraps it in LIKE/ILIKE '%...%'; used by
//                lager/lagerstatus.php, lager/rapport.php and includes/grid.php's
//                DEFAULT_GENERATE_SEARCH() so a lone '%' or '_' search no longer matches
//                (near-)every row
// 20260925 CL/NTR db_connect(): fail loud with an error instead of silently connecting with a
//                blank host/database when a caller's connection globals aren't populated yet
//                (e.g. includes/opdat_4.3.php reconnecting to a tenant before connect.php ran)
// 20260925 CL/NTR Added db_select_database() - selects a database on an existing connection for
//                engines that need it after db_connect() (MySQLi; no-op on Postgres). Callers
//                that reconnect to switch tenant/master keep their own error handling; this
//                just gives them one place to call instead of hand-rolling the mysqli check.
// 20261027 CL/NTR db_select_database(): also select on $db_type 'mysql', which db_connect()
//                serves with a mysqli connection too (still supported, not actively used).
// 20261029 CDX/NTR Use shared permissions for database logs and tenant temporary directories.
// 20261029 CDX/NTR Document query and path helpers affected by shared runtime logging.
// 20261103 CDX/NTR Attempt every database log line even when an earlier write is incomplete.
// 20261103 CDX/NTR Report incomplete database log writes through non-throwing server diagnostics.
// 20261103 CL/ASR db_cast() and saldi_schema_filter() added for the settings system (PR #803 review): one cast and one information_schema filter that MySQL and PostgreSQL both accept.
// 20261104 CL/ASR A failed query shows the error box of includes/errorReport.php (saldi_error_box()) instead of the alert that told everyone to call 4690 2208.
//                 Logging, the automatic mail to fejl@saldi.dk with its rate limit, the webservice return value and exit/continue are unchanged; the mail now carries the box's reference (F-...).
//                 Without a browser session (CLI, cron, API, webservice) the old alert stays.
// 20261105 CL/LH db_query_connection() selects the master database on the master connection it opens, which db_connect() does not do on MySQL/MariaDB.
//                A global query there failed with "No database selected", so tjek4opdat() could not read the version another login had reached.
// 20261105 CL/LH db_escape_string() escapes for $db_type 'mysql' through mysqli_real_escape_string() on the mysqli connection db_connect() opens for it, as for 'mysqli'.
//                It called mysql_real_escape_string(), which PHP 7 removed, so every escaped value was a fatal error there.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261109 CL/SZ db_escape_string(): convert non-UTF-8 input to UTF-8 only when $db_encode is UTF8.
//                On a LATIN9 connection this stored Søren as SÃžren (MB-135).
//                On a LATIN9 connection, valid UTF-8 input (e.g. REST/JSON callers) now becomes Windows-1252.
//                That is what the browser posts there, since pages say ISO-8859-1 and browsers read it as Windows-1252.
// 20261109 CL/SZ db_connect(): MySQL has no 'latin9' charset, so a LATIN9 install could not connect (MB-135).
//                Use 'latin1' like db_create() does, and 'utf8mb4' for UTF8 instead of the 3-byte 'utf8'.
//                db_create() sets character_set_client to 'utf8mb4' too, so it no longer undoes that.
//                db_create() creates a UTF8 database with CHARACTER SET utf8mb4, so its columns can hold emoji.
// 20261113 CL/SZ db_escape_string(): on Postgres, choose the conversion from pg_client_encoding() (MB-135).
//                With $db_encode unset on a UTF8 connection it took the LATIN9 branch and pg_escape_string() threw.
// 20261114 CL/ASR db_modify() puts changes to master data (varer, adresser, kontoplan) in the activity log through includes/dataAudit.php: a look at the rows just before and after the statement, never in its way.
// 20261116 CL/ASR db_query_connection() selects the master database on the cached global connection, since db_connect() selects none on MySQL/MariaDB; a $global query from a ledger's context failed there with "No database selected" (SD-731, review #785).
// 20261118 CDX/NTR Allow bound write parameters without changing legacy query handling.
// 20261118 CDX/NTR Normalize LIKE outside literals, quoted identifiers and comments in both query paths.
// 20261118 CDX/NTR Explain dollar-quote and SQL identifier matching in the LIKE normalizer.
// 20261118 CDX/NTR Preserve escape-string continuations and normalize LIKE after qualified AS columns.
// 20261118 CDX/NTR Optionally report affected write rows while preserving legacy status returns.
// 20261118 CDX/NTR Track expression operands so LIKE function calls retain their original names.
// 20261124 CL/ASR Integration: a write with bound parameters skips the activity log's look at the rows.
//                 That look runs the statement's where clause without the values, and a failed look inside a transaction would abort it.
// 20261124 CL/ASR db_escape_string() reads text that is not UTF-8 as Windows-1252 only for a UTF8 connection; a LATIN9 connection gets its single-byte text as it is.
//                 It was converted to UTF-8 there too, so the LATIN9 database stored æ, ø and å as two characters each and € as ¤.
// 20261124 CL/ASR Integration: db_query_connection() selects the master database with master's guarded call (20261116, SD-731) only; the unguarded call of 20261105 fixed the same failure and is removed.
// 20261125 CL/SZ db_escape_string(): $db_type 'mysql' escapes with mysqli_real_escape_string(), as #1199 does (MB-135).
//                db_connect() opens a mysqli connection for it, and PHP 7 removed mysql_real_escape_string().
// 20261126 CDX/NTR Allow bound SELECT parameters on the existing read path, preserving connection-encoded bytes.
// 20261126 CDX/NTR db_modify(): optional bound parameters and affected-row count; legacy calls unchanged.
// 20261127 CDX/NTR Move database logs and error markers to private application log storage.
// 20261127 CDX/NTR Anchor log paths to this installation and use the database-scoped location-only opener.
// 20261127 CDX/NTR Preserve the initial online event when a database runtime directory is first created.
// 20261130 CDX/NTR Use MySQLi for database creation and existence checks with the legacy mysql driver setting.
// 20261130 CDX/NTR Route the remaining legacy mysql helpers through MySQLi and preserve scalar field metadata.
// 20261130 CDX/NTR Give field metadata helper parameters descriptive names.
// 20261130 CDX/NTR Honor opt-in query exceptions and allow metadata escaping without encoding conversion.
// 20261201 CDX/NTR Preserve connection-aware input conversion alongside the explicit metadata encoding bypass.
// 20261210 CDX/NTR Keep live database error handling and route query logs and markers through the scoped logger.
// 20261210 CDX/NTR Create tenant runtime directories independently of the application log location check.
// 20261210 CDX/NTR Use shared runtime directory creation as a fallback for external temp storage.
// 20261210 CL/LH db_select(), db_modify(), transaktion(), db_error() and db_escape_string() check for a connection that db_connect() could not open (false).
//                PostgreSQL refusing a connection ("too many clients") ended the request with a TypeError or ArgumentCountError from the driver functions (ssl3, 9-10 Dec 2026).
//                A query now fails through the usual error handling with "No database connection": a RuntimeException with $db_throw_errors, else the log, the webservice return value or the error box.
//                db_escape_string() escapes without the driver then, by $db_encode, as the driver would.
//                An includes/opdat write without a connection throws, also in webservice mode, so the update cannot go on and record its version.
require_once __DIR__ . '/sharedFile.php';
require_once __DIR__ . '/applicationLog.php';

if (!function_exists('get_relative')) {
    /**
     * Derive the application-relative prefix from the current request path.
     *
     * @return string Parent-directory prefix for runtime paths.
     */
    function get_relative() {
        $url = $_SERVER['REQUEST_URI'];
        $questionMarkPos = strpos($url, '?');
        if ($questionMarkPos !== false) {
            $path = substr($url, 0, $questionMarkPos);
        } else {
            $path = $url;
        }
        $slashCount = substr_count($path, '/');
        $relativePath = str_repeat('../', max(0, $slashCount - 2));

        return $relativePath;
    }
}

if (!function_exists('db_log_append')) {
    /**
     * Write database log lines with permissions shared with the web server.
     *
     * @param string $path Local log path.
     * @param string|string[] $lines Log text or lines to write.
     * @param string $mode Writable fopen mode.
     * @param callable|null $open Optional opener for the application log location policy.
     * @return bool Whether all lines were written successfully.
     */
    function db_log_append($path, $lines, $mode = 'a', $open = null) {
        $fp = $open !== null ? $open($path, $mode) : sharedFileOpen($path, $mode);
        if ($fp === false) {
            return false;
        }
        try {
            $complete = true;
            foreach ((array)$lines as $line) {
                if (fwrite($fp, $line) !== strlen($line)) {
                    $complete = false;
                }
            }
            if (!$complete) {
                sharedFileWarning("Incomplete write to database log: $path");
            }
            return $complete;
        } finally {
            fclose($fp);
        }
    }
}

if (!function_exists('db_connect')) {
	function db_connect($l_host, $l_bruger, $l_password, $l_database="", $l_spor="") {
		global $db_type;
		global $db_encode;
		global $connection; #20190704
		global $global_connection,$non_global_connection,$sqdb;
		
		$errTxt="";
		
		// 20260925 CL/NTR Guard against callers whose connection globals never got populated -
		// e.g. includes/connect.php not included yet before a caller reconnects to a tenant db
		// (SD-opdat gate). $l_host is required by every call form, incl. the legacy
		// "host,user,pass" single-string form below; without it that fell through to
		// mysqli_connect('','','')/pg_connect('') and produced a confusing downstream failure
		// instead of a clear one here. $l_database is likewise required on Postgres: an empty
		// value would otherwise hit the pre-2009 pg_connect($l_host) fallback and silently
		// connect to the wrong database.
		if (!$l_host || (strtolower($db_type) != 'mysql' && strtolower($db_type) != 'mysqli' && !$l_database)) {
			$errTxt = "<h1>Fejl: db_connect() kaldt uden host/database</h1>" .
					"<p>Er includes/connect.php inkluderet f&oslash;r dette kald?" .
					($l_spor ? " (spor: " . htmlspecialchars($l_spor) . ")" : "") . "</p>";
			print $errTxt;
			die;
		}

		if (strtolower($db_type) == 'mysql' || strtolower($db_type) == 'mysqli') {
    		// Check if mysqli_connect exists (only if mysqli is available)
	  if (function_exists('mysqli_connect')) {
			if ($l_host && !$l_bruger && !$l_password) {
				list($l_host, $l_bruger, $l_password) = explode(",", $l_host); // Parse host, user, and password from a single string if needed
			}
			
			// Establish connection using mysqli
			$connection = mysqli_connect(trim($l_host, "'"), trim($l_bruger, "'"), trim($l_password, "'"));
			
			// Check if connection is successful
			if (!$connection) {
				$errTxt = "<h1>Fejl: PHP-funktionen <b>mysqli_connect()</b> kunne ikke findes eller forbindelsen fejlede</h1>" .
						"<p>Er både MySQLi og php-mysqli installeret?</p>";
			} else {
				// Set character encoding to utf8mb4 or latin1 (MySQL has no latin9) based on $db_encode
				if ($db_encode == 'UTF8') {
					mysqli_query($connection, "SET NAMES 'utf8mb4'"); #20261109 'utf8' is the 3-byte utf8mb3 (MB-135)
				} else {
					mysqli_query($connection, "SET NAMES 'latin1'"); #20261109 MySQL has no latin9; latin1 matches db_create() (MB-135)
				}
			}
		} else {
			$errTxt = "<h1>Fejl: PHP-funktionen <b>mysqli_connect()</b> kunne ikke findes</h1>" .
					"<p>Er både MySQLi og php-mysqli installeret?</p>";
		}
	  }else {
			if (function_exists('pg_connect')) {
				if ($l_bruger && $l_database) {
					if ($l_password) $connection = pg_connect ("host=$l_host dbname=$l_database user=$l_bruger password=$l_password");
					else $connection = pg_connect ("host=$l_host dbname=$l_database user=$l_bruger");
				} elseif ($l_host) $connection = pg_connect ($l_host); # til systemer installert pre maj 09
				if ($connection) pg_set_client_encoding($connection, $db_encode == 'UTF8' ? 'UTF8' : 'LATIN9');
			} else {
				$errTxt="<h1>Fejl: PHP-funktionen <b>pg_connect()</b> kunne ikke findes</h1>".
				"<p>Er b&aring;de postgres og php-pgsql installeret?</p>";
			}
		}
		if ($errTxt>"") {
			print $errTxt;
			die;
		}
		if ($l_database && isset($sqdb) && $l_database == $sqdb) {
			$global_connection = $connection;
		} elseif ($l_database) {
			$non_global_connection = $connection;
		}
		return $connection;
	}
}

if (!function_exists('db_select_database')) {
	/**
	 * Select a database on an existing connection, for engines that need it.
	 *
	 * db_connect() never selects a database on MySQL/MySQLi - it only opens the server
	 * connection - so a caller that reconnects to switch tenant/master on that engine
	 * must select explicitly afterward (see includes/online.php's own
	 * mysqli_select_db() calls). On Postgres, db_connect() already connects straight
	 * to $l_database, so this is a no-op there.
	 *
	 * This does not replace a caller's own error handling: pass the same $connection
	 * and $l_database db_connect() was just called with, and check the return value
	 * the same way you would check mysqli_select_db() directly.
	 *
	 * @param mixed  $l_connection The connection resource/object returned by db_connect().
	 * @param string $l_database   The database to select.
	 * @return bool True on success (or when the active engine doesn't need this step).
	 */
	function db_select_database($l_connection, $l_database) {
		global $db_type;

		// 'mysql' gets a mysqli connection from db_connect() as well.
		if (strtolower($db_type) == 'mysql' || strtolower($db_type) == 'mysqli') {
			return mysqli_select_db($l_connection, $l_database);
		}

		return true;
	}
}

if (!function_exists('db_query_connection')) {
	function db_query_connection($global = false) {
		global $connection;
		global $db,$sqdb,$sqhost,$squser,$sqpass;
		global $global_connection,$non_global_connection;

		if ($global && isset($sqdb) && $db !== $sqdb) {
			if (empty($global_connection)) {
				$current_connection = $connection;
				$global_connection = db_connect($sqhost, $squser, $sqpass, $sqdb);
				$connection = $current_connection;
				if ($global_connection) db_select_database($global_connection, $sqdb); # a no-op on PostgreSQL
			}
			return $global_connection;
		}

		return $connection;
	}
}


if (!function_exists('db_error')) {
	function db_error() {
		global $db_type, $connection;
		if (!$connection) {
			echo "No database connection\n"; # 20261210 db_connect() failed; the driver functions take no false
		} elseif ($db_type=='mysql' || $db_type=='mysqli') {
			echo mysqli_error($connection). "\n";
		} else {
			echo pg_last_error($connection). "\n";
		}
	}
}

if (!function_exists('db_close')) {
	function db_close($qtext) {
		global $db_type;
		if ($db_type=="mysql" || $db_type=="mysqli") mysqli_close($qtext);
		else pg_close($qtext);
	}
}

if (!function_exists('db_normalize_like_operators')) {
	/**
	 * Normalize the existing space-delimited lowercase LIKE operators without changing quoted data or comments.
	 * String boundaries follow the connection's standard_conforming_strings setting.
	 * @param string $sql SQL before PostgreSQL execution.
	 * @param bool $standardConformingStrings Whether ordinary strings treat backslashes literally.
	 * @return string SQL with case-insensitive pattern operators.
	 */
	function db_normalize_like_operators(string $sql, bool $standardConformingStrings = true): string {
		if (strpos($sql, ' like ') === false) {
			return $sql;
		}
		$length = strlen($sql);
		$result = '';
		$previousToken = null;
		$expectOperand = true;
		for ($offset = 0; $offset < $length;) {
			$start = $offset;
			$char = $sql[$offset];
			$pair = substr($sql, $offset, 2);
			if ($pair === '--') {
				$offset += strcspn($sql, "\r\n", $offset);
			} elseif ($pair === '/*') {
				$offset += 2;
				$depth = 1;
				while ($offset < $length && $depth > 0) {
					$pair = substr($sql, $offset, 2);
					if ($pair === '/*' || $pair === '*/') {
						$depth += $pair === '/*' ? 1 : -1;
						$offset += 2;
					} else {
						$offset++;
					}
				}
			} elseif ($char === "'" || $char === '"' || $pair === "E'" || $pair === "e'") {
				$escapePrefix = $pair === "E'" || $pair === "e'";
				$quote = $escapePrefix ? "'" : $char;
				$escaped = $escapePrefix || ($quote === "'" && !$standardConformingStrings);
				$offset += $escapePrefix ? 2 : 1;
				while ($offset < $length) {
					if ($escaped && $sql[$offset] === '\\') {
						$offset = min($length, $offset + 2);
					} elseif ($sql[$offset] === $quote) {
						$offset++;
						if ($offset < $length && $sql[$offset] === $quote) {
							$offset++;
						} else {
							// A newline-separated single-quoted segment continues the same PostgreSQL string and escape mode.
							// Match whitespace and -- comments with a required newline; block comments do not permit continuation.
							if ($quote === "'" && preg_match("/\\G(?:[ \\t\\f\\v]|--[^\\r\\n]*)*[\\r\\n](?:[ \\t\\f\\v\\r\\n]|--[^\\r\\n]*[\\r\\n])*'/", $sql, $continuation, 0, $offset)) {
								$offset += strlen($continuation[0]);
								continue;
							}
							break;
						}
					} else {
						$offset++;
					}
				}
				$previousToken = 'quoted';
				$expectOperand = false;
			// Match a dollar-quote opener ($$ or $tag$) at this offset; \G prevents matching later text.
			} elseif ($char === '$' && preg_match('/\G\$(?:[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)?\$/', $sql, $match, 0, $offset)) {
				$delimiter = $match[0];
				$end = strpos($sql, $delimiter, $offset + strlen($delimiter));
				$offset = $end === false ? $length : $end + strlen($delimiter);
				$previousToken = 'quoted';
				$expectOperand = false;
			// Match a whole SQL word/identifier here, allowing non-ASCII bytes and internal $ signs.
			} elseif (preg_match('/\G[a-zA-Z_\x80-\xff][a-zA-Z0-9_$\x80-\xff]*/', $sql, $match, 0, $offset)) {
				$word = $match[0];
				$keyword = strtolower($word);
				$qualified = $previousToken === '.';
				// Infix LIKE needs a completed left operand; a function name starts an operand instead.
				$isOperator = !$expectOperand && !$qualified;
				if ($word === 'like' && $start > 0 && $sql[$start - 1] === ' ' && $start + 4 < $length && $sql[$start + 4] === ' ' && $isOperator) {
					$result .= 'ilike';
					$offset += strlen($word);
					$previousToken = $word;
					$expectOperand = true;
					continue;
				}
				$offset += strlen($word);
				// A word after a dot is a column identifier, even when its spelling is the AS keyword.
				if ($qualified) {
					$expectOperand = false;
				} elseif ($keyword !== 'not') {
					// Clause boundaries introduce expressions; expression operators introduce their right operand.
					// NOT preserves the state for both unary NOT like(...) and infix value NOT LIKE pattern.
					$expectOperand = in_array($keyword, ['select', 'where', 'having', 'on', 'returning', 'when', 'then', 'else', 'case', 'and', 'or', 'as', 'values', 'distinct', 'all', 'limit', 'offset', 'from', 'join', 'into', 'using', 'union', 'intersect', 'except', 'lateral'], true)
						|| ($keyword === 'by' && in_array(strtolower((string)$previousToken), ['order', 'group', 'partition'], true))
						|| (!$expectOperand && in_array($keyword, ['like', 'ilike', 'similar', 'between', 'in', 'is', 'escape', 'collate', 'overlaps', 'to'], true));
				}
				$previousToken = $qualified ? 'qualified identifier' : $word;
			} else {
				$offset++;
				if (!ctype_space($char)) {
					$previousToken = $char;
					// Numbers and closing delimiters complete operands; punctuation operators and openings need one.
					$expectOperand = !ctype_digit($char) && $char !== ')' && $char !== ']';
				}
			}
			$result .= substr($sql, $start, $offset - $start);
		}
		return $result;
	}
}

if (!function_exists('db_modify')) {
	/**
	 * Execute a write with the existing logging and error handling.
	 * @param string $qtext SQL with escaped values, or driver-native placeholders when binding parameters.
	 * @param string $spor Caller context recorded in error logs.
	 * @param bool $global Whether to use the master connection.
	 * @param array|null $params Bound values: use $1, $2, ... on PostgreSQL and ? on MySQL/MariaDB.
	 * @param bool $returnAffectedRows Return the driver's affected-row count on success instead of the legacy status.
	 * @return int|string Affected rows when requested; otherwise the tab-separated status code and message.
	 */
	function db_modify($qtext, $spor, $global = false, ?array $params = null, bool $returnAffectedRows = false) {
		global $brugernavn;
		global $connection,$customAlertText;
		global $db,$db_skriv_id,$db_type;
		global $sqdb,$sqhost,$squser,$sqpass;
		global $webservice;

		$temp = applicationLogDirectory((string)$db);

		$qtext=injecttjek($qtext);

		// When $global=true, run the query against the global database instead of the user's database.
		$use_connection = db_query_connection($global);

		// 20261114 the activity log of master data (includes/dataAudit.php): only for a write in the company's own database
		$dataAudit = null;
		if ($use_connection && !$global && $params === null && preg_match('/^\s*(update|insert|delete)\b/i', $qtext)) {
			if (!function_exists('data_audit_before')) include_once(__DIR__ . '/dataAudit.php');
			$dataAudit = data_audit_before((string) $qtext, false, $use_connection);
		}

		#20190704 START
		if (!$use_connection) { # 20261210 db_connect() failed (e.g. "too many clients"): the driver functions below would end the request with a TypeError
			$db_query = false;
			error_log("db_modify: no database connection | $spor | $qtext");
		} elseif ($db_type == "mysql" || $db_type == "mysqli") {

			$db_query = $params === null
				? mysqli_query($use_connection, $qtext)
				: mysqli_execute_query($use_connection, $qtext, $params);
			if (!$db_query) {
				$error_message = "Error executing query: " . mysqli_error($use_connection) . " | Query: $qtext";
				error_log($error_message);

			}

		}else {
			$qtext = db_normalize_like_operators($qtext, pg_parameter_status($use_connection, 'standard_conforming_strings') !== 'off');
			$db_query = $params === null
				? pg_query($use_connection, $qtext)
				: pg_query_params($use_connection, $qtext, $params);
		}
		#20190704 END
		// The count is read before the activity log's queries run on the same connection.
		$affectedRows = null;
		if ($returnAffectedRows && $db_query) {
			$affectedRows = ($db_type === 'mysql' || $db_type === 'mysqli')
				? mysqli_affected_rows($use_connection)
				: pg_affected_rows($db_query);
		}
		if ($dataAudit && $db_query) data_audit_after($dataAudit, $db_query);
		
		(isset($db)) ? $db=trim($db) : $db='';
		if ($db_skriv_id>1 && $db != $sqdb) {
			applicationLogAppend("$temp/.ht_modify.log", [
				"-- ".$brugernavn." ".date("Y-m-d H:i:s").": ".$spor.": ".$db_skriv_id."\n",
				$qtext.";\n",
			]);
		}
		if (!$db_query) { #20190704
			#if ($db_type=="mysql")       $errtxt = mysql_error($connection);
			if (!$use_connection) $errtxt = 'No database connection';
			elseif ($db_type=="mysqli") $errtxt = mysqli_error($use_connection); #20190704
			else $errtxt=pg_last_error($use_connection);
			applicationLogAppend("$temp/.ht_modify.log", [
				"-- ".$brugernavn." ".date("Y-m-d H:i:s").": ".$spor."\n",
				"-- Fejl!! ".$qtext." | $errtxt;\n",
			]);
			$message=$db." | ".$qtext." | ".$spor." | ".$brugernavn." ".date("Y-m-d H:i:s")." | $errtxt";
			if (!empty($GLOBALS['db_throw_errors'])) {
				throw new RuntimeException('Database write failed.');
			}
			if (!$use_connection && strstr($spor,"includes/opdat")) { # 20261210 an update must stop here, also in webservice mode, so it cannot go on and record its version
				throw new RuntimeException('Database update stopped: no database connection.');
			}
			if (strstr($spor,"includes/opdat")) {
				if (applicationLogPathAllowed("$temp/opdatfejl.txt") && file_exists("$temp/opdatfejl.txt")) {
					$ff=fopen("$temp/opdatfejl.txt","r");
					$lastmail=trim(fgets($ff));
					fclose($ff);
				} else $lastmail=0; 
				if($lastmail!=date("U")) {
					if ($sqdb == 'develop') echo "$message<br>";
					else {
						$headers = 'From: fejl@saldi.dk'."\r\n".'Reply-To: fejl@saldi.dk'."\r\n".'X-Mailer: PHP/' . phpversion();
						mail('fejl@saldi.dk', 'SALDI Opdat fejl', $message, $headers);
					}
					applicationLogAppend("$temp/opdatfejl.txt", date("U")."\n", 'w');
				} 
			} else {
				if (!function_exists('saldi_error_box')) include_once(__DIR__ . '/errorReport.php');
				$message .= " | ".saldi_error_ref(); #20261104 the error box's reference, so a customer's report can be matched to this mail
				if (applicationLogPathAllowed("$temp/modifyfejl.txt") && file_exists("$temp/modifyfejl.txt")) {
					$ff=fopen("$temp/modifyfejl.txt","r");
					$lastmail=trim(fgets($ff));
					fclose($ff);
				} else $lastmail=0; 
				if($lastmail!=date("U")) { 
					if ($sqdb == 'develop') echo "$message<br>";
					else {
						$headers = 'From: fejl@saldi.dk'."\r\n".'Reply-To: fejl@saldi.dk'."\r\n".'X-Mailer: PHP/' . phpversion();
						mail('fejl@saldi.dk', 'SALDI Fejl - modify', $message, $headers);
					}
					applicationLogAppend("$temp/modifyfejl.txt", date("U")."\n", 'w');
				} 
				// if ($db_type=="mysql") {
				// 	mysql_query("ROLLBACK");
				// } elseif ($db_type=="mysqli") { #20190704
				// 	mysqli_query($connection, "ROLLBACK");
				// }
				#if ($db_type == "mysql" || $db_type == "mysqli") {
					#mysqli_query($connection, "ROLLBACK");
				#}
						
				(isset($customAlertText))?$alerttekst=$customAlertText:$alerttekst="Uforudset hændelse, kontakt salditeamet på telefon 4690 2208";
				if ($webservice) {
					global $db_modify_fejl; #20260729 SZ surface write failures so posting-path callers can detect a failed statement even though they don't check this return value (SD-595)
					$db_modify_fejl = true;
					return ('1'.chr(9)."$alerttekst");
				}
				$shown = saldi_error_box($spor, (string) $errtxt, $qtext, true); #20261104 the error box (includes/errorReport.php) instead of the plain alert
				if ($shown === 'nested') return ('1'.chr(9)."$alerttekst"); // a failure inside the box itself: no second box, no exit
				if ($shown === 'nosession') alert("$alerttekst"); // CLI, cron, API: as before
				exit;
			}
		}
		if ($returnAffectedRows && $db_query) {
			return $affectedRows;
		}
		return ('0'.chr(9).'query accepted');
	}
}

if (!function_exists('db_select')) {
	/**
	 * Execute a SELECT against the tenant or master connection and log query errors.
	 *
	 * @param string $qtext SQL with escaped external values or placeholders for bound parameters.
	 * @param string $spor Caller context recorded in error logs.
	 * @param bool $global Whether to use the master connection.
	 * @param array|null $params Optional driver-bound parameters, in the connection's encoding.
	 * @return mysqli_result|\PgSql\Result|bool Database result or failure.
	 */
	function db_select($qtext, $spor, $global = false, ?array $params = null) {
		global $brugernavn;
		global $connection,$customAlertText;
		global $db,$db_type;
		global $s_id,$sqdb,$sqhost,$squser,$sqpass;

		if (!function_exists('alert')) include(__DIR__ . '/std_func.php'); #20230730

		$qtext=injecttjek($qtext);

		// When $global=true, run the query against the global database instead of the user's database.
		$use_connection = db_query_connection($global);

		$runtimeTemp = dirname(__DIR__) . '/temp/' . $db;
		$temp = applicationLogDirectory((string)$db);

		if ($runtimeTemp === $temp && !file_exists($runtimeTemp)) {
			// Posting still needs the runtime directory when temp is symlinked outside the installation.
			if (!applicationLogCreateDirectory($runtimeTemp) && is_link(dirname($runtimeTemp))) {
				sharedDirectory($runtimeTemp);
			}
			$onlineTxt = date("Y-m-d")." ".date("H:i:s")." ".($_SERVER['REMOTE_ADDR'] ?? '')." ".$s_id." ".$db." ".$brugernavn."\n";
			applicationLogPutContents('.ht_online.log', $onlineTxt, true, (string)$db);
		}
		if (!$use_connection) { # 20261210 db_connect() failed (e.g. "too many clients"): report it as a failed query instead of a TypeError
			$query = false;
			$errtxt = 'No database connection';
			error_log("db_select: no database connection | $spor | $qtext");
		} elseif ($db_type == "mysql" || $db_type == "mysqli") {
			// Use mysqli for MySQL as mysql_query() is deprecated
			$query = $params === null
				? mysqli_query($use_connection, $qtext)
				: mysqli_execute_query($use_connection, $qtext, $params);
			$errtxt = mysqli_error($use_connection);  // Use mysqli_error for both MySQL and MySQLi
		} else {
			$qtext = db_normalize_like_operators($qtext, pg_parameter_status($use_connection, 'standard_conforming_strings') !== 'off');
			$query = $params === null
				? pg_query($use_connection, $qtext)
				: pg_query_params($use_connection, $qtext, $params);
			$errtxt = pg_last_error($use_connection);
			if ($errtxt && empty($GLOBALS['db_throw_errors'])) {
				error_log("db_select failed: $qtext");
				// 20260907 CL/LH Removed the ROLLBACK added 20260824 (#503, SST-672): db_select() only alerts and
				// continues on the first error, so the rollback discarded the work already done inside a
				// transaktion('begin') block and every later write autocommitted - a failed posting became a
				// partial posting instead of the previous all-or-nothing failure. The aborted transaction is
				// the caller's to roll back (SD-595 $db_modify_fejl pattern, finans/bogfor.php).
			}
		}

		if ($errtxt)	{		
			if (!empty($GLOBALS['db_throw_errors'])) {
				applicationLogAppend("$temp/.ht_select.log", "-- Fejl!! $qtext | $errtxt;\n");
				throw new RuntimeException('Database query failed.');
			}
			$db=trim($db);
			$linje="";
			if (applicationLogPathAllowed("$temp/lasterror.txt") && file_exists("$temp/lasterror.txt")) {
				$fp=fopen("$temp/lasterror.txt","r");
				$linje=trim(fgets($fp));
				fclose($fp);
			}
			#list($tmp,$tmp2)=explode("\n",$errtxt);

			$lines = explode("\n", $errtxt);
			$tmp = $lines[0] ?? NULL;  
			$tmp2 = $lines[1] ?? NULL;

			$tmp.="_".date("h:i");
			if ($linje != $tmp) {
				applicationLogAppend("$temp/lasterror.txt", "$tmp");
				applicationLogAppend("$temp/lasterror.txt", [
					"-- ".$brugernavn." ".date("Y-m-d H:i:s").": ".$spor."\n",
					"-- Fejl!! ".$qtext." | $errtxt;\n",
				]);
				// if (!strpos($errtxt,'current transaction is aborted, commands ignored until end of transaction block')) {
				if (!function_exists('saldi_error_box')) include_once(__DIR__ . '/errorReport.php');
				if (applicationLogPathAllowed("$temp/selectfejl.txt") && file_exists("$temp/selectfejl.txt")) {
					$ff=fopen("$temp/selectfejl.txt","r");
					$lastmail=trim(fgets($ff));
					fclose($ff);
				} else $lastmail=0; 
				if($lastmail!=date("U")) {
					$message=$db." | ".$qtext." | ".$spor." | ".$brugernavn." ".date("Y-m-d H:i:s")." | $errtxt | ".saldi_error_ref(); #20261104 + the error box's reference
					if ($sqdb == 'develop') echo "$message<br>";
					else {
						$headers = 'From: fejl@saldi.dk'."\r\n".'Reply-To: fejl@saldi.dk'."\r\n".'X-Mailer: PHP/' . phpversion();
						mail('fejl@saldi.dk', 'SALDI Fejl - select', $message, $headers);
					}
					applicationLogAppend("$temp/selectfejl.txt", date("U")."\n", 'w');
				} 
				(isset($customAlertText))?$alerttekst=$customAlertText:$alerttekst="Uforudset hændelse, kontakt salditeamet på telefon 4690 2208";
				if (strpos($spor,'sqlquery_io')) echo "$errtxt<br>";
				if (saldi_error_box($spor, (string) $errtxt, $qtext, false) === 'nosession') alert("$alerttekst"); #20261104 the error box; the page goes on as before
			} else {
				#	$customAlertText saettes i connect.php;
				(isset($customAlertText))?$alerttekst=$customAlertText:$alerttekst="Uforudset hændelse, kontakt salditeamet på telefon 4690 2208";
				echo $fejltxt; 
				if (!function_exists('saldi_error_box')) include_once(__DIR__ . '/errorReport.php');
				$shown = saldi_error_box($spor, (string) $errtxt, $qtext, true); #20261104 the error box instead of the plain alert
				if ($shown === 'nested') return $query;
				if ($shown === 'nosession') alert("$alerttekst");
				exit;
			}
		} else {
			applicationLogAppend("$temp/.ht_select.log", [
				"-- ".$brugernavn." ".date("Y-m-d H:i:s").": ".$spor."\n",
				$qtext.";\n",
			]);
		}
		return $query;
	}
}

if (!function_exists('db_catalog_setval')) { // <-- Never used
	function db_catalog_setval($seq, $val, $bool) {
		global $db_type;
		return pg_catalog.setval($seq, $val, $bool); // <-- invalid function
	}
}

if (!function_exists('db_fetch_array')) {
	function db_fetch_array($qtext) {
		global $db_type;
 		if ($db_type == "mysql" || $db_type == "mysqli") {
            if ($qtext && $qtext !== false) {
                return mysqli_fetch_array($qtext, MYSQLI_BOTH);
            } else {
                error_log("Error: db_fetch_array() - Invalid query result");
                return false;
            }
        } else {
            if ($qtext && $qtext !== false) {
                return pg_fetch_array($qtext);
            } else {
                error_log("Error: db_fetch_array() - Invalid query result (pg)");
                return false;
            }
        }
	}
}


if (!function_exists('db_field_name')) {
	/**
	 * Get a column name from a query result.
	 *
	 * @param mysqli_result|\PgSql\Result $result Query result containing the column.
	 * @param int $fieldIndex Zero-based column index.
	 * @return string|false Column name, or false when field metadata is unavailable.
	 */
	function db_field_name($result, $fieldIndex) {
		global $db_type;
		if ($db_type=="mysql" || $db_type=="mysqli") {
			$field = mysqli_fetch_field_direct($result, $fieldIndex);
			return $field === false ? false : $field->name;
		}
		return pg_field_name($result, $fieldIndex);
	}
}

if (!function_exists('db_field_type')) {
	/**
	 * Get a column type from a query result.
	 *
	 * @param mysqli_result|\PgSql\Result $result Query result containing the column.
	 * @param int $fieldIndex Zero-based column index.
	 * @return string|false Legacy MySQL type label or PostgreSQL type name, or false when metadata is unavailable.
	 */
	function db_field_type($result, $fieldIndex) {
		global $db_type;
		if ($db_type=="mysql" || $db_type=="mysqli") {
			$field = mysqli_fetch_field_direct($result, $fieldIndex);
			if ($field === false) {
				return false;
			}
			// Keep the labels returned by the original mysql_field_type() for API/export headers.
			return match ($field->type) {
				MYSQLI_TYPE_TINY, MYSQLI_TYPE_SHORT, MYSQLI_TYPE_LONG, MYSQLI_TYPE_LONGLONG, MYSQLI_TYPE_INT24, MYSQLI_TYPE_BIT => 'int',
				MYSQLI_TYPE_FLOAT, MYSQLI_TYPE_DOUBLE, MYSQLI_TYPE_DECIMAL, MYSQLI_TYPE_NEWDECIMAL => 'real',
				MYSQLI_TYPE_STRING, MYSQLI_TYPE_VAR_STRING => 'string',
				MYSQLI_TYPE_TINY_BLOB, MYSQLI_TYPE_MEDIUM_BLOB, MYSQLI_TYPE_LONG_BLOB, MYSQLI_TYPE_BLOB => 'blob',
				MYSQLI_TYPE_DATE, MYSQLI_TYPE_NEWDATE => 'date',
				MYSQLI_TYPE_TIME => 'time',
				MYSQLI_TYPE_DATETIME => 'datetime',
				MYSQLI_TYPE_TIMESTAMP => 'timestamp',
				MYSQLI_TYPE_YEAR => 'year',
				MYSQLI_TYPE_NULL => 'null',
				MYSQLI_TYPE_ENUM => 'enum',
				MYSQLI_TYPE_SET => 'set',
				MYSQLI_TYPE_GEOMETRY => 'geometry',
				default => 'unknown',
			};
		}
		return pg_field_type($result, $fieldIndex);
	}
}

if (!function_exists('db_fetch_row')) {
	function db_fetch_row($qtext) {
		global $db_type;
		if ($db_type=="mysql" || $db_type=="mysqli") return mysqli_fetch_row($qtext);
		else return pg_fetch_row($qtext);
	}
}

if (!function_exists('db_num_rows')) {
	function db_num_rows($qtext){
		global $db_type;
		if ($db_type=="mysql" || $db_type=="mysqli") return mysqli_num_rows($qtext);
		else return pg_num_rows($qtext);
	}
}

if (!function_exists('db_num_fields')) {
	function db_num_fields($qtext) {
		global $db_type;
		if ($db_type=="mysql" || $db_type=="mysqli") return mysqli_num_fields($qtext);
		else return pg_num_fields($qtext);
	}
}

if (!function_exists('transaktion')) {
	function transaktion($qtext){
		global $brugernavn;
		global $db_type;
		global $db;
		global $connection; #20190704
		global $db_modify_fejl; #20260729 SZ (SD-595)
		global $db_transaktion_depth; #20260804 SZ track nesting so an inner begin() (e.g. bogfor() calling transaktion('begin') again inside an already-open outer transaction) doesn't wipe out an earlier failure recorded by the outer transaction (SD-595)

		$temp = applicationLogDirectory((string)$db);
		applicationLogAppend("$temp/.ht_modify.log", [
			"-- ".$brugernavn." ".date("Y-m-d H:i:s").": ".$qtext."\n",
			$qtext.";\n",
		]);
		$qtext_trim = strtolower(trim($qtext));
		if ($qtext_trim == 'begin') {
			if (!$db_transaktion_depth) $db_modify_fejl = false; #20260729 SZ reset the write-failure flag only when opening the outermost transaction (SD-595)
			$db_transaktion_depth = ($db_transaktion_depth ?: 0) + 1;
		} elseif (($qtext_trim == 'commit' || $qtext_trim == 'rollback') && $db_transaktion_depth) {
			$db_transaktion_depth--;
		}
		if (!$connection) {
			error_log("transaktion: no database connection | $qtext"); # 20261210 db_connect() failed; the next db_modify()/db_select() reports it
		} elseif ($db_type == "mysql" || $db_type == "mysqli") {
			$query = mysqli_query($connection, $qtext);
		} else {
			$query = pg_query($connection, $qtext);
		}

	}
}

if (!function_exists('db_escape_string')) {
	/**
	 * Escape SQL string contents, normally normalizing application text to the connection encoding first.
	 * @param string $qtext String contents, without surrounding SQL quotes.
	 * @param bool $normalizeEncoding False for values already returned in the connection encoding.
	 * @return string Escaped contents, without surrounding SQL quotes.
	 */
	function db_escape_string($qtext, bool $normalizeEncoding = true) {
		global $db_type, $db_encode;
		global $connection; #20190704
		global $db_encode;
		$qtext = str_replace("\0", "", $qtext);
		if ($normalizeEncoding) {
			if ($db_type == "mysql" || $db_type == "mysqli" || !$connection) {
				$utf8Connection = ($db_encode == 'UTF8'); # db_connect() sets the MySQL charset (and the Postgres client encoding) from $db_encode
			} else {
				$utf8Connection = (pg_client_encoding($connection) == 'UTF8'); #20261113 the connection's real encoding, also when $db_encode is unset (MB-135)
			}
			if ($utf8Connection) {
				if (!mb_check_encoding($qtext, 'UTF-8')) {
					$qtext = mb_convert_encoding($qtext, 'UTF-8', 'Windows-1252');
				}
			} elseif (is_string($qtext) && preg_match('/[\x80-\xFF]/', $qtext) && mb_check_encoding($qtext, 'UTF-8')) { #20261109 LATIN9 connection: UTF-8 input becomes Windows-1252, like the browser posts (MB-135)
				$qtext = mb_convert_encoding($qtext, 'Windows-1252', 'UTF-8');
			}
		}
		if (!$connection) { # 20261210 no connection (db_connect() failed): escape as the driver would, so the caller gets its error from the query
			if ($db_type=="mysql" || $db_type=="mysqli") {
				return strtr("$qtext", array("\\" => "\\\\", "'" => "\\'", '"' => '\\"', "\n" => "\\n", "\r" => "\\r", "\x1a" => "\\Z"));
			}
			return str_replace("'", "''", "$qtext"); # standard_conforming_strings is on (the PostgreSQL default)
		}
		if ($db_type=="mysql" || $db_type=="mysqli") return mysqli_real_escape_string($connection, "$qtext"); #20261125 'mysql' has a mysqli connection too (db_connect())
		else return pg_escape_string($connection, "$qtext");
	}
}

if (!function_exists('db_escape_like_pattern')) {
	// 20260925 CL/NTR - escapes literal '%', '_' and the escape character itself ('\') in a LIKE/ILIKE
	// search term BEFORE it is wrapped in the caller's own leading/trailing '%' wildcards. Without this,
	// a user typing a lone '%' or '_' (or a run of them, e.g. "%_%") turns their search box into an active
	// SQL wildcard instead of a literal character to match - on Postgres ILIKE this can match the entire
	// column (a de facto "select all"), which is surprising to the user and, in reports that use a
	// non-empty search term to bypass other filters (see lager/lagerstatus.php's $lsHasTextSearch), can
	// also defeat those filters for what looks like an empty/no-op search.
	// Callers still run the result through db_escape_string() for quote/SQL-injection safety and still
	// add their own LIKE ESCAPE '\' clause - this only neutralises the term's own wildcard characters.
	function db_escape_like_pattern($term) {
		return str_replace(
			array('\\', '%', '_'),
			array('\\\\', '\\%', '\\_'),
			$term
		);
	}
}

if (!function_exists('db_exists')) {
	function db_exists($tmpDb) {
		global $db_type;
		$tmpDb = db_escape_string($tmpDb);
		if ($db_type=="mysql" || $db_type=="mysqli") {
			$qtxt="SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = '$tmpDb'";
			$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			(db_fetch_array($q))?$db_exists=1:$db_exists=0;
		} else {
			$qtxt="SELECT datname FROM pg_catalog.pg_database where datname='$tmpDb'";
			$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
			(db_fetch_array($q))?$db_exists=1:$db_exists=0;
		}	
		return($db_exists);
	}
}

if (!function_exists('db_cast')) {
	// 20261016 Sawaneh Review (PR #803): a cast MySQL and Postgres both accept: text -> CHAR, integer -> SIGNED on MySQL.
	function db_cast($expr, $type) {
		global $db_type;
		if (in_array($db_type, array('mysql', 'mysqli'), true)) {
			return "cast($expr as " . ($type === 'text' ? 'char' : 'signed') . ")";
		}
		return "cast($expr as $type)";
	}
}

if (!function_exists('saldi_schema_filter')) {
	// 20261016 Sawaneh Review (PR #803): information_schema spans every database the user can see on MySQL, so a
	// column/table check must name this one; appended to a WHERE on information_schema.columns/tables.
	function saldi_schema_filter() {
		global $db_type;
		return in_array($db_type, array('mysql', 'mysqli'), true) ? " and table_schema = DATABASE()" : " and table_schema = current_schema()";
	}
}

if (!function_exists('tbl_exists')) {
	function tbl_exists($table) {
 		global $connection,$db,$db_type;
		if ($db_type=="mysql") {
			# 20260812 CL/LH (SD-644): COUNT(*) returnerer altid en raekke - tjek vaerdien, ikke om der kom en raekke
			# 20260827 CL/NTR (SD-644): SELECT 1 i stedet for COUNT(*) - COUNT(*) gav altid en raekke, saa "kom der en raekke" sagde intet om tabellen findes
			$qtxt="SELECT 1 FROM information_schema.tables WHERE table_schema = '$db' AND table_name = '$table'";
			(db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)))?$tbl_exists=1:$tbl_exists=0;
		}	elseif ($db_type=="mysqli") {
			$qtxt="SELECT 1 FROM information_schema.tables WHERE table_schema = '$db' AND table_name = '$table'";
			(db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__)))?$tbl_exists=1:$tbl_exists=0;
		} else {
			$qtxt="SELECT tablename FROM pg_tables where tablename='$table'";
			$r=db_fetch_array(db_select($qtxt,__FILE__ . " linje " . __LINE__));
			($r['tablename'])?$tbl_exists=1:$tbl_exists=0;
		}
		return($tbl_exists);
	}
}

if (!function_exists('check_periode_luk')) {
	# 20260812 CL/LH (SD-644) PHP-side periodelaas: PR #402 tilfoejede kaldene i finans/bogfor.php:227
	# og includes/ordrefunc.php:1187 (og DB-triggeren i includes/betweenUpdates.php), men aldrig selve
	# PHP-funktionen, saa al kassekladde-bogfoering fatalede. Returnerer en fejltekst hvis maaneden for
	# $transdate er lukket i moms_periode_luk, ellers false. Triggeren er fortsat den haarde haandhaevelse;
	# dette er den venlige forhaandskontrol.
	function check_periode_luk($transdate) {
		if (!$transdate || !tbl_exists('moms_periode_luk')) return false;
		$transdate = db_escape_string($transdate);
		$qtxt  = "SELECT kalender_aar, kalender_maaned FROM moms_periode_luk ";
		$qtxt .= "WHERE kalender_aar = EXTRACT(YEAR FROM CAST('$transdate' AS DATE)) ";
		$qtxt .= "AND kalender_maaned = EXTRACT(MONTH FROM CAST('$transdate' AS DATE)) ";
		$qtxt .= "AND status = 'closed'";
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			return "Perioden ".sprintf('%02d',$r['kalender_maaned'])."-".$r['kalender_aar']." er lukket for bogfoering - kontakt bogholder for at genaabne.";
		}
		return false;
	}
}

if (!function_exists('db_create')) {
	function db_create($db) {
		global $connection,$db_encode,$db_type,$sqhost,$squser,$sqpass;
		if ($db_type=="mysql" or $db_type=="mysqli") { #RG_mysqli
			if ($db_encode=="UTF8") db_modify("CREATE DATABASE $db CHARACTER SET utf8mb4",__FILE__ . " linje " . __LINE__); #20261109 not the server default (MB-135)
			else db_modify("CREATE DATABASE $db",__FILE__ . " linje " . __LINE__);
			db_select_database($connection, $db);
			if ($db_encode=="UTF8") db_modify("SET character_set_client = 'utf8mb4'",__FILE__ . " linje " . __LINE__); #20261109 match db_connect() (MB-135)
			else db_modify("SET character_set_client = 'LATIN1'",__FILE__ . " linje " . __LINE__);
		} else {
			if ($db_encode=="UTF8") db_modify("CREATE DATABASE $db encoding = 'UTF8' template template0",__FILE__ . " linje " . __LINE__);
			else db_modify("CREATE DATABASE $db encoding = 'LATIN9' template template0",__FILE__ . " linje " . __LINE__);
			db_close($connection);
			$connection = db_connect ($sqhost,$squser,$sqpass,$db,__FILE__ . " linje " . __LINE__);
		}
	}
}

if (!function_exists('injecttjek')) {
	function injecttjek($qtext) {
		global $brugernavn,$db;
		$temp = applicationLogDirectory((string)$db);
		if (strpos($qtext,';')) {
			$tjek=1;
			for ($x=0;$x<strlen($qtext);$x++) {
				if ($tjek==1 && substr($qtext,$x,1)=="'" && substr($qtext,$x-1,1)!="\\") $tjek=0;
				elseif ($tjek==0 && substr($qtext,$x,1)=="'" && substr($qtext,$x-1,1)!="\\") $tjek=1;
				if ($tjek && substr($qtext,$x,1)==";") {	
					$s_id=session_id();
					$txt="SQL injection registreret!!! - Handling logget & afbrudt";
					alert("$txt");
					applicationLogAppend("$temp/.ht_modify.log", [
						"-- ".$brugernavn." ".date("Y-m-d H:i:s")."\n",
						"-- SQL injection fra ".$_SERVER["REMOTE_ADDR"]." | " .$qtext.";\n",
					]);
					$s_id=session_id();
					include("../includes/connect.php");
					$db_modify("delete from online where session_id = '$s_id'");
					print "<meta http-equiv=\"refresh\" content=\"0;URL=../index/index.php\">";
					exit;
				}
			} 
		} 
		return("$qtext");
	}
}
?>
