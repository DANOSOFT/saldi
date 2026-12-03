<?php
// --- tests/characterization/finans/JournalCsvExportTest.test.php --- 20261203 CL/MMR ---
// Copyright (c) 2026 Danosoft ApS
// Licensed under the GNU General Public License, version 2 or later.
// 20261203 CL/MMR SD-706 The cash journal CSV export on a fresh tenant: every saved line of an open or posted journal.
//
// finans/kassekladde_includes/journalCsvExport.php runs in its own process with a seeded session
// (support/run_journal_csv_export.php), as the CSV link in the journal header opens it. A journal with more lines
// than a grid page (100) must come out whole, in the user's saved sorting, with the fixed columns of SD-706.
// The cell formats are covered without a database by JournalCsvFormatTest.
//
// Requires the PostgreSQL test master (see tests/README.md); skips cleanly otherwise.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class JournalCsvExportTest extends TestCase
{
    private const OPEN_LINES = 150;

    /** @var \PgSql\Connection */
    private static $tenant;
    private static int $regnaar;
    private static int $openJournal;
    private static int $postedJournal;
    /** @var array{kontonr: string, moms: string} A finance account with its own VAT code. */
    private static array $vatAccount;
    private static string $plainAccount;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        $ra = CharacterizationEnv::one(self::$tenant, "SELECT max(kodenr::int) AS ra FROM grupper WHERE art = 'RA'");
        self::$regnaar = (int)$ra['ra'];

        $vat = CharacterizationEnv::one(
            self::$tenant,
            "SELECT kontonr::text AS kontonr, moms FROM kontoplan
             WHERE regnskabsaar = $1 AND kontotype = 'D' AND moms IS NOT NULL AND moms <> '' ORDER BY kontonr LIMIT 1",
            [self::$regnaar]
        );
        $plain = CharacterizationEnv::one(
            self::$tenant,
            "SELECT kontonr::text AS kontonr FROM kontoplan
             WHERE regnskabsaar = $1 AND kontotype = 'D' AND (moms IS NULL OR moms = '') ORDER BY kontonr LIMIT 1",
            [self::$regnaar]
        );
        if ($vat === null || $plain === null) {
            self::markTestSkipped('The installed chart of accounts has no finance account with and without a VAT code.');
        }
        self::$vatAccount = array('kontonr' => $vat['kontonr'], 'moms' => trim($vat['moms']));
        self::$plainAccount = $plain['kontonr'];

        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1) VALUES ('Euro', 'V', '701', 'VK', 'EUR')"
        );

        // An open journal with more lines than one grid page, numbered so that a sort is visible in the file
        $open = array();
        for ($i = 1; $i <= self::OPEN_LINES; $i++) {
            $open[] = array('bilag' => $i, 'tekst' => "Linje $i", 'debet' => self::$plainAccount, 'kredit' => self::$plainAccount, 'amount' => $i);
        }
        self::$openJournal = self::journal('-', 'Rettelser 2. kvt 2026', $open);

        // A posted journal with one line of every kind the columns have to carry
        self::$postedJournal = self::journal('V', 'Bogført: Ærø', array(
            array(
                'bilag' => 1, 'transdate' => '2026-03-05', 'tekst' => 'Husleje; "marts" på Ærø', 'debet' => self::$vatAccount['kontonr'],
                'kredit' => self::$plainAccount, 'amount' => 1234.5, 'faktura' => 'F-17', 'afd' => 3, 'projekt' => 'P-9',
            ),
            array(
                'bilag' => 2, 'transdate' => '2026-03-06', 'tekst' => '=SUM(A1)', 'd_type' => 'D', 'debet' => 1001, 'k_type' => 'K', 'kredit' => 2002,
                'amount' => 99, 'forfaldsdate' => '2026-04-05', 'valuta' => 701,
            ),
            array(
                'bilag' => 3, 'transdate' => '2026-03-07', 'tekst' => 'Kun kredit', 'debet' => 0, 'kredit' => self::$vatAccount['kontonr'],
                'amount' => 10,
            ),
        ));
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
     * Saves a journal and its lines the way the page stores them.
     *
     * @param string $bogfort '-' open, 'V' posted.
     * @param list<array<string, mixed>> $lines
     * @return int The journal's id.
     */
    private static function journal(string $bogfort, string $note, array $lines): int
    {
        $id = CharacterizationEnv::nextId(self::$tenant, 'kladdeliste');
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kladdeliste (id, kladdedate, bogfort, kladdenote, hvem, oprettet_af, tidspkt) VALUES ($1, CURRENT_DATE, $2, $3, '', 'sd706', '')",
            [$id, $bogfort, $note]
        );
        $pos = 0;
        foreach ($lines as $line) {
            CharacterizationEnv::rows(
                self::$tenant,
                "INSERT INTO kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, faktura, amount, momsfri,
                                          afd, projekt, valuta, forfaldsdate, kladde_id, pos)
                 VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, '', $10, $11, $12, $13, $14, $15)",
                [
                    $line['bilag'], $line['transdate'] ?? '2026-02-01', $line['tekst'], $line['d_type'] ?? 'F', $line['debet'],
                    $line['k_type'] ?? 'F', $line['kredit'], $line['faktura'] ?? '', $line['amount'], $line['afd'] ?? 0,
                    $line['projekt'] ?? '', $line['valuta'] ?? 0, $line['forfaldsdate'] ?? null, $id, ++$pos,
                ]
            );
        }
        return $id;
    }

    /**
     * Runs the export page for a journal in its own process.
     *
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private static function export($kladdeId, ?string $thisDb = null): array
    {
        return CharacterizationEnv::runChild(
            __DIR__ . '/support/run_journal_csv_export.php',
            [CharacterizationEnv::sessionId(), $kladdeId, $thisDb ?? CharacterizationEnv::testDb()]
        );
    }

    /**
     * What a download must not change: the journal's lines and status, the users' USET rows and the
     * opening-balance check's settings.
     *
     * @return array<string, mixed>
     */
    private static function tenantState(): array
    {
        return array(
            'lines' => CharacterizationEnv::one(self::$tenant, 'SELECT count(*) AS n, sum(amount) AS s FROM kassekladde'),
            'journals' => CharacterizationEnv::rows(self::$tenant, 'SELECT id, bogfort, kladdenote, hvem, tidspkt FROM kladdeliste ORDER BY id'),
            'uset' => CharacterizationEnv::rows(self::$tenant, "SELECT kodenr, box1, box3 FROM grupper WHERE art = 'USET' ORDER BY kodenr"),
            'opening' => CharacterizationEnv::rows(
                self::$tenant,
                "SELECT var_name, var_value FROM settings WHERE var_name LIKE 'openingBalance%' ORDER BY var_name"
            ),
            'user' => CharacterizationEnv::one(self::$tenant, "SELECT regnskabsaar, rettigheder FROM brugere WHERE brugernavn = 'chartest'"),
        );
    }

    /**
     * The test session's own rights string (seeded by TestDatabase, every module allowed).
     */
    private static function sessionRights(): string
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        try {
            $row = CharacterizationEnv::one($master, 'SELECT rettigheder FROM online WHERE session_id = $1', [CharacterizationEnv::sessionId()]);
        } finally {
            pg_close($master);
        }
        return (string)$row['rettigheder'];
    }

    /**
     * Runs $run as a new, ordinary session: not an auditor (online.revisor NULL, so online.php reads the user's own
     * row), with no fiscal year on the session or the user, and with $rights on both. Everything is put back after.
     *
     * @return array{0: array<string, mixed>, 1: mixed, 2: array<string, mixed>} tenantState() before, $run's result, tenantState() after.
     */
    private static function asNewSession(string $rights, callable $run): array
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        $sid = CharacterizationEnv::sessionId();
        $session = CharacterizationEnv::one($master, 'SELECT revisor::text AS revisor, regnskabsaar, rettigheder FROM online WHERE session_id = $1', [$sid]);
        $user = CharacterizationEnv::one(self::$tenant, "SELECT regnskabsaar, rettigheder FROM brugere WHERE brugernavn = 'chartest'");
        CharacterizationEnv::rows($master, 'UPDATE online SET revisor = NULL, regnskabsaar = NULL, rettigheder = $1 WHERE session_id = $2', [$rights, $sid]);
        CharacterizationEnv::rows(self::$tenant, "UPDATE brugere SET regnskabsaar = NULL, rettigheder = $1 WHERE brugernavn = 'chartest'", [$rights]);
        try {
            $before = self::tenantState();
            $result = $run();
            $after = self::tenantState();
        } finally {
            CharacterizationEnv::rows(
                $master,
                'UPDATE online SET revisor = $1::boolean, regnskabsaar = $2, rettigheder = $3 WHERE session_id = $4',
                [$session['revisor'], $session['regnskabsaar'], $session['rettigheder'], $sid]
            );
            CharacterizationEnv::rows(
                self::$tenant,
                "UPDATE brugere SET regnskabsaar = $1, rettigheder = $2 WHERE brugernavn = 'chartest'",
                [$user['regnskabsaar'], $user['rettigheder']]
            );
            pg_close($master);
        }
        return array($before, $result, $after);
    }

    /**
     * The test session's navigation stack (includes/stdFunc/navStack.php, _nav_file()).
     */
    private static function navFile(): string
    {
        $dir = dirname(__DIR__, 3) . '/temp';
        // The app's runtime folder: without it no stack could be written, and the check below would prove nothing
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        return $dir . '/nav_' . preg_replace('/[^a-zA-Z0-9]/', '', CharacterizationEnv::sessionId()) . '.json';
    }

    /**
     * Runs journalCsv.php's functions in this process against the tenant, with the connection globals connect.php
     * sets on a page (db_select() and findtekst() read them), and puts the globals back afterwards.
     *
     * @return mixed What $run returns.
     */
    private static function inTenant(callable $run)
    {
        $root = dirname(__DIR__, 3);
        require_once $root . '/includes/db_query.php';
        require_once $root . '/includes/std_func.php';
        require_once $root . '/finans/kassekladde_includes/journalCsv.php';
        $values = array(
            'connection' => self::$tenant, 'db' => CharacterizationEnv::testDb(), 'db_type' => 'postgresql',
            'db_encode' => 'UTF8', 'sqdb' => CharacterizationEnv::masterDb(),
        );
        $saved = array();
        foreach ($values as $name => $value) {
            $saved[$name] = $GLOBALS[$name] ?? null;
            $GLOBALS[$name] = $value;
        }
        // db_select() reads the request's path (get_relative()) and address, which a page always has
        $server = array('REQUEST_URI' => '/saldi/finans/kassekladde.php', 'REMOTE_ADDR' => '127.0.0.1');
        $savedServer = array();
        foreach ($server as $name => $value) {
            $savedServer[$name] = $_SERVER[$name] ?? null;
            $_SERVER[$name] = $value;
        }
        try {
            return $run();
        } finally {
            foreach ($saved as $name => $value) {
                $GLOBALS[$name] = $value;
            }
            foreach ($savedServer as $name => $value) {
                if ($value === null) {
                    unset($_SERVER[$name]);
                } else {
                    $_SERVER[$name] = $value;
                }
            }
        }
    }

    /**
     * The file's data lines as cells (BOM and header row checked and removed).
     *
     * @return list<list<string>>
     */
    private function rows(string $file): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $file, 'UTF-8 with BOM, so Excel shows æøå');
        $lines = explode("\r\n", substr($file, 3));
        $this->assertSame('', array_pop($lines), 'every line ends with CRLF');
        $header = str_getcsv(array_shift($lines), ';', '"', '');
        $this->assertSame(
            array('Bilag', 'Dato', 'Beskrivelse', 'Debet-type', 'Debet', 'Kredit-type', 'Kredit', 'Fakturanr.', 'Beløb', 'Valuta',
                'Momskode debet', 'Momskode kredit', 'Afdeling', 'Projekt', 'Forfaldsdato'),
            $header
        );
        $rows = array();
        foreach ($lines as $line) {
            $rows[] = str_getcsv($line, ';', '"', '');
        }
        return $rows;
    }

    public function testAnOpenJournalComesOutWithEveryLineNotOnlyOneGridPage(): void
    {
        $result = self::export(self::$openJournal);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $rows = $this->rows($result['stdout']);
        $this->assertCount(self::OPEN_LINES, $rows);
        $this->assertSame(array('1', '01-02-2026', 'Linje 1', 'F', self::$plainAccount, 'F', self::$plainAccount, '', '1,00', 'DKK', '', '', '', '', ''), $rows[0]);
        $this->assertSame('150,00', $rows[self::OPEN_LINES - 1][8]);
    }

    public function testAPostedJournalCarriesEveryColumn(): void
    {
        $result = self::export(self::$postedJournal);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $rows = $this->rows($result['stdout']);
        $this->assertCount(3, $rows);
        $this->assertSame(
            array('1', '05-03-2026', 'Husleje; "marts" på Ærø', 'F', self::$vatAccount['kontonr'], 'F', self::$plainAccount, 'F-17', '1234,50', 'DKK',
                self::$vatAccount['moms'], '', '3', 'P-9', ''),
            $rows[0],
            'the debit account has its own VAT code; the semicolon and quotes stay inside the description'
        );
        $this->assertSame(
            array('2', '06-03-2026', "'=SUM(A1)", 'D', '1001', 'K', '2002', '', '99,00', 'EUR', '', '', '', '', '05-04-2026'),
            $rows[1],
            'a debtor/creditor line in EUR; a formula stays text'
        );
        $this->assertSame(
            array('3', '07-03-2026', 'Kun kredit', '', '', 'F', self::$vatAccount['kontonr'], '', '10,00', 'DKK', '', self::$vatAccount['moms'], '', '', ''),
            $rows[2],
            'no debit account (saved as 0), and the credit account\'s own VAT code'
        );
    }

    /**
     * kassekladde.php adds debetvat and kreditvat when the journal opens (ensure_cash_vat_columns()), so a regnskab
     * that has not opened it since has neither; the export must not depend on them.
     */
    public function testARegnskabWithoutTheVatColumnsExportsToo(): void
    {
        $columns = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT column_name FROM information_schema.columns WHERE table_name = 'kassekladde' AND column_name IN ('debetvat', 'kreditvat')"
        );
        $this->assertSame(array(), $columns, 'a fresh regnskab has no VAT columns on the journal lines yet');

        $result = self::export(self::$postedJournal);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertCount(3, $this->rows($result['stdout']));
    }

    #[Depends('testARegnskabWithoutTheVatColumnsExportsToo')]
    public function testASavedVatCodeWinsOverTheAccountsOwn(): void
    {
        // What the journal page does on every load
        CharacterizationEnv::rows(self::$tenant, 'ALTER TABLE kassekladde ADD COLUMN IF NOT EXISTS debetvat varchar');
        CharacterizationEnv::rows(self::$tenant, 'ALTER TABLE kassekladde ADD COLUMN IF NOT EXISTS kreditvat varchar');
        CharacterizationEnv::rows(self::$tenant, "UPDATE kassekladde SET kreditvat = 'K9' WHERE kladde_id = $1 AND bilag = 3", [self::$postedJournal]);

        $rows = $this->rows(self::export(self::$postedJournal)['stdout']);

        $this->assertSame(array('', 'K9'), array_slice($rows[2], 10, 2));
        $this->assertSame(array(self::$vatAccount['moms'], ''), array_slice($rows[0], 10, 2), 'a line without a saved code still shows the account\'s own');
    }

    public function testTheLinesFollowTheUsersSavedSorting(): void
    {
        $userId = 7006;
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO grupper (beskrivelse, kode, kodenr, art, box1, box4) VALUES ('sd706', '1', $1, 'KASKL', 'amount', 'desc')",
            [$userId]
        );
        try {
            $export = self::inTenant(function () use ($userId) {
                return journalCsvExport(self::$openJournal, $userId, self::$regnaar, 1, 'DKK', 'UTF8', 'postgresql');
            });
        } finally {
            CharacterizationEnv::rows(self::$tenant, "DELETE FROM grupper WHERE art = 'KASKL' AND kode = '1' AND kodenr = $1", [$userId]);
        }

        $rows = $this->rows($export['content']);
        $this->assertSame(self::OPEN_LINES, $export['lines']);
        $this->assertSame('150', $rows[0][0], 'largest amount first, as the journal shows it to this user');
        $this->assertSame('1', $rows[self::OPEN_LINES - 1][0]);
        $this->assertSame('kassekladde_' . self::$openJournal . '_Rettelser_2_kvt_2026.csv', $export['filename']);
    }

    public function testAJournalThatDoesNotExistGivesNoFile(): void
    {
        $result = self::export(999999);

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertSame('', $result['stdout']);
    }

    /**
     * The page is a file, not a page ($skipPageInit in includes/online.php): it writes nothing in the regnskab, not even
     * what online.php sets up for a page - a user without a USET row gets none, the opening-balance check does not
     * start, and the download is no entry in the user's navigation stack (a later «Tilbage» would fetch the file again).
     */
    public function testTheExportWritesNothing(): void
    {
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM grupper WHERE art = 'USET'");
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM settings WHERE var_name IN ('openingBalanceSync', 'openingBalancePending', 'openingBalanceStop')");
        $nav = self::navFile();
        if (is_file($nav)) {
            unlink($nav);
        }
        $before = self::tenantState();

        $open = self::export(self::$openJournal);
        $posted = self::export(self::$postedJournal);

        $this->assertCount(self::OPEN_LINES, $this->rows($open['stdout']), 'the download still works for a user without a USET row');
        $this->assertCount(3, $this->rows($posted['stdout']));
        $this->assertSame($before, self::tenantState());
        $this->assertFileDoesNotExist($nav, 'the download is not in the navigation stack');
    }

    /**
     * A session whose fiscal year is empty (SST-757: users created via Sager -> Ansatte): online.php uses the newest
     * open year for the request. A page saves it on the user too; the download must not (it saves it on the session
     * only, the approved session maintenance), and it still sends the file.
     */
    public function testASessionWithoutAFiscalYearGetsTheFileWithoutSavingAYearOnTheUser(): void
    {
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM grupper WHERE art = 'USET'");
        $rights = self::sessionRights();
        list($before, $result, $after) = self::asNewSession($rights, function () {
            return self::export(self::$openJournal);
        });

        $this->assertNull($before['user']['regnskabsaar'], 'the user has no fiscal year before the download');
        $this->assertCount(self::OPEN_LINES, $this->rows($result['stdout']), 'the file has every saved line');
        $this->assertSame($before, $after, 'the regnskab is unchanged, the user still without a fiscal year');
    }

    public function testARefusedRequestGetsNoFileAndNoPageSetup(): void
    {
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM grupper WHERE art = 'USET'");
        // Position 2 of the rights string is the cash journal (modulnr 2)
        $rights = substr_replace(self::sessionRights(), '0', 2, 1);
        list($before, $result, $after) = self::asNewSession($rights, function () {
            return self::export(self::$openJournal);
        });

        $this->assertSame(0, $result['exit'], 'the refusal ends the request, it does not crash: ' . $result['stderr']);
        $this->assertStringNotContainsString("\xEF\xBB\xBF", $result['stdout'], 'no CSV file');
        $this->assertStringNotContainsString('Linje 1', $result['stdout'], 'no journal line');
        $this->assertNull($after['user']['regnskabsaar'], 'a refused download saves no fiscal year on the user either');
        $this->assertSame($before, $after);
    }

    /**
     * A regnskab whose version marker (grupper VE) is behind the master's registry: online.php runs the database
     * update, whose includes ("../includes/...") follow the working directory. From finans/kassekladde_includes/ they
     * failed and the registry update ran on the regnskab's connection, so the user got an error page instead of the
     * file. The page now runs from finans/, like the journal.
     */
    public function testAVersionMarkerBehindTheRegistryIsUpdatedAndTheFileStillComes(): void
    {
        $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
        $db = CharacterizationEnv::testDb();
        $registry = CharacterizationEnv::one($master, 'SELECT version FROM regnskab WHERE db = $1', [$db]);
        $marker = CharacterizationEnv::one(self::$tenant, "SELECT box1 FROM grupper WHERE art = 'VE'");
        CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box1 = '5.1.0' WHERE art = 'VE'");
        try {
            $result = self::export(self::$openJournal);
            $markerAfter = CharacterizationEnv::one(self::$tenant, "SELECT box1 FROM grupper WHERE art = 'VE'");
            $registryAfter = CharacterizationEnv::one($master, 'SELECT version FROM regnskab WHERE db = $1', [$db]);
        } finally {
            CharacterizationEnv::rows(self::$tenant, "UPDATE grupper SET box1 = $1 WHERE art = 'VE'", [$marker['box1']]);
            CharacterizationEnv::rows($master, 'UPDATE regnskab SET version = $1 WHERE db = $2', [$registry['version'], $db]);
            pg_close($master);
        }

        $this->assertStringNotContainsString('Failed to open stream', $result['stderr'], 'every include of the update was found');
        $this->assertCount(self::OPEN_LINES, $this->rows($result['stdout']), 'the file still comes after the update');
        $this->assertSame($registry['version'], $markerAfter['box1'], 'the update brought the regnskab to the current version');
        $this->assertSame($registry['version'], $registryAfter['version'], 'and the registry, written on the master connection');
    }

    /**
     * The column names come from the regnskab's own translation, else the keyed seed, and the download writes no
     * texts: findtekst() would add a missing key to tekster or fill a placeholder row (journalCsvText()).
     */
    public function testTheColumnNamesAreReadWithoutWritingTexts(): void
    {
        $keys = "tekst_key LIKE 'journal.export.column.%'";
        CharacterizationEnv::rows(self::$tenant, "DELETE FROM tekster WHERE $keys");
        // A placeholder (its text is its key) and the regnskab's own wording for another column
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO tekster (sprog_id, tekst_key, tekst) VALUES ('1', 'journal.export.column.debit_type', 'journal.export.column.debit_type'),
                                                                      ('1', 'journal.export.column.voucher', 'Bilagsnr.'),
                                                                      ('1', 'journal.export.column.date', '=Dato')"
        );
        $texts = "SELECT id, sprog_id, tekst_key, tekst FROM tekster WHERE $keys ORDER BY id";
        $before = CharacterizationEnv::rows(self::$tenant, $texts);
        try {
            $result = self::export(self::$openJournal);
            $after = CharacterizationEnv::rows(self::$tenant, $texts);
            $english = self::inTenant(function () {
                return journalCsvText('journal.export.column.voucher', 'Bilag', 2, 'UTF8', 'postgresql');
            });
        } finally {
            CharacterizationEnv::rows(self::$tenant, "DELETE FROM tekster WHERE $keys");
        }

        $lines = explode("\r\n", substr($result['stdout'], 3));
        $this->assertSame(
            array('Bilagsnr.', "'=Dato", 'Beskrivelse', 'Debet-type', 'Debet', 'Kredit-type', 'Kredit', 'Fakturanr.', 'Beløb', 'Valuta',
                'Momskode debet', 'Momskode kredit', 'Afdeling', 'Projekt', 'Forfaldsdato'),
            str_getcsv($lines[0], ';', '"', ''),
            'the regnskab\'s own wording wins (guarded like typed text), a placeholder falls back to the seed, the rest come from the seed'
        );
        $this->assertCount(self::OPEN_LINES + 2, $lines, 'header, every line and the final line break');
        $this->assertSame($before, $after, 'no text added or filled in');
        $this->assertSame('Voucher', $english, 'English from the seed, since the regnskab has only a Danish row');
    }

    /**
     * A journal tab opened before the user switched to another regnskab in the same session asks for the old
     * regnskab (thisDb); it must get no file, not the new regnskab's journal with the same number.
     */
    public function testATabFromBeforeASwitchOfRegnskabGetsNoFile(): void
    {
        $result = self::export(self::$openJournal, 'another_regnskab_1');

        $this->assertSame(0, $result['exit'], $result['stderr']);
        $this->assertSame('', $result['stdout'], 'no file for a link made in another regnskab');
    }

    /**
     * The download only uses an empty fiscal year for itself; the next ordinary page in the same session must still
     * save it on the session and on the user, as it would have without the download.
     */
    public function testAfterADownloadTheNextPageStillSavesTheFiscalYear(): void
    {
        $sid = CharacterizationEnv::sessionId();
        $readYears = function () use ($sid): array {
            $master = CharacterizationEnv::connect(CharacterizationEnv::masterDb());
            try {
                $session = CharacterizationEnv::one($master, 'SELECT regnskabsaar FROM online WHERE session_id = $1', [$sid]);
            } finally {
                pg_close($master);
            }
            $user = CharacterizationEnv::one(self::$tenant, "SELECT regnskabsaar FROM brugere WHERE brugernavn = 'chartest'");
            return array('session' => $session['regnskabsaar'], 'user' => $user['regnskabsaar']);
        };
        list(, $years) = self::asNewSession(self::sessionRights(), function () use ($readYears): array {
            $download = self::export(self::$openJournal);
            $afterDownload = $readYears();
            $page = CharacterizationEnv::runChild(__DIR__ . '/support/run_finans_page_bootstrap.php', [CharacterizationEnv::sessionId()]);
            return array('download' => $download, 'afterDownload' => $afterDownload, 'page' => $page, 'afterPage' => $readYears());
        });
        // The ordinary page put itself on the session's navigation stack; that file is not the test's to keep
        if (is_file(self::navFile())) {
            unlink(self::navFile());
        }

        $this->assertCount(self::OPEN_LINES, $this->rows($years['download']['stdout']), 'the download sends the whole file');
        $this->assertSame(array('session' => null, 'user' => null), $years['afterDownload'], 'the download saves the year nowhere');
        $this->assertStringContainsString('REGNAAR=' . self::$regnaar, $years['page']['stdout'], 'the page uses the newest open year');
        $this->assertSame(
            array('session' => (string)self::$regnaar, 'user' => (string)self::$regnaar),
            $years['afterPage'],
            'and saves it on the session and the user, as without the download'
        );
    }

    /**
     * A file that cannot be written whole (a full disk under a large export) is no file: journalCsvExport() answers
     * false and the page sends no partial download.
     */
    public function testAFileThatCannotBeWrittenIsNoFile(): void
    {
        if (!in_array('journalcsvfail', stream_get_wrappers(), true)) {
            stream_wrapper_register('journalcsvfail', JournalCsvFailingStream::class);
        }
        $export = self::inTenant(function () {
            return journalCsvExport(self::$openJournal, 0, self::$regnaar, 1, 'DKK', 'UTF8', 'postgresql', 'journalcsvfail://export');
        });

        $this->assertFalse($export);
    }

    public function testTheHeaderCellLinksToTheExportOfItsJournal(): void
    {
        list($cell, $unsavedJournal) = self::inTenant(function () {
            return array(journalCsvExportCell(self::$openJournal, 1, 'UTF-8', CharacterizationEnv::testDb()), journalCsvExportCell(0, 1, 'UTF-8', CharacterizationEnv::testDb()));
        });

        $this->assertStringContainsString(
            "href='kassekladde_includes/journalCsvExport.php?kladde_id=" . self::$openJournal . "&amp;thisDb=" . rawurlencode(CharacterizationEnv::testDb()) . "'",
            $cell
        );
        $this->assertStringContainsString("title='Eksportér alle kladdens gemte linjer til en CSV-fil (regneark)'", $cell);
        $this->assertStringContainsString("data-unsaved='Kladden har ændringer, som ikke er gemt. Filen får kun de gemte linjer med. Vil du eksportere alligevel?'", $cell);
        // The file is fetched and saved from the page: navigating to it would fire beforeunload, whose beacon releases
        // the journal lock, and a failed fetch says so instead of nothing happening
        $this->assertStringContainsString("onclick='return kkCsvExport(this);'", $cell);
        $this->assertStringContainsString('fetch(link.href', $cell);
        $this->assertStringContainsString("data-failed='Filen kunne ikke hentes. Åbn kladden igen, og prøv igen.'", $cell);
        $this->assertSame('', $unsavedJournal, 'a journal that is not saved yet has nothing to export');
    }
}

/**
 * A stream that opens but takes no bytes, like a temporary file on a full disk (testAFileThatCannotBeWrittenIsNoFile()).
 */
final class JournalCsvFailingStream
{
    /** @var resource|null Set by PHP for a stream wrapper. */
    public $context;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_write(string $data): int
    {
        return 0;
    }

    public function stream_close(): void
    {
    }
}
