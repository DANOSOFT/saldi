<?php
// tests/characterization/debitor/KreditQuantityDiscountOrderTest.test.php
//
// MB-233: bogfor() in includes/ordrefunc.php invoices a quantity discount (m_rabat) as a line of its own with the
// same posnr as its item line and a higher id. debitor/ordre.php read the invoice's lines "order by posnr" alone, so
// PostgreSQL could return the discount line before its item line. Kredit then copied the lines in that order: the
// credit note got the discount line first, and its kred_linje_id links pointed at the wrong invoice lines.
//
// The test invoices an order with a quantity discount through ordrefunc's bogfor(), then moves the item line's row
// behind the discount line's (ordre_id away and back: a new row version and a new index entry), so a read by posnr
// alone returns the discount line first every time. It presses Kredit on debitor/ordre.php with the form as the page
// draws it and checks that the credit note lists the item line before its discount line, each linked to its own
// invoice line.
//
// Requires the docker-compose stack - skips cleanly otherwise.
//
// History:
// 20261215 CL/SZ MB-233 Created.

declare(strict_types=1);

require_once __DIR__ . '/../support/CharacterizationTestCase.php';
require_once __DIR__ . '/../support/PageForm.php';

final class KreditQuantityDiscountOrderTest extends CharacterizationTestCase
{
    private static int $invoiceId = 0;
    private static int $itemLineId = 0;
    private static int $discountLineId = 0;
    private static int $creditId = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        CharacterizationEnv::resyncSequences(self::$tenant);
        // The invoice writes its print file to temp/<db>/, which the login creates; these requests skip the login.
        $tempDir = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0770, true);
        }

        // An order for 2 x 500 with a quantity discount of 50 kr per unit to an EU business customer (no VAT, as the
        // quantity-discount invoices in MomsRubrikOrderLineValueTest), invoiced through bogfor().
        $customer = self::$fx->debtor();
        self::rows('UPDATE adresser SET gruppe = $2, cvrnr = $3, land = $4 WHERE id = $1', [$customer['id'], self::euGroup(), 'DE123456789', 'Tyskland']);
        $item = self::$fx->item();
        $ra = self::one("SELECT box1, box2 FROM grupper WHERE art = 'RA' AND kodenr = $1", [self::$regnaar]);
        $day = sprintf('%04d-%02d-12', (int)$ra['box2'], (int)$ra['box1']);
        $order = self::$fx->order($customer, [['item' => $item, 'antal' => 2, 'pris' => 500.00]], ['ordredate' => $day, 'momssats' => 0]);
        self::rows("UPDATE ordrer SET cvrnr = $2, sum = 900, moms = 0, udskriv_til = 'PDF' WHERE id = $1", [$order['id'], 'DE123456789']);
        self::rows("UPDATE ordrelinjer SET m_rabat = 50, rabat = 0, rabatart = '' WHERE ordre_id = $1", [$order['id']]);
        $res = self::runChild('run_order_invoice.php', ['invoice', $order['id'], CharacterizationEnv::testDb()]);
        $out = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $out = $out ? json_decode(end($out), true) : null;
        if (($out['bogfor'] ?? null) !== 'OK') {
            throw new RuntimeException("invoicing order {$order['id']} failed.\nstdout: {$res['stdout']}\nstderr: {$res['stderr']}");
        }
        self::$invoiceId = (int)$order['id'];

        $lines = self::rows('SELECT id, posnr, pris FROM ordrelinjer WHERE ordre_id = $1 ORDER BY id', [self::$invoiceId]);
        if (count($lines) !== 2 || (int)$lines[0]['posnr'] !== (int)$lines[1]['posnr'] || (float)$lines[1]['pris'] !== -50.0) {
            throw new RuntimeException('bogfor() did not add the discount line on its item line\'s position: ' . json_encode($lines));
        }
        self::$itemLineId = (int)$lines[0]['id'];
        self::$discountLineId = (int)$lines[1]['id'];

        // The item line's row goes behind the discount line's: a read by posnr alone now returns the discount line first.
        self::rows('UPDATE ordrelinjer SET ordre_id = -ordre_id WHERE id = $1', [self::$itemLineId]);
        self::rows('UPDATE ordrelinjer SET ordre_id = -ordre_id WHERE id = $1', [self::$itemLineId]);

        self::$creditId = self::kredit(self::$invoiceId);
    }

    /** A new debtor group with EU-zone B2B-EU, no VAT code, and the installed group's collective account. */
    private static function euGroup(): int
    {
        $row = self::one(
            "INSERT INTO grupper (beskrivelse, art, kodenr, box1, box2, box3, box4, box10, fiscal_year)
             SELECT $1, art, (SELECT max(kodenr) + 1 FROM grupper WHERE art = 'DG'), '', box2, box3, box4, 'B2B-EU', $2
             FROM grupper WHERE art = 'DG' ORDER BY kodenr LIMIT 1
             RETURNING kodenr",
            [Fixtures::TAG . ' B2B-EU', self::$regnaar]
        );
        return (int)$row['kodenr'];
    }

    /** Press Kredit on debitor/ordre.php?id=$invoiceId with the form as the page draws it; the credit note's id. */
    private static function kredit(int $invoiceId): int
    {
        $page = static function (array $post) use ($invoiceId): string {
            $res = self::runChild('run_debitor_order_page.php', ["id=$invoiceId", CharacterizationEnv::sessionId(), $post === [] ? '' : http_build_query($post)]);
            $out = array_values(array_filter(explode("\n", trim($res['stdout']))));
            $json = $out ? json_decode(end($out), true) : null;
            if (!is_array($json) || str_contains((string)($json['html'] ?? ''), 'Fatal error')) {
                throw new RuntimeException("debitor/ordre.php?id=$invoiceId failed.\nstdout: " . substr($res['stdout'], -2000) . "\nstderr: " . substr($res['stderr'], -2000));
            }
            return (string)$json['html'];
        };
        $html = $page([]);
        if (!str_contains($html, 'value="Kredit" name="b_submit"')) {
            throw new RuntimeException("debitor/ordre.php?id=$invoiceId offers no Kredit");
        }
        $form = PageForm::fields($html, 'ordre');
        $form['b_submit'] = 'Kredit';
        $page($form);
        $credit = self::one("SELECT id FROM ordrer WHERE kred_ord_id = $1 AND art = 'DK'", [$invoiceId]);
        if ($credit === null) {
            throw new RuntimeException("Kredit made no credit note of order $invoiceId");
        }
        return (int)$credit['id'];
    }

    public function test_the_credit_note_lists_the_item_line_before_its_discount_line(): void
    {
        $lines = self::rows('SELECT kred_linje_id, antal, pris FROM ordrelinjer WHERE ordre_id = $1 ORDER BY posnr, id', [self::$creditId]);
        $got = array_map(static fn (array $r): array => [(int)$r['kred_linje_id'], (float)$r['antal'], (float)$r['pris']], $lines);

        // The invoice line it copies, quantity, price.
        self::assertSame([[self::$itemLineId, -2.0, 500.0], [self::$discountLineId, -2.0, -50.0]], $got);
    }
}
