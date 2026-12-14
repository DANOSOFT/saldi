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
// 20261203 CL/MMR SST-1071 Codex round 2: a malformed period is refused before the debtor and invoice queries.
// 20261203 CL/MMR SST-1071 Codex round 3: a year with a leading zero is refused.
// 20261203 CL/MMR SST-1071 Codex round 4: a rollover past year 9999 is refused.
// 20261203 CL/MMR SST-1071 Codex round 5: the refusal test names what it checks (before the debtor and invoice queries).
// 20261203 CL/MMR SST-1071 SST-1070 round 3: the seller's second address line reads the selected row.
// 20261203 CL/MMR SST-1071 Codex round 7: the seller's address lines are lifted and run; they are shown as text.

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
     * The page's own period lines, run for one input: the validity check, then (for a valid period) the lines from
     * reading the month and year to the short end date.
     *
     * @return array{ok: bool, start?: string, end?: string, short?: string}
     */
    private static function period(string $listeperiode): array
    {
        $code = self::code();
        $checkFrom = strpos($code, '$periode_ok =');
        $checkTo = strpos($code, "\n", (int)$checkFrom);
        $from = strpos($code, '$liste_md = (int)$periode_del[1];');
        $to = strpos($code, "\n", (int)strpos($code, '$liste_slutdato_yymmdd='));
        self::assertNotFalse($checkFrom);
        self::assertNotFalse($from);
        self::assertNotFalse($to);
        $check = substr($code, $checkFrom, $checkTo - $checkFrom);
        $lines = substr($code, $from, $to - $from);
        $run = static function (string $listeperiode, string $check, string $lines): array {
            eval($check);
            if (!$periode_ok) {
                return ['ok' => false];
            }
            eval($lines);
            return ['ok' => true, 'start' => $liste_startdato, 'end' => $liste_slutdato, 'short' => $liste_slutdato_yymmdd];
        };
        return $run($listeperiode, $check, $lines);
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
            'last month of year 9999' => ['12.9999', '9999-12-01', '9999-12-31', '991231'],
        ];
    }

    #[DataProvider('periods')]
    public function testThePeriodIsTheChosenMonth(string $input, string $start, string $end, string $short): void
    {
        $period = self::period($input);
        self::assertTrue($period['ok'], $input);
        self::assertSame($start, $period['start'], $input);
        self::assertSame($end, $period['end'], $input);
        self::assertSame($short, $period['short'], $input);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidPeriods(): array
    {
        return [
            'letter in the month' => ['2x.2028'],
            'letter after the year' => ['2.2028x'],
            'month 0' => ['0.2028'],
            'month 25' => ['25.2028'],
            'two-digit year' => ['2.28'],
            'empty' => [''],
            'dash instead of dot' => ['12-2026'],
            'trailing newline' => ["2.2028\n"],
            'year with a leading zero' => ['2.0012'],
            'year 0028' => ['2.0028'],
            'rollover past year 9999' => ['13.9999'],
        ];
    }

    #[DataProvider('invalidPeriods')]
    public function testAMalformedPeriodIsRefused(string $input): void
    {
        self::assertFalse(self::period($input)['ok'], var_export($input, true));
    }

    public function testTheRefusalComesBeforeTheDebtorAndInvoiceQueries(): void
    {
        $code = self::code();
        $refusal = strpos($code, 'Ugyldig periode');
        // The seller and VAT-group reads come first; the refusal must come before the debtors and their invoices are read
        $debtors = strpos($code, "select id, cvrnr from adresser where art = 'D'");
        $invoices = strpos($code, 'from ordrer where konto_id');
        self::assertNotFalse($refusal);
        self::assertNotFalse($debtors);
        self::assertNotFalse($invoices);
        self::assertLessThan($debtors, $refusal);
        self::assertLessThan($invoices, $refusal);
    }

    /**
     * The page's own seller-address lines, run for one stored address row.
     *
     * @param array<string, string|null> $row
     */
    private static function sellerAddress(array $row): string
    {
        $code = self::code();
        $from = strpos($code, '$adrCharset =');
        $closureEnd = strpos($code, "};\n", (int)$from) + 3;
        $bodyFrom = strpos($code, '$adrhtml = $adrTekst(');
        $bodyTo = strpos($code, "\n", (int)strpos($code, '$adrhtml.= $adrTekst($row[\'postnr\']'));
        self::assertNotFalse($from);
        self::assertNotFalse($bodyFrom);
        self::assertNotFalse($bodyTo);
        $setup = substr($code, $from, $closureEnd - $from);
        $body = substr($code, $bodyFrom, $bodyTo - $bodyFrom);
        $run = static function (array $row, string $setup, string $body): string {
            eval($setup);
            eval($body);
            return $adrhtml;
        };
        return $run($row, $setup, $body);
    }

    public function testTheSellersSecondAddressLineIsShownWhenFilledIn(): void
    {
        $base = ['firmanavn' => 'Demo ApS', 'addr1' => 'Vej 1', 'postnr' => '8000', 'bynavn' => 'Aarhus'];
        self::assertSame("Demo ApS<br />\nVej 1<br />\nBygning 2<br />\n8000 Aarhus", self::sellerAddress($base + ['addr2' => 'Bygning 2']));
        foreach (['', '   ', null] as $empty) {
            self::assertSame("Demo ApS<br />\nVej 1<br />\n8000 Aarhus", self::sellerAddress($base + ['addr2' => $empty]), var_export($empty, true));
        }
    }

    public function testTheSellersAddressIsShownAsText(): void
    {
        $html = self::sellerAddress([
            'firmanavn' => 'A&B ApS', 'addr1' => 'Kontor &oslash;st', 'addr2' => 'Annex <b>East</b> & West',
            'postnr' => '8000', 'bynavn' => 'Aarhus',
        ]);
        self::assertStringContainsString('A&amp;B ApS<br />', $html);
        self::assertStringContainsString('Kontor &oslash;st<br />', $html, 'an entity already stored is kept');
        self::assertStringContainsString('Annex &lt;b&gt;East&lt;/b&gt; &amp; West<br />', $html);
        self::assertStringNotContainsString('<b>', $html);
    }
}
