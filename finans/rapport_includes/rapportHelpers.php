<?php
// --- finans/rapport_includes/rapportHelpers.php --- ver 5.1.1 --- 2026-12-12 ---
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
// 20261209 CL/ASR Created: the report filter values from the form or the URL pass only in the form the reports use.
//                 They went as they came into the reports' queries, headings and links (SQL injection through the year, markup through the others).
//                 rapportCsvText() writes a text from the database into a report's CSV file without breaking it on a LATIN9 company.
//                 rapportHtmlText() and rapportUrlText() make the project code safe where the reports print it in a heading, a field or a link.
// 20261212 CL/ASR (review, CodeRabbit) rapportSourceText() converts to ISO-8859-15 on a LATIN9 company, the bytes the database connection gives there: ISO-8859-1 turned a € in a source text into ?.
//
// Small helpers the finance report pages share. finans/rapport.php, finans/kontokort_standalone.php and
// finans/kontokort_moms_standalone.php clean what they read from the request here, once, before a report is built;
// the reports print the one free text among them, the project code, through rapportHtmlText() and rapportUrlText(),
// and the reports and the pages with a CSV file write their database texts through rapportCsvText().

if (!function_exists('rapportRequestArt')) {
	/**
	 * The report type from the request: one of the report form's own names, as it came, or '' for anything else.
	 * The names are compared without regard to case, as the router lower-cases the type before it picks the report.
	 *
	 * @param mixed $value The posted or linked rapportart.
	 *
	 * @return string The report type, or ''.
	 */
	function rapportRequestArt($value)
	{
		$value = is_scalar($value) ? trim((string) $value) : '';
		$known = array(
			'kontokort', 'kontokort_moms', 'kontokort_ubogfort', 'balance', 'resultat', 'regnskab', 'budget', 'lastyear',
			'momsangivelse', 'moms_transaktioner', 'moms_rubrik', 'moms_afstemning', 'moms_oss', 'saft', 'regnskabbasis', 'emballage',
		);
		return in_array(strtolower($value), $known, true) ? $value : '';
	}
}

if (!function_exists('rapportRequestDatePart')) {
	/**
	 * A year, a month number or a day from the request: a whole number from 1 to $max, as it came ("01" stays "01").
	 * Anything else is '' - the reports then use the fiscal year's own bound, as when the value is not sent.
	 *
	 * @param mixed $value The posted or linked value.
	 * @param int   $max   The highest number that passes (9999 for a year, 12 for a month, 31 for a day).
	 *
	 * @return string|null The value, '' when it does not pass, NULL when it was NULL.
	 */
	function rapportRequestDatePart($value, $max)
	{
		if ($value === NULL) {
			return NULL;
		}
		$value = is_scalar($value) ? trim((string) $value) : '';
		if (!preg_match('/^\d{1,4}$/', $value) || (int) $value < 1 || (int) $value > (int) $max) {
			return '';
		}
		return $value;
	}
}

if (!function_exists('rapportRequestMonth')) {
	/**
	 * A month from the request: its number (1 to 12) or one of the month names the reports still translate ($md).
	 *
	 * @param mixed $value The posted or linked month.
	 * @param mixed $names The month names (the global $md of the report pages).
	 *
	 * @return string|null The month, '' when it does not pass, NULL when it was NULL.
	 */
	function rapportRequestMonth($value, $names)
	{
		if (is_string($value) && is_array($names) && in_array(trim($value), $names, true) && preg_match('/^[a-z]{1,12}$/', trim($value))) {
			return trim($value);
		}
		return rapportRequestDatePart($value, 12);
	}
}

if (!function_exists('rapportRequestBound')) {
	/**
	 * An account number, an employee id or a department from the request: a whole number, as it came.
	 * A value that is no whole number becomes '?', which the reports read as a bound that matches nothing
	 * (kontoRangeSqlFragment() and dimensionSqlFragment(), SST-936) - never as "no bound", which would widen the report.
	 *
	 * @param mixed $value The posted or linked value.
	 *
	 * @return string|null The number, '?' when it is no whole number, '' or NULL when it was empty.
	 */
	function rapportRequestBound($value)
	{
		if ($value === NULL) {
			return NULL;
		}
		if (!is_scalar($value)) {
			return '?';
		}
		$value = trim((string) $value);
		if ($value === '') {
			return '';
		}
		return preg_match('/^\d{1,15}$/', $value) ? $value : '?';
	}
}

if (!function_exists('rapportRequestText')) {
	/**
	 * A free text from the request (a project code): the text as it came, or '' when it is no text (?projekt_fra[]=).
	 * It is not cut down here, as a project code may hold any character: the query escapes it (dimensionSqlFragment()),
	 * and the reports print it through rapportHtmlText() in a heading or a field and rapportUrlText() in a link.
	 *
	 * @param mixed $value The posted or linked value.
	 *
	 * @return string|null The text, '' when it was no text, NULL when it was NULL.
	 */
	function rapportRequestText($value)
	{
		if ($value === NULL) {
			return NULL;
		}
		return is_scalar($value) ? (string) $value : '';
	}
}

if (!function_exists('rapportHtmlText')) {
	/**
	 * A free text from the request (the project code) for a heading or a field's value: escaped with the company's charset.
	 *
	 * @param mixed $text The text as it came.
	 *
	 * @return string The text, safe between tags and inside a quoted attribute.
	 */
	function rapportHtmlText($text)
	{
		global $charset;

		return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, $charset ?: 'UTF-8');
	}
}

if (!function_exists('rapportUrlText')) {
	/**
	 * A free text from the request (the project code) as a value in a link's query string.
	 * A javascript: link (confirmClose('rapport.php?...')) is decoded once by the browser before it runs, so there the
	 * value is encoded twice: a quote in it would otherwise end the script's string.
	 *
	 * @param mixed $text   The text as it came.
	 * @param bool  $script TRUE when the link is a javascript: URL.
	 *
	 * @return string The encoded value; letters, digits and - _ . ~ stay as they are.
	 */
	function rapportUrlText($text, $script = false)
	{
		$text = rawurlencode((string) $text);
		return $script ? rawurlencode($text) : $text;
	}
}

if (!function_exists('rapportSourceText')) {
	/**
	 * A text written in a source file (UTF-8) in the company's encoding, so it can stand in a line beside texts from the
	 * database: as it is on a UTF-8 company, ISO-8859-15 on a LATIN9 company, the bytes its database texts come in (€ is 0xA4 there).
	 *
	 * @param mixed $text The text as the source file has it.
	 *
	 * @return string The text in the company's encoding.
	 */
	function rapportSourceText($text)
	{
		global $db_encode;

		$text = (string) $text;
		return ($db_encode == 'UTF8') ? $text : mb_convert_encoding($text, 'ISO-8859-15', 'UTF-8');
	}
}

if (!function_exists('rapportCsvText')) {
	/**
	 * A text from the database for a report's CSV file, which is written in ISO-8859-1 for the spreadsheet.
	 * On a UTF-8 company the text is converted. On a LATIN9 company it already is in that form, and converting it
	 * "from UTF-8" turned every æ, ø and å into a question mark, so there it is written as it is.
	 * A text written in a source file is UTF-8 on every company: it is converted where it is written to the file, or
	 * goes through rapportSourceText() first when it is part of a line with database text.
	 *
	 * @param mixed $text The text as the database gave it.
	 *
	 * @return string The text for the CSV file.
	 */
	function rapportCsvText($text)
	{
		global $db_encode;

		$text = (string) $text;
		return ($db_encode == 'UTF8') ? mb_convert_encoding($text, 'ISO-8859-1', 'UTF-8') : $text;
	}
}
