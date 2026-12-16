<?php
// 20261216 CL/ASR Created: text_utf8() (includes/stdFunc/findTxtUtf8.php) makes every string in a value UTF-8 for json_encode().

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/stdFunc/findTxtUtf8.php';

/**
 * findtekst() and the database give a LATIN9 installation's text in ISO-8859-1, and json_encode() returns false on the
 * first "æ" in it. text_utf8() converts only a string that is not valid UTF-8, so a value that mixes ISO-8859-1 text with
 * UTF-8 text (findtekst_utf8(), the browser's own values) comes out right. Numbers, booleans and null pass through.
 */
final class textUtf8 extends TestCase
{
	public function testLatin1StringBecomesUtf8(): void
	{
		$this->assertSame('Rødgrød med fløde', text_utf8("R\xF8dgr\xF8d med fl\xF8de"));
		$this->assertSame('Æble Østers Ål', text_utf8("\xC6ble \xD8sters \xC5l"));
	}

	public function testUtf8AndAsciiAreLeftAsTheyAre(): void
	{
		$this->assertSame('Rødgrød', text_utf8('Rødgrød'));
		$this->assertSame('Kassekladde 42', text_utf8('Kassekladde 42'));
		$this->assertSame('', text_utf8(''));
	}

	public function testScalarsPassThrough(): void
	{
		$this->assertSame(42, text_utf8(42));
		$this->assertSame(1.5, text_utf8(1.5));
		$this->assertTrue(text_utf8(true));
		$this->assertNull(text_utf8(null));
	}

	public function testMixedArrayOfUtf8AndLatin1KeepsKeys(): void
	{
		$value = array(
			'title' => "Bilag til gennemsyn \xE6ndret",
			'label' => 'Beløb',
			'rows'  => array(array('id' => 7, 'text' => "K\xF8b af papir", 'paid' => false), array('id' => 8, 'text' => null)),
			3       => "\xC5bn",
		);
		$this->assertSame(array(
			'title' => 'Bilag til gennemsyn ændret',
			'label' => 'Beløb',
			'rows'  => array(array('id' => 7, 'text' => 'Køb af papir', 'paid' => false), array('id' => 8, 'text' => null)),
			3       => 'Åbn',
		), text_utf8($value));
	}

	public function testJsonEncodeSucceedsAfterConversion(): void
	{
		$value = array('text' => "Fejl i bel\xF8b", 'ok' => true);
		$this->assertFalse(json_encode($value), 'ISO-8859-1 input is what makes json_encode() fail');
		$this->assertSame('{"text":"Fejl i beløb","ok":true}', json_encode(text_utf8($value), JSON_UNESCAPED_UNICODE));
	}
}
