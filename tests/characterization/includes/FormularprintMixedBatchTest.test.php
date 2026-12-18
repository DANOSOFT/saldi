<?php
// tests/characterization/includes/FormularprintMixedBatchTest.test.php
//
// A batch print or send (formularprint() with id -1 and ?skriv=<ids>) that has both e-mail invoices
// and invoices printed to PDF (MB-147). The e-mail invoices are mailed and the others still go to
// udskriv.php as one PDF. Before, the print branch ran only when no invoice was mailed, so the PDF
// invoices of a mixed batch were never made. The print runs in a child process
// (run_formularprint.php), which records the mails instead of sending them.
//
// Requires the characterization DB env - skips cleanly otherwise.
//
// History:
// 20261217 CL/SZ MB-147: created.
// 20261217 CL/SZ MB-147 review: the mail-last case also checks the order id udskriv.php gets.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class FormularprintMixedBatchTest extends TestCase
{
    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $debtorId;
    private static int $next = 14700;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $dg = CharacterizationEnv::one(self::$tenant, "SELECT kodenr FROM grupper WHERE art = 'DG' ORDER BY kodenr LIMIT 1");
        $debtor = CharacterizationEnv::one(
            self::$tenant,
            "INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, email, art, gruppe, betalingsbet, betalingsdage)
             VALUES (91147, 'Blandet Kunde', 'Blandetvej 1', '8000', 'Aarhus', 'blandet@example.invalid', 'D', $1, 'Netto', 8)
             RETURNING id",
            [$dg ? (int)$dg['kodenr'] : 1]
        );
        self::$debtorId = (int)$debtor['id'];
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    /**
     * A posted invoice of 100.00 + 25% VAT, printed to $udskrivTil, mailed to <name>@example.invalid.
     *
     * @return array{int, string} the order id and its invoice number
     */
    private function invoice(string $name, string $udskrivTil): array
    {
        $nr = ++self::$next;
        $order = CharacterizationEnv::one(
            self::$tenant,
            "INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, mail_fakt, betalingsbet, betalingsdage, kontonr,
                                 art, valuta, ordredate, levdate, fakturadate, ordrenr, fakturanr, sum, moms, momssats, status,
                                 konto_id, udskriv_til, sprog)
             VALUES ('Blandet Kunde', 'Blandetvej 1', '8000', 'Aarhus', $1, 'on', 'Netto', 8, 91147,
                     'DO', 'DKK', '2026-10-01', '2026-10-01', '2026-10-01', $2, $3, 100, 25, 25, 3,
                     $4, $5, 'Dansk')
             RETURNING id",
            ["$name@example.invalid", $nr, (string)$nr, self::$debtorId, $udskrivTil]
        );
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, momssats, procent)
             VALUES ($1, 0, 'M1', 'Blandetvare', 'stk', 1, 1, 100.00, 0, 25, 100)",
            [(int)$order['id']]
        );
        return [(int)$order['id'], (string)$nr];
    }

    /**
     * Runs a batch print of $orderIds in a child process.
     *
     * @param list<int> $orderIds
     * @return array{returned: mixed, printed: string, mails: list<array<string, mixed>>, print_files: array<string, string>} the runner's JSON
     */
    private function batch(array $orderIds): array
    {
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_formularprint.php',
            [implode(',', $orderIds), 4, CharacterizationEnv::testDb(), '-']
        );
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "the print must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");
        $this->assertSame('OK', $json['returned']);
        return $json;
    }

    /**
     * The query string of the udskriv.php URL the batch page refreshes to.
     *
     * @return string|null the decoded query string, or null when the page doesn't go to udskriv.php
     */
    private static function printUrl(string $printed): ?string
    {
        return preg_match('~URL=\.\./includes/udskriv\.php\?([^"]+)"~', $printed, $m) ? html_entity_decode($m[1]) : null;
    }

    public function testAMailInvoiceLastStillPrintsTheOtherInvoicesPdf(): void
    {
        [$c, $cNr] = $this->invoice('cee', 'PDF');
        [$b] = $this->invoice('bee', 'email');
        $json = $this->batch([$c, $b]);

        $this->assertSame([$b], array_map(fn(array $m): int => (int)$m['ordre_id'], $json['mails']));
        $url = self::printUrl($json['printed']);
        $this->assertNotNull($url, 'the PDF invoice must go to udskriv.php');
        parse_str($url, $query);
        $this->assertStringEndsWith("/fakt$cNr", $query['ps_fil']);
        $this->assertSame('PDF', $query['udskriv_til']);
        $this->assertSame((string)$c, $query['id'], 'udskriv.php gets the printed order, not the mailed one after it');
    }

    public function testAMailInvoiceFirstStillPrintsTheOtherInvoicesPdf(): void
    {
        [$b] = $this->invoice('bee', 'email');
        [$c, $cNr] = $this->invoice('cee', 'PDF');
        $json = $this->batch([$b, $c]);

        $this->assertSame([$b], array_map(fn(array $m): int => (int)$m['ordre_id'], $json['mails']));
        $url = self::printUrl($json['printed']);
        $this->assertNotNull($url, 'the PDF invoice must go to udskriv.php');
        parse_str($url, $query);
        $this->assertStringEndsWith("/fakt$cNr", $query['ps_fil']);
        $this->assertSame('PDF', $query['udskriv_til']);
    }

    public function testAnAllMailBatchDoesNotGoToThePrint(): void
    {
        [$b] = $this->invoice('bee', 'email');
        [$c] = $this->invoice('cee', 'email');
        $json = $this->batch([$b, $c]);

        $this->assertCount(2, $json['mails']);
        $this->assertNull(self::printUrl($json['printed']));
    }
}
