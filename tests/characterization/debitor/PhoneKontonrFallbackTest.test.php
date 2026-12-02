<?php
// tests/characterization/debitor/PhoneKontonrFallbackTest.test.php
//
// SST-1031: when an order takes its header from the account card (debitor/ordre.php, "only fall back to account
// card if missing") and the card has no phone, the setting "account number as phone" (grupper DIV 2 box5) puts
// the account number in phone. $kontonr is already SQL-escaped at that point, while phone is kept raw and escaped
// where it is written. The fallback must therefore take the raw account number from the card row, so an account
// number with an apostrophe is stored as typed (12'34), not escaped twice (12''34). The block is lifted from the
// page and run with stubbed database functions.
//
// History:
// 20261202 CL/MMR SST-1031 Created (review: phone = kontonr fallback escaped twice).
// 20261202 CL/MMR SST-1031 A copy (Kopier clears the order id) gets the phone but no UPDATE on an empty id (Codex round 13).

declare(strict_types=1);

namespace Saldi\Tests\PhoneKontonrFallback;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Stub: returns the DIV 2 row with the box5 value the test sets. */
function db_select(string $sql, string $location): array
{
	$GLOBALS['phoneFallbackSelects'][] = $sql;
	return array('box5' => $GLOBALS['phoneFallbackBox5']);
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
