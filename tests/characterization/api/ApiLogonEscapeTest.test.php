<?php
// tests/characterization/api/ApiLogonEscapeTest.test.php
//
// SST-1155: the public sign-up and card payment pages in api/ take the account name
// (?regnskab=) and an order id (?ordre_id=) from the address. The account name went
// into the SQL on the master database as it came (logon() in api/pbs_tilmelding.php and
// the shared logon() in api/bet_func.php), so a quote ended the request with a database
// error, and a crafted value changed which account row the query found. The order id
// went into the SQL in the account's database the same way. api/kortbetaling.php writes
// the account name between single quotes into a generated PHP payment file, where a
// quote ended the string.
//
// Pins: an account name with a quote, or one that would widen the query, answers
// "Unknown financial report" without a database error; the right account logs on as
// before, also with a user name that has an apostrophe; the payment file holds the
// account name as one PHP string, whatever it contains; an order id that is not a number
// raises no database error.
//
// Runs against the class's own test database through support/run_api_logon.php and skips
// cleanly when the database stack is not reachable.
//
// History:
// 20261216 CL/MMR SST-1155 Created.
// 20261217 CL/MMR SST-1155 Review: the seeded users' password comes from TestCredentials.
//                 The order id test runs with a missing, empty, zero, non-numeric and real id, and a real id must reach the order handling.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../../TestCredentials.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class ApiLogonEscapeTest extends CharacterizationTestCase
{
	private const UNKNOWN = '1' . "\t" . 'Unknown financial report';
	private const APOSTROPHE_USER = "kort'test";
	private const PBS_USER = 'PBS_TILMELDING';

	private const ORDER_NAME = 'Ordretest SST1155';

	/** @var list<int> brugere rows this class created. */
	private static array $users = array();

	/** @var array<string, list<int>> ordrer and varer rows this class created. */
	private static array $rows = array('ordrer' => array(), 'varer' => array());

	/** The id of the order the order id test opens. */
	private static int $orderId = 0;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		foreach (array(self::APOSTROPHE_USER, self::PBS_USER) as $name) {
			$row = self::one('INSERT INTO brugere (brugernavn, kode, rettigheder, regnskabsaar) VALUES ($1, $2, $3, $4) RETURNING id',
				array($name, md5(TestCredentials::password('api_logon')), '0', self::$regnaar));
			self::$users[] = (int)$row['id'];
		}
		// a published item for the page's item list, and an order for the order id test
		$vare = self::one("INSERT INTO varer (varenr, beskrivelse, publiceret, lukket) VALUES ($1, $2, 'on', '') RETURNING id",
			array('sst1155', 'Støtte SST1155'));
		self::$rows['varer'][] = (int)$vare['id'];
		$ordre = self::one("INSERT INTO ordrer (konto_id, firmanavn, art, status) VALUES (0, $1, 'DO', 0) RETURNING id",
			array(self::ORDER_NAME));
		self::$orderId = (int)$ordre['id'];
		self::$rows['ordrer'][] = self::$orderId;
	}

	public static function tearDownAfterClass(): void
	{
		if (isset(self::$tenant) && self::$tenant) {
			foreach (self::$users as $id) {
				self::rows('DELETE FROM brugere WHERE id = $1', array($id));
			}
			foreach (self::$rows as $table => $ids) {
				foreach ($ids as $id) {
					self::rows("DELETE FROM $table WHERE id = $1", array($id));
				}
			}
		}
		self::$users = array();
		self::$rows = array('ordrer' => array(), 'varer' => array());
		parent::tearDownAfterClass();
	}

	/** The account name the test database is registered under in the master's regnskab table. */
	private static function account(): string
	{
		return 'test_' . CharacterizationEnv::testDb();
	}

	/**
	 * @param list<string>|array<string, string> $args
	 * @return array{returned: ?string, output: string, warnings: list<string>, thrown: ?string, generated: ?string}
	 */
	private function runApi(string $mode, array $args, string $account = ''): array
	{
		$params = array($mode, json_encode($args));
		if ($account !== '') {
			$params[] = $account;
		}
		return $this->runChildJson('run_api_logon.php', $params);
	}

	/** What the child raised on the way, for the failure message of an unexpected answer. */
	private static function why(array $result): string
	{
		return "\nraised: " . implode("\n", $result['warnings']) . "\nthrown: " . (string)$result['thrown']
			. "\nprinted: " . substr(strip_tags($result['output']), 0, 300);
	}

	/** No database error was raised or shown on the way. */
	private function assertNoDatabaseError(array $result): void
	{
		$text = implode("\n", $result['warnings']) . "\n" . $result['output'] . "\n" . (string)$result['thrown'];
		$this->assertDoesNotMatchRegularExpression('/syntax error|unterminated|invalid input syntax|Query failed|pg_query|Uforudset/i', $text,
			'no database error: ' . $text);
	}

	/** @return list<array{0: string, 1: string}> mode and account name */
	public static function quotedAccounts(): array
	{
		$widened = "x' OR '1'='1"; // without escaping this finds the first account in the master
		return array(
			'bet_func, a quote' => array('bet_func', "x'"),
			'bet_func, a widened query' => array('bet_func', $widened),
			'pbs_tilmelding, a quote' => array('pbs_tilmelding', "x'"),
			'pbs_tilmelding, a widened query' => array('pbs_tilmelding', $widened),
		);
	}

	#[DataProvider('quotedAccounts')]
	public function testAnAccountNameWithAQuoteIsAnUnknownAccount(string $mode, string $regnskab): void
	{
		$result = $this->runApi($mode, array($regnskab, self::PBS_USER));

		$this->assertSame(self::UNKNOWN, $result['returned'], self::why($result));
		$this->assertNoDatabaseError($result);
	}

	public function testTheRightAccountLogsOnWithAnApostropheInTheUserName(): void
	{
		$result = $this->runApi('bet_func', array(self::account(), self::APOSTROPHE_USER));

		$this->assertSame('0' . "\t", substr((string)$result['returned'], 0, 2), 'the answer is 0, tab, the session id' . self::why($result));
		$this->assertNoDatabaseError($result);
	}

	public function testTheRightAccountLogsOnToTheSignUpPage(): void
	{
		$result = $this->runApi('pbs_tilmelding', array(self::account(), ''));

		$this->assertSame('0' . "\t", substr((string)$result['returned'], 0, 2), self::why($result));
		$this->assertNoDatabaseError($result);
	}

	public function testThePaymentFileHoldsTheAccountNameAsOneString(): void
	{
		$regnskab = "x', 1); print('outside'); //\\";
		$ordernumber = (string)random_int(10000000, 99999999);
		$result = $this->runApi('kortbetaling', array($regnskab, $ordernumber), self::account());

		$this->assertIsString($result['generated'], 'the payment file was written' . self::why($result));
		$tokens = token_get_all((string)$result['generated'], TOKEN_PARSE); // throws on a file PHP cannot parse
		$call = array();
		$seen = false;
		foreach ($tokens as $token) {
			$text = is_array($token) ? $token[1] : $token;
			if (!$seen && is_array($token) && $token[0] === T_STRING && $text === 'logon') {
				$seen = true;
			}
			if ($seen) {
				$call[] = $token;
				if ($text === ';') {
					break;
				}
			}
		}
		$literals = array_values(array_filter($call, static fn($t): bool => is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING));
		$this->assertCount(1, $literals, 'the logon() call has one string: ' . (string)$result['generated']);
		$this->assertSame($regnskab, eval('return ' . $literals[0][1] . ';'), 'the string is the account name as given');
		$prints = array_filter($tokens, static fn($t): bool => is_array($t) && $t[0] === T_PRINT);
		$this->assertCount(1, $prints, 'only the file\'s own redirect prints');
	}

	/** @return array<string, array{0: ?string}> the order id in the address, null for none */
	public static function orderIds(): array
	{
		return array(
			'missing' => array(null),
			'empty' => array(''),
			'zero' => array('0'),
			'not a number' => array("x' 1"),
		);
	}

	#[DataProvider('orderIds')]
	public function testAnOrderIdThatIsNotARealIdRaisesNoWarningAndNeverReachesTheSql(?string $ordreId): void
	{
		$get = array('regnskab' => self::account());
		if ($ordreId !== null) {
			$get['ordre_id'] = $ordreId;
		}
		$result = $this->runApi('page', $get);

		$text = implode("\n", $result['warnings']) . "\n" . $result['output'] . "\n" . (string)$result['thrown'];
		$this->assertStringNotContainsString('Undefined array key "ordre_id"', $text, 'no warning for the order id' . self::why($result));
		if ($ordreId !== null && $ordreId !== '') {
			$this->assertStringNotContainsString($ordreId === '0' ? "id = '0'" : $ordreId, $text, 'the order id is not in any SQL error' . self::why($result));
		}
		$this->assertNull($result['thrown'], self::why($result));
		$this->assertStringContainsString('name="firmanavn" value=""', $result['output'], 'the form is shown without an order' . self::why($result));
	}

	public function testARealOrderIdOpensTheOrder(): void
	{
		$result = $this->runApi('page', array('regnskab' => self::account(), 'ordre_id' => (string)self::$orderId));

		$this->assertNull($result['thrown'], self::why($result));
		$this->assertStringContainsString('name="firmanavn" value="' . self::ORDER_NAME . '"', $result['output'],
			'the page reached the order handling and shows the order' . self::why($result));
		$this->assertDoesNotMatchRegularExpression('/invalid input syntax|syntax error/i', implode("\n", $result['warnings']), self::why($result));
	}
}
