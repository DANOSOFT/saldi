<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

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
}
