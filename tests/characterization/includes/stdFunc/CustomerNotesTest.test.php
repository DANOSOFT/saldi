<?php
// tests/characterization/includes/stdFunc/CustomerNotesTest.test.php --- 2026-12-14
//
// includes/stdFunc/customerNotes.php: the customer card's Bemærkning (adresser.notes) as HTML text
// (customerNotesHtml()) and as the onmouseover of an overlib box (customerNotesOverlib()).
// A browser reads the output back to exactly the typed note, on a UTF-8 and on a LATIN9 installation.
// Pure functions, no database. Text here is synthetic.
//
// History:
// 20261214 CL/MMR SST-1100 Created.
//                 Codex round 1: € and Š (LATIN9 only) are read back as typed on a LATIN9 page too.
//                 Codex round 3: PostgreSQL LATIN9 and MySQL latin1 (Windows-1252) installations apart.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../includes/stdFunc/customerNotes.php';

final class CustomerNotesTest extends TestCase
{
    /** A note with every character the page could take as markup, a backslash, Danish letters and two kinds of line break. */
    private const NOTE = "Anne's <b>fed</b> & \"citat\" \\ <script>alert(1)</script>\r\nlinje 2: æøå ÆØÅ € Šš Žž Œœ Ÿ\nlinje 3";

    /** The note as the browser shows it: line breaks become <br>, which a DOM reads back as "\n". */
    private const SHOWN = "Anne's <b>fed</b> & \"citat\" \\ <script>alert(1)</script>\nlinje 2: æøå ÆØÅ € Šš Žž Œœ Ÿ\nlinje 3";

    /** A MySQL latin1 note: Windows-1252 has ¤ ½ ¦ (which LATIN9 has not) besides € and Š. */
    private const MYSQL_NOTE = "Anne's <b>fed</b> \\ beløb: ¤, stk. ½, tegn ¦, pris € Š\r\nlinje 2";
    private const MYSQL_SHOWN = "Anne's <b>fed</b> \\ beløb: ¤, stk. ½, tegn ¦, pris € Š\nlinje 2";

    private ?string $dbEncode = null;
    private ?string $dbType = null;

    protected function setUp(): void
    {
        $this->dbEncode = $GLOBALS['db_encode'] ?? null;
        $this->dbType = $GLOBALS['db_type'] ?? null;
        self::installation('UTF8', 'postgresql');
    }

    protected function tearDown(): void
    {
        $GLOBALS['db_encode'] = $this->dbEncode;
        $GLOBALS['db_type'] = $this->dbType;
    }

    /** The installation's charset and database type, as includes/connect.php sets them. */
    private static function installation(string $dbEncode, string $dbType): void
    {
        $GLOBALS['db_encode'] = $dbEncode;
        $GLOBALS['db_type'] = $dbType;
    }

    /**
     * The text and the elements a browser builds from an HTML fragment drawn in a UTF-8 page.
     *
     * @return array{text:string, elements:list<string>}
     */
    private static function browserReads(string $html): array
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="n">' . $html . '</div>');
        libxml_clear_errors();
        $div = $doc->getElementById('n');
        $text = '';
        $elements = [];
        foreach ($div->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node->nodeName;
                $text .= $node->nodeName === 'br' ? "\n" : $node->textContent;
            } else {
                $text .= $node->textContent;
            }
        }
        return ['text' => $text, 'elements' => $elements];
    }

    /**
     * The JavaScript string a browser hands overlib() from the onmouseover the function made, read the way the
     * browser reads it: the attribute is decoded first, then the JavaScript.
     */
    private static function overlibText(string $attribute): string
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><span id="s" onmouseover="' . $attribute . '" onmouseout="return nd();">OBS!</span>');
        libxml_clear_errors();
        $span = $doc->getElementById('s');
        self::assertNotNull($span, 'the span survives the attribute');
        self::assertSame('return nd();', $span->getAttribute('onmouseout'), 'the onmouseover value does not run into the next attribute');
        $js = $span->getAttribute('onmouseover');
        self::assertMatchesRegularExpression('/^return overlib\(("(?:[^"\\\\]|\\\\.)*"), WIDTH=800\);$/', $js, 'one JavaScript string literal and nothing after it');
        preg_match('/^return overlib\((".*")\, WIDTH=800\);$/s', $js, $m);
        $text = json_decode($m[1]);
        self::assertIsString($text, 'the literal is a valid JavaScript (JSON) string');
        return $text;
    }

    public function test_html_shows_every_character_as_typed_with_line_breaks(): void
    {
        $html = customerNotesHtml(self::NOTE, 'UTF-8');

        $read = self::browserReads($html);
        $this->assertSame(self::SHOWN, $read['text']);
        $this->assertSame(['br', 'br'], $read['elements'], 'the only elements are the two line breaks; \r\n is one break');
    }

    /** @return array<string, array{0:?string, 1:string}> */
    public static function emptyNotes(): array
    {
        return ['null (no customer row)' => [null, ''], 'empty' => ['', '']];
    }

    #[DataProvider('emptyNotes')]
    public function test_html_of_no_note_is_empty(?string $notes, string $expected): void
    {
        $this->assertSame($expected, customerNotesHtml($notes, 'UTF-8'));
    }

    public function test_overlib_hands_overlib_the_note_as_html_text_on_a_utf8_installation(): void
    {
        $GLOBALS['db_encode'] = 'UTF8';

        $attribute = customerNotesOverlib(self::NOTE, 'UTF-8');

        $this->assertMatchesRegularExpression('/^[\x20-\x7e]*$/', $attribute, 'plain ASCII, so it reads the same in either page charset');
        $text = self::overlibText($attribute);
        $this->assertSame(customerNotesHtml(self::NOTE, 'UTF-8'), $text, 'overlib gets HTML text, which it writes as HTML');
        $this->assertSame(self::SHOWN, self::browserReads($text)['text'], 'and the box shows the note as typed');
    }

    public function test_overlib_converts_a_latin9_note_to_the_same_text(): void
    {
        self::installation('LATIN9', 'postgresql');
        $latin9 = mb_convert_encoding(self::NOTE, 'ISO-8859-15', 'UTF-8');

        // includes/online.php sets $charset to ISO-8859-1 on a LATIN9 installation.
        $attribute = customerNotesOverlib($latin9, 'ISO-8859-1');

        $this->assertMatchesRegularExpression('/^[\x20-\x7e]*$/', $attribute, 'plain ASCII, so the LATIN9 page carries it unchanged');
        $this->assertSame(self::SHOWN, self::browserReads(self::overlibText($attribute))['text'], 'æøå arrive as the letters, not as bytes');
    }

    public function test_html_reads_back_as_typed_on_a_latin9_page(): void
    {
        self::installation('LATIN9', 'postgresql');
        $latin9 = mb_convert_encoding(self::NOTE, 'ISO-8859-15', 'UTF-8');

        $html = customerNotesHtml($latin9, 'ISO-8859-1');

        // The page declares ISO-8859-1, which a browser reads as Windows-1252: æøå stay single bytes, and the
        // characters only LATIN9 has (€ Š š Ž ž Œ œ Ÿ) arrive as character references instead of as ¤ ¦ ¨ ´ ¸ ¼ ½ ¾.
        $this->assertSame(self::SHOWN, self::browserReads(mb_convert_encoding($html, 'UTF-8', 'Windows-1252'))['text']);
        $this->assertStringContainsString("\xE6\xF8\xE5", $html, 'æøå stay LATIN9 bytes, as the rest of the page');
        $this->assertStringContainsString('&#8364;', $html);
    }

    /** @return array<string, array{0:string}> */
    public static function mysqlTypes(): array
    {
        return ['mysqli' => ['mysqli'], 'mysql' => ['mysql']];
    }

    #[DataProvider('mysqlTypes')]
    public function test_html_shows_a_mysql_latin1_note_as_stored(string $dbType): void
    {
        self::installation('LATIN9', $dbType); // MySQL has no latin9: db_connect() sets NAMES 'latin1'
        $latin1 = mb_convert_encoding(self::MYSQL_NOTE, 'Windows-1252', 'UTF-8');

        $html = customerNotesHtml($latin1, 'ISO-8859-1');

        // The page's ISO-8859-1 is read as Windows-1252, which is what MySQL's latin1 is: the bytes show as stored.
        $this->assertSame(self::MYSQL_SHOWN, self::browserReads(mb_convert_encoding($html, 'UTF-8', 'Windows-1252'))['text']);
        $this->assertDoesNotMatchRegularExpression('/&#(?!039;)/', $html, 'no character references on MySQL but the apostrophe\'s');
    }

    #[DataProvider('mysqlTypes')]
    public function test_overlib_shows_a_mysql_latin1_note_as_stored(string $dbType): void
    {
        self::installation('LATIN9', $dbType);
        $latin1 = mb_convert_encoding(self::MYSQL_NOTE, 'Windows-1252', 'UTF-8');

        $attribute = customerNotesOverlib($latin1, 'ISO-8859-1');

        $this->assertMatchesRegularExpression('/^[\x20-\x7e]*$/', $attribute, 'plain ASCII');
        $this->assertSame(self::MYSQL_SHOWN, self::browserReads(self::overlibText($attribute))['text'], '¤ ½ ¦ € Š arrive as stored');
    }

    public function test_the_database_charset_follows_the_installation(): void
    {
        $cases = [['UTF8', 'postgresql', 'UTF-8'], ['UTF8', 'mysqli', 'UTF-8'], ['LATIN9', 'postgresql', 'ISO-8859-15'],
            ['LATIN9', 'mysqli', 'Windows-1252'], ['LATIN9', 'MySQL', 'Windows-1252']];
        foreach ($cases as [$dbEncode, $dbType, $expected]) {
            self::installation($dbEncode, $dbType);
            $this->assertSame($expected, customerNotesDbEncoding(), "$dbEncode on $dbType");
        }
    }
}
