<?php
// 20261130 CL/LH Created: an edit of an unread upload (say its subject) posted the arrival day as a date and made it a document date "Overfør data" handed to Dato.
//                An arrival time posted back unchanged or empty stays an arrival time.

declare(strict_types=1);

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * poolMetadataSave() on a row whose file_date is an arrival time, against an in-memory pool_files row.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class poolMetadataSaveArrival extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['pool_test_row'] = [
            'id' => '7', 'filename' => 'Faktura 12345.pdf', 'subject' => 'Faktura 12345', 'account' => '', 'amount' => '',
            'file_date' => '2026-11-30 09:14:02', 'invoice_number' => '', 'description' => '', 'currency' => '',
            'updated' => '2026-11-30 09:14:02', 'manually_edited' => 'f', 'captured' => null, 'capture_values' => null,
        ];
        $GLOBALS['pool_test_updates'] = [];

        function db_escape_string($value)
        {
            return str_replace("'", "''", (string)$value);
        }

        function db_select($query, $errorFileLine = '')
        {
            if (preg_match("/^SELECT \* FROM pool_files WHERE (filename = '([^']*)' FOR UPDATE|id = '(\d+)')$/", $query, $m)) {
                return $GLOBALS['pool_test_row'];
            }
            throw new LogicException('Unexpected database query: ' . $query);
        }

        function db_modify($query, $errorFileLine = '')
        {
            $GLOBALS['pool_test_updates'][] = $query;
        }

        function db_fetch_array($result)
        {
            return $result;
        }

        function transaktion($action)
        {
        }

        require_once __DIR__ . '/../../includes/docsIncludes/poolMetadata.php';
    }

    private function save(array $input, bool $manual = true): string
    {
        poolMetadataSave('Faktura 12345.pdf', $input, $manual, poolMetadataVersion($GLOBALS['pool_test_row']), 3);
        return $GLOBALS['pool_test_updates'][0] ?? '';
    }

    public function testAnEditThatLeavesTheDateEmptyKeepsTheArrivalTime(): void
    {
        // The row editor shows an arrival time as an empty date and posts it back empty.
        $update = $this->save(['subject' => 'Jem og Fix', 'file_date' => '']);
        $this->assertStringContainsString("file_date = '2026-11-30 09:14:02'", $update);
        $this->assertStringContainsString("subject = 'Jem og Fix'", $update);
    }

    public function testAScanSaveWithoutADateKeepsTheArrivalTime(): void
    {
        // "Opdatér alle" read an amount and no date: the save posts no date at all.
        $GLOBALS['pool_test_row']['captured'] = '2026-11-30 09:20:00';
        $this->assertStringContainsString("file_date = '2026-11-30 09:14:02'", $this->save(['amount' => '99.00'], false));
    }

    public function testATypedDateIsTheDocumentDate(): void
    {
        $this->assertStringContainsString("file_date = '2026-11-30'", $this->save(['file_date' => '2026-11-30']));
    }

    public function testAnOldUnreadRowsArrivalDayStaysOutOfDato(): void
    {
        // Stored before 20261130 as a plain day: kept as an arrival time, so the manual flag doesn't make it a document date.
        $GLOBALS['pool_test_row']['file_date'] = '2026-11-30';
        $this->assertStringContainsString("file_date = '2026-11-30 00:00:00'", $this->save(['subject' => 'Jem og Fix', 'file_date' => '']));
    }

    public function testTheArrivalDayTypedOnAnOldRowIsTheDocumentDate(): void
    {
        // The editor showed the date empty; typing the upload day is the user saying the document is dated that day.
        $GLOBALS['pool_test_row']['file_date'] = '2026-11-30';
        $this->assertStringContainsString("file_date = '2026-11-30'", $this->save(['file_date' => '2026-11-30']));
    }

    public function testATypedImpossibleDateIsStillRefused(): void
    {
        $this->expectExceptionMessage('Invalid date');
        $this->save(['file_date' => '2026-02-30']);
    }
}
