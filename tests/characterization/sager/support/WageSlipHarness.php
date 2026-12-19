<?php
// 20261110 CDX/NTR SST-980 Run the real wage-slip controller with recorded database operations.
// 20261210 CDX/NTR Supply employee rows and translated text in the tenant encoding.
// 20261210 CDX/NTR Model case locks and a destination that appears after the slip is locked.
// 20261211 CDX/NTR Model a wage slip whose case was deleted.
//                  Return the inserted slip ID and resolve a case numbered zero.
// 20261215 CDX/NTR Model transaction outcomes so a failed commit can be exercised.
// 20261217 CDX/NTR Supply the current name for the locked login during creation.

final class WageSlipRenderReached extends RuntimeException {}

final class WageSlipHarness {
	public static array $slip = array();
	public static array $queries = array();
	public static array $writes = array();
	public static array $transactions = array();
	public static ?int $initialCase = null;
	public static ?int $deletedCase = null;
	public static ?int $lateDestination = null;
	public static ?int $caseZero = null;
	public static ?int $insertedSlipId = 99;
	public static bool $stopBeforeRender = false;
	public static bool $commitSucceeds = true;
	public static ?string $currentLogin = null;

	public static function select(string $sql): ArrayIterator {
		self::$queries[] = $sql;
		if ($sql === "select brugernavn from brugere where id='11' for update") {
			return new ArrayIterator(self::$currentLogin === null ? array() : array(array('brugernavn' => self::$currentLogin)));
		}
		if ($sql === "select max(nummer) as nummer from loen") {
			return new ArrayIterator(array(array('nummer' => 12)));
		}
		if (str_starts_with($sql, 'select sag_id from loen')) {
			return new ArrayIterator(array(array('sag_id' => self::$initialCase ?? self::$slip['sag_id'])));
		}
		if (preg_match("/^select id from sager where id='([0-9]+)' for update$/", $sql, $case)) {
			return new ArrayIterator((int)$case[1] === self::$deletedCase ? array() : array(array('id' => $case[1])));
		}
		if (self::$caseZero && $sql === "select id from sager where sagsnr='0'") {
			return new ArrayIterator(array(array('id' => self::$caseZero)));
		}
		if (self::$caseZero && $sql === "select id,ref from SAGER where sagsnr='0'") {
			return new ArrayIterator(array(array('id' => self::$caseZero, 'ref' => 'Zero')));
		}
		if (str_starts_with($sql, 'insert into loen ') && str_ends_with($sql, ' RETURNING id')) {
			self::$writes[] = $sql;
			return new ArrayIterator(self::$insertedSlipId ? array(array('id' => self::$insertedSlipId)) : array());
		}
		if (self::$lateDestination && str_starts_with($sql, 'select id,ref from SAGER where sagsnr=')) {
			return new ArrayIterator(array(array('id' => self::$lateDestination, 'ref' => 'Destination')));
		}
		if (str_starts_with($sql, 'select * from loen where id=')) {
			return new ArrayIterator(self::$slip ? array(self::$slip) : array());
		}
		if (str_starts_with($sql, 'select id,trainee,startdate from ansatte')) {
			return new ArrayIterator(array(array('id' => 11, 'trainee' => false)));
		}
		if (str_starts_with($sql, 'select max(id) as id')) {
			return new ArrayIterator(array(array('id' => 100)));
		}
		if (str_contains($sql, "var_name = 'hideSalary'")) {
			throw new WageSlipRenderReached('The authorized action reached rendering');
		}
		return new ArrayIterator(array());
	}
}

function db_select($sql, $where = '') {
	return WageSlipHarness::select($sql);
}

function db_fetch_array($rows) {
	if (!$rows->valid()) {
		return false;
	}
	$row = $rows->current();
	$rows->next();
	return $row;
}

function db_modify($sql, $where = '') {
	WageSlipHarness::$writes[] = $sql;
}

function transaktion($action) {
	WageSlipHarness::$transactions[] = $action;
	if ($action === 'begin' && WageSlipHarness::$stopBeforeRender && count(array_filter(WageSlipHarness::$transactions, fn($item) => $item === 'begin')) > 1) {
		throw new WageSlipRenderReached('The authorized action reached rendering');
	}
	return $action !== 'commit' || WageSlipHarness::$commitSucceeds;
}

function db_escape_string($value) {
	return str_replace("'", "''", (string)$value);
}

function findtekst($text, $language = 1) {
	$translation = explode('|', (string)$text, 2)[1] ?? (string)$text;
	return ($GLOBALS['db_encode'] ?? 'UTF8') === 'LATIN9'
		? mb_convert_encoding($translation, 'ISO-8859-1', 'UTF-8')
		: $translation;
}
