<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * The upload on the voucher pages under Sager (sager/bilag_sager.php, bilag_mappe.php, bilag_ansatmappe.php) takes
 * the stored file type from sager/sagerIncludes/bilagUpload.php (SST-1134).
 *
 * Pins: a type on the list is stored in lower case, whatever the case of the name; a name with a type outside the
 * list, with two extensions ending in one outside the list, or without an extension gives ''; the refused names
 * of a multi-file post are listed (empty fields skipped) and escaped in the message on the form; the uploader's name
 * is the employee's name, else the unescaped user name; an insert gives its own row's id, and 0 when it fails
 * (PostgreSQL and MySQL; on MySQL no LAST_INSERT_ID() is read after a failed insert).
 *
 * History:
 * 20261211 CL/MMR SST-1134 Created.
 * 20261211 CL/MMR SST-1134 The uploader's name (sagerBilagUploader()).
 * 20261211 CL/MMR SST-1134 The insert's id and a failed insert (sagerBilagIndsaet()).
 */
#[RunTestsInSeparateProcesses]
final class SagerBilagUploadTest extends TestCase
{
    protected function setUp(): void
    {
        if (!function_exists('findtekst')) {
            eval('function findtekst($key, $sprog_id = 1) { $parts = explode("|", (string) $key, 2); return $parts[1] ?? $parts[0]; }');
        }
        require_once dirname(__DIR__, 3) . '/sager/sagerIncludes/bilagUpload.php';
    }

    /** @return array<string, array{string, string}> */
    public static function names(): array
    {
        return [
            'pdf'                    => ['faktura.pdf', 'pdf'],
            'upper-case JPG'         => ['IMG_0001.JPG', 'jpg'],
            'office document'        => ['tilbud.docx', 'docx'],
            'spreadsheet'            => ['timer.xlsx', 'xlsx'],
            'Outlook mail'           => ['Mail fra kunde.msg', 'msg'],
            'archive'                => ['tegninger.zip', 'zip'],
            'video'                  => ['IMG_0002.MOV', 'mov'],
            'open document'          => ['liste.ods', 'ods'],
            'two dots, allowed last' => ['tegning.v2.png', 'png'],
            'html-escaped name'      => ['a&amp;b.pdf', 'pdf'],
            'php'                    => ['test.php', ''],
            'php upper-case'         => ['test.PHP', ''],
            'phtml'                  => ['test.phtml', ''],
            'html'                   => ['test.html', ''],
            'svg'                    => ['logo.svg', ''],
            'xml'                    => ['data.xml', ''],
            'javascript'             => ['a.js', ''],
            'phar'                   => ['a.phar', ''],
            'htaccess'               => ['.htaccess', ''],
            'pdf then php'           => ['faktura.pdf.php', ''],
            'no extension'           => ['README', ''],
            'trailing dot'           => ['faktura.', ''],
            'empty'                  => ['', ''],
        ];
    }

    #[DataProvider('names')]
    public function testStoredFileTypeComesFromTheList(string $name, string $expected): void
    {
        self::assertSame($expected, sagerBilagFiltype($name));
    }

    public function testUploaderIsTheEmployeeElseTheUnescapedUserName(): void
    {
        self::assertSame("Test O'Brien", sagerBilagUploader(7, "Test O'Brien", 'kursus'));
        self::assertSame("ann'e", sagerBilagUploader(0, "ann\\'e", "ann'e"), 'no employee: the raw user name, not the escaped $ansat_navn');
        self::assertSame('revisor', sagerBilagUploader(null, null, 'revisor'), 'auditor session: no employee');
    }

    /**
     * Database double for sagerBilagIndsaet(): $fail makes the insert fail the way db_modify()/db_select() do inside
     * db_with_exceptions() (they throw RuntimeException); every query is recorded in $GLOBALS['__uploadQueries'].
     */
    private static function stubInsert(string $driver, bool $fail, int $lastId = 42): void
    {
        $GLOBALS['db_type'] = $driver;
        $GLOBALS['__uploadFail'] = $fail;
        $GLOBALS['__uploadLastId'] = $lastId;
        $GLOBALS['__uploadQueries'] = [];
        eval('
            function db_modify($q, $spor = "", $global = false) {
                $GLOBALS["__uploadQueries"][] = $q;
                if ($GLOBALS["__uploadFail"] && !empty($GLOBALS["db_throw_errors"])) { throw new RuntimeException("Database write failed."); }
                return true;
            }
            function db_select($q, $spor = "", $global = false) {
                $GLOBALS["__uploadQueries"][] = $q;
                if ($GLOBALS["__uploadFail"] && stripos($q, "insert") === 0 && !empty($GLOBALS["db_throw_errors"])) { throw new RuntimeException("Database query failed."); }
                return new ArrayIterator([["id" => (string) $GLOBALS["__uploadLastId"]]]);
            }
            function db_fetch_array($r) {
                if (!$r instanceof ArrayIterator || !$r->valid()) { return false; }
                $row = $r->current();
                $r->next();
                return $row;
            }
        ');
    }

    /** @return array<string, array{string}> */
    public static function drivers(): array
    {
        return ['PostgreSQL' => ['postgresql'], 'MySQL' => ['mysqli']];
    }

    #[DataProvider('drivers')]
    public function testInsertReturnsTheIdOfItsOwnRow(string $driver): void
    {
        self::stubInsert($driver, false, 42);
        self::assertSame(42, sagerBilagIndsaet("insert into bilag (navn) values ('a.pdf')", 'test'));
        self::assertFalse(!empty($GLOBALS['db_throw_errors']), 'the exception scope is closed again');
    }

    #[DataProvider('drivers')]
    public function testFailedInsertGivesNoIdAndReadsNoEarlierId(string $driver): void
    {
        self::stubInsert($driver, true, 41); // 41: an earlier insert's id the connection still knows
        self::assertSame(0, sagerBilagIndsaet("insert into bilag (navn) values ('a.pdf')", 'test'));
        foreach ($GLOBALS['__uploadQueries'] as $query) {
            self::assertStringNotContainsStringIgnoringCase('LAST_INSERT_ID', $query, 'no id is read after a failed insert');
        }
        self::assertFalse(!empty($GLOBALS['db_throw_errors']), 'the exception scope is closed again');
    }

    public function testNoIdBackGivesZero(): void
    {
        self::stubInsert('postgresql', false, 0);
        self::assertSame(0, sagerBilagIndsaet("insert into bilag (navn) values ('a.pdf')", 'test'));
    }

    public function testRefusedNamesSkipEmptyFieldsAndPaths(): void
    {
        self::assertSame([], sagerBilagAfvisteFiler(['a.pdf', 'b.JPEG', '']));
        self::assertSame(['x.php', 'y.html'], sagerBilagAfvisteFiler(['a.pdf', 'x.php', '', '../../y.html']));
        self::assertSame([], sagerBilagAfvisteFiler(null));
    }

    public function testMessageNamesTheRefusedFilesEscapedAndTheAllowedTypes(): void
    {
        $message = sagerBilagAfvistBesked(['<b>x</b>.php'], 'UTF-8', 1);
        self::assertStringContainsString('&lt;b&gt;x&lt;/b&gt;.php', $message);
        self::assertStringNotContainsString('<b>', $message);
        self::assertStringContainsString('Tilladte filtyper: ' . implode(', ', sagerBilagTilladteFiltyper()) . '.', $message);
        self::assertStringStartsWith('Filtypen er ikke tilladt: ', $message);
    }
}
