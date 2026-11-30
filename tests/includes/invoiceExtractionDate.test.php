<?php
// tests/includes/invoiceExtractionDate.test.php
//
// SST-948: the date the extraction service reads off a voucher is read day first, as the pool's own
// normalizeDateFormat() reads it. "22.10.26" on a Danish receipt is 22 October 2026, not the time 22:10:26 today.
//
// History:
// 20261130 CL/SS SST-948: created.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__ . '/../../includes/docsIncludes/invoiceExtractionApi.php';

final class invoiceExtractionDate extends TestCase
{
    private static string $tmp;
    private static string $pdf;

    public static function setUpBeforeClass(): void
    {
        self::$tmp = tempnam(sys_get_temp_dir(), 'sst948');
        self::$pdf = self::$tmp . '.pdf';
        file_put_contents(self::$pdf, "%PDF-1.7\nkassebon\n%%EOF");
    }

    public static function tearDownAfterClass(): void
    {
        foreach ([self::$pdf, self::$tmp] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        unset($GLOBALS['invoiceExtractionApiDependencies'], $GLOBALS['invoiceExtractionLastRaw']);
    }

    /** The date extractInvoiceData() returns when the service read $serviceDate off the voucher. */
    private static function extractedDate(string $serviceDate): ?string
    {
        $GLOBALS['invoiceExtractionApiDependencies'] = [
            'key_resolver' => fn() => 'test-key',
            'transport' => fn($url, $headers, $body, $options) => [
                'response' => json_encode(['status' => 'success', 'extracted_data' => ['total_amount' => '42.50', 'invoice_date' => $serviceDate]]),
                'http_code' => 200, 'error' => '', 'errno' => 0,
            ],
        ];
        return extractInvoiceData(self::$pdf, 'sst948')['date'];
    }

    public static function dates(): array
    {
        return [
            'a Netto receipt, dd.mm.yy' => ['22.10.26', '2026-10-22'],
            'a Netto receipt with its time' => ['22.10.26 11:53', '2026-10-22'],
            'dd.mm.yyyy' => ['22.10.2026', '2026-10-22'],
            'dd-mm-yy' => ['22-10-26', '2026-10-22'],
            'dd/mm/yy' => ['22/10/26', '2026-10-22'],
            'dd-mm-yyyy' => ['22-10-2026', '2026-10-22'],
            'yyyy-mm-dd' => ['2026-10-22', '2026-10-22'],
            'a Danish month name' => ['22. oktober 2026', '2026-10-22'],
        ];
    }

    #[DataProvider('dates')]
    public function testTheVoucherDateIsReadDayFirst(string $serviceDate, string $expected): void
    {
        self::assertSame($expected, self::extractedDate($serviceDate));
    }

    public function testAnImpossibleDateIsReturnedAsReadSoTheCallersStoreNoDate(): void
    {
        self::assertSame('31.02.26', self::extractedDate('31.02.26'));
        self::assertSame('', normalizeDateFormat(self::extractedDate('31.02.26')));
    }
}
