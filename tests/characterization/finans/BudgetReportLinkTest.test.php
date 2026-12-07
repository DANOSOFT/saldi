<?php
// tests/characterization/finans/BudgetReportLinkTest.test.php
//
// SD-838: the budget page (Finans → Regnskab → Budget, finans/budget.php) has a
// «Resultat/budget» button that opens the report Resultat/budget for the budget's
// fiscal year, and that report has a «Budget» button back to the budget page.
//
// Both pages run in a child process the way the browser requests them
// (../support/run_budget_report_page.php). The report is opened with exactly the
// fields the budget page's button form carries, read from the rendered page.
//
// Requires the PHPUnit test master - skips cleanly otherwise.
//
// History:
// 20261203 CL/MMR SD-838: created.
// 20261203 CL/MMR SD-838 Codex round 1: no PHP diagnostics from the touched pages.
//                 The side-menu Budget link is one anchor, with no button inside it.
// 20261204 CL/MMR SD-838 Review on PR #1266: the full-year budget sum for calendar, July-June, April-March and February-January fiscal years.
//                 Periods inside a fiscal year across two calendar years sum their own fiscal months.

require_once __DIR__ . '/../support/CharacterizationTestCase.php';

final class BudgetReportLinkTest extends CharacterizationTestCase
{
    /** The fiscal year TestDatabase::seedSession() puts in the session's `online` row. */
    private const SESSION_YEAR = 1;

    /** @var array<string, string>|null the fiscal year's grupper RA row before a test changed it */
    private ?array $fiscalYear = null;

    /** @var list<array{id: string, box3: ?string}> the users' layout rows (grupper USET) before a test changed them */
    private array $layouts = [];

    protected function setUp(): void
    {
        self::rows('DELETE FROM budget');
        $this->fiscalYear = self::one(
            "SELECT box1, box2, box3, box4 FROM grupper WHERE art = 'RA' AND kodenr = $1",
            [(string)self::SESSION_YEAR]
        );
        $this->assertNotNull($this->fiscalYear, 'the test tenant has no fiscal year ' . self::SESSION_YEAR);
        $this->layouts = self::rows("SELECT id, box3 FROM grupper WHERE art = 'USET'");
    }

    protected function tearDown(): void
    {
        self::rows('DELETE FROM budget');
        if ($this->fiscalYear !== null) {
            self::rows(
                "UPDATE grupper SET box1 = $1, box2 = $2, box3 = $3, box4 = $4 WHERE art = 'RA' AND kodenr = $5",
                [
                    $this->fiscalYear['box1'], $this->fiscalYear['box2'], $this->fiscalYear['box3'],
                    $this->fiscalYear['box4'], (string)self::SESSION_YEAR,
                ]
            );
        }
        foreach ($this->layouts as $layout) {
            self::rows('UPDATE grupper SET box3 = $1 WHERE id = $2', [$layout['box3'], (int)$layout['id']]);
        }
    }

    public static function tearDownAfterClass(): void
    {
        // Both pages write a CSV file into temp/<db>/; remove exactly those, then the folder if nothing else is left.
        if (isset(self::$tenant) && self::$tenant) {
            $dir = CharacterizationEnv::repoRoot() . '/temp/' . CharacterizationEnv::testDb();
            if (is_dir($dir)) {
                foreach (array_merge(glob("$dir/regnskab.csv") ?: [], glob("$dir/budget_*.csv") ?: []) as $file) {
                    unlink($file);
                }
                if (count(scandir($dir)) === 2) {
                    rmdir($dir);
                }
            }
        }
        parent::tearDownAfterClass();
    }

    /**
     * Request one of the two pages and return its HTML.
     *
     * @param array<string, string> $post
     * @param array<string, string> $get
     */
    private function page(string $page, array $post = [], array $get = []): string
    {
        $res = self::runChild(
            'run_budget_report_page.php',
            [
                CharacterizationEnv::sessionId(),
                CharacterizationEnv::testDb(),
                $page,
                json_encode(['get' => (object)$get, 'post' => (object)$post]),
            ]
        );
        $this->assertSame(0, $res['exit'], "$page failed:\n" . $res['stdout'] . $res['stderr']);
        // The runner reports every PHP diagnostic on stderr. None may come from the three files this change touches
        // (includes such as finansfunk.php keep their legacy deprecations).
        $diagnostics = array_values(array_filter(
            explode("\n", $res['stderr']),
            static fn($line) => (bool)preg_match(
                '#PHP [A-Za-z ]+:.* in \S*/finans/(budget\.php|rapport\.php|rapport_includes/regnskab\.php) on line \d+#',
                $line
            )
        ));
        $this->assertSame([], $diagnostics, "$page reported PHP diagnostics:\n" . implode("\n", $diagnostics));
        return $res['stdout'];
    }

    /**
     * The «Resultat/budget» button on the budget page: its form and what it posts.
     *
     * @return array{action: string, method: string, fields: array<string, string>, label: string}
     */
    private function reportButton(string $budgetPage): array
    {
        $start = strpos($budgetPage, "<td id='budget-report-link'");
        $this->assertNotFalse($start, "the budget page has no Resultat/budget button:\n" . substr($budgetPage, 0, 3000));
        $end = strpos($budgetPage, '</form>', $start);
        $this->assertNotFalse($end, 'the Resultat/budget form is never closed');
        $html = substr($budgetPage, $start, $end - $start);

        $this->assertSame(1, preg_match("/<form name='budgetreport' action='([^']*)' method='([^']*)'/", $html, $form), $html);
        preg_match_all("/<input type='hidden' name='([^']*)' value='([^']*)'>/", $html, $inputs, PREG_SET_ORDER);
        $fields = [];
        foreach ($inputs as $input) {
            $fields[$input[1]] = html_entity_decode($input[2], ENT_QUOTES);
        }
        $this->assertSame(1, preg_match("/<button class='headerbtn'([^>]*)>(.*?)<\/button>/s", $html, $button), $html);
        // No type attribute: the button submits its form either way, and includes/online.php paints every
        // button[type="submit"] in the bar's colour, which would hide that it is a tab like Regnskab.
        $this->assertStringNotContainsString('type=', $button[1], 'the button lost the tab colour');
        return [
            'action' => $form[1],
            'method' => $form[2],
            'fields' => $fields,
            'label' => trim(strip_tags($button[2])),
        ];
    }

    private function setFiscalYear(int $startMonth, int $startYear, int $endMonth, int $endYear): void
    {
        self::rows(
            "UPDATE grupper SET box1 = $1, box2 = $2, box3 = $3, box4 = $4 WHERE art = 'RA' AND kodenr = $5",
            [(string)$startMonth, (string)$startYear, (string)$endMonth, (string)$endYear, (string)self::SESSION_YEAR]
        );
    }

    /** Give every user the layout $box3 (grupper USET box3: 'S' side menu, 'T' top menu, '' the old layout). */
    private function setLayout(string $box3): void
    {
        $this->page('budget.php'); // online.php creates the user's USET row on the first page view
        self::rows("UPDATE grupper SET box3 = $1 WHERE art = 'USET'", [$box3]);
    }

    /**
     * A result account and its budget for the given months of the fiscal year.
     *
     * @param array<int, int> $amounts month number in the fiscal year (1 = its first month) => amount
     * @return int the account
     */
    private function budget(array $amounts): int
    {
        $kontonr = self::$fx->plainAccounts(1)[0];
        foreach ($amounts as $md => $amount) {
            self::rows(
                'INSERT INTO budget (regnaar, kontonr, md, amount) VALUES ($1, $2, $3, $4)',
                [self::SESSION_YEAR, $kontonr, $md, $amount]
            );
        }
        return $kontonr;
    }

    /**
     * The cells of the report row for one account (kontonr, name, Perioden, Budget, Afvigelse).
     *
     * @return list<string>
     */
    private function reportRow(string $report, int $kontonr): array
    {
        $this->assertSame(
            1,
            preg_match('/<tr bgcolor="[^"]*"><td>' . $kontonr . '<\/td>(.*?)<\/tr>/s', $report, $row),
            "account $kontonr is not in the report:\n" . substr($report, 0, 4000)
        );
        preg_match_all('/<td[^>]*>(.*?)<\/td>/s', '<td>' . $kontonr . '</td>' . $row[1], $cells);
        return array_map(static fn($cell) => trim(strip_tags($cell)), $cells[1]);
    }

    public function test_the_budget_page_button_posts_the_report_form_for_its_fiscal_year(): void
    {
        $this->setFiscalYear(1, 2026, 12, 2026);

        $button = $this->reportButton($this->page('budget.php'));

        $this->assertSame('Resultat/budget', $button['label'], 'the button is named after the report it opens (text 519)');
        $this->assertSame('rapport.php', $button['action']);
        $this->assertSame('post', $button['method']);
        $this->assertSame([
            'rapportart' => 'budget',
            'regnaar' => (string)self::SESSION_YEAR,
            'maaned_fra' => '2026|1',
            'dato_fra' => '1',
            'maaned_til' => '2026|12',
            'dato_til' => '31',
            'konto_fra' => '',
            'konto_til' => '',
            'afd' => '',
            'ansat_fra' => '',
            'ansat_til' => '',
            'projekt_fra' => '',
            'projekt_til' => '',
            'submit' => 'OK',
        ], $button['fields']);
    }

    /**
     * Twelve months of budget on one result account. Fiscal month N holds N × 100 kr., so a sum shows exactly
     * which months the report counted (all twelve give 7.800,00).
     *
     * @return int the account
     */
    private function budgetEveryMonth(): int
    {
        $amounts = [];
        for ($md = 1; $md <= 12; $md++) {
            $amounts[$md] = 100 * $md;
        }
        return $this->budget($amounts);
    }

    /**
     * The Budget column, as the report prints it, for fiscal months $mds when month N holds N × 100 kr.
     *
     * @param list<int> $mds
     */
    private static function budgetSum(array $mds): string
    {
        return number_format(100 * array_sum($mds), 2, ',', '.');
    }

    /**
     * Fiscal years the button must report in full: start month, start year, end month, end year, the period the
     * button posts (maaned_fra, maaned_til) and the period the report heading shows.
     *
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: string, 5: string, 6: string}>
     */
    public static function fiscalYears(): array
    {
        return [
            // Right on master too: regression cover.
            'calendar year' => [1, 2026, 12, 2026, '2026|1', '2026|12', '01/1 2026 - 31/12 2026'],
            'July-June' => [7, 2025, 6, 2026, '2025|7', '2026|6', '01/7 2025 - 30/6 2026'],
            // Master counted fiscal months 1-6 and 1-2 here (Loe4g's review on PR #1266).
            'April-March' => [4, 2025, 3, 2026, '2025|4', '2026|3', '01/4 2025 - 31/3 2026'],
            'February-January' => [2, 2025, 1, 2026, '2025|2', '2026|1', '01/2 2025 - 31/1 2026'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('fiscalYears')]
    public function test_the_button_opens_resultat_budget_with_the_whole_years_budget(
        int $startMonth,
        int $startYear,
        int $endMonth,
        int $endYear,
        string $fra,
        string $til,
        string $period
    ): void {
        $this->setFiscalYear($startMonth, $startYear, $endMonth, $endYear);
        $kontonr = $this->budgetEveryMonth();

        $button = $this->reportButton($this->page('budget.php'));
        $this->assertSame($fra, $button['fields']['maaned_fra']);
        $this->assertSame($til, $button['fields']['maaned_til']);
        $report = $this->page('rapport.php', $button['fields']);

        $this->assertStringNotContainsString('<select name=rapportart>', $report, 'the report front page came up instead of the report');
        $this->assertStringContainsString('<big><big>Resultat/budget</big></big>', $report);
        $this->assertStringContainsString('Regnskabs&aring;r: ' . self::SESSION_YEAR . '. : ' . $period, $report);
        $this->assertSame(self::budgetSum(range(1, 12)), $this->reportRow($report, $kontonr)[3], 'the Budget column holds all twelve fiscal months');
    }

    /**
     * Periods chosen on the report front page inside a fiscal year across two calendar years: the fiscal year, the
     * period (maaned_fra, maaned_til) and the fiscal months whose budget it covers.
     *
     * @return array<string, array{0: int, 1: int, 2: int, 3: int, 4: string, 5: string, 6: list<int>}>
     */
    public static function periodsInsideTheYear(): array
    {
        return [
            // Right on master too: regression cover.
            'July-June, January-March of the second year' => [7, 2025, 6, 2026, '2026|1', '2026|3', [7, 8, 9]],
            // Master counted fiscal months 4-6 here, and none for October-March.
            'April-March, January-March of the second year' => [4, 2025, 3, 2026, '2026|1', '2026|3', [10, 11, 12]],
            'April-March, October-March' => [4, 2025, 3, 2026, '2025|10', '2026|3', [7, 8, 9, 10, 11, 12]],
        ];
    }

    /**
     * @param list<int> $mds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('periodsInsideTheYear')]
    public function test_a_period_inside_the_fiscal_year_sums_its_own_fiscal_months(
        int $startMonth,
        int $startYear,
        int $endMonth,
        int $endYear,
        string $fra,
        string $til,
        array $mds
    ): void {
        $this->setFiscalYear($startMonth, $startYear, $endMonth, $endYear);
        $kontonr = $this->budgetEveryMonth();
        // The Rapporter front page posts the same fields as the button, with the period the user picked.
        $fields = $this->reportButton($this->page('budget.php'))['fields'];
        $fields['maaned_fra'] = $fra;
        $fields['maaned_til'] = $til;

        $report = $this->page('rapport.php', $fields);

        $this->assertSame(
            self::budgetSum($mds),
            $this->reportRow($report, $kontonr)[3],
            'the Budget column holds fiscal months ' . implode(', ', $mds)
        );
    }

    /** @return array<string, array{0: string}> */
    public static function layouts(): array
    {
        return [
            'side menu (S)' => ['S'],
            'top menu (T)' => ['T'],
            'old layout' => [''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('layouts')]
    public function test_resultat_budget_has_a_budget_button_in_every_layout(string $layout): void
    {
        $this->setLayout($layout);
        $button = $this->reportButton($this->page('budget.php'));

        $report = $this->page('rapport.php', $button['fields']);

        $this->assertSame(
            1,
            preg_match("/<a id='report-budget-link'([^>]*)>(.*?)<\/a>/s", $report, $link),
            "the report has no Budget button:\n" . substr($report, 0, 4000)
        );
        $this->assertStringContainsString("href='budget.php'", $link[1]);
        $this->assertSame('Budget', trim(strip_tags($link[2])), 'the button is named after the page it opens (text 1067)');
        $this->assertStringNotContainsString('<button', $link[2], 'one control: no button inside the link');
    }

    /** @return array<string, array{0: string}> */
    public static function otherReports(): array
    {
        return [
            'Resultat' => ['resultat'],
            'Resultat/sidste år' => ['lastYear'],
            'Balance' => ['balance'],
            'Regnskab' => ['regnskab'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('otherReports')]
    public function test_the_other_statements_have_no_budget_button(string $rapportart): void
    {
        $fields = $this->reportButton($this->page('budget.php'))['fields'];
        $fields['rapportart'] = $rapportart;

        $report = $this->page('rapport.php', $fields);

        $this->assertStringContainsString('<!--Function regnskab start-->', $report, 'the report did not run');
        $this->assertStringNotContainsString('report-budget-link', $report);
    }
}
