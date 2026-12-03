<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../includes/std_func.php';

// 20261203 CL/MMR SST-1071 Pins the period in the EU sales list (finans/listeangivelse.php).
//
//                  The list became monthly in 2014, but the customer lines of the file for SKAT (field 3) and
//                  «Periode (1)» kept reading $kvartal_slutdato and $kvartal_slutdato_yymmdd from the quarterly
//                  version. Nothing sets those any more, so both were empty, and $linjebg and $listehtml were
//                  read before they were set. The page needs a logged-in session and a database, so this test
//                  reads the code: comments are left out, only PHP tokens count.
//
// History:
// 20261203 CL/MMR SST-1071 created.
// 20261203 CL/MMR SST-1071 Codex round 1: the period lines are lifted from the page and run for padded and unpadded months.

final class ListeangivelsePeriodTest extends TestCase
{
    private static function code(): string
    {
        $source = file_get_contents(__DIR__ . '/../../../finans/listeangivelse.php');
        self::assertIsString($source);
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        return $code;
    }

    public function testTheQuarterlyVariablesAreGone(): void
    {
        $code = self::code();
        self::assertDoesNotMatchRegularExpression('/\$kvartal_slutdato\b/', $code);
        self::assertDoesNotMatchRegularExpression('/\$kvartal_slutdato_yymmdd\b/', $code);
    }

    public function testTheMonthsEndDateIsSetBeforeItIsUsed(): void
    {
        $code = self::code();
        $set = strpos($code, '$liste_slutdato=');
        $setShort = strpos($code, '$liste_slutdato_yymmdd=');
        $line = strpos($code, '$datalinje="2,".$internref.",".$liste_slutdato.",".$egetcvrnr');
        $period = strpos($code, 'Periode (1): <strong>".$liste_slutdato_yymmdd."</strong>');
        self::assertNotFalse($set, 'the month end date is computed');
        self::assertNotFalse($setShort, 'the short month end date is computed');
        self::assertNotFalse($line, 'field 3 of each customer line is the month end date');
        self::assertNotFalse($period, '«Periode (1)» shows the short month end date');
        self::assertLessThan($line, $set);
        self::assertLessThan($period, $setShort);
    }

    public function testTheListVariablesStartEmptyBeforeTheDebtorLoop(): void
    {
        $code = self::code();
        $loop = strpos($code, "select id, cvrnr from adresser where art = 'D'");
        self::assertNotFalse($loop);
        foreach (['$linjebg', '$listehtml'] as $variable) {
            $init = strpos($code, $variable . "='';");
            self::assertNotFalse($init, $variable . ' is set before use');
            self::assertLessThan($loop, $init, $variable . ' is set before the debtor loop');
        }
    }

    /**
     * The page's own period lines, from the explode of listeperiode to the short end date, run for one input.
     *
     * @return array{start: string, end: string, short: string}
     */
    private static function period(string $listeperiode): array
    {
        $code = self::code();
        $from = strpos($code, 'list($liste_md, $liste_aar) = explode(".", $listeperiode);');
        $to = strpos($code, "\n", (int)strpos($code, '$liste_slutdato_yymmdd='));
        self::assertNotFalse($from);
        self::assertNotFalse($to);
        $lines = substr($code, $from, $to - $from);
        $run = static function (string $listeperiode, string $lines): array {
            eval($lines);
            return ['start' => $liste_startdato, 'end' => $liste_slutdato, 'short' => $liste_slutdato_yymmdd];
        };
        return $run($listeperiode, $lines);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function periods(): array
    {
        return [
            'padded leap February' => ['02.2028', '2028-02-01', '2028-02-29', '280229'],
            'unpadded leap February' => ['2.2028', '2028-02-01', '2028-02-29', '280229'],
            'February' => ['2.2026', '2026-02-01', '2026-02-28', '260228'],
            '30-day month' => ['11.2026', '2026-11-01', '2026-11-30', '261130'],
            'December' => ['12.2026', '2026-12-01', '2026-12-31', '261231'],
            'month 13 rolls into January' => ['13.2026', '2027-01-01', '2027-01-31', '270131'],
        ];
    }

    #[DataProvider('periods')]
    public function testThePeriodIsTheChosenMonth(string $input, string $start, string $end, string $short): void
    {
        $period = self::period($input);
        self::assertSame($start, $period['start'], $input);
        self::assertSame($end, $period['end'], $input);
        self::assertSame($short, $period['short'], $input);
    }
}
