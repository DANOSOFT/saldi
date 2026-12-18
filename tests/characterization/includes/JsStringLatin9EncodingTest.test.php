<?php
// 20261218 CL/MMR SST-1163 jsString() on LATIN9: browser text with 'Windows-1252', catalogue text (ISO-8859-15) by default, and the serial number dialogs.

namespace JsStringLatin9Fixture {

	/** findtekst() on a LATIN9 regnskab: the Danish fallback as ISO-8859-1 (includes/stdFunc/findTxt.php). */
	function findtekst($text, $sprogId = 1)
	{
		return mb_convert_encoding(substr((string)$text, strpos((string)$text, '|') + 1), 'ISO-8859-1', 'UTF-8');
	}
}

namespace Saldi\Tests\JsStringLatin9 {

	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;

	require_once dirname(__DIR__, 3) . '/includes/stdFunc/jsString.php';

	final class JsStringLatin9EncodingTest extends TestCase
	{
		private $savedEncoding;

		protected function setUp(): void
		{
			$this->savedEncoding = $GLOBALS['db_encode'] ?? null;
			$GLOBALS['db_encode'] = 'LATIN9';
		}

		protected function tearDown(): void
		{
			$GLOBALS['db_encode'] = $this->savedEncoding;
		}

		/**
		 * Text the browser sent on an ISO-8859-1 page is Windows-1252: € is 0x80, – 0x96, ’ 0x92.
		 *
		 * @return array<string, array{0: string, 1: string}> Database bytes and the text the dialog must show.
		 */
		public static function browserTexts(): array
		{
			return [
				'euro' => ["\x80 100", '€ 100'],
				'en dash' => ["SN\x9601", 'SN–01'],
				'right quote' => ["kundens\x92", 'kundens’'],
				'Danish letters' => ["\xe6\xf8\xe5", 'æøå'],
				'currency sign and half' => ["\xa4 \xbd", '¤ ½'],
			];
		}

		#[DataProvider('browserTexts')]
		public function testBrowserTextKeepsItsCharactersWithWindows1252(string $databaseText, string $expected): void
		{
			$js = jsString(array($databaseText), 'Windows-1252');
			self::assertSame($expected, json_decode($js, true));
			self::assertMatchesRegularExpression('/^[\x20-\x7e]+$/', $js, 'the literal stays ASCII');
		}

		public function testPartsAreJoinedAfterConversion(): void
		{
			self::assertSame('Omdøb SN–01?', json_decode(jsString(array("Omd\xf8b ", "SN\x9601", '?'), 'Windows-1252'), true));
		}

		public function testFindtekstLatin1TextReadsTheSameAsWindows1252(): void
		{
			self::assertSame('½ år', json_decode(jsString(array(mb_convert_encoding('½ år', 'ISO-8859-1', 'UTF-8')), 'Windows-1252'), true));
		}

		/** Codex r2: catalogue item numbers are stored as ISO-8859-15 and reach stock count, cost, delivery and shop-sync dialogs. */
		public function testCatalogueTextStaysIso885915ByDefault(): void
		{
			$itemNo = mb_convert_encoding('P€ŠŒŽŸ', 'ISO-8859-15', 'UTF-8');
			self::assertSame('50a4a6bcb4be', bin2hex($itemNo));
			self::assertSame('varenr: P€ŠŒŽŸ', json_decode(jsString(array('varenr: ', $itemNo)), true));
			self::assertSame(jsString(array($itemNo)), jsString(array($itemNo), 'ISO-8859-15'));
		}

		public function testUtf8DatabaseIsNotConverted(): void
		{
			$GLOBALS['db_encode'] = 'UTF8';
			self::assertSame('€ – ’ æøå', json_decode(jsString(array('€ – ’ æøå'), 'Windows-1252'), true));
			self::assertSame('€ – ’ æøå', json_decode(jsString(array('€ – ’ æøå')), true));
		}

		public function testScriptBreakingCharactersAreEscaped(): void
		{
			$js = jsString(array("</script>'\"&"), 'Windows-1252');
			self::assertStringNotContainsString('<', $js);
			self::assertStringNotContainsString("'", $js);
			self::assertSame("</script>'\"&", json_decode($js, true));
		}

		/**
		 * The real rename/delete dialogs of lager/lister/serialnumber.php for a serial number typed in the browser.
		 *
		 * @return array{prompt: string, rename: string, delete: string} The texts the browser shows.
		 */
		private static function serialDialogs(string $serialNumber): array
		{
			$source = file_get_contents(dirname(__DIR__, 3) . '/lager/lister/serialnumber.php');
			self::assertNotFalse($source);
			$start = strpos($source, "'metaColumn' => (substr(\$rettigheder,1,1) && !\$mb62_readonly) ? function (\$row) {");
			self::assertNotFalse($start, 'the serial number dialogs are gone');
			$start = strpos($source, 'function ($row) {', $start);
			$end = strpos($source, "} : NULL,", $start);
			self::assertNotFalse($end);
			$closure = eval('namespace JsStringLatin9Fixture; return ' . substr($source, $start, $end + 1 - $start) . ';');
			$GLOBALS['sprog_id'] = 1;
			$html = $closure(array('salgs_ordre' => '', 'serienr' => $serialNumber, 'id' => 7, 'vare_id' => 3));
			self::assertSame(1, preg_match('/prompt\((.*?)\);/', $html, $prompt));
			self::assertSame(1, preg_match('/if \(confirm\((.*?)\+name\+/', $html, $rename));
			self::assertSame(1, preg_match('/if \(confirm\(([^+]*?)\)\) \{\s*document\.getElementsByName\(\'rename\'\)\[0\]\.form\.submit\(\);\s*\} else \{\s*document\.getElementsByName\(\'delete\'\)/', $html, $delete));
			$read = static function (string $attributeText): string {
				return json_decode(html_entity_decode($attributeText, ENT_QUOTES, 'UTF-8'), true, 512, JSON_THROW_ON_ERROR);
			};
			return array('prompt' => $read($prompt[1]), 'rename' => $read($rename[1]), 'delete' => $read($delete[1]));
		}

		public function testSerialNumberDialogsShowTheTypedCharacters(): void
		{
			$dialogs = self::serialDialogs("SN\x96\x80\x9201");
			self::assertSame("Hvad skal serienummeret omdøbes til?\nSerienummer: SN–€’01", $dialogs['prompt']);
			self::assertSame('Omdøb SN–€’01 til ', $dialogs['rename']);
			self::assertSame('Slet SN–€’01?', $dialogs['delete']);
		}
	}
}
