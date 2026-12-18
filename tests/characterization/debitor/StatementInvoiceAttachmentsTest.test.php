<?php
// tests/characterization/debitor/StatementInvoiceAttachmentsTest.test.php
//
// SD-916: «Mail kontoudtog» (debitor/mail_kontoudtog.php) can attach the open invoices and credit notes
// of the statement. This covers what decides that:
// - which invoices come along: open posts of the account in the period whose invoice number belongs to an
//   invoiced order or credit note of the same account. A settled invoice, a payment that refers to an
//   invoice number, an invoice before the period and another customer's invoice with the same number stay out;
// - formularprint()'s mode 'kontoudtog' (new in SD-916) makes the invoice as for a mail and returns the PDF's path,
//   while the inkasso mode that debitor/inkassoprint.php uses behaves exactly as before: it takes the print
//   branch and returns 'OK' with a redirect to the print page;
// - every open invoice ends up either as a PDF or in the list of invoices that could not be made;
// - the size limit: invoices that would take the mail over it are left out and named, later smaller ones still fit,
//   and a statement that alone passes it is reported (the page then does not send it);
// - a print waiting in the user's print folder, the session print batch and the statement's language survive,
//   and an invoice without a layout is named as not made instead of stopping the request.
//
// The database parts run in child processes (run_statement_invoices.php, run_formularprint.php).
// Requires the characterization DB env - skips cleanly otherwise (the size limit test needs no database).
//
// History:
// 20261217 CL/MMR SD-916: created.
// 20261217 CL/MMR SD-916 Codex round 1: statement over the limit, missing layout, waiting print and print batch kept.
// 20261217 CL/MMR SD-916 Codex round 2: a failed conversion that leaves a file, cleanup when the request ends with exit.
// 20261217 CL/MMR SD-916 Codex round 3: a statement PDF that fails (no file, or a blank file with exit 1) sends nothing for that recipient.
//                 The next recipient is still sent (run_kontoprint_statement.php), and unticked is as before.
// 20261218 CL/MMR SD-916 CodeRabbit: a DO with a negative open post comes along, and a payment row naming a settled credit note does not.
//                 An invoice whose subfolder cannot be made (a file is in its place, which stops root too) is named while the statement goes on (Saul).

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class StatementInvoiceAttachmentsTest extends TestCase
{
    /** @var resource|\PgSql\Connection|null */
    private static $tenant = null;
    private static int $customerA;
    private static int $customerB;
    private static int $customerC;
    /** @var array<string, int> order ids by name */
    private static array $orders = [];

    private static function setUpDatabase(): void
    {
        if (self::$tenant !== null) {
            return;
        }
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $dg = CharacterizationEnv::one(self::$tenant, "SELECT kodenr FROM grupper WHERE art = 'DG' ORDER BY kodenr LIMIT 1");
        $group = $dg ? (int)$dg['kodenr'] : 1;
        self::$customerA = self::customer(91601, 'Kontoudtog Kunde A', $group);
        self::$customerB = self::customer(91602, 'Kontoudtog Kunde B', $group);

        // Customer A: open invoice 916001, settled invoice 916002, open credit note 916003,
        // open invoice 916004 dated before the period, and a payment that names invoice 916002.
        self::$orders['open'] = self::order(self::$customerA, 91601, 'DO', '916001', '2026-10-05');
        self::$orders['settled'] = self::order(self::$customerA, 91601, 'DO', '916002', '2026-10-06');
        self::$orders['credit'] = self::order(self::$customerA, 91601, 'DK', '916003', '2026-10-07');
        self::$orders['early'] = self::order(self::$customerA, 91601, 'DO', '916004', '2026-08-01');
        self::post(self::$customerA, 91601, '916001', 312.50, '0', '2026-10-05', self::$orders['open']);
        self::post(self::$customerA, 91601, '916002', 312.50, '1', '2026-10-06', self::$orders['settled']);
        self::post(self::$customerA, 91601, '916003', -312.50, '0', '2026-10-07', self::$orders['credit']);
        self::post(self::$customerA, 91601, '916004', 312.50, '0', '2026-08-01', self::$orders['early']);
        self::post(self::$customerA, 91601, '916002', -100.00, '0', '2026-10-08', 0);
        // Customer B has an invoice with the same number as A's open invoice.
        self::$orders['otherCustomer'] = self::order(self::$customerB, 91602, 'DO', '916001', '2026-10-09');
        self::post(self::$customerB, 91602, '916001', 312.50, '0', '2026-10-09', self::$orders['otherCustomer']);
        // Customer C: an invoice (DO) whose open post is negative (a line at a negative price), a settled credit note,
        // and a kassekladde payment row (kladde_id, refnr = voucher) that names the settled credit note and stands open.
        self::$customerC = self::customer(91603, 'Kontoudtog Kunde C', $group);
        self::$orders['negativeInvoice'] = self::order(self::$customerC, 91603, 'DO', '916005', '2026-10-10');
        self::$orders['settledCredit'] = self::order(self::$customerC, 91603, 'DK', '916006', '2026-10-11');
        self::post(self::$customerC, 91603, '916005', -50.00, '0', '2026-10-10', self::$orders['negativeInvoice']);
        self::post(self::$customerC, 91603, '916006', -312.50, '1', '2026-10-11', self::$orders['settledCredit']);
        self::post(self::$customerC, 91603, '916006', -40.00, '0', '2026-10-12', 77, 5);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$tenant) {
            // The runners write the invoice prints and query logs under temp/<test tenant>/, a folder only this
            // class's tenant uses; remove it with everything in it.
            $dir = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
            if (is_dir($dir) && preg_match('/^[a-z0-9_]+$/', CharacterizationEnv::testDb())) {
                $items = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::CHILD_FIRST
                );
                foreach ($items as $item) {
                    if ($item->isDir()) {
                        rmdir($item->getPathname());
                    } else {
                        unlink($item->getPathname());
                    }
                }
                rmdir($dir);
            }
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    private static function customer(int $accountNo, string $name, int $group): int
    {
        $row = CharacterizationEnv::one(
            self::$tenant,
            "INSERT INTO adresser (kontonr, firmanavn, addr1, postnr, bynavn, email, art, gruppe, betalingsbet, betalingsdage)
             VALUES ($1, $2, 'Udtogsvej 1', '8000', 'Aarhus', 'kontoudtog@example.invalid', 'D', $3, 'Netto', 8) RETURNING id",
            [$accountNo, $name, $group]
        );
        return (int)$row['id'];
    }

    /** An invoiced order or credit note of 2 x 125.00 at 25% VAT. */
    private static function order(int $accountId, int $accountNo, string $type, string $invoiceNo, string $date): int
    {
        $sign = $type === 'DK' ? -1 : 1;
        $row = CharacterizationEnv::one(
            self::$tenant,
            "INSERT INTO ordrer (firmanavn, addr1, postnr, bynavn, email, betalingsbet, betalingsdage, kontonr, art, valuta,
                                 ordredate, levdate, fakturadate, ordrenr, fakturanr, sum, moms, momssats, status, konto_id,
                                 udskriv_til, sprog)
             VALUES ('Kontoudtog Kunde', 'Udtogsvej 1', '8000', 'Aarhus', 'kontoudtog@example.invalid', 'Netto', 8, $1, $2, 'DKK',
                     $3, $3, $3, $4, $5, 250, 62.5, 25, 4, $6, 'PDF', 'Dansk') RETURNING id",
            [$accountNo, $type, $date, (int)$invoiceNo, $invoiceNo, $accountId]
        );
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO ordrelinjer (ordre_id, vare_id, varenr, beskrivelse, enhed, posnr, antal, pris, rabat, momssats, procent)
             VALUES ($1, 0, 'U1', 'Udtogsvare', 'stk', 1, $2, 125.00, 0, 25, 100)",
            [(int)$row['id'], 2 * $sign]
        );
        return (int)$row['id'];
    }

    /** An open post; $orderId is its refnr (the order, or a voucher number for a kassekladde row with $journalId). */
    private static function post(int $accountId, int $accountNo, string $invoiceNo, float $amount, string $settled, string $date, int $orderId, int $journalId = 0): void
    {
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO openpost (konto_id, konto_nr, faktnr, amount, beskrivelse, udlignet, transdate, uxtid, kladde_id, refnr, valuta, valutakurs)
             VALUES ($1, $2, $3, $4, 'Kontoudtog test', $5, $6, '0', $8, $7, 'DKK', 100)",
            [$accountId, (string)$accountNo, $invoiceNo, $amount, $settled, $date, $orderId, $journalId]
        );
    }

    /** @return array<string, mixed> the runner's JSON */
    private function runner(string $mode, int $accountId, string $from = '2026-09-01', string $to = '2026-12-31', string $ps2pdf = ''): array
    {
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_statement_invoices.php',
            [CharacterizationEnv::testDb(), $mode, $accountId, $from, $to, $ps2pdf]
        );
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "the runner must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");
        return $json;
    }

    public function testTheStatementAttachesItsOpenInvoicesAndCreditNotesOnly(): void
    {
        self::setUpDatabase();

        $invoices = $this->runner('list', self::$customerA)['invoices'];

        $this->assertSame([
            ['ordre_id' => self::$orders['open'], 'fakturanr' => '916001', 'art' => 'DO'],
            ['ordre_id' => self::$orders['credit'], 'fakturanr' => '916003', 'art' => 'DK'],
        ], $invoices, 'settled, earlier and paid-against invoices and other customers\' invoices stay out');
    }

    public function testEachCustomerGetsOnlyItsOwnInvoiceWhenNumbersRepeat(): void
    {
        self::setUpDatabase();

        $invoices = $this->runner('list', self::$customerB)['invoices'];

        $this->assertSame([['ordre_id' => self::$orders['otherCustomer'], 'fakturanr' => '916001', 'art' => 'DO']], $invoices);
    }

    /**
     * The order type is the order's own, not the sign of the open post: a DO with a negative open post comes along.
     * A kassekladde payment row that names a settled credit note is not the credit note's open post, so the credit
     * note stays out.
     */
    public function testTheInvoicesOwnOpenPostDecidesNotTheSignOfTheAmount(): void
    {
        self::setUpDatabase();

        $invoices = $this->runner('list', self::$customerC)['invoices'];

        $this->assertSame([['ordre_id' => self::$orders['negativeInvoice'], 'fakturanr' => '916005', 'art' => 'DO']], $invoices);
    }

    /**
     * An invoice whose subfolder cannot be made is named as not made, and the run goes on. While the first invoice is
     * converted, a converter test double puts a regular file where the second invoice's subfolder (p1) goes, so
     * mkdir() fails for every user, root included (CI runs PHPUnit as root). The double writes a small PDF itself, so
     * the test needs no Ghostscript.
     */
    public function testInvoicesWhoseFolderCannotBeMadeAreNamedAndTheRunGoesOn(): void
    {
        self::setUpDatabase();
        $dir = sys_get_temp_dir() . '/sd916_conv_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $wrapper = "$dir/ps2pdf";
        file_put_contents($wrapper, "#!/bin/sh\n"
            . "case \"\$1\" in */p0/*) printf 'not a folder' > \"\$(dirname \"\$(dirname \"\$1\")\")/p1\";; esac\n"
            . "printf '%%PDF-1.4 test' > \"\$2\"\n");
        chmod($wrapper, 0755);
        try {
            $made = $this->runner('pdfs', self::$customerA, '2026-09-01', '2026-12-31', $wrapper);
        } finally {
            unlink($wrapper);
            rmdir($dir);
        }

        $this->assertSame(['916001'], array_column($made['files'], 'fakturanr'), 'the first invoice is made');
        $this->assertSame(['916003'], $made['failed'], 'the invoice whose folder cannot be made is named');
        $this->assertTrue($made['folder_removed'], 'the statement folder, file in it included, is removed');
        $this->assertSame(0, $made['statement_folders_left'], 'no kontoudtog_* folder is left behind');
        $this->assertSame([], $made['mails']);
    }

    public function testTheStatementModeOfTheInvoicePrintReturnsThePdfPath(): void
    {
        if (!is_executable('/usr/bin/ps2pdf')) {
            $this->markTestSkipped('needs /usr/bin/ps2pdf: the mode returns a failure when the conversion fails');
        }
        self::setUpDatabase();

        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_formularprint.php',
            [self::$orders['open'], 4, CharacterizationEnv::testDb(), 'kontoudtog', '', '/usr/bin/ps2pdf']
        );
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "the print must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");

        $this->assertIsString($json['returned']);
        $this->assertStringEndsWith('/fakt916001.pdf', $json['returned'], 'the kontoudtog mode returns the invoice PDF, not OK');
        $this->assertStringNotContainsString('udskriv.php', $json['printed'], 'no redirect to the print page');
        $this->assertSame([], $json['mails'], 'making the attachment sends no mail');
        // Printed into a kontoudtog_* folder of its own, not into the user's print folder.
        $this->assertArrayNotHasKey('fakt916001.ps', $json['print_files']);
        $folder = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb() . '/' . basename(dirname($json['returned']));
        $this->assertStringStartsWith('kontoudtog_', basename($folder));
        $ps = is_file("$folder/fakt916001.ps") ? (string)file_get_contents("$folder/fakt916001.ps") : '';
        foreach (glob("$folder/*") ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($folder)) {
            rmdir($folder);
        }
        $this->assertStringContainsString('(Udtogsvare)', $ps);
    }

    public function testTheInkassoModeIsUnchanged(): void
    {
        self::setUpDatabase();

        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_formularprint.php',
            [self::$orders['open'], 4, CharacterizationEnv::testDb(), 'inkasso']
        );
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "the print must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");

        // As on origin/master before SD-916: the print branch, 'OK' and the redirect to the print page.
        $this->assertSame('OK', $json['returned']);
        $this->assertStringContainsString('udskriv.php?', $json['printed']);
        $this->assertStringContainsString('udskriv_til=inkasso', $json['printed']);
        $this->assertSame([], $json['mails']);
        $this->assertArrayHasKey('fakt916001.ps', $json['print_files']);
        $this->assertArrayNotHasKey('fakt916001.pdf', $json['print_files']);
    }

    public function testEveryOpenInvoiceIsMadeAsAPdfOrReportedAsMissing(): void
    {
        self::setUpDatabase();

        $made = $this->runner('pdfs', self::$customerA);

        $this->assertSame([], $made['mails']);
        $this->assertTrue($made['folder_removed']);
        $this->assertSame(0, $made['statement_folders_left'], 'no kontoudtog_* folder is left behind');
        $this->assertTrue($made['pending_print_kept'], 'a print waiting in the user\'s print folder is not deleted');
        $this->assertTrue($made['print_batch_kept'], 'the print batch in the session is kept');
        $this->assertTrue($made['language_kept'], 'the statement keeps its own language');
        $named = array_merge(array_column($made['files'], 'fakturanr'), $made['failed']);
        sort($named);
        $this->assertSame(['916001', '916003'], $named, 'nothing disappears without being named');
        if (is_executable('/usr/bin/ps2pdf')) {
            $this->assertSame([], $made['failed']);
            $this->assertSame(['fakt916001.pdf', 'kn916003.pdf'], array_column($made['files'], 'name'));
            $this->assertSame([true, true], array_column($made['files'], 'pdf'));
        }
    }

    public function testAnInvoiceWithoutALayoutIsNamedAndTheRunGoesOn(): void
    {
        self::setUpDatabase();
        // Without an invoice, credit note or delivery note layout formularprint() used to exit the whole request.
        CharacterizationEnv::rows(self::$tenant, 'DROP TABLE IF EXISTS sd916_layout_backup');
        CharacterizationEnv::rows(
            self::$tenant,
            'CREATE TABLE sd916_layout_backup AS SELECT * FROM formularer WHERE art = 3 AND formular IN (3, 4, 5)'
        );
        try {
            CharacterizationEnv::rows(self::$tenant, 'DELETE FROM formularer WHERE art = 3 AND formular IN (3, 4, 5)');
            $first = $this->runner('pdfs', self::$customerA);
            $second = $this->runner('pdfs', self::$customerB);
        } finally {
            CharacterizationEnv::rows(self::$tenant, 'INSERT INTO formularer SELECT * FROM sd916_layout_backup');
            CharacterizationEnv::rows(self::$tenant, 'DROP TABLE sd916_layout_backup');
        }

        $this->assertSame([], $first['files']);
        $this->assertSame(['916001', '916003'], $first['failed']);
        $this->assertSame(['916001'], $second['failed'], 'the next customer is handled too');
        foreach ([$first, $second] as $made) {
            $this->assertTrue($made['folder_removed']);
            $this->assertSame(0, $made['statement_folders_left']);
            $this->assertTrue($made['pending_print_kept']);
            $this->assertTrue($made['language_kept']);
            $this->assertSame([], $made['mails']);
        }
    }

    public function testAFailedConversionIsNamedEvenWhenItLeavesAFile(): void
    {
        self::setUpDatabase();
        // A converter that exits 1 for invoice 916001 but still writes a small blank PDF, as Ghostscript can.
        $dir = sys_get_temp_dir() . '/sd916_conv_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $wrapper = "$dir/ps2pdf";
        file_put_contents($wrapper, "#!/bin/sh\n"
            . "case \"\$1\" in *fakt916001.ps) printf '%%PDF-1.4 blank' > \"\$2\"; exit 1;; esac\n"
            . "exec /usr/bin/ps2pdf \"\$@\"\n");
        chmod($wrapper, 0755);
        try {
            $made = $this->runner('pdfs', self::$customerA, '2026-09-01', '2026-12-31', $wrapper);
        } finally {
            unlink($wrapper);
            rmdir($dir);
        }

        $this->assertContains('916001', $made['failed'], 'a nonzero exit status fails the invoice even with a file left');
        $this->assertNotContains('916001', array_column($made['files'], 'fakturanr'));
        $this->assertTrue($made['folder_removed']);
        $this->assertSame(0, $made['statement_folders_left']);
        if (is_executable('/usr/bin/ps2pdf')) {
            $this->assertSame(['916003'], array_column($made['files'], 'fakturanr'), 'the other invoices still come along');
        }
    }

    public function testTheStatementFolderGoesEvenWhenTheRequestEndsEarly(): void
    {
        self::setUpDatabase();

        $left = $this->runner('pdfs-exit', self::$customerA);

        $this->assertNotNull($left['folder'], 'the run made a statement folder');
        $this->assertDirectoryDoesNotExist($left['folder'], 'the shutdown cleanup removed it after exit');
    }

    /**
     * A ps2pdf double whose first call (the first statement) fails, the way the variant says; later calls use
     * the real ps2pdf.
     *
     * @return array{0: string, 1: string} the double and its folder
     */
    private static function failingFirstConverter(string $variant): array
    {
        $dir = sys_get_temp_dir() . '/sd916_stmt_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $failure = $variant === 'blank'
            ? "printf '%%PDF-1.4 blank' > \"\$2\"; exit 1"
            : 'exit 1';
        file_put_contents("$dir/ps2pdf", "#!/bin/sh\n"
            . "if [ ! -e \"$dir/used\" ]; then : > \"$dir/used\"; $failure; fi\n"
            . "exec /usr/bin/ps2pdf \"\$@\"\n");
        chmod("$dir/ps2pdf", 0755);
        return ["$dir/ps2pdf", $dir];
    }

    /** @return array<string, mixed> the runner's JSON */
    private function statementRun(string $mode, string $converter): array
    {
        $res = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_kontoprint_statement.php',
            [CharacterizationEnv::testDb(), $mode, $converter, 'kontoudtog@example.invalid', '91601', '91602']
        );
        $lines = array_values(array_filter(explode("\n", trim($res['stdout']))));
        $json = $lines !== [] ? json_decode(end($lines), true) : null;
        $this->assertIsArray($json, "the runner must finish (stdout: {$res['stdout']} stderr: {$res['stderr']})");
        return $json;
    }

    /** @return array<string, array{string}> */
    public static function statementFailures(): array
    {
        return ['no file' => ['absent'], 'blank file with exit 1' => ['blank']];
    }

    #[PHPUnit\Framework\Attributes\DataProvider('statementFailures')]
    public function testAStatementThatCannotBeMadeSendsNothingAndTheNextRecipientGoesOn(string $variant): void
    {
        self::setUpDatabase();
        [$converter, $dir] = self::failingFirstConverter($variant);
        try {
            $run = $this->statementRun('ticked', $converter);
        } finally {
            array_map('unlink', glob("$dir/*") ?: []);
            rmdir($dir);
        }

        [$first, $second] = $run['accounts'];
        $this->assertSame([], $first['mails'], 'no invoices go out without the statement');
        $this->assertTrue($first['returned']['statementFailed']);
        $this->assertFalse($first['returned']['sent']);
        if (is_executable('/usr/bin/ps2pdf')) {
            $this->assertCount(1, $second['mails'], 'the next recipient is sent as normal');
            $this->assertSame('kontoudtog.pdf', $second['mails'][0]['file']);
            $this->assertGreaterThan(0, $second['mails'][0]['file_bytes']);
            $this->assertSame(['fakt1.pdf'], $second['mails'][0]['extra']);
            $this->assertFalse($second['returned']['statementFailed']);
            $this->assertTrue($second['returned']['sent']);
        }
    }

    public function testAnUntickedStatementIsSentAsBeforeEvenWhenTheConversionFails(): void
    {
        self::setUpDatabase();
        [$converter, $dir] = self::failingFirstConverter('absent');
        try {
            $run = $this->statementRun('plain', $converter);
        } finally {
            array_map('unlink', glob("$dir/*") ?: []);
            rmdir($dir);
        }

        // Unchanged behaviour without the box: kontoprint() hands the statement to send_mails() and returns null.
        $this->assertCount(1, $run['accounts'][0]['mails']);
        $this->assertSame([], $run['accounts'][0]['mails'][0]['extra']);
        $this->assertNull($run['accounts'][0]['returned']);
        $this->assertCount(1, $run['accounts'][1]['mails']);
    }

    public function testAStatementThatAlonePassesTheLimitIsReported(): void
    {
        require_once __DIR__ . '/../../../includes/formFuncIncludes/statementInvoices.php';
        $this->assertFalse(statementAttachmentsWithinLimit(399, [], 400)['statementTooLarge'], 'below');
        $this->assertFalse(statementAttachmentsWithinLimit(400, [], 400)['statementTooLarge'], 'exactly the limit fits');
        $this->assertTrue(statementAttachmentsWithinLimit(401, [], 400)['statementTooLarge'], 'above');

        $dir = sys_get_temp_dir() . '/sd916_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/f1.pdf", 'x');
        try {
            $fit = statementAttachmentsWithinLimit(401, [['path' => "$dir/f1.pdf", 'name' => 'f1.pdf', 'fakturanr' => '1']], 400);
        } finally {
            unlink("$dir/f1.pdf");
            rmdir($dir);
        }
        $this->assertSame([], $fit['included'], 'nothing is attached to a statement that is already too large');
        $this->assertSame(['1'], $fit['skipped']);
    }

    public function testInvoicesThatWouldMakeTheMailTooLargeAreLeftOutAndNamed(): void
    {
        require_once __DIR__ . '/../../../includes/formFuncIncludes/statementInvoices.php';
        $dir = sys_get_temp_dir() . '/sd916_' . getmypid() . '_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $files = [];
        foreach ([['1', 150], ['2', 300], ['3', 40]] as [$invoiceNo, $size]) {
            file_put_contents("$dir/f$invoiceNo.pdf", str_repeat('x', $size));
            $files[] = ['path' => "$dir/f$invoiceNo.pdf", 'name' => "f$invoiceNo.pdf", 'fakturanr' => $invoiceNo];
        }
        $files[] = ['path' => "$dir/missing.pdf", 'name' => 'missing.pdf', 'fakturanr' => '4'];
        try {
            $fit = statementAttachmentsWithinLimit(200, $files, 400);
        } finally {
            array_map('unlink', glob("$dir/*") ?: []);
            rmdir($dir);
        }

        $this->assertSame(['1', '3'], array_column($fit['included'], 'fakturanr'), '200 + 150 + 40 stays within 400');
        $this->assertSame(['2', '4'], $fit['skipped'], 'the 300 byte invoice and the missing file are named as left out');
        $this->assertSame(7 * 1024 * 1024, STATEMENT_MAIL_ATTACHMENT_LIMIT);
    }
}
