<?php
// tests/characterization/debitor/CustomerNotesEscapeTest.test.php --- 2026-12-14
//
// The customer card's Bemærkning (adresser.notes) is shown as text, not as part of the page, everywhere an order
// page or the Sager customer card draws it (SST-1100):
// - the red line under the order header on debitor/ordre.php,
// - the same line on finans/ordre.php, the older copy of the order page,
// - the OBS! hover on Ret abonnementsordrer (debitor/ret_genfakt.php), whose overlib box writes its text as HTML,
// - the hidden notes field on the Sager customer card (sager/kunder.php, debitor/debkort_load_stillads.php), whose
//   Gem must write the note back unchanged.
// Each page is drawn in a child process and read back with a DOM parser, the way a browser reads it.
// Every page is drawn as on a UTF-8 and as on a LATIN9 installation (æøå, and € and Š, which LATIN9 has and the
// ISO-8859-1 the page declares does not).
//
// Requires a local test master (CharacterizationEnv) - skips cleanly otherwise. Text here is synthetic.
//
// History:
// 20261214 CL/MMR SST-1100 Created.
//                 Codex round 1: € and Š in the note (LATIN9 only), and the Sager card's Gem round trip.
//                 Codex round 2: Gem posts line breaks as CRLF, as a browser does, and a CRLF note survives a second Gem.
//                 Codex round 4: finans/ordre.php finds the note of an account number whose LATIN9 bytes are valid UTF-8.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

use PHPUnit\Framework\Attributes\DataProvider;

final class CustomerNotesEscapeTest extends CharacterizationTestCase
{
    /** Markup, both quotes, an ampersand, a backslash, Danish letters, € and Š (LATIN9 only) and a line break. */
    private const NOTE = "Anne's <b>fed</b> & \"citat\" \\ <script>alert(1)</script>\nlinje 2: æøå, pris 10 € og Š";

    /** @var array{id:int, kontonr:string} */
    private array $debtor;
    private int $orderId;

    protected function setUp(): void
    {
        $this->debtor = self::$fx->debtor();
        self::rows('UPDATE adresser SET notes = $1 WHERE id = $2', [self::NOTE, $this->debtor['id']]);
        $this->orderId = self::$fx->order($this->debtor, [])['id'];
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM ordrelinjer WHERE ordre_id = $1', [$this->orderId]);
        self::rows('DELETE FROM ordrer WHERE id = $1', [$this->orderId]);
        self::rows('DELETE FROM adresser WHERE id = $1', [$this->debtor['id']]);
    }

    /** @return array<string, array{0:string}> the installation's charset ('' = the stack's own, UTF8) */
    public static function charsets(): array
    {
        return ['UTF-8 installation' => [''], 'LATIN9 installation' => ['LATIN9']];
    }

    /** The HTML a page drew (as UTF-8), through run_debitor_order_page.php; it must not have crashed. */
    private function orderPage(string $page, string $query, string $encode = ''): string
    {
        $res = $this->runChildJson('run_debitor_order_page.php', [$query, CharacterizationEnv::sessionId(), '', $page, $encode]);
        $this->assertStringNotContainsString('Fatal error', $res['html'], "$page crashed");
        $own = array_values(array_filter($res['warnings'], static fn(string $w): bool => str_contains($w, 'customerNotes.php')));
        $this->assertSame([], $own, 'the notes helper raised no PHP warning');
        return $res['html'];
    }

    /** The page's HTML (UTF-8) as a browser's DOM; the letters go in as character references, so the page's own meta charset cannot decode them twice. */
    private static function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'));
        libxml_clear_errors();
        return new DOMXPath($doc);
    }

    /**
     * What a browser shows of an element: its text with <br> read as a line break, and the names of the other
     * elements inside it (none, when the note is text).
     *
     * @return array{text:string, elements:list<string>}
     */
    private static function shown(DOMNode $node): array
    {
        $text = '';
        $elements = [];
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                if ($child->nodeName === 'br') {
                    $text .= "\n";
                    continue;
                }
                $elements[] = $child->nodeName;
            }
            $text .= $child->textContent;
        }
        return ['text' => $text, 'elements' => $elements];
    }

    #[DataProvider('charsets')]
    public function test_the_order_page_shows_the_note_as_text_in_its_red_line(string $encode): void
    {
        $xpath = self::xpath($this->orderPage('debitor/ordre.php', "id={$this->orderId}", $encode));

        $cells = $xpath->query("//td[@colspan='3' and contains(@style, 'rgb(255,0,0)')]");
        $this->assertSame(1, $cells->length, 'one red note line under the order header');
        $this->assertSame(['text' => self::NOTE, 'elements' => []], self::shown($cells->item(0)));
    }

    #[DataProvider('charsets')]
    public function test_the_older_order_page_shows_the_note_as_text_in_its_red_line(string $encode): void
    {
        $xpath = self::xpath($this->orderPage('finans/ordre.php', "id={$this->orderId}", $encode));

        $spans = $xpath->query("//td[@colspan='9']/span[contains(@style, 'rgb(255,0,0)')]");
        $this->assertSame(1, $spans->length, 'one red note line');
        $this->assertSame(['text' => self::NOTE, 'elements' => []], self::shown($spans->item(0)));
    }

    #[DataProvider('charsets')]
    public function test_the_older_order_page_finds_the_note_of_an_account_number_whose_latin9_bytes_read_as_utf8(string $encode): void
    {
        // Ã© is C3 A9 in LATIN9, which is also valid UTF-8 (é). The page reads kontonr from the order row in the
        // connection encoding, so its lookup must not normalize it to another account number.
        $kontonr = 'A-Ã©-' . $this->debtor['id'];
        self::rows('UPDATE adresser SET kontonr = $1 WHERE id = $2', [$kontonr, $this->debtor['id']]);
        self::rows('UPDATE ordrer SET kontonr = $1 WHERE id = $2', [$kontonr, $this->orderId]);

        $xpath = self::xpath($this->orderPage('finans/ordre.php', "id={$this->orderId}", $encode));

        $spans = $xpath->query("//td[@colspan='9']/span[contains(@style, 'rgb(255,0,0)')]");
        $this->assertSame(1, $spans->length, 'the note of the order\'s own account is found');
        $this->assertSame(['text' => self::NOTE, 'elements' => []], self::shown($spans->item(0)));
    }

    #[DataProvider('charsets')]
    public function test_the_obs_hover_on_ret_abonnementsordrer_hands_overlib_the_note_as_html_text(string $encode): void
    {
        $xpath = self::xpath($this->orderPage('debitor/ret_genfakt.php', "ordreliste={$this->orderId}", $encode));

        $spans = $xpath->query("//span[normalize-space(text())='OBS!']");
        $this->assertSame(1, $spans->length, 'one OBS! for the one order');
        $span = $spans->item(0);
        $this->assertSame('return nd();', $span->getAttribute('onmouseout'), 'the onmouseover value does not run into the next attribute');
        $js = $span->getAttribute('onmouseover');
        $this->assertMatchesRegularExpression('/^return overlib\(("(?:[^"\\\\]|\\\\.)*"), WIDTH=800\);$/', $js, 'one JavaScript string and nothing after it');
        preg_match('/^return overlib\((".*"), WIDTH=800\);$/s', $js, $m);
        $html = json_decode($m[1]);
        $this->assertIsString($html, 'a valid JavaScript string');

        // overlib writes the string as HTML into its box.
        $box = self::xpath('<div id="box">' . $html . '</div>')->query("//div[@id='box']")->item(0);
        $this->assertSame(['text' => self::NOTE, 'elements' => []], self::shown($box), 'the box shows the note as typed, backslash included');
    }

    /** The Sager customer card through run_account_card_page.php (HTML as UTF-8); a GET when $body is ''. */
    private function sagerCard(string $body, string $encode): array
    {
        $res = $this->runChildJson('run_account_card_page.php', ['sager/kunder.php', "funktion=ret_kunde&konto_id={$this->debtor['id']}", $body, CharacterizationEnv::sessionId(), $encode]);
        $this->assertStringNotContainsString('Fatal error', $res['html'], 'sager/kunder.php crashed');
        return $res;
    }

    #[DataProvider('charsets')]
    public function test_the_sager_customer_card_carries_the_whole_note_and_gem_keeps_it_unchanged(string $encode): void
    {
        $html = $this->sagerCard('', $encode)['html'];
        $xpath = self::xpath($html);

        $hidden = $xpath->query("//input[@type='hidden' and @name='notes']");
        $this->assertSame(1, $hidden->length, 'one hidden notes field');
        $textarea = $xpath->query("//textarea[@name='notes']");
        $this->assertSame(1, $textarea->length, 'the Bemærkning box');
        // A form field is posted back, so it carries the stored text in the page's charset. On a LATIN9 installation
        // the page declares ISO-8859-1, so the browser shows € as ¤ there, as for every other field (outside SST-1100);
        // what matters is that the field holds the whole note and that Gem writes the stored bytes back.
        $shown = $encode === '' ? self::NOTE : strtr(self::NOTE, ['€' => '¤', 'Š' => '¦']);
        $this->assertSame($shown, $hidden->item(0)->getAttribute('value'), 'the value does not stop at the apostrophe');
        $this->assertSame($shown, $textarea->item(0)->textContent, 'the box shows the whole note');

        // Gem as a browser posts it (sager/kunder.php is unchanged by SST-1100, debitor/debkort_save.php too).
        $this->gemAsABrowser($html, $encode, '12345678');
        $row = self::one('SELECT notes, tlf FROM adresser WHERE id = $1', [$this->debtor['id']]);
        $this->assertSame('12345678', $row['tlf'], 'Gem saved the card');
        // A browser posts every line break as CRLF, so a note stored with LF (by an integration or import) is stored
        // with CRLF after a Gem, before this fix too; every byte else is kept, € and Š included.
        $this->assertSame(str_replace("\n", "\r\n", self::NOTE), $row['notes'], 'the note is kept, line breaks as the browser posts them');

        // A note typed in the box, as the first Gem left it (CRLF), survives a second Gem byte for byte.
        $this->gemAsABrowser($this->sagerCard('', $encode)['html'], $encode, '87654321');
        $row = self::one('SELECT notes, tlf FROM adresser WHERE id = $1', [$this->debtor['id']]);
        $this->assertSame('87654321', $row['tlf'], 'the second Gem saved the card');
        $this->assertSame(str_replace("\n", "\r\n", self::NOTE), $row['notes'], 'a CRLF note is stored unchanged');
    }

    /**
     * Presses Gem on a drawn Sager customer card as a browser does: every field of the form, each line break as CRLF
     * (the HTML form serialization), encoded in the page's charset (Windows-1252 for the ISO-8859-1 a LATIN9 page
     * declares), with Telefon changed so the test can see that Gem saved.
     */
    private function gemAsABrowser(string $html, string $encode, string $tlf): void
    {
        $fields = PageForm::fields($html, 'ret_kunde') + ['gem_rettelse' => 'Gem/opdatér'];
        $this->assertArrayHasKey('tlf', $fields, 'the form has a Telefon field');
        $fields['tlf'] = $tlf;
        $fields = array_map(static fn(string $v): string => preg_replace("/\r\n|\r|\n/", "\r\n", $v), $fields);
        if ($encode !== '') {
            $fields = array_map(static fn(string $v): string => mb_convert_encoding($v, 'Windows-1252', 'UTF-8'), $fields);
        }
        $res = $this->sagerCard(http_build_query($fields), $encode);
        $this->assertSame([], $res['alerts'], 'Gem is accepted');
    }
}
