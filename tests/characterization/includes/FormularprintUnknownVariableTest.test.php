<?php
// tests/characterization/includes/FormularprintUnknownVariableTest.test.php
//
// SST-1178: a form layout writes a variable as $<table>_<field>, and the print (includes/formfunk.php) put the field
// name into SQL as a column name. A field that is no column of that table, such as $eget_Ordre, stopped every print
// with a database error box and an error mail, and the text printed as «eget_Ordre».
//
// Pins: an invoice whose layout has unknown fields ($eget_Ordre, $ordre_findesikke, $kunde_findesikke) prints without a
// database error, and those texts print as before, also after a known field in the same text; known fields on the same layout ($eget_firmanavn, $ordre_ordrenr,
// $eget_cvr, which the print reads from cvrnr) still print their values. The print runs in a child process
// (run_formularprint.php), as the browser print does, and the test reads the PostScript it wrote.
//
// Requires the characterization DB env - skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR SST-1178 Created.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class FormularprintUnknownVariableTest extends TestCase
{
	/** @var resource|\PgSql\Connection */
	private static $tenant;
	private static int $orderId;

	private const OWN_NAME = 'Eget Firma SST';
	private const OWN_CVR = '12345678';
	private const ORDER_NO = 8801;

	public static function setUpBeforeClass(): void
	{
		$reason = CharacterizationEnv::unavailableReason();
		if ($reason !== null) {
			self::markTestSkipped($reason);
		}
		CharacterizationEnv::bootstrapTenant(static::class);
		self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
		// the company's own address (art S) holds the values of $eget_...
		if (CharacterizationEnv::one(self::$tenant, "SELECT id FROM adresser WHERE art = 'S'")) {
			CharacterizationEnv::rows(self::$tenant, "UPDATE adresser SET firmanavn = $1, cvrnr = $2 WHERE art = 'S'", [self::OWN_NAME, self::OWN_CVR]);
		} else {
			CharacterizationEnv::rows(self::$tenant, "INSERT INTO adresser (kontonr, firmanavn, cvrnr, art) VALUES ('0', $1, $2, 'S')", [self::OWN_NAME, self::OWN_CVR]);
		}
		CharacterizationEnv::rows(
			self::$tenant,
			"INSERT INTO formularer (formular, art, side, beskrivelse, justering, xa, ya, xb, str, color, font, fed, kursiv, sprog)
			 VALUES (4, 2, 'A', 'Ukendt1 \$eget_Ordre', 'V', 20, 150, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Ukendt2 \$ordre_findesikke', 'V', 20, 145, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Ukendt3 \$kunde_findesikke', 'V', 20, 140, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Kendt1 \$eget_firmanavn', 'V', 20, 135, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Kendt2 \$ordre_ordrenr', 'V', 20, 130, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Kendt3 \$eget_cvr', 'V', 20, 125, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Blandet \$eget_firmanavn \$egen_Ordre', 'V', 20, 120, 0, 10, 0, 'Helvetica', '', '', 'Dansk')"
		);
		$dg = CharacterizationEnv::one(self::$tenant, "SELECT kodenr FROM grupper WHERE art = 'DG' ORDER BY kodenr LIMIT 1");
		$debtor = CharacterizationEnv::one(
			self::$tenant,
			"INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, email, art, gruppe, betalingsbet, betalingsdage)
			 VALUES (91881, 'Variabel Kunde', 'Variabelvej 1', '8000', 'Aarhus', 'variabel@example.invalid', 'D', $1, 'Netto', 8)
			 RETURNING id",
			[$dg ? (int)$dg['kodenr'] : 1]
		);
		$order = CharacterizationEnv::one(
			self::$tenant,
			"INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, betalingsbet, betalingsdage, kontonr, art, valuta,
			                     ordredate, levdate, fakturadate, ordrenr, fakturanr, sum, moms, momssats, status, konto_id,
			                     udskriv_til, sprog)
			 VALUES ('Variabel Kunde', 'Variabelvej 1', '8000', 'Aarhus', 'variabel@example.invalid', 'Netto', 8, 91881, 'DO', 'DKK',
			         '2026-12-01', '2026-12-01', '2026-12-01', $1, $2, 100, 25, 25, 3, $3, 'PDF', 'Dansk')
			 RETURNING id",
			[self::ORDER_NO, (string)self::ORDER_NO, (int)$debtor['id']]
		);
		self::$orderId = (int)$order['id'];
		CharacterizationEnv::rows(
			self::$tenant,
			"INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, momssats, procent)
			 VALUES ($1, 0, 'V1', 'Variabelvare', 'stk', 1, 1, 100.00, 0, 25, 100)",
			[self::$orderId]
		);
	}

	public static function tearDownAfterClass(): void
	{
		if (isset(self::$tenant) && self::$tenant) {
			pg_close(self::$tenant);
			self::$tenant = null;
			CharacterizationEnv::teardownTenant();
		}
	}

	public function testUnknownFieldsPrintWithoutADatabaseErrorAndKnownFieldsKeepTheirValues(): void
	{
		$res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_formularprint.php', [self::$orderId, 4, CharacterizationEnv::testDb(), 'PDF']);
		$all = $res['stdout'] . "\n" . $res['stderr'];
		$this->assertStringNotContainsString('does not exist', $all, 'no database error for an unknown field');
		$lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
		$json = $lines !== [] ? json_decode(end($lines), true) : null;
		$this->assertIsArray($json, "the print must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");
		$this->assertSame('OK', $json['returned']);
		$ps = implode('', array_filter($json['print_files'], fn(string $name): bool => str_ends_with($name, '.ps'), ARRAY_FILTER_USE_KEY));
		$this->assertStringStartsWith('%!', $ps);

		foreach (['(Ukendt1 eget_Ordre)', '(Ukendt2 ordre_findesikke)', '(Ukendt3 kunde_findesikke)'] as $text) {
			$this->assertStringContainsString($text, $ps, 'an unknown field prints its text as before');
		}
		$this->assertStringContainsString('(Kendt1 ' . self::OWN_NAME . ')', $ps);
		$this->assertStringContainsString('(Kendt2 ' . self::ORDER_NO . ')', $ps);
		$this->assertStringContainsString('(Kendt3 ' . self::OWN_CVR . ')', $ps);
		$this->assertStringContainsString('(Blandet ' . self::OWN_NAME . ' egen_Ordre)', $ps, 'a known field followed by an unknown one in the same text');
		$this->assertStringContainsString('(Variabelvare)', $ps);
	}
}
