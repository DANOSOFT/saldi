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

	private function value($text, string $charset): string
	{
		self::assertTrue(function_exists('orderNoteTextareaValue'), 'debitor/orderIncludes/orderNoteText.php does not define orderNoteTextareaValue()');
		return orderNoteTextareaValue($text, $charset);
	}

	/**
	 * Decodes the value the way a browser fills a textarea, so the test can compare what the user sees.
	 */
	private function shown(string $html, string $charset): string
	{
		return html_entity_decode($html, ENT_QUOTES | ENT_HTML5, $charset);
	}

	public function testMarkupInTheNoteIsPrintedAsText(): void
	{
		$note = "Ring på <b>klokken</b> & stil \"pakken\" ved Anne's dør\n</textarea><i>x</i>";
		$html = $this->value($note, 'UTF-8');

		self::assertStringNotContainsString('<', $html);
		self::assertStringNotContainsString('>', $html);
		self::assertStringNotContainsString('"', $html);
		self::assertStringNotContainsString("'", $html);
		self::assertSame($note, $this->shown($html, 'UTF-8'), 'the user sees the note exactly as stored');
	}

	public function testDanishLettersKeepTheirBytesOnUtf8(): void
	{
		$note = 'Æble, øl og å & co';
		self::assertSame('Æble, øl og å &amp; co', $this->value($note, 'UTF-8'));
	}

	public function testDanishLettersKeepTheirBytesOnLatin9(): void
	{
		// A LATIN9 install stores æøå as single bytes and online.php sets $charset to ISO-8859-1.
		$note = "\xC6ble, \xF8l og \xE5 <b>& co</b>";
		$html = $this->value($note, 'ISO-8859-1');

		self::assertSame("\xC6ble, \xF8l og \xE5 &lt;b&gt;&amp; co&lt;/b&gt;", $html);
		self::assertSame($note, $this->shown($html, 'ISO-8859-1'));
	}

	public function testAnEntityAlreadyInTheNoteIsShownAsBefore(): void
	{
		// api/rest_api.php stores shop notes with &#39; for an apostrophe (ShopOrderHtmlEntityTest).
		self::assertSame('Ring &#39;n &amp; kom', $this->value('Ring &#39;n & kom', 'UTF-8'));
		self::assertSame("Ring 'n & kom", $this->shown($this->value('Ring &#39;n & kom', 'UTF-8'), 'UTF-8'));
	}

	public function testANamedHtml5EntityAlreadyInTheNoteIsShownAsBefore(): void
	{
		// Without the fix the browser showed &apos; as an apostrophe; the escaped value must show the same.
		foreach (array('UTF-8', 'ISO-8859-1') as $charset) {
			$html = $this->value('Ring &apos;n &nbsp;&eacute; & kom', $charset);
			self::assertSame('Ring &apos;n &nbsp;&eacute; &amp; kom', $html, $charset);
			self::assertSame($this->shown('Ring &apos;n &nbsp;&eacute; & kom', $charset), $this->shown($html, $charset), $charset);
		}
	}

	public function testAnInvalidUtf8ByteDoesNotEmptyTheField(): void
	{
		// The field is saved again on the next submit, so an empty value would wipe the note.
		$html = $this->value("Pakke \xE5 <b>", 'UTF-8');
		self::assertStringStartsWith('Pakke ', $html);
		self::assertStringEndsWith(' &lt;b&gt;', $html);
	}

	public function testAnEmptyNoteGivesAnEmptyField(): void
	{
		self::assertSame('', $this->value(null, 'UTF-8'));
		self::assertSame('', $this->value('', 'ISO-8859-1'));
	}

	public function testBothNoteFieldsOnTheOrderPagePrintTheEscapedValue(): void
	{
		$src = file_get_contents(self::PAGE);
		self::assertNotFalse($src, 'could not read debitor/ordre.php');

		self::assertSame(2, preg_match_all("/<textarea[^\\n]*name='orderNoteText'/", $src), 'expected two orderNoteText fields');
		self::assertSame(0, preg_match('/\. *\$orderNoteText *\. *"<\/textarea>/', $src), 'an orderNoteText field prints the raw note');
		self::assertSame(2, preg_match_all("/name='orderNoteText'[^\\n]*orderNoteTextareaValue\\(\\\$orderNoteText, \\\$charset\\) \\. \"<\\/textarea>\"/", $src), 'both fields print orderNoteTextareaValue($orderNoteText, $charset)');
		self::assertStringContainsString("include_once(__DIR__ . '/orderIncludes/orderNoteText.php');", $src);
	}
}
