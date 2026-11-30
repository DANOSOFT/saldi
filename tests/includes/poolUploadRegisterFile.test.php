<?php
// 20261130 CL/LH Created: an upload whose extraction read no date stored the upload day as a plain date, and "Overfør data" put it in Dato as the document's date (Lena, 30 Nov 2026).
//                It now stores the arrival time, which poolDocumentDate() never takes.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * poolUploadRegisterFile() with the database calls recorded instead of run.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class poolUploadRegisterFile extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pool_upload_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $GLOBALS['db_type'] = 'postgres';
        $GLOBALS['pool_test_inserts'] = [];

        function db_escape_string($value)
        {
            return str_replace("'", "''", (string)$value);
        }

        function db_modify($query, $errorFileLine = '')
        {
            $GLOBALS['pool_test_inserts'][] = $query;
        }

        function db_select($query, $errorFileLine = '')
        {
            // The row the INSERT just wrote, as poolUploadRegisterFile() reads it back
            preg_match("/'([0-9a-f]{64})', NULL/", end($GLOBALS['pool_test_inserts']) ?: '', $m);
            return ['content_sha256' => $m[1] ?? '', 'source_sha256' => null];
        }

        function db_fetch_array($result)
        {
            return $result;
        }

        require_once __DIR__ . '/../../includes/docsIncludes/poolUpload.php';
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    /** The file_date the INSERT stored for a document uploaded at 2026-11-30 09:14:02 with this extraction. */
    private function storedDate(?array $extracted): string
    {
        $path = $this->dir . '/bilag.pdf';
        file_put_contents($path, "%PDF-1.7\n" . bin2hex(random_bytes(8)) . "\n%%EOF");
        touch($path, mktime(9, 14, 2, 11, 30, 2026));
        poolUploadRegisterFile($path, '', $extracted);
        $insert = end($GLOBALS['pool_test_inserts']);
        $this->assertMatchesRegularExpression("/VALUES \('bilag\.pdf', '[^']*', '', '[^']*', '([^']*)'/", $insert);
        preg_match("/VALUES \('bilag\.pdf', '[^']*', '', '[^']*', '([^']*)'/", $insert, $m);
        return $m[1];
    }

    public function testNothingReadStoresTheArrivalTimeNotAPlainDate(): void
    {
        $date = $this->storedDate(null);
        $this->assertSame('2026-11-30 09:14:02', $date);
        $this->assertSame('', poolDocumentDate($date));
    }

    public function testAnAmountWithoutADateStillStoresTheArrivalTime(): void
    {
        $this->assertSame('2026-11-30 09:14:02', $this->storedDate(['amount' => '99.00', 'date' => null, 'invoiceNumber' => 'INV-1']));
    }

    public function testAReadDateIsStoredAsTheDocumentDate(): void
    {
        $this->assertSame('2026-11-21', $this->storedDate(['amount' => '99.00', 'date' => '21.11.2026']));
    }
}
