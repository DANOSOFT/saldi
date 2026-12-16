<?php
// tests/characterization/debitor/QuantityDiscountLineOrderTest.test.php
//
// MB-234: bogfor() in includes/ordrefunc.php invoices a quantity discount (m_rabat) as a line of its own with the
// same posnr as its item line and a higher id. The e-invoice documents and the samlet-pris delivery note read the
// invoice's lines "order by posnr" alone, so PostgreSQL could return the discount line before its item line: the
// OIOUBL document and the EasyUBL payload listed the discount above the item it discounts, and the set-price
// delivery note (which prints one line per posnr and varenr) printed the discount line instead of the item.
//
// The test writes an invoiced order the way bogfor() leaves it: 2 x 500 on posnr 1, then the discount line on posnr 1
// with a higher id, the item's varenr (no discount item under Indstillinger -> Diverse) and -50 a unit. It then moves
// the item line's row behind the discount line's (ordre_id away and back: a new row version and a new index entry),
// so a read by posnr alone returns the discount line first every time, and checks every reader that this PR changes
// lists the item line first.
//
// Requires the characterization DB env - skips cleanly otherwise.
//
// History:
// 20261216 CL/SZ MB-234 Created.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class QuantityDiscountLineOrderTest extends CharacterizationTestCase
{
    private const ITEM_TEXT = 'MB234 vare';
    private const DISCOUNT_TEXT = 'MB234 rabat';
    private const API = __DIR__ . '/../../../debitor/api.php';

    private static int $invoiceId = 0;
    private static int $itemLineId = 0;
    private static int $discountLineId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CharacterizationEnv::resyncSequences(self::$tenant);
        // The print writes its files to temp/<db>/, which the login creates; these requests skip the login.
        $tempDir = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0770, true);
        }

        $customer = self::$fx->debtor();
        $item = self::$fx->item();
        $order = self::$fx->order($customer, [['item' => $item, 'antal' => 2, 'pris' => 500.00, 'beskrivelse' => self::ITEM_TEXT]], ['status' => 3]);
        self::$invoiceId = (int)$order['id'];
        self::rows(
            "UPDATE ordrer SET sum = 900, moms = 225, fakturanr = $2, fakturadate = ordredate, udskriv_til = 'PDF' WHERE id = $1",
            [self::$invoiceId, (string)$order['ordrenr']]
        );
        $itemLine = self::one('SELECT id FROM ordrelinjer WHERE ordre_id = $1', [self::$invoiceId]);
        self::$itemLineId = (int)$itemLine['id'];
        // The discount line as bogfor() writes it: a copy of the item line on the same posnr.
        $discount = self::one(
            "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, kostpris, rabat,
                                      momssats, procent, leveres, leveret, kdo, oprettet_af)
             SELECT ordre_id, vare_id, varenr, $2, enhed, posnr, antal, -50, 0, 0, momssats, procent, leveres, leveret, 'on', oprettet_af
             FROM ordrelinjer WHERE id = $1
             RETURNING id",
            [self::$itemLineId, self::DISCOUNT_TEXT]
        );
        self::$discountLineId = (int)$discount['id'];

        // The item line's row goes behind the discount line's: a read by posnr alone now returns the discount line first.
        self::rows('UPDATE ordrelinjer SET ordre_id = -ordre_id WHERE id = $1', [self::$itemLineId]);
        self::rows('UPDATE ordrelinjer SET ordre_id = -ordre_id WHERE id = $1', [self::$itemLineId]);
        $byPosnr = array_map('intval', array_column(self::rows('SELECT id FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr', [self::$invoiceId]), 'id'));
        if ($byPosnr !== [self::$discountLineId, self::$itemLineId]) {
            throw new RuntimeException('the setup must make a read by posnr alone return the discount line first: ' . json_encode($byPosnr));
        }
    }

    /** The XML oioubldoc_faktura() builds for the invoice. */
    private function oioubl(): string
    {
        $json = $this->runChildJson('run_oioubl_document.php', [self::$invoiceId, 'faktura', CharacterizationEnv::testDb()]);
        self::assertIsString($json['document'] ?? null);
        self::assertNotSame('', $json['document']);
        return $json['document'];
    }

    public function test_oioubl_lists_the_item_line_before_its_discount_line(): void
    {
        $xml = $this->oioubl();
        preg_match_all('#<cac:InvoiceLine>\s*<cbc:ID>(\d+)</cbc:ID>.*?<cbc:Description>(.*?)</cbc:Description>#s', $xml, $m, PREG_SET_ORDER);

        self::assertSame([['1', self::ITEM_TEXT], ['2', self::DISCOUNT_TEXT]], array_map(static fn (array $l): array => [$l[1], $l[2]], $m));
    }

    /** @return array<string, array{string}> */
    public static function easyUblSenders(): array
    {
        return ['sendInvoice' => ['sendInvoice'], 'sendOrder' => ['sendOrder']];
    }

    /**
     * debitor/api.php opens a session and posts to EasyUBL when included, so the line query is lifted out of the
     * function's source, evaluated with the invoice's id, and run on the tenant.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('easyUblSenders')]
    public function test_the_easyubl_payload_reads_the_item_line_before_its_discount_line(string $function): void
    {
        $src = (string)file_get_contents(self::API);
        $start = strpos($src, "function $function(");
        self::assertNotFalse($start, "$function() is gone from debitor/api.php");
        self::assertSame(1, preg_match('/db_select\(("SELECT \* FROM ordrelinjer WHERE ordre_id = [^;]*?"), __FILE__/', $src, $m, 0, $start), "$function() no longer reads its lines with one query");
        $id = self::$invoiceId;
        $sql = eval('return ' . $m[1] . ';');

        self::assertSame([self::$itemLineId, self::$discountLineId], array_map('intval', array_column(self::rows($sql), 'id')));
    }

    public function test_the_set_price_delivery_note_prints_the_item_line(): void
    {
        // «Vis knap [Sæt]» on kasse 2 (POS 2 box12) and no discount item under Indstillinger -> Diverse: formfunk.php
        // then prints with "samlet pris", reads the lines with its own query and prints one line per posnr and varenr.
        self::rows(
            "INSERT INTO grupper (beskrivelse, art, kodenr, fiscal_year)
             SELECT 'Kasse 2', 'POS', 2, ra.kodenr FROM grupper ra
             WHERE ra.art = 'RA' AND NOT EXISTS (
                 SELECT 1 FROM grupper pos WHERE pos.art = 'POS' AND pos.kodenr = 2 AND pos.fiscal_year = ra.kodenr)"
        );
        self::rows("UPDATE grupper SET box12 = 'on' WHERE art = 'POS' AND kodenr = '2'");
        self::rows("UPDATE grupper SET box2 = '', box14 = '' WHERE art = 'DIV' AND kodenr = '3'");

        $json = $this->runChildJson('run_formularprint.php', [self::$invoiceId, 3, CharacterizationEnv::testDb(), 'PDF']);
        self::assertSame('OK', $json['returned'], 'the delivery note must print');
        $ps = implode('', array_filter($json['print_files'], static fn (string $name): bool => str_ends_with($name, '.ps'), ARRAY_FILTER_USE_KEY));

        self::assertStringContainsString('(' . self::ITEM_TEXT . ')', $ps);
        self::assertStringNotContainsString('(' . self::DISCOUNT_TEXT . ')', $ps);
    }
}
