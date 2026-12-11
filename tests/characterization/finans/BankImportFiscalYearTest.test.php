<?php
// tests/characterization/finans/BankImportFiscalYearTest.test.php
//
// A bank statement import (finans/bankimport.php) accepted lines dated outside the active fiscal year and wrote them
// into the journal, while manual entry in the journal refuses such a date (finans/kassekladde.php, checkOpenFiscalYear()).
// The import now refuses the whole file and names the lines, the preview marks them red, the posting account is
// looked up in the active year only, and posting a journal (finans/bogfor.php) refuses a line outside the year.
//
// The tenant's active year (grupper RA kodenr 1, the session's year) is set to the current calendar year, because the
// import reads eight-digit dates relative to today (bank_import_normalize_date()).
//
// History:
// 20261130 CL/LH Created (Rotary bug list: bank import into a fiscal year that does not exist).
//                Lines are named by date, text and amount, not a number (the preview does not number the header row).
//                Codex round 5: equal-looking lines of the import and the new preview are both listed.
//                Codex round 4: an account number must be digits; after a refusal the new preview's own red lines are listed too.
//                Codex round 3: one reading for preview and import (flyt_data() checks every line before it writes), so the preview after a refusal is a new «Vis»; an unmapped column in a red row; no marks without a date column.
//                Codex round 2: a splitter changed on «Importér», a Sparebanken Vest «Betaling», no grey text in a red row, the lines of a closed year.
//                Codex round 1: header and zero lines, stored amounts, the reopened preview, «Vend» on import, a long list, a fiscal year from April (bank import) and April-February (posting) at both ends, and the refusal texts.
// 20261210 CL/LH Posting reads the refusal from run_bogfor_page.php's HTML file (argv 5), as master's runner writes it.
// 20261210 CL/LH Codex round 3 on PR #1246: after a refused «Importér» (rejected account, line outside the year) forged column names and bank texts show as text and never reach the settings SQL.

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../support/CharacterizationEnv.php';

final class BankImportFiscalYearTest extends TestCase
{
    private const RUNNER = __DIR__ . '/support/run_bank_import_page.php';

    /** @var resource|\PgSql\Connection */
    private static $tenant;
    private static int $year;
    private static int $bankAccount;
    private static int $otherAccount;

    public static function setUpBeforeClass(): void
    {
        $reason = CharacterizationEnv::unavailableReason();
        if ($reason !== null) {
            self::markTestSkipped($reason);
        }
        CharacterizationEnv::bootstrapTenant(static::class);
        self::$tenant = CharacterizationEnv::connect(CharacterizationEnv::testDb());
        self::$year = (int)date('Y');
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE grupper SET box1 = '01', box2 = $1, box3 = '12', box4 = $1, box5 = 'on' WHERE art = 'RA' AND kodenr = '1'",
            [(string)self::$year]
        );
        $accounts = CharacterizationEnv::rows(
            self::$tenant,
            "SELECT kontonr FROM kontoplan WHERE regnskabsaar = 1 AND kontotype = 'D' AND (moms IS NULL OR moms = '')
             ORDER BY kontonr LIMIT 2"
        );
        self::assertCount(2, $accounts, 'the installed tenant has plain finance accounts');
        self::$bankAccount = (int)$accounts[0]['kontonr'];
        self::$otherAccount = (int)$accounts[1]['kontonr'];
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$tenant) && self::$tenant) {
            pg_close(self::$tenant);
            self::$tenant = null;
            CharacterizationEnv::teardownTenant();
        }
    }

    protected function setUp(): void
    {
        $this->setYear(1, self::$year, 12, self::$year, 'on');
    }

    private function setYear(int $startMonth, int $startYear, int $endMonth, int $endYear, string $open = 'on'): void
    {
        CharacterizationEnv::rows(
            self::$tenant,
            "UPDATE grupper SET box1 = $1, box2 = $2, box3 = $3, box4 = $4, box5 = $5 WHERE art = 'RA' AND kodenr = '1'",
            [sprintf('%02d', $startMonth), (string)$startYear, sprintf('%02d', $endMonth), (string)$endYear, $open]
        );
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

    private function file(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bankimport') . '.csv';
        file_put_contents($path, $content);
        return $path;
    }

    /**
     * «Vis» then «Importér», as a user does.
     *
     * @param string $vend 'vend' ticks «Vend»; 'import' ticks it only on «Importér» (without a new preview).
     * @return array{preview: string, import: string}
     */
    private function import(int $kladdeId, string $content, ?string $account = null, string $vend = '', string $importSplitter = ''): array
    {
        $file = $this->file($content);
        $out = [];
        foreach (['show' => 'preview', 'import' => 'import'] as $mode => $key) {
            $tick = $vend === 'vend' || ($vend === 'import' && $mode === 'import') ? 'vend' : '';
            $run = CharacterizationEnv::runChild(self::RUNNER, [
                CharacterizationEnv::sessionId(), $mode, $kladdeId, $file, $account ?? (string)self::$bankAccount, $tick,
                $mode === 'import' ? $importSplitter : '',
            ]);
            $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
            $this->assertStringContainsString('CHARTEST_PAGE_DONE', $run['stdout'], $run['stderr']);
            $out[$key] = $run['stdout'];
        }
        return $out;
    }

    /** @return array<int, array{transdate: string, beskrivelse: string, amount: string, debet: string, kredit: string}> */
    private function lines(int $kladdeId): array
    {
        return CharacterizationEnv::rows(
            self::$tenant,
            'SELECT transdate, beskrivelse, amount, debet, kredit FROM kassekladde WHERE kladde_id = $1 ORDER BY id',
            [$kladdeId]
        );
    }

    /** The preview's rows marked outside the year: the text of each. @return string[] */
    private static function redRows(string $html): array
    {
        preg_match_all("/<tr class='bankimport-outside-year'[^>]*>(.*?)<\/tr>/s", $html, $m);
        foreach ($m[1] as $row) {
            self::assertStringNotContainsString('rgb(153, 153, 153)', $row, 'no grey text in a red row');
        }
        return array_map(static fn ($row) => trim(strip_tags($row)), $m[1]);
    }

    /** Every list row under the preview. @return string[] */
    private static function warnings(string $html): array
    {
        preg_match_all("/class='bankimport-outside-year-list'[^>]*>(.*?)<\/td>/s", $html, $m);
        return array_map(static fn ($t) => html_entity_decode($t, ENT_QUOTES), $m[1]);
    }

    private static function warning(string $html): string
    {
        return preg_match("/class='bankimport-outside-year-list'[^>]*>(.*?)<\/td>/s", $html, $m) ? html_entity_decode($m[1], ENT_QUOTES) : '';
    }

    public function test_a_danish_bank_file_for_the_active_year_imports(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "Dato;Tekst;Beløb\n02-01-$y;Kunde A betaling;1.250,00\n15-12-$prev;Nulpost;0,00\n15.03.$y;Husleje;-375,50\n");
        $lines = $this->lines($kladdeId);
        $this->assertSame(["$y-01-02", "$y-03-15"], array_column($lines, 'transdate'));
        $this->assertSame(['Kunde A betaling', 'Husleje'], array_column($lines, 'beskrivelse'));
        $this->assertSame([1250.0, 375.5], array_map('floatval', array_column($lines, 'amount')));
        $this->assertSame([], self::redRows($out['preview']), 'the header and the zero line are not checked');
        $this->assertSame('', self::warning($out['preview']));
    }

    public function test_eight_digit_dates_for_the_active_year_import(): void
    {
        $y = self::$year;
        $kladdeId = $this->kladde();
        $this->import($kladdeId, "{$y}0102;yyyymmdd;100,00\n3112$y;ddmmyyyy;200,00\n");
        $lines = $this->lines($kladdeId);
        $this->assertSame(["$y-01-02", "$y-12-31"], array_column($lines, 'transdate'));
        $this->assertSame([100.0, 200.0], array_map('floatval', array_column($lines, 'amount')));
    }

    public function test_one_line_outside_the_year_imports_nothing_and_names_the_line(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n15-12-$prev;Sidste år;200,00\n03-01-$y;Også i året;300,00\n");
        $this->assertSame([], $this->lines($kladdeId), 'no line of the file is imported');
        $warning = self::warning($out['import']);
        $this->assertStringStartsWith('Intet er importeret.', $warning, 'the refused import shows the preview again with the reason');
        $this->assertStringContainsString("15-12-$prev Sidste år 200,00", $warning, 'the line is named by date, text and amount');
        $this->assertStringContainsString("01-01-$y - 31-12-$y", $warning, 'the message names the active year');
        $this->assertCount(1, self::redRows($out['import']));
        $this->assertStringContainsString('Sidste år', self::redRows($out['import'])[0]);
        $this->assertStringContainsString('<script>alert(', $out['import']);
    }

    public function test_the_preview_marks_the_line_outside_the_year_red(): void
    {
        $y = self::$year;
        $next = $y + 1;
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n05-01-$next;Næste år;200,00\n");
        $red = self::redRows($out['preview']);
        $this->assertCount(1, $red);
        $this->assertStringContainsString('Næste år', $red[0]);
        $this->assertStringContainsString("05-01-$next Næste år 200,00", self::warning($out['preview']));
        $this->assertStringNotContainsString('Intet er importeret', self::warning($out['preview']));
    }

    public function test_a_line_the_preview_greys_out_but_the_import_reads_is_checked(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $kladdeId = $this->kladde();
        // "12," is shown grey in the preview but imported as 12,00.
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n15-12-$prev;Komma til sidst;12,\n");
        $this->assertSame([], $this->lines($kladdeId));
        $this->assertCount(1, self::redRows($out['preview']));
        $this->assertStringContainsString("15-12-$prev Komma til sidst", self::warning($out['preview']));
    }

    public function test_vend_ticked_only_on_import_names_the_refused_line_and_shows_the_new_preview(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $kladdeId = $this->kladde();
        // «Importér» reads the file the last «Vis» prepared; the preview shown after the refusal is a new «Vis» with the
        // order now chosen, and it marks the same line in that order.
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n15-12-$prev;Sidste år;200,00\n", null, 'import');
        $this->assertSame([], $this->lines($kladdeId));
        $this->assertStringContainsString("15-12-$prev Sidste år 200,00", self::warning($out['import']));
        $red = self::redRows($out['import']);
        $this->assertCount(1, $red);
        $this->assertStringContainsString('Sidste år', $red[0]);
        $this->assertLessThan(strpos($out['import'], 'I året'), strpos($out['import'], 'Sidste år'), 'the new preview is reversed');
    }

    public function test_many_lines_are_all_listed_under_the_preview(): void
    {
        $prev = self::$year - 1;
        $kladdeId = $this->kladde();
        $file = '';
        for ($d = 1; $d <= 12; $d++) {
            $file .= sprintf("%02d-12-%d;Gammel %d;%d,00\n", $d, $prev, $d, $d);
        }
        $out = $this->import($kladdeId, $file);
        $warning = self::warning($out['import']);
        $this->assertStringContainsString("12-12-$prev Gammel 12 12,00", $warning);
        $this->assertStringContainsString('og 2 linjer mere', $out['import'], 'the alert names 10 and points to the list');
    }

    public function test_a_fiscal_year_from_april_checks_both_ends(): void
    {
        $y = self::$year;
        $next = $y + 1;
        $this->setYear(4, $y, 3, $next);
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "31-03-$y;Dagen før;1,00\n01-04-$y;Første dag;2,00\n31-03-$next;Sidste dag;3,00\n01-04-$next;Dagen efter;4,00\n");
        $this->assertSame([], $this->lines($kladdeId));
        $warning = self::warning($out['import']);
        $this->assertStringContainsString("31-03-$y Dagen før 1,00; 01-04-$next Dagen efter 4,00", $warning);
        $this->assertStringContainsString("01-04-$y - 31-03-$next", $warning);

        $kladdeId = $this->kladde();
        $this->import($kladdeId, "01-04-$y;Første dag;2,00\n31-03-$next;Sidste dag;3,00\n");
        $this->assertSame(["$y-04-01", "$next-03-31"], array_column($this->lines($kladdeId), 'transdate'));
    }

    public function test_a_closed_active_year_imports_nothing(): void
    {
        $y = self::$year;
        $this->setYear(1, $y, 12, $y, '');
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n");
        $this->assertSame([], $this->lines($kladdeId));
        $this->assertStringContainsString('lukket for bogføring', self::warning($out['import']));
        $this->assertStringContainsString("02-01-$y I året 100,00", self::warning($out['import']));
    }

    public function test_a_splitter_changed_on_import_still_names_the_refused_lines(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n15-12-$prev;Sidste år;200,00\n", null, '', 'Komma');
        $this->assertSame([], $this->lines($kladdeId));
        $this->assertStringContainsString("15-12-$prev Sidste år 200,00", self::warning($out['import']), 'the message is what the import read');
    }

    public function test_after_a_refusal_every_red_line_of_the_new_preview_is_listed(): void
    {
        $prev = self::$year - 1;
        $kladdeId = $this->kladde();
        // Prepared with semicolons, imported with «Komma» chosen but no new «Vis»: the import refuses A, the new preview
        // (split on commas) finds B.
        $out = $this->import($kladdeId, "15-12-$prev;A;100,00\n16-12-$prev,B,200\n", null, '', 'Komma');
        $this->assertSame([], $this->lines($kladdeId));
        $lists = self::warnings($out['import']);
        $this->assertCount(2, $lists);
        $this->assertStringContainsString("15-12-$prev A 100,00", $lists[0]);
        $this->assertStringStartsWith('Intet er importeret.', $lists[0]);
        $this->assertStringContainsString("16-12-$prev B 200", $lists[1]);
        $red = self::redRows($out['import']);
        $this->assertCount(1, $red);
        $this->assertStringContainsString('B', $red[0]);
    }

    public function test_equal_looking_lines_of_the_import_and_the_new_preview_are_both_listed(): void
    {
        $prev = self::$year - 1;
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "Dato;Tekst;Beløb\n15-12-$prev;Betaling;100\n15-12-$prev,Betaling,100\n", null, '', 'Komma');
        $this->assertSame([], $this->lines($kladdeId));
        $this->assertCount(2, self::warnings($out['import']), 'the refused line 2 and the new preview\'s line 3 look the same');
    }

    public function test_an_unmapped_column_in_a_red_row_is_not_grey(): void
    {
        $prev = self::$year - 1;
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "15-12-$prev;Sidste år;200,00;REF-42\n");
        $red = self::redRows($out['preview']); // asserts no grey text in the row
        $this->assertCount(1, $red);
        $this->assertStringContainsString('REF-42', $red[0]);
    }

    public function test_a_preview_without_a_date_column_marks_nothing(): void
    {
        $prev = self::$year - 1;
        $kladdeId = $this->kladde();
        $file = $this->file("15-12-$prev;Sidste år;200,00\n");
        $run = CharacterizationEnv::runChild(self::RUNNER, [
            CharacterizationEnv::sessionId(), 'show', $kladdeId, $file, (string)self::$bankAccount, '', '', 'nodate',
        ]);
        $this->assertSame([], self::redRows($run['stdout']));
        $this->assertSame('', self::warning($run['stdout']));
    }

    public function test_a_sparebanken_vest_payment_the_import_skips_is_not_marked(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $kladdeId = $this->kladde();
        // flyt_data() puts a minus in front of a «Betaling» amount, so "-100,00" reads as zero and the line is skipped.
        $out = $this->import($kladdeId, "Planlagt;Type;Fil;Fra konto;Kontonavn;Til konto;Mottakernavn;Beløb\n15-12-$prev;Betaling;-100,00\n02-01-$y;Overførsel;50,00\n");
        $this->assertSame([], self::redRows($out['preview']));
        $this->assertSame([50.0], array_map('floatval', array_column($this->lines($kladdeId), 'amount')));
    }

    public function test_an_account_that_only_exists_in_another_year_is_refused(): void
    {
        $y = self::$year;
        $only = 987654;
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kontoplan WHERE kontonr = $1', [$only]);
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kontoplan (kontonr, beskrivelse, kontotype, regnskabsaar, saldo, primo) VALUES ($1, 'Kun år 2', 'D', 2, 0, 0)",
            [$only]
        );
        $kladdeId = $this->kladde();
        $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n", (string)$only);
        $this->assertSame([], $this->lines($kladdeId));
        $this->assertStringContainsString("Kontonummer $only findes ikke i kontoplanen", $out['import']);
    }

    public function test_the_imported_account_is_the_active_years_account(): void
    {
        $y = self::$year;
        $kladdeId = $this->kladde();
        $this->import($kladdeId, "02-01-$y;I året;100,00\n", '0' . self::$bankAccount);
        $this->assertSame([(string)self::$bankAccount], array_column($this->lines($kladdeId), 'debet'));
    }

    public function test_an_account_number_with_other_characters_is_refused(): void
    {
        $y = self::$year;
        foreach ([self::$bankAccount . '.6', self::$bankAccount . 'x'] as $typed) {
            $kladdeId = $this->kladde();
            $out = $this->import($kladdeId, "02-01-$y;I året;100,00\n", $typed);
            $this->assertSame([], $this->lines($kladdeId), $typed);
            $this->assertStringContainsString("Kontonummer $typed findes ikke i kontoplanen", $out['import']);
        }
    }

    /** The page after «Importér» with forged column names; $show first runs «Vis» with the usual columns. */
    private function importForged(string $content, string $account, bool $show): string
    {
        // the import settings row the page updates (grupper KASKL kode 3, one per user; the test session's user is -1)
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO grupper (beskrivelse, art, kode, kodenr, box1) SELECT 'Bankimport', 'KASKL', '3', n, 'before'
             FROM generate_series(-1, 20) n
             WHERE NOT EXISTS (SELECT 1 FROM grupper g WHERE g.art = 'KASKL' AND g.kode = '3' AND g.kodenr = n)"
        );
        $kladdeId = $this->kladde();
        $file = $this->file($content);
        $columns = json_encode(['dato', 'beskrivelse', 'belob', "x', box1='pwned", '<b id=forged>']);
        $runs = $show ? ['show' => '', 'import' => $columns] : ['import' => $columns];
        foreach ($runs as $mode => $feltnavn) {
            $run = CharacterizationEnv::runChild(self::RUNNER, [
                CharacterizationEnv::sessionId(), $mode, $kladdeId, $file, $account, '', '', $feltnavn,
            ]);
            $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
            $this->assertStringContainsString('CHARTEST_PAGE_DONE', $run['stdout'], $run['stderr']);
        }
        $this->assertSame([], $this->lines($kladdeId), 'the refused import wrote nothing');
        return $run['stdout'];
    }

    private function assertRefusalPreviewIsSafe(string $html): void
    {
        $this->assertSame(
            [],
            CharacterizationEnv::rows(self::$tenant, "SELECT id FROM grupper WHERE art = 'KASKL' AND kode = '3' AND box1 = 'pwned'"),
            'a forged column name does not reach the settings SQL'
        );
        $this->assertStringNotContainsString('<img src=x', $html, 'a bank text is shown as text');
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        $this->assertStringNotContainsString('<b id=forged>', $html, 'a forged column name is not printed');
    }

    public function test_a_rejected_account_preview_shows_forged_columns_and_bank_text_safely(): void
    {
        $y = self::$year;
        $missing = 987653;
        CharacterizationEnv::rows(self::$tenant, 'DELETE FROM kontoplan WHERE kontonr = $1', [$missing]);
        $html = $this->importForged("02-01-$y;<img src=x onerror=alert(1)>;100,00;a;b\n", (string)$missing, false);
        $this->assertStringContainsString("Kontonummer $missing findes ikke i kontoplanen", $html);
        $this->assertRefusalPreviewIsSafe($html);
    }

    public function test_an_outside_year_refusal_preview_shows_forged_columns_and_bank_text_safely(): void
    {
        $y = self::$year;
        $prev = $y - 1;
        $html = $this->importForged(
            "02-01-$y;<img src=x onerror=alert(1)>;100,00;a;b\n15-12-$prev;Sidste år;200,00;c;d\n",
            (string)self::$bankAccount,
            true
        );
        $this->assertStringStartsWith('Intet er importeret.', self::warning($html));
        $this->assertRefusalPreviewIsSafe($html);
    }

    /** @return array{posted: int, bogfort: string, output: string} */
    private function post(string $date): array
    {
        $kladdeId = $this->kladde();
        CharacterizationEnv::rows(
            self::$tenant,
            "INSERT INTO kassekladde (bilag, transdate, beskrivelse, d_type, debet, k_type, kredit, amount, kladde_id)
             VALUES (7, $1, 'chartest', 'F', $2, 'F', $3, 100, $4)",
            [$date, self::$bankAccount, self::$otherAccount, $kladdeId]
        );
        $htmlFile = tempnam(sys_get_temp_dir(), 'chartest-bogfor-');
        $run = CharacterizationEnv::runChild(
            __DIR__ . '/../support/run_bogfor_page.php',
            ['bogfor', $kladdeId, CharacterizationEnv::sessionId(), '', $htmlFile]
        );
        $output = (string)file_get_contents($htmlFile);
        unlink($htmlFile);
        $this->assertSame(0, $run['exit'], $run['stderr'] . $run['stdout']);
        $posted = CharacterizationEnv::one(self::$tenant, 'SELECT count(*) AS n FROM transaktioner WHERE kladde_id = $1', [$kladdeId]);
        $head = CharacterizationEnv::one(self::$tenant, 'SELECT bogfort FROM kladdeliste WHERE id = $1', [$kladdeId]);
        return ['posted' => (int)$posted['n'], 'bogfort' => (string)$head['bogfort'], 'output' => $output];
    }

    public function test_posting_refuses_a_journal_line_outside_the_year(): void
    {
        $prev = self::$year - 1;
        $y = self::$year;
        $result = $this->post("$prev-12-15");
        $this->assertSame(0, $result['posted'], 'nothing is posted');
        $this->assertNotSame('V', $result['bogfort']);
        $this->assertStringContainsString('Bilag 7 har datoen 15-12-' . $prev, json_decode('"' . self::alertText($result['output']) . '"'));
        $this->assertStringContainsString("01-01-$y - 31-12-$y", json_decode('"' . self::alertText($result['output']) . '"'));
    }

    public function test_posting_a_journal_line_inside_the_year_still_works(): void
    {
        $this->assertSame(2, $this->post(self::$year . '-03-01')['posted']);
    }

    public function test_posting_in_a_fiscal_year_from_april_to_february_checks_both_ends(): void
    {
        $y = self::$year;
        $next = $y + 1;
        $this->setYear(4, $y, 2, $next);
        $lastDay = date('t', mktime(0, 0, 0, 2, 1, $next));
        $this->assertSame(0, $this->post("$y-03-31")['posted'], 'the day before the first day');
        $this->assertSame(2, $this->post("$y-04-01")['posted'], 'the first day');
        $this->assertSame(2, $this->post("$next-02-$lastDay")['posted'], 'the last day of February');
        $refused = $this->post("$next-03-01");
        $this->assertSame(0, $refused['posted'], 'the day after the last day');
        $this->assertStringContainsString("01-04-$y - $lastDay-02-$next", json_decode('"' . self::alertText($refused['output']) . '"'));
    }

    /** The text inside the page's alert("...") (jsString() output, still JSON-escaped). */
    private static function alertText(string $html): string
    {
        return preg_match('/alert\("((?:[^"\\\\]|\\\\.)*)"\)/', $html, $m) ? $m[1] : '';
    }
}
