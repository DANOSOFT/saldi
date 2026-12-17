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
//
// Requires the local test database - skips cleanly otherwise.
//
// History:
// 20261217 CL/MMR Created (SST-1020).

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
