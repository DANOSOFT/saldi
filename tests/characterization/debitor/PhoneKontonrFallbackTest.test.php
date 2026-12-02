<?php
// tests/characterization/debitor/PhoneKontonrFallbackTest.test.php
//
// SST-1031: when an order takes its header from the account card (debitor/ordre.php, "only fall back to account
// card if missing") and the card has no phone, the setting "account number as phone" (grupper DIV 2 box5) puts
// the account number in phone. $kontonr is already SQL-escaped at that point, while phone is kept raw and escaped
// where it is written. The fallback must therefore take the raw account number from the card row, so an account
// number with an apostrophe is stored as typed (12'34), not escaped twice (12''34). The block is lifted from the
// page and run with stubbed database functions.
// The copy/credit insert reads the account number from the card again; it must stay text (0041287, 41'287) so it
// matches the phone above and the card, not a number (* 1 gave 41287 and 41).
// The DFM consignment in ordreside() has its own fallback: there $kontonr is the order's own kontonr, so the update
// copies it in the database (phone = kontonr; the raw 41'287 broke the query), and the phone sent to DFM stays as
// typed. An account number longer than a phone number (15, the order form's limit) is not used at all: the order
// phone field would reject it after fedex_label was set, so the page alerts and starts no consignment. The database
// counts the characters (char_length), so æ is one character on UTF8 and LATIN9; the stub returns that count.
//
// History:
// 20261202 CL/MMR SST-1031 Created (review: phone = kontonr fallback escaped twice).
// 20261202 CL/MMR SST-1031 A copy (Kopier clears the order id) gets the phone but no UPDATE on an empty id (Codex round 13).
// 20261202 CL/MMR SST-1031 The copy insert keeps the account number as text (Codex round 14).
// 20261202 CL/MMR SST-1031 The DFM phone fallback escapes the account number in its update (CodeRabbit).
// 20261202 CL/MMR SST-1031 An account number over 15 characters stops the DFM consignment with an alert (Codex round 16).
// 20261202 CL/MMR SST-1031 The 15 are characters, also with æ in UTF-8 or LATIN9; the test runs the block's own condition (Codex round 17).
// 20261202 CL/MMR SST-1031 The database counts and copies the order's kontonr; the DFM cases follow (Codex round 18).

declare(strict_types=1);

namespace Saldi\Tests\PhoneKontonrFallback;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Stub: returns the card row the test sets, or the DIV 2 row with the box5 value the test sets. */
function db_select(string $sql, string $location): array
{
	$GLOBALS['phoneFallbackSelects'][] = $sql;
	if (strpos($sql, 'select kontonr from adresser') === 0) return $GLOBALS['phoneFallbackCard'];
	if (strpos($sql, 'select char_length(kontonr) as tegn from ordrer') === 0) return array('tegn' => $GLOBALS['phoneFallbackChars']);
	return array('box5' => $GLOBALS['phoneFallbackBox5']);
}

/** Stub: the key lookup of includes/std_func.php's ifset() for an array. */
function ifset($array, $key = null, $default = null)
{
	return isset($array[$key]) ? $array[$key] : $default;
}

/** Stub: records the alert text. */
function alert(string $msg): void
{
	$GLOBALS['phoneFallbackAlerts'][] = $msg;
}

/** Stub: the Danish fallback text of a "<id>|<text>" key. */
function findtekst(string $key, $sprog_id): string
{
	return (string) substr($key, (int) strpos($key, '|') + 1);
}

/** Stub: the copy block asks for the next order number right after the account number. */
function get_next_order_number(string $art): int
{
	return 1001;
}

/** Stub: the "result" is the row itself. */
function db_fetch_array(array $row): array
{
	return $row;
}

/** Stub: records the write instead of running it. */
function db_modify(string $sql, string $location): void
{
	$GLOBALS['phoneFallbackWrites'][] = $sql;
}

/** Stub: SQL-escapes an apostrophe like pg_escape_string() does. */
function db_escape_string(string $text): string
{
	return str_replace("'", "''", $text);
}

final class PhoneKontonrFallbackTest extends TestCase
{
	private const ORDRE = __DIR__ . '/../../../debitor/ordre.php';

	/** @return array<string, array{string, string, string, string, string}> card tlf, box5, order id, phone after the block, phone written by the fallback ('' = none) */
	public static function cards(): array
	{
		return [
			'no phone, account number as phone on' => ['', 'on', '42', "12'34", "update ordrer set phone = '12''34' where id = '42'"],
			'no phone, account number as phone off' => ['', '', '42', '', ''],
			'card phone is kept as it is' => ["26'35", 'on', '42', "26'35", ''],
			'copy (Kopier cleared the id): phone set, no update' => ['', 'on', '', "12'34", ''],
		];
	}

	#[DataProvider('cards')]
	public function testThePhoneFallbackIsEscapedOnce(string $tlf, string $box5, string $orderId, string $phoneAfter, string $write): void
	{
		$GLOBALS['phoneFallbackSelects'] = array();
		$GLOBALS['phoneFallbackWrites'] = array();
		$GLOBALS['phoneFallbackBox5'] = $box5;
		$row = array('tlf' => $tlf, 'kontonr' => "12'34");
		$kontonr = db_escape_string("12'34"); # escaped where the form value is read, as on the page
		$phone = '';
		$id = $orderId;

		eval('namespace ' . __NAMESPACE__ . '; ' . self::block());

		self::assertSame($phoneAfter, $phone);
		self::assertSame($write === '' ? array() : array($write), $GLOBALS['phoneFallbackWrites']);
		# the order inserts and the Gem update write phone through db_escape_string() once
		self::assertSame(str_replace("'", "''", $phoneAfter), db_escape_string((string) $phone));
	}

	/** @return array<string, array{string, string}> account number on the card, value for the insert (escaped once) */
	public static function accountNumbers(): array
	{
		return [
			'leading zeros' => ['0041287', '0041287'],
			'apostrophe' => ["41'287", "41''287"],
			'plain number' => ['41287750', '41287750'],
		];
	}

	#[DataProvider('accountNumbers')]
	public function testTheCopyInsertKeepsTheAccountNumberAsText(string $card, string $forInsert): void
	{
		$GLOBALS['phoneFallbackSelects'] = array();
		$GLOBALS['phoneFallbackCard'] = array('kontonr' => $card);
		$konto_id = 925;
		$src = (string) file_get_contents(self::ORDRE);
		$start = strpos($src, "\$qtxt = \"select kontonr from adresser where id='\$konto_id'\";");
		self::assertNotFalse($start, 'account number lookup of the copy insert not found in debitor/ordre.php');
		$end = strpos($src, "\$ordrenr = get_next_order_number('DO');", $start);
		self::assertNotFalse($end, 'end of the account number lookup not found');

		eval('namespace ' . __NAMESPACE__ . '; ' . substr($src, $start, $end - $start));

		self::assertSame($forInsert, $kontonr);
	}

	/** @return array<string, array{string, string}> account number on the order, update the DFM fallback writes */
	public static function dfmAccountNumbers(): array
	{
		return [
			'apostrophe' => ["41'287", "update ordrer set phone = kontonr where id = '42'"],
			'leading zeros' => ['0041287', "update ordrer set phone = kontonr where id = '42'"],
		];
	}

	#[DataProvider('dfmAccountNumbers')]
	public function testTheDfmPhoneFallbackCopiesTheAccountNumberInTheDatabase(string $kontonr, string $write): void
	{
		$GLOBALS['phoneFallbackWrites'] = array();
		$phone = '';
		$id = 42;
		$src = (string) file_get_contents(self::ORDRE);
		$start = strpos($src, "if (empty(\$phone)) { #20210506");
		self::assertNotFalse($start, 'DFM phone fallback not found in debitor/ordre.php');
		$end = strpos($src, '// DEBUG: Log DFM credentials', $start);
		self::assertNotFalse($end, 'end of the DFM phone fallback not found');

		eval('namespace ' . __NAMESPACE__ . '; ' . substr($src, $start, $end - $start));

		self::assertSame(array($write), $GLOBALS['phoneFallbackWrites']);
		self::assertSame($kontonr, $phone, 'the phone sent to DFM stays as typed');
	}

	/** @return array<string, array{string, int, bool, bool}> order phone, characters in kontonr (char_length), consignment starts, count asked */
	public static function dfmLengths(): array
	{
		return [
			'15 characters fit' => ['', 15, true, true],
			'16 characters are too long' => ['', 16, false, true],
			'50 characters are too long' => ['', 50, false, true],
			'51 characters are too long' => ['', 51, false, true],
			'an order phone is used, whatever the account number' => ['26 35', 51, true, false],
		];
	}

	#[DataProvider('dfmLengths')]
	public function testAnAccountNumberLongerThanAPhoneStopsTheDfmConsignment(string $phone, int $chars, bool $starts, bool $counted): void
	{
		$GLOBALS['phoneFallbackAlerts'] = array();
		$GLOBALS['phoneFallbackSelects'] = array();
		$GLOBALS['phoneFallbackChars'] = $chars;
		$_REQUEST['dfm_go'] = 'DFM';
		$sprog_id = 1;
		$id = 42;
		$src = (string) file_get_contents(self::ORDRE);
		$start = strpos($src, '$dfmPhoneTooLong = false;');
		self::assertNotFalse($start, 'DFM phone length check not found in debitor/ordre.php');
		$condition = "if (isset(\$_REQUEST['dfm_go']) && !\$dfmPhoneTooLong) {";
		$end = strpos($src, $condition, $start);
		self::assertNotFalse($end, 'DFM block condition not found after the length check');
		$blockRuns = false;

		# the check and the block's own condition from the page; the block body (flag, phone, carrier call) is replaced by a marker
		eval('namespace ' . __NAMESPACE__ . '; ' . substr($src, $start, $end - $start + strlen($condition)) . ' $blockRuns = true; }');
		unset($_REQUEST['dfm_go']);

		self::assertSame(!$starts, $dfmPhoneTooLong);
		self::assertSame($counted ? array("select char_length(kontonr) as tegn from ordrer where id = '42'") : array(), $GLOBALS['phoneFallbackSelects']);
		self::assertSame($starts, $blockRuns, $starts ? 'the consignment block runs' : 'no flag, no phone update, no carrier call');
		self::assertSame($starts ? array() : array('telefonummer må maks være på 15 cifre'), $GLOBALS['phoneFallbackAlerts']);
	}

	/** The account-card phone lines of debitor/ordre.php, from the tlf fallback to the email line. */
	private static function block(): string
	{
		$src = (string) file_get_contents(self::ORDRE);
		$start = strpos($src, "if (empty(\$phone)) \$phone = \$row['tlf'];");
		self::assertNotFalse($start, 'account-card phone fallback not found in debitor/ordre.php');
		$end = strpos($src, "\$email = db_escape_string((string) \$row['email']);", $start);
		self::assertNotFalse($end, 'end of the account-card phone block not found');
		return substr($src, $start, $end - $start);
	}
}
