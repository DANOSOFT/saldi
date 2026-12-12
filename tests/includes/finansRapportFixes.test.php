<?php
// 20261209 CL/ASR Created: the report pages' fixes of 9 Dec 2026 stay in the source (request values, the include allow-list, encodings, CSV files, empty reports, Budget's clean-up).
// 20261210 CL/ASR Budget's clean-up of doubled rows runs before the empty rows go, and the grid reads a doubled cell's first row (BudgetDoubledCellSaveTest runs it).
// 20261210 CL/ASR Budget's clean-up passes over an empty row the save did not write, and the grid reads the rows with an amount first.
// 20261210 CL/ASR Merge with the base: a report's CSV is the user's own export of that report (finans_export_path('rapport', <report>), served by tempDownload.php as rapport.csv), and Kontrolspor's four texts go through rapportCsvText() (its own copy is gone).
// 20261210 CL/ASR Regnskab's statement counts accounts, not headings, for its empty line: a range of headings alone says so too (cmp-CR-06).
// 20261211 CL/ASR Merge with master: a currency sum account's rate is checked by master's SST-899 guard ((float) $kontokurs[$x] != 0), the same fix as ours' ($kontokurs[$x] ?: 100), which a stored "0.0000" got past.
// 20261211 CL/ASR Merge with master (SST-1073): Kontrolspor's fields reach rapportCsvText() through master's $csvField, one call for every field of the line.
// 20261211 CL/ASR Regnskab's statement says no postings when its range holds accounts that all total 0 in the period, and no accounts only when it holds none (rep661-empty-period-wording).

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Static checks of the finance report pages. What can run without a database runs elsewhere: the request helpers in
 * rapportHelpers.test.php, Kontokort and its CSV in kontokortCsv.test.php, the report form's account lists in
 * ui/finansForsideAccountRange.test.mjs.
 */
final class finansRapportFixes extends TestCase
{
	private static function source(string $path): string
	{
		return (string) file_get_contents(__DIR__ . '/../../' . $path);
	}

	/** The code of a file without its comment lines, so a history line cannot satisfy or break a check. */
	private static function code(string $path): string
	{
		return (string) preg_replace('~^\s*(//|#).*$~m', '', self::source($path));
	}

	public function testTheEmptyRowsTextsAreKeyedInThreeLanguages(): void
	{
		$rows = array();
		foreach (explode("\n", self::source('importfiler/tekster_keyed.tsv')) as $line) {
			if (strpos($line, 'fn.rapporter.') === 0) {
				$fields = explode("\t", $line);
				$rows[$fields[0]] = $fields;
			}
		}
		self::assertSame(array('fn.rapporter.no_accounts', 'Ingen konti i det valgte kontointerval.', 'No accounts in the chosen account range.', 'Ingen kontoer i det valgte kontointervallet.'),
			$rows['fn.rapporter.no_accounts'] ?? null);
		self::assertSame(array('fn.rapporter.no_postings', 'Ingen posteringer i den valgte periode.', 'No postings in the chosen period.', 'Ingen posteringer i den valgte perioden.'),
			$rows['fn.rapporter.no_postings'] ?? null);
	}

}
