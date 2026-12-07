<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261207 CL/MMR SST-1095 Pins that "Bemærkning til ordre" (ordrer.notes) is escaped when the order page
//                 (debitor/ordre.php) writes it into its two orderNoteText text fields.
//                 The note can come from a webshop, so it is printed as text with the page's charset, and
//                 a note that already holds an entity (the shop API stores &#39;) is shown as before.
//                 ordre.php opens a session and a database connection when included, so the helper is
//                 loaded on its own and the page source is checked to print both fields through it.
//                 A stored named HTML5 entity (&apos;) is shown as the character, not as the entity text (Codex round 1).
//                 Only < and > are escaped, so every character reference the browser decodes in a textarea,
//                 also one without a trailing semicolon (&eacute, &#39), and every byte are shown as before (Codex round 2).
final class OrderNoteTextEscapeTest extends TestCase
{
	private const PAGE = __DIR__ . '/../../../debitor/ordre.php';
	private const HELPER = __DIR__ . '/../../../debitor/orderIncludes/orderNoteText.php';

	public static function setUpBeforeClass(): void
	{
		if (is_file(self::HELPER)) {
			require_once self::HELPER;
		}
	}

	private function value($text): string
	{
		self::assertTrue(function_exists('orderNoteTextareaValue'), 'debitor/orderIncludes/orderNoteText.php does not define orderNoteTextareaValue()');
		return orderNoteTextareaValue($text);
	}

	public function testMarkupInTheNoteCannotEndTheTextField(): void
	{
		$note = "Ring på <b>klokken</b> & stil \"pakken\" ved Anne's dør\n</textarea><i>x</i></TEXTAREA >";
		$html = $this->value($note);

		self::assertStringNotContainsString('<', $html, 'a < in the output could start </textarea>');
		self::assertStringNotContainsString('>', $html);
		self::assertSame("Ring på &lt;b&gt;klokken&lt;/b&gt; & stil \"pakken\" ved Anne's dør\n&lt;/textarea&gt;&lt;i&gt;x&lt;/i&gt;&lt;/TEXTAREA &gt;", $html);
	}

	public function testDanishLettersKeepTheirBytesOnUtf8AndLatin9(): void
	{
		self::assertSame('Æble, øl og å & co &lt;b&gt;', $this->value('Æble, øl og å & co <b>'));
		// A LATIN9 install stores æøå (and €, 0xA4) as single bytes.
		self::assertSame("\xC6ble, \xF8l og \xE5 \xA4 &lt;b&gt;", $this->value("\xC6ble, \xF8l og \xE5 \xA4 <b>"));
	}

	/**
	 * Inside a textarea the browser decodes character references and treats nothing but </textarea as markup.
	 * Leaving & as it is therefore shows every stored reference exactly as before the fix, including the forms
	 * without a trailing semicolon that htmlspecialchars(..., false) would have escaped.
	 */
	public function testCharacterReferencesInTheNoteAreLeftForTheBrowserAsBefore(): void
	{
		foreach (array(
			'Ring &#39;n & kom',        // the shop API's apostrophe (ShopOrderHtmlEntityTest)
			'Ring &apos;n &nbsp;&eacute;', // named HTML5 references (Codex round 1)
			'Caf&eacute lukker',        // named reference without semicolon (Codex round 2)
			'Ring &#39 n &amp &lt &gt', // numeric and legacy named references without semicolon
			'&bogus; & &; &#;',         // not references: the browser shows them as typed, as before
		) as $note) {
			self::assertSame($note, $this->value($note), $note);
		}
	}

	public function testAReferenceNextToAnEscapedBracketKeepsItsMeaning(): void
	{
		// The inserted &lt; starts its own reference, so a reference before it ends where it did before.
		self::assertSame('&lt&lt; &amp&gt; a&&lt;b', $this->value('&lt< &amp> a&<b'));
	}

	public function testAnInvalidByteIsLeftAsItIs(): void
	{
		// No charset check, so the field is never emptied (it is saved again on the next submit).
		self::assertSame("Pakke \xE5 \xFF &lt;b&gt;", $this->value("Pakke \xE5 \xFF <b>"));
	}

	public function testAnEmptyNoteGivesAnEmptyField(): void
	{
		self::assertSame('', $this->value(null));
		self::assertSame('', $this->value(''));
	}

	public function testBothNoteFieldsOnTheOrderPagePrintTheEscapedValue(): void
	{
		$src = file_get_contents(self::PAGE);
		self::assertNotFalse($src, 'could not read debitor/ordre.php');

		self::assertSame(2, preg_match_all("/<textarea[^\\n]*name='orderNoteText'/", $src), 'expected two orderNoteText fields');
		self::assertSame(0, preg_match('/\. *\$orderNoteText *\. *"<\/textarea>/', $src), 'an orderNoteText field prints the raw note');
		self::assertSame(2, preg_match_all("/name='orderNoteText'[^\\n]*orderNoteTextareaValue\\(\\\$orderNoteText\\) \\. \"<\\/textarea>\"/", $src), 'both fields print orderNoteTextareaValue($orderNoteText)');
		self::assertStringContainsString("include_once(__DIR__ . '/orderIncludes/orderNoteText.php');", $src);
	}
}
