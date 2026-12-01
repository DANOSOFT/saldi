<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/includes/stdFunc/jsString.php';
require_once dirname(__DIR__, 3) . '/includes/stdFunc/nrCast.php';

// 20261201 CL/MMR SST-1013 The credit-limit loop in ordreside() names the open posts it cannot convert
//                 in one «Ingen valutakurs for faktura» alert. Each invoice is named once and a post
//                 without an invoice number is not named (", 1003" and "1003, 1003" before); the alert
//                 still shows when none of the posts has a number. ordreside() is a page function, so
//                 the loop is lifted from the source and run with stubbed database calls.
final class CreditLimitNoRateAlertTest extends TestCase
{
    private const PAGE = __DIR__ . '/../../../debitor/ordre.php';

    /** @var string|null The credit-limit loop from debitor/ordre.php, with stubbed calls. */
    private static ?string $loop = null;

    private static function loop(): string
    {
        if (self::$loop === null) {
            $src = file_get_contents(self::PAGE);
            self::assertNotFalse($src, 'could not read debitor/ordre.php');
            $a = strpos($src, '$noRateInvoices = array();');
            self::assertNotFalse($a, 'the no-rate invoice list is gone from ordre.php');
            $b = strpos($src, 'if ($kreditmax < $ialt + $tilgode)', $a);
            self::assertNotFalse($b, 'the credit-limit comparison is gone from ordre.php');
            $loop = substr($src, $a, $b - $a);
            foreach (array('db_fetch_array', 'db_select', 'db_escape_string', 'findtekst') as $function) {
                $loop = preg_replace('/(?<![\w$>])' . $function . '\(/', '$stub_' . $function . '(', $loop);
            }
            self::$loop = $loop;
        }
        return self::$loop;
    }

    /**
     * Runs the loop for one order.
     *
     * @param string $valuta Order currency.
     * @param float $valutakurs Order rate.
     * @param array<int, array<string, mixed>> $posts Open posts (amount, valuta, valutakurs, transdate, faktnr).
     * @param array<string, string>|false $historicalRate Row of the historical-rate lookup.
     * @return array{tilgode: float, output: string, sql: string[]}
     */
    private static function runLoop(string $valuta, float $valutakurs, array $posts, $historicalRate = false): array
    {
        $baseCurrency = 'DKK';
        $sprog_id = 1;
        $sql = array();
        $stub_db_select = static function (string $qtxt, string $debug) use (&$sql): string {
            $sql[] = $qtxt;
            return 'rate';
        };
        $stub_db_fetch_array = static function ($q) use (&$posts, $historicalRate) {
            if ($q === 'rate') {
                return $historicalRate;
            }
            return array_shift($posts) ?: false;
        };
        $stub_db_escape_string = static fn($s): string => str_replace("'", "''", (string)$s);
        $stub_findtekst = static fn(string $t, $l): string => explode('|', $t)[1];
        $q = 'openpost';
        $tilgode = 0; // set just above the lifted part in ordreside()
        ob_start();
        eval(self::loop());
        $output = (string)ob_get_clean();
        return array('tilgode' => (float)$tilgode, 'output' => $output, 'sql' => $sql);
    }

    /** @return array<string, mixed> */
    private static function post(string $amount, string $valuta, ?string $kurs, ?string $faktnr, ?string $date = '2026-03-10'): array
    {
        return array('amount' => $amount, 'valuta' => $valuta, 'valutakurs' => $kurs, 'transdate' => $date, 'faktnr' => $faktnr);
    }

    private static function alertText(string $output): ?string
    {
        if (!preg_match('/alert\((".*?")\);/', $output, $m)) {
            return null;
        }
        return json_decode($m[1]);
    }

    public function testTwoPostsOnTheSameInvoiceNameItOnce(): void
    {
        $result = self::runLoop('DKK', 100, array(
            self::post('100', 'SEK', '0', '1003'),
            self::post('200', 'SEK', null, '1003'),
        ));
        self::assertSame('Ingen valutakurs for faktura 1003', self::alertText($result['output']));
        self::assertSame(1, substr_count($result['output'], 'alert('), 'one alert for the whole loop');
        self::assertSame(0.0, $result['tilgode']);
    }

    public function testAPostWithoutAnInvoiceNumberIsNotNamed(): void
    {
        $result = self::runLoop('DKK', 100, array(
            self::post('100', 'SEK', '0', ''),
            self::post('200', 'SEK', '0', ' '),
            self::post('300', 'SEK', '0', null),
            self::post('400', 'SEK', '0', '1003'),
        ));
        self::assertSame('Ingen valutakurs for faktura 1003', self::alertText($result['output']));
    }

    public function testTheAlertStillShowsWhenNoPostHasAnInvoiceNumber(): void
    {
        $result = self::runLoop('DKK', 100, array(self::post('100', 'SEK', '0', '')));
        self::assertSame('Ingen valutakurs for faktura', self::alertText($result['output']));
        self::assertSame(0.0, $result['tilgode']);
    }

    public function testDifferentInvoicesKeepTheirOrderAndValidPostsCount(): void
    {
        $result = self::runLoop('EUR', 750, array(
            self::post('100', 'SEK', 'NaN', 'A1'),
            self::post('2100', 'DKK', '100', 'A2'),
            self::post('100', 'SEK', '0', 'A1'),
            self::post('100', 'EUR', '750', 'A3'),
        ));
        self::assertSame('Ingen valutakurs for faktura A1, A2', self::alertText($result['output']));
        self::assertSame(100.0, $result['tilgode']);
    }

    public function testNoAlertWhenEveryPostCanBeConverted(): void
    {
        $result = self::runLoop('EUR', 750, array(self::post('2100', 'DKK', '100', '1003')), array('kurs' => '750.000'));
        self::assertSame('', $result['output']);
        self::assertSame(280.0, $result['tilgode']);
    }

    public function testTheHistoricalRateLookupCastsTheGroupNumber(): void
    {
        $result = self::runLoop('EUR', 750, array(self::post('2100', 'DKK', '100', '1003')), array('kurs' => '750.000'));
        self::assertCount(1, $result['sql']);
        self::assertStringContainsString('valuta.gruppe = ' . nr_cast('grupper.kodenr') . ' and', $result['sql'][0]);
    }
}
