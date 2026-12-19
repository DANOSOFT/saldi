<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// ---- includes/restoreDumpCheck.php --- ver 5.1.1 --- 2026.12.15 ---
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
// 20261130 CL/MMR Created: admin/restore.php checks a PostgreSQL backup line by line before the ledger is replaced, and psql runs it restricted.
//                 Only SQL and the data of COPY ... FROM stdin blocks are accepted; a psql backslash command (other than pg_dump's own \restrict wrapper, which is dropped), a COPY of any other kind, PROGRAM, CREATE/DROP DATABASE or BEGIN ATOMIC refuses the file.
//                 restore_psql_restrict_ok() tells whether the server's psql knows \restrict, which the work file is wrapped in.
// 20261130 CL/MMR restore_write_all() writes all of a string or reports failure, so a short write stops the restore before the ledger is dropped.
// 20261130 CL/MMR Columns named program, atomic, begin and the like are accepted: PROGRAM is covered by the COPY rule, and BEGIN ATOMIC is followed the way psql 14+ does (a ; inside CREATE [OR REPLACE] FUNCTION|PROCEDURE ... BEGIN ... END refuses the file, because psql 13 would end the statement there).
// 20261130 CL/MMR A backslash inside a string, quoted name, dollar quote or comment is accepted (pg_dump writes e.g. COMMENT ... IS 'C:\Invoices'); outside them it is still a psql command and refuses the file.
//                 An odd run of backslashes right before a string's closing quote still refuses it: with E'' or standard_conforming_strings off psql would read that quote as escaped.
// 20261130 CL/MMR In a dump that declared SET standard_conforming_strings = on, a plain one-line string with an odd run of backslashes before a quote (pg_dump's 'C:\Faktura\'::text) is rewritten to the same value as E'...' with the backslashes doubled.
//                 psql and the server then end it where the check did, whatever the setting is at run time; other such strings still refuse the file.
// 20261130 CL/MMR Such a string is only rewritten when it cannot be part of a string continued over lines ('a' and 'b' separated by a newline are one value, read in the first part's mode): something other than whitespace comes before it on its line and something other than whitespace or a -- comment after it.
// 20261130 CL/MMR Such a string may also run over several lines: its lines are held back until it ends and then sent on as one piece, rewritten with its line breaks unchanged.
// 20261130 CL/MMR Every plain string of a dump that declared standard_conforming_strings on is now passed on in E'' form with its backslashes doubled, as it is read, so no lines are held back and memory stays bounded.
//                 A part that continues a string over lines gets no prefix and is read in the first part's mode, as PostgreSQL does; strings that cannot be passed on that way still refuse the file on an unclear end.
// 20261130 CL/MMR The line is checked where it is read (no copies), and with a callback the text for the work file goes out in pieces of at most 64 KiB that never split a UTF-8 character, so a very long line needs little more memory than itself.
// 20261130 CL/MMR Pieces are cut by the dump's encoding (between UTF-8 characters, or anywhere in LATIN9) and stay at most 64 KiB after doubling; unchanged lines and COPY rows go out in pieces too.
//                 restore_dump_encode() is the work file's encoding conversion, shared by admin/restore.php and the tests.
// 20261130 CL/MMR A cut in a UTF-8 dump moves back to the start of a character, so no piece exceeds 64 KiB.
//                 restore_dump_encode() converts with mb_convert_encoding() between UTF-8 and ISO-8859-15 (PostgreSQL's LATIN9) instead of the deprecated utf8_encode()/utf8_decode(), which read LATIN9 as ISO-8859-1 (a LATIN9 euro sign became ¤).
// 20261130 CL/MMR A character LATIN9 lacks becomes ? whatever mb_substitute_character() is set to (the caller's setting is put back).
//                 Only a converted dump's own SET client_encoding statement line is changed to the ledger's encoding (restore_dump_check_start()'s $clientEncoding); the same text in COPY data, strings or comments stays as it is.
// 20261130 CL/MMR That statement is found whatever spaces or tabs surround it on its line (no length limit); in a converted dump any other statement that sets or resets client_encoding refuses the file.
// 20261201 CL/MMR The LATIN9 conversion also works on a PHP without mbstring (restore_dump_latin9_map(), restore_dump_utf8_to_latin9()), with the same bytes as mbstring; the header has the company banner.
// 20261201 CL/MMR Array lookups use the shared ifset() (includes/std_func.php, loaded here when the caller has not) instead of isset() ternaries; same values.
// 20261201 CL/MMR A COPY ... FROM stdin statement that spans lines (pg_dump writes a line break inside a quoted column name as it is) opens its data block too: the statement's own text is kept from its first line and must match the same plain form as a one-line COPY when its ; is reached.
// 20261201 CL/MMR The plain COPY ... FROM stdin form is recognised by restore_dump_copy_from_stdin(), which reads the text once from left to right (a regular expression ran out of PCRE's JIT stack on a table with a few hundred quoted column names and refused a valid backup).
// 20261201 CL/MMR restore_dump_check_refuse(), restore_dump_check_statement() and restore_dump_check_end() have every @param and @return in their PHPDoc.
// 20261202 CL/MMR restore_dump_copy_from_stdin() also accepts the COPY line pg_dump writes for a table without columns («COPY name  FROM stdin;», two spaces before FROM); such a backup was refused.
// 20261207 CL/MMR restore_psql_errors_read() picks out the errors psql reported while it loaded a backup (its error output in a file), restore_psql_errors_texts() fetches the texts for them before the ledger is dropped, and restore_psql_errors_html() shows them as «gendannet med fejl» with the list instead of the success message.
//                 psql's error output is read in one go after psql has ended (at most 1 MB, «Fejlteksten er afkortet» beyond that); on the whole text the line breaks become LF and the encoding is converted once to the page's character set, then it is split into lines; each error line is listed with its white space collapsed and at most 300 characters (never bytes), at most 20 lines («... og N flere fejl» for the rest), and escaped only in the renderer. Output longer than 1 MB always gets the error page (restore_psql_errors_need_page()): its count refers to the part read, and with no error in that part the page says the import could not be checked completely. A line counts as an error only after psql's own prefix with the work file's plain name (psql loads it with -f in its folder), so a further line of a warning that starts with ERROR: is not counted, whatever the folder is called.
// 20261208 CL/MMR restore_psql_import() starts psql with proc_open() (a command list and the work folder as its folder, no shell), so no character of a path is dropped or changes the command; restore_psql_import_available() tells whether proc_open() and proc_close() are both there. The «... og N flere fejl» text says the errors are written to the server log up to 1 MB. restore_psql_import() runs psql with VERBOSITY=verbose and LC_MESSAGES=C; the work file starts with calibration messages of its own (restore_psql_calibration_sql(), a random key), from which restore_psql_errors_read() learns the session's severity words, and restore_psql_error_message() decides by that word (not by the SQLSTATE, which PL/pgSQL can set freely), so a server that writes its messages in another language is read the same way and an unknown word counts as an error. restore_dump_piece_writer() is the work file's writer for restore_dump_check_line() (formerly a closure inside restore()).
// 20261209 CL/MMR The calibration also raises DEBUG and LOG (client_min_messages debug5 for them), so a backup that shows such messages is not counted as having errors; restore_psql_run() runs the psql probes without a shell (proc_open()), so shell_exec() is not needed.
// 20261209 CL/MMR psql starts the import in the ledger's client encoding (restore_psql_import(): PGCLIENTENCODING), so the calibration messages come in that encoding whatever the environment sets; a severity word is compared with the calibrated ones as UTF-8 text, read from each encoding a backup can switch the session to (restore_psql_severity_forms(): UTF8, LATIN1, LATIN9, WIN1252), so a SET client_encoding later in the backup does not make a debug or notice message an error; a word that matches none is still an error.
// 20261215 CL/MMR In a converted dump SET NAMES, the SQL standard's form of SET client_encoding, refuses the file like any other client_encoding statement the conversion cannot follow.
// 20261215 CL/MMR A SET or RESET of a quoted setting name ("client_encoding", U&"...") refuses the file, as pg_dump never quotes one and the check could not follow what it changes.
// 20261215 CL/MMR Doubled quotes inside a string passed on in E'' form make one range to double, not one per pair, and a line's changes go out to the work file every 1024 changes (restore_dump_check_emit_ops()), so a long line with many strings or quotes needs little memory for them.
// 20261215 CL/MMR restore_psql_errors_list_html() is the part of the error page with the count and the listed lines, and RestoreImportFailure carries it to the failure message when the restore fails after psql has run, so those errors are shown there too.

if (!function_exists('ifset')) {
	include_once(__DIR__ . '/std_func.php'); // ifset(); admin/restore.php has loaded it already, the unit tests have not
}

if (!function_exists('restore_dump_check_start')) {
	/**
	 * A new check of a plain PostgreSQL dump, to pass line by line to restore_dump_check_line().
	 *
	 * @param bool $sourceUtf8 the dump is UTF-8 (pieces for the work file are then cut only between characters); false for LATIN9
	 * @param string|null $clientEncoding the ledger's encoding when the dump is converted: its SET client_encoding statement is changed to it
	 *
	 * @return array{copy: bool, mode: string, tag: string, comment: int, parens: int, words: array<int, string>, tokens: bool, ids: array<int, string>, begin: int, std: string, erw: bool, econt: int, emode: bool, utf8: bool, client: ?string, hdr: ?string, line: int, error: string}
	 */
	function restore_dump_check_start($sourceUtf8 = true, $clientEncoding = null) {
		return array(
			'client' => $clientEncoding === null ? null : (string) $clientEncoding, // the encoding a converted dump's SET client_encoding statement gets
			'utf8' => (bool) $sourceUtf8, // the dump's encoding is UTF-8 (else LATIN9, one byte per character)
			'copy' => false,   // inside the data of a COPY ... FROM stdin block
			'mode' => '',      // '' (SQL), "'" (string), '"' (quoted name), '$' (dollar quote), '/*' (comment)
			'tag' => '',       // the dollar quote's delimiter, e.g. '$$' or '$body$'
			'comment' => 0,    // depth of nested /* */ comments
			'parens' => 0,     // depth of ( ) in the current statement
			'words' => array(),// the current statement's unquoted words, upper case
			'tokens' => false, // the current statement has started
			'ids' => array(),  // psql's statement-start marks: first letter of the first four identifiers when they are CREATE, OR, REPLACE, FUNCTION or PROCEDURE
			'begin' => 0,      // psql 14+'s BEGIN ... END depth inside such a statement
			'std' => '',       // 'on' once the dump has SET standard_conforming_strings = on (and nothing else), 'other' after any other value
			'erw' => false,    // the open single-quoted string is passed on in E'' form, its backslashes doubled
			'econt' => 0,      // after a string closed: 1 only whitespace (and a -- comment) since, 2 also a line break: a quote now continues it
			'emode' => false,  // the string that closed was passed on in E'' form, so a part continuing it is read that way too
			'hdr' => null,    // the text of a statement that started with COPY at a line start, while it spans lines ('' once it is too long to be a COPY header)
			'line' => 0,
			'error' => '',
		);
	}
}

if (!function_exists('restore_dump_copy_from_stdin')) {
	/**
	 * Whether $text is exactly the plain statement pg_dump writes before COPY data: COPY name[.name] [(name, name, ...)] FROM stdin;
	 * (for a table without columns pg_dump writes two spaces before FROM, which is accepted too) followed only by spaces or tabs
	 * and the line break. A name is unquoted ([A-Za-z_ or a byte from 0x80][A-Za-z0-9_$ or 0x80+]*)
	 * or quoted ("..." with "" for a quote inside; it may hold a line break). Key words in any case. Read once from left to right,
	 * so its cost grows with the length of the text and there is no limit on the number of columns.
	 *
	 * @param string $text one line, or the lines of a statement that spans lines
	 * @return bool
	 */
	function restore_dump_copy_from_stdin($text) {
		static $nameChars = null; // the bytes after the first one of an unquoted name
		if ($nameChars === null) $nameChars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_$' . implode('', array_map('chr', range(0x80, 0xff)));
		$text = (string) $text;
		$len = strlen($text);
		if (strncasecmp($text, 'COPY ', 5) !== 0) return false;
		$i = 5;
		$name = function () use ($text, $len, $nameChars, &$i) {
			if ($i < $len && $text[$i] === '"') {
				$j = $i + 1;
				while (true) {
					$j += strcspn($text, '"', $j);
					if ($j >= $len) return false;
					if ($j + 1 < $len && $text[$j + 1] === '"') {
						$j += 2; // "" inside the name
						continue;
					}
					break;
				}
				if ($j === $i + 1) return false; // "" alone is not a name
				$i = $j + 1;
				return true;
			}
			if ($i >= $len || !preg_match('/[A-Za-z_\x80-\xff]/', $text[$i])) return false;
			$i += 1 + strspn($text, $nameChars, $i + 1);
			return true;
		};
		if (!$name()) return false;
		if ($i < $len && $text[$i] === '.') {
			$i++;
			if (!$name()) return false;
		}
		if (substr($text, $i, 2) === ' (') {
			$i += 2;
			if (!$name()) return false;
			while (substr($text, $i, 2) === ', ') {
				$i += 2;
				if (!$name()) return false;
			}
			if ($i >= $len || $text[$i] !== ')') return false;
			$i++;
		} elseif (substr($text, $i, 2) === '  ') {
			$i++; // a table without columns: pg_dump writes its empty column list as a second space ("COPY name  FROM stdin;")
		}
		if (strncasecmp(substr($text, $i, 12), ' FROM stdin;', 12) !== 0) return false;
		$i += 12;
		$i += strspn($text, " \t", $i);
		$rest = substr($text, $i);
		return $rest === '' || $rest === "\n" || $rest === "\r" || $rest === "\r\n";
	}
}

if (!function_exists('restore_dump_check_refuse')) {
	/**
	 * Marks the check as failed.
	 *
	 * @param array $state from restore_dump_check_start(), updated: the first reason is kept in $state['error']
	 * @param string $why the reason, without the line number
	 * @return false
	 */
	function restore_dump_check_refuse(array &$state, $why) {
		if ($state['error'] === '') $state['error'] = 'line ' . $state['line'] . ': ' . $why;
		return false;
	}
}

if (!function_exists('restore_dump_check_statement')) {
	/**
	 * Checks a statement's unquoted words when it ends; a COPY here is never the plain FROM stdin form, which restore_dump_check_line() takes first,
	 * so COPY ... PROGRAM, COPY to or from a file and COPY with options are all refused here.
	 *
	 * @param array $state from restore_dump_check_start(), updated (the statement's words are cleared; on a refusal $state['error'] says why)
	 * @return bool true when the statement is accepted
	 */
	function restore_dump_check_statement(array &$state) {
		$words = $state['words'];
		$state['words'] = array();
		$state['tokens'] = false;
		$state['parens'] = 0;
		$state['ids'] = array();
		$state['begin'] = 0;
		$state['hdr'] = null;
		if (!$words) return true;
		if ($words[0] === 'COPY') return restore_dump_check_refuse($state, 'COPY other than FROM stdin');
		if ($words[0] === 'SET' || $words[0] === 'RESET') {
			$k = 1;
			if (in_array(ifset($words, $k), array('SESSION', 'LOCAL'), true)) $k++;
			$name = ifset($words, $k);
			// pg_dump never quotes a setting's name; a quoted one ("client_encoding", U&"...") could change client_encoding or
			// standard_conforming_strings without this check seeing which
			if ($name === '"' || ($name === 'U' && ifset($words, $k + 1) === '"')) return restore_dump_check_refuse($state, 'SET or RESET of a quoted setting name');
			// a converted dump's encoding statement in any other form than the one restore_dump_check_line() changes would make
			// the server read the converted text in the wrong encoding (SET NAMES is the SQL standard's form of SET client_encoding)
			if ($state['client'] !== null && ($name === 'CLIENT_ENCODING' || $name === 'NAMES')) return restore_dump_check_refuse($state, 'client_encoding statement in a form the encoding conversion cannot follow');
			if (ifset($words, $k) === 'STANDARD_CONFORMING_STRINGS') {
				$v = ifset($words, $k + 1) === 'TO' ? $k + 2 : $k + 1;
				$value = ifset($words, $v, '');
				$state['std'] = ($words[0] === 'SET' && $state['std'] !== 'other' && in_array($value, array('ON', 'TRUE', 'YES', '1'), true)) ? 'on' : 'other';
			}
		}
		$n = count($words);
		for ($i = 0; $i < $n - 1; $i++) {
			if (($words[$i] === 'CREATE' || $words[$i] === 'DROP') && $words[$i + 1] === 'DATABASE') {
				return restore_dump_check_refuse($state, $words[$i] . ' DATABASE');
			}
		}
		return true;
	}
}

if (!function_exists('restore_dump_check_begin_depth')) {
	/**
	 * Follows psql 14+'s BEGIN ... END tracking (psqlscan.l): only in a statement that starts CREATE [OR REPLACE] FUNCTION|PROCEDURE,
	 * outside parentheses, BEGIN adds one, CASE adds one inside a BEGIN, END takes one off.
	 *
	 * @param array $state from restore_dump_check_start(), updated
	 * @param string $word an unquoted identifier or key word, upper case
	 * @return void
	 */
	function restore_dump_check_begin_depth(array &$state, $word) {
		$n = count($state['ids']);
		if ($n < 4) $state['ids'][] = in_array($word, array('CREATE', 'FUNCTION', 'PROCEDURE', 'OR', 'REPLACE'), true) ? strtolower($word[0]) : '';
		$id = $state['ids'] + array('', '', '', '');
		$start = $id[0] === 'c' && ($id[1] === 'f' || $id[1] === 'p' || ($id[1] === 'o' && $id[2] === 'r' && ($id[3] === 'f' || $id[3] === 'p')));
		if (!$start || $state['parens'] !== 0) return;
		if ($word === 'BEGIN') {
			$state['begin']++;
		} elseif ($word === 'CASE') {
			if ($state['begin'] >= 1) $state['begin']++;
		} elseif ($word === 'END') {
			if ($state['begin'] > 0) $state['begin']--;
		}
	}
}

if (!function_exists('restore_dump_check_line')) {
	/**
	 * Checks one line of a plain PostgreSQL dump, before anything is changed.
	 * psql runs every backslash it reads outside COPY data, quotes and comments as a command, also after SQL on the same line, so none is accepted there;
	 * inside strings, quoted names, dollar quotes and comments a backslash is text. In a dump that declared standard_conforming_strings on, every plain string
	 * is passed on as the same value in E'' form (backslashes doubled), which psql and the server read the same way whatever the setting is at run time.
	 * The lexer follows psql's quoting (strings, quoted names, dollar quotes, nested comments, parentheses), so a COPY ... FROM stdin line only opens a data block where psql sends it as a statement.
	 * A COPY statement that spans lines (a line break inside a quoted name) opens it too when its whole text, at its ;, has the same plain form.
	 * The line is read where it is (no copies); with $emit, the text for the work file goes out in pieces of at most 64 KiB (also after doubling),
	 * which in a UTF-8 dump never split a character.
	 *
	 * @param array $state from restore_dump_check_start(), updated
	 * @param string $line one line as fgets() returns it
	 * @param callable|null $emit function (string $piece): bool that writes the work file; false stops the check
	 * @return string|bool without $emit: the line for psql's work file ('' for pg_dump's own \\restrict and \\unrestrict lines, which are dropped), false when the dump
	 *                     must be refused ($state['error'] says why); with $emit: true when the line was checked and written, false when it was refused ($state['error'])
	 *                     or a write failed ($state['error'] empty)
	 */
	function restore_dump_check_line(array &$state, $line, $emit = null) {
		if ($emit === null) {
			$out = '';
			$ok = restore_dump_check_line($state, $line, function ($piece) use (&$out) {
				$out .= $piece;
				return true;
			});
			return $ok ? $out : false;
		}
		$state['line']++;
		if ($state['error'] !== '') return false;
		$line = (string) $line;
		if (strpos($line, "\0") !== false) return restore_dump_check_refuse($state, 'NUL byte');
		$len = strlen($line); // the line without its line break, read in place
		while ($len > 0 && ($line[$len - 1] === "\n" || $line[$len - 1] === "\r")) $len--;
		if ($state['copy']) {
			if ($len <= 64 && trim(substr($line, 0, $len), " \t") === '\\.') {
				$state['copy'] = false;
			} elseif (substr($line, 0, 2) === '\\.') {
				return restore_dump_check_refuse($state, 'unclear end of COPY data');
			}
			return restore_dump_check_emit_range($line, 0, strlen($line), false, $emit, $state['utf8']);
		}
		$atStart = $state['mode'] === '' && !$state['tokens'] && $state['parens'] === 0;
		if ($atStart && $len <= 200 && preg_match('/^\\\\(un)?restrict [A-Za-z0-9]+[ \t]*\r?$/', $line)) {
			return true; // pg_dump's own wrapper; restore() wraps the work file in its own
		}
		if ($atStart && $state['client'] !== null && preg_match("/^[ \t]*SET client_encoding = '[A-Za-z0-9_]+';/i", $line, $m) && strspn($line, " \t", strlen($m[0]), $len - strlen($m[0])) === $len - strlen($m[0])) {
			// a converted dump's own encoding statement, the only statement on its line (spaces and tabs around it of any length):
			// it names the ledger's encoding now
			return (bool) $emit("SET client_encoding = '" . $state['client'] . "';" . substr($line, $len));
		}
		if ($atStart && restore_dump_copy_from_stdin($line)) {
			$state['copy'] = true;
			return restore_dump_check_emit_range($line, 0, strlen($line), false, $emit, $state['utf8']);
		}
		// A statement that starts with COPY but does not end on this line: its text is kept until its ; (at most 1 MiB, far more than any COPY header)
		if ($atStart && preg_match('/^COPY[ \t]/i', $line)) {
			$state['hdr'] = $line;
		} elseif ($state['hdr'] !== null) {
			$state['hdr'] = strlen($state['hdr']) + strlen($line) <= 1048576 ? $state['hdr'] . $line : '';
		}
		$i = 0;
		$ops = array(); // changes to this line for psql's work file: array('E', at, space before) and array('dbl', from, to)
		$lastWord = '';
		$lastWordEnd = -1;
		$at = 0; // where the text not yet sent to the work file starts
		while ($i < $len) {
			if (count($ops) >= 1024) {
				// the changes so far go out now, so a long line with many strings keeps few of them in memory (a later refusal
				// in this line still refuses the file, whose work file is then removed)
				if (!restore_dump_check_emit_ops($line, $at, $ops, $emit, $state['utf8'])) return false;
				$ops = array();
			}
			$c = $line[$i];
			if ($state['mode'] === "'" || $state['mode'] === '"') {
				$q = $state['mode'];
				$end = strpos($line, $q, $i);
				if ($end !== false && $end >= $len) $end = false;
				if ($q === "'" && $state['erw']) {
					// Passed on in E'' form: its backslashes (text under standard_conforming_strings on) are doubled, so the value stays
					$segEnd = $end === false ? $len : $end;
					$last = count($ops) - 1;
					if ($segEnd > $i && $last >= 0 && $ops[$last][0] === 'dbl' && strspn($line, "'", $ops[$last][2], $i - $ops[$last][2]) === $i - $ops[$last][2]) {
						$ops[$last][2] = $segEnd; // only doubled quotes since the last range, which have no backslash: one range
					} elseif ($segEnd > $i) {
						$ops[] = array('dbl', $i, $segEnd);
					}
				} elseif ($q === "'" && $end !== false) {
					// Inside a string a backslash is text for psql, but an odd run of them right before a quote is read as an escaped
					// quote in an E'' string or with standard_conforming_strings off, which the backup itself can switch at run time:
					// in a string that is not passed on in E'' form the end of the string would be unclear, so the file is refused.
					$run = 0;
					while ($end - $run - 1 >= $i && $line[$end - $run - 1] === '\\') $run++;
					if ($run % 2 === 1) return restore_dump_check_refuse($state, 'backslash right before a quote in a string');
				}
				if ($end === false) {
					$i = $len;
				} elseif ($end + 1 < $len && $line[$end + 1] === $q) {
					$i = $end + 2; // a doubled quote inside
				} else {
					if ($q === "'") {
						$state['econt'] = 1; // a string after only whitespace with a line break (and -- comments) continues this one
						$state['emode'] = $state['erw'];
					}
					$state['erw'] = false;
					$state['mode'] = '';
					$i = $end + 1;
				}
				continue;
			}
			if ($state['mode'] === '$') {
				$end = strpos($line, $state['tag'], $i);
				if ($end !== false && $end + strlen($state['tag']) > $len) $end = false;
				if ($end === false) {
					$i = $len;
				} else {
					$i = $end + strlen($state['tag']);
					$state['mode'] = '';
					$state['tag'] = '';
				}
				continue;
			}
			if ($state['mode'] === '/*') {
				if (substr($line, $i, 2) === '/*') {
					$state['comment']++;
					$i += 2;
				} elseif (substr($line, $i, 2) === '*/') {
					$state['comment']--;
					$i += 2;
					if ($state['comment'] === 0) $state['mode'] = '';
				} else {
					$i++;
				}
				continue;
			}
			if ($c === '\\') return restore_dump_check_refuse($state, 'backslash command'); // psql runs a backslash outside quotes and comments as a command
			if (substr($line, $i, 2) === '--') break; // comment to the end of the line
			if (!ctype_space($c) && $c !== "'") $state['econt'] = 0; // anything else ends a string's possible continuation
			if (substr($line, $i, 2) === '/*') {
				$state['mode'] = '/*';
				$state['comment'] = 1;
				$i += 2;
				continue;
			}
			if ($c === "'" || $c === '"') {
				if ($c === '"') $state['words'][] = '"'; // a quoted name, as one marker that no key word equals (restore_dump_check_statement())
				if ($c === "'") {
					if ($state['econt'] === 2) {
						// PostgreSQL joins this part to the string before and reads it in that string's mode: no prefix of its own
						$state['erw'] = $state['emode'];
					} else {
						// A plain string, not E'', N'', B'', X'' or U&'' (the word right before it, if any, is a name), in a dump that
						// declared standard_conforming_strings on, is passed on as the same value in E'' form
						$touching = $lastWordEnd === $i ? $lastWord : '';
						$prefixed = in_array($touching, array('E', 'N', 'B', 'X'), true) || ($i > 0 && $line[$i - 1] === '&');
						$state['erw'] = !$prefixed && $state['std'] === 'on';
						if ($state['erw']) $ops[] = array('E', $i, $touching !== '');
					}
					$state['econt'] = 0;
				}
				$state['mode'] = $c;
				$state['tokens'] = true;
				$i++;
				continue;
			}
			if ($c === '$') {
				if (preg_match('/\G\$(?:[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)?\$/', $line, $m, 0, $i)) {
					$state['mode'] = '$';
					$state['tag'] = $m[0];
					$state['tokens'] = true;
					$i += strlen($m[0]);
					continue;
				}
				$state['tokens'] = true; // a parameter such as $1
				$i++;
				continue;
			}
			if (preg_match('/\G[A-Za-z0-9_\x80-\xff][A-Za-z0-9_$\x80-\xff]*/', $line, $m, 0, $i)) {
				// psql reads a $ after a number as the start of a dollar quote, but after a name as part of the name: refuse the unclear case
				if (ctype_digit($m[0][0]) && strpos($m[0], '$') !== false) return restore_dump_check_refuse($state, 'dollar sign after a number');
				$word = strtoupper($m[0]);
				if (!ctype_digit($m[0][0])) restore_dump_check_begin_depth($state, $word);
				$state['words'][] = $word;
				$state['tokens'] = true;
				$i += strlen($m[0]);
				$lastWord = $word;
				$lastWordEnd = $i;
				continue;
			}
			if ($c === '(') {
				$state['parens']++;
			} elseif ($c === ')') {
				if ($state['parens'] > 0) $state['parens']--;
			} elseif ($c === ';' && $state['parens'] === 0) {
				// psql 14+ does not end CREATE FUNCTION ... BEGIN ATOMIC at this ;, psql 13 does: the two would read the rest differently
				if ($state['begin'] > 0) return restore_dump_check_refuse($state, 'BEGIN ATOMIC');
				if ($state['hdr'] !== null && ifset($state['words'], 0) === 'COPY' && restore_dump_copy_from_stdin($state['hdr'])) {
					// the whole statement, over its lines, is the plain COPY ... FROM stdin form and this ; ends it and the line: the data block starts on the next line
					$state['words'] = array();
					$state['tokens'] = false;
					$state['parens'] = 0;
					$state['ids'] = array();
					$state['hdr'] = null;
					$state['copy'] = true;
					break;
				}
				if (!restore_dump_check_statement($state)) return false;
				$i++;
				continue;
			}
			if (!ctype_space($c)) $state['tokens'] = true;
			$i++;
		}
		if ($state['econt'] > 0) $state['econt'] = 2; // the line break PostgreSQL needs between the parts of a continued string
		if (!restore_dump_check_emit_ops($line, $at, $ops, $emit, $state['utf8'])) return false;
		return restore_dump_check_emit_range($line, $at, strlen($line), false, $emit, $state['utf8']);
	}
}

if (!function_exists('restore_dump_check_emit_ops')) {
	/**
	 * Sends a line's text up to its last waiting change to $emit: the bytes before each change as they are, then the change
	 * (E before a string, or a range with its backslashes doubled). restore_dump_check_line() calls it whenever 1024
	 * changes are waiting and at the end of the line.
	 *
	 * @param string $line the line
	 * @param int $at where the text not yet sent starts, updated
	 * @param list<array{0: string, 1: int, 2: int|bool}> $ops the waiting changes in the order of their position: array('E', at, space before) or array('dbl', from, to)
	 * @param callable $emit function (string $piece): bool
	 * @param bool $utf8 the dump is UTF-8
	 * @return bool false when a write failed
	 */
	function restore_dump_check_emit_ops($line, &$at, array $ops, $emit, $utf8) {
		foreach ($ops as $op) {
			if (!restore_dump_check_emit_range($line, $at, $op[1], false, $emit, $utf8)) return false;
			if ($op[0] === 'E') {
				if (!$emit($op[2] ? ' E' : 'E')) return false;
				$at = $op[1];
			} else {
				if (!restore_dump_check_emit_range($line, $op[1], $op[2], true, $emit, $utf8)) return false;
				$at = $op[2];
			}
		}
		return true;
	}
}

if (!function_exists('restore_dump_check_emit_range')) {
	/**
	 * Sends bytes $from..$to of $line to $emit in pieces of at most 64 KiB: 32 KiB of input when every backslash is doubled ($double),
	 * 64 KiB otherwise. In a UTF-8 dump a cut moves back over up to three continuation bytes, so it falls before the character they
	 * belong to and the piece stays within the limit; in a LATIN9 dump every byte is a character and the cut stays where it is.
	 *
	 * @param string $line
	 * @param int $from
	 * @param int $to
	 * @param bool $double
	 * @param callable $emit function (string $piece): bool
	 * @param bool $utf8
	 * @return bool false when a write failed
	 */
	function restore_dump_check_emit_range($line, $from, $to, $double, $emit, $utf8 = true) {
		$size = $double ? 32768 : 65536;
		while ($from < $to) {
			$cut = min($to, $from + $size);
			if ($utf8 && $cut < $to) {
				$back = $cut;
				for ($n = 0; $n < 3 && $back > $from && (ord($line[$back]) & 0xC0) === 0x80; $n++) $back--;
				if ($back > $from && (ord($line[$back]) & 0xC0) !== 0x80) $cut = $back; // a longer run of continuation bytes is not UTF-8: cut where the limit is
			}
			$piece = substr($line, $from, $cut - $from);
			if (!$emit($double ? str_replace('\\', '\\\\', $piece) : $piece)) return false;
			$from = $cut;
		}
		return true;
	}
}

if (!function_exists('restore_dump_latin9_map')) {
	/**
	 * The 128 upper LATIN9 (ISO-8859-15) bytes and their UTF-8 characters: ISO-8859-1 except the eight bytes LATIN9 gives
	 * another character (euro sign at A4, Š š Ž ž Œ œ Ÿ). Used by restore_dump_encode() when PHP has no mbstring.
	 *
	 * @return array<string, string> one byte => its UTF-8 character
	 */
	function restore_dump_latin9_map() {
		static $map = null;
		if ($map === null) {
			$latin9 = array(0xA4 => 0x20AC, 0xA6 => 0x0160, 0xA8 => 0x0161, 0xB4 => 0x017D, 0xB8 => 0x017E, 0xBC => 0x0152, 0xBD => 0x0153, 0xBE => 0x0178);
			$map = array();
			for ($byte = 0x80; $byte <= 0xFF; $byte++) {
				$cp = ifset($latin9, $byte, $byte);
				$map[chr($byte)] = $cp < 0x800
					? chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F))
					: chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
			}
		}
		return $map;
	}
}

if (!function_exists('restore_dump_utf8_to_latin9')) {
	/**
	 * UTF-8 to LATIN9 without mbstring, giving the same bytes as mb_convert_encoding($s, 'ISO-8859-15', 'UTF-8') with the
	 * substitute character ?: a character LATIN9 lacks becomes ?, and so does each maximal part of an invalid UTF-8 sequence
	 * (as PHP 8.3's mbstring reads broken UTF-8).
	 *
	 * @param string $s
	 * @return string
	 */
	function restore_dump_utf8_to_latin9($s) {
		static $back = null;
		if ($back === null) $back = array_flip(restore_dump_latin9_map());
		if (!preg_match('/[\x80-\xFF]/', $s)) return $s;
		return (string) preg_replace_callback(
			'/[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]'
			. '|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}'
			. '|\xE0[\xA0-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]|\xED[\x80-\x9F]|\xF0[\x90-\xBF][\x80-\xBF]?|[\xF1-\xF3][\x80-\xBF]{1,2}|\xF4[\x80-\x8F][\x80-\xBF]?'
			. '|[\x80-\xFF]/',
			function ($m) use ($back) {
				return ifset($back, $m[0], '?');
			},
			$s
		);
	}
}

if (!function_exists('restore_dump_encode')) {
	/**
	 * The encoding conversion of the work file, for a line or a piece of one (admin/restore.php): LATIN9 to UTF8 and UTF8 to LATIN9.
	 * LATIN9 is PostgreSQL's name for ISO-8859-15 (with the euro sign at A4); a UTF-8 character that LATIN9 does not have becomes ?,
	 * as utf8_decode() made it, whatever mb_substitute_character() the caller has set (it is set back afterwards). The dump's
	 * SET client_encoding statement is changed by restore_dump_check_line() (restore_dump_check_start()'s $clientEncoding), not here.
	 * Without mbstring the same conversion is done with restore_dump_latin9_map() and restore_dump_utf8_to_latin9().
	 *
	 * @param string $piece
	 * @param string $backupEncode the dump's encoding (backup.info)
	 * @param string $dbEncode the ledger's encoding
	 * @return string|false the converted piece, false for a pair of encodings that cannot be converted
	 */
	function restore_dump_encode($piece, $backupEncode, $dbEncode) {
		if ($backupEncode == $dbEncode) return $piece;
		$mbstring = function_exists('mb_convert_encoding');
		if ($dbEncode == "UTF8" && $backupEncode == "LATIN9") { // every LATIN9 byte has a character
			return $mbstring ? mb_convert_encoding($piece, 'UTF-8', 'ISO-8859-15') : strtr($piece, restore_dump_latin9_map());
		}
		if ($dbEncode != "LATIN9" || $backupEncode != "UTF8") return false;
		if (!$mbstring) return restore_dump_utf8_to_latin9($piece);
		$substitute = mb_substitute_character();
		mb_substitute_character(0x3F);
		try {
			return mb_convert_encoding($piece, 'ISO-8859-15', 'UTF-8');
		} finally {
			mb_substitute_character($substitute);
		}
	}
}

if (!function_exists('restore_dump_check_end')) {
	/**
	 * Ends the check: the dump must not stop inside COPY data, a string, a quoted name, a dollar quote or a comment, and a last statement without ; is checked too.
	 *
	 * @param array $state from restore_dump_check_start(), after the last line
	 * @return bool true when the whole dump was accepted
	 */
	function restore_dump_check_end(array &$state) {
		if ($state['error'] !== '') return false;
		if ($state['copy']) return restore_dump_check_refuse($state, 'COPY data without end');
		if ($state['mode'] !== '') return restore_dump_check_refuse($state, 'unclosed quote or comment');
		return restore_dump_check_statement($state);
	}
}

if (!function_exists('restore_psql_restrict_ok')) {
	/**
	 * Whether a psql version line ("psql (PostgreSQL) 16.10 ...") is from a release that knows \restrict:
	 * 13.22, 14.19, 15.14, 16.10, 17.6, 18 and newer. An older psql reads \restrict as an unknown command and goes on unrestricted.
	 *
	 * @param string $versionLine the output of psql --version
	 * @return bool
	 */
	function restore_psql_restrict_ok($versionLine) {
		if (!preg_match('/\(PostgreSQL\)\s+(\d+)(?:\.(\d+)|([a-z]+\d*))?/', (string) $versionLine, $m)) return false;
		$major = (int) $m[1];
		$minor = (int) ifset($m, 2, 0); // '' (no minor part) gives 0 as before
		$pre = ifset($m, 3, '');
		if ($major >= 19) return true;
		if ($major === 18) return !in_array($pre, array('devel', 'beta1', 'beta2'), true);
		$first = array(17 => 6, 16 => 10, 15 => 14, 14 => 19, 13 => 22);
		$firstMinor = ifset($first, $major);
		return $firstMinor !== null && $pre === '' && $minor >= $firstMinor;
	}
}

if (!function_exists('restore_dump_piece_writer')) {
	/**
	 * The callback admin/restore.php gives restore_dump_check_line() to write the work file: each piece converted with
	 * restore_dump_encode() and written whole with restore_write_all(). For a pair of encodings that cannot be converted
	 * the piece is written unchanged and $failed is set, which refuses the backup as before.
	 *
	 * @param resource $fp the work file
	 * @param string $backupEncode the dump's encoding (backup.info)
	 * @param string $dbEncode the ledger's encoding
	 * @param bool $failed set to true when a piece could not be converted
	 * @return callable(string): bool writes one piece; false when it could not be written completely
	 */
	function restore_dump_piece_writer($fp, $backupEncode, $dbEncode, &$failed) {
		return function ($piece) use ($fp, $backupEncode, $dbEncode, &$failed) {
			$converted = restore_dump_encode($piece, $backupEncode, $dbEncode);
			if ($converted === false) {
				$failed = true;
				$converted = $piece;
			}
			return restore_write_all($fp, $converted);
		};
	}
}

if (!function_exists('restore_write_all')) {
	/**
	 * Writes all of $data to $fp, continuing after partial writes; a write that stores nothing (disk full, error) fails.
	 *
	 * @param resource $fp an open file
	 * @param string $data
	 * @return bool true when every byte was written
	 */
	function restore_write_all($fp, $data) {
		$data = (string) $data;
		$len = strlen($data);
		$done = 0;
		while ($done < $len) {
			$n = fwrite($fp, $done ? substr($data, $done) : $data);
			if ($n === false || $n === 0) return false;
			$done += $n;
		}
		return true;
	}
}

if (!function_exists('restore_psql_import_available')) {
	/**
	 * Whether this PHP can run restore_psql_import(): it starts psql with proc_open() and waits for it with proc_close(),
	 * and either can be disabled in PHP (disable_functions). admin/restore.php asks before the ledger is dropped.
	 *
	 * @return bool
	 */
	function restore_psql_import_available() {
		return function_exists('proc_open') && function_exists('proc_close');
	}
}

if (!function_exists('restore_psql_run')) {
	/**
	 * Runs psql once without a shell for a probe before the ledger is dropped (admin/restore.php: «--version», and
	 * «-X -q -A -t -d <conn> -c SELECT 1»): proc_open() with the arguments as a list, stdin /dev/null, its error output
	 * dropped, its output returned. Uses the same mechanism as restore_psql_import(), so one capability check
	 * (restore_psql_import_available()) covers both; shell_exec() is not needed.
	 *
	 * @param string $psql the psql program
	 * @param list<string> $args its arguments
	 * @return string psql's output ('' when it could not be started)
	 */
	function restore_psql_run($psql, array $args) {
		if (!restore_psql_import_available()) return '';
		$spec = array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('file', '/dev/null', 'w'));
		$pipes = array();
		$proc = proc_open(array_merge(array((string) $psql), array_map('strval', $args)), $spec, $pipes);
		if (!is_resource($proc)) return '';
		$out = (string) stream_get_contents($pipes[1]);
		fclose($pipes[1]);
		proc_close($proc);
		return $out;
	}
}

if (!function_exists('restore_psql_import')) {
	/**
	 * Runs psql on the work file for admin/restore.php without a shell: proc_open() gets the command as a list (no quoting,
	 * so a path with spaces, line breaks or non-ASCII characters cannot change it; escapeshellarg() drops non-ASCII bytes
	 * under the C locale) and starts psql in the work file's folder with only its plain name after -f, so psql names it
	 * as "psql:<name>:<line>: " in its messages. psql reads no start-up file (-X), reports each server message with its
	 * SQLSTATE (-v VERBOSITY=verbose: "<severity>:  <SQLSTATE>: <text>"; the severity word is in the server's language
	 * and is read with the calibration of restore_psql_calibration_sql()), writes its own texts in English (LC_MESSAGES=C), its input comes from -f (stdin is /dev/null), its error output goes to
	 * $errFile (PHP opens it, no shell redirection), and its normal output is passed on to the page as system() did (the
	 * caller has opened an HTML comment around it). The password comes from the environment the caller has set (PGPASSWORD).
	 * With $clientEncoding the session starts in that client encoding (PGCLIENTENCODING), so the calibration messages at
	 * the start of the work file come in the encoding restore_psql_errors_read() reads them in, whatever client encoding
	 * the environment or a role setting would give.
	 *
	 * @param string $psql the psql program
	 * @param string $conn the connection string ("host=... dbname=... user=...")
	 * @param string $workFile the work file
	 * @param string $errFile the file for psql's error output
	 * @param string|null $clientEncoding the session's client encoding at the start ('UTF8' or 'LATIN9', the ledger's); null leaves it to the environment
	 * @return int psql's exit status; -1 when psql could not be started (also when proc_open() or proc_close() is disabled)
	 */
	function restore_psql_import($psql, $conn, $workFile, $errFile, $clientEncoding = null) {
		if (!restore_psql_import_available()) return -1; // disabled in PHP (admin/restore.php checks this before the ledger is dropped)
		$spec = array(0 => array('file', '/dev/null', 'r'), 1 => array('pipe', 'w'), 2 => array('file', (string) $errFile, 'w'));
		$pipes = array();
		// psql's own texts in English (LC_MESSAGES=C; LC_ALL would override it, so its value goes to LC_CTYPE); the server's
		// messages stay in its own language (read through the calibration at the start of the work file); VERBOSITY=verbose
		// puts each message's SQLSTATE after its severity word, for the log
		$env = getenv();
		if (isset($env['LC_ALL'])) {
			if (!isset($env['LC_CTYPE'])) $env['LC_CTYPE'] = $env['LC_ALL'];
			unset($env['LC_ALL']);
		}
		$env['LC_MESSAGES'] = 'C';
		if ($clientEncoding !== null) $env['PGCLIENTENCODING'] = (string) $clientEncoding;
		$proc = proc_open(array((string) $psql, '-X', '-v', 'VERBOSITY=verbose', '-d', (string) $conn, '-f', basename((string) $workFile)), $spec, $pipes, dirname((string) $workFile), $env);
		if (!is_resource($proc)) return -1;
		while (($out = fread($pipes[1], 65536)) !== false && $out !== '') {
			echo $out;
		}
		fclose($pipes[1]);
		return proc_close($proc);
	}
}

if (!function_exists('restore_psql_errors_read')) {
	/**
	 * Reads what psql wrote to its error output while it loaded a backup (admin/restore.php sends it to a file of its own
	 * and calls this after psql has ended) and picks out the errors. psql goes on after an error (no ON_ERROR_STOP), so an
	 * import with errors still ends with exit status 0: these lines are what tells it apart from a clean one.
	 * The file is read in one go, at most $maxBytes (a larger file is read up to there and 'truncated' says so). Then, on
	 * the whole text: every line break (CRLF, CR) becomes LF; the text is converted once from the import's client encoding
	 * to the page's character set (restore_psql_errors_convert()); and it is split into lines. psql loads the work file
	 * with -f, run in its folder with only its plain name (letters, digits, _ . -; admin/restore.php checks it), so it starts
	 * every message it reports with "psql:<name>:<line>: " and no character of the folder's path (a line break there) can
	 * split that prefix; a message's further lines (its own line breaks, DETAIL, HINT, LINE n, the ^ marker, CONTEXT,
	 * LOCATION) have no prefix. The calibration messages at the start of the work file (restore_psql_calibration_sql(),
	 * found by their key) give this session's severity words and are not counted. An error is a line that starts with that
	 * exact prefix and whose message restore_psql_error_message() takes for an error: by its severity word as calibrated,
	 * whatever language the server writes in, or psql's own «error:». That decision is made on the line as psql wrote it
	 * (the prefix and the key are ASCII): the calibration comes in $encoding (restore_psql_import() starts the session in
	 * it), and a later message may come in another encoding if the backup changes client_encoding, so the words are
	 * compared as UTF-8 text (restore_psql_severity_forms()). The listed text comes from the converted line. A line of a warning's or notice's text that happens
	 * to start with ERROR: has no prefix and is not counted. Each error line is made ready for the page
	 * with restore_psql_error_line() (white space collapsed, at most 300 characters); identical lines are listed once with
	 * how often they came, at most $maxShown are listed and the rest are counted in 'more'.
	 *
	 * @param string $path the file with psql's error output
	 * @param string $inputPath the work file's plain name exactly as psql got it after -f (it names it in its messages)
	 * @param string $calibrationKey the key of restore_psql_calibration_sql() written at the start of the work file
	 * @param string $encoding the messages' encoding: the import's client encoding, which restore_psql_import() starts the
	 *        session in and the work file's SET client_encoding keeps ('UTF8'; anything else is LATIN9)
	 * @param string $charset the page's character set ('UTF-8'; anything else is a LATIN9 install's single-byte page)
	 * @param int $maxShown how many different lines are listed for the page
	 * @param int $maxBytes the most bytes read
	 * @return array{readable: bool, count: int, messages: list<array{text: string, times: int}>, more: int, truncated: bool, size: int, read: int, log: string}
	 *         readable: the file could be read; count: all error lines read; messages: the listed lines in the page's
	 *         character set and how often each came; more: the error lines not listed; truncated: the file was larger
	 *         than $maxBytes; size: the file's size; read: the bytes read (before any line break was changed); log: the
	 *         text read with its line breaks made LF, in the messages' own encoding, for the server log
	 */
	function restore_psql_errors_read($path, $inputPath, $calibrationKey, $encoding = 'UTF8', $charset = 'UTF-8', $maxShown = 20, $maxBytes = 1048576) {
		$res = array('readable' => false, 'count' => 0, 'messages' => array(), 'more' => 0, 'truncated' => false, 'size' => 0, 'read' => 0, 'log' => '');
		$path = (string) $path;
		if ($path === '' || is_link($path) || !is_file($path) || !is_readable($path)) return $res;
		$size = filesize($path);
		$raw = file_get_contents($path, false, null, 0, (int) $maxBytes);
		if ($size === false || $raw === false) return $res;
		$res['readable'] = true;
		$res['size'] = (int) $size;
		$res['read'] = strlen($raw);
		$res['truncated'] = $size > $res['read'];
		$res['log'] = str_replace(array("\r\n", "\r"), "\n", $raw); // line breaks on the whole text, before any splitting
		$seen = array(); // listed text => its index in $res['messages']
		$prefix = preg_quote('psql:' . $inputPath . ':', '/');
		$rawLines = explode("\n", $res['log']); // as psql wrote them: what is an error is decided on these
		$lines = explode("\n", restore_psql_errors_convert($res['log'], $encoding, $charset)); // converted once: the listed text
		if (count($lines) !== count($rawLines)) { // a conversion that did not keep every line break: each line on its own
			$lines = array();
			foreach ($rawLines as $rawLine) $lines[] = restore_psql_errors_convert($rawLine, $encoding, $charset);
		}
		// the severity words this session's server used for the calibration messages (restore_psql_calibration_sql()), as
		// written in $encoding
		$words = array();
		$calibration = '/\A' . $prefix . '\d+: ([^ \t\r\n\x0B\f:]+):[ \t]+(?:[0-9A-Z]{5}: )?sst1053-calibration-' . preg_quote(preg_replace('/[^A-Za-z0-9]/', '', (string) $calibrationKey), '/') . '-(debug|log|notice|info|warning|error)\z/';
		foreach ($rawLines as $rawLine) {
			if ((string) $calibrationKey !== '' && preg_match($calibration, $rawLine, $m)) $words[$m[2]] = $m[1];
		}
		foreach ($rawLines as $i => $rawLine) {
			if (!preg_match('/\A' . $prefix . '\d+: (.*)\z/s', $rawLine, $m)) continue; // a further line of a message, or not psql's
			if ((string) $calibrationKey !== '' && preg_match($calibration, $rawLine)) continue; // our own calibration message
			if (restore_psql_error_message($m[1], $words, $encoding) === null) continue;
			$res['count']++;
			$message = preg_match('/\A' . $prefix . '\d+: (.*)\z/s', $lines[$i], $c) ? restore_psql_error_text($c[1]) : $lines[$i];
			$text = restore_psql_error_line($message, $charset);
			$i = ifset($seen, $text);
			if ($i !== null) {
				$res['messages'][$i]['times']++;
			} elseif (count($res['messages']) < $maxShown) {
				$seen[$text] = count($res['messages']);
				$res['messages'][] = array('text' => $text, 'times' => 1);
			} else {
				$res['more']++;
			}
		}
		return $res;
	}
}

if (!function_exists('restore_psql_calibration_sql')) {
	/**
	 * The SQL admin/restore.php writes at the start of the work file (right after its \restrict line, before the backup):
	 * a DEBUG, a LOG, a NOTICE, an INFO, a WARNING and an EXCEPTION of its own, each with the text
	 * "sst1053-calibration-<key>-<kind>" (client_min_messages is debug5 for the first five, so DEBUG and LOG reach psql). The
	 * server reports them with its own severity words for this session (ERROR, FEJL, ERREUR ...), which is how
	 * restore_psql_errors_read() learns those words; PL/pgSQL can give any severity any SQLSTATE, so the word, not the
	 * SQLSTATE, tells an error from a warning. client_min_messages is set back to notice before the EXCEPTION (the backup's
	 * own SET client_min_messages comes after). The key is random per restore, so a backup cannot imitate them.
	 * (lc_messages = C for the import session would be simpler, but only a superuser may set it, and Saldi also runs as an
	 * ordinary role, e.g. on managed hosting.) A backup that changes client_encoding gets the same words in another
	 * encoding, which restore_psql_error_message() reads as the same words. Limit: if a backup itself changes lc_messages
	 * mid-file (superuser only), the messages after that come with other words and are all counted as errors: shown, never
	 * passed over.
	 *
	 * @param string $key letters and digits, random per restore
	 * @return string SQL lines
	 */
	function restore_psql_calibration_sql($key) {
		$t = 'sst1053-calibration-' . preg_replace('/[^A-Za-z0-9]/', '', (string) $key) . '-';
		return "SET client_min_messages = debug5;\n"
			. "DO $$ BEGIN RAISE DEBUG '{$t}debug'; RAISE LOG '{$t}log'; RAISE NOTICE '{$t}notice'; RAISE INFO '{$t}info'; RAISE WARNING '{$t}warning'; END $$;\n"
			. "SET client_min_messages = notice;\n"
			. "DO $$ BEGIN RAISE EXCEPTION '{$t}error'; END $$;\n";
	}
}

if (!function_exists('restore_psql_error_message')) {
	/**
	 * Decides whether one message psql reported (the text after its "psql:<name>:<line>: " prefix, as psql wrote it) is an
	 * error, by its severity word as the server wrote it in this session: $words holds the words the calibration messages
	 * came with (restore_psql_calibration_sql()), as written in $encoding. The words are compared as UTF-8 text: the
	 * calibrated word read from $encoding, the message's word read from each encoding a backup can switch the session to
	 * (restore_psql_severity_forms()), so FEJLSØGNING is the same word in UTF-8 and in LATIN1. A message whose word is the
	 * calibrated error word is an error (checked first); the calibrated debug, log, notice, info and warning words are not;
	 * psql's own "error: …" (English, LC_MESSAGES=C) is an error and its "warning:/notice:/info:/debug:/detail:/hint: …"
	 * are not; any other word (FATAL, PANIC, a word in another language, no calibration at all) is counted as an error, so
	 * a message in an unexpected form is shown rather than passed over.
	 *
	 * @param string $text the message after psql's prefix
	 * @param array<string, string> $words calibrated severity words by kind ('debug', 'log', 'notice', 'info', 'warning', 'error')
	 * @param string $encoding the encoding of $words ('UTF8'; anything else is LATIN9)
	 * @return string|null "<severity>: <text>" for an error (restore_psql_error_text()), null when it is not one
	 */
	function restore_psql_error_message($text, array $words, $encoding = 'UTF8') {
		$text = (string) $text;
		if (preg_match('/\A(warning|notice|info|debug|detail|hint): /', $text)) return null; // psql's own, lower-case (LC_MESSAGES=C)
		if (preg_match('/\Aerror: /', $text)) return $text;
		if (!preg_match('/\A([^ \t\r\n\x0B\f:]+):[ \t]+/', $text, $m)) return $text;
		$forms = restore_psql_severity_forms($m[1]);
		$encoding = (string) $encoding === 'UTF8' ? 'UTF8' : 'LATIN9';
		foreach (array('error', 'debug', 'log', 'notice', 'info', 'warning') as $kind) {
			$calibrated = ifset($words, $kind);
			$word = $calibrated === null ? null : restore_psql_severity_decode($calibrated, $encoding);
			if ($word !== null && in_array($word, $forms, true)) return $kind === 'error' ? restore_psql_error_text($text) : null;
		}
		return restore_psql_error_text($text);
	}
}

if (!function_exists('restore_psql_error_text')) {
	/**
	 * A server message as listed for an error: "<severity>: <text>" without the SQLSTATE psql writes after the word with
	 * VERBOSITY=verbose ("<severity>:  <SQLSTATE>: <text>"); any other text unchanged.
	 *
	 * @param string $text the message after psql's prefix
	 * @return string
	 */
	function restore_psql_error_text($text) {
		$text = (string) $text;
		return preg_match('/\A([^ \t\r\n\x0B\f:]+):[ \t]+(?:[0-9A-Z]{5}: )?(.*)\z/s', $text, $m) ? $m[1] . ': ' . $m[2] : $text;
	}
}

if (!function_exists('restore_psql_severity_forms')) {
	/**
	 * A severity word as psql wrote it, read as UTF-8 text from each encoding a backup's SET client_encoding can give the
	 * session's messages in a Saldi restore: UTF8 (when the bytes are valid UTF-8), LATIN1, LATIN9 and WIN1252 (SQL_ASCII
	 * passes the ledger's own UTF8 or LATIN9 bytes on). restore_psql_error_message() looks for the calibrated word among them.
	 *
	 * @param string $word the bytes of the word
	 * @return list<string> the different readings as UTF-8
	 */
	function restore_psql_severity_forms($word) {
		$forms = array();
		foreach (array('UTF8', 'LATIN1', 'LATIN9', 'WIN1252') as $encoding) {
			$form = restore_psql_severity_decode($word, $encoding);
			if ($form !== null && !in_array($form, $forms, true)) $forms[] = $form;
		}
		return $forms;
	}
}

if (!function_exists('restore_psql_severity_decode')) {
	/**
	 * Reads a severity word's bytes in one encoding as UTF-8 text, without mbstring: UTF8 as it is (null when it is not
	 * valid UTF-8); LATIN1, LATIN9 and WIN1252 byte by byte, with the characters where LATIN9 and WIN1252 differ from
	 * LATIN1 (null for a byte WIN1252 does not define).
	 *
	 * @param string $bytes the word
	 * @param string $encoding 'UTF8', 'LATIN1', 'LATIN9' or 'WIN1252'
	 * @return string|null the word as UTF-8; null when the bytes are not valid in that encoding, or for another encoding
	 */
	function restore_psql_severity_decode($bytes, $encoding) {
		$bytes = (string) $bytes;
		if ($encoding === 'UTF8') return preg_match('//u', $bytes) ? $bytes : null;
		if ($encoding === 'LATIN9') {
			$map = array(0xA4 => 0x20AC, 0xA6 => 0x0160, 0xA8 => 0x0161, 0xB4 => 0x017D, 0xB8 => 0x017E, 0xBC => 0x0152, 0xBD => 0x0153, 0xBE => 0x0178);
		} elseif ($encoding === 'WIN1252') {
			$map = array(0x80 => 0x20AC, 0x81 => null, 0x82 => 0x201A, 0x83 => 0x0192, 0x84 => 0x201E, 0x85 => 0x2026, 0x86 => 0x2020, 0x87 => 0x2021,
				0x88 => 0x02C6, 0x89 => 0x2030, 0x8A => 0x0160, 0x8B => 0x2039, 0x8C => 0x0152, 0x8D => null, 0x8E => 0x017D, 0x8F => null,
				0x90 => null, 0x91 => 0x2018, 0x92 => 0x2019, 0x93 => 0x201C, 0x94 => 0x201D, 0x95 => 0x2022, 0x96 => 0x2013, 0x97 => 0x2014,
				0x98 => 0x02DC, 0x99 => 0x2122, 0x9A => 0x0161, 0x9B => 0x203A, 0x9C => 0x0153, 0x9D => null, 0x9E => 0x017E, 0x9F => 0x0178);
		} elseif ($encoding === 'LATIN1') {
			$map = array();
		} else {
			return null;
		}
		$out = '';
		$len = strlen($bytes);
		for ($i = 0; $i < $len; $i++) {
			$b = ord($bytes[$i]);
			if ($b < 0x80) {
				$out .= $bytes[$i];
				continue;
			}
			$cp = array_key_exists($b, $map) ? $map[$b] : $b;
			if ($cp === null) return null;
			$out .= $cp < 0x800 ? chr(0xC0 | ($cp >> 6)) . chr(0x80 | ($cp & 0x3F)) : chr(0xE0 | ($cp >> 12)) . chr(0x80 | (($cp >> 6) & 0x3F)) . chr(0x80 | ($cp & 0x3F));
		}
		return $out;
	}
}

if (!function_exists('restore_psql_errors_need_page')) {
	/**
	 * Whether a restore gets the error page instead of the success message: psql reported errors, its error output could
	 * not be read, or only the first part of it was read (an error after that part cannot be ruled out).
	 *
	 * @param array{readable: bool, count: int, truncated: bool} $errors from restore_psql_errors_read()
	 * @return bool
	 */
	function restore_psql_errors_need_page(array $errors) {
		return (int) ifset($errors, 'count', 0) > 0 || empty($errors['readable']) || !empty($errors['truncated']);
	}
}

if (!function_exists('restore_psql_errors_convert')) {
	/**
	 * psql's error output, converted once from the import's client encoding to the page's character set: a UTF-8 page
	 * gets UTF-8 (a LATIN9 text is converted as ISO-8859-15 with restore_dump_encode(), so € = A4 arrives; in a UTF-8 text
	 * a byte that is not part of valid UTF-8 becomes ?), a LATIN9 install's page gets LATIN9 (a UTF-8 text is converted
	 * with restore_dump_encode(), a character LATIN9 lacks becomes ?). Uses mbstring when PHP has it; without it the same
	 * result comes from restore_dump_encode()'s own tables and a UTF-8 regular expression.
	 *
	 * @param string $text the text
	 * @param string $encoding its encoding ('UTF8'; anything else is LATIN9)
	 * @param string $charset the page's character set ('UTF-8'; anything else is single-byte LATIN9)
	 * @return string
	 */
	function restore_psql_errors_convert($text, $encoding = 'UTF8', $charset = 'UTF-8') {
		$text = (string) $text;
		$utf8Text = (string) $encoding === 'UTF8';
		if (strtoupper((string) $charset) !== 'UTF-8') {
			return $utf8Text ? (string) restore_dump_encode($text, 'UTF8', 'LATIN9') : $text;
		}
		if (!$utf8Text) return (string) restore_dump_encode($text, 'LATIN9', 'UTF8');
		if (function_exists('mb_convert_encoding')) {
			$substitute = mb_substitute_character();
			mb_substitute_character(0x3F);
			$text = mb_convert_encoding($text, 'UTF-8', 'UTF-8'); // a byte that is not valid UTF-8 becomes ?
			mb_substitute_character($substitute);
			return $text;
		}
		// each valid UTF-8 character is kept, any other byte becomes ?
		return preg_replace_callback('/[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}|([\x80-\xFF])/', function ($m) {
			return isset($m[1]) ? '?' : $m[0];
		}, $text);
	}
}

if (!function_exists('restore_psql_error_line')) {
	/**
	 * One error line, already in the page's character set, made ready for the list: runs of ASCII white space (bytes 09-0D
	 * and 20; never a byte of a UTF-8 character) become one space, and a line longer than $maxChars characters keeps its
	 * first $maxChars characters and gets "..." (mb_substr() on a UTF-8 page, without mbstring a UTF-8 regular
	 * expression; on a single-byte page a character is a byte). Not escaped: restore_psql_errors_html() escapes it.
	 *
	 * @param string $line the line
	 * @param string $charset the page's character set ('UTF-8'; anything else is single-byte LATIN9)
	 * @param int $maxChars the most characters kept
	 * @return string
	 */
	function restore_psql_error_line($line, $charset = 'UTF-8', $maxChars = 300) {
		$line = trim(preg_replace('/[\x09-\x0D\x20]+/', ' ', (string) $line));
		if (strtoupper((string) $charset) !== 'UTF-8') {
			return strlen($line) > $maxChars ? substr($line, 0, $maxChars) . '...' : $line;
		}
		$chars = function_exists('mb_strlen') ? mb_strlen($line, 'UTF-8') : preg_match_all('/./su', $line);
		if ($chars <= $maxChars) return $line;
		return (function_exists('mb_substr') ? mb_substr($line, 0, $maxChars, 'UTF-8') : implode('', array_slice(preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY), 0, $maxChars))) . '...';
	}
}

if (!function_exists('restore_psql_errors_texts')) {
	/**
	 * The texts restore_psql_errors_html() shows, fetched while the page's database connection still works (admin/restore.php
	 * calls this before the ledger is dropped).
	 *
	 * @param int|string $sprog_id the language id for findtekst()
	 * @return array{title: string, info: string, info_truncated: string, more: string, truncated: string, unchecked_title: string, unchecked: string, unreadable: string, login: string, close: string}
	 */
	function restore_psql_errors_texts($sprog_id) {
		return array(
			'title' => findtekst('restore.restored_with_errors|Regnskabet er gendannet med fejl', $sprog_id),
			'info' => findtekst('restore.restored_with_errors_info|Databasen meldte %s fejl, mens sikkerhedskopien blev indlæst. Kontrollér regnskabet, og kontakt Saldi, hvis noget mangler eller ser forkert ud.', $sprog_id),
			'info_truncated' => findtekst('restore.restored_with_errors_info_truncated|Databasen meldte %s fejl i den første 1 MB af sine meldinger, mens sikkerhedskopien blev indlæst. Kontrollér regnskabet, og kontakt Saldi, hvis noget mangler eller ser forkert ud.', $sprog_id),
			'more' => findtekst('restore.restored_with_errors_more|... og %s flere fejl. Fejlene er skrevet i serverens log (op til 1 MB).', $sprog_id),
			'truncated' => findtekst('restore.restored_with_errors_truncated|Fejlteksten er afkortet: kun den første 1 MB af databasens meldinger er læst.', $sprog_id),
			'unchecked_title' => findtekst('restore.restored_unchecked|Regnskabet er gendannet, men indlæsningen kunne ikke kontrolleres helt', $sprog_id),
			'unchecked' => findtekst('restore.restored_unchecked_info|Databasens meldinger fra indlæsningen fyldte mere end 1 MB, og den første 1 MB indeholdt ingen fejl. Kontrollér regnskabet, og kontakt Saldi, hvis noget mangler eller ser forkert ud.', $sprog_id),
			'unreadable' => findtekst('restore.restored_with_errors_unreadable|Databasens meldinger fra indlæsningen kunne ikke læses, så det vides ikke, om alt kom med. Kontrollér regnskabet, og kontakt Saldi, hvis noget mangler eller ser forkert ud.', $sprog_id),
			'login' => findtekst('restore.login_again|Log ind igen', $sprog_id),
			'close' => findtekst('2172|Luk', $sprog_id),
		);
	}
}

if (!function_exists('restore_psql_errors_html')) {
	/**
	 * The page part that takes the success message's place after an import with errors: «Regnskabet er gendannet med fejl»,
	 * how many errors psql reported, the listed lines (each with how often it came), «... og N flere fejl» for the lines
	 * not listed, «Fejlteksten er afkortet» when only the first part of psql's output was read (the count then refers to
	 * that part; with no error in it the part says the import could not be checked completely), and a link on (to the login, or Luk in a popup window). The lines are already in the page's character
	 * set (restore_psql_errors_read()); everything is escaped here, after that conversion.
	 *
	 * @param array{readable: bool, count: int, messages: list<array{text: string, times: int}>, more: int, truncated: bool} $errors from restore_psql_errors_read()
	 * @param array{title: string, info: string, info_truncated: string, more: string, truncated: string, unchecked_title: string, unchecked: string, unreadable: string, login: string, close: string} $texts from restore_psql_errors_texts()
	 * @param string $charset the page's character set ('UTF-8', or ISO-8859-1 on a LATIN9 install)
	 * @param string $continueUrl where the link goes
	 * @param bool $popup the page is a popup window: the link says Luk instead of Log ind igen and sends the window that
	 *        opened it to $continueUrl before it closes (it goes there itself when there is no such window)
	 * @return string HTML
	 */
	function restore_psql_errors_html(array $errors, array $texts, $charset, $continueUrl, $popup = false) {
		$charset = $charset ? (string) $charset : 'UTF-8';
		$h = function ($s) use ($charset) {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
		};
		$unchecked = !empty($errors['readable']) && !empty($errors['truncated']) && (int) ifset($errors, 'count', 0) === 0; // no error in the part read, the rest unknown
		$html = "<div id='restore-import-errors' role='alert' style='" . restore_psql_errors_box_style() . "'>";
		$html .= "<b style='color:#c00'>" . $h(ifset($texts, $unchecked ? 'unchecked_title' : 'title', '')) . "</b>";
		$html .= restore_psql_errors_list_html($errors, $texts, $charset);
		// in a popup window «Luk» sends the window that opened it to $continueUrl and closes (the restore has logged the ledger
		// out, so this window has nothing left to show); without that window the link itself goes there
		$onclick = $popup ? " onclick=\"if (window.opener &amp;&amp; !window.opener.closed) {window.opener.location.href = " . $h(json_encode((string) $continueUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)) . "; window.close(); return false;}\"" : '';
		$html .= "<p><a href='" . $h($continueUrl) . "'$onclick>" . $h($popup ? ifset($texts, 'close', '') : ifset($texts, 'login', '')) . "</a></p>";
		$html .= "</div>";
		return $html;
	}
}

if (!function_exists('restore_psql_errors_box_style')) {
	/**
	 * The style of the box around psql's errors, on the error page and with a failure message.
	 *
	 * @return string
	 */
	function restore_psql_errors_box_style() {
		return 'border:2px solid #c00; border-radius:6px; padding:12px 16px; margin:24px auto; max-width:720px; text-align:left';
	}
}

if (!function_exists('restore_psql_errors_list_html')) {
	/**
	 * What psql reported, for restore_psql_errors_html() and restore_psql_errors_failure_html(): how many errors (or that the
	 * output could not be read, or not completely), the listed lines (each with how often it came), «... og N flere fejl»
	 * and «Fejlteksten er afkortet». The lines are already in the page's character set; everything is escaped here.
	 *
	 * @param array{readable: bool, count: int, messages: list<array{text: string, times: int}>, more: int, truncated: bool} $errors from restore_psql_errors_read()
	 * @param array $texts from restore_psql_errors_texts()
	 * @param string $charset the page's character set
	 * @return string HTML
	 */
	function restore_psql_errors_list_html(array $errors, array $texts, $charset) {
		$charset = $charset ? (string) $charset : 'UTF-8';
		$h = function ($s) use ($charset) {
			return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, $charset);
		};
		$html = '';
		$count = (int) ifset($errors, 'count', 0);
		$truncated = !empty($errors['truncated']);
		$unchecked = !empty($errors['readable']) && $truncated && $count === 0; // no error in the part read, the rest unknown
		if (empty($errors['readable'])) {
			$html .= "<p>" . $h(ifset($texts, 'unreadable', '')) . "</p>";
		} elseif ($unchecked) {
			$html .= "<p>" . $h(ifset($texts, 'unchecked', '')) . "</p>";
		} else {
			$html .= "<p>" . $h(str_replace('%s', (string) $count, (string) ifset($texts, $truncated ? 'info_truncated' : 'info', ''))) . "</p>";
		}
		$messages = ifset($errors, 'messages', array());
		if ($messages) {
			$html .= "<ul style='font-family:monospace; font-size:90%'>";
			foreach ($messages as $msg) {
				$times = (int) ifset($msg, 'times', 1);
				$html .= "<li>" . $h(ifset($msg, 'text', '')) . ($times > 1 ? " ($times&times;)" : "") . "</li>";
			}
			$html .= "</ul>";
		}
		$more = (int) ifset($errors, 'more', 0);
		if ($more > 0) {
			$html .= "<p>" . $h(str_replace('%s', (string) $more, (string) ifset($texts, 'more', ''))) . "</p>";
		}
		if ($truncated && !$unchecked) {
			$html .= "<p>" . $h(ifset($texts, 'truncated', '')) . "</p>";
		}
		return $html;
	}
}

if (!function_exists('restore_psql_errors_failure_html')) {
	/**
	 * What psql reported, for the failure message when the restore fails after psql has run (psql's exit status, or no
	 * version in the restored data): the same box as the error page without its title and link, or '' when the error page
	 * would not have been shown (restore_psql_errors_need_page()) or psql did not run.
	 *
	 * @param array|null $errors from restore_psql_errors_read(), null when psql did not run
	 * @param array $texts from restore_psql_errors_texts()
	 * @param string $charset the page's character set
	 * @return string HTML
	 */
	function restore_psql_errors_failure_html($errors, array $texts, $charset) {
		if (!is_array($errors) || !restore_psql_errors_need_page($errors)) return '';
		return "<div id='restore-import-errors' role='alert' style='" . restore_psql_errors_box_style() . "'>" . restore_psql_errors_list_html($errors, $texts, $charset) . "</div>";
	}
}

if (!class_exists('RestoreImportFailure')) {
	/**
	 * A restore() failure after the ledger was dropped, with what psql reported while it loaded the backup
	 * (restore_psql_errors_failure_html()); admin/restore.php's printRestoreFailure() shows it under the message.
	 */
	class RestoreImportFailure extends RuntimeException {
		/** @var string */
		private $detailsHtml;

		/**
		 * @param string $message the failure message
		 * @param string $detailsHtml HTML, already escaped ('' for none)
		 */
		public function __construct($message, $detailsHtml = '') {
			parent::__construct((string) $message);
			$this->detailsHtml = (string) $detailsHtml;
		}

		/**
		 * @return string HTML, already escaped
		 */
		public function getDetailsHtml() {
			return $this->detailsHtml;
		}
	}
}
