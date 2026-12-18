<?php
// 20261218 CL/MMR SST-956 A case's Gantt page prints valid chart data when the case has no plan dates.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sager » a case » Planlægning af sag (sager/planlaeg_sag.php) builds the chart data as JavaScript object literals.
 * The case's own bar used new Date($yearstartop,$newmonthstartop,$daystartop) without checking the case's plan
 * dates, so a case without them printed new Date(,-1,): a syntax error that stopped the whole page script.
 *
 * The page runs unchanged in a separate PHP process; only the database, login and menu includes are doubles that
 * answer from made-up rows.
 */
final class GanttCaseWithoutPlanDatesTest extends TestCase
{
    private string $fixture;

    /** Build an isolated copy of the page with a database double. */
    protected function setUp(): void
    {
        $this->fixture = sys_get_temp_dir() . '/saldi-gantt-case-' . bin2hex(random_bytes(8));
        mkdir($this->fixture . '/sager/sagerIncludes', 0700, true);
        mkdir($this->fixture . '/includes', 0700);
        $root = dirname(__DIR__, 3);
        copy($root . '/sager/planlaeg_sag.php', $this->fixture . '/sager/planlaeg_sag.php');
        copy($root . '/sager/sagerIncludes/sagerTxt.php', $this->fixture . '/sager/sagerIncludes/sagerTxt.php');
        file_put_contents($this->fixture . '/includes/connect.php', <<<'PHP'
<?php
function db_escape_string($value) { return str_replace("'", "''", (string)$value); }
function db_select($sql, $context = '') {
    foreach ($GLOBALS['tables'] as $fragment => $rows) {
        if (strpos($sql, $fragment) !== false) {
            return new ArrayIterator($rows);
        }
    }
    return new ArrayIterator([]);
}
function db_fetch_array($result) {
    if (!$result instanceof ArrayIterator || !$result->valid()) {
        return false;
    }
    $row = $result->current();
    $result->next();
    return $row;
}
function db_modify($sql, $context = '') { return "0\tquery accepted"; }
function findtekst($key, $languageId) { $parts = explode('|', (string)$key, 2); return $parts[1] ?? $parts[0]; }
function findtekst_utf8($key, $languageId) { return findtekst($key, $languageId); }
PHP);
        file_put_contents($this->fixture . '/includes/online.php', '<?php $sprog_id = 1;');
        file_put_contents($this->fixture . '/includes/std_func.php', '<?php require_once ' . var_export($root . '/includes/std_func.php', true) . ';');
        file_put_contents($this->fixture . '/includes/top_sagsmenu.php', '<?php');
    }

    /** Remove the temporary page tree. */
    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->fixture, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->fixture);
    }

    /** @return array<string, array{?string, ?string}> plan dates as stored in sager.planfraop / sager.plantilop */
    public static function missingPlanDates(): array
    {
        return [
            'both empty' => ['', ''],
            'both null' => [null, null],
            'no end date' => ['2026-11-05', ''],
            'no start date' => ['', '2026-11-20'],
        ];
    }

    #[DataProvider('missingPlanDates')]
    public function testACaseWithoutPlanDatesGetsNoBarAndValidChartData(?string $from, ?string $to): void
    {
        $page = $this->render($from, $to, []);
        self::assertStringNotContainsString('new Date(,', $page['ganttData']);
        self::assertStringContainsString('series: []}', $page['ganttData'], "the case's row has no bar");
        self::assertSame([], $page['warnings']);
    }

    public function testTasksAreStillDrawnWhenTheCaseHasNoEndDate(): void
    {
        $page = $this->render('2026-11-05', '', [[
            'id' => '34', 'nr' => '1', 'status' => 'Montage', 'beskrivelse' => 'Opgave', 'omfang' => '', 'udf_firmanavn' => '',
            'ref' => '', 'oprettet_af' => 'test', 'tidspkt' => '1762300000', 'kunde_ref' => '',
            'opg_planfra' => '2026-11-06', 'opg_plantil' => '2026-11-09', 'opg_tilknyttil' => 'montage',
        ]]);
        self::assertStringNotContainsString('new Date(,', $page['ganttData']);
        self::assertStringContainsString('start: new Date(2026,10,06), end: new Date(2026,10,09)', $page['ganttData']);
        self::assertStringContainsString('<div id="ganttChart"></div>', $page['html']);
        self::assertSame([], $page['warnings']);
    }

    public function testAnActiveCaseWithoutAStartDateShowsTheChartForItsPlannedTasks(): void
    {
        $page = $this->render('', '', [[
            'id' => '35', 'nr' => '2', 'status' => 'Montage', 'beskrivelse' => 'Demontage', 'omfang' => '', 'udf_firmanavn' => '',
            'ref' => '', 'oprettet_af' => 'test', 'tidspkt' => '1762300000', 'kunde_ref' => '',
            'opg_planfra' => '2026-11-12', 'opg_plantil' => '2026-11-13', 'opg_tilknyttil' => 'demontage',
        ]]);
        self::assertStringContainsString('<div id="ganttChart"></div>', $page['html'], 'the chart is drawn for the planned task');
        self::assertStringContainsString('series: []}', $page['ganttData'], "the case's own row has no bar");
        self::assertStringContainsString('start: new Date(2026,10,12), end: new Date(2026,10,13)', $page['ganttData']);
        self::assertStringNotContainsString('new Date(,', $page['ganttData']);
        self::assertSame([], $page['warnings'], 'no warning, also not the never-set $planfraned');
    }

    public function testACaseWithPlanDatesKeepsItsBar(): void
    {
        $page = $this->render('2026-11-05', '2026-11-20', []);
        self::assertMatchesRegularExpression('/start: new Date\(2026,10,0?5\), end: new Date\(2026,10,20\)\}\]\}/', $page['ganttData']);
        self::assertStringContainsString('<div id="ganttChart"></div>', $page['html']);
        self::assertSame([], $page['warnings']);
    }

    /**
     * Runs the page for case 7 with the given plan dates and tasks.
     *
     * @param list<array<string, string>> $tasks rows of opgaver
     * @return array{html: string, ganttData: string, warnings: list<string>}
     */
    private function render(?string $from, ?string $to, array $tasks): array
    {
        $case = [
            'id' => '7', 'sagsnr' => '1007', 'beskrivelse' => 'Stillads', 'firmanavn' => 'Testkunde', 'ref' => 'test',
            'omfang' => '', 'udf_firmanavn' => '', 'udf_addr1' => 'Testvej 1', 'udf_postnr' => '1234', 'udf_bynavn' => 'Testby',
            'oprettet_af' => 'test', 'tidspkt' => '1762300000', 'status' => 'Montage', 'konto_id' => '3',
            'planfraop' => $from, 'plantilop' => $to,
        ];
        $tables = ["select * from sager where id='7'" => [$case], 'FROM opgaver' => $tasks];
        // Warnings are collected, not shown. One legacy notice is outside this ticket: $opg_id only exists when the
        // case has a planned task.
        $legacy = ['Undefined variable $opg_id'];
        $script = '$GLOBALS["warnings"] = [];'
            . '$legacy = ' . var_export($legacy, true) . ';'
            . 'set_error_handler(static function ($severity, $message, $file, $line) use ($legacy) {'
            . 'if (!in_array($message, $legacy, true)) { $GLOBALS["warnings"][] = $message . " (line " . $line . ")"; } return true; });'
            . 'register_shutdown_function(static function () { fwrite(STDERR, json_encode($GLOBALS["warnings"])); });'
            . '$tables = ' . var_export($tables, true) . ';'
            . '$_GET = ["sag_id" => "7"];'
            . 'require ' . var_export($this->fixture . '/sager/planlaeg_sag.php', true) . ';';
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'error_reporting=-1', '-d', 'session.save_path=' . $this->fixture, '-r', $script],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->fixture . '/sager'
        );
        self::assertIsResource($process);
        fclose($pipes[0]);
        $html = (string)stream_get_contents($pipes[1]);
        $stderr = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $html . $stderr);
        self::assertSame(1, preg_match('/var ganttData = (.*?);\n/', $html, $match), 'the page prints its chart data');
        return ['html' => $html, 'ganttData' => $match[1], 'warnings' => json_decode($stderr, true, 512, JSON_THROW_ON_ERROR)];
    }
}
