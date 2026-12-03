<?php
// 20261130 CL/LH Created: Lena's complaint (30 Nov 2026).
//                The fakturanr. landed in Beskrivelse and the upload date in Dato.
//                "Overfør data" took Beskrivelse from description || subject, and subject is the file name of an unread document ("Faktura 12345.pdf") or the vendor; Dato took file_date, which held the upload time when nothing was read.
//                The folder sync overwrote a .info file's date with the file's mtime.

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/docsIncludes/poolTransfer.php';

/**
 * What a pool row may hand a kassekladde line (poolTransferValues()), and the row the folder sync builds from a .info file.
 */
final class poolTransfer extends TestCase
{
    /** A pool_files row as poolListData() selects it. */
    private function row(array $more = []): array
    {
        return array_merge([
            'filename' => 'Faktura 12345.pdf', 'subject' => 'Faktura 12345', 'account' => '', 'amount' => '',
            'file_date' => '2026-11-30 09:14:02', 'invoice_number' => '', 'description' => '', 'currency' => '',
            'manually_edited' => 'f', 'captured' => null, 'capture_values' => null,
        ], $more);
    }

    /** The extraction snapshot poolCaptureSnapshot() stores, with the date it read. */
    private function snapshot(string $date): string
    {
        return json_encode(['fields' => ['date' => ['raw' => $date, 'norm' => $date], 'amount' => ['raw' => '100', 'norm' => '100.00']]]);
    }

    public function testAnUnreadDocumentHandsTheLineNothing(): void
    {
        // The file name holds the number, but nothing was read: Beskrivelse, Faktura and Dato stay empty.
        $this->assertSame(['date' => '', 'amount' => '', 'invoiceNumber' => '', 'description' => ''], poolTransferValues($this->row()));
    }

    public function testBeskrivelseComesOnlyFromTheReadDescription(): void
    {
        // Production's extractor returns no invoice_description: the vendor in subject must not stand in for it.
        $read = $this->row(['subject' => 'Havemøbelland ApS', 'amount' => '1250.00', 'invoice_number' => 'INV-42',
            'file_date' => '2026-11-21', 'captured' => '2026-11-30 09:14:05', 'capture_values' => $this->snapshot('2026-11-21')]);
        $this->assertSame('', poolTransferValues($read)['description']);
        $this->assertSame('INV-42', poolTransferValues($read)['invoiceNumber']);
        $this->assertSame('Hynder, 4 stk.', poolTransferValues(['description' => ' Hynder, 4 stk. '] + $read)['description']);
    }

    public function testFakturaComesFromTheReadInvoiceNumber(): void
    {
        $read = $this->row(['amount' => '99.00', 'invoice_number' => ' 762-421 ', 'captured' => '2026-11-30 09:14:05']);
        $this->assertSame('762-421', poolTransferValues($read)['invoiceNumber']);
    }

    public function testTheArrivalTimeIsNeverADocumentDate(): void
    {
        // Read amount, but no date: file_date is still the arrival time.
        $read = $this->row(['amount' => '99.00', 'captured' => '2026-11-30 09:14:05']);
        $this->assertSame('', poolTransferValues($read)['date']);
        $this->assertSame('', poolDocumentDate('2026-11-30 09:14:02'));
        $this->assertSame('', poolDocumentDate('2026-02-30'));
        $this->assertSame('2026-11-21', poolDocumentDate('2026-11-21'));
    }

    public function testAReadDocumentDateIsTransferred(): void
    {
        $read = $this->row(['amount' => '99.00', 'file_date' => '2026-11-21', 'captured' => '2026-11-30 09:14:05', 'capture_values' => $this->snapshot('2026-11-21')]);
        $this->assertSame('2026-11-21', poolTransferValues($read)['date']);
    }

    public function testAnOldUnreadRowsPlainArrivalDayIsNotTransferred(): void
    {
        // Before 20261130 a failed extraction stored the upload day as a plain date.
        $this->assertSame('', poolTransferValues($this->row(['file_date' => '2026-11-30']))['date']);
    }

    public function testAnOldReadRowWithoutAReadDateKeepsItsUploadDayOutOfDato(): void
    {
        // Amount read on upload, date not: the upload stored the upload day next to a snapshot without a date.
        $legacy = $this->row(['amount' => '99.00', 'file_date' => '2026-11-30', 'captured' => '2026-11-30 09:14:05', 'capture_values' => $this->snapshot('')]);
        $this->assertSame('', poolTransferValues($legacy)['date']);
        // A date read later (another day), or saved by hand, is the document's.
        $this->assertSame('2026-11-27', poolTransferValues(['file_date' => '2026-11-27'] + $legacy)['date']);
        $this->assertSame('2026-11-30', poolTransferValues(['manually_edited' => 't'] + $legacy)['date']);
    }

    public function testAnUploadWithoutAReadDateStoresTheArrivalTime(): void
    {
        $this->assertSame('2026-11-30 09:14:02', poolArrivalTime(mktime(9, 14, 2, 11, 30, 2026)));
    }

    public function testTheInfoFileDateIsKeptAndNotOverwrittenByTheFileTime(): void
    {
        $dir = sys_get_temp_dir() . '/pool_transfer_' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            $arrival = mktime(9, 14, 2, 11, 30, 2026);
            file_put_contents("$dir/scan.info", "Jem & Fix\n7200\n212,60\n21.11.2026\n762-421\nSkruer\n");
            $this->assertSame(['subject' => 'Jem & Fix', 'account' => '7200', 'amount' => '212,60', 'file_date' => '2026-11-21',
                'invoice_number' => '762-421', 'description' => 'Skruer'], poolInfoFileValues("$dir/scan.info", 'scan', $arrival));

            // No date, or one that is not a day: the arrival time, which never reaches Dato.
            file_put_contents("$dir/nodate.info", "Jem & Fix\n\n\n\n");
            $this->assertSame('2026-11-30 09:14:02', poolInfoFileValues("$dir/nodate.info", 'nodate', $arrival)['file_date']);
            file_put_contents("$dir/bad.info", "Jem & Fix\n\n\n31.02.2026\n");
            $this->assertSame('2026-11-30 09:14:02', poolInfoFileValues("$dir/bad.info", 'bad', $arrival)['file_date']);

            // No .info file: the base name as subject, nothing else.
            $this->assertSame(['subject' => 'none', 'account' => '', 'amount' => '', 'file_date' => '2026-11-30 09:14:02',
                'invoice_number' => '', 'description' => ''], poolInfoFileValues("$dir/none.info", 'none', $arrival));
        } finally {
            array_map('unlink', glob("$dir/*"));
            rmdir($dir);
        }
    }
}
