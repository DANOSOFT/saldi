<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-942: Sager » Vis akkordlister (sager/sager.php → akkordliste()) on a case without approved wage slips, or
 * filtered on a task without approved wage slips, stopped under the left menu: the date list was only filled
 * inside the wage-slip loop, so min()/max() got null and PHP 8 threw a TypeError.
 *
 * Pins: an empty case and an empty task draw the page to «Ingen akkordliste» with empty date limits; a case with
 * approved wage slips still gets the earliest/latest date and the highlighted dates for the datepicker; the case and
 * task ids from the address and the form reach the queries as integers (Codex round 1, SQL escaping convention),
 * and comparing two tasks still filters on both.
 * sager.php is a page script (session, includes), so akkordliste() is lifted out and run against fixture rows.
 *
 * History:
 * 20261218 CL/MMR Created.
 * 20261218 CL/MMR Integer case/task ids in the queries, the task from the address and the two-task comparison.
 */
#[RunTestsInSeparateProcesses]
final class AkkordlisteWithoutWageSlipsTest extends TestCase
{
    /**
     * Routes db_select()/db_fetch_array() to fixture rows, lifts akkordliste() and returns the page it prints.
     *
     * @param array<string, array<int, array<string, mixed>>> $tables rows per query, keyed by a fragment of its SQL
     * @param array<string, string> $post the posted filter (opg_id, opg_id2, akkordfraSoeg, akkordtilSoeg)
     * @param array<string, string> $get the address (sag_id, opg_id, akkordfraSoeg, akkordtilSoeg)
     */
    private static function render(array $tables, array $post = [], array $get = ['sag_id' => '12']): string
    {
        $GLOBALS['__akkTables'] = $tables;
        $GLOBALS['__akkQueries'] = [];
        eval('
            function db_escape_string($s) { return addslashes((string) $s); }
            function db_select($q, $where = "") {
                $GLOBALS["__akkQueries"][] = $q;
                foreach ($GLOBALS["__akkTables"] as $fragment => $rows) {
                    if (strpos($q, $fragment) !== false) { return new ArrayIterator($rows); }
                }
                return new ArrayIterator([]);
            }
            function db_fetch_array($r) {
                if (!$r instanceof ArrayIterator || !$r->valid()) { return false; }
                $row = $r->current();
                $r->next();
                return $row;
            }
            function findtekst($key, $sprog_id = 1) { $parts = explode("|", (string) $key, 2); return $parts[1] ?? $parts[0]; }
        ');
        require_once dirname(__DIR__, 3) . '/includes/std_func.php';

        $src = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3) . '/sager/sager.php'));
        $start = strpos($src, "function akkordliste() {");
        self::assertNotFalse($start, 'akkordliste() is gone from sager/sager.php');
        $end = strpos($src, "\n}\n", $start);
        self::assertNotFalse($end);
        eval(substr($src, $start, $end - $start + 2));

        $GLOBALS['regnaar'] = 1;
        $GLOBALS['sprog_id'] = 1;
        $_GET = ['funktion' => 'akkordliste'] + $get;
        $_POST = $post;

        ob_start();
        try {
            akkordliste();
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    private static function hidden(string $html, string $id): string
    {
        self::assertSame(1, preg_match('~<input id="' . $id . '" type="hidden" value="([^"]*)"/>~', $html, $m), "the hidden $id field is drawn");
        return $m[1];
    }

    private const TASKS = ['FROM opgaver' => [['id' => '7', 'nr' => '1', 'beskrivelse' => 'Opstilling'], ['id' => '8', 'nr' => '2', 'beskrivelse' => 'Nedtagning']]];

    public function test_a_case_without_approved_wage_slips_shows_the_empty_list(): void
    {
        $html = self::render(self::TASKS);

        self::assertStringContainsString('Ingen akkordliste', $html);
        foreach (['akkordfra1', 'akkordtil1', 'akkordfra2', 'akkordtil2', 'uniqueDates'] as $id) {
            self::assertSame('', self::hidden($html, $id), "$id has no date when nothing is approved");
        }
    }

    public function test_a_task_without_approved_wage_slips_shows_the_empty_list(): void
    {
        $html = self::render(self::TASKS, ['opg_id' => '8']);

        self::assertStringContainsString('Ingen akkordliste', $html);
        self::assertSame('', self::hidden($html, 'akkordfra1'));
    }

    public function test_a_case_with_approved_wage_slips_keeps_its_date_range(): void
    {
        $slips = [
            ['id' => '41', 'loendate' => '2026-11-04', 'nummer' => '3', 'art' => 'akktimer', 'timer' => '', 'sum' => '0'],
            ['id' => '40', 'loendate' => '2026-11-02', 'nummer' => '2', 'art' => 'akktimer', 'timer' => '', 'sum' => '0'],
            ['id' => '42', 'loendate' => '2026-11-04', 'nummer' => '4', 'art' => 'akktimer', 'timer' => '', 'sum' => '0'],
        ];
        $html = self::render(self::TASKS + ['FROM loen WHERE' => $slips]);

        self::assertSame('02-11-2026', self::hidden($html, 'akkordfra1'));
        self::assertSame('04-11-2026', self::hidden($html, 'akkordtil1'));
        self::assertSame('02-11-2026', self::hidden($html, 'akkordfra2'));
        self::assertSame('04-11-2026', self::hidden($html, 'akkordtil2'));
        self::assertSame('2026/11/04,2026/11/02', self::hidden($html, 'uniqueDates'));
    }

    /** @return string[] the wage-slip and task queries akkordliste() sent */
    private static function queries(string $fragment): array
    {
        return array_values(array_filter($GLOBALS['__akkQueries'], fn (string $q): bool => strpos($q, $fragment) !== false));
    }

    public function test_the_case_and_task_ids_reach_the_queries_as_integers(): void
    {
        self::render(self::TASKS, [], ['sag_id' => "12' OR '1'='1", 'opg_id' => "8' OR '1'='1"]);

        $slipQueries = self::queries('FROM loen WHERE');
        self::assertNotEmpty($slipQueries);
        foreach ($slipQueries as $q) {
            self::assertStringContainsString("sag_id = '12'", $q);
            self::assertStringContainsString("AND opg_id = '8'", $q, 'the task from the address is used, as an integer');
            self::assertStringNotContainsString("'1'='1", $q);
        }
        foreach (self::queries('FROM opgaver') as $q) {
            self::assertStringNotContainsString("'1'='1", $q);
        }
    }

    public function test_comparing_two_tasks_filters_on_both(): void
    {
        $html = self::render(self::TASKS, ['opg_id' => '7', 'opg_id2' => '8x']);

        foreach (self::queries('FROM loen WHERE') as $q) {
            self::assertStringContainsString('AND opg_id IN (7,8)', $q);
        }
        self::assertStringContainsString('Ingen akkordliste', $html);
    }
}
