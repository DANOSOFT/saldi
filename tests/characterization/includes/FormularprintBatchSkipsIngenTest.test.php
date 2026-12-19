<?php
// tests/characterization/includes/FormularprintBatchSkipsIngenTest.test.php
//
// A batch print or send (formularprint() with id -1 and ?skriv=<ids>, as the invoice list and
// re-invoicing call it) with an invoice whose «Udskriv til» is Ingen (MB-150). That invoice is
// skipped; the others in the batch are still made and mailed, each mail with its own order. Before,
// the Ingen invoice returned from formularprint(), so the invoices after it were never made and the
// mails collected before it were never sent. The print runs in a child process
// (run_formularprint.php), which records the mails instead of sending them.
//
// Requires the characterization DB env - skips cleanly otherwise.
//
// History:
// 20261217 CL/SZ MB-150: created.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class FormularprintBatchSkipsIngenTest extends TestCase
{
    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $debtorId;
    private static int $next = 15000;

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
             VALUES (91150, 'Batch Kunde', 'Batchvej 1', '8000', 'Aarhus', 'batch@example.invalid', 'D', $1, 'Netto', 8)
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

    /** A posted invoice of 100.00 + 25% VAT in $sprog, printed to $udskrivTil, mailed to <name>@example.invalid with subject "Emne <name>". */
    private function invoice(string $name, string $udskrivTil, string $sprog = 'Dansk'): int
    {
        $nr = ++self::$next;
        $order = CharacterizationEnv::one(
            self::$tenant,
            "INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, mail_fakt, mail_subj, betalingsbet, betalingsdage, kontonr,
                                 art, valuta, ordredate, levdate, fakturadate, ordrenr, fakturanr, sum, moms, momssats, status,
                                 konto_id, udskriv_til, sprog)
             VALUES ('Batch Kunde', 'Batchvej 1', '8000', 'Aarhus', $1, 'on', $2, 'Netto', 8, 91150,
                     'DO', 'DKK', '2026-10-01', '2026-10-01', '2026-10-01', $3, $4, 100, 25, 25, 3,
                     $5, $6, $7)
             RETURNING id",
            ["$name@example.invalid", "Emne $name", $nr, (string)$nr, self::$debtorId, $udskrivTil, $sprog]
        );
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, momssats, procent)
             VALUES ($1, 0, 'B1', 'Batchvare', 'stk', 1, 1, 100.00, 0, 25, 100)",
            [(int)$order['id']]
        );
        return (int)$order['id'];
    }

    /**
     * Runs a batch print of $orderIds in a child process.
     *
     * @param list<int> $orderIds
     * @return array{returned: string, printed: string, mails: list<array{ordre_id: string, email: string, file: string, subject: string}>, print_files: mixed, work_files: mixed} the runner's JSON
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
     * The mails the runner caught, as order id, address and subject.
     *
     * @param array<string, mixed> $json
     * @return list<array{int, string, string}>
     */
    private static function mails(array $json): array
    {
        return array_map(fn(array $m): array => [(int)$m['ordre_id'], $m['email'], $m['subject']], $json['mails']);
    }

    public function testAnIngenInvoiceFirstInTheBatchIsSkippedAndTheOthersAreMailedWithTheirOwnOrder(): void
    {
        $a = $this->invoice('ingen', 'ingen');
        $b = $this->invoice('bee', 'email');
        $c = $this->invoice('cee', 'email');

        $this->assertSame(
            [[$b, 'bee@example.invalid', 'Emne bee'], [$c, 'cee@example.invalid', 'Emne cee']],
            self::mails($this->batch([$a, $b, $c]))
        );
    }

    public function testAnIngenInvoiceInTheMiddleOfTheBatchIsSkipped(): void
    {
        $b = $this->invoice('bee', 'email');
        $a = $this->invoice('ingen', 'ingen');
        $c = $this->invoice('cee', 'email');

        $this->assertSame(
            [[$b, 'bee@example.invalid', 'Emne bee'], [$c, 'cee@example.invalid', 'Emne cee']],
            self::mails($this->batch([$b, $a, $c]))
        );
    }

    public function testAnIngenInvoiceLastInAPdfBatchKeepsThePdfPrint(): void
    {
        $b = $this->invoice('bee', 'PDF');
        $c = $this->invoice('cee', 'PDF');
        $json = $this->batch([$b, $c, $this->invoice('ingen', 'ingen')]);

        $this->assertSame([], $json['mails']);
        $this->assertStringContainsString('udskriv_til=PDF&amp;', $json['printed']);
        $this->assertSame(2, count(array_filter(array_keys($json['print_files']), fn(string $f): bool => str_ends_with($f, '.ps'))));
    }

    public function testEachMailIsSentInItsOwnOrdersLanguage(): void
    {
        $b = $this->invoice('bee', 'email');
        $c = $this->invoice('cee', 'email', 'English');
        $json = $this->batch([$b, $c]);

        $this->assertSame(
            [[$b, 'dansk'], [$c, 'english']],
            array_map(fn(array $m): array => [(int)$m['ordre_id'], $m['language']], $json['mails'])
        );
    }

    public function testABatchOfOnlyIngenInvoicesMakesNothing(): void
    {
        $json = $this->batch([$this->invoice('ingen', 'ingen'), $this->invoice('ingen', 'ingen')]);

        $this->assertSame([], $json['mails']);
        $this->assertSame([], array_filter(array_keys($json['print_files']), fn(string $f): bool => str_ends_with($f, '.ps')));
    }
}
