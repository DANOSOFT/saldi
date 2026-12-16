<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * Indstillinger » Virksomhed » Regnskabsår » Slet med data is offered for a year with stock movements (owner,
 * 2026-12-16).
 *
 * Decision 22 (4) (2026-10-09) kept a year with rows in batch_kob or batch_salg from being deleted, as there is no rule
 * for re-basing the stock yet. ordrefunc.php writes a batch_salg row for every delivered item line, stocked or not, so
 * nearly every year with sales was kept, and with it the orders, open items and customer details of years past the five
 * the Bogføringslov asks for. Inactive customers cannot be deleted either while their orders are there (GDPR clean-up,
 * settings_gdpr_inactive()). Before the settings redesign such a year could be deleted: deleteFinancialYear() leaves the
 * batch rows as they are, so stock and cost prices stay, and the batch rows hold no personal data.
 *
 * Pins: a closed year five years past its end, with nothing older left, nobody's active year, is offered Slet med data
 * however many stock movements it has, and the check does not read the batch tables; the other refusals still hold;
 * and deleting the year deletes its orders and postings but no batch_kob or batch_salg row and writes none.
 * The database layer is a double that records every statement.
 *
 * History:
 * 20261216 CL/ASR Created.
 */
#[RunTestsInSeparateProcesses]
final class FiscalYearDeleteWithStockTest extends TestCase
{
    /** A closed year 2019 (January to December), the oldest left. */
    private const YEAR = [
        'id' => '10', 'kodenr' => '1', 'art' => 'RA', 'beskrivelse' => '2019',
        'box1' => '1', 'box2' => '2019', 'box3' => '12', 'box4' => '2019', 'box5' => '', 'box10' => '',
    ];

    /**
     * @param array<string, int> $counts count(*) answers by a piece of the query; any other count is 0
     */
    private static function boot(array $counts = []): void
    {
        $GLOBALS['__fy_counts'] = $counts + ['batch_kob' => 25, 'batch_salg' => 140];
        $GLOBALS['__fy_selects'] = [];
        $GLOBALS['__fy_modifies'] = [];
        $GLOBALS['__fy_year'] = self::YEAR;
        $GLOBALS['regnaar'] = 3;
        $GLOBALS['sprog_id'] = 1;
        eval('
            function db_escape_string($s) { return addslashes((string) $s); }
            function db_cast($expr, $type) { return "cast($expr as $type)"; }
            function db_select($q, $where = "") {
                $GLOBALS["__fy_selects"][] = $q;
                $rows = [];
                if (strpos($q, "select count(*) as n ") === 0) {
                    $n = 0;
                    foreach ($GLOBALS["__fy_counts"] as $piece => $count) {
                        if (strpos($q, $piece) !== false) {
                            $n = $count;
                        }
                    }
                    $rows = [["n" => (string) $n]];
                } elseif (strpos($q, "select * from grupper where art = \'RA\' and kodenr = ") === 0) {
                    $rows = [$GLOBALS["__fy_year"]];
                } elseif (strpos($q, "select distinct(konto_id) from openpost") === 0) {
                    $rows = [["konto_id" => "7"]];
                } elseif (strpos($q, "select amount, valuta, valutakurs from openpost where konto_id=\'7\'") === 0) {
                    $rows = [["amount" => "500", "valuta" => "", "valutakurs" => "100"], ["amount" => "-500", "valuta" => "", "valutakurs" => "100"]];
                } elseif (strpos($q, "select id from ordrer where konto_id = \'7\'") === 0) {
                    $rows = [["id" => "55"]];
                } elseif (strpos($q, "select kodenr from grupper where art=\'LG\'") === 0) {
                    $rows = [["kodenr" => "1"]];
                }
                return new \ArrayIterator($rows);
            }
            function db_fetch_array($r) {
                if (!$r->valid()) {
                    return false;
                }
                $row = $r->current();
                $r->next();
                return $row;
            }
            function db_modify($q, $where = "") { $GLOBALS["__fy_modifies"][] = $q; }
            function transaktion($q) {}
            function afrund($tal, $decimaler) { return round((float) $tal, (int) $decimaler); }
            function findtekst($key, $sprog_id = 1) { return "T:" . explode("|", (string) $key, 2)[0]; }
        ');
        require_once dirname(__DIR__, 3) . '/includes/settings/components.php';
        require_once dirname(__DIR__, 3) . '/includes/settings/rowHooks.php';
        require_once dirname(__DIR__, 3) . '/systemdata/fiscalYearInc/deleteFiscalYear.php';
    }

    public function test_a_year_with_stock_movements_is_offered_slet_med_data(): void
    {
        self::boot();

        self::assertSame('', settings_fy_archive_refusal(self::YEAR));
        self::assertTrue(settings_rows_action_visible('fy_archive', ['raw' => self::YEAR]));
        foreach ($GLOBALS['__fy_selects'] as $q) {
            self::assertStringNotContainsString('batch_', $q, 'the check reads no stock movements');
        }
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: array<string, int>, 2: string}>
     */
    public static function refusals(): array
    {
        $thisYear = (string) date('Y');
        return [
            'less than five years past its end' => [['box2' => $thisYear, 'box4' => $thisYear], [], 'T:6577'],
            'an older year is left' => [[], ['from grupper where art = \'RA\'' => 1], 'T:6578'],
            'open for posting' => [['box5' => 'on'], [], 'T:6554'],
            'your active year' => [['kodenr' => '3'], [], 'T:6569'],
            'other users have it active' => [[], ['from brugere' => 2], 'T:6567'],
            'already deleted' => [['box10' => '1700000000'], [], 'T:5719'],
        ];
    }

    /**
     * @param array<string, string> $year changes to the year row
     * @param array<string, int> $counts
     */
    #[DataProvider('refusals')]
    public function test_the_other_refusals_still_hold(array $year, array $counts, string $expected): void
    {
        self::boot($counts);

        $refusal = settings_fy_archive_refusal($year + self::YEAR);
        self::assertStringContainsString($expected, $refusal);
        self::assertFalse(settings_rows_action_visible('fy_archive', ['raw' => $year + self::YEAR]));
    }

    public function test_deleting_the_year_deletes_its_orders_and_postings_and_keeps_the_stock_movements(): void
    {
        self::boot();

        self::assertSame('', deleteFinancialYear(1));
        $modifies = $GLOBALS['__fy_modifies'];
        self::assertContains("delete from ordrer where id = '55'", $modifies);
        self::assertContains("delete from ordrelinjer where ordre_id = '55'", $modifies);
        self::assertContains("delete from openpost where konto_id = '7' and transdate <= '2019-12-31'", $modifies);
        self::assertContains("delete from transaktioner where transdate <='2019-12-31'", $modifies);
        foreach ($modifies as $q) {
            self::assertDoesNotMatchRegularExpression('/^\s*(delete from|insert into)\s+batch_(kob|salg)\b/i', $q, 'the stock movements stay');
        }
    }
}
