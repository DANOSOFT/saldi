<?php
// 20261215 CL/SS SST-821 An order opened from Kassespor, printed, and left with Tilbage twice: back to the order, then back to Kassespor.
// 20261215 CL/SS SST-821 review: the top-menu Tilbage refuses a script or off-site returside (finans/ordre.php passes it unsanitised).

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class KassesporPrintReturnTest extends CharacterizationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::rows("DELETE FROM grupper WHERE art='USET'");
        self::rows("INSERT INTO grupper (art,kodenr,box1,box2,box3,box4,box5)
            SELECT 'USET',id,'','','S','#eeeef0','' FROM brugere WHERE brugernavn='chartest'");
    }

    /** @return string The order page's HTML. */
    private function orderPage(string $query, array $post = []): string
    {
        $res = $this->runChildJson('run_debitor_order_page.php',
            [$query, CharacterizationEnv::sessionId(), $post === [] ? '' : http_build_query($post)]);
        return (string)$res['html'];
    }

    /** @return string The print page's HTML, including its redirect. */
    private function printPage(string $page, array $get): string
    {
        $output = (string)tempnam(sys_get_temp_dir(), 'kassespor-print-');
        try {
            $result = CharacterizationEnv::runChild(
                __DIR__ . '/../support/run_pos_print_page.php',
                [$page, CharacterizationEnv::sessionId(), json_encode(['get' => $get], JSON_THROW_ON_ERROR), $output]
            );
            self::assertSame(0, $result['exit'], $result['stderr']);
            return (string)file_get_contents($output);
        } finally {
            unlink($output);
        }
    }

    private static function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        return new DOMXPath($doc);
    }

    /** @return array<string, string> The order form's fields as the browser posts them. */
    private static function formFields(string $html): array
    {
        $xpath = self::xpath($html);
        $form = $xpath->query("//form[@name='ordre']")->item(0);
        self::assertNotNull($form, 'the order page draws its form');
        $fields = [];
        foreach ($xpath->query('.//input', $form) as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));
            if ($name === '' || $input->hasAttribute('disabled') || in_array($type, ['submit', 'button', 'image', 'reset'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && !$input->hasAttribute('checked')) {
                continue;
            }
            $fields[$name] = $input->getAttribute('value');
        }
        return $fields;
    }

    /** @return string Destination of the page's first refresh redirect. */
    private static function redirect(string $html): string
    {
        $refresh = self::xpath($html)->query('//meta[translate(@http-equiv,"REFSH","refsh")="refresh"]')->item(0);
        self::assertNotNull($refresh, 'the page must redirect to its next step');
        self::assertMatchesRegularExpression('/url\s*=\s*(.+)/i', $refresh->getAttribute('content'));
        preg_match('/url\s*=\s*(.+)/i', $refresh->getAttribute('content'), $match);
        return html_entity_decode(trim($match[1], " \t\n\r\0\x0B\"'"), ENT_QUOTES, 'UTF-8');
    }

    /** @return array<string, string> */
    private static function query(string $url): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        return $query;
    }

    /** The order header's Tilbage target, for the top menu (T) and the side menu (S) layouts. */
    private static function orderBack(string $html): string
    {
        $xpath = self::xpath($html);
        $link = $xpath->query('//div[contains(@class,"headerbtnLft")]/a | //a[@accesskey="L"]')->item(0);
        self::assertNotNull($link, 'the order page has a Tilbage link');
        $href = html_entity_decode($link->getAttribute('href'), ENT_QUOTES, 'UTF-8');
        if (preg_match("/confirmClose\\('([^']*)'/", $href, $match)) {
            return $match[1];
        }
        return $href;
    }

    /** The PDF viewer's Tilbage (menu S) or Luk (menu T) target. */
    private static function viewerBack(string $html): string
    {
        $xpath = self::xpath($html);
        self::assertSame(1, $xpath->query('//iframe[contains(@src,".pdf")]')->length, 'show the printed order');
        $back = $xpath->query('//a[button[contains(.,"Tilbage")]] | //a[contains(.,"Luk")]')->item(0);
        self::assertNotNull($back, 'the PDF viewer must have a return control');
        return html_entity_decode($back->getAttribute('href'), ENT_QUOTES, 'UTF-8');
    }

    private function invoicedOrder(): int
    {
        $customer = self::$fx->debtor();
        $item = self::$fx->item(['salgspris' => 100]);
        $order = self::$fx->order($customer, [['item' => $item]], ['status' => 3]);
        self::rows("UPDATE ordrer SET fakturanr='9101',fakturadate=CURRENT_DATE,udskriv_til='PDF' WHERE id=$1", [$order['id']]);
        self::rows('UPDATE ordrelinjer SET leveret=antal WHERE ordre_id=$1', [$order['id']]);
        return (int)$order['id'];
    }

    /** @return array<string, array{string, string, string}> menu, the order's returside, where the order's Tilbage leads */
    public static function origins(): array
    {
        return [
            'Kassespor, side menu' => ['S', 'kassespor.php', 'kassespor.php'],
            'Kassespor, top menu' => ['T', 'kassespor.php', 'kassespor.php'],
            'order list, side menu' => ['S', 'ordreliste.php', 'ordreliste.php'],
            'order list, top menu' => ['T', 'ordreliste.php', 'ordreliste.php'],
        ];
    }

    #[DataProvider('origins')]
    public function testTilbageAfterPrintReturnsToTheOrderThenToWhereItWasOpened(string $menu, string $returside, string $expectedBack): void
    {
        self::rows("UPDATE grupper SET box3=$1 WHERE art='USET'", [$menu]);
        $id = $this->invoicedOrder();

        $opened = $this->orderPage("id=$id&returside=$returside");
        self::assertSame($expectedBack, basename(self::orderBack($opened)), 'the order opened from ' . $returside);

        $form = self::formFields($opened);
        $form['print'] = '1';
        $form['udskriv_til'] = 'PDF';
        $printUrl = self::redirect($this->orderPage("id=$id&returside=$returside", $form));
        self::assertStringContainsString('formularprint.php', $printUrl, 'Print opens the print page');

        $viewerUrl = self::redirect($this->printPage('debitor/formularprint.php', self::query($printUrl)));
        self::assertStringContainsString('includes/udskriv.php', $viewerUrl, 'printing opens the PDF viewer');

        $back = self::viewerBack($this->printPage('includes/udskriv.php', self::query($viewerUrl)));
        self::assertSame('ordre.php', basename((string)parse_url($back, PHP_URL_PATH)), 'Tilbage after printing goes to the order: ' . $back);
        $backQuery = self::query($back);
        self::assertSame((string)$id, $backQuery['id'] ?? null, 'the same order');

        $returned = $this->orderPage(http_build_query($backQuery));
        self::assertSame($expectedBack, basename(self::orderBack($returned)), 'the order after printing still leads back to where it was opened');
    }

    public function testTopMenuTilbageIsQuotedAndKeepsThePopupClose(): void
    {
        self::rows("UPDATE grupper SET box3='T' WHERE art='USET'");
        $id = $this->invoicedOrder();

        $popup = $this->orderPage("id=$id&popup=1");
        self::assertStringContainsString('luk.php', self::orderBack($popup), 'an order in a popup closes its window');

        $html = $this->orderPage("id=$id&returside=" . urlencode('../debitor/kassespor.php?a=1&b=2'));
        self::assertMatchesRegularExpression('#href="\.\./debitor/kassespor\.php\?a=1&amp;b=2"#', $html, 'the Tilbage link is quoted and escaped');
    }

    /** @return array<string, array{string}> */
    public static function foreignTargets(): array
    {
        return [
            'script' => ['javascript:alert(document.cookie)'],
            'other site' => ['https://example.com/'],
            'protocol-relative' => ['//example.com/'],
        ];
    }

    #[DataProvider('foreignTargets')]
    public function testTopMenuTilbageRefusesAForeignTarget(string $returside): void
    {
        $id = $this->invoicedOrder();

        // finans/ordre.php hands sidehoved() the returside straight from the request.
        $res = $this->runChildJson('run_order_header.php', [CharacterizationEnv::testDb(), (string)$id, $returside, 'T']);
        self::assertSame('../debitor/ordreliste.php', self::orderBack((string)$res['html']), 'an unsafe returside falls back to the order list');
    }
}
