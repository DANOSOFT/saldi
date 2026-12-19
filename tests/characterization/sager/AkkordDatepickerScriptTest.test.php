<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * SST-953: every Sager page (sager/sager.php) prints the datepicker script for the piecework list (akkordliste).
 * It read $("#uniqueDates").val().split(","), but only the piecework list has that field, so the case list, the
 * case card, Ret sag and the other views logged «Uncaught TypeError: Cannot read properties of undefined (reading
 * 'split')» in the browser console.
 *
 * Pins: the page's own script runs without an error when the piecework fields are missing, and on the piecework
 * list it still sets up both datepickers with the date limits and highlights the dates that have wage slips.
 * The script is taken from the page's output template and run in Node with a small jQuery stand-in.
 *
 * History:
 * 20261218 CL/MMR Created.
 * 20261218 CL/MMR Each test runs in its own process, so the findtekst_utf8() stand-in is used even when an earlier test
 *                 in the same run has loaded the real one (CI: pg_parameter_status() ArgumentCountError).
 */
#[RunTestsInSeparateProcesses]
final class AkkordDatepickerScriptTest extends TestCase
{
    private const MARKER = '/* function til valg af start og slut dato til stillads op planlægning med datepicker */';

    /** The <script> block with the datepickers, as sager.php prints it. */
    private static function pageScript(): string
    {
        $src = str_replace("\r\n", "\n", (string) file_get_contents(dirname(__DIR__, 3) . '/sager/sager.php'));
        $start = strpos($src, self::MARKER);
        self::assertNotFalse($start, 'the datepicker script is gone from sager/sager.php');
        $end = strpos($src, '</script>', $start);
        self::assertNotFalse($end);
        $GLOBALS['sprog_id'] = 1;
        if (!function_exists('findtekst_utf8')) {
            eval('function findtekst_utf8($key, $sprog_id = 1) { $parts = explode("|", (string) $key, 2); return $parts[1] ?? $parts[0]; }');
        }
        $sprog_id = 1;
        // the block sits inside one double-quoted PHP string, so it is evaluated the same way
        return (string) eval('return "' . substr($src, $start, $end - $start) . '";');
    }

    /**
     * @param array<string, string> $fields the page's fields as selector => value
     * @return array{pickers: string[], highlighted: array<string, bool>, minDate?: string, maxDate?: string}
     */
    private static function runScript(array $fields): array
    {
        $process = proc_open(['node', __DIR__ . '/support/akkord_datepicker.cjs'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode(['script' => self::pageScript(), 'fields' => (object) $fields], JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), "the page script failed:\n" . $error);
        return json_decode((string) $output, true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_a_page_without_the_piecework_fields_runs_the_script_without_an_error(): void
    {
        $result = self::runScript([]);

        self::assertSame([], $result['pickers'], 'no piecework datepicker on other pages');
    }

    public function test_the_planning_fields_of_a_case_still_get_their_datepickers(): void
    {
        $result = self::runScript(['#planfraop' => '', '#plantilop' => '']);

        self::assertSame(['#planfraop', '#plantilop'], $result['pickers']);
    }

    public function test_the_piecework_list_gets_both_datepickers_and_highlights_its_dates(): void
    {
        $result = self::runScript([
            '#akkordfraSoeg' => '', '#akkordtilSoeg' => '',
            '#akkordfra1' => '02-11-2026', '#akkordtil1' => '04-11-2026',
            '#akkordfra2' => '02-11-2026', '#akkordtil2' => '04-11-2026',
            '#uniqueDates' => '2026/11/04,2026/11/02',
        ]);

        self::assertSame(['#akkordfraSoeg', '#akkordtilSoeg'], $result['pickers']);
        self::assertSame('02-11-2026', $result['minDate']);
        self::assertSame('04-11-2026', $result['maxDate']);
        self::assertSame(['2026/11/02' => true, '2026/11/03' => false, '2026/11/04' => true], $result['highlighted']);
    }
}
