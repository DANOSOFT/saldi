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

    /** The fwrite() call that writes one posting to the CSV file. */
    private static function csvLine(string $body): string
    {
        $start = strpos($body, 'fwrite($fp,"\\"".$id[$z]');
        self::assertNotFalse($start, 'the CSV posting line exists');
        $end = strpos($body, '\n");', $start);
        self::assertNotFalse($end, 'the CSV posting line ends');
        return substr($body, $start, $end - $start);
    }

    public function testTheCsvLineTakesBilagFakturaAndProjektFromItsOwnPosting(): void
    {
        $body = self::udskrivBody();
        self::assertStringContainsString("\$projekt[\$z]=\$r['projekt'];", $body);
        $line = self::csvLine($body);
        self::assertStringContainsString('$bilag[$z]', $line);
        self::assertStringNotContainsString('$bilag[$x]', $line);
        self::assertStringContainsString('(string)$faktura[$z]', $line);
        self::assertStringContainsString('(string)$projekt[$z]', $line);
        self::assertStringNotContainsString('$row', $line);
        // Bilag, Faktura and Projekt stay in their header positions (6, 9 and 12)
        $fields = explode('."\";\"".', $line);
        self::assertCount(13, $fields);
        self::assertStringContainsString('$bilag[$z]', $fields[5]);
        self::assertStringContainsString('$faktura[$z]', $fields[8]);
        self::assertStringContainsString('$projekt[$z]', $fields[11]);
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
}
