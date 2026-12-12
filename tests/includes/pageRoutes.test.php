<?php
// 20261209 CL/ASR Created: a finance page of the shell's route table (includes/stdFunc/pageRoutes.php) has a label that is a text and a parent that is a page of the table.
//                 Kontospecifikation is not named by half a sentence, and Dokumenter til kladden has its entry under the cash journal.
// 20261210 CL/ASR Momsperioder hangs under Indstillinger > Regnskabsår (the settings module), where it is opened from; a parent may be a page's variant (?s=).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * page_auto_breadcrumb() (includes/stdFunc/pageChrome.php) reads the table: a page's label is 'id|Danish' (a number of
 * importfiler/tekster.csv or a key of importfiler/tekster_keyed.tsv) or '|Text', and 'p' is the page it hangs under.
 */
final class pageRoutes extends TestCase
{
	/** @return array<string, mixed> */
	private static function table(): array
	{
		return require __DIR__ . '/../../includes/stdFunc/pageRoutes.php';
	}

	/**
	 * @return array<string, array<int, string>> the rows of a tab-separated text file by their first field
	 */
	private static function rows(string $file): array
	{
		$rows = array();
		foreach ((array) file(__DIR__ . '/../../importfiler/' . $file) as $line) {
			$fields = explode("\t", rtrim((string) $line, "\r\n"));
			$rows[$fields[0]] = $fields;
		}
		return $rows;
	}

	/**
	 * The last crumb of Kontospecifikation read "Specifikation for": text 1196 is the first half of the page's heading, which
	 * the account follows there. The shell's back chip showed the same half sentence on the pages opened from it. The route is
	 * named by the page's own name, a text that already exists in all three languages; 1196 stays the heading's text.
	 */
	public function testKontospecifikationIsNamedByItsOwnName(): void
	{
		$pages = self::table()['pages'];
		self::assertSame('help.ksp.name|Kontospecifikation', $pages['finans/kontospec.php']['l']);
		self::assertSame('/finans/regnskab.php', $pages['finans/kontospec.php']['p']);
		$text = self::rows('tekster_keyed.tsv')['help.ksp.name'] ?? array();
		self::assertSame(array('help.ksp.name', 'Kontospecifikation', 'Account specification', 'Kontospesifikasjon'), $text);
		foreach ($pages as $page => $entry) {
			self::assertStringNotContainsString('Specifikation for', (string) $entry['l'], $page . ' is named by half a sentence');
			self::assertStringStartsNotWith('1196|', (string) $entry['l'], $page);
		}
		// the page's own heading keeps its text
		$heading = (string) file_get_contents(__DIR__ . '/../../finans/kontospec.php');
		self::assertStringContainsString('findtekst(1196', $heading);
	}

	/**
	 * finans/journalDocuments.php had no entry, so its trail was the folder's module and the page's title ("Finans /
	 * Kassekladde"), without the journal list and without its own name. It hangs under the cash journal like the other
	 * pages opened from it, and is named by the text its own heading uses.
	 */
	public function testDokumenterTilKladdenHangsUnderTheCashJournal(): void
	{
		$pages = self::table()['pages'];
		self::assertSame(array('m' => 'finans', 'l' => '5430|Dokumenter til kladden', 'p' => '/finans/kassekladde.php'), $pages['finans/journalDocuments.php']);
		self::assertSame('/finans/kladdeliste.php', $pages['finans/kassekladde.php']['p']);
		self::assertSame('Dokumenter til kladden', self::rows('tekster.csv')['5430'][1] ?? null);
		$page = (string) file_get_contents(__DIR__ . '/../../finans/journalDocuments.php');
		self::assertStringContainsString("findtekst('5430|Dokumenter til kladden', \$sprog_id)", $page, 'the heading and the crumb use one text');
	}

	/**
	 * Every finance page of the table: its label's text exists and says what the fallback says, and its parent is a page of
	 * the table, so a crumb never shows a bare number, another text or a link to a page without a trail.
	 */
	public function testAFinancePagesLabelIsATextAndItsParentIsAPage(): void
	{
		$table = self::table();
		$csv = self::rows('tekster.csv');
		$tsv = self::rows('tekster_keyed.tsv');
		$checked = 0;
		foreach ($table['pages'] as $page => $entry) {
			if (strncmp((string) $page, 'finans/', 7) !== 0) {
				continue;
			}
			$checked++;
			// Momsperioder is opened from Indstillinger and hangs there (testMomsperioderHangsUnderRegnskabsaar)
			self::assertSame($page === 'finans/moms_periode.php' ? 'settings' : 'finans', $entry['m'], (string) $page);
			$parts = explode('|', (string) $entry['l'], 2);
			self::assertCount(2, $parts, $page . ": the label is 'id|Danish' or '|Text'");
			self::assertNotSame('', trim($parts[1]), $page . ' has no fallback text');
			if ($parts[0] !== '') {
				$row = ctype_digit($parts[0]) ? ($csv[$parts[0]] ?? null) : ($tsv[$parts[0]] ?? null);
				self::assertNotNull($row, $page . ': no text ' . $parts[0]);
				self::assertSame(trim((string) $row[1]), $parts[1], $page . ': the fallback is the Danish text');
				self::assertStringNotContainsString('%s', (string) $row[1], $page . ': a label takes no argument');
			}
			if ($entry['p'] !== '') {
				// the parent is a page of the table, or the variant of one that its query names (settingsSection.php?s=...)
				$parent = ltrim((string) $entry['p'], '/');
				if (!isset($table['pages'][$parent])) {
					$parent = (string) strtok($parent, '?');
				}
				self::assertArrayHasKey($parent, $table['pages'], $page . ' hangs under a page without an entry');
			}
		}
		self::assertGreaterThan(20, $checked);
	}

	/**
	 * Momsperioder is opened from Indstillinger > Regnskabsår (its button company.fiscal_years.vat_periods; the Finans menu has
	 * no entry for it), and its Tilbage goes back there. Its trail said Finans / Kladdeliste / Momsperioder, another module than
	 * the one the user came from. It hangs under the section as admin/backup.php hangs under Sikkerhedskopi: module 'settings'
	 * (the trail starts at Indstillinger itself, and the settings pages count it as one of theirs) and the section as parent.
	 */
	public function testMomsperioderHangsUnderRegnskabsaar(): void
	{
		$pages = self::table()['pages'];
		self::assertSame(array('m' => 'settings', 'l' => '3366|Momsperioder', 'p' => '/systemdata/settingsSection.php?s=company.fiscal_years'),
			$pages['finans/moms_periode.php']);
		self::assertSame('settings', $pages['admin/backup.php']['m'], 'the form it follows');
		self::assertStringStartsWith('/systemdata/settingsSection.php?s=', $pages['admin/backup.php']['p']);
		// the trail as page_auto_breadcrumb() walks it: a parent with a query is the variant whose 'q' it names
		$labels = array();
		$key = 'finans/moms_periode.php';
		for ($i = 0; $key !== '' && $i < 6; $i++) {
			self::assertArrayHasKey($key, $pages, 'a level of the trail without an entry');
			$entry = $pages[$key];
			if (isset($entry['q'])) {
				parse_str((string) parse_url('/' . $key, PHP_URL_QUERY), $query);
				self::assertSame($entry['q'], $query, $key . ': the variant answers its own query');
			}
			array_unshift($labels, explode('|', (string) $entry['l'], 2)[1]);
			$key = ltrim((string) $entry['p'], '/');
		}
		self::assertSame(array('Indstillinger', 'Finans', 'Regnskabsår', 'Momsperioder'), $labels);
		// the button that opens the page is that section's
		$defs = (string) file_get_contents(__DIR__ . '/../../systemdata/settingsDefinitions.php');
		self::assertMatchesRegularExpression("~'company\\.fiscal_years\\.vat_periods' => array\\([^)]*'href' => '\\.\\./finans/moms_periode\\.php'~", $defs);
	}
}
