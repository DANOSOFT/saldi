<?php

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The preview of the item import (systemdata/importer_varer.php, vis_data()): every cell of the uploaded file is shown
 * in a table before the import. A cell is text from the file (often a supplier's), so the page must show it as text,
 * never as HTML, on a UTF-8 and on a LATIN9 installation, in a column with a field name and in one without.
 *
 * The page runs as a child process (support/run_importer_varer_page.php) with the form its Vis button posts.
 *
 * History:
 * 20261216 CL/MMR SST-1059 Created: the preview escaped no cell.
 */
final class ImporterVarerPreviewTest extends CharacterizationTestCase
{
	/** @var list<string> */
	private static array $files = [];

	public static function tearDownAfterClass(): void
	{
		foreach (self::$files as $file) {
			if (is_file($file)) {
				unlink($file);
			}
		}
		parent::tearDownAfterClass();
	}

	/** The seeded session: CharacterizationEnv::sessionId() on master, the older harness's SESSION_ID constant on live. */
	private static function sessionId(): string
	{
		return method_exists(CharacterizationEnv::class, 'sessionId')
			? CharacterizationEnv::sessionId()
			: (string)constant(CharacterizationEnv::class . '::SESSION_ID');
	}

	/** A semicolon file in UTF-8, the file's charset the form names. */
	private static function csv(string $content): string
	{
		$file = tempnam(sys_get_temp_dir(), 'vareprev');
		file_put_contents($file, $content);
		chmod($file, 0644);
		self::$files[] = $file;
		return $file;
	}

	/**
	 * The preview's table rows as the browser gets them, read as UTF-8.
	 *
	 * @param list<string> $mapping
	 * @return string the HTML of the preview's data rows (the <tr>s after the column mapping row)
	 */
	private static function preview(string $csv, array $mapping, string $encode): string
	{
		$res = self::runChild('run_importer_varer_page.php', [$csv, self::sessionId(), implode(',', $mapping), 'all_products', 'UTF-8', '', 'preview', $encode]);
		self::assertStringContainsString('CHARTEST_PAGE_DONE', $res['stdout'], "the page ran to the end\nstderr: {$res['stderr']}");
		// the page's legacy floor (undefined POST keys, headers after output) is left alone; the escaping adds nothing
		self::assertStringNotContainsString('htmlspecialchars', $res['stderr'], "no warning from the escaping\nstderr: {$res['stderr']}");
		$html = $res['stdout'];
		if ($encode === 'LATIN9') {
			// includes/online.php: the charset a non-UTF8 page declares; UTF-8 bytes would turn into mojibake here
			$html = mb_convert_encoding($html, 'UTF-8', 'ISO-8859-1');
		}
		$start = strpos($html, 'TEST-1');
		self::assertNotFalse($start, "the preview shows the file's line\n$html");
		$rowStart = strrpos(substr($html, 0, $start), '<tr>');
		return substr($html, (int)$rowStart, (int)strpos($html, '</tr>', $start) - (int)$rowStart + 5);
	}

	/** @return list<array{string}> */
	public static function charsets(): array
	{
		return [['UTF8'], ['LATIN9']];
	}

	#[DataProvider('charsets')]
	public function testACellWithHtmlIsShownAsText(string $encode): void
	{
		$csv = self::csv("varenr;beskrivelse;salgspris;note\r\nTEST-1;<b>Fed tekst</b>;100;<i>kursiv</i> <u>understreg</u>\r\n");
		$row = self::preview($csv, ['varenr', 'beskrivelse', 'salgspris_excl_moms', ''], $encode);

		self::assertStringNotContainsString('<b>', $row, 'a column with a field name shows no markup from the file');
		self::assertStringNotContainsString('<i>', $row, 'a column without a field name shows no markup from the file');
		self::assertStringNotContainsString('<u>', $row);
		self::assertStringContainsString('&lt;b&gt;Fed tekst&lt;/b&gt;&nbsp;</span>', $row, 'shown as text, angle brackets visible');
		self::assertStringContainsString('&lt;i&gt;kursiv&lt;/i&gt; &lt;u&gt;understreg&lt;/u&gt;&nbsp;</span>', $row);
		self::assertSame(4, substr_count($row, '<td'), 'one cell per column, as before');
	}

	#[DataProvider('charsets')]
	public function testOrdinaryTextLooksTheSame(string $encode): void
	{
		$csv = self::csv("varenr;beskrivelse;salgspris;note\r\nTEST-1;Æble & pære 'Øko' <3 år;1.499,95;Blå\r\n");
		$row = self::preview($csv, ['varenr', 'beskrivelse', 'salgspris_excl_moms', ''], $encode);
		$shown = html_entity_decode(strip_tags(str_replace('</td>', ' | ', $row)), ENT_QUOTES | ENT_HTML401, 'UTF-8');

		self::assertSame("TEST-1\u{a0} | Æble & pære 'Øko' <3 år\u{a0} | 1.499,95\u{a0} | Blå\u{a0} | ", $shown, 'the browser shows the cells as they are in the file');
		self::assertStringContainsString('Æble &amp; pære &#039;Øko&#039; &lt;3 år&nbsp;</span>', $row, 'æøå as characters, &, < and quotes as entities (a double quote inside a cell is already dropped by opdel())');
	}
}
