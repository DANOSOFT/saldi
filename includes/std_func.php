<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/std_func.php --- ver 5.1.1 --- 2026-12-07 ---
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
// 20220110 PHR Function 'sync_shop_vare' Check if item is a stock item
// 20200125 PHR Added func getAvailable, added it to func sync_shop_vare and addef func sync_shop_vare to func lagerreguler
// 20220514 PHR Function findtekst. Added str_replace('\n\n',"\n\n" to newTxt
// 20220603 PHR Function 'sync_shop_vare.' Added search for items that is part of items that is part of items
// 20220628 PHR Function usdate. Corrected type $slutaar was $slutadaar ???
// 20220716 PHR Function tekster. Texts is not fetched from 'inportfiler/egne_tekster.csv' if file exists
// 20220716 PHR Function usdecimal. $tal (number) is now trimmed as it returned 0 if space in either end.
// 20230224 CA  Function findtekst. If tekstid has other characters than digits it returns tekstid. 
//              So when developing just write findtekst('Text showed', $sprog_id)
// 20230321 PHR Added "-colorspace RGB" in function barcode to make it work in Ubuntu 20; #20230321
// 20230623 PHR Addad function 'str_starts_with' (included in php8)
// 20230707 PHR Moved some functions to stdFunc/
// 20230730 LOE Minor modifications, absolute path for stdFunc* 
// 20230801 LOE locateDir() created, this assists to search for a file with relation to accounting directory
// 20240416 LOE Converted some strings to int before maths operation and also Initialized $bynavn = null 
// 20240726 PHR function findtekst now accepts textstring as first argument
// 20240815 PHR function findtekst moved to stdFunc/findTxt.php
// 20240925 PBLM we now send price to the api aswell
// 20250113 PHR function find_lagervaerdi - fiscal_year
// 20250130 migrate utf8_en-/decode() to mb_convert_encoding
// 20250321 LOE Updated with various changes and new additions from multiple updates including comments
// 20250323 LOE Checks if input is set, ensures it doesn't exceed 80 characters, and sanitizes it to prevent XSS attacks.
// 20250405 LOE if_isset() updated and to check explicitly if array keys exist if they are arrays.
// 20250630 PHR Minor change in transtjek
// 20250811 PHR Another minor change in transtjek
// 20251106 LOE Added z-index to tekstboks function
// 20260127 Saul - - fixed.  Asking if you want to edit this 'text' if its new item.
// 20260127 PHR corrected error in function get_next_order_number
// 20260217 PHR added "(float)$tal" in function afrund
// 20260429 PHR Check for $regnaar in function transtjek()
// 20260518 CL/PHR copy_row() springer batch_due_date og batch_batch_no over ved kopiering af ordrelinjer
// 20260602 NTR Changed if_isset to accept nested keys as an array, so you can do if_isset($array, $default, ['key1', 'key2']) to check for $array['key1']['key2']
// -------- As well as adding the ability to check for object properties if you pass an object instead of an array and the key is a string, so you can do if_isset($object, $default, 'property') to check for $object->property
// -------- And changed it to treat boolean falses as "set" so the value it returned the value instead of a hardcoded null.
// 20260604 CL/PHR cvrnr_land/cvrnr_omr: added $baseCountry param — single-letter+digit CVR (NIF) treated as domestic; home country configurable via settings.baseCountry
// 20260706 CX/PHR get_next_invoice_number uses SAVEPOINT when called inside an active transaction to avoid premature commit during invoice posting
// 20260727 Sawaneh sync_shop_price/sync_shop_vare send shop updates with shopApiRequest() instead of backgrounded
//                 shell curl/wget: exit status and http code are captured, failures are logged and returned,
//                 item data is url-encoded so it can no longer reach the shell, and the shared curl.txt is gone
// 20260812 Sawaneh Review: sync_shop_vare initialises the stock values before the lagerstatus lookup, so a
//                 product without a row no longer warns or sends empty parameters, and __FILE__/__LINE__ are
//                 no longer sent to the shop - they belong in the local log, not in the shop's access log
// 20260815 CL/SZ Added moms_periode_luk_schema_status()/_ready()/_ensure_schema() -
//                explicit, idempotent table/function/trigger health check + repair for
//                the R5 periodelaasning migration (SD-646)
// 20260827 Sawaneh get_next_number: debtors and creditors draw from one shared kontonr sequence
//                 (highest number in use + 1, min 1000) instead of two independent first-free-gap
//                 series, so a debtor and a creditor can no longer receive the same number and a
//                 deleted account's number is never reused; kontonr above 8 digits (EAN-like
//                 outliers) are ignored when finding the highest, and if the 8-digit range is
//                 capped by an outlier the first number free in both series is used (SST-753)
// 20260827 LOE Checked for $r in the function sync_shop_vare, sync_shop_price before using it to avoid undefined variable notice. My comment of '#20211013 removed as associated comments have been earlier deleted
// 20260905 SZ Added genbestil_nettobeholdning()/beregn_genbestil() next to find_beholdning() -
//             lager/varer.php's reorder-suggestion formula had two branches that disagreed on
//             whether existing purchase proposals/orders were subtracted (MB-35)
// 20260908 CL/NTR Added is_input_too_long(): character-count (mb_strlen) limit check shared by every
//                  place that creates or renames a username (80) or account name (60), matching login.php
// 20260908 CDX/LH Let order-number allocation retain a caller-owned transaction (SST-765).
// 20260911 Sawaneh Added strip_placeholder_value() / strip_placeholder_sql_literals(): blank the
//                     literal "dummyvalue" Shoptech sends for empty address fields (JOB-115)
// 20260914 CL/NTR barcode(): no horizontal padding in the SVG so the bars span the full 285 px
//                  (vertical padding kept at 2 px) as we want to control padding in the print.
// 20260916 SS includes/permissions.php (roles, require_permission, audit_log) loaded here so every page has it.
// 20260924 Sawaneh SST-757: Added active_fiscal_years() and newest_active_fiscal_year(), the dashboard's fiscal-year lookup.
//                  Reused by the empty-regnskabsaar fallbacks in online.php, sager/ansatte.php and betweenUpdates.php.
//                  The not-deleted test is now NULL-safe on every backend, so MySQL no longer drops open years with an empty box10.
// 20260924 LOE SD-657 hide_revenue(): keep turnover from users without the Indstillinger right.
// 20260930 SS check_permissions() shared here (was three copies); read access ('2') counts (roles spec §4.4).
// 20261001 SS update_settings_value() treats NULL and 0 (user, till, group) as the same key, as the unique index on settings does; a concurrent insert of the same key is dropped (ON CONFLICT DO NOTHING).
// 20261002 CL/NTR Include stdFunc/findTxtUtf8.php (findtekst_utf8()).
// 20261005 SS stdFunc/pageChrome.php: page_breadcrumb() / page_help() for the shell's breadcrumb and Assist menu.
// 20261006 CL/NTR Docblocks of ifset()/if_isset(): plain-variable checks should use $var ?? $default (undefined variable still warns).
// 20261007 NTR Added global function to get_settings_value and update_settings_value.
// 20261007 MJ SST-830 barcode(): ask the SVG renderer to fill the box the label template
//                  gives the image, the way the PNG it replaced did. Templates set both
//                  width and height on $img, where the SVG default keeps its own ~9:1
//                  proportions, so the code printed about half as tall.
// 20261008 SS vat_registration() and vat_period_range(): vat.registered / vat.period (settings decision 19).
// 20261009 CL/NTR barcode(): use ctype_digit() instead of is_numeric() so only a pure
//                  13-digit string is treated as an EAN-13 candidate (is_numeric also
//                  accepted decimals, signs and scientific notation).
// 20261009 SS saldi_setcookie(): SameSite=Lax, Secure on https, HttpOnly unless JS reads it (settings redesign 4e, R11/C25).
// 20261023 CL/LH MB-94 active_fiscal_years(): a year counts as deleted whenever box10 is set, not only when it is 'on'.
//                deleteFiscalYear.php writes a date('U') timestamp there, which the old box10 <> 'on' test let through.
// 20261031 CL/ASR update_settings_value(): the text arguments are escaped by the caller again, as on master; master's callers pass db_escape_string()ed values, which the redesign's own escaping escaped a second time.
// 20261016 CL/MJ SST-876 sync_shop_vare(): a variant now publishes this warehouse's figure as stock and the sum of every warehouse as totalStock, like the non-variant branch and lager/shopStockIncludes/sync.php already did. It used to send whichever single lagerstatus row came back first and no total at all.
//                The fiscal_year in the stock-keeping lookup is cast, the dead is_integer() shop_id branch is gone, and shopSyncFailed() lets callers tell a real failure from an account with no webshop. shopSyncAlert() carries the one sentence the three user-facing call sites share.
// 20261022 CL/MJ SST-876 sync_shop_vare() takes a mode: 'stock' sends only the stock calls, which is all a receipt, a sale or a regulation changes, so eight calls per item become three. Every send goes to all three shops in one round, and a parent set is sent once per request rather than once per line that belongs to it. shopSyncMark()/shopSyncFlush() let a document send each item once with its final figure; shopSyncDrainQueue() delivers what an earlier request could not, reading the figures again rather than trusting a queued one; shopSyncFailedItems() and shopSyncAlertFailedItems() carry the item numbers to whichever page has a user to tell after it has committed.
// 20261023 CDX/MJ SST-876 Batch document lines before sets, bound backlog work, and report only the document items.
// 20261026 CDX/MJ SST-876 Share parent-set payload construction with queue recovery, including non-stock-managed sets.
// 20261023 CL/LH MB-94 active_fiscal_years(): a year counts as deleted whenever box10 is set, not only when it is 'on'.
//                  deleteFiscalYear.php writes a date('U') timestamp there, which the old box10 <> 'on' test let through.
// 20261026 CL/SZ hent_shop_ordrer, sync_shop_price and sync_shop_vare call every slot (box4/box5/box6) that is open
//                for intake or outbound in the shopify_legacy settings (SD-750); an empty box4 no longer
//                disables box5/box6. With no settings row every slot is open, as before.
// 20261101 CL/SS SD-792 The create_debtor PHPDoc names $headless and the exceptions of core edit 8.
// 20261027 CDX/MJ SST-876 Skip queue filesystem work without a webshop and defer backlog processing until transactions have committed.
// 20261027 CDX/MJ SST-876 Defer document sends until the outer transaction completes and send them before old backlog in the post-commit drain.
// 20261028 CDX/MJ SST-876 Log marker persistence failures and prioritize new updates over exhausted retries.
// 20261029 CDX/MJ SST-876 Include deferred item labels in the documented report state.
// 20261030 CL/MJ SST-876 The webshop warnings are load listeners (shopSyncOnLoad()) instead of <BODY onLoad>.
//                A browser keeps only the first onload, so the warning was lost after levering()'s cost-price alert.
// 20261031 CL/ASR update_settings_value(): the text arguments are escaped by the caller again, as on master; master's callers pass db_escape_string()ed values, which the redesign's own escaping escaped a second time.
// 20261103 LOE SST-936 Include dimensionSqlFragment() for the three Finans reports.
//              It now owns the department, employee and project filters those reports share.
// 20261104 LOE SST-940 Include datotidTilTekst() for the datotid columns the Dagbog and the check sheets format.
// 20261105 CL/LH sync_shop_price() and sync_shop_vare() open rest_api.log from this file's directory instead of the caller's.
//                From the REST API's endpoint directories the relative path missed, and fwrite() on the failed open threw.
//                lagerreguler() reads the API row with ?? so a tenant without one gives no warning.
//                lagerreguler() takes a partly used batch's share off batch_kob.rest; it added it, so rest exceeded the stock left.
//                It locks the item row until the caller's transaction ends, so two stock changes of one item do not interleave.
//                variant_beholdning becomes the variant's stock in all warehouses instead of the one warehouse just set.
//                lagerreguler() rounds the new stock to three decimals before taking the difference, as the row stores it.
//                Added stock_rows_condition(), which lagerreguler() takes stock out by and the REST API counts stock by.
//                A batch without a warehouse or variant is now taken out too, instead of a sale of no batch being booked.
// 20261105 CL/LH stock_rows_condition() compares the variant with a number instead of a quoted one, as Postgres and MySQL already read it.
//                sqlite, which the stock count tests post on, never finds coalesce()'s integer equal to a quoted number.
//                lager/optalling.php puts a counted stock on the oldest of these rows.
// 20261105 CL/MMR SD-807 tekstboks(), bokshjoerne() and infoboks() show the close button and tooltips in the user's language.
//                 The texts are escaped in the page charset (findtekst() + $charset), so æøå also show correctly on a non-UTF8 database.
// 20261109 CL/SZ SST-966 Added boks_charset() for tekstboks(), bokshjoerne() and infoboks().
//                If $charset is not set it follows $db_encode, so a text with æøå on a LATIN9 install no longer comes back empty from htmlspecialchars().
// 20261110 CL/SZ Sync of master into hml/shopify: sync_shop_vare() sends to the slots open for outbound (SD-750), not box4-box6.
//                The sku call skips slot 6. shopSyncApiConfigured() counts any of box4-box6, so an empty box4 no longer stops the queue.
// 20261110 CL/SZ SD-817 shopSyncApiConfigured() counts only a slot with a URL that is open for outbound in the shopify_legacy settings.
//                A tenant that has cut over no longer writes shopsync markers that are never sent.
// 20261113 CL/ASR cvrnr_omr(): Bulgaria (bg) and Croatia (hr) are EU countries, so their customers and suppliers are on the EU sales list and book to the item group's EU accounts, not as export.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261114 CL/ASR send_email() sends the mail once (it went out twice) and prints nothing: its one caller, the two-factor step, shows its own message.
// 20261123 CL/SZ SD-819 shopSyncApiConfigured() asks shopify_legacy_open_slots(), the rule shopify_legacy_endpoints() uses.
// 20261130 CL/MMR SST-1052 ftptest() runs ncftp through ncftpRun() (no shell).
// 20261207 CL/LH send_sms() no longer includes connect.php and online.php: it reads the master SMS key and counter through the master connection.
//                With permission enforcement on 'deny', online.php's page gate refused the login's SMS step, which declares no permission.
// 20261207 CL/LH lagerreguler() books the lagerstatus rows stock_rows_condition() finds, as its batches and the readers do (review #1199, Loe4g).
//                An item whose only row had warehouse 0 or NULL or variant NULL got a second row, and the readers counted both.
//                As set_warehouse_stock() in lager/optalling.php, the stock is what those rows hold together, the first gets the new stock and the warehouse and variant set, and the others 0.
include(__DIR__ . '/stdFunc/dkDecimal.php');
include(__DIR__ . '/stdFunc/nrCast.php');
include(__DIR__ . '/stdFunc/strStartsWith.php');
include(__DIR__ . '/stdFunc/usDecimal.php');
include(__DIR__ . '/stdFunc/dkAmountValid.php');
include(__DIR__ . '/stdFunc/dimensionSqlFragment.php');
include(__DIR__ . '/stdFunc/navStack.php');
include_once(__DIR__ . '/stdFunc/pageChrome.php');
include(__DIR__ . '/stdFunc/fefo.php');
include_once(__DIR__ . '/permissions.php');
include(__DIR__ . '/stdFunc/shopApiRequest.php');
include(__DIR__ . '/stdFunc/shopSyncQueue.php');
require_once(__DIR__ . '/stdFunc/shopSyncDocument.php');
include(__DIR__ . '/stdFunc/jsString.php');
include(__DIR__ . '/stdFunc/datotidTilTekst.php');
require_once(__DIR__ . '/shopify/coexistence.php');
if (!function_exists('locateDir')) {
	function locateDir($baseRelativeDir) {
		/**
		 * Locates a directory by moving up the directory tree.
		 * 
		 * This function starts with a given relative directory and checks if it exists. 
		 * If it doesn't, the function keeps moving one directory level up by prepending `../` 
		 * to the directory path. It stops after 5 iterations or if the directory is found.
		 *
		 * @param string $baseRelativeDir - The relative directory to locate.
		 * @return string - The path to the directory if found, or an empty string if not.
		 */
		$i = 0;
		while (!file_exists($baseRelativeDir)) {
			$baseRelativeDir = '../'.$baseRelativeDir;
			$i++;
			if ($i>5) return '';
		}
		return $baseRelativeDir;
/*
		// format of $baseRelativeDir == "importfiler";
		//  "foo", "bar" etc.
		$currentDir = __DIR__;
		// Get the file path of the directory above the current directory
		$parentDir = dirname(__DIR__); //account path
		$baseRelativeDir = $parentDir . "/" . $baseRelativeDir;
		return $baseRelativeDir;
*/
	}
}


if (!function_exists('dkdato')) {
	function dkdato($dato)
	{
		/**
		 * Converts a date from the format YYYY-MM-DD to the Danish date format DD-MM-YYYY.
		 *
		 * @param string $dato - The date in YYYY-MM-DD format.
		 * @return string - The formatted date in DD-MM-YYYY format.
		 */
		if ($dato) {
			list($year, $month, $day) = explode('-', $dato, 3);
			$month = (int)$month;
			$day = (int)$day;
			if ($month < 10) {
				$month = '0' . $month;
			}
			if ($day < 10) {
				$day = '0' . $day;
			}
			$dato = $day . "-" . $month . "-" . $year;
			return $dato;
		}
	}
}

if (!function_exists('get_relative')) {
    function get_relative() {
		/**
		 * Gets the relative path to navigate up the directory structure based on the current URL.
		 * It calculates the number of directory levels in the current URL's path and returns a relative path 
		 * consisting of `../` that allows you to move up in the directory structure.
		 * Usefull for includes inside include files, as it returns a relative path to the project root.
		 *
		 * @return string - The relative path to go up to the desired directory level.
		 */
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

include_once(__DIR__ . '/stdFunc/cookie.php');

if (!function_exists('ifset')) {
    function ifset($arrayOrVar, $key = null, $default = null) {
        /**
         * Custom function to safely check if a variable or an array key exists.
         *
         * - ifset($var)           // safely checks if $var is set, returns null if not
         * - ifset($array, $key)           // safely gets $array[$key] or returns null
         * - ifset($array, $key, $default)   // safely gets $array[$key] or returns $default
         * - ifset($array, null, $default)   // safely checks if $var is set or returns $default
         *
         * Behavior for special values:
         * ----------------------------------------
         * - `false`: Treated as "set".
         * - `null`: If the variable or array key is explicitly `null`
         * - `0`: Considered a valid value, returned as-is (0 is treated as set).
         * - `""` (empty string): Considered a valid value, returned as-is (empty string is set).
         * - Arrays: If the key exists, it returns the value. If not, it returns the default value.
         * - Closures: If `$default` is a `Closure`, it is only invoked (with no arguments) when
         *   the value is actually missing, so an expensive/mutable default (e.g. `array(...)`,
         *   a fresh object) can be passed as `fn() => array(...)` and built lazily instead of on
         *   every call regardless of whether it's used.
         * #############USECASE####################
		 * $sektion = ifset($_GET,'sektion', 0);
		 * $sektion = ifset($_GET,'sektion');
		 * $user = ifset($user);
		 * $id = ifset($id, null, 0);
		 * $rows = ifset($cache, 'key', fn() => expensive_lookup());
		 * ########################################
		 *
		 * For a plain-variable check with a default use `$id ?? 0` instead of this function: the
		 * variable is passed by value, so an undefined variable still raises "Undefined variable"
		 * before the call is made. Use ifset() for array/object key lookups, nested keys, no default
		 * and Closure defaults.
		 *
         * @param mixed $arrayOrVar The array or variable to check.
         * @param mixed $key        The key (if array is passed).
         * @param mixed $default    The default value to return if the variable or array's key is not
         *                          set, or a zero-arg Closure that produces it lazily.
         * @return mixed           The actual value or the (resolved) default.
         */

        // Case 1: One/Two argument — treat as a single variable fallback
        if ($key === null) {
            // If key is not provided, we're dealing with just a single variable.
			return isset($arrayOrVar) ? $arrayOrVar : ifset_resolve_default($default);
        }

        // Case 2: Three arguments — array + key or object + property
		if(!is_array($key)){
			if (isset($arrayOrVar) && is_array($arrayOrVar)) {
				return array_key_exists($key, $arrayOrVar) ? $arrayOrVar[$key] : ifset_resolve_default($default);
			}
			if (is_object($arrayOrVar)) {
				return property_exists($arrayOrVar, $key) ? $arrayOrVar->$key : ifset_resolve_default($default);
			}
		} else {
			// Case 3: If $key is an array, we want to check nested keys
			$current = $arrayOrVar;
			foreach ($key as $k) {
				if (is_array($current) && array_key_exists($k, $current)) {
					$current = $current[$k];
				} elseif (is_object($current) && property_exists($current, $k)) {
					$current = $current->$k;
				} else {
					return ifset_resolve_default($default); // Key doesn't exist at some level
				}
			}
			return $current; // All keys exist, return the final value
		}

        // Default case: Return the default value
        return ifset_resolve_default($default);
	}
}

if (!function_exists('ifset_resolve_default')) {
	/**
	 * Resolves an ifset()/if_isset() default: a `Closure` is called (with no arguments) to produce
	 * the value lazily, any other value is returned as-is. Kept separate from ifset() so it's usable
	 * standalone and so ifset() itself stays free of the `instanceof Closure` check at every call site.
	 *
	 * @param mixed $default A plain default value, or a zero-arg Closure producing one.
	 * @return mixed         The resolved default value.
	 */
	function ifset_resolve_default($default) {
		return ($default instanceof Closure) ? $default() : $default;
	}
}

if (!function_exists('if_isset')) {
    function if_isset($arrayOrVar, $default = null, $key = null) {
        /**
         * Custom function to safely check if a variable or an array key exists.
         *
         * - if_isset($var, $default)           // safely checks if $var is set, returns $default if not
         * - if_isset($array, $default, $key)   // safely gets $array[$key] or returns $default
         *
         * Behavior for special values:
         * ----------------------------------------
         * - `false`: Treated as "set".
         * - `null`: If the variable or array key is explicitly `null`
         * - `0`: Considered a valid value, returned as-is (0 is treated as set).
         * - `""` (empty string): Considered a valid value, returned as-is (empty string is set).
         * - Arrays: If the key exists, it returns the value. If not, it returns the default value.
         * - Closures: `$default` may be a zero-arg Closure, resolved lazily - see ifset().
         * #############USECASE####################
		 * $sektion = if_isset($_GET,null,'sektion');
		 * $id = $id ?? 0;   // plain-variable check: use ?? (if_isset($id, 0) warns if $id is undefined)
		 * ########################################
		 *
		 * New code should use ifset() for array/object key lookups (it takes the key before the
		 * default, so it reads naturally and needs no placeholder argument). This function is
		 * not meant for plain-variable checks: use `$id ?? 0` there, since if_isset($id, 0) still
		 * warns when $id is undefined (the argument is evaluated before the call). Never write a new call in the `if_isset($arr, $default, $key)`
		 * three-argument key-lookup form; convert those to ifset($arr, $key, $default) instead, since
		 * that argument order is the one easy to get backwards.
		 *
         * @param mixed $arrayOrVar The array or variable to check.
         * @param mixed $default    The default value to return if the variable or array's key is not
         *                          set, or a zero-arg Closure that produces it lazily.
         * @param mixed $key        The key (if array is passed).
         * @return mixed           The actual value or the (resolved) default.
         */
		return ifset($arrayOrVar, $key, $default);
    }
}

if (!function_exists('if_array')) {
	/**
	 * ifset() shorthand for the common "give me an array" case: same lookup rules as ifset(),
	 * but the default is always a fresh empty array() instead of null - so callers that only ever
	 * want an iterable back don't need to spell out `ifset(..., fn() => array())` or add their own
	 * `?? array()` afterwards.
	 *
	 * #############USECASE####################
	 * $items = if_array($_POST, 'konto_id');   // array of posted checkboxes, or array() if none
	 * $items = if_array($items);               // same idea for a plain variable
	 * $items = if_array($data, ['a', 'b']);     // nested-key form, like ifset()
	 * ########################################
	 *
	 * @param mixed $arrayOrVar The array or variable to check.
	 * @param mixed $key        The key (or nested-key array), same as ifset()'s $key.
	 * @return array            The actual value, or array() if it wasn't set.
	 */
	function if_array($arrayOrVar, $key = null) {
		return ifset($arrayOrVar, $key, fn() => array());
	}
}

if (!function_exists('integration_placeholder_values')) {
	/**
	 * Literal placeholder strings some integrations send for fields the shop
	 * customer left empty. Saldi must never store them (JOB-115).
	 *
	 * @return string[] lowercase placeholders
	 */
	function integration_placeholder_values() {
		return array('dummyvalue');
	}
}

if (!function_exists('strip_placeholder_value')) {
	/**
	 * Returns '' when the value is a known integration placeholder such as
	 * "dummyvalue" (trimmed, case-insensitive); otherwise the value untouched.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	function strip_placeholder_value($value) {
		if (is_string($value) && in_array(strtolower(trim($value)), integration_placeholder_values(), true)) {
			return '';
		}
		return $value;
	}
}

if (!function_exists('strip_placeholder_sql_literals')) {
	/**
	 * Blanks quoted placeholder literals ('dummyvalue') inside a raw SQL
	 * fragment supplied by a client, for the generic SOAP insert/update facade.
	 *
	 * @param string $sql
	 * @return string
	 */
	function strip_placeholder_sql_literals($sql) {
		$pattern = "/'\\s*(" . implode('|', array_map('preg_quote', integration_placeholder_values())) . ")\\s*'/i";
		return preg_replace($pattern, "''", $sql);
	}
}

if (!function_exists('usdate')) {
	function usdate($date)
	{
		/**
		 * Standardizes and validates a date string and returns it in "Y-m-d" format.
		 * The function handles various date formats, adjusts for incorrect or missing dates, 
		 * and checks if the date is valid within the given month and year.
		 *
		 * @param string $date - The date string to be validated and standardized.
		 *                        If not provided or empty, the current date is used.
		 *
		 * @return string - A date in the format "Y-m-d" (e.g., "2024-11-27").
		 */
		global $regnaar;
		$day = NULL;
		$month = NULL;
		$year = NULL;

		$date = trim($date);

		if (!isset($date) || !$date)
			$date = date("dmY");

		$date = str_replace(".", "-", $date);
		$date = str_replace(" ", "-", $date);
		$date = str_replace("/", "-", $date);

		if (strpos($date, "-"))
			list($day, $month, $year) = explode('-', $date);
		if ($year)
			$year = (int)$year;
		if ($month)
			$month = (int)$month;
		if ($day)
			$day = (int)$day;
		if ($year && $year < 10)
			$year = '0' . $year;
		elseif (!$year)
			$year = "";
		if ($month && $month < 10)
			$month = '0' . $month;
		elseif (!$month)
			$month = "";
		if ($day && $day < 10)
			$day = '0' . $day;
		if ($day)
			$date = $day . $month . $year;

		if (strlen($date) <= 2) {
			$date = (int)$date;
			if ($date < 10)
				$date = '0' . $date;
			$date = $date . date("m");
		}
		if (strlen($date) <= 4) {
			$g1 = substr($date, 0, 2);
			$g2 = substr($date, 2, 2);
			$qtxt = "select box1, box2, box3, box4 from grupper where art='RA' and kodenr='$regnaar'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$startmaaned = trim($r['box1']);
				$startaar = trim($r['box2']);
				$slutmaaned = trim($r['box3']);
				$slutaar = trim($r['box4']);
				if ($startaar == $slutaar)
					$g3 = $startaar;
				elseif ($g2 >= $startmaaned)
					$g3 = $startaar;
				else
					$g3 = $slutaar;
			} else {
				$alerttekst = 'Regnskabs&aring;r ikke oprettet!';
				print "<BODY onLoad=\"javascript:alert('$alerttekst')\">";
				exit;
			}
			$date = $g1 . "-" . $g2 . "-" . $g3;
		} elseif (strlen($date) <= 6) {
			$g1 = substr($date, 0, 2);
			$g2 = substr($date, 2, 2);
			$g3 = substr($date, 4, 2);
			$date = $g1 . "-" . $g2 . "-" . $g3;
		} else {
			$g1 = substr($date, 0, 2);
			$g2 = substr($date, 2, 2);
			$g3 = substr($date, 4, 4);
			$date = $g1 . "-" . $g2 . "-" . $g3;
		}

		list($day, $month, $year) = explode('-', $date);

		$year = intval($year) * 1;
		$month = intval($month) * 1;
		$day = intval($day) * 1;

		if ($year < 10) {
			$year = '0' . $year;
		}
		if ($month < 10) {
			$month = '0' . $month;
		}
		if ($day < 10) {
			$day = '0' . $day;
		}

		if ($day > 28) {
			while (!checkdate($month, $day, $year)) {
				$day = $day - 1;
				if ($day < 28)
					break 1;
			}
		}

		if ($year < 80) {
			$year = "20" . $year;
		} elseif ($year < 100) {
			$year = "19" . $year;
		}

		if (checkdate($month, $day, $year)) {
			$date = $year . "-" . $month . "-" . $day;
		} else {
			$date = date("Y-m-d");
		}

		return $date;
	}
}
if (!function_exists('findtekst')) include_once(__DIR__.'/stdFunc/findTxt.php');
if (!function_exists('findtekst_utf8')) include_once(__DIR__.'/stdFunc/findTxtUtf8.php');

if (!function_exists('javascript')) {
	function javascript()
	{

	}
}
if (!function_exists('afrund')) {
	function afrund($tal, $decimaler)
	{
		/**
		 * Corrects rounding errors in PHP by adjusting the rounding threshold.
		 *
		 * This function addresses rounding errors in PHP that can occur when working with floating-point numbers.
		 * It ensures that numbers are rounded to a specified number of decimal places by adding a small correction factor
		 * before rounding the number. This helps to prevent inaccuracies caused by the way PHP handles floating-point arithmetic.
		 *
		 * @param float $tal - The number to be rounded.
		 * @param int $decimaler - The number of decimal places to round to.
		 *
		 * @return float - The number rounded to the specified number of decimal places.
		 */
		# Korrigerer afrundingsfejl i php 
		$tal       = (float)$tal;
		$decimaler = (int)$decimaler;
		$tmp = 0.001;
		for ($x = 1; $x < $decimaler; $x++) {
			$tmp = $tmp / 10;
		}
		if ($tal > 0)
			$tal = round($tal + $tmp, $decimaler);
		elseif ($tal < 0)
			$tal = round($tal - $tmp, $decimaler);
		return $tal;
	}
}
if (!function_exists('fjern_nul')) {
	function fjern_nul($tal)
	{
		/**
		 * Removes trailing zeros from a decimal number.
		 *
		 * This function takes a number represented as a string and removes any unnecessary trailing zeros
		 * after the decimal point. If the number has a decimal part, it ensures the decimal part is stripped of trailing zeros.
		 * If the decimal part is entirely zeros, it removes the decimal point as well.
		 *
		 * @param string $tal - The number (as a string) from which trailing zeros are to be removed.
		 *
		 * @return string - The number without trailing zeros in the decimal part.
		 */
		if (strpos($tal, ",")) {
			list($a, $b) = explode(",", $tal);
			$b = $b * 1;
			if ($b)
				$tal = $a . "," . $b;
			else
				$tal = $a;
		}
		return $tal;
	}
}
if (!function_exists('bynavn')) {
	function bynavn($postnr)
	{
		/**
		 * Retrieves the city name based on a postal code from a CSV file.
		 *
		 * This function reads a CSV file containing postal codes and city names, searches for the given postal code (`$postnr`),
		 * and returns the corresponding city name. The function expects the CSV file to have tab-separated values, where the first
		 * column is the postal code and the second column is the city name. The city name is returned after removing any quotes.
		 *
		 * @param string $postnr - The postal code to search for in the CSV file.
		 *
		 * @return string|null - The city name corresponding to the postal code, or null if no match is found.
		 */
		global $db_encode;
		$bynavn = null;

		$fp = fopen("../importfiler/postnr.csv", "r");
		if ($fp) {
			while ($linje = trim(fgets($fp))) {
				if ($db_encode == "UTF8")
					$linje = mb_convert_encoding($linje, 'UTF-8', 'ISO-8859-1');
				list($a, $b) = explode(chr(9), $linje);
				if ($a == $postnr) {
					$bynavn = str_replace('"', '', $b);
					break 1;
				}
			}
		}
		fclose($fp);
		return ("$bynavn");
	}
}

if (!function_exists('felt_fra_tekst')) {
	function felt_fra_tekst($feltmatch, $tekstlinjer)
	{
		/**
		 * Removes matched text from lines in a given array of text.
		 *
		 * This function searches for lines containing a specified text (`$feltmatch`) within an array of text lines
		 * (`$tekstlinjer`). It then removes the matched text from the lines that contain it and returns the result.
		 * The function uses regular expressions to find the matching lines and `str_replace` to remove the matched portion.
		 *
		 * @param string $feltmatch - The text to search for and remove from the lines.
		 * @param array $tekstlinjer - An array of text lines where the search will take place.
		 *
		 * @return string|null - The modified line with the matched text removed, or null if no match is found.
		 */
		$matchende_linjer = preg_grep("/$feltmatch/", $tekstlinjer);
		foreach ($matchende_linjer as $linje) {
			$retur = str_replace($feltmatch, "", $linje);
		}
		return $retur;
	}
}

if (!function_exists('sidste_dag_i_maaned')) {
	function sidste_dag_i_maaned($aar, $maaned)
	{
		/**
		 * Returns the last day of the given month and year.
		 *
		 * This function calculates the last day of the specified month and year. It uses the `mktime` function to generate
		 * a timestamp for the 0th day of the next month and then formats it to return the day (which will be the last day of
		 * the given month).
		 *
		 * @param int $aar - The year (e.g., 2024).
		 * @param int $maaned - The month (1 for January, 2 for February, etc.).
		 *
		 * @return string - The last day of the month in "d" format (e.g., "31").
		 */
		$maaned++;
		$retur = date("d", mktime(12, 0, 0, $maaned, 0, $aar));
		return $retur;
	}
}

if (!function_exists('farvenuance')) {
	function farvenuance($farve, $nuance)
	{ # Notation for nuance: -33+33-33 eller -3+3-3
		/**
		 * Adjusts the color by applying a specified nuance to its red, green, and blue components.
		 *
		 * This function takes a color and a nuance value to modify the color's components (red, green, blue).
		 * The color and nuance values are expected to be in hexadecimal format. The nuance is applied to each 
		 * component of the color individually, allowing the creation of lighter or darker shades.
		 * The function returns a new color in hexadecimal format after the nuance is applied.
		 *
		 * The nuance format is a string of 6 characters (e.g., "-33+33-33"), where each pair of characters represents
		 * the adjustment to the red, green, and blue components respectively. A negative sign indicates a reduction, and
		 * a positive sign indicates an increase in that component.
		 *
		 * @param string $farve - The base color in hexadecimal format (e.g., "#ff5733").
		 * @param string $nuance - The nuance value to apply to the color. The format is a string like "-33+33-33", where 
		 *                         each pair of characters represents adjustments for red, green, and blue components.
		 *
		 * @return string - The modified color in hexadecimal format (e.g., "#ff5733").
		 *
		 * @note If the `farve` or `nuance` is not provided in the expected format, the function will return the base background color (`$bgcolor`).
		 *       The background color will default to white (`#ffffff`) if it is not specified.
		 */
		global $bgcolor;

		if ($bgcolor == "#")
			$bgcolor = "#ffffff"; # 20141010 Hvis ingen bgcolor er angivet, så benyttes hvid som baggrund.
		if ($farve == "#")
			$farve = "#ffffff"; # 20141010 Hvis ingen farve er angivet, så benyttes hvid som baggrund.

		$retur = $bgcolor;

		$farve = preg_replace("/[^0-9A-Fa-f]/", '', $farve);

		if (strlen($farve) == 3) {
			$roed_farve = hexdec(str_repeat(substr($farve, 0, 1), 2));
			$groen_farve = hexdec(str_repeat(substr($farve, 1, 1), 2));
			$blaa_farve = hexdec(str_repeat(substr($farve, 2, 1), 2));
		} else {
			$roed_farve = hexdec(substr($farve, 0, 2));
			$groen_farve = hexdec(substr($farve, 2, 2));
			$blaa_farve = hexdec(substr($farve, 4, 2));
		}

		if (strlen($nuance) == 6) {
			$roed_fortegn = substr($nuance, 0, 1) . "1";
			$roed_nuance = $roed_fortegn * hexdec(str_repeat(substr($nuance, 1, 1), 2));
			$groen_fortegn = substr($nuance, 2, 1) . "1";
			$groen_nuance = $groen_fortegn * hexdec(str_repeat(substr($nuance, 3, 1), 2));
			$blaa_fortegn = substr($nuance, 4, 1) . "1";
			$blaa_nuance = $blaa_fortegn * hexdec(str_repeat(substr($nuance, 5, 1), 2));
		} else {
			$roed_fortegn = substr($nuance, 0, 1) . "1";
			$roed_nuance = intval($roed_fortegn) * hexdec(substr($nuance, 1, 2));
			$groen_fortegn = substr($nuance, 3, 1) . "1";
			$groen_nuance = intval($groen_fortegn) * hexdec(substr($nuance, 4, 2));
			$blaa_fortegn = substr($nuance, 6, 1) . "1";
			$blaa_nuance = intval($blaa_fortegn) * hexdec(substr($nuance, 7, 2));
		}

		$roed_farve = $roed_farve + $roed_nuance;
		if ($roed_farve < 0)
			$roed_farve = 0;
		if ($roed_farve > 255)
			$roed_farve = 255;
		$groen_farve = $groen_farve + $groen_nuance;
		if ($groen_farve < 0)
			$groen_farve = 0;
		if ($groen_farve > 255)
			$groen_farve = 255;
		$blaa_farve = $blaa_farve + $blaa_nuance;
		if ($blaa_farve < 0)
			$blaa_farve = 0;
		if ($blaa_farve > 255)
			$blaa_farve = 255;

		$roed_farve = str_pad(dechex($roed_farve), 2, STR_PAD_LEFT);
		$groen_farve = str_pad(dechex($groen_farve), 2, STR_PAD_LEFT);
		$blaa_farve = str_pad(dechex($blaa_farve), 2, STR_PAD_LEFT);

		$retur = "#" . $roed_farve . $groen_farve . $blaa_farve;

		return $retur;
	}
}

if (!function_exists('linjefarve')) {
	#function linjefarve ($linjefarve, $ulige_bg, $lige_bg, $nuance = 0, $stdnuance = 0) {
	function linjefarve($linjefarve, $ulige_bg, $lige_bg, $stdnuance = 0, $nuance = 0)
	{
		/**
		 * Determines the line color based on the background color and specified nuance values.
		 *
		 * This function checks whether the provided `$linjefarve` matches the odd or even background color. 
		 * If it does, it adjusts the background color by applying a nuance to the even background (`$lige_bg`). 
		 * If it doesn't match, it adjusts the background color by applying a nuance to the odd background (`$ulige_bg`). 
		 * The function uses a helper function `farvenuance` to apply the nuance, if specified. 
		 * The default nuance and standard nuance values can be adjusted for custom color adjustments.
		 *
		 * @param string $linjefarve - The current line color that is being evaluated.
		 * @param string $ulige_bg - The background color for odd lines.
		 * @param string $lige_bg - The background color for even lines.
		 * @param int $stdnuance - A standard nuance value for adjusting the background color. Default is 0 (no nuance).
		 * @param int $nuance - The nuance value to be applied to the selected background color. Default is 0 (no nuance).
		 *
		 * @return string - The adjusted background color, with or without nuance applied.
		 *
		 * @note The function compares `$linjefarve` with `$ulige_bg` or a nuanced version of it, and applies `$nuance` if specified. 
		 *       If no nuance is applied, it simply returns the appropriate background color (`$lige_bg` or `$ulige_bg`).
		 */

		if ($linjefarve === $ulige_bg || $linjefarve === farvenuance($ulige_bg, $stdnuance)) {
			if ($nuance) {
				$retur = farvenuance($lige_bg, $nuance);
			} else {
				$retur = $lige_bg;
			}
		} else {
			if ($nuance) {
				$retur = farvenuance($ulige_bg, $nuance);
			} else {
				$retur = $ulige_bg;
			}
		}

		return $retur;
	}
}

if (!function_exists('copy_row')) {
	function copy_row($table, $id)
	{
		/**
		 * Copies a row from a specified table and inserts it as a new row with updated values.
		 *
		 * This function selects a row from the specified table based on the given `id`, processes the row's fields,
		 * and inserts a new row with the same field values, while making adjustments to certain fields like `posnr`.
		 * If necessary, it also updates existing rows to shift the `posnr` values to accommodate the new row.
		 * The function is designed to handle specific conditions on fields (e.g., non-zero `pris`, non-zero `m_rabat`, etc.).
		 *
		 * @param string $table - The name of the table from which to copy the row.
		 * @param int $id - The `id` of the row to copy.
		 *
		 * @return int|string - The `id` of the newly inserted row, or '0' if the table or ID is invalid.
		 *
		 * @note The function performs checks to ensure only rows with specific conditions (`pris != 0`, `m_rabat != 0`, `rabat = 0`) are copied.
		 *       It also modifies the `posnr` field by incrementing it to avoid conflicts with existing rows.
		 */
		if (!$table || !$id)
			return ('0');
		$r = 0;
		$x = 0;
		$fieldstring = NULL;
		$qtxt = "select * from $table where pris != '0' and m_rabat != '0' and rabat = '0' and id='$id'";
		$q = db_select("$qtxt", __FILE__ . " linje " . __LINE__);
		while ($r < db_num_fields($q)) {
			if (db_field_name($q, $r) != 'id') {
				$x++;
				$fieldName[$x] = db_field_name($q, $r);
				$fieldType[$x] = db_field_type($q, $r);
				if ($fieldName[$x] != 'batch_due_date' && $fieldName[$x] !='batch_batch_no') {
					($fieldstring) ? $fieldstring .= "," . $fieldName[$x] : $fieldstring = $fieldName[$x];
				}
			}
			$r++;
		}
		$feltantal = $x;
		$ordre_id = NULL;
		$posnr = NULL;
		$x = 0;
		$q = db_select("$qtxt", __FILE__ . " linje " . __LINE__);
		if ($r = db_fetch_array($q)) {
			$fieldvalues = NULL;
			$selectstring = NULL;
			for ($y = 1; $y <= $feltantal; $y++) {
				$linjerabat = afrund($r['pris'] / $r['m_rabat'], 2);
				$feltnavn = $fieldName[$y];
				$felt[$y] = $r[$feltnavn];
				if ($fieldType[$y] == 'varchar' || $fieldType[$y] == 'text') {
					$felt[$y] = addslashes($felt[$y]);
				} elseif (substr($fieldType[$y], 0, 3) == 'int' || $fieldType[$y] == 'numeric') {
					$felt[$y] *= 1;
				}	elseif ($fieldName[$y] == 'posnr') {
					$felt[$y]++;
					$posnr = $felt[$y];
				}
				if ($fieldName[$y] == 'ordre_id') {
					$ordre_id = $felt[$y];
				}
				if ($fieldName[$y] != 'batch_due_date' && $fieldName[$y] != 'batch_batch_no') {
					($fieldvalues) ? $fieldvalues .= ",'" . $felt[$y] . "'" : $fieldvalues = "'" . $felt[$y] . "'";
					($selectstring) ? $selectstring .= " and " . $fieldName[$y] . "='" . $felt[$y] . "'" : $selectstring = $fieldName[$y] . "='" . $felt[$y] . "'";
				}
			}
		}
		if ($posnr && $ordre_id) {
			db_modify("update $table set posnr=posnr+1 where ordre_id = '$ordre_id' and posnr >= '$posnr'", __FILE__ . " linje " . __LINE__);
		}
		db_modify("insert into ordrelinjer ($fieldstring) values ($fieldvalues)", __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array(db_select("select id from $table where $selectstring", __FILE__ . " linje " . __LINE__));
		$ny_id = $r['id'];
		return ($ny_id);
	} # endfunc copy_row
}
if (!function_exists('reducer')) {
	function reducer($tal)
	{
		/**
		 * Removes trailing zeros and decimal points from a number string.
		 *
		 * This function takes a string representation of a number, and removes any trailing zeros 
		 * or decimal points (either period `.` or comma `,`). The function works by checking if the 
		 * number ends with these characters and then removing them one by one until the conditions are met.
		 *
		 * @param string $tal - The number as a string to be reduced by removing trailing zeros and decimal points.
		 *
		 * @return string - The number with trailing zeros and decimal points removed.
		 */
		while ((strpos($tal, ".") || strpos($tal, ",")) && ($tal && (substr($tal, -1, 1) == '0' or substr($tal, -1, 1) == ',' or substr($tal, -1, 1) == '.'))) {
			$tal = substr($tal, 0, strlen($tal) - 1);
		}
		return ($tal);
	}
}

if (!function_exists('active_fiscal_years')) {
	/**
	 * Open, non-deleted fiscal years (grupper art 'RA', box5 'on', box10 NULL or ''), newest first.
	 *
	 * box10 is the deleted marker: 'on' for years deleted before 2025-07-01 or auto-marked by
	 * systemdata/regnskabsaar.php, a date('U') timestamp for years deleted by
	 * systemdata/fiscalYearInc/deleteFiscalYear.php. Only an empty box10 is a live year, as in regnskabsaar.php.
	 *
	 * @return array<int, array{
	 *   kodenr: string,       Fiscal year number as fetched (grupper.kodenr).
	 *   beskrivelse: string,  Fiscal year description.
	 * }>
	 */
	function active_fiscal_years() {
		$qtxt = "SELECT kodenr, beskrivelse FROM grupper WHERE art = 'RA' AND (box10 IS NULL OR box10 = '') AND box5 = 'on' ORDER BY box2 DESC, box1 DESC";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		$years = array();
		while ($r = db_fetch_array($q)) {
			$years[] = array('kodenr' => $r['kodenr'], 'beskrivelse' => $r['beskrivelse']);
		}
		return $years;
	}
}

if (!function_exists('newest_active_fiscal_year')) {
	/**
	 * The fiscal year that heads active_fiscal_years().
	 *
	 * @return int grupper.kodenr of the newest open fiscal year, or 0 when there is none.
	 */
	function newest_active_fiscal_year() {
		$years = active_fiscal_years();
		return $years ? (int) $years[0]['kodenr'] : 0;
	}
}

if (!function_exists('transtjek')) {
	function transtjek() {
		/**
		 * Checks for any imbalance in the accounting transactions.
		 *
		 * This function calculates the difference between the total debet and kredit values 
		 * in the `transaktioner` table. If the absolute difference is greater than or equal to 1, 
		 * it sends an email notification regarding the imbalance. The function returns the absolute 
		 * difference between debet and kredit.
		 *
		 * @return float - The absolute difference between the debet and kredit values in the database.
		 *                 If the difference is less than 1, the return value will be 0.
		 * 
		 * @note The function sends an email notification to 'fejl@saldi.dk' if the imbalance is detected.
		 *       The email contains details of the database and the imbalance amount.
		 */

		global $db,$regnaar;
		if (!$regnaar) { # 20260429
			$qtxt = "select max(kodenr) from grupper where art = 'RA'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$regnaar = $r[0];	
		}
		$qtxt = "select box1,box2 from grupper where art = 'RA' and kodenr = '$regnaar'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$countFrom = $r['box2'] ."-". $r['box1'] ."-01";

		$qtxt = "select sum(round(debet,2)) as debet,sum(round(kredit,2)) as kredit from transaktioner where transdate >= '$countFrom'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$diff = abs(afrund($r['debet'] - $r['kredit'], 2));

		if ($diff > 0.1) {
			$message = $db . " | Ubalance i regnskab: kr: $diff";
			$headers = 'From: fejl@saldi.dk' . "\r\n" . 'Reply-To: fejl@saldi.dk' . "\r\n" . 'X-Mailer: PHP/' . phpversion();
			mail('fejl@saldi.dk', 'Ubalance i regnskab:' . $db, $message, $headers);
		}
		return $diff;
	}
}
if (!function_exists('cvrnr_omr')) {
	function cvrnr_omr($landekode, $baseCountry = 'dk')
	{
		$retur = "";
		if (!$landekode) {
			$retur = "";
		} elseif ($baseCountry && $landekode === $baseCountry) {
			$retur = "DK"; // indenlandsk for denne virksomheds hjemland
		} else {
			switch ($landekode) {
				case "dk":
					$retur = "DK";
					break 1;
				case "at":
					$retur = "EU";
					break 1;
				case "be":
					$retur = "EU";
					break 1;
				case "bg": // EU since 2007
					$retur = "EU";
					break 1;
				case "cy":
					$retur = "EU";
					break 1;
				case "cz":
					$retur = "EU";
					break 1;
				case "de":
					$retur = "EU";
					break 1;
				case "ee":
					$retur = "EU";
					break 1;
				case "gr":
					$retur = "EU";
					break 1;
				case "es":
					$retur = "EU";
					break 1;
				case "fi":
					$retur = "EU";
					break 1;
				case "fr":
					$retur = "EU";
					break 1;
				#case "gb": $retur = "EU"; break 1;
				case "hr": // EU since 2013
					$retur = "EU";
					break 1;
				case "hu":
					$retur = "EU";
					break 1;
				case "ie":
					$retur = "EU";
					break 1;
				case "it":
					$retur = "EU";
					break 1;
				case "lt":
					$retur = "EU";
					break 1;
				case "lu":
					$retur = "EU";
					break 1;
				case "lv":
					$retur = "EU";
					break 1;
				case "mt":
					$retur = "EU";
					break 1;
				case "nl":
					$retur = "EU";
					break 1;
				case "pl":
					$retur = "EU";
					break 1;
				case "pt":
					$retur = "EU";
					break 1;
				case "ro":
					$retur = "EU";
					break 1;
				case "se":
					$retur = "EU";
					break 1;
				case "si":
					$retur = "EU";
					break 1;
				case "sk":
					$retur = "EU";
					break 1;
				case "gl":
					$retur = "UD";
					break 1;
				default:
					$retur = "UD";
					break 1;
			}
		}
		return $retur;
	}
}
if (!function_exists('cvrnr_land')) {
	function cvrnr_land($cvrnr, $baseCountry = 'dk')
	{
		$retur = "";

		$cvrnr = strtoupper($cvrnr);

		if (!$cvrnr) {
			$retur = "";
		} elseif (is_numeric(substr($cvrnr, 0, 1))) {
			$retur = $baseCountry;
		} elseif (is_numeric(substr($cvrnr, 1, 1))) {
			$retur = $baseCountry; // bogstav + cifre = indenlandsk NIF-format (fx spansk B93248185)
		} else {
			$start_tegn = strtolower(substr($cvrnr, 0, 3));
			switch ($start_tegn) {
				case "ger":
					$start_tegn = "gl";
					break 1;
				default:
					break 1;
			}
			$start_tegn = substr($start_tegn, 0, 2);
			switch ($start_tegn) {
				case "el":
					$retur = "gr";
					break 1;
				default:
					$retur = $start_tegn;
			}
		}
		return $retur;
	}
}
if (!function_exists('str2low')) {
	function str2low($string)
	{
		global $db_encode;

		$string = strtolower($string);

		if ($db_encode == 'UTF8') {
			$string = str_replace(chr(195) . chr(134), chr(195) . chr(166), $string);
			$string = str_replace(chr(195) . chr(152), chr(195) . chr(184), $string);
			$string = str_replace(chr(195) . chr(133), chr(195) . chr(165), $string);
		} else {
			$string = str_replace(chr(198), chr(230), $string);
			$string = str_replace(chr(216), chr(248), $string);
			$string = str_replace(chr(197), chr(229), $string);
		}
		return ("$string");
	}
}
if (!function_exists('str2up')) {
	function str2up($string)
	{
		global $db_encode;
		$string = strtoupper($string);
		if ($db_encode == 'UTF8') {
			$string = str_replace(chr(195) . chr(166), chr(195) . chr(134), $string);
			$string = str_replace(chr(195) . chr(184), chr(195) . chr(152), $string);
			$string = str_replace(chr(195) . chr(165), chr(195) . chr(133), $string);
		} else {
			$string = str_replace(chr(230), chr(198), $string);
			$string = str_replace(chr(248), chr(216), $string);
			$string = str_replace(chr(229), chr(197), $string);
		}
		$string = str_replace('æ', 'Æ', $string);
		$string = str_replace('ø', 'Ø', $string);
		$string = str_replace('å', 'Å', $string);
		return ("$string");
	}
}

if (!function_exists('boks_charset')) {
	/**
	 * Returns the charset tekstboks(), bokshjoerne() and infoboks() escape their texts in.
	 *
	 * Without a charset htmlspecialchars() assumes UTF-8 and returns an empty string for an
	 * ISO-8859-1 text with æøå. includes/settings.php normally sets $charset; when it has not run,
	 * the same choice is made from $db_encode, which is also how findtekst() picks its encoding.
	 *
	 * @return string The value of $charset, or else 'UTF-8' or 'ISO-8859-1' from $db_encode.
	 */
	function boks_charset()
	{
		global $charset;
		global $db_encode;

		if ($charset) {
			return $charset;
		}
		return ($db_encode == 'UTF8') ? 'UTF-8' : 'ISO-8859-1';
	}
}

# Tekstvinduer i CSS i stedet for JavaScript Alert - 20141031 - 20141121 - 20141212
# boksflytbar=span giver kun div, boksflytbar=td giver en tabel i en div boksflybar=0 giver ingen mulighed for at flytte. 
if (!function_exists('tekstboks')) {
	/**
	 * Builds a message box in CSS (used instead of a JavaScript alert) with a close button.
	 *
	 * The close button and the corner tooltips are in the user's language ($sprog_id, set by includes/online.php).
	 *
	 * @param string $bokstekst     The message, as HTML. Printed as is.
	 * @param string $bokstype      'fejl' (red), 'advarsel' (orange), 'info' (blue, hidden until shown) or 'popop' (green).
	 * @param string $boksid        Id of the box element.
	 * @param string $boksflytbar   'span' puts the corner links under the button, 'td' puts them in a table around
	 *                              the text, anything else gives no corner links.
	 * @param string $boksplacering Two letters: vertical m/t/b (middle/top/bottom), horizontal m/v/h (middle/left/right).
	 * @return string The HTML of the box.
	 */
	function tekstboks($bokstekst, $bokstype = 'advarsel', $boksid = 'boks1', $boksflytbar = 'span', $boksplacering = 'mm')
	{
		global $sprog_id;

		$boksindhold = "\n<!-- Tekstboks " . $boksid . " - start -->\n";

		if ($boksflytbar === 'td') {
			# Nedenstående linjer er forsøg på at påvirker det originale udseende så lidt som muligt 
# ved brug af den flytbare boks med <table> inden i en <div>. Læser man dokumentationen, 
# så skulle et element med display:none ikke have nogen indflydelse på udseendet, men det 
# har det i både Opera 25.0 og Chrome 38.0.2125.111 m. 
# 
# Claus Agerskov 20141121.
#		$boksindhold.="<div style='display:none'><table style='display:none'><tr><td>Test</td></tr></table></div>\n";
#		$boksindhold.="<table style='display:none'><tr><td>Test</td></tr></table>\n";
			$boksindhold .= "<table style='display:none'></table>\n"; # Giver mindst indvirkning på udseendet.
#		$boksindhold.="<tr style='display:none'><td>Test</td></tr>\n";
#		$boksindhold.="<table><tr><td>Test</td></tr></table>\n";
#		$boksindhold.="<div style='display:none'>Test2</div>\n";
		}

		if ($bokstype === 'fejl') {
			$bokskant = '#ff3333';
			$boksbaggrund = '#ffeeee';
		}
		if ($bokstype === 'advarsel') {
			$bokskant = '#ff9900';
			$boksbaggrund = '#ffeecc';
		}
		if ($bokstype === 'info') {
			$bokskant = '#0000ff'; # 20150313
			$boksbaggrund = '#eeeeff';
		}
		if ($bokstype === 'popop') {
			$bokskant = '#00ff00'; # 20150313
			$boksbaggrund = '#eeffff';
		}
		if (substr($boksplacering, 0, 1) == 'm') {
			$boksvertikal = '30%';
		}
		if (substr($boksplacering, 0, 1) == 't') {
			$boksvertikal = '1%';
		}
		if (substr($boksplacering, 0, 1) == 'b') {
			$boksvertikal = '68%';
		}
		if (substr($boksplacering, 1, 1) == 'm') {
			$bokshorisontal = '30%';
		}
		if (substr($boksplacering, 1, 1) == 'v') {
			$bokshorisontal = '1%';
		}
		if (substr($boksplacering, 1, 1) == 'h') {
			$bokshorisontal = '68%';
		}


		$boksindhold .= "\n<div id='" . $boksid . "' style='position:fixed; margin:10px; z-index:100; border:solid 4px " . $bokskant . "; padding:1px; background:" . $boksbaggrund . ";";
		if ($bokstype === 'info') {
			$boksindhold .= " display:none;";
		}
		$boksindhold .= " top:" . $boksvertikal . "; left:" . $bokshorisontal . "; width:320px;'>\n";
		if ($boksflytbar === 'td') {
			$boksindhold .= "<table><tr>\n";
			$boksindhold .= bokshjoerne($boksid, 'tv', 'td');
			$boksindhold .= "<td width='99%' rowspan='3'>\n";
		}
		$boksindhold .= "<p style='font-size: 12pt; background: " . $boksbaggrund . "; color: #000000'>\n";
		$boksindhold .= $bokstekst . "</p>\n";
		$boksindhold .= "<p style='font-size: 12pt; text-align:center'>\n";
		$boksindhold .= "<button type='button' style='width:100px; height:30px'";
		$boksindhold .= " onClick=\"document.getElementById('" . $boksid . "').style.display = 'none';\">";
		$boksindhold .= htmlspecialchars(findtekst('2172|Luk', $sprog_id), ENT_QUOTES, boks_charset()) . "</button>\n";
		if ($boksflytbar === 'span') {
			$boksindhold .= "<br />";
			$boksindhold .= bokshjoerne($boksid, 'tv', 'span');
			$boksindhold .= "&nbsp;";
			$boksindhold .= bokshjoerne($boksid, 'th', 'span');
			$boksindhold .= "&nbsp;";
			$boksindhold .= bokshjoerne($boksid, 'bv', 'span');
			$boksindhold .= "&nbsp;";
			$boksindhold .= bokshjoerne($boksid, 'bh', 'span');
		}
		$boksindhold .= "</p>\n";
		if ($boksflytbar === 'td') {
			$boksindhold .= "</td>";
			$boksindhold .= bokshjoerne($boksid, 'th', 'td');
			$boksindhold .= "</tr>\n";
			$boksindhold .= "<tr><td>&nbsp;</td>";
			$boksindhold .= "<td>&nbsp;</td></tr>\n";
			$boksindhold .= "<tr>";
			$boksindhold .= bokshjoerne($boksid, 'bv', 'td');
			#                $boksindhold.="<td onClick=\"document.getElementById('".$boksid."').style.top = '68%'; document.getElementById('".$boksid."').style.left = '68%'; \">&#9698;</td>\n";
			$boksindhold .= bokshjoerne($boksid, 'bh', 'td');
			$boksindhold .= "</tr></table>\n";
		}
		$boksindhold .= "</div>\n";
		$boksindhold .= "\n<!-- Tekstboks " . $boksid . " - slut -->\n";
		return ("$boksindhold");
	}
}

# Hjørne til tekstbokse som ved klik flytter boksen i hjørnets retning. t=top, b=bund, v=venstre og h=hoejre. De kombineres til tv, th, bv og bh.
# Visning er td=<td>-celle, 0=intet, span=i teksten. 20141121
if (!function_exists('bokshjoerne')) {
	function bokshjoerne($boksid, $hjoerne, $visning = 'td', $kant_oppe = '1%', $kant_nede = '68%', $kant_venstre = '1%', $kant_hoejre = '68%', $kant_midt = '40%')
	{
		/**
		 * Generates a corner box with a clickable icon that moves the box to a corner of the screen.
		 *
		 * This function creates a box with a clickable icon in one of the four corners (top-left, top-right, bottom-left, bottom-right).
		 * When the user clicks the icon, the box moves to the corresponding corner. The function supports different HTML elements
		 * (`td`, `span`, etc.) for displaying the box, and allows customization of the position for the box's corners and the icon.
		 * The icon's tooltip names the corner in the user's language ($sprog_id, set by includes/online.php).
		 *
		 * @param string $boksid - The ID of the box element that will be moved to the specified corner when clicked.
		 * @param string $hjoerne - The corner to which the box should move. Accepts values:
		 *                          'tv' (top-left), 'th' (top-right), 'bv' (bottom-left), 'bh' (bottom-right).
		 * @param string $visning - The HTML element to be used for displaying the icon. Default is 'td'.
		 * @param string $kant_oppe - The vertical position (top) of the box. Default is '1%'.
		 * @param string $kant_nede - The vertical position (bottom) of the box. Default is '68%'.
		 * @param string $kant_venstre - The horizontal position (left) of the box. Default is '1%'.
		 * @param string $kant_hoejre - The horizontal position (right) of the box. Default is '68%'.
		 * @param string $kant_midt - A middle position for the box. Default is '40%' (not used in this implementation).
		 * 
		 * @return string - The HTML for the clickable corner icon element that triggers the box movement.
		 * 
		 * @note The `onClick` event changes the position of the box with the specified ID to the selected corner when clicked.
		 */
		global $sprog_id;

		if (!$visning) {
			return "";
		}

		if ($hjoerne == 'tv') {
			$vertikal_kant = $kant_oppe;
			$horisontal_kant = $kant_venstre;
			$tv_tegn = '&#9700;';
			$popopbesked = findtekst('8441|Op til venstre', $sprog_id);
		} elseif ($hjoerne == 'th') {
			$vertikal_kant = $kant_oppe;
			$horisontal_kant = $kant_hoejre;
			$tv_tegn = '&#9701;';
			$popopbesked = findtekst('8442|Op til højre', $sprog_id);
		} elseif ($hjoerne == 'bv') {
			$vertikal_kant = $kant_nede;
			$horisontal_kant = $kant_venstre;
			$tv_tegn = '&#9699;';
			$popopbesked = findtekst('8443|Ned til venstre', $sprog_id);
		} elseif ($hjoerne == 'bh') {
			$vertikal_kant = $kant_nede;
			$horisontal_kant = $kant_hoejre;
			$tv_tegn = '&#9698;';
			$popopbesked = findtekst('8444|Ned til højre', $sprog_id);
		}

		$bokshjoerne = "<" . $visning . " title='" . htmlspecialchars($popopbesked, ENT_QUOTES, boks_charset()) . "'";
		$bokshjoerne .= " onClick=\"document.getElementById('" . $boksid . "').style.top = '" . $vertikal_kant . "';";
		$bokshjoerne .= " document.getElementById('" . $boksid . "').style.left = '" . $horisontal_kant . "'; \">";
		$bokshjoerne .= $tv_tegn . "</" . $visning . ">\n";
		return $bokshjoerne;
	}
}

if (!function_exists('find_varemomssats')) {
	function find_varemomssats($linje_id)
	{
		/**
		 * Retrieves and sets the VAT rate for an order line item.
		 *
		 * This function calculates the VAT rate for a specific order line based on various conditions,
		 * including whether the item is exempt from VAT, the VAT rate associated with the order, and the 
		 * VAT rate associated with the item's group. The function updates the VAT rate for the order line 
		 * in the database and returns the determined VAT rate.
		 *
		 * @param int $linje_id - The ID of the order line whose VAT rate is to be determined.
		 * 
		 * @return string - The calculated VAT rate (as a string) for the given order line.
		 * 
		 * @note This function directly updates the `ordrelinjer` table with the determined VAT rate.
		 */

		global $regnaar;

		$r = db_fetch_array(db_select("select ordre_id,vare_id,momsfri,omvbet from ordrelinjer where id='$linje_id'", __FILE__ . " linje " . __LINE__));
		$ordre_id = $r['ordre_id'] * 1;
		$vare_id = $r['vare_id'] * 1;
		$momsfri = $r['momsfri'];
		$omvbet = $r['omvbet'];

		if (!$vare_id)
			return ("0");

		if ($momsfri) {
			db_modify("update ordrelinjer set momssats='0' where id = '$linje_id'", __FILE__ . " linje " . __LINE__);
			return ('0');
			exit;
		}
		$r = db_fetch_array(db_select("select momssats,status from ordrer where id='$ordre_id'", __FILE__ . " linje " . __LINE__));
		$momssats = $r['momssats'];
		$status = $r['status'];

		$r = db_fetch_array(db_select("select gruppe from varer where id = '$vare_id'", __FILE__ . " linje " . __LINE__));
		$gruppe = $r['gruppe'];
		$r = db_fetch_array(db_select("select box4,box6,box7,box8 from grupper where art = 'VG' and kodenr = '$gruppe'", __FILE__ . " linje " . __LINE__));
		$bogfkto = if_isset($r['box4']); #20190605 + 1 line
		$momsfri = if_isset($r['box7']);
		if ($momsfri) {
			db_modify("update ordrelinjer set momssats='0' where id = '$linje_id'", __FILE__ . " linje " . __LINE__);
			return ('0');
			exit;
		}
		if ($bogfkto) {
			$r = db_fetch_array(db_select("select moms from kontoplan where kontonr = '$bogfkto' and regnskabsaar = '$regnaar'", __FILE__ . " linje " . __LINE__));
			if ($tmp = trim($r['moms'])) { # f.eks S3
				$tmp = substr($tmp, 1); #f.eks 3
				$r2 = db_fetch_array(db_select("select box2 from grupper where art = 'SM' and kodenr = '$tmp'", __FILE__ . " linje " . __LINE__));
				if ($r2['box2'])
					$varemomssats = $r2['box2'] * 1;
			} else
				$varemomssats = $momssats;
		} else
			$varemomssats = $momssats;
		db_modify("update ordrelinjer set momssats='$varemomssats' where id = '$linje_id'", __FILE__ . " linje " . __LINE__);
		return ("$varemomssats");
	}
}

#edit 2019.02.21
if (!function_exists('infoboks')) {
	function infoboks($infosymbol, $infotekst, $infotype, $hjoerne, $visning = 'span', $kant_oppe = '1%', $kant_nede = '68%', $kant_venstre = '1%', $kant_hoejre = '68%', $kant_midt = '40%', $boksid = "")
	{
		/**
		 * Generates an information box with a symbol and a tooltip that displays additional text.
		 *
		 * This function creates a clickable element (like a `span` or `a` tag) with an information symbol, which,
		 * when clicked, shows an information box with the provided text. The position and style of the information
		 * box are customizable through various parameters.
		 *
		 * @param string $infosymbol - The symbol or icon to display (e.g., an info icon or a text character).
		 * @param string $infotekst - The text to display inside the information box when clicked.
		 * @param string $infotype - The type of information (e.g., a message type, such as 'info' or 'error').
		 * @param string $hjoerne - Specifies corner rounding or positioning for the information box (currently unused in the function).
		 * @param string $visning - Specifies the HTML tag to wrap the information symbol (default is 'span').
		 * @param string $kant_oppe - The top margin (default is '1%').
		 * @param string $kant_nede - The bottom margin (default is '68%').
		 * @param string $kant_venstre - The left margin (default is '1%').
		 * @param string $kant_hoejre - The right margin (default is '68%').
		 * @param string $kant_midt - The horizontal position (default is '40%').
		 * @param string $boksid - The unique ID for the information box, used to show/hide the box (default is an empty string).
		 * 
		 * @return string - The HTML markup for the clickable element with the information symbol and the tooltip functionality.
		 *                  The symbol's tooltip is in the user's language ($sprog_id, set by includes/online.php).
		 */
		global $sprog_id;

		$infoboks = "";
		$infoboks .= tekstboks($infotekst, $infotype, $boksid);
		if (!$visning) {
			return "";
		}

		$hjaelpTitel = findtekst('8445|Hjælpetekst til siden', $sprog_id);
		$infoboks .= "<" . $visning . " title='" . htmlspecialchars($hjaelpTitel, ENT_QUOTES, boks_charset()) . "'";
		$infoboks .= " onClick=\"document.getElementById('" . $boksid . "').style.display = 'block'; \">";
		$infoboks .= $infosymbol . "</" . $visning . ">\n";
		return $infoboks;
	}
}
if (!function_exists('find_lagervaerdi')) {
	function find_lagervaerdi($kontonr, $slut, $tidspkt)
	{
		/**
		 * Calculates the total inventory value for a given account number and date.
		 *
		 * This function computes the total value of inventory by considering purchases 
		 * and sales for the specified account number, based on a specific cutoff date (`$slut`). 
		 * It fetches the relevant data from multiple tables and returns the inventory value.
		 *
		 * @param string $kontonr - The account number for which the inventory value should be calculated.
		 * @param string $slut - The cutoff date for the inventory value calculation in 'YYYY-MM-DD' format.
		 * @param string $tidspkt - Specifies the time point ('start' or other) for the calculation.
		 * 
		 * @return float|string - The total inventory value if calculations are successful, or 'stop' if no cutoff date is provided.
		 */

		global $regnaar;
		$x = 0;
		$lagervaerdi = 0;
		$lager = array();
		$gruppe = array();
		$kob = 0;
		$salg = 0;

		if (!$slut) {
			return ('stop');
		}
		$qtxt = "select kodenr,box1,box2,box3,box11,box13 from grupper where art = 'VG' and box8 = 'on' and ";
		$qtxt.= "(box1 = '$kontonr' or box2 = '$kontonr' or box3 = '$kontonr') and fiscal_year = '$regnaar'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if ($r['box1'] == $kontonr)
				$kob = 1;
			if ($r['box2'] == $kontonr)
				$salg = 1;
			if ($r['box3'] == $kontonr) {
				$salg = 1;
				$kob = 1;
			}
			if ($r['box11'] == $kontonr) {
				$salg = 1;
				$kob = 1;
			}
			if ($r['box13'] == $kontonr) {
				$salg = 1;
				$kob = 1;
			}
			$gruppe[$x] = $r['kodenr'];
			$x++;
		}
		$vare_id = array();
		/////////////////////////////////////
/*
	$x=0;
	$qtxt="select kostpriser.vare_id,kostpriser.kostpris,varer.gruppe from kostpriser,varer";
	$qtxt.=" where ";
	$qtxt.="kostpriser.transdate<='$slut' and varer.id=kostpriser.vare_id";
	$qtxt.=" order by ";
	$qtxt.="kostpriser.transdate desc";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		if (!in_array($r['vare_id'],$vare_id) && in_array($r['gruppe'],$gruppe)) {
			$vare_id[$x]=$r['vare_id'];
			$kostpris[$x]=$r['kostpris'];
			$antal[$x]=0;
			$x++;
		}
	}
	$qtxt="select id,kostpris,gruppe from varer";
	$qtxt.=" order by ";
	$qtxt.="id";
	$q=db_select($qtxt,__FILE__ . " linje " . __LINE__);
	while ($r=db_fetch_array($q)) {
		if (!in_array($r['id'],$vare_id) && in_array($r['gruppe'],$gruppe)) {
			$vare_id[$x]=$r['id'];
			$kostpris[$x]=$r['kostpris'];
			$antal[$x]=0;
			$x++;
		}
	}
/////////////////////////
*/
		$y = 0;
		for ($x = 0; $x < count($gruppe); $x++) {
			$q = db_select("select id,kostpris from varer where gruppe = '$gruppe[$x]' order by id", __FILE__ . " linje " . __LINE__);
			while ($r = db_fetch_array($q)) {
				$vare_id[$y] = $r['id'];
				$kostpris[$y] = $r['kostpris'];
				$antal[$y] = 0;
				$y++;
			}
		}
		for ($x = 0; $x < count($vare_id); $x++) {
			if ($kob) { # 20170404 Tilføjet and fakturadate > '1970-01-01' da ikke bogførte købsordrer kan give skæve tal.
				if ($tidspkt == 'start')
					$qtxt = "select sum(antal) as antal from batch_kob where vare_id = $vare_id[$x] and kobsdate < '$slut'and kobsdate < '$slut'"; # or kobsdate < '$slut'
				else
					$qtxt = "select sum(antal) as antal from batch_kob where vare_id = $vare_id[$x] and kobsdate > '1970-01-01' and kobsdate <= '$slut'"; # or kobsdate <= '$slut'	
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$antal[$x] += $r['antal'];
			}
			if ($salg) {
				if ($tidspkt == 'start')
					$qtxt = "select sum(antal) as antal from batch_salg where vare_id = $vare_id[$x] and salgsdate < '$slut'";
				else
					$qtxt = "select sum(antal) as antal from batch_salg where vare_id = $vare_id[$x] and salgsdate <= '$slut'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$antal[$x] -= $r['antal'];
			}
			$vaerdi[$x] = $antal[$x] * $kostpris[$x];
			$lagervaerdi += $vaerdi[$x];
		}
		return ($lagervaerdi);
	}
}

// Funktion som laver uppercase på første bogstav i streng. Virker som php funktion 'ucfirst', men med æøå
if (!function_exists('mb_ucfirst')) {
	function mb_ucfirst($str, $encoding = 'UTF-8')
	{
		/**
		 * Converts the first character of a string to uppercase.
		 *
		 * This function works similarly to the PHP function `ucfirst()`, but it properly handles
		 * multibyte characters (such as æ, ø, å) when working with encodings like UTF-8.
		 *
		 * @param string $str - The input string where the first character should be converted to uppercase.
		 * @param string $encoding - The character encoding to be used (default is UTF-8).
		 * 
		 * @return string - The string with the first character converted to uppercase, and the rest unchanged.
		 */

		$firstChar = mb_substr($str, 0, 1, $encoding);
		$then = mb_substr($str, 1, mb_strlen($str, $encoding) - 1, $encoding);
		return mb_strtoupper($firstChar, $encoding) . $then;
	}
}

if (!function_exists('mb_ucwords')) {
	function mb_ucwords($str)
	{
		/**
		 * Capitalizes the first letter of each word in a string.
		 *
		 * This function performs a title case conversion on a string, meaning it capitalizes 
		 * the first letter of each word while keeping the rest of the letters in lowercase. 
		 * It uses multibyte string handling to support UTF-8 encoded characters and danish æøå.
		 *
		 * @param string $str - The input string to be converted.
		 * 
		 * @return string - The string with each word capitalized.
		 */

		return mb_convert_case($str, MB_CASE_TITLE, "UTF-8");
	}
}
if (!function_exists('ftptest')) {
	function ftptest($server, $bruger, $kode)
	{
		/**
		 * Tests FTP connection by uploading and downloading a test file.
		 *
		 * This function performs a basic test of an FTP connection by:
		 * 1. Creating a temporary test file on the server.
		 * 2. Uploading the test file to the FTP server with ncftp (ncftpRun(), no shell).
		 * 3. Attempting to download the test file back from the FTP server.
		 * If the file is successfully downloaded, it confirms that the FTP connection works.
		 * If there is an issue with the connection, it will alert with an error message.
		 *
		 * @param string $server - The FTP server address.
		 * @param string $bruger - The FTP username.
		 * @param string $kode - The FTP password.
		 * 
		 * @return void - This function prints an alert message indicating whether the FTP connection was successful or not.
		 */

		global $db;
		require_once(__DIR__ . '/ncftpFunc.php');
		$fp = fopen("../temp/$db/test.txt", "w");
		fwrite($fp, "Hej der\n");
		fclose($fp);
		ncftpRun($server, $bruger, $kode, array('set confirm-close no', 'put test.txt', 'bye'), "../temp/$db", 'ftp1.log');
		unlink("../temp/$db/test.txt");
		ncftpRun($server, $bruger, $kode, array('set confirm-close no', 'get test.txt', 'bye'), "../temp/$db", 'ftp2.log');
		(file_exists("../temp/$db/test.txt")) ? $txt = "FTP tjek OK" : $txt = "Fejl i FTP oplysninger";
		print "<BODY onLoad=\"JavaScript:alert('$txt')\">";
		if (file_exists("../temp/$db/test.txt")) {
			unlink("../temp/$db/test.txt");
		}
	}
}
if (!function_exists('valutaopslag')) {
	function valutaopslag($amount, $valuta, $transdate)
	{
		/**
		 * Retrieves and applies the exchange rate for a given currency on a specific transaction date.
		 *
		 * This function checks the `valuta` table for the exchange rate (`kurs`) of a given currency (`$valuta`) 
		 * on or before the specified transaction date (`$transdate`). If a valid exchange rate is found, it calculates 
		 * the amount in the base currency by multiplying the amount by the exchange rate, and returns the adjusted amount 
		 * along with a relevant account code. If no exchange rate is found, an error message is displayed.
		 *
		 * @param float $amount - The amount in the foreign currency to be converted.
		 * @param string $valuta - The currency code for which the exchange rate is being looked up.
		 * @param string $transdate - The transaction date for which the exchange rate should be applied.
		 * 
		 * @return array - An array containing:
		 *                 - The converted amount after applying the exchange rate.
		 *                 - A currency-related account code (`diffkonto`).
		 *                 - The exchange rate used for conversion (`kurs`).
		 */

		global $connection;
		global $fejltext;

		$r = db_fetch_array(db_select("select * from valuta where gruppe = '$valuta' and valdate <= '$transdate' order by valdate desc", __FILE__ . " linje " . __LINE__));
		if ($r['kurs']) {
			$kurs = $r['kurs'];
			$amount = afrund($amount * $kurs / 100, 2); # decimal rettet fra 3 til 2 20090617 grundet fejl i saldi_58_20090617-2224
		} else {
			$r = db_fetch_array(db_select("select box1 from grupper where art = 'VK' and kodenr = '$valuta'", __FILE__ . " linje " . __LINE__));
			$tmp = dkdato($transdate);
			$fejltext = "---";
			print "<BODY onLoad=\"javascript:alert('Ups - ingen valutakurs for $r[box1] den $tmp')\">";
		}
		$r = db_fetch_array(db_select("select box3 from grupper where art = 'VK' and kodenr = '$valuta'", __FILE__ . " linje " . __LINE__));
		$diffkonto = $r['box3'];

		return array($amount, $diffkonto, $kurs); # 3'die parameter tilfojet 2009.02.10
	}
}

if (!function_exists('regnstartslut')) {
	function regnstartslut($regnaar) {
		/**
		 * Retrieves the start and end dates for a given financial year.
		 *
		 * This function queries the `grupper` table for the financial year (`regnaar`) specified,
		 * then constructs and returns the start and end dates for that year. The start date is the first day
		 * of the starting month and year, while the end date is the last day of the ending month and year.
		 * The result is returned as a string with the start and end dates separated by a tab character.
		 *
		 * @param string $regnaar - The financial year identifier (typically a code or number).
		 * 
		 * @return string - A string containing the start and end dates for the financial year,
		 *                  formatted as "YYYY-MM-DD	YYYY-MM-DD".
		 */
		$r = db_fetch_array(db_select("select * from grupper where art = 'RA' and kodenr = '$regnaar'", __FILE__ . " linje " . __LINE__));
		$startmd = $r['box1'];
		$startaar = $r['box2'];
		$slutmd = $r['box3'];
		$slutaar = $r['box4'];
		$regnstart = $startaar . '-' . $startmd . '-01';
		$regnslut = $slutaar . '-' . $slutmd . '-31';
		return ($regnstart . chr(9) . $regnslut);
	}
}

if (!function_exists('stock_rows_condition')) {
	/**
	 * The SQL condition for one item's rows in one warehouse and variant, in lagerstatus, batch_kob or batch_salg.
	 *
	 * Warehouse 1 also takes rows saved without a warehouse (lager 0 or NULL), which the item card and Lagerstatus
	 * move there. Variant 0 also takes rows saved without a variant (variant_id NULL), as kreditor/modtag.php and
	 * lager/lagerregulering.php write batches. lagerreguler() takes stock out of the batches this picks, and the
	 * REST API's LagerStatusModel counts them, so the stock it counts is the stock lagerreguler() can take out.
	 *
	 * @param int $vare_id Item id
	 * @param int $lager Warehouse number; below 1 counts as 1
	 * @param int $variant_id Variant id, 0 for the item without a variant
	 * @return string The condition, without a leading "and"
	 */
	function stock_rows_condition($vare_id, $lager, $variant_id) {
		$vare_id = (int) $vare_id;
		$lager = (int) $lager;
		$variant_id = (int) $variant_id;
		$warehouse = ($lager <= 1) ? "(lager is null or lager<=1)" : "lager='$lager'";
		return "vare_id='$vare_id' and coalesce(variant_id,0)=$variant_id and $warehouse";
	}
}

if (!function_exists('lagerreguler')) {
	function lagerreguler($vare_id, $ny_beholdning, $kostpris, $lager, $transdate, $variant_id) {
		/**
		 * Adjusts the stock levels of an item in the inventory system.
		 *
		 * This function updates the stock levels of a given product (identified by its `vare_id`) in the 
		 * inventory system, considering factors like variant, stock location, and transaction date. It handles
		 * both stock increases and decreases, and updates related tables like `lagerstatus`, `batch_kob`, and `batch_salg`.
		 * It also ensures synchronization with an external system by calling `sync_shop_vare` and updates the overall stock level.
		 *
		 * @param int $vare_id - The unique identifier of the product (item) whose stock level is to be adjusted.
		 * @param float $ny_beholdning - The new stock level to be set for the item.
		 * @param float $kostpris - The cost price of the item, used when adjusting stock quantities in `batch_kob`.
		 * @param int $lager - The stock location identifier.
		 * @param string $transdate - The transaction date of the stock adjustment.
		 * @param int $variant_id - The variant identifier of the item (if applicable).
		 * 
		 * @return string - What sync_shop_vare() answered, so the caller can report a shop that
		 *                  refused the update (SST-876). 'OK' when there was nothing to sync.
		 */

		global $db;

		$qtxt = "select box4 from grupper where art='API'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$api_fil = trim($r['box4'] ?? '');

		$lager = (int) $lager;
		if ($lager < 1) {
			$lager = 1;
		}

		# Rounded to the three decimals lagerstatus.beholdning and the batches keep, before the difference is taken,
		# so the row and the batches booked from the difference end at the same stock.
		$ny_beholdning = round((float) $ny_beholdning, 3);
		$vare_id = (int) $vare_id;
		$variant_id = (int) $variant_id;
		$kostpris = (float) $kostpris;
		$transdate = db_escape_string($transdate);

		# The item row stays locked until the caller's transaction ends (the REST API's LagerStatusModel::save(), the
		# item card), so another stock change of this item cannot read the stock between this one's read and its writes.
		db_select("select id from varer where id='$vare_id' for update", __FILE__ . " linje " . __LINE__);

		$x = 0;
		$qtxt = "update lagerstatus set variant_id='0' where vare_id='$vare_id' and variant_id is NULL";
		#	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		$qtxt = "update lagerstatus set lager='1' where  vare_id='$vare_id' and lager = '0' or lager is NULL";
		#	db_modify($qtxt,__FILE__ . " linje " . __LINE__);
		# If the item already exsits in lagerstatus, update it, else change it
		# The row of the warehouse and variant as stock_rows_condition() finds it, as the batches below and the readers
		# (lager/optalling.php, the REST API) do: warehouse 1 also takes a row saved with 0 or NULL, variant 0 one with NULL.
		# The readers count every such row, so the stock is what they hold together; the first (as set_warehouse_stock() in
		# lager/optalling.php) gets the new stock and the warehouse and variant set here, the others 0.
		# The row already on this warehouse and variant first, so the rows that read it exactly (includes/ordrefunc.php) keep it.
		$qtxt = "select id,beholdning,lager,variant_id from lagerstatus where " . stock_rows_condition($vare_id, $lager, $variant_id)
			. " order by case when lager='$lager' and variant_id='$variant_id' then 0 else 1 end, id";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		$r = db_fetch_array($q);
		if ($r && $r['id']) {
			$existingStock = (float) $r['beholdning'];
			$others = array();
			while ($o = db_fetch_array($q)) {
				$existingStock += (float) $o['beholdning'];
				if ((float) $o['beholdning']) $others[] = (int) $o['id'];
			}
			$diff = round($ny_beholdning - $existingStock, 3);
			if (round((float) $r['beholdning'], 3) != $ny_beholdning || $r['variant_id'] === null || (int) $r['lager'] != $lager) {
				$qtxt = "update lagerstatus set beholdning='$ny_beholdning', lager='$lager', variant_id='$variant_id' where id='$r[id]'";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
			if ($others) {
				db_modify("update lagerstatus set beholdning='0' where id in (" . implode(',', $others) . ")", __FILE__ . " linje " . __LINE__);
			}
		} else {
			$qtxt = "insert into lagerstatus(vare_id,variant_id,beholdning,lager) values ('$vare_id','$variant_id','$ny_beholdning','$lager')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			$diff = "$ny_beholdning";
		}
		# A variant's stock is its stock in every warehouse, as lager/optalling.php counts it, not the one set here.
		if ($variant_id) {
			$qtxt = "select sum(beholdning) as beholdning from lagerstatus where vare_id='$vare_id' and variant_id='$variant_id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$variantStock = (float) ($r['beholdning'] ?? 0);
			$qtxt = "update variant_varer set variant_beholdning='$variantStock' where id='$variant_id'";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
		# Når en lager ændring laves, der ikke har en lerveringsorder bhgskal den indsættes før lagerstyringen giver mening
		if ($diff > 0) {
			$qtxt = "insert into batch_kob(vare_id,variant_id,linje_id,kobsdate,fakturadate,ordre_id,antal,pris,rest,lager)";
			$qtxt .= "values";
			$qtxt .= "('$vare_id','$variant_id','0','$transdate','$transdate','0','$diff','$kostpris','$diff','$lager')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		} else {
			$diff *= -1;
			# Also the batches saved without a warehouse or variant. Left out, the stock taken out was written as a sale
			# of no batch, and they kept a rest the item no longer had, which later sales could take again.
			$qtxt = "select id,rest,pris from batch_kob where " . stock_rows_condition($vare_id, $lager, $variant_id) . " and rest>'0' order by " . fefo_order_clause();
			$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
			while ($diff && $r = db_fetch_array($q)) {
				$pris = (float)$r['pris'];
				if ($diff - $r['rest'] >= 0) {
					$qtxt = "update batch_kob set rest='0' where id='$r[id]'";
					db_modify("update batch_kob set rest='0' where id='$r[id]'", __FILE__ . " linje " . __LINE__);
					$qtxt = "insert into batch_salg(batch_kob_id,vare_id,variant_id,linje_id,salgsdate,fakturadate,ordre_id,antal,pris,lev_nr,lager)";
					$qtxt .= "values";
					$qtxt .= "('$r[id]','$vare_id','$variant_id','0','$transdate','$transdate','0','$r[rest]','$pris','1','$lager')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					$diff = round($diff - $r['rest'], 3);
				} else {
					if (!$diff) $diff = 0;
					# The batch keeps what is left of it after the $diff taken out here
					$qtxt = "update batch_kob set rest=rest-$diff where id='$r[id]'";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					$qtxt = "insert into batch_salg(batch_kob_id,vare_id,variant_id,linje_id,salgsdate,fakturadate,ordre_id,antal,pris,lev_nr,lager)";
					$qtxt .= "values";
					$qtxt .= "('$r[id]','$vare_id','$variant_id','0','$transdate','$transdate','0','$diff','$pris','1','$lager')";
					db_modify($qtxt, __FILE__ . " linje " . __LINE__);
					$diff = 0;
				}
			}
			if ($diff) {
				$qtxt = "insert into batch_salg(batch_kob_id,vare_id,variant_id,linje_id,salgsdate,fakturadate,ordre_id,antal,pris,lev_nr,lager)";
				$qtxt .= "values";
				$qtxt .= "('0','$vare_id','$variant_id','0','$transdate','$transdate','0','$diff','$kostpris','1',$lager)";
				db_modify($qtxt, __FILE__ . " linje " . __LINE__);
			}
		}
    $qtxt="select id from styklister where vare_id='$vare_id' limit 1";
#		if (db_fetch_array($q=db_select($qtxt,__FILE__ . " linje " . __LINE__))) {
#			$diff = $ny_beholdning - $existingStock;
#			include_once('productCardIncludes/updateParentStock.php');
#			updateParentStock($id, $lager, $diff);
#	  }
		# SST-876: a regulation moves stock and nothing else, so the price and sku calls have
		# nothing to say. Three calls instead of eight, and the product card sends the prices
		# itself when Gem is what changed them.
		$syncResult = sync_shop_vare($vare_id, $variant_id, $lager, 'stock');
		$qtxt = "select sum(beholdning) as beholdning from lagerstatus where vare_id='$vare_id'";
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$beholdning = $r['beholdning'] * 1;
		$qtxt = "update varer set beholdning='$beholdning' where id='$vare_id'";
		db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		#
		return (isset($syncResult) ? $syncResult : 'OK');
	}
} #	endfunc lagerreguler

if (!function_exists('saldikrypt')) {
	function saldikrypt($id, $pw)
	{
		/**
		 * Encrypts a password using a custom cryptographic method.
		 *
		 * This function takes an ID and a password, performs a series of transformations on the password,
		 * and returns an encrypted password (MD5 hash).
		 *
		 * @param int $id - A numeric ID used in the transformation process.
		 * @param string $pw - The password to be encrypted.
		 * 
		 * @return string - The resulting MD5 hash after all transformations.
		 */

		$tmp = '';
		for ($i = 0; $i < strlen($pw); $i++)
			$tmp .= ord(substr($pw, $i, 1)) * 3;
		$pw = md5($tmp);
		for ($i = 0; $i < $id * 100; $i++) {
			$y = round(substr($i, -2) / 4, 0);
			if (is_numeric(substr($pw, $y, 1)))
				$pw = md5(strrev($pw));
			else
				$pw = md5($pw);
		}
		#	$file = "../temp/pw.txt";
#	$txt =  "$id $pw \n";
#	file_put_contents($file, $txt, FILE_APPEND);
		return ($pw);
	}
}
if (!function_exists('find_beholdning')) {
	function find_beholdning($vare_id, $udskriv, $preseed = null)
	{
		/**
		 * Fetches the current stock levels of an item based on various sales and purchase orders.
		 * This function calculates and returns the stock levels by evaluating open and closed orders
		 * and the quantity of items related to those orders.
		 * 
		 * The stock levels are categorized into:
		 * - In sales offer
		 * - Sales offer #
		 * - In sales order
		 * - Sales order #
		 * - In buy proposal
		 * - Buy proposal #
		 * - In buy order
		 * - Buy order #
		 * 
		 * @param int $vare_id - The item ID for which the stock levels are being calculated.
		 * @param bool $udskriv - Flag to indicate whether the results should be printed (not used in the function).
		 * 
		 * @return array $beholdning - An associative array with stock levels for various categories. 
		 * Each index represents a category (e.g., 'in sales offer', 'sales order', etc.) and contains 
		 * the corresponding stock or order information.
		 */

		/*
			$x=0;
			$ordre_id=array();
			$q = db_select("select id from ordrer where status < 1 and art = 'DO'",__FILE__ . " linje " . __LINE__);
			while ($r =db_fetch_array($q)){
				$ordre_id[$x]=$r['id'];
				$x++;
			}
		*/
		static $cache = [];
		if ($preseed !== null && !isset($cache[$vare_id])) {
			$cache[$vare_id] = $preseed;
		}
		if (isset($cache[$vare_id])) return $cache[$vare_id];

		$x = 0;
		$y = '';
		$beholdning[1] = 0;  // in salesoffer
		$beholdning[2] = 0;  // sales offer#
		$beholdning[3] = 0;  // in sales order
		$beholdning[4] = 0;  // sales ordre#
		$beholdning[5] = ''; // in buy proposal  
		$beholdning[6] = ''; // buy proposal#
		$beholdning[7] = ''; // in buy order
		$beholdning[8] = ''; // buy order#

		$qtxt = "select ordrelinjer.id as linje_id, ordrelinjer.ordre_id as ordre_id, ordrelinjer.antal as antal,";
		$qtxt .= "ordrelinjer.leveret as leveret,ordrer.ordrenr as ordrenr,ordrer.status as status,ordrer.art as art ";
		$qtxt .= "from ordrelinjer,ordrer where ordrelinjer.vare_id = $vare_id and ordrer.id=ordrelinjer.ordre_id";
		$query2 = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($row2 = db_fetch_array($query2)) {
			if ($row2['status'] < 1 && $row2['art'] == 'DO') {
				$beholdning[1] += $row2['antal'];
				($beholdning[5]) ? $beholdning[5] .= "," . $row2['ordrenr'] : $beholdning[5] .= $row2['ordrenr'];
			} elseif ($row2['status'] < 3 && $row2['art'] == 'DO') {
				$beholdning[2] += $row2['antal'];
				($beholdning[6]) ? $beholdning[6] .= "," . $row2['ordrenr'] : $beholdning[6] .= $row2['ordrenr'];
				$beholdning[2] -= $row2['leveret'];
				#			$query3 = db_select("select antal from batch_salg where linje_id = '$row2[linje_id]'",__FILE__ . " linje " . __LINE__);
#			while ($row3=db_fetch_array($query3)) {$beholdning[2]-=$row3['antal'];}
			} elseif ($row2['status'] < 1 && $row2['art'] == 'KO') {
				$beholdning[3] += $row2['antal'];
				($beholdning[7]) ? $beholdning[7] .= "," . $row2['ordrenr'] : $beholdning[7] .= $row2['ordrenr'];
			} elseif ($row2['status'] < 3 && $row2['art'] == 'KO') {
				$beholdning[4] += $row2['antal'];
				($beholdning[8]) ? $beholdning[8] .= "," . $row2['ordrenr'] : $beholdning[8] .= $row2['ordrenr'];
				$beholdning[4] -= $row2['leveret'];
				#			$query3 = db_select("select antal from batch_kob where linje_id = '$row2[linje_id]'",__FILE__ . " linje " . __LINE__);
#			while ($row3=db_fetch_array($query3)) {$beholdning[4]-=$row3['antal'];}
			}
		}
		$cache[$vare_id] = $beholdning;
		return $beholdning;
	}
} #endfunc find_beholdning()

// MB-35 - lager/varer.php's reorder-suggestion code had two branches computing this differently:
// one subtracted existing purchase proposals/orders ($i_forslag/$bestilt, from find_beholdning()
// above) from both the trigger and the suggested quantity, the other used neither anywhere, so an
// item already covered by a pending purchase order still got flagged and suggested for the full
// gap up to max - doubling the order once the pending one also arrives. Both branches now share
// these two functions so they can't drift apart again.
if (!function_exists('genbestil_nettobeholdning')) {
	function genbestil_nettobeholdning($beholdning, $i_ordre, $i_forslag, $bestilt) {
		return $beholdning - $i_ordre + $i_forslag + $bestilt;
	}
}
if (!function_exists('beregn_genbestil')) {
	function beregn_genbestil($max_lager, $beholdning, $i_ordre, $i_forslag, $bestilt) {
		$genbestil = $max_lager - genbestil_nettobeholdning($beholdning, $i_ordre, $i_forslag, $bestilt);
		return $genbestil < 0 ? 0 : $genbestil;
	}
}

if (!function_exists('hent_shop_ordrer')) {
	function hent_shop_ordrer($shop_ordre_id, $from_date)
	{
	  global $db;
	  $qtxt = "select box4, box5, box6 from grupper where art='API'";
	  $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
	  # Every slot open for intake (SD-750); an empty box4 no longer hides box5/box6.
	  $endpoints = shopify_legacy_endpoints(array('db' => $db), 'intake');
	  if ($endpoints) {
		file_put_contents("../temp/$db/ny_shop.json", json_encode($r));
		if (file_exists("../temp/$db/shoptidspkt.txt")) {
		  $tidspkt = trim(file_get_contents("../temp/$db/shoptidspkt.txt"));
		} else
		  $tidspkt = 0;
		if ($tidspkt < date("U") - 300 || $shop_ordre_id) {
		  file_put_contents("../temp/$db/shoptidspkt.txt", date("U"));
		  #      $header="User-Agent: Mozilla/5.0 Gecko/20100101 Firefox/23.0";
		  foreach ($endpoints as $api_fil) {
			$api_txt = "$api_fil?put_new_orders=1";
			if ($shop_ordre_id)
			  $api_txt .= "&ordre_id=$shop_ordre_id";
			if ($from_date)
			  $api_txt .= "&from_date=$from_date";
			exec("nohup /usr/bin/wget  -O - -q --no-check-certificate --header='$header' '$api_txt' > /dev/null 2>&1 &\n");
		  }
		}
	  }
	}
  } #endfunc hent_shop_ordrer()
  

if (!function_exists('alert')) {
	function alert($msg)
	{
		/**
		 * Displays a JavaScript alert message on the client's browser.
		 * This function generates a JavaScript `alert()` that will display a message 
		 * to the user in a popup dialog box.
		 * 
		 * @param string $msg - The message to be displayed in the alert dialog.
		 * 
		 * @return void - This function does not return a value; it simply outputs JavaScript.
		 */
		echo "<script type='text/javascript'>alert('$msg');</script>";
	}
}

if(!function_exists("sync_shop_price")){
	function sync_shop_price($vare_id){
	  global $bruger_id,$db;
	  $costPrice = 0;
	  $shop_id = $rand = ''; # never assigned in this function, kept empty as in the original url
	  $failed = 0;
	  $api_fil =$api_fil2=$api_fil3= NULL;
	  $log = fopen(__DIR__ . "/../temp/$db/rest_api.log", "a");
	  $qtxt = "select box4, box5, box6 from grupper where art='API'";
	  fwrite($log, __FILE__ . " " . __LINE__ . " $qtxt\n");
	  # Every slot open for outbound (SD-750); an empty box4 no longer hides box5/box6.
	  $endpoints = shopify_legacy_endpoints(array('db' => $db), 'outbound');
	  if (!$endpoints) {
		fwrite($log, __FILE__ . " " . __LINE__ . " no api\n");
		fclose($log);
		return ('no api');
	  }
	  $qtxt = "SELECT varenr, kostpris, salgspris, m_type, m_rabat, retail_price, colli_webfragt, stregkode FROM varer WHERE varer.id='$vare_id'";
	  if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
		$salesPrice = $r['salgspris'];
		$discountType = $r['m_type'];
		$discount = $r['m_rabat'];
		$itemNo = $r['varenr'];
		$costPrice = $r['kostpris'];
		$retailPrice = $r["retail_price"];
		$webFragt = $r["colli_webfragt"];
		$stregkode = $r["stregkode"];
		$params = array(
			'update_price' => $shop_id,
			'salesPrice'   => $salesPrice,
			'discountType' => $discountType,
			'discount'     => $discount,
			'itemNo'       => $itemNo,
			'rand'         => $rand,
			'costPrice'    => $costPrice,
			'retailPrice'  => $retailPrice,
			'webFragt'     => $webFragt,
			'barcode'      => $stregkode,
		);
		foreach ($endpoints as $endpoint) {
		  $res = shopApiRequest($endpoint, $params, $log, array('context' => "sync_shop_price update_price vare_id $vare_id"));
		  if (!$res['ok']) {
			$failed++;
		  }
		}
	  }
	  fclose($log);
	  return ($failed ? "sync errors: $failed" : 'OK');
	}
  }
  

if (!function_exists('sync_shop_vare')) {
	/**
	 * Sends an item's figures to every configured webshop.
	 *
	 * @param int    $vare_id     varer.id.
	 * @param int    $variant_id  variant_varer.id, or 0 for a product without variants.
	 * @param int    $lager       Warehouse number the change belongs to.
	 * @param string $mode        'all' sends the price and sku calls as well, which is what
	 *                            Gem on the product card means. 'stock' sends only the stock
	 *                            calls for sales and stock adjustments. Receipts retain 'all'
	 *                            for adapters that read cost prices only from SKU calls:
	 *                            eight calls per item become three, and with the three shops
	 *                            answered together it is one round. Default 'all', so a caller
	 *                            that has not been told about the mode behaves as before.
	 * @return string  'no api', 'no stock', 'OK' or 'sync errors: n'.
	 */
	function sync_shop_vare($vare_id, $variant_id, $lager, $mode = 'all') {
		$vare_id = (int)$vare_id;
		$variant_id = (int)$variant_id;
		$lager = (int)$lager;
		global $bruger_id,$db,$regnaar;
		// Which parent sets have already been pushed for the document being posted. Shared
		// rather than static, because shopSyncFlush() clears it per document: mass invoicing
		// posts ten orders in one request and each order's figures are its own, so the second
		// order's sets have to be sent again.
		$partsSent = &shopSyncSentSets();
		if (!shopSyncFlushRunning()) {
			// Called directly rather than from a flush, so this item is its own document and
			// cannot inherit the sets a flush earlier in the request already sent.
			$partsSent = array();
		}
		$costPrice = 0;
		$failed = 0;
		$api_fil =$api_fil2=$api_fil3= NULL;
		$log = fopen(__DIR__ . "/../temp/$db/rest_api.log", "a");
		$qtxt = "select box4, box5, box6 from grupper where art='API'";
		fwrite($log, __FILE__ . " " . __LINE__ . " $qtxt\n");
		# Every slot open for outbound (SD-750); an empty box4 no longer hides box5/box6.
		$endpoints = shopify_legacy_endpoints(array('db' => $db), 'outbound');

		if (!$endpoints) {
			fwrite($log, __FILE__ . " " . __LINE__ . " no api\n");
			fclose($log);
			return ('no api');
		}
		
		$qtxt = "select delvare,gruppe from varer where id='$vare_id'"; #20220110
		fwrite($log, __FILE__ . " " . __LINE__ . " $qtxt\n");
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		$itemGroup = (int) $r['gruppe'];
		$partOfItem = $r['delvare'];
		#if ($partOfItem) echo __line__." Id $vare_id is part of another item<br>";  	
		$qtxt = "select box8 from grupper where kodenr='$itemGroup' and art = 'VG' AND fiscal_year = '" . (int)$regnaar . "'";
		fwrite($log, __FILE__ . " " . __LINE__ . " $qtxt\n");
		// echo $qtxt;  // Debug line removed
		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
		if (!$r['box8']) {
			fwrite($log, __FILE__ . " " . __LINE__ . " no stock\n");
			fclose($log);
			return ('no stock');
		}
		
		$userAgent = "Mozilla/5.0 Gecko/20100101 Firefox/23.0";
		// $endpoints holds the shops open for outbound, by slot (SD-750), so every send below goes
		// to all of them at once. One after the other, three shops cost three times one shop's
		// latency, and an item is several sends: that is what used the request's time budget up at Havemoebelland.
		// A shop that could not be reached, or that was never called because the budget ran out,
		// leaves the item on the queue so the next request delivers it. A shop that answered and
		// refused the item is not queued: the figure is not what it objects to.
		$send = function (array $targets, array $params, $context, $queueId, $queueVariant, $itemLabel)
			use ($log, $userAgent, $lager, $mode, &$failed) {
			if (!$targets) {
				return;
			}
			if (shopSyncCollect($targets, $params, $context, $queueId, $queueVariant, $lager, $mode, $itemLabel, $userAgent)) {
				return;
			}
			$results = shopApiRequestParallel($targets, $params, $log, array('context' => $context, 'userAgent' => $userAgent));
			foreach ($results as $res) {
				if ($res['ok']) {
					continue;
				}
				$failed++;
				// The item number, not a count: a sale that could not tell the shops has to be able
				// to name what it could not tell them about.
				shopSyncNoteFailedItem($itemLabel !== '' ? $itemLabel : '#' . (int)$queueId);
				if (shopSyncWorthRetrying($res)) {
					shopSyncQueueAdd($queueId, $queueVariant, $lager, $mode);
				}
			}
		};
		if ($variant_id) {
			$variantItemNo = '';
			$qtxt = "select shop_variant from shop_varer where saldi_variant='$variant_id'";
			$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$shop_id = $r['shop_variant'];
			# SST-876: this warehouse's figure for 'stock' and every warehouse's sum for
			# 'totalStock', which is what the non-variant branch below and the bulk run in
			# lager/shopStockIncludes/sync.php both send. The single query here had no warehouse
			# filter and no sum, so a variant held in more than one warehouse published whichever
			# row the database happened to return and the shop never received a total at all.
			$variant_beholdning = $variantTotalStock = 0;
			$qtxt = "select beholdning from lagerstatus where variant_id='$variant_id' and lager='$lager'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$variant_beholdning = $r['beholdning'];
			}
			$qtxt = "select sum(beholdning) as total_stock from lagerstatus where variant_id='$variant_id'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$variantTotalStock = (isset($r['total_stock']) && $r['total_stock'] !== null) ? $r['total_stock'] : 0;
			}
			if (!$shop_id) {
				$qtxt = "select variant_stregkode from variant_varer where id='$variant_id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$shop_id = str_replace("EAN", "", $r['variant_stregkode']);
			}
			if ($vare_id) {
				$qtxt = "select kostpris,varenr from varer where id='$vare_id'";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$costPrice = $r['kostpris'];
				$variantItemNo = (string)$r['varenr'];
			}
			# No itemNo here on purpose: a variant must not fall back to the parent sku, or one
			# variant's quantity overwrites the whole product's stock. sync.php pins the same rule.
			$params = array(
				'update_stock' => $shop_id,
				'stock'        => $variant_beholdning,
				'totalStock'   => $variantTotalStock,
				'stockno'      => $lager,
				'stockvalue'   => (isset($r['lagerbeh']) ? $r['lagerbeh'] : ''), # always empty, no query here selects lagerbeh - kept so the url is unchanged
			);
			$send($endpoints, $params, "sync_shop_vare update_stock variant_id $variant_id", $vare_id, $variant_id, $variantItemNo);
		} else {
			# A product with no lagerstatus row for this warehouse leaves the query below
			# without a result, so the values are initialised first. Otherwise php 8 warns
			# about undefined variables and the sync url is built with them missing.
			$stock = $itemNo = $itemNoAlias = $costPrice = '';
			$totalStock = 0;
			$qtxt = "select varer.varenr, varer.varenr_alias, varer.kostpris, varer.salgspris, varer.m_type, varer.m_rabat, lagerstatus.beholdning as stock from lagerstatus,varer ";
			$qtxt .= "where lagerstatus.vare_id='$vare_id' and lagerstatus.lager='$lager' and varer.id='$vare_id'";
			// echo $qtxt;  // Debug line removed
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$stock = $r['stock'];
				$itemNo = $r['varenr'];
				$itemNoAlias = $r['varenr_alias'];
				$costPrice = $r['kostpris'];
			} #$stock=$itemNo=NULL; #20210225
			$qtxt = "select sum(beholdning) as total_stock from lagerstatus where vare_id='$vare_id'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$totalStock = (isset($r['total_stock']) && $r['total_stock'] !== null) ? $r['total_stock'] : 0;
			}
			# SST-876: the elseif here read $r['itemNo'] out of the query that had just failed,
			# and is_integer() on a varenr string is never true, so it could only ever produce a
			# warning and 0. The binding row is the only source of a shop id; adapters without
			# one identify the item by the itemNo sent alongside.
			$shop_id = 0;
			$qtxt = "select shop_id from shop_varer where saldi_id='$vare_id'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$shop_id = $r['shop_id'];
			}

			$qtxt = "SELECT varenr, varenr_alias, kostpris, salgspris, m_type, m_rabat, retail_price, colli_webfragt, stregkode FROM varer WHERE varer.id='$vare_id'";
			if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
				$salesPrice = $r['salgspris'];
				$discountType = $r['m_type'];
				$discount = $r['m_rabat'];
				$itemNo = $r['varenr'];
				$itemNoAlias = $r['varenr_alias'];
				$costPrice = $r['kostpris'];
				$retailPrice = $r["retail_price"];
				$webFragt = $r["colli_webfragt"];
				$stregkode = $r["stregkode"];
				$params = array(
					'update_price' => $shop_id,
					'salesPrice'   => $salesPrice,
					'discountType' => $discountType,
					'discount'     => $discount,
					'itemNo'       => $itemNo,
					'itemNoAlias'  => $itemNoAlias,
					'rand'         => (isset($rand) ? $rand : ''),
					'costPrice'    => $costPrice,
					'retailPrice'  => $retailPrice,
					'webFragt'     => $webFragt,
					'barcode'      => $stregkode,
				);
				// The query above still runs whatever the mode is: the stock send below is built from
				// the prices it reads. Only the sending is skipped.
				if ($mode !== 'stock') {
					$send($endpoints, $params, "sync_shop_vare update_price vare_id $vare_id", $vare_id, 0, (string)$itemNo);
				}
			}
			# lagerstatus.beholdning is numeric, so keep decimals - totalStock and variant stock
			# are already sent undecimated. Default to 0 when the query above found no row.
			$stock = (isset($stock) && $stock !== '' && $stock !== null) ? $stock : 0;

			if ($itemNo) {
				#			if (($shop_id || $itemNo) && is_numeric($stock)) {
				$rand = rand();
				$skuParams = array(
					'sku'       => $itemNo,
					'skuAlias'  => $itemNoAlias,
					'costPrice' => $costPrice,
					'rand'      => $rand,
				);
				# Slot 6 (box6) is left out here as in the original code, this call never went to it
				if ($mode !== 'stock') {
					$send(array_diff_key($endpoints, array(6 => true)), $skuParams,
						"sync_shop_vare sku vare_id $vare_id", $vare_id, 0, (string)$itemNo);
				}
				$stockParams = array(
					'update_stock' => $shop_id,
					'stock'        => $stock,
					'totalStock'   => $totalStock,
					'stockno'      => $lager,
					'costPrice'    => $costPrice,
					'salesPrice'   => $salesPrice,
					'discountType' => $discountType,
					'discount'     => $discount,
					'itemNo'       => $itemNo,
					'itemNoAlias'  => $itemNoAlias,
					'rand'         => $rand,
					'retailPrice'  => $retailPrice,
					'webFragt'     => $webFragt,
					'barcode'      => $stregkode,
				);
				$send($endpoints, $stockParams, "sync_shop_vare update_stock vare_id $vare_id", $vare_id, 0, (string)$itemNo);
				if ($partOfItem) {
					$x = 0;
					$partOf = array();
					$qtxt = "select * from styklister where vare_id = '$vare_id'";
					$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
					while ($r = db_fetch_array($q)) {
						$partOf[$x] = $r['indgaar_i'];
						$x++;
					}
					$y = $x;
					for ($x = 0; $x < count($partOf); $x++) { #20220603
						$qtxt = "select * from styklister where vare_id = '$partOf[$x]'";
						$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
						while ($r = db_fetch_array($q)) {
							$PartOf[$y] = $r['indgaar_i'];
							$y++;
						}
					}
					for ($x = 0; $x < count($partOf); $x++) {
						// A document whose lines share a set used to send that set once per line. Item
						// 13054 is a component in 33 sets, so its line alone was 198 calls, and the four
						// lines after it repeated whatever sets they had in common with it. The set's
						// figure is read from the database, so sending it once with the figure as it
						// stands at the end is not only cheaper, it is the correct figure.
						$partKey = (int)$partOf[$x] . ':' . (int)$lager;
						if (isset($partsSent[$partKey])) {
							continue;
						}
						$partsSent[$partKey] = true;
						$collector = &shopSyncDocumentState();
						if ($collector['collecting'] && $collector['backlog']) {
							// Sets have their own retry markers. Prepare their expensive availability
							// only when their entry is drained, rather than expanding every component again.
							shopSyncQueueAdd($partOf[$x], 0, $lager, $mode);
							continue;
						}
						$payloads = shopSyncSetPayloads($partOf[$x], $lager);
						if ($payloads === null) {
							continue;
						}
						$partStockParams = $payloads['stock'];
						$partCostParams = $payloads['cost'];
						$productNo = $payloads['label'];
						$send($endpoints, $partStockParams, "sync_shop_vare update_stock part vare_id $partOf[$x]", $partOf[$x], 0, (string)$productNo);
						if ($mode !== 'stock') {
							$send($endpoints, $partCostParams, "sync_shop_vare costPrice part vare_id $partOf[$x]", $partOf[$x], 0, (string)$productNo);
						}
					}
				}
			}
		}
		fclose($log);
		return ($failed ? "sync errors: $failed" : 'OK');
	}
} #endfunc sync_shop_vare()

if (!function_exists('shopSyncFlushRunning')) {
	/**
	 * Whether a flush is sending right now.
	 *
	 * sync_shop_vare() sends a parent set once per document. A flush is what defines a
	 * document, so a direct call - the product card, api/updateShopCostPrice.php - is one item
	 * on its own and has to start with a clean slate instead of inheriting what a flush earlier
	 * in the same request already sent.
	 *
	 * @param int $change  1 when a flush starts, -1 when it ends, 0 to ask.
	 * @return bool
	 */
	function shopSyncFlushRunning($change = 0) {
		static $depth = 0;
		$depth += (int)$change;
		if ($depth < 0) {
			$depth = 0;
		}
		return ($depth > 0);
	}
}

if (!function_exists('shopSyncSentSets')) {
	/**
	 * The parent sets already pushed for the document being posted.
	 *
	 * A set several lines belong to is sent once, with the figure it has when the document is
	 * done. By reference rather than a static inside sync_shop_vare(), so shopSyncFlush() can
	 * clear it between documents - ten orders in one mass invoicing request are ten documents
	 * with ten sets of figures, not one.
	 *
	 * @return array<string, bool>  Keyed '<set id>:<warehouse>'.
	 */
	function &shopSyncSentSets() {
		static $sets = array();
		return $sets;
	}
}

if (!function_exists('shopSyncResetSentSets')) {
	/**
	 * Forgets which sets have been sent, at the start of a document.
	 *
	 * @return void
	 */
	function shopSyncResetSentSets() {
		$sets = &shopSyncSentSets();
		$sets = array();
	}
}

if (!function_exists('shopSyncMarkState')) {
	/**
	 * The items this request still has to tell the webshops about.
	 *
	 * By reference, so marking and flushing work on one list. Request scoped: a document marks
	 * its lines as it posts them and flushes once, which is how an item on two lines becomes
	 * one send, and how the figure that is sent is the one the document ended with.
	 *
	 * @return array{items: array<string, array>, delivered: int}
	 */
	function &shopSyncMarkState() {
		static $state = array('items' => array(), 'delivered' => 0);
		return $state;
	}
}

if (!function_exists('shopSyncApiConfigured')) {
	/**
	 * Whether this tenant has a webshop slot that sync_shop_vare() may send to: a URL in box4,
	 * box5 or box6 whose shopify_legacy outbound switch is open (SD-750). A tenant that has cut
	 * over keeps its URLs, so without the switch every stock change would leave a marker that
	 * is never sent.
	 * Cache the configuration check per tenant for this request, before any queue filesystem work.
	 *
	 * The slot locks are not taken here: a stock change made while a cutover runs is queued, and
	 * the send in sync_shop_vare() decides through shopify_legacy_endpoints().
	 *
	 * @return bool
	 */
	function shopSyncApiConfigured() {
		global $db;
		static $configured = array();
		$key = (string)$db;
		if (!array_key_exists($key, $configured)) {
			// Any slot, not only box4: an empty box4 no longer disables box5/box6 (SD-750).
			$configured[$key] = shopify_legacy_open_slots(array('db' => $db), 'outbound') !== array();
		}
		return $configured[$key];
	}
}

if (!function_exists('shopSyncMark')) {
	/**
	 * Notes that an item's figures have changed, without sending anything yet.
	 *
	 * @param int    $vare_id     varer.id.
	 * @param int    $variant_id  variant_varer.id, or 0.
	 * @param int    $lager       Warehouse number.
	 * @param string $mode        'stock' or 'all', as sync_shop_vare() takes it.
	 * @return void
	 */
	function shopSyncMark($vare_id, $variant_id, $lager, $mode = 'stock') {
		if (!shopSyncApiConfigured()) {
			return;
		}
		$state = &shopSyncMarkState();
		$key   = (int)$vare_id . ':' . (int)$variant_id . ':' . (int)$lager;
		// 'all' covers 'stock', so a line that only moved stock must not narrow an item that
		// something else in the same request wanted the prices sent for.
		if (isset($state['items'][$key]) && $state['items'][$key]['mode'] === 'all') {
			$mode = 'all';
		}
		$state['items'][$key] = array(
			'vare_id'    => (int)$vare_id,
			'variant_id' => (int)$variant_id,
			'lager'      => (int)$lager,
			'mode'       => ($mode === 'all' ? 'all' : 'stock'),
		);
		// Written to the queue now rather than when a send fails. The marks live in memory
		// until the flush, and a request that dies in between - a php timeout halfway
		// through a mass invoicing run - would take them with it: the stock movements are
		// committed and nothing is left to say the shops were never told. The marker costs
		// one small file per item and the flush removes it as soon as the shops have the
		// figure.
		if (!shopSyncQueueAdd($vare_id, $variant_id, $lager, $mode)) {
			error_log('saldi: cannot persist shop update for ' . shopSyncQueueKey($vare_id, $variant_id, $lager));
		}
	}
}

if (!function_exists('shopSyncMarkedCount')) {
	/**
	 * How many items are waiting to be flushed.
	 *
	 * @return int
	 */
	function shopSyncMarkedCount() {
		$state = &shopSyncMarkState();
		return count($state['items']);
	}
}

if (!function_exists('shopSyncFlush')) {
	/**
	 * Sends document lines before sets in bounded batches, then allows at most five seconds for old backlog.
	 *
	 * The document's own items go first, because those are the figures somebody is waiting to
	 * see in the shop. The queue is drained afterwards: if the budget runs out in the middle of
	 * it, everything left is still on the queue and the next request picks it up, which is the
	 * difference between late and lost. Inside a transaction, marks remain pending until
	 * the transaction owner calls the drain after commit.
	 *
	 * @param int $drain  Most old queued items to attempt afterwards. 0 skips the old backlog.
	 * @param int $maxAttempts Attempts after which failed queue deliveries are reported.
	 * @return string  'no api', 'OK' or 'sync errors: n', as sync_shop_vare() answers.
	 */
	function shopSyncFlush($drain = 50, $maxAttempts = 5) {
		$state = &shopSyncMarkState();
		$state['delivered'] = 0;
		// Keep the marks until the transaction owner commits; shops must only see committed stock.
		if (!empty($GLOBALS['db_transaktion_depth'])) {
			return shopSyncApiConfigured() ? 'OK' : 'no api';
		}
		$marked = $state['items'];
		$state['items'] = array();
		if (!shopSyncApiConfigured()) {
			return 'no api';
		}
		// Snapshot the old backlog: this document's newly deferred items wait for another request.
		$backlog = $drain > 0 && empty($GLOBALS['db_transaktion_depth']) ? shopSyncQueuePending($drain, $maxAttempts) : array();
		$keys = array();
		foreach ($marked as $item) {
			$keys[shopSyncQueueKey($item['vare_id'], $item['variant_id'], $item['lager'])] = true;
		}
		$backlog = array_values(array_filter($backlog, function ($entry) use ($keys) {
			return !isset($keys[shopSyncQueueKey($entry['vare_id'], $entry['variant_id'], $entry['lager'])]);
		}));
		$result = shopSyncRunDocument($marked, true, 0, $maxAttempts);
		$state['delivered'] = $result['delivered'];
		if ($result['noApi']) {
			return 'no api';
		}
		if ($backlog) {
			$retried = shopSyncRunBacklog($backlog, 5, $maxAttempts);
			$state['delivered'] += $retried['delivered'];
		}
		return $result['failed'] ? 'sync errors: ' . $result['failed'] : 'OK';
	}
}

if (!function_exists('shopSyncDrainQueue')) {
	/**
	 * Tries to deliver the updates earlier requests could not.
	 *
	 * Figures are read from the database before each batch, not stored in queue markers.
	 * A marker is dropped only once the shops have taken
	 * the figure or explicitly refused it. At the attempt limit a transport failure is logged
	 * once and retained behind fresh work. Exhausted entries rotate by attempt count, so they
	 * remain recoverable without starving newly queued updates.
	 *
	 * @param int $limit        Most old backlog items to attempt after any deferred document.
	 * @param int $maxAttempts  Attempts after which an item counts as a final failure.
	 * @return int  Items delivered.
	 */
	function shopSyncDrainQueue($limit = 50, $maxAttempts = 5) {
		static $draining = false;
		// db_query.php tracks outer transaction ownership; retries must not extend its locks.
		if (!empty($GLOBALS['db_transaktion_depth']) || !shopSyncApiConfigured()) {
			return 0;
		}
		if ($draining) {
			return 0;
		}
		$draining = true;
		try {
			if (shopSyncMarkedCount() > 0) {
				shopSyncFlush($limit, $maxAttempts);
				$state = &shopSyncMarkState();
				return $state['delivered'];
			}
			$result = shopSyncRunBacklog(shopSyncQueuePending($limit, $maxAttempts), 5, $maxAttempts);
			return $result['delivered'];
		} finally {
			$draining = false;
		}
	}
}

if (!function_exists('shopSyncReportState')) {
	/**
	 * The item numbers this request could not tell the webshops about.
	 *
	 * By reference and request scoped, so the posting can collect them while it works and the
	 * page can report them once it has committed.
	 *
	 * @return array{failed: array<string, string>, queued: array<string, string>}
	 */
	function &shopSyncReportState() {
		static $state = array('failed' => array(), 'queued' => array());
		return $state;
	}
}

if (!function_exists('shopSyncNoteFailedItem')) {
	/**
	 * Records one item number that a webshop did not take.
	 *
	 * Keyed by the number itself, so an item that failed at three shops, or on both its stock
	 * and its price call, is named once.
	 *
	 * @param string $itemNo  varer.varenr, or '#<id>' when the number is not at hand.
	 * @return void
	 */
	function shopSyncNoteFailedItem($itemNo) {
		$itemNo = trim((string)$itemNo);
		if ($itemNo === '') {
			return;
		}
		$state = &shopSyncReportState();
		$state['failed'][$itemNo] = $itemNo;
	}
}

if (!function_exists('shopSyncFailedItems')) {
	/**
	 * The item numbers to name on screen, in the order they failed.
	 *
	 * @return array<int, string>
	 */
	function shopSyncFailedItems() {
		$state = &shopSyncReportState();
		return array_values($state['failed']);
	}
}

if (!function_exists('shopSyncClearFailedItems')) {
	/**
	 * Forgets the collected item numbers, so one page cannot report another page's failures.
	 *
	 * @return void
	 */
	function shopSyncClearFailedItems() {
		$state = &shopSyncReportState();
		$state['failed'] = array();
		$state['queued'] = array();
	}
}

if (!function_exists('shopSyncAlertFailedItems')) {
	/**
	 * Reports on screen what the webshops did not take, and forgets it.
	 *
	 * For the callers with a user in front of them. Called after the posting has committed, so
	 * a refused stock update cannot be mistaken for a reason the invoicing failed. The paths
	 * with no screen - the rest api, $webservice - do not call this; their failures are in the
	 * php error log and on the queue.
	 *
	 * @param int|null $sprogId  Language id for findtekst(). Null takes the page's own, which
	 *                           includes/online.php:146 sets on every page.
	 * @param string   $handler  JavaScript function to call, as shopSyncAlert() takes it.
	 * @return bool  True when something was reported.
	 */
	function shopSyncAlertFailedItems($sprogId = null, $handler = 'alert') {
		$items = shopSyncFailedItems();
		if (!$items) {
			return false;
		}
		$state = &shopSyncReportState();
		$queued = $state['queued'];
		shopSyncClearFailedItems();
		if ($sprogId === null) {
			$sprogId = isset($GLOBALS['sprog_id']) ? $GLOBALS['sprog_id'] : 0;
		}
		$refused = array_values(array_diff($items, array_values($queued)));
		$text = array();
		if ($refused) {
			$text[] = findtekst('5442|Lagertallet blev ikke opdateret i webshoppen for', $sprogId) . ': ' . implode(', ', $refused);
		}
		if ($queued) {
			$text[] = findtekst('5443|Webshopopdateringen afventer og forsøges automatisk igen ved næste lageropdatering for', $sprogId) . ': ' . implode(', ', $queued);
		}
		shopSyncOnLoad($handler, jsString(array(implode("\n", $text))));
		return true;
	}
}

if (!function_exists('shopSyncOnLoad')) {
	/**
	 * Calls $handler with a message once the page has loaded.
	 *
	 * A load listener rather than <BODY onLoad>: a browser keeps only the first onload a page
	 * declares, so a webshop warning printed after another alert (levering() warns about an
	 * estimated cost price) was never shown.
	 *
	 * @param string $handler  JavaScript function to call: alert, or fejltekst on pages that define it.
	 * @param string $jsText   The message, already a JavaScript string literal from jsString().
	 * @return void
	 */
	function shopSyncOnLoad($handler, $jsText) {
		print "<script type=\"text/javascript\">window.addEventListener('load', function () { " . $handler . "(" . $jsText . "); });</script>\n";
	}
}

if (!function_exists('shopSyncFailed')) {
	/**
	 * Tells a failed webshop synchronisation apart from one that had nothing to do.
	 *
	 * sync_shop_vare() answers 'no api' when the account has no webshop configured, 'no stock'
	 * when the item's group is not stock-managed, 'OK', or "sync errors: n". Only the last is a
	 * failure anyone should hear about, and before SST-876 every caller discarded the answer
	 * entirely - which is why Havemoebelland's stock silently stopped reaching DirekteImport.dk.
	 *
	 * @param string $result  Whatever sync_shop_vare() or lagerreguler() returned.
	 * @return bool  True when at least one shop refused the update.
	 */
	function shopSyncFailed($result) {
		return strncmp((string)$result, 'sync errors', 11) === 0;
	}
}

if (!function_exists('shopSyncAlert')) {
	/**
	 * Says on screen that a webshop would not take the new stock figure.
	 *
	 * Lives here rather than in the pages because three places need the same sentence: the
	 * goods receipt and two save paths on the product card. The text goes through jsString()
	 * because it carries item numbers, which are free text and would otherwise be able to
	 * close the script string or the script block around them.
	 *
	 * @param string $items    Item numbers to name, already joined for reading.
	 * @param int    $sprogId  Language id for findtekst().
	 * @param string $handler  JavaScript function to call - pages that define fejltekst()
	 *                         pass it, everything else gets alert().
	 * @return void
	 */
	function shopSyncAlert($items, $sprogId, $handler = 'alert') {
		shopSyncOnLoad($handler, jsString(array(
			findtekst('5442|Lagertallet blev ikke opdateret i webshoppen for', $sprogId),
			': ',
			(string)$items,
		)));
	}
}

if (!function_exists('getAvailable')) {
	function getAvailable($itemId, $stockNo)
	{
		/**
		 * Calculates the available quantity of an item and its total availability across all warehouses.
		 * It checks the stock for each part of the item and returns the available quantity in the given stock and the total available quantity across all stocks.
		 * 
		 * @param int $itemId - The ID of the item whose availability is being checked.
		 * @param string $stockNo - The warehouse number where the availability is being checked.
		 * 
		 * @return string - A pipe-separated string containing the total available quantity and the available quantity in the specified stock.
		 */

		$x = 0;
		$available = $totalAvailable = 100000;
		$qtxt = "select * from styklister where indgaar_i = '$itemId'";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$IemPart[$x] = $r['vare_id'];
			$IemQty[$x] = $r['antal'];
			$qtxt = "select gruppe from varer where id = $IemPart[$x]";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$gruppe = (int) $r2['gruppe'];
			$qtxt = "select beholdning from lagerstatus where vare_id = $IemPart[$x] and lager = '$stockNo'";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$stock = $r2['beholdning'];
			$qtxt = "select sum(beholdning) as totalstock from lagerstatus where vare_id = $IemPart[$x]";
			$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
			$totalStock = $r2['totalstock'];
			if ($stock == 0 || $total_stock == 0) {
				$qtxt = "select box8 from grupper where kodenr = '$gruppe' and art = 'VG'";
				$r2 = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$box8 = $r2['box8'];
			}
			if (!$stock && $box8)
				$available = 0;
			elseif ($stock && $IemQty[$x] && $stock / $IemQty[$x] < $available)
				$available = $stock / $IemQty[$x];
			if (!$totalStock && $box8)
				$totalAvailable = 0;
			elseif ($totalStock && $IemQty[$x] && $totalStock / $IemQty[$x] < $totalAvailable)
				$totalAvailable = $totalStock / $IemQty[$x];
			$x++;
		}
		if ($available < 0)
			$available = 0;
		$available = floor($available);
		if ($totalAvailable < 0)
			$otalAvailable = 0;
		$totalAvailable = floor($totalAvailable);
		return ($totalAvailable . "|" . $available);
	}
}

//                   --------------------------------- alert ----------------------------------
if (!function_exists('alert')) {
	function alert($msg)
	{
		echo "<script type='text/javascript'>alert('$msg');</script>";
	}
}

//                   ----------------------------- create_debtor ------------------------------
if (!function_exists('create_debtor')) {
	/**
	 * Creates a new debtor record in the 'adresser' table.
	 * This function either generates a new account number or checks if a provided one is available.
	 * It inserts the debtor's details, including company name, address, contact information, and payment terms.
	 * 
	 * @param string $kontonr - The account number for the debtor. If not provided, a new number is generated.
	 * @param string $firmanavn - The name of the debtor's company.
	 * @param string $addr1 - The first line of the debtor's address.
	 * @param string $addr2 - The second line of the debtor's address.
	 * @param string $postnr - The postal code of the debtor's location.
	 * @param string $bynavn - The city or town name of the debtor. If not provided and postal code exists, it will be fetched automatically.
	 * @param string $email - The debtor's email address.
	 * @param string $tlf - The debtor's phone number.
	 * @param string $cvrnr - The debtor's CVR (business registration) number.
	 * @param string $grp - The debtor's group or category.
	 * @param string $ean - The debtor's EAN (European Article Number).
	 * @param string $betalingsbet - The debtor's payment terms (e.g., "Net 30", "COD").
	 * @param int $betalingsdage - The number of payment days allowed for the debtor.
	 * @param string $kontakt - The name or contact information of the debtor's contact person.
	 * @param bool $headless - No page around it (the Shopify worker): a failed insert throws instead of alert() and exit.
	 * 
	 * @return int|string - The ID of the created debtor record.
	 * @throws DebtorNumberTakenException when the account number is in use (debitor/ordre.php shows its message)
	 * @throws RuntimeException when the insert fails in headless or webservice mode
	 */
	include_once(__DIR__ . '/stdFunc/createDebitor.php');
}

//                   ----------------------------- get_next_number ------------------------------
if (!function_exists('get_next_number')) {
	function get_next_number($table, $art)
	{
		/**
		 * Generates the next account number (kontonr) for a new debtor or creditor.
		 * Debtors and creditors draw from one shared sequence: every kontonr in the table
		 * is considered regardless of art, and the highest number in use plus one is
		 * returned (minimum 1000). Numbers are never reused, so a deleted account's
		 * number cannot be handed out again while historical orders and postings still
		 * carry it, and a debtor and a creditor can no longer receive the same number.
		 * Values above eight digits (EAN/GLN-like numbers stored as kontonr) are
		 * ignored so a single outlier cannot push the sequence into the billions.
		 * If the eight-digit range is already occupied at the top (an outlier stored
		 * right at the cap), the first number unused by any art is returned instead,
		 * so a usable number is always handed out and never a duplicate.
		 *
		 * @param string $table - The table name to search for existing account numbers.
		 * @param string $art - Unused; kept so existing callers keep working.
		 *
		 * @return int - The next account number.
		 */

		$kontonr = 1000;
		$brugt = array();
		$qtxt = "select kontonr from $table";
		$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			if (!is_numeric($r['kontonr'])) {
				continue;
			}
			$nr = intval($r['kontonr']);
			$brugt[$nr] = true;
			if ($nr >= $kontonr && $nr <= 99999999) {
				$kontonr = $nr + 1;
			}
		}
		if ($kontonr > 99999999) {
			$kontonr = 1000;
			while (isset($brugt[$kontonr])) {
				$kontonr++;
			}
		}
		return ($kontonr);
	}
}

if (!function_exists('get_next_order_number')) {
	/**
	 * Generates the next available order number (ordrenr) for a given 'art' (type).
	 * Uses database transactions and table locking to prevent race conditions and duplicate numbers.
	 *
	 * @param string $art - The order type ('DO', 'DK', 'KO', 'KK', 'PO', etc.)
	 * @param bool $manageTransaction False when the caller owns an active transaction.
	 *
	 * @return int - The next available order number.
	 * @throws Exception - If unable to generate unique order number after maximum attempts.
	 */
	function get_next_order_number($art = 'DO', $manageTransaction = true)
	{
		global $db_type;
		
		$max_attempts = 10;
		$attempt = 0;
		$ordrenr = null;

		// Keep the caller's order lock and pending writes in its transaction.
		if ($manageTransaction) {
			transaktion('begin');
		}
		try {
			while ($attempt < $max_attempts) {
				$attempt++;
				if($art == 'DO') {
					$art2 = "DK";
				} elseif($art == "DK") {
					$art2 = "DO";
				} elseif($art == "KO") {
					$art2 = "KK";
				}else if($art == "KK") {
					$art2 = "KO";
				} elseif($art == "PO") {
					$art2 = "PO";
				}else{
					$art2 = $art;
				}

				// Use SELECT FOR UPDATE to lock relevant rows - works on both PostgreSQL and MySQL
				// This locks the rows being read until the transaction is committed
				// Use LOCK TABLE to ensure uniqueness and prevent race conditions
				// FOR UPDATE with aggregate functions is not allowed in PostgreSQL
				db_modify("LOCK TABLE ordrer IN EXCLUSIVE MODE", __FILE__ . " linje " . __LINE__);
				

#				$qtxt = "SELECT COALESCE(MAX(ordrenr), 0) as max_ordrenr FROM ordrer WHERE art = '$art'";
				$qtxt = "SELECT COALESCE(MAX(ordrenr), 0) AS max_ordrenr ";
				$qtxt.= "FROM (SELECT ordrenr FROM ordrer WHERE art = '$art' OR art = '$art2' FOR UPDATE) t";
				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				$ordrenr = ($r['max_ordrenr'] ? (int)$r['max_ordrenr'] : 0) + 1;
				
				// Double-check that this order number doesn't exist (extra safety)
				$qtxt = "SELECT id FROM ordrer WHERE ordrenr = '$ordrenr' AND (art = '$art' OR art = '$art2')";
				$check_r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				
				if (!$check_r || !$check_r['id']) {
					if ($manageTransaction) {
						transaktion('commit');
					}
					return $ordrenr;
				} else {
					// Order number already exists (shouldn't happen with proper locking)
					// Increment and retry
					$ordrenr++;
					$rand = rand(10000, 50000)+$bruger_id*100;
					usleep($rand); // Small random delay to reduce contention
				}
			}
			
			// If we get here, we couldn't generate a unique number
			throw new Exception("Could not generate unique order number after $max_attempts attempts");
			
		} catch (Exception $e) {
			if ($manageTransaction) {
				transaktion('rollback');
			}
			throw $e;
		}
	}
}

//                   ----------------------------- get_next_invoice_number ------------------------------
if (!function_exists('get_next_invoice_number')) {
	function get_next_invoice_number($art = 'DO', $id = null)
	{
		/**
		 * Generates the next available invoice number (fakturanr) for a given 'art' (type).
		 * Uses database transactions and locking to prevent race conditions and duplicate numbers.
		 * Handles non-numeric fakturanr field by using string comparison and conversion.
		 * 
		 * @param string $art - The order type ('DO', 'DK', 'PO', etc.)
		 * @param int $id - The order ID to exclude from checks (optional)
		 * 
		 * @return int - The next available invoice number.
		 * @throws Exception - If unable to generate unique invoice number after maximum attempts.
		 */
		
		global $connection, $db, $db_type, $bruger_id;

		$debug = ($bruger_id == -1);
		$max_attempts = 10;
		$attempt = 0;
		$fakturanr = null;

		// Fix for medshop (saldi_390): fakturanr jumped from 234504 to 1423006538 by mistake.
		// Exclude the erroneous number so MAX() falls back to 234504 and continues from 234505.
		// All other databases are unaffected.
		$ekstra = "";
		if ($db == "saldi_390") {
			$ekstra = " AND CAST(fakturanr AS INTEGER) < 1423006538";
		}
		if($db == "saldi_1004"){
			$ekstra = " AND CAST(fakturanr AS INTEGER) < 9873561";
		}

		if($art == 'DO') {
			$art2 = "DK";
		} elseif($art == "DK") {
			$art2 = "DO";
		} elseif($art == "KO") {
			$art2 = "KK";
		}else if($art == "KK") {
			$art2 = "KO";
		} elseif($art == "PO") {
			$art2 = "PO";
		}else{
			$art2 = $art;
		}

		if ($debug) echo "<pre>get_next_invoice_number(art=$art, id=$id) db=$db art2=$art2 ekstra=$ekstra</pre>";

		$useOwnTransaction = true;
		if (!in_array(strtolower($db_type), array('mysql', 'mysqli')) && function_exists('pg_transaction_status')) {
			$useOwnTransaction = (pg_transaction_status($connection) == PGSQL_TRANSACTION_IDLE);
		}
		$savepoint = 'get_next_invoice_number';

		try {
			while ($attempt < $max_attempts) {
				$attempt++;
				if ($debug) echo "<pre>  Attempt $attempt/$max_attempts</pre>";

				// Start a fresh transaction unless the caller already controls one.
				if ($useOwnTransaction) transaktion('begin');
				else transaktion("SAVEPOINT $savepoint");

				// Lock the ordrer table to prevent concurrent access
				global $connection;
				$lock_result = @pg_query($connection, "LOCK TABLE ordrer IN EXCLUSIVE MODE");
				if (!$lock_result) {
					$err = pg_last_error($connection);
					if ($debug) echo "<pre>  LOCK failed: $err — rollback and retry</pre>";
					if ($useOwnTransaction) transaktion('rollback');
					else {
						transaktion("ROLLBACK TO SAVEPOINT $savepoint");
						transaktion("RELEASE SAVEPOINT $savepoint");
					}
					usleep(rand(50000, 200000));
					continue;
				}
				if ($debug) echo "<pre>  LOCK acquired</pre>";

				// Get the maximum invoice number for the given art type
				$qtxt = "SELECT MAX(CAST(fakturanr AS INTEGER)) as max_fakturanr FROM ordrer WHERE (art = '$art' OR art = '$art2') AND fakturanr != '' AND fakturanr IS NOT NULL AND fakturanr ~ '^[0-9]+$'$ekstra";
				if ($id) {
					$qtxt .= " AND id != '$id'";
				}

				$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));
				if (!$r) {
					$err = pg_last_error($connection);
					if ($debug) echo "<pre>  SELECT MAX failed: $err — rollback and retry</pre>";
					if ($useOwnTransaction) transaktion('rollback');
					else {
						transaktion("ROLLBACK TO SAVEPOINT $savepoint");
						transaktion("RELEASE SAVEPOINT $savepoint");
					}
					usleep(rand(50000, 200000));
					continue;
				}
				$fakturanr = ($r['max_fakturanr'] ? (int)$r['max_fakturanr'] : 0) + 1;
				if ($debug) echo "<pre>  MAX fakturanr=" . ($r['max_fakturanr'] ?? 'NULL') . " => next=$fakturanr</pre>";

				// Check minimum invoice number from settings
				$r = db_fetch_array(db_select("SELECT box1 FROM grupper WHERE art = 'RB' AND kodenr='1'", __FILE__ . " linje " . __LINE__));
				if ($r && $fakturanr < (int)$r['box1']) {
					if ($debug) echo "<pre>  Min fakturanr from settings: " . $r['box1'] . " (was $fakturanr)</pre>";
					$fakturanr = (int)$r['box1'];
				}
				if ($fakturanr < 1) {
					$fakturanr = 1;
				}

				// Double-check that this invoice number doesn't exist (extra safety)
				$qtxt = "SELECT id FROM ordrer WHERE (art = '$art' OR art = '$art2') AND fakturanr = '$fakturanr'";
				if ($id) {
					$qtxt .= " AND id != '$id'";
				}
				$check_r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__));

				if (!$check_r || !$check_r['id']) {
					// If order ID is provided, set the fakturanr on the order NOW while table is locked
					if ($id) {
						db_modify("UPDATE ordrer SET fakturanr='$fakturanr' WHERE id='$id'", __FILE__ . " linje " . __LINE__);
					}

					// Invoice number is unique; commit only if we started the transaction.
					if ($useOwnTransaction) transaktion('commit');
					else transaktion("RELEASE SAVEPOINT $savepoint");
					if ($debug) echo "<pre>  OK — returning fakturanr=$fakturanr (attempt $attempt)</pre>";
					return $fakturanr;
				} else {
					if ($debug) echo "<pre>  Duplicate! fakturanr=$fakturanr already on order id=" . $check_r['id'] . " — rollback and retry</pre>";
					if ($useOwnTransaction) transaktion('rollback');
					else {
						transaktion("ROLLBACK TO SAVEPOINT $savepoint");
						transaktion("RELEASE SAVEPOINT $savepoint");
					}
					usleep(rand(10000, 50000));
				}
			}

			// If we get here, we couldn't generate a unique number
			if ($debug) echo "<pre>  FAILED after $max_attempts attempts</pre>";
			throw new Exception("Could not generate unique invoice number after $max_attempts attempts");

		} catch (Exception $e) {
			if ($useOwnTransaction) transaktion('rollback');
			else {
				transaktion("ROLLBACK TO SAVEPOINT $savepoint");
				transaktion("RELEASE SAVEPOINT $savepoint");
			}
			if ($debug) echo "<pre>  EXCEPTION: " . $e->getMessage() . "</pre>";
			throw $e;
		}
	}
}


if (!function_exists('barcode')) {
	function barcode($stregkode)
	{
		global $db;
		$stregkoder = explode(";", $stregkode);
		$svg_path = NULL;

		$dan_kode = 1;
		if (strpos($stregkoder[0], 'æ')) $dan_kode = 0;
		if (strpos($stregkoder[0], 'Æ')) $dan_kode = 0;
		if (strpos($stregkoder[0], 'ø')) $dan_kode = 0;
		if (strpos($stregkoder[0], 'Ø')) $dan_kode = 0;
		if (strpos($stregkoder[0], 'å')) $dan_kode = 0;
		if (strpos($stregkoder[0], 'Å')) $dan_kode = 0;
		if (strpos($stregkoder[0], ' ')) $dan_kode = 0;

		if ($dan_kode && $stregkoder[0] !== '') {
			$ean13 = false;
			if (ctype_digit($stregkoder[0]) && strlen($stregkoder[0]) == 13) {
				$a = substr($stregkoder[0], 11, 1) + substr($stregkoder[0], 9, 1) + substr($stregkoder[0], 7, 1) + substr($stregkoder[0], 5, 1) + substr($stregkoder[0], 3, 1) + substr($stregkoder[0], 1, 1);
				$a *= 3;
				$a += substr($stregkoder[0], 10, 1) + substr($stregkoder[0], 8, 1) + substr($stregkoder[0], 6, 1) + substr($stregkoder[0], 4, 1) + substr($stregkoder[0], 2, 1) + substr($stregkoder[0], 0, 1);
				$b = 0;
				while (!is_int(($a + $b) / 10)) $b++;
				$ean13 = ($b == substr($stregkoder[0], 12, 1));
			}

			require_once(__DIR__ . '/barcode.php');
			$generator = new barcode_generator();
			$symbology = $ean13 ? 'ean13' : 'code128';
			$svg_content = $generator->render_svg($symbology, $stregkoder[0], [
				'w'  => 285,
				'h'  => 32,
				'p'  => 2,
				'ph' => 0,
				'th' => 0,
				'ts' => 0,
				'bc' => '',
				// 20261007 MJ SST-830 Fill the box the template gives the image, the way the
				// PNG this replaced did. Label templates set both width and height on $img
				// (Standard 80% x 2.15em, A4-Mit-salg 90% x 5mm, TD-4410 50mm x 5mm), and the
				// SVG default keeps the 9:1 proportions, so the code came out about half as
				// tall. Code 128 and EAN-13 encode data in relative bar widths and every bar
				// scales by the same factor, so stretching does not affect scanning.
				'par' => 'none',
			]);
			$svg_path = "../temp/$db/$stregkoder[0].svg";
			if (file_put_contents($svg_path, $svg_content) === false) {
				$svg_path = NULL;
			}
		}

		return $svg_path;
	}
}

// Acts like the ordinary trim but also take the character Non-Breaking Space U+00A0
// Inspiration to enhance the function:
//   https://en.wikipedia.org/wiki/Whitespace_character#Unicode
if (!function_exists('trim_utf8')) {
	function trim_utf8($textstring, $htmlentity = '&nbsp;', $showiteration = FALSE)
	{
		/**
		 * Recursively trims a specified HTML entity (default `&nbsp;`) from both ends of a UTF-8 encoded string.
		 *
		 * - This function is useful for cleaning up strings that may have leading or trailing non-visible characters 
		 *   (like non-breaking spaces) which are commonly represented as HTML entities.
		 * - The function operates recursively to ensure all instances of the specified entity are removed.
		 *
		 * @param string $textstring - The input string to trim.
		 * @param string $htmlentity - The HTML entity to trim from the string (default is `&nbsp;`).
		 * @param bool   $showiteration - If set to `TRUE`, the function will output the string at each iteration 
		 *                                to help with debugging (default is `FALSE`).
		 * 
		 * @return string - The trimmed string.
		 */

		if ($showiteration)
			echo "&gt;<span style='background:#000;color:#9ff'>" . $textstring . "</span>&lt;<br />\n";
		$trimstring = $textstring;

		$nbsphtml = html_entity_decode($htmlentity, ENT_HTML401, 'UTF-8');

		if (substr($trimstring, 0, strlen($nbsphtml)) === $nbsphtml)
			$trimstring = substr($trimstring, strlen($nbsphtml));
		$chrlen = strlen($nbsphtml);
		$restlen = strlen($trimstring) - $chrlen;
		$chrlen = (-1) * $chrlen;
		if (substr($trimstring, $chrlen) === $nbsphtml)
			$trimstring = substr($trimstring, 0, $restlen);

		$trimstring = trim($trimstring);

		if ($trimstring === $textstring) {
			return $textstring;
		} else {
			return trim_utf8($trimstring, $htmlentity, $showiteration);
		}
	}
}

if (!function_exists('activeLanguage')) { //20210225
	#function activeLanguage($LangID=(true || false)){
	#function activeLanguage($LangID=true || false){
	function activeLanguage($LangID = true)
	{ #20210915
		/**
		 * Retrieves and sets the active language for the user.
		 *
		 * - The function checks the user's language setting in the `brugere` table.
		 * - If no language is set, it defaults to Danish.
		 * - It stores the active language in the `brugere` table and the `settings` table if necessary.
		 *
		 * @param bool $LangID - If `true`, returns the name of the active language; if `false`, returns the language ID.
		 * @return string|int - Returns the active language name or ID based on the value of `$LangID`.
		 */

		global $bruger_id;
		global $brugernavn;
		$active_language_id = $activeLanguage = $user_id = null;
		$user_id = abs($bruger_id); #20210517

		if ($bruger_id < 0) {
			$qtxt = "select sprog_id from brugere WHERE id = '$user_id'"; #20210505
		} else {
			$qtxt = "select sprog_id from brugere WHERE id = '$bruger_id'";
		}
		###### 20210427
		if ($r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
			if ($r['sprog_id'] !== null) {
				$active_language_id = $r['sprog_id'];
				$q = db_fetch_array(db_select("select id, var_name from settings where id = '$active_language_id'", __FILE__ . " linje " . __LINE__)); #20210506
				#$active_language_id= $q['id'];
				$activeLanguage = $q['var_name'];

			} elseif ($q = db_fetch_array(db_select("select id, var_name from settings where var_value = 'Danish'", __FILE__ . " linje " . __LINE__))) {
				$active_language_id = $q['id'];
				$activeLanguage = $q['var_name'];
			} else {
				db_modify("insert into settings (var_name,  var_grp , var_value , var_description, user_id)values('Danish','localization','Danish','Danish language', 0)", __FILE__ . " linje " . __LINE__);
				$q = db_fetch_array(db_select("select id, var_name from settings where var_value = 'Danish'", __FILE__ . " linje " . __LINE__));
				$active_language_id = $q['id'];
				$activeLanguage = $q['var_name'];

				if ($bruger_id < 0) {
					db_modify("update brugere set sprog_id = '$active_language_id' where id ='$user_id'", __FILE__ . " linje " . __LINE__); #20210505
				} else {
					db_modify("update brugere set sprog_id = '$active_language_id' where id ='$bruger_id'", __FILE__ . " linje " . __LINE__);
				}
			}

		} elseif ($q = db_fetch_array(db_select("select id, var_name from settings where var_value = 'Danish'", __FILE__ . " linje " . __LINE__))) { //20210501
			$active_language_id = $q['id'];
			$activeLanguage = $q['var_name'];
		} else {
			db_modify("insert into settings (var_name,  var_grp , var_value , var_description, user_id)values('Danish','localization','Danish','Danish language', 0)", __FILE__ . " linje " . __LINE__);
			$q = db_fetch_array(db_select("select id, var_name from settings where var_value = 'Danish'", __FILE__ . " linje " . __LINE__));
			$active_language_id = $q['id'];
			$activeLanguage = $q['var_name'];

			if ($bruger_id < 0) {
				db_modify("update brugere set sprog_id = '$active_language_id' where id ='$user_id'", __FILE__ . " linje " . __LINE__); #20210505
			} else {
				db_modify("update brugere set sprog_id = '$active_language_id' where id ='$bruger_id'", __FILE__ . " linje " . __LINE__);
			}
		}


		if ($LangID == true) {
			return $activeLanguage;
		} else {
			return $active_language_id;
		}
		#################
	}
}

if (!function_exists('csv_to_array')) { // 20210302
	function csv_to_array($filename = '', $delimiter = "\t")
	{
		/**
		 * Converts a CSV file to an associative array.
		 *
		 * - The first row of the CSV file is used as the header to associate with each column in the data rows.
		 * - Returns an array of associative arrays, where each array represents a row of data.
		 * - Handles cases where the number of columns in data rows matches the header.
		 *
		 * @param string $filename - The path to the CSV file to be converted.
		 * @param string $delimiter - The delimiter used in the CSV file (default is tab, `\t`).
		 *
		 * @return array|false - Returns an associative array on success or FALSE if the file can't be read.
		 */

		if (!file_exists($filename) || !is_readable($filename))
			return FALSE;

		$header = NULL;
		$data = array();
		if (($handle = fopen($filename, 'r')) !== FALSE) {
			while (($row = fgetcsv($handle, 2500, $delimiter)) !== FALSE) {
				if (!$header)
					$header = $row;
				else
					#$data[] = array_combine($header, $row);
					// $h = array_pad($row, count($header),'');
					// $data[] = array_combine($header, $h);
					if (count($row) == count($header)) { #20211009 loe corrected array_combine bug
						$data[] = array_combine($header, $row);
					}
			}
			fclose($handle);
		}
		return $data;
	}
}



if (!function_exists('engdan')) { // 20210409

	function engdan(array $g, $newLanguage)
	{
		/**
		 * Translates data based on a given language column in a multidimensional array.
		 *
		 * - Checks if the language exists in the first row of the data array.
		 * - Iterates through the data array and retrieves values from the language column.
		 * - Returns a new array with the first key being the `tekst_id` and the language column.
		 *
		 * @param array $g - The multidimensional array containing the data to be translated.
		 * @param string $newLanguage - The language column to be used for translation.
		 *
		 * @return array - Returns an associative array with the first key being `tekst_id` and the selected language.
		 */

		if (array_key_exists("$newLanguage", $g[0])) {
			$columnsNames = array_keys($g[0]);
			$tekst_id = $columnsNames[0];

			for ($i = 0; $i <= count($columnsNames) - 1; $i++) {
				if ($columnsNames[$i] == "$newLanguage")
					$languageColumn = $columnsNames[$i];
			}

			foreach ($g as $data) {
				// {
				// #$temp[$data[1]] = $data["$languageColumn"];
				// #if($data["$languageColumn"]) $lang3 = $data["$languageColumn"];
				// $temp[$data[1]] = $data["$languageColumn"] ?? "-"; #
				// #$temp[$data[1]] = $lang3; #
				// }
				if ($data[1]) {
					$temp[$data[1]] = $data["$languageColumn"];
					#$temp[$data[1]] = $data["$languageColumn"] ?? "-"; #
					#$temp[$data[1]] = $lang3; #
				}
			}
			$arr1 = array($tekst_id => $languageColumn);
			$newarr = $arr1 + $temp;
			return $newarr;
		}
	}
}

if (!function_exists('get_ip')) { #20210830
	function get_ip()
	{
		/**
		 * Retrieves the user's IP address from various headers.
		 *
		 * - First checks the `HTTP_CLIENT_IP` header for the IP address.
		 * - If not found, checks the `HTTP_X_FORWARDED_FOR` header (for proxy servers).
		 * - If neither is found, it falls back to the `REMOTE_ADDR` server variable.
		 *
		 * @return string - The user's IP address.
		 */

		$ip_address = if_isset($_SERVER,NULL,'REMOTE_ADDR');
		$proxy_ip = if_isset($_SERVER,NULL,'HTTP_X_FORWARDED_FOR');
		$client_ip = if_isset($_SERVER,NULL,'HTTP_CLIENT_IP');

		if ($client_ip) {
			$ip = $client_ip;
		} elseif ($proxy_ip) {
			$ip = $proxy_ip;
		} else {
			$ip = $ip_address;
		}
		return $ip;

	}
}

if (!function_exists('restore_user_ip')) { #20210831 + 20210909
	function restore_user_ip($user_ip, $ret_id)
	{
		/**
		 * Restores a user's IP address by removing it from the restricted list.
		 *
		 * - Checks if the provided IP address is restricted for the user.
		 * - If the IP is found in the `restricted_users` table, it removes the restriction.
		 *
		 * @param $user_ip - The IP address to restore (remove restriction).
		 * @param $ret_id - The user ID associated with the IP address.
		 *
		 * @return void
		 */

		$query = db_select("select ip_values from restricted_users where ip_values = '$user_ip' and user_id = '$ret_id' ", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			db_modify("delete from restricted_users where user_id = '$ret_id' and ip_values = '$user_ip'", __FILE__ . " linje " . __LINE__);
		}
	}
}

if (!function_exists('authenticate_user_ip')) { #20210901 
	function authenticate_user_ip($user_ip)
	{
		/**
		 * Checks if a user's IP address is restricted.
		 *
		 * - Compares the provided user IP address with the stored restricted IP addresses in the `restricted_users` table.
		 * - Verifies if the IP address matches the current user's ID.
		 *
		 * @param $user_ip - The IP address to check.
		 *
		 * @return bool - Returns `true` if the IP address is restricted for the user, `false` otherwise.
		 */

		global $bruger_id;

		$query = db_select("select ip_values from restricted_users where ip_values = '$user_ip' and user_id = '$bruger_id' ", __FILE__ . " linje " . __LINE__);
		if ($row = db_fetch_array($query)) {
			return true;
		} else {
			return false;
		}
	}
}

if (!function_exists('input_ip')) { #20210908
	function input_ip($ip, $ret_id)
	{
		/**
		 * Logs a user's IP address in the database if it does not already exist.
		 *
		 * - Checks whether the provided IP address already exists in the `users_ip` table.
		 * - If the IP address is not found, it inserts a new record with the current timestamp.
		 *
		 * @param $ip - The IP address to log.
		 * @param $ret_id - The ID of the user associated with the IP address.
		 *
		 * @return void
		 */
		#global $ret_id;	
		$d = new DateTime('NOW');
		$created_ip_date = $d->format('c'); // ISO8601 formated datetime
		$query = db_select("select * from users_ip where ip_values = '$ip' ", __FILE__ . " linje " . __LINE__);
		if (!$row = db_fetch_array($query)) {
			$qtxt = "insert into users_ip (user_id,ip_values,ip_logged_date) values ('$ret_id', '$ip','$created_ip_date')";
			db_modify($qtxt, __FILE__ . " linje " . __LINE__);
		}
	}
}

if (!function_exists('revenue_hidden_by_rights')) {
	/**
	 * Whether a user's rights keep turnover from them.
	 *
	 * The Indstillinger right (module 1, the same test index/menu.php uses for that menu) is what decides
	 * who may see turnover, so a login without it counts as an ordinary user.
	 *
	 * @param string $user_rights Rights string from the brugere table.
	 * @return bool
	 */
	function revenue_hidden_by_rights($user_rights) {
		return substr((string) $user_rights, 1, 1) != '1';
	}
}

if (!function_exists('hide_revenue')) {
	/**
	 * Whether turnover must be kept from the user being rendered for.
	 *
	 * The system-wide setting decides whether turnover is hidden at all; the Indstillinger right decides who
	 * that applies to, so the admin who sets it still sees the figures. Nothing is derived per user in the
	 * database, and the rights themselves are never changed by this.
	 *
	 * @param string|null $user_rights Optional rights string; the session's rights are used by default.
	 * @return bool
	 */
	function hide_revenue($user_rights = NULL) {
		global $rettigheder;
		if (get_settings_value('hideRevenue', 'finans', 'off') !== 'on') {
			return false;
		}
		if ($user_rights === NULL) {
			$user_rights = $rettigheder;
		}
		return revenue_hidden_by_rights($user_rights);
	}
}

if(!function_exists('get_settings_value')){
	/**
	 * Retrieves a settings value from the database or returns a default value if the setting does not exist.
	 *
	 * - Searches for a specific setting based on its name, group, and optional user or POS ID.
	 * - If the setting is found, its value is returned.
	 * - If the setting is not found, a default value is returned.
	 *
	 * @param string $var_name - The name of the variable to retrieve.
	 * @param string $var_grp - The group/category of the variable.
	 * @param mixed $default - The default value to return if the setting is not found.
	 * @param string|null $user - (Optional) The user ID associated with the variable.
	 * @param string|null $kasse - (Optional) The POS ID associated with the variable.
	 *
	 * @return mixed - The value of the setting if found, otherwise the default value.
	 */
	function get_settings_value($var_name, $var_grp, $default, $user=NULL, $kasse=NULL, $global = false) {

		// 20260929 Sawaneh Settings redesign §7.2: keys that are read but not yet in the registry are noted.
		if (function_exists('settings_registry_note')) settings_registry_note($var_grp, $var_name);

		$qtxt = "SELECT var_value FROM settings WHERE var_name='$var_name' AND var_grp = '$var_grp'";

		if ($user !== NULL) $qtxt = $qtxt." AND user_id=$user";
		if ($kasse !== NULL) $qtxt = $qtxt." AND pos_id=$kasse";

		$r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__, $global));
		if ($r) {
			return $r[0];
		} else {
			return $default;
		}
	}
}

if(!function_exists('check_and_sanitize_input')){
	function check_and_sanitize_input($input_name, $message, $nonce) {

		/**
		 * Checks the input length and sanitizes it.
		 *
		 * - If the input exceeds 80 characters, it sanitizes the message and shows an alert.
		 * - If the input is valid, it returns the sanitized input.
		 * - If the input is not found, it returns null.
		 *
		 * @param string $input_name - The name of the input field to check.
		 * @param string $message - The message to display in case of invalid input.
		 * @param string $nonce - The nonce value to use in the scripts for security.
		 *
		 * @return string|null - The sanitized input if valid, or null if not found.
		 */

		if (isset($_POST[$input_name])) { 
			if (mb_strlen($_POST[$input_name], 'UTF-8') > 80) { 
				
				$sanitized_message = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
				
				echo "<script nonce='{$nonce}'>alert('$sanitized_message');</script>";
			
				echo "<script nonce='{$nonce}'>window.location.href = 'index.php';</script>";
				exit; 
			}
			
			return htmlspecialchars($_POST[$input_name], ENT_QUOTES, 'UTF-8');
		}
		
		return null;
	}
}

if (!function_exists('is_input_too_long')) {
	/**
	 * Check whether a form value is longer than the allowed number of characters.
	 *
	 * Length is counted in characters (mb_strlen), not bytes, so æøå count as one position each,
	 * which is also how Postgres measures varchar(n).
	 *
	 * Used wherever a username or account name is inserted or updated: the login form
	 * (index/login.php, sanitize_input) rejects usernames longer than 80 characters and account
	 * names longer than 60 (varchar(60) on regnskab.regnskab), so a login created or renamed
	 * beyond those limits could never be used.
	 *
	 * @param string|null $input          The value as entered, trimmed but before db_escape_string().
	 * @param int         $allowed_length Maximum length in characters. Default 80 (username);
	 *                                    pass 60 for an account name (regnskab).
	 *
	 * @return bool True if $input is longer than $allowed_length.
	 */
	function is_input_too_long($input, $allowed_length = 80) {
		return mb_strlen((string)$input, 'UTF-8') > $allowed_length;
	}
}

if(!function_exists('update_settings_value')){
        function update_settings_value($var_name, $var_grp, $var_value, $var_description, $user=NULL, $posid=NULL, $global = false) {
                // 20261031 CL/ASR Name, group, value and description go into the SQL as given, as on master: the caller
                // escapes them (db_escape_string()). User and till ids are cast here.
                if ($user !== NULL) $user = (int) $user;
                if ($posid !== NULL) $posid = (int) $posid;
		/**
		 * Updates or inserts a settings value in the database.
		 *
		 * - If the setting already exists, its value is updated.
		 * - If the setting does not exist, a new row is created.
		 *
		 * @param string $var_name - The name of the variable being updated/inserted.
		 * @param string $var_grp - The group/category of the variable.
		 * @param string $var_value - The value to be stored for the variable.
		 * @param string $var_description - A description of the variable.
		 * @param string|null $user - (Optional) The user ID associated with the variable.
		 * @param string|null $posid - (Optional) The POS ID associated with the variable.
		 *
		 * @return void
		 */
                # Expect a posted ID
                # NULL and 0 (and NULL and '' for the group) are the same key, as in the unique index on settings.
                $qtxt = "SELECT var_value FROM settings WHERE var_name='$var_name' AND coalesce(var_grp, '') = '$var_grp'";
                if ($user !== NULL)  $qtxt .= " AND coalesce(user_id, 0)=$user";
				if ($posid !== NULL) $qtxt .= " AND coalesce(pos_id, 0)=$posid";
                $r = db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__, $global));
				
                # If the row already exsists
                if ($r) {
                        $qtxt = "UPDATE settings SET var_value='$var_value' WHERE var_name='$var_name' AND coalesce(var_grp, '') = '$var_grp'";
                        if ($user !== NULL)  $qtxt .= " AND coalesce(user_id, 0)=$user";
                        if ($posid !== NULL) $qtxt .= " AND coalesce(pos_id, 0)=$posid";
                        db_modify($qtxt, __FILE__ . " linje " . __LINE__, $global);
                # If the row needs to be created in the database
                } else {
                        $qtxt = "INSERT INTO settings(var_name, var_grp, var_value, var_description";
                        if ($user !== NULL)  $qtxt .= ", user_id";
                        if ($posid !== NULL) $qtxt .= ", pos_id";

                        $qtxt .= ") VALUES ('$var_name', '$var_grp', '$var_value', '$var_description'";
                        if ($user !== NULL)  $qtxt .= ", $user";
                        if ($posid !== NULL) $qtxt .= ", $posid";
                        $qtxt = $qtxt.")";
                        # Two requests saving the same new key at once: the second is dropped instead of failing.
                        global $db_type;
                        if ($db_type != 'mysql' && $db_type != 'mysqli') $qtxt .= " ON CONFLICT DO NOTHING";

                        db_modify($qtxt, __FILE__ . " linje " . __LINE__, $global);
                }
        }
}

if (!function_exists('clean_phone_number')) { 
	function clean_phone_number($phoneNumber, $countryCode = "45") {
		/**
		 * Cleans and formats a phone number for use in the messaging system.
		 *
		 * - Removes spaces, plus signs, and any non-numeric characters.
		 * - Ensures the phone number includes the correct country code.
		 *
		 * @param string $phoneNumber - The raw phone number to be cleaned.
		 * @param string $countryCode - The country code to prepend if missing (default is "45" for Denmark).
		 *
		 * @return string - The cleaned phone number, ready for use.
		 */

		$cleanedNumber = preg_replace('/[^\d]/', '', $phoneNumber);
		if (strpos($cleanedNumber, $countryCode) !== 0) {
			$cleanedNumber = $countryCode . $cleanedNumber;
		}
		
		return $cleanedNumber;
	}
}

if (!function_exists('send_sms')) { 
	function send_sms($from, $to, $message)
	{
		/**
		* Sends a message to a phone number, automatically updates the db message counter
		*
		* @param string $from - The text that will appear as the sender for the message
		* @param string $to - Where the message gets sent to, automatically gets clearned
		* @param string $message - The message to send, the longer the messaee the more the cost increases
		*
		* @return bool - If the system was able to send the message or not
		*/

		global $s_id;

		$to = clean_phone_number($to);

		// Validate 'message'
		if (!is_string($message) || strlen($message) > 1530) {
			throw new InvalidArgumentException("Invalid 'message' parameter. Must be a string up to 1530 characters.");
		}

		// Validate 'from'
		if (!is_string($from) || (!ctype_alnum($from) && !ctype_digit($from)) || strlen($from) > 15 || (ctype_alpha($from) && strlen($from) > 11)) {
			throw new InvalidArgumentException("Invalid 'from' parameter. Must be numeric (max 15 chars) or alphanumeric (max 11 chars).");
		}

		// The key is a master setting and the counter is in the master table regnskab: both are read through the master
		// connection (the $global flag), so the ledger's connection stays as it is. includes/online.php is not included
		// here: in this function it has none of the page's permission declarations, and the login page calls this.
		$apikey = get_settings_value("apikey", "cpsms", NULL, NULL, NULL, true);

		# Alert the user if it is unable to send if misconfigured
		if ($apikey == NULL) {
			echo "<script>alert('SMS network not setup on this server, please contact your system administrator with the following information:\\n\\nGlobal settings: \\\"var_name\\\": \\\"apikey\\\", \\\"var_grp\\\": \\\"cpsms\\\"');</script>";
			return false;
		}

		# Submit request to cpsms
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, "https://api.cpsms.dk/v2/send");
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, [
			"Authorization: Basic $apikey",
			"Content-Type: application/json"
		]);
		$data = [
			"to" => $to,
			"message" => $message,
			"from" => $from
		];
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		$response = curl_exec($ch);

		// Check for errors
		if (curl_errno($ch)) {
			echo 'Error:' . curl_error($ch);
		} else {
			$responseData = json_decode($response, true);

			// Extract the cost
			if (isset($responseData['success'][0]['cost'])) {
				$cost = $responseData['success'][0]['cost'];
				$regnskab = db_escape_string((string) $GLOBALS['db']);

				# Update the value for the client of how manu sms they send
				$r=db_fetch_array(db_select("select coalesce(sms, 0) as sms from regnskab where db='$regnskab'",__FILE__ . " linje " . __LINE__, true));
				if ($r["sms"] == 0) {
					echo "<script>alert('Dette er den første SMS der afsendes fra Saldi i dit regnskab. Bemærk venligst at såfremt du overstiger en grænse på 10 afstente sms'ser, vil du modregnes 0,89 kr. pr. sms på din næste faktura.');</script>";
				}
				$sms = $r["sms"] + $cost;

				db_modify("update regnskab set sms = $sms where db='$regnskab'",__FILE__ . " linje " . __LINE__, true);
				return true;
			} else {
				return false;
			}
		}

		curl_close($ch);
	}
}

if (!function_exists('check_permissions')) {
	/**
	 * True when the user can at least read one of the old rights positions ('1' write, '2' read).
	 * One shared copy for the menu, the dashboard and the fiscal-year page (roles spec §4.4).
	 */
	function check_permissions($permarr)
	{
		global $rettigheder;
		foreach ((array) $permarr as $pos) {
			if (substr((string) $rettigheder, (int) $pos, 1) >= '1') {
				return true;
			}
		}
		return false;
	}
}

if (!function_exists('send_email')) { 
	function send_email($to, $subject, $message)
	{
		/**
		* Sends an email to a recipient
		*
		* @param string $to - The email address of the recipient
		* @param string $subject - The subject of the email
		* @param string $message - The message to send
		*
		* @return bool - If the system was able to send the email or not
		*/

		$headers = "From: Saldi <info@saldi.dk>\r\n";
		$headers .= "Reply-To: info@saldi.dk\r\n";
		$headers .= "MIME-Version: 1.0\r\n";
		$headers .= "Content-Type: text/html; charset=UTF-8\r\n";

		// Sent once (it went out twice), and a failure is the caller's to show: the only caller, the two-factor
		// step of index/login.php, has its own message on its own page.
		return mail($to, mb_encode_mimeheader((string) $subject, 'UTF-8', 'B', "\r\n"), $message, $headers) === true;
	}
}

if (!function_exists('brightenColor')) {
    /**
     * Brightens a hex color by a given amount.
     * @param string $color The hex color code (e.g., '#ff0000').
     * @param float $amount The amount to brighten (0 to 1).
     * @return string The brightened hex color code.
     */
    function brightenColor($color, $amount = 0.2) {
        // Remove # if present
        $color = ltrim($color, '#');
        
        // Convert hex to RGB
        $r = hexdec(substr($color, 0, 2));
        $g = hexdec(substr($color, 2, 2));
        $b = hexdec(substr($color, 4, 2));
        
        // Brighten each component
        $r = min(255, $r + ($amount * (255 - $r)));
        $g = min(255, $g + ($amount * (255 - $g)));
        $b = min(255, $b + ($amount * (255 - $b)));
        
        // Convert back to hex
        return '#' . sprintf('%02x%02x%02x', round($r), round($g), round($b));
    }
}

if (!function_exists('darkenColor')) {
    /**
     * Darkens a hex color by a given amount.
     * @param string $color The hex color code (e.g., '#ff0000').
     * @param float $amount The amount to darken (0 to 1).
     * @return string The darkened hex color code.
     */
    function darkenColor($color, $amount = 0.2) {
        // Remove # if present
        $color = ltrim($color, '#');
        
        // Convert hex to RGB
        $r = hexdec(substr($color, 0, 2));
        $g = hexdec(substr($color, 2, 2));
        $b = hexdec(substr($color, 4, 2));
        
        // Darken each component
        $r = max(0, $r - ($amount * $r));
        $g = max(0, $g - ($amount * $g));
        $b = max(0, $b - ($amount * $b));
        
        // Convert back to hex
        return '#' . sprintf('%02x%02x%02x', round($r), round($g), round($b));
    }
}

if (!function_exists('moms_periode_luk_schema_status')) {
    /**
     * Independent existence check for each of the three DB objects the R5
     * periodelaasning feature installs (SD-646): the moms_periode_luk table,
     * the check_moms_periode_luk() PL/pgSQL function, and the
     * tr_check_moms_periode_luk trigger on transaktioner. Gating solely on
     * trigger existence (the original includes/betweenUpdates.php design)
     * hides a partial install - e.g. the table created but the
     * function/trigger step failing silently - from both the login-time
     * repair and finans/moms_periode.php's own queries.
     *
     * @return array{table:bool, function:bool, trigger:bool}
     */
    function moms_periode_luk_schema_status() {
        $table = (bool)db_fetch_array(db_select(
            "SELECT 1 FROM information_schema.tables WHERE table_name = 'moms_periode_luk'",
            __FILE__ . " linje " . __LINE__
        ));
        $function = (bool)db_fetch_array(db_select(
            "SELECT 1 FROM pg_proc WHERE proname = 'check_moms_periode_luk'",
            __FILE__ . " linje " . __LINE__
        ));
        $trigger = (bool)db_fetch_array(db_select(
            "SELECT 1 FROM pg_trigger WHERE tgname = 'tr_check_moms_periode_luk'",
            __FILE__ . " linje " . __LINE__
        ));
        return ['table' => $table, 'function' => $function, 'trigger' => $trigger];
    }
}

if (!function_exists('moms_periode_luk_schema_ready')) {
    /** All three moms_periode_luk objects exist, i.e. period locking is actually enforced (SD-646). */
    function moms_periode_luk_schema_ready() {
        $s = moms_periode_luk_schema_status();
        return $s['table'] && $s['function'] && $s['trigger'];
    }
}

if (!function_exists('moms_periode_luk_ensure_schema')) {
    /**
     * Create whichever of the three moms_periode_luk objects are missing, in
     * dependency order, and return the resulting status (SD-646). Safe to
     * call on every login: idempotent, and a no-op once everything exists.
     *
     * Every write here uses raw pg_query(), not db_modify(): on failure
     * db_modify() calls alert()+exit() outside webservice mode, which would
     * abort the caller's whole request over a migration hiccup. A failed
     * step here is logged instead and left for the next call to retry -
     * that retry-on-next-login is the feature's whole self-healing design.
     *
     * @return array{table:bool, function:bool, trigger:bool}
     */
    function moms_periode_luk_ensure_schema() {
        global $connection, $db;
        $status = moms_periode_luk_schema_status();

        if (!$status['table']) {
            $ok = @pg_query($connection, "CREATE TABLE IF NOT EXISTS moms_periode_luk (
                id               SERIAL PRIMARY KEY,
                kalender_aar     INTEGER NOT NULL,
                kalender_maaned  INTEGER NOT NULL CHECK (kalender_maaned BETWEEN 1 AND 12),
                status           VARCHAR(6) NOT NULL DEFAULT 'open' CHECK (status IN ('open','closed')),
                lukket_af        VARCHAR(100),
                lukket_dato      TIMESTAMP,
                aabnet_af        VARCHAR(100),
                aabnet_dato      TIMESTAMP,
                UNIQUE (kalender_aar, kalender_maaned)
            )");
            if ($ok) {
                $status['table'] = true;
            } else {
                error_log("SD-646: moms_periode_luk table creation failed for db=$db: " . pg_last_error($connection));
            }
        }

        if ($status['table'] && !$status['function']) {
            // pg_query() bruges her for at omgaa injecttjek(): PL/pgSQL-kroppen
            // indeholder semikolon uden for enkeltcitater, som injecttjek() ville
            // fejlfortolke som injection.
            $fn  = "CREATE OR REPLACE FUNCTION check_moms_periode_luk() ";
            $fn .= "RETURNS TRIGGER AS \$\$ ";
            $fn .= "BEGIN ";
            $fn .= "    IF EXISTS ( ";
            $fn .= "        SELECT 1 FROM moms_periode_luk ";
            $fn .= "        WHERE kalender_aar    = EXTRACT(YEAR  FROM NEW.transdate) ";
            $fn .= "          AND kalender_maaned = EXTRACT(MONTH FROM NEW.transdate) ";
            $fn .= "          AND status = 'closed' ";
            $fn .= "    ) THEN ";
            $fn .= "        RAISE EXCEPTION 'Perioden % er lukket for bogfoering - kontakt bogholder for at genaabne.', ";
            $fn .= "            TO_CHAR(NEW.transdate, 'MM-YYYY'); ";
            $fn .= "    END IF; ";
            $fn .= "    RETURN NEW; ";
            $fn .= "END; ";
            $fn .= "\$\$ LANGUAGE plpgsql";
            $ok = @pg_query($connection, $fn);
            if ($ok) {
                $status['function'] = true;
            } else {
                error_log("SD-646: check_moms_periode_luk() function creation failed for db=$db: " . pg_last_error($connection));
            }
        }

        if ($status['function'] && !$status['trigger']) {
            $ok = @pg_query(
                $connection,
                "CREATE TRIGGER tr_check_moms_periode_luk "
                . "BEFORE INSERT OR UPDATE ON transaktioner "
                . "FOR EACH ROW EXECUTE FUNCTION check_moms_periode_luk()"
            );
            if ($ok) {
                $status['trigger'] = true;
            } else {
                error_log("SD-646: tr_check_moms_periode_luk trigger creation failed for db=$db: " . pg_last_error($connection));
            }
        }

        return $status;
    }
}

if (!function_exists('vat_registration')) {
	/**
	 * The company's VAT registration (settings vat.registered / vat.period, var_grp 'vat', company scope): registered
	 * unless set to off; period 'month', 'quarter' or 'halfyear' (quarter by default).
	 *
	 * @return array{registered: bool, period: string}
	 */
	function vat_registration() {
		$out = array('registered' => true, 'period' => 'quarter');
		$q = db_select("select var_name, var_value from settings where var_grp = 'vat' and var_name in ('vat_registered', 'vat_period') and (user_id is null or user_id = 0) order by id", __FILE__ . " linje " . __LINE__);
		while ($r = db_fetch_array($q)) {
			$v = trim((string) $r['var_value']);
			if ($r['var_name'] === 'vat_registered') {
				$out['registered'] = ($v !== 'off');
			} else {
				$legacy = array('M' => 'month', 'K' => 'quarter', 'H' => 'halfyear');
				$v = isset($legacy[$v]) ? $legacy[$v] : $v;
				if (in_array($v, array('month', 'quarter', 'halfyear'), true)) {
					$out['period'] = $v;
				}
			}
		}
		return $out;
	}
}

if (!function_exists('vat_period_range')) {
	/**
	 * The calendar VAT period holding $date ('Y-m-d'), or with $previous the one before it.
	 *
	 * @return array{0: string, 1: string} first and last day
	 */
	function vat_period_range($period, $date, $previous = false) {
		$months = $period === 'month' ? 1 : ($period === 'halfyear' ? 6 : 3);
		$y = (int) substr($date, 0, 4);
		$m = (int) substr($date, 5, 2);
		$start = $m - (($m - 1) % $months);
		if ($previous) {
			$start -= $months;
			if ($start < 1) {
				$start += 12;
				$y--;
			}
		}
		$from = sprintf('%04d-%02d-01', $y, $start);
		return array($from, date('Y-m-t', strtotime($from . ' +' . ($months - 1) . ' months')));
	}
}
?>
