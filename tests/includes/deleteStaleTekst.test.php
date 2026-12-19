<?php
// 20261210 CL/ASR Created: deleteStaleTekst() (includes/opdat_func/deleteStaleTekst.php) also matches an old text as findtekst() stores it on a LATIN9 installation.
//                 On UTF-8 it sends the same query as before.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The connection of a LATIN9 installation speaks LATIN9 (db_connect() in includes/db_query.php), and findtekst() converts a
 * text from tekster.csv or tekster_keyed.tsv to ISO-8859-1 before it stores the row (includes/stdFunc/findTxt.php). The old
 * texts in includes/betweenUpdates.php are UTF-8: sent as they are, "ø" arrived as "Ã¸" and a stale row with a Danish
 * letter was never removed there. Each test runs in a process of its own with stubbed database functions.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class deleteStaleTekst extends TestCase
{
	/** @return array<int, string> the queries the helper sent */
	private static function run_(?string $encoding, callable $call): array
	{
		if ($encoding === null) {
			unset($GLOBALS['db_encode']);
		} else {
			$GLOBALS['db_encode'] = $encoding;
		}
		$GLOBALS['deleteStaleTekstQueries'] = array();
		if (!function_exists('db_modify')) {
			eval('function db_modify($q, $spor = "") { $GLOBALS["deleteStaleTekstQueries"][] = $q; return true; }');
		}
		if (!function_exists('db_escape_string')) {
			eval('function db_escape_string($s) { return str_replace("\'", "\'\'", (string) $s); }');
		}
		require_once __DIR__ . '/../../includes/opdat_func/deleteStaleTekst.php';
		$call();
		return $GLOBALS['deleteStaleTekstQueries'];
	}

	/** What findtekst() stores on a LATIN9 installation for a UTF-8 text of the files. */
	private static function stored(string $utf8): string
	{
		return mb_convert_encoding($utf8, 'ISO-8859-1', 'UTF-8');
	}

	public function testOnUtf8TheQueryIsAsBefore(): void
	{
		$q = self::run_('UTF8', function () {
			deleteStaleTekst('help.ks.field.linjeantal.text', array('Hvor mange posteringer der vises pr. side. Skriv et tal.', "Bla med pilene ved siden av, it's ok."));
			deleteStaleTekst(7031, 'Gør al tekst ca. 11 % større.', 1);
			deleteStaleTekst(array(5040, 5046), array('Tast CVR-nr. efterfulgt', 'Indtast år'), null, true);
		});
		self::assertSame(array(
			"delete from tekster where tekst_key = 'help.ks.field.linjeantal.text' and (tekst = 'Hvor mange posteringer der vises pr. side. Skriv et tal.' or tekst = 'Bla med pilene ved siden av, it''s ok.')",
			"delete from tekster where tekst_id = '7031' and sprog_id = '1' and (tekst = 'Gør al tekst ca. 11 % større.')",
			"delete from tekster where tekst_id between '5040' and '5046' and (left(tekst, 23) = 'Tast CVR-nr. efterfulgt' or left(tekst, 10) = 'Indtast år')",
		), $q);
	}

	public function testOnLatin9ATextWithDanishLettersIsAlsoMatchedAsFindtekstStoresIt(): void
	{
		$old = 'Gør al tekst ca. 11 % større. Browserens egen zoom virker oveni.';
		$q = self::run_('LATIN9', function () use ($old) {
			deleteStaleTekst(7031, array($old, 'Plain English text.'));
		});
		self::assertCount(1, $q);
		self::assertSame("delete from tekster where tekst_id = '7031' and (tekst = '" . self::stored($old) . "' or tekst = '$old' or tekst = 'Plain English text.')", $q[0]);
		// the stored form is one byte per letter: ø is 0xF8
		self::assertStringContainsString("G\xF8r al tekst", $q[0]);
	}

	public function testOnLatin9AnAsciiTextIsMatchedOnceAsBefore(): void
	{
		$q = self::run_('LATIN9', function () {
			deleteStaleTekst('pool.contra.auto_help', array('Systemdata &#8658 Kontoplan', 'Print'), 3);
		});
		self::assertSame(array("delete from tekster where tekst_key = 'pool.contra.auto_help' and sprog_id = '3' and (tekst = 'Systemdata &#8658 Kontoplan' or tekst = 'Print')"), $q);
	}

	/** left() counts characters: one per byte on a LATIN9 connection, for each of the two forms. */
	public function testOnLatin9APrefixCountsTheCharactersOfEachForm(): void
	{
		$q = self::run_('LATIN9', function () {
			deleteStaleTekst(array(5040, 5046), array('Indtast år', 'Tast CVR-nr.'), null, true);
		});
		self::assertSame(array("delete from tekster where tekst_id between '5040' and '5046' and (left(tekst, 10) = '" . self::stored('Indtast år')
			. "' or left(tekst, 11) = 'Indtast år' or left(tekst, 12) = 'Tast CVR-nr.')"), $q);
	}

	/** A sign outside ISO-8859-1 (the en dash) is stored as findtekst() converts it, and matched that way. */
	public function testOnLatin9ASignOutsideLatin1IsMatchedAsConverted(): void
	{
		$old = 'Periode: 01-01-2026 – 31-12-2026';
		$q = self::run_('LATIN9', function () use ($old) {
			deleteStaleTekst('help.x', $old);
		});
		self::assertSame("delete from tekster where tekst_key = 'help.x' and (tekst = 'Periode: 01-01-2026 ? 31-12-2026' or tekst = '$old')", $q[0]);
	}

	/** Without $db_encode findtekst() converts as on LATIN9 ($db_encode != "UTF8"), so the helper matches both forms too. */
	public function testWithoutAnEncodingBothFormsAreMatchedAsFindtekstWouldStore(): void
	{
		$q = self::run_(null, function () {
			deleteStaleTekst(7021, 'Flyttet hertil fra Indstillinger.');
			deleteStaleTekst(7022, 'Åbn');
		});
		self::assertSame("delete from tekster where tekst_id = '7021' and (tekst = 'Flyttet hertil fra Indstillinger.')", $q[0]);
		self::assertSame("delete from tekster where tekst_id = '7022' and (tekst = '" . self::stored('Åbn') . "' or tekst = 'Åbn')", $q[1]);
	}

	public function testNothingIsSentWithoutOldTexts(): void
	{
		self::assertSame(array(), self::run_('LATIN9', function () {
			deleteStaleTekst(7031, array());
		}));
	}
}
