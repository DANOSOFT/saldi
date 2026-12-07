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
//                  The export makes a missing company temp folder, and reports instead of failing when it cannot write.
//                  It uses the shared runtime-file helpers, writes in full, and refuses a link in the file's place.
// 20261207 CL/MMR SST-1073 The read-only company folder case runs as an install not yet migrated; with the
//                  process's own group as the shared group, the folder is repaired and the export works.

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
        self::assertStringContainsString('if ($csv && $db) {', $body);
        self::assertStringContainsString('$csvDir = "../temp/$db";', $body);
        self::assertStringContainsString('$csvFile = "$csvDir/kontrolspor.csv";', $body);
        self::assertStringContainsString("\$fp = sharedFileOpen(\$csvFile, 'w');", $body);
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
            "if (!\$csvWrite(\$fp, implode(';', array_map(\$csvField, \$csvLine)) . \"\\n\")) \$csvOk = false;",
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
        self::assertStringContainsString('$kladdenumre, $cookieProjektnumre, $beskrivelse, $linjeantal) = array_pad(', $code);
        // a projektnumre in the address still wins over the saved search
        self::assertStringContainsString("if (!isset(\$_GET['projektnumre'])) \$projektnumre = \$cookieProjektnumre;", $code);
        // and the CSV button carries an address value along, encoded and HTML escaped
        self::assertStringContainsString("if (isset(\$_GET['projektnumre'])) \$csvHref.= \"&projektnumre=\" . urlencode((string)\$projektnumre);", $code);
        self::assertStringContainsString('$csvHref = htmlspecialchars($csvHref, ENT_QUOTES);', $code);
        self::assertSame(2, substr_count($code, '<a href=\\"$csvHref\\" title='));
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

    /**
     * Runs udskriv()'s CSV file preparation (from its own source) in a scratch install folder.
     *
     * @return array{
     *   fp: bool,        Whether a file handle was opened.
     *   ok: bool,        $csvOk after the header line.
     *   warnings: list<string>,  PHP warnings and notices raised while it ran.
     * }
     */
    private static function prepareCsv(string $root, string $db): array
    {
        $body = self::udskrivBody();
        require_once __DIR__ . '/../../../includes/sharedFile.php';
        $start = strpos($body, '$csvWrite = function');
        self::assertNotFalse($start, 'the CSV preparation exists');
        $end = strpos($body, '$csvField = function', $start);
        self::assertNotFalse($end, 'the CSV preparation ends before $csvField');
        $warnings = [];
        set_error_handler(static function (int $no, string $msg) use (&$warnings): bool {
            $warnings[] = $msg;
            return true;
        });
        $cwd = getcwd();
        $mask = umask(0002);
        chdir($root . '/finans');
        try {
            $csv = '1';
            eval(substr($body, $start, $end - $start));
            $opened = is_resource($fp);
            if ($opened) {
                fclose($fp);
            }
        } finally {
            chdir($cwd);
            umask($mask);
            restore_error_handler();
        }
        return ['fp' => $opened, 'ok' => $csvOk, 'warnings' => $warnings];
    }

    private static function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        chmod($dir, 0755);
        foreach (scandir($dir) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? self::removeTree($path) : unlink($path);
        }
        rmdir($dir);
    }

    public function testTheCsvExportMakesAMissingCompanyFolderAndNeverUsesTheSharedOne(): void
    {
        $root = sys_get_temp_dir() . '/sst1073-' . bin2hex(random_bytes(4));
        mkdir($root . '/finans', 0755, true);
        mkdir($root . '/temp', 0755);
        try {
            // The company folder has gone during the session: it is made again and the file gets its header
            $result = self::prepareCsv($root, 'regnskab_42');
            self::assertSame(['fp' => true, 'ok' => true, 'warnings' => []], $result);
            self::assertStringStartsWith('"Id";"Dato";', (string)file_get_contents($root . '/temp/regnskab_42/kontrolspor.csv'));
            // shared runtime-file helpers: no access for other users, even under umask 0002
            clearstatcache();
            self::assertSame(0, fileperms($root . '/temp/regnskab_42/kontrolspor.csv') & 0007);
            self::assertSame(0, fileperms($root . '/temp/regnskab_42') & 0007);

            // A dangling link in the file's place: refused, its target is not created, no warning
            unlink($root . '/temp/regnskab_42/kontrolspor.csv');
            symlink($root . '/temp/regnskab_42/elsewhere.csv', $root . '/temp/regnskab_42/kontrolspor.csv');
            self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));
            self::assertFileDoesNotExist($root . '/temp/regnskab_42/elsewhere.csv');
            // A link to a real file: also refused, the file is not touched
            file_put_contents($root . '/temp/regnskab_42/elsewhere.csv', 'keep');
            self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));
            self::assertSame('keep', file_get_contents($root . '/temp/regnskab_42/elsewhere.csv'));
            unlink($root . '/temp/regnskab_42/kontrolspor.csv');
            unlink($root . '/temp/regnskab_42/elsewhere.csv');
            self::assertSame(['fp' => true, 'ok' => true, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));

            // No company name: nothing is written, least of all temp/kontrolspor.csv
            self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, ''));
            self::assertFileDoesNotExist($root . '/temp/kontrolspor.csv');

            // Something that is not a file has the file's name: no handle, no warning; once it is gone the export works again
            unlink($root . '/temp/regnskab_42/kontrolspor.csv');
            mkdir($root . '/temp/regnskab_42/kontrolspor.csv');
            self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));
            rmdir($root . '/temp/regnskab_42/kontrolspor.csv');
            self::assertSame(['fp' => true, 'ok' => true, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));

            // A plain file has the company folder's name: left as it is, no handle, no warning; works again once it is a folder
            file_put_contents($root . '/temp/regnskab_44', 'not a folder');
            self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_44'));
            self::assertSame('not a folder', file_get_contents($root . '/temp/regnskab_44'));
            unlink($root . '/temp/regnskab_44');
            mkdir($root . '/temp/regnskab_44');
            self::assertSame(['fp' => true, 'ok' => true, 'warnings' => []], self::prepareCsv($root, 'regnskab_44'));

            // A dangling link has the company folder's name: left alone, no warning
            symlink($root . '/nowhere', $root . '/temp/regnskab_45');
            self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_45'));
            self::assertTrue(is_link($root . '/temp/regnskab_45'));
            unlink($root . '/temp/regnskab_45');

            if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
                return; // root may write anywhere; the read-only cases below need an ordinary user
            }
            $group = getenv('SALDI_SHARED_FILE_GROUP');
            try {
                // An install not yet migrated: the shared group is one this process is not in, so nothing is repaired
                putenv('SALDI_SHARED_FILE_GROUP=' . self::groupNotOurs());

                // The temp folder cannot take a new company folder: no handle, no warning, $csvOk false
                chmod($root . '/temp', 0555);
                self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_43'));
                chmod($root . '/temp', 0755);

                // The company folder exists but cannot be written: the same
                chmod($root . '/temp/regnskab_42', 0555);
                self::assertSame(['fp' => false, 'ok' => false, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));

                // A migrated install: the shared group is this process's own, so sharedDirectory() repairs the
                // folder it owns to 02770 and the export works
                putenv('SALDI_SHARED_FILE_GROUP=' . posix_getgrgid(posix_getegid())['name']);
                self::assertSame(['fp' => true, 'ok' => true, 'warnings' => []], self::prepareCsv($root, 'regnskab_42'));
                clearstatcache();
                self::assertSame(02770, fileperms($root . '/temp/regnskab_42') & 07777);
            } finally {
                putenv($group === false ? 'SALDI_SHARED_FILE_GROUP' : 'SALDI_SHARED_FILE_GROUP=' . $group);
            }
        } finally {
            self::removeTree($root);
        }
    }

    /**
     * Name an existing group this process is not a member of, so the shared runtime-file helpers cannot repair
     * permissions with it.
     *
     * @return string Group name.
     */
    private static function groupNotOurs(): string
    {
        $ours = array_merge([posix_getegid()], posix_getgroups());
        foreach (['www-data', 'nogroup', 'daemon', 'root'] as $name) {
            $group = posix_getgrnam($name);
            if ($group !== false && !in_array($group['gid'], $ours, true)) {
                return $name;
            }
        }
        self::markTestSkipped('no group outside this process\'s own groups');
    }

    public function testAFailedCsvShowsAMessageInsteadOfTheLink(): void
    {
        $body = self::udskrivBody();
        self::assertStringContainsString('if ($fp && !fclose($fp)) $csvOk = false;', $body);
        self::assertStringContainsString('if (!$csvWrite($fp, implode(\';\', array_map($csvField, $csvLine)) . "\\n")) $csvOk = false;', $body);
        self::assertStringContainsString("findtekst('audit_trail.export.failed|CSV-filen kunne ikke gemmes.", $body);
        $link = strpos($body, '<a href=\\"../temp/$db/kontrolspor.csv\\">');
        self::assertNotFalse($link);
        // the link is printed only inside if ($csvOk) { ... }
        $okPos = strrpos(substr($body, 0, $link), 'if ($csvOk) {');
        self::assertNotFalse($okPos);
        self::assertStringNotContainsString('}', substr($body, $okPos + 13, $link - $okPos - 13));
    }
}
