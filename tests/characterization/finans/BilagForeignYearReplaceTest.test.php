<?php
// tests/characterization/finans/BilagForeignYearReplaceTest.test.php
//
// Characterization tests for the save's year pass, bilagReplaceForeignYearProposals() (SST-906).
//
// The pass decides, line by line, which staged proposals are stored under another fiscal year's series than
// the one they were drawn from, and which free numbers that frees. Both answers move voucher numbers, so a
// wrong one is a wrong series: a line that stays in its own year keeps the taken replacement reserved, and the
// numbers the pass hands out are never one this save already gave another line.
//
// The database, the active fiscal year and the staged rows are stubbed, each test in its own process: the
// function reads tmpkassekl, the journal's series and the fiscal years through the page's own db helpers, and
// what is under test here is the reading of those rows, not the queries.
//
// History:
// 20261130 LOE SST-906 (review): created, after a second line carrying a moved proposal but staying in its year let a taken replacement be freed and handed out twice.
//              The lines the save has already inserted are pinned as no part of the series, and so is the number their "<bilag>+N" lines take with the row they belong to.
// 20261204 LOE SST-906 (review) The staged rows are read in lobenr order, and a "<bilag>+N" row the save skips hands its companion lines the series of the year the row is dated in.
//              A number the operator typed keeps its lines.
// 20261204 LOE SST-906 (review) The number the companion lines take is reserved for the rest of the save, so a line without a number cannot be given it too.

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
final class BilagForeignYearReplaceTest extends TestCase
{
    private const FILE = __DIR__ . '/../../../finans/kassekladde_includes/bilagNumber.php';

    /**
     * Loads bilagNumber.php with tmpkassekl, the journal series and the fiscal years stubbed.
     *
     * The active year is 10 (1 October 2026 - 30 September 2027); year 9 is the closing year before it.
     *
     * @param array<int, array<string, mixed>> $rows       The staged tmpkassekl rows.
     * @param int                             $journalMax Journal max the journal query answers with, 0 for none.
     * @param int                             $fiscalMax  Highest number of the year the allocator asks for.
     * @param int                             $journalMaxOwn Journal max once the save's own lines are left out.
     */
    private static function boot(array $rows, int $journalMax = 0, int $fiscalMax = 41, int $journalMaxOwn = 0): void
    {
        $GLOBALS['__rows'] = $rows;
        $GLOBALS['__journal_max'] = $journalMax;
        $GLOBALS['__journal_max_own'] = $journalMaxOwn;
        $GLOBALS['__fiscal_max'] = $fiscalMax;
        $GLOBALS['__queries'] = array();
        $GLOBALS['__cur'] = array();
        $GLOBALS['regnaar'] = 10;
        $GLOBALS['__year_rows'] = array(
            array('kodenr' => '9', 'box1' => '10', 'box2' => '2025', 'box3' => '9', 'box4' => '2026'),
        );
        eval('
            function fiscalYear($regnaar) {
                $windows = array(9 => "2025-10-01:2026-09-30", 10 => "2026-10-01:2027-09-30");
                return $windows[(int)$regnaar] ?? "";
            }
            function db_select($q, $loc = "") {
                $GLOBALS["__queries"][] = $q;
                $GLOBALS["__cur"][$q] = 0;
                return $q;
            }
            function db_escape_string($v) { return (string)$v; }
            function db_modify($q, $loc = "") { $GLOBALS["__queries"][] = $q; return true; }
            function db_fetch_array($q) {
                $q = (string)$q;
                $i = $GLOBALS["__cur"][$q] ?? 0;
                if (strpos($q, "FROM tmpkassekl") !== false) {
                    $rows = $GLOBALS["__rows"];
                } elseif (strpos($q, "art = \'RA\'") !== false) {
                    $rows = $GLOBALS["__year_rows"];
                } elseif (strpos($q, "MAX(bilag)") !== false) {
                    if ($i > 0) return false;
                    $GLOBALS["__cur"][$q] = 1;
                    if (strpos($q, "transdate") !== false) {
                        return array("bilag" => (string)$GLOBALS["__fiscal_max"]);
                    }
                    $own = strpos($q, "id NOT IN") !== false;
                    return array("bilag" => (string)($own ? $GLOBALS["__journal_max_own"] : $GLOBALS["__journal_max"]));
                } else {
                    return false;
                }
                if (!isset($rows[$i])) {
                    return false;
                }
                $GLOBALS["__cur"][$q] = $i + 1;
                return $rows[$i];
            }
        ');
        require_once self::FILE;
    }

    /**
     * A tmpkassekl row the save stores.
     *
     * @param int    $lobenr     The staged line number.
     * @param int    $bilag      The number the line carries.
     * @param string $transdate  The staged date, in the form the form posts.
     * @return array<string, mixed>
     */
    private static function row(int $lobenr, int $bilag, string $transdate): array
    {
        return array(
            'lobenr'    => (string)$lobenr,
            'id'        => 0,
            'bilag'     => (string)$bilag,
            'transdate' => $transdate,
            'beskrivelse' => 'line',
            'debet'     => '100',
            'kredit'    => 0,
        );
    }

    /**
     * A second line that carries a moved proposal and stays in its own year keeps the replacement reserved.
     *
     * Reproduced before the fix: rows 41 (moved), 41 (stays), 41 (joins) and 50 (moved) with the taken
     * replacement 41 => 42 freed 42 and handed it to the moving line, while the staying line was still stored
     * under 42 - two vouchers on one number.
     */
    public function testALineThatStaysInItsYearKeepsTheReplacementReserved(): void
    {
        self::boot(array(
            self::row(1, 41, '20-11-2026'),   # drawn for the closing year, dated in the new one
            self::row(2, 41, '20-06-2026'),   # carries the number and stays in its own year
            self::row(3, 41, '30-11-2026'),   # carries the number and joins the moved voucher
            self::row(4, 50, '21-11-2026'),   # a voucher of its own, also moved
        ));

        $dates = array(1 => '2026-06-13', 2 => '2026-06-13', 3 => '2026-06-13', 4 => '2026-06-13');
        $freed = array();
        $replacements = bilagReplaceForeignYearProposals(
            1,
            array(1 => 41, 2 => 41, 3 => 41, 4 => 50),
            $dates,
            0,
            array(41 => 42),
            $freed,
            array()
        );

        self::assertSame(array(), $freed, 'the staying line is still stored under 42, so 42 is not free');
        self::assertSame(array(
            1 => array('from' => 41, 'to' => 43),
            3 => array('from' => 41, 'to' => 43),
            4 => array('from' => 50, 'to' => 44),
        ), $replacements, 'the moved voucher takes 43 and the second moving voucher 44 - never 42');
    }

    /**
     * A replacement no line keeps is freed again, so a lone moving line still gets the next number.
     */
    public function testAReplacementNothingKeepsIsFreed(): void
    {
        self::boot(array(
            self::row(1, 41, '20-11-2026'),
        ));

        $freed = array();
        $replacements = bilagReplaceForeignYearProposals(
            1,
            array(1 => 41),
            array(1 => '2026-06-13'),
            0,
            array(41 => 42),
            $freed,
            array()
        );

        self::assertSame(array(41 => true), $freed, 'no line stores under 42 any more');
        self::assertSame(array(1 => array('from' => 41, 'to' => 42)), $replacements,
            'so the moving line takes 42, the number the taken proposal was given');
    }

    /**
     * The lines this save already inserted are left out of the journal's series.
     *
     * "<bilag>+N" lines are inserted before the save moves the staged lines and carry the number of the row
     * they belong to. Counted as the journal's series they would hide the year's series from the allocator.
     */
    public function testTheLinesTheSaveInsertedAreNoPartOfTheSeries(): void
    {
        self::boot(array(), 3, 5, 0);

        self::assertSame(4, bilagNextNumberForJournal(7, '2025-10-01', '2026-09-30'),
            'without the ids, the journal series answers');
        self::assertSame(6, bilagNextNumberForJournal(7, '2025-10-01', '2026-09-30', null, array(101, 102)),
            'with them, the insertions are left out and the fiscal year series answers');
        $sql = implode("\n", $GLOBALS['__queries']);
        self::assertStringContainsString('id NOT IN (101,102)', $sql,
            'the own lines are left out in the query itself');
    }

    /**
     * The "<bilag>+N" lines of a moved row take its number, and a refused row takes them with it.
     *
     * They are inserted into the journal before the save moves the staged lines, so nothing else renumbers
     * them: left with the number the row carried they would be a voucher of their own.
     */
    public function testTheCompanionLinesFollowTheRowTheyBelongTo(): void
    {
        self::boot(array());

        $updates = bilagCompanionNumbers(
            array(1 => array(77, 78), 2 => array(79), 3 => array(), 4 => array('0', '-5')),
            array(
                1 => array('from' => 41, 'to' => 43),
                2 => array('from' => 41, 'to' => 0),
                3 => array('from' => 41, 'to' => 43),
                4 => array('from' => 50, 'to' => 44),
            )
        );

        self::assertSame(array(
            1 => array('ids' => array(77, 78), 'to' => 43),
            2 => array('ids' => array(79), 'to' => 0),
        ), $updates, 'only rows the pass moved have companions to renumber; a refused row takes its lines with it');
    }

    /**
     * A skipped row with "<bilag>+N" hands its lines the series of the year the row is dated in.
     *
     * The row has only a number and a date, so the save stores neither it nor a line the year pass could
     * move; without an answer here its companion lines would stay under the proposal drawn for the other year.
     */
    public function testTheCompanionLinesOfASkippedRowTakeTheRowsYear(): void
    {
        self::boot(array(
            array(
                'lobenr' => '1', 'id' => 0, 'bilag' => '50', 'transdate' => '20-11-2025',
                'beskrivelse' => '', 'debet' => 0, 'kredit' => 0,
            ),
        ));
        $freed = array();
        $companions = array();
        $replacements = bilagReplaceForeignYearProposals(
            1,
            array(1 => 50),          # the number the page proposed for the closing year for the row
            array(1 => '2026-11-20'),
            0,
            array(),
            $freed,
            array(),
            array(1 => array(101, 102)),
            $companions
        );
        self::assertSame(array(), $replacements, 'a row the save skips is not touched by the year pass');
        self::assertSame(array(1 => array('from' => 50, 'to' => 42)), $companions,
            'its companion lines take the series of the year the row is dated in');
        self::assertNotSame(0, count(array_filter($GLOBALS['__queries'], function ($q) {
            return strpos($q, 'FROM tmpkassekl') !== false && strpos($q, 'ORDER BY lobenr') !== false;
        })), 'the staged rows are read in lobenr order, like the save reads them');
        $ordne = (string)file_get_contents(__DIR__ . '/../../../finans/kassekladde.php');
        self::assertStringContainsString('$kk_erstat_brugt["comp$kk_aar_comp_lobenr"]', $ordne,
            'the companion number is reserved for the rest of the save, so a line without a number cannot take it');
    }

    /** A number the operator typed is not a proposal: the companion lines of a skipped row keep it. */
    public function testTheCompanionLinesOfATypedNumberKeepIt(): void
    {
        self::boot(array(
            array(
                'lobenr' => '1', 'id' => 0, 'bilag' => '51', 'transdate' => '20-11-2025',
                'beskrivelse' => '', 'debet' => 0, 'kredit' => 0,
            ),
        ));
        $freed = array();
        $companions = array();
        $replacements = bilagReplaceForeignYearProposals(
            1,
            array(1 => 50),          # the page proposed 50; the operator typed 51 over it
            array(1 => '2026-11-20'),
            0,
            array(),
            $freed,
            array(),
            array(1 => array(101, 102)),
            $companions
        );
        self::assertSame(array(), $replacements);
        self::assertSame(array(), $companions, "a typed number stays the operator's");
    }
}
