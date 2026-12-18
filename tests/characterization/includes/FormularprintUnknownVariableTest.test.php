<?php
// tests/characterization/includes/FormularprintUnknownVariableTest.test.php
//
// SST-1178: a form layout writes a variable as $<table>_<field>, and the print (includes/formfunk.php) put the field
// name into SQL as a column name. A field that is no column of that table, such as $eget_Ordre, stopped every print
// with a database error box and an error mail, and the text printed as «eget_Ordre».
//
// Pins: an invoice whose layout has unknown fields ($eget_Ordre, $ordre_findesikke, $kunde_findesikke) prints without a
// database error, and those texts print as before, also after a known field in the same text; known fields on the same layout ($eget_firmanavn, $ordre_ordrenr,
// $eget_cvr, which the print reads from cvrnr) still print their values. $afdeling_note prints the department's note,
// and nothing when the order has no department or the department no note, also after another variable in the same
// text. $ansat_navn finds the employee named in the order's reference, also when the name has an apostrophe. The print runs in a child process
// (run_formularprint.php), as the browser print does, and the test reads the PostScript it wrote.
//
// Requires the characterization DB env - skips cleanly otherwise.
//
// History:
// 20261218 CL/MMR SST-1178 Created.
//                 Review: department notes and an employee reference with an apostrophe.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class FormularprintUnknownVariableTest extends TestCase
{
	/** @var resource|\PgSql\Connection */
	private static $tenant;
	private static int $debtorId;
	private static int $next = 8800;

	private const OWN_NAME = 'Eget Firma SST';
	private const OWN_CVR = '12345678';
	private const EMPLOYEE = "O'Neil Test";
	private const DEPARTMENT_NOTE = 'Afdelingsnote SST';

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
		$own = CharacterizationEnv::one(self::$tenant, "SELECT id FROM adresser WHERE art = 'S'");
		// the employee named in the order's reference ($ansat_...), and department 1 with a note ($afdeling_note)
		CharacterizationEnv::rows(self::$tenant, "INSERT INTO ansatte (konto_id, navn) VALUES ($1, $2)", [(int)$own['id'], self::EMPLOYEE]);
		CharacterizationEnv::rows(
			self::$tenant,
			"INSERT INTO grupper (beskrivelse, art, kodenr, box2, fiscal_year)
			 SELECT 'Afdeling 1', 'AFD', '1', $1, max(kodenr) FROM grupper WHERE art = 'RA'",
			[self::DEPARTMENT_NOTE]
		);
		CharacterizationEnv::rows(
			self::$tenant,
			"INSERT INTO formularer (formular, art, side, beskrivelse, justering, xa, ya, xb, str, color, font, fed, kursiv, sprog)
			 VALUES (4, 2, 'A', 'Ukendt1 \$eget_Ordre', 'V', 20, 150, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Ukendt2 \$ordre_findesikke', 'V', 20, 145, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Ukendt3 \$kunde_findesikke', 'V', 20, 140, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Kendt1 \$eget_firmanavn', 'V', 20, 135, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Kendt2 \$ordre_ordrenr', 'V', 20, 130, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Kendt3 \$eget_cvr', 'V', 20, 125, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Blandet \$eget_firmanavn \$egen_Ordre', 'V', 20, 120, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Afd \$ordre_ordrenr \$afdeling_note', 'V', 20, 115, 0, 10, 0, 'Helvetica', '', '', 'Dansk'),
			        (4, 2, 'A', 'Ref \$ansat_navn', 'V', 20, 110, 0, 10, 0, 'Helvetica', '', '', 'Dansk')"
		);
		$dg = CharacterizationEnv::one(self::$tenant, "SELECT kodenr FROM grupper WHERE art = 'DG' ORDER BY kodenr LIMIT 1");
		$debtor = CharacterizationEnv::one(
			self::$tenant,
			"INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, email, art, gruppe, betalingsbet, betalingsdage)
			 VALUES (91881, 'Variabel Kunde', 'Variabelvej 1', '8000', 'Aarhus', 'variabel@example.invalid', 'D', $1, 'Netto', 8)
			 RETURNING id",
			[$dg ? (int)$dg['kodenr'] : 1]
		);
		self::$debtorId = (int)$debtor['id'];
	}

	/** An invoice with the given department (0 = none), with the employee as the order's reference. */
	private function invoice(int $afd): int
	{
		$nr = ++self::$next;
		$order = CharacterizationEnv::one(
			self::$tenant,
			"INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, betalingsbet, betalingsdage, kontonr, art, valuta,
			                     ordredate, levdate, fakturadate, ordrenr, fakturanr, sum, moms, momssats, status, konto_id,
			                     udskriv_til, sprog, afd, ref)
			 VALUES ('Variabel Kunde', 'Variabelvej 1', '8000', 'Aarhus', 'variabel@example.invalid', 'Netto', 8, 91881, 'DO', 'DKK',
			         '2026-12-01', '2026-12-01', '2026-12-01', $1, $2, 100, 25, 25, 3, $3, 'PDF', 'Dansk', $4, $5)
			 RETURNING id",
			[$nr, (string)$nr, self::$debtorId, $afd, self::EMPLOYEE]
		);
		CharacterizationEnv::rows(
			self::$tenant,
			"INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, momssats, procent)
			 VALUES ($1, 0, 'V1', 'Variabelvare', 'stk', 1, 1, 100.00, 0, 25, 100)",
			[(int)$order['id']]
		);
		return (int)$order['id'];
	}

	/** The PostScript the browser print wrote for the invoice, after checking it raised no database error. */
	private function printed(int $orderId): string
	{
		$res = CharacterizationEnv::runChild(__DIR__ . '/../support/run_formularprint.php', [$orderId, 4, CharacterizationEnv::testDb(), 'PDF']);
		$all = $res['stdout'] . "\n" . $res['stderr'];
		$this->assertDoesNotMatchRegularExpression('/does not exist|syntax error|Query failed/', $all, 'no database error on the way');
		$lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
		$json = $lines !== [] ? json_decode(end($lines), true) : null;
		$this->assertIsArray($json, "the print must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");
		$this->assertSame('OK', $json['returned']);
		$ps = implode('', array_filter($json['print_files'], fn(string $name): bool => str_ends_with($name, '.ps'), ARRAY_FILTER_USE_KEY));
		$this->assertStringStartsWith('%!', $ps);
		return $ps;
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
		$ps = $this->printed($this->invoice(0));

		foreach (['(Ukendt1 eget_Ordre)', '(Ukendt2 ordre_findesikke)', '(Ukendt3 kunde_findesikke)'] as $text) {
			$this->assertStringContainsString($text, $ps, 'an unknown field prints its text as before');
		}
		$this->assertStringContainsString('(Kendt1 ' . self::OWN_NAME . ')', $ps);
		$this->assertStringContainsString('(Kendt2 ' . (self::$next) . ')', $ps);
		$this->assertStringContainsString('(Kendt3 ' . self::OWN_CVR . ')', $ps);
		$this->assertStringContainsString('(Blandet ' . self::OWN_NAME . ' egen_Ordre)', $ps, 'a known field followed by an unknown one in the same text');
		$this->assertStringContainsString('(Ref ' . self::EMPLOYEE . ')', $ps, 'the employee is found although the name has an apostrophe');
		$this->assertStringContainsString('(Variabelvare)', $ps);
	}

	public function testTheDepartmentNotePrintsOnlyWhenTheDepartmentHasOne(): void
	{
		$withNote = $this->printed($this->invoice(1));
		$this->assertStringContainsString('(Afd ' . self::$next . ' ' . self::DEPARTMENT_NOTE . ')', $withNote);

		foreach (array('no department' => 0, 'a department without a row' => 2) as $case => $afd) {
			$ps = $this->printed($this->invoice($afd));
			$this->assertMatchesRegularExpression('/\(Afd ' . self::$next . ' ?\)/', $ps, "$case: the note is blank after the order number");
			$this->assertStringNotContainsString('afdeling_note', $ps, "$case: the variable's name is not printed");
		}
	}
}
