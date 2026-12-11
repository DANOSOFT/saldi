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
 * is the employee's name, else the unescaped user name.
 *
 * History:
 * 20261211 CL/MMR SST-1134 Created.
 * 20261211 CL/MMR SST-1134 The uploader's name (sagerBilagUploader()).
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
