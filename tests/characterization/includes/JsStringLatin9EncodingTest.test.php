<?php
// 20261218 CL/MMR SST-1163 jsString() reads LATIN9 text as Windows-1252 (browser text, findtekst()), and as ISO-8859-15 only when the caller says so.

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
	public function testBrowserTextKeepsItsCharacters(string $databaseText, string $expected): void
	{
		$js = jsString(array($databaseText));
		self::assertSame($expected, json_decode($js, true));
		self::assertMatchesRegularExpression('/^[\x20-\x7e]+$/', $js, 'the literal stays ASCII');
	}

	public function testPartsAreJoinedAfterConversion(): void
	{
		self::assertSame('Omdøb SN–01?', json_decode(jsString(array("Omd\xf8b ", "SN\x9601", '?')), true));
	}

	public function testFindtekstLatin1TextReadsTheSame(): void
	{
		// findtekst() on master gives ISO-8859-1 on a LATIN9 regnskab; ½ (0xBD) must not turn into œ.
		self::assertSame('½ år', json_decode(jsString(array(mb_convert_encoding('½ år', 'ISO-8859-1', 'UTF-8'))), true));
	}

	public function testIso885915TextWhenTheCallerSaysSo(): void
	{
		$lookupText = mb_convert_encoding('Pære €', 'ISO-8859-15', 'UTF-8');
		self::assertSame('Pære €', json_decode(jsString(array($lookupText), 'ISO-8859-15'), true));
	}

	public function testUtf8DatabaseIsNotConverted(): void
	{
		$GLOBALS['db_encode'] = 'UTF8';
		self::assertSame('€ – ’ æøå', json_decode(jsString(array('€ – ’ æøå'), 'ISO-8859-15'), true));
	}

	public function testScriptBreakingCharactersAreEscaped(): void
	{
		$js = jsString(array("</script>'\"&"));
		self::assertStringNotContainsString('<', $js);
		self::assertStringNotContainsString("'", $js);
		self::assertSame("</script>'\"&", json_decode($js, true));
	}
}
