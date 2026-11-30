<?php
// tests/characterization/includes/docsIncludes/AttachmentPoolDateTest.test.php
//
// SST-948: a voucher's date reaches the pool read day first, both from the Saldi app
// (restapi/endpoints/v1/attachment) and from the pool's own upload with AI scan. "22.10.26" on a Danish
// receipt is 22 October 2026. Before, the app's date was stored exactly as sent, and the scan read
// "22.10.26" as the time 22:10:26 today. A date that is no real day still stores no date, not the upload day.
//
// History:
// 20261130 CL/SS SST-948: created.

require_once __DIR__ . '/../../support/CharacterizationTestCase.php';

final class AttachmentPoolDateTest extends CharacterizationTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        // As includes/opdat_5.0.php adds to every tenant; the installer schema (opretfunc.php) lacks both.
        self::rows('ALTER TABLE pool_files ADD COLUMN IF NOT EXISTS norm_amount NUMERIC(15,3)');
        self::rows('CREATE UNIQUE INDEX IF NOT EXISTS pool_files_filename_uidx ON pool_files (filename)');
    }

    private function storedDate(string $path, string $readDate): ?string
    {
        $out = $this->runChildJson('run_attachment_pool.php', [CharacterizationEnv::testDb(), $path, $readDate]);
        $this->assertTrue($out['saved'], (string)$out['error']);
        return $out['file_date'];
    }

    public function test_a_receipt_date_from_the_app_is_read_day_first(): void
    {
        $this->assertSame('2026-10-22', $this->storedDate('app', '22.10.26'));
        $this->assertSame('2026-10-22', $this->storedDate('app', '22.10.26 11:53'));
    }

    public function test_other_date_forms_from_the_app_are_stored_as_iso(): void
    {
        $this->assertSame('2026-10-22', $this->storedDate('app', '2026-10-22'));
        $this->assertSame('2026-10-22', $this->storedDate('app', '22-10-2026'));
    }

    public function test_an_impossible_date_from_the_app_stores_no_date(): void
    {
        $this->assertSame('', $this->storedDate('app', '31.02.26'));
    }

    public function test_a_receipt_date_read_by_the_scan_at_upload_is_read_day_first(): void
    {
        $this->assertSame('2026-10-22', $this->storedDate('scan', '22.10.26'));
        $this->assertSame('2026-10-22', $this->storedDate('scan', '22.10.26 11:53'));
    }

    public function test_an_impossible_date_read_by_the_scan_at_upload_stores_no_date_not_the_upload_day(): void
    {
        $this->assertSame('', $this->storedDate('scan', '31-02-26'));
        $this->assertSame('', $this->storedDate('scan', '31.02.26'));
    }
}
