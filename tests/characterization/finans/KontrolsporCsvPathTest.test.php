<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// 20261203 CL/MMR SST-1073 Pins that the Kontrolspor CSV export uses the company's own temp folder.
//
//                  udskriv() in finans/kontrolspor.php writes ../temp/$db/kontrolspor.csv and links to it. It did not
//                  declare $db global, so the path became ../temp//kontrolspor.csv, one file for every company on the
//                  install. The page needs a session and a database, so this test reads the function's code (comments
//                  left out) and runs its path expression with a company name.
//
//                  The CSV line also took Bilag from the next posting ($bilag[$x]) and Faktura and Projekt from $row,
//                  the last chart of accounts row, and the Projekt column on screen read $row too. The tests below pin
//                  that each of them now comes from the posting itself ($z).
//
// History:
// 20261203 CL/MMR SST-1073 created.
// 20261204 CL/MMR SST-1073 Bilag, Faktura and Projekt in the CSV line and the Projekt column on screen.
//                  A double quote or semicolon in a CSV field round-trips through $csvField.
//                  The Projekt search survives into the CSV request, and ret_transaktion.php saves a project.
//                  ret_transaktion.php compares grupper.kodenr only with a project number; an old 0 shows as an empty search.
//                  The project number guard covers the whole signed integer range.
//                  A Projekt search alone keeps the fiscal year as the default period.

final class KontrolsporCsvPathTest extends TestCase
{
    /** The body of udskriv(), comments left out. */
    private static function udskrivBody(): string
    {
        $source = file_get_contents(__DIR__ . '/../../../finans/kontrolspor.php');
        self::assertIsString($source);
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $code .= is_array($token) ? $token[1] : $token;
        }
        $start = strpos($code, 'function udskriv(');
        self::assertNotFalse($start, 'udskriv() exists');
        $end = strpos($code, "\nfunction ", $start + 1);
        return $end === false ? substr($code, $start) : substr($code, $start, $end - $start);
    }

    public function testUdskrivDeclaresDbGlobal(): void
    {
        self::assertMatchesRegularExpression('/\bglobal\s+\$db\s*;/', self::udskrivBody());
    }

    public function testTheFileAndTheLinkUseTheCompanysFolder(): void
    {
        $body = self::udskrivBody();
        self::assertStringContainsString('fopen("../temp/$db/kontrolspor.csv","w")', $body);
        self::assertStringContainsString('<a href=\"../temp/$db/kontrolspor.csv\">', $body);
        // With $db set, as the global gives it, the path is the company's own folder
        $db = 'regnskab_42';
        self::assertSame('../temp/regnskab_42/kontrolspor.csv', "../temp/$db/kontrolspor.csv");
    }

    /** The array of fields written as one CSV line for posting $z, whitespace collapsed. */
    private static function csvFields(string $body): string
    {
        $start = strpos($body, '$csvLine = array(');
        self::assertNotFalse($start, 'the CSV posting line exists');
        $end = strpos($body, ');', $start);
        self::assertNotFalse($end, 'the CSV posting line ends');
        self::assertStringContainsString(
            "fwrite(\$fp, implode(';', array_map(\$csvField, \$csvLine)) . \"\\n\");",
            substr($body, $end, 200)
        );
        return (string)preg_replace('/\s+/', ' ', substr($body, $start, $end - $start + 2));
    }

    /** The $csvField closure from udskriv(), built from its own source. */
    private static function csvField(string $body): Closure
    {
        $start = strpos($body, '$csvField = function');
        self::assertNotFalse($start, '$csvField exists');
        $end = strpos($body, '};', $start);
        self::assertNotFalse($end, '$csvField ends');
        $csvField = null;
        eval(substr($body, $start, $end - $start + 2));
        self::assertInstanceOf(Closure::class, $csvField);
        return $csvField;
    }

    public function testTheCsvLineTakesBilagFakturaAndProjektFromItsOwnPosting(): void
    {
        $body = self::udskrivBody();
        self::assertStringContainsString("\$projekt[\$z]=\$r['projekt'];", $body);
        // 13 fields in the header's order: Bilag, Faktura and Projekt (6, 9 and 12) from posting $z, no $row
        self::assertSame(
            '$csvLine = array( $id[$z], $transdato, $logdato, substr($logtime[$z],0,5), $kladde_id[$z], $bilag[$z], $kontonr[$z], '
            . 'stripslashes($kontonavn[$z]), $faktura[$z], dkdecimal($debet[$z],2), dkdecimal($kredit[$z],2), $projekt[$z], '
            . 'stripslashes($transtxt[$z]) );',
            self::csvFields($body)
        );
    }

    public function testAQuoteOrSemicolonInAFieldRoundTrips(): void
    {
        if (!function_exists('mb_convert_encoding')) {
            self::markTestSkipped('mbstring is not loaded');
        }
        $csvField = self::csvField(self::udskrivBody());
        $values = ['12', '03-11-2026', 'F-"1043"', 'Bygø<b>"x', 'Husleje; november', ''];
        $line = implode(';', array_map($csvField, $values));
        self::assertSame('"F-""1043"""', $csvField('F-"1043"'));
        $parsed = str_getcsv(mb_convert_encoding($line, 'UTF-8', 'ISO-8859-1'), ';', '"', '');
        self::assertSame($values, $parsed);
    }

    public function testTheProjektColumnOnScreenUsesThePosting(): void
    {
        $body = self::udskrivBody();
        $start = strpos($body, 'if ($vis_projekt) {');
        self::assertNotFalse($start, 'the Projekt column exists');
        $cell = substr($body, $start, strpos($body, 'print "<td align=\"right\">$valuta[$z]', $start) - $start);
        self::assertStringNotContainsString('$row', $cell);
        self::assertStringContainsString('ret_transaktion.php?id=$id[$z]&felt=projekt', $cell);
        self::assertStringContainsString('htmlspecialchars((string)$projekt[$z], ENT_QUOTES)', $cell);
    }

    /** PHP source of a file with comments left out. */
    private static function codeOf(string $file): string
    {
        $source = file_get_contents(__DIR__ . '/../../../' . $file);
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

    public function testTheProjektSearchIsKeptInTheCookieTheCsvRequestReads(): void
    {
        // The CSV button is a GET that restores the search from the saldi_kontrolspor cookie. The cookie wrote and read
        // $projeknumre (missing t), so a Projekt search was lost and the CSV held every posting.
        $code = self::codeOf('finans/kontrolspor.php');
        self::assertStringNotContainsString('$projeknumre', $code);
        self::assertStringContainsString('$kladdenumre;$projektnumre;$beskrivelse;$linjeantal";', $code);
        self::assertStringContainsString('$kladdenumre, $projektnumre, $beskrivelse, $linjeantal) = array_pad(', $code);
    }

    public function testRetTransaktionSavesWithTheCallerArgumentAndEscaping(): void
    {
        // db_modify() requires a second argument; with one, every project save stopped with an ArgumentCountError
        $code = self::codeOf('includes/ret_transaktion.php');
        self::assertStringContainsString(
            'db_modify("update transaktioner set $felt = \'".db_escape_string($ny_feltvaerdi)."\' where id = \'$id\'",__FILE__ . " linje " . __LINE__);',
            $code
        );
    }

    public function testRetTransaktionComparesKodenrOnlyWithAProjectNumber(): void
    {
        // grupper.kodenr is an integer column: an empty or text project in kodenr = '...' is a PostgreSQL error
        $code = self::codeOf('includes/ret_transaktion.php');
        self::assertStringNotContainsString("kodenr = '\".addslashes(\$feltvaerdi)", $code);
        self::assertStringNotContainsString("kodenr != '\".addslashes(\$feltvaerdi)", $code);
        self::assertStringContainsString("if (\$heltal >= -2147483648 && \$heltal <= 2147483647) \$projektnr = \$heltal;", $code);
        self::assertStringContainsString("kodenr = '\$projektnr'", $code);
        self::assertStringContainsString("if (\$projektnr !== null) \$qtxt.= \" and kodenr != '\$projektnr'\";", $code);
    }

    public function testAnOldZeroProjektPlaceholderShowsAsAnEmptySearch(): void
    {
        $code = self::codeOf('finans/kontrolspor.php');
        self::assertStringContainsString("if ((string)\$projektnumre === '0') \$projektnumre = '';", $code);
        // after the cookie is read, before the search is used
        self::assertGreaterThan(strpos($code, 'array_pad(explode(";", $_COOKIE[\'saldi_kontrolspor\'])'), strpos($code, "if ((string)\$projektnumre === '0')"));
        self::assertLessThan(strpos($code, '$next=udskriv('), strpos($code, "if ((string)\$projektnumre === '0')"));
    }

    /** The project number guard from ret_transaktion.php, run on one value. */
    private static function projektnrOf(string $feltvaerdi): ?int
    {
        $code = self::codeOf('includes/ret_transaktion.php');
        $start = strpos($code, '$projektnr = null;');
        self::assertNotFalse($start, 'the project number guard exists');
        $end = strpos($code, '$beskrivelse = \'\';', $start);
        self::assertNotFalse($end, 'the guard ends before the description lookup');
        $projektnr = 'unset';
        eval(substr($code, $start, $end - $start));
        return $projektnr;
    }

    public function testEveryWholeNumberInTheIntegerRangeIsAProjectNumber(): void
    {
        self::assertSame(100, self::projektnrOf('100'));
        self::assertSame(2147483647, self::projektnrOf('2147483647'));
        self::assertSame(7, self::projektnrOf(' 007 '));
        self::assertSame(2147483647, self::projektnrOf('000000002147483647'));
        self::assertSame(0, self::projektnrOf('0'));
        self::assertNull(self::projektnrOf('2147483648'));
        self::assertNull(self::projektnrOf('99999999999999999999'));
        self::assertNull(self::projektnrOf(''));
        self::assertNull(self::projektnrOf('Bygø<b>"x'));
        self::assertSame(-5, self::projektnrOf('-5'));
        self::assertSame(5, self::projektnrOf('+5'));
        self::assertSame(0, self::projektnrOf('-0'));
        self::assertSame(-2147483648, self::projektnrOf('-2147483648'));
        self::assertNull(self::projektnrOf('-2147483649'));
        self::assertNull(self::projektnrOf('-'));
        self::assertNull(self::projektnrOf('5-'));
        self::assertNull(self::projektnrOf('1.5'));
        self::assertNull(self::projektnrOf("1 2"));
    }

    public function testAProjektSearchAloneKeepsTheFiscalYearPeriod(): void
    {
        // The default-period check never saw the Projekt search (it read the misspelled $projeknumre); keep it that way
        $code = self::codeOf('finans/kontrolspor.php');
        self::assertStringContainsString(
            'if (!$idnumre&&!$kontonumre&&!$fakturanumre&&!$bilagsnumre&&!$debetbelob&&!$kreditbelob&&!$transdatoer&&!$logdatoer&&!$logtid&&!$kladdenumre&&!$beskrivelse) {',
            $code
        );
    }
}
