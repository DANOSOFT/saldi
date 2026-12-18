<?php
// includes/formFuncIncludes/formVariableColumn.php
//
// A form layout writes a variable as $<table>_<field>, and the print code puts the field name into SQL as a column
// name (includes/formfunk.php, skriv() and find_form_tekst()). A field that is no column of that table, such as
// $eget_Ordre, made every print stop with a database error box and an error mail.
//
// History:
// 20261218 CL/MMR SST-1178 Created.

include_once(__DIR__ . '/../database/compatibility.php');

if (!function_exists('form_variable_column_exists')) {
	/**
	 * Whether a form variable's field is a column of the table the print code reads it from.
	 *
	 * The name must be a plain column name (letters, digits, _), and the column must exist as the database reads an
	 * unquoted name, that is in lower case. The answer is kept for the rest of the request.
	 *
	 * @param string $table  The table, e.g. adresser or ordrer.
	 * @param string $column The field name from the layout, e.g. firmanavn.
	 * @return bool True when the column exists, so the lookup can run.
	 */
	function form_variable_column_exists($table, $column) {
		global $db;
		static $known = array();
		$column = (string)$column;
		if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
			return false;
		}
		$key = (string)$db . '|' . $table . '|' . strtolower($column);
		if (!isset($known[$key])) {
			$known[$key] = db_column_exists($table, strtolower($column));
		}
		return $known[$key];
	}
}
