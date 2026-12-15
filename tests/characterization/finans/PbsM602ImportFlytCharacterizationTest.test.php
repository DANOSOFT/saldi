<?php
// tests/characterization/finans/PbsM602ImportFlytCharacterizationTest.test.php
//
// Characterization tests for the Betalingsservice/PBS import to the cash journal (finans/pbsm602import.php).
//
// A Betalingsservice file that only holds new registrations (BS0603, BS042 records 0231) and no payments (BS042
// 0236/0297) is shown with «Vis», which applies the registrations to the debtors at once. «Flyt» then has no payment
// line to move: it used to stop with a PHP 8 TypeError (count() on null) in flyt_data(). These tests pin that «Flyt»
// shows a message instead, writes nothing to the cash journal and leaves the registrations applied by «Vis» as they
// are, and that a file with payments is still moved as before.
//
// All PBS files are made up: invented customer numbers, mandate numbers and amounts.
//
// Requires a PostgreSQL tenant (see tests/characterization/README.md) - skips cleanly otherwise.
//
// History:
// 20261215 CL/MMR SST-1147: created.
//                 Codex round 1: only folders the fixture created are removed, failures are reported, the return link and no redirect are asserted.
//                 Codex round 2: the fixture also runs first in a fresh checkout without temp/ and never removes temp/ itself.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class PbsM602ImportFlytCharacterizationTest extends TestCase
{
    private const CUSTOMER_A = '9001';
    private const CUSTOMER_B = '9002';
    private const MODKONTO = 5820;

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static string $importDir = '';
    /** @var list<string> Folders this class created (innermost last), the only ones it removes again. */
    private static array $createdDirs = [];

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());

        foreach ([self::CUSTOMER_A => 'Testkunde A', self::CUSTOMER_B => 'Testkunde B'] as $kontonr => $name) {
            CharacterizationEnv::rows(self::$tenant, "DELETE FROM adresser WHERE art = 'D' AND kontonr = $1", [$kontonr]);
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO adresser (id, kontonr, firmanavn, art, pbs, pbs_nr) VALUES ($1, $2, $3, 'D', '', '')",
                [CharacterizationEnv::nextId(self::$tenant, 'adresser'), $kontonr, $name]
            );
        }

        // The page reads ../temp/<db>/m602/ (finans/pbsm602import.php). The shared temp/ root may be missing in a fresh
        // checkout: it is created when needed but never recorded, so only the test database's folders are removed again.
        $tenantTempDir = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
        foreach ([$tenantTempDir, $tenantTempDir . '/m602'] as $dir) {
            if (!is_dir($dir)) {
                if (!mkdir($dir, 0777, true)) {
                    throw new RuntimeException('could not create ' . $dir);
                }
                self::$createdDirs[] = $dir;
            }
        }
        self::$importDir = $tenantTempDir . '/m602/';
    }

    public static function tearDownAfterClass(): void
    {
        try {
            if (self::$importDir !== '') {
                self::clearImportDir();
            }
            // Remove only the folders this class created, innermost first, with the files the page wrote in them
            // (e.g. the journal log transaktion() writes in temp/<db>/). A failure is reported, not hidden.
            foreach (array_reverse(self::$createdDirs) as $dir) {
                if (!is_dir($dir)) {
                    continue;
                }
                foreach (scandir($dir) ?: [] as $entry) {
                    $path = $dir . '/' . $entry;
                    if (is_file($path) && !unlink($path)) {
                        throw new RuntimeException('could not remove ' . $path);
                    }
                }
                if (!rmdir($dir)) {
                    throw new RuntimeException('could not remove ' . $dir);
                }
            }
            self::$createdDirs = [];
        } finally {
            if (isset(self::$tenant) && self::$tenant) {
                pg_close(self::$tenant);
                self::$tenant = null;
                CharacterizationEnv::teardownTenant();
            }
        }
    }

    protected function setUp(): void
    {
        self::clearImportDir();
    }

    private static function clearImportDir(): void
    {
        foreach (glob(self::$importDir . '*') ?: [] as $file) {
            if (is_file($file) && !unlink($file)) {
                throw new RuntimeException('could not remove ' . $file);
            }
        }
    }

    /**
     * One fixed-width PBS record: the fields are placed at the 0-based offsets the page reads with substr().
     *
     * @param array<int, string> $fields offset => text
     */
    private static function record(string $type, array $fields): string
    {
        $line = str_pad($type, 128, ' ');
        foreach ($fields as $offset => $text) {
            $line = substr_replace($line, $text, $offset, strlen($text));
        }
        return rtrim($line);
    }

    private static function customerField(string $kontonr): string
    {
        return str_pad($kontonr, 15, '0', STR_PAD_LEFT);
    }

    /** A BS0603 file (agreement changes) with only new registrations (0231), no payments. */
    private static function registrationsOnlyFile(): string
    {
        return implode("\r\n", [
            self::record('BS002', [16 => '0603']),
            self::record('BS012', [49 => '011226']),
            self::record('BS042', [13 => '0231', 25 => self::customerField(self::CUSTOMER_A), 40 => '000000111']),
            self::record('BS042', [13 => '0231', 25 => self::customerField(self::CUSTOMER_B), 40 => '000000222']),
            self::record('BS092', [16 => '0603']),
            self::record('BS992', []),
        ]) . "\r\n";
    }

    /** A BS0602 file (payments) with two Betalingsservice payments (0236) on the same day. */
    private static function paymentsFile(): string
    {
        return implode("\r\n", [
            self::record('BS002', [16 => '0602']),
            self::record('BS042', [13 => '0236', 25 => self::customerField(self::CUSTOMER_A), 40 => '000000111',
                103 => '011226', 115 => str_pad('25000', 13, '0', STR_PAD_LEFT)]),
            self::record('BS042', [13 => '0236', 25 => self::customerField(self::CUSTOMER_B), 40 => '000000222',
                103 => '011226', 115 => str_pad('12550', 13, '0', STR_PAD_LEFT)]),
            self::record('BS092', [16 => '0602']),
            self::record('BS992', []),
        ]) . "\r\n";
    }

    private function putImportFile(string $name, string $content): void
    {
        $this->assertNotFalse(file_put_contents(self::$importDir . $name, $content));
    }

    private function createKladde(): int
    {
        $id = CharacterizationEnv::nextId(self::$tenant, 'kladdeliste');
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdedate, bogfort, kladdenote, oprettet_af)
             VALUES ($1, CURRENT_DATE, '', 'pbsm602 chartest', 'chartest')",
            [$id]
        );
        return $id;
    }

    private function runPage(string $action, int $kladdeId, int $bilag = 7): string
    {
        $result = CharacterizationEnv::runChild(
            __DIR__ . '/support/run_pbsm602import_page.php',
            [CharacterizationEnv::sessionId(), $action, $kladdeId, self::MODKONTO, $bilag]
        );
        $output = $result['stdout'] . $result['stderr'];
        $this->assertSame(0, $result['exit'], $output);
        $this->assertStringNotContainsString('TypeError', $output);
        $this->assertStringNotContainsString('Fatal error', $output);
        return $output;
    }

    /** No PHP warning or notice raised by the import page itself (the session bootstrap has its own legacy ones). */
    private function assertNoPageWarnings(string $output): void
    {
        $this->assertDoesNotMatchRegularExpression('/pbsm602import\.php on line \d+/', $output);
    }

    /** «Flyt» without payments: the message, the link back to this journal, and no automatic redirect. */
    private function assertNothingMovedMessage(string $output, int $kladdeId): void
    {
        $this->assertStringContainsString('Filen indeholder ingen indbetalinger', $output);
        $this->assertStringContainsString(
            '<a href="kassekladde.php?kladde_id=' . $kladdeId . '">Tilbage til kassekladden</a>',
            $output
        );
        $this->assertStringNotContainsString('http-equiv="refresh"', $output);
    }

    private function journalRows(int $kladdeId): array
    {
        return CharacterizationEnv::rows(
            self::$tenant,
            "SELECT bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, amount
             FROM kassekladde WHERE kladde_id = $1 ORDER BY id",
            [$kladdeId]
        );
    }

    /** @return array<string, array{pbs: string, pbs_nr: string}> */
    private function agreements(): array
    {
        $out = [];
        foreach (CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr, pbs, pbs_nr FROM adresser WHERE art = 'D' AND kontonr IN ($1, $2) ORDER BY kontonr",
            [self::CUSTOMER_A, self::CUSTOMER_B]
        ) as $row) {
            $out[$row['kontonr']] = ['pbs' => (string)$row['pbs'], 'pbs_nr' => (string)$row['pbs_nr']];
        }
        return $out;
    }

    private function pbsKunderCount(): int
    {
        $r = CharacterizationEnv::one(self::$tenant, 'SELECT count(*) AS n FROM pbs_kunder');
        return (int)$r['n'];
    }

    public function test_registrations_only_file_is_applied_on_show_and_flyt_moves_nothing_without_error(): void
    {
        $this->putImportFile('bs0603-tilmeldinger.txt', self::registrationsOnlyFile());
        $kladdeId = $this->createKladde();
        $pbsKunderBefore = $this->pbsKunderCount();

        // «Vis»: the registrations are applied to the debtors when the file is shown.
        $shown = $this->runPage('vis', $kladdeId);
        $this->assertNoPageWarnings($shown);
        $this->assertStringContainsString('Testkunde A Tilmeldt', $shown);
        $this->assertStringContainsString('Testkunde B Tilmeldt', $shown);
        $expected = [
            self::CUSTOMER_A => ['pbs' => 'on', 'pbs_nr' => '000000111'],
            self::CUSTOMER_B => ['pbs' => 'on', 'pbs_nr' => '000000222'],
        ];
        $this->assertSame($expected, $this->agreements());

        // «Flyt»: no payment line, so nothing is moved; a message is shown instead of a PHP error.
        $moved = $this->runPage('flyt', $kladdeId);
        $this->assertNoPageWarnings($moved);
        $this->assertNothingMovedMessage($moved, $kladdeId);
        $this->assertSame([], $this->journalRows($kladdeId));

        // The registrations applied by «Vis» stay as they are, and pbs_kunder gets no extra rows.
        $this->assertSame($expected, $this->agreements());
        $this->assertSame($pbsKunderBefore, $this->pbsKunderCount());
    }

    public function test_show_and_flyt_with_no_file_end_without_error(): void
    {
        $kladdeId = $this->createKladde();

        $shown = $this->runPage('vis', $kladdeId);
        $this->assertNoPageWarnings($shown);
        $this->assertStringContainsString('name="submit" value="Flyt"', $shown);

        $moved = $this->runPage('flyt', $kladdeId);
        $this->assertNoPageWarnings($moved);
        $this->assertNothingMovedMessage($moved, $kladdeId);
        $this->assertSame([], $this->journalRows($kladdeId));
    }

    public function test_payments_file_is_moved_to_the_journal_as_before(): void
    {
        $this->putImportFile('bs0602-indbetalinger.txt', self::paymentsFile());
        $kladdeId = $this->createKladde();

        $moved = $this->runPage('flyt', $kladdeId, 7);

        $this->assertStringNotContainsString('Filen indeholder ingen indbetalinger', $moved);
        $this->assertStringContainsString('URL=kassekladde.php?kladde_id=' . $kladdeId, $moved);
        $rows = array_map(static function (array $row): array {
            return [
                (int)$row['bilag'], $row['transdate'], $row['beskrivelse'], $row['d_type'], (string)(int)$row['debet'],
                $row['k_type'], (string)(int)$row['kredit'], round((float)$row['amount'], 2),
            ];
        }, $this->journalRows($kladdeId));
        $this->assertSame([
            [7, '2026-12-01', 'Indbetaling via BS. Kunde 9001', 'F', '0', 'D', '9001', 250.0],
            [7, '2026-12-01', 'Indbetaling via BS. Kunde 9002', 'F', '0', 'D', '9002', 125.5],
            [7, '2026-12-01', 'PBS Samlet betaling', 'F', (string)self::MODKONTO, 'F', '0', 375.5],
        ], $rows);
    }
}
