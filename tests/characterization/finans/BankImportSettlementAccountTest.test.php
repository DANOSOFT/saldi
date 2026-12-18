<?php
// tests/characterization/finans/BankImportSettlementAccountTest.test.php
//
// SST-1020: a bank statement line for a kommission settlement, «Afr: <account> ...», goes to that debtor.
//
// The settlement writes «Afr: <account> - <name>» (debitor/betalinger.php) or «Afr: <account> <from> - <to>»
// (Afregn kommission) into the payment reference, and the bank statement repeats it. The bank import
// (finans/bankimport.php) read the account as the 4 characters after «Afr: », so «Afr: 10000 ...» went to debtor
// 1000 and «Afr: 11000 ...» to debtor 1100. It now reads all digits after «Afr:».
//
// The test imports a file with outgoing payments for neighbouring accounts and checks each journal line's debtor.
// kreditor/betalinger.php writes the same «Afr: <account> - <name>» for a creditor payment, so a line in that form is
// left unmatched when a creditor has the same account number, and a line for a debtor that does not exist is too.
// Only the settlement's period form is written for debtors alone, so it still goes to the debtor (CodeRabbit).
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created (SST-1020).
// 20261218 CL/MMR SST-1020 The debtors exist; debtor and creditor with the same number, and no such debtor (CodeRabbit).
//                 A rejected line stays unmatched (no older date rule, no type from the line before), and a period needs both dates (Codex).
//                 Both dates must be real dates (Codex).

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class BankImportSettlementAccountTest extends TestCase
{
    private const RUNNER = __DIR__ . '/support/run_bank_import_page.php';

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $year;
    private static int $bankAccount;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        // The import reads dates relative to today and refuses lines outside the active fiscal year.
        self::$year = (int)date('Y');
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE grupper SET box1 = '01', box2 = $1, box3 = '12', box4 = $1, box5 = 'on' WHERE art = 'RA' AND kodenr = '1'",
            [(string)self::$year]
        );
        $account = CharacterizationEnv::one(
            self::$tenant,
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = 1 AND kontotype = 'D' AND (moms IS NULL OR moms = '')
             ORDER BY kontonr LIMIT 1"
        );
        self::assertNotNull($account, 'the installed tenant has a plain finance account');
        self::$bankAccount = (int)$account['kontonr'];
        foreach (['999', '1000', '9999', '10000', '11000', '19999', '12', '13', '14', '16', '18', '19'] as $debtor) {
            self::address('D', $debtor);
        }
        foreach (['12', '14', '15', '18', '19'] as $creditor) {
            self::address('K', $creditor);
        }
    }

    /** A made-up debtor (D) or creditor (K) with the account number $accountNo. */
    private static function address(string $art, string $accountNo): void
    {
        $group = CharacterizationEnv::one(self::$tenant, 'SELECT kodenr FROM grupper WHERE art = $1 ORDER BY kodenr LIMIT 1', [$art . 'G']);
        CharacterizationEnv::rows(
            self::$tenant,
            'INSERT INTO adresser (kontonr, firmanavn, art, gruppe) VALUES ($1, $2, $3, $4)',
            [$accountNo, "Chartest $art $accountNo", $art, $group ? (int)$group['kodenr'] : 1]
        );
    }

    public static function tearDownAfterClass(): void
    {
        // The page's session (the runner starts it with the seeded session id) is this run's.
        $session = rtrim(sys_get_temp_dir(), '/') . '/sess_' . CharacterizationEnv::sessionId();
        if (file_exists($session)) {
            unlink($session);
        }
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    public function test_a_settlement_payment_goes_to_the_debtor_with_all_its_digits(): void
    {
        $y = self::$year;
        $texts = [
            'Afr: 999 - Kunde A'                => '999',
            'Afr: 1000 - Kunde B'               => '1000',
            'Afr: 9999 01-11-26 - 30-11-26'     => '9999',
            'Afr: 10000 - Kunde C'              => '10000',
            'Afr: 11000 01-11-26 - 30-11-26'    => '11000',
            'Afr: 19999 - Kunde D'              => '19999',
        ];
        $file = "Dato;Tekst;Beløb\n";
        foreach (array_keys($texts) as $text) {
            $file .= "02-01-$y;$text;-500,00\n";
        }

        $kladdeId = $this->kladde();
        $this->import($kladdeId, $file);

        $lines = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT beskrivelse, d_type, debet, kredit FROM kassekladde WHERE kladde_id = $1 ORDER BY id',
            [$kladdeId]
        );
        $this->assertSame(array_keys($texts), array_column($lines, 'beskrivelse'));
        foreach ($lines as $line) {
            $this->assertSame('D', $line['d_type'], $line['beskrivelse']);
            $this->assertSame($texts[$line['beskrivelse']], (string)(int)$line['debet'], $line['beskrivelse']);
            $this->assertSame(self::$bankAccount, (int)$line['kredit'], $line['beskrivelse']);
        }
    }

    /**
     * «Afr: N - Name» is what both payment lists write. With a creditor N as well as a debtor N the line is left
     * unmatched; with only a creditor N or no debtor N too. The settlement's period form goes to the debtor even when
     * a creditor has the number, and «Afr: N - Name» goes to the debtor when no creditor has it.
     */
    public function test_a_reference_a_creditor_payment_also_has_is_not_matched_to_a_debtor(): void
    {
        $y = self::$year;
        $texts = [
            'Afr: 12 - Leverandør A'         => null,   // debtor 12 and creditor 12
            'Afr: 13 - Kunde E'              => '13',   // debtor 13 only
            'Afr: 14 01-11-26 - 30-11-26'    => '14',   // debtor 14 and creditor 14, settlement period form
            'Afr: 15 - Leverandør B'         => null,   // creditor 15 only
            'Afr: 17 - Ingen'                => null,   // neither
            'Afr: 16'                        => '16',   // debtor 16 only, text cut after the number
        ];
        $file = "Dato;Tekst;Beløb\n";
        foreach (array_keys($texts) as $text) {
            $file .= "02-01-$y;$text;-500,00\n";
        }

        $kladdeId = $this->kladde();
        $this->import($kladdeId, $file);

        $lines = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT beskrivelse, d_type, debet, kredit FROM kassekladde WHERE kladde_id = $1 ORDER BY id',
            [$kladdeId]
        );
        $this->assertSame(array_keys($texts), array_column($lines, 'beskrivelse'));
        foreach ($lines as $line) {
            $expected = $texts[$line['beskrivelse']];
            if ($expected === null) {
                $this->assertSame(0, (int)$line['debet'], $line['beskrivelse'] . ' is left for the user to match');
            } else {
                $this->assertSame('D', $line['d_type'], $line['beskrivelse']);
                $this->assertSame($expected, (string)(int)$line['debet'], $line['beskrivelse']);
            }
            $this->assertSame(self::$bankAccount, (int)$line['kredit'], $line['beskrivelse']);
        }
    }

    /**
     * Once «Afr: N ...» is recognised, commissionSettlementDebtor() alone decides: a rejected line is not matched by the
     * older date rule (hyphens at the end of the text) and keeps no debtor type from the line before. Only a whole
     * period, with both dates as Afregn kommission or a dashed date writes them, counts as a debtor-only text. Rejected
     * lines come right after matched ones, so a type carried over would show.
     */
    public function test_a_rejected_reference_stays_unmatched_and_a_period_needs_both_dates(): void
    {
        $y = self::$year;
        $texts = [
            'Afr: 13 - Kunde E'                     => '13',
            'Afr: 12 - Leverandør 31-12-2026'       => null,   // older rule: hyphens at -8 and -5
            'Afr: 14 01112026 - 30112026'           => '14',   // Afregn kommission's own form, shared number
            'Afr: 12 - ABC-DE-FGHI'                 => null,
            'Afr: 14 01-11-2026 - 30-11-2026'       => '14',
            'Afr: 15 01-11-2026 - 30-11-2026'       => null,   // creditor 15 only
            'Afr: 16'                               => '16',
            'Afr: 17 01-11-2026 - 30-11-2026'       => null,   // neither
            'Afr: 19 01-11-26 - 30-11-26'           => '19',
            'Afr: 12 3M'                            => null,   // one digit is no period
            'Afr: 18 - Kunde F'                     => null,   // debtor and creditor 18
            'Afr: 12 1'                             => null,
            'Afr: 19 - Leverandør 31-12-2026'       => null,
            'Afr: 12 2026 invoice'                  => null,   // a year alone is no period
            'Afr: 12 123456 - 654321'               => null,   // numbers that are no dates
            'Afr: 12 01022026 - 29022026'           => null,   // no 29 February in 2026
            'Afr: 12 01022024 - 29022024'           => '12',   // leap day 2024
            'Afr: 12 01-11-26 - 31-11-26'           => null,   // no 31 November
            'Afr: 12 01-11-26 - 30-11-26'           => '12',
            'Afr: 12 31-04-2026 - 01-05-2026'       => null,   // no 31 April
        ];
        $file = "Dato;Tekst;Beløb\n";
        foreach (array_keys($texts) as $text) {
            $file .= "02-01-$y;$text;-100,00\n";
        }

        $kladdeId = $this->kladde();
        $this->import($kladdeId, $file);

        $lines = CharacterizationEnv::rows(
            self::$tenant,
            'SELECT beskrivelse, d_type, debet, kredit, amount FROM kassekladde WHERE kladde_id = $1 ORDER BY id',
            [$kladdeId]
        );
        $this->assertSame(array_keys($texts), array_column($lines, 'beskrivelse'));
        foreach ($lines as $line) {
            $expected = $texts[$line['beskrivelse']];
            $this->assertSame($expected === null ? '' : 'D', (string)$line['d_type'], $line['beskrivelse']);
            $this->assertSame($expected ?? '0', (string)(int)$line['debet'], $line['beskrivelse']);
            $this->assertSame(self::$bankAccount, (int)$line['kredit'], $line['beskrivelse']);
            $this->assertEqualsWithDelta(100.0, (float)$line['amount'], 0.001, $line['beskrivelse']);
        }
    }

    private function kladde(): int
    {
        $id = CharacterizationEnv::nextId(self::$tenant, 'kladdeliste');
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdedate, bogfort, kladdenote, oprettet_af) VALUES ($1, CURRENT_DATE, '', 'chartest', 'chartest')",
            [$id]
        );
        return $id;
    }

    /** «Vis» then «Importér», as a user does. */
    private function import(int $kladdeId, string $content): void
    {
        // The page reads the file type from the name, so the file tempnam() made is renamed to *.csv.
        $made = tempnam(sys_get_temp_dir(), 'bankimport');
        $path = $made . '.csv';
        rename($made, $path);
        file_put_contents($path, $content);
        try {
            foreach (['show', 'import'] as $mode) {
                $run = CharacterizationEnv::runChild(self::RUNNER, [
                    CharacterizationEnv::sessionId(), $mode, $kladdeId, $path, (string)self::$bankAccount,
                ]);
                $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
                $this->assertStringContainsString('CHARTEST_PAGE_DONE', $run['stdout'], $run['stderr']);
            }
        } finally {
            // «Importér» removes the file and the preview's copy (<file>2); a failed run may leave them.
            foreach ([$path, $path . '2'] as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }
        }
    }
}
