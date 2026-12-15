<?php
// 20261209 CL/ASR Created: the report filter values pass only in the form the reports use, and the reports' texts are right for the CSV, a heading and a link.
// 20261212 CL/ASR (review, CodeRabbit) A source text with € keeps it on a LATIN9 company (ISO-8859-15, 0xA4).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../finans/rapport_includes/rapportHelpers.php';

/**
 * finans/rapport_includes/rapportHelpers.php. finans/rapport.php, finans/kontokort_standalone.php and
 * finans/kontokort_moms_standalone.php pass what they read from the form or the URL through the rapportRequest*()
 * functions before a report is built: the years went as they came into the reports' queries (SQL injection), and the
 * other values into their headings and links. The reports print the project code, the one free text, through
 * rapportHtmlText() and rapportUrlText(), and write database texts to their CSV files through rapportCsvText().
 */
final class rapportHelpers extends TestCase
{
	/** @var array<string, mixed> the globals the helpers read, as they were */
	private array $saved = array();

	protected function setUp(): void
	{
		foreach (array('db_encode', 'charset') as $name) {
			$this->saved[$name] = array_key_exists($name, $GLOBALS) ? array($GLOBALS[$name]) : null;
		}
	}

	protected function tearDown(): void
	{
		foreach ($this->saved as $name => $value) {
			if ($value === null) {
				unset($GLOBALS[$name]);
			} else {
				$GLOBALS[$name] = $value[0];
			}
		}
	}

	public function testTheReportTypeIsOneOfTheFormsOwnNames(): void
	{
		foreach (array('kontokort', 'kontokort_moms', 'kontokort_ubogfort', 'balance', 'resultat', 'regnskab', 'budget', 'lastYear',
			'momsangivelse', 'moms_transaktioner', 'moms_rubrik', 'moms_afstemning', 'moms_oss', 'saft', 'regnskabbasis', 'emballage') as $art) {
			self::assertSame($art, rapportRequestArt($art), "$art passes as it came");
		}
		self::assertSame('', rapportRequestArt('../../systemdata/kontoplan'), 'a path is no report type');
		self::assertSame('', rapportRequestArt('saft_old'));
		self::assertSame('', rapportRequestArt("kontokort'><script>"));
		self::assertSame('', rapportRequestArt(array('kontokort')));
		self::assertSame('', rapportRequestArt(null));
	}

	public function testAYearAMonthAndADayAreNumbers(): void
	{
		self::assertSame('2026', rapportRequestDatePart('2026', 9999));
		self::assertSame('01', rapportRequestDatePart('01', 31), 'the form sends 01; it stays 01');
		self::assertSame('12', rapportRequestDatePart(' 12 ', 12));
		self::assertSame('', rapportRequestDatePart("2026-01-01' or '1'='1", 9999), 'the SQL injection through aar_fra');
		self::assertSame('', rapportRequestDatePart('2026abc', 9999), 'a number with a tail passed checkdate() with a warning');
		self::assertSame('', rapportRequestDatePart('0', 31));
		self::assertSame('', rapportRequestDatePart('32', 31));
		self::assertSame('', rapportRequestDatePart(array('1'), 31));
		self::assertNull(rapportRequestDatePart(null, 31), 'a value that was not sent stays unset');

		$names = array(1 => 'januar', 2 => 'februar');
		self::assertSame('7', rapportRequestMonth('7', $names));
		self::assertSame('januar', rapportRequestMonth('januar', $names), 'a month name the reports still translate');
		self::assertSame('', rapportRequestMonth('januar', array()), 'the standalone pages get numbers only');
		self::assertSame('', rapportRequestMonth('13', $names));
		self::assertSame('', rapportRequestMonth("1'><b>", $names));
		self::assertNull(rapportRequestMonth(null, $names));
	}

	public function testAnAccountAnEmployeeAndADepartmentAreWholeNumbers(): void
	{
		self::assertSame('1000', rapportRequestBound('1000'));
		self::assertSame('0', rapportRequestBound('0'), 'department 0 is "postings without a department"');
		self::assertSame('', rapportRequestBound(''), 'no bound stays no bound');
		self::assertNull(rapportRequestBound(null));
		// Never "no bound", which would widen the report: '?' is a bound that matches nothing (kontoRangeSqlFragment()).
		self::assertSame('?', rapportRequestBound('1000 or 1=1'));
		self::assertSame('?', rapportRequestBound('0.5'));
		self::assertSame('?', rapportRequestBound("1'><script>alert(1)</script>"));
		self::assertSame('?', rapportRequestBound(array('1000')));
	}

	public function testAProjectCodeIsKeptAsItCame(): void
	{
		self::assertSame('??12', rapportRequestText('??12'), 'the wildcard for one character');
		self::assertSame('R&D', rapportRequestText('R&D'));
		self::assertSame('', rapportRequestText(array('x')));
		self::assertNull(rapportRequestText(null));
	}

	public function testTheProjectCodeIsSafeInAHeadingAndInALink(): void
	{
		$GLOBALS['charset'] = 'UTF-8';
		self::assertSame('a&#039;&quot;&gt;&lt;b&gt;&amp;x', rapportHtmlText("a'\"><b>&x"));
		self::assertSame('Blåbær', rapportHtmlText('Blåbær'));
		$GLOBALS['charset'] = 'ISO-8859-1';
		self::assertSame("Bl\xE5b\xE6r &lt;", rapportHtmlText("Bl\xE5b\xE6r <"), 'a LATIN9 company\'s letters are not dropped');

		self::assertSame('A12', rapportUrlText('A12'), 'a plain code is as before');
		self::assertSame('A12', rapportUrlText('A12', true));
		self::assertSame('%3F%3F12', rapportUrlText('??12'));
		self::assertSame('a%27%22%3E%26', rapportUrlText("a'\">&"));
		// A javascript: link is decoded once by the browser before it runs: the quote must still be encoded then.
		$inScript = rapportUrlText("a'x", true);
		self::assertSame('a%2527x', $inScript);
		self::assertSame('a%27x', rawurldecode($inScript), 'what the script sees');
		self::assertSame("a'x", rawurldecode(rawurldecode($inScript)), 'what the server gets');
	}

	public function testADatabaseTextForTheCsvFileIsIsoOnEitherKindOfCompany(): void
	{
		$GLOBALS['db_encode'] = 'UTF8';
		self::assertSame("K\xF8b af bl\xE5b\xE6r", rapportCsvText('Køb af blåbær'));
		// A LATIN9 company's text is ISO-8859-15 already; converting it "from UTF-8" made every æ, ø and å a question mark.
		$GLOBALS['db_encode'] = 'LATIN9';
		self::assertSame("K\xF8b af bl\xE5b\xE6r", rapportCsvText("K\xF8b af bl\xE5b\xE6r"));
		self::assertSame('1000', rapportCsvText(1000));
	}

	public function testATextFromASourceFileIsInTheCompanysEncoding(): void
	{
		$GLOBALS['db_encode'] = 'UTF8';
		self::assertSame('lagertransaktion - Køb', rapportSourceText('lagertransaktion - Køb'));
		$GLOBALS['db_encode'] = 'LATIN9';
		self::assertSame("lagertransaktion - K\xF8b", rapportSourceText('lagertransaktion - Køb'));
		self::assertSame("Service \xA4", rapportSourceText('Service €'), 'LATIN9 is ISO-8859-15: € is 0xA4, not ?');
	}
}
